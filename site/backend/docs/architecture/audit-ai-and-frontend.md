# Audit: AI Service + Frontend Architecture

Read-only audit. Nothing in `ai-service`, `utbn-backend`, or `utbn-web` was modified, refactored, deleted, or executed to produce this document — every claim below was verified by reading source (`ai-service/app.py`, `agents.py`, `vector_store.py`, `lib/gemini_client.php`, `lib/service_urls.php`, `utbn-web/*.php`) and cross-checked against the existing docs in `docs/architecture/` and `docs/phases/`, which this report supplements rather than duplicates (linked throughout instead of re-explained).

---

## 1. Process topology (verified against `docs/architecture/system-architecture.md`)

| Process | Technology | Reachable at | Started by |
|---|---|---|---|
| Web server | Apache + PHP 8 — `utbn-web/*.php` (frontend), `utbn-backend/api/*.php` (backend API) | HTTP, standard web root | XAMPP/Apache |
| AI service | Python 3.10, FastAPI — `ai-service/app.py` | `AI_SERVICE_URL`, loopback (`127.0.0.1:5006`) by default | `uvicorn.run(...)` |
| Ollama | Self-hosted LLM runtime, `llama3.2:3b` | `http://127.0.0.1:11434` — called only by the AI service | Ollama's own service |
| Judge0 | Docker Compose stack (server, worker, Postgres, Redis) | `http://localhost:2358` (`JUDGE0_URL` override) | `docker compose up`, outside this repo |

`utbn-web` never talks to the AI service or Ollama/Judge0/Gemini directly — every AI capability is reached through a `utbn-backend/api/*.php` endpoint, which is the only tier that owns credentials (`.env`: `GEMINI_API_KEY`, `AI_SERVICE_URL`, `JUDGE0_URL`) and the only tier that writes to MySQL.

```mermaid
flowchart LR
  FE["utbn-web\n(PHP pages + fetch/apiGet/apiPostJson)"] -->|"HTTP/JSON, session cookie + CSRF"| BE["utbn-backend/api/*.php"]
  BE -->|"HTTP/JSON, loopback"| AI["ai-service (FastAPI)\napp.py"]
  AI -->|"HTTP, format=json"| OLLAMA["Ollama\nllama3.2:3b"]
  BE -->|"HTTPS"| GEMINI["Gemini API\n(lib/gemini_client.php)"]
  BE -->|"HTTP"| JUDGE0["Judge0\n(separate Docker stack)"]
  BE -->|"mysqli, prepared statements"| DB[("MySQL — 130+ tables")]
  AI -.->|"reads only, stateless"| DB2["(no direct DB access —\nreceives data via request body)"]
```

The AI service is intentionally stateless with respect to the platform's system of record — it never queries MySQL itself; the PHP API fetches rows, sends them in the request body, and persists whatever the AI service returns. See [System Architecture § Data ownership boundaries](system-architecture.md#data-ownership-boundaries) for the full reasoning.

---

## 2. AI Service (`ai-service/app.py`) — full endpoint inventory

FastAPI app, title `"UTBN AI Service"`. All 22 routes below were found via `@app.get`/`@app.post` decorators (no routes exist outside `app.py`). Every request model is a real Pydantic `BaseModel` read directly from source — not inferred.

| Endpoint | Method | Request model (fields) | Backing technique | Called from (PHP) |
|---|---|---|---|---|
| `/health` | GET | — | Reports whether `model.joblib` loaded | ops/manual check |
| `/predict` | GET | query params: `user_id, n, avg_score, avg_time, avg_watch, avg_difficulty, hard_avg_score` | Thin query-string wrapper around `/predict_level` | (convenience GET form) |
| `/predict_level` | POST | `PredictReq{user_id?, features: dict}` | scikit-learn classifier (`ml-v1`) or rule-based fallback if no model file | `api/ai_predict_level.php` (via `curl_exec`, base URL from `lib/service_urls.php`'s `qoyne_ai_base_url()`; falls back to a local rule if the call fails) |
| `/phase2/generate` | POST | `Phase2GenerateReq{role_key, path_title, playlists[], base_coins=2000}` | Ollama (`llama3.2:3b`), JSON-constrained | `phase2_generate_project.php` |
| `/phase2/grade` | POST | `Phase2GradeReq{project, answers}` | Ollama | (quiz-style grading path) |
| `/phase2/grade_project` | POST | `Phase2GradeProjectReq{project, submission}` | Ollama | `phase2_submit.php` (v1 path) |
| `/phase2/grade_project_v2` | POST | `Phase2GradeProjectV2Req{project, submission}` | Ollama + `grader_v2.py` evidence pipeline | `phase2_submit_project.php` |
| `/phase2/review` | POST | `Phase2ReviewReq{base_coins, pass_score, repo_url, notes, checks}` | Ollama | company Phase 2 review path |
| `/phase3/roles` | POST | `Phase3RolesReq{title, description, constraints}` | Ollama | `api/phase3/architect.php` (stage 1) |
| `/phase3/architect` | POST | `Phase3ArchitectReq{title, description, constraints}` | Ollama — produces requirements + task breakdown + Tier-2 package | `api/phase3/architect.php` (stage 2) |
| `/phase3/task_relevance` | POST | `Phase3TaskRelevanceReq{tasks[], roles_needed[], architecture, data_model, api_spec, security_requirements, requirements[]}` | Ollama — links requirements to satisfying tasks | `api/phase3/architect.php` (stage 4) |
| `/phase3/enrich_project` | POST | `Phase3EnrichProjectReq{title, description, fixed_roles_needed[]}` | Ollama | project enrichment pass |
| `/phase3/match` | POST | `Phase3MatchReq{students[], tasks[]}` | **Deterministic** weighted formula, `services/matching_engine.py` — no LLM call | `api/phase3/match.php` |
| `/phase3/submission_gate` | POST | `Phase3SubmissionGateReq{task, submission}` | Ollama — pre-grade sanity gate | `api/phase3/task_submit.php` path |
| `/phase3/grade_task` | POST | `Phase3GradeTaskReq{project, task, submission}` | Ollama + `grader_v2.py` evidence pipeline | `lib/phase3_grade_pipeline.php` |
| `/phase3/final_report` | POST | `Phase3FinalReportReq{project, tasks[], submissions[]}` | Ollama | `lib/phase3_report_pipeline.php` |
| `/phase3/level2/generate` | POST | `Level2GenerateReq{project_id, student_id, task_id=0, role_key="general", project_title, project_description}` | Ollama + RAG (`agents.py`, `vector_store.py`) — grounded in the team's real project | `api/phase3_level2/generate.php` |
| `/phase3/level2/evaluate` | POST | `Level2EvaluateReq{challenge, submission, project}` | Ollama (`evaluation_agent`) | `api/phase3_level2/submit.php` |
| `/phase3/level2/index` | POST | `Level2IndexReq{project_id, student_id, task_id=0, role_key, project_title, project_description, submission_text}` | ChromaDB upsert (`vector_store.upsert_document`) | indexing pass for RAG grounding |
| `/skill-gap/analyze` | POST | `SkillGapAnalyzeReq{user_id?, target_role_key?, student_skills[]}` | `services/skill_gap_engine.py` | `student_skill_gap_analyze.php` |
| `/recommend/playlists` | POST | `RecommendPlaylistsReq{user_id?, role_key, path_id?, skills[], missing_skills[]}` | `services/recommender_engine.py` | recommendation surfaces |
| `/mentor/chat` | POST | `MentorChatReq{user_id, project_id?, team_id?, question, chat_context[]}` | Ollama (`services/mentor_engine.py`, `call_ollama_text`) | mentor chat feature |
| `/job_simulator/analyze` | POST | `JobSimReq{cv_path, role_key, project_url="", progress_score=50.0}` | `services/cv_engine.py` (spaCy/PyMuPDF/python-docx) + scoring | `job_simulator.php` flow |

**Response shape convention**: almost every POST endpoint returns `{"ok": true, "<result-key>": {...}, "model": "llama3.2:3b"}` on success; Ollama connection/parsing failures raise an `HTTPException(500, ...)` rather than silently returning a partial/fabricated result (see `call_ollama_json()`, `app.py:243`).

**Modules backing the endpoints** (`ai-service/services/`): `cv_engine.py`, `matching_engine.py`, `mentor_engine.py`, `project_engine.py`, `readiness_engine.py`, `recommender_engine.py`, `roadmap_engine.py`, `semantic_matching_engine.py`, `skill_gap_engine.py`; plus top-level `grader_v2.py` (evidence-based grading sandbox), `agents.py` (4 RAG agents: `context_agent`, `retrieval_agent`, `challenge_generator_agent`, `evaluation_agent`), `vector_store.py` (ChromaDB wrapper: `get_embedding`, `upsert_document`, `query_similar`).

Full technique-by-technique reasoning (why a classifier vs. embeddings vs. a deterministic formula vs. an LLM) is already documented in [`ai-architecture.md`](ai-architecture.md) and not repeated here.

### AI integrations that live in PHP, not in `ai-service`

| Integration | Module | Used by |
|---|---|---|
| Gemini | `lib/gemini_client.php` (`qoyne_gemini_ask($prompt, $priorTurns)`, model auto-resolved via `qoyne_gemini_resolve_model()`, config from `.env`: `GEMINI_API_KEY`, `GEMINI_MODEL`) | `student_ai_analyze.php`, `company_ai_analyze.php`, `assistant_chat.php`, `api/ai/plan_analyze_gemini.php`, `video_quiz.php`, `lib/company_ai_pipeline.php`, `lib/path_discovery.php`, `lib/opportunity_matching.php`, `lib/student_ai_pipeline.php`, `extract_user_skills_ai.php` |
| OpenAI | `config/openai.php` | referenced alongside Gemini in a subset of the same features (fallback/alternate provider) |

This is a **separate AI pathway from `ai-service`** — Gemini/OpenAI are called directly from PHP over HTTPS, never proxied through the Python service. See [`ai-architecture.md` § component inventory](ai-architecture.md#component-inventory), row "Plan analysis, mentor chat, quiz generation."

---

## 3. Frontend → Backend → AI → DB, by page

Extracted from real `apiGet(...)`/`apiPostJson(...)`/`fetch(...)` call sites in each page (not inferred from naming). Only pages with a non-trivial AI/backend surface are listed; purely static/navigational pages are omitted for concision.

| Page (`utbn-web`) | Backend endpoint(s) called | AI service / Gemini involved | DB tables touched (via the endpoint) |
|---|---|---|---|
| `index.php` (Student Home) | `student_profile_get.php`, `student_profile_save.php`, `student_recommendations_get.php`, `student_recommendations_analyze.php`, `skills_search.php`, `discover_best_path.php`, `discover_path_questions.php`, `discover_path_select.php`, `get_all_paths.php`, `set_selected_path.php`, `get_major.php`, `coins.php`, `last_video_reward.php`, `subscription_status.php`, `me.php` | Gemini (`student_ai_analyze.php`/`lib/student_ai_pipeline.php`, triggered by `student_recommendations_analyze.php`); AI-service `/predict_level`, `/skill-gap/analyze`, `/recommend/playlists` indirectly via the recommendation pipeline | `student_profiles`, `student_profile_intake`, `student_interest_roles`, `student_strength_skills`, `user_skills`, `student_profile_projects`, `experiences`, `student_profile_courses`, `student_declared_certificates`, `career_roles`, `skills`, `student_career_recommendations`, `student_path_discovery_sessions` |
| `course.php` | `course_detail.php` | none (static content read) | `courses`, `trainings`, `videos` |
| `quiz.php` | `quiz_get.php`, `quiz_submit.php` | Gemini (`video_quiz.php` generates quiz content elsewhere in the flow) | `quizzes`, `quiz_questions`, `quiz_options`, `quiz_submissions` |
| `plan.php` | `plan_tree.php` | none | `study_plans`, `study_plan_courses`, `user_plan_profile` |
| `job_simulator.php` | `coins.php`, plus job-simulator flow endpoints | AI-service `/job_simulator/analyze` (CV parsing + scoring) | `job_simulations`, `job_simulation_cv_analysis`, `job_simulation_project_analysis`, `job_simulation_scores`, `job_simulation_roadmaps` |
| `job_simulator_report.php` | `job_simulator_get_report.php` | (reads persisted AI-service output) | `job_simulation_*` |
| `my_capstone.php` (Phase 3 student workspace) | `phase3/my_tasks.php`, `phase3/task_submit.php` | AI-service `/phase3/grade_task`, `/phase3/submission_gate` (server-side, triggered by submission) | `phase3_task_assignments`, `phase3_task_submissions`, `phase3_teams`, `phase3_submissions` |
| `phase3_level2.php` | `api/phase3_level2/generate.php`, `api/phase3_level2/submit.php` | AI-service `/phase3/level2/generate`, `/phase3/level2/evaluate` (RAG via `agents.py`/`vector_store.py`) | `phase3_level2_challenges`, `phase3_level2_submissions`, `phase3_level2_evaluations` |
| `playlist.php` / `student_watch.php` / `student_playlist.php` | `video_reward_claim.php`, `video_watch.php`, `video_quiz.php`, `video_quiz_submit.php` | Gemini (quiz generation) | `videos`, `video_progress`, `student_video_progress`, `student_video_rewards`, `video_quiz_cache` |
| `partner_video.php` | `student_partner_feed.php`, `student_partner_video_get.php`, `video_reward_claim.php` | none | `partner_videos`, `partner_playlists` |
| `company.php` / `company_phase1.php` | `company_available_paths.php`, `company_my_playlists.php`, `company_path_playlists.php`, `partner_playlist_delete.php`, `partner_video_cover_update.php` | none (playlist/path curation is manual) | `partners`, `partner_playlists`, `user_path_playlists` |
| `company_analytics.php` | `phase3/get_report.php`, `phase3/partner_projects.php`, `phase3/project_teams.php`, `phase3/team_members.php` | (reads AI-generated Phase 3 reports/architecture) | `partner_phase3_projects`, `phase3_teams`, `phase3_team_members` |
| `company_phase3.php` (Company Phase 3 workspace) | `company_opportunity_ai_analyze.php`, `company_opportunity_criteria_save.php`, `company_opportunity_skills_save.php`, `partner_phase3_save.php`, `phase3/architect.php`, `phase3/match.php`, `phase3/project_approve.php`, `phase3/finalize.php` | Gemini (`company_ai_pipeline.php`, opportunity analysis) + AI-service `/phase3/roles`, `/phase3/architect`, `/phase3/task_relevance`, `/phase3/match` | `company_opportunities`, `company_opportunity_analysis`, `company_opportunity_criteria`, `company_opportunity_skills`, `partner_phase3_projects`, `phase3_tasks`, `phase3_teams`, `phase3_task_assignments` |
| `company_reviews.php` | `phase3/partner_queue.php`, `phase3/partner_review_save.php` | none (human review, capped by AI-graded evidence already stored) | `phase3_partner_reviews` |
| `company_results.php` / `company_student_profile.php` | `company_ai_analyze.php` | Gemini (candidate/student fit analysis) | `company_ai_analysis`, `company_student_matches` |
| `dashboard.php` (**Admin Dashboard**) | `admin_stats.php`, `admin_partners.php`, `admin_partner_playlists.php`, `admin_playlist_videos.php`, `admin_students.php`, `admin_company_offers_get.php`, `admin_company_offer_toggle.php`, `admin_learning_paths.php`, `admin_path_publish.php`, `admin_generate_ai_path.php`, `admin_ai_predict_level.php`, `admin_content.php`, `admin_content_upload_image.php`, `admin_courses.php`, `admin_career_roles.php`, `admin_skills.php` | **None, despite the naming.** Verified by reading both files: `admin_generate_ai_path.php` is a deterministic SQL join (`v_role_skills` × `skill_subject_map` × template `partner_playlists`), no HTTP call anywhere. `admin_ai_predict_level.php` re-implements the *same* `rule-v1` thresholds as `ai-service/app.py`'s local fallback directly in PHP against `student_performance` — it does not call `AI_SERVICE_URL`. No `admin_*.php` file calls the AI service over HTTP (grepped for `AI_SERVICE_URL`/`curl_exec` across all of them — zero matches). | `users`, `partners`, `partner_playlists`, `partner_videos`, `learning_paths`, `learning_path_playlists`, `company_opportunities`, `site_content`, `courses`, `trainings`, `videos`, `career_roles`, `skills`, `student_performance`, `v_role_skills`, `skill_subject_map` |

---

## 4. Student Phase 1 → 2 → 3 flow

```mermaid
flowchart TD
  subgraph P1["Phase 1 — Profile & Career Fit (index.php)"]
    A1["Enter profile: major, skills,\nprojects, experience, courses"] --> A2["student_profile_save.php"]
    A2 --> A3["student_ai_analyze.php\n(Gemini) / extract_user_skills_ai.php"]
    A3 --> A4["student_recommendations_get.php /\n_analyze.php\n(AI-service /predict_level,\n/skill-gap/analyze,\n/recommend/playlists)"]
    A4 --> A5["Recommended career_roles\n+ selected path"]
  end
  subgraph P2["Phase 2 — Individual AI-Generated Project"]
    B1["phase2_generate_project.php\n→ AI-service /phase2/generate\n(Ollama)"] --> B2["Student codes + ZIP upload\nphase2_submit_project.php"]
    B2 --> B3["lib/zip_safety.php\nqoyne_safe_zip_extract()"]
    B3 --> B4["AI-service /phase2/grade_project_v2\n→ grader_v2.py sandbox\n(evidence caps score down only)"]
    B4 --> B5["phase2_status.php — result shown"]
  end
  subgraph P3["Phase 3 — Company-Run Capstone (my_capstone.php)"]
    C1["Matched to a team + task\n(company-driven, see § 5)"] --> C2["phase3_level2/generate.php\n→ AI-service /phase3/level2/generate\n(RAG-grounded in own team's project)"]
    C2 --> C3["Level 2 individual submission\n→ /phase3/level2/evaluate"]
    C1 --> C4["Team task ZIP submission\nphase3/task_submit.php"]
    C4 --> C5["AI-service /phase3/grade_task\n→ grader_v2.py sandbox"]
    C5 --> C6["Company review + final report\n(§ 5)"]
  end
  A5 --> B1
  B5 --> C1
```

Detailed narratives already exist and are authoritative: [`docs/phases/phase1.md`](../phases/phase1.md), [`phase2.md`](../phases/phase2.md), [`phase3.md`](../phases/phase3.md).

---

## 5. Company Phase 3 flow

```mermaid
flowchart TD
  A["Company posts an Opportunity\ncompany_phase3.php"] --> B["company_opportunity_commit.php\n(or legacy partner_phase3_save.php)\npartner_phase3_projects.status = DRAFT"]
  B --> C["api/phase3/architect.php\n(company-only, ownership-checked)"]
  C --> C1["AI-service /phase3/roles"]
  C1 --> C2["AI-service /phase3/architect\n(Ollama — requirements + tasks + Tier-2 package)"]
  C2 --> C3["Role classification + AI-service\n/phase3/task_relevance"]
  C3 --> D["status = ANALYZED"]
  D --> E["project_approve.php\natomic UPDATE ... WHERE status='ANALYZED'"]
  E --> F["status = APPROVED"]
  F --> G["phase3/match.php\n→ AI-service /phase3/match\n(deterministic weighted formula,\nNOT an LLM call)"]
  G --> H["phase3_teams + phase3_task_assignments\ncreated; team chat auto-provisioned"]
  H --> I["status = MATCHED / IN_PROGRESS\nstudents work (§ 4)"]
  I --> J["partner_review_save.php\nscore 0-100, rating 0-5, final_decision\n(company has final say)"]
  J --> K["finalize.php + generate_report.php\nlib/phase3_report_pipeline.php\n(dedup'd — no duplicate reports)"]
  K --> L["status = FINALIZED"]
```

State machine, requirements tagging (`FR`/`NFR`/`OPEN_QUESTION`, `COMPANY_CONFIRMED` ranking), and the Tier-2 technical package are documented in full in [`phase3-architecture.md`](phase3-architecture.md) — verified accurate against `api/phase3/architect.php`, `project_approve.php`, `match.php`, `finalize.php` during this audit; not re-derived here.

**What's implemented but dormant**: a GitHub App integration (`lib/github_app_client.php`, `github_webhook.php`, `task_pr_create.php`) exists fully coded (JWT auth, PR creation, HMAC webhook verification) but has no `GITHUB_APP_*` env vars configured and no frontend page links to it — `phase3_task_prs` has 0 rows, confirming it has never been exercised.

---

## 6. Admin flow

The Admin Dashboard is a single page, `utbn-web/dashboard.php`, gated by `$_SESSION["role"] !== "admin"` (redirects to `company.php` otherwise) and `includes/auth.php`. Every backend call is additionally guarded by `api/require_admin.php` (401 if not logged in, 403 if role isn't `admin`), and every state-changing call requires `csrf_verify_request()`.

```mermaid
flowchart LR
  D["dashboard.php\n(tab-based single page)"] --> T1["Companies tab\nadmin_partners.php,\nadmin_partner_playlists.php,\nadmin_playlist_videos.php"]
  D --> T2["Students tab\nadmin_students.php"]
  D --> T3["Company Paths tab\nadmin_learning_paths.php,\nadmin_path_publish.php,\nadmin_company_offers_get.php,\nadmin_company_offer_toggle.php,\nadmin_generate_ai_path.php\n(deterministic SQL, not AI-service),\nadmin_ai_predict_level.php\n(rule-v1 re-implemented in PHP,\nno AI-service call)"]
  D --> T4["Site Content tab\nadmin_content.php,\nadmin_content_upload_image.php\n(generic CMS: page text/images/footer)"]
  D --> T5["Courses tab\nadmin_courses.php\n(courses -> trainings -> videos,\nsame tables course.php reads)"]
  D --> T6["Career Roles tab\nadmin_career_roles.php\n(career_roles table, same one\nindex.php Career Interests reads)"]
  D --> T7["Skills tab\nadmin_skills.php\n(skills catalog, 14000+ rows,\nsame table skills_search.php reads)"]
  T1 & T2 & T3 & T4 & T5 & T6 & T7 --> DB[("MySQL")]
```

Every admin-editable tab reads/writes tables that the **student- or company-facing pages already read live** — there is no separate "draft" copy of content; a save is visible on the live site on next page load (no cache layer sits in front of any of these tables).

---

## 7. External services

| Service | Role | Configuration | Status |
|---|---|---|---|
| **Ollama** (`llama3.2:3b`) | Self-hosted LLM for Phase 2/3 generation, grading, review, final reports, mentor chat, Level 2 challenges | `OLLAMA_URL` (default `http://127.0.0.1:11434/api/generate`), `OLLAMA_MODEL` — hardcoded in `app.py`, env-overridable in `mentor_engine.py` | 🟢 Live dependency — every high-volume/sensitive generation & grading path requires it |
| **Gemini** (+ OpenAI fallback) | Plan analysis, assistant chat, student/company AI profile analysis, quiz generation, opportunity/skill extraction | `lib/gemini_client.php`, `.env`: `GEMINI_API_KEY`, `GEMINI_MODEL`; `config/openai.php` for the OpenAI path | 🟢 Live dependency — called directly from PHP, never proxied through `ai-service` |
| **Judge0** | Sandboxed execution of student-submitted code in *interactive* exercises (distinct from Phase 2/3 project grading, which uses `grader_v2.py`) | `lib/service_urls.php`'s `qoyne_judge0_base_url()`, default `http://localhost:2358`, override via `JUDGE0_URL` | 🟢 Live dependency, external Docker Compose stack outside this repo; native token auth (`AUTHN_HEADER`/`AUTHN_TOKEN`) exists but is not enabled here |
| **GitHub App** | Link Phase 3 task submissions to real PRs, auto-record on merge | `lib/github_app_client.php` (JWT, PR creation, HMAC webhook verify) | ⚪ Fully coded, **not configured** (no `GITHUB_APP_*` env vars), not linked from any frontend page |

If Ollama, Gemini, or Judge0 is down/unreachable, the dependent feature fails closed with an error — there is no silent PHP-side fallback implementation for any of these (confirmed in `call_ollama_json()`'s explicit `HTTPException` on connection/parse failure, and `qoyne_gemini_ask()`'s `{"ok": false, "error": ...}` return shape).

---

## 8. Related existing documentation (not duplicated above)

- [`system-architecture.md`](system-architecture.md) — process topology reasoning, data ownership boundaries
- [`ai-architecture.md`](ai-architecture.md) — per-technique reasoning, LLM guardrail pipeline (schema validation → deterministic rules → evidence/execution → human review)
- [`phase3-architecture.md`](phase3-architecture.md) — state machine, requirements model, Tier-2 package, matching engine details
- [`docs/phases/phase1.md`](../phases/phase1.md), [`phase2.md`](../phases/phase2.md), [`phase3.md`](../phases/phase3.md) — narrative walkthroughs
- [`docs/security/security-overview.md`](../security/security-overview.md) — auth/CSRF/sandbox controls
- Root [`README.md`](../../README.md) — Grading Architecture, Matching Engine (exact weighted formula), Level 2, Judge0/GitHub Integration sections
