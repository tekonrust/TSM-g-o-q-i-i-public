<?php

declare(strict_types=1);

namespace App\Validation;

use App\Http\HttpException;

final class UserValidator
{
    /**
     * @param array<string, mixed> $input
     * @return array{name:string, email:string, password:string}
     */
    public static function registration(array $input): array
    {
        $errors = [];

        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        if ($name === '') {
            $errors['name'] = 'Name is required.';
        } elseif (mb_strlen($name) > 100) {
            $errors['name'] = 'Name must be 100 characters or fewer.';
        }

        $email = self::email($input, $errors);

        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            $errors['password'] = 'Password must be at least 8 characters and include a letter and a number.';
        } elseif (strlen($password) > 72) {
            // bcrypt only uses the first 72 bytes; reject rather than silently truncate.
            $errors['password'] = 'Password must be 72 characters or fewer.';
        }

        if ($errors !== []) {
            throw HttpException::validation($errors);
        }

        return ['name' => $name, 'email' => $email, 'password' => $password];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{email:string, password:string}
     */
    public static function login(array $input): array
    {
        $errors = [];
        $email = self::email($input, $errors);
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        if ($password === '') {
            $errors['password'] = 'Password is required.';
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }

        return ['email' => $email, 'password' => $password];
    }

    /**
     * @param array<string, mixed>  $input
     * @param array<string, string> $errors
     */
    private static function email(array $input, array &$errors): string
    {
        $email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 255) {
            $errors['email'] = 'Enter a valid email address.';
        }

        return $email;
    }
}
