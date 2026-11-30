<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\AuditLogRepository;
use App\Repositories\TaskRepository;
use App\Repositories\UserRepository;
use App\Security\SecurityLog;
use App\Validation\TaskValidator;

/**
 * Task CRUD with role-based access:
 *  - user:  sees and manages only their own tasks (403 otherwise)
 *  - admin: sees and manages everyone's tasks; every admin write is audit-logged
 */
final class TaskController
{
    public function __construct(
        private readonly TaskRepository $tasks,
        private readonly UserRepository $users,
        private readonly AuditLogRepository $audit,
    ) {
    }

    public function index(Request $request): Response
    {
        $query = TaskValidator::listQuery($request->query);
        $user = $request->user;

        if (self::isAdmin($user)) {
            $ownerFilter = $query['user_id'];
        } else {
            if ($query['user_id'] !== null && $query['user_id'] !== $user['id']) {
                throw HttpException::forbidden("You can only view your own tasks.");
            }
            $ownerFilter = $user['id'];
        }

        $result = $this->tasks->paginate($ownerFilter, $query['status'], $query['page'], $query['per_page']);

        return Response::json([
            'data' => $result['rows'],
            'meta' => [
                'page'        => $query['page'],
                'per_page'    => $query['per_page'],
                'total'       => $result['total'],
                'total_pages' => (int) ceil($result['total'] / $query['per_page']),
            ],
        ]);
    }

    public function show(Request $request): Response
    {
        return Response::json(['data' => $this->authorizedTask($request)]);
    }

    public function store(Request $request): Response
    {
        $data = TaskValidator::validate($request->json(), TaskValidator::MODE_CREATE);
        $data['user_id'] = $this->resolveOwner($request, $data['user_id'] ?? null);

        $task = $this->tasks->find($this->tasks->create($data));
        $this->auditIfAdmin($request, 'task.created', $task['id'], ['owner_id' => $task['user_id'], 'title' => $task['title']]);

        return Response::json(['data' => $task], 201)->withHeader('Location', "/api/tasks/{$task['id']}");
    }

    /** PUT replaces the editable fields; PATCH changes only the fields sent. */
    public function update(Request $request): Response
    {
        $existing = $this->authorizedTask($request);
        $mode = $request->method === 'PUT' ? TaskValidator::MODE_REPLACE : TaskValidator::MODE_PATCH;
        $data = TaskValidator::validate($request->json(), $mode);
        if (array_key_exists('user_id', $data)) {
            $data['user_id'] = $this->resolveOwner($request, $data['user_id']);
        }

        $this->tasks->update($existing['id'], $data);
        $task = $this->tasks->find($existing['id']);

        $changed = array_keys(array_filter(
            $data,
            static fn ($value, string $field): bool => $existing[$field] !== $value,
            ARRAY_FILTER_USE_BOTH,
        ));
        $this->auditIfAdmin($request, 'task.updated', $task['id'], ['owner_id' => $task['user_id'], 'changed' => $changed]);

        return Response::json(['data' => $task]);
    }

    public function destroy(Request $request): Response
    {
        $task = $this->authorizedTask($request);
        $this->tasks->delete($task['id']);
        $this->auditIfAdmin($request, 'task.deleted', $task['id'], ['owner_id' => $task['user_id'], 'title' => $task['title']]);

        return Response::noContent();
    }

    /** Loads the task from the route and enforces ownership: 404 if missing, 403 if not yours. */
    private function authorizedTask(Request $request): array
    {
        $task = $this->tasks->find($request->routeId());
        if ($task === null) {
            throw HttpException::notFound('Task not found.');
        }
        if (!self::isAdmin($request->user) && $task['user_id'] !== $request->user['id']) {
            SecurityLog::event('access_denied', ['user_id' => $request->user['id'], 'task_id' => $task['id'], 'ip' => $request->clientIp]);
            throw HttpException::forbidden('You can only access your own tasks.');
        }

        return $task;
    }

    /** Users always own what they create; admins may assign any existing user. */
    private function resolveOwner(Request $request, ?int $requestedOwner): int
    {
        $user = $request->user;
        if ($requestedOwner === null || $requestedOwner === $user['id']) {
            return $user['id'];
        }
        if (!self::isAdmin($user)) {
            throw HttpException::forbidden('You can only assign tasks to yourself.');
        }
        if ($this->users->findById($requestedOwner) === null) {
            throw HttpException::validation(['user_id' => 'Owner does not exist.']);
        }

        return $requestedOwner;
    }

    /** @param array<string, mixed> $details */
    private function auditIfAdmin(Request $request, string $action, int $taskId, array $details): void
    {
        if (self::isAdmin($request->user)) {
            $this->audit->record($request->user['id'], $action, 'task', $taskId, $details);
        }
    }

    /** @param array<string, mixed>|null $user */
    private static function isAdmin(?array $user): bool
    {
        return ($user['role'] ?? null) === 'admin';
    }
}
