<?php
/**
 * Internal worker nudges (no network, no DB).
 *
 *   php tools/tests/internal_worker_url_test.php
 *
 * Bugs: the three queue nudges were hardcoded to
 * http://127.0.0.1/utbn-backend/..., so any instance not on port 80 (a test
 * or second copy) woke the LIVE workers, and they never sent the
 * X-Internal-Token the workers require, so every nudge was rejected (403)
 * and queued jobs waited for some other trigger.
 */
if (PHP_SAPI !== "cli") exit(1);
require_once __DIR__ . "/../../lib/service_urls.php";

$PASS = 0; $FAIL = 0;
function check(string $n, bool $ok, $d = null): void { global $PASS, $FAIL; if ($ok) { $PASS++; echo "  PASS  $n\n"; } else { $FAIL++; echo "  FAIL  $n" . ($d !== null ? " -- " . json_encode($d) : "") . "\n"; } }

$cfg = qoyne_service_urls_parsed_env();
$hasOverride = trim((string)(getenv("BACKEND_INTERNAL_URL") ?: ($cfg["BACKEND_INTERNAL_URL"] ?? ""))) !== "";

echo "1. Base URL is derived from the serving instance\n";
if ($hasOverride) {
  echo "  (BACKEND_INTERNAL_URL is set in .env: derivation checks skipped)\n";
} else {
  $u = qoyne_backend_internal_base_url(["SERVER_PORT" => "8099", "SCRIPT_NAME" => "/utbn-backend/api/phase3/task_submit.php"]);
  check("test instance on :8099 -> http://127.0.0.1:8099/utbn-backend", $u === "http://127.0.0.1:8099/utbn-backend", $u);
  $u = qoyne_backend_internal_base_url(["SERVER_PORT" => "80", "SCRIPT_NAME" => "/utbn-backend/api/set_selected_path.php"]);
  check("default Apache on :80 -> http://127.0.0.1/utbn-backend (old behaviour kept)", $u === "http://127.0.0.1/utbn-backend", $u);
  $u = qoyne_backend_internal_base_url(["SERVER_PORT" => "443", "HTTPS" => "on", "SCRIPT_NAME" => "/qoyn/backend/api/x.php"]);
  check("HTTPS + different mount path", $u === "https://127.0.0.1/qoyn/backend", $u);
  check("no request context (CLI) -> '' (nudge skipped, never a guessed live URL)", qoyne_backend_internal_base_url([]) === "");
  check("script outside /api/ -> ''", qoyne_backend_internal_base_url(["SERVER_PORT" => "80", "SCRIPT_NAME" => "/index.php"]) === "");
}

echo "\n2. Every pipeline nudge goes through the helper with the token\n";
$_SERVER["SERVER_PORT"] = "8099";
$_SERVER["SCRIPT_NAME"] = "/utbn-backend/api/x.php";
$SENT = [];
$GLOBALS["QOYNE_TEST_NUDGE"] = function (string $url, string $token) use (&$SENT) { $SENT[] = [$url, $token]; };
$expectedToken = trim((string)(getenv("INTERNAL_API_TOKEN") ?: ($cfg["INTERNAL_API_TOKEN"] ?? "")));
$root = realpath(__DIR__ . "/../..");
foreach (["lib/student_ai_pipeline.php" => ["qoyne_trigger_student_async_worker", "api/student_refresh_worker.php"],
          "lib/phase3_grade_pipeline.php" => ["qoyne_trigger_phase3_grade_worker", "api/phase3_grade_worker.php"],
          "lib/company_ai_pipeline.php" => ["qoyne_trigger_async_worker", "api/company_refresh_worker.php"]] as $file => [$fn, $worker]) {
  $src = file_get_contents("$root/$file");
  check("$file has no hardcoded host URL", strpos($src, "http://127.0.0.1/utbn-backend") === false);
  // Extract just the nudge function (the libraries pull in DB bootstraps).
  if (!preg_match('/function ' . $fn . '\(\): void \{.*?\n\}/s', $src, $m)) { check("$fn found", false); continue; }
  eval(str_replace('__DIR__ . "/service_urls.php"', var_export("$root/lib/service_urls.php", true), $m[0]));
  $SENT = [];
  $fn();
  $want = $hasOverride ? null : "http://127.0.0.1:8099/utbn-backend/$worker";
  check("$fn targets the serving instance's $worker with the internal token",
    count($SENT) === 1 && ($want === null || $SENT[0][0] === $want) && $SENT[0][1] === $expectedToken && $expectedToken !== "", $SENT);
}

echo "\n3. The nudge is a complete HTTP request\n";
// Bug found in E2E: CURLOPT_POST without CURLOPT_POSTFIELDS made curl wait to
// stream a body until the 300 ms timeout, so the worker only ever received an
// incomplete request ("Unexpected EOF") and never ran.
$svc = file_get_contents("$root/lib/service_urls.php");
check("nudge sends an explicit empty body", (bool)preg_match('/CURLOPT_POSTFIELDS\s*=>\s*""/', $svc));

echo "\n{$PASS} passed, {$FAIL} failed\n";
exit($FAIL ? 1 : 0);
