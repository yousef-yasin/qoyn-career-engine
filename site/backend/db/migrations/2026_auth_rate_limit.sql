-- Auth rate limiting — bounded, generic hit log used by login and
-- Forgot Password to throttle brute-force / abuse (lib/rate_limit.php).
-- Run this once if needed:
-- USE your_database_name;
--
-- Design:
--  - One row per recorded "hit" (a failed login, or a forgot-password
--    request), scoped by `bucket` (e.g. "login_ip", "login_email",
--    "forgot_password_email") + `identifier` (an IP address or an email).
--  - lib/rate_limit.php counts rows within a caller-chosen time window per
--    (bucket, identifier) to decide whether to block, and prunes rows
--    older than 1 day on every write so this table stays small.
--  - Generic on purpose (bucket+identifier) so login.php and the
--    forgot-password endpoints share one table instead of one per feature,
--    mirroring how password_resets is this schema's existing single-table
--    pattern for a security feature (see 2026_password_reset.sql).
--
-- Safety review:
--  - CREATE TABLE IF NOT EXISTS only — no DROP/ALTER of any existing table,
--    no data touched. Confirmed the table name does not exist today.
--  - Same ENGINE=InnoDB / CHARSET=utf8mb4 as every other table in this
--    database. No FK, matching this schema's existing practice.
--  - Safe to re-run.
CREATE TABLE IF NOT EXISTS auth_rate_limit (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bucket VARCHAR(40) NOT NULL,        -- e.g. "login_ip", "login_email"
  identifier VARCHAR(150) NOT NULL,   -- an IP address or an email
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_auth_rate_limit_lookup (bucket, identifier(100), created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
