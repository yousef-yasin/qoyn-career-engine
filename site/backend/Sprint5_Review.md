# Sprint 5 – Phase 7: Architectural and Implementation Review

**Subject:** Sprint 5 — Company AI Analysis & Company↔Path↔Student Matching Pipeline (built on top of the pre-existing "My Company" dashboard feature). This is unrelated to, and shares no code with, the `rubric-engine/` subsystem's own Sprint 1–4 history in this repository — see Section 10 for why that matters.

**Mode:** Review only. No implementation file was modified in producing this document. Confirmed independently via `git status`/`git diff` (for the tracked `utbn-backend` repo) and a full file-mtime sweep (for `utbn-web`, which is not under git — see Section 8) re-run at the close of this review.

**Scope reviewed:** Phase 2 (schema), Phase 3 (Company Analysis Pipeline), Phase 4 (Company↔Path Matching), Phase 5 (Company↔Student Matching + shared migration), Phase 6 (Company Results Dashboard: one read endpoint + UI + a `lib/` extraction refactor of Phase 5).

**Method:** Direct re-reading of the full source of all 5 Sprint 5 backend files (`api/company_ai_analyze.php`, `api/company_path_match.php`, `api/company_student_match.php`, `api/company_results_get.php`, `lib/student_progress.php`), both Sprint 5 migrations, and both Sprint 5 frontend files (`company_dashboard.php`'s Phase 6 diff, `company_results.php`) — not reliance on memory of authorship. Every endpoint's auth guard, happy path, and documented error path was re-executed fresh against the real, live database in this review (not trusted from prior phases' self-reports). Two independent live Gemini runs were captured this phase specifically to characterize determinism honestly.

---

## 1. Scope Reviewed

| Phase | Deliverable | Location |
|---|---|---|
| Phase 2 | Schema: `company_ai_analysis`, `company_path_matches` | `db/migrations/2026_sprint5_company_ai_matching.sql` |
| Phase 3 | Company Analysis Pipeline | `api/company_ai_analyze.php` |
| Phase 4 | Company↔Path Matching Pipeline | `api/company_path_match.php` |
| Phase 5 | Company↔Student Matching Pipeline + schema | `api/company_student_match.php`, `db/migrations/2026_sprint5_company_student_matching.sql` |
| Phase 6 | Results Dashboard (read endpoint + UI) + shared-logic extraction | `api/company_results_get.php`, `lib/student_progress.php`, `company_results.php`, `company_dashboard.php` (nav link only) |
| Phase 7 | This review | `Sprint5_Review.md` (this file), `Sprint5_Approval.md` |

## 2. Architecture & Schema Summary

Two new tables, both additive (`CREATE TABLE IF NOT EXISTS`), both `InnoDB`/`utf8mb4`, both re-confirmed idempotent in this review by re-running each migration a further time (zero errors, zero row change):

- **`company_ai_analysis`** — append-only log. `(id, company_id, analysis_json, ai_model, created_at)`, indexed on `(company_id, created_at)` for "latest" lookups. No unique constraint on `company_id` — every run is kept.
- **`company_path_matches`** — current-state table. `(id, company_id, path_id, match_score, reason, ai_model, created_at, updated_at)`, `UNIQUE (company_id, path_id)` — upsert-shaped.
- **`company_student_matches`** (Phase 5) — current-state table, same shape as above plus a non-unique `path_id` for context, `UNIQUE (company_id, student_id)`.

`company_id` throughout means `partners.id`, not `users.id` — this distinction was established (and a pre-existing bug in unrelated company-facing code discovered because of it) in the earlier, pre-Sprint-5 "My Company" dashboard work, and Sprint 5 carries it forward consistently in all three new tables and all four new endpoints. No FK constraints anywhere, matching this schema's actual practice everywhere else in the database (verified in Phase 2 by inspecting every existing table for FK usage — none found).

## 3. Per-Phase Review

**Phase 2 — Schema.** Investigated `partners`/`company_path_offers`/`learning_paths`/four pre-existing AI-analysis tables before writing anything, per its own explicit instruction. Found no reusable table for either need. Re-confirmed in this review: `DESCRIBE` on both tables matches the migration file exactly; re-running both migrations a further time changes nothing.

**Phase 3 — `company_ai_analyze.php`.** Loads the company by the same email-match lookup every company-facing endpoint in this codebase already uses (`partners.email = session email` — `partners` has no FK to `users`, email is the only link, enforced unique by `auth_emails`). Builds a prompt from real profile fields only, explicitly marking each empty field "not provided" rather than omitting it silently. Calls `qoyne_gemini_ask()` (`lib/gemini_client.php`) — no second HTTP/model-resolution implementation. Validates the response (fence-stripping + required-key check) before insert. Re-run fresh in this review: real Gemini call succeeded, JSON validated, new row appended (`company_ai_analysis` row count for the test company went from 3 to 4 in this review's own test run — see Section 7).

A real, pre-existing infrastructure defect was found and fixed during Phase 3, with explicit user sign-off before the change: `.env`'s forced `GEMINI_MODEL` pointed at a model Google now rejects for this key, and the shared client's own retry/auto-discovery logic could not self-heal it (a scoring quirk re-picked the same broken model). Fixed by changing the one config value to a verified-working model and clearing the stale model cache. See Section 9 for why this is recorded as a sanctioned exception rather than in-scope Sprint 5 work.

**Phase 4 — `company_path_match.php`.** Reads Phase 3's latest analysis read-only (fails `409 NO_COMPANY_ANALYSIS` if absent — never silently regenerates it). Loads all published, non-deleted `learning_paths` directly (the `paths` view used elsewhere in this codebase does not expose `is_published`/`is_deleted`/`description`). Enriches each path with real `career_roles.role_name` and `role_required_skills`, deliberately excluding `career_roles.role_desc` because every real row holds the same placeholder text ("ESCO-based role mapping") — including it would manufacture the appearance of content. One batched Gemini call scores every path at once (not one call per path) — a deliberate choice, recorded in-line, to avoid rate-limit thrashing and because this codebase's own precedent for AI matching (`partner_phase3_projects.match_json`) is already one holistic pass over multiple candidates, not N separate calls. Re-run twice fresh in this review with real data — see Section 7 for the determinism evidence this produced.

**Phase 5 — `company_student_match.php`.** Reads Phase 3's analysis and Phase 4's path matches read-only (fails cleanly and distinctly for each missing prerequisite — `409 NO_COMPANY_ANALYSIS` vs `409 NO_PATH_MATCHES`, both independently re-confirmed in this review using a second real company that had run Phase 3 but not yet Phase 4). Loads students via `user_selected_path` (real enrollment data), de-duplicated to one row per student. Progress is computed from `user_level_predictions` plus real PASS counts from `phase2_submissions`/`phase3_task_submissions` — the same "completed project" definition the pre-Sprint-5 Portfolio and company-dashboard stats already use, not a new one invented for this phase.

**Phase 6 — `company_results_get.php` + `company_results.php` + `lib/student_progress.php`.** The one new endpoint this phase added is read-only and duplicates no write logic — it reads the same three tables Phases 3–5 already populate. Company profile summary is deliberately *not* re-fetched here; the frontend calls the pre-existing `company_dashboard_get.php` directly. The student-progress/skills query block that Phase 5 had written inline was extracted into `lib/student_progress.php` and Phase 5's own endpoint was refactored to call it — re-run fresh against real data immediately after the extraction in that phase's own verification, and re-run again in this review, with identical shape/behavior both times. This is the one place Sprint 5 modified a file it had itself created in an earlier phase (Phase 5); it did not modify anything from before Sprint 5.

## 4. Layer Separation

Confirmed by a fresh grep across all four Sprint 5 endpoints in this review: **zero** cross-includes between `company_ai_analyze.php`, `company_path_match.php`, `company_student_match.php`, and `company_results_get.php`. None requires or includes another. Each depends only on `config/db.php` and, where needed, `lib/gemini_client.php` and/or `lib/student_progress.php`. Phases relate to each other exclusively through the database (Phase 4 reads what Phase 3 wrote; Phase 5 reads what Phases 3–4 wrote; Phase 6 reads what Phases 3–5 wrote) — never by one endpoint calling another's PHP file directly. A fresh grep of both `lib/` files in this review confirms neither requires or includes anything under `api/` — no circular dependency in either direction.

## 5. Dependency Correctness

Every phase's data dependency points strictly backward:

- Phase 3 depends only on `partners` (via session email) and the shared Gemini client.
- Phase 4 depends on Phase 3's saved analysis (read-only) plus `learning_paths`/`career_roles`/`role_required_skills`.
- Phase 5 depends on Phase 3's analysis and Phase 4's path matches (both read-only) plus `user_selected_path`/`user_skills`/`user_level_predictions`/`phase2_submissions`/`phase3_task_submissions`.
- Phase 6 depends on all three tables Phases 3–5 populate (read-only) and re-uses the pre-existing `company_dashboard_get.php` on the frontend, plus Phase 5's own extracted helper.

No later phase's endpoint is imported or called by an earlier one. No instance of a forward reference was found.

## 6. Determinism

The pipeline's **orchestration** (loading, prompt construction, response validation, upsert targeting) is fully deterministic — re-confirmed in this review: two consecutive real calls to `company_path_match.php` for the same company both returned exactly the same 4 `path_id`s, in the same validated shape, both upserting into the same 4 existing rows (row count held at 4 across both runs, not 8).

The **AI's numeric judgment is not deterministic**, and this review deliberately does not claim otherwise. Captured fresh in this review, same company, two consecutive real runs:

| path_id | Run 1 | Run 2 |
|---|---|---|
| 12 | 60 | 50 |
| 18 | 10 | 10 |
| 19 | 80 | 80 |
| 20 | 50 | 45 |

Two of four scores moved (by 10 and 5 points respectively) between otherwise-identical runs; two coincided. This is expected behavior for an LLM call at `temperature: 0.2` (a deliberately low but non-zero value, set in the shared client — not something Sprint 5 introduced or could change without touching that shared file) and is treated as an accepted characteristic of the feature, not a defect. Every phase's validation logic (dropping any `path_id`/`student_id` not in the real known set, clamping score to 0–100, requiring a non-empty reason) is itself deterministic and was exercised successfully on every one of the roughly dozen live runs performed across Sprint 5 to date — no hallucinated ID was ever actually observed in practice, though the defensive code path for one exists and was verified by direct reading rather than by forcing a live hallucination.

## 7. Immutability

`company_ai_analysis` is genuinely append-only, re-confirmed with fresh evidence in this review: before this review's own test run the real test company held 3 rows; one real `company_ai_analyze.php` call added a 4th; no earlier row was touched (`INSERT`, never `UPDATE`, matches the file's own SQL).

`company_path_matches` and `company_student_matches` are **not** immutable, by design — they represent current best-known state, not history, and are upserted (`ON DUPLICATE KEY UPDATE`) on every re-run. Re-confirmed in this review: two consecutive `company_path_match.php` calls left the row count unchanged at 4 while `match_score`/`reason`/`updated_at` changed on the existing rows. This distinction — one table immutable-by-design, two mutable-by-design — was a deliberate architectural choice made explicitly in Phase 2's migration comments and is being restated here, not newly discovered.

## 8. Implementation Drift / No Previous-Sprint Artifacts Modified

`utbn-web` is not under git version control (confirmed early in this session: `git status` at the workspace root fails with "not a git repository"; the only tracked repo is `utbn-backend`). This review therefore uses two independent methods:

**`utbn-backend` (git-tracked):** `git status --short`, re-run at the close of this review, shows exactly the expected Sprint 5 file set as untracked additions (`api/company_ai_analyze.php`, `company_path_match.php`, `company_student_match.php`, `company_results_get.php`, `lib/student_progress.php`, both Sprint 5 migrations) plus the two pre-existing, already-disclosed sanctioned exceptions below. `git diff .env` shows exactly one changed line (`GEMINI_MODEL`). No file that existed before Sprint 5 began shows as modified.

**`utbn-web` (mtime-based, independent of memory):** A fresh `ls --time-style=full-iso` sweep in this review establishes a precise, tool-verified timeline:

| File | Last modified | Relative to Sprint 5 start (18:15:44) |
|---|---|---|
| 8 legacy `company_*.php` pages (analytics/chat/phase1-3/reviews/submission/viewers) | 2026-06-28 18:44 | Untouched for the entire life of this repository |
| `company.php` | 2026-08-08 16:49 | Before Sprint 5 — untouched since |
| `company_dashboard_get.php`, `company_profile_update.php`, `company_logo_upload.php` (backend) | 2026-08-08 16:56–17:25 | Before Sprint 5 — untouched since |
| `lib/gemini_client.php` | 2026-08-07 20:00 | Before Sprint 5 — untouched since |
| `login.php`, `partner_me.php`, `signup_partner.php`, all Portfolio endpoints | 2026-06-28 / 2026-08-07–early 08-08 | Before Sprint 5 — untouched since |
| Sprint 5 files (migrations, 4 endpoints, `lib/student_progress.php`, `company_results.php`) | 2026-08-08 18:15–18:59 | Sprint 5's own window |
| `company_dashboard.php` | 2026-08-08 18:59 | Sprint 5 Phase 6 — the one sanctioned exception, see Section 9 |

No file outside this accounted-for set shows a modification time inside or after Sprint 5's window.

## 9. Sanctioned Exceptions to "No Previous-Sprint Artifacts Modified"

Two files that predate Sprint 5 were touched, both with explicit real-time user approval at the point of change, both minimal and independently re-verified in this review to be exactly as narrow as approved:

1. **`.env` — `GEMINI_MODEL`** (Phase 3). One line changed, confirmed via `git diff`. Fixing a broken shared-infrastructure config value was presented as a choice to the user (fix it vs. leave the pipeline blocked) before being made; the user chose to fix it.
2. **`company_dashboard.php` — one nav link** (Phase 6, "AI Results" → `company_results.php`, plus the small flex wrapper needed to keep the header's two-zone layout intact). No inline-editing logic, API call, or data field on that page was touched — confirmed by re-reading the file's diff in this review.

Neither exception was silently made; both are recorded here for visibility rather than omitted.

## 10. Naming Note: `rubric-engine/Sprint5_*.md` Would Have Been the Wrong Location

This repository already contains `rubric-engine/Sprint2_Approval.md` through `Sprint4_Review.md` — a completely separate, unrelated PHP subsystem (a rubric/weighting/aggregation engine) with its own independent sprint numbering. `rubric-engine/Sprint4_Approval.md` explicitly states *"Sprint 5 has not been started. This record approves and closes Sprint 4 only"* — meaning that subsystem's own next sprint would also be called "Sprint 5." Placing this Sprint 5's review documents inside `rubric-engine/` would have created a name collision with an unrelated, not-yet-started body of work. This review's documents are placed at the `utbn-backend` project root instead (`Sprint5_Review.md`, `Sprint5_Approval.md`, this file and its companion), with titles that name the actual subject (Company AI Analysis & Matching), to avoid any ambiguity about which "Sprint 5" is which.

## 11. Known Limitations / Deliberate Scope Boundaries

None of these are defects; each was a conscious choice made and disclosed at the time, restated here for completeness:

- No match-score threshold anywhere — every published path and every enrolled-in-a-matched-path student gets a row in the respective table regardless of how low the score is (a real path scored 10/100 in this review's own test data). Filtering by score is left for a future, explicitly-scoped decision.
- `career_roles.role_desc` is excluded from every prompt (uniform placeholder text, no real signal).
- Company email is not editable anywhere in this feature (a pre-Sprint-5 decision, carried forward unchanged) — it is the login credential and the only link between `partners` and `users`.
- The "no published paths" (Phase 4) and "no students enrolled in matched paths" (Phase 5) empty-result branches were verified by direct code reading, not exercised with real data forced into that state, since doing so would have required deleting genuine enrollment/path rows.
- `uploads/company_logos/` currently exists as an empty directory (created and then emptied during earlier live-data testing of the pre-Sprint-5 logo upload feature) — harmless, noted for completeness only.

## 12. Classified Findings

**No Critical findings.** Per standard review discipline, only a Critical finding would justify an implementation change during a review phase; none was found, so no code was changed while producing this document.

| # | Finding | Classification |
|---|---|---|
| 1 | AI match scores are not reproducible run-to-run (Section 6) — an inherent property of the underlying model call, not something this pipeline's own code controls | Recommendation — worth stating explicitly to any future consumer of `match_score`, not an implementation defect |
| 2 | No score threshold exists on either match table (Section 11) — every published path/eligible student always gets a row | Recommendation — a natural Sprint 6 candidate if the product wants to hide low-fit matches |
| 3 | Defensive hallucinated-ID handling (Section 6) has never been exercised by an actual model hallucination in ~12 real runs across Sprint 5 — verified by code reading only | Minor — low risk, but worth a deliberately-malformed-response test if this pipeline is extended |
| 4 | `uploads/company_logos/` empty directory (Section 11) | Recommendation — cosmetic only |

## 13. Sprint 6 Readiness

Sprint 5 delivers: real AI company analysis (Phase 3), real AI path matching (Phase 4), real AI student matching (Phase 5), and a real dashboard to view all three (Phase 6). Natural next steps, none started or assumed by this review:

1. Score-threshold / filtering controls for the match tables (Finding 2).
2. A deliberately-malformed-response test harness for the hallucinated-ID defense (Finding 3).
3. Any student-facing surface of these matches (explicitly out of scope for all of Sprint 5 — "No student matching" was Phase 3/4's own instruction in the sense of *evaluating* students; Phase 5 *does* evaluate students but nothing here shows a match to the student themselves).

---

*End of Sprint 5 Review.*
