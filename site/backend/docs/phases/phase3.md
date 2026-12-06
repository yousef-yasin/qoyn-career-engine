# Phase 3 — Company-Run Capstone Simulation

Phase 3 is the platform's centerpiece: a real company opportunity becomes a multi-role project, broken into dependency-aware tasks by AI, matched to a team of students by a deterministic engine, submitted, evidence-graded, individually verified, and reviewed by the company that posted it. This is a narrative walkthrough; for the underlying data model and pipeline internals, see [Phase 3 Architecture](../architecture/phase3-architecture.md).

## Full pipeline

```mermaid
flowchart TD
    A["1. Company posts an Opportunity"] --> B["2. Company commits it to a\nCapstone Project (status: DRAFT)"]
    B --> C["3. AI Architect generates\nroles, tasks, requirements"]
    C --> D["4. Roles are classified /\ntasks linked back to roles"]
    D --> E["5. Requirements generated\n(FR / NFR / OPEN_QUESTION)"]
    E --> F["6. Tasks generated with\ndependencies between them"]
    F --> G["7. Requirements linked to\nthe tasks that satisfy them"]
    G --> H["8. Company approves the project"]
    H --> I["9. AI-assisted matching\nassigns students to tasks"]
    I --> J["10. Teams are formed"]
    J --> K["11. Students receive their\nassigned tasks"]
    K --> L["12. Level 2 individually verifies\neach student's own understanding"]
    L --> M["13. Student submits work (ZIP)"]
    M --> N["14. Sandboxed execution +\nstatic analysis produce evidence"]
    N --> O["15. AI grading, capped by evidence"]
    O --> P["16. Company reviews\n(score, rating, decision)"]
    P --> Q["17. Final report generated"]
```

Every numbered step above corresponds to a real, currently-implemented code path — there is no step in this diagram that is aspirational.

## 1–2. Opportunity → Project

A company posts an opportunity describing the kind of project/role it wants students to work on, then commits it into a capstone project via `company_opportunity_commit.php` (or the legacy `partner_phase3_save.php`). This creates a `partner_phase3_projects` row with `status = DRAFT` — nothing AI-related has run yet.

## 3–7. AI Architect: roles, requirements, tasks, dependencies

`api/phase3/architect.php` is company-only and ownership-checked (`WHERE id = ? AND company_id = ?` — a company cannot run this against another company's project even by guessing an ID). It drives a multi-stage AI-service pipeline:

1. **Roles** (`/phase3/roles`) — what roles does this project actually need?
2. **Architect** (`/phase3/architect`) — generate the project's requirements and task breakdown.
3. **Role classification** — assign each generated task to a role.
4. **Relevance linking** — connect requirements to the tasks that actually satisfy them.

Requirements come out tagged **FR** (functional), **NFR** (non-functional), or **OPEN_QUESTION** (something ambiguous the AI flagged for the company to clarify) — and anything the company wrote directly is tagged `COMPANY_CONFIRMED`, ranked above AI-generated content. Tasks come out dependency-graphed, with `phase3_ensure_role_task_floor()` guaranteeing at least two tasks per role even if the model under-generated for one.

Alongside this, a full **Tier-2 technical package** is produced: business context, architecture (components + data flow), data model, API specification, UI flows, testing strategy, and security requirements — the last derived **deterministically** from NFR keyword matching, not freely generated (see [AI Architecture](../architecture/ai-architecture.md)).

## 8. Approval

`project_approve.php` performs an atomic `UPDATE ... WHERE status = 'ANALYZED'` claim, company-only — the project moves to `APPROVED` only if it's still in the expected state, preventing a double-approval race.

## 9–10. Matching & team formation

`match.php` is company-triggered. It calls the deterministic weighted matching engine (see [Matching Engine](../../README.md#matching-engine)) to rank every eligible student against every open task and assign the best available match, creating `phase3_teams` and `phase3_task_assignments` rows, and auto-provisioning a team chat thread so the team has a place to coordinate from the moment they're assigned.

## 11. Task visibility

`my_tasks.php` scopes a student's visible tasks strictly to their own rows in `phase3_task_assignments` — a student cannot see, let alone claim, a task they weren't matched to.

## 12. Level 2 — individual verification

Once a student has a real assignment, they can be offered an individual challenge grounded in their **own team's real project** (not a generic, disconnected exercise): `phase3_level2/generate.php` independently re-verifies the student's assignment, then requests a scenario from the AI service (`/phase3/level2/generate`) — typically framed as a post-delivery bug or extension task, with required actions, deliverables, and a rubric (e.g. analysis / technical fix / validation / communication). The student's answer is submitted and evaluated independently of the team's main task grade. This exists specifically to answer "did this individual actually understand what the team built," which a team-level grade alone cannot.

## 13–15. Submission, execution, grading

`task_submit.php` verifies a genuine assignment row (`WHERE task_id = ? AND student_id = ?`), derives `team_id` **server-side** (a client cannot claim to submit on behalf of a team it isn't assigned to), and accepts a ZIP validated through the same `lib/zip_safety.php` pipeline used in Phase 2. Grading runs through `lib/phase3_grade_pipeline.php` into the same `grader_v2.py` evidence-based sandbox described in [Phase 2](phase2.md) — the score can only be capped down by real execution/lint evidence, never raised by model opinion alone.

## 16. Company review

`partner_review_save.php` lets the company set a score (0–100) and a rating (0–5) — both clamped server-side regardless of client input — and set a `final_decision`. This is a deliberate design choice: **the company has the final say**, with the AI grade and evidence trail as input to that decision, not a replacement for it.

## 17. Finalization & reporting

`finalize.php` and `generate_report.php` (company-only, CSRF-protected) produce the final report, deduplicated through `lib/phase3_report_pipeline.php` so repeated calls don't create duplicate report rows.

## What's implemented but dormant

A GitHub App integration exists to link a task submission to a real PR and auto-record it as submitted on merge (`github_webhook.php`, `task_pr_create.php`, `lib/github_app_client.php`). It is fully coded — JWT auth, PR creation, HMAC webhook verification — but **not configured** in the current environment (no `GITHUB_APP_*` variables set) and not linked from any frontend page. Treat it as complete-but-unactivated, not partially built.

## Related documents

- [Phase 3 Architecture](../architecture/phase3-architecture.md) — data model, state machine, requirements schema
- [AI Architecture](../architecture/ai-architecture.md) — guardrails and validation
- [Security Overview](../security/security-overview.md)
