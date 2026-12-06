<?php
// utbn-backend/api/student_career_recommend.php
//
// Sprint 6 Phase 4 — Student Career Recommendation.
// Flow: load latest student_ai_analysis + student_skill_gaps (both
// prerequisites, 409 if either is missing) -> one batched Gemini call
// evaluates the student against all 4 career_roles -> upsert into
// student_career_recommendations.
//
// Thin wrapper mirroring company_student_match.php exactly — the actual
// work lives in lib/student_ai_pipeline.php (qoyne_run_career_recommendation).
// Same auth convention as the other student_*.php endpoints in this Sprint.
// Security hardening (QOYN Security Audit - Finding M1): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/student_ai_pipeline.php';

header('Content-Type: application/json; charset=utf-8');

$student_id = isset($_SESSION["user_id"]) ? (int)$_SESSION["user_id"] : 0;
if ($student_id <= 0) {
  http_response_code(401);
  echo json_encode(["ok" => false, "error" => "NOT_LOGGED_IN"], JSON_UNESCAPED_UNICODE);
  exit;
}

[$httpStatus, $body] = qoyne_run_career_recommendation($conn, $student_id);
http_response_code($httpStatus);
echo json_encode($body, JSON_UNESCAPED_UNICODE);
exit;
