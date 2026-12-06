<?php
require_once __DIR__ . "/includes/auth.php";
if (!isset($_SESSION["user_id"])) {
  header("Location: login.html");
  exit;
}

$simulation_id = isset($_GET["simulation_id"]) ? (int)$_GET["simulation_id"] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title data-i18n="jsr_title_tag">Job Simulator Report</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <script src="assets/js/i18n.js"></script>
  <script src="assets/js/skill_names.js"></script>
  <script>document.documentElement.classList.add("i18n-pending");</script>
  <style>
  :root{
    --navy:#0A2E5D;
    --navy-2:#123c75;
    --navy-3:#1B5FAE;
    --yellow:#FFC24A;
    --yellow-2:#ffd977;
    --bg:#f6f8fb;
    --bg-soft:#eef5ff;
    --card:#ffffff;
    --text:#0f172a;
    --muted:#64748b;
    --line:#dfe8f5;
    --shadow:0 20px 50px rgba(10,46,93,.10);
    --shadow-soft:0 12px 28px rgba(15,23,42,.07);
    --radius-xl:28px;
    --radius-lg:22px;
    --radius-md:16px;
  }

  *{
    box-sizing:border-box;
  }

  html{
    scroll-behavior:smooth;
  }

  body{
    font-family:"Poppins", Arial, sans-serif;
    background:
      radial-gradient(circle at 10% 10%, rgba(255,194,74,.14), transparent 22%),
      radial-gradient(circle at 90% 12%, rgba(10,46,93,.08), transparent 24%),
      linear-gradient(180deg, #f8fbff 0%, #f3f7fc 48%, #eef3f9 100%);
    margin:0;
    padding:28px;
    color:var(--text);
    min-height:100vh;
  }

  .wrap{
    max-width:1140px;
    margin:auto;
    background:rgba(255,255,255,.92);
    backdrop-filter:blur(10px);
    -webkit-backdrop-filter:blur(10px);
    border-radius:30px;
    padding:30px;
    box-shadow:var(--shadow);
    border:1px solid rgba(255,255,255,.75);
    position:relative;
    overflow:hidden;
  }

  .wrap::before{
    content:"";
    position:absolute;
    top:-50px;
    right:-50px;
    width:180px;
    height:180px;
    border-radius:50%;
    background:radial-gradient(circle, rgba(255,194,74,.18), transparent 68%);
    pointer-events:none;
  }

  .wrap::after{
    content:"";
    position:absolute;
    bottom:-60px;
    left:-40px;
    width:180px;
    height:180px;
    border-radius:50%;
    background:radial-gradient(circle, rgba(10,46,93,.08), transparent 68%);
    pointer-events:none;
  }

  h1{
    margin:0 0 20px;
    color:var(--navy);
    font-family:"Montserrat", Arial, sans-serif;
    font-size:clamp(28px, 4vw, 40px);
    font-weight:900;
    letter-spacing:-.6px;
    line-height:1.08;
    position:relative;
    z-index:2;
  }

  .top-box{
    background:linear-gradient(135deg, rgba(238,245,255,.95) 0%, rgba(248,251,255,.96) 100%);
    border:1px solid rgba(10,46,93,.08);
    border-radius:22px;
    padding:22px;
    margin-bottom:22px;
    box-shadow:var(--shadow-soft);
    position:relative;
    overflow:hidden;
  }

  .top-box::before{
    content:"";
    position:absolute;
    right:-22px;
    top:-22px;
    width:110px;
    height:110px;
    border-radius:24px;
    background:rgba(255,194,74,.14);
    transform:rotate(20deg);
    pointer-events:none;
  }

  .grid{
    display:grid;
    grid-template-columns:repeat(2, minmax(0,1fr));
    gap:18px;
    position:relative;
    z-index:2;
  }

  .card{
    background:linear-gradient(180deg, #ffffff 0%, #fbfdff 100%);
    border-radius:18px;
    padding:20px;
    border:1px solid var(--line);
    box-shadow:0 8px 20px rgba(15,23,42,.05);
    transition:transform .18s ease, box-shadow .18s ease, border-color .18s ease;
  }

  .card:hover{
    transform:translateY(-3px);
    box-shadow:0 16px 30px rgba(15,23,42,.08);
    border-color:rgba(10,46,93,.14);
  }

  .card h3{
    margin:0 0 14px;
    color:var(--navy);
    font-family:"Montserrat", Arial, sans-serif;
    font-size:18px;
    font-weight:800;
    letter-spacing:-.2px;
  }

  ul{
    margin:8px 0 0 20px;
    padding:0;
  }

  li{
    margin-bottom:8px;
    line-height:1.8;
    color:#1e293b;
  }

  li:last-child{
    margin-bottom:0;
  }

  .muted{
    color:var(--muted);
    font-size:14px;
    line-height:1.8;
    margin:6px 0 0;
  }

  .score{
    font-size:40px;
    font-weight:900;
    font-family:"Montserrat", Arial, sans-serif;
    color:var(--navy);
    margin-bottom:10px;
    line-height:1;
    letter-spacing:-.8px;
  }

  .verdict{
    display:inline-flex;
    align-items:center;
    gap:8px;
    min-height:42px;
    padding:10px 16px;
    border-radius:999px;
    font-size:18px;
    font-weight:800;
    color:#111;
    background:rgba(255,255,255,.72);
    border:1px solid rgba(10,46,93,.08);
    box-shadow:0 8px 18px rgba(15,23,42,.04);
    margin-bottom:10px;
  }

  .back{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:8px;
    margin-top:22px;
    text-decoration:none;
    background:linear-gradient(135deg, var(--navy) 0%, var(--navy-3) 100%);
    color:#fff;
    padding:13px 20px;
    border-radius:14px;
    font-weight:800;
    font-size:14px;
    box-shadow:0 16px 34px rgba(10,46,93,.18);
    transition:transform .18s ease, box-shadow .18s ease, filter .18s ease;
    position:relative;
    z-index:2;
  }

  .back:hover{
    transform:translateY(-2px);
    box-shadow:0 22px 40px rgba(10,46,93,.22);
    filter:brightness(1.03);
  }

  #report{
    position:relative;
    z-index:2;
  }

  #report > p{
    margin:0;
    padding:20px;
    border-radius:16px;
    background:#fff;
    border:1px dashed rgba(10,46,93,.16);
    color:var(--muted);
    line-height:1.8;
  }

  @media (max-width: 860px){
    body{
      padding:18px;
    }

    .wrap{
      padding:22px;
      border-radius:24px;
    }

    .grid{
      grid-template-columns:1fr;
    }

    .score{
      font-size:34px;
    }
  }

  @media (max-width: 560px){
    body{
      padding:14px;
    }

    .wrap{
      padding:18px;
      border-radius:20px;
    }

    h1{
      font-size:30px;
    }

    .top-box{
      padding:18px;
      border-radius:18px;
    }

    .card{
      padding:16px;
      border-radius:16px;
    }

    .verdict{
      width:100%;
      justify-content:center;
      text-align:center;
    }

    .back{
      width:100%;
    }
  }

  .lang-switch{position:relative;width:76px;height:40px;border-radius:999px;background:#fff;border:1px solid #dfe3ea;box-shadow:0 4px 12px rgba(0,0,0,.08);display:flex;align-items:center;justify-content:space-between;padding:4px;overflow:hidden;direction:ltr;margin-bottom:16px}
  .lang-switch-thumb{position:absolute;top:4px;left:4px;width:32px;height:32px;border-radius:50%;background:var(--navy);transition:left .28s ease;z-index:1}
  .lang-switch.is-ar .lang-switch-thumb{left:40px}
  .lang-option{position:relative;z-index:2;width:32px;height:32px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-weight:800;font-size:12px;color:#6b7280;transition:color .2s ease}
  .lang-option.active{color:#fff}
  /* Hidden until the locale file is loaded (see i18nReady below). */
  html.i18n-pending .wrap{visibility:hidden}
</style>
</head>
<body>
  <div class="wrap">
    <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
      <span class="lang-switch-thumb" id="langSwitchThumb"></span>
      <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
      <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
    </div>
    <h1 data-i18n="jsr_heading">AI Job Readiness Report</h1>
    <div id="report">Loading report...</div>
    <a href="job_simulator.php" class="back" data-i18n="jsr_back_to_simulator">Back to Simulator</a>
  </div>

  <script>
    const simulationId = <?php echo (int)$simulation_id; ?>;

    function esc(s){ return String(s ?? "").replace(/[&<>"']/g, c => ({ "&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","'":"&#39;" }[c])); }
    // Display-only: consistent skill names (assets/js/skill_names.js) and
    // translated readiness verdicts (readiness_verdict_<slug>).
    function skillLabels(list){ return (typeof window.qoyneSkillLabels === "function") ? window.qoyneSkillLabels(list) : (list || []); }
    function verdictLabel(v){
      const raw = String(v ?? "").trim();
      if (!raw) return tSafe("jsr_verdict_unknown", "Unknown");
      const key = "readiness_verdict_" + raw.toLowerCase().replace(/[^a-z0-9]+/g, "_").replace(/^_|_$/g, "");
      const out = tSafe(key, raw);
      return (out && out !== key) ? out : raw;
    }
    function tSafe(key, fallback){
      const v = (typeof t === "function") ? t(key) : key;
      return (v && v !== key) ? v : (fallback ?? key);
    }
    function tFmt(key, vars, fallback){
      let s = tSafe(key, fallback);
      Object.keys(vars || {}).forEach(k => { s = s.replace(new RegExp("\\{" + k + "\\}", "g"), vars[k]); });
      return s;
    }

    // The report is built with t(), so it must wait for the locale file:
    // i18n.js loads it on DOMContentLoaded, and the report fetch used to win
    // that race about half the time, leaving raw keys such as "jsr_verdict".
    // Capped so a hung locale request cannot keep the page hidden: after the
    // cap the report renders with its English fallbacks, and is rebuilt once
    // the locale file does arrive.
    const I18N_WAIT_MS = 5000;
    const i18nReady = new Promise(resolve => {
      let timedOut = false;
      const timer = setTimeout(() => { timedOut = true; resolve(); }, I18N_WAIT_MS);
      (window.qoyneI18nReady || Promise.resolve()).then(() => {
        clearTimeout(timer);
        if (timedOut) loadReport();
        resolve();
      });
    }).finally(() => document.documentElement.classList.remove("i18n-pending"));
    // A language switch reloads the report; only the newest load may render.
    let reportLoadSeq = 0;

    async function loadReport() {
      const seq = ++reportLoadSeq;
      await i18nReady;
      if (seq !== reportLoadSeq) return;
      const box = document.getElementById("report");
      box.textContent = tSafe("jsr_loading", "Loading report...");

      if (!simulationId || simulationId <= 0) {
        box.innerHTML = `<p>${tSafe("jsr_invalid_sim", "Invalid simulation id.")}</p>`;
        return;
      }

      try {
        const res = await fetch("/utbn-backend/api/job_simulator_get_report.php?simulation_id=" + simulationId, {
          credentials: "include"
        });

        const data = await res.json();
        if (seq !== reportLoadSeq) return;

        if (!data.ok) {
          box.innerHTML = `<p>${tFmt("jsr_load_failed", { error: esc(data.error || tSafe("jsr_unknown_error", "unknown error")) }, "Failed to load report: {error}")}</p>`;
          return;
        }

        const sim = data.simulation || {};
        const cv = data.cv_analysis || {};
        const project = data.project_analysis || {};
        const scores = data.scores || {};
        const roadmap = data.roadmap || {};

        const skills = cv.skills || [];
        const cvStrengths = cv.strengths || [];
        const cvWeaknesses = cv.weaknesses || [];
        const projectStrengths = project.strengths || [];
        const projectWeaknesses = project.weaknesses || [];
        const missingSkills = roadmap.missing_skills || [];
        const actions = roadmap.recommended_actions || [];

        box.innerHTML = `
          <div class="top-box">
            <div class="score">${tFmt("jsr_final_score", { score: esc(scores.final_score ?? sim.final_score ?? 0) }, "Final Score: {score}")}</div>
            <div class="verdict">${tFmt("jsr_verdict", { verdict: esc(verdictLabel(sim.verdict)) }, "Verdict: {verdict}")}</div>
            <p class="muted">${tFmt("jsr_role_label", { role: esc(sim.role_key || "-") }, "Role: {role}")}</p>
            <p class="muted">${tFmt("jsr_status_label", { status: esc(sim.status || "-") }, "Status: {status}")}</p>
          </div>

          <div class="grid">
            <div class="card">
              <h3>${tSafe("jsr_scores_breakdown", "Scores Breakdown")}</h3>
              <p><strong>${tSafe("jsr_cv_score", "CV Score:")}</strong> ${esc(scores.cv_score ?? 0)}</p>
              <p><strong>${tSafe("jsr_project_score", "Project Score:")}</strong> ${esc(scores.project_score ?? 0)}</p>
              <p><strong>${tSafe("jsr_skill_match_score", "Skill Match Score:")}</strong> ${esc(scores.skill_match_score ?? 0)}</p>
              <p><strong>${tSafe("jsr_progress_score", "Progress Score:")}</strong> ${esc(scores.progress_score ?? 0)}</p>
            </div>

            <div class="card">
              <h3>${tSafe("jsr_detected_skills", "Detected Skills")}</h3>
              <ul>${skillLabels(skills).map(s => `<li>${esc(s)}</li>`).join("")}</ul>
            </div>

            <div class="card">
              <h3>${tSafe("jsr_cv_strengths", "CV Strengths")}</h3>
              <ul>${cvStrengths.map(s => `<li>${esc(s)}</li>`).join("")}</ul>
            </div>

            <div class="card">
              <h3>${tSafe("jsr_cv_weaknesses", "CV Weaknesses")}</h3>
              <ul>${cvWeaknesses.map(w => `<li>${esc(w)}</li>`).join("")}</ul>
            </div>

            <div class="card">
              <h3>${tSafe("jsr_project_strengths", "Project Strengths")}</h3>
              <ul>${projectStrengths.map(s => `<li>${esc(s)}</li>`).join("")}</ul>
            </div>

            <div class="card">
              <h3>${tSafe("jsr_project_weaknesses", "Project Weaknesses")}</h3>
              <ul>${projectWeaknesses.map(w => `<li>${esc(w)}</li>`).join("")}</ul>
            </div>

            <div class="card">
              <h3>${tSafe("jsr_missing_skills", "Missing Skills")}</h3>
              <ul>${skillLabels(missingSkills).map(s => `<li>${esc(s)}</li>`).join("")}</ul>
            </div>

            <div class="card">
              <h3>${tSafe("jsr_recommended_actions", "Recommended Actions")}</h3>
              <ul>${actions.map(a => `<li>${esc(a)}</li>`).join("")}</ul>
            </div>
          </div>
        `;
      } catch (err) {
        console.error(err);
        if (seq !== reportLoadSeq) return;
        box.innerHTML = `<p>${tSafe("jsr_unexpected_error", "Unexpected error while loading report.")}</p>`;
      }
    }

    loadReport();
    document.addEventListener("languageChanged", loadReport);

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