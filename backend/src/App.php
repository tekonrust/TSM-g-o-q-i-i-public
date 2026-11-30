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
use PDO;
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

    public function handle(Request $request): Response
    {
        try {
            $response = $request->method === 'OPTIONS'
                ? Response::noContent()
                : $this->router()->dispatch($request);
        } catch (HttpException $e) {
            $error = ['message' => $e->getMessage()];
            if ($e->fields !== []) {
                $error['fields'] = $e->fields;
            }
            $response = Response::json(['error' => $error], $e->status);
        } catch (Throwable $e) {
            error_log((string) $e);
            $message = $this->config->bool('APP_DEBUG') ? $e->getMessage() : 'Something went wrong on the server.';
            $response = Response::json(['error' => ['message' => $message]], 500);
        }

        return $this->withCors($request, $response);
    }

    private function router(): Router
    {
        $db = $this->db();
        $users = new UserRepository($db);
        $audit = new AuditLogRepository($db);
        $jwt = new Jwt($this->config->require('JWT_SECRET'));
        $refreshTtl = $this->config->int('REFRESH_TOKEN_TTL', 604800);

        $authService = new AuthService($users, new RefreshTokenRepository($db), $jwt, $this->config->int('ACCESS_TOKEN_TTL', 900), $refreshTtl);
        $authenticator = new Authenticator($jwt, $users);

        $authController = new AuthController($authService, $refreshTtl, $this->config->bool('COOKIE_SECURE'));
        $tasks = new TaskController(new TaskRepository($db), $users, $audit);
        $admin = new AdminController($users, $audit);
        $ai = new AiController(new PrioritySuggester($this->config->get('ANTHROPIC_API_KEY'), $this->config->get('ANTHROPIC_MODEL', 'claude-haiku-5-5')));

        // Middleware: wrap a handler so it only runs for authenticated users (401)
        // or, for $adminOnly, for admins (403).
        $auth = static fn (callable $handler): callable => static function (Request $r) use ($handler, $authenticator): Response {
            $r->user = $authenticator->authenticate($r);

            return $handler($r);
        };
        $adminOnly = static fn (callable $handler): callable => $auth(static function (Request $r) use ($handler): Response {
            if ($r->user['role'] !== 'admin') {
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
