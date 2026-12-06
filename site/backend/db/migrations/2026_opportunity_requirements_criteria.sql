-- Opportunity-level structured requirements/skills + company-authored
-- evaluation/acceptance criteria + persisted AI Opportunity analysis.
--
-- Next link in the product flow after Company -> structured company
-- intelligence -> deterministic Career Path matching:
--   Opportunity/Project -> company-defined requirements/skills ->
--   company-defined evaluation/acceptance criteria -> AI analysis
--   (extraction/organization only, never a path or score) -> architect ->
--   student distribution -> grading (existing pipeline, criteria now
--   sourced here instead of AI-invented).
--
-- Design notes:
--   - company_opportunity_skills is deliberately SEPARATE from the
--     company-wide company_technical_skills (built in the prior phase) --
--     an Opportunity's real skill needs are project-specific, not the
--     same as the company's overall stack. Same shape (opportunity_id,
--     skill_id, weight, source), same canonical `skills` catalog, same
--     fixed weight=3 default (never AI-controlled), same reasoning: no
--     numeric field here is ever read as an AI-assignable magnitude.
--   - company_opportunity_criteria is plain, ordered, company-authored
--     text -- the authoritative source api/phase3/architect.php's
--     acceptance_json generation switches to when present (falling back
--     to its existing AI-invented + bounded-list-backfilled behavior,
--     completely unchanged, when a project has no opportunity_id or the
--     opportunity has no authored criteria yet).
--   - company_opportunity_analysis persists the AI's structured read of
--     an Opportunity (extraction/organization only). No column here can
--     hold a path_id, role_key, or numeric score -- the deterministic
--     Career Path association (company_opportunities.path_id) stays the
--     sole source of truth, never overwritten by this table.
--
-- Additive only, same convention as every other migration in this
-- project (no DROP, no FK constraints, ENGINE=InnoDB, CHARSET=utf8mb4).
-- Safe to re-run.

CREATE TABLE IF NOT EXISTS company_opportunity_skills (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  opportunity_id INT UNSIGNED NOT NULL,   -- company_opportunities.id
  skill_id INT NOT NULL,                  -- skills.id (canonical catalog)
  weight INT NOT NULL DEFAULT 3,
  source VARCHAR(30) NOT NULL DEFAULT 'company_provided',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_company_opportunity_skills (opportunity_id, skill_id),
  KEY idx_company_opportunity_skills_skill (skill_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS company_opportunity_criteria (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  opportunity_id INT UNSIGNED NOT NULL,   -- company_opportunities.id
  criterion_text TEXT NOT NULL,
  display_order INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_company_opportunity_criteria_opportunity (opportunity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS company_opportunity_analysis (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  opportunity_id INT UNSIGNED NOT NULL,   -- company_opportunities.id
  analysis_json LONGTEXT NOT NULL,
  ai_model VARCHAR(80) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_company_opportunity_analysis (opportunity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
