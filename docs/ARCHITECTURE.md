# Architecture (team view)

QOYN Career Engine is a modular monolith: four modules in one repository, each with its own
package manifest, tests and owner, connected through explicit interfaces. Engine internals
(extractors, linking, evidence model, evaluation design) are described in
[ai-engine/ARCHITECTURE.md](ai-engine/ARCHITECTURE.md) and the other files in `docs/ai-engine/`.

## Modules and responsibilities

| Module | Path | Package | Owns | Must not |
|---|---|---|---|---|
| Frontend | `apps/frontend` | `qoyn-frontend` (npm) | pages/screens (`src/main.ts`), UI rendering (`src/ui/`), styles, typed API client (`src/api/`), frontend config (`vite.config.ts`), UI tests (`tests/`) | call the engine or import Python code; edit the generated `src/api/schema.d.ts` by hand |
| Backend / API | `apps/backend` | `qoyn_backend` | HTTP routes (`app.py`), request validation, error mapping, CORS, backend config (env), engine lifecycle and the engine integration (`service.py`) | reimplement engine logic, thresholds or scoring |
| AI / career intelligence | `packages/ai-engine` | `qoyn_career` | ESCO/O\*NET data handling, segmentation, skill extraction and normalization, linking (BM25 + e5), evidence and confidence, explicit vs inferred skills, occupation matching and answer levels, calibration, benchmarks, CLI, engine tests | import web frameworks, `qoyn_shared` or `qoyn_backend` |
| Project intelligence | `packages/project-intelligence` | `qoyn_projects` | the 11 Luma agents (ported), orchestration, LLM clients, plan compiler, clarification, task-student matching, submission evaluation ([PROJECT_INTELLIGENCE.md](PROJECT_INTELLIGENCE.md)) | import web frameworks, the database, `qoyn_shared`, or call the engine directly (it is injected) |
| Shared contracts | `packages/shared` | `qoyn_shared` | HTTP request/response models (pydantic), validation limits, `schemas/openapi.json` | contain business logic or import the engine |
| Engineering infrastructure | `docs/`, `.github/`, root config | - | documentation, CI, `.env.example`, `.gitignore`, `pytest.ini` | contain application code |

The backend owns persistence and authentication: SQLite with versioned migrations
(`qoyn_backend/db.py`, `migrations/`), bearer-token auth with company/student/admin roles
(`auth.py`), and the portal use cases (`workflow.py`). The engine stays stateless.

## Dependencies
```
apps/frontend ──HTTP/JSON──▶ apps/backend ───────────────┐
      │                       (qoyn_backend)              │
      │ generated types            ├──────────────▶ packages/project-intelligence
      │                            │                      ▼
      └──────────────▶ packages/shared            packages/ai-engine
                        schemas/openapi.json ◀──   (qoyn_career)
                        (qoyn_shared, pydantic)    + qoyn-skill-intelligence (pinned)
```
- No cycles: the engine imports nothing from `shared` or `backend`; `shared` imports nothing from
  either. The backend is the only place where contract and engine meet.
- The frontend's only build-time input from the rest of the repository is
  `packages/shared/schemas/openapi.json`, turned into TypeScript types by `npm run gen:api`.

## Integration points
**Frontend → backend.** `apps/frontend/src/api/client.ts` (`ApiClient`) is the only code that
talks HTTP. In development, Vite proxies `/v1` and `/health` to the backend (default
`http://127.0.0.1:8000`, override with `QOYN_API_URL`), so no CORS setup is needed. A build served
from another origin sets `VITE_API_BASE_URL` at build time, and the backend must list that origin in
`QOYN_CORS_ORIGINS`.

**Backend → engine.** `apps/backend/src/qoyn_backend/service.py` (`EngineService`) is the single
integration point:
- builds the engine once, lazily, via `qoyn_career.analysis.esco_engine.build_default_engine()`
  (ESCO data + the best embedding model that fits in memory);
- calls the engine's public methods unchanged:
  `profile_skills()` → `POST /v1/profile/skills`, `recommend()` → `POST /v1/occupations/recommend`,
  `analyze()` → `POST /v1/occupations/analyze`;
- converts the engine's dictionaries into `qoyn_shared` models. A test fails if the engine returns
  a field the contract does not declare.

**Contract drift checks.** Three automated checks keep the modules aligned:
1. `apps/backend/tests/test_backend_api.py::test_contract_declares_every_engine_field`: engine output ⊆ contract.
2. `apps/backend/tests/test_backend_api.py::test_openapi_snapshot_is_current`: committed `openapi.json` = backend.
3. `npm run check:api` (CI): committed `schema.d.ts` = `openapi.json`.

## Data and private material
- Engine data lives in `packages/ai-engine/data` (large downloads are git-ignored), benchmark
  inputs/outputs in `packages/ai-engine/eval`, embedding caches in `packages/ai-engine/.cache` (ignored).
- Public benchmark CSVs and the Hugging Face cache default to folders **next to** the repository
  (`../.bench`, `../.hf-cache`), outside git.
- Private CV evaluation data is kept **outside** the repository and is never committed.
  `qoyn_career.annotation.private_path()` refuses any path inside a git work tree, and `.gitignore`
  blocks common personal-data locations and file types.

## What moved in the restructuring (2026-12)
| Before | After | Why |
|---|---|---|
| `src/qoyn_career/`, `tests/`, `scripts/`, `data/`, `eval/`, `pyproject.toml` | `packages/ai-engine/...` | Engine and everything it needs in one self-contained package; paths it computes from its own location still resolve |
| `docs/*.md` (engine docs) | `docs/ai-engine/` | Team-level docs at `docs/`, engine docs grouped |
| root `README.md` | `packages/ai-engine/README.md` | Root README now describes the whole repository |
| (none) | `packages/shared`, `apps/backend` | Contracts and a thin HTTP API over the existing engine methods |
| (none) | `apps/frontend` | Typed API client + developer console, so frontend work has a home and integration is tested |

Engine logic, thresholds, scoring, ranking and data were not changed by the restructuring.
