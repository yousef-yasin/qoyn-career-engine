# M4: Evaluation data and Arabic precision (2026-11-30)

**Evidence types are kept separate. No real or consented CVs exist yet.** Every number
comes from `eval/results/*.json`. Thresholds were chosen on validation, and test splits were
evaluated once. All CIs are 95% bootstrap intervals.

## 1. Evaluation quality
- `eval/datasets.json` records kind (`public`, `synthetic`, `authored`, `human`), licence,
  version, split, row count, sha256 and provenance. Loaders verify checksums and refuse a
  mismatch. `.gitattributes` keeps checksummed files byte-identical on every OS.
- **Leakage found and removed:** 7 TechWolf *tech test* sentences also appeared in
  validation (repeated job-ad boilerplate). Every test split is now de-leaked against
  all validation splits. Effect on the default linker's tech MRR: 46.5 → **45.8**
  [41.3, 50.2].
- The developer-authored profiles moved to `eval/authored/`, and every place that lists
  them says "NOT real CVs".

De-leaked public test baseline (TechWolf, MRR):

| System | tech (329) | house (262) | techwolf (326) |
|---|---|---|---|
| BM25 | 35.0 [30.7, 39.4] | 25.0 [20.7, 29.5] | 23.5 [19.8, 27.6] |
| RRF + e5-small | 43.7 [39.4, 48.4] | 35.1 [30.6, 40.2] | 36.4 [32.3, 40.9] |
| **RRF + e5-base (default)** | **45.8** [41.3, 50.2] | **37.4** [32.6, 42.5] | **37.3** [33.1, 42.0] |

## 2. Arabic and English segmentation (synthetic, disjoint skill pools, n = 300 per language)
`segment()` now splits on the Arabic conjunction "و" when it stands alone, when it is
attached to a Latin term, or when it begins a word of 3+ letters (except a fixed stoplist
of words like ويب and واجهة). It also splits on the Arabic comma and semicolon, and on
English lists of 3+ items. The mode was chosen on validation. Test recall vs M3 (rank-only
linking for both):

| Language | M3 recall | M4 recall | Δ [CI] |
|---|---|---|---|
| Arabic | 3.3 | 31.7 | +28.3 [25.8, 31.1] |
| Mixed AR/EN | 30.7 | 61.3 | +30.7 [28.3, 33.2] |
| English | 41.3 | 72.5 | +31.2 [27.8, 34.4] |

The cost: 4.6% of single Arabic ESCO labels are over-segmented. A one-comma English list
("A, B and C") is still not split; that rule was fixed on validation and not changed after test.
Normalisation now also maps Persian-form letters and Arabic-Indic / Eastern digits.
**The Arabic index was not changed.** It stays English-only, per M3's held-out result.

## 3. Skill extraction precision
**Per-link calibrator** (logistic regression on retriever features, fitted on validation
including sentences with no ESCO skill; threshold 0.14). Public test, default e5-base
system:

| | tech | house | techwolf |
|---|---|---|---|
| AUROC, rank-only → per-link | 0.64 → **0.72** | 0.66 → **0.75** | 0.63 → **0.70** |
| ECE | 0.067 → **0.024** | 0.099 → **0.041** | 0.061 → **0.014** |
| Link precision | 19.7 → **25.6** [21.4, 28.8] | 16.6 → **23.9** [18.6, 27.1] | 20.9 → **25.1** [20.0, 28.3] |
| Link recall | 29.0 → 26.5 | 20.5 → 17.7 | 23.4 → 19.8 |
| Link F1 | 23.5 → **26.1** | 18.3 → **20.3** | 22.0 → 22.1 |

The same calibrator on the synthetic segmentation test (rank-only → per-link):

| Language | Recall | Precision | F1 |
|---|---|---|---|
| English | 72.5 → 69.9 | 63.4 → **90.7** [88.6, 92.7] | 67.6 → **79.0** |
| Mixed | 61.3 → 58.6 | 30.2 → **55.8** | 40.4 → **57.2** |
| Arabic | 31.7 → 23.1 | 15.5 → **22.4** | 20.8 → **22.7** |

Other changes:
- **Same-span de-duplication:** lexical, semantic and hierarchy evidence on the same words
  now counts once. Before, it was double-counted through noisy-OR.
- **Ambiguous everyday words** (excel, react, node, flask, security) are now filtered unless
  their context supports a skill. Public validation true/false positives were unchanged
  (35/8), which was the adoption condition. On public test, false positives fell by 4 at
  equal true positives. On the authored hard negatives (n = 16), false positives went from
  5 to 0.
- **Evidence types** (`declared`, `explicit_list`, `project_usage`, `weak_claim`,
  `contextual`) are attached to all evidence. They are **descriptive only** and do not
  change confidence until human labels can calibrate them.

## 4. Occupation matching (synthetic, disjoint occupation splits, n = 200 per set)

| Test | Coverage scorer | **BM25 scorer** | BM25 + O\*NET (λ = 0.5) |
|---|---|---|---|
| clean exact@1 | 66.5 [60.0, 73.0] | **83.0** [78.0, 88.5] | 83.0 |
| clean family@1 (ISCO-4) | 83.5 | **96.0** [93.0, 98.5] | 96.0 |
| noisy exact@1 | 39.0 [32.5, 45.5] | **54.0** [47.0, 60.5] | 54.0 |
| noisy exact@10 | 82.0 | **91.0** [87.0, 95.0] | 91.0 |
| noisy family@1 | 51.0 | **65.5** [58.5, 72.0] | 65.5 |

- **Selective answering:** the engine returns an *exact* occupation only when the top-1
  relative margin is at least 0.05; otherwise it answers at *family* level. Margin chosen
  on validation. Test results:
  - clean: 78% of profiles answered exactly, at 95.5% precision
  - noisy: 71% answered exactly, at 68.3% precision
- **O\*NET stays opt-in.** On synthetic held-out data it has no effect, because those
  profiles contain no technology terms.
- **Authored (n = 5, exploratory, never tuned on):**
  - `ar-1` now ranks instead of abstaining (rank 18 with BM25, 3 with O\*NET).
  - `ar-2` still abstains.
  - O\*NET improves all 4 profiles that get a ranking.
  - **`en-ds-1` is answered at "exact" level while the gold is ranked 29th.** The
    synthetic-tuned margin does not transfer to realistic text.

## 5. Human evaluation, prepared but no data yet
See [annotation/GUIDELINES.md](annotation/GUIDELINES.md), `eval/annotation/schema.json` and
`scripts/annotation_pipeline.py`. The tooling enforces three things:
- private data can never be inside a git work tree;
- PII is scrubbed, then every CV is reviewed manually;
- splits are made per person, and agreement is measured as span F1 and Cohen's κ.

## 6. Models and cascade
- **bge-m3 and bge-reranker-v2-m3:** still **unmeasured**. The memory gate requires
  5.23 GiB, and 2.6–4.2 GiB was free during M4.
- **e5-base:** at times it fell below its own 3.07 GiB gate. The default engine then falls
  back to e5-small automatically.
- **Default engine, measured:** cold start 19.6 s; recommend 174 ms median (248 ms max)
  over 24 short profiles; peak RSS 1.9 GiB.
- **Claude cascade:** still disabled. No credentials were used, so no cost was incurred.

## Remaining failure cases
| ID | Failure | Evidence |
|---|---|---|
| F14 | Absolute link precision on real job-ad sentences is only ~24–26% | Public test |
| F15 | Arabic linking is weak: F1 22.7 vs 79.0 for English (synthetic) | English-only index; calibrator fitted on English |
| F16 | The exact/family margin is overconfident on realistic text | Authored `en-ds-1` |
| F17 | Arabic-only profiles with few explicit skills abstain | Authored `ar-2` |
| F18 | One-comma English lists are not split | Unit test documents this |
| F19 | 23–30% of no-ESCO sentences still produce a link | Public test |
| F20 | No real-CV measurement of anything | No consented data yet |
