<?php
// utbn-backend/api/company_student_profile_get.php
//
// Integration Phase 1 — Company Student Profile.
// Read-only aggregation for a single student, viewed from a company that
// has a real company_student_matches row with that student. No new tables,
// no new AI calls, no new analysis — every field here is read from a table
// Sprint 1-4 (Portfolio), Sprint 5 (Company AI Matching), or Sprint 6
// (Student AI Engine) already writes.
//
// Authorization model: a company may view a student's full profile if and
// only if a company_student_matches row exists for (company_id, student_id).
// This is deliberately NOT gated by student_profiles/user_settings'
// is_portfolio_public flag (the flag api/portfolio_public_view.php enforces)
// — that flag controls anonymous public link sharing, a different concern
// than an internal recruiting view for a company QOYN's own AI already
// matched this student to. company_student_matches itself is reused both
// as the data source (match_score/reason) and as the access-control gate,
// so no new table is needed for either purpose.
//
// Profile/stats/projects/certificates queries mirror the exact same real
// tables and rules as api/portfolio_get.php / api/portfolio_public_view.php
// (same precedent those two files already set relative to each other) —
// re-implemented here rather than by editing those two live, owner/public
// facing endpoints, so this new read-only feature carries zero risk to
// existing Portfolio behavior. Skills/progress reuse
// lib/student_progress.php directly (no re-implementation at all).
// Security hardening (QOYN Security Audit - Finding M1): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/student_progress.php';
require_once __DIR__ . '/../lib/company_recruitment.php'; // Integration Phase 2
require_once __DIR__ . '/../lib/skill_fit.php'; // live Career Fit — same relationship/formula as company_results_get.php

header('Content-Type: application/json; charset=utf-8');

function fail($code, $error, $extra = []) {
  http_response_code($code);
  echo json_encode(array_merge(["ok" => false, "error" => $error], $extra), JSON_UNESCAPED_UNICODE);
  exit;
}

if (!isset($_SESSION["user_id"])) {
  fail(401, "NOT_LOGGED_IN");
}
if (isset($_SESSION["role"]) && $_SESSION["role"] !== "partner") {
  fail(403, "FORBIDDEN");
}

$student_id = isset($_GET["student_id"]) ? (int)$_GET["student_id"] : 0;
if ($student_id <= 0) {
  fail(400, "INVALID_STUDENT_ID");
}

$email = (string)($_SESSION["email"] ?? "");

// Same email-match lookup as every other company_*.php endpoint.
$stmt = $conn->prepare("SELECT id FROM partners WHERE email = ? LIMIT 1");
if (!$stmt) { error_log("[company_student_profile_get.php] PREPARE_FAILED (stmt): " . $conn->error); fail(500, "PREPARE_FAILED"); }
$stmt->bind_param("s", $email);
$stmt->execute();
$partner = $stmt->get_result()->fetch_assoc();
if (!$partner) {
  fail(404, "COMPANY_NOT_FOUND");
}
$company_id = (int)$partner["id"];

// ---------------------------------------------------------------------------
// Authorization + Company Match data, in one read. Live relationship — the
// same one Career Fit uses (company_results_get.php / lib/company_student_fit.php):
// this student's selected path must be one of this company's own active
// company_path_offers. company_student_matches (Sprint 5, deprecated
// generator) is never read here — a company must not lose access to a
// student's profile just because that old, dead pipeline never ran for
// this pair.
// ---------------------------------------------------------------------------
$matchStmt = $conn->prepare("
  SELECT lp.id AS path_id, lp.title AS path_title, lp.role_key AS path_role_key
  FROM user_selected_path usp
  JOIN learning_paths lp ON lp.id = usp.path_id
  JOIN company_path_offers cpo ON cpo.path_id = usp.path_id AND cpo.company_id = ? AND cpo.is_active = 1
  WHERE usp.user_id = ?
  LIMIT 1
");
if (!$matchStmt) { error_log("[company_student_profile_get.php] PREPARE_FAILED (matchStmt): " . $conn->error); fail(500, "PREPARE_FAILED"); }
$matchStmt->bind_param("ii", $company_id, $student_id);
$matchStmt->execute();
$matchRow = $matchStmt->get_result()->fetch_assoc();
if (!$matchRow) {
  fail(403, "NOT_MATCHED", ["message" => "This student has not been matched with your company."]);
}

$fit = qoyne_compute_company_student_skill_fit($conn, $company_id, $student_id);
$companyMatch = [
  "path_id"      => (int)$matchRow["path_id"],
  "path_title"   => $matchRow["path_title"],
  "fit_percent"  => $fit["fit_percent"],
  "has_company_skills_data" => $fit["has_company_skills_data"],
  "matching_skills" => $fit["matching_skills"],
  "missing_skills"  => $fit["missing_skills"],
];

// ---------------------------------------------------------------------------
// Basic profile — same shape/source as portfolio_get.php, minus anything
// owner-only (is_portfolio_public/portfolio_display_prefs are not relevant
// to this read-only company view).
// ---------------------------------------------------------------------------
$profStmt = $conn->prepare("
  SELECT u.full_name, u.major_text, sp.avatar_path, sp.bio, sp.country,
         sp.graduation_year, sp.linkedin_url, sp.github_username
  FROM users u
  LEFT JOIN student_profiles sp ON sp.user_id = u.id
  WHERE u.id = ?
  LIMIT 1
");
if (!$profStmt) { error_log("[company_student_profile_get.php] PREPARE_FAILED (profStmt): " . $conn->error); fail(500, "PREPARE_FAILED"); }
$profStmt->bind_param("i", $student_id);
$profStmt->execute();
$profRow = $profStmt->get_result()->fetch_assoc();
if (!$profRow) {
  fail(404, "STUDENT_NOT_FOUND");
}

$profile = [
  "name"             => $profRow["full_name"],
  "major"            => $profRow["major_text"],
  "avatar_path"      => $profRow["avatar_path"],
  "bio"              => $profRow["bio"],
  "country"          => $profRow["country"],
  "graduation_year"  => $profRow["graduation_year"] !== null ? (int)$profRow["graduation_year"] : null,
  "linkedin_url"     => $profRow["linkedin_url"],
  "github_username"  => $profRow["github_username"]
];

// ---------------------------------------------------------------------------
// Stats strip — identical computation to portfolio_get.php (real rows only).
// ---------------------------------------------------------------------------
$stmtProjects = $conn->prepare("
  SELECT
    (SELECT COUNT(DISTINCT project_id) FROM phase2_submissions
       WHERE user_id = ? AND COALESCE(final_decision, decision) = 'PASS') AS phase2_count,
    (SELECT COUNT(DISTINCT task_id) FROM phase3_task_submissions
       WHERE student_id = ? AND decision = 'PASS') AS phase3_task_count,
    (SELECT COUNT(DISTINCT project_id) FROM phase3_submissions
       WHERE student_id = ? AND ai_decision = 'PASS') AS phase3_project_count
");
$projectsCompleted = 0;
if ($stmtProjects) {
  $stmtProjects->bind_param("iii", $student_id, $student_id, $student_id);
  if ($stmtProjects->execute()) {
    $pr = $stmtProjects->get_result()->fetch_assoc();
    $projectsCompleted = (int)($pr["phase2_count"] ?? 0)
                        + (int)($pr["phase3_task_count"] ?? 0)
                        + (int)($pr["phase3_project_count"] ?? 0);
  }
}

$stmtCerts = $conn->prepare("SELECT COUNT(*) AS c FROM certificates WHERE user_id = ?");
$certificatesCount = 0;
if ($stmtCerts) {
  $stmtCerts->bind_param("i", $student_id);
  if ($stmtCerts->execute()) {
    $certificatesCount = (int)($stmtCerts->get_result()->fetch_assoc()["c"] ?? 0);
  }
}

$stmtSkills = $conn->prepare("
  SELECT COUNT(*) AS c
  FROM portfolio_verifications pv
  JOIN user_skills us ON us.id = pv.claim_ref_id AND pv.claim_ref_type = 'skill'
  WHERE us.user_id = ?
");
$verifiedSkillsCount = 0;
if ($stmtSkills) {
  $stmtSkills->bind_param("i", $student_id);
  if ($stmtSkills->execute()) {
    $verifiedSkillsCount = (int)($stmtSkills->get_result()->fetch_assoc()["c"] ?? 0);
  }
}

$stmtScore = $conn->prepare("
  SELECT AVG(score_value) AS avg_score, COUNT(*) AS n
  FROM (
    SELECT COALESCE(final_score, score) AS score_value
    FROM phase2_submissions
    WHERE user_id = ? AND COALESCE(final_score, score) IS NOT NULL

    UNION ALL

    SELECT score AS score_value
    FROM phase3_task_submissions
    WHERE student_id = ? AND score IS NOT NULL

    UNION ALL

    SELECT jss.final_score AS score_value
    FROM job_simulation_scores jss
    JOIN job_simulations js ON js.id = jss.simulation_id
    WHERE js.user_id = ? AND jss.final_score IS NOT NULL
  ) AS combined_scores
");
$aiAverageScore = 0;
$aiScoreSampleSize = 0;
if ($stmtScore) {
  $stmtScore->bind_param("iii", $student_id, $student_id, $student_id);
  if ($stmtScore->execute()) {
    $sr = $stmtScore->get_result()->fetch_assoc();
    $aiScoreSampleSize = (int)($sr["n"] ?? 0);
    $aiAverageScore = $sr["avg_score"] !== null ? round((float)$sr["avg_score"], 1) : 0;
  }
}

$stmtCoins = $conn->prepare("SELECT COALESCE(coins, 0) AS c FROM users WHERE id = ?");
$coinsBalance = 0;
if ($stmtCoins) {
  $stmtCoins->bind_param("i", $student_id);
  if ($stmtCoins->execute()) {
    $coinsBalance = (int)($stmtCoins->get_result()->fetch_assoc()["c"] ?? 0);
  }
}

// ---------------------------------------------------------------------------
// Projects — same 4 sources, same de-dupe rules, as portfolio_get.php.
// ---------------------------------------------------------------------------
function statusFromDecision($decision) {
  if ($decision === 'PASS') return ['status' => 'Completed', 'status_class' => 'done'];
  if ($decision === 'FAIL') return ['status' => 'Failed', 'status_class' => 'failed'];
  if ($decision === null || $decision === '') return ['status' => null, 'status_class' => null];
  return ['status' => 'In Review', 'status_class' => 'progress'];
}

$projects = [];

$stmtP2 = $conn->prepare("
  SELECT * FROM (
    SELECT
      s.id, s.project_id, s.repo_url, s.created_at,
      COALESCE(s.final_score, s.score) AS ai_score,
      COALESCE(s.final_decision, s.decision) AS decision,
      p.title, p.description,
      ppd.portfolio_summary, ppd.cover_image_path, ppd.live_demo_url, ppd.feature_rank,
      ROW_NUMBER() OVER (PARTITION BY s.project_id ORDER BY s.created_at DESC) AS rn
    FROM phase2_submissions s
    JOIN phase2_projects p ON p.id = s.project_id
    LEFT JOIN portfolio_project_displays ppd
      ON ppd.ref_type = 'phase2_submission' AND ppd.ref_id = s.id
    WHERE s.user_id = ?
  ) t WHERE rn = 1
");
if ($stmtP2) {
  $stmtP2->bind_param("i", $student_id);
  if ($stmtP2->execute()) {
    $res = $stmtP2->get_result();
    while ($p = $res->fetch_assoc()) {
      $st = statusFromDecision($p["decision"]);
      $projects[] = [
        "project_type"     => "Phase 2 — Solo Project",
        "title"            => $p["title"],
        "summary"          => $p["portfolio_summary"] ?: $p["description"],
        "technologies"     => [],
        "ai_score"         => $p["ai_score"] !== null ? (float)$p["ai_score"] : null,
        "status"           => $st["status"],
        "status_class"     => $st["status_class"],
        "completion_date"  => $p["created_at"],
        "repo_url"         => $p["repo_url"] ?: null,
        "live_demo_url"    => $p["live_demo_url"] ?: null,
        "cover_image_url"  => $p["cover_image_path"] ? "/utbn-backend/" . ltrim($p["cover_image_path"], "/") : null,
        "is_featured"      => $p["feature_rank"] !== null,
        "feature_rank"     => $p["feature_rank"] !== null ? (int)$p["feature_rank"] : null
      ];
    }
  }
}

$stmtP3 = $conn->prepare("
  SELECT * FROM (
    SELECT
      ts.id, ts.project_id, ts.task_id, ts.repo_url, ts.submitted_at, ts.score, ts.decision,
      t.task_code, t.description AS task_description, t.skills_json,
      pp.capstone_title, pp.capstone_description,
      ppd.portfolio_summary, ppd.cover_image_path, ppd.live_demo_url, ppd.feature_rank,
      ROW_NUMBER() OVER (PARTITION BY ts.project_id ORDER BY ts.submitted_at DESC) AS rn
    FROM phase3_task_submissions ts
    LEFT JOIN phase3_tasks t ON t.id = ts.task_id
    LEFT JOIN partner_phase3_projects pp ON pp.id = ts.project_id
    LEFT JOIN portfolio_project_displays ppd
      ON ppd.ref_type = 'phase3_task_submission' AND ppd.ref_id = ts.id
    WHERE ts.student_id = ?
  ) t WHERE rn = 1
");
if ($stmtP3) {
  $stmtP3->bind_param("i", $student_id);
  if ($stmtP3->execute()) {
    $res = $stmtP3->get_result();
    while ($p = $res->fetch_assoc()) {
      $st = statusFromDecision($p["decision"]);
      $tech = [];
      if (!empty($p["skills_json"])) {
        $decoded = json_decode($p["skills_json"], true);
        if (is_array($decoded)) $tech = array_values(array_filter($decoded, "is_string"));
      }
      $title = $p["capstone_title"] ?: $p["task_code"];
      if (!$title) continue;
      $projects[] = [
        "project_type"     => "Phase 3 — Team Project",
        "title"            => $title,
        "summary"          => $p["portfolio_summary"] ?: ($p["task_description"] ?: $p["capstone_description"]),
        "technologies"     => $tech,
        "ai_score"         => $p["score"] !== null ? (float)$p["score"] : null,
        "status"           => $st["status"],
        "status_class"     => $st["status_class"],
        "completion_date"  => $p["submitted_at"],
        "repo_url"         => $p["repo_url"] ?: null,
        "live_demo_url"    => $p["live_demo_url"] ?: null,
        "cover_image_url"  => $p["cover_image_path"] ? "/utbn-backend/" . ltrim($p["cover_image_path"], "/") : null,
        "is_featured"      => $p["feature_rank"] !== null,
        "feature_rank"     => $p["feature_rank"] !== null ? (int)$p["feature_rank"] : null
      ];
    }
  }
}

$stmtP3b = $conn->prepare("
  SELECT s.id, s.project_id, s.repo_url, s.submitted_at, s.ai_score, s.ai_decision,
         pp.capstone_title, pp.capstone_description,
         ppd.portfolio_summary, ppd.cover_image_path, ppd.live_demo_url, ppd.feature_rank
  FROM phase3_submissions s
  LEFT JOIN partner_phase3_projects pp ON pp.id = s.project_id
  LEFT JOIN portfolio_project_displays ppd
    ON ppd.ref_type = 'phase3_submission' AND ppd.ref_id = s.id
  WHERE s.student_id = ?
");
if ($stmtP3b) {
  $stmtP3b->bind_param("i", $student_id);
  if ($stmtP3b->execute()) {
    $res = $stmtP3b->get_result();
    while ($p = $res->fetch_assoc()) {
      if (!$p["capstone_title"]) continue;
      $st = statusFromDecision($p["ai_decision"]);
      $projects[] = [
        "project_type"     => "Phase 3 — Team Project",
        "title"            => $p["capstone_title"],
        "summary"          => $p["portfolio_summary"] ?: $p["capstone_description"],
        "technologies"     => [],
        "ai_score"         => $p["ai_score"] !== null ? (float)$p["ai_score"] : null,
        "status"           => $st["status"],
        "status_class"     => $st["status_class"],
        "completion_date"  => $p["submitted_at"],
        "repo_url"         => $p["repo_url"] ?: null,
        "live_demo_url"    => $p["live_demo_url"] ?: null,
        "cover_image_url"  => $p["cover_image_path"] ? "/utbn-backend/" . ltrim($p["cover_image_path"], "/") : null,
        "is_featured"      => $p["feature_rank"] !== null,
        "feature_rank"     => $p["feature_rank"] !== null ? (int)$p["feature_rank"] : null
      ];
    }
  }
}

$stmtJS = $conn->prepare("
  SELECT jpa.id, jpa.project_title, jpa.project_url, jpa.stack_json, jpa.project_score, jpa.created_at
  FROM job_simulation_project_analysis jpa
  JOIN job_simulations js ON js.id = jpa.simulation_id
  WHERE js.user_id = ? AND jpa.project_title IS NOT NULL AND jpa.project_title != ''
");
if ($stmtJS) {
  $stmtJS->bind_param("i", $student_id);
  if ($stmtJS->execute()) {
    $res = $stmtJS->get_result();
    while ($p = $res->fetch_assoc()) {
      $tech = [];
      if (!empty($p["stack_json"])) {
        $decoded = json_decode($p["stack_json"], true);
        if (is_array($decoded)) $tech = array_values(array_filter($decoded, "is_string"));
      }
      $projects[] = [
        "project_type"     => "Job Simulation",
        "title"            => $p["project_title"],
        "summary"          => null,
        "technologies"     => $tech,
        "ai_score"         => $p["project_score"] !== null ? (float)$p["project_score"] : null,
        "status"           => null,
        "status_class"     => null,
        "completion_date"  => $p["created_at"],
        "repo_url"         => $p["project_url"] ?: null,
        "live_demo_url"    => null,
        "cover_image_url"  => null,
        "is_featured"      => false,
        "feature_rank"     => null
      ];
    }
  }
}

usort($projects, function ($a, $b) {
  return strcmp((string)$b["completion_date"], (string)$a["completion_date"]);
});

// ---------------------------------------------------------------------------
// Skills — real source only, same as portfolio_get.php.
// ---------------------------------------------------------------------------
$stmtSkillsList = $conn->prepare("
  SELECT s.skill_name, s.category, us.confidence, pv.id AS verification_id, pv.evidence_ref_type
  FROM user_skills us
  JOIN skills s ON s.id = us.skill_id
  LEFT JOIN portfolio_verifications pv
    ON pv.claim_ref_type = 'skill' AND pv.claim_ref_id = us.id
  WHERE us.user_id = ?
  ORDER BY s.skill_name
");
$skillsList = [];
if ($stmtSkillsList) {
  $stmtSkillsList->bind_param("i", $student_id);
  if ($stmtSkillsList->execute()) {
    $res = $stmtSkillsList->get_result();
    while ($s = $res->fetch_assoc()) {
      $skillsList[] = [
        "skill_name"            => $s["skill_name"],
        "category"              => $s["category"],
        "confidence"            => $s["confidence"] !== null ? (float)$s["confidence"] : null,
        "is_verified"           => $s["verification_id"] !== null,
        "verification_source"   => $s["evidence_ref_type"]
      ];
    }
  }
}

// ---------------------------------------------------------------------------
// Certificates — same single-table lookup as portfolio_get.php.
// ---------------------------------------------------------------------------
$stmtCertsList = $conn->prepare("
  SELECT id, title, issued_at, token, pdf_path
  FROM certificates
  WHERE user_id = ?
  ORDER BY issued_at DESC
");
$certificatesList = [];
if ($stmtCertsList) {
  $stmtCertsList->bind_param("i", $student_id);
  if ($stmtCertsList->execute()) {
    $res = $stmtCertsList->get_result();
    while ($c = $res->fetch_assoc()) {
      $certificatesList[] = [
        "id"                => (int)$c["id"],
        "title"             => $c["title"],
        "issued_at"         => $c["issued_at"],
        "verification_code" => $c["token"],
        "pdf_url"           => $c["pdf_path"] ? "/utbn-backend/" . ltrim($c["pdf_path"], "/") : null
      ];
    }
  }
}

// ---------------------------------------------------------------------------
// Learning Path (selected) + Current Phase & Progress — reuses
// lib/student_progress.php exactly as Sprint 5/6 already do; no
// re-derivation of skills/progress logic here.
// ---------------------------------------------------------------------------
$pathStmt = $conn->prepare("
  SELECT lp.title, lp.role_key, usp.selected_at
  FROM user_selected_path usp
  JOIN learning_paths lp ON lp.id = usp.path_id
  WHERE usp.user_id = ?
  ORDER BY usp.selected_at DESC
  LIMIT 1
");
$selectedPath = null;
if ($pathStmt) {
  $pathStmt->bind_param("i", $student_id);
  $pathStmt->execute();
  $selectedPath = $pathStmt->get_result()->fetch_assoc() ?: null;
}

$progressAll = qoyne_student_progress_and_skills($conn, [$student_id]);
$progress = $progressAll[$student_id] ?? null;
$progressOut = $progress ? [
  "summary"       => qoyne_student_progress_summary($progress),
  "level_label"   => $progress["level_label"],
  "phase2_ready"  => $progress["phase2_ready"],
  "phase3_ready"  => $progress["phase3_ready"],
  "phase2_passed" => $progress["phase2_passed"],
  "phase2_total"  => $progress["phase2_total"],
  "phase3_passed" => $progress["phase3_passed"],
  "phase3_total"  => $progress["phase3_total"]
] : null;

// ---------------------------------------------------------------------------
// QPE Score — latest snapshot only, real ML-service output.
// ---------------------------------------------------------------------------
$qpeStmt = $conn->prepare("
  SELECT qpe_score, confidence_score, potential_label, created_at
  FROM qpe_snapshots
  WHERE user_id = ?
  ORDER BY created_at DESC
  LIMIT 1
");
$qpe = null;
if ($qpeStmt) {
  $qpeStmt->bind_param("i", $student_id);
  $qpeStmt->execute();
  $qpe = $qpeStmt->get_result()->fetch_assoc() ?: null;
}

// ---------------------------------------------------------------------------
// CV / Job Simulation signal — latest simulation only.
// ---------------------------------------------------------------------------
$jsStmt = $conn->prepare("
  SELECT role_key, cv_file_path, github_url, final_score, verdict, created_at
  FROM job_simulations
  WHERE user_id = ?
  ORDER BY created_at DESC
  LIMIT 1
");
$cv = null;
if ($jsStmt) {
  $jsStmt->bind_param("i", $student_id);
  $jsStmt->execute();
  $jsRow = $jsStmt->get_result()->fetch_assoc();
  if ($jsRow) {
    $cv = [
      "role_key"     => $jsRow["role_key"],
      "cv_file_url"  => $jsRow["cv_file_path"] ? "/utbn-backend/" . ltrim(str_replace("\\", "/", $jsRow["cv_file_path"]), "/") : null,
      "github_url"   => $jsRow["github_url"],
      "final_score"  => $jsRow["final_score"] !== null ? (float)$jsRow["final_score"] : null,
      "verdict"      => $jsRow["verdict"]
    ];
  }
}

// ---------------------------------------------------------------------------
// Student AI Summary (Sprint 6 Phase 3) — latest saved analysis, read-only.
// ---------------------------------------------------------------------------
$analysisStmt = $conn->prepare("
  SELECT id, analysis_json, ai_model, created_at
  FROM student_ai_analysis
  WHERE student_id = ?
  ORDER BY created_at DESC
  LIMIT 1
");
$studentAiSummary = null;
if ($analysisStmt) {
  $analysisStmt->bind_param("i", $student_id);
  $analysisStmt->execute();
  $analysisRow = $analysisStmt->get_result()->fetch_assoc();
  if ($analysisRow) {
    $decoded = json_decode((string)$analysisRow["analysis_json"], true);
    if (is_array($decoded)) {
      $studentAiSummary = [
        "id"                          => (int)$analysisRow["id"],
        "ai_model"                    => $analysisRow["ai_model"],
        "created_at"                  => $analysisRow["created_at"],
        "summary"                     => $decoded["summary"] ?? null,
        "strengths"                   => $decoded["strengths"] ?? [],
        "gaps"                        => $decoded["gaps"] ?? [],
        "focus_areas"                 => $decoded["focus_areas"] ?? [],
        "company_fit"                 => $decoded["company_fit"] ?? null,
        "profile_completeness_notes"  => $decoded["profile_completeness_notes"] ?? null
      ];
    }
  }
}

// ---------------------------------------------------------------------------
// Skill Gap Summary (Sprint 6 Phase 4) — all rows, joined to career_roles.
// ---------------------------------------------------------------------------
$gapStmt = $conn->prepare("
  SELECT sg.role_id, cr.role_key, cr.role_name, sg.coverage_score, sg.missing_skills_json, sg.ai_summary, sg.updated_at
  FROM student_skill_gaps sg
  JOIN career_roles cr ON cr.id = sg.role_id
  WHERE sg.student_id = ?
  ORDER BY sg.coverage_score DESC
");
$skillGaps = [];
if ($gapStmt) {
  $gapStmt->bind_param("i", $student_id);
  $gapStmt->execute();
  $res = $gapStmt->get_result();
  while ($g = $res->fetch_assoc()) {
    $missing = json_decode((string)$g["missing_skills_json"], true);
    $skillGaps[] = [
      "role_id"         => (int)$g["role_id"],
      "role_key"        => $g["role_key"],
      "role_name"       => $g["role_name"],
      "coverage_score"  => $g["coverage_score"] !== null ? (float)$g["coverage_score"] : null,
      "missing_skills"  => is_array($missing) ? array_column($missing, "skill_name") : [],
      "ai_summary"      => $g["ai_summary"],
      "updated_at"      => $g["updated_at"]
    ];
  }
}

// ---------------------------------------------------------------------------
// Career Recommendation (Sprint 6 Phase 4) — all rows, joined to career_roles.
// ---------------------------------------------------------------------------
$recStmt = $conn->prepare("
  SELECT scr.role_id, cr.role_key, cr.role_name, scr.match_score, scr.reason, scr.updated_at
  FROM student_career_recommendations scr
  JOIN career_roles cr ON cr.id = scr.role_id
  WHERE scr.student_id = ?
  ORDER BY scr.match_score DESC
");
$careerRecommendations = [];
if ($recStmt) {
  $recStmt->bind_param("i", $student_id);
  $recStmt->execute();
  $res = $recStmt->get_result();
  while ($r = $res->fetch_assoc()) {
    $careerRecommendations[] = [
      "role_id"      => (int)$r["role_id"],
      "role_key"     => $r["role_key"],
      "role_name"    => $r["role_name"],
      "match_score"  => $r["match_score"] !== null ? (float)$r["match_score"] : null,
      "reason"       => $r["reason"],
      "updated_at"   => $r["updated_at"]
    ];
  }
}

// ---------------------------------------------------------------------------
// Recruitment Workflow (Integration Phase 2) — current status + full
// history, reusing lib/company_recruitment.php entirely (no re-derivation).
// A missing current-status row just means the company hasn't started a
// recruitment workflow with this student yet (recruitment_status: null),
// which is a real, valid state, not an error.
// ---------------------------------------------------------------------------
$recruitmentStatuses = qoyne_get_recruitment_statuses($conn, $company_id, [$student_id]);
$recruitmentCurrent = $recruitmentStatuses[$student_id] ?? null;
$recruitmentHistory = qoyne_get_recruitment_history($conn, $company_id, $student_id);

echo json_encode([
  "ok"                      => true,
  "student_id"               => $student_id,
  "company_match"            => $companyMatch,
  "recruitment_status"       => $recruitmentCurrent ? $recruitmentCurrent["status"] : null,
  "recruitment_updated_at"   => $recruitmentCurrent ? $recruitmentCurrent["updated_at"] : null,
  "recruitment_history"      => $recruitmentHistory,
  "profile"                  => $profile,
  "stats"                    => [
    "projects_completed"  => $projectsCompleted,
    "certificates"        => $certificatesCount,
    "verified_skills"     => $verifiedSkillsCount,
    "ai_average_score"    => $aiAverageScore,
    "ai_average_score_n"  => $aiScoreSampleSize,
    "qoyn_coins"          => $coinsBalance
  ],
  "learning_path"            => $selectedPath ? [
    "title"       => $selectedPath["title"],
    "role_key"    => $selectedPath["role_key"],
    "selected_at" => $selectedPath["selected_at"]
  ] : null,
  "progress"                 => $progressOut,
  "projects"                 => $projects,
  "skills"                   => $skillsList,
  "certificates"              => $certificatesList,
  "qpe"                       => $qpe,
  "cv"                        => $cv,
  "student_ai_analysis"        => $studentAiSummary,
  "skill_gaps"                => $skillGaps,
  "career_recommendations"     => $careerRecommendations
], JSON_UNESCAPED_UNICODE);
exit;
