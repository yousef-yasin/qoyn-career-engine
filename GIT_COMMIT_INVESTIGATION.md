# Investigation: commit 872ff05 ("add all file")

Read-only investigation, 2026-12-03. No checkout, reset, amend, rebase, commit, push, delete or file change
other than writing this report.

## 1. Commit facts
| Field | Value |
|---|---|
| Commit | `872ff0510ec9ec65177f36d043133cd0fe0e7958` |
| Parent | `7e33c701e52b0d784e196158aba9ee6ed18b24e6` ("AI: CareerCorpus evaluation milestone …") — single parent, no merge |
| Author / committer | `yousef-yasin` (the repository's configured git identity), both at 2026-12-03 00:45:43 +03:00 |
| Signature | none (unsigned, like the previous commits) |
| Message | `add all file` (no body, no co-author trailer) |
| Size | 52 files: 38 added, 14 modified; 16,486 insertions, 781 deletions |

Changed files = exactly the project-intelligence / portal / Blueprint work of the recent sessions:
- Modified: `.env.example`, `.github/workflows/tests.yml`, `.gitignore`, `README.md`, `pytest.ini`,
  `apps/backend/pyproject.toml`, `apps/backend/src/qoyn_backend/app.py`, `apps/frontend/src/styles.css`,
  `apps/frontend/vite.config.ts`, `apps/frontend/src/api/schema.d.ts`, `packages/shared/schemas/openapi.json`,
  `packages/shared/src/qoyn_shared/__init__.py`, `docs/API_CONTRACTS.md`, `docs/ARCHITECTURE.md`
- Added: `apps/backend/scripts/demo_server.py`; backend `admin.py`, `auth.py`, `db.py`, `portal_api.py`,
  `workflow.py`, `migrations/0001_project_intelligence.sql`; backend tests `test_fast_http_workflow.py`,
  `test_portals.py`; frontend `portal.html`, `src/portal.ts`, `src/api/portal.ts`, `tests/portal.test.ts`;
  `docs/AI_SOURCE_INVENTORY.md`, `docs/PROJECT_INTELLIGENCE.md`; `packages/project-intelligence/`
  (pyproject, 12 source modules incl. `luma_compiler.py`, 9 test files incl. `test_blueprint_parity.py`);
  `packages/shared/src/qoyn_shared/projects.py`

## 2. How it was created — manually, in an interactive PowerShell terminal
- PowerShell PSReadLine history (`%APPDATA%\Microsoft\Windows\PowerShell\PSReadLine\ConsoleHost_history.txt`,
  lines 6357–6361), typed interactively:
  ```
  .(Set-ExecutionPolicy -Scope Process -ExecutionPolicy RemoteSigned) ; (& e:\QOYN-AI\qoyn-career-engine\.venv\Scripts\Activate.ps1)
  git add .
  git commit -m "add all file"
  git push origin main
  claude
  ```
  The first line is the venv activation an editor (VS Code Python extension) injects into its integrated
  terminal, so this was most likely typed in a VS Code terminal. PSReadLine records only interactive console
  input, not commands run by tools in non-interactive shells.
- Git reflog: `HEAD@{2026-12-03T00:45:43+03:00} commit: add all file` — a plain local `git commit`
  (not amend, merge, rebase or cherry-pick).
- Claude Code transcripts for this project contain no tool command that ran this commit (0 matches for a
  `git commit` with this message; the only earlier Claude commits are the 2026-12-01 restructuring ones).
- Not verifiable: which window/terminal application exactly, and the wall-clock time of the history lines
  (PSReadLine stores no timestamps). The history file's last write (2026-12-03 10:45) is from later input.

## 3. Push
- Remote-tracking reflog: `refs/remotes/origin/main@{2026-12-03T00:45:55+03:00}: update by push` —
  pushed from this machine 12 s after the commit, by `git push origin main` (history line 6361),
  identity `yousef-yasin`.
- Not verifiable locally: the server-side receive time and the GitHub account/credential used (no network
  queries were made beyond a `git fetch --dry-run`, which reported nothing new).

## 4. Content review (all 204 tracked files at HEAD)
| Check | Result |
|---|---|
| Credentials / keys (Gemini `AIza…`, `sk-…`, `ghp_…`, QOYN tokens, private keys, hard-coded passwords) | none found |
| `.env.example` | variable names with placeholder/default values only; no secrets |
| Personal data (owner email, phone numbers) | none; the only match is a synthetic test string `toy.person@example.com / +962 79 123 4567` in `packages/ai-engine/tests/test_m4_annotation.py` (pre-existing, intentional PII-redaction test) |
| Databases, demo data, uploads, models, datasets, logs, caches, `node_modules`, `dist` | none tracked (`.qoyn-data`, `*.db`, scratch outputs are outside the repo / ignored) |
| `.sql` | only `migrations/0001_project_intelligence.sql` — schema DDL, no data rows |
| Generated artifacts | `packages/shared/schemas/openapi.json` and `apps/frontend/src/api/schema.d.ts` (9,276 lines changed together) — intended: generated contracts that the test suite checks for being current |
| Machine-specific paths | default paths `C:/xampp/htdocs/utbn-backend` and `C:/xampp/php/php.exe` in the two parity tests; overridable by `QOYN_LEGACY_SRC` / `QOYN_PHP`, tests skip when absent. Harmless, but they reveal the local legacy-source location |
| Unintended content | none identified. Observations: the message "add all file" does not describe the change, and the commit bundles several milestones (portals, agents, matching, career direction, Blueprint port) into one |

## 5. Current state
- Branch `main` at `872ff05`, in sync with `origin/main` (`## main...origin/main`, no ahead/behind).
- Uncommitted: `QOYN_FINAL_STATUS.md` and this file (both untracked). No modified tracked files, no stashes.
- Other local branches (unchanged): `backup/pre-restructure-4f911e0`, `backup/pre-sync-36f4c3d`,
  `backup/pre-trailer-removal-b672d35`.

## Cannot be verified
- The exact terminal/application used (strong indication: VS Code integrated PowerShell terminal).
- Server-side push time, the authenticating GitHub account/token, and whether CI ran on GitHub for this push.
