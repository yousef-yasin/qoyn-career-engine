<?php
require_once __DIR__ . "/../utbn-backend/api/session_bootstrap.php";

if (
  !isset($_SESSION["user_id"]) ||
  !isset($_SESSION["role"]) ||
  $_SESSION["role"] !== "student"
) {
  header("Location: login.html");
  exit;
}
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title data-i18n="student_opportunities_title_tag">Opportunities | QOYN</title>
  <script src="assets/js/i18n.js"></script>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

  <style>
    /* ===== Same tokens/shell as student_ai_results.php — this page is a
       continuation of that dashboard, not a separate visual system. ===== */
    :root{
      --navy:#0A2E5D; --navyHover:#144270; --navySoft:#1A4B86; --yellow:#FFC24A; --yellowSoft:#ffd978;
      --bg:#F6F7F9; --card:#ffffff; --text:#0f172a; --textSoft:#334155; --muted:#64748b;
      --stroke:rgba(10,46,93,.10); --stroke2:rgba(10,46,93,.08);
      --shadow:0 18px 45px rgba(15,23,42,.08); --shadow-soft:0 10px 24px rgba(15,23,42,.06);
      --radius:18px; --radius-lg:26px; --container:1360px;
      --green:#1f9d55; --amber:#c98a12; --grey:#8a93a6; --red:#c0392b;
    }
    *{box-sizing:border-box}
    body{
      margin:0; font-family:"Poppins", system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
      color:var(--text);
      background:
        radial-gradient(circle at 15% 20%, rgba(255,194,74,.10), transparent 25%),
        radial-gradient(circle at 85% 25%, rgba(10,46,93,.06), transparent 28%),
        linear-gradient(180deg, #ffffff 0%, #f9fbff 100%);
    }
    h1,h2,h3{ font-family:"Montserrat", sans-serif; font-weight:800; color:var(--navy); }

    .qoyn-layout{ min-height:100vh; display:flex; width:100%; background:var(--bg); gap:8px; }
    .qoyn-sidebar{
      width:150px; min-width:150px; color:var(--navy); padding:22px 12px 24px;
      display:flex; flex-direction:column; align-items:center; gap:18px;
      border-right:1px solid rgba(10,46,93,.10); position:relative; background:var(--bg);
    }
    .qoyn-main{ width:calc(100% - 150px); background:transparent; }
    .container{ max-width:var(--container); margin:0 auto; padding:0 28px 76px; }

    .sidebar-brand{ padding:6px 0 4px; }
    .sidebar-logo-text{ font-family:"Montserrat",sans-serif; font-weight:900; font-size:20px; color:var(--navy); text-decoration:none; letter-spacing:-.5px; }
    .sidebar-nav{ display:flex; flex-direction:column; gap:6px; width:100%; }
    .sidebar-link{
      width:100%; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:10px;
      text-decoration:none; color:rgba(10,46,93,.58); padding:14px 8px; border-radius:20px;
      transition:background .18s ease, transform .18s ease, color .18s ease;
      font-weight:600; text-align:center; background:transparent; border:0; font:inherit; cursor:pointer;
    }
    .sidebar-link:hover{ background:rgba(10,46,93,.05); color:var(--navy); transform:translateY(-1px); }
    .sidebar-link.active{ color:var(--navy); background:rgba(10,46,93,.08); }
    .sidebar-icon{ width:26px; height:26px; display:flex; align-items:center; justify-content:center; line-height:0; }
    .sidebar-icon svg{ width:24px; height:24px; display:block; stroke:currentColor; }
    .sidebar-text{ display:block; font-size:13px; line-height:1.5; max-width:105px; text-align:center; word-break:break-word; font-weight:600; }
    .sidebar-learn-card{
      margin-top:auto; background:#fff; border:1px solid var(--stroke); border-radius:var(--radius);
      box-shadow:var(--shadow-soft); padding:14px 12px; text-align:center; font-size:12px;
    }
    .sidebar-learn-icon{ font-size:20px; margin-bottom:6px; }
    .sidebar-learn-card b{ display:block; color:var(--navy); font-size:12.5px; margin-bottom:4px; }
    .sidebar-learn-card p{ color:var(--muted); margin:0 0 8px; }
    .sidebar-learn-card a{ color:var(--navy); font-weight:700; text-decoration:none; font-size:12px; }

    @media(max-width:900px){
      .qoyn-sidebar{ display:none; }
      .qoyn-main{ width:100%; }
    }

    /* ===== Page header ===== */
    .results-hero{ padding-top:26px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:flex-start; gap:16px; flex-wrap:wrap; }
    .results-hero .step{ color:var(--muted); font-weight:700; font-size:12.5px; letter-spacing:.05em; text-transform:uppercase; }
    .results-hero h1{ margin:4px 0 6px; font-size:28px; }
    .results-hero p{ margin:0; color:var(--muted); max-width:640px; font-size:14px; }
    .edit-profile-btn{
      display:inline-flex; align-items:center; gap:6px; background:#fff; color:var(--navy);
      border:1px solid var(--stroke); border-radius:999px; padding:11px 20px; font-weight:700;
      font-size:13.5px; text-decoration:none; box-shadow:var(--shadow-soft); white-space:nowrap; flex-shrink:0;
      transition:transform .15s ease, box-shadow .15s ease;
    }
    .edit-profile-btn:hover{ transform:translateY(-2px); box-shadow:var(--shadow); }

    .rcard{
      background:var(--card); border:1px solid var(--stroke); border-radius:var(--radius-lg);
      box-shadow:var(--shadow-soft); padding:22px 24px;
    }
    .rcard-title{ font-size:16px; margin:0 0 4px; }
    .rcard-sub{ color:var(--muted); font-size:13px; margin:0 0 14px; }

    .fit-badge{ display:inline-block; padding:5px 13px; border-radius:999px; font-size:11.5px; font-weight:800; text-transform:uppercase; letter-spacing:.04em; }
    .fit-High{ background:#e6f7ec; color:var(--green); }
    .fit-Moderate{ background:#fdf3dc; color:var(--amber); }
    .fit-Exploratory{ background:#f0f1f5; color:var(--grey); }

    .skill-chip{ display:inline-block; background:#f0f3ff; color:var(--navy); padding:5px 12px; border-radius:999px; font-size:12px; font-weight:700; margin:0 6px 6px 0; }
    .muted{ color:var(--muted); font-size:13px; }

    .empty-state{ text-align:center; padding:70px 20px; }
    .empty-state a{ display:inline-block; margin-top:14px; background:var(--navy); color:#fff; text-decoration:none; padding:12px 24px; border-radius:14px; font-weight:700; }

    /* ===== Opportunity cards ===== */
    .opp-list{ display:flex; flex-direction:column; gap:18px; }
    .opp-card{ position:relative; }
    .opp-card.selected{ border-color:var(--green); box-shadow:0 0 0 2px rgba(31,157,85,.15), var(--shadow-soft); }
    .opp-head{ display:flex; justify-content:space-between; align-items:flex-start; gap:16px; flex-wrap:wrap; margin-bottom:10px; }
    .opp-company{ color:var(--muted); font-weight:700; font-size:12.5px; text-transform:uppercase; letter-spacing:.04em; margin-bottom:4px; }
    .opp-title{ font-size:19px; margin:0; color:var(--navy); }
    .opp-match{ text-align:right; flex-shrink:0; }
    .opp-match-pct{ font-size:30px; font-weight:800; color:var(--navy); font-family:"Montserrat",sans-serif; line-height:1; }
    .opp-match-label{ font-size:11px; color:var(--muted); font-weight:700; text-transform:uppercase; letter-spacing:.04em; }
    .opp-rank{ font-size:12px; color:var(--muted); margin-top:4px; }

    .opp-desc{ font-size:13.5px; color:var(--textSoft); margin:0 0 14px; line-height:1.6; }
    .opp-section{ margin-top:14px; }
    .opp-section h4{ font-family:"Montserrat",sans-serif; font-weight:700; font-size:12.5px; color:var(--navy); text-transform:uppercase; letter-spacing:.03em; margin:0 0 8px; }
    .opp-section p{ font-size:13px; color:var(--textSoft); margin:0; line-height:1.6; }

    .why-box{ margin-top:14px; padding:12px 14px; background:#f6f8ff; border-radius:12px; font-size:12.5px; color:var(--navy); }
    .why-box ul{ list-style:none; margin:6px 0 0; padding:0; }
    .why-box li{ padding:3px 0 3px 18px; position:relative; }
    .why-box li:before{ content:"•"; position:absolute; left:0; color:var(--navySoft); }

    .opp-actions{ margin-top:18px; display:flex; align-items:center; gap:12px; }
    .select-btn{
      display:inline-flex; align-items:center; gap:8px; background:var(--navy); color:#fff; border:0;
      border-radius:999px; padding:11px 22px; font-weight:700; font-size:13.5px; cursor:pointer;
      transition:transform .15s ease, box-shadow .15s ease; font-family:"Poppins",sans-serif;
    }
    .select-btn:hover{ transform:translateY(-2px); box-shadow:var(--shadow); }
    .select-btn:disabled{ opacity:.6; cursor:default; transform:none; box-shadow:none; }
    .selected-badge{ display:inline-flex; align-items:center; gap:6px; color:var(--green); font-weight:800; font-size:13.5px; }
    .select-msg{ font-size:12.5px; color:var(--red); }

    .lang-dropdown{position:relative;display:inline-flex;align-items:center;justify-content:center}
    .lang-switch{position:relative;width:86px;height:46px;border-radius:999px;background:linear-gradient(180deg,#f4f6fa 0%,#e9edf3 100%);border:1px solid rgba(8,42,94,.10);box-shadow:inset 0 2px 4px rgba(255,255,255,.75),0 8px 18px rgba(15,23,42,.06);display:flex;align-items:center;justify-content:space-between;padding:5px;overflow:hidden;direction:ltr;flex-shrink:0}
    .lang-switch-thumb{position:absolute;top:5px;left:5px;width:36px;height:36px;border-radius:50%;background:var(--navy);box-shadow:0 8px 18px rgba(8,42,94,.28),inset 0 1px 0 rgba(255,255,255,.20);transition:left .28s ease;z-index:1}
    .lang-switch.is-ar .lang-switch-thumb{left:45px}
    .lang-option{position:relative;z-index:2;width:36px;height:36px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-family:"Montserrat",sans-serif;font-size:14px;font-weight:800;letter-spacing:.2px;color:rgba(8,42,94,.42);transition:color .22s ease,transform .18s ease}
    .lang-option:hover{transform:scale(1.04)}
    .lang-option.active{color:#fff}
    /* Sidebar + content grid were built LTR-only (matches the shared
       convention across student_ai_results.php/career_fit/path_progress) --
       keep the exact layout in both languages. */
    .qoyn-layout{direction:ltr}
  </style>
</head>
<body>
  <div class="qoyn-layout">

    <!-- LEFT: Sidebar — identical shell to student_ai_results.php, "Opportunities" marked active -->
    <aside class="qoyn-sidebar" dir="ltr">
      <div class="sidebar-brand">
        <a class="sidebar-logo-text" href="index.php">QOYN</a>
      </div>

      <nav class="sidebar-nav">
        <a class="sidebar-link" href="student-dashboard.php#home">
          <span class="sidebar-icon">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <path d="M3 10.5L12 3l9 7.5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
              <path d="M5 10v10a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V10" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </span>
          <span class="sidebar-text" data-i18n="nav_home">Home</span>
        </a>

        <a class="sidebar-link" href="student_ai_results.php">
          <span class="sidebar-icon">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <path d="M4 19V5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
              <path d="M4 19h16" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
              <path d="M7 15l3.2-3.4 2.6 2.4L18 8.5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </span>
          <span class="sidebar-text" data-i18n="sidebar_ai_results">AI Results</span>
        </a>

        <a class="sidebar-link active" href="student_opportunities.php">
          <span class="sidebar-icon">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <rect x="3" y="7" width="18" height="13" rx="2" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"/>
              <path d="M8 7V5.5A1.5 1.5 0 0 1 9.5 4h5A1.5 1.5 0 0 1 16 5.5V7" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
              <path d="M3 12h18" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
            </svg>
          </span>
          <span class="sidebar-text" data-i18n="sidebar_opportunities">Opportunities</span>
        </a>

        <a class="sidebar-link" href="student_path_progress.php">
          <span class="sidebar-icon">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.9"/>
              <path d="M12 7v5l3.5 2" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </span>
          <span class="sidebar-text" data-i18n="sidebar_my_path">My Path</span>
        </a>

        <a class="sidebar-link" href="student_career_fit.php">
          <span class="sidebar-icon">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <path d="M12 21s-7-4.6-9.5-9.1C1 8.6 2.4 5 6 5c2 0 3.3 1.1 4 2.1C10.7 6.1 12 5 14 5c3.6 0 5 3.6 3.5 6.9C19 16.4 12 21 12 21z" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"/>
            </svg>
          </span>
          <span class="sidebar-text" data-i18n="sidebar_career_fit">Career Fit</span>
        </a>

        <a class="sidebar-link" href="#" id="logoutBtn">
          <span class="sidebar-icon">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <path d="M15 17l5-5-5-5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
              <path d="M20 12H9" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
              <path d="M11 20H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </span>
          <span class="sidebar-text" data-i18n="nav_logout">Logout</span>
        </a>
      </nav>
      <div class="sidebar-learn-card"><div class="sidebar-learn-icon">🤝</div><b data-i18n="sidebar_learn_card_title" data-i18n-html="true">Real companies,<br>real projects</b><p data-i18n="sidebar_learn_card_desc">Every match here is a real opportunity from a real QOYN company partner.</p></div>
    </aside>

    <!-- RIGHT: Main -->
    <main class="qoyn-main">
      <div class="container">

        <div class="results-hero">
          <div>
            <div class="step" id="pathBadge" data-i18n="student_opportunities_path_badge_default">Your Career Path</div>
            <h1 data-i18n="student_opportunities_title">Opportunities</h1>
            <p data-i18n="student_opportunities_desc">Real company opportunities under your selected QOYN career path, ranked by a deterministic match — never an invented score.</p>
          </div>
          <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap">
            <div class="lang-dropdown" id="langDropdown">
              <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
                <span class="lang-switch-thumb" id="langSwitchThumb"></span>
                <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
                <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
              </div>
            </div>
            <a href="index.php#buildAiProfile" class="edit-profile-btn" data-i18n="student_opportunities_change_path">← Change My Path</a>
          </div>
        </div>

        <div id="content">
          <div class="muted" data-i18n="student_opportunities_loading">Loading opportunities...</div>
        </div>

      </div>
    </main>
  </div>

<script>
const API = "/utbn-backend/api";
function tSafe(key, fallback){ return (typeof t === "function") ? t(key) : (fallback ?? key); }
function tFmt(key, vars, fallback){
  let s = tSafe(key, fallback);
  Object.keys(vars || {}).forEach(k => { s = s.replace(new RegExp("\\{" + k + "\\}", "g"), vars[k]); });
  return s;
}
// fit_label is a fixed 3-value backend enum (High/Moderate/Exploratory --
// see qoyne_fit_label_from_position()), never free-form student/company
// text, so it's safe to translate by exact match.
function translateFitLabel(label){ return tSafe("fit_label_" + label, label); }
function esc(s){ return String(s ?? "").replace(/[&<>"']/g, m => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#039;"}[m])); }
async function fetchJSON(url, opts){ const r = await fetch(url, Object.assign({ credentials:"include" }, opts||{})); return r.json(); }
async function postJSON(url, body){
  // Security hardening (QOYN Security Audit - Finding M2): send the
  // session's CSRF token on every write through this helper, same
  // existing pattern used elsewhere (e.g. assets/js/settings.js's
  // csrfHeaders()).
  const r = await fetch(url, {
    method: "POST", credentials: "include",
    headers: {
      "Content-Type": "application/json",
      "X-CSRF-Token": localStorage.getItem("csrf_token") || ""
    },
    body: JSON.stringify(body || {})
  });
  return r.json();
}

function emptyState(title, message, ctaHref, ctaText){
  return `
    <div class="rcard empty-state">
      <h2>${esc(title)}</h2>
      <p class="muted">${esc(message)}</p>
      ${ctaHref ? `<a href="${esc(ctaHref)}">${esc(ctaText)} →</a>` : ""}
    </div>
  `;
}

function renderRequiredSkills(skills){
  if (!skills || !skills.length) return `<span class="muted">${esc(tSafe("student_opportunities_no_required_skills"))}</span>`;
  return skills.map(s => `<span class="skill-chip">${esc(s.skill_name)}</span>`).join("");
}

function renderCard(o, requiredSkillsHtml){
  const pct = Math.round(o.coverage_score);
  const selected = !!o.is_selected;
  return `
    <div class="rcard opp-card${selected ? " selected" : ""}" data-opportunity-id="${o.opportunity_id}">
      <div class="opp-head">
        <div>
          <div class="opp-company">${esc(o.company_name)}</div>
          <h3 class="opp-title">${esc(o.title)}</h3>
          <span class="fit-badge fit-${esc(o.fit_label)}">${esc(translateFitLabel(o.fit_label))} ${esc(tSafe("fit_suffix"))}</span>
        </div>
        <div class="opp-match">
          <div class="opp-match-pct">${pct}%</div>
          <div class="opp-match-label">${esc(tSafe("student_opportunities_match_label"))}</div>
          <div class="opp-rank">${esc(tFmt("student_opportunities_ranked", { rank: o.rank_position, total: o.total_candidates }))}</div>
        </div>
      </div>

      <p class="opp-desc">${esc(o.description || tSafe("student_opportunities_no_desc"))}</p>

      <div class="opp-section">
        <h4>${esc(tSafe("student_opportunities_required_skills"))}</h4>
        <div>${requiredSkillsHtml}</div>
      </div>

      ${o.deliverables ? `
        <div class="opp-section">
          <h4>${esc(tSafe("student_opportunities_deliverables"))}</h4>
          <p>${esc(o.deliverables)}</p>
        </div>` : ""}

      ${o.constraints_text ? `
        <div class="opp-section">
          <h4>${esc(tSafe("student_opportunities_constraints"))}</h4>
          <p>${esc(o.constraints_text)}</p>
        </div>` : ""}

      <div class="why-box">
        <strong>${esc(tFmt("student_opportunities_why_match", { v: o.algorithm_version_display || "" }))}</strong>
        <ul>
          <li>${esc(o.reason)}</li>
          <li>${esc(tFmt("student_opportunities_skill_coverage_line", { pct }))}</li>
          <li>${esc(tFmt("student_opportunities_evidence_line", { n: o.evidence_skill_mentions }))}</li>
        </ul>
      </div>

      <div class="opp-actions">
        ${selected
          ? `<span class="selected-badge">${esc(tSafe("student_opportunities_selected_badge"))}</span>`
          : `<button type="button" class="select-btn" data-select="${o.opportunity_id}">${esc(tSafe("student_opportunities_select_btn"))}</button>`
        }
        <span class="select-msg" data-msg-for="${o.opportunity_id}"></span>
      </div>
    </div>
  `;
}

async function selectOpportunity(id, btn){
  btn.disabled = true;
  const msgEl = document.querySelector(`[data-msg-for="${id}"]`);
  if (msgEl) msgEl.textContent = "";
  const j = await postJSON(`${API}/student_opportunity_select.php`, { opportunity_id: id });
  if (j.ok) {
    await load();
  } else {
    btn.disabled = false;
    if (msgEl) msgEl.textContent = j.message || j.error || tSafe("student_opportunities_select_fail_fallback");
  }
}

let LAST_LOAD_ARGS = null;
async function load(){
  const j = await fetchJSON(`${API}/student_opportunities_get.php`);
  LAST_LOAD_ARGS = j;
  const content = document.getElementById("content");

  if (!j.ok) {
    if (j.error === "NO_SELECTED_PATH") {
      content.innerHTML = emptyState(
        tSafe("student_opportunities_empty_path_title"),
        tSafe("student_opportunities_empty_path_desc"),
        "index.php#buildAiProfile", tSafe("student_opportunities_empty_path_cta")
      );
    } else if (j.error === "NO_SKILL_GAP_ANALYSIS") {
      content.innerHTML = emptyState(
        tSafe("student_opportunities_empty_profile_title"),
        tSafe("student_opportunities_empty_profile_desc"),
        "index.php#buildAiProfile", tSafe("student_opportunities_empty_profile_cta")
      );
    } else {
      content.innerHTML = emptyState(tSafe("student_opportunities_error_generic_title"), j.message || j.error || tSafe("student_opportunities_error_generic_fallback"), null, null);
    }
    return;
  }

  document.getElementById("pathBadge").textContent = j.path_title ? tFmt("student_opportunities_your_path_prefix", {}) + j.path_title : tSafe("student_opportunities_path_badge_default");

  if (!j.opportunities || !j.opportunities.length) {
    content.innerHTML = emptyState(
      tSafe("student_opportunities_empty_none_title"),
      tFmt("student_opportunities_empty_none_desc", { path: j.path_title || tSafe("student_opportunities_empty_none_desc_fallback_path") }),
      null, null
    );
    return;
  }

  const requiredSkillsHtml = renderRequiredSkills(j.required_skills);
  content.innerHTML = `<div class="opp-list">${j.opportunities.map(o => {
    o.algorithm_version_display = j.algorithm_version;
    return renderCard(o, requiredSkillsHtml);
  }).join("")}</div>`;

  document.querySelectorAll("[data-select]").forEach(btn => {
    btn.addEventListener("click", () => selectOpportunity(parseInt(btn.dataset.select), btn));
  });
}

load();
// Re-render the already-fetched result on every language switch, so
// dynamic content picks up the new language without an extra API call.
document.addEventListener("languageChanged", () => { if (LAST_LOAD_ARGS) load(); });

document.getElementById("logoutBtn")?.addEventListener("click", async function(e){
  e.preventDefault();
  try {
    await fetch("/utbn-backend/api/logout.php", {
      method: "POST",
      credentials: "include",
      headers: { "X-CSRF-Token": localStorage.getItem("csrf_token") || "" }
    });
  } catch (err) {}
  localStorage.removeItem("csrf_token");
  window.location.href = "login.html";
});

(function () {
  const langSwitch = document.getElementById("langSwitch");
  const enBtn = document.getElementById("langOptionEn");
  const arBtn = document.getElementById("langOptionAr");
  if (!langSwitch || !enBtn || !arBtn) return;
  function getLangSafe() {
    if (typeof getCurrentLang === "function") return getCurrentLang() || "ar";
    return localStorage.getItem("lang") || "ar";
  }
  function updateLangSwitchUI(lang) {
    const isAr = lang === "ar";
    langSwitch.classList.toggle("is-ar", isAr);
    enBtn.classList.toggle("active", !isAr);
    arBtn.classList.toggle("active", isAr);
    enBtn.setAttribute("aria-selected", !isAr ? "true" : "false");
    arBtn.setAttribute("aria-selected", isAr ? "true" : "false");
  }
  function setLangSafe(lang) {
    if (typeof setLanguage === "function") { setLanguage(lang); return; }
    localStorage.setItem("lang", lang);
    document.documentElement.lang = lang;
    document.documentElement.dir = lang === "ar" ? "rtl" : "ltr";
    document.dispatchEvent(new CustomEvent("languageChanged", { detail: { lang } }));
  }
  enBtn.addEventListener("click", function () { setLangSafe("en"); updateLangSwitchUI("en"); });
  arBtn.addEventListener("click", function () { setLangSafe("ar"); updateLangSwitchUI("ar"); });
  document.addEventListener("languageChanged", function () { updateLangSwitchUI(getLangSafe()); });
  updateLangSwitchUI(getLangSafe());
})();
</script>
</body>
</html>
