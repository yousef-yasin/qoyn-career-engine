<?php
require_once __DIR__ . '/session_bootstrap.php';
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');

$user_id = isset($_SESSION["user_id"]) ? (int)$_SESSION["user_id"] : 0;

if ($user_id <= 0) {
  http_response_code(401);
  echo json_encode([
    "ok" => false,
    "error" => "NOT_LOGGED_IN"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

// Profile section (Hero). student_profiles / user_settings rows may not
// exist yet for every user, so this is a LEFT JOIN — missing rows just
// come back NULL rather than failing the query.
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

if (!$stmt) {
  error_log("[portfolio_get.php] PREPARE_FAILED: " . $conn->error);
  http_response_code(500);
  echo json_encode([
    "ok" => false,
    "error" => "PREPARE_FAILED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$stmt->bind_param("i", $user_id);

if (!$stmt->execute()) {
  error_log("[portfolio_get.php] QUERY_FAILED: " . $stmt->error);
  http_response_code(500);
  echo json_encode([
    "ok" => false,
    "error" => "QUERY_FAILED"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$row = $stmt->get_result()->fetch_assoc();

if (!$row) {
  http_response_code(404);
  echo json_encode([
    "ok" => false,
    "error" => "USER_NOT_FOUND"
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

// ---------------------------------------------------------------------------
// Stats strip. Every number below is computed from real rows — nothing here
// is a placeholder. See the accompanying mapping for exactly which tables
// and conditions back each one.
// ---------------------------------------------------------------------------

// ---- Projects Completed --------------------------------------------------
// Sources: phase2_submissions (solo capstone), phase3_task_submissions
// (team capstone, task-level — the phase3 table that actually has data),
// phase3_submissions (team capstone, project-level — currently 0 rows in
// this database, included for forward-compatibility, contributes 0 today).
// COUNT(DISTINCT ...) so a resubmitted project is only counted once, not
// once per submission attempt.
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
  $stmtProjects->bind_param("iii", $user_id, $user_id, $user_id);
  if ($stmtProjects->execute()) {
    $pr = $stmtProjects->get_result()->fetch_assoc();
    $projectsCompleted = (int)($pr["phase2_count"] ?? 0)
                        + (int)($pr["phase3_task_count"] ?? 0)
                        + (int)($pr["phase3_project_count"] ?? 0);
  }
}

// ---- Certificates ----------------------------------------------------------
$stmtCerts = $conn->prepare("SELECT COUNT(*) AS c FROM certificates WHERE user_id = ?");
$certificatesCount = 0;
if ($stmtCerts) {
  $stmtCerts->bind_param("i", $user_id);
  if ($stmtCerts->execute()) {
    $certificatesCount = (int)($stmtCerts->get_result()->fetch_assoc()["c"] ?? 0);
  }
}

// ---- Verified Skills ---------------------------------------------------
// A skill counts as verified only if a row exists in portfolio_verifications
// with claim_ref_type='skill' pointing at that user_skills row. That table
// exists (migrated) but the backfill script that would populate it from
// already-passed submissions has not been run yet — so this returns a real,
// honest 0 for every student right now, not a fabricated number.
$stmtSkills = $conn->prepare("
  SELECT COUNT(*) AS c
  FROM portfolio_verifications pv
  JOIN user_skills us ON us.id = pv.claim_ref_id AND pv.claim_ref_type = 'skill'
  WHERE us.user_id = ?
");
$verifiedSkillsCount = 0;
if ($stmtSkills) {
  $stmtSkills->bind_param("i", $user_id);
  if ($stmtSkills->execute()) {
    $verifiedSkillsCount = (int)($stmtSkills->get_result()->fetch_assoc()["c"] ?? 0);
  }
}

// ---- AI Average Score ----------------------------------------------------
// Combines every individual AI-scored result across all three sources into
// one flat set, then averages that set directly (not an average-of-averages,
// which would over-weight a source with few submissions). Sources: solo
// capstone submissions, team capstone task submissions, job simulation
// scorecards. code_rewards is deliberately excluded — it scores individual
// coding problems on a 0-1 scale, a different unit than the 0-100 project
// scores here, and mixing them without a stated conversion would be a fake
// calculation, not a real one.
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
  $stmtScore->bind_param("iii", $user_id, $user_id, $user_id);
  if ($stmtScore->execute()) {
    $sr = $stmtScore->get_result()->fetch_assoc();
    $aiScoreSampleSize = (int)($sr["n"] ?? 0);
    $aiAverageScore = $sr["avg_score"] !== null ? round((float)$sr["avg_score"], 1) : 0;
  }
}

// ---- QOYN Coins ------------------------------------------------------------
// users.coins, not student_profiles.coins_total — confirmed against the
// live app's own coins.php, which treats users.coins as the authoritative
// balance. The two columns disagree for most students in this database
// (coins_total looks like a stale/unmaintained duplicate), so this is a
// deliberate choice, not an arbitrary one.
$stmtCoins = $conn->prepare("SELECT COALESCE(coins, 0) AS c FROM users WHERE id = ?");
$coinsBalance = 0;
if ($stmtCoins) {
  $stmtCoins->bind_param("i", $user_id);
  if ($stmtCoins->execute()) {
    $coinsBalance = (int)($stmtCoins->get_result()->fetch_assoc()["c"] ?? 0);
  }
}

// ---------------------------------------------------------------------------
// Projects. Every card comes from one of QOYN's real evaluated-work tables —
// nothing here is fabricated. A student who resubmitted the same project
// multiple times only produces one card (the latest attempt), picked with
// ROW_NUMBER() partitioned by the underlying project — not one card per
// submission row.
// ---------------------------------------------------------------------------

function statusFromDecision($decision) {
  if ($decision === 'PASS') return ['status' => 'Completed', 'status_class' => 'done'];
  if ($decision === 'FAIL') return ['status' => 'Failed', 'status_class' => 'failed'];
  if ($decision === null || $decision === '') return ['status' => null, 'status_class' => null];
  return ['status' => 'In Review', 'status_class' => 'progress'];
}

$projects = [];

// ---- Source A: Phase 2 (solo capstone) ------------------------------------
// phase2_projects.title/description is the shared assignment brief (same
// text for every student who took that project) — used only as a fallback
// when the student hasn't written their own portfolio_summary yet.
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
  $stmtP2->bind_param("i", $user_id);
  if ($stmtP2->execute()) {
    $res = $stmtP2->get_result();
    while ($p = $res->fetch_assoc()) {
      $st = statusFromDecision($p["decision"]);
      $projects[] = [
        "source"           => "phase2",
        "source_id"        => (int)$p["id"],
        "ref_type"         => "phase2_submission",
        "ref_id"           => (int)$p["id"],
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

// ---- Source B: Phase 3 (team capstone, task-level) -------------------------
// Grouped by ts.project_id (the parent capstone), not task_id — a student
// with several task attempts on the same capstone gets one card, matching
// how Phase 2 resubmissions are handled. Some task_id values in this
// database don't have a matching phase3_tasks row (a pre-existing data gap,
// unrelated to this feature) — LEFT JOINed so those submissions still show
// using the parent capstone's real title instead of silently disappearing.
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
  $stmtP3->bind_param("i", $user_id);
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
      if (!$title) continue; // no real title anywhere for this row — never invent one
      $projects[] = [
        "source"           => "phase3_task",
        "source_id"        => (int)$p["id"],
        "ref_type"         => "phase3_task_submission",
        "ref_id"           => (int)$p["id"],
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

// ---- Source C: Phase 3 (team capstone, project-level) ----------------------
// phase3_submissions has 0 rows in this database today (confirmed earlier
// in this build) — included so a project submitted through this table
// shows up automatically once the table starts being used, with no code
// change required.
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
  $stmtP3b->bind_param("i", $user_id);
  if ($stmtP3b->execute()) {
    $res = $stmtP3b->get_result();
    while ($p = $res->fetch_assoc()) {
      if (!$p["capstone_title"]) continue;
      $st = statusFromDecision($p["ai_decision"]);
      $projects[] = [
        "source"           => "phase3_project",
        "source_id"        => (int)$p["id"],
        "ref_type"         => "phase3_submission",
        "ref_id"           => (int)$p["id"],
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

// ---- Source D: Job Simulation (external project linked for AI analysis) ---
// project_title is genuinely NULL for most rows in this database — those
// are skipped entirely rather than shown with an invented name. No cover
// image or student-authored summary exists for this source (the
// portfolio_project_displays polymorphic design doesn't cover it), so both
// stay empty/default rather than being faked.
$stmtJS = $conn->prepare("
  SELECT jpa.id, jpa.project_title, jpa.project_url, jpa.stack_json, jpa.project_score, jpa.created_at
  FROM job_simulation_project_analysis jpa
  JOIN job_simulations js ON js.id = jpa.simulation_id
  WHERE js.user_id = ? AND jpa.project_title IS NOT NULL AND jpa.project_title != ''
");
if ($stmtJS) {
  $stmtJS->bind_param("i", $user_id);
  if ($stmtJS->execute()) {
    $res = $stmtJS->get_result();
    while ($p = $res->fetch_assoc()) {
      $tech = [];
      if (!empty($p["stack_json"])) {
        $decoded = json_decode($p["stack_json"], true);
        if (is_array($decoded)) $tech = array_values(array_filter($decoded, "is_string"));
      }
      $projects[] = [
        "source"           => "job_simulation",
        "source_id"        => (int)$p["id"],
        "ref_type"         => null, // no polymorphic support for this source — cannot be featured, see note above
        "ref_id"           => null,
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
// Skills. Source is exclusively user_skills joined to skills — never derived
// from project/task descriptions or generated by any AI call. Verification
// status/source come from portfolio_verifications, same table backing the
// "Verified Skills" stat above; it has 0 rows in this database today, so
// every skill will correctly show as unverified until that backfill runs.
//
// "Skill level" is deliberately NOT included. The schema has no level/tier
// column — user_skills.confidence is a raw float with no defined meaning
// (what does 0.7 vs 0.9 represent?) and, in the real data, is 1.0 for every
// row that exists — there is nothing genuine to differentiate, so rendering
// it as a "level" would be presenting a non-existent distinction as real.
// The raw confidence value is still returned in the API response (it is
// real data), just not displayed as a fabricated level.
// ---------------------------------------------------------------------------
$stmtSkillsList = $conn->prepare("
  SELECT
    us.id AS user_skill_id,
    s.skill_name,
    s.category,
    us.confidence,
    us.source AS claim_source,
    pv.id AS verification_id,
    pv.evidence_ref_type
  FROM user_skills us
  JOIN skills s ON s.id = us.skill_id
  LEFT JOIN portfolio_verifications pv
    ON pv.claim_ref_type = 'skill' AND pv.claim_ref_id = us.id
  WHERE us.user_id = ?
  ORDER BY s.skill_name
");
$skillsList = [];
if ($stmtSkillsList) {
  $stmtSkillsList->bind_param("i", $user_id);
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
// Certificates. Single-table lookup — `certificates` has no foreign keys and
// no related tables (confirmed via SHOW CREATE TABLE and information_schema
// before writing this query; only one table in the whole database matches
// '%cert%'). Fields NOT included below, and why:
//   - Certificate image: no image/thumbnail column exists, only pdf_path
//     (a document, not an image) — the UI's existing generic icon stands in,
//     unchanged, same as the "no cover" fallback used for Projects.
//   - Status: no status/lifecycle column exists anywhere on this table.
//   - Verification URL: `token` exists (UNIQUE-constrained, real data) but
//     there is no public route that consumes it — certificate_view.php and
//     certificate_download.php both require `id AND user_id` (session-owner
//     only), not third-party verification. Building a "verify" URL that
//     doesn't actually verify anything would itself be a fabricated value,
//     so this is omitted rather than guessed at.
// ---------------------------------------------------------------------------
$stmtCertsList = $conn->prepare("
  SELECT id, title, issued_at, token, pdf_path
  FROM certificates
  WHERE user_id = ?
  ORDER BY issued_at DESC
");
$certificatesList = [];
if ($stmtCertsList) {
  $stmtCertsList->bind_param("i", $user_id);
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

// ---------------------------------------------------------------------------
// Portfolio Settings. Only two real fields exist on user_settings for this:
// is_portfolio_public (already returned above, owned by the Edit Profile
// modal's visibility toggle — not repeated here to avoid two controls
// writing the same column) and portfolio_display_prefs, a single JSON
// column holding both theme and per-section visibility since neither has
// its own dedicated column. Defaults applied when the column is NULL
// (true for every student until this settings panel is actually used).
// "Featured Projects" is deliberately not a setting here — the real
// mechanism (portfolio_project_displays.feature_rank) is per-project data
// already surfaced in the Projects section, not a single on/off preference,
// and no write endpoint for it exists yet — building one is separate work,
// not part of this settings panel.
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

echo json_encode([
  "ok" => true,
  "profile" => [
    "id"                   => $user_id,
    "name"                 => $row["full_name"],
    "major"                => $row["major_text"],
    "avatar_path"          => $row["avatar_path"],
    "bio"                  => $row["bio"],
    "country"              => $row["country"],
    "graduation_year"      => $row["graduation_year"] !== null ? (int)$row["graduation_year"] : null,
    "linkedin_url"         => $row["linkedin_url"],
    "github_username"      => $row["github_username"],
    "is_portfolio_public"  => (bool)$row["is_portfolio_public"]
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
  "settings" => $displayPrefs
], JSON_UNESCAPED_UNICODE);
exit;
