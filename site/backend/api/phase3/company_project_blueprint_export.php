<?php
// utbn-backend/api/phase3/company_project_blueprint_export.php
//
// Generates a professional PDF export of the canonical Blueprint (spec
// section 19) via tools/luma_blueprint_pdf.py (PyMuPDF -- the same PDF
// library this project already depends on). Reproducible: always rendered
// fresh from the stored blueprint_json for the requested (or latest)
// version, never from a UI screenshot.
require_once __DIR__ . "/../_phase3_bootstrap.php";
require_once __DIR__ . "/../csrf.php";

$company_id = require_partner_company_id();
csrf_verify_request();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  json_out(["ok" => false, "error" => "METHOD_NOT_ALLOWED"], 405);
}

$raw = file_get_contents("php://input");
$body = json_decode((string)$raw, true);
if (!is_array($body)) $body = $_POST;

$project_id = (int)($body["project_id"] ?? 0);
if ($project_id <= 0) json_out(["ok" => false, "error" => "MISSING_PROJECT_ID"], 400);

$stmt = $conn->prepare("SELECT id FROM partner_phase3_projects WHERE id = ? AND company_id = ? LIMIT 1");
$stmt->bind_param("ii", $project_id, $company_id);
$stmt->execute();
if (!$stmt->get_result()->fetch_assoc()) {
  json_out(["ok" => false, "error" => "PROJECT_NOT_FOUND"], 404);
}

$bpStmt = $conn->prepare("SELECT id, version, blueprint_json FROM phase3_luma_blueprints WHERE project_id = ? ORDER BY version DESC LIMIT 1");
$bpStmt->bind_param("i", $project_id);
$bpStmt->execute();
$bp = $bpStmt->get_result()->fetch_assoc();
if (!$bp) json_out(["ok" => false, "error" => "NO_BLUEPRINT_YET"], 404);

$blueprint = json_decode((string)$bp["blueprint_json"], true);
if (!is_array($blueprint)) json_out(["ok" => false, "error" => "BLUEPRINT_CORRUPT"], 500);
$blueprint["version"] = (int)$bp["version"];

$exportDir = dirname(__DIR__, 2) . "/uploads/phase3_luma_exports";
if (!is_dir($exportDir)) @mkdir($exportDir, 0777, true);

$tmpJson = tempnam(sys_get_temp_dir(), "luma_bp_") . ".json";
file_put_contents($tmpJson, json_encode($blueprint, JSON_UNESCAPED_UNICODE));

$outName = "blueprint_project{$project_id}_v{$bp['version']}_" . time() . ".pdf";
$outAbs = $exportDir . "/" . $outName;

$venvPython = dirname(__DIR__, 2) . "/ai-service/.venv/Scripts/python.exe";
$python = is_file($venvPython) ? $venvPython : (getenv("PYTHON_BIN") ?: "python");
$script = dirname(__DIR__, 2) . "/tools/luma_blueprint_pdf.py";

$cmd = escapeshellarg($python) . " " . escapeshellarg($script) . " --json " . escapeshellarg($tmpJson) . " --out " . escapeshellarg($outAbs);

$descriptors = [1 => ["pipe", "w"], 2 => ["pipe", "w"]];
$process = @proc_open($cmd, $descriptors, $pipes);
if (!is_resource($process)) {
  @unlink($tmpJson);
  error_log("[company_project_blueprint_export.php] proc_open failed");
  json_out(["ok" => false, "error" => "PDF_PROC_OPEN_FAILED"], 500);
}

$timeout = 30;
$start = time();
while (true) {
  $status = proc_get_status($process);
  if (!$status["running"]) break;
  if ((time() - $start) > $timeout) {
    proc_terminate($process, 9);
    @unlink($tmpJson);
    json_out(["ok" => false, "error" => "PDF_TIMEOUT"], 504);
  }
  usleep(100000);
}

$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);
@unlink($tmpJson);

if ($exitCode !== 0 || !is_file($outAbs)) {
  error_log("[company_project_blueprint_export.php] PDF generation failed code={$exitCode} stderr=" . mb_substr((string)$stderr, 0, 1000));
  json_out(["ok" => false, "error" => "PDF_GENERATION_FAILED"], 500);
}

$userId = (int)($_SESSION["user_id"] ?? 0);
$meta = json_encode(["version" => (int)$bp["version"], "file" => $outName], JSON_UNESCAPED_UNICODE);
$audit = $conn->prepare("INSERT INTO phase3_luma_audit_log (project_id, actor_user_id, actor_role, action, metadata_json) VALUES (?, ?, 'partner', 'export_pdf', ?)");
$audit->bind_param("iis", $project_id, $userId, $meta);
$audit->execute();

header("Content-Type: application/pdf");
header("Content-Disposition: attachment; filename=\"blueprint-project-{$project_id}-v{$bp['version']}.pdf\"");
readfile($outAbs);
exit;
