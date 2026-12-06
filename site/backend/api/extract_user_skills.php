<?php
// Security hardening (QOYN Security Audit - Finding M1/M2): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/../config/db.php";
if (!isset($_SESSION["user_id"])) {
  http_response_code(401);
  echo json_encode(["ok"=>false,"error"=>"NOT_LOGGED_IN"]);
  exit;
}
$user_id = (int)$_SESSION["user_id"];

/**
 * 1) اجمع النص من عناوين + أوصاف الدورات
 */
$stmt = $conn->prepare("SELECT course_title, description FROM course_submissions WHERE user_id=?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$textParts = [];
foreach ($rows as $r) {
  $t = trim((string)($r["course_title"] ?? ""));
  $d = trim((string)($r["description"] ?? ""));
  if ($t !== "") $textParts[] = $t;
  if ($d !== "") $textParts[] = $d;
}

$fullText = mb_strtolower(implode(" . ", $textParts), "UTF-8");
if (trim($fullText) === "") {
  echo json_encode(["ok"=>false,"error"=>"NO_COURSE_TEXT"]);
  exit;
}

/**
 * 2) Keyword matching against ESCO skills (skill_name)
 *    - نبحث عن skills اللي اسمها موجود بالنص
 *    - عشان الأداء: نجيب فقط skills الطويلة/المفيدة
 */
$skills = [];
$res = $conn->query("SELECT id, skill_name FROM skills WHERE CHAR_LENGTH(skill_name) >= 5");
while ($s = $res->fetch_assoc()) {
  $name = mb_strtolower($s["skill_name"], "UTF-8");
  // match بسيط: وجود skill_name داخل النص
  if (mb_strpos($fullText, $name) !== false) {
    $skills[] = (int)$s["id"];
  }
}

/**
 * 3) خزّن النتائج في user_skills
 */
$inserted = 0;
if (!empty($skills)) {
  $ins = $conn->prepare("
    INSERT INTO user_skills (user_id, skill_id, source, confidence)
    VALUES (?, ?, 'keyword', 1)
    ON DUPLICATE KEY UPDATE confidence=GREATEST(confidence, VALUES(confidence))
  ");
  foreach ($skills as $skill_id) {
    $ins->bind_param("ii", $user_id, $skill_id);
    $ins->execute();
    $inserted += $ins->affected_rows ? 1 : 0;
  }
}

/**
 * Integration Phase 3 — "Skill added or removed" trigger. Only queued when
 * a skill row was actually inserted/updated, not on a run that matched
 * zero new skills. Queue-driven and non-blocking.
 */
if ($inserted > 0) {
  require_once __DIR__ . "/../lib/student_ai_pipeline.php";
  qoyne_enqueue_student_refresh($conn, $user_id, "skill_changed");
  qoyne_trigger_student_async_worker();
}

/**
 * 4) (اختياري) إذا النتائج قليلة، نرجع ok بس ونكمل Gemini بالمرحلة القادمة
 */
echo json_encode([
  "ok" => true,
  "matched_skills_count" => count($skills),
  "saved_count" => $inserted
], JSON_UNESCAPED_UNICODE);