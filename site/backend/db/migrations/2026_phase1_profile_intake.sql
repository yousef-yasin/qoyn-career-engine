-- Phase 1 — AI Profile & Recommendation Engine: profile intake + reproducible ranking
--
-- Scope: additive only. CREATE TABLE IF NOT EXISTS / ADD COLUMN IF NOT EXISTS,
-- no DROP, no ALTER of any existing column, no Phase 2/3 table touched.
-- Matches this schema's established conventions: no FK constraints,
-- ENGINE=InnoDB, CHARSET=utf8mb4, student_id keys directly on users.id
-- (same convention as student_ai_analysis/student_skill_gaps/
-- student_career_recommendations from the Sprint 6 migration).
--
-- Reuses without duplicating: career_roles (4 curated roles, unchanged),
-- role_skills (567 real ESCO-sourced rows, unchanged), skills (14059 rows,
-- unchanged), user_skills (existing skill claims — gains one nullable
-- column only), experiences (existing work-experience table, reused as-is
-- for the wizard's Work Experience section — no new table needed there).
--
-- Safe to re-run.

-- ---------------------------------------------------------------------------
-- Wizard-collected academic/context fields not covered by student_profiles
-- (which is Portfolio-owned, Sprint 1-4, and intentionally left untouched).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS student_profile_intake (
  student_id INT UNSIGNED NOT NULL,      -- users.id
  status ENUM('student','graduate') NOT NULL DEFAULT 'student',
  study_year TINYINT UNSIGNED NULL,      -- required only when status='student'
  major_text VARCHAR(200) NULL,          -- free text, same convention as users.major_text
  gpa_value DECIMAL(4,2) NULL,           -- original value, not scale-converted
  gpa_scale DECIMAL(4,2) NULL DEFAULT 4.00,
  goal_context TEXT NULL,                -- optional, never required for recommendations
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Top-3 career interests. role_id -> career_roles.id (the 4 curated roles).
-- rank_position: 1 = most preferred.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS student_interest_roles (
  student_id INT UNSIGNED NOT NULL,
  role_id INT NOT NULL,
  rank_position TINYINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (student_id, role_id),
  KEY idx_student_interest_rank (student_id, rank_position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Top-5 "good at / want to learn" skills. skill_id -> skills.id. Kept
-- separate from user_skills (which represents "current skills, self
-- reported" per the evidence hierarchy) because a strength/learning-goal
-- selection is a different evidence class (Preference/Medium, not the same
-- as a current-skill claim) even though both point at the same skill
-- catalog.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS student_strength_skills (
  student_id INT UNSIGNED NOT NULL,
  skill_id INT NOT NULL,
  rank_position TINYINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (student_id, skill_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Wizard-declared projects (distinct from phase2_submissions/
-- phase3_task_submissions, which are real graded platform work — these are
-- self-declared, per the spec's evidence hierarchy: "Completed project +
-- technologies + description" = High evidence, but self-reported, not
-- platform-verified).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS student_profile_projects (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT NULL,
  technologies_text VARCHAR(500) NULL,   -- comma-separated, matched against skill_name for evidence ranking
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_student_profile_projects_student (student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS student_profile_courses (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  provider VARCHAR(150) NULL,
  completed_at DATE NULL,                -- never inferred; only set if student confirms
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_student_profile_courses_student (student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Kept separate from the existing `certificates` table, which is QOYN's own
-- platform-issued-certificate record (token/pdf_path/verification). This is
-- the spec's distinct "externally issued certificate the student declares"
-- entity.
CREATE TABLE IF NOT EXISTS student_declared_certificates (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,
  name VARCHAR(200) NOT NULL,
  provider VARCHAR(150) NULL,
  issued_at DATE NULL,
  url VARCHAR(255) NULL,                 -- only stored if the student provides it
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_student_declared_certificates_student (student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Source registry — honest record of what's actually backing this run's
-- occupation/skill data today: the real O*NET tables (onet_occupations
-- etc., source='ONET') and the real ESCO-labeled role_skills rows
-- (source='ESCO'), both already populated in this database from the raw
-- ESCO/O*NET files already in tools/pipeline/data/. No live external API
-- call is made; this documents the local, versioned snapshot in use.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS source_registry (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  source_key VARCHAR(60) NOT NULL,
  source_name VARCHAR(150) NOT NULL,
  source_version VARCHAR(60) NULL,
  source_date DATE NULL,
  reference_url VARCHAR(255) NULL,
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_source_registry_key (source_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO source_registry (source_key, source_name, source_version, source_date, reference_url, notes) VALUES
  ('onet_db', 'O*NET Database (local import)', '30.3', '2026-05-01', 'https://www.onetcenter.org/db_releases.html',
   'Occupation/task/skill data imported into onet_occupations, onet_items, onet_occupation_items from tools/pipeline/data/onet/. Used for occupation reference context.'),
  ('esco_role_skills', 'ESCO Skills & Competences (local import)', 'v1.2.1', '2026-01-01', 'https://esco.ec.europa.eu/en/classification/skills',
   'role_skills rows with source=ESCO, built from tools/pipeline/data/esco/ into the 4 curated career_roles.');

-- ---------------------------------------------------------------------------
-- user_skills: capture the wizard's self-reported skill level without
-- creating a second skill-claim table. Nullable so every existing row and
-- every existing writer of this table is unaffected.
-- ---------------------------------------------------------------------------
ALTER TABLE user_skills
  ADD COLUMN IF NOT EXISTS self_reported_level VARCHAR(20) NULL AFTER confidence;

-- ---------------------------------------------------------------------------
-- student_career_recommendations: add the reproducible-ranking columns.
-- match_score/reason are NOT dropped (existing worker/endpoint keep
-- working); their *meaning* changes in lib/student_ai_pipeline.php from
-- "Gemini-invented 0-100" to "RRF-derived Fit Score" — a code change, not
-- a schema change.
-- ---------------------------------------------------------------------------
ALTER TABLE student_career_recommendations
  ADD COLUMN IF NOT EXISTS interest_rank INT NULL AFTER role_id,
  ADD COLUMN IF NOT EXISTS skill_rank INT NULL AFTER interest_rank,
  ADD COLUMN IF NOT EXISTS evidence_rank INT NULL AFTER skill_rank,
  ADD COLUMN IF NOT EXISTS learning_rank INT NULL AFTER evidence_rank,
  ADD COLUMN IF NOT EXISTS education_fit_label VARCHAR(60) NULL AFTER learning_rank,
  ADD COLUMN IF NOT EXISTS rrf_score DECIMAL(10,6) NULL AFTER education_fit_label,
  ADD COLUMN IF NOT EXISTS fit_label VARCHAR(20) NULL AFTER rrf_score,
  ADD COLUMN IF NOT EXISTS algorithm_version VARCHAR(20) NULL AFTER fit_label;
