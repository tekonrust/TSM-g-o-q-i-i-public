<?php

declare(strict_types=1);

namespace App\Auth;

use App\Http\HttpException;
use App\Http\Request;
use App\Repositories\UserRepository;

/** Resolves the current user from the Bearer access token, or fails with 401. */
final class Authenticator
{
    public function __construct(private readonly Jwt $jwt, private readonly UserRepository $users)
    {
    }

    /** @return array{id:int, name:string, email:string, role:string} */
    public function authenticate(Request $request): array
    {
        $token = $request->bearerToken();
        if ($token === null) {
            throw HttpException::unauthorized();
        }
        try {
            $claims = $this->jwt->decode($token);
        } catch (InvalidTokenException $e) {
            throw HttpException::unauthorized($e->getMessage());
        }

        // Re-read the user so role changes and deleted accounts take effect
        // immediately instead of when the token expires (one PK lookup).
        $user = $this->users->findById((int) ($claims['sub'] ?? 0));
        if ($user === null) {
            throw HttpException::unauthorized('Account no longer exists.');
        }
        $user['id'] = (int) $user['id'];

        return $user;
    }
}
