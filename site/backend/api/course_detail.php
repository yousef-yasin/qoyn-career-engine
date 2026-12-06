<?php
require __DIR__ . "/db.php";

if (!isset($_SESSION["user_id"]) || !isset($_SESSION["role"]) || $_SESSION["role"] !== "student") {
  json_out(["error" => "FORBIDDEN"], 403);
}

$user_id = (int)$_SESSION["user_id"];
$course_id = (int)($_GET["course_id"] ?? 0);
if ($course_id <= 0) json_out(["error"=>"MISSING_COURSE_ID"], 400);

// course
$stmt = $conn->prepare("SELECT id, title, description FROM courses WHERE id=? LIMIT 1");
$stmt->bind_param("i", $course_id);
$stmt->execute();
$course = $stmt->get_result()->fetch_assoc();
if (!$course) json_out(["error"=>"COURSE_NOT_FOUND"],404);

// subscription status -- the subscriptions table doesn't exist in the
// current schema (no subscription system has been built yet); a paid
// video is honestly always locked rather than crashing the whole page.
$sub_active = false;
$hasSubscriptions = $conn->query("SHOW TABLES LIKE 'subscriptions'");
if ($hasSubscriptions && $hasSubscriptions->num_rows > 0) {
  $subStmt = $conn->prepare("SELECT status, end_at FROM subscriptions WHERE user_id=? ORDER BY id DESC LIMIT 1");
  $subStmt->bind_param("i", $user_id);
  $subStmt->execute();
  $sub = $subStmt->get_result()->fetch_assoc();
  if ($sub && $sub["status"] === "active") {
    if (!$sub["end_at"] || strtotime($sub["end_at"]) >= time()) $sub_active = true;
  }
}

$stmtT = $conn->prepare("SELECT id, title, description, coin_reward, sort_order FROM trainings WHERE course_id=? ORDER BY sort_order ASC, id ASC");
$stmtT->bind_param("i", $course_id);
$stmtT->execute();
$tres = $stmtT->get_result();

$trainings = [];
while ($t = $tres->fetch_assoc()) {
  $tid = (int)$t["id"];

  // is_paid/video_url don't exist on this legacy videos table (this
  // course-viewing subsystem has no paid-content concept in the current
  // schema, matching the absent subscriptions table above); youtube_id is
  // the real column. video_progress is a differently-keyed table owned by
  // the separate, modern partner-playlist video system (video_id there is
  // that system's own id, not this table's row id) -- deliberately not
  // cross-joined here rather than guessing a wrong match; watched simply
  // isn't tracked for this legacy video list.
  $vstmt = $conn->prepare("SELECT id, title, youtube_id, sort_order FROM videos WHERE training_id=? ORDER BY sort_order ASC, id ASC");
  $vstmt->bind_param("i", $tid);
  $vstmt->execute();
  $vres = $vstmt->get_result();

  $videos = [];
  while ($v = $vres->fetch_assoc()) {
    $videos[] = [
      "id" => (int)$v["id"],
      "title" => $v["title"],
      "youtube_id" => $v["youtube_id"],
      "is_paid" => false,
      "locked" => false,
      "watched" => false
    ];
  }

  // quizzes / quiz_submissions don't exist in the current schema (that
  // course-quiz system was superseded by the video-quiz feature,
  // video_quiz_cache / api/video_quiz.php) -- no quiz for any training
  // rather than crashing the whole course page.
  $quiz_summary = null;
  $hasQuizzes = $conn->query("SHOW TABLES LIKE 'quizzes'");
  if ($hasQuizzes && $hasQuizzes->num_rows > 0) {
    $qstmt = $conn->prepare("SELECT id, title, pass_score FROM quizzes WHERE training_id=? LIMIT 1");
    $qstmt->bind_param("i", $tid);
    $qstmt->execute();
    $quiz = $qstmt->get_result()->fetch_assoc();
    if ($quiz) {
      $qid = (int)$quiz["id"];
      $sstmt = $conn->prepare("SELECT score, passed, submitted_at FROM quiz_submissions WHERE user_id=? AND quiz_id=? ORDER BY id DESC LIMIT 1");
      $sstmt->bind_param("ii", $user_id, $qid);
      $sstmt->execute();
      $subm = $sstmt->get_result()->fetch_assoc();

      $quiz_summary = [
        "id" => $qid,
        "title" => $quiz["title"],
        "pass_score" => (int)$quiz["pass_score"],
        "last_score" => $subm ? (int)$subm["score"] : null,
        "passed" => $subm ? ((int)$subm["passed"] === 1) : false
      ];
    }
  }

  $trainings[] = [
    "id" => $tid,
    "title" => $t["title"],
    "description" => $t["description"],
    "coin_reward" => (int)$t["coin_reward"],
    "videos" => $videos,
    "quiz" => $quiz_summary
  ];
}

json_out([
  "course" => $course,
  "subscription_active" => $sub_active,
  "trainings" => $trainings
]);