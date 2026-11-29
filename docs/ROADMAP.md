# Roadmap

## M0: Setup and audit ✅
Repository, packaging, CI, the source and licensing audit (`docs/SOURCES.md`), and the
architecture.

## M1: Vertical slice ✅
A profile goes through the reused extractor, then the ESCO crosswalk, the occupation
requirements, the evidence-based gap analysis (with abstention), the recommendation and
the citations. It also includes the LLM extractor interface (span-verified), hybrid
retrieval (BM25 + RRF), the metrics and benchmark runner, and the `seed_v0` gold set.

## M2: Grounding coverage and stack audit ✅
- [x] Source-and-stack registry with 33 entries, licence-verified and generated (`docs/SOURCE_REGISTRY.md`)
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

## M4: Real evidence (next)
Goal: replace every synthetic or authored proxy with consented human data, and measure the cascade for real.
- [ ] **Consented CV gold set:** 200+ QOYN CVs, at least 50% Arabic, under a consent and privacy protocol. Two annotators label ESCO skills with spans and the target occupation, and Cohen's κ is reported. Data is stored outside git.
- [ ] Recalibrate on the CV domain. Re-decide the Arabic index (en vs en+ar) and the `bm25+onet` default on real data.
- [ ] **Live cascade run** after credentials and a budget are approved: measured accuracy, latency and cost per CV. Enable it only if MRR or precision gain beats the cost threshold.
- [ ] Arabic segmentation (splitting on the coordinating "و" and the Arabic comma), measured on the Arabic gold set.
- [ ] Run bge-m3 and bge-reranker-v2-m3 on a host with at least 6 GiB free (or after freeing C: so the page file can grow).

## M5: Jordan market layer and service
- [ ] Jordan demand signals, once the ILOSTAT, DoS and MoL licences are verified
- [ ] FastAPI service with precomputed artefacts, caching, metrics, and a QOYN adapter behind a feature flag
