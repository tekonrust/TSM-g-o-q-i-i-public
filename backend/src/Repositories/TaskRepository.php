<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class TaskRepository
{
    private const COLUMNS = 't.id, t.user_id, t.title, t.description, t.status, t.priority, t.due_date,
                             t.created_at, t.updated_at, u.name AS owner_name, u.email AS owner_email';

    /** Columns a caller is allowed to write. Anything else is dropped. */
    private const WRITABLE = ['user_id', 'title', 'description', 'status', 'priority', 'due_date'];

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Task 3, queries 1 and 2: a user's tasks (optionally by status) and the
     * admin view of all tasks with owner info. Same statement, different WHERE.
     * Sorted by id DESC so InnoDB can read the secondary index in order.
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(?int $userId, ?string $status, int $page, int $perPage): array
    {
        $where = [];
        $params = [];
        if ($userId !== null) {
            $where[] = 't.user_id = :user_id';
            $params['user_id'] = $userId;
        }
        if ($status !== null) {
            $where[] = 't.status = :status';
            $params['status'] = $status;
        }
        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

        $count = $this->db->prepare("SELECT COUNT(*) FROM tasks t {$whereSql}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $stmt = $this->db->prepare(
            'SELECT ' . self::COLUMNS . "
               FROM tasks t
               JOIN users u ON u.id = t.user_id
               {$whereSql}
              ORDER BY t.id DESC
              LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();

        return ['rows' => array_map(self::present(...), $stmt->fetchAll()), 'total' => $total];
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT ' . self::COLUMNS . ' FROM tasks t JOIN users u ON u.id = t.user_id WHERE t.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ? self::present($row) : null;
    }

    /** @param array<string, mixed> $data Validated values; must include user_id and title. */
    public function create(array $data): int
    {
        $data = array_intersect_key($data, array_flip(self::WRITABLE));
        $columns = array_keys($data);
        $sql = sprintf(
            'INSERT INTO tasks (%s) VALUES (%s)',
            implode(', ', $columns),
            implode(', ', array_map(static fn (string $c): string => ":{$c}", $columns)),
        );
        $this->db->prepare($sql)->execute($data);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $data Validated values to change. */
    public function update(int $id, array $data): void
    {
        $data = array_intersect_key($data, array_flip(self::WRITABLE));
        if ($data === []) {
            return;
        }
        $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", array_keys($data)));
        $this->db->prepare("UPDATE tasks SET {$sets} WHERE id = :id")->execute($data + ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM tasks WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * Maps a DB row to the API representation.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function present(array $row): array
    {
        return [
            'id'          => (int) $row['id'],
            'title'       => $row['title'],
            'description' => $row['description'],
            'status'      => $row['status'],
            'priority'    => $row['priority'],
            'due_date'    => $row['due_date'],
            'user_id'     => (int) $row['user_id'],
            'owner'       => ['id' => (int) $row['user_id'], 'name' => $row['owner_name'], 'email' => $row['owner_email']],
            'created_at'  => gmdate('c', strtotime($row['created_at'] . ' UTC')),
            'updated_at'  => gmdate('c', strtotime($row['updated_at'] . ' UTC')),
        ];
    }
}
