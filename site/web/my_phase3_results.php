<?php
$secure = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off");

if (session_status() === PHP_SESSION_NONE) {
  if (defined("PHP_VERSION_ID") && PHP_VERSION_ID >= 70300) {
    session_set_cookie_params([
      "lifetime" => 0,
      "path"     => "/",
      "secure"   => $secure,
      "httponly" => true,
      "samesite" => "Lax",
    ]);
  } else {
    session_set_cookie_params(0, "/");
  }
  session_start();
}

if (!isset($_SESSION["user_id"])) {
  header("Location: login.html");
  exit;
}

// Header profile photo / initials -- same source and computation as
// student_profile.php's own header, so the two render identically.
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
  <title data-i18n="phase3_results_title">Phase 3 Results</title>

  <link rel="stylesheet" href="assets/css/style.css"/>
  <script src="assets/js/i18n.js"></script>

 <style>
  :root{
    --navy:#0A2E5D;
    --navyHover:#144270;
    --navySoft:#1d4f85;
    --yellow:#FFC24A;
    --yellowSoft:#ffd778;
    --bg:#F6F7F9;
    --bg-2:#eef3f9;
    --card:#ffffff;
    --text:#0f172a;
    --muted:#64748b;
    --line:#e5e7eb;
    --line-2:rgba(10,46,93,.10);
    --shadow:0 18px 45px rgba(10,46,93,.08);
    --shadow-sm:0 10px 24px rgba(15,23,42,.06);
    --shadow-lg:0 24px 55px rgba(10,46,93,.14);
    --r:18px;
    --r-lg:28px;
    --r-md:22px;
    --green:#10b981;
    --red:#ef4444;
    --orange:#f59e0b;
  }

  *{box-sizing:border-box}

 body{
  margin:0;
  color:var(--text);
  font-family:"Poppins", system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
  background:
    radial-gradient(circle at 10% 10%, rgba(255,194,74,.14), transparent 22%),
    radial-gradient(circle at 90% 12%, rgba(10,46,93,.07), transparent 24%),
    linear-gradient(180deg, #f8fbff 0%, #f3f6fb 48%, #eef3f8 100%);
}

  .wrap{
  width:100%;
  margin:0;
  padding:0 0 42px;
}

  .topbar{
  width:100%;
  display:flex;
  gap:16px;
  align-items:center;
  justify-content:space-between;
  margin:0 0 18px;
  padding:26px 32px;
  border:none;
  border-radius:0;
  background:linear-gradient(90deg, rgba(255,255,255,.92) 0%, rgba(244,248,253,.96) 100%);
  box-shadow:none;
  flex-wrap:wrap;
  position:relative;
  overflow:hidden;
  min-height:120px;
}


  .topbar::before{
    content:"";
    position:absolute;
    top:-45px;
    right:-45px;
    width:140px;
    height:140px;
    border-radius:50%;
    background:rgba(255,194,74,.15);
    pointer-events:none;
  }

  .topbar::after{
    content:"";
    position:absolute;
    bottom:-50px;
    left:-40px;
    width:130px;
    height:130px;
    border-radius:50%;
    background:rgba(10,46,93,.06);
    pointer-events:none;
  }

  .topbar-left,
  .topbar-right{
    position:relative;
    z-index:2;
  }

  .topbar-left{
    display:flex;
    flex-direction:column;
    gap:5px;
  }

  .title{
    font-size:28px;
    font-weight:900;
    color:var(--navy);
    margin:0;
    letter-spacing:-.6px;
    line-height:1.15;
  }

  .subtitle{
    color:var(--muted);
    font-size:13px;
    margin:0;
    line-height:1.8;
  }

  .topbar-right{
    display:flex;
    align-items:center;
    gap:10px;
    flex-wrap:wrap;
  }

  .actions{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    align-items:center;
  }

  .btn{
    background:linear-gradient(135deg, var(--navy) 0%, var(--navySoft) 100%);
    color:#fff;
    border:0;
    padding:11px 15px;
    border-radius:14px;
    cursor:pointer;
    font-weight:800;
    text-decoration:none;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:8px;
    transition:transform .18s ease, box-shadow .18s ease, background .18s ease, border-color .18s ease;
    box-shadow:0 14px 28px rgba(10,46,93,.16);
    font-size:13px;
  }

  .btn:hover{
    transform:translateY(-2px);
    background:linear-gradient(135deg, var(--navyHover) 0%, var(--navy) 100%);
    box-shadow:0 20px 42px rgba(10,46,93,.22);
  }

  .btn.secondary{
    background:#fff;
    color:var(--navy);
    border:1px solid rgba(10,46,93,.12);
    box-shadow:0 8px 18px rgba(15,23,42,.04);
  }

  .btn.secondary:hover{
    border-color:rgba(10,46,93,.20);
    background:#fdfefe;
  }

  .grid{
    display:grid;
    grid-template-columns:repeat(4, minmax(0,1fr));
    gap:14px;
    margin-bottom:18px;
  }

  .card{
    background:rgba(255,255,255,.92);
    border:1px solid rgba(255,255,255,.75);
    backdrop-filter:blur(8px);
    -webkit-backdrop-filter:blur(8px);
    border-radius:26px;
    padding:18px;
    box-shadow:var(--shadow-sm);
    position:relative;
    overflow:hidden;
  }

  .card::before{
    content:"";
    position:absolute;
    top:-35px;
    right:-30px;
    width:90px;
    height:90px;
    border-radius:22px;
    background:rgba(255,194,74,.08);
    transform:rotate(18deg);
    pointer-events:none;
  }

  .k{
    color:var(--muted);
    font-size:12px;
    margin-bottom:8px;
    font-weight:600;
    text-transform:uppercase;
    letter-spacing:.4px;
    position:relative;
    z-index:2;
  }

  .v{
    font-weight:900;
    font-size:28px;
    color:var(--navy);
    line-height:1;
    position:relative;
    z-index:2;
  }

  .sectionHead{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    align-items:center;
    justify-content:space-between;
    margin-bottom:14px;
    position:relative;
    z-index:2;
  }

  .sectionTitle{
    font-weight:900;
    color:var(--navy);
    font-size:20px;
    margin:0;
    letter-spacing:-.3px;
  }

  .muted{
    color:var(--muted);
    font-size:13px;
    line-height:1.8;
  }

  .tableWrap{
    overflow:auto;
    border:1px solid var(--line);
    border-radius:20px;
    background:#fff;
    box-shadow:inset 0 1px 0 rgba(255,255,255,.7);
  }

  .table{
    width:100%;
    border-collapse:separate;
    border-spacing:0;
    min-width:1100px;
  }

  .table th,
  .table td{
    padding:14px 12px;
    border-bottom:1px solid var(--line);
    font-size:14px;
    vertical-align:top;
    text-align:start;
  }

  .table th{
    position:sticky;
    top:0;
    background:var(--navy);
    color:#fff;
    font-weight:800;
    letter-spacing:.4px;
    white-space:nowrap;
    z-index:1;
  }

  .table tbody tr{
    transition:background .18s ease;
  }

  .table tbody tr:hover{
    background:rgba(10,46,93,.02);
  }

  .table tbody tr:last-child td{
    border-bottom:0;
  }

  .badge{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    padding:6px 11px;
    border-radius:999px;
    font-weight:800;
    font-size:12px;
    border:1px solid var(--line);
    background:#fff;
    white-space:nowrap;
    min-width:84px;
  }

  .b-pass{
    color:#065f46;
    background:rgba(16,185,129,.08);
    border-color:rgba(16,185,129,.22);
  }

  .b-fail{
    color:#991b1b;
    background:rgba(239,68,68,.08);
    border-color:rgba(239,68,68,.22);
  }

  .b-pend{
    color:#92400e;
    background:rgba(245,158,11,.10);
    border-color:rgba(245,158,11,.28);
  }

  .link{
    color:var(--navy);
    font-weight:800;
    text-decoration:none;
    word-break:break-word;
  }

  .link:hover{
    text-decoration:underline;
  }

  .details{
    margin-top:12px;
    border-top:1px dashed rgba(10,46,93,.16);
    padding-top:12px;
    display:none;
  }

  .details.open{
    display:block;
    animation:fadeSlide .2s ease;
  }

  @keyframes fadeSlide{
    from{
      opacity:0;
      transform:translateY(-4px);
    }
    to{
      opacity:1;
      transform:translateY(0);
    }
  }

  .detailsCard{
    background:linear-gradient(180deg, #fbfdff 0%, #f7faff 100%);
    border:1px solid rgba(10,46,93,.08);
    border-radius:16px;
    padding:12px;
    margin-bottom:10px;
    box-shadow:0 6px 14px rgba(15,23,42,.03);
  }

  .detailsTitle{
    font-weight:900;
    color:var(--navy);
    margin-bottom:8px;
    font-size:14px;
  }

  .toggleBtn{
    border:1px solid rgba(10,46,93,.15);
    background:#fff;
    color:var(--navy);
    border-radius:12px;
    padding:9px 12px;
    cursor:pointer;
    font-weight:800;
    transition:all .18s ease;
    box-shadow:0 6px 14px rgba(15,23,42,.04);
  }

  .toggleBtn:hover{
    background:rgba(10,46,93,.05);
    border-color:rgba(10,46,93,.24);
    transform:translateY(-1px);
  }

  .emptyState,
  .loadingState{
    text-align:center;
    padding:36px 20px;
    color:var(--muted);
    font-size:14px;
    line-height:1.9;
    background:linear-gradient(180deg, #fbfdff 0%, #f8fbff 100%);
    border:1px dashed rgba(10,46,93,.14);
    border-radius:18px;
  }

  ul.clean{
    margin:8px 0 0;
    padding-inline-start:18px;
  }

  ul.clean li{
    margin-bottom:6px;
    line-height:1.8;
  }

  @media (max-width:980px){
    .grid{
      grid-template-columns:repeat(2, minmax(0,1fr));
    }
  }

  @media (max-width:640px){
    .wrap{
      padding:16px;
    }

   

    .title{
      font-size:23px;
    }

    .grid{
      grid-template-columns:1fr;
    }

    

   

    .card{
      padding:16px;
      border-radius:22px;
    }

    .sectionTitle{
      font-size:18px;
    }

    .v{
      font-size:24px;
    }
  }
  /* =========================================================
     HEADER -- copied from student_profile.php's own header
     (structure, CSS values and behavior unchanged), scoped to this
     page. The "Phase 3 Results" nav link is intentionally omitted
     here since this page IS Phase 3 Results.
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

/* ===== PAGE SIZE SAME AS OTHER PAGES ===== */

.page-title-box,
.grid,
.wrap > .card{
  width:calc(100% - 130px);
  max-width:1360px;
  margin-left:auto;
  margin-right:auto;
}

.page-title-box{
  margin-top:50px;
  margin-bottom:22px;
  position:relative;
}

.grid{
  margin-bottom:18px;
}

.wrap > .card{
  margin-top:0;
}

/* Purely decorative background flourish, visual-only -- aria-hidden, no id, not read by any script. */
.hero-decor{
  position:absolute;
  top:-10px;
  right:0;
  width:220px;
  height:150px;
  pointer-events:none;
  z-index:0;
}
.hero-decor::before{
  content:"";
  position:absolute;
  top:0; right:60px;
  width:110px; height:80px;
  background-image: radial-gradient(circle, #d7e1ef 1.4px, transparent 1.6px);
  background-size:14px 14px;
}
.hero-decor::after{
  content:"";
  position:absolute;
  top:14px; right:4px;
  width:170px; height:170px;
  border:1.5px solid #f0c874;
  border-radius:50%;
  clip-path: polygon(0 0, 100% 0, 100% 55%, 0 55%);
  opacity:.6;
}
.hero-dot{
  position:absolute;
  top:28px; right:16px;
  width:8px; height:8px;
  border-radius:50%;
  background:#f5b93a;
}

.section-underline{
  width:34px;
  height:3px;
  border-radius:2px;
  background:var(--yellow);
  margin:8px 0 0;
}

/* يخلي كروت الإحصائيات صح */
.grid .card{
  width:auto;
  max-width:none;
  margin:0;
  display:grid;
  grid-template-columns:56px 1fr;
  grid-template-rows:auto auto 1fr;
  gap:2px 14px;
  align-items:start;
}

.stat-icon{
  grid-column:1;
  grid-row:1/3;
  width:50px;
  height:50px;
  border-radius:50%;
  display:grid;
  place-items:center;
  background:var(--navy);
}

.grid .card:nth-child(2) .stat-icon{background:#10b981}
.grid .card:nth-child(3) .stat-icon{background:#ef4444}
.grid .card:nth-child(4) .stat-icon{background:#f59e0b}

.grid .card .k{
  grid-column:2;
  grid-row:1;
  margin-bottom:0;
}

.grid .card .v{
  grid-column:2;
  grid-row:2;
}

.stat-underline{
  width:30px;
  height:3px;
  border-radius:2px;
  background:var(--yellow);
  margin-top:8px;
  grid-column:2;
}

/* يخفي تأثير التوب بار القديم لأنه انحذف */
.topbar{
  display:none;
}

@media(max-width:900px){
  .page-title-box,
  .grid,
  .wrap > .card{
    width:calc(100% - 36px);
  }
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

<div class="wrap">

<section class="page-title-box">
  <div class="hero-decor" aria-hidden="true"><span class="hero-dot"></span></div>
  <h1 class="title" data-i18n="phase3_results_header">Phase 3 — Results</h1>
  <p class="subtitle" data-i18n="phase3_results_subtitle">
    View your interview simulations, scores, verdicts, and feedback
  </p>
</section>

  <div class="grid">
    <div class="card">
      <div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" width="22" height="22"><rect x="5" y="3" width="14" height="18" rx="2" stroke="#fff" stroke-width="1.8"/><path d="M8 8h8M8 12h8M8 16h5" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/></svg></div>
      <div class="k" data-i18n="total">Total</div>
      <div class="v" id="statTotal">0</div>
      <div class="stat-underline"></div>
    </div>

    <div class="card">
      <div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" width="22" height="22"><circle cx="12" cy="12" r="9" stroke="#fff" stroke-width="1.8"/><path d="M8 12.5l2.5 2.5L16 9.5" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
      <div class="k" data-i18n="passed">Passed</div>
      <div class="v" id="statPassed">0</div>
      <div class="stat-underline"></div>
    </div>

    <div class="card">
      <div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" width="22" height="22"><circle cx="12" cy="12" r="9" stroke="#fff" stroke-width="1.8"/><path d="M9 9l6 6M15 9l-6 6" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/></svg></div>
      <div class="k" data-i18n="failed">Failed</div>
      <div class="v" id="statFailed">0</div>
      <div class="stat-underline"></div>
    </div>

    <div class="card">
      <div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" width="22" height="22"><circle cx="12" cy="12" r="9" stroke="#fff" stroke-width="1.8"/><path d="M12 7v5l3.5 2" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
      <div class="k" data-i18n="pending">PENDING</div>
      <div class="v" id="statPending">0</div>
      <div class="stat-underline"></div>
    </div>
  </div>

  <div class="card">
    <div class="sectionHead">
      <div>
        <h2 class="sectionTitle" data-i18n="phase3_results_list">Phase 3 Results</h2>
        <div class="section-underline"></div>
      </div>
      <span class="muted" data-i18n="phase3_results_description">Here you can see all your submissions and results with company evaluation.</span>
    </div>

    <div id="resultsBox" class="loadingState" data-i18n="loading">Loading...</div>
  </div>

</div>

<script>
  // ===== Navbar scroll behavior + progress -- exact copy of student_profile.php's =====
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
  // ===== Language switch -- exact copy of student_profile.php's =====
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
  // ===== Logout -- exact copy of student_profile.php's =====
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

<script>
const API_BASE = "../utbn-backend/api";
let PHASE3_RESULTS = [];

function esc(s){
  return (s ?? "").toString()
    .replaceAll("&","&amp;")
    .replaceAll("<","&lt;")
    .replaceAll(">","&gt;")
    .replaceAll('"',"&quot;")
    .replaceAll("'","&#39;");
}

function safeJsonParse(s){
  try { return JSON.parse(s); } catch { return null; }
}

function getLang(){
  if (typeof getCurrentLang === "function") {
    return getCurrentLang();
  }
  return localStorage.getItem("lang") || "en";
}

function decisionType(decision){
  const d = (decision || "").toString().trim().toUpperCase();

  if (!d) return "pending";
  if (d.includes("PASS") || d.includes("READY") || d.includes("ACCEPT")) return "pass";
  if (d.includes("FAIL") || d.includes("NOT READY") || d.includes("REJECT")) return "fail";
  return "pending";
}

function badgeClass(decision){
  const type = decisionType(decision);
  if (type === "pass") return "badge b-pass";
  if (type === "fail") return "badge b-fail";
  return "badge b-pend";
}

function updateStats(results){
  const total = results.length;
  const passed = results.filter(r => decisionType(r.decision || (safeJsonParse(r.grade_json)?.grade?.decision) || (safeJsonParse(r.grade_json)?.decision)) === "pass").length;
  const failed = results.filter(r => decisionType(r.decision || (safeJsonParse(r.grade_json)?.grade?.decision) || (safeJsonParse(r.grade_json)?.decision)) === "fail").length;
  const pending = total - passed - failed;

  document.getElementById("statTotal").textContent = total;
  document.getElementById("statPassed").textContent = passed;
  document.getElementById("statFailed").textContent = failed;
  document.getElementById("statPending").textContent = pending;
}

function renderResults(results){
  const box = document.getElementById("resultsBox");
  updateStats(results);

  if (!results.length) {
    box.className = "emptyState";
    box.textContent = t("no_phase3_results");
    return;
  }

  box.className = "";
  box.innerHTML = `
    <div class="tableWrap">
      <table class="table">
        <thead>
          <tr>
            <th>${t("task")}</th>
            <th>${t("company")}</th>
            <th>${t("role")}</th>
            <th>${t("decision")}</th>
            <th>${t("score")}</th>
            <th>${t("submitted")}</th>
            <th>${t("details")}</th>
          </tr>
        </thead>
        <tbody>
          ${results.map((r, i) => {
            const parsed = safeJsonParse(r.grade_json) || {};
            const g = parsed.grade || parsed || {};
            const feedback = g.feedback || "";
            const fixes = Array.isArray(g.fixes) ? g.fixes : [];
            const decision = (r.decision || g.decision || t("pending")).toString();
            const zipLink = r.zip_path ? `../utbn-backend/${r.zip_path}` : "";
            const rowId = `detailsRow${i}`;

            return `
              <tr>
                <td>
                  <strong>${esc(r.capstone_title || "—")}</strong>
                  <div class="muted" style="margin-top:4px">${esc(r.task_code || "—")}</div>
                </td>

                <td>${esc(r.company_name || "—")}</td>
                <td>${esc(r.role_name || "—")}</td>

                <td>
                  <span class="${badgeClass(decision)}">${esc(decision)}</span>
                </td>

                <td>${esc(r.score ?? "—")}</td>
                <td>${esc(r.submitted_at || "—")}</td>

                <td>
                  <button class="toggleBtn" type="button" onclick="toggleDetails('${rowId}')">
                    ${t("view")}
                  </button>

                  <div class="details" id="${rowId}">
                    <div class="detailsCard">
                      <div class="detailsTitle">${t("ai_result")}</div>

                      ${
                        feedback
                          ? `<div><strong>${t("feedback")}:</strong> ${esc(feedback)}</div>`
                          : `<div class="muted">${t("no_ai_feedback")}</div>`
                      }

                      ${
                        fixes.length
                          ? `<div style="margin-top:8px">
                              <strong>${t("fixes")}:</strong>
                              <ul class="clean">
                                ${fixes.map(x => `<li>${esc(x)}</li>`).join("")}
                              </ul>
                            </div>`
                          : ``
                      }
                    </div>

                    <div class="detailsCard">
                      <div class="detailsTitle">${t("company_review")}</div>
                      <div><strong>${t("rating")}:</strong> ${esc(r.partner_rating ?? "—")}</div>
                      <div style="margin-top:6px"><strong>${t("comment")}:</strong> ${esc(r.partner_comment ?? "—")}</div>
                      <div style="margin-top:6px"><strong>${t("reviewed_at")}:</strong> ${esc(r.partner_reviewed_at ?? "—")}</div>
                    </div>

                    ${
                      r.notes
                        ? `<div class="detailsCard">
                            <div class="detailsTitle">${t("your_notes")}</div>
                            <div>${esc(r.notes)}</div>
                          </div>`
                        : ``
                    }

                    ${
                      r.repo_url || zipLink
                        ? `<div class="detailsCard">
                            <div class="detailsTitle">${t("details")}</div>
                            <div style="display:flex;gap:8px;flex-wrap:wrap">
                              ${r.repo_url ? `<a class="btn secondary" target="_blank" href="${esc(r.repo_url)}">${t("open_repo")}</a>` : ``}
                              ${zipLink ? `<a class="btn secondary" target="_blank" href="${zipLink}">${t("download_zip")}</a>` : ``}
                            </div>
                          </div>`
                        : ``
                    }
                  </div>
                </td>
              </tr>
            `;
          }).join("")}
        </tbody>
      </table>
    </div>
  `;
}

function toggleDetails(id){
  const el = document.getElementById(id);
  if (!el) return;
  el.classList.toggle("open");
}

async function loadResults(){
  const box = document.getElementById("resultsBox");
  box.className = "loadingState";
  box.textContent = t("loading");

  try {
    const res = await fetch(`${API_BASE}/phase3/my_results.php`, {
      credentials: "include"
    });

    const j = await res.json().catch(() => ({}));

    if (!res.ok || !j.ok) {
      box.className = "emptyState";
      box.textContent = t("failed") + ": " + (j.error || res.status || "Error");
      return;
    }

    PHASE3_RESULTS = Array.isArray(j.results) ? j.results : [];
    renderResults(PHASE3_RESULTS);
  } catch (e) {
    box.className = "emptyState";
    box.textContent = t("failed") + ": " + (e.message || "Error");
  }
}

document.addEventListener("DOMContentLoaded", async () => {
  await loadResults();
});

document.addEventListener("languageChanged", () => {
  renderResults(PHASE3_RESULTS);

  const currentLangText = document.getElementById("currentLangText");
  if (currentLangText) {
    currentLangText.textContent = getLang() === "ar" ? "العربية" : "English";
  }
});
</script>

</body>
</html>