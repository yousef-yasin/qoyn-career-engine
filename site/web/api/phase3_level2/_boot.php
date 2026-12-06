<?php
require_once __DIR__ . "/../../includes/auth.php";
header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/../../../utbn-backend/api/db.php";
if (!isset($_SESSION["user_id"])) {
  http_response_code(401);
  echo json_encode(["ok" => false, "error" => "NOT_LOGGED_IN"], JSON_UNESCAPED_UNICODE);
  exit;
}

function json_out($arr, $code = 200) {
  // Security hardening (QOYN Security Audit - Finding M6): this file
  // declares its own json_out() (required by every api/phase3_level2/*.php
  // endpoint), which shadows utbn-backend/api/db.php's own guarded
  // json_out() and its sql_error/mysql_error stripping -- PHP's
  // compile-time function hoisting binds THIS declaration first, so
  // db.php's function_exists() guard sees it already defined and never
  // runs (same shadowing shape already fixed in utbn-backend's
  // api/_phase3_bootstrap.php and api/chat/_chat_bootstrap.php). Mirror
  // that same stripping here so generate.php/submit.php's raw mysqli error
  // string in "sql_error" on failure can't leak to the client, while still
  // logging the real value server-side. "sql" is also stripped: generate.php
  // additionally puts the raw query text itself (table/column names) into
  // that key on the same failure path.
  if (is_array($arr)) {
    foreach (["sql_error", "mysql_error", "sql"] as $qoyneLeakKey) {
      if (isset($arr[$qoyneLeakKey])) {
        error_log("[phase3_level2/_boot.php json_out] {$qoyneLeakKey} suppressed from client response: " . $arr[$qoyneLeakKey]);
        unset($arr[$qoyneLeakKey]);
      }
    }
  }
  http_response_code($code);
  echo json_encode($arr, JSON_UNESCAPED_UNICODE);
  exit;
}