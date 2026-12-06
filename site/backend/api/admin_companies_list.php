<?php
// utbn-backend/api/admin_companies_list.php
//
// Admin-only: every registered company/partner account, for the "Manage
// Companies" section on dashboard.php. Read-only -- no session/CSRF
// concerns beyond the existing admin auth gate.
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/require_admin.php";
header("Content-Type: application/json; charset=utf-8");

$sql = "
  SELECT p.id AS company_id, u.id AS partner_user_id, p.company_name, p.email, p.status, p.created_at
  FROM partners p
  LEFT JOIN users u ON u.email = p.email AND u.role = 'partner'
  ORDER BY p.id DESC
";
$res = $conn->query($sql);
$items = [];
while ($row = $res->fetch_assoc()) {
  $items[] = [
    "company_id"      => (int)$row["company_id"],
    "partner_user_id" => $row["partner_user_id"] !== null ? (int)$row["partner_user_id"] : null,
    "company_name"    => (string)$row["company_name"],
    "email"           => (string)$row["email"],
    "status"          => (string)($row["status"] ?? "active"),
    "created_at"      => $row["created_at"],
  ];
}

json_out(["ok" => true, "items" => $items]);
