# Sprint 4 – Phase 1: Weighting & Aggregation Architecture (Design Document)

**Mode:** Design only. No code was written and no existing file was modified in producing this document.
**Grounded exclusively in:** `QPES_v1.0.md`, `QRS_v1.0.md` Chapters 1–5 (Chapter 5 in full — §5.0–§5.13), `Weighting_Design_Principles.md` (WDP), `Rubric_Configuration_Schema.md` (all fourteen sections, especially §9 Weight Placeholder and §10 Validation Rules), the frozen Sprint 1 Runtime Foundation, the frozen, approved Sprint 2 Core Engine, and the frozen, approved Sprint 3 Evaluation Engine (`Sprint3_Approval.md`).

## 0. Scope boundary and grounding

This document designs **how QOYN's Weighting & Aggregation model operationalizes on top of the already-frozen Evaluation Engine**, without assigning a single number. Sprint 3 built Evidence Processing, Criterion Evaluation, Domain Aggregation (qualitative), Gate Criteria, Critical Failure (detection/disclosure only), and Feedback — deliberately stopping, in every one of those six components, at exactly the point QRS Chapter 5 itself stops: the point where a numeric Weight, threshold, or combination formula would otherwise be required. QRS Chapter 5 §5.0 states this explicitly — "it defines structure, rules, and constraints only... every numeric value this chapter would otherwise require is explicitly deferred and listed in §5.12 ('Open Numeric Decisions'), which Chapter 6 must resolve." **QRS Chapter 6 does not exist yet.** This design therefore does the same thing Sprint 3 Phase 1 did for the Evidence/Evaluator gap: it builds the complete structural mechanism around all seventeen Open Numeric Decisions, assigning each one a named, reserved home, without resolving any of them.

### 0.1 The critical dependency gap this design must bridge

No Weight, Bonus designation, or Weight Placeholder of any kind exists anywhere in the frozen object model. This is not an oversight — it is by explicit design in every layer built so far:

- `runtime/Model/DomainModel.php` (Sprint 1 Phase 3): "Deliberately does NOT model applicabilityStatus, applicabilityJustification, domainWeightPlaceholder... not yet populated by any prior Sprint 1 phase."
- `runtime/Model/CriterionModel.php` (Sprint 1 Phase 4): "Deliberately does NOT model requiredOrBonus, evidence, evaluator, confidence, or any Weight Placeholder."
- `runtime/Model/ProjectTypeModel.php` (Sprint 1 Phase 5): "Deliberately does NOT model a Bonus Profile, Weight Placeholders, or a resolved/assembled Root Object."
- Every Sprint 3 result type (`CriterionEvaluationResult`, `DomainEvaluationResult`, `GateEvaluationResult`, `CriticalFailureResult`, `FeedbackReport` and its constituents) is explicitly documented as carrying "no numeric score, weight, percentage, or final-grade contribution."

This design does **not** propose modifying any of these frozen classes to add Weight fields — that would violate this phase's "do not modify any existing file" constraint and the Sprint 1/2/3 freezes. Instead, exactly as Sprint 3 Phase 1 introduced the **Evaluation Methodology Registry** as a new, additive data source joined by `criterionId`, this design introduces a new, additive **Weighting Profile Registry**, keyed by `(projectTypeId, domainId)` for Domain-level entries and `(projectTypeId, criterionId[, subPartId])` for Criterion/Sub-Part/Bonus-level entries. Every entry in this Registry is a **Weight Placeholder Object**, exactly as `Rubric_Configuration_Schema.md` §9 already defines it: `placeholderStatus: Unresolved`, `value: null`, `unit: null`, and an `openNumericDecisionReference` naming which of the seventeen QRS §5.12 items it defers to. Populating this Registry — with placeholders, never with values, since Chapter 6 does not exist — is real implementation work reserved for a later Sprint 4 phase, exactly as populating the Evaluation Methodology Registry was reserved for Sprint 3 Phase 3 rather than attempted in Sprint 3 Phase 1.

**No component in this document may ever produce a non-`Unresolved`, non-`null` Weight Placeholder.** This is the single hardest constraint threaded through every section below.

### 0.2 What this design builds on, unmodified

- **Sprint 1 Runtime Foundation:** `DomainModel` (`isUniversalCriterion`), `CriterionModel` (`gateCriterion`, `criticalFailureEligible`, `provisionalReference`, `status`), `ProjectTypeModel` (`applicabilityStatus`, `applicabilityJustification`, `supportedCriteria`/`excludedCriteria` — already resolving domain/criterion applicability; this design reuses these fields directly rather than re-deriving applicability); `RubricRepositoryInterface` (the sole query surface).
- **Sprint 2 Core Engine:** `RubricBootstrap`/`RuntimeBootstrapInterface` as the only sanctioned way to obtain a `Ready` `RubricRepositoryInterface`.
- **Sprint 3 Evaluation Engine:** `EvidenceCollection` (Phase 2); `CriterionEvaluationResult`, `EvaluationMethodologyRegistry`, `CriterionMethodology`/`CriterionMethodologySubPart` (Phase 3 — this design reuses `subPartId` identity directly, never redefining it); `DomainEvaluationResult`, `DomainAggregationEngine` (Phase 4); `GateEvaluationResult`, `CriticalFailureResult`, `GateCriteriaEngine`, `CriticalFailureEngine` (Phase 5); `FeedbackReport`, `DomainFeedback`, `CriterionFeedback`, `FeedbackEngine` (Phase 6). All are consumed strictly read-only, by exact instance, never re-derived or duplicated.

### 0.3 Verdict vs. Score

Per QPES §5's Terminology table, **Verdict** ("the categorical outcome of an evaluation... distinct from a numeric Score") and **Score** are different things. Nothing in this design produces a Score. Every reserved slot that will eventually hold a number is explicitly named as such; the eventual categorical Verdict (§5.12 item 13) is reserved as its own, separate, `Unresolved` slot, never conflated with the numeric aggregate that will inform it.

---

## 1. Weight Resolution Pipeline

| Aspect | Design |
|---|---|
| **Responsibility** | The top-level orchestrator for this document — the Weighting Engine's equivalent of Sprint 3 Phase 1's own Evaluation Pipeline (§1) and Sprint 2's `RubricBootstrap`. For a given Submission's `ProjectTypeId`, resolve (never compute or invent) the complete four-level Weight Hierarchy (QRS §5.1) plus the parallel Bonus Profile, entirely from the Weighting Profile Registry (§0.1) and already-frozen Sprint 1 data — producing a **Weighting Profile** object that §7 (Domain Aggregation Strategy) and §8 (Overall Evaluation Strategy) consume. Contains no evidence collection, no criterion judgment, no domain/overall combination logic of its own — sequencing and structural validation only. |
| **Inputs** | A `ProjectTypeId` (from the governing Submission, Sprint 3 §0.1's own concept); a `Ready` `RubricRepositoryInterface` (Sprint 1/2, obtained via `RubricBootstrap`, never re-loaded or re-validated here); the Weighting Profile Registry (new, §0.1). |
| **Outputs** | One immutable **Weighting Profile**: one Domain Weight Resolution (§2) per of the nineteen Evaluation Domains; one Criterion Weight Resolution (§3) per applicable, non-Gate criterion (Required, with Sub-Part Weight Placeholders where Hybrid, or Bonus); and the assembled Bonus Profile inputs for §4. Every numeric field inside every one of these is `Unresolved`/`null`. |
| **Dependencies** | `RubricRepositoryInterface` (read-only); the Weighting Profile Registry; does **not** depend on Sprint 3's Evidence/Criterion/Domain/Gate/Critical-Failure/Feedback engines — this pipeline resolves *what standing a Domain/Criterion has*, never *what a Submission scored*, so it has no need of any per-Submission evaluation output. It runs logically in parallel with, not after, Sprint 3's own pipeline, and its output is only actually consumed once Domain Aggregation Strategy (§7) begins. |
| **Public Interfaces** | A single `WeightResolutionPipelineInterface`-style contract (name illustrative, not fixed — consistent with Sprint 3 Phase 1's own convention), exposing one entry point conceptually equivalent to `resolve(ProjectTypeId, RubricRepositoryInterface): WeightingProfile` — one method, one deterministic outcome, mirroring `RuntimeBootstrapInterface::bootstrap()` and Sprint 3's `EvaluationMethodologyRegistry::getMethodology()` shape. |
| **Internal Lifecycle** | 1. Resolve every Domain's Weight or Exclusion Record via Domain Weight Resolution (§2) — asserting all nineteen domains are represented (QRS §5.2 rule 1). 2. For every criterion in `getSupportedCriteriaForProjectType()` that is **not** flagged `gateCriterion: true` (Gate Criteria are structurally excluded from the entire hierarchy — see §5), resolve its Criterion Weight Resolution (§3): Required (with Sub-Part Weight Placeholders where its `EvaluationMethodologyRegistry` entry, Sprint 3 Phase 3, declares `Hybrid`) or Bonus. 3. Assemble the Bonus-designated subset for Bonus Weight Processing's (§4) later use. 4. Assemble and return one immutable Weighting Profile. |
| **Failure Conditions** | A Registry missing an entry for a Domain or criterion the Rubric declares supported is an **engine-level configuration defect** — thrown, never silently defaulted, mirroring Sprint 3 Phase 3's `CriterionMethodologyNotFoundException` pattern exactly. A criterion resolved as both Required and Bonus, or as neither, is a defect (`Rubric_Configuration_Schema.md` §10 Validation Rule 7). A Gate Criterion for which this pipeline attempts to resolve *any* Weight Placeholder is a defect (§10 Validation Rule 6, Schema §9's Gate Criterion rule) — Gate Criteria must never even be offered to Domain/Criterion Weight Resolution in the first place, per this pipeline's own step 2 filter. |

---

## 2. Domain Weight Resolution

| Aspect | Design |
|---|---|
| **Responsibility** | Resolve exactly one outcome per Evaluation Domain (QRS §5.1 Level 2): either a **Domain Weight Placeholder** (for domains the governing Project Type includes) or a **Domain Exclusion Record** (for domains it excludes) — never a silent omission (QRS §5.2 rule 1), and never both. Enforces, structurally, that a Universal-Criteria domain is never excluded (QRS §5.2 rule 2). |
| **Inputs** | `DomainModel.isUniversalCriterion` and `ProjectTypeModel.applicabilityStatus`/`applicabilityJustification` (Sprint 1, already populated, read-only — this component reuses these existing frozen facts rather than re-deriving applicability, which Sprint 1 Phase 5 already resolved); the Weighting Profile Registry, for each Included domain's Domain Weight Placeholder shell (`openNumericDecisionReference` → QRS §5.12 item 2). |
| **Outputs** | Exactly nineteen **Domain Weight Resolutions**, each either: (a) `Included` → a Domain Weight Placeholder, `Unresolved`; or (b) `Excluded` (`ExcludedInapplicable`/`ExcludedNegligible`) → a Domain Exclusion Record citing the exact, already-recorded `applicabilityJustification` (Sprint 1, unmodified) — **(QOYN Design Decision)** an excluded domain receives an Exclusion Record, never a Weight Placeholder, since a placeholder implies a future numeric value will eventually occupy it, and an excluded domain's standing is categorically zero-and-permanent for that Project Type, not merely not-yet-assigned. |
| **Dependencies** | Sprint 1 frozen `DomainModel`, `ProjectTypeModel`; the Weighting Profile Registry. |
| **Public Interfaces** | A `DomainWeightResolverInterface`-style contract resolving all nineteen Domains for one Project Type in a single batch call — batching is required because completeness (all nineteen present) and the Universal-Criteria-never-excluded invariant are properties of the *whole set*, not checkable one Domain at a time. |
| **Internal Lifecycle** | 1. For each of `RubricRepositoryInterface::getAllDomains()`, read the governing `ProjectTypeModel.applicabilityStatus[domainId]`. 2. If `Included`: cross-check `DomainModel.isUniversalCriterion` is not itself contradicted (a Universal-Criteria domain marked `Included` is the expected, conformant case) and resolve a Domain Weight Placeholder from the Registry. 3. If `Excluded*`: assert `DomainModel.isUniversalCriterion` is `false` (QRS §5.2 rule 2's binding floor) and assert `applicabilityJustification` is non-empty (Schema §10 Validation Rule 4); build the Domain Exclusion Record directly from that justification. 4. Assert exactly nineteen resolutions were produced, one per Domain, no duplicates, no omissions. |
| **Failure Conditions** | A Universal-Criteria domain (`isUniversalCriterion: true`) resolved as `Excluded*` in the frozen Sprint 1 data is a **frozen-data integrity violation of QRS §5.2 rule 2** — this component must surface it loudly as an engine-level defect, never silently coerce it to `Included`; fixing the underlying Sprint 1 reference data (if this were ever found) is outside this component's authority and would require its own explicitly-scoped, non-freeze-violating task. An `Excluded*` domain with an empty `applicabilityJustification` is likewise a surfaced defect, never defaulted to a generic placeholder justification. Fewer or more than nineteen resolutions is an engine-level defect. |

---

## 3. Criterion Weight Resolution

| Aspect | Design |
|---|---|
| **Responsibility** | Resolve exactly one Weight outcome per applicable, non-Gate criterion (QRS §5.1 Levels 3–4, §5.3, §5.7): either a **Criterion Weight Placeholder** (Required, scoped within its resolved-`Included` Domain's allocation) — with one **Sub-Part Weight Placeholder** per declared sub-part where the criterion is Hybrid — or a **Bonus Contribution Placeholder** (outside the hierarchy entirely, §5.1). Never both, never neither (Schema §10 Validation Rule 7). Additionally flags the five named Provisional criteria per QRS §5.3 rule 3's excluded-vs-placeholder choice, structurally, without making that choice itself. |
| **Inputs** | Domain Weight Resolution's (§2) `Included`/`Excluded` determination per Domain (a criterion's own Domain must be `Included` for this component to run over it at all — though in practice `getSupportedCriteriaForProjectType()` already excludes criteria belonging to wholly-excluded domains, per Sprint 1 Phase 5's own consistency discipline between `excludedDomains` and `excludedCriteria`); `CriterionModel.gateCriterion`, `.criticalFailureEligible`, `.provisionalReference`, `.status` (Sprint 1, read-only); Sprint 3 Phase 3's `EvaluationMethodologyRegistry`/`CriterionMethodology` (for Hybrid detection and `subPartId` identity — reused directly, never redefined); the Weighting Profile Registry (for Required/Bonus designation — itself a new fact this Registry must carry, per QRS §5.12 item 11, since no frozen model carries a `requiredOrBonus` field). |
| **Outputs** | For each non-Gate, applicable criterion: (a) **Required** → a Criterion Weight Placeholder (`Unresolved`, §5.12 item 3) plus, if the criterion's Sprint 3 Phase 3 methodology declares `evaluatorType: Hybrid`, one Sub-Part Weight Placeholder per declared `subPartId` (`Unresolved`, §5.12 item 4); or (b) **Bonus** → a Bonus Contribution Placeholder (`Unresolved`, §5.12 item 10), handed to §4 for further processing. A criterion among the five named Provisional criteria additionally carries a `provisionalPlaceholderOption` marker (`ExcludedByDesign` or `FlaggedPlaceholder`, QRS §5.3 rule 3) — the *choice* between the two remains a Registry-population decision this component only represents structurally, never makes itself. |
| **Dependencies** | §2 Domain Weight Resolution; `RubricRepositoryInterface` (`gateCriterion` filter); Sprint 3 Phase 3's `EvaluationMethodologyRegistry` (read-only, for Hybrid sub-part identity); the Weighting Profile Registry. |
| **Public Interfaces** | A `CriterionWeightResolverInterface`-style contract resolving one Project Type's full criterion-level allocation in a single batch call, for the same completeness-checking reason as §2. |
| **Internal Lifecycle** | 1. For each criterion in `getSupportedCriteriaForProjectType()`: skip entirely (no Weight Placeholder of any kind) if `gateCriterion` is `true`. 2. Look up the Required/Bonus designation from the Weighting Profile Registry. 3. If Required: resolve the Criterion Weight Placeholder; if Hybrid (per Sprint 3 Phase 3's `EvaluationMethodologyRegistry`), resolve one Sub-Part Weight Placeholder per declared `subPartId`, applying QRS §5.3 rule 5's Confidence-banding guard **structurally**: the sub-part whose `ConfidenceBand` (Sprint 3 Phase 3) is higher must not be flagged as having lesser standing than a lower-Confidence sub-part, unless an explicit WDP §8 override flag is separately recorded in the Registry entry — a non-numeric guard rail only, since no ratio is assigned. 4. If Bonus: resolve the Bonus Contribution Placeholder. 5. If the criterion is one of the five Provisional criteria (cross-checked against `CriterionModel.provisionalReference`/`.status`), resolve its `provisionalPlaceholderOption` marker. 6. Assert exactly one of Required/Bonus was resolved per criterion. |
| **Failure Conditions** | A Gate Criterion for which any Weight Placeholder was resolved is a defect (Schema §9's Gate Criterion rule). A criterion resolved as both Required and Bonus, or neither, is a defect (Schema §10 Validation Rule 7). A Hybrid criterion's Registry-declared sub-part that does not correspond 1:1 to a `subPartId` already declared in Sprint 3 Phase 3's `EvaluationMethodologyRegistry` is a **cross-Registry consistency defect** — the two additive data sources have drifted out of sync — and must be rejected, never silently reconciled by inventing or dropping a sub-part. A Confidence-banding guard-rail violation without an explicit, recorded WDP §8 override is rejected at Registry-population time, not silently permitted here. A Provisional criterion with no `provisionalPlaceholderOption` recorded is a defect (QRS §5.3 rule 3 requires the choice be made and recorded, not left implicit). |

---

## 4. Bonus Weight Processing

| Aspect | Design |
|---|---|
| **Responsibility** | Process Criterion Weight Resolution's (§3) Bonus Contribution Placeholders into a **Bonus Profile Outcome**, enforcing WDP §6/QRS §5.7's two categorical, structural voidance rules: void entirely on Gate failure, and void entirely on a confirmed Critical Failure — "structurally impossible, not merely avoided by convention" (WDP §6). Also enforces that absence of Bonus attempts is never recorded as a deficiency (WDP §6 rule 4). |
| **Inputs** | §3's Bonus Contribution Placeholders; Sprint 3 Phase 5's `GateEvaluationResult[]` and `CriticalFailureResult[]` (read-only, exact instances); Sprint 3 Phase 4's `DomainEvaluationResult[]` (read-only, for each Bonus criterion's already-finalized `CriterionFinding` — used only to distinguish "attempted" from "not attempted," never to score anything). |
| **Outputs** | A **Bonus Profile Outcome**: either `Void` (citing the specific Gate failure or confirmed Critical Failure that triggered it), or a per-Bonus-criterion list of `{criterionId, bonusContributionPlaceholder (Unresolved), attempted: bool, underlyingFinding: CriterionFinding}` — `attempted` is a new, non-numeric structural fact this component introduces (not previously modeled by any Sprint 3 output), distinguishing "no relevant evidence/finding at all" from "evidence found, finding recorded" regardless of whether that finding is favorable. |
| **Dependencies** | §3 Criterion Weight Resolution; Sprint 3 Phase 5 `GateCriteriaEngine`/`CriticalFailureEngine` output (read-only); Sprint 3 Phase 4 `DomainAggregationEngine` output (read-only, bookkeeping only). |
| **Public Interfaces** | A `BonusWeightProcessorInterface`-style contract: `process(BonusContributionPlaceholder[], GateEvaluationResult[], CriticalFailureResult[], DomainEvaluationResult[]): BonusProfileOutcome` — pure and side-effect-free, consistent with Sprint 3's Domain Aggregation/Feedback purity discipline. |
| **Internal Lifecycle** | 1. Scan the given `GateEvaluationResult[]` for any `GateStatus::Failed`; if found, return `Void` immediately, citing the Gate failure — per §5.7 rule 3's first categorical instance ("Aggregation, including any Bonus computation, is never entered at all"). 2. Else scan `CriticalFailureResult[]` for any `CriticalFailureStatus::Confirmed` — currently unreachable under Sprint 3's build (its `HumanReviewerEvaluator` never renders a real confirmation), but this check must exist structurally regardless, exactly matching Sprint 3's own "declared now, unused" discipline for that enum case; if found, return `Void`, citing every confirmed instance. 3. Otherwise, for each Bonus-designated criterion, determine `attempted` from its corresponding `CriterionEvaluationResult` (found via the `DomainEvaluationResult[]`'s preserved `criterionResults`) and carry its Bonus Contribution Placeholder forward, `Unresolved`. 4. Assemble and return the Bonus Profile Outcome. |
| **Failure Conditions** | A non-`Void` Bonus Profile Outcome reaching a caller when a Gate has failed or a Critical Failure is confirmed must be architecturally impossible under this component's own control flow (steps 1–2 are unconditional early returns) — never a downstream convention to remember. This component altering, or being able to alter, any Required-criterion's own Weight Placeholder is a layer-separation defect — Bonus Weight Processing writes only to the Bonus Profile Outcome, nothing else. |

---

## 5. Gate Criteria interaction with weighting

| Aspect | Design |
|---|---|
| **Responsibility** | State, structurally and enforceably, that Gate Criteria carry **no weight in any unit or scale** (QRS §5.5 rule 2) and never enter the Weight Hierarchy (§5.1's "outside the hierarchy" list) — and that a Gate failure prevents every downstream weighting component (§7, §8) from ever running for that Submission. This section is about the deliberate *absence* of an interaction, not a new computation; it is the direct successor to Sprint 3 Phase 1 §5's own Gate Criteria Processing design, extended only to state its relationship to Weighting explicitly. |
| **Inputs** | Sprint 3 Phase 5's `GateEvaluationResult[]` (read-only, exact instances) — this component never re-evaluates a Gate Criterion itself. |
| **Outputs** | A single **Weighting Entry Guard**: `Proceed` (every `GateEvaluationResult.status` is `Passed`), `HaltAggregation` (at least one is `Failed` — citing which), or `AwaitPending` (none `Failed`, but at least one is `Pending` — **(QOYN Design Decision)** a third, explicit state, since treating a `Pending` Gate as equivalent to `Proceed` would silently bypass QRS §5.10 step 1's requirement that an ambiguous/unresolved Gate outcome be resolved before aggregation proceeds, not guessed past). |
| **Dependencies** | Sprint 3 Phase 5's `GateCriteriaEngine` output only. No dependency on the Weight Resolution Pipeline (§1) — Gate Criteria structurally have no Weight Placeholder to resolve in the first place (Schema §9's Gate Criterion rule), so there is nothing for §1 to hand this component. |
| **Public Interfaces** | A `GateWeightingGuardInterface`-style contract: `evaluate(GateEvaluationResult[]): WeightingEntryGuard` — a pure classification, never an evaluator, mirroring §6's shape below. |
| **Internal Lifecycle** | 1. Scan the given `GateEvaluationResult[]` for any `Failed`; if found, return `HaltAggregation`. 2. Else scan for any `Pending`; if found, return `AwaitPending`. 3. Else (every result `Passed`) return `Proceed`. |
| **Failure Conditions** | Treating `AwaitPending` as equivalent to `Proceed` anywhere downstream is a defect — it silently bypasses Principle 8.4(c)'s ambiguous-Gate-failure escalation requirement. Any attempt, anywhere in this document, to resolve or consult a Weight Placeholder for a `gateCriterion: true` criterion is a defect that §1 and §3 already structurally prevent by filtering Gate Criteria out entirely — this component must never reach around that exclusion by, for example, trying to "weight" a Gate outcome's severity. |

---

## 6. Critical Failure interaction with weighting

| Aspect | Design |
|---|---|
| **Responsibility** | State, structurally and enforceably, that a confirmed Critical Failure applies as a **single, non-compounding override** to the Required-criteria aggregate's resulting Verdict — applied after Domain Aggregation Strategy (§7) produces its (reserved) output and before Bonus Weight Processing's (§4) contribution is added by Overall Evaluation Strategy (§8), per QRS §5.5.1 rule 3 and §5.10 steps 7–8. Like §5, this section designs the override *relationship*, never the override's own mechanism or magnitude — both remain QRS §5.12 item 9, explicitly deferred. |
| **Inputs** | Sprint 3 Phase 5's `CriticalFailureResult[]` (read-only, exact instances); Domain Aggregation Strategy's (§7) output (consumed, never mutated). |
| **Outputs** | A **Critical Failure Override Marker**: `NotTriggered`, or `Triggered` — citing **every** individually-confirmed `CriticalFailureResult` (QRS §5.5.1 rule 5's "each individually disclosed," never collapsed into one), while the override's own effect remains a single, non-compounding, `Unresolved` marker referencing §5.12 item 9. The triggering criterion's own `CriterionEvaluationResult` is never removed or overwritten anywhere — it remains exactly as Domain Aggregation Strategy (§7) already included it, per §5.5.1 rule 3's double-counting clarification. |
| **Dependencies** | Sprint 3 Phase 5's `CriticalFailureEngine` output; §7's output (read-only). |
| **Public Interfaces** | A `CriticalFailureWeightingOverrideInterface`-style contract: `evaluate(CriticalFailureResult[]): CriticalFailureOverrideMarker` — pure classification, structurally identical in shape to §5's Gate guard. |
| **Internal Lifecycle** | 1. Scan the given `CriticalFailureResult[]` for any `CriticalFailureStatus::Confirmed` — currently unreachable under Sprint 3's build, exactly as in §4 step 2, but checked regardless. 2. If one or more found, return `Triggered`, listing every confirmed instance individually. 3. If none found — including if some are `PendingHumanConfirmation` — return `NotTriggered`. **`PendingHumanConfirmation` is never treated as `Triggered`**: QRS §5.5.1 rule 2 requires an actual Human Reviewer confirmation before an override may take effect, and a still-pending concern must never silently escalate into an applied override. |
| **Failure Conditions** | Treating `PendingHumanConfirmation` as `Triggered` is a defect — it fabricates a confirmation that has not occurred, directly contradicting QRS §5.5.1 rule 2. Applying more than one override's worth of effect for multiple simultaneous confirmed Critical Failures is a defect (§5.5.1 rule 5's non-compounding requirement). Removing, hiding, or overwriting the triggering criterion's own result anywhere in §7's output is a defect (§5.5.1 rule 3). |

---

## 7. Domain Aggregation Strategy

| Aspect | Design |
|---|---|
| **Responsibility** | Define the **strategy contract** — not the formula — by which Sprint 3 Phase 4's already-produced, purely qualitative `DomainEvaluationResult[]` are combined with the Weight Resolution Pipeline's (§1) Domain/Criterion/Sub-Part Weight Placeholders into a per-Domain **weight-aware** outcome, reserving the actual combination arithmetic as `Unresolved` (QRS §5.10 step 6, §5.12 item 8) — the direct extension of Sprint 3 Phase 1 §4's own Domain Aggregation Pipeline design to a weighting-aware context, still stopping at exactly the same point. This does not replace or modify Sprint 3's frozen `DomainAggregationEngine` — it consumes that engine's output as a pure input. |
| **Inputs** | Sprint 3 Phase 4's `DomainEvaluationResult[]` (read-only, exact instances, including their preserved `CriterionEvaluationResult[]`); §1's Weighting Profile (Domain/Criterion/Sub-Part Weight Placeholders); each `CriterionEvaluationResult`'s already-declared Confidence band (Sprint 3 Phase 3, carried forward per QRS §5.8 rule 1). |
| **Outputs** | One **Weighted Domain Outcome** per Domain represented in the input: the original `DomainEvaluationResult` (unchanged, retained per QRS §5.10's "domain-level outcomes... retained and reported individually... one never a replacement for the other"); its Domain Weight Resolution (§2) — Placeholder or Exclusion Record; each contributing criterion's Criterion/Sub-Part Weight Placeholder(s) (§3) attached alongside its already-declared Confidence band; and a reserved, `Unresolved` slot for that Domain's eventual combined Required-criteria figure. |
| **Dependencies** | Sprint 3 Phase 4 `DomainAggregationEngine` output; §1 Weight Resolution Pipeline; QRS §5.8 rules 1, 5 (Confidence carried forward; Blended/Hybrid outcomes decomposed into sub-parts rather than treated as one opaque value). |
| **Public Interfaces** | A `DomainAggregationStrategyInterface`-style contract — deliberately an **interface**, not a fixed concrete class, because QRS §5.10 step 6's "combination mechanism" is exactly the numeric decision Chapter 5 reserves for Chapter 6 (§5.12 item 8). This is this document's first named extension point (see §10): whatever concrete formula a future, Chapter-6-authorized Sprint defines plugs in as a new implementation without redesigning anything upstream (Sprint 3's `DomainAggregationEngine`) or downstream (§8) of it. A single, always-`Unresolved`-returning conforming implementation may exist now purely for structural/testing purposes — its existence is not a defect, only its ever returning a non-`Unresolved` value would be. |
| **Internal Lifecycle** | 1. For each `DomainEvaluationResult`, resolve its Domain Weight Resolution (§2). 2. If `Excluded`: the Domain is still included in the output (never silently dropped, per QRS §5.2 rule 1) but carries no weighted contribution slot. 3. If `Included`: for each contributing `CriterionEvaluationResult`, attach its Criterion Weight Placeholder (and Sub-Part Weight Placeholders, if the outcome's Confidence band is `Blended`) and its already-declared Confidence band — attachment/decoration only, never computation. 4. Reserve, do not compute, the Domain's own combined Required-criteria figure (`Unresolved`, §5.12 item 8). 5. Return the full list of Weighted Domain Outcomes, one per Domain represented in the input, preserving Sprint 3 Phase 4's own ordering. |
| **Failure Conditions** | Any combined-figure slot resolving to a non-`Unresolved` value is a defect — structurally impossible under this design, never merely avoided by convention (mirroring WDP's own requirement for Bonus, applied here identically). A `CriterionEvaluationResult` attached to the wrong Domain, or omitted, is a defect — this strategy must match Sprint 3 Phase 4's own grouping exactly and never re-derive Domain membership itself. A `Blended` outcome collapsed into one opaque Confidence value rather than decomposed per sub-part is a defect (QRS §5.8 rule 5). |

---

## 8. Overall Evaluation Strategy

| Aspect | Design |
|---|---|
| **Responsibility** | Define the **strategy contract** for combining the Weighting Entry Guard (§5), Domain Aggregation Strategy's (§7) Weighted Domain Outcomes, the Critical Failure Override Marker (§6), and the Bonus Profile Outcome (§4) into the Submission's single overall result — sequenced exactly per QRS §5.10 steps 1, 6–9 (Gate check first; Required-criteria aggregate reserved; Critical Failure override applied-or-not; Bonus added-or-voided; final outcome assembled). Every numeric outcome remains `Unresolved`; this section designs sequencing and relationships only. |
| **Inputs** | §5's Weighting Entry Guard; §7's Weighted Domain Outcomes (all Domains); §6's Critical Failure Override Marker; §4's Bonus Profile Outcome; a reserved slot for the eventual single overall Required-criteria aggregate — a *further* combination across Domains, beyond §7's per-domain figures, per QRS §5.10's "Aggregation outputs" dual-output clarification (domain-level **and** overall, one never replacing the other). |
| **Outputs** | A single **Overall Evaluation Outcome**: `GateFailureOutcome` (if §5 returned `HaltAggregation` — minimal, citing the failing Gate, nothing below computed, mirroring Sprint 3 Phase 1 §1's own "proceeding directly to... Reporting"); `GateOutcomePending` (if §5 returned `AwaitPending` — neither pass nor fail, never guessed); or, on `Proceed`: the retained Weighted Domain Outcomes (§7, unchanged), the reserved overall Required-criteria aggregate (`Unresolved`), the applied-or-not Critical Failure Override Marker (§6), the (possibly voided) Bonus Profile Outcome (§4), and a reserved slot for the eventual categorical **Verdict** (QPES §5 — `Unresolved`, referencing §5.12 item 13, since no Verdict can be derived from an `Unresolved` aggregate). |
| **Dependencies** | §4, §5, §6, §7 — the terminal consumer of every other numbered component in this document. Has no direct dependency on any Sprint 3 engine; it only ever receives their outputs already processed by §4–§7. |
| **Public Interfaces** | An `OverallEvaluationStrategyInterface`-style contract — an interface for the same reason as §7: the cross-domain combination mechanism and the Verdict-banding convention (§5.12 items 8, 13) are both Chapter-6-deferred, making this the second, higher-level extension point (§10) a future Sprint's concrete strategy implements. |
| **Internal Lifecycle** | 1. Consult §5's Weighting Entry Guard; if `HaltAggregation`, return `GateFailureOutcome` immediately, citing the failing Gate — nothing below executes (QRS §5.10 step 1's short-circuit). If `AwaitPending`, return `GateOutcomePending` — never block indefinitely, never guess. 2. On `Proceed`: assemble the retained Weighted Domain Outcomes (§7) unchanged. 3. Reserve the overall Required-criteria aggregate slot (`Unresolved`). 4. Consult §6's Critical Failure Override Marker: if `Triggered`, record that the override supersedes step 3's reserved aggregate for Verdict purposes (§5.5.1 rule 3) — a recorded *relationship*, still no value computed. 5. If `Triggered`, defensively re-confirm §4's Bonus Profile Outcome is `Void` (§4 already guarantees this on its own; this is defense-in-depth, consistent with this engagement's established engine-level-defect discipline) — if it is not `Void`, this is a defect (see below). If `NotTriggered`, retain §4's (non-void) Bonus Profile Outcome as-is, additive, reserved. 6. Reserve the final Verdict slot (`Unresolved`, §5.12 item 13). 7. Assemble and return the complete Overall Evaluation Outcome — the top-level payload of §9's Final Evaluation Result Model. |
| **Failure Conditions** | A `Triggered` Critical Failure paired with a non-`Void` Bonus Profile Outcome reaching this component is a defect, caught here defensively even though §4 is designed to prevent it upstream. Any non-`Unresolved` value appearing in the overall aggregate or Verdict slot is a defect — no Chapter 6 exists, so no code path in this Sprint may legitimately produce one. Proceeding to step 2 despite `HaltAggregation` or `AwaitPending` is a sequencing defect. |

---

## 9. Final Evaluation Result Model

| Aspect | Design |
|---|---|
| **Responsibility** | The complete, top-level, immutable output type for one Weighting & Aggregation run — the direct structural fulfillment of Sprint 3 Phase 1 §9's own "Evaluation Result Model," which Sprint 3 named and reserved but never implemented (Sprint 3 stopped at Feedback Generation). Represents, completely and traceably, the outcome of resolving Weighting over an already-fully-evaluated Submission. |
| **Inputs** | Sprint 3 Phase 6's `FeedbackReport` (read-only, unchanged, never regenerated or paraphrased here); §8's Overall Evaluation Outcome; `RubricRepositoryInterface`'s own `configurationVersion`/`schemaVersion` (Sprint 1, for QPES Principle 8.5 reproducibility — exactly as Sprint 3 Phase 1 §9 already specified for its own, unbuilt version of this model). |
| **Outputs** | *(This component is itself an output type.)* At minimum: the governing rubric's `configurationVersion`/`schemaVersion`; the Gate outcome (§8's `GateFailureOutcome`/`GateOutcomePending`/`Proceed`-path result); the Weighted Domain Outcomes (§7); the reserved overall aggregate and Verdict slots (`Unresolved`, §8); the Critical Failure Override Marker and every individually-confirmed `CriticalFailureResult` (§6, full disclosure per §5.5.1 rule 5); the Bonus Profile Outcome (§4); the already-generated `FeedbackReport` (Sprint 3 Phase 6, carried forward verbatim); and a named Calibration Feedback reference slot (QPES §10 step 9/§14 — out-of-band, not computed here, only given a defined place to attach later). |
| **Dependencies** | Every component in this document (§1–§8); Sprint 3 Phase 6's `FeedbackReport`; Sprint 1's versioning fields. |
| **Public Interfaces** | Read-only accessors only (`getGateOutcome()`, `getWeightedDomainOutcomes()`, `getCriticalFailureDisclosures()`, `getBonusProfileOutcome()`, `getFeedbackReport()`, `getOverallAggregate()`, `getVerdict()` — the latter two returning the reserved/`Unresolved` marker) — no setter exposed outside the assembling pipeline's own construction step, mirroring both Sprint 3 Phase 1 §9's own stated discipline and Sprint 2's `RubricRuntime`/`Ready`-only-observability precedent. |
| **Internal Lifecycle** | Constructed exactly once, in full, at the end of a Weighting & Aggregation run — whether it terminates early at Gate failure/pending or completes the full sequence through §8; immutable thereafter. A re-evaluation produces a new instance, never an in-place mutation (QPES Principle 8.5; Schema §2's immutability discipline, already applied identically to every Sprint 3 result type). |
| **Failure Conditions** | Any attempt to read a field before the model is fully assembled is prevented structurally — never guarded by a runtime null-check convention (identical to Sprint 3 Phase 1 §9's own requirement). A `FeedbackReport` that does not correspond to the same evaluation run as the `Overall Evaluation Outcome` being assembled alongside it (e.g., mismatched submissions) is a defect this model's constructor must reject, never silently accept. |

---

## 10. Extension Points for Future Weighting Profiles

Directly parallels Sprint 3 Phase 1 §10's own AI-Evaluator-Extension-Point framing, applied here to weighting. **No numeric value, formula, or Project Type is introduced by naming these points** — only where a future, explicitly-scoped and Chapter-6-authorized Sprint would plug one in.

| Extension Point | What it is | Where it plugs in |
|---|---|---|
| **(a) Weighting Profile Registry population** | Populating real, non-`null` Weight Placeholder values (moving `placeholderStatus` from `Unresolved` to `Assigned`, per Schema §9) for all nine Project Types. | The Registry's *read* interface (§1's dependency) is already stable under this design; a future Sprint only ever needs to populate data, never change how §1–§9 consume it — exactly as populating the Evaluation Methodology Registry (Sprint 3 Phase 3) required no change to Sprint 3 Phase 1's own design. |
| **(b) `DomainAggregationStrategyInterface`** and **`OverallEvaluationStrategyInterface`** | The two named swap points where an actual combination formula (once Chapter 6 authorizes one) plugs in as a new concrete implementation. | §7 and §8 respectively — exactly as Sprint 3's `CriterionEvaluator` interface let evaluator strategies vary without touching `CriterionEvaluationEngine`. |
| **(c) Confidence-differential mechanism** | The not-yet-specified adjustment applied to a Moderate-confidence outcome relative to a High-confidence one (QRS §5.8 rules 4, 7; §5.12 items 6, 16). | §7's per-criterion attachment step (Internal Lifecycle step 3) — a named home, not a definition. |
| **(d) Critical Failure override mechanism/magnitude** and **Bonus magnitude/ceiling** | The specific numeric mechanism QRS §5.12 items 9 and 10 defer. | §6 and §4 respectively — extending either to apply a real value, once authorized, requires no change to §1, §2, §3, §5, §7, §8, or §9. |
| **(e) Verdict-banding convention** | The eventual mapping from a resolved overall aggregate to a categorical Verdict (QRS §5.12 item 13). | §9's reserved `getVerdict()` slot. |
| **(f) A future, tenth Project Type** | Per QRS §5.4.1's own extensibility requirement. | Requires only a new QRS Chapter 1 entry and a new Weighting Profile Registry entry set; no component in this document requires modification, since every one of them resolves behavior from `ProjectTypeId` plus Registry/Repository lookups, never a hardcoded Project Type list. |
| **(g) Calibration Feedback sink** | The recording-contract-only concept Sprint 3 Phase 1 §10 already deferred, unchanged here (QPES §14 mitigation 6, §17.2; QRS §5.12 item 14). | §9 names a slot for it; this document does not design the sink itself. |

---

## 11. Component Dependency Graph

```mermaid
graph TD
    subgraph Frozen["Sprint 1 + 2 + 3 (frozen, unmodified)"]
        REPO["RubricRepositoryInterface"]
        S3["Sprint 3 outputs:<br/>CriterionEvaluationResult[]<br/>DomainEvaluationResult[]<br/>GateEvaluationResult[]<br/>CriticalFailureResult[]<br/>FeedbackReport"]
    end

    subgraph New["Sprint 4 (designed, not implemented)"]
        WREG["Weighting Profile Registry<br/>(new, additive; Weight Placeholders only)"]
        P1["1. Weight Resolution Pipeline"]
        P2["2. Domain Weight Resolution"]
        P3["3. Criterion Weight Resolution"]
        P4["4. Bonus Weight Processing"]
        P5["5. Gate <-> Weighting"]
        P6["6. Critical Failure <-> Weighting"]
        P7["7. Domain Aggregation Strategy"]
        P8["8. Overall Evaluation Strategy"]
        P9["9. Final Evaluation Result Model"]
    end

    REPO --> P1
    WREG --> P1
    P1 --> P2
    P1 --> P3
    P2 --> P3
    P3 -->|Bonus Contribution Placeholders| P4

    S3 -->|GateEvaluationResult[]| P5
    S3 -->|CriticalFailureResult[]| P6
    S3 -->|GateEvaluationResult[] + CriticalFailureResult[] + DomainEvaluationResult[]| P4
    S3 -->|DomainEvaluationResult[]| P7
    P2 --> P7
    P3 --> P7

    P5 -->|Weighting Entry Guard| P8
    P6 -->|Critical Failure Override Marker| P8
    P7 -->|Weighted Domain Outcomes| P8
    P4 -->|Bonus Profile Outcome| P8

    P8 --> P9
    S3 -->|FeedbackReport| P9
    REPO -->|configurationVersion/schemaVersion| P9
```

**Explicit confirmation — no numeric weight, formula, threshold, or Verdict-banding rule defined.** Every reserved slot named above is `Unresolved`/`null`. No Sprint 1, Sprint 2, or Sprint 3 file was read for any purpose other than confirming its existing, frozen shape; none was modified.

---

## 12. Traceability to QRS §5.12's Seventeen Open Numeric Decisions

Every item remains exactly as unresolved after this design as before it. Each is given a named, reserved home; none is resolved, narrowed, or given a default.

| # | Open Numeric Decision | Named home in this design |
|---|---|---|
| 1 | Unit/scale of domain & criterion emphasis | Weighting Profile Registry's global `unit` field (§0.1) — consulted, never set, by §1–§3. |
| 2 | Per-domain emphasis value (19 × 9 profiles) | Domain Weight Resolution (§2). |
| 3 | Per-criterion emphasis value + Provisional treatment | Criterion Weight Resolution (§3). |
| 4 | Sub-part contribution ratio (Hybrid) | Criterion Weight Resolution (§3), Level 4. |
| 5 | AI Evaluator confidence escalation threshold | Owned by Sprint 3 Phase 3's Criterion Evaluation (QRS §5.10 step 3); assumed already-resolved-per-criterion by the time an outcome reaches Domain Aggregation Strategy (§7) per QRS §5.8 rule 2 — not itself designed here. |
| 6 | Moderate-confidence differential mechanism | Domain Aggregation Strategy (§7); Extension Point 10(c). |
| 7 | N/A renormalization mechanism | Domain Aggregation Strategy (§7)'s combined-figure reservation. |
| 8 | Required-criteria aggregate combination mechanism | Domain Aggregation Strategy (§7, per-domain) and Overall Evaluation Strategy (§8, cross-domain); Extension Point 10(b). |
| 9 | Critical Failure override mechanism/magnitude | Critical Failure interaction with weighting (§6); Extension Point 10(d). |
| 10 | Bonus magnitude/ceiling/diminishing-returns | Bonus Weight Processing (§4); Extension Point 10(d). |
| 11 | Per-criterion Required vs. Bonus designation | Criterion Weight Resolution (§3) — a Registry-sourced fact this component structurally represents. |
| 12 | Critical Failure condition list beyond Academic Integrity | Critical Failure interaction with weighting (§6) — named as a Registry-sourced list Chapter 6 must populate, never inferred ad hoc by any engine. |
| 13 | Rounding/precision/Verdict-banding convention | Overall Evaluation Strategy (§8) and Final Evaluation Result Model's (§9) reserved Verdict slot; Extension Point 10(e). |
| 14 | Calibration cadence and statistical threshold | Final Evaluation Result Model's (§9) named Calibration slot; Extension Point 10(g). |
| 15 | Objective Engine measurement thresholds not in QRS Ch.4 | Inherited scope of Sprint 3 Phase 3's `ObjectiveEngineEvaluator`; acknowledged, not owned by this document. |
| 16 | Weight/Confidence-differential scaling relationship | Domain Aggregation Strategy's (§7) per-criterion attachment step; Extension Point 10(c). |
| 17 | Numeric form of domain-level outcomes & overall aggregate | Domain Aggregation Strategy (§7) and Overall Evaluation Strategy's (§8) reserved slots. |

---

## Summary of open items deliberately left for a future Sprint 4 phase, not resolved here

1. **Populating the Weighting Profile Registry** (§0.1) with `Unresolved` Weight Placeholders for all nine Project Types is real implementation work, analogous to Sprint 3 Phase 3's population of the Evaluation Methodology Registry — not attempted in this design-only phase.
2. **Concrete implementations of `DomainAggregationStrategyInterface` and `OverallEvaluationStrategyInterface`** (§7, §8) remain contracts only, exactly as Sprint 3 Phase 1 §10 left the AI Evaluator extension point as a contract only.
3. **The Final Evaluation Result Model** (§9) is specified but not implemented — no code exists for it yet, matching Sprint 3 Phase 1 §9's own original, still-unfulfilled specification.
4. **Every one of QRS Chapter 5 §5.12's seventeen Open Numeric Decisions** (§12 above) remains exactly as unresolved after this design as before it — this phase does not narrow that list, only builds the complete structure around it.
5. **QRS Chapter 6 itself does not exist.** Nothing in this design, or in any future Sprint 4 implementation phase building on it, may assign a production Weight Placeholder value until a Chapter 6 (or an equivalent, explicitly-authorized governing document) exists to authorize it.

No code was written, no existing Sprint 1, Sprint 2, or Sprint 3 file was modified, and no numeric weight, percentage, formula, or threshold was introduced anywhere in this design. Stopped after Sprint 4 – Phase 1 as instructed.
