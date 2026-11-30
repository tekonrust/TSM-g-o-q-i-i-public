<?php

declare(strict_types=1);

namespace App\Http;

use RuntimeException;

/** An error that maps directly to an HTTP status code and JSON error body. */
final class HttpException extends RuntimeException
{
    /** @param array<string, string> $fields Field-level validation messages. */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $fields = [],
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message, $status);
    }

    public static function badRequest(string $message): self
    {
        return new self(400, $message);
    }

    public static function unauthorized(string $message = 'Authentication required.'): self
    {
        return new self(401, $message);
    }

    public static function forbidden(string $message = 'You do not have permission to do this.'): self
    {
        return new self(403, $message);
    }

    public static function notFound(string $message = 'Not found.'): self
    {
        return new self(404, $message);
    }

    public static function conflict(string $message): self
    {
        return new self(409, $message);
    }

    public static function tooManyRequests(string $message, int $retryAfter): self
    {
        return new self(429, $message, [], $retryAfter);
    }

    /** @param array<string, string> $fields */
    public static function validation(array $fields): self
    {
        return new self(422, 'Some fields are invalid.', $fields);
    }
}
