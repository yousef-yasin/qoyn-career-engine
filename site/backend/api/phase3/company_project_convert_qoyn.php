<?php
// utbn-backend/api/phase3/company_project_convert_qoyn.php
// Idempotent Convert-to-QOYN (spec section 16). See lib/luma_convert.php
// for the full idempotency/reuse discipline.
require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../csrf.php";
require_once __DIR__ . "/../../lib/luma_convert.php";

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

$stmt = $conn->prepare("SELECT id FROM partner_phase3_projects WHERE id = ? AND company_id = ? LIMIT 1");
$stmt->bind_param("ii", $project_id, $company_id);
$stmt->execute();
if (!$stmt->get_result()->fetch_assoc()) {
  json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);
}

$userId = (int)($_SESSION["user_id"] ?? 0);
[$status, $body2] = qoyneP3_luma_convert_to_qoyn($conn, $project_id, $userId);

if ($status === 200) {
  $meta = json_encode($body2, JSON_UNESCAPED_UNICODE);
  $audit = $conn->prepare("INSERT INTO phase3_luma_audit_log (project_id, actor_user_id, actor_role, action, metadata_json) VALUES (?, ?, 'partner', 'convert_to_qoyn', ?)");
  $audit->bind_param("iis", $project_id, $userId, $meta);
  $audit->execute();
}

json_out($body2, $status);
