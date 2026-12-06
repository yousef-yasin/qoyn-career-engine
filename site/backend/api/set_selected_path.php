<?php
// Security hardening (QOYN Security Audit - Finding M1): session is
// started by db.php below (hardened: SameSite=Lax, HttpOnly,
// secure-when-HTTPS) -- starting it here first would make db.php's own
// PHP_SESSION_NONE guard see an already-active session and silently skip
// that hardening, same fix already applied to phase2_submit_project.php.
header("Content-Type: application/json; charset=utf-8");

$try = [__DIR__."/db.php", __DIR__."/../db.php", __DIR__."/../config/db.php", __DIR__."/../includes/db.php"];
$found = null; foreach ($try as $p) { if (file_exists($p)) { $found = $p; break; } }
if (!$found) { http_response_code(500); echo json_encode(["ok"=>false,"error"=>"DB_FILE_NOT_FOUND"]); exit; }
require_once $found;

if (!isset($_SESSION["user_id"])) { http_response_code(401); echo json_encode(["ok"=>false,"error"=>"NOT_LOGGED_IN"]); exit; }

// Security hardening (QOYN Security Audit - Finding M2): extend CSRF verification to this state-changing endpoint.
require_once __DIR__ . "/csrf.php";
csrf_verify_request();

$user_id = (int)$_SESSION["user_id"];
$in = json_decode(file_get_contents("php://input"), true) ?: [];
$path_id = (int)($in["path_id"] ?? 0);
if ($path_id <= 0) { http_response_code(400); echo json_encode(["ok"=>false,"error"=>"MISSING_PATH_ID"]); exit; }

$st = $conn->prepare("
  INSERT INTO user_selected_path (user_id, path_id)
  VALUES (?, ?)
  ON DUPLICATE KEY UPDATE path_id=VALUES(path_id), selected_at=CURRENT_TIMESTAMP()
");
$st->bind_param("ii", $user_id, $path_id);
$ok = $st->execute();

// Integration Phase 3 — "Learning progress changed" trigger. A path
// selection is unconditionally queued (it always represents a real
// change). Queue-driven and non-blocking.
if ($ok) {
  require_once __DIR__ . "/../lib/student_ai_pipeline.php";
  qoyne_enqueue_student_refresh($conn, $user_id, "progress_changed");
  qoyne_trigger_student_async_worker();
}

echo json_encode(["ok"=>$ok, "path_id"=>$path_id], JSON_UNESCAPED_UNICODE);