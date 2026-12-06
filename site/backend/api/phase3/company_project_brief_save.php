<?php
// utbn-backend/api/phase3/company_project_brief_save.php
//
// Saves Luma's richer project-input fields (spec section 6: business
// objective, target users, constraints, existing systems, preferred
// technologies, deadline) onto an EXISTING project, as JSON in the new
// additive partner_phase3_projects.luma_brief_json column. Project
// title/description creation stays exactly where it already is
// (api/partner_phase3_save.php, reused unchanged) -- this endpoint only
// extends an existing project, never creates one.
require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../csrf.php";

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

// Ownership re-derived from session -- never trusted from the client.
$stmt = $conn->prepare("SELECT id FROM partner_phase3_projects WHERE id = ? AND company_id = ? LIMIT 1");
$stmt->bind_param("ii", $project_id, $company_id);
$stmt->execute();
if (!$stmt->get_result()->fetch_assoc()) {
  json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);
}

function qoyneP3_brief_field($v, int $max = 4000): string {
  return mb_substr(trim((string)($v ?? "")), 0, $max);
}

$brief = [
  "business_objective"     => qoyneP3_brief_field($body["business_objective"] ?? ""),
  "target_users"            => qoyneP3_brief_field($body["target_users"] ?? ""),
  "constraints"              => qoyneP3_brief_field($body["constraints"] ?? ""),
  "existing_systems"        => qoyneP3_brief_field($body["existing_systems"] ?? ""),
  "preferred_technologies" => qoyneP3_brief_field($body["preferred_technologies"] ?? ""),
  "deadline"                 => qoyneP3_brief_field($body["deadline"] ?? "", 40),
];
$briefJson = json_encode($brief, JSON_UNESCAPED_UNICODE);

$upd = $conn->prepare("UPDATE partner_phase3_projects SET luma_brief_json = ? WHERE id = ? AND company_id = ?");
$upd->bind_param("sii", $briefJson, $project_id, $company_id);
$upd->execute();

json_out(["ok" => true, "project_id" => $project_id, "brief" => $brief]);
