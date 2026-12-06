// CV analysis on the portfolio page (job_simulator.php #cvAnalysis).
// Flow (existing endpoints): start -> upload CV -> save optional project link
// -> analyze. The analyze response carries profile_skills: the CV skills that
// were stored on the student's profile (user_skills, source 'cv').
document.addEventListener("DOMContentLoaded", () => {
  const form = document.getElementById("cvSimForm");
  const startBtn = document.getElementById("startBtn");
  const roleKey = document.getElementById("role_key");
  const cvFile = document.getElementById("cv_file");
  const githubUrl = document.getElementById("github_url");
  const resultBox = document.getElementById("result");
  if (!form || !startBtn || !resultBox) return;

  const API = "/utbn-backend/api";
  const tr = (key, fallback) => {
    const v = (typeof t === "function") ? t(key) : key;
    return (v && v !== key) ? v : fallback;
  };
  const esc = (s) => String(s ?? "").replace(/[&<>"']/g, (m) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[m]));
  const csrf = () => localStorage.getItem("csrf_token") || "";

  function status(text, isError) {
    resultBox.style.display = "block";
    resultBox.classList.toggle("err", !!isError);
    resultBox.textContent = text;
  }

  async function postJson(path, body) {
    const res = await fetch(`${API}/${path}`, {
      method: "POST",
      credentials: "include",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": csrf() },
      body: JSON.stringify(body),
    });
    let data = null;
    try { data = await res.json(); } catch (e) { data = null; }
    if (!res.ok || !data || data.ok === false) {
      throw new Error((data && (data.message || data.error)) || `HTTP ${res.status}`);
    }
    return data;
  }

  // Consistent display names (assets/js/skill_names.js); raw list if not loaded.
  const labels = (arr) => (typeof window.qoyneSkillLabels === "function" ? window.qoyneSkillLabels(arr) : (Array.isArray(arr) ? arr : []));
  const chips = (arr, cls) => {
    const list = labels(arr);
    return list.length
      ? `<div class="cv-sim-chips">${list.map((x) => `<span class="cv-sim-chip ${cls || ""}">${esc(x)}</span>`).join("")}</div>`
      : "";
  };
  // Readiness verdicts come from the AI service in English ("Needs Improvement");
  // show the translated label (readiness_verdict_<slug>), raw text if unknown.
  const verdictLabel = (v) => {
    const raw = String(v ?? "").trim();
    if (!raw) return "–";
    return tr("readiness_verdict_" + raw.toLowerCase().replace(/[^a-z0-9]+/g, "_").replace(/^_|_$/g, ""), raw);
  };

  function renderResult(d, simulationId) {
    const num = (v) => (Number.isFinite(Number(v)) ? Math.round(Number(v)) : "–");
    const saved = Array.isArray(d.profile_skills) ? d.profile_skills : [];
    let html = `<div class="cv-sim-scores">
        <div><span>${esc(tr("cv_sim_score_cv", "CV score"))}</span><b>${num(d.cv_score)}</b></div>
        <div><span>${esc(tr("cv_sim_score_final", "Readiness"))}</span><b>${num(d.final_score)}</b></div>
        <div><span>${esc(tr("cv_sim_verdict", "Verdict"))}</span><b>${esc(verdictLabel(d.verdict))}</b></div>
      </div>`;
    if (d.profile_skills_saved === false) {
      html += `<p class="err">${esc(tr("cv_sim_skills_not_saved", "The analysis finished, but your skills could not be saved to your profile. Please try again."))}</p>`;
    } else if (saved.length) {
      html += `<strong>${esc(tr("cv_sim_skills_added", "Skills added to your profile"))}</strong>${chips(saved)}`;
    } else {
      html += `<p>${esc(tr("cv_sim_no_skills", "No skills were detected in this CV."))}</p>`;
    }
    if (Array.isArray(d.matched_skills) && d.matched_skills.length) {
      html += `<strong>${esc(tr("cv_sim_matched", "Matched for this role"))}</strong>${chips(d.matched_skills)}`;
    }
    if (Array.isArray(d.missing_skills) && d.missing_skills.length) {
      html += `<strong>${esc(tr("cv_sim_missing", "Missing for this role"))}</strong>${chips(d.missing_skills, "miss")}`;
    }
    html += `<a class="btn btn-outline-dark btn-sm" href="job_simulator_report.php?simulation_id=${encodeURIComponent(simulationId)}">${esc(tr("cv_sim_report", "View full report"))}</a>`;
    resultBox.classList.remove("err");
    resultBox.style.display = "block";
    resultBox.innerHTML = html;
  }

  form.addEventListener("submit", async (ev) => {
    ev.preventDefault();
    if (startBtn.disabled) return;
    const file = cvFile && cvFile.files && cvFile.files[0];
    if (!file) {
      status(tr("cv_sim_need_file", "Choose a PDF or DOCX CV first."), true);
      return;
    }
    if (!/\.(pdf|docx)$/i.test(file.name)) {
      const ext = (file.name.match(/\.([^.]+)$/) || [, ""])[1].toUpperCase();
      status(tr("cv_sim_bad_type", "This file type is not supported. Upload your CV as a PDF or DOCX file.")
        + (ext ? ` (${ext})` : ""), true);
      return;
    }
    if (file.size > 10 * 1024 * 1024) {
      status(tr("cv_sim_too_large", "This file is larger than 10 MB. Upload a smaller PDF or DOCX file."), true);
      return;
    }
    const failed = tr("cv_sim_failed", "Something went wrong");
    startBtn.disabled = true;
    try {
      status(tr("cv_sim_starting", "Starting…"));
      const start = await postJson("job_simulator_start.php", { role_key: roleKey.value });
      const simulationId = start.simulation_id;

      status(tr("cv_sim_uploading", "Uploading CV…"));
      const fd = new FormData();
      fd.append("simulation_id", simulationId);
      fd.append("cv_file", file);
      const up = await fetch(`${API}/job_simulator_upload_cv.php`, {
        method: "POST", credentials: "include", headers: { "X-CSRF-Token": csrf() }, body: fd,
      });
      let upData = null;
      try { upData = await up.json(); } catch (e) { upData = null; }
      if (!up.ok || !upData || !upData.ok) throw new Error((upData && (upData.message || upData.error)) || `HTTP ${up.status}`);

      // Same call as before; the "saving link" message only when a link was given.
      const projectUrl = (githubUrl.value || "").trim();
      if (projectUrl) status(tr("cv_sim_saving", "Saving project link…"));
      await postJson("job_simulator_add_project.php", { simulation_id: simulationId, project_url: projectUrl });

      status(tr("cv_sim_analyzing", "Analyzing your CV… this usually takes a few seconds."));
      const result = await postJson("job_simulator_analyze.php", { simulation_id: simulationId });
      renderResult(result, simulationId);
    } catch (err) {
      console.error("[cv analysis]", err);
      const code = err && err.message ? err.message : "";
      const known = {
        INVALID_FILE_TYPE: tr("cv_sim_bad_type", "This file type is not supported. Upload your CV as a PDF or DOCX file."),
        FILE_TOO_LARGE: tr("cv_sim_too_large", "This file is larger than 10 MB. Upload a smaller PDF or DOCX file."),
      };
      status(known[code] || `${failed}: ${code}`, true);
    } finally {
      startBtn.disabled = false;
    }
  });
});
