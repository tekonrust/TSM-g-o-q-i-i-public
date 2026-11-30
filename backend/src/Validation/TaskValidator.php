<?php

declare(strict_types=1);

namespace App\Validation;

use App\Http\HttpException;
use DateTimeImmutable;

/**
 * Validates and normalises task input. Unknown fields are ignored, so the
 * client can never write columns like id or created_at.
 */
final class TaskValidator
{
    public const STATUSES   = ['todo', 'in-progress', 'done'];
    public const PRIORITIES = ['low', 'medium', 'high'];

    public const MODE_CREATE  = 'create';   // POST: title required, defaults for the rest
    public const MODE_REPLACE = 'replace';  // PUT: full representation required
    public const MODE_PATCH   = 'patch';    // PATCH: only the fields sent are validated

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed> Clean values keyed by column name.
     */
    public static function validate(array $input, string $mode = self::MODE_CREATE): array
    {
        $partial = $mode === self::MODE_PATCH;
        $errors = [];
        $clean = [];
        $has = static fn (string $key): bool => array_key_exists($key, $input);

        if ($has('title') || !$partial) {
            $title = is_string($input['title'] ?? null) ? trim($input['title']) : '';
            if ($title === '') {
                $errors['title'] = 'Title is required.';
            } elseif (mb_strlen($title) > 200) {
                $errors['title'] = 'Title must be 200 characters or fewer.';
            } else {
                $clean['title'] = $title;
            }
        }

        if ($has('description')) {
            $description = $input['description'];
            if ($description !== null && !is_string($description)) {
                $errors['description'] = 'Description must be text.';
            } elseif (is_string($description) && mb_strlen($description) > 5000) {
                $errors['description'] = 'Description must be 5000 characters or fewer.';
            } else {
                $description = is_string($description) ? trim($description) : null;
                $clean['description'] = $description === '' ? null : $description;
            }
        } elseif (!$partial) {
            $clean['description'] = null;
        }

        foreach (['status' => self::STATUSES, 'priority' => self::PRIORITIES] as $field => $allowed) {
            if ($has($field)) {
                if (!in_array($input[$field], $allowed, true)) {
                    $errors[$field] = ucfirst($field) . ' must be one of: ' . implode(', ', $allowed) . '.';
                } else {
                    $clean[$field] = $input[$field];
                }
            } elseif ($mode === self::MODE_REPLACE) {
                $errors[$field] = ucfirst($field) . ' is required.';
            } elseif ($mode === self::MODE_CREATE) {
                $clean[$field] = $field === 'status' ? 'todo' : 'medium';
            }
        }

        if ($has('due_date')) {
            $due = $input['due_date'];
            if ($due === null || $due === '') {
                $clean['due_date'] = null;
            } elseif (!is_string($due) || !self::isDate($due)) {
                $errors['due_date'] = 'Due date must be a valid date in YYYY-MM-DD format.';
            } else {
                $clean['due_date'] = $due;
            }
        } elseif (!$partial) {
            $clean['due_date'] = null;
        }

        if ($has('user_id')) {
            $userId = filter_var($input['user_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($userId === false) {
                $errors['user_id'] = 'Owner must be a valid user id.';
            } else {
                $clean['user_id'] = $userId;
            }
        }

        if ($partial && $clean === [] && $errors === []) {
            throw HttpException::badRequest('Provide at least one field to update.');
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }

        return $clean;
    }

    /**
     * Validates list query parameters (?status=&page=&per_page=&user_id=).
     *
     * @param array<string, mixed> $query
     * @return array{status:?string, page:int, per_page:int, user_id:?int}
     */
    public static function listQuery(array $query): array
    {
        $errors = [];

        $status = $query['status'] ?? null;
        if ($status === '' || $status === 'all') {
            $status = null;
        }
        if ($status !== null && !in_array($status, self::STATUSES, true)) {
            $errors['status'] = 'Status must be one of: ' . implode(', ', self::STATUSES) . '.';
        }

        $page = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($page === false) {
            $errors['page'] = 'Page must be a positive integer.';
        }

        $perPage = filter_var($query['per_page'] ?? 10, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($perPage === false) {
            $errors['per_page'] = 'per_page must be between 1 and 100.';
        }

        $userId = null;
        if (isset($query['user_id']) && $query['user_id'] !== '') {
            $userId = filter_var($query['user_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($userId === false) {
                $errors['user_id'] = 'user_id must be a positive integer.';
            }
        }

        if ($errors !== []) {
            throw HttpException::validation($errors);
        }

        return ['status' => $status, 'page' => $page, 'per_page' => $perPage, 'user_id' => $userId ?: null];
    }

    public static function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
