-- Sprint 5 Phase 5 — company <-> student compatibility matching
-- Run this once if needed:
-- USE your_database_name;
--
-- Schema investigation performed first (see conversation record):
--  - Students enrolled in a path: `user_selected_path` (user_id, path_id,
--    selected_at) — real data confirmed (6 real rows across the same 4
--    published path IDs company_path_matches already scores).
--  - Student skills: `user_skills` joined to `skills` — same table already
--    used by the Portfolio feature (Sprint 1-4), not a new concept.
--  - Student progress: `user_level_predictions` (level_label, phase2_ready,
--    phase3_ready) where present, plus real PASS counts from
--    phase2_submissions / phase3_task_submissions — the exact same
--    computation already used for the "Projects Completed" stat in
--    portfolio_get.php / company_dashboard_get.php, not a new definition.
--  - No existing table stores a company<->student compatibility score —
--    genuinely missing, not a duplicate of anything.
--
-- Safety review:
--  - CREATE TABLE IF NOT EXISTS only — no DROP, no ALTER of any existing
--    table, no data touched. Confirmed the table name doesn't exist today.
--  - Same ENGINE=InnoDB / CHARSET=utf8mb4 as every other table in this
--    database, same column shapes as company_path_matches
--    (Sprint 5 Phase 2): match_score DECIMAL(5,2), reason TEXT,
--    ai_model VARCHAR(80), created_at/updated_at TIMESTAMP pair.
--  - No FK constraints, matching this schema's actual practice everywhere
--    else (see Phase 2 migration notes for why).
--  - Safe to re-run.
--
-- Design note: unique key is (company_id, student_id), not
-- (company_id, student_id, path_id) — the compatibility question is about
-- the student as a whole (skills + progress) against the company as a
-- whole (Phase 3 analysis), not the specific path. path_id is kept as
-- context (which matched path made this student a candidate), not as part
-- of the uniqueness — one authoritative row per company<->student pair,
-- same upsert shape as company_path_matches.

CREATE TABLE IF NOT EXISTS company_student_matches (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,      -- partners.id
  student_id INT UNSIGNED NOT NULL,      -- users.id
  path_id INT UNSIGNED NULL,             -- learning_paths.id the student was matched through
  match_score DECIMAL(5,2) NULL,
  reason TEXT NULL,
  ai_model VARCHAR(80) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_company_student (company_id, student_id),
  KEY idx_company_student_matches_path (path_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
