# Security Overview

This document is the detailed companion to the root README's [Security Architecture](../../README.md#security-architecture) summary. It exists to be honest, not to be reassuring — professional documentation acknowledges limitations rather than hiding them.

Every control below was verified against the actual source in this repository, not assumed from naming or comments alone.

## 🟢 Implemented Controls

| Control | Where | What it actually prevents |
|---|---|---|
| Password hashing | `login.php`, `signup.php` — `password_hash`/`password_verify` | Plaintext/reversible password storage |
| CSRF tokens | `api/csrf.php`, verified via `csrf_verify_request()` on state-changing endpoints | Cross-site forged requests using an authenticated victim's session |
| Hardened session cookies | `HttpOnly`, `SameSite=Lax`, `secure` when HTTPS | JavaScript session-cookie theft (XSS-adjacent), basic cross-site cookie leakage |
| Prepared statements | Throughout `api/*.php` | SQL injection |
| Ownership re-checks (IDOR protection) | `architect.php`, `task_submit.php`, `my_tasks.php`, `phase3_level2/generate.php`, and others — every sensitive query is scoped by the authenticated user/company's own ID | A logged-in user acting on another user's/company's data by guessing or supplying a different ID |
| Server-side score/rating clamping | `partner_review_save.php`, the `grader_v2.py` pipeline | A client claiming a score/rating outside valid bounds, or a manipulated client forging a passing grade |
| Whole-archive ZIP safety validation | `lib/zip_safety.php` | Zip-slip path traversal, `.htaccess`/`.htpasswd`/`web.config` injection into a served directory, NUL-byte filename tricks |
| Sandboxed code execution | `grader_v2.py` — `open_basedir` restricted to the submission + temp dir, `disable_functions` covering `exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `proc_close`, `popen`, `pcntl_exec`, `dl`, and related functions | A submitted project attempting to execute arbitrary shell commands during grading |
| Response-boundary evidence redaction | `lib/evidence_redaction.php` | Absolute server filesystem paths leaking to the client through AI evidence JSON (stored data itself is untouched) |
| Webhook HMAC signature verification | `lib/github_app_client.php`'s `qoyne_github_verify_webhook_signature()` | Forged webhook calls, if/when the GitHub integration is activated |
| Fail-closed DB credential loading | `lib/db_credentials.php` | Silent fallback to a hardcoded or default database credential if `.env` is missing/misconfigured |
| Rate limiting | `lib/rate_limit.php`, applied to `login.php`, `signup.php`, `signup_partner.php`, `account_change_password.php`, `forgot_password_request.php`, `forgot_password_reset.php`, `forgot_password_verify.php`, `quiz_get.php` | Credential-guessing and endpoint-abuse on the most sensitive/high-value endpoints |
| Upload-directory execution lockdown | `uploads/.htaccess` — disables PHP execution and denies dotfile access within `uploads/` | A malicious file placed under `uploads/` (e.g. inside an extracted ZIP) being executed as a script, or `.env`-like files being served directly |

## 🟡 Known Findings / Hardening Backlog

Disclosed deliberately. None of these represent an active, exploited incident — they are known gaps tracked openly.

| Finding | Nature | Recommended remediation |
|---|---|---|
| Judge0's own execution service can run without its native token authentication enabled, depending on deployment | Infrastructure configuration, not application code in this repository | Bind the Judge0 stack to loopback and/or enable its `AUTHN_TOKEN`/`AUTHN_HEADER` support at the infrastructure level |
| A legacy schema branch for video quiz attempts stores a YouTube video ID in an integer column | Data-integrity issue — a non-numeric video ID can be silently truncated on that code path | Migrate the affected column to a string type in a new `db/migrations/` file |
| `uploads/.htaccess` exists in the working tree but is not guaranteed to be committed/deployed in every environment | Deployment consistency gap | Ensure this file (and equivalent web-server config) ships with every environment, not just local development |
| HTTP `TRACE` method enabled on the local development server | Web-server configuration, not application code | Disable `TRACE` at the Apache/web-server level for any non-development deployment |

## ⚪ Untested Areas

Areas that have not been exercised with dedicated security testing and should not be assumed hardened simply because no issue has been found:

- Full authenticated fuzzing across every `admin_*.php` endpoint.
- Rate-limiting behavior under distributed (multi-IP) credential-guessing, as opposed to single-IP abuse.
- The GitHub webhook/PR flow end-to-end under real traffic — it has zero recorded production usage (`phase3_task_prs` has 0 rows).
- Behavior of the AI service under adversarial/malformed input outside the specific prompt-injection-on-grading case that has been directly tested.

## 🔧 Recommended Hardening (prioritized)

1. Enable Judge0's native authentication and/or network-isolate it so only this backend can reach it.
2. Ensure `uploads/.htaccess` (or an equivalent web-server rule) is present in every deployment target, and commit it to version control.
3. Migrate the legacy integer video-ID column to a string type.
4. Disable HTTP `TRACE` at the web-server level outside local development.
5. Extend rate limiting to cover distributed-abuse patterns, not just per-request throttling.

## Design principles behind the security posture

- **Authorization is re-checked at the query, not assumed from the route.** A user being logged in as *a* student is never treated as equivalent to being *the* student who owns a given row — every sensitive query includes the caller's own ID in its `WHERE` clause.
- **The client is never trusted for anything that matters.** Scores, ratings, team IDs, and ownership are always derived or verified server-side, never accepted as given from the request body.
- **AI output is never a security boundary.** No authorization, grading, or requirement-authority decision in the system relies on an LLM's output being correct or well-intentioned — see [AI Architecture](../architecture/ai-architecture.md) for how AI output is constrained by deterministic rules and evidence before it affects anything.

## Related documents

- [Root README — Security Architecture](../../README.md#security-architecture)
- [AI Architecture](../architecture/ai-architecture.md)
- [Grading Architecture](../../README.md#grading-architecture)
