# Phase 2 — Individual AI-Generated Project

Phase 2 is the platform's first evidence-based checkpoint: instead of a quiz score, the student produces a real, runnable codebase for a project generated specifically for them, and it is graded by executing it — not by an LLM's unverified opinion of it.

## Flow

```mermaid
flowchart LR
    A["Student's selected path/skill level"] --> B["phase2_generate_project.php\ncalls AI Service /phase2/generate"]
    B --> C["Ollama-generated project brief"]
    C --> D["Student writes code locally"]
    D --> E["phase2_submit.php /\nphase2_submit_project.php\nZIP upload"]
    E --> F["lib/zip_safety.php\nqoyne_safe_zip_extract()"]
    F --> G["grader_v2.py\nsandboxed execution + static analysis"]
    G --> H["Score + evidence trail"]
    H --> I["phase2_status.php\nresult shown to student"]
    H --> J["Company review (aggregate)\ncompany_phase2_review_submit.php"]
```

## Generation

`phase2_generate_project.php` (and `phase2_get_or_create_project.php`, which avoids regenerating a project the student already has) call the AI service's `/phase2/generate` endpoint, backed by the self-hosted Ollama `llama3.2:3b` model. The brief is tailored to the student's selected path and current skill signal, not drawn from a fixed bank of projects.

## Submission safety

Every ZIP submission passes through `lib/zip_safety.php`'s `qoyne_safe_zip_extract()` before anything inside it is trusted:

- Path-traversal entries (`..`) are rejected.
- Absolute-path entries are rejected.
- Entries named `.htaccess`, `.htpasswd`, or `web.config` are rejected.
- Entries containing a NUL byte in their name are rejected.
- **The entire archive is rejected if any single entry fails any of the above** — there is no partial-extraction fallback that could silently drop a malicious file while extracting the rest.

## Grading — evidence, not opinion

See [Grading Architecture](../../README.md#grading-architecture) in the root README for the full mechanism shared with Phase 3. In short: the submission runs in a sandboxed local PHP process (`open_basedir`-restricted, with `exec`/`shell_exec`/`system`/`proc_open`/etc. disabled), static analysis runs (lint + semgrep), and the resulting score can only be **capped down** by what's actually observed — a crash, a lint failure, a missing README, too few files. The model's own stated assessment never raises the score above what the evidence supports.

## Interactive code execution vs. project grading

Phase 2 also includes interactive coding exercises that need to actually execute arbitrary student code for immediate feedback (distinct from grading a full multi-file submission). Those route through **Judge0** instead of the `grader_v2.py` sandbox — see [Judge0 Integration](../../README.md#judge0-integration).

## Company visibility

Companies don't grade Phase 2 individually — they review outcomes in aggregate via `company_phase2_review_submit.php`, `company_phase2_download.php`, and `company_phase2_queue.php`. Phase 2 remains an individual exercise; team dynamics begin in Phase 3.

## Endpoints involved

`phase2_generate_project.php`, `phase2_get_or_create_project.php`, `phase2_submit.php`, `phase2_submit_project.php`, `phase2_status.php`, `judge0_run.php`, `student_code_submit.php`, `company_phase2_review_submit.php`, `company_phase2_download.php`, `company_phase2_queue.php`.

## Related documents

- [Grading Architecture](../../README.md#grading-architecture)
- [AI Architecture](../architecture/ai-architecture.md)
- [Phase 3](phase3.md)
