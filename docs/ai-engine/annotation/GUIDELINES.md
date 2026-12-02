# Human annotation protocol: consented CV gold set (M4 preparation)

**Status:** this is the protocol and tooling only. **No CVs and no annotations exist yet.**
Nothing in this repository may contain personal data. Private files live outside every git
work tree. `qoyn_career.annotation.core.private_path` enforces this and refuses any other
location.

## 1. Scope and sample
- **Target:** at least 200 CVs from consenting QOYN users. **At least 50% Arabic.** The rest
  is English or mixed Arabic-English. Record the language per CV (`ar`, `en` or `mixed`).
- Stratify the sample by field (ICT, business, engineering, health, other) and by seniority
  (student, junior, mid). Record the strata in the private manifest.
- **One CV per person.** Splits are made **per person** with `person_split()`: about 30%
  dev (for tuning thresholds such as the link threshold and `EXACT_MARGIN`), and about 70%
  test, which is frozen and reported once per milestone.

## 2. Consent and privacy (must be done before any annotation)
1. Get written, specific consent to use the CV for evaluating QOYN's skill engine, with
   the option to withdraw. Store a `consent_id` and never the consent form itself in
   analysis files.
2. Store the raw CVs only in encrypted storage outside git. Recommended:
   a `private/cv-gold/` folder next to (never inside) the repository on an encrypted volume,
   or an access-controlled bucket.
3. Run `scrub()`, which removes emails, URLs, Jordanian and generic phone numbers, and long
   numeric IDs. Then **review every CV manually** to remove names, addresses, photos,
   employers that identify the person, and similar details. Annotation happens on the
   scrubbed text only, and `text_sha256` pins that exact text.
4. Withdrawal: delete the CV and its annotations, and rebuild the gold manifest.
5. Only aggregate metrics and checksums are committed to git. No text, spans or IDs.

## 3. What annotators label
For each CV, two **independent** annotators (A and B) work without seeing each other's labels.

**Skills.** Label each mention that gives evidence of a skill:
- `esco_uri`: the ESCO v1.2.1 skill URI. Use the ESCO portal search. If no ESCO skill fits,
  use `NO_ESCO_MATCH` and write the skill in `note`.
- `start` / `end`: character offsets of the **smallest** span that states the evidence, in
  the scrubbed text.
- `evidence_type`, one of:
  - `explicit_list`: the skill appears in a skills list or section ("Skills: Python, SQL").
  - `project_usage`: the text describes using the skill ("built an API with Django",
    "طورت تطبيقاً باستخدام Python").
  - `contextual`: the skill is implied by a role or responsibility, but its use isn't
    described.
  - `weak_claim`: familiarity or interest only ("familiar with", "لدي إلمام", "learning").
- Label every distinct mention. Repeated mentions of the same skill are separate items.
- Don't label skills that appear only in the target job description or in hobbies with no
  professional use. Use `note` if unsure.

**Occupation.** One label per CV for the occupation the CV best supports *today*:
- `esco_uri`: an ESCO occupation URI, or `UNSURE`.
- `isco4`: the 4-digit ISCO-08 unit group. Always required, even when `UNSURE`.

## 4. Agreement and adjudication
- Compute agreement on all doubly-annotated CVs with `agreement_report()`:
  - skill span F1 with **overlap** and **exact** matching
  - Cohen's κ for occupation at the **exact** ESCO level and the **ISCO-4** level
- **Targets before the set counts as gold:** skill F1 (overlap) ≥ 0.70, κ (ISCO-4) ≥ 0.60.
  If a target is missed, revise the guidelines, retrain, and re-annotate a fresh batch.
  Never relabel the measured batch to reach a target.
- **Adjudication:** a third person resolves disagreements. They pick A, pick B, or make a
  documented third choice, and every decision is logged. The adjudicated label becomes the
  gold label. The raw A and B labels are kept, so agreement can always be recomputed.
- Report agreement **separately for Arabic, English and mixed** CVs.

## 5. Record format
Each annotator writes one JSON object per CV, following `eval/annotation/schema.json`.
`validate_record()` checks it. The `scripts/annotation_pipeline.py` steps are:
`scrub` → `split` → `validate` → `agree` → `manifest`.

## 6. How the gold set is used
- Dev split: refit the link calibrator and the `EXACT_MARGIN` threshold, and decide the
  Arabic index (English-only vs English+Arabic) and whether O\*NET scoring becomes the default.
- Test split: report once per milestone, by language, with bootstrap CIs. It is never used
  for tuning.
- Results on this set are the first that may be described as performance on **real CVs**.
