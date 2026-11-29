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

Run it with `qoyn-career eval eval/gold/seed_v0.jsonl`.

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
