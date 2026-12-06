# QOYN Rubric Specification (QRS) v1.0

**Document Type:** Technical Specification (Subordinate to QPES)
**Status:** Draft for Review
**Author Role:** Lead Software Architect, QOYN Platform
**Conforms to:** QOYN Project Evaluation Standard (QPES) v1.0
**Applicability:** All current and future QOYN components involved in project evaluation, for the project types enumerated in Chapter 1

> **Note on scope of this version:** QRS v1.0 is issued as a subordinate specification under QPES v1.0, per QPES §4.2 and §15 (Extensibility). This version defines **only** the set of officially supported project types (Chapter 1) and the standards-grounded evaluation domains applicable across those project types (Chapter 2). It does **not** define scoring weights, point allocations, rubric criteria, aggregation formulas, APIs, data-interchange formats, or any implementation detail. It does not rank domains by importance. Subsequent versions or chapters, if authorized, will address rubric criteria and other subordinate content within the boundaries QPES reserves for such specifications.

---

## 0. Foundation and Relationship to QPES

This document is built exclusively on three source documents:

1. **QPES v1.0** (`docs/standards/QPES_v1.0.md`) — the binding foundational standard establishing QOYN's evaluation principles, architecture, lifecycle, domain model, and Objective/AI-Assisted/Human Judgment classification methodology. QRS conforms to QPES and does not restate or override any QPES principle; where QRS extends QPES's domain model (§11), it does so under the extensibility mechanism QPES itself defines (§15), which requires that any new domain be grounded in a recognized standard or literature source.
2. **Project Evaluation Rubric Research** (`Project_Evaluation_Rubric_Research.md`) — the literature review of existing, published evaluation frameworks across nine project-type categories, examined against university capstone rubrics, IEEE competition judging criteria, ACM/IEEE curricular recommendations, ABET accreditation outcomes, ISO/IEC quality standards, and industrial practice.
3. **Project Evaluation Rubric Research Review** (`Project_Evaluation_Rubric_Research_Review.md`) — the independent peer review of the above literature review, which identified specific factual, citation, and internal-consistency issues.

Where the peer review identified a specific issue with a claim in the literature review (for example, an internal contradiction regarding ABET program-criteria uniqueness, or claims flagged as unverified or requiring lower-confidence treatment), this document adopts the peer review's corrected or qualified reading rather than the original unqualified claim. Such adoptions are noted inline where relevant.

Consistent with the instructions governing this document, QRS v1.0 does not introduce scoring weights, point allocations, rubric criteria, API designs, data-interchange formats, implementation detail, or any evaluation criterion not traceable to one of the three source documents above.

---

# Chapter 1 – Supported Project Types

This chapter identifies the project categories officially supported by QOYN for evaluation purposes. All nine categories examined in the literature review are included: each was found, to varying degrees, to have real, citable evaluation precedent (university, competition, accreditation, standards-body, or industrial), even where that precedent is thin or partially absent for a given category. Categories with weaker standardization (for example, Desktop Applications and Game Development) are retained as officially supported, consistent with QPES's extensibility principle (§8.6, §15) that the evaluation framework itself does not require redesign per project type — only domain emphasis, a rubric-level concern, varies. Where the literature review found a category's standards ecosystem to be thin or absent in a specific respect, this is stated as a finding, not treated as grounds for exclusion.

Per QPES §17.1, official support for evaluation purposes does not imply simultaneous operational rollout; QPES's roadmap already anticipates phased introduction by project type. This chapter defines the full supported set; sequencing is outside the scope of this document.

---

## 1.1 Web Applications

**Description**
Browser-delivered, client-server software applications. Among the nine categories, this is one of three "general application" categories (alongside Mobile and Desktop Applications) for which no dedicated IEEE competition judging web-application deliverables was found in the literature review; evaluation precedent instead derives principally from university capstone marking criteria and web-standards bodies.

**Typical technologies**
Markup and styling technologies (HTML, CSS), client-server web architectures, and browser-rendered front-ends subject to cross-browser compatibility and accessibility conformance, per the industrial standards discussed below (Research §2.6).

**Expected deliverables**
A working, deployable web application; an accompanying report addressing project complexity and design rationale; a presentation of the completed work — consistent with ACM SE2014's general capstone-characteristics guidance (working software as end deliverable) and with university marking criteria requiring report and presentation components (Research §1.2, §2.1, §2.3).

**Applicable international standards**
- ISO/IEC 25010 (SQuaRE) — Compatibility and Interaction Capability characteristics map onto cross-browser testing and accessibility; Security maps onto web-application security concerns; Performance Efficiency maps onto page-load/responsiveness measurement (Research §2.5).
- W3C Markup and CSS Validation (HTML/CSS conformance to formal specifications) (Research §2.6).
- W3C Web Content Accessibility Guidelines (WCAG) 2.2 (Research §2.6).

**Relevant findings from the literature review**
No IEEE-affiliated competition with published judging criteria specific to web-application deliverables was identified; this is documented as a genuine gap rather than an oversight (Research §2.2, §14.1). University rubrics located for this category (e.g., University of Sussex marking criteria) remain holistic and qualitative, in contrast to the markedly more objective and automatable industrial web standards (W3C validators, WCAG) (Research §2.7, §11.2). The peer review additionally noted that the literature review's treatment of web-application security is comparatively thin relative to its treatment of other categories, and that the general OWASP Top 10 web-application security risk list was not addressed — this is carried forward here as an acknowledged evidentiary limitation, not resolved by this document (Review §7, §13).

---

## 1.2 Mobile Applications

**Description**
Applications built for smartphone or tablet operating systems and distributed principally through centralized platform app stores. Among the nine categories, this is the one for which the literature review identified the most numerically precise, automatable industrial evaluation criteria of any category examined.

**Typical technologies**
Platform-native or cross-platform mobile application technologies operating under app-store-level constraints on user experience, performance, permissions, and metadata (Research §3.6).

**Expected deliverables**
A functioning, installable mobile application; demonstrated core feature functionality; in academic contexts, a live demonstration and, in some sources, a code-review session (Research §3.1, §3.6).

**Applicable international standards**
- ISO/IEC 25010 (SQuaRE) — Performance Efficiency and Reliability map onto startup-time, frame-rate, and stability measurement; Security maps onto permission and data-handling assessment; Compatibility/Flexibility maps onto device and OS-version compatibility (Research §3.3–3.5).

**Relevant findings from the literature review**
Industry app-store guidelines — Apple's App Store Review Guidelines and Google's Android Core App Quality Guidelines — were found to provide the most quantitatively precise, largely machine-testable criteria identified across the entire literature review (e.g., named, numerically thresholded tests for touch-target size, contrast ratio, frame rate, and startup time) (Research §3.6). By contrast, academic mobile-course rubrics located in the review (e.g., Northeastern University's Mobile App Development course) remain holistic and creativity-driven, with no itemized point allocation (Research §3.1, §3.7). No IEEE competition judging mobile applications as a deliverable, in the manner of a hackathon or capstone, was identified (Research §3.2).

---

## 1.3 Desktop Applications

**Description**
Software applications designed to run natively on a desktop operating system. This was identified as the thinnest-documented academic category among all nine examined in the literature review.

**Typical technologies**
OS-native desktop application technologies subject to platform-level certification requirements addressing security, stability, and packaging compliance (Research §4.6).

**Expected deliverables**
A stable, non-crashing desktop application demonstrating compliance with OS-level packaging and security expectations (Research §4.6).

**Applicable international standards**
- ISO/IEC 25010 (SQuaRE) — Maintainability and Reliability characteristics map onto the industrial certification criteria discussed below (Research §4.3–4.5).

**Relevant findings from the literature review**
No university was found to publish a rubric explicitly and specifically labeled for desktop-application evaluation as distinct from general software-project rubrics, despite targeted searching; this is documented in the literature review as a genuine finding rather than a search failure (Research §4.1, §14.2). No IEEE competition judging criteria specific to desktop-application software were identified (Research §4.2). Microsoft's Windows Desktop App Certification Requirements were identified as the closest industrial analogue to Apple's and Google's mobile-platform guidelines, and were assessed as largely automatable (static-analysis-detectable) (Research §4.6, §4.7).

---

## 1.4 AI / Machine Learning Projects

**Description**
Projects centered on the design, training, or evaluation of machine-learning models or AI systems. Evaluation precedent for this category combines quantitative performance metrics, written technical reporting, and panel or peer review.

**Typical technologies**
Machine-learning model development and evaluation pipelines, evidenced in the literature review by an emphasis on quantitative performance metrics, reproducibility tooling, and benchmark leaderboards (Research §5.2, §5.6).

**Expected deliverables**
A trained or evaluated model or system; a technical report addressing methodology and results; a presentation; and, in a substantial share of the sources reviewed, evidence of reproducible code and documentation (Research §5.1, §5.6).

**Applicable international standards**
- ISO/IEC 25059:2023 — Quality model for AI systems (Research §5.5).
- ISO/IEC TR 24028:2020 — Trustworthiness in AI (Research §5.5).
- ISO/IEC 23053:2022 — Framework for AI systems using machine learning (Research §5.5).
- ISO/IEC 23894:2023 — AI risk management guidance (Research §5.5).
- ISO/IEC 42001:2023 — AI management system (organizational governance, not artifact quality) (Research §5.5).

**Relevant findings from the literature review**
A recurring evaluation pattern combining a quantitative metric, a written report, and a presentation was found across multiple independent sources, including a university data-science capstone, the IEEE Signal Processing Cup, the IEEE BigData Cup, and ACM SIGKDD's KDD criteria (Research §1.4, §5.7). Reproducibility and code-completeness checklists — including the NeurIPS Paper Checklist, the Papers with Code ML Code Completeness Checklist, and the ACM Artifact Review and Badging Policy — were identified as a genuinely new evaluation dimension that converged across sources dated approximately 2018–2021 (Research §5.6, §11.1). Ethics and broader-impact disclosure recur across nearly every AI/ML source examined, but consistently as a narrative disclosure requirement rather than a scored numeric metric (Research §5.7, §11.1). The peer review noted that the NIST AI Risk Management Framework and the EU AI Act — both significant, currently prominent AI governance frameworks — were not addressed by the literature review; this is recorded here as a documented scope limitation of the underlying research, not as an applicable standard for this specification (Review §13).

---

## 1.5 Data Science Projects

**Description**
Projects centered on data analysis, modeling, and the generation of technical or business insight. The literature review found that this category frequently shares university venues and evaluation panels with AI/ML projects, with the dividing line between the two often reflecting departmental naming rather than a distinct evaluation philosophy.

**Typical technologies**
Data analysis and modeling pipelines, evidenced in the literature review by process-methodology coverage (CRISP-DM) and data-quality-oriented tooling references (Research §6.6).

**Expected deliverables**
A project outcome judged on feasibility, usefulness, and novelty in several university sources; a technical report; and, in at least one documented case, evaluation via an external industry-sponsor assessment in place of a formal academic rubric (Research §6.1).

**Applicable international standards**
- ISO/IEC 5259 (Parts 1–5) — Data quality for analytics and machine learning (Research §6.5).
- ISO/IEC 25012:2008 — Data quality model (predecessor to the ISO/IEC 5259 series) (Research §6.5).

**Relevant findings from the literature review**
The ABET/CSAB Data Science program criteria (approved at first reading in 2021, with further amendments proceeding through a public comment period, and first application scheduled for the 2026–27 accreditation cycle) is the most direct dedicated accreditation-level grounding found for this category, though it remains new enough that no mature body of completed accreditation reviews yet exists (Research §1.1, §6.4). CRISP-DM was identified as the most widely adopted industry-native evaluation methodology for this category, notable for explicitly separating technical model assessment from business-criteria evaluation (Research §6.6). A documented contrast case (a graduate analytics practicum relying on an external sponsor's unstructured sign-off rather than a formal weighted rubric) demonstrates that formal, published rubrics are not universal even among established programs (Research §6.1, §6.7).

---

## 1.6 IoT Projects

**Description**
Projects integrating embedded hardware, networking, and cloud or software components into connected devices. The literature review found this category to be treated, in current joint curricular guidance, as a cross-cutting, supplemental application area rather than a standalone accredited discipline.

**Typical technologies**
Embedded and firmware systems, network connectivity and protocol implementations, and cloud-integration components, evaluated in the literature principally for interoperability and security-by-design (Research §7.5).

**Expected deliverables**
A functioning prototype; evidence of security-by-design practice; and, in capstone contexts, demonstrated alignment with an industry sponsor's stated requirement (Research §7.1).

**Applicable international standards**
- ISO/IEC 30141:2024 — Internet of Things reference architecture (Research §7.5).
- OWASP IoT Top 10 (industry security checklist, not a formal ISO/IEC standard but widely referenced as an industrial security baseline) (Research §7.5).

**Relevant findings from the literature review**
IoT (labeled ITS-IoT) is explicitly categorized as a "supplemental," non-essential domain within the ACM/IEEE IT2017 curricular guideline, at approximately 4% of curricular weight, rather than being treated as a standalone accredited discipline; no dedicated ABET program criteria for IoT were found (Research §1.1, §1.2, §7.3, §7.4). No publicly downloadable, numerically weighted, IoT-specific university capstone rubric was identified (Research §7.1, §14.2). Interoperability and protocol-conformance certification (the Connectivity Standards Alliance's Matter certification) was identified as the most fully automatable IoT-relevant evaluation model found in the literature review (Research §7.5, §11.3).

---

## 1.7 Robotics Projects

**Description**
Projects producing physical robotic systems. This is the only category among the nine examined for which the literature review identified dedicated international physical-safety standards, reflecting the physical-harm risk profile unique to systems that act in the physical world.

**Typical technologies**
Physical hardware and mechatronic systems combined with embedded control software, evaluated for autonomous or semi-autonomous task performance within defined physical and hardware constraints (Research §8.2, §8.3).

**Expected deliverables**
A functioning robotic system capable of demonstrable task performance; a written technical report; and, per multiple competition and university sources, a live demonstration and/or interview (Research §8.1, §8.3).

**Applicable international standards**
- ISO 8373 — Robots and robotic devices, vocabulary (Research §8.6).
- ISO 10218-1/-2 — Safety requirements for industrial robots (Research §8.6).
- ISO 13482:2014 — Safety requirements for personal-care robots (Research §8.6).

**Relevant findings from the literature review**
Robotics is the only category in the literature review with dedicated ISO physical-safety standards, distinct from the quality and security standards found in other categories, directly reflecting the risk of bodily harm or property damage that physical robotic systems present and that purely software-centric categories generally do not (Research §8.6, §11.2). No major university was found to publish a full, numerically weighted robotics-capstone grading rubric; the most detailed publicly available rubrics for this category originate from competitions (RoboCupJunior, FIRST Robotics, DARPA challenges) rather than from universities (Research §8.1, §8.7).

---

## 1.8 Cybersecurity Projects

**Description**
Projects addressing information or system security. The literature review found this to be the category supported by the most mature, formalized, and redundant standards ecosystem of any of the nine examined.

**Typical technologies**
Security assessment, penetration-testing, and defensive or remediation-oriented tooling, evidenced in the literature review by capture-the-flag-style flag-capture and vulnerability-remediation evaluation models (Research §9.2, §9.6).

**Expected deliverables**
Evidence of technical remediation or exploitation capability, as evaluated in capture-the-flag and vulnerability-remediation competition formats; a structured penetration-testing report; and, in university capstone contexts, demonstrated alignment with named external knowledge-unit frameworks (Research §9.1, §9.6).

**Applicable international standards**
- ISO/IEC 27001:2022 / 27002:2022 — Information security management systems and controls (Research §9.5).
- ISO/IEC 15408 (Common Criteria) — Evaluation criteria for IT security (Research §9.5).

**Relevant findings from the literature review**
The literature review identifies a dedicated ABET undergraduate Cybersecurity program criterion, developed in explicit collaboration with the joint ACM/IEEE-CS/AIS/IFIP CSEC2017 curricular framework, the Cyber Education Project, IEEE, and CSAB (Research §9.4). The peer review identified that the literature review's characterization of this as the "only" dedicated ABET program criterion among the nine categories is inconsistent with the literature review's own separate documentation of a parallel, newer ABET/CSAB Data Science program criterion (see §1.5 above); this specification records Cybersecurity as having the more mature and currently-applied dedicated ABET criterion, without asserting exclusivity (Review §12; reconciled here accordingly). Capture-the-flag flag-capture scoring and automated vulnerability-remediation state-checking were identified as the most mature, fully automated evaluation model found across the entire literature review (Research §9.2, §11.3). The peer review additionally noted that MITRE ATT&CK and IEC 62443, both significant cybersecurity-relevant frameworks, were not addressed by the literature review; this is recorded as a documented scope limitation rather than an applicable standard for this specification (Review §13).

---

## 1.9 Game Development Projects

**Description**
Projects producing interactive game software. The literature review identified this as the least standardized category among all nine examined, with no dedicated accreditation criteria and no joint curricular guideline analogous to those found for other categories.

**Typical technologies**
Interactive, real-time game software, evaluated in the academic literature through a distinction between "technology metrics" (integration of game technologies) and "design metrics" (match between implementation and intended design) (Research §10.1).

**Expected deliverables**
A playable game artifact; in academic sources, evidence of both artefact quality and process/methodology quality, including team reflection on process and professional skills (Research §10.1).

**Applicable international standards**
No game-specific ISO quality standard was identified. ISO/IEC 25010 (SQuaRE) is applied to this category only by academic adaptation, not through a dedicated standard (Research §10.5). The Entertainment Software Rating Board (ESRB) and Pan European Game Information (PEGI) frameworks are explicitly content-classification systems, not quality-evaluation standards, and are recorded here for completeness rather than as applicable quality standards (Research §10.5).

**Relevant findings from the literature review**
No ABET program-specific criteria, no joint ACM/IEEE curricular guideline analogous to those identified for Cybersecurity, IoT, or Computer Engineering, and no game-specific ISO quality standard were found for this category (Research §1.2, §10.3, §10.4, §10.5, §14.4–14.5). Even within AI-native game-evaluation competitions (the IEEE Conference on Games' Generative Design in Minecraft Competition), narrative and aesthetic judgment is deliberately retained as expert-plus-public-panel judgment rather than automated (Research §10.2, §11.3). Community game-jam judging (Ludum Dare) uniquely relies on mass peer rating rather than expert panels, with no equivalent judging model identified in any other category examined (Research §10.6, §10.7).

---

# Chapter 2 – Evaluation Domains

This chapter identifies the evaluation domains applicable across QOYN's supported project types. Consistent with QPES Principle 8.6 and §11, **the set of recognized evaluation domains does not vary by project type; only domain emphasis, a rubric-level concern, may vary.** No weights, scores, or rankings are assigned to any domain in this document. This chapter extends QPES's existing domain model (§11) using the extensibility mechanism QPES itself defines (§15): every domain listed below is grounded in a recognized standard, accreditation framework, or the literature review, and several domains introduced here complete a mapping that QPES's own foundational standards discussion (§7.1) had already opened but not fully operationalized into domains — specifically, ISO/IEC 25010's Compatibility, Interaction Capability, and Safety characteristics, which QPES cites as part of its adopted vocabulary but does not list among its own §11 domains.

For each domain, this chapter states why the domain exists, which project types it is most directly evidenced for in the literature review (without excluding it from any other supported type, per the principle above), and its source classification.

---

## 2.1 Functional Correctness

**Why it exists:** Whether a submission implements its stated requirements and operates as intended is the most basic and universally recurring evaluation question identified across every source examined in the literature review, from web-application "functional suitability" to robotics task-completion to capture-the-flag flag-capture to game "functionality" judging (Research §13.1).
**Most directly evidenced for:** All nine supported project types.
**Source classification:** ISO (ISO/IEC 25010 Functional Suitability); ABET (Outcome 2, per QPES §7.3, §11); Literature Review (near-universal recurrence, Research §13.1).

## 2.2 Architecture

**Why it exists:** Structural design quality — how a submission's components are decomposed and organized — recurs as a distinct evaluation concern separate from surface-level maintainability, evidenced by the literature review's IoT reference-architecture structural-completeness checks and by academic sources that separately assess "design" alongside "technology" (Research §7.5, §10.1).
**Most directly evidenced for:** IoT (reference-architecture conformance); Robotics, AI/ML, Data Science (system/pipeline architecture); Game Development (technology-versus-design metric split); Web, Mobile, Desktop, Cybersecurity (general software architecture, via ISO/IEC 25010's Modularity sub-characteristic of Maintainability).
**Source classification:** ISO (ISO/IEC 25010 Maintainability–Modularity sub-characteristic; ISO/IEC 30141 IoT reference architecture); Literature Review (Research §7.5, §10.1).

## 2.3 Maintainability

**Why it exists:** The structural ease with which a submission could be understood and modified by someone other than its author is established directly in QPES (§11) as a recognized domain, grounded in ISO/IEC 25010's Maintainability characteristic and its sub-characteristics (Modularity, Reusability, Analysability, Modifiability, Testability).
**Most directly evidenced for:** All nine supported project types, per QPES §11.
**Source classification:** ISO (ISO/IEC 25010 Maintainability); Literature Review (Maintainability Index and SQALE literature, per QPES §11).

## 2.4 Reliability

**Why it exists:** Absence of defects or weaknesses that would cause incorrect or unstable behavior under normal and edge-case conditions is established directly in QPES (§11), grounded in ISO/IEC 25010 and ISO/IEC 5055.
**Most directly evidenced for:** All nine supported project types, per QPES §11; most concretely evidenced in the literature review for Mobile Applications (crash-freedom and stability testing) and Desktop Applications (stability/crash-freedom certification criteria) (Research §3.6, §4.6).
**Source classification:** ISO (ISO/IEC 25010 Reliability; ISO/IEC 5055).

## 2.5 Security

**Why it exists:** Absence of identifiable security weaknesses is established directly in QPES (§11); the literature review substantially extends this domain's grounding through Cybersecurity- and IoT-specific findings not present in QPES's own reference set.
**Most directly evidenced for:** All nine supported project types, per QPES §11; most extensively evidenced for Cybersecurity and IoT.
**Source classification:** ISO (ISO/IEC 25010 Security; ISO/IEC 5055; ISO/IEC 27001/27002; ISO/IEC 15408); Literature Review (OWASP IoT Top 10, OWASP Web Security Testing Guide, Research §7.5, §9.5, §9.6).

## 2.6 Performance Efficiency

**Why it exists:** Resource and time behavior of a submission under execution is established directly in QPES (§11), grounded in ISO/IEC 25010 and ISO/IEC 5055; the literature review provides concrete, numerically thresholded operationalizations of this domain for Mobile Applications.
**Most directly evidenced for:** All nine supported project types, per QPES §11; most concretely evidenced for Mobile Applications (e.g., startup-time and frame-rate testing) (Research §3.6).
**Source classification:** ISO (ISO/IEC 25010 Performance Efficiency; ISO/IEC 5055).

## 2.7 Compatibility

**Why it exists:** The ability of a submission to exchange information with other products or systems, and to operate correctly across environments, recurs as a distinct evaluation concern in the literature review's treatment of cross-browser testing, device/OS compatibility, and IoT interoperability certification, extending a characteristic QPES's own foundational discussion (§7.1) already names as part of ISO/IEC 25010 but did not carry into its §11 domain table.
**Most directly evidenced for:** Web Applications (cross-browser compatibility); Mobile Applications (device/OS-version compatibility); IoT (interoperability/protocol-conformance certification).
**Source classification:** ISO (ISO/IEC 25010 Compatibility, cited in QPES §7.1; ISO/IEC 30141); Literature Review (Research §2.5, §3.3–3.5, §7.5).

## 2.8 Testing / Testability

**Why it exists:** The extent to which a submission includes and supports verification through testing is established directly in QPES (§11), grounded in ISO/IEC 25010 Testability and ISO/IEC/IEEE 29119.
**Most directly evidenced for:** All nine supported project types, per QPES §11; most concretely evidenced for Cybersecurity (capture-the-flag and vulnerability-remediation state-checking) and AI/ML (benchmark and leaderboard-based evaluation) (Research §5.2, §9.2).
**Source classification:** ISO (ISO/IEC 25010 Testability; ISO/IEC/IEEE 29119).

## 2.9 Reusability

**Why it exists:** The extent to which submission components exhibit structural characteristics associated with reuse potential is established directly in QPES (§11), grounded in ISO/IEC 25010.
**Most directly evidenced for:** All nine supported project types, per QPES §11.
**Source classification:** ISO (ISO/IEC 25010 Reusability).

## 2.10 Readability

**Why it exists:** The extent to which a submission's code is comprehensible is established directly in QPES (§11), grounded in validated automated-proxy readability research.
**Most directly evidenced for:** All nine supported project types, per QPES §11.
**Source classification:** Literature Review (Buse & Weimer readability research, per QPES §11).

## 2.11 Documentation

**Why it exists:** Completeness and clarity of a submission's accompanying documentation is established directly in QPES (§11); the literature review corroborates this domain's centrality by identifying documentation quality as one of the most consistently recurring criteria across every category examined.
**Most directly evidenced for:** All nine supported project types; identified in the literature review as a near-universal criterion (Research §13.1).
**Source classification:** ISO (ISO/IEC/IEEE 15289; ISO/IEC 26515, per QPES §11); Literature Review (Research §13.1).

## 2.12 User Experience

**Why it exists:** The literature review documents user-experience evaluation as a distinct, recurring concern — separate from raw functional or performance measurement — through Nielsen's usability heuristics, the W3C's Web Content Accessibility Guidelines, Apple's App Store Design guidelines, and Google's Android Core App Quality "User Experience" test category. This completes an ISO/IEC 25010 characteristic (Interaction Capability, formerly Usability) that QPES's foundational discussion (§7.1) already names but does not carry into its §11 domain table.
**Most directly evidenced for:** Web Applications (accessibility and usability heuristics); Mobile Applications (app-store user-experience testing).
**Source classification:** ISO (ISO/IEC 25010 Interaction Capability, cited in QPES §7.1); Literature Review (Nielsen's usability heuristics; WCAG 2.2; Apple App Store Review Guidelines; Google Android Core App Quality Guidelines, Research §2.6, §3.6).

## 2.13 Reproducibility

**Why it exists:** The literature review identifies reproducibility and artifact-completeness as a genuinely new evaluation dimension that converged across multiple independent sources dated approximately 2018–2021, in direct response to a documented reproducibility concern in AI/ML and Data Science research and competition practice. This domain is not present in QPES's current §11 domain table and is introduced here on the strength of that literature finding, per the extensibility requirement of QPES §15.
**Most directly evidenced for:** AI/ML Projects; Data Science Projects.
**Source classification:** ACM (ACM Artifact Review and Badging Policy); Literature Review (NeurIPS Paper Checklist; Papers with Code ML Code Completeness Checklist, Research §5.6, §11.1).

## 2.14 Data Quality

**Why it exists:** The literature review identifies data quality as a distinct evaluation concern for data-centric project types, grounded in dedicated ISO/IEC standards addressing data quality for analytics and machine learning. This domain is not present in QPES's current §11 domain table and is introduced here on the strength of that literature finding, per the extensibility requirement of QPES §15.
**Most directly evidenced for:** Data Science Projects; AI/ML Projects.
**Source classification:** ISO (ISO/IEC 25012 Data Quality Model; ISO/IEC 5259 series, Research §5.5, §6.5).

## 2.15 Safety

**Why it exists:** The literature review identifies physical-safety evaluation as a distinct concern unique among the nine categories to Robotics, grounded in dedicated ISO physical-safety standards for robotic systems, and corresponding to the Safety characteristic added to ISO/IEC 25010 in its 2023 revision — a characteristic QPES's foundational discussion (§7.1) already names but does not carry into its §11 domain table.
**Most directly evidenced for:** Robotics Projects.
**Source classification:** ISO (ISO/IEC 25010:2023 Safety characteristic, cited in QPES §7.1; ISO 10218-1/-2; ISO 13482:2014, Research §8.6).

## 2.16 Professional & Ethical Responsibility (Ethics)

**Why it exists:** Evidence of legally and ethically sound practice is established directly in QPES (§11), grounded in ABET Outcome 4; the literature review substantially extends this domain's grounding for AI/ML through dedicated trustworthiness and ethics-disclosure findings not present in QPES's own reference set.
**Most directly evidenced for:** All nine supported project types, per QPES §11; most extensively evidenced for AI/ML Projects.
**Source classification:** ABET (Outcome 4, per QPES §11); ISO (ISO/IEC TR 24028 fairness/accountability/transparency); Literature Review (NeurIPS Code of Ethics and Broader Impacts requirement; ACM SIGKDD's "ethics" review criterion, consistently treated as a narrative disclosure requirement rather than a scored metric, Research §5.6, §5.7, §11.1).

## 2.17 Professional Communication

**Why it exists:** The clarity and professionalism with which a submission and any accompanying explanation are communicated is established directly in QPES (§11), grounded in ABET Outcome 3; the literature review corroborates this as a near-universally recurring scored dimension.
**Most directly evidenced for:** All nine supported project types, per QPES §11; identified in the literature review as a near-universal criterion appearing in technical, highly automated domains just as much as in holistic academic domains (Research §11.1).
**Source classification:** ABET (Outcome 3, per QPES §11); Literature Review (Research §1.4, §11.1).

## 2.18 Teamwork & Process

**Why it exists:** For team-based submissions, evidence of effective collaborative process is established directly in QPES (§11), grounded in ABET Outcome 5 and the capstone literature's precedent for process-weighted evaluation.
**Most directly evidenced for:** All nine supported project types, per QPES §11.
**Source classification:** ABET (Outcome 5, per QPES §11); Literature Review (capstone literature, per QPES §11; ACM SE2014's team-based capstone characteristic, Research §1.2).

## 2.19 Innovation / Design Quality

**Why it exists:** The originality and appropriateness of a submission's design approach is established directly in QPES (§11); the literature review substantially corroborates and extends this domain's grounding, identifying it as the domain with the least support for automated evaluation across every source category examined.
**Most directly evidenced for:** All nine supported project types, per QPES §11; identified in the literature review as a recurring, panel- or peer-judged dimension in nearly every competition-style source examined, including IEEE competitions, ACM SIGKDD's criteria, and community game-jam judging (Research §13.1).
**Source classification:** Literature Review (capstone literature and IEEE competition judging criteria, per QPES §11; corroborated across IEEE Signal Processing Cup, IEEE Region 10, RoboCupJunior, ACM SIGKDD KDD, Ludum Dare, and the IEEE Conference on Games' Generative Design in Minecraft Competition, Research §13.1).

---

## Chapter 2 — Traceability Table

The following table maps each officially supported project type to the evaluation domains most directly evidenced for it in the literature review, together with the supporting sources. Per QPES Principle 8.6 and §11, this table records where each domain's applicability is **most directly evidenced**, not an exhaustive inclusion or exclusion list: the domain set itself applies uniformly across all nine project types, and any domain not listed for a given type below remains a recognized domain that is simply not separately evidenced for that type in the literature reviewed. No weight, score, or rank is implied by a domain's position or presence in this table.

| Project Type | Evaluation Domains (most directly evidenced) | Supporting Sources |
|---|---|---|
| **Web Applications** | Functional Correctness; Compatibility; User Experience; Security; Performance Efficiency; Documentation; Professional Communication; Innovation/Design Quality | ISO/IEC 25010; W3C Markup/CSS Validation; WCAG 2.2; Nielsen's Usability Heuristics; ABET Outcomes 2–3; Research §2; QPES §7.1, §11 |
| **Mobile Applications** | Functional Correctness; Performance Efficiency; Reliability; Compatibility; Security; User Experience; Documentation | ISO/IEC 25010; Apple App Store Review Guidelines; Google Android Core App Quality Guidelines; Research §3; QPES §7.1, §11 |
| **Desktop Applications** | Functional Correctness; Reliability; Maintainability; Security; Documentation | ISO/IEC 25010; Microsoft Windows Desktop App Certification Requirements; Research §4; QPES §11 |
| **AI/ML Projects** | Functional Correctness; Testing/Testability; Reproducibility; Data Quality; Professional & Ethical Responsibility; Documentation; Innovation/Design Quality | ISO/IEC 25059; ISO/IEC TR 24028; ISO/IEC 23053; ISO/IEC 23894; ISO/IEC 42001; ACM Artifact Review and Badging Policy; NeurIPS Paper Checklist; ABET Outcomes 2–5; Research §5; QPES §11 |
| **Data Science Projects** | Functional Correctness; Data Quality; Reproducibility; Architecture; Documentation; Innovation/Design Quality | ISO/IEC 5259; ISO/IEC 25012; ABET/CSAB Data Science Program Criteria; CRISP-DM; Research §6; QPES §11 |
| **IoT Projects** | Functional Correctness; Architecture; Compatibility; Security; Documentation | ISO/IEC 30141; OWASP IoT Top 10; ACM/IEEE IT2017; Research §7; QPES §11 |
| **Robotics Projects** | Functional Correctness; Architecture; Safety; Reliability; Documentation; Professional Communication; Teamwork & Process | ISO 8373; ISO 10218-1/-2; ISO 13482; RoboCupJunior; FIRST Robotics; DARPA Robotics Challenge; ABET Outcomes 3, 5; Research §8; QPES §11 |
| **Cybersecurity Projects** | Functional Correctness; Security; Testing/Testability; Documentation; Professional & Ethical Responsibility | ISO/IEC 27001/27002; ISO/IEC 15408; CSEC2017; ABET Cybersecurity Program Criteria; Research §9; QPES §11 |
| **Game Development Projects** | Functional Correctness; Architecture; User Experience; Innovation/Design Quality; Teamwork & Process | ISO/IEC 25010 (academic adaptation); ACM DL/ACM ToCE game-capstone literature; IEEE Conference on Games; Research §10; QPES §11 |

---

# Chapter 3 – Evaluation Criteria (Draft)

> **Status of this chapter: DRAFT, for architectural review only.** This chapter is not the final QOYN rubric. It assigns no weights, no scores, no rank order, and no passing thresholds to any criterion. It defines no API, data format, or implementation mechanism. Every criterion listed below is a **candidate** for inclusion in a future rubric; inclusion here records that a criterion is traceable to a recognized standard, accreditation framework, or the literature review — it does not authorize the criterion's use in scoring. Final rubric adoption, weighting, and threshold-setting are reserved for a subordinate specification not yet authorized under QPES §4.2.

## 3.0 Purpose and Method

This chapter decomposes each Evaluation Domain defined in Chapter 2 into candidate evaluation criteria — the "specific, evaluable question within a Domain" that QPES's Terminology (§5) defines but explicitly defers to subordinate specifications. For each domain, this chapter identifies the criteria supported by ISO/IEC standards, ABET outcomes, ACM/IEEE curricular or competition sources, the literature review, or (where explicitly marked) a QOYN Design Decision. Where two or more sources describe what is judged to be the same underlying construct using different terminology, this chapter normalizes the terminology to a single criterion name and states the reasoning for that normalization. Criteria that are weakly supported, internally inconsistent across sources, or otherwise unresolved are marked **"Requires Design Decision"** rather than silently included or excluded.

Two normalization decisions apply throughout this chapter and are stated once here rather than repeated in every section:

- **ABET CAC/EAC outcome wording.** Where a criterion derives from an ABET outcome, this chapter uses the outcome's underlying construct (e.g., "communication," "ethical responsibility," "teamwork") rather than reproducing the CAC or EAC wording verbatim each time, since the two commissions phrase equivalent outcomes slightly differently. QPES §7.3 documents the CAC's five outcomes; the full side-by-side CAC and EAC outcome wording, including EAC-specific phrasing quoted elsewhere in this chapter, is documented in Research §1.1. The applicability of a specific ABET commission's exact wording to a specific accredited program is noted as an open design question in §3.21.
- **ISO/IEC 25010 characteristic naming across editions.** Where the 2011 and 2023 editions of ISO/IEC 25010 use different names for what QRS Chapter 2 treats as a single domain (e.g., "Usability" → "Interaction Capability"), criteria are named using the domain's Chapter 2 name, with the source edition's original term noted where it clarifies provenance.
- **Source-classification labeling (QOYN Design Decision).** IEEE competition findings (e.g., the IEEE Signal Processing Cup, IEEE Region 10, IEEE CIS/CEC) are cited within the generic "Literature Review" source label throughout this chapter, consistent with how the Research document itself treats them — as literature-review findings about IEEE competitions, not as directly published IEEE standards. Reserving a separate "IEEE" label for these entries, as is done for "ACM," was considered and rejected to avoid implying a different evidentiary status than the Research document itself assigns them; this labeling convention is a QOYN Design Decision, not a distinction drawn by any source.

---

## 3.1 Functional Correctness

**Terminology note:** ISO/IEC 25010's parent characteristic for this domain is "Functional Suitability," decomposed into three sub-characteristics (Functional Completeness, Functional Correctness, Functional Appropriateness). QRS Chapter 2 and QPES §11 both use "Functional Correctness" as the domain name; this chapter retains the ISO sub-characteristic names at the criterion level since they are more precise than the domain-level label.

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Requirements Coverage (Functional Completeness) | The degree to which the set of implemented functions covers all specified tasks and user objectives. | Directly named as a Functional Suitability sub-characteristic. | ISO/IEC 25010 | All nine project types | Supported |
| Output Correctness | The degree to which a submission's functions provide results that are correct given specified conditions. | Directly named as a Functional Suitability sub-characteristic. | ISO/IEC 25010 | All nine project types | Supported |
| Functional Appropriateness | The degree to which implemented functions facilitate accomplishment of the specified tasks and objectives, as opposed to merely existing. | Directly named as a Functional Suitability sub-characteristic. | ISO/IEC 25010 | All nine project types | Supported |
| Build & Execution Success | Whether the submission is structurally receivable and can be executed or run at all, prior to any further judgment. | Directly corresponds to QPES's own worked example of a Gate Criterion ("the submission does not run"), and to the literature review's identification of "does the artifact work" as the single most universally recurring evaluation question across all nine categories. | QPES §5 (Gate Criterion); Literature Review (Research §13.1; further corroborated for Robotics by RoboCupJunior's Gameplay Tournament and the DARPA Robotics Challenge's task-completion scoring, both concrete instances of verifying whether a submission performs at all, Research §8.3) | All nine project types | Supported |

**Terminology/cross-domain note:** Rutgers University's panel-judged "Feasibility" criterion (Research §5.1, §6.1) is treated in this chapter as most closely aligned with Functional Appropriateness and Architecture (§3.2), not with Innovation/Design Quality (§3.19), because it concerns whether a proposed solution can be realistically implemented rather than whether it is original. This reclassification is stated explicitly rather than left implicit; see §3.21 for the associated open question.

---

## 3.2 Architecture

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Modularity / Component Decomposition | The degree to which a submission is composed of discrete components such that a change to one component has minimal impact on others. | Directly named as the Modularity sub-characteristic of ISO/IEC 25010 Maintainability, and separately identified in the literature review as a structural design concern distinct from surface-level code maintainability. | ISO/IEC 25010; Literature Review (Research §7.5, §10.1) | All nine project types | Supported |
| Reference Architecture Conformance | The degree to which a submission's architecture addresses the structural views (e.g., functional decomposition, trust boundaries) defined by a recognized reference architecture for its domain. | Directly evidenced by the literature review's discussion of IoT reference-architecture structural-completeness checks. | ISO/IEC 30141; Literature Review (Research §7.5) | IoT | Supported |
| Design-Implementation Alignment | The degree to which an implemented submission matches the design intent documented for it, assessed independently of raw technology integration. | Directly evidenced by a specific academic source distinguishing "technology metrics" from "design metrics" in game-development capstone evaluation. | Literature Review (Research §10.1, ACM DL FDG 2009) | Game Development | Requires Design Decision — evidentiary basis is a single academic source scoped to one project type; generalization to other types is not evidenced in the reviewed literature. |

**Cross-reference note (QOYN Design Decision):** Modularity / Component Decomposition above and Component Coupling (§3.9) both derive from ISO/IEC 25010's Maintainability–Modularity sub-characteristic and describe closely related structural properties. They are retained as separate criteria in separate domains — Architecture assesses general component decomposition, Reusability assesses the specific subset of that structural property associated with reuse potential — but this distinction is an interpretive choice made in this chapter, not one drawn explicitly by any source. A rubric author should treat these two criteria as closely related rather than independent.

---

## 3.3 Maintainability

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Analysability | The degree to which a submission's structure allows its behavior and defects to be diagnosed. | Directly named as a Maintainability sub-characteristic. | ISO/IEC 25010 | All nine project types | Supported |
| Modifiability | The degree to which a submission can be effectively and efficiently modified without introducing defects or degrading existing quality. | Directly named as a Maintainability sub-characteristic. | ISO/IEC 25010 | All nine project types | Supported |
| Computed Maintainability Proxy | A structural, automatically computable proxy measure (e.g., a maintainability index or cyclomatic-complexity-derived measure) correlated with human judgments of maintainability. | Directly identified in QPES §11/§18 as literature supporting this domain; the literature review corroborates that such proxies correlate with, but do not equal, human judgment. | Literature Review (Maintainability Index / cyclomatic complexity literature, per QPES §11, §18) | All nine project types | Supported |
| Technical Debt Ratio | A structural measure expressing the estimated remediation cost of accumulated maintainability weaknesses relative to submission size. | Directly identified in QPES §18 (SQALE Method) as supporting literature for this domain. | Literature Review (SQALE Method, per QPES §18) | All nine project types | Supported |

---

## 3.4 Reliability

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Fault Tolerance | The degree to which a submission operates as intended despite the presence of hardware or software faults. | Directly named as a Reliability sub-characteristic. | ISO/IEC 25010 | All nine project types | Supported |
| Recoverability | The degree to which a submission can recover data and re-establish its intended state after an interruption or failure. | Directly named as a Reliability sub-characteristic. | ISO/IEC 25010 | All nine project types | Supported |
| Structural Reliability Weakness Detection | Identification of source-structure weaknesses (mapped to a recognized weakness taxonomy) known to cause incorrect or unstable behavior. | Directly grounded in ISO/IEC 5055's demonstration that reliability weaknesses can be measured from source structure via automated tooling, with external severity grounding via the CWE repository. | ISO/IEC 5055 (per QPES §7.2) | All nine project types | Supported |
| Stability Under Execution | Absence of crashes, hangs, or unresponsive states during normal and edge-case operation. | Directly evidenced by industrial mobile and desktop certification criteria addressing crash-freedom and stability. | Literature Review (Apple App Store Review Guidelines "Performance"; Google Android Core App Quality "Performance and Stability"; Microsoft Windows Desktop App Certification, Research §3.6, §4.6) | Mobile Applications; Desktop Applications | Supported |

---

## 3.5 Security

**Terminology note (QOYN Design Decision):** ISO/IEC 25010 names "Authenticity" as a Security sub-characteristic. This chapter's criterion name below appends "/ Access Control" to cover the closely related concept of constraining access based on proven identity. This addition is not itself a distinct ISO/IEC 25010 sub-characteristic name; it is an editorial clarification made in this chapter, not a term drawn directly from the standard, and is marked here as a QOYN Design Decision rather than left unflagged. ISO/IEC 25010 also names two further Security sub-characteristics — Non-repudiation and Accountability — that are not separately decomposed into criteria in this draft; their omission is noted here rather than left implicit, and either could be added as an additional criterion in a future revision without requiring a new domain or standard.

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Confidentiality | The degree to which a submission ensures data are accessible only to those authorized to have access. | Directly named as a Security sub-characteristic. | ISO/IEC 25010 | All nine project types | Supported |
| Integrity | The degree to which a submission prevents unauthorized access to, or modification of, data. | Directly named as a Security sub-characteristic. | ISO/IEC 25010 | All nine project types | Supported |
| Authenticity / Access Control | The degree to which the identity of a subject or resource can be proved to be the one claimed, and access constrained accordingly. | Directly named as a Security sub-characteristic (Authenticity); "Access Control" is an editorial addition, see terminology note above. | ISO/IEC 25010 | All nine project types | Supported |
| Structural Security Weakness Detection | Identification of source-structure weaknesses (mapped to a recognized weakness taxonomy) known to create exploitable security defects. | Directly grounded in ISO/IEC 5055's CWE-mapped security weakness measures. | ISO/IEC 5055 (per QPES §7.2) | All nine project types | Supported |
| Security Control Coverage | The degree to which a submission's design or documentation addresses a recognized set of information-security management controls. | Directly grounded in ISO/IEC 27001/27002's Annex A control catalogue, and the literature review's finding that control-presence mapping is a common cybersecurity evaluation practice. | ISO/IEC 27001/27002; Literature Review (Research §9.5) | Cybersecurity | Supported |
| Known Vulnerability Pattern Absence | Absence of specific, named categories of insecure practice (e.g., hardcoded credentials, insecure network services, insecure ecosystem interfaces). | Directly grounded in the literature review's discussion of the OWASP IoT Top 10 and OWASP Web Security Testing Guide as industrial security checklists. | Literature Review (OWASP IoT Top 10; OWASP Web Security Testing Guide, Research §7.5, §9.6) | IoT; Web Applications; Cybersecurity | Supported |
| Dynamic Vulnerability Remediation / Challenge Completion Verification | Verification of a submission's ability to identify and remediate live security weaknesses in a running system, or to complete defined security challenges, as distinct from static/structural weakness detection. | Directly evidenced by the literature review's identification of capture-the-flag flag-capture and automated vulnerability-remediation state-checking as the most mature, fully automated cybersecurity evaluation model examined across the entire literature review. | Literature Review (CyberPatriot; National Cyber League; DEF CON, Research §9.2, §11.3) | Cybersecurity | Supported |

---

## 3.6 Performance Efficiency

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Time Behaviour | The degree to which a submission's response and processing times, and throughput rates, meet requirements under stated conditions. | Directly named as a Performance Efficiency sub-characteristic. | ISO/IEC 25010 | All nine project types | Supported |
| Resource Utilization | The degree to which the amounts and types of resources used by a submission meet requirements under stated conditions. | Directly named as a Performance Efficiency sub-characteristic. | ISO/IEC 25010 | All nine project types | Supported |
| Capacity | The degree to which the maximum limits of a submission's parameters meet requirements. | Directly named as a Performance Efficiency sub-characteristic. | ISO/IEC 25010 | All nine project types | Supported |
| Structural Performance Weakness Detection | Identification of source-structure weaknesses known to degrade runtime performance. | Directly grounded in ISO/IEC 5055's structural performance-efficiency measures. | ISO/IEC 5055 (per QPES §7.2) | All nine project types | Supported |

**Note on threshold-bearing sources:** the literature review documents that industrial mobile evaluation (Research §3.6) expresses several of the above criteria as numerically thresholded tests. Consistent with this chapter's prohibition on defining passing thresholds, no specific numeric value is reproduced here; the existence of a measurable, threshold-capable metric is noted as a property of the criterion, not as a QRS-defined pass/fail boundary.

---

## 3.7 Compatibility

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Co-existence | The degree to which a submission can perform its required functions efficiently while sharing a common environment and resources with other products, without detrimental impact. | Directly named as a Compatibility sub-characteristic. | ISO/IEC 25010 | All nine project types | Supported |
| Interoperability | The degree to which a submission can exchange information with other systems or components and use the exchanged information. | Directly named as a Compatibility sub-characteristic, and directly evidenced by the literature review's discussion of IoT interoperability certification. | ISO/IEC 25010; ISO/IEC 30141; Literature Review (Connectivity Standards Alliance Matter certification, Research §7.5) | IoT | Supported |
| Cross-Environment Compatibility | The degree to which a submission behaves correctly across the range of browsers, operating systems, or devices relevant to its Project Type. | Directly evidenced by the literature review's treatment of cross-browser testing (Web) and device/OS-version compatibility (Mobile, Desktop). | Literature Review (W3C validators; Google Android and Apple platform-compatibility criteria, Research §2.5, §3.3–3.5, §4.3–4.5) | Web Applications; Mobile Applications; Desktop Applications | Supported |

---

## 3.8 Testing / Testability

**Terminology note:** the literature review and the user-facing domain examples referenced in Chapter 2 use "Testing"; ISO/IEC 25010 and QPES §11 use "Testability." Both refer to the same underlying construct — the extent to which a submission includes and supports verification — and are treated as synonymous here.

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Test Coverage | The degree to which a submission's automated tests exercise its implemented functionality. | Directly named as a Testability-related measure in industrial automated-evaluation tooling reviewed under QPES. | Literature Review (SonarQube metric definitions, per QPES §18) | All nine project types | Supported |
| Test Execution Pass Rate | The proportion of a submission's automated tests that execute successfully against its own implementation. | Directly grounded in the maturity of automated test-execution tooling documented across the reviewed automatic evaluation systems. | Literature Review (per QPES §6, §18) | All nine project types | Supported |
| Test Design Adequacy | The degree to which a submission's tests are judged to meaningfully exercise relevant behavior and edge cases, beyond mere presence or raw pass rate. | Directly named by QPES itself as an example AI-Assisted judgment within the Testability domain. | QPES §12.4 | All nine project types | Supported |
| Reproducible Benchmark Verification | Verification of a submission's performance against a fixed, standardized benchmark or held-out evaluation set. | Directly evidenced by the literature review's discussion of benchmark/leaderboard-based competition judging. | Literature Review (Kaggle leaderboard methodology; ACM SIGKDD KDD Cup; IEEE CIS/CEC, Research §5.2, §5.6) | AI/ML Projects; Data Science Projects | Supported |

---

## 3.9 Reusability

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Component Coupling | The degree to which a submission's components exhibit low coupling, a structural characteristic associated with reuse potential. | Directly named in QPES §11's own description of this domain. | ISO/IEC 25010 (per QPES §11) | All nine project types | Supported |
| Interface Generality | The degree to which a submission's components expose interfaces general enough to be reused outside their original context. | Not directly named by any single reviewed source; proposed here only as a plausible extension of the Component Coupling construct. | QOYN Design Decision (candidate) | All nine project types | Requires Design Decision — no reviewed source names this criterion directly; inclusion would require an explicit QOYN Design Decision to define it precisely. |

**Cross-reference note (QOYN Design Decision):** see §3.2's cross-reference note — Component Coupling above is closely related to, but retained as distinct from, Architecture's Modularity / Component Decomposition criterion. Both trace to ISO/IEC 25010's Maintainability–Modularity sub-characteristic.

---

## 3.10 Readability

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Automated Readability Proxy | A structural, code-feature-based measure correlated with human judgments of code comprehensibility. | Directly named in QPES §11/§18 as the grounding for this domain. | Literature Review (Buse & Weimer readability research, per QPES §11, §18) | All nine project types | Supported |
| Human-Perceived Readability Corroboration | Comparison of an automated readability proxy's output against human-centered judgment, to detect divergence between the proxy and actual human perception. | Directly evidenced by a specific literature source re-examining automated readability models against human-centered evaluation. | Literature Review ("Reassessing Java Code Readability Models with a Human-Centered Approach," per QPES §18) | All nine project types | Supported |

---

## 3.11 Documentation

**Cross-reference note (QOYN Design Decision):** Dataset / Model Documentation below and Code & Data Availability (§3.13, Reproducibility) both concern disclosure of a dataset or model, but address different aspects of it — Documentation assesses descriptive content quality (motivation, composition, limitations), while Reproducibility assesses actual artifact accessibility and executability. Similarly, Structured Disclosure Checklist Compliance below and Broader Impact / Ethical Risk Disclosure (§3.16, Ethics) both derive in part from the same NeurIPS Paper Checklist, addressing different items within it (general disclosure completeness versus the checklist's specific "Broader Impacts" and "Code of Ethics" items). Neither of these distinctions is drawn explicitly by the cited sources; both are interpretive choices made in this chapter.

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Documentation Completeness | The degree to which a submission includes the life-cycle documentation content items expected for its type. | Directly grounded in the recognized life-cycle documentation content standard cited by QPES §11. | ISO/IEC/IEEE 15289 (per QPES §11); further corroborated for Robotics by RoboCupJunior's Technical Documentation Paper requirement, which structures documentation across Electrical, Mechanical, Software, and Presentation sub-domains, Research §8.3 | All nine project types | Supported |
| User Documentation Quality | The clarity and usability of documentation intended for a submission's end users. | Directly grounded in the recognized user-documentation standard cited by QPES §11. | ISO/IEC 26515 (per QPES §11) | All nine project types | Supported |
| Dataset / Model Documentation | Structured disclosure of a dataset's or model's motivation, composition, collection process, intended use, and known limitations. | Directly evidenced by two widely cited literature sources (Datasheets for Datasets; Model Cards for Model Reporting) establishing this as a distinct documentation practice for data-centric and model-centric submissions. | Literature Review (Gebru et al., "Datasheets for Datasets"; Mitchell et al., "Model Cards for Model Reporting," Research §5.6) | AI/ML Projects; Data Science Projects | Supported |
| Structured Disclosure Checklist Compliance | Presence of a structured set of required disclosures (e.g., limitations, compute resources, licensing, ethical considerations) accompanying a submission. | Directly evidenced by the literature review's discussion of the NeurIPS Paper Checklist as a structured, presence-checkable disclosure requirement. | Literature Review (NeurIPS Paper Checklist, Research §5.6) | AI/ML Projects | Supported |
| Security Assessment Report Structure | Presence of a security-assessment report structured into the phases recognized by an established penetration-testing methodology, including a distinct executive summary and technical detail section. | Directly evidenced by the literature review's discussion of PTES as the process standard commonly used to structure cybersecurity capstone and engagement reporting. | Literature Review (Penetration Testing Execution Standard, Research §9.6) | Cybersecurity | Supported |
| IoT Threat Model & Data-Flow Documentation | Presence of documentation identifying a submission's system components, trust boundaries, data flows, and associated attack patterns for an IoT system. | Directly evidenced by the literature review's discussion of an IoT capstone requiring creation of data-flow diagrams, threat models, and documented understanding of attack patterns. | Literature Review (ASEE, "A Capstone Project: Designing an IoT Threat Modeling to Prevent Cyber Attacks," Research §7.1) | IoT | Supported |

---

## 3.12 User Experience

**Terminology note:** this domain reconciles several source terms — ISO/IEC 25010's "Usability" (2011) / "Interaction Capability" (2023), Nielsen's "usability heuristics," and Google's "User Experience" test category — all treated in the literature review as addressing the same underlying construct. QRS Chapter 2 adopted "User Experience" as the unifying domain name; this chapter continues that convention.

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Usability Heuristic Conformance | The degree to which a submission's interface conforms to recognized usability heuristics (e.g., visibility of system status, error prevention, consistency and standards). | Directly evidenced by the literature review's discussion of Nielsen's widely used heuristic-evaluation framework. | Literature Review (Nielsen's 10 Usability Heuristics, Research §2.6) | Web Applications; Mobile Applications; Desktop Applications | Supported |
| Accessibility Conformance | The degree to which a submission's interface meets recognized accessibility success criteria across principles of perceivability, operability, understandability, and robustness. | Directly evidenced by the literature review's discussion of WCAG as the de facto accessibility standard for web interfaces. | Literature Review (W3C Web Content Accessibility Guidelines 2.2, Research §2.6) | Web Applications; Mobile Applications | Supported |
| Interaction Design Consistency | The degree to which interface behavior and terminology remain consistent across a submission. | Directly evidenced by Nielsen's "consistency and standards" heuristic and by named industrial UX test categories addressing consistency. | Literature Review (Nielsen's Usability Heuristics; Google Android Core App Quality Guidelines, Research §2.6, §3.6) | All nine project types (most directly evidenced for Web and Mobile Applications) | Supported |
| Content Accessibility Descriptors | Presence and correctness of specific accessibility-supporting content features (e.g., text alternatives for non-text content, sufficient contrast, adequately sized interactive targets). | Directly evidenced by named accessibility and mobile-platform criteria addressing these specific, checkable features. | Literature Review (WCAG 2.2; Google Android Core App Quality Guidelines, Research §2.6, §3.6) | Web Applications; Mobile Applications | Supported |

---

## 3.13 Reproducibility

**Terminology note:** NeurIPS uses "Reproducibility" as a checklist category; the ACM Artifact Review and Badging Policy uses tiered badge names ("Available," "Functional," "Reproduced," "Replicated," "Reusable"); Papers with Code frames the same underlying concern as "Code Completeness." All are treated here as addressing a single domain, with criteria named to reflect the most common underlying action being verified (availability, executability, and independent verification of claimed results).

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Code & Data Availability | Whether a submission's source code, dependencies, and (where applicable) data are made available in a documented, accessible form. | Directly evidenced by the ACM "Artifact Available" badge and the first item of the Papers with Code checklist (dependencies documented). | ACM (Artifact Review and Badging Policy); Literature Review (Papers with Code ML Code Completeness Checklist, Research §5.6) | AI/ML Projects; Data Science Projects | Supported |
| Executable Reproduction | Whether a submission includes the specific training and evaluation procedures needed to independently execute it. | Directly evidenced by the ACM "Artifact Functional" badge and the training/evaluation-script items of the Papers with Code checklist. | ACM (Artifact Review and Badging Policy); Literature Review (Papers with Code ML Code Completeness Checklist, Research §5.6) | AI/ML Projects; Data Science Projects | Supported |
| Result Reproduction Verification | Whether independent execution of a submission's provided artifacts supports its claimed results. | Directly evidenced by the ACM "Artifact Reproduced" badge. | ACM (Artifact Review and Badging Policy, Research §1.2, §5.3) | AI/ML Projects; Data Science Projects | Supported |
| Pretrained Artifact Availability | Whether pretrained model weights or equivalent trained artifacts are provided alongside a submission. | Directly evidenced by a named item of the Papers with Code checklist, and by the literature review's empirical finding correlating this item's presence with community-perceived repository usefulness. | Literature Review (Papers with Code ML Code Completeness Checklist, Research §5.6) | AI/ML Projects | Requires Design Decision — the criterion's scope is inherently narrow (trained model artifacts); whether an analogous criterion should be defined for non-model-producing project types is unresolved. |

---

## 3.14 Data Quality

**Terminology note:** ISO/IEC 25012 and the newer ISO/IEC 5259 series name overlapping "inherent" data-quality characteristics (accuracy, completeness, consistency, credibility, currentness). This chapter uses ISO/IEC 25012's characteristic names as the base terminology, noting that ISO/IEC 5259 Part 2 provides a newer, analytics/ML-specific operationalization of the same underlying constructs.

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Data Accuracy | The degree to which data values correctly represent the true value of the intended attribute. | Directly named as an inherent data-quality characteristic. | ISO/IEC 25012; ISO/IEC 5259 Part 2 | Data Science Projects; AI/ML Projects | Supported |
| Data Completeness | The degree to which subject data associated with an entity has values for all expected attributes and related instances. | Directly named as an inherent data-quality characteristic. | ISO/IEC 25012; ISO/IEC 5259 Part 2 | Data Science Projects; AI/ML Projects | Supported |
| Data Consistency | The degree to which data is free from contradiction and coherent with other data in a specific context of use. | Directly named as an inherent data-quality characteristic. | ISO/IEC 25012; ISO/IEC 5259 Part 2 | Data Science Projects; AI/ML Projects | Supported |
| Data Currentness | The degree to which data has attributes that are of the right age in a specific context of use. | Directly named as an inherent data-quality characteristic. | ISO/IEC 25012 | Data Science Projects; AI/ML Projects | Supported |
| Labeling / Annotation Quality | The degree to which labels or annotations applied to training or evaluation data are correct and consistent. | Directly evidenced by ISO/IEC 5259 Part 4's process framework, which explicitly extends data-quality concepts to labeling for supervised and semi-supervised learning. | ISO/IEC 5259 Part 4 | AI/ML Projects | Supported |
| Data Credibility / Provenance | The degree to which data is regarded as true and believable, based on the trustworthiness of its source. | Directly named as an inherent data-quality characteristic. | ISO/IEC 25012 | Data Science Projects; AI/ML Projects | Requires Design Decision — the literature review notes this characteristic requires investigation of a data source's provenance beyond what is typically inferable from a submitted dataset alone. |

---

## 3.15 Safety

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Hazard Identification & Risk Assessment Documentation | Presence of documentation identifying foreseeable hazards a submission's physical system may present, and the risk-reduction measures taken in response. | Directly grounded in the hazard-identification and risk-reduction structure of the reviewed robot-safety standards. | ISO 10218-1/-2; ISO 13482 | Robotics Projects | Supported |
| Harm Avoidance | The degree to which a submission avoids states leading to harm to people, property, or the environment under intended and reasonably foreseeable use. | Directly named as the Safety characteristic added to ISO/IEC 25010 in its 2023 revision. | ISO/IEC 25010:2023 | Robotics Projects | Supported |
| Physical / Operational Constraint Compliance | Compliance with defined physical or operational limits (e.g., dimensional or power constraints) applicable to a robotic system's operating context. | Directly evidenced by named physical-constraint judging criteria in the literature review, though the mechanism by which such constraints could be verified within QOYN's evidence-based evaluation architecture is not established. | Literature Review (IEEE SoutheastCon Hardware Competition constraints, Research §8.2) | Robotics Projects | Requires Design Decision — QPES's Evidence Collection layer (§9.2) is defined in terms of automated extraction from submitted artifacts; verifying physical hardware constraints may require evidence-collection techniques not yet defined. |

---

## 3.16 Professional & Ethical Responsibility (Ethics)

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Licensing Compliance | Evidence that a submission's use of third-party components, code, or assets complies with applicable licensing terms. | Directly named by QPES §11 as an example area of this domain. | ABET Outcome 4 (per QPES §11) | All nine project types | Supported |
| Data Handling & Privacy Practice | Evidence of legally and ethically sound handling of any personal or sensitive data processed by a submission. | Directly named by QPES §11 as an example area of this domain, and corroborated by the literature review's discussion of privacy as a trustworthiness property for AI systems. | ABET Outcome 4 (per QPES §11); ISO/IEC TR 24028 | All nine project types | Supported |
| Academic Integrity / Originality of Work | Evidence that a submission represents the submitter's own work or appropriately attributes the work of others. | Directly named by QPES §11 as an example area of this domain. | ABET Outcome 4 (per QPES §11) | All nine project types | Supported |
| Fairness & Bias Disclosure | Disclosure of a submission's performance across relevant subgroups, where applicable, to surface potential disparate impact. | Directly evidenced by the literature review's discussion of disaggregated subgroup analysis in Model Cards and of fairness as a named trustworthiness property for AI systems. | Literature Review (Mitchell et al., "Model Cards for Model Reporting"; ISO/IEC TR 24028, Research §5.6) | AI/ML Projects | Supported |
| Broader Impact / Ethical Risk Disclosure | A narrative disclosure of a submission's potential ethical risks or broader societal impact. | Directly evidenced by the literature review's finding that this is a standard, consistently narrative (never numerically scored) disclosure requirement across AI/ML and data-mining venues. | Literature Review (NeurIPS Paper Checklist "Broader Impacts"; ACM SIGKDD "Ethics" criterion, Research §5.6, §5.7) | AI/ML Projects; Data Science Projects | Supported |

---

## 3.17 Professional Communication

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Written Report Clarity & Structure | The clarity, organization, and completeness of a submission's accompanying written report relative to its stated objectives. | Directly named by ABET Outcome 3, and corroborated by university marking criteria requiring report quality assessment. | ABET Outcome 3 (per QPES §11); Literature Review (University of Sussex marking criteria, Research §2.1) | All nine project types | Supported |
| Oral / Presentation Communication | The clarity and effectiveness with which a submission is presented and explained verbally. | Directly named by ABET Outcome 3, and corroborated by the literature review's finding that a presentation component recurs across nearly every category examined. | ABET Outcome 3 (per QPES §11); Literature Review (Research §1.4, §11.1; further corroborated for Robotics by RoboCupJunior's Poster Design & Presentation component and Group Team Interview, Research §8.3) | All nine project types | Supported |
| Audience-Appropriate Communication | The degree to which communication about a submission is adapted to the knowledge and needs of its intended audience. | Directly named by the EAC formulation of Outcome 3 ("communicate effectively with a range of audiences"). | ABET Outcome 3 (EAC formulation, per Research §1.1) | All nine project types | Supported |

---

## 3.18 Teamwork & Process

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Collaborative Process Evidence | Evidence of an effective collaborative development process (e.g., task tracking, iterative check-ins, distributed contribution). | Directly named by ABET Outcome 5, and directly evidenced by a university capstone's documented "Technical Process" assessment based on commit cadence and issue tracking. | ABET Outcome 5 (per QPES §11); Literature Review (Carnegie Mellon University Data Science Capstone, Research §5.1; further corroborated for Robotics by RoboCupJunior's Group Team Interview "Teamwork & Communication" sub-criterion, Research §8.3) | All nine project types | Supported |
| Role / Leadership Distribution | Evidence that team members shared leadership responsibility and collaboratively established goals and plans. | Directly named by the EAC formulation of Outcome 5, which specifically references shared leadership and collaborative goal-setting. | ABET Outcome 5 (EAC formulation, per Research §1.1) | All nine project types | Supported |
| Peer Evaluation Input | Structured input from team members evaluating one another's contribution to a submission. | Directly evidenced by a university capstone's use of team and inner-team peer review as a component of its overall evaluation. | Literature Review (Carnegie Mellon University Data Science Capstone, Research §5.1) | All nine project types | Supported |

---

## 3.19 Innovation / Design Quality

**Terminology note:** this chapter treats "Novelty" (Rutgers University's panel-judged criterion), "Innovation and Creativity" (multiple IEEE competitions), and "Innovation" (Ludum Dare's game-jam rating category) as the same underlying construct, normalized here as "Novelty Relative to Existing Solutions." Rutgers' companion criterion "Usefulness" is treated as a distinct criterion (Problem-Solution Fit) rather than folded into novelty, since it concerns applicability rather than originality. Rutgers' third criterion, "Feasibility," is not repeated here; it is addressed under Functional Correctness (§3.1) for the reasons stated there.

| Criterion | Description | Why It Belongs to This Domain | Supporting Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| Novelty Relative to Existing Solutions | The degree to which a submission's approach is original relative to existing, known solutions to the same problem. | Directly evidenced across multiple independent competition and university sources as a named judging criterion. | Literature Review (Rutgers University Data Science Capstone; IEEE Signal Processing Cup; IEEE Region 10 Innovation Challenge; Ludum Dare, Research §5.1, §5.2, §10.6) | All nine project types | Supported |
| Problem-Solution Fit / Usefulness | The degree to which a submission's approach appropriately addresses the real need or problem it targets. | Directly evidenced by Rutgers University's panel-judged "Usefulness" criterion. | Literature Review (Rutgers University Data Science Capstone, Research §6.1) | All nine project types | Supported |
| Creative / Design Approach Quality | The degree to which a submission's design approach reflects creative, non-formulaic problem-solving. | Directly evidenced by named "creativity" judging criteria across multiple IEEE competitions. | Literature Review (IEEE Region 10 Innovation Challenge; IEEE Industrial Electronics Society competition; IEEE CASS Student Design Competition, Research §5.2, §7.2) | All nine project types | Supported |

**Note carried forward from the literature review:** across every source examined, this domain was consistently identified as having the least support for automated evaluation of any domain in this specification, including within IEEE competitions that rely specifically on human panels for this judgment (Research §11.3; QPES §11's note on this domain). This chapter records the domain's constituent criteria as candidates; it does not determine how they will ultimately be classified under QPES §12, which is reserved for a later specification.

---

## 3.20 Criteria Traceability Matrix

The following matrix consolidates every candidate criterion identified in this chapter, its domain, its primary supporting source(s), and its most directly evidenced applicable project type(s). Status flags carry forward from the domain sections above. No ordering in this matrix implies rank or priority.

| # | Domain | Criterion | Primary Source(s) | Applicable Project Types | Status |
|---|---|---|---|---|---|
| 1 | Functional Correctness | Requirements Coverage (Functional Completeness) | ISO/IEC 25010 | All nine | Supported |
| 2 | Functional Correctness | Output Correctness | ISO/IEC 25010 | All nine | Supported |
| 3 | Functional Correctness | Functional Appropriateness | ISO/IEC 25010 | All nine | Supported |
| 4 | Functional Correctness | Build & Execution Success | QPES §5; Literature Review (incl. Robotics corroboration, Research §8.3) | All nine | Supported |
| 5 | Architecture | Modularity / Component Decomposition | ISO/IEC 25010; Literature Review | All nine | Supported |
| 6 | Architecture | Reference Architecture Conformance | ISO/IEC 30141; Literature Review | IoT | Supported |
| 7 | Architecture | Design-Implementation Alignment | Literature Review | Game Development | Requires Design Decision |
| 8 | Maintainability | Analysability | ISO/IEC 25010 | All nine | Supported |
| 9 | Maintainability | Modifiability | ISO/IEC 25010 | All nine | Supported |
| 10 | Maintainability | Computed Maintainability Proxy | Literature Review | All nine | Supported |
| 11 | Maintainability | Technical Debt Ratio | Literature Review | All nine | Supported |
| 12 | Reliability | Fault Tolerance | ISO/IEC 25010 | All nine | Supported |
| 13 | Reliability | Recoverability | ISO/IEC 25010 | All nine | Supported |
| 14 | Reliability | Structural Reliability Weakness Detection | ISO/IEC 5055 | All nine | Supported |
| 15 | Reliability | Stability Under Execution | Literature Review | Mobile; Desktop | Supported |
| 16 | Security | Confidentiality | ISO/IEC 25010 | All nine | Supported |
| 17 | Security | Integrity | ISO/IEC 25010 | All nine | Supported |
| 18 | Security | Authenticity / Access Control | ISO/IEC 25010 (+ QOYN Design Decision for "Access Control" addition) | All nine | Supported |
| 19 | Security | Structural Security Weakness Detection | ISO/IEC 5055 | All nine | Supported |
| 20 | Security | Security Control Coverage | ISO/IEC 27001/27002; Literature Review | Cybersecurity | Supported |
| 21 | Security | Known Vulnerability Pattern Absence | Literature Review | IoT; Web; Cybersecurity | Supported |
| 22 | Security | Dynamic Vulnerability Remediation / Challenge Completion Verification | Literature Review (CyberPatriot; National Cyber League; DEF CON, Research §9.2) | Cybersecurity | Supported |
| 23 | Performance Efficiency | Time Behaviour | ISO/IEC 25010 | All nine | Supported |
| 24 | Performance Efficiency | Resource Utilization | ISO/IEC 25010 | All nine | Supported |
| 25 | Performance Efficiency | Capacity | ISO/IEC 25010 | All nine | Supported |
| 26 | Performance Efficiency | Structural Performance Weakness Detection | ISO/IEC 5055 | All nine | Supported |
| 27 | Compatibility | Co-existence | ISO/IEC 25010 | All nine | Supported |
| 28 | Compatibility | Interoperability | ISO/IEC 25010; ISO/IEC 30141; Literature Review | IoT | Supported |
| 29 | Compatibility | Cross-Environment Compatibility | Literature Review | Web; Mobile; Desktop | Supported |
| 30 | Testing / Testability | Test Coverage | Literature Review | All nine | Supported |
| 31 | Testing / Testability | Test Execution Pass Rate | Literature Review | All nine | Supported |
| 32 | Testing / Testability | Test Design Adequacy | QPES §12.4 | All nine | Supported |
| 33 | Testing / Testability | Reproducible Benchmark Verification | Literature Review | AI/ML; Data Science | Supported |
| 34 | Reusability | Component Coupling | ISO/IEC 25010 (see cross-reference note, §3.9) | All nine | Supported |
| 35 | Reusability | Interface Generality | QOYN Design Decision (candidate) | All nine | Requires Design Decision |
| 36 | Readability | Automated Readability Proxy | Literature Review | All nine | Supported |
| 37 | Readability | Human-Perceived Readability Corroboration | Literature Review | All nine | Supported |
| 38 | Documentation | Documentation Completeness | ISO/IEC/IEEE 15289 (incl. Robotics corroboration, Research §8.3) | All nine | Supported |
| 39 | Documentation | User Documentation Quality | ISO/IEC 26515 | All nine | Supported |
| 40 | Documentation | Dataset / Model Documentation | Literature Review | AI/ML; Data Science | Supported |
| 41 | Documentation | Structured Disclosure Checklist Compliance | Literature Review | AI/ML | Supported |
| 42 | Documentation | Security Assessment Report Structure | Literature Review | Cybersecurity | Supported |
| 43 | Documentation | IoT Threat Model & Data-Flow Documentation | Literature Review (Research §7.1) | IoT | Supported |
| 44 | User Experience | Usability Heuristic Conformance | Literature Review | Web; Mobile; Desktop | Supported |
| 45 | User Experience | Accessibility Conformance | Literature Review | Web; Mobile | Supported |
| 46 | User Experience | Interaction Design Consistency | Literature Review | All nine (most: Web, Mobile) | Supported |
| 47 | User Experience | Content Accessibility Descriptors | Literature Review | Web; Mobile | Supported |
| 48 | Reproducibility | Code & Data Availability | ACM; Literature Review | AI/ML; Data Science | Supported |
| 49 | Reproducibility | Executable Reproduction | ACM; Literature Review | AI/ML; Data Science | Supported |
| 50 | Reproducibility | Result Reproduction Verification | ACM | AI/ML; Data Science | Supported |
| 51 | Reproducibility | Pretrained Artifact Availability | Literature Review | AI/ML | Requires Design Decision |
| 52 | Data Quality | Data Accuracy | ISO/IEC 25012; ISO/IEC 5259 | Data Science; AI/ML | Supported |
| 53 | Data Quality | Data Completeness | ISO/IEC 25012; ISO/IEC 5259 | Data Science; AI/ML | Supported |
| 54 | Data Quality | Data Consistency | ISO/IEC 25012; ISO/IEC 5259 | Data Science; AI/ML | Supported |
| 55 | Data Quality | Data Currentness | ISO/IEC 25012 | Data Science; AI/ML | Supported |
| 56 | Data Quality | Labeling / Annotation Quality | ISO/IEC 5259 Part 4 | AI/ML | Supported |
| 57 | Data Quality | Data Credibility / Provenance | ISO/IEC 25012 | Data Science; AI/ML | Requires Design Decision |
| 58 | Safety | Hazard Identification & Risk Assessment Documentation | ISO 10218; ISO 13482 | Robotics | Supported |
| 59 | Safety | Harm Avoidance | ISO/IEC 25010:2023 | Robotics | Supported |
| 60 | Safety | Physical / Operational Constraint Compliance | Literature Review | Robotics | Requires Design Decision |
| 61 | Ethics | Licensing Compliance | ABET Outcome 4 | All nine | Supported |
| 62 | Ethics | Data Handling & Privacy Practice | ABET Outcome 4; ISO/IEC TR 24028 | All nine | Supported |
| 63 | Ethics | Academic Integrity / Originality of Work | ABET Outcome 4 | All nine | Supported |
| 64 | Ethics | Fairness & Bias Disclosure | Literature Review; ISO/IEC TR 24028 | AI/ML | Supported |
| 65 | Ethics | Broader Impact / Ethical Risk Disclosure | Literature Review | AI/ML; Data Science | Supported |
| 66 | Professional Communication | Written Report Clarity & Structure | ABET Outcome 3; Literature Review | All nine | Supported |
| 67 | Professional Communication | Oral / Presentation Communication | ABET Outcome 3; Literature Review (incl. Robotics corroboration, Research §8.3) | All nine | Supported |
| 68 | Professional Communication | Audience-Appropriate Communication | ABET Outcome 3 (EAC, per Research §1.1) | All nine | Supported |
| 69 | Teamwork & Process | Collaborative Process Evidence | ABET Outcome 5; Literature Review (incl. Robotics corroboration, Research §8.3) | All nine | Supported |
| 70 | Teamwork & Process | Role / Leadership Distribution | ABET Outcome 5 (EAC, per Research §1.1) | All nine | Supported |
| 71 | Teamwork & Process | Peer Evaluation Input | Literature Review | All nine | Supported |
| 72 | Innovation / Design Quality | Novelty Relative to Existing Solutions | Literature Review | All nine | Supported |
| 73 | Innovation / Design Quality | Problem-Solution Fit / Usefulness | Literature Review | All nine | Supported |
| 74 | Innovation / Design Quality | Creative / Design Approach Quality | Literature Review | All nine | Supported |

---

## 3.21 Open Design Questions

The following questions are raised by this chapter's analysis and are not resolved here. They are recorded for future architectural and rubric-design work, not answered by this specification.

1. **Physical-evidence gap.** QPES's Evidence Collection layer (§9.2) is defined in terms of automated extraction from submitted artifacts. It is unresolved how criteria requiring inspection of a physical system (e.g., Safety §3.15's Physical/Operational Constraint Compliance) would be evidenced under this architecture without a defined physical-evidence-collection mechanism.
2. **Scope of Design-Implementation Alignment.** The Architecture domain's Design-Implementation Alignment criterion (§3.2) is evidenced by a single academic source scoped to Game Development. Whether this criterion should be generalized to other project types, or remain scoped to Game Development only, is unresolved.
3. **ABET commission-specific wording.** This chapter normalizes CAC and EAC outcome wording for Communication, Ethics, and Teamwork criteria. Whether a given submission should be evaluated against its specific accrediting commission's exact outcome wording, where known, or against the normalized construct used throughout this chapter, is unresolved.
4. **Scope of Pretrained Artifact Availability.** Whether an analogous "build/release artifact availability" criterion should be defined for non-model-producing project types (e.g., a compiled Desktop Application binary, a deployed Web Application build), or whether this criterion should remain scoped narrowly to AI/ML, is unresolved.
5. **Reusability's Interface Generality criterion.** This candidate criterion (§3.9) is not directly named in any reviewed source. Whether to adopt it as a QOYN Design Decision, define it more precisely first, or omit it from any future rubric, is unresolved.
6. **Automatability ceiling of Innovation/Design Quality.** The literature review consistently finds this domain's criteria to have the least support for automated evaluation of any domain examined (Research §11.3). Whether this domain's criteria should therefore be documented, in a future chapter, as permanently Human-Judgment-only under QPES §12, rather than eligible for AI-Assisted classification, is unresolved.
7. **Reclassification of Rutgers' "Feasibility" criterion.** This chapter maps Rutgers' "Feasibility" criterion to Functional Correctness/Architecture rather than to Innovation/Design Quality (§3.1, §3.19). Whether this reclassification should generalize to any future source using "feasibility" in a different sense is unresolved.
8. **Data Credibility/Provenance evidentiary limits.** The literature review notes that assessing data credibility requires investigating a data source's provenance beyond what is typically inferable from a submitted dataset alone (§3.14). Whether and how this criterion could be evidenced within QOYN's evaluation architecture is unresolved.
9. **Common Criteria (ISO/IEC 15408) assurance-level assignment.** Evaluation Assurance Level (EAL) assignment under ISO/IEC 15408 presumes evaluation by an accredited external testing laboratory, a context QOYN's evaluation architecture does not currently define. Whether any EAL-adjacent criterion belongs in a future rubric, and if so how it would be scoped, is unresolved.
10. **Status of criteria tied to peer-review-flagged claims.** Certain literature-review claims underlying potential criteria (e.g., the IEEE BigData Cup "pass^3" metric, the PEGI 2026 rules overhaul) were flagged by the peer review as requiring independent verification (Review §7, §14). This chapter excludes criteria built directly on those specific claims (see §3.22); whether to revisit them once independently verified is unresolved.

---

## 3.22 Candidate Criteria Not Included (with reasons)

The following criteria were considered during this chapter's analysis of the source documents but are explicitly not included as candidates above.

| Candidate | Source | Reason for Exclusion |
|---|---|---|
| ESRB / PEGI content-rating classification | Research §10.5 | These are content-classification frameworks answering "who is this appropriate for," explicitly distinguished in the literature review from quality-evaluation criteria. |
| IEEE BigData Cup "pass@1 / pass^3" metric | Research §6.2 | The peer review flagged the "pass^3" notation as an unusual construction inconsistent with standard "pass@k" notation, likely a transcription artifact requiring independent verification before use (Review §7). |
| RoboCupJunior point-total-derived criteria | Research §8.3 | The peer review identified an internal arithmetic inconsistency in the reviewed scoring breakdown (Review §7); in any case, this chapter is prohibited from deriving or reproducing point-based criteria. |
| FIRST Robotics "Cultural Awards" (Judges' Award, Rookie All-Star, etc.) | Research §8.3 | These are panel-deliberated award categories with no published structural or numeric criteria, and do not map to any domain defined in Chapter 2. |
| Sportsmanship (RoboCupJunior) | Research §8.3 | A behavior-based, panel-judged criterion with no clear mapping to any domain defined in Chapter 2; would require a new "Conduct" domain not currently established. |
| Ludum Dare "Fun," "Humor," "Mood" categories | Research §11.3 | The literature review explicitly concludes these are not meaningfully evaluable beyond first-person human experience, and correspond to no Objective, AI-Assisted, or structurally-evidenced criterion identified in this chapter. |
| Diversity & Inclusion, Stakeholder Engagement, Operational Efficiency metrics | Research §7.2 (IEEE TEMS IoT & AI Challenge) | These are program- or competition-management metrics rather than project-artifact evaluation criteria. |
| Loot-box / monetization-mechanic detection | Research §10.5 | Tied to the PEGI "2026 rules overhaul" claim, which the peer review flagged as insufficiently verified (Review §7, §14). |
| NIST AI Risk Management Framework-derived criteria | Review §13 | Identified by the peer review as absent from the literature review's evidentiary base, not as a finding within it; not introduced here as a new, unreviewed standard. |
| EU AI Act-derived criteria | Review §13 | Same reason as above. |
| MITRE ATT&CK-derived criteria | Review §13 | Same reason as above. |
| IEC 62443-derived criteria | Review §13 | Same reason as above. |

---

## 3.23 Revision Summary

This section records every modification made to Chapter 3 in response to the independent peer review of Chapter 3 (conducted separately from, and subsequent to, the original drafting of this chapter). Only the peer review's accepted minor findings were addressed. No evaluation domain, standard, weight, score, or passing threshold was introduced, and the chapter's overall structure is unchanged.

**1. Fixed incorrect citations.**
- §3.17 (Audience-Appropriate Communication) and §3.18 (Role / Leadership Distribution): corrected the source citation from "ABET Outcome 3/5 (EAC formulation, per QPES §7.3)" to "(EAC formulation, per Research §1.1)," since QPES §7.3 documents only the CAC's outcome wording and does not contain the EAC-specific phrasing these two criteria rely on. The EAC outcome wording is documented in Research §1.1.
- §3.0: clarified that the normalization note's citation to QPES §7.3 applies to CAC wording only, and that full CAC/EAC side-by-side wording is documented in Research §1.1.

**2. Fixed section-number references (peer review citations).**
- §3.21, Open Design Question 10: corrected "(Review §7, §8, §14)" to "(Review §7, §14)," removing an incorrect reference to Review §8 (Citation Review), which does not discuss the PEGI or IEEE BigData Cup claims in question.
- §3.22, RoboCupJunior row: corrected "(Review §7, §12)" to "(Review §7)," removing an incorrect reference to Review §12 (Contradictions), which does not discuss the RoboCupJunior scoring inconsistency.
- §3.22, Loot-box row: corrected "(Review §8, §14)" to "(Review §7, §14)," for the same reason as Open Design Question 10.

**3. Resolved duplicated/overlapping criteria where appropriate.**
- Added a cross-reference note (marked QOYN Design Decision) between §3.2's Modularity / Component Decomposition and §3.9's Component Coupling, both traceable to ISO/IEC 25010's Maintainability–Modularity sub-characteristic, clarifying that they are closely related rather than independent, without merging or removing either criterion.
- Added a cross-reference note (marked QOYN Design Decision) in §3.11 clarifying the relationship between Dataset / Model Documentation and Reproducibility's Code & Data Availability, and between Structured Disclosure Checklist Compliance and Ethics' Broader Impact / Ethical Risk Disclosure, both pairs partially derived from overlapping sources.

**4. Added missing cross-references.**
- The three cross-reference notes described under item 3 above.
- §3.0 now explicitly states the rationale for folding IEEE competition citations into the "Literature Review" source label rather than giving IEEE its own label, marked as a QOYN Design Decision.

**5. Clarified terminology where requested.**
- §3.5 now includes a terminology note (marked QOYN Design Decision) explaining that "Access Control" was appended to the ISO/IEC 25010 sub-characteristic "Authenticity" as an editorial addition, and explicitly notes that two further ISO/IEC 25010 Security sub-characteristics (Non-repudiation, Accountability) are not separately decomposed into criteria in this draft.

**6. Improved Robotics coverage using only sources already present in the Research document.**
- §3.1 (Build & Execution Success): added corroborating citations to RoboCupJunior's Gameplay Tournament and the DARPA Robotics Challenge's task-completion scoring (Research §8.3).
- §3.11 (Documentation Completeness): added a corroborating citation to RoboCupJunior's Technical Documentation Paper requirement (Research §8.3).
- §3.17 (Oral / Presentation Communication): added a corroborating citation to RoboCupJunior's Poster Design & Presentation component (Research §8.3).
- §3.18 (Collaborative Process Evidence): added a corroborating citation to RoboCupJunior's Group Team Interview "Teamwork & Communication" sub-criterion (Research §8.3).
- No changes were made to the Architecture or Reliability domains' Robotics coverage: the Research document does not contain a Robotics-specific source directly evidencing these two domains beyond what is already cited generically, and no citation was added there to avoid overstating the evidentiary basis.

**7. Improved Cybersecurity coverage using only sources already present in the Research document.**
- §3.5 (Security): added one new criterion, "Dynamic Vulnerability Remediation / Challenge Completion Verification," sourced from the literature review's discussion of CyberPatriot, National Cyber League, and DEF CON (Research §9.2, §11.3) — sources already cited elsewhere in QRS Chapter 1 §1.8 and the Research document, not newly introduced. This addresses the previously unrepresented dynamic/task-completion verification mechanic, distinct from the existing static/structural weakness-detection and control-mapping criteria.

**8. Improved IoT documentation coverage using only existing sources.**
- §3.11 (Documentation): added one new criterion, "IoT Threat Model & Data-Flow Documentation," sourced from the literature review's discussion of an IoT capstone requiring threat models and data-flow diagrams (Research §7.1) — a source already cited elsewhere in this chapter's Architecture domain (§3.2) and in QRS Chapter 1 §1.6, not newly introduced.

**9. Marked design decisions as QOYN Design Decisions.**
- The Architecture/Reusability cross-reference note (§3.2, §3.9), the Documentation cross-reference note (§3.11), the Authenticity/Access Control terminology addition (§3.5), and the IEEE/Literature-Review source-labeling convention (§3.0) are now each explicitly marked "(QOYN Design Decision)," since each is an editorial clarification made in this chapter rather than a distinction drawn by any source. The pre-existing "Interface Generality" candidate (§3.9) was already correctly marked as a QOYN Design Decision and required no change.

**Consequential update.** §3.20's Criteria Traceability Matrix was renumbered from 72 to 74 rows to incorporate the two new criteria added under items 7 and 8 above, inserted in their respective domain groupings (Security; Documentation). No other row was altered in substance beyond the source-citation enrichments described under item 6.

**Not changed.** No new evaluation domain was introduced. No standard not already present in QPES, the Research document, or the Peer Review document was introduced. No weight, score, rank, or passing threshold was added anywhere in the chapter. The chapter's section structure (§3.0–§3.22, now §3.0–§3.23) and its overall scope remain otherwise as originally drafted.

---

---

# Chapter 4 – Evaluation Methodology

> **Status of this chapter:** Chapter 4 defines **how** every criterion approved in Chapter 3 (frozen per `QRS_Chapter3_Approval.md`) is evaluated. It assigns no score, no weight, no passing threshold, no API, no prompt, and no data format. "Expected Confidence" below is a qualitative band describing the reliability characteristics of an evaluation method, not a numeric score of any submission. "Evidence Priority" and "Minimum Evidence Required" describe evidentiary sufficiency, not scoring. All methodology is stated at the conceptual level established by QPES §9 (Evaluation Architecture), which itself "does not name technologies, services, endpoints, or storage mechanisms" — this chapter follows the same convention.

## 4.0 Purpose and Method

This chapter operationalizes QPES §12 (Objective vs. AI vs. Human Evaluation) and §13 (Evidence-Based Evaluation) at the level of each individual criterion defined in Chapter 3, and specifies the evaluation workflow QPES §9 (Evaluation Architecture) and §10 (Evaluation Lifecycle) require every criterion to pass through.

### 4.0.1 Evaluator Categories

Three of the four Evaluator categories used in this chapter are QPES's own classification categories (§12.1–§12.3), applied here at criterion level rather than domain level:

- **Objective Engine** — corresponds to QPES §12.1 (Objective). Resolves a criterion through deterministic, repeatable measurement; the same submission yields the same result regardless of who or what performs the measurement.
- **AI Evaluator** — corresponds to QPES §12.2 (AI-Assisted). Resolves a criterion through interpretive judgment that is reliably scoped and evidence-grounded, operating strictly within the rubric-defined criterion description and citing the specific Evidence reviewed, per Principle 8.1. Every AI Evaluator judgment carries a declared Confidence value, per QPES §5 and §14.3.
- **Human Reviewer** — corresponds to QPES §12.3 (Human Judgment). Resolves a criterion requiring judgment for which no reviewed source demonstrates reliable automation, per Principle 8.4(a).
- **Hybrid** — **not** a fourth classification independent of QPES §12; it is the operational pattern, introduced in this chapter, by which a single criterion's evaluation workflow sequences or combines the three QPES categories above (e.g., an Objective Engine measurement feeding an AI Evaluator's interpretive judgment, or an AI-Assisted preliminary finding subject to Human Reviewer confirmation). This is directly authorized by QPES §12.4's own note that "individual criteria within a domain may classify differently" (its worked example: "does a README file exist" is Objective even within an otherwise AI-Assisted/Human-Judgment domain). Labeling a criterion "Hybrid" in this chapter means its sub-parts are separately classified under §12.1–§12.3, not that a new classification tier has been added to QPES.

### 4.0.2 Evidence Types

Required Evidence and Evidence Priority below are expressed using six evidence-type categories, consistent with QPES §9.2's (Evidence Collection) description of "structural analysis, runtime verification, documentation-presence checks, and any other type-appropriate technique":

1. **Structural Evidence** — static analysis of source, configuration, data, or artifact structure.
2. **Behavioral/Execution Evidence** — outcomes of running the submission or a defined test/benchmark suite.
3. **Documentary Evidence** — presence and content of required written artifacts (reports, documentation, disclosures).
4. **Process/Provenance Evidence** — records of how a submission was produced (commit history, peer-review records, data lineage).
5. **Human-Observed Evidence** — a reviewer's or panel's direct observation (interview, live demonstration, physical inspection).
6. **Comparative/Benchmark Evidence** — results of comparison against a reference dataset, held-out benchmark, or independent re-execution.

### 4.0.3 Evaluation Methods

Each criterion's Evaluation Method is expressed using one of the following reference methods, consistent with the Evaluator Categories above:

| Code | Method | Evaluator(s) Involved |
|---|---|---|
| A | Deterministic Structural Analysis — automated, rule-based inspection of static artifacts against a defined technical rule set or computed metric. | Objective Engine |
| B | Deterministic Execution Verification — automated execution of the submission or a defined test/benchmark suite, with recorded outcomes. | Objective Engine |
| C | Evidence-Grounded AI Judgment — an AI Evaluator reviews specific, pre-collected Evidence against the criterion description and produces a scoped judgment with a declared Confidence value (Principle 8.1). | AI Evaluator |
| D | Structured Human Review — a Human Reviewer examines specific cited artifacts against the criterion description and records a judgment referencing what was examined (§13). | Human Reviewer |
| E | Sequential Hybrid (Objective → AI) — Objective Engine measurement or evidence collection feeds an AI Evaluator's interpretive judgment on the same criterion. | Objective Engine, then AI Evaluator |
| F | Sequential Hybrid (Objective/AI → Human) — a preliminary Objective or AI-Assisted finding is confirmed, adjudicated, or overridden by a Human Reviewer, either by standing design for the criterion or upon Confidence-threshold escalation. | Objective Engine or AI Evaluator, then Human Reviewer |
| G | Comparative/Benchmark Verification — independent re-execution, cross-environment comparison, or comparison against a held-out reference/benchmark. | Objective Engine |

### 4.0.4 Expected Confidence Bands

Consistent with QPES §5's definition of Confidence as "a declared degree of certainty attached to an AI-Assisted judgment," Expected Confidence is stated per Evaluator category, not as a submission score:

- **High** — Objective Engine outcomes. Deterministic and repeatable; not subject to QPES's declared-Confidence mechanism, which QPES §5 defines specifically for AI-Assisted judgments.
- **Moderate** — AI Evaluator outcomes. Reflects the calibration boundary QPES itself documents (§6, §7.6, §16.1): rubric-grounded, reasoning-prompted AI judgment shows strong agreement with human judgment in the studies reviewed, but this is not established as universal across all criteria, submissions, or model versions.
- **Not Applicable** — Human Reviewer outcomes. QPES's declared-Confidence mechanism applies to AI-Assisted judgments only; Human Reviewer judgments are treated as authoritative rather than confidence-scored (§12.3).
- **Blended** — used where a Hybrid criterion's sub-parts carry different bands (e.g., "presence: High; adequacy: Not Applicable").

### 4.0.5 Escalation Rules (General Pattern)

Per Principle 8.4 and §9.6/§10.6, the following general escalation patterns apply; criterion-specific exceptions are noted individually:

- **Objective Engine criteria** escalate to Human Reviewer only if the required Evidence Collection technique cannot be completed for the submission's Project Type (per QPES §16.7) — never due to Confidence, since Objective outcomes are not Confidence-scored.
- **AI Evaluator criteria** escalate to Human Reviewer when declared Confidence falls below the threshold defined at the rubric/configuration level (the specific value is out of scope for this chapter, per QPES §9.6), or when required Evidence is missing, contradictory, or ambiguous.
- **Human Reviewer criteria** have no escalation path — they are already routed to the evaluator QPES treats as authoritative for that judgment.
- **Hybrid criteria** escalate each sub-part according to whichever of the above rules applies to it.
- **Gate Criteria** (only Build & Execution Success, §4.1, is a Gate Criterion in this chapter) escalate per Principle 8.4(c) if the gate fails in a manner that is ambiguous as to whether the failure reflects a defect in the submission or an environmental fault.

### 4.0.6 Evidence Priority (General Pattern)

Per Principle 8.3 (objective resolution preferred wherever possible), the default priority ordering is: **Behavioral/Execution Evidence and Structural Evidence > Comparative/Benchmark Evidence > Documentary Evidence > Process/Provenance Evidence > Human-Observed Evidence.** This default is inverted for criteria QPES classifies as Human Judgment by nature (Professional Communication, Professional & Ethical Responsibility's substantive judgments, Teamwork & Process, Innovation/Design Quality, per §12.3): for these, Human-Observed and Documentary Evidence are primary because no structural or behavioral proxy is established as reliable for them.

### 4.0.7 Minimum Evidence Required (General Floor)

Per Principle 8.2 and §13, no evaluation outcome — Objective, AI-Assisted, or Human — may be recorded without a documented evidentiary basis. The general floor stated throughout this chapter is: **at least one specific, citable Evidence item directly relevant to the criterion.** Where this floor is not met, the correct outcome is that the criterion is recorded as **Not Evaluable** for that submission — never defaulted to a pass or fail outcome. Criterion-specific elaborations of this floor are given per criterion below.

### 4.0.8 Provisional Criteria

Five criteria carry a "Requires Design Decision" status from Chapter 3 (§3.9, §3.2, §3.13, §3.14, §3.15) that Chapter 3's approval did not resolve. Their entries below are marked **Provisional**, referencing the corresponding Chapter 3 §3.21 Open Design Question; the evaluation methodology stated for them is a best-current answer, not a settled specification, and remains contingent on that question's resolution. This Provisional marking is carried consistently in both the per-domain tables (§4.1–§4.19) and the consolidated Evaluation Responsibility Matrix (§4.20) — a criterion's status must not appear more settled in one view than the other.

### 4.0.9 QOYN Design Decision Summary

The overall taxonomy used throughout this chapter — the Hybrid operational pattern (§4.0.1), the six Evidence Types (§4.0.2), the seven reference Evaluation Methods A–G (§4.0.3), and the Expected Confidence bands (§4.0.4) — operationalizes QPES §12's classification methodology at criterion level and is, in its entirety, a **QOYN Design Decision**: QPES itself defines the three underlying classification categories and the general principle of evidence-grounded, rubric-scoped judgment, but does not itself define a method taxonomy, evidence-type taxonomy, or confidence-banding scheme at this level of granularity. Individual criterion-level escalation rules that introduce a specific trigger not derived from QPES or the Research document (e.g., a mandatory-escalation-on-positive-finding policy, or a specific divergence threshold) are additionally marked "(QOYN Design Decision)" inline where they occur, so that chapter-original operational choices are never presented as if they were directly required by an external source.

---

## 4.1 Functional Correctness

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Requirements Coverage (Functional Completeness) | Documentary (stated requirements/objectives) + Behavioral/Structural (implemented functionality) | Hybrid | Method E where formal requirements exist; Method C alone where objectives are only informally stated | Blended (Objective portion: High; interpretive portion: Moderate) | Standard AI rule; also escalate if no requirements documentation of any kind exists and functionality is ambiguous | Behavioral/Structural evidence of implemented functions > Documentary requirements statement | At least one documented objective/requirement and one corresponding behavioral or structural evidence item |
| Output Correctness | Behavioral/Execution (test results) or AI-reviewed sample outputs | Hybrid | Method B preferred; Method C where no automated tests exist | Blended (Method B: High; Method C: Moderate) | Standard Objective rule for Method B; standard AI rule for Method C | Automated test execution > AI-reviewed sample behavior > self-reported correctness claims | At least one executed test case or one AI-reviewed output comparison |
| Functional Appropriateness | Documentary (stated task/objective) + Behavioral (function use in context) | AI Evaluator | Method C | Moderate | Standard AI rule; also escalate if the stated objective itself is ambiguous or contested | Behavioral evidence of function use > documentary objective statement | At least one stated objective and one behavioral observation of the corresponding function |
| Build & Execution Success (Gate Criterion, QPES §5) | Behavioral/Execution (build/run log or automated execution result; for Robotics, match/task-completion telemetry per Research §8.3) | Objective Engine | Method B, applied as a Gate check per QPES §9.3/§10.4 | High (not Confidence-scored) | Per §4.0.5's Gate Criteria rule — escalate only if the failure is ambiguous as to cause | Direct execution/run evidence only; no substitute accepted | At least one build/execution attempt record |

---

## 4.2 Architecture

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Modularity / Component Decomposition | Structural (component boundaries, coupling/dependency measurement) | Hybrid | Method E | Blended (structural metric: High; "reasonable decomposition" judgment: Moderate) | Standard AI rule for the interpretive portion | Structural metrics > AI interpretive judgment > documentary design description | At least one structural dependency/coupling measurement |
| Reference Architecture Conformance | Documentary (architecture views) mapped against ISO/IEC 30141's defined views; Structural (code architecture, where explicit view documentation is absent) | Hybrid | Method E | Moderate | Standard AI rule; also escalate if required views are entirely absent in a way that is ambiguous between omission and inapplicability | Explicit view documentation > AI-inferred architecture from code structure | At least one documented or inferable architectural view |
| Design-Implementation Alignment **(Provisional — Chapter 3 §3.21, Open Question 2)** | Documentary (design artifact) + Structural/Behavioral (implementation) | Human Reviewer | Method D | Not Applicable | Not applicable | Design documentation and implementation, compared directly by the reviewer | At least one design artifact and its corresponding implementation |

---

## 4.3 Maintainability

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Analysability | Structural (complexity, in-code documentation density) | AI Evaluator | Method E (structural evidence feeds AI judgment) | Moderate | Standard AI rule | Structural metrics > AI holistic read | At least one structural complexity measurement |
| Modifiability | Structural (coupling, change-impact indicators) | AI Evaluator | Method E | Moderate | Standard AI rule | Structural metrics > AI holistic read | At least one structural measurement relevant to change impact |
| Computed Maintainability Proxy | Structural (maintainability index / cyclomatic complexity, per QPES §11/§18) | Objective Engine | Method A | High | Standard Objective rule (escalate only if computation is infeasible for the submission's technology) | Computed metric is the sole evidence | At least one successfully computed proxy value |
| Technical Debt Ratio | Structural (SQALE-based remediation-cost estimate) | Objective Engine | Method A | High | Standard Objective rule | Computed metric is the sole evidence | At least one successfully computed ratio |

---

## 4.4 Reliability

**Cross-reference (QOYN Design Decision):** Structural Reliability Weakness Detection below, Structural Security Weakness Detection (§4.5), and Structural Performance Weakness Detection (§4.6) all derive from the same underlying ISO/IEC 5055 structural scan (per QPES §7.2), differing only in which weakness category — reliability, security, or performance — is reported from it. Where a submission is scanned once, that single scan pass may be referenced by all three criteria rather than repeated independently for each.

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Fault Tolerance | Structural (weakness findings) + Behavioral (fault-condition test results, where available) | Hybrid | Method E, falling back to Method A alone where only structural evidence exists | Blended (structural: High; adequacy interpretation: Moderate) | Standard rules per sub-part | Behavioral fault-condition evidence > structural weakness findings | At least one structural weakness finding (positive or negative) |
| Recoverability | Behavioral (recovery-after-interruption test results, where available) or Structural (recovery-path presence) | Hybrid | Method E | Blended | Standard rules per sub-part | Behavioral recovery evidence > structural recovery-path presence | At least one relevant structural or behavioral finding |
| Structural Reliability Weakness Detection | Structural (CWE-mapped weakness findings, per ISO/IEC 5055) | Objective Engine | Method A | High | Standard Objective rule | Structural findings are the sole evidence | At least one completed structural scan (positive or negative finding) |
| Stability Under Execution | Behavioral/Execution (crash/hang logs, per Research §3.6, §4.6) | Objective Engine | Method B | High | Standard Objective rule | Execution logs are the sole evidence | At least one execution session record |

---

## 4.5 Security

**Cross-reference:** see §4.4's note — Structural Security Weakness Detection below shares its underlying ISO/IEC 5055 structural scan with Structural Reliability Weakness Detection (§4.4) and Structural Performance Weakness Detection (§4.6).

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Confidentiality | Structural (access/data-handling configuration) + AI adequacy judgment | Hybrid | Method E | Blended | Standard rules per sub-part | Structural configuration evidence > AI interpretive judgment | At least one structural finding relevant to data access |
| Integrity | Structural (data-modification control configuration) + AI adequacy judgment | Hybrid | Method E | Blended | Standard rules per sub-part | Structural configuration evidence > AI interpretive judgment | At least one structural finding relevant to data integrity controls |
| Authenticity / Access Control | Structural (identity/access-control configuration) + AI adequacy judgment | Hybrid | Method E | Blended | Standard rules per sub-part | Structural configuration evidence > AI interpretive judgment | At least one structural finding relevant to authentication or access control |
| Structural Security Weakness Detection | Structural (CWE-mapped weakness findings, per ISO/IEC 5055) | Objective Engine | Method A | High | Standard Objective rule | Structural findings are the sole evidence | At least one completed structural scan (positive or negative finding) |
| Security Control Coverage | Documentary (control documentation mapped against ISO/IEC 27001/27002 Annex A) + AI adequacy judgment | Hybrid | Method E | Blended | Standard rules per sub-part | Documented control mapping > AI adequacy judgment | At least one control mapped, present or explicitly absent |
| Known Vulnerability Pattern Absence | Structural (pattern match against OWASP-style checklist items) | Objective Engine | Method A | High | Standard Objective rule | Structural findings are the sole evidence | At least one completed checklist scan |
| Dynamic Vulnerability Remediation / Challenge Completion Verification | Behavioral/Execution (automated state-checking against a target-secure baseline, per the CyberPatriot model, Research §9.2) | Objective Engine | Method B | High — identified in Research §9.2 as "the strongest proof-of-concept... that hands-on technical cybersecurity skill is machine-verifiable" | Standard Objective rule (escalate only if the remediation environment/baseline cannot be established) | State-check results are the sole evidence | At least one completed state-check cycle |

---

## 4.6 Performance Efficiency

**Cross-reference:** see §4.4's note — Structural Performance Weakness Detection below shares its underlying ISO/IEC 5055 structural scan with Structural Reliability Weakness Detection (§4.4) and Structural Security Weakness Detection (§4.5).

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Time Behaviour | Behavioral/Execution (timing measurement) | Objective Engine | Method B | High | Standard Objective rule (escalate if the submission's Project Type does not support execution-based measurement, per QPES §16.7) | Execution timing evidence is the sole evidence | At least one timed execution |
| Resource Utilization | Behavioral/Execution (resource-consumption measurement) | Objective Engine | Method B | High | Standard Objective rule | Execution resource-usage evidence is the sole evidence | At least one measured execution |
| Capacity | Behavioral/Execution (load/limit-condition measurement, where feasible) | Objective Engine | Method B | High, contingent on feasibility of load-testing for the Project Type | Standard Objective rule; escalate if load-condition testing is infeasible for the Project Type | Execution load-test evidence is the sole evidence | At least one load/limit-condition test, where feasible |
| Structural Performance Weakness Detection | Structural (performance-relevant weakness findings, per ISO/IEC 5055) | Objective Engine | Method A | High | Standard Objective rule | Structural findings are the sole evidence | At least one completed structural scan |

---

## 4.7 Compatibility

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Co-existence | Behavioral/Execution (shared-resource/environment test, where feasible) | Objective Engine | Method B | High, contingent on feasibility | Standard Objective rule; escalate if co-existence testing is infeasible for the Project Type | Execution evidence is the sole evidence | At least one shared-environment test, where feasible |
| Interoperability | Behavioral/Execution (automated conformance test, per the Matter certification model, Research §7.5) where a standardized conformance test exists; Documentary (interoperability claims) reviewed by an AI Evaluator where none applies | Hybrid | Method B where a standardized conformance test exists; Method E (Documentary → AI) otherwise | Blended (conformance test: High; AI-assessed claim: Moderate) | Standard Objective rule for the conformance-test path; standard AI rule for the AI-assessed path | Conformance-test evidence > AI-assessed documentary interoperability claims | At least one conformance test result or, where none applies, one AI-reviewed interoperability claim |
| Cross-Environment Compatibility | Comparative/Benchmark (automated execution across the relevant browser/OS/device matrix); Comparative/Benchmark (manual cross-environment test records, where automation is unavailable) | Objective Engine | Method G, performed via automated matrix testing where available, or manually executed and recorded otherwise | High for each completed test. Coverage may be less complete where manual verification substitutes for automated matrix testing — a coverage caveat, not a Confidence-band distinction, since "Moderate" is reserved for AI Evaluator outcomes per §4.0.4 | Standard Objective rule | Automated cross-environment test results > manual verification records | At least one cross-environment test result, automated or manual |

---

## 4.8 Testing / Testability

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Test Coverage | Structural (automated coverage computation) | Objective Engine | Method A | High | Standard Objective rule | Computed coverage metric is the sole evidence | At least one coverage computation |
| Test Execution Pass Rate | Behavioral/Execution (test-run results) | Objective Engine | Method B | High | Standard Objective rule | Test-execution results are the sole evidence | At least one test run |
| Test Design Adequacy | Structural/Behavioral (existing tests) reviewed for meaningful exercise of behavior and edge cases | AI Evaluator | Method C — the criterion QPES §12.4 names as its own worked AI-Assisted example within Testability | Moderate | Standard AI rule per Principle 8.4(b); note that QPES §12.4 — not Principle 8.4 itself — is the section that specifically names Test Design Adequacy as its worked AI-Assisted example | AI review of existing test suite against submission behavior | At least one existing test artifact to review for adequacy |
| Reproducible Benchmark Verification | Comparative/Benchmark (performance against a fixed benchmark or held-out set, per Kaggle/KDD Cup/IEEE CIS-CEC models) | Objective Engine | Method G | High | Standard Objective rule | Benchmark result is the sole evidence | At least one benchmark run against the defined reference |

---

## 4.9 Reusability

**Cross-reference:** Component Coupling below shares its structural evidence basis with Architecture's Modularity / Component Decomposition (§4.2); where both criteria are evaluated for the same submission, the underlying structural measurement is collected once and referenced by both, per §3.2/§3.9's cross-reference note.

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Component Coupling | Structural (coupling measurement) | Objective Engine | Method A | High | Standard Objective rule | Computed coupling metric is the sole evidence | At least one structural coupling measurement |
| Interface Generality **(Provisional — Chapter 3 §3.21, Open Question 5; QOYN Design Decision candidate)** | Not yet defined — no reviewed source specifies what evidence would demonstrate this criterion | Human Reviewer | Method D | Not Applicable | Not applicable | Not yet defined | Not yet defined — precise evidentiary basis is itself part of the unresolved design decision |

---

## 4.10 Readability

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Automated Readability Proxy | Structural (validated readability-proxy computation, per Buse & Weimer) | Objective Engine | Method A | High for the computation itself; the proxy-to-human-perception gap is a separate, documented limitation (QPES §16.4), not a Confidence question | Standard Objective rule | Computed proxy value is the sole evidence | At least one successfully computed proxy value |
| Human-Perceived Readability Corroboration | Structural (proxy output) + Human-Observed (sampled independent human read) | Hybrid | Method F | Blended (proxy: High; corroboration: Not Applicable) | Escalate to Human Reviewer whenever the proxy and a sampled independent read diverge significantly (QOYN Design Decision — this specific divergence trigger is not derived from any reviewed source), or periodically per calibration (QPES §14.6) | Proxy computation as baseline; Human-Observed sampling for corroboration | At least one proxy computation and, where corroboration is performed, at least one independent human read |

---

## 4.11 Documentation

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Documentation Completeness | Documentary (presence of required life-cycle content items, per ISO/IEC/IEEE 15289; for Robotics, RoboCupJunior's TDP sub-domains, Research §8.3) | Objective Engine | Method A | High | Standard Objective rule | Presence/absence check is the sole evidence | At least one check against the required content-item list |
| User Documentation Quality | Documentary (presence, per ISO/IEC 26515) + AI clarity judgment | Hybrid | Method E | Blended | Standard rules per sub-part | Presence check > AI clarity judgment | At least one required documentation artifact to review |
| Dataset / Model Documentation | Documentary (presence of Datasheets/Model Cards fields) + AI adequacy judgment | Hybrid | Method E | Blended (field presence: High; content adequacy: Moderate) | Standard rules per sub-part | Field-presence check > AI content-adequacy judgment | At least one documented field checked, present or explicitly absent |
| Structured Disclosure Checklist Compliance | Documentary (presence of required checklist items, per NeurIPS Paper Checklist) | Hybrid | Method A for presence; Method F where substantive review is also performed, per Research's own finding that presence-checking does not establish substantive correctness | Blended (presence: High; substantive review: Not Applicable/Moderate) | Escalate substantive-correctness judgment per standard AI/Human rules; presence-checking itself does not escalate | Presence-check result is the primary evidence for this criterion as scoped | At least one completed checklist presence-check |
| Security Assessment Report Structure | Documentary (presence of PTES's seven phases, including a distinct executive summary and technical detail section) + AI quality-within-phase judgment | Hybrid | Method E | Blended (phase presence: High; quality-within-phase: Moderate) | Standard rules per sub-part | Phase-presence check > AI quality judgment | At least one report section checked against the seven-phase structure |
| IoT Threat Model & Data-Flow Documentation | Documentary (presence of data-flow diagrams/threat model) + AI completeness judgment of trust-boundary/attack-pattern coverage | Hybrid | Method E | Blended | Standard rules per sub-part | Presence of diagram/model > AI completeness judgment | At least one submitted data-flow diagram or threat-model artifact |

---

## 4.12 User Experience

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Usability Heuristic Conformance | Structural (scanner-detectable heuristic violations) + AI holistic heuristic judgment | Hybrid | Method E | Blended | Standard rules per sub-part | Scanner findings > AI holistic judgment | At least one scanner finding or one AI-reviewed interface observation |
| Accessibility Conformance | Structural (automated Level A/AA success-criteria checks, per Research §2.6) + Human/AI review for AAA/contextual criteria | Hybrid | Method E for A/AA; Method F for AAA/contextual | Blended (A/AA: High; AAA/contextual: Moderate-to-Not Applicable) | Standard rules per sub-part | Automated A/AA scan results > AI/Human contextual review | At least one automated accessibility scan |
| Interaction Design Consistency | AI review of interface behavior/terminology consistency | AI Evaluator | Method C | Moderate | Standard AI rule | AI holistic review is the primary evidence | At least one interface artifact reviewed for consistency |
| Content Accessibility Descriptors | Structural (contrast ratio, alt-text presence, touch-target sizing measurement, per Research §3.6) | Objective Engine | Method A | High | Standard Objective rule | Measured descriptor values are the sole evidence | At least one measured descriptor value |

---

## 4.13 Reproducibility

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Code & Data Availability | Structural (presence/accessibility of code, dependencies, data) | Objective Engine | Method A | High | Standard Objective rule | Presence/accessibility check is the sole evidence | At least one completed accessibility check |
| Executable Reproduction | Behavioral/Execution (automated run of provided training/evaluation scripts) | Objective Engine | Method B | High | Standard Objective rule | Execution result is the sole evidence | At least one executed reproduction attempt |
| Result Reproduction Verification | Comparative (automated re-run and diff against claimed results) + Human adjudication of partial mismatches | Hybrid | Method F | Blended (diff computation: High; mismatch adjudication: Not Applicable) | Escalate to Human Reviewer whenever a diff shows a partial, non-exact mismatch, consistent with the literature review's finding that adjudicating whether a partial mismatch still supports a claim requires human judgment (Research §5.6) | Automated diff result > Human adjudication | At least one automated re-run and diff |
| Pretrained Artifact Availability **(Provisional as to scope beyond AI/ML — Chapter 3 §3.21, Open Question 4; method for AI/ML itself is settled)** | Structural (presence of pretrained model weights or equivalent artifact) | Objective Engine | Method A | High | Standard Objective rule | Presence check is the sole evidence | At least one completed presence check |

---

## 4.14 Data Quality

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Data Accuracy | Structural (statistical/profiling comparison against a reference value, where available) + AI/Human judgment where no reference exists | Hybrid | Method E where a reference exists; Method D otherwise | Blended | Standard rules per sub-part | Reference-based structural comparison > AI/Human judgment without a reference | At least one profiling check or, absent a reference, one reviewed data sample |
| Data Completeness | Structural (missing-value/schema profiling) | Objective Engine | Method A | High | Standard Objective rule | Profiling result is the sole evidence | At least one completed profiling check |
| Data Consistency | Structural (schema/constraint consistency check) | Objective Engine | Method A | High | Standard Objective rule | Profiling result is the sole evidence | At least one completed consistency check |
| Data Currentness | Structural (timestamp/metadata check against a stated recency requirement) | Objective Engine | Method A | High, contingent on metadata availability | Standard Objective rule; escalate if no recency metadata exists | Metadata check is the sole evidence | At least one timestamp/metadata field checked |
| Labeling / Annotation Quality | Structural (inter-annotator-agreement-style statistics, where multiple labels exist) + AI/Human spot-check | Hybrid | Method E/F | Blended | Standard rules per sub-part | Statistical agreement measure > AI/Human spot-check | At least one statistical check or one spot-checked label sample |
| Data Credibility / Provenance **(Provisional — Chapter 3 §3.21, Open Question 8)** | Process/Provenance (investigation of data source beyond the submitted dataset itself) | Human Reviewer | Method D | Not Applicable | Not applicable | Process/Provenance evidence is the only evidence type contemplated | At least one documented provenance record for the data source |

---

## 4.15 Safety

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Hazard Identification & Risk Assessment Documentation | Documentary (presence of hazard/risk documentation) + Human adequacy judgment | Hybrid | Method F | Blended (presence: High; adequacy: Not Applicable) | Presence sub-part per standard Objective rule; adequacy sub-part not applicable (already Human) | Presence check > Human adequacy review | At least one submitted hazard/risk document |
| Harm Avoidance | Documentary (declared safety constraints/specifications, where stated) + Human substantive judgment | Hybrid | Method F | Blended (declared-constraint presence: High; substantive harm-avoidance judgment: Not Applicable) | Not applicable for the substantive sub-part | Human substantive review is primary; declared-constraint presence is supporting evidence only | At least one Human Reviewer assessment; declared-constraint documentation where available |
| Physical / Operational Constraint Compliance **(Provisional — Chapter 3 §3.21, Open Question 1)** | Human-Observed (physical inspection or telemetry not yet defined as collectible evidence under QPES §9.2) | Human Reviewer | Method D | Not Applicable | Not applicable | Human-Observed evidence is the only evidence type contemplated pending resolution of the physical-evidence gap | Not yet defined — contingent on resolving how physical evidence is collected under QOYN's architecture |

---

## 4.16 Professional & Ethical Responsibility (Ethics)

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Licensing Compliance | Structural (automated license-declaration/dependency scan) | Objective Engine | Method A | High | Standard Objective rule | Scan result is the sole evidence | At least one completed license/dependency scan |
| Data Handling & Privacy Practice | Documentary (presence of privacy-handling documentation) + Human/AI adequacy judgment | Hybrid | Method F | Blended (presence: High; adequacy: Moderate/Not Applicable) | Standard rules per sub-part | Presence check > adequacy judgment | At least one submitted privacy-handling statement |
| Academic Integrity / Originality of Work | Structural (similarity/originality comparison, where feasible) + Human adjudication | Hybrid | Method F | Blended (comparison: High; adjudication: Not Applicable) | Escalate every positive similarity finding to Human Reviewer for adjudication of context/attribution — never auto-resolved (QOYN Design Decision — this mandatory-escalation-on-positive-finding policy is not derived from any reviewed source) | Structural comparison flags a case for review; Human adjudication is determinative | At least one completed similarity/originality comparison |
| Fairness & Bias Disclosure | Structural (disaggregated subgroup metric computation, where subgroup labels exist) + Human normative judgment | Hybrid | Method F | Blended (metric computation: High; normative "acceptability" judgment: Not Applicable, per QPES §12.2's exclusion of unresolved normative fairness judgments from AI-Assisted scope) | Normative sub-part always routes to Human Reviewer; metric computation follows the standard Objective rule | Computed subgroup metrics > Human normative judgment | At least one computed subgroup metric, where subgroup labels exist |
| Broader Impact / Ethical Risk Disclosure | Documentary (presence of the disclosure section) + Human substantive read | Hybrid | Method F | Blended (presence: High; substantive read: Not Applicable) | Presence sub-part per standard Objective rule; substantive sub-part not applicable (already Human) | Presence check > Human substantive review | At least one submitted disclosure section |

---

## 4.17 Professional Communication

**Note:** QPES §12.4 classifies Professional Communication as Human Judgment at the domain level. The Hybrid treatment of Written Report Clarity & Structure below refines, and does not contradict, that domain-level tendency: it isolates a presence sub-check that is Objective by nature (per QPES §12.4's own worked example of "does a README file exist"), while the substantive clarity judgment for all three criteria in this domain remains with the AI Evaluator or Human Reviewer as appropriate.

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Written Report Clarity & Structure | Documentary (presence of required report sections) + AI clarity judgment, with Human Reviewer confirmation on low Confidence | Hybrid | Method E, escalating to Method F per Principle 8.4(a) | Blended (presence: High; clarity: Moderate) | Standard AI rule for the clarity sub-part; per Principle 8.4(a), Communication is a domain no reviewed source claims to fully automate, so escalation is applied more readily than for other AI-Assisted criteria | Presence check > AI clarity judgment > Human confirmation | At least one submitted report to review |
| Oral / Presentation Communication | Human-Observed (live or recorded presentation) | Human Reviewer | Method D, optionally preceded by Method C as assistive, non-authoritative input where a recording exists (Method F pattern) | Not Applicable (Human authoritative); assistive AI input, where used, is Moderate | Not applicable to the Human Reviewer's judgment itself | Human-Observed evidence is determinative; AI-assisted transcript/clarity flagging is supporting only | At least one Human Reviewer observation of the presentation |
| Audience-Appropriate Communication | Human-Observed and/or Documentary (communication adapted to a stated audience) | Human Reviewer | Method D | Not Applicable | Not applicable | Human-Observed/Documentary evidence, reviewed directly | At least one Human Reviewer assessment |

---

## 4.18 Teamwork & Process

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Collaborative Process Evidence | Process/Provenance (commit cadence, issue-tracking activity, per the CMU Technical Process model, Research §5.1; for Robotics, RoboCupJunior's Group Team Interview, Research §8.3) + Human interpretation | Hybrid | Method F | Blended (metadata extraction: High; interpretation: Not Applicable) | Extraction sub-part per standard Objective rule; interpretation sub-part not applicable (already Human) | Process metadata extraction > Human interpretation | At least one process-metadata record (e.g., commit history) |
| Role / Leadership Distribution | Human-Observed (team interaction/interview) | Human Reviewer | Method D | Not Applicable | Not applicable | Human-Observed evidence, reviewed directly | At least one Human Reviewer assessment of team dynamics |
| Peer Evaluation Input | Process/Provenance (collected peer-review responses) + Human interpretation of their substance | Hybrid | Method F | Blended (collection/aggregation: High; interpretation: Not Applicable) | Collection sub-part per standard Objective rule; interpretation sub-part not applicable (already Human) | Collected peer responses > Human interpretation | At least one submitted peer-evaluation response |

---

## 4.19 Innovation / Design Quality

**Note:** consistent with QPES §12.4 (Human Judgment) and this domain's own §3.19 finding that it has "the least support for automated evaluation across every source category examined" — including IEEE competitions, which rely on human panels specifically for this judgment — no AI Evaluator stage is authorized for any criterion in this domain under current calibration evidence, per QPES §12.2's exclusion of criteria until calibration evidence demonstrates otherwise for a specific criterion.

| Criterion | Required Evidence | Evaluator | Evaluation Method | Expected Confidence | Escalation Rules | Evidence Priority | Minimum Evidence Required |
|---|---|---|---|---|---|---|---|
| Novelty Relative to Existing Solutions | Documentary and/or Human-Observed (submission compared against known existing solutions) | Human Reviewer | Method D | Not Applicable | Not applicable | Human-Observed/Documentary evidence, reviewed directly | At least one Human Reviewer assessment |
| Problem-Solution Fit / Usefulness | Documentary and/or Human-Observed | Human Reviewer | Method D | Not Applicable | Not applicable | Human-Observed/Documentary evidence, reviewed directly | At least one Human Reviewer assessment |
| Creative / Design Approach Quality | Documentary and/or Human-Observed | Human Reviewer | Method D | Not Applicable | Not applicable | Human-Observed/Documentary evidence, reviewed directly | At least one Human Reviewer assessment |

---

## 4.20 Evaluation Responsibility Matrix

The following matrix maps every criterion approved in Chapter 3 through its evaluation workflow: **Criterion → Evidence → Evaluator → Confidence → Escalation.** Criterion numbering matches the Chapter 3 Criteria Traceability Matrix (§3.20) exactly. No score, weight, or rank is implied by a row's position.

| # | Criterion | Evidence | Evaluator | Confidence | Escalation |
|---|---|---|---|---|---|
| 1 | Requirements Coverage (Functional Completeness) | Documentary + Behavioral/Structural | Hybrid | Blended | Standard AI rule; also if no requirements exist |
| 2 | Output Correctness | Behavioral/Execution or AI-reviewed sample | Hybrid | Blended | Standard rule per sub-part |
| 3 | Functional Appropriateness | Documentary + Behavioral | AI Evaluator | Moderate | Standard AI rule |
| 4 | Build & Execution Success | Behavioral/Execution (Gate) | Objective Engine | High | Gate ambiguity rule only |
| 5 | Modularity / Component Decomposition | Structural | Hybrid | Blended | Standard AI rule for interpretive portion |
| 6 | Reference Architecture Conformance | Documentary | Hybrid | Moderate | Standard AI rule; absent-views case |
| 7 | Design-Implementation Alignment **(Provisional — §3.21 Q2)** | Documentary + Structural/Behavioral | Human Reviewer | Not Applicable | Not applicable |
| 8 | Analysability | Structural | AI Evaluator | Moderate | Standard AI rule |
| 9 | Modifiability | Structural | AI Evaluator | Moderate | Standard AI rule |
| 10 | Computed Maintainability Proxy | Structural | Objective Engine | High | Standard Objective rule |
| 11 | Technical Debt Ratio | Structural | Objective Engine | High | Standard Objective rule |
| 12 | Fault Tolerance | Structural + Behavioral | Hybrid | Blended | Standard rule per sub-part |
| 13 | Recoverability | Behavioral or Structural | Hybrid | Blended | Standard rule per sub-part |
| 14 | Structural Reliability Weakness Detection | Structural | Objective Engine | High | Standard Objective rule |
| 15 | Stability Under Execution | Behavioral/Execution | Objective Engine | High | Standard Objective rule |
| 16 | Confidentiality | Structural + AI | Hybrid | Blended | Standard rule per sub-part |
| 17 | Integrity | Structural + AI | Hybrid | Blended | Standard rule per sub-part |
| 18 | Authenticity / Access Control | Structural + AI | Hybrid | Blended | Standard rule per sub-part |
| 19 | Structural Security Weakness Detection | Structural | Objective Engine | High | Standard Objective rule |
| 20 | Security Control Coverage | Documentary + AI | Hybrid | Blended | Standard rule per sub-part |
| 21 | Known Vulnerability Pattern Absence | Structural | Objective Engine | High | Standard Objective rule |
| 22 | Dynamic Vulnerability Remediation / Challenge Completion Verification | Behavioral/Execution | Objective Engine | High | Standard Objective rule |
| 23 | Time Behaviour | Behavioral/Execution | Objective Engine | High | Standard Objective rule |
| 24 | Resource Utilization | Behavioral/Execution | Objective Engine | High | Standard Objective rule |
| 25 | Capacity | Behavioral/Execution | Objective Engine | High (feasibility-contingent) | Standard Objective rule; infeasibility case |
| 26 | Structural Performance Weakness Detection | Structural | Objective Engine | High | Standard Objective rule |
| 27 | Co-existence | Behavioral/Execution | Objective Engine | High (feasibility-contingent) | Standard Objective rule; infeasibility case |
| 28 | Interoperability | Behavioral/Execution + Documentary (AI-assessed fallback) | Hybrid | Blended | Standard rule per sub-part |
| 29 | Cross-Environment Compatibility | Comparative/Benchmark | Objective Engine | High (coverage caveat for manual fallback, not a Confidence-band distinction) | Standard Objective rule |
| 30 | Test Coverage | Structural | Objective Engine | High | Standard Objective rule |
| 31 | Test Execution Pass Rate | Behavioral/Execution | Objective Engine | High | Standard Objective rule |
| 32 | Test Design Adequacy | Structural/Behavioral | AI Evaluator | Moderate | Standard AI rule (QPES §12.4 worked example) |
| 33 | Reproducible Benchmark Verification | Comparative/Benchmark | Objective Engine | High | Standard Objective rule |
| 34 | Component Coupling | Structural | Objective Engine | High | Standard Objective rule |
| 35 | Interface Generality **(Provisional — §3.21 Q5)** | Not yet defined | Human Reviewer | Not Applicable | Not applicable |
| 36 | Automated Readability Proxy | Structural | Objective Engine | High | Standard Objective rule |
| 37 | Human-Perceived Readability Corroboration | Structural + Human-Observed | Hybrid | Blended | Divergence/periodic-calibration escalation |
| 38 | Documentation Completeness | Documentary | Objective Engine | High | Standard Objective rule |
| 39 | User Documentation Quality | Documentary + AI | Hybrid | Blended | Standard rule per sub-part |
| 40 | Dataset / Model Documentation | Documentary + AI | Hybrid | Blended | Standard rule per sub-part |
| 41 | Structured Disclosure Checklist Compliance | Documentary | Hybrid | Blended | Substantive review escalates per standard rule; presence-checking itself does not escalate |
| 42 | Security Assessment Report Structure | Documentary + AI | Hybrid | Blended | Standard rule per sub-part |
| 43 | IoT Threat Model & Data-Flow Documentation | Documentary + AI | Hybrid | Blended | Standard rule per sub-part |
| 44 | Usability Heuristic Conformance | Structural + AI | Hybrid | Blended | Standard rule per sub-part |
| 45 | Accessibility Conformance | Structural (A/AA) + AI/Human (AAA) | Hybrid | Blended | Standard rule per sub-part |
| 46 | Interaction Design Consistency | AI review | AI Evaluator | Moderate | Standard AI rule |
| 47 | Content Accessibility Descriptors | Structural | Objective Engine | High | Standard Objective rule |
| 48 | Code & Data Availability | Structural | Objective Engine | High | Standard Objective rule |
| 49 | Executable Reproduction | Behavioral/Execution | Objective Engine | High | Standard Objective rule |
| 50 | Result Reproduction Verification | Comparative | Hybrid | Blended | Mismatch-adjudication escalation |
| 51 | Pretrained Artifact Availability **(Provisional as to cross-type scope — §3.21 Q4)** | Structural | Objective Engine | High | Standard Objective rule |
| 52 | Data Accuracy | Structural or Human/AI | Hybrid | Blended | Standard rule per sub-part |
| 53 | Data Completeness | Structural | Objective Engine | High | Standard Objective rule |
| 54 | Data Consistency | Structural | Objective Engine | High | Standard Objective rule |
| 55 | Data Currentness | Structural | Objective Engine | High (metadata-contingent) | Standard Objective rule; no-metadata case |
| 56 | Labeling / Annotation Quality | Structural + AI/Human | Hybrid | Blended | Standard rule per sub-part |
| 57 | Data Credibility / Provenance **(Provisional — §3.21 Q8)** | Process/Provenance | Human Reviewer | Not Applicable | Not applicable |
| 58 | Hazard Identification & Risk Assessment Documentation | Documentary + Human | Hybrid | Blended | Presence per standard rule; adequacy not applicable |
| 59 | Harm Avoidance | Documentary + Human | Hybrid | Blended | Not applicable for substantive sub-part |
| 60 | Physical / Operational Constraint Compliance **(Provisional — §3.21 Q1)** | Human-Observed (not yet defined) | Human Reviewer | Not Applicable | Not applicable |
| 61 | Licensing Compliance | Structural | Objective Engine | High | Standard Objective rule |
| 62 | Data Handling & Privacy Practice | Documentary + Human/AI | Hybrid | Blended | Standard rule per sub-part |
| 63 | Academic Integrity / Originality of Work | Structural + Human | Hybrid | Blended | Every positive finding escalates to Human Reviewer |
| 64 | Fairness & Bias Disclosure | Structural + Human | Hybrid | Blended | Normative sub-part always routes to Human Reviewer |
| 65 | Broader Impact / Ethical Risk Disclosure | Documentary + Human | Hybrid | Blended | Presence per standard rule; substantive not applicable |
| 66 | Written Report Clarity & Structure | Documentary + AI/Human | Hybrid | Blended | Standard AI rule, applied more readily per Principle 8.4(a) |
| 67 | Oral / Presentation Communication | Human-Observed | Human Reviewer | Not Applicable | Not applicable |
| 68 | Audience-Appropriate Communication | Human-Observed/Documentary | Human Reviewer | Not Applicable | Not applicable |
| 69 | Collaborative Process Evidence | Process/Provenance + Human | Hybrid | Blended | Extraction per standard rule; interpretation not applicable |
| 70 | Role / Leadership Distribution | Human-Observed | Human Reviewer | Not Applicable | Not applicable |
| 71 | Peer Evaluation Input | Process/Provenance + Human | Hybrid | Blended | Collection per standard rule; interpretation not applicable |
| 72 | Novelty Relative to Existing Solutions | Documentary/Human-Observed | Human Reviewer | Not Applicable | Not applicable |
| 73 | Problem-Solution Fit / Usefulness | Documentary/Human-Observed | Human Reviewer | Not Applicable | Not applicable |
| 74 | Creative / Design Approach Quality | Documentary/Human-Observed | Human Reviewer | Not Applicable | Not applicable |

---

## 4.21 Revision Summary

This section records every modification made to Chapter 4 in response to the independent peer review of Chapter 4. Only the peer review's accepted minor findings were addressed. No evaluation domain, standard, weight, score, or passing threshold was introduced; no new evaluation method was added; Chapter 3 was not modified; and the chapter's conceptual architecture (QPES §9/§10/§12-based) is unchanged.

**1. Fixed the incorrect QPES citation for Test Design Adequacy.**
- §4.8: corrected the Escalation Rules cell, which previously claimed "QPES Principle 8.4(b) uses [Test Design Adequacy] as its own worked escalation example." Principle 8.4(b) contains no worked example; the worked example belongs to QPES §12.4's classification table. The cell now states the standard AI escalation rule applies per Principle 8.4(b) generally, while correctly attributing the Test Design Adequacy worked example specifically to §12.4 — consistent with how §4.20's matrix row already stated it.

**2. Preserved Provisional status consistently in both the domain tables and the Evaluation Responsibility Matrix.**
- §4.20: added the "(Provisional — §3.21 QN)" marker to matrix rows 7 (Design-Implementation Alignment), 35 (Interface Generality), 51 (Pretrained Artifact Availability, scoped to its cross-type applicability), 57 (Data Credibility / Provenance), and 60 (Physical / Operational Constraint Compliance) — previously present only in the per-domain tables (§4.2, §4.9, §4.13, §4.14, §4.15).
- §4.0.8: added a sentence stating explicitly that Provisional status must be carried consistently across both views.

**3. Resolved the Confidence/Evaluator mismatch in the Compatibility domain.**
- §4.5 Interoperability: reclassified from "Objective Engine" to "Hybrid," since the no-standardized-conformance-test fallback genuinely requires AI Evaluator adequacy judgment (consistent with the row's own prior mention of an "AI Evaluator/Human Reviewer" fallback path). "Moderate" confidence is now correctly attached to the AI Evaluator sub-part, per §4.0.4.
- §4.7 Cross-Environment Compatibility: kept as "Objective Engine" (manual matrix testing remains deterministic per QPES §12.1's definition, which does not depend on automation), but removed the improper use of "Moderate" — replaced with an explicit coverage caveat that does not invoke a Confidence band reserved for AI Evaluator outcomes.
- §4.20: updated matrix rows 28 and 29 to match.

**4. Ensured Evidence Priority references only declared Required Evidence.**
- §4.2 Reference Architecture Conformance: added "Structural (code architecture, where explicit view documentation is absent)" to Required Evidence, since Evidence Priority already referenced "AI-inferred architecture from code structure."
- §4.7 Interoperability: Required Evidence now explicitly names the documentary fallback path referenced in Evidence Priority (addressed jointly with item 3 above).

**5. Normalized Evaluator labels to the four defined categories only.**
- §4.11 Structured Disclosure Checklist Compliance: changed the Evaluator cell from a descriptive sentence to "Hybrid"; the previously-inline explanation was preserved in the Evaluation Method and Confidence cells.
- §4.17 Oral / Presentation Communication: changed the Evaluator cell from a descriptive sentence to "Human Reviewer"; the assistive, non-authoritative AI input detail was preserved in the Evaluation Method cell, where it already existed.
- §4.20: updated matrix row 41 to match.

**6. Marked methodology introduced by QOYN without an external source as "QOYN Design Decision."**
- §4.0.9 (new): added a summary acknowledging that the chapter's overall Evaluator/Evidence/Method/Confidence taxonomy operationalizes QPES §12 but is itself, in its entirety, a QOYN Design Decision, since QPES does not define a method taxonomy, evidence-type taxonomy, or confidence-banding scheme at this granularity.
- §4.16 Academic Integrity / Originality of Work: marked the "escalate every positive similarity finding... never auto-resolved" policy as a QOYN Design Decision, since no reviewed source specifies this rule.
- §4.10 Human-Perceived Readability Corroboration: marked the divergence-triggered escalation as a QOYN Design Decision, distinguishing it from the periodic-calibration trigger, which is grounded in QPES §14.6.
- §4.13 Result Reproduction Verification: this escalation rule was found to be reasonably grounded in the literature review rather than un-sourced; rather than marking it a QOYN Design Decision, an explicit citation (Research §5.6) was added instead.

**7. Added cross-references where multiple criteria share the same underlying evidence collection process.**
- §4.4: added a note identifying that Structural Reliability Weakness Detection, Structural Security Weakness Detection (§4.5), and Structural Performance Weakness Detection (§4.6) all derive from a single shared ISO/IEC 5055 structural scan.
- §4.5 and §4.6: added short back-references to §4.4's note.

**8. Updated affected traceability references.**
- All matrix rows affected by items 2, 3, 5, and 6 above (rows 7, 28, 29, 35, 41, 51, 57, 60) were updated so that §4.20 remains an accurate, consistent summary of the per-domain tables after the other revisions.

**Not changed.** No new evaluation domain, standard, weight, score, or passing threshold was introduced. No new evaluation method beyond the existing A–G taxonomy was added. Chapter 3 was not modified. The chapter's conceptual architecture — QPES §9 (Evaluation Architecture), §10 (Evaluation Lifecycle), and §12 (Objective vs. AI vs. Human Evaluation) as operationalized at criterion level — is unchanged.

---

*End of QOYN Rubric Specification (QRS) v1.0, Chapters 1–4. Chapter 4 defines evaluation methodology only: Required Evidence, Evaluator, Evaluation Method, Expected Confidence, Escalation Rules, Evidence Priority, and Minimum Evidence Required for every criterion approved in Chapter 3. No score, weight, passing threshold, API, prompt, data format, or implementation detail has been defined anywhere in this chapter. Five criteria (Design-Implementation Alignment, Interface Generality, Pretrained Artifact Availability's cross-type scope, Data Credibility/Provenance, and Physical/Operational Constraint Compliance) remain Provisional pending resolution of their corresponding Chapter 3 §3.21 Open Design Questions, consistently reflected in both §4.1–§4.19 and §4.20 per this chapter's Revision Summary (§4.21). Final rubric weighting, aggregation formulas, API contracts, and implementation-level content remain out of scope and are deferred to subordinate specifications conforming to QPES v1.0 and to this document, per QPES §4.2 and §15.*

---

# Chapter 5 – Weighting and Score Aggregation

> **Status of this chapter:** Chapter 5 transforms `Weighting_Design_Principles.md` into a binding specification governing **how** weights will be assigned and **how** aggregation will operate. It defines structure, rules, and constraints only. It does **not** assign any final numeric weight, does not fix a numeric scale or unit for any weight, does not define a scoring formula, and does not define any API, data schema, or implementation mechanism — consistent with QPES §4.2 and with every prior chapter of this specification. Every numeric value this chapter would otherwise require is explicitly deferred and listed in §5.12 ("Open Numeric Decisions"), which Chapter 6 must resolve. Every rule in this chapter is traceable to a specific principle in `Weighting_Design_Principles.md` (hereafter "WDP"), per §5.11.

## 5.0 Purpose and Method

This chapter specifies the **mechanism** by which QRS's weighting and aggregation model will operate, without specifying the **values** that mechanism will use. It is organized so that Chapter 6 — the chapter authorized to assign final numeric weights — has an unambiguous structure to populate, and so that no numeric value can be assigned by Chapter 6 in a way that violates a rule established here or in WDP.

Three architectural constraints, already established in QPES and inherited without modification, bound everything in this chapter:

1. **The Aggregation layer is deterministic and introduces no new judgment** (QPES §9, layer 5; WDP §10). Chapter 5 designs the deterministic combination logic; it does not reopen any Objective, AI-Assisted, or Human Judgment already resolved under Chapter 4.
2. **The Evaluation Domain set (QRS Chapter 2) and Criterion set (QRS Chapter 3, as revised and frozen) are fixed.** Chapter 5 may define how weight is distributed across them; it may not add, remove, or redefine a domain or criterion (QPES §8.6, §11, §15; WDP §3, §11).
3. **No rule in this chapter may contradict WDP.** Where this chapter appears to require a numeric judgment call, the correct reading is that the judgment call is deferred to Chapter 6 under the constraint stated, not resolved here.

### 5.0.1 Terminology Used Consistently Throughout This Chapter (QOYN Design Decision)

Independent peer review found that this chapter's original draft used several related terms interchangeably in a way that created ambiguity. The following four terms are given fixed, non-overlapping meanings for the remainder of this chapter; this terminology clarification is itself a QOYN Design Decision, since neither QPES nor WDP mandates a specific vocabulary at this level of precision.

- **Weight** — the relative standing assigned to a Required criterion, or to a domain's allocation of Required criteria, within the Weight Hierarchy (§5.1). Weight applies only to Required-criteria structure; Bonus criteria are never described as having a "Weight" in this chapter (see §5.1's Bonus Profile).
- **Emphasis** — the general, informal notion of "how much a domain or criterion matters," usable at any level of this specification. Every Weight is a form of Emphasis, but Emphasis also describes Bonus-criteria standing (via the Bonus Profile, §5.1, §5.7) and Project-Type adaptation decisions (§5.4) that are not themselves expressed as a Weight. Where precision is required, this chapter uses "Weight" specifically; "emphasis" is used only in the general sense.
- **Comparable / Comparability** — used in exactly three distinct, separately scoped senses in this chapter and never interchangeably: (a) domain-to-domain comparability *within one Project-Type Weighting Profile* (§5.2, rule 4); (b) submission-to-submission comparability *within one Project Type, after N/A exclusion* (§5.6, rule 3); and (c) the explicit absence of any comparability requirement *across different Project Types' profiles* (§5.2, rule 4).
- **Aggregation** — the deterministic combination process defined in §5.10 as a whole (QPES §9, layer 5), never a single number considered in isolation. Per §5.10's clarification on aggregation outputs, "the aggregation" always refers to the full set of retained domain-level outcomes together with the overall combined result, not to either alone.

---

## 5.1 Weight Hierarchy

**(QOYN Design Decision.)** Neither QPES nor WDP specifies a hierarchy of this particular shape; the four-level structure below, and its explicit separation from Gate, Critical Failure, and Bonus treatment, is a QOYN Design Decision that operationalizes WDP §1's general weighting philosophy and WDP §2/§3 (Domain Importance and Project-Type Adaptation) into a concrete structure. It makes explicit that "importance" is always relative to a level and a Project Type, never a single global number attached to a criterion in the abstract.

Weighting operates across four nested levels, applicable to **Required criteria only**. Each level constrains the one below it; no level may be populated in a way inconsistent with the level above it.

1. **Project-Type Weighting Profile.** Each of the nine supported Project Types (QRS Chapter 1) has exactly one weighting profile. A profile is the complete set of domain- and criterion-level Weight decisions, for that Project Type's Required criteria, together with that Project Type's Bonus Profile (see below).
2. **Domain Weight.** Within a Project-Type Weighting Profile, every one of the nineteen Evaluation Domains (QRS Chapter 2) is assigned a Weight governing its Required criteria — including domains assigned negligible or excluded Weight, which must be explicit, not a silent omission (per WDP §5's requirement that non-applicability be recorded, not implied).
3. **Required Criterion Weight.** Within a Domain's allocation, every applicable Required criterion (QRS Chapter 3, per Project Type, after the Required/Bonus designation of §5.7 has been applied) is assigned a Weight.
4. **Sub-Part Weight (Hybrid Required criteria only).** Where a Required criterion's Evaluation Method (QRS Chapter 4) resolves it through more than one Evaluator (e.g., an Objective presence-check feeding an AI Evaluator's adequacy judgment), the relative contribution of each sub-part to the criterion's own outcome is itself a Weight decision, distinct from the criterion's Weight within its domain.

**Outside the hierarchy.** Three categories are explicitly **not** members of this Weight Hierarchy at all, and must never be assigned a Weight within it. This resolves an ambiguity identified during peer review as to whether Bonus criteria occupied Level 3 above; they do not, under the single consistent model stated here:

- **Gate Criteria** (§5.5) are evaluated before the hierarchy is entered and carry no weight of any kind.
- **Critical Failure findings** (introduced in WDP §7, operationalized in §5.5.1 and §5.10) act as an override applied to the hierarchy's output, not as a weighted contributor within it.
- **Bonus Criteria** (§5.7) carry their own separate, parallel **Bonus Profile** — structurally analogous to, but independent of, the Weight Hierarchy above — since a Bonus criterion's contribution must remain strictly additive and must never be capable of displacing a Required criterion's standing (§5.7, §5.10). Relative emphasis among multiple Bonus criteria (e.g., whether one Bonus criterion is more rewarded than another) is governed by this Bonus Profile, not by Levels 1–4 above. Where a Bonus-designated criterion is itself Hybrid, its sub-part treatment is likewise governed by the Bonus Profile, applying the same Confidence-aware logic as §5.8 within that separate mechanism rather than within Level 4.

---

## 5.2 Domain Weighting Rules

1. **Every domain must be represented in every Project-sType Weighting Profile.** Per QPES §11 and WDP §2, the domain *set* does not vary by Project Type; only emphasis does. A profile that omits a domain entirely (rather than explicitly assigning it negligible or excluded emphasis, with justification recorded) is non-conformant.
2. **Universal Criteria domains may not be excluded.** The domains the literature review identifies as near-universally recurring — Functional Correctness, Documentation, Professional Communication, Teamwork & Process, Professional & Ethical Responsibility, Security, and Innovation/Design Quality (Research §13.1) — must receive non-excluded emphasis in every Project-Type Weighting Profile, though the *degree* of emphasis may still vary by type. This is a direct, binding application of WDP §2.
3. **Project-Specific domains may be excluded only where Chapter 1/2 support genuine inapplicability.** A domain such as Safety or Data Quality may be assigned excluded or negligible emphasis for a Project Type where QRS Chapters 1–2 do not evidence its applicability (e.g., Safety for Web Applications), but this exclusion must cite the specific Chapter 1/2 finding that supports it — an undocumented exclusion is non-conformant (WDP §2, §5).
4. **Domain emphasis must be internally comparable within a single profile.** Whatever unit or scale Chapter 6 adopts, every domain within one Project-Type Weighting Profile must be expressed in that same unit, so that relative emphasis across domains within one profile is meaningful. Comparability of emphasis *across* different Project Types' profiles is not required, since QRS Chapter 1 documents that Project Types differ too fundamentally in standards-maturity for cross-type numeric comparison to be meaningful (e.g., comparing a Cybersecurity profile's Security emphasis directly against a Game Development profile's Security emphasis).
5. **Domain emphasis differentiation must be justifiable by evidentiary maturity, not by assumption.** Where QRS Chapter 1 documents that a domain is unusually well-evidenced for a given Project Type (e.g., Security for Cybersecurity, per the "most mature, redundant, and formalized standards ecosystem" finding, Research §9.7), Chapter 6 *may* reflect this in relatively greater emphasis, but is not required to; where Chapter 1 documents a domain as thin or absent for a type (e.g., Architecture-adjacent findings for Desktop Applications), Chapter 6 must not assign that domain disproportionate emphasis without separate justification.
6. **No domain weighting decision may be made silently.** Every domain-level emphasis assignment in every profile must record which WDP principle and which QRS Chapter 1–3 finding justifies it, per the traceability requirement carried through this entire specification (QPES §8.5, §13).

---

## 5.3 Criterion Weighting Rules

1. **Criterion weight is scoped within its domain's allocation.** A criterion's emphasis is meaningful only relative to other criteria within the same domain and the same Project-Type Weighting Profile; it is not a standalone global value.
2. **Required and Bonus criteria are weighted through separate mechanisms.** Required-criterion Weights are drawn from the domain's allocation (§5.1 Level 3) and participate in the Required-criteria aggregate (§5.10). Bonus-criterion contributions are governed by the Bonus Profile (§5.1, §5.7) and applied additively; they are never assigned a Weight that could displace a Required criterion's standing.
3. **Provisional criteria may not receive a production Weight, but a placeholder-weighted Provisional criterion has a defined place in the aggregation partition.** The five criteria carrying Provisional status from Chapter 3/4 (Design-Implementation Alignment, Interface Generality, Pretrained Artifact Availability's cross-type scope, Data Credibility/Provenance, and Physical/Operational Constraint Compliance) must be either (a) excluded from the weighting profile entirely and recorded as Not Evaluable by design (§5.6, rule 4), or (b) included with an explicitly placeholder Weight or Bonus-Profile entry, visibly flagged as non-authoritative, until the corresponding Chapter 3 §3.21 Open Design Question is resolved. **(QOYN Design Decision, resolving a missing edge case identified during peer review.)** Where option (b) is chosen, the criterion occupies its ordinary Required or Bonus partition at aggregation time (§5.10, step 5) — this does not require a fourth partition category, since a flagged Required or Bonus entry remains, structurally, a Required or Bonus entry — but its contribution is separately annotated as provisional in the record, and the submission's outcome must remain re-computable without alteration once the underlying Open Design Question is resolved and the placeholder is replaced with a production Weight. Chapter 6 must choose (a) or (b) per criterion and record the choice; it may not silently assign these criteria a weight indistinguishable from a resolved criterion's.
4. **Criterion weight differentiation must reflect the evidentiary basis Chapter 3 already recorded**, not a new, independent judgment. A criterion whose Chapter 3 entry cites multiple independent, corroborating sources (e.g., Novelty Relative to Existing Solutions, evidenced across Rutgers, IEEE Signal Processing Cup, IEEE Region 10, and Ludum Dare) has a stronger evidentiary basis for whatever emphasis Chapter 6 assigns it than a criterion resting on a single source; Chapter 6 must not assign emphasis in a way that contradicts the relative evidentiary strength Chapter 3 already documents.
5. **Sub-part weighting for Hybrid criteria must respect Confidence banding.** Where a Hybrid criterion's sub-parts carry different Expected Confidence bands (QRS Chapter 4 §4.0.4), the higher-confidence sub-part (typically the Objective Engine presence/structural check) must not be assigned less standing within the criterion's own outcome than the lower-confidence sub-part (typically the AI Evaluator or Human Reviewer adequacy judgment), unless WDP §8 (Confidence-Aware Evaluation) is explicitly and separately satisfied for that reversal.

---

## 5.4 Project-Type Adaptation Rules

1. **Adaptation is confined to the weighting profile; it never touches the architecture.** Per WDP §3 and QPES Principle 8.6, a Project Type's weighting profile may differ arbitrarily from another's in domain/criterion emphasis; it may never differ in which domains exist, how criteria are classified (Objective/AI/Human, per Chapter 4), or how the Aggregation Workflow (§5.10) proceeds.
2. **Every Project Type must have its own documented profile.** Even where two Project Types are evidentially similar — as the literature review found for AI/ML and Data Science, which "frequently share university venues and evaluation panels... with the dividing line... reflecting departmental naming rather than a distinct evaluation philosophy" (Research §6.7) — Chapter 6 must still produce and record two separate profiles. A shared starting point is permitted; a silently shared, undocumented profile is not.
3. **Adaptation must not exceed what QRS Chapters 1–4 evidence.** Chapter 6 may not introduce a domain- or criterion-level emphasis for a Project Type that is not traceable to a finding already recorded in Chapters 1–4 of this specification or in WDP; if a new emphasis judgment is required that no prior chapter supports, it must be recorded as a new, explicitly labeled QOYN Design Decision at the time Chapter 6 is written, not silently absorbed into "adaptation."
4. **Thin-evidence Project Types must not be penalized for their own thinness.** Desktop Applications and Game Development were both documented in QRS Chapter 1 as having comparatively little standards/competition/accreditation precedent. This absence of external precedent must not, by itself, be read as license to assign these types disproportionately generic or arbitrary profiles; where QRS Chapter 1's findings are thin for a type, Chapter 6 must rely more heavily on the Universal Criteria floor (§5.2, rule 2) rather than inventing Project-Specific emphasis unsupported by any cited source.

### 5.4.1 Introducing a Future Project Type (QOYN Design Decision)

Rule 3 above requires that every adaptation decision trace to a finding already recorded in QRS Chapters 1–4 or WDP. This requirement must be satisfiable prospectively, not only retrospectively, or it would silently foreclose QPES §15's extensibility guarantee for any Project Type beyond the current nine. It is satisfied as follows: introducing a Project Type beyond the nine currently supported first requires extending QRS Chapter 1 with a new per-type entry (Description, Typical Technologies, Expected Deliverables, Applicable International Standards, Relevant Findings), produced under the same literature-review discipline used to establish the original nine entries, before any weighting profile for that new type may be authored. That new type's weighting profile is then traceable to this newly-recorded Chapter 1 entry, exactly as each of the original nine profiles is traceable to its own Chapter 1 entry. Rule 3 is satisfied by requiring new evidence to be created and recorded through the same process used originally, not by treating the current absence of evidence for a not-yet-supported type as a permanent barrier to extensibility.

---

## 5.5 Gate Criteria Handling

1. **Gate Criteria are evaluated before any weighting or aggregation logic is entered.** This is unchanged from QPES §10, step 4: a Gate Criterion failure routes directly to a Gate-Failure Verdict and Reporting, bypassing Domain Assessment and Aggregation entirely.
2. **Gate Criteria carry no weight, in any unit or scale.** A Gate Criterion is binary — met or not met — and Chapter 6 is prohibited from assigning it a numeric weight, a partial-credit treatment, or any position within the weight hierarchy (§5.1). Attempting to "weight" a Gate Criterion would contradict its defining purpose (QPES §5): to prevent further evaluation of an artifact that has not met a minimum threshold of validity, not to contribute a scaled amount to an outcome.
3. **Currently, only Build & Execution Success (QRS Chapter 4 §4.1) is a Gate Criterion.** Per WDP §4, expansion of the Gate Criteria set must be deliberate and individually justified against the standard "would further evaluation be meaningless without this," not merely "is this important." Any future Gate Criterion is automatically subject to rules 1–2 above without requiring a new principle.
4. **Ambiguous Gate failure escalates rather than auto-resolving**, per Principle 8.4(c) and QRS Chapter 4 §4.0.5's Gate Criteria escalation rule — this is unchanged and is restated here only to confirm that Chapter 5's aggregation design does not alter it.

### 5.5.1 Critical Failure Handling (Introduced by WDP §7)

Critical Failure is distinct from a Gate Criterion: a Gate Criterion is checked once, before evaluation begins, on a narrow structural question ("does it run"); a Critical Failure is a finding that may surface **during** Domain Assessment on an otherwise-passing submission (e.g., a confirmed academic-integrity violation, a confirmed severe security vulnerability, a confirmed safety hazard) and must override or cap the outcome regardless of strong performance elsewhere.

1. **Critical Failure conditions must be explicitly and narrowly enumerated in advance** by Chapter 6, per WDP §7 — never inferred ad hoc by an Evaluator during assessment.
2. **A Critical Failure finding must always be confirmed by a Human Reviewer before it takes effect, but this confirmation must never duplicate a Human Reviewer confirmation a criterion's own Chapter 4 methodology has already produced.** Where a criterion's Chapter 4 Evaluation Method already routes every positive finding of the relevant kind to Human Reviewer confirmation before finalizing that criterion's outcome (e.g., Academic Integrity's "every positive similarity finding... never auto-resolved" rule, QRS Chapter 4 §4.16), that existing confirmation *is* the Critical Failure confirmation this rule requires — Critical Failure Screening (§5.10, step 4) classifies an already-finalized, already-confirmed outcome against the Critical Failure condition list; it does not reopen or re-confirm it. Only where a Critical Failure condition is defined over a criterion whose ordinary Chapter 4 methodology does *not* already route a matching positive finding to Human Reviewer confirmation does Critical Failure Screening itself trigger a first, and only, Human Reviewer confirmation. **(QOYN Design Decision, resolving an ordering ambiguity identified during peer review; see also §5.10, steps 3–4.)**
3. **A confirmed Critical Failure is applied after the Required-criteria aggregate is computed and before any Bonus contribution is added** (§5.10, step 7) — it must not be capable of being "diluted" by strong performance on unrelated criteria being combined first, nor "rescued" by Bonus criteria applied afterward. **Clarification (QOYN Design Decision, resolving a double-counting ambiguity identified during peer review):** the criterion that triggers a confirmed Critical Failure is still included in the ordinary step-6 Required-criteria aggregate computation, exactly as any other Required criterion's finalized outcome would be — it is not withheld or separately removed from that computation beforehand. The step-7 override does not add a further, independent penalty on top of that already-reflected poor outcome; instead, it determines the submission's final Verdict directly, superseding whatever the step-6 aggregate alone would otherwise indicate. This avoids counting the same finding twice — once as an ordinary weighted contribution and again as an independent penalty — while preserving the step-6 aggregate's value in the record for traceability and reporting.
4. **The specific mechanism** by which a Critical Failure affects the aggregate (e.g., a hard cap, a full override to a fixed unfavorable Verdict, or another mechanism) **and its magnitude are deferred to Chapter 6** (§5.12).
5. **Multiple simultaneous Critical Failures do not compound.** Where more than one Critical Failure condition is confirmed for the same submission, each confirmed finding is independently recorded and disclosed in the Reporting record (§5.10, step 9), but the step-7 override is applied once per submission, not once per confirmed finding — confirming a second or subsequent Critical Failure does not intensify the override beyond what a single confirmed Critical Failure already produces. The specific magnitude of that single override remains deferred to Chapter 6 (§5.12), as in rule 4 above. **(QOYN Design Decision, resolving a missing edge case identified during peer review.)**

---

## 5.6 Non-Evaluable (N/A) Handling

1. **An N/A criterion is excluded from the weighted computation, not defaulted to a value.** Per WDP §5 and QRS Chapter 4 §4.0.7, a criterion recorded as Not Evaluable — whether because the Minimum Evidence Required floor was not met, or because the criterion is structurally inapplicable to the submission's Project Type — must be removed from both the contributing and comparison basis of the aggregate computation, never treated as a zero, a failing outcome, or a passing outcome.
2. **Two N/A sub-cases must be distinguished and separately recorded:**
   - **Structural inapplicability** — known in advance from the Project-Type Weighting Profile itself (e.g., Data Quality is excluded for Web Applications per §5.2, rule 3). This is an expected, routine condition requiring no escalation.
   - **Evidentiary insufficiency at evaluation time** — the criterion applies to this Project Type in general, but the Minimum Evidence Required floor (Chapter 4 §4.0.7) was not met for this specific submission. This condition must be flagged for review, since it may indicate an evaluation-pipeline problem (e.g., a required artifact was not collected) rather than genuine inapplicability, and Chapter 6 must define how such flags are surfaced.
3. **Aggregation must remain comparable across submissions with different N/A profiles.** A submission for which more criteria are structurally inapplicable must not be systematically advantaged or disadvantaged, relative to a submission for which more criteria apply, purely as an artifact of how many criteria happened to be excluded. The specific renormalization mechanism that guarantees this is deferred to Chapter 6 (§5.12); the requirement that such a mechanism exist and be justified is binding now.
4. **Provisional criteria (§5.3, rule 3) that are excluded from a profile are recorded as N/A by design**, not evaluated as absent-and-failing, consistent with rule 1 above.

---

## 5.7 Bonus Criteria Handling

1. **Bonus status is a per-criterion, per-Project-Type designation that Chapter 6 must explicitly assign and document.** A criterion's Required/Bonus status may differ across Project Types where justified (e.g., a criterion evidenced only as an exceptional-performance indicator in one Project Type's sources might be evidenced as baseline-expected in another's); an undocumented or default status is non-conformant.
2. **Bonus contributions are additive to, and computed separately from, the Required-criteria aggregate.** Per WDP §6, a Bonus criterion's performance is combined into the final outcome only after the Required-criteria aggregate (§5.10, step 6) — and, where applicable, the Critical Failure adjustment (§5.5.1, §5.10 step 7) — have already been computed.
3. **Bonus contributions must never compensate for poor Required-criteria performance in general — not only for a Gate failure or a confirmed Critical Failure.** This restates WDP §6's non-compensation principle in full, correcting a narrower reading identified during peer review. Whatever combination mechanism Chapter 6 designs for applying a Bonus contribution (§5.10, step 8) must be structurally incapable of allowing strong Bonus performance to move an otherwise-poor Required-criteria aggregate into a materially better standing than that aggregate would independently support. The two rules below are the strongest, categorical instances of this general principle — full voidance rather than mere limitation — and must not be mistaken for its full extent; Chapter 6 must not treat the absence of a Gate failure or a confirmed Critical Failure as license to let Bonus freely offset ordinary Required-criteria weakness.
   - If a Gate Criterion fails, Aggregation (including any Bonus computation) is never entered at all.
   - If a Critical Failure is confirmed, the Bonus contribution for that submission is void, not merely reduced, since the concern a Critical Failure represents is categorically more serious than any Bonus criterion's contribution is designed to reward.
4. **Absence of Bonus performance must never be scored as a deficiency.** A submission that attempts no Bonus criteria at all must be evaluated identically, on its Required criteria, to one that attempts some but succeeds at none — Bonus absence is not equivalent to Bonus failure, and neither is equivalent to a Required-criterion failure.
5. **The specific magnitude, ceiling, or diminishing-returns treatment of Bonus contributions is deferred to Chapter 6** (§5.12); the rule that Bonus is strictly additive, capped in its ability to influence the outcome relative to Required criteria, and never determinative on its own, is binding now.

---

## 5.8 Confidence-Aware Aggregation

1. **Every criterion outcome entering aggregation carries its Expected Confidence band forward.** Aggregation must not discard the High / Moderate / Not Applicable / Blended distinction (QRS Chapter 4 §4.0.4) at the moment a criterion's outcome is finalized; the band must remain attached to the outcome through to the final Reporting record (QPES §13).
2. **Only post-escalation outcomes are aggregated.** Per QRS Chapter 4 §4.0.5, any AI Evaluator judgment whose declared Confidence falls below the threshold Chapter 6 will define is escalated to Human Reviewer before it is finalized. The pre-escalation (low-confidence) finding is retained in the record for audit purposes but is never itself the value that enters aggregation — only the post-escalation, Human-confirmed-or-overridden value is aggregated.
3. **High-confidence (Objective Engine) and Not-Applicable-confidence (Human Reviewer, authoritative) outcomes enter aggregation at full standing.** Neither category is discounted relative to the other by virtue of Confidence band alone; QPES §12.3 treats Human Judgment as authoritative for the criteria it governs, and Objective Engine outcomes are deterministic by definition (QPES §12.1).
4. **Moderate-confidence (AI Evaluator) outcomes that were not escalated must not enter aggregation with the same standing as a High-confidence outcome**, per WDP §8 — some differential treatment (a discount, a required secondary check, or another mechanism) must apply. The specific mechanism and magnitude are deferred to Chapter 6 (§5.12); the requirement that a differential exist is binding now.
5. **Blended criteria are decomposed into their sub-parts for aggregation purposes**, each sub-part carrying its own Confidence band forward per rules 3–4 above, rather than being treated as a single opaque criterion-level Confidence value. This is consistent with §5.3, rule 5's sub-part weighting requirement.
6. **Confidence-awareness is a mitigation, not a guarantee.** Per QPES §16.2, a biased or incorrect judgment can, in principle, still be produced with high declared Confidence; Chapter 6's aggregation design must not be described or documented as eliminating this risk, only as reducing exposure to it, consistent with QPES §14's own framing of its mitigations.
7. **Relationship between a criterion's Weight and its Confidence-based differential (QOYN Design Decision, clarifying a relationship left unaddressed in the original draft).** A criterion's assigned Weight (§5.1, §5.2, §5.3) represents its standing under full, High-band confidence, and is defined once, at the Project-Type Weighting Profile level, independent of any individual submission. The Confidence-based differential required by rule 4 above is applied *to* that assigned Weight *at the moment of aggregation*, scaled to the specific submission's actual declared Confidence for that criterion — it is a per-submission adjustment applied at aggregation time, not a second, independently-stored quantity, and it never permanently alters the criterion's assigned Weight itself. The specific numeric or mechanical form this scaling relationship takes is deferred to Chapter 6 (§5.12); the requirement that it operate this way — as an aggregation-time adjustment to an otherwise-stable assigned Weight, rather than two unrelated deferred numbers with no defined relationship — is binding now.

---

## 5.9 Human Override Rules

1. **A Human Reviewer's finalized judgment on a criterion is authoritative for aggregation purposes and supersedes any prior Objective or AI-Assisted preliminary finding on that same criterion.** This applies whether the Human Reviewer is the criterion's designated primary Evaluator (QRS Chapter 4, e.g., Innovation/Design Quality) or became involved through escalation (QRS Chapter 4 §4.0.5).
2. **The superseded, prior finding is retained in the evaluation record but excluded from the aggregation computation**, preserving the audit trail (QPES §8.5, §13) without allowing a pre-override value to double-count or leak into the final outcome.
3. **Every Human Override must cite the specific evidence examined**, extending the evidentiary discipline QPES §8.2 already requires of human reviewers generally into the aggregation context specifically — an override without a cited evidentiary basis is non-conformant and must not be accepted into the aggregation computation.
4. **A Human Override may not be applied retroactively to a submission's already-finalized, reported outcome.** Consistent with QPES Principle 8.5 (reproducibility) and the rubric-versioning requirement it supports, correcting a past outcome requires a new evaluation cycle under a recorded rubric version, not an in-place mutation of a prior result.
5. **Resolution of conflicting or sequential Human Reviewer judgments on the same criterion** (for example, a disagreement discovered during calibration, per QPES §14 mitigation 6) **is not addressed by this chapter** and is carried forward as an open process question for Chapter 6 or a subordinate operational specification to resolve; it is not a numeric decision and is therefore not listed in §5.12, but it must not be assumed resolved by anything stated above.

---

## 5.10 Aggregation Workflow

**(QOYN Design Decision.)** The following ten-step ordered workflow integrates §§5.1–5.9 into a single conceptual sequence. Neither QPES nor WDP specifies this particular step count or ordering; it extends, and does not replace, the Evaluation Lifecycle already defined in QPES §10; steps 1–5 below correspond to QPES §10 steps 1–6, and steps 6–10 below constitute the elaboration of QPES §10 step 7 (Aggregation) that QPES itself deferred.

**Aggregation outputs (QOYN Design Decision, resolving a hidden assumption identified during peer review): both domain-level outcomes and a single overall aggregate are produced — one is never a replacement for the other.** Every Evaluation Domain's own combined outcome, drawn from its constituent Required criteria (§5.2, §5.3), is retained and reported individually, exactly as QRS Chapter 2 established domains as distinct areas of evaluation. The single overall aggregate produced by steps 6–9 below is a further combination of those domain-level outcomes, not a substitute for them; nothing in this chapter authorizes discarding domain-level outcomes once an overall aggregate exists. The specific numeric form of both the domain-level outcomes and the overall aggregate remains deferred to Chapter 6 (§5.12).

1. **Gate Validation.** Evaluate all Gate Criteria (currently: Build & Execution Success). An unambiguous failure produces a Gate-Failure Verdict and terminates the workflow at this step (§5.5). An ambiguous failure escalates to Human Reviewer, whose determination decides whether the workflow proceeds to step 2 or terminates with a Gate-Failure Verdict.
2. **Domain Assessment.** For a submission that passes all Gate Criteria, every applicable criterion (per the submission's Project-Type Weighting Profile) is evaluated per its QRS Chapter 4 methodology, producing an Evidence-cited outcome, an Evaluator record, and a declared Confidence for each.
3. **Confidence Resolution and Escalation.** Any AI Evaluator outcome falling below the Chapter-6-defined Confidence threshold is escalated to Human Reviewer (§5.8, rule 2; QRS Chapter 4 §4.0.5) and finalized only after that review. Any criterion whose designated Evaluator is Human Reviewer by nature — including via a criterion's own Chapter 4 methodology that routes specific findings to Human Reviewer confirmation as a standing design choice, such as Academic Integrity (§4.16) — is finalized directly by that reviewer, evidence-cited (§5.9). **This step must produce a finalized outcome for a criterion before that outcome is used in step 4; step 4 never operates on a pre-finalization value.**
4. **Critical Failure Screening.** Once a criterion's outcome is finalized per step 3, it is checked against the Chapter-6-defined Critical Failure condition list (§5.5.1). Per §5.5.1, rule 2, a positive finding is treated as a confirmed Critical Failure directly, without further review, wherever step 3's finalization already involved a Human Reviewer confirmation of that same finding; only where step 3 finalized the outcome through an Objective Engine or an AI Evaluator judgment not itself requiring Human Reviewer confirmation does a positive finding here trigger a first, and only, Human Reviewer confirmation. **This step runs sequentially after step 3 for each criterion — never concurrently with, or independently of, that criterion's own finalization — so that no criterion receives more than one Human Reviewer confirmation of the same finding.**
5. **N/A and Bonus/Required Partitioning.** Every finalized criterion outcome is partitioned into exactly one of: Not Evaluable (§5.6), Bonus (§5.7), or Required (§5.3). No criterion may belong to more than one partition for a given submission. A placeholder-weighted Provisional criterion (§5.3, rule 3, option (b)) occupies its ordinary Required or Bonus partition, annotated as provisional, rather than requiring a fourth partition.
6. **Required-Criteria Aggregation.** The Required-criteria outcomes are combined according to the submission's Project-Type Weighting Profile (§§5.1–5.4), respecting Confidence-aware treatment (§5.8, including the Weight/Confidence relationship of §5.8 rule 7) and N/A renormalization (§5.6, rule 3), into domain-level outcomes and a single Required-criteria aggregate (see "Aggregation outputs" above). The combination mechanism itself is deferred to Chapter 6 (§5.12).
7. **Critical Failure Application.** If one or more Critical Failures were confirmed in step 4, a single override (not compounded per §5.5.1, rule 5) is applied to the Required-criteria aggregate now, per §5.5.1, rule 3 — before any Bonus contribution is considered. Per §5.5.1, rule 3's clarification, the triggering criterion's outcome remains included in step 6's computation for traceability; this step supersedes the resulting Verdict rather than adding a second penalty on top of it. If no Critical Failure was confirmed, this step has no effect.
8. **Bonus Application.** If no Critical Failure was confirmed in step 7, any Bonus-criteria contributions (§5.7) are added to the (Critical-Failure-adjusted, where applicable) Required-criteria aggregate, subject to §5.7, rule 3's general non-compensation constraint. If a Critical Failure was confirmed, Bonus contributions are void for this submission (§5.7, rule 3).
9. **Final Outcome and Reporting.** The resulting domain-level outcomes and overall aggregate, together with every contributing Evidence item, Evaluator, Confidence band, N/A flag, Bonus contribution, and any Critical Failure or Human Override applied (including a full disclosure of every individually confirmed Critical Failure where more than one was found, per §5.5.1, rule 5), is recorded in a Reporting record sufficient to reconstruct the outcome after the fact (QPES §8.5, §13, §9 layer 7).
10. **Calibration Feedback.** As in QPES §10 step 9, this workflow's outcomes are made available, in aggregate and over time, for comparison against Human Judgment outcomes as part of the ongoing, out-of-band Reliability & Fairness process (QPES §14). This step does not occur per-submission and is unaffected by this chapter.

---

## 5.11 Traceability to Weighting Design Principles

| WDP Principle | Implemented in Chapter 5 | Notes |
|---|---|---|
| §1 Weighting Philosophy | §5.0 (constraints), §5.1 (hierarchy) | Establishes that weighting combines, never invents, precision. |
| §2 Domain Importance Principles | §5.2 (rules 1–3, 6) | Universal Criteria floor; documented exclusions only. |
| §3 Project-Type Adaptation Principles | §5.4 | Adaptation confined to profile content, never to architecture. |
| §4 Gate Criteria Principles | §5.5 | Gates remain minimal, Objective, unweighted. |
| §5 Non-Evaluable (N/A) Criteria Handling | §5.6 | N/A excluded from computation, never defaulted. |
| §6 Bonus vs. Required Criteria | §5.3 (rule 2), §5.7 | Additive, non-displacing, separately tracked. |
| §7 Critical Failure Principles | §5.5.1 | Human-confirmed override, applied before Bonus. |
| §8 Confidence-Aware Evaluation Principles | §5.8 | Confidence band carried through to aggregation; Moderate differentiated from High. |
| §9 Human Override Principles | §5.9 | Authoritative, evidence-cited, non-retroactive. |
| §10 Aggregation Principles | §5.10 | Deterministic workflow; Gate-first, Critical-Failure-before-Bonus ordering. |
| §11 Future Extensibility Rules | §5.4 (rule 3), §5.12 | New Project Types/criteria fit the existing structure; no self-referential calibration. |

No rule in §§5.1–5.10 lacks an entry in this table, and no WDP principle lacks a corresponding implementation above; this table itself is the binding cross-check that Chapter 5 fully operationalizes WDP without exceeding it.

**Note on QOYN Design Decision markers.** Several structural mechanisms in §§5.1–5.10 — the four-level Weight Hierarchy and its three "outside the hierarchy" categories (§5.1), the Bonus Profile concept (§5.1, §5.7), the ten-step Aggregation Workflow and its dual domain-level/overall-aggregate output (§5.10), the placeholder-Provisional partition treatment (§5.3, §5.10), the non-compounding treatment of multiple Critical Failures (§5.5.1), and the Weight/Confidence-differential relationship (§5.8) — are marked inline as "(QOYN Design Decision)" because they operationalize the WDP principle named in this table into a specific mechanism WDP itself does not specify. The table entry for each such row identifies which WDP principle licenses the mechanism to exist; the marker identifies that the mechanism's specific shape is QOYN's own, not WDP's or QPES's.

---

## 5.12 Open Numeric Decisions

The following numeric values, scales, or thresholds are intentionally **not** assigned by this chapter and are deferred to Chapter 6. Chapter 6 must resolve every item below without violating any rule stated in §§5.1–5.10.

1. **The unit and scale of domain and criterion emphasis** (§5.1, §5.2 rule 4) — e.g., whether emphasis is expressed as a percentage, an ordinal rank, a point allocation, or another unit.
2. **The specific emphasis value assigned to each of the nineteen domains, within each of the nine Project-Type Weighting Profiles** (§5.2).
3. **The specific emphasis value assigned to each applicable criterion within each domain, within each profile** (§5.3), including the treatment (excluded vs. flagged placeholder) and any placeholder value for the five Provisional criteria (§5.3, rule 3).
4. **The relative sub-part contribution ratio for Hybrid criteria** (§5.1 Level 4; §5.3, rule 5) — e.g., how much of a Hybrid criterion's own outcome is attributable to its Objective sub-part versus its AI-Assisted or Human sub-part.
5. **The Confidence threshold below which an AI Evaluator judgment triggers escalation** (§5.8, rule 2; carried forward from QPES §9.6, which itself already deferred this value).
6. **The differential treatment (discount factor, required secondary check, or other mechanism) applied to Moderate-confidence outcomes relative to High-confidence outcomes** (§5.8, rule 4).
7. **The renormalization mechanism applied when N/A criteria are excluded from a submission's aggregate**, ensuring comparability across submissions with differing N/A profiles (§5.6, rule 3).
8. **The combination mechanism used to compute the Required-criteria aggregate** from individual criterion outcomes and their weights (§5.10, step 6) — the arithmetic or rule-based method itself, not only its inputs.
9. **The mechanism and magnitude of the Critical Failure override** applied to the Required-criteria aggregate (§5.5.1, rule 4) — e.g., a hard cap, a fixed unfavorable Verdict override, or another mechanism.
10. **The magnitude, ceiling, or diminishing-returns treatment of Bonus contributions** relative to the Required-criteria aggregate (§5.7, rule 5).
11. **The specific per-criterion Required vs. Bonus designation**, per Project Type (§5.7, rule 1) — a classification decision with downstream numeric consequences, even though the designation itself is categorical rather than numeric.
12. **The specific list and definition of Critical Failure conditions** beyond the Academic Integrity precedent already established in QRS Chapter 4 (§5.5.1, rule 1).
13. **The rounding, precision, and Verdict-banding convention** for converting a final numeric aggregate (once one exists) into a categorical Verdict (e.g., pass / needs-improvement / fail), per QPES §5's Verdict/Score distinction.
14. **The calibration cadence and statistical agreement threshold** used to judge whether AI-Assisted classification may expand to additional criteria over time (QPES §14 mitigation 6, §17.2) — timing and statistical parameters only; the requirement that calibration occur at all is already binding under QPES.
15. **Any Objective Engine measurement threshold referenced but not reproduced in QRS Chapter 4** (e.g., specific timing, contrast-ratio, or dimensional thresholds noted in the underlying literature review for Mobile, Robotics, or other Project Types) — these remain open pending Chapter 6 or a subordinate technical specification, and must be sourced from the relevant external standard rather than invented.
16. **The specific numeric or mechanical form of the Weight/Confidence-differential scaling relationship** (§5.8, rule 7) — i.e., precisely how the Confidence-based differential (item 6 above) is applied to an assigned Weight (items 1–3 above) at aggregation time.
17. **The specific numeric form of the retained domain-level outcomes and of the single overall aggregate** (§5.10, "Aggregation outputs") — i.e., the unit, scale, and structure in which both are expressed and reported.

---

## 5.13 Revision Summary

This section records every modification made to Chapter 5 in response to the independent peer review of Chapter 5. Only the peer review's accepted minor findings were addressed. No numeric weight or formula was introduced; no domain, criterion, or evaluation method from Chapters 2–4 was added, removed, or redefined; Chapters 1–4 and `Weighting_Design_Principles.md` were not modified; and the chapter's conceptual architecture is unchanged.

**1. Clarified the Bonus Criteria hierarchy question.** §5.1 now explicitly places Bonus Criteria among the categories "outside" the Weight Hierarchy, alongside Gate Criteria and Critical Failure findings, governed instead by a newly named, separate **Bonus Profile** mechanism. This single consistent model is carried through §5.3, §5.7, and §5.10, replacing the prior draft's ambiguity as to whether Bonus occupied Level 3 of the hierarchy.

**2. Restored full alignment with WDP §6.** §5.7, rule 3 now states the general non-compensation principle first — Bonus must never compensate for poor Required-criteria performance in general — with the Gate-failure and Critical-Failure voidance rules presented as the strongest, categorical instances of that general principle rather than its full extent. §5.10, step 8 now cross-references this general constraint.

**3. Resolved the Confidence Resolution / Critical Failure Screening / Chapter 4 escalation ordering ambiguity.** §5.10, steps 3–4 are now explicitly sequential (step 4 only operates on outcomes step 3 has already finalized) rather than "alongside" one another. §5.5.1, rule 2 now states that Critical Failure Screening never duplicates a Human Reviewer confirmation a criterion's own Chapter 4 methodology (e.g., Academic Integrity, §4.16) has already produced — it either classifies an already-confirmed finding or triggers the first and only confirmation, never both.

**4. Defined the Critical-Failure-triggering criterion's relationship to ordinary aggregation.** §5.5.1, rule 3 now explicitly states that the triggering criterion remains included in the ordinary step-6 Required-criteria aggregate for traceability, and that the step-7 override supersedes the resulting Verdict rather than adding a second, independent penalty on top of it.

**5. Added handling for multiple simultaneous Critical Failures.** §5.5.1, rule 5 (new) states that every confirmed Critical Failure is individually recorded and disclosed, but the override itself is applied once per submission and does not compound with additional confirmed findings. §5.10, steps 7 and 9 were updated to reflect this.

**6. Defined the placeholder-weighted Provisional criterion's partition.** §5.3, rule 3 and §5.10, step 5 now state that a Provisional criterion included with a placeholder Weight (option (b)) occupies its ordinary Required or Bonus partition, annotated as provisional, rather than requiring a fourth partition category — resolving the prior draft's silence on this case.

**7. Clarified the relationship between criterion Weight and Confidence-based differential, without assigning numeric values.** §5.8, rule 7 (new) states that the Confidence-based differential is applied to a criterion's assigned Weight at aggregation time, as a per-submission scaling relationship, rather than being a second, unrelated deferred quantity. The specific numeric form remains deferred (§5.12, item 16, new).

**8. Stated explicitly that QOYN produces both domain-level outcomes and a single overall aggregate.** §5.10 now opens with an explicit "Aggregation outputs" statement resolving this previously hidden assumption; domain-level outcomes (per QRS Chapter 2) are always retained and reported alongside, not replaced by, the single overall aggregate. The numeric form of both remains deferred (§5.12, item 17, new).

**9. Marked Chapter-5-original mechanisms as "(QOYN Design Decision)."** Applied to: the four-level Weight Hierarchy and its three "outside the hierarchy" categories (§5.1); the Bonus Profile concept (§5.1); the placeholder-Provisional partition treatment (§5.3); the Critical Failure ordering and non-duplication rule (§5.5.1, rule 2); the double-counting clarification (§5.5.1, rule 3); the non-compounding rule for multiple Critical Failures (§5.5.1, rule 5); the Weight/Confidence relationship (§5.8, rule 7); the ten-step Aggregation Workflow and its dual-output statement (§5.10); and the future-Project-Type extensibility mechanism (§5.4.1). A summary note was added to §5.11 explaining this labeling convention and its relationship to the traceability table.

**10. Improved terminology consistency.** §5.0.1 (new) defines "Weight," "Emphasis," "Comparable/Comparability," and "Aggregation" with fixed, non-overlapping meanings, resolving interchangeable usage identified during peer review.

**11. Added future Project Type extensibility guidance.** §5.4.1 (new) states that introducing a Project Type beyond the current nine requires first extending QRS Chapter 1 with a new per-type entry under the same literature-review discipline, so that §5.4, rule 3's traceability requirement can be satisfied prospectively rather than being an unstated barrier to QPES §15's extensibility guarantee.

**Not changed.** No numeric weight, scale, threshold, or formula was assigned anywhere in this chapter; §5.12 grew from fifteen to seventeen enumerated Open Numeric Decisions to capture the two new deferred relationships introduced by items 7 and 8 above, but no item was resolved with an actual value. No domain, criterion, evaluation method, or Evaluator category from Chapters 2–4 was added, removed, or redefined. Chapters 1–4 and `Weighting_Design_Principles.md` were not modified.

---

*End of QOYN Rubric Specification (QRS) v1.0, Chapters 1–5. Chapter 5 defines the weighting and aggregation mechanism only, fully traceable to `Weighting_Design_Principles.md` per §5.11. No numeric weight, scale, threshold, formula, API, or implementation detail has been assigned anywhere in this chapter; every such value is enumerated in §5.12 as an Open Numeric Decision reserved for Chapter 6, consistently updated per this chapter's Revision Summary (§5.13). No further chapters are authorized under this version. Final numeric weights, aggregation formulas, API contracts, and implementation-level content remain out of scope and are deferred to subordinate specifications — beginning with Chapter 6 — conforming to QPES v1.0, to `Weighting_Design_Principles.md`, and to this document, per QPES §4.2 and §15.*
