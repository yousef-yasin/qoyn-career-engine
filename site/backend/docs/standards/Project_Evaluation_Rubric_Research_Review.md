# Peer Review Report: *Project Evaluation Rubric Research*

---

## 1. Title

**Peer Review of "Project Evaluation Rubric Research" (docs/standards/Project_Evaluation_Rubric_Research.md)**
*A Formal Independent Review Prepared in Support of the QOYN Rubric Specification (QRS) Research Track*

---

## 2. Purpose

This document records the findings of an independent peer review of the research document *Project Evaluation Rubric Research* (`docs/standards/Project_Evaluation_Rubric_Research.md`). The purpose of this review is to assess the reviewed document's factual accuracy, citation integrity, internal consistency, and evidentiary strength prior to its use as foundational material for the QOYN Rubric Specification (QRS). This review report is a documentation artifact only: it records findings already produced during a prior independent review pass and does not itself perform new analysis, propose a rubric, or modify the reviewed document in any way.

---

## 3. Review Scope

The review covers the entirety of the document *Project Evaluation Rubric Research* (`docs/standards/Project_Evaluation_Rubric_Research.md`), comprising:

- Sections 0–0.1 (Purpose, Scope, Methodology and Research Integrity Notes)
- Section 1 (Cross-Cutting Foundational Frameworks: ABET, ACM/IEEE-CS curricula, ISO/IEC 25010 family, and the recurring structural pattern)
- Sections 2–10 (the nine project-type sections: Web Applications, Mobile Applications, Desktop Applications, AI/ML Projects, Data Science Projects, IoT Projects, Robotics Projects, Cybersecurity Projects, Game Development Projects)
- Section 11 (Cross-Type Synthesis)
- Section 12 (Comparison Tables)
- Section 13 (Universal and Project-Specific Criteria)
- Section 14 (Limitations and Honest Negative Results)
- Section 15 (Source Index)

The review examined factual claims, cited standards and organizations, internal cross-references, arithmetic and numeric consistency, and the evidentiary basis for analytical and synthesis-level claims throughout the document. The review did not extend to matters outside the reviewed document's own scope (e.g., it does not evaluate any future QOYN Rubric Specification, since none exists yet).

---

## 4. Review Methodology

The review was conducted as a close, section-by-section reading of the full reviewed document, cross-checking claims against the reviewer's own domain knowledge of the cited standards, organizations, and frameworks (ABET, ACM/IEEE-CS curricular guidelines, ISO/IEC standards families, IEEE competitions, and named industry/community sources). The review assessed the document against nine specific criteria, in accordance with the review brief under which it was originally conducted:

1. Factual accuracy
2. Citation accuracy
3. Unsupported claims
4. Hallucinated standards
5. Duplicate information
6. Contradictory statements
7. Missing major international standards
8. Weak evidence
9. Sections requiring clarification

Findings were recorded with line-level references to the reviewed document where practicable, to support traceability and independent re-verification. The review was performed in read-only mode: the reviewed document was not modified, and no new rubric, scoring scheme, or design decision was proposed at any point during the review. This peer review report transcribes and formally structures the findings of that review; it introduces no additional review commentary beyond what was already produced.

---

## 5. Overall Assessment

The reviewed document is judged to be a substantially disciplined and well-organized literature review that largely succeeds at its stated goal of cataloging existing, real-world project evaluation frameworks without fabricating criteria or standards. Its explicit "Methodology and Research Integrity Notes" section, its consistent practice of flagging unreadable or snippet-derived sources, and its willingness to report negative findings (e.g., "no IEEE competition judges desktop applications") are notable strengths that distinguish it from a less careful survey.

At the same time, the review identified one clear internal contradiction concerning ABET program-criteria uniqueness, one internally-checkable arithmetic error in a competition scoring breakdown, several claims stated with more confidence than their evidentiary basis supports, a small number of specific factual claims that could not be independently corroborated, recurring content duplication across sections, and a number of major international standards and frameworks that are absent from the document's coverage despite falling within its stated scope.

None of the identified issues undermine the document's overall structure or its value as a foundational research artifact. The issues identified are, in the reviewer's assessment, correctable through targeted revision rather than indicative of a need for wholesale rework.

---

## 6. Strengths

The review identified the following strengths in the reviewed document:

- **Explicit research-integrity discipline.** The document consistently distinguishes fully-read sources from snippet-derived or unreadable ones (e.g., sources marked "fully read" versus "fetch blocked" or "snippet-derived, not independently confirmed by full-document read"), and this labeling convention is applied throughout the majority of the document.
- **Honest reporting of negative findings.** Genuine gaps (e.g., the absence of IEEE competitions judging web, mobile, or desktop application deliverables; the absence of a game-development-specific ACM/IEEE curricular guideline) are reported as findings in their own right rather than elided or filled in with invented content.
- **Disciplined refusal to invent standards.** The document does not appear to fabricate standard numbers or organizations outright; where a detail could not be confirmed (e.g., "not all 7 category names independently confirmed," "remaining weight composition not captured"), it says so explicitly rather than guessing.
- **Consistent internal cross-referencing.** Shared sources that recur across multiple project-type sections (e.g., CMU's Data Science Capstone, the IEEE Region 10 Robotics/Innovation Competition, the ASEE senior-design rubric paper) are correctly cross-referenced back to their first full treatment rather than being redundantly re-described in most cases.
- **A dedicated Limitations section.** Section 14 of the reviewed document proactively documents categories of gaps (unreadable PDFs, snippet-only sources, secondary-source citations) as honest negative results, which is good practice for a literature review of this kind.

---

## 7. Factual Accuracy Findings

- The ABET outcome counts documented in Section 1.1 of the reviewed document (five CAC Student Outcomes; seven EAC Student Outcomes) are consistent with the reviewer's understanding of the current post-2019 harmonized ABET criteria, and the explicit clarification that the "5 outcomes" and "7 outcomes" framings are frequently conflated is a genuinely useful disambiguation.
- The description of the ISO/IEC 25010:2011-to-2023 transition (eight to nine characteristics, Usability renamed to Interaction Capability, Safety added) is broadly correct in substance, but the characterization of Portability as simply "renamed" to Flexibility is a simplification; the reviewer's understanding is that the 2023 revision redistributed Portability's sub-characteristics into a new Flexibility characteristic and moved others (e.g., replaceability) into Compatibility, rather than executing a clean one-to-one rename.
- The claim of a "second edition draft" of ISO/IEC 25059 with a public-comment vote closing in "March 2026," restructuring the family into a "25010/25019/25011 stack," is stated with unusual precision and could not be independently corroborated by the reviewer. This is flagged as the most speculative-sounding discrete factual claim identified in the document.
- A scoring-arithmetic inconsistency was identified in the RoboCupJunior Soccer rubric description: the document states "51 max points across 7 dimensions" but the itemized breakdown provided (30 + 7 + 5 + 5 + 3 + 5 + 1) sums to 56, not 51.
- The IEEE BigData Cup metric described as "pass^3" (in a discussion otherwise using the standard "pass@1" notation) is an unusual construction inconsistent with conventional "pass@k" notation used in the machine-learning competition literature, and is flagged as a probable transcription artifact requiring re-verification against the primary source.
- The PEGI "2026 rules overhaul" concerning loot-box and battle-pass age-rating triggers is stated with declarative confidence despite being a highly specific, recently-dated regulatory claim of the kind that warrants independent re-verification.
- The NIST SP 800-53 Revision 5 control count ("~1,196 individual controls") is an unusually precise figure that could not be independently confirmed and should be treated as approximate.
- The following standard identifiers and structural claims were checked against the reviewer's domain knowledge and found consistent: ISO/IEC 25059:2023, ISO/IEC TR 24028:2020, ISO/IEC 23053:2022, ISO/IEC 23894:2023, ISO/IEC 42001:2023, ISO/IEC 25012:2008, ISO/IEC 27001:2022/27002:2022, ISO/IEC 15408 (Common Criteria, EAL 1–7), ISO 13482:2014, NIST SP 800-181 Revision 1, NIST Cybersecurity Framework 2.0 (six functions including the newly added "Govern"), "Model Cards for Model Reporting" (arXiv:1810.03993), and "Datasheets for Datasets" (arXiv:1803.09010).

---

## 8. Citation Review

- The majority of citations in the reviewed document are presented as truncated URL fragments (e.g., a Rose-Hulman capstone rubric PDF path shown with an ellipsis) rather than complete bibliographic entries with author, title, publisher, and access date. This is judged an acceptable practice for sources explicitly marked as unreadable, but for sources marked "fully read," complete citation detail would better support reproducibility.
- The citation to arXiv:2603.21551 (an agentic-CTF grading rubric paper) has an internally plausible identifier format given the document's stated research date, but its existence and content were not independently re-verified in this review and are flagged as warranting a targeted check before any downstream reliance.
- Several sources are cited via general program or course-catalog pages rather than the specific syllabus or rubric document under discussion (e.g., the Carnegie Mellon University Robotics Institute undergraduate capstone entry, the University of Michigan ROB 450 entry). In each case the reviewed document accurately characterizes these as program descriptions rather than rubrics, which is correct practice, though the citation labeling does not always make this distinction as visible as it could be.
- Internal cross-reference numbering (e.g., references of the form "see Section 1.2" or "see §5.1") was checked throughout and found to consistently and correctly target the intended sections.

---

## 9. Unsupported Claims

- The claim in Section 1.4 that the recurring three-part evaluation pattern (technical/functional performance, documentation/process rigor, communication/presentation) constitutes "strong evidence of a genuinely convergent, cross-institutional consensus... not an artifact of citation or copying between the sources" is asserted with more confidence than the five illustrative examples offered can support. This claim is also in tension with the document's own explanation elsewhere (Sections 2.7 and 11.2) that similarities across institutions arise from shared ABET/QAA-style accreditation logic — itself a form of common ancestry that could equally explain convergence through indirect standardization rather than independent invention.
- The causal explanation offered in Section 8.7 — that technical/compliance criteria are "culturally understood" as best certified by experts or automated systems, while creative/subjective quality is "culturally understood" as best judged by a broad audience — is built from a small number of contrastive examples (principally RoboCupJunior/FIRST versus Ludum Dare) and is stated as a general pattern with more confidence than this evidentiary base supports.
- The claim in Section 11.1 (item 5) that reproducibility/artifact-completeness checklists have no equivalent movement in Web/Mobile/Desktop, IoT, Robotics, Cybersecurity, or Game Development is an absence-of-evidence claim presented without the same explicit epistemic hedging (e.g., "identified through active, targeted searching") that the document applies elsewhere, notably in Section 14.

---

## 10. Potential Hallucinations

- No outright invented standard numbers or fabricated organizations were identified with high confidence during this review.
- The weakest point identified is the claim, discussed under Factual Accuracy Findings above, combining ISO/IEC 25059, 25019, and 25011 into a specific "restructured stack" tied to a named 2026 vote-closing date. While each individual standard number is real, the specific configuration and timeline asserted could not be corroborated and is judged the pattern most consistent with a plausible-sounding but unverified synthesis, rather than either a confirmed fact or a clean fabrication of a nonexistent standard.
- The reviewed document is otherwise judged commendably disciplined in this regard: it repeatedly and explicitly declines to state details it could not confirm (e.g., leaving certain competition weight compositions or knowledge-area names explicitly marked as unconfirmed) rather than filling gaps with invented specifics. This disciplined behavior should be preserved in any revision.

---

## 11. Duplicate Content

- The ACM SIGKDD Research-Track-versus-Applied-Data-Science-Track finding is substantively restated four times across the document: in the cross-cutting frameworks section, in a comparison table cell in the AI/ML section, in prose in the AI/ML synthesis subsection, and again in the cross-type differences subsection (where it is additionally miscategorized — see Section 12 of this review, "Sections Requiring Clarification").
- The recurring three-part structural pattern (technical/functional performance, documentation/process, communication/presentation) is described in near-identical terms, using the same illustrative examples, in both the cross-cutting frameworks section and the cross-type synthesis section.
- The observation that university programs generally decline to publish detailed, point-weighted capstone grading rubrics is restated at least nine times: once in the university-rubric subsection of each of the nine project-type sections, once in the cross-type synthesis section, and once again in the limitations section. Each individual instance is independently justified as documentation of that specific category's gap, but the cumulative volume of near-identical phrasing is the single most repeated claim in the document and represents an opportunity for consolidation.
- The AI-evaluability gradient described in the cross-type synthesis narrative is restated in near-identical, condensed form in the corresponding comparison table later in the document.

---

## 12. Contradictions

- **Primary contradiction identified.** The Cybersecurity section of the reviewed document states that "Cybersecurity is the only one of the nine categories in this review with a dedicated ABET undergraduate program criterion." This directly contradicts the document's own cross-cutting frameworks section and its Data Science section, both of which describe a separately-approved, dedicated ABET/CSAB Data Science program criterion (approved at first reading in 2021, with amendments proceeding through a public comment period and first application scheduled for the 2026–27 accreditation cycle). The "only one" superlative in the Cybersecurity section appears to overlook the Data Science program criteria documented twice elsewhere in the same document. This is assessed as the clearest, most concretely verifiable internal contradiction identified during the review.
- **Minor citation-year inconsistency.** The robotics vocabulary standard ISO 8373 is cited with one year notation in the cross-cutting frameworks summary table and a different, more detailed year notation in the body of the Robotics section. This is not a substantive factual contradiction but is an inconsistency in how the same standard is dated across two locations in the same document.
- No other clear factual contradictions were identified. The document is otherwise judged generally careful in keeping per-section claims consistent with the consolidated ABET, ISO, and ACM/IEEE reference material established in its cross-cutting frameworks section.

---

## 13. Missing Standards

The following major international standards and frameworks, judged relevant to the reviewed document's own stated scope, were not found to be addressed:

- **IEC 62443** (industrial automation and control systems / IoT cybersecurity) — relevant at the intersection of the document's dedicated IoT and Cybersecurity sections, where it is not mentioned in either.
- **NIST AI Risk Management Framework (AI RMF 1.0)** — absent from the AI/ML section despite that same section's reliance on comparable NIST frameworks elsewhere in the document (the Cybersecurity Framework and SP 800-53 are both covered in the Cybersecurity section).
- **The EU AI Act** — a major current AI governance and risk-classification framework, not addressed in the AI/ML section despite that section's emphasis on trustworthiness and governance-oriented standards (ISO/IEC 42001, ISO/IEC TR 24028).
- **MITRE ATT&CK** — a widely used industry framework for cybersecurity capability assessment, absent from the otherwise comparatively thorough Cybersecurity section.
- **ISO/IEC/IEEE 12207** (software life cycle processes) and **ISO/IEC/IEEE 29148** (requirements engineering) — foundational software engineering process standards with cross-cutting relevance to nearly every software-oriented project type covered by the document, not addressed anywhere.
- **ISO/IEC/IEEE 29119** (software testing) — a directly relevant testing-quality standard not addressed despite the document's extensive treatment of quality characteristics elsewhere.
- **IEC 61508** (functional safety of electrical/electronic/programmable electronic safety-related systems) — relevant to the Robotics and IoT sections alongside the ISO 10218 and ISO 13482 standards that are covered, but not itself addressed.
- **SWEBOK** (the IEEE Computer Society Software Engineering Body of Knowledge) and **CMMI** (Capability Maturity Model Integration) — major reference frameworks for software engineering practice and process maturity, not addressed despite the document's substantial coverage of ACM/IEEE curricular guidelines.
- The general **OWASP Top 10** web application security risk list (distinct from the OWASP IoT Top 10 and the OWASP Web Security Testing Guide, both of which are cited elsewhere in the document) is not cited in the Web Applications section, whose treatment of security is limited to a single general statement.

---

## 14. Weak Evidence

- The PEGI 2026 rules overhaul claim (Game Development section) and the ISO/IEC 25059 second-edition timeline claim (cross-cutting frameworks section) are both stated with declarative confidence despite resting on unverifiable, highly specific, recently-dated details; neither carries the explicit "lower confidence" or "snippet-derived" labeling that the document applies rigorously to comparably uncertain claims elsewhere.
- The IEEE BigData Cup "pass^3" metric (Data Science section) is likewise presented as confirmed fact without a confidence caveat, despite the notational inconsistency noted under Factual Accuracy Findings above.
- Two academic papers cited in the Game Development section's university-rubric subsection (a 2009 ACM Digital Library paper and a 2025 ACM Transactions on Computing Education paper) are not labeled "(fully read)" or "(snippet-derived)" in the manner applied to most other sources in the document, leaving their confidence level ambiguous relative to the document's own labeling convention.
- The causal narratives concerning crowd-judging versus expert-judging patterns (Robotics and Game Development sections) rest on a small number of contrastive examples generalized into a broader claimed pattern, as discussed under Unsupported Claims above.

---

## 15. Sections Requiring Clarification

- The cross-type differences subsection's treatment of the KDD Research-Track-versus-ADS-Track finding is misplaced in category terms: it is presented as an example of a "difference across project types," but it in fact describes an intra-category tension within a single project type (AI/ML, across two tracks of a single conference), not a difference between two of the nine project types that the surrounding subsection is otherwise structured to compare.
- Subsection numbering is inconsistent across the three general-application-software sections: the Web Applications section gives ACM, ABET, and ISO treatment each their own numbered subsection, while the Mobile Applications and Desktop Applications sections each collapse the same three source classes into a single combined subsection. This creates uneven granularity and cross-referencing difficulty across otherwise structurally parallel sections.
- The Cybersecurity section's competitions subsection heading blends IEEE-affiliated and non-IEEE-affiliated sources under a single label, departing from the clean separation between "IEEE Competitions" and "Industrial Practices" maintained as distinct headings in every other project-type section.
- The "Objective/Subjective" and "AI-evaluable" columns used throughout the document's comparison tables mix the document's own analytical judgment with directly sourced fact in the same cell format. This is functionally usable but does not allow a reader to easily distinguish, at a glance, source-reported information from the reviewed document's own inference.

---

## 16. Recommended Changes

The following changes are recommended for consideration. No changes have been applied to the reviewed document; these are listed for the record only.

1. Resolve the ABET "only" contradiction identified in the Cybersecurity section by removing the unqualified superlative claim or qualifying it against the Data Science program criteria already documented elsewhere in the same document (for example, by distinguishing "currently applied" from "approved but not yet applied" accreditation criteria).
2. Correct or reconcile the RoboCupJunior scoring total, whose stated maximum does not match the sum of its own itemized components.
3. Add explicit lower-confidence labeling, consistent with the convention used elsewhere in the document, to: the ISO/IEC 25059 second-edition/restructuring claim, the PEGI 2026 rules-overhaul claim, and the IEEE BigData Cup "pass^3" metric claim.
4. Independently verify the arXiv:2603.21551 citation before any downstream reliance on its content.
5. Relocate or reframe the KDD Research-versus-ADS-Track item currently presented as a cross-project-type difference, since it more accurately describes an intra-category contrast within AI/ML.
6. Consolidate repeated content, in particular the duplicated treatment of the three-part structural pattern and the KDD Research-versus-ADS-Track finding, each of which is currently stated in full more than once rather than stated once and cross-referenced.
7. Add an explicit "scope boundary" or "standards not covered" note acknowledging major frameworks outside the document's current coverage, at minimum IEC 62443, the NIST AI Risk Management Framework, the EU AI Act, and MITRE ATT&CK, so that their absence reads as a documented scope decision rather than an oversight.
8. Normalize citation-year notation for standards cited in more than one location (for example, ISO 8373, whose year notation differs between the cross-cutting frameworks table and the Robotics section body).
9. Normalize subsection numbering granularity across the Web, Mobile, and Desktop Applications sections so that ACM, ABET, and ISO treatment are presented with consistent structure across all three.
10. Apply the document's existing "(fully read)" / "(snippet-derived)" confidence-labeling convention to the two academic papers cited in the Game Development section's university-rubric subsection, for consistency with the rest of the document.

---

## 17. Final Recommendation

On the basis of the findings recorded in this report, the reviewed document is assessed as a fundamentally sound and well-disciplined literature review that is suitable to serve as foundational research input for the QOYN Rubric Specification (QRS), subject to a targeted revision pass addressing the items listed under Recommended Changes above — most importantly, resolution of the identified ABET contradiction and the RoboCupJunior scoring-arithmetic error, both of which are objectively checkable and correctable without requiring new research. The remaining findings (confidence labeling, content consolidation, and scope-boundary documentation for standards not covered) are improvements to precision and completeness rather than defects that compromise the document's core validity. No finding identified during this review indicates fabrication of sources, systematic factual unreliability, or a need to redo the underlying research.

This review does not constitute approval, rejection, or design input for any future QOYN Rubric Specification. It is a record of research-quality assurance only.

---

**Review Status:**
Draft Review

**Reviewed Document:**
Project_Evaluation_Rubric_Research.md

**Reviewer:**
Independent AI Peer Review
