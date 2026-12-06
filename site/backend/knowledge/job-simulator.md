---
topic: job-simulator
title: AI Job Simulator
keywords: job simulator, ai simulator, simulation, readiness, verdict, cv, github link, career matching, skill match
related_files: job_simulator.php, job_simulator_report.php
---

# AI Job Simulator

`job_simulator.php` runs a role-readiness simulation. The student chooses a target role, optionally uploads a CV and adds a GitHub/project link, then starts the analysis.

## Real inputs (exact form fields)
- **Target Role** — a dropdown with: Machine Learning Engineer, Full Stack Developer, Pentester, Algorithm Engineer.
- **CV upload** — accepts PDF, DOC, DOCX.
- **GitHub / Project Link** — a plain text URL field, not an OAuth connection (see the GitHub topic for details).

## What happens after clicking "Start Analysis"
The flow calls a sequence of backend steps (start → upload CV → add project → analyze), then redirects the student to `job_simulator_report.php?simulation_id=...` to see the actual results. The results are never shown back on `job_simulator.php` itself — that page is always a "before analysis" state.

## What the report page shows
`job_simulator_report.php` explains the result through: an overall score, a verdict (e.g. "Ready" or "Not Ready"), strengths, weaknesses, and a skill/role match breakdown (CV score, project score, skill match score, progress score). "Not Ready" means the current evidence doesn't yet meet the target role's expectations — the fix is to improve the CV, project links, or skills shown, then run the simulation again.

## What this assistant cannot do
This assistant cannot see whether a specific student has already run a simulation or what their score was — it can only explain how the feature works.
