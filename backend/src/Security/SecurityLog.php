<?php

declare(strict_types=1);

namespace App\Security;

/**
 * Structured security events (OWASP A09) written as one JSON line each to the
 * PHP error log, i.e. stderr in Docker, where a log shipper can alert on them.
 * Never pass passwords or tokens in $context.
 */
final class SecurityLog
{
    /** @param array<string, scalar|null> $context */
    public static function event(string $event, array $context = []): void
    {
        error_log('[security] ' . json_encode(['event' => $event, 'at' => gmdate('c')] + $context, JSON_UNESCAPED_SLASHES));
    }
}
