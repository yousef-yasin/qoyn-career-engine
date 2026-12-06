<?php
// utbn-backend/api/phase3/company_github_oauth_start.php
//
// Phase 3.10 — step 1 of company GitHub connection. Same GitHub App, same
// OAuth mechanics as the student flow (qoyne_github_oauth_authorize_url()),
// deliberately reusing the SAME registered callback URL
// (github_oauth_callback.php) rather than requiring a second callback URL
// to be registered on GitHub's side — the two flows are told apart there by
// which session state-key this file sets (company_github_oauth_state),
// never by a different redirect_uri.

require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../../lib/github_app_client.php";

$company_id = require_partner_company_id();

if (!qoyne_github_oauth_configured()) {
  json_out([
    "ok" => false,
    "error" => "GITHUB_OAUTH_NOT_CONFIGURED",
    "message" => "GitHub OAuth is not configured yet."
  ], 409);
}

// CSRF-bound state, same discipline as the student flow's own start.php.
$state = bin2hex(random_bytes(24));
$_SESSION["company_github_oauth_state"] = $state;
$_SESSION["company_github_oauth_state_company_id"] = $company_id;

$env = qoyne_github_parsed_env();
$base_url = rtrim((string)($env["APP_BASE_URL"] ?? ""), "/");
if ($base_url === "") {
  $secure = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off");
  $base_url = ($secure ? "https" : "http") . "://localhost";
}
// Same callback URL the student flow uses -- see this file's own header
// comment for why.
$redirectUri = $base_url . "/utbn-backend/api/phase3/github_oauth_callback.php";

$authorizeUrl = qoyne_github_oauth_authorize_url($state, $redirectUri);

header("Location: " . $authorizeUrl);
exit;
