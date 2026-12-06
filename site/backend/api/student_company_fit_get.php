<?php
// utbn-backend/api/student_company_fit_get.php
//
// "Career Fit" — real per-company skill-fit %, matching skills, and
// missing skills for the student's selected path, computed against each
// company's own real company_technical_skills. Thin wrapper — the actual
// work lives in lib/student_company_fit.php (qoyne_run_student_company_fit),
// same pattern as student_opportunities_get.php / student_path_progress_get.php.

require_once __DIR__ . "/_phase3_bootstrap.php";
require_once __DIR__ . "/../lib/student_company_fit.php";

require_student();
$student_id = (int)($_SESSION["user_id"] ?? 0);

[$status, $payload] = qoyne_run_student_company_fit($conn, $student_id);
json_out($payload, $status);
