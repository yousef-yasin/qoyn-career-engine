<?php
require_once __DIR__ . "/includes/auth.php";
if (!isset($_SESSION["user_id"])) { header("Location: login.html"); exit; }
if (isset($_SESSION["role"]) && $_SESSION["role"] !== "partner") { header("Location: index.php"); exit; }
$student_id = isset($_GET["student_id"]) ? (int)$_GET["student_id"] : 0;
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title data-i18n="csp_title_tag">Student Profile — AI Results</title>

  <script src="assets/js/i18n.js"></script>
  <script defer src="assets/js/avatar.js"></script>
  <script defer src="assets/js/portfolio-render.js"></script>
  <script defer src="assets/js/recruitment-status.js"></script>
  <script defer src="assets/js/company-student-profile.js"></script>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

  <link rel="stylesheet" href="assets/css/portfolio.css">

  <style>
    /* ---------- Company-side chrome + AI panel system, matching
       company_results.php exactly (same header, same panel/match-card/
       score-bar language) so a company drilling into a student profile
       stays inside one consistent visual system. Only tokens portfolio.css
       doesn't already define are added here (--warn/--bad/--blue); --navy,
       --good, --line, --card, --muted, --shadow are reused as-is from
       portfolio.css so both stylesheets agree on the same brand colors. */
    :root{
      --warn:#B26A00;
      --warn-bg:#fff5e0;
      --bad:#C0392B;
      --bad-bg:#FBE9E7;
    }

    .phase-navbar{
      position:sticky;top:0;left:0;width:100%;z-index:9999;height:78px;
      background:#fff;border-bottom:1px solid #e6ebf3;padding:0 34px;
    }
    .phase-navbar-inner{width:100%;height:100%;display:flex;align-items:center;justify-content:space-between;gap:16px}
    .phase-navbar .logo{font-family:"Montserrat",sans-serif;font-weight:800;font-size:34px;letter-spacing:1.2px;color:var(--navy);text-decoration:none;line-height:1}

    .btn{
      display:inline-flex;align-items:center;justify-content:center;gap:8px;
      padding:12px 20px;border-radius:14px;text-decoration:none;cursor:pointer;user-select:none;
      font-family:"Montserrat",sans-serif;font-weight:800;font-size:13px;border:1px solid transparent;
      background:var(--navy);color:#fff;box-shadow:0 14px 28px rgba(8,45,95,.18);
      transition:transform .18s ease, box-shadow .18s ease, background .18s ease, border-color .18s ease;
      white-space:nowrap;
    }
    .btn.secondary{background:#fff;color:var(--navy);border:1px solid #dbe5f4;box-shadow:0 8px 22px rgba(8,45,95,.04)}
    .btn.secondary:hover{background:#f7faff;border-color:#bfd2ee}
    .back-btn{min-width:118px;height:52px;border-radius:999px;font-size:14px;justify-content:center}
    .back-btn:before{content:"←";font-size:18px;line-height:1;margin-top:-1px}

    .panel{background:rgba(255,255,255,.97);border:1px solid var(--line);border-radius:22px;box-shadow:var(--shadow);padding:30px 32px;margin-bottom:26px}
    .panel-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:18px}
    .panel-head h2{margin:0 0 4px;font-family:"Montserrat",sans-serif;font-size:17px;font-weight:800;color:var(--navy)}
    .panel-head p{margin:0;font-size:12.5px;color:var(--muted)}
    .panel-meta{font-size:11px;color:#9aa6b6;margin-top:2px}

    .empty-state{padding:20px 4px;color:#8894a8;font-size:13.5px}
    .empty-state strong{display:block;color:var(--navy);font-family:"Montserrat",sans-serif;font-size:14px;margin-bottom:4px}

    .analysis-summary{font-size:13.5px;line-height:1.85;color:var(--text);margin:0 0 20px}
    .analysis-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:20px 32px}
    .analysis-block h3{margin:0 0 10px;font-family:"Montserrat",sans-serif;font-size:11.5px;font-weight:800;text-transform:uppercase;letter-spacing:.4px;color:#9aa6b6}
    .analysis-block ul{margin:0;padding-left:18px;font-size:13px;line-height:1.8;color:var(--text)}
    .analysis-block p{margin:0;font-size:13px;line-height:1.8;color:var(--text)}

    .score-wrap{display:flex;align-items:center;gap:10px;min-width:120px}
    .score-bar{flex:1;height:8px;border-radius:999px;background:#eef1f7;overflow:hidden}
    .score-bar-fill{height:100%;border-radius:999px}
    .score-num{font-family:"Montserrat",sans-serif;font-weight:800;font-size:13px;color:var(--navy);min-width:44px;text-align:right}

    .match-list{display:flex;flex-direction:column;gap:14px}
    .match-card{border:1px solid var(--line);border-radius:16px;padding:18px 20px;display:flex;flex-direction:column;gap:10px}
    .match-card-top{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}
    .match-card-title{font-family:"Montserrat",sans-serif;font-weight:800;font-size:14.5px;color:var(--navy)}
    .match-card-sub{font-size:11.5px;color:var(--muted);margin-top:2px}
    .match-card-reason{font-size:12.5px;line-height:1.75;color:var(--text)}
    .pill{display:inline-flex;align-items:center;padding:5px 11px;border-radius:999px;background:#f1f4fa;color:var(--navy);font-size:11px;font-weight:700}
    .pill.good{background:var(--good-bg);color:var(--good)}
    .pill.warn{background:var(--warn-bg);color:var(--warn)}
    .pill.pill-more{background:#eef1f7;color:var(--muted)}
    .match-card-meta-row{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px}

    .kv-row{display:flex;justify-content:space-between;gap:16px;padding:10px 0;border-bottom:1px solid var(--line);font-size:13px}
    .kv-row:last-child{border-bottom:0}
    .kv-row .k{color:var(--muted)}
    .kv-row .v{font-weight:700;color:var(--navy)}

    /* ---------- Recruitment Workflow (Integration Phase 2) ---------- */
    .recruitment-current{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding-bottom:18px;margin-bottom:18px;border-bottom:1px solid var(--line)}
    .recruitment-pill{display:inline-flex;align-items:center;padding:8px 18px;border-radius:999px;font-size:13px;font-weight:800;font-family:"Montserrat",sans-serif}
    .recruitment-select{font-family:"Poppins",sans-serif;font-size:13px;font-weight:600;color:var(--navy);border:1px solid #dbe5f4;border-radius:12px;padding:10px 14px;background:#fff;cursor:pointer}
    .recruitment-timeline{display:flex;flex-direction:column;gap:0}
    .recruitment-timeline-row{display:flex;align-items:center;gap:12px;padding:9px 0;border-bottom:1px solid var(--line);font-size:12.5px}
    .recruitment-timeline-row:last-child{border-bottom:0}
    .recruitment-timeline-dot{width:8px;height:8px;border-radius:50%;flex-shrink:0}
    .recruitment-timeline-status{font-weight:700;color:var(--navy);min-width:110px}
    .recruitment-timeline-date{color:var(--muted)}

    main.company-main{width:min(1320px, calc(100% - 88px));margin:0 auto;padding:36px 0 64px}
    .page-head{margin:0 0 26px}
    .page-head h1{margin:0 0 6px;font-family:"Montserrat",sans-serif;font-size:26px;font-weight:800;color:var(--navy);letter-spacing:-.4px}
    .page-head p{margin:0;color:var(--muted);font-size:13.5px}

    #unavailableState{display:none;padding:80px 0;text-align:center}
    #unavailableState h1{font-family:"Montserrat",sans-serif;color:var(--navy);font-size:22px;margin:0 0 8px}
    #unavailableState p{color:var(--muted);font-size:14px;margin:0 0 20px}

    @media(max-width:1050px){
      main.company-main{width:calc(100% - 36px)}
      .analysis-grid{grid-template-columns:1fr}
    }
    @media(max-width:650px){
      .phase-navbar{padding:0 18px}.phase-navbar .logo{font-size:28px}.back-btn{min-width:auto}
      .panel{padding:20px}
      .match-card-top{flex-direction:column;align-items:flex-start}
      .score-wrap{width:100%}
    }

    .lang-switch{position:relative;width:76px;height:40px;border-radius:999px;background:#fff;border:1px solid #dfe3ea;box-shadow:0 4px 12px rgba(0,0,0,.08);display:flex;align-items:center;justify-content:space-between;padding:4px;overflow:hidden;direction:ltr}
    .lang-switch-thumb{position:absolute;top:4px;left:4px;width:32px;height:32px;border-radius:50%;background:#111827;transition:left .28s ease;z-index:1}
    .lang-switch.is-ar .lang-switch-thumb{left:40px}
    .lang-option{position:relative;z-index:2;width:32px;height:32px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-weight:800;font-size:12px;color:#6b7280;transition:color .2s ease}
    .lang-option.active{color:#fff}
  </style>
</head>
<body data-student-id="<?= (int)$student_id ?>">

  <header class="phase-navbar">
    <div class="phase-navbar-inner">
      <a class="btn secondary back-btn" href="company_dashboard.php" data-i18n="back">Back</a>
      <a class="logo" href="company.php">QOYN</a>
      <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
        <span class="lang-switch-thumb" id="langSwitchThumb"></span>
        <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
        <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
      </div>
    </div>
  </header>

  <main class="company-main">

    <div id="unavailableState">
      <h1 id="unavailableTitle" data-i18n="csp_unavailable_title">This profile isn't available</h1>
      <p id="unavailableText" data-i18n="csp_unavailable_text">The student may not exist, or your company hasn't been matched with them.</p>
      <a class="btn" href="company_results.php" data-i18n="csp_back_to_results">Back to AI Results</a>
    </div>

    <div id="profileContent" style="display:none">

      <div class="page-head">
        <h1 id="pageHeading">Student Profile</h1>
        <p data-i18n="csp_page_subtitle">Everything QOYN's AI knows about this student, in one read-only view.</p>
      </div>

      <!-- 1. Profile hero -->
      <section class="sim-section tight" style="padding:0 0 26px">
        <div class="profile-hero" id="profileHero">
          <div class="avatar-circle" aria-hidden="true" data-field="avatar"></div>
          <div class="profile-main">
            <div class="profile-name-row"><h1 data-field="name">Loading…</h1></div>
            <div class="profile-role" data-field="role-line"></div>
            <p class="profile-bio" data-field="bio"></p>
            <div class="profile-meta-row">
              <span class="meta-chip" data-field="country-chip" style="display:none">
                <span data-field="country"></span>
              </span>
              <span class="meta-chip" data-field="github-chip" style="display:none">
                <span data-field="github"></span>
              </span>
              <span class="meta-chip" data-field="linkedin-chip" style="display:none">
                <span data-field="linkedin"></span>
              </span>
            </div>
          </div>
        </div>
      </section>

      <!-- 2. Stats strip -->
      <section class="sim-section tight" style="padding:0 0 26px">
        <div class="stat-grid" id="statsGrid">
          <div class="stat-card"><div><div class="stat-num" data-stat="projects_completed">—</div><div class="stat-label" data-i18n="csp_stat_projects_completed">Projects Completed</div></div></div>
          <div class="stat-card"><div><div class="stat-num" data-stat="certificates">—</div><div class="stat-label" data-i18n="csp_stat_certificates">Certificates</div></div></div>
          <div class="stat-card"><div><div class="stat-num" data-stat="verified_skills">—</div><div class="stat-label" data-i18n="csp_stat_verified_skills">Verified Skills</div></div></div>
          <div class="stat-card"><div><div class="stat-num" data-stat="ai_average_score">—</div><div class="stat-label" data-i18n="csp_stat_ai_average_score">AI Average Score</div></div></div>
          <div class="stat-card"><div><div class="stat-num" data-stat="qoyn_coins">—</div><div class="stat-label" data-i18n="csp_stat_qoyn_coins">QOYN Coins</div></div></div>
        </div>
      </section>

      <!-- 3. Company Match -->
      <section class="panel">
        <div class="panel-head">
          <div><h2 data-i18n="csp_match_title">Company Match</h2><p data-i18n="csp_match_subtitle">How QOYN's AI scored this student against your company.</p><div class="panel-meta" id="matchMeta"></div></div>
        </div>
        <div id="matchBody"></div>
      </section>

      <!-- 3b. Recruitment Workflow -->
      <section class="panel">
        <div class="panel-head"><div><h2 data-i18n="csp_recruitment_title">Recruitment Workflow</h2><p data-i18n="csp_recruitment_subtitle">Track this candidate through your hiring process.</p></div></div>
        <div id="recruitmentBody"></div>
      </section>

      <!-- 4. Learning Path & Progress -->
      <section class="panel">
        <div class="panel-head"><div><h2 data-i18n="csp_path_progress_title">Learning Path &amp; Progress</h2><p data-i18n="csp_path_progress_subtitle">The student's selected path and current phase status.</p></div></div>
        <div id="pathProgressBody"></div>
      </section>

      <!-- 5. Student AI Summary -->
      <section class="panel">
        <div class="panel-head">
          <div><h2 data-i18n="csp_ai_summary_title">Student AI Summary</h2><p data-i18n="csp_ai_summary_subtitle">QOYN's AI read of this student's overall profile.</p><div class="panel-meta" id="aiSummaryMeta"></div></div>
        </div>
        <div id="aiSummaryBody">
          <div class="empty-state"><strong data-i18n="csp_ai_summary_empty_title">No analysis yet</strong><span data-i18n="csp_ai_summary_empty_text">This student hasn't generated a Student AI Analysis.</span></div>
        </div>
      </section>

      <!-- 6. Career Recommendations -->
      <section class="panel">
        <div class="panel-head"><div><h2 data-i18n="csp_career_rec_title">Career Recommendations</h2><p data-i18n="csp_career_rec_subtitle">Roles QOYN's AI thinks best fit this student.</p></div></div>
        <div id="careerRecBody">
          <div class="empty-state"><strong data-i18n="csp_career_rec_empty_title">No recommendations yet</strong><span data-i18n="csp_career_rec_empty_text">This student hasn't generated career recommendations.</span></div>
        </div>
      </section>

      <!-- 7. Skill Gap Summary -->
      <section class="panel">
        <div class="panel-head"><div><h2 data-i18n="csp_skill_gap_title">Skill Gap Summary</h2><p data-i18n="csp_skill_gap_subtitle">Coverage against each role's real, weighted skill requirements.</p></div></div>
        <div id="skillGapBody">
          <div class="empty-state"><strong data-i18n="csp_skill_gap_empty_title">No skill gap analysis yet</strong><span data-i18n="csp_skill_gap_empty_text">This student hasn't generated a skill gap analysis.</span></div>
        </div>
      </section>

      <!-- 8. QPE & CV -->
      <section class="panel">
        <div class="panel-head"><div><h2 data-i18n="csp_qpe_cv_title">QPE Score &amp; CV</h2><p data-i18n="csp_qpe_cv_subtitle">Potential evaluation and job-simulation CV signal.</p></div></div>
        <div id="qpeCvBody"></div>
      </section>

      <!-- 9. Skills -->
      <section class="sim-section tight section-band" id="skillsSection" style="padding:44px 0">
        <div class="sim-section-head left"><h2 data-i18n="skills">Skills</h2></div>
        <div class="skills-panel" id="skillsPanel">
          <div class="skill-group-card">
            <div class="skill-group-title"><span data-i18n="csp_skills_verified">Verified Skills</span><span class="count" id="verifiedSkillsCount">0</span></div>
            <div class="skill-chip-row" id="verifiedSkillsRow"></div>
          </div>
          <div class="skill-group-card">
            <div class="skill-group-title"><span data-i18n="csp_skills_other">Other Skills</span><span class="count" id="learningSkillsCount">0</span></div>
            <div class="skill-chip-row" id="learningSkillsRow"></div>
          </div>
        </div>
        <div class="projects-empty" id="skillsEmpty" style="display:none"><strong data-i18n="csp_skills_empty">No skills yet</strong></div>
      </section>

      <!-- 10. Projects -->
      <section class="sim-section tight section-band" id="projectsSection" style="padding:44px 0">
        <div class="sim-section-head left"><h2 data-i18n="csp_projects_title">Projects</h2></div>
        <div class="projects-grid dense" id="allProjectsGrid">
          <div class="projects-empty" id="allProjectsEmpty" style="display:none"><strong data-i18n="csp_projects_empty">No projects yet</strong></div>
        </div>
      </section>

      <!-- 11. Certificates -->
      <section class="sim-section tight" id="certificatesSection" style="padding:44px 0 0">
        <div class="sim-section-head left"><h2 data-i18n="csp_certificates_title">Certificates</h2></div>
        <div class="cert-grid" id="certificatesGrid"></div>
        <div class="projects-empty" id="certificatesEmpty" style="display:none"><strong data-i18n="csp_certificates_empty">No certificates yet</strong></div>
      </section>

    </div>

  </main>

  <script>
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
