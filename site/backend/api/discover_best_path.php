<?php
// utbn-backend/api/discover_best_path.php
//
// "Discover Your Best Path" — POST { answers: [{question_id, value|values}, ...] }.
// Thin wrapper mirroring student_career_recommend.php exactly — the actual
// work lives in lib/path_discovery.php (qoyne_run_path_discovery).
require_once __DIR__ . '/require_student.php';

// Security hardening (QOYN Security Audit - Finding M2): extend CSRF verification to this state-changing endpoint.
require_once __DIR__ . "/csrf.php";
csrf_verify_request();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/path_discovery.php';

$student_id = (int)$_SESSION["user_id"];

$in = json_decode(file_get_contents("php://input"), true) ?: [];
$answers = is_array($in["answers"] ?? null) ? $in["answers"] : [];

[$httpStatus, $body] = qoyne_run_path_discovery($conn, $student_id, $answers);
http_response_code($httpStatus);
echo json_encode($body, JSON_UNESCAPED_UNICODE);
