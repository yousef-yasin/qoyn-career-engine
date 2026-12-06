<?php
// utbn-backend/api/phase3/github_oauth_start.php
//
// Phase 3.9 — step 1 of student GitHub account connection. Redirects the
// browser to GitHub's own OAuth authorize page for the SAME GitHub App
// lib/github_app_client.php already uses for repo/branch/PR creation (per
// the approved plan: one App, not a second standalone OAuth App). Never
// touches any repo — this flow only proves the student owns the GitHub
// login they're connecting (see qoyne_github_oauth_exchange_code()'s own
// doc comment in lib/github_app_client.php).

require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../../lib/github_app_client.php";

require_student();
$student_id = (int)($_SESSION["user_id"] ?? 0);

if (!qoyne_github_oauth_configured()) {
  json_out([
    "ok" => false,
    "error" => "GITHUB_OAUTH_NOT_CONFIGURED",
    "message" => "GitHub OAuth is not configured yet. Set GITHUB_APP_CLIENT_ID and GITHUB_APP_CLIENT_SECRET in .env (same GitHub App used for repo scaffolding)."
  ], 409);
}

// CSRF-bound state: a random value tied to this exact session, checked
// again in github_oauth_callback.php before any token exchange happens —
// standard OAuth state-parameter protection against a forged callback.
$state = bin2hex(random_bytes(24));
$_SESSION["github_oauth_state"] = $state;
$_SESSION["github_oauth_state_student_id"] = $student_id;

$env = qoyne_github_parsed_env();
$base_url = rtrim((string)($env["APP_BASE_URL"] ?? ""), "/");
if ($base_url === "") {
  $secure = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off");
  $base_url = ($secure ? "https" : "http") . "://localhost";
}
$redirectUri = $base_url . "/utbn-backend/api/phase3/github_oauth_callback.php";

$authorizeUrl = qoyne_github_oauth_authorize_url($state, $redirectUri);

header("Location: " . $authorizeUrl);
exit;
