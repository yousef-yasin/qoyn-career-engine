-- M0 — Company Approval Gate (QOYN_Phase3_Master_Specification.md §28).
-- Additive only. `approved_at` is the durable, persistent approval flag —
-- deliberately NOT encoded purely as a `status` value, since `status`
-- keeps moving forward after approval (ANALYZED -> PROJECT_READY_FOR_STUDENTS
-- -> MATCHED/EXCEPTION_PENDING -> PUBLISHED) and re-running Auto Assign
-- must keep working after the first approval without re-checking a
-- transient status string. `approved_by` mirrors the existing
-- partner_id/reviewed_by audit-trail convention used elsewhere in this
-- schema (e.g. phase3_partner_reviews.partner_id).
ALTER TABLE partner_phase3_projects
  ADD COLUMN IF NOT EXISTS approved_at DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS approved_by INT NULL DEFAULT NULL;

-- Backward compatibility: any project that already has a real match_json
-- successfully went through Auto Assign under the pre-gate rules (this
-- predates the gate entirely -- verified live: project 12 is PUBLISHED
-- with real teams/assignments, project 11 is REVIEWING with real
-- match_json, both from before this migration). Without this backfill the
-- new server-side gate in match.php would retroactively block re-running
-- Auto Assign on projects the company already, functionally, approved by
-- the act of successfully matching them. A project that never reached a
-- real match (match_json IS NULL) is untouched -- it goes through the new
-- gate normally, which is the actual intended new behavior, not a break.
UPDATE partner_phase3_projects
SET approved_at = NOW(), approved_by = partner_user_id
WHERE match_json IS NOT NULL
  AND approved_at IS NULL;
