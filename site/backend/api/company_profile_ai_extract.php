<?php
// utbn-backend/api/company_profile_ai_extract.php
//
// AI-assisted structured extraction from the company's existing free-text
// profile (partners.services/departments/technologies/skills/hiring_requirements).
// Extraction only -- never computes or stores a match score. See
// lib/company_profile_ai_extraction.php's own header for the exact
// boundary this endpoint enforces.

require_once __DIR__ . "/_phase3_bootstrap.php";
require_once __DIR__ . "/../lib/company_profile_ai_extraction.php";

$company_id = require_partner_company_id();

[$status, $body] = qoyne_run_company_profile_extraction($conn, $company_id);
json_out($body, $status);
