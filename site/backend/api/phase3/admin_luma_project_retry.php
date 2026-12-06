<?php
// utbn-backend/api/phase3/admin_luma_project_retry.php
// Admin-only retry for a failed Luma run (spec section 21
// admin_project_retry.php) -- reuses the exact same orchestrator step
// function the company-facing endpoint uses, just without the
// company-ownership gate (admin authorization instead).
require_once __DIR__ . "/../db.php";
require_once __DIR__ . "/../require_admin.php";
require_once __DIR__ . "/../csrf.php";
require_once __DIR__ . "/../../lib/luma_orchestrator.php";

header("Content-Type: application/json; charset=utf-8");
csrf_verify_request();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}

$raw = file_get_contents("php://input");
$body = json_decode((string)$raw, true);
if (!is_array($body)) $body = $_POST;

$project_id = (int)($body["project_id"] ?? 0);
if ($project_id <= 0) json_out(["ok" => false, "error" => "MISSING_PROJECT_ID"], 400);

$stmt = $conn->prepare("SELECT id FROM partner_phase3_projects WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $project_id);
$stmt->execute();
if (!$stmt->get_result()->fetch_assoc()) {
  json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);
}

$adminUserId = (int)($_SESSION["user_id"] ?? 0);
$startResult = qoyneP3_luma_start_or_get_run($conn, $project_id, $adminUserId);
if (!$startResult["ok"]) {
  json_out(["ok" => false, "error" => $startResult["error"] ?? "RUN_START_FAILED"], 500);
}

$meta = json_encode(["run_id" => $startResult["run_id"], "admin_triggered" => true], JSON_UNESCAPED_UNICODE);
$audit = $conn->prepare("INSERT INTO phase3_luma_audit_log (project_id, actor_user_id, actor_role, action, metadata_json) VALUES (?, ?, 'admin', 'luma_admin_retry', ?)");
$audit->bind_param("iis", $project_id, $adminUserId, $meta);
$audit->execute();

// An admin retry is an explicit resume of a paused/failed active run.
qoyneP3_luma_resume_run($conn, (int)$startResult["run_id"], $project_id);

$status = qoyneP3_luma_step($conn, (int)$startResult["run_id"], $project_id);
json_out($status);
