<?php
// Same hardened session init every other endpoint on this flow uses
// (httponly/secure/samesite cookie params) instead of a bare
// session_start() with PHP's raw defaults.
require_once __DIR__ . "/session_bootstrap.php";
header("Content-Type: application/json; charset=utf-8");

$try = [
  __DIR__ . "/../db.php",
  __DIR__ . "/../config/db.php",
  __DIR__ . "/../includes/db.php",
  __DIR__ . "/db.php"
];
$found = null;
foreach ($try as $p) {
  if (file_exists($p)) {
    $found = $p;
    break;
  }
}
if (!$found) {
  http_response_code(500);
  echo json_encode(["ok"=>false,"error"=>"DB_FILE_NOT_FOUND"], JSON_UNESCAPED_UNICODE);
  exit;
}
require_once $found;

if (!isset($_SESSION["user_id"])) {
  http_response_code(401);
  echo json_encode(["ok"=>false,"error"=>"NOT_LOGGED_IN"], JSON_UNESCAPED_UNICODE);
  exit;
}
// Same role boundary my_courses.php itself enforces -- never trust that
// the page being protected implies the API is too.
if (($_SESSION["role"] ?? "") !== "student") {
  http_response_code(403);
  echo json_encode(["ok"=>false,"error"=>"FORBIDDEN_ROLE"], JSON_UNESCAPED_UNICODE);
  exit;
}

$user_id = (int)$_SESSION["user_id"];

// جيب الـ path المختار للطالب
$st = $conn->prepare("SELECT path_id FROM user_selected_path WHERE user_id=? LIMIT 1");
if (!$st) {
  http_response_code(500);
  echo json_encode(["ok"=>false,"error"=>"QUERY_PREPARE_FAILED"], JSON_UNESCAPED_UNICODE);
  exit;
}
$st->bind_param("i", $user_id);
$st->execute();
$row = $st->get_result()->fetch_assoc();
$st->close();

$path_id = (int)($row["path_id"] ?? 0);

$base = ((!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") ? "https" : "http")
      . "://" . ($_SERVER["HTTP_HOST"] ?? "localhost") . "/utbn-backend/";

if ($path_id <= 0) {
  echo json_encode(["ok"=>true, "items"=>[], "note"=>"NO_SELECTED_PATH"], JSON_UNESCAPED_UNICODE);
  exit;
}

// تأكد الجداول موجودة (نفس الجداول اللي بينشئها partner_video_quiz_save.php
// و partner_video_submit.php -- CREATE TABLE IF NOT EXISTS بس، ما بيمسح شي)
$conn->query("CREATE TABLE IF NOT EXISTS partner_video_quizzes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  partner_user_id INT UNSIGNED NOT NULL,
  partner_video_id INT UNSIGNED NOT NULL,
  quiz_json MEDIUMTEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pvq_video (partner_video_id),
  KEY idx_pvq_partner_video (partner_user_id, partner_video_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$conn->query("CREATE TABLE IF NOT EXISTS partner_video_submissions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  partner_video_id INT UNSIGNED NOT NULL,
  student_user_id INT UNSIGNED NOT NULL,
  answers_json MEDIUMTEXT NOT NULL,
  score INT NOT NULL DEFAULT 0,
  total INT NOT NULL DEFAULT 0,
  submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_video_student (partner_video_id, student_user_id),
  KEY idx_video (partner_video_id),
  KEY idx_student (student_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

// جيب الـ playlists المرتبطة بالـ path + احسب التقدم.
// فيديو "مكتمل" = تمت مشاهدته (student_video_progress.completed، نفس قاعدة
// الـ 50% الموجودة أصلاً) وإذا كان عنده كويز، لازم يكون الطالب سلّمه كمان
// (partner_video_submissions) -- فيديو بدون كويز يكتفي بالمشاهدة.
$sql = "
SELECT
  p.id AS playlist_id,
  p.name AS playlist_name,
  p.course_name,
  p.difficulty,
  p.coin_pool,
  p.published_at,
  p.cover_path,
  COALESCE(u.full_name, 'qoyn') AS partner_name,

  COUNT(DISTINCT v.id) AS total_videos,
  COUNT(DISTINCT CASE
    WHEN svp.completed = 1
     AND (pvq.partner_video_id IS NULL OR pvs.id IS NOT NULL)
    THEN v.id
  END) AS completed_videos

FROM partner_playlists p
JOIN users u ON u.id = p.partner_user_id
LEFT JOIN partner_videos v
  ON v.playlist_id = p.id
LEFT JOIN student_video_progress svp
  ON svp.video_id = v.id
 AND svp.user_id = ?
LEFT JOIN partner_video_quizzes pvq
  ON pvq.partner_video_id = v.id
LEFT JOIN partner_video_submissions pvs
  ON pvs.partner_video_id = v.id
 AND pvs.student_user_id = ?

WHERE p.is_published = 1
  AND COALESCE(p.source_path_id, p.path_id) = ?

GROUP BY
  p.id, p.name, p.course_name, p.difficulty, p.coin_pool, p.published_at, p.cover_path, u.full_name

ORDER BY p.published_at DESC, p.id DESC
LIMIT 50
";

$st2 = $conn->prepare($sql);
if (!$st2) {
  http_response_code(500);
  echo json_encode(["ok"=>false,"error"=>"QUERY_PREPARE_FAILED"], JSON_UNESCAPED_UNICODE);
  exit;
}
$st2->bind_param("iii", $user_id, $user_id, $path_id);
$st2->execute();
$rs = $st2->get_result();

$items = [];

while ($r = $rs->fetch_assoc()) {
  $cover_path = str_replace("\\", "/", (string)($r["cover_path"] ?? ""));
  $cover_path = trim($cover_path);
  $cover_url  = $cover_path !== "" ? $base . ltrim($cover_path, "/") : "";

  $total_videos = (int)($r["total_videos"] ?? 0);
  $completed_videos = (int)($r["completed_videos"] ?? 0);

  $progress_percent = 0;
  if ($total_videos > 0) {
    $progress_percent = (int)round(($completed_videos / $total_videos) * 100);
  }

  if ($progress_percent < 0) $progress_percent = 0;
  if ($progress_percent > 100) $progress_percent = 100;

  $items[] = [
    "playlist_id"       => (int)$r["playlist_id"],
    "playlist_name"     => (string)$r["playlist_name"],
    "course_name"       => (string)($r["course_name"] ?? ""),
    "difficulty"        => (int)($r["difficulty"] ?? 0),
    "coin_pool"         => (int)($r["coin_pool"] ?? 0),
    "published_at"      => (string)($r["published_at"] ?? ""),
    "partner_name"      => (string)($r["partner_name"] ?? "qoyn"),
    "cover_path"        => $cover_path,
    "cover_url"         => $cover_url,
    "total_videos"      => $total_videos,
    "completed_videos"  => $completed_videos,
    "progress_percent"  => $progress_percent
  ];
}
$st2->close();

echo json_encode(["ok"=>true, "items"=>$items], JSON_UNESCAPED_UNICODE);
exit;