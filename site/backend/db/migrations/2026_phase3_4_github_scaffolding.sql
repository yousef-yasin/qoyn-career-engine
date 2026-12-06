-- Phase 3.4 — GitHub App/OAuth registration + repo/branch scaffolding
-- ONLY (D3, APPROVED), per PHASE3_MASTER_BLUEPRINT.md §2.7/§9/§11.
-- PR/webhook/roster-attribution wiring is explicitly NOT part of this
-- migration or this phase — see api/company_opportunity_repo_scaffold.php.
--
-- Scope: additive only, same conventions as every other 2026_phase3_*.sql
-- migration (no DROP, no FK constraints, ENGINE=InnoDB, CHARSET=utf8mb4).
-- Safe to re-run.

CREATE TABLE IF NOT EXISTS phase3_project_repos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id INT NOT NULL,               -- partner_phase3_projects.id
  repo_full_name VARCHAR(255) NOT NULL,  -- e.g. "qoyn-org/phase3-project-24"
  repo_html_url VARCHAR(500) NULL,
  default_branch VARCHAR(100) NOT NULL DEFAULT 'main',
  installation_id BIGINT UNSIGNED NULL,  -- GitHub App installation this repo was created under
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_phase3_project_repos_project (project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
