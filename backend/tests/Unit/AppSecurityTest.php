<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\App;
use App\Config;
use App\Http\Request;
use PHPUnit\Framework\TestCase;

/** Configuration safety checks that run before any database access. */
final class AppSecurityTest extends TestCase
{
    public function testProductionRefusesPlaceholderSecretWithGenericError(): void
    {
        $app = new App(new Config([
            'APP_ENV'    => 'production',
            'APP_DEBUG'  => 'true',   // must be ignored in production
            'JWT_SECRET' => 'change-me-to-a-long-random-string-at-least-32-chars',
        ]));

        $response = $app->handle(new Request('GET', '/api/health'));

        $this->assertSame(500, $response->status);
        $this->assertSame('Something went wrong on the server.', $response->body['error']['message'], 'No internals leaked');
        $this->assertSame('nosniff', $response->header('X-Content-Type-Options'), 'Headers present even on errors');
        $this->assertSame('no-store', $response->header('Cache-Control'));
    }

    public function testMissingAppEnvIsTreatedAsProduction(): void
    {
        $response = (new App(new Config(['JWT_SECRET' => 'dev-only-insecure-secret-0123456789abcdef'])))->handle(new Request('GET', '/api/health'));

        $this->assertSame(500, $response->status);
    }
}
