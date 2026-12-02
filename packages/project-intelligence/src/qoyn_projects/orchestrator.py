"""Luma orchestrator (ported from the original utbn-backend/lib/luma_orchestrator.php).

Behaviour kept from the original:
- agents run in dependency order; every agent whose context dependencies are completed is "ready"
  and ready agents run concurrently (original curl_multi batch);
- a malformed reply gets exactly one strict repair call; still malformed -> transient failure;
- failures are classified (transient | rate_limited | quota_exhausted | permanent); transient and
  rate-limited failures retry on the schedule 5/10/15/20/30 s (raised to any Retry-After, plus
  0-20 % jitter, at most 5 retries); quota exhaustion pauses the run; permanent failure fails the agent;
- a failure never corrupts the run or prior successful agents: completed envelopes are kept and a
  resumed run only calls the agents that are not completed.

New: storage-agnostic (the caller persists through ``on_update``), typed state, and a trace of
every call (attempt, duration, prompt hash and size, model, outcome) for observability.
"""
from __future__ import annotations

import hashlib
import random
import threading
import time
from concurrent.futures import ThreadPoolExecutor
from dataclasses import dataclass, field
from typing import Callable, Dict, List, Mapping, Optional

from . import agents as A
from .llm import PERMANENT, QUOTA_EXHAUSTED, RATE_LIMITED, TRANSIENT, LLMClient

RETRY_SCHEDULE = (5, 10, 15, 20, 30)
MAX_AUTO_RETRIES = 5
MAX_RATE_LIMIT_WAIT = 300
AGENT_TIMEOUT_SECONDS = 240

PENDING, RUNNING, COMPLETED, FAILED, BLOCKED = "pending", "running", "completed", "failed", "blocked"
RUN_COMPLETED, RUN_FAILED, RUN_PAUSED = "completed", "failed", "paused_due_to_quota"


@dataclass
class AgentState:
    agent_id: str
    status: str = PENDING
    attempts: int = 0
    envelope: Optional[A.AgentEnvelope] = None
    error: str = ""
    failure_kind: Optional[str] = None


@dataclass
class RunResult:
    status: str
    agents: Dict[str, AgentState]
    trace: List[dict] = field(default_factory=list)

    @property
    def envelopes(self) -> Dict[str, A.AgentEnvelope]:
        return {k: s.envelope for k, s in self.agents.items() if s.envelope is not None}


def retry_delay(retry_number: int, retry_after: Optional[int], rng: random.Random) -> int:
    base = RETRY_SCHEDULE[min(max(retry_number, 1), len(RETRY_SCHEDULE)) - 1]
    if retry_after is not None:
        base = max(base, retry_after)
    return int(-(-base * (1 + rng.randint(0, 200) / 1000) // 1))      # ceil; jitter only ever added


def ready_agents(states: Mapping[str, AgentState]) -> List[str]:
    done = {k for k, s in states.items() if s.status == COMPLETED}
    return [k for k in A.AGENT_ORDER if states[k].status == PENDING
            and all(d in done for d in A.BY_ID[k].depends_on)]


class Orchestrator:
    def __init__(self, llm: LLMClient, *, max_workers: int = 4, sleep: Callable[[float], None] = time.sleep,
                 on_update: Optional[Callable[[AgentState], None]] = None, seed: Optional[int] = None,
                 timeout: Optional[float] = None, on_trace: Optional[Callable[[dict], None]] = None):
        self.llm, self.max_workers, self.sleep = llm, max_workers, sleep
        # the provider knows how long its calls take (cloud API vs local CPU); explicit value wins
        self.timeout = timeout or getattr(llm, "default_timeout", None) or AGENT_TIMEOUT_SECONDS
        self.on_update = on_update or (lambda s: None)
        self.on_trace = on_trace or (lambda ev: None)       # streams every trace event (survives interruption)
        self._rng = random.Random(seed)
        self._lock = threading.Lock()

    # ---------------------------------------------------------------- one agent
    def _trace(self, trace: list, **ev) -> None:
        ev["ts"] = time.time()
        with self._lock:
            trace.append(ev)
        self.on_trace(ev)

    def _call(self, prompt: str, agent_id: str, attempt: int, kind: str, trace: list):
        t0 = time.monotonic()
        res = self.llm.ask(prompt, self.timeout)
        self._trace(trace, agent_id=agent_id, attempt=attempt, event=kind, ok=res.ok,
                    duration_ms=int((time.monotonic() - t0) * 1000), prompt_chars=len(prompt),
                    prompt_sha256=hashlib.sha256(prompt.encode("utf-8")).hexdigest()[:16],
                    model=getattr(self.llm, "name", ""), error=res.error[:200], failure_kind=res.failure_kind,
                    prompt_tokens=getattr(res, "prompt_tokens", None), output_tokens=getattr(res, "output_tokens", None))
        return res

    def _attempt(self, agent_id: str, prompt: str, attempt: int, trace: list) -> dict:
        res = self._call(prompt, agent_id, attempt, "call", trace)
        if not res.ok:
            return {"ok": False, "error": "LLM_CALL_FAILED: " + res.error, "kind": res.failure_kind or TRANSIENT,
                    "retry_after": res.retry_after}
        env, reason = A.parse_agent_reply(res.text, agent_id)
        if env:
            return {"ok": True, "envelope": env}
        rep = self._call(A.build_repair_prompt(prompt, res.text), agent_id, attempt, "repair", trace)
        if not rep.ok:
            return {"ok": False, "error": "LLM_CALL_FAILED: " + rep.error, "kind": rep.failure_kind or TRANSIENT,
                    "retry_after": rep.retry_after}
        env, reason2 = A.parse_agent_reply(rep.text, agent_id)
        if env:
            return {"ok": True, "envelope": env}
        return {"ok": False, "error": f"INVALID_AGENT_OUTPUT: {reason2 or reason}", "kind": TRANSIENT, "retry_after": None}

    def run_agent(self, agent_id: str, brief: A.ProjectBrief, prior: Mapping[str, A.AgentEnvelope],
                  state: AgentState, trace: list) -> AgentState:
        prompt = A.build_prompt(agent_id, brief, prior)
        state.status = RUNNING
        self.on_update(state)
        retries = 0
        while True:
            state.attempts += 1
            out = self._attempt(agent_id, prompt, state.attempts, trace)
            if out["ok"]:
                state.status, state.envelope, state.error, state.failure_kind = COMPLETED, out["envelope"], "", None
                break
            state.error, state.failure_kind = out["error"], out["kind"]
            if out["kind"] == QUOTA_EXHAUSTED or out["kind"] == PERMANENT:
                state.status = FAILED
                break
            if out["kind"] == RATE_LIMITED and (out["retry_after"] or 0) > MAX_RATE_LIMIT_WAIT:
                state.failure_kind, state.status = QUOTA_EXHAUSTED, FAILED      # original: long wait -> pause run
                break
            retries += 1
            if retries > MAX_AUTO_RETRIES:
                state.status = FAILED
                break
            delay = retry_delay(retries, out["retry_after"], self._rng)
            self._trace(trace, agent_id=agent_id, attempt=state.attempts, event="retry_wait", delay_s=delay,
                        failure_kind=out["kind"])
            self.sleep(delay)
        self._trace(trace, agent_id=agent_id, attempt=state.attempts, event=state.status, error=state.error[:200])
        self.on_update(state)
        return state

    # ---------------------------------------------------------------- whole run
    def run(self, brief: A.ProjectBrief, completed: Optional[Mapping[str, A.AgentEnvelope]] = None) -> RunResult:
        """Run (or resume) all 11 agents. ``completed`` carries envelopes kept from an earlier run."""
        states = {k: AgentState(k) for k in A.AGENT_ORDER}
        for k, env in (completed or {}).items():
            if k in states:
                states[k].status, states[k].envelope = COMPLETED, env
        trace: List[dict] = []
        with ThreadPoolExecutor(max_workers=self.max_workers) as pool:
            while True:
                ready = ready_agents(states)
                if not ready:
                    break
                prior = {k: s.envelope for k, s in states.items() if s.envelope is not None}
                list(pool.map(lambda k: self.run_agent(k, brief, prior, states[k], trace), ready))
                if any(s.failure_kind == QUOTA_EXHAUSTED and s.status == FAILED for s in states.values()):
                    break
        failed = {k for k, s in states.items() if s.status == FAILED}
        for k in A.AGENT_ORDER:                      # dependents of a failed agent never ran
            if states[k].status == PENDING and failed:
                states[k].status = BLOCKED
                states[k].error = "BLOCKED_BY: " + ", ".join(d for d in A.BY_ID[k].depends_on
                                                             if states[d].status in (FAILED, BLOCKED))
        if all(s.status == COMPLETED for s in states.values()):
            status = RUN_COMPLETED
        elif any(s.failure_kind == QUOTA_EXHAUSTED for s in states.values()):
            status = RUN_PAUSED
        else:
            status = RUN_FAILED
        return RunResult(status, states, trace)


def agent_metrics(trace: List[dict]) -> Dict[str, dict]:
    """Per-agent cost/latency/validity from the call trace (provider token counts when reported)."""
    out: Dict[str, dict] = {}
    for ev in trace:
        aid = ev.get("agent_id")
        if not aid:
            continue
        m = out.setdefault(aid, {"calls": 0, "repairs": 0, "retries": 0, "llm_ms": 0, "prompt_chars": 0,
                                 "prompt_tokens": None, "output_tokens": None, "valid_first_reply": None})
        kind = ev.get("event")
        if kind in ("call", "repair"):
            m["calls"] += 1
            m["repairs"] += kind == "repair"
            m["llm_ms"] += int(ev.get("duration_ms") or 0)
            m["prompt_chars"] += int(ev.get("prompt_chars") or 0)
            for k in ("prompt_tokens", "output_tokens"):
                if ev.get(k) is not None:
                    m[k] = (m[k] or 0) + int(ev[k])
        elif kind == "retry_wait":
            m["retries"] += 1
        elif kind in (COMPLETED, FAILED):
            m["valid_first_reply"] = kind == COMPLETED and m["calls"] == 1
    return out
