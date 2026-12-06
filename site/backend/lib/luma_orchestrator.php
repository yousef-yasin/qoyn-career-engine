<?php
/**
 * utbn-backend/lib/luma_orchestrator.php
 *
 * Luma orchestration: run lifecycle (create/step/lock), one Gemini call per
 * agent (lib/luma_agents.php's prompts, lib/gemini_client.php's existing
 * wrapper), malformed-JSON repair retry, deterministic cross-agent
 * reconciliation, and canonical Blueprint compilation. No AI call decides
 * persistence, matching, ownership, or status transitions -- those stay
 * fully deterministic PHP, per the spec's own core design principle.
 */

require_once __DIR__ . "/gemini_client.php";
require_once __DIR__ . "/ai_pipeline_helpers.php";
require_once __DIR__ . "/luma_agents.php";
require_once __DIR__ . "/skill_fit.php";

// ---------------------------------------------------------------------
// Project context assembly
// ---------------------------------------------------------------------

function qoyneP3_luma_build_project_context(mysqli $conn, int $projectId): array {
  $stmt = $conn->prepare("SELECT capstone_title, capstone_description, luma_brief_json FROM partner_phase3_projects WHERE id = ? LIMIT 1");
  $stmt->bind_param("i", $projectId);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  if (!$row) return [];

  $brief = json_decode((string)($row["luma_brief_json"] ?? ""), true);
  if (!is_array($brief)) $brief = [];

  $srcStmt = $conn->prepare("SELECT extracted_text FROM phase3_luma_sources WHERE project_id = ? AND extraction_status = 'DONE' ORDER BY id ASC");
  $srcStmt->bind_param("i", $projectId);
  $srcStmt->execute();
  $texts = [];
  foreach ($srcStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $s) {
    $t = trim((string)($s["extracted_text"] ?? ""));
    if ($t !== "") $texts[] = $t;
  }

  return [
    "title" => (string)$row["capstone_title"],
    "brief" => (string)$row["capstone_description"],
    "business_objective" => (string)($brief["business_objective"] ?? ""),
    "target_users" => (string)($brief["target_users"] ?? ""),
    "constraints" => (string)($brief["constraints"] ?? ""),
    "existing_systems" => (string)($brief["existing_systems"] ?? ""),
    "preferred_technologies" => (string)($brief["preferred_technologies"] ?? ""),
    "deadline" => (string)($brief["deadline"] ?? ""),
    "source_text" => implode("\n\n---\n\n", $texts),
  ];
}

// ---------------------------------------------------------------------
// Active-run lock (spec section 25: duplicate-run protection)
// ---------------------------------------------------------------------

function qoyneP3_luma_get_active_run_id(mysqli $conn, int $projectId): ?int {
  $stmt = $conn->prepare("SELECT run_id FROM phase3_luma_active_run WHERE project_id = ? LIMIT 1");
  $stmt->bind_param("i", $projectId);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  return $row ? (int)$row["run_id"] : null;
}

function qoyneP3_luma_release_lock(mysqli $conn, int $projectId): void {
  $stmt = $conn->prepare("DELETE FROM phase3_luma_active_run WHERE project_id = ?");
  $stmt->bind_param("i", $projectId);
  $stmt->execute();
}

// ---------------------------------------------------------------------
// Start (idempotent) -- returns the active run id, creating one only if
// none exists.
// ---------------------------------------------------------------------

function qoyneP3_luma_start_or_get_run(mysqli $conn, int $projectId, int $userId): array {
  $existingRunId = qoyneP3_luma_get_active_run_id($conn, $projectId);
  if ($existingRunId !== null) {
    return ["ok" => true, "run_id" => $existingRunId, "created" => false];
  }

  // This codebase runs with mysqli_report(MYSQLI_REPORT_OFF) (api/db.php) --
  // failures return false/0 rather than throwing, so the lock claim below
  // is checked by return value, not try/catch.
  $conn->begin_transaction();

  $insRun = $conn->prepare("INSERT INTO phase3_luma_runs (project_id, status, triggered_by_user_id) VALUES (?, 'running', ?)");
  $insRun->bind_param("ii", $projectId, $userId);
  $insRun->execute();
  $runId = (int)$conn->insert_id;

  // Claim the lock -- PRIMARY KEY(project_id) makes this atomic: a
  // concurrent second attempt fails this INSERT (duplicate key), which is
  // treated as "someone else already started it", never a second run.
  $insLock = $conn->prepare("INSERT INTO phase3_luma_active_run (project_id, run_id) VALUES (?, ?)");
  $insLock->bind_param("ii", $projectId, $runId);
  $lockClaimed = $insLock->execute();

  if (!$lockClaimed) {
    $conn->rollback();
    $existingRunId = qoyneP3_luma_get_active_run_id($conn, $projectId);
    if ($existingRunId !== null) {
      return ["ok" => true, "run_id" => $existingRunId, "created" => false];
    }
    error_log("[luma_orchestrator] lock claim failed and no active run found: " . $conn->error);
    return ["ok" => false, "error" => "RUN_START_FAILED"];
  }

  $order = qoyneP3_luma_agent_order();
  $insAgent = $conn->prepare("INSERT INTO phase3_luma_agent_runs (run_id, project_id, agent_id, agent_order, status) VALUES (?, ?, ?, ?, 'pending')");
  foreach ($order as $i => $agentId) {
    $seq = $i + 1;
    $insAgent->bind_param("iisi", $runId, $projectId, $agentId, $seq);
    $insAgent->execute();
  }

  $updProj = $conn->prepare("UPDATE partner_phase3_projects SET luma_status = 'analyzing' WHERE id = ?");
  $updProj->bind_param("i", $projectId);
  $updProj->execute();

  $conn->commit();
  return ["ok" => true, "run_id" => $runId, "created" => true];
}

// ---------------------------------------------------------------------
// Envelope validation
// ---------------------------------------------------------------------

function qoyneP3_luma_validate_envelope($parsed, string $agentId): array {
  if (!is_array($parsed)) return [false, "NOT_A_JSON_OBJECT"];
  foreach (["agent_id", "status", "output"] as $k) {
    if (!array_key_exists($k, $parsed)) return [false, "MISSING_KEY_{$k}"];
  }
  if (!is_array($parsed["output"])) return [false, "OUTPUT_NOT_OBJECT"];
  foreach (["source_facts", "derived_recommendations", "unknowns", "conflicts"] as $k) {
    if (isset($parsed[$k]) && !is_array($parsed[$k])) return [false, "FIELD_NOT_ARRAY_{$k}"];
  }
  $requiredOutputKeys = qoyneP3_luma_agent_output_schema($agentId);
  foreach ($requiredOutputKeys as $k) {
    if (!array_key_exists($k, $parsed["output"])) return [false, "OUTPUT_MISSING_{$k}"];
  }
  return [true, null];
}

/** Defensive normalization applied to every parsed envelope before persistence. */
function qoyneP3_luma_normalize_envelope(array $parsed, string $agentId): array {
  $conf = $parsed["confidence"] ?? 0.5;
  if (!is_numeric($conf)) $conf = 0.5;
  $conf = max(0.0, min(1.0, (float)$conf));

  return [
    "agent_id" => $agentId,
    "schema_version" => QOYNE_LUMA_SCHEMA_VERSION,
    "status" => "completed",
    "confidence" => $conf,
    "source_facts" => array_values(array_filter(array_map("strval", $parsed["source_facts"] ?? []))),
    "derived_recommendations" => array_values(array_filter(array_map("strval", $parsed["derived_recommendations"] ?? []))),
    "unknowns" => array_values(array_filter(array_map("strval", $parsed["unknowns"] ?? []))),
    "conflicts" => array_values(array_filter(array_map("strval", $parsed["conflicts"] ?? []))),
    "output" => $parsed["output"],
  ];
}

// ---------------------------------------------------------------------
// Run exactly one agent call (with one repair retry on malformed JSON)
// ---------------------------------------------------------------------

// Luma agent prompts (especially agent_11_delivery, which receives all 10
// prior agents' full JSON output as context) run measurably longer than
// this wrapper's normal 30s default -- verified live (agent_11 consistently
// timed out at the default before this was raised). 120s covers the
// largest real observed prompt with margin.
const QOYNE_LUMA_GEMINI_TIMEOUT_SECONDS = 240;

// ---------------------------------------------------------------------
// Gemini failure classification + bounded, scheduled retry
// ---------------------------------------------------------------------

/**
 * A failed agent call is never retried in a tight loop (verified live: a
 * Gemini 503 outage once produced 238 calls for one agent). Instead the
 * agent is parked in 'retry_wait' with next_retry_at = now + backoff, and
 * step() refuses to call Gemini again before that time no matter how many
 * clients poll. Each retry cycle allows QOYNE_LUMA_MAX_AUTO_RETRIES retries
 * after the first call (so the full 5s -> 15s -> 30s -> 60s -> 120s schedule
 * is used, ~4 min total); once exhausted the run pauses and waits for an
 * explicit resume, which starts a fresh cycle.
 *
 * The wait happens between HTTP requests, not inside one: each step()
 * request makes at most one call per ready agent, all in flight at once, so
 * a request still lasts about one Gemini timeout regardless of how long
 * the backoff is.
 */
const QOYNE_LUMA_MAX_AUTO_RETRIES = 5;
// Short, bounded backoff (~80s per cycle + jitter): Gemini 503 "high demand"
// spikes usually clear within seconds-to-a-minute, and a 429 still waits at
// least its own Retry-After (see qoyneP3_luma_retry_delay_seconds).
const QOYNE_LUMA_RETRY_SCHEDULE_SECONDS = [5, 10, 15, 20, 30];
// A 429 asking us to wait longer than this is treated as hard quota
// exhaustion (pause the run) rather than something to wait out in-run.
const QOYNE_LUMA_MAX_RATE_LIMIT_WAIT_SECONDS = 300;

const QOYNE_LUMA_PAUSED_STATUSES = ["paused_due_to_quota", "paused_unavailable"];

// Automatic resume of a paused run (no manual Resume needed). The agent that
// paused the run stays 'retry_wait' with next_retry_at = the moment the run
// may continue; once that has passed, the next step() -- from the browser
// poll or tools/luma_worker.php -- flips the run back to 'running' under the
// per-run lock (qoyneP3_luma_auto_resume_if_due). Nothing calls Gemini before.
//  - paused_unavailable (503/per-minute retry budget used up): 15 min cooldown
//  - paused_due_to_quota (daily quota): Google's own retry delay (+60s); if it
//    gives none, the next midnight US-Pacific (when Gemini daily quotas reset)
const QOYNE_LUMA_UNAVAILABLE_COOLDOWN_SECONDS = 900;
const QOYNE_LUMA_QUOTA_RESUME_MARGIN_SECONDS = 60;

/** Seconds until a daily-quota-paused run may try again. */
function qoyneP3_luma_quota_resume_wait_seconds(?int $retryAfter): int {
  if ($retryAfter !== null && $retryAfter > 0) return $retryAfter + QOYNE_LUMA_QUOTA_RESUME_MARGIN_SECONDS;
  $tz = new DateTimeZone("America/Los_Angeles");
  $now = new DateTime("now", $tz);
  $midnight = (clone $now)->modify("tomorrow");
  return max(1, $midnight->getTimestamp() - $now->getTimestamp()) + QOYNE_LUMA_QUOTA_RESUME_MARGIN_SECONDS;
}

/**
 * Classifies a failed qoyne_gemini_ask() result via the shared classifier
 * in gemini_client.php, with Luma's own rate-limit wait ceiling. Returns
 * ["kind" => transient|rate_limited|quota_exhausted|permanent, "retry_after" => ?int].
 */
function qoyneP3_luma_classify_gemini_failure(array $result): array {
  return qoyne_gemini_classify_failure($result, QOYNE_LUMA_MAX_RATE_LIMIT_WAIT_SECONDS);
}

/** Wait before retry #$retryNumber (1-based): schedule value, raised to any Retry-After, plus 0-20% jitter. */
function qoyneP3_luma_retry_delay_seconds(int $retryNumber, ?int $retryAfter): int {
  $schedule = QOYNE_LUMA_RETRY_SCHEDULE_SECONDS;
  $base = $schedule[min(max($retryNumber, 1), count($schedule)) - 1];
  if ($retryAfter !== null) $base = max($base, $retryAfter);
  // Jitter is only ever added, so a server-provided Retry-After is always honored.
  return (int)ceil($base * (1 + mt_rand(0, 200) / 1000));
}

/**
 * Single seam for the agent's Gemini call. Tests (tools/tests/luma_retry_test.php)
 * install a fake via $GLOBALS["QOYNE_LUMA_TEST_GEMINI_ASK"] so no real
 * Gemini request is ever made; production never sets it.
 */
function qoyneP3_luma_gemini_ask(string $prompt): array {
  $t0 = microtime(true);
  $fake = $GLOBALS["QOYNE_LUMA_TEST_GEMINI_ASK"] ?? null;
  $result = is_callable($fake) ? $fake($prompt) : qoyne_gemini_ask($prompt, [], QOYNE_LUMA_GEMINI_TIMEOUT_SECONDS);
  $result["latency_ms"] = (int)round((microtime(true) - $t0) * 1000);   // additive; read only by the call log
  return $result;
}

/**
 * Concurrent counterpart of the seam above: several agents' calls in flight
 * at once (qoyne_gemini_ask_many, curl_multi). $onResult($agentId, $result)
 * fires as each finishes. Under the test fake the calls run one by one.
 */
function qoyneP3_luma_gemini_ask_many(array $promptsByAgent, callable $onResult): void {
  $fake = $GLOBALS["QOYNE_LUMA_TEST_GEMINI_ASK"] ?? null;
  if (is_callable($fake)) {
    foreach ($promptsByAgent as $agentId => $prompt) {
      $t0 = microtime(true);
      $result = $fake($prompt);
      $result["latency_ms"] = (int)round((microtime(true) - $t0) * 1000);
      $onResult($agentId, $result);
    }
    return;
  }
  // All calls start together, so time since the batch start = this call's latency.
  $t0 = microtime(true);
  qoyne_gemini_ask_many($promptsByAgent, QOYNE_LUMA_GEMINI_TIMEOUT_SECONDS, function ($agentId, array $result) use ($onResult, $t0) {
    $result["latency_ms"] = (int)round((microtime(true) - $t0) * 1000);   // additive; read only by the call log
    $onResult($agentId, $result);
  });
}

/**
 * Per-call metrics (latency, tokens, prompt size/hash, model, outcome) as one
 * 'agent_call' row in the existing phase3_luma_audit_log. Observability only:
 * never changes the run, and a failed insert is logged and ignored. Error text
 * is not stored (it stays in phase3_luma_agent_runs.error as before).
 */
function qoyneP3_luma_log_agent_call(mysqli $conn, int $runId, int $projectId, string $agentId, string $call, string $prompt, array $result): void {
  try {
    $meta = json_encode([
      "run_id" => $runId,
      "agent_id" => $agentId,
      "call" => $call,   // "call" | "repair"
      "ok" => (bool)($result["ok"] ?? false),
      "model" => $result["model"] ?? null,
      "latency_ms" => $result["latency_ms"] ?? null,
      "prompt_chars" => mb_strlen($prompt),
      "prompt_sha256" => substr(hash("sha256", $prompt), 0, 16),
      "prompt_tokens" => $result["prompt_tokens"] ?? null,
      "output_tokens" => $result["output_tokens"] ?? null,
      "thoughts_tokens" => $result["thoughts_tokens"] ?? null,
      "total_tokens" => $result["total_tokens"] ?? null,
      "http_code" => $result["http_code"] ?? null,
    ], JSON_UNESCAPED_UNICODE);
    $stmt = $conn->prepare("INSERT INTO phase3_luma_audit_log (project_id, actor_user_id, actor_role, action, metadata_json) VALUES (?, 0, 'system', 'agent_call', ?)");
    if (!$stmt) { error_log("[luma_orchestrator] agent_call log skipped: " . $conn->error); return; }
    $stmt->bind_param("is", $projectId, $meta);
    if (!$stmt->execute()) error_log("[luma_orchestrator] agent_call log skipped: " . $stmt->error);
  } catch (\Throwable $e) {
    error_log("[luma_orchestrator] agent_call log skipped: " . $e->getMessage());
  }
}

function qoyneP3_luma_call_agent_once(string $agentId, array $projectContext, array $priorOutputsMap): array {
  $prompt = qoyneP3_luma_build_agent_prompt($agentId, $projectContext, $priorOutputsMap);
  return qoyneP3_luma_agent_outcome($agentId, $prompt, qoyneP3_luma_gemini_ask($prompt), true);
}

/**
 * Turns one agent's Gemini result into the run outcome: a validated,
 * normalized envelope, or a classified failure. A malformed reply gets the
 * one-time strict repair call -- unless $allowRepair is false, in which case
 * null is returned so a concurrent caller can repair it after the batch.
 */
function qoyneP3_luma_agent_outcome(string $agentId, string $prompt, array $result, bool $allowRepair, ?callable $onRepairCall = null): ?array {
  if (!$result["ok"]) {
    return [
      "ok" => false,
      "error" => "GEMINI_CALL_FAILED: " . $result["error"],
      "failure" => qoyneP3_luma_classify_gemini_failure($result),
    ];
  }

  $raw = (string)$result["text"];
  $clean = qoyne_pipeline_strip_json_fences($raw);
  $parsed = json_decode($clean, true);
  [$valid, $reason] = qoyneP3_luma_validate_envelope($parsed, $agentId);

  if (!$valid) {
    if (!$allowRepair) return null;
    // One-time strict repair retry (spec section 25).
    $repairPrompt = qoyneP3_luma_build_repair_prompt($prompt, $raw);
    $repairResult = qoyneP3_luma_gemini_ask($repairPrompt);
    if ($onRepairCall) $onRepairCall($repairPrompt, $repairResult);
    if (!$repairResult["ok"]) {
      return [
        "ok" => false,
        "error" => "GEMINI_CALL_FAILED: " . $repairResult["error"],
        "failure" => qoyneP3_luma_classify_gemini_failure($repairResult),
      ];
    }
    $clean2 = qoyne_pipeline_strip_json_fences((string)$repairResult["text"]);
    $parsed2 = json_decode($clean2, true);
    [$valid2, $reason2] = qoyneP3_luma_validate_envelope($parsed2, $agentId);
    if ($valid2) {
      return ["ok" => true, "envelope" => qoyneP3_luma_normalize_envelope($parsed2, $agentId)];
    }
    // Still malformed after the repair -- model flakiness, so it gets the
    // same bounded retry budget as a transient outage.
    return ["ok" => false, "error" => "INVALID_AGENT_OUTPUT: {$reason2}", "failure" => ["kind" => "transient", "retry_after" => null]];
  }

  return ["ok" => true, "envelope" => qoyneP3_luma_normalize_envelope($parsed, $agentId)];
}

// ---------------------------------------------------------------------
// Step: process every agent of a run that is ready right now (all context
// dependencies completed), concurrently. Returns the full current run status
// either way.
// ---------------------------------------------------------------------

function qoyneP3_luma_step(mysqli $conn, int $runId, int $projectId): array {
  $runStmt = $conn->prepare("SELECT id, project_id, status FROM phase3_luma_runs WHERE id = ? LIMIT 1");
  $runStmt->bind_param("i", $runId);
  $runStmt->execute();
  $run = $runStmt->get_result()->fetch_assoc();
  if (!$run) return ["ok" => false, "error" => "RUN_NOT_FOUND"];

  // Paused runs go through to the lock too: step_locked() auto-resumes them
  // once their resume time has passed (and is a no-op before that).
  if ($run["status"] !== "running" && !in_array($run["status"], QOYNE_LUMA_PAUSED_STATUSES, true)) {
    return qoyneP3_luma_get_run_status_by_id($conn, $runId);
  }

  // Per-run worker lock. phase3_luma_active_run only prevents a second RUN;
  // this prevents two concurrent step() calls (second tab, double click,
  // auto-poll + Resume) from calling Gemini for the same agent at once.
  // A MySQL named lock is connection-scoped, so a worker that crashes
  // mid-call has its lock released by the server automatically.
  $lockName = "qoyne_luma_run_" . $runId;
  $lockStmt = $conn->prepare("SELECT GET_LOCK(?, 0) AS got");
  $lockStmt->bind_param("s", $lockName);
  $lockStmt->execute();
  $got = (int)($lockStmt->get_result()->fetch_assoc()["got"] ?? 0);
  if ($got !== 1) {
    $status = qoyneP3_luma_get_run_status_by_id($conn, $runId);
    $status["busy"] = true;
    return $status;
  }

  try {
    return qoyneP3_luma_step_locked($conn, $runId, $projectId);
  } finally {
    $relStmt = $conn->prepare("SELECT RELEASE_LOCK(?)");
    $relStmt->bind_param("s", $lockName);
    $relStmt->execute();
    $relStmt->get_result();
  }
}

function qoyneP3_luma_step_locked(mysqli $conn, int $runId, int $projectId): array {
  // Re-read under the lock: another worker may have finished or paused the
  // run between the unlocked check above and acquiring the lock.
  $runStmt = $conn->prepare("SELECT status FROM phase3_luma_runs WHERE id = ? LIMIT 1");
  $runStmt->bind_param("i", $runId);
  $runStmt->execute();
  $run = $runStmt->get_result()->fetch_assoc();
  if ($run && in_array($run["status"], QOYNE_LUMA_PAUSED_STATUSES, true)
      && qoyneP3_luma_auto_resume_if_due($conn, $runId, $projectId)) {
    $run["status"] = "running";
  }
  if (!$run || $run["status"] !== "running") {
    return qoyneP3_luma_get_run_status_by_id($conn, $runId);
  }

  $agentsStmt = $conn->prepare("SELECT id, agent_id, agent_order, status, attempt, retry_count, (next_retry_at IS NULL OR next_retry_at <= NOW()) AS retry_due, output_json FROM phase3_luma_agent_runs WHERE run_id = ? ORDER BY agent_order ASC");
  $agentsStmt->bind_param("i", $runId);
  $agentsStmt->execute();
  $agentRows = $agentsStmt->get_result()->fetch_all(MYSQLI_ASSOC);

  $priorOutputsMap = [];
  $openAgents = 0;
  foreach ($agentRows as $row) {
    if ($row["status"] === "completed") {
      $decoded = json_decode((string)$row["output_json"], true);
      if (is_array($decoded)) $priorOutputsMap[$row["agent_id"]] = $decoded;
      continue;
    }
    $openAgents++;
  }

  if ($openAgents === 0) {
    // All agents completed -- reconcile + compile, then close the run.
    return qoyneP3_luma_finish_run($conn, $runId, $projectId, $priorOutputsMap);
  }

  // Every open agent whose context dependencies (qoyneP3_luma_agent_context_deps)
  // are all completed runs NOW, concurrently with the others that are ready --
  // e.g. agent_09_ai alongside agent_05_data, agent_08_security alongside
  // agent_07_ux. Agents still waiting on a dependency are simply not ready, so
  // dependent agents keep their order. Backoffs are never cut short, but an
  // agent waiting out its backoff no longer blocks agents that don't need it.
  $ready = qoyneP3_luma_ready_agents($agentRows);
  if (!$ready) {
    return qoyneP3_luma_get_run_status_by_id($conn, $runId);
  }

  $projectContext = qoyneP3_luma_build_project_context($conn, $projectId);
  $updStart = $conn->prepare("UPDATE phase3_luma_agent_runs SET status = 'running', attempt = ?, next_retry_at = NULL, started_at = NOW() WHERE id = ?");
  $prompts = [];
  $rowByAgent = [];
  foreach ($ready as $row) {
    $attempt = (int)$row["attempt"] + 1;
    $updStart->bind_param("ii", $attempt, $row["id"]);
    $updStart->execute();
    $prompts[$row["agent_id"]] = qoyneP3_luma_build_agent_prompt($row["agent_id"], $projectContext, $priorOutputsMap);
    $rowByAgent[$row["agent_id"]] = $row;
  }

  // Each agent is persisted the moment its own call finishes, so a slow or
  // failing sibling never holds back (or loses) a completed result.
  $results = [];
  $needsRepair = [];
  qoyneP3_luma_gemini_ask_many($prompts, function ($agentId, array $result) use ($conn, $runId, $projectId, $prompts, $rowByAgent, &$results, &$needsRepair) {
    $results[$agentId] = $result;
    qoyneP3_luma_log_agent_call($conn, $runId, $projectId, $agentId, "call", $prompts[$agentId], $result);
    $outcome = qoyneP3_luma_agent_outcome($agentId, $prompts[$agentId], $result, false);
    if ($outcome === null) { $needsRepair[] = $agentId; return; }   // malformed -> repair after the batch
    qoyneP3_luma_record_agent_outcome($conn, $runId, $projectId, $rowByAgent[$agentId], $outcome);
  });
  foreach ($needsRepair as $agentId) {
    $logRepair = function (string $repairPrompt, array $repairResult) use ($conn, $runId, $projectId, $agentId) {
      qoyneP3_luma_log_agent_call($conn, $runId, $projectId, $agentId, "repair", $repairPrompt, $repairResult);
    };
    $outcome = qoyneP3_luma_agent_outcome($agentId, $prompts[$agentId], $results[$agentId], true, $logRepair);
    qoyneP3_luma_record_agent_outcome($conn, $runId, $projectId, $rowByAgent[$agentId], $outcome);
  }

  return qoyneP3_luma_get_run_status_by_id($conn, $runId);
}

/**
 * Open agents that can be called right now: every context dependency is
 * completed, and a 'retry_wait' row only once its backoff is due. 'running'
 * and 'failed' rows count as open: every in-flight call for a run happens
 * inside the one step() that holds the per-run lock, so a 'running' row seen
 * by a later step is always stale (crashed worker) and is retried -- spec
 * section 25's "agent timeout -> mark failed, allow retry".
 * $rows need agent_id, status and retry_due (truthy when due).
 */
function qoyneP3_luma_ready_agents(array $rows): array {
  $completed = [];
  foreach ($rows as $r) if ($r["status"] === "completed") $completed[$r["agent_id"]] = true;
  $ready = [];
  foreach ($rows as $r) {
    if ($r["status"] === "completed") continue;
    if ($r["status"] === "retry_wait" && !$r["retry_due"]) continue;
    foreach (qoyneP3_luma_agent_context_deps($r["agent_id"]) as $dep) {
      if (!isset($completed[$dep])) continue 2;
    }
    $ready[] = $r;
  }
  return $ready;
}

/** Persists one agent's outcome: completed envelope, or the retry policy for a failure. */
function qoyneP3_luma_record_agent_outcome(mysqli $conn, int $runId, int $projectId, array $agentRow, array $outcome): void {
  if (!$outcome["ok"]) {
    // Agent failure never corrupts the run or prior successful agents (spec
    // section 25): completed rows are untouched, and every outcome leaves
    // the run resumable from this same agent.
    qoyneP3_luma_handle_agent_failure($conn, $runId, $projectId, $agentRow, (string)$outcome["error"], $outcome["failure"] ?? ["kind" => "transient", "retry_after" => null]);
    return;
  }
  $envelope = $outcome["envelope"];
  $outputJson = json_encode($envelope, JSON_UNESCAPED_UNICODE);
  $confidence = (float)$envelope["confidence"];
  $updOk = $conn->prepare("UPDATE phase3_luma_agent_runs SET status = 'completed', confidence = ?, output_json = ?, error = NULL, retry_count = 0, next_retry_at = NULL, completed_at = NOW() WHERE id = ?");
  $updOk->bind_param("dsi", $confidence, $outputJson, $agentRow["id"]);
  $updOk->execute();
}

/**
 * Applies the retry policy to one failed agent call:
 *   transient / rate_limited -- 'retry_wait' with next_retry_at scheduled,
 *                               until QOYNE_LUMA_MAX_AUTO_RETRIES is used up,
 *                               then the run pauses as 'paused_unavailable'
 *   quota_exhausted          -- run pauses as 'paused_due_to_quota' at once
 *   permanent                -- run stops as 'failed' with a clear error
 * In every case the active-run lock is KEPT, so an explicit resume (after
 * the quota resets / the config is fixed) continues this same run from this
 * same agent instead of re-running completed agents in a new run.
 */
function qoyneP3_luma_handle_agent_failure(mysqli $conn, int $runId, int $projectId, array $agentRow, string $error, array $failure): void {
  $agentRowId = (int)$agentRow["id"];
  $agentId = (string)$agentRow["agent_id"];
  $err = mb_substr($error, 0, 490);
  $kind = (string)($failure["kind"] ?? "transient");

  if ($kind === "transient" || $kind === "rate_limited") {
    $retryNumber = (int)$agentRow["retry_count"] + 1;
    if ($retryNumber <= QOYNE_LUMA_MAX_AUTO_RETRIES) {
      $delay = qoyneP3_luma_retry_delay_seconds($retryNumber, $failure["retry_after"] ?? null);
      $upd = $conn->prepare("UPDATE phase3_luma_agent_runs SET status = 'retry_wait', retry_count = ?, next_retry_at = DATE_ADD(NOW(), INTERVAL ? SECOND), error = ? WHERE id = ?");
      $upd->bind_param("iisi", $retryNumber, $delay, $err, $agentRowId);
      $upd->execute();
      return;
    }
    $runStatus = "paused_unavailable";
    $runError = "{$agentId}: Gemini still unavailable after " . QOYNE_LUMA_MAX_AUTO_RETRIES . " automatic retries -- {$err}";
    $resumeIn = QOYNE_LUMA_UNAVAILABLE_COOLDOWN_SECONDS;
  } elseif ($kind === "quota_exhausted") {
    $runStatus = "paused_due_to_quota";
    $runError = "{$agentId}: Gemini quota exhausted -- {$err}";
    $resumeIn = qoyneP3_luma_quota_resume_wait_seconds($failure["retry_after"] ?? null);
  } else {
    $runStatus = "failed";
    $runError = "{$agentId}: {$err}";
    $resumeIn = null;
  }

  if ($resumeIn !== null) {
    // Paused, not failed: the agent waits in 'retry_wait' until the run may
    // auto-resume (see QOYNE_LUMA_UNAVAILABLE_COOLDOWN_SECONDS above).
    $upd = $conn->prepare("UPDATE phase3_luma_agent_runs SET status = 'retry_wait', next_retry_at = DATE_ADD(NOW(), INTERVAL ? SECOND), error = ? WHERE id = ?");
    $upd->bind_param("isi", $resumeIn, $err, $agentRowId);
  } else {
    $upd = $conn->prepare("UPDATE phase3_luma_agent_runs SET status = 'failed', next_retry_at = NULL, error = ? WHERE id = ?");
    $upd->bind_param("si", $err, $agentRowId);
  }
  $upd->execute();

  $runError = mb_substr($runError, 0, 250);
  if ($runStatus === "failed") {
    $updRun = $conn->prepare("UPDATE phase3_luma_runs SET status = ?, error = ?, completed_at = NOW() WHERE id = ?");
    $updProj = $conn->prepare("UPDATE partner_phase3_projects SET luma_status = 'analysis_failed' WHERE id = ?");
    $updProj->bind_param("i", $projectId);
    $updProj->execute();
  } else {
    $updRun = $conn->prepare("UPDATE phase3_luma_runs SET status = ?, error = ? WHERE id = ?");
  }
  $updRun->bind_param("ssi", $runStatus, $runError, $runId);
  $updRun->execute();
  error_log("[luma_orchestrator] run {$runId} {$runStatus}: {$runError}");
}

/**
 * Explicit resume of a paused run, or of a run stopped by a permanent error
 * that still holds the active-run lock: flips it back to 'running' and
 * gives its unfinished agents a fresh retry budget. Completed agents are
 * never touched (never re-run). A run that is already running -- including
 * one waiting out a backoff -- is left alone, so Resume can't bypass the
 * schedule. Returns true if the run was resumed.
 */
function qoyneP3_luma_resume_run(mysqli $conn, int $runId, int $projectId): bool {
  $upd = $conn->prepare("UPDATE phase3_luma_runs SET status = 'running', error = NULL, completed_at = NULL WHERE id = ? AND status IN ('paused_due_to_quota', 'paused_unavailable', 'failed')");
  $upd->bind_param("i", $runId);
  $upd->execute();
  if ($upd->affected_rows < 1) return false;

  $updAgents = $conn->prepare("UPDATE phase3_luma_agent_runs SET retry_count = 0, next_retry_at = NULL WHERE run_id = ? AND status <> 'completed'");
  $updAgents->bind_param("i", $runId);
  $updAgents->execute();

  $updProj = $conn->prepare("UPDATE partner_phase3_projects SET luma_status = 'analyzing' WHERE id = ?");
  $updProj->bind_param("i", $projectId);
  $updProj->execute();
  return true;
}

/**
 * Automatic resume (no user action): a PAUSED run (never a 'failed' one) is
 * flipped back to 'running' only once no agent of it is still waiting for a
 * future next_retry_at -- i.e. its quota-reset / cooldown time has passed.
 * Atomic single UPDATE, so concurrent pollers/workers can't double-resume.
 * A legacy pause with no stored time (paused before auto-resume existed) is
 * due at once: exactly one call then tells whether the quota is back, and a
 * still-exhausted quota re-pauses with Google's real reset time.
 * Same agent reset as an explicit Resume: fresh retry budget, completed
 * agents untouched.
 */
function qoyneP3_luma_auto_resume_if_due(mysqli $conn, int $runId, int $projectId): bool {
  $upd = $conn->prepare("
    UPDATE phase3_luma_runs SET status = 'running', error = NULL, completed_at = NULL
    WHERE id = ? AND status IN ('paused_due_to_quota', 'paused_unavailable')
      AND NOT EXISTS (SELECT 1 FROM phase3_luma_agent_runs a WHERE a.run_id = ? AND a.status = 'retry_wait' AND a.next_retry_at > NOW())
  ");
  $upd->bind_param("ii", $runId, $runId);
  $upd->execute();
  if ($upd->affected_rows < 1) return false;

  $updAgents = $conn->prepare("UPDATE phase3_luma_agent_runs SET retry_count = 0, next_retry_at = NULL WHERE run_id = ? AND status <> 'completed'");
  $updAgents->bind_param("i", $runId);
  $updAgents->execute();
  $updProj = $conn->prepare("UPDATE partner_phase3_projects SET luma_status = 'analyzing' WHERE id = ?");
  $updProj->bind_param("i", $projectId);
  $updProj->execute();
  error_log("[luma_orchestrator] run {$runId} auto-resumed");
  return true;
}

// ---------------------------------------------------------------------
// Finish: all 11 agents completed -- reconcile + compile Blueprint.
// ---------------------------------------------------------------------

function qoyneP3_luma_finish_run(mysqli $conn, int $runId, int $projectId, array $priorOutputsMap): array {
  require_once __DIR__ . "/luma_blueprint_compiler.php";

  try {
    $compiled = qoyneP3_luma_compile_blueprint($conn, $projectId, $priorOutputsMap);
  } catch (Throwable $e) {
    error_log("[luma_orchestrator] compile failed: " . $e->getMessage());
    $updFail = $conn->prepare("UPDATE phase3_luma_runs SET status = 'failed', error = ?, completed_at = NOW() WHERE id = ?");
    $err = mb_substr($e->getMessage(), 0, 490);
    $updFail->bind_param("si", $err, $runId);
    $updFail->execute();
    $updProj = $conn->prepare("UPDATE partner_phase3_projects SET luma_status = 'analysis_failed' WHERE id = ?");
    $updProj->bind_param("i", $projectId);
    $updProj->execute();
    qoyneP3_luma_release_lock($conn, $projectId);
    return qoyneP3_luma_get_run_status_by_id($conn, $runId);
  }

  $nextVersion = 1;
  $verStmt = $conn->prepare("SELECT MAX(version) AS v FROM phase3_luma_blueprints WHERE project_id = ?");
  $verStmt->bind_param("i", $projectId);
  $verStmt->execute();
  $maxVer = $verStmt->get_result()->fetch_assoc()["v"] ?? null;
  if ($maxVer !== null) $nextVersion = (int)$maxVer + 1;

  $blueprintJson = json_encode($compiled["blueprint"], JSON_UNESCAPED_UNICODE);
  $markdown = $compiled["markdown"];
  $insBp = $conn->prepare("INSERT INTO phase3_luma_blueprints (project_id, run_id, version, blueprint_json, compiled_markdown, status) VALUES (?, ?, ?, ?, ?, 'ready')");
  $insBp->bind_param("iiiss", $projectId, $runId, $nextVersion, $blueprintJson, $markdown);
  $insBp->execute();

  $updRun = $conn->prepare("UPDATE phase3_luma_runs SET status = 'completed', completed_at = NOW() WHERE id = ?");
  $updRun->bind_param("i", $runId);
  $updRun->execute();

  $updProj = $conn->prepare("UPDATE partner_phase3_projects SET luma_status = 'blueprint_ready' WHERE id = ?");
  $updProj->bind_param("i", $projectId);
  $updProj->execute();

  qoyneP3_luma_release_lock($conn, $projectId);

  return qoyneP3_luma_get_run_status_by_id($conn, $runId);
}

// ---------------------------------------------------------------------
// Status readers
// ---------------------------------------------------------------------

function qoyneP3_luma_get_run_status_by_id(mysqli $conn, int $runId): array {
  $runStmt = $conn->prepare("SELECT id, project_id, status, error, started_at, completed_at FROM phase3_luma_runs WHERE id = ? LIMIT 1");
  $runStmt->bind_param("i", $runId);
  $runStmt->execute();
  $run = $runStmt->get_result()->fetch_assoc();
  if (!$run) return ["ok" => false, "error" => "RUN_NOT_FOUND"];

  $agentsStmt = $conn->prepare("SELECT agent_id, agent_order, status, attempt, retry_count, GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), next_retry_at)) AS retry_in_seconds, confidence, error, completed_at FROM phase3_luma_agent_runs WHERE run_id = ? ORDER BY agent_order ASC");
  $agentsStmt->bind_param("i", $runId);
  $agentsStmt->execute();
  $agents = $agentsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
  $titles = qoyneP3_luma_agent_titles();
  $retrying = null;
  foreach ($agents as &$a) {
    $a["title"] = $titles[$a["agent_id"]] ?? $a["agent_id"];
    $a["confidence"] = $a["confidence"] !== null ? (float)$a["confidence"] : null;
    $a["retry_count"] = (int)$a["retry_count"];
    $a["retry_in_seconds"] = $a["retry_in_seconds"] !== null ? (int)$a["retry_in_seconds"] : null;
    if ($retrying === null && $a["status"] === "retry_wait") $retrying = $a;
  }
  unset($a);

  $completedCount = count(array_filter($agents, fn($a) => $a["status"] === "completed"));
  $failedCount = count(array_filter($agents, fn($a) => $a["status"] === "failed"));

  // Paused runs resume by themselves (qoyneP3_luma_auto_resume_if_due) once
  // the latest waiting agent's next_retry_at has passed; 0 = due now.
  $autoResumeIn = null;
  $autoResumeAt = null;
  if (in_array($run["status"], QOYNE_LUMA_PAUSED_STATUSES, true)) {
    $arStmt = $conn->prepare("SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), MAX(next_retry_at))) AS secs, MAX(next_retry_at) AS at FROM phase3_luma_agent_runs WHERE run_id = ? AND status = 'retry_wait' AND next_retry_at IS NOT NULL");
    $arStmt->bind_param("i", $runId);
    $arStmt->execute();
    $ar = $arStmt->get_result()->fetch_assoc();
    $autoResumeIn = ($ar && $ar["secs"] !== null) ? (int)$ar["secs"] : 0;
    $autoResumeAt = ($ar && $ar["at"] !== null) ? (string)$ar["at"] : null;
  }

  // While some agent can run right now (its dependencies are done and it
  // isn't waiting out a backoff), the client should step again immediately
  // rather than sit out another agent's retry countdown.
  if ($retrying !== null && $run["status"] === "running") {
    $readyNow = qoyneP3_luma_ready_agents(array_map(fn($a) => $a + ["retry_due" => ($a["retry_in_seconds"] ?? 0) <= 0], $agents));
    if ($readyNow) $retrying["retry_in_seconds"] = null;
  }

  return [
    "ok" => true,
    "run_id" => (int)$run["id"],
    "project_id" => (int)$run["project_id"],
    "status" => $run["status"],
    "error" => $run["error"],
    "agents" => $agents,
    "total_agents" => count($agents),
    "completed_agents" => $completedCount,
    "failed_agents" => $failedCount,
    "done" => in_array($run["status"], ["completed", "failed"], true),
    // Paused runs are not done: they wait for an explicit resume.
    "paused" => in_array($run["status"], QOYNE_LUMA_PAUSED_STATUSES, true),
    // Set while the backend is still inside its retry budget: the client
    // should wait this long, then step again (an earlier step is a no-op).
    "retrying_agent_id" => $retrying["agent_id"] ?? null,
    "retry_in_seconds" => ($retrying !== null && $retrying["retry_in_seconds"] !== null) ? (int)$retrying["retry_in_seconds"] : null,
    "retry_number" => $retrying !== null ? (int)$retrying["retry_count"] : null,
    "max_auto_retries" => QOYNE_LUMA_MAX_AUTO_RETRIES,
    // Paused runs only: seconds until the run resumes by itself (0 = on the
    // next step), and the DB time it is due.
    "auto_resume_in_seconds" => $autoResumeIn,
    "auto_resume_at" => $autoResumeAt,
  ];
}

function qoyneP3_luma_get_latest_status(mysqli $conn, int $projectId): array {
  $activeRunId = qoyneP3_luma_get_active_run_id($conn, $projectId);
  if ($activeRunId !== null) {
    return qoyneP3_luma_get_run_status_by_id($conn, $activeRunId);
  }
  $stmt = $conn->prepare("SELECT id FROM phase3_luma_runs WHERE project_id = ? ORDER BY id DESC LIMIT 1");
  $stmt->bind_param("i", $projectId);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  if (!$row) return ["ok" => true, "run_id" => null, "status" => "none", "agents" => [], "done" => true];
  return qoyneP3_luma_get_run_status_by_id($conn, (int)$row["id"]);
}
