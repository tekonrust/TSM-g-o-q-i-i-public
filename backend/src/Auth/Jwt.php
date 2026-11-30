<?php

declare(strict_types=1);

namespace App\Auth;

use InvalidArgumentException;
use JsonException;

/**
 * Small HS256 JSON Web Token implementation (RFC 7519).
 *
 * Implemented directly to keep the dependency list empty; in a larger codebase
 * firebase/php-jwt would be the usual choice.
 */
final class Jwt
{
    public function __construct(private readonly string $secret)
    {
        if (strlen($secret) < 32) {
            throw new InvalidArgumentException('JWT_SECRET must be at least 32 characters.');
        }
    }

    /** @param array<string, mixed> $claims */
    public function encode(array $claims): string
    {
        $header = self::base64UrlEncode((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = self::base64UrlEncode((string) json_encode($claims));
        $signature = self::base64UrlEncode(hash_hmac('sha256', "{$header}.{$payload}", $this->secret, true));

        return "{$header}.{$payload}.{$signature}";
    }

    /**
     * Verifies signature, algorithm and expiry.
     *
     * @return array<string, mixed> The claims.
     * @throws InvalidTokenException
     */
    public function decode(string $token, ?int $now = null): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new InvalidTokenException('Malformed token.');
        }
        [$header64, $payload64, $signature64] = $parts;

        try {
            $header = json_decode(self::base64UrlDecode($header64), true, 8, JSON_THROW_ON_ERROR);
            $claims = json_decode(self::base64UrlDecode($payload64), true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidTokenException('Malformed token.');
        }

        // Pin the algorithm: never trust the header to choose it (blocks "alg":"none").
        if (!is_array($header) || ($header['alg'] ?? null) !== 'HS256') {
            throw new InvalidTokenException('Unsupported token algorithm.');
        }

        $expected = hash_hmac('sha256', "{$header64}.{$payload64}", $this->secret, true);
        if (!hash_equals($expected, self::base64UrlDecode($signature64))) {
            throw new InvalidTokenException('Invalid token signature.');
        }

        if (!is_array($claims) || !isset($claims['exp']) || !is_int($claims['exp'])) {
            throw new InvalidTokenException('Token has no expiry.');
        }
        if ($claims['exp'] <= ($now ?? time())) {
            throw new InvalidTokenException('Token has expired.');
        }

        return $claims;
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/'), true);
    }
}
