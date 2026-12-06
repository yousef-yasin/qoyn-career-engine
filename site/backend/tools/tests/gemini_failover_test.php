<?php
/**
 * Gemini model failover (no network, no DB).
 *
 *   php tools/tests/gemini_failover_test.php
 *
 * Bug: the configured GEMINI_MODEL accepted connections but never answered
 * (0 bytes until timeout) while other models on the same key answered in
 * seconds, so every Analyze call failed. qoyne_gemini_ask() now fails over
 * once to GEMINI_FALLBACK_MODEL on a transport failure, remembers the hanging
 * model for QOYNE_GEMINI_UNRESPONSIVE_TTL, and is unchanged when no fallback
 * is configured or the error is an HTTP error (429/503/400...).
 */
if (PHP_SAPI !== "cli") exit(1);
$GLOBALS["QOYNE_GEMINI_TEST_ENV"] = ["GEMINI_API_KEY" => "test-key", "GEMINI_MODEL" => "gemini-hang", "GEMINI_FALLBACK_MODEL" => "gemini-ok"];
require_once __DIR__ . "/../../lib/gemini_client.php";
ini_set("error_log", PHP_OS_FAMILY === "Windows" ? "NUL" : "/dev/null");

$PASS = 0; $FAIL = 0;
function check(string $n, bool $ok, $d = null): void { global $PASS, $FAIL; if ($ok) { $PASS++; echo "  PASS  $n\n"; } else { $FAIL++; echo "  FAIL  $n" . ($d !== null ? " -- " . json_encode($d) : "") . "\n"; } }

$unresp = qoyne_gemini_unresponsive_path();
$saved = is_file($unresp) ? file_get_contents($unresp) : null;
$reset = function () use ($unresp) { @unlink($unresp); };
register_shutdown_function(function () use ($unresp, $saved) { if ($saved === null) @unlink($unresp); else file_put_contents($unresp, $saved); });

$CALLS = [];
$okBody = fn(string $t) => ["__ok" => true, "__code" => 200, "candidates" => [["content" => ["parts" => [["text" => $t]]]]]];
$hang = ["__ok" => false, "__code" => 0, "__err" => "Operation timed out after 30000 milliseconds with 0 bytes received"];

echo "1. Configured model hangs, fallback configured\n";
$reset();
$GLOBALS["QOYNE_GEMINI_TEST_HTTP"] = function (string $model) use (&$CALLS, $okBody, $hang) {
  $CALLS[] = $model;
  return $model === "models/gemini-hang" ? $hang : $okBody("pong");
};
$CALLS = [];
$r = qoyne_gemini_ask("ping");
check("call succeeds via the fallback", $r["ok"] === true && $r["text"] === "pong", $r);
check("tried configured model first, then the fallback", $CALLS === ["models/gemini-hang", "models/gemini-ok"], $CALLS);
check("result reports the model that answered", $r["model"] === "models/gemini-ok", $r["model"]);
check("hanging model is marked unresponsive", qoyne_gemini_model_unresponsive("models/gemini-hang"));
$CALLS = [];
$r = qoyne_gemini_ask("ping");
check("next call skips the hanging model (one request only)", $r["ok"] === true && $CALLS === ["models/gemini-ok"], $CALLS);
check("effective model is the fallback while marked", qoyne_gemini_effective_model("k")["model"] === "models/gemini-ok");

echo "\n2. Mark expires\n";
file_put_contents($unresp, json_encode(["models/gemini-hang" => time() - QOYNE_GEMINI_UNRESPONSIVE_TTL - 1]));
check("expired mark: configured model is used again", qoyne_gemini_effective_model("k")["model"] === "models/gemini-hang");

echo "\n3. HTTP errors do not fail over (quota / overload keep their own handling)\n";
foreach ([429 => "RESOURCE_EXHAUSTED", 503 => "UNAVAILABLE", 400 => "INVALID_ARGUMENT"] as $code => $status) {
  $reset(); $CALLS = [];
  $GLOBALS["QOYNE_GEMINI_TEST_HTTP"] = function (string $model) use (&$CALLS, $code, $status) {
    $CALLS[] = $model; return ["__ok" => false, "__code" => $code, "error" => ["code" => $code, "status" => $status, "message" => "x"]];
  };
  $r = qoyne_gemini_ask("ping");
  check("HTTP $code: single call, error surfaced, nothing marked", $CALLS === ["models/gemini-hang"] && $r["ok"] === false
    && strpos((string)$r["error"], "GEMINI_HTTP_$code") === 0 && !qoyne_gemini_model_unresponsive("models/gemini-hang"), [$CALLS, $r["error"]]);
}

echo "\n4. Both models hang -> clean failure, no loop\n";
$reset(); $CALLS = [];
$GLOBALS["QOYNE_GEMINI_TEST_HTTP"] = function (string $model) use (&$CALLS, $hang) { $CALLS[] = $model; return $hang; };
$r = qoyne_gemini_ask("ping");
check("exactly two attempts, transport error returned", count($CALLS) === 2 && $r["ok"] === false && strpos((string)$r["error"], "GEMINI_HTTP_0") === 0, [$CALLS, $r["error"]]);

echo "\n5. No fallback configured -> unchanged behaviour\n";
$reset(); $CALLS = [];
// parsed_env is cached per process; re-run in a child without the fallback key
$childFile = tempnam(sys_get_temp_dir(), "gfo") . ".php";
file_put_contents($childFile, '<?php
  $GLOBALS["QOYNE_GEMINI_TEST_ENV"] = ["GEMINI_API_KEY" => "k", "GEMINI_MODEL" => "gemini-hang", "GEMINI_FALLBACK_MODEL" => ""];
  require ' . var_export(__DIR__ . "/../../lib/gemini_client.php", true) . ';
  ini_set("error_log", PHP_OS_FAMILY === "Windows" ? "NUL" : "/dev/null");
  $n = 0; $GLOBALS["QOYNE_GEMINI_TEST_HTTP"] = function ($m) use (&$n) { $n++; return ["__ok" => false, "__code" => 0, "__err" => "timeout"]; };
  $r = qoyne_gemini_ask("ping");
  echo json_encode(["calls" => $n, "ok" => $r["ok"], "marked" => qoyne_gemini_model_unresponsive("models/gemini-hang")]);');
$o = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY) . " " . escapeshellarg($childFile)), true);
@unlink($childFile);
check("one attempt, failure returned, model not marked", is_array($o) && $o["calls"] === 1 && $o["ok"] === false && $o["marked"] === false, $o);

echo "\n{$PASS} passed, {$FAIL} failed\n";
exit($FAIL ? 1 : 0);
