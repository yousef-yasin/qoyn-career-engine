# Roadmap

## Milestone 0: Foundation ✅
- Repository layout, packaging (`pyproject.toml`), pytest and a CLI.
- Architecture docs and an analysis of the legacy QOYN skill logic.

## Milestone 1: Core skill analysis ✅ (v0.1.0)
- [x] Canonical taxonomy: 73 skills, aliases, ambiguous aliases, implies/related graph
- [x] Free-text skill extraction with evidence and token-boundary safety
- [x] Weighted role profiles: 8 roles, including the 4 legacy `cv_engine` roles
- [x] Gap analysis with exact, implied and related credit, readiness bands and learning priorities
- [x] Role ranking (best-fit roles for a student)
- [x] Output kept backward compatible with the legacy `/skill-gap/analyze` response
- [x] 56 tests, including regressions for the legacy defects

## Milestone 2: Data and evaluation
- [ ] Sync `roles.json` with the QOYN `role_required_skills` table (export script, read-only)
- [ ] Labelled evaluation set (CV snippet → expected skills) with precision and recall reporting
- [ ] Arabic skill aliases (for example بايثون and تعلم الآلة) and Arabic CV text
- [ ] Proficiency signals (years, "advanced", project evidence) → per-skill level

## Milestone 3: Service and integration
- [ ] FastAPI service exposing `/skill-gap/analyze`, `/skills/extract` and `/roles/rank`
- [ ] QOYN adapter that maps DB rows to engine inputs, behind a feature flag
- [ ] PDF/DOCX ingestion (optional extra dependencies)

## Milestone 4: Semantic layer
- [ ] Embedding fallback for unrecognized skills (nearest canonical skill, with a confidence threshold)
- [ ] Learning-resource mapping (missing skill → QOYN playlists and courses)
- [ ] Market-demand weighting from job postings
