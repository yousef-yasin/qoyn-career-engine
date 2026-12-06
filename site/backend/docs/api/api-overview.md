# API Overview

This document expands on the root README's [API Architecture](../../README.md#api-architecture) with the conventions every endpoint in this repository follows.

## Shape of an endpoint

There is no router or framework — each file under `api/` is directly reachable at its own path (e.g. `api/login.php` → `POST /utbn-backend/api/login.php`). A typical protected, state-changing endpoint follows this shape:

```php
require_once __DIR__ . "/db.php";          // connection + session bootstrap
require_once __DIR__ . "/require_student.php"; // or require_partner.php / require_admin.php
require_once __DIR__ . "/csrf.php";
csrf_verify_request();

// ... read $_POST / json body ...
// ... scope every query to the authenticated user's own ID ...
// ... respond with json_encode(["ok" => true/false, ...])
```

Read-only endpoints typically skip CSRF verification (nothing state-changing to protect) but still enforce the same login/role guard.

## Response convention

Every endpoint returns JSON in an `{ "ok": bool, ... }` shape:

```json
{ "ok": true, "data": { "...": "..." } }
{ "ok": false, "error": "NOT_LOGGED_IN" }
```

Error codes are short, uppercase, machine-readable strings (`NOT_LOGGED_IN`, `INVALID_PROJECT_ID`, `NOT_TEAM_MEMBER`, `PROJECT_NOT_FOUND`, `AI_SERVICE_UNREACHABLE`, `AI_GENERATION_FAILED`, and similar) — the frontend matches on these rather than parsing human-readable messages.

## Endpoint groups

See the root README's [API Architecture](../../README.md#api-architecture) table for the full group breakdown. The groups exist for organization only — there is no shared base-controller class or middleware chain; each file wires up its own guards, which is why the [Development](../../README.md#development) guidelines emphasize copying the existing guard pattern exactly rather than assuming it's inherited from somewhere.

## Authentication model recap

- One login endpoint, `login.php`, for all three roles — the caller passes `"type"` (`student`/`partner`/`admin`) explicitly; it defaults to `student`.
- Session-based, not token-based — the browser's session cookie is the credential; CSRF tokens protect state-changing requests on top of that.
- See [Authentication & Authorization](../../README.md#authentication--authorization) for the full model.

## Where the frontend's own local API fits in

`utbn-web` ships a small number of its own endpoints (`api/phase3_level2/*.php`, `api/qoyne_chat.php`) that follow the same conventions (guards, CSRF, `{ok, ...}` responses) but live in the frontend repository rather than here, because they're specific to that frontend's Level 2 challenge UI and chat widget rather than shared platform data access. They still read/write the same MySQL tables documented in this repository's [Database Architecture](../../README.md#database-architecture).

## Related documents

- [Root README — API Architecture](../../README.md#api-architecture)
- [Authentication & Authorization](../../README.md#authentication--authorization)
- [Security Overview](../security/security-overview.md)
