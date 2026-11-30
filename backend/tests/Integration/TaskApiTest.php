<?php

declare(strict_types=1);

namespace Tests\Integration;

final class TaskApiTest extends ApiTestCase
{
    public function testCrudLifecycle(): void
    {
        [$token] = $this->registerUser('crud');

        $created = $this->call('POST', '/api/tasks', ['title' => 'Write tests', 'priority' => 'high', 'due_date' => '2030-01-15'], $token);
        $this->assertSame(201, $created['status']);
        $task = $created['json']['data'];
        $this->assertSame('todo', $task['status']);
        $this->assertSame("/api/tasks/{$task['id']}", $created['headers']['location']);

        $this->assertSame('Write tests', $this->call('GET', "/api/tasks/{$task['id']}", null, $token)['json']['data']['title']);

        $patched = $this->call('PATCH', "/api/tasks/{$task['id']}", ['status' => 'in-progress'], $token);
        $this->assertSame('in-progress', $patched['json']['data']['status']);
        $this->assertSame('high', $patched['json']['data']['priority'], 'PATCH must not touch other fields');

        $this->assertSame(422, $this->call('PUT', "/api/tasks/{$task['id']}", ['title' => 'Only title'], $token)['status']);
        $put = $this->call('PUT', "/api/tasks/{$task['id']}", ['title' => 'Renamed', 'status' => 'done', 'priority' => 'low'], $token);
        $this->assertSame(200, $put['status']);
        $this->assertNull($put['json']['data']['due_date'], 'PUT resets omitted optional fields');

        $this->assertSame(204, $this->call('DELETE', "/api/tasks/{$task['id']}", null, $token)['status']);
        $this->assertSame(404, $this->call('GET', "/api/tasks/{$task['id']}", null, $token)['status']);
    }

    public function testFilteringAndPagination(): void
    {
        [$token] = $this->registerUser('page');
        foreach (['todo', 'todo', 'todo', 'done', 'in-progress'] as $i => $status) {
            $this->call('POST', '/api/tasks', ['title' => "Task {$i}", 'status' => $status], $token);
        }

        $page1 = $this->call('GET', '/api/tasks?status=todo&per_page=2&page=1', null, $token)['json'];
        $this->assertCount(2, $page1['data']);
        $this->assertSame(['page' => 1, 'per_page' => 2, 'total' => 3, 'total_pages' => 2], $page1['meta']);
        $this->assertSame('Task 2', $page1['data'][0]['title'], 'Newest first');

        $page2 = $this->call('GET', '/api/tasks?status=todo&per_page=2&page=2', null, $token)['json'];
        $this->assertCount(1, $page2['data']);

        $all = $this->call('GET', '/api/tasks', null, $token)['json'];
        $this->assertSame(5, $all['meta']['total']);

        $this->assertSame(422, $this->call('GET', '/api/tasks?status=bogus', null, $token)['status']);
    }

    public function testUsersCannotSeeOrChangeEachOthersTasks(): void
    {
        [$aliceToken, $alice] = $this->registerUser('alice');
        [$bobToken] = $this->registerUser('bob');
        $taskId = $this->call('POST', '/api/tasks', ['title' => 'Alice only'], $aliceToken)['json']['data']['id'];

        $this->assertSame(403, $this->call('GET', "/api/tasks/{$taskId}", null, $bobToken)['status']);
        $this->assertSame(403, $this->call('PATCH', "/api/tasks/{$taskId}", ['status' => 'done'], $bobToken)['status']);
        $this->assertSame(403, $this->call('DELETE', "/api/tasks/{$taskId}", null, $bobToken)['status']);
        $this->assertSame(403, $this->call('GET', "/api/tasks?user_id={$alice['id']}", null, $bobToken)['status']);
        $this->assertSame(403, $this->call('POST', '/api/tasks', ['title' => 'x', 'user_id' => $alice['id']], $bobToken)['status']);
        $this->assertSame(0, $this->call('GET', '/api/tasks', null, $bobToken)['json']['meta']['total']);
        $this->assertSame(403, $this->call('GET', '/api/admin/users', null, $bobToken)['status']);
    }

    public function testAdminManagesAllTasksAndActionsAreAudited(): void
    {
        [$userToken, $user] = $this->registerUser('owned');
        $taskId = $this->call('POST', '/api/tasks', ['title' => 'Needs review'], $userToken)['json']['data']['id'];
        $admin = $this->adminToken();

        $list = $this->call('GET', "/api/tasks?user_id={$user['id']}", null, $admin)['json'];
        $this->assertSame([$taskId], array_column($list['data'], 'id'));
        $this->assertSame($user['name'], $list['data'][0]['owner']['name']);

        $this->assertSame(200, $this->call('PATCH', "/api/tasks/{$taskId}", ['priority' => 'high'], $admin)['status']);

        $assigned = $this->call('POST', '/api/tasks', ['title' => 'Assigned by admin', 'user_id' => $user['id']], $admin);
        $this->assertSame($user['id'], $assigned['json']['data']['user_id']);
        $this->assertSame(422, $this->call('POST', '/api/tasks', ['title' => 'x', 'user_id' => 99999999], $admin)['status']);

        $logs = $this->call('GET', '/api/admin/audit-logs?limit=10', null, $admin)['json']['data'];
        $this->assertContains(['task.updated', $taskId], array_map(fn ($l) => [$l['action'], $l['entity_id']], $logs));

        $users = $this->call('GET', '/api/admin/users', null, $admin)['json']['data'];
        $row = array_values(array_filter($users, fn ($u) => $u['id'] === $user['id']))[0];
        $this->assertSame(['total' => 2, 'todo' => 2, 'in-progress' => 0, 'done' => 0], $row['task_counts']);
    }
}
