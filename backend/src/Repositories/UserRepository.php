<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class UserRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** @return array{id:int, name:string, email:string, role:string, password_hash:string}|null */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.id, u.name, u.email, u.password_hash, r.name AS role
               FROM users u JOIN roles r ON r.id = u.role_id
              WHERE u.email = :email'
        );
        $stmt->execute(['email' => $email]);

        return $stmt->fetch() ?: null;
    }

    /** @return array{id:int, name:string, email:string, role:string}|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.id, u.name, u.email, r.name AS role
               FROM users u JOIN roles r ON r.id = u.role_id
              WHERE u.id = :id'
        );
        $stmt->execute(['id' => $id]);

        return $stmt->fetch() ?: null;
    }

    public function create(string $name, string $email, string $passwordHash, string $role = 'user'): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO users (role_id, name, email, password_hash)
             SELECT r.id, :name, :email, :hash FROM roles r WHERE r.name = :role'
        );
        $stmt->execute(['name' => $name, 'email' => $email, 'hash' => $passwordHash, 'role' => $role]);

        return (int) $this->db->lastInsertId();
    }

    public function updatePasswordHash(int $id, string $hash): void
    {
        $this->db->prepare('UPDATE users SET password_hash = :hash WHERE id = :id')
            ->execute(['hash' => $hash, 'id' => $id]);
    }

    /**
     * Task 3, query 3: every user with task counts per status (admin dashboard).
     * Aggregates tasks first using the covering index (user_id, status), then
     * joins the much smaller per-user result to users.
     *
     * @return list<array<string, mixed>>
     */
    public function listWithTaskCounts(): array
    {
        $sql = <<<'SQL'
            SELECT u.id, u.name, u.email, r.name AS role,
                   COALESCE(c.total, 0)       AS total_tasks,
                   COALESCE(c.todo, 0)        AS todo,
                   COALESCE(c.in_progress, 0) AS in_progress,
                   COALESCE(c.done, 0)        AS done
              FROM users u
              JOIN roles r ON r.id = u.role_id
              LEFT JOIN (
                    SELECT user_id,
                           COUNT(*)                     AS total,
                           SUM(status = 'todo')         AS todo,
                           SUM(status = 'in-progress')  AS in_progress,
                           SUM(status = 'done')         AS done
                      FROM tasks
                     GROUP BY user_id
                   ) c ON c.user_id = u.id
             ORDER BY u.name, u.id
            SQL;

        return array_map(static fn (array $row): array => [
            'id'    => (int) $row['id'],
            'name'  => $row['name'],
            'email' => $row['email'],
            'role'  => $row['role'],
            'task_counts' => [
                'total'       => (int) $row['total_tasks'],
                'todo'        => (int) $row['todo'],
                'in-progress' => (int) $row['in_progress'],
                'done'        => (int) $row['done'],
            ],
        ], $this->db->query($sql)->fetchAll());
    }
}
