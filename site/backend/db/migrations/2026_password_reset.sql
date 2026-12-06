-- Forgot Password — secure, expiring, single-use reset tokens.
-- Run this once if needed:
-- USE your_database_name;
--
-- Schema investigation performed first:
--  - Grepped the full DB dump and every api/*.php file for
--    "reset_token|password_reset|forgot" — no hits. No existing table or
--    column tracks a password-reset token anywhere in this schema; genuinely
--    missing, not a duplicate.
--  - `users.password_hash` (bcrypt via PASSWORD_DEFAULT, set by
--    api/signup.php / api/signup_partner.php, verified by api/login.php) is
--    reused as-is by api/forgot_password_reset.php — no new hashing scheme
--    introduced for the account password itself.
--
-- Design:
--  - One row per issued token. Only the SHA-256 hash of the raw token is
--    stored (`token_hash`) — the raw token exists only in the emailed link,
--    exactly like a session ID; a DB read alone can never produce a usable
--    reset link. Mirrors how api/csrf.php already treats its token as a
--    random, unguessable secret (bin2hex(random_bytes(32))).
--  - `expires_at` + `used_at` together enforce "expiring" and "single-use":
--    api/forgot_password_reset.php only accepts a token where
--    used_at IS NULL AND expires_at > NOW().
--  - Old unused tokens for a user are deleted whenever a new one is issued
--    (see api/forgot_password_request.php), so only the most recently
--    requested link ever works.
--
-- Safety review:
--  - CREATE TABLE IF NOT EXISTS only — no DROP, no ALTER of any existing
--    table (including `users`), no data touched. Confirmed the table name
--    does not exist today.
--  - Same ENGINE=InnoDB / CHARSET=utf8mb4 as every other table in this
--    database. No FK constraint, matching this schema's actual practice
--    everywhere else (e.g. company_recruitment_status.company_id/student_id).
--  - Safe to re-run.

-- expires_at / used_at are DATETIME (not TIMESTAMP): both are explicit
-- values set from PHP, and MySQL's legacy implicit-default behavior (the
-- first TIMESTAMP column in a table silently gets
-- DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP unless
-- explicit_defaults_for_timestamp=ON) would otherwise quietly overwrite
-- expires_at on any later UPDATE to the row. created_at keeps TIMESTAMP
-- since CURRENT_TIMESTAMP-on-insert is exactly what's wanted there.
CREATE TABLE IF NOT EXISTS password_resets (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,          -- users.id
  token_hash CHAR(64) NOT NULL,           -- sha256(raw token) — raw token never stored
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_password_resets_token_hash (token_hash),
  KEY idx_password_resets_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
