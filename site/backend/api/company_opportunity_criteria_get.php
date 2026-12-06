<?php
// utbn-backend/api/company_opportunity_criteria_get.php

require_once __DIR__ . "/_phase3_bootstrap.php";
require_once __DIR__ . "/../lib/company_opportunity_intake.php";

$company_id = require_partner_company_id();

$opportunity_id = (int)($_GET["opportunity_id"] ?? 0);
if ($opportunity_id <= 0) {
  json_out(["ok" => false, "error" => "OPPORTUNITY_ID_REQUIRED"], 400);
}
if (!qoyne_verify_opportunity_ownership($conn, $opportunity_id, $company_id)) {
  json_out(["ok" => false, "error" => "OPPORTUNITY_NOT_FOUND"], 404);
}

json_out(["ok" => true, "opportunity_id" => $opportunity_id, "criteria" => qoyne_get_opportunity_criteria($conn, $opportunity_id)]);
