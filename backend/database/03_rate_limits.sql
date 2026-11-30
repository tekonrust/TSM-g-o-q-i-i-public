-- Rate limiting / brute-force protection (OWASP A06 Insecure Design, A07 Authentication Failures).
-- One row per counted event; the limiter counts rows per bucket inside a sliding window.
-- Existing databases:  mysql -u root taskmanager < 03_rate_limits.sql

CREATE TABLE rate_limit_events (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    bucket     VARCHAR(100)    NOT NULL,   -- e.g. login:email:<sha256>, login:ip:<addr>, ai:user:<id>
    created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rate_limit_bucket_time (bucket, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
