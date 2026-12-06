<?php
// utbn-backend/api/phase3/company_project_luma_status.php
// Read-only status poll (spec section 21 GET .../luma_status.php) -- never
// advances the run itself (only company_project_luma_run.php's POST does
// that), so refreshing/reopening the page can safely re-check progress
// without accidentally re-triggering work.
require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../../lib/luma_orchestrator.php";

$company_id = require_partner_company_id();

$project_id = (int)($_GET["id"] ?? 0);
if ($project_id <= 0) json_out(["ok" => false, "error" => "MISSING_PROJECT_ID"], 400);

$stmt = $conn->prepare("SELECT id FROM partner_phase3_projects WHERE id = ? AND company_id = ? LIMIT 1");
$stmt->bind_param("ii", $project_id, $company_id);
$stmt->execute();
if (!$stmt->get_result()->fetch_assoc()) {
  json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);
}

json_out(qoyneP3_luma_get_latest_status($conn, $project_id));
