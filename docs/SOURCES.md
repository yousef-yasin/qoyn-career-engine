# Sources and licensing

The full, generated registry of 33 entries (datasets, benchmarks, models and APIs) is in
**[SOURCE_REGISTRY.md](SOURCE_REGISTRY.md)**. Its source of truth is
`scripts/build_registry.py`, which writes `src/qoyn_career/data/sources.json`.

## Rules
1. Only entries that are **selected**, have a **dated licence verification**, and are of
   kind dataset or user data can back user-facing claims. `citation_validity` enforces this.
2. Every ingested artefact records the source id, version, retrieval time and sha256.
3. The attribution strings are shipped in every API response.
4. User profiles are evidence, not a dataset. They are never committed or logged.
5. Share-alike data (UNESCO UIS, CC BY-SA 4.0) is used only as cited facts and is never
   merged into proprietary datasets.
6. Non-commercial licences are rejected: Jina embeddings v3 and Jina reranker v2 are
   CC BY-NC 4.0.

## Key verified facts (2026-11-29)
- **ESCO v1.2.1:** Commission Decision 2011/833/EU allows commercial reuse with
  attribution, provided the meaning isn't distorted. The API's `offset` parameter is a
  page index.
- **O\*NET 30.3:** CC BY 4.0 covers the downloadable files only. Attribution must name the
  version.
- **World Bank:** CC BY 4.0, with no implied endorsement. Indicators that come from UIS may
  carry different licences.
- **TechWolf skill-extraction-tech, house and techwolf:** CC BY 4.0, labelled with ESCO
  v1.1.0. 7 of their gold labels no longer resolve in v1.2.1, and these are excluded and
  counted.
- **Models:** multilingual-e5 is MIT. bge-m3 is MIT. bge-reranker-v2-m3 is Apache-2.0.
  MiniLM-L12 is Apache-2.0. gte-multilingual, arctic-embed-l-v2 and Qwen3-Embedding are
  Apache-2.0. JobBERT-v2 is MIT.
- **An official ESCO–O\*NET crosswalk exists.** It was proposed by AI and validated by
  humans, so it is used instead of building our own.

## Open licence checks (block integration)
- ILOSTAT data API
- Jordan Department of Statistics and the 2025 labour market panel survey
- Jordan Ministry of Labour labour-market information system
- opendata.gov.jo datasets
- ETF publications
- SkillSpan
- ArabicMTEB
- The open Arabic LLMs
- Claude data-processing terms for CVs
