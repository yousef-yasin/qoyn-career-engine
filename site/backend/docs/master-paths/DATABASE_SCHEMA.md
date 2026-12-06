# Master Learning Paths — Database Schema

This document describes the five tables appended to `db/utbn_db (67).sql` under the Master Learning Path module. No existing table was modified, and the Company Intelligence tables/documentation created previously were left untouched. `master_path_skills`, `master_skill_resources`, and `master_skill_assessments` reference the existing `skills` table — the only point of contact with data outside this module — purely as a read-only foreign key, the exact pattern the Company Intelligence module's own `path_skills` table already established.

All tables use `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci`, matching every other table in the database. **No table has any data inserted** — every table is created empty, per this phase's scope.

## Entity overview

```
master_paths
 └── master_path_phases
      └── master_path_skills → skills (existing table)

master_skill_resources → skills (existing table)
master_skill_assessments → skills (existing table)
```

`master_skill_resources` and `master_skill_assessments` are scoped directly to a canonical skill, not to one path's occurrence of it — see "Why this table exists" below for both.

---

## `master_paths`

**Purpose:** The root record of the module — one row per official QOYN Master Path.

**Columns:**

| Column | Type | Notes |
|---|---|---|
| `id` | `int(10) UNSIGNED AUTO_INCREMENT` | Primary key. |
| `path_key` | `varchar(100)`, unique | Stable slug identifier (e.g. what a future `backend-developer` path would use), independent of the display title. |
| `title` | `varchar(255)` | Display name. |
| `description` | `text` | What the path covers. |
| `status` | `enum('draft','published','archived')` | Editorial lifecycle of the path *definition* — not a student's progress through it. |
| `version` | `varchar(20)`, default `'1.0'` | Lets a Master Path evolve over time without losing the record of what an earlier version looked like when a future versioning process needs it. |
| `created_at` / `updated_at` | `timestamp` | Standard bookkeeping. |

**Relationships:** Parent of `master_path_phases`. No foreign key to any Company Intelligence table, `career_roles`, or `learning_paths` — deliberately independent (see `ARCHITECTURE.md`).

**Why this table exists:** Every phase, skill, resource, and assessment in this module ultimately belongs to one Master Path; without this root record there would be nothing to organize them under, or to publish/version as a single unit.

**How it will be used later:** This is the table a student-facing "browse Master Paths" screen, or a future company-comparison feature, would query first, then join outward into `master_path_phases` and beyond.

---

## `master_path_phases`

**Purpose:** The ordered phases (stages) inside one Master Path.

**Columns:** `id`, `path_id` (FK → `master_paths.id`, `ON DELETE CASCADE`), `phase_no` (`int UNSIGNED`), `title`, `description`, `created_at`. `(path_id, phase_no)` is unique, so a path can never have two phases claiming the same position — mirroring the existing `learning_path_phases` table's own `(path_id, phase_no)` uniqueness rule.

**Relationships:** Belongs to one `master_paths` row; parent of `master_path_skills`.

**Why this table exists:** A real curriculum is sequential — "learn X before Y" — and a flat, unordered list of skills under a path could not express that. Phases are what let a Master Path express an actual learning order.

**How it will be used later:** Renders as the step-by-step structure of a Master Path once one is authored, and gives a future progress-tracking feature something concrete to mark a student's position against.

---

## `master_path_skills`

**Purpose:** Which canonical skill belongs to which phase of which Master Path.

**Columns:** `id`, `phase_id` (FK → `master_path_phases.id`, `CASCADE`), `skill_id` (FK → the **existing** `skills` table, `CASCADE`), `is_required` (`tinyint(1)`, default `1` — required vs. optional within the phase, a structural flag only), `display_order` (`int UNSIGNED`, default `0`), `created_at`. `(phase_id, skill_id)` is unique — a phase cannot list the same skill twice.

**Relationships:** Belongs to one `master_path_phases` row; `skill_id` references the platform's existing, already-normalized `skills` table (the same one `role_skills` already uses for `career_roles`, and the same one Company Intelligence's `path_skills` already uses).

**Why this table exists (and why it uses `skills`, not free text):** Using the same canonical `skills.id` here that `path_skills` (Company Intelligence) already uses is what makes a Master Path and a company's researched path comparable at all — two free-text skill names ("React" vs. "React.js") would not reliably match, but two rows pointing at the same `skills.id` unambiguously do. No weighting or scoring model is attached to a skill's inclusion here — `is_required` is a plain required/optional flag, not a numeric weight; the actual comparison mechanism is deliberately out of scope for this phase (see `ARCHITECTURE.md`).

**How it will be used later:** This is the table a future comparison feature reads to know "what does this Master Path actually require," to be checked against a company's own `path_skills`.

---

## `master_skill_resources`

**Purpose:** Learning resources for a canonical skill — Official Documentation, Course, Video, Article, Book, Practice Website, or Other.

**Columns:** `id`, `skill_id` (FK → `skills.id`, `CASCADE`), `resource_type` (`enum('official_documentation','course','video','article','book','practice_website','other')`), `title`, `url`, `provider` (e.g. "MDN," "freeCodeCamp" — nullable), `is_free` (`tinyint(1)`, nullable), `created_at`.

**Relationships:** Scoped directly to a `skills` row, **not** to a specific `master_path_skills` row.

**Why it is scoped to the skill, not to one path's occurrence of it:** The same skill (e.g. "JavaScript") can appear in more than one Master Path's phases. Scoping resources to `skill_id` means a resource is recorded once and is automatically available everywhere that skill appears, rather than needing to be re-entered per path per phase.

**How it will be used later:** Populates the "how to learn this" section of a skill once actual resources are curated — deliberately not done in this phase.

---

## `master_skill_assessments`

**Purpose:** How a canonical skill can be validated — Quiz, Coding Challenge, Project, Interview, Assignment, or Other.

**Columns:** `id`, `skill_id` (FK → `skills.id`, `CASCADE`), `assessment_type` (`enum('quiz','coding_challenge','project','interview','assignment','other')`), `title`, `description`, `passing_criteria` (free-text placeholder for future validation criteria — no scoring/passing model is defined by this phase), `created_at`.

**Relationships:** Scoped directly to a `skills` row, for the same reusability reason as `master_skill_resources` above.

**Why this table exists:** A resource teaches a skill; an assessment is how QOYN (or a student) would later confirm the skill was actually learned — a distinct concern from "where do I learn this," and one this schema keeps structurally separate rather than folding into the resources table.

**How it will be used later:** Populates the "how this skill gets validated" section of a skill once real assessment content is authored, and gives a future certification or gap-analysis feature a defined place to attach its own logic.
