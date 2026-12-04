# Original QOYN AI → Career Engine: inventory and mapping

Source audited: `utbn-backend` (local copy of the original platform; PHP `api/`, `lib/`, Python
`ai-service/`, `rubric-engine/`). Execution paths were traced from the PHP endpoints to the libraries
and `ai-service` routes they call; README files were not used as evidence. Audit date: 2026-12-02.

Status legend: **Ported** (behaviour reproduced, parity-tested against the original where it can be
executed locally) · **Superseded** (the Career Engine already does this job with stronger evidence) ·
**Not ported** (reason given).

## Company project → plan → students (the live Phase 3 / Luma path)
| Original | Called from | Target | Status | Evidence |
|---|---|---|---|---|
| `lib/luma_agents.php` (11 agents, prompts, ids, deps, envelope, validation codes) | `company_project_luma_run.php` | `qoyn_projects/agents.py`, `luma_prompts.py` | Ported | prompts copied mechanically; prior outputs now encoded like PHP `json_encode` (compact) — PHP parity test |
| `lib/luma_orchestrator.php` (scheduling, repair, failure classes, retry schedule, pause) | same | `orchestrator.py`, `llm.py` | Ported | unit tests; live: agent 01 real run |
| `lib/luma_blueprint_compiler.php` — the whole compiler (`qoyneP3_luma_compile_blueprint`, 1,000 lines) | `luma_orchestrator.php` after agent 11 | `qoyn_projects/luma_compiler.py` (`compile_blueprint`), used by `blueprint.compile_plan` | **Ported completely** | executes the original PHP (stub mysqli for its 4 DB reads) on two envelope sets — the demo fixtures and an adversarial set firing 19 distinct validation rules — and compares the entire blueprint field by field: `test_blueprint_parity.py` |
| ↳ requirements: FR-01/NFR-01 renumbering, provisional-key remap (case-insensitive) for tasks, endpoints, use cases, tests; type/priority/source/category normalisation | | same | Ported | parity |
| ↳ milestones, tasks (`_2` code suffix, role forcing, skill weight int 1..5, title fallback), dependency repair, Kahn topo-sort, milestone cycles, team roles (+ role dependencies) | | same | Ported (earlier port had 6 deviations: severities, suffix, title fallback, weight range, string skills, M0 logic — fixed) | parity |
| ↳ risks (severity = probability × impact when missing), entities (duplicates, dangling FKs), endpoints (duplicates; requirement/entity links with the ≥ 2-shared-significant-word fallback), security-coverage rule | | same | **Ported now** | parity |
| ↳ diagrams (ERD, architecture, sitemap Mermaid), sections A–Y, skill matrix, Definition of Done, traceability, validation summary | | same | **Ported now** | parity |
| `qoyneP3_luma_render_markdown` | blueprint export | `luma_compiler.render_markdown`, `GET /v1/company/projects/{id}/blueprint.md` | **Ported now** | byte-identical Markdown in the parity test |
| Blueprint storage / view (`phase3_luma_blueprints`, Blueprint page) | `luma_orchestrator.php` | `ProjectPlan.blueprint`; `GET /v1/company/projects/{id}/blueprint`; "View Blueprint" in the company portal | **Integrated** | sections R/S/T/X/Y are rebuilt with the original rules after a company edits a task; approved tasks carry their linked requirements to the student |
| `lib/phase3_role_keys.php` (role normalisation, names) | many | `roles.py` | Ported | unit tests |
| `ai-service/services/matching_engine.py` (`assign_students_to_tasks`) | `api/phase3/match.php` | `matching.py` | **Ported, then diverged (Phase 1)** | role families still parity-tested; greedy order, top 5 and one task per run kept; the role gate and weighted score were replaced by the shared evidence rules (`eligibility.py`) |
| `lib/skill_fit.php` fuzzy skill/role similarity | matching, career fit | `skill_similarity.py` | **Ported now** | PHP CLI parity: 1,225 skill pairs, 100 role pairs, normalisers |
| `lib/skill_fit.php` `qoyne_compute_student_project_match` | `company_project_matches.php`, `student_project_matches.php` | `skill_similarity.student_project_match` (kept, parity-tested) | **Ported; no longer used by the API (Phase 1)** | PHP parity incl. PHP `round()` semantics. `student-fit` and `Opportunity.project_fit` now use the shared evidence fit (no fuzzy names, no role bonus) |
| `ai-service/app.py` `/phase3/submission_gate`, `/phase3/grade_task` + `grader_v2.py` | `task_submit.php`, `phase3_grade_pipeline.php` | `evaluation.py` (different design) | Not ported | the gates assume a PHP-only backend stack and grade ZIPs by running `php -l`, semgrep, a PHP server and OCR screenshots; needs a sandboxed code runner. The new evaluator is evidence-gated (verbatim quotes, ESCO evidence) instead |
| `/phase3/final_report` | `phase3_report_pipeline.php` | – | Not ported | LLM report over finished projects; next candidate |
| `/phase3/level2_*` (individual verification challenge, Chroma RAG) | `api/phase3_level2/*` | – | Not ported | its `evaluation_agent` in `agents.py` was a stub in the source |
| `/phase3/roles`, `/phase3/architect`, `/phase3/task_relevance`, `/phase3/enrich_project` | `api/phase3/architect.php` | – | Not ported | the older single-model "AI Architect" pipeline; Luma (above) writes the same tables and replaced it in the source |
| GitHub App workspaces / PR submission / webhooks | `api/phase3/github_*` | – | Not ported | needs a GitHub App and secrets |
| `rubric-engine/` (180 PHP files) | none | – | Not ported | not referenced by any API, library or ai-service route |

## Student intelligence
| Original | Target | Status | Reason / evidence |
|---|---|---|---|
| `cv_engine.py` (spaCy skill extraction, `score_cv`), `extract_user_skills*.php` | Career Engine `profile_skills` | Superseded | ESCO-linked skills with quoted evidence and calibrated linker |
| `semantic_matching_engine.py` (all-MiniLM-L6-v2) | Career Engine e5 linker | Superseded | stronger linker, evaluated in the engine milestones |
| `skill_gap_engine.py` (`role_required_skills`) | Career Engine occupation gaps, now wired into the student journey: `GET /v1/student/career` | Superseded + **integrated** | the newest dump holds 7 rows, all `ml_engineer`; ESCO essential skills are the stronger reference. The fuzzy matcher it used is ported (above) |
| `student_ai_pipeline.php` career recommendation (input side) | `GET /v1/student/career`: ranked ESCO occupations from profile text + declared + **verified** skills; skill gap for the target | **Integrated (deterministic)** | no LLM call; cached by exact inputs; a target is chosen automatically only when the engine's answer level is `exact`, else the student picks; abstains below 3 distinct linked skills |
| readiness (`readiness_engine.py` intent) | `ReadinessProfile` in `/v1/student/career` | **Replaced, transparent** | reports its inputs (verified/claimed skills, accepted tasks, reviewed submissions, average accepted score, acceptance rate, target essential coverage) instead of a blended score: no outcome data exists to fit weights |
| `readiness_engine.py` + `readiness_model.joblib`; `/predict_level` + `model.joblib` | – | Not ported | trained on generated data (`readiness_dataset.csv`, `synthetic_dataset.csv`); inputs (watch time, quiz scores, courses, certificates) do not exist in the new platform |
| `api/qpe_train_*` (QPE models) | – | Not ported | engagement features absent |
| `student_ai_pipeline.php` Gemini narratives (analysis text, gap explanation) | – | Not ported | narrative-only LLM output over platform data (QPE, job simulator, courses) the new engine lacks; the structured facts it summarised are now returned deterministically by `/v1/student/career` |
| `path_discovery.php`, `recommender_engine.py`, `roadmap_engine.py`, `mentor_engine.py`, `assistant_chat.php`/`qoyne_retrieval.php` | – | Not ported | depend on learning paths, playlists, videos and the knowledge base of the old product |
| `/phase2/*` (individual practice projects), `/job_simulator/*` | – | Not ported | separate products |
| Company-profile intelligence (`company_profile_ai_extraction`, `company_opportunity_ai_analysis`, `company_ai_pipeline`, `company_path_matching`, `opportunity_matching`, `student_company_fit`, `company_student_fit`, `rank_aggregation`) | – | Not ported | company-profile/hiring features with their own tables; the shared fit primitives are ported |

## Real model vs demo fixtures
- Demo/fast-test mode uses fixed fixture replies (`tests/fast_mode.py`); every screen shows the model
  name `fast-test-mode:fixture`. Real mode uses Gemini or Ollama only.
- Real output available: agent 01 on `llama3.2:3b` (CPU), synthetic clinic brief, run through the
  production orchestrator path on 2026-12-02: 1 call, valid on the first reply, 0 repairs/retries,
  149.5 s, **1,145 prompt + 822 output tokens** (provider counts), all 16 output keys, confidence 0.9.
  Agents 02–11 have no real output yet (CPU inference takes many minutes per agent; no Gemini key).

## Blueprint: deliberate differences from the original
- A list/object where the original expects a scalar becomes "" (PHP prints "Array" with a warning).
- Added on top (never replacing an original rule): workload hours per effort size, a rubric per task,
  ESCO mapping of skills, and the issue "Dangling requirement reference on task" (the original drops
  unknown requirement ids silently).
- `source_files` is empty: this platform takes document text, not uploaded files.

## Accuracy controls added in this round
- **Claimed skills**: a profile skill is stored only if the profile states it (span/label match) or the
  engine's confidence ≥ 0.5 (its own demonstration threshold `esco_engine.SHOW`). Observed on the real
  engine before the fix: "no time this term because of exams" → claimed skill "administer exams" (0.22);
  "Docker hardening" → "harden soap" (0.24). Both are now dropped. Each stored evidence item records its
  method (`profile_span`, `label_match`, `semantic_link`, `declared`).
- **Verified skills** still require an accepted submission with engine evidence quoted from it.
- **Career target**: not auto-selected on a low-confidence (`family`) answer. Observed on the real engine:
  a demo profile with only Python + SQL ranks "battery simulation engineer" first at 1/12 essential skills.
- **Per-agent metrics** (`AgentStatus.metrics`): calls, repairs, retries, model time, prompt chars,
  provider token counts, first-reply validity — computed from the trace, which is now persisted after
  every call so it survives a crash.
- Evaluation: rules are tested on fixed cases (unit tests) and source behaviour on the original code
  (parity tests). No accuracy figure is reported for skill extraction or recommendations beyond the
  Career Engine's own documented evaluations; no labelled ground truth was created or invented here.

## Measured cost (prompt side)
| | chars | tokens |
|---|---|---|
| Agent 01 prompt (shared rules + role prompt + brief) | 5,153 | 1,145 (exact, llama3.2 tokenizer) |
| All 11 prompts, priors = real agent 01 + fixtures | 88,715 (was 89,894 before compact encoding, −1.3 %) | ≈ 19,700 (at the measured 4.5 chars/token) |
| Agent 11 (receives all 10 prior outputs) | 14,676 | ≈ 3,300 |
Real outputs are larger than fixtures, so real prompts for agents 02–11 will be larger and the compact
encoding saves more; those figures need a full real run. Deterministic steps (clarification checks, plan
compilation, ESCO mapping, matching, project fit, assignment) make no LLM calls; completed agents are
never re-called on resume.
