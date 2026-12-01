import { describe, expect, it, vi } from "vitest";
import { ApiClient, ApiError } from "../src/api/client";

function fakeFetch(status: number, body: unknown) {
  return vi.fn(async () => new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } }));
}

describe("ApiClient", () => {
  it("posts JSON to the versioned endpoint and returns the parsed body", async () => {
    const fetch = fakeFetch(200, { skills: [], distinct_skills: 0, linked_concepts: 0, calibration_domain: "x" });
    const api = new ApiClient({ baseUrl: "http://api.test/", fetch });
    const res = await api.profileSkills({ text: "Skills: SQL", lang: "en" });
    expect(res.distinct_skills).toBe(0);
    const [url, init] = fetch.mock.calls[0] as unknown as [string, RequestInit];
    expect(url).toBe("http://api.test/v1/profile/skills");
    expect(init.method).toBe("POST");
    expect(JSON.parse(init.body as string)).toEqual({ text: "Skills: SQL", lang: "en" });
  });

  it("uses the documented paths for every endpoint", async () => {
    const fetch = fakeFetch(200, {});
    const api = new ApiClient({ fetch });
    await api.health();
    await api.recommend({ text: "x", top_k: 3 });
    await api.analyze({ text: "x", occupation_uri: "o:1" });
    expect(fetch.mock.calls.map((c) => (c as unknown as [string])[0])).toEqual([
      "/health",
      "/v1/occupations/recommend",
      "/v1/occupations/analyze",
    ]);
  });

  it("maps API error bodies to ApiError with the machine-readable code", async () => {
    const api = new ApiClient({ fetch: fakeFetch(404, { error: "UNKNOWN_OCCUPATION", detail: "" }) });
    const err = await api.analyze({ text: "x", occupation_uri: "o:none" }).catch((e) => e);
    expect(err).toBeInstanceOf(ApiError);
    expect(err.status).toBe(404);
    expect(err.code).toBe("UNKNOWN_OCCUPATION");
  });

  it("falls back to HTTP_<status> when the error body is not the API shape", async () => {
    const fetch = vi.fn(async () => new Response("gateway down", { status: 502 }));
    const err = await new ApiClient({ fetch }).health().catch((e) => e);
    expect(err.code).toBe("HTTP_502");
  });
});
