<?php
// utbn-backend/api/company_profile_save.php
//
// First missing link in the product flow -- gives a company (partners.id,
// D1) a structured way to define what it actually does: services,
// departments, roles, technologies, technical skills, soft skills, hiring
// requirements. Bulk replace-all per category, same convention
// api/student_profile_save.php already uses for the student side.

require_once __DIR__ . "/_phase3_bootstrap.php";
require_once __DIR__ . "/../lib/company_profile_intake.php";

$company_id = require_partner_company_id();


// Security hardening (QOYN Security Audit - Finding M2): extend CSRF verification to this state-changing endpoint.
require_once __DIR__ . "/csrf.php";
csrf_verify_request();
$raw = file_get_contents("php://input");
$input = json_decode($raw, true);
if (!is_array($input)) $input = [];

$result = qoyne_save_company_profile($conn, $company_id, $input);
if (!($result["ok"] ?? false)) {
  json_out(["ok" => false, "error" => $result["error"] ?? "SAVE_FAILED", "detail" => $result["detail"] ?? null], 500);
}

json_out(["ok" => true, "company_id" => $company_id, "profile" => qoyne_get_company_profile($conn, $company_id)]);
