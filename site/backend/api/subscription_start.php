<?php
require __DIR__ . "/db.php";

// This endpoint activates a subscription with NO payment step at all --
// "MVP: manual activation" originally meant an admin manually granting a
// subscription, not a student self-service call. It was previously gated
// only by require_login(), so any logged-in account could grant itself a
// free active subscription by calling this directly (no frontend page
// actually wires up to it -- confirmed nothing in utbn-web references
// subscription_start.php). Locked to admin-only until real payment
// verification exists; still usable for an admin to manually activate a
// subscription, matching the original MVP intent.
require_once __DIR__ . "/require_admin.php";

require_once __DIR__ . "/csrf.php";
csrf_verify_request();

$data = json_decode(file_get_contents("php://input"), true) ?: [];

$user_id = (int)($data["user_id"] ?? ($_POST["user_id"] ?? 0));
if ($user_id <= 0) json_out(["ok"=>false,"error"=>"MISSING_USER_ID"], 400);

$plan = $data["plan"] ?? ($_POST["plan"] ?? "monthly"); // monthly|yearly (admin manual activation)
if ($plan !== "monthly" && $plan !== "yearly") json_out(["error"=>"BAD_PLAN"], 400);

$start = date("Y-m-d H:i:s");
$end = ($plan === "monthly") ? date("Y-m-d H:i:s", strtotime("+30 days")) : date("Y-m-d H:i:s", strtotime("+365 days"));

$stmt = $conn->prepare("INSERT INTO subscriptions (user_id, plan, status, start_at, end_at) VALUES (?,?, 'active', ?, ?)");
$stmt->bind_param("isss", $user_id, $plan, $start, $end);
$stmt->execute();

json_out(["ok"=>true, "plan"=>$plan, "start_at"=>$start, "end_at"=>$end]);
