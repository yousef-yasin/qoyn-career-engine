<?php
// utbn-backend/api/admin_company_delete.php
//
// Admin-only, POST-only, permanent deletion of a company/partner account
// and every piece of data belonging exclusively to it. See
// lib/company_deletion.php for the full dependency map and exactly what
// is deleted vs. scrubbed vs. deliberately left alone (student-owned
// data is never deleted).
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/require_admin.php";
require_once __DIR__ . "/csrf.php";
require_once __DIR__ . "/../lib/company_deletion.php";
header("Content-Type: application/json; charset=utf-8");

csrf_verify_request();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}

// Trust only the server-verified integer id from the POST body -- never a
// client-supplied name/email, and the id's existence is re-verified
// inside qoyne_delete_company_completely() itself before anything is
// touched.
$input = json_decode(file_get_contents("php://input"), true);
$companyId = (int)($input["company_id"] ?? 0);
if ($companyId <= 0) {
  json_out(["ok" => false, "error" => "INVALID_COMPANY_ID"], 400);
}

$adminId = (int)($_SESSION["user_id"] ?? 0);
error_log("[admin_company_delete.php] Admin user_id={$adminId} requested deletion of company_id={$companyId}");

[$success, $result] = qoyne_delete_company_completely($conn, $companyId);

if (!$success) {
  $status = ($result["error"] ?? "") === "COMPANY_NOT_FOUND" ? 404 : 500;
  json_out(["ok" => false, "error" => $result["error"] ?? "DELETE_FAILED"], $status);
}

json_out(["ok" => true] + $result);
