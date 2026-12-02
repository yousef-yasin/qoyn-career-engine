# CareerCorpus annotation: instructions and workflow (format version 1)

This is how human gold labels are produced for 80 public CareerCorpus résumés, and how the engine
is measured against them. Why this sample and what it decides: [EXTERNAL_EVAL.md](../EXTERNAL_EVAL.md).
The general rules for consented private CVs ([GUIDELINES.md](GUIDELINES.md)) still apply where
they are stricter.

- **Code:** `qoyn_career.annotation.careercorpus`.
- **Command line:** `packages/ai-engine/scripts/careercorpus_annotation.py`.
- **Record schema:** `packages/ai-engine/eval/annotation/careercorpus.schema.json` (`qoyn-careercorpus-annotation/1`).

## Ground rules
- **Labels come from people only.** Engine output is shown only as **PROPOSED** labels. A proposal
  becomes part of a label only when a person accepts it; rejections are stored too. A CV cannot be
  completed while any confident proposal or unlabelled text chunk is undecided, and accepted
  proposals keep the note `engine-suggested, accepted`.
- **Anchoring is controlled.** Proposals push the labels toward the engine: plausible wrong links
  get accepted, and what the engine missed stays missed. So the double-annotated CVs are reviewed
  **blind** (no engine output of any kind) and **first**, before the annotator has seen any
  proposals. Metrics are reported separately for blind and assisted CVs; the gap measures the bias.
  Agreement uses the blind CVs only.
- **No decision is ever lost.** The review server writes every save to an append-only journal; a
  record it replaces goes to `records/history/`; a complete record written outside the page is
  shown read-only and never overwritten.
- **No CV text in git.** The sample folder (texts, templates, records, predictions) lives outside
  every git work tree; the tool refuses to write inside one. Manifests and records hold ids,
  offsets and hashes only.
- **The split is fixed before annotation.** Dev is used for all analysis and decisions. Test is
  touched only by a **frozen** engine (`freeze` records a sha256 of every engine source and data
  file plus package versions; any change blocks the test commands) and is scored **once**:
  `final-test` refuses to run again once a result exists.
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
2. **Propose (dev).** The real engine (`rrf:e5-base`; it stops if a smaller linker loaded) writes
   PROPOSED labels: skill spans with confidence, evidence type and flags (`uncertain` = below the
   engine's own threshold, `inferred` = the text does not name the skill, `ambiguous` = another
   skill is proposed on the same words), unlinked text, and the top-10 occupations.
   ```bash
   python scripts/careercorpus_annotation.py propose --manifest $W/sample_manifest.json --out $W/engine/proposals_dev.json
   ```
3. **Review.** One command starts a local page (127.0.0.1 only) and opens it. Every click is saved
   to `$W/records/<annotator>.jsonl` at once - there is no export/import step. Progress that the
   earlier browser-only pages kept is recovered on first open, into CVs without decisions only.
   ```bash
   python scripts/careercorpus_annotation.py serve --manifest $W/sample_manifest.json
   ```
   Per CV: (1) choose 1-3 occupations (proposed ones are one click; the page says when the engine
   is unsure); (2) accept or reject each confident proposal (`accept N confident` covers only
   strong, unambiguous ones); (3) check the text the engine did not confidently label - each chunk
   gets "no skill", a one-click hint (an uncertain engine proposal, or an ESCO label that contains
   every word of the chunk), or "+ skill"; "I read them: no other skills" closes the rest. Any text
   can be selected and added with Enter. Blind CVs show none of this: select each skill mention,
   press Enter, pick the ESCO skill. When the last dev CV is completed, step 7 runs by itself.
   - Second annotator (blind, the double-annotated CVs only): `serve ... --mode blind --annotator A2`.
   - Adjudication (once both are done): `serve ... --mode adjudicate`.
   - By hand: copy the template and edit the JSONL; `import-review` still validates exported batches.
4. **Validate often** (`status` prints where things stand and the next action). Validation checks
   every record against the schema, the manifest and the ESCO v1.2.1 dump (`--no-esco` checks
   format only), and lists CVs still missing annotations and double annotations awaiting adjudication.
   ```bash
   python scripts/careercorpus_annotation.py status --manifest $W/sample_manifest.json
   python scripts/careercorpus_annotation.py validate --manifest $W/sample_manifest.json --records $W/records/*.jsonl
   ```
5. **Agreement.** Measure agreement on the double-annotated CVs before using any label as an
   accuracy claim. If the targets below are missed, revise the instructions and re-annotate; do not
   adjudicate around it. Without a second annotator, agreement is reported as **unavailable**, the
   single blind record is used as gold for those CVs, and the report says so.
   ```bash
   python scripts/careercorpus_annotation.py agreement --manifest $W/sample_manifest.json --records $W/records/*.jsonl
   ```
6. **Adjudicate.** For each double-annotated CV, a third person (or both annotators together)
   writes one more record with `annotator_id: "adjudicated"`. Only that record is used as gold for
   those CVs.
7. **Score dev** (automatic after the last dev CV; or by hand). Writes `$W/reports/dev_eval.json`
   and `$W/reports/REPORT.md` with all / blind / assisted columns, CIs and an error breakdown.
   ```bash
   python scripts/careercorpus_annotation.py finish-dev --manifest $W/sample_manifest.json
   python scripts/careercorpus_annotation.py evaluate --manifest $W/sample_manifest.json --records $W/records/*.jsonl --predictions $W/engine/predictions_dev_baseline.json --single-annotator
   ```
8. **Fix on dev, then freeze.** Only fixes backed by dev errors, each with a regression test. Then:
   ```bash
   python scripts/careercorpus_annotation.py freeze --manifest $W/sample_manifest.json
   ```
9. **Test, once.** With the frozen engine: propose and review the test CVs (same page,
   `--split test`), then score. `final-test` predicts with the frozen engine, scores, writes
   `$W/reports/test_final.json` and refuses any second run. Report the numbers as they are.
   ```bash
   python scripts/careercorpus_annotation.py propose --manifest $W/sample_manifest.json --out $W/engine/proposals_test.json --split test --final-test
   python scripts/careercorpus_annotation.py serve --manifest $W/sample_manifest.json --split test
   python scripts/careercorpus_annotation.py final-test --manifest $W/sample_manifest.json
   ```

## Automated diagnostic track (when no human labels exist)
`scripts/careercorpus_pseudo.py` (code: `qoyn_career.annotation.pseudo`) replaces the supervised
accuracy evaluation with a clearly named **automated diagnostic evaluation** when no person labels
the sample. It is non-interactive and never writes to `records/`.

- **Pseudo-labels, not gold.** Every machine label lives in `$W/pseudo/` with the status
  `PSEUDO-LABEL: machine-generated, NOT human gold`; the human-gold commands never read it.
- **Independent references** (chosen not to share the engine's e5 linker or its recommender):
  the dataset's own domain label mapped a priori to ISCO-08 groups (`pseudo.DOMAIN_ISCO`, strict and
  broad); verbatim ESCO skill labels (one-word labels only if >= 7 characters or tool-like); a
  local LLM rater (`llama3.2:3b`, temperature 0) whose skill mentions and job title are kept only
  if they occur verbatim in the CV; verbatim ESCO occupation titles; and a MiniLM verifier (not e5)
  that scores every engine link against its evidence span.
- **Diagnostics**, with 95% bootstrap CIs over CVs: extraction and linking coverage of the
  references, the share of engine links with independent support, and occupation consistency with
  the dataset domain and with medium/high-confidence occupation pseudo-labels.
- **Same split discipline.** Analysis and fixes on dev only; `freeze --diagnostic-only` records
  the engine; `diagnose-test` builds the test pseudo-labels, predicts with the frozen engine and
  scores **once** (a second run is refused, and so is any re-freeze after the test was run). A later
  human `final-test` must use that same frozen engine.
- **What it cannot show:** accuracy, agreement, or skills that no reference finds. Lexical
  agreement is partly by construction (the engine also matches ESCO names).
  ```bash
  python scripts/careercorpus_pseudo.py llm-rate --manifest $W/sample_manifest.json --split dev   # and --split test
  python scripts/careercorpus_pseudo.py build --manifest $W/sample_manifest.json --split dev
  python scripts/careercorpus_pseudo.py diagnose-dev --manifest $W/sample_manifest.json [--predictions <dev predictions>]
  python scripts/careercorpus_annotation.py freeze --manifest $W/sample_manifest.json --diagnostic-only
  python scripts/careercorpus_pseudo.py diagnose-test --manifest $W/sample_manifest.json
  python scripts/careercorpus_pseudo.py report --manifest $W/sample_manifest.json   # -> $W/reports/FINAL_REPORT.md
  ```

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
