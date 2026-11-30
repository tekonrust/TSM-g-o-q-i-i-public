<?php

declare(strict_types=1);

namespace App;

use App\Ai\PrioritySuggester;
use App\Auth\Authenticator;
use App\Auth\AuthService;
use App\Auth\Jwt;
use App\Controllers\AdminController;
use App\Controllers\AiController;
use App\Controllers\AuthController;
use App\Controllers\TaskController;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Repositories\AuditLogRepository;
use App\Repositories\RefreshTokenRepository;
use App\Repositories\TaskRepository;
use App\Repositories\UserRepository;
use App\Security\RateLimiter;
use App\Security\SecurityLog;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Composition root: wires dependencies by hand (no container needed at this
 * size), registers routes, and turns exceptions into JSON error responses.
 */
final class App
{
    private ?PDO $pdo = null;

    public function __construct(private readonly Config $config)
    {
    }

    /** Sent on every API response (OWASP A02). The API only returns JSON, so the CSP can deny everything. */
    private const SECURITY_HEADERS = [
        'X-Content-Type-Options'  => 'nosniff',
        'X-Frame-Options'         => 'DENY',
        'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
        'Referrer-Policy'         => 'no-referrer',
        'Cache-Control'           => 'no-store',
    ];

    /** Values from .env.example / docker-compose that must never reach production. */
    private const PLACEHOLDER_SECRET_MARKERS = ['change-me', 'dev-only', 'local-dev'];

    public function handle(Request $request): Response
    {
        $this->resolveClientContext($request);

        try {
            $this->assertSafeConfiguration();
            $response = $request->method === 'OPTIONS'
                ? Response::noContent()
                : $this->router()->dispatch($request);
        } catch (HttpException $e) {
            $error = ['message' => $e->getMessage()];
            if ($e->fields !== []) {
                $error['fields'] = $e->fields;
            }
            $response = Response::json(['error' => $error], $e->status);
            if ($e->retryAfter !== null) {
                $response = $response->withHeader('Retry-After', (string) $e->retryAfter);
            }
        } catch (Throwable $e) {
            // Fail closed with a generic message; details go to the server log only (OWASP A10).
            error_log((string) $e);
            $message = $this->debug() ? $e->getMessage() : 'Something went wrong on the server.';
            $response = Response::json(['error' => ['message' => $message]], 500);
        }

        foreach (self::SECURITY_HEADERS as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $this->withCors($request, $response);
    }

    private function isProduction(): bool
    {
        return $this->config->get('APP_ENV', 'production') === 'production';
    }

    /** Debug output is never allowed in production, whatever APP_DEBUG says. */
    private function debug(): bool
    {
        return !$this->isProduction() && $this->config->bool('APP_DEBUG');
    }

    /** Refuse to serve production traffic with an example/placeholder JWT secret. */
    private function assertSafeConfiguration(): void
    {
        if (!$this->isProduction()) {
            return;
        }
        $secret = strtolower($this->config->get('JWT_SECRET', ''));
        foreach (self::PLACEHOLDER_SECRET_MARKERS as $marker) {
            if (str_contains($secret, $marker)) {
                throw new RuntimeException('JWT_SECRET is a placeholder value. Set a random secret before running in production.');
            }
        }
    }

    /**
     * Behind a reverse proxy (nginx in Docker, a cloud load balancer) REMOTE_ADDR
     * is the proxy. Only when TRUST_PROXY=true do we read the forwarded headers,
     * otherwise any client could spoof its IP and dodge rate limits. nginx
     * appends the real peer address, so the right-most X-Forwarded-For entry is
     * the one the proxy saw.
     */
    private function resolveClientContext(Request $request): void
    {
        if (!$this->config->bool('TRUST_PROXY')) {
            return;
        }
        $forwardedFor = $request->header('x-forwarded-for');
        if ($forwardedFor !== null) {
            $hops = array_map('trim', explode(',', $forwardedFor));
            $ip = end($hops);
            if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                $request->clientIp = $ip;
            }
        }
        if (strtolower((string) $request->header('x-forwarded-proto')) === 'https') {
            $request->secure = true;
        }
    }

    private function router(): Router
    {
        $db = $this->db();
        $users = new UserRepository($db);
        $audit = new AuditLogRepository($db);
        $jwt = new Jwt($this->config->require('JWT_SECRET'));
        $refreshTtl = $this->config->int('REFRESH_TOKEN_TTL', 604800);

        $limiter = new RateLimiter($db);
        $authService = new AuthService($users, new RefreshTokenRepository($db), $jwt, $this->config->int('ACCESS_TOKEN_TTL', 900), $refreshTtl, $limiter);
        $authenticator = new Authenticator($jwt, $users);

        $authController = new AuthController($authService, $refreshTtl, $this->config->bool('COOKIE_SECURE'));
        $tasks = new TaskController(new TaskRepository($db), $users, $audit);
        $admin = new AdminController($users, $audit);
        $ai = new AiController(new PrioritySuggester($this->config->get('ANTHROPIC_API_KEY'), $this->config->get('ANTHROPIC_MODEL', 'claude-haiku-5-5')), $limiter);

        // Middleware: wrap a handler so it only runs for authenticated users (401)
        // or, for $adminOnly, for admins (403).
        $auth = static fn (callable $handler): callable => static function (Request $r) use ($handler, $authenticator): Response {
            $r->user = $authenticator->authenticate($r);

            return $handler($r);
        };
        $adminOnly = static fn (callable $handler): callable => $auth(static function (Request $r) use ($handler): Response {
            if ($r->user['role'] !== 'admin') {
                SecurityLog::event('access_denied', ['user_id' => $r->user['id'], 'path' => $r->path, 'ip' => $r->clientIp]);
                throw HttpException::forbidden('Admins only.');
            }

            return $handler($r);
        });

        $router = new Router();
        $router->add('GET', '/api/health', fn (): Response => Response::json(['status' => 'ok', 'db' => (int) $db->query('SELECT 1')->fetchColumn() === 1]));

        $router->add('POST', '/api/auth/register', $authController->register(...));
        $router->add('POST', '/api/auth/login', $authController->login(...));
        $router->add('POST', '/api/auth/refresh', $authController->refresh(...));
        $router->add('POST', '/api/auth/logout', $authController->logout(...));
        $router->add('GET', '/api/auth/me', $auth($authController->me(...)));

        $router->add('GET', '/api/tasks', $auth($tasks->index(...)));
        $router->add('POST', '/api/tasks', $auth($tasks->store(...)));
        $router->add('GET', '/api/tasks/{id}', $auth($tasks->show(...)));
        $router->add('PUT', '/api/tasks/{id}', $auth($tasks->update(...)));
        $router->add('PATCH', '/api/tasks/{id}', $auth($tasks->update(...)));
        $router->add('DELETE', '/api/tasks/{id}', $auth($tasks->destroy(...)));

        $router->add('GET', '/api/admin/users', $adminOnly($admin->users(...)));
        $router->add('GET', '/api/admin/audit-logs', $adminOnly($admin->auditLogs(...)));

        $router->add('POST', '/api/ai/suggest-priority', $auth($ai->suggestPriority(...)));

        return $router;
    }

    private function db(): PDO
    {
        return $this->pdo ??= Database::connect($this->config);
    }

    /** CORS is only needed when the SPA is served from another origin without a proxy. */
    private function withCors(Request $request, Response $response): Response
    {
        $allowed = $this->config->get('CORS_ORIGIN');
        $origin = $request->header('origin');
        if ($allowed === null || $origin === null || $origin !== $allowed) {
            return $response;
        }

        return $response
            ->withHeader('Access-Control-Allow-Origin', $origin)
            ->withHeader('Access-Control-Allow-Credentials', 'true')
            ->withHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type')
            ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS')
            ->withHeader('Vary', 'Origin');
    }
}
