<?php
/**
 * utbn-backend/lib/ai_pipeline_helpers.php
 *
 * Sprint 6 Phase 3 — extracted out of lib/company_ai_pipeline.php (Sprint 5.5)
 * so lib/student_ai_pipeline.php can reuse the exact same two helpers
 * instead of a second copy. Both were already named generically
 * (qoyne_pipeline_*, not qoyne_company_pipeline_*) because they were never
 * company-specific to begin with — this just gives them a home that says so.
 *
 * lib/company_ai_pipeline.php now requires this file instead of defining
 * these itself. Behavior is unchanged — this is a pure move, re-verified
 * live against the real company endpoints after the move.
 */

function qoyne_pipeline_prompt_field($value) {
  $v = trim((string)($value ?? ""));
  return $v === "" ? "not provided" : $v;
}

function qoyne_pipeline_strip_json_fences(string $text): string {
  $text = trim($text);
  $text = preg_replace('/^```(json)?/i', '', $text);
  $text = preg_replace('/```$/', '', $text);
  return trim($text);
}
