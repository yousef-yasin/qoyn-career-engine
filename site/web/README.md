<div align="center">

# UTBN
### University-to-Business Network

**AI-Powered Career Readiness & Real-World Project Simulation Platform — Frontend**

![PHP](https://img.shields.io/badge/PHP-8-777BB4?logo=php&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-ES2017%2B-F7DF1E?logo=javascript&logoColor=black)
![HTML5](https://img.shields.io/badge/HTML5-E34F26?logo=html5&logoColor=white)
![CSS3](https://img.shields.io/badge/CSS3-1572B6?logo=css3&logoColor=white)
![No Framework](https://img.shields.io/badge/Framework-None%20(vanilla)-lightgrey)

</div>

UTBN takes a student from an AI-analyzed profile through structured learning, an individually AI-generated coding project, and a **company-run capstone team simulation** — with AI-assisted matching, evidence-based grading, and a human company review at the end. `utbn-web` is the interface every student and company uses to do that: it renders the platform's screens and talks to the [`utbn-backend`](#related-repository) API, which owns all logic, data, and AI.

---

## Table of Contents

[Overview](#overview) · [Why UTBN Exists](#why-utbn-exists) · [Platform at a Glance](#platform-at-a-glance) · [Key Capabilities](#key-capabilities) · [Student Experience](#student-experience) · [Company Experience](#company-experience) · [Phase 1 · 2 · 3](#phase-1--2--3-from-the-frontends-perspective) · [Frontend Architecture](#frontend-architecture) · [System Interaction](#system-interaction) · [Technologies](#technologies) · [Repository Structure](#repository-structure) · [API Integration](#api-integration) · [Security](#security) · [Internationalization](#internationalization) · [Setup](#setup) · [Configuration](#configuration) · [Screenshots](#screenshots) · [Development](#development) · [Related Repository](#related-repository)

---

## Overview

This repository is the **presentation layer** of UTBN. It contains every page a student, company (partner), or admin sees: profile building, career-path discovery, video-based learning, project submission, and the full Phase 3 capstone workspace. It holds no business logic, no AI logic, and no direct database access of its own beyond two small local endpoints — everything dynamic is fetched from `utbn-backend` over a JSON API.

## Why UTBN Exists

Most students finish a degree with a transcript, not evidence of what they can actually build. Most companies evaluate junior candidates on interviews and take-home tests that don't resemble real teamwork. UTBN closes that gap by turning career readiness into a **pipeline with evidence at every stage**: an AI-analyzed profile, a real learning trail, an individually graded project, and a company-defined capstone worked in an AI-matched team — all captured, not just claimed.

## Platform at a Glance

| Area | Entry point | Audience | What happens there |
|---|---|---|---|
| Student | `index.php`, `student-dashboard.php`, `dashboard.php` | Students | Profile, AI analysis, learning, projects, Phase 3 tasks |
| Company | `company_dashboard.php`, `company_phase1/2/3.php` | Companies (partners) | Opportunities, capstone authoring, submission review, analytics |
| Admin | Backed by `api/admin_*.php` | Platform admins | Learning path publishing, platform/student statistics |

A single shared `login.php` authenticates all three roles — the account's role (stored server-side) determines which dashboard it lands on.

## Key Capabilities

- **AI profile builder** — majors, skills, projects, experience, courses, certificates, with an Analyze / Re-analyze action.
- **Career path discovery** — AI-recommended, student-selectable learning paths.
- **Video-based learning** — playlists, per-video quizzes, watch-progress tracking, and a coin/reward system.
- **Phase 2: individual AI-generated project** — a project brief generated for the student's path, submitted as a ZIP, graded by evidence (not opinion).
- **Phase 3: company-run capstone simulation** — a company-authored project, broken into roles and tasks by AI, matched to a real team, submitted, graded, and reviewed by the company.
- **Level 2 individual verification** — a personalized, AI-generated challenge that probes individual understanding of the team's own delivered project.
- **In-app company↔student chat**, **portfolio & certificates**, **job simulator** (CV upload + AI readiness analysis), **bilingual UI** (English/Arabic).

## Student Experience

```mermaid
flowchart LR
    A["Sign up / Log in"] --> B["Build AI Profile\nmajor, skills, projects, experience"]
    B --> C["Run AI Analysis\nindex.php -> backend AI pipeline"]
    C --> D["Career Path\nexplore.php / plan.php"]
    D --> E["Learning Content\nplaylists, videos, quizzes"]
    E --> F["Phase 2\nAI-generated project, AI grading"]
    F --> G["Phase 3\ncompany-assigned task, optional Level 2"]
    G --> H["Submission & Grading Feedback"]
    H --> I["Portfolio / Certificate"]
```

Each stage is reachable only once the previous one produces the server-side state it depends on — e.g. Phase 3 task pages require a real `phase3_task_assignments` row created by the backend's matching step, not by navigating there directly.

## Company Experience

```mermaid
flowchart LR
    A["Post an Opportunity"] --> B["Commit to a Capstone Project"]
    B --> C["Run AI Architect\nroles, tasks, requirements"]
    C --> D["Approve Project"]
    D --> E["Run AI Matching\nteams formed"]
    E --> F["Review Submissions\n+ AI grading evidence"]
    F --> G["Score, Rate, Decide"]
    G --> H["Finalize & Generate Report"]
```

Every one of these actions is a real backend call the company triggers from `company_phase1.php` / `company_phase2.php` / `company_phase3.php` — the frontend renders state and forwards the click; the AI generation, matching, and grading happen in `utbn-backend`.

## Phase 1 · 2 · 3 (from the frontend's perspective)

| Phase | Pages | Frontend's job |
|---|---|---|
| **Phase 1** — Profile & career fit | `index.php`, `student_profile.php`, `student_career_fit.php`, `student_ai_results.php` | Collect profile data, trigger analysis, render AI results |
| **Phase 2** — Individual AI project | `my_project.php`, `upload.php`, `job_simulator.php` | Show the generated brief, upload a ZIP with CSRF protection, show the grade |
| **Phase 3** — Capstone simulation | `phase3_level2.php`, `my_capstone.php`, `my_phase3_results.php`, `student_opportunities.php` | Show the assigned task, accept submissions, run the optional Level 2 challenge, show company review outcomes |

The frontend never computes a score, assigns a team, or generates a task — it only renders what `utbn-backend` decides. Full technical depth on all three phases lives in `utbn-backend`'s README and `docs/`.

## Frontend Architecture

- **Pages** are plain PHP files rendered server-side (session/role guard, any needed initial query) and then hydrated by client-side `fetch()` calls. No templating engine, no framework — each page is a self-contained document, typically with an inline `<style>` and `<script>` block.
- **Shared includes**: `includes/auth.php` (session cookie hardening + `require_login_page()` / `require_role_page()` guards) and `includes/header.php` (shared header markup, opt-in — some pages, like `index.php`, are fully self-contained).
- **Direct backend coupling**: several pages `require_once __DIR__ . "/../utbn-backend/api/session_bootstrap.php"` and `.../db.php` directly, in addition to calling the backend over HTTP. `utbn-web` and `utbn-backend` must sit as **sibling directories** on the same host — this is not a fully decoupled frontend.
- **CSS/JS generations**: a legacy `css/`/`js/` pair (older pages) coexists with the current `assets/css/`/`assets/js/` (per-feature modules — `company.js`, `job_simulator.js`, `judge0_runner.js`, `qoyne-chat.js`, `portfolio-render.js`, `settings.js`, `i18n.js`, and more).
- **i18n**: `assets/js/i18n.js` + `assets/js/lang.js` read `localStorage.getItem("lang")` and populate `data-i18n`-tagged elements from `assets/locales/en.json` / `ar.json`.
- **Local API subtree**: `api/phase3_level2/*` and `api/qoyne_chat.php` are frontend-owned endpoints for functionality specific to this repository (the Level 2 challenge flow's HTTP-facing layer), rather than the shared backend.

## System Interaction

```mermaid
flowchart TB
    Browser["Browser"] -->|"renders"| Page["utbn-web PHP page"]
    Page -->|"fetch(), credentials: include\nX-CSRF-Token on writes"| API["utbn-backend/api/*.php"]
    Page -.->|"PHP require_once\n(sibling directory)"| Boot["utbn-backend/api/session_bootstrap.php, db.php"]
    API --> DB[("MySQL")]
    API --> AI["AI Service (Python)"]
```

## Technologies

| Layer | Technology | Notes |
|---|---|---|
| Server-side rendering | PHP 8 | No framework |
| Client-side scripting | Vanilla JavaScript | `async`/`await`, `fetch` — no build step |
| Styling | Hand-written CSS | No preprocessor, no CSS framework |
| Data exchange | JSON over `fetch()` | A few legacy endpoints use `x-www-form-urlencoded` |
| i18n | Custom JSON dictionary + `data-i18n` | English / Arabic |
| Dependency management | None | No `package.json`, no `composer.json` — everything is hand-authored |

## Repository Structure

```
utbn-web/
├── index.php                  # Student home / AI profile hub
├── login.php, login.html      # Shared login for student/partner/admin
├── signup.php, signup.html
├── dashboard.php, student-dashboard.php
├── student_profile.php, student_career_fit.php, student_ai_results.php
├── explore.php, plan.php, course.php, courses.php, quiz.php
├── playlist.php, student_playlist.php, student_watch.php, video.php
├── my_project.php, upload.php, job_simulator.php, job_simulator_report.php
├── phase3_level2.php, my_capstone.php, my_phase3_results.php, student_opportunities.php
├── student_chat.php, portfolio_public.php, certificates.php, certificate_view.php
├── settings.php, upload_experience.php, upload_plan.php, view_attachment.php
├── company_dashboard.php, company_analytics.php, company_chat.php
├── company_phase1.php, company_phase2.php, company_phase3.php
├── company_results.php, company_student_profile.php, company_student_submission.php
├── company_video_viewers.php, partner_playlist.php, partner_video.php, partner_course_videos.php
├── includes/
│   ├── auth.php                # Session cookie hardening + role guards
│   └── header.php               # Shared header (opt-in)
├── api/                        # Frontend-local endpoints
│   ├── phase3_level2/           # generate.php, get_my_challenge.php, submit.php, _boot.php
│   └── qoyne_chat.php
├── assets/
│   ├── js/                      # Current JS modules (per-feature)
│   ├── css/                     # Current stylesheets
│   ├── locales/                 # en.json, ar.json
│   └── *.png                    # Category/brand icons used in the UI
├── docs/                        # Documentation assets (see Screenshots)
├── css/, js/                    # Legacy stylesheets/scripts (older pages)
└── uploads/                     # Runtime-written user uploads
```

## API Integration

All dynamic data comes from `utbn-backend`, reached at a fixed relative base path:

```js
const API_BASE = "/utbn-backend/api";
```

This assumes both repositories are deployed as sibling folders under the same web root — also required by the direct PHP includes described above.

```js
async function apiGet(f)                 // GET  API_BASE/f, credentials: "include"
async function apiPostJson(f, body)      // POST JSON, credentials: "include", X-CSRF-Token header
async function apiPostForm(f, obj)       // POST x-www-form-urlencoded, same CSRF header
```

- Every request sends `credentials: "include"` so the session cookie is attached.
- Every write attaches `X-CSRF-Token` from `localStorage.getItem("csrf_token")`.
- File uploads (ZIP submissions, CVs, avatars) use `multipart/form-data` and pass the CSRF token as a `csrf_token` form field instead of a header.
- Responses follow an `{ ok: true/false, ... }` convention; pages fail closed and log to console on malformed JSON rather than throwing.

## Security

| Mechanism | Status |
|---|---|
| CSRF token on every write (`X-CSRF-Token` / `csrf_token` field) | 🟢 Implemented |
| Hardened session cookies (`HttpOnly`, `SameSite=Lax`, secure-when-HTTPS) | 🟢 Implemented |
| Page-level login/role redirection before render | 🟢 Implemented |
| No client-side trust of scores or grading outcomes | 🟢 Implemented (by design — scores are never computed client-side) |
| Input sanitization, authorization decisions, file validation | 🔵 Backend responsibility — see `utbn-backend`'s Security Architecture |

This repository does not implement authentication, authorization, or file-safety logic itself — those live in `utbn-backend` and are documented there in full, including known findings and hardening status.

## Internationalization

- Two supported languages: English (`assets/locales/en.json`) and Arabic (`assets/locales/ar.json`).
- Active language is read from `localStorage.getItem("lang")` (`"en"`/`"ar"`).
- Elements are tagged with `data-i18n="key"`; `assets/js/i18n.js` / `lang.js` populate them from the active dictionary. Many pages also define a local `t(key)` helper for inline use.

## Setup

**Prerequisites**
- A local PHP 8 web server (developed against XAMPP on Windows).
- `utbn-backend` checked out as a **sibling directory**, fully configured (database + `.env` — see that repository's README).

**Steps**

```
htdocs/
├── utbn-web/
└── utbn-backend/
```

1. Place both repositories side by side as above.
2. Start Apache and MySQL.
3. Make sure `utbn-backend` is already configured (database imported, `.env` present) — `utbn-web` cannot authenticate or load any dynamic data without it.
4. Open `http://localhost/utbn-web/index.php` (or `login.html` to sign in first).

No build step, no `npm install`, no `composer install` — everything is served directly by Apache/PHP.

## Configuration

`utbn-web` holds no secrets and no `.env` of its own. The only frontend-relevant configuration points:

- `API_BASE` (`"/utbn-backend/api"`, hard-coded per page) — must match wherever the backend is actually mounted.
- `uploads/` — a runtime-writable directory for this frontend's own local endpoints.
- Browser `localStorage` keys used at runtime: `csrf_token` and `lang`.

## Screenshots

### Phase 3 — Student Capstone Workspace

![Phase 3 capstone workspace](docs/capstone-task-reference.png)

The student's Phase 3 view of a company-authored capstone: the AI-generated project package (business context, functional/non-functional requirements, data model, API specification, UI flows, testing strategy), team and role context, and the individual task the student was assigned — matching the data the backend's AI Architect and Matching pipelines actually produce (see `utbn-backend`'s Phase 3 documentation).

No other screenshots are currently checked into this repository. `assets/` otherwise contains only UI icon/brand assets (category icons, company logos) used inline in the interface.

## Development

- Match the existing per-page structure: server-side guard/query logic, HTML, inline `<style>`, inline `<script>`. Don't introduce a templating layer or bundler for a single page.
- Reuse `assets/js/i18n.js` + `data-i18n` for new user-facing text; add both an `en` and `ar` entry to `assets/locales/*.json`.
- Route new AJAX calls through the existing `apiGet` / `apiPostJson` / `apiPostForm` pattern so CSRF headers and `credentials: "include"` stay consistent.
- Prefer `assets/js/` and `assets/css/` for new work — the top-level `css/`/`js/` directories are legacy.
- Never hardcode secrets or credentials here — none belong in this repository.
- Keep local checkouts of `utbn-web` and `utbn-backend` as siblings, matching the production layout this frontend assumes.
- Verify UI changes against a real running session — most pages only render correctly once populated by live `fetch()` responses.

## Related Repository

**[`utbn-backend`](../utbn-backend)** owns the API, MySQL schema, and the Python AI service that powers profile analysis, project generation/grading, and Phase 3 matching. It is the technical core of the platform — read it for API structure, the full Phase 3 pipeline, AI architecture, and security posture (implemented controls, known findings, and hardening status).
