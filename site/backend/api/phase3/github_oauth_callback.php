<?php
// utbn-backend/api/phase3/github_oauth_callback.php
//
// Phase 3.9 — step 2 of student GitHub account connection. GitHub redirects
// the browser here with ?code=...&state=.... The state is checked against
// the exact value github_oauth_start.php stored in THIS session (standard
// OAuth CSRF protection — a forged callback with someone else's code, or a
// stale/replayed state, is rejected). The resulting user access token is
// used once inside qoyne_github_oauth_exchange_code() and never reaches
// this file, a session, or the frontend — only the verified login/id do.
//
// Phase 3.10 — this SAME file/URL is now also the callback for the
// company connection flow (company_github_oauth_start.php), rather than
// registering a second callback URL on GitHub's side. The two flows are
// told apart by session role + which state key is present, decided before
// either flow's own logic runs; each flow's own state check, upsert target,
// and redirect target are otherwise completely independent of the other's.

require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../../lib/github_app_client.php";

require_login();
$role = (string)($_SESSION["role"] ?? "");

function qoyne_github_oauth_redirect_back(string $status, string $page = "my_capstone.php", string $anchor = "github-workspace"): void {
  header("Location: /utbn-web/{$page}?github=" . rawurlencode($status) . "#{$anchor}");
  exit;
}

// Root cause of a real, live "state_mismatch" (found debugging Phase 3.9's
// GitHub connection): GitHub's own "Request user authorization (OAuth)
// during installation" App setting fires this SAME callback URL the moment
// anyone installs/updates the App on an org/account -- entirely independent
// of, and never preceded by, either flow's own *_oauth_start.php. That
// install-triggered ping is real, expected GitHub behavior, not a forged or
// stale request -- but it carries no state this server ever generated, so
// treating it through either state-comparison path below always fails and
// surfaces as a confusing error to whoever happened to be logged in.
// GitHub marks exactly this scenario with `setup_action` (+`installation_id`),
// query params a plain OAuth-authorize redirect never produces -- detecting
// it here and redirecting cleanly, BEFORE any state check, does not weaken
// state validation for a real connect attempt in any way: that path never
// has setup_action set, so it always still falls through to the exact same
// hash_equals() comparison as before.
if (isset($_GET["setup_action"])) {
  qoyne_github_oauth_redirect_back("app_installed");
}

$code = (string)($_GET["code"] ?? "");
$state = (string)($_GET["state"] ?? "");

if ($role === "partner") {
  $company_id = require_partner_company_id();

  $expectedState = (string)($_SESSION["company_github_oauth_state"] ?? "");
  $expectedCompanyId = (int)($_SESSION["company_github_oauth_state_company_id"] ?? 0);
  // One-time use: clear immediately so a replayed callback can never succeed twice.
  unset($_SESSION["company_github_oauth_state"], $_SESSION["company_github_oauth_state_company_id"]);

  if ($code === "" || $state === "" || $expectedState === "" || !hash_equals($expectedState, $state) || $expectedCompanyId !== $company_id) {
    error_log("[github_oauth_callback.php] COMPANY_STATE_MISMATCH for company_id={$company_id}");
    qoyne_github_oauth_redirect_back("state_mismatch", "company_reviews.php", "github-access");
  }

  $env = qoyne_github_parsed_env();
  $base_url = rtrim((string)($env["APP_BASE_URL"] ?? ""), "/");
  if ($base_url === "") {
    $secure = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off");
    $base_url = ($secure ? "https" : "http") . "://localhost";
  }
  $redirectUri = $base_url . "/utbn-backend/api/phase3/github_oauth_callback.php";

  $result = qoyne_github_oauth_exchange_code($code, $redirectUri);
  if (!($result["ok"] ?? false)) {
    error_log("[github_oauth_callback.php] COMPANY_OAUTH_EXCHANGE_FAILED: " . json_encode($result));
    qoyne_github_oauth_redirect_back("failed", "company_reviews.php", "github-access");
  }

  $ins = $conn->prepare("
    INSERT INTO partner_github_accounts (company_id, github_login, github_user_id)
    VALUES (?, ?, ?)
    ON DUPLICATE KEY UPDATE github_login = VALUES(github_login), github_user_id = VALUES(github_user_id)
  ");
  if (!$ins) {
    error_log("[github_oauth_callback.php] COMPANY_PREPARE_FAILED: " . $conn->error);
    qoyne_github_oauth_redirect_back("failed", "company_reviews.php", "github-access");
  }
  $ins->bind_param("isi", $company_id, $result["login"], $result["github_user_id"]);
  $ins->execute();
  $ins->close();

  qoyne_github_oauth_redirect_back("connected", "company_reviews.php", "github-access");
}

// --- Student flow (unchanged from Phase 3.9) ---
require_student();
$student_id = (int)($_SESSION["user_id"] ?? 0);

$expectedState = (string)($_SESSION["github_oauth_state"] ?? "");
$expectedStudentId = (int)($_SESSION["github_oauth_state_student_id"] ?? 0);

// One-time use: clear immediately so a replayed callback can never succeed twice.
unset($_SESSION["github_oauth_state"], $_SESSION["github_oauth_state_student_id"]);

if ($code === "" || $state === "" || $expectedState === "" || !hash_equals($expectedState, $state) || $expectedStudentId !== $student_id) {
  error_log("[github_oauth_callback.php] STATE_MISMATCH for student_id={$student_id}");
  qoyne_github_oauth_redirect_back("state_mismatch");
}

$env = qoyne_github_parsed_env();
$base_url = rtrim((string)($env["APP_BASE_URL"] ?? ""), "/");
if ($base_url === "") {
  $secure = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off");
  $base_url = ($secure ? "https" : "http") . "://localhost";
}
$redirectUri = $base_url . "/utbn-backend/api/phase3/github_oauth_callback.php";

$result = qoyne_github_oauth_exchange_code($code, $redirectUri);
if (!($result["ok"] ?? false)) {
  error_log("[github_oauth_callback.php] OAUTH_EXCHANGE_FAILED: " . json_encode($result));
  qoyne_github_oauth_redirect_back("failed");
}

$ins = $conn->prepare("
  INSERT INTO student_github_accounts (user_id, github_login, github_user_id)
  VALUES (?, ?, ?)
  ON DUPLICATE KEY UPDATE github_login = VALUES(github_login), github_user_id = VALUES(github_user_id)
");
if (!$ins) {
  error_log("[github_oauth_callback.php] PREPARE_FAILED: " . $conn->error);
  qoyne_github_oauth_redirect_back("failed");
}
$ins->bind_param("isi", $student_id, $result["login"], $result["github_user_id"]);
$ins->execute();
$ins->close();

qoyne_github_oauth_redirect_back("connected");
