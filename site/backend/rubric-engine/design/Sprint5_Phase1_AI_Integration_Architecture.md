# Sprint 5 – Phase 1: AI Integration Architecture (Design Document)

**Mode:** Design only. No code was written and no existing file was modified in producing this document.
**Grounded exclusively in:** `Sprint4_Approval.md`, `Sprint4_Review.md` (Sprint 4's own frozen approval/review record), `design/Sprint3_Phase1_Evaluation_Engine_Architecture.md`, `design/Sprint4_Phase1_Weighting_Architecture.md`, `QPES_v1.0.md`, `QRS_v1.0.md` (Chapters 1–5), and `Weighting_Design_Principles.md` (WDP). No other document was consulted for design authority.

## 0. Scope boundary and grounding

This document designs the **AI Integration Layer** — the concrete architecture behind the single extension point every prior phase of this engagement has named and deliberately left unfilled: the `AIEvaluator` category QPES §12.2 defines, QRS Chapter 4 §4.0.1 operationalizes, and Sprint 3 Phase 3's `UnavailableAIEvaluator` currently stands in for as "a conforming, inert stand-in until that extension point is filled by a future Sprint" (its own docblock). `Sprint3_Review.md`'s own Sprint 4 readiness punch list (Finding 9) named exactly three items as unbuilt and reserved for a future Sprint: **a concrete AI Evaluator implementation, the Human Reviewer intake/queue mechanism, and the Calibration Feedback sink.** Sprint 4 addressed Weighting & Aggregation instead (`Sprint4_Approval.md` §1) and its own Sprint 5 readiness punch list (`Sprint4_Review.md` §11) does not touch AI at all — these three items have remained untouched since Sprint 3 Phase 7 closed. This document is the design phase that picks them up.

Per the explicit constraints on this phase, this document defines **mechanism, not magnitude, and abstraction, not provider**: no AI provider, model, or prompt is named anywhere below, and every place QRS Chapter 5 §5.12 or QPES defers a number remains deferred here too, consistent with every prior Phase 1 design document in this engagement.

### 0.1 The critical dependency gap this design must bridge

Three frozen Sprint 3 artifacts define the exact, narrow boundary this design must fit inside without modification:

- **`CriterionEvaluator`** (Sprint 3 Phase 3, `criterion-evaluation/CriterionEvaluator.php`) — the interface every Evaluator Strategy conforms to: `evaluate(CriterionMethodology $methodology, array $evidence): CriterionEvaluationResult`. One criterion, one call, evidence already filtered and floor-checked by the caller. Any real AI Evaluator this design produces must conform to this exact signature — it is not renegotiable.
- **`UnavailableAIEvaluator`** (Sprint 3 Phase 3) — the current, frozen, inert implementation of that interface for the `AIEvaluator` category. It never calls a provider and always returns `CriterionFinding::Pending` / `ConfidenceBand::NotApplicable`. This design's AI Evaluator is architecturally its replacement, not its modification — `UnavailableAIEvaluator` itself is never touched.
- **`HumanReviewerEvaluator`** (Sprint 3 Phase 3) and **`CriticalFailureStatus::PendingHumanConfirmation`** (Sprint 3 Phase 5) — the two frozen touchpoints a real Human Review Workflow must attach to. Both already exist, both are already honest about doing nothing (`HumanReviewerEvaluator`'s own docblock: "No human review intake mechanism is implemented in this phase, so this finding remains Pending").

**A structural constraint discovered while grounding this design, recorded here rather than silently designed around:** `CriterionEvaluationEngine`'s constructor (Sprint 3 Phase 3, frozen) type-hints its AI-Evaluator collaborator parameter as the concrete class `UnavailableAIEvaluator`, not the `CriterionEvaluator` interface:

```
private readonly UnavailableAIEvaluator $aiEvaluator = new UnavailableAIEvaluator(),
```

Because this parameter is typed to the concrete stub rather than the interface, no other `CriterionEvaluator`-conforming class — including a real AI Evaluator this design produces — can be substituted for it without either (a) widening this one constructor parameter's type to `CriterionEvaluator` (a minimal, purely-widening, non-breaking signature change, since `UnavailableAIEvaluator` already implements `CriterionEvaluator` and remains a valid default), or (b) some other mechanism not yet identified. This document does not perform that widening — it is an existing-file modification, forbidden under this phase's constraints — but records it explicitly as a **named, blocking dependency reserved for future implementation** (see §12(d), §16, and the Phase 4 roadmap entry below), rather than silently assuming it away.

### 0.2 What this design builds on, unmodified

- **Sprint 1 Runtime Foundation, Sprint 2 Core Engine, Sprint 3 Evaluation Engine, Sprint 4 Weighting & Aggregation** — all frozen per their own approval records. This design reads `CriterionEvaluator`, `CriterionMethodology`, `CriterionMethodologySubPart`, `CriterionEvaluationResult`, `EvidenceObject`, `EvidenceCollection`, `Enum\EvaluatorType`, `Enum\ConfidenceBand`, `Enum\CriterionFinding`, `UnavailableAIEvaluator`, `HumanReviewerEvaluator`, `HybridEvaluator`, `CriticalFailureResult`, `Enum\CriticalFailureStatus` as fixed, read-only shapes — every one of them is consumed exactly as frozen, never re-derived or duplicated.
- **QPES Principle 8.1** ("AI never invents scores... may never be asked to produce a single, unscoped, holistic project score") and **8.2** ("no evaluation outcome may exist without a documented evidentiary basis") govern every component below structurally, not as a convention to remember.
- **QRS Chapter 4 §4.0.1, §4.0.4** (Evaluator categories; Expected Confidence bands, Moderate for AI Evaluator outcomes) and **QRS Chapter 5 §5.8** (Confidence-Aware Aggregation, already frozen and unmodifiable) constrain the shape of everything this AI Evaluator may ever produce.

---

## 1. Overall AI Integration Architecture

| Aspect | Design |
|---|---|
| **Responsibility** | Provide a real, provider-agnostic, evidence-grounded implementation of the `AIEvaluator` category (QPES §12.2, QRS §4.0.1) that conforms to the frozen `CriterionEvaluator` interface — nothing more. The AI Integration Layer is not a new top-level pipeline stage; it is the internal architecture behind exactly one already-designed extension point (`design/Sprint3_Phase1_Evaluation_Engine_Architecture.md` §10), plus the two collaborating workflows (Human Review, Calibration) that same section already named as necessary but deferred. |
| **Inputs** | A `CriterionMethodology` (Sprint 3 Phase 3, declares the criterion's Evaluator category, Evaluation Method, Expected Confidence band, and required Evidence Types) and an `EvidenceObject[]` already filtered to that criterion and already confirmed non-empty (Sprint 3 Phase 3's own Minimum-Evidence-Required floor check, run by `CriterionEvaluationEngine` before any Evaluator is ever invoked) — exactly `CriterionEvaluator::evaluate()`'s existing signature, nothing added. |
| **Outputs** | One `CriterionEvaluationResult`, scoped to exactly the one criterion given, with `evaluatorType: AIEvaluator`, `confidenceBand: Moderate` (QRS §4.0.4 — categorical, fixed for every AI Evaluator outcome), a non-empty `citedEvidenceIds` drawn only from the evidence actually given, and — as an additive, out-of-band record never touching this frozen shape — one **AI Judgment Provenance Record** (§9) carrying whatever finer-grained information the escalation, calibration, and audit workflows need that the frozen `CriterionEvaluationResult` has no field for. |
| **Dependencies** | `CriterionEvaluator` (interface, conformed to); `CriterionMethodology`/`CriterionMethodologySubPart` (read-only input); `EvidenceObject`/`EvidenceCollection` (read-only input, already produced by Sprint 3 Phase 2 before this layer is ever reached); `CriterionEvaluationEngine` as sole caller (§0.1's noted constructor-typing dependency). Never depends on Domain Aggregation, Gate Criteria, Critical Failure, Weighting, or Final Evaluation (Sprint 3 Phase 4–5, Sprint 4) — those all run *after* Criterion Evaluation completes and never call back into it. |
| **Public Interfaces** | No new interface at this top level — the AI Integration Layer's only externally-visible contract is `CriterionEvaluator` itself, already frozen. Every interface named in §2–§8 below is internal to this layer's own implementation, invisible to `CriterionEvaluationEngine` and every other frozen caller. |
| **Internal Lifecycle** | See §15 (consolidated). |
| **Failure Conditions** | See §16 (consolidated). |

---

## 2. AI Provider Abstraction Layer

| Aspect | Design |
|---|---|
| **Responsibility** | Abstract over "any AI provider capable of evidence-grounded, criterion-scoped judgment" behind one provider-agnostic contract, so that a concrete provider integration can be added, replaced, or run alongside another without redesigning anything above it — directly extending Sprint 3 Phase 1 §10's own framing ("Multiple concrete implementations may conform simultaneously... the contract does not assume a single global AI backend"), now given a dedicated abstraction layer rather than being folded directly into the Evaluator Strategy. |
| **Inputs** | *(To the contract itself)* — a provider-agnostic **AI Judgment Request**: the criterion's description/scope (from `CriterionMethodology`, never the whole Rubric), a transformed representation of the given Evidence (§6 output, never raw `EvidenceObject`s directly, never the Submission), and a reference to which Prompt Template (§5) governs this request. No field of any kind through which a holistic, cross-criterion, or unscoped score could be requested — structurally impossible by the request shape's own design, mirroring Sprint 3 Phase 1 §10's identical guarantee. |
| **Outputs** | *(From a conforming implementation)* — a provider-agnostic **AI Judgment Response**: a scoped finding for the one criterion given, a provider-defined confidence signal (opaque shape — see §9), and a set of evidence citations referencing only identifiers from the Evidence given in the request. No numeric score, no free-form unscoped commentary presented as authoritative. |
| **Dependencies** | Nothing from Sprint 1–4 directly — this layer sits entirely below the AI Evaluator (§3) and has no awareness of `CriterionEvaluator`, `CriterionEvaluationResult`, or any rubric-engine type. This isolation is deliberate: a provider integration must be swappable without any rubric-engine-side type ever changing. |
| **Public Interfaces** | An `AIProviderInterface`-style contract (name illustrative, not fixed, per every prior Phase 1 document's own convention): one method, conceptually `submit(AIJudgmentRequest): AIJudgmentResponse`. Multiple concrete implementations may be registered simultaneously via a **Provider Registry** (mirroring `WeightingProfileRegistry`/`EvaluationMethodologyRegistry`'s established eager-load, criterionId-or-Project-Type-keyed pattern) — *which* provider serves which criterion or Project Type is data the Provider Registry holds, not logic the AI Evaluator (§3) hardcodes. Populating that registry with real provider bindings is real implementation work, **reserved for future implementation** (§12(a), Phase 2 roadmap). |
| **Internal Lifecycle** | See §15 (consolidated). |
| **Failure Conditions** | An implementation that throws, times out, or returns a response failing the citation-integrity check (§4, §16) is a provider-level failure, handled uniformly by §10 (AI Failure & Retry Strategy) regardless of which concrete provider produced it — this layer never lets a provider-specific failure mode leak upward as a provider-specific exception type the AI Evaluator (§3) would need to special-case. |

---

## 3. AI Evaluator Interfaces

| Aspect | Design |
|---|---|
| **Responsibility** | The concrete `CriterionEvaluator`-conforming class this entire document exists to make possible — formally specifying, in full, the `AIEvaluatorStrategy` contract Sprint 3 Phase 1 §10 already sketched (`evaluate(criterionDescription, EvidenceItem[]): {finding, confidence, citedEvidence[]}`), now reconciled exactly against the frozen `CriterionEvaluator::evaluate(CriterionMethodology, EvidenceObject[]): CriterionEvaluationResult` signature it must actually implement. |
| **Inputs** | Identical to `CriterionEvaluator`'s existing signature — no widening, no new parameter. |
| **Outputs** | One `CriterionEvaluationResult`, exactly as §1 states, plus the out-of-band AI Judgment Provenance Record (§9). |
| **Dependencies** | The AI Provider Abstraction Layer (§2, via the Provider Registry) for the actual judgment; the Evidence-to-AI Transformation Pipeline (§6) to build the request; the Prompt Management Architecture (§5) to select the governing template; the AI Request/Response Pipeline (§4) as the internal sequencing all of the above is composed through. Never depends on Human Review (§7) directly — escalation *to* Human Review is a decision `CriterionEvaluationEngine` (Sprint 3 Phase 3, frozen, §3's own Confidence Resolution and Escalation step) makes after receiving this Evaluator's output, not something this Evaluator triggers itself. |
| **Public Interfaces** | The concrete class conforms to `CriterionEvaluator` and to nothing else externally — from `CriterionEvaluationEngine`'s point of view, a real AI Evaluator and `UnavailableAIEvaluator` are interchangeable, per the exact "swap without redesign" guarantee Sprint 3 Phase 1 §10 already promised. |
| **Internal Lifecycle** | See §15 (consolidated). |
| **Failure Conditions** | An implementation of this contract that returns a `CriterionEvaluationResult` with empty `citedEvidenceIds`, or with any cited ID not present in the `EvidenceObject[]` it was given, is non-conformant and must never reach `CriterionEvaluationEngine` — rejected inside the AI Request/Response Pipeline (§4) before construction, per Sprint 3 Phase 1 §10's identical, already-established rule. |

---

## 4. AI Request/Response Pipeline

| Aspect | Design |
|---|---|
| **Responsibility** | Sequence the internal steps between "AI Evaluator invoked with a criterion and its evidence" and "one conformant `CriterionEvaluationResult` returned" — the AI Evaluator's own equivalent of `CriterionEvaluationEngine::evaluate()`'s own six-step sequencing (Sprint 3 Phase 3, frozen), scoped one further level down. |
| **Inputs** | The `CriterionMethodology` and `EvidenceObject[]` the AI Evaluator (§3) was itself given. |
| **Outputs** | One `CriterionEvaluationResult` (returned to `CriterionEvaluationEngine`) and one AI Judgment Provenance Record (§9, recorded out-of-band). |
| **Dependencies** | Evidence-to-AI Transformation (§6); Prompt Management (§5); AI Provider Abstraction Layer (§2); AI Confidence Handling (§9) for response interpretation; AI Failure & Retry Strategy (§10) for the failure path. |
| **Public Interfaces** | Internal to the AI Evaluator's own implementation — not a contract any other component (frozen or new) calls directly. |
| **Internal Lifecycle** | 1. Transform the given Evidence into the provider-agnostic form the request needs (§6). 2. Resolve the governing Prompt Template for this criterion via the Prompt Template Registry (§5) — a missing template entry is a configuration defect (§16), never silently skipped. 3. Resolve the governing provider via the Provider Registry (§2) for this criterion/Project Type. 4. Assemble and submit the AI Judgment Request. 5. On a successful response: validate citation integrity (every cited identifier must resolve to an `EvidenceObject.evidenceId` actually given — §3's Failure Conditions); reject and treat as a failure (§10) if this check fails. 6. Map the validated response into a `CriterionEvaluationResult` (`evaluatorType: AIEvaluator`, `confidenceBand: Moderate` fixed per QRS §4.0.4, `citedEvidenceIds` from the validated citation set) and one AI Judgment Provenance Record (§9). 7. On any failure at any step (provider outage, timeout, malformed response, failed citation-integrity check): follow §10, never fabricate step 6's output from a failed attempt. |
| **Failure Conditions** | See §16 (consolidated); this pipeline is where every AI-specific failure mode named there is actually detected. |

---

## 5. Prompt Management Architecture

**No prompt text, wording, or example is defined anywhere in this section, per this phase's explicit exclusion.** This section defines only where a prompt would eventually live, how it would be identified and versioned, and how that identity flows into traceability — never its content.

| Aspect | Design |
|---|---|
| **Responsibility** | Define a **Prompt Template Registry** — a new, additive data source, keyed by `criterionId` (mirroring the Evaluation Methodology Registry's own established `criterionId`-keyed, additive pattern, Sprint 3 Phase 1 §0.1), each entry reserved and unresolved (mirroring the Weight Placeholder Object's own "declare now, unused" pattern, `Rubric_Configuration_Schema.md` §9, Sprint 4 Phase 1 §0.1) until a future, explicitly-scoped phase actually authors prompt content. |
| **Inputs** | A `criterionId` (and, where a criterion's methodology is Hybrid, the specific `subPartId` — Sprint 3 Phase 3's `CriterionMethodologySubPart`) identifying which template governs a given AI Judgment Request. |
| **Outputs** | A **Prompt Template Reference**: at minimum, a stable template identifier and a version identifier — never the template's actual content within this design. The version identifier is the load-bearing field: per QPES Principle 8.5 (reproducibility), a past AI Judgment must remain reconstructable under the exact template version that actually produced it, even after that template is later revised — exactly the same discipline QPES/QRS already apply to rubric `configurationVersion`/`schemaVersion`. |
| **Dependencies** | None from Sprint 1–4 — a new, self-contained registry, joined to the rest of the system only by `criterionId`. |
| **Public Interfaces** | A `PromptTemplateRegistryInterface`-style contract: `getTemplateReference(criterionId, ?subPartId): PromptTemplateReference`, mirroring `EvaluationMethodologyRegistry::getMethodology()`'s own shape and failure posture (a missing entry throws, never silently defaults). |
| **Internal Lifecycle** | Loaded once, eagerly, at construction (mirroring `WeightingProfileRegistry`'s established eager-load pattern); read-only thereafter. |
| **Failure Conditions** | A criterion whose methodology declares `AIEvaluator` (or a Hybrid sub-part declaring it) but has no corresponding Prompt Template Registry entry is an engine-level configuration defect, never silently defaulted to a generic or missing template — identical in spirit to `CriterionMethodologyNotFoundException`'s own established posture. **Actually authoring template content for any of the 74 criteria is reserved for future implementation** (§12(b), Phase 2 roadmap) — this design only guarantees a named, versioned slot exists for each. |

---

## 6. Evidence-to-AI Transformation Pipeline

| Aspect | Design |
|---|---|
| **Responsibility** | Transform the `EvidenceObject[]` the AI Evaluator was given — already filtered to this criterion, already floor-checked, per Sprint 3 Phase 3's own upstream guarantees — into whatever provider-agnostic representation the AI Provider Abstraction Layer's request shape (§2) requires, without ever expanding scope beyond what was given. |
| **Inputs** | The exact `EvidenceObject[]` the AI Evaluator received — never a re-fetch of additional evidence, never access to the Submission's raw artifacts beyond what Sprint 3 Phase 2's Evidence Processing Pipeline already extracted and classified. This is a direct, structural reinforcement of QPES Principle 8.1's "never the whole Submission" guarantee, applied one layer further down than Sprint 3 Phase 1 §10 originally stated it. |
| **Outputs** | A provider-agnostic Evidence representation suitable for inclusion in an AI Judgment Request (§2) — content-bearing but never provider-shaped (no provider-specific serialization format is chosen here). |
| **Dependencies** | `EvidenceObject`, `Enum\EvidenceType` (Sprint 3 Phase 2, frozen, read-only). |
| **Public Interfaces** | An `EvidenceTransformerInterface`-style contract, potentially one implementation per `EvidenceType` (mirroring Sprint 3 Phase 2's own `EvidenceClassifierInterface` plurality precedent) — a Structural-Evidence transformer renders source/config content differently than a Documentary-Evidence transformer renders prose, for example, without this design specifying either rendering. |
| **Internal Lifecycle** | For each given `EvidenceObject`, dispatch to the transformer matching its `evidenceType`; concatenate/assemble the transformed set, respecting whatever size or redaction constraint the Security & Privacy Considerations (§11) impose, into the request's Evidence field. |
| **Failure Conditions** | An `EvidenceType` with no registered transformer is a configuration defect (mirrors §2's identical posture for an unregistered provider). Silently dropping an `EvidenceObject` because its content is inconvenient to transform (e.g., a large artifact) is never permitted — either transform it (possibly abridged, per a **reserved-for-future-implementation** size policy) or fail loudly; never omit without record. |

---

## 7. Human Review Workflow

| Aspect | Design |
|---|---|
| **Responsibility** | Give `HumanReviewerEvaluator`'s already-honest "Pending, awaiting a human determination" outcome (Sprint 3 Phase 3, frozen) an actual intake, assignment, and confirmation mechanism — the concrete realization of QPES §12.3's authority claim ("Human Judgment... is authoritative") and QRS §5.9's Human Override Rules, neither of which can take effect while no reviewer mechanism exists to exercise them. |
| **Inputs** | Every criterion whose finalized state is `CriterionFinding::Pending` with `evaluatorType: HumanReviewer` (routed there either as the criterion's *designated* primary Evaluator per its `CriterionMethodology`, or via AI-Confidence escalation, §9); every `CriticalFailureResult` with `status: PendingHumanConfirmation` (Sprint 3 Phase 5, frozen) — the same intake mechanism serves both origins, since QRS §5.5.1 rule 2 already establishes that a criterion's ordinary Human Reviewer confirmation and its Critical Failure confirmation are the same event where they coincide, never duplicated. |
| **Outputs** | A **Human Review Determination**: the reviewer's finalized finding, the specific evidence they examined (QRS §5.9 rule 3's citation requirement, extending QPES Principle 8.2 to human reviewers), and a reference to which prior finding (if any — Objective, AI-Assisted, or none) it supersedes. This determination becomes the criterion's new, authoritative `CriterionEvaluationResult` — per QRS §5.9 rule 1, it supersedes the prior finding for aggregation purposes, and per rule 2, the superseded finding is retained in the record, never discarded. |
| **Dependencies** | `HumanReviewerEvaluator` and its `Pending` output (Sprint 3 Phase 3, frozen, consumed read-only); `CriticalFailureResult`/`CriticalFailureStatus` (Sprint 3 Phase 5, frozen, consumed read-only); the AI Judgment Provenance Record (§9), for cases where escalation originated from a low-confidence AI finding rather than a criterion's standing Human-Reviewer-by-design methodology. |
| **Public Interfaces** | A `HumanReviewIntakeInterface`-style contract for enqueueing a pending item, and a `HumanReviewDeterminationRecorderInterface`-style contract for recording a reviewer's finalized determination — two narrow, symmetric contracts rather than one broad one, so that intake (a routing concern) and recording (an authority/traceability concern, QRS §5.9) remain separately testable. Reviewer assignment logic, queue prioritization, and any reviewer-facing interface are explicitly **reserved for future implementation** (§12(e), Phase 5 roadmap) — out of architectural scope for a backend evaluation-engine design, per this phase's own "no UI" exclusion. |
| **Internal Lifecycle** | 1. A criterion reaches `Pending`/`HumanReviewer` (by design or by escalation). 2. It is enqueued via the intake contract, carrying its cited Evidence and, if escalation-originated, the AI Judgment Provenance Record that triggered escalation. 3. *(Reserved: assignment/queueing mechanics.)* 4. A reviewer's determination is recorded via the recorder contract, evidence-cited (QRS §5.9 rule 3) — an uncited determination is rejected, never accepted (§16). 5. The determination becomes the criterion's finalized `CriterionEvaluationResult` for all downstream purposes (Domain Aggregation, Gate/Critical-Failure, Weighting — all Sprint 3/4, frozen, unaware of *how* a criterion was finalized, only that it was). 6. Per QRS §5.9 rule 4, a recorded determination is never mutated in place; correcting a past determination requires a new evaluation cycle, not an in-place edit. |
| **Failure Conditions** | A Human Review Determination recorded without cited evidence is non-conformant and must be rejected before it can supersede any prior finding (QRS §5.9 rule 3, structurally enforced here, not left to reviewer discipline). A determination that arrives after its governing evaluation run has already been finalized and reported is handled per QRS §5.9 rule 4 (a new cycle, never a retroactive in-place edit) — this workflow must never expose a code path that mutates an already-reported `CriterionEvaluationResult`. |

---

## 8. Calibration Workflow

| Aspect | Design |
|---|---|
| **Responsibility** | The concrete realization of the "Calibration Feedback sink" Sprint 3 Phase 1 §10 named as required but explicitly deferred, and QPES §14 mitigation 6 requires structurally ("requires periodic comparison of AI-Assisted and Objective outcomes against Human Judgment outcomes... QPES does not itself define the calibration cadence or statistical method... but the requirement that calibration occur is binding"). This is a **recording contract only** — it defines what gets captured, never the comparison algorithm, cadence, or statistical method, all of which QRS §5.12 item 14 explicitly and separately defers to Chapter 6. |
| **Inputs** | Every AI Judgment Provenance Record (§9) produced for a criterion; wherever the same criterion, for the same submission, was later also finalized (or overridden) by a Human Review Determination (§7), that determination too — the pairing of "what the AI said" against "what the human ultimately determined" is the entire content of what this sink captures. |
| **Outputs** | A **Calibration Record**: the AI Judgment Provenance Record, the corresponding Human Review Determination (where one exists — most AI judgments are never escalated or independently reviewed, and calibration coverage is itself a Chapter-6/operational question, not resolved here), and enough context (criterion, Prompt Template version, provider identity) to later analyze agreement patterns per template version and per provider, consistent with QPES §16.3's flagged risk ("temporal stability of AI-Assisted judgment across model versions is an open research question"). |
| **Dependencies** | AI Judgment Provenance Record (§9); Human Review Workflow's Determination output (§7). Never depends on, and never feeds back into, any already-finalized `CriterionEvaluationResult` — calibration is read-only, out-of-band, and per QPES §10 step 9, occurs continuously across submissions over time, never per-submission. |
| **Public Interfaces** | A `CalibrationRecorderInterface`-style contract: `record(AIJudgmentProvenanceRecord, ?HumanReviewDetermination): void` — write-only from this design's point of view; any reporting, dashboarding, or statistical-comparison interface that reads this sink back out is explicitly **reserved for future implementation** (§12(f), Phase 6 roadmap), consistent with QPES §17.4's roadmap item ("cautious evaluation of any future calibrated statistical/ML aggregation layer, only once sufficient real, independently-labeled evaluation-outcome data exists"). |
| **Internal Lifecycle** | Invoked once per AI Judgment (always) and updated once per corresponding Human Review Determination (if and when one occurs) — never batched, never delayed past the event that produces each half of the pair, so that the sink's own record stays trivially traceable to the run that produced it (QPES Principle 8.5). |
| **Failure Conditions** | A Calibration Record that cannot be traced back to a specific, still-resolvable `criterionId`, Prompt Template version, and provider identity is incomplete and must be rejected at write time — an untraceable calibration record is worse than none, since it would corrupt exactly the drift-detection QPES §14 mitigation 6 exists to enable. This sink must never be used to silently retrain, fine-tune, or recalibrate the AI Evaluator (§3) automatically — WDP §11's explicit prohibition on "self-referential synthetic-data calibration," restated here at the point where such a shortcut would be most tempting to introduce. |

---

## 9. AI Confidence Handling

| Aspect | Design |
|---|---|
| **Responsibility** | Reconcile two things this grounding review found are easy to conflate but must stay distinct: (a) `ConfidenceBand` (QRS §4.0.4) — a fixed, categorical label, always `Moderate` for *every* AI Evaluator outcome as a category, already frozen into `CriterionEvaluationResult`'s shape; and (b) QPES §5's "declared Confidence... used to determine whether Human Judgment Review is triggered" — a per-judgment signal that must actually vary from one AI Judgment to the next for escalation (§10 of the Sprint 3 Phase 1 design; QRS §4.0.5) to mean anything. The frozen `CriterionEvaluationResult` has no field for (b) — only for the fixed categorical (a). This design resolves the gap by introducing the **AI Judgment Provenance Record**, a new, additive, out-of-band type that carries (b) without ever touching `CriterionEvaluationResult`'s frozen shape, exactly the same "new additive source, joined by identifier" pattern this engagement has used for the Evaluation Methodology Registry (Sprint 3 Phase 1 §0.1) and the Weighting Profile Registry (Sprint 4 Phase 1 §0.1). |
| **Inputs** | The provider-defined confidence signal from an AI Judgment Response (§2) — its concrete shape (a probability, a self-reported categorical label, or anything else a given provider returns) is **explicitly not defined here**, since defining it would require naming a provider. |
| **Outputs** | One AI Judgment Provenance Record per AI Judgment: the criterion, the Prompt Template version (§5) and provider identity (§2) that produced it, the raw provider-defined confidence signal (opaque, unretouched), and the resulting escalation decision (escalate to Human Review, §7, or not) — but **not** the numeric threshold that decision was made against, since that threshold is QRS §5.12 item 5, explicitly deferred to Chapter 6 and never invented here. |
| **Dependencies** | AI Request/Response Pipeline (§4), which produces this record as one of its two outputs; the Human Review Workflow (§7), as the consumer of an `escalate` decision; the Calibration Workflow (§8), as the consumer of the record as a whole. |
| **Public Interfaces** | No public interface of its own beyond being a plain, immutable, structured record type — analogous in spirit to `PlaceholderResolutionEntry` (Sprint 4 Phase 3)'s role as a pure, traceable diagnostic record rather than a behavior-bearing component. |
| **Internal Lifecycle** | Constructed exactly once, at the point the AI Request/Response Pipeline (§4) receives and validates a provider response; immutable thereafter, mirroring every other result-type's immutability discipline already established across Sprint 3/4. |
| **Failure Conditions** | Deriving the fixed `ConfidenceBand::Moderate` on `CriterionEvaluationResult` from anything *other than* "this outcome came from an AI Evaluator" — for example, letting a high raw provider-confidence signal upgrade the stored band to `High` — is a defect: QRS §4.0.4 assigns `Moderate` to the AI Evaluator category as a whole, not as a variable per-response value, and `High` is reserved exclusively for Objective Engine outcomes. The escalation threshold itself remains unresolved (§5.12 item 5) — this component must never invent one, silently or otherwise; where no threshold is configured, the safe default is to escalate every AI Evaluator outcome to Human Review, never to assume a threshold is met. |

---

## 10. AI Failure & Retry Strategy

| Aspect | Design |
|---|---|
| **Responsibility** | Define how a provider outage, timeout, malformed response, or failed citation-integrity check (§4) is handled, per Sprint 3 Phase 1 §3's own already-established rule: "An Evaluator Strategy that throws (e.g. an AI provider outage) is an engine-level failure for *that criterion's* evaluation... an ambiguous per-criterion Evaluator failure should escalate to Human Reviewer rather than silently defaulting the criterion to pass, fail, or Not Evaluable." This design does not introduce a new failure philosophy — it operationalizes that already-approved rule specifically for AI-provider failure modes. |
| **Inputs** | Any failure surfaced by the AI Provider Abstraction Layer (§2) or the citation-integrity check (§4, §3). |
| **Outputs** | Either a successful retry's eventual `CriterionEvaluationResult` (§1), or — once retries are exhausted or the failure is judged non-transient — a routing of the criterion to Human Review (§7) with the failure itself recorded as the reason for escalation, never a fabricated finding of any kind. |
| **Dependencies** | AI Provider Abstraction Layer (§2); Human Review Workflow (§7), as the universal fallback destination for an unresolvable AI failure. |
| **Public Interfaces** | A `RetryPolicyInterface`-style contract governing whether and how many times a given failure is retried before escalation — the *existence* of a pluggable retry policy is designed here; its specific count, backoff timing, or transient-vs-permanent classification rules are operational parameters, **explicitly reserved for future implementation** (§12(c)), not architecture. |
| **Internal Lifecycle** | 1. A request fails (any cause). 2. Consult the Retry Policy: retry (if the policy and remaining attempts allow) or proceed to step 3. 3. Escalate the criterion to Human Review (§7), attaching the failure record (which provider, which attempt, what kind of failure) so a reviewer has full context rather than an unexplained `Pending`. 4. Record the failure itself in the AI Judgment Provenance Record (§9) as an explicit non-success outcome — a failed attempt is not silently absent from the calibration/traceability record, it is present and marked as failed. |
| **Failure Conditions** | Silently defaulting a criterion to any `CriterionFinding` other than routing it to Human Review, after an AI failure, is a defect — mirrors Sprint 3 Phase 1 §3's Failure Conditions exactly, extended here to name the AI-specific triggers. A retry policy that retries indefinitely without ever reaching the escalation step is likewise a defect — every failure path must terminate in either a successful result or an escalation, never an unbounded loop. |

---

## 11. Security & Privacy Considerations

| Aspect | Design |
|---|---|
| **Responsibility** | State the structural safeguards this architecture must carry regarding what leaves the system boundary toward an external AI provider — **not** a specific data-handling policy, credential-management scheme, or compliance certification, all of which are operational/subordinate-specification concerns explicitly outside a QPES-conforming architecture document's scope (QPES §4.2 excludes "API contracts... between platform components" and provider selection from its own scope; this document inherits that same boundary). |
| **Inputs** | Every point in this design where student-submitted content (via Evidence, §6) would cross the boundary toward an external provider. |
| **Outputs** | A short, binding list of structural constraints (below) that any future concrete provider integration (§12) must satisfy, without this document specifying the mechanism that enforces each one. |
| **Dependencies** | Evidence-to-AI Transformation (§6), as the sole point where Submission-derived content is shaped for external transmission. |
| **Public Interfaces** | None new — these constraints bind the implementations of §2 and §6, not a separate component. |
| **Internal Lifecycle** | N/A — this section is a set of standing constraints, not a process. |
| **Failure Conditions / Binding constraints** | (1) Only the already-collected, already-criterion-filtered `EvidenceObject[]` a request's AI Evaluator was given may be transmitted — never the whole Submission, never evidence collected for a different criterion, extending QPES Principle 8.1's evidentiary-scoping requirement into a privacy-minimization requirement as well. (2) Credential/API-key handling, encryption-in-transit, data-retention policy at the provider, and any data-processing-agreement analysis are **reserved for future implementation** by a subordinate operational specification once a provider is actually selected — inventing any of this now would require naming a provider, which this phase is explicitly forbidden from doing. (3) Redaction or minimization of personally-identifying or otherwise sensitive content within transmitted Evidence, beyond what Sprint 3 Phase 2's Evidence Classification already does, is likewise **reserved for future implementation** — named here as a requirement to design, not designed. (4) The Calibration Workflow (§8) and AI Judgment Provenance Record (§9) must be subject to the same data-handling discipline as the Evidence they derive from, since they retain provider-facing content for audit purposes — this record is not exempt from whatever retention/redaction policy a future phase defines merely because it lives inside the rubric engine rather than at the provider boundary. |

---

## 12. Extension Points for Future AI Providers

Directly parallels Sprint 3 Phase 1 §10's and Sprint 4 Phase 1 §10's own extension-point framing, applied here to AI provider integration. **No provider, model, prompt, or numeric value is introduced by naming these points** — only where a future, explicitly-scoped Sprint would plug one in.

| Extension Point | What it is | Where it plugs in |
|---|---|---|
| **(a) Provider Registry population** | Binding real, concrete `AIProviderInterface` implementations to criteria/Project Types. | §2's Provider Registry — its *read* interface is stable under this design; a future phase only ever needs to populate bindings, never change how §3–§4 consume them. |
| **(b) Prompt Template Registry population** | Authoring real prompt content and assigning it a version, per criterion (and sub-part, for Hybrid criteria). | §5's registry — same stable-read/populate-later pattern as (a). |
| **(c) Retry Policy configuration** | Concrete retry counts, backoff timing, and transient-vs-permanent failure classification. | §10's `RetryPolicyInterface` — a named, pluggable slot, not yet filled. |
| **(d) `CriterionEvaluationEngine` AI-collaborator type-widening** | Changing the frozen constructor's `UnavailableAIEvaluator`-typed parameter to accept any `CriterionEvaluator`, so a real AI Evaluator (§3) can actually be substituted. | Requires a narrow, explicitly-scoped, freeze-exception change to `criterion-evaluation/CriterionEvaluationEngine.php` (Sprint 3 Phase 3) — named here per §0.1, not performed by this design-only phase. |
| **(e) Human Review reviewer-assignment/queueing mechanics and any reviewer-facing surface** | The concrete implementation behind §7's `HumanReviewIntakeInterface` — who gets assigned what, in what order, through what interface. | §7 — a named contract, not yet filled; explicitly UI/process work per Sprint 3 Phase 1 §3's own framing ("future-Sprint UI/process work, not Evaluation Engine internals"). |
| **(f) Calibration analysis/reporting** | Any statistical comparison, drift-detection, or dashboard reading the Calibration Workflow's (§8) recorded pairs back out. | §8's `CalibrationRecorderInterface` is write-only by design; a read/analysis interface is a distinct, not-yet-named extension point. |
| **(g) Escalation Confidence threshold and Confidence-differential mechanism** | QRS §5.12 items 5 and 6 — the actual numeric threshold below which an AI Judgment escalates, and how a Moderate-confidence outcome is discounted relative to a High-confidence one at aggregation time (already Sprint 4 Phase 1 §7's own Extension Point 10(c), restated here as the AI-side origin of that same deferred value). | §9's escalation-decision field, and Sprint 4 Phase 1's Domain Aggregation Strategy (§7) — both remain `Unresolved`/unspecified until QRS Chapter 6 exists. |

---

## 13. Component Dependency Graph

```mermaid
graph TD
    subgraph Frozen["Sprint 1 + 2 + 3 + 4 (frozen, unmodified)"]
        CE_IFACE["CriterionEvaluator (interface)"]
        CE_ENGINE["CriterionEvaluationEngine"]
        UNAVAIL["UnavailableAIEvaluator (stub, replaced-not-modified)"]
        HUMAN_STUB["HumanReviewerEvaluator (stub)"]
        HYBRID["HybridEvaluator"]
        METHOD["CriterionMethodology / SubPart"]
        EVIDENCE["EvidenceObject[] / EvidenceCollection"]
        RESULT["CriterionEvaluationResult"]
        CF["CriticalFailureResult / CriticalFailureStatus"]
    end

    subgraph Sprint5_New["Sprint 5 (designed, not implemented)"]
        PROVREG["Provider Registry"]
        PROVIFACE["2. AI Provider Abstraction Layer"]
        AIEVAL["3. AI Evaluator (implements CriterionEvaluator)"]
        REQPIPE["4. AI Request/Response Pipeline"]
        PROMPTREG["5. Prompt Template Registry"]
        TRANSFORM["6. Evidence-to-AI Transformation"]
        HUMANFLOW["7. Human Review Workflow"]
        CALIB["8. Calibration Workflow"]
        PROVENANCE["9. AI Judgment Provenance Record"]
        RETRY["10. Retry Policy"]
    end

    CE_ENGINE -->|dispatches by EvaluatorType| AIEVAL
    CE_ENGINE --> HUMAN_STUB
    CE_ENGINE --> HYBRID
    METHOD --> AIEVAL
    EVIDENCE --> AIEVAL
    AIEVAL -.->|conforms to| CE_IFACE

    AIEVAL --> REQPIPE
    REQPIPE --> TRANSFORM
    REQPIPE --> PROMPTREG
    REQPIPE --> PROVIFACE
    PROVIFACE --> PROVREG
    REQPIPE -->|on failure| RETRY
    RETRY -->|escalate| HUMANFLOW
    REQPIPE -->|produces| RESULT
    REQPIPE -->|produces| PROVENANCE

    HUMAN_STUB -.->|Pending routes to| HUMANFLOW
    CF -.->|PendingHumanConfirmation routes to| HUMANFLOW
    PROVENANCE -->|escalate decision| HUMANFLOW
    HUMANFLOW -->|Determination supersedes| RESULT

    PROVENANCE --> CALIB
    HUMANFLOW -->|Determination, where one exists| CALIB
```

**Explicit confirmation — no AI provider, model, prompt, or numeric weight/threshold defined.** Every named component above either already exists, frozen, or is a contract/registry shape reserved for future population. No Sprint 1, Sprint 2, Sprint 3, or Sprint 4 file was modified in producing this document — `CriterionEvaluator`, `UnavailableAIEvaluator`, `HumanReviewerEvaluator`, `HybridEvaluator`, `CriterionMethodology`, `EvidenceObject`, `CriterionEvaluationResult`, and `CriticalFailureResult`/`CriticalFailureStatus` all remain exactly as Sprint 3/4 froze them.

---

## 14. Public Interfaces (Consolidated)

Every contract this document names, in one place, for reference:

| Interface (illustrative name) | Defined in | Conforms to / extends |
|---|---|---|
| `CriterionEvaluator` | Sprint 3 Phase 3 (frozen) | — (the interface every Evaluator Strategy, including §3's AI Evaluator, conforms to) |
| `AIProviderInterface` | §2 | Standalone; no rubric-engine type awareness |
| `EvidenceTransformerInterface` | §6 | Consumes `EvidenceObject`/`Enum\EvidenceType` (frozen) |
| `PromptTemplateRegistryInterface` | §5 | Standalone; keyed by `criterionId`/`subPartId` |
| `HumanReviewIntakeInterface` | §7 | Consumes `HumanReviewerEvaluator`'s `Pending` output and `CriticalFailureStatus::PendingHumanConfirmation` (both frozen) |
| `HumanReviewDeterminationRecorderInterface` | §7 | Produces a determination that supersedes `CriterionEvaluationResult` (frozen shape, new value) |
| `CalibrationRecorderInterface` | §8 | Consumes the AI Judgment Provenance Record (§9) and Human Review Determinations (§7) |
| `RetryPolicyInterface` | §10 | Consumed by the AI Request/Response Pipeline (§4) |

No interface above alters the signature or shape of any frozen Sprint 1–4 interface or class.

---

## 15. Internal Lifecycle (Consolidated)

The full sequence, from `CriterionEvaluationEngine`'s existing, frozen dispatch through to a returned `CriterionEvaluationResult`, tying every per-component lifecycle above into one narrative:

1. `CriterionEvaluationEngine` (frozen, Sprint 3 Phase 3) determines a criterion's methodology declares `AIEvaluator` (or a Hybrid sub-part does) and dispatches to its configured AI-Evaluator collaborator — today `UnavailableAIEvaluator`; per §0.1/§12(d), a real AI Evaluator (§3) once the constructor-typing dependency is resolved.
2. The AI Evaluator (§3) receives the `CriterionMethodology` and already-filtered `EvidenceObject[]`, exactly as `UnavailableAIEvaluator` does today, and hands off to the AI Request/Response Pipeline (§4).
3. The pipeline transforms Evidence (§6), resolves the governing Prompt Template (§5) and Provider (§2), and submits an AI Judgment Request.
4. On success: the response is validated for citation integrity (§3, §4), mapped into a `CriterionEvaluationResult` (`Moderate` band, fixed per QRS §4.0.4) and an AI Judgment Provenance Record (§9); the latter's escalation decision determines whether the criterion also routes to Human Review (§7).
5. On failure at any step: the Retry Policy (§10) governs whether to retry; exhausted or non-transient failures always route to Human Review (§7), never to a fabricated finding.
6. Where Human Review occurs (whether via escalation, a criterion's standing Human-Reviewer-by-design methodology, or Critical Failure confirmation, Sprint 3 Phase 5 frozen): a Determination is recorded (§7), evidence-cited, and supersedes the prior finding for every downstream, already-frozen consumer (Domain Aggregation, Gate/Critical-Failure Processing, Weighting, Final Evaluation — Sprint 3/4) — none of which are aware this layer exists, only that a finalized `CriterionEvaluationResult` was produced.
7. Independently of steps 1–6's per-criterion outcome, every AI Judgment Provenance Record (§9) and, where one exists, its corresponding Human Review Determination (§7) are recorded to the Calibration Workflow (§8), continuously, out-of-band, never blocking or altering the per-submission result.

---

## 16. Failure Conditions (Consolidated)

Every failure mode this document names, gathered in one place:

- **Non-conformant AI Evaluator output** (empty or fabricated `citedEvidenceIds`) — rejected before reaching `CriterionEvaluationEngine`, never used (§3, §4).
- **Provider failure** (outage, timeout, malformed response) — governed by the Retry Policy (§10); exhausted retries always escalate to Human Review, never silently default to any `CriterionFinding`.
- **Missing Prompt Template Registry entry** for a criterion/sub-part declaring `AIEvaluator` — engine-level configuration defect (§5), never silently defaulted.
- **Missing Provider Registry entry** for a criterion/Project Type requiring one — engine-level configuration defect (§2), same posture.
- **Unregistered `EvidenceType`** in the Evidence-to-AI Transformation Pipeline — configuration defect (§6); silently dropping evidence is never permitted.
- **`ConfidenceBand` derived from anything other than Evaluator category** (e.g., upgrading `Moderate` to `High` based on a provider's raw confidence signal) — defect (§9); QRS §4.0.4's categorical assignment is fixed, not computed per response.
- **Invented escalation threshold** — defect (§9, §12(g)); where none is configured, the safe default is universal escalation, never an assumed-met threshold.
- **Human Review Determination recorded without cited evidence** — rejected, never accepted as authoritative (§7, per QRS §5.9 rule 3).
- **Retroactive mutation of an already-reported `CriterionEvaluationResult`** by a late-arriving Human Review Determination — forbidden; QRS §5.9 rule 4 requires a new evaluation cycle instead (§7).
- **Untraceable Calibration Record** (missing criterionId, template version, or provider identity) — rejected at write time (§8); an untraceable record would corrupt drift detection rather than support it.
- **Self-referential calibration** (using the Calibration Workflow's own recorded pairs to automatically retrain or recalibrate the AI Evaluator without independent ground truth) — forbidden outright, per WDP §11 (§8).
- **`CriterionEvaluationEngine`'s frozen `UnavailableAIEvaluator`-typed constructor parameter left unresolved** — blocks §3's AI Evaluator from ever being wired in at all; named as a standing, unresolved dependency (§0.1, §12(d)), not silently worked around.

---

## 17. Traceability to QRS / QPES

| Design element | Source | Notes |
|---|---|---|
| §1 Overall architecture (AI Evaluator = `AIEvaluator` category, one of `CriterionEvaluator`'s conforming strategies) | QPES §12.2; QRS §4.0.1; Sprint 3 Phase 1 §10 | Direct continuation of an already-approved extension point, not a new architectural layer. |
| §2 Provider abstraction, multiple simultaneous providers | Sprint 3 Phase 1 §10 ("the contract does not assume a single global AI backend") | Restated and given a dedicated abstraction layer. |
| §3 AI Evaluator never requests a holistic score | QPES Principle 8.1 | Structurally enforced by the request shape (§2), not by convention. |
| §4 Citation-integrity validation | QPES Principle 8.2; §13 (Evidence-Based Evaluation) | "An AI-Assisted judgment produced without a citable evidentiary basis is, by definition, not conformant." |
| §5 Prompt Template versioning | QPES Principle 8.5 (reproducibility) | Mirrors rubric `configurationVersion`/`schemaVersion` discipline. |
| §6 Evidence scope never exceeds what was given | QPES Principle 8.1 ("never the whole Submission") | Reinforced at the transformation layer specifically. |
| §7 Human Review authority, evidence citation, non-retroactivity | QPES §12.3; QRS §5.9 rules 1–4 | Direct implementation of already-frozen (Chapter 5) rules that had no mechanism to act on until now. |
| §7 Critical Failure confirmation non-duplication | QRS §5.5.1 rule 2 | Same intake mechanism serves both origins, per Chapter 5's own already-resolved ordering rule. |
| §8 Calibration as a recording contract, not an algorithm | QPES §14 mitigation 6, §17.2; QRS §5.12 item 14 | Cadence and statistical method remain deferred; only the requirement to record is binding. |
| §8 No self-referential synthetic calibration | WDP §11; QPES §17.4 (prior architecture-analysis finding) | Directly restates a named, previously-identified failure mode this system must not repeat. |
| §9 `ConfidenceBand` fixed at Moderate for AI outcomes | QRS §4.0.4 | Categorical, not computed per response. |
| §9 Declared Confidence drives escalation | QPES §5 (Terminology); QRS §4.0.5 | Motivates the new AI Judgment Provenance Record, since the frozen result type has no field for it. |
| §9, §12(g) Escalation threshold, Confidence differential | QRS §5.12 items 5, 6, 16 | Explicitly deferred to Chapter 6; not invented here. |
| §10 AI failure escalates to Human Review, never silently defaults | Sprint 3 Phase 1 §3 Failure Conditions; Principle 8.4(c) (by analogy) | Direct extension of an already-approved rule to AI-specific failure triggers. |
| §11 Evidence scope minimization for privacy | QPES Principle 8.1 (evidentiary scoping, read here also as a privacy control) | No new principle; an existing one applied to a new (external transmission) context. |
| §11 Provider/credential/data-retention detail out of scope | QPES §4.2 | This document does not define "API contracts... between platform components" or "selection of specific AI models." |
| §12(d) `CriterionEvaluationEngine` type-widening dependency | Grounded in direct source inspection of the frozen file (§0.1), not any QPES/QRS provision | Recorded as a QOYN-engineering-level finding, not a standards-traceable design decision. |
| Overall: no numeric weight/threshold/formula anywhere | QRS §5.12 (all seventeen items); QPES §4.2 | Every numeric gap named in this document maps to an existing, already-enumerated Open Numeric Decision — none is newly introduced. |

---

## Implementation Roadmap: Sprint 5 Phases 2–7

Mirroring the phase structure already established for Sprint 3 (Phases 2–6 implementation, Phase 7 review) and Sprint 4 (Phases 2–6 implementation, Phase 7 review), each phase below builds only on the phase(s) before it and never modifies a frozen artifact from Sprint 1–4 or an earlier Sprint 5 phase:

- **Phase 2 — AI Provider Abstraction Layer & Prompt Management foundations.** Implement `AIProviderInterface` (§2) and `PromptTemplateRegistryInterface` (§5) as contracts plus their registries' *loading* mechanics (structure only, mirroring Sprint 4 Phase 2's own registry-loading-without-population precedent) — no real provider bound, no real prompt content authored yet.
- **Phase 3 — Evidence-to-AI Transformation & AI Request/Response Pipeline.** Implement §6 and §4 against the Phase 2 contracts, using inert/stub provider and prompt implementations (mirroring `UnavailableAIEvaluator`'s own established "conforming, inert stand-in" pattern) so the full pipeline shape can be exercised without a real provider.
- **Phase 4 — Concrete AI Evaluator & AI Confidence Handling.** Implement §3 (the real `CriterionEvaluator`-conforming class) and §9 (AI Judgment Provenance Record). This phase must also resolve the §0.1/§12(d) `CriterionEvaluationEngine` constructor-typing dependency, as its own narrow, explicitly-scoped, freeze-exception task — not silently bundled into other Phase 4 work.
- **Phase 5 — Human Review Workflow & AI Failure/Retry Strategy.** Implement §7's intake/recorder contracts and §10's retry policy, wiring the AI Evaluator's failure and escalation paths to real (though UI-less) queue/recording mechanics.
- **Phase 6 — Calibration Workflow & Integration/End-to-End Test Suite.** Implement §8's recording sink, then build the Sprint-5-specific integration/E2E suite (mirroring Sprint 4 Phase 6's own precedent exactly) exercising the full Evidence → AI Evaluator → (Human Review, where triggered) → Calibration path against the real, frozen Sprint 3/4 pipeline, verifying determinism, immutability, traceability, and non-modification of every Sprint 1–4 and Sprint 5 Phase 2–5 artifact.
- **Phase 7 — Architectural Review & Freeze.** A full review of Sprint 5 Phases 1–6 against this design document, mirroring Sprint 3 Phase 7 and Sprint 4 Phase 7 exactly: architecture compliance, layer separation, dependency correctness, determinism, immutability, traceability, and no-drift verification, producing `Sprint5_Review.md` and `Sprint5_Approval.md`.

Every Open Numeric Decision this document touches (QRS §5.12 items 5, 6, 14, 16) remains unresolved after Phase 6 exactly as it is after this Phase 1 — no phase of Sprint 5 is authorized to assign a numeric threshold, and QRS Chapter 6 still does not exist.

---

## Summary of open items deliberately left for a future Sprint 5 phase, not resolved here

1. **Populating the Provider Registry (§2) and Prompt Template Registry (§5)** with real bindings and real content is real implementation work, analogous to every prior Registry-population deferral in this engagement — not attempted in this design-only phase.
2. **The `CriterionEvaluationEngine` constructor-typing dependency** (§0.1, §12(d)) is a named, blocking prerequisite for wiring in any real AI Evaluator — recorded, not resolved, here.
3. **Concrete implementations of every interface named in §2–§10** remain contracts only, exactly as every extension point in Sprint 3 Phase 1 §10 and Sprint 4 Phase 1 §10 was left as a contract only at its own Phase 1 stage.
4. **Reviewer-assignment mechanics and any reviewer-facing surface** (§7, §12(e)) are explicitly out of this document's scope, per this phase's own "no UI" exclusion.
5. **Every QRS Chapter 5 §5.12 Open Numeric Decision this document touches** (items 5, 6, 14, 16, and by extension the AI-adjacent portions of 8, 13, 17) remains exactly as unresolved after this design as before it.
6. **QRS Chapter 6 still does not exist.** Nothing in this design, or in any future Sprint 5 implementation phase building on it, may assign a production confidence threshold, provider selection, or prompt content until a Chapter 6 (or an equivalent, explicitly-authorized governing document) exists to authorize it — for provider/prompt selection specifically, that authorization is additionally bounded by whatever subordinate operational specification QPES §4.2 reserves for API/provider-selection concerns.

No code was written, no existing Sprint 1, Sprint 2, Sprint 3, or Sprint 4 file was modified, and no AI provider, model, prompt, or numeric threshold/weight/formula was introduced anywhere in this design. Stopped after Sprint 5 – Phase 1 as instructed.
