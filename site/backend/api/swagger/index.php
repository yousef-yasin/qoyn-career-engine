<?php
// Security hardening (docs/security/security-audit.md, Finding 5): this
// page and the spec it loads (openapi.php) previously had no access
// control at all -- anyone could browse the full internal API surface
// (every endpoint path/parameter/auth requirement) without logging in.
// Reuses the exact same admin gate every admin_*.php backend endpoint
// already requires -- no new auth mechanism introduced.
require_once __DIR__ . "/../require_admin.php";
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>QOYN / UTBN Backend API Docs</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" href="assets/favicon-32x32.png" sizes="32x32">
  <link rel="icon" href="assets/favicon-16x16.png" sizes="16x16">
  <link rel="stylesheet" href="assets/swagger-ui.css">
  <style>
    body { margin: 0; background: #fafafa; }
    .topbar { display: none; }
  </style>
</head>
<body>
  <div id="swagger-ui"></div>
  <script src="assets/swagger-ui-bundle.js"></script>
  <script src="assets/swagger-ui-standalone-preset.js"></script>
  <script>
    window.onload = function () {
      window.ui = SwaggerUIBundle({
        url: "./openapi.php",
        dom_id: "#swagger-ui",
        presets: [SwaggerUIBundle.presets.apis, SwaggerUIStandalonePreset],
        layout: "StandaloneLayout",
        deepLinking: true,
        withCredentials: true
      });
    };
  </script>
</body>
</html>
