# QOYN final status (2026-12-03 11:05)

Lightweight audit: no tests or AI agents were rerun, no services restarted, no application code changed.

## Checks
| Check | Result |
|---|---|
| Demo backend `http://127.0.0.1:8000/health` | 200 |
| Demo frontend `http://127.0.0.1:5173/portal.html` | 200 |
| Blueprint API `GET /v1/company/projects/{id}/blueprint` | 200, 25 sections (A–Y) |
| Markdown export `GET /v1/company/projects/{id}/blueprint.md` | 200, `text/markdown; charset=utf-8`, 7,608 bytes |
| Demo credentials `E:\QOYN-AI\.qoyn-data\demo\demo_credentials.txt` | present (1 company + 7 students; written 2026-12-03 10:57) |
| Disk errors (System log, provider `disk`) since 10:52:20 | 0 |
| Free RAM | 1.77 GB |
| Git | working tree clean; `main` in sync with `origin/main` at `872ff05` ("add all file", committed by the repository owner, not by Claude). Scanned: no databases, credentials, `.env`, uploads or keys; the only `.sql` file is the schema migration |

## Real Agent 01 Blueprint (saved)
- Durable copy (outside the repository): `E:\QOYN-AI\.qoyn-data\real_outputs\real_blueprint_agent01.md` and `real_blueprint_agent01.json`
- Original copy: `C:\Users\User\AppData\Local\Temp\claude\s\616922638232\scratchpad\real_bp\` (temporary folder; may be cleared)
- SHA-256 (first 16 hex digits): `.md` `ab6a7f7405f2740c`, `.json` `f5662de146ad9f3f` (both copies identical)
- Source: preserved live run of `agent_01_product`, `ollama:llama3.2:3b` on CPU (1 call, valid on the first reply, 149.5 s, 1,145 prompt + 822 output tokens, confidence 0.9, all 16 output fields).
  Compiled with `qoyn_projects/luma_compiler.py`; 0 LLM calls at compile time, no fixtures.
- Real content: sections A (Executive Summary), C (Problem Definition), D (Objectives & KPIs), E (Scope).
  B is from the synthetic brief. F–X are empty because agents 02–11 have no real output; the
  validation result "0 issues" therefore checks nothing.

## Current engine mode (running demo)
- Skill engine: **toy** (`--engine toy`, small built-in skill list, `linker=None`). It was chosen
  because only ~1.9 GB RAM was free; the full ESCO engine needs several GB.
- Agents: **FAST_TEST_MODE fixtures** (`fast-test-mode:fixture`).

## Fixture vs real AI content
| Content | Origin |
|---|---|
| Demo project analysis, all 11 agent outputs, demo Blueprint (all sections), demo tasks | **Fixture** (`packages/project-intelligence/tests/fast_mode.py`) |
| Demo submission evaluation of acceptance criteria | **Fixture** reviewer |
| Demo skill evidence, matching, project fit, assignment, Blueprint compilation, validation, Markdown | **Deterministic code** (real logic; toy skill list in this demo) |
| `real_blueprint_agent01.*` sections A, C, D, E | **Real AI** (llama3.2:3b) compiled deterministically |
| Agents 02–11 | **No real output yet** (agent 02 exceeded the CPU time limit; a full run needs a GPU or a Gemini key) |

## Previously verified (not rerun)
Python 367 passed / 1 skipped; frontend 12 passed; typecheck and build clean; Blueprint parity with
the original PHP (fixture and adversarial cases); browser demo incl. Blueprint page, 0 browser errors.
