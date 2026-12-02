"""SQLite persistence (stdlib) with versioned SQL migrations.

The database file lives OUTSIDE the repository by default (``../.qoyn-data/qoyn.db`` next to the
repo; override with QOYN_DB_PATH). Migrations are ``migrations/NNNN_name.sql`` applied once, in
order, inside a transaction, and recorded in ``schema_migrations``.
"""
from __future__ import annotations

import os
import sqlite3
import threading
from contextlib import contextmanager
from pathlib import Path
from typing import Iterator, Optional

MIGRATIONS = Path(__file__).with_name("migrations")
REPO_ROOT = Path(__file__).resolve().parents[4]


def default_data_dir() -> Path:
    return Path(os.environ.get("QOYN_DATA_HOME") or (REPO_ROOT.parent / ".qoyn-data"))


def default_db_path() -> str:
    return os.environ.get("QOYN_DB_PATH") or str(default_data_dir() / "qoyn.db")


class Database:
    def __init__(self, path: Optional[str] = None):
        self.path = path or default_db_path()
        if self.path != ":memory:":
            Path(self.path).parent.mkdir(parents=True, exist_ok=True)
        self._lock = threading.RLock()
        self._conn = sqlite3.connect(self.path, check_same_thread=False, isolation_level=None)
        self._conn.row_factory = sqlite3.Row
        self._conn.execute("PRAGMA foreign_keys = ON")
        if self.path != ":memory:":
            self._conn.execute("PRAGMA journal_mode = WAL")
        self.migrate()

    def migrate(self) -> list:
        with self._lock:
            self._conn.execute("CREATE TABLE IF NOT EXISTS schema_migrations (version TEXT PRIMARY KEY, "
                               "applied_at TEXT NOT NULL DEFAULT (datetime('now')))")
            done = {r[0] for r in self._conn.execute("SELECT version FROM schema_migrations")}
            applied = []
            for f in sorted(MIGRATIONS.glob("*.sql")):
                if f.stem in done:
                    continue
                self._conn.execute("BEGIN")
                try:
                    for stmt in _statements(f.read_text("utf-8")):
                        self._conn.execute(stmt)
                    self._conn.execute("INSERT INTO schema_migrations(version) VALUES (?)", (f.stem,))
                    self._conn.execute("COMMIT")
                except Exception:
                    self._conn.execute("ROLLBACK")
                    raise
                applied.append(f.stem)
            return applied

    @contextmanager
    def tx(self) -> Iterator[sqlite3.Connection]:
        """One transaction; serialised (SQLite has one writer)."""
        with self._lock:
            self._conn.execute("BEGIN IMMEDIATE")
            try:
                yield self._conn
                self._conn.execute("COMMIT")
            except BaseException:
                self._conn.execute("ROLLBACK")
                raise

    def q(self, sql: str, args=()) -> list:
        with self._lock:
            return [dict(r) for r in self._conn.execute(sql, args).fetchall()]

    def one(self, sql: str, args=()) -> Optional[dict]:
        rows = self.q(sql, args)
        return rows[0] if rows else None

    def close(self) -> None:
        self._conn.close()


def _statements(sql: str) -> list:
    out, cur = [], []
    for line in sql.splitlines():
        if line.strip().startswith("--"):
            continue
        cur.append(line)
        if line.rstrip().endswith(";"):
            stmt = "\n".join(cur).strip().rstrip(";").strip()
            if stmt and not stmt.upper().startswith("PRAGMA"):
                out.append(stmt)
            cur = []
    return out
