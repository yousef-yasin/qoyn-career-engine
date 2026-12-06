-- Sprint 5 Phase 2 — AI company analysis + company↔path matching
-- Run this once if needed:
-- USE your_database_name;
--
-- Schema investigation performed first (see conversation record):
--  - `partners` is company identity. company_id below means partners.id,
--    not users.id — confirmed against real data that company_path_offers.company_id
--    already uses partners.id (admin_partners.php explicitly selects
--    "p.id AS partner_id ... partners.id"; real company_path_offers rows
--    match real partners.id values, not partner-role users.id values).
--  - `paths` is a VIEW over `learning_paths`
--    (CREATE VIEW paths AS SELECT id, role_key, title, created_at FROM learning_paths).
--    path_id below means learning_paths.id — verified by joining
--    company_path_offers.path_id against learning_paths.id with real data
--    and getting real titles back for every row.
--  - No existing table covers either need: the four existing AI-analysis
--    tables (plan_analysis, user_role_analysis, job_simulation_cv_analysis,
--    job_simulation_project_analysis) are each scoped to a different domain
--    (study plans, role matching, CV, job-sim project) and none is company-
--    scoped or polymorphic; company_path_offers is admin-curated availability,
--    not an AI-computed match/recommendation. Both are genuinely new data,
--    not duplicates of anything.
--  - Column shape mirrors established precedent exactly: *_json LONGTEXT
--    (plan_analysis.analysis_json), ai_model VARCHAR(80) (phase2_projects.ai_model),
--    match_score DECIMAL(5,2) (user_role_analysis.best_score).
--  - No FK constraints, matching this schema's actual practice everywhere
--    else (checked: no table in this database enforces a hard FK on a
--    company/user/path reference; the one place that considered adding one,
--    2026_portfolio_feature_student_profiles_fk.sql, was deliberately never
--    run because of a pre-existing orphan row).
--
-- Safety review:
--  - CREATE TABLE IF NOT EXISTS only — no DROP, no ALTER of any existing
--    table, no data touched. Confirmed neither table name exists today
--    (SHOW TABLES checked before writing this file).
--  - Same ENGINE=InnoDB / CHARSET=utf8mb4 as every other table in this
--    database (checked via SHOW CREATE TABLE on partners, company_path_offers,
--    user_role_analysis, plan_analysis, phase3_task_assignments).
--  - Safe to re-run.

-- ---------------------------------------------------------------------------
-- Structured AI company analysis. One row per analysis run — append-only,
-- like job_simulation_cv_analysis / user_role_analysis (not upserted like
-- plan_analysis), so a company's analysis history is never lost when it's
-- regenerated. "Latest" is ORDER BY created_at DESC LIMIT 1.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS company_ai_analysis (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,      -- partners.id
  analysis_json LONGTEXT NOT NULL,
  ai_model VARCHAR(80) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_company_ai_analysis_company (company_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Company ↔ path AI matches. One authoritative row per (company, path) pair
-- — unlike the analysis log above, a stale duplicate match for the same pair
-- would just be confusing, so this is upsert-shaped
-- (INSERT ... ON DUPLICATE KEY UPDATE) like portfolio_project_displays.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS company_path_matches (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,      -- partners.id
  path_id INT UNSIGNED NOT NULL,         -- learning_paths.id (via the `paths` view)
  match_score DECIMAL(5,2) NULL,
  reason TEXT NULL,
  ai_model VARCHAR(80) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_company_path (company_id, path_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
