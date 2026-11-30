<?php

declare(strict_types=1);

namespace App\Security;

use App\Http\HttpException;
use PDO;

/**
 * Sliding-window counter stored in MySQL, so limits hold across PHP workers
 * and containers without adding Redis. Fine at this scale; at high traffic
 * the same interface would move to Redis INCR/EXPIRE.
 */
final class RateLimiter
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** Seconds until the bucket drops below $max events, or null if it is under the limit. */
    public function retryAfter(string $bucket, int $max, int $windowSeconds): ?int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) AS hits, TIMESTAMPDIFF(SECOND, MIN(created_at), UTC_TIMESTAMP()) AS age
               FROM rate_limit_events
              WHERE bucket = :bucket AND created_at > UTC_TIMESTAMP() - INTERVAL :window SECOND'
        );
        $stmt->bindValue('bucket', $bucket);
        $stmt->bindValue('window', $windowSeconds, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch();

        if ((int) $row['hits'] < $max) {
            return null;
        }

        return max(1, $windowSeconds - (int) $row['age']);
    }

    public function hit(string $bucket): void
    {
        $this->db->prepare('INSERT INTO rate_limit_events (bucket) VALUES (:bucket)')->execute(['bucket' => $bucket]);
        if (random_int(1, 100) === 1) {
            // Occasional housekeeping instead of a cron job.
            $this->db->exec('DELETE FROM rate_limit_events WHERE created_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
        }
    }

    public function clear(string $bucket): void
    {
        $this->db->prepare('DELETE FROM rate_limit_events WHERE bucket = :bucket')->execute(['bucket' => $bucket]);
    }

    /** Throws 429 when over the limit; otherwise counts this event. */
    public function consume(string $bucket, int $max, int $windowSeconds, string $message): void
    {
        $retryAfter = $this->retryAfter($bucket, $max, $windowSeconds);
        if ($retryAfter !== null) {
            SecurityLog::event('rate_limited', ['bucket' => strtok($bucket, ':')]);
            throw HttpException::tooManyRequests($message, $retryAfter);
        }
        $this->hit($bucket);
    }
}
