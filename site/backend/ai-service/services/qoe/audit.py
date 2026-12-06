"""Shadow log writer: JSONL, rotated at 10 MB x 5 (D9). Ids and aggregates only -- see README section 4."""
from __future__ import annotations

import json
import logging
import threading
from logging.handlers import RotatingFileHandler
from pathlib import Path
from typing import Any, Dict

from . import config

_lock = threading.Lock()
_handlers: Dict[str, logging.Logger] = {}

# Top-level keys a record may carry. Anything else is dropped, so a future edit cannot leak a field by accident.
ALLOWED_KEYS = {
    "ts", "engine", "mode", "status", "reason", "error_type", "payload_sha256", "n_students", "n_slots",
    "n_roles", "greedy", "qoe", "bounds", "verified", "violations", "identical", "differences", "timing_ms",
}


def _logger_for(path: Path) -> logging.Logger:
    key = str(path.resolve())
    with _lock:
        lg = _handlers.get(key)
        if lg is None:
            path.parent.mkdir(parents=True, exist_ok=True)
            lg = logging.getLogger(f"qoyn.qoe.shadow.{len(_handlers)}")
            lg.setLevel(logging.INFO)
            lg.propagate = False
            h = RotatingFileHandler(path, maxBytes=config.LOG_MAX_BYTES, backupCount=config.LOG_BACKUP_COUNT,
                                    encoding="utf-8", delay=True)
            h.setFormatter(logging.Formatter("%(message)s"))
            lg.addHandler(h)
            _handlers[key] = lg
        return lg


def write(record: Dict[str, Any], path=None) -> None:
    clean = {k: v for k, v in record.items() if k in ALLOWED_KEYS}
    target = Path(path) if path else config.shadow_log_path()
    _logger_for(target).info(json.dumps(clean, ensure_ascii=False, sort_keys=True))
