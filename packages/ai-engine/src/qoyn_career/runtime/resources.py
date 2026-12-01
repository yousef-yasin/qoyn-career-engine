"""Memory guard for model loading (stdlib only; Windows + Linux).

Rule (documented in docs/ai-engine/STACK.md, M3): loading an fp32 model of W bytes on CPU
requires   available_physical >= 2*W + 1 GiB   AND   available_commit >= 2*W + 1 GiB.
2*W covers the weights plus the transient copy/activations during load and
batched encoding; 1 GiB is headroom for the OS and the Python process.
Commit headroom matters on Windows: a full system drive caps the page file.
"""
from __future__ import annotations

import ctypes
import os
import sys
from dataclasses import asdict, dataclass

GiB = 1024 ** 3

# Parameter counts: HF API safetensors metadata (2026-11-30) unless noted.
MODEL_PARAMS = {
    "intfloat/multilingual-e5-small": 117_654_272,
    "sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2": 117_653_760,  # same XLM-R-small backbone
    "intfloat/multilingual-e5-base": 278_044_162,
    "BAAI/bge-m3": 568_000_000,              # model card (not in HF safetensors metadata)
    "BAAI/bge-reranker-v2-m3": 567_755_777,
}


@dataclass
class MemoryStatus:
    total_physical: int
    available_physical: int
    available_commit: int

    def gib(self) -> dict:
        return {k: round(v / GiB, 2) for k, v in asdict(self).items()}


def memory_status() -> MemoryStatus:
    if sys.platform == "win32":
        class MEMSTAT(ctypes.Structure):
            _fields_ = [("dwLength", ctypes.c_ulong), ("dwMemoryLoad", ctypes.c_ulong),
                        ("ullTotalPhys", ctypes.c_ulonglong), ("ullAvailPhys", ctypes.c_ulonglong),
                        ("ullTotalPageFile", ctypes.c_ulonglong), ("ullAvailPageFile", ctypes.c_ulonglong),
                        ("ullTotalVirtual", ctypes.c_ulonglong), ("ullAvailVirtual", ctypes.c_ulonglong),
                        ("ullAvailExtendedVirtual", ctypes.c_ulonglong)]
        m = MEMSTAT()
        m.dwLength = ctypes.sizeof(MEMSTAT)
        ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m))
        return MemoryStatus(m.ullTotalPhys, m.ullAvailPhys, m.ullAvailPageFile)
    info = {}
    with open("/proc/meminfo") as f:
        for line in f:
            k, v = line.split(":")
            info[k] = int(v.split()[0]) * 1024
    commit = info.get("CommitLimit", 0) - info.get("Committed_AS", 0)
    return MemoryStatus(info["MemTotal"], info["MemAvailable"], commit if commit > 0 else info["MemAvailable"])


def required_bytes(model: str) -> int:
    return 2 * MODEL_PARAMS[model] * 4 + GiB


def check_model(model: str, status: MemoryStatus | None = None) -> dict:
    """-> {'ok': bool, 'required_gib', 'available_*_gib', 'reason'}; never raises."""
    if os.environ.get("QOYN_SKIP_MEMORY_GUARD") == "1":
        return {"ok": True, "reason": "guard disabled by env"}
    if model not in MODEL_PARAMS:
        return {"ok": False, "reason": f"unknown parameter count for {model}; refusing to guess"}
    st = status or memory_status()
    need = required_bytes(model)
    ok = st.available_physical >= need and st.available_commit >= need
    out = {"ok": ok, "model": model, "params": MODEL_PARAMS[model], "required_gib": round(need / GiB, 2),
           "available_physical_gib": round(st.available_physical / GiB, 2),
           "available_commit_gib": round(st.available_commit / GiB, 2)}
    if not ok:
        short = "physical RAM" if st.available_physical < need else "commit (page file)"
        out["reason"] = f"insufficient {short}"
    return out


def peak_rss_bytes() -> int | None:
    """Peak working set of this process (Windows) / max RSS (Linux)."""
    if sys.platform == "win32":
        class PMC(ctypes.Structure):
            _fields_ = [("cb", ctypes.c_ulong), ("PageFaultCount", ctypes.c_ulong),
                        ("PeakWorkingSetSize", ctypes.c_size_t), ("WorkingSetSize", ctypes.c_size_t),
                        ("QuotaPeakPagedPoolUsage", ctypes.c_size_t), ("QuotaPagedPoolUsage", ctypes.c_size_t),
                        ("QuotaPeakNonPagedPoolUsage", ctypes.c_size_t), ("QuotaNonPagedPoolUsage", ctypes.c_size_t),
                        ("PagefileUsage", ctypes.c_size_t), ("PeakPagefileUsage", ctypes.c_size_t)]
        c = PMC()
        c.cb = ctypes.sizeof(PMC)
        k32 = ctypes.windll.kernel32
        k32.GetCurrentProcess.restype = ctypes.c_void_p          # 64-bit pseudo-handle
        gpmi = ctypes.windll.psapi.GetProcessMemoryInfo
        gpmi.argtypes = [ctypes.c_void_p, ctypes.POINTER(PMC), ctypes.c_ulong]
        if gpmi(k32.GetCurrentProcess(), ctypes.byref(c), c.cb):
            return int(c.PeakWorkingSetSize)
        return None
    import resource
    return resource.getrusage(resource.RUSAGE_SELF).ru_maxrss * 1024
