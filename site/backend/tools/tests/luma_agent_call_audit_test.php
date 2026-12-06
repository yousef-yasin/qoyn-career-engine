<?php
/**
 * M2 integration test: a Gemini agent call made by the REAL Luma step
 * (qoyneP3_luma_step -> step_locked -> ask_many callback ->
 * qoyneP3_luma_log_agent_call) writes the expected 'agent_call' row to
 * phase3_luma_audit_log, with token counts and latency.
 *
 *   php tools/tests/luma_agent_call_audit_test.php
 *
 * Needs one fully completed 11-agent run in the real DB as read-only fixtures
 * (as luma_retry_test.php does).
 *
 * Safety (same pattern as tools/tests/luma_retry_test.php):
 *   - Never calls Gemini: the QOYNE_LUMA_TEST_GEMINI_ASK seam is a fake. Its
 *     results are built by running raw Gemini response bodies (with
 *     usageMetadata) through the real qoyne_gemini_result_from_response().
 *   - Throwaway DB (LUMA_TEST_DB, default utbn_db_luma_migration_test), refused
 *     if it exists, structure-only copies, synthetic rows, dropped on exit.
 *   - The real DB is only read: fixtures (SELECT) and CHECKSUM TABLE
 *     before/after to prove it is unchanged.
 */
if (PHP_SAPI !== "cli") exit(1);
require_once __DIR__ . "/../../lib/db_credentials.php";
require_once __DIR__ . "/../../lib/luma_orchestrator.php";
mysqli_report(MYSQLI_REPORT_OFF);
ini_set("error_log", PHP_OS_FAMILY === "Windows" ? "NUL" : "/dev/null");   // expected 503 log line

$creds = qoyne_load_db_credentials();
if ($creds === null) { fwrite(STDERR, "DB credentials missing\n"); exit(2); }
$realDb = $creds["dbname"];
$testDb = getenv("LUMA_TEST_DB") ?: "utbn_db_luma_migration_test";
if ($testDb === $realDb) { fwrite(STDERR, "Refusing: test DB equals real DB\n"); exit(2); }
$admin = new mysqli($creds["host"], $creds["user"], $creds["pass"], $realDb, $creds["port"]);
$admin->set_charset("utf8mb4");
if ($admin->query("SHOW DATABASES LIKE '" . $admin->real_escape_string($testDb) . "'")->num_rows) { fwrite(STDERR, "Refusing: database {$testDb} already exists\n"); exit(2); }

function live_checksums(mysqli $c): array {
  $out = [];
  foreach (array_column($c->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME")->fetch_all(), 0) as $t)
    $out[$t] = $c->query("CHECKSUM TABLE `{$t}` EXTENDED")->fetch_assoc()["Checksum"];
  return $out;
}
$liveBefore = live_checksums($admin);

// Fixtures (read-only): one real completed 11-agent run, as luma_retry_test.php does.
$FIXTURES = [];
$fx = $admin->query("SELECT a.agent_id, a.output_json FROM phase3_luma_agent_runs a
  JOIN (SELECT run_id FROM phase3_luma_agent_runs GROUP BY run_id HAVING SUM(status='completed') = 11 ORDER BY run_id LIMIT 1) r ON r.run_id = a.run_id
  ORDER BY a.agent_order");
while ($row = $fx->fetch_assoc()) $FIXTURES[$row["agent_id"]] = $row["output_json"];
if (count($FIXTURES) !== 11) { fwrite(STDERR, "Need one fully completed run as fixtures\n"); exit(2); }

$TABLES = ["phase3_luma_runs", "phase3_luma_agent_runs", "phase3_luma_active_run", "phase3_luma_blueprints",
  "phase3_luma_sources", "phase3_luma_audit_log", "partner_phase3_projects", "partners", "company_roles",
  "phase3_tasks", "user_skills", "skills"];
if (!$admin->query("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4")) { fwrite(STDERR, "CREATE DATABASE failed: {$admin->error}\n"); exit(2); }
register_shutdown_function(function () use ($admin, $testDb) {
  $admin->query("DROP DATABASE IF EXISTS `{$testDb}`");
  $gone = !$admin->query("SHOW DATABASES LIKE '" . $admin->real_escape_string($testDb) . "'")->num_rows;
  echo "\n(dropped throwaway database {$testDb}: " . ($gone ? "confirmed gone" : "STILL PRESENT") . ")\n";
});
foreach ($TABLES as $t) if (!$admin->query("CREATE TABLE `{$testDb}`.`{$t}` LIKE `{$realDb}`.`{$t}`")) { fwrite(STDERR, "CREATE TABLE {$t} failed: {$admin->error}\n"); exit(2); }
$conn = new mysqli($creds["host"], $creds["user"], $creds["pass"], $testDb, $creds["port"]);
$conn->set_charset("utf8mb4");
if ($conn->query("SELECT DATABASE()")->fetch_row()[0] !== $testDb) { fwrite(STDERR, "Wrong DB\n"); exit(2); }

$PASS = 0; $FAIL = 0;
function check(string $name, bool $ok, $detail = null): void {
  global $PASS, $FAIL;
  if ($ok) { $PASS++; echo "  PASS  {$name}\n"; } else { $FAIL++; echo "  FAIL  {$name}" . ($detail !== null ? " -- " . json_encode($detail, JSON_UNESCAPED_UNICODE) : "") . "\n"; }
}

// ---------------------------------------------------------------- fake Gemini
const FAKE_SLEEP_MS = 40;
$USAGE = ["promptTokenCount" => 1234, "candidatesTokenCount" => 567, "thoughtsTokenCount" => 89, "totalTokenCount" => 1890];
$SCRIPT = [];     // agent_id => queue of "ok" | "bad" | "503"
$PROMPTS = [];    // every prompt the fake received, in order: [agent_id, prompt]
$GLOBALS["QOYNE_LUMA_TEST_GEMINI_ASK"] = function (string $prompt) {
  global $SCRIPT, $PROMPTS, $FIXTURES, $USAGE;
  usleep(FAKE_SLEEP_MS * 1000);
  $agentId = preg_match('/Your agent id: "([a-z0-9_]+)"/', $prompt, $m) ? $m[1] : "repair";
  $PROMPTS[] = [$agentId, $prompt];
  $key = $agentId;
  if ($agentId === "repair") { foreach ($SCRIPT as $a => $q) if ($q) { $key = $a; break; } }
  $next = !empty($SCRIPT[$key]) ? array_shift($SCRIPT[$key]) : "ok";
  if ($next === "503") {
    $raw = ["__ok" => false, "__code" => 503, "error" => ["code" => 503, "status" => "UNAVAILABLE", "message" => "high demand"]];
    return qoyne_gemini_result_from_response($raw, "models/test");
  }
  $text = $next === "bad" ? "this is not JSON" : ($FIXTURES[$agentId] ?? $FIXTURES[$key]);
  $raw = ["__ok" => true, "candidates" => [["content" => ["parts" => [["text" => $text]]]]], "usageMetadata" => $USAGE];
  return qoyne_gemini_result_from_response($raw, "models/test");   // the real M2 parser adds the token fields
};

function agent_call_rows(mysqli $conn, int $projectId): array {
  $rows = [];
  $r = $conn->query("SELECT * FROM phase3_luma_audit_log WHERE project_id = {$projectId} AND action = 'agent_call' ORDER BY id");
  while ($x = $r->fetch_assoc()) { $x["meta"] = json_decode($x["metadata_json"], true); $rows[] = $x; }
  return $rows;
}

$conn->query("INSERT INTO partners (id, company_name) VALUES (1, 'Test Co')") || $conn->query("INSERT INTO partners (id) VALUES (1)");
$brief = json_encode(["business_objective" => "M2 audit test"]);
$st = $conn->prepare("INSERT INTO partner_phase3_projects (company_id, capstone_title, capstone_description, luma_brief_json) VALUES (1, 'M2 test', 'agent_call audit test', ?)");
$st->bind_param("s", $brief); $st->execute();
$P = (int)$conn->insert_id;
$start = qoyneP3_luma_start_or_get_run($conn, $P, 999);
if (!$start["ok"]) { fwrite(STDERR, "start run failed\n"); exit(2); }
$RUN = (int)$start["run_id"];

// ================================================================ 1. successful call
echo "1. Successful agent call -> one agent_call row\n";
$PROMPTS = [];
qoyneP3_luma_step($conn, $RUN, $P);
$rows = agent_call_rows($conn, $P);
check("exactly one Gemini call was made in the first step (agent_01)", count($PROMPTS) === 1 && $PROMPTS[0][0] === "agent_01_product", array_column($PROMPTS, 0));
check("exactly one agent_call row written", count($rows) === 1, count($rows));
$row = $rows[0] ?? []; $m = $row["meta"] ?? []; $prompt = $PROMPTS[0][1] ?? "";
check("row columns: project_id / actor_user_id=0 / actor_role=system / action=agent_call",
  (int)($row["project_id"] ?? -1) === $P && (int)($row["actor_user_id"] ?? -1) === 0 && ($row["actor_role"] ?? "") === "system" && ($row["action"] ?? "") === "agent_call", $row);
check("metadata identifies run / agent / call kind / ok", ($m["run_id"] ?? null) === $RUN && ($m["agent_id"] ?? null) === "agent_01_product" && ($m["call"] ?? null) === "call" && ($m["ok"] ?? null) === true, $m);
check("model recorded", ($m["model"] ?? null) === "models/test", $m["model"] ?? null);
check("prompt_tokens = 1234", ($m["prompt_tokens"] ?? null) === 1234, $m["prompt_tokens"] ?? null);
check("output_tokens = 567", ($m["output_tokens"] ?? null) === 567, $m["output_tokens"] ?? null);
check("thoughts_tokens = 89", ($m["thoughts_tokens"] ?? null) === 89, $m["thoughts_tokens"] ?? null);
check("total_tokens = 1890", ($m["total_tokens"] ?? null) === 1890, $m["total_tokens"] ?? null);
check("latency_ms is an integer >= the fake's " . FAKE_SLEEP_MS . " ms and < 10 s", is_int($m["latency_ms"] ?? null) && $m["latency_ms"] >= FAKE_SLEEP_MS && $m["latency_ms"] < 10000, $m["latency_ms"] ?? null);
check("prompt_chars = mb_strlen(actual prompt)", ($m["prompt_chars"] ?? null) === mb_strlen($prompt), [$m["prompt_chars"] ?? null, mb_strlen($prompt)]);
check("prompt_sha256 = first 16 hex of sha256(actual prompt)", ($m["prompt_sha256"] ?? null) === substr(hash("sha256", $prompt), 0, 16), $m["prompt_sha256"] ?? null);
check("http_code null on success", array_key_exists("http_code", $m) && $m["http_code"] === null, $m["http_code"] ?? "missing");
check("no prompt text or output stored in the row", strpos((string)($row["metadata_json"] ?? ""), mb_substr($prompt, 0, 40)) === false && !isset($m["text"]) && !isset($m["prompt"]));
check("exact metadata key set", ($k = array_keys($m)) && sort($k) && $k === ["agent_id","call","http_code","latency_ms","model","ok","output_tokens","prompt_chars","prompt_sha256","prompt_tokens","run_id","thoughts_tokens","total_tokens"], array_keys($m));
$a1 = $conn->query("SELECT status FROM phase3_luma_agent_runs WHERE run_id = {$RUN} AND agent_id = 'agent_01_product'")->fetch_assoc();
check("logging did not change the run: agent_01 completed", ($a1["status"] ?? null) === "completed", $a1);

// ================================================================ 2. malformed -> repair
echo "\n2. Malformed output -> 'call' row + 'repair' row\n";
$SCRIPT = ["agent_02_requirements" => ["bad", "ok"]];
$PROMPTS = [];
$before = count(agent_call_rows($conn, $P));
qoyneP3_luma_step($conn, $RUN, $P);
$new = array_slice(agent_call_rows($conn, $P), $before);
check("two Gemini calls (call + repair) for agent_02", count($PROMPTS) === 2, array_column($PROMPTS, 0));
check("two new agent_call rows: call then repair", array_map(fn($r) => $r["meta"]["call"], $new) === ["call", "repair"], array_map(fn($r) => $r["meta"]["call"] ?? null, $new));
check("both rows carry agent_02 and token counts", count($new) === 2 && $new[0]["meta"]["agent_id"] === "agent_02_requirements" && $new[1]["meta"]["agent_id"] === "agent_02_requirements" && $new[1]["meta"]["total_tokens"] === 1890 && is_int($new[1]["meta"]["latency_ms"]));
check("repair row hashes the repair prompt, not the original", count($new) === 2 && count($PROMPTS) === 2 && $new[1]["meta"]["prompt_sha256"] === substr(hash("sha256", $PROMPTS[1][1]), 0, 16) && $new[1]["meta"]["prompt_sha256"] !== $new[0]["meta"]["prompt_sha256"]);

// ================================================================ 3. failure (503)
echo "\n3. Failed call (503) -> row with ok=false, http_code, null tokens\n";
$next = $conn->query("SELECT agent_id FROM phase3_luma_agent_runs WHERE run_id = {$RUN} AND status <> 'completed' ORDER BY agent_order LIMIT 1")->fetch_assoc()["agent_id"];
$SCRIPT = [$next => ["503"]];
$PROMPTS = [];
$before = count(agent_call_rows($conn, $P));
qoyneP3_luma_step($conn, $RUN, $P);
$new = array_slice(agent_call_rows($conn, $P), $before);
$f = $new[0]["meta"] ?? [];
check("one row for the failed call of {$next}", count($new) === 1 && ($f["agent_id"] ?? null) === $next, array_map(fn($r) => $r["meta"], $new));
check("ok=false, http_code=503", ($f["ok"] ?? null) === false && ($f["http_code"] ?? null) === 503, $f);
check("token fields null (Gemini reported none)", array_key_exists("total_tokens", $f) && $f["total_tokens"] === null && $f["prompt_tokens"] === null, $f);
check("error text not stored in the audit row", strpos((string)($new[0]["metadata_json"] ?? ""), "high demand") === false);
$a = $conn->query("SELECT status FROM phase3_luma_agent_runs WHERE run_id = {$RUN} AND agent_id = '{$next}'")->fetch_assoc();
check("retry policy unchanged by logging: agent is retry_wait", ($a["status"] ?? null) === "retry_wait", $a);

// ================================================================ totals + live DB
echo "\nTotals\n";
$all = agent_call_rows($conn, $P);
check("agent_call rows == Gemini calls made (" . count($all) . ")", count($all) === 4);
check("the throwaway DB is the one written", (int)$conn->query("SELECT COUNT(*) FROM `{$testDb}`.phase3_luma_audit_log WHERE action='agent_call'")->fetch_row()[0] === 4);

echo "\nLive database\n";
$liveAfter = live_checksums($admin);
check("every table of {$realDb} has an identical checksum after the run (" . count($liveAfter) . " tables)", $liveBefore === $liveAfter);

echo "\n{$PASS} passed, {$FAIL} failed\n";
exit($FAIL ? 1 : 0);
