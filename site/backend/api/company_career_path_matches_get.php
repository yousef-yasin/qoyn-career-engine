<?php
// utbn-backend/api/company_career_path_matches_get.php
//
// Read-back of persisted deterministic Company -> Career Path match
// results (company_career_path_matches) -- verification/UI visibility.

require_once __DIR__ . "/_phase3_bootstrap.php";

$company_id = require_partner_company_id();

$stmt = $conn->prepare("
  SELECT m.path_id, lp.title AS path_title, lp.role_key, m.coverage_score, m.rrf_score,
         m.fit_label, m.algorithm_version, m.reason, m.created_at, m.updated_at
  FROM company_career_path_matches m
  JOIN learning_paths lp ON lp.id = m.path_id
  WHERE m.company_id = ?
  ORDER BY m.rrf_score DESC, m.path_id ASC
");
$stmt->bind_param("i", $company_id);
$stmt->execute();

json_out(["ok" => true, "company_id" => $company_id, "matches" => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);
