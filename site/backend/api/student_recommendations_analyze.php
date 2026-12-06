<?php
// utbn-backend/api/student_recommendations_analyze.php
//
// Phase 1 — "Analyze My Profile" button target (spec §13's
// POST /api/recommendations/analyze). Thin wrapper: runs the real pipeline
// stages already built in lib/student_ai_pipeline.php, synchronously, in
// their real dependency order (Student AI Analysis -> Skill Gap Analysis
// -> Career Recommendation — the exact order student_refresh_worker.php
// already uses), so the wizard's single "Analyze My Profile" action gets
// one immediate, complete response instead of a queued job. Requires the
// profile to have been saved first (student_profile_save.php) — if no
// intake row exists yet, fails fast with a clear error rather than running
// a pipeline against an empty profile.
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

$check = $conn->prepare("SELECT student_id FROM student_profile_intake WHERE student_id = ? LIMIT 1");
$check->bind_param("i", $student_id);
$check->execute();
if (!$check->get_result()->fetch_assoc()) {
  http_response_code(409);
  echo json_encode([
    "ok" => false, "error" => "NO_PROFILE_SAVED",
    "message" => "Save your profile (student_profile_save.php) before requesting an analysis."
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

[$stage1Status, $stage1Body] = qoyne_run_student_analysis($conn, $student_id);
if ($stage1Status !== 200) {
  http_response_code($stage1Status);
  echo json_encode(["ok" => false, "stage" => "student_analysis", "details" => $stage1Body], JSON_UNESCAPED_UNICODE);
  exit;
}

[$stage2Status, $stage2Body] = qoyne_run_skill_gap_analysis($conn, $student_id);
if ($stage2Status !== 200) {
  http_response_code($stage2Status);
  echo json_encode(["ok" => false, "stage" => "skill_gap_analysis", "details" => $stage2Body], JSON_UNESCAPED_UNICODE);
  exit;
}

[$stage3Status, $stage3Body] = qoyne_run_career_recommendation($conn, $student_id);
if ($stage3Status !== 200) {
  http_response_code($stage3Status);
  echo json_encode(["ok" => false, "stage" => "career_recommendation", "details" => $stage3Body], JSON_UNESCAPED_UNICODE);
  exit;
}

// Default career path: a student with NO selected path gets the top AI
// recommendation's published learning path, so path-gated pages (Career
// Fit, path progress, ...) work right after Analyze. Never overwrites an
// existing manual/Discover choice (INSERT IGNORE on PK user_id). Same
// role_key -> published learning_paths mapping Discover uses. No
// user_selected_role write and no refresh queue (everything was just
// computed). Best-effort: a failure is logged, never fails the Analyze.
function qoyne_analyze_auto_select_top_path(mysqli $conn, int $student_id): void {
  $log = "[student_recommendations_analyze.php] auto-select path (student $student_id): ";

  $has = $conn->prepare("SELECT 1 FROM user_selected_path WHERE user_id = ? LIMIT 1");
  if (!$has) { error_log($log . "PREPARE_FAILED (existing): " . $conn->error); return; }
  $has->bind_param("i", $student_id);
  $has->execute();
  if ($has->get_result()->fetch_assoc()) return; // existing choice wins

  $top = $conn->prepare("
    SELECT cr.role_key
    FROM student_career_recommendations scr
    JOIN career_roles cr ON cr.id = scr.role_id
    WHERE scr.student_id = ?
    ORDER BY scr.rrf_score DESC, scr.role_id ASC
    LIMIT 1
  ");
  if (!$top) { error_log($log . "PREPARE_FAILED (top): " . $conn->error); return; }
  $top->bind_param("i", $student_id);
  $top->execute();
  $roleKey = $top->get_result()->fetch_assoc()["role_key"] ?? null;
  if (!$roleKey) { error_log($log . "NO_TOP_RECOMMENDATION"); return; }

  $path = $conn->prepare("SELECT id FROM learning_paths WHERE role_key = ? AND is_published = 1 ORDER BY id ASC LIMIT 1");
  if (!$path) { error_log($log . "PREPARE_FAILED (path): " . $conn->error); return; }
  $path->bind_param("s", $roleKey);
  $path->execute();
  $pathId = (int)($path->get_result()->fetch_assoc()["id"] ?? 0);
  if ($pathId <= 0) { error_log($log . "NO_PUBLISHED_PATH for role_key=$roleKey"); return; }

  $ins = $conn->prepare("INSERT IGNORE INTO user_selected_path (user_id, path_id) VALUES (?, ?)");
  if (!$ins) { error_log($log . "PREPARE_FAILED (insert): " . $conn->error); return; }
  $ins->bind_param("ii", $student_id, $pathId);
  if (!$ins->execute()) error_log($log . "INSERT_FAILED: " . $ins->error);
}
try {
  qoyne_analyze_auto_select_top_path($conn, $student_id);
} catch (Throwable $e) {
  error_log("[student_recommendations_analyze.php] auto-select path (student $student_id) failed: " . $e->getMessage());
}

echo json_encode([
  "ok" => true,
  "student_id" => $student_id,
  "student_analysis" => $stage1Body,
  "skill_gaps" => $stage2Body,
  "recommendations" => $stage3Body,
], JSON_UNESCAPED_UNICODE);
exit;
