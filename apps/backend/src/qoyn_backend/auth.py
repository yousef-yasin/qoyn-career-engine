"""Authentication and role checks.

Bearer tokens: random 32-byte tokens shown once at creation; only their SHA-256 is stored.
Roles: company (belongs to one organisation, sees only its projects), student (sees only its own
work and open opportunities), admin (creates organisations, users and tokens via the CLI).
Ownership checks live in workflow.py (every company query is filtered by organisation_id).
"""
from __future__ import annotations

import hashlib
import secrets
from dataclasses import dataclass
from typing import Optional

from fastapi import Depends, HTTPException, Request
from fastapi.security import HTTPAuthorizationCredentials, HTTPBearer

from .db import Database

_bearer = HTTPBearer(auto_error=False)


@dataclass(frozen=True)
class Principal:
    user_id: int
    role: str
    display_name: str
    organization_id: Optional[int]


def hash_token(token: str) -> str:
    return hashlib.sha256(token.encode("utf-8")).hexdigest()


def issue_token(db: Database, user_id: int, label: str = "") -> str:
    token = "qoyn_" + secrets.token_urlsafe(32)
    with db.tx() as c:
        c.execute("INSERT INTO api_tokens(user_id, token_sha256, label) VALUES (?, ?, ?)", (user_id, hash_token(token), label))
    return token


def create_user(db: Database, role: str, name: str, organization_id: Optional[int] = None) -> int:
    with db.tx() as c:
        uid = c.execute("INSERT INTO users(role, display_name, organization_id) VALUES (?, ?, ?)",
                        (role, name, organization_id)).lastrowid
        if role == "student":
            c.execute("INSERT INTO student_profiles(user_id) VALUES (?)", (uid,))
    return uid


def create_organization(db: Database, name: str) -> int:
    with db.tx() as c:
        return c.execute("INSERT INTO organizations(name) VALUES (?)", (name,)).lastrowid


def principal_for(db: Database, token: str) -> Optional[Principal]:
    row = db.one("SELECT u.id, u.role, u.display_name, u.organization_id FROM api_tokens t JOIN users u ON u.id = t.user_id "
                 "WHERE t.token_sha256 = ? AND t.revoked_at IS NULL", (hash_token(token),))
    return Principal(row["id"], row["role"], row["display_name"], row["organization_id"]) if row else None


def current_principal(request: Request, cred: Optional[HTTPAuthorizationCredentials] = Depends(_bearer)) -> Principal:
    if cred is None or cred.scheme.lower() != "bearer" or not cred.credentials:
        raise HTTPException(401, detail="AUTH_REQUIRED", headers={"WWW-Authenticate": "Bearer"})
    p = principal_for(request.app.state.portal.db, cred.credentials)
    if p is None:
        raise HTTPException(401, detail="INVALID_TOKEN", headers={"WWW-Authenticate": "Bearer"})
    return p


def require_role(*roles: str):
    def dep(p: Principal = Depends(current_principal)) -> Principal:
        if p.role not in roles:
            raise HTTPException(403, detail="FORBIDDEN_ROLE")
        return p
    return dep


company = require_role("company")
student = require_role("student")
