# Project Evaluation Rubric Research

### A Literature Review of Existing Evaluation Frameworks for Software, AI, Hardware, and Interactive-Media Capstone and Competition Projects

**Prepared as foundational research for the QOYN Rubric Specification (QRS).**
**Status: Research only. No rubric, weighting, or scoring scheme is proposed in this document.**

---

## 0. Purpose and Scope

This document is a literature review of **existing, published, real-world evaluation frameworks** used to judge software and technology projects across nine categories:

1. Web Applications
2. Mobile Applications
3. AI / Machine Learning Projects
4. Data Science Projects
5. Desktop Applications
6. IoT Projects
7. Robotics Projects
8. Cybersecurity Projects
9. Game Development Projects

For each category, the review investigates six recurring source classes: university capstone/thesis rubrics, IEEE competition judging criteria, ACM curricular recommendations, ABET accreditation student outcomes, ISO/IEC quality standards, and industrial (commercial/community) evaluation practices.

This document does **not** propose a new rubric, does not combine or reweight criteria from different sources, and does not make any design decision for QOYN. Its sole purpose is to catalog what already exists, explain why each framework's criteria matter, characterize each criterion as objective or subjective, and assess — descriptively, not prescriptively — whether a criterion is realistically automatable by an AI evaluator today.

## 0.1 Methodology and Research Integrity Notes

Research was conducted using live web search and document retrieval (WebSearch/WebFetch) against primary sources wherever possible: official ABET, ISO, ACM, and IEEE documents; university-hosted syllabi and rubric PDFs; and named competition rulebooks. Three parallel research passes were conducted — (A) Web/Mobile/Desktop Applications, (B) AI/ML and Data Science, (C) IoT/Robotics/Cybersecurity/Game Development — and their findings are consolidated and cross-checked below.

Several important limitations apply throughout and are preserved rather than smoothed over:

- **Many university-hosted rubric PDFs were located and confirmed to be real, named, currently-hosted documents, but could not be text-extracted** because they were scanned or non-standard binary PDFs that fetch tools could not decode (e.g., Rose-Hulman CSSE120, UHCL SWEN, WPI RBE, MSU Data Science Capstone Guidelines, TAMU CSCE 482 rubric, several IEEE/DARPA rulebooks). In these cases, only the confirmed title/existence is reported, not fabricated criteria.
- **Several sources were confirmed only via search-engine result snippets**, because the source page returned an HTTP error (403/418/521) on direct fetch. These are explicitly labeled "snippet-derived, not independently confirmed by full-document read" and should be weighted with lower confidence than fully-fetched sources.
- **Numeric-weighted, publicly downloadable university capstone rubrics are rare.** In every one of the nine categories, most named universities confirmed to run a capstone program do **not** publish a detailed, point-weighted grading rubric openly online; such instruments typically live inside access-controlled learning-management systems. Public rubric detail is disproportionately available from competitions, professional societies, and industry certification programs rather than from universities directly. This asymmetry is itself a finding, reported throughout and in Section 14.
- **Standard numbers and outcome text were checked against primary or authoritative secondary sources before inclusion.** Where a number or quote could not be verified, this is stated explicitly rather than guessed.
- No criteria, organizations, or citations were invented. Category gaps (e.g., "no IEEE competition judges desktop applications as such") are reported as genuine negative findings.

---

## 1. Cross-Cutting Foundational Frameworks

Three frameworks recur across nearly every project type investigated and are documented once here, then referenced by name from each project-type section to avoid repetition.

### 1.1 ABET Student Outcomes

ABET accredits programs, not individual projects, through two relevant commissions, each defining its own Criterion 3 "Student Outcomes." A capstone/final-year project is typically the primary evidence artifact a program uses to demonstrate that its graduates have achieved these outcomes.

**ABET Computing Accreditation Commission (CAC)** — *Criteria for Accrediting Computing Programs, 2025–2026* (source: abet.org, `2025-2026_CAC_Criteria.pdf`) defines **five core Student Outcomes**, applicable to Computer Science, Information Technology, Information Systems, and (with one added program-specific outcome each) Cybersecurity and Data Science programs:

1. Analyze a complex computing problem and apply principles of computing and other relevant disciplines to identify solutions.
2. Design, implement, and evaluate a computing-based solution to meet a given set of computing requirements in the context of the program's discipline.
3. Communicate effectively in a variety of professional contexts.
4. Recognize professional responsibilities and make informed judgments in computing practice based on legal and ethical principles.
5. Function effectively as a member or leader of a team engaged in activities appropriate to the program's discipline.

**ABET Engineering Accreditation Commission (EAC)** — *Criteria for Accrediting Engineering Programs, 2025–2026* (covers Software Engineering, Computer Engineering, Robotics/Mechatronics-type programs housed in engineering colleges) defines **seven Student Outcomes** — this is the classic "Outcomes 1–7" framing:

1. An ability to identify, formulate, and solve complex engineering problems by applying principles of engineering, science, and mathematics.
2. An ability to apply engineering design to produce solutions that meet specified needs, considering public health, safety, and welfare, as well as global, cultural, social, environmental, and economic factors.
3. An ability to communicate effectively with a range of audiences.
4. An ability to recognize ethical and professional responsibilities in engineering situations and make informed judgments, considering the impact of engineering solutions in global, economic, environmental, and societal contexts.
5. An ability to function effectively on a team whose members together provide leadership, create a collaborative and inclusive environment, establish goals, plan tasks, and meet objectives.
6. An ability to develop and conduct appropriate experimentation, analyze and interpret data, and use engineering judgment to draw conclusions.
7. An ability to acquire and apply new knowledge as needed, using appropriate learning strategies.

**Important clarification uncovered during research:** the "5 outcomes" (CAC) and "7 outcomes" (EAC) frameworks are frequently conflated in secondary sources. They are two distinct, currently-active ABET criteria sets that apply depending on which commission accredits the program. A project titled identically (e.g., "IoT Capstone") could be assessed under either set depending on whether it is housed in a computing department or an engineering department.

**Program-specific additions found:**
- **Cybersecurity:** ABET approved dedicated undergraduate Cybersecurity program criteria (applicable to programs titled cybersecurity, cyber operations, computer security, information assurance, information security, or computer forensics), adding the outcome: *"an ability to apply security principles and practices to maintain operations in the presence of risks and threats."* It also requires ≥30 semester credit hours of up-to-date cybersecurity content covering confidentiality, integrity, availability, risk, adversarial thinking, and systems thinking as crosscutting concepts, and was developed in explicit collaboration with CSEC2017, the Cyber Education Project, IEEE, and CSAB.
- **Data Science:** ABET/CSAB approved Data Science program criteria (first reading approved 2021; further amendments underwent a 180-day public comment period through mid-2025; the criteria are set to first apply in the **2026–27 accreditation cycle**). Stated requirements include applied statistics/mathematics (inference, modeling, linear algebra, probability, optimization), computing (data structures, algorithms), advanced data-science depth coursework, and coverage of at least one application domain. Because this track is new, there is not yet a mature body of completed Data-Science-specific ABET reviews to draw further rubric detail from.
- **IoT, Robotics, Game Development:** No dedicated ABET program criteria were found for these as standalone disciplines. Capstones in these areas are assessed under the general CAC or EAC outcomes above, depending on the housing department. Game-design programs in particular are frequently housed in art/design colleges and are often not ABET-accredited at all.

**Objectivity and AI-evaluability (general, applies across all outcomes):** ABET outcome statements are written at a high level of abstraction; ABET does not itself publish a scoring rubric; it requires each program to define its own measurable performance indicators underneath each outcome. This is precisely why so few public, numeric, outcome-derived project rubrics exist — they are locally instantiated and rarely published externally. Communication (outcome 3) and some data/experimentation elements (EAC outcome 6) are the most amenable to partial automated assessment; ethics/professional-judgment (outcome 4) and teamwork/leadership (outcome 5) are the least.

### 1.2 ACM / IEEE-CS Curricular Guidelines

These joint task-force documents define **what should be taught**, not how a project should be scored — an important distinction, since they are sometimes miscited as assessment instruments. None of the documents below contain an itemized project-scoring rubric; all describe knowledge areas, competencies, or structural characteristics of a good capstone experience.

| Document | Scope | Key finding relevant to project evaluation |
|---|---|---|
| **SE2014** — Software Engineering 2014 Curriculum Guidelines (ACM/IEEE-CS) | Software Engineering | Recommends capstone characteristics: spans a full academic year, completed as a group, produces working software as the end deliverable, and — where possible — has a real client other than the academic supervisor ("End-User Awareness" outcome). This is the structural template many university rubrics (web/mobile/desktop) implicitly follow. |
| **CS2013 / CS2023** — Computer Science Curricula (ACM/IEEE-CS/AAAI) | Computer Science | CS2013 organizes CS around 18 Knowledge Areas; CS2023 (released June 2024) expanded **Artificial Intelligence** to a full core Knowledge Area (up from zero Tier-1 hours in CS2013) and introduced a competency-based framework alongside the traditional knowledge-area model. Defines what "AI competency" a program should teach, not how a project demonstrating it should be scored. |
| **CE2016** — Computer Engineering Curricula (ACM/IEEE-CS) | Computer Engineering | Updates CE2004; adds mathematics knowledge areas; organizes core vs. supplementary knowledge units. No distinctly named "Robotics" knowledge area was confirmed; embedded systems and digital logic are the closest analogs. |
| **IT2017** — Information Technology Curricula (ACM/IEEE-CS) | Information Technology | Defines 19 competency domains; **Internet of Things (ITS-IoT)** is explicitly a "supplemental" (not "essential") domain at roughly 4% of curricular weight — evidence that IoT is a recognized but still auxiliary area rather than its own standalone accredited discipline. |
| **CSEC2017** — Cybersecurity Curricula 2017 (joint ACM/IEEE-CS/AIS SIGSEC/IFIP WG 11.8 Task Force) | Cybersecurity | Defines cybersecurity as a "computing-based discipline involving technology, people, information, and processes to enable assured operations," organized into eight knowledge areas. Directly referenced by ABET's dedicated Cybersecurity program criteria (Section 1.1) as its intellectual basis. |
| **ACM Data Science Task Force Report (2021)** — *Computing Competencies for Undergraduate Data Science Curricula* | Data Science | Frames data science as interdisciplinary among computer science, mathematics/statistics, and applied domains; defines a body of knowledge and curricular recommendations. Not a scored rubric. |
| **ACM SIGGRAPH Education Committee — Curriculum resources / "Digital Art Curriculum Framework"** | Computer Graphics / Digital Art | The most game-adjacent ACM curricular body found; framed around graphics/digital-art pipelines, not game design or production process. No ACM/IEEE joint curricular guideline analogous to CSEC2017/IT2017/CE2016 was found specifically for **game development** as its own discipline — a notable absence discussed further in Section 10. |

**ACM competition- and reproducibility-related standards** (distinct from curricular guidelines, and directly usable as evaluation frameworks):

- **ACM SIGKDD KDD Research Track vs. Applied Data Science (ADS) Track criteria** — both tracks nominally judge on the same eight named criteria (Technical merit, Originality, Potential impact, Quality of execution, Quality of presentation, Related work, Reproducibility of results, Ethics), but interpret them differently: the Research Track requires scientific/algorithmic novelty, while the ADS Track explicitly allows novelty to lie in "application domain, engineering design, usability approach, or business use case" and requires quantified post-launch deployment metrics. This is a directly observable within-ACM fork of an identically-named rubric into two operational meanings.
- **ACM Artifact Review and Badging Policy** (used across many ACM conferences, e.g., SIGMM, SIGIR) — defines tiered badges: *Artifact Available* (publicly archived), *Artifact Functional* (documented, complete, exercisable), *Artifact Reproduced* (independent execution supports the paper's central claims), plus *Artifact Replicated* and *Artifact Reusable*. Directly targets the reproducibility concerns of AI/ML and data science work.

### 1.3 ISO/IEC 25010 (SQuaRE) and the Broader ISO/IEC Quality Family

**ISO/IEC 25010 — Systems and software Quality Requirements and Evaluation (SQuaRE)** is the base software-product-quality model referenced, directly or by adaptation, across nearly every project type in this review.

- **2011 edition — 8 product-quality characteristics:** Functional Suitability, Performance Efficiency, Compatibility, Usability, Reliability, Security, Maintainability, Portability.
- **2023 revision — 9 product-quality characteristics** (two renamed, one added): Functional Suitability, Performance Efficiency, Compatibility, **Interaction Capability** (renamed from Usability), Reliability, Security, Maintainability, **Flexibility** (renamed from Portability), and **Safety** (newly added).
- **Quality-in-Use model (5 characteristics, both editions):** Effectiveness, Efficiency, Satisfaction (sub-characteristics: usefulness, trust, pleasure, comfort), Freedom from Risk (economic, health/safety, environmental), Context Coverage.
- A **second edition draft** was reported to be completing a public-comment cycle (voting closed March 2026), expanding to three product-quality models and adding **environmental sustainability** as a first-class quality concern, aligned with the restructured SQuaRE 25010/25019/25011 stack.

25010 is a **taxonomy, not a test suite** — whether a characteristic is objectively measurable or AI-evaluable depends entirely on what concrete metric an evaluator chooses to operationalize it with (e.g., Functional Suitability via automated test-pass-rate is highly objective/automatable; Satisfaction via user interview is not).

**Standards that specialize 25010 or its sibling data-quality model for specific domains**, each discussed in the relevant project-type section below:

| Standard | Domain | Section |
|---|---|---|
| ISO/IEC 25012:2008 | General software data quality (15 characteristics) | §6 (Data Science) |
| ISO/IEC 5259 (Parts 1–5, 2024–2025) | Data quality for analytics and ML | §6 (Data Science) |
| ISO/IEC 25059:2023 | AI systems quality model | §5 (AI/ML) |
| ISO/IEC TR 24028:2020 | Trustworthiness in AI (reliability, robustness, safety, security, privacy, transparency, fairness, accountability) | §5 (AI/ML) |
| ISO/IEC 23053:2022 | Framework/vocabulary for AI systems using ML | §5 (AI/ML) |
| ISO/IEC 23894:2023 | AI risk management guidance | §5 (AI/ML) |
| ISO/IEC 42001:2023 | AI management system (organizational governance, not artifact quality) | §5 (AI/ML) |
| ISO/IEC 30141:2024 | IoT reference architecture | §7 (IoT) |
| ISO 8373:2021, ISO 10218-1/-2, ISO 13482:2014 | Robotics vocabulary and physical safety | §8 (Robotics) |
| ISO/IEC 27001:2022, 27002:2022 | Information security management systems | §9 (Cybersecurity) |
| ISO/IEC 15408 (Common Criteria) | IT security evaluation (explicitly named "Evaluation Criteria for IT Security") | §9 (Cybersecurity) |

An important structural distinction surfaced repeatedly in the AI/ML research and generalizes across the whole ISO family: standards operate at **different levels that are easily conflated** — some evaluate the **artifact** (25059, 24028, 10218), some evaluate a **management process** (42001, 23894, 27001), and some are purely **vocabulary/architecture** frameworks with no evaluative content of their own (23053, 8373, 30141). A rubric that borrows from these standards must be explicit about which level it targets.

### 1.4 A Recurring Structural Pattern

Across nearly every fully-detailed rubric found in this research — regardless of project type, country, or judging body — a similar **three-part evaluation logic** recurs:

1. **Technical / functional performance** — does the artifact work, and how well (metrics, benchmarks, task completion).
2. **Documentation / design / process rigor** — is the engineering process, design rationale, or methodology sound and traceable.
3. **Communication / presentation** — can the team explain what they built and why, in a report, poster, video, or live demo/interview.

This pattern is documented independently in CMU's Data Science Capstone (report + presentation + technical process), the IEEE Signal Processing Cup (metric + report + presentation), RoboCupJunior (Gameplay + Technical Documentation Paper + Poster/Interview), the IEEE IoT PhD Thesis Competition (Impact % + Quality of Presentation %), and an educational CTF grading rubric (Challenge Solved % + Creativity % + Presentation %). Its recurrence across independently-developed frameworks in unrelated domains is treated in this review as strong evidence of a genuinely convergent, cross-institutional consensus about what "evaluating a substantial technical project" means — not an artifact of citation or copying between the sources.

---

## 2. Web Applications

### 2.1 University Capstone Rubrics

| Institution | Source | Criteria found | Objective/Subjective | AI-evaluable? |
|---|---|---|---|---|
| Rose-Hulman Institute of Technology (CSSE 120 Capstone Team Project) | `rose-hulman.edu/.../CapstoneTeamProject-202020.pdf` | Confirmed to exist as a named "Grading Rubric and How-To" document; content could not be extracted (binary PDF) | Unknown | N/A |
| University of Houston–Clear Lake (SWEN Capstone) | `sceweb.uhcl.edu/helm/RUBRIC-UHCL/...pdf` | Confirmed real, named document; content not extractable | Unknown | N/A |
| University of Sussex, School of Engineering and Informatics | `sussex.ac.uk/ei/.../reportmarkingcriteria` (fully read) | Complexity of the project; quality/detail of report relative to problem; professional issues and ethical considerations; presentation and structure; grade-band descriptors 0–100% explicitly stated as **unequally weighted** | Subjective — qualitative grade-band descriptors (e.g., "outstanding," "faultless") rather than measurable thresholds | Partially — report structure/coverage is text-analyzable; "complexity" and ethical judgment need human expertise |
| Texas A&M University, Interface Ecology Lab (CSCE 482) | `ecologylab.net/courses/capstone/` | Emphasis on problem formation, iterative human-centered design, "sophisticated and reliable integrated systems of software and hardware" (includes web work); dedicated rubric PDF exists but not extractable | Mixed | Low for "creative expression"/"human needs" framing |

**Gap noted:** Several other capstone rubric PDFs surfaced in search (Washington & Lee, USNA, U. Arkansas, U. Cincinnati, Westmont) are generic multi-discipline engineering capstone rubrics, not web-application-specific, and are not reported here to avoid overstating relevance.

### 2.2 IEEE Competitions

**No IEEE-affiliated competition with published judging criteria specifically for web-application projects was found.** IEEE's major student design competitions (IEEE CASS, IEEE AP-S, IEEE ComSoc, IEEEXtreme) are oriented toward circuits/systems, antenna/RF engineering, communications research, or competitive algorithm-solving — not web-application deliverables. This is reported as a genuine, notable gap.

### 2.3 ACM Recommendations

SE2014's capstone-characteristics guidance (Section 1.2) is the operative ACM reference — team-based, year-long, client-facing, working-software deliverable. CS2013 defines relevant knowledge areas (Software Development Fundamentals, Systems Fundamentals) but contains no assessment-criteria content.

### 2.4 ABET Student Outcomes

General CAC outcomes 1–5 or EAC outcomes 1–7 (Section 1.1) apply depending on program housing; no web-specific ABET criteria exist.

### 2.5 ISO/IEC Quality Characteristics

ISO/IEC 25010 (Section 1.3) applies directly: Compatibility and Interaction Capability map onto cross-browser testing and accessibility; Security maps onto OWASP-style web concerns; Performance Efficiency maps onto page-load/Core Web Vitals-style metrics.

### 2.6 Industrial Practices

| Practice | Source | Criteria | Objective/Subjective | AI-evaluable? |
|---|---|---|---|---|
| W3C Markup/CSS Validation | `validator.w3.org`, `jigsaw.w3.org/css-validator` | HTML/CSS conformance to formal W3C specifications, precise error locations | Fully objective | Yes — already a fully automated tool |
| WCAG 2.2 (Web Content Accessibility Guidelines) | `w3.org/TR/WCAG22/` | 4 principles (Perceivable, Operable, Understandable, Robust), 13 guidelines, 86 success criteria across 3 conformance levels (A/AA/AAA) | Mixed — contrast ratios and alt-text presence are objective; "meaningful sequence," cognitive load are judgment-based | Partially — automated scanners (axe, Lighthouse, WAVE) cover much of A/AA; AAA and contextual criteria need human/AI-assisted judgment |
| Nielsen's 10 Usability Heuristics | Nielsen Norman Group (industry-standard, cross-verified via multiple sources) | Visibility of system status, match with real world, user control, consistency, error prevention, recognition over recall, flexibility, minimalist design, error recovery, help/documentation | Subjective — expert-judgment inspection method | Partially — LLMs with vision/DOM access can flag obvious violations; nuanced judgment is an active research area |
| Google Engineering Practices (code review) | `google.github.io/eng-practices` | Design, functionality, complexity, tests, naming, comments, style, consistency, documentation; core standard: "does this CL improve overall code health" | Mixed — tests/style are lintable/objective; "design"/"complexity" judgment is subjective | Partially — static analysis/linting/coverage automatable; holistic code-health judgment harder |

### 2.7 Similarities and Differences (Web Applications)

Sussex's UK-style percentage/grade-band rubric and the US institutions' (Rose-Hulman, UHCL, TAMU) more itemized/document-based rubrics both converge on the same underlying dimensions (complexity/functionality, documentation, professionalism/ethics, presentation) despite different national grading conventions — plausibly reflecting shared ABET/QAA-style accreditation logic rather than direct imitation. Industrial web standards (W3C, WCAG) are markedly more objective and automatable than any academic rubric found for this category, a pattern that recurs across every project type in this review (see Section 11).

---

## 3. Mobile Applications

### 3.1 University Capstone/Course Rubrics

| Institution | Source | Criteria found | Objective/Subjective | AI-evaluable? |
|---|---|---|---|---|
| Northeastern University, Mobile App Development course (Prof. S. Intille) | `ccs.neu.edu/home/intille/teaching/MAD14F/AssignmentFinalProject.htm` (fully read) | Letter-grade descriptors: **A** = "striking/unexpected... mastery... skillful use of concepts... exceptional imagination, elegance, originality, creativity, effort"; substantive requirement that apps be "creative, well-designed, addictive, useful, robust," with clean design, no crashes, use of a unique smartphone capability | Mostly subjective/holistic; no itemized point allocation | Partially — crash-freedom/smoothness testable via profiling; "elegance"/"addictive"/"originality" are subjective aesthetic/experiential judgments |
| University of Sydney, Mobile Computing course (COMP4216/5216) *— lower-confidence, secondary source* | Course Hero–hosted student document (not an official university page) | Reported: Novelty/Problem, Creativity/Solution, Challenge, Effort (overall); content/flow/delivery (presentations); working app, feature demonstration, distribution-readiness (live demo); coding effort, documentation, installation success (code review) | Mixed — "working app"/"installation success" objective; "novelty"/"creativity"/"effort" subjective | Partially, and only if authenticity is confirmed — flagged as unverified pending a primary source |
| "Evaluation Rubric for Mobile Applications" (Harry Walker, rev. 2012), hosted by Special Education Technology Center | `specialedtechcenter.org/setc/docs/Evaluation_Rubric_for_Mobile_Applications.pdf` (fully read) | **Important caveat: evaluates apps as classroom teaching tools, not student-built capstone projects.** 7 domains, 4-point scale: Curriculum Connection, Authenticity, Feedback, Differentiation, User Friendliness, Motivation, Student Performance | Mostly subjective (educator judgment) | Largely no — "motivation"/"student performance improvement" require classroom observation data not inferable from the app binary |

### 3.2 IEEE Competitions

| Competition | Criteria | Relevance to mobile apps | AI-evaluable? |
|---|---|---|---|
| IEEE AP-S Student Design Contest | Creativity/justification of design; capability to perform intended function; quality of experimental results; educational clarity of instructions (equally weighted) | Low/indirect — an antenna/hardware design contest; software is a supporting tool only | "Capability to perform function" objective; "creativity/justification" subjective |
| IEEE CASS Student Design Competition (2026) | Technical Quality, Creativity, Relevance to Real-Life Problems, Accessibility and Engagement; two-phase judging (live demo, then remote report/video) | Scope statement emphasizes "circuits and systems" (hardware focus); does not explicitly exclude pure mobile-software entries | "Technical Quality" partially automatable if code/schematics inspectable; "Creativity"/"Engagement" subjective |
| IEEE ComSoc Student Competition | Confirmed judged by an international committee of ComSoc Technical Committee representatives; detailed weighted-criteria list could not be retrieved (thin/truncated result) | Indirect | Cannot assess — criteria not retrieved |
| IEEEXtreme (24-hour global programming competition) | Purely objective: number of algorithmic problems solved (easy/medium/hard/hardest), tie-broken by time, scored against automated test cases | Competitive programming, not app-building, but IEEE's most concrete fully-automated software-adjacent model | Yes, fully — already 100% machine-graded |

**Gap noted:** No IEEE competition was found that judges "mobile applications" as a deliverable the way a hackathon or capstone would (UX, functionality, market fit). Generic (non-IEEE) hackathon judging criteria commonly cited in industry (Innovation, Design & Implementation, Presentation, Future Potential/scalability) exist but are explicitly **not** IEEE-affiliated and are reported separately as general industry practice.

### 3.3–3.5 ACM / ABET / ISO

No mobile-specific ACM assessment document exists (SE2014/CS2013 apply generally, Section 1.2). No mobile-specific ABET criteria exist (general CAC/EAC outcomes apply, Section 1.1). ISO/IEC 25010 (Section 1.3) maps closely onto the industrial practices below: Performance Efficiency and Reliability map onto startup-time/frame-rate/crash-freedom tests; Security maps onto permission/data-handling tests; Portability/Flexibility maps onto device/OS-version compatibility.

### 3.6 Industrial Practices

| Practice | Source | Criteria (representative, not exhaustive) | Objective/Subjective | AI-evaluable? |
|---|---|---|---|---|
| Apple App Store Review Guidelines | `developer.apple.com/app-store/review/guidelines/` (fully read) | Five sections: **Safety** (content moderation, data security, harm prevention); **Performance** (app completeness, no placeholders, accurate metadata, hardware compatibility, public-API-only sandboxing); **Business** (in-app purchase/subscription rules); **Design** (no copycats, minimum functionality beyond a repackaged website, anti-spam); **Legal** (detailed privacy sub-rules, IP, gambling) | Mixed but skews objective/checklist-like — many sub-rules are binary compliance checks; Safety/Design content-judgment items require human review | Largely yes/partially — Performance, Business, and Legal sub-rules are static-analysis/document-checkable; Safety/Design content judgment (offensiveness, copycat similarity) is nuanced and Apple itself still uses human reviewers for it |
| Google Android "Core App Quality Guidelines" | `developer.android.com/docs/quality-guidelines/core-app-quality` (fully read) | Named, numerically-thresholded tests across User Experience, Functionality, Performance and Stability, Privacy and Security — e.g., T-Touch_Target_Size (≥48dp), T-Visual_Contrast (3:1/4.5:1 ratios), T-App_Startup_Time (<2s), T-Rendering_Performance (≥60fps), T-Minimize_Permissions, T-Network_Security_Traffic (SSL) | **Overwhelmingly objective** — nearly every test has a measurable pass/fail threshold | **Yes, to a high degree** — this is the most quantitatively precise, largely machine-testable rubric found in the entire research task (frame-rate profilers, contrast checkers, static analysis for permissions/crypto/network security, automated UI tests) |

### 3.7 Similarities and Differences (Mobile Applications)

Academic mobile rubrics (Northeastern, Sydney) remain holistic/creativity-driven, echoing web/desktop academic patterns, while the two dominant app-store gatekeepers (Apple, Google) publish dramatically more granular, numerically-thresholded criteria than any academic or IEEE source found for any of the three application categories (web, mobile, desktop). This is plausibly because centralized app-store gatekeepers have both the commercial incentive and the technical capability to run automated pre-submission tests at scale, whereas academic grading and the open web (W3C validators are voluntary) lack an equivalent enforcement chokepoint.

---

## 4. Desktop Applications

### 4.1 University Capstone Rubrics

Desktop applications were the thinnest academic category found across the entire research task — most current "capstone rubric" search results default to web or mobile framing, and few universities name "desktop application" as a distinct evaluated category.

| Institution | Source | Finding |
|---|---|---|
| Purdue University, CS 40700 Senior Capstone | `cs.purdue.edu/stories/senior-capstone-software-engineering-2022.html` | News article, not a syllabus/rubric; confirms qualitative recognition based on "well-communicating team" and "technically skilled students," but **no itemized scoring rubric could be found or confirmed** |
| Texas A&M University, CSCE 482 (see §2.1) | `ecologylab.net/courses/capstone/` | Course explicitly covers "reliable integrated systems of software and hardware," including desktop-class systems; rubric PDF exists but not text-extractable |
| Carnegie Mellon University, Eberly Center rubric guidance | `cmu.edu/teaching/assessment/assesslearning/rubrics.html` | General (not software-specific) pedagogical guidance: engineering design capstones assessed on **Research and Design, Communication, and Team Work** — meta-guidance on building rubrics, not a specific desktop-app instrument |

**Gap noted, and treated as a finding in itself:** no university was found that publishes a rubric explicitly and specifically labeled for desktop-application evaluation as distinct from general software-project rubrics, despite targeted searches including technology-specific terms (WPF, Swing, .NET). This likely reflects that desktop GUI development has become a smaller slice of capstone curricula relative to web and mobile as job markets and industry partnerships have shifted.

### 4.2 IEEE Competitions

**No IEEE competition judging criteria specifically for desktop-application software was found**, mirroring the web-application gap. IEEE's competitive apparatus (CASS, AP-S, ComSoc, IEEEXtreme, Region 10 Innovate) is oriented toward hardware/RF/telecom engineering or algorithmic competition, not general-purpose desktop software judging.

### 4.3–4.5 ACM / ABET / ISO

Same SE2014/CS2013 (Section 1.2) and general CAC/EAC outcomes (Section 1.1) apply; no desktop-specific ACM or ABET guidance exists. ISO/IEC 25010 (Section 1.3) applies with Maintainability and Reliability mapping most directly onto the Microsoft certification criteria below.

### 4.6 Industrial Practices

| Practice | Source | Criteria | Objective/Subjective | AI-evaluable? |
|---|---|---|---|---|
| Microsoft Windows Desktop App Certification Requirements (Win32) | `learn.microsoft.com/.../certification-requirements-for-windows-desktop-apps` | Security (least-privilege/UAC compliance); Performance and Stability (must not crash/hang); Malware-clean certification within 12 months; Technical requirements (no legacy compatibility shims, DPI-awareness via manifest, no VB6 runtime dependency, no AppInit_DLLs hooking) | Mostly objective/checklist — binary technical compliance checks | Yes — nearly all items are static-analysis-detectable (manifest inspection, API-usage scanning, crash-log analysis), a strong automation candidate similar to Google's Core App Quality tests |

This is the direct desktop-application analogue to Apple's/Google's mobile store guidelines, filling much of the "desktop industrial practice" gap left by academia — a real, currently-maintained certification standard.

### 4.7 Similarities and Differences (Desktop Applications)

Desktop industrial criteria (Microsoft) skew toward system-level technical compliance (manifests, DPI-awareness, registry hygiene) rather than UX/content judgment, in contrast to Apple's guidelines, which devote entire sections to content and experience judgment. A plausible explanation: desktop certification predates and was designed around OS-compatibility problems accumulated over decades, whereas app stores were designed from inception around curating a consumer marketplace, building UX/content curation in from the start.

---

## 5. AI / Machine Learning Projects

### 5.1 University Capstone/Thesis Rubrics

| Institution | Source | Criteria found | Objective/Subjective | AI-evaluable? |
|---|---|---|---|---|
| Carnegie Mellon University, Data Science Capstone (11-632), Metro College of Data Science | `mcds-cmu.github.io/11632/f23/syllabus/` (fully read) | Weighted: Standups (5%), Check-ins (5%), Standups Peer Review (5%), Midterm Check-in (10%), Draft Report (10%, "content-complete"), **Final Report (25%, "graded as if submitted to a peer-reviewed workshop")**, Final Presentation (30%), Team/Inner-team Peer Reviews (10% combined); separate "Technical Process" assessment via repo commit cadence, issue tracking, code quality | Peer-review-style report/presentation grading is subjective; commit cadence/repo hygiene is objective/countable | Commit cadence, repo structure, required-section presence — yes; "publishable quality" / substantive incorporation of feedback — no |
| Rutgers University, Data Science Capstone (01:198:310 / CS Capstone) | `cs.rutgers.edu` / `ds.sas.rutgers.edu` course pages | Three named criteria judged by an industry/faculty panel: **Feasibility, Usefulness, Novelty**; faculty pre-screen for feasibility | Feasibility partly objective (resource/timeline check); usefulness/novelty subjective | Feasibility — partially; usefulness/novelty — no, requires domain/market judgment |
| UC Berkeley School of Information, MIDS Capstone | `ischoolonline.berkeley.edu/data-science/curriculum/capstone`; `ischool.berkeley.edu/.../varianaward` | Project scoping/management, product ideation, data acquisition/analysis, ML/AI application, communication/storytelling, teamwork, influence/leadership, design thinking (Hal R. Varian Award for best projects) | ML performance metrics partly objective; storytelling/leadership/ideation subjective | Metrics — yes; "leadership"/"storytelling"/"ideation" — no |

**Gap noted:** No publicly published, scored grading rubric was found for MIT or Stanford CS229/CS230 project evaluation; Stanford's CS230 project page states only aspirational quality ("a very good project could be published"), not a scored instrument.

### 5.2 IEEE Competitions

| Competition | Criteria | Objective/Subjective | AI-evaluable? |
|---|---|---|---|
| IEEE Signal Processing Cup | Five equally-weighted criteria: innovation, "generalization" metric performance, "personalization" metric performance, report quality/clarity, presentation quality/clarity | Metrics objective; innovation/report/presentation subjective | Metrics — yes; innovation/communication — partially (LLM judge can flag boilerplate but not certify true novelty) |
| IEEE Region 10 (R10) Innovation Challenge *(page returned HTTP 403; snippet-derived)* | Clarity/scope/relevance of problem and solution; innovation/originality; feasibility; potential impact | Feasibility partly checkable; innovation/impact subjective | Partial for feasibility; no for innovation/impact |
| IEEE IoT Initiative PhD Thesis Competition *(HTTP 418 on fetch; snippet-derived, partial weights only)* | Originality/Innovation (20%), Impact (15%), Quality of Presentation (10%) — remaining 55% composition not confirmed | Subjective peer assessment underlying stated percentages | Partial |
| IEEE Industrial Electronics Society (IES) Inter Student Branch Chapter Competition | Innovation and Creativity, Technical Excellence, Practical Implementation, Presentation | Technical excellence partly verifiable; innovation/presentation subjective | Partial — methodological soundness checkable, "creativity" not |
| IEEE Computational Intelligence Society (CIS) — CEC (Congress on Evolutionary Computation) | Fully benchmark-based: fixed test-function suites (e.g., CEC'17's 30 functions), fixed compute budget, 21 independent runs, nonparametric statistical tests (Wilcoxon/Friedman) | **100% objective** | **Yes, fully** — already judged by automated benchmark scripts; the clearest fully-automatable example found in this entire research task |

### 5.3 ACM Recommendations

| Source | Criteria | Notes |
|---|---|---|
| ACM SIGKDD KDD 2025 Research Track | Technical merit, Originality, Potential impact, Quality of execution, Quality of presentation, Related work, Reproducibility of results, Ethics | Reproducibility partly automatable (does code run, do results replicate); originality/impact require literature-wide judgment |
| ACM SIGKDD KDD 2025 Applied Data Science (ADS) Track | Same 8 named criteria, reinterpreted for deployment/engineering rigor over research novelty; requires quantified post-launch performance | See Section 1.2 for the Research-vs-ADS contrast |
| ACM SIGKDD KDD Cup (various years) | Purely metric-driven, varies by year (AUC, mean average precision, weighted multi-target sums, leaderboard-based) | Fully objective/automated |
| ACM Artifact Review and Badging Policy | Available / Functional / Reproduced / Replicated / Reusable tiers | Availability/functionality largely objective; "Reproduced" (re-running supports claims) requires some judgment but is closer to objective than most AI/ML criteria found |
| ACM/IEEE-CS/AAAI CS2023 | Expanded AI to a full Tier-1 Knowledge Area; introduced competency-based framework | Curricular, not a project rubric |

### 5.4 ABET Student Outcomes

General CAC outcomes 1–5 (Section 1.1) apply to AI/ML capstones; no AI-specific ABET program criteria were found. Outcome 2 (design/implement/evaluate a computing solution) is the closest mapping to "does the model work"; outcomes 3–5 map onto communication, ethics, and teamwork as in every other computing discipline.

### 5.5 ISO/IEC Standards

| Standard | Scope | Objective/Subjective | AI-evaluable? |
|---|---|---|---|
| **ISO/IEC 25059:2023** — Quality model for AI systems | Adapts 25010's characteristics to AI-specific properties (probabilistic outcomes, learning behavior, data dependency); a second-edition draft (comment period closed March 2026) adds environmental sustainability and expands to three product-quality models | Sub-characteristics like performance efficiency measurable; "quality in use"/trust is survey-based/subjective | Partially — automatable sub-metrics exist; trust/quality-in-use needs human evaluators |
| **ISO/IEC TR 24028:2020** — Trustworthiness in AI | Catalogs reliability, robustness, safety, security, privacy, transparency, fairness, accountability across the AI lifecycle; explicitly advisory (Technical Report, not certifiable) | Robustness/security have measurable proxies; fairness/transparency/accountability are normative judgments | Robustness/security testing — yes (automatable red-teaming); fairness — partially (statistical metrics computable, "fair in context" is normative); accountability/transparency-of-process — no |
| **ISO/IEC 23053:2022** — Framework for AI systems using ML | Descriptive/terminological framework decomposing ML systems into functional blocks; amendment extends to Generative AI | N/A — vocabulary, not a scoring rubric | N/A |
| **ISO/IEC 23894:2023** — AI risk management guidance | Lifecycle risk framework (built on ISO 31000) for bias, drift, hallucination, opacity, adversarial vulnerability | Risk identification partly checklist-like; severity/mitigation prioritization organizational | Partially — hazard-category flagging possible; residual-risk acceptance is a governance decision |
| **ISO/IEC 42001:2023** — AI Management System (AIMS) | First AI-specific management-system standard (PDCA structure); certifies organizational governance process, not any specific model | Organizational/process, audited | No — inherently a human-auditor process |

### 5.6 Industrial Practices

| Practice | Source | Criteria | Objective/Subjective | AI-evaluable? |
|---|---|---|---|---|
| Google "Rules of Machine Learning" (Zinkevich) | `martin.zinkevich.org/rules_of_ml/` | 37 engineering-pragmatism rules (e.g., "don't be afraid to launch without ML," "make metrics design a priority," "keep the first model simple") | Mostly subjective process judgment; some rules binary/checkable | Partially — infrastructure/metrics-logging presence checkable; "was complexity justified" is judgment |
| Google PAIR — People + AI Guidebook | `pair.withgoogle.com` | Six chapters: user-needs/AI-appropriateness, data collection/evaluation, mental models, explainability/trust, feedback/control design, error handling | Almost entirely subjective/UX-judgment (qualitative worksheets) | No — human-centered design judgment |
| Model Cards for Model Reporting (Mitchell et al., 2019) | arXiv:1810.03993 | Model Details, Intended Use, Factors, Metrics (FPR/FNR/FDR, AUC/KL-divergence), Evaluation/Training Data, Quantitative (disaggregated subgroup) Analyses, Ethical Considerations, Caveats | Metrics fully objective; ethical considerations/caveats subjective | Metrics computation — yes; disaggregated subgroup metrics — yes if labels exist; ethical-narrative completeness — no |
| Datasheets for Datasets (Gebru et al., 2018) | arXiv:1803.09010 | 57 questions across 7 categories: Motivation, Composition, Collection, Preprocessing, Uses, Distribution, Maintenance | Mostly factual/checklist — closer to objective than most criteria in this review | Partially — structural completeness (fields filled in) checkable; truthfulness of answers requires independent investigation |
| NeurIPS Paper Checklist | `neurips.cc/public/guides/PaperChecklist` (fully read) | 16 categories: Claims, Limitations, Theory/Proofs, Reproducibility, Open Access to Data/Code, Experimental Setting, Statistical Significance, Compute Resources, Code of Ethics, Broader Impacts, Safeguards, Licenses, Assets, Human Subjects, IRB, LLM Usage Declaration; omission triggers desk rejection | Presence-of-item checking objective; narrative substance (e.g., "is the stated limitation the real one") subjective | Presence-checking — yes, trivially; substantive correctness — no |
| ML Reproducibility Checklist v2.0 (Pineau et al.) | `cs.mcgill.ca/~jpineau/ReproducibilityChecklist.pdf` *(fetch failed, partial confirmation only)* | Confirmed to require a link to source code; full itemized list not independently verified | Unknown beyond confirmed item | Unknown |
| Papers with Code — ML Code Completeness Checklist | `medium.com/paperswithcode/ml-code-completeness-checklist-e9127b168501` (fully read) | 5 items: dependencies documented, training script, evaluation script, pretrained weights, results table/plot with reproduction script. Empirically validated: 0-item repos had median 1.5 GitHub stars vs. 196.5 for 5-item repos across 884 NeurIPS 2019 repos (p<1e-4) | **Fully objective** — each item is a binary "does this exist" check | **Yes, fully** — the clearest fully-automatable checklist found in the entire research task |
| Kaggle competition judging/leaderboard methodology | Competition rules pages | Competition-defined metric (accuracy, log loss, RMSE, AUC-ROC); Public Leaderboard throughout, **Private Leaderboard** (held-out, never-seen subset) determines final placement, specifically to prevent leaderboard overfitting | Fully objective/automated | Yes, entirely — inherently a fully automated numeric process already |
| MLOps / production-readiness practices | Google Cloud MLOps documentation (synthesized) | Performance/accuracy on holdout, fairness/bias checks, data-quality gates, integration/load/stress testing, gated production-promotion approval | Metrics/load tests objective; business-alignment and residual-bias sign-off organizational | Metric computation/load testing — yes; business-alignment/bias-acceptability sign-off — no |

### 5.7 Similarities, Differences, and the "AI Evaluating AI" Question

A recurring **trichotomy** (quantitative metric + written report + presentation) appears nearly identically across CMU's capstone, the IEEE Signal Processing Cup, IEEE BigData Cup, and KDD's criteria list. Reproducibility/artifact-availability became a near-universal add-on across sources dated roughly 2018–2021 (NeurIPS checklist, ACM artifact badging, KDD's reproducibility criterion, Papers with Code checklist), reflecting a field-wide response to a perceived reproducibility crisis. Ethics/broader-impact statements are now standard in every source (NeurIPS, KDD, ISO 24028, ABET outcome 4) but are treated everywhere as a **narrative disclosure requirement**, never a scored numeric metric — nobody has operationalized "ethical soundness" the way accuracy has been operationalized.

The clearest contrast within this category is **IEEE CIS/CEC's 100%-automated benchmark judging** versus **IEEE Signal Processing Cup/R10 Innovate's hybrid objective+panel judging** — plausibly because CEC judges a narrowly-scoped, already-solved sub-problem (numerical optimization) where a fixed benchmark is fair, while the others judge open-ended real-world problems with no single ground truth, forcing reliance on human judges. KDD's identically-named but differently-interpreted Research-vs-ADS criteria (Section 1.2) further illustrates an unresolved tension between academic-novelty-driven and industry-impact-driven evaluation within the same governing body.

Across every AI/ML source, a consistent gradient emerged for AI-evaluability: **fully automatable today** (leaderboard/benchmark metrics, reproducibility/code-completeness checklists, data-quality measures, checklist-presence auditing); **partially automatable** (fairness/robustness statistical metrics computable but "acceptable unfairness" is normative; feasibility flagging but not full judgment; artifact "Reproduced" badging re-runnable but adjudication of partial mismatches needs a person); and **not realistically automatable** (novelty against the entire body of prior work, ethical-soundness narrative quality, teamwork/leadership, business-impact-in-context judgments, governance-process maturity audits).

---

## 6. Data Science Projects

### 6.1 University Capstone/Thesis Rubrics

| Institution | Source | Finding |
|---|---|---|
| Mississippi State University, Data Science Capstone Project Guidelines | `datascience.msstate.edu/.../MSU-UDSC-Capstone_Project_Guidelines_April_2023.pdf` | PDF confirmed to exist; text not extractable. Search-snippet only: emphasizes "problem-oriented solutions" and outcome-based faculty-advisor assessment |
| Carnegie Mellon University (11-632) | See §5.1 — same course serves both AI and Data Science framing |
| Rutgers University Data Science Capstone | See §5.1 — Feasibility / Usefulness / Novelty, panel-judged |
| UC Berkeley MIDS Capstone | See §5.1 |
| Georgia Tech, Online MS in Analytics, Applied Analytics Practicum (MGT-6748) | `pe.gatech.edu/degrees/analytics/curriculum`; student-review sources (OMSHub, OMSCentral) | **Notable negative/contrast case**: student-review sources report **no formal rubric with point allocations** — guidance is simply "communicate what you did." Evaluation runs through a "Contributor Evaluation Form" completed by the external practicum sponsor/manager, i.e., unstructured industry sign-off rather than an academic scored rubric |
| Wageningen University, MSc-thesis Assessment Rubric | `backend.wur.nl/.../Rubric-MSc-thesis-v4.0-2022-2023.pdf` *(located, not independently verified in full)* | Search-snippet content: research competence (30–60% depending on program), title/abstract clarity, introduction, literature review, analysis/discussion, conclusion, language, oral presentation — a general university-wide MSc thesis rubric, not DS-specific |
| University of Helsinki, Algorithmic Data Science MSc Thesis Instructions | `helsinki.fi/en/researchgroups/algorithmic-data-science/instructions-for-msc-thesis` | Located, flagged for deeper follow-up fetch; not analyzed in full this pass |
| University of Surrey, MSc Data Science Dissertation (COMM070) | `catalogue.surrey.ac.uk/2026-7/module/COMM070/XAY/XR` | Graded against "previously published assessment criteria" per module handbook; specific criteria text not retrieved this pass |

**Why the Georgia Tech contrast matters:** it demonstrates that not all reputable programs use formal weighted rubrics — some rely entirely on unwritten, sponsor-specific industry judgment, which is arguably harder to make objective or AI-auditable than even the most holistic academic rubric, since there is no written criteria to check against at all.

### 6.2 IEEE Competitions

| Competition | Criteria | Objective/Subjective | AI-evaluable? |
|---|---|---|---|
| IEEE BigData Cup | Two patterns found across editions: (a) 2026 agentic/ML-engineering track — **pass@1** primary metric, ties broken by **pass^3** then efficiency, results re-verified on a private test set; (b) other editions — weighted F1-score (justified as robust to class imbalance) + report evaluated on novelty/innovation, clarity, comprehensiveness; final ranking = 50% report + 50% leaderboard | Leaderboard metric fully objective; report quality subjective/judge-scored | Metric computation/pass@1/pass^3 — yes, fully (notably, the 2026 edition is explicitly designed to grade **AI agents'** own data-science work — AI evaluating AI); report novelty/comprehensiveness — partially |

### 6.3 ACM Recommendations

ACM Data Science Task Force Report (2021) — see Section 1.2; curricular, not a scored rubric. ACM SIGKDD's KDD Cup and Research/ADS Track criteria (Section 5.3) apply equally here, arguably more centrally, since KDD is explicitly a data-mining/data-science venue.

### 6.4 ABET Student Outcomes

See Section 1.1 — the ABET/CSAB Data Science program criteria (approved 2021, further amendments through mid-2025, first applying in the 2026–27 cycle) is the direct, dedicated answer for this category, but remains too new to have produced a mature body of completed accreditation reviews.

### 6.5 ISO/IEC Standards

| Standard | Scope | Objective/Subjective | AI-evaluable? |
|---|---|---|---|
| **ISO/IEC 5259 series (Parts 1–5, 2024–2025)** — Data quality for analytics and ML | Part 1: overview/terminology. Part 2: measurable data-quality characteristics model. Part 3: management requirements/guidelines. Part 4: process framework (supervised/unsupervised/semi-supervised/reinforcement learning, general analytics). Part 5: governance framework. Covers the full data lifecycle (acquisition, composition, preparation, labeling, evaluation, use) | Part 2 measures are quantifiable (completeness %, consistency checks); Parts 3/5 governance is process/organizational, audit-judged | Quantifiable measures — yes, highly automatable (what data-quality-check libraries like Great Expectations already do); governance-process maturity — no |
| **ISO/IEC 25012:2008** — Data Quality Model (SQuaRE family, predecessor to 5259) | 15 characteristics: inherent (accuracy, completeness, consistency, credibility, currentness) and system-dependent (accessibility, compliance, confidentiality, efficiency, precision, traceability, understandability, availability, portability, recoverability) | Most inherent characteristics measurable; credibility/understandability lean subjective | Most inherent characteristics — yes, via standard data-profiling; credibility (source trustworthiness) — no, requires provenance investigation |

### 6.6 Industrial Practices

| Practice | Source | Criteria | Objective/Subjective | AI-evaluable? |
|---|---|---|---|---|
| **CRISP-DM** (Cross-Industry Standard Process for Data Mining) | `datascience-pm.com/crisp-dm-2/` and corroborating tutorials | 6 cyclical phases: Business Understanding → Data Understanding → Data Preparation → Modeling → **Evaluation** → Deployment. The dedicated Evaluation phase has 3 tasks: (a) evaluate results against approved *business* success criteria, (b) review process completeness, (c) determine next steps | Technical metric thresholds objective; "meets business success criteria" and process-completeness review are organizational/subjective | Metric thresholds — yes; business-criteria satisfaction and process review — no, requires stakeholder context an AI evaluator typically lacks |

CRISP-DM is arguably the single most widely adopted industry-native "evaluation methodology" for data science projects — broader than any specific ML metric, and notable for explicitly separating *technical* model assessment from *business* evaluation, a distinction rarely made explicit in academic capstone rubrics. Kaggle, MLOps, Model Cards, Datasheets, and the NeurIPS/reproducibility checklists (Section 5.6) apply equally to data-heavy Data Science projects.

### 6.7 Similarities and Differences (Data Science)

The same Rutgers/CMU/Berkeley sources serve both AI/ML and Data Science framing almost interchangeably, suggesting the two categories are not sharply distinguished at the university level — the dividing line is more a matter of departmental naming than genuinely distinct evaluation philosophy. The Georgia Tech vs. CMU contrast (unstructured sponsor sign-off vs. exact percentage-weighted rubric) illustrates that program design — not subject matter — drives whether a rubric is formal: CMU's capstone is graded by the university for an academic degree (needs defensible, appealable criteria), while Georgia Tech's practicum outcome resembles an apprenticeship model where the "customer" is trusted to judge quality however they see fit.

---

## 7. IoT Projects

### 7.1 University Capstone Rubrics

| Institution | Source | Finding |
|---|---|---|
| US Naval Academy, Engineering Design I/II Capstone Guidance | `usna.edu/.../Project%20Guidance%20-%20Design%20AY16.pdf` | General engineering capstone (applicable to IoT-hardware projects): problem/customer-requirements understanding, engineering design methodology, prototype verification |
| UCLA Master of Engineering, IoT Capstone Projects (2023 cohort) | `meng.ucla.edu/2023-ucla-master-of-engineering-iot-capstone-projects/` | Program description (not a published rubric): functioning prototype, application of IoT coursework, industry-sponsor relevance |
| ASEE — "Using Rubrics for the Assessment of Senior Design Projects" | `peer.asee.org/using-rubrics-for-the-assessment-of-senior-design-projects.pdf` | Three-phase analytic rubric: proposal development, prototype development/verification, final reporting — explicitly designed to support ABET program-outcome assessment with consistency across graders |
| ASEE — "A Capstone Project: Designing an IoT Threat Modeling to Prevent Cyber Attacks" | `peer.asee.org/a-capstone-project-designing-an-iot-threat-modeling-to-prevent-cyber-attacks.pdf` | Understanding of physical board components, ability to apply attack techniques, data-flow-diagram creation, attack-pattern understanding, threat-model generation — reflects that IoT capstones increasingly require security analysis, not just connectivity |

**Gap noted:** No publicly downloadable, numerically-weighted IoT-specific capstone rubric from a named university was found; programs publish process descriptions, not grading instruments.

### 7.2 IEEE Competitions

| Competition | Criteria | Objective/Subjective | AI-evaluable? |
|---|---|---|---|
| IEEE Region 10 (R10) Robotics/Innovation Competition *("Robots for a Better World"; fetch blocked 403, snippet-derived)* | Video Presentation (clarity, technical accuracy); originality of R&D process; solution fit to objectives (poster round); live demonstration + judge Q&A | Video/poster technical accuracy semi-objective (fact-checkable); "originality" subjective | Partially — fact-checking technical claims possible; judging true originality against the state of the art is not |
| IEEE TEMS (Technology and Engineering Management Society) IoT & AI Challenge | `ieee-tems.org/iot-ai-challenge/` (fully read) | 7 dimensions: Participant Engagement, Skill Development, **Project Quality** (solution clarity, MVP functionality, feasibility, innovation), **Impact** (relevance, scalability), Stakeholder Engagement, Diversity & Inclusion, Operational Efficiency | Engagement counts/milestones objective; innovation/solution clarity/jury feedback subjective | Partially — objective counting dimensions and MVP functional testing automatable; innovation/impact assessment not reliably automatable |
| IEEE IoT Initiative PhD Thesis Competition | See §5.2 (shared source) | Impact (15%), Quality of Presentation (10%), remaining weights unconfirmed | Weighted but underlying judgment subjective | Partially |

### 7.3 ACM Recommendations

**IT2017** (Section 1.2) is the relevant document: IoT (ITS-IoT) is a "supplemental," ~4%-weighted domain — evidence that IoT is a recognized but still auxiliary knowledge area rather than a standalone accredited discipline, which helps explain the relative thinness of dedicated IoT rubrics elsewhere in this section.

### 7.4 ABET Student Outcomes

No IoT-specific ABET program criteria exist. IoT capstones are evaluated under general EAC outcomes 1–7 or CAC outcomes 1–5 (Section 1.1) depending on program housing (electrical/computer engineering vs. computing).

### 7.5 ISO/IEC Standards and Industry Frameworks

| Standard/Framework | Criteria | Objective/Subjective | AI-evaluable? |
|---|---|---|---|
| **ISO/IEC 30141:2024** — IoT Reference Architecture (2nd edition) | Standardized vocabulary/reusable design patterns; top-down approach from IoT characteristics through a "construction view" with architecture/design patterns; conforms to ISO/IEC/IEEE 42010:2022; targets trustworthy (reliable, safe, secure, privacy-respecting, resilient) systems | Structural conformance (are all reference-architecture views addressed) objective; "trustworthiness" quality subjective | Partially — checking documentation completeness against defined views is automatable; assessing actual reliability/safety in practice is not |
| **OWASP IoT Top 10** | 10 risk categories (weak/hardcoded credentials, insecure ecosystem interfaces, insecure network services, etc.) | Largely objective — each item checkable in firmware/config | Yes, largely — static/dynamic analysis and LLM-assisted code review can check for hardcoded credentials, weak defaults, insecure protocols with reasonably high automation |
| **IoT Security Foundation (IoTSF) — IoT Security Assurance Framework (Release 3.0, 2021)** | Structured checklist across Governance, Secure Product Lifecycle, Secure SDLC, Secure Device, End-User Services, Operational Resilience; 5 compliance classes (0=least impact, 4=greatest, incl. potential personal injury) | Largely objective, checklist/evidence-based | Yes/partially — checklist format well-suited to automated/AI-assisted compliance auditing; evidence-quality judgment still needs some human review |
| **Connectivity Standards Alliance (CSA) — Matter Certification** | Interoperability/conformance certification via a standardized automated test harness; underlying transport (Wi-Fi/Thread) separately certified | Highly objective — pass/fail automated conformance tests | Yes — already a machine-automated certification process, the most automatable IoT criterion found |

### 7.6 Similarities and Differences (IoT)

IoT sits in an unusual middle position among the nine categories: it has a real, recently-updated ISO reference architecture (30141:2024) and strong industry security/interoperability practices (OWASP, IoTSF, Matter), but — like Game Development — lacks a dedicated ABET program criterion and is explicitly labeled merely "supplemental" within IT2017, rather than being treated as a standalone accredited discipline the way Cybersecurity now is. This likely reflects IoT's status as a cross-cutting integration domain (embedded systems + networking + cloud + security) rather than a standalone discipline with its own accreditation lineage.

---

## 8. Robotics Projects

### 8.1 University Capstone Rubrics

| Institution | Source | Finding |
|---|---|---|
| ASEE — "Using Rubrics for the Assessment of Senior Design Projects" | See §7.1 | Same three-phase analytic rubric, applicable to robotics/embedded capstones |
| Worcester Polytechnic Institute (WPI), RBE Capstone | `web.cs.wpi.edu/~cshue/.../project_rubric.pdf` *(unreadable binary)*; program info: `wpi-grad.cleancatalog.net/robotics-engineering/rbe-594` | RBE 594 requires "substantial analysis and/or design," concluding in a written report + public presentation, teams of 2–4. WPI is one of the few universities with a dedicated Robotics Engineering department |
| Carnegie Mellon University, Robotics Institute undergraduate capstone | `coursecatalog.web.cmu.edu/.../robotics/` | Program description only (no published rubric): build a robot system, detailed report, functional demonstration, public presentation |
| University of Michigan, ROB 450 Robotics Capstone | `me.engin.umich.edu/academics/undergrad/me450/`; `bulletin.engin.umich.edu/depts/rob/` | Two-course senior sequence emphasizing professional project management and client-driven design; no public rubric located |

**Gap noted:** as with IoT, no major university publishes a full numeric robotics-capstone grading rubric openly; the most detailed publicly available robotics rubrics come from competitions, not universities.

### 8.2 IEEE Competitions

| Competition | Criteria | Objective/Subjective | AI-evaluable? |
|---|---|---|---|
| IEEE Region 10 Robotics Competition ("Robots for a Better World") | See §7.2 — shared IoT/Robotics track | Same structure as above | Same as above |
| IEEE SoutheastCon Hardware Competition (Region 3) | `ieeesoutheastcon.org/.../Hardware-Rules_8_15.pdf` *(snippet-derived)* | Fully autonomous operation required; combined robot + micro-UAV must fit a 12"×12"×12" starting volume; 30V operating-voltage cap; scoring tied to task completion within a themed game field | **Highly objective** — voltage, dimensions, autonomous task completion all measurable/verifiable at inspection or by referees | Measurable constraints (voltage, size) — yes, trivially verifiable; task-completion scoring is objective but requires the physical event (an AI can score outcomes from telemetry/video, but cannot itself run the physical test) |
| IEEE Region 5 Conference Robotics competition | `r5conferences.org/student-competitions/robotics/` | Confirmed to exist; detailed criteria not independently verified beyond "rules posted on Discord" | Unknown | Unknown |

### 8.3 Industry/Community Competitions (RoboCup, FIRST, DARPA)

| Competition | Criteria | Objective/Subjective | AI-evaluable? |
|---|---|---|---|
| **RoboCupJunior Soccer — Scoring, Documentation and Interview Guidelines (2026 rulebook)** | `robocup-junior.github.io/soccer-rules/master/scoring.html` (fully read) | 51 max points across 7 dimensions: Individual Gameplay Tournament (30 pts, placement-based); Technical Documentation Paper (7 pts, 4-level descriptive rubric across Electrical/Mechanical/Software/Presentation + open-source bonus); Poster Design & Presentation (5 pts); Group Team Interview (5 pts, Teamwork/Technical Understanding/Task Execution); Sportsmanship (3 pts, behavior-based); Documentation and Community Contribution (5 pts); Short-Form Video TDP (1 pt) | Gameplay placement fully objective; TDP/poster/interview use anchored 4-level descriptors (semi-objective); sportsmanship highly subjective/behavioral | Gameplay outcome — trivially scoreable (scoreboard); TDP text against rubric descriptors — plausibly LLM-gradable; live interview/sportsmanship — not automatable (and arguably shouldn't be, given the human-development purpose of the award) |
| **FIRST Robotics Competition (FRC) — Judge Manual / Award Workbook** | `info.firstinspires.org` (existence and award-category names confirmed; full manual PDF fetch blocked) | Named awards: Engineering Inspiration, Judges' Award, FIRST Impact Award, Rookie All-Star — explicitly "Cultural Awards" separated from match performance | Entirely subjective/qualitative for cultural awards (pit-interview/panel deliberation, no public numeric formula found); match points are separately, fully objective and scored in real time | No for cultural awards as designed (explicitly about human inspiration/mentorship narratives); yes for match-point scoring |
| **FIRST LEGO League (FLL) Challenge — Core Values, Innovation Project, Robot Design rubrics** | `firstinspires.blob.core.windows.net/fll/.../rubrics-color.pdf` *(PDF unreadable; categories confirmed via search)* | Innovation Project rubric: IDENTIFY → DESIGN → CREATE → ITERATE → COMMUNICATE; Core Values (teamwork, discovery, inclusion, innovation, impact, fun) scored Developing/Accomplished/Exceeds | Mostly subjective/rubric-anchored (4-level descriptive scales) | Partially — the 5-stage process rubric is a reasonable LLM-grading target for written submissions; less so for live oral judging |
| **DARPA Robotics Challenge (DRC) — Scoring rules** | Reported via IEEE Spectrum (`spectrum.ieee.org/drc-tasks-and-scoring`) since DARPA's own PDF was unreadable | Each task worth max 4 points (3 sub-parts + autonomy bonus); manipulation/locomotion/perception/communication tasks; time is a tiebreaker only | **Fully objective** — binary task completion, counted totals | Yes — task completion is a discrete outcome trivially scoreable given sensor/video evidence (though the AI is scoring an outcome, not performing the task) |
| **DARPA Subterranean (SubT) Challenge Finals** | `darpa.mil/.../SubT_Challenge_Finals_Rules.pdf` *(unreadable; existence only confirmed)* | Not independently verified in detail | Unknown | Unknown |

### 8.4 ACM Recommendations

**CE2016** (Section 1.2) is the relevant curricular document; no distinctly named "Robotics" knowledge area was confirmed within it — embedded systems and digital logic are the closest analogs.

### 8.5 ABET Student Outcomes

No ABET program-specific "Robotics" or "Mechatronics" criteria distinct from general Engineering or Computer Engineering program criteria were found; general EAC outcomes 1–7 (Section 1.1) apply.

### 8.6 ISO/IEC Standards

| Standard | Scope | Objective/Subjective | AI-evaluable? |
|---|---|---|---|
| **ISO 8373:2012(2021)** — Robots and robotic devices, Vocabulary | Standardized terminology (industrial and non-industrial robots); basis for national/international robot statistics | Purely definitional | Trivially checkable for terminology-matching, though not itself an evaluation criterion |
| **ISO 10218-1/-2** — Safety requirements for industrial robots | Safety requirements for design/integration (paired with ISO/TS 15066 for collaborative robots) | Objective — pass/fail compliance testing | Partially — numeric limits (voltage/speed/force) checkable from logs; broader risk-assessment-quality judgment needs human safety expertise |
| **ISO 13482:2014** — Safety requirements for personal care robots | Hazard identification/risk-reduction for personal-care robots; explicitly excludes robots >20km/h, toys, water/air robots, industrial robots (covered by 10218), medical-device robots, military/police robots | Objective compliance-style checklist | Partially — hazard-checklist compliance auditable; full risk-reduction adequacy needs domain-expert judgment |

Robotics is the only category in this review with dedicated ISO **physical-safety** standards (10218, 13482), distinct from the quality/security standards (25010, 27001, 15408) found elsewhere — directly reflecting that robotics projects create physical systems capable of bodily harm or property damage, a risk profile largely absent from the other eight categories.

### 8.7 Similarities and Differences (Robotics)

Robotics uniquely embeds hard, objective, non-negotiable physical-safety and hardware constraints (IEEE SoutheastCon's 12"×12"×12"/30V limits; ISO 10218/13482's hazard-elimination requirements) that have no analogue in software-only categories. Degree of crowd/peer involvement in judging also varies systematically: robotics competitions (RoboCupJunior, FRC) use expert-judge panels or fully automated match scoring, never crowd/peer voting — a pattern that contrasts with Game Development's Ludum Dare (Section 10), where mass peer rating is the norm. This likely reflects that technical compliance (does this robot stay within size limits, does it complete an autonomous task) is understood as something a small number of domain experts or automated systems should certify, whereas creative/subjective quality is culturally understood as best judged by a broad audience.

---

## 9. Cybersecurity Projects

### 9.1 University Capstone Rubrics

| Institution | Source | Finding |
|---|---|---|
| Kennesaw State University, CYBR 7910 Capstone in Cybersecurity Practicum (MS Cybersecurity) | `kennesaw.edu/ccse/degrees-programs/graduate/ms-cybersecurity/index.php` | Team-based, term-long projects applying program-learned knowledge/skills; students choose Practicum or Management capstone track; no public numeric rubric found |
| Springer chapter — "Capstone Project Design for an Undergraduate Cybersecurity Program" | `link.springer.com/chapter/10.1007/978-3-031-89063-5_8` | Capstone design incorporating NSA/DHS CAE-CD knowledge units alongside ABET CAC student outcomes; explicitly recommends sample rubrics for objectives/deliverables assessment — ties academic evaluation directly to two named external frameworks rather than an invented scheme |
| PLTW (Project Lead The Way), SEC 241 Cybersecurity Site Rubric *(high-school level, not university; lower-confidence secondary source)* | Studocu-hosted document | Noted for completeness; different educational level from the university-capstone ask, and not independently re-verified |

**Gap noted:** as with IoT/robotics, named universities running cybersecurity capstones were confirmed (Kennesaw State, and others per search snippet) but no publicly downloadable, fully-detailed numeric rubric was retrieved from any of them. The most reliable proxy for what universities actually grade against is the ABET Cybersecurity program criteria and CAE-CD knowledge units (below).

### 9.2 Competitions (IEEE-adjacent and named industry competitions)

| Competition | Criteria | Objective/Subjective | AI-evaluable? |
|---|---|---|---|
| **CyberPatriot** (Air Force Association/Civil Air Patrol — not IEEE) | Automated vulnerability-remediation scoring (fixing image-based Windows/Linux vulnerabilities), maintained service uptime, forensics-question accuracy; penalties for disrupting critical services or over-restricting security; separate Cisco Networking Challenge; Platinum/Gold/Silver tiering by percentile | **Highly objective** — automated scoring engine checks system state against a target-secure baseline | Yes — essentially already automated (script-based state-checking); the strongest proof-of-concept in this review that hands-on technical cybersecurity skill is machine-verifiable |
| **National Cyber League (NCL)** | Categories: OSINT, Cryptography, Log Analysis, Network Traffic Analysis, Scanning, Forensics, Password Cracking, Enumeration & Exploitation, Web App Security; produces a "Scouting Report" (rank, score, flag-capture count, accuracy) explicitly designed as an employer-facing skills benchmark | Objective — flag capture binary, accuracy a computed ratio | Yes for the CTF-flag mechanic (inherent to CTF platform design) |
| **DEF CON 32 Contest Results** (multiple CTFs: 5n4ck3y, Biohacking Village, Cloud Village, Red Team Village, Red Alert ICS, ICS Village) | Points-based or first-to-solve scoring across discrete challenges | Fully objective — flag-based, automatically validated | Yes — CTF flag validation is the single most "AI/automation-ready" evaluation model found across all nine project categories in this review |
| Educational agentic-CTF grading rubric (arXiv:2603.21551, "AI In Cybersecurity Education") *— a single research proposal, not an established industry standard* | Example weighting: Challenge Solved (30–50%) + Creativity (30–50%) + Presentation Quality (20%, split write-up/live presentation), with bonus credit for autonomous solving | Challenge Solved objective; Creativity/Presentation subjective, human/LLM-judged | This paper's own framing explicitly treats "Creativity" (novelty of AI-agent approach) as AI-assessable in its specific research context — but this is a single academic proposal, not equivalent in authority to CyberPatriot or NCL, and should not be cited as an established standard |

### 9.3 Curricular and Government Frameworks (ACM/IEEE/AIS/IFIP, NIST)

| Framework | Scope | Objective/Subjective | AI-evaluable? |
|---|---|---|---|
| **CSEC2017** (Section 1.2) | Joint ACM/IEEE-CS/AIS/IFIP curricular framework; 8 knowledge areas defining the discipline's boundaries | Curricular, not a scoring rubric | N/A directly, but could seed an AI-generated knowledge-area coverage checklist |
| **NICE Workforce Framework for Cybersecurity (NIST SP 800-181 Rev. 1)** | 7 Work Role Categories, 11 Competency Areas, 2,000+ Task/Knowledge/Skill (TKS) statements (per March 2024 "NICE Framework Components V1.0.0" update; not all 7 category names independently confirmed) | Objective in structure (discrete task/skill checklist) | Partially/yes — mapping project activities to specific TKS statement IDs is a text-classification task well-suited to LLM assistance; judging depth of mastery (vs. mere exposure) needs more judgment |
| **NIST Cybersecurity Framework (CSF) 2.0** | 6 Functions: Govern (new in 2.0), Identify, Protect, Detect, Respond, Recover, each with categories/subcategories | Functions/categories are a checklist structure (objective mapping); "how well" a function is addressed is subjective | Partially — mapping documentation to Functions/Categories is structured/classifiable; maturity assessment is not fully automatable |
| **NIST SP 800-53 Rev. 5** — Security and Privacy Controls | 20 control families (~1,196 individual controls) | Objective, checklist-style (implemented: yes/no/partial) | Yes/partially — control-presence checking against documentation/configuration is a strong automation candidate; control *effectiveness* needs deeper analysis |

### 9.4 ABET Program Criteria (dedicated)

**Cybersecurity is the only one of the nine categories in this review with a dedicated ABET undergraduate program criterion** (Section 1.1): CAC's general outcomes 1–5 plus the added outcome *"an ability to apply security principles and practices to maintain operations in the presence of risks and threats,"* with a ≥30-credit-hour curriculum requirement covering confidentiality, integrity, availability, risk, adversarial thinking, and systems thinking — developed explicitly guided by CSEC2017 in collaboration with the Cyber Education Project, IEEE, and CSAB. This is the single most concrete, verifiably-sourced "official" accreditor evaluation criterion found across the entire research task.

### 9.5 ISO/IEC Standards

| Standard | Scope | Objective/Subjective | AI-evaluable? |
|---|---|---|---|
| **ISO/IEC 27001:2022 / 27002:2022** — Information Security Management Systems / Controls | ISMS requirements; 93 Annex A controls grouped into 4 domains (organizational, people, physical, technological); 27002 gives implementation guidance | Control-presence objective/audit-checkable; control adequacy/maturity subjective (auditor judgment) | Partially — control-mapping against the 93 controls is checklist-automatable; adequacy assessment needs auditor-level judgment |
| **ISO/IEC 15408 (Common Criteria)** — "Evaluation Criteria for Information Technology Security" | 3-part standard; products evaluated against a vendor-authored "Security Target"; Evaluation Assurance Levels (EAL) 1 (basic) through EAL 7 (most rigorous) | EAL levels semi-objective (assigned by accredited labs against defined requirements) but still expert-judgment-based | Partially — required-documentation presence checkable; actual security evaluation/penetration testing underlying an EAL rating requires expert (or tool-assisted human) testing |

Notably, ISO/IEC 15408 is literally named "Evaluation Criteria for IT Security" — arguably the single most directly on-point standard for "how do you formally evaluate the security of a system" found across the entire ISO/IEC family surveyed in this review.

### 9.6 Industrial Practices — Penetration Testing Standards

| Practice | Source | Criteria | Objective/Subjective | AI-evaluable? |
|---|---|---|---|---|
| **PTES** (Penetration Testing Execution Standard) | Multiple secondary industry sources | 7 phases: pre-engagement, intelligence gathering, threat modeling, vulnerability analysis, exploitation, post-exploitation, reporting (explicitly bifurcated into executive summary + technical detail) | Phase-completion objective; quality of execution within each phase subjective | Partially — checking a report for presence/completeness of all 7 phases is automatable document-structure checking; exploit quality/creativity is not |
| **OWASP Web Security Testing Guide (WSTG)** | `owasp.org/www-project-web-security-testing-guide/` | Open checklist of technical security controls for web-app/API pentesting; typically paired with PTES for engagement scaffolding | Largely objective — checklist of test cases performed/found-vulnerable or not | Yes/partially — many test cases (SQL injection, verbose error messages) automatable via standard scanning tools; business-logic-dependent cases need human/AI-assisted manual testing |

### 9.7 Similarities and Differences (Cybersecurity)

Cybersecurity has by far the most mature, formalized, and multiply-redundant framework ecosystem of any category in this review (CSEC2017, NICE/SP 800-181, NIST CSF, SP 800-53, ISO 27001/27002, ISO 15408, a dedicated ABET program criterion, and CyberPatriot/NCL/DEF CON's automated scoring). This plausibly reflects that cybersecurity evaluation carries enormous real-world regulatory and financial stakes (breaches, compliance audits, government procurement requiring Common Criteria certification), driving heavy investment in standardized, auditable frameworks well before "cybersecurity education" existed as its own discipline. It is also the category where automated/objective scoring (CTF flag-capture, vulnerability-remediation state-checking) is most mature and most widely deployed at scale.

---

## 10. Game Development Projects

### 10.1 University Capstone Rubrics

| Institution/Source | Finding |
|---|---|
| ACM DL — "Motivating and evaluating game development capstone projects" (FDG 2009) | Splits evaluation into "technology metrics" (integration of game technologies) and "design metrics" (match between implementation and intended design at each development stage) — an early, often-cited paper establishing this split |
| ACM Transactions on Computing Education — "Game Studio Simulator..." (2025) | Explicitly argues for assessing both artefact quality **and** process/methodology quality, including professional skills (project management, leadership, teamwork) and student reflection, rather than purely outcome-based (does-the-game-work) grading — the most recent (2025) peer-reviewed framing found |
| ScienceDirect — "Assessment Tools and Rubrics for Evaluating Capstone Projects in Outcome Based Education" | General capstone-assessment paper (not game-specific) cross-referenced in game-dev capstone discussions; three-phase rubric approach, OBE-aligned |
| DePaul University, Game Design and Production Capstone (GAM 394/395) | Two-course sequence; team-based demonstration of game design/development mastery; full grading rubric behind an access-controlled syllabus, not retrievable |

**Gap noted:** RIT, UCF (FIEA), and Champlain College all confirmed to run named game-development capstones, but none had a publicly retrievable detailed grading rubric — only program descriptions, consistent with the pattern seen in every other category.

### 10.2 IEEE Competitions

**Source: IEEE Conference on Games (CoG) 2024 — Competitions** (`2024.ieee-cog.org/competitions/`, fully read) — this is the clearest verified example of IEEE-affiliated game-evaluation criteria found, but an important distinction must be preserved: **these are AI-vs-AI or procedural-generation competitions judging an algorithm's output, not judging human-made game-development capstone projects.**

| Sub-competition | Criteria |
|---|---|
| 2nd ChatGPT4PCG Competition (character-like level generation) | Stability (ratio of unmoved blocks after 10s), Similarity (Vision Transformer classifier comparison to target), Diversity (distance between output vectors) |
| Tales of Tribute AI Competition | Global win-rate, all-vs-all tournament, mirrored match seeds |
| Dice Adventure Human-AI Teaming Competition | Team score across levels, overall teaming performance |
| 7th MicroRTS AI Competition | RTS-game AI performance with forward-model access |
| DareFightingICE AI Competition | Fighting-game AI restricted to in-game sound data as input |
| DareFightingICE Sound-Design Competition | Sound-effect design quality with timing-control for visually impaired players |
| VGC AI Competition | Pokémon-like battle/team-building AI, opponent-strategy anticipation |
| **GDMC AI Settlement Generation Competition (Minecraft)** | Adaptivity, Functionality, Evocative Narrative, Aesthetics — judged by **both expert and public panels** |

Objective/subjective and AI-evaluability: the quantitative competitions (win-rate, stability, distance metrics) are fully objective and machine-scored; GDMC's four criteria mix objective (functionality) and subjective (narrative, aesthetics) elements. Notably, **even in a competition about AI generating game content, narrative/aesthetic quality is deliberately kept human-judged (expert plus public panel) rather than automated** — a meaningful data point, from within the AI/games research community itself, about where automated evaluation is currently trusted and where it is not.

### 10.3 ACM / SIGGRAPH Recommendations

See Section 1.2 — ACM SIGGRAPH's curricular resources are graphics/digital-art-centric rather than game-design/production-centric. **No ACM or IEEE joint curricular guideline analogous to CS2023, IT2017, CE2016, or CSEC2017 was found for game development/design as its own accredited discipline** — a notable absence: game development is comparatively under-standardized relative to the other eight categories in this review.

### 10.4 ABET Student Outcomes

No ABET program-specific criteria for Game Development or Game Design were found. Game-design programs are typically housed in art/design colleges rather than engineering/computing colleges and are often not ABET-accredited at all.

### 10.5 ISO/IEC Standards and Classification Frameworks

| Source | Scope | Objective/Subjective | AI-evaluable? |
|---|---|---|---|
| ISO/IEC 25010 adapted to games (via academic research, e.g., "A Development of Quality Model for Online Games Based on ISO/IEC 25010," IEEE) | No game-specific ISO quality standard exists; researchers adapt the general-purpose 25010 model (Section 1.3) to online games | Functional suitability/performance/reliability objective/testable; usability/satisfaction subjective/survey-based | Performance/reliability/security — yes, via automated tooling; usability/satisfaction — require user studies or weak AI-simulated heuristics |
| **ESRB** (Entertainment Software Rating Board) and **PEGI** (Pan European Game Information) | Content-classification, not quality evaluation: ESRB assigns E/E10+/T/M/AO ratings plus Content Descriptors; PEGI uses age icons 3/7/12/16/18; a 2026 PEGI rules overhaul makes paid loot boxes/gacha trigger a minimum PEGI 16, and expiring-reward battle passes trigger a minimum PEGI 12 | Content-descriptor triggers (e.g., presence of a loot box) objective/checklist-based; resulting age-rating judgment blends objective triggers with contextual judgment | Yes/partially — detecting specific rateable content (loot boxes, violence descriptors) from code/store metadata is a strong automation candidate; **explicitly not a quality rubric** — answers "who is this appropriate for," not "is this well-made" |

### 10.6 Industrial Practices — Game Jams

| Source | Criteria | Objective/Subjective | AI-evaluable? |
|---|---|---|---|
| **Ludum Dare** *(rules page fetch failed — certificate error; snippet-derived)* | 1–5 star peer-rating across 8 categories: Overall, Fun, Innovation, Theme, Graphics, Audio, Humor, Mood; rated by any participant (mass peer review, not designated judges) | Entirely subjective, explicitly experience-based by design | Partially/no — Theme-adherence and some Graphics/Audio conventions plausibly AI-scoreable; Fun/Humor/Mood as *personally experienced* are not meaningfully AI-evaluable |
| **Global Game Jam (GGJ)** | Ernest Adams' proposed (non-official) judging framework: Programming/Graphics/Sound/Gameplay × Innovation/Quality/Completeness. GGJ's own official "Diversifiers" (Accessibility, Art, Audio, Code, Design, Narrative, Meta) are explicitly **not scored** — voluntary constraints with no points given or withheld | GGJ deliberately has no centralized judging criteria — a non-competitive, participation-first event by design; where local jam sites do judge, criteria mirror Adams' subjective framework | No for diversifiers (nothing to automate, by design); similar partial-automation potential as Ludum Dare for any locally-run judged criteria |
| itch.io-hosted jam judging (e.g., "LV-99 Game Jam" results) | Commonly includes a "Theme: how well does the game fit the challenge theme" category | Subjective peer-rating | Partial — Theme-fit is a comparatively checkable category |

### 10.7 Similarities and Differences (Game Development)

Game development is the **least standardized domain** of the nine surveyed: no ABET program criteria, no joint ACM/IEEE curricular guideline for the discipline itself, no game-specific ISO quality standard, and even the flagship community event (Global Game Jam) explicitly declines to centralize judging criteria. A plausible explanation is that game development straddles engineering, art, and entertainment, making standardized "quality" criteria far harder to define by committee than for engineering-safety-driven robotics or compliance-driven cybersecurity. Where formal criteria do exist (ESRB/PEGI), they are content-classification for child-safety purposes — a fundamentally different regulatory motivation than the physical-harm-prevention logic behind robotics safety standards or the data/system-compromise logic behind cybersecurity standards. Degree of crowd involvement in judging is also distinctive here: Ludum Dare's mass peer-rating model has no real analogue among the university-competition or accreditation sources found in any other category in this review.

---

## 11. Cross-Type Synthesis

### 11.1 Similarities Across All Nine Project Types

1. **The three-part structural pattern (Section 1.4) — technical/functional performance, documentation/process rigor, communication/presentation — recurs independently across every category surveyed**, from CMU's Data Science Capstone to RoboCupJunior to the IEEE Signal Processing Cup to an educational CTF grading rubric. Its recurrence across unrelated, independently-developed frameworks is treated as evidence of genuine cross-institutional convergence, not citation copying.
2. **Universities in every one of the nine categories overwhelmingly decline to publish detailed, numerically-weighted grading rubrics openly**, regardless of subject matter (Web, Mobile, Desktop, AI/ML, Data Science, IoT, Robotics, Cybersecurity, Games all showed this pattern). The public record is disproportionately populated by competitions, professional societies, and industry certification bodies rather than universities. This is among the most consistent findings across the entire research task.
3. **Accreditation/curricular bodies (ABET, ACM/IEEE) define broad ability outcomes or knowledge areas, never scored project rubrics.** In every category with an ABET or ACM/IEEE tie, the actual numeric rubric — where one exists at all — is a local instantiation individual programs create but rarely publish.
4. **Presentation/communication as a scored dimension is near-universal**, appearing in technical, highly-automated domains (RoboCupJunior's poster/interview, the IEEE IoT PhD competition's 10%-weighted "Quality of Presentation") just as much as in holistic academic domains (Sussex's report+presentation, Northeastern's demo sessions).
5. **Reproducibility/artifact-completeness checklists emerged as a genuinely new, convergent evaluation dimension across AI/ML and Data Science sources dated roughly 2018–2021** (NeurIPS checklist, ACM artifact badging, KDD's reproducibility criterion, Papers with Code's checklist) — a field-wide response to a perceived crisis, without an equivalent movement (yet) in Web/Mobile/Desktop, IoT, Robotics, Cybersecurity, or Games.
6. **Ethics/professional-responsibility statements appear as a standard checklist item across nearly every category** (NeurIPS Code of Ethics, KDD's "ethics" criterion, ISO 24028's fairness/accountability, ABET outcome 4, Sussex's "professional issues and ethical considerations," Apple's Legal/Privacy section) — but in every single instance, this is a **narrative disclosure requirement**, never a scored numeric metric. No source in this entire research task has operationalized "ethical soundness" the way accuracy, uptime, or frame rate have been operationalized.

### 11.2 Differences Across Project Types, and Hypothesized Reasons

1. **Physical-safety criteria are unique to Robotics.** ISO 10218/13482 and IEEE SoutheastCon's voltage/size limits have no analogue in the eight software-centric categories, because robotics projects create physical systems capable of bodily harm — a risk profile absent (or far more indirect) elsewhere.
2. **Cybersecurity has the most mature, redundant, and formalized standards ecosystem** (a dedicated ABET program criterion, CSEC2017, NICE/SP 800-181, NIST CSF, SP 800-53, ISO 27001/27002, ISO 15408) — plausibly reflecting the discipline's large real-world regulatory/financial stakes (breach liability, compliance audits, government procurement) relative to the other eight categories.
3. **Game Development has the least formalized standards ecosystem** — no ABET criteria, no joint ACM/IEEE curricular guideline, no game-specific ISO quality standard, and its flagship community event (Global Game Jam) explicitly declines centralized judging. This plausibly reflects games' inherently creative/artistic character straddling engineering, art, and entertainment, resisting the kind of committee-defined criteria that work for compliance- or safety-driven disciplines.
4. **IoT and Game Development share a "supplemental" institutional status** — IoT is explicitly 4%-weighted and "supplemental" within IT2017; game design programs are frequently outside ABET's scope entirely. Both are treated as cross-cutting application areas layered on other disciplines (embedded systems/networking for IoT; art/CS for games) rather than standalone accredited fields — unlike Cybersecurity, which has recently achieved dedicated ABET recognition.
5. **Objective, fully-automated scoring is most mature in domains with a discrete, checkable "ground truth" state**: Cybersecurity's CTF flag-capture and vulnerability-remediation scoring, AI/ML's benchmark leaderboards (Kaggle, KDD Cup, IEEE CIS/CEC), Mobile's app-store static-analysis-based certification (Google's numerically-thresholded Core App Quality tests), and Robotics' autonomous-task-completion scoring (DARPA DRC) are all either already fully automated or trivially automatable. By contrast, Web/Desktop academic rubrics and Game Development's peer/jam ratings remain almost entirely holistic and judge-scored — no fully-automated equivalent was found in either category.
6. **Degree of crowd/peer involvement in judging tracks the "creative" vs. "compliance" character of the domain.** Cybersecurity and Robotics competitions use expert panels or fully automated engines; Game Development's Ludum Dare uniquely relies on mass peer-rating by fellow participants, and FLL's "Community Award" is peer-voted. This likely reflects a cultural assumption that creative/subjective quality (fun, humor, community spirit) is best judged by a broad audience, while technical compliance is best certified by a small number of experts or automated systems.
7. **KDD's Research Track vs. Applied Data Science Track** (Section 1.2) shows that even within a single governing body (ACM SIGKDD), identically-named criteria ("novelty," "impact") can be given contradictory operational meanings depending on whether the audience values academic novelty or industry deployment — an internal tension unresolved by forking the rubric into two tracks rather than reconciling it into one.

### 11.3 The "Can AI Realistically Evaluate This?" Gradient (Cross-Cutting)

A single gradient recurs, independent of project type:

- **Fully automatable today (already is, in practice):** leaderboard/benchmark metrics (Kaggle, KDD Cup, IEEE CIS/CEC, IEEE BigData Cup's pass@1/pass^3); CTF flag-capture and vulnerability-remediation state-checking (DEF CON, NCL, CyberPatriot); interoperability/protocol conformance testing (Matter/CSA certification); numerically-thresholded mobile QA tests (Google's 48dp/4.5:1/60fps/<2s benchmarks); reproducibility/code-completeness checklists (Papers with Code's 5-item list, ACM Artifact Available/Functional badges); data-quality measures (ISO 5259 Part 2, ISO 25012 inherent characteristics); W3C markup validation; content-descriptor detection for ESRB/PEGI triggers; discrete physical/hardware-constraint verification (voltage/size limits); autonomous robotic task-completion scoring given sensor/video evidence.
- **Partially automatable, human sign-off still required:** fairness/robustness statistical metrics (computable, but "acceptable" unfairness is a normative judgment); feasibility assessments (resource/timeline mismatches flaggable, organizational context not); WCAG/accessibility criteria beyond Level A/AA; artifact "Reproduced" badging (re-running code is automatable, adjudicating partial mismatches against a claim needs a person); NICE/CSF/SP 800-53 control-presence mapping (presence checkable, adequacy is not); IoT/robotics reference-architecture documentation-completeness checks (structural conformance checkable, real-world trustworthiness/safety is not).
- **Not realistically automatable with current or foreseeable methods:** novelty/originality judged against the full body of prior work or the state of the art; ethical-soundness and "broader impact" narrative quality; teamwork/leadership/influence and live interview performance; business-impact-in-context judgments (CRISP-DM's "does this meet business success criteria"); governance-process maturity audits (ISO 42001); sportsmanship and cultural/inspirational qualities (FIRST's Cultural Awards); and purely experiential creative qualities — fun, humor, mood (Ludum Dare) — where even AI-native competitions (IEEE CoG's GDMC) deliberately retain human (plus public) judging panels rather than automating the assessment.

The recurring reason across the "not realistically automatable" tier is consistent across all nine project types: these criteria require either **(a)** comprehensive, current knowledge of a fast-moving literature, market, or state of the art that exceeds any fixed benchmark, or **(b)** contextual, stakeholder-specific, or experiential value judgments that have no ground truth independent of human stakeholders' own preferences.

---

## 12. Comparison Tables

### Table A — Common Evaluation Criteria by Project Type

| Project Type | Common Criteria (recurring across sources) | Representative Source | Notes |
|---|---|---|---|
| Web Applications | Functional correctness/complexity, report quality, professionalism/ethics, presentation, standards conformance (HTML/CSS/WCAG), accessibility, security | Univ. of Sussex marking criteria; W3C validators; WCAG 2.2 | No IEEE competition found for this category; academic rubrics remain holistic, industry standards (W3C/WCAG) are objective/automatable |
| Mobile Applications | Functional completeness/no-crash stability, UX quality, performance thresholds (startup time, frame rate), security/permissions handling, metadata accuracy, presentation/demo | Apple App Store Review Guidelines; Google Core App Quality Guidelines; Northeastern MAD course | Industry (app-store) criteria are the most numerically precise and automatable found across all nine categories |
| Desktop Applications | Stability (no crash/hang), security/least-privilege, technical manifest compliance, general capstone communication/teamwork | Microsoft Windows Desktop App Certification | Thinnest academic category; no dedicated university or IEEE rubric found |
| AI/ML Projects | Quantitative performance metric, report/paper quality, presentation, reproducibility/code completeness, ethics/broader-impact disclosure, feasibility/novelty/usefulness (panel-judged) | CMU 11-632 syllabus; ACM SIGKDD KDD criteria; NeurIPS Paper Checklist; Papers with Code checklist | Reproducibility checklists are a genuinely new (2018–2021) convergent evaluation dimension |
| Data Science Projects | Feasibility/usefulness/novelty (panel-judged), technical process/methodology, business-vs-technical evaluation split, data quality | Rutgers Data Science Capstone; CRISP-DM; ISO/IEC 5259 series | Same universities/venues often serve both AI/ML and Data Science framing interchangeably |
| IoT Projects | Prototype functionality, security-by-design (hardcoded credentials, insecure interfaces), interoperability/conformance, architecture documentation completeness, innovation/impact (panel-judged) | IEEE TEMS IoT & AI Challenge; OWASP IoT Top 10; ISO/IEC 30141:2024 | IoT is a "supplemental" (~4%) ACM/IEEE IT2017 domain, not a standalone accredited discipline |
| Robotics Projects | Task completion/autonomy (objective scoring), hardware safety/physical constraints, technical documentation, teamwork/interview, sportsmanship | RoboCupJunior scoring rubric; DARPA DRC scoring; ISO 10218/13482 | Only category with dedicated ISO physical-safety standards |
| Cybersecurity Projects | Flag capture/technical remediation (objective), knowledge-area/control-framework coverage (NICE/CSF/SP 800-53/ISO 27001), report structure (PTES phases), forensics/analysis accuracy | CyberPatriot; National Cyber League; ISO/IEC 15408 (Common Criteria); ABET Cybersecurity program criteria | Most mature, redundant, and formalized standards ecosystem of all nine categories; only category with a dedicated ABET program criterion |
| Game Development Projects | Fun/enjoyment, innovation, theme-fit, graphics/audio quality, technical/design metric split, process/reflection quality | Ludum Dare rating categories; ACM FDG 2009 paper; ACM ToCE 2025 paper | Least standardized category: no ABET criteria, no joint ACM/IEEE curricular guideline, no game-specific ISO standard |

### Table B — Objective vs. Subjective Criteria Balance (Illustrative, by Source Type)

| Source Type | Tendency | Representative Examples |
|---|---|---|
| University capstone rubrics (all 9 categories) | Predominantly subjective/holistic; qualitative grade-band or letter-grade descriptors | Univ. of Sussex percentage bands; Northeastern letter-grade prose; CMU's 3-dimension guidance |
| IEEE competitions | Mixed; often blends an objective metric with panel-judged innovation/presentation | IEEE Signal Processing Cup (5 equally-weighted criteria); IEEE R10 Innovation Challenge |
| Benchmark-only competitions | Fully objective | IEEE CIS/CEC; Kaggle leaderboards; KDD Cup; DARPA DRC; IEEEXtreme |
| Industry certification/store guidelines | Skews objective/checklist, with a residual subjective content-judgment layer | Google Core App Quality Guidelines; Apple App Store Review Guidelines; Microsoft Desktop Certification |
| ISO/IEC standards | Structurally neutral taxonomies; objectivity depends on the metric chosen to operationalize them | ISO/IEC 25010; ISO/IEC 27001; ISO/IEC 5259 |
| ABET/ACM frameworks | Abstract, high-level ability/knowledge statements; not scoring instruments | ABET CAC/EAC outcomes; SE2014; CSEC2017 |
| Community/peer-judged events | Fully subjective, experience-based by design | Ludum Dare; Global Game Jam (where locally judged) |

### Table C — AI-Evaluability Gradient (Cross-Cutting Summary)

| Automatable Today | Partially Automatable | Not Realistically Automatable |
|---|---|---|
| Benchmark/leaderboard metrics; CTF flag validation; interoperability/protocol conformance; numerically-thresholded QA tests; reproducibility/code-completeness checklists; markup/standards validation; data-quality measures; discrete hardware-constraint verification | Fairness/robustness metrics (computable, acceptability is normative); feasibility flagging; accessibility beyond Level A/AA; control-presence mapping (NICE/CSF/SP 800-53); architecture-documentation completeness | Novelty/originality against the state of the art; ethical-soundness narrative quality; teamwork/leadership/live interviews; business-impact-in-context judgments; governance-process maturity audits; sportsmanship/cultural qualities; purely experiential creative qualities (fun, humor, mood) |

---

## 13. Universal Criteria and Project-Specific Criteria

This section lists criteria **by frequency of appearance across the nine categories investigated**, not by any proposed weighting. It is descriptive only.

### 13.1 Universal Criteria (appearing across almost every project type surveyed)

- **Functional correctness / does the artifact work** — present in every category, from web-app "complexity"/functional suitability to robotics task-completion to CTF flag-capture to game "Functionality" in GDMC.
- **Documentation / design-process quality** — present in every university rubric found (Sussex's report quality, CMU's Technical Process, RoboCupJunior's TDP, PTES's report phase) and in most industry checklists (Datasheets, Model Cards, NeurIPS checklist).
- **Communication / presentation** — present in nearly every source category surveyed (Section 1.4, Section 11.1); a near-universal scored dimension independent of domain.
- **Teamwork / professional conduct** — present via ABET outcome 5 (both CAC and EAC), SE2014's "completed as a group" requirement, CMU/RoboCupJunior's team-work dimensions, and RoboCupJunior's/FIRST's sportsmanship/culture criteria.
- **Ethics / professional responsibility / legal compliance** — present via ABET outcome 4 (both CAC and EAC), Sussex's "professional issues," NeurIPS's Code of Ethics/Broader Impacts, KDD's "ethics" criterion, Apple's Legal section, and ISO 24028's fairness/accountability — always as a narrative/disclosure requirement, never a scored metric.
- **Security** (in a general sense) — present as an ISO/IEC 25010 characteristic across Web/Mobile/Desktop/AI, as a dedicated discipline in Cybersecurity, and as a design concern in IoT (OWASP IoT Top 10) and Robotics (safety-adjacent).
- **Innovation / originality / creativity** — present in nearly every competition-style source (IEEE Signal Processing Cup, IEEE R10, RoboCupJunior, KDD, Ludum Dare, GDMC) as a subjective, panel- or peer-judged dimension.

### 13.2 Project-Specific Criteria (unique to, or heavily concentrated in, one project type)

| Project Type | Criteria largely or entirely unique to this category |
|---|---|
| Web Applications | HTML/CSS standards conformance (W3C); WCAG accessibility success criteria; cross-browser compatibility |
| Mobile Applications | App-store metadata accuracy and content policy compliance (Apple/Google); device/OS hardware compatibility; numerically-thresholded UI performance benchmarks (touch-target size, contrast ratio, frame rate, startup time) |
| Desktop Applications | OS-level manifest/DPI-awareness/registry compliance (Microsoft certification); legacy-runtime-dependency restrictions |
| AI/ML Projects | Model performance metrics (accuracy/F1/AUC); reproducibility/code-completeness checklists; model cards/datasheets; trustworthiness properties specific to learned systems (25059, 24028) |
| Data Science Projects | Business-vs-technical evaluation split (CRISP-DM); data-quality measures specific to analytics/ML pipelines (ISO/IEC 5259) |
| IoT Projects | Interoperability/protocol conformance certification (Matter/CSA); reference-architecture structural completeness (ISO/IEC 30141); hardware/firmware security-by-design (OWASP IoT Top 10) |
| Robotics Projects | Physical hardware-safety constraints (voltage/size limits, ISO 10218/13482); autonomous physical-task completion scoring; live pit/team interviews |
| Cybersecurity Projects | CTF flag-capture scoring; vulnerability-remediation state-checking; control-framework mapping (NICE, CSF, SP 800-53); Evaluation Assurance Levels (Common Criteria) |
| Game Development Projects | Fun/humor/mood as explicitly experiential rating categories (Ludum Dare); content-classification age ratings (ESRB/PEGI); theme-adherence in game jams |

---

## 14. Limitations and Honest Negative Results

The following gaps were identified through active, targeted searching and are reported as genuine findings rather than omissions to be filled in later:

1. **No IEEE competition judging criteria specific to Web Applications, Mobile Applications, or Desktop Applications as software deliverables were found.** IEEE's major student competitions in the software space are oriented toward hardware/RF/telecom engineering (AP-S, CASS) or pure algorithmic competition (IEEEXtreme), not judged app-building deliverables.
2. **No university-published, point-weighted, publicly downloadable capstone grading rubric was found for Desktop Applications, IoT, Robotics, or Game Development specifically** (as distinct from general software/engineering capstone rubrics). Several confirmed real rubric PDFs (Rose-Hulman, UHCL, WPI, TAMU, MSU) could not be text-extracted due to binary/scanned PDF formats and are reported as confirmed-but-unread.
3. **No ABET program-specific criteria exist for IoT, Robotics, or Game Development** as standalone disciplines; these are assessed under general Computing (CAC) or Engineering (EAC) outcomes.
4. **No ACM/IEEE joint curricular guideline analogous to CS2023, IT2017, CE2016, or CSEC2017 was found for Game Development** as its own discipline.
5. **No game-specific ISO quality standard exists**; academic researchers adapt the general-purpose ISO/IEC 25010 model to games rather than using a dedicated standard.
6. **Several sources were confirmed only via search-engine snippets** because direct document fetches failed (HTTP 403/418/521 errors, certificate errors, or unreadable binary content) — these are explicitly labeled lower-confidence throughout and should be independently re-verified before being relied upon for any downstream decision.
7. **A small number of secondary (non-primary-source) citations were included** (e.g., a Course Hero–hosted University of Sydney document, a Studocu-hosted PLTW rubric) with explicit lower-confidence caveats, because no official primary-source page could be located; these should not be treated as equally authoritative as directly-fetched primary sources.

---

## 15. Source Index (Grouped by Organization Type)

**Accreditation bodies:** ABET (Computing Accreditation Commission, Engineering Accreditation Commission, CSAB/Data Science and Cybersecurity program criteria).

**Curricular task forces:** ACM/IEEE-CS (SE2014, CS2013, CS2023, CE2016, IT2017, CSEC2017), ACM Data Science Task Force, ACM SIGGRAPH Education Committee.

**Standards bodies:** ISO/IEC (25010/25012/25059/23053/23894/42001/5259 series/30141/27001/27002/15408), ISO (8373/10218/13482), NIST (SP 800-181, CSF 2.0, SP 800-53).

**Professional/technical societies and competitions:** IEEE (Signal Processing Cup, Region 10 Innovation Challenge/Robotics, IoT Initiative PhD Thesis Competition, Industrial Electronics Society, Computational Intelligence Society/CEC, AP-S, CASS, ComSoc, IEEEXtreme, SoutheastCon, Conference on Games/CoG, BigData Cup), ACM (SIGKDD/KDD Cup, Artifact Review and Badging Policy, DL papers on game capstones).

**Universities (primary sources fetched or confirmed):** Carnegie Mellon University, Rutgers University, UC Berkeley, University of Sussex, Texas A&M University, Rose-Hulman Institute of Technology, University of Houston–Clear Lake, Northeastern University, Purdue University, Mississippi State University, Georgia Institute of Technology, Wageningen University, University of Helsinki, University of Surrey, US Naval Academy, UCLA, Worcester Polytechnic Institute, University of Michigan, Kennesaw State University, DePaul University.

**Industry/community bodies:** W3C (validators, WCAG), Nielsen Norman Group, Google (Engineering Practices, Rules of ML, PAIR, Android Core App Quality, Cloud MLOps documentation), Apple (App Store Review Guidelines), Microsoft (Windows Desktop App Certification), OWASP (IoT Top 10, Web Security Testing Guide), IoT Security Foundation, Connectivity Standards Alliance (Matter), CyberPatriot (Air Force Association/Civil Air Patrol), National Cyber League, DEF CON, PTES, RoboCupJunior, FIRST (FRC, FLL), DARPA (Robotics Challenge, SubT Challenge), Kaggle, Papers with Code, NeurIPS, ESRB, PEGI, Ludum Dare, Global Game Jam, itch.io.

---

*End of research document. No rubric, scoring scheme, or weighting has been proposed. This document exists solely to inform the subsequent, separate design of the QOYN Rubric Specification (QRS).*
