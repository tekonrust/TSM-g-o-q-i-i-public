<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

/**
 * Reads configuration from real environment variables, optionally seeded from
 * a .env file for local development. Real env vars win, so Docker/cloud
 * configuration never has to touch files baked into the image.
 */
final class Config
{
    /** @param array<string, string> $values */
    public function __construct(private array $values)
    {
    }

    public static function fromEnvironment(?string $envFile = null): self
    {
        $values = [];

        if ($envFile !== null && is_readable($envFile)) {
            foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$key, $value] = explode('=', $line, 2);
                // Strip inline comments ("value   # comment") and quotes.
                $value = trim((string) preg_replace('/\s+#.*$/', '', $value));
                $values[trim($key)] = trim($value, "\"'");
            }
        }

        foreach (getenv() as $key => $value) {
            $values[$key] = $value;
        }

        return new self($values);
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $value = $this->values[$key] ?? null;

        return ($value === null || $value === '') ? $default : $value;
    }

    public function require(string $key): string
    {
        $value = $this->get($key);
        if ($value === null) {
            throw new RuntimeException("Missing required configuration value: {$key}");
        }

        return $value;
    }

    public function int(string $key, int $default): int
    {
        $value = $this->get($key);

        return $value === null ? $default : (int) $value;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key);

        return $value === null ? $default : filter_var($value, FILTER_VALIDATE_BOOL);
    }
}
