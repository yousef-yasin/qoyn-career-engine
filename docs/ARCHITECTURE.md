# Architecture

```
            declared skills ("py, Django، postgres")       profile text (CV / bio)
                         │                                         │
                         ▼                                         ▼
              Taxonomy.split_and_resolve                 SkillExtractor.extract
              (aliases, Arabic comma)                    (token-boundary regex,
                         │                                longest alias wins, evidence)
                         └──────────────┬──────────────────────────┘
                                        ▼
                             canonical skill ids
                                        │
                     RoleCatalog ──►  SkillGapAnalyzer  ◄── Taxonomy graph
                   (weighted reqs)      │                  (implies / related)
                                        ▼
               coverage · gap · readiness band · matched / partial / missing
                          · learning priorities · role ranking
```

## Components

| Module | Responsibility |
|---|---|
| `taxonomy.py` | Canonical `Skill` records, alias index, `implies` closure (transitive, e.g. Next.js → React → JavaScript) and symmetric `related` neighbours. It validates on load: a duplicate alias or an unknown reference raises an error. |
| `extraction.py` | One compiled alternation regex over all non-ambiguous surface forms, sorted longest first. Matches respect token boundaries, so `java` never fires inside `javascript`, `c++`/`c#`/`node.js` work, and hyphen and space variants are equivalent. |
| `roles.py` | `RoleProfile` with `Requirement(skill_id, importance, weight)`. The importance weights are core = 3, important = 2, nice_to_have = 1, and you can override them per requirement. |
| `gap.py` | Credit per requirement: exact or implied = 1.0, related = 0.5, missing = 0. Coverage = Σ credit·weight / Σ weight. Bands: `beginner` < 0.40 ≤ `developing` < 0.65 ≤ `nearly_ready` < 0.85 ≤ `job_ready`. |
| `cli.py` | `qoyn-skills extract | gap | rank | roles`. Output is JSON. |

### Ambiguous aliases

Some skill names are ordinary words or single letters: `C`, `R`, `Go`, `TS`, and `CV`
(a résumé, or computer vision). These are listed under `ambiguous_aliases`. They resolve
when a student declares them explicitly in a skill list, but they are **never** extracted
from prose.

## Integration contract with QOYN (planned, milestone 3)

The legacy endpoint is `POST /skill-gap/analyze` in `utbn-backend/ai-service/app.py`,
which `student_skill_gap_analyze.php` calls. It takes the request
`{user_id?, target_role_key?, student_skills[]}`.

`SkillGapAnalyzer.analyze()` returns every key the legacy response had: `ok`, `user_id`,
`target_role_key`, `student_skills`, `required_skills_count`, `matched_skills[]`,
`missing_skills[]`, `coverage_score`, `gap_score` and `top_missing_skills`. Items in
`matched_skills` and `missing_skills` still carry `skill_name` and `weight`. The additive
fields are `partial_skills`, `readiness_band`, `core_missing`, `learning_priorities`,
`detected_skills`, `unrecognized_skills` and `taxonomy_version`.

The DB lookups (`user_skills`, `user_selected_role`, `role_required_skills`) stay on
the QOYN side. A thin adapter will fetch rows and pass plain lists into this engine.
This keeps the engine DB-free and testable.
