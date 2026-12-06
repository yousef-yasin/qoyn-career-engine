<?php
// utbn-backend/api/discover_path_questions.php
//
// "Discover Your Best Path" — returns the fixed questionnaire so the
// frontend never hardcodes a second copy of it. Single source of truth:
// lib/path_discovery.php's qoyne_path_discovery_questions().
require_once __DIR__ . '/require_student.php';
require_once __DIR__ . '/../lib/path_discovery.php';

echo json_encode([
  "ok" => true,
  "questions" => qoyne_path_discovery_questions(),
], JSON_UNESCAPED_UNICODE);
