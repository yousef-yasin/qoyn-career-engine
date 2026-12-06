-- Phase 3.1 — Foundation layer per PHASE3_MASTER_BLUEPRINT.md Revision 3,
-- approved decisions D1, D4, D5, D7, D9, D10, D11 (docs/specifications/PHASE3_MASTER_BLUEPRINT.md §12).
--
-- Scope: additive only. CREATE TABLE IF NOT EXISTS / ADD COLUMN IF NOT EXISTS,
-- no DROP, no destructive ALTER, no existing row deleted. Matches this
-- schema's established conventions (see 2026_phase1_profile_intake.sql,
-- 2026_sprint5_company_ai_matching.sql): no FK constraints, ENGINE=InnoDB,
-- CHARSET=utf8mb4.
--
-- Schema investigation performed first (live DESCRIBE/SHOW/SELECT, this
-- session, 2026-08-16):
--  - partners.id is confirmed the identity company_path_offers, and
--    company_path_matches/company_student_matches already key off (D1).
--  - partner_phase3_projects.partner_user_id is raw users.id, set from
--    $_SESSION["user_id"] in api/partner_phase3_save.php and read by ~15
--    other Phase 3 API files (architect.php, match.php, task_submit.php,
--    partner_review_save.php, finalize.php, generate_report.php,
--    get_report.php, my_results.php, my_reviews.php, partner_queue.php,
--    partner_project_submissions.php, select_student.php, project_tasks.php,
--    task_students.php). This migration does NOT repoint that column or
--    touch any of those files (that rewiring is deferred to Phase 3.3 per
--    the blueprint's own plan, and would otherwise require touching the
--    student-task-assignment/matching/submission pipeline this phase is
--    explicitly scoped to leave alone). Instead it adds a new, nullable
--    `company_id` column carrying the authoritative partners.id identity
--    for any Phase 3.1 code that needs it (the new Opportunity/commit
--    flow), and backfills it for existing rows wherever a real partners
--    row can be resolved by email — non-destructive, reversible (the
--    column can be dropped with zero data loss if ever needed).
--  - Live data checked: all 12 existing partner_phase3_projects rows have
--    partner_user_id=58 (users.email='<partner-email-redacted>'), which
--    resolves cleanly to partners.id=4 by email match — the backfill below
--    is expected to fill company_id for all 12 existing rows, not leave
--    them orphaned.
--  - learning_paths.role_key joins to career_roles.role_key (string, not a
--    numeric FK) — confirmed via the existing `paths` view and
--    lib/company_ai_pipeline.php's own documented investigation notes.
--  - role_skills (567 ESCO-sourced rows) is the required-skill source used
--    below and by lib/student_ai_pipeline.php's RRF pipeline — role_required_skills
--    (7 sparse rows) is not read anywhere in this migration or the code
--    that follows it (D10).
--  - No existing table covers "a company's posted opportunity under one of
--    its offered paths" or "a deterministic student<->opportunity score" —
--    both genuinely new, not duplicates of anything (checked against
--    company_ai_analysis, company_path_matches, company_student_matches,
--    partner_phase3_projects; none is opportunity-shaped or reproducible-
--    score-shaped for a specific posting).
--
-- Safe to re-run.

-- ---------------------------------------------------------------------------
-- Company Career Path -> Opportunity (§2.0.3). One company_path_offers row
-- (Company Career Path, unchanged, admin-managed per D8) can have many
-- Opportunities. No `phase3_project_id` column here — per D11 (APPROVED,
-- Revision 3), an Opportunity is reusable and the relationship to
-- partner_phase3_projects is 1:N, so the foreign key lives on the many
-- side (partner_phase3_projects.opportunity_id, below), not here.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS company_opportunities (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,      -- partners.id (D1)
  path_id INT UNSIGNED NOT NULL,         -- learning_paths.id (via the `paths` view)
  title VARCHAR(200) NOT NULL,
  description TEXT NULL,
  status ENUM('OPEN','MATCHING','ARCHIVED') NOT NULL DEFAULT 'OPEN',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_company_opportunities_company (company_id),
  KEY idx_company_opportunities_path_status (path_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Student <-> Opportunity deterministic match (§2.0.6). Replaces the
-- Gemini-invented company_path_matches.match_score / company_student_matches
-- .match_score for the opportunity layer (D9) -- those two tables are left
-- untouched by this migration (their deprecation is Phase 3.4, once this
-- table is live and read by real pages). coverage_score/rrf_score/fit_label
-- are always computed by lib/opportunity_matching.php from real Phase 1
-- evidence tables (D4) and role_skills (D10) -- never written by an AI call.
-- ai_model stays NULL in Phase 3.1: `reason` is deterministic generated
-- text, not an AI explanation, so there is no model to record yet.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS student_opportunity_matches (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,       -- users.id
  opportunity_id INT UNSIGNED NOT NULL,   -- company_opportunities.id
  coverage_score DECIMAL(5,2) NULL,       -- reused verbatim from student_skill_gaps.coverage_score
  rrf_score DECIMAL(10,6) NULL,
  fit_label VARCHAR(20) NULL,
  algorithm_version VARCHAR(20) NULL,
  reason TEXT NULL,
  ai_model VARCHAR(80) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_student_opportunity (student_id, opportunity_id),
  KEY idx_student_opportunity_matches_opportunity (opportunity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- partner_phase3_projects: additive identity + lineage columns only.
-- partner_user_id is left exactly as-is (see note at top of this file).
-- ---------------------------------------------------------------------------
ALTER TABLE partner_phase3_projects
  ADD COLUMN IF NOT EXISTS company_id INT UNSIGNED NULL AFTER partner_user_id,       -- partners.id (D1)
  ADD COLUMN IF NOT EXISTS opportunity_id INT UNSIGNED NULL AFTER company_id;        -- company_opportunities.id, NOT unique (D11: 1:N)

ALTER TABLE partner_phase3_projects
  ADD INDEX IF NOT EXISTS idx_partner_phase3_projects_company (company_id),
  ADD INDEX IF NOT EXISTS idx_partner_phase3_projects_opportunity (opportunity_id);

-- Backfill company_id for existing rows wherever the owning user's email
-- resolves to a real partners row -- idempotent (only touches NULLs), no
-- row deleted or overwritten.
UPDATE partner_phase3_projects p
JOIN users u ON u.id = p.partner_user_id
JOIN partners pt ON pt.email = u.email
SET p.company_id = pt.id
WHERE p.company_id IS NULL;

-- ---------------------------------------------------------------------------
-- ESTARTA seed (D7: first real company / onboarding validation). Sourced
-- from docs/company-intelligence/company-profiles/ESTARTA_PROFILE.md
-- (real, cited research; no field invented here). password_hash is a random
-- placeholder bcrypt hash -- nobody can log in with it; this is a seeded
-- record pending a real password reset / self-service onboarding, not a
-- working login. INSERT IGNORE is idempotent against partners.email's
-- UNIQUE key, safe to re-run.
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO partners
  (company_name, email, partner_type, password_hash, industry, location,
   company_size, website_url, description, status, founded_year, company_type)
VALUES (
  'Estarta Solutions',
  'onboarding+estarta@qoyn.platform',
  'company',
  '$2y$10$xn6Vp4ZmXaM5SpXua5iSe.HTD6mrNIO4/nFoawI7YEW7NagYMu1vm',
  'IT Services and IT Consulting',
  'Amman, Jordan',
  'large',
  'https://www.estarta.com/',
  'Multinational ICT company founded in 1991, headquartered in Amman, Jordan. Real service lines (docs/company-intelligence/company-profiles/ESTARTA_PROFILE.md): Network Professional Services, Technical Consulting (software engineering, data engineering), Cybersecurity (penetration testing, SOC, GRC), and Estarta Academy training. Seeded as QOYN Phase 3 first real-company validation (blueprint D7); placeholder credential pending real company self-service onboarding -- not a working login.',
  'active',
  1991,
  'ICT Services'
);

-- Estarta also needs a `users` row (role='partner') to actually log in and
-- use the session-based partner endpoints -- this is not a third identity
-- model, it is the exact same two-row pattern (users for login session,
-- partners for company profile, joined by email) every other live partner
-- in this database already has (e.g. users.id=58 <-> partners.id=4). Without
-- it, Estarta would have a company profile but be permanently unable to log
-- in and post an Opportunity -- incomplete as a "real company validation".
-- Same placeholder-password discipline as the partners row above.
INSERT IGNORE INTO users (full_name, email, password_hash, role)
VALUES (
  'Estarta Solutions',
  'onboarding+estarta@qoyn.platform',
  '$2y$10$xn6Vp4ZmXaM5SpXua5iSe.HTD6mrNIO4/nFoawI7YEW7NagYMu1vm',
  'partner'
);

-- Company Career Paths for Estarta (D8: stays admin-managed -- this is the
-- admin-equivalent seed action, same effect as admin_company_offer_toggle.php,
-- for the 3 paths that map cleanly onto Estarta's real, sourced service
-- lines per blueprint §2.0.7: ml_engineer, pentester, fullstack. Explicitly
-- NOT algorithm_engineer -- nothing in the sourced profile supports it.
INSERT INTO company_path_offers (company_id, path_id, is_active)
SELECT p.id, lp.id, 1
FROM partners p
JOIN learning_paths lp
  ON lp.role_key IN ('ml_engineer', 'pentester', 'fullstack')
  AND lp.is_published = 1
  AND lp.is_deleted = 0
WHERE p.email = 'onboarding+estarta@qoyn.platform'
ON DUPLICATE KEY UPDATE is_active = VALUES(is_active);
