<?php
// Security hardening (docs/security/security-audit.md, Finding 5): gated
// wrapper around the generated spec (openapi.data.json, written by
// tools/generate_openapi.php) -- the raw file is no longer directly
// web-servable (see this directory's .htaccess), so this is now the only
// way to fetch it, same admin gate as index.php.
require_once __DIR__ . "/../require_admin.php";

header("Content-Type: application/json; charset=utf-8");
$specPath = __DIR__ . "/openapi.data.json";
if (!is_file($specPath)) {
  http_response_code(404);
  echo json_encode(["ok" => false, "error" => "SPEC_NOT_GENERATED"], JSON_UNESCAPED_UNICODE);
  exit;
}
readfile($specPath);
