# Company Intelligence — Architecture (Future Flow)

This document describes the **complete intended flow**, end to end. Only the first two boxes below (the database layer) exist today. Everything else describes future, separately-scoped work this schema is designed to support.

```
   Company
      │
      ▼
Public Sources        (Official Website, Academy, Careers Page, LinkedIn Jobs,
      │                 LinkedIn Company, GitHub, Public Documentation,
      │                 Technical Blogs, Conference Talks, Job Descriptions)
      ▼
Company Profile        (facts extracted from those sources, each traceable
      │                 back to the exact source that supports it)
      ▼
   Database             ← THIS IS WHAT EXISTS TODAY
      │                  companies / company_sources / company_services /
      │                  company_departments / company_roles /
      │                  company_technologies / company_soft_skills /
      │                  company_hiring_requirements / company_paths /
      │                  path_skills
      ▼
Learning Paths          (company_paths + path_skills feed into, or link to,
      │                  the platform's existing learning_paths system)
      ▼
Student Matching        (a student's profile is compared against
      │                  company_paths / path_skills / company_hiring_requirements
      │                  to produce recommendations and gap analysis)
      ▼
Company Dashboard       (a company reviews, confirms, or corrects its own
                         researched profile, and sees which students are
                         being matched to it)
```

## Stage 1 — Company

The starting point is simply the existence of a real company QOYN has decided to research. Nothing is written to the database at this stage; a company only becomes a `companies` row once collection begins (Stage 3).

## Stage 2 — Public Sources

The ten source types documented in `DATA_COLLECTION.md` are consulted. This stage produces no permanent record on its own — it is the *activity* of reading a company's website, careers page, GitHub org, job postings, and so on. The first artifact this stage produces, once collection begins, is a `company_sources` row per source consulted.

## Stage 3 — Company Profile

Facts are extracted from each consulted source and organized into the categories this schema already models: services, departments, roles, technologies, soft skills, and hiring requirements. Each extracted fact is written together with a `source_id` referencing exactly which source supports it (per `DATA_COLLECTION.md`'s "General collection principle"). This is the stage where `DATA_VALIDATION.md`'s merging and priority rules apply — e.g. a technology mentioned by three sources becomes one `company_technologies` row with `mention_count = 3`, not three separate rows.

## Stage 4 — Database *(built now)*

The ten tables in `DATABASE_SCHEMA.md` are where Stage 3's output is persisted, structurally validated (proper foreign keys, `ON DELETE` rules preventing orphaned or dangling data), and made queryable. This is the only stage this phase of work actually implements — every stage before it (collection tooling) and after it (paths, matching, dashboard) is future work that reads from or writes to this same set of tables without requiring any change to their structure.

## Stage 5 — Learning Paths

A `company_paths` row (optionally derived from one `company_roles` entry, with its required skills recorded in `path_skills` against the platform's existing `skills` taxonomy) represents a concrete, company-grounded learning path. A future integration phase is expected to connect this to the platform's existing `learning_paths` table — either by generating a `learning_paths` entry from a `company_paths` entry, or by linking the two directly — turning company research into something a student can actually follow, the same way any other learning path on the platform works today.

## Stage 6 — Student Matching

Once a student has a skill profile (the platform already has `user_skills` and `role_skills`-style matching for generic career roles), the same kind of comparison becomes possible against a specific `company_paths` entry: which required skills (`path_skills`) does the student already have, and which `company_hiring_requirements` are still unmet. This is what turns Company Intelligence from "information about a company" into "a personalized gap analysis for this student against this company."

## Stage 7 — Company Dashboard

The final stage closes the loop: a company (via its existing `partners` account, if it has one) reviews the profile QOYN has researched about it — its inferred departments, roles, tech stack, and hiring requirements — and can confirm or correct it, and see aggregate, privacy-respecting information about which students are being matched to its paths. This is the only stage that would eventually touch the company-facing side of the existing application, and it is explicitly out of scope for the current phase.

---

**Scope note for this phase:** only Stage 4 (Database) has been implemented. Stages 1–3 and 5–7 are described here so the schema's design decisions (traceable sourcing, curated vs. raw skill tables, optional role linkage) can be understood in terms of the flow they are meant to eventually support — not because any of that logic exists yet.
