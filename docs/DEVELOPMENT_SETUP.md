# Development setup

Every command below was run on Windows 11 (Git Bash / PowerShell) with Python 3.10 and Node.js 22.
Commands are written for the repository root unless a folder is given.

## Prerequisites
| Tool | Version | Needed for |
|---|---|---|
| Python | 3.10+ (CI: 3.10 and 3.12) | engine, contracts, backend |
| git | any recent | the engine installs a pinned git dependency |
| Node.js + npm | 20+ (CI: 22) | frontend only |
| Free RAM | ~3.1 GiB for the `e5-base` linker | optional; the engine falls back to `rrf-small`, then lexical-only |

## 1. Python packages (engine, contracts, backend)
```bash
python -m venv .venv
.venv\Scripts\activate                      # macOS/Linux: source .venv/bin/activate
pip install -e "packages/ai-engine[dev,semantic]" -e "packages/shared[dev]" -e "apps/backend[dev]"
```
Install all three in one command so the backend's local dependencies (`qoyn-career-engine`,
`qoyn-shared`) resolve to the folders in this repository. `[semantic]` adds the embedding linker
(sentence-transformers); leave it out for a lexical-only engine.

## 2. ESCO data (once; network, not in git)
The full-ESCO engine and the backend need the ESCO v1.2.1 dump. The tests do not.
```bash
cd packages/ai-engine
python scripts/fetch_esco_full.py skill         # -> data/esco/v1.2.1/skills.jsonl.gz
python scripts/fetch_esco_full.py occupation    # -> data/esco/v1.2.1/occupations.jsonl.gz
```
Downloads are resumable and checked against the committed `*.manifest.json` files.
Embedding models download from Hugging Face on first use; set `HF_HOME` to choose where.

## 3. Frontend
```bash
cd apps/frontend
npm install
```

## Run each module on its own
**AI engine (CLI)**, from `packages/ai-engine/`:
```bash
qoyn-career --help
qoyn-career esco-recommend --text "Built REST APIs in Python with Django. Skills: SQL, Docker" --top 5
qoyn-career eval eval/authored/seed_v0.jsonl
```
**Backend API**:
```bash
python -m qoyn_backend          # http://127.0.0.1:8000, interactive docs at /docs
```
`QOYN_API_HOST` / `QOYN_API_PORT` change the address; `QOYN_ENGINE_PRELOAD=1` loads the engine at
startup instead of on the first request.

**Frontend**, from `apps/frontend/`:
```bash
npm run dev                     # http://localhost:5173
npm run build                   # production build -> apps/frontend/dist (git-ignored)
```
Without a running backend the page loads and reports "Backend not reachable".

## Run the complete application
```bash
# terminal 1 (repo root, venv active)
python -m qoyn_backend
# terminal 2
cd apps/frontend && npm run dev
```
Open http://localhost:5173. The Vite dev server forwards `/v1/*` and `/health` to
`http://127.0.0.1:8000` (change with `QOYN_API_URL`), so no CORS configuration is needed in
development. The first analysis request loads the engine and takes about a minute.

## Tests and checks
| Scope | Command | Folder |
|---|---|---|
| All Python packages | `python -m pytest` | repo root |
| AI engine | `python -m pytest` | `packages/ai-engine/` |
| Shared contracts | `python -m pytest` | `packages/shared/` |
| Backend API | `python -m pytest` | `apps/backend/` |
| Frontend tests | `npm test` | `apps/frontend/` |
| Frontend type check | `npm run typecheck` | `apps/frontend/` |
| Frontend build | `npm run build` | `apps/frontend/` |
| OpenAPI contract | `python apps/backend/scripts/export_openapi.py` then `git diff packages/shared/schemas/openapi.json` | repo root |
| Frontend contract types | `npm run check:api` | `apps/frontend/` |

The Python tests use synthetic data and a small in-memory ESCO store; tests that need the full
ESCO dump or numpy skip cleanly when those are absent.

## Environment variables
All variables the code reads are listed with safe defaults in [`.env.example`](../.env.example).
The Python code reads the process environment only (nothing loads a `.env` file); Vite also reads
`apps/frontend/.env.local`. Never commit a real `.env` file.

## Troubleshooting
- **503 `ENGINE_UNAVAILABLE`**: the ESCO dump is missing; run step 2.
- **`/health` shows `"linker": "rrf-small"` or `null`**: not enough free RAM for `e5-base`, or
  `[semantic]` not installed. Results are still valid; the linker name is reported in every output.
- **Port 5173 in use**: `npx vite --port 5174`.
