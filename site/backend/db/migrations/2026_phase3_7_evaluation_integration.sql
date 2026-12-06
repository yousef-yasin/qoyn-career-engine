-- Phase 3.7 — Evaluation Integration (D5: Rubric Engine criteria + grade_task
-- wiring, as a labeled AI first-pass; skill-evidence write-back reuses the
-- existing user_skills table, no new signal store). Additive only.

ALTER TABLE phase3_task_submissions
  ADD COLUMN IF NOT EXISTS ai_grade_status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
  ADD COLUMN IF NOT EXISTS ai_grade_json LONGTEXT NULL,
  ADD COLUMN IF NOT EXISTS ai_graded_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS ai_grade_error VARCHAR(255) NULL;

-- Submissions that already existed before this migration predate the AI
-- first-pass integration entirely -- they must not be silently swept into
-- the background grading queue (ADD COLUMN's DEFAULT 'PENDING' backfills
-- every existing row). Only submissions created AFTER this migration
-- (via the column's own DEFAULT on a fresh INSERT) should ever be graded.
UPDATE phase3_task_submissions
SET ai_grade_status = 'SKIPPED', ai_grade_error = 'PRE_EXISTING_BEFORE_PHASE3_7'
WHERE ai_grade_status = 'PENDING';
