-- Phase 3.8 — GitHub PR/webhook/roster-attribution (second half of D3),
-- per PHASE3_MASTER_BLUEPRINT.md §2.7/§9/§11. Builds on Phase 3.4's
-- repo-per-project scaffolding (phase3_project_repos) -- this migration
-- adds branch/PR tracking only. Additive only, same conventions as every
-- other 2026_phase3_*.sql migration (no DROP, no FK constraints,
-- ENGINE=InnoDB, CHARSET=utf8mb4). Safe to re-run.

CREATE TABLE IF NOT EXISTS phase3_task_prs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id INT NOT NULL,               -- partner_phase3_projects.id
  task_id INT NOT NULL,                  -- phase3_tasks.id
  student_id INT NOT NULL,               -- users.id -- roster attribution
  repo_full_name VARCHAR(255) NOT NULL,
  branch_name VARCHAR(255) NOT NULL,
  pr_number INT NOT NULL,
  pr_html_url VARCHAR(500) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'OPEN', -- OPEN / MERGED / CLOSED
  merged_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_phase3_task_prs_repo_pr (repo_full_name, pr_number),
  KEY idx_phase3_task_prs_task_student (task_id, student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
