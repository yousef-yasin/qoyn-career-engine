"""AI-service DB settings fail closed (services/db_config.py).

    python -m unittest discover -s tests -p "test_db_config.py" -v

Bug: three engines and the training scripts fell back to root / empty
password / utbn_db when MYSQL_* was unset.
"""
from __future__ import annotations

import os
import sys
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

from services.db_config import DbConfigError, mysql_config  # noqa: E402


def env_file(text: str) -> Path:
    f = tempfile.NamedTemporaryFile("w", suffix=".env", delete=False, encoding="utf-8")
    f.write(text)
    f.close()
    return Path(f.name)


NONE = Path(tempfile.gettempdir()) / "qoyn_no_such.env"


class TestDbConfig(unittest.TestCase):
    def test_nothing_configured_fails_clearly(self):
        with self.assertRaises(DbConfigError) as cm:
            mysql_config(env={}, env_file=NONE)
        self.assertIn("not configured", str(cm.exception))

    def test_backend_env_file_is_used(self):
        f = env_file('DB_HOST=127.0.0.1\nDB_NAME=utbn_db_x_test\nDB_USER=utbn_app\nDB_PASSWORD="s3cr;et"\nDB_PORT=3307\n')
        try:
            self.assertEqual(mysql_config(env={}, env_file=f),
                             {"host": "127.0.0.1", "port": 3307, "user": "utbn_app", "password": "s3cr;et", "database": "utbn_db_x_test"})
        finally:
            os.unlink(f)

    def test_mysql_env_overrides_file(self):
        f = env_file("DB_NAME=utbn_db\nDB_USER=utbn_app\nDB_PASSWORD=p\n")
        try:
            cfg = mysql_config(env={"MYSQL_DB": "utbn_db_luma_migration_test", "MYSQL_USER": "u2", "MYSQL_PASSWORD": "p2"}, env_file=f)
            self.assertEqual((cfg["database"], cfg["user"], cfg["password"]), ("utbn_db_luma_migration_test", "u2", "p2"))
        finally:
            os.unlink(f)

    def test_no_silent_root_or_production_default(self):
        with self.assertRaises(DbConfigError):
            mysql_config(env={"DB_PASSWORD": "x", "DB_USER": "utbn_app"}, env_file=NONE)   # no database
        with self.assertRaises(DbConfigError):
            mysql_config(env={"DB_PASSWORD": "x", "DB_NAME": "utbn_db_t"}, env_file=NONE)  # no user
        with self.assertRaises(DbConfigError):
            mysql_config(env={"DB_USER": "u", "DB_NAME": "d"}, env_file=NONE)             # no password key

    def test_root_with_empty_password_refused_unless_opted_in(self):
        env = {"MYSQL_USER": "root", "MYSQL_PASSWORD": "", "MYSQL_DB": "d"}
        with self.assertRaises(DbConfigError):
            mysql_config(env=env, env_file=NONE)
        self.assertEqual(mysql_config(env={**env, "AI_ALLOW_INSECURE_DB": "1"}, env_file=NONE)["user"], "root")

    def test_no_hardcoded_defaults_left(self):
        for rel in ["services/mentor_engine.py", "services/recommender_engine.py", "services/skill_gap_engine.py",
                    "export_train_from_db.py", "../api/qpe_train_deep_model.py", "../api/qpe_train_neural_model.py"]:
            src = (ROOT / rel).read_text(encoding="utf-8")
            self.assertNotIn('"root"', src, rel)
            self.assertNotIn('"utbn_db"', src, rel)
            self.assertIn("mysql_config", src, rel)


if __name__ == "__main__":
    unittest.main()
