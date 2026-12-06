# Sprint 6 – Phase 1: Design — Student AI Profile & Recommendation Engine

**Document Type:** Design Only. No code, migration, or endpoint was written or modified in producing this document.
**Subject:** unrelated to, and shares no code with, the `rubric-engine/` subsystem's own sprint history in this repository (see Sprint 5's own `Sprint5_Review.md` §10 for why that distinction matters — that subsystem has its own independent, not-yet-started "Sprint 5/6").
**Method:** direct inspection of the real, live database schema and real row counts for every table this design touches or reuses (not assumed from memory), plus direct reading of Sprint 5's actual source (`api/company_*.php`, `lib/company_ai_pipeline.php`, `lib/student_progress.php`) to mirror its architecture precisely rather than approximately.

---

## 0. What Sprint 5's Architecture Actually Is (the pattern being followed)

Read directly from Sprint 5's own code, not paraphrased from memory:

1. **Identity resolution**: session → real row, via the simplest reliable key available. For companies this was `partners.email = session email` (no FK exists between `partners` and `users`). For students this is simpler: `users.id` **is** the student's identity everywhere already (`user_skills.user_id`, `user_selected_path.user_id`, `phase2_submissions.user_id`, `company_student_matches.student_id`, etc.) — no second identity table, no email-matching step needed.
2. **Append-only analysis log**: one table per AI-analysis concept (`company_ai_analysis`), never updated, always inserted — `id, {subject}_id, analysis_json, ai_model, created_at`.
3. **Upsert "current match" table**: one table per match concept (`company_path_matches`, `company_student_matches`), `UNIQUE(subject_id, target_id)`, `INSERT ... ON DUPLICATE KEY UPDATE`, plus `updated_at`.
4. **One Gemini call per pipeline stage, batched, not per-candidate**: a single prompt lists every candidate (every published path, every eligible student) and asks for one JSON array back — never N sequential calls for N candidates.
5. **Extraction-into-lib pattern**: the actual pipeline work lives in `lib/{subject}_ai_pipeline.php` as plain functions taking `(mysqli $conn, int $subject_id)`; the HTTP endpoint is a thin wrapper (auth → resolve id → call function → emit result); the automation worker calls the exact same functions with no session at all. This is Sprint 5.5's own pattern, added specifically so the worker and the endpoint never diverge.
6. **Honesty discipline in every prompt**: every field is either the real value or an explicit `"not provided"` string; the prompt explicitly instructs the model not to invent anything; every response is validated (fence-stripped, `json_decode`d, required keys checked) and any ID in the response that doesn't match a real, known candidate ID is silently dropped, never saved.
7. **No FK constraints** anywhere (matches the rest of this schema's actual practice), `CREATE TABLE IF NOT EXISTS` migrations, `InnoDB`/`utf8mb4`.
8. **Change-detection + queue + worker** (Sprint 5.5): a "meaningful fields" list defines what counts as a real change; the write endpoint diffs before/after and enqueues idempotently (skip if already pending); a loopback-only worker claims one row at a time (`UPDATE ... WHERE status='pending'`, checked via `affected_rows`) and runs the pipeline stages in dependency order, stopping and recording the failing stage if one fails.

Every section below is designed against this same pattern, not a new one.

---

## 1. Investigation: What Already Exists for Students (real data, checked live)

This is the step Sprint 5 Phase 2 also did first, and it surfaced something important: **the student side of this schema already has several partial, overlapping attempts at exactly this feature**, built at different times, never fully wired together. A design that ignores them would duplicate real infrastructure; naming them is the point of this section.

| Table | Rows (real) | What it actually is |
|---|---|---|
| `student_profiles` | 18 | bio, country, graduation_year, links, avatar — real, already Portfolio-owned (Sprint 1-4) |
| `user_skills` + `skills` | — | real skill claims with `confidence`, already Portfolio-owned |
| `user_level_predictions` | — | `level_label`, `phase2_ready`, `phase3_ready` — written by an external ML microservice (`AI_SERVICE_URL=http://127.0.0.1:8001/predict_level`, called from `api/ai_predict_level.php`) — **not Gemini** |
| `qpe_snapshots` / `qpe_user_events` | 3 / 39 | `qpe_score`, `confidence_score`, `potential_label`, `features_json` — a real, separate "potential" scoring system (`api/qpe_analyze.php`), computed in-PHP, not via any external AI service or Gemini |
| `job_simulations` + `job_simulation_cv_analysis` + `job_simulation_project_analysis` + `job_simulation_roadmaps` + `job_simulation_scores` | 16 / 13 / 16 / 13 / 13 | a **fully real, active** CV analysis + project analysis + roadmap + scoring system, but it calls its own separate local microservice (`api/job_simulator_analyze.php` → `curl_init("http://127.0.0.1:5006/job_simulator/analyze")`) — **not `lib/gemini_client.php`**, not Sprint 5's infrastructure |
| `user_role_analysis` | 0 | `user_id, target_role_id, best_role_id, best_score, details_json` — a role-recommendation table that exists but has **no writer anywhere in the codebase** (grepped; confirmed dormant/orphaned) |
| `user_selected_role` | 6 (real) | `user_id, role_key, role_name, score` — a real, populated, much simpler role-match table, also with no visible writer endpoint traced in this investigation beyond its existing rows |
| `career_roles` | 4 | `id, role_key, role_name, role_desc, created_at` — curated roles, 1:1 with the 4 published `learning_paths` Sprint 5 already scores (`ml_engineer`, `algorithm_engineer`, `fullstack`, `pentester`). `role_desc` is a uniform placeholder ("ESCO-based role mapping") for all four — already known from Sprint 5 Phase 4 to carry no real signal |
| `role_required_skills` | 7 | sparse — only `ml_engineer` populated. This is what Sprint 5 Phase 4 used for path-role skill context |
| `role_skills` (+ view `v_role_skills`) | **567** | `role_id → career_roles.id`, `skill_id → skills.id`, `weight`, `source='ESCO'` — a **much richer**, real, weighted skill-to-role mapping than `role_required_skills`, confirmed by direct join (180/103/143/141 rows across the 4 roles) |
| `onet_occupations` + related O*NET tables | 1016 / 3413 / 17951 / 120 / 18796 | a large, real, standard occupation taxonomy — populated, but not connected to `career_roles` or `role_skills` by any key checked in this investigation |
| `company_student_matches` (Sprint 5 Phase 5) | 18 (across 3 real companies) | **already computes, per company, a ranked list of which students fit it, with a real score and reason** — from the company's side of the same relationship this Sprint's "Company Recommendation" needs from the student's side |

**Conclusion this design is built on**: there is no need to invent CV analysis, project analysis, level prediction, or "potential" scoring — all four already exist, are real, and are populated by infrastructure Sprint 6 will *read from*, not replace. What's missing is exactly what the task names: a Sprint-5-shaped, Gemini-based *analysis and recommendation* layer that treats all of the above as real input signal — plus the one genuinely missing piece, a coherent skill-gap and career-recommendation output, which today exists only as two small, disconnected, mostly-empty fragments (`user_role_analysis`, `user_selected_role`).

---

## 2. Student AI Profile

**Not a new table.** Unlike `partners` (which needed new columns because company profile data lived in one under-filled row), a student's profile is already real and already spread across the tables in Section 1. "Student AI Profile" is a **read-only aggregation function**, exactly the role `lib/student_progress.php`'s `qoyne_student_progress_and_skills()` already plays for Sprint 5 Phase 5/6 — this design extends that same function's *shape* rather than inventing a second aggregator.

Proposed composition (all reused, nothing new to write):

| Signal | Source (existing, read-only) |
|---|---|
| Identity, bio, links | `student_profiles`, `users` |
| Skills | `user_skills` + `skills` (already what `qoyne_student_progress_and_skills()` returns) |
| Progress / readiness | `user_level_predictions`, `phase2_submissions`, `phase3_task_submissions` PASS counts (already what `qoyne_student_progress_and_skills()` returns) |
| Real project history | `phase2_submissions`, `phase3_task_submissions`, `portfolio_project_displays` — the exact same sources `portfolio_get.php` (Sprint 1-4) already aggregates |
| Certificates | `certificates` table, same source `portfolio_get.php` already reads |
| Potential signal | latest `qpe_snapshots` row, if one exists |
| Job-simulator signal | latest `job_simulation_scores` + `job_simulation_cv_analysis.strengths_json`/`weaknesses_json`, if any simulation exists for this student |
| Selected path | `user_selected_path` |

**Compatibility implication**: this function reads six-plus existing tables and writes to none of them. It cannot break anything upstream by construction.

---

## 3. Student AI Analysis

Direct mirror of `company_ai_analysis` / `company_ai_analyze.php`.

**New table** `student_ai_analysis` (append-only, matches `company_ai_analysis` exactly):
```
id, student_id, analysis_json, ai_model, created_at
KEY (student_id, created_at)
```

**New pipeline function** `qoyne_run_student_analysis($conn, $student_id)` in a new `lib/student_ai_pipeline.php`, mirroring `qoyne_run_company_analysis()`:
- Loads the Student AI Profile (Section 2).
- Builds a prompt using the same `"not provided"` honesty rule for every empty field.
- Calls `qoyne_gemini_ask()` — **the same shared client, unmodified**, zero new AI infrastructure.
- Validates JSON (same fence-stripping, same required-key check).
- Appends into `student_ai_analysis`.

**Output shape**, mirroring `company_ai_analysis`'s six fields with the natural student-side equivalents:
```json
{
  "summary": "...",
  "strengths": ["..."],
  "gaps": ["..."],
  "focus_areas": ["..."],
  "company_fit": "what kind of company/team this student would likely suit — mirrors company_ai_analysis's student_fit field",
  "profile_completeness_notes": "..."
}
```

**New endpoint** `api/student_ai_analyze.php` — thin wrapper mirroring `company_ai_analyze.php` exactly (session → `users.id` → call function → emit result). Auth guard: `require_login()`-equivalent (`$_SESSION["user_id"]` set, role is a student, i.e. not `"partner"` — the inverse of the company guard already used everywhere).

---

## 4. Company Recommendation

**Not a new pipeline. Not a new table. A read-only reuse of `company_student_matches`.**

Sprint 5 Phase 5 already computes, per company, "which students are a good fit and why" — `company_student_matches(company_id, student_id, path_id, match_score, reason, ai_model, updated_at)`. "Which companies fit *me*" is the exact same real data, filtered the other direction:

```sql
SELECT csm.company_id, p.company_name, csm.match_score, csm.reason, csm.updated_at
FROM company_student_matches csm
JOIN partners p ON p.id = csm.company_id
WHERE csm.student_id = ?
ORDER BY csm.match_score DESC
```

This is genuinely the most direct "reuse existing AI infrastructure, do not duplicate logic" outcome available in this whole design — it requires no Gemini call, no new table, and no new write path. It only becomes non-empty once a company has itself run Phases 3–5, which is the correct, honest behavior (a company can't be "recommended" to a student before it has a real analysis and real match scores of its own).

The only new artifact here is a **read query**, living inside the Section 6 dashboard endpoint — not a standalone pipeline stage, because there is no pipeline to run.

---

## 5. Skill Gap Analysis

**New capability, but deliberately not AI-first.** A skill gap between a real student and a real role is a **deterministic set comparison** against real weighted data (`role_skills`, 567 real rows) — computing it with Gemini would mean asking a model to do arithmetic a `JOIN` already does exactly and reproducibly. This mirrors the project's own established discipline (never let an AI call stand in for a fact that's already computable from real rows) — the same reasoning that kept `career_roles.role_desc` out of every Sprint 5 prompt because it carried no real signal, applied in the other direction: don't reach for AI where deterministic real data already gives the exact answer.

**Computation** (deterministic, no Gemini call):
```sql
SELECT rs.skill_id, s.skill_name, rs.weight
FROM role_skills rs
JOIN skills s ON s.id = rs.skill_id
WHERE rs.role_id = ?
  AND rs.skill_id NOT IN (SELECT skill_id FROM user_skills WHERE user_id = ?)
ORDER BY rs.weight DESC
```
`coverage_score` = `(sum of weights the student already has) / (sum of all weights for the role)` — a real, explainable percentage, not an AI judgment call.

**AI's role is narrow and explicitly secondary**: one short Gemini call turns the deterministic missing-skill list into a one-paragraph, plain-English narrative (`ai_summary`) — the same "pair a real computed number with an AI-written reason" pattern every Sprint 5 match row already uses (`match_score` is server-computed/clamped, `reason` is the only part Gemini contributes).

**New table** `student_skill_gaps`, upsert-shaped like `company_path_matches`:
```
id, student_id, role_id, coverage_score, missing_skills_json, ai_summary, ai_model,
created_at, updated_at
UNIQUE (student_id, role_id)
```

**New pipeline function** `qoyne_run_skill_gap_analysis($conn, $student_id)` — loops the 4 `career_roles` (same small, actionable scope Sprint 5 already committed to for paths), computes each gap deterministically, then one batched Gemini call narrates all 4 at once (same "one call per batch, not per candidate" rule), then upserts all 4 rows.

---

## 6. Career Recommendation

This is where the two dormant/thin prior tables (`user_role_analysis`, `user_selected_role`, Section 1) matter most. Neither matches Sprint 5's conventions (no `ai_model`, no free-text `reason`, `user_role_analysis` has no writer at all) and reviving either exactly-as-is would mean building Sprint 6 on a foundation this investigation cannot fully explain the history of. **Recommendation: build a new table that follows Sprint 5's exact shape, and explicitly leave the two old tables untouched** (Sprint 6 does not delete or migrate previous-sprint data) — a human decision for later on whether to formally deprecate them, not something this design silently resolves.

**New table** `student_career_recommendations`, upsert-shaped like `company_path_matches`:
```
id, student_id, role_id, match_score, reason, ai_model, created_at, updated_at
UNIQUE (student_id, role_id)
```

**New pipeline function** `qoyne_run_career_recommendation($conn, $student_id)`:
- Loads the Student AI Profile (Section 2) and the just-computed `student_skill_gaps` (Section 5) as real input context — mirroring exactly how `company_path_match.php` already reuses `company_ai_analysis`'s output as prompt context rather than re-deriving it.
- One batched Gemini call evaluates the student against all 4 `career_roles` (same batching rule).
- Same validation discipline: any `role_id` in the response that isn't one of the 4 real known roles is dropped, never saved.

**Explicitly out of scope for this phase**: matching against the full 1016-row O*NET taxonomy. Only the 4 curated `career_roles` are scored, because those are the only roles a student can act on today (they map 1:1 to real, published `learning_paths`). The O*NET tables are real and rich but not yet connected to anything actionable — noted as a future expansion, not silently ignored.

---

## 7. Dashboard Architecture

Direct mirror of Sprint 5 Phase 6 (`company_results_get.php` + `company_results.php`).

**New read-only endpoint** `api/student_ai_results_get.php`:
- Latest `student_ai_analysis` row (Section 3).
- Company Recommendations — `company_student_matches WHERE student_id = ?` (Section 4, pure reuse, no new computation).
- `student_skill_gaps` for all 4 roles (Section 5).
- `student_career_recommendations` for all 4 roles (Section 6).
- **Does not** re-fetch raw profile fields — exactly as `company_results_get.php` deliberately leaves company profile summary to the pre-existing `company_dashboard_get.php`, this endpoint leaves raw student profile/skills/portfolio data to the pre-existing `portfolio_get.php`. The new student-facing page calls both, the same two-request pattern `company_results.php` already established.

**New page** `student_ai_dashboard.php` — a separate page (not a new tab bolted onto `job_simulator.php`/Portfolio, and not a modification of it), matching `company_results.php`'s own precedent of being reachable via one added nav link rather than merged into an existing page's markup. Same visual language (existing Portfolio theme: `assets/css/portfolio.css`, already shared infrastructure) — "Follow the same architecture" extends to *not* inventing a third visual system.

Panels, in the same "Run" pattern `company_results.php` established (each panel's action button calls the real endpoint directly, no separate trigger endpoints needed):
1. Student AI Analysis (summary/strengths/gaps/focus areas/company fit) + "Run Analysis" button.
2. Company Recommendations (read-only list, no run button — nothing to trigger, Section 4).
3. Skill Gap Analysis per role (coverage bar + missing skills + narrative) + "Run Skill Gap Analysis" button.
4. Career Recommendations per role (score bar + reason) + "Run Career Recommendation" button.

---

## 8. Automation Flow

Direct mirror of Sprint 5.5.

**New table** `student_refresh_queue`, identical shape to `company_refresh_queue`:
```
id, student_id, status ('pending'|'processing'|'done'|'failed'), trigger_reason,
queued_at, started_at, finished_at, last_error
KEY (student_id, status)
```

**Meaningful-change definition**: mirrors `QOYNE_MEANINGFUL_PROFILE_FIELDS` — the literal set of fields the Student AI Analysis prompt actually reads (bio, skills, newly-passed submissions, new certificates), not an arbitrary list. Concretely, this means the trigger hook belongs wherever those fields are actually written:
- `api/portfolio_update_profile.php` (bio, links, country) — the same file Portfolio's Sprint already owns; this is the one anticipated touch to previous-sprint code, mirroring exactly how Sprint 5.5 had to add its own hook to `company_profile_update.php` with the user's explicit sign-off. No other change to that file's own logic.
- A new skill claim (`user_skills` insert) or a newly-passed submission are real, meaningful changes too, but — unlike a profile save — nothing today centralizes "a submission just passed" into one write path the way `company_profile_update.php` centralizes company field writes. Scoping the trigger to the Portfolio profile-save endpoint only, for this phase, is a deliberate, disclosed narrowing (see Section 9) rather than an attempt to hook every possible skill-changing event across the codebase.

**New worker** `api/company_refresh_worker.php`'s student-side twin, `api/student_refresh_worker.php` — same atomic claim pattern (`UPDATE ... WHERE status='pending'`, `affected_rows` check), same loopback-only guard, same fire-and-forget trigger from the write endpoint. Stage order, matching the real dependency chain established in Sections 3, 5, 6:

```
Student AI Analysis  →  Skill Gap Analysis  →  Career Recommendation
```

**Explicitly decoupled from Sprint 5's own automation**: this worker never triggers `company_refresh_worker.php` or any `company_*` pipeline function. Company Recommendation (Section 4) is pure read-only reuse — if a company hasn't been analyzed yet, the student simply sees no recommendation for it yet, which is correct, not an error this worker should try to fix by reaching into a different subject's pipeline. Keeping the two automation loops fully one-directional (student automation reads company output; company automation never reads student output) avoids any risk of the two Sprints' background workers recursively triggering each other.

---

## 9. Compatibility Matrix

| Previous-sprint artifact | Touched? | How |
|---|---|---|
| Any Sprint 1-4 (Portfolio) table | No | read-only, via existing `portfolio_get.php`-equivalent queries |
| Any Sprint 5/5.5 table or endpoint | No | `company_student_matches` read-only; `lib/gemini_client.php` unmodified; `lib/student_progress.php` unmodified, only reused |
| `api/portfolio_update_profile.php` | Yes — one hook, mirroring Sprint 5.5's exact precedent | append a change-detection + enqueue call, same shape as the `company_profile_update.php` hook; no existing logic in that file altered |
| `career_roles`, `role_skills`, `onet_*` tables | No | read-only |
| `user_role_analysis`, `user_selected_role` | No | left exactly as-is; explicitly not migrated, deleted, or repurposed by this design |
| `job_simulation_*`, `qpe_*`, `user_level_predictions` | No | read-only, as real input signal into the Student AI Profile aggregation (Section 2) |

All new tables are additive (`CREATE TABLE IF NOT EXISTS`), no FK constraints (matches this schema's actual practice everywhere else), same `InnoDB`/`utf8mb4` convention.

---

## 10. Open Decisions for Phase 2 (not resolved here — design only)

1. **`role_skills` vs `role_required_skills`**: Sprint 5 Phase 4 used the sparser `role_required_skills` (7 rows) for path-role context. This design proposes Skill Gap Analysis use the richer `role_skills` (567 rows) instead. Worth a explicit confirmation before implementation, since it means Sprint 6 will visibly know more about role requirements than Sprint 5 currently surfaces.
2. **Trigger scope** (Section 8): should a newly-passed submission or a new certificate also enqueue a refresh, not just a Portfolio profile save? This would mean a second, different hook point (likely inside the submission-grading path), a materially larger change than Sprint 5.5's single-file hook. Left as an explicit follow-up question rather than assumed.
3. **`user_role_analysis` / `user_selected_role`**: formally deprecate, backfill from the new tables, or leave untouched indefinitely? Not this design's call.
4. **O*NET expansion**: whether a future phase should connect `career_roles` to the real 1016-occupation O*NET taxonomy instead of the current 4 curated roles.

---

*End of Sprint 6 Phase 1 Design. No implementation performed. Stopping per Phase 1 scope.*
