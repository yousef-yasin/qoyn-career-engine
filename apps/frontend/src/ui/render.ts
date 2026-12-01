/**
 * Pure DOM rendering for API responses. Builds nodes with textContent only (never innerHTML),
 * so text coming from the API or the user cannot inject markup.
 */
import type { AnalyzeResponse, ProfileSkillsResponse, RecommendResponse } from "../api/client";

function el<K extends keyof HTMLElementTagNameMap>(tag: K, text?: string, cls?: string): HTMLElementTagNameMap[K] {
  const node = document.createElement(tag);
  if (text !== undefined) node.textContent = text;
  if (cls) node.className = cls;
  return node;
}

const pct = (x: number) => `${Math.round(x * 100)}%`;

export function renderSkills(res: ProfileSkillsResponse): HTMLElement {
  const box = el("section", undefined, "result");
  box.append(el("h2", `Skills (${res.distinct_skills})`));
  if (res.skills.length === 0) {
    box.append(el("p", "No skills found. Add more detail to the profile.", "muted"));
    return box;
  }
  const list = el("ul", undefined, "skills");
  for (const s of res.skills) {
    const li = el("li");
    li.append(el("strong", s.label), el("span", ` ${s.status} · ${pct(s.confidence)}`, "muted"));
    const quote = (s.evidence ?? []).find((e) => e.quote)?.quote;
    if (quote) li.append(el("q", quote));
    for (const c of s.cautions ?? []) li.append(el("div", c, "caution"));
    list.append(li);
  }
  box.append(list);
  return box;
}

export function renderRecommendations(
  res: RecommendResponse,
  onSelect?: (occupationUri: string) => void,
): HTMLElement {
  const box = el("section", undefined, "result");
  box.append(el("h2", "Occupations"));
  if (res.abstained) {
    box.append(el("p", "Not enough evidence to recommend occupations. Add more detail to the profile.", "muted"));
    return box;
  }
  if (res.answer) {
    box.append(el("p", `Answer level: ${res.answer.answer_level} - ${res.answer.answer_reason}`, "muted"));
  }
  const list = el("ol", undefined, "occupations");
  for (const o of res.occupations) {
    const li = el("li");
    const btn = el("button", o.label, "link");
    btn.type = "button";
    btn.dataset.uri = o.occupation_uri;
    if (onSelect) btn.addEventListener("click", () => onSelect(o.occupation_uri));
    li.append(btn, el("span", ` essentials ${o.essential_demonstrated}/${o.essential_total}`, "muted"));
    list.append(li);
  }
  box.append(list);
  return box;
}

export function renderAnalysis(res: AnalyzeResponse): HTMLElement {
  const box = el("section", undefined, "result");
  box.append(el("h2", `Readiness: ${res.occupation.label}`));
  box.append(el("p", `Verdict: ${res.verdict} · expected coverage ${pct(res.expected_coverage)}`, "muted"));
  if (res.gaps.length) {
    box.append(el("h3", "Essential skills without evidence"));
    const gaps = el("ul");
    for (const g of res.gaps) gaps.append(el("li", g));
    box.append(gaps);
  }
  for (const c of res.caveats) box.append(el("div", c, "caution"));
  return box;
}
