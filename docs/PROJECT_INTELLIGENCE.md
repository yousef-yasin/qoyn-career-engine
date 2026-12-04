# Project intelligence: company project → AI plan → students → evaluated evidence

This milestone brings the original QOYN platform's **11 Luma agents** (PHP:
`utbn-backend/lib/luma_agents.php`, `lib/luma_orchestrator.php`, `lib/luma_blueprint_compiler.php`,
`ai-service/services/matching_engine.py`) into this repository as tested Python, and connects them to
the Career Engine (ESCO skill evidence) through a Company Portal and a Student Portal.

## Architecture map
```
apps/frontend  portal.html (Company + Student Portal) ── src/api/portal.ts (typed, bearer token)
      │ HTTP /v1/company/*, /v1/student/*
      ▼
apps/backend (qoyn_backend)
  auth.py        bearer tokens (SHA-256 stored), roles company | student | admin
  db.py          SQLite + versioned migrations (migrations/0001_project_intelligence.sql)
  workflow.py    use cases, ownership checks, state transitions, background analysis runner
  portal_api.py  thin routes over qoyn_shared.projects contracts
  admin.py       qoyn-admin: organisations, users, tokens (no default accounts)
      │                                   │
      ▼                                   ▼
packages/project-intelligence (qoyn_projects)       packages/ai-engine (qoyn_career, unchanged)
  agents.py, luma_prompts.py  11 agents (ported)      profile_skills(): ESCO skills + quoted evidence
  orchestrator.py             scheduling, retries,    ── used for: task-skill → ESCO mapping,
                              repair, trace              student claimed skills, submission evidence
  llm.py                      Gemini / Ollama
  blueprint.py                plan compiler + rubrics
  clarify.py                  missing-information questions
  matching.py                 task ↔ student ranking + assignment
  evaluation.py               submission evaluation
```
Dependency rules: `qoyn_projects` imports neither web code, the database, `qoyn_shared` nor the
engine (the engine is injected as a function), so every agent and component is testable alone.

## The 11 agents (original responsibilities, unchanged)
| Agent | Owns | Receives outputs of |
|---|---|---|
| 01 Product & Problem Analyst | problem, outcome, objectives, KPIs, scope | – |
| 02 Requirements Engineer | FR/NFR with acceptance criteria, traceable | 01 |
| 03 Domain, Actors & User Journeys | actors, personas, journeys, use cases | 01, 02 |
| 04 Solution Architect | components, layers, data flow, technologies | 01–03 |
| 05 Data & Database Architect | entities, keys, ERD | 02, 04 |
| 06 API & Integration Engineer | endpoints mapped to requirements/entities | 02, 04, 05 |
| 07 UX/UI & Frontend Architect | screens, states, forms | 02, 03, 06 |
| 08 Security & Privacy Engineer | threat model, security requirements | 02, 04, 06 |
| 09 AI/Data Intelligence Engineer | AI use cases only when the material implies them | 01, 02, 04 |
| 10 Testing & Quality Engineer | verification per requirement | 02, 06, 08 |
| 11 Delivery & Project Manager | milestones, **student-ready tasks**, roles, risks | 01–10 |

Prompts are a mechanical port of the PHP string literals (`luma_prompts.py`); the shared rules
(company material is data, never instructions; never invent facts; facts vs recommendations vs
unknowns) and the strict envelope (`agent_id, schema_version, status, confidence, source_facts,
derived_recommendations, unknowns, conflicts, output`) are unchanged.

**Orchestration** (`orchestrator.py`): ready agents (all context dependencies completed) run
concurrently; a malformed reply gets one strict repair call; failures are classified transient |
rate_limited | quota_exhausted | permanent; transient/rate-limited retry on 5/10/15/20/30 s
(Retry-After honoured, jitter added, ≤ 5 retries); quota exhaustion pauses the run; a permanent
failure fails that agent and blocks only its dependents. Completed envelopes are kept and a re-run
with the same brief resumes from them. Every call is traced (attempt, duration, prompt hash and
size, model, outcome): `GET /v1/company/projects/{id}/analysis/trace`.

**LLM provider** (`llm.py`): `QOYN_LLM_PROVIDER=gemini` (`GEMINI_API_KEY`, `QOYN_GEMINI_MODEL`, the
original platform's provider) or `ollama` (`QOYN_OLLAMA_URL`, `QOYN_OLLAMA_MODEL`,
`QOYN_OLLAMA_NUM_CTX`). With no provider, analysis returns **503 LLM_UNAVAILABLE**; nothing is invented.

## Company workflow
`draft → (needs_clarification) → analyzing → plan_ready | analysis_failed | analysis_paused →
approved → completed`
1. **Submit** a brief: title, description, objective, users, constraints, systems, technologies,
   deadline, goals, requirements, skills, expected deliverables, document text.
2. **Clarify**: a deterministic completeness check runs before any agent; blocking gaps (description,
   goals, deliverables, deadline) return 409 with the questions. After a run, agents' `unknowns`
   become non-blocking questions. Answers are added to the brief and given to the agents.
3. **Analyse**: the 11 agents run in the background; per-agent status is visible while running.
4. **Blueprint** (`luma_compiler.py`, complete port of the original compiler, parity-tested against the
   PHP): sections A–Y (summary, context, problem, objectives/KPIs, scope, actors, FR/NFR, use cases,
   architecture, database, API, UI, security, AI layer, testing, plan, tasks, roles, skill matrix,
   risks, deliverables, Definition of Done, traceability, consistency validation), Mermaid diagrams
   and the original Markdown export (`GET …/blueprint`, `GET …/blueprint.md`). No LLM call.
   **Plan** (`blueprint.py`, built on the Blueprint): role keys forced onto the 4 student paths,
   duplicate/dangling/self/cyclic dependencies resolved, unknown milestones → M0, dangling
   requirement ids removed; every fix is listed as an issue. New: workload hours per effort
   (planning defaults small 8 h, medium 20 h, large 40 h; editable), skills mapped to ESCO by the
   Career Engine, and a **rubric** per task (acceptance criteria 70 %, required-skill evidence 30 %
   by skill weight).
5. **Review/edit** tasks (title, description, role, hours, due date, difficulty, skills, criteria,
   deliverables; the rubric is rebuilt), then **approve**: tasks become open to students.
6. **Match and assign**, **review submissions**, **track progress** (tasks by status, accepted workload).

## Matching (`matching.py`, `eligibility.py`, `skill_evidence.py`)
Eligibility and skill fit are ONE implementation (`eligibility.py`, built on `skill_evidence.py`) shared by
native task matching, legacy team allocation (`allocation.py`) and the future team-count recommendation:
- **Eligible** = recorded evidence for at least one required skill: the same ESCO concept, or a name that
  matches the requirement exactly or more specifically. Broader or loosely related names are hints only.
- Claimed profile skills are **unverified** evidence (they count, always labelled); skills verified by an
  accepted submission are **verified** evidence and rank above them.
- **Proficiency** comes from verified evidence only; otherwise it is unknown (never Beginner).
- A missing record means "no recorded evidence", never "lacks the skill".
- A **role / learning path is only a tie-break**: never a gate, never evidence, never part of a score.
- **Availability** is a hard gate (remaining weekly hours ≥ workload ÷ weeks to due).
- Fit = weighted share of the required skills with recorded evidence. Ranking: fit, then the tie-break
  (verified evidence ×100, verified proficiency ×10, role alignment ×1), then the lower student id.
  Readiness and acceptance rate are reported in `components` but do not rank.
- Kept from the original `matching_engine.py`: role families, greedy assignment in task order, top 5
  candidates, at most one task per student per run. Its role gate and 0.40-role weighted score were
  replaced (Phase 1, unified eligibility). Assignment and interest return 422 `NO_SKILL_EVIDENCE` (no
  recorded evidence, or the task lists no skill) or 422 `NO_CAPACITY`.
Project fit (`GET /v1/company/projects/{id}/student-fit`, `Opportunity.project_fit`): the same evidence fit
over the project's skills. The original `skill_fit.php` ×0.85 and +10 role bonus are no longer applied
(`role_alignment_bonus_applied` is always false; `role_alignment` and `verified_matches` are tie-break data).
See [AI_SOURCE_INVENTORY.md](AI_SOURCE_INVENTORY.md) for the full source-to-target mapping.

## Student workflow and evaluation
Profile (learning path, weekly hours, CV text, declared skills → claimed ESCO skills with evidence;
only explicit mentions or engine confidence ≥ 0.5) → career direction (`GET /v1/student/career`:
ranked ESCO occupations, skill gap for the chosen target, readiness inputs; deterministic and cached)
→ opportunities (open tasks that pass the gates, ranked, with missing skills) → interest →
assigned tasks (requirements, deliverables, due date, rubric) → submission (summary, http(s)
links, up to 5 files of ≤ 2 MB as base64) → AI evaluation → company decision.

Evaluation (`evaluation.py`): required skills are **demonstrated** only with Career Engine evidence
quoted from the submission; acceptance criteria are judged by the LLM, and a judgement counts only
if its quotes occur verbatim in the submission (otherwise `insufficient_evidence`). Without an LLM,
criteria are `not_assessed` and the score covers only the assessed share (`assessed_weight`). Links
are recorded but never fetched; binary files are stored but not read. **Skills become verified only
when the company accepts the submission**; readiness = average accepted score, plus acceptance rate.

## Security
Bearer tokens (random, shown once, stored as SHA-256, revocable); role checks on every route;
company data filtered by organisation (other organisations' ids return 404); students see only their
own tasks/submissions and open tasks of approved projects; assignment re-checks role and capacity;
file names sanitised, sizes limited, stored outside the repository (`../.qoyn-data/uploads`);
agent prompts treat company and student text as data; every state change is written to `audit_log`.

## Limitations / open items
- No password login or SSO yet: tokens are issued by `qoyn-admin`; a production deployment needs an
  identity provider in front (the `Principal` abstraction is the integration point).
- SQLite (one writer). Postgres needs a driver and the same migrations translated.
- Analysis runs in an in-process thread pool; a crash marks running analyses failed at restart.
  Multi-instance deployments need a job queue.
- The quality of agent output depends on the model. Small local models often need the repair call
  and may fail on agent 11 (largest prompt); production should use the Gemini configuration the
  original platform used. No accuracy figures exist for the agents or the evaluator.
  Live check (synthetic brief, llama3.2:3b on CPU): agent 01 completed with a valid envelope; agent 02
  exceeded the original 240 s per-call timeout on every retry, the run failed cleanly and dependents
  were blocked. Timeouts are now per provider (Gemini 240 s, Ollama 1800 s, `QOYN_LLM_TIMEOUT`).
  A complete 11-agent run on real hardware/provider has not been done yet.
  Second live attempt (2026-12-02, llama3.2:3b, CPU, 1800 s timeout): agent 01 completed again; the run
  was stopped deliberately during agent 02. Bounded smoke (agent 01, one call, 60 s cap): timed out,
  classified `transient` (retryable). On this hardware one agent call takes minutes.

## Testing: FAST_TEST_MODE (fixtures) vs live model
- `packages/project-intelligence/tests/fast_mode.py`: deterministic, schema-valid fixture replies for
  the 11 agents and the reviewer. Test-only (not in the installed package; `client_from_env` cannot
  select it; refuses unless `QOYN_FAST_TEST_MODE=1` and refuses when `QOYN_ENV=production`).
- `test_agents_fast_mode.py`: per agent: registration, identity, prompt loading, output contract,
  dependency wiring (each agent gets exactly its dependencies' outputs).
- `apps/backend/tests/test_fast_http_workflow.py`: the full company-to-student workflow over a real
  HTTP socket (uvicorn), real background runner, SQLite, toy ESCO engine; plus authorization.
- `test_live_ollama_smoke.py`: one real call, opt-in (`QOYN_LIVE_OLLAMA=1`), 60 s cap.
- Fixture tests prove wiring and workflow behaviour only, never the quality of real model output.
- Matching weights and workload defaults are design choices awaiting real outcome data.
- Original GitHub repository/PR integration and code-execution grading (`grader_v2.py`) are not ported.
