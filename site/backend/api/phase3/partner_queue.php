<?php
// utbn-backend/api/phase3/partner_queue.php
require_once __DIR__ . "/../_phase3_bootstrap.php";

require_partner();
$company_id = require_partner_company_id(); // Phase 3.3 (D1, APPROVED)

$status = strtoupper(trim((string)($_GET["status"] ?? "SUBMITTED"))); // SUBMITTED / REVIEWED / ALL
$allowed = ["SUBMITTED", "REVIEWED", "ALL"];
if (!in_array($status, $allowed, true)) $status = "SUBMITTED";

// نجيب آخر submission لكل (task_id, student_id)
$sql = "
SELECT
  s.id AS submission_id,
  s.project_id,
  p.capstone_title AS project_title,
  s.task_id,
  t.task_code,
  t.role_name,
  t.description AS task_description,
  t.acceptance_json,
  s.student_id,
  u.full_name AS student_name,
  t.status AS task_status,
  s.repo_url,
  s.zip_path,
  s.notes,
  s.submitted_at,
  s.score,
  s.decision,
  s.ai_grade_status,
  s.ai_grade_json,
  r.rating AS partner_rating,
  r.final_decision AS partner_final_decision,
  r.comment AS partner_comment,
  r.created_at AS partner_reviewed_at
FROM phase3_task_submissions s
JOIN (
  SELECT task_id, student_id, MAX(submitted_at) AS mx
  FROM phase3_task_submissions
  GROUP BY task_id, student_id
) last ON last.task_id=s.task_id AND last.student_id=s.student_id AND last.mx=s.submitted_at
JOIN phase3_tasks t ON t.id=s.task_id
JOIN partner_phase3_projects p ON p.id=s.project_id
JOIN users u ON u.id=s.student_id
LEFT JOIN phase3_partner_reviews r
  ON r.project_id=s.project_id
 AND r.task_id=s.task_id
 AND r.student_id=s.student_id
WHERE p.company_id=?
";

if ($status !== "ALL") {
  $sql .= " AND t.status=? ";
}

$sql .= " ORDER BY s.submitted_at DESC ";

$q = $conn->prepare($sql);
if (!$q) json_out(["ok"=>false,"error"=>"PREPARE_FAILED"], 500);

if ($status !== "ALL") {
  $q->bind_param("is", $company_id, $status);
} else {
  $q->bind_param("i", $company_id);
}

$q->execute();
$items = $q->get_result()->fetch_all(MYSQLI_ASSOC);

// Security hardening (QOYN Security Audit - Finding C2): ai_grade_json can
// contain absolute server filesystem paths -- phase3_gates()'s stack-
// mismatch rejections embed app_root/root directly into an "issues[].file"
// field, and a failed evidence build embeds the whole evidence dict (incl.
// artifact_dir_abs) as free text. Same redaction rule as
// phase2_submit_project.php/company_phase2_queue.php/
// student_profile_phase2.php; re-encoded back to a JSON string to keep
// this field's existing type contract (company_reviews.php already
// tolerates either shape, but nothing else needs to change to know that).
require_once __DIR__ . "/../../lib/evidence_redaction.php";
foreach ($items as &$item) {
  if (!empty($item["ai_grade_json"])) {
    $grade = json_decode($item["ai_grade_json"], true);
    if (is_array($grade)) {
      $item["ai_grade_json"] = json_encode(
        qoyne_redact_evidence_for_client($grade, ""),
        JSON_UNESCAPED_UNICODE
      );
    }
  }
}
unset($item);

json_out(["ok"=>true, "items"=>$items]);
