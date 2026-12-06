<?php
// utbn-backend/api/company_profile_get.php
//
// Read-back of a company's structured profile (both company_provided and
// ai_extracted rows) -- verification/UI visibility for the new
// Company Intelligence input layer.

require_once __DIR__ . "/_phase3_bootstrap.php";
require_once __DIR__ . "/../lib/company_profile_intake.php";

$company_id = require_partner_company_id();

json_out(["ok" => true, "company_id" => $company_id, "profile" => qoyne_get_company_profile($conn, $company_id)]);
