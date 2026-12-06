-- Portfolio feature migration
-- Run this once if needed:
-- USE your_database_name;
--
-- Design rationale, ERD, and the field-by-field mapping this migration implements
-- are covered in the portfolio schema-design conversation (schema audit, product
-- review, ERD + duplication-removal pass, architecture validation pass).
--
-- Safety review (against a live snapshot of this database):
--  - No DROP, MODIFY, CHANGE, or TRUNCATE anywhere below — every statement is
--    purely additive, so this file cannot lose or alter existing data.
--  - Every ADD COLUMN uses IF NOT EXISTS, every CREATE TABLE uses IF NOT EXISTS
--    (MariaDB 10.4, confirmed against this project's dump header) — safe to
--    re-run this file after a partial failure or on a second environment.
--  - Verified against the real dump: no existing table or column name collides
--    with anything added here.
--  - Verified against the real dump: student_profiles and user_settings each
--    have exactly one index (their PRIMARY KEY on user_id) — nothing here
--    duplicates it.
--  - The one statement that COULD fail on existing data — adding the missing
--    foreign key on student_profiles.user_id — is deliberately NOT in this
--    file. See 2026_portfolio_feature_student_profiles_fk.sql.

-- ---------------------------------------------------------------------------
-- 1. Extend student_profiles with public-profile fields (Profile section)
-- ---------------------------------------------------------------------------

ALTER TABLE student_profiles
  ADD COLUMN IF NOT EXISTS avatar_path VARCHAR(255) NULL AFTER coins_total,
  ADD COLUMN IF NOT EXISTS bio TEXT NULL AFTER avatar_path,
  ADD COLUMN IF NOT EXISTS country VARCHAR(100) NULL AFTER bio,
  ADD COLUMN IF NOT EXISTS graduation_year YEAR NULL AFTER country,
  ADD COLUMN IF NOT EXISTS linkedin_url VARCHAR(255) NULL AFTER graduation_year,
  ADD COLUMN IF NOT EXISTS github_username VARCHAR(100) NULL AFTER linkedin_url;

-- ---------------------------------------------------------------------------
-- 2. Extend user_settings with portfolio display/visibility settings
-- ---------------------------------------------------------------------------

ALTER TABLE user_settings
  ADD COLUMN IF NOT EXISTS is_portfolio_public TINYINT(1) NOT NULL DEFAULT 0 AFTER term_credits,
  ADD COLUMN IF NOT EXISTS portfolio_display_prefs LONGTEXT
    CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL DEFAULT NULL
    CHECK (portfolio_display_prefs IS NULL OR JSON_VALID(portfolio_display_prefs))
    AFTER is_portfolio_public;

-- ---------------------------------------------------------------------------
-- 3. experiences (Experience section — nothing existing modeled this)
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS experiences (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type ENUM('internship','volunteer','employment') NOT NULL,
  organization VARCHAR(200) NOT NULL,
  role_title VARCHAR(150) NOT NULL,
  start_at DATE NOT NULL,
  end_at DATE NULL,
  description TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_exp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 4. achievements (Achievements section — nothing existing modeled this)
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS achievements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type ENUM('competition','award','publication') NOT NULL,
  title VARCHAR(200) NOT NULL,
  issuer VARCHAR(150) NULL,
  achieved_at DATE NULL,
  proof_url VARCHAR(255) NULL,
  description TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_ach_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 5. portfolio_project_displays (Projects section — student-editable overrides
--    for whichever of phase2_submissions / phase3_submissions /
--    phase3_task_submissions the project actually lives in, plus featuring)
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS portfolio_project_displays (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  ref_type VARCHAR(30) NOT NULL,
  ref_id INT UNSIGNED NOT NULL,
  portfolio_summary TEXT NULL,
  cover_image_path VARCHAR(255) NULL,
  live_demo_url VARCHAR(255) NULL,
  feature_rank TINYINT UNSIGNED NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_ppd_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  UNIQUE KEY uq_ppd_ref (ref_type, ref_id),
  KEY idx_ppd_user_rank (user_id, feature_rank)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 6. portfolio_verifications (backs "verified" on Skills and on auto-seeded
--    Experience entries — a claim is verified when a row exists here)
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS portfolio_verifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  claim_ref_type VARCHAR(30) NOT NULL,
  claim_ref_id INT UNSIGNED NOT NULL,
  evidence_ref_type VARCHAR(30) NOT NULL,
  evidence_ref_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pv_claim (claim_ref_type, claim_ref_id),
  KEY idx_pv_evidence (evidence_ref_type, evidence_ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Nothing in this file needs a data backfill to function:
--  - the new student_profiles/user_settings columns are all NULL or a fixed
--    DEFAULT for every existing row, which is the correct "not set yet" state
--  - experiences, achievements, portfolio_project_displays start empty by
--    design (students opt in by filling them out)
--
-- portfolio_verifications is the one exception: existing students who already
-- have a passed Phase 2/3 submission backing a skill they already claim in
-- user_skills will show that skill as unverified until a verification row is
-- backfilled for them. That backfill is NOT included here on purpose — it
-- requires matching free-text/JSON skill evidence (see the field-mapping
-- discussion earlier in this conversation) to skill_id, which is judgment-call
-- application logic, not safe to run as an unreviewed one-shot UPDATE against
-- production data. Write it as a separate, reviewed one-off script after this
-- migration lands, not as SQL bundled into the schema change.
-- ---------------------------------------------------------------------------
