<?php
// utbn-backend/api/phase3/partner_projects.php
require_once __DIR__ . "/../_phase3_bootstrap.php";

require_partner();
$company_id = require_partner_company_id(); // Phase 3.3 (D1, APPROVED)

$q = $conn->prepare("
  SELECT
    p.id AS project_id,
    p.capstone_title,
    p.status,
    p.luma_status,
    p.created_at,
    CASE
      WHEN p.final_report_json IS NULL OR p.final_report_json = '' THEN 0
      ELSE 1
    END AS has_report,
    (SELECT COUNT(*) FROM phase3_tasks t WHERE t.project_id=p.id) AS tasks_count,
    (SELECT COUNT(*) FROM phase3_task_submissions s WHERE s.project_id=p.id) AS submissions_count,
    r.repo_full_name,
    r.repo_html_url
  FROM partner_phase3_projects p
  LEFT JOIN phase3_project_repos r ON r.project_id = p.id
  WHERE p.company_id=?
  ORDER BY p.created_at DESC
");
if (!$q) json_out(["ok"=>false,"error"=>"PREPARE_FAILED"], 500);
$q->bind_param("i", $company_id);
$q->execute();

json_out(["ok"=>true, "projects"=>$q->get_result()->fetch_all(MYSQLI_ASSOC)]);
