<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Auth\InvalidTokenException;
use App\Auth\Jwt;
use PHPUnit\Framework\TestCase;

final class JwtTest extends TestCase
{
    private const SECRET = 'unit-test-secret-0123456789abcdef0123456789';

    public function testRoundTripReturnsClaims(): void
    {
        $jwt = new Jwt(self::SECRET);
        $token = $jwt->encode(['sub' => '7', 'role' => 'admin', 'exp' => time() + 60]);

        $claims = $jwt->decode($token);

        $this->assertSame('7', $claims['sub']);
        $this->assertSame('admin', $claims['role']);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $jwt = new Jwt(self::SECRET);
        $token = $jwt->encode(['sub' => '1', 'exp' => 1000]);

        $this->expectException(InvalidTokenException::class);
        $jwt->decode($token, 1000);
    }

    public function testTamperedPayloadIsRejected(): void
    {
        $jwt = new Jwt(self::SECRET);
        [$header, , $signature] = explode('.', $jwt->encode(['sub' => '2', 'role' => 'user', 'exp' => time() + 60]));
        $forgedPayload = rtrim(strtr(base64_encode('{"sub":"2","role":"admin","exp":' . (time() + 60) . '}'), '+/', '-_'), '=');

        $this->expectException(InvalidTokenException::class);
        $jwt->decode("{$header}.{$forgedPayload}.{$signature}");
    }

    public function testTokenSignedWithAnotherSecretIsRejected(): void
    {
        $token = (new Jwt(str_repeat('a', 32)))->encode(['sub' => '1', 'exp' => time() + 60]);

        $this->expectException(InvalidTokenException::class);
        (new Jwt(self::SECRET))->decode($token);
    }

    public function testAlgNoneIsRejected(): void
    {
        $b64 = static fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $token = $b64('{"alg":"none","typ":"JWT"}') . '.' . $b64('{"sub":"1","exp":' . (time() + 60) . '}') . '.';

        $this->expectException(InvalidTokenException::class);
        (new Jwt(self::SECRET))->decode($token);
    }

    public function testMalformedTokenIsRejected(): void
    {
        $this->expectException(InvalidTokenException::class);
        (new Jwt(self::SECRET))->decode('not-a-jwt');
    }

    public function testShortSecretIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Jwt('too-short');
    }
}
