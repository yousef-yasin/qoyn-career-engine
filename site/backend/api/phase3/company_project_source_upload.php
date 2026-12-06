<?php
// utbn-backend/api/phase3/company_project_source_upload.php
//
// Upload an optional project source file (spec section 6: PDF/DOCX/TXT).
// Validation mirrors the existing api/admin_company_profile_pdf_upload.php
// pattern (extension + real MIME sniff + magic bytes + size cap + a
// server-generated filename only, never the client-supplied original name)
// -- no new upload convention introduced. Text extraction reuses the
// EXISTING ai-service /company_profile/extract_pdf_text endpoint (PyMuPDF)
// for PDFs; DOCX/TXT are read directly (no external AI call needed for
// those simpler formats).
require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../csrf.php";
require_once __DIR__ . "/../../lib/service_urls.php";

$company_id = require_partner_company_id();
csrf_verify_request();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}

$project_id = (int)($_POST["project_id"] ?? 0);
if ($project_id <= 0) json_out(["ok" => false, "error" => "MISSING_PROJECT_ID"], 400);

$stmt = $conn->prepare("SELECT id FROM partner_phase3_projects WHERE id = ? AND company_id = ? LIMIT 1");
$stmt->bind_param("ii", $project_id, $company_id);
$stmt->execute();
if (!$stmt->get_result()->fetch_assoc()) {
  json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);
}

if (!isset($_FILES["file"])) {
  json_out(["ok" => false, "error" => "FILE_REQUIRED"], 400);
}
$file = $_FILES["file"];
if (($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
  json_out(["ok" => false, "error" => "UPLOAD_ERROR"], 400);
}

$maxBytes = 10 * 1024 * 1024; // 10MB, same cap as the rest of this codebase's upload endpoints
$size = (int)($file["size"] ?? 0);
if ($size <= 0) json_out(["ok" => false, "error" => "EMPTY_FILE"], 400);
if ($size > $maxBytes) json_out(["ok" => false, "error" => "FILE_TOO_LARGE"], 400);

$ext = strtolower(pathinfo((string)($file["name"] ?? ""), PATHINFO_EXTENSION));
$allowedExt = ["pdf", "docx", "txt"];
if (!in_array($ext, $allowedExt, true)) {
  json_out(["ok" => false, "error" => "INVALID_FILE_TYPE"], 400);
}

$tmpName = (string)$file["tmp_name"];
$mime = (string)@mime_content_type($tmpName);
$allowedMime = [
  "pdf"  => ["application/pdf"],
  "docx" => ["application/vnd.openxmlformats-officedocument.wordprocessingml.document", "application/zip"],
  "txt"  => ["text/plain", "text/plain; charset=us-ascii"],
];
$mimeOk = in_array($mime, $allowedMime[$ext] ?? [], true);
if (!$mimeOk) {
  json_out(["ok" => false, "error" => "INVALID_FILE_TYPE"], 400);
}
// Magic-byte belt-and-suspenders, same discipline as admin_company_profile_pdf_upload.php.
if ($ext === "pdf") {
  $head = @file_get_contents($tmpName, false, null, 0, 5);
  if ($head !== "%PDF-") json_out(["ok" => false, "error" => "INVALID_FILE_TYPE"], 400);
}
if ($ext === "docx") { // docx is a real zip container
  $head = @file_get_contents($tmpName, false, null, 0, 4);
  if ($head !== "PK\x03\x04") json_out(["ok" => false, "error" => "INVALID_FILE_TYPE"], 400);
}

$uploadDir = dirname(__DIR__, 2) . "/uploads/phase3_luma_sources";
if (!is_dir($uploadDir)) @mkdir($uploadDir, 0777, true);

// Server-generated filename only -- no path-traversal surface, never the
// client-supplied original name (kept only as display metadata below).
$newName = "proj{$project_id}_" . time() . "_" . bin2hex(random_bytes(6)) . "." . $ext;
$destAbs = $uploadDir . "/" . $newName;
$destRel = "uploads/phase3_luma_sources/" . $newName;

if (!move_uploaded_file($tmpName, $destAbs)) {
  json_out(["ok" => false, "error" => "MOVE_UPLOAD_FAILED"], 500);
}
$hash = hash_file("sha256", $destAbs);
$originalName = mb_substr(basename((string)($file["name"] ?? "file")), 0, 255);
$userId = (int)($_SESSION["user_id"] ?? 0);

$insSrc = $conn->prepare("
  INSERT INTO phase3_luma_sources (project_id, original_name, file_path, mime, size, sha256_hash, extraction_status, uploaded_by_user_id)
  VALUES (?, ?, ?, ?, ?, ?, 'PENDING', ?)
");
$insSrc->bind_param("isssisi", $project_id, $originalName, $destRel, $mime, $size, $hash, $userId);
$insSrc->execute();
$sourceId = (int)$conn->insert_id;

// ---- Extraction ----
$extractedText = null;
$extractError = null;

if ($ext === "pdf") {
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

  $data = json_decode((string)$response, true);
  if ($curlError || !is_array($data) || $httpCode !== 200 || empty($data["ok"])) {
    $extractError = is_array($data) ? (string)($data["error"] ?? "PDF_UNREADABLE") : "AI_TIMEOUT";
  } else {
    $extractedText = (string)($data["text"] ?? "");
  }
} elseif ($ext === "txt") {
  $extractedText = (string)@file_get_contents($destAbs);
  if ($extractedText === false) { $extractedText = null; $extractError = "TXT_UNREADABLE"; }
} elseif ($ext === "docx") {
  // DOCX is a zip of XML parts -- extract word/document.xml's text nodes
  // directly (no extra library needed, same "reuse what already runs"
  // spirit as PyMuPDF for PDFs).
  $zip = new ZipArchive();
  if ($zip->open($destAbs) === true) {
    $xml = $zip->getFromName("word/document.xml");
    $zip->close();
    if ($xml !== false) {
      $text = preg_replace('/<w:p[ >]/', "\n", $xml);
      $text = strip_tags((string)$text);
      $extractedText = trim(html_entity_decode((string)$text, ENT_QUOTES, "UTF-8"));
    } else {
      $extractError = "DOCX_UNREADABLE";
    }
  } else {
    $extractError = "DOCX_UNREADABLE";
  }
}

if ($extractedText !== null && trim($extractedText) !== "") {
  $upd = $conn->prepare("UPDATE phase3_luma_sources SET extraction_status = 'DONE', extracted_text = ? WHERE id = ?");
  $upd->bind_param("si", $extractedText, $sourceId);
  $upd->execute();
} else {
  $err = $extractError ?? "EMPTY_EXTRACTION";
  $upd = $conn->prepare("UPDATE phase3_luma_sources SET extraction_status = 'FAILED', extraction_error = ? WHERE id = ?");
  $upd->bind_param("si", $err, $sourceId);
  $upd->execute();
}

json_out([
  "ok" => true,
  "source_id" => $sourceId,
  "original_name" => $originalName,
  "extraction_status" => $extractedText !== null && trim($extractedText) !== "" ? "DONE" : "FAILED",
]);
