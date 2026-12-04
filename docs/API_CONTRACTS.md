# API contracts (backend ⇄ frontend)

- Source of truth: the pydantic models in `packages/shared/src/qoyn_shared/contracts.py` (career engine)
  and `packages/shared/src/qoyn_shared/projects.py` (Company and Student Portal).
- Machine-readable: `packages/shared/schemas/openapi.json` (OpenAPI 3). Regenerate after any API
  change with `python apps/backend/scripts/export_openapi.py`; CI fails if it is out of date.
- TypeScript: `apps/frontend/src/api/schema.d.ts` is generated from `openapi.json`
  (`cd apps/frontend && npm run gen:api`) and wrapped by `ApiClient` in
  `apps/frontend/src/api/client.ts`. CI fails if it is out of date.
- Live docs when the backend runs: `http://127.0.0.1:8000/docs`.
- Base path: `/v1`. All bodies are JSON (`Content-Type: application/json`).

## Endpoints

### `GET /health`
`{"status": "ok", "api_version": "v1", "engine_loaded": false, "linker": null}`
`linker` names the linker once the engine is loaded (`rrf:e5-base`, `rrf-small`, or `null` = lexical only).

### `POST /v1/profile/skills`
Request: `{"text": "...", "declared_skills": [], "lang": "en"}` (`lang`: `en` | `ar`; `text` ≤ 50,000 chars)

Response `ProfileSkillsResponse`:
```json
{"skills": [{"esco_uri": "...", "label": "SQL", "also_matches": [], "confidence": 0.6,
             "demonstrated": true, "explicit": true, "status": "explicit", "cautions": [],
             "evidence": [{"kind": "label_match", "source_id": "profile", "locator": "8-11",
                           "quote": "SQL", "strength": 0.6, "evidence_type": "explicit_list"}]}],
 "distinct_skills": 5, "linked_concepts": 6, "calibration_domain": "..."}
```
- `locator` `"start-end"` = character offsets into the submitted `text` (for highlighting).
- `demonstrated` = confidence ≥ 0.5. `status` = `explicit` (named in the text) or `inferred`.
- `cautions` explain questionable links; show them to users.

### `POST /v1/occupations/recommend`
Request: `{"text": "...", "declared_skills": [], "lang": "en", "top_k": 10, "scoring": "bm25"}`
(`top_k` 1-100; `scoring`: `bm25` (default) | `bm25+onet` | `coverage` | `idf_coverage`)

Response `RecommendResponse`:
```json
{"abstained": false,
 "answer": {"answer_level": "family", "top1_margin": 0.02, "family_isco4": "2511",
            "family_share_top10": 0.41, "answer_reason": "top-1 margin below threshold",
            "top1_demonstrated_essentials": 3, "equally_consistent_in_family": null,
            "equally_consistent_count": null},
 "occupations": [{"occupation_uri": "...", "label": "...", "isco_group": "2511.4", "score": 12.3,
                  "essential_demonstrated": 3, "essential_total": 31, "sources": ["esco"],
                  "onet_tech_matched": null}]}
```
- `abstained: true` (with `answer: null`, `occupations: []`) means too little evidence. Ask the user for more.
- `answer.answer_level`: `exact` = the engine names the top occupation; `family` = only the ISCO-4
  family (`family_isco4`) is claimed; show the list as candidates. `answer_reason` explains why.

### `POST /v1/occupations/analyze`
Request: `{"text": "...", "declared_skills": [], "lang": "en", "occupation_uri": "<ESCO occupation URI>"}`

Response `AnalyzeResponse`: `occupation`, `verdict` (`assessed` | `insufficient_evidence`),
`expected_coverage`, `counts`, `gaps` (essential skills without evidence), `requirements`
(per skill: `relation`, `status` = `demonstrated` | `weak_evidence` | `not_demonstrated`,
`confidence`, `evidence`), `linked_skills`, `distinct_skills`, `linker`, `citations`, `caveats`.
`not_demonstrated` means "no evidence found", not "the person lacks the skill".

## Company Portal and Student Portal (`/v1/company/*`, `/v1/student/*`)
All portal routes need `Authorization: Bearer <token>` (issued by `qoyn-admin issue-token`).
401 = missing/invalid token, 403 = wrong role, 404 = not found **or not yours** (ids of other
organisations or students are never confirmed). Workflow design: [PROJECT_INTELLIGENCE.md](PROJECT_INTELLIGENCE.md).

| Method | Path | Role | Purpose |
|---|---|---|---|
| POST | `/v1/company/projects` | company | submit a brief (`ProjectBriefIn`) → `ProjectOut` (status `draft`, open questions) |
| GET | `/v1/company/projects`, `/v1/company/projects/{id}` | company | projects of my organisation |
| PUT | `/v1/company/projects/{id}/brief` | company | edit the brief before approval |
| POST | `/v1/company/projects/{id}/clarifications` | company | answer questions `{"answers": [{"question", "answer"}]}` |
| POST | `/v1/company/projects/{id}/analysis` | company | 202: start the 11 agents; 409 `CLARIFICATION_REQUIRED` (+`questions`), 409 `ANALYSIS_ALREADY_RUNNING`, 503 `LLM_UNAVAILABLE` |
| GET | `/v1/company/projects/{id}/analysis`, `.../analysis/trace` | company | per-agent status; call trace |
| GET | `/v1/company/projects/{id}/plan` | company | `ProjectPlan`: milestones, tasks (skills with ESCO ids, rubric, workload), issues |
| PATCH | `/v1/company/projects/{id}/plan/tasks/{task_code}` | company | edit a draft task (`TaskEditIn`); 409 once approved |
| POST | `/v1/company/projects/{id}/plan/approve` | company | freeze the plan, open its tasks |
| GET | `/v1/company/projects/{id}/tasks`, `.../progress` | company | tasks; progress by status/workload |
| GET | `/v1/company/projects/{id}/recommendations` | company | ranked candidates per task + recommended assignment |
| GET | `/v1/company/projects/{id}/blueprint` | company | the original Blueprint (sections A–Y, diagrams, validation) |
| GET | `/v1/company/projects/{id}/blueprint.md` | company | the Blueprint as Markdown (original renderer) |
| GET | `/v1/company/projects/{id}/student-fit` | company | every student's evidence fit to the project (weighted share of project skills with recorded evidence; role only breaks ties), best first |
| POST | `/v1/company/projects/{id}/assignments/auto` | company | assign each open task to its recommended student (same checks as manual) |
| POST | `/v1/company/tasks/{task_id}/assignment` | company | `{"student_id"}`; 422 `NO_SKILL_EVIDENCE` (no recorded evidence for a required skill; a role never qualifies) / `NO_CAPACITY`, 409 `TASK_NOT_OPEN` |
| GET | `/v1/company/projects/{id}/submissions` | company | submissions with AI evaluation |
| POST | `/v1/company/submissions/{id}/review` | company | `{"decision": "accept"|"revise", "feedback"}`; accept verifies skills |
| GET | `/v1/student/portfolio` | student | verified/claimed skills with evidence, readiness, history |
| PUT | `/v1/student/profile` | student | learning path, weekly hours, profile text, declared skills |
| GET | `/v1/student/opportunities` | student | open tasks passing role and availability gates, ranked |
| POST | `/v1/student/opportunities/{task_id}/interest` | student | express interest (shown to the company) |
| GET | `/v1/student/tasks`, `/v1/student/submissions` | student | my tasks; my submissions and reviews |
| POST | `/v1/student/tasks/{task_id}/submissions` | student | `SubmissionIn` (summary ≥ 20 chars, ≤ 10 http(s) links, ≤ 5 base64 files ≤ 2 MB) → `Submission` with `evaluation`; 413 `FILE_TOO_LARGE` |

Portal errors use the same body as the engine routes: `{"error": "<CODE>", "detail": "..."}`.

## Team allocation (`/v1/allocation`)
| Method | Path | Role | Purpose |
|---|---|---|---|
| GET | `/v1/allocation` | company, admin | Proposed student-to-project teams (CP-SAT, lexicographic) over recorded skill evidence in the anonymised legacy snapshot: teams with per-requirement evidence state (verified / unverified / no recorded evidence), task owners, fit matrix, solver levels, baseline comparison, project readiness codes, non-eligible students and unplaced students with counterfactual re-solves. 404 `LEGACY_SNAPSHOT_MISSING` when the snapshot file is absent. |

The 200 body is `AllocationResponse` (`qoyn_shared.allocation`). It is a **proposal**
(`decision.status = "PROPOSAL"`, `decision.final_decision_by = "company"`); nothing is assigned by this endpoint.
Evidence policies are returned in `policies` (shared with native task matching, `qoyn_projects.eligibility`):
unverified records count but stay labelled and rank below verified ones, proficiency comes from verified records only
(otherwise unknown, never assumed), a missing record is "no recorded evidence", and a role is only a tie-break.

Access is filtered **on the server** (`scope` in the response says what was withheld). Admin: the full analysis.
Company: only legacy projects linked to its organisation, their proposed teams, and students with recorded evidence
for those projects; unplaced/non-eligible student lists, violation details and other organisations' projects are
withheld, and warnings never name other projects. Only portfolio-wide aggregate counts remain. Students: 403.
Accepted teams (projects and their students) are excluded from the analysis and from every later proposal.

### Company review of proposals (`/v1/allocation/proposals`)
| Method | Path | Role | Purpose |
|---|---|---|---|
| POST | `/v1/allocation/proposals/refresh` | company, admin | Re-run the optimizer on the snapshot **minus accepted teams** and store the result as versioned pending proposals (`ProposalRefresh`). |
| GET | `/v1/allocation/proposals?status=` | company, admin | `ProposalList`: a company sees only proposals for legacy projects linked to its organisation; an admin sees all, plus `unlinked_project_ids`. |
| GET | `/v1/allocation/proposals/{id}` | company, admin | One `AllocationProposal` (404 `PROPOSAL_NOT_FOUND` outside the caller's organisation). |
| POST | `/v1/allocation/proposals/{id}/accept` | company (owning organisation) | Body `AcceptIn {version}`. Final. |
| POST | `/v1/allocation/proposals/{id}/reject` | company (owning organisation) | Body `RejectIn {version, reason?}` (reason <= 2000 chars). Final. |

Ownership: legacy projects carry no owner in the snapshot, so an admin records it:
`python -m qoyn_backend.admin link-legacy-project --project <legacy id> --org <organisation id>`.

Status transitions: `pending -> accepted | rejected` (company decision, stored with user, organisation, UTC time and
optional reason, plus an `audit_log` row); `pending -> superseded` (a refresh proposes a different team for the
project, the project is no longer proposed, or the snapshot changed). `accepted`, `rejected` and `superseded` are
final. At most one pending and one accepted proposal per project (database constraints). A rejected team is not
re-proposed for the same snapshot; an accepted team and its students are excluded from later runs.

Errors: 403 `FORBIDDEN_ROLE` (students; admins never decide), 404 `PROPOSAL_NOT_FOUND`,
409 `PROPOSAL_ALREADY_DECIDED`, 409 `PROPOSAL_STALE` (version differs, superseded, or the snapshot changed or is
missing at acceptance), 409 `STUDENT_ALREADY_ACCEPTED` (a member is in an accepted team of another project).

## Errors
| Status | Body | When |
|---|---|---|
| 404 | `{"error": "UNKNOWN_OCCUPATION", "detail": ""}` | `occupation_uri` is not an ESCO occupation |
| 422 | FastAPI validation body | invalid or unknown request fields |
| 503 | `{"error": "ENGINE_UNAVAILABLE", "detail": "..."}` | engine data/model could not be loaded |

## Change rules
- Adding an optional response field: allowed in `v1`. Update the model, regenerate `openapi.json`, note it here.
- Renaming/removing a field, changing a type or meaning: breaking; needs `/v2` and coordination
  with the frontend team in the pull request.
- CORS: the backend only allows origins listed in `QOYN_CORS_ORIGINS`.
