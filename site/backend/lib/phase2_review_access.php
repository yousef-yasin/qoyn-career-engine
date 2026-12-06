<?php
/**
 * Who may see and review a student's Phase 2 submission (company side).
 *
 * Before this, any partner account could list, download and review every
 * Phase 2 submission (company_phase2_queue / _download / _review_submit had
 * a role check only). Phase 2 projects have no company column: they are
 * platform-curated, built from QOYN playlists for the student's path.
 * Decision (2026-12-05): a partner may review a submission when EITHER
 *   1. its company (partners.id) is listed in PHASE2_REVIEWER_PARTNER_IDS in
 *      .env (QOYN staff reviewers; comma-separated partners.id values), OR
 *   2. its company has a live opportunity (status OPEN or MATCHING) on the
 *      project's career path (company_opportunities.path_id =
 *      phase2_projects.path_id).
 * Everyone else is refused. No schema change.
 *
 * The company is resolved exactly like require_partner_company_id()
 * (api/_phase3_bootstrap.php): session email -> partners.id.
 */
require_once __DIR__ . "/service_urls.php";

const QOYNE_P2_OPPORTUNITY_STATUSES = "'OPEN','MATCHING'";

/** @return int[] partners.id values allowed to review every Phase 2 submission. */
function qoyne_phase2_reviewer_allowlist(): array {
  $env = qoyne_service_urls_parsed_env();
  $raw = (string)(getenv("PHASE2_REVIEWER_PARTNER_IDS") ?: ($env["PHASE2_REVIEWER_PARTNER_IDS"] ?? ""));
  $ids = array_filter(array_map("intval", preg_split('/[\s,]+/', $raw) ?: []), fn($v) => $v > 0);
  return array_values(array_unique($ids));
}

/** partners.id for the logged-in partner session, or null. */
function qoyne_phase2_session_company_id(mysqli $conn): ?int {
  if (($_SESSION["role"] ?? "") !== "partner") return null;
  $email = (string)($_SESSION["email"] ?? "");
  if ($email === "") return null;
  $st = $conn->prepare("SELECT id FROM partners WHERE email = ? LIMIT 1");
  if (!$st) return null;
  $st->bind_param("s", $email);
  $st->execute();
  $row = $st->get_result()->fetch_assoc();
  return $row ? (int)$row["id"] : null;
}

/**
 * SQL condition (for a query with phase2_projects aliased $projectAlias)
 * limiting rows to projects $companyId may review, plus its bind values.
 * @return array{0: string, 1: string, 2: array}  [sql, bind types, bind values]
 */
function qoyne_phase2_reviewable_sql(int $companyId, string $projectAlias = "p"): array {
  if (in_array($companyId, qoyne_phase2_reviewer_allowlist(), true)) return ["1=1", "", []];
  return [
    "EXISTS (SELECT 1 FROM company_opportunities co
             WHERE co.company_id = ? AND co.path_id = {$projectAlias}.path_id
               AND co.status IN (" . QOYNE_P2_OPPORTUNITY_STATUSES . "))",
    "i",
    [$companyId],
  ];
}

/** May $companyId review / download submissions of Phase 2 project $projectId? */
function qoyne_phase2_company_can_review(mysqli $conn, ?int $companyId, int $projectId): bool {
  if ($companyId === null || $companyId <= 0 || $projectId <= 0) return false;
  [$cond, $types, $vals] = qoyne_phase2_reviewable_sql($companyId, "p");
  $st = $conn->prepare("SELECT 1 FROM phase2_projects p WHERE p.id = ? AND {$cond} LIMIT 1");
  if (!$st) return false;
  $types = "i" . $types;
  $args = array_merge([$projectId], $vals);
  $st->bind_param($types, ...$args);
  $st->execute();
  return (bool)$st->get_result()->fetch_row();
}
