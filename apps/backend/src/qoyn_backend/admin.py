"""Admin CLI: organisations, users and API tokens (there are no default accounts).

  python -m qoyn_backend.admin migrate
  python -m qoyn_backend.admin create-org "Acme Ltd"
  python -m qoyn_backend.admin create-user --role company --name "Dana" --org 1
  python -m qoyn_backend.admin create-user --role student --name "Sami"
  python -m qoyn_backend.admin issue-token --user 2 --label laptop      # printed ONCE; only its hash is stored
  python -m qoyn_backend.admin revoke-tokens --user 2
  python -m qoyn_backend.admin link-legacy-project --project 12 --org 1   # who reviews allocation proposals for it
  python -m qoyn_backend.admin unlink-legacy-project --project 12
Database: QOYN_DB_PATH (default: ../.qoyn-data/qoyn.db next to the repository).
"""
from __future__ import annotations

import argparse
import sys

from .auth import create_organization, create_user, issue_token
from .db import Database


def main(argv=None) -> int:
    ap = argparse.ArgumentParser(prog="qoyn-admin", description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--db", default=None, help="database path (default: QOYN_DB_PATH or ../.qoyn-data/qoyn.db)")
    sub = ap.add_subparsers(dest="cmd", required=True)
    sub.add_parser("migrate")
    o = sub.add_parser("create-org")
    o.add_argument("name")
    u = sub.add_parser("create-user")
    u.add_argument("--role", required=True, choices=["company", "student", "admin"])
    u.add_argument("--name", required=True)
    u.add_argument("--org", type=int)
    t = sub.add_parser("issue-token")
    t.add_argument("--user", type=int, required=True)
    t.add_argument("--label", default="")
    r = sub.add_parser("revoke-tokens")
    r.add_argument("--user", type=int, required=True)
    lk = sub.add_parser("link-legacy-project", help="record which organisation owns a legacy project (not in the snapshot)")
    lk.add_argument("--project", type=int, required=True)
    lk.add_argument("--org", type=int, required=True)
    ul = sub.add_parser("unlink-legacy-project")
    ul.add_argument("--project", type=int, required=True)
    a = ap.parse_args(argv)
    db = Database(a.db)
    if a.cmd == "migrate":
        print("database:", db.path)
    elif a.cmd == "create-org":
        print("organization id:", create_organization(db, a.name))
    elif a.cmd == "create-user":
        if a.role == "company" and not a.org:
            ap.error("company users need --org")
        print("user id:", create_user(db, a.role, a.name, a.org))
    elif a.cmd == "issue-token":
        if not db.one("SELECT 1 FROM users WHERE id = ?", (a.user,)):
            ap.error("unknown user")
        print(issue_token(db, a.user, a.label))
        print("store it now: it cannot be shown again", file=sys.stderr)
    elif a.cmd == "revoke-tokens":
        with db.tx() as c:
            n = c.execute("UPDATE api_tokens SET revoked_at = datetime('now') WHERE user_id = ? AND revoked_at IS NULL",
                          (a.user,)).rowcount
        print("revoked:", n)
    elif a.cmd == "link-legacy-project":
        if not db.one("SELECT 1 FROM organizations WHERE id = ?", (a.org,)):
            ap.error("unknown organization")
        with db.tx() as c:
            c.execute("INSERT INTO legacy_project_owners(legacy_project_id, organization_id) VALUES (?, ?) "
                      "ON CONFLICT(legacy_project_id) DO UPDATE SET organization_id = excluded.organization_id, "
                      "linked_at = datetime('now')", (a.project, a.org))
        print(f"legacy project {a.project} -> organization {a.org}")
    elif a.cmd == "unlink-legacy-project":
        with db.tx() as c:
            n = c.execute("DELETE FROM legacy_project_owners WHERE legacy_project_id = ?", (a.project,)).rowcount
        print("unlinked:", n)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
