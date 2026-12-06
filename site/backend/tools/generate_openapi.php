<?php
// utbn-backend/tools/generate_openapi.php
//
// Static-analysis generator for utbn-backend/api/swagger/openapi.data.json.
// Read-only: it never requires, executes, or modifies any application
// file -- it only reads each endpoint's source text with regexes to infer
// its HTTP method(s), auth requirements, CSRF requirement, parameters and
// a best-effort response-shape hint. Re-run whenever endpoints change:
//
//   php tools/generate_openapi.php
//
// This never touches business logic or the database; it only writes
// api/swagger/openapi.data.json (served only through the admin-gated
// api/swagger/openapi.php -- see docs/security/security-audit.md
// Finding 5; the output filename is deliberately not "openapi.json" so it
// isn't mistaken for something safe to serve directly).

$apiDir = __DIR__ . "/../api";
$outFile = $apiDir . "/swagger/openapi.data.json";

// Security hardening (docs/security/security-audit.md, Finding 7): files
// whose only "session" signal is checking-then-redirecting an
// *already*-authenticated visitor (the login/signup/password-reset entry
// points), not gating access. Excluded from the login_required heuristic
// below so they aren't falsely documented as requiring a session to call.
const QOYNE_OPENAPI_PUBLIC_ENTRYPOINTS = [
  "login.php", "signup.php", "signup_partner.php",
  "forgot_password_request.php", "forgot_password_reset.php", "forgot_password_verify.php",
];

/** Recursively collect every .php file under api/, excluding the swagger dir itself. */
function qoyne_scan_dir(string $dir, string $base): array {
  $files = [];
  $entries = scandir($dir);
  sort($entries);
  foreach ($entries as $entry) {
    if ($entry === "." || $entry === "..") continue;
    $full = "$dir/$entry";
    if (is_dir($full)) {
      if ($entry === "swagger") continue;
      $files = array_merge($files, qoyne_scan_dir($full, "$base$entry/"));
    } elseif (str_ends_with($entry, ".php")) {
      $files[] = ["path" => $full, "rel" => "$base$entry", "base" => $entry];
    }
  }
  return $files;
}

$allFiles = qoyne_scan_dir($apiDir, "");

// A file that is require/require_once/include'd BY at least one other file
// in api/ is a shared helper (db.php, csrf.php, require_admin.php, ...),
// not a directly-callable endpoint -- exclude it automatically instead of
// hand-maintaining a list.
$requiredBasenames = [];
foreach ($allFiles as $f) {
  $src = file_get_contents($f["path"]);
  if (preg_match_all('/(?:require|include)(?:_once)?\s*(?:\(\s*)?[^;]*?["\']([^"\']*\.php)["\']/', $src, $m)) {
    foreach ($m[1] as $req) {
      $requiredBasenames[basename($req)] = true;
    }
  }
}

function qoyne_extract_keys(string $src, string $superglobal): array {
  preg_match_all('/\$' . $superglobal . '\s*\[\s*["\']([A-Za-z0-9_]+)["\']\s*\]/', $src, $m);
  return array_values(array_unique($m[1]));
}

function qoyne_detect_methods(string $src): array {
  $methods = [];
  if (preg_match('/REQUEST_METHOD["\']\]\s*(!==|===)\s*["\']POST["\']/', $src)) $methods[] = "post";
  if (preg_match('/REQUEST_METHOD["\']\]\s*(!==|===)\s*["\']GET["\']/', $src)) $methods[] = "get";
  if (preg_match('/REQUEST_METHOD["\']\]\s*(!==|===)\s*["\']DELETE["\']/', $src)) $methods[] = "delete";
  if (preg_match('/REQUEST_METHOD["\']\]\s*(!==|===)\s*["\']PUT["\']/', $src)) $methods[] = "put";
  if (!$methods) {
    // No explicit method gate found -- infer from what the file reads.
    if (preg_match('/\$_FILES\s*\[/', $src) || preg_match('/\$_POST\s*\[/', $src)) {
      $methods[] = "post";
    } else {
      $methods[] = "get";
    }
  }
  return array_values(array_unique($methods));
}

function qoyne_detect_auth(string $src, string $basename = ""): array {
  $info = ["role" => null, "login_required" => false, "csrf" => false];

  // Security hardening (docs/security/security-audit.md, Finding 7): a
  // public auth entrypoint's own "already logged in?" check must not be
  // read as an access gate.
  if (in_array($basename, QOYNE_OPENAPI_PUBLIC_ENTRYPOINTS, true)) {
    return $info;
  }

  if (preg_match('/require_admin\.php/', $src) || preg_match('/role["\']\]\s*\?\?\s*["\']["\']\s*\)\s*!==\s*["\']admin["\']/', $src)) {
    $info["role"] = "admin";
  } elseif (preg_match('/require_student\.php/', $src) || preg_match('/role["\']\]\s*\?\?\s*["\']["\']\s*\)\s*!==\s*["\']student["\']/', $src)) {
    $info["role"] = "student";
  } elseif (preg_match('/require_partner\.php/', $src) || preg_match('/role["\']\]\s*\?\?\s*["\']["\']\s*\)\s*!==\s*["\']partner["\']/', $src)) {
    $info["role"] = "partner";
  } elseif (preg_match('/role["\']\]\s*\?\?\s*["\']["\']\s*\)\s*!==\s*["\']company["\']/', $src)) {
    $info["role"] = "company";
  }
  // require_login() (defined in db.php) is a cross-file function call --
  // its actual $_SESSION check is invisible to a per-file text scan, so it
  // needs its own explicit pattern rather than relying on the bare
  // SESSION["user_id"] match below (Finding 7's false-negative case,
  // e.g. recalc_rewards.php).
  if (preg_match('/require_login\s*\(/', $src)) {
    $info["login_required"] = true;
  }
  if ($info["role"] || preg_match('/SESSION\s*\[\s*["\']user_id["\']\s*\]/', $src)) {
    $info["login_required"] = true;
  }
  if (preg_match('/csrf_verify_request\s*\(/', $src)) {
    $info["csrf"] = true;
  }
  return $info;
}

/** Best-effort: collect string keys used as array keys inside json_out(...)/json_encode(...) calls, as a hint of the response shape. Not exhaustive -- a file can have several response shapes across code paths. */
function qoyne_detect_response_keys(string $src): array {
  $keys = [];
  if (preg_match_all('/(?:json_out|json_encode)\s*\(\s*\[(.*?)\]/s', $src, $blocks)) {
    foreach ($blocks[1] as $block) {
      if (preg_match_all('/["\']([A-Za-z0-9_]+)["\']\s*=>/', $block, $m)) {
        foreach ($m[1] as $k) $keys[$k] = true;
      }
    }
  }
  return array_keys($keys);
}

/** First contiguous // or /* ... *\/ comment block after the opening <?php tag, used as the endpoint's long description. */
function qoyne_extract_leading_comment(string $src): string {
  $src = preg_replace('/^<\?php\s*/', '', $src, 1);
  $lines = explode("\n", $src);
  $out = [];
  foreach ($lines as $line) {
    $trim = trim($line);
    if ($trim === "") { if ($out) break; else continue; }
    if (preg_match('/^\/\/\s?(.*)$/', $trim, $m)) { $out[] = $m[1]; continue; }
    if (preg_match('/^\/\*+\s?(.*)$/', $trim, $m)) { $out[] = trim($m[1], "* "); continue; }
    if (preg_match('/^\*+\/?\s?(.*)$/', $trim, $m) && $out) { $out[] = trim($m[1], "* "); continue; }
    break;
  }
  return trim(implode(" ", array_filter($out)));
}

function qoyne_tag_for(string $rel): string {
  if (str_contains($rel, "/")) {
    $dir = explode("/", $rel)[0];
    return ucfirst($dir);
  }
  $base = basename($rel, ".php");
  $prefixes = [
    "admin_" => "Admin", "student_" => "Student", "company_" => "Company",
    "partner_" => "Partner", "phase2_" => "Phase2", "phase3_" => "Phase3",
    "job_simulat" => "Job Simulator", "portfolio_" => "Portfolio",
    "learning_path" => "Learning Paths", "video_" => "Video", "quiz_" => "Quiz",
    "user_" => "User", "account_" => "Account", "subscription_" => "Subscription",
    "skills_" => "Skills", "path_" => "Path Discovery",
  ];
  foreach ($prefixes as $p => $tag) {
    if (str_starts_with($base, $p)) return $tag;
  }
  return "Core";
}

function qoyne_summary_for(string $rel): string {
  $base = basename($rel, ".php");
  $words = preg_split('/[_\/]+/', $base);
  return implode(" ", array_map(fn($w) => ucfirst($w), $words));
}

$paths = [];
$schemas = [];
$skipped = [];

foreach ($allFiles as $f) {
  if (isset($requiredBasenames[$f["base"]])) {
    $skipped[] = $f["rel"];
    continue;
  }

  $src = file_get_contents($f["path"]);
  $methods = qoyne_detect_methods($src);
  $auth = qoyne_detect_auth($src, $f["base"]);
  $getParams = qoyne_extract_keys($src, "_GET");
  $postParams = qoyne_extract_keys($src, "_POST");
  $fileParams = qoyne_extract_keys($src, "_FILES");
  $responseKeys = qoyne_detect_response_keys($src);
  $description = qoyne_extract_leading_comment($src);
  $tag = qoyne_tag_for($f["rel"]);
  $summary = qoyne_summary_for($f["rel"]);

  $routePath = "/api/" . $f["rel"];

  $security = [];
  if ($auth["login_required"]) {
    $security[] = ["sessionCookie" => []];
  }
  if ($auth["csrf"]) {
    $security[] = ["csrfToken" => []];
  }

  $authNote = $auth["role"]
    ? "Requires an authenticated session with role `{$auth["role"]}`."
    : ($auth["login_required"] ? "Requires an authenticated session." : "No authentication detected.");
  if ($auth["csrf"]) {
    $authNote .= " Requires a valid `X-CSRF-Token` header (state-changing endpoint).";
  }

  $operation = [
    "summary" => $summary,
    "description" => trim(($description ? $description . "\n\n" : "") . $authNote),
    "tags" => [$tag],
    "responses" => [
      "200" => [
        "description" => "Successful response",
        "content" => [
          "application/json" => [
            "schema" => [
              "type" => "object",
              "properties" => array_fill_keys($responseKeys ?: ["ok"], ["type" => "string"]),
            ],
          ],
        ],
      ],
      "401" => ["description" => "Not logged in"],
      "403" => ["description" => "Forbidden (wrong role or missing/invalid CSRF token)"],
    ],
  ];
  if ($security) $operation["security"] = $security;

  $pathItem = [];

  foreach ($methods as $method) {
    $op = $operation;
    $params = [];
    if ($method === "get") {
      foreach ($getParams as $p) {
        $params[] = ["name" => $p, "in" => "query", "schema" => ["type" => "string"]];
      }
    }
    if ($params) $op["parameters"] = $params;

    if ($method !== "get" && ($postParams || $fileParams)) {
      if ($fileParams) {
        $props = [];
        foreach ($postParams as $p) $props[$p] = ["type" => "string"];
        foreach ($fileParams as $p) $props[$p] = ["type" => "string", "format" => "binary"];
        $op["requestBody"] = [
          "content" => [
            "multipart/form-data" => ["schema" => ["type" => "object", "properties" => $props]],
          ],
        ];
      } else {
        $props = [];
        foreach ($postParams as $p) $props[$p] = ["type" => "string"];
        $op["requestBody"] = [
          "content" => [
            "application/x-www-form-urlencoded" => ["schema" => ["type" => "object", "properties" => $props]],
            "application/json" => ["schema" => ["type" => "object", "properties" => $props]],
          ],
        ];
      }
    }

    $pathItem[$method] = $op;
  }

  $paths[$routePath] = $pathItem;
}

ksort($paths);

$spec = [
  "openapi" => "3.0.3",
  "info" => [
    "title" => "QOYN / UTBN Backend API",
    "version" => date("Y.m.d"),
    "description" => "Auto-generated from the existing utbn-backend/api PHP endpoints by tools/generate_openapi.php (static source analysis -- no endpoint behavior was changed to produce this spec). Endpoints, methods, auth and parameters are inferred; verify against source for anything security-critical. SECURITY ANNOTATIONS ARE HEURISTIC, NOT AUTHORITATIVE (docs/security/security-audit.md Finding 7): the generator infers auth from recognizable patterns (require_admin.php, require_login(), an inline \$_SESSION[\"role\"] check) and cannot see auth enforced through an unrecognized helper, so a missing security block does NOT necessarily mean an endpoint is unauthenticated -- always verify against the endpoint's own source before relying on this spec for a security decision.",
  ],
  "servers" => [
    ["url" => "/utbn-backend", "description" => "Local XAMPP"],
  ],
  "tags" => array_values(array_unique(array_map(fn($p) => array_values($p)[0]["tags"][0], $paths))),
  "paths" => $paths,
  "components" => [
    "securitySchemes" => [
      "sessionCookie" => [
        "type" => "apiKey",
        "in" => "cookie",
        "name" => "PHPSESSID",
        "description" => "PHP session cookie set by login.php. Most endpoints check \$_SESSION[\"user_id\"] / \$_SESSION[\"role\"].",
      ],
      "csrfToken" => [
        "type" => "apiKey",
        "in" => "header",
        "name" => "X-CSRF-Token",
        "description" => "Required on state-changing (non-GET) endpoints that call csrf_verify_request(). Token is issued by login.php and stored client-side in localStorage.",
      ],
    ],
  ],
];

if (!is_dir(dirname($outFile))) {
  mkdir(dirname($outFile), 0777, true);
}
file_put_contents($outFile, json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

$routeCount = count($paths);
$opCount = 0;
foreach ($paths as $p) $opCount += count($p);
echo "Scanned " . count($allFiles) . " PHP files under api/\n";
echo "Excluded " . count($skipped) . " shared includes (required by other files): " . implode(", ", $skipped) . "\n";
echo "Generated $routeCount routes / $opCount operations -> $outFile\n";
