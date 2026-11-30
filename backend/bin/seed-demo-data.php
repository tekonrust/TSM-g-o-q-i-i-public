<?php

declare(strict_types=1);

/**
 * Bulk-generates users and tasks so EXPLAIN output reflects realistic data
 * volumes (Task 3). Uses the DB_* settings from .env / environment.
 *
 *   php bin/seed-demo-data.php [users=500] [tasksPerUser=200]
 *
 * Run it against a scratch database, not one you care about.
 */

require __DIR__ . '/../vendor/autoload.php';

$config = App\Config::fromEnvironment(__DIR__ . '/../.env');
$db = App\Database::connect($config);

$userCount = (int) ($argv[1] ?? 500);
$tasksPerUser = (int) ($argv[2] ?? 200);
$hash = password_hash('Demo@12345', PASSWORD_DEFAULT);
$statuses = ['todo', 'todo', 'in-progress', 'done', 'done', 'done'];   // skewed like real backlogs
$priorities = ['low', 'medium', 'medium', 'high'];

$start = microtime(true);
$runId = bin2hex(random_bytes(3));
$db->beginTransaction();

$userStmt = $db->prepare('INSERT INTO users (role_id, name, email, password_hash) VALUES (2, :name, :email, :hash)');
$userIds = [];
for ($i = 1; $i <= $userCount; $i++) {
    $userStmt->execute(['name' => "Demo User {$i}", 'email' => "demo{$i}_{$runId}@example.com", 'hash' => $hash]);
    $userIds[] = (int) $db->lastInsertId();
}

// Multi-row inserts in batches of 1,000 are far faster than row-by-row.
$batch = [];
$flush = static function () use (&$batch, $db): void {
    if ($batch === []) {
        return;
    }
    $placeholders = implode(',', array_fill(0, count($batch), '(?,?,?,?,?,?,?)'));
    $db->prepare("INSERT INTO tasks (user_id, title, description, status, priority, due_date, created_at) VALUES {$placeholders}")
        ->execute(array_merge(...$batch));
    $batch = [];
};

foreach ($userIds as $userId) {
    for ($t = 1; $t <= $tasksPerUser; $t++) {
        $batch[] = [
            $userId,
            "Generated task {$t} for user {$userId}",
            random_int(0, 2) === 0 ? null : 'Generated description for load testing.',
            $statuses[array_rand($statuses)],
            $priorities[array_rand($priorities)],
            random_int(0, 3) === 0 ? null : date('Y-m-d', strtotime(random_int(-30, 60) . ' days')),
            date('Y-m-d H:i:s', time() - random_int(0, 365 * 86400)),
        ];
        if (count($batch) === 1000) {
            $flush();
        }
    }
}
$flush();
$db->commit();
$db->exec('ANALYZE TABLE users, tasks');

printf("Inserted %d users and %d tasks in %.1fs\n", $userCount, $userCount * $tasksPerUser, microtime(true) - $start);
