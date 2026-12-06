# Company Profile — Estarta Solutions

**Status:** First complete Company Intelligence profile. All data below is inserted into the `companies` (id `1`), `company_sources`, `company_services`, `company_departments`, `company_roles`, `company_technologies`, `company_soft_skills`, and `company_hiring_requirements` tables in `db/utbn_db (67).sql`. Nothing was inserted into `company_paths` or `path_skills`, per this phase's scope. No frontend, backend, or existing database schema was modified — this phase only appended data-dump statements to the same SQL file the Company Intelligence tables were originally created in.

This document does not classify roles into stacks (e.g. "Full Stack," "Backend"), does not build a learning path, and does not perform any AI analysis of the collected data — it is a factual record of what was collected, from where, and how.

---

## 1. Company Overview

**Estarta** — publicly known interchangeably as **Estarta Solutions**, the name this profile uses per the task's naming — is a multinational ICT company founded in **1991**, headquartered in **Amman, Jordan**. It is classified on LinkedIn as **"IT Services and IT Consulting"**, with a reported employee count of **1,001–5,000** (mapped to this schema's `company_size` enum as `large` — see the note on this mapping in Section 9).

The company describes itself as delivering "innovation through networking, software, collaboration, analytics, [and] consultancy," positioning itself as a partner that becomes "a true extension of your team, delivering scalable, high-quality ICT services." It operates from **ten locations** (Amman, Athens, Bangalore, Bucharest, Cairo, Dallas, Dubai, Krakow, Lisbon, and Riyadh) across **eight or more countries**, reports over **1,800 ICT professionals**, and holds **ISO/IEC 27001** certification. Two independent sources (LinkedIn and the Jordan ICT Association directory) both confirm the 1991 founding year, giving this the strongest possible corroboration level used in this profile.

The company's own site currently lives at `https://www.estarta.com/`; the older domain `estartasolutions.com` (referenced in several third-party directories) was found to be under construction / not actively serving content at the time of research, and was therefore not used as a source.

Major named clients found in third-party sources include Cisco Systems, Microsoft, American Express, Saudi Electricity Company, and the Central Bank of Jordan. (Client names are background context only — this schema has no table for client relationships, so they were not inserted into the database.)

---

## 2. Services Collected (16 rows in `company_services`)

Collected directly from Estarta's own **Services** and **Products** pages, organized into four `service_category` groupings that mirror the company's own site structure:

**Network Professional Services** (5): Routing & Switching; Network Security Solutions (NGFW, content/email/web security, AAA/Cisco ISE access control, VPN/DMVPN); Collaboration Solutions (VOIP, IP Contact Center, video, telepresence); Wireless Solutions (RF design, Wi-Fi integration); Server Virtualization (data center design, compute infrastructure).

**Technical Consulting Services** (3): Development & Engineering (frontend/backend/full-stack development, UI/UX, PM); Business Operations Consulting (BA, QA testing, staff augmentation, managed services); Content & Data Services (technical writing, data engineering).

**Cybersecurity** (1): Cybersecurity Services — penetration testing, SOC services, GRC, training and awareness.

**Training** (1): Estarta Academy Training Programs.

**Products** (6, from the dedicated Products page): **A4SADAD** (accelerates bank/biller integration with Saudi Arabia's SAMA-SADAD network); **B4Fawateer** (accelerator for the eFAWATEERcom "Switch Web Services" integration across Middle East banks); **A4Fawateer** (API integrating Jordanian billers/banks with the Central Bank of Jordan-owned eFAWATEERcom network); **Electronic Correspondence System (ECS)** (enterprise document management/workflow); **Customer Complaint System (CCS)** (complaint management and regulatory compliance); **HRMS** (human resources management suite).

---

## 3. Departments Collected (6 rows in `company_departments`)

Derived from Estarta's own service-line structure (not guessed or invented): **Network Professional Services**, **Cybersecurity Services**, **Technical Consulting Services**, **Customer Support Services** (sourced from the Jordan ICT Association directory's explicit listing of "Customer Support Services" and "Asset Management" as offerings), **Human Resources** (sourced directly from a real HR job posting's own "Human Resources" job-function tag), and **Estarta Academy**.

These six were chosen because each is either an explicitly named division on Estarta's own site, or is directly evidenced by a real job posting's own department tag — no department name was inferred without a citable source.

---

## 4. Roles Collected (12 rows in `company_roles`)

Original publicly-found role titles are preserved verbatim. One duplicate was identified and merged (see below).

| # | Role Title (as found) | Location | Detail Level |
|---|---|---|---|
| 1 | Security Operations Specialist (SOC Engineer) | Riyadh, Saudi Arabia | Full posting |
| 2 | Network Security Engineer | Riyadh, Saudi Arabia | Full posting |
| 3 | Information Technology Asset Manager | Riyadh, Saudi Arabia | Full posting |
| 4 | Customer Service Representative | Athens, Greece | Full posting |
| 5 | HR & Admin Officer | Athens, Greece | Full posting |
| 6 | Network Engineer | Jordan (Estarta's own careers page) | Title only |
| 7 | Graphic Designer | Egypt team | Title only |
| 8 | Software Engineer - Android | — | Title + 18-month contract length only |
| 9 | Software Engineer - Frontend | — | Title + 18-month contract length only |
| 10 | Network Operations Engineer | Pretoria, South Africa | Title only |
| 11 | Enterprise Engineer | India | Title only |
| 12 | Data Center Engineer | India | Title only |

**Duplicate merge:** Estarta was found to have separately posted the same underlying role under two titles for the same Riyadh location — "Security Operations Specialist (SOC Engineer)" and "Security Operations Center (SOC) Engineer." These were merged into a single row (role `1`), with the alternate title recorded in its `description` field rather than inserted as a second row, per the "merge duplicate roles" rule.

---

## 5. Technologies Collected (30 rows in `company_technologies`)

Grouped into the eight required categories. Every entry is a technology explicitly named in a source; none were inferred from a role title alone (e.g., no framework was assumed for the Android/Frontend engineering roles, since their postings could not be retrieved — see Section 10).

| Category | Count | Examples |
|---|---|---|
| Programming Languages | 3 | Python (mentioned in 2 independent postings), PowerShell, Bash |
| Frameworks | 1 | MITRE ATT&CK Framework |
| Databases | 0 | None publicly confirmed — see Section 10 |
| Cloud | 3 | AWS, Microsoft Azure, Google Cloud Platform (each mentioned in 2 independent postings) |
| DevOps | 2 | Ansible, Git |
| Tools | 7 | FortiSOAR, Cortex XSOAR, Tines, Regex, KQL, Microsoft Excel, HRIS |
| Platforms | 14 | FortiSIEM, Splunk, IBM QRadar, FortiEDR, CrowdStrike, Carbon Black, Microsoft Defender, FortiGate Firewalls, Cisco ISE, Cisco Smart Account, Cisco Technologies (general, 3 mentions), Microsoft Technologies (general, 2 mentions), Fortinet Security Solutions (general, 2 mentions), VOIP/IP Telephony Systems |
| Libraries | 0 | None publicly confirmed — see Section 10 |

No technology name appears more than once as a separate row — every repeat mention across sources was merged into that technology's existing row and reflected in its `mention_count`, per this module's duplicate-technology rule (see `DATA_VALIDATION.md`).

---

## 6. Soft Skills Collected (10 rows in `company_soft_skills`)

Collected from the language actually used across job postings and merged where multiple postings named the same underlying skill (e.g., "communication skills" appeared, in some phrasing, in four different postings and was recorded once): Communication Skills (Written & Verbal), Analytical & Problem-Solving Skills, Attention to Detail, Cross-Functional Collaboration & Teamwork, Customer Empathy & Rapport-Building, Composure Under Pressure, Organizational Skills & Time Management, Proactive & Self-Driven Attitude, Mentorship, and Presentation & Trust-Building Communication.

---

## 7. Hiring Requirements Collected (17 rows in `company_hiring_requirements`)

Recorded only for the five roles with a full, independently-retrieved posting (roles 1–5); no requirements were fabricated for the seven title-only roles. Each requirement is tagged with its `requirement_type` (education / experience / certification / language / technical) and whether it was stated as mandatory or preferred:

- **Security Operations Specialist:** 5+ years cybersecurity/SOC experience (mandatory); GCIH/GCIA/Splunk Certified/Fortinet NSE certifications (preferred).
- **Network Security Engineer:** relevant bachelor's degree (mandatory); 2+ years network security experience (mandatory); CCNP Enterprise (mandatory); CCNP Security / Fortinet FCP/FCSS/NSE (preferred).
- **IT Asset Manager:** bachelor's degree (mandatory); 3+ years customer-facing experience (mandatory); advanced English and Italian (mandatory).
- **Customer Service Representative:** 6+ months customer service experience (mandatory); business/languages diploma (mandatory); fluent English (mandatory); additional language proficiency — Italian, Spanish, German, Dutch, Turkish, French, or Russian (preferred).
- **HR & Admin Officer:** BSc in HR Management or related field (mandatory); prior HR/admin experience (mandatory); HRIS familiarity (mandatory); fluent Business English (mandatory).

---

## 8. Every Source Used (21 rows in `company_sources`)

| # | Type | URL | Note |
|---|---|---|---|
| 1 | official_website | estarta.com (homepage) | Live, fully retrieved |
| 2 | official_website | estarta.com/about/ | Live, fully retrieved |
| 3 | official_website | estarta.com/services/ | Live, fully retrieved |
| 4 | official_website | estarta.com/services/products/ | Live, fully retrieved |
| 5 | academy | estarta.com/academy/ | Live, fully retrieved |
| 6 | careers_page | estarta.com/careers/ | HTTP 404 at research time |
| 7 | careers_page | estarta.com/careers/network-engineer/ | HTTP 404; title only, via search index |
| 8 | careers_page | estarta.com/careers/graphic-designer/ | HTTP 404; title only, via search index |
| 9 | careers_page | estarta.com/careers/software-engineer-android/ | HTTP 404; title only, via search index |
| 10 | careers_page | estarta.com/careers/software-engineer-frontend/ | HTTP 404; title only, via search index |
| 11 | linkedin_company | linkedin.com/company/estartasolutions | Live, fully retrieved |
| 12 | linkedin_jobs | Security Operations Specialist posting | Closed listing; full text retrieved |
| 13 | linkedin_jobs | Network Security Engineer posting | Closed listing; full text retrieved |
| 14 | linkedin_jobs | IT Asset Manager posting | Closed listing; full text retrieved |
| 15 | linkedin_jobs | Customer Service Representative posting | Closed listing; full text retrieved |
| 16 | linkedin_jobs | HR & Admin Officer posting | Closed listing; full text retrieved |
| 17 | linkedin_jobs | Network Operations Engineer posting | Search-listing only, not fetched |
| 18 | linkedin_jobs | Enterprise Engineer posting | Search-listing only, not fetched |
| 19 | linkedin_jobs | Data Center Engineer posting | Expired; redirected to generic search page |
| 20 | other | jordanict.com — Estarta profile (2024) | Third-party ICT directory |
| 21 | other | jordanict.com — Estarta profile (2023) | Third-party ICT directory, earlier edition |

No GitHub, public documentation portal (beyond the Products page, already classified as `official_website`), technical blog, or conference talk source was found to exist publicly for this company — see Section 10.

---

## 9. How Every Section Was Extracted

1. **Identity facts** (`companies` row): pulled from the official About page and cross-checked against the LinkedIn Company page and both Jordan ICT Association directory editions. Founding year (1991) and headquarters (Amman, Jordan) are each independently confirmed by two or more sources. `company_size` required a mapping decision: LinkedIn's reported band is "1,001–5,000 employees"; this schema's `company_size` enum only offers `startup/small/medium/large/enterprise`, so — using the convention stated in `DATA_VALIDATION.md`/`DATABASE_SCHEMA.md` (small ≈ 1–50, medium ≈ 51–500, large ≈ 501–5,000, enterprise ≈ 5,000+) — the reported band was mapped to `large`. `confidence_score` (72.50) was computed per `DATA_VALIDATION.md`'s four-factor method: strong source coverage and corroboration on identity facts, offset by five source types never found to exist (see Section 10) and by several roles/technologies that could only be confirmed at title level.
2. **Services and Products**: extracted directly from Estarta's own Services and Products pages, preserving the company's own category structure rather than inventing new groupings.
3. **Departments**: derived only where a division is either explicitly named on the company's own site or explicitly tagged on a real job posting (HR) — never inferred purely from a role title.
4. **Roles**: every role's title is copied verbatim from its source. Where the same role was found posted under two titles, it was merged into one row rather than duplicated. Roles whose original posting could no longer be retrieved were still recorded (title, and any other fact independently confirmable, e.g. contract length), rather than discarded, but were given no fabricated department-level detail beyond what a title and search snippet actually support.
5. **Technologies**: only technology names explicitly present in retrieved text were recorded; `mention_count` was incremented, not duplicated, whenever the same technology reappeared in a second source, per the merge rule.
6. **Soft skills**: extracted from the literal language of job postings, then merged where multiple postings used different phrasing for the same underlying skill (e.g., multiple "communication skills" mentions collapsed into one row).
7. **Hiring requirements**: transcribed directly from the "Required," "Preferred," and "Qualifications" sections of each fully-retrieved posting, tagged as mandatory or preferred exactly as the posting itself distinguished them.
8. **Sources**: every one of the 21 `company_sources` rows corresponds to a URL actually visited during this research session; each satellite-table row's `source_id` points at the specific source that supports it.

---

## 10. What Information Could Not Be Verified

- **No public GitHub organization** was found for Estarta/Estarta Solutions. A repository unrelated to the company itself (a third party's take-home test submission named after Estarta) was found and correctly excluded.
- **No technical blog or conference talk** by Estarta or its engineers was found publicly indexed at the time of research.
- **Five of the twelve careers-page postings** (`Network Engineer`, `Graphic Designer`, `Software Engineer - Android`, `Software Engineer - Frontend`, plus the general careers listing page) returned HTTP 404 at the time of research — their live pages have since been taken down or restructured. Only their titles (and, for the two Software Engineer postings, contract length) survive via search-engine indexing; no specific technology, framework, or detailed requirement could be confirmed for any of these four roles. **In particular, no programming language or framework (e.g. Kotlin, Java, React, Angular) could be confirmed for the Android or Frontend Software Engineer roles** — none was guessed or inserted.
- **Three LinkedIn Jobs postings** (`Network Operations Engineer`, `Enterprise Engineer`, `Data Center Engineer`) were found only as entries in a search-results listing; the `Data Center Engineer` posting's URL has since expired and redirects to a generic job-search page. Only title and location were recorded for these three.
- **No specific database technology** (e.g. a named SQL or NoSQL product) was mentioned in any retrieved source. The `Databases` technology category is therefore intentionally empty rather than populated with a guess.
- **No specific software library** (e.g. a named JavaScript or Python library, as opposed to a language, framework, or platform) was mentioned in any retrieved source. The `Libraries` technology category is therefore intentionally empty.
- **No company logo URL** was confirmed from a source suitable for direct storage; `companies.logo_url` was left `NULL` rather than guessed.
- **Leadership names** (CEO Mutaz H. Nabulsi and others, per the Jordan ICT Association directory) were found but have no corresponding table in this schema and were therefore not inserted anywhere — noted here only for completeness of the research record.

---

## 11. Database Insertion Summary

| Table | Rows Inserted |
|---|---|
| `companies` | 1 |
| `company_sources` | 21 |
| `company_services` | 16 |
| `company_departments` | 6 |
| `company_roles` | 12 |
| `company_technologies` | 30 |
| `company_soft_skills` | 10 |
| `company_hiring_requirements` | 17 |
| `company_paths` | 0 (out of scope for this phase) |
| `path_skills` | 0 (out of scope for this phase) |

All INSERT statements were validated by executing them against a disposable, throwaway database (never the live application database), together with a full foreign-key check, before being appended to `db/utbn_db (67).sql`; that scratch database was dropped immediately afterward. No frontend file, backend logic file, or existing table definition was modified in the course of this work.
