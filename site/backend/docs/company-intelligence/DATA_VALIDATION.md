# Company Intelligence — Data Validation

This document explains how collected company data is intended to be kept trustworthy. As with `DATA_COLLECTION.md`, this describes the design the schema was built to support — no validation logic runs yet. The relevant columns already exist (`company_sources.priority`, `company_sources.last_checked_at`, `company_technologies.mention_count`, `companies.confidence_score`, `companies.last_verified_at`) precisely so this process has somewhere to store its output once it is built.

## How Information Is Verified

Every fact in this module is expected to satisfy one rule: **no fact is recorded without a `source_id` pointing at the `company_sources` row that supports it.** Verification is therefore mostly a matter of:

1. Confirming the cited source still says what it was recorded as saying (re-checked periodically — see "How Outdated Information Is Handled" below).
2. Where a fact is claimed by more than one source, confirming the sources agree, or resolving disagreement using source priority (below).
3. Preferring facts corroborated by an independent second source over a single-source claim, where practical — e.g. a technology seen in both `github` and a `technical_blog` is stronger evidence than either alone.

## Which Sources Have Higher Priority

`company_sources.priority` is a per-row value (not a hardcoded global constant), so priority can be tuned per company or per fact where a genuine reason exists. The recommended default ordering, from highest to lowest priority, reflects how hard each source is to misrepresent:

| Rank | Source | Reasoning |
|---|---|---|
| 1 | GitHub | Real, running code — the hardest source to misrepresent. |
| 1 | Public Documentation | First-party technical documentation, written for other engineers, not marketing. |
| 2 | Official Website | First-party, authoritative for identity facts (name, industry, HQ), but more marketing-oriented for technical claims. |
| 2 | Careers Page | First-party and structured, authoritative for departments/roles. |
| 2 | Academy | First-party, but curated for teaching rather than for describing current internal practice — good for technology signal, weaker for org-structure facts. |
| 3 | LinkedIn Company | Third-party structured directory, generally reliable for size/industry, self-reported by the company though. |
| 3 | LinkedIn Jobs | Structured and current, but written by recruiting/HR, not engineering. |
| 3 | Job Descriptions (other boards) | Same reasoning as LinkedIn Jobs. |
| 4 | Technical Blogs | First-party but editorial — useful context, but can describe past or exploratory technology choices, not necessarily current production use. |
| 4 | Conference Talks | First-party, but a snapshot in time; a talk from several years ago may no longer reflect current practice. |
| 5 | Other | Anything not covered above; always treated as corroborating evidence, never as the sole source for a fact. |

When two sources disagree on the same fact, the higher-priority source's value is kept, and the disagreement itself is preserved (not silently discarded) via the lower-priority source's row remaining in `company_sources`, still linked to whichever satellite row it was originally cited for, with its own `notes` field available to record the conflict.

## How Duplicate Technologies Are Merged

`company_technologies` is populated incrementally as sources are processed, so the same technology (e.g. "PostgreSQL") can easily be reported by more than one source for the same company. Merging follows this rule:

1. Match candidate duplicates for the same `company_id` by normalized `technology_name` (case-insensitive, trimmed, common-alias-aware — e.g. "Postgres" and "PostgreSQL" treated as the same entry).
2. When a match is found, the existing row is kept rather than a new row inserted, and its `mention_count` is incremented by one for each additional corroborating source.
3. `usage_context` is extended (not overwritten) when a new source adds genuinely new information about how the technology is used.
4. `source_id` on the row reflects the **highest-priority** source that mentioned it, per the ranking above, even if a lower-priority source mentioned it first chronologically.

`mention_count` is therefore a direct, queryable signal of how well-corroborated a given technology is for that company — a technology mentioned once by a single blog post is treated differently from one confirmed across GitHub, the careers page, and three job descriptions.

## How Outdated Information Is Handled

Every `company_sources` row carries `last_checked_at`. A source (and everything it supports) is considered **stale** once it has not been re-checked within a defined recency window (the specific window — e.g. 90 days for fast-moving facts like open roles, longer for slow-moving facts like founding year — is an operational parameter for the collection pipeline to define, not a schema decision).

When a source is found stale:

1. It is re-visited and re-checked rather than assumed to still be accurate.
2. If the underlying page/post no longer exists or no longer supports the fact it was cited for, the fact is **not** silently deleted — it is flagged for review, since a missing source could mean the fact genuinely changed, or could mean the page simply moved. This mirrors the same "never silently guess" discipline used throughout this platform's evaluation work: an uncertain state is recorded as uncertain, not resolved by assumption.
3. `companies.last_verified_at` is only updated once every source contributing to that company's profile has been re-checked, giving a single, honest answer to "when was this whole profile last confirmed accurate," rather than one source's freshness being mistaken for the whole profile's freshness.

## How Confidence Is Calculated

`companies.confidence_score` (0–100) is intended to reflect how well-supported and current a company's overall profile is. It is a function of:

1. **Source coverage** — how many of the ten source types in `DATA_COLLECTION.md` have at least one `company_sources` row for this company. A profile built from three source types is less complete than one built from eight.
2. **Source priority mix** — a profile substantiated mostly by high-priority sources (GitHub, official documentation, careers pages) scores higher than one relying mostly on lower-priority sources (a single conference talk, or "other").
3. **Corroboration** — the proportion of facts (technologies, roles, requirements) supported by more than one source, using `company_technologies.mention_count` as a direct example of this signal.
4. **Recency** — how long it has been since `last_verified_at`, per the staleness handling above; a profile that hasn't been re-checked recently should not carry the same confidence as one just verified.

The exact weighting formula across these four factors is intentionally not fixed by this document or by the schema — `confidence_score` is a plain `decimal(5,2)` column precisely so a future, explicitly-scoped calculation process can populate it without any schema change. What this schema guarantees is that every input that calculation will need (source type, source priority, mention counts, verification timestamps) already has somewhere to live.
