<?php
// utbn-backend/api/phase3/student_project_matches.php
//
// Projects visible to the current student, ranked by the canonical
// qoyne_compute_student_project_match() -- the SAME function
// company_project_matches.php calls, so a given (student, project) pair
// always agrees between the two directions (spec section 17). A project
// only appears once it has real phase3_project_skills data (i.e. has been
// Converted to QOYN) -- a project still in Draft/Analyzing is never shown,
// and zero real skill overlap is never shown as a fabricated match.
require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../../lib/skill_fit.php";

require_student();
$studentId = (int)($_SESSION["user_id"] ?? 0);

$projectStmt = $conn->query("
  SELECT p.id AS project_id, p.capstone_title, p.company_id, pt.company_name
  FROM partner_phase3_projects p
  JOIN partners pt ON pt.id = p.company_id
  WHERE p.luma_status = 'converted'
    AND EXISTS (SELECT 1 FROM phase3_project_skills ps WHERE ps.project_id = p.id)
  ORDER BY p.id DESC
");
$projectRows = $projectStmt ? $projectStmt->fetch_all(MYSQLI_ASSOC) : [];

if (!$projectRows) {
  json_out(["ok" => true, "student_id" => $studentId, "projects" => [], "message" => "No Phase 3 projects are open for matching yet."]);
}

$projects = [];
foreach ($projectRows as $p) {
  $projectId = (int)$p["project_id"];
  $fit = qoyne_compute_student_project_match($conn, $studentId, $projectId);
  if ($fit["fit_percent"] <= 0) continue;

  $projects[] = array_merge([
    "project_id" => $projectId,
    "project_title" => $p["capstone_title"],
    "company_id" => (int)$p["company_id"],
    "company_name" => $p["company_name"],
  ], $fit);
}

usort($projects, function ($a, $b) {
  if ($a["fit_percent"] !== $b["fit_percent"]) return $b["fit_percent"] <=> $a["fit_percent"];
  return strcmp((string)$a["project_title"], (string)$b["project_title"]);
});

json_out(["ok" => true, "student_id" => $studentId, "projects" => $projects]);
