<?php
require __DIR__ . "/db.php";
require_login();

$user_id = (int)$_SESSION["user_id"];

$stmt = $conn->prepare("
  SELECT u.id, u.full_name, u.email, u.phone, u.created_at, sp.avatar_path
  FROM users u
  LEFT JOIN student_profiles sp ON sp.user_id = u.id
  WHERE u.id=? LIMIT 1
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$res = $stmt->get_result();

if ($row = $res->fetch_assoc()) {
  json_out($row);
}

json_out(["error"=>"USER_NOT_FOUND"],404);
