# QOYN Skill Intelligence

Skill extraction, normalization and gap-analysis engine for the
[QOYN](https://github.com/yousef-yasin/qoyn-platform) AI career-readiness platform.

It answers three questions about a student:

1. **What skills do they have?** Canonical skills from a declared list and/or free text (CV, bio).
2. **How far are they from a target role?** Weighted coverage, readiness band, and matched, partial and missing skills.
3. **What should they learn next?** Learning priorities ranked by the remaining weighted gap.

The engine is pure Python with **zero runtime dependencies**. It is deterministic and
explainable: every detected skill carries text evidence, and every match says *why* it matched.

## Quick start

```bash
pip install -e ".[dev]"
pytest

qoyn-skills roles
qoyn-skills extract "Built REST APIs with FastAPI and deployed with Docker on AWS"
qoyn-skills gap --role ml_engineer --skills "python, postgres, tensorflow"
qoyn-skills gap --role data_analyst --file my_cv.txt
qoyn-skills rank --skills "html, css, react, typescript"
```

```python
from qoyn_skill_intelligence import SkillGapAnalyzer

result = SkillGapAnalyzer().analyze(
    "fullstack",
    student_skills=["html", "css", "postgresql"],
    profile_text="Built a Laravel app with a React frontend.",
)
result["coverage_score"], result["readiness_band"], result["learning_priorities"]
```

## Layout

```
src/qoyn_skill_intelligence/
  taxonomy.py    canonical skills, aliases, implies/related graph
  extraction.py  free-text -> skills with evidence spans
  roles.py       role profiles with weighted requirements
  gap.py         gap analysis, readiness bands, role ranking
  cli.py         `qoyn-skills` command
  data/          taxonomy.json, roles.json (versioned seed data)
docs/            architecture, legacy analysis, roadmap
tests/           pytest suite
```

## Ground rules

- **The original QOYN project (`qoyn-platform`) is read-only reference.** Never modify it from here.
  Integration happens through the API contract described in `docs/ARCHITECTURE.md`.
- Skill data changes go through `data/*.json` and must keep the test suite green.
  The loaders reject duplicate aliases and dangling references.

See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md), [docs/LEGACY_ANALYSIS.md](docs/LEGACY_ANALYSIS.md)
and [docs/ROADMAP.md](docs/ROADMAP.md).
