<?php
// utbn-backend/api/phase3/company_project_blueprint_get.php
// Returns the canonical (latest) Blueprint for an owned project.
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

$bpStmt = $conn->prepare("SELECT id, version, blueprint_json, compiled_markdown, created_at FROM phase3_luma_blueprints WHERE project_id = ? ORDER BY version DESC LIMIT 1");
$bpStmt->bind_param("i", $project_id);
$bpStmt->execute();
$bp = $bpStmt->get_result()->fetch_assoc();

if (!$bp) {
  json_out(["ok" => true, "has_blueprint" => false]);
}

$blueprint = json_decode((string)$bp["blueprint_json"], true);

json_out([
  "ok" => true,
  "has_blueprint" => true,
  "blueprint_id" => (int)$bp["id"],
  "version" => (int)$bp["version"],
  "created_at" => $bp["created_at"],
  "blueprint" => $blueprint,
  "compiled_markdown" => $bp["compiled_markdown"],
]);
