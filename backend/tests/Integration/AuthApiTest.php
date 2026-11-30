<?php

declare(strict_types=1);

namespace Tests\Integration;

final class AuthApiTest extends ApiTestCase
{
    public function testTaskEndpointsRequireAuthentication(): void
    {
        $this->assertSame(401, $this->call('GET', '/api/tasks')['status']);
        $this->assertSame(401, $this->call('POST', '/api/tasks', ['title' => 'x'])['status']);
        $this->assertSame(401, $this->call('GET', '/api/tasks/1')['status']);
        $this->assertSame(401, $this->call('GET', '/api/tasks', null, 'garbage.token.value')['status']);
    }

    public function testRegisterSetsHttpOnlyRefreshCookieAndMeReturnsUser(): void
    {
        $email = 'reg_' . bin2hex(random_bytes(5)) . '@example.com';
        $res = $this->call('POST', '/api/auth/register', ['name' => 'Reg', 'email' => $email, 'password' => 'Passw0rd!']);

        $this->assertSame(201, $res['status']);
        $this->assertSame('user', $res['json']['user']['role'], 'Self-registration must never create admins');
        $this->assertArrayNotHasKey('refresh_token', $res['json'], 'Refresh token must not be readable by JS');
        $this->assertStringContainsStringIgnoringCase('httponly', $res['headers']['set-cookie']);

        $me = $this->call('GET', '/api/auth/me', null, $res['json']['access_token']);
        $this->assertSame($email, $me['json']['user']['email']);
    }

    public function testDuplicateEmailIsConflictAndBadInputIs422(): void
    {
        [, $user] = $this->registerUser('dup');
        $res = $this->call('POST', '/api/auth/register', ['name' => 'X', 'email' => $user['email'], 'password' => 'Passw0rd!']);
        $this->assertSame(409, $res['status']);

        $res = $this->call('POST', '/api/auth/register', ['name' => '', 'email' => 'nope', 'password' => 'short']);
        $this->assertSame(422, $res['status']);
        $this->assertEqualsCanonicalizing(['name', 'email', 'password'], array_keys($res['json']['error']['fields']));
    }

    public function testWrongPasswordIs401(): void
    {
        [, $user] = $this->registerUser('pw');
        $res = $this->call('POST', '/api/auth/login', ['email' => $user['email'], 'password' => 'WrongPass1']);
        $this->assertSame(401, $res['status']);
    }

    public function testRefreshRotatesTokenAndReuseRevokesAllSessions(): void
    {
        [, , $first] = $this->registerUser('rot');

        $refreshed = $this->call('POST', '/api/auth/refresh', null, null, ['refresh_token' => $first]);
        $this->assertSame(200, $refreshed['status']);
        $second = $refreshed['cookies']['refresh_token'];
        $this->assertNotSame($first, $second);

        // Replaying the old (rotated) token looks like theft...
        $this->assertSame(401, $this->call('POST', '/api/auth/refresh', null, null, ['refresh_token' => $first])['status']);
        // ...so the newest token is revoked too.
        $this->assertSame(401, $this->call('POST', '/api/auth/refresh', null, null, ['refresh_token' => $second])['status']);
    }

    public function testLogoutRevokesRefreshToken(): void
    {
        [, , $refresh] = $this->registerUser('out');

        $this->assertSame(204, $this->call('POST', '/api/auth/logout', null, null, ['refresh_token' => $refresh])['status']);
        $this->assertSame(401, $this->call('POST', '/api/auth/refresh', null, null, ['refresh_token' => $refresh])['status']);
    }
}
