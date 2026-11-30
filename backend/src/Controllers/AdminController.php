<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Request;
use App\Http\Response;
use App\Repositories\AuditLogRepository;
use App\Repositories\UserRepository;

/** Admin-only endpoints. Role is enforced by the route middleware in App. */
final class AdminController
{
    public function __construct(private readonly UserRepository $users, private readonly AuditLogRepository $audit)
    {
    }

    public function users(Request $request): Response
    {
        return Response::json(['data' => $this->users->listWithTaskCounts()]);
    }

    public function auditLogs(Request $request): Response
    {
        $limit = filter_var($request->query['limit'] ?? 50, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 200]]);

        return Response::json(['data' => $this->audit->latest($limit === false ? 50 : $limit)]);
    }
}
