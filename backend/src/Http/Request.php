<?php

declare(strict_types=1);

namespace App\Http;

use JsonException;

final class Request
{
    /** @var array<string, string> Route parameters, e.g. ['id' => '5']. */
    public array $params = [];

    /** @var array{id:int, name:string, email:string, role:string}|null Set by the auth middleware. */
    public ?array $user = null;

    /** Resolved by App from REMOTE_ADDR, or X-Forwarded-For when TRUST_PROXY is on. */
    public string $clientIp = '';

    /** True when the original request used HTTPS (directly or via a trusted proxy). */
    public bool $secure = false;

    /**
     * @param array<string, mixed>  $query
     * @param array<string, string> $headers Lower-cased header names.
     * @param array<string, string> $cookies
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        private readonly array $headers = [],
        private readonly string $body = '',
        public readonly array $cookies = [],
        public readonly string $remoteAddr = '127.0.0.1',
        public readonly bool $https = false,
    ) {
        $this->clientIp = $remoteAddr;
        $this->secure = $https;
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
            }
        }
        // Apache can hide the Authorization header from PHP; recover it.
        if (!isset($headers['authorization'])) {
            $auth = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
            if ($auth === null && function_exists('getallheaders')) {
                $auth = array_change_key_case(getallheaders() ?: [])['authorization'] ?? null;
            }
            if ($auth !== null) {
                $headers['authorization'] = (string) $auth;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = $path === '/' ? '/' : rtrim($path, '/');

        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $path,
            $_GET,
            $headers,
            (string) file_get_contents('php://input'),
            $_COOKIE,
            (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
            !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function bearerToken(): ?string
    {
        $header = $this->header('authorization');
        if ($header !== null && preg_match('/^Bearer\s+(\S+)$/i', $header, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    public const MAX_BODY_BYTES = 65536;

    /** @return array<string, mixed> Decoded JSON object body ([] when empty). */
    public function json(): array
    {
        if (trim($this->body) === '') {
            return [];
        }
        if (strlen($this->body) > self::MAX_BODY_BYTES) {
            throw new HttpException(413, 'Request body is too large.');
        }
        // Only accept real JSON requests. A cross-site <form> can send text/plain
        // without a CORS preflight; requiring application/json blocks that.
        if (!str_starts_with(strtolower((string) $this->header('content-type')), 'application/json')) {
            throw new HttpException(415, 'Send the request body as application/json.');
        }
        try {
            $data = json_decode($this->body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw HttpException::badRequest('Request body must be valid JSON.');
        }
        if (!is_array($data) || array_is_list($data) && $data !== []) {
            throw HttpException::badRequest('Request body must be a JSON object.');
        }

        return $data;
    }

    public function routeId(): int
    {
        return (int) ($this->params['id'] ?? 0);
    }
}
