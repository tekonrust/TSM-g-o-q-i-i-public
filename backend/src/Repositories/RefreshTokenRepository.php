<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class RefreshTokenRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function create(int $userId, string $tokenHash, int $expiresAt): void
    {
        $this->db->prepare(
            'INSERT INTO refresh_tokens (user_id, token_hash, expires_at) VALUES (:user_id, :hash, FROM_UNIXTIME(:expires_at))'
        )->execute(['user_id' => $userId, 'hash' => $tokenHash, 'expires_at' => $expiresAt]);
    }

    /** @return array{id:int, user_id:int, expired:int, revoked:int}|null */
    public function findByHash(string $tokenHash): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, user_id,
                    expires_at <= UTC_TIMESTAMP() AS expired,
                    revoked_at IS NOT NULL        AS revoked
               FROM refresh_tokens WHERE token_hash = :hash'
        );
        $stmt->execute(['hash' => $tokenHash]);

        return $stmt->fetch() ?: null;
    }

    /** Revokes one token; returns false if it was already revoked (race-safe). */
    public function revoke(int $id): bool
    {
        $stmt = $this->db->prepare('UPDATE refresh_tokens SET revoked_at = UTC_TIMESTAMP() WHERE id = :id AND revoked_at IS NULL');
        $stmt->execute(['id' => $id]);

        return $stmt->rowCount() === 1;
    }

    public function revokeAllForUser(int $userId): void
    {
        $this->db->prepare('UPDATE refresh_tokens SET revoked_at = UTC_TIMESTAMP() WHERE user_id = :user_id AND revoked_at IS NULL')
            ->execute(['user_id' => $userId]);
    }

    /** Housekeeping: drop tokens that expired more than a day ago. */
    public function purgeExpired(): int
    {
        return (int) $this->db->exec('DELETE FROM refresh_tokens WHERE expires_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
    }
}
