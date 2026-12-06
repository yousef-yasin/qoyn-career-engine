<?php
// config/openai.php
// يقرأ OPENAI_API_KEY من ملف .env الموجود داخل utbn-backend

$envPath = __DIR__ . "/../.env";

// Security hardening (QOYN Security Audit - Finding C3/H2): no hardcoded
// fallback key (confirmed working from utbn-backend/.env only - same
// pattern already used in lib/gemini_client.php).
$OPENAI_API_KEY = "";
$OPENAI_MODEL = "gpt-4o-mini";

// Security hardening (QOYN Security Audit - Finding C3/H2): parse_ini_file()
// fails outright on this project's real .env file (comment lines containing
// parentheses trip PHP's INI scanner even in RAW mode - confirmed: it was
// silently causing this file to always fall back to the hardcoded key
// above). Same tolerant KEY=VALUE parser already used correctly in
// lib/gemini_client.php, lib/github_app_client.php and lib/mailer.php.
if (file_exists($envPath)) {
  $env = [];
  $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
  if ($lines) {
    foreach ($lines as $line) {
      $line = trim($line);
      if ($line === "" || $line[0] === "#" || $line[0] === ";") continue;
      if (strpos($line, "=") === false) continue;
      [$k, $v] = explode("=", $line, 2);
      $k = trim($k);
      $v = trim($v);
      if (strlen($v) >= 2) {
        $first = $v[0]; $last = $v[strlen($v) - 1];
        if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
          $v = substr($v, 1, -1);
        }
      }
      if ($k !== "") $env[$k] = $v;
    }
  }

  if (isset($env["OPENAI_API_KEY"]) && $env["OPENAI_API_KEY"] !== "") {
    $OPENAI_API_KEY = $env["OPENAI_API_KEY"];
  }
  if (isset($env["OPENAI_MODEL"]) && $env["OPENAI_MODEL"] !== "") {
    $OPENAI_MODEL = $env["OPENAI_MODEL"];
  }
}

define("OPENAI_API_KEY", $OPENAI_API_KEY);
define("OPENAI_MODEL", $OPENAI_MODEL);
