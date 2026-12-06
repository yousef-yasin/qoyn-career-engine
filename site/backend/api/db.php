<?php
// utbn-backend/api/db.php

mysqli_report(MYSQLI_REPORT_OFF);

// ===== Database =====
// Security hardening (QOYN Security Audit - Finding C4/M4): credentials
// now come exclusively from lib/db_credentials.php (which itself reads
// only utbn-backend/.env) -- no hardcoded root/blank fallback remains in
// this file. If .env is missing or has no DB_USER, the connection is
// refused rather than silently retrying as root with no password.
require_once __DIR__ . "/../lib/db_credentials.php";
$qoyneCreds = qoyne_load_db_credentials();

if ($qoyneCreds === null) {
  error_log("[db.php] DB credentials missing/unreadable from .env -- refusing to connect");
  http_response_code(500);
  header("Content-Type: application/json; charset=utf-8");
  echo json_encode(["error" => "DB_CONNECTION_FAILED"], JSON_UNESCAPED_UNICODE);
  exit;
}

$conn = new mysqli($qoyneCreds["host"], $qoyneCreds["user"], $qoyneCreds["pass"], $qoyneCreds["dbname"], $qoyneCreds["port"]);

if ($conn->connect_error) {
  error_log("[db.php] DB connection failed: " . $conn->connect_error);
  http_response_code(500);
  header("Content-Type: application/json; charset=utf-8");
  echo json_encode([
    "error" => "DB_CONNECTION_FAILED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$conn->set_charset("utf8mb4"); qoyne_align_php_timezone_to_db($conn);  // PHP clock = MySQL clock (lib/db_credentials.php)

// ===== Sessions (FIX: cookie path must be / so utbn-web can read it) =====
if (session_status() === PHP_SESSION_NONE) {
  ini_set("session.use_strict_mode", 1);

  $secure = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off");

  // PHP 7.3+ supports array options
  if (defined("PHP_VERSION_ID") && PHP_VERSION_ID >= 70300) {
    session_set_cookie_params([
      "lifetime" => 0,
      "path"     => "/",
      "secure"   => $secure,
      "httponly" => true,
      "samesite" => "Lax",
    ]);
  } else {
    // Legacy fallback
    session_set_cookie_params(0, "/");
  }

  session_start();
}

// ===== JSON helper =====
if (!function_exists("json_out")) {
  function json_out($data, int $code = 200) {
    // Security hardening (QOYN Security Audit - Finding M6): several
    // endpoints put the raw mysqli error string into a "sql_error" (or,
    // elsewhere in the codebase, "mysql_error") key on failure (reveals
    // query structure/column names to the client). Strip both here - the
    // one shared response helper nearly every endpoint already routes
    // through - so neither can ever reach the client, while still logging
    // the real value server-side for debugging.
    if (is_array($data)) {
      foreach (["sql_error", "mysql_error"] as $qoyneLeakKey) {
        if (isset($data[$qoyneLeakKey])) {
          error_log("[json_out] {$qoyneLeakKey} suppressed from client response: " . $data[$qoyneLeakKey]);
          unset($data[$qoyneLeakKey]);
        }
      }
    }
    http_response_code($code);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
  }
}

// ===== Auth guard =====
if (!function_exists("require_login")) {
  function require_login() {
    if (!isset($_SESSION["user_id"])) {
      json_out(["error" => "NOT_LOGGED_IN"], 401);
    }
  }
}
