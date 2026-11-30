# QOYN Career Engine

QOYN Career Engine is an evidence-based skill intelligence and career recommendation
engine for QOYN.

> **About this repository.** This GitHub repository now hosts **QOYN Career Engine** on
> `main`. The earlier project, **QOYN Skill Intelligence** (v0.1.0), is preserved with
> its full history (repository renamed from `qoyn-skill-intelligence`; old URLs redirect) on the branch
> [`skill-intelligence`](https://github.com/yousef-yasin/qoyn-career-engine/tree/skill-intelligence)
> and the tag `skill-intelligence-v0.1.0`, both at commit `f8095b1`. The Career Engine
> installs it as a dependency pinned to that exact commit (see `pyproject.toml`). Do not
> delete that branch or tag.

The engine builds on QOYN Skill Intelligence and grounds it in authoritative sources:
**ESCO v1.2.1** (13,939 skills and 3,039 occupations, with Arabic labels), and the
**O\*NET 31.0** database through the official ESCO–O\*NET crosswalk.

Every output carries **evidence** (a quoted profile span or a source URI), a
**confidence** value (calibrated on public held-out data; see the docs), **citations**,
and an **abstention** when evidence is too thin. No fixed accuracy is claimed, and no
real-CV evaluation exists yet. See
[docs/EVALUATION.md](docs/EVALUATION.md).

## Quick start
```bash
python -m venv .venv && .venv/Scripts/activate      # Windows
pip install -e ".[dev]"
pytest

qoyn-career sources
qoyn-career analyze --occupation web_developer --text "JavaScript, CSS, PHP" --lang ar
qoyn-career recommend --text "Python, SQL, statistics"
qoyn-career suggest "machine learning"
qoyn-career eval eval/authored/seed_v0.jsonl
python scripts/fetch_esco_sample.py                 # regenerate the ESCO sample (network)

# Full-ESCO engine (M2)
pip install -e ".[dev,semantic]"
python scripts/fetch_esco_full.py skill && python scripts/fetch_esco_full.py occupation
qoyn-career esco-recommend --text "Built REST APIs in Python with Django. Skills: SQL, Docker" --lang ar
python scripts/bench_linking.py --split test --systems bm25,rrf-small    # reproducible benchmark
```

## Layout
```
src/qoyn_career/
  sources/        audited source registry (licences, attribution)
  understanding/  lexical (reused), LLM (span-verified) and ensemble extractors
  kg/             ESCO skill graph and crosswalk
  retrieval/      BM25 + pluggable dense retriever, RRF fusion, Arabic normalization
  evidence/       Evidence and Claim models, noisy-OR combination
  analysis/       gap analysis, abstention, recommendation
  evaluation/     metrics and benchmark runner
  data/           sources.json, esco_sample.json (ESCO v1.2.1)
eval/datasets.json  dataset manifest (kind, licence, split, sha256)
eval/authored/    developer-authored illustrative profiles (NOT real CVs)
eval/results/     benchmark outputs
docs/             SOURCES, SOURCE_REGISTRY, STACK, ARCHITECTURE, EVALUATION, ROADMAP
```

## Ground rules
- Never modify the original QOYN platform or `qoyn-skill-intelligence`. Reuse them through pinned dependencies or APIs only.
- Never add a data source without a licence entry in `docs/SOURCES.md`.

Contains data from ESCO (v1.2.1), European Commission, reused under Commission Decision 2011/833/EU.
