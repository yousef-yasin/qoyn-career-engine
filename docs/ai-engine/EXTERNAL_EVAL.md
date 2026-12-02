# External diagnostic: CareerCorpus (2026-12)

**What this is.** A diagnostic run of the engine on an external set of real résumés. It is **not an
accuracy measurement**. The dataset has no gold skill or occupation labels, so nothing here was
tuned on it and no number below is an accuracy claim. Only aggregate engine outputs appear in this
document; no résumé text.

- **Dataset:** CareerCorpus v1 (Mendeley Data, DOI 10.17632/wzzwn37gmd.1, CC BY 4.0). 302 English
  résumés in 6 domains (Accountant, Apparel, Banking, Finance, Teacher, Research Assistant; about 50
  each). The only labels are the domain and a seniority level.
- **Proxy metric:** each domain was mapped *before running* to ISCO-08 prefixes it should plausibly
  fall under (for example Teacher → 23xx). "Consistent" means the predicted occupation's ISCO group
  starts with one of them. This is an approximation, not ground truth. Research Assistant spans
  every discipline and has no mapping.
- **Linker:** `rrf:e5-base` (the engine default) unless stated otherwise.
- The scripts and per-résumé outputs are kept outside git with the other private evaluation material.

## Baseline (engine at commit 8feb607)
| Domain | n | Consistent top-1 | Consistent top-5 |
|---|---|---|---|
| Accountant | 51 | 62.7% | 88.2% |
| Finance | 50 | 60.0% | 82.0% |
| Teacher | 50 | 44.0% | 74.0% |
| Banking | 50 | 28.0% | 56.0% |
| Apparel | 50 | 6.0% | 22.0% |
| **All with a mapping** | 251 | **40.2%** | **64.5%** |

The engine answered at *family* level for 265 of 302 résumés and named an exact occupation for 37
(consistent in 58.6% of those that have a mapping).

## Where the failures come from
For each inconsistent top-1, the question is whether **any demonstrated skill is specific to the
expected domain**. A skill counts as domain-specific when at least half of the ESCO occupations that
list it as essential are consistent with the domain. This separates failures upstream of ranking
from failures in ranking itself.

| Domain | Consistent | No domain-specific skill demonstrated (extraction / linking) | Domain-specific skill present, ranked wrong (ranking) |
|---|---|---|---|
| Apparel | 3 | **39** | 8 |
| Banking | 14 | 19 | 17 |
| Teacher | 22 | 9 | 19 |
| Accountant | 32 | 13 | 6 |
| Finance | 30 | 10 | 10 |
| **All** | 101 | **90** | 60 |

**The largest remaining failure is upstream of ranking.** In 90 of 150 inconsistent cases the
engine never demonstrated a domain-specific skill, so no ranking rule could have found the right
occupation. Apparel is almost entirely this case: garment and production vocabulary is not linked
to ESCO skills. Without span-level gold labels these 90 cases cannot be split further into
*extraction* misses (the skill phrase was never segmented or proposed) and *linking* misses (it was
proposed but linked to the wrong concept or scored below the threshold). That split is what the
annotation plan below measures.

## Findings and decisions
| # | Finding | Error type | Decision | Evidence for the decision |
|---|---|---|---|---|
| 1 | "AR" in "AR/AP" (accounts receivable/payable) linked to *augmented reality* | Linking | `ACRONYM_PAIR_GUARD = True` | Augmented-reality demonstrations 47 → 4; TechWolf validation unchanged (`eval/results/engine_guards_validation.json`) |
| 2 | Top-1 bias toward technical occupations for research assistants (*computer vision engineer* top-1 in 12 of 51) | Mostly correct linking of genuinely technical CVs; no label to judge | No change | Research Assistant has no ISCO mapping, so the proxy cannot measure it |
| 3 | One-word "Leadership" demonstrating *leadership in nursing* | Linking (over-specific) | `GENERIC_EVIDENCE_GUARD = False` (kept off) | The rule also removed 263 other demonstrated skills on CareerCorpus; it needs a labelled holdout first |
| 4 | Vendor-only mentions ("MS Office", "Adobe Acrobat", "Adobe CC", bare "SAP"/"Oracle") supporting a *different* product of that vendor (Microsoft Access or Visio, Adobe Illustrator, SAP R3, Oracle WebLogic) | Linking | `VENDOR_PRODUCT_GUARD = True` | See below |

### Finding 4 in detail
*Prepress operator* was the most frequent top-1 occupation overall (14 of 302), across Apparel,
Banking, Teacher and Accountant. Each time it was backed by only 1 of its 23 essential skills.
Decomposing its score showed office and Adobe mentions spread across several of its essentials,
for example "MS Office" linked to *Microsoft Visio* and "Adobe Acrobat" to *Adobe Illustrator*.

**Rule.** For a concept whose preferred label is "<Vendor> <Product>", a semantic link is rejected
when the quote names the vendor but none of the product words and none of the concept's ESCO labels.

- The vendors are a closed list taken from ESCO, not fitted: Adobe, Microsoft (alias "MS"),
  Oracle, IBM, SAP and Apache, each with at least two product labels. SAS is excluded because it
  is also a language name.
- Quotes that name the product ("Visio", "Adobe Photoshop/Illustrator", "MS Visio") are
  unaffected. So are task labels ("use microsoft office") and all other concepts.

**Adoption evidence** (`scripts/bench_engine_guards.py --only VENDOR_PRODUCT_GUARD`,
`eval/results/engine_guards_validation_vendor_product_guard.json`, validation splits only):
- TechWolf validation (tech n = 74, house n = 61 sentences): identical with the guard on and off.
  Same true and false positives, 0 sentences changed, 0 gold demonstrations removed.
- Synthetic occupation validation (clean and noisy): every metric identical.
- Labelled data therefore shows **no collateral damage**, but it **cannot show a benefit** because
  the pattern does not occur there. The AR/AP guard was adopted on the same evidence standard.

**Effect on CareerCorpus** (diagnostic counts, off → on):
- **Links removed:** 0 added; removed links are vendor-only quotes such as "MS Office" →
  *Microsoft Access* (34) and bare "SAP" → *SAP R3* (13).
- **Demonstrated skills lost:** 5 across all 302 résumés, against 263 for the generic-evidence rule.
  All 5 were wrong links on inspection (*Adobe Illustrator* from "Adobe CC" ×2, *Adobe Photoshop*
  from "Adobe tools", *Microsoft Access* from "MS Office" and from "Microsoft Office Accounting").
- **Top-1 changes:** 6. *Prepress operator* as top-1 went from 14 to 9. The replacements are not
  reliably right (for example *animator* for an Apparel résumé), so this is **not** reported as
  an accuracy gain. The proxy consistency moved 40.0% → 40.8% (top-5 64.4% → 65.2%), within noise.
- **Side effect:** one Accountant résumé moved from a *family* to an *exact* answer on an
  inconsistent occupation, because removing a weak link widened the top-1 margin.

## Known limits of this diagnostic
- No gold labels, so the proxy cannot tell a wrong occupation from a reasonable one outside the
  pre-declared ISCO prefixes.
- English only. Arabic linking (failure F15) is not covered.
- Some vendor-only cases are arguable. A bare "SAP" on an accountant's CV often means the SAP ERP;
  the guard now treats it as unspecific, which affected only sub-threshold links here.
- Remaining ranking failures (60 cases) include legitimate tool mentions that decide the occupation,
  for example a correct "Photoshop" link on a Teacher CV. Changing how much a single tool skill can
  weigh is a scoring change and needs labelled CVs first.

## Annotation plan (next milestone)
CareerCorpus is public (CC BY 4.0), so annotating it needs no consent process. That makes it the
fastest route to labelled real-CV data while the consented gold set (M5) is collected.

**Tooling is ready:** annotation format version 1, the seeded sampler, validation, agreement and
metrics. Instructions, the workflow and exact metric definitions are in
[annotation/CAREERCORPUS.md](annotation/CAREERCORPUS.md). The dev/test split was drawn once, before
any annotation. No labels exist yet.

1. **Sample.** 80 résumés, stratified by domain with Apparel and Banking oversampled (20 each, 10
   for each other domain). Split by résumé into dev (40) and test (40) **before** annotating; the
   test half is not looked at until a change is final.
2. **Labels per résumé**, following [annotation/GUIDELINES.md](annotation/GUIDELINES.md) and the
   schema in `packages/ai-engine/eval/annotation/schema.json`:
   - skill spans with their ESCO skill URI, or "no ESCO skill";
   - the 1–3 most appropriate ESCO occupations, or an ISCO-4 group when no single occupation fits.
3. **Agreement.** Two annotators on 20 résumés; report span F1 and Cohen's kappa before using the
   labels.
4. **What it measures** (dev split only), with confidence intervals:
   - **extraction recall:** gold spans that the segmenter proposes at all;
   - **linking precision and recall:** for proposed spans, the correct ESCO concept at or above SHOW;
   - **occupation exact@k and family@k**, and the precision of *exact* answers.
5. **Decisions it unlocks** (each validated on dev and reported once on test):
   - whether the Apparel gap is extraction or linking;
   - whether a cap on single-tool-skill evidence in ranking is justified;
   - whether `GENERIC_EVIDENCE_GUARD` can be enabled with a narrower scope;
   - re-checking the bare-"SAP" behaviour of finding 4 against gold.
