-- Phase 3.2 — Student Opportunity discovery/matching/selection, per
-- PHASE3_MASTER_BLUEPRINT.md Revision 3, approved decisions D1, D4, D5, D9,
-- D10, D11 (docs/specifications/PHASE3_MASTER_BLUEPRINT.md §12).
--
-- Scope: additive only, same conventions as 2026_phase3_1_foundation.sql
-- (no DROP, no FK constraints, ENGINE=InnoDB, CHARSET=utf8mb4). Safe to
-- re-run.
--
-- Schema investigation performed first (live DESCRIBE, this session):
--  - company_opportunities (Phase 3.1) has no field for a card's
--    "deliverables" / "constraints" sections — the blueprint's §2.0.3
--    model only defined id/company_id/path_id/title/description/status.
--    Both are opportunity-level facts a company states at posting time
--    (not derived from task decomposition, which doesn't exist yet), so
--    they are added here as two more nullable free-text columns on the
--    same table, not a new entity.
--  - No existing table stores "the one opportunity a student has currently
--    selected" — genuinely missing, not a duplicate of student_opportunity_
--    matches (which stores every ranked candidate, not a chosen one) or of
--    partner_phase3_projects (company-side commit, unrelated to student
--    intent).

ALTER TABLE company_opportunities
  ADD COLUMN IF NOT EXISTS deliverables TEXT NULL AFTER description,
  ADD COLUMN IF NOT EXISTS constraints_text TEXT NULL AFTER deliverables;

-- ---------------------------------------------------------------------------
-- Student <-> Opportunity selection (§6.0 step 4: "Student expresses
-- interest"). One row per student (PRIMARY KEY student_id) -- same
-- single-current-choice convention already used by user_selected_path
-- (Phase 1). Selecting a different opportunity overwrites this row rather
-- than accumulating history; that matches "persist the student's selected
-- opportunity" (singular) in the Phase 3.2 request. The score fields are a
-- point-in-time snapshot of student_opportunity_matches at the moment of
-- selection -- so the record of "what the student saw when they chose"
-- survives even if the live score changes later (their skill gap analysis
-- is re-run, etc.) -- never recomputed here, only copied.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS student_opportunity_selections (
  student_id INT UNSIGNED NOT NULL,       -- users.id
  opportunity_id INT UNSIGNED NOT NULL,   -- company_opportunities.id
  coverage_score DECIMAL(5,2) NULL,       -- snapshot from student_opportunity_matches
  rrf_score DECIMAL(10,6) NULL,
  fit_label VARCHAR(20) NULL,
  algorithm_version VARCHAR(20) NULL,
  selected_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (student_id),
  KEY idx_student_opportunity_selections_opportunity (opportunity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Give Estarta's seeded Phase 3.1 opportunity real deliverables/constraints
-- text so the card has real content to render end-to-end, sourced from the
-- same real profile as the rest of the Estarta seed (docs/company-
-- intelligence/company-profiles/ESTARTA_PROFILE.md's Technical
-- Consulting / Data & AI service lines) -- not invented filler copy.
UPDATE company_opportunities
SET
  deliverables = 'A working ML pipeline (data ingestion -> training -> serving) for a real client-style workload, plus documentation handoff, matching Estarta''s Technical Consulting service line (Development & Engineering, Data Engineering).',
  constraints_text = 'Team must use Python for the modeling/serving layer; work is scoped to fit within a single QOYN Phase 3 cohort cycle; no client production credentials are shared until Phase 3 review sign-off.'
WHERE id = 1
  AND company_id = (SELECT id FROM (SELECT id FROM partners WHERE email = 'onboarding+estarta@qoyn.platform') p)
  AND deliverables IS NULL;
