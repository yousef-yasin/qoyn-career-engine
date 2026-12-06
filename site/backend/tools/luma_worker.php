<?php
/**
 * utbn-backend/tools/luma_worker.php
 *
 * Server-side driver for Phase 3 Luma runs, so a run finishes -- and a run
 * paused for Gemini quota / unavailability resumes by itself -- without a
 * browser tab open and without anyone pressing Resume.
 *
 *   php tools/luma_worker.php          loop forever (one pass every 15s)
 *   php tools/luma_worker.php --once   one pass, then exit (Task Scheduler / cron)
 *
 * Each pass only steps runs through the normal qoyneP3_luma_step() -- same
 * per-run GET_LOCK as the browser (so worker + open tab never double-call
 * Gemini), same dependency/concurrency rules, same retry/backoff, completed
 * agents never re-run. It calls Gemini only when a step is actually due:
 *  - paused runs (paused_due_to_quota / paused_unavailable): step() resumes
 *    them only once their stored resume time has passed; before that a
 *    step is a no-op (no Gemini call), so quota is never hammered;
 *  - 'running' runs with agent activity in the last 30 minutes (a tab was
 *    closed mid-run). Runs left 'running' and untouched for longer are
 *    ignored on purpose -- old abandoned runs are never woken up.
 * Only one worker instance runs at a time (named lock).
 */
if (PHP_SAPI !== "cli") { http_response_code(404); exit; }

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../lib/luma_orchestrator.php";

const QOYNE_LUMA_WORKER_POLL_SECONDS = 15;
const QOYNE_LUMA_WORKER_RECENT_MINUTES = 30;
const QOYNE_LUMA_WORKER_MAX_STEPS_PER_RUN = 30;

function luma_worker_log(string $msg): void { echo "[" . date("Y-m-d H:i:s") . "] {$msg}\n"; }

function luma_worker_candidates(mysqli $conn): array {
  $recent = QOYNE_LUMA_WORKER_RECENT_MINUTES;
  $sql = "
    SELECT r.id, r.project_id, r.status
    FROM phase3_luma_runs r
    JOIN phase3_luma_active_run ar ON ar.run_id = r.id
    WHERE r.status IN ('paused_due_to_quota', 'paused_unavailable')
       OR (r.status = 'running' AND EXISTS (
             SELECT 1 FROM phase3_luma_agent_runs a
             WHERE a.run_id = r.id
               AND (a.started_at >= NOW() - INTERVAL {$recent} MINUTE OR a.completed_at >= NOW() - INTERVAL {$recent} MINUTE)))
    ORDER BY r.id";
  $res = $conn->query($sql);
  return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

/** Steps one run until it stops making progress (waiting, paused, busy or done). */
function luma_worker_drive(mysqli $conn, int $runId, int $projectId): void {
  $sig = function (array $s) {
    $att = 0; foreach ($s["agents"] ?? [] as $a) $att += (int)$a["attempt"];
    return ($s["status"] ?? "") . "|" . ($s["completed_agents"] ?? 0) . "|" . $att;
  };
  $before = $sig(qoyneP3_luma_get_run_status_by_id($conn, $runId));
  for ($i = 0; $i < QOYNE_LUMA_WORKER_MAX_STEPS_PER_RUN; $i++) {
    $s = qoyneP3_luma_step($conn, $runId, $projectId);
    if (!($s["ok"] ?? false)) { luma_worker_log("run {$runId}: step error " . ($s["error"] ?? "?")); return; }
    $after = $sig($s);
    if (!empty($s["busy"])) { luma_worker_log("run {$runId}: busy (another worker/tab holds it)"); return; }
    if ($after !== $before) {
      luma_worker_log("run {$runId}: {$s['status']} {$s['completed_agents']}/{$s['total_agents']}"
        . ($s["paused"] ? " -- paused, auto-resume in " . (int)$s["auto_resume_in_seconds"] . "s" : "")
        . ($s["retry_in_seconds"] !== null && !$s["paused"] ? " -- retry in {$s['retry_in_seconds']}s" : ""));
    }
    if (!empty($s["done"]) || !empty($s["paused"]) || $after === $before) return;   // finished / paused / nothing due
    $before = $after;
  }
}

function luma_worker_pass(mysqli $conn): void {
  foreach (luma_worker_candidates($conn) as $r) {
    try {
      luma_worker_drive($conn, (int)$r["id"], (int)$r["project_id"]);
    } catch (Throwable $e) {
      luma_worker_log("run {$r['id']}: exception " . $e->getMessage());
    }
  }
}

$lock = $conn->query("SELECT GET_LOCK('qoyne_luma_worker', 0) AS got")->fetch_assoc();
if ((int)($lock["got"] ?? 0) !== 1) { luma_worker_log("another luma_worker is already running -- exiting"); exit(0); }

$once = in_array("--once", $argv ?? [], true);
luma_worker_log("luma_worker started (" . ($once ? "single pass" : "loop, every " . QOYNE_LUMA_WORKER_POLL_SECONDS . "s") . ")");
do {
  luma_worker_pass($conn);
  if ($once) break;
  sleep(QOYNE_LUMA_WORKER_POLL_SECONDS);
} while (true);
