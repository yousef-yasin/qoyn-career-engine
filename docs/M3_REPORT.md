# M3: Precision upgrade report (2026-11-30)

Results are reported separately by evidence type. **No real or consented CVs exist in this
repository yet.** All numbers come from `eval/results/*.json`, and each can be reproduced
with the command listed.

Host: Ryzen 7 7730U, CPU only, 15.4 GB RAM. 2.3–3.8 GiB was free, and commit headroom was
capped because the page file sits on C:, which is nearly full.

## A. Public benchmark: TechWolf ESCO-linked job-ad sentences (CC BY 4.0, English)
`python scripts/bench_linking.py --split test --baseline rrf-small --systems e5-base,rrf:e5-base`

| Test MRR (n) | rrf-small (M2) | **rrf:e5-base (M3)** | Δ, 95% CI (paired bootstrap) |
|---|---|---|---|
| tech (336) | 44.1 | 46.5 | +2.4 [−0.3, 4.9] |
| house (262) | 35.1 | 37.4 | +2.3 [−0.3, 5.0] |
| techwolf (326) | 36.4 | 37.3 | +0.9 [−1.8, 3.6] |

- The system was selected on validation, where it led on every set, and then confirmed on
  test. English is **non-inferior**, but not proven better.
- Calibration was refitted for the new system. Test ECE is 0.013, 0.039 and 0.036.
- Cost: peak RSS is **2.31 GiB** (rrf-small is 1.57 GiB), and latency is 42–77 ms per
  segment (rrf-small is 26–40 ms).
- **Unmeasured:** bge-m3 and bge-reranker-v2-m3. The memory gate refused them because they
  need 5.23 GiB (2 × fp32 weights + 1 GiB) and the host had 2.3–3.8 GiB free. Nothing was
  loaded, so nothing crashed.

## B. Synthetic benchmarks (generated from ESCO; not human data)
| Set | What it tests | Result |
|---|---|---|
| ar-xling (n = 1,000) | Arabic ESCO label against an English-only index | rrf:e5-base **58.4** vs rrf-small 33.2 (Δ **+25.2 [23.1, 27.4]**) |
| ar-heldout (n = 1,000) | Arabic label of a skill whose Arabic label is withheld | English-only index **60.0**. Adding the Arabic labels of the other skills drops it to **5.4** (Δ −54.6 [−57.2, −52.2]). BM25 is 1.25 in either configuration, and light stemming makes no difference. |
| English on the en+ar index | Regression check | tech −0.2 [−2.1, 1.7], house **+3.9 [2.0, 5.8]**, techwolf +1.7 [−0.5, 3.8] |
| occ-synth (n = 300) | Occupation recovery from 5 ESCO skills | bm25 and bm25+onet are identical: R@1 85.0, MRR 88.8. This set contains no technology terms, so it cannot show an O\*NET effect. |

**Decision:** keep the English-only index. Mixing languages in the index causes a strong
same-language bias whenever a user's Arabic wording differs from ESCO's Arabic label. That
risk outweighs the +3.9 English gain on one set. Revisit this with real Arabic CVs.

## C. Developer-authored profiles (n = 5, exploratory)
These 5 `seed_v0` profiles were **written by the developer (Claude) in M1**. They are not
CVs from real people. Three are English and two are Arabic.

| Profile | bm25 rank | bm25+onet rank (λ = 0.5, fixed in advance) |
|---|---|---|
| en-ds-1 (data scientist) | 31 | **5** |
| en-web-1 (web developer) | 3 | **2** |
| en-sw-1 (software developer) | 15 | **6** |
| ar-1, ar-2 | abstain | abstain |

The O\*NET scorer stays **opt-in** (`--scoring bm25+onet`), because its only evidence of
benefit is 3 developer-written profiles. When it is used, each recommendation lists
`onet_tech_matched` and cites O\*NET.

## D. Claude cascade: designed and tested, LLM effect not measured
`python scripts/bench_cascade.py base` runs offline and makes no LLM calls. The table shows
public test data.

| | tech | house | techwolf |
|---|---|---|---|
| P@1 when BM25 and dense agree | 0.70 (n = 47) | 0.88 (33) | 0.71 (34) |
| P@1 when they disagree | 0.29 (289) | 0.18 (229) | 0.20 (292) |
| Trigger rate (disagree) | 86% | 87% | 90% |
| MRR, stage 1 | 45.9 | 36.5 | 36.8 |
| MRR, **oracle ceiling** (upper bound) | 69.7 | 54.2 | 59.2 |
| Gold label in top 10 when triggered | 69% | 49% | 57% |
| Estimated cost per triggered segment, Opus 5.5 | ≥ $0.0020 | ≥ $0.0021 | ≥ $0.0020 |

- The cost estimate uses about 200 input tokens (chars ÷ 3.5) and assumes 60 output tokens.
  It is a **lower bound**, because Opus 5.5 thinking cannot be disabled and is billed as
  output. Per CV it is about 0.87 × segments × $0.002, so roughly ≥ $0.05 for a 30-segment
  CV. **That figure is an estimate, not a measurement.**
- **Not measured:** real LLM accuracy, latency and cost. No `ANTHROPIC_API_KEY` or `ant`
  login was available. `--live` is designed but has not run.
- **Decision:** the cascade stays disabled (`CASCADE_ENABLED = False`). The trigger is not
  selective, the ceiling is bounded by recall@10, and the cost has not been measured.

## E. Data and licences added in M3
- **O\*NET 31.0** (CC BY 4.0, verified 2026-11-30): `occupation_data`, `software_skills`
  and `sample_of_reported_titles`, each with a sha256 manifest.
- **ESCO–O\*NET crosswalk** (v1, Sep-22; ESCO reuse policy). It has 4,253 rows. Only exact
  and close matches are used (1,930 rows). 2,607 of its 2,609 ESCO URIs resolve in v1.2.1,
  and 1,219 ESCO occupations gain O\*NET technology skills.

## Corrections to earlier reports
- M2's STACK.md said the "e5-small process ≈ 0.6 GB". That figure was **not measured**. The
  measured peak RSS of the default engine with e5-small is **1.28 GiB**.
- The seed_v0 "CV cases" are developer-authored profiles, not CVs.
- The e5-base validation run first crashed after printing results, because the bootstrap
  hit older entries that have no per-query scores. It was fixed and re-run, and the
  re-run reproduced the logged numbers exactly.
