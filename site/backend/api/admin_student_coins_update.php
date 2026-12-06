<?php
// utbn-backend/api/admin_student_coins_update.php
//
// Admin-only: set a student's coin balance (users.coins) directly, from the
// dashboard.php "Manage Student Coins" section. Writes ONLY users.coins for
// a role='student' row -- no reward rows, no phase field. The student's
// phase is not stored anywhere: the existing student-facing logic derives
// it from users.coins (coins.php -> index.php), so it follows the new
// balance automatically.
//
// Auth/CSRF: same server-side admin gate as the other admin_*.php
// endpoints (require_admin.php -> 401/403) + csrf_verify_request().
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/require_admin.php";
require_once __DIR__ . "/csrf.php";
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}
csrf_verify_request();

$studentId = (int)($_POST["student_id"] ?? 0);
$coinsRaw = trim((string)($_POST["coins"] ?? ""));
// Whole, non-negative number that fits users.coins (signed INT).
if ($studentId <= 0 || !preg_match('/^\d{1,10}$/', $coinsRaw) || (int)$coinsRaw > 2147483647) {
  json_out(["ok" => false, "error" => "INVALID_INPUT"], 400);
}
$coins = (int)$coinsRaw;

$check = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'student' LIMIT 1");
$check->bind_param("i", $studentId);
$check->execute();
if (!$check->get_result()->fetch_assoc()) {
  json_out(["ok" => false, "error" => "STUDENT_NOT_FOUND"], 404);
}

$upd = $conn->prepare("UPDATE users SET coins = ? WHERE id = ? AND role = 'student'");
$upd->bind_param("ii", $coins, $studentId);
if (!$upd->execute()) {
  error_log("[admin_student_coins_update.php] DB_ERROR: " . $upd->error);
  json_out(["ok" => false, "error" => "DB_ERROR"], 500);
}

json_out(["ok" => true, "student_id" => $studentId, "coins" => $coins]);
