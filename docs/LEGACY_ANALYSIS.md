# Legacy analysis: QOYN skill logic

The source is `yousef-yasin/qoyn-platform` at commit `d1041c7` (2026-11-29). It was read
only and not modified.

| File | What it does |
|---|---|
| `utbn-backend/ai-service/services/skill_gap_engine.py` | It compares DB-stored student skills with `role_required_skills`. Coverage counts matched skills (every weight is 1). |
| `utbn-backend/ai-service/services/cv_engine.py` | It reads PDF/DOCX text and matches it against a hard-coded list of 22 skills with substring checks plus spaCy NER. It holds 4 hard-coded role requirement lists. |
| `utbn-backend/ai-service/app.py` (`/skill-gap/analyze`) | A thin FastAPI wrapper around `analyze_skill_gap`. |

## Defects addressed by this repo

| # | Legacy behaviour | Impact | Fix here |
|---|---|---|---|
| 1 | `skills_similar` returns True when `a in b`, so `java` matches `javascript` and `c` matches almost anything | Inflated coverage and wrong matches | Exact canonical ids plus an explicit relation graph |
| 2 | `cv_engine` uses `skill in text.lower()` | `java` is detected in "javascript", and `sql` in "nosql" | Token-boundary regex, longest alias first |
| 3 | The alias table has about 13 entries and is duplicated nowhere else | Most real-world spellings miss | A 73-skill taxonomy with aliases, validated on load |
| 4 | Every required skill has weight 1 (`1 AS weight`) | Missing "Git" costs as much as missing "Python" | Core, important and nice-to-have weights |
| 5 | No partial credit (MySQL vs PostgreSQL) and no hierarchy (Django ⇒ Python) | Students are under-credited | `implies` gives full credit and `related` gives 0.5 |
| 6 | The engine opens its own MySQL connection, and `print("DB NAME")` leaks to logs | Hard to test and noisy | A pure engine. The DB stays in an adapter. |
| 7 | Role requirements are hard-coded in `cv_engine` and also stored in DB `role_required_skills` | Two sources of truth that drift apart | One versioned `roles.json` (DB sync planned) |
| 8 | No evidence for detections | Students can't see why a skill was detected | Evidence spans on every mention |
