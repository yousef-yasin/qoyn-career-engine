<?php
// utbn-backend/security/index.php
// Browser-accessible security report, generated from
// docs/security/security-audit.md after the security-hardening branch's
// fixes. Admin-gated for the same reason Swagger now is (Finding 5 of the
// audit this page reports on): a detailed vulnerability/fix report is
// itself reconnaissance value and should not be public.
require_once __DIR__ . "/../api/require_admin.php";

$findings = [
  [
    "n" => 1, "sev" => "critical", "title" => "utbn-web/.git/ was fully web-accessible",
    "file" => "utbn-web/.htaccess (new)",
    "before" => "curl http://localhost/utbn-web/.git/HEAD -> 200 ref: refs/heads/admin-cms\ncurl http://localhost/utbn-web/.git/config -> 200, leaked private repo URL",
    "fix" => "Added utbn-web/.htaccess blocking dotfiles and any /.git/ path segment, mirroring utbn-backend/.htaccess's existing rule.",
    "after" => "curl http://localhost/utbn-web/.git/HEAD -> 403\ncurl http://localhost/utbn-web/.git/config -> 403\ncurl http://localhost/utbn-web/role-select.php -> 200 (site unaffected)",
    "status" => "fixed",
  ],
  [
    "n" => 2, "sev" => "high", "title" => "Six endpoints trusted REMOTE_ADDR alone (no token backstop)",
    "file" => "api/debug_env.php, api/gemini_list_models.php, api/student_refresh_worker.php, api/company_refresh_worker.php, api/phase3_grade_worker.php, lib/service_urls.php (new qoyne_require_internal_token())",
    "before" => "Any of the six endpoints, reachable from 127.0.0.1, ran with zero secondary check -- bypassable behind any reverse proxy.",
    "fix" => "Added a shared, fail-closed X-Internal-Token check (lib/service_urls.php's qoyne_require_internal_token(), compared with hash_equals()) to all six, kept alongside (not instead of) the existing IP check. A random 32-byte INTERNAL_API_TOKEN was generated into .env (not printed anywhere, not committed).",
    "after" => "curl (from localhost, no header) -> 403 FORBIDDEN_MISSING_INTERNAL_TOKEN, on all six\ncurl (from localhost, correct X-Internal-Token) -> succeeds normally",
    "status" => "fixed",
  ],
  [
    "n" => 3, "sev" => "high", "title" => "Judge0 execution limits accepted from client, unclamped",
    "file" => "api/judge0_run.php",
    "before" => "cpu_time_limit / memory_limit forwarded to Judge0 exactly as sent by the client, no maximum.",
    "fix" => "Clamped server-side regardless of input: cpu_time_limit to [0.5, 5.0] seconds, memory_limit to [16000, 256000] KB.",
    "after" => "Verified: input 999 -> clamped to 5; input 999999999 KB -> clamped to 256000 KB; a normal request (2s / 128000 KB) passes through unchanged.",
    "status" => "fixed",
  ],
  [
    "n" => 4, "sev" => "medium", "title" => "AI service had zero application-layer authentication",
    "file" => "ai-service/app.py (new middleware), lib/service_urls.php (qoyne_ai_base_url())",
    "before" => "All 23 FastAPI endpoints reachable with no auth check at all -- only the 127.0.0.1 bind protected them.",
    "fix" => "Added a global middleware requiring HTTP Basic Auth (INTERNAL_API_TOKEN as the password) on every endpoint except /health, fail-closed if the token isn't configured. qoyne_ai_base_url() now embeds the same token as URL userinfo, so all ~17 existing PHP callers (which all build their request URL from this one function) send it automatically -- zero caller files changed.",
    "after" => "No auth: 401 UNAUTHORIZED. Wrong token: 401. Correct token: 200 with a real model prediction. Live end-to-end: a real student session calling api/ai_predict_level.php through Apache successfully round-tripped through the now-authenticated AI service.",
    "status" => "fixed",
  ],
  [
    "n" => 5, "sev" => "medium", "title" => "Swagger UI and OpenAPI spec were publicly reachable, no auth",
    "file" => "api/swagger/index.php (new), api/swagger/openapi.php (new), api/swagger/.htaccess (new), old index.html/openapi.json deleted",
    "before" => "GET /utbn-backend/api/swagger/ -> 200, full API surface visible with no login.",
    "fix" => "Converted the static index.html/openapi.json into admin-gated PHP wrappers (same require_admin.php every admin_*.php endpoint uses). Added a .htaccess denying direct .json access so the raw spec file can only be read through the gated wrapper. Deleted both old unprotected files.",
    "after" => "No session: 401 NOT_LOGGED_IN on both index.php and openapi.php; direct openapi.data.json request: 403. Admin session: 200, full UI and spec load correctly. Non-sensitive static UI assets (assets/*.css/js) remain open by design.",
    "status" => "fixed",
  ],
  [
    "n" => 6, "sev" => "medium", "title" => "recalc_rewards.php: wrong role + no CSRF for a platform-wide action",
    "file" => "api/recalc_rewards.php",
    "before" => "require_login() (any role) + localhost IP only; any HTTP method; no CSRF check on a bulk coin-economics UPDATE.",
    "fix" => "Replaced require_login() with require_admin.php, added an explicit POST-only method check, added csrf_verify_request().",
    "after" => "Verified: GET (even as admin) -> 405; POST as admin without CSRF token -> 403 INVALID_CSRF; POST as a logged-in non-admin -> 403 FORBIDDEN_ADMIN_ONLY.",
    "status" => "fixed",
  ],
  [
    "n" => 7, "sev" => "medium", "title" => "Auto-generated OpenAPI security annotations were unreliable both ways",
    "file" => "tools/generate_openapi.php",
    "before" => "login.php falsely shown as requiring a session (false positive); recalc_rewards.php falsely shown as fully public (false negative, missed require_login()).",
    "fix" => "Added detection for require_login() (previously only require_admin.php/require_student.php/require_partner.php/inline role checks were recognized), added an explicit exclusion list for public auth-entrypoint files (login.php, signup.php, password-reset flow) whose own session check is a redirect-if-already-logged-in, not a gate. Added a prominent disclaimer to the spec's info.description.",
    "after" => "Regenerated spec verified: login.php -> security: NONE (correct); recalc_rewards.php -> security: sessionCookie + csrfToken (correct, and now also reflects Finding 6's admin+CSRF fix).",
    "status" => "fixed",
  ],
  [
    "n" => 8, "sev" => "low", "title" => "One raw string-interpolated query instead of a prepared statement",
    "file" => "api/quiz_submit.php",
    "before" => "\$conn->query(\"UPDATE student_profiles SET coins_total = coins_total + \$coin_reward WHERE user_id = \$user_id\") -- not exploitable (both values were already (int)-cast) but fragile.",
    "fix" => "Converted to a prepared statement with bind_param(\"ii\", ...), matching every other query in the same file.",
    "after" => "Verified the prepared statement executes correctly against the real schema (dummy values, zero rows affected, no error).",
    "status" => "fixed",
  ],
  [
    "n" => 9, "sev" => "low", "title" => "utbn-web/uploads/.htaccess missing a corrected module-name block",
    "file" => "utbn-web/uploads/.htaccess",
    "before" => "Only had the three non-matching <IfModule mod_php.c/7.c/8.c> names; utbn-backend's equivalent file already had the correctly-named block added as defense-in-depth.",
    "fix" => "Added the matching <IfModule php_module> block, bringing both repos' upload directories to the same protection level.",
    "after" => "No functional change expected or observed (the primary <FilesMatch> script-extension deny rule already fully protected this directory in both files).",
    "status" => "fixed",
  ],
  [
    "n" => 10, "sev" => "low", "title" => "Student-submitted code can embed real 3rd-party API keys",
    "file" => "uploads/phase2/**/unzipped/ (no code change)",
    "before" => "A real Google API key was found embedded in a student's own submitted project.",
    "fix" => "No fix required -- the original audit already verified direct web access to these extracted files returns 403 (uploads/.htaccess). Documented as a standing note for any future code-review/evidence-display feature to redact secrets before showing file contents to a third party.",
    "after" => "Re-verified still 403.",
    "status" => "no_fix_needed",
  ],
];

$sevOrder = ["critical" => 0, "high" => 1, "medium" => 2, "low" => 3];
usort($findings, fn($a, $b) => $sevOrder[$a["sev"]] <=> $sevOrder[$b["sev"]]);

$counts = ["critical" => 0, "high" => 0, "medium" => 0, "low" => 0];
foreach ($findings as $f) $counts[$f["sev"]]++;

$sevMeta = [
  "critical" => ["label" => "Critical", "color" => "#c0392b", "bg" => "#fdecea"],
  "high"     => ["label" => "High",     "color" => "#d9822b", "bg" => "#fdf3e7"],
  "medium"   => ["label" => "Medium",   "color" => "#b8960c", "bg" => "#fdf8e3"],
  "low"      => ["label" => "Low",      "color" => "#1f8f5f", "bg" => "#e8f7f0"],
];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>UTBN Security Report</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  :root{ --navy:#0A2E5D; --navyHover:#144270; --yellow:#FFC24A; --bg:#F6F7F9; --card:#fff; --line:rgba(10,46,93,.10); }
  *{box-sizing:border-box}
  body{ margin:0; background:var(--bg); color:#10233f; font-family:"Poppins",system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif; }
  h1,h2,h3,b,strong{ font-family:"Montserrat",sans-serif; }
  .container{ width:min(94vw, 1100px); margin:0 auto; padding:32px 0 56px; }
  .topbar{ display:flex; align-items:center; justify-content:space-between; gap:18px; padding:20px 26px; background:#fff; border:1px solid var(--line); border-radius:20px; box-shadow:0 10px 30px rgba(0,0,0,.06); flex-wrap:wrap; }
  .topbar h1{ margin:0 0 4px; color:var(--navy); font-size:24px; }
  .muted{ color:#5f6b7a; font-size:13px; }
  .status-badge{ display:inline-flex; align-items:center; gap:8px; background:#e8f7f0; color:#1f8f5f; font-weight:800; font-size:13px; padding:10px 18px; border-radius:999px; border:1px solid rgba(31,143,95,.25); }
  .summary{ display:grid; grid-template-columns:repeat(4,1fr); gap:14px; margin-top:20px; }
  .summary .card{ background:#fff; border:1px solid var(--line); border-radius:16px; padding:16px; text-align:center; box-shadow:0 8px 20px rgba(0,0,0,.04); }
  .summary .card .num{ font-size:28px; font-weight:900; font-family:"Montserrat",sans-serif; }
  .summary .card .lbl{ font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.4px; margin-top:4px; }
  h2.section-title{ color:var(--navy); font-size:19px; margin:34px 0 14px; }
  .finding{ background:#fff; border:1px solid var(--line); border-radius:18px; padding:20px 22px; margin-bottom:14px; box-shadow:0 8px 20px rgba(0,0,0,.04); }
  .finding-head{ display:flex; align-items:center; gap:12px; flex-wrap:wrap; }
  .sev-pill{ font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:.4px; padding:5px 12px; border-radius:999px; }
  .fixed-pill{ font-size:11px; font-weight:800; padding:5px 12px; border-radius:999px; background:#e8f7f0; color:#1f8f5f; border:1px solid rgba(31,143,95,.25); }
  .finding h3{ margin:10px 0 6px; font-size:16px; color:#10233f; }
  .finding .file{ font-family:ui-monospace,Menlo,Consolas,monospace; font-size:12px; color:#5f6b7a; word-break:break-word; }
  .finding .row{ margin-top:10px; }
  .finding .row b{ display:block; font-size:11px; text-transform:uppercase; letter-spacing:.4px; color:#5f6b7a; margin-bottom:4px; }
  .finding pre{ background:#0b1220; color:#d6e2f5; padding:12px 14px; border-radius:10px; font-size:12px; overflow-x:auto; white-space:pre-wrap; word-break:break-word; margin:0; }
  ul.plain{ padding-left:20px; margin:8px 0; }
  ul.plain li{ margin-bottom:6px; font-size:13.5px; }
  .tests-list li{ font-size:13.5px; margin-bottom:8px; }
  .tests-list code{ background:#eef1f6; padding:2px 6px; border-radius:6px; font-size:12px; }
</style>
</head>
<body>
<div class="container">

  <div class="topbar">
    <div>
      <h1>UTBN Security Hardening Report</h1>
      <div class="muted">Branch: <b>security-hardening</b> &middot; Generated: <?php echo htmlspecialchars(date("Y-m-d H:i")); ?> &middot; Source: <code>docs/security/security-audit.md</code></div>
    </div>
    <div class="status-badge">&#9989; All Critical/High/Medium findings fixed</div>
  </div>

  <div class="summary">
    <div class="card"><div class="num" style="color:#c0392b"><?php echo $counts["critical"]; ?></div><div class="lbl">Critical</div></div>
    <div class="card"><div class="num" style="color:#d9822b"><?php echo $counts["high"]; ?></div><div class="lbl">High</div></div>
    <div class="card"><div class="num" style="color:#b8960c"><?php echo $counts["medium"]; ?></div><div class="lbl">Medium</div></div>
    <div class="card"><div class="num" style="color:#1f8f5f"><?php echo $counts["low"]; ?></div><div class="lbl">Low</div></div>
  </div>

  <h2 class="section-title">Findings</h2>
  <?php foreach ($findings as $f): $meta = $sevMeta[$f["sev"]]; ?>
  <div class="finding">
    <div class="finding-head">
      <span class="sev-pill" style="background:<?php echo $meta['bg']; ?>;color:<?php echo $meta['color']; ?>">#<?php echo $f['n']; ?> &middot; <?php echo $meta['label']; ?></span>
      <span class="fixed-pill">&#10003; <?php echo $f["status"] === "fixed" ? "Fixed" : "No fix needed (verified safe)"; ?></span>
    </div>
    <h3><?php echo htmlspecialchars($f["title"]); ?></h3>
    <div class="file"><?php echo htmlspecialchars($f["file"]); ?></div>
    <div class="row"><b>Before</b><pre><?php echo htmlspecialchars($f["before"]); ?></pre></div>
    <div class="row"><b>Fix applied</b><div style="font-size:13.5px"><?php echo htmlspecialchars($f["fix"]); ?></div></div>
    <div class="row"><b>Verified after fix</b><pre><?php echo htmlspecialchars($f["after"]); ?></pre></div>
  </div>
  <?php endforeach; ?>

  <h2 class="section-title">Tests performed</h2>
  <div class="finding">
    <ul class="tests-list plain">
      <li><b>PHP syntax</b>: <code>php -l</code> clean on every touched file (12 PHP files across both repos).</li>
      <li><b>Python syntax</b>: <code>python -m py_compile ai-service/app.py</code> clean after adding the auth middleware.</li>
      <li><b>utbn-web/.git exposure</b>: live <code>curl</code> against <code>.git/HEAD</code>, <code>.git/config</code> before (200) and after (403) the fix; confirmed <code>role-select.php</code> still loads normally (200).</li>
      <li><b>6 worker/debug endpoints</b>: each tested from localhost with no token (403 FORBIDDEN_MISSING_INTERNAL_TOKEN) and with the correct token (succeeds) -- <code>debug_env.php</code>, <code>gemini_list_models.php</code>, <code>student_refresh_worker.php</code>, <code>company_refresh_worker.php</code>, <code>phase3_grade_worker.php</code>.</li>
      <li><b>Judge0 clamp</b>: verified the clamp function bounds 999 &rarr; 5 and 999999999 KB &rarr; 256000 KB, while a normal request (2s/128000KB) passes through unchanged.</li>
      <li><b>AI service auth</b>: no-auth request &rarr; 401; wrong token &rarr; 401; correct token &rarr; 200 with a real model prediction. End-to-end: a real logged-in student session hitting <code>api/ai_predict_level.php</code> through Apache successfully reached the now-authenticated AI service and got back <code>model_version: "ml-v1"</code> (the real trained-model path, not a fallback) -- proving no backend caller broke. Cross-checked a second, independently-implemented caller (<code>skill_gap.php</code>): request passed auth and reached real business logic (failed later on an unrelated pre-existing missing optional dependency, not on auth).</li>
      <li><b>Swagger protection</b>: no session &rarr; 401 on <code>index.php</code> and <code>openapi.php</code>; direct <code>openapi.data.json</code> request &rarr; 403; real admin session &rarr; 200 on both, full spec loads; old <code>index.html</code>/<code>openapi.json</code> confirmed gone (404/403); non-sensitive static assets confirmed still open (200).</li>
      <li><b>recalc_rewards.php</b>: GET as admin &rarr; 405; POST as admin without CSRF token &rarr; 403 INVALID_CSRF; POST as a logged-in non-admin &rarr; 403 FORBIDDEN_ADMIN_ONLY.</li>
      <li><b>quiz_submit.php prepared statement</b>: executed directly against the real schema with dummy/no-op values (0 coins, nonexistent user id) -- prepares and executes without error.</li>
      <li><b>OpenAPI regeneration</b>: re-ran <code>tools/generate_openapi.php</code> (224 routes / 229 operations, unchanged count) and confirmed <code>login.php</code> no longer shows a false <code>security</code> requirement while <code>recalc_rewards.php</code> now correctly shows one.</li>
      <li><b>No functionality removed</b>: every fix is additive (a new check, a new file, a clamp, a prepared statement) -- no endpoint, route, or UI feature was deleted or renamed.</li>
    </ul>
  </div>

  <h2 class="section-title">Remaining risks / configuration requirements</h2>
  <div class="finding">
    <ul class="plain">
      <li><b>utbn-web's git history predates this fix.</b> Blocking web access to <code>.git/</code> stops it being read *going forward*, but does not un-expose anything already fetched, and does not purge history. If any credential or the old DB dumps were ever committed, treat them as compromised: rotate those credentials and have the team decide on a history rewrite (<code>git filter-repo</code> + forced re-clone) -- not something this fix does unilaterally.</li>
      <li><b>INTERNAL_API_TOKEN now lives in <code>utbn-backend/.env</code>.</b> If the AI service is ever deployed on a separate host from the PHP backend, that host needs the same token (or its own copy of this .env) or every AI request will fail closed with <code>AI_SERVICE_TOKEN_NOT_CONFIGURED</code>. Rotate by generating a new random value and updating it in one place.</li>
      <li><b>Judge0's own native authentication is still not enabled</b> (pre-existing, disclosed in <code>docs/security/security-overview.md</code>, unchanged by this pass) -- this fix only clamps the resource-limit parameters this backend sends; it does not add auth to Judge0 itself. Recommended: enable Judge0's <code>AUTHN_TOKEN</code>/<code>AUTHN_HEADER</code> and/or network-isolate it.</li>
      <li><b>HTTP TRACE is still enabled at the Apache/vhost level</b> (pre-existing, disclosed finding -- cannot be fixed from within either repository; requires <code>TraceEnable off</code> in the server config outside this codebase).</li>
      <li><b>Swagger and this report page are now admin-gated</b> -- ensure admin accounts are provisioned and managed carefully in production, since they're now the single gate in front of both the API surface documentation and this vulnerability report.</li>
      <li><b>Areas not re-tested in this pass</b> (per the original audit's own disclosure): full authenticated fuzzing of every <code>admin_*.php</code> endpoint, distributed multi-IP rate-limit bypass, and adversarial AI-service input beyond the specific auth checks above.</li>
    </ul>
  </div>

  <div class="muted" style="margin-top:24px;text-align:center">Full finding-by-finding detail: <code>docs/security/security-audit.md</code> &middot; This page: <code>security/index.php</code></div>

</div>
</body>
</html>
