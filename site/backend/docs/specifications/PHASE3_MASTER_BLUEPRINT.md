# QOYN Phase 3 — Master Blueprint

**Document Type:** Master Specification (Implementation-Preparation, Pre-Code)
**Status:** Approved for Implementation (Phase 3.1)
**Author Role:** Lead Software Architect, QOYN Platform
**Method:** Live code audit (`utbn-web`, `utbn-backend`, `ai-service`) + live database inspection (`SELECT`/`DESCRIBE`/`SHOW TABLES` only) + existing documentation review. No file, table, row, or line of application code was created, edited, or deleted to produce this document, other than this document itself.
**Applicability:** Binding reference for every developer implementing Phase 3 v2. Where this document proposes new behavior, it is marked **PROPOSED**; all eleven decisions gating that work were signed off in Revision 3 (§12) and are marked **APPROVED**.

> **What this document is, and is not.** This is a specification of what exists, what is missing, and what is proposed — traced to exact files, tables, and functions. It is **not** code and **not** a schema migration. Every factual claim below was verified directly against the live repository and live database on the date of writing; nothing is inferred from file or table naming alone. §12 is now a decision log (all resolved) rather than an open list.

> **Revision 2.** Confirms a new business rule: a company is never matched directly to a student. The real hierarchy is **Company → Company Career Paths → Company Opportunities/Projects → Roles + Required Skills → Student Matching**, with the match percentage between a student and an opportunity required to be deterministic and evidence-based, never LLM-invented. This revision re-audited the codebase specifically for this hierarchy and found that most of it **already exists** — built in Sprint 5, for a different purpose, with one specific defect (an LLM-invented match score) that this document flags for the same deterministic-scoring fix already applied to Phase 1's career recommendation engine. See §1.9 (new), the revised §1.3/§2/§3/§4/§6/§7, and §12 D1 and D8–D11 (new at the time, all resolved in Revision 3).

> **Revision 3 (2026-08-16).** All eleven open decisions (D1–D11) reviewed and **APPROVED** as-is, with one design change that falls out of D11: an Opportunity is reusable across multiple cohorts, so the Opportunity↔Project relationship is 1:N (one `company_opportunities` row, many `partner_phase3_projects` rows), not the 1:1 this document originally proposed in §2.0.3. §12 now records each decision's approved text; §2.0.3, §2.1, §2.11, §9, §10, §11 are updated to reflect the approved designs. No code was written or committed to produce this revision.

## Legend

| Tag | Meaning |
|---|---|
| **EXISTING** | Real, live code/schema/data, cited to an exact file, table, or function. If it exists but nothing calls it, this is stated explicitly rather than implied. |
| **MISSING** | Verified absent — grepped for, not found, or a live query returned no table/rows. |
| **PROPOSED** | New design in this document, gated on the decision that authorizes it. Never presented as if it already works. |
| **APPROVED** | A decision in §12 that has been signed off. The design it authorizes is still **PROPOSED** (not built) until implemented in the phase named in §11. |

---

## Table of Contents

1. [Current State](#1-current-state)
2. [Target State](#2-target-state)
3. [Gap Table](#3-gap-table)
4. [Architecture](#4-architecture)
5. [Data Flow](#5-data-flow)
6. [Student Flow](#6-student-flow)
7. [Company Flow](#7-company-flow)
8. [AI / Agent Flow](#8-ai--agent-flow)
9. [GitHub Flow](#9-github-flow)
10. [Evaluation Flow](#10-evaluation-flow)
11. [Implementation Plan](#11-implementation-plan)
12. [Decisions](#12-decisions)
13. [Remaining Open Decisions](#13-remaining-open-decisions)

---

## 1. Current State

### 1.1 Pipeline, stage by stage

| # | Stage | Tag | Key files | Table(s) | Live rows |
|---|---|---|---|---|---|
| 1 | Project creation | **EXISTING** | `api/partner_phase3_save.php` ← `utbn-web/company_phase3.php` | `partner_phase3_projects` | 12 |
| 2 | AI Architect / decomposition | **EXISTING** | `api/phase3/architect.php` → `ai-service/app.py:563 phase3_architect()` (Ollama, `llama3.2:3b`) | `phase3_tasks` | 24 |
| 3 | Student matching | **EXISTING** (single-team, 1:1 only) | `api/phase3/match.php` → `ai-service/services/matching_engine.py` | `phase3_task_assignments` | 6 |
| 4 | Team formation | **EXISTING** (single team per project) | `lib/team_lib.php` | `phase3_teams`, `phase3_team_members` | 2 / 6 |
| 5 | Student task page | **EXISTING** | `api/phase3/my_tasks.php` ← `my_capstone.php` | reads tasks + assignments | — |
| 6 | Submission | **EXISTING** (URL/zip only) | `api/phase3/task_submit.php` | `phase3_task_submissions` | 18 |
| 7 | GitHub workflow | **MISSING** | none found anywhere in either repo | `repo_url` is unvalidated free text | — |
| 8 | Automated checks | **MISSING** as a submission gate | `phase3_gates()` exists in `ai-service/app.py` but only inside the unused grader (row 9) | — | — |
| 9 | AI task grading | **EXISTING, not wired** | `ai-service/app.py:804-953 phase3_grade_task()` | would write `phase3_task_submissions` | zero PHP callers (`grep -rn "phase3/grade_task" api/` → none) |
| 10 | Human review | **EXISTING** | `api/phase3/partner_review_save.php` ← `company_reviews.php` | `phase3_partner_reviews` | 9 |
| 11 | Rubric Engine | **EXISTING, not wired** | `rubric-engine/` (180 files) | none — in-process, no DB by design | zero PHP callers outside itself |
| 12 | Team rollup | **EXISTING** | `phase3_sync_team_review()` in `lib/team_lib.php` | `phase3_team_reviews` | 2 |
| 13 | Final report | **EXISTING**, duplicated | `finalize.php` + `generate_report.php` (near-duplicate) → `ai-service/app.py:961` | `partner_phase3_projects.final_report_json` | — |
| 14 | Student results | **EXISTING** | `api/phase3/my_results.php`, `my_reviews.php` ← `my_phase3_results.php` | reads submissions + reviews | — |
| 15 | Company results | **EXISTING** | `company_analytics.php` | reads teams, submissions, reports | — |
| 16 | "Level 2" individual challenge | **EXISTING**, disconnected | `utbn-web/api/phase3_level2/*` (wrong directory; `result.php` is 0 bytes) | `phase3_level2_*` | 2/2/2 |
| 17 | `ai-service` `/phase3/level2/*` | **EXISTING, not wired** | `ai-service/app.py` | — | zero PHP callers |
| 18 | Multi-bidder task selection | **EXISTING, not wired** | `select_student.php`, `project_tasks.php`, `task_students.php` | `phase3_task_selection` | 4, zero frontend callers |

### 1.2 The four career paths — verified live

| `role_key` | `role_name` | `role_skills` rows |
|---|---|---|
| `fullstack` | Full Stack Developer | 143 |
| `ml_engineer` | Machine Learning Engineer | 180 |
| `pentester` | Penetration Tester / Cybersecurity | 141 |
| `algorithm_engineer` | Algorithm Engineer | 103 |

`career_roles`: 4 rows. `architect.php`'s `normalize_role_key()` already maps a wide range of AI-generated labels (`backend_developer`, `data_scientist`, `security_engineer`, …) onto exactly these four, and explicitly discards any `project_manager` role the model invents. **EXISTING**, correct, needs no change.

### 1.3 Company/project identity model — the central finding of this audit

Two **separate, only loosely-related** representations of "a company" exist in this database, used by two different subsystems that do not talk to each other.

**Model A — `partners` table** (rich company profile). Columns: `id, company_name, email, partner_type, password_hash, phone, logo_path, industry, location, company_size, website_url, description, status, founded_year, company_type, services, departments, technologies, skills, hiring_requirements, languages, certifications, created_at`. Resolved by `api/require_partner.php` via `SELECT id FROM partners WHERE email = ?` against the **session email** — no foreign key to `users`, matched by email string only (verified directly in `require_partner.php:35`). This is the identity model the Sprint-5 company-AI-matching subsystem uses (`company_ai_analyze.php`, `company_student_match.php`, `company_path_match.php`, `company_dashboard_get.php`, `company_profile_update.php`, and 9 other files confirmed via grep).

**Model B — `users` table with `role='partner'`**. `partner_phase3_projects.partner_user_id` is set directly from `$_SESSION["user_id"]` (verified in `api/partner_phase3_save.php:5,43,58`) — **not** from `partners.id`. Phase 3 project ownership never touches the `partners` table at all.

**Consequence, verified against live data**: the one real `partner_phase3_projects` row set has `partner_user_id = 58`, which resolves to `users.id = 58` (`full_name='qoyn'`, `role='partner'`) — a login account with no corresponding row anywhere in `partners`. The `partners` table's 8 live rows (`Test Company`, `qoyn` ×3, `yousefruaa(qoyn)`, `aaa`, `comp`, `zzzzz`) have created **zero** Phase 3 projects between them.

### 1.4 ESTARTA

`docs/company-intelligence/company-profiles/ESTARTA_PROFILE.md` **EXISTS** and is a real, cited, sourced company profile: **Estarta Solutions**, Amman, Jordan, founded 1991, ~1,800 ICT professionals, 10 locations, ISO/IEC 27001-certified, with documented service lines including **Cybersecurity** (penetration testing, SOC, GRC), **Technical Consulting** (software engineering, data engineering), and **Estarta Academy** (structured training across Networking, Web & Mobile Development, Cybersecurity, and Data/ML/AI, with "top-performing graduates offered employment at Estarta"). Every fact is footnoted to a real source (official site, LinkedIn, Jordan ICT Association directory) in `company_sources`, including three job postings noted as returning HTTP 404 at research time — the research explicitly does not overclaim what it couldn't verify.

However: the `companies`, `company_services`, `company_sources`, and `company_departments` tables this profile was written for **do not exist in the live database** (`SHOW TABLES LIKE 'compan%'` returns only the unrelated Sprint-5 tables `company_ai_analysis`, `company_path_matches`, etc.) and are **not defined in any file under `db/migrations/`**. The profile exists only as a markdown document plus one historical SQL dump snapshot (`db/utbn_db (67).sql`) that was never applied to the live schema. There is no `partners` row and no `users` row for Estarta, and consequently **zero** Phase 3 projects.

**Tag: EXISTING (research) / MISSING (schema, live data, any connection to project creation).** Estarta is the single best-researched, most realistic candidate for QOYN's *first* real Phase 3 company — its real service lines (cybersecurity, software engineering, data/ML training) map cleanly onto three of the four QOYN role paths — and is confirmed as that first company (**D7, APPROVED**), onboarded under Model A (`partners`), now the single identity model Phase 3 uses (**D1, APPROVED**, §12).

### 1.5 Current DB entities relevant to Phase 3

| Table | Purpose | Key columns |
|---|---|---|
| `partner_phase3_projects` | Project header + AI artifacts + status state machine | `id, partner_user_id→users.id, capstone_title, capstone_description, architect_json, tasks_json, match_json, final_report_json, status` |
| `phase3_tasks` | Decomposed work items | `id, project_id, team_id, task_code, task_order, role_key, role_name, description, dependencies_json, skills_json, acceptance_json, assigned_user_id, status` |
| `phase3_task_assignments` | AI-matched student↔task pairing | `id, project_id, task_id, task_code, student_id, match_score, reason, status, submitted_at, reviewed_at, selected_at` |
| `phase3_teams` | Team header | `id, project_id, team_no, team_name, required_members, actual_members, status` |
| `phase3_team_members` | Team roster | `id, team_id, project_id, student_id, role_key, role_name, member_status, joined_at` |
| `phase3_task_submissions` | Student submission + review outcome | `id, project_id, team_id, task_id, student_id, repo_url, zip_path, notes, evidence_json, grade_json, score, decision, partner_rating, partner_comment, partner_reviewed_at, selection_status` |
| `phase3_partner_reviews` | Human review record | `id, project_id, team_id, task_id, student_id, partner_id, rating, final_decision, comment` |
| `phase3_team_reviews` | Team rollup | `id, project_id, team_id, partner_id, avg_score, avg_partner_rating, final_score, final_decision, summary` |
| `phase3_task_selection` | "Winning" submission when multiple exist | `id, project_id, task_id (unique), student_id, submission_id, selected_by_partner_id` |
| `partners` | Model A company profile (Sprint-5, disconnected from Phase 3) | see §1.3 |
| `users` (`role='partner'`) | Model B company identity (what Phase 3 actually uses) | `id, full_name, email, role` |
| `career_roles`, `role_skills` | The 4 role paths + weighted required skills | see §1.2 |

### 1.6 Current APIs (Phase 3 surface)

| Endpoint | Method | Purpose | Tag |
|---|---|---|---|
| `api/partner_phase3_save.php` | POST | Create/update a project | EXISTING |
| `api/phase3/architect.php` | POST | Run AI decomposition | EXISTING |
| `api/phase3/match.php` | POST | Run student matching | EXISTING |
| `api/phase3/my_tasks.php` | GET | Student's assigned tasks | EXISTING |
| `api/phase3/task_submit.php` | POST | Submit work for a task | EXISTING |
| `api/phase3/partner_review_save.php` | POST | Human review of one submission | EXISTING |
| `api/phase3/partner_queue.php` | GET | Partner's pending/reviewed queue | EXISTING |
| `api/phase3/partner_project_submissions.php` | GET | Per-project submission list | EXISTING |
| `api/phase3/finalize.php` | POST | Generate final report + publish | EXISTING (duplicate of below) |
| `api/phase3/generate_report.php` | POST | Generate final report, no publish | EXISTING (duplicate of above) |
| `api/phase3/get_report.php` | GET | Read stored report | EXISTING |
| `api/phase3/my_results.php` | GET | Student's submission history | EXISTING |
| `api/phase3/my_reviews.php` | GET | Student's review history | EXISTING |
| `api/phase3/select_student.php`, `project_tasks.php`, `task_students.php` | — | Multi-bidder selection | EXISTING, zero callers |
| `ai-service` `/phase3/architect` | POST | LLM decomposition (Ollama) | EXISTING |
| `ai-service` `/phase3/match` | POST | Deterministic scoring | EXISTING |
| `ai-service` `/phase3/grade_task` | POST | Gated AI grading | EXISTING, zero PHP callers |
| `ai-service` `/phase3/final_report` | POST | LLM report generation | EXISTING |
| `ai-service` `/phase3/level2/*` | — | Second, separate Level-2 system | EXISTING, zero PHP callers |
| GitHub API (any) | — | Branch/PR/commit tracking | MISSING |

### 1.7 Current security/permission pattern

Every Phase 3 endpoint uses the project's standard `session_start()` + `config/db.php` (or `api/db.php`) + inline `$_SESSION["user_id"]`/`$_SESSION["role"]` check pattern — confirmed in `partner_phase3_save.php`, `task_submit.php`, `partner_review_save.php`. `partner_review_save.php` additionally verifies the project belongs to the reviewing partner and the student/task pairing is real before accepting a review (ownership check, not just a role check). No endpoint-level rate limiting or CSRF token was found on any Phase 3 POST endpoint. **MISSING**: no distinct "admin" role check anywhere in the Phase 3 surface — only `student` and `partner` are distinguished.

### 1.8 Existing governing documentation

| Document | Status | What it locks in |
|---|---|---|
| `docs/standards/QPES_v1.0.md` | Draft for Review | Evaluation principles/architecture/lifecycle the Rubric Engine implements |
| `docs/standards/QRS_v1.0.md` | Ch. 1–5 **formally approved** | 9 project types, 19 evaluation domains, candidate criteria, methodology |
| `docs/standards/Weighting_Design_Principles.md` | Draft, principles only | **States explicitly that no external standard supplies a ready-made aggregation formula** — any numeric weight is a QOYN decision |
| `docs/specifications/Rubric_Configuration_Schema.md` | Draft, structural only | Defines the shape of a rubric config; every weight/threshold field is an explicit placeholder |
| `rubric-engine/Sprint2/3/4_Approval.md` | Sprints 2–4 approved; **Sprint 5 (AI/DB/API integration) explicitly not started** | Confirms the disconnection in §1.1 row 11 is a documented stopping point, not an accident |
| `docs/company-intelligence/*.md` | "Database foundation only... no backend logic, no API, no UI" (own words) | Confirms §1.4's finding independently |
| `knowledge/phase3.md` | Reference card | States partner ratings are "real third-party feedback, not an internal QOYN score" — preserved terminology |

### 1.9 Company Career Path / Opportunity infrastructure — re-audited for Revision 2

The business rule confirmed for this revision — Company → Company Career Paths → Opportunities → Roles/Skills → Student Matching — is **not new territory**. A close structural match already exists, built in Sprint 5 for company recruiting/sponsorship purposes, entirely on **Model A** (`partners.id`) identity, and entirely disconnected from `partner_phase3_projects`.

| Table | Purpose | Live rows | `company_id` resolves to |
|---|---|---|---|
| `company_path_offers` | Which of QOYN's 4 `learning_paths` a company actively sponsors/offers | 13 | `partners.id` |
| `company_path_matches` | Fit score between a company and a `learning_paths` row | 12 | `partners.id` |
| `company_student_matches` | Fit score between a company and a student already enrolled in one of its matched paths | 21 | `partners.id` |

**Tag: EXISTING, structurally close, one specific defect.**

- **Company Career Paths** = `company_path_offers`. Verified in `api/admin_company_offer_toggle.php`: `INSERT INTO company_path_offers (company_id, path_id, is_active) ... ON DUPLICATE KEY UPDATE`. **This is currently admin-only** — there is no partner self-service endpoint that lets a company choose its own offered paths; `api/company_available_paths.php` only *reads* the company's already-toggled offers (resolves `users.id → users.email → partners.id`, then `JOIN learning_paths` on `company_path_offers`). Both callers (`company.php`, `company_phase1.php`) are company-facing dashboard pages, not student-facing.
- **Company × Path match score** = `company_path_matches`, computed in `qoyne_run_company_path_match()` (`lib/company_ai_pipeline.php:134-260`). **Defect, verified by reading the prompt directly**: the Gemini prompt literally instructs `"match_score must be a number from 0 to 100"` and the model's returned number is stored as-is (clamped 0-100, never recomputed from real signals). This is the exact same defect the Phase 1 career-recommendation engine had before it was fixed earlier in this program (`qoyne_run_career_recommendation`, now Reciprocal-Rank-Fusion-based, zero LLM-invented scores) — **not fixed here**.
- **Company × Student match score** = `company_student_matches`, computed in `qoyne_run_company_student_match()` (`lib/company_ai_pipeline.php:318-`). Same defect — Gemini is asked for a 0-100 `match_score` directly. It is also **not opportunity/project-specific** — it scores a student against the company as a whole, using whichever single path the student is enrolled in, not against a specific posted opportunity.
- **Required skills used for path matching**: `qoyne_run_company_path_match()` reads `role_required_skills` (the **sparse**, 7-row table — Sprint 5 Phase 4's original choice per `Sprint6_Phase1_Design.md`'s own §10 note), **not** `role_skills` (567 rows, ESCO-sourced, the table this program's Phase 1 rebuild and this blueprint's §1.2/§2.3 already standardize on). This is a second, smaller defect: two different "required skills for a role" answers exist depending on which pipeline you ask.
- **No connection to Phase 3 projects at all**: neither `company_path_matches` nor `company_student_matches` references `partner_phase3_projects`, `phase3_tasks`, or anything Phase-3-shaped. They exist to support company/path/student recruiting-fit display, not project creation.

**What this means for Revision 2**: the correct design is not to invent a new Company Career Path / Opportunity system from nothing. It is to (a) treat `company_path_offers` as the real Company Career Path model, (b) introduce the genuinely missing **Opportunity/Project** entity as the thing a company posts *under* one of its offered paths — the parent a `partner_phase3_projects` row should hang off of instead of standing alone — and (c) replace both existing Gemini-invented `match_score` computations with the same deterministic pattern already proven for Phase 1, rather than building a third, different scoring method. See §2.

---

## 2. Target State

Every component below follows the same nine-field shape. **PROPOSED** unless marked otherwise.

### 2.0 The confirmed hierarchy: Company → Company Career Paths → Opportunities → Roles/Skills → Student Matching

This section defines the layer that now sits above §2.1. It is presented first because §2.1 onward (project creation, WBS, matching) now happens **inside** an Opportunity, not standalone.

#### 2.0.1 Company model

| Field | Value |
|---|---|
| Purpose | The single record identifying a real company on QOYN |
| Input | Company signup/profile data |
| Processing | **APPROVED per D1: `partners` is authoritative.** §1.9 shows `company_path_offers`, `company_path_matches`, and `company_student_matches` already standardize on `partners.id` — the majority of the real "company × path × student" infrastructure already assumes this. `partner_phase3_projects` is the one holdout still using raw `users.id` (§1.3). No separate Phase 3 company-identity model is introduced — `partners` is reused as-is. |
| Output | `partners.id` |
| DB | `partners` (EXISTING — `id, company_name, email, industry, services, departments, technologies, skills, hiring_requirements, certifications, ...`) |
| API | `api/require_partner.php` (EXISTING) resolves session email → `partners.id` |
| AI | None |
| Dependencies | None |
| Acceptance criteria | Every new Phase-3-related table introduced by this revision uses `partners.id`, not `users.id`, for `company_id` |
| **Change required** | `partner_phase3_projects.partner_user_id` must be repointed from `users.id` to `partners.id` — a real schema/logic change, not cosmetic (**D1, APPROVED**; implemented in §11 Phase 3.3) |

#### 2.0.2 Company Career Path model

| Field | Value |
|---|---|
| Purpose | The career paths a company actively participates in |
| Input | Company selects/is assigned one or more of QOYN's 4 `career_roles`-backed `learning_paths` |
| Processing | **EXISTING**: `company_path_offers` (`company_id, path_id, is_active`), toggled today only by `api/admin_company_offer_toggle.php` (admin-only — verified, no partner self-service endpoint exists) |
| Output | Set of active `(company_id, path_id)` pairs |
| DB | `company_path_offers` (13 live rows) |
| API | `api/admin_company_offer_toggle.php` (write, admin-only, EXISTING), `api/company_available_paths.php` (read, partner-only, EXISTING) |
| AI | None |
| Dependencies | §2.0.1 |
| Acceptance criteria | A company only ever shows opportunities under a path it has an active offer for |
| **APPROVED per D8** | Stays admin-gated for Phase 3.1–3.3. Partner self-service toggle remains a future, separately-scoped enhancement — not built in this revision, not a blocker for anything above it. |

#### 2.0.3 Opportunity/Project model — the genuinely new entity

| Field | Value |
|---|---|
| Purpose | A specific, concrete thing a company posts under one of its Company Career Paths (e.g. "ESTARTA AI/ML opportunity") — the object students see and get matched against, and the object that spawns one or more real Phase 3 project **cohorts** once committed |
| Input | Company, path, title, description, target headcount |
| Processing | **MISSING today.** No table distinguishes "an opportunity a company posted" from "a Phase 3 project already in flight" — `partner_phase3_projects` conflates both into one row with no `path_id` and no company-path linkage at all |
| Output | An Opportunity record; **APPROVED per D11: reusable.** Committing it does not consume or close it — each commit spawns a new `partner_phase3_projects` row (a cohort run of that Opportunity), and the same Opportunity can be committed again later for a new cohort |
| DB | **PROPOSED new table** `company_opportunities`: `id, company_id→partners.id, path_id→learning_paths.id, title, description, status (OPEN/MATCHING/ARCHIVED), created_at`. **No `phase3_project_id` column on this table** — per D11, the relationship is 1:N (one Opportunity, many Projects/cohorts), so the foreign key lives on the many side (`partner_phase3_projects.opportunity_id`, see §2.1), not here. `ARCHIVED` is the only terminal state; a company sets it explicitly when the Opportunity is retired, not automatically on commit. |
| API | **PROPOSED**: `api/company_opportunity_save.php` (create/edit), `api/company_opportunity_publish.php` (OPEN → visible to students), `api/company_opportunity_archive.php` (OPEN/MATCHING → ARCHIVED, replaces the earlier "COMMITTED" idea of a terminal state), `api/company_opportunity_commit.php` (creates a new linked `partner_phase3_projects` cohort row and runs §2.2's existing architect; callable more than once per Opportunity) |
| AI | None at creation time |
| Dependencies | §2.0.1, §2.0.2 |
| Acceptance criteria | Every Opportunity has exactly one `path_id`; every `partner_phase3_projects` row created from an Opportunity carries that Opportunity's `id` forward via `opportunity_id`, closing the gap in §1.3/§1.9; committing an Opportunity a second time creates a second, independent cohort project rather than erroring or overwriting the first |

#### 2.0.4 Path → Opportunity relationship

One Company Career Path (`company_path_offers` row) can have many Opportunities (`company_opportunities.path_id`). An Opportunity has exactly one path — this is what lets a student who selected "AI/ML" see only AI/ML-path opportunities, never a Full Stack opportunity from the same company. **PROPOSED**, 1:many, enforced by the foreign key in §2.0.3. One Opportunity can in turn have many Project/cohort instances (§2.1, **APPROVED per D11**) — the full chain is Path 1:N Opportunity 1:N Project.

#### 2.0.5 Student → Path relationship

| Field | Value |
|---|---|
| Purpose | The career path a student has selected, that filters which opportunities they see |
| Input | Student's own path selection |
| Processing | **EXISTING** — `user_selected_path` (`user_id, path_id, selected_at`), already the exact table `qoyne_run_company_student_match()` reads today (§1.9) |
| Output | Student's current `path_id` |
| DB | `user_selected_path` |
| API | Existing path-selection endpoints (unchanged) |
| AI | None |
| Dependencies | None |
| Acceptance criteria | Unchanged from current behavior — reused, not replaced |

#### 2.0.6 Student → Opportunity matching — deterministic, evidence-based

| Field | Value |
|---|---|
| Purpose | The match percentage in your example ("ESTARTA AI/ML opportunity → 91%") |
| Input | Student's evidence profile (Phase 1's real tables: `user_skills`, `student_skill_gaps`, `student_career_recommendations`) restricted to the student's selected path's role — **APPROVED per D4/D10, no second independent student-signal model** — plus the Opportunity's required skills sourced exclusively from `role_skills` (567 rows, ESCO-sourced) once decomposition exists (aggregated from `phase3_tasks.skills_json`), or from the path's `role_skills` set directly before decomposition exists yet — **never** `role_required_skills` (§1.9's sparse, 7-row table) |
| Processing | **PROPOSED — reuses the exact deterministic pattern already shipped for Phase 1's `qoyne_run_career_recommendation`** (Reciprocal Rank Fusion over real skill-coverage/evidence signals, documented `rrf_v1`, zero LLM-invented numbers) applied per-opportunity instead of per-role. **APPROVED per D9: explicitly replaces**, not duplicates, the LLM-invented `match_score` logic in `qoyne_run_company_path_match()`/`qoyne_run_company_student_match()` (§1.9) — one deterministic scoring method for the whole platform, not three different ones |
| Output | A reproducible 0–100 score per `(student_id, opportunity_id)`, plus a **Gemini-authored explanation only**, given the already-computed score and told explicitly not to alter it (identical discipline to the existing skill-gap narrator, §1.1 row 11 and Phase 1's own `qoyne_run_career_recommendation`) |
| DB | **PROPOSED new table** `student_opportunity_matches`: `id, student_id, opportunity_id→company_opportunities.id, coverage_score, rrf_score, fit_label, algorithm_version, reason, ai_model, created_at, updated_at` — same shape discipline as Phase 1's `student_career_recommendations` |
| API | **PROPOSED** `api/student_opportunity_matches_get.php` (list, ranked, per the student's selected path) |
| AI | Gemini, explanation only — never the score |
| Dependencies | §2.0.3, §2.0.5, Phase 1's evidence tables (already live) |
| Acceptance criteria | Same input state always reproduces the same score (the same reproducibility test already defined for Phase 1); no score is ever a bare LLM output |

#### 2.0.7 Worked example — how ESTARTA fits

**APPROVED per D7: Estarta is the first real company / onboarding validation for Phase 3.3.**

1. §1.4's finding stands: Estarta's researched profile has no live `partners` row today. Onboarding requires a real signup creating a `partners.id` (§2.0.1).
2. Staff or Estarta itself toggles `company_path_offers` for the paths matching its real, sourced service lines (§1.4): `ml_engineer` (Data/ML training track), `pentester` (Cybersecurity: penetration testing, SOC, GRC), and plausibly `fullstack` (software engineering / technical consulting). **Not** `algorithm_engineer` — nothing in Estarta's sourced profile supports that path, and per this program's own standing rule, a path is not force-fit onto a company it doesn't genuinely need. Per D8, this toggle stays admin-managed for the Estarta onboarding.
3. Estarta posts a `company_opportunities` row under its `ml_engineer` path offer: e.g. "AI/ML Engineering Opportunity" (title only — the example number in your prompt, 91%, is illustrative, not a real computed value; no such Opportunity exists yet).
4. A student who has selected the `ml_engineer` path (`user_selected_path`) sees this Opportunity, ranked against every other open `ml_engineer`-path Opportunity from every company that has one, by the real §2.0.6 score.
5. If the student (or a company reviewer) commits the Opportunity, it spawns a real `partner_phase3_projects` cohort row (§2.1) and proceeds through the unchanged, already-working WBS/matching/submission/review pipeline (§1.1 rows 2–15). Per D11, Estarta can commit the same Opportunity again for a second cohort without re-creating it.

### 2.1 Opportunity → Project (revises the original "Company → Project")

| Field | Value |
|---|---|
| Purpose | A company (or QOYN staff, on the company's behalf) commits an Opportunity into a running Phase 3 project **cohort** |
| Input | An Opportunity in `OPEN` or `MATCHING` status |
| Processing | `api/company_opportunity_commit.php` (PROPOSED) creates a **new** `partner_phase3_projects` row seeded from the Opportunity's title/description, stamps that row's `opportunity_id`, and hands off to the existing, unchanged §2.2 architect step. **APPROVED per D11**: the Opportunity itself is not marked committed/consumed and does not transition to a terminal state on commit — it stays `OPEN`/`MATCHING` and can be committed again later for another cohort |
| Output | A `partner_phase3_projects` row (one cohort run), now carrying `company_id` (`partners.id`) and traceable back to its Opportunity and Path. Over time, one Opportunity can have many such rows |
| DB | `partner_phase3_projects` (**schema change**: `partner_user_id` repointed to `partners.id` per §2.0.1, plus new nullable `opportunity_id → company_opportunities.id` column — **not unique**, since D11 makes this relationship 1:N) |
| API | `api/company_opportunity_commit.php` (PROPOSED) calling the existing `api/partner_phase3_save.php` logic internally |
| AI | None |
| Dependencies | §2.0.1–§2.0.4 |
| Acceptance criteria | Every new project traces to exactly one Opportunity, one Path, one Company; the previous behavior of creating a project with no path/company context at all (§1.3) is no longer possible for new projects; committing the same Opportunity twice produces two independent `partner_phase3_projects` rows sharing one `opportunity_id`, not an error and not an overwrite |

### 2.2 Project → WBS/Tasks

| Field | Value |
|---|---|
| Purpose | Turn a project description into a dependency-ordered set of role-tagged work packages |
| Input | `capstone_title`, `capstone_description` |
| Processing | **EXISTING**: `architect.php` → Ollama `phase3_architect()` → `normalize_role_key()` → `phase3_topo_sort_tasks()` (real Kahn's-algorithm topological sort) → deterministic backfill of under-specified fields |
| Output | `phase3_tasks` rows, each with `role_key`, `skills_json`, `acceptance_json`, `dependencies_json` |
| DB | `phase3_tasks` |
| API | `api/phase3/architect.php` |
| AI | Ollama `llama3.2:3b`, local, no external call |
| Dependencies | §2.1 |
| Acceptance criteria | Every task belongs to one of the 4 real `role_key` values (already enforced); dependency graph is acyclic (already enforced by the topo-sort's cycle fallback) |
| **PROPOSED addition** | Group tasks into named **modules** (e.g. "M1 — Platform Foundation") in the architect's output schema, not just a flat task list, so §2.5's role-quota matching has a grouping unit to assign against |

### 2.3 Role/Skill mapping

| Field | Value |
|---|---|
| Purpose | Each task's required skills trace to the real skill catalog, not free text |
| Input | Task description |
| Processing | **EXISTING**: `role_skills` (567 rows total across 4 roles) already provides weighted required-skill sets per role, reused from the Phase 1 recommendation engine |
| Output | `skills_json` per task |
| DB | `role_skills`, `skills` |
| API | Internal to `architect.php` |
| AI | None (deterministic catalog lookup) |
| Dependencies | §2.2 |
| Acceptance criteria | Every skill referenced in `skills_json` resolves to a real `skills.id` |

### 2.4 Student Matching (role-level, current)

| Field | Value |
|---|---|
| Purpose | Assign one eligible student to one task |
| Input | Task's `role_key` + `skills_json`; candidate pool |
| Processing | **EXISTING**, deterministic: `final_score = 0.40·role_match + 0.30·skill_overlap + 0.20·performance + 0.05·coins + 0.05·success_history`; eligibility = `role='student' AND coins>20000 AND` not active on another team; greedy assignment, top-5 candidates returned per task for auditability |
| Output | `phase3_task_assignments` row |
| DB | `phase3_task_assignments` |
| API | `api/phase3/match.php` |
| AI | None — this is pure deterministic scoring, confirmed by reading `matching_engine.py` directly |
| Dependencies | §2.2, §2.3 |
| Acceptance criteria | No student assigned twice in the same run; every candidate considered met the eligibility filter |
| Gap | Reads `user_selected_role` + `user_selected_path` + free-text `user_skills` — **not** the Phase 1 evidence-based tables (`student_career_recommendations`, `student_skill_gaps`, `student_interest_roles`). Two disconnected "who is this student" answers exist. **APPROVED per D4**: Phase 3 matching (this section) and §2.0.6's new opportunity matching are both to be reconciled onto Phase 1's evidence-based tables — one student-signal model for the whole platform, `matching_engine.py`'s inputs included, not just the new opportunity layer. Scoped into Phase 3.4 (§11). |

### 2.5 Team distribution (8-student, role-balanced) — PROPOSED

| Field | Value |
|---|---|
| Purpose | Form one team of 8 with exactly 2 students per role, mapped to modules, not raw tasks |
| Input | Module list from §2.2's PROPOSED grouping; eligible student pool |
| Processing | For each role, rank candidates using §2.4's existing formula computed against that **module's** aggregate skill set; assign the top 2 per role instead of top 1; assign the higher scorer to whichever module the dependency graph marks more foundational |
| Output | `phase3_team_members` rows, 8 per team, 2 per `role_key` |
| DB | `phase3_teams`, `phase3_team_members` |
| API | Extension of `api/phase3/match.php` |
| AI | None — extends the existing deterministic formula, does not replace it |
| Dependencies | §2.4 |
| Acceptance criteria | Exactly 2 members per role per team, or the team is flagged `UNFILLED` (§2.6) — never silently short |

### 2.6 Uneven-team handling — PROPOSED, **APPROVED per D6**

Normal-shaped projects (a role split that admits 2-per-role, or a clean `UNFILLED` shortfall from too few eligible students) are handled automatically per the table below. **Truly impossible distributions** — an architect output whose module/dependency shape cannot support 2-per-role at all, not merely a candidate shortage — are not silently forced into a shape or silently reduced; they are surfaced as an **explicit admin exception** requiring a human decision before matching proceeds for that project.

| Field | Value |
|---|---|
| Purpose | Define what happens when the 2-per-role target can't be met |
| Input | Matching result from §2.5 |
| Processing | If fewer than 2 eligible **students** exist for a role: flag that role slot `UNFILLED`, do not force-assign an ineligible student, do not silently reduce the target without recording it. If the **architect's own task/module structure** cannot support a 2-per-role split at all (e.g. a role has no viable module to assign a second member to): this is not `UNFILLED`, it is an **admin exception** — matching halts for that project and an admin must explicitly resolve the shape (approve a reduced target, request architect re-run, or override) before matching runs |
| Output | Either a full 8-person team, a team with one or more `UNFILLED` role slots plus a recorded reason, or a project held in a new `EXCEPTION_PENDING` state awaiting admin resolution |
| DB | New status value on `phase3_team_members`/`phase3_teams` (`UNFILLED`); new status value on `partner_phase3_projects` (`EXCEPTION_PENDING`) for the impossible-distribution case |
| API | Same as §2.5, plus a **PROPOSED** admin exception-resolution endpoint |
| AI | None |
| Dependencies | §2.5 |
| Acceptance criteria | An `UNFILLED` slot is visible to the partner before the project moves from `ANALYZED` to `ACTIVE`, never discovered only at final report time; an impossible distribution never auto-resolves — it always stops at an admin, and the resolution is recorded (who, what, why) |

### 2.7 GitHub repo/branches/issues/PRs/commits — PROPOSED, currently MISSING entirely, **APPROVED per D3 to start with Phase 3.1, not as a later retrofit**

| Field | Value |
|---|---|
| Purpose | Give the team a real, auditable development trail |
| Input | Team roster, task list |
| Processing | GitHub App/OAuth integration creates one repo per project (or one per team); one branch per task, named for the task code; PR opened per task per GitHub's own documented flow (§9); webhook updates `phase3_task_submissions` on PR events |
| Output | Repo URL, branch names, PR URLs, commit history — replacing the current free-text `repo_url` field |
| DB | New columns/table for repo/branch/PR tracking (schema not yet detailed — scoped into Phase 3.1's design work, not deferred) |
| API | New — GitHub App webhook receiver |
| AI | None |
| Dependencies | §2.0.1–§2.0.4 (Opportunity/Project layer), **not** §2.5 — per D3, GitHub setup (App/OAuth registration, repo-per-project creation) begins alongside Phase 3.1's other work rather than waiting for team distribution to be built; the PR/merge-driven status wiring lands once §2.5's team roster exists to attribute branches/PRs to |
| Acceptance criteria | A PR merge is the trigger for `decision` moving toward acceptance, matching GitHub's own documented merge semantics; GitHub App/OAuth registration and one project's repo-per-project creation are demonstrated no later than Phase 3.1, not deferred to a final phase |

### 2.8 Development, Submission, Automated Checks

| Field | Value |
|---|---|
| Purpose | Student implements, tests, documents, and submits verifiable evidence |
| Input | Task requirements + (proposed) repo access |
| Processing | **EXISTING** submission mechanics (`task_submit.php`): repo_url and/or zip, duplicate-guard, cascading status updates to task/assignment/project, archives team chat once every task has ≥1 submission. **MISSING**: no automated check runs as a gate before a submission reaches the partner queue — `phase3_gates()` exists but only inside the unused grader (§1.1 row 9) |
| Output | `phase3_task_submissions` row |
| DB | `phase3_task_submissions` |
| API | `api/phase3/task_submit.php` |
| AI | None at submission time (grading is a separate, currently-unwired stage) |
| Dependencies | §2.5, §2.7 |
| Acceptance criteria | A submission with neither URL nor zip is rejected (already true); **PROPOSED**: a submission is also rejected if `phase3_gates()`'s static checks fail outright (e.g. a frontend task submitting a repo with no `index.html`/`package.json`) |

### 2.9 AI Evaluation

See §8 in full. Summary: **EXISTING, not wired** (`grade_task`). Proposed to run as a first-pass, pre-human read, never a replacement for human acceptance.

### 2.10 Human Review

**EXISTING**, unchanged. `partner_review_save.php` — 0–100 score (clamped), decision ∈ {PASS, FAIL, NEEDS_FIX}, 0–5 rating (clamped), free-text comment. Remains the sole source of company acceptance.

### 2.11 Scoring, Skill Evidence, Career/Phase outputs

| Field | Value |
|---|---|
| Purpose | Turn task-level review outcomes into a team result, and feed real evidence back into the student's broader QOYN profile |
| Input | `phase3_partner_reviews` rows |
| Processing | **EXISTING**: `phase3_sync_team_review()` — `avg_score×0.8 + (avg_rating/5×100)×0.2`; ≥80 PASS, <50 FAIL, else NEEDS_FIX. **APPROVED per D2**: this formula is kept as the *rollup* number only, and remains provisional — its exact weights/thresholds are not re-derived by this revision. What D2 settles is a stricter requirement: individual per-student performance must stay visible and queryable in its own right at all times, never collapsed into or hidden behind the team number. A future, explicitly-designed team-rollup formula (§12 D2, resolved to "define later, don't hide individual performance now") replaces `0.8/0.2` when that design work happens — it is not blocking Phase 3.1–3.3. **PROPOSED**: a dependency-blocked module caps its own score rather than being silently excluded from the average |
| Output | `phase3_team_reviews` row (team-level, unchanged) **and**, per D2, per-student scores/decisions remain independently readable from `phase3_partner_reviews`/`phase3_task_submissions` — no new aggregation step is allowed to make individual results only derivable by unwinding the team average; **PROPOSED**: a real skill-evidence write-back into `user_skills`/Phase 1's evidence tables when a task tied to a specific skill is ACCEPTED, so Phase 3 completion becomes real evidence for future Phase 1 recommendations — **APPROVED per D4**, this write-back targets Phase 1's existing evidence tables directly rather than a new parallel student-signal store |
| DB | `phase3_team_reviews`; proposed link to `user_skills` |
| API | Internal to `partner_review_save.php`'s call chain; **PROPOSED** a dedicated per-student results read (distinct from the team rollup) if one doesn't already fully cover this — see `my_results.php`/`my_reviews.php` (§1.1 row 14, EXISTING) |
| AI | None |
| Dependencies | §2.10 |
| Acceptance criteria | Team decision is reproducible from the same stored reviews; individual student results are never only accessible by decomposing the team score; skill evidence written back is traceable to the exact task/review that produced it |

---

## 3. Gap Table

| Area | Current QOYN | Target Phase 3 | Gap |
|---|---|---|---|
| Company identity | Two disconnected models (§1.3) | `partners` authoritative | **D1 — APPROVED** |
| Company Career Paths | Built, admin-only (`company_path_offers`, §1.9) | Same table, reused as-is; stays admin-managed | **D8 — APPROVED (stays admin-only)** |
| Opportunity/Project entity | Missing entirely (§2.0.3) | New `company_opportunities` table, parent of 1:N Phase 3 project cohorts | **New entity, shape set by D11 — APPROVED** |
| Student → Opportunity matching | Missing (only company-wide `company_student_matches` exists, and it's LLM-invented, §1.9) | Deterministic, reuses Phase 1's RRF pattern, on Phase 1's evidence tables | **New logic, replaces a defect — D4/D9 APPROVED** |
| Company × Path match score | **Defect**: `company_path_matches.match_score` is Gemini-invented (§1.9) | Deprecated in favor of `student_opportunity_matches` | **D9 — APPROVED (deprecate)** |
| Company × Student match score | **Defect**: `company_student_matches.match_score` is Gemini-invented, not opportunity-specific (§1.9) | Deprecated, superseded by `student_opportunity_matches` | **D9 — APPROVED (deprecate)** |
| Required-skills source for path/company matching | `role_required_skills` (7 rows, sparse) | `role_skills` (567 rows, ESCO-sourced) — single source of truth | **D10 — APPROVED** |
| Project creation | Working, but standalone (no path/company link) | Created from a committed Opportunity; 1:N (many cohorts per Opportunity) | **Schema change, §2.1 — D11 APPROVED** |
| Architect | Working, flat task list | Module-grouped output | Prompt/schema only |
| Task generation | Working, real topo-sort | Unchanged | None |
| Role/skill mapping | Working (`role_skills`) | Unchanged | None |
| Matching (role-level) | Working, 1:1, reads legacy fields | Unchanged scoring core, but reads Phase 1's evidence tables instead of `user_selected_role`/free-text `user_skills` | **D4 — APPROVED (reconcile onto Phase 1 evidence)** |
| Team distribution (8, 2/role) | Missing | New quota logic on top of existing formula | **New logic — D6 APPROVED (normal case)** |
| Uneven-team handling | Missing | Explicit `UNFILLED` flag for shortages; explicit admin exception for impossible distributions | **New status — D6 APPROVED** |
| GitHub workflow | Missing entirely | Full branch/PR/review, built starting Phase 3.1 | **New integration — D3 APPROVED (starts with Phase 3, not a retrofit)** |
| Automated checks as a gate | Built, unused (`phase3_gates()`) | Wired in before partner queue | **Integration only** |
| AI evaluation | Built, unused (`grade_task`) | Wired in as first-pass | **Integration only** |
| Human review | Working, authoritative | Unchanged | None |
| Rubric | Built, unused (Rubric Engine) | Wired in as the criterion source; numeric scoring stays deterministic, AI never invents a score | **Integration — D5 APPROVED** |
| Team scoring | Working, provisional weights | Same formula kept as the rollup for now; individual scores stay independently visible, never hidden behind it; a formally-designed rollup formula is deferred, not blocking | **D2 — APPROVED (separate, defer formal rollup)** |
| Skill evidence write-back | Missing | Real link to `user_skills`/Phase 1's evidence tables (same tables D4 reconciles matching onto) | **New logic — D4 APPROVED** |
| Final report | Working, duplicated, unvalidated AI score | One endpoint, score-fidelity check | **Dedupe + validation** |
| Student results | Working | Unchanged | None |
| Company results | Working | Unchanged | None |
| ESTARTA / real company onboarding | Researched, zero connection to any live project | First real Phase 3 company, path offers = ML + Cybersecurity (+ Fullstack) per §2.0.7 | **D1, D7 — APPROVED** |

---

## 4. Architecture

### 4.1 The new hierarchy layer (§2.0), sitting above everything else

```
┌───────────┐     ┌──────────────────────┐     ┌─────────────────────────┐
│ partners  │────▶│ company_path_offers   │────▶│ company_opportunities    │  PROPOSED
│ (EXISTING,│     │ (EXISTING, 13 rows,   │     │ (PROPOSED — the entity   │
│  §2.0.1)  │     │  admin-managed,§2.0.2)│     │  that was missing)       │
└───────────┘     └──────────────────────┘     └───────────┬─────────────┘
                                                             │ student ranks by
                                                             │ deterministic score
┌───────────────┐    ┌──────────────────┐                  │ (§2.0.6, reuses
│user_selected_ │───▶│ student's active  │◄─────────────────┘  Phase 1's RRF —
│path (EXISTING)│    │ path filters what │                     NOT the Gemini-
└───────────────┘    │ Opportunities show│                     invented scores in
                      └──────────────────┘                     company_path_matches/
                                                                 company_student_matches)
                             │ commit (repeatable — D11 APPROVED:
                             │ one Opportunity, many cohort projects)
                             ▼
                  ┌───────────────────────┐
                  │ partner_phase3_projects│  ── everything below §4.2 is unchanged ──
                  │ (repointed to          │  one row per commit/cohort,
                  │  partners.id, §2.1)    │  opportunity_id not unique
                  └───────────────────────┘
```

### 4.2 The pipeline below the hierarchy layer (unchanged from Revision 1)

```
                         ┌─────────────────────┐
                         │  utbn-web (PHP/JS)   │
                         │  company_phase3.php  │
                         │  my_capstone.php     │
                         │  company_reviews.php │
                         └──────────┬───────────┘
                                    │ session-authenticated HTTP
                                    ▼
                         ┌─────────────────────┐
                         │ utbn-backend/api/    │
                         │ phase3/*.php         │◄──── config/db.php or api/db.php
                         │ partner_phase3_*.php │      (session_start + mysqli)
                         └──────────┬───────────┘
                     ┌──────────────┼──────────────────┐
                     ▼              ▼                  ▼
          ┌────────────────┐ ┌─────────────┐  ┌──────────────────┐
          │ MySQL: phase3_* │ │ lib/team_lib│  │ ai-service (FastAPI)
          │ tables (§1.5)   │ │ .php        │  │ /phase3/architect  │
          └────────────────┘ └─────────────┘  │ /phase3/match       │
                                                │ /phase3/grade_task* │
                                                │ /phase3/final_report│
                                                └─────────┬──────────┘
                                                           ▼
                                                  ┌─────────────────┐
                                                  │ Ollama (local)   │
                                                  │ llama3.2:3b      │
                                                  └─────────────────┘

   DISCONNECTED (built, zero live callers — §1.1 rows 9, 11, 17, 18):
   ┌────────────────────┐   ┌──────────────────────┐
   │ ai-service          │   │ rubric-engine/        │
   │ /phase3/grade_task  │   │ (QPES/QRS-based,      │
   │ (gated, evidence-   │   │  180 files, 89 tests)  │
   │  checked)           │   └──────────────────────┘
   └────────────────────┘

   CONNECTED per this revision (was disconnected in Revision 1 — §1.3, §1.9, D1):
   ┌────────────────────────────┐
   │ partners table + §4.1's new │   now the root of the whole
   │ Company Career Path /       │   hierarchy above — resolved
   │ Opportunity layer            │   by email match today
   │ (company_path_offers, etc.) │   (unchanged mechanism,
   └────────────────────────────┘   §2.0.1)

   DEPRECATED, NOT PATCHED — D9 APPROVED (§1.9, §12):
   ┌────────────────────────────┐   ┌────────────────────────────┐
   │ company_path_matches.       │   │ company_student_matches.    │
   │ match_score — Gemini-       │   │ match_score — Gemini-       │
   │ invented (verified in the   │   │ invented, not opportunity-  │
   │ actual prompt text). Left   │   │ specific. Left as historical│
   │ as historical/read-only;    │   │ /read-only; new writes stop │
   │ new writes stop once        │   │ once student_opportunity_   │
   │ student_opportunity_matches │   │ matches exists.             │
   │ exists.                     │   │                              │
   └────────────────────────────┘   └────────────────────────────┘
```

Two runtimes are involved: the PHP application (`utbn-web` + `utbn-backend`) and a separate Python FastAPI service (`ai-service`) that itself calls a local Ollama instance. All Phase 3 AI calls are local-model calls, not a hosted API — a materially different operational dependency (a running Ollama process) than the Gemini-based calls used elsewhere in the platform (Phase 1's recommendation engine).

---

## 5. Data Flow

| Step | From | To | Payload | Trigger |
|---|---|---|---|---|
| 1 | Partner (browser) | `partner_phase3_save.php` | title, description | Partner submits project form |
| 2 | `partner_phase3_save.php` | `partner_phase3_projects` | INSERT/UPDATE, `status='DRAFT'` | — |
| 3 | Partner (browser) | `api/phase3/architect.php` | project_id | Partner clicks "Analyze" |
| 4 | `architect.php` | `ai-service /phase3/architect` | project title + description | — |
| 5 | `ai-service` | Ollama | decomposition prompt | — |
| 6 | `architect.php` | `phase3_tasks` | topo-sorted, normalized tasks | On successful AI response |
| 7 | `architect.php` | `partner_phase3_projects` | `status='ANALYZED'` | — |
| 8 | Partner (browser) | `api/phase3/match.php` | project_id | Partner clicks "Match" |
| 9 | `match.php` | `ai-service /phase3/match` | tasks + eligible student pool | — |
| 10 | `matching_engine.py` | (returns) | ranked scores, greedy assignment | Deterministic, no external call |
| 11 | `match.php` | `phase3_task_assignments`, `phase3_teams`, `phase3_team_members` | assignment rows, team roster | — |
| 12 | Student (browser) | `api/phase3/my_tasks.php` | student_id (session) | Student opens capstone page |
| 13 | Student (browser) | `api/phase3/task_submit.php` | repo_url/zip/notes | Student submits |
| 14 | `task_submit.php` | `phase3_task_submissions`, `phase3_tasks`, `phase3_task_assignments`, `partner_phase3_projects` | cascading status update | — |
| 14b | `task_submit.php` | `lib/student_ai_pipeline.php` (`qoyne_enqueue_student_refresh`) | student_id | Real cross-phase signal into the Phase 1 pipeline |
| 15 | Partner (browser) | `api/phase3/partner_review_save.php` | score/decision/rating/comment | Partner reviews a submission |
| 16 | `partner_review_save.php` | `phase3_partner_reviews`, `phase3_task_submissions`, `phase3_tasks`, `phase3_task_assignments` | review record + cascading status | — |
| 17 | `partner_review_save.php` | `phase3_sync_team_review()` | recompute | Called synchronously after every review |
| 18 | `phase3_sync_team_review()` | `phase3_team_reviews` | `final_score`, `final_decision` | — |
| 19 | Partner (browser) | `api/phase3/finalize.php` or `generate_report.php` | project_id | Partner requests final report |
| 20 | (endpoint) | `ai-service /phase3/final_report` | project + tasks + submissions | — |
| 21 | (endpoint) | `partner_phase3_projects.final_report_json` | stored report | — |
| 22 | Student (browser) | `api/phase3/my_results.php` | student_id (session) | Student views results |

---

## 6. Student Flow

### 6.0 New — before a project even exists (PROPOSED, §2.0)
1. Student has already selected a QOYN career path (`user_selected_path` — **EXISTING**, unchanged).
2. Student opens a new "Opportunities" view, scoped automatically to their selected path (**MISSING today — no student-facing page reads `company_path_offers`/opportunities at all**, verified: `company_available_paths.php` and everything in §1.9 is company-facing only).
3. View lists every `OPEN` Opportunity under that path from every company that offers it, ranked by the real `student_opportunity_matches` score (§2.0.6) — e.g. "ESTARTA AI/ML Engineering — 91% match," "Company B Data Science — 84%," "Company C AI Security — 68%," each score expandable into the real skill-coverage evidence that produced it (same "why this fits" pattern already shipped for Phase 1's results page).
4. Student expresses interest / the Opportunity gets committed into a real project (§2.1) — at which point flow continues into §6.1 below, unchanged.

### 6.1 Current, from project assignment onward (verified via `my_capstone.php` + `api/phase3/my_tasks.php`)
Student sees, per assigned task: full description, `skills_json`, `acceptance_json`, `dependencies_json`, team size, project/company name, and their own latest submission status. Submits via `task_submit.php`. Views outcome via `my_phase3_results.php`.

### 6.2 Proposed additions
- Module grouping (§2.2) so the student sees "your module" rather than a flat task list
- Read-only view of teammates' modules and status, so a student sees how their piece fits the whole
- Per-module deadline (no deadline field exists in the schema today)
- Explicit resubmission status distinct from a fresh submission (today's duplicate-guard rejects any second submission outright — a NEEDS_FIX decision has no defined path back to a new submission without a schema change)

---

## 7. Company Flow

### 7.0 APPROVED: Model A (`partners`) is authoritative (§12 D1)
§1.9 shows `company_path_offers`, `company_path_matches`, and `company_student_matches` — the majority of real company-facing infrastructure — already standardize on `partners.id`. `partner_phase3_projects` (raw `users.id`) is the one holdout. Building the confirmed hierarchy on `users.id` instead would mean a *fourth* identity convention; building it on `partners.id` unifies onto what three tables already use. **D1 is approved** — no separate Phase 3 company-identity model is created; §11 Phase 3.1/3.2 implements the `partner_phase3_projects.partner_user_id → partners.id` repoint.

### 7.1 Current (pre-hierarchy)
Partner logs in (`role='partner'`), creates a project (`company_phase3.php`), runs the architect, runs matching, reviews submissions as they arrive (`company_reviews.php`), views analytics and generates the final report (`company_analytics.php`). Project ownership uses `users.id`, never `partners.id` (§1.3) — the change §7.2 below closes.

### 7.2 Target flow — PROPOSED
1. Partner logs in; session resolves to `partners.id` exactly as `require_partner.php` already does today for the Sprint-5 pages (§2.0.1) — reused, not new.
2. Partner (or admin, until self-service ships, §2.0.2) ensures the company's relevant Company Career Paths are active in `company_path_offers`.
3. Partner posts an Opportunity under one of those paths (§2.0.3) — title, description, target headcount. Status `OPEN`.
4. Partner watches real, ranked student interest accumulate (`student_opportunity_matches` scored against this Opportunity) — no fabricated pipeline metrics, only real rows.
5. Partner commits the Opportunity (§2.1) — this creates the `partner_phase3_projects` row and hands off to the unchanged architect/matching/review pipeline (§1.1 rows 2–15).

### 7.3 Onboarding Estarta specifically
See the worked example in §2.0.7. **D1 and D7 are both approved** — this needs a real `partners` signup for Estarta; the profile research (§1.4) is ready to be entered the moment that happens; no new research is required to onboard it.

---

## 8. AI / Agent Flow

| Component | What | Why | Inputs | Outputs | Tools | Limits |
|---|---|---|---|---|---|---|
| AI Architect | Ollama `llama3.2:3b`, `phase3_architect()` | Turn a free-text project description into role-tagged, dependency-ordered tasks | Project title + description | Raw task list (JSON) | None — pure text generation | Deterministically post-processed: `normalize_role_key()` forces onto the 4 real roles, `phase3_topo_sort_tasks()` re-derives dependency order rather than trusting the model's own ordering, `phase3_ensure_*()` backfills under-specified fields from the task's *own* other fields — **never invents new content** |
| Student Matching | `matching_engine.py` — **not an LLM**, a deterministic weighted scorer | Rank eligible students per task | Task role/skills, candidate pool with role/skill/performance/coin/history signals | Ranked scores, greedy assignment, top-5 shown for audit | None (no AI call at all) | Pure arithmetic — included here only because it's commonly mistaken for AI-based; it is not |
| AI Task Grader | Ollama, `phase3_grade_task()` | First-pass quality read of a submission against its real acceptance criteria | Task's stored acceptance criteria + submitted evidence | Pass/fail-leaning grade + explanation | `phase3_gates()` static rule checks run first and can hard-fail before the LLM is even called | **EXISTING, zero callers** — proposed to wire in as pre-human read only, never final |
| Final Report Generator | Ollama, `/phase3/final_report` | Turn real stored data into executive-summary prose | Project + tasks + real submission/review records | `executive_summary`, `overall_readiness`, `highlights`, `risks`, `missing_parts`, `task_breakdown[]`, `next_steps` | Hardcoded fallback object if output is unparseable — never silently ships a fabricated passing report | **Known gap**: `task_breakdown[].score` is AI-restated with no check against the real stored score (§2.11, §12) |

### 8.1 Deterministic vs. AI decisions — explicit boundary

| Decision | Who decides | Why |
|---|---|---|
| Task role/skills/dependency order | AI drafts, deterministic code finalizes | `normalize_role_key()` and the topo-sort are absolute — the AI's raw output is never trusted verbatim |
| Which student gets which task | 100% deterministic (`matching_engine.py`) | No AI call in this stage at all |
| Task acceptance / pass-fail | Human (partner), optionally AI-assisted first-pass | QPES's own stated boundary: AI must not fabricate scores, evidence, or findings |
| Team final decision (PASS/FAIL/NEEDS_FIX) | Deterministic formula over real human-entered reviews | `phase3_sync_team_review()` — no AI in this calculation at all |
| Report prose | AI, constrained to real stored data | Must be validated against real scores before being shipped (proposed) |

---

## 9. GitHub Flow

**Current QOYN capability: none.** `repo_url` is free text; no GitHub OAuth/API/webhook code exists anywhere in either repository (confirmed by exhaustive grep).

**Proposed**, citing GitHub's own documented flow (docs.github.com/en/get-started/using-github/github-flow) rather than inventing steps: create a branch → commit and push changes → open a pull request → address review comments (GitHub's native inline/PR comments) → merge → delete the branch. Applied to a task: branch named for the task code, PR description auto-populated from the task's acceptance criteria, partner review comments become the "changes requested" signal, follow-up commits auto-update the same PR (GitHub's own behavior), merge becomes the acceptance trigger. Requires a GitHub App/OAuth integration and a webhook receiver. **APPROVED per D3**: this is built starting in Phase 3.1, in parallel with the rest of that phase's scope — not deferred to a later, separately-scoped retrofit phase (§11).

---

## 10. Evaluation Flow

```
Task submission
      │
      ▼
Automated checks (phase3_gates() — PROPOSED as a gate, EXISTING as unused code)
      │  pass/fail static rules (stack detection, required files present)
      ▼
AI-assisted evaluation (grade_task — PROPOSED wiring, EXISTING code)
      │  first-pass read, evidence-gated, never authoritative
      ▼
Human review (partner_review_save.php — EXISTING, authoritative)
      │  score 0-100, decision ∈ {PASS,FAIL,NEEDS_FIX}, rating 0-5
      ▼
Task score → Student score → Module score (PROPOSED grouping) → Team score (EXISTING formula, §2.11)
      │
      ▼
Skill evidence write-back (PROPOSED, §2.11) ──► Phase 1 evidence tables
      │
      ▼
Final company report (EXISTING generation, PROPOSED score-fidelity check)
```

Rubric source: **PROPOSED** — the partner's review screen should present the task's own `acceptance_json` as the checklist, sourced structurally from the Rubric Engine's criterion model (§1.1 row 11) rather than a blank scoring box or an AI-invented rubric per call. This is an *integration* of existing, tested, QPES/QRS-governed code — not a new rubric design. **APPROVED per D5**: the Rubric Engine supplies the evaluation *criteria* (the checklist); it does not supply, and is not extended to supply, any numeric weight — that stays exactly where it is today (`phase3_sync_team_review()`'s deterministic formula, human-entered scores). AI is never permitted to invent, restate-as-authoritative, or silently alter a numeric score anywhere in this flow (§8.1) — this closes D5 without requiring the engine's own governing docs to be amended.

---

## 11. Implementation Plan

All eleven decisions below are **APPROVED** (§12) — this plan is no longer gated on any of them. Per **D3**, GitHub integration is folded into Phase 3.1 as a parallel workstream rather than pushed to a final phase.

| Phase | Scope | Depends on | Acceptance criteria / Definition of Done |
|---|---|---|---|
| **3.1** | Wire Rubric Engine + `grade_task` into the existing review flow (D5); dedupe `finalize.php`/`generate_report.php`; add final-report score-fidelity check. **In parallel (D3):** GitHub App/OAuth registration, repo-per-project creation, branch-per-task naming convention | Nothing — zero schema change on the review side; GitHub work is additive/new, not a migration | A partner review screen shows the task's real acceptance criteria as a checklist; the AI grader's output appears as a labeled first-pass read; a generated report's `task_breakdown[].score` always matches the real stored score or the report is rejected and regenerated; a real GitHub App is registered and can create a repo + branch for a live project |
| **3.2** | Module grouping in the architect output; 8-student role-quota matching (D6, normal case); `UNFILLED` + admin-exception handling (D6, impossible-distribution case); dependency-aware team-rollup cap. **GitHub (D3) continues:** PR-per-task flow, webhook receiver wired to `phase3_task_submissions` | 3.1 (module scores should mean something before reweighting rollup; GitHub repo/branch scaffolding from 3.1 needed before PRs) | A test project produces exactly 2 students per role, a recorded `UNFILLED` reason per role, or a project correctly held in `EXCEPTION_PENDING`; a team blocked by an incomplete dependency cannot score above NEEDS_FIX; a merged PR updates submission status via webhook |
| **3.3** | Implement company identity repoint (D1: `partner_phase3_projects.partner_user_id → partners.id`); build the Opportunity layer (`company_opportunities`, 1:N to projects per D11); connect Estarta (D7) end to end | 3.2 | Estarta completes a full Opportunity → project → team → review → report cycle on `partners.id` identity; committing the same Opportunity twice produces two independent cohort projects |
| **3.4** | Skill-evidence write-back into Phase 1's evidence tables; reconcile matching's student-signal source with Phase 1's evidence-based tables, replacing `user_selected_role`/free-text `user_skills` (D4); unify required-skills source onto `role_skills` everywhere (D10); deprecate `company_path_matches`/`company_student_matches` writes in favor of `student_opportunity_matches` (D9) | 3.3 | An ACCEPTED Phase 3 task produces a visible, sourced entry in the student's Phase 1 evidence, traceable to the exact task; every path/company/opportunity match score on the platform is computed by the same deterministic method, reading `role_skills` |
| **3.5** | GitHub integration hardening (merge-as-acceptance-trigger, edge cases); formally-designed team-rollup weighting (D2, deferred by design, not blocking prior phases); partner self-service Company Career Paths, if later greenlit (D8 currently keeps this admin-only) | 3.2 (GitHub base), 3.4 (individual scores stable enough to design a rollup against) | A merged PR is sufficient to move a submission's status without a separate manual "I'm done" click; if/when a new rollup formula ships, individual per-student scores remain independently queryable exactly as before (D2's standing requirement) |

### Risks

| Risk | Why it matters | Mitigation |
|---|---|---|
| Ollama availability | Architect/matching-explanation/grading/report all depend on a local Ollama process being up | Already fails cleanly with `HTTPException(500)` rather than fabricating output — preserve this behavior in every new integration |
| Silent duplication drift | `finalize.php`/`generate_report.php` already diverged once | Dedupe in 3.1 before adding any new logic to either |
| Two-identity-model confusion (§1.3) | Any code written against the wrong model silently fails to find "the company" | D1 approved and scheduled for 3.3 — every new table/query in 3.1–3.2 must be written against `partners.id` from the start, not `users.id`, to avoid rework |
| GitHub work starting early (D3) before the team/roster layer (§2.5, Phase 3.2) exists | Repo/branch creation in 3.1 has no roster yet to attribute branches to | Scope 3.1's GitHub work to App registration + repo/branch scaffolding only; defer PR-to-student attribution and webhook-driven status to 3.2, once §2.5 exists |
| Rubric Engine's zero-weight stance | Wiring it in without a clear boundary risks reintroducing the exact "invented weight" problem QPES/QRS were written to prevent | D5 approved: Rubric Engine supplies criteria only, never a weight; deterministic scoring stays exactly where it is today |
| Team-rollup formula left provisional (D2) | Deferring the formal rollup design must not become an excuse to hide individual results in the meantime | Every phase from 3.1 onward must keep per-student results independently readable; this is an acceptance criterion, not a suggestion |

---

## 12. Decisions

**All eleven decisions below were reviewed and APPROVED on 2026-08-16 (Revision 3). None remain blocking.** Each entry records the approved text verbatim, the reasoning already established in this document, and — where approval changed a design from what Revision 2 had proposed — exactly what changed and where.

**D1 — Company identity model. APPROVED.** *Decision:* `partners` is the authoritative company identity. §1.9/§7.0: three real tables (`company_path_offers`, `company_path_matches`, `company_student_matches`) already standardize on `partners.id`; `partner_phase3_projects` (raw `users.id`) is the outlier and is repointed to `partners.id`. No separate Phase 3 company-identity model is created. *Implements in:* Phase 3.3 (§11). *Touches:* §2.0.1, §2.1, §7.0, §7.3.

**D2 — Team-rollup weighting formula. APPROVED.** *Decision:* keep individual and team scoring **separate**. The existing `0.8/0.2` team-rollup formula stays as a provisional number for now — it is explicitly **not** re-derived or re-justified by this revision — but a formally-designed team-rollup formula is deferred to later (Phase 3.5, non-blocking), to be built through the Rubric Engine's weighting-profile module per `Weighting_Design_Principles.md`'s standing rule against inventing numbers. In the meantime, per-student individual performance must remain independently visible and queryable at all times and can never be hidden behind or only derivable from the team average — this is a standing acceptance criterion from Phase 3.1 onward, not just at the point the new formula ships. *Implements in:* principle enforced starting Phase 3.1; formal reweighting in Phase 3.5 (§11). *Touches:* §2.11, §3 (Team scoring row), §11.

**D3 — GitHub integration timing. APPROVED.** *Decision:* GitHub integration starts with Phase 3 implementation, not as a later retrofit. App/OAuth registration and repo/branch scaffolding begin in Phase 3.1, in parallel with that phase's other scope; PR-driven webhook status wiring follows in Phase 3.2 once the team roster (§2.5) exists to attribute branches/PRs to. *Implements in:* Phase 3.1 (start), Phase 3.2 (roster-dependent completion), Phase 3.5 (hardening) (§11). *Touches:* §2.7, §9, §11 (Implementation Plan + Risks).

**D4 — Matching data-source reconciliation. APPROVED.** *Decision:* reconcile Phase 3 matching with Phase 1's evidence-based student data (`student_career_recommendations`, `student_skill_gaps`, `student_interest_roles`); do not build or keep a second, independent student-signal model. This applies to both the existing role-level matcher (`matching_engine.py`, currently reading legacy `user_selected_role`/free-text `user_skills`) and the new opportunity-matching layer (§2.0.6) — one student-signal source of truth for the whole platform. *Implements in:* Phase 3.4 (§11). *Touches:* §2.0.6, §2.4, §3 (Matching row).

**D5 — Rubric Engine's "no numeric weight" stance. APPROVED.** *Decision:* the Rubric Engine defines evaluation **criteria** (the checklist a partner reviews against); numeric scoring remains fully deterministic, exactly where it lives today (`phase3_sync_team_review()`, human-entered scores/ratings), and AI is never permitted to invent, restate as authoritative, or silently alter a numeric score anywhere in the flow. This resolves D5 without requiring the Rubric Engine's own governing documents to be amended with a new weighting chapter — Phase 3 does not ask the engine to supply weight, and does not supply its own weighting layer on top of it either. *Implements in:* Phase 3.1 (§11). *Touches:* §8.1, §10.

**D6 — Team-size exception rule. APPROVED.** *Decision:* support the normal 8-student, 2-per-role team distribution as designed (§2.5); when a candidate shortage makes a role slot unfillable, flag it `UNFILLED` and record why (unchanged from the original design). When the architect's own task/module structure makes a 2-per-role split **structurally impossible** (not just a candidate shortage), that project is held in an explicit `EXCEPTION_PENDING` state and surfaced to an admin for a recorded, explicit resolution — never auto-resolved, never silently forced into a shape. *Implements in:* Phase 3.2 (§11). *Touches:* §2.6, §3 (Team distribution / Uneven-team rows).

**D7 — First real company. APPROVED.** *Decision:* Estarta is the first real company / onboarding validation for Phase 3, given the quality and citation of its existing research (§1.4) and the clean mapping of its real service lines onto three of QOYN's four role paths (§2.0.7). *Implements in:* Phase 3.3 (§11). *Touches:* §2.0.7, §7.3, §3 (ESTARTA row).

**D8 — Partner self-service Company Career Paths. APPROVED.** *Decision:* Company Career Path management (`company_path_offers`) remains admin-controlled initially — no partner self-service toggle ships in Phase 3.1–3.4. Revisiting self-service is left as a future, separately-scoped enhancement, not a Phase 3 blocker. *Implements in:* n/a for Phase 3.1–3.4; optionally reconsidered in/after Phase 3.5 (§11). *Touches:* §2.0.2, §3 (Company Career Paths row).

**D9 — Fixing the two existing Gemini-invented match scores. APPROVED.** *Decision:* deprecate both `company_path_matches.match_score` and `company_student_matches.match_score` rather than patching them in place; new writes to both stop once `student_opportunity_matches` (§2.0.6) exists and is live, and both are left as historical/read-only data for their prior (non-Phase-3) recruiting-display use case. One deterministic scoring method for the platform going forward, not three. *Implements in:* Phase 3.4 (§11) — deprecation happens once §2.0.6's replacement is live, not before. *Touches:* §1.9, §2.0.6, §3, §4.2 diagram.

**D10 — Required-skills source unification. APPROVED.** *Decision:* `role_skills` (567 rows, ESCO-sourced) is the canonical required-skill source for every Phase 3 and company-matching pipeline. `qoyne_run_company_path_match()`'s current use of the sparse `role_required_skills` (7 rows) is migrated onto `role_skills`; no pipeline is left reading the sparse table once this ships. *Implements in:* Phase 3.4 (§11). *Touches:* §1.9, §2.0.6, §3.

**D11 — Opportunity lifecycle ownership. APPROVED.** *Decision:* an Opportunity is **reusable**; Opportunity → Project/cohort is **1:N**, not 1:1. Committing an Opportunity spawns a new `partner_phase3_projects` cohort row without closing or consuming the Opportunity, which can be committed again later for a further cohort. **This changes the schema this document originally proposed in Revision 2**: `company_opportunities` no longer carries a `phase3_project_id` column; the foreign key instead lives on the many side, as `partner_phase3_projects.opportunity_id` (not unique). `company_opportunities.status` drops the `COMMITTED` terminal state from Revision 2's proposal — the lifecycle is `OPEN → MATCHING → ARCHIVED`, with `ARCHIVED` set explicitly by the company, never automatically on commit. *Implements in:* Phase 3.3 (§11). *Touches:* §2.0.3, §2.0.4, §2.0.7, §2.1, §3, §4.1 diagram.

---

## 13. Remaining Open Decisions

**None.** All eleven decisions raised through Revision 2 (D1–D11) are approved as of Revision 3 (2026-08-16) and recorded in §12. Nothing in this document currently blocks the start of Phase 3.1.

One item is worth flagging for awareness, not as a blocker: D11's approval changes `company_opportunities`' proposed schema from Revision 2 (removes `phase3_project_id`, adds `partner_phase3_projects.opportunity_id`, drops the `COMMITTED` status). This is a documentation correction now folded into §2.0.3/§2.1 above, not a new decision requiring separate sign-off — flagged here only so the schema actually implemented in Phase 3.3 matches this revision, not Revision 2's original wording, if anyone works from an older copy of this file.

---

*No file, table, row, or line of application code was modified to produce this document. This document itself was not committed to version control as part of this revision, per instruction.*
