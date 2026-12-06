<?php
// utbn-backend/api/company_career_path_match.php
//
// Deterministic Company -> QOYN Career Path matching (replaces the
// deprecated, Gemini-invented qoyne_run_company_path_match(), D9). No AI
// call in this request at all -- pure arithmetic over
// company_technical_skills vs role_skills. See
// lib/company_path_matching.php's own header for the full design.
//
// Does NOT touch company_path_offers -- that stays exactly as it is
// today, admin-managed only (D8). This endpoint's output is an
// informational signal for whoever manages offers to consult, not an
// automatic trigger.

require_once __DIR__ . "/_phase3_bootstrap.php";
require_once __DIR__ . "/../lib/company_path_matching.php";

$company_id = require_partner_company_id();

[$status, $body] = qoyne_run_company_career_path_matches($conn, $company_id);
json_out($body, $status);
