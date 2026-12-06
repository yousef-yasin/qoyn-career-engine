# System Architecture

This document expands on the [root README's System Architecture section](../../README.md#system-architecture) with the reasoning behind each boundary, not just the diagram.

## Process topology

UTBN is not a single application process — it is four independently-running things that must all be up for the full feature set to work:

| Process | Technology | Started by | Reachable at |
|---|---|---|---|
| Web server | Apache + PHP 8 (`api/*.php`, `utbn-web/*.php`) | XAMPP / Apache | HTTP, standard web root |
| AI service | Python 3.10, FastAPI (`ai-service/app.py`) | `uvicorn` (manually / process manager) | `AI_SERVICE_URL`, loopback by default |
| Ollama | Self-hosted LLM runtime, `llama3.2:3b` | Ollama's own service | Loopback, called only by the AI service |
| Judge0 (optional) | Docker Compose stack (server, worker, Postgres, Redis) | `docker compose up`, outside this repo | `http://localhost:2358` |

None of these processes share memory or a filesystem namespace with each other except through the database and the uploads directory — every cross-process interaction is an explicit HTTP call.

## Why the frontend directly includes backend files

`utbn-web` pages call the backend two different ways:

1. **HTTP, for data** — `fetch(API_BASE + "/...")`, exactly like any external client of this API would.
2. **PHP `require_once`, for session/DB bootstrap** — several pages pull in `utbn-backend/api/session_bootstrap.php` and `db.php` directly, because both repositories are designed to be deployed as sibling directories under one web root (a single PHP install, one shared session store).

This is a deliberate deployment coupling, not an accident: it lets `utbn-web` reuse the backend's session/cookie configuration exactly rather than reimplementing it, at the cost of requiring both repositories to be present on the same host. It is documented explicitly (rather than silently assumed) so that anyone attempting to deploy `utbn-web` standalone understands why it will not fully function without `utbn-backend` present as a sibling.

## Why the AI service is a separate process instead of a PHP library

- **Language fit**: scikit-learn, spaCy, Sentence-Transformers, ChromaDB, and the Ollama client libraries are Python-native; there is no equivalent PHP ecosystem for these.
- **Isolation**: a slow or crashing AI request (an Ollama generation can legitimately take minutes) does not block or crash the PHP web server's request-handling threads.
- **Independent scaling/restart**: the AI service can be restarted, redeployed, or moved to different hardware without touching the PHP application.

The tradeoff, made explicit rather than hidden: if the AI service is down, every AI-dependent feature (profile analysis, Phase 2/3 generation and grading, matching, mentor chat) fails closed with an error — there is no PHP-side fallback implementation of any AI capability.

## Data ownership boundaries

| Data | Owned by | Never written by |
|---|---|---|
| User accounts, sessions, CSRF tokens | PHP API | AI service |
| Career-path content, submissions, grades, reports | MySQL, written only through PHP API endpoints | Frontend (`utbn-web` never writes directly to MySQL) |
| Trained models (`*.joblib`), vector store (`chroma_db/`) | AI service | PHP API |
| Uploaded files (CVs, ZIPs, avatars) | Filesystem under `uploads/`, path recorded in MySQL by the PHP API | AI service (reads only, via a path it's given) |

The AI service is intentionally **stateless with respect to the platform's system of record** — it receives data, computes, and returns a result; the PHP API is the only thing that persists application state to MySQL.

## Related documents

- [AI Architecture](ai-architecture.md)
- [Phase 3 Architecture](phase3-architecture.md)
- [Security Overview](../security/security-overview.md)
