<?php
// utbn-backend/api/company_phase2_download.php
// Security hardening (QOYN Security Audit - Finding M1): session is
// started by db.php below (hardened: SameSite=Lax, HttpOnly,
// secure-when-HTTPS) -- starting it here first would make db.php's own
// PHP_SESSION_NONE guard see an already-active session and silently skip
// that hardening, same fix already applied to phase2_submit_project.php.

$try = [__DIR__."/db.php", __DIR__."/../db.php", __DIR__."/../config/db.php", __DIR__."/../includes/db.php"];
$found = null;
foreach ($try as $p) { if (file_exists($p)) { $found = $p; break; } }
if (!$found) { http_response_code(500); echo "DB_FILE_NOT_FOUND"; exit; }
require_once $found;

if (!isset($_SESSION["user_id"])) { http_response_code(401); echo "NOT_LOGGED_IN"; exit; }
if (($_SESSION["role"] ?? "") !== "partner") { http_response_code(403); echo "FORBIDDEN"; exit; }

$submission_id = (int)($_GET["submission_id"] ?? 0);
if ($submission_id <= 0) { http_response_code(400); echo "MISSING_SUBMISSION_ID"; exit; }

$st = $conn->prepare("SELECT artifact_zip, project_id FROM phase2_submissions WHERE id=? LIMIT 1");
$st->bind_param("i", $submission_id);
$st->execute();
$row = $st->get_result()->fetch_assoc();
$st->close();

// Only partners allowed to review this project may download it
// (lib/phase2_review_access.php). Same answer for "not yours" and
// "does not exist", so submission ids cannot be probed.
require_once __DIR__ . "/../lib/phase2_review_access.php";
if (!$row || !qoyne_phase2_company_can_review($conn, qoyne_phase2_session_company_id($conn), (int)$row["project_id"])) {
  http_response_code(404); echo "NOT_FOUND"; exit;
}

$rel = (string)($row["artifact_zip"] ?? "");
if ($rel === "") { http_response_code(404); echo "NO_ZIP"; exit; }

// ✅ حول النسبي لمسار فعلي داخل المشروع
$base = realpath(__DIR__ . "/.."); // utbn-backend
$full = realpath($base . $rel);
if (!$full || !file_exists($full)) { http_response_code(404); echo "FILE_NOT_FOUND"; exit; }

// ✅ حماية: لازم يكون داخل uploads
$uploads = realpath($base . "/uploads");
if (!$uploads || strpos($full, $uploads) !== 0) { http_response_code(403); echo "INVALID_PATH"; exit; }

header("Content-Type: application/zip");
header('Content-Disposition: attachment; filename="submission_'.$submission_id.'.zip"');
header("Content-Length: " . filesize($full));
readfile($full);
exit;