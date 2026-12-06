# Master Learning Paths

**Status:** Database infrastructure only. No Master Path has been created, populated, or published yet — this document describes what has been built (the schema) and what it is for. No frontend, backend logic, or Company Intelligence table/document was modified to build it.

## What Master Paths Are

A **Master Path** is one of QOYN's own, official learning paths — the canonical, QOYN-authored curriculum for a given career direction (e.g., eventually, something like "Backend Developer" or "Data Analyst" — no such path exists yet; see "Do Not Populate Yet" below). Each Master Path is organized into ordered **phases**, and each phase names the **skills** a student should develop in that phase, drawn from the platform's existing, canonical skills taxonomy (the same `skills` table `role_skills` already uses for `career_roles`). Each skill can, in turn, have **learning resources** (documentation, courses, videos, articles, books, practice sites) and **assessment methods** (quizzes, coding challenges, projects, interviews, assignments) attached to it.

## Why They Exist

QOYN already has two other, narrower ways of representing "a path": `learning_paths` (an existing, role-key-scoped, AI/admin-generated path) and, more recently, `company_paths` (part of the Company Intelligence module — a path derived from one specific company's own research). Neither of these is meant to be QOYN's own **authoritative, company-independent statement of what a given career direction actually requires**. Master Paths fill that gap: they are the fixed point of reference everything else can eventually be measured against, rather than one more path among many.

## How They Relate to Company Intelligence

Company Intelligence (`docs/company-intelligence/`) researches real companies from public sources and records what those companies actually build, hire for, and require — including, per company, a `company_paths` entry with its own `path_skills`. A Master Path is the **opposite direction of authorship**: it is not derived from any one company, and no company-specific fact (a company's own tech stack, hiring bar, or department structure) is stored on it or used to define it.

The two modules share nothing but the same underlying, canonical `skills` table — `master_path_skills` and Company Intelligence's `path_skills` both reference `skills.id`, which is what makes the two comparable at all (see below). Neither module's tables reference the other's tables directly, and this phase changes nothing about the Company Intelligence schema or its documentation.

## How They Will Later Be Compared With Companies

Because both a Master Path's skills (`master_path_skills`) and a company's derived path skills (Company Intelligence's `path_skills`) point at the same canonical `skills.id` values, a future comparison feature can ask, for a given company and a given Master Path: which of the Master Path's skills does this company's own research already confirm it requires, and which are missing? That comparison logic does not exist yet — this phase only ensures both sides of the future comparison are expressed in the same vocabulary, which is the prerequisite for it to ever be possible.

## Why They Are Independent From Company Data

A Master Path has to mean the same thing regardless of which companies exist, are added, or are removed from Company Intelligence — it is QOYN's own standard, not an average or summary of researched companies. Keeping the two schemas structurally separate (no foreign key from `master_paths`/`master_path_phases`/`master_path_skills` into any `companies`-prefixed table, and vice versa) is what guarantees a Master Path can be authored, reviewed, and published without ever depending on which companies happen to be in the database at the time, and that adding or researching a new company can never silently alter an existing Master Path's definition.

## Do Not Populate Yet

Per the instruction governing this phase, **no Master Path, phase, skill, resource, or assessment has been inserted**. In particular, no "Full Stack" or "Backend" path (or any other named path) exists yet — only the five empty tables described in `DATABASE_SCHEMA.md`. Populating real Master Paths, and building the comparison logic against Company Intelligence, are both separate, future, explicitly-scoped pieces of work.
