<?php
// utbn-backend/api/company_profile_update.php
//
// Deprecated: manual company profile editing has been replaced by the
// admin-uploaded PDF -> AI extraction flow (api/admin_company_profile_pdf_upload.php,
// lib/company_profile_pdf_extraction.php). company_dashboard.php no longer
// renders any edit UI that calls this endpoint (confirmed the only caller
// before this change); left in place, deprecated, rather than deleted, in
// case anything external still references it -- same convention already
// used for lib/company_ai_pipeline.php's deprecated
// qoyne_run_company_path_match()/qoyne_run_company_student_match().
require_once __DIR__ . "/session_bootstrap.php";
header('Content-Type: application/json; charset=utf-8');
http_response_code(410);
echo json_encode([
  "ok" => false,
  "error" => "DEPRECATED",
  "message" => "Manual company profile editing is deprecated. Company profiles are now populated by an admin-uploaded PDF, analyzed by AI. Contact an administrator to update your company profile."
], JSON_UNESCAPED_UNICODE);
