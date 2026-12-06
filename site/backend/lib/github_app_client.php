<?php
/**
 * utbn-backend/lib/github_app_client.php
 *
 * Phase 3.4 — GitHub App/OAuth registration + repo-per-project scaffolding
 * ONLY (D3, APPROVED). PR/webhook/roster-attribution wiring is a later,
 * separately-scoped integration — nothing here calls a webhook receiver or
 * touches phase3_task_submissions.
 *
 * "Registration" itself (creating the GitHub App on github.com, installing
 * it on an org/account) is a one-time action that has to happen in a
 * browser on GitHub's own site by someone with access to the target GitHub
 * org — it cannot be done via an unauthenticated API call, so this file
 * cannot perform it. What this file provides is everything QOYN's backend
 * needs once that registration exists: JWT-based App authentication,
 * installation-token exchange, and repo creation, using only GitHub's
 * documented REST API (no SDK dependency, matching this codebase's
 * dependency-free lib/ convention — same reasoning as lib/mailer.php's
 * raw-SMTP approach).
 *
 * Config comes only from utbn-backend/.env:
 *   GITHUB_APP_ID                 - the App's numeric ID
 *   GITHUB_APP_PRIVATE_KEY_PATH   - absolute path to the App's .pem private key
 *   GITHUB_APP_INSTALLATION_ID    - numeric installation ID (App installed on the target org/account)
 *   GITHUB_APP_ORG                - org/account login to create repos under
 * None of these have a hardcoded fallback. qoyne_github_app_configured()
 * lets callers check before attempting anything, so a missing App
 * registration fails as a clear, expected "not configured yet" response
 * rather than a confusing API error.
 *
 * Tolerant KEY=VALUE .env parser -- deliberately not parse_ini_file() (see
 * lib/gemini_client.php's own copy for why). Kept as its own copy here
 * rather than requiring gemini_client.php, matching this codebase's
 * existing convention (lib/mailer.php does the same) since GitHub
 * integration and the Gemini client are unrelated features that happen to
 * both read .env.
 */

if (!function_exists("qoyne_github_parsed_env")) {
  function qoyne_github_parsed_env(): array {
    static $parsed = null;
    if ($parsed !== null) return $parsed;
    $parsed = [];

    $envPath = __DIR__ . "/../.env";
    if (!is_file($envPath)) return $parsed;

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!$lines) return $parsed;

    foreach ($lines as $line) {
      $line = trim($line);
      if ($line === "" || $line[0] === "#" || $line[0] === ";") continue;
      if (strpos($line, "=") === false) continue;

      [$key, $value] = explode("=", $line, 2);
      $key = trim($key);
      $value = trim($value);

      if (strlen($value) >= 2) {
        $first = $value[0];
        $last = $value[strlen($value) - 1];
        if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
          $value = substr($value, 1, -1);
        }
      }

      if ($key !== "") $parsed[$key] = $value;
    }

    return $parsed;
  }
}

function qoyne_github_app_configured(): bool {
  $env = qoyne_github_parsed_env();
  $appId = trim((string)($env["GITHUB_APP_ID"] ?? ""));
  $keyPath = trim((string)($env["GITHUB_APP_PRIVATE_KEY_PATH"] ?? ""));
  $installId = trim((string)($env["GITHUB_APP_INSTALLATION_ID"] ?? ""));
  $org = trim((string)($env["GITHUB_APP_ORG"] ?? ""));
  return $appId !== "" && $keyPath !== "" && is_file($keyPath) && $installId !== "" && $org !== "";
}

/**
 * Builds the short-lived App JWT GitHub's own documented flow requires to
 * authenticate as the App itself (docs.github.com/en/apps/creating-github-apps/authenticating-with-a-github-app/generating-a-json-web-token-jwt-for-a-github-app):
 * header.payload signed RS256 with the App's private key, iat/exp within a
 * 10-minute window, iss = the App ID. Base64url per RFC 7515, no padding.
 */
function qoyne_github_app_jwt(): array {
  $env = qoyne_github_parsed_env();
  $appId = trim((string)($env["GITHUB_APP_ID"] ?? ""));
  $keyPath = trim((string)($env["GITHUB_APP_PRIVATE_KEY_PATH"] ?? ""));
  if ($appId === "" || $keyPath === "" || !is_file($keyPath)) {
    return ["ok" => false, "error" => "GITHUB_APP_NOT_CONFIGURED"];
  }
  $privateKey = file_get_contents($keyPath);
  if ($privateKey === false) {
    return ["ok" => false, "error" => "PRIVATE_KEY_READ_FAILED"];
  }

  $b64url = fn(string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

  $now = time();
  $header = $b64url(json_encode(["alg" => "RS256", "typ" => "JWT"], JSON_UNESCAPED_SLASHES));
  $payload = $b64url(json_encode([
    "iat" => $now - 60,      // GitHub's own docs: back-date 60s to tolerate clock drift
    "exp" => $now + 540,     // max 10 minutes; stay under it
    // Root cause of a real "A JSON web token could not be decoded" failure
    // (found live, Phase 3.9 GitHub connection debugging): GitHub's JWT
    // parser requires `iss` as a JSON NUMBER. $appId is kept as a string
    // everywhere else in this file (env values are always strings), so
    // cast only at this one call site instead of changing that convention.
    "iss" => (int)$appId,
  ], JSON_UNESCAPED_SLASHES));

  $signingInput = "{$header}.{$payload}";
  $signature = "";
  $ok = openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);
  if (!$ok) {
    return ["ok" => false, "error" => "JWT_SIGNING_FAILED", "openssl_error" => openssl_error_string()];
  }

  return ["ok" => true, "jwt" => $signingInput . "." . $b64url($signature)];
}

/**
 * Exchanges the App JWT for a short-lived installation access token
 * (docs.github.com/en/rest/apps/apps#create-an-installation-access-token-for-an-app),
 * the token GitHub's API actually accepts for acting on the installation's
 * repos (creating a repo, pushing a branch, etc.).
 */
function qoyne_github_installation_token(): array {
  $jwtResult = qoyne_github_app_jwt();
  if (!($jwtResult["ok"] ?? false)) return $jwtResult;

  $env = qoyne_github_parsed_env();
  $installId = trim((string)($env["GITHUB_APP_INSTALLATION_ID"] ?? ""));
  if ($installId === "") return ["ok" => false, "error" => "GITHUB_APP_NOT_CONFIGURED"];

  $ch = curl_init("https://api.github.com/app/installations/{$installId}/access_tokens");
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => "",
    CURLOPT_HTTPHEADER => [
      "Authorization: Bearer " . $jwtResult["jwt"],
      "Accept: application/vnd.github+json",
      "X-GitHub-Api-Version: 2022-11-28",
      "User-Agent: QOYN-Phase3",
    ],
    CURLOPT_TIMEOUT => 20,
  ]);
  $raw = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err = curl_error($ch);
  curl_close($ch);

  if ($raw === false) return ["ok" => false, "error" => "CURL_ERROR", "detail" => $err];
  $json = json_decode($raw, true);
  if ($code !== 201 || !is_array($json) || !isset($json["token"])) {
    return ["ok" => false, "error" => "INSTALLATION_TOKEN_FAILED", "status" => $code, "response" => $json];
  }
  return ["ok" => true, "token" => $json["token"]];
}

/**
 * Phase 3.8 (D3, second half) — reads GITHUB_WEBHOOK_SECRET from the same
 * .env this file already parses. Empty/missing means the webhook receiver
 * is not configured yet -- treated the same "clear, expected not-configured
 * response" way qoyne_github_app_configured() already is, not silently
 * accepting unsigned requests.
 */
function qoyne_github_webhook_secret(): string {
  $env = qoyne_github_parsed_env();
  return trim((string)($env["GITHUB_WEBHOOK_SECRET"] ?? ""));
}

/**
 * Verifies a GitHub webhook delivery's HMAC-SHA256 signature
 * (docs.github.com/en/webhooks/using-webhooks/validating-webhook-deliveries):
 * X-Hub-Signature-256 = "sha256=" + hex HMAC-SHA256(rawBody, secret).
 * Fails closed -- an unconfigured secret or a missing/malformed header
 * verifies as false, never true, since this is the only thing standing
 * between the public webhook endpoint and a spoofed "PR merged" event
 * that would fabricate a student submission.
 */
function qoyne_github_verify_webhook_signature(string $rawBody, ?string $signatureHeader): bool {
  $secret = qoyne_github_webhook_secret();
  if ($secret === "" || !$signatureHeader) return false;

  $prefix = "sha256=";
  if (strpos($signatureHeader, $prefix) !== 0) return false;
  $provided = substr($signatureHeader, strlen($prefix));

  $expected = hash_hmac("sha256", $rawBody, $secret);
  return hash_equals($expected, $provided);
}

/**
 * Creates a branch pointed at the tip of $baseBranch -- "one branch per
 * task, named for the task code" per §2.7/§9. GitHub's Git Data API needs
 * the base branch's current commit SHA first (GET .../git/ref/heads/{base}),
 * then a new ref is just that same SHA under a new name (POST .../git/refs)
 * -- no working tree, no local git needed.
 */
function qoyne_github_create_branch(string $repoFullName, string $baseBranch, string $newBranch): array {
  $tokenResult = qoyne_github_installation_token();
  if (!($tokenResult["ok"] ?? false)) return $tokenResult;

  $headers = [
    "Authorization: Bearer " . $tokenResult["token"],
    "Accept: application/vnd.github+json",
    "X-GitHub-Api-Version: 2022-11-28",
    "User-Agent: QOYN-Phase3",
  ];

  $ch = curl_init("https://api.github.com/repos/{$repoFullName}/git/ref/heads/" . rawurlencode($baseBranch));
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => $headers,
    CURLOPT_TIMEOUT => 20,
  ]);
  $raw = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err = curl_error($ch);
  curl_close($ch);

  if ($raw === false) return ["ok" => false, "error" => "CURL_ERROR", "detail" => $err];
  $refJson = json_decode($raw, true);
  $baseSha = $refJson["object"]["sha"] ?? null;
  if ($code !== 200 || !$baseSha) {
    return ["ok" => false, "error" => "BASE_REF_LOOKUP_FAILED", "status" => $code, "response" => $refJson];
  }

  $ch = curl_init("https://api.github.com/repos/{$repoFullName}/git/refs");
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode([
      "ref" => "refs/heads/" . $newBranch,
      "sha" => $baseSha,
    ]),
    CURLOPT_HTTPHEADER => array_merge($headers, ["Content-Type: application/json"]),
    CURLOPT_TIMEOUT => 20,
  ]);
  $raw = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err = curl_error($ch);
  curl_close($ch);

  if ($raw === false) return ["ok" => false, "error" => "CURL_ERROR", "detail" => $err];
  $json = json_decode($raw, true);
  if ($code === 422 && is_array($json) && stripos((string)($json["message"] ?? ""), "already exists") !== false) {
    // Idempotent: branch already there (e.g. a retried request) -- treat as success.
    return ["ok" => true, "branch" => $newBranch, "already_existed" => true];
  }
  if ($code !== 201 || !is_array($json)) {
    return ["ok" => false, "error" => "BRANCH_CREATE_FAILED", "status" => $code, "response" => $json];
  }
  return ["ok" => true, "branch" => $newBranch];
}

/**
 * Opens a PR for a task's branch against the repo's default branch --
 * "PR opened per task per GitHub's own documented flow" (§9). Title/body
 * are plain text QOYN builds from real, already-stored data (task code,
 * role, acceptance checklist) -- never AI-invented content.
 */
function qoyne_github_create_pr(string $repoFullName, string $head, string $base, string $title, string $body): array {
  $tokenResult = qoyne_github_installation_token();
  if (!($tokenResult["ok"] ?? false)) return $tokenResult;

  $ch = curl_init("https://api.github.com/repos/{$repoFullName}/pulls");
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode([
      "title" => $title,
      "head" => $head,
      "base" => $base,
      "body" => $body,
      "draft" => true, // students push commits after this; not ready for review yet
    ]),
    CURLOPT_HTTPHEADER => [
      "Authorization: Bearer " . $tokenResult["token"],
      "Accept: application/vnd.github+json",
      "X-GitHub-Api-Version: 2022-11-28",
      "User-Agent: QOYN-Phase3",
      "Content-Type: application/json",
    ],
    CURLOPT_TIMEOUT => 30,
  ]);
  $raw = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err = curl_error($ch);
  curl_close($ch);

  if ($raw === false) return ["ok" => false, "error" => "CURL_ERROR", "detail" => $err];
  $json = json_decode($raw, true);
  if ($code !== 201 || !is_array($json) || !isset($json["number"])) {
    return ["ok" => false, "error" => "PR_CREATE_FAILED", "status" => $code, "response" => $json];
  }
  return [
    "ok" => true,
    "number" => (int)$json["number"],
    "html_url" => $json["html_url"] ?? null,
  ];
}

/**
 * Creates one repo under the configured org (GITHUB_APP_ORG) — "repo-per-
 * project creation" per D3's approved scope. Does not create branches,
 * push content, or touch webhooks; GitHub itself creates the repo's
 * default branch automatically when auto_init=true.
 */
function qoyne_github_create_repo(string $repoName): array {
  $tokenResult = qoyne_github_installation_token();
  if (!($tokenResult["ok"] ?? false)) return $tokenResult;

  $env = qoyne_github_parsed_env();
  $org = trim((string)($env["GITHUB_APP_ORG"] ?? ""));
  if ($org === "") return ["ok" => false, "error" => "GITHUB_APP_NOT_CONFIGURED"];

  $ch = curl_init("https://api.github.com/orgs/{$org}/repos");
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode([
      "name" => $repoName,
      "private" => true,
      "auto_init" => true, // so the default branch exists immediately — no separate branch-creation call needed
    ]),
    CURLOPT_HTTPHEADER => [
      "Authorization: Bearer " . $tokenResult["token"],
      "Accept: application/vnd.github+json",
      "X-GitHub-Api-Version: 2022-11-28",
      "User-Agent: QOYN-Phase3",
      "Content-Type: application/json",
    ],
    CURLOPT_TIMEOUT => 30,
  ]);
  $raw = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err = curl_error($ch);
  curl_close($ch);

  if ($raw === false) return ["ok" => false, "error" => "CURL_ERROR", "detail" => $err];
  $json = json_decode($raw, true);
  if ($code !== 201 || !is_array($json) || !isset($json["full_name"])) {
    return ["ok" => false, "error" => "REPO_CREATE_FAILED", "status" => $code, "response" => $json];
  }
  return [
    "ok" => true,
    "full_name" => $json["full_name"],
    "html_url" => $json["html_url"] ?? null,
    "default_branch" => $json["default_branch"] ?? "main",
  ];
}

/**
 * Phase 3.9 — repo/branch/PR scaffolding factored out so both the existing
 * partner-triggered endpoints (company_opportunity_repo_scaffold.php,
 * phase3/task_pr_create.php) and the new student-triggered
 * phase3/github_workspace_setup.php share exactly one idempotent
 * implementation each, instead of two copies drifting apart. Same
 * check-existing-row-first / create-if-missing shape those two endpoints
 * already had; behavior is unchanged, only the "where" moved.
 */
function qoyne_ensure_project_repo(mysqli $conn, int $project_id, string $capstoneTitle): array {
  $existingStmt = $conn->prepare("SELECT repo_full_name, repo_html_url, default_branch FROM phase3_project_repos WHERE project_id=? LIMIT 1");
  $existingStmt->bind_param("i", $project_id);
  $existingStmt->execute();
  $existing = $existingStmt->get_result()->fetch_assoc();
  if ($existing) {
    return [
      "ok" => true,
      "project_id" => $project_id,
      "repo_full_name" => $existing["repo_full_name"],
      "repo_html_url" => $existing["repo_html_url"],
      "default_branch" => $existing["default_branch"],
      "already_existed" => true,
    ];
  }

  if (!qoyne_github_app_configured()) {
    return ["ok" => false, "error" => "GITHUB_APP_NOT_CONFIGURED"];
  }

  $repoName = "phase3-project-{$project_id}";
  $result = qoyne_github_create_repo($repoName);
  if (!($result["ok"] ?? false)) {
    return $result;
  }

  $env = qoyne_github_parsed_env();
  $installationId = (int)($env["GITHUB_APP_INSTALLATION_ID"] ?? 0);

  $ins = $conn->prepare("
    INSERT INTO phase3_project_repos (project_id, repo_full_name, repo_html_url, default_branch, installation_id)
    VALUES (?, ?, ?, ?, ?)
  ");
  $ins->bind_param("isssi", $project_id, $result["full_name"], $result["html_url"], $result["default_branch"], $installationId);
  $ins->execute();

  return [
    "ok" => true,
    "project_id" => $project_id,
    "repo_full_name" => $result["full_name"],
    "repo_html_url" => $result["html_url"],
    "default_branch" => $result["default_branch"],
    "created" => true,
  ];
}

/**
 * Same factoring as qoyne_ensure_project_repo(), for task_pr_create.php's
 * existing branch+PR body. $task must have task_code/role_name/description/
 * acceptance_json/student_id (same shape task_pr_create.php's own query
 * already selects); $repo must have repo_full_name/default_branch.
 */
/**
 * Deterministic branch name for a task -- factored out (Phase 3.9) so
 * every caller that needs to know/reconstruct a task's branch name (the PR-
 * creation flow below, the student-facing workspace-setup endpoint that
 * creates the branch WITHOUT a PR, and the read-only workspace-status
 * endpoint that displays it before any PR row exists) agrees on the exact
 * same name, without duplicating this slug logic three times.
 */
function qoyne_task_branch_name(string $taskCode, int $taskId): string {
  $branchSlug = strtolower(trim($taskCode));
  $branchSlug = preg_replace('/[^a-z0-9]+/', '-', $branchSlug);
  $branchSlug = trim($branchSlug, '-');
  if ($branchSlug === "") $branchSlug = "task-{$taskId}";
  return "task/{$branchSlug}";
}

function qoyne_ensure_task_pr(mysqli $conn, int $project_id, int $task_id, int $student_id, array $task, array $repo): array {
  $existingStmt = $conn->prepare("SELECT repo_full_name, branch_name, pr_number, pr_html_url, status FROM phase3_task_prs WHERE task_id=? AND student_id=? LIMIT 1");
  $existingStmt->bind_param("ii", $task_id, $student_id);
  $existingStmt->execute();
  $existing = $existingStmt->get_result()->fetch_assoc();
  if ($existing) {
    return [
      "ok" => true,
      "task_id" => $task_id,
      "student_id" => $student_id,
      "repo_full_name" => $existing["repo_full_name"],
      "branch_name" => $existing["branch_name"],
      "pr_number" => (int)$existing["pr_number"],
      "pr_html_url" => $existing["pr_html_url"],
      "status" => $existing["status"],
      "already_existed" => true,
    ];
  }

  if (!qoyne_github_app_configured()) {
    return ["ok" => false, "error" => "GITHUB_APP_NOT_CONFIGURED"];
  }

  $branchName = qoyne_task_branch_name((string)$task["task_code"], $task_id);

  $repoFullName = $repo["repo_full_name"];
  $baseBranch = $repo["default_branch"] ?: "main";

  $branchResult = qoyne_github_create_branch($repoFullName, $baseBranch, $branchName);
  if (!($branchResult["ok"] ?? false)) {
    error_log("[qoyne_ensure_task_pr] BRANCH_CREATE_FAILED: " . json_encode($branchResult));
    return ["ok" => false, "error" => $branchResult["error"] ?? "BRANCH_CREATE_FAILED"];
  }

  $studentStmt = $conn->prepare("SELECT full_name FROM users WHERE id=? LIMIT 1");
  $studentStmt->bind_param("i", $student_id);
  $studentStmt->execute();
  $studentRow = $studentStmt->get_result()->fetch_assoc();
  $studentName = $studentRow["full_name"] ?? "Student #{$student_id}";

  $acceptance = json_decode($task["acceptance_json"] ?? "[]", true);
  if (!is_array($acceptance)) $acceptance = [];
  $checklist = $acceptance ? implode("\n", array_map(fn($a) => "- [ ] " . $a, $acceptance)) : "_No acceptance criteria recorded._";

  $title = "[{$task["task_code"]}] " . ($task["role_name"] ?? "Task");
  $body = "**Assigned to:** {$studentName} (QOYN student #{$student_id})\n\n"
    . "**Task:** {$task["description"]}\n\n"
    . "**Acceptance checklist:**\n{$checklist}\n\n"
    . "_Opened automatically by QOYN Phase 3. Merging this PR marks the task as submitted for company review — it does not itself decide PASS/FAIL._";

  $prResult = qoyne_github_create_pr($repoFullName, $branchName, $baseBranch, $title, $body);
  if (!($prResult["ok"] ?? false)) {
    error_log("[qoyne_ensure_task_pr] PR_CREATE_FAILED: " . json_encode($prResult));
    // Found live testing this feature (Phase 3.9): GitHub refuses to open a
    // PR between two identical branches. A branch created moments ago with
    // no pushed commits yet hits exactly this -- a real, expected state
    // (the student hasn't pushed anything to work with a PR against yet),
    // not an infrastructure failure. Callers (github_submit.php) use this
    // specific code to show a clear "push your code first" message instead
    // of a generic error.
    $ghMessage = $prResult["response"]["errors"][0]["message"] ?? "";
    if (stripos((string)$ghMessage, "No commits between") !== false) {
      return ["ok" => false, "error" => "NO_COMMITS_PUSHED_YET"];
    }
    return ["ok" => false, "error" => $prResult["error"] ?? "PR_CREATE_FAILED"];
  }

  $ins = $conn->prepare("
    INSERT INTO phase3_task_prs (project_id, task_id, student_id, repo_full_name, branch_name, pr_number, pr_html_url, status)
    VALUES (?, ?, ?, ?, ?, ?, ?, 'OPEN')
  ");
  $ins->bind_param("iiissis", $project_id, $task_id, $student_id, $repoFullName, $branchName, $prResult["number"], $prResult["html_url"]);
  $ins->execute();

  return [
    "ok" => true,
    "task_id" => $task_id,
    "student_id" => $student_id,
    "repo_full_name" => $repoFullName,
    "branch_name" => $branchName,
    "pr_number" => $prResult["number"],
    "pr_html_url" => $prResult["html_url"],
    "status" => "OPEN",
    "created" => true,
  ];
}

/**
 * Phase 3.9 — student GitHub account connection (user-to-server OAuth on
 * the SAME GitHub App the rest of this file already uses — no second app).
 * The resulting user access token is used exactly once, synchronously,
 * inside qoyne_github_oauth_exchange_code() to call GET /user and is never
 * stored or returned to the frontend: every repo action in this file keeps
 * using the App's own installation token (qoyne_github_installation_token()),
 * unchanged. This function only proves the student really owns the GitHub
 * login they're connecting.
 */
function qoyne_github_oauth_configured(): bool {
  $env = qoyne_github_parsed_env();
  return trim((string)($env["GITHUB_APP_CLIENT_ID"] ?? "")) !== ""
    && trim((string)($env["GITHUB_APP_CLIENT_SECRET"] ?? "")) !== "";
}

function qoyne_github_oauth_authorize_url(string $state, string $redirectUri): string {
  $env = qoyne_github_parsed_env();
  $clientId = trim((string)($env["GITHUB_APP_CLIENT_ID"] ?? ""));
  $params = [
    "client_id" => $clientId,
    "redirect_uri" => $redirectUri,
    "state" => $state,
  ];
  return "https://github.com/login/oauth/authorize?" . http_build_query($params);
}

/**
 * Exchanges an OAuth `code` for a short-lived user access token, resolves
 * the real verified login+id via GET /user, then discards the token —
 * matching this function's own doc comment above. Returns
 * {ok, login, github_user_id} on success.
 */
function qoyne_github_oauth_exchange_code(string $code, string $redirectUri): array {
  if (!qoyne_github_oauth_configured()) {
    return ["ok" => false, "error" => "GITHUB_OAUTH_NOT_CONFIGURED"];
  }
  $env = qoyne_github_parsed_env();
  $clientId = trim((string)($env["GITHUB_APP_CLIENT_ID"] ?? ""));
  $clientSecret = trim((string)($env["GITHUB_APP_CLIENT_SECRET"] ?? ""));

  $ch = curl_init("https://github.com/login/oauth/access_token");
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query([
      "client_id" => $clientId,
      "client_secret" => $clientSecret,
      "code" => $code,
      "redirect_uri" => $redirectUri,
    ]),
    CURLOPT_HTTPHEADER => ["Accept: application/json"],
    CURLOPT_TIMEOUT => 20,
  ]);
  $raw = curl_exec($ch);
  $err = curl_error($ch);
  curl_close($ch);

  if ($raw === false) return ["ok" => false, "error" => "CURL_ERROR", "detail" => $err];
  $tokenJson = json_decode($raw, true);
  $userToken = is_array($tokenJson) ? ($tokenJson["access_token"] ?? null) : null;
  if (!$userToken) {
    return ["ok" => false, "error" => "OAUTH_TOKEN_EXCHANGE_FAILED", "response" => $tokenJson];
  }

  $ch = curl_init("https://api.github.com/user");
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
      "Authorization: Bearer " . $userToken,
      "Accept: application/vnd.github+json",
      "X-GitHub-Api-Version: 2022-11-28",
      "User-Agent: QOYN-Phase3",
    ],
    CURLOPT_TIMEOUT => 20,
  ]);
  $rawUser = curl_exec($ch);
  $code2 = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  // $userToken deliberately goes out of scope here unused again — it is
  // never written to a variable outside this function, a session, a
  // cookie, or a response body.

  if ($rawUser === false) return ["ok" => false, "error" => "CURL_ERROR"];
  $userJson = json_decode($rawUser, true);
  if ($code2 !== 200 || !is_array($userJson) || empty($userJson["login"]) || empty($userJson["id"])) {
    return ["ok" => false, "error" => "GITHUB_USER_LOOKUP_FAILED", "status" => $code2];
  }

  return [
    "ok" => true,
    "login" => (string)$userJson["login"],
    "github_user_id" => (int)$userJson["id"],
  ];
}

/**
 * Adds (or confirms) a collaborator on a repo the App's installation owns.
 * GitHub's own semantics: 201 = a new pending invitation was created, 204 =
 * the user is already a collaborator — both are success here, making this
 * safe to call repeatedly for the same (repo, login) pair.
 */
function qoyne_github_add_collaborator(string $repoFullName, string $githubLogin, string $permission = "push"): array {
  $tokenResult = qoyne_github_installation_token();
  if (!($tokenResult["ok"] ?? false)) return $tokenResult;

  $ch = curl_init("https://api.github.com/repos/{$repoFullName}/collaborators/" . rawurlencode($githubLogin));
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => "PUT",
    CURLOPT_POSTFIELDS => json_encode(["permission" => $permission]),
    CURLOPT_HTTPHEADER => [
      "Authorization: Bearer " . $tokenResult["token"],
      "Accept: application/vnd.github+json",
      "X-GitHub-Api-Version: 2022-11-28",
      "User-Agent: QOYN-Phase3",
      "Content-Type: application/json",
    ],
    CURLOPT_TIMEOUT => 20,
  ]);
  $raw = curl_exec($ch);
  $err = curl_error($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);

  if ($raw === false) return ["ok" => false, "error" => "CURL_ERROR", "detail" => $err];

  if ($code === 201) return ["ok" => true, "status" => "PENDING"]; // new invitation
  if ($code === 204) return ["ok" => true, "status" => "ACTIVE"];  // already a collaborator

  $json = json_decode($raw, true);
  return ["ok" => false, "error" => "COLLABORATOR_ADD_FAILED", "status" => $code, "response" => $json];
}

/**
 * Phase 3.10 — removes a collaborator (used to revoke a company's read-only
 * grant; never called for a student's own push access). GitHub returns 204
 * whether or not the user was actually a collaborator, so this is safe to
 * call on an already-revoked/never-granted pair without erroring.
 */
function qoyne_github_remove_collaborator(string $repoFullName, string $githubLogin): array {
  $tokenResult = qoyne_github_installation_token();
  if (!($tokenResult["ok"] ?? false)) return $tokenResult;

  $ch = curl_init("https://api.github.com/repos/{$repoFullName}/collaborators/" . rawurlencode($githubLogin));
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => "DELETE",
    CURLOPT_HTTPHEADER => [
      "Authorization: Bearer " . $tokenResult["token"],
      "Accept: application/vnd.github+json",
      "X-GitHub-Api-Version: 2022-11-28",
      "User-Agent: QOYN-Phase3",
    ],
    CURLOPT_TIMEOUT => 20,
  ]);
  $raw = curl_exec($ch);
  $err = curl_error($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);

  if ($raw === false) return ["ok" => false, "error" => "CURL_ERROR", "detail" => $err];
  if ($code === 204 || $code === 404) return ["ok" => true];

  $json = json_decode($raw, true);
  return ["ok" => false, "error" => "COLLABORATOR_REMOVE_FAILED", "status" => $code, "response" => $json];
}

/**
 * Phase 3.10 — idempotent "ensure this company has read-only access to its
 * project's repo" (mirrors qoyne_ensure_project_repo()/qoyne_ensure_task_pr()'s
 * check-existing-row-first shape). Permission is hardcoded to "pull" here —
 * this is the ONLY call site that grants company access, and it never
 * accepts a permission argument from a caller, by design (see
 * api/phase3/company_github_access_grant.php, which never reads a
 * permission field from the request either).
 */
function qoyne_ensure_company_repo_access(mysqli $conn, int $project_id, int $company_id, string $githubLogin): array {
  $existingStmt = $conn->prepare("SELECT github_login, status FROM phase3_company_repo_access WHERE project_id=? AND company_id=? LIMIT 1");
  $existingStmt->bind_param("ii", $project_id, $company_id);
  $existingStmt->execute();
  $existing = $existingStmt->get_result()->fetch_assoc();
  if ($existing && $existing["status"] === "ACTIVE" && $existing["github_login"] === $githubLogin) {
    // Same repo lookup as the "create" path below, so a repeat call (e.g.
    // company_github_access_grant.php called twice) returns the same
    // repo_full_name/repo_html_url shape either way, not a partial response.
    $repoStmt = $conn->prepare("SELECT repo_full_name, repo_html_url FROM phase3_project_repos WHERE project_id=? LIMIT 1");
    $repoStmt->bind_param("i", $project_id);
    $repoStmt->execute();
    $repoRow = $repoStmt->get_result()->fetch_assoc();
    return [
      "ok" => true,
      "already_existed" => true,
      "repo_full_name" => $repoRow["repo_full_name"] ?? null,
      "repo_html_url" => $repoRow["repo_html_url"] ?? null,
    ];
  }

  if (!qoyne_github_app_configured()) {
    return ["ok" => false, "error" => "GITHUB_APP_NOT_CONFIGURED"];
  }

  // qoyne_ensure_project_repo() checks for an existing row first, so a
  // company calling this never re-creates a repo a student already
  // scaffolded (or vice versa) -- one repo per project, either side can
  // be first to create it.
  $titleStmt = $conn->prepare("SELECT capstone_title FROM partner_phase3_projects WHERE id=? LIMIT 1");
  $titleStmt->bind_param("i", $project_id);
  $titleStmt->execute();
  $titleRow = $titleStmt->get_result()->fetch_assoc();

  $repoResult = qoyne_ensure_project_repo($conn, $project_id, (string)($titleRow["capstone_title"] ?? ""));
  if (!($repoResult["ok"] ?? false)) {
    return $repoResult;
  }

  $collabResult = qoyne_github_add_collaborator($repoResult["repo_full_name"], $githubLogin, "pull");
  if (!($collabResult["ok"] ?? false)) {
    return $collabResult;
  }

  if ($existing) {
    $upd = $conn->prepare("UPDATE phase3_company_repo_access SET github_login=?, permission='pull', status='ACTIVE', revoked_at=NULL WHERE project_id=? AND company_id=?");
    $upd->bind_param("sii", $githubLogin, $project_id, $company_id);
    $upd->execute();
  } else {
    $ins = $conn->prepare("INSERT INTO phase3_company_repo_access (project_id, company_id, github_login, permission, status) VALUES (?, ?, ?, 'pull', 'ACTIVE')");
    $ins->bind_param("iis", $project_id, $company_id, $githubLogin);
    $ins->execute();
  }

  return [
    "ok" => true,
    "repo_full_name" => $repoResult["repo_full_name"],
    "repo_html_url" => $repoResult["repo_html_url"],
    "collaborator_status" => $collabResult["status"],
    "created" => true,
  ];
}

/**
 * Phase 3.10 — revokes one company's read-only grant on one project.
 * Shared by company_github_access_revoke.php (single project) and
 * company_github_oauth_disconnect.php (loops this over every ACTIVE grant
 * the company has). No-op (still "ok") if there was never an active grant,
 * matching qoyne_github_remove_collaborator()'s own idempotent semantics.
 */
function qoyne_revoke_company_repo_access(mysqli $conn, int $project_id, int $company_id): array {
  $stmt = $conn->prepare("
    SELECT a.github_login, r.repo_full_name
    FROM phase3_company_repo_access a
    JOIN phase3_project_repos r ON r.project_id = a.project_id
    WHERE a.project_id=? AND a.company_id=? AND a.status='ACTIVE'
    LIMIT 1
  ");
  $stmt->bind_param("ii", $project_id, $company_id);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  if (!$row) {
    return ["ok" => true, "already_revoked" => true];
  }

  $result = qoyne_github_remove_collaborator($row["repo_full_name"], $row["github_login"]);
  if (!($result["ok"] ?? false)) {
    return $result;
  }

  $upd = $conn->prepare("UPDATE phase3_company_repo_access SET status='REVOKED', revoked_at=NOW() WHERE project_id=? AND company_id=? AND status='ACTIVE'");
  $upd->bind_param("ii", $project_id, $company_id);
  $upd->execute();

  return ["ok" => true, "already_revoked" => false];
}
