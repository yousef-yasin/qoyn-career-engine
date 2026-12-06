<?php
// utbn-backend/api/student_path_progress_get.php
//
// "My Path Progress" — real per-company completion % for the student's
// selected career path. Thin wrapper — the actual work lives in
// lib/student_path_progress.php (qoyne_run_student_path_progress), same
// pattern as student_opportunities_get.php / discover_best_path.php.

require_once __DIR__ . "/_phase3_bootstrap.php";
require_once __DIR__ . "/../lib/student_path_progress.php";

require_student();
$student_id = (int)($_SESSION["user_id"] ?? 0);

[$status, $payload] = qoyne_run_student_path_progress($conn, $student_id);
json_out($payload, $status);
