import { describe, expect, it, vi } from "vitest";
import type { ProfileSkillsResponse, RecommendResponse } from "../src/api/client";
import { renderRecommendations, renderSkills } from "../src/ui/render";

const skills: ProfileSkillsResponse = {
  skills: [
    {
      esco_uri: "s:sql", label: "SQL", also_matches: [], confidence: 0.62, demonstrated: true, explicit: true,
      status: "explicit", cautions: ["linked through a short acronym"],
      evidence: [{ kind: "label_match", source_id: "profile", locator: "8-11", quote: "SQL", strength: 0.6, evidence_type: "explicit_list" }],
    },
  ],
  distinct_skills: 1, linked_concepts: 1, calibration_domain: "job-ad",
};

describe("renderSkills", () => {
  it("shows label, status, confidence, quoted evidence and cautions", () => {
    const node = renderSkills(skills);
    expect(node.querySelector("strong")?.textContent).toBe("SQL");
    expect(node.textContent).toContain("explicit · 62%");
    expect(node.querySelector("q")?.textContent).toBe("SQL");
    expect(node.querySelector(".caution")?.textContent).toContain("acronym");
  });

  it("never interprets API text as HTML", () => {
    const evil = { ...skills, skills: [{ ...skills.skills[0], label: "<img src=x onerror=alert(1)>" }] };
    const node = renderSkills(evil);
    expect(node.querySelector("img")).toBeNull();
    expect(node.querySelector("strong")?.textContent).toBe("<img src=x onerror=alert(1)>");
  });
});

describe("renderRecommendations", () => {
  it("explains abstention instead of showing an empty list", () => {
    const node = renderRecommendations({ abstained: true, answer: null, occupations: [] });
    expect(node.querySelector("ol")).toBeNull();
    expect(node.textContent).toContain("Not enough evidence");
  });

  it("lists occupations and reports the selected URI", () => {
    const res: RecommendResponse = {
      abstained: false,
      answer: { answer_level: "family", top1_margin: 0.02, family_isco4: "2511", family_share_top10: 0.4, answer_reason: "small margin", top1_demonstrated_essentials: 2 },
      occupations: [{ occupation_uri: "o:ds", label: "data scientist", isco_group: "2511", score: 3, essential_demonstrated: 2, essential_total: 9, sources: ["esco"] }],
    };
    const onSelect = vi.fn();
    const node = renderRecommendations(res, onSelect);
    expect(node.textContent).toContain("Answer level: family");
    node.querySelector<HTMLButtonElement>("button")!.click();
    expect(onSelect).toHaveBeenCalledWith("o:ds");
  });
});
