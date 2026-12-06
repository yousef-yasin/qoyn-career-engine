<?php

require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/team_lib.php";
require_once __DIR__ . "/../../lib/phase3_grade_pipeline.php";
require_once __DIR__ . "/../../lib/service_urls.php";
if (!defined("AI_BASE")) define("AI_BASE", qoyne_ai_base_url());

require_student();
$student_id = (int)($_SESSION["user_id"] ?? 0);

// Security hardening (QOYN Security Audit - Finding M2): multipart-
// reachable state-changing endpoint with no CSRF check. Live frontend
// caller is my_capstone.php's apiPostForm() -- updated alongside this to
// send X-CSRF-Token, same existing pattern used throughout this codebase
// (e.g. account_change_password.php).
require_once __DIR__ . "/../csrf.php";
csrf_verify_request();

/*
|--------------------------------------------------------------------------
| Phase 3.4 — submission gate (blueprint §2.8, D3-adjacent but scoped to
| ai-service /phase3/submission_gate only — NOT grade_task/Rubric, which
| stay a separate, later integration). Unzips the submitted archive and
| asks ai-service's phase3_gates() (fast, filesystem-only checks — no
| semgrep/PHP-server/LLM) whether the artifact is even the right kind of
| project for this task's role. Fails OPEN on any infrastructure problem
| (ai-service down, timeout, bad response) so a gate-check hiccup can never
| block the existing, working submission flow — only an explicit,
| successful gate_failed:true response rejects a submission.
|--------------------------------------------------------------------------
*/
function phase3_run_submission_gate(string $zipAbsPath, string $role_key, string $role_name, string $task_code): ?array {
  $extractDir = $zipAbsPath . "_unzipped";

  // Security hardening (QOYN Security Audit - Finding C1): extractTo() used
  // to run with zero entry validation directly into the Apache-served
  // uploads/ tree. A merely-unreadable/corrupt archive still fails open
  // here exactly as before (an infra hiccup shouldn't block a legitimate
  // submission) -- but an archive with a genuinely unsafe entry (path
  // traversal, or a planted .htaccess) is treated as a real gate failure,
  // fed through the exact same SUBMISSION_GATE_FAILED rejection path the
  // caller already uses for a content-mismatch gate result, rather than
  // silently letting it through.
  require_once __DIR__ . "/../../lib/zip_safety.php";
  $zipResult = qoyne_safe_zip_extract($zipAbsPath, $extractDir);
  if (!$zipResult["ok"]) {
    if ($zipResult["error"] === "UNSAFE_ZIP_ENTRY") {
      return [
        "reason" => "UNSAFE_SUBMISSION_CONTENTS",
        "feedback" => "This submission's archive contains an unsafe file path and was rejected.",
      ];
    }
    return null; // can't read/extract the archive — fail open, let normal submission handling proceed
  }

  $payload = [
    "task" => ["role_key" => $role_key, "role_name" => $role_name, "task_code" => $task_code],
    "submission" => ["artifact_dir_abs" => $extractDir],
  ];
  $res = ai_post_json(AI_BASE . "/phase3/submission_gate", $payload, 30);
  if (empty($res["ok"])) {
    return null; // ai-service unreachable/erroring — fail open
  }
  $body = $res["json"] ?? null;
  if (!is_array($body) || !($body["gate_failed"] ?? false)) {
    return null; // gate passed, or gave no verdict — let submission through
  }
  return $body["gate"] ?? null; // gate rejected — non-null triggers the reject path below
}

$task_id  = (int)($_POST["task_id"] ?? 0);
$repo_url = trim((string)($_POST["repo_url"] ?? ""));
$notes    = trim((string)($_POST["notes"] ?? ""));

if ($task_id <= 0) {
  json_out(["ok" => false, "error" => "task_id required"], 400);
}

$as = $conn->prepare("
  SELECT a.project_id, a.task_id, t.task_code, t.role_key, t.role_name
  FROM phase3_task_assignments a
  JOIN phase3_tasks t ON t.id = a.task_id
  WHERE a.task_id=? AND a.student_id=?
  LIMIT 1
");
if (!$as) {
  json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}

$as->bind_param("ii", $task_id, $student_id);
$as->execute();
$assigned = $as->get_result()->fetch_assoc();
$as->close();

if (!$assigned) {
  json_out(["ok" => false, "error" => "TASK_NOT_ASSIGNED"], 403);
}

$project_id = (int)$assigned["project_id"];

$team_id = phase3_get_team_id_for_student_task($conn, $project_id, $student_id, $task_id);
if ($team_id <= 0) {
  json_out(["ok" => false, "error" => "TEAM_NOT_FOUND_FOR_STUDENT"], 400);
}

$zip_path = null;
$dest = null;


if (!isset($_FILES["zip"]) && isset($_FILES["artifact"])) {
  $_FILES["zip"] = $_FILES["artifact"];
}

if (isset($_FILES["zip"]) && $_FILES["zip"]["error"] === UPLOAD_ERR_OK) {
  $uploads = realpath(__DIR__ . "/../../") . "/uploads/phase3";
  if (!is_dir($uploads)) {
    mkdir($uploads, 0777, true);
  }

  $name = "p{$project_id}_team{$team_id}_t{$task_id}_u{$student_id}_" . time() . ".zip";
  $dest = $uploads . "/" . $name;

  if (!move_uploaded_file($_FILES["zip"]["tmp_name"], $dest)) {
    json_out(["ok" => false, "error" => "ZIP_SAVE_FAILED"], 500);
  }

  $zip_path = "uploads/phase3/" . $name;

  $gate = phase3_run_submission_gate(
    $dest,
    (string)($assigned["role_key"] ?? ""),
    (string)($assigned["role_name"] ?? ""),
    (string)($assigned["task_code"] ?? "")
  );
  if ($gate !== null) {
    json_out([
      "ok" => false,
      "error" => "SUBMISSION_GATE_FAILED",
      "message" => $gate["feedback"] ?? "This submission does not match the task's required project type.",
      "gate" => $gate
    ], 422);
  }
}


if (($zip_path === null || $zip_path === "") && $repo_url === "") {
  json_out(["ok" => false, "error" => "MISSING_REPO_OR_ZIP"], 400);
}

$zip_path_db = (string)($zip_path ?? "");

// Phase 3.8 — shared recording+cascade path (duplicate-guard, insert,
// task/assignment/project status updates, chat archival, async triggers),
// factored into team_lib.php so the GitHub PR-merge webhook
// (api/phase3/github_webhook.php) reuses exactly this instead of a second
// copy. Response shape below is unchanged from before the refactor.
$rec = phase3_record_task_submission(
  $conn,
  $project_id,
  $team_id,
  $task_id,
  $student_id,
  (string)($assigned["task_code"] ?? ""),
  (string)($assigned["role_name"] ?? ""),
  $repo_url,
  $zip_path_db,
  $notes,
  "STUDENT_UPLOAD",
  true // Stage 1: re-check this student's assignment under the project lock
);

if (!($rec["ok"] ?? false)) {
  $err = $rec["error"] ?? "SUBMISSION_RECORD_FAILED";
  $code = in_array($err, ["TASK_ALREADY_SUBMITTED", "PROJECT_BUSY", "SUBMISSION_STATE_CHANGED"], true) ? 409 : 500;
  json_out(["ok" => false, "error" => $err], $code);
}

json_out([
  "ok" => true,
  "project_id" => $project_id,
  "team_id" => $team_id,
  "task_id" => $task_id,
  "decision" => "PENDING",
  "review_mode" => "COMPANY",
  "message" => "SUBMITTED_WAITING_COMPANY_REVIEW"
]);