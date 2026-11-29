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

## M3: Precision (next)
Goal: raise linking MRR on real job-ad sentences above 50 and cut false links.
- [ ] Measure bge-reranker-v2-m3, e5-base and bge-m3 on a host with at least 8 GB free RAM, or in batched runs
- [ ] LLM cascade: run span-verified Claude extraction only on low-confidence segments, measuring cost per CV against the gain in MRR and precision
- [ ] Add ESCO Arabic preferred labels to the index; build an Arabic CV gold set (consented, 2 annotators, κ)
- [ ] O\*NET 30.3 ratings joined through the official ESCO–O\*NET crosswalk (importance-weighted requirements)

## M4: Real-user evaluation
- [ ] `v1` gold set: 200+ consented QOYN CVs, 50% Arabic; recalibrate on the CV domain
- [ ] CI gate on target metrics

## M5: Jordan market layer and service
- [ ] Jordan demand signals, once the ILOSTAT, DoS and MoL licences are verified
- [ ] FastAPI service with precomputed artefacts, caching, metrics, and a QOYN adapter behind a feature flag
