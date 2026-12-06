# Rubric Configuration Schema

**Document Type:** Structural Specification (Implementation-Preparation, Pre-Code)
**Status:** Draft for Review
**Author Role:** Lead Software Architect, QOYN Platform
**Conforms to:** QPES v1.0; QRS v1.0 Chapters 1–5 (frozen per `QRS_Chapter3_Approval.md`, `QRS_Chapter4_Approval.md`, `QRS_Chapter5_Approval.md`); `Weighting_Design_Principles.md` (WDP)
**Applicability:** Binding on every rubric configuration file QOYN produces, beginning with the file(s) Chapter 6 will populate.

> **What this document is, and is not.** This document defines the **logical structure** every rubric configuration file must follow — its objects, fields, field types, enumerations, and structural constraints — described precisely enough to be converted directly into a JSON Schema (or an equivalent typed representation) in the next implementation phase. It is **not** that JSON Schema file itself, **not** an API, **not** a database design, and contains **no code**. Field types below are described in plain language (string, integer, boolean, enumeration, array, object) rather than in any programming or schema language's literal syntax. Consistent with QPES §4.2 and every QRS chapter to date, **no numeric weight and no scoring formula is assigned anywhere in this document** — every field that will eventually hold a weight or threshold is defined here only as a **placeholder** (§9), whose actual value is explicitly reserved for Chapter 6 and the Open Numeric Decisions it must resolve (QRS Chapter 5 §5.12).

---

## 0. Purpose and Grounding

A rubric configuration file is the concrete artifact QPES's Rubric term (§5) describes: "the versioned, structured definition of criteria and their evaluation guidance for a given Domain and Project Type." QRS Chapters 1–5 defined everything such a file must be able to express — nine Project Types (Chapter 1), nineteen Evaluation Domains (Chapter 2), a fixed set of candidate criteria (Chapter 3), an evaluation methodology per criterion (Chapter 4), and a weighting/aggregation mechanism (Chapter 5) — without ever committing that expression to a concrete file format. This document performs that translation, and only that translation: every object and field defined below corresponds to a specific concept already established in QPES, QRS Chapters 1–5, or WDP, cited at the point it is introduced. No object, field, or enumeration value introduced here represents a new evaluative concept; where a structural choice was necessary that none of the source documents dictates (e.g., how a placeholder is represented), it is marked **(QOYN Design Decision)**, consistent with the documentation convention established in QRS Chapters 3–5.

---

## 1. Root Object

The Root Object is the single top-level object every rubric configuration file must contain exactly one of.

| Field | Type | Required | Description | Source |
|---|---|---|---|---|
| `schemaVersion` | string (semantic version) | Required | The version of this Rubric Configuration Schema the file conforms to. See §2. | QOYN Design Decision |
| `qrsVersion` | string | Required | The QRS specification version, and frozen chapter range, this configuration is derived from (e.g., a reference identifying "QRS v1.0, Chapters 1–5"). | QPES §5 (Rubric), Principle 8.5 |
| `configurationId` | string (stable identifier) | Required | A stable identifier for this configuration file, unique within QOYN, that does not change across revisions (revisions are tracked via `configurationVersion`, §2). | QOYN Design Decision |
| `configurationVersion` | string (semantic version) | Required | The version of this specific configuration's content. See §2. | QPES §5, §14 mitigation 5 |
| `documentType` | string (fixed enumeration: `"RubricConfiguration"`) | Required | A self-describing type tag distinguishing this file from any other QOYN configuration artifact. | QOYN Design Decision |
| `projectType` | Project Type Definition (§3) | Required | Exactly one Project Type this configuration governs. A configuration file governs one Project Type only (QRS Chapter 5 §5.4 rule 2: every Project Type has its own documented profile). | QRS Chapter 1; QRS Chapter 5 §5.4 |
| `domains` | array of Domain Object (§4) | Required | Exactly nineteen entries, one for every Evaluation Domain defined in QRS Chapter 2, regardless of applicability to this Project Type. | QRS Chapter 2; QRS Chapter 5 §5.2 rule 1 |
| `bonusProfile` | Bonus Profile (see §5, §9) | Required | The separate, parallel structure governing Bonus-designated criteria for this Project Type, kept outside the Domain/Criterion Weight Hierarchy. | QRS Chapter 5 §5.1, §5.7 |
| `metadata` | Metadata Object | Required | Authorship, creation date, and approval-status information for this configuration (see §11). | QPES §8.5, §13 (traceability) |
| `extensions` | object (open, namespaced) | Optional | A reserved container for forward-compatible additions. See §14. | QOYN Design Decision |

**Cardinality rule.** Exactly one Root Object per file; exactly one `projectType`; exactly nineteen `domains` entries (§10).

---

## 2. Versioning

Two distinct version concepts are required, and must never be conflated:

1. **`schemaVersion`** — identifies which version of *this schema document* a file was written against. A schema version change is required whenever an object, field, or enumeration defined in this document is added, removed, or redefined in a way that is not purely additive (see §13, Backward Compatibility Rules).
2. **`configurationVersion`** — identifies a specific revision of *the content* of one configuration file (e.g., a specific Project Type's set of domain/criterion applicability decisions and, once Chapter 6 resolves them, weight values). A new `configurationVersion` is required for any content change, however small.

**Immutability rule (QOYN Design Decision, grounded in QPES Principle 8.5).** Once a `configurationVersion` has been used to produce any evaluation outcome, its content must never be mutated in place. Any correction or update must be published as a new `configurationVersion`, so that a past evaluation outcome remains reconstructable against the exact configuration content that was in force at the time it was produced (QPES §8.5; QPES §14 mitigation 5; QRS Chapter 5 §5.9 rule 4's non-retroactive-override rule, applied here to configuration content generally).

| Field | Type | Required | Description |
|---|---|---|---|
| `schemaVersion` | string (semantic version: major.minor.patch) | Required | See rule above. A major-version increment signals a breaking change (§13). |
| `configurationVersion` | string (semantic version) | Required | See rule above. |
| `supersedes` | string (configuration version identifier) or null | Optional | If this version replaces an earlier `configurationVersion` of the same `configurationId`, the version identifier it replaces. Never implies the earlier version's evaluation outcomes are retroactively altered. |
| `effectiveFrom` | string (date) | Required | The date from which this `configurationVersion` governs new evaluations. Does not apply retroactively. |

---

## 3. Project Type Definition

Exactly one Project Type Definition appears per configuration file, in the Root Object's `projectType` field.

| Field | Type | Required | Description | Source |
|---|---|---|---|---|
| `projectTypeId` | string (closed enumeration, exactly one of the nine values below) | Required | The Project Type this configuration governs. | QRS Chapter 1 |
| `displayName` | string | Required | Human-readable name (e.g., "Web Applications"). | QRS Chapter 1 |
| `chapter1Reference` | string (section reference) | Required | The QRS Chapter 1 subsection (§1.1–§1.9) that establishes this Project Type's Description, Typical Technologies, Expected Deliverables, Applicable International Standards, and Relevant Findings. | QRS Chapter 1 |
| `evidentiaryMaturityNote` | string | Optional | A free-text summary of how well-evidenced this Project Type's standards/competition/accreditation landscape is, drawn from Chapter 1, used to justify domain/criterion emphasis decisions per Chapter 5 §5.2 rule 5 and §5.4 rule 4. | QRS Chapter 1; QRS Chapter 5 §5.2, §5.4 |

**Closed enumeration for `projectTypeId`** (QRS Chapter 1 §1.1–§1.9; this set is fixed and may only be extended per §14):

`WebApplications` · `MobileApplications` · `DesktopApplications` · `AIMLProjects` · `DataScienceProjects` · `IoTProjects` · `RoboticsProjects` · `CybersecurityProjects` · `GameDevelopmentProjects`

**Validation rule.** `projectTypeId` must be exactly one of the nine values above; no other value is valid under this schema version. See §14 for how a tenth value may eventually be added.

---

## 4. Domain Object

One Domain Object appears in the Root Object's `domains` array for **every one of the nineteen Evaluation Domains**, regardless of whether that domain is applicable to the configuration's Project Type (QRS Chapter 5 §5.2 rule 1: omitting a domain entirely is non-conformant; inapplicability must be explicit).

| Field | Type | Required | Description | Source |
|---|---|---|---|---|
| `domainId` | string (closed enumeration, one of nineteen values below) | Required | Which Evaluation Domain this object represents. | QRS Chapter 2 |
| `displayName` | string | Required | Human-readable domain name. | QRS Chapter 2 |
| `chapter2Reference` | string (section reference) | Required | The QRS Chapter 2 subsection (§2.1–§2.19) establishing this domain's grounding. | QRS Chapter 2 |
| `groundingSources` | array of string (enumeration: `ISO`, `ABET`, `ACMIEEE`, `LiteratureReview`, `QOYNDesignDecision`) | Required | Which source classification(s) ground this domain, per QRS Chapter 2. | QRS Chapter 2 |
| `isUniversalCriterion` | boolean | Required | `true` for the seven domains QRS Chapter 5 §5.2 rule 2 identifies as Universal Criteria (Functional Correctness, Documentation, Professional Communication, Teamwork & Process, Professional & Ethical Responsibility, Security, Innovation/Design Quality, per Research §13.1); `false` otherwise. | QRS Chapter 5 §5.2 rule 2; Research §13.1 |
| `applicabilityStatus` | string (enumeration: `Included`, `ExcludedInapplicable`, `ExcludedNegligible`) | Required | Whether, and how, this domain applies to the configuration's Project Type. `ExcludedInapplicable`/`ExcludedNegligible` are non-conformant for any domain where `isUniversalCriterion` is `true` (§10, Validation Rules). | QRS Chapter 5 §5.2 rules 1–3 |
| `applicabilityJustification` | string | Required if `applicabilityStatus` is not `Included` | A citation to the specific QRS Chapter 1/2 finding or WDP principle supporting an excluded or negligible status. Must not be empty where required. | QRS Chapter 5 §5.2 rule 3, rule 6 |
| `domainWeightPlaceholder` | Weight Placeholder Object (§9) | Required | The (currently unresolved) Weight this domain carries within the Project Type's Weighting Profile, governing its Required criteria only. | QRS Chapter 5 §5.1 Level 2, §5.2 |
| `criteria` | array of Criterion Object (§5) | Required | Every candidate criterion (QRS Chapter 3) belonging to this domain that is applicable to this Project Type. May be empty only where `applicabilityStatus` is not `Included`. | QRS Chapter 3 |

**Closed enumeration for `domainId`** (QRS Chapter 2 §2.1–§2.19):

`FunctionalCorrectness` · `Architecture` · `Maintainability` · `Reliability` · `Security` · `PerformanceEfficiency` · `Compatibility` · `TestingTestability` · `Reusability` · `Readability` · `Documentation` · `UserExperience` · `Reproducibility` · `DataQuality` · `Safety` · `ProfessionalEthicalResponsibility` · `ProfessionalCommunication` · `TeamworkProcess` · `InnovationDesignQuality`

---

## 5. Criterion Object

One Criterion Object appears within its parent Domain Object's `criteria` array for every applicable candidate criterion from QRS Chapter 3 (as revised and frozen).

| Field | Type | Required | Description | Source |
|---|---|---|---|---|
| `criterionId` | string (closed enumeration, one of the criteria enumerated in QRS Chapter 3 §3.20's Criteria Traceability Matrix, numbered 1–74) | Required | Which candidate criterion this object represents. The full authoritative list is QRS Chapter 3 §3.20, not reproduced here to avoid an unmaintained duplicate; a schema implementation must draw this enumeration directly from that section. | QRS Chapter 3 §3.20 |
| `displayName` | string | Required | Human-readable criterion name, exactly as named in QRS Chapter 3. | QRS Chapter 3 |
| `description` | string | Required | The criterion's Description field, exactly as stated in QRS Chapter 3. | QRS Chapter 3 |
| `chapter3Reference` | string (section reference) | Required | The QRS Chapter 3 domain subsection this criterion is defined within. | QRS Chapter 3 |
| `chapter4Reference` | string (section reference) | Required | The QRS Chapter 4 domain subsection defining this criterion's evaluation methodology. | QRS Chapter 4 |
| `sourceClassification` | array of string (enumeration: `ISO`, `ABET`, `ACMIEEE`, `LiteratureReview`, `QOYNDesignDecision`) | Required | Supporting source(s), per QRS Chapter 3. | QRS Chapter 3 |
| `status` | string (enumeration: `Supported`, `RequiresDesignDecision`) | Required | Carries forward QRS Chapter 3's Status field. `RequiresDesignDecision` corresponds to the five Provisional criteria and must be accompanied by `provisionalReference`. | QRS Chapter 3 §3.20; QRS Chapter 4 §4.0.8 |
| `provisionalReference` | string (section reference) or null | Required if `status` is `RequiresDesignDecision` | The QRS Chapter 3 §3.21 Open Design Question this criterion's unresolved status refers to. | QRS Chapter 3 §3.21 |
| `requiredOrBonus` | string (enumeration: `Required`, `Bonus`) | Required | This criterion's designation for this specific Project Type. May differ across Project Types for the same `criterionId` (QRS Chapter 5 §5.7 rule 1). | QRS Chapter 5 §5.7 |
| `gateCriterion` | boolean | Required | `true` only for a criterion functioning as a Gate Criterion (currently, only Build & Execution Success). A `true` value requires `evaluator.evaluatorType` to be `ObjectiveEngine` and forbids any populated (non-placeholder-null) weight value at any level (§10). | QRS Chapter 4 §4.1; QRS Chapter 5 §5.5 |
| `criticalFailureEligible` | boolean | Required, defaults to `false` | Whether a positive finding on this criterion can constitute a Critical Failure condition. Where `true`, `evaluator` must define a Human Reviewer confirmation path per QRS Chapter 5 §5.5.1 rule 2. | QRS Chapter 5 §5.5.1 |
| `applicableProjectTypes` | array of string (`projectTypeId` values) | Required | The full set of Project Types QRS Chapter 3 documents this criterion as applicable to (informational; this configuration file's own `projectType` must be a member). | QRS Chapter 3 |
| `evidence` | Evidence Definition (§6) | Required | This criterion's Required Evidence, Evidence Priority, and Minimum Evidence Required, per QRS Chapter 4. | QRS Chapter 4 |
| `evaluator` | Evaluator Definition (§7) | Required | This criterion's Evaluator type and Evaluation Method, per QRS Chapter 4. | QRS Chapter 4 |
| `confidence` | Confidence Definition (§8) | Required | This criterion's Expected Confidence band(s) and escalation rule, per QRS Chapter 4 §4.0.4–§4.0.5 and QRS Chapter 5 §5.8. | QRS Chapter 4; QRS Chapter 5 §5.8 |
| `criterionWeightPlaceholder` | Weight Placeholder Object (§9) | Required if `requiredOrBonus` is `Required` and `gateCriterion` is `false` | This criterion's (currently unresolved) Weight within its domain's allocation. | QRS Chapter 5 §5.1 Level 3, §5.3 |
| `bonusContributionPlaceholder` | Weight Placeholder Object (§9) | Required if `requiredOrBonus` is `Bonus` | This criterion's (currently unresolved) contribution within the Project Type's Bonus Profile. | QRS Chapter 5 §5.1 (Bonus Profile), §5.7 |
| `crossReferences` | array of string (`criterionId` values) | Optional | Other criteria this one shares an underlying evidence-collection process or structural relationship with (e.g., the three Structural Weakness Detection criteria; Modularity and Component Coupling). | QRS Chapter 4 §4.4 cross-reference note; QRS Chapter 4 §4.9 cross-reference note |

**Mutual exclusivity rule.** Exactly one of `criterionWeightPlaceholder` or `bonusContributionPlaceholder` is present per Criterion Object, never both, and neither is present where `gateCriterion` is `true` (§10).

---

## 6. Evidence Definition

Embedded within a Criterion Object's `evidence` field.

| Field | Type | Required | Description | Source |
|---|---|---|---|---|
| `evidenceTypes` | array of string (enumeration below), non-empty | Required | Which Evidence Type(s) this criterion's evaluation draws on. | QRS Chapter 4 §4.0.2 |
| `requiredEvidenceDescription` | string | Required | The criterion-specific Required Evidence description, per QRS Chapter 4. | QRS Chapter 4 |
| `evidencePriorityOrder` | array of string (`evidenceTypes` values, ordered) | Required | The relative priority ordering among this criterion's evidence types, per QRS Chapter 4's Evidence Priority column and QRS Chapter 4 §4.0.6's default ordering. | QRS Chapter 4 §4.0.6 |
| `minimumEvidenceRequired` | string | Required | The criterion-specific Minimum Evidence Required floor, per QRS Chapter 4 §4.0.7. Never a numeric value; always a descriptive sufficiency statement. | QRS Chapter 4 §4.0.7 |
| `notEvaluableHandling` | Not-Evaluable Handling Object | Required | See below. | QRS Chapter 5 §5.6 |

**Closed enumeration for `evidenceTypes`** (QRS Chapter 4 §4.0.2):

`StructuralEvidence` · `BehavioralExecutionEvidence` · `DocumentaryEvidence` · `ProcessProvenanceEvidence` · `HumanObservedEvidence` · `ComparativeBenchmarkEvidence`

**Not-Evaluable Handling Object** (QRS Chapter 5 §5.6):

| Field | Type | Required | Description |
|---|---|---|---|
| `structuralInapplicabilityPossible` | boolean | Required | Whether this criterion can be structurally inapplicable for a given submission under this Project Type (expected, routine, no escalation). |
| `evidentiaryInsufficiencyFlaggable` | boolean | Required | Whether an evidentiary-insufficiency N/A outcome for this criterion must be flagged for review as a possible pipeline problem (§5.6 rule 2, second sub-case). |

---

## 7. Evaluator Definition

Embedded within a Criterion Object's `evaluator` field.

| Field | Type | Required | Description | Source |
|---|---|---|---|---|
| `evaluatorType` | string (closed enumeration: `ObjectiveEngine`, `AIEvaluator`, `HumanReviewer`, `Hybrid`) | Required | Which of QPES §12's classification categories (or the Hybrid operational pattern) resolves this criterion. | QPES §12.1–§12.3; QRS Chapter 4 §4.0.1 |
| `evaluationMethod` | string (closed enumeration: `A` through `G`, defined below) | Required | Which QRS Chapter 4 §4.0.3 reference method applies. | QRS Chapter 4 §4.0.3 |
| `subParts` | array of Sub-Part Object (below) | Required if `evaluatorType` is `Hybrid`; forbidden otherwise | Decomposition of a Hybrid criterion into its constituent Evaluator sub-parts. | QRS Chapter 4 §4.0.1; QRS Chapter 5 §5.1 Level 4, §5.3 rule 5 |
| `isQOYNDesignDecision` | boolean | Required | Whether this specific evaluator/method assignment for this criterion is a QOYN Design Decision (as opposed to directly evidenced) — carried forward from QRS Chapter 3's Status column and QRS Chapter 4's inline markings. | QRS Chapter 3; QRS Chapter 4 |

**Closed enumeration for `evaluationMethod`** (QRS Chapter 4 §4.0.3):

`A` (Deterministic Structural Analysis) · `B` (Deterministic Execution Verification) · `C` (Evidence-Grounded AI Judgment) · `D` (Structured Human Review) · `E` (Sequential Hybrid, Objective → AI) · `F` (Sequential Hybrid, Objective/AI → Human) · `G` (Comparative/Benchmark Verification)

**Sub-Part Object** (only within a `Hybrid` `evaluator`):

| Field | Type | Required | Description |
|---|---|---|---|
| `subPartId` | string | Required | A stable identifier for this sub-part, unique within its parent criterion (e.g., `"presence"`, `"adequacy"`). |
| `evaluatorType` | string (enumeration: `ObjectiveEngine`, `AIEvaluator`, `HumanReviewer`) | Required | The Evaluator type governing this sub-part specifically. Must not itself be `Hybrid` (no nested Hybrids). |
| `confidenceBand` | string (`confidenceBand` enumeration, §8) | Required | This sub-part's own Confidence band. |
| `subPartWeightPlaceholder` | Weight Placeholder Object (§9) | Required | This sub-part's (currently unresolved) relative contribution to the parent criterion's own outcome. |

---

## 8. Confidence Definition

Embedded within a Criterion Object's `confidence` field (and within each Sub-Part Object, for Hybrid criteria).

| Field | Type | Required | Description | Source |
|---|---|---|---|---|
| `confidenceBand` | string (closed enumeration: `High`, `Moderate`, `NotApplicable`, `Blended`) | Required | The Expected Confidence band. **Validation rule:** `High` is valid only where the corresponding `evaluatorType` is `ObjectiveEngine`; `Moderate` only where `AIEvaluator`; `NotApplicable` only where `HumanReviewer`; `Blended` only where `Hybrid` (with each sub-part carrying its own non-`Blended` band). | QRS Chapter 4 §4.0.4 |
| `escalationRule` | string | Required | The criterion-specific Escalation Rule text, per QRS Chapter 4. Must reference the general pattern (§4.0.5) it follows, or state the specific exception if it deviates (e.g., a finding-triggered escalation). | QRS Chapter 4 §4.0.5 |
| `confidenceThresholdPlaceholder` | Weight Placeholder Object (§9) | Required if `confidenceBand` is `Moderate` or includes an `AIEvaluator` sub-part | The (currently unresolved) Confidence threshold below which this criterion's AI Evaluator judgment escalates. | QRS Chapter 4 §4.0.5; QRS Chapter 5 §5.12 item 5 |
| `confidenceDifferentialPlaceholder` | Weight Placeholder Object (§9) | Required if `confidenceBand` is `Moderate` | The (currently unresolved) differential treatment applied to this Moderate-confidence outcome relative to a High-confidence outcome, and its relationship to `criterionWeightPlaceholder` (§9's aggregation-time scaling relationship). | QRS Chapter 5 §5.8 rule 4, rule 7; §5.12 items 6, 16 |

---

## 9. Weight Placeholder

**(QOYN Design Decision — the placeholder concept itself is not named by QPES or WDP; it is introduced here specifically to let a schema-conformant file exist and validate correctly before Chapter 6 resolves any numeric value.)**

A Weight Placeholder Object is used everywhere QRS Chapter 5 defers a numeric value to Chapter 6 (domain weight, criterion weight, sub-part weight, bonus contribution, confidence threshold, confidence differential, and — once Chapter 6 defines it — Critical Failure magnitude and Bonus ceiling). It is the single structural mechanism that lets this schema be "directly convertible into JSON files" now, without any file containing an actual number prematurely.

| Field | Type | Required | Description |
|---|---|---|---|
| `placeholderStatus` | string (closed enumeration: `Unresolved`, `Assigned`) | Required | `Unresolved` for every configuration produced before Chapter 6 resolves the corresponding Open Numeric Decision; `Assigned` only once a production value has been supplied under a Chapter-6-conformant process. |
| `openNumericDecisionReference` | string (section reference into QRS Chapter 5 §5.12) | Required | Which of the (currently seventeen) enumerated Open Numeric Decisions this placeholder corresponds to. |
| `value` | number, or null | Required (must be `null` while `placeholderStatus` is `Unresolved`) | The eventual numeric value. **Validation rule: must be `null` under this schema version wherever `placeholderStatus` is `Unresolved`; a non-null `value` with `placeholderStatus` set to `Unresolved` is non-conformant.** |
| `unit` | string, or null | Required (must be `null` while `placeholderStatus` is `Unresolved`) | The unit or scale the eventual value will be expressed in (QRS Chapter 5 §5.12 item 1). Left null until Chapter 6 defines it globally. |
| `assignmentReference` | string, or null | Required if `placeholderStatus` is `Assigned` | A reference to the Chapter-6-conformant decision record that supplied `value`, for traceability (QPES §8.5, §13). |

**Gate Criterion rule.** A Criterion Object with `gateCriterion: true` must not contain any Weight Placeholder Object at all (not even in `Unresolved` state) — Gate Criteria are structurally outside the Weight Hierarchy and carry no weight in any form (QRS Chapter 5 §5.5 rule 2).

---

## 10. Validation Rules

A rubric configuration file is schema-conformant only if **all** of the following hold. Each rule is a structural check; none requires evaluating a numeric value, since no numeric value is permitted to exist yet.

1. Exactly one Root Object; exactly one `projectType`; `projectTypeId` is one of the nine closed enumeration values (§3).
2. Exactly nineteen Domain Objects are present in `domains`, one per `domainId` value, with no duplicates and no omissions (QRS Chapter 5 §5.2 rule 1).
3. No Domain Object with `isUniversalCriterion: true` may have `applicabilityStatus` set to `ExcludedInapplicable` or `ExcludedNegligible` (QRS Chapter 5 §5.2 rule 2).
4. Every Domain Object whose `applicabilityStatus` is not `Included` has a non-empty `applicabilityJustification` (QRS Chapter 5 §5.2 rule 3, rule 6).
5. Every Criterion Object's `criterionId` is a member of the QRS Chapter 3 §3.20 enumeration, and its parent Domain Object's `domainId` matches the domain that criterion belongs to in that same enumeration.
6. No Criterion Object with `gateCriterion: true` has a non-null Weight Placeholder anywhere within it, and its `evaluator.evaluatorType` is `ObjectiveEngine` (QRS Chapter 5 §5.5 rules 2–3).
7. Every Criterion Object has exactly one of `criterionWeightPlaceholder` or `bonusContributionPlaceholder` populated (never both, never neither), except where `gateCriterion` is `true`, in which case neither is present (§5, §9).
8. Every Weight Placeholder Object's `value` and `unit` are `null` wherever `placeholderStatus` is `Unresolved` (§9).
9. `confidenceBand` values are consistent with `evaluatorType` per the Validation rule stated in §8 (High↔ObjectiveEngine, Moderate↔AIEvaluator, NotApplicable↔HumanReviewer, Blended↔Hybrid with non-Blended sub-parts).
10. Every Criterion Object with `status: RequiresDesignDecision` has a non-null `provisionalReference`.
11. Every Criterion Object with `criticalFailureEligible: true` has an `evaluator` and `confidence` configuration whose `escalationRule` documents a Human Reviewer confirmation path (QRS Chapter 5 §5.5.1 rule 2).
12. A `Hybrid` `evaluator` has a non-empty `subParts` array, and no `subParts` entry has `evaluatorType: Hybrid` (no nested Hybrids).
13. No configuration file's `projectType.projectTypeId` may duplicate another file's, unless the two are different `configurationVersion`s of the same `configurationId` (QRS Chapter 5 §5.4 rule 2 — one profile per Project Type; no silently shared profiles across distinct Project Types).

---

## 11. Required Fields

Consolidated checklist of fields that must be present (though a field's *value* may itself be `null` where a Weight Placeholder is `Unresolved`, per §9):

- **Root Object:** `schemaVersion`, `qrsVersion`, `configurationId`, `configurationVersion`, `documentType`, `projectType`, `domains` (×19), `bonusProfile`, `metadata`.
- **Project Type Definition:** `projectTypeId`, `displayName`, `chapter1Reference`.
- **Domain Object:** `domainId`, `displayName`, `chapter2Reference`, `groundingSources`, `isUniversalCriterion`, `applicabilityStatus`, `domainWeightPlaceholder`, `criteria`.
- **Criterion Object:** `criterionId`, `displayName`, `description`, `chapter3Reference`, `chapter4Reference`, `sourceClassification`, `status`, `requiredOrBonus`, `gateCriterion`, `criticalFailureEligible`, `applicableProjectTypes`, `evidence`, `evaluator`, `confidence`.
- **Evidence Definition:** `evidenceTypes`, `requiredEvidenceDescription`, `evidencePriorityOrder`, `minimumEvidenceRequired`, `notEvaluableHandling`.
- **Evaluator Definition:** `evaluatorType`, `evaluationMethod`, `isQOYNDesignDecision`.
- **Confidence Definition:** `confidenceBand`, `escalationRule`.
- **Weight Placeholder Object:** `placeholderStatus`, `openNumericDecisionReference`, `value`, `unit`.
- **Metadata Object:** `author`, `createdDate`, `approvalStatus` (an authoring-and-governance record analogous to the `QRS_ChapterN_Approval.md` documents; not itself an evaluation concept).

Conditionally required fields (`applicabilityJustification`, `provisionalReference`, `criterionWeightPlaceholder`/`bonusContributionPlaceholder`, `subParts`, `confidenceThresholdPlaceholder`, `confidenceDifferentialPlaceholder`, `assignmentReference`) are specified individually in §§4–9 above and are not repeated here.

---

## 12. Optional Fields

- `evidentiaryMaturityNote` (Project Type Definition, §3).
- `crossReferences` (Criterion Object, §5).
- `extensions` (Root Object, §1, and permitted at any object level per §14).
- `supersedes` (Versioning, §2) — optional because a first-ever `configurationVersion` for a `configurationId` supersedes nothing.
- Any field not listed in §11 as required or conditionally required is, by default, not part of this schema version and must be placed under `extensions` (§14) rather than added ad hoc at the top level of a defined object.

---

## 13. Backward Compatibility Rules

1. **Additive-only within a minor/patch `schemaVersion` change.** A new optional field, a new enumeration value that does not alter the meaning of existing values, or a new entry under `extensions` may be introduced in a minor or patch `schemaVersion` increment. A parser conformant with an earlier minor/patch version must still be able to read the required fields of a file written under a later minor/patch version of the same major version, ignoring unrecognized additions.
2. **Breaking changes require a major `schemaVersion` increment.** Removing a field, renaming a field, narrowing an enumeration, or changing a field's required/optional status from optional to required (for existing configurations) is a breaking change and requires a new major `schemaVersion`.
3. **Placeholder resolution is never a breaking change.** A Weight Placeholder Object transitioning from `placeholderStatus: Unresolved` (with `value`/`unit` null) to `placeholderStatus: Assigned` (with `value`/`unit` populated) does not alter the Weight Placeholder Object's shape and is not a breaking change at any `schemaVersion` — this transition is exactly what §9 is designed to accommodate without a schema change.
4. **A past `configurationVersion`'s evaluation outcomes are never retroactively reinterpreted** by a later `schemaVersion` or `configurationVersion` (QPES §8.5, §14 mitigation 5; QRS Chapter 5 §5.9 rule 4). A schema or configuration change governs future evaluations only.
5. **The nineteen `domainId` and the QRS Chapter 3 `criterionId` enumerations are append-only within a major `schemaVersion`.** An existing identifier's meaning may never be redefined; a new identifier may be appended only in accordance with §14.

---

## 14. Extension Rules

Extension of this schema must track the corresponding extension mechanism already defined in QPES and QRS, never invent a parallel one.

1. **Adding a Project Type.** Per QRS Chapter 5 §5.4.1, a new `projectTypeId` enumeration value may be added only after a corresponding new QRS Chapter 1 entry (Description, Typical Technologies, Expected Deliverables, Applicable International Standards, Relevant Findings) has been produced and recorded under the same literature-review discipline used for the original nine. The new enumeration value is additive (§13, rule 1) and does not require a major `schemaVersion` increment by itself, provided no existing `projectTypeId` value's meaning changes.
2. **Adding a Domain.** Per QPES §15, a new `domainId` enumeration value may be added only after the new domain is grounded in a recognized standard or literature source and recorded as a new QRS Chapter 2 subsection, with its constituent criteria classified per QPES §12. Because every configuration file must contain all domain entries (§10, rule 2), adding a domain is a breaking change requiring a major `schemaVersion` increment, since every existing configuration file becomes incomplete (missing the new domain entry) the moment the domain is added.
3. **Adding a Criterion.** A new `criterionId` value may be added only after it is recorded in QRS Chapter 3 with a Name, Description, source classification, and applicable Project Types, and given an evaluation methodology in QRS Chapter 4. This is additive to the enumeration (§13, rule 1) but requires each affected Project Type's configuration file to be updated (a new `configurationVersion`) to include or explicitly exclude the new criterion; it is not itself a breaking schema change.
4. **Adding an Evaluator category, Evaluation Method, Evidence Type, or Confidence band.** Since QRS Chapter 4 §4.0.1–§4.0.4 already marks this entire taxonomy a QOYN Design Decision, it may be extended by a future QRS chapter or amendment, following the same labeling discipline. Any such addition is a breaking change requiring a major `schemaVersion` increment, since it alters a closed enumeration referenced by validation rules (§10) rather than merely adding an optional field.
5. **No silent extension.** Any structural need not covered by an existing field must be placed under the nearest applicable object's `extensions` field (where present) and proposed as a documented schema change, never added as an undocumented ad hoc field. This mirrors the "no domain weighting decision may be made silently" discipline of QRS Chapter 5 §5.2 rule 6, applied here to schema structure itself.
6. **Extension never precedes its own justification.** Consistent with every QRS chapter to date, no extension listed above may be implemented in a configuration file before the corresponding QPES/QRS/WDP-level documentation change it depends on has itself been produced and, where applicable, approved.

---

*End of Rubric Configuration Schema. This document defines structure only: no numeric weight, scoring formula, API, database design, or code has been introduced anywhere above. Every field that will eventually carry a numeric value is defined here solely as a Weight Placeholder Object (§9) referencing the corresponding QRS Chapter 5 §5.12 Open Numeric Decision, to be resolved by Chapter 6. This document is derived exclusively from QPES v1.0, QRS v1.0 (Chapters 1–5), and `Weighting_Design_Principles.md`; it introduces no new evaluative concept beyond what those documents already establish.*
