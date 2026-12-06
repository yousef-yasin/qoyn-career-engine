<?php
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');

function fail($code, $error) {
  http_response_code($code);
  echo json_encode(["ok" => false, "error" => $error], JSON_UNESCAPED_UNICODE);
  exit;
}

$viewed_user_id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
if ($viewed_user_id <= 0) {
  fail(400, "INVALID_ID");
}

// Same profile shape as portfolio_get.php, minus anything owner-only.
$stmt = $conn->prepare("
  SELECT
    u.full_name,
    u.major_text,
    sp.avatar_path,
    sp.bio,
    sp.country,
    sp.graduation_year,
    sp.linkedin_url,
    sp.github_username,
    us.is_portfolio_public,
    us.portfolio_display_prefs
  FROM users u
  LEFT JOIN student_profiles sp ON sp.user_id = u.id
  LEFT JOIN user_settings us ON us.user_id = u.id
  WHERE u.id = ?
");
if (!$stmt) fail(500, "PREPARE_FAILED");
$stmt->bind_param("i", $viewed_user_id);
if (!$stmt->execute()) fail(500, "QUERY_FAILED");
$row = $stmt->get_result()->fetch_assoc();

if (!$row) {
  fail(404, "USER_NOT_FOUND");
}

// The whole point of this endpoint: a student who has not explicitly
// turned their portfolio public gets nothing back, regardless of what
// section flags or featured projects exist underneath.
if (!$row["is_portfolio_public"]) {
  fail(403, "NOT_PUBLIC");
}

// ---------------------------------------------------------------------------
// Section visibility. Same defaults/decoding as portfolio_get.php. Used to
// decide, server-side, which sections' real data actually gets sent — a
// hidden section's rows never leave the server, not just hidden by CSS.
// ---------------------------------------------------------------------------
$defaultDisplayPrefs = [
  "theme" => "navy",
  "sections" => [
    "projects" => true,
    "skills" => true,
    "certificates" => true,
    "experience" => true,
    "achievements" => true
  ]
];
$displayPrefs = $defaultDisplayPrefs;
if (!empty($row["portfolio_display_prefs"])) {
  $decoded = json_decode($row["portfolio_display_prefs"], true);
  if (is_array($decoded)) {
    if (isset($decoded["theme"]) && in_array($decoded["theme"], ["navy", "yellow", "mono"], true)) {
      $displayPrefs["theme"] = $decoded["theme"];
    }
    if (isset($decoded["sections"]) && is_array($decoded["sections"])) {
      foreach ($defaultDisplayPrefs["sections"] as $key => $default) {
        if (isset($decoded["sections"][$key])) {
          $displayPrefs["sections"][$key] = (bool)$decoded["sections"][$key];
        }
      }
    }
  }
}
$sections = $displayPrefs["sections"];

// ---------------------------------------------------------------------------
// Stats — identical computation to portfolio_get.php (real rows only).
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
  $stmtProjects->bind_param("iii", $viewed_user_id, $viewed_user_id, $viewed_user_id);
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
  $stmtCerts->bind_param("i", $viewed_user_id);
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
  $stmtSkills->bind_param("i", $viewed_user_id);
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
  $stmtScore->bind_param("iii", $viewed_user_id, $viewed_user_id, $viewed_user_id);
  if ($stmtScore->execute()) {
    $sr = $stmtScore->get_result()->fetch_assoc();
    $aiScoreSampleSize = (int)($sr["n"] ?? 0);
    $aiAverageScore = $sr["avg_score"] !== null ? round((float)$sr["avg_score"], 1) : 0;
  }
}

$stmtCoins = $conn->prepare("SELECT COALESCE(coins, 0) AS c FROM users WHERE id = ?");
$coinsBalance = 0;
if ($stmtCoins) {
  $stmtCoins->bind_param("i", $viewed_user_id);
  if ($stmtCoins->execute()) {
    $coinsBalance = (int)($stmtCoins->get_result()->fetch_assoc()["c"] ?? 0);
  }
}

function statusFromDecision($decision) {
  if ($decision === 'PASS') return ['status' => 'Completed', 'status_class' => 'done'];
  if ($decision === 'FAIL') return ['status' => 'Failed', 'status_class' => 'failed'];
  if ($decision === null || $decision === '') return ['status' => null, 'status_class' => null];
  return ['status' => 'In Review', 'status_class' => 'progress'];
}

// ---------------------------------------------------------------------------
// Projects — only queried/returned when the "projects" section is visible.
// Same 3 sources + job-simulation source, same de-dupe rules, as
// portfolio_get.php. is_portfolio_public already gates the whole request;
// this only gates one section within it.
// ---------------------------------------------------------------------------
$projects = [];
if ($sections["projects"]) {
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
    $stmtP2->bind_param("i", $viewed_user_id);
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
    $stmtP3->bind_param("i", $viewed_user_id);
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
    $stmtP3b->bind_param("i", $viewed_user_id);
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
    $stmtJS->bind_param("i", $viewed_user_id);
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
}

// ---------------------------------------------------------------------------
// Skills — only queried/returned when the "skills" section is visible.
// ---------------------------------------------------------------------------
$skillsList = [];
if ($sections["skills"]) {
  $stmtSkillsList = $conn->prepare("
    SELECT
      us.id AS user_skill_id,
      s.skill_name,
      s.category,
      us.confidence,
      pv.id AS verification_id,
      pv.evidence_ref_type
    FROM user_skills us
    JOIN skills s ON s.id = us.skill_id
    LEFT JOIN portfolio_verifications pv
      ON pv.claim_ref_type = 'skill' AND pv.claim_ref_id = us.id
    WHERE us.user_id = ?
    ORDER BY s.skill_name
  ");
  if ($stmtSkillsList) {
    $stmtSkillsList->bind_param("i", $viewed_user_id);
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
}

// ---------------------------------------------------------------------------
// Certificates — only queried/returned when the "certificates" section is
// visible. Same field set as portfolio_get.php.
// ---------------------------------------------------------------------------
$certificatesList = [];
if ($sections["certificates"]) {
  $stmtCertsList = $conn->prepare("
    SELECT id, title, issued_at, token, pdf_path
    FROM certificates
    WHERE user_id = ?
    ORDER BY issued_at DESC
  ");
  if ($stmtCertsList) {
    $stmtCertsList->bind_param("i", $viewed_user_id);
    if ($stmtCertsList->execute()) {
      $res = $stmtCertsList->get_result();
      while ($c = $res->fetch_assoc()) {
        $certificatesList[] = [
          "id"               => (int)$c["id"],
          "title"            => $c["title"],
          "issued_at"        => $c["issued_at"],
          "verification_code"=> $c["token"],
          "pdf_url"          => $c["pdf_path"] ? "/utbn-backend/" . ltrim($c["pdf_path"], "/") : null
        ];
      }
    }
  }
}

echo json_encode([
  "ok" => true,
  "profile" => [
    "name"                 => $row["full_name"],
    "major"                => $row["major_text"],
    "avatar_path"          => $row["avatar_path"],
    "bio"                  => $row["bio"],
    "country"              => $row["country"],
    "graduation_year"      => $row["graduation_year"] !== null ? (int)$row["graduation_year"] : null,
    "linkedin_url"         => $row["linkedin_url"],
    "github_username"      => $row["github_username"]
  ],
  "stats" => [
    "projects_completed"  => $projectsCompleted,
    "certificates"        => $certificatesCount,
    "verified_skills"     => $verifiedSkillsCount,
    "ai_average_score"    => $aiAverageScore,
    "ai_average_score_n"  => $aiScoreSampleSize,
    "qoyn_coins"          => $coinsBalance
  ],
  "projects" => $projects,
  "skills" => $skillsList,
  "certificates" => $certificatesList,
  "sections_visible" => $sections
], JSON_UNESCAPED_UNICODE);
exit;
