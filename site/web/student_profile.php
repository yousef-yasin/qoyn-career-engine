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

// Header profile photo / initials -- same source and computation as
// student-dashboard.php's own header, so the two render identically.
$full_name = isset($_SESSION["full_name"]) ? trim($_SESSION["full_name"]) : "";
$email     = isset($_SESSION["email"]) ? trim($_SESSION["email"]) : "";

require_once __DIR__ . "/../utbn-backend/api/db.php";

$user_id = (int)($_SESSION["user_id"] ?? 0);

$avatar_initial = "U";
if ($full_name !== "") {
  $avatar_initial = mb_strtoupper(mb_substr($full_name, 0, 1, "UTF-8"), "UTF-8");
} elseif ($email !== "") {
  $avatar_initial = strtoupper(substr($email, 0, 1));
}

require_once __DIR__ . "/../utbn-backend/api/avatar_helper.php";
$avatar_url = qoyn_avatar_url(qoyn_get_avatar_path($conn, $user_id));
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title>QOYN - My Profile Phase 2</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@700;800;900&family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="assets/js/i18n.js"></script>

<style>
:root{
  --navy:#0A2E5D;
  --blue:#2f6fb5;
  --yellow:#FFC24A;
  --bg:#f7f9fc;
  --card:#ffffff;
  --text:#0f2344;
  --muted:#718096;
  --line:#e8edf5;
  --success:#10b981;
  --danger:#ef4444;
  --pending:#f59e0b;
  --shadow:0 8px 24px rgba(15,35,75,.055);
}

*{box-sizing:border-box}

body{
  margin:0;
  min-height:100vh;
   background:#ffffff;
  color:var(--text);
  font-family:"Poppins",sans-serif;
}

a,button,input,select{
  font-family:inherit;
}

/* =========================================================
   HEADER -- copied from student-dashboard.php's own header
   (structure, CSS values and behavior unchanged), scoped to this
   page. var(--navy)/var(--yellow) already equal student-dashboard.php's
   values; the box-shadow literal is hard-coded because --shadow differs
   on this page. Phases / Courses / Subscriptions links and the header
   coin balance are intentionally omitted here.
   ========================================================= */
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
  box-shadow: 0 10px 30px rgba(0,0,0,.08);
  padding: 12px 22px;
}

.nav-wrap .nav{
  max-width: 1200px;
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

.nav-monkey-wrap{
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  margin-left: 50px;
}

.nav-right .nav-monkey{
  height:60px;
  width:auto;
  display:block;
  margin-left:0;
}

.nav-wrap .logo{
  font-family:"Montserrat",sans-serif;
  font-weight:800;
  font-size: 28px;
  letter-spacing:.5px;
  color:var(--navy);
  text-decoration:none;
  user-select:none;
}

.nav-wrap .nav-spacer{display:none}

.nav-wrap .nav-links{
  display:flex;
  align-items:center;
  gap:18px;
  margin:0;
  padding:0;
  list-style:none;
  justify-content:center;
}

.nav-wrap .nav-links a{
  position:relative;
  text-decoration:none;
  color:#111;
  font-weight:500;
  font-size:15px;
  padding:10px 14px;
  border-radius: 999px;
  transition: color .2s ease, transform .2s ease, background .2s ease, font-weight .2s ease;
  white-space:nowrap;
}

.nav-wrap .nav-links > li > a:hover{
  color: var(--yellow);
  transform: translateY(-2px);
  font-weight:700;
}

.nav-wrap .nav-links a.active{
  background: var(--yellow);
  color:#fff !important;
  font-weight:800;
}

.nav-wrap .nav-logout{
  border: 1px solid rgba(10,46,93,.25);
  font-weight: 700;
  background: transparent;
}

.nav-wrap .nav-logout:hover{
  background: var(--navy);
  color:#fff !important;
}

.nav-wrap .avatar{
  width: 42px;
  height: 42px;
  border-radius: 999px;
  display:grid;
  place-items:center;
  text-decoration:none;
  background: rgba(10,46,93,.08);
  border: 1px solid rgba(10,46,93,.18);
  color: var(--navy);
  font-family:"Montserrat",sans-serif;
  font-weight:900;
  letter-spacing:.2px;
  transition: transform .18s ease, box-shadow .18s ease, background .18s ease, border-color .18s ease;
  box-shadow: 0 10px 22px rgba(0,0,0,.06);
  position: relative;
  overflow: hidden;
}

.nav-wrap .avatar:hover{
  transform: translateY(-2px);
  background: rgba(10,46,93,.12);
  border-color: rgba(10,46,93,.28);
  box-shadow: 0 16px 34px rgba(0,0,0,.10);
}

.qoyn-avatar-fill{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center;border-radius:inherit;display:block}

.avatar-dropdown{
  position: relative;
  display: inline-block;
}

.avatar-btn{
  cursor: pointer;
  border: none;
  outline: none;
}

.avatar-menu{
  position: absolute;
  top: calc(100% + 10px);
  right: 0;
  min-width: 180px;
  background: rgba(255,255,255,.98);
  border: 1px solid rgba(10,46,93,.10);
  border-radius: 18px;
  box-shadow: 0 18px 40px rgba(0,0,0,.12);
  padding: 10px;
  display: none;
  flex-direction: column;
  gap: 8px;
  z-index: 10000;
  backdrop-filter: blur(10px);
}

.avatar-dropdown.open .avatar-menu{
  display: flex;
}

.avatar-menu-item{
  text-decoration: none;
  color: var(--navy);
  background: #fff;
  border-radius: 14px;
  padding: 12px 14px;
  font-weight: 700;
  font-size: 14px;
  transition: background .18s ease, color .18s ease, transform .18s ease;
}

.avatar-menu-item:hover{
  background: var(--yellow);
  color: #fff;
  transform: translateY(-2px);
}

.nav-monkey-dropdown{
  position:relative;
  display:inline-block;
}

.monkey-btn{
  appearance:none;
  -webkit-appearance:none;
  border:0;
  outline:none;
  padding:0;
  margin:0;
  background:transparent;
  cursor:pointer;
  display:flex;
  align-items:center;
  justify-content:center;
}

.monkey-btn .nav-monkey{
  cursor:pointer;
}

.monkey-menu{
  top:calc(100% + 10px);
  right:0;
}

.nav-monkey-dropdown.open .monkey-menu{
  display:flex;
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
  direction:ltr;
}

.lang-switch-thumb{
  position:absolute;
  top:5px;
  left:5px;
  width:36px;
  height:36px;
  border-radius:50%;
  background: var(--navy);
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
  font-family:"Montserrat",sans-serif;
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

.qoyn-header-spacer{ height: 92px; }

@media (max-width: 1180px){
  .nav-wrap .nav{
    grid-template-columns: 150px minmax(0, 1fr) 210px;
    gap:12px;
  }
  .nav-center{ gap:12px; }
  .nav-wrap .nav-links{ gap:10px; }
  .nav-wrap .nav-links a{ padding:10px 10px; font-size:14px; }
  .lang-switch{ width:90px; }
}

@media (max-width: 640px){
  .lang-switch{ width:82px; height:44px; }
  .lang-switch-thumb{ width:34px; height:34px; }
  .lang-switch.is-ar .lang-switch-thumb{ left:43px; }
  .lang-option{ width:34px; height:34px; font-size:13px; }
}
.page{
  width:min(96%,1540px);
  margin:22px auto 34px;
  padding:0;
  background:#ffffff;
}

.profile-head{
  padding:0 0 10px;
  position:relative;
}

/* Purely decorative background flourish (dotted grid + thin arc + dot),
   visual-only -- aria-hidden, no id, not read by any script. */
.hero-decor{
  position:absolute;
  top:-8px;
  right:0;
  width:260px;
  height:170px;
  pointer-events:none;
  z-index:0;
}
.hero-decor::before{
  content:"";
  position:absolute;
  top:0; right:70px;
  width:120px; height:90px;
  background-image: radial-gradient(circle, #d7e1ef 1.4px, transparent 1.6px);
  background-size:14px 14px;
}
.hero-decor::after{
  content:"";
  position:absolute;
  top:16px; right:6px;
  width:190px; height:190px;
  border:1.5px solid #f0c874;
  border-radius:50%;
  clip-path: polygon(0 0, 100% 0, 100% 55%, 0 55%);
  opacity:.6;
}
.hero-dot{
  position:absolute;
  top:32px; right:20px;
  width:8px; height:8px;
  border-radius:50%;
  background:#f5b93a;
}

.breadcrumb{
  display:flex;
  align-items:center;
  gap:10px;
  color:#718096;
  font-size:13px;
  font-weight:600;
}

.hero-badge{
  width:42px;
  height:32px;
  border-radius:12px;
  background:#e9f2ff;
  color:#2f6fb5;
  display:inline-grid;
  place-items:center;
  font-weight:900;
  margin-right:8px;
}

.topbar-left{
  display:flex;
  align-items:flex-start;
  position:relative;
  z-index:1;
}

.title{
  margin:16px 0 6px;
  font-family:"Montserrat",sans-serif;
  color:var(--navy);
  font-size:31px;
  font-weight:900;
}

.subtitle{
  margin:0;
  color:#718096;
  font-size:14px;
}

.hero-glance{
  display:flex;
  gap:28px;
  margin-top:22px;
  border-bottom:1px solid #e8edf5;
}

.glance-chip{
  padding:0 0 12px;
  font-size:13px;
  color:#718096;
  font-weight:700;
}

.glance-chip:first-child{
  color:var(--navy);
  border-bottom:3px solid #2f6fb5;
}

.stats{
  display:grid;
  grid-template-columns:repeat(3,1fr);
  gap:16px;
  margin:16px 0;
}

.stat-card{
  background:#fff;
  border:1px solid var(--line);
  border-radius:14px;
  box-shadow:var(--shadow);
  padding:20px;
  min-height:118px;
  display:grid;
  grid-template-columns:58px 1fr 90px;
  grid-template-rows:auto auto auto 1fr;
  gap:4px 16px;
  align-items:start;
}

.stat-card::after{
  content:"";
  width:80px;
  height:38px;
  opacity:.9;
  background:
    linear-gradient(140deg, transparent 0 35%, rgba(47,111,181,.35) 36% 39%, transparent 40% 52%, rgba(47,111,181,.3) 53% 56%, transparent 57%),
    radial-gradient(circle at 20% 65%, rgba(47,111,181,.22) 0 3px, transparent 4px),
    radial-gradient(circle at 70% 30%, rgba(255,194,74,.28) 0 3px, transparent 4px);
}

.stat-top{display:contents}

.stat-icon{
  grid-column:1;
  grid-row:1 / 3;
  width:52px;
  height:52px;
  border-radius:50%;
  background:var(--navy);
  display:grid;
  place-items:center;
}

.stat-card:nth-child(2) .stat-icon{background:#F0A93E}
.stat-card:nth-child(3) .stat-icon{background:var(--navy)}

.stat-label{
  grid-column:2;
  margin:2px 0 4px;
  color:#718096;
  font-size:13px;
  font-weight:700;
}

.stat-value{
  grid-column:2;
  margin:0;
  color:var(--navy);
  font-family:"Montserrat",sans-serif;
  font-weight:900;
  font-size:28px;
}

.stat-underline{
  width:34px;
  height:3px;
  border-radius:2px;
  background:#F0A93E;
  margin:8px 0 10px;
  grid-column:2/3;
}

.stat-foot{
  grid-column:2/3;
  color:#718096;
  font-size:12px;
  line-height:1.6;
}

.filters{
  background:#fff;
  border:1px solid var(--line);
  border-radius:14px;
  box-shadow:var(--shadow);
  display:grid;
  grid-template-columns:1.1fr .8fr .8fr .8fr 1.5fr 54px;
  margin:14px 0;
  overflow:hidden;
}

.filter-box{
  min-height:54px;
  padding:9px 16px;
  border-right:1px solid var(--line);
  display:flex;
  flex-direction:column;
  justify-content:center;
  gap:3px;
}

.filter-box label{
  font-size:11px;
  color:#718096;
  font-weight:700;
}

.filter-box select,
.filter-box input{
  border:0;
  outline:0;
  background:transparent;
  color:#24364c;
  font-weight:700;
  width:100%;
}

.filter-icon{
  border:0;
  background:var(--navy);
  color:#fff;
  display:grid;
  place-items:center;
  cursor:pointer;
}

.sectionHead{
  padding:4px 0 8px;
}

.sectionTitle{
  margin:0;
  font-family:"Montserrat",sans-serif;
  color:var(--navy);
  font-size:22px;
  font-weight:900;
}

.section-underline{
  width:34px;
  height:3px;
  border-radius:2px;
  background:#F0A93E;
  margin:8px 0;
}

.sectionSub{
  margin:6px 0 0;
  color:#718096;
  font-size:13px;
}

.panel{
  background:#fff;
  border:1px solid var(--line);
  border-radius:14px;
  box-shadow:var(--shadow);
  overflow:hidden;
}

.tableWrap{overflow:auto}

.table{
  width:100%;
  min-width:1050px;
  border-collapse:collapse;
}

.table th{
  text-align:start;
  background:var(--navy);
  color:#fff;
  font-size:11px;
  font-weight:800;
  letter-spacing:.4px;
  text-transform:uppercase;
  padding:14px 16px;
  border-bottom:1px solid var(--line);
}

.table td{
  padding:14px 16px;
  border-bottom:1px solid var(--line);
  font-size:13px;
  vertical-align:middle;
}

.table tbody tr:hover{background:#fbfdff}

.project-cell{
  display:flex;
  align-items:center;
  gap:14px;
}

.project-avatar{
  width:46px;
  height:46px;
  border-radius:18px;
  display:grid;
  place-items:center;
  background:#f1f6ff;
  font-size:20px;
  flex:0 0 46px;
}

.project-name{
  font-weight:900;
  color:#172b4d;
  line-height:1.4;
}

.meta-row{
  display:flex;
  gap:7px;
  flex-wrap:wrap;
  color:#718096;
  font-size:11px;
  margin-top:5px;
}

.badge{
  display:inline-flex;
  padding:5px 9px;
  border-radius:999px;
  font-size:10px;
  font-weight:900;
  background:#eef2f7;
  color:#526173;
}

.b-pass{background:#dff8ed;color:#059669}
.b-fail{background:#fee2e2;color:#dc2626}
.b-pend{background:#fff2d6;color:#d97706}

.soft-text{
  color:#718096;
  font-size:12px;
  margin-top:5px;
}

.score-pill{
  color:var(--navy);
  font-weight:900;
}

.score-pill .dim{
  color:#718096;
  font-size:11px;
  margin-left:3px;
}

.coin-line .score-pill::before{
  content:"●";
  color:#f5b82e;
  margin-right:6px;
}

.score-stack,
.status-stack,
.coin-stack{
  display:flex;
  flex-direction:column;
  gap:6px;
}

.details-toggle{
  background:transparent;
  color:#2f6fb5;
  border:none;
  padding:0;
  font-weight:800;
  cursor:pointer;
}

.details-toggle::after{content:" →"}

.details{
  margin-top:10px;
  display:none;
}

.details.open{display:block}

.detailsCard{
  background:#f8fafc;
  border:1px solid #edf1f6;
  border-radius:14px;
  padding:12px;
  margin-top:8px;
}

.detailsTitle{
  color:var(--navy);
  font-weight:900;
  margin-bottom:8px;
}

.detailsLine{
  font-size:12px;
  color:#334155;
  line-height:1.7;
}

.details pre{
  background:#0f172a;
  color:#e2e8f0;
  padding:12px;
  border-radius:12px;
  overflow:auto;
  font-size:11px;
}

.note{
  margin-top:14px;
  background:#fff;
  border:1px solid var(--line);
  border-radius:14px;
  padding:14px;
  color:#718096;
  font-size:12px;
}

@media(max-width:1100px){
  .stats{grid-template-columns:1fr}
  .stat-card{grid-template-columns:54px 1fr}
  .stat-card::after{display:none}
  .filters{grid-template-columns:1fr}
  .filter-box{border-right:0;border-bottom:1px solid var(--line)}
}

@media(max-width:700px){
  .page{padding:18px 16px 30px}
  .topbar-left{flex-direction:column}
}
</style>
  <!-- Phone header layout (see the file's header comment). -->
  <link rel="stylesheet" href="assets/css/mobile-header.css">
</head>

<body>

<header class="nav-wrap" id="navWrap">
  <div class="progress"><div id="progressBar"></div></div>

  <nav class="nav">
    <a class="logo" href="student-dashboard.php#home">QOYN</a>

    <div class="nav-spacer"></div>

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
        <li><a data-section="home" href="student-dashboard.php#home" data-i18n="nav_home">Home</a></li>

        <li><a href="index.php" data-i18n="my_page">My page</a></li>

        <li><a href="my_phase3_results.php" data-i18n="phase3_results">Phase 3 Results</a></li>

        <li><a href="#" id="logoutBtn" class="nav-logout" data-i18n="logout">Logout</a></li>
      </ul>
    </div>

    <div class="nav-right">
      <div class="avatar-dropdown" id="avatarDropdown">
        <button class="avatar avatar-btn" id="avatarBtn" type="button" aria-label="My menu">
          <?php if ($avatar_url): ?>
            <img src="<?php echo htmlspecialchars($avatar_url); ?>" alt="" class="qoyn-avatar-fill">
          <?php else: ?>
            <?php echo htmlspecialchars($avatar_initial); ?>
          <?php endif; ?>
        </button>

        <div class="avatar-menu" id="avatarMenu">
          <a href="job_simulator.php" class="avatar-menu-item" data-i18n="portfolio">portfolio</a>
          <a href="settings.php" class="avatar-menu-item" data-i18n="settings_nav_link">Settings</a>
          <a href="student_profile.php" class="avatar-menu-item" data-i18n="achievement">achievement</a>
        </div>
      </div>

      <div class="nav-monkey-wrap">
        <img src="uploads/MONKEY.png" alt="QOYN Logo" class="nav-monkey">
      </div>
    </div>
  </nav>
</header>
<div class="qoyn-header-spacer" aria-hidden="true"></div>

<script>
  // ===== Navbar scroll behavior + progress -- exact copy of student-dashboard.php's =====
  (function () {
    const navWrap = document.getElementById("navWrap");
    const progressBar = document.getElementById("progressBar");
    if (!navWrap || !progressBar) return;

    function updateScrollUI(){
      const y = window.scrollY || document.documentElement.scrollTop;
      navWrap.classList.toggle("scrolled", y > 10);

      const doc = document.documentElement;
      const scrollTop = doc.scrollTop;
      const scrollHeight = doc.scrollHeight - doc.clientHeight;
      const p = scrollHeight > 0 ? (scrollTop / scrollHeight) * 100 : 0;
      progressBar.style.width = p.toFixed(2) + "%";
    }
    window.addEventListener("scroll", updateScrollUI, { passive:true });
    updateScrollUI();
  })();
</script>

<script>
  // ===== Avatar dropdown toggle (portfolio / settings / achievement) =====
  (function () {
    const avatarDropdown = document.getElementById("avatarDropdown");
    const avatarBtn = document.getElementById("avatarBtn");

    if (avatarDropdown && avatarBtn) {
      avatarBtn.addEventListener("click", function(e){
        e.preventDefault();
        e.stopPropagation();
        avatarDropdown.classList.toggle("open");
      });
    }

    document.addEventListener("click", function(e){
      if (avatarDropdown && !avatarDropdown.contains(e.target)) avatarDropdown.classList.remove("open");
    });
  })();
</script>

<script>
  // ===== Language switch -- exact copy of student-dashboard.php's =====
  (function () {
    const langSwitch = document.getElementById("langSwitch");
    const enBtn = document.getElementById("langOptionEn");
    const arBtn = document.getElementById("langOptionAr");
    const currentLangText = document.getElementById("currentLangText");

    if (!langSwitch || !enBtn || !arBtn) return;

    function getLangSafe() {
      if (typeof getCurrentLang === "function") return getCurrentLang() || "en";
      return localStorage.getItem("lang") || "en";
    }

    function updateLangSwitchUI(lang) {
      const isAr = lang === "ar";
      langSwitch.classList.toggle("is-ar", isAr);
      enBtn.classList.toggle("active", !isAr);
      arBtn.classList.toggle("active", isAr);
      enBtn.setAttribute("aria-selected", !isAr ? "true" : "false");
      arBtn.setAttribute("aria-selected", isAr ? "true" : "false");
      if (currentLangText) currentLangText.textContent = isAr ? "العربية" : "English";
    }

    function setLangSafe(lang) {
      if (typeof setLanguage === "function") { setLanguage(lang); return; }
      if (typeof changeLanguage === "function") { changeLanguage(lang); return; }
      localStorage.setItem("lang", lang);
      document.documentElement.lang = lang;
      document.documentElement.dir = lang === "ar" ? "rtl" : "ltr";
      document.dispatchEvent(new CustomEvent("languageChanged"));
    }

    enBtn.addEventListener("click", function () { setLangSafe("en"); updateLangSwitchUI("en"); });
    arBtn.addEventListener("click", function () { setLangSafe("ar"); updateLangSwitchUI("ar"); });
    document.addEventListener("languageChanged", function () { updateLangSwitchUI(getLangSafe()); });
    updateLangSwitchUI(getLangSafe());
  })();
</script>

<script>
  // ===== Logout -- exact copy of student-dashboard.php's =====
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

<div class="page">

  <section class="profile-head">
    <div class="hero-decor" aria-hidden="true"><span class="hero-dot"></span></div>
    <div class="topbar-left">
      <div class="hero-badge">P2</div>

      <div>
        <div class="breadcrumb">
          <span>Student Center</span>
          <span>›</span>
          <span>Phase 2 Overview</span>
        </div>

        <h1 class="title">My Profile - Phase 2</h1>
        <p class="subtitle">Shows AI + Company + Final + Coins for each project</p>

        <div class="hero-glance">
          <span class="glance-chip">AI Review</span>
          <span class="glance-chip">Company Review</span>
          <span class="glance-chip">Final Score</span>
          <span class="glance-chip">Coins Tracking</span>
        </div>
      </div>
    </div>
  </section>

  <section class="stats">
    <div class="stat-card">
      <div class="stat-top">
        <p class="stat-label">Submissions Count</p>
        <div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" width="22" height="22"><rect x="5" y="3" width="14" height="18" rx="2" stroke="#fff" stroke-width="1.8"/><path d="M8 8h8M8 12h8M8 16h5" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/></svg></div>
      </div>
      <p class="stat-value" id="stat_subs">—</p>
      <div class="stat-underline"></div>
      <div class="stat-foot">Track how many phase 2 submissions are already recorded on your profile.</div>
    </div>

    <div class="stat-card">
      <div class="stat-top">
        <p class="stat-label">Best Final Score</p>
        <div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" width="22" height="22"><path d="M8 4h8v4a4 4 0 0 1-8 0V4Z" stroke="#fff" stroke-width="1.8" stroke-linejoin="round"/><path d="M8 5H5a3 3 0 0 0 3 5M16 5h3a3 3 0 0 1-3 5" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/><path d="M12 12v3M9 19h6M10 19v-2a2 2 0 0 1 2-2 2 2 0 0 1 2 2v2" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
      </div>
      <p class="stat-value" id="stat_best">—</p>
      <div class="stat-underline"></div>
      <div class="stat-foot">Shows your top visible result based on the final review or the best available score.</div>
    </div>

    <div class="stat-card">
      <div class="stat-top">
        <p class="stat-label">Total Coins Earned</p>
        <div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" width="22" height="22"><circle cx="12" cy="12" r="8" stroke="#fff" stroke-width="1.8"/><circle cx="12" cy="12" r="4.2" stroke="#fff" stroke-width="1.8"/><circle cx="12" cy="12" r="1" fill="#fff"/></svg></div>
      </div>
      <p class="stat-value" id="stat_coins">—</p>
      <div class="stat-underline"></div>
      <div class="stat-foot">A quick summary of all earned coins collected across your displayed projects.</div>
    </div>
  </section>

  <section class="filters">
    <div class="filter-box">
      <label>All Projects</label>
      <select id="projectFilter">
        <option value="">All projects</option>
      </select>
    </div>

    <div class="filter-box">
      <label>Status</label>
      <select id="statusFilter">
        <option value="">All</option>
        <option value="SUBMITTED">Submitted</option>
        <option value="REVIEWED">Reviewed</option>
        <option value="PASS">Pass</option>
        <option value="PENDING">Pending</option>
      </select>
    </div>

    <div class="filter-box">
      <label>AI Model</label>
      <select id="aiFilter">
        <option value="">All</option>
      </select>
    </div>

    <div class="filter-box">
      <label>Company</label>
      <select id="companyFilter">
        <option value="">All</option>
      </select>
    </div>

    <div class="filter-box">
      <label>Search</label>
      <input id="searchInput" type="search" placeholder="Search projects...">
    </div>

    <button class="filter-icon" type="button" onclick="resetFilters()" aria-label="Reset filters">
      <svg viewBox="0 0 24 24" fill="none" width="18" height="18"><path d="M4 6h16M4 12h16M4 18h16" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/><circle cx="9" cy="6" r="2" fill="#fff"/><circle cx="15" cy="12" r="2" fill="#fff"/><circle cx="9" cy="18" r="2" fill="#fff"/></svg>
    </button>
  </section>

  <section class="sectionHead">
    <h2 class="sectionTitle">My Submissions</h2>
    <div class="section-underline"></div>
    <p class="sectionSub">Professional summary of your project submissions, review stages, and detailed feedback.</p>
  </section>

  <section class="panel">
    <div class="tableWrap">
      <table class="table">
        <thead>
          <tr>
            <th>Project</th>
            <th>Status</th>
            <th>AI</th>
            <th>Company</th>
            <th>Final</th>
            <th>Coins</th>
            <th>Details</th>
          </tr>
        </thead>
        <tbody id="rows">
          <tr>
            <td colspan="7">Loading...</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>

  <div class="note">
    Note: If the Company Review has not happened yet, Company/Final will appear empty.
  </div>
</div>

<script>
const API_URL = "../utbn-backend/api/student_profile_phase2.php";
let PROFILE_ITEMS = [];

// "Total Coins Earned" must reflect the student's real, current coin
// balance (the same authoritative source the header's live coin counter
// and every other page already use) -- NOT a client-side sum of
// phase2_submissions.coins_awarded across every historical row. A student
// who resubmits the same project multiple times gets a coins_awarded row
// per attempt, so summing them all inflates the total far past their real
// balance. coins.php already computes the correct value (coins_total =
// users.coins); fetched once, alongside the submissions list.
let REAL_COINS_TOTAL = null;
async function loadRealCoinsTotal(){
  try{
    const r = await fetch("../utbn-backend/api/coins.php", { credentials: "include" });
    const data = await r.json();
    if (data.ok) REAL_COINS_TOTAL = Number(data.coins_total || 0);
  }catch(e){}
}

if (typeof window.t !== "function") {
  window.t = function(key){ return key.replaceAll("_", " "); };
}

function esc(s){
  return String(s ?? "").replace(/[&<>"']/g, (c) => ({
    "&":"&amp;",
    "<":"&lt;",
    ">":"&gt;",
    '"':"&quot;",
    "'":"&#39;"
  }[c]));
}

function badge(dec){
  const d = String(dec || "").toUpperCase();

  if (d === "PASS") return `<span class="badge b-pass">PASS</span>`;
  if (d === "FAIL") return `<span class="badge b-fail">FAIL</span>`;
  if (d === "PENDING") return `<span class="badge b-pend">PENDING</span>`;
  if (d === "NEEDS_FIX") return `<span class="badge b-pend">NEEDS_FIX</span>`;
  if (d === "SUBMITTED") return `<span class="badge b-pass">SUBMITTED</span>`;
  if (d === "REVIEWED") return `<span class="badge">REVIEWED</span>`;

  return `<span class="badge">${esc(d || "-")}</span>`;
}

function fmtScore(x){
  if (x === null || x === undefined || x === "") {
    return `<span class="soft-text">—</span>`;
  }

  return `<span class="score-pill"><span>${esc(x)}</span><span class="dim">/100</span></span>`;
}

function projectIcon(index){
  const icons = ["🤖","✂️","🏗️","🌐","📄","🧠","⚙️"];
  return icons[index % icons.length];
}

function renderStats(items){
  document.getElementById("stat_subs").textContent = items.length;

  let best = null;
  let coinsSum = 0;

  for (const it of items){
    const finalScore = it.final?.score;
    const aiScore = it.ai?.score;
    const scorePick = (finalScore !== null && finalScore !== undefined) ? finalScore : aiScore;

    if (scorePick !== null && scorePick !== undefined && scorePick !== "") {
      if (best === null || Number(scorePick) > Number(best)) {
        best = scorePick;
      }
    }

    coinsSum += Number(it.coins?.awarded || 0);
  }

  document.getElementById("stat_best").textContent = best === null ? "—" : `${best}/100`;
  // Prefer the real account balance (coins.php); only fall back to the
  // (potentially inflated, see loadRealCoinsTotal()'s comment) local sum
  // if that fetch genuinely failed, so this never regresses to showing
  // nothing.
  const coinsToShow = REAL_COINS_TOTAL !== null ? REAL_COINS_TOTAL : coinsSum;
  document.getElementById("stat_coins").textContent = coinsToShow.toLocaleString();
}

function getFilteredItems(){
  const search = String(document.getElementById("searchInput")?.value || "").toLowerCase().trim();
  const status = String(document.getElementById("statusFilter")?.value || "").toUpperCase();
  const ai = String(document.getElementById("aiFilter")?.value || "").toLowerCase();
  const project = String(document.getElementById("projectFilter")?.value || "").toLowerCase();

  return PROFILE_ITEMS.filter(it => {
    const title = String(it.project_title || "").toLowerCase();
    const st = String(it.status || "").toUpperCase();
    const model = String(it.ai?.ai_model || "").toLowerCase();

    if (search && !title.includes(search)) return false;
    if (project && title !== project) return false;
    if (status && !st.includes(status) && String(it.ai?.decision || "").toUpperCase() !== status) return false;
    if (ai && model !== ai) return false;

    return true;
  });
}

function renderRows(items){
  const tbody = document.getElementById("rows");

  if (!items.length){
    tbody.innerHTML = `<tr><td colspan="7">No submissions found.</td></tr>`;
    return;
  }

  tbody.innerHTML = items.map((it, index) => {
    const sid = it.submission_id;
    const proj = esc(it.project_title || ("Project #" + it.project_id));
    const status = esc(it.status || "-");

    const aiS = it.ai?.score ?? null;
    const aiD = it.ai?.decision ?? "";
    const coS = it.company?.score ?? null;
    const coD = it.company?.decision ?? "";
    const fiS = it.final?.score ?? null;
    const fiD = it.final?.decision ?? "";

    const coinsA = Number(it.coins?.awarded || 0);
    const coinsT = Number(it.coins?.total || 0);

    const aiFeedback = it.ai?.feedback || "—";
    const coFeedback = it.company?.feedback || "—";
    const fiFeedback = it.final?.feedback || "—";

    const aiFixes = it.ai?.fixes || [];
    const coFixes = it.company?.fixes || [];
    const fiFixes = it.final?.fixes || [];

    return `
      <tr>
        <td>
          <div class="project-cell">
            <div class="project-avatar">${projectIcon(index)}</div>
            <div>
              <div class="project-name">${proj}</div>
              <div class="meta-row">
                <span>Submission #${esc(sid)}</span>
                <span>•</span>
                <span>${esc(it.created_at || "")}</span>
              </div>
              <div class="soft-text">AI Model: ${esc(it.ai?.ai_model || "-")}</div>
            </div>
          </div>
        </td>

        <td>
          <div class="status-stack">
            <div>${badge(status)}</div>
            <div class="soft-text">Mode: ${esc(it.review_mode || "-")}</div>
          </div>
        </td>

        <td>
          <div class="score-stack">
            <div>${fmtScore(aiS)}</div>
            <div>${badge(aiD)}</div>
          </div>
        </td>

        <td>
          <div class="score-stack">
            <div>${fmtScore(coS)}</div>
            <div>${badge(coD)}</div>
          </div>
        </td>

        <td>
          <div class="score-stack">
            <div>${fmtScore(fiS)}</div>
            <div>${badge(fiD)}</div>
          </div>
        </td>

        <td>
          <div class="coin-stack">
            <div class="coin-line">
              <span class="score-pill"><span>${coinsA.toLocaleString()}</span></span>
            </div>
            <div class="soft-text">earned</div>
            <div class="soft-text">eligibility: ${coinsT.toLocaleString()}</div>
          </div>
        </td>

        <td style="min-width:220px">
          <button class="details-toggle" type="button" onclick="toggleDetails(${sid})">
            View Details
          </button>

          <div class="details" id="det_${sid}">
            <div class="detailsCard">
              <div class="detailsTitle">Feedback</div>
              <div class="detailsLine"><b>AI:</b> ${esc(aiFeedback)}</div>
              <div class="detailsLine"><b>Company:</b> ${esc(coFeedback)}</div>
              <div class="detailsLine"><b>Final:</b> ${esc(fiFeedback)}</div>
            </div>

            <div class="detailsCard">
              <div class="detailsTitle">Fixes</div>
              <pre>${esc(JSON.stringify({ aiFixes, coFixes, fiFixes }, null, 2))}</pre>
            </div>
          </div>
        </td>
      </tr>
    `;
  }).join("");
}

function toggleDetails(id){
  const el = document.getElementById("det_" + id);
  if (!el) return;
  el.classList.toggle("open");
}

function renderFiltered(){
  renderRows(getFilteredItems());
}

function populateFilters(items){
  const projectFilter = document.getElementById("projectFilter");
  const aiFilter = document.getElementById("aiFilter");

  const projects = [...new Set(items.map(x => String(x.project_title || "").trim()).filter(Boolean))];
  const models = [...new Set(items.map(x => String(x.ai?.ai_model || "").trim()).filter(Boolean))];

  projectFilter.innerHTML = `<option value="">All projects</option>` + projects.map(p => {
    return `<option value="${esc(p.toLowerCase())}">${esc(p)}</option>`;
  }).join("");

  aiFilter.innerHTML = `<option value="">All</option>` + models.map(m => {
    return `<option value="${esc(m.toLowerCase())}">${esc(m)}</option>`;
  }).join("");
}

function resetFilters(){
  document.getElementById("projectFilter").value = "";
  document.getElementById("statusFilter").value = "";
  document.getElementById("aiFilter").value = "";
  document.getElementById("companyFilter").value = "";
  document.getElementById("searchInput").value = "";
  renderFiltered();
}

async function loadData(){
  const tbody = document.getElementById("rows");
  tbody.innerHTML = `<tr><td colspan="7">Loading...</td></tr>`;

  try{
    const [r] = await Promise.all([
      fetch(API_URL, { credentials: "include" }),
      loadRealCoinsTotal()
    ]);
    const data = await r.json();

    if (!r.ok || !data.ok) {
      throw new Error(data?.error || "API_FAILED");
    }

    PROFILE_ITEMS = Array.isArray(data.items) ? data.items : [];
    renderStats(PROFILE_ITEMS);
    populateFilters(PROFILE_ITEMS);
    renderRows(PROFILE_ITEMS);

  }catch(e){
    tbody.innerHTML = `
      <tr>
        <td colspan="7" style="color:#b91c1c;font-weight:800">
          Failed loading data: ${esc(e.message)}
        </td>
      </tr>
    `;
  }
}

document.addEventListener("DOMContentLoaded", () => {
  const langDropdown = document.getElementById("langDropdown");
  const langTrigger = document.getElementById("langTrigger");

  langTrigger?.addEventListener("click", () => {
    langDropdown?.classList.toggle("open");
  });

  document.querySelectorAll(".lang-option").forEach(btn => {
    btn.addEventListener("click", () => {
      const lang = btn.dataset.lang;
      localStorage.setItem("lang", lang);

      if (typeof setLanguage === "function") {
        setLanguage(lang);
      }

      document.getElementById("currentLangText").textContent = lang === "ar" ? "العربية" : "English";
      langDropdown?.classList.remove("open");
    });
  });

  ["searchInput","projectFilter","statusFilter","aiFilter","companyFilter"].forEach(id => {
    document.getElementById(id)?.addEventListener("input", renderFiltered);
    document.getElementById(id)?.addEventListener("change", renderFiltered);
  });

  loadData();
});

document.addEventListener("languageChanged", () => {
  renderStats(PROFILE_ITEMS);
  renderRows(getFilteredItems());
});
</script>
</body>
</html>