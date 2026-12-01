# Team workflow

## Who works where
| Area | Folder | Typical changes | Checks to run before a PR |
|---|---|---|---|
| Frontend | `apps/frontend/` | screens, rendering, styles, API client usage | `npm run typecheck`, `npm test`, `npm run build` |
| Backend / API | `apps/backend/` | routes, validation, errors, config, engine integration | `cd apps/backend && python -m pytest` |
| AI / career intelligence | `packages/ai-engine/` | linking, evidence rules, occupation matching, data, benchmarks | `cd packages/ai-engine && python -m pytest` |
| Shared contracts | `packages/shared/` | request/response models, `schemas/openapi.json` | see "Changing the API contract" below |
| Docs / tooling | `docs/`, `.github/`, root config | process, CI | `python -m pytest` |

Keep a pull request inside one area when possible. Because each area has its own folder,
manifest and tests, people working in different areas rarely touch the same files.

## Changing the API contract
A change to what crosses the network touches several areas; do it in one PR, in this order:
1. **Engine** (only if the engine must compute something new): `packages/ai-engine`.
2. **Contract**: edit `packages/shared/src/qoyn_shared/contracts.py`.
3. **Backend**: map the new data in `apps/backend/src/qoyn_backend/service.py` if needed.
4. **Regenerate the contract artifacts** (repo root):
   ```bash
   python apps/backend/scripts/export_openapi.py      # -> packages/shared/schemas/openapi.json
   cd apps/frontend && npm run gen:api                # -> apps/frontend/src/api/schema.d.ts
   ```
5. **Frontend**: use the new field; `npm run typecheck` shows every place affected.
6. **Docs**: update `docs/API_CONTRACTS.md`.

Adding an optional field is backwards compatible. Renaming/removing a field or changing a type is
breaking and needs a new `/v2` path. Ask a reviewer from the frontend and backend areas.

## Branches
- `main` is always green (CI passes) and is never force-pushed.
- Do not delete the branch `skill-intelligence` or the tag `skill-intelligence-v0.1.0`; the engine depends on that commit.
- Create a branch per task from an up-to-date `main`:
  ```bash
  git switch main
  git pull
  git switch -c <area>/<short-topic>   # e.g. frontend/skill-highlights, backend/rate-limit, engine/arabic-segmentation, shared/add-field
  ```
- Commit small, focused changes with clear messages. Merge or rebase `main` into your branch before opening the PR.

## Pull requests
1. Run your area's checks (table above), then everything:
   ```bash
   python -m pytest
   cd apps/frontend && npm run typecheck && npm test
   ```
2. If you changed the API or `packages/shared`, follow "Changing the API contract".
3. Push and open a PR against `main` (GitHub web UI, or `gh pr create`). The PR template asks
   which areas are affected and how you tested.
4. CI (`.github/workflows/tests.yml`) must pass: Python tests on 3.10 and 3.12, the engine CLI
   smoke test, the OpenAPI check, and the frontend job (contract types, typecheck, tests, build).
   At least one reviewer approves before merging.

## Rules that protect the project
- **AI engine changes need evidence.** Thresholds, scoring or ranking changes must be chosen on
  validation data and reported with before/after metrics (see `docs/ai-engine/EVALUATION.md`).
  Never tune on test data or on real CVs.
- **No personal data in git.** No CVs, names, contact details or private evaluation output in code,
  tests, fixtures, logs or commits. Tests use synthetic snippets only. Private data stays outside
  the repository folder.
- **No secrets in git.** Use environment variables (see `.env.example`); never commit `.env` files.
- **Respect the boundaries.** The backend does not reimplement engine logic; the engine does not
  import web code; the frontend talks only to the HTTP API through `ApiClient`.
- **Generated files are generated.** Never hand-edit `packages/shared/schemas/openapi.json` or
  `apps/frontend/src/api/schema.d.ts`.
