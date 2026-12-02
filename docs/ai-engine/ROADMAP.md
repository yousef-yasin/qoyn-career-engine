# Roadmap

## M0: Setup and audit ✅
Repository, packaging, CI, the source and licensing audit ([SOURCES.md](SOURCES.md)), and the
architecture.

## M1: Vertical slice ✅
A profile goes through the reused extractor, then the ESCO crosswalk, the occupation
requirements, the evidence-based gap analysis (with abstention), the recommendation and
the citations. It also includes the LLM extractor interface (span-verified), hybrid
retrieval (BM25 + RRF), the metrics and benchmark runner, and the `seed_v0` gold set.

## M2: Grounding coverage and stack audit ✅
- [x] Source-and-stack registry with 33 entries, licence-verified and generated ([SOURCE_REGISTRY.md](SOURCE_REGISTRY.md))
- [x] Full ESCO v1.2.1 import (13,939 skills, 3,039 occupations, en + ar), reproducible with a sha256 manifest
- [x] Reproducible linking benchmark (TechWolf, CC BY 4.0) with paired-bootstrap CIs; hybrid RRF(BM25 + e5-small) selected
- [x] Rank calibration (test ECE 0.51 → 0.013–0.030)
- [x] Full-ESCO engine: semantic, lexical and hierarchy evidence, abstention, degraded mode
- [x] Occupation-scoring benchmark; BM25-style scoring selected

## M3: Precision upgrade ✅ (see M3_REPORT.md)
- [x] Memory gate; bge-m3 and the reranker were refused on this host (documented, unmeasured)
- [x] e5-base benchmarked and selected (English non-inferior, synthetic Arabic +25.2 MRR), calibrated, with memory-gated fallback
- [x] Arabic: held-out benchmark; English-only index kept (mixing languages in the index causes same-language bias)
- [x] O\*NET 31.0 and the official ESCO–O\*NET crosswalk with manifests; opt-in `bm25+onet` scorer
- [x] Claude cascade: closed-set, span-verified, disabled by default; offline signal, ceiling and cost estimate (LLM effect unmeasured)

## M4: Evaluation data and Arabic precision ✅ (see M4_REPORT.md)
- [x] Dataset manifest (kind, licence, split, sha256); leakage removal (7 tech test sentences); CIs everywhere
- [x] Arabic and English segmentation; Arabic normalisation variants
- [x] Per-link calibrated linking (AUROC +0.07–0.09, precision +4–7 points); same-span de-duplication; ambiguous-alias filter; evidence types
- [x] Occupation benchmark (exact / family / top-k, disjoint splits) and selective exact-or-family answers
- [x] Human annotation protocol, schema, private-data guard and pipeline (no data yet)
- [ ] bge-m3 and the reranker: still unmeasured (memory gate)

## M5: First real evidence (next)
- [x] External diagnostic on CareerCorpus (no labels): error sources separated, vendor-only mention guard ([EXTERNAL_EVAL.md](EXTERNAL_EVAL.md))
- [x] CareerCorpus annotation tooling: format v1, seeded 80-CV sample with a CV-level dev/test split, validation, agreement, metrics ([annotation/CAREERCORPUS.md](annotation/CAREERCORPUS.md))
- [ ] **Annotate 80 public CareerCorpus résumés** (spans → ESCO skills, occupations; dev/test split first) to split extraction from linking misses ([plan](EXTERNAL_EVAL.md#annotation-plan-next-milestone))
- [ ] **Collect and annotate the consented CV gold set** following [annotation/GUIDELINES.md](annotation/GUIDELINES.md) (200+ CVs, at least 50% Arabic, agreement targets met)
- [ ] On its dev split, refit the link calibrator and `EXACT_MARGIN` on CV text. Decide Arabic index en vs en+ar, the O\*NET default, and evidence-type weights.
- [ ] Report on its test split by language, with CIs. These are the first real-CV numbers.
- [ ] Arabic linking precision: an Arabic-aware calibrator (needs Arabic gold) and Arabic ESCO alternative labels via review
- [ ] bge-m3 and the reranker on a host with at least 6 GiB free; a live Claude cascade only after credentials and budget approval

## M6: Jordan market layer and service
- [ ] Jordan demand signals, once the ILOSTAT, DoS and MoL licences are verified
- [ ] FastAPI service with precomputed artefacts, caching, metrics, and a QOYN adapter behind a feature flag
