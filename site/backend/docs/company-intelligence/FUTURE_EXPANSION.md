# Company Intelligence — Future Expansion

This document explains how new companies — and new kinds of company data — can be added over time **without changing the structure created in this phase**.

## Adding a New Company Requires Zero Schema Changes

Every table in this module is scoped by `company_id` (directly, or transitively through `role_id` / `path_id` / `source_id`). Adding company number two, or company number two thousand, is purely a matter of inserting rows:

1. One new row in `companies`.
2. One `company_sources` row per public source consulted for that company.
3. Rows in `company_services`, `company_departments`, `company_roles`, `company_technologies`, `company_soft_skills`, and `company_hiring_requirements` as facts are collected, each citing a `source_id`.
4. Optionally, `company_paths` and `path_skills` rows once a curated path is derived for that company.

No table's structure, no column, and no foreign key needs to change to support this. This is the same scaling pattern already used elsewhere in this database — e.g. adding a new `career_roles` entry never requires changing `role_skills`.

## Adding a New Source Type Requires Zero Schema Changes for the Common Case

`company_sources.source_type` already includes an `'other'` value specifically so a source that doesn't fit the current ten categories can still be recorded immediately, with `source_label` and `notes` describing it, rather than being dropped or blocking collection. Promoting a genuinely recurring new category (e.g. "company podcast") from `'other'` to its own named enum value is a small, backward-compatible `ALTER TABLE ... MODIFY source_type ENUM(...)` change — additive, not breaking, and does not require touching any other table.

## Adding a New Technology or Soft Skill Requires Zero Schema Changes

`company_technologies.technology_name` and `company_soft_skills.skill_name` are free text specifically so a technology or soft skill no one has seen before doesn't require a schema migration to record — it's just a new row with a new value. See "Normalizing Technologies Later" below for how this can be tightened without breaking anything already collected.

## Adding a New Hiring Requirement Category Requires Zero Schema Changes for the Common Case

Like `source_type`, `company_hiring_requirements.requirement_type` includes an `'other'` fallback, so an unanticipated requirement category can still be recorded and later promoted to its own enum value if it turns out to recur often.

## Normalizing Technologies Later (Optional, Non-Breaking)

Today, `company_technologies.technology_name` and `company_soft_skills.skill_name` are free text (see `DATABASE_SCHEMA.md` for why). If a canonical `technologies` taxonomy is ever introduced — mirroring how `skills` already works for `role_skills` and `path_skills` — it can be added later as:

1. A new `technologies` table (new table, not a change to this module).
2. A new, nullable `technology_id` column added to `company_technologies` pointing at it.

Existing rows keep working unchanged (the free-text `technology_name` column is never removed), and normalization can be backfilled gradually. This is exactly the same non-breaking pattern `path_skills` already demonstrates by linking into the existing `skills` table while `company_soft_skills` remains free text.

## Connecting a Researched Company to a Registered Partner Account (Optional, Non-Breaking)

`companies` is deliberately independent of the existing `partners` table (a researched public profile and a registered QOYN account are different things — see `README.md`). If a company that already has a `partners` account is later identified as the same real-world company as a `companies` row, the two can be linked by adding a single nullable `partner_id` column to `companies` referencing `partners.id`. No existing row, column, or relationship in either table needs to change for this to work, and every `companies` row that has no matching partner account (the common case) is entirely unaffected.

## Why This Design Scales This Way

Every one of the ten tables follows the same "hub and satellite" pattern already used elsewhere in this database (e.g. `career_roles` → `role_skills`, `role_onet_occupations`). A hub table (`companies`, `company_roles`, `company_paths`) owns identity; satellite tables attach facts to that identity via a foreign key and `ON DELETE CASCADE`. Growth in the number of companies, sources, or facts is growth in row count, not in schema complexity — which is exactly what makes it safe to start with zero companies today and scale to a large, continuously-refreshed set later without ever needing to revisit the structure built in this phase.
