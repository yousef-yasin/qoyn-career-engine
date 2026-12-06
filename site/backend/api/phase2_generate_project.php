<?php
// Security hardening (QOYN Security Audit - Finding M1): config/db.php
// (required below) contains NO session code at all, unlike api/db.php --
// so simply removing session_start() here would silently break login for
// this endpoint. Use the same dedicated, hardened session bootstrap
// account_change_password.php already uses for exactly this shape
// (session hardening + config/db.php together) instead.
require_once __DIR__ . "/session_bootstrap.php";
require_once __DIR__ . "/../config/db.php";

header("Content-Type: application/json; charset=utf-8");

if (!isset($_SESSION["user_id"])) {
    http_response_code(401);
    echo json_encode(["ok"=>false,"error"=>"NOT_LOGGED_IN"]);
    exit;
}

$user_id = (int)$_SESSION["user_id"];

// هنا جيب role و path من جدولك الحالي
$role_key = "fullstack"; // مؤقتاً
$path_title = "Full Stack Development"; // مؤقتاً

// جيب البلاي ليستات من DB حسب path_id
$playlists = [
    ["name"=>"PHP Basics","description"=>"variables, forms, sessions"],
    ["name"=>"MySQL CRUD","description"=>"select, insert, update, delete"]
];

$payload = [
    "role_key" => $role_key,
    "path_title" => $path_title,
    "playlists" => $playlists,
    "base_coins" => 2000
];

require_once __DIR__ . "/../lib/service_urls.php";
$ch = curl_init(qoyne_ai_base_url() . "/phase2/generate");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
$response = curl_exec($ch);
curl_close($ch);

$data = json_decode($response, true);

if (!$data || !$data["ok"]) {
    error_log("[phase2_generate_project.php] AI_FAILED raw=" . substr((string)$response, 0, 500));
    echo json_encode(["ok"=>false,"error"=>"AI_FAILED"]);
    exit;
}

$project_json = json_encode($data["project"], JSON_UNESCAPED_UNICODE);

$stmt = $conn->prepare("INSERT INTO phase2_projects (user_id, role_key, path_title, project_json, base_coins) VALUES (?,?,?,?,?)");
$stmt->bind_param("isssi", $user_id, $role_key, $path_title, $project_json, $payload["base_coins"]);
$stmt->execute();

echo json_encode([
    "ok"=>true,
    "project"=>$data["project"]
]);