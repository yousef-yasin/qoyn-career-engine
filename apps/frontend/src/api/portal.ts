/**
 * Typed clients for the Company Portal (/v1/company) and Student Portal (/v1/student).
 * Bearer-token auth; types are GENERATED from packages/shared/schemas/openapi.json.
 */
import { ApiError } from "./client";
import type { components } from "./schema";

type S = components["schemas"];
export type ProjectBriefIn = Partial<S["ProjectBriefIn"]> & Pick<S["ProjectBriefIn"], "title">;
export type ProjectOut = S["ProjectOut"];
export type AnalysisRun = S["AnalysisRun"];
export type ProjectPlan = S["ProjectPlan"];
export type PlanTask = S["PlanTask"];
export type TaskEditIn = S["TaskEditIn"];
export type Task = S["Task"];
export type TaskRecommendation = S["TaskRecommendation"];
export type Progress = S["Progress"];
export type AutoAssignment = S["AutoAssignment"];
export type StudentProjectFit = S["StudentProjectFit"];
export type Submission = S["Submission"];
export type ReviewIn = S["ReviewIn"];
export type Portfolio = S["Portfolio"];
export type Blueprint = S["Blueprint"];
export type StudentCareer = S["StudentCareer"];
export type StudentProfileIn = Partial<S["StudentProfileIn"]>;
export type Opportunity = S["Opportunity"];
export type SubmissionIn = Pick<S["SubmissionIn"], "summary"> & Partial<S["SubmissionIn"]>;
export type ClarificationsIn = S["ClarificationsIn"];

type Method = "GET" | "POST" | "PUT" | "PATCH";

export interface PortalOptions {
  token: string;
  baseUrl?: string;
  fetch?: typeof fetch;
}

class Base {
  protected readonly baseUrl: string;
  protected readonly fetchFn: typeof fetch;
  protected readonly token: string;

  constructor(o: PortalOptions) {
    this.baseUrl = (o.baseUrl ?? "").replace(/\/+$/, "");
    this.fetchFn = o.fetch ?? globalThis.fetch.bind(globalThis);
    this.token = o.token;
  }

  protected async request<T>(method: Method, path: string, body?: unknown): Promise<T> {
    const headers: Record<string, string> = { Authorization: `Bearer ${this.token}` };
    if (body !== undefined) headers["Content-Type"] = "application/json";
    const res = await this.fetchFn(this.baseUrl + path, {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    const payload: unknown = await res.json().catch(() => null);
    if (!res.ok) {
      const p = payload as { error?: string; detail?: unknown; questions?: unknown } | null;
      throw new ApiError(res.status, p?.error ?? (typeof p?.detail === "string" ? p.detail : `HTTP_${res.status}`),
        p?.questions ?? p?.detail ?? payload);
    }
    return payload as T;
  }
}

export class CompanyPortal extends Base {
  listProjects = () => this.request<ProjectOut[]>("GET", "/v1/company/projects");
  createProject = (b: ProjectBriefIn) => this.request<ProjectOut>("POST", "/v1/company/projects", b);
  getProject = (id: number) => this.request<ProjectOut>("GET", `/v1/company/projects/${id}`);
  updateBrief = (id: number, b: ProjectBriefIn) => this.request<ProjectOut>("PUT", `/v1/company/projects/${id}/brief`, b);
  clarify = (id: number, b: ClarificationsIn) => this.request<ProjectOut>("POST", `/v1/company/projects/${id}/clarifications`, b);
  startAnalysis = (id: number) => this.request<AnalysisRun>("POST", `/v1/company/projects/${id}/analysis`);
  analysis = (id: number) => this.request<AnalysisRun>("GET", `/v1/company/projects/${id}/analysis`);
  plan = (id: number) => this.request<ProjectPlan>("GET", `/v1/company/projects/${id}/plan`);
  editTask = (id: number, code: string, b: TaskEditIn) =>
    this.request<ProjectPlan>("PATCH", `/v1/company/projects/${id}/plan/tasks/${encodeURIComponent(code)}`, b);
  approvePlan = (id: number) => this.request<ProjectOut>("POST", `/v1/company/projects/${id}/plan/approve`);
  tasks = (id: number) => this.request<Task[]>("GET", `/v1/company/projects/${id}/tasks`);
  recommendations = (id: number) => this.request<TaskRecommendation[]>("GET", `/v1/company/projects/${id}/recommendations`);
  assign = (taskId: number, studentId: number) =>
    this.request<Task>("POST", `/v1/company/tasks/${taskId}/assignment`, { student_id: studentId });
  studentFit = (id: number) => this.request<StudentProjectFit[]>("GET", `/v1/company/projects/${id}/student-fit`);
  blueprint = (pid: number) => this.request<Blueprint>("GET", `/v1/company/projects/${pid}/blueprint`);
  async blueprintMarkdown(pid: number): Promise<string> {
    const res = await this.fetchFn(`${this.baseUrl}/v1/company/projects/${pid}/blueprint.md`,
      { method: "GET", headers: { Authorization: `Bearer ${this.token}` } });
    if (!res.ok) throw new ApiError(res.status, `HTTP_${res.status}`, null);
    return res.text();
  }
  autoAssign = (id: number) => this.request<AutoAssignment[]>("POST", `/v1/company/projects/${id}/assignments/auto`);
  progress = (id: number) => this.request<Progress>("GET", `/v1/company/projects/${id}/progress`);
  submissions = (id: number) => this.request<Submission[]>("GET", `/v1/company/projects/${id}/submissions`);
  review = (submissionId: number, b: ReviewIn) => this.request<Submission>("POST", `/v1/company/submissions/${submissionId}/review`, b);
}

export class StudentPortal extends Base {
  portfolio = () => this.request<Portfolio>("GET", "/v1/student/portfolio");
  career = (occupationUri?: string) => this.request<StudentCareer>("GET", "/v1/student/career" +
    (occupationUri ? `?occupation_uri=${encodeURIComponent(occupationUri)}` : ""));
  updateProfile = (b: StudentProfileIn) => this.request<Portfolio>("PUT", "/v1/student/profile", b);
  opportunities = () => this.request<Opportunity[]>("GET", "/v1/student/opportunities");
  interest = (taskId: number) => this.request<Opportunity>("POST", `/v1/student/opportunities/${taskId}/interest`);
  tasks = () => this.request<Task[]>("GET", "/v1/student/tasks");
  submit = (taskId: number, b: SubmissionIn) => this.request<Submission>("POST", `/v1/student/tasks/${taskId}/submissions`, b);
  submissions = () => this.request<Submission[]>("GET", "/v1/student/submissions");
}

/** Reads a File into the base64 payload the submission contract expects. */
export async function fileToPayload(f: File): Promise<{ name: string; content_type: string; content_base64: string }> {
  const bytes = new Uint8Array(await f.arrayBuffer());
  let bin = "";
  for (let i = 0; i < bytes.length; i += 0x8000) bin += String.fromCharCode(...bytes.subarray(i, i + 0x8000));
  return { name: f.name, content_type: f.type || "application/octet-stream", content_base64: btoa(bin) };
}
