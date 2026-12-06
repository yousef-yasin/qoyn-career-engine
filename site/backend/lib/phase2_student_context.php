<?php
/**
 * utbn-backend/lib/phase2_student_context.php
 *
 * Student-specific input for Phase 2 project generation
 * (api/phase2_get_or_create_project.php -> ai-service /phase2/generate).
 * Every value is read from real rows; nothing is inferred or invented, and
 * a student with no data simply gets empty lists (the generator then falls
 * back to the path playlists alone).
 *
 * Sources (reused, not duplicated):
 *  - Learning progress: the same definition the student's own path page
 *    uses (api/student_path_playlists.php) -- a path video is "completed"
 *    when student_video_progress.completed = 1, over the PUBLISHED
 *    playlists of the path (COALESCE(source_path_id, path_id)). Grouped by
 *    the path's template playlist (learning_path_playlists), i.e. the same
 *    playlists the generator already receives.
 *  - Skills / learning goals / projects / experience:
 *    qoyne_get_student_profile_intake() (lib/student_profile_intake.php).
 *  - Level: user_level_predictions.level_label (stored, deterministic).
 *
 * Deliberately NOT included (not needed for a project brief): name, email,
 * GPA, major, organization names, dates, free-text descriptions.
 */
require_once __DIR__ . '/student_profile_intake.php';

const QOYNE_PHASE2_CONTEXT_VERSION = 'p2ctx-v1';

function qoyne_phase2_student_context(mysqli $conn, int $userId, int $pathId): array {
  // ---- learning progress per path playlist (same order/limit as the generator's playlist list) ----
  $learning = [];
  $st = $conn->prepare("
    SELECT lpp.template_playlist_id, tp.name,
           COUNT(DISTINCT v.id) AS total_videos,
           COUNT(DISTINCT CASE WHEN svp.completed = 1 THEN v.id END) AS completed_videos
    FROM learning_path_playlists lpp
    JOIN partner_playlists tp ON tp.id = lpp.template_playlist_id
    LEFT JOIN partner_playlists p
      ON p.is_published = 1
     AND COALESCE(p.source_path_id, p.path_id) = lpp.path_id
     AND COALESCE(p.source_template_playlist_id, p.template_playlist_id) = lpp.template_playlist_id
    LEFT JOIN partner_videos v ON v.playlist_id = p.id
    LEFT JOIN student_video_progress svp ON svp.video_id = v.id AND svp.user_id = ?
    WHERE lpp.path_id = ?
    GROUP BY lpp.id, lpp.template_playlist_id, tp.name, lpp.sort_order
    ORDER BY lpp.sort_order ASC, lpp.id ASC
    LIMIT 12
  ");
  if ($st) {
    $st->bind_param("ii", $userId, $pathId);
    $st->execute();
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
      $total = (int)$r["total_videos"];
      $done = (int)$r["completed_videos"];
      $learning[(int)$r["template_playlist_id"]] = [
        "playlist" => (string)$r["name"],
        "completed_videos" => $done,
        "total_videos" => $total,
        "status" => $total === 0 ? "no_videos_yet" : ($done === 0 ? "not_started" : ($done >= $total ? "completed" : "in_progress")),
        "completed_video_titles" => [],
      ];
    }
  }

  // Titles of the videos this student actually completed on the path (max 5 per playlist).
  if ($learning) {
    $vt = $conn->prepare("
      SELECT COALESCE(p.source_template_playlist_id, p.template_playlist_id) AS tpl, v.title
      FROM student_video_progress svp
      JOIN partner_videos v ON v.id = svp.video_id
      JOIN partner_playlists p ON p.id = v.playlist_id
      WHERE svp.user_id = ? AND svp.completed = 1
        AND p.is_published = 1 AND COALESCE(p.source_path_id, p.path_id) = ?
      ORDER BY v.id ASC
    ");
    if ($vt) {
      $vt->bind_param("ii", $userId, $pathId);
      $vt->execute();
      foreach ($vt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $tpl = (int)$r["tpl"];
        $title = trim((string)$r["title"]);
        if ($title === "" || !isset($learning[$tpl]) || count($learning[$tpl]["completed_video_titles"]) >= 5) continue;
        $learning[$tpl]["completed_video_titles"][] = mb_substr($title, 0, 120);
      }
    }
  }

  // ---- profile (student-declared, from the Build Your Profile data) ----
  $profile = qoyne_get_student_profile_intake($conn, $userId);
  $skills = [];
  foreach (array_slice($profile["skills"], 0, 15) as $s) {
    $skills[] = ["name" => (string)$s["skill_name"], "level" => (string)($s["self_reported_level"] ?: "Unspecified")];
  }
  $goals = [];
  foreach (array_slice($profile["strengths"], 0, 5) as $s) $goals[] = (string)$s["skill_name"];
  $projects = [];
  foreach (array_slice($profile["projects"], 0, 3) as $p) {
    $projects[] = ["title" => mb_substr((string)$p["title"], 0, 120), "technologies" => mb_substr((string)($p["technologies_text"] ?? ""), 0, 200)];
  }
  $experience = [];
  foreach (array_slice($profile["experiences"], 0, 3) as $e) {
    $experience[] = ["type" => (string)$e["type"], "role_title" => mb_substr((string)$e["role_title"], 0, 120)];
  }

  $level = null;
  $lv = $conn->prepare("SELECT level_label FROM user_level_predictions WHERE user_id = ? LIMIT 1");
  if ($lv) {
    $lv->bind_param("i", $userId);
    $lv->execute();
    $level = $lv->get_result()->fetch_assoc()["level_label"] ?? null;
  }

  return [
    "learning" => array_values($learning),
    "skills" => $skills,
    "learning_goals" => $goals,
    "projects" => $projects,
    "experience" => $experience,
    "level" => ($level !== null && $level !== "") ? (string)$level : null,
  ];
}

/**
 * Fingerprint of the context a project was generated from. Coarse on
 * purpose: per-playlist STATUS (not exact video counts/titles), skill
 * name+level, goals, project titles, experience roles, level. So watching
 * one more video inside an in-progress playlist doesn't churn the project,
 * but finishing a playlist, changing skills, or changing path/role does.
 */
function qoyne_phase2_context_hash(string $roleKey, int $pathId, array $ctx): string {
  $basis = [
    "v" => QOYNE_PHASE2_CONTEXT_VERSION,
    "role" => $roleKey,
    "path" => $pathId,
    "learning" => array_map(fn($l) => [$l["playlist"], $l["status"]], $ctx["learning"]),
    "skills" => array_map(fn($s) => [mb_strtolower($s["name"]), $s["level"]], $ctx["skills"]),
    "goals" => array_map('mb_strtolower', $ctx["learning_goals"]),
    "projects" => array_map(fn($p) => mb_strtolower($p["title"]), $ctx["projects"]),
    "experience" => array_map(fn($e) => [$e["type"], mb_strtolower($e["role_title"])], $ctx["experience"]),
    "level" => $ctx["level"],
  ];
  return hash("sha256", json_encode($basis, JSON_UNESCAPED_UNICODE));
}

/** True once db/migrations/2026_phase2_student_context.sql has been applied. */
function qoyne_phase2_has_context_hash_column(mysqli $conn): bool {
  $r = $conn->query("SHOW COLUMNS FROM phase2_projects LIKE 'context_hash'");
  return $r && $r->num_rows > 0;
}
