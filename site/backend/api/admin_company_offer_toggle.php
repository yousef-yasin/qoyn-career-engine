<?php
// Security hardening (QOYN Security Audit - Finding M1/M2): session is
// started by db.php below (hardened: SameSite=Lax, HttpOnly,
// secure-when-HTTPS) -- starting it here first would make db.php's own
// PHP_SESSION_NONE guard see an already-active session and silently skip
// that hardening, same fix already applied to phase2_submit_project.php.
header("Content-Type: application/json; charset=utf-8");

$try = [__DIR__."/db.php", __DIR__."/../db.php", __DIR__."/../config/db.php", __DIR__."/../includes/db.php"];
$found=null; foreach($try as $p){ if(file_exists($p)){ $found=$p; break; } }
if(!$found){ http_response_code(500); echo json_encode(["ok"=>false,"error"=>"DB_FILE_NOT_FOUND"],JSON_UNESCAPED_UNICODE); exit; }
require_once $found;

if (!isset($_SESSION["user_id"])) { http_response_code(401); echo json_encode(["ok"=>false,"error"=>"NOT_LOGGED_IN"]); exit; }
if (($_SESSION["role"] ?? "") !== "admin") { http_response_code(403); echo json_encode(["ok"=>false,"error"=>"FORBIDDEN"]); exit; }

// Security hardening (QOYN Security Audit - Finding M2): extend CSRF verification to this state-changing endpoint.
require_once __DIR__ . "/csrf.php";
csrf_verify_request();
if ($_SERVER["REQUEST_METHOD"] !== "POST") { http_response_code(405); echo json_encode(["ok"=>false,"error"=>"METHOD_NOT_ALLOWED"]); exit; }

$company_id = (int)($_POST["company_id"] ?? 0);
$path_id    = (int)($_POST["path_id"] ?? 0);
$is_active  = (int)($_POST["is_active"] ?? 0);

if($company_id<=0 || $path_id<=0){ http_response_code(400); echo json_encode(["ok"=>false,"error"=>"MISSING_PARAMS"]); exit; }
$is_active = ($is_active===1) ? 1 : 0;

$sql = "
INSERT INTO company_path_offers (company_id, path_id, is_active)
VALUES (?, ?, ?)
ON DUPLICATE KEY UPDATE is_active=VALUES(is_active)
";
$st = $conn->prepare($sql);
$st->bind_param("iii", $company_id, $path_id, $is_active);
$ok = $st->execute();

if(!$ok){
  error_log("[admin_company_offer_toggle.php] DB_ERROR: " . $conn->error);
  http_response_code(500);
  echo json_encode(["ok"=>false,"error"=>"DB_ERROR"], JSON_UNESCAPED_UNICODE);
  exit;
}

echo json_encode(["ok"=>true], JSON_UNESCAPED_UNICODE);