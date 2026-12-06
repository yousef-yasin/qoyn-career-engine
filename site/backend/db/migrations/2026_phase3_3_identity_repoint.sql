-- Phase 3.3 — D1 identity repoint (authorization only), per
-- PHASE3_MASTER_BLUEPRINT.md Revision 3, approved decision D1
-- (docs/specifications/PHASE3_MASTER_BLUEPRINT.md §12, §7.0, §11 Phase 3.3).
--
-- No schema change: company_id/opportunity_id already exist on
-- partner_phase3_projects (added in 2026_phase3_1_foundation.sql).
-- partner_user_id is NOT dropped, NOT renamed, and no existing row's
-- partner_user_id value is changed by this migration -- it stays fully
-- backward-compatible for the two display JOINs that still read it
-- (my_tasks.php, my_results.php, showing the posting partner's name to
-- students) and for the other, unrelated columns that record "which
-- partner user did X" (phase3_partner_reviews.partner_id,
-- phase3_team_reviews.partner_id via phase3_sync_team_review(),
-- phase3_task_selection.selected_by_partner_id, chat_threads.company_id
-- via phase3_ensure_team_chat()) -- none of those are touched by this
-- phase; only the *authorization* check ("is this the requesting
-- partner's project") moved from partner_user_id to company_id across the
-- 14 live files that gate on it (api/partner_phase3_save.php and 13 files
-- under api/phase3/).
--
-- This statement is the one substantive DB action: a defensive re-run of
-- the same backfill 2026_phase3_1_foundation.sql already ran, in case any
-- project was created between Phase 3.1 and 3.3 through a path that
-- didn't set company_id. Verified before writing this file: 0 of 14 live
-- partner_phase3_projects rows currently have company_id IS NULL (the
-- legacy create path in partner_phase3_save.php was also fixed in this
-- phase to set company_id going forward) -- this UPDATE is expected to
-- affect 0 rows on a normal re-run, and is safe to run again if it ever
-- isn't.
UPDATE partner_phase3_projects p
JOIN users u ON u.id = p.partner_user_id
JOIN partners pt ON pt.email = u.email
SET p.company_id = pt.id
WHERE p.company_id IS NULL;
