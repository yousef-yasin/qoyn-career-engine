-- Integration Phase 2 — Company Recruitment Workflow
-- Run this once if needed:
-- USE your_database_name;
--
-- Schema investigation performed first (see conversation record):
--  - Grepped the full DB dump for "recruit|application_status|hiring|shortlist" —
--    the only hits were ONET occupation description text (e.g. "Recruit,
--    screen, interview...") and `company_hiring_requirements`, a static
--    per-company requirement-definition table (education/experience/
--    certification requirements), unrelated to tracking a live per-student
--    workflow. No existing table tracks a company's recruitment status for
--    a specific matched student — genuinely missing, not a duplicate.
--  - `company_student_matches` (Sprint 5 Phase 5) already establishes which
--    students a company has a legitimate relationship with; reused here as
--    the prerequisite for starting a recruitment workflow (same
--    authorization boundary company_student_profile_get.php already uses),
--    not duplicated.
--
-- Architecture (mirrors Sprint 5's established pattern, applied to a
-- deterministic workflow instead of an AI pipeline):
--  - `company_recruitment_status`: current/active status, one authoritative
--    row per (company_id, student_id) — same upsert shape as
--    company_student_matches (Sprint 5 Phase 5) and company_path_matches
--    (Sprint 5 Phase 2).
--  - `company_recruitment_history`: append-only log, one row per status
--    change, never updated — same shape/intent as student_ai_analysis
--    (Sprint 6 Phase 3): a full audit trail, insert-only.
--
-- Safety review:
--  - CREATE TABLE IF NOT EXISTS only — no DROP, no ALTER of any existing
--    table, no data touched. Confirmed neither table name exists today.
--  - Same ENGINE=InnoDB / CHARSET=utf8mb4 as every other table in this
--    database. No FK constraints, matching this schema's actual practice
--    everywhere else.
--  - Safe to re-run.

CREATE TABLE IF NOT EXISTS company_recruitment_status (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,      -- partners.id
  student_id INT UNSIGNED NOT NULL,      -- users.id
  status ENUM('saved','shortlisted','interview','accepted','rejected','hired') NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_company_student_recruitment (company_id, student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS company_recruitment_history (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  status ENUM('saved','shortlisted','interview','accepted','rejected','hired') NOT NULL,
  changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_recruitment_history_pair (company_id, student_id, changed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
