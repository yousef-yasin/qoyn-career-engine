<?php
// utbn-backend/api/phase3/company_project_luma_run.php
//
// Start-or-continue a Luma orchestration run (spec sections 14/25). Each
// POST call processes ONE step (every agent that is ready right now, run
// concurrently -- see qoyneP3_luma_step) and returns immediately, so
// the frontend gets real, incremental per-agent progress by calling this
// endpoint repeatedly (no background job queue needed). The very first
// call for a project creates the run; every call while a run is already
// active just advances that SAME run -- a genuine concurrent duplicate
// request is blocked atomically by phase3_luma_active_run's PRIMARY KEY,
// satisfying "duplicate run -> return the existing active run" without a
// second implementation elsewhere.
require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../csrf.php";
require_once __DIR__ . "/../../lib/luma_orchestrator.php";

$company_id = require_partner_company_id();
csrf_verify_request();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}

$raw = file_get_contents("php://input");
$body = json_decode((string)$raw, true);
if (!is_array($body)) $body = $_POST;

$project_id = (int)($body["project_id"] ?? 0);
if ($project_id <= 0) json_out(["ok" => false, "error" => "MISSING_PROJECT_ID"], 400);

$stmt = $conn->prepare("SELECT id, capstone_title, capstone_description FROM partner_phase3_projects WHERE id = ? AND company_id = ? LIMIT 1");
$stmt->bind_param("ii", $project_id, $company_id);
$stmt->execute();
$project = $stmt->get_result()->fetch_assoc();
if (!$project) {
  json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);
}
if (trim((string)$project["capstone_title"]) === "" || trim((string)$project["capstone_description"]) === "") {
  json_out(["ok" => false, "error" => "PROJECT_BRIEF_REQUIRED"], 422);
}

$userId = (int)($_SESSION["user_id"] ?? 0);

$startResult = qoyneP3_luma_start_or_get_run($conn, $project_id, $userId);
if (!$startResult["ok"]) {
  json_out(["ok" => false, "error" => $startResult["error"] ?? "RUN_START_FAILED"], 500);
}

if ($startResult["created"]) {
  $meta = json_encode(["run_id" => $startResult["run_id"]], JSON_UNESCAPED_UNICODE);
  $audit = $conn->prepare("INSERT INTO phase3_luma_audit_log (project_id, actor_user_id, actor_role, action, metadata_json) VALUES (?, ?, 'partner', 'luma_run_start', ?)");
  $audit->bind_param("iis", $project_id, $userId, $meta);
  $audit->execute();
}

// Explicit Resume (body {"resume": true}) of a run paused for quota /
// exhausted retries or stopped by a permanent error. Plain polling never
// resumes, so a paused run can't silently start calling Gemini again.
if (!$startResult["created"] && !empty($body["resume"])
    && qoyneP3_luma_resume_run($conn, (int)$startResult["run_id"], $project_id)) {
  $meta = json_encode(["run_id" => $startResult["run_id"]], JSON_UNESCAPED_UNICODE);
  $audit = $conn->prepare("INSERT INTO phase3_luma_audit_log (project_id, actor_user_id, actor_role, action, metadata_json) VALUES (?, ?, 'partner', 'luma_run_resume', ?)");
  $audit->bind_param("iis", $project_id, $userId, $meta);
  $audit->execute();
}

$status = qoyneP3_luma_step($conn, (int)$startResult["run_id"], $project_id);
json_out($status);
