<?php
// utbn-backend/api/phase3/company_project_matches.php
//
// Ranked students for ONE converted project (spec section 17/18) --
// company-side direction. Uses the canonical
// qoyne_compute_student_project_match() (lib/skill_fit.php), the SAME
// function student_project_matches.php calls for the reverse direction, so
// a given (student, project) pair always produces an identical score
// regardless of which side asks. Zero real overlap is never shown as a
// fabricated match; a project with no phase3_project_skills yet (not
// converted) returns an honest empty state.
require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../../lib/skill_fit.php";

$company_id = require_partner_company_id();

$project_id = (int)($_GET["id"] ?? 0);
if ($project_id <= 0) json_out(["ok" => false, "error" => "MISSING_PROJECT_ID"], 400);

$stmt = $conn->prepare("SELECT id, capstone_title FROM partner_phase3_projects WHERE id = ? AND company_id = ? LIMIT 1");
$stmt->bind_param("ii", $project_id, $company_id);
$stmt->execute();
$project = $stmt->get_result()->fetch_assoc();
if (!$project) json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);

$skillCountStmt = $conn->prepare("SELECT COUNT(*) c FROM phase3_project_skills WHERE project_id = ?");
$skillCountStmt->bind_param("i", $project_id);
$skillCountStmt->execute();
$hasProjectSkillData = (int)($skillCountStmt->get_result()->fetch_assoc()["c"] ?? 0) > 0;

if (!$hasProjectSkillData) {
  json_out([
    "ok" => true, "project_id" => $project_id, "students" => [],
    "has_project_skill_data" => false,
    "message" => "This project has not been converted to QOYN yet, or its blueprint has no required skills.",
  ]);
}

$studentStmt = $conn->query("
  SELECT u.id AS student_id, u.full_name, usp.path_id, lp.title AS path_title
  FROM users u
  LEFT JOIN user_selected_path usp ON usp.user_id = u.id
  LEFT JOIN learning_paths lp ON lp.id = usp.path_id
  WHERE u.role = 'student'
  ORDER BY u.full_name ASC
");
$studentRows = $studentStmt ? $studentStmt->fetch_all(MYSQLI_ASSOC) : [];

$students = [];
foreach ($studentRows as $s) {
  $studentId = (int)$s["student_id"];
  $fit = qoyne_compute_student_project_match($conn, $studentId, $project_id);
  if ($fit["fit_percent"] <= 0) continue;

  $students[] = array_merge([
    "student_id" => $studentId,
    "name" => $s["full_name"],
    "path_id" => $s["path_id"] !== null ? (int)$s["path_id"] : null,
    "path_title" => $s["path_title"],
  ], $fit);
}

usort($students, function ($a, $b) {
  if ($a["fit_percent"] !== $b["fit_percent"]) return $b["fit_percent"] <=> $a["fit_percent"];
  return strcmp((string)$a["name"], (string)$b["name"]);
});

json_out([
  "ok" => true,
  "project_id" => $project_id,
  "project_title" => $project["capstone_title"],
  "students" => $students,
  "has_project_skill_data" => true,
]);
