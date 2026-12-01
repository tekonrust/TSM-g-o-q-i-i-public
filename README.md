# Task Manager: PHP / MySQL / React

A full-stack task manager built for the PHP / MySQL / React practical assessment:
- a PHP 8 REST API on MySQL;
- a React single-page app;
- JWT authentication with role-based access control;
- documented schema and query optimization;
- Docker packaging, a Node.js/PostgreSQL variant of one endpoint, and an AI-assisted priority suggestion.

## Quick start (Docker)

Requires Docker Desktop, or Docker Engine with the Compose plugin.

```bash
git clone https://github.com/tekonrust/TSM-g-o-q-i-i-public.git
cd TSM-g-o-q-i-i-public
docker compose up --build
```

No configuration is needed for a local run: every setting has a development default.

| URL | What |
|---|---|
| http://localhost:8080 | The app (React + API behind nginx) |
| http://localhost:8081 | phpMyAdmin (server `db`, user `taskapp`, password `taskapp_local_pw`) |

**Demo accounts**

| Email | Password | Role |
|---|---|---|
| `admin@example.com` | `Admin@12345` | admin: sees and manages every user's tasks, Team page |
| `user@example.com` | `User@12345` | user: sees and manages only their own tasks |

You can also register a new account, which always gets the `user` role.

**Other commands**
- Run the Node.js/PostgreSQL variant as well (API on http://localhost:4000): `docker compose --profile node up --build`
- Start again from a fresh database: `docker compose down -v`
- Override ports or secrets: copy `.env.example` to `.env` and edit it.

## Running without Docker

Requires PHP 8.1+ (with `pdo_mysql`, `curl`, `mbstring`), Composer 2, MySQL 8.0 and Node.js 20+.

```bash
# 1. Database (as MySQL root)
mysql -u root -e "CREATE DATABASE taskmanager CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER 'taskapp'@'localhost' IDENTIFIED BY 'taskapp_pw';
  GRANT ALL ON taskmanager.* TO 'taskapp'@'localhost';"
for f in backend/database/0*.sql; do mysql -u root taskmanager < "$f"; done

# 2. API on http://localhost:8000
cd backend
cp .env.example .env          # then set JWT_SECRET to a random string of 32+ characters
composer install
composer serve

# 3. Web app on http://localhost:5173 (proxies /api to port 8000)
cd frontend
npm install
npm run dev
```

## Tests

```bash
# PHP: unit tests, then integration tests against a running API
cd backend
composer test
API_BASE_URL=http://localhost:8000 composer test:integration

# React
cd frontend && npm test

# Node/PostgreSQL variant (needs a database loaded with node-service/db/schema.sql)
cd node-service && DATABASE_URL=postgres://taskapp:taskapp_pw@localhost:5432/taskmanager npm test
```

The same suites run in GitHub Actions on every push, followed by a full `docker compose up` smoke test (`.github/workflows/ci.yml`).

## What was completed

| Task | Status | Where |
|---|---|---|
| 1. Full-stack CRUD task manager | Done | `backend/src`, `frontend/src` |
| 2. Authentication and authorization | Done, with bonus: rotating refresh tokens with reuse detection, audit log of admin actions | `backend/src/Auth`, `frontend/src/auth` |
| 3. Database design and query optimization | Done | [`docs/DATABASE.md`](docs/DATABASE.md) |
| 4. Docker | Done | `docker-compose.yml`, `*/Dockerfile` |
| 5. Node.js / PostgreSQL variant | Done (authenticated task listing) | `node-service/` |
| 6. Cloud deployment | Designed and documented; CI built, deployment not performed | [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) |
| 7. AI feature | Done: priority suggestion with evaluation set | [`docs/AI_FEATURE.md`](docs/AI_FEATURE.md) |

Not implemented: password reset (described in [`docs/SECURITY.md`](docs/SECURITY.md) as next steps).

**Time spent:** 4 hours
**Built with:** Claude (Anthropic) as an AI pair programmer. I directed the work, reviewed and tested every change, and can walk through any part of the code.

## Architecture

```
Browser ──▶ nginx (:8080) ──┬─ static React build
                            └─ /api/* ──▶ Apache + PHP 8.3 API ──▶ MySQL 8.0
                                               └─ (optional) Claude API for priority suggestions
Node/Express ──▶ PostgreSQL   (Task 5: same JWTs, same response shape)
```

### Backend
Plain PHP 8.3 with Composer PSR-4 autoloading and PSR-12 style; no framework. The request path:
- `public/index.php` is the single entry point.
- `App` wires dependencies by hand.
- A small regex router dispatches to controllers.
- Controllers use repositories (PDO prepared statements only).
- All errors come back as JSON.

Keeping it framework-free keeps every layer short and readable.

### Authentication
- Login returns a 15-minute HS256 JWT, which the React app holds in memory only.
- A 7-day refresh token is set as an `HttpOnly`, `SameSite=Strict` cookie scoped to `/api/auth`, and stored hashed in the database.
- The refresh token rotates on every use. Replaying an old one revokes all of that user's sessions.
- Logout revokes the refresh token on the server.

### Authorization
- Roles live in a `roles` table.
- Users can read and change only their own tasks (`403` otherwise); admins can manage everyone's.
- The user's role is re-read from the database on each request, so role changes apply immediately.
- The React route guards mirror these rules for UX, but the API is what enforces them.

### Frontend
React 18 with hooks, React Router and Context for auth state. There's no global store, because server data is fetched per page.
- A fetch wrapper refreshes an expired access token once and retries, sharing one refresh between concurrent requests.
- Client-side validation mirrors the server rules.

### Database
Composite indexes are designed around the app's actual queries, and lists sort by primary key so InnoDB can return rows in order without a sort. The analysis with `EXPLAIN ANALYZE` on 100k rows is in [`docs/DATABASE.md`](docs/DATABASE.md).

## API

All endpoints are under `/api` and take and return JSON. Errors look like `{"error": {"message": "...", "fields": {...}}}`.

| Method | Path | Auth | Description |
|---|---|---|---|
| `POST` | `/auth/register` | — | Create an account; returns an access token and sets the refresh cookie |
| `POST` | `/auth/login` | — | Log in (5 failed attempts per 15 minutes locks the email: `429`) |
| `POST` | `/auth/refresh` | cookie | New access token; rotates the refresh token |
| `POST` | `/auth/logout` | cookie | Revoke the refresh token |
| `GET` | `/auth/me` | user | Current user |
| `GET` | `/tasks?status=&page=&per_page=&user_id=` | user | List tasks, newest first. Users get their own; admins get all, optionally filtered by `user_id` |
| `POST` | `/tasks` | user | Create (`201`). Admins may set `user_id` to assign an owner |
| `GET` | `/tasks/{id}` | owner/admin | One task |
| `PUT` | `/tasks/{id}` | owner/admin | Replace editable fields (`title`, `status`, `priority` required) |
| `PATCH` | `/tasks/{id}` | owner/admin | Change only the fields sent, e.g. `{"status": "done"}` |
| `DELETE` | `/tasks/{id}` | owner/admin | Delete (`204`) |
| `GET` | `/admin/users` | admin | Users with task counts per status |
| `GET` | `/admin/audit-logs?limit=` | admin | Recent admin actions |
| `POST` | `/ai/suggest-priority` | user | Suggested priority and reason for a draft task |
| `GET` | `/health` | — | Liveness and database check |

Task fields:
- `title` (required, up to 200 characters)
- `description`
- `status`: `todo`, `in-progress` or `done`
- `priority`: `low`, `medium` or `high`
- `due_date`: `YYYY-MM-DD`
- `user_id`: the owner

Status codes used: `200`, `201`, `204`, `400`, `401`, `403`, `404`, `405`, `409`, `413`, `415`, `422`, `429`, `500`.

## Security

Reviewed against the OWASP Top 10:2025. Highlights:
- prepared statements throughout;
- bcrypt password hashing;
- login lockout;
- security headers and a strict Content-Security-Policy;
- production configuration guards;
- structured security event logging;
- dependency audits in CI.

Details, and the risks deliberately left open, are in [`docs/SECURITY.md`](docs/SECURITY.md).

## Project structure

```
backend/
  public/index.php        entry point
  src/                    App, Http (router, request/response), Auth, Controllers,
                          Repositories, Validation, Security, Ai
  database/               01_schema.sql, 02_seed.sql, 03_rate_limits.sql
  bin/                    seed-demo-data.php (100k rows for EXPLAIN), eval-priority.php
  tests/                  Unit/, Integration/, fixtures/
frontend/
  src/                    api/, auth/, components/, hooks/, lib/, pages/
  nginx.conf              production web server config
node-service/             Express + PostgreSQL variant (Task 5)
docs/                     DATABASE.md, SECURITY.md, AI_FEATURE.md, DEPLOYMENT.md
docker-compose.yml
```
