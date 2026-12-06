-- Sprint 6 Phase 2 — Student AI Engine: automation queue persistence layer
-- Run this once if needed:
-- USE your_database_name;
--
-- Mirrors company_refresh_queue (Sprint 5.5) exactly — same column shapes,
-- re-verified live via DESCRIBE immediately before writing this file. See
-- Sprint6_Phase1_Design.md Section 8.
--
-- This migration creates SCHEMA ONLY. No change-detection hook, worker, or
-- queue-processing logic is implemented in this phase (Sprint 6 Phase 2
-- scope) — that is explicitly deferred to a later phase, per the governing
-- instruction for this phase ("Do not implement APIs, UI, Queue, or AI
-- calls yet").
--
-- Safety review (same discipline as every prior Sprint 5/5.5 migration):
--  - CREATE TABLE IF NOT EXISTS only — no DROP, no ALTER of any existing
--    table, no data touched. Confirmed the table name doesn't exist today.
--  - Same ENGINE=InnoDB / CHARSET=utf8mb4 as every other table in this
--    database.
--  - No FK constraints, matching this schema's actual practice everywhere
--    else.
--  - Safe to re-run.

CREATE TABLE IF NOT EXISTS student_refresh_queue (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,       -- users.id
  status VARCHAR(20) NOT NULL DEFAULT 'pending', -- pending | processing | done | failed
  trigger_reason VARCHAR(50) NULL,        -- e.g. 'profile_updated'
  queued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  started_at TIMESTAMP NULL,
  finished_at TIMESTAMP NULL,
  last_error VARCHAR(255) NULL,
  PRIMARY KEY (id),
  KEY idx_student_refresh_queue_student_status (student_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
