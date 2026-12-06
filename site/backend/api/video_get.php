<?php
require __DIR__ . "/db.php";
require_login();

$user_id = (int)$_SESSION["user_id"];
$video_id = (int)($_GET["video_id"] ?? 0);
if ($video_id <= 0) json_out(["error"=>"MISSING_VIDEO_ID"], 400);

// is_paid/video_url don't exist on the current videos table (see
// api/course_detail.php's own note -- no paid-content/subscriptions
// concept exists in the current schema); youtube_id is the real column,
// and video_url is rebuilt from it in the exact embed-URL format this
// table originally stored directly (seed.sql), so the frontend iframe
// code needs no change.
$stmt = $conn->prepare("SELECT v.id, v.title, v.youtube_id, v.training_id,
                               t.coin_reward
                        FROM videos v
                        JOIN trainings t ON t.id = v.training_id
                        WHERE v.id=? LIMIT 1");
$stmt->bind_param("i", $video_id);
$stmt->execute();
$v = $stmt->get_result()->fetch_assoc();
if (!$v) json_out(["error"=>"VIDEO_NOT_FOUND"], 404);

json_out([
  "id" => (int)$v["id"],
  "title" => $v["title"],
  "video_url" => $v["youtube_id"] ? ("https://www.youtube.com/embed/" . $v["youtube_id"]) : null,
  "training_id" => (int)$v["training_id"],
]);
