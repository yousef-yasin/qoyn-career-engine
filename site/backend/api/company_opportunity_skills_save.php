<?php
// utbn-backend/api/company_opportunity_skills_save.php
//
// Opportunity-level structured required skills (separate from company-wide
// company_technical_skills). Ownership-checked: a company may only modify
// skills for its own Opportunity.

require_once __DIR__ . "/_phase3_bootstrap.php";
require_once __DIR__ . "/../lib/company_opportunity_intake.php";

$company_id = require_partner_company_id();

// Security hardening (QOYN Security Audit - Finding M2): form-reachable
// state-changing endpoint with no CSRF check. Live frontend caller is
// company_phase3.php's postJson() -- updated alongside this to send
// X-CSRF-Token, same existing pattern used throughout this codebase (e.g.
// account_change_password.php).
require_once __DIR__ . "/csrf.php";
csrf_verify_request();

$raw = file_get_contents("php://input");
$input = json_decode($raw, true);
if (!is_array($input)) $input = [];

$opportunity_id = (int)($input["opportunity_id"] ?? $_POST["opportunity_id"] ?? 0);
if ($opportunity_id <= 0) {
  json_out(["ok" => false, "error" => "OPPORTUNITY_ID_REQUIRED"], 400);
}

$skills = is_array($input["skills"] ?? null) ? $input["skills"] : [];
$result = qoyne_save_opportunity_skills($conn, $opportunity_id, $company_id, $skills);
if (!($result["ok"] ?? false)) {
  $code = $result["error"] === "OPPORTUNITY_NOT_FOUND" ? 404 : 500;
  json_out(["ok" => false, "error" => $result["error"], "detail" => $result["detail"] ?? null], $code);
}

json_out(["ok" => true, "opportunity_id" => $opportunity_id, "skills" => qoyne_get_opportunity_skills($conn, $opportunity_id)]);
