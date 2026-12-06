-- "Discover Your Best Path" feature — persistence layer.
--
-- One row per discovery run: the questionnaire answers the student gave,
-- the top-3 results the AI returned (career_roles-linked or external), and
-- which one (if any) the student chose. Mirrors the append-only-run +
-- explicit-selection shape already used by student_ai_analysis /
-- student_career_recommendations (lib/student_ai_pipeline.php) — no new
-- pattern introduced.
--
-- Safety: CREATE TABLE IF NOT EXISTS only, same ENGINE/CHARSET as every
-- other table in this database, no FK constraints (matches this schema's
-- existing practice everywhere else). Safe to re-run.

CREATE TABLE IF NOT EXISTS student_path_discovery_sessions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,        -- users.id
  answers_json LONGTEXT NOT NULL,          -- the questionnaire answers submitted
  results_json LONGTEXT NOT NULL,          -- the top-3 recommendations returned
  ai_model VARCHAR(80) NULL,
  selected_result_index TINYINT NULL,      -- index into results_json the student chose, if any
  selected_is_internal TINYINT(1) NULL,    -- 1 = matched an existing QOYN career_roles/learning_paths entry
  selected_at TIMESTAMP NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_student_path_discovery_student (student_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
