-- Company Intelligence — structured company profile + deterministic
-- Company -> QOYN Career Path matching.
--
-- Implements the first missing link in the product flow:
--   Company -> structured company intelligence -> deterministic
--   Company-to-Career-Path matching (replaces the deprecated,
--   Gemini-invented company_path_matches / qoyne_run_company_path_match()).
--
-- Design notes (deliberate adaptation of docs/company-intelligence/
-- DATABASE_SCHEMA.md, not a literal copy):
--   - That document roots this schema under a new `companies` table.
--     This migration instead keys every table to `company_id` ->
--     `partners.id`, matching every other company_* table already in this
--     schema (company_path_offers, company_opportunities,
--     company_ai_analysis, company_path_matches) and Phase 3's D1
--     decision ("partners is the authoritative company identity... no
--     separate company-identity model is created"). Introducing a second
--     `companies` root here would recreate exactly the two-identity-model
--     problem D1 already closed.
--   - `company_sources` (citation/provenance tracking) and `company_paths`
--     / `path_skills` (deriving brand-new company-specific learning paths)
--     are that document's Stage 2/3 and Stage 5 — explicitly future work,
--     not built here. This migration only builds the structured-profile
--     input layer and matches companies against the platform's EXISTING
--     learning_paths/role_skills, per this task's own scope.
--   - `company_technical_skills` is new (not in the original document):
--     the canonical-skill-linked bridge table (shaped like role_skills:
--     company_id, skill_id, weight, source) that makes deterministic
--     matching against role_skills possible. company_soft_skills stays
--     raw/free-text by design, same reasoning DATABASE_SCHEMA.md gives.
--
-- Every row's `source` column is 'company_provided' (direct company input)
-- or 'ai_extracted' (AI-extracted candidate fact) -- never a fact AND a
-- score in the same place; no column here ever stores a match score.
--
-- Additive only, same conventions as every other 2026_*.sql migration in
-- this project (no DROP, no FK constraints, ENGINE=InnoDB,
-- CHARSET=utf8mb4). Safe to re-run.

CREATE TABLE IF NOT EXISTS company_services (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,
  service_name VARCHAR(150) NOT NULL,
  service_category VARCHAR(100) NULL,
  description TEXT NULL,
  source VARCHAR(30) NOT NULL DEFAULT 'company_provided',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_company_services_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS company_departments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,
  department_name VARCHAR(150) NOT NULL,
  description TEXT NULL,
  source VARCHAR(30) NOT NULL DEFAULT 'company_provided',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_company_departments_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS company_roles (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,
  department_id INT UNSIGNED NULL,
  role_title VARCHAR(150) NOT NULL,
  role_level VARCHAR(30) NULL,
  employment_type VARCHAR(50) NULL,
  description TEXT NULL,
  source VARCHAR(30) NOT NULL DEFAULT 'company_provided',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_company_roles_company (company_id),
  KEY idx_company_roles_department (department_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS company_technologies (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,
  technology_name VARCHAR(120) NOT NULL,
  technology_category VARCHAR(80) NULL,
  mention_count INT UNSIGNED NOT NULL DEFAULT 1,
  source VARCHAR(30) NOT NULL DEFAULT 'company_provided',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_company_technologies_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Canonical-skill bridge (new relative to DATABASE_SCHEMA.md): same shape
-- as role_skills, so the deterministic matcher can compare a company's
-- real skill footprint against role_skills using identical, existing math
-- (student_skill_gaps' own coverage formula, reused verbatim).
CREATE TABLE IF NOT EXISTS company_technical_skills (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,
  skill_id INT NOT NULL,
  weight INT NOT NULL DEFAULT 3,
  source VARCHAR(30) NOT NULL DEFAULT 'company_provided',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_company_technical_skills (company_id, skill_id),
  KEY idx_company_technical_skills_skill (skill_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS company_soft_skills (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,
  skill_name VARCHAR(120) NOT NULL,
  description TEXT NULL,
  source VARCHAR(30) NOT NULL DEFAULT 'company_provided',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_company_soft_skills_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS company_hiring_requirements (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,
  role_id INT UNSIGNED NULL,
  requirement_type VARCHAR(30) NOT NULL DEFAULT 'other',
  requirement_text TEXT NOT NULL,
  is_mandatory TINYINT(1) NOT NULL DEFAULT 1,
  source VARCHAR(30) NOT NULL DEFAULT 'company_provided',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_company_hiring_requirements_company (company_id),
  KEY idx_company_hiring_requirements_role (role_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Deterministic Company -> Career Path match output. Replaces the
-- deprecated company_path_matches (D9, Gemini-invented match_score) --
-- that table and qoyne_run_company_path_match() are left exactly as they
-- are (still deprecated, still returning 410), never revived. This is a
-- new, separately-named table so no row here can ever be confused with a
-- legacy Gemini-invented one.
CREATE TABLE IF NOT EXISTS company_career_path_matches (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,
  path_id INT UNSIGNED NOT NULL,
  coverage_score DECIMAL(5,2) NOT NULL,
  rrf_score DECIMAL(10,6) NOT NULL,
  fit_label VARCHAR(20) NOT NULL,
  algorithm_version VARCHAR(30) NOT NULL,
  reason TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_company_career_path_matches (company_id, path_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
