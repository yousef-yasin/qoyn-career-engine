<?php
// utbn-backend/api/judge0_run.php
//
// Security hardening (found during the M2 CSRF sweep, not in the original
// numbered audit): this endpoint had NO authentication check at all -- any
// unauthenticated request could execute arbitrary code via Judge0. Route
// through the same session bootstrap + require_login()/csrf_verify_request()
// pattern already used by every other authenticated POST endpoint. db.php's
// own json_out() (function_exists-guarded) replaces the local one this file
// used to declare -- same behavior, plus its existing sql_error stripping.
require_once __DIR__ . "/db.php";
require_login();
require_once __DIR__ . "/csrf.php";
csrf_verify_request();

header("Content-Type: application/json; charset=utf-8");

$in = json_decode(file_get_contents("php://input"), true) ?: [];

$source_code = (string)($in["source_code"] ?? "");
$stdin       = (string)($in["stdin"] ?? "");
$language_id = (int)($in["language_id"] ?? 71); // default Python 3 (Judge0 CE غالباً 71)
$cpu_time    = (float)($in["cpu_time_limit"] ?? 2);
$mem_limit   = (int)($in["memory_limit"] ?? 128000); // KB

if (trim($source_code) === "") {
  json_out(["ok" => false, "error" => "EMPTY_CODE"], 400);
}

// Security hardening (docs/security/security-audit.md, Finding 3 - High):
// these were previously forwarded to Judge0 straight from client input with
// no upper bound, letting any authenticated user request excessive
// execution resources. Clamp to sane maximums regardless of what's sent.
$cpu_time  = min(max($cpu_time, 0.5), 5.0);       // seconds
$mem_limit = min(max($mem_limit, 16000), 256000); // KB

// Production Launch Audit fix: centralized via JUDGE0_URL (.env) instead of
// a hardcoded literal duplicated separately in student_code_submit.php --
// set JUDGE0_URL in .env if Judge0 runs on a different host than this
// backend. Never expose Judge0 itself to the public internet regardless of
// this value (see docs/security/security-overview.md).
require_once __DIR__ . "/../lib/service_urls.php";
$JUDGE0 = qoyne_judge0_base_url();

// 1) create submission (wait=true)
$payload = [
  "language_id" => $language_id,
  "source_code" => $source_code,
  "stdin" => $stdin,
  "cpu_time_limit" => $cpu_time,
  "memory_limit" => $mem_limit
];

$ch = curl_init($JUDGE0 . "/submissions?base64_encoded=false&wait=true");
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_POST => true,
  CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
  CURLOPT_POSTFIELDS => json_encode($payload),
  CURLOPT_TIMEOUT => 60,
]);

$res = curl_exec($ch);
$err = curl_error($ch);
$http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($res === false) {
  error_log("[judge0_run.php] CURL_ERROR: " . $err);
  json_out(["ok" => false, "error" => "CURL_ERROR"], 500);
}

$data = json_decode($res, true);
if (!is_array($data)) {
  error_log("[judge0_run.php] BAD_RESPONSE http=$http raw=" . substr((string)$res, 0, 500));
  json_out(["ok" => false, "error" => "BAD_RESPONSE", "http" => $http], 502);
}

if ($http < 200 || $http >= 300) {
  error_log("[judge0_run.php] JUDGE0_HTTP_ERROR http=$http details=" . json_encode($data));
  json_out(["ok" => false, "error" => "JUDGE0_HTTP_ERROR", "http" => $http], 502);
}

// ✅ رجّع أهم الأشياء
json_out([
  "ok" => true,
  "status" => $data["status"] ?? null,
  "stdout" => $data["stdout"] ?? "",
  "stderr" => $data["stderr"] ?? "",
  "compile_output" => $data["compile_output"] ?? "",
  "message" => $data["message"] ?? "",
  "time" => $data["time"] ?? null,
  "memory" => $data["memory"] ?? null,
  "token" => $data["token"] ?? null,
]);
