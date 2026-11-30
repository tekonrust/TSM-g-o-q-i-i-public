# Database design and query optimization (Task 3)

MySQL 8.0, InnoDB, `utf8mb4`. The DDL lives in [`backend/database/01_schema.sql`](../backend/database/01_schema.sql); seed data in [`02_seed.sql`](../backend/database/02_seed.sql). Full raw EXPLAIN output is in [`explain-output.txt`](explain-output.txt).

## Entity relationships

```mermaid
erDiagram
    roles ||--o{ users : "has"
    users ||--o{ tasks : "owns"
    users ||--o{ refresh_tokens : "has sessions"
    users ||--o{ audit_logs : "performed"

    roles {
        tinyint id PK
        varchar name UK "admin | user"
    }
    users {
        int id PK
        tinyint role_id FK
        varchar name
        varchar email UK
        varchar password_hash "bcrypt via password_hash()"
        datetime created_at
        datetime updated_at
    }
    tasks {
        int id PK
        int user_id FK "owner, ON DELETE CASCADE"
        varchar title "max 200"
        text description "nullable"
        enum status "todo | in-progress | done"
        enum priority "low | medium | high"
        date due_date "nullable"
        datetime created_at
        datetime updated_at
    }
    refresh_tokens {
        int id PK
        int user_id FK
        char token_hash UK "SHA-256 of the token"
        datetime expires_at
        datetime revoked_at "nullable"
    }
    audit_logs {
        bigint id PK
        int actor_user_id FK
        varchar action "task.created / updated / deleted"
        varchar entity_type
        int entity_id
        json details
        datetime created_at
    }
```

## Design decisions

**Roles as a lookup table, not an ENUM on users.** A third role (say, "manager") becomes an `INSERT`, not a schema migration, and the FK guarantees every user has a real role. One user has one role, which is all the brief needs; many-to-many `user_roles` would be overengineering here.

**`status` and `priority` as ENUM.** The value sets are small, fixed by the spec, and each value is stored in 1 byte. The trade-off: adding a value needs `ALTER TABLE` (an instant, metadata-only change in MySQL 8 when appending to the end of the list). If statuses had to be user-configurable, I'd switch to a lookup table like `roles`.

**Constraints do real work.** `NOT NULL` on everything required, `UNIQUE(email)` enforces one account per email even under concurrent registrations (the app's "already exists" check is just a friendlier message), and `ON DELETE CASCADE` from users removes their tasks and sessions. `audit_logs` deliberately has no cascade, so audit history can't be silently deleted with a user.

**UTC everywhere.** The app sets `time_zone = '+00:00'` on each connection, the API returns ISO-8601 timestamps, and the browser formats them in local time. `due_date` is a plain `DATE` because it's a calendar day, not an instant.

**Refresh tokens stored hashed.** Only the SHA-256 hash is stored, so a database leak doesn't hand out working sessions. (SHA-256 rather than bcrypt is fine here because the tokens are 256-bit random values, not guessable passwords.)

## Indexes

| Index | Columns (effective) | Serves |
|---|---|---|
| `PRIMARY` on tasks | `id` | Admin "all tasks" list, newest first |
| `idx_tasks_user_status` | `(user_id, status, id)` | A user's tasks by status; the FK on `user_id`; per-user counts (covering) |
| `idx_tasks_status` | `(status, id)` | Admin view filtered by status |
| `uq_users_email` | `email` | Login lookup + uniqueness |
| `uq_refresh_tokens_hash` | `token_hash` | Refresh/logout lookup |

The "effective" column matters: **InnoDB appends the primary key to every secondary index.** That's why the app sorts lists by `id DESC` (auto-increment, so newest first) rather than `created_at DESC`: `(user_id, status)` is physically `(user_id, status, id)`, so MySQL can read the first 10 matching entries backwards and stop, with no sort step. Sorting by `created_at` on the same index forces a filesort (shown below).

Deliberately **not** indexed: `due_date` and `priority`, because no query filters or sorts on them yet. Every index costs write time and buffer-pool memory, so each one has to earn its place.

## The queries and their plans

Measured on 502 users and 100,004 tasks generated with `php backend/bin/seed-demo-data.php 500 200`, after `ANALYZE TABLE`. Times are from `EXPLAIN ANALYZE` on a development machine, so treat them as relative, not absolute.

### Query 1: a user's tasks by status (the main list for regular users)

Used by `GET /api/tasks?status=todo` in `TaskRepository::paginate()`.

```sql
SELECT t.id, t.user_id, t.title, t.description, t.status, t.priority, t.due_date,
       t.created_at, t.updated_at, u.name AS owner_name, u.email AS owner_email
  FROM tasks t
  JOIN users u ON u.id = t.user_id
 WHERE t.user_id = :user_id AND t.status = :status
 ORDER BY t.id DESC
 LIMIT :limit OFFSET :offset;
```

```
table  type   key                    ref          rows  Extra
u      const  PRIMARY                const        1
t      ref    idx_tasks_user_status  const,const  63    Backward index scan

-> Limit: 10 row(s)  (actual time=0.0256..0.037 rows=10)
    -> Index lookup on t using idx_tasks_user_status (user_id=42, status='todo') (reverse)
```

An equality lookup on both index columns, read in reverse, stops after 10 rows: **0.037 ms**, no filesort. The pagination `COUNT(*)` with the same `WHERE` is `Using index` (answered from the index alone).

For comparison, the same query with the index hidden (`IGNORE INDEX (idx_tasks_user_status)`) falls back to the status index and walks **30,717 rows** to find 10 for this user: **32.9 ms**, roughly 900 times slower. Sorting by `created_at` instead of `id` keeps the index lookup but adds `Using filesort`.

The "All" tab for a user (no status filter) uses the same index on `user_id` alone and sorts that user's rows: `Sort: t.id DESC, limit input to 10 rows`, **0.055 ms** for 200 tasks. If single users could own tens of thousands of tasks, I'd add `KEY (user_id)`, which InnoDB stores as `(user_id, id)` and would remove that sort. Not worth the extra write cost at this scale.

### Query 2: admin view of all tasks with owner info

Same statement as query 1 without the user condition: `GET /api/tasks?status=in-progress` as an admin.

```sql
SELECT t.id, t.title, t.status, ..., u.name AS owner_name, u.email AS owner_email
  FROM tasks t
  JOIN users u ON u.id = t.user_id
 WHERE t.status = :status
 ORDER BY t.id DESC
 LIMIT 10 OFFSET 0;
```

```
table  type    key               ref            rows   Extra
t      ref     idx_tasks_status  const          29876  Backward index scan
u      eq_ref  PRIMARY           t.user_id      1

-> Limit: 10 row(s)  (actual time=0.281..0.285 rows=10)
    -> Nested loop inner join
        -> Index lookup on t using idx_tasks_status (status='in-progress') (reverse)  (rows=10)
        -> Single-row index lookup on u using PRIMARY (id=t.user_id)  (loops=10)
```

`rows=29876` is the optimizer's estimate of matching rows; the actual work stops after 10, then joins only those 10 to `users` by primary key: **0.29 ms**. The owner join is cheap because it happens per page row, not per table row. Without a status filter, MySQL reads the primary key backwards (`type=index, key=PRIMARY, rows=10`).

`idx_tasks_status` has only 3 distinct values, which normally makes a poor index, but here its job is to deliver rows already in `id` order, not to be selective, and it does.

**Where offset pagination breaks down:** page 1,001 (`OFFSET 10000`) has to walk and discard 10,010 rows: **12.6 ms**. The keyset alternative, `WHERE status = ? AND id < :last_seen_id ORDER BY id DESC LIMIT 10`, is a range scan that reads only 10 rows: **0.23 ms**, regardless of depth. I kept `page`/`per_page` because the brief asks for basic pagination and the UI shows page numbers; switching the API to a `cursor` parameter is the next step if lists grow.

### Query 3: task counts per user (admin Team page)

Used by `GET /api/admin/users` in `UserRepository::listWithTaskCounts()`.

```sql
SELECT u.id, u.name, u.email, r.name AS role,
       COALESCE(c.total, 0) AS total_tasks, COALESCE(c.todo, 0) AS todo,
       COALESCE(c.in_progress, 0) AS in_progress, COALESCE(c.done, 0) AS done
  FROM users u
  JOIN roles r ON r.id = u.role_id
  LEFT JOIN (
        SELECT user_id,
               COUNT(*)                    AS total,
               SUM(status = 'todo')        AS todo,
               SUM(status = 'in-progress') AS in_progress,
               SUM(status = 'done')        AS done
          FROM tasks
         GROUP BY user_id
       ) c ON c.user_id = u.id
 ORDER BY u.name, u.id;
```

```
-> Group aggregate: count(0), sum(status = 'todo'), ...  (actual time=0.0312..28.3 rows=502)
    -> Covering index scan on tasks using idx_tasks_user_status  (rows=100004)
```

Aggregate first, then join: the derived table collapses 100k tasks into one row per user before touching `users`, and `LEFT JOIN` keeps people with zero tasks. Because `(user_id, status)` holds both the grouping and the counted column, the scan is **covering** and already grouped in order, so MySQL streams a group aggregate instead of building a temporary table: **~30 ms**. Without the index it's a full table scan plus `Aggregate using temporary table` (~36 ms).

The honest conclusion: this query must look at every task, so an index only makes it cheaper, not cheap. That's fine for an admin page. At millions of rows I'd keep counts in a summary table updated when tasks change, or cache the result briefly.

## Tuning checklist I applied

- Server-side prepared statements (`PDO::ATTR_EMULATE_PREPARES = false`) for every query; no string-built values, so no SQL injection and integer binding for `LIMIT`/`OFFSET`.
- Select explicit columns instead of `SELECT *`.
- Join to `users` only for the page of rows being returned.
- Count with the same `WHERE` so it can use the same index.
- Composite index column order follows the queries: equality columns first, then the sort column (which InnoDB supplies via the primary key).
- `per_page` capped at 100 so no request can ask for the whole table.

## Reproducing

```bash
mysql -u root -e "CREATE DATABASE taskmanager_bench"
mysql -u root taskmanager_bench < backend/database/01_schema.sql
mysql -u root taskmanager_bench < backend/database/02_seed.sql
cd backend && DB_NAME=taskmanager_bench php bin/seed-demo-data.php 500 200
mysql -u root taskmanager_bench -e "EXPLAIN ANALYZE SELECT ..."   # queries above
```
