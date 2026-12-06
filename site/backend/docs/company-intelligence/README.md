# Company Intelligence

**Status:** Database foundation only. No backend logic, no API, no UI, and no connection to the live application exist yet. This document describes what has been built (the schema) and what it is for.

## What Company Intelligence Is

Company Intelligence is a new data module for the QOYN platform that stores structured, factual profiles of real companies — built entirely from public information (official websites, careers pages, LinkedIn, GitHub, job postings, technical blogs, conference talks, and public documentation).

A Company Intelligence profile answers, for one company, questions like:

- What does this company actually build or sell (its services)?
- How is it organized internally (its departments)?
- What roles does it hire for, and at what level?
- What technologies does it actually use?
- What soft skills and values does it look for?
- What are its concrete hiring requirements?
- What would a realistic learning path toward a role at this company look like?

None of this is self-reported by the company through a QOYN dashboard (yet) — it is *researched*, the same way a careers advisor or a recruiter would research a company before advising a student about it, except done systematically and stored in a structured, queryable form.

## Why QOYN Needs It

QOYN's existing platform already has a canonical taxonomy of career roles and skills (`career_roles`, `skills`, `role_skills`) and a system for generating learning paths (`learning_paths`). That taxonomy is generic — it describes what a "Backend Developer" or a "Data Scientist" typically needs, in the abstract.

What is missing is the *specific, real-world, employer-grounded* layer: what does **this particular company** actually expect, technically and organizationally, from someone in that role? Two companies with the same job title can have meaningfully different tech stacks, seniority expectations, and hiring bars. Without Company Intelligence, QOYN has no structured way to represent that difference.

## What Problem It Solves

Today, a student preparing for a career has to piece together, by hand, what a real employer in their target field actually wants — reading job postings one at a time, guessing which technologies matter most, and hoping the generic advice they're given lines up with reality.

Company Intelligence solves this by centralizing that research once, per company, so it can be reused for every student interested in that company or in similar roles, instead of every student (or every advisor) repeating the same manual research from scratch.

## How Companies and Students Will Use It (Once Built On Top Of This Schema)

- **Students** will be able to see, for a company they're interested in, a realistic picture of the roles it hires for, the technologies and soft skills it values, and a learning path built specifically around that company's real hiring pattern — rather than a generic, one-size-fits-all path.
- **Companies** will eventually be able to view a dashboard summarizing how their public profile has been interpreted by QOYN (their departments, roles, tech stack, and hiring requirements as QOYN understands them), and — in a future phase — correct or confirm that profile directly, and see which students are being matched to it.

Neither of these experiences exists yet. This module only creates the place that data will live.

## How It Will Be Expanded in the Future

This schema is intentionally the first, foundational layer. Later phases (each their own, separately scoped piece of work) are expected to add:

1. A **collection pipeline** that actually populates `company_sources` and the satellite tables from the public sources named in `DATA_COLLECTION.md`.
2. A **validation and confidence process** (`DATA_VALIDATION.md`) that keeps the collected data trustworthy over time.
3. A **matching layer** that connects `company_paths` / `path_skills` to student profiles for recommendations.
4. A **company-facing dashboard** for companies to review and confirm their own researched profile.
5. Additional companies, added purely as new rows — see `FUTURE_EXPANSION.md` for why no schema change is needed to grow from a handful of companies to thousands.

See `ARCHITECTURE.md` for the complete intended end-to-end flow, and `DATABASE_SCHEMA.md` for exactly what has been built so far.
