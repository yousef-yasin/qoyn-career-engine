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
`.cache/` (embeddings) and `.logs/` (optional local run logs) are git-ignored.

Engine documentation: [`docs/ai-engine/`](../../docs/ai-engine/README.md) (index of design,
evaluation, sources and milestone reports).

## Scripts (run from `packages/ai-engine/`)
| Purpose | Script | Writes |
|---|---|---|
| Data | `fetch_esco_full.py skill\|occupation` | `data/esco/v1.2.1/*.jsonl.gz` + manifest |
| | `fetch_onet.py` | `data/onet/31.0/*.csv`, `data/crosswalks/esco_onet.csv` + manifests |
| | `fetch_esco_sample.py` | `src/qoyn_career/data/esco_sample.json` |
| Registries | `build_registry.py` | `src/qoyn_career/data/sources.json`, `docs/ai-engine/SOURCE_REGISTRY.md` |
| | `build_eval_manifest.py` | `eval/datasets.json` (licence, split, sha256) |
| Calibration | `calibrate_linker.py <system>` | `src/qoyn_career/data/calibration_<system>.json` |
| | `fit_link_calibrator.py small\|base` | `src/qoyn_career/data/link_calibrator_*.json`, `eval/results/link_calibration_*.json` |
| Benchmarks | `bench_linking.py` | `eval/results/linking_<split>*.json` |
| | `bench_segmentation.py` | `eval/results/segmentation_<split>_*.json` |
| | `bench_arabic.py` | `eval/results/arabic.json` |
| | `bench_cascade.py` | `eval/results/cascade.json` |
| | `bench_occupations.py` | `eval/results/occupations.json` |
| | `bench_occupations_m4.py` | `eval/results/occupations_m4_<split>*.json` |
| | `bench_authored_m4.py` | `eval/results/occupations_m4_authored*.json` |
| | `bench_engine_guards.py [--only <GUARD>]` | `eval/results/engine_guards_validation[_<guard>].json` |
| Annotation | `annotation_pipeline.py` | private paths outside git only (refuses any git work tree) |
| | `careercorpus_annotation.py sample\|validate\|agreement\|predict\|evaluate` | private paths outside git only; see `docs/ai-engine/annotation/CAREERCORPUS.md` |

Files in `src/qoyn_career/data/` ship with the engine and change scoring; regenerate them only
with validation evidence (see the PR template).

## Ground rules
- Never modify the original QOYN platform or `qoyn-skill-intelligence`. Reuse them through pinned dependencies or APIs only.
- Never add a data source without a licence entry in `docs/ai-engine/SOURCES.md`.
- Never put CVs or personal data in this repository (see the root `.gitignore`).

Contains data from ESCO (v1.2.1), European Commission, reused under Commission Decision 2011/833/EU.
