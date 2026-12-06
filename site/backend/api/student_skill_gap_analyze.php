<?php
// utbn-backend/api/student_skill_gap_analyze.php
//
// Sprint 6 Phase 4 — Student Skill Gap Analysis.
// Flow: for each of the 4 career_roles, compute coverage_score and the
// missing-skill list deterministically from role_skills vs user_skills,
// then one batched Gemini call narrates all 4 gaps -> upsert into
// student_skill_gaps.
//
// Thin wrapper mirroring company_path_match.php exactly — the actual work
// lives in lib/student_ai_pipeline.php (qoyne_run_skill_gap_analysis).
// Same auth convention as student_ai_analyze.php (session user_id only, no
// role check — matches the real portfolio_get.php precedent).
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

[$httpStatus, $body] = qoyne_run_skill_gap_analysis($conn, $student_id);
http_response_code($httpStatus);
echo json_encode($body, JSON_UNESCAPED_UNICODE);
exit;
