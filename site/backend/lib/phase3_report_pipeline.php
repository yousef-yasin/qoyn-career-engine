<?php
/**
 * utbn-backend/lib/phase3_report_pipeline.php
 *
 * Phase 3.4 — dedupes api/phase3/finalize.php and api/phase3/generate_report.php,
 * which had silently diverged into two near-duplicate implementations
 * (PHASE3_MASTER_BLUEPRINT.md §11 Phase 3.1 risk: "Silent duplication
 * drift"). Both endpoints now call qoyne_run_phase3_final_report() below —
 * the only difference between them is the $publish flag (finalize.php
 * also sets status='PUBLISHED'; generate_report.php does not) and which
 * legacy response key each wraps the report under, preserved so neither
 * frontend caller (company_phase3.php's "final_report" key,
 * company_analytics.php's "report" key) needs to change.
 *
 * Adopts generate_report.php's richer submissions query (student_name,
 * partner_rating, comment, selection_status, submitted_at) and its correct
 * report-unwrapping (`$aiJson["report"] ?? $aiJson`) as the one canonical
 * behavior — finalize.php's old version stored the *entire* ai-service
 * response wrapper (`{"ok":true,"report":{...},"model":"..."}`) into
 * final_report_json instead of just the report object, a real bug this
 * dedup fixes by construction, not something newly introduced.
 *
 * Score-fidelity validation (blueprint §11 Phase 3.1 AC, applies here):
 * task_breakdown[].score is AI-restated prose describing an already-real
 * number (ai-service/app.py's own prompt asks the model to summarize real
 * submission data, never to invent a task's score) — this checks that
 * restatement against the real phase3_task_submissions.score for that
 * task_code and rejects the report outright on any mismatch, rather than
 * silently saving a report whose numbers don't match the platform's own
 * stored data (D5: AI must never invent or misstate a score as
 * authoritative).
 *
 * No-submission enforcement (D5 corollary, discovered live on project 12):
 * the score-fidelity check above only ever compares a task_code that HAS a
 * real, scored submission — a task_code with zero submission rows was
 * silently unchecked, so nothing stopped the AI from inventing a full
 * PASS/FAIL narrative and a plausible-looking score for work nobody ever
 * submitted. phase3_enforce_no_submission_tasks() closes that gap
 * server-side, after the AI response comes back, regardless of what
 * Ollama returned or omitted: any real project task with no
 * phase3_task_submissions row is forced to status="NO_SUBMISSION",
 * score=null, and empty key_issues/recommended_actions (any AI commentary
 * on non-existent work is itself fabricated, not just the score/status).
 * Tasks with a real submission are passed through unchanged.
 */

// Relies on ai_post_json() and AI_BASE, both already defined by the caller
// via api/_phase3_bootstrap.php (+ the same per-file AI_BASE guard every
// phase3 endpoint already uses) before this file is required — not
// re-required here, to match lib/company_ai_pipeline.php's own convention
// of taking mysqli $conn as an explicit parameter rather than coupling to
// a bootstrap file.
require_once __DIR__ . "/service_urls.php";
if (!defined("AI_BASE")) define("AI_BASE", qoyne_ai_base_url());

/**
 * Forces every real project task with zero phase3_task_submissions rows to
 * status="NO_SUBMISSION"/score=null/empty issues+actions, overriding
 * whatever the AI returned (or omitted) for that task_code. Tasks that DO
 * have a real submission are passed through exactly as the AI returned
 * them (existing behavior, not touched). AI task_breakdown entries whose
 * task_code doesn't match any real project task are passed through
 * unchanged (out of this fix's scope — this only targets fabricated
 * scores for unsubmitted real tasks).
 */
function phase3_enforce_no_submission_tasks(array $report, array $realTasks, array $hasSubmissionByTaskCode): array {
  $byCode = [];
  foreach ((array)($report["task_breakdown"] ?? []) as $tb) {
    if (is_array($tb) && isset($tb["task_code"]) && !isset($byCode[(string)$tb["task_code"]])) {
      $byCode[(string)$tb["task_code"]] = $tb;
    }
  }

  $realCodes = [];
  $rebuilt = [];
  foreach ($realTasks as $t) {
    $code = (string)$t["task_code"];
    $realCodes[$code] = true;

    if (empty($hasSubmissionByTaskCode[$code])) {
      $rebuilt[] = [
        "task_code" => $code,
        "role_name" => $t["role_name"],
        "status" => "NO_SUBMISSION",
        "score" => null,
        "key_issues" => [],
        "recommended_actions" => [],
      ];
      continue;
    }

    if (isset($byCode[$code])) {
      $rebuilt[] = $byCode[$code];
    }
  }

  // Pass through any AI entries for task_codes outside this project's real
  // task list unchanged (defensive passthrough; not this fix's scope).
  foreach ((array)($report["task_breakdown"] ?? []) as $tb) {
    if (is_array($tb) && isset($tb["task_code"]) && !isset($realCodes[(string)$tb["task_code"]])) {
      $rebuilt[] = $tb;
    }
  }

  $report["task_breakdown"] = $rebuilt;
  return $report;
}

/**
 * @return array{0:int,1:array} [http_status, body] — body's "report" key
 *   is always the unwrapped report object; callers alias it to whatever
 *   legacy key name their own endpoint's frontend expects.
 */
function qoyne_run_phase3_final_report(mysqli $conn, int $project_id, int $company_id, bool $publish): array {
  $pq = $conn->prepare("
    SELECT id, capstone_title, capstone_description, architect_json, tasks_json, match_json, status
    FROM partner_phase3_projects
    WHERE id=? AND company_id=?
    LIMIT 1
  ");
  if (!$pq) return [500, ["ok" => false, "error" => "PREPARE_FAILED"]];
  $pq->bind_param("ii", $project_id, $company_id);
  $pq->execute();
  $proj = $pq->get_result()->fetch_assoc();
  if (!$proj) return [404, ["ok" => false, "error" => "PROJECT_NOT_FOUND"]];

  $tq = $conn->prepare("
    SELECT id, project_id, task_code, role_key, role_name, description, assigned_user_id, status
    FROM phase3_tasks
    WHERE project_id=?
    ORDER BY id ASC
  ");
  if (!$tq) return [500, ["ok" => false, "error" => "PREPARE_TASKS_FAILED"]];
  $tq->bind_param("i", $project_id);
  $tq->execute();
  $tasks = $tq->get_result()->fetch_all(MYSQLI_ASSOC);

  $sq = $conn->prepare("
    SELECT
      s.id, s.task_id, s.student_id, u.full_name AS student_name,
      s.score, s.decision, s.partner_rating, s.partner_comment, s.selection_status,
      s.grade_json, s.evidence_json, s.repo_url, s.zip_path, s.submitted_at
    FROM phase3_task_submissions s
    JOIN users u ON u.id = s.student_id
    WHERE s.project_id=?
    ORDER BY s.id DESC
  ");
  if (!$sq) return [500, ["ok" => false, "error" => "PREPARE_SUBS_FAILED"]];
  $sq->bind_param("i", $project_id);
  $sq->execute();
  $subs = $sq->get_result()->fetch_all(MYSQLI_ASSOC);

  $payload = [
    // "architect"/"tasks_json"/"match_json" were previously dumped here in
    // full (13.8KB/10.7KB/5.2KB for a typical project) -- entirely
    // redundant with the "tasks" array below, which already carries the
    // clean per-task fields the report actually needs. Reproduced live:
    // that redundant bulk derailed the model into echoing match_json's own
    // "role_teams"/"unfilled_roles" sub-object back verbatim instead of
    // synthesizing the requested report schema (caught correctly by the
    // existing executive_summary validation, which fell back safely -- the
    // bug was this oversized/duplicated context, not the validation).
    "project" => [
      "id" => (int)$proj["id"],
      "title" => $proj["capstone_title"],
      "description" => $proj["capstone_description"],
      "status" => $proj["status"],
    ],
    "tasks" => array_map(function ($t) {
      return [
        "id" => (int)$t["id"],
        "project_id" => (int)$t["project_id"],
        "task_code" => $t["task_code"],
        "role_key" => $t["role_key"],
        "role_name" => $t["role_name"],
        "description" => $t["description"],
        "assigned_user_id" => (int)($t["assigned_user_id"] ?? 0),
        "status" => $t["status"],
      ];
    }, $tasks),
    "submissions" => array_map(function ($s) {
      return [
        "submission_id" => (int)$s["id"],
        "task_id" => (int)$s["task_id"],
        "student_id" => (int)$s["student_id"],
        "student_name" => $s["student_name"],
        "score" => is_null($s["score"]) ? null : (float)$s["score"],
        "decision" => (string)($s["decision"] ?? ""),
        "partner_rating" => is_null($s["partner_rating"]) ? null : (int)$s["partner_rating"],
        "partner_comment" => (string)($s["partner_comment"] ?? ""),
        "selection_status" => (string)($s["selection_status"] ?? ""),
        "grade" => json_decode($s["grade_json"] ?? "{}", true),
        "evidence" => json_decode($s["evidence_json"] ?? "{}", true),
        "repo_url" => $s["repo_url"],
        "zip_path" => $s["zip_path"],
        "submitted_at" => $s["submitted_at"],
      ];
    }, $subs),
  ];

  $ai = ai_post_json(AI_BASE . "/phase3/final_report", $payload, 300);
  if (empty($ai["ok"])) {
    return [502, ["ok" => false, "error" => "AI_FINAL_REPORT_FAILED", "ai" => $ai]];
  }

  $aiJson = $ai["json"] ?? [];
  $report = $aiJson["report"] ?? $aiJson;
  if (!is_array($report)) {
    return [500, ["ok" => false, "error" => "INVALID_AI_REPORT"]];
  }

  // ---- Score-fidelity check: task_breakdown[].score must match the real
  // stored phase3_task_submissions.score for that task_code, or the report
  // is rejected outright rather than saved with a misstated number. ----
  $taskCodeById = [];
  foreach ($tasks as $t) $taskCodeById[(int)$t["id"]] = $t["task_code"];

  $realScoreByTaskCode = [];
  $hasSubmissionByTaskCode = [];
  foreach ($subs as $s) { // ordered by s.id DESC — first occurrence per task is the latest submission
    $code = $taskCodeById[(int)$s["task_id"]] ?? null;
    if ($code === null) continue;
    $hasSubmissionByTaskCode[$code] = true; // any submission row counts, scored or not
    if (isset($realScoreByTaskCode[$code]) || is_null($s["score"])) continue;
    $realScoreByTaskCode[$code] = (float)$s["score"];
  }

  $mismatches = [];
  foreach ((array)($report["task_breakdown"] ?? []) as $tb) {
    if (!is_array($tb) || !isset($tb["task_code"], $tb["score"])) continue;
    $code = (string)$tb["task_code"];
    if (!isset($realScoreByTaskCode[$code]) || !is_numeric($tb["score"])) continue;
    if (abs((float)$tb["score"] - $realScoreByTaskCode[$code]) > 0.01) {
      $mismatches[] = ["task_code" => $code, "ai_score" => (float)$tb["score"], "real_score" => $realScoreByTaskCode[$code]];
    }
  }
  if ($mismatches) {
    return [502, [
      "ok" => false, "error" => "SCORE_FIDELITY_MISMATCH",
      "message" => "The generated report restated a task score that does not match the real stored score. Rejected — regenerate.",
      "mismatches" => $mismatches
    ]];
  }

  $report = phase3_enforce_no_submission_tasks($report, $tasks, $hasSubmissionByTaskCode);

  $report_json = json_encode($report, JSON_UNESCAPED_UNICODE);
  $newStatus = $publish ? "PUBLISHED" : $proj["status"];

  if ($publish) {
    $up = $conn->prepare("UPDATE partner_phase3_projects SET final_report_json=?, status='PUBLISHED' WHERE id=? AND company_id=?");
  } else {
    $up = $conn->prepare("UPDATE partner_phase3_projects SET final_report_json=? WHERE id=? AND company_id=?");
  }
  if (!$up) return [500, ["ok" => false, "error" => "PREPARE_UPDATE_FAILED"]];
  $up->bind_param("sii", $report_json, $project_id, $company_id);
  $up->execute();

  return [200, [
    "ok" => true,
    "project_id" => $project_id,
    "status" => $newStatus,
    "report" => $report
  ]];
}
