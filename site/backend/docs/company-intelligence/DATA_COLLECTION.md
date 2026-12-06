# Company Intelligence — Data Collection

This document explains exactly how company information is intended to be collected once a collection pipeline is built on top of this schema. **No collection pipeline exists yet** — this document describes the design, not a running process. Every source listed here corresponds exactly to a `source_type` value on `company_sources`.

For each source: what is collected, why it is collected, and where it comes from — plus which tables in `DATABASE_SCHEMA.md` it typically feeds.

---

## 1. Official Website (`official_website`)

- **What is collected:** Company name, description, industry, headquarters location, founding year, logo, and a general summary of what the company does.
- **Why it is collected:** This is the company's own, authoritative description of itself — the natural starting point for every other fact, and the highest-priority source for basic identity information.
- **Where it comes from:** The company's own root domain (about/company pages).
- **Feeds:** `companies`, `company_services`.

## 2. Academy (`academy`)

- **What is collected:** Public training programs, certification tracks, or technical curricula the company itself publishes (many larger companies run a public "Academy," "University," or developer-training program).
- **Why it is collected:** A company's own training content is a strong, self-declared signal of which technologies and skills it considers important — often more explicit and structured than a job posting.
- **Where it comes from:** The company's dedicated academy/training subdomain or program page, where one exists.
- **Feeds:** `company_technologies`, `company_soft_skills`, `path_skills` (indirectly, via curated paths).

## 3. Careers Page (`careers_page`)

- **What is collected:** The list of departments the company organizes hiring around, open role titles, seniority levels, and employment types.
- **Why it is collected:** This is the company's own structured view of its hiring organization — the most direct source for `company_departments` and `company_roles`.
- **Where it comes from:** The company's own `/careers` or `/jobs` page.
- **Feeds:** `company_departments`, `company_roles`.

## 4. LinkedIn Jobs (`linkedin_jobs`)

- **What is collected:** Individual job postings: role title, level, required technologies, required soft skills, and explicit qualifications.
- **Why it is collected:** LinkedIn postings are typically more detailed and more frequently updated than a company's own careers page, and provide the richest source of concrete, checkable requirements.
- **Where it comes from:** The company's LinkedIn Jobs listings.
- **Feeds:** `company_roles`, `company_technologies`, `company_soft_skills`, `company_hiring_requirements`.

## 5. LinkedIn Company (`linkedin_company`)

- **What is collected:** Company size bracket, industry classification, headquarters, and employee-reported specialties.
- **Why it is collected:** LinkedIn's own company classification is a useful, independent cross-check against the company's self-description on its official website.
- **Where it comes from:** The company's LinkedIn Company page.
- **Feeds:** `companies` (cross-checks `company_size`, `industry`).

## 6. GitHub (`github`)

- **What is collected:** Programming languages, frameworks, and tools actually used in the company's public repositories (including open-source projects, sample code, and internal tooling the company has open-sourced).
- **Why it is collected:** This is the most objective, hardest-to-misrepresent evidence of a company's real technology stack — actual code outranks a marketing claim.
- **Where it comes from:** The company's public GitHub organization.
- **Feeds:** `company_technologies` (typically the highest-priority source for this table — see `DATA_VALIDATION.md`).

## 7. Public Documentation (`public_documentation`)

- **What is collected:** API documentation, developer portals, architecture write-ups, or open technical specifications the company publishes.
- **Why it is collected:** Public technical documentation often names specific technologies and infrastructure choices explicitly, and is authored by the company itself.
- **Where it comes from:** A company's developer portal or public documentation site (e.g. `docs.company.com`).
- **Feeds:** `company_technologies`, `company_services`.

## 8. Technical Blogs (`technical_blog`)

- **What is collected:** Engineering blog posts describing real projects, technology choices, and the reasoning behind architectural decisions.
- **Why it is collected:** Engineering blogs tend to explain *why* a technology was chosen and *how* it's used in context — richer signal than a bare keyword list, and useful for the `usage_context` field on `company_technologies`.
- **Where it comes from:** The company's engineering/tech blog.
- **Feeds:** `company_technologies`, `company_services`.

## 9. Conference Talks (`conference_talk`)

- **What is collected:** Publicly recorded or published talks given by the company's own engineers/staff at conferences or meetups, and the technologies/practices discussed in them.
- **Why it is collected:** A public talk by an employee is a first-party technical claim, often more current and specific than static marketing copy, and useful corroboration for facts found elsewhere.
- **Where it comes from:** Conference recordings, conference program pages, and slide decks published by the speaker or the event.
- **Feeds:** `company_technologies`, `company_services`.

## 10. Job Descriptions (`job_description`)

- **What is collected:** Full-text requirements from individual job postings not sourced via LinkedIn specifically (e.g. postings on the company's own site, on aggregator boards, or shared directly) — required technologies, soft skills, and qualifications.
- **Why it is collected:** Job descriptions are the most concrete, checkable statement of what a company actually requires for a specific role, right now.
- **Where it comes from:** Any job posting not already covered by `linkedin_jobs` (company's own site, other job boards).
- **Feeds:** `company_roles`, `company_technologies`, `company_soft_skills`, `company_hiring_requirements`.

---

## General collection principle

Every fact collected from any of the ten sources above is written to its target table (e.g. `company_technologies`) together with a `source_id` pointing at the exact `company_sources` row that supported it. A fact with no traceable source is never recorded — this mirrors the evidence-based discipline already used elsewhere in this platform's evaluation work: a claim is only as good as the citation behind it.

See `DATA_VALIDATION.md` for how conflicting facts from different sources are resolved, and `ARCHITECTURE.md` for where collection sits in the overall flow.
