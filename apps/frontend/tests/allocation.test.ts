import { afterEach, describe, expect, it, vi } from "vitest";
import result from "./fixtures/allocation_result.json";

/** Renders allocation.html's page against the engine output for the SYNTHETIC fixture
 * (packages/project-intelligence/tests/fixtures/allocation_synthetic.json). */
const team = result.teams[0];
const proposal = (over: object = {}) => ({
  id: 7, project_id: team.project_id, project_title: team.title, version: 2, status: "pending", run_id: 3,
  snapshot_sha256: "abc", created_at: "2000-01-01 00:00:00", superseded_at: null,
  members: team.members.map((m) => ({ student_id: m.student_id, fit_score: m.fit.score, evidence: [] })),
  task_owners: team.tasks.map((t) => ({ task_code: t.code, student_id: t.owner, has_evidence: t.owner_has_evidence })),
  metrics: team.metrics, warnings: [], decision: null, conflicts: [], can_decide: true, ...over,
});
type Call = { url: string; init?: RequestInit };

async function render(routes: Record<string, () => Response>): Promise<{ root: HTMLElement; calls: Call[] }> {
  vi.resetModules();
  document.body.innerHTML = '<main id="app"></main>';
  const calls: Call[] = [];
  vi.stubGlobal("fetch", vi.fn(async (url: string, init?: RequestInit) => {
    calls.push({ url, init });
    const key = Object.keys(routes).sort((a, b) => b.length - a.length).find((k) => url.endsWith(k));
    return key ? routes[key]() : new Response("{}", { status: 404 });
  }));
  await import("../src/allocation");
  const root = document.getElementById("app")!;
  await vi.waitFor(() => expect(root.textContent).not.toMatch(/Solving…|Loading proposals…/));
  return { root, calls };
}
const json = (b: unknown, status = 200) => () => new Response(JSON.stringify(b), { status });

afterEach(() => vi.unstubAllGlobals());

describe("allocation page", () => {
  it("shows the proposal, evidence states and readiness without inventing levels", async () => {
    const { root } = await render({ "/v1/allocation": json(result), "/proposals": json({ viewer_role: "company", proposals: [], unlinked_project_ids: [] }) });
    const text = root.textContent ?? "";
    expect(text).not.toContain("Could not load");
    expect(text).toContain("This is a proposal");
    expect(text).toContain("Final acceptance is made by the company");
    expect(root.querySelectorAll("article.team")).toHaveLength(result.teams.length);
    expect(root.querySelector(".ev-unverified")?.textContent).toBe("Unverified");
    expect(text).toContain("level unknown");                       // #105: keyword record without a level
    expect(text).toContain("#101 ROLE_ONLY_NO_EVIDENCE");          // a role alone is not evidence
    expect(text).toContain("no recorded evidence for SQL");         // task owner without evidence is flagged
    expect(text).toContain("project status is DRAFT");
    expect(text).toContain("TOO_FEW_STUDENTS_WITH_EVIDENCE");      // P3: ready, but nobody has evidence
    expect(text).toContain("No pending proposals for your organisation");
    for (const t of root.querySelectorAll("article.team")) expect(t.textContent).not.toMatch(/lacks|missing skill/i);
  });

  it("explains auth failures", async () => {
    const { root } = await render({ "/v1/allocation": json({ error: "x" }, 403), "/proposals": json({ error: "FORBIDDEN_ROLE" }, 403) });
    expect(root.textContent).toContain("sign in as a company or admin");
  });

  it("accepts a pending proposal with its version and reloads", async () => {
    let decided = false;
    const { root, calls } = await render({
      "/v1/allocation": json(result),
      "/proposals": () => json({ viewer_role: "company", unlinked_project_ids: [],
        proposals: [proposal(decided ? { status: "accepted", can_decide: false, decision: { decision: "accepted", decided_by_user_id: 1,
          decided_by: "Dana", organization_id: 1, decided_at: "2000-01-01 00:00:01", rejection_reason: null } } : {})] })(),
      "/proposals/7/accept": () => { decided = true; return json(proposal({ status: "accepted", decision: { decision: "accepted", decided_by_user_id: 1,
        decided_by: "Dana", organization_id: 1, decided_at: "2000-01-01 00:00:01", rejection_reason: null } }))(); },
    });
    const accept = root.querySelector<HTMLButtonElement>("article.proposal button.accept")!;
    expect(accept).not.toBeNull();
    accept.click();
    await vi.waitFor(() => expect(root.textContent).toContain("accepted by Dana"));
    expect(root.querySelector(".saved")?.textContent).toMatch(/^Saved: project 1 \(version 2\) accepted by Dana/);   // visible confirmation
    expect(root.querySelector("section.review details")?.hasAttribute("open")).toBe(true);
    const post = calls.find((c) => c.url.endsWith("/proposals/7/accept"))!;
    expect(post.init?.method).toBe("POST");
    expect(JSON.parse(String(post.init?.body))).toEqual({ version: 2 });
    expect(root.querySelector("article.proposal button.accept")).toBeNull();
  });

  it("rejects with a reason and shows a stale-proposal error", async () => {
    const { root, calls } = await render({
      "/v1/allocation": json(result),
      "/proposals": json({ viewer_role: "company", unlinked_project_ids: [], proposals: [proposal()] }),
      "/proposals/7/reject": json({ error: "PROPOSAL_STALE", detail: "refresh and review again" }, 409),
    });
    root.querySelector<HTMLTextAreaElement>("article.proposal textarea")!.value = "need SQL";
    root.querySelector<HTMLButtonElement>("article.proposal button.reject")!.click();
    await vi.waitFor(() => expect(root.textContent).toContain("PROPOSAL_STALE: refresh and review again"));
    const post = calls.find((c) => c.url.endsWith("/proposals/7/reject"))!;
    expect(JSON.parse(String(post.init?.body))).toEqual({ version: 2, reason: "need SQL" });
  });

  it("states the server-side company scope", async () => {
    const scoped = { ...result, teams: [], scope: { viewer_role: "company", organization_id: 4, project_ids: [], locked_projects: 0,
      locked_students: 0, redacted: ["other organisations' projects and teams"] } };
    const { root } = await render({ "/v1/allocation": json(scoped), "/proposals": json({ viewer_role: "company", proposals: [], unlinked_project_ids: [] }) });
    expect(root.textContent).toContain("no projects are linked to your organisation yet");
    expect(root.textContent).toContain("Withheld by the server: other organisations' projects and teams");
    expect(root.querySelectorAll("article.team")).toHaveLength(0);
  });

  it("shows no decision controls to viewers who cannot decide", async () => {
    const { root } = await render({
      "/v1/allocation": json(result),
      "/proposals": json({ viewer_role: "admin", unlinked_project_ids: [1], proposals: [proposal({ can_decide: false })] }),
    });
    expect(root.querySelector("article.proposal button")).toBeNull();
    expect(root.textContent).toContain("Not linked to any company yet");
  });
});
