"""LOCAL DEMO MODE: the real backend on an isolated demo database, with the FAST_TEST_MODE fixture
replies standing in for the LLM (packages/project-intelligence/tests/fast_mode.py).

    python apps/backend/scripts/demo_server.py [--port 8000] [--engine real|toy] [--keep]

What is real: HTTP API, auth, SQLite + migrations, background analysis runner, the 11-agent
orchestrator, plan compiler, Career Engine skill mapping, matching, assignment, evaluation gates.
What is NOT real: the agents' and reviewer's text (deterministic fixtures, the same plan for any brief).

Safety: refuses when QOYN_ENV is production, binds to 127.0.0.1 only, never touches the normal
database (it uses <data home>/demo/demo.db, wiped on start unless --keep), and the fixture module is
not part of any installed package, so production code paths cannot reach it.
"""
import argparse
import os
import sys
import time
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(ROOT / "packages" / "project-intelligence" / "tests"))

STUDENTS = [  # (name, path role, hours/week, profile text) -- fictional
    ("Lina Haddad", "fullstack", 2.5,
     "Built a booking system in Python with PostgreSQL; wrote SQL migrations and used Git for every change."),
    ("Omar Saleh", "fullstack", 6,
     "Full-stack student: REST APIs in Python with Flask, JavaScript frontends, Git and code review."),
    ("Sara Nasser", "fullstack", 0,
     "Python and SQL coursework; no time this term because of exams."),
    ("Karim Aziz", "ml_engineer", 8,
     "Machine learning projects in Python: classification models with scikit-learn and pandas."),
    ("Hana Youssef", "ml_engineer", 1,
     "Data science student; machine learning with Python notebooks."),
    ("Nour Khalil", "pentester", 5,
     "Web application security testing, Docker hardening, OWASP Top 10 reviews, Linux."),
    ("Ali Mansour", "algorithm_engineer", 10,
     "Competitive programmer: algorithms and data structures in C++ and Python."),
]


def main() -> None:
    ap = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    ap.add_argument("--port", type=int, default=8000)
    ap.add_argument("--engine", choices=("real", "toy"), default="real")
    ap.add_argument("--keep", action="store_true", help="keep the existing demo database")
    a = ap.parse_args()

    if (os.environ.get("QOYN_ENV") or "").strip().lower() in {"production", "prod", "live"}:
        sys.exit("demo mode is never allowed when QOYN_ENV is production")
    os.environ["QOYN_FAST_TEST_MODE"] = "1"

    from fast_mode import FastModeLLM
    from qoyn_backend.app import create_app
    from qoyn_backend.auth import create_organization, create_user, issue_token
    from qoyn_backend.db import Database, default_data_dir, default_db_path
    from qoyn_backend.portal_api import PortalState
    from qoyn_backend.service import EngineService
    from qoyn_backend.workflow import ThreadRunner, Workflow
    from qoyn_shared import projects as P
    import uvicorn

    demo_dir = default_data_dir() / "demo"
    db_path = demo_dir / "demo.db"
    assert db_path.resolve() != Path(default_db_path()).resolve(), "demo must not use the normal database"
    demo_dir.mkdir(parents=True, exist_ok=True)
    if not a.keep:
        for f in demo_dir.glob("demo.db*"):
            f.unlink()

    if a.engine == "toy":
        from pi_testkit import make_toy_engine
        svc = EngineService(factory=make_toy_engine)
    else:
        svc = EngineService()
    t0 = time.time()
    svc.engine()                                   # load once now so analysis and profiles take seconds
    print(f"engine ({a.engine}) loaded in {time.time() - t0:.1f}s, linker={svc.linker}", flush=True)

    db = Database(str(db_path))
    llm = FastModeLLM()
    wf = Workflow(db, svc, llm_factory=lambda: llm, runner=ThreadRunner(), upload_dir=str(demo_dir / "uploads"),
                  orchestrator_kw={"sleep": lambda s: None})
    creds = demo_dir / "demo_credentials.txt"
    if not a.keep or not creds.exists():
        org = create_organization(db, "Cedar Family Clinic (demo)")
        lines = ["QOYN LOCAL DEMO -- fictional accounts on an isolated demo database. Paste a token into the portal login.", ""]
        cid = create_user(db, "company", "Clinic project manager (demo)", org)
        lines.append(f"company  Clinic project manager      {issue_token(db, cid, 'demo')}")
        for name, role, hours, text in STUDENTS:
            uid = create_user(db, "student", name)
            wf.update_profile(_principal(db, uid), P.StudentProfileIn(path_role_key=role, weekly_hours=hours, profile_text=text))
            lines.append(f"student  {name:<16} {role:<18} {hours:>4} h/wk  {issue_token(db, uid, 'demo')}")
        creds.write_text("\n".join(lines) + "\n", "utf-8")
    print(f"demo database: {db_path}\ncredentials:   {creds}", flush=True)

    app = create_app(svc, PortalState(lambda: db, lambda d: wf))
    uvicorn.run(app, host="127.0.0.1", port=a.port, log_level="warning")


def _principal(db, uid):
    from qoyn_backend.auth import Principal
    u = db.one("SELECT id, role, organization_id, display_name FROM users WHERE id = ?", (uid,))
    return Principal(user_id=u["id"], role=u["role"], display_name=u["display_name"], organization_id=u["organization_id"])


if __name__ == "__main__":
    main()
