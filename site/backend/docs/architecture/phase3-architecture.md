# Phase 3 Architecture

Phase 3 is a company-run capstone simulation: a real company opportunity becomes a structured, multi-role, multi-task project; students are matched into teams by a deterministic engine; work is submitted, evidence-graded, and reviewed by the company. This document covers the technical shape of that pipeline in more depth than the root README. For the narrative walkthrough, see [`docs/phases/phase3.md`](../phases/phase3.md).

## State machine

`partner_phase3_projects.status` drives the whole pipeline:

```mermaid
stateDiagram-v2
    [*] --> DRAFT: company commits an opportunity
    DRAFT --> ANALYZED: AI Architect completes
    ANALYZED --> APPROVED: company approves (atomic claim)
    APPROVED --> MATCHED: AI matching creates teams/assignments
    MATCHED --> IN_PROGRESS: students submit tasks
    IN_PROGRESS --> REVIEWED: company scores/rates, sets final_decision
    REVIEWED --> FINALIZED: report generated
    FINALIZED --> [*]
```

(State names shown reflect the logical stages implied by the code's own status checks and endpoint gating — see `api/phase3/project_approve.php`'s `WHERE status = 'ANALYZED'` claim and `finalize.php`'s dedupe logic for the concrete transitions actually enforced.)

## The AI Architect pipeline

`api/phase3/architect.php` doesn't make one LLM call — it runs a **sequence** of AI-service calls, each narrower in scope than a single "generate the whole project" prompt would be:

1. **`/phase3/roles`** — given the opportunity text, determine what roles this project actually needs (e.g. Frontend Developer, Backend Developer, AI Engineer, Security/QA).
2. **`/phase3/architect`** — given the roles, generate the project's architecture, requirements, and task breakdown.
3. **Role classification** — a pass that assigns each generated task back to one of the roles from step 1.
4. **Relevance linking** — links requirements to the tasks that actually satisfy them, so a requirement isn't just floating text disconnected from the work.

Narrowing the scope of each call is what makes the deterministic post-processing in [AI Architecture](ai-architecture.md) tractable — validating "does every role have enough tasks" is a much simpler check than trying to validate an entire generated project holistically.

## Requirements model

Requirements are split into three kinds, each tagged with its source:

| Kind | Meaning | Source tagging |
|---|---|---|
| **FR** (Functional Requirement) | A concrete capability the system must have | `COMPANY_CONFIRMED` if the company wrote it directly; otherwise AI-generated |
| **NFR** (Non-Functional Requirement) | Quality attributes — performance, security, reliability | Same tagging; NFRs are also the direct input to deterministic security-requirement derivation |
| **OPEN_QUESTION** | Something the AI Architect flagged as ambiguous or under-specified in the company's brief | Always AI-raised — a signal for the company to clarify, not a requirement to build against yet |

`COMPANY_CONFIRMED` entries are ranked above AI-generated ones wherever the list is displayed or consumed — the ordering itself encodes authority, so a reviewer scanning the list top-down sees the company's own intent first.

## The Tier-2 technical package

Beyond roles and tasks, the Architect produces a fuller technical package per project:

- **Business context** — problem statement, goals, target users.
- **Architecture** — components and data flow.
- **Data model** — entities, attributes, relationships.
- **API specification** — endpoint list with method/purpose.
- **UI flows** — the key user journeys the project needs to support.
- **Testing strategy** — unit/integration/e2e expectations.
- **Security requirements** — derived **deterministically** from NFR keyword matching (`phase3_compute_security_requirements()`), not freely generated — see [AI Architecture](ai-architecture.md#guardrails-how-utbn-keeps-llm-output-from-being-blindly-trusted).

This is the same data structure visible in the student-facing Phase 3 workspace (see the root README's [Screenshots](../../../utbn-web/README.md#screenshots) reference in `utbn-web`).

## Task dependency graph and role floor

Generated tasks carry dependency information (which tasks logically precede others), and `phase3_ensure_role_task_floor()` guarantees a minimum of two tasks per role regardless of what the model produced — preventing a role from being generated with only one (or zero) usable tasks, which would make team-level work distribution impossible.

## Matching

See [Matching Engine](../../README.md#matching-engine) in the root README for the exact weighted formula. Architecturally, the important property is that matching is a **separate, deterministic, re-runnable computation** over structured inputs (student profile fields, task metadata) — not a second LLM call. This makes a match auditable: given the same student and task rows, `final_student_task_score()` always produces the same number, and the top-5 ranked candidates are stored alongside the winning assignment so a company can see *why* a student was picked.

## Individual accountability: Level 2

Team-based capstones have a structural weak point — grading the team doesn't tell you what any one member actually understood. Level 2 addresses this directly: after a student has a real task assignment, an individual challenge is generated **grounded in their own team's real, delivered project** (not a generic unrelated exercise), and graded independently. See [Level 2 — Individual Verification](../../README.md#level-2--individual-verification) in the root README.

## Related documents

- [System Architecture](system-architecture.md)
- [AI Architecture](ai-architecture.md)
- [Phase 3 walkthrough](../phases/phase3.md)
- [Security Overview](../security/security-overview.md)
