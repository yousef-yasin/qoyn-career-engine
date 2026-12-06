# QOYN Project Evaluation Standard (QPES) v1.0

**Document Type:** Technical Specification (Foundational)
**Status:** Draft for Review
**Author Role:** Lead Software Architect / Technical Standards Author, QOYN Platform
**Applicability:** All current and future QOYN components involved in project evaluation (backend, AI service, frontend, and any evaluation model, human or automated)

> **Note on scope of this version:** This document defines evaluation *principles, architecture, lifecycle, domains, and classification rules*. It does not define APIs, database schemas, data-interchange formats, rubric criteria, criterion weights, or scoring formulas. Those are governed by subordinate specifications issued under this standard (see §4, §17) and must conform to the principles defined here.

---

## 1. Introduction

This document establishes the **QOYN Project Evaluation Standard (QPES) v1.0**, the authoritative specification governing how student-submitted projects are evaluated on the QOYN platform, by whom (or what), and on what basis. It is written as an engineering standard, not as a design proposal or tutorial: it defines binding principles and structural requirements that any future implementation — backend service, AI microservice, frontend feature, or evaluation model — must conform to.

QPES v1.0 does not implement a system. It defines the **foundation** upon which an implementation is subsequently built: the vocabulary, the architectural layers, the lifecycle stages, the evaluation domains, the classification of what may be automated versus what requires human judgment, and the evidentiary and fairness requirements that any conforming implementation must satisfy. Detailed rubric content, scoring formulas, API contracts, and database schemas are explicitly deferred to subordinate specifications, as stated in §4.

Every substantive claim in this document is either (a) traceable to a recognized international standard or a peer-reviewed/industry research source, cited inline and listed in §18, or (b) explicitly labeled **"QOYN Design Decision"** where QOYN has made a choice not directly mandated by an external standard. This distinction is maintained throughout to prevent QOYN-specific choices from being mistaken for external requirements, and vice versa.

---

## 2. Vision

QOYN's Project Evaluation System exists to provide **standards-grounded, evidence-based, reproducible, and fair** evaluation of student project work, at a level of rigor comparable to recognized academic capstone assessment practice and professional software quality assessment, while remaining scalable through the assistance of artificial intelligence.

The evaluation system is not intended to replace the judgment that human educators, reviewers, and accreditation bodies bring to project assessment. It is intended to **structure, ground, and make traceable** that judgment — and to automate the portions of it that the literature reviewed under this standard (§6) demonstrates are reliably automatable — while preserving human review for the portions that are not.

---

## 3. Objectives

1. Ground every evaluation criterion category in a recognized international standard, accreditation framework, or peer-reviewed research finding, rather than in the unreviewed opinion of any single contributor.
2. Ensure every evaluation outcome is **reproducible and auditable**: given the same submission, the same rubric version, and the same evidence, the evaluation process should be traceable and explainable after the fact.
3. Support multiple project types (web, mobile, AI/ML, data science, desktop, and future types) through an **extensible domain model**, without requiring the evaluation philosophy or lifecycle itself to be redesigned per type.
4. Constrain the role of AI in evaluation to **evidence-grounded, rubric-scoped judgment**, and explicitly prohibit AI from generating unstructured, ungrounded holistic scores — a constraint directly informed by the LLM-evaluation literature reviewed in §6 and §12.
5. Provide an explicit, defensible classification of every evaluation criterion into **Objective**, **AI-assisted**, or **Human Judgment** categories, with the reasoning for each classification documented.
6. Preserve full compatibility with the existing QOYN platform: this standard governs a system that integrates with, but does not replace or modify, existing platform components and behavior.
7. Enable continuous calibration: the standard requires that automated judgments remain checked against human expert judgment over time, rather than being assumed correct indefinitely.

---

## 4. Scope

### 4.1 In Scope
- The **principles** governing how evaluation must be performed (§8).
- The **conceptual architecture** of the evaluation system, described in terms of responsibilities and layers, not implementation technology (§9).
- The **lifecycle** a submission passes through from intake to final report (§10).
- The **evaluation domains** applicable to project assessment, independent of any specific project type (§11).
- The **classification methodology** for determining whether a given criterion is evaluated objectively, by AI, or by a human (§12).
- Requirements for **evidence traceability** (§13) and **fairness/reliability safeguards** (§14).
- The **extensibility model** by which new project types and domains may be introduced (§15).

### 4.2 Out of Scope (Deferred to Subordinate Specifications)
The following are explicitly **not** defined in this document and are reserved for subsequent, subordinate specifications that must conform to the principles established here:
- Specific rubric criteria, criterion weights, or scoring formulas for any project type.
- API contracts, request/response schemas, or data-interchange formats between platform components.
- Database schema or persistence design.
- Selection of specific AI models, tools, or libraries.

This layering — a foundational principles document governing subordinate technical specifications — is a **QOYN Design Decision**. It is not mandated by any cited standard, but is consistent with general standards-engineering practice of separating normative principles from implementation-specific profiles.

---

## 5. Terminology

| Term | Definition |
|---|---|
| **Submission** | A project artifact (source code, documents, or other deliverables) provided by a student for evaluation. |
| **Project Type** | A categorical classification of a submission's domain (e.g., Web, Mobile, AI/ML, Data Science, Desktop) that determines which evaluation domains and evidence-collection techniques are applicable. |
| **Evidence** | Any factual, verifiable observation extracted from a submission (e.g., a static-analysis finding, a test result, a detected file, a build outcome) that supports a subsequent judgment. |
| **Domain** | A conceptually distinct area of evaluation (e.g., Functional Correctness, Maintainability, Security) grounded in one or more recognized standards or literature findings (§11). |
| **Criterion** | A specific, evaluable question within a Domain (e.g., "does the submission handle invalid input"). Specific criteria are not enumerated in this document (§4.2). |
| **Gate Criterion** | A criterion whose failure invalidates further scoring regardless of performance elsewhere, because it indicates the submission does not meet a minimum threshold of validity (e.g., the submission does not run). |
| **Objective Metric** | A criterion resolvable through deterministic, repeatable measurement, without interpretive judgment (§12). |
| **AI-Assisted Assessment** | A criterion resolved by an AI system operating strictly within a rubric-defined scope and grounded in collected Evidence, never through unconstrained free-form judgment (§8, §12). |
| **Human Judgment Review** | A criterion, or an escalated case, requiring assessment by a qualified human reviewer because it falls outside what is reliably automatable (§12). |
| **Verdict** | The categorical outcome of an evaluation (e.g., pass/fail/needs-improvement), distinct from a numeric Score. |
| **Confidence** | A declared degree of certainty attached to an AI-Assisted judgment, used to determine whether Human Judgment Review is triggered (§10, §14). |
| **Rubric** | The versioned, structured definition of criteria and their evaluation guidance for a given Domain and Project Type. Rubric *content* is out of scope for this document (§4.2); this document defines the *principles* a rubric must satisfy. |
| **Calibration** | The ongoing process of comparing automated evaluation outcomes against human expert judgment to detect and correct drift or bias (§14). |
| **Traceability** | The property that every evaluation outcome can be traced back to the specific Evidence, rubric version, and (where applicable) AI or human judgment that produced it (§13). |

---

## 6. Literature Review Summary

*(Summarized from the completed literature review; no new claims are introduced here beyond what that review established.)*

The completed literature review examined seven categories of source material: international software quality standards, software engineering education/accreditation standards, capstone project evaluation research, code quality assessment models, existing automatic code evaluation systems, and AI/LLM-based evaluation research.

Across all seven categories, a consistent structural pattern emerged, which directly motivates the philosophy in §8:

1. **International quality standards** (ISO/IEC 9126, ISO/IEC 25010, ISO/IEC 5055) establish a recognized taxonomy of software quality characteristics and provide a basis for automatable, structural measurement, but do not themselves prescribe scoring formulas.
2. **Education/accreditation standards** (ACM/IEEE CC2020, ABET CAC) establish *what* a computing graduate must demonstrate through project work, but explicitly leave *how to measure it numerically* to individual institutions.
3. **Capstone evaluation literature** confirms that (a) evaluation subjectivity and inter-rater variance are acknowledged, unresolved problems even with rubrics in place, and (b) rubric weighting is commonly *parameterized* by project context (e.g., product-focused versus process-focused projects), providing direct precedent for project-type-dependent evaluation.
4. **Code quality assessment models** (Maintainability Index, SQALE, cyclomatic complexity, learned readability metrics) provide computable proxies for several ISO/IEC 25010 sub-characteristics, but these proxies correlate with — rather than perfectly equal — human judgment.
5. **Existing automatic evaluation systems** (GitHub Classroom, CodeGrade, Gradescope, HackerRank, CodeSignal, SonarQube) demonstrate that automated test execution and static analysis are mature and reliable, but none of the reviewed systems attempt fully automated holistic project-quality judgment.
6. **AI/LLM-based evaluation research** demonstrates that LLM grading approaches human-level agreement **only when rubric-grounded and reasoning-prompted**, and documents specific, named failure modes (systematic bias, specification-verification failure, unresolved temporal stability across model versions) that must be treated as active risks, not resolved problems.
7. **Hybrid human-AI evaluation research** identifies the combination of deterministic checks, rubric-grounded AI judgment, and human calibration as the most defensible pattern currently supported by evidence — and notes this pattern is more common in industry practice than in academic literature to date.

This pattern — decompose into standards-grounded criteria, automate what is objectively measurable, apply AI only within rubric-grounded scope, and retain human review for the residual — is the direct basis for the Evaluation Philosophy in §8.

---

## 7. International Standards — Contribution to QPES

### 7.1 ISO/IEC 25010 (SQuaRE Product Quality Model)
**Contribution:** Supplies the reference taxonomy of software product quality characteristics (Functional Suitability, Performance Efficiency, Compatibility, Interaction Capability, Reliability, Security, Maintainability, Flexibility, and — since the 2023 revision — Safety), and, through its Maintainability sub-characteristics (Modularity, Reusability, Analysability, Modifiability, Testability), already formally establishes several of the code-quality dimensions QOYN must evaluate. QPES adopts ISO/IEC 25010 as the **primary vocabulary** against which QOYN's evaluation domains (§11) are mapped, so that QOYN's terminology remains externally defensible rather than internally invented.

### 7.2 ISO/IEC 5055 (Automated Source Code Quality Measures)
**Contribution:** Establishes that Reliability, Performance Efficiency, Security, and Maintainability *can* be measured directly from static source-code structure, via automated tooling, without requiring runtime observation for every measure. This is the standard most directly relevant to QOYN's automated Evidence Collection layer (§9), because it is explicitly designed for automated, not manual, application, and its weaknesses catalogue maps to the internationally recognized CWE repository, giving QOYN's objective findings external legitimacy rather than internally defined severity judgments.

### 7.3 ABET Computing Accreditation Commission Criteria
**Contribution:** Supplies a professionally and legally recognized outcome taxonomy (Student Outcomes 1–5: problem analysis and solution identification; design, implementation, and evaluation of a computing-based solution; effective communication; professional/ethical responsibility; teamwork) that institutions already use as the basis for capstone assessment. QPES uses this taxonomy to justify **why** evaluation domains beyond pure code quality (communication, professional process, teamwork) must exist in the evaluation system at all — omitting them would make QOYN's evaluation narrower than the accreditation standard against which academic capstone work is already judged.

### 7.4 ACM/IEEE-CS Computing Curricula (CC2020)
**Contribution:** Confirms that computing education has moved toward **competency-based** assessment — knowledge, skill, and disposition demonstrated *in context* — rather than pure knowledge recall. This supports QOYN's project-based (as opposed to purely knowledge-test-based) evaluation approach as consistent with the field's own pedagogical direction, though CC2020 itself does not define assessment mechanics.

### 7.5 Capstone Evaluation Literature
**Contribution:** Provides the empirical precedent that (a) rubric-based capstone evaluation is standard academic practice, (b) rubric weighting is legitimately varied by project context without abandoning rigor, and (c) subjectivity/inter-rater variance is a documented, unresolved limitation even in purely human-graded capstone evaluation. Point (c) is directly used in §16 to prevent QOYN from claiming a standard of objectivity that the academic literature itself does not claim to have achieved.

### 7.6 LLM Evaluation Research
**Contribution:** Establishes the empirical boundary conditions under which AI-assisted assessment is and is not reliable: rubric-grounded and reasoning-prompted LLM grading shows strong agreement with human graders in controlled studies, while free-form/ungrounded LLM scoring, and scoring in domains affected by documented LLM biases or specification-verification failure modes, does not. This research is the direct justification for the central prohibition in §8: **AI must never generate an unconstrained holistic score.**

---

## 8. Evaluation Philosophy

The following principles are binding on any conforming implementation. Each is stated with its justification; where a principle is a QOYN-specific operationalization of a broader literature finding rather than a literal requirement of a cited source, it is labeled accordingly.

**8.1 — AI never invents scores.**
An AI system participating in evaluation may only produce judgments scoped to an explicit, pre-defined criterion, using evidence made available to it. It may never be asked to produce a single, unscoped, holistic project score.
*Justification:* the LLM evaluation research reviewed in §6/§7.6 consistently reports that rubric-grounded, reasoning-prompted LLM judgments align with human grading, while free-form scoring is comparatively unreliable and is not the configuration validated in any reviewed study. The specific prohibition against holistic scoring, as a hard rule rather than a soft preference, is a **QOYN Design Decision**, adopted because the literature does not validate the free-form alternative at all — there is no evidence basis on which to permit it.

**8.2 — Every score must be evidence-based.**
No evaluation outcome — objective, AI-assisted, or human — may be recorded without a reference to the specific evidence that supports it.
*Justification:* ISO/IEC 5055 defines quality measurement as derived from countable, structural evidence rather than impression; the AI-grading literature identifies rubric/evidence grounding as the distinguishing factor between reliable and unreliable LLM judgments. Extending this evidentiary requirement to *human* review as well (not only AI) is a **QOYN Design Decision**: no standard reviewed mandates that human reviewers cite evidence, but doing so is consistent with the traceability requirement in §13 and closes a gap the literature does not itself address.

**8.3 — Objective metrics are preferred whenever possible.**
Where a criterion can be resolved through deterministic measurement (§12), it must be, in preference to AI or human judgment.
*Justification:* this directly reflects the three-way split (objective / AI-tractable / human-required) that recurred across every literature category reviewed (§6). Preferring the objective category first minimizes the surface area exposed to AI bias risk (§16) and human inter-rater variance (§7.5), both of which are documented limitations of the alternatives.

**8.4 — Human review remains necessary in specific, defined situations.**
Human Judgment Review is retained for: (a) criteria the classification methodology (§12) designates as Human Judgment by nature (e.g., communication quality, teamwork, ethical/professional judgment, per ABET Outcomes 3–5); (b) any AI-Assisted judgment whose declared Confidence falls below a defined threshold; and (c) any submission failing a Gate Criterion in an ambiguous manner.
*Justification:* the capstone literature (§7.5) and ABET's own outcome set (§7.3) identify domains — communication, professional responsibility, teamwork — for which no reviewed automated system or research study claims reliable automation. The confidence-threshold escalation mechanism specifically is drawn from the hybrid human-AI evaluation research pattern identified in §6 as the field's best-supported practice.

**8.5 — Evaluation must be reproducible and traceable.**
A given submission, evaluated against a given rubric version, must produce an outcome whose derivation can be reconstructed after the fact.
*Justification:* this is a **QOYN Design Decision**. It is not a literal requirement of any single cited standard, but it is consistent with the general expectation of measurement traceability implicit in ISO/IEC 5055's evidence-based structural measurement approach, and it is necessary to satisfy the calibration requirement in §14, which cannot function without a stable, reconstructable record of past outcomes.

**8.6 — Evaluation must accommodate project-type variation without redesign.**
The evaluation philosophy, architecture, and lifecycle defined in this document must apply uniformly across project types; only domain *emphasis* (not the framework itself) may vary by type.
*Justification:* the capstone literature's parameterized-rubric precedent (§7.5) directly supports allowing evaluation configuration to vary by context. That this variation should be confined to configuration (rubric content, defined outside this document per §4.2) rather than requiring changes to the architecture or lifecycle themselves is a **QOYN Design Decision**, grounded in the general software-engineering open/closed principle rather than any of the specific sources cited in §18.

---

## 9. Evaluation Architecture (Conceptual)

This section describes the evaluation system as a set of conceptual responsibilities and their relationships. It intentionally does not name technologies, services, endpoints, or storage mechanisms; those belong to subordinate implementation specifications (§4.2).

The evaluation system is organized into seven conceptual layers:

1. **Submission Intake** — the point at which a student-provided project artifact and its declared Project Type enter the evaluation system. Responsible for confirming the submission is complete enough to proceed, not for judging its quality.

2. **Evidence Collection** — the layer responsible for deterministic, automated extraction of factual observations about the submission (structural analysis, runtime verification, documentation-presence checks, and any other type-appropriate technique). This layer produces Evidence (§5) only; it does not itself render judgments. *This responsibility is directly grounded in ISO/IEC 5055's automated structural measurement approach (§7.2).*

3. **Gate Validation** — a deterministic checkpoint that evaluates a small set of Gate Criteria (§5) using the Evidence collected above. Failure at this layer indicates the submission does not meet the minimum threshold of validity required for further evaluation to be meaningful (e.g., it does not run, or is fundamentally incompatible with its declared Project Type). This layer exists to prevent AI-Assisted or Human Judgment layers from being asked to evaluate a non-functional artifact — consistent with Principle 8.3 (preferring deterministic resolution wherever possible).

4. **Domain Assessment** — the layer in which each applicable Evaluation Domain (§11) is assessed, using whichever combination of Objective, AI-Assisted, or Human Judgment methods the classification methodology (§12) assigns to its constituent criteria. AI-Assisted judgments within this layer operate strictly within rubric-defined scope, per Principle 8.1.

5. **Aggregation** — the layer responsible for deterministically combining Domain Assessment outcomes into an overall evaluation result. Per Principle 8.1, this layer is deterministic by requirement; it does not itself involve AI or human judgment, only the combination of already-produced, evidence-grounded sub-outcomes. The specific combination method is a rubric/scoring-formula concern and is therefore out of scope for this document (§4.2).

6. **Confidence-Based Escalation** — a control layer, active throughout Domain Assessment and Aggregation, that monitors declared Confidence values and triggers Human Judgment Review when a defined threshold is not met, per Principle 8.4. The specific threshold value is a rubric/configuration concern, out of scope here.

7. **Reporting** — the layer responsible for producing the final, traceable evaluation record, referencing the Evidence, rubric version, and classification pathway (Objective/AI-Assisted/Human) that produced each component of the outcome, per Principle 8.5 and §13.

These layers are described here as **responsibilities**, not as a fixed sequence of software modules; their sequencing is defined separately in the Evaluation Lifecycle (§10). Their composition into concrete services, and any reuse of existing QOYN platform components, is a matter for subordinate implementation specifications and is explicitly out of scope for this document.

---

## 10. Evaluation Lifecycle

The lifecycle describes the ordered process a submission undergoes, independent of implementation.

1. **Submission** — a student provides a project artifact and declares its Project Type. The lifecycle does not begin until intake is confirmed complete.
2. **Intake Validation** — the system confirms the submission is structurally receivable (e.g., readable, non-empty, of a declared type the system recognizes). This step does not judge quality.
3. **Evidence Collection** — deterministic, automated techniques appropriate to the declared Project Type extract factual Evidence from the submission (§9.2).
4. **Gate Validation** — Gate Criteria are evaluated against the collected Evidence (§9.3). If a Gate Criterion fails, the lifecycle proceeds directly to Reporting with a Verdict reflecting the gate failure; Domain Assessment is not performed on evidence that cannot support a meaningful judgment, consistent with Principle 8.3.
5. **Domain Assessment** — for submissions that pass all Gate Criteria, each applicable Evaluation Domain (§11) is assessed via the classification methodology of §12: Objective criteria are measured directly from Evidence; AI-Assisted criteria are judged by an AI system operating strictly within rubric-defined scope and citing Evidence (Principle 8.1–8.2); Human Judgment criteria are routed to a qualified reviewer.
6. **Confidence Evaluation** — declared Confidence values from AI-Assisted judgments are checked against a defined threshold (§9.6). Judgments below threshold are escalated to Human Judgment Review before the lifecycle proceeds, per Principle 8.4.
7. **Aggregation** — Domain Assessment outcomes (now including any human-reviewed corrections) are deterministically combined into an overall evaluation outcome, per §9.5.
8. **Report Generation** — a final, traceable evaluation record is produced, referencing the Evidence, rubric version, and classification pathway for every component of the outcome, per Principle 8.5 and §13.
9. **Calibration Feedback (ongoing, out-of-band)** — evaluation outcomes are made available, in aggregate and over time, for comparison against human expert judgment as part of the Reliability & Fairness process (§14). This step does not occur per-submission; it is a continuous platform-level process.

---

## 11. Evaluation Domains

The following domains are established as the standards-grounded areas of evaluation. **No weights are assigned in this document**; weighting is rubric content and is explicitly out of scope (§4.2). Domain *emphasis* — which domains matter most for a given Project Type — is expected to vary (per Principle 8.6), but the set of domains recognized by QPES does not vary; a domain simply may be de-emphasized or, where genuinely inapplicable, excluded for a given Project Type, at the rubric level.

| Domain | Grounding | Description |
|---|---|---|
| **Functional Correctness** | ABET Outcome 2; ISO/IEC 25010 Functional Suitability | Whether the submission implements its stated requirements and operates as intended. |
| **Reliability** | ISO/IEC 25010 Reliability; ISO/IEC 5055 | Absence of defects/weaknesses that would cause incorrect or unstable behavior under normal and edge-case conditions. |
| **Security** | ISO/IEC 25010 Security; ISO/IEC 5055 (CWE-mapped weaknesses) | Absence of identifiable security weaknesses in the submission's structure or behavior. |
| **Performance Efficiency** | ISO/IEC 25010 Performance Efficiency; ISO/IEC 5055 | Resource/time behavior of the submission under execution, where executable verification is feasible for the Project Type. |
| **Maintainability** | ISO/IEC 25010 Maintainability (Modularity, Analysability, Modifiability); Maintainability Index literature; SQALE | The structural ease with which the submission could be understood and modified by someone other than its author. |
| **Testability** | ISO/IEC 25010 Testability; ISO/IEC/IEEE 29119 | The extent to which the submission includes and supports verification through testing. |
| **Reusability** | ISO/IEC 25010 Reusability | The extent to which submission components exhibit structural characteristics (e.g., low coupling) associated with reuse potential. |
| **Readability** | Buse & Weimer readability research (§7 lit. review) | The extent to which the submission's code is comprehensible, as approximated by validated automated proxies and/or human judgment. |
| **Documentation** | ISO/IEC/IEEE 15289; ISO/IEC 26515 | Completeness and clarity of the submission's accompanying documentation relative to recognized life-cycle documentation content expectations. |
| **Professional Communication** | ABET Outcome 3 | The clarity and professionalism with which the submission and any accompanying explanation are communicated. |
| **Professional & Ethical Responsibility** | ABET Outcome 4 | Evidence of legally and ethically sound practice within the submission (e.g., licensing, data handling, academic integrity). |
| **Teamwork & Process** | ABET Outcome 5; capstone literature (process-weighted rubrics) | For team-based submissions, evidence of effective collaborative process, where such evidence is available to the evaluation system. |
| **Innovation / Design Quality** | Capstone literature; IEEE competition judging criteria (§7 lit. review, informational only) | The originality and appropriateness of the submission's design approach to the problem it addresses. |

Note on the last domain: the literature review (§6, §7.6) identifies creativity/originality/design-quality judgment as the category with the **least support for automated evaluation** across all sources reviewed, including IEEE competition judging (which relies on human panels for exactly this criterion). Its inclusion as a recognized domain, together with its classification implications, is addressed in §12.

---

## 12. Objective vs. AI vs. Human Evaluation

Every criterion within every domain (§11) must be classified into exactly one of the following three categories before it may be included in any rubric. This classification methodology, and its underlying reasoning, is binding; specific per-project-type criteria classifications are rubric content and out of scope here (§4.2), but the *method* by which any future criterion must be classified is defined below.

### 12.1 Objective
**Definition:** the criterion is resolvable through deterministic, repeatable measurement, without interpretive judgment; the same submission yields the same result regardless of who or what performs the measurement.
**Applies to:** structural/static findings (e.g., presence of a security weakness pattern, a computed complexity value, a test-execution pass/fail outcome, presence of a required documentation section).
**Reasoning:** directly supported by ISO/IEC 5055's demonstration that reliability, performance, security, and maintainability weaknesses can be derived from source structure via automated tooling, and by the maturity of static-analysis/test-execution tooling documented across the reviewed automatic evaluation systems (§6).

### 12.2 AI-Assisted
**Definition:** the criterion requires interpretive judgment beyond deterministic measurement, but that judgment can be reliably scoped and grounded — an AI system, given the relevant Evidence and a rubric-defined criterion description, can produce a justified judgment whose reliability has been validated (in the reviewed literature, or subsequently through QOYN's own calibration process, §14) against human judgment.
**Applies to:** e.g., whether collected evidence indicates a submission's design is *reasonably* modular (interpretive, but evidence-groundable), whether documentation content is *clear*, not merely *present*.
**Reasoning:** directly supported by the LLM evaluation research finding that rubric-grounded, reasoning-prompted LLM judgment aligns closely with human grading (§6, §7.6). This category explicitly **excludes** criteria affected by the documented bias and specification-verification failure modes identified in that same research, until such time as calibration evidence (§14) demonstrates otherwise for a specific criterion.

### 12.3 Human Judgment
**Definition:** the criterion requires judgment for which no reviewed source — standard, automated system, or AI research study — demonstrates reliable automation, or for which the consequence of an incorrect automated judgment is not acceptable given current validation evidence.
**Applies to:** Professional Communication and Teamwork & Process (per ABET Outcomes 3 and 5, for which no reviewed source claims automation), Innovation/Design Quality (per §11's note on the absence of automated-evaluation support for this domain in the literature), Professional & Ethical Responsibility (per ABET Outcome 4, involving contextual ethical judgment), and any AI-Assisted judgment that falls below the Confidence threshold defined in §9.6/§10.
**Reasoning:** every reviewed IEEE competition relies on human panels specifically for creativity/originality judgment (§7 lit. review); ABET itself does not define automatable measures for Outcomes 3–5; and the capstone literature's own documented, unresolved subjectivity in *human* evaluation of these dimensions (§7.5) indicates they are inherently harder to formalize, which is a prerequisite for reliable automation of any kind.

### 12.4 Classification Table (Domain-Level)

| Domain | Typical classification | Basis |
|---|---|---|
| Functional Correctness | Objective (core requirement checks) + AI-Assisted (nuanced requirement interpretation) | ABET Outcome 2; ISO 25010 |
| Reliability | Objective | ISO/IEC 5055 |
| Security | Objective (pattern detection) + AI-Assisted (contextual severity) | ISO/IEC 5055 |
| Performance Efficiency | Objective (where executable) | ISO/IEC 5055 |
| Maintainability | Objective (metrics) + AI-Assisted (interpretive design judgment) | ISO 25010; Maintainability Index literature |
| Testability | Objective (coverage) + AI-Assisted (test design adequacy) | ISO 25010; ISO/IEC/IEEE 29119 |
| Reusability | Objective (coupling proxies) + AI-Assisted | ISO 25010 |
| Readability | AI-Assisted (validated proxy) | Buse & Weimer research |
| Documentation | Objective (presence) + AI-Assisted (clarity) | ISO/IEC/IEEE 15289 |
| Professional Communication | Human Judgment | ABET Outcome 3 |
| Professional & Ethical Responsibility | Human Judgment | ABET Outcome 4 |
| Teamwork & Process | Human Judgment | ABET Outcome 5; capstone literature |
| Innovation / Design Quality | Human Judgment | Capstone literature; IEEE competition practice |

This table indicates the classification *tendency* per domain; individual criteria within a domain may classify differently (e.g., "does a README file exist" is Objective even within the otherwise AI-Assisted/Human Documentation domain). Precise per-criterion classification is rubric content and out of scope here.

---

## 13. Evidence-Based Evaluation

Per Principle 8.2, no evaluation outcome may exist without a documented evidentiary basis. This requirement applies uniformly across all three classification categories of §12:

- **Objective outcomes** must reference the specific deterministic measurement that produced them (e.g., a named static-analysis finding, a specific test result).
- **AI-Assisted outcomes** must reference the specific Evidence items the AI system was given and cite in its judgment, and must include a declared Confidence value. An AI-Assisted judgment produced without a citable evidentiary basis is, by definition, not conformant with this standard (Principle 8.1's prohibition on invented scores).
- **Human Judgment outcomes** must likewise reference the specific artifact(s) the reviewer examined in reaching their judgment. This extension of evidentiary discipline to human review is a **QOYN Design Decision** (§8.2), adopted to prevent the evidentiary rigor required of AI from becoming a double standard not also applied to human reviewers.

This requirement directly serves the reproducibility principle (8.5) and the fairness/reliability requirements of §14: an evaluation outcome that cannot be traced to evidence cannot subsequently be audited, calibrated, or defended if disputed.

---

## 14. Reliability & Fairness

QPES does not claim to eliminate bias or subjectivity; the literature reviewed under this standard (§6, §7.5, §7.6) establishes that **no reviewed system, standard, or research study achieves this**, including purely human-graded capstone evaluation. QPES instead defines a set of mitigations consistent with what the literature identifies as best-supported practice:

1. **Rubric grounding of all AI-Assisted judgment** (Principle 8.1) — directly mitigates the documented tendency of ungrounded/free-form LLM judgment to be less reliable, and reduces (without eliminating) exposure to the systematic biases identified in LLM code-judge research (§6).
2. **Preference for Objective resolution** (Principle 8.3) — minimizes the proportion of the evaluation surface exposed to either AI bias or human inter-rater variance, by resolving as much as possible through deterministic measurement.
3. **Confidence-based escalation** (§9.6, §10) — ensures that AI-Assisted judgments the AI system itself is uncertain about are not treated as final, consistent with the hybrid human-AI evaluation pattern identified as best-supported practice in §6.
4. **Evidence citation requirements** (§13) — make every outcome auditable, allowing bias or error, once suspected, to be traced to its specific evidentiary basis rather than remaining an unverifiable black-box judgment.
5. **Rubric versioning and reproducibility** (Principle 8.5) — ensures that if a rubric is later found to produce biased or unreliable outcomes for a given criterion, past evaluations remain interpretable under the rubric version that was actually in force, rather than being silently reinterpreted.
6. **Calibration** (§5, ongoing per §10.9) — requires periodic comparison of AI-Assisted and Objective outcomes against Human Judgment outcomes, consistent with the general evaluation-tooling guidance identified in §6 that production LLM-judge systems require continuous calibration against human experts to remain trustworthy. QPES does not itself define the calibration cadence or statistical method; this is left to subordinate specifications, but the *requirement* that calibration occur is binding.
7. **Project-type-aware domain emphasis, not one-size-fits-all rubrics** (Principle 8.6) — mitigates the specific fairness risk, documented in capstone literature (§7.5), of applying an evaluation configuration poorly suited to a given project's context.

These mitigations reduce, but the literature gives no basis to claim they eliminate, the risk of biased or inconsistent evaluation outcomes. This limitation is restated explicitly in §16.

---

## 15. Extensibility

QPES is designed so that new Project Types, and if necessary new Domains, can be introduced **without modifying the principles (§8), architecture (§9), lifecycle (§10), or classification methodology (§12) defined in this document.**

- **Adding a new Project Type** requires only defining, at the rubric level (out of scope here), which Evaluation Domains apply and with what emphasis, and defining any Project-Type-specific Evidence Collection techniques needed to populate those domains with Evidence. It does not require redefining what a Domain is, how classification into Objective/AI-Assisted/Human Judgment is performed, or how the Lifecycle proceeds.
- **Adding a new Domain** (should one be identified as missing) requires grounding it in a recognized standard or literature source, per the requirement stated throughout this document that no domain exists without such grounding, and classifying its constituent criteria per §12.

This extensibility model is a **QOYN Design Decision**, grounded in the general software-engineering open/closed principle (not itself one of the specific external standards cited in §18) and directly supported by the capstone literature's precedent for parameterized, context-dependent rubric weighting (§7.5) — which demonstrates that varying evaluation *configuration* by project context, without varying evaluation *methodology*, is an established, defensible practice in comparable academic evaluation systems.

---

## 16. Risks and Limitations

This section states limitations honestly, consistent with the instruction that assumptions not be presented as facts.

1. **AI-Assisted judgment is conditionally, not unconditionally, reliable.** The supporting research (§6, §7.6) validates rubric-grounded, reasoning-prompted LLM grading in the specific studies reviewed; it does not establish that this reliability holds universally across all criteria, all project types, or all future model versions.
2. **Documented LLM biases and specification-verification failure modes are active risks**, not solved problems. The confidence-escalation mechanism (§9.6) mitigates but does not eliminate exposure to these failure modes, since a biased judgment can, in principle, still be produced with high declared confidence.
3. **Temporal stability of AI-Assisted judgment across model versions is an open research question**, explicitly flagged as such in the reviewed literature (§6). QPES's calibration requirement (§14) is the mechanism for detecting drift, but does not prevent it from occurring between calibration cycles.
4. **Automated proxies for subjective qualities (e.g., readability) are proxies, not ground truth.** The best-validated automated readability metric reviewed in the literature reports correlation with human judgment, not equivalence to it (§7 lit. review, Buse & Weimer). The same caveat applies to any future automated proxy for a fundamentally human-perceptual quality.
5. **Full objectivity is not achievable even in the human-only baseline.** The capstone literature itself documents unresolved subjectivity and inter-rater variance in purely human-graded capstone evaluation (§7.5). QPES's mitigations (§14) aim to be no worse than, and ideally better than, this baseline — not to achieve a standard of perfect objectivity that the baseline itself does not achieve.
6. **No reviewed standard provides a ready-made numeric aggregation formula.** ISO/IEC 25010, ABET, and ACM/IEEE CC2020 are explicitly non-prescriptive about scoring mechanics (§6, §7). Any aggregation formula QOYN eventually adopts (deferred to subordinate specifications, §4.2) will necessarily be a QOYN Design Decision informed by, but not directly derived from, these standards — meaning traceability to external standards has an inherent ceiling: standards define *categories and evidentiary approach*, not *exact numeric weighting*.
7. **Evidence Collection depth is inherently project-type-dependent.** Some Project Types (e.g., those requiring specialized build/runtime environments) may not support Evidence Collection techniques as thoroughly validated as those available for well-tooled types; this is a practical constraint on Principle 8.3's preference for Objective resolution, not a defect in the principle itself.
8. **Human Judgment Review does not scale linearly.** As adoption grows, the volume of Human Judgment Review and confidence-escalated cases may become a practical bottleneck; this standard does not define capacity-management mechanisms, which are an operational, not evaluative, concern.
9. **Rubric authorship is itself a human judgment activity.** Even where individual criteria are classified as Objective or AI-Assisted, the initial decision of *which* criteria to include, and how to structure a rubric, is made by human rubric authors. This means human judgment is present in the system even where it is not the classification of any single criterion — a limitation on the claim of "objectivity" that must be acknowledged rather than obscured.

---

## 17. Future Roadmap (High-Level)

1. **Phased introduction by Project Type**, beginning with the type(s) for which Evidence Collection and AI-Assisted judgment are best supported by existing tooling and literature, consistent with the extensibility model (§15) and the risk noted in §16.7.
2. **Structured calibration studies**, comparing AI-Assisted and Objective outcomes against Human Judgment outcomes on real (not synthetic) submissions, before expanding AI-Assisted classification (§12.2) to additional criteria.
3. **Periodic bias and fairness auditing**, informed by the documented LLM bias/failure-mode research (§16.2), as an ongoing rather than one-time activity.
4. **Cautious evaluation of any future calibrated statistical/ML aggregation layer**, only once sufficient real, independently-labeled evaluation-outcome data exists. This roadmap item is informed by a finding from QOYN's own prior architecture analysis (not an external standard): the platform's existing readiness-scoring model was found to have been trained substantially on synthetic data generated by its own fallback formula rather than independent ground truth, which the analysis identified as a methodological weakness. Any future QPES aggregation model must avoid repeating this pattern.
5. **Expansion of the Domain set** (§11), if and only if a new domain can be grounded in a recognized standard or research source, per the requirement maintained throughout this document.

This roadmap is directional; specific timelines, resourcing, and technical approach are outside the scope of a foundational standards document.

---

## 18. References

**International Standards**
- ISO/IEC 25010:2023 — Systems and software Quality Requirements and Evaluation (SQuaRE) — Product quality model. https://www.iso.org/standard/78176.html
- ISO/IEC 25010:2011 — Systems and software Quality Requirements and Evaluation (SQuaRE) — System and software quality models. https://www.iso.org/standard/35733.html
- ISO/IEC 9126 (historical). https://en.wikipedia.org/wiki/ISO/IEC_9126
- ISO/IEC 5055:2021 — Automated source code quality measures. https://www.iso.org/standard/80623.html ; https://www.it-cisq.org/standards/code-quality-standards/
- ISO/IEC/IEEE 29119-1:2022 — Software testing, general concepts. https://www.iso.org/obp/ui/es/#!iso:std:81291:en
- ISO/IEC/IEEE 15289 — Content of life-cycle information items (documentation). https://www.iso.org/standard/66422.html
- ISO/IEC 26515 — Developing user documentation in an agile environment. https://standards.ieee.org/ieee/26512/5160/

**Education / Accreditation Standards**
- ACM/IEEE-CS, Computing Curricula 2020 (CC2020). https://www.acm.org/binaries/content/assets/education/curricula-recommendations/cc2020.pdf
- ABET Computing Accreditation Commission, Criteria for Accrediting Computing Programs, 2025–2026. https://www.abet.org/accreditation/accreditation-criteria/criteria-for-accrediting-computing-programs-2025-2026/
- ABET CAC Criteria 2024–2025 (PDF). https://www.abet.org/wp-content/uploads/2023/05/2024-2025_CAC_Criteria.pdf

**Capstone Evaluation Literature**
- "Quality Scale for Rubric Based Evaluation in Capstone Project of Computer Science," Computing Conference 2018. https://link.springer.com/chapter/10.1007/978-3-030-01177-2_16
- "Improving the Assessment of Capstone Projects in the Bachelor's Degree in Computer Engineering," ACM Transactions on Computing Education. https://dl.acm.org/doi/10.1145/3722230
- "Outcome based education performance evaluation of capstone project using assessment rubrics and matrix," IEEE. https://ieeexplore.ieee.org/document/6756295/
- "Effective Assessment of Computer Science Capstone Projects and Student Outcomes," International Journal of Engineering Pedagogy. https://online-journals.org/index.php/i-jep/article/view/11855
- IEEE CASS Student Design Competition rules. https://ieee-cas.org/2022-2023-cass-student-design-competition-official-rules
- IEEE AP-S Student Design Contest. https://2023.apsursi.org/sdc.php

**Code Quality Assessment Models**
- CISQ / SQALE Method. https://technicaldebtcost.com/sqale-method-cost ; https://edana.ch/en/2026/03/02/sqale-measuring-technical-debt-as-a-financial-liability/
- Maintainability Index / cyclomatic complexity overview. https://www.future-processing.com/blog/code-quality-metrics-that-you-should-measure/
- Buse, R.P.L. & Weimer, W., "A Metric for Software Readability," ISSTA 2008. https://web.eecs.umich.edu/~weimerw/p/weimer-issta2008-readability.pdf
- Buse & Weimer, TSE 2010 (preprint). https://web.eecs.umich.edu/~weimerw/p/weimer-tse2010-readability-preprint.pdf
- "Reassessing Java Code Readability Models with a Human-Centered Approach," 2024. https://arxiv.org/pdf/2401.14936

**Existing Automatic Evaluation Systems**
- CodeGrade vs. Gradescope comparison. https://www.codegrade.com/comparisons/gradescope
- GitHub Classroom status/limitations. https://www.codegrade.com/blog/whats-happening-with-github-classroom-in-2026
- HackerRank AI-powered technical screening. https://www.hackerrank.com/writing/best-ai-powered-technical-screening-tools-2025-feature-comparison
- CodeSignal General Coding Assessment. https://codesignal.com/technical-assessments/
- SonarQube Quality Gates documentation. https://docs.sonarsource.com/sonarqube-server/user-guide/quality-gates
- SonarQube metric definitions. https://docs.sonarsource.com/sonarqube-server/user-guide/code-metrics/metrics-definition

**AI-Based / LLM Evaluation Research**
- "A comparative analytical study of LLM-based automated grading in programming education," ScienceDirect. https://www.sciencedirect.com/science/article/pii/S2590291126007096
- "A systematic comparison of Large Language Models for automated assignment assessment in programming education," ScienceDirect / arXiv. https://arxiv.org/pdf/2509.26483
- "Large Language Models for Student Code Evaluation: Insights and Accuracy," SciTePress. https://www.scitepress.org/Papers/2025/132875/132875.pdf
- "Evaluating LLMs for Automated Scoring in Formative Assessments." https://doi.org/10.3390/app15052787
- SIGCSE TS 2025, "Evaluating Language Models for Generating and Judging Programming Feedback." https://sigcse2025.sigcse.org/details/sigcse-ts-2025-Papers/7/Evaluating-Language-Models-for-Generating-and-Judging-Programming-Feedback
- SIGCSE TS 2025, "Design and Evaluation of an AI-Assisted Grading Tool for Introductory Programming Assignments." https://sigcse2025.sigcse.org/details/sigcse-ts-2025-Papers/159/Design-and-Evaluation-of-an-AI-Assisted-Grading-Tool-for-Introductory-Programming-Ass
- "Don't Judge Code by Its Cover: Exploring Biases in LLM Judges for Code Evaluation," arXiv 2025. https://arxiv.org/pdf/2505.16222
- "Uncovering Systematic Failures of LLMs in Verifying Code Against Natural Language Specifications," arXiv 2025. https://arxiv.org/pdf/2508.12358
- "A dataset of human and AI-generated rubric evaluations for formative programming assessment," Scientific Data (Nature), 2026. https://www.nature.com/articles/s41597-026-07397-8
- "Rubric-Based Evaluations & LLM-as-a-Judge — Methodologies, Biases, and Empirical Validation." https://medium.com/@adnanmasood/rubric-based-evals-llm-as-a-judge-methodologies-and-empirical-validation-in-domain-context-71936b989e80
- "LLM-as-a-judge: a complete guide to using LLMs for evaluations," Evidently AI. https://www.evidentlyai.com/llm-guide/llm-as-a-judge

**Internal Source**
- QOYN Platform Architecture Report (prior work product within this engagement) — referenced in §17 solely regarding the finding that the platform's existing readiness-scoring model was trained substantially on self-referential synthetic data; not an external standard.

---

*End of QOYN Project Evaluation Standard (QPES) v1.0. This document defines the foundation only. No API, database, rubric content, or scoring formula is authorized for implementation under this version; such elements require subordinate specifications conforming to the principles established herein.*
