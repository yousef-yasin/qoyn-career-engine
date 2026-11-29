# Roadmap

## M0: Setup and audit ✅
Repository, packaging, CI, the source and licensing audit (`docs/SOURCES.md`), and the
architecture.

## M1: Vertical slice ✅
A profile goes through the reused extractor, then the ESCO crosswalk, the occupation
requirements, the evidence-based gap analysis (with abstention), the recommendation and
the citations. It also includes the LLM extractor interface (span-verified), hybrid
retrieval (BM25 + RRF), the metrics and benchmark runner, and the `seed_v0` gold set.

## M2: Grounding coverage (next)
Goal: lift real ESCO assessability above 40% for the 5 pilot occupations. This fixes
failure F1, which currently abstains 100% of the time.
- [ ] Import the full ESCO v1.2.1 bulk download (CSV/RDF, en + ar), not just the API sample
- [ ] Ingest the ESCO skill hierarchy (`broaderSkill`) and skill groups, so technology skills roll up to competences
- [ ] Add ESCO alternative labels in English and Arabic to extraction (failure F3)
- [ ] Generate crosswalk candidates with retrieval, have a reviewer confirm them, and store them with `review: human`
- [ ] Build an O\*NET 30.3 connector with importance and level ratings, joined via ISCO↔SOC

## M3: LLM understanding and RAG
- [ ] Claude adapter for `LLMExtractor` (structured output, logged prompt and model version)
- [ ] Multilingual dense retriever and reranker; a RAG answerer whose citations are validated against retrieved chunks

## M4: Evaluation at scale
- [ ] `v1` gold set: 200+ consented profiles, 50% Arabic, two annotators, κ reported
- [ ] Calibrate the evidence strengths (ECE ≤ 0.10) and gate CI on the targets

## M5: Jordan market layer and service
- [ ] ILOSTAT and DoS demand signals by ISCO group, once the licences are confirmed
- [ ] FastAPI service, and a QOYN adapter behind a feature flag
