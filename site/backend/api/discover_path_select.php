<?php
// utbn-backend/api/discover_path_select.php
//
// "Discover Your Best Path" — POST { session_id, result_index }. Student's
// explicit choice of ONE of the 3 discovery results. Thin wrapper — the
// actual work lives in lib/path_discovery.php (qoyne_select_discovery_result),
// which routes internal QOYN matches into the existing Path-selection
// system and records external picks without fabricating QOYN data.
require_once __DIR__ . '/require_student.php';

// Security hardening (QOYN Security Audit - Finding M2): extend CSRF verification to this state-changing endpoint.
require_once __DIR__ . "/csrf.php";
csrf_verify_request();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/path_discovery.php';

$student_id = (int)$_SESSION["user_id"];

$in = json_decode(file_get_contents("php://input"), true) ?: [];
$session_id = (int)($in["session_id"] ?? 0);
$result_index = isset($in["result_index"]) ? (int)$in["result_index"] : -1;

if ($session_id <= 0 || $result_index < 0) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "MISSING_SELECTION"], JSON_UNESCAPED_UNICODE);
  exit;
}

[$httpStatus, $body] = qoyne_select_discovery_result($conn, $student_id, $session_id, $result_index);
http_response_code($httpStatus);
echo json_encode($body, JSON_UNESCAPED_UNICODE);
