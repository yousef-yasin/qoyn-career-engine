<?php
// Security hardening (QOYN Security Audit - Finding M1): this endpoint
// never required any db.php at all, so there was no hardened bootstrap to
// silently bypass -- but the session cookie itself was still never
// hardened either. Use the same dedicated session bootstrap
// account_change_password.php uses.
require_once __DIR__ . "/session_bootstrap.php";
header("Content-Type: application/json; charset=utf-8");

if (!isset($_SESSION["user_id"])) {
  http_response_code(401);
  echo json_encode(["ok"=>false,"error"=>"NOT_LOGGED_IN"], JSON_UNESCAPED_UNICODE);
  exit;
}

// ✅ مؤقتاً: رجّع بدون اشتراك دائماً (لحد ما تجهز جدول الاشتراكات)
echo json_encode(["ok"=>true, "active"=>false], JSON_UNESCAPED_UNICODE);