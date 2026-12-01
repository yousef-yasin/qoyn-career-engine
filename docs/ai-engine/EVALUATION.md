# Evaluation, metrics and known failure cases

This engine does **not** claim any fixed accuracy. It reports measured metrics on a named
gold set, along with that set's size and composition.

## Metrics
| Metric | What it measures | Where |
|---|---|---|
| Micro precision, recall and F1 | Skill extraction against gold canonical skills | `metrics.micro_prf` |
| ECE (10 bins) | Whether skill confidence matches the observed hit rate | `metrics.expected_calibration_error` |
| Recall@1, Recall@3, MRR, nDCG@k | Occupation ranking against the gold occupation | `metrics.*` |
| Citation validity | Share of claims whose evidence all cites a *selected* source and has a locator | `metrics.citation_validity` |
| Abstention rate | Share of analyses that return `insufficient_evidence` | benchmark |
| Assessability | Share of occupation requirement weight the engine can detect at all | per response |

Run it with `qoyn-career eval eval/authored/seed_v0.jsonl`.

## Baseline: `seed_v0` (8 hand-written cases, lexical extractor, 2026-11-29)
`seed_v0` is a **smoke-test set and is not representative**. Use these numbers to catch
regressions, not as performance claims.

| Metric | Value |
|---|---|
| Micro precision | 1.00 |
| Micro recall | 0.81 |
| Micro F1 | 0.90 |
| ECE | 0.36 (under-confident: the priors are 0.45–0.60 but precision is 1.0) |
| Recall@1 / Recall@3 / MRR (5 cases) | 0.40 / 0.80 / 0.58 |
| Citation validity | 1.00 |
| Abstention rate | 1.00 (see F1 below) |

## Known failure cases
| ID | Failure | Cause | Planned fix |
|---|---|---|---|
| F1 | **Every real ESCO occupation abstains.** Only 1–6% of requirement weight is assessable. | ESCO describes occupations in broad competences ("use databases", "analyse big data"), while the reused taxonomy is technology-level. The crosswalk is exact-only (22 of 73 ids). | Ingest the ESCO skill hierarchy, add competence-level detection, and do LLM-assisted mapping with human review (M2) |
| F2 | Implicit skills are missed ("trained transformer models" does not yield NLP or deep learning) | Lexical matching only | LLM extractor with span verification (M3) |
| F3 | Arabic skill phrases are missed ("الأمن السيبراني", "تحليل البيانات") | The reused taxonomy has English aliases only | Import ESCO Arabic labels and alternative labels into extraction (M2) |
| F4 | Ranking favours occupations with more technology-level requirements | The score multiplies by assessability | Fix after F1. Evaluate on a ranking set of 50 or more cases. |
| F5 | Confidences are miscalibrated | The priors are hand-set | Fit strengths on a labelled set of 200 or more mentions, with an ECE target ≤ 0.10 |
| F6 | No proficiency level, only presence | Not modelled yet | Use O\*NET level ratings plus profile signals |
| F7 | A self-declared skill is treated as evidence (strength 0.5) | No verification of claims | Use QOYN assessment and project evidence as stronger kinds |

## Gold-set roadmap
- `seed_v0` (8 cases) is a regression guard and runs in CI.
- `v1` will have 200 or more **real, consented, anonymised** QOYN profiles, half Arabic.
  Each will be labelled by two annotators, with Cohen's κ reported.
- `v1` targets, set before measuring: extraction F1 ≥ 0.85 (en) and ≥ 0.75 (ar),
  ECE ≤ 0.10, citation validity = 1.0, and Recall@3 ≥ 0.70.

## M2 benchmarks (reproducible; see [STACK.md](STACK.md) for tables)
| Benchmark | Command | Result file |
|---|---|---|
| ESCO skill linking (TechWolf tech/house/techwolf, CC BY 4.0) plus synthetic Arabic→ESCO | `python scripts/bench_linking.py --split test --systems bm25,e5-small,rrf-small` | `eval/results/linking_test.json` |
| Calibration (fit on validation, ECE on test) | `python scripts/calibrate_linker.py rrf-small` | `src/qoyn_career/data/calibration_rrf-small.json` |
| Occupation ranking (synthetic plus seed-real) | `python scripts/bench_occupations.py` | `eval/results/occupations.json` |

### New and updated failure cases
| ID | Failure | Status |
|---|---|---|
| F1 | Real ESCO occupations were 100% abstention, because of the exact crosswalk | **Fixed**: semantic linking over all 13,939 skills plus hierarchy evidence. Abstention now depends only on evidence volume (fewer than 3 linked skills). |
| F5 | Miscalibrated confidence | **Fixed for semantic links**: test ECE is 0.013–0.030. Lexical priors are still hand-set. |
| F8 | Top-1 linking precision is about 35%, and MRR on real job-ad sentences is 35–44 | Open. Next steps: a cross-encoder reranker (unmeasured) and an LLM cascade. |
| F9 | Real CVs: exact ESCO occupation R@10 is 20% (n = 5), against 80% at ISCO-4 family level | Open. Report the family plus top occupations, and build a gold set of real CVs. |
| F10 | Arabic-only profile abstains (`ar-2`) | Open. ESCO has only 0.1% Arabic alternative labels. Index the Arabic preferred labels and measure on an Arabic gold set. |
| F11 | Benchmarks cover job ads, not CVs | Open. All calibration is on the job-ad domain, and a CV-domain gold set is needed. |

## M3 updates (details in M3_REPORT.md)
| ID | Failure | Status |
|---|---|---|
| F8 | Linking precision is low | Partly addressed: e5-base. The reranker is unmeasured (memory), and the cascade is designed but unmeasured (no credentials). |
| F9 | Exact occupation recall on real CVs | Opt-in O\*NET scorer improves 3 developer-authored profiles. Still no real CVs. |
| F10 | Arabic | Cross-lingual retrieval +25.2 MRR (synthetic). Arabic-only authored profiles still abstain (segmentation). |
| F12 | Mixing Arabic labels into the index | **New:** −54.6 MRR on held-out Arabic (synthetic). English-only index kept. |
| F13 | The cascade trigger is not selective | **New:** 86–90% of segments would be sent to the LLM. |
