# QOYN Career Engine

Evidence-based skill intelligence and career recommendation for QOYN. The engine reads a profile or
CV text (English or Arabic), finds ESCO skills with quoted evidence, ranks ESCO occupations, and
explains gaps. Every answer carries evidence, citations, and an explicit abstention when evidence
is thin.

The repository is a **modular monolith**: one AI engine library, one HTTP API, one web client, and
the shared contract between them. Each area can be developed, tested and run on its own.

## Repository layout
```
apps/
  frontend/      Web client (TypeScript + Vite): typed API client generated from the contract,
                 developer console UI, UI tests.                                   (frontend)
  backend/       qoyn_backend - FastAPI service; the only HTTP entry point.      (backend / API)
packages/
  ai-engine/     qoyn_career - skill extraction, ESCO linking, evidence, occupation matching, CLI,
                 benchmarks, engine data. No web code.                (AI / career intelligence)
  shared/        qoyn_shared - request/response models + schemas/openapi.json.  (shared contracts)
  project-intelligence/  qoyn_projects - the 11 Luma agents, orchestration, project plans,
                 task-student matching, submission evaluation.   (company/student portals)
docs/            team docs (this level) + docs/ai-engine/ (engine design, evaluation, reports)
.github/         CI: Python tests for every package, contract checks, frontend checks
pytest.ini       runs every Python package's tests from the root
.env.example     every environment variable the code reads (safe placeholders)
```
Dependency direction (no cycles):
`frontend -(HTTP)-> backend -> shared` and `backend -> ai-engine`. The engine depends on neither
`shared` nor `backend`; the frontend depends only on the generated contract. Details:
[docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Quick start
Requires Python 3.10+, git, and Node.js 20+ (frontend only). Full instructions, including the
ESCO data download: [docs/DEVELOPMENT_SETUP.md](docs/DEVELOPMENT_SETUP.md).
```bash
python -m venv .venv
.venv\Scripts\activate            # Windows (macOS/Linux: source .venv/bin/activate)
pip install -e "packages/ai-engine[dev,semantic]" -e "packages/shared[dev]" -e "packages/project-intelligence[dev]" -e "apps/backend[dev]"
cd apps/frontend && npm install && cd ../..
```

## Run
| What | Command | Where |
|---|---|---|
| AI engine (CLI) | `qoyn-career esco-recommend --text "Python, Django, SQL" --top 5` | `packages/ai-engine/` |
| Backend API | `python -m qoyn_backend` → http://127.0.0.1:8000/docs | anywhere |
| Frontend | `npm run dev` → http://localhost:5173 (proxies the API to :8000) | `apps/frontend/` |
| Whole application | backend in one terminal, frontend in another | |
| Company/Student Portal | `qoyn-admin create-org ...`, `create-user`, `issue-token`; open http://localhost:5173/portal.html | see [docs/PROJECT_INTELLIGENCE.md](docs/PROJECT_INTELLIGENCE.md) |
| Team allocation (CP-SAT) | sign in on the portal as a company or admin, then open http://localhost:5173/allocation.html | needs the legacy snapshot, see below |

The engine loads on the first API request (ESCO + embedding model; about a minute), or at startup
with `QOYN_ENGINE_PRELOAD=1`.

**Team allocation** (`GET /v1/allocation`, company or admin token) proposes project teams from the
recorded skill evidence of legacy QOYN students (the company makes the final decision) with OR-Tools CP-SAT (`packages/project-intelligence/src/qoyn_projects/allocation.py`;
OR-Tools is installed with `packages/project-intelligence`). It is deterministic and uses no LLM. It reads an
anonymised snapshot of the legacy database that is **not in the repository** (student data):
`../.qoyn-data/legacy/allocation_snapshot.json` next to the repository, or the path in `QOYN_LEGACY_SNAPSHOT`.
Without it the endpoint returns 404 `LEGACY_SNAPSHOT_MISSING`. Offline run:
`python -m qoyn_projects.allocation [snapshot.json] [out.json]`. Companies review the proposals on the same page (Accept /
Reject, stored in the QOYN database with a version); link a legacy project to a company first with
`python -m qoyn_backend.admin link-legacy-project --project <id> --org <id>` (see docs/API_CONTRACTS.md).

## Test
```bash
python -m pytest                       # all Python packages (engine, contracts, backend), repo root
cd apps/frontend && npm test           # frontend unit/UI tests
cd apps/frontend && npm run typecheck  # frontend type check
```
Per-package commands are in [docs/DEVELOPMENT_SETUP.md](docs/DEVELOPMENT_SETUP.md).

## Documentation
| Topic | File |
|---|---|
| Architecture, module boundaries, ownership | [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) |
| HTTP API contract | [docs/API_CONTRACTS.md](docs/API_CONTRACTS.md) |
| Setup and commands | [docs/DEVELOPMENT_SETUP.md](docs/DEVELOPMENT_SETUP.md) |
| Branches, pull requests, team rules | [docs/TEAM_WORKFLOW.md](docs/TEAM_WORKFLOW.md) |
| Engine design, evaluation, sources, milestone reports | [docs/ai-engine/](docs/ai-engine/README.md) |
| Engine package, CLI, scripts and data layout | [packages/ai-engine/README.md](packages/ai-engine/README.md) |

Never commit CVs, personal data, secrets or private evaluation output (see `.gitignore`).

Contains data from ESCO (v1.2.1), European Commission, reused under Commission Decision 2011/833/EU.
