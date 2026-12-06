# QOE: QOYN Optimisation Engine (Stage 1: isolated module, shadow capability only)

**Status: NOT ACTIVE.** The website's Auto Assign is still answered by the original greedy
(`services/matching_engine.assign_students_to_tasks`). QOE never decides anything in Stage 1.

Stage 1 (approved 2026-12-05) delivers only:
- the isolated module;
- a matcher switch that is off by default;
- a shadow mode that, **when explicitly enabled** (separate approval, D7), recomputes the same request with QOE *after* the greedy response has been sent, verifies it and logs the comparison.

## 1. The switch

| `QOYN_MATCH_ENGINE` | Behaviour of `POST /phase3/match` |
|---|---|
| unset / `greedy` (**default**) | Greedy only. QOE code is not executed. |
| `shadow` | Greedy result returned unchanged. A copy of the request plus the greedy result is passed to QOE as a FastAPI background task that runs **after** the response is sent. QOE's output is only written to the shadow log. |
| anything else, including `qoe` | Treated as `greedy`, with a warning in the service log. **No setting can make QOE answer the request in Stage 1.** |

- **Rollback:** unset the variable or set it to `greedy`, then restart ai-service.
- **Failure isolation:**
  - Every QOE exception is caught and logged as `status: "error"`; it is never raised.
  - The QOE import in `app.py` is wrapped in a `try`, so a broken QOE package cannot stop the service from starting.
  - The greedy result is deep-copied before QOE sees it.

## 2. What QOE optimises in Stage 1: the objective hierarchy

**Input:** exactly the request match.php already sends.
- `students` is match.php's eligible pool: path or opportunity filter, coins > 20000, not on another ACTIVE team.
- `tasks` is one entry per **role slot**: code `<RAW_ROLE_KEY>_SLOT_<n>`, with n ≤ min(2, the role's real task count).

**Hard constraints.** These are the original business rules, reused and never re-implemented:

| | Rule | Source |
|---|---|---|
| H1 | Only students in the request pool, with id > 0 | request |
| H2 | Role-family gate | `matching_engine.is_role_compatible` (imported) |
| H3 | One student per slot; one slot per student, so at most one role per student in a project | same as greedy (`used_students`) |
| H4 | A role's slot 2 is filled only if its slot 1 is | match.php slot semantics |

**Lexicographic objective.** Each level strictly dominates everything below it:

| Level | Maximise |
|---|---|
| L1 | **Roles covered**: roles whose first slot is filled |
| L2 | **Filled slots** |
| L3 | Agreement with the greedy's (student, role) pairs. Stability: never move a student without a gain at L1 or L2 |
| L4 | Original business score: the sum of `matching_engine.final_student_task_score`, 4-decimal exact. The weights are unchanged (40/30/20/5/5). |
| L5 | Canonical tie-break: lower student id first. Students are sorted by id before solving, so the result does not depend on request order. |

**Solver.** One exact weighted bipartite assignment (`scipy.optimize.linear_sum_assignment`) with integer level weights.
- Weights are W = L1·B1 + L2·B2 + L3·B3 + L4·B4 + L5. Each B_k is larger than the largest possible total of all lower levels, so maximising W is exactly lexicographic.
- If any weight would reach 2^53 (float-exactness bound), the request is logged as `status: "skipped"`, never approximated.
- Exactness assumes what match.php always sends: every slot of a role carries the same `role_key` and the same aggregated `skills`. A request that breaks this is logged as `skipped` (`non_identical_role_slots`), not solved approximately.

### 2.1 What is NOT measured (D6, stated explicitly)
The request carries role **slots**, not the project's real tasks or each role's task count.
- QOE therefore **cannot compute or optimise task ownership** (how many real tasks get an owner). It does not claim to.
- Its "complete team" is all slots filled, which is exactly the condition match.php uses for team status ACTIVE vs UNFILLED.
- Task-ownership optimisation would need an additive per-slot field in the match.php request. That is out of Stage 1 scope.

It also does **not** change or measure:
- the score formula, the eligibility gate or the role sources;
- task distribution inside the team (match.php section 7);
- allocation across several projects (not implemented).

## 3. Validation guarantees and how each is enforced

| Guarantee | Basis | Enforced by |
|---|---|---|
| G1 Every QOE assignment satisfies H1–H4 | construction | `verify.py` re-checks independently on every shadow run; any violation means `verified: false` |
| G2 QOE covers the **maximum possible** number of roles | L1 is top level of an exact solver | `verify.py`: an independent maximum bipartite matching (students × roles, `scipy.sparse.csgraph.maximum_bipartite_matching`) must equal QOE's roles |
| G3 QOE fills the **maximum possible** number of slots, **at the same time as** G2 | Slot-filling is a transversal matroid. Roles are covered by first slots, and any maximum-role set extends to a maximum-slot set (matroid augmentation), so L1-then-L2 loses nothing on L2. | `verify.py`: an independent maximum matching (students × slots) must equal QOE's filled slots |
| G4 QOE is never worse than the greedy on (roles, slots), and a team is complete whenever any assignment can complete it | G2 + G3 | `verify.py` dominance check against the greedy result in the same request |
| G5 Deterministic, request-order invariant | id-sorted input; exact integer weights | unit tests (permuted requests give identical results) |
| G6 Response unchanged | shadow runs after the response, on copies | route tests: byte-identical responses in `greedy` and `shadow`, including when QOE raises |

Offline evidence, gathered before implementation: `QOE_FINAL_VALIDATION.md` (research workspace). It covers exhaustive brute force on small instances, the real-data replay and the edge-case suite.
`ai-service/tests/test_qoe.py` re-runs the brute-force and edge-case properties against **this** module.

## 4. Shadow log (D9)

- **File:** `ai-service/logs/qoe_shadow.jsonl`. Override: `QOYN_QOE_SHADOW_LOG`.
- **Rotation:** `logging.handlers.RotatingFileHandler` at 10 MB per file with 5 backups (`.1` is the newest, `.5` the oldest, deleted on the next roll). At most about 60 MB in total.
- **Git:** the directory is excluded (`ai-service/logs/` in `utbn-backend/.gitignore`).
- **Concurrency:** rotation is safe within one ai-service process. With several worker processes, use a separate log path per worker.

One JSON object per line:

```json
{"ts":"2026-12-05T12:00:00+00:00","engine":"qoe-stage1/1.0","mode":"shadow","status":"ok",
 "payload_sha256":"...","n_students":12,"n_slots":8,"n_roles":4,
 "greedy":{"roles_covered":3,"filled_slots":6,"team_complete":false,"total_score":3.1416},
 "qoe":{"roles_covered":4,"filled_slots":7,"team_complete":false,"total_score":3.0021},
 "bounds":{"max_roles":4,"max_slots":7},
 "verified":true,"violations":[],"identical":false,
 "differences":[{"slot":"backend_SLOT_2","greedy_student_id":41,"qoe_student_id":17}],
 "timing_ms":{"solve":3.2,"verify":1.1}}
```

- `status` is `ok`, `skipped` (with `reason`: `weight_overflow`, `non_identical_role_slots` or `score_outside_0_1`) or `error` (with `error_type`, the exception class only, never its message).
- `payload_sha256` is the SHA-256 of the canonical request JSON **with `full_name` removed**. It identifies a replay without storing the payload.
- **Never logged:** names, CV text, skills text, prompts, scores of individual students, or any request field other than ids and slot codes.
- **Student ids appear only in `differences`,** and only when the greedy and QOE disagree on a slot.

## 5. Files

| File | Role |
|---|---|
| `config.py` | Reads the switch (read at call time; default `greedy`) and the log path |
| `model.py` | Turns the request into slots, roles and the id-sorted pool, and computes metrics for any slot→student result |
| `solver.py` | The exact lexicographic assignment (section 2) |
| `verify.py` | The independent H1–H4 checks, the maximum-matching bounds and dominance |
| `audit.py` | The JSONL writer with rotation and no personal data |
| `shadow.py` | Entry point used by `app.py`; never raises, never alters the response |
