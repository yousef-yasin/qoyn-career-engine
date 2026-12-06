<?php
// utbn-backend/api/admin_company_profile_pdf_upload.php
//
// Admin uploads a company's full profile PDF (identified by the company's
// EXACT existing email) -- AI extracts a structured profile from it and
// saves it directly to that company's account. Replaces manual company
// profile entry (see company_dashboard.php, now read-only).
//
// Validation mirrors the existing company_logo_upload.php /
// api/attachments/upload.php pattern (extension + real MIME sniff + size
// cap) -- no new upload convention introduced. Auth/CSRF skeleton mirrors
// admin_content_upload_image.php, the codebase's own established
// admin-upload template.
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/require_admin.php";
require_once __DIR__ . "/csrf.php";
require_once __DIR__ . "/../lib/service_urls.php";
require_once __DIR__ . "/../lib/company_profile_pdf_extraction.php";
header("Content-Type: application/json; charset=utf-8");

csrf_verify_request();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}

$email = trim((string)($_POST["email"] ?? ""));
if ($email === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
  json_out(["ok" => false, "error" => "INVALID_EMAIL"], 422);
}

// Never trust a client-supplied company id -- the admin identifies the
// company by email only; the real company_id is resolved server-side.
$stmt = $conn->prepare("SELECT id, company_name FROM partners WHERE email = ? LIMIT 1");
if (!$stmt) {
  error_log("[admin_company_profile_pdf_upload.php] PREPARE_FAILED: " . $conn->error);
  json_out(["ok" => false, "error" => "PREPARE_FAILED"], 500);
}
$stmt->bind_param("s", $email);
$stmt->execute();
$partner = $stmt->get_result()->fetch_assoc();
if (!$partner) {
  json_out(["ok" => false, "error" => "COMPANY_NOT_FOUND"], 404);
}
$companyId = (int)$partner["id"];
$companyName = (string)$partner["company_name"];

if (!isset($_FILES["pdf"])) {
  json_out(["ok" => false, "error" => "PDF_FILE_REQUIRED"], 400);
}

$file = $_FILES["pdf"];
if (($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
  json_out(["ok" => false, "error" => "UPLOAD_ERROR"], 400);
}

$maxBytes = 10 * 1024 * 1024; // 10MB, same cap as api/attachments/upload.php
$size = (int)($file["size"] ?? 0);
if ($size <= 0) {
  json_out(["ok" => false, "error" => "EMPTY_FILE"], 400);
}
if ($size > $maxBytes) {
  json_out(["ok" => false, "error" => "FILE_TOO_LARGE"], 400);
}

$ext = strtolower(pathinfo((string)($file["name"] ?? ""), PATHINFO_EXTENSION));
if ($ext !== "pdf") {
  json_out(["ok" => false, "error" => "INVALID_FILE_TYPE"], 400);
}

$tmpName = (string)$file["tmp_name"];
$mime = @mime_content_type($tmpName);
if ($mime !== "application/pdf") {
  json_out(["ok" => false, "error" => "INVALID_FILE_TYPE"], 400);
}
// Magic-byte check (belt-and-suspenders alongside mime_content_type()):
// a genuine PDF always starts with "%PDF-".
$head = @file_get_contents($tmpName, false, null, 0, 5);
if ($head !== "%PDF-") {
  json_out(["ok" => false, "error" => "INVALID_FILE_TYPE"], 400);
}

$uploadDir = dirname(__DIR__) . "/uploads/company_profile_pdfs";
if (!is_dir($uploadDir)) {
  mkdir($uploadDir, 0777, true);
}

// Server-generated filename only -- never derived from the client-supplied
// original name -- so there is no path-traversal surface here at all.
$newName = "company_{$companyId}_" . time() . "_" . bin2hex(random_bytes(4)) . ".pdf";
$destAbs = $uploadDir . "/" . $newName;
$destRel = "uploads/company_profile_pdfs/" . $newName;

if (!move_uploaded_file($tmpName, $destAbs)) {
  json_out(["ok" => false, "error" => "MOVE_UPLOAD_FAILED"], 500);
}

// ---- Extract text via the AI service (reuses the existing PyMuPDF path,
// same "PHP passes a server-local path" convention job_simulator_analyze.php
// already uses -- no PDF bytes travel over this call). ----
$ch = curl_init(qoyne_ai_base_url() . "/company_profile/extract_pdf_text");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 60);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(["pdf_path" => $destAbs]));
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($curlError || !$response) {
  error_log("[admin_company_profile_pdf_upload.php] AI_TIMEOUT: " . $curlError);
  $updFail = $conn->prepare("UPDATE partners SET profile_ai_status='failed', profile_ai_error='AI_TIMEOUT' WHERE id=?");
  $updFail->bind_param("i", $companyId);
  $updFail->execute();
  json_out(["ok" => false, "error" => "AI_TIMEOUT", "company_name" => $companyName], 502);
}

$extractData = json_decode($response, true);
if (!is_array($extractData) || $httpCode !== 200 || empty($extractData["ok"]) || empty($extractData["text"])) {
  $errCode = is_array($extractData) ? (string)($extractData["error"] ?? "PDF_UNREADABLE") : "PDF_UNREADABLE";
  error_log("[admin_company_profile_pdf_upload.php] {$errCode}, raw=" . substr((string)$response, 0, 300));
  $updFail = $conn->prepare("UPDATE partners SET profile_ai_status='failed', profile_ai_error=? WHERE id=?");
  $updFail->bind_param("si", $errCode, $companyId);
  $updFail->execute();
  json_out(["ok" => false, "error" => $errCode, "company_name" => $companyName], 422);
}

$pdfText = (string)$extractData["text"];

// Only now, after extraction has succeeded, point profile_pdf_path at the
// newly uploaded file -- if extraction/persist fails below, the prior
// (working) PDF reference and prior profile data are left completely
// untouched (no half-written state).
[$status, $body] = qoyne_run_company_profile_pdf_extraction($conn, $companyId, $pdfText);

if ($status === 200) {
  $updPath = $conn->prepare("UPDATE partners SET profile_pdf_path=? WHERE id=?");
  $updPath->bind_param("si", $destRel, $companyId);
  $updPath->execute();
}

$body["company_id"] = $companyId;
$body["company_name"] = $companyName;
json_out($body, $status);
