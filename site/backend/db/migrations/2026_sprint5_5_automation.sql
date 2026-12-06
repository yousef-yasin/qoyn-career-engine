-- Sprint 5.5 — Data Quality & Automation
-- Run this once if needed:
-- USE your_database_name;
--
-- Schema investigation performed first: `partners` has no updated_at/
-- change-tracking column of any kind; no queue/job table exists anywhere
-- in this database (checked `SHOW TABLES LIKE '%queue%'` and
-- `SHOW TABLES LIKE '%job%'` — zero matches). This is genuinely new
-- capability, not a duplicate of anything.
--
-- Design note: append-only, like company_ai_analysis (Sprint 5 Phase 2) —
-- a queue row is never deleted, only its own status transitions
-- (pending -> processing -> done|failed), giving a permanent audit trail
-- of every automatic refresh this system ever triggered. Idempotency is
-- enforced at the application layer (skip enqueueing if a pending row
-- already exists for the company; atomically claim a row before
-- processing it) rather than by a DB constraint, since MySQL/MariaDB has
-- no partial/filtered unique index to express "at most one pending row
-- per company" while still allowing many historical done/failed rows.
--
-- Safety review (same discipline as every prior Sprint 5 migration):
--  - CREATE TABLE IF NOT EXISTS only — no DROP, no ALTER of any existing
--    table, no data touched.
--  - Same ENGINE=InnoDB / CHARSET=utf8mb4 as every other table in this
--    database.
--  - No FK constraints, matching this schema's actual practice everywhere
--    else.
--  - Safe to re-run.

CREATE TABLE IF NOT EXISTS company_refresh_queue (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,       -- partners.id
  status VARCHAR(20) NOT NULL DEFAULT 'pending', -- pending | processing | done | failed
  trigger_reason VARCHAR(50) NULL,        -- e.g. 'profile_updated'
  queued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  started_at TIMESTAMP NULL,
  finished_at TIMESTAMP NULL,
  last_error VARCHAR(255) NULL,
  PRIMARY KEY (id),
  KEY idx_company_refresh_queue_company_status (company_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
