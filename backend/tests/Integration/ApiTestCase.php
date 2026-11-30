<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Base class for tests that call a running API over HTTP.
 * Set API_BASE_URL (e.g. http://127.0.0.1:8000) to enable; skipped otherwise.
 * Uses the seeded admin account (override with ADMIN_EMAIL / ADMIN_PASSWORD).
 */
abstract class ApiTestCase extends TestCase
{
    protected string $baseUrl = '';

    protected function setUp(): void
    {
        $this->baseUrl = rtrim((string) getenv('API_BASE_URL'), '/');
        if ($this->baseUrl === '') {
            $this->markTestSkipped('Set API_BASE_URL to run integration tests against a live API.');
        }
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string>     $cookies
     * @return array{status:int, json:mixed, cookies:array<string, string>, headers:array<string, string>}
     */
    protected function call(string $method, string $path, ?array $body = null, ?string $token = null, array $cookies = []): array
    {
        $headers = ['Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        if ($token !== null) {
            $headers[] = "Authorization: Bearer {$token}";
        }
        if ($cookies !== []) {
            $headers[] = 'Cookie: ' . implode('; ', array_map(fn ($k, $v) => "{$k}={$v}", array_keys($cookies), $cookies));
        }

        $responseHeaders = [];
        $setCookies = [];
        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => $body === null ? null : json_encode($body),
            CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$responseHeaders, &$setCookies): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = array_map('trim', explode(':', $line, 2));
                    $responseHeaders[strtolower($name)] = $value;
                    if (strtolower($name) === 'set-cookie') {
                        [$pair] = explode(';', $value, 2);
                        [$k, $v] = explode('=', $pair, 2);
                        $setCookies[$k] = $v;
                    }
                }

                return strlen($line);
            },
        ]);
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return ['status' => $status, 'json' => json_decode($raw, true), 'cookies' => $setCookies, 'headers' => $responseHeaders];
    }

    /** Registers a fresh user and returns [access token, user, refresh cookie]. */
    protected function registerUser(string $label = 'it'): array
    {
        $email = $label . '_' . bin2hex(random_bytes(5)) . '@example.com';
        $res = $this->call('POST', '/api/auth/register', ['name' => "Test {$label}", 'email' => $email, 'password' => 'Passw0rd!']);
        $this->assertSame(201, $res['status'], (string) json_encode($res['json']));

        return [$res['json']['access_token'], $res['json']['user'], $res['cookies']['refresh_token'] ?? ''];
    }

    protected function adminToken(): string
    {
        $res = $this->call('POST', '/api/auth/login', [
            'email'    => getenv('ADMIN_EMAIL') ?: 'admin@example.com',
            'password' => getenv('ADMIN_PASSWORD') ?: 'Admin@12345',
        ]);
        $this->assertSame(200, $res['status'], 'Seeded admin login failed');

        return $res['json']['access_token'];
    }
}
