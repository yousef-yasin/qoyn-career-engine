<?php
// utbn-backend/api/phase3/company_project_get.php
// Single "hydrate the workspace" read for company_phase3.php -- project
// header, Luma brief fields, uploaded sources, latest run summary,
// blueprint availability, and conversion status. Read-only, ownership
// re-derived from session (never a client-supplied company_id).
require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../../lib/luma_orchestrator.php";

$company_id = require_partner_company_id();

$project_id = (int)($_GET["id"] ?? 0);
if ($project_id <= 0) json_out(["ok" => false, "error" => "MISSING_PROJECT_ID"], 400);

$stmt = $conn->prepare("
  SELECT id, capstone_title, capstone_description, luma_brief_json, luma_status, status, created_at
  FROM partner_phase3_projects WHERE id = ? AND company_id = ? LIMIT 1
");
$stmt->bind_param("ii", $project_id, $company_id);
$stmt->execute();
$project = $stmt->get_result()->fetch_assoc();
if (!$project) json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);

$brief = json_decode((string)($project["luma_brief_json"] ?? ""), true);
if (!is_array($brief)) $brief = [];

$srcStmt = $conn->prepare("SELECT id, original_name, mime, size, extraction_status, extraction_error, created_at FROM phase3_luma_sources WHERE project_id = ? ORDER BY id DESC");
$srcStmt->bind_param("i", $project_id);
$srcStmt->execute();
$sources = $srcStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$runStatus = qoyneP3_luma_get_latest_status($conn, $project_id);

$bpStmt = $conn->prepare("SELECT version, created_at FROM phase3_luma_blueprints WHERE project_id = ? ORDER BY version DESC LIMIT 1");
$bpStmt->bind_param("i", $project_id);
$bpStmt->execute();
$bpRow = $bpStmt->get_result()->fetch_assoc();

$convStmt = $conn->prepare("SELECT blueprint_version, milestones_created, tasks_created, skills_created, created_at FROM phase3_luma_conversions WHERE project_id = ? ORDER BY id DESC LIMIT 1");
$convStmt->bind_param("i", $project_id);
$convStmt->execute();
$convRow = $convStmt->get_result()->fetch_assoc();

json_out([
  "ok" => true,
  "project" => [
    "id" => (int)$project["id"],
    "title" => $project["capstone_title"],
    "brief" => $project["capstone_description"],
    "luma_status" => $project["luma_status"],
    "legacy_status" => $project["status"],
    "created_at" => $project["created_at"],
  ],
  "luma_brief" => $brief,
  "sources" => $sources,
  "run" => $runStatus,
  "blueprint" => $bpRow ? ["version" => (int)$bpRow["version"], "created_at" => $bpRow["created_at"]] : null,
  "conversion" => $convRow ?: null,
]);
