# QOYN Career Engine: AI engine (`packages/ai-engine`)

QOYN Career Engine is an evidence-based skill intelligence and career recommendation
engine for QOYN. This package holds the Python library `qoyn_career` and the `qoyn-career` CLI.
It has no web or UI code; the HTTP API is in [`apps/backend`](../../apps/backend).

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
and an **abstention** when evidence is too thin. No fixed accuracy is claimed. See
[docs/ai-engine/EVALUATION.md](../../docs/ai-engine/EVALUATION.md).

## Quick start (run these from `packages/ai-engine/`)
```bash
pip install -e ".[dev]"          # from the repo root: pip install -e "packages/ai-engine[dev]"
python -m pytest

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

The semantic linker needs about 3.1 GiB of free RAM for `rrf:e5-base`; below that it falls back
to `rrf-small` and then to lexical-only, and names the linker it used in every output.
`QOYN_SKIP_MEMORY_GUARD=1` overrides the check (only if you know the memory is available).

## Layout
```
src/qoyn_career/
  sources/        audited source registry (licences, attribution)
  understanding/  lexical (reused), LLM (span-verified) and ensemble extractors
  kg/             ESCO skill graph and crosswalk
  linking/        segmentation, BM25/e5 linkers, calibration, profile linker
  retrieval/      BM25 + pluggable dense retriever, RRF fusion, Arabic normalization
  evidence/       Evidence and Claim models, noisy-OR combination
  analysis/       gap analysis, abstention, recommendation (esco_engine.py = full ESCO engine)
  evaluation/     metrics, datasets, benchmark runner
  annotation/     annotation tooling (private-data guard)
  runtime/        memory gate for model loading
  data/           sources.json, calibrators, ESCO sample, label deny-list
tests/            engine tests (synthetic / public data only)
scripts/          data fetchers, benchmarks, calibration
data/             ESCO / O*NET / crosswalk downloads (large files are git-ignored)
eval/datasets.json  dataset manifest (kind, licence, split, sha256)
eval/authored/    developer-authored illustrative profiles (NOT real CVs)
eval/results/     benchmark outputs
```
Engine documentation: [`docs/ai-engine/`](../../docs/ai-engine) (SOURCES, SOURCE_REGISTRY, STACK,
ARCHITECTURE, EVALUATION, ROADMAP, milestone reports, annotation guidelines).

## Ground rules
- Never modify the original QOYN platform or `qoyn-skill-intelligence`. Reuse them through pinned dependencies or APIs only.
- Never add a data source without a licence entry in `docs/ai-engine/SOURCES.md`.
- Never put CVs or personal data in this repository (see the root `.gitignore`).

Contains data from ESCO (v1.2.1), European Commission, reused under Commission Decision 2011/833/EU.
