<?php
// utbn-backend/api/phase3/_boot.php
// Security hardening (QOYN Security Audit - Finding M1): bare session_start()
// ran before this file's own db.php require below, which would have set the
// hardened cookie params (SameSite=Lax, HttpOnly, secure-when-HTTPS) via its
// own PHP_SESSION_NONE guard -- starting the session here first made that
// guard see an already-active session and silently skip the hardening. This
// file is also directly web-reachable on its own (nothing in this codebase
// actually requires it anymore -- every api/phase3/*.php endpoint uses
// _phase3_bootstrap.php instead), so the bug was live regardless of the
// require chain. Use the same hardened session bootstrap already used
// elsewhere for exactly this shape instead.
require_once __DIR__ . "/../session_bootstrap.php";
header("Content-Type: application/json; charset=utf-8");

$try = [
  __DIR__."/../db.php",
  __DIR__."/../../api/db.php",
  __DIR__."/../config/db.php",
  __DIR__."/../includes/db.php",
  __DIR__."/../db.php"
];

$found = null;
foreach ($try as $p) { if (file_exists($p)) { $found = $p; break; } }
if (!$found) { http_response_code(500); echo json_encode(["ok"=>false,"error"=>"DB_FILE_NOT_FOUND"], JSON_UNESCAPED_UNICODE); exit; }
require_once $found;

if (!function_exists("json_out")) {
  function json_out($arr, $code=200){
    http_response_code($code);
    echo json_encode($arr, JSON_UNESCAPED_UNICODE);
    exit;
  }
}

if (!isset($_SESSION["user_id"])) json_out(["ok"=>false,"error"=>"NOT_LOGGED_IN"], 401);

require_once __DIR__ . "/../../lib/service_urls.php";
if (!defined("AI_BASE")) define("AI_BASE", qoyne_ai_base_url());