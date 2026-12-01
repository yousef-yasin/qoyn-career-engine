# Stack decisions (evidence-backed)

Each decision cites a measurement in `eval/results/`, or is marked **unmeasured**.
The rule is to add a component only if it beats the simpler alternative on a
reproducible benchmark. The full catalogue of candidates is in
[SOURCE_REGISTRY.md](SOURCE_REGISTRY.md).

## 1. Skill vocabulary: full ESCO v1.2.1 (13,939 skills, 3,039 occupations)
- **Why:** it is the only authoritative taxonomy with Arabic preferred labels for 100% of
  skills and occupations, it links to ISCO-08, and its licence allows commercial reuse
  with attribution.
- **Measured coverage of the dump:** English alternative labels 99.9%, descriptions 100%,
  `broader` links 100%, and essential skills listed for 100% of occupations (22.2 on
  average). **Arabic alternative labels: 0.1%.** This limits Arabic recall.
- **Reproducibility:** `scripts/fetch_esco_full.py` is version-pinned and resumable, and
  it writes a sha256 manifest. The dumps are not committed (about 9.5 MB); the
  manifests are.

> **M4 update:** linking now uses a per-link calibrated threshold (linking/scored.py), Arabic/English
> segmentation, same-span de-duplication and an ambiguous-alias filter. See [M4_REPORT.md](M4_REPORT.md).
>
> **M3 update:** the default linker is now **RRF(BM25 + multilingual-e5-base)**, with a
> memory-gated fallback to e5-small and then to lexical-only. See [M3_REPORT.md](M3_REPORT.md).
> The section below is the M2 record.

## 2. Skill linking (M2): RRF(BM25 + multilingual-e5-small)
The benchmark is the TechWolf ESCO-linked job-ad sentences (CC BY 4.0), plus a synthetic
Arabic→ESCO cross-lingual set built from ESCO's parallel labels (seed 13, n = 1,000).
The table shows MRR on the test split.

| System | tech (336) | house (262) | techwolf (326) | ar-xling (1,000) | ms/query (CPU) |
|---|---|---|---|---|---|
| BM25 (labels) | 34.8 | 25.0 | 23.5 | 1.5 | 11 |
| multilingual MiniLM-L12 | 36.0 | 25.6 | 23.6 | 32.8 | 11 |
| multilingual-e5-small | 33.2 | 26.7 | 31.4 | 33.2 | 12 |
| RRF(BM25 + MiniLM) | 43.6 | 36.4 | 31.7 | 33.2 | 24 |
| **RRF(BM25 + e5-small)** | **44.1** | 35.1 | **36.4** | 33.2 | 26 |

- Hybrid beats BM25 on every set. The paired-bootstrap 95% CIs on the MRR difference
  are tech +9.2 [5.9, 12.7], house +10.1 [7.2, 13.4], techwolf +13.0 [9.9, 15.9], and
  ar-xling +31.6 [29.2, 34.4].
- e5-small RRF and MiniLM RRF tie on tech, house and ar-xling (the CIs include 0). e5-small
  RRF is better on techwolf, the set with no validation split, by +4.7 [1.7, 7.8].
- **Selection caveat:** validation (n = 135) preferred MiniLM, because it was too small to
  separate the two. The final choice used the test-set techwolf result, which is disclosed
  here. The next model selection will use a larger validation pool.
- **Unmeasured:** multilingual-e5-base, bge-m3 and the bge-reranker-v2-m3 cross-encoder.
  Their run was stopped by host memory pressure (16 GB RAM, CPU only). They stay
  candidates until they are measured.
- **No vector database.** 13,939 × 384 float32 is 21 MB in memory, and a brute-force dot
  product takes milliseconds. pgvector or similar is justified only for the RAG document
  corpus or above roughly 1M vectors.

## 3. Confidence: rank-calibrated probabilities
P(correct | rank) is fitted on validation and evaluated on test.

| Test set | ECE, fixed prior 0.6 | ECE, calibrated |
|---|---|---|
| tech | 0.510 | **0.013** |
| house | 0.527 | **0.030** |
| techwolf | 0.526 | **0.029** |

The top-1 link is correct only 35% of the time, so one semantic mention is weak evidence,
and the engine says so. Several mentions combine (noisy-OR).

## 4. Occupation ranking: BM25-style scoring over essential-skill lists

| Scorer | synthetic R@1 | synthetic MRR | seed-real ISCO-4 R@10 (n = 5) |
|---|---|---|---|
| coverage | 72.3 | 80.3 | 80 |
| idf-coverage | 69.0 | 78.7 | 80 |
| **BM25-style** | **85.0** | **89.0** | 80 |

The synthetic set is optimistic, because its profiles reuse ESCO labels. Use it for
relative comparison only. On real seed CVs, exact-occupation recall@10 is 20% (1 of 5).
The engine finds the right ISCO-4 occupation family, not the fine-grained ESCO occupation.

## 5. LLMs: interface ready, not on by default (unmeasured)
`LLMExtractor` accepts any model and keeps only span-verified mentions. The plan is a
cascade: Claude is called only for segments where the hybrid linker has low confidence,
measured against the same benchmarks for cost and accuracy. Arabic-specific open models
(Falcon-H1-Arabic, Jais 2, ALLaM) are tracked, but their licences are unverified, and
HELM Arabic 2026 ranks them below general models. They are evaluated only if data
residency requires self-hosting.

## 6. Production engineering (measured on CPU, laptop class)
- **Cold start is 24 s** (ESCO load, BM25 index, embedding cache read). Load once per
  worker and ship precomputed embeddings as a build artefact.
- **Latency per CV:** recommend over 3,039 occupations takes 0.35 s, and analyze takes
  0.14 s.
- **Memory (measured in M3, peak RSS):** 1.28 GiB with e5-small and 2.31 GiB with e5-base.
  M2's "≈ 0.6 GB" figure was not measured, and it was wrong. Every model load now goes
  through `runtime/resources.check_model`, which needs 2 × fp32 weights + 1 GiB free in
  both physical and commit memory.
- **Degraded mode:** without the semantic extra (torch), the engine runs lexical-only and
  says so in every response.
- **Caching:** embeddings are keyed by model and document-set hash (implemented). Profile
  evidence can be cached by text hash (planned), and cache keys never contain PII.
- **Privacy:** CV text is never persisted or logged. Any LLM API use needs consent and a
  DPA review first.
- **Observability (planned):** structured logs without PII, plus latency, abstention
  rate, degraded-mode rate and calibration drift on a labelled sample.
