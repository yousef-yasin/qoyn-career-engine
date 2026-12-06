<?php
/**
 * utbn-backend/tools/tests/luma_retry_test.php
 *
 * CLI tests for the Phase 3 Luma 11-agent run: Gemini failure
 * classification, bounded retry/backoff, pause/fail semantics, resume,
 * per-run worker lock, and strict sequential execution.
 *
 *   C:\xampp\php\php.exe tools\tests\luma_retry_test.php
 *
 * Safety:
 *   - NEVER calls Gemini: every agent call goes through the
 *     qoyneP3_luma_gemini_ask() seam with a scripted fake.
 *   - NEVER writes to the real database. It creates a throwaway database
 *     (LUMA_TEST_DB, default utbn_db_luma_migration_test), copies only the
 *     table STRUCTURES it needs from the real DB (CREATE TABLE ... LIKE),
 *     and drops it at the end. It refuses to run if that database already
 *     exists, so it can never clobber anything.
 *   - Real completed agent outputs are read (SELECT only) from the real DB
 *     as fixtures, so blueprint compilation runs on realistic data.
 */

if (PHP_SAPI !== "cli") { http_response_code(404); exit; }

require_once __DIR__ . "/../../lib/db_credentials.php";
require_once __DIR__ . "/../../lib/luma_orchestrator.php";

mysqli_report(MYSQLI_REPORT_OFF);

$creds = qoyne_load_db_credentials();
if ($creds === null) { fwrite(STDERR, "DB credentials missing\n"); exit(2); }
$realDb = $creds["dbname"];
$testDb = getenv("LUMA_TEST_DB") ?: "utbn_db_luma_migration_test";
if ($testDb === $realDb) { fwrite(STDERR, "Refusing: test DB equals real DB\n"); exit(2); }

$admin = new mysqli($creds["host"], $creds["user"], $creds["pass"], $realDb, $creds["port"]);
$admin->set_charset("utf8mb4");
$exists = $admin->query("SHOW DATABASES LIKE '" . $admin->real_escape_string($testDb) . "'")->num_rows;
if ($exists) { fwrite(STDERR, "Refusing: database {$testDb} already exists\n"); exit(2); }

// ---------------------------------------------------------------------
// Fixtures (read-only from the real DB): one real completed 11-agent run.
// ---------------------------------------------------------------------
$fx = $admin->query("SELECT a.agent_id, a.output_json FROM phase3_luma_agent_runs a
  JOIN (SELECT run_id FROM phase3_luma_agent_runs GROUP BY run_id HAVING SUM(status='completed') = 11 ORDER BY run_id LIMIT 1) r ON r.run_id = a.run_id
  ORDER BY a.agent_order");
$FIXTURES = [];
while ($row = $fx->fetch_assoc()) $FIXTURES[$row["agent_id"]] = $row["output_json"];
if (count($FIXTURES) !== 11) { fwrite(STDERR, "Need one fully completed run as fixtures\n"); exit(2); }

// ---------------------------------------------------------------------
// Throwaway database
// ---------------------------------------------------------------------
$TABLES = ["phase3_luma_runs", "phase3_luma_agent_runs", "phase3_luma_active_run", "phase3_luma_blueprints",
  "phase3_luma_sources", "phase3_luma_audit_log", "partner_phase3_projects", "partners", "company_roles",
  "phase3_tasks", "user_skills", "skills"];

if (!$admin->query("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4")) { fwrite(STDERR, "CREATE DATABASE failed: {$admin->error}\n"); exit(2); }
register_shutdown_function(function () use ($admin, $testDb) {
  $admin->query("DROP DATABASE IF EXISTS `{$testDb}`");
  echo "\n(dropped throwaway database {$testDb})\n";
});
foreach ($TABLES as $t) {
  if (!$admin->query("CREATE TABLE `{$testDb}`.`{$t}` LIKE `{$realDb}`.`{$t}`")) {
    fwrite(STDERR, "CREATE TABLE {$t} failed: {$admin->error}\n"); exit(2);
  }
}

$conn = new mysqli($creds["host"], $creds["user"], $creds["pass"], $testDb, $creds["port"]);
$conn->set_charset("utf8mb4");
// Guard: every query below must be hitting the throwaway DB.
if ($conn->query("SELECT DATABASE()")->fetch_row()[0] !== $testDb) { fwrite(STDERR, "Wrong DB\n"); exit(2); }

// ---------------------------------------------------------------------
// Minimal assertion helpers
// ---------------------------------------------------------------------
$PASS = 0; $FAIL = 0;
function check(bool $cond, string $label): void {
  global $PASS, $FAIL;
  if ($cond) { $PASS++; echo "  ok   {$label}\n"; }
  else { $FAIL++; echo "  FAIL {$label}\n"; }
}
function section(string $name): void { echo "\n== {$name}\n"; }
function q1(mysqli $c, string $sql): ?array { $r = $c->query($sql); return $r ? $r->fetch_assoc() : null; }

// ---------------------------------------------------------------------
// Fake Gemini. Responses are realistic: error results are built by running
// raw Gemini error bodies through the real qoyne_gemini_error_details()
// parser, i.e. the exact shape qoyne_gemini_ask() returns.
// ---------------------------------------------------------------------
$CALLS = [];            // agent_id per call, in order
$SCRIPT = [];           // queue of "ok" | error-name; empty queue => "ok"
$SCRIPT_BY_AGENT = [];  // agent_id => queue, consumed before $SCRIPT (for concurrent batches)

function fake_error(int $code, string $status, string $message, array $details = [], ?int $retryAfterHeader = null): array {
  $out = ["error" => ["code" => $code, "status" => $status, "message" => $message, "details" => $details],
          "__ok" => false, "__code" => $code, "__retry_after" => $retryAfterHeader];
  $structured = qoyne_gemini_error_details($out);
  return ["ok" => false, "text" => null, "error" => "GEMINI_HTTP_{$code}: {$status}: {$message}", "model" => "models/test",
          "http_code" => $code, "error_status" => $status,
          "retry_after_seconds" => $structured["retry_after_seconds"], "quota_ids" => $structured["quota_ids"]];
}
function canned(string $name): array {
  switch ($name) {
    case "503": return fake_error(503, "UNAVAILABLE", "This model is currently experiencing high demand. Spikes in demand are usually temporary. Please try again later.");
    case "404": return fake_error(404, "NOT_FOUND", "models/gemini-x is not found for API version v1, or is not supported for generateContent.");
    case "429_minute": return fake_error(429, "RESOURCE_EXHAUSTED", "You exceeded your current quota. Please retry in 40.2s.", [
      ["@type" => "type.googleapis.com/google.rpc.QuotaFailure", "violations" => [["quotaId" => "GenerateRequestsPerMinutePerProjectPerModel-FreeTier"]]],
      ["@type" => "type.googleapis.com/google.rpc.RetryInfo", "retryDelay" => "40s"]]);
    case "429_day": return fake_error(429, "RESOURCE_EXHAUSTED", "You exceeded your current quota, please check your plan and billing details.", [
      ["@type" => "type.googleapis.com/google.rpc.QuotaFailure", "violations" => [["quotaId" => "GenerateRequestsPerDayPerProjectPerModel-FreeTier"]]],
      ["@type" => "type.googleapis.com/google.rpc.RetryInfo", "retryDelay" => "21s"]]);
    case "429_day_noinfo": return fake_error(429, "RESOURCE_EXHAUSTED", "You exceeded your current quota, please check your plan and billing details.", [
      ["@type" => "type.googleapis.com/google.rpc.QuotaFailure", "violations" => [["quotaId" => "GenerateRequestsPerDayPerProjectPerModel-FreeTier"]]]]);
  }
  throw new RuntimeException("unknown canned response {$name}");
}

$GLOBALS["QOYNE_LUMA_TEST_GEMINI_ASK"] = function (string $prompt) use ($conn) {
  global $CALLS, $SCRIPT, $SCRIPT_BY_AGENT, $FIXTURES;
  // Several agents can be 'running' at once (concurrent batch), so the agent
  // is read from its own prompt ("Your agent id: ..."); the fake still checks
  // step() really marked that agent 'running' before calling.
  if (!preg_match('/Your agent id: "([a-z0-9_]+)"/', $prompt, $m)) throw new RuntimeException("fake Gemini: no agent id in prompt");
  $agentId = $m[1];
  $row = q1($conn, "SELECT agent_id FROM phase3_luma_agent_runs WHERE status = 'running' AND agent_id = '{$agentId}' ORDER BY id DESC LIMIT 1");
  if (!$row) throw new RuntimeException("fake Gemini called for {$agentId}, which is not running");
  $CALLS[] = $agentId;
  $next = !empty($SCRIPT_BY_AGENT[$agentId]) ? array_shift($SCRIPT_BY_AGENT[$agentId]) : (array_shift($SCRIPT) ?? "ok");
  if ($next === "ok") return ["ok" => true, "text" => $FIXTURES[$agentId], "error" => null, "model" => "models/test"];
  if ($next === "bad") return ["ok" => true, "text" => "this is not JSON", "error" => null, "model" => "models/test"];
  return canned($next);
};

// ---------------------------------------------------------------------
// Test project / run helpers (throwaway DB only)
// ---------------------------------------------------------------------
$conn->query("INSERT INTO partners (id, company_name) VALUES (1, 'Test Co')") || $conn->query("INSERT INTO partners (id) VALUES (1)");

function new_project(mysqli $conn): int {
  $brief = json_encode(["business_objective" => "Test objective"]);
  $stmt = $conn->prepare("INSERT INTO partner_phase3_projects (company_id, capstone_title, capstone_description, luma_brief_json) VALUES (1, 'Retry test', 'A project used only by luma_retry_test.php', ?)");
  $stmt->bind_param("s", $brief);
  if (!$stmt->execute()) throw new RuntimeException("insert project failed: " . $conn->error);
  return (int)$conn->insert_id;
}
function start_run(mysqli $conn, int $projectId): int {
  $r = qoyneP3_luma_start_or_get_run($conn, $projectId, 999);
  if (!$r["ok"]) throw new RuntimeException("start failed");
  return (int)$r["run_id"];
}
function run_status(mysqli $conn, int $runId): string { return (string)q1($conn, "SELECT status FROM phase3_luma_runs WHERE id = {$runId}")["status"]; }
function agent(mysqli $conn, int $runId, string $agentId): array {
  return q1($conn, "SELECT *, TIMESTAMPDIFF(SECOND, NOW(), next_retry_at) AS wait_s FROM phase3_luma_agent_runs WHERE run_id = {$runId} AND agent_id = '{$agentId}'");
}
function elapse_backoff(mysqli $conn, int $runId): void {
  $conn->query("UPDATE phase3_luma_agent_runs SET next_retry_at = NOW() - INTERVAL 1 SECOND WHERE run_id = {$runId} AND status = 'retry_wait'");
}
function reset_fake(): void { global $CALLS, $SCRIPT, $SCRIPT_BY_AGENT; $CALLS = []; $SCRIPT = []; $SCRIPT_BY_AGENT = []; }
/** True when every agent in $calls was called only after all its context deps. */
function deps_respected(array $calls, array $preCompleted = []): bool {
  $done = array_fill_keys($preCompleted, true);
  foreach ($calls as $a) {
    foreach (qoyneP3_luma_agent_context_deps($a) as $d) if (!isset($done[$d])) return false;
    $done[$a] = true;
  }
  return true;
}

// =====================================================================
section("Classifier");
// =====================================================================
$k = fn(array $r) => qoyneP3_luma_classify_gemini_failure($r)["kind"];
check($k(canned("503")) === "transient", "503 UNAVAILABLE -> transient");
check($k(fake_error(500, "INTERNAL", "x")) === "transient", "500 INTERNAL -> transient");
check($k(fake_error(502, "BAD_GATEWAY", "x")) === "transient", "502 BAD_GATEWAY -> transient");
check($k(fake_error(504, "DEADLINE_EXCEEDED", "x")) === "transient", "504 DEADLINE_EXCEEDED -> transient");
check($k(["ok" => false, "error" => "GEMINI_HTTP_0: TRANSPORT: Operation timed out", "http_code" => 0]) === "transient", "transport timeout -> transient");
check($k(["ok" => false, "error" => "GEMINI_EMPTY_RESPONSE"]) === "transient", "empty response -> transient");
check($k(canned("429_minute")) === "rate_limited", "429 per-minute quota -> rate_limited");
check(qoyneP3_luma_classify_gemini_failure(canned("429_minute"))["retry_after"] === 40, "429 RetryInfo retryDelay parsed (40s)");
check($k(canned("429_day")) === "quota_exhausted", "429 PerDay quota -> quota_exhausted");
check($k(fake_error(429, "RESOURCE_EXHAUSTED", "Quota exceeded for metric x, limit: 0, model: y")) === "quota_exhausted", "429 limit: 0 -> quota_exhausted");
check($k(fake_error(429, "RESOURCE_EXHAUSTED", "slow down", [], 3600)) === "quota_exhausted", "429 Retry-After 3600s -> quota_exhausted");
check($k(fake_error(429, "RESOURCE_EXHAUSTED", "slow down", [], 30)) === "rate_limited", "429 Retry-After 30s -> rate_limited");
foreach ([[400, "INVALID_ARGUMENT"], [401, "UNAUTHENTICATED"], [403, "PERMISSION_DENIED"], [404, "NOT_FOUND"]] as [$c, $s]) {
  check($k(fake_error($c, $s, "x")) === "permanent", "{$c} {$s} -> permanent");
}
check($k(["ok" => false, "error" => "GEMINI_API_KEY_MISSING"]) === "permanent", "missing API key -> permanent");

section("Gemini error detail parsing");
check(qoyne_gemini_error_details(["__retry_after" => 12, "error" => ["message" => "Please retry in 40s"]])["retry_after_seconds"] === 12, "Retry-After header wins");
check(qoyne_gemini_error_details(["error" => ["details" => [["@type" => "type.googleapis.com/google.rpc.RetryInfo", "retryDelay" => "1.5s"]]]])["retry_after_seconds"] === 2, "RetryInfo 1.5s -> 2s (ceil)");
check(qoyne_gemini_error_details(["error" => ["message" => "Please retry in 7.1s."]])["retry_after_seconds"] === 8, "message 'retry in 7.1s' -> 8s");
check(qoyne_gemini_error_details(["error" => ["message" => "x"]])["retry_after_seconds"] === null, "no hint -> null");

section("Backoff schedule (5 -> 10 -> 15 -> 20 -> 30s, +0-20% jitter)");
foreach ([1 => 5, 2 => 10, 3 => 15, 4 => 20, 5 => 30] as $n => $base) {
  $okRange = true;
  for ($i = 0; $i < 200; $i++) { $d = qoyneP3_luma_retry_delay_seconds($n, null); if ($d < $base || $d > (int)ceil($base * 1.2)) $okRange = false; }
  check($okRange, "retry #{$n}: always within [{$base}, " . (int)ceil($base * 1.2) . "]s");
}
$honored = true;
for ($i = 0; $i < 200; $i++) if (qoyneP3_luma_retry_delay_seconds(1, 40) < 40) $honored = false;
check($honored, "Retry-After 40s honored on retry #1 (never shorter)");

// =====================================================================
section("Successful execution 1 -> 11 in dependency waves (independent agents concurrent)");
// =====================================================================
reset_fake();
$p = new_project($conn);
$run = start_run($conn, $p);
check(start_run($conn, $p) === $run, "second start returns the same active run (no duplicate run)");
check((int)q1($conn, "SELECT COUNT(*) n FROM phase3_luma_agent_runs WHERE run_id = {$run}")["n"] === 11, "exactly 11 agent rows");
$waves = [];
for ($i = 0; $i < 12 && run_status($conn, $run) !== "completed"; $i++) {
  $before = count($CALLS);
  qoyneP3_luma_step($conn, $run, $p);
  if (count($CALLS) > $before) $waves[] = implode("+", array_map(fn($a) => substr($a, 6, 2), array_slice($CALLS, $before)));
}
echo "    waves: " . implode(" | ", $waves) . "\n";
check($waves === ["01", "02", "03", "04", "05+09", "06", "07+08", "10", "11"], "9 steps instead of 11: 05+09 and 07+08 run concurrently");
check(count($CALLS) === 11 && count(array_unique($CALLS)) === 11, "each agent called exactly once (" . count($CALLS) . " calls)");
check(deps_respected($CALLS), "every agent called only after all its context dependencies completed");
check(run_status($conn, $run) === "completed", "run completed");
check((int)q1($conn, "SELECT COUNT(*) n FROM phase3_luma_blueprints WHERE run_id = {$run}")["n"] === 1, "blueprint compiled and stored");
check((int)q1($conn, "SELECT COUNT(*) n FROM phase3_luma_agent_runs WHERE run_id = {$run}")["n"] === 11, "still exactly 11 agent rows");
check(qoyneP3_luma_get_active_run_id($conn, $p) === null, "active-run lock released on completion");

// =====================================================================
section("Resume: agents 1-5 already completed -> continues at agent 6");
// =====================================================================
reset_fake();
$p = new_project($conn);
$run = start_run($conn, $p);
$order = qoyneP3_luma_agent_order();
for ($i = 0; $i < 5; $i++) {
  $stmt = $conn->prepare("UPDATE phase3_luma_agent_runs SET status = 'completed', attempt = 1, confidence = 0.9, output_json = ?, completed_at = NOW() WHERE run_id = ? AND agent_id = ?");
  $stmt->bind_param("sis", $FIXTURES[$order[$i]], $run, $order[$i]);
  $stmt->execute();
}
$before = $conn->query("SELECT agent_id, attempt, output_json, completed_at FROM phase3_luma_agent_runs WHERE run_id = {$run} AND agent_order <= 5 ORDER BY agent_order")->fetch_all(MYSQLI_ASSOC);
qoyneP3_luma_step($conn, $run, $p);
check($CALLS === ["agent_06_api", "agent_09_ai"], "first step after resume runs agent_06_api + agent_09_ai (both ready) concurrently");
for ($i = 0; $i < 7; $i++) qoyneP3_luma_step($conn, $run, $p);
$sorted = $CALLS; sort($sorted);
check($sorted === array_slice($order, 5) && deps_respected($CALLS, array_slice($order, 0, 5)), "only agents 6-11 called, once each, dependencies respected");
$after = $conn->query("SELECT agent_id, attempt, output_json, completed_at FROM phase3_luma_agent_runs WHERE run_id = {$run} AND agent_order <= 5 ORDER BY agent_order")->fetch_all(MYSQLI_ASSOC);
check($before === $after, "agents 1-5 untouched (attempt/output/completed_at identical)");
check(run_status($conn, $run) === "completed", "run completed");
check((int)q1($conn, "SELECT COUNT(*) n FROM phase3_luma_agent_runs WHERE run_id = {$run}")["n"] === 11, "no duplicate agent rows");

// =====================================================================
section("503: retried automatically with backoff, then succeeds");
// =====================================================================
reset_fake();
$p = new_project($conn);
$run = start_run($conn, $p);
$SCRIPT = ["503", "503"];
$s = qoyneP3_luma_step($conn, $run, $p);
$a = agent($conn, $run, "agent_01_product");
check($a["status"] === "retry_wait" && (int)$a["retry_count"] === 1, "after 1st 503: agent retry_wait, retry_count 1");
check((int)$a["wait_s"] >= 4 && (int)$a["wait_s"] <= 6, "retry #1 scheduled ~5-6s out (got {$a["wait_s"]}s)");
check(run_status($conn, $run) === "running" && !$s["paused"] && !$s["done"], "run still running (not paused, not done)");
check($s["retrying_agent_id"] === "agent_01_product" && $s["retry_in_seconds"] > 0 && $s["max_auto_retries"] === 5, "status exposes retrying agent + retry_in_seconds");
$callsBefore = count($CALLS);
qoyneP3_luma_step($conn, $run, $p); qoyneP3_luma_step($conn, $run, $p);
check(count($CALLS) === $callsBefore, "polling before backoff elapses makes NO Gemini call");
elapse_backoff($conn, $run);
qoyneP3_luma_step($conn, $run, $p);
$a = agent($conn, $run, "agent_01_product");
check(count($CALLS) === 2 && (int)$a["retry_count"] === 2 && (int)$a["wait_s"] >= 9 && (int)$a["wait_s"] <= 12, "after 2nd 503: retry #2 scheduled ~10-12s (got {$a["wait_s"]}s)");
elapse_backoff($conn, $run);
qoyneP3_luma_step($conn, $run, $p);
$a = agent($conn, $run, "agent_01_product");
check($a["status"] === "completed" && (int)$a["retry_count"] === 0 && $a["next_retry_at"] === null, "3rd call succeeds: completed, retry state cleared");
check((int)$a["attempt"] === 3, "attempt counter = 3");
qoyneP3_luma_step($conn, $run, $p);
check(end($CALLS) === "agent_02_requirements", "moves on to agent 2 after the retried success");

section("503 budget exhausted -> paused_unavailable, Resume gives a fresh budget");
reset_fake();
$p = new_project($conn);
$run = start_run($conn, $p);
$SCRIPT = array_fill(0, 6, "503");
for ($i = 0; $i < 6; $i++) { if ($i > 0) elapse_backoff($conn, $run); qoyneP3_luma_step($conn, $run, $p); }
check(count($CALLS) === 6, "exactly 6 calls (1 + 5 automatic retries)");
check(run_status($conn, $run) === "paused_unavailable", "run paused_unavailable");
$st = qoyneP3_luma_get_run_status_by_id($conn, $run);
check($st["paused"] === true && $st["done"] === false, "status: paused=true, done=false");
$a = agent($conn, $run, "agent_01_product");
check($a["status"] === "retry_wait" && (int)$a["wait_s"] >= 895 && (int)$a["wait_s"] <= 900 && $st["auto_resume_in_seconds"] >= 895, "agent waits out a 15-min cooldown; status auto_resume_in_seconds={$st['auto_resume_in_seconds']}");
qoyneP3_luma_step($conn, $run, $p); qoyneP3_luma_step($conn, $run, $p);
check(count($CALLS) === 6, "paused run: polling makes NO Gemini call");
check(qoyneP3_luma_get_active_run_id($conn, $p) === $run, "active-run lock kept (same run resumes)");
check(qoyneP3_luma_resume_run($conn, $run, $p) === true, "explicit resume accepted");
$a = agent($conn, $run, "agent_01_product");
check(run_status($conn, $run) === "running" && (int)$a["retry_count"] === 0, "resumed: running, retry budget reset");
qoyneP3_luma_step($conn, $run, $p);
check(count($CALLS) === 7 && agent($conn, $run, "agent_01_product")["status"] === "completed", "resumed run calls agent 1 again and succeeds");
check(qoyneP3_luma_resume_run($conn, $run, $p) === false, "resume of a running run is a no-op (can't bypass backoff)");

// =====================================================================
section("404: stops immediately with a clear error");
// =====================================================================
reset_fake();
$p = new_project($conn);
$run = start_run($conn, $p);
$SCRIPT = ["404"];
$s = qoyneP3_luma_step($conn, $run, $p);
check(count($CALLS) === 1, "exactly 1 call, no retry");
check(run_status($conn, $run) === "failed" && $s["done"] === true, "run failed (done)");
check(strpos((string)$s["error"], "agent_01_product: GEMINI_CALL_FAILED: GEMINI_HTTP_404") === 0, "run error names agent + HTTP 404");
check(agent($conn, $run, "agent_01_product")["status"] === "failed", "agent failed");
check(q1($conn, "SELECT luma_status FROM partner_phase3_projects WHERE id = {$p}")["luma_status"] === "analysis_failed", "project luma_status analysis_failed");
qoyneP3_luma_step($conn, $run, $p);
check(count($CALLS) === 1, "further polling makes NO call");
check(qoyneP3_luma_get_active_run_id($conn, $p) === $run, "lock kept: after fixing config, Resume continues this run");

// =====================================================================
section("429 hard quota (per-day): pauses cleanly, no hammering");
// =====================================================================
reset_fake();
$p = new_project($conn);
$run = start_run($conn, $p);
$SCRIPT = ["ok", "ok", "429_day"];
for ($i = 0; $i < 3; $i++) $s = qoyneP3_luma_step($conn, $run, $p);
check(count($CALLS) === 3, "3 calls (2 ok + 1 quota)");
check(run_status($conn, $run) === "paused_due_to_quota", "run paused_due_to_quota");
check($s["paused"] === true && $s["done"] === false && $s["completed_agents"] === 2, "status: paused, 2/11 completed");
for ($i = 0; $i < 5; $i++) qoyneP3_luma_step($conn, $run, $p);
check(count($CALLS) === 3, "5 more polls -> still no extra Gemini call");
qoyneP3_luma_resume_run($conn, $run, $p);
qoyneP3_luma_step($conn, $run, $p);
check(array_slice($CALLS, -1) === ["agent_03_domain"], "after quota resume: continues at agent 3 (1-2 not re-run)");

section("429 per-minute: waits at least the server's retryDelay, then retries");
reset_fake();
$p = new_project($conn);
$run = start_run($conn, $p);
$SCRIPT = ["429_minute"];
$s = qoyneP3_luma_step($conn, $run, $p);
$a = agent($conn, $run, "agent_01_product");
check(run_status($conn, $run) === "running" && $a["status"] === "retry_wait", "run running, agent retry_wait");
check((int)$a["wait_s"] >= 39 && (int)$a["wait_s"] <= 49, "next retry >= 40s retryDelay (got {$a["wait_s"]}s)");
elapse_backoff($conn, $run);
qoyneP3_luma_step($conn, $run, $p);
check(agent($conn, $run, "agent_01_product")["status"] === "completed", "retried after the wait and succeeded");

// =====================================================================
section("Concurrency: a second worker never runs the same run");
// =====================================================================
reset_fake();
$p = new_project($conn);
$run = start_run($conn, $p);
$other = new mysqli($creds["host"], $creds["user"], $creds["pass"], $testDb, $creds["port"]);
$other->query("SELECT GET_LOCK('qoyne_luma_run_{$run}', 0)");   // simulate a worker mid-call
$s = qoyneP3_luma_step($conn, $run, $p);
check(!empty($s["busy"]) && count($CALLS) === 0, "step while another worker holds the run -> busy, no Gemini call");
check(agent($conn, $run, "agent_01_product")["status"] === "pending" && (int)agent($conn, $run, "agent_01_product")["attempt"] === 0, "no state change while busy");
$other->query("SELECT RELEASE_LOCK('qoyne_luma_run_{$run}')");
qoyneP3_luma_step($conn, $run, $p);
check(count($CALLS) === 1, "after the other worker finishes, the step proceeds");
$other->close();

section("Legacy row: a 'failed' 503 agent left by the old code is retried with a fresh budget");
reset_fake();
$p = new_project($conn);
$run = start_run($conn, $p);
$conn->query("UPDATE phase3_luma_agent_runs SET status = 'failed', attempt = 238, error = 'GEMINI_CALL_FAILED: GEMINI_HTTP_503: UNAVAILABLE' WHERE run_id = {$run} AND agent_order = 1");
qoyneP3_luma_step($conn, $run, $p);
$a = agent($conn, $run, "agent_01_product");
check(count($CALLS) === 1 && $a["status"] === "completed" && (int)$a["attempt"] === 239, "legacy failed agent retried and completed");

// ---------------------------------------------------------------------
// Concurrency + short backoff (2026-10-03)
// ---------------------------------------------------------------------
function complete_agents(mysqli $conn, int $run, array $agentIds): void {
  global $FIXTURES;
  foreach ($agentIds as $aid) {
    $stmt = $conn->prepare("UPDATE phase3_luma_agent_runs SET status = 'completed', attempt = 1, confidence = 0.9, output_json = ?, completed_at = NOW() WHERE run_id = ? AND agent_id = ?");
    $stmt->bind_param("sis", $FIXTURES[$aid], $run, $aid);
    $stmt->execute();
  }
}
$order = qoyneP3_luma_agent_order();

section("Retry schedule: short and bounded");
$sched = [5, 10, 15, 20, 30]; $okSched = true; $worst = 0;
for ($n = 1; $n <= 5; $n++) for ($i = 0; $i < 200; $i++) {
  $d = qoyneP3_luma_retry_delay_seconds($n, null);
  if ($d < $sched[$n - 1] || $d > (int)ceil($sched[$n - 1] * 1.2)) $okSched = false;
  $worst = max($worst, $d);
}
check($okSched, "retry n waits 5/10/15/20/30s (+0-20% jitter)");
check(array_sum($sched) === 80 && QOYNE_LUMA_MAX_AUTO_RETRIES === 5, "5 retries, ~80s total backoff per cycle (was ~225s)");

section("A retrying agent does not block independent agents");
reset_fake();
$p = new_project($conn); $run = start_run($conn, $p);
complete_agents($conn, $run, array_slice($order, 0, 6));          // 01..06 done
$SCRIPT_BY_AGENT = ["agent_07_ux" => ["503", "ok"]];
$s = qoyneP3_luma_step($conn, $run, $p);
check($CALLS === ["agent_07_ux", "agent_08_security", "agent_09_ai"], "07 + 08 + 09 (all ready) called in one step");
check(agent($conn, $run, "agent_07_ux")["status"] === "retry_wait" && agent($conn, $run, "agent_08_security")["status"] === "completed" && agent($conn, $run, "agent_09_ai")["status"] === "completed",
      "07 got a 503 -> retry_wait; its siblings 08/09 were persisted as completed");
check($s["retry_in_seconds"] === null && $s["retrying_agent_id"] === "agent_07_ux", "status: retry_in_seconds null because agent_10 is runnable now (client steps immediately)");
$CALLS = [];
$s = qoyneP3_luma_step($conn, $run, $p);
check($CALLS === ["agent_10_testing"] && agent($conn, $run, "agent_10_testing")["status"] === "completed", "agent_10 runs while agent_07 is still in backoff");
check($s["retry_in_seconds"] > 0, "now only agent_11 (needs 07) is left -> client told to wait {$s['retry_in_seconds']}s");
$CALLS = [];
qoyneP3_luma_step($conn, $run, $p);
check($CALLS === [], "no call before agent_07's backoff is due");
elapse_backoff($conn, $run);
qoyneP3_luma_step($conn, $run, $p); qoyneP3_luma_step($conn, $run, $p); qoyneP3_luma_step($conn, $run, $p);   // 07, 11, then compile
check($CALLS === ["agent_07_ux", "agent_11_delivery"] && run_status($conn, $run) === "completed", "07 retried, then 11, run completed");

section("Partial results survive a sibling's permanent failure; resume skips completed agents");
reset_fake();
$p = new_project($conn); $run = start_run($conn, $p);
complete_agents($conn, $run, array_slice($order, 0, 4));          // 01..04 done -> 05 + 09 ready
$SCRIPT_BY_AGENT = ["agent_05_data" => ["404"]];
qoyneP3_luma_step($conn, $run, $p);
$a9 = agent($conn, $run, "agent_09_ai");
check($CALLS === ["agent_05_data", "agent_09_ai"] && run_status($conn, $run) === "failed", "05 permanent 404 -> run failed");
check($a9["status"] === "completed" && $a9["output_json"] !== null, "09 (same batch) completed and its output persisted");
check(qoyneP3_luma_get_active_run_id($conn, $p) === $run, "active-run lock kept -> resumable");
qoyneP3_luma_resume_run($conn, $run, $p);
$CALLS = [];
for ($i = 0; $i < 8 && run_status($conn, $run) !== "completed"; $i++) qoyneP3_luma_step($conn, $run, $p);
check(!in_array("agent_09_ai", $CALLS, true) && $CALLS[0] === "agent_05_data" && run_status($conn, $run) === "completed", "resume re-ran 05 onward only, never 09; run completed");

section("Malformed reply inside a concurrent batch: sibling persisted, repair after the batch");
reset_fake();
$p = new_project($conn); $run = start_run($conn, $p);
complete_agents($conn, $run, array_slice($order, 0, 4));
$SCRIPT_BY_AGENT = ["agent_05_data" => ["bad", "ok"]];
qoyneP3_luma_step($conn, $run, $p);
check($CALLS === ["agent_05_data", "agent_09_ai", "agent_05_data"], "05 malformed -> 09 handled -> 05 repair call after the batch");
check(agent($conn, $run, "agent_05_data")["status"] === "completed" && agent($conn, $run, "agent_09_ai")["status"] === "completed", "both completed");

// ---------------------------------------------------------------------
// Automatic resume after quota / overload pauses (2026-10-03)
// ---------------------------------------------------------------------
section("Daily quota WITH Google's retryDelay: pause until then (+60s), then auto-resume -- no Resume click");
reset_fake();
$p = new_project($conn); $run = start_run($conn, $p);
$SCRIPT = ["ok", "ok", "429_day"];                                  // canned 429_day carries retryDelay 21s
for ($i = 0; $i < 3; $i++) $s = qoyneP3_luma_step($conn, $run, $p);
$a3 = agent($conn, $run, "agent_03_domain");
check(run_status($conn, $run) === "paused_due_to_quota" && $a3["status"] === "retry_wait", "paused_due_to_quota; agent_03 waits (retry_wait), not failed");
check((int)$a3["wait_s"] >= 79 && (int)$a3["wait_s"] <= 81 && $s["auto_resume_in_seconds"] >= 79 && $s["auto_resume_at"] !== null, "resume scheduled in 21s+60s = ~81s (got {$a3['wait_s']}s, status says {$s['auto_resume_in_seconds']}s)");
for ($i = 0; $i < 5; $i++) qoyneP3_luma_step($conn, $run, $p);
check(count($CALLS) === 3 && run_status($conn, $run) === "paused_due_to_quota", "5 polls before the reset time: no Gemini call, still paused");
elapse_backoff($conn, $run);
$s = qoyneP3_luma_step($conn, $run, $p);
check(run_status($conn, $run) === "running" && array_slice($CALLS, 3) === ["agent_03_domain"] && agent($conn, $run, "agent_03_domain")["status"] === "completed",
      "after the reset time: same run auto-resumed by a plain step, continues at agent_03 (01-02 not re-run)");
for ($i = 0; $i < 10 && run_status($conn, $run) !== "completed"; $i++) qoyneP3_luma_step($conn, $run, $p);
check(run_status($conn, $run) === "completed" && count($CALLS) === 12, "run completed; 11 agents + 1 quota-failed attempt = 12 calls");

section("Daily quota WITHOUT retry info: resume at next midnight US-Pacific (+60s)");
reset_fake();
$p = new_project($conn); $run = start_run($conn, $p);
$SCRIPT_BY_AGENT = ["agent_01_product" => ["429_day_noinfo"]];
qoyneP3_luma_step($conn, $run, $p);
$expect = qoyneP3_luma_quota_resume_wait_seconds(null);
$w = (int)agent($conn, $run, "agent_01_product")["wait_s"];
check(run_status($conn, $run) === "paused_due_to_quota" && abs($w - $expect) <= 3 && $w > 60 && $w <= 86400 + 60, "paused; resume in {$w}s (= seconds to PT midnight + 60: {$expect})");

section("Quota still exhausted at the reset time: re-pauses with the new time, one call per window");
reset_fake();
$p = new_project($conn); $run = start_run($conn, $p);
$SCRIPT_BY_AGENT = ["agent_01_product" => ["429_day", "429_day", "ok"]];
qoyneP3_luma_step($conn, $run, $p);
elapse_backoff($conn, $run);
qoyneP3_luma_step($conn, $run, $p);                                  // auto-resume -> still exhausted
check(count($CALLS) === 2 && run_status($conn, $run) === "paused_due_to_quota" && (int)agent($conn, $run, "agent_01_product")["wait_s"] >= 79, "exactly 1 call at the reset time, then paused again with a fresh resume time");
for ($i = 0; $i < 5; $i++) qoyneP3_luma_step($conn, $run, $p);
check(count($CALLS) === 2, "no hammering while waiting again");
elapse_backoff($conn, $run);
qoyneP3_luma_step($conn, $run, $p);
check(agent($conn, $run, "agent_01_product")["status"] === "completed" && run_status($conn, $run) === "running", "next window: quota back -> agent completes, run keeps going");

section("Legacy pause (like run 13: agent 'failed', no stored reset time) auto-resumes on the next step");
reset_fake();
$p = new_project($conn); $run = start_run($conn, $p);
complete_agents($conn, $run, ["agent_01_product", "agent_02_requirements"]);
$conn->query("UPDATE phase3_luma_agent_runs SET status = 'failed', attempt = 9, error = 'GEMINI_CALL_FAILED: GEMINI_HTTP_429: RESOURCE_EXHAUSTED' WHERE run_id = {$run} AND agent_id = 'agent_03_domain'");
$conn->query("UPDATE phase3_luma_runs SET status = 'paused_due_to_quota', error = 'agent_03_domain: Gemini quota exhausted' WHERE id = {$run}");
$before = $conn->query("SELECT agent_id, attempt, output_json, completed_at FROM phase3_luma_agent_runs WHERE run_id = {$run} AND agent_order <= 2 ORDER BY agent_order")->fetch_all(MYSQLI_ASSOC);
$st = qoyneP3_luma_get_run_status_by_id($conn, $run);
check($st["paused"] === true && $st["auto_resume_in_seconds"] === 0, "status: paused, auto_resume_in_seconds=0 (due now)");
qoyneP3_luma_step($conn, $run, $p);
check($CALLS === ["agent_03_domain"] && run_status($conn, $run) === "running" && (int)agent($conn, $run, "agent_03_domain")["attempt"] === 10, "one step: auto-resumed, agent_03 attempted once (attempt 10)");
$after = $conn->query("SELECT agent_id, attempt, output_json, completed_at FROM phase3_luma_agent_runs WHERE run_id = {$run} AND agent_order <= 2 ORDER BY agent_order")->fetch_all(MYSQLI_ASSOC);
check($before === $after, "agents 01-02 untouched");

section("Overload pause (paused_unavailable) auto-resumes after its cooldown");
reset_fake();
$p = new_project($conn); $run = start_run($conn, $p);
$SCRIPT = array_fill(0, 6, "503");
for ($i = 0; $i < 6; $i++) { if ($i > 0) elapse_backoff($conn, $run); qoyneP3_luma_step($conn, $run, $p); }
check(run_status($conn, $run) === "paused_unavailable", "paused_unavailable after 6 calls");
qoyneP3_luma_step($conn, $run, $p);
check(count($CALLS) === 6, "during the cooldown: no call");
elapse_backoff($conn, $run);
qoyneP3_luma_step($conn, $run, $p);
check(count($CALLS) === 7 && agent($conn, $run, "agent_01_product")["status"] === "completed" && run_status($conn, $run) === "running", "after the cooldown: auto-resumed with a fresh budget, agent_01 completed");

section("Permanent failure never auto-resumes");
reset_fake();
$p = new_project($conn); $run = start_run($conn, $p);
$SCRIPT = ["404"];
qoyneP3_luma_step($conn, $run, $p);
elapse_backoff($conn, $run);
for ($i = 0; $i < 3; $i++) $s = qoyneP3_luma_step($conn, $run, $p);
check(count($CALLS) === 1 && run_status($conn, $run) === "failed" && $s["done"] === true && $s["auto_resume_in_seconds"] === null, "failed stays failed (done, no auto_resume), no further calls");

echo "\n{$PASS} passed, {$FAIL} failed\n";
exit($FAIL === 0 ? 0 : 1);
