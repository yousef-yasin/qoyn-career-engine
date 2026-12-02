"""ONE bounded real-model call (opt-in: QOYN_LIVE_OLLAMA=1). Agent 01 only, single attempt, 60 s cap,
no retries and no repair call, so the cost is bounded. Records what the real model did; it is a
smoke check of the provider path, not a quality measurement."""
import json
import os
import time

import pytest

from qoyn_projects import agents as A
from qoyn_projects.llm import TRANSIENT, OllamaClient

pytestmark = pytest.mark.skipif(os.environ.get("QOYN_LIVE_OLLAMA") != "1", reason="live model smoke is opt-in")
LIMIT_S = 60


def test_agent_01_real_ollama_call_is_bounded_and_classified():
    llm = OllamaClient(os.environ.get("QOYN_OLLAMA_URL", "http://127.0.0.1:11434"),
                       os.environ.get("QOYN_OLLAMA_MODEL", "llama3.2:3b"), int(os.environ.get("QOYN_OLLAMA_NUM_CTX", "8192")))
    brief = A.ProjectBrief(title="Clinic booking", brief="Patients book 20-minute slots online; the receptionist "
                           "manages schedules and marks no-shows.", goals=["Zero double bookings"],
                           expected_deliverables=["Web app"], deadline="2027-03-01")
    prompt = A.build_prompt("agent_01_product", brief, {})
    t0 = time.monotonic()
    res = llm.ask(prompt, LIMIT_S)
    took = time.monotonic() - t0
    env, reason = A.parse_agent_reply(res.text, "agent_01_product") if res.ok else (None, None)
    report = {"model": llm.name, "seconds": round(took, 1), "ok": res.ok, "error": res.error[:120],
              "failure_kind": res.failure_kind, "prompt_chars": len(prompt), "prompt_tokens": res.prompt_tokens,
              "output_tokens": res.output_tokens, "envelope_valid": env is not None, "invalid_reason": reason,
              "output_keys": sorted(env.output) if env else None}
    print("LIVE_SMOKE " + json.dumps(report))
    assert took < LIMIT_S + 10                                  # the timeout is enforced
    if not res.ok:                                              # a timeout must be a retryable failure, never a crash
        assert res.failure_kind == TRANSIENT
