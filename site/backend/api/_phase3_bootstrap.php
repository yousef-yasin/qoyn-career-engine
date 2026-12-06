<?php
// utbn-backend/api/_phase3_bootstrap.php
// Phase 3's task-generation pipeline now makes multiple sequential real
// Ollama calls in a single request (roles-only + main architect + role-
// classification + full-relevance) -- each ai_post_json() call already has
// its own generous per-call curl timeout, but PHP's own script-wide
// max_execution_time (ini default) applies to the TOTAL wall-clock time of
// the whole request, not per call, and a real run measured the cumulative
// time exceeding the default 600s, killing the script before it ever
// reached the DB write. Removed here, once, for the whole Phase 3 API
// surface (every endpoint that includes this bootstrap) -- safe because
// every one of this file's own ai_post_json() calls already has an
// explicit curl timeout as its real upper bound, so a request can still
// never hang forever; it just isn't cut off mid-pipeline by an unrelated
// script-level ceiling anymore.
set_time_limit(0);
// Session is started by db.php below (hardened: SameSite=Lax, HttpOnly,
// secure-when-HTTPS) -- starting it here first would make db.php's own
// PHP_SESSION_NONE guard see an already-active session and silently skip
// that hardening.
header("Content-Type: application/json; charset=utf-8");

$try = [__DIR__."/db.php", __DIR__."/../config/db.php", __DIR__."/../db.php"];
$found = null;
foreach ($try as $p) { if (file_exists($p)) { $found = $p; break; } }
if (!$found) { http_response_code(500); echo json_encode(["ok"=>false,"error"=>"DB_FILE_NOT_FOUND"]); exit; }
require_once $found;

function json_out($arr, $code=200){
  // Security hardening (QOYN Security Audit - Finding M6): this file
  // declares its own json_out() (required by every api/phase3/*.php
  // endpoint), which shadows api/db.php's own guarded json_out() and its
  // sql_error/mysql_error stripping -- PHP's compile-time function
  // hoisting binds THIS declaration first, so api/db.php's
  // function_exists() guard sees it already defined and never runs. Mirror
  // that same stripping here so the many phase3 endpoints that put a raw
  // mysqli error string into "mysql_error"/"sql_error" on failure can't
  // leak it to the client, while still logging the real value server-side.
  if (is_array($arr)) {
    foreach (["mysql_error", "sql_error"] as $qoyneLeakKey) {
      if (isset($arr[$qoyneLeakKey])) {
        error_log("[_phase3_bootstrap.php json_out] {$qoyneLeakKey} suppressed from client response: " . $arr[$qoyneLeakKey]);
        unset($arr[$qoyneLeakKey]);
      }
    }
  }
  http_response_code($code);
  echo json_encode($arr, JSON_UNESCAPED_UNICODE);
  exit;
}
function require_login(){
  if (!isset($_SESSION["user_id"])) json_out(["ok"=>false,"error"=>"NOT_LOGGED_IN"], 401);
}
function require_partner(){
  require_login();
  if (($_SESSION["role"] ?? "") !== "partner") json_out(["ok"=>false,"error"=>"FORBIDDEN"], 403);
}
/**
 * Authoritative company identity (partners.id), not the raw session
 * users.id — Phase 3 Blueprint D1 (partners is authoritative). Same
 * session-email -> partners.id resolution api/require_partner.php already
 * uses for the Sprint-5 company pages; reused here, not re-derived, so
 * Phase 3.1's new Opportunity code and the Sprint-5 pages agree on what
 * "the company" means. Does not touch partner_phase3_projects.partner_user_id
 * or any existing Phase 3 endpoint that reads it.
 */
function require_partner_company_id(){
  require_partner();
  global $conn;
  $email = $_SESSION["email"] ?? "";
  if ($email === "") json_out(["ok"=>false,"error"=>"NOT_LOGGED_IN"], 401);
  $stmt = $conn->prepare("SELECT id FROM partners WHERE email = ? LIMIT 1");
  $stmt->bind_param("s", $email);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  if (!$row) json_out(["ok"=>false,"error"=>"NO_PARTNER_PROFILE","message"=>"This account has no partners company profile."], 403);
  return (int)$row["id"];
}
function require_student(){
  require_login();
  if (($_SESSION["role"] ?? "") !== "student") json_out(["ok"=>false,"error"=>"FORBIDDEN"], 403);
}

function ai_post_json($url, $payload, $timeout=300){
  $ch = curl_init($url);
  curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
  curl_setopt($ch, CURLOPT_POST, true);
  curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
  curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
  curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
  $raw = curl_exec($ch);
  $err = curl_error($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);

  if ($raw === false) { error_log("[_phase3_bootstrap.php] ai_post_json CURL_ERROR: " . $err); return ["ok"=>false,"status"=>$code,"error"=>"CURL_ERROR"]; }
  $j = json_decode($raw, true);
  if (!is_array($j)) $j = ["_raw"=>$raw];
  return ["ok"=>($code>=200 && $code<300), "status"=>$code, "json"=>$j];
}