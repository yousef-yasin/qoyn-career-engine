# QOYN Phase 3 — MASTER PRODUCT & IMPLEMENTATION SPECIFICATION

## 0. Purpose of this document

This document is the **single source of truth for QOYN Phase 3**.

It defines exactly what Phase 3 must do, what the company provides, what the AI does, what the students receive, how students collaborate, how GitHub is created and used, how tasks are assigned, how submissions work, how companies review work, how AI assists evaluation, and what is finally shown to the company and students.

**Implementation rule:** Claude/Codex/developers MUST read this document before changing Phase 3. Do not implement isolated screens or endpoints without checking the complete flow described here.

The goal is not merely to create a task-assignment system. The goal is to create a **company-like project simulation** in which a company provides a real-world project and a student team receives enough context, requirements, documentation, tasks, dependencies, repository structure, acceptance criteria, and evaluation rules to actually build the project collaboratively.

---

# 1. THE CORE IDEA

The Phase 3 experience must work like this:

```text
COMPANY
  ↓
Creates a real-world project
  ↓
Provides project title + description + business goal + optional constraints
  ↓
AI PROJECT ARCHITECT
  ↓
Understands the complete project
  ↓
Creates:
  - complete project specification
  - business requirements
  - functional requirements
  - non-functional requirements
  - system modules
  - architecture
  - technology expectations
  - roles needed
  - role responsibilities
  - dependencies
  - task breakdown
  - acceptance criteria
  - deliverables
  - testing requirements
  ↓
QOYN PROJECT PACKAGE
  ↓
Students receive:
  - COMPLETE PROJECT BRIEF
  - REQUIREMENTS
  - ARCHITECTURE
  - TEAM STRUCTURE
  - THEIR ROLE
  - THEIR TASKS
  - TASK DETAILS
  - ACCEPTANCE CRITERIA
  - DEPENDENCIES
  - EXPECTED OUTPUT
  - HOW THEIR WORK CONNECTS TO OTHER STUDENTS
  - GITHUB REPOSITORY
  ↓
STUDENTS COLLABORATE
  ↓
Shared GitHub repository
  - branches
  - commits
  - pull requests
  - integration
  - documentation
  ↓
STUDENT SUBMISSIONS
  ↓
Company review
  ↓
AI-assisted evaluation
  ↓
Final project report
```

---

# 2. WHAT THE COMPANY ACTUALLY DOES

The company must NOT be required to write a university-level SRS.

The company should provide a relatively simple project description.

Example:

> Build a web platform for a cafeteria that allows customers to browse the menu, place orders, pay online, track orders, and allows administrators to manage products, inventory, orders, and reports.

The company may optionally provide:

- business goal
- target users
- required technology
- deadline
- constraints
- expected integrations
- preferred skills
- security requirements
- acceptance criteria
- company acceptance requirements

The company should NOT need to manually divide the project into 30 technical tasks.

That is the responsibility of QOYN's AI Project Architect.

---

# 3. EXAMPLE COMPANY PROJECT

## Company input

### Project title

Cafeteria Management & Online Ordering Platform

### Short description

Build a modern web application for a university cafeteria. Students can browse meals, customize orders, pay online, and track their order status. Cafeteria employees can manage orders and inventory. Administrators can manage users, products, prices, reports, and system configuration.

### Optional business goals

- Reduce queue time.
- Digitize ordering.
- Improve order tracking.
- Reduce manual inventory work.
- Provide management reports.

### Optional constraints

- Web application.
- Responsive design.
- Secure authentication.
- REST API.
- Relational database.
- Payment integration should be designed using a provider abstraction.
- System should be deployable.

That is enough for the company.

QOYN does the detailed engineering decomposition.

---

# 4. AI PROJECT ARCHITECT

The AI Architect is the central intelligence of Phase 3.

Its job is NOT simply:

> "Create some tasks."

Its job is:

> Understand the entire project as if it were a software engineering lead receiving a project from a company, then transform the project into a coherent executable team project.

The AI must reason about:

1. Business goal.
2. Actors.
3. User journeys.
4. Functional requirements.
5. Non-functional requirements.
6. System boundaries.
7. Modules.
8. Data.
9. APIs.
10. Security.
11. UI.
12. Backend.
13. Database.
14. AI/ML components if required.
15. Testing.
16. Deployment.
17. Documentation.
18. Dependencies.
19. Team roles.
20. Task ownership.
21. Integration points.
22. Acceptance criteria.

---

# 5. AI MUST UNDERSTAND THE COMPLETE PROJECT BEFORE DIVIDING IT

The AI must first construct a project model.

Conceptually:

```text
PROJECT
├── Business Goal
├── Users / Actors
├── Requirements
│   ├── Functional
│   └── Non-Functional
├── Modules
├── Data Model
├── APIs
├── UI
├── Security
├── Integrations
├── Testing
├── Deployment
└── Documentation
```

Only after this model exists should tasks be generated.

---

# 6. REQUIREMENTS GENERATION

Every project must have understandable requirements.

## Functional requirements

Examples:

FR-01 — User Registration

The system shall allow a new customer to create an account using email and password.

FR-02 — Browse Menu

The system shall allow customers to browse available cafeteria products.

FR-03 — Create Order

The system shall allow customers to add products to a cart and submit an order.

FR-04 — Order Tracking

The system shall allow customers to view the current status of their order.

FR-05 — Product Management

The administrator shall be able to create, edit, deactivate, and update cafeteria products.

## Non-functional requirements

Examples:

NFR-01 — Security

Passwords must never be stored in plaintext.

NFR-02 — Performance

Normal API requests should respond within an acceptable target under the defined test load.

NFR-03 — Usability

The customer interface must be responsive.

NFR-04 — Reliability

The system should handle failed requests without corrupting order data.

---

# 7. REQUIREMENTS MUST BE TRACEABLE

Every task must connect to one or more requirements.

Example:

```text
FR-03 Create Order
       ↓
MOD-04 Order Management
       ↓
TASK-BE-004
       ↓
Fullstack Developer
       ↓
Acceptance Criteria
       ↓
Tests
       ↓
Submission
       ↓
Review
```

The system must avoid orphan tasks that cannot be explained in terms of the project.

---

# 8. ROLE GENERATION

The AI determines which roles are actually necessary.

Possible roles:

- Fullstack Developer
- Backend Developer
- Frontend Developer
- Database Administrator
- UI/UX Designer
- Machine Learning Engineer
- Data Engineer
- DevOps Engineer
- QA Engineer
- Cybersecurity / Penetration Tester
- Mobile Developer
- AI Engineer
- Technical Writer

The AI MUST NOT create unnecessary roles.

For example, a normal cafeteria website should not automatically receive an ML Engineer just because QOYN supports ML roles.

If the project has no meaningful ML component:

```text
ML Engineer = NOT REQUIRED
```

---

# 9. TEAM STRUCTURE

Example cafeteria project:

```text
TEAM
├── Fullstack Developer
├── Database Administrator
├── UI/UX Designer
└── QA / Security Engineer
```

If the project includes recommendation AI:

```text
TEAM
├── Fullstack Developer
├── Database Administrator
├── ML Engineer
├── UI/UX Designer
└── QA / Security Engineer
```

---

# 10. ROLE DESCRIPTION

Every student receives a role explanation.

Example:

## Fullstack Developer

### Your responsibility

You are responsible for implementing the application's frontend and backend integration.

### You must understand

- application architecture
- API structure
- authentication
- database interaction
- frontend flows
- error handling
- integration with other team members

### You are NOT responsible for

- designing the entire database alone
- producing ML models unless assigned
- security penetration testing unless assigned

### Your work affects

- frontend
- backend
- database
- authentication
- order management

---

# 11. TASK GENERATION

A task is NOT:

> "Build backend."

That is too vague.

A task must be executable.

Each task should contain:

- task code
- title
- role
- purpose
- context
- exact objective
- requirements covered
- module
- dependencies
- inputs
- expected implementation
- expected output
- files/components likely affected
- API requirements where relevant
- database requirements where relevant
- UI requirements where relevant
- security requirements where relevant
- tests
- acceptance criteria
- definition of done
- integration notes
- estimated complexity
- priority

---

# 12. EXAMPLE OF A GOOD TASK

## Task Code

BE-ORD-001

## Title

Implement Order Creation API

## Role

Fullstack Developer

## Purpose

Allow authenticated customers to create an order from their cart.

## Related Requirements

- FR-03 Create Order
- NFR-01 Security
- NFR-04 Reliability

## Depends on

- DB-ORD-001 Order schema
- AUTH-001 Authentication

## What you must build

Implement:

```text
POST /api/orders
```

The endpoint must:

1. Verify authentication.
2. Validate the request.
3. Validate product availability.
4. Calculate the order total.
5. Create the order.
6. Create order items.
7. Return the created order.
8. Handle database failure safely.

## Expected request

```json
{
  "items": [
    {
      "product_id": 10,
      "quantity": 2
    }
  ]
}
```

## Expected result

```json
{
  "order_id": 125,
  "status": "PENDING",
  "total": 4.50
}
```

## Acceptance criteria

- Unauthenticated users cannot create orders.
- Invalid product IDs are rejected.
- Quantity must be positive.
- Out-of-stock products cannot be ordered.
- Total is calculated server-side.
- Order and order items are stored atomically.
- API returns appropriate errors.
- Automated tests cover success and failure cases.

## Definition of Done

The task is complete only when:

- implementation exists
- tests pass
- documentation is updated
- code is committed
- branch is pushed
- PR is opened
- required checks pass

---

# 13. THE STUDENT MUST NOT RECEIVE ONLY THE TASK

This is one of the most important Phase 3 requirements.

When a student opens their project, they should NOT see:

> "Build API."

They should see a complete project package.

---

# 14. STUDENT PROJECT PACKAGE

Every student should receive something equivalent to:

```text
PROJECT_PACKAGE/
│
├── 00_PROJECT_OVERVIEW.md
├── 01_BUSINESS_CONTEXT.md
├── 02_REQUIREMENTS.md
├── 03_SYSTEM_ARCHITECTURE.md
├── 04_TEAM_STRUCTURE.md
├── 05_TECHNOLOGY_STACK.md
├── 06_DATA_MODEL.md
├── 07_API_SPECIFICATION.md
├── 08_UI_FLOWS.md
├── 09_TESTING_STRATEGY.md
├── 10_SECURITY_REQUIREMENTS.md
├── 11_GITHUB_WORKFLOW.md
│
├── MY_ROLE/
│   ├── ROLE_GUIDE.md
│   ├── MY_TASKS.md
│   ├── TASK_001.md
│   ├── TASK_002.md
│   ├── DEPENDENCIES.md
│   ├── ACCEPTANCE_CRITERIA.md
│   └── DEFINITION_OF_DONE.md
│
└── PROJECT_MAP.md
```

The exact physical implementation may differ, but the information must exist.

---

# 15. PROJECT OVERVIEW DOCUMENT

The student must be able to answer:

- What are we building?
- Why are we building it?
- Who uses it?
- What problem does it solve?
- What are the major features?
- What are the major modules?
- What technologies are expected?
- What is my team's responsibility?
- How does my work fit into the complete system?

---

# 16. PROJECT MAP

The student should receive a visual/logical map:

```text
Customer
   ↓
Web UI
   ↓
Frontend
   ↓
REST API
   ↓
Business Logic
   ↓
Database

Admin
   ↓
Admin Dashboard
   ↓
REST API
   ↓
Database

Payment Provider
   ↓
Payment Service
   ↓
Order Service
```

This helps the student understand the whole system instead of blindly implementing a task.

---

# 17. ROLE-SPECIFIC VIEW

When Student A logs in:

```text
YOUR ROLE:
Fullstack Developer
```

They can still see the whole project.

But the system highlights:

```text
YOUR RESPONSIBILITIES
├── Authentication integration
├── Order APIs
├── Customer frontend
└── Admin order integration
```

---

# 18. TASK VIEW

A student's task page should contain:

### 1. Why this task exists

Explain the business reason.

### 2. What you are building

Explain the technical objective.

### 3. Where it fits

Show the module and architecture location.

### 4. What you need before starting

Dependencies.

### 5. Step-by-step implementation guidance

Example:

```text
Step 1 — Review database schema.
Step 2 — Review authentication flow.
Step 3 — Create endpoint.
Step 4 — Validate request.
Step 5 — Implement business logic.
Step 6 — Persist data.
Step 7 — Add error handling.
Step 8 — Add tests.
Step 9 — Update documentation.
Step 10 — Create PR.
```

### 6. How to verify

Provide concrete tests.

### 7. What counts as done

Acceptance criteria.

---

# 19. STUDENTS MUST UNDERSTAND DEPENDENCIES

Example:

```text
Database task
      ↓
Order API
      ↓
Frontend Order Page
      ↓
End-to-End Testing
```

If the database student has not finished their schema, the backend student should understand what is blocked.

The UI student should understand what API contract they depend on.

---

# 20. SHARED GITHUB REPOSITORY

The intended experience is one project repository shared by the team.

Example:

```text
github.com/company/cafeteria-platform
```

The repository belongs to the project/team.

Students collaborate inside it.

---

# 21. GITHUB SETUP

After the company approves / launches the project, QOYN should create or provision the repository.

Example structure:

```text
cafeteria-platform/
│
├── README.md
├── docs/
├── frontend/
├── backend/
├── database/
├── tests/
├── deployment/
└── .github/
```

The exact structure must be adapted to the technology stack.

---

# 22. README

The generated README should explain:

- project purpose
- business context
- architecture
- setup
- environment variables
- running locally
- testing
- contribution workflow
- team responsibilities
- links to documentation

---

# 23. GITHUB COLLABORATION MODEL

Recommended flow:

```text
main
  ↑
Pull Request
  ↑
feature/task branch
  ↑
student work
```

Students should NOT directly destroy shared main.

Example:

```text
feature/BE-ORD-001
feature/DB-ORD-001
feature/UI-ORD-001
feature/QA-ORD-001
```

Task codes should be included in branch names where practical.

---

# 24. COMMITS

Students should use meaningful commits.

Bad:

```text
stuff
final
test
changes
```

Good:

```text
feat(BE-ORD-001): implement order creation endpoint
test(BE-ORD-001): add order validation tests
fix(BE-ORD-001): handle unavailable products
```

---

# 25. PULL REQUESTS

A PR should contain:

- task code
- summary
- implementation
- testing
- screenshots if relevant
- known limitations
- related requirements

Example:

```text
Task: BE-ORD-001

Implemented:
- POST /api/orders
- authentication validation
- stock validation
- transaction handling

Tests:
- valid order
- invalid product
- unauthorized request
- zero quantity
```

---

# 26. INTEGRATION

QOYN should make students aware that finishing their task is not the same as finishing the project.

A task may be:

```text
IMPLEMENTED
```

but still:

```text
NOT INTEGRATED
```

The complete project needs integration.

---

# 27. STUDENT SUBMISSION

A submission should reference:

- task
- GitHub repository / PR / commit
- optional deployed URL
- screenshots where relevant
- documentation
- testing evidence

The platform must associate the submission with the real student assignment.

A student must not be able to submit a task assigned to another student.

---

# 28. SUBMISSION STATES

Suggested lifecycle:

```text
ASSIGNED
   ↓
IN_PROGRESS
   ↓
SUBMITTED
   ↓
UNDER_REVIEW
   ↓
REVIEWED
   ↓
PASS / NEEDS_FIX / FAIL
```

The actual database values must remain consistent with the existing Phase 3 implementation unless a migration is intentionally planned.

---

# 29. COMPANY REVIEW

The company is the authoritative source for the official task score.

Company reviewer can inspect:

- submitted code
- PR
- repository
- screenshots
- tests
- deployment
- documentation
- task acceptance criteria

Then provide:

```text
Score: 85
Decision: PASS
Feedback: ...
```

Allowed final decisions:

```text
PASS
FAIL
NEEDS_FIX
```

---

# 30. AI EVALUATION

AI is an assistant, not the authoritative source of truth for a real company score.

The AI can:

- summarize work
- compare implementation with requirements
- identify likely issues
- analyze code
- analyze screenshots where supported
- identify missing acceptance criteria
- recommend improvements
- generate a draft evaluation

But the system must never allow AI to invent a real score for work that was not submitted.

---

# 31. NO-SUBMISSION RULE

This rule is mandatory.

If:

```text
phase3_task_submissions
```

contains no submission for a real project task:

```json
{
  "status": "NO_SUBMISSION",
  "score": null,
  "key_issues": [],
  "recommended_actions": []
}
```

The AI cannot override this.

The server must enforce it.

---

# 32. REAL SUBMISSION RULE

If a task has a real submission and a real company review:

```json
{
  "status": "PASS",
  "score": 85
}
```

The final report must preserve the authoritative real score.

AI must not replace:

```text
85
```

with:

```text
91
```

or any other invented number.

---

# 33. FINAL REPORT

The company should eventually receive a report containing:

## Executive Summary

What was built and what happened.

## Overall Readiness

Example:

```text
READY
```

or

```text
NOT_READY
```

## Highlights

Important successful parts.

## Risks

Known risks.

## Missing Parts

Requirements or work that remain incomplete.

## Task Breakdown

For every real task:

```text
Task
Role
Status
Score
Issues
Recommended Actions
```

## Next Steps

What the team should do next.

---

# 34. IMPORTANT: REPORT MUST REFLECT REAL DATA

The report must be generated from:

```text
PROJECT
+
REAL TASKS
+
REAL ASSIGNMENTS
+
REAL SUBMISSIONS
+
REAL REVIEWS
```

Not merely from an AI-generated story.

---

# 35. AI CONTEXT DESIGN

Avoid dumping the same data into the prompt multiple times.

Bad:

```text
architect
tasks_json
match_json
tasks
assignments
```

when all contain duplicated task information.

This can overwhelm small local models and cause them to copy the wrong structure.

Prefer a clean normalized payload:

```json
{
  "project": {
    "id": 12,
    "title": "...",
    "description": "...",
    "status": "..."
  },
  "requirements": [],
  "modules": [],
  "tasks": [],
  "assignments": [],
  "submissions": [],
  "reviews": []
}
```

---

# 36. AI OUTPUT VALIDATION

Never trust raw LLM output.

The backend must validate:

- JSON validity
- object structure
- required fields
- field types
- task codes
- task existence
- status values
- score ranges
- submission existence
- score fidelity

If AI output is malformed, the system must fail safely.

---

# 37. LLM OUTPUT NORMALIZATION

Small local models may sometimes return:

```json
"highlights": ""
```

instead of:

```json
"highlights": []
```

or:

```json
"missing_parts": "No submissions were received."
```

Instead of:

```json
"missing_parts": [
  "No submissions were received."
]
```

Defensive normalization may convert these safe cases.

But normalization must NOT invent facts.

---

# 38. ARCHITECT OUTPUT CONTRACT

The Architect should generate a structured project model.

Conceptually:

```json
{
  "project": {},
  "requirements": [],
  "modules": [],
  "architecture": {},
  "roles": [],
  "tasks": [],
  "dependencies": [],
  "acceptance_criteria": [],
  "testing_requirements": [],
  "deliverables": []
}
```

Every task should have a stable task code.

Example:

```text
DB-001
BE-001
FE-001
ML-001
QA-001
SEC-001
```

---

# 39. TASK QUALITY RULES

A task is invalid if it is:

- too broad
- ambiguous
- impossible to verify
- unrelated to requirements
- missing expected output
- missing acceptance criteria
- missing dependencies where dependencies exist
- duplicated without reason
- assigned to an irrelevant role

---

# 40. TASK GRANULARITY

Avoid:

```text
Build the whole backend.
```

Prefer:

```text
BE-AUTH-001 Implement registration endpoint
BE-AUTH-002 Implement login endpoint
BE-AUTH-003 Implement JWT authentication middleware
BE-ORD-001 Implement order creation
BE-ORD-002 Implement order retrieval
BE-ORD-003 Implement order status update
```

But do not over-fragment the project into meaningless 5-minute tasks.

---

# 41. TASK FLOOR

Each required role should receive enough meaningful work.

If the system has an existing role-task floor/backfill mechanism, it must remain compatible with the new architecture.

The AI should not generate a role with zero meaningful work.

---

# 42. UNFILLED ROLES

If Auto Assign cannot find enough eligible students:

```text
Role = UNFILLED
```

This must be shown honestly.

Do not fabricate students.

Do not assign students below required eligibility merely to make the project look complete.

---

# 43. STUDENT ELIGIBILITY

Assignment should consider:

- required role
- skills
- project eligibility
- coins / eligibility rules already defined by QOYN
- availability if implemented
- team constraints

The existing matching logic remains authoritative unless deliberately redesigned.

---

# 44. COMPLETE STUDENT EXPERIENCE

When the student enters the project, they should see something like:

```text
CAFETERIA PLATFORM
━━━━━━━━━━━━━━━━━━━━━━━━

What are we building?
A complete online cafeteria ordering platform.

Why?
Reduce queues and digitize cafeteria operations.

Team:
4 students

Architecture:
Frontend → API → Services → Database

Your Role:
Fullstack Developer

Your Responsibilities:
✓ Customer ordering
✓ Order APIs
✓ Authentication integration

Your Tasks:
1. BE-AUTH-001
2. BE-ORD-001
3. BE-ORD-002

Blocked By:
DB-ORD-001

Depends On You:
FE-ORD-001

Repository:
github.com/company/cafeteria-platform

Current Progress:
██████░░░░ 60%

Next Action:
Start BE-ORD-001
```

---

# 45. TASK SCREEN EXPERIENCE

Example:

```text
BE-ORD-001
Implement Order Creation API

WHY:
Customers need a way to convert their cart into a real order.

BUSINESS REQUIREMENT:
FR-03

MODULE:
Order Management

DEPENDS ON:
DB-ORD-001
AUTH-001

YOU MUST:
1. Create endpoint
2. Validate authentication
3. Validate products
4. Calculate total
5. Create order
6. Create order items
7. Handle errors
8. Write tests

DONE WHEN:
✓ All acceptance criteria pass
✓ Tests pass
✓ PR created
✓ Documentation updated
```

The student should not have to guess what the task means.

---

# 46. PROJECT DOCUMENTATION SHOULD BE LIVING DOCUMENTATION

If the project architecture changes through approved work, documentation should be updateable.

Students should be encouraged to keep:

```text
README
API docs
Architecture
Database docs
Setup instructions
Testing instructions
```

consistent with the actual repository.

---

# 47. AI SHOULD EXPLAIN, NOT ONLY GENERATE

The AI Project Architect should generate explanations at multiple levels:

### Level 1 — Executive

Simple project overview.

### Level 2 — System

Architecture and modules.

### Level 3 — Team

Role responsibilities.

### Level 4 — Individual

Student tasks.

### Level 5 — Implementation

Step-by-step task instructions.

### Level 6 — Verification

How to know the task is complete.

This is critical for student understanding.

---

# 48. PROJECT COMPLETION

A project should not be considered complete simply because every task has a submission.

Completion should consider:

- task completion
- review status
- acceptance criteria
- integration
- tests
- documentation
- deployment if required
- unresolved risks
- company decisions

---

# 49. READINESS

Suggested interpretation:

## READY

The project has sufficient completed/reviewed work and no critical unresolved blockers.

## NOT_READY

The project has:

- missing submissions
- failed critical tasks
- unresolved blockers
- incomplete required modules
- critical security/testing issues

The final readiness decision must be based on actual data and explicit rules, not arbitrary LLM optimism.

---

# 50. COMPANY VIEW

The company should be able to see:

```text
Project
├── Overview
├── AI Architecture
├── Requirements
├── Team
├── Roles
├── Tasks
├── Progress
├── GitHub
├── Submissions
├── Reviews
└── Final Report
```

---

# 51. STUDENT VIEW

Student should see:

```text
My Projects
  ↓
Project Overview
  ↓
Complete Project Documentation
  ↓
Team
  ↓
My Role
  ↓
My Tasks
  ↓
GitHub
  ↓
Progress
  ↓
Submit Work
  ↓
Review Results
```

---

# 52. COMPANY → AI → STUDENTS CONTRACT

The complete contract is:

```text
Company says:
"We need X."

AI determines:
"To build X, these requirements/modules/components are needed."

AI creates:
"These roles and tasks are required."

QOYN gives students:
"Here is the complete project and exactly what you own."

Students build:
"Using the shared repository."

Company reviews:
"Here is what actually passed."

AI summarizes:
"Here is the evidence-based project report."

Server enforces:
"No fabricated submission or score."
```

---

# 53. WHAT MUST NEVER HAPPEN

The following are unacceptable:

### 1. Vague task

> "Build the website."

### 2. Student receives no project context

> "Implement endpoint X."

without explaining why.

### 3. AI invents a requirement

Requirements must originate from company input, derived system analysis, or clearly labeled assumptions.

### 4. AI invents a submission

Impossible.

### 5. AI invents a score

Impossible.

### 6. Student is assigned an unrelated task

Must be prevented by task/role consistency.

### 7. Two students unknowingly overwrite each other

Shared Git workflow must reduce this risk.

### 8. Project has no integration strategy

Not acceptable.

### 9. AI generates tasks without dependencies

Not acceptable when dependencies exist.

### 10. Company must manually engineer the entire project

Not the goal.

---

# 54. PHASE 3 TECHNICAL IMPLEMENTATION PRINCIPLES

Before modifying code, inspect:

```text
api/phase3/
lib/phase3/
ai-service/
database schema
frontend Phase 3 screens
authentication/session handling
GitHub integration if already present
```

Do not rewrite existing working functionality unnecessarily.

Prefer:

```text
existing working behavior
        +
new required behavior
        +
tests
```

instead of replacing everything.

---

# 55. BACKWARD COMPATIBILITY

Existing Phase 3 functionality must remain working:

- project creation
- architect generation
- task generation
- matching
- auto assignment
- student access
- task submission
- company review
- finalization
- final report

Any change must be regression-tested.

---

# 56. REQUIRED API FLOW

Conceptually:

```text
POST /phase3/project/create
        ↓
POST /phase3/architect
        ↓
persist project architecture/tasks
        ↓
POST /phase3/match
        ↓
POST /phase3/auto-assign
        ↓
generate student project package
        ↓
GitHub repository provisioning
        ↓
student collaboration
        ↓
task_submit
        ↓
partner_review_save
        ↓
finalize
        ↓
final_report
```

Actual endpoint names must follow the existing codebase.

Do not invent duplicate endpoints if equivalent existing endpoints already exist.

---

# 57. DATABASE AUTHORITY

The database is authoritative for:

- real project
- real tasks
- real assignments
- real submissions
- real reviews
- real scores
- real statuses

AI output is not database authority.

---

# 58. GITHUB AUTHORITY

Where GitHub integration exists, repository state is evidence of student work.

The platform should be able to associate:

```text
Student
→ Task
→ Branch/PR/Commit
→ Submission
→ Review
```

---

# 59. REQUIREMENT TRACEABILITY

Every important artifact should be traceable:

```text
Company Requirement
        ↓
System Requirement
        ↓
Module
        ↓
Task
        ↓
Student
        ↓
GitHub Work
        ↓
Submission
        ↓
Review
        ↓
Final Report
```

This is one of the most important concepts in the entire system.

---

# 60. EXAMPLE COMPLETE PROJECT

For the cafeteria project:

```text
COMPANY
"Cafeteria ordering platform"

AI
↓
Requirements:
FR-01 Authentication
FR-02 Menu
FR-03 Cart
FR-04 Orders
FR-05 Payment
FR-06 Tracking
FR-07 Admin
FR-08 Inventory
FR-09 Reports

AI
↓
Modules:
Auth
Menu
Cart
Order
Payment
Inventory
Admin
Reports

AI
↓
Roles:
Frontend
Backend/Fullstack
Database
QA/Security

AI
↓
Tasks:
AUTH-001
MENU-001
DB-001
ORDER-001
PAYMENT-001
ADMIN-001
QA-001
...

QOYN
↓
Creates student package

Students
↓
Clone repository
↓
Read project package
↓
Work on assigned tasks
↓
Push branches
↓
Open PRs
↓
Integrate

Company
↓
Reviews submissions

AI
↓
Produces evidence-based report

QOYN
↓
Shows final project state
```

---

# 61. HOW A STUDENT SHOULD FEEL

The target experience is:

> "I understand what the company wants."

then:

> "I understand the complete system."

then:

> "I understand my role."

then:

> "I understand exactly what I need to build."

then:

> "I know what I depend on."

then:

> "I know how to test it."

then:

> "I know how to submit it."

The student should NOT feel:

> "I received one random task and I have no idea how it fits."

---

# 62. HOW CLAUDE MUST IMPLEMENT THIS

Claude must follow this sequence.

## STEP 1 — AUDIT

Inspect the current Phase 3 implementation.

Produce:

```text
WHAT EXISTS
WHAT PARTIALLY EXISTS
WHAT IS MISSING
WHAT IS BROKEN
WHAT MUST CHANGE
```

Do not code immediately.

## STEP 2 — MAP EXISTING DATA

Identify:

- project tables
- task tables
- assignment tables
- submission tables
- review tables
- final report tables
- relevant APIs
- frontend screens
- AI prompts
- GitHub integration

## STEP 3 — MAP CURRENT FLOW

Document:

```text
Company creates project
→ AI
→ tasks
→ matching
→ assignment
→ student
→ submission
→ review
→ final report
```

## STEP 4 — GAP ANALYSIS

Compare the implementation against this document.

Create a checklist.

## STEP 5 — IMPLEMENT FOUNDATION

Implement the project model and required data structures.

## STEP 6 — IMPLEMENT AI ARCHITECT

Make sure the AI creates:

- requirements
- modules
- architecture
- roles
- tasks
- dependencies
- acceptance criteria
- deliverables

## STEP 7 — IMPLEMENT STUDENT PACKAGE

Generate complete project documentation.

## STEP 8 — IMPLEMENT ROLE/TASK EXPERIENCE

Student must see complete context + individual responsibilities.

## STEP 9 — IMPLEMENT GITHUB FLOW

Provision/configure shared repository where supported.

## STEP 10 — IMPLEMENT SUBMISSION

Connect submission to task and repository evidence.

## STEP 11 — IMPLEMENT REVIEW

Company review remains authoritative.

## STEP 12 — IMPLEMENT FINAL REPORT

AI summarizes real evidence.

## STEP 13 — VALIDATE

Test:

- all-unsubmitted
- partially submitted
- fully submitted
- mixed PASS/FAIL/NEEDS_FIX
- missing roles
- unfilled roles
- duplicate clicks
- invalid task ownership
- invalid project ownership
- malformed AI JSON
- AI hallucinated score
- AI omitted task
- GitHub failure
- partial project data

---

# 63. REQUIRED TEST SCENARIOS

### Scenario A — No submissions

Expected:

```text
All real tasks:
NO_SUBMISSION
score=null
```

### Scenario B — One reviewed submission

Expected:

```text
Submitted task:
real score/status

Other tasks:
NO_SUBMISSION/null
```

### Scenario C — Multiple reviewed submissions

Each score must exactly match the authoritative review.

### Scenario D — AI invents score

Server overrides it.

### Scenario E — AI omits task

Server reconstructs the real task state.

### Scenario F — AI returns malformed JSON

Safe fallback.

### Scenario G — Student submits another student's task

Reject.

### Scenario H — Partner reviews another company's project

Reject.

### Scenario I — Auto Assign clicked twice

No duplicate team/member/task assignment records.

### Scenario J — Role cannot be filled

Role remains UNFILLED honestly.

---

# 64. UI QUALITY

Phase 3 should feel like a professional platform, not a raw database interface.

Student UI should emphasize:

- project understanding
- clear hierarchy
- progress
- role
- next action
- dependencies
- GitHub
- tasks
- submission

Company UI should emphasize:

- project status
- team
- requirements
- progress
- evidence
- reviews
- risks
- final report

---

# 65. THE MOST IMPORTANT PRODUCT RULE

QOYN is not supposed to merely tell students:

> "Here is your task."

QOYN should tell them:

> "Here is the company problem, here is the complete system we are building, here is why it exists, here is how all parts connect, here is your responsibility, here is exactly what you must build, here is what other students depend on, here is how you verify it, here is how you collaborate, and here is how your work will be evaluated."

That is the intended Phase 3 experience.

---

# 66. FINAL DEFINITION OF DONE FOR PHASE 3

Phase 3 is considered complete only when:

- Company can create a project with a simple real-world description.
- AI can understand and decompose it.
- Requirements are generated and traceable.
- Modules are generated.
- Architecture is understandable.
- Required roles are identified.
- Tasks are specific and actionable.
- Tasks contain acceptance criteria.
- Dependencies are represented.
- Students receive the complete project context.
- Students receive role-specific documentation.
- Students receive detailed task instructions.
- Students understand how their work connects to the team.
- A shared GitHub workflow exists where supported.
- Students can work collaboratively.
- Students can submit only their real assigned work.
- Companies can review submissions.
- Official scores come from real review data.
- AI cannot fabricate scores for unsubmitted tasks.
- Final reports reflect real database evidence.
- No-submission tasks always show `NO_SUBMISSION` and `score=null`.
- Existing Phase 3 functionality remains intact.
- Regression tests pass.
- The system is understandable to a student without requiring the student to reverse-engineer the architecture.

---

# 67. IMPLEMENTATION COMMAND TO CLAUDE

When this document is provided to Claude, use the following instruction:

> Treat `PHASE3_MASTER_SPECIFICATION.md` as the source of truth for the complete QOYN Phase 3 product behavior.
>
> Do not jump directly into coding.
>
> First audit the existing Phase 3 codebase and compare it against this specification.
>
> Produce a detailed gap analysis covering backend, database, AI service/prompts, frontend, student experience, company experience, GitHub integration, submission flow, review flow, finalization, validation, and testing.
>
> Then implement the missing functionality incrementally.
>
> Preserve existing working behavior.
>
> Do not replace working Phase 3 functionality unnecessarily.
>
> Every implementation decision must map back to a requirement in this document.
>
> After every major implementation stage, run syntax checks and targeted tests.
>
> Before declaring Phase 3 complete, run the complete end-to-end flow:
>
> Company project creation
> → AI architecture
> → requirements
> → modules
> → roles
> → tasks
> → student project package
> → assignment
> → GitHub workflow
> → student submission
> → company review
> → AI-assisted final report
> → final validation.
>
> Explicitly test no-submission, partial-submission, mixed-review, invalid-AI-output, ownership, idempotency, and unfilled-role cases.
>
> Do not claim completion based only on code compilation. Verify the real browser/API/database flow.

---

# 68. FINAL PRODUCT VISION

The finished Phase 3 should make a company feel like:

> "I gave QOYN a real project."

And make the student feel like:

> "I joined a real software team."

The company provides the problem.

QOYN's AI transforms the problem into an executable engineering project.

Students understand the entire project.

Each student receives precise ownership.

The team collaborates through a shared repository.

The company reviews actual work.

The AI analyzes and summarizes evidence.

The server protects the integrity of the evaluation.

That is the intended Phase 3.


---

# 18. ADAPTIVE COMPANY INPUT → AI DEPTH ENGINE

## 18.1 Core Principle

Phase 3 MUST NOT treat the company's initial project description as the complete specification.

The company may start with only a short description such as:

> "Build a cafeteria ordering website."

The AI must understand that this is only the starting point.

As the company provides additional information, the AI must continuously improve the project specification, task breakdown, documentation, dependencies, acceptance criteria, and student guidance.

The rule is:

**More useful company information → deeper project understanding → more precise project structure → more precise student tasks.**

The AI must never invent company-specific facts merely because the company did not provide them.

Unknown information must be explicitly represented as:

- `UNKNOWN`
- `NOT_SPECIFIED`
- `REQUIRES_COMPANY_CONFIRMATION`

The AI may propose reasonable options, but proposals MUST be clearly labeled as assumptions/recommendations and MUST NOT silently become authoritative requirements.

---

## 18.2 Company Input Levels

The project creation flow should support progressively richer information.

### Level 1 — Basic Project Idea

Minimum:

- Project title
- Short description
- Company/project objective

Example:

```text
Title:
Cafeteria Ordering Platform

Description:
A web application that allows university students to order food
from the campus cafeteria.
```

At this level the AI should produce:

- initial project understanding
- initial problem statement
- preliminary stakeholders
- preliminary modules
- preliminary roles
- preliminary task decomposition
- questions that the company should answer

The output MUST be marked as:

`SPECIFICATION_COMPLETENESS = LOW`

The AI must NOT pretend that the project is fully specified.

---

## 18.3 Level 2 — Business Requirements

The company can add:

- target users
- business goals
- business rules
- expected workflow
- problems being solved
- constraints
- success criteria
- supported platforms
- expected scale

Example:

```text
Users:
Students, cafeteria employees, administrators.

Business goal:
Reduce waiting time and allow students to order before arriving.

Business rule:
Students can cancel an order only before preparation starts.

Expected scale:
Approximately 5,000 students.
```

The AI must update:

- stakeholder model
- business requirements
- functional requirements
- non-functional requirements
- user journeys
- modules
- role requirements
- task dependencies
- acceptance criteria
- testing requirements

`SPECIFICATION_COMPLETENESS = MEDIUM`

---

## 18.4 Level 3 — Technical Requirements

The company can specify:

- frontend technology
- backend technology
- database
- hosting
- APIs
- authentication
- payment provider
- cloud provider
- deployment environment
- security requirements
- performance requirements
- coding standards
- repository rules
- CI/CD requirements

Example:

```text
Frontend:
React

Backend:
Node.js + Express

Database:
PostgreSQL

Authentication:
JWT

Deployment:
Docker

Repository:
GitHub
```

The AI must use these constraints when generating tasks.

For example:

It MUST NOT generate:

> "Implement the backend using Laravel"

when the company explicitly selected Node.js.

Company-provided technical constraints are authoritative unless the company changes them.

---

## 18.5 Level 4 — Detailed Functional Requirements

The company may provide detailed requirements such as:

```text
Student:
- Register
- Login
- Browse menu
- Filter meals
- Add items to cart
- Place order
- Track order
- Cancel order before preparation

Cafeteria employee:
- View incoming orders
- Accept order
- Start preparation
- Mark order ready

Admin:
- Manage users
- Manage meals
- View reports
```

The AI must transform these into a structured requirements model.

For every requirement:

```text
Requirement ID
Title
Description
Actor
Preconditions
Main Flow
Alternative Flows
Business Rules
Inputs
Outputs
Dependencies
Acceptance Criteria
Priority
Related Tasks
```

---

## 18.6 Level 5 — Company Documents

The company may provide supporting files such as:

- PDF documents
- Existing requirements
- Product specifications
- API documentation
- Database schemas
- Architecture diagrams
- UI screenshots
- Wireframes
- Excel sheets
- CSV datasets
- Existing code
- GitHub repository
- Brand guidelines
- Security policies

The AI should ingest and analyze these materials when supported by the platform.

The AI must distinguish between:

### Authoritative Information

Directly supplied by the company.

### Derived Information

Information logically derived from company requirements.

### Recommendation

AI-generated suggestion that requires company confirmation.

### Unknown

Information that cannot be determined.

This distinction MUST be visible internally and, where useful, to the company.

---

# 19. PROJECT UNDERSTANDING MUST BE INCREMENTAL

The AI must maintain a structured project knowledge model.

Example:

```json
{
  "project_understanding": {
    "business_goal": [],
    "target_users": [],
    "stakeholders": [],
    "functional_requirements": [],
    "non_functional_requirements": [],
    "business_rules": [],
    "technical_constraints": [],
    "integrations": [],
    "security_requirements": [],
    "performance_requirements": [],
    "ui_requirements": [],
    "data_requirements": [],
    "deployment_requirements": [],
    "testing_requirements": [],
    "open_questions": [],
    "assumptions": [],
    "recommendations": []
  }
}
```

Every new company input must update this knowledge model.

The AI MUST NOT regenerate the project blindly from zero every time.

Instead:

```text
Existing Project Knowledge
        +
New Company Information
        ↓
Change Detection
        ↓
Knowledge Update
        ↓
Impact Analysis
        ↓
Affected Requirements
        ↓
Affected Modules
        ↓
Affected Roles
        ↓
Affected Tasks
        ↓
Affected Documentation
```

---

# 20. CHANGE IMPACT ANALYSIS

Whenever the company changes or adds information, the AI must determine what is affected.

Example:

Company initially says:

> "The system supports cash payments."

Later:

> "We also want online payment using Stripe."

The AI must identify:

### New/Changed Requirements

- Online payment
- Payment confirmation
- Payment failure handling
- Refund handling

### Affected Modules

- Checkout
- Payment service
- Order service
- Notification service
- Admin dashboard

### Affected Roles

- Full Stack Developer
- Backend Developer
- Security Engineer
- QA Engineer

### New Tasks

Examples:

```text
Implement Stripe payment integration.

Implement payment webhook handling.

Implement failed-payment flow.

Implement refund flow.

Add payment security validation.

Add payment integration tests.
```

### Documentation Changes

The project documentation must also be updated.

### Student Impact

Students whose tasks are affected MUST receive updated task information.

---

# 21. VERSIONED PROJECT SPECIFICATION

The project specification must behave like a versioned specification.

Example:

```text
Project Specification v1.0
Project Specification v1.1
Project Specification v1.2
```

Each company update should record:

```text
Version
Timestamp
Changed By
What Changed
Why It Changed
Affected Requirements
Affected Tasks
Affected Students
Impact Level
```

Example:

```text
v1.3

Change:
Added online payment using Stripe.

Impact:
HIGH

Affected modules:
Checkout
Payment
Order
Security

Affected roles:
Backend
Full Stack
Security
QA

Affected students:
Student A
Student B
Student C
```

---

# 22. REQUIREMENT → TASK TRACEABILITY

Every generated student task MUST be traceable back to a project requirement.

Example:

```text
REQ-PAY-001
    ↓
MOD-PAYMENT
    ↓
ROLE-BACKEND
    ↓
TASK-BE-PAY-001
    ↓
Student A
```

The system must be able to answer:

> Why does this student have this task?

Answer:

```text
Because the task implements REQ-PAY-001,
which belongs to the Payment module.
```

This traceability is critical for company trust and final evaluation.

---

# 23. STUDENT DOCUMENT MUST REFLECT PROJECT DEPTH

The student must not receive only:

> "Build the payment API."

Instead, the generated package should contain:

## A. Project Overview

What the company is building.

## B. Business Problem

Why the company needs it.

## C. Users

Who will use it.

## D. Complete System

How all components interact.

## E. Architecture

High-level architecture.

## F. Modules

Every major module and its responsibility.

## G. Technology Stack

Technologies selected by the company.

## H. Requirements

Functional and non-functional requirements.

## I. Business Rules

Rules that must not be violated.

## J. Team Structure

Who is responsible for what.

## K. Student Role

The student's responsibility.

## L. Student Tasks

Exact assigned work.

## M. Dependencies

What must exist before the student can finish.

## N. Inputs/Outputs

What the task receives and produces.

## O. API Contracts

If applicable.

## P. Database Contracts

If applicable.

## Q. Acceptance Criteria

How the company will decide whether the task is correct.

## R. Definition of Done

What the student must complete before submission.

## S. Testing Requirements

What must be tested.

## T. GitHub Workflow

How the student contributes to the shared project.

---

# 24. TASK GENERATION MUST SCALE WITH AVAILABLE INFORMATION

The AI must not create the same generic task regardless of company input.

### Poor Input

```text
Build a cafeteria website.
```

Generated task:

```text
Build cafeteria ordering functionality.
```

This is insufficient.

Instead, the AI should ask:

```text
Who are the users?
Should users register?
Can users pay online?
Can orders be cancelled?
How does the cafeteria receive orders?
Should users track preparation?
Is there an admin dashboard?
What technologies are required?
Are there existing APIs?
What are the security requirements?
```

After the company answers, the task becomes progressively more precise.

### Rich Input

The final task might become:

```text
TASK-BE-ORDER-001

Title:
Implement Order Creation API

Requirement:
REQ-ORDER-003

Objective:
Allow authenticated students to create an order from their cart.

Endpoint:
POST /api/orders

Authentication:
JWT required.

Input:
{
  "items": [
    {
      "menu_item_id": 12,
      "quantity": 2
    }
  ],
  "payment_method": "CASH"
}

Validation:
- User must be authenticated.
- Menu item must exist.
- Menu item must be available.
- Quantity must be > 0.
- Cart cannot be empty.

Business Rules:
- Order starts in PENDING state.
- Student may cancel before preparation begins.
- Price must be calculated server-side.

Database:
orders
order_items
menu_items
users

Expected Response:
201 Created

Acceptance Criteria:
1. Valid order creates exactly one order.
2. Invalid menu item returns 400.
3. Unauthenticated request returns 401.
4. Server calculates final price.
5. Order starts as PENDING.
6. Order items are persisted correctly.

Tests:
- valid order
- empty cart
- invalid item
- unauthorized request
- quantity validation
- price manipulation attempt
```

This is the required quality level when sufficient company information exists.

---

# 25. AI SHOULD ASK QUESTIONS BEFORE FINALIZING TASKS

If critical information is missing, the AI should not silently guess.

It should generate a:

## Project Clarification Center

Example:

```text
Critical Questions

1. What payment provider should be used?
2. Should students be able to cancel orders?
3. What happens when a meal becomes unavailable?
4. Should the system support multiple cafeteria branches?
5. Is email notification required?
6. What is the expected number of concurrent users?
```

Questions should be prioritized:

### Critical

The answer changes architecture or task assignment.

### Important

The answer changes implementation details.

### Optional

The answer improves quality but does not block implementation.

---

# 26. COMPANY INPUT UI SHOULD BE PROGRESSIVE

The company should not be forced to fill a huge form immediately.

Recommended flow:

```text
Step 1
Basic Idea
    ↓
AI Understanding
    ↓
Step 2
Business Details
    ↓
AI Refinement
    ↓
Step 3
Functional Requirements
    ↓
AI Refinement
    ↓
Step 4
Technical Requirements
    ↓
AI Architecture
    ↓
Step 5
Documents / Files
    ↓
AI Deep Analysis
    ↓
Step 6
Review & Confirm
    ↓
Step 7
Generate Student Project Package
```

The company can stop at any point, but the system MUST display a completeness indicator.

Example:

```text
Project Understanding: 72%

Business Requirements: 90%
Technical Requirements: 65%
Functional Requirements: 84%
Security: 40%
Testing: 30%
Deployment: 20%

Critical Questions Remaining: 4
```

---

# 27. AI CONFIDENCE AND COMPLETENESS

The AI should internally track confidence/completeness.

Example:

```json
{
  "completeness": 78,
  "critical_unknowns": 3,
  "assumptions": 5,
  "confirmed_requirements": 42,
  "derived_requirements": 17,
  "recommendations": 8
}
```

This does NOT mean the AI should fabricate a mathematically precise confidence score.

It is a project-planning indicator, not a claim of truth.

---

# 28. COMPANY APPROVAL GATE

Before students receive the project package, the company MUST have an opportunity to review:

- Project overview
- Requirements
- Modules
- Architecture
- Roles
- Tasks
- Acceptance criteria
- Technologies
- Assumptions
- Open questions

The company can:

- Approve
- Edit
- Reject
- Request regeneration

Only after approval should the specification become:

`PROJECT_READY_FOR_STUDENTS`

---

# 29. TASK REGENERATION AFTER COMPANY CHANGES

If the company changes a critical requirement before students start:

```text
Company Change
      ↓
Impact Analysis
      ↓
Regenerate affected requirements
      ↓
Regenerate affected tasks
      ↓
Regenerate affected documentation
      ↓
Company Approval
      ↓
Publish new project version
```

The AI must NOT regenerate unrelated tasks unnecessarily.

---

# 30. AFTER STUDENTS START WORK

Once work has started, changes become more sensitive.

The system must distinguish:

### Non-breaking change

Example:

> Change button wording.

No task reassignment required.

### Task-level change

Example:

> Add validation rule.

Affected student receives an updated task.

### Architecture-level change

Example:

> Replace REST API with GraphQL.

This requires:

- impact analysis
- affected student identification
- task updates
- dependency review
- company confirmation
- project version update

The system must never silently invalidate student work.

---

# 31. GITHUB PROJECT INITIALIZATION

After company approval, Phase 3 should create or initialize the project repository.

Example:

```text
company-project-name/
│
├── README.md
├── PROJECT_SPECIFICATION.md
├── REQUIREMENTS.md
├── ARCHITECTURE.md
├── API.md
├── DATABASE.md
├── CONTRIBUTING.md
├── TESTING.md
├── docs/
├── src/
├── tests/
└── .gitignore
```

The exact structure depends on the project's technology.

The repository should contain the authoritative project documentation approved by the company.

---

# 32. STUDENT GITHUB EXPERIENCE

A student should be able to:

1. Open the project.
2. Read the project documentation.
3. Understand the complete system.
4. Find their role.
5. Find their tasks.
6. Create/use their branch.
7. Implement the task.
8. Test it.
9. Commit it.
10. Push it.
11. Create a Pull Request.
12. Reference the task ID.
13. Submit through QOYN.

Example:

```text
feature/TASK-BE-ORDER-001
```

Commit:

```text
feat(order): implement order creation API

Task: TASK-BE-ORDER-001
```

---

# 33. AI MUST NOT REPLACE THE COMPANY

The AI is responsible for:

- understanding
- organizing
- decomposing
- explaining
- recommending
- validating consistency
- identifying gaps

The company remains the authority for:

- business decisions
- requirements
- priorities
- acceptance
- final review

The AI must never silently convert its own recommendation into a company requirement.

---

# 34. GOLDEN RULE

The entire Phase 3 implementation must follow this principle:

> **The quality of the student task must reflect the quality and depth of the project information available to QOYN.**

If the company provides:

```text
1 sentence
```

QOYN should produce:

```text
Initial understanding
+
Questions
+
Preliminary decomposition
```

If the company provides:

```text
complete requirements
+
technical architecture
+
documents
+
APIs
+
designs
+
business rules
```

QOYN should produce:

```text
Deep project understanding
+
complete requirements model
+
architecture
+
modules
+
dependencies
+
roles
+
detailed tasks
+
acceptance criteria
+
testing strategy
+
GitHub structure
+
student documentation
+
traceability
+
evaluation model
```

The system must therefore become **more precise as information increases**, not merely longer.

---

# 35. FINAL EXAMPLE

Company initially enters:

```text
Build an online cafeteria system.
```

QOYN responds:

```text
I understand the initial objective.

However, 11 critical questions remain.

I can create a preliminary project structure,
but the following decisions are required before
final student task generation.
```

Company adds:

```text
Users:
Students and cafeteria employees.

Payments:
Cash only.

Students can:
Register, browse meals, create orders,
track order status.

Employees can:
Accept orders and mark them ready.

Admin:
Manage meals and users.

Technology:
React + Node.js + PostgreSQL.

Authentication:
JWT.

Expected users:
5,000.
```

QOYN updates the model.

Company uploads:

```text
UI design
database diagram
API document
company requirements PDF
```

QOYN updates again.

The final output becomes:

```text
PROJECT PACKAGE v1.4

Complete project explanation
Requirements
Business rules
Architecture
Database
API contracts
Security
Testing
Deployment

TEAM:

Full Stack × 2
Backend × 1
Frontend × 1
ML × 1
QA × 1
Security × 1

TASKS:

TASK-FE-001
TASK-BE-001
TASK-BE-002
TASK-ML-001
TASK-QA-001
TASK-SEC-001
...

Every task has:

Requirement
Context
Objective
Detailed explanation
Inputs
Outputs
Dependencies
Files/modules
API/database information
Implementation steps
Acceptance criteria
Testing
Definition of Done
GitHub instructions
Submission requirements
```

That is the behavior the Phase 3 implementation must target.
