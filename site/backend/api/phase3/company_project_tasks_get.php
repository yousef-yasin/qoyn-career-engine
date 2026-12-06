<?php
// utbn-backend/api/phase3/company_project_tasks_get.php
// Milestones/tasks/dependencies for an owned, converted project (spec
// section 21) -- reads the EXISTING phase3_tasks/phase3_milestones tables
// Convert-to-QOYN already populated, no separate storage.
require_once __DIR__ . "/../_phase3_bootstrap.php";

$company_id = require_partner_company_id();

$project_id = (int)($_GET["id"] ?? 0);
if ($project_id <= 0) json_out(["ok" => false, "error" => "MISSING_PROJECT_ID"], 400);

$stmt = $conn->prepare("SELECT id FROM partner_phase3_projects WHERE id = ? AND company_id = ? LIMIT 1");
$stmt->bind_param("ii", $project_id, $company_id);
$stmt->execute();
if (!$stmt->get_result()->fetch_assoc()) {
  json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);
}

$mStmt = $conn->prepare("SELECT id, milestone_key, title, sequence, estimate_label FROM phase3_milestones WHERE project_id = ? ORDER BY sequence ASC");
$mStmt->bind_param("i", $project_id);
$mStmt->execute();
$milestones = $mStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$tStmt = $conn->prepare("
  SELECT id, milestone_id, task_code, task_order, role_key, role_name, description,
         skills_json, acceptance_json, dependencies_json, deliverables_json, requirement_ids_json,
         assigned_user_id, status
  FROM phase3_tasks WHERE project_id = ? ORDER BY task_order ASC
");
$tStmt->bind_param("i", $project_id);
$tStmt->execute();
$rows = $tStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$tasks = array_map(function ($t) {
  return [
    "id" => (int)$t["id"],
    "milestone_id" => $t["milestone_id"] !== null ? (int)$t["milestone_id"] : null,
    "task_code" => $t["task_code"],
    "task_order" => (int)$t["task_order"],
    "role_key" => $t["role_key"],
    "role_name" => $t["role_name"],
    "description" => $t["description"],
    "required_skills" => json_decode((string)$t["skills_json"], true) ?: [],
    "acceptance_criteria" => json_decode((string)$t["acceptance_json"], true) ?: [],
    "dependencies" => json_decode((string)$t["dependencies_json"], true) ?: [],
    "deliverables" => json_decode((string)$t["deliverables_json"], true) ?: [],
    "requirement_ids" => json_decode((string)$t["requirement_ids_json"], true) ?: [],
    "assigned_user_id" => $t["assigned_user_id"] !== null ? (int)$t["assigned_user_id"] : null,
    "status" => $t["status"],
  ];
}, $rows);

json_out(["ok" => true, "project_id" => $project_id, "milestones" => $milestones, "tasks" => $tasks]);
