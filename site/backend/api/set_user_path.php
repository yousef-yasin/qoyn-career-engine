<?php
// Security hardening (QOYN Security Audit - Finding M1/M2): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
header("Content-Type: application/json; charset=utf-8");
require_once __DIR__ . "/../config/db.php";

if (!isset($_SESSION["user_id"])) {
  http_response_code(401);
  echo json_encode(["ok"=>false,"error"=>"NOT_LOGGED_IN"]);
  exit;
}

// Security hardening (QOYN Security Audit - Finding M2): extend CSRF verification to this state-changing endpoint.
require_once __DIR__ . "/csrf.php";
csrf_verify_request();

$user_id = (int)$_SESSION["user_id"];
$path_id = (int)($_POST["path_id"] ?? 0);

if ($path_id <= 0) {
  http_response_code(400);
  echo json_encode(["ok"=>false,"error"=>"MISSING_PATH_ID"]);
  exit;
}

$st = $conn->prepare("
  INSERT INTO user_selected_path (user_id, path_id, selected_at)
  VALUES (?, ?, NOW())
  ON DUPLICATE KEY UPDATE path_id=VALUES(path_id), selected_at=VALUES(selected_at)
");
$st->bind_param("ii", $user_id, $path_id);
$st->execute();
$st->close();

// Integration Phase 3 — "Learning progress changed" trigger. Same hook as
// set_selected_path.php (both endpoints write the same table). Queue-driven
// and non-blocking.
require_once __DIR__ . "/../lib/student_ai_pipeline.php";
qoyne_enqueue_student_refresh($conn, $user_id, "progress_changed");
qoyne_trigger_student_async_worker();

echo json_encode(["ok"=>true], JSON_UNESCAPED_UNICODE);