/**
 * Typed HTTP client for the QOYN Career Engine API.
 *
 * Types come from src/api/schema.d.ts, which is GENERATED from packages/shared/schemas/openapi.json
 * (`npm run gen:api`). Never edit schema.d.ts by hand; change packages/shared instead.
 */
import type { components } from "./schema";

type Schemas = components["schemas"];
/** Request fields that have a server-side default may be omitted by callers. */
type WithDefaults<T, K extends keyof T> = Omit<T, K> & Partial<Pick<T, K>>;
type Defaulted = "lang" | "declared_skills";
export type ProfileRequest = WithDefaults<Schemas["ProfileRequest"], Defaulted>;
export type RecommendRequest = WithDefaults<Schemas["RecommendRequest"], Defaulted | "top_k" | "scoring">;
export type AnalyzeRequest = WithDefaults<Schemas["AnalyzeRequest"], Defaulted>;
export type ProfileSkillsResponse = Schemas["ProfileSkillsResponse"];
export type RecommendResponse = Schemas["RecommendResponse"];
export type AnalyzeResponse = Schemas["AnalyzeResponse"];
export type HealthResponse = Schemas["HealthResponse"];
export type Skill = Schemas["Skill"];
export type OccupationMatch = Schemas["OccupationMatch"];

/** Error raised for any non-2xx response. `code` is the API's machine-readable error (or HTTP_<status>). */
export class ApiError extends Error {
  readonly status: number;
  readonly code: string;
  readonly detail: unknown;

  constructor(status: number, code: string, detail: unknown) {
    super(`${code} (HTTP ${status})`);
    this.name = "ApiError";
    this.status = status;
    this.code = code;
    this.detail = detail;
  }
}

export interface ApiClientOptions {
  /** Base URL of the backend; "" (default) = same origin, which the Vite dev proxy forwards. */
  baseUrl?: string;
  fetch?: typeof fetch;
}

export class ApiClient {
  private readonly baseUrl: string;
  private readonly fetchFn: typeof fetch;

  constructor(options: ApiClientOptions = {}) {
    this.baseUrl = (options.baseUrl ?? "").replace(/\/+$/, "");
    this.fetchFn = options.fetch ?? globalThis.fetch.bind(globalThis);
  }

  health(): Promise<HealthResponse> {
    return this.request("GET", "/health");
  }

  profileSkills(body: ProfileRequest): Promise<ProfileSkillsResponse> {
    return this.request("POST", "/v1/profile/skills", body);
  }

  recommend(body: RecommendRequest): Promise<RecommendResponse> {
    return this.request("POST", "/v1/occupations/recommend", body);
  }

  analyze(body: AnalyzeRequest): Promise<AnalyzeResponse> {
    return this.request("POST", "/v1/occupations/analyze", body);
  }

  private async request<T>(method: "GET" | "POST", path: string, body?: unknown): Promise<T> {
    const res = await this.fetchFn(this.baseUrl + path, {
      method,
      headers: body === undefined ? undefined : { "Content-Type": "application/json" },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    const payload: unknown = await res.json().catch(() => null);
    if (!res.ok) {
      const p = payload as { error?: string; detail?: unknown } | null;
      throw new ApiError(res.status, p?.error ?? `HTTP_${res.status}`, p?.detail ?? payload);
    }
    return payload as T;
  }
}
