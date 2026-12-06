<?php
require_once __DIR__ . "/includes/auth.php";
if (!isset($_SESSION["user_id"])) { header("Location: login.html"); exit; }
if (isset($_SESSION["role"]) && $_SESSION["role"] !== "partner") { header("Location: index.php"); exit; }
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title data-i18n="cr_title_tag">AI Results — My Company</title>
  <script src="assets/js/i18n.js"></script>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

  <style>
    :root{
      --navy:#082d5f;
      --navy-2:#123d73;
      --blue:#2578ff;
      --bg:#f6f8fc;
      --text:#0b2856;
      --muted:#64748b;
      --line:#e8edf5;
      --card:#ffffff;
      --shadow:0 14px 34px rgba(11,40,86,.07);
      --soft-shadow:0 8px 22px rgba(11,40,86,.05);
      --container:1320px;
      --radius:20px;
      --good:#1F8A5F;
      --good-bg:rgba(31,138,95,.10);
      --warn:#B26A00;
      --warn-bg:#fff5e0;
      --bad:#C0392B;
      --bad-bg:#FBE9E7;
    }

    *{box-sizing:border-box}

    html{scroll-behavior:smooth}

    body{
      margin:0;
      font-family:"Poppins",system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;
      color:var(--text);
      background:
        radial-gradient(circle at 92% 18%, rgba(213,225,255,.48) 0 160px, transparent 360px),
        linear-gradient(180deg,#fbfcff 0%,#f7f9fd 100%);
      overflow-x:hidden;
      min-height:100vh;
    }

    .phase-navbar{
      position:sticky;top:0;left:0;width:100%;z-index:9999;height:84px;
      background:#fff;border-bottom:1px solid #e6ebf3;padding:0 34px;
    }
    .phase-navbar-inner{
      width:100%;height:100%;
      display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:16px;
    }
    .logo{font-family:"Montserrat",sans-serif;font-weight:800;font-size:30px;letter-spacing:1.2px;color:var(--navy);text-decoration:none;line-height:1;justify-self:center}

    main{width:min(var(--container), calc(100% - 88px));margin:0 auto;padding:36px 0 60px;display:flex;flex-direction:column;gap:20px}

    .page-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap}
    .page-head-title{display:flex;align-items:center;gap:14px}
    .company-logo{width:46px;height:46px;border-radius:12px;object-fit:cover;border:1px solid var(--line);background:#fff;flex-shrink:0}
    .company-logo.is-hidden{display:none}
    .page-head h1{margin:0 0 4px;font-family:"Montserrat",sans-serif;font-size:26px;font-weight:900;color:var(--navy);letter-spacing:-.5px}
    .page-head p{margin:0;color:var(--muted);font-size:13px;max-width:52ch;line-height:1.6}
    .page-head-actions{display:flex;align-items:center;gap:14px;flex-wrap:wrap}

    .meta-pill{
      display:inline-flex;align-items:flex-start;gap:8px;
      font-size:12.5px;font-weight:600;color:var(--muted);white-space:nowrap;
    }
    .meta-pill.is-hidden{display:none}
    .meta-pill-icon{width:15px;height:15px;color:var(--navy);flex-shrink:0;margin-top:2px}
    .meta-pill-icon svg{width:100%;height:100%}
    .meta-pill-text{display:flex;flex-direction:column;gap:2px;line-height:1.3}
    .meta-pill-date{font-weight:700;color:var(--navy);font-size:12.5px}
    .meta-pill-model{font-size:11.5px;color:var(--muted)}

    .btn{
      display:inline-flex;align-items:center;justify-content:center;gap:8px;
      padding:12px 20px;border-radius:999px;text-decoration:none;cursor:pointer;user-select:none;
      font-family:"Montserrat",sans-serif;font-weight:800;font-size:13px;border:1px solid transparent;
      background:var(--navy);color:#fff;box-shadow:0 14px 28px rgba(8,45,95,.18);
      transition:transform .18s ease, box-shadow .18s ease, background .18s ease, border-color .18s ease;
      white-space:nowrap;position:relative;
    }
    .btn:hover{transform:translateY(-2px);background:var(--navy-2);box-shadow:0 18px 38px rgba(8,45,95,.22)}
    .btn.secondary{background:#fff;color:var(--navy);border:1px solid #dbe5f4;box-shadow:0 6px 16px rgba(8,45,95,.04)}
    .btn.secondary:hover{background:#f7faff;border-color:#bfd2ee}
    .btn:disabled{opacity:.5;cursor:not-allowed;transform:none !important;box-shadow:none !important}
    .back-btn{min-width:118px;height:52px;justify-content:center}
    .back-btn:before{content:"←";font-size:18px;line-height:1;margin-top:-1px}

    .btn-ic{padding-left:38px}
    .btn-ic::before{
      content:"";position:absolute;left:16px;top:50%;width:15px;height:15px;transform:translateY(-50%);
      background-size:contain;background-repeat:no-repeat;background-position:center;
    }
    #runAnalysisBtn.btn-ic::before{
      background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='white'%3E%3Cpath d='M12 2l1.8 5.7L19 9l-5.2 1.8L12 16l-1.8-5.2L5 9l5.2-1.3L12 2Z'/%3E%3C/svg%3E");
    }
    #refreshPathMatchBtn.btn-ic::before{
      background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23082d5f' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M4 7h13l-3.2-3.2M20 17H7l3.2 3.2'/%3E%3C/svg%3E");
    }
    #refreshStudentMatchBtn.btn-ic::before{
      background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23082d5f' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='8.5' cy='8' r='3'/%3E%3Cpath d='M2.5 20c0-3.3 2.7-5.5 6-5.5s6 2.2 6 5.5'/%3E%3Ccircle cx='17' cy='9' r='2.3'/%3E%3Cpath d='M14.3 20c.3-2.5 2.1-4.2 4.7-4.2'/%3E%3C/svg%3E");
    }

    .panel{background:rgba(255,255,255,.97);border:1px solid var(--line);border-radius:var(--radius);box-shadow:var(--shadow);padding:22px 24px}
    .panel-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:14px}
    .panel-head-left{display:flex;align-items:flex-start;gap:12px;min-width:0}
    .panel-head-icon{width:38px;height:38px;border-radius:11px;background:#DCEAFE;color:#2F6FED;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0}
    .panel-head-icon svg{width:18px;height:18px}
    .panel-head-text h2{margin:0 0 3px;font-family:"Montserrat",sans-serif;font-size:16px;font-weight:800;color:var(--navy)}
    .panel-head-text p{margin:0;font-size:12px;color:var(--muted)}

    .empty-state{padding:24px 4px;color:#8894a8;font-size:13px;text-align:center}
    .empty-state strong{display:block;color:var(--navy);font-family:"Montserrat",sans-serif;font-size:14px;margin-bottom:6px}

    .status-line{display:none;padding:11px 14px;border-radius:10px;font-size:12.5px;font-weight:700;margin-bottom:14px}
    .status-line.show{display:block}
    .status-line.error{background:var(--bad-bg);color:var(--bad)}
    .status-line.info{background:#eaf1ff;color:var(--navy)}

    /* ---------- Analysis panel ---------- */
    .analysis-columns{display:flex;align-items:stretch;gap:26px}
    .analysis-main{flex:1 1 380px;min-width:0}
    .analysis-summary{font-size:13px;line-height:1.75;color:var(--text);margin:0 0 10px}
    .analysis-toggle{
      display:inline-flex;align-items:center;gap:6px;border:none;background:none;padding:0;
      font-family:"Poppins",sans-serif;font-weight:700;font-size:12.5px;color:var(--blue);cursor:pointer;
    }
    .analysis-toggle:hover{text-decoration:underline}
    .analysis-toggle-arrow{transition:transform .18s ease}
    .analysis-toggle.is-open .analysis-toggle-arrow{transform:rotate(90deg)}
    .analysis-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:18px 28px;margin-top:16px}
    .analysis-grid.is-collapsed{display:none}
    .analysis-block h3{margin:0 0 8px;font-family:"Montserrat",sans-serif;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.4px;color:#9aa6b6}
    .analysis-block ul{margin:0;padding-left:18px;font-size:12.5px;line-height:1.75;color:var(--text)}
    .analysis-block p{margin:0;font-size:12.5px;line-height:1.75;color:var(--text)}

    .analysis-tiles{flex:0 0 420px;display:grid;grid-template-columns:repeat(2,1fr);gap:10px;align-content:start}
    .tile{border:1px solid var(--line);border-radius:13px;padding:12px;display:flex;gap:8px;align-items:flex-start}
    .tile-icon{width:28px;height:28px;border-radius:9px;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;background:rgba(255,255,255,.6)}
    .tile-icon svg{width:14px;height:14px}
    .tile-icon-blue{background:#EAF2FF;color:#2F6FED}
    .tile-icon-amber{background:#FFF6E8;color:#C6820A}
    .tile-icon-green{background:#EAF8F1;color:var(--good)}
    .tile-text{display:flex;flex-direction:column;gap:3px;min-width:0}
    .tile-label{font-size:10px;color:var(--muted);font-weight:700}
    .tile-value{font-family:"Montserrat",sans-serif;font-weight:800;font-size:12px;color:var(--navy);overflow-wrap:break-word}

    /* ---------- Score bar (student score inside profile, generic) ---------- */
    .score-wrap{display:flex;align-items:center;gap:10px;min-width:120px}
    .score-bar{flex:1;height:8px;border-radius:999px;background:#eef1f7;overflow:hidden}
    .score-bar-fill{height:100%;border-radius:999px}
    .score-num{font-family:"Montserrat",sans-serif;font-weight:800;font-size:13px;color:var(--navy);min-width:44px;text-align:right}

    /* ---------- Shared donut rings ---------- */
    .ring{border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0}
    .ring-inner{border-radius:50%;background:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;line-height:1.05}

    /* ---------- Match lists shared bits ---------- */
    .match-card-title{font-family:"Montserrat",sans-serif;font-weight:800;font-size:14px;color:var(--navy)}
    .match-card-sub{font-size:11.5px;color:var(--muted);margin-top:1px;line-height:1.5}
    .match-card-reason{font-size:12px;line-height:1.65;color:var(--text)}
    .match-card-meta-row{display:flex;flex-wrap:wrap;gap:7px}
    .pill{display:inline-flex;align-items:center;padding:4px 10px;border-radius:999px;background:#f1f4fa;color:var(--navy);font-size:10.5px;font-weight:700}
    .pill.good{background:var(--good-bg);color:var(--good)}
    .pill.warn{background:var(--warn-bg);color:var(--warn)}
    .pill.pill-more{background:#eef1f7;color:var(--muted)}

    /* ---------- Matched Learning Paths ---------- */
    .path-list{display:flex;flex-direction:column;gap:12px}
    .path-card{
      border:1px solid var(--line);border-radius:16px;padding:14px 18px;
      display:flex;align-items:center;gap:18px;
    }
    .path-icon{width:44px;height:44px;border-radius:12px;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0}
    .path-icon svg{width:20px;height:20px}
    .path-ring{width:72px;height:72px}
    .path-ring .ring-inner{width:56px;height:56px}
    .path-ring-num{font-family:"Montserrat",sans-serif;font-weight:800;font-size:16px;color:var(--navy)}
    .path-ring-sub{font-size:10px;font-weight:700}
    .path-main{flex:1;min-width:0;display:flex;flex-direction:column;gap:4px}
    .path-main .match-card-meta-row{margin-top:4px}
    .path-view-btn{flex-shrink:0;padding:10px 18px;font-size:12.5px}

    /* ---------- Matched Students ---------- */
    .student-list{display:grid;grid-template-columns:repeat(2,1fr);gap:16px;align-items:stretch}
    .student-card{border:1px solid var(--line);border-radius:16px;padding:16px 18px;display:flex;flex-direction:column;gap:12px}
    .student-card-toprow{display:flex;align-items:center;gap:8px}
    .rank-badge{width:24px;height:24px;border-radius:8px;display:inline-flex;align-items:center;justify-content:center;font-family:"Montserrat",sans-serif;font-weight:800;font-size:12px;flex-shrink:0}
    .top-match-pill{display:inline-flex;align-items:center;padding:4px 10px;border-radius:999px;background:var(--good);color:#fff;font-family:"Montserrat",sans-serif;font-weight:800;font-size:9.5px;letter-spacing:.3px;text-transform:uppercase}

    .student-card-main{display:flex;align-items:flex-start;gap:12px}
    .student-avatar{width:52px;height:52px;border-radius:50%;overflow:hidden;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;background:#eef1f7}
    .student-avatar-img{width:100%;height:100%;object-fit:cover;display:block}
    .student-avatar-fallback{width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-family:"Montserrat",sans-serif;font-weight:800;font-size:17px}
    .student-main{flex:1;min-width:0;display:flex;flex-direction:column;gap:2px}
    .student-name{font-family:"Montserrat",sans-serif;font-weight:800;font-size:14.5px;color:var(--navy)}
    .student-path{font-size:11.5px;color:var(--muted)}
    .student-loc{display:flex;align-items:center;gap:4px;font-size:11.5px;color:var(--muted)}
    .student-loc svg{width:11px;height:11px;flex-shrink:0}

    .student-ring{width:58px;height:58px;flex-shrink:0}
    .student-ring .ring-inner{width:45px;height:45px}
    .student-ring-num{font-family:"Montserrat",sans-serif;font-weight:800;font-size:13px}
    .student-ring-sub{font-size:8px;color:var(--muted);font-weight:600}

    .student-foot{display:flex;align-items:center;gap:18px;padding-top:10px;border-top:1px solid var(--line)}
    .student-foot-col{display:flex;flex-direction:column;gap:4px;min-width:0}
    .foot-label{font-size:10px;color:var(--muted);font-weight:700}
    .foot-value{font-family:"Montserrat",sans-serif;font-weight:700;font-size:12.5px;color:var(--navy)}
    .recruitment-pill{display:inline-flex;align-items:center;padding:5px 11px;border-radius:999px;font-size:10.5px;font-weight:800;font-family:"Montserrat",sans-serif;white-space:nowrap}
    .student-view-btn{margin-left:auto;padding:9px 15px;font-size:11.5px;flex-shrink:0}

    .student-status-row{display:flex;align-items:center;justify-content:flex-end;gap:8px}
    .student-status-row .status-row-label{font-size:10.5px;color:var(--muted);font-weight:700;margin-right:auto}
    .recruitment-select{font-family:"Poppins",sans-serif;font-size:11.5px;font-weight:600;color:var(--navy);border:1px solid #dbe5f4;border-radius:9px;padding:6px 10px;background:#fff;cursor:pointer}

    /* ---------- Footer ---------- */
    .site-footer{border-top:1px solid var(--line);padding:30px 0 26px;text-align:center}
    .site-footer .logo{justify-self:auto;font-size:22px}
    .site-footer p{margin:10px 0 0;font-size:12.5px;color:var(--muted)}
    .site-footer .copyright{margin-top:4px;font-size:11.5px;color:#9aa6b6}

    @media(max-width:1050px){
      main{width:calc(100% - 36px);padding-top:26px}
      .analysis-columns{flex-direction:column}
      .analysis-main{flex-basis:auto}
      .analysis-tiles{flex:1 1 auto;width:100%}
    }
    @media(max-width:900px){
      .student-list{grid-template-columns:1fr}
    }
    @media(max-width:650px){
      .phase-navbar{padding:0 18px}.logo{font-size:26px}.back-btn{min-width:auto}
      .panel{padding:18px}
      .analysis-tiles{grid-template-columns:1fr}
      .analysis-grid{grid-template-columns:1fr}
      .path-card{flex-wrap:wrap}
      .path-view-btn{width:100%;justify-content:center}
      .student-card-main{flex-wrap:wrap}
      .student-ring{margin-left:auto}
      .student-foot{flex-wrap:wrap}
      .student-view-btn{margin-left:0;width:100%;justify-content:center}
    }

    .lang-switch{position:relative;width:76px;height:40px;border-radius:999px;background:#fff;border:1px solid #dfe3ea;box-shadow:0 4px 12px rgba(0,0,0,.08);display:flex;align-items:center;justify-content:space-between;padding:4px;overflow:hidden;direction:ltr}
    .lang-switch-thumb{position:absolute;top:4px;left:4px;width:32px;height:32px;border-radius:50%;background:var(--navy);transition:left .28s ease;z-index:1}
    .lang-switch.is-ar .lang-switch-thumb{left:40px}
    .lang-option{position:relative;z-index:2;width:32px;height:32px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-weight:800;font-size:12px;color:#6b7280;transition:color .2s ease}
    .lang-option.active{color:#fff}
  </style>
</head>
<body>

  <header class="phase-navbar">
    <div class="phase-navbar-inner">
      <a class="btn secondary back-btn" href="company_dashboard.php" data-i18n="back">Back</a>
      <a class="logo" href="company.php">QOYN</a>
      <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher" style="justify-self:end">
        <span class="lang-switch-thumb" id="langSwitchThumb"></span>
        <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
        <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
      </div>
    </div>
  </header>

  <main>

    <div class="page-head">
      <div class="page-head-title">
        <img id="companyLogoImg" class="company-logo is-hidden" alt="" />
        <div>
          <h1 data-i18n="cr_heading">AI Results</h1>
          <p data-i18n="cr_subtitle">Company analysis, matched learning paths, and matched students — generated by QOYN's AI pipeline.</p>
        </div>
      </div>
      <div class="page-head-actions">
        <span class="meta-pill is-hidden" id="analysisMetaPill">
          <span class="meta-pill-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4.5" width="18" height="16" rx="2.5"/><path d="M3 9.5h18"/><path d="M8 3v3M16 3v3"/></svg></span>
          <span class="meta-pill-text">
            <span class="meta-pill-date" id="analysisMetaDate"></span>
            <span class="meta-pill-model" id="analysisMetaModel"></span>
          </span>
        </span>
        <button class="btn btn-ic" id="runAnalysisBtn" type="button">Run Analysis</button>
      </div>
    </div>

    <!-- 1. Company AI Analysis -->
    <section class="panel">
      <div class="panel-head">
        <div class="panel-head-left">
          <span class="panel-head-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-5-5Z"/><path d="M14 3v5h5"/><path d="M9 13.5h6M9 17h6M9 10h1.5"/></svg></span>
          <div class="panel-head-text">
            <h2 data-i18n="cr_analysis_panel_title">Company AI Analysis</h2>
            <p data-i18n="cr_analysis_panel_subtitle">A structured read of your company profile.</p>
          </div>
        </div>
      </div>
      <div class="status-line" id="analysisStatus"></div>
      <div class="analysis-columns">
        <div id="analysisBody" class="analysis-main">
          <div class="empty-state" id="analysisEmpty">
            <strong data-i18n="cr_analysis_empty_title">No analysis yet</strong>
            <span data-i18n="cr_analysis_empty_text">Click "Run Analysis" to generate one from your current company profile.</span>
          </div>
        </div>
        <div class="analysis-tiles" id="analysisTiles"></div>
      </div>
    </section>

    <!-- 2. Matched Paths -->
    <section class="panel">
      <div class="panel-head">
        <div class="panel-head-left">
          <span class="panel-head-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4h6a4 4 0 0 1 4 4v13a3 3 0 0 0-3-3H2V4Z"/><path d="M22 4h-6a4 4 0 0 0-4 4v13a3 3 0 0 1 3-3h7V4Z"/></svg></span>
          <div class="panel-head-text">
            <h2 data-i18n="cr_paths_panel_title">Matched Learning Paths</h2>
            <p data-i18n="cr_paths_panel_subtitle">How well your company fits each published learning path.</p>
          </div>
        </div>
        <button class="btn secondary btn-ic" id="refreshPathMatchBtn" type="button" data-i18n="cr_refresh_btn">Refresh</button>
      </div>
      <div class="status-line" id="pathStatus"></div>
      <div id="pathMatchesBody">
        <div class="empty-state" id="pathMatchesEmpty">
          <strong data-i18n="cr_paths_empty_title">No path matches yet</strong>
          <span data-i18n="cr_paths_empty_text">Once your company profile has technical skills on record (uploaded by an admin, or added manually), we'll show how well it fits each published learning path here.</span>
        </div>
      </div>
    </section>

    <!-- 3. Matched Students -->
    <section class="panel">
      <div class="panel-head">
        <div class="panel-head-left">
          <span class="panel-head-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="8.5" cy="8" r="3.2"/><path d="M2 20c0-3.4 2.9-5.7 6.5-5.7S15 16.6 15 20"/><circle cx="17" cy="9" r="2.4"/><path d="M13.8 20c.3-2.6 2.2-4.4 4.9-4.4"/></svg></span>
          <div class="panel-head-text">
            <h2 data-i18n="cr_students_panel_title">Matched Students</h2>
            <p data-i18n="cr_students_panel_subtitle">Students whose selected career path matches yours, ranked by real skill fit.</p>
          </div>
        </div>
        <button class="btn secondary btn-ic" id="refreshStudentMatchBtn" type="button" data-i18n="cr_refresh_btn">Refresh</button>
      </div>
      <div class="status-line" id="studentStatus"></div>
      <div id="studentMatchesBody">
        <div class="empty-state" id="studentMatchesEmpty">
          <strong data-i18n="cr_students_empty_title">No matched students yet</strong>
          <span data-i18n="cr_students_empty_text_has_path">No students currently have skills overlapping your company's profile.</span>
        </div>
      </div>
    </section>

  </main>

  <footer class="site-footer">
    <a class="logo" href="company.php">QOYN</a>
    <p data-i18n="cr_footer_tagline">AI-powered matching for smarter hiring and better collaboration.</p>
    <p class="copyright" id="footerCopyright">© <?php echo date("Y"); ?> QOYN. All rights reserved.</p>
  </footer>

<script src="assets/js/recruitment-status.js"></script>
<script>
const API = "/utbn-backend/api";

function esc(s){
  return String(s ?? "").replace(/[&<>"']/g, m => ({
    "&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#039;"
  }[m]));
}
function tSafe(key, fallback){ return (typeof t === "function") ? t(key) : (fallback ?? key); }
function tFmt(key, vars, fallback){
  let s = tSafe(key, fallback);
  Object.keys(vars || {}).forEach(k => { s = s.replace(new RegExp("\\{" + k + "\\}", "g"), vars[k]); });
  return s;
}

function scoreColor(score){
  if (score >= 70) return "var(--good)";
  if (score >= 40) return "var(--warn)";
  return "var(--bad)";
}

function scoreBand(score){
  const n = Math.round(Number(score) || 0);
  if (n >= 70) return { label: tSafe("cr_band_good","Good"), color: "var(--good)" };
  if (n >= 40) return { label: tSafe("cr_band_moderate","Moderate"), color: "var(--warn)" };
  return { label: tSafe("cr_band_low","Low"), color: "var(--bad)" };
}

// Small donut ring used for both the per-path match % and the per-student
// skill-fit score -- a conic-gradient background with a white inner disc,
// no SVG needed. `sizeClass` picks the outer/inner sizing (CSS), `isPercent`
// renders the score as a "N%" + translated "Match" word; otherwise the
// score is shown plain with the given (already-translated) `subLabel`.
function ringHtml(sizeClass, score, subLabel, isPercent){
  const n = Math.round(Number(score) || 0);
  const color = scoreColor(n);
  return `
    <div class="ring ${sizeClass}" style="background:conic-gradient(${color} ${n}%, #eef1f7 0)">
      <div class="ring-inner">
        <span class="${sizeClass}-num" style="color:${color}">${n}${isPercent ? "%" : ""}</span>
        <span class="${sizeClass}-sub" style="${isPercent ? `color:${color}` : ""}">${subLabel}</span>
      </div>
    </div>
  `;
}

function showStatus(id, type, text){
  const el = document.getElementById(id);
  el.className = "status-line show " + type;
  el.textContent = text;
}
function hideStatus(id){
  const el = document.getElementById(id);
  el.className = "status-line";
  el.textContent = "";
}

function formatDate(v){
  if (!v) return "";
  const d = new Date(String(v).replace(" ", "T"));
  if (isNaN(d.getTime())) return "";
  return d.toLocaleString(undefined, { month: "short", day: "numeric", year: "numeric", hour: "2-digit", minute: "2-digit" });
}

/* ---------- Decorative icon helpers (presentation only, no data invented) ---------- */

const ICON_BRAIN = '<path d="M8 3.5a2.5 2.5 0 0 0-2.4 3.2A3 3 0 0 0 4 9.5c0 .9.4 1.7 1 2.2a3 3 0 0 0-.5 3.6A2.8 2.8 0 0 0 7 19h1a2 2 0 0 0 2-2V6a2.5 2.5 0 0 0-2-2.5Z"/><path d="M16 3.5a2.5 2.5 0 0 1 2.4 3.2A3 3 0 0 1 20 9.5c0 .9-.4 1.7-1 2.2a3 3 0 0 1 .5 3.6A2.8 2.8 0 0 1 17 19h-1a2 2 0 0 1-2-2V6a2.5 2.5 0 0 1 2-2.5Z"/>';
const ICON_CODE = '<path d="M9 8l-4 4 4 4M15 8l4 4-4 4"/>';
const ICON_LAYERS = '<path d="M12 3 3 8l9 5 9-5-9-5Z"/><path d="M3 12l9 5 9-5"/><path d="M3 16l9 5 9-5"/>';
const ICON_SHIELD = '<path d="M12 3l7 3v6c0 4.8-3.2 8-7 9-3.8-1-7-4.2-7-9V6l7-3Z"/><path d="M9 12l2 2 4-4"/>';
const ICON_TARGET = '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="4"/><circle cx="12" cy="12" r=".8" fill="currentColor" stroke="none"/>';
const ICON_PIN = '<path d="M12 21s-6.5-5.6-6.5-11A6.5 6.5 0 0 1 18.5 10c0 5.4-6.5 11-6.5 11Z"/><circle cx="12" cy="10" r="2.3"/>';

function pathIconSvg(text){
  const t = String(text || "").toLowerCase();
  let inner = ICON_TARGET;
  if (/pentest|security|cyber/.test(t)) inner = ICON_SHIELD;
  else if (/ml|machine|\bai\b|data/.test(t)) inner = ICON_BRAIN;
  else if (/algorithm/.test(t)) inner = ICON_CODE;
  else if (/full ?stack|backend|frontend|web|stack/.test(t)) inner = ICON_LAYERS;
  return `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${inner}</svg>`;
}

const PATH_ACCENTS = [
  { badge:"#1F8A5F", tint:"#DAF3E4" },
  { badge:"#B26A00", tint:"#FCEACB" },
  { badge:"#7C4FE0", tint:"#E7E0FB" },
  { badge:"#C0392B", tint:"#FBE0E6" }
];

const AVATAR_ACCENTS = [
  { bg:"#E7E0FB", color:"#7C4FE0" },
  { bg:"#FCEACB", color:"#C6820A" },
  { bg:"#FBE0E6", color:"#D6336C" },
  { bg:"#DCEAFE", color:"#2F6FED" },
  { bg:"#DAF3E4", color:"#1F9254" }
];

/* ---------- Company AI Analysis ---------- */

function renderAnalysis(a){
  const empty = document.getElementById("analysisEmpty");
  const body = document.getElementById("analysisBody");
  const metaPill = document.getElementById("analysisMetaPill");
  const metaDate = document.getElementById("analysisMetaDate");
  const metaModel = document.getElementById("analysisMetaModel");

  if (!a) {
    empty.style.display = "";
    metaDate.textContent = "";
    metaModel.textContent = "";
    metaPill.classList.add("is-hidden");
    return;
  }
  empty.style.display = "none";
  metaDate.textContent = tSafe("cr_generated_prefix","Generated ") + formatDate(a.created_at);
  metaModel.textContent = a.ai_model ? a.ai_model.replace("models/", "") : "";
  metaPill.classList.remove("is-hidden");

  const listHtml = (items) => Array.isArray(items) && items.length
    ? "<ul>" + items.map(x => `<li>${esc(x)}</li>`).join("") + "</ul>"
    : `<p style="color:#b2bccb;font-style:italic">${tSafe("csp_none_noted","None noted")}</p>`;

  body.innerHTML = `
    <p class="analysis-summary">${esc(a.summary || "")}</p>
    <button type="button" class="analysis-toggle" id="analysisToggleBtn">
      <span class="analysis-toggle-label">${tSafe("cr_view_full_analysis","View Full Analysis")}</span>
      <span class="analysis-toggle-arrow">→</span>
    </button>
    <div class="analysis-grid is-collapsed" id="analysisGrid">
      <div class="analysis-block"><h3>${tSafe("csp_strengths","Strengths")}</h3>${listHtml(a.strengths)}</div>
      <div class="analysis-block"><h3>${tSafe("csp_gaps","Gaps")}</h3>${listHtml(a.gaps)}</div>
      <div class="analysis-block"><h3>${tSafe("csp_focus_areas","Focus Areas")}</h3>${listHtml(a.focus_areas)}</div>
      <div class="analysis-block"><h3>${tSafe("cr_student_fit","Student Fit")}</h3><p>${esc(a.student_fit || "")}</p></div>
      <div class="analysis-block" style="grid-column:1/-1"><h3>${tSafe("csp_profile_completeness_notes","Profile Completeness Notes")}</h3><p>${esc(a.profile_completeness_notes || "")}</p></div>
    </div>
  `;
  body.appendChild(empty); // keep the empty-state node around, just hidden, for reuse
}

// Delegated so the toggle keeps working after renderAnalysis() rebuilds the
// body's contents on every reload — the container node itself is stable.
document.getElementById("analysisBody").addEventListener("click", (e) => {
  const btn = e.target.closest("#analysisToggleBtn");
  if (!btn) return;
  const grid = document.getElementById("analysisGrid");
  const collapsed = grid.classList.toggle("is-collapsed");
  btn.classList.toggle("is-open", !collapsed);
  btn.querySelector(".analysis-toggle-label").textContent = collapsed ? tSafe("cr_view_full_analysis","View Full Analysis") : tSafe("cr_hide_full_analysis","Hide Full Analysis");
});

/* ---------- Info tiles (Industry / Language / Completeness / Fit) ---------- */

function completenessBand(company){
  const fields = ["industry","location","size","website_url","description","founded_year","company_type","services","departments","technologies","skills","hiring_requirements","languages","certifications"];
  const filled = fields.filter(k => {
    const v = company[k];
    return v !== null && v !== undefined && String(v).trim() !== "";
  }).length;
  const pct = filled / fields.length;
  if (pct >= 0.7) return { label: tSafe("cr_band_high","High"), color: "var(--good)" };
  if (pct >= 0.35) return { label: tSafe("cr_band_medium","Medium"), color: "var(--warn)" };
  return { label: tSafe("cr_band_low","Low"), color: "var(--bad)" };
}

function fitPotentialBand(pathMatches){
  // match_score only exists for the old AI-derived path-match records;
  // company_path_offers rows (the real source now) don't carry a score --
  // never fabricate one, so those are excluded rather than treated as 0.
  const scored = (pathMatches || []).filter(m => Number.isFinite(m.match_score));
  if (!scored.length) return null;
  const max = Math.max(...scored.map(m => Number(m.match_score)));
  return scoreBand(max);
}

function renderTiles(company, pathMatches){
  const wrap = document.getElementById("analysisTiles");
  if (!company) { wrap.innerHTML = ""; return; }

  const completeness = completenessBand(company);
  const fit = fitPotentialBand(pathMatches);
  const industry = (company.industry && String(company.industry).trim()) ? company.industry : tSafe("cr_not_specified","Not specified");
  const language = (company.languages && String(company.languages).trim()) ? company.languages : tSafe("cr_not_specified","Not specified");

  wrap.innerHTML = `
    <div class="tile">
      <span class="tile-icon tile-icon-blue"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 21V6.5a1.5 1.5 0 0 1 1.5-1.5h6a1.5 1.5 0 0 1 1.5 1.5V21"/><path d="M13 11h5.5A1.5 1.5 0 0 1 20 12.5V21"/><path d="M7.5 8.5h1M7.5 12h1M7.5 15.5h1M15.5 14.5h1M15.5 17.5h1"/></svg></span>
      <div class="tile-text"><span class="tile-label">${tSafe("cr_tile_industry","Industry")}</span><span class="tile-value">${esc(industry)}</span></div>
    </div>
    <div class="tile">
      <span class="tile-icon tile-icon-blue"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${ICON_CODE}</svg></span>
      <div class="tile-text"><span class="tile-label">${tSafe("cr_tile_key_language","Key Language")}</span><span class="tile-value">${esc(language)}</span></div>
    </div>
    <div class="tile">
      <span class="tile-icon tile-icon-amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="20" x2="4" y2="12"/><line x1="10" y1="20" x2="10" y2="6"/><line x1="16" y1="20" x2="16" y2="14"/></svg></span>
      <div class="tile-text"><span class="tile-label">${tSafe("cr_tile_profile_completeness","Profile Completeness")}</span><span class="tile-value" style="color:${completeness.color}">${completeness.label}</span></div>
    </div>
    <div class="tile">
      <span class="tile-icon tile-icon-green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><line x1="12" y1="11" x2="12" y2="16"/><circle cx="12" cy="8" r=".9" fill="currentColor" stroke="none"/></svg></span>
      <div class="tile-text"><span class="tile-label">${tSafe("cr_tile_overall_fit","Overall Fit Potential")}</span><span class="tile-value" style="color:${fit ? fit.color : '#9aa6b6'}">${fit ? fit.label : tSafe("cr_not_yet_available","Not yet available")}</span></div>
    </div>
  `;
}

/* ---------- Matched Learning Paths ---------- */

function renderPathMatches(matches){
  const empty = document.getElementById("pathMatchesEmpty");
  const body = document.getElementById("pathMatchesBody");

  if (!matches || !matches.length) {
    empty.style.display = "";
    return;
  }
  empty.style.display = "none";

  const list = document.createElement("div");
  list.className = "path-list";
  list.innerHTML = matches.map((m, i) => {
    const accent = PATH_ACCENTS[i % PATH_ACCENTS.length];
    const icon = pathIconSvg((m.role_key || "") + " " + (m.title || ""));
    const hasScore = Number.isFinite(m.match_score);
    // Skill/role tags: only ever rendered when the backend actually
    // provides them on this record -- never fabricated for display.
    const tags = Array.isArray(m.tags) ? m.tags : (Array.isArray(m.skills) ? m.skills : []);

    return `
      <div class="path-card">
        ${hasScore
          ? ringHtml("path-ring", m.match_score, tSafe("cr_match_word","Match"), true)
          : `<span class="path-icon" style="background:${accent.tint};color:${accent.badge}">${icon}</span>`
        }
        <div class="path-main">
          <div class="match-card-title">${esc(m.title || tFmt("csp_path_hash", { id: m.path_id }, "Path #{id}"))}</div>
          <div class="match-card-sub">${esc(m.role_key || "")}</div>
          ${m.reason ? `<div class="match-card-reason">${esc(m.reason)}</div>` : ""}
          ${tags.length ? `<div class="match-card-meta-row">${tags.map(tg => `<span class="pill">${esc(tg)}</span>`).join("")}</div>` : ""}
        </div>
        <a class="btn secondary path-view-btn" href="#studentMatchesBody">${tSafe("cr_view_details_btn","View Details")} <span aria-hidden="true">→</span></a>
      </div>
    `;
  }).join("");

  body.innerHTML = "";
  body.appendChild(empty);
  body.appendChild(list);
}

/* ---------- Matched Students ---------- */

function renderStudentMatches(matches, hasActivePath){
  const empty = document.getElementById("studentMatchesEmpty");
  const body = document.getElementById("studentMatchesBody");

  if (!matches || !matches.length) {
    // Two distinct empty states: this company has no technical skills on
    // record yet (hasActivePath false -- run/upload a profile analysis
    // first) vs. it has real skill data but genuinely no student overlaps
    // yet -- never collapsed into one generic message.
    empty.innerHTML = hasActivePath
      ? `<strong>${tSafe("cr_students_empty_title","No matched students yet")}</strong>${tSafe("cr_students_empty_text_has_path","No students currently have skills overlapping your company's profile.")}`
      : `<strong>${tSafe("cr_students_empty_title","No matched students yet")}</strong>${tSafe("cr_students_empty_text_no_path","Add your company's technical skills (via profile analysis) to start matching with students.")}`;
    empty.style.display = "";
    return;
  }
  empty.style.display = "none";

  const list = document.createElement("div");
  list.className = "student-list";
  list.innerHTML = matches.map((m, i) => {
    const accent = AVATAR_ACCENTS[i % AVATAR_ACCENTS.length];
    const rankAccent = PATH_ACCENTS[i % PATH_ACCENTS.length];
    const name = m.name || tFmt("cr_student_hash", { id: m.student_id }, "Student #{id}");
    const initial = name.trim() ? name.trim()[0].toUpperCase() : "?";
    const matching = m.matching_skills || [];
    const missing = m.missing_skills || [];
    const shownMatching = matching.slice(0, 3);
    const extraMatching = matching.length - shownMatching.length;
    const shownMissing = missing.slice(0, 3 - shownMatching.length);
    const extraMissing = missing.length - shownMissing.length;
    const skillsHtml = m.has_company_skills_data
      ? shownMatching.map(s => `<span class="pill good">${esc(s.skill_name)}</span>`).join("")
        + (extraMatching > 0 ? `<span class="pill pill-more">${tFmt("cr_extra_matching", { n: extraMatching })}</span>` : "")
        + shownMissing.map(s => `<span class="pill warn">${esc(s.skill_name)}</span>`).join("")
        + (extraMissing > 0 ? `<span class="pill pill-more">${tFmt("cr_extra_missing", { n: extraMissing })}</span>` : "")
      : `<span class="pill pill-more">${tSafe("cr_tech_reqs_not_listed","Your technical requirements aren't listed yet")}</span>`;
    const progressText = (m.progress && m.progress.summary) ? m.progress.summary : tSafe("csp_no_progress_data","No progress data available");
    const level = (m.progress && m.progress.level_label) ? m.progress.level_label : "—";
    const loc = m.student_location_governorate
      ? (m.student_location_area ? `${m.student_location_area}, ${m.student_location_governorate}` : m.student_location_governorate)
      : null;
    const avatarInner = m.avatar_url
      ? `<img src="${esc(m.avatar_url)}" alt="" class="student-avatar-img">`
      : `<span class="student-avatar-fallback" style="background:${accent.bg};color:${accent.color}">${esc(initial)}</span>`;

    return `
      <div class="student-card">
        <div class="student-card-toprow">
          <span class="rank-badge" style="background:${rankAccent.tint};color:${rankAccent.badge}">${i + 1}</span>
          ${i === 0 ? `<span class="top-match-pill">${tSafe("cr_top_match_pill","Top Match")}</span>` : ""}
          ${m.role_alignment_bonus_applied ? `<span class="pill" style="background:#eaf0ff;color:#2f6fe0">${tSafe("cr_role_match_pill","+ Role Match")}</span>` : ""}
        </div>
        <div class="student-card-main">
          <span class="student-avatar">${avatarInner}</span>
          <div class="student-main">
            <div class="student-name">${esc(name)}</div>
            <div class="student-path">${esc(m.path_title || (m.path_id ? tFmt("csp_path_hash", { id: m.path_id }, "Path #{id}") : tSafe("cr_no_career_path","No career path selected")))}</div>
            ${loc ? `<div class="student-loc"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${ICON_PIN}</svg>${esc(loc)}</div>` : ""}
          </div>
          ${ringHtml("student-ring", m.skill_fit_percent, "/100", false)}
        </div>
        <div class="match-card-meta-row">${skillsHtml}</div>
        <div class="match-card-sub">${esc(progressText)}</div>
        <div class="student-foot">
          <div class="student-foot-col">
            <span class="foot-label">${tSafe("csp_level","Level")}</span>
            <span class="foot-value">${esc(level)}</span>
          </div>
          <div class="student-foot-col">
            <span class="foot-label">${tSafe("cr_status_label","Status")}</span>
            ${window.QoynRecruitmentStatus.pillHtml(m.recruitment_status)}
          </div>
          <a class="btn secondary student-view-btn" href="company_student_profile.php?student_id=${encodeURIComponent(m.student_id)}">${tSafe("cr_view_profile_btn","View Profile")}</a>
        </div>
        <div class="student-status-row">
          ${window.QoynRecruitmentStatus.selectHtml(m.student_id, m.recruitment_status)}
        </div>
      </div>
    `;
  }).join("");

  body.innerHTML = "";
  body.appendChild(empty);
  body.appendChild(list);
}

// Delegated so it keeps working after renderStudentMatches() replaces the
// list's contents on every reload — the container node itself is stable.
document.getElementById("studentMatchesBody").addEventListener("change", async (e) => {
  const select = e.target.closest(".recruitment-select");
  if (!select) return;

  const studentId = select.getAttribute("data-student-id");
  const status = select.value;
  if (!status) return; // "Not started" has no corresponding write action

  select.disabled = true;
  try {
    // Security hardening (QOYN Security Audit - Finding M2): send the
    // session's CSRF token, same existing pattern used elsewhere (e.g.
    // assets/js/settings.js's csrfHeaders()).
    const r = await fetch(`${API}/company_recruitment_status_set.php`, {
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
      showStatus("studentStatus", "error", data.message || tFmt("cr_failed_prefix", { error: data.error || tSafe("jsr_unknown_error","unknown error") }));
      select.disabled = false;
      return;
    }
    showStatus("studentStatus", "info", tSafe("cr_status_updated","Status updated."));
    setTimeout(() => hideStatus("studentStatus"), 2000);
    await loadResults();
  } catch (err) {
    showStatus("studentStatus", "error", tSafe("cr_status_update_failed","Could not update status. Please try again."));
    select.disabled = false;
  }
});

function renderCompanyLogo(company){
  const img = document.getElementById("companyLogoImg");
  if (company && company.logo_url) {
    img.src = company.logo_url;
    img.classList.remove("is-hidden");
  } else {
    img.classList.add("is-hidden");
    img.removeAttribute("src");
  }
}

async function loadResults(){
  let data;
  let companyData = null;
  try {
    const [r1, r2] = await Promise.all([
      fetch(`${API}/company_results_get.php`, { credentials: "include" }),
      fetch(`${API}/company_dashboard_get.php`, { credentials: "include" })
    ]);
    data = await r1.json();
    try { companyData = await r2.json(); } catch (e) { companyData = null; }
  } catch (e) {
    data = { ok: false, error: "NETWORK_ERROR" };
  }

  if (!data.ok) {
    showStatus("analysisStatus", "error", tSafe("cr_load_failed","Could not load results. Please refresh the page."));
    return;
  }

  renderAnalysis(data.latest_analysis);
  renderPathMatches(data.path_matches);
  renderStudentMatches(data.student_matches, data.has_active_path);
  renderTiles(companyData && companyData.ok ? companyData.company : null, data.path_matches);
  renderCompanyLogo(companyData && companyData.ok ? companyData.company : null);
}

function wireRunButton(btnId, endpoint, statusId, labelKey, labelFallback, onSuccess){
  const btn = document.getElementById(btnId);
  const setText = (txt) => { btn.textContent = txt; };
  setText(tSafe(labelKey, labelFallback));
  document.addEventListener("languageChanged", () => { if (!btn.disabled) setText(tSafe(labelKey, labelFallback)); });
  btn.addEventListener("click", async () => {
    hideStatus(statusId);
    btn.disabled = true;
    setText(tSafe("cr_running","Running…"));

    let data;
    try {
      const r = await fetch(`${API}/${endpoint}`, { method: "POST", credentials: "include" });
      data = await r.json();
    } catch (e) {
      data = { ok: false, error: "NETWORK_ERROR" };
    }

    btn.disabled = false;
    setText(tSafe(labelKey, labelFallback));

    if (!data.ok) {
      showStatus(statusId, "error", data.message || tFmt("cr_failed_prefix", { error: data.error || tSafe("jsr_unknown_error","unknown error") }));
      return;
    }

    showStatus(statusId, "info", tSafe("cr_done","Done."));
    setTimeout(() => hideStatus(statusId), 2500);
    if (onSuccess) onSuccess(data);
    await loadResults();
  });
}

wireRunButton("runAnalysisBtn", "company_ai_analyze.php", "analysisStatus", "cr_run_analysis_btn", "Run Analysis");

// Matched Learning Paths is now always live (recomputed on every load from
// the company's real structured technical skills/technologies/roles via
// lib/company_path_matching.php) — there is no separate "run matching"
// step, this button just re-fetches the current results. The historical,
// AI-invented company_path_matches table (blueprint D9) is unrelated and
// still deprecated -- never read here.
document.getElementById("refreshPathMatchBtn").addEventListener("click", async () => {
  showStatus("pathStatus", "info", tSafe("cr_refreshing","Refreshing…"));
  await loadResults();
  showStatus("pathStatus", "info", tSafe("cr_up_to_date","Up to date."));
  setTimeout(() => hideStatus("pathStatus"), 1500);
});

// Matched Students is always live (recomputed on every load from real
// company_path_offers / user_selected_path / company_technical_skills /
// user_skills data) — there is no separate "run matching" step anymore,
// this button just re-fetches the current results.
document.getElementById("refreshStudentMatchBtn").addEventListener("click", async () => {
  showStatus("studentStatus", "info", tSafe("cr_refreshing","Refreshing…"));
  await loadResults();
  showStatus("studentStatus", "info", tSafe("cr_up_to_date","Up to date."));
  setTimeout(() => hideStatus("studentStatus"), 1500);
});

function renderFooterCopyright(){
  document.getElementById("footerCopyright").textContent = tFmt("cr_footer_copyright", { year: <?php echo (int)date("Y"); ?> });
}
renderFooterCopyright();
document.addEventListener("languageChanged", renderFooterCopyright);

loadResults();
document.addEventListener("languageChanged", loadResults);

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
