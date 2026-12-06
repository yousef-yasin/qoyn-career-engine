<div align="center">

# UTBN Backend
### The Engine Behind UTBN

**API · Database · AI Services for an AI-Assisted Career Readiness & Capstone Simulation Platform**

![PHP](https://img.shields.io/badge/PHP-8-777BB4?logo=php&logoColor=white)
![Python](https://img.shields.io/badge/Python-3.10-3776AB?logo=python&logoColor=white)
![FastAPI](https://img.shields.io/badge/FastAPI-AI%20Service-009688?logo=fastapi&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-Database-4479A1?logo=mysql&logoColor=white)
![scikit--learn](https://img.shields.io/badge/scikit--learn-Readiness%20Model-F7931E?logo=scikitlearn&logoColor=white)
![Ollama](https://img.shields.io/badge/Ollama-llama3.2%3A3b-000000)

</div>

`utbn-backend` owns every piece of logic, data, and machine intelligence in the UTBN platform: authentication, career-path domain logic, AI orchestration, sandboxed code grading, and the full Phase 3 capstone pipeline — from a company's opportunity to a finalized report. The companion repository, [`utbn-web`](#related-repository), is a thin frontend that only renders what this repository decides.

**Read this document if you want to understand how UTBN actually works.**

---

## Table of Contents

[Overview](#overview) · [System Architecture](#system-architecture) · [Core Responsibilities](#core-responsibilities) · [API Architecture](#api-architecture) · [Auth & Authorization](#authentication--authorization) · [Database](#database-architecture) · [AI Architecture](#ai-architecture) · [Phase 1](#phase-1--profile--career-fit) · [Phase 2](#phase-2--individual-ai-generated-project) · [Phase 3](#phase-3--company-run-capstone-simulation) · [Grading Architecture](#grading-architecture) · [Matching Engine](#matching-engine) · [Level 2 Verification](#level-2--individual-verification) · [GitHub Integration](#github-integration) · [Judge0 Integration](#judge0-integration) · [AI Service](#ai-service) · [Security](#security-architecture) · [File Uploads](#file-upload-architecture) · [Environment Variables](#environment-configuration) · [Setup](#setup) · [Running the Services](#running-the-services) · [Repository Structure](#repository-structure) · [Troubleshooting](#troubleshooting) · [Development](#development) · [Related Repository](#related-repository)

---

## Overview

UTBN moves a student through four stages of *evidence*, not self-reported claims: an AI-analyzed profile, a real learning trail, an individually-graded AI-generated project, and a company-defined capstone worked in an AI-matched team with sandboxed, evidence-based grading and a human company decision at the end. This repository is where every one of those stages is actually computed.

**Implementation status legend**, used throughout this document:

| Symbol | Meaning |
|---|---|
| 🟢 | Implemented and active |
| 🟡 | Implemented, requires configuration to activate |
| 🔵 | Planned / not currently implemented |
| 🔴 | Not currently available |

## System Architecture

```mermaid
flowchart TB
    FE["utbn-web\n(PHP/JS frontend)"] -->|"JSON over HTTP\ncredentials + CSRF"| API["PHP API\napi/*.php"]
    API --> DB[("MySQL\ndb/schema.sql + migrations")]
    API -->|"HTTP, loopback"| AI["AI Service\nPython / FastAPI (ai-service/)"]
    API -->|"HTTP, localhost:2358"| J0["Judge0\nsandboxed code execution"]
    AI -->|"local inference"| Ollama["Ollama\nllama3.2:3b (self-hosted)"]
    AI -->|"external API"| LLM["Gemini / OpenAI\n(plan analysis, mentor chat)"]
    API -.->|"🟡 implemented,\nnot configured"| GH["GitHub App\nPR + webhook"]
```

| Link | Protocol | Notes |
|---|---|---|
| Frontend → API | HTTP, JSON, session cookie + CSRF header | Same-origin-adjacent, sibling deployment |
| API → Database | mysqli/PDO via `lib/db_credentials.php` | Fail-closed if `.env` is missing/invalid |
| API → AI Service | HTTP, loopback (`AI_SERVICE_URL`) | Independent Python process, not a PHP extension |
| API → Judge0 | HTTP, `localhost:2358` | External Docker Compose stack, not managed by this repo |
| AI Service → Ollama | Local model calls | Self-hosted `llama3.2:3b`, used for Phase 2/3 generation & grading |
| AI Service / API → Gemini/OpenAI | External API | Plan analysis, mentor chat, quiz generation |
| API → GitHub App | REST + webhook | 🟡 fully coded, not configured in this environment |

## Core Responsibilities

- Account management: signup (student/company), role-discriminated login, password reset, session lifecycle.
- Career-path domain logic: discovery, assignment, progress tracking, content/quiz/reward mechanics.
- AI orchestration: calling the AI service for profile analysis, project generation, matching, and grading — and persisting the results as the system of record.
- The full Phase 2 and Phase 3 project lifecycle, including sandboxed grading.
- Company-side domain logic: opportunities, capstone authoring, matching, analytics.
- File handling for CVs, submissions, avatars, and certificates.
- **All authorization and data-integrity enforcement.** The frontend never enforces these — every endpoint re-checks ownership and role server-side.

## API Architecture

Plain PHP scripts under `api/`, organized by feature rather than a router/framework. Each protected script includes shared guards (`require_login.php`, `require_student.php`, `require_partner.php`, `require_admin.php`) and CSRF verification (`csrf.php`), returning JSON (`{"ok": true/false, ...}`).

| Group | Representative endpoints | Purpose |
|---|---|---|
| Auth & session | `login.php`, `signup.php`, `signup_partner.php`, `logout.php`, `me.php`, `whoami.php`, `csrf.php` | Account creation, role-discriminated login, CSRF issuance |
| Student profile & AI | `student_profile_save.php`, `student_ai_analyze.php`, `extract_user_skills_ai.php`, `student_career_recommend.php` | Profile CRUD + AI profile analysis |
| Career paths & content | `get_all_paths.php`, `discover_path_*.php`, `student_path_playlists.php`, `video_*.php`, `quiz_*.php` | Path discovery/selection, learning content, rewards |
| Phase 2 | `phase2_generate_project.php`, `phase2_submit.php`, `phase2_submit_project.php`, `phase2_status.php` | Individual AI-generated project lifecycle |
| Phase 3 | `api/phase3/*.php` — 20 endpoints (`architect.php`, `match.php`, `project_approve.php`, `task_submit.php`, `partner_review_save.php`, `finalize.php`, `generate_report.php`, `github_webhook.php`, `project_teams.php`, `team_members.php`, `my_tasks.php`, `my_results.php`, and more) | Full capstone pipeline — see [Phase 3](#phase-3--company-run-capstone-simulation) |
| Phase 3 "Level 2" | `utbn-web/api/phase3_level2/*.php` | Individual verification challenge (HTTP layer lives in the frontend repo, data model here) |
| Company / partner | `company_*.php`, `partner_*.php` | Opportunities, profile, playlists/videos, analytics, recruitment |
| Admin | `admin_*.php` | Path publishing, platform/student statistics, partner management |
| Code execution | `judge0_run.php`, `student_code_submit.php` | Sandboxed interactive execution via Judge0 |

## Authentication & Authorization

- **Single login endpoint, role-discriminated**: `login.php` runs `SELECT ... FROM users WHERE email = ? AND role = ?`. The caller must pass `"type"` (`student` / `partner` / `admin`) — it defaults to `student` if omitted. Passwords use PHP's `password_hash`/`password_verify`.
- **Sessions**: native PHP sessions, hardened with `session.use_strict_mode`, `HttpOnly`, `SameSite=Lax`, and `secure` when served over HTTPS.
- **Role model**: `users.role` discriminates student/partner/admin; a separate `partners` table holds company profile data, resolved from the session's email via `require_partner_company_id()`.
- **Guards, not conventions**: `require_login.php` / `require_student.php` / `require_partner.php` / `require_admin.php` are included at the top of every protected endpoint and short-circuit with `401`/`403` before business logic runs.
- **Ownership checks (IDOR protection), not just role checks**: sensitive queries are scoped to the caller's own rows — `architect.php` updates `WHERE id = ? AND company_id = ?`; `task_submit.php` verifies `WHERE task_id = ? AND student_id = ?` from `phase3_task_assignments` rather than trusting a client-supplied ID; `phase3_level2/generate.php` independently re-checks the same assignment table before touching a project.
- **CSRF**: `csrf.php` issues a token at login; state-changing endpoints call `csrf_verify_request()`, reading the token from `X-CSRF-Token` or a `csrf_token` form field for multipart uploads.
- **Rate limiting**: `lib/rate_limit.php` is applied to `login.php`, `signup.php`, `signup_partner.php`, `account_change_password.php`, `forgot_password_request.php`, `forgot_password_reset.php`, `forgot_password_verify.php`, and `quiz_get.php` — the endpoints most exposed to credential-guessing or abuse.

## Database Architecture

- **Technology**: MySQL, accessed via `config/db.php` and `lib/db_credentials.php`.
- **Source of truth**: `db/schema.sql` + `db/migrations/*.sql` (29 tracked migration files) describe the live schema; `db/seed.sql` provides seed data. These are tracked application source, not dumps.

| Table (representative) | Purpose |
|---|---|
| `users` / `partners` | Accounts (role-discriminated) / company profile data |
| Student profile tables | AI profile inputs — skills, projects, experience, courses, certificates |
| Learning-path / course / playlist / video tables | Career-path content structure |
| `video_quiz_attempts` + coin/reward tables | Learning engagement and reward tracking |
| `partner_phase3_projects` | One row per capstone project — `capstone_title`, `capstone_description`, `architect_json`, `tasks_json`, `match_json`, `final_report_json`, `status` (`DRAFT → ANALYZED → APPROVED → ...`) |
| `phase3_tasks` | Dependency-graphed tasks generated per project, grouped by role |
| `phase3_teams` / `phase3_task_assignments` | Team formation + student↔task assignment, produced by matching |
| `phase3_task_submissions` | ZIP submissions and grading results |
| `phase3_level2_challenges` / `_submissions` / `_evaluations` | The individual verification layer — generated challenge, submission, AI evaluation |
| `phase3_task_prs` | GitHub PR record per submission — present in schema, **0 rows in practice** (see [GitHub Integration](#github-integration)) |

**Relationship shape**: a company's `partner_phase3_projects` row owns many `phase3_tasks`, grouped into `phase3_teams` via `phase3_task_assignments`, which own `phase3_task_submissions` and optionally a `phase3_level2_challenges` row per student.

## AI Architecture

UTBN uses several distinct, independently verifiable AI/ML techniques — not one general-purpose model doing everything.

| Component | Input | Engine | Output | Authority |
|---|---|---|---|---|
| Readiness scoring | Video/quiz engagement features (`avg_score`, `avg_time`, `avg_watch`, `avg_difficulty`, `hard_avg_score`, `speed`) | scikit-learn classifier (`ml-v1`), `services/readiness_engine.py` | Readiness score | Advisory — informs recommendations, doesn't gate access |
| CV parsing | Uploaded PDF/DOCX | spaCy + PyMuPDF + python-docx, `services/cv_engine.py` | Structured skills/experience | Feeds profile & job-simulator analysis |
| Semantic matching | Free-text skills/roles | Sentence-Transformers `all-MiniLM-L6-v2`, `services/semantic_matching_engine.py` | Similarity scores | Input to recommendation/matching, not sole decision-maker |
| Knowledge retrieval | Mentor chat / AI prompts | ChromaDB vector store over `knowledge/*.md`, `vector_store.py`/`agents.py` | Retrieved context | Grounds LLM output; doesn't replace deterministic rules |
| Student↔task matching | Student profile + task metadata | Deterministic weighted formula, `services/matching_engine.py` | Ranked candidate list, top pick assigned | **Deterministic, not LLM** — see [Matching Engine](#matching-engine) |
| Project architecture generation | Company opportunity text | Self-hosted Ollama `llama3.2:3b`, `app.py`'s `/phase3/roles` → `/phase3/architect` pipeline | Roles, tasks, requirements, Tier-2 spec | Company can edit/override; deterministic post-processing validates structure |
| Project/task grading | Submitted code | Ollama-assisted review + `grader_v2.py` sandbox/static analysis | Score + evidence | **Evidence caps the score down — LLM opinion never raises it** |
| Level 2 challenge generation | Team's own delivered project | Ollama, `/phase3/level2/generate` | Individual scenario + rubric | Human-reviewable submission, not auto-pass |
| Plan analysis / mentor chat / quiz generation | Student plan / chat message | Gemini and/or OpenAI, `lib/gemini_client.php`, `config/openai.php` | Text response | Advisory, conversational — not a grading authority |

### AI safety principle: AI assists the platform; it does not blindly control it

```mermaid
flowchart LR
    LLM["LLM Output\n(Ollama / Gemini)"] --> V["Schema & Structure Validation"]
    V --> D["Deterministic Rules\nphase3_is_meaningful_entry()\nphase3_ensure_role_task_floor()\nphase3_compute_security_requirements()"]
    D --> E["Evidence / Execution\nsandboxed run, lint, static analysis"]
    E --> H["Human Review\ncompany score, rating, final_decision"]
    H --> F["Final Decision"]
```

Concrete, code-verified guardrails:

- **Deterministic validation of AI output**: `phase3_is_meaningful_entry()` rejects placeholder/low-content AI text before it's treated as a real requirement; `phase3_ensure_role_task_floor()` guarantees every generated role has at least two tasks regardless of what the model returned; `phase3_compute_security_requirements()` derives security requirements from **keyword matching against the company's own NFRs**, not free LLM generation.
- **Company authorship outranks AI generation**: any requirement the company entered directly is tagged `COMPANY_CONFIRMED` and ranked above AI-generated requirements in the same list.
- **Evidence-based grading, not opinion-based grading**: `grader_v2.py` executes submitted code in a sandbox and performs static analysis; the resulting score can only be **capped down** by real evidence (a crash, a lint failure, a missing README, too few files) — it is never raised by the model's own assessment. This has been verified empirically against direct prompt-injection attempts.
- **Server-side score clamping**: both AI-produced scores and company-entered scores/ratings are clamped server-side (0–100 / 0–5) regardless of client input.
- **Human review is the last word**: `partner_review_save.php` lets the company set the `final_decision` — the AI grade is an input to the company's review, not the final outcome.

## Phase 1 — Profile & Career Fit

1. `student_profile_save.php` stores profile data (majors, skills, projects, experience, courses, certificates).
2. `student_ai_analyze.php` / `extract_user_skills_ai.php` call the AI service's profile pipeline (CV parsing where relevant, skill extraction, readiness scoring).
3. Results are persisted and surfaced through `student_profile_get.php` and the frontend's AI results pages.
4. `student_career_recommend.php` / `discover_best_path.php` combine the profile with the matching engines to recommend a path, which the student selects via `set_selected_path.php`.

Phase 1 is analysis and recommendation only — no grading, no team assignment.

## Phase 2 — Individual AI-Generated Project

1. `phase2_generate_project.php` calls the AI service's `/phase2/generate` (Ollama-driven) to produce a project brief tailored to the student's path/skill level.
2. The student submits a ZIP via `phase2_submit.php` / `phase2_submit_project.php`. Every upload passes through `lib/zip_safety.php`'s `qoyne_safe_zip_extract()`, which rejects the **whole archive** if any single entry is unsafe (path traversal, absolute paths, `.htaccess`/`.htpasswd`/`web.config`, NUL bytes).
3. Grading runs through the same evidence-based pipeline described in [Grading Architecture](#grading-architecture): `/phase2/grade`, `/phase2/grade_project`, `/phase2/grade_project_v2`.
4. Interactive exercises that need arbitrary code execution (rather than grading a full submission) route through **Judge0** instead — see [Judge0 Integration](#judge0-integration).
5. `phase2_status.php` reports state back to the frontend; companies can review outcomes in aggregate via `company_phase2_review_submit.php` / `company_phase2_download.php` / `company_phase2_queue.php`.

## Phase 3 — Company-Run Capstone Simulation

**This is the platform's strongest and most technically complete subsystem.** Assignment is company/AI-driven — a student cannot pick their own task or teammates.

### End-to-end pipeline

```mermaid
flowchart TD
    A["Company creates an Opportunity"] --> B["Commit to Capstone Project\ncompany_opportunity_commit.php\npartner_phase3_projects, status=DRAFT"]
    B --> C["AI Architect\napi/phase3/architect.php\ncompany-only, ownership-checked"]
    C --> C1["/phase3/roles -> /phase3/architect\n-> role classification -> relevance linking"]
    C1 --> C2["Dependency-graphed tasks\n(role floor: >=2 tasks/role)"]
    C1 --> C3["FR / NFR / OPEN_QUESTION requirements\ncompany-authored = COMPANY_CONFIRMED"]
    C1 --> C4["Tier-2 package: business context, architecture,\ndata model, API spec, UI flows, testing strategy,\nsecurity requirements (deterministic NFR match)"]
    C2 --> D["Approve Project\nproject_approve.php\natomic UPDATE WHERE status='ANALYZED'"]
    D --> E["AI Matching\napi/phase3/match.php\ncompany-triggered"]
    E --> E1["matching_engine.py\nweighted deterministic scoring"]
    E1 --> E2["phase3_teams + phase3_task_assignments\n+ auto-provisioned team chat"]
    E2 --> F["Student sees task\napi/phase3/my_tasks.php\nscoped to phase3_task_assignments"]
    F --> G{"Level 2 individual\nverification (optional)"}
    G -->|yes| G1["phase3_level2/generate.php + submit.php\nmembership re-verified independently"]
    F --> H["Submission\napi/phase3/task_submit.php\nteam_id derived server-side, ZIP upload"]
    H --> I["Grading\nlib/phase3_grade_pipeline.php -> grader_v2.py\nsame evidence sandbox as Phase 2"]
    I --> J["Company Review\npartner_review_save.php\nscore/rating clamped, sets final_decision"]
    J --> K["Finalize & Report\nfinalize.php + generate_report.php\nCSRF-protected, deduped"]
    H -.->|"🟡 dormant"| L["github_webhook.php\nauto-record on merged PR"]
```

### Stage-by-stage

| # | Stage | Endpoint(s) | What actually happens |
|---|---|---|---|
| 1 | Opportunity → Project | `company_opportunity_commit.php` (or legacy `partner_phase3_save.php`) | Creates a `partner_phase3_projects` row, `status = DRAFT` |
| 2 | AI Architect | `api/phase3/architect.php` | Company-only, ownership-checked (`WHERE id=? AND company_id=?`). Runs the multi-stage Ollama pipeline producing roles, dependency-graphed tasks, FR/NFR/OPEN_QUESTION requirements, and the full Tier-2 technical package |
| 3 | Approval | `project_approve.php` | Atomic `UPDATE ... WHERE status = 'ANALYZED'` claim, company-only |
| 4 | Matching | `match.php` | Company-triggered; calls the deterministic weighted matching engine; creates `phase3_teams`, `phase3_task_assignments`, and an auto-provisioned team chat thread |
| 5 | Task visibility | `my_tasks.php` | Scoped strictly to the caller's own `phase3_task_assignments` rows |
| 6 | Level 2 (optional) | `phase3_level2/generate.php`, `submit.php` | Individual challenge grounded in the team's real project; membership independently re-verified |
| 7 | Submission | `task_submit.php` | Verifies a real assignment row; derives `team_id` server-side; ZIP validated via `lib/zip_safety.php` |
| 8 | Grading | `lib/phase3_grade_pipeline.php` → `grader_v2.py` | Same evidence-based sandbox/static-analysis pipeline as Phase 2 |
| 9 | Company review | `partner_review_save.php` | Score (0–100) and rating (0–5), both server-clamped; company sets `final_decision` |
| 10 | Finalization | `finalize.php`, `generate_report.php` | Company-only, CSRF-protected, deduplicated via `lib/phase3_report_pipeline.php` |
| 11 | GitHub (dormant) | `github_webhook.php`, `task_pr_create.php` | 🟡 Implemented, not configured — see [GitHub Integration](#github-integration) |

Supporting endpoints: `project_teams.php`, `team_members.php`, `team_lib.php`, `task_students.php`, `select_student.php`, `partner_projects.php`, `partner_queue.php`, `partner_project_submissions.php`, `project_review_get.php`, `my_results.php`, `my_reviews.php`, `get_report.php`.

**Deeper technical detail** (state machine, exact requirement schema, dependency-graph structure) lives in [`docs/phases/phase3.md`](docs/phases/phase3.md) and [`docs/architecture/phase3-architecture.md`](docs/architecture/phase3-architecture.md).

## Grading Architecture

Phase 2 and Phase 3 submissions share the **same evidence-based grading pipeline** (`ai-service/grader_v2.py`):

1. The submission is unpacked (post `zip_safety.php` validation) and served from a **sandboxed local PHP process**, launched with:
   - `open_basedir` restricted to the submission's own directory plus a scratch temp path.
   - `disable_functions` covering `exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `proc_close`, `popen`, `pcntl_exec`, `dl`, and related process/network-spawning functions.
   - A bounded `max_execution_time`.
2. Static analysis runs: PHP lint, and semgrep invoked with an explicit argument list (never a shell string, avoiding shell-injection risk in the grader itself).
3. The AI model reviews the code and proposes a score and qualitative feedback.
4. **Evidence caps the score down only**: an HTTP 500 from the running submission, a lint failure, a missing README, or too few files will lower the final score below whatever the model proposed — evidence can never raise a score above the model's own assessment.
5. The final score and evidence trail are returned to the PHP API, which persists them and — at the API response boundary only — strips absolute server paths from the evidence JSON via `lib/evidence_redaction.php` before it reaches the client (stored data itself is never altered).

## Matching Engine

`services/matching_engine.py` assigns students to Phase 3 tasks with a **deterministic, auditable weighted formula** — not an LLM call:

| Factor | Weight | Computation |
|---|---|---|
| Role match | **40%** | `0.65` if the student's selected role matches the task's role, `+0.25` if their selected *path* role also matches |
| Skill overlap | **30%** | Intersection of student skills and task-required skills, divided by task skill count |
| Performance | **20%** | Student's role-readiness score, normalized 0–1 |
| Coin balance | **5%** | Student's coin total, normalized against a fixed ceiling |
| Success history | **5%** | Reserved for future use (`success_history_score`) — present in the formula, always low-signal today since historical outcome data is still limited |

For every task, all eligible (not-yet-assigned) students are ranked by this score; the top 5 candidates are recorded alongside the winner, so a company or admin can audit *why* a given student was chosen instead of trusting a black box.

## Level 2 — Individual Verification

A structural answer to the classic team-project problem — *did everyone actually contribute?*

1. After a student is assigned a team task, `phase3_level2/generate.php` verifies (independently of the main task-assignment check) that the calling student truly has a `phase3_task_assignments` row for that project, then requests an individual challenge from the AI service's `/phase3/level2/generate`, grounded in the **team's own real project title/description** — not a generic exercise.
2. The AI response (a scenario, required actions, deliverables, and a rubric — e.g. `analysis` / `technical_fix` / `validation` / `communication` weights) is stored in `phase3_level2_challenges`.
3. The student submits their answer via `submit.php`; it is evaluated and stored in `phase3_level2_submissions` / `phase3_level2_evaluations`.

This gives every team member an individually-graded artifact tied to work they can't have simply copied from a teammate, without inventing a second unrelated exam.

## GitHub Integration

🟡 **Implemented but not currently configured.**

- `lib/github_app_client.php` implements a real GitHub App flow: JWT signing, installation access-token exchange, branch/PR creation via the GitHub REST API, and HMAC webhook signature verification (`qoyne_github_verify_webhook_signature()`).
- `api/phase3/github_webhook.php` and `task_pr_create.php` are the consumers, intended to link a task submission to a real PR and auto-record it as submitted when that PR merges.
- The current `.env` has no `GITHUB_APP_ID` / `GITHUB_APP_PRIVATE_KEY_PATH` / `GITHUB_APP_INSTALLATION_ID` / `GITHUB_APP_ORG` set, and no frontend page links to this flow. `phase3_task_prs` exists in the schema with **0 rows**, confirming it has never been exercised in this environment.

## Judge0 Integration

🟢 **Implemented**, for sandboxed execution of student-submitted code in interactive exercises (distinct from the Phase 2/3 project-grading sandbox, which uses `grader_v2.py` instead).

- `api/judge0_run.php` and `api/student_code_submit.php` (the student-facing entry point) both connect to Judge0 through `lib/service_urls.php`'s `qoyne_judge0_base_url()`, which defaults to `http://localhost:2358` and can be overridden with `JUDGE0_URL` in `.env` — set this if Judge0 runs on a different host than this backend.
- Judge0 runs as a separate Docker Compose stack (`judge0-server`, `judge0-worker`, `judge0-db` on Postgres, `judge0-redis`) **outside** this repository's deployment — an external dependency, not something built here.
- Judge0's own native token authentication (`AUTHN_HEADER`/`AUTHN_TOKEN`) exists in its configuration surface but is not enabled in the current deployment — tracked as a hardening item, see [Security Architecture](#security-architecture).

## AI Service

- A standalone Python 3.10 FastAPI application (`ai-service/app.py`), run as an independent process (`uvicorn.run(app, host="127.0.0.1", port=5006)`), with feature logic split one-module-per-capability under `services/`: `cv_engine.py`, `matching_engine.py`, `mentor_engine.py`, `project_engine.py`, `readiness_engine.py`, `recommender_engine.py`, `roadmap_engine.py`, `semantic_matching_engine.py`, `skill_gap_engine.py`; plus top-level `grader_v2.py`, `agents.py`, `vector_store.py`.
- **Communication**: plain HTTP/JSON from the PHP API at `AI_SERVICE_URL` (loopback by default) — a peer process, not embedded in PHP.
- **Representative endpoints**: `/health`, `/predict`, `/predict_level`, `/phase2/generate`, `/phase2/grade`, `/phase2/grade_project`, `/phase2/grade_project_v2`, `/phase2/review`, `/phase3/roles`, `/phase3/architect`, `/phase3/task_relevance`, `/phase3/enrich_project`, `/phase3/match`, `/phase3/submission_gate`, `/phase3/grade_task`, `/phase3/final_report`, `/phase3/level2/generate`, `/phase3/level2/evaluate`, `/phase3/level2/index`, `/skill-gap/analyze`, `/recommend/playlists`, `/mentor/chat`, `/job_simulator/analyze`.
- **Models/data**: `model.joblib` / `readiness_model.joblib` (trained scikit-learn classifiers), `readiness_dataset.csv`, a local `chroma_db/` vector store, and offline training scripts (`train_model.py`, `train_readiness_model.py`, `generate_readiness_dataset.py`, `generate_synthetic_data.py`, `export_train_from_db.py`).

## Security Architecture

Full detail, including the reasoning behind each control, lives in [`docs/security/security-overview.md`](docs/security/security-overview.md). Summary:

### 🟢 Implemented Controls

| Control | Where |
|---|---|
| Password hashing | `password_hash`/`password_verify` in `login.php`, `signup.php` |
| CSRF tokens on all state-changing requests | `api/csrf.php` |
| Hardened session cookies | `HttpOnly`, `SameSite=Lax`, secure-when-HTTPS |
| Prepared statements throughout | All `api/*.php` — no string-concatenated SQL |
| Ownership re-checks (IDOR protection) | `architect.php`, `task_submit.php`, `my_tasks.php`, `phase3_level2/generate.php`, and others |
| Server-side score/rating clamping | `partner_review_save.php`, the `grader_v2.py` pipeline |
| Whole-archive ZIP safety validation | `lib/zip_safety.php` |
| Sandboxed code execution | `grader_v2.py` — `open_basedir` + disabled process/exec functions |
| Response-boundary evidence redaction | `lib/evidence_redaction.php` |
| Webhook HMAC signature verification | `lib/github_app_client.php` (dormant feature, control still real) |
| Fail-closed DB credential loading | `lib/db_credentials.php` |
| Rate limiting on auth-sensitive endpoints | `lib/rate_limit.php` — login, signup, password reset/change, quiz retrieval |
| Upload directory execution lockdown | `uploads/.htaccess` — blocks script execution and dotfile access inside `uploads/` |

### 🟡 Known Findings / Hardening Backlog

Identified during internal security review; disclosed here deliberately rather than omitted:

| Finding | Status |
|---|---|
| Judge0's own execution service can run without its native token authentication enabled, depending on deployment | Recommended: bind Judge0 to loopback and/or enable its `AUTHN_TOKEN`, at the infrastructure level (outside this repository) |
| A legacy schema branch for video quiz attempts stores a YouTube video ID in an integer column, which can silently truncate non-numeric IDs | Data-integrity issue, not an access-control vulnerability; scoped fix is a schema/column-type change |
| `uploads/.htaccess` (script-execution and dotfile lockdown) exists in the working tree but is not yet committed in every environment | Recommended: commit and deploy consistently across environments |

### ⚪ Untested Areas

- Full authenticated fuzzing of every `admin_*.php` endpoint.
- Load-bearing behavior of rate limiting under distributed (multi-IP) abuse.
- The GitHub webhook/PR path end-to-end, since it has never been exercised with real traffic.

### 🔧 Recommended Hardening

- Enable Judge0's native authentication and/or network-isolate it from anything but this backend.
- Migrate the legacy integer video-ID column to a string type.
- Ensure `uploads/.htaccess` and any equivalent web-server config ship in every deployment, not just local development.
- Disable the HTTP `TRACE` method at the web-server level in production.

## File Upload Architecture

- Handles: student CVs (job simulator), Phase 2/3 project ZIP submissions, avatars, certificates, company playlist/video covers.
- All uploads land under `uploads/`, organized by feature/user.
- ZIP submissions are extracted through `lib/zip_safety.php`'s `qoyne_safe_zip_extract()`, which validates **every entry** before extracting any of them — one unsafe entry (`..` traversal, an absolute path, `.htaccess`/`.htpasswd`/`web.config`, or a NUL byte) rejects the whole archive.
- `uploads/.htaccess` blocks script execution and dotfile access inside the upload tree at the web-server level, independent of the application-level ZIP validation.
- `uploads/` contains real user PII — documented here structurally only; no sample contents are reproduced.

## Environment Configuration

Names and purpose only — **no values are reproduced anywhere in this repository's documentation.**

| Variable | Purpose |
|---|---|
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `DB_PORT` | MySQL connection |
| `GEMINI_API_KEY`, `GEMINI_MODEL` | Gemini API access |
| `OPENAI_API_KEY` | OpenAI API access |
| `AI_SERVICE_URL` | Base URL the PHP API uses to reach the Python AI service (default `http://127.0.0.1:5006` via `lib/service_urls.php` if unset) |
| `JUDGE0_URL` | Base URL the PHP API uses to reach Judge0 (default `http://localhost:2358` via `lib/service_urls.php` if unset) |
| `PYTHON_BIN` | Python interpreter path for AI-service-adjacent scripts |
| `APP_BASE_URL` | Base URL of this application, used to build absolute links (e.g. the password-reset email link in `forgot_password_request.php`) — **must** be set to the real `https://` domain in production, or those links silently fall back to `http://localhost` |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_ENCRYPTION`, `SMTP_USERNAME`, `SMTP_PASSWORD`, `SMTP_FROM_EMAIL`, `SMTP_FROM_NAME` | Outbound email |
| `YOUTUBE_API_KEY` | YouTube Data API access |
| `GITHUB_APP_ID`, `GITHUB_APP_PRIVATE_KEY_PATH`, `GITHUB_APP_INSTALLATION_ID`, `GITHUB_APP_ORG` | 🟡 GitHub App credentials — referenced in code, not set in this environment |

All are read from a local `.env` (never committed) via `lib/db_credentials.php` and equivalent loaders; the application fails closed if required values are missing.

## Setup

**Prerequisites**: PHP 8+ with the MySQL extension (developed on XAMPP/Windows), a MySQL server, Python 3.10 for the AI service, and optionally a running Judge0 stack.

1. Place this repository and `utbn-web` as sibling directories under the same web root.
2. Create a database and import the schema:
   ```
   mysql -u <user> -p <database> < db/schema.sql
   mysql -u <user> -p <database> < db/seed.sql
   ```
   Apply anything under `db/migrations/` in order if your schema predates them.
3. Create `.env` with the variables in [Environment Configuration](#environment-configuration).
4. Install AI-service dependencies:
   ```
   cd ai-service
   pip install -r requirements.txt
   ```
5. (Optional) Bring up a local Judge0 stack for interactive code-execution exercises.

## Running the Services

This is a **multi-process system** — starting Apache alone is not enough for AI-dependent features.

1. **Web server**: Apache/MySQL (e.g. via XAMPP) so `api/*.php` is reachable.
2. **AI service**:
   ```
   cd ai-service
   uvicorn app:app --host 127.0.0.1 --port 5006
   ```
3. **Ollama**: must be running locally with `llama3.2:3b` pulled, for Phase 2/3 generation and grading.
4. **Judge0** (optional): its own Docker Compose stack, reachable at the host/port `judge0_run.php` expects.
5. Verify with the AI service's `/health` endpoint before exercising any AI-dependent flow.

## Repository Structure

```
utbn-backend/
├── api/                          # PHP API endpoints (see API Architecture)
│   ├── phase3/                    # Full Phase 3 pipeline (20 endpoints)
│   ├── ai/, attachments/, chat/, hear_me_app/
│   └── *.php                      # Auth, profile, learning content, Phase 2, company/admin
├── ai-service/                   # Python FastAPI AI microservice
│   ├── app.py                     # FastAPI entrypoint
│   ├── services/                  # One module per AI capability
│   ├── grader_v2.py                # Evidence-based sandboxed grading
│   ├── agents.py, vector_store.py  # RAG / knowledge retrieval
│   └── *.joblib, *.csv             # Trained models and datasets
├── lib/                          # Shared PHP libraries
│   ├── db_credentials.php, zip_safety.php, evidence_redaction.php
│   ├── github_app_client.php, rate_limit.php
│   ├── phase3_grade_pipeline.php, phase3_report_pipeline.php
│   └── gemini_client.php, matching/profile-intake helpers
├── config/                       # db.php, openai.php
├── db/
│   ├── schema.sql, seed.sql
│   └── migrations/                 # 29 tracked migration files
├── knowledge/                    # Markdown knowledge base for AI retrieval/grounding
├── docs/                         # Deeper technical documentation (see below)
│   ├── architecture/               # system-architecture.md, ai-architecture.md, phase3-architecture.md
│   ├── phases/                     # phase1.md, phase2.md, phase3.md
│   ├── security/                   # security-overview.md
│   └── api/                        # api-overview.md
├── uploads/                      # Runtime-written user uploads (CVs, submissions, avatars, certificates)
├── scripts/                      # Operational scripts (e.g. pdf_to_images.py)
└── .env                          # Local configuration (never committed)
```

## Troubleshooting

- **AI-dependent features error out or time out**: confirm the AI service is running and reachable at `AI_SERVICE_URL`, and that Ollama is running with the expected model — the PHP API does not start these processes itself.
- **Phase 2/3 generation or grading feels slow**: the Ollama-driven pipelines are genuinely multi-stage and can take minutes; a client-side timeout shorter than that will look like a failure even though the server-side work (`set_time_limit(0)` in the Phase 3 bootstrap) continues.
- **Login fails for a company/admin account you know exists**: `login.php` requires `"type": "partner"` or `"type": "admin"` explicitly — it defaults to `"student"`.
- **Interactive code execution fails**: confirm the Judge0 stack is running and reachable; this repository does not manage its lifecycle.
- **ZIP submission rejected outright**: `lib/zip_safety.php` rejects the whole archive if *any* entry is unsafe — check the entire archive, not just the top level.
- **GitHub PR/webhook flow does nothing**: expected — 🟡 implemented but unconfigured, see [GitHub Integration](#github-integration).

## Development

- Keep business logic in `api/*.php` and `lib/*.php`; keep AI/ML logic in `ai-service/`. Don't reimplement matching, grading, or scoring logic in PHP.
- Every new write endpoint: verify session/role via the existing `require_*.php` guards, verify CSRF via `csrf_verify_request()`, and scope every query to the authenticated user's own ID — follow the pattern in `architect.php` and `task_submit.php`.
- Reuse existing shared libraries (`lib/zip_safety.php`, `lib/evidence_redaction.php`, `lib/db_credentials.php`, `lib/rate_limit.php`) rather than writing parallel implementations.
- Never let a grading score rise from model output alone — preserve the "evidence caps down only" invariant if you touch `grader_v2.py` or the grading pipelines.
- Never commit `.env`, real uploaded content, or database dumps containing real user data.
- Apply schema changes as a new file under `db/migrations/`, not a direct edit to `db/schema.sql`.
- When adding an AI-service endpoint, add it to both `app.py` and the calling PHP endpoint together, and confirm `/health` still passes.

## Related Repository

**[`utbn-web`](../utbn-web)** is the frontend for this platform — every screen a student, company, or admin sees, calling this repository's API at `/utbn-backend/api/...`. It must be deployed as a sibling directory of this repository, since some of its pages `require_once` files directly from here (`session_bootstrap.php`, `db.php`).
