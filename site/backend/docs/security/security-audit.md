# Security Audit — QOYN/UTBN (Backend, Frontend, AI Service)

Read-only audit. Nothing was modified, deleted, refactored, executed as a side-effecting action, or committed to produce this report. Every finding below was verified against real source and, where noted, against this environment's actual running server (`curl` against `localhost`) — not inferred from naming or comments. This report **supplements** the existing [`security-overview.md`](security-overview.md); findings already disclosed there (Judge0 native auth, `uploads/.htaccess` deployment consistency, legacy video-ID column, HTTP `TRACE`) are referenced, not re-litigated, unless new evidence changed their status.

**Scope**: `utbn-backend/api/*.php` (235 files), `utbn-backend/lib/*.php`, `ai-service/app.py` (23 endpoints), `utbn-web/*.php`, both repos' `.htaccess`/`.env` handling, and the `api/swagger/openapi.json` generated in a prior session.

---

## Findings summary

| # | Severity | Title | File(s) |
|---|---|---|---|
| 1 | 🔴 Critical | `utbn-web/.git/` is fully web-accessible — verified live | `utbn-web/` (missing root `.htaccess`) |
| 2 | 🟠 High | Six endpoints trust `REMOTE_ADDR` alone, no token backstop | `debug_env.php`, `gemini_list_models.php`, `*_refresh_worker.php`, `phase3_grade_worker.php`, `recalc_rewards.php` |
| 3 | 🟠 High | Judge0 execution limits accepted from client, unclamped | `api/judge0_run.php` |
| 4 | 🟡 Medium | AI service has zero application-layer auth on all 23 endpoints | `ai-service/app.py` |
| 5 | 🟡 Medium | Swagger UI + OpenAPI spec publicly reachable, no auth | `api/swagger/` |
| 6 | 🟡 Medium | `recalc_rewards.php`: any logged-in role (not admin) can trigger a platform-wide economic recalc; no CSRF | `api/recalc_rewards.php` |
| 7 | 🟡 Medium | Auto-generated OpenAPI security annotations are unreliable both ways | `api/swagger/openapi.json`, `tools/generate_openapi.php` |
| 8 | 🟢 Low | One raw string-interpolated `UPDATE` instead of a prepared statement | `api/quiz_submit.php:86` |
| 9 | 🟢 Low | `utbn-web/uploads/.htaccess` missing the corrected module-name block | `utbn-web/uploads/.htaccess` |
| 10 | 🟢 Low | Student-submitted code can embed real 3rd-party keys (correctly not web-served) | `uploads/phase2/**/unzipped/` |

---

## 🔴 Critical

### 1. `utbn-web/.git/` is fully web-accessible

**Evidence (live, verified against this environment's running server):**

```
$ curl -s -o /dev/null -w "%{http_code}\n" http://localhost/utbn-web/.git/HEAD
200
$ curl -s http://localhost/utbn-web/.git/HEAD
ref: refs/heads/admin-cms
$ curl -s http://localhost/utbn-web/.git/config
[remote "origin"]
	url = https://code.mzn.dev/competition2026/ammanarab/utbn/utbn-web.git
$ curl -s -o /dev/null -w "%{http_code}\n" http://localhost/utbn-web/.git/logs/HEAD
200
$ curl -s -o /dev/null -w "%{http_code}\n" http://localhost/utbn-backend/.git/HEAD
403   # <-- utbn-backend correctly blocks this; utbn-web does not
```

**Root cause**: `utbn-backend/.htaccess` (repo root) explicitly blocks dotfiles and any `.git` path segment via `RewriteCond %{REQUEST_URI} (^|/)\.git(/|$)`. **`utbn-web` has no root `.htaccess` at all** — confirmed absent (`find utbn-web -maxdepth 1 -iname .htaccess` returns nothing).

**Impact**: The entire `.git` directory — objects, refs, reflog, config — is downloadable by anyone (standard tooling like `git-dumper` reconstructs the full working tree and history from exactly this exposure). This matters concretely here because:
- `git log` in this repo shows `chore: remove old DB dump files from Git tracking` — removing a file from tracking does **not** purge it from history. If those dumps (which contain `password_hash` values and other user PII, per `db/utbn_db (*).sql`) were ever committed before that removal, they are still fully retrievable from the exposed history.
- The leaked `.git/config` discloses the private internal Git hosting URL (`code.mzn.dev/competition2026/ammanarab/utbn/utbn-web.git`), which is itself sensitive infrastructure information.

**Minimal fix**: Add a root `.htaccess` to `utbn-web/` identical in intent to `utbn-backend/.htaccess`'s dotfile/`.git` blocking rules (the `<FilesMatch "^\.">` block and the `mod_rewrite` `.git` path rule). Do **not** copy the `\.(sql|env)$` block verbatim since `utbn-web` doesn't need it, but the dotfile + `.git` rules apply identically. Separately, treat the git history itself as compromised: rotate any credential that was ever committed, and consider whether the removed DB dumps require a history rewrite (`git filter-repo`) plus a forced re-clone by every developer — a decision for the team, not something to do unilaterally.

---

## 🟠 High

### 2. Six endpoints trust `REMOTE_ADDR` alone, with no secondary authentication

**Evidence** — identical pattern, confirmed in all six files:

```php
$remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remoteAddr, ['127.0.0.1', '::1'], true)) {
  http_response_code(403);
  echo json_encode(["ok" => false, "error" => "FORBIDDEN_NON_LOCAL"], JSON_UNESCAPED_UNICODE);
  exit;
}
```

Found in: `api/debug_env.php:8-13`, `api/gemini_list_models.php:7-12`, `api/student_refresh_worker.php:38-43`, `api/company_refresh_worker.php` (same lines), `api/phase3_grade_worker.php` (same lines), `api/recalc_rewards.php:13-16` (this one also has `require_login()` above it — see Finding 6).

**Impact**: `REMOTE_ADDR` reflects the **TCP peer address as PHP's process sees it**. The moment this application is deployed behind *any* reverse proxy, load balancer, or CDN (the standard production topology — nginx-in-front-of-Apache, a cloud load balancer, etc.) without the proxy itself re-checking the real client IP, PHP sees the proxy's own loopback/internal address for every request, and this check passes for **every external visitor**. This is not a hypothetical edge case; it is the default outcome of the single most common production deployment pattern. Impact per endpoint if bypassed:
- `gemini_list_models.php` — burns the shared Gemini API quota/cost on demand, for anyone.
- `student_refresh_worker.php` / `company_refresh_worker.php` / `phase3_grade_worker.php` — trigger bulk AI-recompute jobs (cost + potential DoS on Ollama/Gemini) on demand.
- `debug_env.php` — discloses whether `GEMINI_API_KEY` is configured and the configured model name.
- `recalc_rewards.php` — see Finding 6.

**Minimal fix**: Add a shared-secret header check (e.g., `X-Internal-Token: <value from .env, compared with hash_equals()>`) to each of these six files, checked in addition to (not instead of) the existing IP check. This costs one `if` block per file and requires no architectural change. Longer-term: these are cron/ops endpoints and belong on a separate internal-only vhost/port that a reverse proxy never forwards to at all.

### 3. Judge0 execution resource limits accepted from the client, unclamped

**Evidence** (`api/judge0_run.php:20-24`):
```php
$source_code = (string)($in["source_code"] ?? "");
$stdin       = (string)($in["stdin"] ?? "");
$language_id = (int)($in["language_id"] ?? 71);
$cpu_time    = (float)($in["cpu_time_limit"] ?? 2);
$mem_limit   = (int)($in["memory_limit"] ?? 128000); // KB
```
`$cpu_time` and `$mem_limit` are cast to numeric types but never clamped to a maximum before being forwarded to Judge0's submission API (line 43-44). The endpoint does correctly require `require_login()` + `csrf_verify_request()` (a prior audit fix, confirmed present) — this is not an anonymous-access issue, it's a resource-exhaustion issue from any authenticated account.

**Impact**: Any logged-in student can submit `cpu_time_limit: 999` / `memory_limit: 999999999` (or repeatedly submit at the max) to degrade or exhaust the Judge0 worker. This compounds with the already-disclosed finding in `security-overview.md` that Judge0's own native token auth is not enabled in this deployment — there is no second layer catching an abusive value here.

**Minimal fix**: Clamp both values server-side before building `$payload`, e.g.:
```php
$cpu_time  = min(max($cpu_time, 0.5), 5);       // seconds
$mem_limit = min(max($mem_limit, 16000), 256000); // KB
```

---

## 🟡 Medium

### 4. AI service has zero application-layer authentication

**Evidence**: `ai-service/app.py` defines 23 routes (`@app.get`/`@app.post`); none use a FastAPI `Depends(...)` security dependency, an API-key header check, or any bearer-token validation — confirmed by grep across the whole file for `Depends|APIKeyHeader|HTTPBearer|Authorization` (only two unrelated doc-comment hits). The only protection is `uvicorn.run(app, host="127.0.0.1", port=5006)` at the bottom of the file — a **network-layer**, not application-layer, control.

**Impact**: If this service is ever started with a different `--host`, containerized with a port mapping to `0.0.0.0`, or placed behind any reverse proxy for convenience, every capability becomes fully open with no second line of defense: arbitrary Ollama-backed generation/grading calls (cost), an open LLM proxy via `/mentor/chat`, and the ability to directly call `/phase3/match` or `/phase3/grade_task` with fabricated data bypassing the PHP layer's ownership checks entirely, since the AI service itself never re-verifies who the caller claims to be.

**Minimal fix**: Add one shared-secret header check as FastAPI middleware (a few lines — compare `request.headers.get("X-Internal-Token")` against an env var, `HTTPException(401)` on mismatch), applied globally. This is cheap, purely additive, and turns a single-layer network control into defense-in-depth without touching any endpoint's business logic.

### 5. Swagger UI and OpenAPI spec are publicly reachable with no authentication

**Evidence**: `curl -s -o /dev/null -w "%{http_code}\n" http://localhost/utbn-backend/api/swagger/` → `200`; same for `.../openapi.json`. No session/role check exists anywhere in `api/swagger/index.html` or in front of the static `openapi.json` file (confirmed by grep for `session|SESSION|require_admin|auth` in that directory — zero matches).

**Impact**: Anyone can browse the complete internal API surface — every endpoint path, parameter name, request-body shape, and which ones are admin-only/CSRF-protected — without logging in. This is reconnaissance information, not a direct exploit, but it materially shortens the work needed to attack the six endpoints in Finding 2 and anything else undocumented elsewhere.

**Minimal fix**: Gate `api/swagger/` behind the same admin-session check used by `dashboard.php` (a two-line include at the top of `index.html`'s serving path — or, simplest of all, a `.htaccess` `Require` rule scoping it to trusted IPs/basic-auth for any non-local deployment), before this is ever deployed outside local development.

### 6. `recalc_rewards.php`: role and CSRF gap on a platform-wide economic action

**Evidence** (`api/recalc_rewards.php:1-16`):
```php
require __DIR__ . "/db.php";
require_login();        // any authenticated role — student, company, or admin
...
$ip = $_SERVER["REMOTE_ADDR"] ?? "";
if (!in_array($ip, ["127.0.0.1", "::1"])) {
  json_out(["error" => "FORBIDDEN"], 403);
}
```
No `require_admin.php`, no `csrf_verify_request()`, and no HTTP-method restriction — the endpoint runs its bulk `UPDATE trainings SET coin_reward=...` logic (looping every training row) on any request regardless of method.

**Impact**: Bounded today by the local-only IP check (see Finding 2's caveat about that check's fragility). If reached, though, this lets **any** logged-in user — not just admins — trigger a full platform-wide recalculation of every course's coin economics, with no CSRF protection on what is unambiguously a state-changing action.

**Minimal fix**: Replace `require_login()` with `require_once __DIR__ . "/require_admin.php";`, add `require_once __DIR__ . "/csrf.php"; csrf_verify_request();`, and add an explicit `if ($_SERVER["REQUEST_METHOD"] !== "POST") { ... 405 ... }` guard — matching the pattern already used consistently by every `admin_*.php` endpoint in this codebase.

### 7. Auto-generated OpenAPI security annotations are unreliable in both directions

This is a direct answer to the requested "review Swagger/OpenAPI security definitions" — the spec at `api/swagger/openapi.json` (built by `tools/generate_openapi.php`'s static-analysis heuristics) should **not** be trusted as an authoritative source of truth for auth requirements. Two concrete, verified examples:

- **False positive**: `login.php` is documented with `"security": [{"sessionCookie": []}]`, implying a session is required to call it. In reality, `login.php` checks `$_SESSION["user_id"]` only to short-circuit an *already-logged-in* visitor — the endpoint is the login form's own target and must be callable with no session at all. The generator's regex (`SESSION\["user_id"\]` present anywhere in the file ⇒ "login required") can't distinguish this usage from an actual gate.
- **False negative**: `recalc_rewards.php` (Finding 6) is documented with no `security` block at all — the generator only recognizes `require_admin.php`/`require_student.php`/`require_partner.php` filenames or an inline `$_SESSION["role"] !== "..."` check as auth signals, and misses `require_login()` (a cross-file function call whose actual session check lives inside `db.php`, invisible to a per-file text scan).

**Impact**: Anyone using the generated docs to reason about what's protected — including a future engineer or an auditor — could draw exactly the wrong conclusion in either direction.

**Minimal fix**: Add a prominent disclaimer to the spec's `info.description` (and to the Swagger UI page itself) stating that security annotations are heuristically inferred and must be verified against source before being relied on, until/unless the generator is extended to resolve auth through called functions (out of scope for a documentation-only tool). No code logic needs to change — this is a one-line addition to `tools/generate_openapi.php`'s `info.description` string.

---

## 🟢 Low

### 8. One raw string-interpolated query instead of a prepared statement

**Evidence** (`api/quiz_submit.php:86`):
```php
$conn->query("UPDATE student_profiles SET coins_total = coins_total + $coin_reward WHERE user_id = $user_id");
```
**Not currently exploitable**: both `$coin_reward` (line 27: `(int)$quiz["coin_reward"]`) and `$user_id` (line 9: `(int)$_SESSION["user_id"]`) are explicitly `(int)`-cast before this line runs, which fully prevents SQL-syntax injection regardless of value. This is a style/defense-in-depth inconsistency, not a live vulnerability — flagged because it's fragile: a future refactor that removes or bypasses either cast (e.g., a new code path that sets `$coin_reward` from a different source) would silently reopen SQL injection with no other warning sign.

**Minimal fix**: `$stmt = $conn->prepare("UPDATE student_profiles SET coins_total = coins_total + ? WHERE user_id = ?"); $stmt->bind_param("ii", $coin_reward, $user_id); $stmt->execute();` — matches the prepared-statement convention already used on every other line in this same file.

### 9. `utbn-web/uploads/.htaccess` missing the corrected module-name block

**Evidence**: `utbn-backend/uploads/.htaccess` contains a documented fix (its own comment explains it): the original `<IfModule mod_php.c>`/`mod_php7.c`/`mod_php8.c` names never match this server's actual loaded module (`php_module`, confirmed via `httpd -M` per that file's comment), so a correctly-named `<IfModule php_module>{ php_flag engine off }` block was added as genuine defense-in-depth. **`utbn-web/uploads/.htaccess` was never given the same fix** — it still only has the three non-matching module names.

**Impact**: Minimal in practice — the primary control in both files is the `<FilesMatch "\.(php|...)$">` `Require all denied` rule, which works independently of the `php_flag engine off` directive and is present and correctly configured in both files (verified in Finding 1's neighboring investigation). This is a consistency/defense-in-depth gap, not an active hole.

**Minimal fix**: Copy the `<IfModule php_module>{ php_flag engine off }` block from `utbn-backend/uploads/.htaccess` into `utbn-web/uploads/.htaccess`.

### 10. Student-submitted project code can embed real third-party API keys

**Evidence**: A Phase 2 submission extracted under `uploads/phase2/user_2/sub_.../unzipped/api/youtube_search.php` contains a hardcoded, apparently-real Google API key (`AIza…REDACTED`) — this is the *student's own* key embedded in their submitted code, not a platform secret. **Verified not web-exposed**: `curl -s -o /dev/null -w "%{http_code}\n" http://localhost/utbn-backend/uploads/phase2/user_2/sub_20260224_191835_4c8365/unzipped/api/youtube_search.php` → `403` (correctly blocked by `uploads/.htaccess`'s script-extension deny rule).

**Impact**: None today — direct access is blocked, confirmed live. Noted because these extracted submissions are retained long-term under `uploads/`, and if any future feature displays submission source code to companies/reviewers (a code-review UI, an evidence viewer showing file contents) without stripping embedded secrets, a real third-party credential would be disclosed to a party other than the student who owns it.

**Minimal fix**: None required now. If a code-display feature is ever built on top of stored submissions, route file contents through a secret-scanning/redaction pass first (the same spirit as the existing `lib/evidence_redaction.php`, which currently redacts absolute paths but not embedded credentials).

---

## What was checked and found clean (no new finding)

- **SQL injection**: swept `api/*.php` for direct variable interpolation into `->query()` calls (5 matches beyond Finding 8, all in `SHOW TABLES`/`SHOW COLUMNS` internal-metadata queries using `real_escape_string()` on non-attacker-influenced identifiers — acceptable, since MySQL doesn't support parameterized identifiers). Everywhere else: consistent prepared-statement usage, matching `security-overview.md`'s existing claim.
- **XSS**: spot-checked `student_chat.php`'s message-rendering path (highest-risk: renders other users' free-text chat messages) — `esc()` is applied consistently to every user-controlled field before `innerHTML` insertion.
- **IDOR**: spot-checked `api/attachments/list.php` (backs `view_attachment.php`, a file-viewer endpoint) — correctly scoped with `WHERE user_id=?`; a user cannot enumerate another user's attachments by ID.
- **CORS**: no `Access-Control-Allow-Origin` header is set anywhere in the codebase (confirmed by grep); `login.php`/`signup.php` explicitly rely on this absence as a login-CSRF control (documented in their own comments) — correct and intentional.
- **Webhook HMAC**: `api/phase3/github_webhook.php` calls `qoyne_github_verify_webhook_signature()` and rejects with 401 before processing any payload — correct, though the feature remains unconfigured/dormant per existing docs.
- **Judge0 auth on the PHP side**: `judge0_run.php` requires login + CSRF (a documented prior fix) — confirmed still present. Judge0's own native token auth being disabled is a pre-existing disclosed finding, not new.
- **Admin frontend gating**: `dashboard.php` redirects non-admins (`$_SESSION["role"] !== "admin"` ⇒ redirect to `company.php`), and every `admin_*.php` backend endpoint requires `api/require_admin.php` (401 if not logged in, 403 if role isn't `admin`) plus `csrf_verify_request()` on writes — consistent, no gap found beyond Finding 6 (which isn't an `admin_*.php` file).
- **Secrets/.env**: `.env` is blocked at the web layer by `utbn-backend/.htaccess`'s `\.(sql|env)$` `FilesMatch` rule (this also covers the historical `db/*.sql` dump files sitting on disk) — not independently re-verified live in this pass (Finding 1 already demonstrates the analogous rule is absent in `utbn-web`, which was the actual gap).

## Out of scope / not independently re-tested this pass

Per `security-overview.md`'s own "Untested Areas": full authenticated fuzzing of every `admin_*.php` endpoint, distributed (multi-IP) rate-limit bypass, and adversarial/malformed-input behavior of the AI service beyond the specific checks above were not re-exercised here — this audit is source review plus targeted live verification, not a penetration test.

## Related documents

- [Security Overview](security-overview.md) — baseline controls and previously-disclosed findings
- [AI Architecture](../architecture/ai-architecture.md)
- [Audit: AI Service + Frontend Architecture](../architecture/audit-ai-and-frontend.md)
