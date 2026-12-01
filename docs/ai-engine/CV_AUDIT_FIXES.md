# Fixes from the private single-CV audit (post-M4, uncommitted work)

**Source.** A privacy-safe audit of one consented CV produced 7 engine fixes. The CV and all
CV-derived output stay outside git. This document contains no CV content. One CV is an
**anecdote, not an accuracy measurement**. Every general claim below comes from the public
or synthetic benchmarks, which use the same protocol as M4: choose on validation, report on
test once.

## The 7 fixes

| # | Issue | Change | Tests (`tests/test_cv_audit_fixes.py`) |
|---|---|---|---|
| 1 | The weak-claim cue matched the topic word "learning" | `evidence/model.py`: weak-claim cues are now multi-word phrases ("currently learning", "familiar with", …) | `test_fix1_*` |
| 2 | Section headings, date fragments, list labels and placement phrases were linked to skills | `linking/profile_linker.py`: `linkable_segments()` skips headings (en+ar) and date-only text, and strips "Label:" and "1st Place –" before linking | `test_fix2_*` |
| 3 | The "explicit" flag only counted the 22-skill crosswalk | `analysis/esco_engine.py`: a segment that equals an ESCO preferred or alternative label becomes `label_match` evidence. `profile_skills()` reports `explicit`/`inferred` per skill. | `test_fix3_*` |
| 4 | Near-duplicate ESCO concepts were listed and counted separately | `skill_groups()` folds concepts that share the same evidence spans **and** are related (ESCO broader/narrower, or label containment). `profile_skills()` shows `also_matches`, and abstention counts distinct skills. | `test_fix4_*` |
| 5 | ESCO alternative-label errors, and acronym look-alikes ("LLMs"→LAMS, "JavaScript"→JSSS, "AI/ML"→the ML language) | `data/esco_label_denylist.json` holds 2 reviewed entries, removed from documents and lookup. The engine's acronym guard requires the acronym to appear literally and not be overridden by a lexical alias. It covers 28 acronym-like ESCO labels. | `test_fix5_*` |
| 6 | Confidence is over-stated on CV text | **Not fixable without consented CV gold data.** Recalibrating on one CV would be tuning to it. `profile_skills()` now states the calibration domain. | `test_fix6_*` |
| 7 | "Exact" occupation answers were overconfident | `_answer_level()`: exact requires the margin **and** that the top-1's ISCO-4 family leads the top-10 score mass (plurality). Otherwise the answer is the top-1's family. A strict majority (0.5) was rejected on validation because it abstained on 55–70% of profiles. | `test_fix7_*` |

The suite grew from 105 to **126** tests; the post-fix audit brings it to **153**, all passing. The anonymised snippets cover: LLMs ≠ LAMS, JavaScript ≠ JSSS, AI/ML ≠ ML language, placements, headings, dates, near-duplicates, explicit vs inferred, and the exact/family/abstain logic.

## Measured effects, before → after
Before = commit `ec670ae`; after = this working tree.

**Public skill linking (TechWolf test, de-leaked, MRR):**

| System | tech | house | techwolf | Synthetic Arabic |
|---|---|---|---|---|
| rrf:e5-base | 45.81 → 45.52 | 37.43 → 37.41 | 37.32 → 37.32 | 58.39 → 58.38 |
| rrf-small | 43.74 → 43.91 | unchanged | unchanged | – |
| BM25 | unchanged | unchanged | unchanged | – |

The e5-base tech change is small but statistically detectable: Δ −0.29, paired 95% CI [−0.82, −0.01], with 8 of 329 queries moving. Its cause is uncertain. Only 2 of 13,939 documents changed, but the whole embedding cache was re-encoded, and rrf-small moved in the *opposite* direction (+0.17).

**Per-link calibrator (unchanged, not refitted) on public test, F1:**
- tech 26.06 → 25.65
- house 20.31 → 20.31
- techwolf 22.09 → 22.12

**Synthetic segmentation (calibrated, rrf-small):**
- Arabic recall 23.08 → 23.00, precision 22.37 → 22.27
- Mixed recall 58.58 → 58.58, precision 55.79 → 55.86
- English unchanged
- This benchmark calls the linker directly, so it does not exercise the new engine-level guards.

**Synthetic occupation test (n = 200 per set):**
- Ranking is unchanged: exact@1 83.0 / 54.0, exact@10 94.5 / 91.0, family@1 96.0 / 65.5, abstention 0% (clean / noisy).
- Answer levels:

| Test set | Before (margin rule) | After (exact gate) | Family-level answers |
|---|---|---|---|
| Clean | 78% exact at 95.5% | 56% exact at 93.8% [89.3, 98.2] | 44% at 92.1% |
| Noisy | 71% exact at 68.3% | 32% exact at **73.4%** [62.5, 84.4] | 68% at 58.8% |

So fix 7 gives a **precision gain on noisy profiles only**, at a large cost in exact coverage. On clean profiles precision is equal within the CI.

**Developer-authored profiles (n = 5, exploratory):**
- Ranks are unchanged, except `en-sw-1`, which moved from 15 to 13.
- `en-web-1` and `ar-1` are now family-level.
- **`en-ds-1` is still answered "exact" while the gold is ranked 29th.** Fix 7 doesn't catch a coherent but wrong cluster.

**One private CV (anecdote, n = 1, my manual judgement):**
- Targeted false positives removed: **6 of 6**.
- Correctly supported, among demonstrated skills: 22/32 (69%) → **22/26 (85%)**.
- Explicitly flagged skills: 9 → 14.
- **Side effect:** an ESCO alternative label ("data analysis" on *statistics*) now produces an explicit "statistics" claim that the CV doesn't make.

## Post-fix audit (issues 1-5, uncommitted)

| # | Issue | Change | Tests (`tests/test_postfix_audit.py`) |
|---|---|---|---|
| 1 | Alternative-label matches became explicit even when the phrase is broader ("data analysis" -> *statistics*) | An alt-label match is `label_match` (explicit) only if it is the preferred label, a lexical variant of it (shares content words), or the semantic linker independently returns that concept on the same span. Labels shared by several concepts need that corroboration too. Otherwise it is `alt_label_match`: inferred, with a caution. | `test_issue1_*` |
| 2 | "Rapid application development" from generic "application development" | Root cause: three weak (0.31-0.39) links from the *same label words* were combined by noisy-OR as if independent (0.74, "demonstrated"). Inferred evidence for a concept the text never names (partial label overlap, uncorroborated alt label, or an identical paraphrase quote) is correlated, so it counts once (strongest). Repeats stay visible with strength 0. Named concepts and different paraphrases still reinforce. No keyword list. | `test_issue2_*` |
| 3 | Grouping hid more-specific concepts ("Microsoft Visual C++" under C++) | Merge only identical label content words (knowledge/skill pairs), or an ESCO-broader concept into a narrower one that the text itself names. Label containment no longer merges. Each entry carries `cautions` (alt label only; label more specific than the text; repeats counted once). | `test_issue3_*` |
| 4 | Exact occupation on a coherent wrong cluster | Exact additionally needs **distinguishing evidence**: at least one demonstrated essential skill, and no sibling occupation in the same ISCO-4 family whose ESCO skill profile (essential + optional) contains all of the top-1's demonstrated essentials. Otherwise family-level, listing the equally consistent siblings. | `test_issue4_*` |
| 5 | 2-item lists ("A, B") not split | `split_pair()` in `linkable_segments`. Labelled lines ("Tools: A, B") allow items of up to 4 words. Unlabelled lines need 1-3 words per item, each starting with a capital, digit or symbol. Never splits prose (pronouns, auxiliaries, discourse markers; function words on unlabelled lines), digit groups ("1,000"), or Arabic (existing rule). | `test_issue5_*` |

**Rule selection for issue 4 (synthetic validation; criterion fixed before running).** The new rule is adopted only if exact precision is at least fix 7's on both sets and family-level precision drops by no more than 2 points.

| Rule | Exact, clean | Exact, noisy | Family-level precision (clean / noisy) |
|---|---|---|---|
| margin only (M4) | 81% at 98.2% | 74% at 64.9% | 89.5 / 59.6 |
| fix 7 | 55.5% at 98.2% | 35.5% at 70.4% | 94.4 / 59.7 |
| **fix 7 + distinguishing** (adopted) | 41.5% at 100% | 22.5% at 86.7% | 95.7 / 60.0 |
| distinguishing, without family lead | 64% at 100% | 52% at 75.0% | 93.1 / 56.3 (rejected: noisy −3.4) |

**Test split (run once, n = 200 per set).**
- Ranking is unchanged: exact@1 83.0 / 54.0, exact@10 94.5 / 91.0, family@1 96.0 / 65.5, MRR 86.83 / 67.41.
- Exact answers:

| Set | Before (fix 7) | After |
|---|---|---|
| Clean | 56% at 93.75% [89.3, 98.2] | 42% at **97.62%** [94.1, 100] |
| Noisy | 32% at 73.44% [62.5, 84.4] | 18.5% at **81.08%** [67.6, 91.9] |

- Family-level answers: 93.97% clean / 61.96% noisy (was 92.05 / 58.82).
- The CIs overlap. This is a precision-for-coverage trade, not a proven gain.

**Not re-measured, unchanged by construction.** The public linking and calibrator benchmarks call the linker per sentence, and Arabic linking uses BM25 on the store documents. No document text changed. The segmentation benchmark calls `segment()`, which is unchanged, so **issue 5 is not exercised by any benchmark**. Only unit tests and the occupation/authored runs touch it.

**Authored profiles (n = 5, exploratory).**
- Ranks are unchanged.
- `ar-1` (bm25+onet) goes from exact to family: 7 siblings are equally consistent.
- `en-sw-1` now has 8 distinct skills instead of 7, because "Microsoft Visual C++" is no longer folded.
- **`en-ds-1` is still "exact", at gold rank 29.** Diagnosis: ESCO's *data scientist* (63 essential skills) lists neither Python nor machine learning as essential or optional, so by ESCO's own occupation profiles the evidence really does single out *computer vision engineer* within ISCO 2511. An answer-level rule cannot detect this. It needs occupation-profile or scoring work (out of scope).

**Reproduced on the final code.** The figures above were first produced before the last change (identical paraphrase quotes count once). All three were rerun on the final code with the default `rrf:e5-base` linker and gave identical results: synthetic validation (all rule variants), the authored profiles, and the test split (every metric equal, excluding run metadata). These runs set `QOYN_SKIP_MEMORY_GUARD=1` because free RAM was below the 3.07 GiB gate. The linker used is recorded in each result file.

## Known remaining issues
- **Issue 1 (partly open):** an uncorroborated alt-label match still contributes 0.6, so it can be "demonstrated" while marked *inferred* with a caution. Changing its strength needs labelled data.
- **Issue 3:** `cautions` are frequent on CV-like text, and most semantic links get the "more specific than the text" note. That makes the note noisy. It is visibility, not a filter.
- **Issue 4:** fails when ESCO's occupation profile omits core skills (see `en-ds-1`).
- **Issue 5:** two-item splitting of unlabelled place names ("Paris, France") is harmless but not prevented, and no benchmark exercises it.
- Semantic false positives remain possible. The RAD case is no longer *demonstrated* (issue 2), but the weak link is still listed. Plausible but unstated inferences (for example firmware from a microcontroller board).
- **Fix 7 trades exact coverage for precision**, and can't detect a wrong but coherent neighbourhood.
- **Fix 6 is open:** CV-domain and Arabic calibration need the consented gold set ([annotation/GUIDELINES.md](annotation/GUIDELINES.md)).
- The bge-m3 and reranker experiments remain unmeasured (memory gate).
