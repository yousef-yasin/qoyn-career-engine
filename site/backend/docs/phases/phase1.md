# Phase 1 — Profile & Career Fit

Phase 1 turns a student's raw background into a structured profile and a recommended career path. It is analysis and recommendation only: no grading, no team assignment, no code execution happens in this phase.

## Flow

```mermaid
flowchart LR
    A["Student enters profile data\nmajors, skills, projects,\nexperience, courses, certificates"] --> B["student_profile_save.php"]
    B --> C["student_ai_analyze.php /\nextract_user_skills_ai.php"]
    C --> D["AI Service\nCV parsing, skill extraction,\nreadiness scoring"]
    D --> E["Persisted profile + AI results"]
    E --> F["student_career_recommend.php /\ndiscover_best_path.php"]
    F --> G["Recommended career path"]
    G --> H["set_selected_path.php\nstudent selects a path"]
```

## What the AI actually contributes here

| Step | AI technique | Why it's used |
|---|---|---|
| CV/document parsing (job simulator entry point too) | spaCy + PyMuPDF + python-docx | Extract structured skills/experience from an uploaded PDF/DOCX without manual re-entry |
| Skill extraction | NLP over free-text profile fields | Normalize inconsistent self-reported text into comparable skill tags |
| Readiness scoring | scikit-learn classifier (`ml-v1`) | Turn engagement signals (from later learning activity) into a single comparable readiness number |
| Career-path recommendation | Semantic matching (Sentence-Transformers) + rule-based scoring | Rank paths by fit to the extracted skill/interest profile, not a fixed lookup table |

## What is explicitly *not* part of Phase 1

- No grading of any kind — there is nothing to grade yet.
- No team or company involvement — Phase 1 is entirely individual.
- The readiness score is **advisory**: it informs recommendations and dashboards, it does not gate access to later phases.

## Endpoints involved

`student_profile_save.php`, `student_profile_get.php`, `student_ai_analyze.php`, `extract_user_skills_ai.php`, `student_career_recommend.php`, `discover_best_path.php`, `discover_path_questions.php`, `discover_path_select.php`, `get_all_paths.php`, `set_selected_path.php`, `get_major.php`, `set_major.php`.

## Related documents

- [AI Architecture](../architecture/ai-architecture.md)
- [Phase 2](phase2.md) · [Phase 3](phase3.md)
