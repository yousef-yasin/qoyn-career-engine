"""Student -> project team allocation over recorded skill EVIDENCE (OR-Tools CP-SAT, deterministic, no LLM).

Input: an anonymised snapshot of the legacy QOYN database (legacy user ids only). Policies (also returned in
the output, so every number on the page can be traced back to them):

* A skill record counts as evidence whether or not it is verified; its verification status stays visible.
* An unknown proficiency level is never given an assumed level: coverage uses presence of evidence only,
  and proficiency is reported separately (known levels only, unknown counted as unknown).
* A missing skill record means "no recorded evidence" -- never "the student lacks the skill".
* A declared role or learning path is never skill evidence. It can only break ties.
* Evidence must name the requirement exactly or more specifically ("Python (computer programming)" for
  "Python"); broader or loosely related names are shown as hints and never counted.
* The result is a proposal: the company makes the final project acceptance decisions.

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
from typing import Dict, List, Optional, Sequence, Tuple

from .matching import StudentProfile, StudentSkill, role_family, skill_key
from .skill_evidence import (PROFICIENCY_SCORE, EvidenceState, SkillEvidenceSummary, evidence_for,
                             normalize_student_evidence, related_for)
from .skill_similarity import canonical_skill_name

TEAM_MIN, TEAM_MAX = 2, 4
SKIP_STATUSES = {"DRAFT"}
LEVEL_TIME_LIMIT_S = 5.0
COVERAGE_SCALE = 1000          # coverage points per fully covered project (integer objective)

DEFAULT_SNAPSHOT = Path(os.environ.get("QOYN_LEGACY_SNAPSHOT") or
                        Path(__file__).resolve().parents[4].parent / ".qoyn-data" / "legacy" / "allocation_snapshot.json")

POLICIES = [
    "A recorded skill counts as evidence whether verified or not; its verification status is always shown.",
    "Unknown proficiency is never given an assumed level: coverage counts evidence presence only; proficiency is reported for known levels only.",
    "No skill record means no recorded evidence, not that the student lacks the skill.",
    "A declared role or learning path is not skill evidence; it is only used to break ties.",
    "Evidence must name the requirement exactly or more specifically; broader or loosely related names are shown as hints and not counted.",
    "The allocation is a proposal. The company makes the final project acceptance decision.",
]

PROJECT_CODES = {
    "ORPHAN_TASKS": "tasks reference a project that does not exist in the snapshot",
    "PROJECT_DRAFT": "project status is DRAFT",
    "NO_TASKS": "project has no tasks",
    "NO_SKILL_REQUIREMENTS": "no task lists a required skill",
    "TOO_FEW_TASKS": f"fewer than {TEAM_MIN} tasks: a team of {TEAM_MIN} cannot each own a task",
}
STUDENT_CODES = {
    "NO_PROFILE_DATA": "no skill records and no selected role or learning path",
    "ROLE_ONLY_NO_EVIDENCE": "a role or learning path is selected, but no skill is recorded (a role is not skill evidence)",
    "NO_MATCHING_EVIDENCE": "skills are recorded, but none names a requirement of a ready project",
}


# ----------------------------------------------------------------------------- mapping legacy -> model
def student_families(sp: StudentProfile) -> set:
    return {role_family(r) for r in (sp.path_role_key, sp.declared_role_key) if r and role_family(r)}


def _norm_title(t) -> str:
    return " ".join(str(t or "").casefold().split())


def map_snapshot(snap: dict) -> dict:
    roles = {r["user_id"]: r["role_key"] for r in snap.get("selected_role", [])}
    paths = {r["user_id"]: r["role_key"] for r in snap.get("selected_path", []) if r.get("role_key")}
    rows_by: Dict[int, list] = defaultdict(list)
    for r in snap.get("user_skills", []):
        rows_by[r["user_id"]].append(r)
    students = []
    for u in sorted(snap.get("students", []), key=lambda u: u["id"]):
        uid, rows = u["id"], rows_by[u["id"]]
        sp = StudentProfile(student_id=uid, name=f"Student #{uid}", path_role_key=paths.get(uid, ""),
                            declared_role_key=roles.get(uid, ""),
                            skills=[StudentSkill(skill_key(r["skill"]), r["skill"], False) for r in rows])
        students.append({"id": uid, "profile": sp, "rows": rows, "evidence": normalize_student_evidence(uid, rows),
                         "families": student_families(sp), "major": u.get("major")})

    tasks_by: Dict[int, list] = defaultdict(list)
    for t in sorted(snap.get("tasks", []), key=lambda t: (t["project_id"], t.get("order") or 0, t["id"])):
        tasks_by[t["project_id"]].append({"id": t["id"], "code": t["code"], "role_key": t.get("role_key") or "",
                                          "family": role_family(t.get("role_key") or ""),
                                          "skills": [s.strip() for s in t.get("skills") or [] if s and s.strip()]})
    pweight: Dict[int, dict] = defaultdict(dict)
    for r in snap.get("project_skills", []):
        pweight[r["project_id"]][canonical_skill_name(r["skill"])] = r.get("weight") or 1
    legacy_n = defaultdict(int)
    for a in snap.get("legacy_assignments", []):
        legacy_n[a["project_id"]] += 1

    known = {p["id"]: p for p in snap.get("projects", [])}
    ready, not_ready = [], []
    for pid in sorted(set(known) | set(tasks_by)):
        meta, tasks = known.get(pid), tasks_by.get(pid, [])
        codes = []
        if not meta:
            codes.append("ORPHAN_TASKS")
        else:
            if meta.get("status") in SKIP_STATUSES:
                codes.append("PROJECT_DRAFT")
            if not tasks:
                codes.append("NO_TASKS")
            elif not any(t["skills"] for t in tasks):
                codes.append("NO_SKILL_REQUIREMENTS")
            elif len(tasks) < TEAM_MIN:
                codes.append("TOO_FEW_TASKS")
        warnings = []
        empty = sum(1 for t in tasks if not t["skills"])
        if empty and not codes:
            warnings.append(f"{empty} of {len(tasks)} tasks list no skill")
        unmapped = sorted({t["role_key"] for t in tasks if t["role_key"] and not t["family"]})
        if unmapped:
            warnings.append("task roles without a known role family: " + ", ".join(unmapped))
        if legacy_n.get(pid):
            warnings.append(f"{legacy_n[pid]} task assignments already exist in the legacy data")
        if codes:
            not_ready.append({"project_id": pid, "title": (meta or {}).get("title", ""), "status": (meta or {}).get("status"),
                              "codes": codes, "reasons": [PROJECT_CODES[c] for c in codes]})
            continue
        req: Dict[str, dict] = {}
        for t in tasks:
            for s in t["skills"]:
                e = req.setdefault(canonical_skill_name(s), {"skill": s, "tasks": 0})
                e["tasks"] += 1
        reqs = []
        for c, e in req.items():
            w = max(e["tasks"], pweight[pid].get(c, 1))
            reqs.append({"skill": e["skill"], "weight": w, "critical": w >= 2, "tasks": e["tasks"]})
        fams = defaultdict(int)
        for t in tasks:
            if t["family"]:
                fams[t["family"]] += 1
        ready.append({"id": pid, "title": meta.get("title", ""), "status": meta.get("status"), "tasks": tasks,
                      "requirements": reqs, "weight": sum(r["weight"] for r in reqs), "families": dict(fams),
                      "warnings": warnings, "dup_group": None})
    groups = defaultdict(list)
    for p in ready:
        groups[_norm_title(p["title"])].append(p["id"])
    for p in ready:
        g = groups[_norm_title(p["title"])]
        if len(g) > 1:
            p["dup_group"] = min(g)
            p["warnings"].append("same title as project(s) " + ", ".join(str(x) for x in g if x != p["id"])
                                 + ": at most one of them is staffed")
    data = {"students": students, "projects": ready, "not_ready": not_ready, "_fit": {}}
    for st in students:
        st["status"], st["status_detail"] = _student_status(st, data)
    return data


# ----------------------------------------------------------------------------- evidence per (student, project)
def _summary_out(req: dict, s: SkillEvidenceSummary) -> dict:
    return {"requirement": req["skill"], "weight": req["weight"], "critical": req["critical"], "state": s.state.value,
            "proficiency": s.best_known.value if s.best_known else "unknown",
            "records": [{"legacy_skill": r.label, "skill_id": r.skill_id, "source": r.source, "level": r.level_raw,
                         "verification": r.verification.value} for r in s.records]}


def fit(st: dict, pr: dict, data: Optional[dict] = None) -> dict:
    """Evidence fit of a student for a project. score = weighted share (0..100) of the project's requirements the
    student has recorded evidence for. Proficiency, verification and role are reported, never mixed into the score."""
    cache = data["_fit"] if data is not None else None
    key = (st["id"], pr["id"])
    if cache is not None and key in cache:
        return cache[key]
    matched, related = [], []
    for req in pr["requirements"]:
        s = evidence_for(st["evidence"], req["skill"])
        if s.state is not EvidenceState.NO_RECORD:
            matched.append((req, s))
        else:
            related += [{"requirement": req["skill"], "legacy_skill": r.label, "match": t}
                        for r, t in related_for(st["evidence"], req["skill"])]
    W = pr["weight"] or 1
    exact = 100.0 * sum(r["weight"] for r, _ in matched) / W
    known = [PROFICIENCY_SCORE[s.best_known] for _, s in matched if s.best_known]
    fams = st["families"]
    out = {"score": round(exact, 1), "score_exact": round(exact, 4),
           "matched": [_summary_out(r, s) for r, s in matched], "related": related,
           "verified_matches": sum(1 for _, s in matched if s.state is EvidenceState.VERIFIED),
           "known_level_matches": len(known), "unknown_level_matches": len(matched) - len(known),
           "known_level_avg": round(sum(known) / len(known), 1) if known else None,
           "role_alignment": "unknown" if not fams else ("match" if fams & set(pr["families"]) else "mismatch")}
    if cache is not None:
        cache[key] = out
    return out


def has_evidence(st: dict, pr: dict, req: dict, data: dict) -> bool:
    return any(m["requirement"] == req["skill"] for m in fit(st, pr, data)["matched"])


def _student_status(st: dict, data: dict) -> Tuple[str, str]:
    if any(fit(st, p, data)["score_exact"] > 0 for p in data["projects"]):
        return "ELIGIBLE", "has recorded evidence for at least one ready project"
    if st["rows"]:
        return "NO_MATCHING_EVIDENCE", STUDENT_CODES["NO_MATCHING_EVIDENCE"]
    if st["profile"].declared_role_key or st["profile"].path_role_key:
        return "ROLE_ONLY_NO_EVIDENCE", STUDENT_CODES["ROLE_ONLY_NO_EVIDENCE"]
    return "NO_PROFILE_DATA", STUDENT_CODES["NO_PROFILE_DATA"]


def eligible(data: dict) -> List[dict]:
    return [s for s in data["students"] if s["status"] == "ELIGIBLE"]


def tie_break(st: dict, pr: dict, data: dict) -> int:
    """Lowest-priority preference (after coverage, placement and fairness): verified evidence, then known
    proficiency, then role alignment. Small integers; never outweighs any earlier objective level."""
    f = fit(st, pr, data)
    return 100 * f["verified_matches"] + 10 * f["known_level_matches"] + (1 if f["role_alignment"] == "match" else 0)


# ----------------------------------------------------------------------------- lexicographic CP-SAT helper
def _lexicographic(model, levels: Sequence[Tuple[str, object]], hint_vars: Sequence, time_limit: float):
    from ortools.sat.python import cp_model

    solver, values, statuses = None, [], []
    for name, expr in levels:
        if isinstance(expr, (int, float)):                    # constant level (no decision variable involved)
            values.append(int(expr)); statuses.append("OPTIMAL")
            continue
        model.Maximize(expr)
        solver = cp_model.CpSolver()
        solver.parameters.max_time_in_seconds = time_limit
        solver.parameters.num_search_workers = 1
        solver.parameters.random_seed = 7
        status = solver.Solve(model)
        if status not in (cp_model.OPTIMAL, cp_model.FEASIBLE):
            return None, values, statuses + [solver.StatusName(status)]
        v = int(round(solver.ObjectiveValue()))
        values.append(v); statuses.append(solver.StatusName(status))
        model.Add(expr >= v)                                  # lock this level before optimising the next one
        model.ClearHints()
        for var in hint_vars:
            model.AddHint(var, solver.Value(var))
    if solver is None:                                        # every level constant: solve once for feasibility
        solver = cp_model.CpSolver()
        solver.parameters.num_search_workers = 1
        solver.parameters.random_seed = 7
        status = solver.Solve(model)
        if status not in (cp_model.OPTIMAL, cp_model.FEASIBLE):
            return None, values, statuses + [solver.StatusName(status)]
    return solver, values, statuses


LEVELS = [
    ("critical_points", "covered critical requirement weight (critical = needed by 2+ tasks or project weight 2+)"),
    ("coverage_points", f"evidence coverage points: sum over staffed projects of {COVERAGE_SCALE} x covered requirement weight / total weight"),
    ("students_placed", "eligible students placed"),
    ("min_breadth", "weakest staffed team's evidence breadth (%)"),
    ("tie_break", "tie-break: verified evidence (x100), known proficiency (x10), role alignment (x1)"),
    ("stable_order", "final documented tie-break between otherwise identical proposals: lower legacy student id first (not a merit judgement)"),
]


def optimise(data: dict, force: Optional[int] = None, time_limit: float = LEVEL_TIME_LIMIT_S) -> dict:
    from ortools.sat.python import cp_model

    S, P = eligible(data), data["projects"]
    if not S or not P:
        return {"status": "NO_ELIGIBLE_STUDENTS" if not S else "NO_READY_PROJECTS", "teams": {}, "levels": {},
                "level_status": {}, "variables": 0, "constraints": 0, "eligible_pairs": 0, "all_pairs": len(S) * len(P),
                "wall_s": 0.0}
    m = cp_model.CpModel()
    x = {(i, j): m.NewBoolVar(f"x_{i}_{j}") for i, st in enumerate(S) for j, pr in enumerate(P)
         if fit(st, pr, data)["score_exact"] > 0}
    y = [m.NewBoolVar(f"y_{j}") for j in range(len(P))]
    for i, st in enumerate(S):                                              # (C1) at most one team per student
        mine = [v for (a, _), v in x.items() if a == i]
        m.Add(sum(mine) <= 1)
        if st["id"] == force:
            m.Add(sum(mine) == 1)
    crit, cov, strength = [], [], []
    for j, pr in enumerate(P):
        team = [v for (_, b), v in x.items() if b == j]
        cap = min(TEAM_MAX, len(pr["tasks"]))
        for v in team:                                                      # (C2) members only in staffed projects
            m.AddImplication(v, y[j])
        m.Add(sum(team) >= TEAM_MIN * y[j])                                 # (C3) team size
        m.Add(sum(team) <= cap * y[j])
        W, covered_w = pr["weight"] or 1, []
        for k, req in enumerate(pr["requirements"]):
            holders = [v for (i, b), v in x.items() if b == j and has_evidence(S[i], pr, req, data)]
            if not holders:
                continue                                                    # no eligible student has evidence
            c = m.NewBoolVar(f"c_{j}_{k}")
            m.Add(c <= sum(holders))
            m.Add(c <= y[j])
            covered_w.append((req["weight"], c))
            cov.append(round(COVERAGE_SCALE * req["weight"] / W) * c)
            if req["critical"]:
                crit.append(req["weight"] * c)
        st_j = m.NewIntVar(0, 100, f"breadth_{j}")
        m.Add(st_j * W <= 100 * sum(w * c for w, c in covered_w) if covered_w else st_j == 0)
        strength.append(st_j)
    dup = defaultdict(list)
    for j, pr in enumerate(P):
        if pr["dup_group"] is not None:
            dup[pr["dup_group"]].append(y[j])
    for ys in dup.values():                                                 # (C4) one project per duplicate title
        m.Add(sum(ys) <= 1)
    mn = m.NewIntVar(0, 100, "min_breadth")
    for j, st_j in enumerate(strength):
        m.Add(mn <= st_j + 100 * (1 - y[j]))
    tb = sum(tie_break(S[i], P[j], data) * v for (i, j), v in x.items())
    order = sum((len(S) - i) * v for (i, _), v in x.items())               # S is sorted by legacy id
    exprs = [sum(crit) if crit else 0, sum(cov) if cov else 0, sum(x.values()), mn, tb, order]
    t0 = time.perf_counter()
    solver, values, statuses = _lexicographic(m, list(zip([n for n, _ in LEVELS], exprs)), list(x.values()) + y, time_limit)
    wall = time.perf_counter() - t0
    proto = m.Proto()
    base = {"variables": len(proto.variables), "constraints": len(proto.constraints), "eligible_pairs": len(x),
            "all_pairs": len(S) * len(P), "wall_s": round(wall, 3),
            "level_status": dict(zip([n for n, _ in LEVELS], statuses))}
    if solver is None:
        return {**base, "status": statuses[-1] if statuses else "INFEASIBLE", "teams": {}, "levels": {}}
    teams = {P[j]["id"]: sorted(S[i]["id"] for (i, b), v in x.items() if b == j and solver.Value(v))
             for j in range(len(P)) if solver.Value(y[j])}
    status = "OPTIMAL" if all(s == "OPTIMAL" for s in statuses) else "FEASIBLE"
    return {**base, "status": status, "teams": teams, "levels": dict(zip([n for n, _ in LEVELS], values))}


def assign_tasks(members: List[int], pr: dict, data: dict) -> List[dict]:
    """Stage 2 (per team, lexicographic CP-SAT): every task exactly one owner, every member at least one task.
    Maximise (1) tasks whose owner has evidence for at least one of its skills, (2) total evidence matches,
    then minimise (3) the peak number of tasks per member, then (4) prefer role-aligned owners."""
    from ortools.sat.python import cp_model

    S = {s["id"]: s for s in data["students"]}
    tasks = pr["tasks"]
    ev = {(a, k): [sk for sk in tasks[k]["skills"] if evidence_for(S[a]["evidence"], sk).state is not EvidenceState.NO_RECORD]
          for a in members for k in range(len(tasks))}
    m = cp_model.CpModel()
    t = {(a, k): m.NewBoolVar(f"t_{a}_{k}") for a in members for k in range(len(tasks))}
    for k in range(len(tasks)):
        m.AddExactlyOne(t[a, k] for a in members)
    peak = m.NewIntVar(0, len(tasks), "peak")
    for a in members:
        m.Add(sum(t[a, k] for k in range(len(tasks))) <= peak)
        m.Add(sum(t[a, k] for k in range(len(tasks))) >= 1)
    role = {(a, k): 1 if tasks[k]["family"] and tasks[k]["family"] in S[a]["families"] else 0 for a, k in t}
    levels = [("owned_with_evidence", sum((1 if ev[a, k] else 0) * v for (a, k), v in t.items())),
              ("evidence_matches", sum(len(ev[a, k]) * v for (a, k), v in t.items())),
              ("neg_peak", -peak),
              ("role_aligned", sum(role[a, k] * v for (a, k), v in t.items()))]
    solver, _, _ = _lexicographic(m, levels, list(t.values()), LEVEL_TIME_LIMIT_S)
    out = []
    for k, task in enumerate(tasks):
        owner = next(a for a in members if solver.Value(t[a, k]))
        out.append({"code": task["code"], "skills": task["skills"], "owner": owner, "owner_evidence": ev[owner, k],
                    "owner_has_evidence": bool(ev[owner, k]), "owner_role_aligned": bool(role[owner, k])})
    return out


# ----------------------------------------------------------------------------- baselines, checks, metrics
def greedy(data: dict) -> Dict[int, List[int]]:
    """Rule-respecting greedy baseline: eligible students in id order join their highest-fit project that has room
    (one project per duplicate title); teams that end below the minimum size are dissolved."""
    P = {p["id"]: p for p in data["projects"]}
    teams: Dict[int, List[int]] = defaultdict(list)
    group_owner: Dict[int, int] = {}
    for st in eligible(data):
        opts = sorted(((-fit(st, p, data)["score_exact"], p["id"]) for p in data["projects"]))
        for neg, pid in opts:
            pr, g = P[pid], P[pid]["dup_group"]
            if neg >= 0 or len(teams[pid]) >= min(TEAM_MAX, len(pr["tasks"])):
                continue
            if g is not None and group_owner.get(g, pid) != pid:
                continue
            teams[pid].append(st["id"])
            if g is not None:
                group_owner[g] = pid
            break
    return {pid: sorted(v) for pid, v in teams.items() if len(v) >= TEAM_MIN}


def violations(teams: Dict[int, List[int]], data: dict) -> List[str]:
    """Hard-constraint check in plain Python, independent of CP-SAT."""
    S = {s["id"]: s for s in data["students"]}
    P = {p["id"]: p for p in data["projects"]}
    out, seen, groups = [], defaultdict(list), defaultdict(list)
    for pid, members in sorted(teams.items()):
        if not members:
            continue
        pr = P.get(pid)
        if not pr:
            out.append(f"project {pid}: not a ready project")
            for mbr in members:
                seen[mbr].append(pid)
            continue
        if pr["dup_group"] is not None:
            groups[pr["dup_group"]].append(pid)
        for mbr in members:
            seen[mbr].append(pid)
            if mbr not in S:
                out.append(f"project {pid}: student #{mbr} is not in the snapshot")
            elif fit(S[mbr], pr, data)["score_exact"] <= 0:
                out.append(f"project {pid}: student #{mbr} has no recorded evidence for this project")
        cap = min(TEAM_MAX, len(pr["tasks"]))
        if not TEAM_MIN <= len(members) <= cap:
            out.append(f"project {pid}: team size {len(members)} outside {TEAM_MIN}..{cap}")
    out += [f"student #{mbr}: on {len(v)} projects {v}" for mbr, v in sorted(seen.items()) if len(v) > 1]
    out += [f"projects {v}: same title, more than one staffed" for v in groups.values() if len(v) > 1]
    return out


def team_metrics(pid: int, members: List[int], data: dict) -> dict:
    S = {s["id"]: s for s in data["students"]}
    pr = next(p for p in data["projects"] if p["id"] == pid)
    members = [mbr for mbr in members if mbr in S]
    pool = eligible(data)
    W = pr["weight"] or 1
    reqs = []
    for req in pr["requirements"]:
        holders = []
        for mbr in members:
            m = next((x for x in fit(S[mbr], pr, data)["matched"] if x["requirement"] == req["skill"]), None)
            if m:
                holders.append({"student_id": mbr, "state": m["state"], "proficiency": m["proficiency"]})
        known = [PROFICIENCY_SCORE[_P(h["proficiency"])] for h in holders if h["proficiency"] != "unknown"]
        reqs.append({"skill": req["skill"], "weight": req["weight"], "critical": req["critical"], "holders": holders,
                     "status": ("verified" if any(h["state"] == "verified" for h in holders) else "unverified") if holders
                     else "no_recorded_evidence",
                     "best_known_level": max(known) if known else None,
                     "pool_has_evidence": any(has_evidence(s, pr, req, data) for s in pool)})
    cov = [r for r in reqs if r["holders"]]
    covered_w = sum(r["weight"] for r in cov)
    crit = [r for r in reqs if r["critical"]]
    known = [r["best_known_level"] for r in cov if r["best_known_level"] is not None]
    return {
        "breadth_pct": round(100.0 * covered_w / W, 1), "breadth_exact": 100.0 * covered_w / W,
        "coverage_points": sum(round(COVERAGE_SCALE * r["weight"] / W) for r in cov),
        "critical_points": sum(r["weight"] for r in cov if r["critical"]),
        "requirements_total": len(reqs), "requirements_covered": len(cov),
        "critical_total": len(crit), "critical_covered": sum(1 for r in crit if r["holders"]),
        "verified_share_pct": round(100.0 * sum(r["weight"] for r in cov if r["status"] == "verified") / covered_w, 1) if covered_w else None,
        "known_level_share_pct": round(100.0 * sum(r["weight"] for r in cov if r["best_known_level"] is not None) / covered_w, 1) if covered_w else None,
        "known_level_avg": round(sum(known) / len(known), 1) if known else None,
        "no_evidence": [r["skill"] for r in reqs if not r["holders"]],
        "critical_no_evidence": [r["skill"] for r in crit if not r["holders"]],
        "no_evidence_in_pool": [r["skill"] for r in reqs if not r["pool_has_evidence"]],
        "requirements": reqs,
    }


def _P(v: str):
    from .skill_evidence import Proficiency
    return Proficiency(v)


def evaluate(teams: Dict[int, List[int]], data: dict) -> dict:
    """Identical metric definitions for every allocation (optimised, greedy, legacy)."""
    ready = {p["id"] for p in data["projects"]}
    per = {pid: team_metrics(pid, mbrs, data) for pid, mbrs in sorted(teams.items()) if pid in ready and mbrs}
    placed = {mbr for pid, mbrs in teams.items() for mbr in mbrs}
    br = [v["breadth_exact"] for v in per.values()]
    crit_total = sum(v["critical_total"] for v in per.values())
    viol = violations(teams, data)
    return {
        "students_placed": len(placed), "eligible_students": len(eligible(data)), "students_total": len(data["students"]),
        "projects_ready": len(ready), "projects_staffed": len(per),
        "avg_breadth_pct": round(sum(br) / len(br), 1) if br else 0.0,
        "min_breadth_pct": round(min(br), 1) if br else 0.0,
        "portfolio_breadth_pct": round(sum(br) / len(ready), 1) if ready else 0.0,
        "coverage_points": sum(v["coverage_points"] for v in per.values()),
        "critical_points": sum(v["critical_points"] for v in per.values()),
        "critical_covered": sum(v["critical_covered"] for v in per.values()), "critical_total": crit_total,
        "requirements_covered": sum(v["requirements_covered"] for v in per.values()),
        "requirements_total": sum(v["requirements_total"] for v in per.values()),
        # same denominators for every allocation: all ready projects, staffed or not
        "requirements_total_ready": sum(len(p["requirements"]) for p in data["projects"]),
        "critical_total_ready": sum(1 for p in data["projects"] for r in p["requirements"] if r["critical"]),
        "students_on_several_projects": sum(1 for mbr in placed if sum(mbr in v for v in teams.values()) > 1),
        "constraint_violations": len(viol), "violations": viol, "_per": per,
    }


# ----------------------------------------------------------------------------- explanations
_LEVEL_TEXT = {
    "critical_points": "covered critical-requirement weight would fall from {a} to {b}",
    "coverage_points": "evidence coverage points would fall from {a} to {b}",
    "students_placed": "students placed would fall from {a} to {b}",
    "min_breadth": "the weakest team's evidence breadth would fall from {a}% to {b}%",
    "tie_break": "the tie-break score (verified evidence, known proficiency, role alignment) would fall from {a} to {b}",
    "stable_order": "every quality level is equal; the documented final tie-break (lower legacy id first) decided",
}


def explain_unplaced(st: dict, opt: dict, data: dict) -> dict:
    fits = sorted(((fit(st, p, data)["score"], p["id"]) for p in data["projects"]), key=lambda x: (-x[0], x[1]))
    best = fits[0][0] if fits else 0.0
    cf = optimise(data, force=st["id"])
    out = {"student_id": st["id"], "best_fit": best, "best_projects": [pid for f, pid in fits if f == best and f > 0],
           "eligible_projects": sum(1 for f, _ in fits if f > 0), "forced_status": cf["status"], "forced_teams": cf.get("teams") or {}}
    if not cf.get("teams"):
        out["code"], out["reason"] = "NO_FEASIBLE_TEAM", (
            f"No allocation that includes #{st['id']} satisfies the hard rules (team size {TEAM_MIN}..{TEAM_MAX}, "
            f"one team per student, one project per duplicate title); solver status {cf['status']}.")
        return out
    placed = {m for v in opt["teams"].values() for m in v}
    displaced = sorted(placed - {m for v in cf["teams"].values() for m in v})
    for name, _ in LEVELS:
        a, b = opt["levels"].get(name), cf["levels"].get(name)
        if a is not None and b is not None and b < a:
            out["code"] = "LOWER_" + name.upper()
            out["reason"] = (f"Re-solved with #{st['id']} forced in (same rules and objective order): "
                             + _LEVEL_TEXT[name].format(a=a, b=b)
                             + (f"; #{', #'.join(map(str, displaced))} would leave their team." if displaced else "."))
            return out
    out["code"] = "TIE"
    out["reason"] = (f"Tie: an equally good allocation places #{st['id']}"
                     + (f" instead of #{', #'.join(map(str, displaced))}" if displaced else "")
                     + "; the deterministic solver kept the other one.")
    return out


# ----------------------------------------------------------------------------- full pipeline
def run(snapshot_path: Optional[Path] = None, snapshot: Optional[dict] = None) -> dict:
    path = Path(snapshot_path or DEFAULT_SNAPSHOT)
    snap = snapshot if snapshot is not None else json.loads(path.read_text("utf-8"))
    data = map_snapshot(snap)
    opt = optimise(data)
    S = {s["id"]: s for s in data["students"]}
    P = {p["id"]: p for p in data["projects"]}
    ev = evaluate(opt["teams"], data)

    teams_out = []
    for pid, members in opt["teams"].items():
        pr, met = P[pid], ev["_per"][pid]
        tasks = assign_tasks(members, pr, data)
        teams_out.append({
            "project_id": pid, "title": pr["title"], "status": pr["status"], "task_count": len(pr["tasks"]),
            "warnings": pr["warnings"], "metrics": {k: v for k, v in met.items() if k not in ("requirements", "breadth_exact")},
            "requirements": met["requirements"], "tasks": tasks,
            "members": [{"student_id": mbr, "roles": sorted(S[mbr]["families"]), "major": S[mbr]["major"],
                         "fit": {k: v for k, v in fit(S[mbr], pr, data).items() if k != "score_exact"},
                         "tasks": [t["code"] for t in tasks if t["owner"] == mbr]} for mbr in members]})
    teams_out.sort(key=lambda t: (-t["metrics"]["breadth_pct"], t["project_id"]))

    placed = {m for v in opt["teams"].values() for m in v}
    unplaced = [explain_unplaced(s, opt, data) for s in eligible(data) if s["id"] not in placed]
    not_eligible = []
    for s in data["students"]:
        if s["status"] == "ELIGIBLE":
            continue
        rel = sorted({(r["requirement"], r["legacy_skill"], r["match"]) for p in data["projects"]
                      for r in fit(s, p, data)["related"]})
        not_eligible.append({"student_id": s["id"], "code": s["status"], "reason": s["status_detail"],
                             "roles": sorted(s["families"]), "skill_records": len(s["rows"]),
                             "related_hints": [{"requirement": a, "legacy_skill": b, "match": c} for a, b, c in rel][:5]})

    staffed_groups = {P[pid]["dup_group"] for pid in opt["teams"] if P[pid]["dup_group"] is not None}
    unstaffed = []
    for pr in data["projects"]:
        if pr["id"] in opt["teams"]:
            continue
        n = sum(1 for s in eligible(data) if fit(s, pr, data)["score_exact"] > 0)
        if n < TEAM_MIN:
            code, reason = "TOO_FEW_STUDENTS_WITH_EVIDENCE", (f"{n} eligible student(s) have recorded evidence for its "
                                                              f"requirements; a team needs at least {TEAM_MIN}")
        elif pr["dup_group"] in staffed_groups:
            code, reason = "DUPLICATE_TITLE_STAFFED", "another project with the same title is staffed"
        else:
            code, reason = "STUDENTS_PROPOSED_ELSEWHERE", (f"{n} eligible students have evidence, but the best proposal "
                                                           "under the objective order uses them on other projects")
        unstaffed.append({"project_id": pr["id"], "title": pr["title"], "code": code, "reason": reason,
                          "students_with_evidence": n})

    legacy: Dict[int, List[int]] = defaultdict(list)
    for a in snap.get("legacy_assignments", []):
        if a["student_id"] not in legacy[a["project_id"]]:
            legacy[a["project_id"]].append(a["student_id"])
    strip = lambda e: {k: v for k, v in e.items() if k != "_per"}                       # noqa: E731
    rows = [r for s in data["students"] for r in s["rows"]]
    ver = sum(1 for s in data["students"] for e in s["evidence"].values() for r in e.records if r.verification.value == "verified")
    elig = eligible(data)
    checks = {
        "optimum_constraint_violations": ev["violations"],
        "solver_vs_evaluator": {n: [opt["levels"].get(n), ev.get(n) if n != "min_breadth" else
                                    (math.floor(min(v["breadth_exact"] for v in ev["_per"].values()) + 1e-9) if ev["_per"] else None)]
                                for n in ("critical_points", "coverage_points", "students_placed", "min_breadth")},
    }
    checks["consistent"] = not ev["violations"] and all(a == b for a, b in checks["solver_vs_evaluator"].values())
    return {
        "generated_at": time.strftime("%Y-%m-%dT%H:%M:%S"), "source": path.name if snapshot is None or snapshot_path else "inline",
        "policies": POLICIES,
        "decision": {"status": "PROPOSAL", "final_decision_by": "company",
                     "note": "Proposed teams only. Nothing is assigned until the company accepts a team for its project."},
        "data": {"students_in_snapshot": len(data["students"]), "eligible_students": len(elig),
                 "student_status_counts": {c: sum(1 for s in data["students"] if s["status"] == c)
                                           for c in ("ELIGIBLE", "NO_MATCHING_EVIDENCE", "ROLE_ONLY_NO_EVIDENCE", "NO_PROFILE_DATA")},
                 "skill_records": len(rows), "verified_records": ver, "unverified_records": len(rows) - ver,
                 "unknown_level_records": sum(1 for r in rows if not r.get("level")),
                 "projects_ready": len(data["projects"]), "projects_not_ready": data["not_ready"],
                 "ready_project_warnings": [{"project_id": p["id"], "title": p["title"], "warnings": p["warnings"]}
                                            for p in data["projects"] if p["warnings"]],
                 "tasks": sum(len(p["tasks"]) for p in data["projects"])},
        "model": {
            "solver": "OR-Tools CP-SAT, lexicographic (one level at a time, each level locked before the next), single worker, seed 7",
            "variables": ["x[i,p] in {0,1}: eligible student i joins ready project p (only pairs with evidence fit > 0)",
                          "y[p] in {0,1}: project p is staffed",
                          "c[p,s] in {0,1}: requirement s of p is covered by a member's recorded evidence (only where some eligible student has evidence)",
                          "breadth[p] in 0..100: covered requirement weight / total weight of p (%)",
                          "min_breadth: weakest staffed team"],
            "constraints": ["sum_p x[i,p] <= 1 (one team per student)",
                            f"{TEAM_MIN}*y[p] <= sum_i x[i,p] <= min({TEAM_MAX}, #tasks_p)*y[p] (team size)",
                            "x[i,p] => y[p]", "at most one staffed project per duplicate title",
                            "c[p,s] <= sum of x[i,p] over students with evidence for s;  c[p,s] <= y[p]",
                            "breadth[p]*W_p <= 100*sum_s w_s*c[p,s];  min_breadth <= breadth[p] + 100*(1-y[p])"],
            "objective_levels": [{"name": n, "meaning": d} for n, d in LEVELS],
            "fit": "fit[i,p] = 100 * (weight of p's requirements with recorded evidence of i) / (total requirement weight of p). Proficiency, verification and role are shown separately and are not part of fit.",
            "stage2": "per team: every task exactly one owner, every member >= 1 task; maximise tasks whose owner has evidence, then evidence matches, then minimise peak load, then role alignment",
            "critical": "critical requirement = needed by 2 or more tasks, or project skill weight 2 or more"},
        "solver": {k: opt.get(k) for k in ("status", "levels", "level_status", "wall_s", "variables", "constraints",
                                           "eligible_pairs", "all_pairs")},
        "teams": teams_out, "unplaced": unplaced, "not_eligible": not_eligible, "unstaffed_projects": unstaffed,
        "fit_matrix": {"students": [s["id"] for s in elig],
                       "projects": [{"id": p["id"], "title": p["title"]} for p in data["projects"]],
                       "scores": [[fit(s, p, data)["score"] for p in data["projects"]] for s in elig]},
        "comparison": {"optimised": strip(ev), "greedy_baseline": strip(evaluate(greedy(data), data)),
                       "legacy_assignments": strip(evaluate(dict(legacy), data))},
        "checks": checks,
    }


def main(argv=None) -> int:
    argv = sys.argv[1:] if argv is None else argv
    res = run(Path(argv[0]) if argv else None)
    if len(argv) > 1:
        Path(argv[1]).write_text(json.dumps(res, ensure_ascii=False, indent=1), "utf-8")
    sys.stdout.reconfigure(encoding="utf-8")
    print(json.dumps({"solver": res["solver"], "comparison": {k: {a: b for a, b in v.items() if a != "violations"}
                                                              for k, v in res["comparison"].items()},
                      "teams": [(t["project_id"], [m["student_id"] for m in t["members"]], t["metrics"]["breadth_pct"])
                                for t in res["teams"]], "checks": res["checks"]["consistent"]}, ensure_ascii=False, indent=1))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
