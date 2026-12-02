import { describe, expect, it, vi } from "vitest";
import { ApiError } from "../src/api/client";
import { CompanyPortal, StudentPortal, fileToPayload } from "../src/api/portal";

function fakeFetch(status: number, body: unknown) {
  return vi.fn(async () => new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } }));
}
const call = (f: ReturnType<typeof fakeFetch>, i = 0) => f.mock.calls[i] as unknown as [string, RequestInit];

describe("portal clients", () => {
  it("downloads the Blueprint as Markdown text with the bearer token, and reports HTTP errors", async () => {
    const fetch = vi.fn(async () => new Response("# P -- QOYN Phase 3 Blueprint\n## A. Executive Summary", { status: 200 }));
    const api = new CompanyPortal({ token: "t0k", baseUrl: "http://api.test", fetch });
    expect(await api.blueprintMarkdown(5)).toContain("## A. Executive Summary");
    const [url, init] = call(fetch as unknown as ReturnType<typeof fakeFetch>);
    expect(url).toBe("http://api.test/v1/company/projects/5/blueprint.md");
    expect((init.headers as Record<string, string>).Authorization).toBe("Bearer t0k");
    const missing = new CompanyPortal({ token: "t", fetch: vi.fn(async () => new Response("", { status: 404 })) });
    await expect(missing.blueprintMarkdown(5)).rejects.toBeInstanceOf(ApiError);
  });

  it("sends the bearer token and uses the documented company paths and methods", async () => {
    const fetch = fakeFetch(200, {});
    const api = new CompanyPortal({ token: "t0k", baseUrl: "http://api.test/", fetch });
    await api.createProject({ title: "Invoice reader" });
    await api.startAnalysis(3);
    await api.editTask(3, "T 1", { workload_hours: 5 });
    await api.assign(7, 9);
    await api.autoAssign(3);
    await api.studentFit(3);
    await api.review(4, { decision: "accept", feedback: "" });
    const [url, init] = call(fetch);
    expect(url).toBe("http://api.test/v1/company/projects");
    expect((init.headers as Record<string, string>).Authorization).toBe("Bearer t0k");
    expect(fetch.mock.calls.map((c) => [(c as unknown as [string, RequestInit])[1].method, (c as unknown as [string])[0]])).toEqual([
      ["POST", "http://api.test/v1/company/projects"],
      ["POST", "http://api.test/v1/company/projects/3/analysis"],
      ["PATCH", "http://api.test/v1/company/projects/3/plan/tasks/T%201"],
      ["POST", "http://api.test/v1/company/tasks/7/assignment"],
      ["POST", "http://api.test/v1/company/projects/3/assignments/auto"],
      ["GET", "http://api.test/v1/company/projects/3/student-fit"],
      ["POST", "http://api.test/v1/company/submissions/4/review"],
    ]);
    expect(JSON.parse(call(fetch, 3)[1].body as string)).toEqual({ student_id: 9 });
    expect(call(fetch, 4)[1].body).toBeUndefined();
  });

  it("surfaces blocking clarification questions on a 409", async () => {
    const qs = [{ id: "brief:goals", source: "brief_check", field: "goals", question: "What are the goals?", blocking: true }];
    const api = new CompanyPortal({ token: "x", fetch: fakeFetch(409, { error: "CLARIFICATION_REQUIRED", detail: "", questions: qs }) });
    const err = await api.startAnalysis(1).catch((e: unknown) => e);
    expect(err).toBeInstanceOf(ApiError);
    expect((err as ApiError).code).toBe("CLARIFICATION_REQUIRED");
    expect((err as ApiError).detail).toEqual(qs);
  });

  it("student submissions carry files as base64 and auth failures map to ApiError", async () => {
    const fetch = fakeFetch(201, { id: 1 });
    const api = new StudentPortal({ token: "s", fetch });
    const file = await fileToPayload(new File(["print('hi')"], "a.py", { type: "text/x-python" }));
    expect(file).toEqual({ name: "a.py", content_type: "text/x-python", content_base64: btoa("print('hi')") });
    await api.submit(2, { summary: "Implemented the endpoint and tests.", files: [file] });
    expect(call(fetch)[0]).toBe("/v1/student/tasks/2/submissions");
    const denied = new StudentPortal({ token: "bad", fetch: fakeFetch(401, { detail: "INVALID_TOKEN" }) });
    await expect(denied.portfolio()).rejects.toMatchObject({ status: 401, code: "INVALID_TOKEN" });
  });
});
