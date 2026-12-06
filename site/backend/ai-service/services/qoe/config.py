"""Matcher switch and shadow-log settings. Read at call time, so the switch can never be cached 'on'."""
from __future__ import annotations

import logging
import os
from pathlib import Path

ENV_ENGINE = "QOYN_MATCH_ENGINE"
ENV_LOG = "QOYN_QOE_SHADOW_LOG"

GREEDY = "greedy"
SHADOW = "shadow"
ALLOWED = (GREEDY, SHADOW)          # Stage 1: no value lets QOE answer a request

LOG_MAX_BYTES = 10 * 1024 * 1024    # D9: 10 MB per file
LOG_BACKUP_COUNT = 5                # D9: x 5 rotated files

_AI_SERVICE_DIR = Path(__file__).resolve().parents[2]
DEFAULT_LOG_PATH = _AI_SERVICE_DIR / "logs" / "qoe_shadow.jsonl"

_log = logging.getLogger("qoyn.qoe")
_warned: set = set()


def engine_mode() -> str:
    """'greedy' (default) or 'shadow'. Any other value -- including 'qoe' -- falls back to 'greedy'."""
    raw = (os.getenv(ENV_ENGINE) or "").strip().lower()
    if raw in ("", GREEDY):
        return GREEDY
    if raw == SHADOW:
        return SHADOW
    if raw not in _warned:
        _warned.add(raw)
        _log.warning("%s=%r is not allowed in Stage 1; using 'greedy'", ENV_ENGINE, raw)
    return GREEDY


def shadow_log_path() -> Path:
    override = (os.getenv(ENV_LOG) or "").strip()
    return Path(override) if override else DEFAULT_LOG_PATH
