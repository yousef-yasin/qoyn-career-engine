"""Team allocation routes: the optimizer's analysis (GET /v1/allocation) and the company review workflow
(/v1/allocation/proposals*). The optimizer only PROPOSES teams; the company of the owning organisation decides.

Snapshot: the external, read-only legacy snapshot (qoyn_projects.allocation.DEFAULT_SNAPSHOT). It is read as bytes,
hashed (SHA-256) and parsed in memory; it is never written. A proposal is tied to the snapshot hash it was computed
from, so a changed snapshot makes pending proposals stale.

Ownership: a legacy project belongs to the organisation recorded in legacy_project_owners (set by an admin with
``python -m qoyn_backend.admin link-legacy-project``). Company users see and decide only their organisation's
proposals; anything else is 404, like the other portal routes.
"""
from __future__ import annotations

import copy
import hashlib
import json
import re
import threading
from pathlib import Path
from typing import Dict, List, Optional, Tuple

from fastapi import APIRouter, Depends, Request

from qoyn_shared import API_VERSION, ErrorResponse
from qoyn_shared.allocation import (AcceptIn, AllocationProposal, AllocationResponse, ProposalList, ProposalRefresh,
                                    RejectIn)

from .auth import Principal, require_role
from .db import Database
from .workflow import WorkflowError

router = APIRouter(prefix=f"/{API_VERSION}/allocation", tags=["allocation"])
_E = {s: {"model": ErrorResponse} for s in (401, 403, 404, 409, 422)}
_reviewer = require_role("company", "admin")
_cache: Dict[Tuple[str, str], dict] = {}
_cache_lock = threading.Lock()


# ----------------------------------------------------------------------------- snapshot + engine (read-only)
def _snapshot_path() -> Path:
    from qoyn_projects import allocation as AL   # lazy: OR-Tools is only loaded when these routes are used
    return Path(AL.DEFAULT_SNAPSHOT)


def read_snapshot(path: Optional[Path] = None) -> Tuple[Path, str, dict]:
    path = path or _snapshot_path()
    if not path.exists():
        raise WorkflowError(404, "LEGACY_SNAPSHOT_MISSING", path.name)
    raw = path.read_bytes()
    return path, hashlib.sha256(raw).hexdigest(), json.loads(raw.decode("utf-8"))


def analyse(path: Path, sha: str, snap: dict, tag: str = "full") -> dict:
    """Deterministic: same snapshot bytes (and same exclusions) -> same result, so it is cached by hash."""
    from qoyn_projects import allocation as AL
    key = (sha, tag)
    with _cache_lock:
        if key not in _cache:
            if len(_cache) > 8:
                _cache.clear()
            _cache[key] = AL.run(path, snapshot=snap)
        return _cache[key]


def _without(snap: dict, projects: set, students: set) -> dict:
    """Snapshot copy without decided projects and their accepted students (the original is never modified)."""
    s = copy.deepcopy(snap)
    s["students"] = [u for u in s.get("students", []) if u["id"] not in students]
    s["projects"] = [p for p in s.get("projects", []) if p["id"] not in projects]
    s["tasks"] = [t for t in s.get("tasks", []) if t["project_id"] not in projects]
    for k in ("user_skills", "selected_role", "selected_path"):
        s[k] = [r for r in s.get(k, []) if r.get("user_id") not in students]
    return s


def current_analysis(db: Database, path: Optional[Path] = None) -> Tuple[Path, str, dict, set, set]:
    """The optimizer's view of the snapshot MINUS accepted teams: an accepted project or student is never
    re-allocated, neither in the analysis page nor in new proposals."""
    path, sha, snap = read_snapshot(path)
    lp, ls = accepted_locks(db)
    res = analyse(path, sha, _without(snap, lp, ls), tag=f"excl:{sorted(lp)}:{sorted(ls)}") if lp or ls else analyse(path, sha, snap)
    return path, sha, res, lp, ls


def owned_projects(db: Database, p: Principal) -> set:
    return {r["legacy_project_id"] for r in db.q("SELECT legacy_project_id FROM legacy_project_owners WHERE organization_id = ?",
                                                  (p.organization_id,))}


_OTHER_IDS = re.compile(r"^same title as project\(s\) [0-9, ]+:")


def company_warnings(ws: List[str]) -> List[str]:
    """Warnings may name other projects (duplicate titles); companies get the fact without the other ids."""
    return [_OTHER_IDS.sub("same title as another project:", w) for w in ws]


COMPANY_REDACTED = ["other organisations' projects and teams", "students without evidence for the organisation's projects",
                    "unplaced and non-eligible student lists", "baseline and consistency violation details"]


def scoped(res: dict, p: Principal, db: Database, lp: set, ls: set) -> dict:
    """Server-side filtering. Admin: everything. Company: only projects linked to its organisation, their proposed
    teams, and students with recorded evidence for those projects; cross-project student lists are withheld.
    Only aggregate counts (no ids, titles or evidence) remain from the rest of the portfolio."""
    out = copy.deepcopy(res)                                   # never mutate the cached engine result
    if p.role == "admin":
        out["scope"] = {"viewer_role": "admin", "organization_id": None, "project_ids": [x["id"] for x in res["fit_matrix"]["projects"]],
                        "locked_projects": len(lp), "locked_students": len(ls), "redacted": []}
        return out
    own = owned_projects(db, p)
    out["teams"] = [t for t in out["teams"] if t["project_id"] in own]
    for t in out["teams"]:
        t["warnings"] = company_warnings(t["warnings"])
    out["unplaced"], out["not_eligible"] = [], []
    out["unstaffed_projects"] = [u for u in out["unstaffed_projects"] if u["project_id"] in own]
    d = out["data"]
    d["projects_not_ready"] = [x for x in d["projects_not_ready"] if x["project_id"] in own]
    d["ready_project_warnings"] = [{**x, "warnings": company_warnings(x["warnings"])} for x in d["ready_project_warnings"]
                                   if x["project_id"] in own]
    fm = out["fit_matrix"]
    cols = [j for j, x in enumerate(fm["projects"]) if x["id"] in own]
    rows = [i for i in range(len(fm["students"])) if any(fm["scores"][i][j] > 0 for j in cols)]
    out["fit_matrix"] = {"students": [fm["students"][i] for i in rows], "projects": [fm["projects"][j] for j in cols],
                         "scores": [[fm["scores"][i][j] for j in cols] for i in rows]}
    for m in out["comparison"].values():
        m["violations"] = []
    out["checks"]["optimum_constraint_violations"] = []
    out["scope"] = {"viewer_role": "company", "organization_id": p.organization_id, "project_ids": [x["id"] for x in out["fit_matrix"]["projects"]],
                    "locked_projects": len(lp), "locked_students": len(ls), "redacted": COMPANY_REDACTED}
    return out


# ----------------------------------------------------------------------------- persistence
def _content(team: dict, sha: str) -> str:
    body = {"snapshot": sha, "project": team["project_id"], "members": sorted(m["student_id"] for m in team["members"]),
            "tasks": sorted((t["code"], t["owner"]) for t in team["tasks"])}
    return hashlib.sha256(json.dumps(body, sort_keys=True).encode()).hexdigest()


def _team_summary(team: dict) -> dict:
    return {"metrics": team["metrics"], "warnings": team["warnings"],
            "members": [{"student_id": m["student_id"], "fit_score": m["fit"]["score"],
                         "evidence": [{"requirement": x["requirement"], "state": x["state"], "proficiency": x["proficiency"]}
                                      for x in m["fit"]["matched"]]} for m in team["members"]],
            "task_owners": [{"task_code": t["code"], "student_id": t["owner"], "has_evidence": t["owner_has_evidence"]}
                            for t in team["tasks"]]}


def _audit(c, p: Principal, action: str, eid: int, detail: dict) -> None:
    c.execute("INSERT INTO audit_log(user_id, action, entity, entity_id, detail_json) VALUES (?, ?, ?, ?, ?)",
              (p.user_id, action, "allocation_proposal", eid, json.dumps(detail, ensure_ascii=False)))


def accepted_locks(db: Database) -> Tuple[set, set]:
    rows = db.q("SELECT p.legacy_project_id, m.legacy_student_id FROM allocation_proposals p "
                "JOIN allocation_proposal_members m ON m.proposal_id = p.id WHERE p.status = 'accepted'")
    return {r["legacy_project_id"] for r in rows}, {r["legacy_student_id"] for r in rows}


def refresh(db: Database, p: Principal, path: Optional[Path] = None) -> dict:
    """Re-run the optimizer on the snapshot minus accepted teams and persist the result as proposals.
    Identical teams keep their pending version; a rejected identical team is not re-proposed; a different team
    supersedes the pending one with version + 1; pending proposals absent from the new result are superseded."""
    path, sha, res, lp, ls = current_analysis(db, path)
    created = superseded = unchanged = 0
    created_p, unchanged_p, superseded_p = set(), set(), set()
    with db.tx() as c:
        run_id = c.execute("INSERT INTO allocation_runs(snapshot_name, snapshot_sha256, solver_status, excluded_json, created_by) "
                           "VALUES (?, ?, ?, ?, ?)", (path.name, sha, res["solver"]["status"],
                                                      json.dumps({"projects": sorted(lp), "students": sorted(ls)}), p.user_id)).lastrowid
        proposed = set()
        for team in res["teams"]:
            pid, h = team["project_id"], _content(team, sha)
            proposed.add(pid)
            if pid in lp:                                   # cannot happen (excluded), kept as a guard
                continue
            latest = c.execute("SELECT id, version, status, content_sha256 FROM allocation_proposals WHERE legacy_project_id = ? "
                               "ORDER BY version DESC LIMIT 1", (pid,)).fetchone()
            if latest and latest["content_sha256"] == h and latest["status"] in ("pending", "rejected"):
                unchanged += 1
                unchanged_p.add(pid)
                continue
            if c.execute("SELECT 1 FROM allocation_proposals WHERE legacy_project_id = ? AND status = 'pending'", (pid,)).fetchone():
                superseded_p.add(pid)
            superseded += c.execute("UPDATE allocation_proposals SET status = 'superseded', superseded_at = datetime('now') "
                                    "WHERE legacy_project_id = ? AND status = 'pending'", (pid,)).rowcount
            prop_id = c.execute("INSERT INTO allocation_proposals(run_id, legacy_project_id, project_title, version, content_sha256, team_json) "
                                "VALUES (?, ?, ?, ?, ?, ?)", (run_id, pid, team["title"], (latest["version"] if latest else 0) + 1, h,
                                                              json.dumps(_team_summary(team), ensure_ascii=False))).lastrowid
            c.executemany("INSERT INTO allocation_proposal_members(proposal_id, legacy_student_id, fit_score) VALUES (?, ?, ?)",
                          [(prop_id, m["student_id"], m["fit"]["score"]) for m in team["members"]])
            c.executemany("INSERT INTO allocation_task_owners(proposal_id, task_code, legacy_student_id, has_evidence) VALUES (?, ?, ?, ?)",
                          [(prop_id, t["code"], t["owner"], int(t["owner_has_evidence"])) for t in team["tasks"]])
            created += 1
            created_p.add(pid)
        stale = [r["id"] for r in c.execute("SELECT id, legacy_project_id FROM allocation_proposals WHERE status = 'pending'").fetchall()
                 if r["legacy_project_id"] not in proposed]
        for sid in stale:
            superseded_p.add(c.execute("SELECT legacy_project_id FROM allocation_proposals WHERE id = ?", (sid,)).fetchone()[0])
            c.execute("UPDATE allocation_proposals SET status = 'superseded', superseded_at = datetime('now') WHERE id = ?", (sid,))
        superseded += len(stale)
        _audit(c, p, "allocation.refresh", run_id, {"snapshot_sha256": sha, "created": created, "superseded": superseded})
    if p.role == "admin":
        return {"run_id": run_id, "snapshot_sha256": sha, "solver_status": res["solver"]["status"], "created": created,
                "superseded": superseded, "unchanged": unchanged, "locked_projects": sorted(lp), "locked_students": sorted(ls)}
    own = owned_projects(db, p)                                     # company: only its own projects and students
    own_students = {x["legacy_student_id"] for x in db.q(
        "SELECT m.legacy_student_id FROM allocation_proposal_members m JOIN allocation_proposals ap ON ap.id = m.proposal_id "
        "JOIN legacy_project_owners o ON o.legacy_project_id = ap.legacy_project_id "
        "WHERE ap.status = 'accepted' AND o.organization_id = ?", (p.organization_id,))}
    return {"run_id": run_id, "snapshot_sha256": sha, "solver_status": res["solver"]["status"], "created": len(created_p & own),
            "superseded": len(superseded_p & own), "unchanged": len(unchanged_p & own), "locked_projects": sorted(lp & own),
            "locked_students": sorted(ls & own_students)}


def _visible(db: Database, p: Principal, where: str = "1=1", args=()) -> List[dict]:
    if p.role == "admin":
        sql, a = f"SELECT ap.*, o.organization_id AS owner_org FROM allocation_proposals ap " \
                 f"LEFT JOIN legacy_project_owners o ON o.legacy_project_id = ap.legacy_project_id WHERE {where}", tuple(args)
    else:
        sql, a = f"SELECT ap.*, o.organization_id AS owner_org FROM allocation_proposals ap " \
                 f"JOIN legacy_project_owners o ON o.legacy_project_id = ap.legacy_project_id " \
                 f"WHERE o.organization_id = ? AND {where}", (p.organization_id, *args)
    return db.q(sql + " ORDER BY ap.legacy_project_id, ap.version DESC", a)


def _out(db: Database, p: Principal, r: dict) -> dict:
    team = json.loads(r["team_json"])
    run = db.one("SELECT snapshot_sha256 FROM allocation_runs WHERE id = ?", (r["run_id"],))
    members = [m["student_id"] for m in team["members"]]
    conflicts = []
    if r["status"] == "pending" and members:
        conflicts = sorted({x["legacy_student_id"] for x in db.q(
            "SELECT m.legacy_student_id FROM allocation_proposal_members m JOIN allocation_proposals ap ON ap.id = m.proposal_id "
            f"WHERE ap.status = 'accepted' AND ap.legacy_project_id <> ? AND m.legacy_student_id IN ({','.join('?' * len(members))})",
            (r["legacy_project_id"], *members))})
    decision = None
    if r["status"] in ("accepted", "rejected"):
        u = db.one("SELECT display_name FROM users WHERE id = ?", (r["decided_by"],))
        same = p.role == "admin" or r["decided_org"] == p.organization_id
        decision = {"decision": r["status"], "decided_by_user_id": r["decided_by"] if same else 0,
                    "decided_by": (u["display_name"] if u else "") if same else "another organisation",
                    "organization_id": r["decided_org"], "decided_at": r["decided_at"], "rejection_reason": r["rejection_reason"]}
    return {"id": r["id"], "project_id": r["legacy_project_id"], "project_title": r["project_title"], "version": r["version"],
            "status": r["status"], "run_id": r["run_id"], "snapshot_sha256": run["snapshot_sha256"], "created_at": r["created_at"],
            "superseded_at": r["superseded_at"], "members": team["members"], "task_owners": team["task_owners"],
            "metrics": team["metrics"], "warnings": team["warnings"] if p.role == "admin" else company_warnings(team["warnings"]),
            "decision": decision, "conflicts": conflicts,
            "can_decide": p.role == "company" and r["status"] == "pending" and r["owner_org"] == p.organization_id}


def get_proposal(db: Database, p: Principal, prop_id: int) -> dict:
    rows = _visible(db, p, "ap.id = ?", (prop_id,))
    if not rows:
        raise WorkflowError(404, "PROPOSAL_NOT_FOUND")
    return rows[0]


def decide(db: Database, p: Principal, prop_id: int, version: int, accept: bool, reason: Optional[str] = None,
           path: Optional[Path] = None) -> dict:
    if p.role != "company":
        raise WorkflowError(403, "FORBIDDEN_ROLE", "only the owning company decides")
    get_proposal(db, p, prop_id)                                        # 404 unless it belongs to p's organisation
    sha_now = None
    if accept:
        try:
            _, sha_now, _ = read_snapshot(path)
        except WorkflowError:
            raise WorkflowError(409, "PROPOSAL_STALE", "the legacy snapshot is unavailable; the proposal cannot be verified")
    with db.tx() as c:                                                  # BEGIN IMMEDIATE: checks + write are atomic
        r = c.execute("SELECT ap.*, ar.snapshot_sha256 FROM allocation_proposals ap JOIN allocation_runs ar ON ar.id = ap.run_id "
                      "JOIN legacy_project_owners o ON o.legacy_project_id = ap.legacy_project_id "
                      "WHERE ap.id = ? AND o.organization_id = ?", (prop_id, p.organization_id)).fetchone()
        if r is None:                                                   # ownership re-checked atomically
            raise WorkflowError(404, "PROPOSAL_NOT_FOUND")
        if r["status"] in ("accepted", "rejected"):
            raise WorkflowError(409, "PROPOSAL_ALREADY_DECIDED", f"already {r['status']}")
        if r["status"] == "superseded" or r["version"] != version:
            raise WorkflowError(409, "PROPOSAL_STALE", f"current version differs (requested {version}, proposal {r['version']}, "
                                                        f"status {r['status']}); refresh and review again")
        if accept:
            if sha_now != r["snapshot_sha256"]:
                raise WorkflowError(409, "PROPOSAL_STALE", "the legacy snapshot changed since this proposal was computed; refresh")
            clash = [x[0] for x in c.execute(
                "SELECT DISTINCT m2.legacy_student_id FROM allocation_proposal_members m1 "
                "JOIN allocation_proposal_members m2 ON m2.legacy_student_id = m1.legacy_student_id "
                "JOIN allocation_proposals ap2 ON ap2.id = m2.proposal_id "
                "WHERE m1.proposal_id = ? AND ap2.status = 'accepted' AND ap2.legacy_project_id <> ? ORDER BY 1",
                (prop_id, r["legacy_project_id"])).fetchall()]
            if c.execute("SELECT 1 FROM allocation_proposals WHERE legacy_project_id = ? AND status = 'accepted'",
                         (r["legacy_project_id"],)).fetchone():
                raise WorkflowError(409, "PROJECT_ALREADY_ACCEPTED", "this project already has an accepted team")
            if clash:
                raise WorkflowError(409, "STUDENT_ALREADY_ACCEPTED", "already in an accepted team: " + ", ".join(f"#{x}" for x in clash))
        n = c.execute("UPDATE allocation_proposals SET status = ?, decided_by = ?, decided_org = ?, decided_at = datetime('now'), "
                      "rejection_reason = ? WHERE id = ? AND status = 'pending' AND version = ?",
                      ("accepted" if accept else "rejected", p.user_id, p.organization_id,
                       None if accept else ((reason or "").strip() or None), prop_id, version)).rowcount
        if n != 1:
            raise WorkflowError(409, "PROPOSAL_ALREADY_DECIDED")
        _audit(c, p, "allocation.accept" if accept else "allocation.reject", prop_id,
               {"project_id": r["legacy_project_id"], "version": version, "reason": None if accept else reason})
    return _out(db, p, get_proposal(db, p, prop_id))


def list_proposals(db: Database, p: Principal, status: Optional[str] = None) -> dict:
    rows = _visible(db, p, "ap.status = ?", (status,)) if status else _visible(db, p)
    unlinked = sorted({r["legacy_project_id"] for r in rows if r["owner_org"] is None}) if p.role == "admin" else []
    return {"viewer_role": p.role, "proposals": [_out(db, p, r) for r in rows], "unlinked_project_ids": unlinked}


# ----------------------------------------------------------------------------- routes
def _db(request: Request) -> Database:
    return request.app.state.portal.db


@router.get("", response_model=AllocationResponse, responses={401: _E[401], 403: _E[403], 404: _E[404]},
            summary="Proposed student-to-project teams (OR-Tools CP-SAT) over recorded skill evidence; the company decides")
def allocation(request: Request, p: Principal = Depends(_reviewer)):    # students: 403 (never public)
    db = _db(request)
    _, _, res, lp, ls = current_analysis(db)
    return scoped(res, p, db, lp, ls)


@router.post("/proposals/refresh", response_model=ProposalRefresh, responses=_E,
             summary="Re-run the optimizer (excluding accepted teams) and store the result as pending proposals")
def refresh_route(request: Request, p: Principal = Depends(_reviewer)):
    return refresh(_db(request), p)


@router.get("/proposals", response_model=ProposalList, responses=_E,
            summary="Team proposals of the caller's organisation (admin: all, incl. projects not linked to a company)")
def list_route(request: Request, status: Optional[str] = None, p: Principal = Depends(_reviewer)):
    if status not in (None, "pending", "accepted", "rejected", "superseded"):
        raise WorkflowError(422, "INVALID_STATUS")
    return list_proposals(_db(request), p, status)


@router.get("/proposals/{proposal_id}", response_model=AllocationProposal, responses=_E, summary="One team proposal")
def get_route(proposal_id: int, request: Request, p: Principal = Depends(_reviewer)):
    db = _db(request)
    return _out(db, p, get_proposal(db, p, proposal_id))


@router.post("/proposals/{proposal_id}/accept", response_model=AllocationProposal, responses=_E,
             summary="Company accepts the proposed team (final; requires the current version and unchanged snapshot)")
def accept_route(proposal_id: int, body: AcceptIn, request: Request, p: Principal = Depends(_reviewer)):
    return decide(_db(request), p, proposal_id, body.version, accept=True)


@router.post("/proposals/{proposal_id}/reject", response_model=AllocationProposal, responses=_E,
             summary="Company rejects the proposed team, with an optional reason (final)")
def reject_route(proposal_id: int, body: RejectIn, request: Request, p: Principal = Depends(_reviewer)):
    return decide(_db(request), p, proposal_id, body.version, accept=False, reason=body.reason)
