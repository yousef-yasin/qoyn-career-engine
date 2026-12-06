/*
 * company_student_profile.php page logic — Integration Phase 1.
 *
 * Card-building for Projects/Skills/Certificates is NOT reimplemented here:
 * it calls window.QoynPortfolioRender (assets/js/portfolio-render.js), the
 * exact same builder functions portfolio.js and portfolio-public.js already
 * use, so a project/skill/certificate card has one real implementation
 * platform-wide. This file only wires api/company_student_profile_get.php's
 * response into the DOM and renders the sections that endpoint alone
 * provides (Company Match, Learning Path & Progress, Student AI Summary,
 * Career Recommendations, Skill Gap Summary, QPE & CV) — the same
 * panel/match-card/score-bar markup company_results.php already uses for
 * the equivalent company-side sections.
 */
document.addEventListener("DOMContentLoaded", () => {
  const { escapeHtml, stripProtocol, formatProjectDate, formatStatNumber, buildProjectCard, buildSkillChip, buildCertificateCard } = window.QoynPortfolioRender;

  function esc(s) { return escapeHtml(s ?? ""); }
  function tSafe(key, fallback) { return (typeof t === "function") ? t(key) : (fallback ?? key); }
  function tFmt(key, vars, fallback) {
    let s = tSafe(key, fallback);
    Object.keys(vars || {}).forEach((k) => { s = s.replace(new RegExp("\\{" + k + "\\}", "g"), vars[k]); });
    return s;
  }

  function scoreColor(score) {
    if (score >= 70) return "var(--good)";
    if (score >= 40) return "var(--warn)";
    return "var(--bad)";
  }

  function scoreBarHtml(score) {
    const n = Math.round(Number(score) || 0);
    return `
      <div class="score-wrap">
        <div class="score-bar"><div class="score-bar-fill" style="width:${n}%;background:${scoreColor(n)}"></div></div>
        <span class="score-num">${n}/100</span>
      </div>
    `;
  }

  function formatDateTime(v) {
    if (!v) return "";
    const d = new Date(String(v).replace(" ", "T"));
    if (isNaN(d.getTime())) return "";
    return d.toLocaleString(undefined, { month: "short", day: "numeric", year: "numeric", hour: "2-digit", minute: "2-digit" });
  }

  function listHtml(items) {
    return Array.isArray(items) && items.length
      ? "<ul>" + items.map(x => `<li>${esc(x)}</li>`).join("") + "</ul>"
      : `<p style="color:#b2bccb;font-style:italic">${tSafe("csp_none_noted", "None noted")}</p>`;
  }

  function showUnavailable(title, text) {
    document.getElementById("unavailableTitle").textContent = title;
    document.getElementById("unavailableText").textContent = text;
    document.getElementById("unavailableState").style.display = "";
  }

  let LAST_PROFILE = null;
  function renderProfile(p) {
    LAST_PROFILE = p;
    const hero = document.getElementById("profileHero");
    const field = (name) => hero.querySelector('[data-field="' + name + '"]');

    const name = p.name || tSafe("csp_unnamed_student", "Unnamed student");
    window.QoynAvatar.render(field("avatar"), p);
    field("name").textContent = name;
    document.getElementById("pageHeading").textContent = tFmt("csp_profile_suffix", { name }, "{name} — Profile");

    const roleEl = field("role-line");
    const major = p.major ? p.major.trim() : "";
    const gradYear = p.graduation_year;
    roleEl.textContent = major && gradYear ? tFmt("csp_major_class_of", { major, year: gradYear }, "{major} · Class of {year}")
      : major ? major
      : gradYear ? tFmt("csp_class_of", { year: gradYear }, "Class of {year}")
      : "";

    field("bio").textContent = p.bio || "";

    function setChip(key, value) {
      const chip = field(key + "-chip");
      const text = field(key);
      if (value) { text.textContent = value; chip.style.display = ""; }
      else { chip.style.display = "none"; }
    }
    setChip("country", p.country);
    setChip("github", p.github_username ? "github.com/" + p.github_username : null);
    setChip("linkedin", p.linkedin_url ? stripProtocol(p.linkedin_url) : null);
  }

  function renderStats(stats) {
    const grid = document.getElementById("statsGrid");
    if (!stats) return;
    grid.querySelectorAll("[data-stat]").forEach((el) => {
      const key = el.getAttribute("data-stat");
      if (Object.prototype.hasOwnProperty.call(stats, key)) {
        el.textContent = formatStatNumber(stats[key]);
      }
    });
  }

  function renderMatch(m) {
    const body = document.getElementById("matchBody");
    const meta = document.getElementById("matchMeta");
    meta.textContent = "";

    const skillsHtml = m.has_company_skills_data
      ? `
        <div class="match-card-sub" style="margin-top:10px">${tSafe("csp_matching_skills", "Matching skills")}</div>
        <div class="match-card-meta-row">${(m.matching_skills || []).map(s => `<span class="pill good">${esc(s.skill_name)}</span>`).join("") || `<span class="pill pill-more">${tSafe("csp_none_yet", "None yet")}</span>`}</div>
        <div class="match-card-sub" style="margin-top:8px">${tSafe("csp_skills_to_develop", "Skills to develop")}</div>
        <div class="match-card-meta-row">${(m.missing_skills || []).map(s => `<span class="pill warn">${esc(s.skill_name)}</span>`).join("") || `<span class="pill pill-more">${tSafe("csp_none", "None")}</span>`}</div>
      `
      : `<div class="match-card-reason">${tSafe("csp_no_company_skills", "Your company hasn't listed its technical requirements yet — skill fit will appear once you do.")}</div>`;

    body.innerHTML = `
      <div class="match-card">
        <div class="match-card-top">
          <div>
            <div class="match-card-title">${esc(m.path_title || (m.path_id ? tFmt("csp_path_hash", { id: m.path_id }, "Path #{id}") : tSafe("csp_unlinked_path", "Unlinked path")))}</div>
            <div class="match-card-sub">${tSafe("csp_matched_path", "Matched learning path")}</div>
          </div>
          ${scoreBarHtml(m.fit_percent)}
        </div>
        ${skillsHtml}
      </div>
    `;
  }

  function renderRecruitment(status, history) {
    const body = document.getElementById("recruitmentBody");
    const R = window.QoynRecruitmentStatus;

    const timelineHtml = (history || []).slice().reverse().map((h) => {
      const c = R.colorFor(h.status);
      return `
        <div class="recruitment-timeline-row">
          <span class="recruitment-timeline-dot" style="background:${c.color}"></span>
          <span class="recruitment-timeline-status">${esc(R.label(h.status))}</span>
          <span class="recruitment-timeline-date">${esc(formatDateTime(h.changed_at))}</span>
        </div>
      `;
    }).join("");

    body.innerHTML = `
      <div class="recruitment-current">
        ${R.pillHtml(status)}
        ${R.selectHtml(studentId, status)}
      </div>
      ${timelineHtml
        ? `<div class="recruitment-timeline">${timelineHtml}</div>`
        : `<p style="color:#b2bccb;font-style:italic;font-size:12.5px">${tSafe("csp_no_status_changes", "No status changes recorded yet.")}</p>`}
    `;
  }

  function renderPathProgress(learningPath, progress) {
    const body = document.getElementById("pathProgressBody");
    const rows = [];

    rows.push(`<div class="kv-row"><span class="k">${tSafe("csp_selected_path", "Selected path")}</span><span class="v">${learningPath ? esc(learningPath.title) : tSafe("csp_not_selected", "Not selected")}</span></div>`);
    if (learningPath && learningPath.selected_at) {
      rows.push(`<div class="kv-row"><span class="k">${tSafe("csp_selected_on", "Selected on")}</span><span class="v">${esc(formatDateTime(learningPath.selected_at))}</span></div>`);
    }

    if (progress) {
      rows.push(`<div class="kv-row"><span class="k">${tSafe("csp_level", "Level")}</span><span class="v">${esc(progress.level_label || "—")}</span></div>`);
      rows.push(`<div class="kv-row"><span class="k">${tSafe("csp_phase2", "Phase 2")}</span><span class="v">${tFmt("csp_passed_of_total", { passed: progress.phase2_passed ?? 0, total: progress.phase2_total ?? 0 })}${progress.phase2_ready ? tSafe("csp_ready_suffix", " · Ready") : ""}</span></div>`);
      rows.push(`<div class="kv-row"><span class="k">${tSafe("csp_phase3", "Phase 3")}</span><span class="v">${tFmt("csp_passed_of_total", { passed: progress.phase3_passed ?? 0, total: progress.phase3_total ?? 0 })}${progress.phase3_ready ? tSafe("csp_ready_suffix", " · Ready") : ""}</span></div>`);
    } else {
      rows.push(`<div class="kv-row"><span class="k">${tSafe("csp_progress", "Progress")}</span><span class="v">${tSafe("csp_no_progress_data", "No progress data available")}</span></div>`);
    }

    body.innerHTML = rows.join("");
  }

  function renderAiSummary(a) {
    const meta = document.getElementById("aiSummaryMeta");
    const body = document.getElementById("aiSummaryBody");
    if (!a) return; // keep the default empty-state markup already in the HTML

    meta.textContent = tFmt("csp_generated_on", { date: formatDateTime(a.created_at) }, "Generated {date}") + (a.ai_model ? " · " + a.ai_model.replace("models/", "") : "");
    body.innerHTML = `
      <p class="analysis-summary">${esc(a.summary || "")}</p>
      <div class="analysis-grid">
        <div class="analysis-block"><h3>${tSafe("csp_strengths", "Strengths")}</h3>${listHtml(a.strengths)}</div>
        <div class="analysis-block"><h3>${tSafe("csp_gaps", "Gaps")}</h3>${listHtml(a.gaps)}</div>
        <div class="analysis-block"><h3>${tSafe("csp_focus_areas", "Focus Areas")}</h3>${listHtml(a.focus_areas)}</div>
        <div class="analysis-block"><h3>${tSafe("csp_company_fit", "Company Fit")}</h3><p>${esc(a.company_fit || "")}</p></div>
        <div class="analysis-block" style="grid-column:1/-1"><h3>${tSafe("csp_profile_completeness_notes", "Profile Completeness Notes")}</h3><p>${esc(a.profile_completeness_notes || "")}</p></div>
      </div>
    `;
  }

  function renderCareerRecommendations(recs) {
    if (!Array.isArray(recs) || !recs.length) return;
    const body = document.getElementById("careerRecBody");
    body.innerHTML = `<div class="match-list">${recs.map(r => `
      <div class="match-card">
        <div class="match-card-top">
          <div><div class="match-card-title">${esc(r.role_name || r.role_key || tFmt("csp_role_hash", { id: r.role_id }, "Role #{id}"))}</div></div>
          ${scoreBarHtml(r.match_score)}
        </div>
        <div class="match-card-reason">${esc(r.reason || "")}</div>
      </div>
    `).join("")}</div>`;
  }

  function renderSkillGaps(gaps) {
    if (!Array.isArray(gaps) || !gaps.length) return;
    const body = document.getElementById("skillGapBody");
    body.innerHTML = `<div class="match-list">${gaps.map(g => {
      const missingHtml = (g.missing_skills || []).slice(0, 8).map(s => `<span class="pill">${esc(s)}</span>`).join("");
      return `
        <div class="match-card">
          <div class="match-card-top">
            <div><div class="match-card-title">${esc(g.role_name || g.role_key || tFmt("csp_role_hash", { id: g.role_id }, "Role #{id}"))}</div><div class="match-card-sub">${tSafe("csp_skill_coverage", "Skill coverage")}</div></div>
            ${scoreBarHtml(g.coverage_score)}
          </div>
          <div class="match-card-meta-row" style="display:flex;flex-wrap:wrap;gap:8px">${missingHtml || `<span class="pill">${tSafe("csp_no_missing_skills", "No missing skills")}</span>`}</div>
          ${g.ai_summary ? `<div class="match-card-reason">${esc(g.ai_summary)}</div>` : ""}
        </div>
      `;
    }).join("")}</div>`;
  }

  function renderQpeCv(qpe, cv) {
    const body = document.getElementById("qpeCvBody");
    const rows = [];

    if (qpe) {
      rows.push(`<div class="kv-row"><span class="k">${tSafe("csp_qpe_score", "QPE Score")}</span><span class="v">${esc(qpe.qpe_score ?? "—")}/100</span></div>`);
      if (qpe.confidence_score !== null && qpe.confidence_score !== undefined) {
        rows.push(`<div class="kv-row"><span class="k">${tSafe("csp_confidence", "Confidence")}</span><span class="v">${esc(qpe.confidence_score)}</span></div>`);
      }
      if (qpe.potential_label) {
        rows.push(`<div class="kv-row"><span class="k">${tSafe("csp_potential_label", "Potential label")}</span><span class="v">${esc(qpe.potential_label)}</span></div>`);
      }
    } else {
      rows.push(`<div class="kv-row"><span class="k">${tSafe("csp_qpe_score", "QPE Score")}</span><span class="v">${tSafe("csp_not_available", "Not available")}</span></div>`);
    }

    if (cv) {
      if (cv.role_key) rows.push(`<div class="kv-row"><span class="k">${tSafe("csp_job_sim_role", "Job simulation role")}</span><span class="v">${esc(cv.role_key)}</span></div>`);
      if (cv.final_score !== null && cv.final_score !== undefined) rows.push(`<div class="kv-row"><span class="k">${tSafe("csp_job_sim_score", "Job simulation score")}</span><span class="v">${esc(cv.final_score)}</span></div>`);
      if (cv.cv_file_url) rows.push(`<div class="kv-row"><span class="k">${tSafe("csp_cv_label", "CV")}</span><span class="v"><a href="${esc(cv.cv_file_url)}" target="_blank" rel="noopener">${tSafe("csp_view_cv", "View CV →")}</a></span></div>`);
      if (cv.github_url) rows.push(`<div class="kv-row"><span class="k">${tSafe("csp_github_job_sim", "GitHub (job sim)")}</span><span class="v"><a href="${esc(cv.github_url)}" target="_blank" rel="noopener">${esc(stripProtocol(cv.github_url))}</a></span></div>`);
    } else {
      rows.push(`<div class="kv-row"><span class="k">${tSafe("csp_cv_label", "CV")}</span><span class="v">${tSafe("csp_not_available", "Not available")}</span></div>`);
    }

    body.innerHTML = rows.join("");
  }

  function renderSkills(skills) {
    const list = Array.isArray(skills) ? skills : [];
    const panel = document.getElementById("skillsPanel");
    const empty = document.getElementById("skillsEmpty");
    const verifiedRow = document.getElementById("verifiedSkillsRow");
    const verifiedCount = document.getElementById("verifiedSkillsCount");
    const learningRow = document.getElementById("learningSkillsRow");
    const learningCount = document.getElementById("learningSkillsCount");

    if (!list.length) { panel.style.display = "none"; empty.style.display = ""; return; }
    panel.style.display = ""; empty.style.display = "none";

    const verified = list.filter((s) => s.is_verified);
    const learning = list.filter((s) => !s.is_verified);
    verifiedRow.innerHTML = verified.map((s) => buildSkillChip(s, true)).join("");
    verifiedCount.textContent = String(verified.length);
    learningRow.innerHTML = learning.map((s) => buildSkillChip(s, false)).join("");
    learningCount.textContent = String(learning.length);
  }

  function renderProjects(projects) {
    const list = Array.isArray(projects) ? projects : [];
    const grid = document.getElementById("allProjectsGrid");
    const empty = document.getElementById("allProjectsEmpty");
    if (!list.length) { empty.style.display = ""; return; }
    empty.style.display = "none";
    list.forEach((p) => grid.insertAdjacentHTML("beforeend", buildProjectCard(p, false)));
  }

  function renderCertificates(certificates) {
    const list = Array.isArray(certificates) ? certificates : [];
    const grid = document.getElementById("certificatesGrid");
    const empty = document.getElementById("certificatesEmpty");
    if (!list.length) { grid.style.display = "none"; empty.style.display = ""; return; }
    grid.style.display = ""; empty.style.display = "none";
    grid.innerHTML = list.map(buildCertificateCard).join("");
  }

  const studentId = document.body.getAttribute("data-student-id");
  if (!studentId || Number(studentId) <= 0) {
    showUnavailable(tSafe("csp_no_student_title", "No student specified"), tSafe("csp_no_student_text", "This link is missing a student."));
    return;
  }

  let LAST_LOAD_DATA = null;
  function loadProfile() {
    return fetch("/utbn-backend/api/company_student_profile_get.php?student_id=" + encodeURIComponent(studentId), { credentials: "include" })
    .then((res) => res.json())
    .then((data) => {
      if (!data.ok) {
        if (data.error === "NOT_MATCHED") {
          showUnavailable(tSafe("csp_not_matched_title", "Not a matched student"), tSafe("csp_not_matched_text", "Your company hasn't been matched with this student yet."));
        } else if (data.error === "STUDENT_NOT_FOUND") {
          showUnavailable(tSafe("csp_student_not_found_title", "Student not found"), tSafe("csp_student_not_found_text", "This student may no longer exist."));
        } else {
          showUnavailable(tSafe("csp_load_error_title", "This profile isn't available"), tSafe("csp_load_error_text", "Something went wrong loading this page."));
        }
        return;
      }

      LAST_LOAD_DATA = data;
      renderProfile(data.profile);
      renderStats(data.stats);
      renderMatch(data.company_match);
      renderRecruitment(data.recruitment_status, data.recruitment_history);
      renderPathProgress(data.learning_path, data.progress);
      renderAiSummary(data.student_ai_analysis);
      renderCareerRecommendations(data.career_recommendations);
      renderSkillGaps(data.skill_gaps);
      renderQpeCv(data.qpe, data.cv);
      renderSkills(data.skills);
      renderProjects(data.projects);
      renderCertificates(data.certificates);

      document.getElementById("profileContent").style.display = "";
    })
    .catch(() => {
      showUnavailable(tSafe("csp_load_error_title", "This profile isn't available"), tSafe("csp_conn_error_text", "Please check your connection and try again."));
    });
  }

  loadProfile();

  // Re-render only the panels built from static UI strings on a language
  // switch — renderProjects()/renderCertificates() append/replace real
  // student data (not translatable UI text) and must not be re-run here,
  // since renderProjects() appends and would duplicate cards.
  document.addEventListener("languageChanged", () => {
    if (!LAST_LOAD_DATA) return;
    const data = LAST_LOAD_DATA;
    if (LAST_PROFILE) renderProfile(LAST_PROFILE);
    renderMatch(data.company_match);
    renderRecruitment(data.recruitment_status, data.recruitment_history);
    renderPathProgress(data.learning_path, data.progress);
    renderAiSummary(data.student_ai_analysis);
    renderCareerRecommendations(data.career_recommendations);
    renderSkillGaps(data.skill_gaps);
    renderQpeCv(data.qpe, data.cv);
  });

  // Re-fetches the same endpoint and re-renders only the Recruitment panel —
  // deliberately not a full page reload, since renderProjects()/
  // renderCertificates() append cards rather than replace them and would
  // duplicate on a second call.
  function refreshRecruitmentOnly() {
    return fetch("/utbn-backend/api/company_student_profile_get.php?student_id=" + encodeURIComponent(studentId), { credentials: "include" })
      .then((res) => res.json())
      .then((data) => {
        if (data.ok) {
          if (LAST_LOAD_DATA) {
            LAST_LOAD_DATA.recruitment_status = data.recruitment_status;
            LAST_LOAD_DATA.recruitment_history = data.recruitment_history;
          }
          renderRecruitment(data.recruitment_status, data.recruitment_history);
        }
      });
  }

  document.getElementById("recruitmentBody").addEventListener("change", async (e) => {
    const select = e.target.closest(".recruitment-select");
    if (!select) return;

    const status = select.value;
    if (!status) return;

    select.disabled = true;
    try {
      // Security hardening (QOYN Security Audit - Finding M2): send the
      // session's CSRF token, same existing pattern used elsewhere (e.g.
      // assets/js/settings.js's csrfHeaders()).
      const r = await fetch("/utbn-backend/api/company_recruitment_status_set.php", {
        method: "POST",
        credentials: "include",
        headers: {
          "Content-Type": "application/x-www-form-urlencoded",
          "X-CSRF-Token": localStorage.getItem("csrf_token") || ""
        },
        body: `student_id=${encodeURIComponent(studentId)}&status=${encodeURIComponent(status)}`
      });
      const data = await r.json();
      if (!data.ok) {
        select.disabled = false;
        return;
      }
      await refreshRecruitmentOnly();
    } catch (err) {
      select.disabled = false;
    }
  });
});
