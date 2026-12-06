# QOYN Weighting Design Principles

**Document Type:** Design Philosophy (Pre-Chapter 5 Authority)
**Status:** Draft for Review
**Author Role:** Lead Software Architect, QOYN Platform
**Conforms to:** QPES v1.0; QRS v1.0 Chapters 1–4 (frozen per `QRS_Chapter3_Approval.md` and `QRS_Chapter4_Approval.md`)
**Applicability:** Binding on QRS Chapter 5 ("Weighting and Score Aggregation") and any subsequent subordinate specification addressing weighting, scoring, or aggregation.

> **Note on scope:** This document defines **principles only**. It assigns no numeric weight, no score, no formula, no threshold, and no aggregation mechanism. Its sole purpose is to state the design philosophy that Chapter 5 must conform to when it eventually does assign those things. Where a principle below leaves a specific numeric or mechanical choice open, that choice is explicitly deferred to Chapter 5, not answered here.

---

## 0. Purpose and Relationship to Prior Documents

QPES v1.0 §4.2 places "specific rubric criteria, criterion weights, or scoring formulas" out of scope and defers them to subordinate specifications. QRS v1.0 Chapters 1–4 built the foundation those subordinate specifications require — supported project types (Chapter 1), evaluation domains (Chapter 2), candidate evaluation criteria (Chapter 3), and evaluation methodology (Chapter 4) — all explicitly without weights, scores, or formulas. QPES itself acknowledges, in its own Risks and Limitations, that "no reviewed standard provides a ready-made numeric aggregation formula" and that "any aggregation formula QOYN eventually adopts... will necessarily be a QOYN Design Decision informed by, but not directly derived from, these standards" (QPES §16.6).

This document is the missing link between that acknowledgment and Chapter 5: it states the **philosophy** a QOYN-originated weighting and aggregation design must follow, grounded in what QPES and the literature review actually established, so that Chapter 5's eventual numeric choices are constrained by principle rather than invented ad hoc. Per the instruction governing this document, it is **the only design authority** Chapter 5 may draw on for its philosophical grounding; Chapter 5 must be traceable to the principles stated here.

Each principle below is stated with four required elements: **Why It Exists**, **Supporting QPES Principles**, **Supporting Research Findings**, and its **QOYN Design Decision** status — distinguishing philosophy directly mandated by a cited source from philosophy QOYN has originated in the absence of external mandate, consistent with the labeling discipline established throughout QPES and QRS.

---

## 1. Weighting Philosophy

**Principle.** Weighting exists to combine multiple already-resolved, evidence-grounded judgments into a coherent overall picture — it is not itself a new judgment, and it must never be used to manufacture a false impression of precision or objectivity that the underlying judgments do not possess.

**Why It Exists.** Chapters 3 and 4 established that QOYN's 74 candidate criteria span a wide reliability spectrum — from fully deterministic Objective Engine measurements to Human-Reviewer-only judgments explicitly marked "Not Applicable" for confidence-scoring. A weighting scheme that treats all of these as equally precise numeric inputs would misrepresent exactly the distinction QPES §12 was designed to preserve.

**Supporting QPES Principles.** Principle 8.3 (objective resolution preferred wherever possible); Principle 8.1 (AI never invents scores — extended here to mean weighting must never invent precision); §16.6 (no external standard defines aggregation mechanics, so QOYN's formula is its own responsibility to justify).

**Supporting Research Findings.** The literature review found that capstone rubric weighting is "commonly parameterized by project context" (Research, capstone evaluation literature; QPES §7.5) — establishing that weighting variation is legitimate precedent — while simultaneously finding that "evaluation subjectivity and inter-rater variance are acknowledged, unresolved problems even with rubrics in place" (same source). Weighting philosophy must honor the first finding without contradicting the second.

**QOYN Design Decision.** Yes. QPES and the literature review establish that project-context-parameterized weighting is defensible practice, but neither source prescribes what QOYN's weighting philosophy should actually be. The specific philosophy stated in this document is a QOYN Design Decision informed by, but not derived from, the cited sources.

---

## 2. Domain Importance Principles

**Principle.** No Evaluation Domain (QRS Chapter 2) is inherently more important than another in the abstract. Importance is a function of project-type context and must be explicitly justified whenever it is set, never silently defaulted. A domain grounded in an accreditation outcome or a formal quality standard may not be reduced to negligible importance without documented justification, since doing so would make QOYN's evaluation narrower than the standard it claims to be grounded in.

**Why It Exists.** QRS Chapter 2 established that the domain *set* is fixed and standards-grounded, while domain *emphasis* is a rubric-level variable (QPES §11, Principle 8.6). Without a stated principle governing how that emphasis may be set, "emphasis" risks becoming an unprincipled dumping ground for arbitrary preference.

**Supporting QPES Principles.** §7.3 ("omitting [domains beyond code quality] would make QOYN's evaluation narrower than the accreditation standard against which academic capstone work is already judged"); §11 ("a domain simply may be de-emphasized or, where genuinely inapplicable, excluded for a given Project Type, at the rubric level").

**Supporting Research Findings.** The literature review's Universal Criteria synthesis (Research §13.1) found that Functional Correctness, Documentation, Communication, Teamwork, Ethics, Security, and Innovation recur across nearly every project type and source examined — a strong empirical signal that these domains should not be treated as optional in any project-type configuration, even where their emphasis varies. Conversely, Project-Specific Criteria (Research §13.2) — e.g., Safety for Robotics, Data Quality for Data Science — are legitimately emphasized only where the underlying project type makes them relevant.

**QOYN Design Decision.** Partially. The distinction between domains with near-universal grounding versus domains with project-type-specific grounding is drawn directly from the Research document's own Universal/Project-Specific Criteria synthesis (Research §13). The requirement that *any* importance-setting decision be documented and justified, rather than left implicit, is a QOYN Design Decision extending QPES's traceability requirement (§8.5, §13) into the domain-emphasis context specifically.

---

## 3. Project-Type Adaptation Principles

**Principle.** Weighting and aggregation configuration may vary by Project Type (QRS Chapter 1's nine supported types), but the variation must be confined to configuration — never to the underlying principles, architecture, classification methodology, or evaluation lifecycle, all of which QPES requires to remain uniform across types.

**Why It Exists.** QRS Chapter 1 documented dramatically uneven standards-maturity across the nine supported project types — Cybersecurity has "the most mature, redundant, and formalized standards ecosystem" identified in the entire literature review, while Game Development was found to be "the least standardized domain" with no dedicated accreditation criteria at all. A single, uniform weighting configuration across all nine types would either overfit to Cybersecurity's maturity or underfit to it; per-type adaptation is necessary, but only within firm boundaries.

**Supporting QPES Principles.** Principle 8.6 ("evaluation philosophy, architecture, and lifecycle... must apply uniformly across project types; only domain *emphasis* (not the framework itself) may vary by type"); §15 (Extensibility — new project types require only new configuration, not new architecture).

**Supporting Research Findings.** QRS Chapter 1's per-type findings (§1.1–§1.9) directly document this unevenness: e.g., IoT and Game Development both lack dedicated ABET program criteria and are treated as "cross-cutting" or "supplemental" rather than standalone disciplines, while Cybersecurity and (more recently) Data Science have dedicated ABET/CSAB program criteria. Weighting configuration that ignores this documented unevenness would contradict the literature review's own central finding.

**QOYN Design Decision.** No — this principle is a direct, near-verbatim restatement of QPES Principle 8.6, which is itself already labeled a QOYN Design Decision within QPES (grounded in the general software-engineering open/closed principle rather than any external standard cited in QPES §18). This document inherits that classification rather than introducing a new one.

---

## 4. Gate Criteria Principles

**Principle.** A Gate Criterion must remain minimal in number, strictly Objective Engine in evaluator type, and reserved exclusively for conditions under which further evaluation would be meaningless — never merely "important." Expansion of the Gate Criteria set beyond what QRS Chapter 4 currently defines (Build & Execution Success only) must be deliberate, individually justified, and must not be used as a backdoor mechanism for enforcing what is actually a weighting preference.

**Why It Exists.** QPES defines a Gate Criterion as one whose failure "invalidates further scoring regardless of performance elsewhere... because it indicates the submission does not meet a minimum threshold of validity" (QPES §5). This is categorically different from a criterion that is merely weighted heavily. Conflating the two would let rubric authors bypass the deliberate scrutiny QPES §9.3 (Gate Validation) reserves for gates specifically.

**Supporting QPES Principles.** §5 (Gate Criterion definition); §9.3 (Gate Validation exists "to prevent AI-Assisted or Human Judgment layers from being asked to evaluate a non-functional artifact — consistent with Principle 8.3"); §10 step 4 (a Gate failure routes directly to Reporting, bypassing Domain Assessment entirely); Principle 8.4(c) (ambiguous Gate failures escalate to Human Reviewer rather than being auto-resolved).

**Supporting Research Findings.** The literature review's cross-cutting synthesis identified "does the artifact work" as the single most universally recurring evaluation question across all nine project-type categories (Research §13.1) — directly supporting Build & Execution Success as the canonical, minimal Gate. No source reviewed suggested that any *interpretive* judgment (AI-Assisted or Human) should ever function as a Gate; every Gate-like mechanism found in the literature (e.g., DARPA DRC's autonomy bonus, CyberPatriot's baseline-remediation checks) was objectively and deterministically resolved.

**QOYN Design Decision.** Yes, in part. QPES defines what a Gate Criterion *is*, but does not state how many Gates should exist or what threshold justifies adding one. The principle that Gates must remain minimal and strictly Objective is a QOYN Design Decision, informed by QPES's own architectural rationale for the Gate Validation layer.

---

## 5. Non-Evaluable (N/A) Criteria Handling

**Principle.** A criterion for which the Minimum Evidence Required floor (QRS Chapter 4 §4.0.7) is not met must be recorded as **Not Evaluable**, distinct from and never silently converted into a pass, a fail, a zero, or an omission from the record. Non-applicability of a criterion to a given Project Type (e.g., Data Quality for a submission with no data component) must likewise be recorded as an explicit, auditable exclusion — never a silent absence.

**Why It Exists.** Aggregation logic that cannot distinguish "this criterion was evaluated and failed" from "this criterion could not be evaluated" from "this criterion does not apply" would corrupt the evidentiary chain QPES requires for every recorded outcome, and would make it impossible to later audit why a submission received the outcome it did.

**Supporting QPES Principles.** Principle 8.2 ("no evaluation outcome... may be recorded without a reference to the specific evidence that supports it" — the absence of qualifying evidence is itself a fact that must be recorded, not concealed); Principle 8.5 (reproducibility — a submission's outcome must be reconstructable after the fact, which requires knowing which criteria were N/A and why); §13 (evidence-based evaluation).

**Supporting Research Findings.** The literature review repeatedly found that criteria applicable to one project type are inapplicable to others by design (e.g., Data Quality is evidenced for Data Science and AI/ML but not for Web Applications; Safety is evidenced almost exclusively for Robotics) — confirming that N/A is an expected, routine outcome of QOYN's project-type-adaptive model, not an edge case to be special-cased away.

**QOYN Design Decision.** Yes. QRS Chapter 4 §4.0.7 already established the general floor and the "Not Evaluable" outcome concept at the criterion level; this document elevates that concept into an aggregation-level principle QOYN originated, since no external standard specifies how missing or inapplicable criteria should be treated in an aggregate outcome.

---

## 6. Bonus vs. Required Criteria

**Principle.** QOYN's rubric model recognizes a distinction between **Required criteria**, which establish baseline acceptability for a submission, and **Bonus criteria**, which recognize performance exceeding that baseline. Absence or weak performance on a Bonus criterion must never be treated as equivalent to failing a Required criterion, and the presence of strong Bonus performance must never be permitted to compensate for failing a Required criterion.

**Why It Exists.** Without this distinction, every criterion in a rubric implicitly competes on the same axis, making it impossible to express "this is the floor every submission must clear" separately from "this is what separates excellent work from adequate work" — a distinction the literature review found is already made, explicitly, by multiple independent, well-established evaluation frameworks.

**Supporting QPES Principles.** This distinction is not itself named in QPES; it is consistent with, and a natural elaboration of, QPES's Gate Criterion concept (§5) at the sub-Gate level — Required criteria are "baseline, must-clear" in spirit though not full Gates, while Bonus criteria are explicitly non-baseline.

**Supporting Research Findings.** The literature review documents this exact pattern in multiple independent, unrelated sources: RoboCupJunior's Technical Documentation Paper awards "+2 bonus for open-sourcing" CAD/software beyond the baseline documentation requirement (Research §8.3); the DARPA Robotics Challenge awarded "+1 bonus for completing all 3 tasks with zero human intervention" beyond baseline task completion (Research §8.3); and the Papers with Code ML Code Completeness Checklist treats its five items as improving a repository's community-perceived value without any of them being mandatory for a submission to exist at all (Research §5.6). The independent recurrence of a required/bonus split across robotics competitions, a DARPA challenge, and ML tooling practice is treated as convergent evidence that this is a legitimate, generalizable design pattern.

**QOYN Design Decision.** Yes. No source reviewed mandates that QOYN adopt a Required/Bonus split; the literature review demonstrates the pattern exists and recurs independently, but the decision to adopt it as a governing principle for QOYN's own rubric model is a QOYN Design Decision informed by that recurrence.

---

## 7. Critical Failure Principles

**Principle.** Certain findings, if confirmed, must be capable of overriding or capping a submission's outcome regardless of strong performance elsewhere, rather than being averaged into a blended result. Such findings must be explicitly and narrowly enumerated in advance (never inferred ad hoc during evaluation), must be evidence-based, and — because a Critical Failure finding carries outsized consequence — must always be confirmed by a Human Reviewer before it is permitted to take effect, even if the finding originated from an Objective Engine or AI Evaluator.

**Why It Exists.** Some findings are qualitatively different from ordinary performance variation: a confirmed academic-integrity violation, a severe security vulnerability, or a confirmed safety hazard should not simply lower a blended score proportionally to their weight — a rubric design that allowed strong performance elsewhere to "average out" such a finding would misrepresent the submission's actual acceptability.

**Supporting QPES Principles.** Principle 8.4(a) (Human Judgment Review is retained for domains including ethical/professional judgment, per ABET Outcomes 3–5, precisely because these carry consequences no reviewed source claims can be safely automated); QRS Chapter 4's own worked example already applies this logic at the criterion level — Academic Integrity's evaluation methodology mandates that "every positive similarity finding" escalate to Human Reviewer adjudication "never auto-resolved" (QRS Chapter 4 §4.16, marked QOYN Design Decision).

**Supporting Research Findings.** CyberPatriot's scoring model explicitly imposes "penalties for disrupting critical services or over-restricting security" as a distinct mechanism from ordinary point accumulation (Research §9.2) — direct industry precedent for a non-averaging, consequence-weighted failure mode. Robotics was identified as the only category with dedicated ISO physical-safety standards, "directly reflecting that robotics projects create physical systems capable of bodily harm or property damage" (Research §8.6) — a risk category for which an averaged-away safety failure would be an unacceptable outcome by the standard's own logic.

**QOYN Design Decision.** Yes. QPES does not name a "Critical Failure" concept distinct from Gate Criteria and Confidence-based escalation. This category is a QOYN Design Decision, informed by (a) the CyberPatriot penalty-mechanism precedent, (b) the Robotics/Safety risk-profile finding, and (c) QRS Chapter 4's own Academic Integrity escalation policy, which already implicitly anticipates this principle at the criterion level without naming it.

---

## 8. Confidence-Aware Evaluation Principles

**Principle.** Aggregation must be responsive to each contributing judgment's declared Confidence (QPES §5) — an AI-Assisted judgment of low declared Confidence must not be combined into an overall outcome as though it carried the same certainty as an Objective Engine measurement or a Human Reviewer's authoritative judgment. Confidence-awareness reduces, but must never be treated as eliminating, the risk of a biased or incorrect judgment being produced with unjustified high declared confidence.

**Why It Exists.** QRS Chapter 4 built an entire Confidence-banding framework (§4.0.4: High / Moderate / Not Applicable / Blended) precisely because Objective, AI-Assisted, and Human judgments are not interchangeably certain. If Chapter 5's aggregation logic ignored these bands and combined every criterion's outcome identically regardless of Confidence, Chapter 4's entire framework would be rendered decorative rather than functional.

**Supporting QPES Principles.** §5 (Confidence defined as "a declared degree of certainty... used to determine whether Human Judgment Review is triggered"); Principle 8.4(b) (Human Judgment Review is triggered when declared Confidence falls below a defined threshold); §14 mitigation 3 (confidence-based escalation "ensures that AI-Assisted judgments the AI system itself is uncertain about are not treated as final"); §16.2 (explicit warning that "a biased judgment can, in principle, still be produced with high declared confidence" — confidence-awareness is a mitigation, not a guarantee).

**Supporting Research Findings.** The LLM-evaluation literature reviewed under QPES §6/§7.6 found that rubric-grounded, reasoning-prompted AI judgment "shows strong agreement with human graders in controlled studies," but explicitly "does not establish that this reliability holds universally across all criteria, all project types, or all future model versions" (QPES §16.1, directly citing the reviewed literature) — the precise finding that motivates treating declared Confidence as a first-class aggregation input rather than an afterthought.

**QOYN Design Decision.** Partially. QPES establishes that Confidence must trigger escalation (a binary gate: escalate or don't); it does not establish how Confidence should influence an aggregation *outcome* for judgments that are not escalated. The principle that aggregation must remain confidence-aware beyond the escalation threshold is a QOYN Design Decision extending QPES §14's stated mitigation into the aggregation layer specifically.

---

## 9. Human Override Principles

**Principle.** A Human Reviewer's judgment, once rendered on a criterion within their authority, is authoritative for that criterion and supersedes any preliminary Objective or AI-Assisted finding on the same criterion. This authority is not, however, unconditional: every Human Reviewer judgment must itself cite the specific evidence examined (extending the same evidentiary discipline required of Objective and AI-Assisted judgments), and the literature review's own finding that human grading carries acknowledged, unresolved inter-rater variance must be treated as a real limitation of this principle, not an oversight to be assumed away.

**Why It Exists.** QPES's entire classification methodology (§12.3) treats Human Judgment as authoritative specifically for criteria where "no reviewed source... demonstrates reliable automation." An override mechanism without an evidentiary citation requirement would create exactly the "unverifiable black-box judgment" QPES's evidence-based design (§13) exists to prevent — applied to human reviewers rather than only to AI.

**Supporting QPES Principles.** §12.3 (Human Judgment defined as authoritative where no automation is validated); Principle 8.2 ("this extension of evidentiary discipline to human review as well... is a QOYN Design Decision... adopted because doing so is consistent with the traceability requirement in §13 and closes a gap the literature does not itself address"); §16.5 ("full objectivity is not achievable even in the human-only baseline... QOYN's mitigations aim to be no worse than, and ideally better than, this baseline — not to achieve a standard of perfect objectivity that the baseline itself does not achieve").

**Supporting Research Findings.** The capstone evaluation literature reviewed under QPES §7.5 documents that "evaluation subjectivity and inter-rater variance are acknowledged, unresolved problems even with rubrics in place" in purely human-graded academic evaluation — directly grounding the requirement that this principle not overstate human infallibility. QRS Chapter 4's own treatment of Human Reviewer criteria (marking their Expected Confidence "Not Applicable" rather than assuming perfect reliability) is the criterion-level precedent for this same caution at the aggregation level.

**QOYN Design Decision.** Partially. That Human Judgment is authoritative for its designated criteria is directly established by QPES §12.3; that this authority must remain evidence-cited and must not be assumed infallible is already a QOYN Design Decision within QPES itself (§8.2). The specific question of how conflicting or sequential human judgments on the same criterion would be resolved (e.g., a second reviewer's disagreement) is not addressed by any source reviewed and is explicitly left open, to be resolved no earlier than Chapter 5 or a subordinate operational specification.

---

## 10. Aggregation Principles

**Principle.** Aggregation is the deterministic combination of already-resolved, evidence-grounded sub-outcomes into an overall result — it introduces no new judgment of its own. Aggregation logic must, in strict order of precedence: (a) respect Gate Criteria outcomes first, such that a Gate failure short-circuits aggregation entirely; (b) apply Critical Failure overrides next, independent of and prior to any weighted combination; (c) correctly exclude or flag Non-Evaluable and Bonus-only contributions per Principles 5 and 6; and (d) combine the remaining Required-criteria outcomes in a manner that remains traceable back to each contributing criterion's Evidence, Evaluator, and declared Confidence. The specific combination mechanism (arithmetic, rule-based, or otherwise) is explicitly not defined here.

**Why It Exists.** QPES defines Aggregation as a distinct architectural layer specifically to prevent judgment from re-entering the process after Domain Assessment concludes: "this layer is deterministic by requirement; it does not itself involve AI or human judgment, only the combination of already-produced, evidence-grounded sub-outcomes" (QPES §9, layer 5). Chapter 5 must design *within* that constraint, not around it.

**Supporting QPES Principles.** §9 (Aggregation layer definition, quoted above); §10 step 7 (Aggregation "deterministically combin[es] Domain Assessment outcomes... now including any human-reviewed corrections"); §16.6 (the explicit, direct statement that "no reviewed standard provides a ready-made numeric aggregation formula" and that QOYN's eventual formula "will necessarily be a QOYN Design Decision" — the single most direct textual authorization, within QPES itself, for this entire document's existence).

**Supporting Research Findings.** CRISP-DM's Evaluation phase was found to explicitly separate *technical* result evaluation from *business*-success-criteria evaluation as two distinct assessment activities rather than one blended score (Research §6.6) — direct precedent for aggregation logic that preserves distinctions between qualitatively different evaluation concerns rather than collapsing them prematurely. The KDD Research-Track-versus-ADS-Track finding (Research §1.2, §5.3) further illustrates that even a single well-resourced governing body has found it necessary to maintain *separate* aggregate interpretations of the same named criteria for different contexts, rather than forcing one formula to serve both.

**QOYN Design Decision.** Yes, explicitly and directly acknowledged by QPES itself (§16.6). This is the principle for which QPES most unambiguously states that QOYN bears full design responsibility, subject only to the architectural constraints (deterministic, evidence-traceable, Gate-respecting) QPES does specify.

---

## 11. Future Extensibility Rules

**Principle.** Weighting and aggregation configuration must be extensible to new project types, new criteria, or new domains without requiring a redesign of the principles stated in this document. Any future automation of weighting or aggregation itself (for example, a learned or statistically calibrated weighting model) must be validated against independent, real ground-truth outcomes and must never be trained, calibrated, or bootstrapped on synthetic data generated by its own fallback formula or an earlier version of itself.

**Why It Exists.** QPES's Extensibility model (§15) already requires that new Project Types and Domains be addable "without modifying the principles, architecture, lifecycle, or classification methodology" defined in QPES. This document's principles must inherit that same extensibility discipline — a weighting philosophy that had to be rewritten every time QOYN added a tenth project type would fail the same test QPES already applies to itself.

**Supporting QPES Principles.** §15 (Extensibility: "Adding a new Project Type requires only defining, at the rubric level... which Evaluation Domains apply and with what emphasis... It does not require redefining what a Domain is, how classification... is performed, or how the Lifecycle proceeds"); §17.4 (Future Roadmap: "Cautious evaluation of any future calibrated statistical/ML aggregation layer, only once sufficient real, independently-labeled evaluation-outcome data exists").

**Supporting Research Findings.** QPES §17.4 records an internal finding from QOYN's own prior architecture analysis — not an external standard, but directly load-bearing for this principle — that "the platform's existing readiness-scoring model was found to have been trained substantially on synthetic data generated by its own fallback formula rather than independent ground truth, which the analysis identified as a methodological weakness." This document treats avoidance of that specific, previously-identified failure mode as a binding extensibility rule, not merely a historical footnote.

**QOYN Design Decision.** Yes. The general extensibility requirement is inherited directly from QPES §15 (itself already a QOYN Design Decision, grounded in the general software-engineering open/closed principle rather than an external standard). The specific rule prohibiting self-referential synthetic-data calibration is a QOYN Design Decision motivated by QOYN's own documented prior experience, as recorded in QPES §17.4, rather than by any external standard or literature finding.

---

## 12. Non-Goals of This Document

Consistent with the instructions governing its creation, this document does not and must not:

- Assign any numeric weight to any domain, criterion, or project type.
- Define any scoring scale, point value, or passing threshold.
- Define any aggregation formula, arithmetic operation, or combination rule.
- Define any API, data schema, or implementation mechanism.
- Resolve any of the open design questions carried forward from QRS Chapter 3 (§3.21) or Chapter 4 (§4.0.8) regarding specific Provisional criteria.

All of the above remain the explicit responsibility of Chapter 5 and/or further subordinate specifications, which must conform to the principles stated above but are not anticipated by them.

---

*End of QOYN Weighting Design Principles. This document is the design-philosophy authority for QRS Chapter 5 and contains no numeric weights, scores, formulas, or thresholds. Any future change to the principles stated here, once this document is itself approved, requires a documented design change request, consistent with the governance model established for QRS Chapters 3 and 4.*
