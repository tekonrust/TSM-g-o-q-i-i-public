<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\AuthService;
use App\Http\Request;
use App\Http\Response;
use App\Validation\UserValidator;

final class AuthController
{
    public const REFRESH_COOKIE = 'refresh_token';

    public function __construct(
        private readonly AuthService $auth,
        private readonly int $refreshTtl,
        private readonly bool $secureCookies,
    ) {
    }

    public function register(Request $request): Response
    {
        return $this->sessionResponse($this->auth->register(UserValidator::registration($request->json())), 201, $request);
    }

    public function login(Request $request): Response
    {
        return $this->sessionResponse($this->auth->login(UserValidator::login($request->json()), $request->clientIp), 200, $request);
    }

    public function refresh(Request $request): Response
    {
        return $this->sessionResponse($this->auth->refresh($request->cookies[self::REFRESH_COOKIE] ?? null), 200, $request);
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout($request->cookies[self::REFRESH_COOKIE] ?? null);

        return Response::noContent()->withCookie(self::REFRESH_COOKIE, '', $this->cookieOptions(time() - 3600, $request));
    }

    public function me(Request $request): Response
    {
        return Response::json(['user' => $request->user]);
    }

    /** @param array{user: array<string, mixed>, access_token: string, expires_in: int, refresh_token: string} $session */
    private function sessionResponse(array $session, int $status, Request $request): Response
    {
        // The refresh token goes only into an HttpOnly cookie, never the JSON body,
        // so page JavaScript (and therefore XSS) can't read it.
        return Response::json([
            'user'         => $session['user'],
            'access_token' => $session['access_token'],
            'token_type'   => 'Bearer',
            'expires_in'   => $session['expires_in'],
        ], $status)->withCookie(
            self::REFRESH_COOKIE,
            $session['refresh_token'],
            $this->cookieOptions(time() + $this->refreshTtl, $request),
        );
    }

    /** @return array<string, mixed> */
    private function cookieOptions(int $expires, Request $request): array
    {
        return [
            'expires'  => $expires,
            'path'     => '/api/auth',   // sent only to the auth endpoints
            'httponly' => true,
            // Always Secure over HTTPS; COOKIE_SECURE forces it even if HTTPS isn't detected.
            'secure'   => $this->secureCookies || $request->secure,
            'samesite' => 'Strict',
        ];
    }
}
