/** Proposed team allocation (GET /v1/allocation): CP-SAT over recorded skill evidence. Types are GENERATED from
 * packages/shared/schemas/openapi.json. All text via textContent. The page shows a proposal; the company decides. */
import "./styles.css";
import "./allocation.css";
import type { components } from "./api/schema";

type S = components["schemas"];
type Result = S["AllocationResponse"];
type Team = S["ProposedTeam"];
type Metrics = S["AllocationMetrics"];
type Matched = S["MatchedRequirement"];
type Proposal = S["AllocationProposal"];
type ProposalList = S["ProposalList"];

function h(tag: string, attrs: Record<string, string> = {}, ...kids: (Node | string | null)[]): HTMLElement {
  const e = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs)) e.setAttribute(k, v);
  for (const c of kids) if (c !== null) e.append(c);
  return e;
}
const pct = (v: number | null | undefined) => (v === null || v === undefined ? "n/a" : `${v.toFixed(1)}%`);
type Kind = "data" | "calc" | "decision";
const KIND: Record<Kind, string> = { data: "Source data", calc: "Calculated", decision: "Optimizer proposal" };
const badge = (k: Kind) => h("span", { class: `kind kind-${k}`, title: KIND[k] }, KIND[k]);
/** Evidence state chip: Verified / Unverified / No recorded evidence (never "missing skill"). */
const STATE: Record<string, [string, string]> = {
  verified: ["Verified", "ev-verified"], unverified: ["Unverified", "ev-unverified"],
  no_recorded_evidence: ["No recorded evidence", "ev-none"],
};
const state = (s: string) => h("span", { class: `ev ${STATE[s]?.[1] ?? ""}` }, STATE[s]?.[0] ?? s);
const level = (p: string) => (p === "unknown" ? "level unknown" : p);
/** Text with optional line-break points after "_" and "/" (codes like FRONTEND_DASHBOARD), never inside words. */
function brk(s: string): DocumentFragment {
  const f = document.createDocumentFragment();
  s.split(/(?<=[_/])/).forEach((p, i) => { if (i) f.append(document.createElement("wbr")); f.append(p); });
  return f;
}
const list = (xs: string[]) => xs.join(", ");
const short = (s: string, n = 48) => (s.length > n ? s.slice(0, n - 1) + "…" : s);

function bar(value: number, cls = ""): HTMLElement {
  const b = h("span", { class: `bar ${cls}` }, h("span", { style: `width:${Math.max(0, Math.min(100, value))}%` }));
  b.setAttribute("aria-label", pct(value));
  return b;
}

function kpis(r: Result): HTMLElement {
  const o = r.comparison.optimised, d = r.data;
  const tile = (label: string, value: string, note: string) =>
    h("div", { class: "kpi" }, h("div", { class: "kpi-v" }, value), h("div", { class: "kpi-l" }, label), h("div", { class: "kpi-n" }, note));
  return h("section", { class: "kpis" },
    tile("Solver status", r.solver.status, `lexicographic, ${r.model.objective_levels.length} priority levels, ${r.solver.wall_s} s`),
    tile("Students proposed", `${o.students_placed} / ${o.eligible_students}`, `eligible students (with evidence); ${d.students_in_snapshot} in the snapshot`),
    tile("Evidence breadth", pct(o.avg_breadth_pct), `average over proposed teams; weakest ${pct(o.min_breadth_pct)}`),
    tile("Critical requirements", `${o.critical_covered} / ${o.critical_total}`, "with recorded evidence in the proposed teams"));
}

function decision(r: Result): HTMLElement {
  return h("div", { class: "why-box decision" }, h("h3", {}, "This is a proposal"),
    h("p", { class: "small" }, badge("decision"), " ", r.decision.note,
      ` Final acceptance is made by the ${r.decision.final_decision_by}.`),
    h("details", {}, h("summary", { class: "small" }, "Evidence policies used"),
      h("ul", { class: "small" }, ...r.policies.map((p) => h("li", {}, p)))));
}

function comparison(r: Result): HTMLElement {
  const cols: [keyof Result["comparison"], string][] = [["optimised", "CP-SAT proposal"], ["greedy_baseline", "Greedy baseline"],
    ["legacy_assignments", "Legacy assignments"]];
  const rows: [string, (m: Metrics) => string][] = [
    ["Students placed", (m) => `${m.students_placed} / ${m.eligible_students}`],
    ["Teams staffed", (m) => `${m.projects_staffed} / ${m.projects_ready}`],
    ["Critical requirements with evidence (of all ready projects)", (m) => `${m.critical_covered} / ${m.critical_total_ready}`],
    ["Requirements with evidence (of all ready projects)", (m) => `${m.requirements_covered} / ${m.requirements_total_ready}`],
    ["Average evidence breadth (staffed teams)", (m) => pct(m.avg_breadth_pct)],
    ["Weakest staffed team", (m) => pct(m.min_breadth_pct)],
    ["Portfolio breadth (all ready projects)", (m) => pct(m.portfolio_breadth_pct)],
    ["Hard-rule violations", (m) => String(m.constraint_violations)],
    ["Students on several projects", (m) => String(m.students_on_several_projects)],
  ];
  const chk = r.checks;
  return h("section", {}, h("h2", {}, "Proposal vs baselines (same metrics, same data)"),
    h("div", { class: "scroll" }, h("table", { class: "cmp" },
      h("thead", {}, h("tr", {}, h("th", {}, "Metric"), ...cols.map(([, l]) => h("th", {}, l)))),
      h("tbody", {}, ...rows.map(([l, f]) => h("tr", {}, h("td", {}, l), ...cols.map(([k]) => h("td", {}, f(r.comparison[k])))))))),
    h("details", {}, h("summary", {}, "Hard-rule violations of the baselines"), h("ul", { class: "small" },
      ...cols.flatMap(([k, l]) => r.comparison[k].violations.map((v) => h("li", {}, `${l}: ${v}`))))),
    h("p", { class: chk.consistent ? "ok small" : "caution small" },
      `Consistency check (plain-Python evaluator, independent of the solver): ${chk.optimum_constraint_violations.length} violations; `
      + Object.entries(chk.solver_vs_evaluator).map(([k, v]) => `${k} ${v.join(" / ")}`).join("; ")
      + ` → ${chk.consistent ? "consistent" : "MISMATCH"}.`),
    h("p", { class: "muted small" }, "Breadth counts requirements with recorded evidence (verified or not); it does not rate proficiency (levels come from verified evidence only). "
      + "Greedy: eligible students in id order join their highest-fit project with room, under the same hard rules. "
      + "Legacy: task assignments stored in the old QOYN database, measured the same way."));
}

function matchedList(ms: Matched[]): HTMLElement | string {
  if (!ms.length) return "—";
  return h("ul", { class: "evidence" }, ...ms.map((m) => h("li", {}, m.requirement, " ", state(m.state),
    h("span", { class: "muted small" }, ` ${level(m.proficiency)} ← `,
      brk(m.records.map((e) => `"${e.legacy_skill}" (${e.source}${e.level ? ", " + e.level : ", no level"})`).join("; "))))));
}

function team(t: Team): HTMLElement {
  const m = t.metrics;
  const members = h("table", { class: "members" },
    h("thead", {}, h("tr", {}, h("th", {}, "Student"), h("th", {}, "Role family"), h("th", {}, "Evidence fit"), h("th", {}, "Evidence for requirements"), h("th", {}, "Tasks"))),
    h("tbody", {}, ...t.members.map((mb) => h("tr", {},
      h("td", {}, `#${mb.student_id}`, mb.major ? h("div", { class: "muted small" }, mb.major) : null),
      h("td", {}, brk(mb.roles.join(", ") || "—"), h("div", { class: "muted small" }, `role ${mb.fit.role_alignment}`)),
      h("td", {}, h("div", {}, `${mb.fit.score}%`), h("div", { class: "muted small" },
        `${mb.fit.verified_matches} verified · ${mb.fit.known_level_matches} verified level · ${mb.fit.unknown_level_matches} unknown level`)),
      h("td", {}, matchedList(mb.fit.matched)),
      h("td", { class: "small" }, ...mb.tasks.flatMap((c, i) => (i ? [", ", brk(c)] : [brk(c)])))))));
  const reqs = h("ul", { class: "skills-cov" }, ...t.requirements.map((q) => h("li", {},
    h("span", { class: "sk-name" }, q.skill, q.critical ? h("span", { class: "tag" }, "critical") : null),
    state(q.status),
    h("span", { class: "muted small" }, q.holders.length
      ? q.holders.map((x) => `#${x.student_id} (${level(x.proficiency)})`).join(", ")
      : q.pool_has_evidence ? "another eligible student has evidence" : "no eligible student has recorded evidence"))));
  const tasks = h("ul", { class: "small" }, ...t.tasks.map((k) => h("li", {}, brk(k.code), ` → #${k.owner}: `,
    k.owner_has_evidence ? `evidence for ${list(k.owner_evidence)}` : h("span", { class: "tradeoff" }, `no recorded evidence for ${list(k.skills) || "its skills"} (every member must own a task)`),
    k.owner_role_aligned ? " · role aligned" : "")));
  return h("article", { class: "team" },
    h("header", {}, h("h3", { dir: "auto" }, `Project ${t.project_id}: ${t.title}`),
      h("div", { class: "muted" }, `${t.status ?? "—"} · ${t.task_count} tasks · ${t.members.length} members · `, badge("decision"))),
    h("div", { class: "cov" }, h("strong", {}, `Evidence breadth ${pct(m.breadth_pct)}`), bar(m.breadth_pct, "big")),
    h("p", { class: "small" }, badge("calc"),
      ` ${m.requirements_covered}/${m.requirements_total} requirements and ${m.critical_covered}/${m.critical_total} critical requirements have recorded evidence. `
      + `Of the covered weight, ${pct(m.verified_share_pct)} is verified and ${pct(m.known_level_share_pct)} has a verified level`
      + (m.known_level_avg !== null && m.known_level_avg !== undefined ? ` (average verified level ${m.known_level_avg}).` : ".")),
    m.critical_no_evidence.length ? h("p", { class: "caution" }, `No recorded evidence in this team for critical: ${list(m.critical_no_evidence)}`) : null,
    m.no_evidence_in_pool.length ? h("p", { class: "muted small" }, `Nobody in the eligible pool has recorded evidence for: ${list(m.no_evidence_in_pool)}. This is missing data, not proof the skill is absent.`) : null,
    t.warnings.length ? h("ul", { class: "small caution" }, ...t.warnings.map((w) => h("li", {}, w))) : null,
    h("div", { class: "scroll" }, members),
    h("details", {}, h("summary", {}, `Requirements (${t.requirements.length})`), reqs),
    h("details", {}, h("summary", {}, "Task owners (stage 2)"), tasks));
}

function heatmap(r: Result): HTMLElement {
  const fm = r.fit_matrix;
  const placed = new Map<number, number>();
  r.teams.forEach((t) => t.members.forEach((m) => placed.set(m.student_id, t.project_id)));
  return h("section", {}, h("h2", {}, "Evidence fit matrix (input to the model)"),
    h("div", { class: "scroll" }, h("table", { class: "heat" },
      h("thead", {}, h("tr", {}, h("th", {}, "Student"), ...fm.projects.map((p) => h("th", { title: p.title, dir: "auto" }, `P${p.id}`)))),
      h("tbody", {}, ...fm.students.map((sid, i) => h("tr", {}, h("th", {}, `#${sid}`),
        ...fm.scores[i].map((v, j) => {
          const c = h("td", { style: `--a:${(v / 100).toFixed(2)}` }, v ? String(Math.round(v)) : "·");
          if (placed.get(sid) === fm.projects[j].id) c.classList.add("chosen");
          return c;
        })))))),
    h("p", { class: "muted small" }, "Cell = % of the project's requirement weight with recorded evidence of the student. Outlined = proposed pair. "
      + "A dot (·) = no recorded evidence for any requirement: no decision variable (a role alone never creates one)."));
}

function reasoning(r: Result): HTMLElement {
  const ul = (items: string[]) => h("ul", { class: "math" }, ...items.map((x) => h("li", {}, h("code", {}, x))));
  return h("section", {}, h("h2", {}, "Mathematical model"),
    h("p", {}, `${r.model.solver}. ${r.solver.variables} variables, ${r.solver.constraints} constraints; `
      + `${r.solver.eligible_pairs} of ${r.solver.all_pairs} student–project pairs have evidence.`),
    h("h3", {}, "Decision variables"), ul(r.model.variables),
    h("h3", {}, "Constraints"), ul(r.model.constraints),
    h("h3", {}, "Objective (in priority order)"),
    h("ol", { class: "small" }, ...r.model.objective_levels.map((l) => h("li", {}, h("code", {}, l.name), ` ${l.meaning}: `,
      h("strong", {}, String(r.solver.levels[l.name] ?? "—")), ` (${r.solver.level_status[l.name] ?? "—"})`))),
    h("p", { class: "small" }, r.model.fit), h("p", { class: "small" }, `Critical: ${r.model.critical}.`),
    h("p", { class: "small" }, `Stage 2: ${r.model.stage2}.`));
}

function provenance(r: Result): HTMLElement {
  const d = r.data;
  return h("section", {}, h("h2", {}, "Data and readiness"),
    h("p", {}, badge("data"), ` Source: ${r.source} (legacy QOYN snapshot, legacy user ids only). ${d.students_in_snapshot} students; `
      + `${d.skill_records} skill records (${d.verified_records} verified, ${d.unverified_records} unverified, ${d.unknown_level_records} without a level); `
      + `${d.projects_ready} projects ready with ${d.tasks} tasks.`),
    h("p", { class: "small" }, badge("calc"), " Students: " + Object.entries(d.student_status_counts).map(([k, v]) => `${k} ${v}`).join(" · ")),
    h("details", {}, h("summary", {}, `${d.projects_not_ready.length} projects not ready`),
      h("ul", { class: "small" }, ...d.projects_not_ready.map((p) => h("li", {}, `Project ${p.project_id}`, p.title ? " " : "",
        p.title ? h("bdi", {}, short(p.title)) : null, `: ${list(p.reasons)}`)))),
    r.unstaffed_projects.length ? h("div", {}, h("h3", {}, "Ready projects without a proposed team"), h("ul", { class: "small" },
      ...r.unstaffed_projects.map((p) => h("li", {}, `Project ${p.project_id} `, h("bdi", {}, short(p.title)), ` ${p.code}: ${p.reason}.`)))) : null,
    d.ready_project_warnings.length ? h("details", {}, h("summary", {}, `${d.ready_project_warnings.length} ready projects with warnings`),
      h("ul", { class: "small" }, ...d.ready_project_warnings.map((p) => h("li", {}, `Project ${p.project_id} `, h("bdi", {}, short(p.title)), `: ${list(p.warnings)}`)))) : null,
    r.unplaced.length ? h("div", {}, h("h3", {}, "Eligible students not proposed, and exactly why"), h("ul", { class: "unplaced" }, ...r.unplaced.map((u) => h("li", {},
      h("strong", {}, `#${u.student_id}`),
      h("div", {}, badge("calc"), ` best evidence fit ${u.best_fit}%${u.best_projects.length ? ` (${u.best_projects.map((p) => `P${p}`).join(", ")})` : ""}; evidence for ${u.eligible_projects} projects`),
      h("div", {}, badge("decision"), ` ${u.code}: `, u.reason))))) : null,
    r.not_eligible.length ? h("details", {}, h("summary", {}, `${r.not_eligible.length} students not eligible (no counted evidence)`),
      h("ul", { class: "small" }, ...r.not_eligible.map((s) => h("li", {}, `#${s.student_id} ${s.code}: ${s.reason}`,
        s.related_hints.length ? h("div", { class: "muted" }, "Loosely related records (not counted): "
          + s.related_hints.map((x) => `"${x.legacy_skill}" ~ ${x.requirement} (${x.match})`).join("; ")) : null)))) : null,
    h("p", { class: "muted small" }, `Computed ${r.generated_at}. Deterministic: no LLM; the same snapshot always yields the same proposal.`));
}

// ----------------------------------------------------------------------------- company review (persistent)
const API = `${import.meta.env.VITE_API_BASE_URL ?? ""}/v1/allocation`;
const token = (() => { try { return sessionStorage.getItem("qoyn_token") ?? ""; } catch { return ""; } })();
async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  const res = await fetch(API + path, { ...init, headers: { Authorization: `Bearer ${token}`, "Content-Type": "application/json" } });
  const body = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(`${body.error ?? res.status}${body.detail ? `: ${body.detail}` : ""}`);
  return body as T;
}

const STATUS_CLS: Record<string, string> = { pending: "ev-unverified", accepted: "ev-verified", rejected: "ev-none", superseded: "ev-none" };

function proposalCard(p: Proposal, reload: (notice?: string) => void): HTMLElement {
  const msg = h("p", { class: "small", role: "status" });
  const act = (path: string, payload: object) => {
    msg.textContent = "Saving…";
    api<Proposal>(`/proposals/${p.id}/${path}`, { method: "POST", body: JSON.stringify(payload) })
      .then((d) => reload(`Saved: project ${d.project_id} (version ${d.version}) ${d.status} by ${d.decision?.decided_by ?? "you"} at ${d.decision?.decided_at ?? ""}. This decision is final.`)).catch((e) => { msg.className = "caution small"; msg.textContent = String(e.message ?? e); });
  };
  const reason = h("textarea", { maxlength: "2000", rows: "2", placeholder: "Reason for rejecting (optional)", "aria-label": "Rejection reason" }) as HTMLTextAreaElement;
  const controls = p.can_decide ? h("div", { class: "review-actions" },
    h("button", { type: "button", class: "accept" }, "Accept team"), reason, h("button", { type: "button", class: "reject" }, "Reject")) : null;
  controls?.querySelector("button.accept")?.addEventListener("click", () => act("accept", { version: p.version }));
  controls?.querySelector("button.reject")?.addEventListener("click", () => act("reject", { version: p.version, reason: reason.value || null }));
  const d = p.decision;
  return h("article", { class: "team proposal" },
    h("header", {}, h("h3", { dir: "auto" }, `Project ${p.project_id}: ${p.project_title}`),
      h("div", { class: "muted small" }, h("span", { class: `ev ${STATUS_CLS[p.status] ?? ""}` }, p.status), ` · version ${p.version} · proposed ${p.created_at} · run ${p.run_id}`)),
    h("p", { class: "small" }, `Members: ${p.members.map((m) => `#${m.student_id} (fit ${m.fit_score}%)`).join(", ")}. `
      + `Evidence breadth ${pct(p.metrics.breadth_pct)}; critical ${p.metrics.critical_covered}/${p.metrics.critical_total}.`),
    h("p", { class: "small" }, "Task owners: ", p.task_owners.map((t) => `${t.task_code} → #${t.student_id}${t.has_evidence ? "" : " (no recorded evidence)"}`).join("; ")),
    p.conflicts.length ? h("p", { class: "caution small" }, `Already in an accepted team elsewhere: ${p.conflicts.map((x) => `#${x}`).join(", ")}. Refresh proposals before deciding.`) : null,
    d ? h("p", { class: "small" }, badge("decision"), ` ${d.decision} by ${d.decided_by} (organisation ${d.organization_id}) at ${d.decided_at}`,
      d.rejection_reason ? `: “${d.rejection_reason}”` : "") : null,
    p.status === "superseded" ? h("p", { class: "muted small" }, `Superseded at ${p.superseded_at}: a newer proposal or snapshot replaced it.`) : null,
    controls, msg);
}

function review(): HTMLElement {
  const box = h("section", { class: "review" }, h("h2", {}, "Company review"), h("p", { class: "muted small" }, "Loading proposals…"));
  const load = (notice?: string) => api<ProposalList>("/proposals").then((l) => {
    const refresh = h("button", { type: "button" }, "Refresh proposals from the optimizer");
    const note = h("p", { class: "small", role: "status" });
    refresh.addEventListener("click", () => {
      note.textContent = "Re-running the optimizer…";
      api<S["ProposalRefresh"]>("/proposals/refresh", { method: "POST" })
        .then((x) => load(`Refreshed (run ${x.run_id}, ${x.solver_status}): ${x.created} new, ${x.superseded} superseded, ${x.unchanged} unchanged.`)).catch((e) => { note.className = "caution small"; note.textContent = String(e.message ?? e); });
    });
    const open = l.proposals.filter((p) => p.status === "pending"), done = l.proposals.filter((p) => p.status !== "pending");
    box.replaceChildren(...[h("h2", {}, "Company review"),
      h("p", { class: "small" }, "Proposals are stored with a version. Accepting or rejecting is final and recorded with your name and time; "
        + "a proposal becomes stale when a newer version or a changed snapshot replaces it. Accepted teams are never re-proposed."),
      refresh, note,
      l.unlinked_project_ids.length ? h("p", { class: "caution small" }, `Not linked to any company yet (admin: link-legacy-project): projects ${l.unlinked_project_ids.join(", ")}.`) : null,
      open.length ? h("div", {}, ...open.map((p) => proposalCard(p, load))) : h("p", { class: "muted small" }, "No pending proposals for your organisation."),
      notice ? h("p", { class: "ok small saved", role: "status" }, notice) : null,
      done.length ? h("details", notice ? { open: "" } : {}, h("summary", {}, `Decided and superseded (${done.length})`), ...done.map((p) => proposalCard(p, load))) : null].filter((x): x is HTMLElement => x !== null));
  }).catch((e) => box.replaceChildren(h("h2", {}, "Company review"), h("p", { class: "caution small" }, `Could not load proposals: ${String(e.message ?? e)}`)));
  load();
  return box;
}

const root = document.getElementById("app")!;
root.replaceChildren(h("h1", {}, "QOYN Team Allocation"), h("p", { class: "muted" }, "Solving…"));
fetch(API, { headers: { Authorization: `Bearer ${token}` } })
  .then(async (res) => {
    if (res.status === 401 || res.status === 403)
      throw new Error("sign in as a company or admin in the portal (portal.html) first: student data is not public");
    if (!res.ok) throw new Error(`${res.status} ${await res.text()}`);
    return res.json() as Promise<Result>;
  })
  .then((r) => root.replaceChildren(
    h("h1", {}, "QOYN Team Allocation"),
    h("p", { class: "lead" }, "Proposed project teams from recorded skill evidence (OR-Tools CP-SAT). Priorities: cover critical requirements, "
      + "cover as many requirements as possible, place as many eligible students as possible, then lift the weakest team."),
    h("p", { class: "legend small" }, "Labels: ", badge("data"), " recorded in the legacy QOYN database · ", badge("calc"),
      " deterministic formula over that data · ", badge("decision"), " proposed by the CP-SAT model · evidence: ",
      state("verified"), " ", state("unverified"), " ", state("no_recorded_evidence")),
    r.scope ? h("p", { class: "muted small" }, badge("data"), r.scope.viewer_role === "admin"
      ? ` Admin view: all projects and students.${r.scope.locked_projects ? ` ${r.scope.locked_projects} accepted team(s) (${r.scope.locked_students} students) are excluded from re-allocation.` : ""}`
      : ` Company view: ${r.scope.project_ids.length ? `your projects ${r.scope.project_ids.map((x) => `P${x}`).join(", ")}` : "no projects are linked to your organisation yet"}. `
        + `Withheld by the server: ${r.scope.redacted.join("; ")}. Portfolio figures below are aggregate counts only.`) : "",
    decision(r), review(), kpis(r), comparison(r), h("h2", {}, "Proposed teams"), ...r.teams.map(team), heatmap(r), reasoning(r), provenance(r)))
  .catch((e) => root.replaceChildren(h("h1", {}, "QOYN Team Allocation"), h("p", { class: "caution" }, `Could not load the allocation: ${String(e)}`)));
