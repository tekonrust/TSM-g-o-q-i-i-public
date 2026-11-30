<?php

declare(strict_types=1);

namespace Tests\Integration;

final class SecurityApiTest extends ApiTestCase
{
    public function testSecurityHeadersAreSentAndPhpVersionIsHidden(): void
    {
        $res = $this->call('GET', '/api/health');

        $this->assertSame('nosniff', $res['headers']['x-content-type-options'] ?? null);
        $this->assertSame('DENY', $res['headers']['x-frame-options'] ?? null);
        $this->assertStringContainsString("frame-ancestors 'none'", $res['headers']['content-security-policy'] ?? '');
        $this->assertSame('no-store', $res['headers']['cache-control'] ?? null);
        $this->assertArrayNotHasKey('x-powered-by', $res['headers']);
    }

    public function testNonJsonBodiesAreRejected(): void
    {
        $ch = curl_init($this->baseUrl . '/api/auth/login');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: text/plain'],
            CURLOPT_POSTFIELDS => '{"email":"user@example.com","password":"User@12345"}',
        ]);
        curl_exec($ch);
        $this->assertSame(415, curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'Cross-site form posts (text/plain) must not reach handlers');
        curl_close($ch);
    }

    public function testRepeatedFailedLoginsLockTheAccountTemporarily(): void
    {
        [, $user] = $this->registerUser('brute');

        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame(401, $this->call('POST', '/api/auth/login', ['email' => $user['email'], 'password' => "Wrong{$i}pass"])['status']);
        }

        $locked = $this->call('POST', '/api/auth/login', ['email' => $user['email'], 'password' => 'Passw0rd!']);
        $this->assertSame(429, $locked['status'], 'Even the correct password is refused while locked');
        $this->assertGreaterThan(0, (int) ($locked['headers']['retry-after'] ?? 0));
    }

    public function testSuccessfulLoginResetsTheFailureCount(): void
    {
        [, $user] = $this->registerUser('reset');
        $login = fn (string $pw) => $this->call('POST', '/api/auth/login', ['email' => $user['email'], 'password' => $pw])['status'];

        foreach (range(1, 4) as $i) {
            $login("Wrong{$i}pass");
        }
        $this->assertSame(200, $login('Passw0rd!'));
        foreach (range(1, 4) as $i) {
            $this->assertSame(401, $login("Again{$i}pass"), 'Counter restarted after success');
        }
    }
}
