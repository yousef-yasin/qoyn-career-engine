<?php
// utbn-backend/api/set_student_location.php
//
// Student's own governorate/area -- informational/display only (see
// lib/jordan_locations.php's docblock). Never consulted by Career Fit or
// any other matching logic to decide what appears for the student; saving
// or leaving this unset has no effect on results, only on what the UI can
// display back to the student.
// Security hardening (QOYN Security Audit - Finding M1): session is
// started by db.php below (hardened: SameSite=Lax, HttpOnly,
// secure-when-HTTPS) -- starting it here first would make db.php's own
// PHP_SESSION_NONE guard see an already-active session and silently skip
// that hardening, same fix already applied to phase2_submit_project.php.
header("Content-Type: application/json; charset=utf-8");

$try = [__DIR__."/db.php", __DIR__."/../db.php", __DIR__."/../config/db.php", __DIR__."/../includes/db.php"];
$found = null; foreach ($try as $p) { if (file_exists($p)) { $found = $p; break; } }
if (!$found) { http_response_code(500); echo json_encode(["ok"=>false,"error"=>"DB_FILE_NOT_FOUND"]); exit; }
require_once $found;
require_once __DIR__ . "/../lib/jordan_locations.php";

if (!isset($_SESSION["user_id"])) { http_response_code(401); echo json_encode(["ok"=>false,"error"=>"NOT_LOGGED_IN"]); exit; }

// Security hardening (QOYN Security Audit - Finding M2): form-reachable
// state-changing endpoint with no CSRF check. No live frontend caller
// currently exists for this endpoint, so this is a backend-only,
// zero-risk addition -- same existing X-CSRF-Token pattern used
// throughout this codebase (e.g. account_change_password.php).
require_once __DIR__ . "/csrf.php";
csrf_verify_request();

$user_id = (int)$_SESSION["user_id"];
$in = json_decode(file_get_contents("php://input"), true) ?: [];
$governorate = isset($in["governorate"]) ? trim((string)$in["governorate"]) : "";
$area = isset($in["area"]) ? trim((string)$in["area"]) : "";

if (!qoyne_jordan_location_is_valid($governorate, $area)) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "INVALID_LOCATION"], JSON_UNESCAPED_UNICODE);
  exit;
}
$areaValue = $area === "" ? null : $area;

$st = $conn->prepare("UPDATE users SET location_governorate = ?, location_area = ? WHERE id = ?");
$st->bind_param("ssi", $governorate, $areaValue, $user_id);
$ok = $st->execute();

echo json_encode(["ok" => $ok, "governorate" => $governorate, "area" => $areaValue], JSON_UNESCAPED_UNICODE);
