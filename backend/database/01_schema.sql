-- Task Manager schema (MySQL 8.0, InnoDB, utf8mb4).
-- Loaded automatically by the MySQL container (docker-entrypoint-initdb.d)
-- or manually:  mysql -u root taskmanager < 01_schema.sql
--
-- Design notes (full justification in docs/DATABASE.md):
--  * roles is a lookup table so new roles are data, not code/ENUM changes.
--  * Lists are sorted by tasks.id DESC ("newest first"). InnoDB appends the
--    primary key to every secondary index, so idx (user_id, status) is really
--    (user_id, status, id) and can return rows already in id order: no filesort.
--  * All timestamps are stored in UTC (the app sets time_zone = '+00:00').

SET NAMES utf8mb4;

CREATE TABLE roles (
    id   TINYINT UNSIGNED NOT NULL,
    name VARCHAR(20)      NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id            INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    role_id       TINYINT UNSIGNED NOT NULL DEFAULT 2,
    name          VARCHAR(100)     NOT NULL,
    email         VARCHAR(255)     NOT NULL,
    password_hash VARCHAR(255)     NOT NULL,
    created_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),          -- login lookup + uniqueness
    KEY idx_users_role (role_id),               -- FK support
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tasks (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,                         -- owner
    title       VARCHAR(200) NOT NULL,
    description TEXT         NULL,
    status      ENUM('todo', 'in-progress', 'done') NOT NULL DEFAULT 'todo',
    priority    ENUM('low', 'medium', 'high')       NOT NULL DEFAULT 'medium',
    due_date    DATE         NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    -- A user's tasks, optionally by status, newest first. Also serves the FK
    -- (leftmost column user_id) and the per-user counts query (covering).
    KEY idx_tasks_user_status (user_id, status),
    -- Admin view filtered by status across all users, newest first.
    KEY idx_tasks_status (status),
    CONSTRAINT fk_tasks_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Refresh tokens are opaque random strings; only their SHA-256 hash is stored,
-- so a database leak does not leak usable tokens.
CREATE TABLE refresh_tokens (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    token_hash CHAR(64)     NOT NULL,
    expires_at DATETIME     NOT NULL,
    revoked_at DATETIME     NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_refresh_tokens_hash (token_hash),
    KEY idx_refresh_tokens_user (user_id),
    CONSTRAINT fk_refresh_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Audit trail of admin actions (bonus in Task 2). Append-only.
CREATE TABLE audit_logs (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_user_id INT UNSIGNED    NOT NULL,
    action        VARCHAR(50)     NOT NULL,   -- e.g. task.updated
    entity_type   VARCHAR(30)     NOT NULL,   -- e.g. task
    entity_id     INT UNSIGNED    NOT NULL,
    details       JSON            NULL,
    created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_logs_actor (actor_user_id),
    CONSTRAINT fk_audit_logs_actor FOREIGN KEY (actor_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
