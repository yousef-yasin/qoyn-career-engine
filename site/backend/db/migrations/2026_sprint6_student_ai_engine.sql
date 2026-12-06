-- Sprint 6 Phase 2 — Student AI Profile & Recommendation Engine: persistence layer
-- Run this once if needed:
-- USE your_database_name;
--
-- Schema investigation performed first (see Sprint6_Phase1_Design.md, re-verified
-- live again immediately before writing this file):
--  - None of the three table names below exist yet (checked via SHOW TABLES).
--  - career_roles.id is stable (4 rows: ml_engineer, algorithm_engineer,
--    fullstack, pentester) — role_id below means career_roles.id, informal
--    reference, no FK (matches this schema's practice everywhere else).
--  - student_id below means users.id directly — unlike partners/company_id,
--    students have no second identity table to resolve through
--    (user_skills.user_id, user_selected_path.user_id, phase2_submissions.user_id,
--    company_student_matches.student_id all already key on users.id the same way).
--  - Column shapes are copied from the real, live Sprint 5 tables they mirror
--    (company_ai_analysis, company_path_matches — re-verified via DESCRIBE
--    immediately before writing this file), not approximated.
--
-- Design mapping (Sprint6_Phase1_Design.md):
--  - student_ai_analysis          -> Section 3 (mirrors company_ai_analysis)
--  - student_skill_gaps           -> Section 5 (mirrors company_path_matches)
--  - student_career_recommendations -> Section 6 (mirrors company_path_matches)
--  - Section 2 (Student AI Profile) and Section 4 (Company Recommendation)
--    deliberately have NO table here — both are read-only reuse of existing
--    data (lib/student_progress.php and company_student_matches respectively),
--    not new persistence, exactly as the design specifies.
--
-- Safety review (same discipline as every prior Sprint 5 migration):
--  - CREATE TABLE IF NOT EXISTS only — no DROP, no ALTER of any existing
--    table, no data touched.
--  - Same ENGINE=InnoDB / CHARSET=utf8mb4 as every other table in this
--    database.
--  - No FK constraints, matching this schema's actual practice everywhere
--    else.
--  - Safe to re-run.
--
-- This migration creates SCHEMA ONLY. No API, UI, queue processing, or AI
-- call is implemented in this phase (Sprint 6 Phase 2 scope).

-- ---------------------------------------------------------------------------
-- Student AI Analysis. Append-only, exactly like company_ai_analysis — every
-- analysis run is kept, never overwritten. "Latest" is
-- ORDER BY created_at DESC LIMIT 1.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS student_ai_analysis (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,      -- users.id
  analysis_json LONGTEXT NOT NULL,
  ai_model VARCHAR(80) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_student_ai_analysis_student (student_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Student Skill Gap Analysis. One authoritative row per (student, role) pair,
-- upsert-shaped like company_path_matches. coverage_score and
-- missing_skills_json are the deterministic part (computed from role_skills
-- vs user_skills — see design Section 5); ai_summary is the one Gemini-
-- authored field, mirroring how every Sprint 5 match row pairs a real
-- computed number with an AI-written reason.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS student_skill_gaps (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,      -- users.id
  role_id INT UNSIGNED NOT NULL,         -- career_roles.id
  coverage_score DECIMAL(5,2) NULL,      -- % of role_skills.weight already covered by user_skills
  missing_skills_json LONGTEXT NULL,     -- deterministic list: role_skills minus user_skills, by weight
  ai_summary TEXT NULL,                  -- the one AI-authored field: plain-English narrative of the gap
  ai_model VARCHAR(80) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_student_role_gap (student_id, role_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Student Career Recommendation. One authoritative row per (student, role)
-- pair, upsert-shaped like company_path_matches — same shape, same
-- reasoning: match_score + reason, both AI-produced from real profile +
-- skill-gap context, never invented.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS student_career_recommendations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,      -- users.id
  role_id INT UNSIGNED NOT NULL,         -- career_roles.id
  match_score DECIMAL(5,2) NULL,
  reason TEXT NULL,
  ai_model VARCHAR(80) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_student_role_rec (student_id, role_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
