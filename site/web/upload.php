<?php
require_once __DIR__ . "/includes/auth.php";

$email = $_SESSION['email'] ?? '';
if (!$email) { header("Location: login.html"); exit; }

// Security hardening (QOYN Security Audit - Finding L6): this page had no
// CSRF check at all. csrf_verify_request() accepts either the X-CSRF-Token
// header (fetch()-based callers) or a csrf_token POST field (classic
// multipart form submissions, which cannot set a custom header) -- see
// utbn-backend/api/csrf.php. No live frontend caller of this endpoint
// currently exists in utbn-web (verified via a repo-wide search), so this
// hardening applies defensively for whenever one is added.
require_once __DIR__ . "/../utbn-backend/api/csrf.php";
csrf_verify_request();

$type = $_POST['type'] ?? '';
$allowed = ['tree','courses','certs'];
if (!in_array($type, $allowed)) die("نوع غير صحيح");

if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
  header("Location: index.php");
  exit;
}

$ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
$okExt = ['jpg','jpeg','png','webp'];
if (!in_array($ext, $okExt)) die("ارفع صورة فقط (jpg/png/webp)");

// Security hardening (QOYN Security Audit - Finding L6): the extension
// check alone never verified size or that the content is actually a
// decodable image. Mirror the same size-cap + getimagesize() pattern
// already used in portfolio_upload_avatar.php / company_logo_upload.php.
$maxBytes = 3 * 1024 * 1024; // 3MB, same cap as the sibling image-upload endpoints
if ((int)($_FILES['image']['size'] ?? 0) > $maxBytes) die("الصورة كبيرة جدًا (الحد الأقصى 3 ميغابايت)");
if (@getimagesize($_FILES['image']['tmp_name']) === false) die("الملف ليس صورة صالحة");

$uploadsDir = __DIR__ . "/uploads";
if (!is_dir($uploadsDir)) mkdir($uploadsDir, 0755, true);

$filename = md5($email) . "_" . $type . ".jpg";
$target = $uploadsDir . "/" . $filename;

move_uploaded_file($_FILES['image']['tmp_name'], $target);

header("Location: index.php");
exit;
