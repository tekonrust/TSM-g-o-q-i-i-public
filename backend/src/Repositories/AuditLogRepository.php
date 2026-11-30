<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class AuditLogRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** @param array<string, mixed> $details */
    public function record(int $actorId, string $action, string $entityType, int $entityId, array $details = []): void
    {
        $this->db->prepare(
            'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, details)
             VALUES (:actor, :action, :type, :entity, :details)'
        )->execute([
            'actor'   => $actorId,
            'action'  => $action,
            'type'    => $entityType,
            'entity'  => $entityId,
            'details' => $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE),
        ]);
    }

    /** @return list<array<string, mixed>> Newest first (primary key order, no sort needed). */
    public function latest(int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            'SELECT a.id, a.action, a.entity_type, a.entity_id, a.details, a.created_at,
                    u.id AS actor_id, u.name AS actor_name
               FROM audit_logs a JOIN users u ON u.id = a.actor_user_id
              ORDER BY a.id DESC LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return array_map(static fn (array $row): array => [
            'id'          => (int) $row['id'],
            'action'      => $row['action'],
            'entity_type' => $row['entity_type'],
            'entity_id'   => (int) $row['entity_id'],
            'details'     => $row['details'] === null ? null : json_decode($row['details'], true),
            'actor'       => ['id' => (int) $row['actor_id'], 'name' => $row['actor_name']],
            'created_at'  => gmdate('c', strtotime($row['created_at'] . ' UTC')),
        ], $stmt->fetchAll());
    }
}
