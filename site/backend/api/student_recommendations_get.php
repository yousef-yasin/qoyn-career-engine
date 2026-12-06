<?php
// utbn-backend/api/student_recommendations_get.php
//
// Phase 1 — results-page payload (spec §13's GET /api/recommendations/latest,
// broadened to include the skill-gap/source data the results page needs in
// one call, mirroring company_results_get.php's own "assemble everything
// the results page shows" role for Sprint 5 Phase 6). Read-only. Every
// field here is either a stored row or a value already computed by
// lib/student_ai_pipeline.php at analysis time — nothing is computed fresh
// in this endpoint.
// Security hardening (QOYN Security Audit - Finding M1): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/student_profile_intake.php';

header('Content-Type: application/json; charset=utf-8');

$student_id = isset($_SESSION["user_id"]) ? (int)$_SESSION["user_id"] : 0;
if ($student_id <= 0) {
  http_response_code(401);
  echo json_encode(["ok" => false, "error" => "NOT_LOGGED_IN"], JSON_UNESCAPED_UNICODE);
  exit;
}

// ---- Profile summary (major, status, interests, strongest evidenced skills) ----
$profile = qoyne_get_student_profile_intake($conn, $student_id);

// ---- Latest Student AI Analysis ----
$analysisStmt = $conn->prepare("SELECT analysis_json, ai_model, created_at FROM student_ai_analysis WHERE student_id = ? ORDER BY created_at DESC LIMIT 1");
$analysisStmt->bind_param("i", $student_id);
$analysisStmt->execute();
$analysisRow = $analysisStmt->get_result()->fetch_assoc();
$analysis = null;
if ($analysisRow) {
  $decoded = json_decode((string)$analysisRow["analysis_json"], true);
  $analysis = is_array($decoded) ? array_merge($decoded, [
    "ai_model" => $analysisRow["ai_model"],
    "created_at" => $analysisRow["created_at"],
  ]) : null;
}

// ---- Career recommendations, ranked by the already-computed rrf_score ----
$recStmt = $conn->prepare("
  SELECT scr.role_id, cr.role_key, cr.role_name, scr.interest_rank, scr.skill_rank,
         scr.evidence_rank, scr.learning_rank, scr.education_fit_label, scr.rrf_score,
         scr.fit_label, scr.algorithm_version, scr.match_score, scr.reason, scr.ai_model,
         scr.updated_at,
         -- this role's published learning path (same mapping Analyze's
         -- auto-select and Discover use) so the page can select it via
         -- set_selected_path.php; NULL if the role has none
         (SELECT lp.id FROM learning_paths lp
          WHERE lp.role_key = cr.role_key AND lp.is_published = 1
          ORDER BY lp.id ASC LIMIT 1) AS path_id
  FROM student_career_recommendations scr
  JOIN career_roles cr ON cr.id = scr.role_id
  WHERE scr.student_id = ?
  ORDER BY scr.rrf_score DESC
");
$recStmt->bind_param("i", $student_id);
$recStmt->execute();
$recommendations = $recStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ---- Skill gaps for all 4 roles (full missing-skill lists, real + deterministic) ----
$gapStmt = $conn->prepare("
  SELECT sg.role_id, cr.role_key, cr.role_name, sg.coverage_score, sg.missing_skills_json,
         sg.ai_summary, sg.updated_at
  FROM student_skill_gaps sg
  JOIN career_roles cr ON cr.id = sg.role_id
  WHERE sg.student_id = ?
");
$gapStmt->bind_param("i", $student_id);
$gapStmt->execute();
$gapRows = $gapStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$gapsByRole = [];
foreach ($gapRows as $g) {
  $missing = json_decode((string)$g["missing_skills_json"], true);
  $gapsByRole[(int)$g["role_id"]] = [
    "role_id" => (int)$g["role_id"],
    "role_key" => $g["role_key"],
    "role_name" => $g["role_name"],
    "coverage_score" => $g["coverage_score"] !== null ? (float)$g["coverage_score"] : null,
    "missing_skills" => is_array($missing) ? $missing : [],
    "ai_summary" => $g["ai_summary"],
    "updated_at" => $g["updated_at"],
  ];
}

// ---- Sources actually used (real, versioned, local — never invented) ----
$sourcesRes = $conn->query("SELECT source_key, source_name, source_version, source_date, reference_url, notes FROM source_registry ORDER BY source_key");
$sources = $sourcesRes ? $sourcesRes->fetch_all(MYSQLI_ASSOC) : [];

// ---- Next step: the single highest-weight missing skill for the top-ranked role — deterministic, not invented ----
$nextStep = null;
if ($recommendations) {
  $topRoleId = (int)$recommendations[0]["role_id"];
  $topGap = $gapsByRole[$topRoleId] ?? null;
  if ($topGap && !empty($topGap["missing_skills"])) {
    $topMissing = $topGap["missing_skills"][0]; // already ordered by weight DESC when stored
    $nextStep = [
      "role_id" => $topRoleId,
      "role_name" => $topGap["role_name"],
      "focus_skill" => $topMissing["skill_name"] ?? null,
      "reason" => "Highest-weight skill not yet evidenced in your profile for this role, from role_skills (source: ESCO).",
    ];
  }
}

// ---- Evidence-quality label (spec §10: "not a fake probability of
// employment") — a deterministic label from real counts of what evidence
// classes are actually present, per the spec's own evidence hierarchy
// (§5): High = project/experience evidence present, Medium = only
// self-reported skills, Low = neither. ----
$hasHighEvidence = !empty($profile["projects"]) || !empty($profile["experiences"]);
$hasMediumEvidence = !empty($profile["skills"]);
if ($hasHighEvidence) {
  $evidenceQuality = "Strong — includes declared projects and/or work experience, not just self-reported skills.";
} elseif ($hasMediumEvidence) {
  $evidenceQuality = "Limited — based on self-reported current skills only; add projects or experience for stronger evidence.";
} else {
  $evidenceQuality = "Minimal — profile has little evidence beyond interests; add skills, projects, or experience.";
}

// ---- Student's current career path (user_selected_path) — read-only ----
$selStmt = $conn->prepare("
  SELECT usp.path_id, lp.role_key, lp.title
  FROM user_selected_path usp
  LEFT JOIN learning_paths lp ON lp.id = usp.path_id
  WHERE usp.user_id = ?
  LIMIT 1
");
$selStmt->bind_param("i", $student_id);
$selStmt->execute();
$selRow = $selStmt->get_result()->fetch_assoc();
$selectedPath = $selRow ? ["path_id" => (int)$selRow["path_id"], "role_key" => $selRow["role_key"], "title" => $selRow["title"]] : null;

echo json_encode([
  "ok" => true,
  "student_id" => $student_id,
  "selected_path" => $selectedPath,
  "profile" => $profile,
  "student_analysis" => $analysis,
  "recommendations" => array_values($recommendations),
  "skill_gaps" => array_values($gapsByRole),
  "sources" => $sources,
  "next_step" => $nextStep,
  "evidence_quality" => $evidenceQuality,
], JSON_UNESCAPED_UNICODE);
exit;
