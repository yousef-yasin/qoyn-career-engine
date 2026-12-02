/**
 * QOYN portals: Company (project -> clarification -> 11-agent analysis -> plan review/approval ->
 * matching/assignment -> submission review) and Student (profile -> opportunities -> tasks ->
 * submissions -> portfolio). DOM is built with textContent only (API/user text never becomes markup).
 */
import "./styles.css";
import { ApiError } from "./api/client";
import { CompanyPortal, StudentPortal, fileToPayload } from "./api/portal";
import type { AnalysisRun, Opportunity, ProjectOut, Submission, Task } from "./api/portal";

type Child = Node | string | null | undefined | false;
function h<K extends keyof HTMLElementTagNameMap>(tag: K, props: Record<string, unknown> = {}, ...kids: Child[]): HTMLElementTagNameMap[K] {
  const n = document.createElement(tag);
  for (const [k, v] of Object.entries(props)) {
    if (k === "onclick" || k === "onsubmit") n.addEventListener(k.slice(2), v as EventListener);
    else if (k === "class") n.className = String(v);
    else (n as unknown as Record<string, unknown>)[k] = v;
  }
  for (const c of kids) if (c !== null && c !== undefined && c !== false) n.append(c);
  return n;
}
const arr = <T,>(x: T[] | null | undefined): T[] => x ?? [];
const lines = (s: string) => s.split("\n").map((x) => x.trim()).filter(Boolean);
const base = import.meta.env.VITE_API_BASE_URL ?? "";
const root = document.getElementById("app")!;
const out = h("div");
const status = h("p", { class: "muted" });

function fail(e: unknown): void {
  const msg = e instanceof ApiError ? `${e.code} (HTTP ${e.status})` : String(e);
  const extra = e instanceof ApiError && Array.isArray(e.detail)
    ? h("ul", {}, ...(e.detail as { question: string }[]).map((q) => h("li", {}, q.question))) : null;
  status.replaceChildren(...[h("span", { class: "caution" }, msg), extra].filter((x): x is HTMLElement => x !== null));
}
async function act(fn: () => Promise<void>): Promise<void> {
  status.textContent = "Working…";
  try { await fn(); status.textContent = ""; } catch (e) { fail(e); }
}

// ------------------------------------------------------------------ login
function login(): void {
  const token = h("input", { type: "password", placeholder: "API token", value: sessionStorage.getItem("qoyn_token") ?? "", required: true });
  const role = h("select", {}, h("option", { value: "company" }, "Company"), h("option", { value: "student" }, "Student"));
  role.value = sessionStorage.getItem("qoyn_role") ?? "company";
  root.replaceChildren(h("h1", {}, "QOYN Portals"), h("form", {
    onsubmit: (ev: Event) => {
      ev.preventDefault();
      sessionStorage.setItem("qoyn_token", token.value);
      sessionStorage.setItem("qoyn_role", role.value);
      if (role.value === "company") company(new CompanyPortal({ token: token.value, baseUrl: base }));
      else student(new StudentPortal({ token: token.value, baseUrl: base }));
    },
  }, h("label", {}, "Role"), role, h("label", {}, "Token (issued with qoyn-admin issue-token)"), token,
  h("div", { class: "actions" }, h("button", { type: "submit" }, "Open portal"))), status, out);
}

// ------------------------------------------------------------------ company
function company(api: CompanyPortal): void {
  let notice = "";
  root.replaceChildren(h("h1", {}, "Company Portal"), h("div", { class: "actions" },
    h("button", { onclick: () => act(list) }, "My projects"), h("button", { onclick: () => newProject() }, "New project"),
    h("button", { class: "link", onclick: () => login() }, "Switch account")), status, out);

  async function list(): Promise<void> {
    const ps = await api.listProjects();
    out.replaceChildren(h("h2", {}, "Projects"), ps.length ? h("ul", {}, ...ps.map((p) =>
      h("li", {}, h("button", { class: "link", onclick: () => act(() => openProject(p.id)) }, p.title), ` — ${p.status}`)))
      : h("p", { class: "muted" }, "No projects yet."));
  }

  function newProject(): void {
    const f = {
      title: h("input", { required: true, minLength: 3 }), brief: h("textarea", { rows: 5 }), goals: h("textarea", { rows: 3 }),
      deliverables: h("textarea", { rows: 3 }), skills: h("input"), deadline: h("input", { type: "date" }), constraints: h("textarea", { rows: 2 }),
    };
    out.replaceChildren(h("h2", {}, "New project"), h("form", {
      onsubmit: (ev: Event) => { ev.preventDefault(); void act(async () => {
        const p = await api.createProject({ title: f.title.value, brief: f.brief.value, goals: lines(f.goals.value),
          expected_deliverables: lines(f.deliverables.value), constraints: f.constraints.value, deadline: f.deadline.value,
          required_skills: f.skills.value.split(",").map((x) => x.trim()).filter(Boolean) });
        await openProject(p.id);
      }); },
    }, h("label", {}, "Title"), f.title, h("label", {}, "What should be built and why"), f.brief,
    h("label", {}, "Goals (one per line)"), f.goals, h("label", {}, "Expected deliverables (one per line)"), f.deliverables,
    h("label", {}, "Skills / technologies (comma separated)"), f.skills, h("label", {}, "Constraints"), f.constraints,
    h("label", {}, "Deadline"), f.deadline, h("div", { class: "actions" }, h("button", { type: "submit" }, "Create"))));
  }

  function runView(run: AnalysisRun): HTMLElement {
    return h("section", {}, h("h3", {}, `Analysis #${run.id}: ${run.status} (${run.llm})`), h("ul", {},
      ...(run.agents ?? []).map((a) => h("li", {}, `${a.title}: ${a.status}`, a.confidence != null ? ` · confidence ${a.confidence}` : "",
        a.metrics && a.metrics.calls ? ` · ${a.metrics.calls} call${a.metrics.calls === 1 ? "" : "s"}, ${(a.metrics.llm_ms / 1000).toFixed(1)} s, ` +
          (a.metrics.prompt_tokens != null ? `${a.metrics.prompt_tokens} prompt tokens` : `${a.metrics.prompt_chars} prompt chars`) : "",
        a.error ? h("span", { class: "caution" }, ` · ${a.error}`) : ""))));
  }

  async function showBlueprint(id: number): Promise<void> {
    const [bp, md] = await Promise.all([api.blueprint(id), api.blueprintMarkdown(id)]);
    const v = bp.validation as { passed?: boolean; high_severity_count?: number; issues?: unknown[] };
    const parts = md.split(/\n(?=## )/).slice(1);                // one block per section (and diagrams)
    const download = h("a", { href: URL.createObjectURL(new Blob([md], { type: "text/markdown" })),
      download: `blueprint-project-${id}-v${bp.plan_version}.md` }, "Download Markdown");
    out.replaceChildren(h("h2", {}, "Blueprint"),
      h("p", { class: "muted" }, `Plan v${bp.plan_version} (${bp.plan_status}) · compiled deterministically from the 11 agents' outputs`),
      h("p", { class: v.passed ? "" : "caution" }, v.passed ? "Consistency validation passed."
        : `Consistency validation: ${(v.issues ?? []).length} issue(s), ${v.high_severity_count ?? 0} high severity.`),
      h("div", { class: "actions" }, download, h("button", { onclick: () => act(() => openProject(id)) }, "Back to project")),
      ...parts.map((p) => { const nl = p.indexOf("\n"); return h("details", {},
        h("summary", {}, p.slice(3, nl < 0 ? undefined : nl)), h("pre", { class: "md" }, nl < 0 ? "" : p.slice(nl + 1))); }));
  }

  async function openProject(id: number): Promise<void> {
    const p: ProjectOut = await api.getProject(id);
    const box = h("div", {}, h("h2", {}, `${p.title} — ${p.status}`));
    const editable = ["draft", "needs_clarification", "plan_ready", "analysis_failed", "analysis_paused"].includes(p.status);
    const qs = editable ? p.questions ?? [] : [];
    if (qs.length) {
      const inputs = qs.map((q) => h("input", { placeholder: q.blocking ? "required" : "optional" }));
      box.append(h("h3", {}, "Open questions"), h("form", {
        onsubmit: (ev: Event) => { ev.preventDefault(); void act(async () => {
          const answers = qs.map((q, i) => ({ question: q.question, answer: inputs[i].value.trim() })).filter((a) => a.answer);
          if (answers.length) await api.clarify(id, { answers });
          await openProject(id);
        }); },
      }, ...qs.flatMap((q, i) => [h("label", {}, `${q.blocking ? "★ " : ""}${q.question}`), inputs[i]]),
      h("div", { class: "actions" }, h("button", { type: "submit" }, "Save answers"))));
    }
    if (editable) box.append(h("div", { class: "actions" }, h("button", { onclick: () => act(async () => { await api.startAnalysis(id); await poll(id); }) },
      p.status === "plan_ready" ? "Re-run analysis" : "Run AI analysis (11 agents)")));
    if (p.latest_run) box.append(runView(p.latest_run));
    if (p.plan_version) box.append(await planView(id, p.status));
    if (p.status === "approved" || p.status === "completed") box.append(await deliveryView(id, p));
    out.replaceChildren(box);
  }

  async function poll(id: number): Promise<void> {
    for (;;) {
      const run = await api.analysis(id);
      out.replaceChildren(runView(run));
      if (run.status !== "running") return openProject(id);
      await new Promise((r) => setTimeout(r, 3000));
    }
  }

  async function planView(id: number, projectStatus: string): Promise<HTMLElement> {
    const plan = await api.plan(id);
    const draft = plan.status === "draft";
    const rows = arr(plan.tasks).map((t) => {
      const hours = h("input", { type: "number", min: 1, value: String(t.workload_hours), style: "width:5em" });
      const due = h("input", { type: "date", value: t.due_date ?? "" });
      return h("tr", {}, h("td", {}, t.task_code), h("td", {}, t.title, h("div", { class: "muted" },
        `Skills: ${arr(t.required_skills).map((s) => s.esco_label ?? s.name).join(", ") || "—"} · Accept: ${arr(t.acceptance_criteria).join("; ")}`)),
      h("td", {}, t.role_name ?? t.role_key), h("td", {}, draft ? hours : String(t.workload_hours)), h("td", {}, draft ? due : t.due_date ?? "see tasks"),
      h("td", {}, draft ? h("button", { onclick: () => act(async () => {
        await api.editTask(id, t.task_code, { workload_hours: Number(hours.value), ...(due.value ? { due_date: due.value } : {}) });
        await openProject(id);
      }) }, "Save") : ""));
    });
    return h("section", {}, h("h3", {}, `Plan v${plan.version} (${plan.status}) · ${arr(plan.tasks).length} tasks · ${plan.total_workload_hours} h`),
      arr(plan.issues).length ? h("details", {}, h("summary", {}, `${arr(plan.issues).length} issue${arr(plan.issues).length === 1 ? "" : "s"} auto-resolved or to review`),
        h("ul", {}, ...arr(plan.issues).map((i) => h("li", {}, `[${i.severity}] ${i.title} — ${i.where}: ${i.resolution}`)))) : null,
      h("div", { class: "actions" }, h("button", { onclick: () => act(() => showBlueprint(id)) }, "View Blueprint")),
      h("table", {}, h("tr", {}, ...["Code", "Task", "Role", "Hours", "Due", ""].map((x) => h("th", {}, x))), ...rows),
      draft && projectStatus === "plan_ready" ? h("div", { class: "actions" },
        h("button", { onclick: () => act(async () => { await api.approvePlan(id); await openProject(id); }) }, "Approve plan")) : null);
  }

  async function deliveryView(id: number, p: ProjectOut): Promise<HTMLElement> {
    const [tasks, recs, subs, fits] = await Promise.all([api.tasks(id), api.recommendations(id), api.submissions(id), api.studentFit(id)]);
    const pr = p.progress;
    const open = tasks.filter((t) => t.status === "open").length;
    const shown = notice;
    notice = "";
    return h("section", {}, shown ? h("p", { class: "notice", role: "status" }, shown) : null,
      pr ? h("p", { class: "progress" }, `Progress: ${pr.percent_complete}% of workload accepted · ` +
        Object.entries(pr.by_status).map(([k, v]) => `${k}: ${v}`).join(" · ")) : null,
      h("h3", {}, "Tasks and assignments"),
      h("table", { class: "assignments" }, h("tr", {}, ...["Code", "Task", "Role", "Hours", "Due", "Status", "Assigned to"].map((x) => h("th", {}, x))),
        ...tasks.map((t) => h("tr", {}, h("td", {}, t.task_code), h("td", {}, t.title), h("td", {}, t.role_key),
          h("td", {}, String(t.workload_hours)), h("td", {}, t.due_date ?? ""), h("td", {}, t.status),
          h("td", {}, t.assigned_student_name || "—")))),
      open ? h("div", { class: "actions" }, h("button", { id: "auto-assign", onclick: () => act(async () => {
        const res = await api.autoAssign(id);
        notice = "Auto-assignment: " + res.map((r) => r.status === "assigned" ? `${r.task_code} → ${r.student_name}`
          : `${r.task_code}: not assigned (${r.reason})`).join(" · ");
        await openProject(id);
      }) }, `Auto-assign ${open} open task${open > 1 ? "s" : ""} to recommended students`)) : null,
      h("h3", {}, "Matching"), h("ul", {}, ...recs.map((r) => h("li", {}, `${r.task_code} (${r.status}) `,
        arr(r.top_candidates)?.length ? h("ul", {}, ...arr(r.top_candidates).map((c) => h("li", {},
          `${c.name} · score ${c.score} · ${c.available_hours_per_week} h/wk free, needs ${c.required_hours_per_week}` +
          `${c.interested ? " · interested" : ""} · missing: ${arr(c.missing_skills)?.join(", ") || "none"} `,
          r.status === "open" ? h("button", { onclick: () => act(async () => { await api.assign(r.task_id, c.student_id); await openProject(id); }) },
            c.student_id === r.recommended_student_id ? "Assign (recommended)" : "Assign") : null)))
          : h("span", { class: "muted" }, r.reason ?? "")))),
      h("h3", {}, "Student fit to this project"),
      h("table", { class: "fit" }, h("tr", {}, ...["Student", "Path", "Fit", "Skill overlap", "Role bonus", "Missing"].map((x) => h("th", {}, x))),
        ...fits.map((f) => h("tr", {}, h("td", {}, f.name), h("td", {}, f.path_role_key || "—"), h("td", {}, `${f.fit.fit_percent}%`),
          h("td", {}, `${f.fit.base_skill_fit}%`), h("td", {}, f.fit.role_alignment_bonus_applied ? (f.fit.base_skill_fit > 0 ? "+10" : "aligned, no skill overlap") : "—"),
          h("td", {}, arr(f.fit.missing_skills).join(", ") || "none")))),
      h("h3", {}, "Submissions"), ...subs.map((s) => submissionView(s, s.status === "evaluated" ? (d: "accept" | "revise", fb: string) =>
        act(async () => { await api.review(s.id, { decision: d, feedback: fb }); await openProject(id); }) : null)));
  }

  void act(list);
}

function submissionView(s: Submission, review: ((d: "accept" | "revise", fb: string) => Promise<void>) | null): HTMLElement {
  const ev = s.evaluation;
  const fb = h("input", { placeholder: "feedback" });
  return h("article", { class: "result" }, h("strong", {}, `Submission #${s.id} on task ${s.task_id} — ${s.status}`),
    h("p", {}, `AI score: ${ev.score ?? "not assessable"} (assessed ${Math.round(ev.assessed_weight * 100)}% of the rubric)` +
      (ev.reviewer_model ? ` · reviewer ${ev.reviewer_model}` : "")),
    h("ul", {}, ...arr(ev.criteria).map((c) => h("li", {}, `${c.id} ${c.description}: ${c.status}`,
      ...arr(c.evidence).map((q) => h("q", {}, q))))),
    h("p", {}, `Demonstrated: ${arr(ev.demonstrated_skills).filter((x) => x.demonstrated).map((x) => x.label || x.name).join(", ") || "none"} · Gaps: ${arr(ev.gaps).join(", ") || "none"}`),
    ...arr(ev.warnings).map((w) => h("p", { class: "caution" }, w)), s.company_feedback ? h("p", {}, `Feedback: ${s.company_feedback}`) : null,
    review ? h("div", { class: "actions" }, fb, h("button", { onclick: () => review("accept", fb.value) }, "Accept"),
      h("button", { onclick: () => review("revise", fb.value) }, "Request revision")) : null);
}

// ------------------------------------------------------------------ student
function student(api: StudentPortal): void {
  root.replaceChildren(h("h1", {}, "Student Portal"), h("div", { class: "actions" },
    h("button", { onclick: () => act(portfolio) }, "Portfolio & profile"), h("button", { onclick: () => act(() => career()) }, "Career direction"), h("button", { onclick: () => act(opportunities) }, "Opportunities"),
    h("button", { onclick: () => act(tasks) }, "My tasks"), h("button", { class: "link", onclick: () => login() }, "Switch account")), status, out);

  async function portfolio(): Promise<void> {
    const pf = await api.portfolio();
    const role = h("select", {}, h("option", { value: "" }, "—"), ...["fullstack", "ml_engineer", "algorithm_engineer", "pentester"]
      .map((r) => h("option", { value: r }, r)));
    role.value = pf.path_role_key ?? "";
    const hours = h("input", { type: "number", min: 0, max: 80, value: String(pf.weekly_hours ?? 0) });
    const text = h("textarea", { rows: 6, placeholder: "CV / profile text" });
    const skills = h("input", { placeholder: "declared skills, comma separated" });
    out.replaceChildren(h("h2", {}, `${pf.name} · readiness ${pf.readiness != null ? Math.round(pf.readiness * 100) + "%" : "no accepted work yet"}`),
      h("ul", { class: "skills" }, ...arr(pf.skills).map((s) => h("li", {}, `${s.label} — ${s.status}`, ...arr(s.evidence).map((e) => h("q", {}, e.quote))))),
      h("form", { onsubmit: (ev: Event) => { ev.preventDefault(); void act(async () => {
        await api.updateProfile({ path_role_key: (role.value || null) as never, weekly_hours: Number(hours.value), profile_text: text.value,
          declared_skills: skills.value.split(",").map((x) => x.trim()).filter(Boolean) });
        await portfolio();
      }); } }, h("label", {}, "Learning path"), role, h("label", {}, "Hours per week available"), hours,
      h("label", {}, "Profile text (re-reads claimed skills)"), text, skills, h("div", { class: "actions" }, h("button", { type: "submit" }, "Save profile"))));
  }

  async function career(uri?: string): Promise<void> {
    const c = await api.career(uri);
    const r = c.readiness;
    const occ = c.recommendation.occupations ?? [];
    const t = c.target;
    out.replaceChildren(h("h2", {}, "Career direction"),
      h("p", { class: "muted" }, "From your profile text, declared skills and verified skills (ESCO). Same inputs give the same result."),
      c.recommendation.abstained ? h("p", { class: "caution" }, "Not enough skill evidence yet to suggest occupations (at least 3 distinct skills are needed).")
        : h("ol", {}, ...occ.map((o) => h("li", {}, h("button", { class: "link", onclick: () => act(() => career(o.occupation_uri)) }, o.label),
          ` · essential skills shown ${o.essential_demonstrated}/${o.essential_total}`))),
      t ? h("section", {}, h("h3", {}, `Skill gap: ${t.occupation.label}`),
        h("p", {}, `${r.target_essential_demonstrated}/${r.target_essential_total} essential skills demonstrated` +
          (t.verdict === "insufficient_evidence" ? " · too little evidence for a reliable assessment" : "")),
        t.gaps.length ? h("p", {}, "Missing: " + t.gaps.join(", ")) : h("p", {}, "No essential gaps found.")) : "",
      !t && !c.recommendation.abstained ? h("p", { class: "caution" },
        "The match is not confident enough to pick a direction for you; choose an occupation above to see its skill gap.") : "",
      h("h3", {}, "Readiness inputs"),
      h("ul", {}, h("li", {}, `verified skills ${r.verified_skills} · claimed skills ${r.claimed_skills}`),
        h("li", {}, `accepted tasks ${r.accepted_tasks} · reviewed submissions ${r.reviewed_submissions}`),
        h("li", {}, `average accepted score ${r.average_accepted_score == null ? "— (no accepted work yet)" : Math.round(r.average_accepted_score * 100) + "%"}`)));
  }

  async function opportunities(): Promise<void> {
    const ops: Opportunity[] = await api.opportunities();
    out.replaceChildren(h("h2", {}, "Opportunities"), ops.length ? h("ul", {}, ...ops.map((o) => h("li", {},
      h("strong", {}, `${o.task.project_title}: ${o.task.title}`), ` · task match ${Math.round(o.score * 100)}%` +
        (o.project_fit ? ` · project fit ${o.project_fit.fit_percent}%` : "") + ` · ${o.task.workload_hours} h · due ${o.task.due_date ?? "—"}`,
      h("div", { class: "muted" }, `Missing skills: ${arr(o.missing_skills).join(", ") || "none"}`),
      o.interested ? " ✓ interested" : h("button", { onclick: () => act(async () => { await api.interest(o.task.id); await opportunities(); }) }, "I'm interested"))))
      : h("p", { class: "muted" }, "No open task fits your learning path and availability yet."));
  }

  async function tasks(): Promise<void> {
    const [ts, subs] = await Promise.all([api.tasks(), api.submissions()]);
    out.replaceChildren(h("h2", {}, "My tasks"), ...ts.map((t: Task) => {
      const summary = h("textarea", { rows: 4, placeholder: "What you did, how, and where the evidence is (min 20 characters)" });
      const links = h("textarea", { rows: 2, placeholder: "links, one per line (https://…)" });
      const files = h("input", { type: "file", multiple: true });
      return h("article", { class: "result" }, h("h3", {}, `${t.title} — ${t.status}`), h("p", {}, t.description),
        arr(t.requirements).length ? h("details", {}, h("summary", {}, `Why this task: implements ${arr(t.requirements).map((r) => r.key).join(", ")}`),
          h("ul", {}, ...arr(t.requirements).map((r) => h("li", {}, `${r.key} ${r.title} — ${r.description}` +
            (arr(r.acceptance_criteria).length ? ` (accepted when: ${arr(r.acceptance_criteria).join("; ")})` : ""))))) : null,
        h("p", {}, `Deliverables: ${arr(t.deliverables).join("; ")}`), h("p", {}, `Due: ${t.due_date ?? "—"} · ${t.workload_hours} h`),
        h("ul", {}, ...arr(t.rubric).map((c) => h("li", {}, `${c.id} (${Math.round(c.weight * 100)}%): ${c.description}`))),
        ["assigned", "revision_requested"].includes(t.status) ? h("form", { onsubmit: (ev: Event) => { ev.preventDefault(); void act(async () => {
          const payload = await Promise.all(Array.from(files.files ?? []).map(fileToPayload));
          await api.submit(t.id, { summary: summary.value, links: lines(links.value), files: payload });
          await tasks();
        }); } }, summary, links, files, h("div", { class: "actions" }, h("button", { type: "submit" }, "Submit work"))) : null,
        ...subs.filter((s) => s.task_id === t.id).map((s) => submissionView(s, null)));
    }));
  }

  void act(portfolio);
}

login();
