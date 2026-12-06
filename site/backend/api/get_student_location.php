<?php
// utbn-backend/api/get_student_location.php
//
// Student's own stored governorate/area (informational only — see
// lib/jordan_locations.php) plus the shared taxonomy, for the Career Fit
// page's optional location widget.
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

$user_id = (int)$_SESSION["user_id"];
$st = $conn->prepare("SELECT location_governorate, location_area FROM users WHERE id = ? LIMIT 1");
$st->bind_param("i", $user_id);
$st->execute();
$row = $st->get_result()->fetch_assoc() ?: [];

echo json_encode([
  "ok" => true,
  "governorate" => $row["location_governorate"] ?? null,
  "area" => $row["location_area"] ?? null,
  "taxonomy" => QOYNE_JORDAN_LOCATIONS,
], JSON_UNESCAPED_UNICODE);
