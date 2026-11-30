<?php

declare(strict_types=1);

namespace App\Auth;

use App\Http\HttpException;
use App\Repositories\RefreshTokenRepository;
use App\Repositories\UserRepository;
use App\Security\RateLimiter;
use App\Security\SecurityLog;

/**
 * Authentication flows.
 *
 * Access token: short-lived JWT (default 15 min) sent as "Authorization: Bearer".
 * Refresh token: random opaque string (default 7 days) in an HttpOnly cookie,
 * stored hashed in the DB and rotated on every use. Presenting an already
 * rotated token is treated as theft and revokes all of that user's sessions.
 *
 * Brute force: 5 failed logins per email or 50 per IP address within 15
 * minutes lock further attempts (429) until the window passes.
 */
final class AuthService
{
    // Used to keep login timing similar whether or not the email exists.
    private const LOCKOUT_WINDOW = 900;
    private const MAX_FAILURES_PER_EMAIL = 5;
    private const MAX_FAILURES_PER_IP = 50;

    private const DUMMY_HASH = '$2y$10$BvEMRh3cgm1zpBJnNu/FruSLKuJfXY0HPufmimG6iJSEki...HOH.';

    public function __construct(
        private readonly UserRepository $users,
        private readonly RefreshTokenRepository $refreshTokens,
        private readonly Jwt $jwt,
        private readonly int $accessTtl,
        private readonly int $refreshTtl,
        private readonly RateLimiter $limiter,
    ) {
    }

    /**
     * @param array{name:string, email:string, password:string} $input
     * @return array{user: array<string, mixed>, access_token: string, expires_in: int, refresh_token: string}
     */
    public function register(array $input): array
    {
        if ($this->users->findByEmail($input['email']) !== null) {
            throw HttpException::conflict('An account with this email already exists.');
        }
        // Public registration always creates a regular user; admins are seeded or promoted in the DB.
        $id = $this->users->create($input['name'], $input['email'], password_hash($input['password'], PASSWORD_DEFAULT));

        return $this->issueSession((array) $this->users->findById($id));
    }

    /**
     * @param array{email:string, password:string} $input
     * @return array{user: array<string, mixed>, access_token: string, expires_in: int, refresh_token: string}
     */
    public function login(array $input, string $ip): array
    {
        $emailBucket = 'login:email:' . hash('sha256', $input['email']);
        $ipBucket = 'login:ip:' . $ip;
        $retryAfter = max(
            $this->limiter->retryAfter($emailBucket, self::MAX_FAILURES_PER_EMAIL, self::LOCKOUT_WINDOW) ?? 0,
            $this->limiter->retryAfter($ipBucket, self::MAX_FAILURES_PER_IP, self::LOCKOUT_WINDOW) ?? 0,
        );
        if ($retryAfter > 0) {
            SecurityLog::event('login_throttled', ['email' => $input['email'], 'ip' => $ip]);
            throw HttpException::tooManyRequests(
                'Too many failed attempts. Try again in ' . (int) ceil($retryAfter / 60) . ' minute(s).',
                $retryAfter,
            );
        }

        $user = $this->users->findByEmail($input['email']);
        $valid = password_verify($input['password'], $user['password_hash'] ?? self::DUMMY_HASH);
        if ($user === null || !$valid) {
            $this->limiter->hit($emailBucket);
            $this->limiter->hit($ipBucket);
            SecurityLog::event('login_failed', ['email' => $input['email'], 'ip' => $ip]);
            throw HttpException::unauthorized('Email or password is incorrect.');
        }
        $this->limiter->clear($emailBucket);
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash($user['id'], password_hash($input['password'], PASSWORD_DEFAULT));
        }
        unset($user['password_hash']);

        return $this->issueSession($user);
    }

    /** @return array{user: array<string, mixed>, access_token: string, expires_in: int, refresh_token: string} */
    public function refresh(?string $rawToken): array
    {
        if ($rawToken === null || $rawToken === '') {
            throw HttpException::unauthorized('No session.');
        }
        $record = $this->refreshTokens->findByHash(self::hash($rawToken));
        if ($record === null) {
            throw HttpException::unauthorized('Session not found.');
        }
        if ((int) $record['revoked'] === 1) {
            // Reuse of a rotated token: assume it was stolen and end every session for this user.
            $this->refreshTokens->revokeAllForUser((int) $record['user_id']);
            SecurityLog::event('refresh_token_reuse', ['user_id' => (int) $record['user_id']]);
            throw HttpException::unauthorized('Session is no longer valid. Please log in again.');
        }
        if ((int) $record['expired'] === 1 || !$this->refreshTokens->revoke((int) $record['id'])) {
            throw HttpException::unauthorized('Session has expired. Please log in again.');
        }

        $user = $this->users->findById((int) $record['user_id']);
        if ($user === null) {
            throw HttpException::unauthorized('Account no longer exists.');
        }

        return $this->issueSession($user);
    }

    public function logout(?string $rawToken): void
    {
        if ($rawToken === null || $rawToken === '') {
            return;
        }
        $record = $this->refreshTokens->findByHash(self::hash($rawToken));
        if ($record !== null) {
            $this->refreshTokens->revoke((int) $record['id']);
        }
    }

    /**
     * @param array<string, mixed> $user
     * @return array{user: array<string, mixed>, access_token: string, expires_in: int, refresh_token: string}
     */
    private function issueSession(array $user): array
    {
        $now = time();
        $accessToken = $this->jwt->encode([
            'iss'  => 'task-manager',
            'sub'  => (string) $user['id'],
            'role' => $user['role'],
            'name' => $user['name'],
            'iat'  => $now,
            'exp'  => $now + $this->accessTtl,
        ]);

        $refreshToken = bin2hex(random_bytes(32));
        $this->refreshTokens->create((int) $user['id'], self::hash($refreshToken), $now + $this->refreshTtl);

        return [
            'user'          => ['id' => (int) $user['id'], 'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']],
            'access_token'  => $accessToken,
            'expires_in'    => $this->accessTtl,
            'refresh_token' => $refreshToken,
        ];
    }

    private static function hash(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }
}
