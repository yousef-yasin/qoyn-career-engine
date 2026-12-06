# Master Learning Paths — Architecture

This document explains how the Master Path module fits alongside Company Intelligence, and the future flow both are building toward. Only the database layer described in `DATABASE_SCHEMA.md` exists today; everything else below is future, separately-scoped work.

## Two Independent Tracks, One Shared Vocabulary

```
   QOYN (editorial authority)                    Company (real-world employer)
          │                                                │
          ▼                                                ▼
   Master Path authored               Company Intelligence: Public Sources
   (master_paths →                    → Company Profile → company_paths
    master_path_phases →                                    │
    master_path_skills)                                      ▼
          │                                              path_skills
          │                                                │
          └──────────────────┬─────────────────────────────┘
                              ▼
                     Canonical `skills` table
                    (the only thing shared)
                              │
                              ▼
                    Future: Path Comparison
                  (Master Path vs. Company Path)
                              │
                              ▼
                       Student Matching /
                      Company Dashboard
```

## Why Master Paths Exist

QOYN needs one place that states, independent of any single employer, "this is what a given career direction actually requires" — a standard a company can be measured *against*, rather than one more path shaped *by* a company. Without this, "compare a company to the right path" has no fixed target: every path in the system would be either generic (`learning_paths`, role-key-scoped) or company-specific (`company_paths`), and neither is a defensible, QOYN-authored baseline.

## How Master Paths Relate to Company Intelligence

The two modules are built from opposite directions:

- **Company Intelligence** starts from a real company's public footprint and works inward to a `company_paths`/`path_skills` record of what that one company appears to require.
- **Master Paths** start from QOYN's own editorial authority and work outward to a `master_paths` → `master_path_phases` → `master_path_skills` record of what a career direction requires in general.

They meet at exactly one point: the existing, canonical `skills` table. `master_path_skills.skill_id` and Company Intelligence's `path_skills.skill_id` both reference the same `skills.id` values. That shared reference is the *entire* connection between the two modules today — there is no foreign key from any `master_paths`-side table into any `companies`-prefixed table, or vice versa, and this phase did not add one.

## How They Will Later Be Compared With Companies

Once real Master Paths and real company-derived paths both exist, a future comparison feature can, for a given `(master_path, company)` pair:

1. Read the Master Path's full skill set via `master_path_skills` (optionally filtered to `is_required = 1`).
2. Read the company's own skill set for its comparable `company_paths` entry via `path_skills`.
3. Compute the overlap and the gap — which of the Master Path's skills the company's own research already confirms, and which it does not.

None of steps 1–3 are implemented by this phase. What this phase guarantees is that both sides of that future comparison already speak the same language (`skills.id`), which is what makes the comparison possible to build later without a schema change to either module.

## Why Master Paths Are Independent From Company Data

If a Master Path referenced company data directly — or if its definition were derived by averaging or summarizing researched companies — it would change every time a company was added, removed, or re-researched, and would stop being a stable standard. A Master Path has to be authorable, reviewable, and publishable **before** any company has been researched at all, and must remain unchanged when companies are added afterward. Structural independence (no cross-module foreign keys) is what makes that guarantee enforceable at the schema level, not just a convention someone has to remember to follow.

## What Is Deliberately Not Built Yet

Per the instruction governing this phase: no Master Path exists (no "Full Stack," no "Backend," no path of any name), no phase, skill, resource, or assessment has been inserted, and no comparison logic exists. This document describes the shape of the future flow so the schema's design choices (shared `skills.id` vocabulary, phase-based structure, skill-scoped rather than path-scoped resources/assessments) can be understood in terms of what they are meant to eventually support.
