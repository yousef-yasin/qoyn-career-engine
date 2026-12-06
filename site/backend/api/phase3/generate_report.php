<?php
// utbn-backend/api/phase3/generate_report.php
//
// Phase 3.4 — thin wrapper around lib/phase3_report_pipeline.php's
// qoyne_run_phase3_final_report(), deduped with finalize.php. This
// endpoint is the "no publish" variant ($publish=false — status
// unchanged); its response is aliased to the "report" key that
// utbn-web/company_analytics.php already reads, so that frontend needs no
// change.

require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../../lib/service_urls.php";
if (!defined("AI_BASE")) define("AI_BASE", qoyne_ai_base_url());
require_once __DIR__ . "/../../lib/phase3_report_pipeline.php";

require_partner();
$company_id = require_partner_company_id(); // Phase 3.3 (D1, APPROVED)

// Security hardening (QOYN Security Audit - Finding M2): form-reachable
// state-changing endpoint with no CSRF check. Live frontend caller is
// company_analytics.php's postForm() -- updated alongside this to send
// X-CSRF-Token, same existing pattern used throughout this codebase (e.g.
// account_change_password.php).
require_once __DIR__ . "/../csrf.php";
csrf_verify_request();

// دعم JSON body
$raw = file_get_contents("php://input");
if ($raw) {
  $j = json_decode($raw, true);
  if (is_array($j)) {
    foreach ($j as $k => $v) {
      if (!isset($_POST[$k])) $_POST[$k] = $v;
    }
  }
}

$project_id = (int)($_POST["project_id"] ?? $_GET["project_id"] ?? 0);
if ($project_id <= 0) {
  json_out(["ok"=>false,"error"=>"project_id required"], 400);
}

[$status, $body] = qoyne_run_phase3_final_report($conn, $project_id, $company_id, false);

if (!($body["ok"] ?? false)) {
  json_out($body, $status);
}

json_out([
  "ok"=>true,
  "project_id"=>$body["project_id"],
  "report"=>$body["report"]
]);
