"""Student -> project team allocation as a constraint-optimisation problem (OR-Tools CP-SAT).

Input: a snapshot of the legacy QOYN database (anonymised: legacy user ids only, no names/emails),
mapped onto the current engine structures (matching.StudentProfile / StudentSkill / TaskNeed).
Everything is deterministic: same snapshot -> same model -> same optimum (single search worker, fixed seed).
No LLM is used anywhere in this module.

Run:  python -m qoyn_projects.allocation [snapshot.json] [out.json]
"""
from __future__ import annotations

import json
import math
import os
import sys
import time
from collections import defaultdict
from pathlib import Path
from typing import Dict, List, Optional

from .matching import StudentProfile, StudentSkill, TaskNeed, role_family, skill_key
from .skill_evidence import normalize_student_evidence, scoring_level
from .skill_similarity import canonical_skill_name, skill_names_similar

# --- model parameters (all reported in the output so the reasoning is auditable) ---------------------
LEVEL = {"advanced": 100, "intermediate": 75, "beginner": 50}   # scores of RECORDED levels; unknown levels: skill_evidence
TEAM_MIN, TEAM_MAX = 2, 4
W_COVER = 1000        # per project: weighted skill coverage, 0..100 % (x10 = 0..1000 points per % point scale)
W_FIT = 200           # per assigned student: individual fit, 0..100
W_ASSIGN = 5000       # per assigned student (prefer placing students over leaving them idle)
W_ROLE = 8000         # per required role family covered by a compatible team member
P_GAP = 15000         # per uncovered critical requirement in a staffed project
W_BALANCE = 300       # x minimum team strength over staffed projects (max-min fairness)
SKIP_STATUSES = {"DRAFT"}
TIME_LIMIT_S = 10.0

DEFAULT_SNAPSHOT = Path(os.environ.get("QOYN_LEGACY_SNAPSHOT") or
                        Path(__file__).resolve().parents[4].parent / ".qoyn-data" / "legacy" / "allocation_snapshot.json")


# ----------------------------------------------------------------------------- mapping legacy -> current
def map_snapshot(snap: dict) -> dict:
    roles = {r["user_id"]: r["role_key"] for r in snap.get("selected_role", [])}
    paths = {r["user_id"]: r["role_key"] for r in snap.get("selected_path", []) if r.get("role_key")}
    perf = {r["user_id"]: r for r in snap.get("performance", [])}
    skills: Dict[int, list] = defaultdict(list)
    for r in snap.get("user_skills", []):
        skills[r["user_id"]].append(r)
    students, excluded = [], []
    for u in snap.get("students", []):
        uid = u["id"]
        sp = StudentProfile(student_id=uid, name=f"Student #{uid}", path_role_key=paths.get(uid, ""),
                            declared_role_key=roles.get(uid, ""),
                            skills=[StudentSkill(skill_key(r["skill"]), r["skill"], False) for r in skills[uid]])
        if not sp.skills and not (sp.path_role_key or sp.declared_role_key):
            excluded.append({"student_id": uid, "reason": "legacy record has 0 user_skills rows, no user_selected_role "
                             "and no user_selected_path: nothing to match against any project requirement"})
            continue
        # Evidence model (skill_evidence): records kept as recorded; unknown level stays UNKNOWN there.
        # ``levels`` is the optimiser's numeric view of it (scoring_level: best recorded level, the documented
        # UNKNOWN_LEVEL_SCORING_ASSUMPTION for unknown-only skills) -- identical numbers to the previous rule.
        evidence = normalize_student_evidence(uid, skills[uid])
        levels: Dict[str, int] = {k: scoring_level(s) for k, s in evidence.items()}
        p = perf.get(uid)
        students.append({"profile": sp, "levels": levels, "evidence": evidence, "major": u.get("major"), "rows": skills[uid],
                         "assessments": {"count": p["n"], "avg_pct": round(p["avg_pct"] or 0, 1)} if p else None})

    tasks_by_p: Dict[int, List[TaskNeed]] = defaultdict(list)
    for t in snap.get("tasks", []):
        sk = [s.strip() for s in t.get("skills") or [] if s and s.strip()]
        tasks_by_p[t["project_id"]].append(TaskNeed(t["id"], t["code"], t["role_key"] or "",
                                                    [{"key": skill_key(s), "label": s, "weight": 1} for s in sk], 0.0))
    pskill_w = defaultdict(dict)
    for r in snap.get("project_skills", []):
        pskill_w[r["project_id"]][canonical_skill_name(r["skill"])] = r.get("weight") or 1
    projects, skipped = [], []
    known = {p["id"]: p for p in snap.get("projects", [])}
    for pid in sorted(set(known) | set(tasks_by_p)):
        meta, tasks = known.get(pid), tasks_by_p.get(pid, [])
        why = ("tasks reference a project that no longer exists" if not meta else
               f"status {meta['status']}" if meta["status"] in SKIP_STATUSES else
               "no tasks with skills" if not any(t.skills for t in tasks) else None)
        if why:
            skipped.append({"project_id": pid, "title": (meta or {}).get("title", ""), "reason": why})
            continue
        req: Dict[str, dict] = {}
        for t in tasks:
            for s in t.skills:
                c = canonical_skill_name(s["label"])
                e = req.setdefault(c, {"skill": s["label"], "tasks": 0, "weight": 0})
                e["tasks"] += 1
        for c, e in req.items():
            e["weight"] = max(e["tasks"], pskill_w[pid].get(c, 1))
            e["critical"] = e["weight"] >= 2
        fams = defaultdict(int)
        for t in tasks:
            if role_family(t.role_key):
                fams[role_family(t.role_key)] += 1
        projects.append({"id": pid, "title": meta["title"], "status": meta["status"], "tasks": tasks,
                         "skills": list(req.values()), "families": dict(fams),
                         "primary_family": max(fams, key=lambda f: (fams[f], f)) if fams else None})
    return {"students": students, "projects": projects, "excluded_students": excluded, "skipped_projects": skipped}


# ----------------------------------------------------------------------------- deterministic scoring
def student_families(sp: StudentProfile) -> set:
    return {role_family(r) for r in (sp.path_role_key, sp.declared_role_key) if r and role_family(r)}


def skill_level(st: dict, skill: str) -> int:
    """Optimiser score (0..100) of the student's recorded evidence matching ``skill``.
    0 means NO RECORDED EVIDENCE (unknown), not that the student lacks the skill."""
    best = 0
    for k in st["profile"].skills:
        if skill_names_similar(skill, k.label):
            best = max(best, st["levels"].get(k.key, 50))
    return best


def skill_evidence(st: dict, skill: str) -> List[dict]:
    """The legacy user_skills rows that satisfy a requirement (every match is traceable to a source row)."""
    return [{"legacy_skill": r["skill"], "skill_id": r["skill_id"], "source": r["source"], "level": r.get("level")}
            for r in st["rows"] if skill_names_similar(skill, r["skill"])]


def fit(st: dict, pr: dict) -> dict:
    W = sum(s["weight"] for s in pr["skills"]) or 1
    matched = [(s["skill"], skill_level(st, s["skill"])) for s in pr["skills"]]
    matched = [(n, l) for n, l in matched if l]
    w = {s["skill"]: s["weight"] for s in pr["skills"]}
    skill_part = sum(w[n] * l for n, l in matched) / W                 # 0..100
    fams = student_families(st["profile"])
    if not fams:          # no role/path recorded: role is unknown, not a mismatch -> score on skills alone
        return {"score": round(skill_part, 1), "skill_part": round(skill_part, 1), "skill_part_exact": round(skill_part, 4), "role_part": None,
                "matched": [n for n, _ in matched], "evidence": {n: skill_evidence(st, n) for n, _ in matched}}
    role_part = 100 if fams & set(pr["families"]) else 0
    return {"score": round(0.6 * skill_part + 0.4 * role_part, 1), "skill_part": round(skill_part, 1), "skill_part_exact": round(skill_part, 4),
            "role_part": role_part, "matched": [n for n, _ in matched], "evidence": {n: skill_evidence(st, n) for n, _ in matched}}


def violations(teams: Dict[int, List[int]], data: dict) -> List[str]:
    """Check an allocation against the model's hard constraints in plain Python (independent of CP-SAT)."""
    S = {s["profile"].student_id: s for s in data["students"]}
    P = {p["id"]: p for p in data["projects"]}
    out, seen = [], defaultdict(list)
    for pid, members in teams.items():
        pr = P.get(pid)
        if not members:
            continue
        if not pr:
            out.append(f"project {pid}: not an eligible project"); continue
        for m in members:
            seen[m].append(pid)
            if m not in S:
                out.append(f"project {pid}: student #{m} has no usable legacy profile")
            elif fit(S[m], pr)["score"] <= 0:
                out.append(f"project {pid}: student #{m} has fit 0 (ineligible pair)")
        cap = min(TEAM_MAX, len(pr["tasks"]))
        if not TEAM_MIN <= len(members) <= cap:
            out.append(f"project {pid}: team size {len(members)} outside {TEAM_MIN}..{cap}")
        if pr["primary_family"] and not any(m in S and pr["primary_family"] in student_families(S[m]["profile"]) for m in members):
            out.append(f"project {pid}: no member of primary role family {pr['primary_family']}")
    out += [f"student #{m}: on {len(v)} projects {v}" for m, v in seen.items() if len(v) > 1]
    return out


def evaluate(teams: Dict[int, List[int]], data: dict) -> dict:
    """Same metrics for any allocation (optimised, greedy or legacy), so they are comparable."""
    S = {s["profile"].student_id: s for s in data["students"]}
    P = {p["id"]: p for p in data["projects"]}
    per, strengths, gaps, placed = [], [], 0, set()
    for pid, members in teams.items():
        pr = P.get(pid)
        if not pr or not members:
            continue
        members = [m for m in members if m in S]
        placed.update(members)
        W = sum(s["weight"] for s in pr["skills"]) or 1
        cov = sum(s["weight"] * min(100, sum(skill_level(S[m], s["skill"]) for m in members)) for s in pr["skills"]) / W
        fams = set().union(*(student_families(S[m]["profile"]) for m in members)) if members else set()
        g = [s["skill"] for s in pr["skills"] if s["critical"] and not any(skill_level(S[m], s["skill"]) for m in members)]
        g += [f"role:{f}" for f in pr["families"] if f not in fams]
        gaps += len(g)
        strengths.append(cov)
        per.append({"project_id": pid, "coverage_pct": round(cov, 1), "critical_gaps": g})
    n = len(data["students"])
    viol = violations(teams, data)
    multi = sum(1 for sid in {m for v in teams.values() for m in v} if sum(sid in v for v in teams.values()) > 1)
    return {"constraint_violations": len(viol), "violations": viol, "students_on_several_projects": multi, "students_placed": len(placed), "students_total": n, "projects_staffed": len(per),
            "avg_coverage_pct": round(sum(strengths) / len(strengths), 1) if strengths else 0.0,
            "min_coverage_pct": round(min(strengths), 1) if strengths else 0.0,
            "critical_gaps": gaps, "per_project": per}


def greedy(data: dict) -> Dict[int, List[int]]:
    """Baseline: each student, in id order, joins the highest-fit project that still has room."""
    teams: Dict[int, List[int]] = defaultdict(list)
    for st in sorted(data["students"], key=lambda s: s["profile"].student_id):
        opts = sorted(((fit(st, p)["score"], -p["id"], p["id"]) for p in data["projects"]), reverse=True)
        for sc, _, pid in opts:
            if sc > 0 and len(teams[pid]) < min(TEAM_MAX, len(next(p for p in data["projects"] if p["id"] == pid)["tasks"])):
                teams[pid].append(st["profile"].student_id)
                break
    return dict(teams)


# ----------------------------------------------------------------------------- CP-SAT model
def optimise(data: dict, time_limit: float = TIME_LIMIT_S, force: Optional[int] = None) -> dict:
    from ortools.sat.python import cp_model

    m = cp_model.CpModel()
    S, P = data["students"], data["projects"]
    F = {(i, j): fit(S[i], P[j]) for i in range(len(S)) for j in range(len(P))}
    L = {(i, j, k): skill_level(S[i], s["skill"]) for i in range(len(S)) for j in range(len(P))
         for k, s in enumerate(P[j]["skills"])}
    x = {(i, j): m.NewBoolVar(f"x_{i}_{j}") for (i, j), f in F.items() if f["score"] > 0}   # eligible pairs only
    y = [m.NewBoolVar(f"y_{j}") for j in range(len(P))]
    obj, gap_terms, strength = [], [], []
    for i in range(len(S)):                                                 # (C1) one project per student
        m.Add(sum(v for (a, _), v in x.items() if a == i) <= 1)
        if i == force:                                                      # counterfactual: this student must be placed
            m.Add(sum(v for (a, _), v in x.items() if a == i) == 1)
    for j, pr in enumerate(P):
        team = [v for (i, b), v in x.items() if b == j]
        cap = min(TEAM_MAX, len(pr["tasks"]))
        for v in team:                                                      # (C2) only staffed projects take students
            m.AddImplication(v, y[j])
        m.Add(sum(team) >= TEAM_MIN * y[j])                                 # (C3) team size bounds
        m.Add(sum(team) <= cap * y[j])
        if pr["primary_family"]:                                            # (C4) primary role must be present
            prim = [v for (i, b), v in x.items() if b == j and pr["primary_family"] in student_families(S[i]["profile"])]
            m.Add(sum(prim) >= y[j])
        W = sum(s["weight"] for s in pr["skills"]) or 1
        q_terms = []
        for k, s in enumerate(pr["skills"]):                                # depth of coverage, capped at 100
            q = m.NewIntVar(0, 100, f"q_{j}_{k}")
            m.Add(q <= sum(L[i, j, k] * v for (i, b), v in x.items() if b == j))
            m.Add(q <= 100 * y[j])
            q_terms.append((s["weight"], q))
            if s["critical"]:                                               # critical skill held by someone?
                c = m.NewBoolVar(f"c_{j}_{k}")
                m.Add(c <= sum(v for (i, b), v in x.items() if b == j and L[i, j, k] > 0))
                m.Add(c <= y[j])
                g = m.NewBoolVar(f"gap_{j}_{k}")
                m.Add(g >= y[j] - c)
                gap_terms.append(g)
        for f in pr["families"]:
            r = m.NewBoolVar(f"r_{j}_{f}")
            m.Add(r <= sum(v for (i, b), v in x.items() if b == j and f in student_families(S[i]["profile"])))
            g = m.NewBoolVar(f"rgap_{j}_{f}")
            m.Add(g >= y[j] - r)
            gap_terms.append(g)
            obj.append(W_ROLE * r)
        st = m.NewIntVar(0, 100, f"strength_{j}")                           # strength_j = weighted coverage %
        m.Add(st * W <= sum(w * q for w, q in q_terms))
        strength.append(st)
        obj += [round(W_COVER * w / W) * q for w, q in q_terms]
    mn = m.NewIntVar(0, 100, "min_strength")                                # (balance) max-min over staffed teams
    for j, st in enumerate(strength):
        m.Add(mn <= st + 100 * (1 - y[j]))
    m.Add(sum(y) >= 1)
    obj += [(W_ASSIGN + W_FIT * round(F[k]["score"])) * v for k, v in x.items()]
    obj += [-P_GAP * g for g in gap_terms] + [W_BALANCE * mn]
    m.Maximize(sum(obj))

    solver = cp_model.CpSolver()
    solver.parameters.max_time_in_seconds = time_limit
    solver.parameters.num_search_workers = 1
    solver.parameters.random_seed = 7
    t0 = time.perf_counter()
    status = solver.Solve(m)
    wall = time.perf_counter() - t0
    if status not in (cp_model.OPTIMAL, cp_model.FEASIBLE):
        return {"status": solver.StatusName(status), "teams": {}}
    teams = {P[j]["id"]: [S[i]["profile"].student_id for (i, b), v in x.items() if b == j and solver.Value(v)]
             for j in range(len(P)) if solver.Value(y[j])}
    proto = m.Proto()
    return {"status": solver.StatusName(status), "objective": solver.ObjectiveValue(), "best_bound": solver.BestObjectiveBound(),
            "wall_s": round(wall, 3), "variables": len(proto.variables), "constraints": len(proto.constraints),
            "eligible_pairs": len(x), "all_pairs": len(F), "min_strength": solver.Value(mn),
            "solver_gap_count": sum(solver.Value(g) for g in gap_terms), "teams": teams}


def assign_tasks(members: List[int], pr: dict, data: dict) -> Dict[int, List[str]]:
    """Stage 2 (per team, CP-SAT): every task gets exactly one owner; maximise skill match, minimise peak load."""
    from ortools.sat.python import cp_model

    S = {s["profile"].student_id: s for s in data["students"]}
    m = cp_model.CpModel()
    tasks = pr["tasks"]
    t = {(a, k): m.NewBoolVar(f"t_{a}_{k}") for a in members for k in range(len(tasks))}
    for k in range(len(tasks)):
        m.AddExactlyOne(t[a, k] for a in members)
    peak = m.NewIntVar(0, len(tasks), "peak")
    for a in members:
        m.Add(sum(t[a, k] for k in range(len(tasks))) <= peak)
        m.Add(sum(t[a, k] for k in range(len(tasks))) >= 1)          # every member owns a task (team size <= #tasks)

    def match(a, task):
        lv = sum(skill_level(S[a], s["label"]) for s in task.skills)
        fam = role_family(task.role_key)
        return lv + (60 if fam and fam in student_families(S[a]["profile"]) else 0)
    m.Maximize(sum(match(a, tasks[k]) * v for (a, k), v in t.items()) - 100 * peak)
    sv = cp_model.CpSolver()
    sv.parameters.num_search_workers = 1
    sv.parameters.max_time_in_seconds = 5
    sv.Solve(m)
    return {a: [tasks[k].task_code for k in range(len(tasks)) if sv.Value(t[a, k])] for a in members}


# ----------------------------------------------------------------------------- full pipeline
def run(snapshot_path: Optional[Path] = None) -> dict:
    path = Path(snapshot_path or DEFAULT_SNAPSHOT)
    snap = json.loads(path.read_text("utf-8"))
    data = map_snapshot(snap)
    opt = optimise(data)
    S = {s["profile"].student_id: s for s in data["students"]}
    P = {p["id"]: p for p in data["projects"]}
    legacy: Dict[int, List[int]] = defaultdict(list)
    for a in snap.get("legacy_assignments", []):
        if a["student_id"] not in legacy[a["project_id"]]:
            legacy[a["project_id"]].append(a["student_id"])
    ev = evaluate(opt["teams"], data)
    teams_out = []
    for pid, members in opt["teams"].items():
        pr = P[pid]
        owners = assign_tasks(members, pr, data)
        per = next(e for e in ev["per_project"] if e["project_id"] == pid)
        teams_out.append({
            "project_id": pid, "title": pr["title"], "status": pr["status"], "task_count": len(pr["tasks"]),
            "coverage_pct": per["coverage_pct"], "critical_gaps": per["critical_gaps"],
            "skills": [{"skill": s["skill"], "weight": s["weight"], "critical": s["critical"],
                        "held_by": [m for m in members if skill_level(S[m], s["skill"])],
                        "depth": min(100, sum(skill_level(S[m], s["skill"]) for m in members))} for s in pr["skills"]],
            "members": [{"student_id": m, "roles": sorted(student_families(S[m]["profile"])), "major": S[m]["major"],
                         "fit": fit(S[m], pr), "tasks": owners[m]} for m in members]})
    placed = {m for v in opt["teams"].values() for m in v}
    unplaced = []
    for i, s in enumerate(data["students"]):
        sid = s["profile"].student_id
        if sid in placed:
            continue
        fits = sorted(((fit(s, p)["score"], p["id"]) for p in data["projects"]), reverse=True)
        cf = optimise(data, force=i)
        if cf.get("teams"):
            cev = evaluate(cf["teams"], data)
            loss = round(opt["objective"] - cf["objective"])
            out = sorted(placed - {m for v in cf["teams"].values() for m in v})
            full = all(len(v) >= min(TEAM_MAX, len(P[k]["tasks"])) for k, v in opt["teams"].items())
            if loss == 0:
                lead = f"Tie: an equally optimal allocation places #{sid} instead of #{', #'.join(map(str, out))} (same objective)."
            elif out and full:
                lead = (f"Capacity: every staffed team is full. The best allocation that includes #{sid} still staffs "
                        f"{len(cf['teams'])} teams, so #{', #'.join(map(str, out))} would drop out, costing {loss:,} objective points.")
            else:
                lead = f"Placing #{sid} is feasible but costs {loss:,} objective points."
            reason = (lead + f" With #{sid} forced in: "
                      f"coverage avg {cev['avg_coverage_pct']}% vs {ev['avg_coverage_pct']}%, weakest team "
                      f"{cev['min_coverage_pct']}% vs {ev['min_coverage_pct']}%, critical gaps {cev['critical_gaps']} vs {ev['critical_gaps']}, "
                      f"students placed {cev['students_placed']} vs {ev['students_placed']}.")
        else:
            reason = f"No feasible team contains #{sid} under the hard constraints (solver status {cf['status']})."
        unplaced.append({"student_id": sid, "best_fit": fits[0][0] if fits else 0, "best_project": fits[0][1] if fits else None,
                         "best_projects": sorted(pid for f, pid in fits if fits and f == fits[0][0] and f > 0),
                         "forced_status": cf["status"],
                         "eligible_projects": sum(1 for f, _ in fits if f > 0),
                         "roles": sorted(student_families(s["profile"])) or None,
                         "skills": sorted({r["skill"] for r in s["rows"]}), "reason": reason,
                         "forced_teams": cf.get("teams")})
    return {
        "generated_at": time.strftime("%Y-%m-%dT%H:%M:%S"), "source": str(path.name),
        "data": {"students_in_legacy": len(snap.get("students", [])), "students_mapped": len(data["students"]),
                 "students_excluded": data["excluded_students"], "projects_mapped": len(data["projects"]),
                 "projects_skipped": data["skipped_projects"], "legacy_skill_rows": len(snap.get("user_skills", [])),
                 "tasks": sum(len(p["tasks"]) for p in data["projects"])},
        "model": {
            "solver": "OR-Tools CP-SAT (single worker, seed 7: deterministic)",
            "variables": ["x[i,p] in {0,1}: student i joins project p (only pairs with fit > 0)",
                          "y[p] in {0,1}: project p is staffed",
                          "q[p,s] in 0..100: depth of skill s in team p = min(100, sum of members' levels)",
                          "c[p,s], gap[p,s]: critical skill covered / missing", "r[p,f]: role family f present",
                          "strength[p] in 0..100: weighted skill coverage of team p", "min_strength: weakest staffed team"],
            "constraints": ["sum_p x[i,p] <= 1 (a student is in at most one team)",
                            f"{TEAM_MIN}*y[p] <= sum_i x[i,p] <= min({TEAM_MAX}, #tasks_p)*y[p] (team size)",
                            "x[i,p] => y[p]", "a staffed project contains a member of its primary role family",
                            "q[p,s] <= sum_i level[i,s]*x[i,p],  q[p,s] <= 100*y[p]",
                            "gap >= y[p] - covered (critical skills: needed by >= 2 tasks or weight >= 2; every required role family)",
                            "strength[p]*W_p <= sum_s w_s*q[p,s];  min_strength <= strength[p] + 100*(1-y[p])"],
            "objective": (f"maximise  sum {W_COVER}*w_s/W_p*q[p,s]  + sum ({W_ASSIGN} + {W_FIT}*round(fit[i,p]))*x[i,p]"
                          f"  + {W_ROLE}*sum r[p,f]  - {P_GAP}*sum gaps  + {W_BALANCE}*min_strength"),
            "fit": ("fit[i,p] = 0.6 * (weighted share of project skills the student holds, x level) + 0.4 * (100 if role family matches else 0); "
                    "if the student has no recorded role/path the role is unknown, not a mismatch: fit = skill share alone"),
            "levels": "Advanced 100, Intermediate 75, Beginner 50, unstated 50 (legacy self_reported_level)",
            "stage2": "per team: every task has exactly one owner, every member owns >= 1 task; maximise skill+role match minus 100*peak load (CP-SAT)"},
        "solver": {k: opt.get(k) for k in ("status", "objective", "best_bound", "wall_s", "variables", "constraints",
                                           "eligible_pairs", "all_pairs", "min_strength")},
        "checks": {"optimum_constraint_violations": ev["violations"],
                   "critical_gaps_solver_vs_evaluator": [opt.get("solver_gap_count"), ev["critical_gaps"]],
                   "min_strength_solver_vs_evaluator": [opt.get("min_strength"), ev["min_coverage_pct"]],
                   "consistent": not ev["violations"] and opt.get("solver_gap_count") == ev["critical_gaps"]
                                 and opt.get("min_strength") == math.floor(ev["min_coverage_pct"] + 1e-9)},
        "teams": sorted(teams_out, key=lambda t: -t["coverage_pct"]),
        "unplaced": unplaced,
        "fit_matrix": {"students": [s["profile"].student_id for s in data["students"]],
                       "projects": [{"id": p["id"], "title": p["title"]} for p in data["projects"]],
                       "scores": [[fit(s, p)["score"] for p in data["projects"]] for s in data["students"]]},
        "comparison": {"optimised": {k: v for k, v in ev.items() if k != "per_project"},
                       "greedy_baseline": {k: v for k, v in evaluate(greedy(data), data).items() if k != "per_project"},
                       "legacy_assignments": {k: v for k, v in evaluate(dict(legacy), data).items() if k != "per_project"}},
    }


def main(argv=None) -> int:
    argv = sys.argv[1:] if argv is None else argv
    res = run(Path(argv[0]) if argv else None)
    out = Path(argv[1]) if len(argv) > 1 else None
    text = json.dumps(res, ensure_ascii=False, indent=1)
    if out:
        out.write_text(text, "utf-8")
    sys.stdout.reconfigure(encoding="utf-8")
    print(json.dumps({"solver": res["solver"], "comparison": res["comparison"],
                      "teams": [(t["project_id"], [m["student_id"] for m in t["members"]], t["coverage_pct"]) for t in res["teams"]]},
                     ensure_ascii=False, indent=1))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
