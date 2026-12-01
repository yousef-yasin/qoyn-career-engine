/** Developer console: exercises the three API endpoints end to end. Not the QOYN product UI. */
import "./styles.css";
import { ApiClient, ApiError } from "./api/client";
import { renderAnalysis, renderRecommendations, renderSkills } from "./ui/render";

const api = new ApiClient({ baseUrl: import.meta.env.VITE_API_BASE_URL ?? "" });
const root = document.getElementById("app")!;

root.innerHTML = `
  <h1>QOYN Career Engine</h1>
  <p class="muted" id="status">Checking backend…</p>
  <form id="form">
    <label for="text">Profile text (English or Arabic)</label>
    <textarea id="text" rows="8" required placeholder="Built REST APIs in Python with Django. Skills: SQL, Docker"></textarea>
    <label for="lang">Label language</label>
    <select id="lang"><option value="en">English</option><option value="ar">Arabic</option></select>
    <div class="actions">
      <button type="submit" value="skills">Find skills</button>
      <button type="submit" value="recommend">Recommend occupations</button>
    </div>
  </form>
  <div id="out"></div>`;

const form = root.querySelector<HTMLFormElement>("#form")!;
const out = root.querySelector<HTMLDivElement>("#out")!;
const status = root.querySelector<HTMLParagraphElement>("#status")!;
const profile = () => ({
  text: root.querySelector<HTMLTextAreaElement>("#text")!.value,
  lang: root.querySelector<HTMLSelectElement>("#lang")!.value as "en" | "ar",
});

function message(text: string, cls: string): HTMLParagraphElement {
  const p = document.createElement("p");
  p.className = cls;
  p.textContent = text;
  return p;
}

async function run(task: () => Promise<HTMLElement>): Promise<void> {
  out.replaceChildren(message("Working… (the first request loads the engine and can take a minute)", "muted"));
  try {
    out.replaceChildren(await task());
  } catch (e) {
    out.replaceChildren(message(e instanceof ApiError ? `API error: ${e.message}` : `Network error: ${String(e)}`, "caution"));
  }
}

const analyze = (uri: string) =>
  void run(async () => renderAnalysis(await api.analyze({ ...profile(), occupation_uri: uri })));

form.addEventListener("submit", (ev) => {
  ev.preventDefault();
  const action = (ev.submitter as HTMLButtonElement | null)?.value;
  if (action === "recommend") {
    void run(async () => renderRecommendations(await api.recommend({ ...profile(), top_k: 10 }), analyze));
  } else {
    void run(async () => renderSkills(await api.profileSkills(profile())));
  }
});

api.health().then(
  (h) => {
    const engine = h.engine_loaded ? `loaded (${h.linker ?? "lexical"})` : "loads on first request";
    status.textContent = `Backend OK · API ${h.api_version} · engine ${engine}`;
  },
  () => {
    status.textContent = "Backend not reachable. Start it with: python -m qoyn_backend";
  },
);
