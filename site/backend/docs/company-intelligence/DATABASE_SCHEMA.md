# Company Intelligence — Database Schema

This document describes the ten tables appended to `db/utbn_db (67).sql` under the Company Intelligence module. No existing table was modified. Only `path_skills` references a table outside this module (`skills`), and only as a read-only foreign key — the `skills` table itself is untouched.

All tables use `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci`, matching every other table in the database. No sample data was inserted — every table is created empty.

## Entity overview

```
companies
 ├── company_sources          (which public sources were consulted)
 ├── company_services         (what the company builds/sells)
 ├── company_departments
 │    └── company_roles       (department_id is optional)
 │         └── company_hiring_requirements  (role_id is optional)
 │         └── company_paths  (role_id is optional)
 │              └── path_skills → skills (existing table)
 ├── company_technologies
 └── company_soft_skills
```

---

## `companies`

**Purpose:** The root record of the module — one row per researched company. Every other table either belongs to a company directly or belongs to something that does.

**Columns:**

| Column | Type | Notes |
|---|---|---|
| `id` | `int(10) UNSIGNED AUTO_INCREMENT` | Primary key. |
| `name` | `varchar(150)` | The company's display name. |
| `slug` | `varchar(160)` | URL-safe unique identifier, e.g. for a future public profile page. |
| `website_url` | `varchar(255)` | The company's official website. |
| `industry` | `varchar(120)` | Free-text industry label (e.g. "Fintech", "Cybersecurity"). |
| `headquarters_country` / `headquarters_city` | `varchar` | Where the company is based. |
| `company_size` | `enum('startup','small','medium','large','enterprise')` | Coarse size bracket. |
| `founded_year` | `smallint UNSIGNED` | Optional. |
| `description` | `text` | A short researched summary of what the company does. |
| `logo_url` | `varchar(255)` | Optional. |
| `status` | `enum('active','inactive','archived')` | Lifecycle of the *profile record itself* (is QOYN still tracking this company), not the company's real-world trading status. |
| `confidence_score` | `decimal(5,2)` | Overall profile confidence, 0–100. See `DATA_VALIDATION.md`. |
| `last_verified_at` | `timestamp NULL` | When the profile was last checked against its sources. |
| `created_at` / `updated_at` | `timestamp` | Standard bookkeeping. |

**Relationships:** Parent of every other table in this module (all reference `companies.id`).

**Why this table exists:** Without a single root record per company, there would be no stable anchor to attach sourced facts, roles, technologies, or derived learning paths to.

**How it will be used later:** This is the table a student-facing "Company Profile" page or a company-facing dashboard would query first, then join outward into the satellite tables below.

---

## `company_sources`

**Purpose:** Records every public source consulted while building a company's profile, so every fact collected elsewhere can be traced back to where it came from.

**Columns:**

| Column | Type | Notes |
|---|---|---|
| `id` | `int(10) UNSIGNED AUTO_INCREMENT` | Primary key. |
| `company_id` | `int(10) UNSIGNED` | FK → `companies.id`, `ON DELETE CASCADE`. |
| `source_type` | `enum(...)` | One of the ten source categories in `DATA_COLLECTION.md` (`official_website`, `academy`, `careers_page`, `linkedin_jobs`, `linkedin_company`, `github`, `public_documentation`, `technical_blog`, `conference_talk`, `job_description`, `other`). |
| `source_url` | `varchar(500)` | Link to the actual page/post/repo consulted. |
| `source_label` | `varchar(150)` | Optional human-readable label (e.g. "Careers page — Engineering"). |
| `priority` | `tinyint UNSIGNED` | Used when two sources disagree — see `DATA_VALIDATION.md`. |
| `last_checked_at` | `timestamp NULL` | When this specific source was last re-checked. |
| `notes` | `text` | Free-text researcher notes. |
| `created_at` | `timestamp` | |

**Relationships:** Belongs to one `companies` row. Every other satellite table (`company_services`, `company_departments`, `company_roles`, `company_technologies`, `company_soft_skills`, `company_hiring_requirements`) has an optional `source_id` pointing back here (`ON DELETE SET NULL` — losing the citation should never delete the fact it supported).

**Why this table exists:** QOYN's evaluation and research work in this project consistently treats "a fact without a citable source" as a defect, not a shortcut. This table is what makes every downstream fact traceable and auditable rather than an opaque, unverifiable claim.

**How it will be used later:** The collection pipeline (`DATA_COLLECTION.md`) writes here first, then writes the fact it extracted into the relevant satellite table with `source_id` pointing at the row it just created. The validation process (`DATA_VALIDATION.md`) reads `priority` and `last_checked_at` to decide which source wins on conflict and when a fact needs re-checking.

---

## `company_services`

**Purpose:** What the company actually builds or sells, per its own public sources.

**Columns:** `id`, `company_id` (FK, `CASCADE`), `service_name`, `service_category` (free text), `description`, `source_id` (FK → `company_sources`, `SET NULL`), `created_at`.

**Relationships:** Many services per company; each optionally cites one source.

**Why this table exists:** "What does this company do" is the first question any student researching an employer asks, and it's a distinct fact category from "who does it hire" or "what tech does it use."

**How it will be used later:** Feeds a company profile's summary section, and gives future matching logic a way to filter companies by what they actually produce (e.g. "companies that build developer tools").

---

## `company_departments`

**Purpose:** The internal organizational units a company is known to have (e.g. Engineering, Data, Product, Security).

**Columns:** `id`, `company_id` (FK, `CASCADE`), `department_name`, `description`, `source_id` (FK, `SET NULL`), `created_at`.

**Relationships:** Many departments per company; `company_roles.department_id` optionally points here (`SET NULL`).

**Why this table exists:** A company's roles are more meaningful grouped by department than as a flat list — "Backend Engineer" means something different filed under Engineering versus under Data.

**How it will be used later:** Structures a company profile page into sections, and lets a future dashboard show a company its own inferred org chart for confirmation.

---

## `company_roles`

**Purpose:** The specific job roles/titles a company is known to hire for — the bridge between raw company research and the derived `company_paths`.

**Columns:** `id`, `company_id` (FK, `CASCADE`), `department_id` (FK → `company_departments`, `SET NULL`, optional), `role_title`, `role_level` (`enum('internship','entry','mid','senior','lead','manager','executive')`), `employment_type` (free text, e.g. "Full-time"), `description`, `source_id` (FK, `SET NULL`), `created_at`.

**Relationships:** Many roles per company; optionally belongs to one department; parent of `company_hiring_requirements` and `company_paths` (both via an optional `role_id`).

**Why this table exists:** This is the single most reused fact in the module — hiring requirements, learning paths, and (eventually) student matching all key off "a role at a company," not off the company as a whole.

**How it will be used later:** A student selecting "I'm interested in becoming a [role] at [company]" resolves directly to one row here, which then resolves to its hiring requirements and any derived path.

---

## `company_technologies`

**Purpose:** The technology stack (languages, frameworks, tools, cloud platforms) a company is observed to use.

**Columns:** `id`, `company_id` (FK, `CASCADE`), `technology_name`, `technology_category` (free text, e.g. "Language", "Cloud", "Database"), `usage_context` (text), `mention_count` (`int UNSIGNED`, default `1`), `source_id` (FK, `SET NULL`), `created_at`.

**Relationships:** Many technologies per company.

**Why this table exists:** Tech stack is the single most-requested fact students want about a target employer, and it comes from a different set of sources (GitHub, job descriptions, engineering blogs) than organizational facts do, so it is kept as its own table rather than folded into `company_services`.

**Design note:** `technology_name` is deliberately free text rather than a foreign key into a canonical taxonomy, because no canonical "technologies" table exists yet in this database (unlike `skills`, which already exists). `mention_count` exists specifically to support the duplicate-merging process in `DATA_VALIDATION.md` — the same technology mentioned across multiple sources is merged into one row with an incremented count rather than duplicated. See `FUTURE_EXPANSION.md` for how this could later map into a canonical table without a breaking change.

**How it will be used later:** Filtering companies by tech stack, and — combined with `mention_count` — ranking which technologies matter most for a given company's roles.

---

## `company_soft_skills`

**Purpose:** Soft skills and cultural values a company is observed to look for, distinct from its technical stack.

**Columns:** `id`, `company_id` (FK, `CASCADE`), `skill_name`, `description`, `source_id` (FK, `SET NULL`), `created_at`.

**Relationships:** Many soft skills per company.

**Why this table exists:** Soft skills (communication, ownership, collaboration) are collected from a different kind of source (culture pages, job description language) and serve a different purpose than technical requirements, so they are not mixed into `company_hiring_requirements` or `company_technologies`.

**Design note:** This table is deliberately **raw and per-company** — `skill_name` is free text, not linked to the existing `skills` table. It represents *collected, unnormalized intelligence* about one company. This is different from `path_skills` below, which is the *curated, normalized* output meant to plug into the platform's existing skills taxonomy.

**How it will be used later:** Surfacing "what this company values beyond tech" on a company profile, and as raw input when a future phase decides how a given soft skill should map onto the canonical `skills` taxonomy for a specific `company_paths` entry.

---

## `company_hiring_requirements`

**Purpose:** Concrete hiring requirements (education, experience, certifications, technical bars, language requirements), optionally tied to one specific role.

**Columns:** `id`, `company_id` (FK, `CASCADE`), `role_id` (FK → `company_roles`, `SET NULL`, optional), `requirement_type` (`enum('education','experience','certification','technical','language','other')`), `requirement_text`, `is_mandatory` (`tinyint(1)`), `source_id` (FK, `SET NULL`), `created_at`.

**Relationships:** Many requirements per company; optionally scoped to one role.

**Why this table exists:** "What do I actually need to qualify" is a distinct, structured question separate from the general role description — it needs to be a list of discrete, checkable items, not a paragraph of prose.

**How it will be used later:** Powers a "gap analysis" feature comparing a student's current profile against a specific company/role's actual requirements — the concrete, practical payoff of the whole module.

---

## `company_paths`

**Purpose:** A QOYN-curated learning/career path derived from a company's profile (typically from one specific role) — the point where Company Intelligence output is meant to connect into the platform's existing Learning Paths flow.

**Columns:** `id`, `company_id` (FK, `CASCADE`), `role_id` (FK → `company_roles`, `SET NULL`, optional), `path_title`, `description`, `status` (`enum('draft','published','archived')`), `created_at`, `updated_at`.

**Relationships:** Many paths per company; optionally derived from one role; parent of `path_skills`.

**Why this table exists:** This is the table that turns *research* (everything above) into a *usable product artifact* — a named, structured path a student can actually follow, rather than raw facts about a company.

**How it will be used later:** This is the natural integration point with the existing `learning_paths` table in a future phase (e.g. a `company_paths` entry could seed or link to a `learning_paths` row once that integration is explicitly scoped) — see `ARCHITECTURE.md`.

---

## `path_skills`

**Purpose:** The skills a `company_paths` entry actually requires.

**Columns:** `id`, `path_id` (FK → `company_paths`, `CASCADE`), `skill_id` (FK → the **existing** `skills` table, `CASCADE`), `weight` (`int`, default `3`), `source` (`varchar`, default `'company_intelligence'`), `created_at`.

**Relationships:** Many skills per path. `skill_id` references the platform's existing, already-normalized `skills` table (the same one `role_skills` already uses for `career_roles`) — this is the **only** point where the new module connects to an existing table, and it does so purely as a read reference; `skills` itself is not modified.

**Why this table exists (and why it differs from `company_soft_skills`):** `company_soft_skills` is raw, per-company, free-text collection — the input side of the pipeline. `path_skills` is curated, normalized output — the exact same shape `role_skills` already uses (`*_id`, `*_id`, `weight`, `source`), because a `company_paths` entry is meant to be consumed the same way an existing `career_roles` entry already is.

**How it will be used later:** This is the table a future recommendation/matching feature would join against a student's existing skill profile to compute fit against a company-derived path, reusing logic that already understands the `skills` taxonomy.
