# Sprint 3 – Phase 1: Evaluation Engine Architecture (Design Document)

**Mode:** Design only. No code was written and no existing file was modified in producing this document.
**Grounded exclusively in:** the frozen Sprint 1 Runtime Foundation (`runtime/`), the frozen, approved Sprint 2 Core Engine (`loader/`, `validator/`, `bootstrap/`, per `Sprint2_Approval.md`), `QPES_v1.0.md`, `QRS_v1.0.md` (Chapters 1–5), and `Weighting_Design_Principles.md` (WDP).

## 0. Scope boundary and grounding

This document designs **how a student Submission is evaluated against a loaded, validated Rubric** — the system QPES §9 (Evaluation Architecture) and §10 (Evaluation Lifecycle) call for, and which QRS Chapter 5 §5.10 elaborates into a ten-step Aggregation Workflow. Sprint 1 built the Rubric's *definition* (domains, criteria, project types) and Sprint 2 built the ability to *load, validate, and expose* that definition (`RubricLoader` → `RubricValidator` → `RubricBootstrap` → `RubricRuntime`, satisfying `RubricRepositoryInterface`). Sprint 3 designs the layer that sits **on top of** a `Ready` `RubricRepositoryInterface` and actually evaluates something against it.

Per the explicit constraints on this phase, this document defines **mechanism, not magnitude**: every place QRS Chapter 5 defers a number (§5.12's seventeen Open Numeric Decisions) remains deferred here too. No weight, scoring formula, or AI prompt is defined anywhere below — consistent with QPES §4.2, WDP's own Non-Goals (§12), and QRS Chapter 5's own repeated deferral to "Chapter 6."

### 0.1 The critical dependency gap this design must bridge

QPES §9's Evidence Collection and Domain Assessment layers, and QRS Chapter 4's per-criterion methodology (Required Evidence, Evaluator, Evaluation Method, Expected Confidence, Escalation Rules), are **not represented anywhere in the frozen Sprint 1 object model**. `CriterionModel` (Sprint 1 Phase 7) deliberately carries only `criterionId, domainId, displayName, description, chapter3Reference, chapter4Reference, sourceClassification, status, gateCriterion, criticalFailureEligible, provisionalReference, crossReferences` — no `evidence`, `evaluator`, or `confidence` fields exist, because Sprint 1 Phases 3–5 explicitly excluded them as "reserved for a later phase."

This design does **not** propose modifying `CriterionModel`, `DomainModel`, `ProjectTypeModel`, or any other frozen Sprint 1/2 artifact to add these fields — that would violate this phase's "do not modify existing files" constraint and Sprint 2's freeze. Instead, the Evaluation Engine is designed to own a **new, additive data source** — an **Evaluation Methodology Registry** — populated from QRS Chapter 4's per-criterion tables (§4.1–§4.19, and the consolidated §4.20 Evaluation Responsibility Matrix), keyed by `criterionId`, and joined at evaluation time with Sprint 1/2's `RubricRepositoryInterface` data via that same `criterionId`. This mirrors exactly how Sprint 1's `reference-data/criteria/*.json` sourced QRS Chapter 3 as a new, additive artifact rather than retrofitting an older one. Populating this registry is real implementation work reserved for a later Sprint 3 phase (not this design phase); this document only establishes that it exists, what shape it has, and how the components below consume it.

### 0.2 What the Evaluation Engine builds on, unmodified

- **Sprint 1 Runtime Foundation:** `DomainModel`, `CriterionModel`, `ProjectTypeModel` (identity, applicability, `gateCriterion`, `criticalFailureEligible` flags — all read-only inputs); `RubricRepositoryInterface` (the sole query surface used).
- **Sprint 2 Core Engine:** `RubricBootstrap`/`RuntimeBootstrapInterface` as the *only* sanctioned way to obtain a `Ready` `RubricRepositoryInterface`; the Evaluation Engine never loads or validates a rubric itself, exactly as Sprint 2 never evaluated a submission itself. This is the same "layers as separable responsibilities" principle (QPES §9) that governed Sprint 2's own design.

---

## 1. Evaluation Pipeline

The top-level orchestrator — the Evaluation Engine's equivalent of `RubricBootstrap`: it contains no evidence-collection, criterion-judgment, or aggregation logic of its own, only sequencing, directly operationalizing QPES §10's nine-step Evaluation Lifecycle and QRS Chapter 5 §5.10's ten-step Aggregation Workflow using the components named in this document.

| Aspect | Design |
|---|---|
| **Responsibility** | Sequence Submission intake through to a finished Evaluation Result, in the fixed order: Intake Validation → Evidence Processing (§2) → Gate Criteria Processing (§5) → [if Gate passes] Criterion Evaluation (§3) for every applicable criterion → Domain Aggregation (§4) → Critical Failure Processing (§6) → Bonus Criteria Processing (§7) → Feedback Generation (§8) → emit the Evaluation Result Model (§9). |
| **Inputs** | A **Submission** (a new, Sprint-3-defined concept — a reference to the student-provided artifact(s), plus the declared `ProjectTypeId` selecting which `ProjectTypeModel` governs it); a `Ready` `RubricRepositoryInterface` (obtained via Sprint 2's `RubricBootstrap`, never constructed by this pipeline itself); the Evaluation Methodology Registry (§0.1). |
| **Outputs** | One Evaluation Result Model instance (§9), always — even a Gate failure or an engine-level abort produces a (minimal) Evaluation Result Model recording that outcome, per QPES §10 step 4's "the lifecycle proceeds directly to Reporting with a Verdict reflecting the gate failure." |
| **Dependencies** | `RubricRepositoryInterface` (Sprint 1/2, read-only); every other component in this document (§2–§9); does **not** depend on the Rubric Loader or Validator directly — by the time a Submission reaches this pipeline, the Rubric is already `Ready`, exactly as Sprint 2's Bootstrap never re-validates on every Repository call. |
| **Public Interfaces** | A single `EvaluationPipelineInterface`-style contract (name illustrative, not fixed) exposing one entry point conceptually equivalent to `evaluate(Submission, RubricRepositoryInterface): EvaluationResult` — mirroring the shape of `RuntimeBootstrapInterface::bootstrap()`: one method, one deterministic outcome, never a partially-built result exposed. |
| **Internal Lifecycle** | 1. **Submission** — the Submission is accepted as given; no judgment yet (QPES §10 step 1). 2. **Intake Validation** — confirm the Submission is structurally receivable (non-empty, of a recognized declared type) — this is *not* the same as Gate Validation (step 4 below); it is a precondition for evidence collection to be attempted at all (QPES §10 step 2). 3. **Evidence Processing** (§2). 4. **Gate Criteria Processing** (§5) — an unambiguous failure terminates the pipeline here, proceeding directly to step 8. 5. **Criterion Evaluation** (§3), for every criterion the governing `ProjectTypeModel` marks supported (via `RubricRepositoryInterface::getSupportedCriteriaForProjectType()`), skipping none silently. 6. **Domain Aggregation** (§4). 7. **Critical Failure Processing** (§6), then **Bonus Criteria Processing** (§7) — in that order, per QRS Ch.5 §5.10 steps 7–8. 8. **Feedback Generation** (§8) and final Evaluation Result Model assembly (§9). 9. **Calibration Feedback** — out-of-band, per QPES §10 step 9; not a step *within* this per-Submission pipeline, only a downstream consumer of its output over time. |
| **Failure Conditions** | **Engine-level defects** (Submission unreadable, Evaluation Methodology Registry entry missing for a criterion the Rubric says is supported, an internal component throwing unexpectedly) abort the pipeline with a thrown, deterministic failure — mirroring Sprint 2's "engine defect vs. data finding" distinction. **Evaluation findings** (Gate failure, a criterion resolving to Not Evaluable, a Critical Failure being confirmed) are never exceptions — they are always recorded as structured content *within* a successfully-returned Evaluation Result Model, per QPES Principle 8.2/§13 and exactly the posture Sprint 2's Validator Engine already established for rubric-content findings. |

---

## 2. Evidence Processing Pipeline

Operationalizes QPES §9 layer 2 (Evidence Collection) and QRS Chapter 4 §4.0.2 (six Evidence Types), §4.0.6 (Evidence Priority), §4.0.7 (Minimum Evidence Required).

| Aspect | Design |
|---|---|
| **Responsibility** | For a given Submission and a given criterion's Required Evidence Description (from the Evaluation Methodology Registry, §0.1), deterministically extract the factual Evidence items that criterion's evaluation will be grounded in. Produces Evidence only — renders no judgment, per QPES §9 layer 2's own definition ("this layer produces Evidence only; it does not itself render judgments"). |
| **Inputs** | The Submission's artifact(s); the criterion's declared `evidenceTypes` and `evidencePriorityOrder` (Evaluation Methodology Registry). |
| **Outputs** | Zero or more **Evidence Items**, each typed as one of the six QRS Chapter 4 §4.0.2 categories (Structural, Behavioral/Execution, Documentary, Process/Provenance, Human-Observed, Comparative/Benchmark), each carrying enough provenance (what was inspected, how) to satisfy QPES §13's citation requirement later. |
| **Dependencies** | The Submission's artifact representation (a Sprint-3-defined concept, not from Sprint 1/2); the Evaluation Methodology Registry for *which* evidence types a given criterion requires; **no** dependency on `RubricRepositoryInterface` beyond knowing which criteria apply (obtained once, upstream, by the Evaluation Pipeline). |
| **Public Interfaces** | An `EvidenceCollectorInterface`-style contract, one implementation per Evidence Type category (a Strategy per type, not one monolithic collector) — e.g. a Structural-Evidence collector performs static inspection, a Behavioral/Execution collector performs sandboxed execution, and so on. This plurality is a direct extension point: new collection techniques for a given Evidence Type can be added without touching the other five. |
| **Internal Lifecycle** | 1. For the current criterion, read its declared `evidenceTypes` (ordered by `evidencePriorityOrder`, per §4.0.6's priority-ordering rule: Behavioral/Structural > Comparative/Benchmark > Documentary > Process/Provenance > Human-Observed by default, inverted for Human-Judgment-by-nature domains per §4.0.6's own exception). 2. Invoke the collector for each declared type, highest priority first, short-circuiting further collection once the Minimum Evidence Required floor (§4.0.7 — "at least one specific, citable Evidence item directly relevant to the criterion") is met, *unless* the criterion's methodology calls for multiple evidence types by design (e.g. a Hybrid criterion needing both a structural check and a documentary check). 3. Return the collected Evidence Items, tagged with the criterion they were collected for. |
| **Failure Conditions** | An Evidence Type this pipeline has no collector for (e.g. a future Evidence Type not yet supported) is an engine-level configuration defect, not a per-Submission finding. A collector that runs but finds nothing relevant is **not** a failure — it is the routine input to the Minimum-Evidence-Required check (§4.0.7), which the Criterion Evaluation Pipeline (§3), not this one, is responsible for acting on (recording the criterion as Not Evaluable, per QRS Ch.5 §5.6, never silently defaulting it). |

---

## 3. Criterion Evaluation Pipeline

Operationalizes QPES §9 layer 4 (Domain Assessment, at the single-criterion granularity) and QPES §12 (Objective vs. AI vs. Human classification), using QRS Chapter 4's per-criterion Evaluator/Method/Confidence assignment.

| Aspect | Design |
|---|---|
| **Responsibility** | Resolve exactly one criterion's outcome from its collected Evidence (§2), using the Evaluator category and Evaluation Method the Evaluation Methodology Registry declares for it (`ObjectiveEngine` / `AIEvaluator` / `HumanReviewer` / `Hybrid`, per QRS Ch.4 §4.0.1), producing an evidence-cited, Confidence-banded outcome. Never produces an unscoped holistic judgment — every outcome is scoped to exactly one criterion, per QPES Principle 8.1. |
| **Inputs** | The Evidence Items collected for this criterion (§2); the criterion's Evaluation Methodology Registry entry (Evaluator, Method, Expected Confidence band, Escalation Rule, Minimum Evidence Required); for a `Hybrid` criterion, its declared sub-parts (each itself an Evaluator/Method/Confidence triple, per QRS Ch.4 §4.0.1's Hybrid definition). |
| **Outputs** | One **Criterion Outcome**: the criterion's finding (a qualitative/categorical judgment — e.g. a pass/fail/needs-improvement determination or a structural finding — *never* a numeric score, per this phase's explicit exclusion of scoring formulas), the Evidence items cited, the Evaluator category that produced it, a declared Confidence band (`High`/`Moderate`/`NotApplicable`/`Blended`, per QRS Ch.4 §4.0.4), and — where escalation occurred — a record of the escalation and its resolution. |
| **Dependencies** | Evidence Processing Pipeline (§2) output; the Evaluation Methodology Registry (§0.1); the Extension Points for AI Evaluators (§10) for the concrete `AIEvaluator` implementation; a Human Reviewer intake mechanism (out of scope to design in detail here — QPES §12.3/§14 mitigation 3 requires it exist, but its concrete workflow, e.g. a review queue, is future-Sprint UI/process work, not Evaluation Engine internals). |
| **Public Interfaces** | An `EvaluatorStrategyInterface`-style contract with (at minimum) four conforming shapes matching QPES §12.1–§12.3 and QRS Ch.4 §4.0.1: `ObjectiveEngineEvaluator` (deterministic, no Confidence-scoring per §4.0.4's own carve-out), `AIEvaluatorStrategy` (produces a Moderate-Confidence judgment, always evidence-grounded per Principle 8.1/8.2 — see §10 for the extension-point detail), `HumanReviewerStrategy` (routes to a queued/asynchronous human judgment, Confidence `NotApplicable`, authoritative per QPES §12.3), and a `HybridEvaluator` composition that sequences two of the above per QRS Ch.4 Methods E/F. |
| **Internal Lifecycle** | 1. Check the Minimum Evidence Required floor (§4.0.7) against the collected Evidence; if unmet, finalize the criterion immediately as **Not Evaluable** (QRS Ch.5 §5.6) and stop — no Evaluator is invoked on insufficient evidence. 2. Otherwise, dispatch to the declared Evaluator Strategy (or, for Hybrid, each sub-part's strategy in its declared sequence — Method E: Objective feeds AI; Method F: Objective/AI feeds Human). 3. Collect the resulting judgment(s) and declared Confidence. 4. **Confidence Resolution and Escalation** (QRS Ch.5 §5.10 step 3): if an `AIEvaluator` judgment's declared Confidence falls below the (not-yet-numerically-defined, Chapter-6-deferred) escalation threshold, or if the criterion's own methodology mandates escalation on a specific finding (e.g. Academic Integrity's "every positive similarity finding… never auto-resolved," QRS Ch.4 §4.16), route to a Human Reviewer for confirmation *before* finalizing — this step must complete before the outcome is used anywhere downstream (QRS Ch.5 §5.10 step 3's own ordering requirement). 5. Finalize the Criterion Outcome, evidence-cited, with its Confidence band and any escalation/override record attached. |
| **Failure Conditions** | Not Evaluable is a routine, expected outcome (§5.6), never an exception. An Evaluator Strategy that throws (e.g. an AI provider outage) is an engine-level failure for *that criterion's* evaluation — per QPES Principle 8.4(c)'s ambiguous-Gate-failure escalation precedent, an ambiguous per-criterion Evaluator failure should escalate to Human Reviewer rather than silently defaulting the criterion to pass, fail, or Not Evaluable. A Hybrid criterion whose first sub-part fails must not silently skip to the next sub-part with fabricated input. |

---

## 4. Domain Aggregation Pipeline

Operationalizes QRS Chapter 5 §5.10 steps 5–6 (N/A and Bonus/Required Partitioning; Required-Criteria Aggregation) at the per-Domain level, and the Weight Hierarchy's Levels 2–3 (§5.1) **structurally**, without assigning any Weight value.

| Aspect | Design |
|---|---|
| **Responsibility** | Combine the finalized Criterion Outcomes (§3) belonging to one Domain into a single Domain-level outcome, respecting N/A exclusion (§5.6), Confidence-aware treatment (§5.8), and the Required/Bonus partition (§5.7) — **as a structural combination**, not a numeric one. The actual combination *formula* (§5.10 step 6's "combination mechanism") is a Chapter-6/Open-Numeric-Decision matter (§5.12 item 8) and is explicitly not designed here. |
| **Inputs** | Every finalized Criterion Outcome (§3) for criteria belonging to this Domain, per the governing `ProjectTypeModel`'s `supportedCriteria` (Sprint 1/2, via `RubricRepositoryInterface::getCriteriaForDomain()` intersected with the Project Type's supported set); the Domain's `isUniversalCriterion` flag (Sprint 1 `DomainModel`) and the Project Type's `applicabilityStatus` for this Domain (Sprint 1 `ProjectTypeModel`). |
| **Outputs** | One **Domain Outcome** per applicable Domain: the partitioned list of contributing Required-criteria outcomes, the list of excluded (Not Evaluable) criteria with their exclusion reason (structural-inapplicability vs. evidentiary-insufficiency, per §5.6 rule 2 — the two sub-cases must remain distinguishable in the output), the list of Bonus-criteria contributions kept separate (never merged into the Required figure, per §5.7 rule 2), and a placeholder for the eventual combined Domain-level result (structure reserved, value deferred to Chapter 6). |
| **Dependencies** | Criterion Evaluation Pipeline (§3) output; `RubricRepositoryInterface` (Sprint 1/2) for Domain/Project-Type applicability; the Evaluation Methodology Registry for each criterion's Required/Bonus designation (§0.1 — `requiredOrBonus` does not exist on Sprint 1's `CriterionModel` either, so this too is Registry-sourced, per the same §0.1 rationale). |
| **Public Interfaces** | A `DomainAggregatorInterface`-style contract taking a Domain identity and its contributing Criterion Outcomes, returning one Domain Outcome — a pure, side-effect-free function of its inputs, consistent with QPES §9 layer 5's requirement that Aggregation "does not itself involve AI or human judgment, only the combination of already-produced, evidence-grounded sub-outcomes." |
| **Internal Lifecycle** | 1. **Partition** every Criterion Outcome for this Domain into exactly one of Not Evaluable / Bonus / Required (§5.10 step 5) — no criterion may land in more than one partition. 2. **Confidence-aware carry-through** (§5.8 rules 1, 5): each Required outcome's Confidence band is carried forward unmodified into the aggregation input; Blended (Hybrid) outcomes are decomposed into their sub-parts for this purpose rather than treated as one opaque value. 3. **Reserve, do not compute,** the combined Required-criteria figure for this Domain — this design stops exactly at the point QRS Ch.5 §5.10 step 6 hands off to a "combination mechanism" that Chapter 6 must define; the Domain Outcome's structure has a named slot for this figure, populated `Unresolved` until that mechanism exists, mirroring Sprint 1's own Weight Placeholder pattern (`Rubric_Configuration_Schema.md` §9) for exactly this kind of "structure now, value later" need. |
| **Failure Conditions** | A Domain with zero Required criteria contributing (e.g. every criterion in it resolved Not Evaluable) is not an error — it is an N/A Domain outcome, itself informative (per §5.6's renormalization concern, deferred to Chapter 6 to resolve mechanically, but the *fact* of it must be visible in the output now). A criterion appearing in more than one partition, or in none, is an engine-level defect (a partitioning-logic bug), not a Submission-specific finding. |

---

## 5. Gate Criteria Processing

Operationalizes QRS Chapter 5 §5.5 (Gate Criteria Handling) and QPES §9 layer 3 (Gate Validation).

| Aspect | Design |
|---|---|
| **Responsibility** | Evaluate the (currently single) Gate Criterion before any other criterion is assessed, and short-circuit the entire Evaluation Pipeline directly to Reporting on an unambiguous failure — preventing every other layer from being asked to judge a submission that does not meet the minimum threshold of validity (QPES §9 layer 3's own stated purpose). |
| **Inputs** | The Submission's Evidence relevant to Build & Execution Success (Behavioral/Execution Evidence — a build/run log or automated execution result; for Robotics, match/task-completion telemetry per QRS Ch.4 §4.1), collected via the Evidence Processing Pipeline (§2) exactly like any other criterion's evidence — Gate Criteria are not evidenced through a separate mechanism. |
| **Outputs** | A **Gate Verdict**: pass, unambiguous-fail (terminates the pipeline), or ambiguous-fail (escalates to Human Reviewer per Principle 8.4(c) before the pipeline can proceed or terminate). |
| **Dependencies** | `RubricRepositoryInterface`, to identify which criterion(s) are flagged `gateCriterion: true` for the current context — currently exactly `criterionId "4"` (Build & Execution Success), the sole Gate Criterion recorded in Sprint 1's frozen reference data (`reference-data/criteria/functional-correctness.json`), confirmed unchanged since Sprint 1 Phase 4. Any future expansion of the Gate Criteria set (WDP §4: "expansion… must be deliberate and individually justified") would extend this same processing step, not replace it. |
| **Public Interfaces** | A narrow `GateEvaluatorInterface`-style contract, deliberately *not* the same shape as the general `EvaluatorStrategyInterface` (§10) — WDP §4 requires Gate Criteria remain "strictly Objective Engine in evaluator type," so this contract only ever wraps an `ObjectiveEngineEvaluator`, never an AI or Human strategy, by construction. |
| **Internal Lifecycle** | 1. Identify the Gate Criterion(s) applicable to this Project Type (today: criterion 4, for all nine Project Types, per its "All nine project types" applicability in QRS Ch.3 §3.20). 2. Collect its Evidence (§2). 3. Evaluate via `ObjectiveEngineEvaluator` only (per QRS Ch.5 §5.5 rule 2 — Gate Criteria "carry no weight, in any unit or scale" and must never receive AI/Human judgment). 4. On a clean pass or clean fail, record the Gate Verdict and proceed (pass) or terminate (fail) immediately — per §5.10 step 1, an unambiguous failure "produces a Gate-Failure Verdict and terminates the workflow at this step." 5. On an ambiguous outcome (unclear whether the failure reflects a Submission defect or an environmental fault), escalate to Human Reviewer per Principle 8.4(c); the pipeline pauses at this step until that determination is made. |
| **Failure Conditions** | A Gate Criterion evaluated by anything other than `ObjectiveEngine` is a configuration defect (violates WDP §4 rule 3 as inherited into this design) and must be rejected at Registry-population time, not silently permitted at evaluation time. An unresolved ambiguous Gate outcome left pending indefinitely is an operational (not architectural) concern, out of scope here. |

---

## 6. Critical Failure Processing

Operationalizes QRS Chapter 5 §5.5.1 (Critical Failure Handling, introduced by WDP §7).

| Aspect | Design |
|---|---|
| **Responsibility** | Screen every already-finalized Criterion Outcome (§3) against the (deliberately narrow, explicitly enumerated) list of Critical Failure conditions, and — for any confirmed match — apply a single, non-compounding override to the Domain/overall outcome *after* Required-criteria aggregation and *before* Bonus is considered (§5.10 steps 4 and 7), never averaging a Critical Failure away. |
| **Inputs** | Every finalized Criterion Outcome (§3) already produced this evaluation run; the (Registry-sourced) list of which criteria are `criticalFailureEligible` — currently, per Sprint 1's frozen reference data, exactly `criterionId "63"` (Academic Integrity / Originality of Work), confirmed via `reference-data/criteria/professional-ethical-responsibility.json`. |
| **Outputs** | Zero or more **confirmed Critical Failure records**, each citing the triggering criterion, its Evidence, and the Human Reviewer confirmation that finalized it; and, if any exist, a single applied override marker on the overall outcome (the override's specific *mechanism and magnitude* — hard cap vs. fixed unfavorable Verdict vs. other — is a Chapter-6 Open Numeric Decision, §5.12 item 9, explicitly not designed here). |
| **Dependencies** | Criterion Evaluation Pipeline (§3) — specifically, this step runs *after* step 3's own escalation logic, never concurrently with it (QRS Ch.5 §5.10 step 4's explicit sequencing requirement); Domain Aggregation Pipeline (§4) output, since the override is applied to the *aggregate*, not to the raw per-criterion figure. |
| **Public Interfaces** | A `CriticalFailureScreenInterface`-style contract taking the full set of finalized Criterion Outcomes and returning the confirmed-failure list — a pure classification function, not an evaluator itself (it never produces a *new* judgment about the criterion; it only checks whether an already-produced judgment matches a pre-declared condition). |
| **Internal Lifecycle** | 1. For each finalized Criterion Outcome flagged `criticalFailureEligible`, check whether its finding constitutes a "positive" match against its declared Critical Failure condition. 2. Per §5.5.1 rule 2: if that criterion's own Chapter 4 methodology *already* routed this exact finding through a Human Reviewer confirmation as a standing part of finalizing it (e.g. Academic Integrity's "every positive similarity finding… never auto-resolved," QRS Ch.4 §4.16) — that confirmation *is* the Critical Failure confirmation; this step does not re-confirm it a second time. Only where a Critical Failure condition applies to a criterion whose ordinary methodology does *not* already route matching findings to Human Reviewer does this step trigger a first, and only, confirmation. 3. Record every confirmed Critical Failure independently (§5.5.1 rule 5 — multiple simultaneous failures are each individually disclosed) but apply the override itself only once per Submission, non-compounding. 4. Per §5.5.1 rule 3's clarification: the triggering criterion's outcome remains included in the ordinary Domain/Required aggregate for traceability — this step's override *supersedes* the resulting Verdict, it does not stack an additional penalty on top of it. |
| **Failure Conditions** | A Critical Failure applied without a Human Reviewer confirmation record attached is a defect in this component, never a valid output — per §5.5.1 rule 2's "must always be confirmed by a Human Reviewer before it takes effect." Expanding the Critical Failure condition list itself is a Chapter-6/rubric-authoring decision (§5.12 item 12), not something this processing step may infer at evaluation time. |

---

## 7. Bonus Criteria Processing

Operationalizes QRS Chapter 5 §5.7 (Bonus Criteria Handling) and WDP §6.

| Aspect | Design |
|---|---|
| **Responsibility** | Combine Bonus-partitioned Criterion Outcomes (§4's partitioning) into an additive contribution applied *after* the Required-criteria aggregate and any Critical Failure override (§5.10 step 8) — structurally guaranteed incapable of compensating for poor Required performance, per WDP §6's non-compensation principle. |
| **Inputs** | The Bonus-partitioned Criterion Outcomes from Domain Aggregation (§4); whether a Critical Failure was confirmed this run (§6) — if so, this component's entire output is void for this Submission (§5.7 rule 3's categorical instance: "If a Critical Failure is confirmed, the Bonus contribution for that submission is void, not merely reduced"). |
| **Outputs** | Either a void marker (if a Critical Failure applied) or a structural Bonus-contribution record per Bonus criterion attempted, each evidence-cited — the *magnitude* of any contribution is, again, an Open Numeric Decision (§5.12 item 10) and is represented here only as a reserved, unresolved placeholder. |
| **Dependencies** | Domain Aggregation Pipeline (§4) for the Bonus partition; Critical Failure Processing (§6) for the void-on-confirmed-failure gate; the Evaluation Methodology Registry for each criterion's Bonus designation (§0.1, same rationale as Domain Aggregation's Required/Bonus lookup). |
| **Public Interfaces** | A `BonusAggregatorInterface`-style contract, structurally separate from the Required-criteria aggregator (§4) — per WDP §1 (Weight Hierarchy) explicitly placing Bonus "outside the hierarchy" as its own parallel mechanism, never a Level-3 Required-criterion Weight. |
| **Internal Lifecycle** | 1. If a Critical Failure was confirmed (§6), immediately void this component's contribution and record why — do not evaluate individual Bonus criteria further. 2. Otherwise, for each attempted Bonus criterion, confirm its underlying Criterion Outcome is finalized (§3) and reserve its contribution slot (Unresolved, per the same Weight-Placeholder-style pattern as §4). 3. Confirm the absence of Bonus attempts is recorded identically to a submission that attempted Bonus criteria but succeeded at none (WDP §6 rule 4: "Absence of Bonus performance must never be scored as a deficiency") — this component must not distinguish "did not attempt" from "attempted and failed" in any way that could look like a Required-criterion penalty. |
| **Failure Conditions** | Any code path that lets a Bonus contribution alter the Required-criteria aggregate's own recorded value (rather than being applied additively afterward) is a defect — per WDP §6, this must be *structurally* impossible, not merely avoided by convention. A Bonus contribution surviving a confirmed Critical Failure is likewise a defect. |

---

## 8. Feedback Generation

Operationalizes QPES §9 layer 7 (Reporting)'s human-facing dimension: transforming the already-computed, evidence-cited outcomes (§3–§7) into readable feedback, without introducing any new, ungrounded judgment.

| Aspect | Design |
|---|---|
| **Responsibility** | Synthesize the finalized Criterion/Domain/Gate/Critical-Failure/Bonus outcomes into structured, human-readable feedback (e.g., grouped by Domain, highlighting the Gate Verdict, any Critical Failure disclosures, and per-criterion strengths/weaknesses) — strictly a presentation/synthesis layer over already-produced content, never a new evaluative stage. |
| **Inputs** | Every finalized outcome produced by §3–§7 for this Submission; no direct access to the Submission's raw artifact beyond what Evidence Items (§2) already captured — feedback must be traceable to cited Evidence, never to an unaudited re-read of the Submission. |
| **Outputs** | Structured feedback content (sectioned, at minimum, by Domain and by Gate/Critical-Failure status), suitable for direct inclusion in the Evaluation Result Model (§9); contains no numeric score anywhere (consistent with this phase's exclusions) — only qualitative synthesis of already-recorded findings. |
| **Dependencies** | The outputs of §3 (Criterion Outcomes, for per-criterion detail), §4 (Domain Outcomes, for structure), §5 (Gate Verdict), §6 (Critical Failure disclosures), §7 (Bonus contributions). No dependency on the Extension Points for AI Evaluators (§10) is *required* — feedback can be generated by simple templating over structured outcomes — but an AI-assisted synthesis step *may* optionally be plugged in via the same Evaluator-Strategy-style extension point, provided it is bound by the same evidence-grounding discipline as §3's AI Evaluator (see the constraint below). |
| **Public Interfaces** | A `FeedbackGeneratorInterface`-style contract taking the assembled outcome set and returning structured feedback content — pure and side-effect-free, like Domain Aggregation. |
| **Internal Lifecycle** | 1. Render the Gate Verdict and, if failed, stop (a Gate failure's feedback is necessarily minimal — there is nothing else to report on). 2. Otherwise, for each Domain Outcome, render its contributing Criterion Outcomes' findings and cited Evidence into a per-Domain feedback section. 3. Render any confirmed Critical Failure disclosures prominently and separately from ordinary Domain feedback, per WDP §7's framing of Critical Failure as "categorically different from ordinary performance variation." 4. Render Bonus contributions (or their absence) as a distinct, clearly-additive section, never blended into Required-criteria feedback in a way that could imply compensation (mirroring §7's structural separation). |
| **Failure Conditions** | Feedback content that states or implies a finding not traceable to an actual recorded Criterion Outcome and its cited Evidence is a defect — the QPES Principle 8.1 prohibition on AI inventing unscoped judgments extends here to prohibit feedback inventing content ungrounded in what §3–§7 actually produced, whether or not an AI-assisted synthesis step is used to phrase it. |

---

## 9. Evaluation Result Model

The data shape every other component ultimately populates — the Evaluation Engine's equivalent of Sprint 2's `ValidationResult`/`ValidationViolation`, and the concrete artifact QPES §9 layer 7 / §13 requires ("a final, traceable evaluation record, referencing the Evidence, rubric version, and classification pathway… for every component of the outcome").

| Aspect | Design |
|---|---|
| **Responsibility** | Represent, completely and traceably, the outcome of one Evaluation Pipeline run — structure only; this design assigns it fields, not values, everywhere a number would otherwise appear. |
| **Inputs** | Populated exclusively by the Evaluation Pipeline (§1) from §2–§8's outputs; never constructed piecemeal by any other caller. |
| **Outputs** | *(This component is itself an output type, not a producer.)* Its shape includes, at minimum: a reference to which `RubricRepositoryInterface`/`ProjectTypeModel` (`configurationVersion`/`schemaVersion`, per Sprint 1's own versioning fields) governed this evaluation, per QPES Principle 8.5's reproducibility requirement; the Gate Verdict (§5); the list of finalized Criterion Outcomes (§3), each with Evidence citations, Evaluator category, Confidence band, and any escalation/override record; the list of Domain Outcomes (§4), each with its Required/Bonus/N-A partition and reserved (Unresolved) aggregate slot; the list of confirmed Critical Failure disclosures (§6); the Bonus contribution record or void marker (§7); the generated Feedback content (§8); and a reserved (Unresolved) slot for the eventual single overall aggregate, exactly mirroring QRS Ch.5 §5.10's "Aggregation outputs" clarification that domain-level outcomes and the overall aggregate are both retained, one never replacing the other. |
| **Dependencies** | Every component in §2–§8; conceptually analogous to, but not implemented by extending, Sprint 1's `ValidationResult`/`ValidationViolation` (a new, Sprint-3-owned type, since it represents a fundamentally different kind of outcome — a Submission's evaluation, not a Rubric definition's structural validity). |
| **Public Interfaces** | Read-only accessors only (e.g. `getGateVerdict()`, `getDomainOutcomes()`, `getCriticalFailures()`, `getFeedback()`) — no setter is exposed outside the Evaluation Pipeline's own assembly step, so a caller can never observe a partially-populated instance, mirroring exactly how Sprint 2's `RubricRuntime` could never be observed before `Ready`. |
| **Internal Lifecycle** | Constructed exactly once, in full, at the end of a successful (or Gate-terminated) Evaluation Pipeline run; immutable thereafter — consistent with QPES §8.5/Schema §2's immutability discipline already applied to rubric configurations, extended here to evaluation outcomes themselves (an outcome, once produced against a specific `configurationVersion`, must not be silently mutated in place; a re-evaluation produces a new instance). |
| **Failure Conditions** | Any attempt to read a field before the model is fully assembled is prevented structurally (no reference to an incomplete instance is ever handed to a caller) rather than guarded by a runtime null-check convention. |

---

## 10. Extension Points for Future AI Evaluators

Directly addresses QPES §12.2 (AI-Assisted classification) and QRS Chapter 4 §4.0.1's `AIEvaluator` category, as a swappable, pluggable contract — **no specific AI provider, model, or prompt is defined here**, per this phase's explicit exclusion.

| Aspect | Design |
|---|---|
| **Responsibility** | Define the *contract* a future concrete AI Evaluator must satisfy to participate in Criterion Evaluation (§3), so that a real AI-backed implementation can be added in a later Sprint without redesigning §3, exactly as Sprint 2's `RubricLoaderInterface`/`RubricValidatorInterface` let concrete Loader/Validator implementations be swapped without touching `RubricBootstrap`. |
| **Inputs** | *(To the contract itself)* — one criterion's description and its already-collected Evidence Items (§2) only; **never** the whole Submission and **never** a request for a holistic score, per QPES Principle 8.1's hard prohibition, structurally enforced by the extension point's own input shape (it has no parameter through which a holistic score could even be requested). |
| **Outputs** | *(From a conforming implementation)* — a scoped finding for the one criterion given, a declared Confidence value (QPES §5, Moderate band per §4.0.4), and a citation back to which given Evidence Items the finding relied on (Principle 8.2 — "an AI-Assisted judgment produced without a citable evidentiary basis is, by definition, not conformant"). |
| **Dependencies** | The Evidence Processing Pipeline (§2) for its input; the Criterion Evaluation Pipeline (§3) as its sole caller; a Calibration Feedback sink (QPES §14 mitigation 6, §17.2) that records every AI Evaluator outcome, alongside any later Human Reviewer determination on the same criterion/Submission, for the ongoing calibration process QPES requires — this sink is a logging/recording contract only, not a calibration *algorithm*, which remains unspecified here. |
| **Public Interfaces** | The `AIEvaluatorStrategy` contract introduced in §3's Public Interfaces, now specified in full: a single method conceptually shaped `evaluate(criterionDescription, EvidenceItem[]): {finding, confidence, citedEvidence[]}`. Multiple concrete implementations may conform simultaneously (e.g. different model providers for different criteria or Project Types) — the contract does not assume a single global AI backend. |
| **Internal Lifecycle** | A conforming implementation is invoked exactly once per criterion per Submission (retries on transient failure are an implementation concern, not a contract concern); its output feeds directly into §3 step 4's Confidence Resolution and Escalation step — the extension point itself has no escalation logic of its own, since escalation is universally §3's responsibility regardless of which concrete Evaluator produced the low-Confidence finding. |
| **Failure Conditions** | An implementation that returns a finding without citing any Evidence Item is non-conformant and must be rejected by §3 before the finding is used (never silently accepted) — this is the extension point's one hard contract obligation, directly enforcing Principle 8.1/8.2 at the boundary where an external, swappable implementation could otherwise violate it. A conforming implementation that throws (provider outage, timeout) is handled per §3's own Failure Conditions (escalate to Human Reviewer), not specially here. |

---

## 11. Component Dependency Graph

```mermaid
graph TD
    subgraph Sprint1_2_Frozen["Sprint 1 + Sprint 2 (frozen, unmodified)"]
        REPO["RubricRepositoryInterface<br/>(via RubricBootstrap -> Ready RubricRuntime)"]
    end

    subgraph Sprint3_New["Sprint 3 (designed, not implemented)"]
        REG["Evaluation Methodology Registry<br/>(new, additive; sourced from QRS Ch.4 -- NOT a Sprint 1/2 file)"]
        PIPE["1. Evaluation Pipeline"]
        EVID["2. Evidence Processing Pipeline"]
        CRIT["3. Criterion Evaluation Pipeline"]
        DOM["4. Domain Aggregation Pipeline"]
        GATE["5. Gate Criteria Processing"]
        CF["6. Critical Failure Processing"]
        BONUS["7. Bonus Criteria Processing"]
        FEED["8. Feedback Generation"]
        RESULT["9. Evaluation Result Model"]
        AIEXT["10. AI Evaluator Extension Point"]
    end

    REPO -->|Domain/Criterion/ProjectType identity + applicability| PIPE
    REG -->|Evidence/Evaluator/Method/Confidence per criterion| EVID
    REG --> CRIT
    REG --> DOM
    REG --> BONUS

    PIPE --> EVID
    PIPE --> GATE
    PIPE --> CRIT
    PIPE --> DOM
    PIPE --> CF
    PIPE --> BONUS
    PIPE --> FEED
    PIPE -->|assembles| RESULT

    EVID -->|Evidence Items| GATE
    EVID -->|Evidence Items| CRIT
    CRIT -->|Criterion Outcomes| DOM
    CRIT -->|Criterion Outcomes| CF
    DOM -->|Domain Outcomes, partitions| CF
    DOM -->|Bonus partition| BONUS
    CF -->|void-on-failure signal| BONUS
    CRIT -.->|scoped Evidence + criterion only| AIEXT
    AIEXT -.->|finding + confidence + citations| CRIT
    DOM --> FEED
    GATE --> FEED
    CF --> FEED
    BONUS --> FEED
    FEED --> RESULT
    GATE -->|Gate Verdict| RESULT
    CF -->|disclosures| RESULT
```

**Explicit confirmation — no numeric weights, scoring formulas, or AI prompts defined.** Every place this design would otherwise require a number (domain/criterion weight, confidence threshold, critical-failure magnitude, bonus ceiling, aggregation formula) is represented only as a named, reserved, `Unresolved` slot in the Evaluation Result Model (§9), mirroring `Rubric_Configuration_Schema.md` §9's own Weight Placeholder pattern — consistent with QRS Chapter 5 §5.12's seventeen Open Numeric Decisions remaining unresolved. No AI provider, model, or prompt text is named anywhere; §10 defines a contract shape only.

---

## Summary of open items deliberately left for a future Sprint 3 phase, not resolved here

1. **Populating the Evaluation Methodology Registry** (§0.1) from QRS Chapter 4 §4.1–§4.20 is real implementation work, analogous to Sprint 1 Phase 4's population of `reference-data/criteria/*.json` from QRS Chapter 3 — not attempted in this design-only phase.
2. **The Submission concept itself** (artifact representation, intake format) is named as a necessary input throughout but not specified in detail — it has no Sprint 1/2 precedent to build on and needs its own design pass.
3. **The Human Reviewer intake/queue mechanism** referenced by §3, §5, and §6 is acknowledged as necessary (per QPES §12.3/§14) but its concrete workflow is out of scope here.
4. **The Calibration Feedback sink** (§10) is named as a required recording contract; the calibration cadence and statistical method remain QRS Ch.5 §5.12 item 14, unresolved by design.
5. **Every Open Numeric Decision** QRS Chapter 5 §5.12 enumerates (unit/scale, domain/criterion weights, sub-part contribution ratios, confidence threshold, N/A renormalization, aggregation combination mechanism, critical-failure magnitude, bonus magnitude, Verdict-banding convention, and more) remains exactly as unresolved after this design as before it — this phase does not narrow that list, only builds the structure around it.

No code was written, no existing Sprint 1 or Sprint 2 file was modified, and no numeric weight, scoring formula, or AI prompt was introduced anywhere in this design. Stopped after Sprint 3 Phase 1 as instructed.
