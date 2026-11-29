# Source and licensing audit

This audit was done on **2026-11-29**. The machine-readable registry is
`src/qoyn_career/data/sources.json`. Only sources with status **selected** can back
claims shown to users, and `citation_validity` enforces this.

| Source | Licence (as verified) | Arabic | Status | Use |
|---|---|---|---|---|
| **ESCO v1.2.1** (European Commission) | Commission Decision 2011/833/EU. Free reuse, including commercial, on three conditions: acknowledge the source, don't distort the meaning, and the Commission accepts no liability. | **Yes**, full labels, portal and API since v1.0.2 | **selected** | Primary skill and occupation ontology, Arabic labels, and the essential/optional links between occupations and skills |
| **O\*NET 30.3** (USDOL/ETA) | **CC BY 4.0**, covering the downloadable DB files only. Attribution must name the version. Use "includes information from the O\*NET 30.3 Database", not "includes O\*NET". Web Services and Career Exploration Tools have separate licences, and some content has third-party exceptions. | No | **selected** (connector in M2) | Importance and level ratings, technology skills, tasks. Crosswalk to ESCO via ISCO↔SOC. |
| **ILOSTAT**, Jordan profile (ILO) | CC BY 4.0. Verify per dataset before ingest. | No | **selected** | Jordan indicators by ISCO occupation group |
| **Jordan DoS**: Employment and Unemployment Survey, JLMPS 2025 | **Unverified.** JLMPS microdata comes through ERF registration terms. | Yes | candidate | Authoritative demand-side context for Jordan |
| **Jordan Ministry of Labour**: National Labour Market Indicators 2019–2023, plus the LMIS pilot (Dec 2025, .Stat Suite) | **Unverified** | Yes | candidate | National indicators. The future LMIS API is the preferred Jordan feed. |
| **opendata.gov.jo**, including legacy NCHRD/Al-Manar | Jordanian Open Data License (per dataset) | Yes | candidate | Historical only. No current Al-Manar series or API was found. |
| **ETF Jordan reports** | EU reuse policy (verify per publication) | No | candidate | Qualitative RAG corpus on skills demand in Jordan |
| Lightcast Open Skills | Proprietary API terms (*not re-verified this session*) | No | deferred | Commercial enrichment after licence review |
| SFIA 9 | Product use needs a licence (*not re-verified this session*) | Partial | deferred | ICT proficiency levels |

## Rules
1. A source moves from **candidate** to **selected** only after its licence page is read and recorded here, with the date.
2. Every ingested artefact records the source id, version and retrieval time (see `esco_sample.json`).
3. The attribution strings in `sources.json` are shipped in every API response (`citations`).
4. User profiles are evidence, not a source dataset. They are never committed or logged.

## Why ESCO is primary and O\*NET secondary
ESCO is the only authoritative taxonomy with **native Arabic labels**, and it is keyed to
ISCO-08, which Jordan's DoS and ILOSTAT report against. O\*NET adds what ESCO lacks:
quantitative importance and level ratings, plus dense technology-skill lists. It can join
ESCO through the official ISCO↔SOC crosswalk.

## References
- ESCO download and versions: https://esco.ec.europa.eu/en/use-esco/download · languages: https://esco.ec.europa.eu/en/escopedia/esco-languages · FAQ (reuse): https://esco.ec.europa.eu/en/about-esco/faq
- Commission Decision 2011/833/EU: https://eur-lex.europa.eu/eli/dec/2011/833/oj
- O\*NET database licence: https://www.onetcenter.org/license_db.html · database: https://www.onetcenter.org/database.html
- ILOSTAT Jordan: https://ilostat.ilo.org/data/country-profiles/jor/
- Jordan MoL indicators: https://mol.gov.jo/ · LMIS pilot: https://en.ammonnews.net/article/87829 · ILO LMIS note: https://www.ilo.org/resource/news/jordan-holds-technical-knowledge-transfer-workshop-labour-market
- ETF, Unemployment in Jordan: https://www.etf.europa.eu/en/node/332 · Jordan open data: https://opendata.gov.jo/
