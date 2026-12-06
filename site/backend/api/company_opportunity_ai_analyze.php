<?php
// utbn-backend/api/company_opportunity_ai_analyze.php
//
// AI extraction/organization of an Opportunity's real-text profile.
// Never chooses or changes the Career Path (company_opportunities.path_id
// stays the sole source of truth) and never outputs a score/weight -- see
// lib/company_opportunity_ai_analysis.php's own header for the full
// boundary this endpoint enforces.

require_once __DIR__ . "/_phase3_bootstrap.php";
require_once __DIR__ . "/../lib/company_opportunity_ai_analysis.php";

$company_id = require_partner_company_id();


// Security hardening (QOYN Security Audit - Finding M2): extend CSRF verification to this state-changing endpoint.
require_once __DIR__ . "/csrf.php";
csrf_verify_request();
$raw = file_get_contents("php://input");
$input = json_decode($raw, true);
if (!is_array($input)) $input = [];
$opportunity_id = (int)($input["opportunity_id"] ?? $_POST["opportunity_id"] ?? 0);
if ($opportunity_id <= 0) {
  json_out(["ok" => false, "error" => "OPPORTUNITY_ID_REQUIRED"], 400);
}

[$status, $body] = qoyne_run_opportunity_analysis($conn, $opportunity_id, $company_id);
json_out($body, $status);
