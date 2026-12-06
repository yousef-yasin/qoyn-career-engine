<?php
/**
 * utbn-backend/tools/tests/phase3_skill_evidence_test.php
 *
 * Stage 1 (approved item 4): the "Array" skill bug in phase3_write_skill_evidence().
 *
 *   C:\xampp\php\php.exe tools\tests\phase3_skill_evidence_test.php
 *
 * Calls the REAL function (api/phase3/team_lib.php) with an in-memory stub
 * connection that records every statement. NEVER touches any database.
 * Covers both persisted skills_json shapes -- legacy bare strings and
 * QOYN-converted {name,level,weight} objects -- plus malformed entries.
 */
if (PHP_SAPI !== "cli") { http_response_code(404); exit; }
require_once __DIR__ . "/../../api/phase3/team_lib.php";

final class SkillStubResult { public function fetch_assoc() { return null; } }   // "not found" -> create path
final class SkillStubStmt {
  public $insert_id = 0; private string $sql; private array $vars = [];
  public function __construct(string $sql) { $this->sql = $sql; }
  public function bind_param($types, &...$vars) { $this->vars = $vars; return true; }
  public function execute() {
    SkillStubConn::$log[] = [$this->sql, array_map(fn($v) => $v, $this->vars)];
    $this->insert_id = 900000 + count(SkillStubConn::$log);
    return true;
  }
  public function get_result() { return new SkillStubResult(); }
  public function close() { return true; }
}
final class SkillStubConn extends mysqli {
  public static array $log = [];
  public function __construct() {}
  #[\ReturnTypeWillChange] public function prepare(string $query) { return new SkillStubStmt($query); }
}

$pass = 0; $fail = 0;
function check(string $name, bool $ok, string $detail = ""): void {
  global $pass, $fail;
  if ($ok) { $pass++; echo "  PASS  {$name}\n"; } else { $fail++; echo "  FAIL  {$name}" . ($detail ? " -- {$detail}" : "") . "\n"; }
}

/** Runs the real function; returns [created skill names, user_skills writes, PHP warnings]. */
function run_case(array $skills): array {
  SkillStubConn::$log = [];
  $warnings = [];
  set_error_handler(function ($no, $str) use (&$warnings) { $warnings[] = $str; return true; });
  phase3_write_skill_evidence(new SkillStubConn(), 999999, 123456, $skills);
  restore_error_handler();
  $created = []; $evidence = 0;
  foreach (SkillStubConn::$log as [$sql, $vars]) {
    if (stripos($sql, "INSERT INTO skills") !== false) $created[] = $vars[1];
    if (stripos($sql, "INSERT INTO user_skills") !== false) $evidence++;
  }
  return [$created, $evidence, $warnings];
}

echo "phase3_write_skill_evidence()\n";

[$c, $e, $w] = run_case(["Python", "  SQL  ", "React"]);
check("legacy string skills unchanged", $c === ["Python", "SQL", "React"] && $e === 3 && !$w, json_encode([$c, $e, $w]));

[$c, $e, $w] = run_case([["name" => "PostgreSQL", "level" => "intermediate", "weight" => 0.4],
                         ["name" => " Docker ", "level" => "beginner", "weight" => 0.2]]);
check("object skills use their name", $c === ["PostgreSQL", "Docker"] && $e === 2 && !$w, json_encode([$c, $e, $w]));
check("no skill named 'Array' is created", !in_array("Array", $c, true));

[$c, $e, $w] = run_case(["Go", ["name" => "Rust", "level" => "advanced"]]);
check("mixed shapes", $c === ["Go", "Rust"] && $e === 2 && !$w, json_encode([$c, $e, $w]));

[$c, $e, $w] = run_case([null, 5, true, 3.5, ["level" => "x"], ["name" => ""], ["name" => "   "], ["name" => ["nested"]], ""]);
check("malformed entries are skipped, nothing written, no warnings", $c === [] && $e === 0 && !$w, json_encode([$c, $e, $w]));

[$c, $e, $w] = run_case([]);
check("empty list writes nothing", $c === [] && $e === 0);

// The same real task shape the live DB holds (QOYN-converted task skills_json), decoded the way
// partner_review_save.php decodes it.
$real = json_decode('[{"name":"FastAPI","level":"intermediate","weight":0.35},{"name":"PostgreSQL","level":"intermediate","weight":0.25}]', true);
[$c, $e, $w] = run_case($real);
check("decoded skills_json objects (partner_review_save.php path)", $c === ["FastAPI", "PostgreSQL"] && $e === 2 && !$w, json_encode([$c, $e, $w]));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
