# Architecture

```
 profile (CV text, declared skills; ar/en)
        │
        ▼
 understanding/          Extractor protocol
   LexicalExtractor  ── reuses qoyn-skill-intelligence (pinned f8095b1)
   LLMExtractor      ── any LLM callable; span-verified, fails closed
   EnsembleExtractor ── union, evidence kept per method
        │  canonical skill ids + Evidence(kind, source, locator, quote, strength)
        ▼
 kg/SkillGraph  ◄── sources/ (registry, licences)  ◄── scripts/fetch_esco_sample.py (ESCO API, pinned v1.2.1)
   occupation ─essential|optional→ ESCO skill;   canonical id ─same_as→ ESCO skill (exact-only crosswalk)
        │
        ▼
 analysis/CareerEngine
   analyze()   → per requirement: demonstrated | not_demonstrated | not_assessable
                 coverage (over assessable), assessability, verdict | abstain,
                 claims with evidence, citations, caveats
   recommend() → occupations ranked by coverage × assessability
   suggest()   → retrieval/HybridRetriever (BM25 + pluggable dense, RRF) → cited candidates
        │
        ▼
 evaluation/   metrics (P/R/F1, R@k, MRR, nDCG, ECE, citation validity, abstention)
               benchmark runner; datasets registered in eval/datasets.json
```

## Design principles
1. **No claim without evidence.** Every "has skill" claim quotes a profile span or a
   declaration. Every "requires skill" claim cites an ESCO URI and version.
2. **Separate "unknown" from "absent".** `not_assessable` means the engine cannot detect
   the skill. `not_demonstrated` means it can detect the skill and found no evidence.
   Neither one is reported as "the person lacks X".
3. **Abstain when evidence is thin.** If less than 10% of the requirement weight is
   assessable, or fewer than 3 requirements are, the verdict is `insufficient_evidence`.
4. **Confidences are priors until calibrated.** The evidence strengths are fixed
   constants (`evidence/model.py`), combined with noisy-OR. ECE is measured on the gold
   set, and the constants are refitted once the labelled set is large enough.
5. **LLMs propose and deterministic code verifies.** An LLM mention survives only if its
   quote occurs verbatim in the input and resolves to a known skill.
6. **Modules are swappable behind protocols.** These include `Extractor`, `Retriever`
   (dense or vector DB), and the `SkillGraph` interface (graph DB or RDF later).

## Reuse boundary
`qoyn-skill-intelligence` provides the canonical taxonomy, alias resolution and lexical
extraction. It is installed as a pinned git dependency and is never vendored or modified.
This repo adds ontology grounding (ESCO/O\*NET), evidence, retrieval, abstention and
evaluation.

## Planned components
| Area | Next step |
|---|---|
| LLM understanding | Provider adapter (Claude), structured output, prompt and version logging, cost limits |
| RAG | Corpus of ESCO descriptions, O\*NET tasks and ETF/ILO reports. The answer generator must cite retrieved chunk ids, and citations are checked against them. |
| Hybrid retrieval | Multilingual embedding retriever (ar/en) next to BM25, then a reranker |
| Knowledge graph | Full ESCO v1.2.1 RDF import, ESCO skill hierarchy (`broader`), O\*NET via ISCO↔SOC |
| Recommendations | Jordan demand weighting (ILOSTAT/DoS by ISCO group), learning paths |
