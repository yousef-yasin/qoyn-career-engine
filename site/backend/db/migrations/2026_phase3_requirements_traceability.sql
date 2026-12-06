-- M1 — Requirements + Traceability (QOYN_Phase3_Master_Specification.md
-- §6-7 "Requirements Generation"/"Requirements Must Be Traceable", §22/§59
-- "Requirement -> Task Traceability", §18.4/§53.3 source classification).
-- Additive only.
--
-- source values (spec §18.4 -> this codebase's naming, "where applicable"
-- per the exact scope requested): COMPANY_CONFIRMED (spec's "Authoritative
-- Information" -- directly supplied by the company; server-assigned only,
-- from the existing company_opportunity_criteria table, NEVER AI-set),
-- AI_DERIVED (spec's "Derived Information"), AI_RECOMMENDATION (spec's
-- "Recommendation"), UNKNOWN (spec's "Unknown" -- an open question, not a
-- real implementable requirement).
CREATE TABLE IF NOT EXISTS phase3_project_requirements (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id INT NOT NULL,
  requirement_key VARCHAR(20) NOT NULL,
  req_type VARCHAR(20) NOT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT NOT NULL,
  source VARCHAR(30) NOT NULL DEFAULT 'AI_DERIVED',
  display_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_project_requirement_key (project_id, requirement_key),
  KEY idx_phase3_project_requirements_project (project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Additive, per-task traceability: which requirement_key(s) this task
-- implements. JSON array of strings, matching the exact denormalized-array
-- convention phase3_tasks already uses for dependencies_json/skills_json/
-- acceptance_json -- not a join table, for consistency with those.
ALTER TABLE phase3_tasks
  ADD COLUMN IF NOT EXISTS requirement_ids_json TEXT NULL;
