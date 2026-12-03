# Real AI progress (local llama3.2:3b), 2026-12-03

No fixture output is counted here. Only live model replies are listed as real.

## Agents with real output
| Agent | Model | Attempts | Time | Validity | Saved file |
|---|---|---|---|---|---|
| 01 Product & Problem Analyst | ollama llama3.2:3b, CPU | 1 | 149.5 s | Valid on the first reply: all 16 output fields, confidence 0.9 | `E:\QOYN-AI\.qoyn-data\real_outputs\real_blueprint_agent01.json` and `.md` (compiled; Blueprint sections A, C, D, E) |

Agent 01 was not rerun.

## Agents without real output
| Agent | Status | Reason |
|---|---|---|
| 02 Requirements | Not run today (0 model calls) | Pre-flight guard: free RAM was 1.81 GB, below the 2 GB limit, so the script stopped before contacting Ollama. An earlier attempt (2026-12-02) timed out after about 1,000 s on CPU with a 16k context window and no output cap. |
| 03–11 | Not run | Each depends on 02 (and later agents), so none can run until 02 has a real, valid output. |

## Prepared bounded run for agent 02 (ready, not yet executed)
Script: `C:\Users\User\AppData\Local\Temp\claude\s\616922638232\scratchpad\real_agent02_lite.py`
- **Prompt:** the production prompt (`agents.build_prompt`) plus the real agent 01 envelope from the preserved live checkpoint, followed by a short compactness note. This prompt variant is recorded in the output.
- **Limits:**
  - 4,096-token context window and at most 1,400 output tokens;
  - temperature 0;
  - one call, with no retry and no repair call;
  - 480 s timeout.
- **Guards:**
  - aborts before the call if free RAM is below 2 GB;
  - during the call, stops the model if free RAM drops below 0.8 GB;
  - unloads the model afterwards (`keep_alive` 0).
- **Validation:** `agents.parse_agent_reply` (envelope plus the required `requirements` key). A reply cut off at the output cap is flagged as `truncated` and is not accepted.
- **Outputs on success:** `agent02_envelope.json`, `agent02_raw_reply.txt` and `agent02_run.json` in `E:\QOYN-AI\.qoyn-data\real_outputs\`.

## Resources
- Before the earlier check: 2.22 GB free of 15.4 GB, CPU load 12%, no Ollama model loaded.
- At the run: 1.81 GB free, so it aborted.
- The demo servers (ports 8000 and 5173) had already been stopped by Claude Code because memory was low.

## Next step (cheapest)
1. Free about 1 GB of RAM, for example by closing Word or browser tabs.
2. Run once:
   `cd E:\QOYN-AI\qoyn-career-engine; .venv\Scripts\python.exe C:\Users\User\AppData\Local\Temp\claude\s\616922638232\scratchpad\real_agent02_lite.py`

Expected time: about 3–6 min on CPU (estimate from agent 01's speed; not measured for agent 02). If the run succeeds, the next candidate is agent 03 with the same limits. If it times out or truncates, agent 02 needs a GPU, a smaller output request, or a provider key.
