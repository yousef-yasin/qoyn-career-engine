"""MySQL connection settings for the AI service, in one place.

Previously mentor_engine, recommender_engine and skill_gap_engine (and the
training scripts) each fell back to user "root", an empty password and the
production database "utbn_db" whenever MYSQL_* was not set -- so a missing
setting silently connected as root to production, and a test instance could
end up reading/writing the live database.

Resolution order, per setting:
  1. MYSQL_* process environment (MYSQL_HOST, MYSQL_PORT, MYSQL_USER,
     MYSQL_PASSWORD, MYSQL_DB) -- explicit override for this process;
  2. the backend's own DB_* keys (DB_HOST, DB_PORT, DB_USER, DB_PASSWORD,
     DB_NAME), from the environment or utbn-backend/.env -- the same
     credentials the PHP side uses.
There is no default user or database: if either is missing, DbConfigError is
raised with a clear message. root with an empty password is refused unless
AI_ALLOW_INSECURE_DB=1 is set explicitly (local throwaway setups only).
"""
from __future__ import annotations

import os
from pathlib import Path
from typing import Dict, Optional

BACKEND_ENV = Path(__file__).resolve().parents[2] / ".env"


class DbConfigError(RuntimeError):
    pass


def _parse_env_file(path: Path) -> Dict[str, str]:
    out: Dict[str, str] = {}
    try:
        text = path.read_text(encoding="utf-8")
    except OSError:
        return out
    for line in text.splitlines():
        line = line.strip()
        if not line or line[0] in "#;" or "=" not in line:
            continue
        k, v = line.split("=", 1)
        v = v.strip()
        if len(v) >= 2 and v[0] == v[-1] and v[0] in "\"'":
            v = v[1:-1]
        out[k.strip()] = v
    return out


def mysql_config(env: Optional[Dict[str, str]] = None, env_file: Optional[Path] = None) -> Dict[str, object]:
    """host/port/user/password/database for pymysql/mysql.connector."""
    proc = dict(os.environ) if env is None else dict(env)
    file_env = _parse_env_file(env_file or BACKEND_ENV)

    def pick(*keys: str) -> Optional[str]:
        for k in keys:
            if k in proc:
                return proc[k]
        for k in keys:
            if k.startswith("DB_") and k in file_env:
                return file_env[k]
        return None

    user = (pick("MYSQL_USER", "DB_USER") or "").strip()
    database = (pick("MYSQL_DB", "DB_NAME") or "").strip()
    password = pick("MYSQL_PASSWORD", "DB_PASSWORD", "DB_PASS")
    host = (pick("MYSQL_HOST", "DB_HOST") or "127.0.0.1").strip()
    port_s = (pick("MYSQL_PORT", "DB_PORT") or "3306").strip()

    missing = [n for n, v in (("user", user), ("database", database)) if not v]
    if missing:
        raise DbConfigError(
            "AI service database is not configured (missing " + ", ".join(missing) + "). "
            "Set DB_USER/DB_NAME/DB_PASSWORD in utbn-backend/.env or MYSQL_USER/MYSQL_DB/MYSQL_PASSWORD "
            "in the AI service environment.")
    if password is None:
        raise DbConfigError("AI service database password is not configured (DB_PASSWORD or MYSQL_PASSWORD).")
    if user.lower() == "root" and password == "" and proc.get("AI_ALLOW_INSECURE_DB") != "1":
        raise DbConfigError("Refusing to connect as root with an empty password. Configure a dedicated DB user.")
    try:
        port = int(port_s)
    except ValueError as exc:
        raise DbConfigError(f"Invalid database port: {port_s!r}") from exc
    return {"host": host, "port": port, "user": user, "password": password, "database": database}
