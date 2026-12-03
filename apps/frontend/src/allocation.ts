/** Optimised team allocation (GET /v1/allocation): CP-SAT result over the legacy QOYN data. All text via textContent. */
import "./styles.css";
import "./allocation.css";

type Evidence = { legacy_skill: string; skill_id: number; source: string; level: string | null };
type Fit = { score: number; skill_part: number; skill_part_exact: number; role_part: number | null; matched: string[]; evidence: Record<string, Evidence[]> };
type Member = { student_id: number; roles: string[]; major: string | null; fit: Fit; tasks: string[] };
type Skill = { skill: string; weight: number; critical: boolean; held_by: number[]; depth: number };
type Team = { project_id: number; title: string; status: string; task_count: number; coverage_pct: number;
  critical_gaps: string[]; skills: Skill[]; members: Member[] };
type Metrics = { students_placed: number; students_total: number; projects_staffed: number; avg_coverage_pct: number;
  min_coverage_pct: number; critical_gaps: number; constraint_violations: number; violations: string[]; students_on_several_projects: number };
type Result = {
  generated_at: string; source: string;
  data: { students_in_legacy: number; students_mapped: number; students_excluded: { student_id: number; reason: string }[];
    projects_mapped: number; projects_skipped: { project_id: number; title: string; reason: string }[]; legacy_skill_rows: number; tasks: number };
  model: { solver: string; variables: string[]; constraints: string[]; objective: string; fit: string; levels: string; stage2: string };
  solver: { status: string; objective: number; best_bound: number; wall_s: number; variables: number; constraints: number;
    eligible_pairs: number; all_pairs: number; min_strength: number };
  checks: { consistent: boolean; optimum_constraint_violations: string[]; critical_gaps_solver_vs_evaluator: number[]; min_strength_solver_vs_evaluator: number[] };
  teams: Team[]; unplaced: { student_id: number; best_fit: number; best_project: number | null; best_projects: number[]; forced_status: string; eligible_projects: number; roles: string[] | null; skills: string[]; reason: string }[];
  fit_matrix: { students: number[]; projects: { id: number; title: string }[]; scores: number[][] };
  comparison: Record<"optimised" | "greedy_baseline" | "legacy_assignments", Metrics>;
};

function h(tag: string, attrs: Record<string, string> = {}, ...kids: (Node | string | null)[]): HTMLElement {
  const e = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs)) e.setAttribute(k, v);
  for (const c of kids) if (c !== null) e.append(c);
  return e;
}
const pct = (v: number) => `${v.toFixed(1)}%`;
type Kind = "data" | "calc" | "decision";
const KIND: Record<Kind, string> = { data: "Source data", calc: "Calculated", decision: "Optimizer decision" };
const badge = (k: Kind) => h("span", { class: `kind kind-${k}`, title: KIND[k] }, KIND[k]);
/** Text with optional line-break points after "_" and "/" (codes like FRONTEND_DASHBOARD), never inside words. */
function brk(s: string): DocumentFragment {
  const f = document.createDocumentFragment();
  s.split(/(?<=[_/])/).forEach((p, i) => { if (i) f.append(document.createElement("wbr")); f.append(p); });
  return f;
}
const list = (xs: string[]) => xs.join(", ");
const ids = (xs: number[]) => xs.map((x) => `#${x}`).join(", ");
const short = (s: string, n = 48) => (s.length > n ? s.slice(0, n - 1) + "…" : s);

function bar(value: number, cls = ""): HTMLElement {
  const b = h("span", { class: `bar ${cls}` }, h("span", { style: `width:${Math.max(0, Math.min(100, value))}%` }));
  b.setAttribute("aria-label", pct(value));
  return b;
}

function kpis(r: Result): HTMLElement {
  const o = r.comparison.optimised;
  const tile = (label: string, value: string, note: string) =>
    h("div", { class: "kpi" }, h("div", { class: "kpi-v" }, value), h("div", { class: "kpi-l" }, label), h("div", { class: "kpi-n" }, note));
  return h("section", { class: "kpis" },
    tile("Solver status", r.solver.status, `${r.solver.objective === r.solver.best_bound ? "objective = proven bound" : `objective ${r.solver.objective.toLocaleString()}, bound ${r.solver.best_bound.toLocaleString()}`} (${r.solver.objective.toLocaleString()}) in ${r.solver.wall_s} s`),
    tile("Students placed", `${o.students_placed} / ${o.students_total}`, `${o.projects_staffed} teams formed`),
    tile("Avg. skill coverage", pct(o.avg_coverage_pct), `weakest team ${pct(o.min_coverage_pct)}`),
    tile("Critical gaps", String(o.critical_gaps), "missing critical skills or roles in staffed teams"));
}

function comparison(r: Result): HTMLElement {
  const cols: [keyof Result["comparison"], string][] = [["optimised", "CP-SAT optimum"], ["greedy_baseline", "Greedy baseline"],
    ["legacy_assignments", "Legacy assignments"]];
  const rows: [string, (m: Metrics) => string][] = [
    ["Students placed", (m) => `${m.students_placed} / ${m.students_total}`],
    ["Teams staffed", (m) => String(m.projects_staffed)],
    ["Average coverage", (m) => pct(m.avg_coverage_pct)],
    ["Weakest team coverage", (m) => pct(m.min_coverage_pct)],
    ["Critical gaps", (m) => String(m.critical_gaps)],
    ["Hard-constraint violations", (m) => String(m.constraint_violations)],
    ["Students on several projects", (m) => String(m.students_on_several_projects)],
  ];
  return h("section", {}, h("h2", {}, "Optimum vs baselines (same metrics, same data)"),
    h("div", { class: "scroll" }, h("table", { class: "cmp" },
      h("thead", {}, h("tr", {}, h("th", {}, "Metric"), ...cols.map(([, l]) => h("th", {}, l)))),
      h("tbody", {}, ...rows.map(([l, f]) => h("tr", {}, h("td", {}, l), ...cols.map(([k]) => h("td", {}, f(r.comparison[k])))))))),
    h("details", {}, h("summary", {}, "Constraint violations of the baselines"), h("ul", { class: "small" },
      ...cols.flatMap(([k, l]) => r.comparison[k].violations.map((v) => h("li", {}, `${l}: ${v}`))))),
    h("p", { class: r.checks.consistent ? "ok small" : "caution small" }, `Consistency check (independent of the solver): optimum has ${r.checks.optimum_constraint_violations.length} violations; critical gaps solver/evaluator ${r.checks.critical_gaps_solver_vs_evaluator.join(" / ")}; weakest team solver/evaluator ${r.checks.min_strength_solver_vs_evaluator.join(" / ")} → ${r.checks.consistent ? "consistent" : "MISMATCH"}.`),
    tradeoffs(r),
    h("p", { class: "muted" }, "Greedy: each student joins their highest-fit project with room. Legacy: the task assignments stored in the old QOYN database (phase3_task_assignments), evaluated with the same coverage rules."));
}

function team(t: Team, r: Result): HTMLElement {
  const fm = r.fit_matrix, pj = fm.projects.findIndex((p) => p.id === t.project_id);
  const members = h("table", { class: "members" },
    h("thead", {}, h("tr", {}, h("th", {}, "Student"), h("th", {}, "Role family"), h("th", {}, "Fit"), h("th", {}, "Matched skills"), h("th", {}, "Tasks (stage 2)"))),
    h("tbody", {}, ...t.members.map((m) => h("tr", {},
      h("td", {}, `#${m.student_id}`, m.major ? h("div", { class: "muted small" }, m.major) : null),
      h("td", {}, brk(m.roles.join(", ") || "—")),
      h("td", {}, h("div", {}, String(m.fit.score)), h("div", { class: "muted small" }, `skills ${m.fit.skill_part} · role ${m.fit.role_part ?? "unknown"}`)),
      h("td", {}, m.fit.matched.length ? h("ul", { class: "evidence" }, ...m.fit.matched.map((s) => h("li", {}, s,
        h("span", { class: "muted small" }, " ← ", brk((m.fit.evidence[s] ?? []).map((e) => `"${e.legacy_skill}" (skill ${e.skill_id}, ${e.source}${e.level ? ", " + e.level : ""})`).join("; ")))))) : "—"),
      h("td", { class: "small" }, ...m.tasks.flatMap((c, i) => (i ? [", ", brk(c)] : [brk(c)])))))));
  const covered = t.skills.filter((s) => s.held_by.length), missing = t.skills.filter((s) => !s.held_by.length);
  const chip = (s: Skill) => h("span", { class: `chip${s.held_by.length ? "" : " miss"}` }, s.skill, s.critical ? h("span", { class: "tag" }, "critical") : null);
  const skills = h("ul", { class: "skills-cov" }, ...t.skills.map((s) => h("li", {},
    h("span", { class: "sk-name" }, s.skill, s.critical ? h("span", { class: "tag" }, "critical") : null),
    bar(s.depth, s.depth ? "" : "empty"),
    h("span", { class: "muted small" }, s.held_by.length ? ids(s.held_by) : "not covered"))));

  const why = t.members.map((m) => {
    const i = fm.students.indexOf(m.student_id), row = i >= 0 ? fm.scores[i] : [];
    const best = row.length ? row.indexOf(Math.max(...row)) : -1;
    const own = t.skills.filter((s) => s.held_by.length === 1 && s.held_by[0] === m.student_id).map((s) => s.skill);
    const sp = m.fit.skill_part_exact, raw = m.fit.role_part === null ? sp : 0.6 * sp + 0.4 * m.fit.role_part;
    const formula = (m.fit.role_part === null ? `= skill share ${sp} (no role/path recorded, so role is not scored)`
      : `= 0.6 × skill share ${sp} + 0.4 × role ${m.fit.role_part}`) + (+raw.toFixed(4) !== m.fit.score ? ` = ${+raw.toFixed(4)}, rounded to 0.1` : "");
    const top = row.length ? fm.projects.filter((_, j) => row[j] === row[best]).map((p) => `P${p.id}`) : [];
    return h("li", {}, h("strong", {}, `#${m.student_id}`), " ",
      badge("calc"), ` fit ${m.fit.score} ${formula}. `,
      !row.length ? "" : row[pj] < row[best] ? `Their highest individual fit is ${row[best]} (${list(top)}), not this project (${row[pj]}). `
        : row.filter((v) => v === row[pj]).length > 1 ? `This project ties for their highest fit (${row[pj]}, shared by ${list(top)}). `
        : "This is their highest-fit project. ",
      own.length ? `Only team member holding: ${list(own)}. ` : "",
      badge("decision"), " placed here by the optimizer. The objective scores whole teams (coverage, critical gaps, weakest team), "
        + "so a student's own highest-fit project is not necessarily chosen.");
  });
  const fams = [...new Set(t.members.flatMap((m) => m.roles))];
  const crit = t.skills.filter((s) => s.critical);
  return h("article", { class: "team" },
    h("header", {}, h("h3", { dir: "auto" }, `Project ${t.project_id}: ${t.title}`),
      h("div", { class: "muted" }, `${t.status} · ${t.task_count} tasks · ${t.members.length} members`)),
    h("div", { class: "cov" }, h("strong", {}, `Team skill coverage ${pct(t.coverage_pct)}`), bar(t.coverage_pct, "big")),
    t.critical_gaps.length ? h("p", { class: "caution" }, `Critical gaps: ${list(t.critical_gaps)}`)
      : h("p", { class: "ok" }, "No critical gaps: every critical skill and required role family is held by a member."),
    h("div", { class: "chips" }, badge("calc"), h("span", { class: "small" }, ` Covered ${covered.length}/${t.skills.length}: `), ...covered.map(chip)),
    h("div", { class: "chips" }, badge("calc"), h("span", { class: "small" }, ` Missing ${missing.length}/${t.skills.length}: `), ...(missing.length ? missing.map(chip) : ["none"])),
    h("div", { class: "scroll" }, members),
    h("details", { class: "why" }, h("summary", {}, "Why these students, and why together"),
      h("p", { class: "small" }, badge("calc"), ` Role families in the team: ${list(fams) || "none recorded"}. `
        + `${covered.length} of ${t.skills.length} required skills covered; critical skills covered ${crit.filter((s) => s.held_by.length).length} of ${crit.length}. `
        + `Critical gaps (skills and role families): ${t.critical_gaps.length}.`),
      h("ul", { class: "small" }, ...why),
      h("p", { class: "muted small" }, "Matched skills come from legacy user_skills rows (shown after ←). Fit, coverage and gaps are computed from those rows; "
        + "team membership and task owners are decisions of the optimizer. No statement here is a recorded fact about the students beyond those rows.")),
    h("details", {}, h("summary", {}, `Skill depth per requirement (${t.skills.length})`), skills));
}

function tradeoffs(r: Result): HTMLElement {
  const o = r.comparison.optimised;
  const cmp = (b: Metrics, name: string) => {
    const better: string[] = [], worse: string[] = [];
    const lowGood: [string, number, number][] = [["critical gaps", o.critical_gaps, b.critical_gaps],
      ["hard-constraint violations", o.constraint_violations, b.constraint_violations],
      ["students on several projects", o.students_on_several_projects, b.students_on_several_projects]];
    const highGood: [string, number, number, boolean][] = [["weakest-team coverage", o.min_coverage_pct, b.min_coverage_pct, true],
      ["average coverage", o.avg_coverage_pct, b.avg_coverage_pct, true], ["students placed", o.students_placed, b.students_placed, false],
      ["teams staffed", o.projects_staffed, b.projects_staffed, false]];
    const fmt = (v: number, p: boolean) => (p ? pct(v) : String(v));
    for (const [l, a, c] of lowGood) (a < c ? better : a > c ? worse : []).push(`${l} ${a} vs ${c}`);
    for (const [l, a, c, p] of highGood) (a > c ? better : a < c ? worse : []).push(`${l} ${fmt(a, p)} vs ${fmt(c, p)}`);
    return h("li", {}, h("strong", {}, `vs ${name}: `), better.length ? `better on ${list(better)}. ` : "no metric is better. ",
      worse.length ? h("span", { class: "tradeoff" }, `Trade-off: ${list(worse)}.`) : "No trade-off on these metrics.");
  };
  return h("div", { class: "why-box" }, h("h3", {}, "Why the optimum is preferred, and what it gives up"),
    h("p", { class: "small" }, badge("calc"), " Every figure below is the same evaluator applied to each allocation."),
    h("ul", { class: "small" }, cmp(r.comparison.greedy_baseline, "Greedy"), cmp(r.comparison.legacy_assignments, "legacy assignments")),
    r.unplaced.length ? h("p", { class: "small" }, badge("decision"),
      ` The optimum leaves ${ids(r.unplaced.map((u) => u.student_id))} unplaced; their individual reasons are listed under “Students not placed”. `
      + "The objective trades placing every student against critical gaps, constraint violations and the weakest team's coverage.") : null,
    h("p", { class: "muted small" }, "These are model metrics over recorded skills only; they do not predict real project outcomes."));
}

function heatmap(r: Result): HTMLElement {
  const fm = r.fit_matrix;
  const placed = new Map<number, number>();
  r.teams.forEach((t) => t.members.forEach((m) => placed.set(m.student_id, t.project_id)));
  return h("section", {}, h("h2", {}, "Fit matrix fit[i,p] (input to the model)"),
    h("div", { class: "scroll" }, h("table", { class: "heat" },
      h("thead", {}, h("tr", {}, h("th", {}, "Student"), ...fm.projects.map((p) => h("th", { title: p.title, dir: "auto" }, `P${p.id}`)))),
      h("tbody", {}, ...fm.students.map((sid, i) => h("tr", {}, h("th", {}, `#${sid}`),
        ...fm.scores[i].map((v, j) => {
          const c = h("td", { style: `--a:${(v / 100).toFixed(2)}` }, v ? String(Math.round(v)) : "·");
          if (placed.get(sid) === fm.projects[j].id) c.classList.add("chosen");
          return c;
        })))))),
    h("p", { class: "muted small" }, "Outlined cells are the pairs chosen by the optimiser. A dot (·) means the pair is ineligible (no shared skill or role) and has no variable."));
}

function reasoning(r: Result): HTMLElement {
  const list = (items: string[]) => h("ul", { class: "math" }, ...items.map((x) => h("li", {}, h("code", {}, x))));
  return h("section", {}, h("h2", {}, "Mathematical model"),
    h("p", {}, `${r.model.solver}. ${r.solver.variables} variables, ${r.solver.constraints} constraints; `
      + `${r.solver.eligible_pairs} of ${r.solver.all_pairs} student–project pairs are eligible. `
      + `Status ${r.solver.status}: objective ${r.solver.objective.toLocaleString()}, best bound ${r.solver.best_bound.toLocaleString()}`
      + (r.solver.objective === r.solver.best_bound ? " (equal: proven optimal)." : " (gap remains: not proven optimal).")),
    h("h3", {}, "Decision variables"), list(r.model.variables),
    h("h3", {}, "Constraints"), list(r.model.constraints),
    h("h3", {}, "Objective"), h("pre", { class: "md" }, r.model.objective),
    h("p", { class: "small" }, r.model.fit), h("p", { class: "small" }, `Skill levels: ${r.model.levels}.`),
    h("p", { class: "small" }, `Stage 2: ${r.model.stage2}.`));
}

function provenance(r: Result): HTMLElement {
  const d = r.data;
  return h("section", {}, h("h2", {}, "Data provenance"),
    h("p", {}, `Source: ${r.source} (snapshot of the legacy QOYN database, anonymised to legacy user ids). `
      + `${d.students_in_legacy} legacy students → ${d.students_mapped} mapped (with skills or a selected role/path); `
      + `${d.legacy_skill_rows} skill rows; ${d.projects_mapped} projects with ${d.tasks} tasks mapped.`),
    h("details", {}, h("summary", {}, `${d.students_excluded.length} students excluded, ${d.projects_skipped.length} projects skipped`),
      h("ul", { class: "small" },
        ...d.students_excluded.map((s) => h("li", {}, `Student #${s.student_id}: ${s.reason}`)),
        ...d.projects_skipped.map((p) => h("li", {}, `Project ${p.project_id}`, p.title ? " " : "", p.title ? h("bdi", {}, short(p.title)) : null, `: ${p.reason}`)))),
    r.unplaced.length ? h("div", {}, h("h3", {}, "Students not placed, and exactly why"), h("ul", { class: "unplaced" }, ...r.unplaced.map((u) => h("li", {},
      h("strong", {}, `#${u.student_id}`),
      h("div", {}, badge("data"), ` role: ${u.roles?.join(", ") ?? "not recorded"}; skills: ${u.skills.join(", ") || "none recorded"}`),
      h("div", {}, badge("calc"), ` best fit ${u.best_fit}${u.best_projects.length ? ` (${u.best_projects.length > 1 ? "tied: " : ""}${u.best_projects.map((p) => `P${p}`).join(", ")})` : ""}; eligible for ${u.eligible_projects} projects`),
      h("div", {}, badge("decision"), ` Counterfactual re-solve with #${u.student_id} forced in (same constraints and objective, status ${u.forced_status}): `, u.reason))))) : null,
    h("p", { class: "muted small" }, `Computed ${r.generated_at}. Deterministic: no LLM is used; the same snapshot always yields the same allocation.`));
}

const root = document.getElementById("app")!;
root.replaceChildren(h("h1", {}, "QOYN Team Allocation"), h("p", { class: "muted" }, "Solving…"));
const token = (() => { try { return sessionStorage.getItem("qoyn_token") ?? ""; } catch { return ""; } })();
fetch(`${import.meta.env.VITE_API_BASE_URL ?? ""}/v1/allocation`, { headers: { Authorization: `Bearer ${token}` } })
  .then(async (res) => {
    if (res.status === 401 || res.status === 403)
      throw new Error("sign in as a company or admin in the portal (portal.html) first: student data is not public");
    if (!res.ok) throw new Error(`${res.status} ${await res.text()}`);
    return res.json() as Promise<Result>;
  })
  .then((r) => root.replaceChildren(
    h("h1", {}, "QOYN Team Allocation"),
    h("p", { class: "lead" }, "Students from the legacy QOYN database are allocated to real project teams by a constraint-optimisation model (OR-Tools CP-SAT): it maximises skill coverage and fit, penalises critical gaps, and lifts the weakest team."),
    h("p", { class: "legend small" }, "Labels: ", badge("data"), " recorded in the legacy QOYN database · ", badge("calc"),
      " deterministic formula over that data · ", badge("decision"), " chosen by the CP-SAT model."),
    kpis(r), comparison(r), h("h2", {}, "Optimised teams"), ...r.teams.map((x) => team(x, r)), heatmap(r), reasoning(r), provenance(r)))
  .catch((e) => root.replaceChildren(h("h1", {}, "QOYN Team Allocation"), h("p", { class: "caution" }, `Could not load the allocation: ${String(e)}`)));
