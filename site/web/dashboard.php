<?php
require_once __DIR__ . "/includes/auth.php";
if (!isset($_SESSION["user_id"])) { header("Location: login.html"); exit; }
if (($_SESSION["role"] ?? "") !== "admin") { header("Location: company.php"); exit; }
?>
<!doctype html>
<html lang="en" dir="ltr">
  <head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
<title data-i18n="admin_dashboard_title">Admin Dashboard</title>
  <link rel="stylesheet" href="assets/css/style.css"/>
<script src="assets/js/i18n.js"></script>
  <!-- QOYN Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

  <style>
    :root{
      --navy:#0A2E5D;
      --navyHover:#144270;
      --yellow:#FFC24A;
      --bg:#F6F7F9;
      --card:#ffffff;
      --text:#0B0B0B;
      --muted:rgba(0,0,0,.62);
      --line:rgba(10,46,93,.10);
      --shadow:0 10px 30px rgba(0,0,0,.08);
      --radius:999px;
      --radius-card:24px;
      --container:1200px;
      --danger:#c0392b;
      --dangerHover:#a93226;
      --success:#1f8f5f;
    }

    *{box-sizing:border-box}

    /* Pre-existing bug, surfaced during this redesign's tab-switch testing:
       .row{display:flex} (below) has equal specificity to, and the same
       author-normal cascade origin as, the [hidden] selector, so on any
       element carrying both the "row" class and the hidden attribute the
       flex display always won -- previously-shown tab content never
       actually disappeared when switching tabs, it just accumulated
       underneath the new one. This is the standard, correct fix: [hidden]
       must always mean "not displayed", regardless of any other classes
       an element happens to carry. */
    [hidden]{ display:none !important; }

    html,body{
      margin:0;
      padding:0;
      background:var(--bg);
      color:var(--text);
      font-family:"Poppins", system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
      direction:ltr;
      text-align:left;
    }

    body{
      display:block !important;
      min-height:100vh;
    }

    h1,h2,h3,h4,h5,h6,b,strong,.btn,.badge{
      font-family:"Montserrat", sans-serif;
    }

    .container{
      width:min(92vw, var(--container));
      margin:0 auto;
      padding:28px 0 40px;
      padding-top: 92px;
    }

    .topbar{
      display:flex;
      align-items:center;
      justify-content:space-between;
      gap:18px;
      padding:18px 22px;
      background:rgba(255,255,255,.92);
      border:1px solid rgba(10,46,93,.08);
      border-radius:24px;
      box-shadow:var(--shadow);
      backdrop-filter:blur(10px);
      flex-wrap:wrap;
    }

    .topbar h1{
      margin:0 0 6px 0;
      color:var(--navy);
      font-size:38px;
      font-weight:800;
      line-height:1.08;
      letter-spacing:-.6px;
    }

    .topbar .muted,
    .topbar div[style*="opacity"]{
      color:#46546a !important;
      opacity:1 !important;
      font-size:14px;
      line-height:1.8;
    }

    .row{
      display:flex;
      gap:18px;
      flex-wrap:wrap;
    }

    .col{
      flex:1 1 0;
      min-width:0;
    }

    .card{
      background:var(--card) !important;
      border:1px solid rgba(10,46,93,.08);
      border-radius:var(--radius-card);
      box-shadow:var(--shadow);
      padding:20px !important;
      overflow:hidden;
    }

    .card h2{
      margin:0 0 10px 0;
      color:var(--navy);
      font-size:30px;
      font-weight:800;
      line-height:1.12;
      letter-spacing:-.4px;
    }

    .muted{
      color:#5f6b7a !important;
      opacity:1 !important;
      line-height:1.8;
    }

    .btn{
      display:inline-flex;
      align-items:center;
      justify-content:center;
      gap:8px;
      padding:12px 18px;
      border-radius:14px;
      border:1px solid rgba(10,46,93,.16);
      background:#fff;
      color:var(--navy);
      text-decoration:none;
      cursor:pointer;
      font-size:14px;
      font-weight:800;
      transition:transform .18s ease, box-shadow .18s ease, background .18s ease, color .18s ease, border-color .18s ease;
      box-shadow:none;
    }

    .btn:hover{
      transform:translateY(-2px);
      box-shadow:0 12px 24px rgba(0,0,0,.08);
    }

    .btn.primary{
      background:var(--navy);
      color:#fff;
      border-color:var(--navy);
    }

    .btn.primary:hover{
      background:var(--navyHover);
      border-color:var(--navyHover);
      color:#fff;
    }

    .btn.ghost{
      background:#fff;
      color:var(--navy);
      border-color:rgba(10,46,93,.18);
    }

    .btn.ghost:hover{
      background:var(--yellow);
      color:#111;
      border-color:var(--yellow);
    }

    .btn.danger{
      background:#fff;
      color:var(--danger);
      border-color:rgba(192,57,43,.22);
    }

    .btn.danger:hover{
      background:var(--danger);
      color:#fff;
      border-color:var(--danger);
    }

    .input,
    select.input,
    textarea,
    input[type="text"],
    input[type="email"],
    input[type="number"]{
      width:100%;
      min-height:48px;
      padding:12px 14px;
      border:1px solid rgba(10,46,93,.14);
      border-radius:14px;
      background:#fff;
      color:var(--text);
      font-family:"Poppins", sans-serif;
      font-size:14px;
      transition:border-color .18s ease, box-shadow .18s ease;
      outline:none;
    }

    .input:focus,
    select.input:focus,
    textarea:focus,
    input[type="text"]:focus,
    input[type="email"]:focus,
    input[type="number"]:focus{
      border-color:rgba(10,46,93,.35);
      box-shadow:0 0 0 4px rgba(10,46,93,.08);
    }

    .list{
      display:flex;
      flex-direction:column;
      gap:12px !important;
    }

    .item{
      display:flex;
      align-items:flex-start;
      justify-content:space-between;
      gap:14px;
      flex-wrap:wrap;
      background:#fff;
      border:1px solid rgba(10,46,93,.08);
      border-radius:20px;
      padding:16px 18px;
      box-shadow:0 8px 24px rgba(0,0,0,.04);
    }

    .item b{
      color:#111;
      font-weight:800;
    }

    .badge{
      display:inline-flex;
      align-items:center;
      justify-content:center;
      min-height:34px;
      padding:7px 12px;
      border-radius:999px;
      background:rgba(10,46,93,.06);
      border:1px solid rgba(10,46,93,.12);
      color:var(--navy);
      font-size:12px;
      font-weight:800;
      white-space:nowrap;
    }

    .badge.ok{
      background:rgba(255,194,74,.18);
      border-color:rgba(255,194,74,.48);
      color:#7c5600;
    }

    hr{
      border:none;
      border-top:1px solid rgba(10,46,93,.12);
      margin:18px 0 !important;
      opacity:1 !important;
    }

    #aiMsg{
      font-size:14px;
      line-height:1.8;
      color:#5f6b7a;
    }

    #roleSelect{
      background:#fff;
    }

    label{
      font-family:"Poppins", sans-serif;
      color:#4b5a6f;
    }

    input[type="checkbox"]{
      accent-color:var(--navy);
      width:16px;
      height:16px;
    }

    @media (max-width: 900px){
      .container{
        width:min(94vw, var(--container));
        padding:20px 0 34px;
      }

      .topbar{
        padding:16px;
      }

      .topbar h1{
        font-size:30px;
      }

      .card h2{
        font-size:24px;
      }

      .row{
        gap:14px;
      }

      .item{
        padding:14px;
      }
    }

    @media (max-width: 640px){
      .topbar{
        align-items:flex-start;
      }

      .btn{
        width:100%;
      }

      .row[style*="align-items:center"] .btn,
      .row[style*="align-items:center"] .input,
      .row[style*="align-items:center"] select{
        width:100%;
        max-width:none !important;
      }
    }
    /* ================= Header (copied verbatim from student-dashboard.php
       nav header, trimmed to admin-only elements: logo + lang switch +
       logout — no My Page/Phases/Courses/Subscriptions/avatar/coins). ===== */
    .nav-wrap{
      position: fixed;
      top:0; left:0; right:0;
      z-index:9999;
      padding: 18px 22px;
      transition: background .25s ease, box-shadow .25s ease, padding .25s ease;
      background: transparent;
    }

    .nav-wrap.scrolled{
      background: rgba(255,255,255,.92);
      backdrop-filter: blur(10px);
      box-shadow: var(--shadow);
      padding: 12px 22px;
    }

    .nav{
      max-width: var(--container);
      margin: 0 auto;
      display:grid;
      grid-template-columns: 190px minmax(0, 1fr) 250px;
      align-items:center;
      gap:16px;
    }

    .nav-center{
      display:flex;
      align-items:center;
      justify-content:center;
      gap:18px;
      min-width:0;
    }

    .nav-right{
      display:flex;
      align-items:center;
      justify-content:flex-end;
      gap:14px;
      min-width:0;
    }

    .logo{
      font-family:"Montserrat", sans-serif;
      font-weight:800;
      font-size: 28px;
      letter-spacing:.5px;
      color:var(--navy);
      text-decoration:none;
      user-select:none;
    }

    .nav-spacer{display:none}

    .nav-links{
      display:flex;
      align-items:center;
      gap:18px;
      margin:0;
      padding:0;
      list-style:none;
      justify-content:center;
    }

    .nav-links a{
      position:relative;
      text-decoration:none;
      color:#111;
      font-weight:500;
      font-size:15px;
      padding:10px 14px;
      border-radius: var(--radius);
      transition: color .2s ease, transform .2s ease, background .2s ease, font-weight .2s ease;
      white-space:nowrap;
    }

    .nav-links > li > a:hover{
      color: var(--yellow);
      transform: translateY(-2px);
      font-weight:700;
    }

    .nav-logout{
      border: 1px solid rgba(10,46,93,.25);
      font-weight: 700;
      background: transparent;
      cursor:pointer;
    }

    .nav-logout:hover{
      background: var(--navy);
      color:#fff !important;
    }

    .progress{
      position:absolute;
      top:0; left:0;
      height:3px;
      width:100%;
      opacity:0;
      transition: opacity .25s ease;
      background: transparent;
    }
    .nav-wrap.scrolled .progress{ opacity:1; }
    .progress > div{
      height:100%;
      width:0%;
      background: var(--navy);
      transition: width .08s linear;
    }

    @media (max-width: 1180px){
      .nav{
        grid-template-columns: 150px minmax(0, 1fr) 210px;
        gap:12px;
      }

      .nav-center{ gap:12px; }
      .nav-links{ gap:10px; }
      .nav-links a{ padding:10px 10px; font-size:14px; }
      .lang-switch{ width:90px; }
    }

    .lang-dropdown{
      position:relative;
      display:inline-flex;
      align-items:center;
      justify-content:center;
    }

    .lang-switch{
      position:relative;
      width:86px;
      height:46px;
      border-radius:999px;
      background:linear-gradient(180deg, #f4f6fa 0%, #e9edf3 100%);
      border:1px solid rgba(10,46,93,.10);
      box-shadow:
        inset 0 2px 4px rgba(255,255,255,.75),
        0 8px 18px rgba(15,23,42,.06);
      display:flex;
      align-items:center;
      justify-content:space-between;
      padding:5px;
      overflow:hidden;
    }

    .lang-switch-thumb{
      position:absolute;
      top:5px;
      left:5px;
      width:36px;
      height:36px;
      border-radius:50%;
      box-shadow:
        0 8px 18px rgba(10,46,93,.28),
        inset 0 1px 0 rgba(255,255,255,.20);
      transition:left .28s ease, right .28s ease, transform .28s ease;
      z-index:1;
    }

    .lang-switch.is-ar .lang-switch-thumb{
      left:45px;
    }

    .lang-option{
      position:relative;
      z-index:2;
      width:36px;
      height:36px;
      border:none;
      background:transparent;
      border-radius:50%;
      display:flex;
      align-items:center;
      justify-content:center;
      padding:0;
      cursor:pointer;
      font-family:"Montserrat", sans-serif;
      font-size:14px;
      font-weight:800;
      letter-spacing:.2px;
      color:rgba(10,46,93,.42);
      transition:color .22s ease, transform .18s ease;
    }

    .lang-option:hover{
      transform:scale(1.04);
    }

    .lang-option.active{
      color:#fff;
      background: #0A2E5D;
      font-weight: 800;
    }

    .lang-switch:not(.is-ar) #langOptionAr{
      color:rgba(10,46,93,.42);
    }

    .lang-switch.is-ar #langOptionEn{
      color:rgba(10,46,93,.42);
    }

    @media (max-width: 640px){
      .lang-switch{
        width:82px;
        height:44px;
      }

      .lang-switch-thumb{
        width:34px;
        height:34px;
      }

      .lang-switch.is-ar .lang-switch-thumb{
        left:43px;
      }

      .lang-option{
        width:34px;
        height:34px;
        font-size:13px;
      }
    }

/* ================= Redesign additions (site header, welcome banner,
   stat tiles, tab bar, forms, management table) — purely visual, no
   functional/API changes. Existing .card/.btn/.badge/.input rules above
   are kept and reused everywhere they already applied. ================= */

.welcome-banner{
  display:flex;
  align-items:center;
  justify-content:space-between;
  gap:16px;
  flex-wrap:wrap;
}

.welcome-banner h1{
  margin:0 0 6px 0;
  color:var(--navy);
  font-size:32px;
  font-weight:800;
  line-height:1.12;
  letter-spacing:-.5px;
}

.welcome-banner .muted{
  font-size:14px;
}

.welcome-deco{
  width:56px;
  height:56px;
  border-radius:16px;
  background:rgba(10,46,93,.06);
  color:var(--navy);
  display:flex;
  align-items:center;
  justify-content:center;
  flex-shrink:0;
}

.section-head{
  display:flex;
  align-items:flex-start;
  gap:12px;
  margin-bottom:4px;
}

.section-icon{
  width:38px;
  height:38px;
  border-radius:12px;
  background:rgba(10,46,93,.07);
  color:var(--navy);
  display:flex;
  align-items:center;
  justify-content:center;
  flex-shrink:0;
}

.section-icon svg{ width:19px; height:19px; }

.section-head-text h2{ margin:0; }
.section-head-text .muted{ margin-top:2px; font-size:13px; }

.stat-mini-grid{
  display:grid;
  grid-template-columns:repeat(auto-fit, minmax(150px, 1fr));
  gap:10px;
  margin-top:14px;
}

.stat-mini{
  display:flex;
  align-items:center;
  gap:10px;
  background:rgba(10,46,93,.03);
  border:1px solid var(--line);
  border-radius:14px;
  padding:10px 12px;
}

.stat-mini-icon{
  width:34px;
  height:34px;
  border-radius:10px;
  display:flex;
  align-items:center;
  justify-content:center;
  flex-shrink:0;
  background:rgba(10,46,93,.08);
  color:var(--navy);
}
.stat-mini-icon svg{ width:17px; height:17px; }
.stat-mini.c2 .stat-mini-icon{ background:rgba(255,194,74,.22); color:#8a5b00; }
.stat-mini.c3 .stat-mini-icon{ background:rgba(31,143,95,.12); color:var(--success); }
.stat-mini.c4 .stat-mini-icon{ background:rgba(192,57,43,.10); color:var(--danger); }

.stat-mini-num{ font-family:"Montserrat",sans-serif; font-weight:800; font-size:16px; color:var(--navy); line-height:1.2; }
.stat-mini-label{ font-size:11.5px; color:#5f6b7a; }

.tab-bar{
  display:flex;
  gap:8px;
  flex-wrap:wrap;
  margin-top:14px;
}

.tab-btn{
  display:inline-flex;
  align-items:center;
  gap:7px;
  padding:10px 16px;
  border-radius:12px;
  border:1px solid var(--line);
  background:#fff;
  color:var(--navy);
  font-family:"Montserrat",sans-serif;
  font-size:13px;
  font-weight:700;
  cursor:pointer;
  transition:background .15s ease, color .15s ease, border-color .15s ease;
}
.tab-btn svg{ width:15px; height:15px; flex-shrink:0; }
.tab-btn:hover{ border-color:rgba(10,46,93,.3); }
.tab-btn.active{
  background:var(--navy);
  border-color:var(--navy);
  color:#fff;
}

.form-grid-2col{
  display:grid;
  grid-template-columns:1fr 1fr;
  gap:16px;
  margin-top:14px;
  align-items:end;
}

.form-field label{
  display:block;
  font-size:12.5px;
  font-weight:700;
  color:var(--navy);
  margin-bottom:6px;
}

.file-input-wrap{
  display:flex;
  align-items:center;
  gap:8px;
  border:1px solid rgba(10,46,93,.14);
  border-radius:14px;
  background:#fff;
  padding:8px 12px;
  min-height:48px;
}
.file-input-wrap svg{ width:16px; height:16px; color:var(--navy); flex-shrink:0; }
.file-input-wrap input[type="file"]{
  border:none;
  padding:0;
  min-height:auto;
  font-size:13px;
}

.mgmt-table{
  width:100%;
  border-collapse:collapse;
  margin-top:14px;
  font-size:13.5px;
}
.mgmt-table thead th{
  text-align:left;
  padding:10px 8px;
  border-bottom:1px solid var(--line);
  color:#5f6b7a;
  font-size:11.5px;
  font-weight:800;
  text-transform:uppercase;
  letter-spacing:.4px;
}
.mgmt-table tbody td{
  padding:12px 8px;
  border-bottom:1px solid rgba(10,46,93,.06);
  vertical-align:middle;
}
.mgmt-table tbody tr:last-child td{ border-bottom:none; }
.mgmt-table tbody tr:hover{ background:rgba(10,46,93,.02); }

.company-cell{ display:flex; align-items:center; gap:10px; }
.avatar-circle{
  width:32px;
  height:32px;
  border-radius:50%;
  background:var(--navy);
  color:#fff;
  display:flex;
  align-items:center;
  justify-content:center;
  font-family:"Montserrat",sans-serif;
  font-weight:800;
  font-size:13px;
  flex-shrink:0;
  text-transform:uppercase;
}

.status-pill{
  display:inline-flex;
  align-items:center;
  padding:4px 11px;
  border-radius:999px;
  font-size:11px;
  font-weight:800;
  text-transform:capitalize;
  background:rgba(31,143,95,.12);
  color:var(--success);
}
.status-pill.inactive, .status-pill.suspended{
  background:rgba(0,0,0,.06);
  color:#5f6b7a;
}
.status-pill.pending{
  background:rgba(255,194,74,.22);
  color:#8a5b00;
}

.icon-btn-danger{
  display:inline-flex;
  align-items:center;
  justify-content:center;
  width:34px;
  height:34px;
  border-radius:10px;
  border:1px solid rgba(192,57,43,.22);
  background:#fff;
  color:var(--danger);
  cursor:pointer;
  transition:background .15s ease, color .15s ease;
}
.icon-btn-danger svg{ width:15px; height:15px; }
.icon-btn-danger:hover{ background:var(--danger); color:#fff; }
.icon-btn-danger:disabled{ opacity:.5; cursor:default; }

@media (max-width: 720px){
  .welcome-banner .welcome-deco{ display:none; }
  .form-grid-2col{ grid-template-columns:1fr; }
  .mgmt-table{ font-size:12.5px; }
  .mgmt-table thead{ display:none; }
  .mgmt-table tbody tr{ display:block; padding:10px 0; border-bottom:1px solid var(--line); }
  .mgmt-table tbody td{ display:flex; justify-content:space-between; align-items:center; border-bottom:none; padding:4px 4px; }
  .mgmt-table tbody td:first-child{ padding-top:6px; }
}
  </style>
</head>
<body style="display:block">
  <header class="nav-wrap" id="navWrap">
    <div class="progress"><div id="progressBar"></div></div>
    <nav class="nav">
      <a class="logo" href="dashboard.php">QOYN</a>
      <div class="nav-center">
        <div class="lang-dropdown" id="langDropdown">
          <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
            <span class="lang-switch-thumb" id="langSwitchThumb"></span>
            <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
            <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
          </div>
          <span id="currentLangText" style="display:none;">English</span>
          <button id="langTrigger" type="button" style="display:none;"></button>
          <div id="langMenu" style="display:none;"></div>
        </div>
        <ul class="nav-links" id="navLinks">
          <li><a href="#" id="logoutBtn" class="nav-logout" data-i18n="logout">Logout</a></li>
        </ul>
      </div>
      <div class="nav-right"></div>
    </nav>
  </header>
  <div class="container">
    <div class="card welcome-banner">
  <div>
    <h1 data-i18n="admin_dashboard_heading">Admin Dashboard</h1>
    <div class="muted">
      <span data-i18n="welcome_admin">Welcome</span>
      <?php echo htmlspecialchars($_SESSION["name"] ?? ""); ?>
    </div>
  </div>
  <div class="welcome-deco" aria-hidden="true">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
  </div>
</div>

    <div class="row" style="margin-top:14px">
      <div class="col">
        <div class="card" style="padding:18px">
          <div class="section-head">
            <div class="section-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg></div>
            <div class="section-head-text"><h2 data-i18n="platform_summary">Platform Summary</h2></div>
          </div>
          <div class="stat-mini-grid" id="statsGrid">
            <div class="stat-mini c1">
              <div class="stat-mini-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M14 9h4a2 2 0 0 1 2 2v10"/><path d="M9 7h.01M9 11h.01M9 15h.01"/></svg></div>
              <div><div class="stat-mini-num" id="statCompanies">—</div><div class="stat-mini-label">Companies</div></div>
            </div>
            <div class="stat-mini c2">
              <div class="stat-mini-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 10 12 5 2 10l10 5 10-5Z"/><path d="M6 12v5c0 1.5 2.5 3 6 3s6-1.5 6-3v-5"/></svg></div>
              <div><div class="stat-mini-num" id="statStudents">—</div><div class="stat-mini-label">Students</div></div>
            </div>
            <div class="stat-mini c3">
              <div class="stat-mini-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M9 9h6M9 13h4"/></svg></div>
              <div><div class="stat-mini-num" id="statPlaylists">—</div><div class="stat-mini-label">Playlists</div></div>
            </div>
            <div class="stat-mini c4">
              <div class="stat-mini-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 6a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6Z"/><path d="m17 9 4-2v10l-4-2"/></svg></div>
              <div><div class="stat-mini-num" id="statVideos">—</div><div class="stat-mini-label">Videos</div></div>
            </div>
          </div>

<div class="tab-bar">
  <button class="tab-btn" id="tabPartners" data-i18n="companies"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M14 9h4a2 2 0 0 1 2 2v10"/></svg>Companies</button>
  <button class="tab-btn" id="tabStudents" data-i18n="students"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.5-7 8-7s8 3 8 7"/></svg>Students</button>
  <button class="tab-btn" id="tabOffers" data-i18n="company_paths"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 21V8l8-5 8 5v13"/><path d="M9 21v-6h6v6"/></svg>Company Paths</button>
  <button class="tab-btn" id="tabContent"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M8 14h4"/></svg>Site Content</button>
  <button class="tab-btn" id="tabCourses"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/></svg>Courses</button>
  <button class="tab-btn" id="tabRoles"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1v18"/></svg>Career Roles</button>
  <button class="tab-btn" id="tabSkills"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 18h6M10 21h4M12 2a7 7 0 0 0-4 12.7c.6.5 1 1.2 1 2.05V17h6v-.25c0-.85.4-1.55 1-2.05A7 7 0 0 0 12 2Z"/></svg>Skills</button>
</div>
        </div>
      </div>
    </div>

    <hr style="opacity:.25;margin:14px 0">

    <div class="row" style="gap:10px;align-items:center">
      <select class="input" id="roleSelect" style="max-width:260px">
        <option value="ml_engineer">Machine Learning Engineer</option>
        <option value="algorithm_engineer">Algorithm Engineer</option>
        <option value="fullstack">Full Stack Developer</option>
        <option value="pentester">Penetration Tester</option>
      </select>

      <button class="btn primary" id="btnPreviewAi" data-i18n="preview_ai">Preview AI</button>
<button class="btn primary" id="btnCreateAiPath" data-i18n="create_path">Create Path</button>
    </div>

    <div class="muted" id="aiMsg" style="min-height:22px;margin-top:10px"></div>
    <div id="aiPreviewBox" class="list" style="margin-top:10px;gap:10px"></div>

    <!-- ===== الشركات ===== -->
    <div class="row" style="margin-top:14px" id="partnersBox" hidden>
      <div class="col">
        <div class="card" style="padding:18px">
          <div class="section-head">
            <div class="section-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 16V8m0 0-3 3m3-3 3 3"/><path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg></div>
            <div class="section-head-text">
              <h2>Company Profile AI Import</h2>
              <div class="muted">Enter an existing company's exact email and upload its full profile PDF — AI extracts and saves a structured profile directly to that company's account.</div>
            </div>
          </div>
          <form id="companyPdfImportForm">
            <div class="form-grid-2col">
              <div class="form-field">
                <label for="companyPdfImportEmail">Company Email</label>
                <input class="input" type="email" id="companyPdfImportEmail" required placeholder="company@example.com">
              </div>
              <div class="form-field">
                <label for="companyPdfImportFile">Company Profile PDF</label>
                <div class="file-input-wrap">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M17 21H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7l5 5v11a2 2 0 0 1-2 2Z"/></svg>
                  <input type="file" id="companyPdfImportFile" accept="application/pdf" required>
                </div>
              </div>
            </div>
            <button type="submit" id="companyPdfImportBtn" class="btn primary" style="margin-top:14px; white-space:nowrap;">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 19V6M5 12l7-7 7 7"/></svg>
              <span id="companyPdfImportBtnLabel">Upload &amp; Analyze</span>
            </button>
          </form>
          <div id="companyPdfImportResult" style="margin-top:12px"></div>
        </div>
        <div class="card" style="padding:18px; margin-top:14px">
          <div class="section-head">
            <div class="section-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M14 9h4a2 2 0 0 1 2 2v10"/><path d="M9 7h.01M9 11h.01M9 15h.01"/></svg></div>
            <div class="section-head-text">
              <h2>Manage Companies</h2>
              <div class="muted">All registered companies. Deleting a company permanently removes its account and all data belonging exclusively to it — this cannot be undone.</div>
            </div>
          </div>
          <table class="mgmt-table">
            <thead>
              <tr>
                <th>Company Name</th>
                <th>Email</th>
                <th>Status</th>
                <th></th>
              </tr>
            </thead>
            <tbody id="manageCompaniesBody"></tbody>
          </table>
          <div id="manageCompaniesEmpty" class="muted" style="margin-top:10px; display:none;">No companies registered yet.</div>
          <div id="manageCompaniesResult" style="margin-top:10px"></div>
        </div>
        <div class="card" style="padding:18px; margin-top:14px">
          <div class="section-head">
            <div class="section-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M9 9h6M9 13h4"/></svg></div>
            <div class="section-head-text">
              <h2 data-i18n="companies">Companies</h2>
              <div class="muted" data-i18n="click_company_show_playlists">Click a company to view playlists and then videos</div>
            </div>
          </div>
          <div id="partnersList" class="list" style="margin-top:12px; gap:10px"></div>
        </div>
      </div>
    </div>

    <!-- ===== الطلاب ===== -->
    <div class="row" style="margin-top:14px" id="studentsBox" hidden>
      <div class="col">
        <div class="card" style="padding:14px">
          <h2 data-i18n="students">Students</h2>
<div class="muted" data-i18n="students_major_coins">All students + major + coins</div>
          <div id="studentsList" class="list" style="margin-top:12px; gap:10px"></div>
        </div>

        <div class="card" style="padding:14px; margin-top:14px">
          <h2>Manage Student Coins</h2>
          <div class="muted">Set a student's coin balance (users.coins). Their phase follows automatically from the existing coin thresholds.</div>
          <div id="studentCoinsList" class="list" style="margin-top:12px; gap:10px"></div>
        </div>
      </div>
    </div>

  </div>

  <!-- ===== المسارات للشركات ===== -->
  <div class="row" style="margin-top:14px">
    <div class="container" id="offersBox" hidden style="padding-top:0">
      <div class="col">
        <div class="card" style="padding:14px">
          <h2 data-i18n="offer_paths_to_companies">Offer Paths to Companies</h2>
<div class="muted" data-i18n="open_company_toggle_paths">Open a company, then enable/disable the paths you want for it</div>
          <div id="offersCompaniesList" class="list" style="margin-top:12px; gap:10px"></div>
        </div>
      </div>
    </div>
  </div>

  <!-- ===== Site Content (CMS) ===== -->
  <div class="row" style="margin-top:14px">
    <div class="container" id="contentBox" hidden style="padding-top:0">
      <div class="col">
        <div class="card" style="padding:14px">
          <h2>Site Content</h2>
          <div class="muted">Edit page titles, text, footer copy and images shown on the live site. Nothing here duplicates content that lives elsewhere (courses, career roles, skills) &mdash; use those tabs for that.</div>
          <div style="margin-top:12px">
            <button class="btn primary" id="btnAddContent">+ Add Content Block</button>
          </div>
          <div id="contentEditForm" style="display:none;margin-top:14px"></div>
          <div id="contentList" class="list" style="margin-top:14px; gap:10px"></div>
        </div>
      </div>
    </div>
  </div>

  <!-- ===== Courses ===== -->
  <div class="row" style="margin-top:14px">
    <div class="container" id="coursesBox" hidden style="padding-top:0">
      <div class="col">
        <div class="card" style="padding:14px">
          <h2>Courses</h2>
          <div class="muted">Manage the courses students browse (course.php). Each course can contain trainings, each training can contain videos.</div>
          <div style="margin-top:12px">
            <button class="btn primary" id="btnAddCourse">+ Add Course</button>
          </div>
          <div id="courseEditForm" style="display:none;margin-top:14px"></div>
          <div id="coursesList" class="list" style="margin-top:14px; gap:10px"></div>
        </div>
      </div>
    </div>
  </div>

  <!-- ===== Career Roles ===== -->
  <div class="row" style="margin-top:14px">
    <div class="container" id="rolesBox" hidden style="padding-top:0">
      <div class="col">
        <div class="card" style="padding:14px">
          <h2>Career Roles</h2>
          <div class="muted">These are the career interests students choose from and the AI recommends against. Changes are live immediately.</div>
          <div style="margin-top:12px">
            <button class="btn primary" id="btnAddRole">+ Add Career Role</button>
          </div>
          <div id="roleEditForm" style="display:none;margin-top:14px"></div>
          <div id="rolesList" class="list" style="margin-top:14px; gap:10px"></div>
        </div>
      </div>
    </div>
  </div>

  <!-- ===== Skills ===== -->
  <div class="row" style="margin-top:14px">
    <div class="container" id="skillsBox" hidden style="padding-top:0">
      <div class="col">
        <div class="card" style="padding:14px">
          <h2>Skills</h2>
          <div class="muted">The shared skills catalog students search when building their profile.</div>
          <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px;align-items:center">
            <input class="input" id="skillsSearchInput" placeholder="Search skills..." style="max-width:280px">
            <button class="btn ghost" id="btnSkillsSearch">Search</button>
            <button class="btn primary" id="btnAddSkill" style="margin-left:auto">+ Add Skill</button>
          </div>
          <div id="skillEditForm" style="display:none;margin-top:14px"></div>
          <div id="skillsList" class="list" style="margin-top:14px; gap:10px"></div>
          <div style="display:flex;gap:10px;margin-top:14px;align-items:center">
            <button class="btn ghost" id="skillsPrevPage">&larr; Prev</button>
            <span class="muted" id="skillsPageInfo"></span>
            <button class="btn ghost" id="skillsNextPage">Next &rarr;</button>
          </div>
        </div>
      </div>
    </div>
  </div>

<script>
const API = "/utbn-backend/api";

function el(tag, cls){
  const x = document.createElement(tag);
  if (cls) x.className = cls;
  return x;
}

// Security hardening (QOYN Security Audit - Finding C5): HTML-escaping
// helper for user/partner-controlled text rendered via innerHTML below.
// Same implementation already used in student_chat.php/company_dashboard.php.
function esc(str){
  return String(str ?? "")
    .replace(/&/g,"&amp;")
    .replace(/</g,"&lt;")
    .replace(/>/g,"&gt;")
    .replace(/"/g,"&quot;")
    .replace(/'/g,"&#39;");
}

async function getJson(url){
  const r = await fetch(url, { credentials:"include" });

  // اقرأ النص أولاً عشان لو رجع HTML نعرف
  const text = await r.text();
  let j = {};
  try { j = JSON.parse(text); } catch(e) {
    console.error("Non-JSON response from:", url, "status:", r.status, "body:", text.slice(0,200));
    throw { ok:false, error:"NON_JSON", status:r.status, url };
  }

  if(!r.ok || !j.ok){
    console.error("API error:", url, "status:", r.status, "json:", j);
    throw j;
  }
  return j;
}

/* ✅✅ FIX: لازم تكون global عشان onclick يشتغل */
window.showAiStats = async function(studentId, name){
  try{
    const j = await getJson(`${API}/admin_ai_predict_level.php?student_id=${studentId}&n=20`);

    if(!j || !j.ok){
      alert("تعذر جلب AI stats");
      return;
    }
    if(j.reason === "NOT_ENOUGH_DATA"){
      alert(`AI Stats (${name})\nبدنا بيانات أكثر: ${j.have} من ${j.need}`);
      return;
    }

    const f = j.features || {};
    const lvl = j.level || "unknown";
    const ready = !!j.phase_ready;

    const lvlAr = (lvl==="beginner")?"مبتدئ"
               : (lvl==="intermediate")?"متوسط"
               : (lvl==="advanced")?"متقدم"
               : lvl;

    const msg =
`AI Stats (${name})
Model: ${j.model_version || "-"}

Level: ${lvlAr}
Ready: ${ready ? "جاهز ✅" : "غير جاهز ❌"}

Attempts: ${Math.round(Number(f.n||0))}
Avg Score: ${Math.round(Number(f.avg_score||0))}%
Avg Watch: ${Math.round(Number(f.avg_watch||0)*100)}%
Avg Time: ${Math.round(Number(f.avg_time||0))}s
Avg Difficulty: ${Math.round(Number(f.avg_difficulty||0)*100)/100}
Hard Avg Score: ${Math.round(Number(f.hard_avg_score||0))}%`;

    alert(msg);
  }catch(e){
    alert("تعذر جلب AI stats");
  }
};

async function loadStats(){
  const s = await getJson(`${API}/admin_stats.php`);
  const fmt = (n) => Number(n ?? 0).toLocaleString();
  statCompanies.textContent = fmt(s.total_partners);
  statStudents.textContent = fmt(s.total_students);
  statPlaylists.textContent = fmt(s.total_playlists);
  statVideos.textContent = fmt(s.total_videos);
}

async function loadPartners(){
  partnersList.innerHTML = "جارٍ التحميل...";
  const r = await getJson(`${API}/admin_partners.php`);
  partnersList.innerHTML = "";

  for(const p of r.items){
    const row = el("div","item");
    row.style.flexDirection="column";
    row.style.alignItems="stretch";

    row.innerHTML = `
      <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center">
        <div>
          <div><b>#${p.partner_user_id} - ${esc(p.company_name)}</b></div>
          <div class="muted">${esc(p.email)} ${p.partner_type ? " | " + esc(p.partner_type) : ""}</div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
          <span class="badge ok">Playlists: ${p.playlists_count}</span>
          <span class="badge">Videos: ${p.videos_count}</span>
          <button class="btn primary">عرض القوائم</button>
        </div>
      </div>
      <div class="list" style="margin-top:10px;display:none;gap:10px"></div>
    `;

    const btn = row.querySelector("button");
    const box = row.querySelector(".list");

    btn.onclick = async ()=>{
      if(box.style.display === "block"){
        box.style.display="none";
        btn.textContent="عرض القوائم";
        return;
      }
      btn.textContent="جارٍ التحميل...";
      const pls = await getJson(`${API}/admin_partner_playlists.php?partner_user_id=${p.partner_user_id}`);
      box.innerHTML = "";
      box.style.display="block";
      btn.textContent="إخفاء القوائم";

      for(const pl of pls.items){
        const plRow = el("div","item");
        plRow.style.flexDirection="column";
        plRow.style.alignItems="stretch";
        plRow.innerHTML = `
          <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center">
            <div>
              <div><b>Playlist #${pl.id} - ${esc(pl.name)}</b></div>
              <div class="muted">${pl.created_at}</div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
              <span class="badge ok">Videos: ${pl.videos_count}</span>
              <span class="badge">Viewers: ${pl.viewers_count}</span>
              <button class="btn ghost">عرض الفيديوهات</button>
            </div>
          </div>
          <div class="list" style="margin-top:10px;display:none;gap:10px"></div>
        `;

        const vb = plRow.querySelector(".list");
        const vbtn = plRow.querySelector("button");

        vbtn.onclick = async ()=>{
          if(vb.style.display==="block"){
            vb.style.display="none";
            vbtn.textContent="عرض الفيديوهات";
            return;
          }
          vbtn.textContent="جارٍ التحميل...";
          const vids = await getJson(`${API}/admin_playlist_videos.php?playlist_id=${pl.id}`);
          vb.innerHTML = "";
          vb.style.display="block";
          vbtn.textContent="إخفاء الفيديوهات";

          for(const v of vids.items){
            const vRow = el("div","item");
            vRow.innerHTML = `
              <div style="flex:1">
                <div><b>Video #${v.id} - ${esc(v.title)}</b></div>
                <div class="muted">${v.created_at} | ${v.duration_seconds}s</div>
              </div>
              <div style="display:flex;gap:8px;flex-wrap:wrap">
                <span class="badge ok">Viewers: ${v.viewers_count}</span>
                <span class="badge">Completed: ${v.completed_sum}</span>
              </div>
            `;
            vb.appendChild(vRow);
          }
        };

        box.appendChild(plRow);
      }
    };

    partnersList.appendChild(row);
  }
}

async function loadStudents(){
  studentsList.innerHTML = "جارٍ التحميل...";
  const r = await getJson(`${API}/admin_students.php`);
  studentsList.innerHTML = "";

  for(const s of r.items){
    const row = el("div","item");
    // Security hardening (QOYN Security Audit - Finding H1, same class as
    // student_chat.php/company_chat.php): this used to backslash-escape
    // only single quotes and interpolate the result into onclick="..." as
    // a JS string literal -- but full_name is only length-checked
    // server-side (api/signup.php), so a literal `"` in it would close the
    // onclick attribute itself early, letting the rest of full_name inject
    // arbitrary attributes/markup into this row. data-* attributes are
    // never re-interpreted as code -- see the delegated click listener
    // below (mirrors threadsBox's listener in student_chat.php).
    row.dataset.studentId = String(s.id);
    row.dataset.studentName = s.full_name || "";
    row.innerHTML = `
      <div style="flex:1">
        <div><b>#${s.id} - ${esc(s.full_name)}</b></div>
        <div class="muted">${esc(s.email)}</div>
        <div class="muted">التخصص: <b>${esc(s.major_text) || "-"}</b></div>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <span class="badge ok">${s.coins_total} coin</span>
        <button class="btn ghost ai-stats-btn" style="margin-right:8px">AI Stats</button>
      </div>
    `;
    studentsList.appendChild(row);
  }
  renderStudentCoins(r.items);
}

// Display only: the same thresholds the student-facing dashboard applies
// to users.coins (index.php: isPhase2 = total >= 10000, isPhase3 = total
// >= 20000). Phase is never stored or overridden here.
function studentPhaseFromCoins(coins){ return coins >= 20000 ? 3 : (coins >= 10000 ? 2 : 1); }

function renderStudentCoins(items){
  const list = document.getElementById("studentCoinsList");
  list.innerHTML = "";
  for(const s of items){
    const row = el("div","item");
    row.innerHTML = `
      <div style="flex:1; min-width:200px">
        <div><b>${esc(s.full_name)}</b></div>
        <div class="muted">${esc(s.email)}</div>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <span class="badge ok"><span class="scCoins"></span> coins</span>
        <span class="badge">Phase <span class="scPhase"></span></span>
        <input class="input scInput" type="number" min="0" step="1" style="width:130px" aria-label="New coin balance">
        <button class="btn scSave" type="button">Save</button>
        <span class="muted scMsg"></span>
      </div>
    `;
    const coinsEl = row.querySelector(".scCoins"), phaseEl = row.querySelector(".scPhase");
    const input = row.querySelector(".scInput"), btn = row.querySelector(".scSave"), msg = row.querySelector(".scMsg");
    const show = (c) => { coinsEl.textContent = c; phaseEl.textContent = studentPhaseFromCoins(c); input.value = c; };
    show(s.coins);

    btn.onclick = async () => {
      const v = input.value.trim();
      if(!/^\d+$/.test(v) || Number(v) > 2147483647){ msg.textContent = "Enter a whole number of 0 or more."; return; }
      btn.disabled = true; msg.textContent = "Saving...";
      try{
        const j = await postForm(`${API}/admin_student_coins_update.php`, { student_id: s.id, coins: v });
        s.coins = j.coins;
        show(j.coins);
        msg.textContent = "Saved";
      }catch(e){
        msg.textContent = (e && e.error) ? `Save failed (${e.error})` : "Save failed.";
      }finally{
        btn.disabled = false;
      }
    };
    list.appendChild(row);
  }
}

async function loadOffersCompanies(){
  offersCompaniesList.innerHTML = "جارٍ التحميل...";
  const r = await getJson(`${API}/admin_partners.php`);
  offersCompaniesList.innerHTML = "";

  for(const p of r.items){
    const row = el("div","item");
    row.style.flexDirection="column";
    row.style.alignItems="stretch";

    row.innerHTML = `
      <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center">
        <div>
          <div><b>#${p.partner_user_id} - ${esc(p.company_name)}</b></div>
          <div class="muted">${esc(p.email)}</div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
          <button class="btn primary">إدارة المسارات</button>
        </div>
      </div>
      <div class="list" style="margin-top:10px;display:none;gap:10px"></div>
    `;

    const btn = row.querySelector("button");
    const box = row.querySelector(".list");

    btn.onclick = async ()=>{
      if(box.style.display === "block"){
        box.style.display="none";
        btn.textContent="إدارة المسارات";
        return;
      }

      btn.textContent="جارٍ التحميل...";
      box.innerHTML = "";
      box.style.display="block";

      const pathsRes = await getJson(`${API}/admin_learning_paths.php`);
      const offersRes = await getJson(`${API}/admin_company_offers_get.php?company_id=${p.partner_id || p.partner_user_id}`);
      const activeSet = new Set((offersRes.active_path_ids || []).map(x => Number(x)));

      btn.textContent="إخفاء المسارات";

      for(const path of (pathsRes.items || [])){
        const item = el("div","item");
        item.style.alignItems="center";
        item.style.justifyContent="space-between";
        item.style.gap="10px";

        const isActive = activeSet.has(Number(path.id));
        const pub = Number(path.is_published) === 1;

        item.innerHTML = `
          <div style="flex:1">
            <div><b>#${path.id} - ${path.title}</b></div>
            <div class="muted">role_key: <b>${path.role_key}</b> ${path.role_name ? " | " + path.role_name : ""}</div>
          </div>

          <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            <label class="muted" style="display:flex;align-items:center;gap:6px;user-select:none">
              <input type="checkbox" ${isActive ? "checked":""}/>
              تفعيل للشركة
            </label>

            <button class="btn ghost">${pub ? "Unpublish" : "Publish"}</button>

            <button class="btn danger">Delete</button>
          </div>
        `;

        const cb = item.querySelector("input[type=checkbox]");
        const pubBtn = item.querySelectorAll("button")[0];
        const delBtn = item.querySelectorAll("button")[1];

        cb.onchange = async ()=>{
          cb.disabled = true;
          try{
            const form = new URLSearchParams();
            form.set("company_id", p.partner_id);
            form.set("path_id", path.id);
            form.set("is_active", cb.checked ? "1" : "0");

            const rr = await fetch(`${API}/admin_company_offer_toggle.php`, {
              method:"POST",
              credentials:"include",
              headers: { "Content-Type":"application/x-www-form-urlencoded", "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
              body: form.toString()
            });
            const jj = await rr.json().catch(()=> ({}));
            if(!rr.ok || !jj.ok) throw jj;
          }catch(e){
            alert("فشل حفظ التفعيل للشركة");
            cb.checked = !cb.checked;
          }finally{
            cb.disabled = false;
          }
        };

        pubBtn.onclick = async ()=>{
          pubBtn.disabled = true;
          const newVal = pub ? 0 : 1;
          try{
            const form = new URLSearchParams();
            form.set("path_id", path.id);
            form.set("is_published", String(newVal));

            const rr = await fetch(`${API}/admin_path_publish.php`, {
              method:"POST",
              credentials:"include",
              headers: { "Content-Type":"application/x-www-form-urlencoded", "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
              body: form.toString()
            });
            const jj = await rr.json().catch(()=> ({}));
            if(!rr.ok || !jj.ok) throw jj;

            path.is_published = newVal;
            pubBtn.textContent = newVal ? "Unpublish" : "Publish";
          }catch(e){
            alert("فشل تغيير حالة النشر");
          }finally{
            pubBtn.disabled = false;
          }
        };

        delBtn.onclick = async ()=>{
          if(!confirm(`متأكد بدك تحذف المسار #${path.id} ؟`)) return;

          delBtn.disabled = true;
          try{
            const form = new URLSearchParams();
            form.set("path_id", path.id);

            const rr = await fetch(`${API}/admin_path_delete.php`, {
              method:"POST",
              credentials:"include",
              headers: { "Content-Type":"application/x-www-form-urlencoded", "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
              body: form.toString()
            });

            const jj = await rr.json().catch(()=> ({}));
            if(!rr.ok || !jj.ok) throw jj;

            item.remove();
          }catch(e){
            alert("فشل حذف المسار");
            delBtn.disabled = false;
          }
        };

        box.appendChild(item);
      }
    };

    offersCompaniesList.appendChild(row);
  }
}

// ---- Shared helper: CSRF-protected form POST (same convention as the
// fetch calls above, factored out instead of repeating it for every new
// admin action below). ----
async function postForm(url, params){
  const form = new URLSearchParams();
  for(const k in params){ if(params[k] !== undefined && params[k] !== null) form.set(k, params[k]); }
  const r = await fetch(url, {
    method:"POST",
    credentials:"include",
    headers:{ "Content-Type":"application/x-www-form-urlencoded", "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
    body: form.toString()
  });
  const j = await r.json().catch(()=>({}));
  if(!r.ok || !j.ok) throw j;
  return j;
}

// =====================================================================
// Site Content (CMS): generic page titles/headings/text/images/footer
// copy. Deleting a block simply reverts the page to its original
// built-in default -- nothing is ever "broken" by removing one.
// =====================================================================
function contentEditFormHtml(item){
  item = item || {};
  const isImage = item.content_type === "image";
  return `
    <div class="item" style="flex-direction:column;align-items:stretch">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div>
          <div class="muted">Key (e.g. home.hero_text)</div>
          <input class="input" id="cfKey" value="${esc(item.content_key||"")}" ${item.id?"readonly":""}>
        </div>
        <div>
          <div class="muted">Label (admin list only)</div>
          <input class="input" id="cfLabel" value="${esc(item.label||"")}">
        </div>
      </div>
      <div style="margin-top:10px;display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div>
          <div class="muted">Scope</div>
          <input class="input" id="cfScope" value="${esc(item.page_scope||"global")}">
        </div>
        <div>
          <div class="muted">Type</div>
          <select class="input" id="cfType">
            <option value="text" ${(!item.content_type || item.content_type==="text")?"selected":""}>Text</option>
            <option value="richtext" ${item.content_type==="richtext"?"selected":""}>Rich text / HTML</option>
            <option value="image" ${isImage?"selected":""}>Image</option>
          </select>
        </div>
      </div>
      <div style="margin-top:10px" id="cfValueWrap">
        <div class="muted">Value</div>
        <textarea class="input" id="cfValue" rows="3" style="min-height:80px">${esc(item.content_value||"")}</textarea>
      </div>
      <div style="margin-top:10px;display:none" id="cfImageWrap">
        <div class="muted">Image file${item.id?" (leave empty to keep the current image)":""}</div>
        <input type="file" id="cfImageFile" accept="image/png,image/jpeg,image/webp,image/gif">
        ${isImage && item.content_value ? `<div style="margin-top:8px"><img src="/utbn-backend/${esc(item.content_value)}" style="max-height:80px;border-radius:8px"></div>` : ""}
      </div>
      <div class="muted" id="cfMsg" style="min-height:20px;margin-top:6px"></div>
      <div style="display:flex;gap:8px;margin-top:8px">
        <button class="btn primary" id="cfSave">${item.id?"Save":"Create"}</button>
        <button class="btn ghost" id="cfCancel">Cancel</button>
      </div>
    </div>
  `;
}

function openContentForm(item){
  const box = document.getElementById("contentEditForm");
  box.innerHTML = contentEditFormHtml(item);
  box.style.display = "block";

  const typeSel = document.getElementById("cfType");
  const valueWrap = document.getElementById("cfValueWrap");
  const imageWrap = document.getElementById("cfImageWrap");
  function syncType(){
    const isImage = typeSel.value === "image";
    valueWrap.style.display = isImage ? "none" : "block";
    imageWrap.style.display = isImage ? "block" : "none";
  }
  typeSel.onchange = syncType;
  syncType();

  document.getElementById("cfCancel").onclick = () => { box.style.display = "none"; box.innerHTML = ""; };

  document.getElementById("cfSave").onclick = async () => {
    const saveBtn = document.getElementById("cfSave");
    const msg = document.getElementById("cfMsg");
    const key = document.getElementById("cfKey").value.trim();
    const label = document.getElementById("cfLabel").value.trim();
    const scope = document.getElementById("cfScope").value.trim() || "global";
    const type = typeSel.value;

    if(!key){ msg.textContent = "Key is required."; return; }

    saveBtn.disabled = true;
    msg.textContent = "Saving...";
    try{
      if(type === "image"){
        const file = document.getElementById("cfImageFile").files[0];
        if(!file && !item.id){ msg.textContent = "Choose an image file."; saveBtn.disabled=false; return; }
        if(file){
          const fd = new FormData();
          fd.append("content_key", key);
          fd.append("label", label);
          fd.append("page_scope", scope);
          fd.append("image", file);
          const r = await fetch(`${API}/admin_content_upload_image.php`, {
            method:"POST", credentials:"include",
            headers:{ "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
            body: fd
          });
          const j = await r.json().catch(()=>({}));
          if(!r.ok || !j.ok) throw j;
        } else {
          await postForm(`${API}/admin_content.php`, { action:"save", content_key:key, content_type:"image", content_value:item.content_value||"", label, page_scope:scope });
        }
      } else {
        const value = document.getElementById("cfValue").value;
        await postForm(`${API}/admin_content.php`, { action:"save", content_key:key, content_type:type, content_value:value, label, page_scope:scope });
      }
      box.style.display = "none";
      box.innerHTML = "";
      await loadContent();
    }catch(e){
      msg.textContent = "Save failed" + (e && e.error ? (": " + e.error) : ".");
      saveBtn.disabled = false;
    }
  };
}

async function loadContent(){
  const list = document.getElementById("contentList");
  list.innerHTML = "Loading...";
  const r = await getJson(`${API}/admin_content.php`);
  list.innerHTML = "";
  for(const it of r.items){
    const row = el("div","item");
    const preview = it.content_type === "image"
      ? `<img src="/utbn-backend/${esc(it.content_value)}" style="max-height:60px;border-radius:8px;margin-top:6px">`
      : `<div class="muted" style="margin-top:4px">${esc((it.content_value||"").slice(0,140))}</div>`;
    row.innerHTML = `
      <div style="flex:1;min-width:220px">
        <div><b>${esc(it.label || it.content_key)}</b> <span class="badge">${esc(it.content_type)}</span> <span class="badge">${esc(it.page_scope)}</span></div>
        <div class="muted">${esc(it.content_key)}</div>
        ${preview}
      </div>
      <div style="display:flex;gap:8px;align-items:center">
        <button class="btn ghost cEditBtn">Edit</button>
        <button class="btn danger cDelBtn">Delete</button>
      </div>
    `;
    row.querySelector(".cEditBtn").onclick = () => openContentForm(it);
    row.querySelector(".cDelBtn").onclick = async () => {
      if(!confirm(`Delete "${it.label || it.content_key}"? The page will fall back to its original built-in text.`)) return;
      try{
        await postForm(`${API}/admin_content.php`, { action:"delete", id:it.id });
        await loadContent();
      }catch(e){ alert("Delete failed."); }
    };
    list.appendChild(row);
  }
  if(!r.items.length) list.innerHTML = `<div class="muted">No custom content yet &mdash; pages are showing their built-in defaults.</div>`;
}

document.getElementById("btnAddContent").onclick = () => openContentForm(null);

// =====================================================================
// Courses -> Trainings -> Videos (same tables course.php already reads)
// =====================================================================
function courseFormHtml(item){
  item = item || {};
  return `
    <div class="item" style="flex-direction:column;align-items:stretch">
      <div class="muted">Title</div>
      <input class="input" id="crTitle" value="${esc(item.title||"")}">
      <div class="muted" style="margin-top:10px">Description</div>
      <textarea class="input" id="crDesc" rows="2">${esc(item.description||"")}</textarea>
      <div class="muted" id="crMsg" style="min-height:20px;margin-top:6px"></div>
      <div style="display:flex;gap:8px;margin-top:8px">
        <button class="btn primary" id="crSave">${item.id?"Save":"Create"}</button>
        <button class="btn ghost" id="crCancel">Cancel</button>
      </div>
    </div>
  `;
}
function openCourseForm(item){
  const box = document.getElementById("courseEditForm");
  box.innerHTML = courseFormHtml(item);
  box.style.display = "block";
  document.getElementById("crCancel").onclick = () => { box.style.display="none"; box.innerHTML=""; };
  document.getElementById("crSave").onclick = async () => {
    const btn = document.getElementById("crSave");
    const msg = document.getElementById("crMsg");
    const title = document.getElementById("crTitle").value.trim();
    if(!title){ msg.textContent = "Title is required."; return; }
    btn.disabled = true; msg.textContent = "Saving...";
    try{
      await postForm(`${API}/admin_courses.php`, { action:"save_course", id:(item&&item.id)||0, title, description:document.getElementById("crDesc").value });
      box.style.display="none"; box.innerHTML="";
      await loadCourses();
    }catch(e){ msg.textContent = "Save failed."; btn.disabled=false; }
  };
}
document.getElementById("btnAddCourse").onclick = () => openCourseForm(null);

function trainingFormHtml(courseId, item){
  item = item || {};
  return `
    <div class="item" style="flex-direction:column;align-items:stretch;background:#F8F9FC">
      <div class="muted">Training title</div>
      <input class="input" id="trTitle" value="${esc(item.title||"")}">
      <div class="muted" style="margin-top:10px">Description</div>
      <textarea class="input" id="trDesc" rows="2">${esc(item.description||"")}</textarea>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:10px">
        <div><div class="muted">Coin reward</div><input class="input" id="trCoins" type="number" value="${item.coin_reward||0}"></div>
        <div><div class="muted">Sort order</div><input class="input" id="trSort" type="number" value="${item.sort_order||0}"></div>
      </div>
      <div class="muted" id="trMsg" style="min-height:20px;margin-top:6px"></div>
      <div style="display:flex;gap:8px;margin-top:8px">
        <button class="btn primary" id="trSave">${item.id?"Save":"Create"}</button>
        <button class="btn ghost" id="trCancel">Cancel</button>
      </div>
    </div>
  `;
}
function openTrainingForm(container, courseId, item){
  container.innerHTML = trainingFormHtml(courseId, item);
  container.style.display = "block";
  container.querySelector("#trCancel").onclick = () => { container.style.display="none"; container.innerHTML=""; };
  container.querySelector("#trSave").onclick = async () => {
    const btn = container.querySelector("#trSave");
    const msg = container.querySelector("#trMsg");
    const title = container.querySelector("#trTitle").value.trim();
    if(!title){ msg.textContent = "Title is required."; return; }
    btn.disabled = true; msg.textContent = "Saving...";
    try{
      await postForm(`${API}/admin_courses.php`, {
        action:"save_training", id:(item&&item.id)||0, course_id: courseId,
        title, description: container.querySelector("#trDesc").value,
        coin_reward: container.querySelector("#trCoins").value,
        sort_order: container.querySelector("#trSort").value
      });
      await loadCourses();
    }catch(e){ msg.textContent = "Save failed."; btn.disabled=false; }
  };
}

function videoFormHtml(item){
  item = item || {};
  return `
    <div class="item" style="flex-direction:column;align-items:stretch;background:#F1F3F8">
      <div class="muted">Video title</div>
      <input class="input" id="vidTitle" value="${esc(item.title||"")}">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:10px">
        <div><div class="muted">YouTube ID</div><input class="input" id="vidYt" value="${esc(item.youtube_id||"")}"></div>
        <div><div class="muted">Sort order</div><input class="input" id="vidSort" type="number" value="${item.sort_order||0}"></div>
      </div>
      <div class="muted" id="vidMsg" style="min-height:20px;margin-top:6px"></div>
      <div style="display:flex;gap:8px;margin-top:8px">
        <button class="btn primary" id="vidSave">${item.id?"Save":"Create"}</button>
        <button class="btn ghost" id="vidCancel">Cancel</button>
      </div>
    </div>
  `;
}
function openVideoForm(container, trainingId, item){
  container.innerHTML = videoFormHtml(item);
  container.style.display = "block";
  container.querySelector("#vidCancel").onclick = () => { container.style.display="none"; container.innerHTML=""; };
  container.querySelector("#vidSave").onclick = async () => {
    const btn = container.querySelector("#vidSave");
    const msg = container.querySelector("#vidMsg");
    const title = container.querySelector("#vidTitle").value.trim();
    const yt = container.querySelector("#vidYt").value.trim();
    if(!title || !yt){ msg.textContent = "Title and YouTube ID are required."; return; }
    btn.disabled = true; msg.textContent = "Saving...";
    try{
      await postForm(`${API}/admin_courses.php`, {
        action:"save_video", id:(item&&item.id)||0, training_id: trainingId,
        title, youtube_id: yt, sort_order: container.querySelector("#vidSort").value
      });
      await loadCourses();
    }catch(e){ msg.textContent = "Save failed."; btn.disabled=false; }
  };
}

function renderVideos(course, training, videosBox){
  videosBox.innerHTML = "";
  for(const v of training.videos){
    const row = el("div","item");
    row.innerHTML = `
      <div><b>${esc(v.title)}</b><div class="muted">youtube: ${esc(v.youtube_id)}</div></div>
      <div style="display:flex;gap:8px"><button class="btn ghost vidEditBtn">Edit</button><button class="btn danger vidDelBtn">Delete</button></div>
    `;
    const formSlot = el("div"); formSlot.style.display = "none"; formSlot.style.marginTop = "8px";
    row.appendChild(formSlot);
    row.querySelector(".vidEditBtn").onclick = () => openVideoForm(formSlot, training.id, v);
    row.querySelector(".vidDelBtn").onclick = async () => {
      if(!confirm(`Delete video "${v.title}"?`)) return;
      try{ await postForm(`${API}/admin_courses.php`, { action:"delete_video", id:v.id }); await loadCourses(); }
      catch(e){ alert("Delete failed."); }
    };
    videosBox.appendChild(row);
  }
  const addRow = el("div","item");
  addRow.innerHTML = `<button class="btn ghost">+ Add Video</button>`;
  const addFormSlot = el("div"); addFormSlot.style.display = "none"; addFormSlot.style.marginTop = "8px";
  addRow.querySelector("button").onclick = () => openVideoForm(addFormSlot, training.id, null);
  videosBox.appendChild(addRow);
  videosBox.appendChild(addFormSlot);
}

function renderTrainings(course, trainingsBox){
  trainingsBox.innerHTML = "";
  for(const tr of course.trainings){
    const row = el("div","item");
    row.style.flexDirection = "column";
    row.style.alignItems = "stretch";
    row.innerHTML = `
      <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap">
        <div>
          <b>${esc(tr.title)}</b> <span class="badge">${tr.coin_reward} coin</span>
          <div class="muted">${esc(tr.description||"")}</div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <button class="btn ghost trEditBtn">Edit</button>
          <button class="btn danger trDelBtn">Delete</button>
          <button class="btn ghost trVidBtn">Videos (${tr.videos.length})</button>
        </div>
      </div>
    `;
    const editSlot = el("div"); editSlot.style.display = "none"; editSlot.style.marginTop = "10px";
    const videosBox = el("div","list"); videosBox.style.display = "none"; videosBox.style.marginTop = "10px";
    row.appendChild(editSlot);
    row.appendChild(videosBox);

    row.querySelector(".trEditBtn").onclick = () => openTrainingForm(editSlot, course.id, tr);
    row.querySelector(".trDelBtn").onclick = async () => {
      if(!confirm(`Delete training "${tr.title}" and its ${tr.videos.length} video(s)?`)) return;
      try{ await postForm(`${API}/admin_courses.php`, { action:"delete_training", id:tr.id }); await loadCourses(); }
      catch(e){ alert(e && e.error === "TRAINING_IN_USE" ? "This training is referenced elsewhere and can't be deleted." : "Delete failed."); }
    };
    row.querySelector(".trVidBtn").onclick = () => {
      const open = videosBox.style.display !== "none";
      videosBox.style.display = open ? "none" : "block";
      if(!open) renderVideos(course, tr, videosBox);
    };

    trainingsBox.appendChild(row);
  }
  const addRow = el("div","item");
  addRow.innerHTML = `<button class="btn ghost">+ Add Training</button>`;
  const addFormSlot = el("div"); addFormSlot.style.display = "none"; addFormSlot.style.marginTop = "8px";
  addRow.querySelector("button").onclick = () => openTrainingForm(addFormSlot, course.id, null);
  trainingsBox.appendChild(addRow);
  trainingsBox.appendChild(addFormSlot);
}

async function loadCourses(){
  const list = document.getElementById("coursesList");
  list.innerHTML = "Loading...";
  const r = await getJson(`${API}/admin_courses.php`);
  list.innerHTML = "";
  for(const c of r.items){
    const row = el("div","item");
    row.style.flexDirection = "column";
    row.style.alignItems = "stretch";
    row.innerHTML = `
      <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap">
        <div>
          <b>${esc(c.title)}</b>
          <div class="muted">${esc(c.description||"")}</div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <button class="btn ghost cEditBtn">Edit</button>
          <button class="btn danger cDelBtn">Delete</button>
          <button class="btn primary cTrBtn">Trainings (${c.trainings.length})</button>
        </div>
      </div>
    `;
    const editSlot = el("div"); editSlot.style.display = "none"; editSlot.style.marginTop = "10px";
    const trainingsBox = el("div","list"); trainingsBox.style.display = "none"; trainingsBox.style.marginTop = "10px";
    row.appendChild(editSlot);
    row.appendChild(trainingsBox);

    row.querySelector(".cEditBtn").onclick = () => openCourseForm(c);
    row.querySelector(".cDelBtn").onclick = async () => {
      if(!confirm(`Delete course "${c.title}" and all of its trainings/videos?`)) return;
      try{ await postForm(`${API}/admin_courses.php`, { action:"delete_course", id:c.id }); await loadCourses(); }
      catch(e){ alert("Delete failed."); }
    };
    row.querySelector(".cTrBtn").onclick = () => {
      const open = trainingsBox.style.display !== "none";
      trainingsBox.style.display = open ? "none" : "block";
      if(!open) renderTrainings(c, trainingsBox);
    };

    list.appendChild(row);
  }
  if(!r.items.length) list.innerHTML = `<div class="muted">No courses yet.</div>`;
}

// =====================================================================
// Career Roles
// =====================================================================
function roleFormHtml(item){
  item = item || {};
  return `
    <div class="item" style="flex-direction:column;align-items:stretch">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div><div class="muted">Role key (unique)</div><input class="input" id="rfKey" value="${esc(item.role_key||"")}"></div>
        <div><div class="muted">Role name</div><input class="input" id="rfName" value="${esc(item.role_name||"")}"></div>
      </div>
      <div class="muted" style="margin-top:10px">Description</div>
      <textarea class="input" id="rfDesc" rows="2">${esc(item.role_desc||"")}</textarea>
      <div class="muted" id="rfMsg" style="min-height:20px;margin-top:6px"></div>
      <div style="display:flex;gap:8px;margin-top:8px">
        <button class="btn primary" id="rfSave">${item.id?"Save":"Create"}</button>
        <button class="btn ghost" id="rfCancel">Cancel</button>
      </div>
    </div>
  `;
}
function openRoleForm(item){
  const box = document.getElementById("roleEditForm");
  box.innerHTML = roleFormHtml(item);
  box.style.display = "block";
  document.getElementById("rfCancel").onclick = () => { box.style.display="none"; box.innerHTML=""; };
  document.getElementById("rfSave").onclick = async () => {
    const btn = document.getElementById("rfSave");
    const msg = document.getElementById("rfMsg");
    const role_key = document.getElementById("rfKey").value.trim();
    const role_name = document.getElementById("rfName").value.trim();
    if(!role_key || !role_name){ msg.textContent = "Role key and name are required."; return; }
    btn.disabled = true; msg.textContent = "Saving...";
    try{
      await postForm(`${API}/admin_career_roles.php`, { action:"save", id:(item&&item.id)||0, role_key, role_name, role_desc: document.getElementById("rfDesc").value });
      box.style.display="none"; box.innerHTML="";
      await loadRoles();
    }catch(e){
      msg.textContent = e && e.error === "ROLE_KEY_TAKEN" ? "That role key is already used." : "Save failed.";
      btn.disabled = false;
    }
  };
}
document.getElementById("btnAddRole").onclick = () => openRoleForm(null);

async function loadRoles(){
  const list = document.getElementById("rolesList");
  list.innerHTML = "Loading...";
  const r = await getJson(`${API}/admin_career_roles.php`);
  list.innerHTML = "";
  for(const role of r.items){
    const row = el("div","item");
    row.innerHTML = `
      <div>
        <div><b>${esc(role.role_name)}</b> <span class="badge">${esc(role.role_key)}</span></div>
        <div class="muted">${esc(role.role_desc||"")}</div>
        <div class="muted">Selected by ${role.students_selected} student(s)</div>
      </div>
      <div style="display:flex;gap:8px">
        <button class="btn ghost rEditBtn">Edit</button>
        <button class="btn danger rDelBtn">Delete</button>
      </div>
    `;
    row.querySelector(".rEditBtn").onclick = () => openRoleForm(role);
    row.querySelector(".rDelBtn").onclick = async () => {
      if(!confirm(`Delete career role "${role.role_name}"?`)) return;
      try{
        await postForm(`${API}/admin_career_roles.php`, { action:"delete", id:role.id });
        await loadRoles();
      }catch(e){
        alert(e && e.error === "ROLE_IN_USE" ? `${e.count} student(s) already picked this role — can't delete it.` : "Delete failed.");
      }
    };
    list.appendChild(row);
  }
  if(!r.items.length) list.innerHTML = `<div class="muted">No career roles yet.</div>`;
}

// =====================================================================
// Skills (searchable, paginated -- the catalog has 14000+ rows)
// =====================================================================
let skillsPage = 1;

function skillFormHtml(item){
  item = item || {};
  return `
    <div class="item" style="flex-direction:column;align-items:stretch">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div><div class="muted">Skill name</div><input class="input" id="sfName" value="${esc(item.skill_name||"")}"></div>
        <div><div class="muted">Category</div><input class="input" id="sfCategory" value="${esc(item.category||"")}"></div>
      </div>
      <div class="muted" id="sfMsg" style="min-height:20px;margin-top:6px"></div>
      <div style="display:flex;gap:8px;margin-top:8px">
        <button class="btn primary" id="sfSave">${item.id?"Save":"Create"}</button>
        <button class="btn ghost" id="sfCancel">Cancel</button>
      </div>
    </div>
  `;
}
function openSkillForm(item){
  const box = document.getElementById("skillEditForm");
  box.innerHTML = skillFormHtml(item);
  box.style.display = "block";
  document.getElementById("sfCancel").onclick = () => { box.style.display="none"; box.innerHTML=""; };
  document.getElementById("sfSave").onclick = async () => {
    const btn = document.getElementById("sfSave");
    const msg = document.getElementById("sfMsg");
    const skill_name = document.getElementById("sfName").value.trim();
    if(!skill_name){ msg.textContent = "Skill name is required."; return; }
    btn.disabled = true; msg.textContent = "Saving...";
    try{
      await postForm(`${API}/admin_skills.php`, { action:"save", id:(item&&item.id)||0, skill_name, category: document.getElementById("sfCategory").value.trim() });
      box.style.display="none"; box.innerHTML="";
      await loadSkills();
    }catch(e){ msg.textContent = "Save failed."; btn.disabled=false; }
  };
}
document.getElementById("btnAddSkill").onclick = () => openSkillForm(null);

async function loadSkills(){
  const list = document.getElementById("skillsList");
  list.innerHTML = "Loading...";
  const q = document.getElementById("skillsSearchInput").value.trim();
  const r = await getJson(`${API}/admin_skills.php?q=${encodeURIComponent(q)}&page=${skillsPage}`);
  list.innerHTML = "";
  for(const sk of r.items){
    const row = el("div","item");
    row.innerHTML = `
      <div><b>${esc(sk.skill_name)}</b> ${sk.category ? `<span class="badge">${esc(sk.category)}</span>` : ""}</div>
      <div style="display:flex;gap:8px">
        <button class="btn ghost skEditBtn">Edit</button>
        <button class="btn danger skDelBtn">Delete</button>
      </div>
    `;
    row.querySelector(".skEditBtn").onclick = () => openSkillForm(sk);
    row.querySelector(".skDelBtn").onclick = async () => {
      if(!confirm(`Delete skill "${sk.skill_name}"?`)) return;
      try{
        await postForm(`${API}/admin_skills.php`, { action:"delete", id:sk.id });
        await loadSkills();
      }catch(e){
        alert(e && e.error === "SKILL_IN_USE" ? "A student already has this skill on their profile — can't delete it." : "Delete failed.");
      }
    };
    list.appendChild(row);
  }
  if(!r.items.length) list.innerHTML = `<div class="muted">No matching skills.</div>`;
  const totalPages = Math.max(1, Math.ceil(r.total / r.per_page));
  document.getElementById("skillsPageInfo").textContent = `Page ${r.page} of ${totalPages} (${r.total} total)`;
}
document.getElementById("btnSkillsSearch").onclick = () => { skillsPage = 1; loadSkills(); };
document.getElementById("skillsSearchInput").addEventListener("keydown", (e) => { if(e.key === "Enter"){ e.preventDefault(); skillsPage = 1; loadSkills(); } });
document.getElementById("skillsPrevPage").onclick = () => { if(skillsPage > 1){ skillsPage--; loadSkills(); } };
document.getElementById("skillsNextPage").onclick = () => { skillsPage++; loadSkills(); };

function showTab(tab){
  partnersBox.hidden = tab !== "partners";
  studentsBox.hidden = tab !== "students";
  offersBox.hidden   = tab !== "offers";
  contentBox.hidden  = tab !== "content";
  coursesBox.hidden  = tab !== "courses";
  rolesBox.hidden    = tab !== "roles";
  skillsBox.hidden   = tab !== "skills";

  const tabButtonByKey = {
    partners: tabPartners, students: tabStudents, offers: tabOffers,
    content: tabContent, courses: tabCourses, roles: tabRoles, skills: tabSkills
  };
  Object.entries(tabButtonByKey).forEach(([key, btn]) => {
    if (btn) btn.classList.toggle("active", key === tab);
  });
}

tabPartners.onclick = async ()=>{
  showTab("partners");
  await loadPartners();
  await loadManageCompanies();
};

// ===== Manage Companies (list + permanent delete) =====
async function loadManageCompanies(){
  const body = document.getElementById("manageCompaniesBody");
  const empty = document.getElementById("manageCompaniesEmpty");
  let data;
  try {
    const res = await fetch(`${API}/admin_companies_list.php`, { credentials: "include" });
    data = await res.json();
  } catch (e) {
    data = { ok: false };
  }
  if (!data.ok || !data.items || !data.items.length) {
    body.innerHTML = "";
    empty.style.display = "";
    return;
  }
  empty.style.display = "none";
  body.innerHTML = data.items.map(c => {
    const name = c.company_name || "(no name)";
    const initial = name.trim() ? name.trim()[0] : "?";
    const status = (c.status || "active").toLowerCase();
    return `
    <tr data-company-id="${c.company_id}">
      <td>
        <div class="company-cell">
          <span class="avatar-circle">${esc(initial)}</span>
          <span>${esc(name)}</span>
        </div>
      </td>
      <td>${esc(c.email)}</td>
      <td><span class="status-pill ${esc(status)}">${esc(status)}</span></td>
      <td style="text-align:right;">
        <button type="button" class="icon-btn-danger" title="Delete company" aria-label="Delete company" data-delete-company="${c.company_id}" data-company-name="${esc(name)}" data-company-email="${esc(c.email)}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>
        </button>
      </td>
    </tr>
  `;
  }).join("");
}

document.getElementById("manageCompaniesBody").addEventListener("click", async (e) => {
  const btn = e.target.closest("[data-delete-company]");
  if (!btn) return;
  const companyId = parseInt(btn.getAttribute("data-delete-company"), 10);
  const companyName = btn.getAttribute("data-company-name");
  const companyEmail = btn.getAttribute("data-company-email");
  const resultEl = document.getElementById("manageCompaniesResult");

  const confirmed = confirm(
    `Permanently delete this company?\n\nCompany: ${companyName}\nEmail: ${companyEmail}\n\n` +
    `This will remove the company's account and ALL data belonging exclusively to it ` +
    `(profile, AI analysis, skills, roles, opportunities, matches, uploaded files, etc.). ` +
    `This cannot be undone.`
  );
  if (!confirmed) return;

  btn.disabled = true;
  resultEl.innerHTML = "";

  try {
    const res = await fetch(`${API}/admin_company_delete.php`, {
      method: "POST",
      credentials: "include",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
      body: JSON.stringify({ company_id: companyId })
    });
    const data = await res.json();
    if (data.ok) {
      resultEl.innerHTML = `<div style="padding:8px 12px; border-radius:8px; background:#E4F8EE; color:#146b42; font-size:13px;">Deleted "${esc(data.company_name || companyName)}" and all its data.</div>`;
      await loadManageCompanies();
      await loadPartners();
    } else {
      const messages = {
        COMPANY_NOT_FOUND: "This company no longer exists (it may have just been deleted).",
        DELETE_FAILED: "Deletion failed — the database was rolled back, nothing was changed. Check server logs for details.",
        INVALID_COMPANY_ID: "Invalid company.",
        METHOD_NOT_ALLOWED: "Invalid request.",
        INVALID_CSRF: "Your session expired — please refresh the page and try again."
      };
      resultEl.innerHTML = `<div style="padding:8px 12px; border-radius:8px; background:#FBE9E7; color:#C0392B; font-size:13px;">${esc(messages[data.error] || ("Error: " + (data.error || "UNKNOWN")))}</div>`;
      btn.disabled = false;
    }
  } catch (err) {
    resultEl.innerHTML = `<div style="padding:8px 12px; border-radius:8px; background:#FBE9E7; color:#C0392B; font-size:13px;">Network error — please try again.</div>`;
    btn.disabled = false;
  }
});

// ===== Company Profile AI Import =====
(function(){
  const form = document.getElementById("companyPdfImportForm");
  const resultEl = document.getElementById("companyPdfImportResult");
  const btn = document.getElementById("companyPdfImportBtn");
  if (!form) return;

  function showResult(kind, html){
    const colors = { info: "#2563eb", success: "#1F8A5F", error: "#C0392B" };
    resultEl.innerHTML = `<div style="padding:10px 12px; border-radius:8px; background:#f5f7fc; border:1px solid ${colors[kind] || "#d7dce5"}22; color:${colors[kind] || "#333"}; font-size:13px;">${html}</div>`;
  }

  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    const email = document.getElementById("companyPdfImportEmail").value.trim();
    const fileInput = document.getElementById("companyPdfImportFile");
    const file = fileInput.files && fileInput.files[0];
    if (!email || !file) return;

    const btnLabel = document.getElementById("companyPdfImportBtnLabel");
    btn.disabled = true;
    if (btnLabel) btnLabel.textContent = "Analyzing…";
    showResult("info", "Uploading and analyzing the PDF — this can take up to a minute…");

    try {
      const fd = new FormData();
      fd.append("email", email);
      fd.append("pdf", file);

      const res = await fetch(`${API}/admin_company_profile_pdf_upload.php`, {
        method: "POST",
        credentials: "include",
        headers: { "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
        body: fd
      });
      const data = await res.json();

      if (data.ok) {
        const c = data.extracted_counts || {};
        const summary = Object.keys(c).map(k => `${k.replace(/_/g, " ")}: ${c[k]}`).join(" · ");
        showResult("success", `<strong>Updated: ${esc(data.company_name || "")}</strong><br>Profile analyzed successfully.${summary ? "<br>" + esc(summary) : ""}`);
        form.reset();
      } else {
        const messages = {
          INVALID_EMAIL: "That email address isn't valid.",
          COMPANY_NOT_FOUND: "No company account exists with that exact email.",
          PDF_FILE_REQUIRED: "Please choose a PDF file.",
          INVALID_FILE_TYPE: "Only PDF files are accepted.",
          FILE_TOO_LARGE: "The PDF is larger than the 10MB limit.",
          EMPTY_FILE: "The uploaded file is empty.",
          PDF_UNREADABLE: "The PDF's text couldn't be read (it may be a scanned image with no selectable text).",
          AI_TIMEOUT: "The AI service didn't respond in time. Please try again.",
          AI_ERROR: "The AI service returned an error. Please try again shortly.",
          AI_MALFORMED_JSON: "The AI's response couldn't be parsed. Please try again.",
          EXTRACTION_SAVE_FAILED: "A database error occurred while saving the extracted profile."
        };
        const msg = messages[data.error] || ("Error: " + esc(data.error || "UNKNOWN"));
        showResult("error", (data.company_name ? `<strong>${esc(data.company_name)}</strong><br>` : "") + esc(msg));
      }
    } catch (err) {
      showResult("error", "Network error — please try again.");
    } finally {
      btn.disabled = false;
      if (btnLabel) btnLabel.textContent = "Upload & Analyze";
    }
  });
})();

tabStudents.onclick = async ()=>{
  showTab("students");
  await loadStudents();
};

tabContent.onclick = async ()=>{
  showTab("content");
  await loadContent();
};

tabCourses.onclick = async ()=>{
  showTab("courses");
  await loadCourses();
};

tabRoles.onclick = async ()=>{
  showTab("roles");
  await loadRoles();
};

tabSkills.onclick = async ()=>{
  showTab("skills");
  skillsPage = 1;
  await loadSkills();
};

// Security hardening (QOYN Security Audit - Finding H1, same class as
// student_chat.php/company_chat.php): single delegated listener on the
// static container instead of a per-row onclick="..." attribute --
// studentsList itself is never replaced (only its innerHTML), so this only
// needs to be attached once, here, not inside loadStudents().
studentsList.addEventListener("click", (e) => {
  const btn = e.target.closest(".ai-stats-btn");
  if (!btn) return;
  const row = btn.closest(".item");
  if (!row) return;
  showAiStats(Number(row.dataset.studentId), row.dataset.studentName || "");
});

tabOffers.onclick = async ()=>{
  showTab("offers");
  await loadOffersCompanies();
};

function setAiMsg(t, ok=false){
  aiMsg.textContent = t;
  aiMsg.style.color = ok ? "#1f8f5f" : "";
}

async function previewAi(){
  aiPreviewBox.innerHTML = "";
  const role_key = roleSelect.value;

  try{
    setAiMsg("جارٍ تحليل المسار بواسطة AI ...");
    const j = await getJson(`${API}/admin_generate_ai_path.php?role_key=${encodeURIComponent(role_key)}`);

    const items = j.recommended_playlists || [];
    if(items.length === 0){
      setAiMsg("ما في توصيات (تأكد من templates و mapping)", false);
      return;
    }

    setAiMsg(`تم ✅ | Skills: ${j.skills_count} | Playlists: ${items.length}`, true);

    for(const pl of items){
      const row = el("div","item");
      row.innerHTML = `
        <div style="flex:1">
          <div><b>${pl.name}</b></div>
          <div class="muted">Subject: <b>${pl.subject}</b> | Template ID: ${pl.id}</div>
        </div>
      `;
      aiPreviewBox.appendChild(row);
    }
  }catch(e){
    setAiMsg("فشل preview (شوف Console)", false);
    console.error(e);
  }
}

async function createAiPath(){
  aiPreviewBox.innerHTML = "";
  const role_key = roleSelect.value;

  try{
    setAiMsg("جارٍ إنشاء المسار...");
    const form = new URLSearchParams();
    form.set("role_key", role_key);

    const r = await fetch(`${API}/admin_create_path_from_ai.php`, {
      method: "POST",
      credentials: "include",
      headers: { "Content-Type": "application/x-www-form-urlencoded", "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
      body: form.toString()
    });

    const j = await r.json().catch(()=> ({}));
    if(!r.ok || !j.ok){
      console.error(j);
      setAiMsg("فشل إنشاء المسار: " + (j.error || "ERROR"), false);
      return;
    }

    setAiMsg(`تم إنشاء المسار ✅ Path ID: ${j.path_id}`, true);
    await previewAi();

  }catch(e){
    setAiMsg("فشل إنشاء المسار (شوف Console)", false);
    console.error(e);
  }
}

btnPreviewAi.onclick = previewAi;
btnCreateAiPath.onclick = createAiPath;

(async ()=>{
  await loadStats();
  showTab("partners");
  await loadPartners();
  await loadManageCompanies();
})();
</script>

<script>
  const navWrap = document.getElementById("navWrap");
  const progressBar = document.getElementById("progressBar");

  function updateScrollUI(){
    const y = window.scrollY || document.documentElement.scrollTop;
    navWrap.classList.toggle("scrolled", y > 10);

    const doc = document.documentElement;
    const scrollTop = doc.scrollTop;
    const scrollHeight = doc.scrollHeight - doc.clientHeight;
    const p = scrollHeight > 0 ? (scrollTop / scrollHeight) * 100 : 0;
    progressBar.style.width = p.toFixed(2) + "%";
  }
  window.addEventListener("scroll", updateScrollUI, {passive:true});
  updateScrollUI();
</script>

<script>
  (function () {
    const langSwitch = document.getElementById("langSwitch");
    const enBtn = document.getElementById("langOptionEn");
    const arBtn = document.getElementById("langOptionAr");
    const currentLangText = document.getElementById("currentLangText");

    if (!langSwitch || !enBtn || !arBtn) return;

    function getLangSafe() {
      if (typeof getCurrentLang === "function") {
        return getCurrentLang() || "en";
      }
      return localStorage.getItem("lang") || "en";
    }

    function updateLangSwitchUI(lang) {
      const isAr = lang === "ar";

      langSwitch.classList.toggle("is-ar", isAr);

      enBtn.classList.toggle("active", !isAr);
      arBtn.classList.toggle("active", isAr);

      enBtn.setAttribute("aria-selected", !isAr ? "true" : "false");
      arBtn.setAttribute("aria-selected", isAr ? "true" : "false");

      if (currentLangText) {
        currentLangText.textContent = isAr ? "العربية" : "English";
      }
    }

    function setLangSafe(lang) {
      if (typeof setLanguage === "function") {
        setLanguage(lang);
        return;
      }

      if (typeof changeLanguage === "function") {
        changeLanguage(lang);
        return;
      }

      localStorage.setItem("lang", lang);
      document.documentElement.lang = lang;
      document.documentElement.dir = lang === "ar" ? "rtl" : "ltr";
      document.dispatchEvent(new CustomEvent("languageChanged"));
    }

    enBtn.addEventListener("click", function () {
      setLangSafe("en");
      updateLangSwitchUI("en");
    });

    arBtn.addEventListener("click", function () {
      setLangSafe("ar");
      updateLangSwitchUI("ar");
    });

    document.addEventListener("languageChanged", function () {
      updateLangSwitchUI(getLangSafe());
    });

    updateLangSwitchUI(getLangSafe());
  })();
</script>

<script>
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
</script>

</body>
</html>

