<?php
// utbn-backend/api/company_opportunity_criteria_save.php
//
// Company-authored evaluation/acceptance criteria for one Opportunity --
// the authoritative source api/phase3/architect.php's acceptance_json
// generation now reads from, when present. Never AI-generated here.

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

$criteria = is_array($input["criteria"] ?? null) ? $input["criteria"] : [];
$result = qoyne_save_opportunity_criteria($conn, $opportunity_id, $company_id, $criteria);
if (!($result["ok"] ?? false)) {
  $code = $result["error"] === "OPPORTUNITY_NOT_FOUND" ? 404 : 500;
  json_out(["ok" => false, "error" => $result["error"], "detail" => $result["detail"] ?? null], $code);
}

json_out(["ok" => true, "opportunity_id" => $opportunity_id, "criteria" => qoyne_get_opportunity_criteria($conn, $opportunity_id)]);
