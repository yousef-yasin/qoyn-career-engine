<?php
// Security hardening (QOYN Security Audit - Finding M1/M2): session is
// started by api/db.php below (the first, existing candidate in $try --
// hardened: SameSite=Lax, HttpOnly, secure-when-HTTPS) -- starting it
// here first would make db.php's own PHP_SESSION_NONE guard see an
// already-active session and silently skip that hardening, same fix
// already applied to phase2_submit_project.php.
header("Content-Type: application/json; charset=utf-8");

$try = [__DIR__."/../db.php", __DIR__."/../../config/db.php", __DIR__."/../../db.php"];
$found = null;
foreach ($try as $p) {
  if (file_exists($p)) { $found = $p; break; }
}
if (!$found) {
  http_response_code(500);
  echo json_encode(["ok"=>false,"error"=>"DB_FILE_NOT_FOUND"]);
  exit;
}
require_once $found;

function chat_json($arr, $code=200){
  // Security hardening (QOYN Security Audit - Finding M6): this file
  // declares its own chat_json() (required by every api/chat/*.php
  // endpoint), which shadows api/db.php's json_out() and its
  // sql_error/mysql_error stripping -- same shadowing shape already fixed
  // in api/_phase3_bootstrap.php. Mirror that same stripping here so the
  // chat endpoints that put a raw mysqli error string into "mysql_error"
  // on failure can't leak it to the client, while still logging the real
  // value server-side.
  if (is_array($arr)) {
    foreach (["mysql_error", "sql_error"] as $qoyneLeakKey) {
      if (isset($arr[$qoyneLeakKey])) {
        error_log("[_chat_bootstrap.php chat_json] {$qoyneLeakKey} suppressed from client response: " . $arr[$qoyneLeakKey]);
        unset($arr[$qoyneLeakKey]);
      }
    }
  }
  http_response_code($code);
  echo json_encode($arr, JSON_UNESCAPED_UNICODE);
  exit;
}

function require_chat_login(){
  if (!isset($_SESSION["user_id"])) {
    chat_json(["ok"=>false,"error"=>"NOT_LOGGED_IN"], 401);
  }
}

function current_role(){
  $r = strtolower(trim((string)($_SESSION["role"] ?? "")));
  if ($r === "partner") return "company";
  if ($r === "company") return "company";
  return "student";
}

function require_company(){
  require_chat_login();
  if (current_role() !== "company") {
    chat_json(["ok"=>false,"error"=>"FORBIDDEN"], 403);
  }
}

function require_student(){
  require_chat_login();
  if (current_role() !== "student") {
    chat_json(["ok"=>false,"error"=>"FORBIDDEN"], 403);
  }
}