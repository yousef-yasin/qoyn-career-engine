# CareerCorpus annotation: instructions and workflow (format version 1)

This is how human gold labels are produced for 80 public CareerCorpus résumés, and how the engine
is measured against them. Why this sample and what it decides: [EXTERNAL_EVAL.md](../EXTERNAL_EVAL.md).
The general rules for consented private CVs ([GUIDELINES.md](GUIDELINES.md)) still apply where
they are stricter.

- **Code:** `qoyn_career.annotation.careercorpus`.
- **Command line:** `packages/ai-engine/scripts/careercorpus_annotation.py`.
- **Record schema:** `packages/ai-engine/eval/annotation/careercorpus.schema.json` (`qoyn-careercorpus-annotation/1`).

## Ground rules
- **Labels come from people only.** The engine never pre-fills spans, skills or occupations, and
  annotators do not look at engine output for a CV before finishing it.
- **No CV text in git.** The sample folder (texts, templates, records, predictions) lives outside
  every git work tree; the tool refuses to write inside one. Manifests and records hold ids,
  offsets and hashes only.
- **The split is fixed before annotation.** Dev is used for all analysis and decisions. Test is
  scored **once**, after the decisions are final; the tool requires `--final-test` for it.
- CareerCorpus is CC BY 4.0. Cite it as: CareerCorpus v1, Mendeley Data, DOI 10.17632/wzzwn37gmd.1.

## The sample
`sample` draws 80 CVs from the 302 with a fixed seed (`20261202`):

| Domain | CVs | dev / test | Double-annotated |
|---|---|---|---|
| Apparel | 20 | 10 / 10 | 4 |
| Banking | 20 | 10 / 10 | 4 |
| Accountant, Finance, Teacher, Research Assistant | 10 each | 5 / 5 | 3 each |

How the sample is drawn:
- Each CV's `doc_id` is `cc-` plus the first 12 hex digits of the sha256 of its text. The text is
  Education, Skills and Achievements and Experience, joined by a blank line.
- The dataset's own IDs are float-formatted and not unique, so they are kept only as `source_id`.
- CVs sharing a dataset ID with a different text, and exact duplicate texts, are excluded so that
  no CV can land in both splits. On v1 this excludes 2 CVs.
- Ordering inside each domain is a seeded hash, so the sample does not depend on row order.
  Positions alternate dev/test, and the first positions in each domain are the double-annotated ones.

## Workflow
Run from `packages/ai-engine/`. `$W` is a private folder outside git, for example a
`private/careercorpus-annotation/` folder next to (never inside) the repository.

1. **Sample (once).** This writes `$W/sample_manifest.json`, `$W/texts/<split>/<doc_id>.txt` and
   one template per annotator in `$W/templates/<annotator>.jsonl`. Double-annotated CVs go to both
   annotators; the others alternate.
   ```bash
   python scripts/careercorpus_annotation.py sample --xlsx <CareerCorpus.xlsx> --out $W --annotators A1,A2
   ```
2. **Annotate.** Each annotator copies their template to `$W/records/<annotator>.jsonl`, fills in
   one record per CV (see "What to label"), and sets `status` to `complete` when done.
3. **Validate often.** Validation checks every record against the schema, the manifest and the
   ESCO v1.2.1 dump (`--no-esco` checks format only). It exits non-zero on errors, and lists CVs
   still missing annotations and double annotations awaiting adjudication.
   ```bash
   python scripts/careercorpus_annotation.py validate --manifest $W/sample_manifest.json --records $W/records/*.jsonl
   ```
4. **Agreement.** Measure agreement on the 20 double-annotated CVs before using any label. If the
   targets below are missed, revise the instructions and re-annotate; do not adjudicate around it.
   ```bash
   python scripts/careercorpus_annotation.py agreement --manifest $W/sample_manifest.json --records $W/records/*.jsonl
   ```
5. **Adjudicate.** For each double-annotated CV, a third person (or both annotators together)
   writes one more record with `annotator_id: "adjudicated"`. Only that record is used as gold for
   those CVs.
6. **Engine predictions, dev only.** The engine reads the same texts; the predictions hold spans
   and ids, never text.
   ```bash
   python scripts/careercorpus_annotation.py predict --xlsx <CareerCorpus.xlsx> --manifest $W/sample_manifest.json --out $W/predictions_dev.json
   ```
7. **Score dev.**
   ```bash
   python scripts/careercorpus_annotation.py evaluate --manifest $W/sample_manifest.json --records $W/records/*.jsonl --predictions $W/predictions_dev.json
   ```
8. **Test, once.** After every decision taken on dev is final and committed, run steps 6 and 7
   with `--split test --final-test`. Report the test numbers as they are, even if they are worse.

## What to label (one record per CV and annotator)
```json
{"schema_version": "qoyn-careercorpus-annotation/1", "doc_id": "cc-…", "annotator_id": "A1",
 "split": "dev", "text_sha256": "…", "status": "complete", "no_skills": false,
 "skills": [{"start": 120, "end": 135, "esco_uri": "http://data.europa.eu/esco/skill/…", "evidence_type": "explicit_list"}],
 "occupations": [{"esco_uri": "http://data.europa.eu/esco/occupation/…", "isco4": "2411"}],
 "notes": ""}
```

**Skills.** Mark every span that states or shows a skill, knowledge item or tool.
- `start` and `end` are character offsets into the `.txt` file (end exclusive); the file is exactly
  the annotated text.
- Link each span to the single best ESCO v1.2.1 skill. Use `NO_ESCO_MATCH` when none fits; never
  force a near miss.
- One mention gets one span. A list such as "Excel, SAP" gets one span per item.
- Do not label the same skill twice on overlapping spans. Repeated mentions elsewhere in the CV are
  separate spans.
- `evidence_type` is `explicit_list` (a listed skill), `project_usage` (used in described work),
  `contextual` (implied by a role or duty) or `weak_claim` ("familiar with", "exposure to").
- Vendor-only mentions ("MS Office", "Adobe tools") are linked to the suite or task skill that
  fits ("use microsoft office"), not to one product.
- A CV with genuinely no skill mention gets `"skills": []` and `"no_skills": true`. An empty list
  without that flag is reported as a missing label.

**Occupations.** Give 1–3 ESCO occupations, most appropriate first.
- The judgement is what the CV shows the person does or is qualified for. Ignore the dataset's
  domain label and what the engine would say.
- `isco4` must be the ESCO occupation's ISCO-08 unit group (the validator checks it).
- When no single ESCO occupation fits but the ISCO-4 group is clear, use
  `{"esco_uri": "ISCO4_ONLY", "isco4": "…"}`.

**Status.** `in_progress` records may be incomplete and are ignored for scoring. Only `complete`
records count.

## What validation checks
| Problem | Check |
|---|---|
| Missing labels | Required fields; for `complete` records, 1–3 occupations and skills or `no_skills: true`; CVs without the required number of complete annotations |
| Invalid ESCO ids | Skill and occupation URIs must exist in ESCO v1.2.1; ISCO-4 must match the occupation |
| Duplicates | Two records for one (CV, annotator); the same skill on overlapping spans; the same occupation twice; duplicate CVs in the manifest |
| Split leakage | A record's split or text hash differs from the manifest; a CV, text or dataset ID in both splits |
| Format | Schema version, offsets inside the text, allowed values, no unknown fields, no `text` field |

## Agreement targets (before any label is used)
Computed on the 20 double-annotated CVs, before adjudication:
- `skill_span_f1_overlap` ≥ 0.70 (same ESCO skill on overlapping spans; `NO_ESCO_MATCH` spans
  excluded). `skill_span_f1_exact` is reported alongside it.
- `occupation_top1_isco4_kappa` ≥ 0.60. Also reported: `occupation_top1_kappa` (exact ESCO
  occupation) and `occupation_any_shared_isco4` (the two lists share an ISCO-4 group).

These targets are fixed now, before any label exists.

## Metric definitions
All metrics are computed per split on gold CVs only: adjudicated records for double-annotated
CVs, the single complete record for the others. Rates are pooled over spans or links, with 95%
confidence intervals from a bootstrap over CVs. Gold `NO_ESCO_MATCH` spans are excluded from every
denominator.

| Metric | Numerator / denominator | What a miss means |
|---|---|---|
| **Extraction recall** | Gold ESCO spans overlapped by any segment the engine's segmenter proposes (`linkable_segments`) / gold ESCO spans | The text was never offered to the linker: an extraction miss |
| **Linking precision** | Demonstrated engine links (skill + evidence span, confidence ≥ SHOW) whose skill equals an overlapping gold span's skill / demonstrated engine links | A wrong or unsupported skill was claimed |
| **Linking recall** | Gold ESCO spans overlapped by a correct demonstrated link / gold ESCO spans | Together with extraction recall: proposed but not linked correctly is a linking miss |
| **exact@k** | CVs whose top-k engine occupations contain a gold ESCO occupation / CVs with at least one gold ESCO occupation (`ISCO4_ONLY`-only CVs excluded) | |
| **family@k** | CVs whose top-k contain an occupation in a gold ISCO-4 group / all gold CVs | |

Notes on linking and occupations:
- A demonstrated link counts as correct when the gold skill is one of the near-duplicate concepts
  the engine folded into the same skill (`equivalent`).
- An engine link overlapping a gold `NO_ESCO_MATCH` span is an incorrect link.
- k = 1, 3, 5. The engine's answer level (exact or family) is stored with each prediction, so the
  precision of *exact* answers can be read from the same files.

**Extraction versus linking.** Extraction recall bounds linking recall from above. The gap between
them is the share of proposed spans the linker missed or got wrong; that is the split
EXTERNAL_EVAL.md asks for. All numbers stay on dev until the test run in step 8. No number from
this workflow is an accuracy claim until the agreement targets are met.
