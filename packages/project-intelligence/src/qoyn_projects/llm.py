"""LLM clients for the agents (tool boundary: the agents' ONLY external call).

The original platform called Gemini through one wrapper (lib/gemini_client.php) and classified
failures as transient | rate_limited | quota_exhausted | permanent; the orchestrator's retry policy
depends on that classification. Two real providers are supported here:
- GeminiClient  (QOYN_LLM_PROVIDER=gemini, GEMINI_API_KEY, QOYN_GEMINI_MODEL)
- OllamaClient  (QOYN_LLM_PROVIDER=ollama, QOYN_OLLAMA_URL, QOYN_OLLAMA_MODEL) for local/offline runs
There is deliberately no "fake" provider in this module: tests inject their own LLMClient.
"""
from __future__ import annotations

import json
import os
import socket
import urllib.error
import urllib.request
from dataclasses import dataclass
from typing import Optional, Protocol

TRANSIENT, RATE_LIMITED, QUOTA_EXHAUSTED, PERMANENT = "transient", "rate_limited", "quota_exhausted", "permanent"


@dataclass
class LLMResult:
    ok: bool
    text: str = ""
    error: str = ""
    failure_kind: Optional[str] = None
    retry_after: Optional[int] = None
    model: str = ""
    prompt_tokens: Optional[int] = None      # as counted by the provider (truncation check)
    output_tokens: Optional[int] = None


class LLMClient(Protocol):
    name: str
    default_timeout: float

    def ask(self, prompt: str, timeout: float) -> LLMResult: ...


class LLMUnavailable(RuntimeError):
    """No provider is configured: callers must refuse to analyse, never invent output."""


def _retry_after(headers) -> Optional[int]:
    try:
        v = headers.get("Retry-After") if headers else None
        return int(float(v)) if v is not None else None
    except (TypeError, ValueError):
        return None


def classify_http(status: int, body: str, headers=None) -> tuple:
    """Original classification: 429 -> rate limited (quota exhausted when the body says so),
    5xx/408 -> transient, other 4xx -> permanent."""
    ra = _retry_after(headers)
    if status == 429:
        low = (body or "").lower()
        kind = QUOTA_EXHAUSTED if ("quota" in low and ("exceeded" in low or "exhausted" in low)) else RATE_LIMITED
        return kind, ra
    if status >= 500 or status == 408:
        return TRANSIENT, ra
    return PERMANENT, ra


def _post_json(url: str, payload: dict, headers: dict, timeout: float) -> tuple:
    req = urllib.request.Request(url, data=json.dumps(payload).encode("utf-8"),
                                 headers={"Content-Type": "application/json", **headers}, method="POST")
    try:
        with urllib.request.urlopen(req, timeout=timeout) as r:     # noqa: S310 - fixed provider URLs
            return r.status, r.read().decode("utf-8", "replace"), r.headers
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode("utf-8", "replace"), e.headers
    except (urllib.error.URLError, socket.timeout, TimeoutError, ConnectionError) as e:
        return 0, str(e), None


class GeminiClient:
    URL = "https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent"

    def __init__(self, api_key: str, model: str = "gemini-2.5-flash", timeout: float = 240):
        if not api_key:
            raise LLMUnavailable("GEMINI_API_KEY is not set")
        self._key, self.model, self.name, self.default_timeout = api_key, model, f"gemini:{model}", timeout

    def ask(self, prompt: str, timeout: float = 240) -> LLMResult:
        payload = {"contents": [{"role": "user", "parts": [{"text": prompt}]}],
                   "generationConfig": {"temperature": 0.2, "responseMimeType": "application/json"}}
        status, body, headers = _post_json(self.URL.format(model=self.model), payload,
                                           {"x-goog-api-key": self._key}, timeout)
        if status == 0:
            return LLMResult(False, error=f"NETWORK: {body[:200]}", failure_kind=TRANSIENT, model=self.name)
        if status != 200:
            kind, ra = classify_http(status, body, headers)
            return LLMResult(False, error=f"HTTP_{status}: {body[:300]}", failure_kind=kind, retry_after=ra, model=self.name)
        try:
            data = json.loads(body)
            parts = data["candidates"][0]["content"]["parts"]
            use = data.get("usageMetadata") or {}
            return LLMResult(True, text="".join(p.get("text", "") for p in parts), model=self.name,
                             prompt_tokens=use.get("promptTokenCount"), output_tokens=use.get("candidatesTokenCount"))
        except (KeyError, IndexError, TypeError, json.JSONDecodeError):
            return LLMResult(False, error="EMPTY_OR_BLOCKED_RESPONSE", failure_kind=TRANSIENT, model=self.name)


class OllamaClient:
    def __init__(self, url: str = "http://127.0.0.1:11434", model: str = "llama3.2:3b", num_ctx: int = 16384,
                 timeout: float = 1800):
        # local CPU inference of the larger agent prompts takes many minutes (measured: > 240 s for agent 02)
        self.url, self.model, self.num_ctx, self.name = url.rstrip("/"), model, num_ctx, f"ollama:{model}"
        self.default_timeout = timeout

    def ask(self, prompt: str, timeout: float = 600) -> LLMResult:
        payload = {"model": self.model, "prompt": prompt, "format": "json", "stream": False,
                   "options": {"temperature": 0, "seed": 7, "num_ctx": self.num_ctx}}
        status, body, headers = _post_json(self.url + "/api/generate", payload, {}, timeout)
        if status == 0:
            return LLMResult(False, error=f"NETWORK: {body[:200]}", failure_kind=TRANSIENT, model=self.name)
        if status != 200:
            kind, ra = classify_http(status, body, headers)
            return LLMResult(False, error=f"HTTP_{status}: {body[:300]}", failure_kind=kind, retry_after=ra, model=self.name)
        try:
            data = json.loads(body)
            return LLMResult(True, text=data.get("response", ""), model=self.name,
                             prompt_tokens=data.get("prompt_eval_count"), output_tokens=data.get("eval_count"))
        except json.JSONDecodeError:
            return LLMResult(False, error="BAD_PROVIDER_RESPONSE", failure_kind=TRANSIENT, model=self.name)


def client_from_env(env=None) -> LLMClient:
    """Provider from the environment. Raises LLMUnavailable when nothing is configured."""
    env = os.environ if env is None else env
    provider = (env.get("QOYN_LLM_PROVIDER") or ("gemini" if env.get("GEMINI_API_KEY") else "")).lower()
    if provider == "gemini":
        return GeminiClient(env.get("GEMINI_API_KEY", ""), env.get("QOYN_GEMINI_MODEL", "gemini-2.5-flash"),
                            float(env.get("QOYN_LLM_TIMEOUT", "240")))
    if provider == "ollama":
        return OllamaClient(env.get("QOYN_OLLAMA_URL", "http://127.0.0.1:11434"), env.get("QOYN_OLLAMA_MODEL", "llama3.2:3b"),
                            int(env.get("QOYN_OLLAMA_NUM_CTX", "16384")), float(env.get("QOYN_LLM_TIMEOUT", "1800")))
    raise LLMUnavailable("no LLM provider configured (set QOYN_LLM_PROVIDER=gemini|ollama)")
