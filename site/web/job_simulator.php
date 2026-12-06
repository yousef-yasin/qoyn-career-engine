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
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
  <meta charset="UTF-8">
  <title data-i18n="portfolio_page_title">QOYN | Portfolio</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <script src="assets/js/i18n.js"></script>
  <script defer src="assets/js/avatar.js"></script>
  <script defer src="assets/js/portfolio-render.js"></script>
  <script defer src="assets/js/portfolio.js"></script>
  <script defer src="assets/js/skill_names.js"></script>
  <script defer src="assets/js/job_simulator.js"></script>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

  <!-- Bootstrap 5 (loaded BEFORE portfolio.css so the project styles always win) -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

  <link rel="stylesheet" href="assets/css/portfolio.css">

  <!-- Devicon - technology icons -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/devicons/devicon@latest/devicon.min.css">

  <!-- ==========================================================
       DESIGN-ONLY OVERRIDES
       No IDs, data-fields, classes or JS hooks were removed.
       This block only re-arranges / re-styles the existing markup.
       ========================================================== -->
  <style>
    /* ---------- Bootstrap compatibility (keeps the original look) ---------- */
    body { font-family: 'Poppins', system-ui, -apple-system, sans-serif; }
    h1, h2, h3, h4 { font-family: 'Montserrat', system-ui, -apple-system, sans-serif; }

    /* ---------- AR/EN layout parity (page content) ----------
       assets/js/i18n.js sets <html dir="rtl"> for Arabic (shared
       site-wide, not touched here). Left unpinned, that flips the
       inline axis for every flex/grid container in this page's
       content (profile hero, cards, skills, timeline, footer grid)
       and the couple of logical-property rules in portfolio.css
       (text-align:start, margin-inline-start), which is what was
       mirroring the layout in Arabic. Pinning #main-content/.site-
       footer to direction:ltr keeps the exact same component
       geometry as English -- only the translated text changes.
       Same technique portfolio.css already uses for .nav/.logo-wrap
       and this page already uses for .lang-switch below; the header
       itself needs no extra rule here because those two portfolio.css
       selectors already pin it. Arabic glyph shaping is unaffected
       by the `direction` property (the Unicode Bidi Algorithm shapes
       RTL scripts correctly regardless); only default text alignment
       changes, which is what "text only" parity requires here. */
    #main-content,
    .site-footer{
      direction: ltr;
    }

    /* top bar must stay exactly as it was */
    .nav-wrap .nav-links { padding-left: 0; margin-bottom: 0; list-style: none; }
    .nav-wrap .logo-wrap { margin-bottom: 0; }

    /* ==========================================================
       HEADER -- exact copy of student-dashboard.php's own header
       (not includes/header.php, per this task's explicit ask), kept
       scoped to this page only. var(--navy)/var(--yellow) already
       equal student-dashboard.php's values (both come from
       assets/css/portfolio.css's :root: #0A2E5D / #FFC24A), reused
       as-is; var(--shadow)/var(--radius)/var(--container) differ on
       this page (used elsewhere for unrelated layout) so those three
       are hard-coded to student-dashboard.php's literal values
       (0 10px 30px rgba(0,0,0,.08) / 999px / 1200px) instead of
       reusing this page's own variables of the same name.
       job_simulator.php's own nav-links content (Home / My page /
       Logout, no Phases/Courses/Subscriptions) is unchanged -- only
       the surrounding structure/style below is copied.
       ========================================================== */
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
      width:auto;
      overflow:visible;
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
      filter:none;
    }
    .nav-coin-mini{
      position:absolute;
      top:-14px;
      left:50%;
      transform:translateX(-50%);
      display:inline-flex;
      align-items:center;
      gap:6px;
      min-height:28px;
      padding:6px 10px;
      border-radius:999px;
      background:rgba(255,255,255,.98);
      border:1px solid rgba(10,46,93,.12);
      box-shadow:0 10px 24px rgba(10,46,93,.16);
      white-space:nowrap;
      z-index:3;
      transition:transform .22s ease, box-shadow .22s ease, opacity .22s ease;
    }
    .nav-coin-mini.bump{
      transform:translateX(-50%) scale(1.08);
      box-shadow:0 14px 30px rgba(10,46,93,.22);
    }
    .nav-coin-mini-icon{
      width:18px;
      height:18px;
      border-radius:50%;
      background:linear-gradient(180deg, #FFD36A 0%, #FFC24A 100%);
      display:grid;
      place-items:center;
      flex:0 0 18px;
      box-shadow: inset 0 1px 0 rgba(255,255,255,.5);
    }
    .nav-coin-mini-icon img{
      width:10px;
      height:10px;
      object-fit:contain;
      display:block;
    }
    .nav-coin-mini-value{
      font-family:"Montserrat", sans-serif;
      font-size:12px;
      font-weight:800;
      color:var(--navy);
      line-height:1;
      letter-spacing:.1px;
    }
    .nav-coin-mini-delta{
      position:absolute;
      top:-20px;
      right:-6px;
      padding:4px 8px;
      border-radius:999px;
      background:rgba(255,194,74,.95);
      color:var(--navy);
      font-size:11px;
      font-weight:800;
      box-shadow:0 8px 18px rgba(255,194,74,.25);
      opacity:0;
      transform:translateY(8px) scale(.92);
      transition:.28s ease;
      pointer-events:none;
    }
    .nav-coin-mini-delta.show{
      opacity:1;
      transform:translateY(0) scale(1);
    }
    .nav-wrap .logo{
      font-family:"Montserrat", sans-serif;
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
      font-family:"Montserrat", sans-serif;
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
      /* Keep EN/AR in a fixed LTR order regardless of the page's dir="rtl":
         flexbox's "row" axis follows the container's own direction, so
         without this the two buttons swap sides under RTL and the thumb
         (positioned with plain left offsets) ends up over the wrong one.
         The rest of the header (.nav's own grid columns) is left free to
         mirror under RTL, unchanged from student-dashboard.php -- this is
         the one targeted exception, needed so "RTL/LTR layout works
         correctly" for the toggle itself. */
      direction:ltr;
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
    main{ padding-top: 92px; }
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

    /* ---------- 1) HERO : no card, texts left, avatar right ---------- */
    .hero-section { padding-top: 28px; padding-bottom: 6px; }

    #profileHero.profile-hero {
      background: transparent !important;
      border: 0 !important;
      box-shadow: none !important;
      backdrop-filter: none !important;
      padding: 0 !important;
      margin: 0 !important;
      border-radius: 0 !important;
      display: grid;
      grid-template-columns: minmax(0, 1fr) auto;
      align-items: center;
      gap: 56px;
    }

    .hero-left  { min-width: 0; display: flex; flex-direction: column; gap: 16px; }
    .hero-right {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 18px;
  transform: translateX(-50px);
}

   .hero-right .avatar-circle {
  width: clamp(210px, 24vw, 310px);
  height: clamp(210px, 24vw, 310px);
  border-radius: 50%;
  background-size: cover;
  background-position: center;
  flex: none;
  overflow: hidden;
  box-shadow: 0 20px 48px rgba(15, 23, 42, .18);
  position: relative;
  left: -50px;
  top: -50px;
}
    .hero-right .avatar-circle img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; }
.hero-right .profile-actions {
  position: absolute;
  top: -90px;
  right: -12px;
  margin: 0;
  display: flex;
  justify-content: center;
  width: auto;
  z-index: 10;
}    .hero-right .profile-actions .btn-secondary { display: inline-flex; align-items: center; gap: 8px; }

    .hero-left .profile-main { display: flex; flex-direction: column; gap: 12px; }
    .hero-left .profile-name-row { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin: 0; }
    .hero-left .profile-name-row h1 {
      margin: 0;
      font-size: clamp(30px, 4.3vw, 50px);
      line-height: 1.14;
      font-weight: 800;
      letter-spacing: -.5px;
    }
    .hero-left .profile-role { margin: 0; font-size: 16px; font-weight: 600; }
    .hero-left .profile-bio  { margin: 0; max-width: 620px; line-height: 1.85; font-size: 15px; }
    .hero-left .profile-meta-row { display: flex; flex-wrap: wrap; gap: 10px; margin: 2px 0 0; }
    .hero-left .meta-chip svg { width: 16px; height: 16px; }

    /* Download CV */
    .hero-actions-row { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-top: 2px; }
    #downloadCvBtn { display: inline-flex; align-items: center; gap: 9px; }

   /* ---------- Share your portfolio ---------- */
/* Design-only: removes the background box and keeps all functionality intact */

.profile-hero .cta-panel.hero-share {
  background: transparent !important;
  background-color: transparent !important;
  border: 0 !important;
  box-shadow: none !important;
  padding: 0 !important;
  margin: 6px 0 0 !important;
  border-radius: 0 !important;
  text-align: left !important;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 6px;
  color: #173A70 !important;
  
}

.profile-hero .hero-share .hero-share-title {
  margin: 0;
  font-size: 15px;
  font-weight: 700;
  letter-spacing: 0;
  color: #173A70 !important;
}

.profile-hero .hero-share #shareCtaText {
  margin: 0;
  font-size: 13.5px;
  line-height: 1.6;
  max-width: 560px;
  color: #173A70 !important;
  opacity: 0.7;
}

.profile-hero .hero-share .cta-link-row {
  background: transparent !important;
  background-color: transparent !important;
  border: 0 !important;
  box-shadow: none !important;
  padding: 0 !important;
  margin: 2px 0 0 !important;
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 10px;
}

.profile-hero .hero-share #shareCtaLink {
  font-size: 13.5px;
  word-break: break-all;
  color: #173A70 !important;
  opacity: 1 !important;
}

.profile-hero .hero-share #copyPortfolioLinkBtn {
  padding: 7px 15px;
  font-size: 13px;
  box-shadow: none;
}

    /* ---------- 2) Stats strip right under the hero ---------- */
    #statsGrid { margin-top: 30px; }
   /* ---------- Stats Cards ---------- */

.stat-card {
  position: relative;
  overflow: hidden;

  background: linear-gradient(
    135deg,
    #ffffff 0%,
    #f7f9fd 55%,
    #eef3fa 100%
  ) !important;

  border: 1px solid #e1e8f2 !important;
  box-shadow: 0 6px 20px rgba(23, 58, 112, 0.05);

  transition:
    transform .3s ease,
    box-shadow .3s ease,
    border-color .3s ease;
}

/* soft navy glow inside the card */
.stat-card::before {
  content: "";
  position: absolute;
  width: 120px;
  height: 120px;
  top: -70px;
  right: -45px;

  background: rgba(23, 58, 112, 0.06);
  border-radius: 50%;

  transition: transform .4s ease, opacity .4s ease;
}

/* hover movement */
.stat-card:hover {
  transform: translateY(-5px);

  border-color: #cbd8e9 !important;

  box-shadow:
    0 12px 28px rgba(23, 58, 112, 0.10);
}

.stat-card:hover::before {
  transform: scale(1.8);
  opacity: .8;
}

/* keep the card content above the decorative effect */
.stat-card > * {
  position: relative;
  z-index: 1;
}

    /* ---------- 3) General polish for the sections below (layout untouched) ---------- */
    .sim-section.tight { padding-top: 34px; padding-bottom: 34px; }
    .section-title-row {
      display: flex; align-items: flex-end; justify-content: space-between;
      gap: 16px; flex-wrap: wrap;
    }
    .sim-section-head.left h2 { margin: 6px 0 0; letter-spacing: -.4px; }
    /* ==========================================================
   SKILLS — clean showcase layout
   No large cards / boxes
   ========================================================== */

#skills .sim-section-head.left {
  position: relative !important;
  display: flex !important;
  flex-direction: column !important;
  align-items: center !important;
  justify-content: center !important;
  text-align: center !important;
}

#skills .sim-section-head.left h2 {
  width: 100% !important;
  text-align: center !important;
}

#skillsPanel {
  display: flex !important;
  flex-direction: column !important;
  gap: 32px !important;
  margin-top: 45px;
  padding: 0 25px;
}

/* Remove the big card feeling */
#skillsPanel .skill-group-card {
  position: relative;
  background: transparent !important;
  border: 0 !important;
  border-radius: 0 !important;
  box-shadow: none !important;
  padding: 0 0 0 22px !important;
  min-height: 150px;

  transition: transform .3s ease;
}
#skillsPanel .skill-group-card {
  width: fit-content !important;
  max-width: 620px !important;
  min-width: 420px;
  min-height: 135px;
}

/* Vertical colored accent */
#skillsPanel .skill-group-card::before {
  content: "";
  position: absolute;
  left: 0;
  top: 2px;
  width: 4px;
  height: 100%;
  border-radius: 10px;
  background: linear-gradient(
    180deg,
    #173A70 0%,
    #4d76a8 65%,
    #f5b43c 100%
  );
}

/* Small decorative glow */
#skillsPanel .skill-group-card::after {
  content: "";
  position: absolute;
  left: -30px;
  top: -25px;
  width: 80px;
  height: 80px;
  border-radius: 50%;
  background: rgba(23, 58, 112, .035);
  pointer-events: none;
}

/* Group title */
#skillsPanel .skill-group-title {
  display: flex;
  align-items: center;
  gap: 10px;

  margin: 0 0 18px;

  font-family: 'Montserrat', sans-serif;
  font-size: 15px;
  font-weight: 800;
  letter-spacing: .3px;
  color: #173A70;
  text-transform: uppercase;
}

/* Number badge */
#skillsPanel .skill-group-title {
  width: fit-content !important;
  display: flex !important;
  align-items: center !important;
  gap: 10px !important;
}

#skillsPanel .skill-group-title .count {
  margin-left: 10px !important;
}

/* Skill chips */
#skillsPanel .skill-chip-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  min-height: 38px;
}

/* Individual skill */
#skillsPanel .skill-chip {
  position: relative;

  padding: 9px 16px !important;

  border: 1px solid #dce5f0 !important;
  border-radius: 50px !important;

  background: #f7f9fc !important;
  color: #173A70 !important;

  font-size: 12px;
  font-weight: 700;

  box-shadow: 0 3px 10px rgba(23, 58, 112, .04);

  transition:
    transform .25s ease,
    background .25s ease,
    border-color .25s ease,
    box-shadow .25s ease;
}

#skillsPanel .skill-chip:hover {
  transform: translateY(-3px);

  background: #eef3fa !important;
  border-color: #bfcfe3 !important;

  box-shadow:
    0 7px 16px rgba(23, 58, 112, .10);
}

/* Empty-state / description text */
#skillsPanel .placeholder-note {
  margin: 16px 0 0;

  max-width: 500px;

  font-size: 12px;
  line-height: 1.7;

  color: #7185a3;
  font-style: italic;
}

/* Hover movement for the whole group */
#skillsPanel .skill-group-card:hover {
  transform: translateX(3px);
}

    /* ---------- Responsive ---------- */
    @media (max-width: 900px) {
      #profileHero.profile-hero { grid-template-columns: 1fr; gap: 26px; }
      .hero-right { order: -1; }
      .hero-left  { align-items: flex-start; }
      .hero-left .profile-bio { max-width: 100%; }
    }

    
    /* Remove the remaining orange panel/background */
.profile-hero .hero-share::before,
.profile-hero .hero-share::after,
.profile-hero .hero-share .cta-link-row::before,
.profile-hero .hero-share .cta-link-row::after {
  display: none !important;
  content: none !important;
  background: none !important;
  box-shadow: none !important;
}

.profile-hero .hero-share,
.profile-hero .hero-share .cta-link-row {
  background: transparent !important;
  background-color: transparent !important;
  background-image: none !important;
  border: none !important;
  box-shadow: none !important;
}
/* ---------- Technologies I Work With ---------- */

.technologies-block {
  margin-top: 2px;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
}

.technologies-title {
  margin-bottom: 7px;
  font-size: 8px;
  font-weight: 700;
  letter-spacing: .35px;
  color: #6b86ad;
  text-transform: uppercase;
}

.technologies-icons {
  display: flex;
  align-items: center;
gap: 30px;}

.technologies-icons i {
  font-size: 40px;
  line-height: 1;
  display: block;
  transition: transform .2s ease;
}

.technologies-icons i:hover {
  transform: translateY(-2px);
}

.profile-hero .hero-share .hero-share-title,
.profile-hero .hero-share #shareCtaText {
  display: none !important;
}
.edit-profile-inline {
  background: #173A70 !important;
  background-color: #173A70 !important;
  color: #ffffff !important;
  border-color: #173A70 !important;
}

.edit-profile-inline:hover {
  background: #12305d !important;
  border-color: #12305d !important;
}

/* ---------- Unified page background ---------- */

main.page,
main.page .content-shell,
main.page .sim-section,
main.page .section-band {
  background: #ffffff !important;
}

main.page .section-band {
  background-color: #ffffff !important;
  background-image: none !important;
}
#projects .section-title-row {
  justify-content: center !important;
}

#projects .sim-section-head {
  text-align: center !important;
}

#projects .sim-section-head.left {
  align-items: center !important;
}

#projects .head-actions {
  display: none;
}
/* ---------- All Projects title ---------- */

#allProjectsGrid {
  margin-top: 28px;
}

#allProjectsGrid + * {
  /* keep following content unchanged */
}

.sim-section:has(#allProjectsGrid) .sim-section-head.left {
  width: 100% !important;
  display: flex !important;
  flex-direction: column !important;
  align-items: center !important;
  text-align: center !important;
}

.sim-section:has(#allProjectsGrid) .sim-section-head.left h2 {
  width: 100% !important;
  text-align: center !important;
}

.sim-section:has(#allProjectsGrid) .sim-section-head.left .badge-pill {
  margin-left: auto !important;
  margin-right: auto !important;
}
/* ---------- All Projects - 3 columns ---------- */

#allProjectsGrid {
  display: grid !important;
  grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
  gap: 22px !important;
  align-items: stretch;
}
/* ---------- Project card visual polish ---------- */

#allProjectsGrid > * {
  position: relative;
  overflow: hidden;

  background: linear-gradient(
    145deg,
    #ffffff 0%,
    #fbfcfe 65%,
    #f2f6fb 100%
  ) !important;

  border: 1px solid #e0e7f0 !important;
  box-shadow: 0 5px 18px rgba(23, 58, 112, 0.045);

  transition:
    transform .3s ease,
    box-shadow .3s ease,
    border-color .3s ease;
}

/* small decorative navy accent */
#allProjectsGrid > *::before {
  content: "";
  position: absolute;
  left: 0;
  top: 0;
  width: 100%;
  height: 3px;

  background: linear-gradient(
    90deg,
    #173A70,
    #2d5b9b,
    #f5b43c
  );

  opacity: .75;
}

/* subtle corner glow */
#allProjectsGrid > *::after {
  content: "";
  position: absolute;
  width: 100px;
  height: 100px;
  right: -45px;
  bottom: -55px;

  background: rgba(23, 58, 112, 0.045);
  border-radius: 50%;

  pointer-events: none;
  transition: transform .35s ease;
}

/* hover */
#allProjectsGrid > *:hover {
  transform: translateY(-5px);

  border-color: #cbd8e8 !important;

  box-shadow:
    0 12px 28px rgba(23, 58, 112, 0.10);
}

#allProjectsGrid > *:hover::after {
  transform: scale(1.5);
}

/* Skills title - left aligned */
#skills .sim-section-head.left {
  width: 100% !important;
  display: flex !important;
  flex-direction: column !important;
  align-items: flex-start !important;
  justify-content: flex-start !important;
  text-align: left !important;
}

#skills .sim-section-head.left h2 {
  width: auto !important;
  text-align: left !important;
  margin-left: 0 !important;
  margin-right: 0 !important;
}

/* ==========================================================
   CERTIFICATES BESIDE SKILLS — FINAL FIX
   ========================================================== */

#skills {
  width: 50% !important;
  max-width: 620px !important;
  box-sizing: border-box !important;
}

/* Certificates section */
.sim-section:has(.cert-card) {
  width: 46% !important;
  max-width: 560px !important;

  margin-left: 54% !important;
  margin-right: 0 !important;

  /* Align Certificates title with Skills title. transform is paint-only —
     it does not remove this section from normal document flow, so its
     original flow slot (right after Learning Path, right before Experience)
     still fully reserves its normal height (.sim-section.tight's 34px+34px
     padding plus this content's own height) even though the content itself
     is painted 810px higher, next to Skills. That reserved-but-now-empty
     slot is exactly the visible gap between Learning Path and Experience.
     height:0 + zeroed vertical padding collapses this section's own flow
     contribution to zero without touching position/width/margin-left, so
     the 46%/54% split (computed against .content-shell's content box) stays
     unchanged — only the leftover reserved space collapses. Content still
     paints normally since overflow is not clipped here (confirmed: no
     overflow:hidden on .sim-section or any ancestor of it). Removing the
     34px padding-top would, on its own, shift the content 34px higher than
     before (it now starts painting right at the box's own top instead of
     34px into it), so translateY is adjusted from -810px to -776px
     (-810 + 34) to land the content at the exact same final pixel position
     it rendered at before this fix — padding-bottom needs no such
     compensation, since it only ever affected reserved flow space below
     the content, never the content's own paint position. */
  height: 0 !important;
  padding-top: 0 !important;
  padding-bottom: 0 !important;
  transform: translateY(-776px) !important;

  box-sizing: border-box !important;

  /* Remove the gray section background */
  background: transparent !important;
  background-color: transparent !important;
  background-image: none !important;

  border: 0 !important;
  box-shadow: none !important;
}

/* Remove any background coming from pseudo-elements */
.sim-section:has(.cert-card)::before,
.sim-section:has(.cert-card)::after {
  background: transparent !important;
  background-color: transparent !important;
  background-image: none !important;
  box-shadow: none !important;
}

/* Certificates heading */
.sim-section:has(.cert-card) .sim-section-head {
  width: 100% !important;

  display: flex !important;
  flex-direction: column !important;
  align-items: flex-start !important;

  text-align: left !important;
}

.sim-section:has(.cert-card) .sim-section-head h2 {
  text-align: left !important;
}

/* Certificate grid */
.sim-section:has(.cert-card) .cert-grid {
  display: grid !important;
  grid-template-columns: 1fr !important;

  width: 100% !important;
  max-width: 100% !important;

  gap: 20px !important;
}

/* Certificate card */
.sim-section:has(.cert-card) .cert-card {
  width: 100% !important;
  max-width: 100% !important;
  min-width: 0 !important;

  box-sizing: border-box !important;
}

/* Mobile */
@media (max-width: 900px) {

  #skills {
    width: 100% !important;
    max-width: none !important;
      min-height: 0 !important;

  }

  .sim-section:has(.cert-card) {
    width: 100% !important;
    max-width: none !important;

    margin-left: 0 !important;

    transform: none !important;

    /* Restore normal flow height/padding on mobile — the height:0 +
       zeroed-padding fix above only exists to collapse the reserved-but-
       empty flow gap the desktop transform hack leaves behind. On mobile,
       transform is already none (this section renders in normal stacked
       flow, matching every other section), so there is no such gap to fix
       and this section must keep its normal box size, exactly as before. */
    height: auto !important;
    padding-top: 34px !important;
    padding-bottom: 34px !important;
  }
}

/* Certificate card — match Skills cards exactly */
.sim-section:has(.cert-card) .cert-card {
  border: none !important;
  outline: none !important;
  box-shadow: none !important;

  border-radius: 0 !important;

  background: transparent !important;

  padding: 28px 28px 24px 28px !important;

  position: relative !important;
}

/* Keep only the Skills-style vertical accent */
.sim-section:has(.cert-card) .cert-card::before {
  content: "";

  position: absolute;
  left: 0;
  top: 0;

  width: 4px;
  height: 100%;

  border-radius: 10px;

  background: linear-gradient(
    180deg,
    #173A70 0%,
    #4d76a8 65%,
    #f5b43c 100%
  );
}

/* Remove the decorative circle */
.sim-section:has(.cert-card) .cert-card::after {
  display: none !important;
}

/* Remove any borders from inner certificate elements */
.sim-section:has(.cert-card) .cert-card * {
  border-color: transparent !important;
}

/* Keep the separator before date / PDF */
.sim-section:has(.cert-card) .cert-card .cert-meta {
  border-top: 1px solid #e0e7f0 !important;
}




/* ==========================================================
   LEARNING PATH — clean timeline
   ========================================================== */

.path-card {
  position: relative;

  background: transparent !important;
  border: 0 !important;
  box-shadow: none !important;
  border-radius: 0 !important;

  padding: 20px 10px 10px !important;
}

/* Path header */
.path-card .path-head {
  display: flex;
  align-items: center;
  justify-content: space-between;

  margin-bottom: 38px;
}

.path-card .path-head h3 {
  margin: 0;

  font-size: 18px;
  font-weight: 800;
  color: #173A70;
}

.path-card .path-head .path-progress {
  font-size: 12px;
  font-weight: 700;
  color: #7185a3;
}

/* Timeline */
.path-card .path-steps {
  position: relative;

  display: grid !important;
  grid-template-columns: repeat(4, 1fr) !important;

  align-items: start;
  gap: 0 !important;

  padding: 0 10px;
}

/* Connecting line */
.path-card .path-steps::before {
  content: "";

  position: absolute;
  top: 17px;
  left: 8%;
  right: 8%;

  height: 3px;

  background: linear-gradient(
    90deg,
    #173A70 0%,
    #173A70 48%,
    #f5b43c 68%,
    #dfe6ef 68%,
    #dfe6ef 100%
  );

  border-radius: 10px;
}

/* Each stage */
.path-card .path-step {
  position: relative;
  z-index: 2;

  display: flex;
  flex-direction: column;
  align-items: center;

  text-align: center;

  min-width: 0;
}

/* Stage circle */
.path-card .path-step .dot {
  position: relative;
  z-index: 3;

  width: 36px;
  height: 36px;

  display: flex;
  align-items: center;
  justify-content: center;

  border-radius: 50%;

  background: #ffffff;

  border: 3px solid #dfe6ef;

  color: #7185a3;

  font-size: 12px;
  font-weight: 800;

  box-shadow: 0 4px 12px rgba(23, 58, 112, .08);

  transition:
    transform .3s ease,
    box-shadow .3s ease;
}

/* Completed stages */
.path-card .path-step.completed .dot {
  background: #173A70;
  border-color: #173A70;
  color: #ffffff;
}

/* Current stage */
.path-card .path-step.current .dot {
  background: #f5b43c;
  border-color: #f5b43c;
  color: #173A70;

  box-shadow:
    0 0 0 6px rgba(245, 180, 60, .14),
    0 7px 18px rgba(245, 180, 60, .22);
}

/* Stage title */
.path-card .path-step .label {
  margin-top: 13px;

  font-size: 12px;
  font-weight: 800;

  color: #173A70;
}

/* Stage status */
.path-card .path-step .sub {
  margin-top: 4px;

  font-size: 11px;
  color: #7185a3;
}

/* Hover */
.path-card .path-step:hover .dot {
  transform: translateY(-3px) scale(1.08);

  box-shadow:
    0 8px 18px rgba(23, 58, 112, .14);
}
/* Learning Path header */
.path-card .path-card-top {
  display: flex !important;
  flex-direction: column !important;
  align-items: flex-start !important;
  justify-content: flex-start !important;
  gap: 5px !important;
}

.path-card .path-card-top h3 {
  margin: 0 !important;
  text-align: left !important;
}

.path-card .path-card-top > span {
  display: block !important;
  margin: 0 !important;
  align-self: flex-start !important;
  text-align: left !important;
  font-size: 12px !important;
}
/* ==========================================================
   EXPERIENCE + ACHIEVEMENTS — SIDE BY SIDE
   ========================================================== */

/* Experience - left */
#experience {
  float: left !important;
  width: calc(50% - 14px) !important;
  box-sizing: border-box !important;
  margin: 0 28px 0 0 !important;
}

/* Achievements - right */
#experience + .sim-section {
  float: right !important;
  width: calc(50% - 14px) !important;
  box-sizing: border-box !important;
  margin: 0 !important;
}

/* Keep both title rows inside their own columns */
#experience .section-title-row,
#experience + .sim-section .section-title-row {
  width: 100% !important;
  box-sizing: border-box !important;
}

/* Keep the empty boxes inside each column */
#experience .projects-empty,
#experience + .sim-section .projects-empty {
  width: 100% !important;
  box-sizing: border-box !important;
}

/* Clear the floats so the page/footer stays below them */
.content-shell::after {
  content: "";
  display: block;
  clear: both;
}

/* Responsive */
@media (max-width: 850px) {
  #experience,
  #experience + .sim-section {
    float: none !important;
    width: 100% !important;
    margin: 0 0 45px 0 !important;
  }
}


  </style>
  <!-- Horizontal-overflow fixes (2026-12-05). Each rule names the element that
       made the page wider than the viewport; nothing is clipped or hidden. -->
  <style id="overflow-fixes">
    /* Hero avatar column is nudged 50px toward the text. In RTL the column
       sits on the left edge, so the same nudge pushed it off-screen: mirror it.
       On one-column layouts (<=900px) the nudge is dropped. */
    [dir="rtl"] .hero-right { transform: translateX(50px); }
    /* Technology icons: 7 x 40px + 30px gaps = 460px in one row; let them wrap. */
    .technologies-block { max-width: 100%; }
    .technologies-icons { flex-wrap: wrap; gap: 18px 30px; }
    /* Skill groups had min-width:420px, wider than a phone screen. */
    #skillsPanel .skill-group-card { min-width: min(420px, 100%); max-width: 100% !important; }
    @media (max-width: 900px) {
      .hero-right, [dir="rtl"] .hero-right { transform: none; }
      .hero-right .avatar-circle { left: 0; top: 0; }
    }
  </style>
  <!-- Phone header layout (see the file's header comment). -->
  <link rel="stylesheet" href="assets/css/mobile-header.css">
</head>
<body>

<a class="skip-link" href="#main-content" data-i18n="pricing_skip_link">Skip to content</a>

<header class="nav-wrap" id="navWrap">
  <div class="progress"><div id="progressBar"></div></div>

  <nav class="nav">
    <a class="logo" href="student-dashboard.php">QOYN</a>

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
        <li><a data-section="home" href="student-dashboard.php" data-i18n="nav_home">Home</a></li>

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
        </div>
      </div>

      <div class="nav-monkey-dropdown" id="monkeyDropdown">
        <div class="nav-monkey-wrap">
          <div class="nav-coin-mini" id="navCoinMini">
            <span class="nav-coin-mini-icon">
              <img src="uploads/qoinn.png" alt="coin" onerror="this.style.display='none'">
            </span>

            <span class="nav-coin-mini-value" id="navCoinMiniValue">0</span>

            <span class="nav-coin-mini-delta" id="navCoinMiniDelta">+0</span>
          </div>

          <button type="button" class="monkey-btn" id="monkeyBtn" aria-label="Achievements">
            <img src="uploads/MONKEY.png" alt="QOYN Logo" class="nav-monkey">
          </button>
        </div>

        <div class="avatar-menu monkey-menu" id="monkeyMenu">
          <a href="student_profile.php" class="avatar-menu-item" data-i18n="achievement">achievement</a>
        </div>
      </div>
    </div>
  </nav>
</header>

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
  // ===== Avatar / monkey dropdown toggle -- exact copy of student-dashboard.php's =====
  (function () {
    const avatarDropdown = document.getElementById("avatarDropdown");
    const avatarBtn = document.getElementById("avatarBtn");
    const monkeyDropdown = document.getElementById("monkeyDropdown");
    const monkeyBtn = document.getElementById("monkeyBtn");

    if (avatarDropdown && avatarBtn) {
      avatarBtn.addEventListener("click", function(e){
        e.preventDefault();
        e.stopPropagation();
        if (monkeyDropdown) monkeyDropdown.classList.remove("open");
        avatarDropdown.classList.toggle("open");
      });
    }

    if (monkeyDropdown && monkeyBtn) {
      monkeyBtn.addEventListener("click", function(e){
        e.preventDefault();
        e.stopPropagation();
        if (avatarDropdown) avatarDropdown.classList.remove("open");
        monkeyDropdown.classList.toggle("open");
      });
    }

    document.addEventListener("click", function(e){
      if (avatarDropdown && !avatarDropdown.contains(e.target)) avatarDropdown.classList.remove("open");
      if (monkeyDropdown && !monkeyDropdown.contains(e.target)) monkeyDropdown.classList.remove("open");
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
  // ===== Coin balance mini-counter -- exact copy of student-dashboard.php's =====
  (function () {
    const miniWrap  = document.getElementById("navCoinMini");
    const miniValue = document.getElementById("navCoinMiniValue");
    const miniDelta = document.getElementById("navCoinMiniDelta");
    if (!miniWrap || !miniValue) return;

    let currentCoins = null;

    function formatCoins(num) {
      return Number(num || 0).toLocaleString("en-US");
    }

    function animateMiniValue(from, to, duration = 700) {
      from = Number(from || 0);
      to   = Number(to || 0);
      if (from === to) { miniValue.textContent = formatCoins(to); return; }

      const start = performance.now();
      function tick(now) {
        const progress = Math.min((now - start) / duration, 1);
        const eased = 1 - Math.pow(1 - progress, 3);
        const value = Math.round(from + (to - from) * eased);
        miniValue.textContent = formatCoins(value);
        if (progress < 1) requestAnimationFrame(tick);
      }
      requestAnimationFrame(tick);
    }

    function bumpMini() {
      miniWrap.classList.remove("bump");
      void miniWrap.offsetWidth;
      miniWrap.classList.add("bump");
      setTimeout(() => miniWrap.classList.remove("bump"), 260);
    }

    function showDelta(diff) {
      if (!miniDelta || !diff) return;
      miniDelta.textContent = (diff > 0 ? "+" : "") + formatCoins(diff);
      miniDelta.classList.add("show");
      clearTimeout(miniDelta._timer);
      miniDelta._timer = setTimeout(() => { miniDelta.classList.remove("show"); }, 2200);
    }

    async function loadMiniCoins() {
      try {
        const res = await fetch("/utbn-backend/api/coins.php", { credentials: "include", cache: "no-store" });
        const data = await res.json();
        if (!data || !data.ok) return;

        const newCoins = Number(data.coins_total || 0);
        if (currentCoins === null) {
          currentCoins = newCoins;
          animateMiniValue(0, newCoins, 850);
          return;
        }
        if (newCoins !== currentCoins) {
          const diff = newCoins - currentCoins;
          animateMiniValue(currentCoins, newCoins, 650);
          showDelta(diff);
          bumpMini();
          currentCoins = newCoins;
        } else {
          miniValue.textContent = formatCoins(newCoins);
        }
      } catch (e) {
        console.error("Mini coins load failed:", e);
      }
    }

    document.addEventListener("DOMContentLoaded", function () {
      loadMiniCoins();
      setInterval(loadMiniCoins, 10000);
    });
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

<main class="page" id="main-content">
  <div class="content-shell">

    <!--
      PLACEHOLDER UI ONLY — no backend, no API calls, no PHP data binding.
      Every name, number, project, skill, certificate, and date below is
      sample content standing in for the real portfolio_get.php payload.
      Structure and section order follow the finalized portfolio design
      (profile → stats → featured projects → all projects → skills →
      learning path → certificates → experience → achievements → settings).
    -->

    <!-- 1. Profile hero (no card — texts on the left, avatar on the right) -->
    <section class="sim-section tight hero-section">
      <div class="profile-hero reveal" id="profileHero">

        <!-- LEFT : name, role, bio, meta, Download CV, share link -->
        <div class="hero-left">
          <div class="profile-main">
            <div class="profile-name-row">
              <h1 data-field="name">Loading…</h1>
              <span class="visibility-pill" data-field="visibility"></span>
            </div>
            <div class="profile-role" data-field="role-line"></div>
            <p class="profile-bio" data-field="bio"></p>
            <div class="profile-meta-row">
              <span class="meta-chip" data-field="country-chip" style="display:none">
                <svg viewBox="0 0 24 24" fill="none"><path d="M12 21s-7-5.2-9.3-9.5C1.2 8 2.8 4.5 6.2 4a4.9 4.9 0 0 1 5.8 3 4.9 4.9 0 0 1 5.8-3c3.4.5 5 4 3.5 7.5C19 15.8 12 21 12 21Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
                <span data-field="country"></span>
              </span>
              <span class="meta-chip" data-field="github-chip" style="display:none">
                <svg viewBox="0 0 24 24" fill="none"><path d="M9 19c-4.3 1.4-4.3-2.5-6-3m12 5v-3.4a2.7 2.7 0 0 0-.8-2.1c2.6-.3 5.3-1.3 5.3-5.8a4.5 4.5 0 0 0-1.2-3.1 4.2 4.2 0 0 0-.1-3.2s-1-.3-3.2 1.2a11 11 0 0 0-5.8 0C6.9 2 5.9 2.3 5.9 2.3a4.2 4.2 0 0 0-.1 3.2A4.5 4.5 0 0 0 4.6 8.6c0 4.5 2.7 5.5 5.3 5.8a2.7 2.7 0 0 0-.8 2.1V20" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span data-field="github"></span>
              </span>
              <span class="meta-chip" data-field="linkedin-chip" style="display:none">
                <svg viewBox="0 0 24 24" fill="none"><rect x="3" y="3" width="18" height="18" rx="3" stroke="currentColor" stroke-width="2"/><path d="M7 10v7M7 7v.01M11 17v-4.5a1.5 1.5 0 0 1 3 0V17M14 12.5a1.5 1.5 0 0 1 3 0V17" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                <span data-field="linkedin"></span>
              </span>
            </div>
          </div>

          <!-- Download CV -->
          <div class="hero-actions-row">
            <button class="btn-secondary" type="button" id="downloadCvBtn">
              <span data-i18n="portfolio_download_cv">Download CV</span>
              <svg viewBox="0 0 24 24" fill="none" width="15" height="15"><path d="M12 3v12m0 0 4-4m-4 4-4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>

            <button class="btn-secondary edit-profile-inline" type="button" id="editProfileBtn">
  <svg viewBox="0 0 24 24" fill="none" width="15" height="15">
    <path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5Z"
      stroke="currentColor"
      stroke-width="2"
      stroke-linejoin="round"/>
  </svg>
  <span data-i18n="portfolio_edit_profile">Edit Profile</span>
</button>
          </div>
          
<!-- Technologies -->
<div class="technologies-block">
  <div class="technologies-title" data-i18n="portfolio_technologies_title">TECHNOLOGIES I WORK WITH</div>

  <div class="technologies-icons">
    <i class="devicon-html5-plain colored" title="HTML5"></i>
    <i class="devicon-css3-plain colored" title="CSS3"></i>
    <i class="devicon-javascript-plain colored" title="JavaScript"></i>
    <i class="devicon-typescript-plain colored" title="TypeScript"></i>
    <i class="devicon-react-original colored" title="React"></i>
    <i class="devicon-nodejs-plain colored" title="Node.js"></i>
    <i class="devicon-git-plain colored" title="Git"></i>
  </div>
</div>
          <!-- Share your portfolio (moved here from the bottom of the page) -->
          <div class="cta-panel hero-share">
            <h2 class="hero-share-title" data-i18n="portfolio_share_title">Share your portfolio</h2>
            <p id="shareCtaText"></p>
            <div class="cta-link-row">
              <span id="shareCtaLink" data-i18n="portfolio_share_default_link_text">Set to public to get a link</span>
              <button class="btn-primary" type="button" id="copyPortfolioLinkBtn" style="box-shadow:none" disabled data-i18n="portfolio_copy_link">Copy link</button>
            </div>
          </div>
        </div>

        <!-- RIGHT : avatar + Edit Profile under it -->
        <div class="hero-right">
          <div class="avatar-circle" aria-hidden="true" data-field="avatar"></div>
          
        </div>

      </div>
    </section>

    <!-- Edit Profile modal — hidden until #editProfileBtn is clicked -->
    <div class="modal-overlay" id="editProfileOverlay" aria-hidden="true">
      <div class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="editProfileTitle">
        <div class="modal-header">
          <h3 id="editProfileTitle" data-i18n="portfolio_edit_profile">Edit Profile</h3>
          <button class="modal-close" id="editProfileClose" type="button" aria-label="Close">&times;</button>
        </div>

        <div class="modal-body">
          <div class="modal-avatar-row">
            <div class="modal-avatar-preview" id="modalAvatarPreview" aria-hidden="true"></div>
            <div>
              <label class="btn-secondary" for="avatarFileInput" style="cursor:pointer" data-i18n="portfolio_change_photo">Change Photo</label>
              <input type="file" id="avatarFileInput" accept="image/png,image/jpeg,image/webp" hidden>
              <div class="field-hint" data-i18n="portfolio_photo_hint">JPG, PNG or WEBP, up to 3MB</div>
              <div class="field-error" id="avatarError"></div>
            </div>
          </div>

          <div class="modal-field" id="bioField">
            <label for="editBio" data-i18n="portfolio_bio_label">Bio</label>
            <textarea id="editBio" maxlength="1000" rows="4" data-i18n-placeholder="portfolio_bio_placeholder" placeholder="Tell employers a bit about yourself"></textarea>
            <div class="field-hint"><span id="bioCount">0</span> / 1000</div>
            <div class="field-error" id="bioError"></div>
          </div>

          <div class="modal-field-grid">
            <div class="modal-field" id="countryField">
              <label for="editCountry" data-i18n="portfolio_country_label">Country</label>
              <input type="text" id="editCountry" maxlength="100" data-i18n-placeholder="portfolio_country_placeholder" placeholder="e.g. Jordan">
              <div class="field-error" id="countryError"></div>
            </div>
            <div class="modal-field" id="gradYearField">
              <label for="editGradYear" data-i18n="portfolio_grad_year_label">Graduation Year</label>
              <input type="number" id="editGradYear" min="1950" max="2100" data-i18n-placeholder="portfolio_grad_year_placeholder" placeholder="e.g. 2027">
              <div class="field-error" id="gradYearError"></div>
            </div>
          </div>

          <div class="modal-field" id="githubField">
            <label for="editGithub" data-i18n="portfolio_github_label">GitHub Username</label>
            <input type="text" id="editGithub" maxlength="100" data-i18n-placeholder="portfolio_github_placeholder" placeholder="e.g. sara-alamin">
            <div class="field-error" id="githubError"></div>
          </div>

          <div class="modal-field" id="linkedinField">
            <label for="editLinkedin" data-i18n="portfolio_linkedin_label">LinkedIn URL</label>
            <input type="url" id="editLinkedin" maxlength="255" data-i18n-placeholder="portfolio_linkedin_placeholder" placeholder="https://linkedin.com/in/username">
            <div class="field-error" id="linkedinError"></div>
          </div>

          <div class="modal-field modal-visibility-row">
            <div>
              <label data-i18n="portfolio_visibility_label">Portfolio Visibility</label>
              <div class="field-hint" data-i18n="portfolio_visibility_hint">Public portfolios can be viewed by anyone with the link.</div>
            </div>
            <div class="toggle-switch" id="editVisibilityToggle" role="switch" aria-checked="false" tabindex="0"><i></i></div>
          </div>

          <div class="modal-message" id="editProfileMessage" style="display:none"></div>
        </div>

        <div class="modal-footer">
          <button class="btn-secondary" id="editProfileCancel" type="button" data-i18n="portfolio_cancel_btn">Cancel</button>
          <button class="btn-primary" id="editProfileSave" type="button" data-i18n="portfolio_save_changes_btn">Save Changes</button>
        </div>
      </div>
    </div>

    <!-- 2. Stats strip -->
    <section class="sim-section tight" style="padding-top:0">
      <div class="stat-grid stagger" id="statsGrid">
        <div class="stat-card reveal" style="--i:0">
          <div class="icon-tile" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><rect x="4" y="4" width="16" height="16" rx="2" stroke="currentColor" stroke-width="2"/><path d="M8 12h8M8 16h5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></div>
          <div><div class="stat-num" data-stat="projects_completed">—</div><div class="stat-label" data-i18n="portfolio_stat_projects_completed">Projects Completed</div></div>
        </div>
        <div class="stat-card reveal" style="--i:1">
          <div class="icon-tile" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 2l2.6 5.4 6 .8-4.3 4.1 1 6-5.3-2.8-5.3 2.8 1-6L3.4 8.2l6-.8L12 2Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg></div>
          <div><div class="stat-num" data-stat="certificates">—</div><div class="stat-label" data-i18n="portfolio_stat_certificates">Certificates</div></div>
        </div>
        <div class="stat-card reveal" style="--i:2">
          <div class="icon-tile" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
          <div><div class="stat-num" data-stat="verified_skills">—</div><div class="stat-label" data-i18n="portfolio_stat_verified_skills">Verified Skills</div></div>
        </div>
        <div class="stat-card reveal" style="--i:3">
          <div class="icon-tile" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><rect x="4" y="4" width="16" height="16" rx="2" stroke="currentColor" stroke-width="2"/><rect x="9" y="9" width="6" height="6" stroke="currentColor" stroke-width="2"/></svg></div>
          <div><div class="stat-num" data-stat="ai_average_score">—</div><div class="stat-label" data-i18n="portfolio_stat_ai_score">AI Average Score</div></div>
        </div>
        <div class="stat-card reveal" style="--i:4">
          <div class="icon-tile" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2"/><path d="M12 7v10M9 10a2.5 2.5 0 0 1 2.5-2h1a2 2 0 1 1 0 4h-1a2 2 0 1 0 0 4h1a2.5 2.5 0 0 0 2.5-2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></div>
          <div><div class="stat-num" data-stat="qoyn_coins">—</div><div class="stat-label" data-i18n="portfolio_stat_coins">QOYN Coins</div></div>
        </div>
      </div>
    </section>

    <!-- 3. Featured Projects -->
    <section class="sim-section tight section-band" id="projects">
      <div class="section-title-row reveal">
        <div class="sim-section-head left">
          <h2 data-i18n="portfolio_featured_projects_title">Featured Projects</h2>
        </div>
        <div class="head-actions">
          <button class="btn-secondary" type="button" id="manageFeaturedBtn" data-i18n="portfolio_manage_featured_btn">Manage featured</button>
        </div>
      </div>

      <div class="projects-grid stagger" id="featuredProjectsGrid">
        <div class="projects-empty" id="featuredProjectsEmpty" style="display:none">
          <strong data-i18n="portfolio_no_featured_title">No featured projects yet</strong>
          <span data-i18n="portfolio_no_featured_desc">Feature a project from the list below to highlight it here.</span>
        </div>
      </div>
    </section>

    <!-- Manage Featured Projects modal — reuses the same .modal-* classes as Edit Profile -->
    <div class="modal-overlay" id="manageFeaturedOverlay" aria-hidden="true">
      <div class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="manageFeaturedTitle">
        <div class="modal-header">
          <h3 id="manageFeaturedTitle" data-i18n="portfolio_manage_featured_modal_title">Manage Featured Projects</h3>
          <button class="modal-close" id="manageFeaturedClose" type="button" aria-label="Close">&times;</button>
        </div>

        <div class="modal-body">
          <p class="field-hint" style="margin:-4px 0 4px" data-i18n="portfolio_manage_featured_hint">Check up to 6 projects to feature, then use the arrows to set their order. Projects linked only from a job simulation can't be featured — there's nowhere to store a cover or order for them yet.</p>
          <div class="manage-featured-list" id="manageFeaturedList"></div>
          <div class="modal-message" id="manageFeaturedMessage" style="display:none"></div>
        </div>

        <div class="modal-footer">
          <button class="btn-secondary" id="manageFeaturedCancel" type="button" data-i18n="portfolio_cancel_btn">Cancel</button>
          <button class="btn-primary" id="manageFeaturedSave" type="button" data-i18n="portfolio_save_btn">Save</button>
        </div>
      </div>
    </div>

    <!-- 4. All Projects -->
    <section class="sim-section tight">
      <div class="section-title-row reveal">
        <div class="sim-section-head left">

          <h2 data-i18n="portfolio_all_projects_title">All Projects</h2>
        </div>
      </div>

      <div class="projects-grid dense stagger" id="allProjectsGrid">
        <div class="projects-empty" id="allProjectsEmpty" style="display:none">
          <strong data-i18n="portfolio_no_projects_title">No projects yet</strong>
          <span data-i18n="portfolio_no_projects_desc">Completed Phase 2, Phase 3, or job simulation projects will appear here automatically.</span>
        </div>
      </div>
    </section>

    <!-- 5. Skills -->
    <section class="sim-section tight section-band" id="skills">
      <div class="sim-section-head left reveal">
        <h2 data-i18n="portfolio_skills_title">Skills</h2>
      </div>

      <div class="skills-panel" id="skillsPanel">
        <div class="skill-group-card reveal">
          <div class="skill-group-title"><span data-i18n="portfolio_verified_skills_group">Verified Skills</span><span class="count" id="verifiedSkillsCount">0</span></div>
          <div class="skill-chip-row" id="verifiedSkillsRow"></div>
          <p class="placeholder-note" data-i18n="portfolio_verified_skills_note">Backed by a passed Phase 2/3 submission or graded task.</p>
        </div>

        <div class="skill-group-card reveal" style="--i:1">
          <div class="skill-group-title"><span data-i18n="portfolio_other_skills_group">Other Skills</span><span class="count" id="learningSkillsCount">0</span></div>
          <div class="skill-chip-row" id="learningSkillsRow"></div>
          <p class="placeholder-note" data-i18n="portfolio_other_skills_note">Not yet backed by a passed submission or graded task.</p>
        </div>
      </div>

      <div class="projects-empty" id="skillsEmpty" style="display:none">
        <strong data-i18n="portfolio_no_skills_title">No skills yet</strong>
        <span data-i18n="portfolio_no_skills_desc">Skills detected from your coursework and verified through graded projects will appear here.</span>
      </div>
    </section>

    <!-- CV analysis: upload a CV -> skills go to the profile (api/job_simulator_*.php) -->
    <section class="sim-section tight" id="cvAnalysis">
      <div class="sim-section-head left reveal">
        <h2 data-i18n="cv_sim_title">Analyze your CV</h2>
        <p class="placeholder-note" data-i18n="cv_sim_desc">Upload your CV and we will detect your skills, add them to your profile, and score your readiness for a role.</p>
      </div>
      <form class="cv-sim-card" id="cvSimForm" novalidate>
        <div class="cv-sim-grid">
          <label class="cv-sim-field">
            <span data-i18n="cv_sim_role">Target role</span>
            <select id="role_key" class="form-select">
              <option value="fullstack" data-i18n="cv_sim_role_fullstack">Full-Stack Developer</option>
              <option value="ml_engineer" data-i18n="cv_sim_role_ml_engineer">Machine Learning Engineer</option>
              <option value="pentester" data-i18n="cv_sim_role_pentester">Penetration Tester</option>
              <option value="algorithm_engineer" data-i18n="cv_sim_role_algorithm_engineer">Algorithm Engineer</option>
            </select>
          </label>
          <label class="cv-sim-field">
            <span data-i18n="cv_sim_file">CV (PDF or DOCX, max 10 MB)</span>
            <input type="file" id="cv_file" class="form-control" accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document">
          </label>
          <label class="cv-sim-field">
            <span data-i18n="cv_sim_github">GitHub project URL (optional)</span>
            <input type="url" id="github_url" class="form-control" placeholder="https://github.com/you/project" maxlength="300">
          </label>
        </div>
        <button type="submit" class="btn btn-dark cv-sim-btn" id="startBtn" data-i18n="cv_sim_start">Analyze CV</button>
        <div class="cv-sim-result" id="result" role="status" aria-live="polite" style="display:none"></div>
      </form>
    </section>
    <style>
      .cv-sim-card{background:#fff;border:1px solid rgba(0,0,0,.08);border-radius:18px;padding:22px;box-shadow:0 6px 24px rgba(0,0,0,.04)}
      .cv-sim-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-bottom:16px}
      .cv-sim-field{display:flex;flex-direction:column;gap:6px;font-weight:600;font-size:.92rem}
      .cv-sim-btn{border-radius:12px;padding:10px 20px}
      .cv-sim-btn[disabled]{opacity:.6}
      .cv-sim-result{margin-top:16px;padding:14px 16px;border-radius:14px;background:#f6f7f9;font-size:.95rem}
      .cv-sim-result.err{background:#fdecec;color:#8a1f1f}
      .cv-sim-chips{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0 10px}
      .cv-sim-chip{background:#111;color:#fff;border-radius:999px;padding:3px 11px;font-size:.82rem}
      .cv-sim-chip.miss{background:#fff;color:#111;border:1px solid #ccc}
      .cv-sim-scores{display:flex;flex-wrap:wrap;gap:18px;margin:4px 0 10px}
      .cv-sim-scores b{font-size:1.15rem;display:block}
    </style>

    <!-- 6. Learning Path -->
    <section class="sim-section tight">
      <div class="sim-section-head left reveal">
        <h2 data-i18n="portfolio_learning_path_title">Learning Path</h2>
      </div>

      <div class="path-card reveal">
        <div class="path-card-top">
          <h3 data-i18n="portfolio_path_name_demo">Backend Developer Path</h3>
          <span data-i18n="portfolio_path_progress_demo">Phase 2 of 4 complete</span>
        </div>
        <div class="path-steps">
          <div class="path-step done">
            <div class="dot"><svg viewBox="0 0 24 24" fill="none" width="14" height="14"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <div class="label" data-i18n="portfolio_path_step_foundations">Foundations</div>
            <div class="sub" data-i18n="portfolio_path_step_completed">Completed</div>
          </div>
          <div class="path-step done">
            <div class="dot"><svg viewBox="0 0 24 24" fill="none" width="14" height="14"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <div class="label" data-i18n="portfolio_path_step_core_apis">Core APIs</div>
            <div class="sub" data-i18n="portfolio_path_step_completed">Completed</div>
          </div>
          <div class="path-step current">
            <div class="dot">3</div>
            <div class="label" data-i18n="portfolio_path_step_team_capstone">Team Capstone</div>
            <div class="sub" data-i18n="portfolio_path_step_in_progress">In progress</div>
          </div>
          <div class="path-step">
            <div class="dot">4</div>
            <div class="label" data-i18n="portfolio_path_step_specialization">Specialization</div>
            <div class="sub" data-i18n="portfolio_path_step_not_started">Not started</div>
          </div>
        </div>
      </div>
    </section>

    <!-- 7. Certificates -->
    <section class="sim-section tight section-band">
      <div class="sim-section-head left reveal">
        <h2 data-i18n="portfolio_stat_certificates">Certificates</h2>
      </div>

      <div class="cert-grid stagger" id="certificatesGrid"></div>
      <div class="projects-empty" id="certificatesEmpty" style="display:none">
        <strong data-i18n="portfolio_no_certs_title">No certificates yet</strong>
        <span data-i18n="portfolio_no_certs_desc">Certificates issued by QOYN will appear here automatically.</span>
      </div>
    </section>

    <!-- 8. Experience -->
    <section class="sim-section tight" id="experience">
      <div class="section-title-row reveal">
        <div class="sim-section-head left">
          <h2 data-i18n="portfolio_experience_title">Experience</h2>
        </div>
        <div class="head-actions">
          <button class="btn-ghost" type="button" data-i18n="portfolio_add_experience_btn">+ Add experience</button>
        </div>
      </div>

      <div class="projects-empty" id="experienceEmpty">
        <strong data-i18n="portfolio_no_experience_title">Experience isn't available yet</strong>
        <span data-i18n="portfolio_no_experience_desc">QOYN doesn't have a way to record internships, employment, or volunteer work for students yet — this section will populate once that's built.</span>
      </div>
    </section>

    <!-- 9. Achievements -->
    <section class="sim-section tight section-band">
      <div class="section-title-row reveal">
        <div class="sim-section-head left">
          <h2 data-i18n="portfolio_achievements_title">Achievements</h2>
        </div>
        <div class="head-actions">
          <button class="btn-ghost" type="button" data-i18n="portfolio_add_achievement_btn">+ Add achievement</button>
        </div>
      </div>

      <div class="projects-empty" id="achievementsEmpty">
        <strong data-i18n="portfolio_no_achievements_title">Achievements aren't available yet</strong>
        <span data-i18n="portfolio_no_achievements_desc">QOYN doesn't yet store competition results, awards, or publications for students — this section will populate once that's built.</span>
      </div>
    </section>

  </div>
</main>

<!-- 12. Footer -->
<footer class="site-footer">
  <div class="content-shell">
    <div class="footer-grid">
      <div>
        <div class="footer-brand">QO<span>YN</span></div>
        <p class="footer-desc" data-i18n="footer_desc" data-i18n-html="true">
          QOYN is an AI-powered platform that transforms learning into measurable value.
          We guide students through structured skill paths, reward achievements with Coins, and connect them to real projects and career opportunities before graduation.
        </p>
      </div>

      <div>
        <div class="footer-title" data-i18n="quick_links">Quick Links</div>
        <nav class="footer-links" aria-label="Footer">
          <a href="student-dashboard.php#home" data-i18n="nav_home">Home</a>
          <a href="my_courses.php" data-i18n="my_courses">My courses</a>
          <a href="courses.php" data-i18n="all_courses">All courses</a>
          <a href="job_simulator.php" data-i18n="portfolio">Portfolio</a>
        </nav>
      </div>

      <div>
        <div class="footer-title" data-i18n="follow_us">Follow Us</div>
        <div class="footer-social">
          <a href="https://www.instagram.com/qoyn.jo?igsh=dnFoZ3pmMWZodzNo" target="_blank" rel="noopener" aria-label="Instagram">
            <svg viewBox="0 0 24 24" fill="none">
              <path d="M7 2h10a5 5 0 0 1 5 5v10a5 5 0 0 1-5 5H7a5 5 0 0 1-5-5V7a5 5 0 0 1 5-5Z" stroke="currentColor" stroke-width="2"/>
              <path d="M12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10Z" stroke="currentColor" stroke-width="2"/>
              <path d="M17.5 6.5h.01" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
            </svg>
          </a>
          <a href="https://www.linkedin.com/in/qoyn-jo-0b3aab3aa" target="_blank" rel="noopener" aria-label="LinkedIn">
            <svg viewBox="0 0 24 24" fill="none">
              <path d="M4 4h4v16H4V4Z" stroke="currentColor" stroke-width="2"/>
              <path d="M10 10h4v10h-4V10Z" stroke="currentColor" stroke-width="2"/>
              <path d="M14 11c1-1 2-1.5 3.5-1.5 2.5 0 4.5 1.8 4.5 5.5V20h-4v-4.5c0-1.8-.7-2.8-2-2.8-1 0-1.6.5-2 1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
              <path d="M6 7h.01" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
            </svg>
          </a>
        </div>
      </div>
    </div>

    <div class="footer-divider"></div>
    <div class="footer-bottom" data-i18n="footer_bottom_text">QOYN is a skill-based learning and career platform powered by AI. © 2026 QOYN.</div>
  </div>
</footer>

<script>
  (function () {
    'use strict';

    /* ---- Scroll reveal (with per-item stagger via --i) ---- */
    var revealEls = document.querySelectorAll('.reveal');
    if ('IntersectionObserver' in window) {
      var observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting) {
            entry.target.classList.add('in-view');
            observer.unobserve(entry.target);
          }
        });
      }, { threshold: 0.15 });
      revealEls.forEach(function (el) { observer.observe(el); });
    } else {
      revealEls.forEach(function (el) { el.classList.add('in-view'); });
    }

    /* ---- Visual-only toggle / theme-swatch interaction (no data, nothing persisted) ---- */
    document.querySelectorAll('.toggle-switch').forEach(function (t) {
      t.addEventListener('click', function () {
        var on = t.classList.toggle('on');
        t.setAttribute('aria-checked', on ? 'true' : 'false');
      });
    });
    document.querySelectorAll('.theme-swatch-row').forEach(function (row) {
      row.querySelectorAll('.theme-swatch').forEach(function (sw) {
        sw.addEventListener('click', function () {
          row.querySelectorAll('.theme-swatch').forEach(function (s) { s.classList.remove('active'); });
          sw.classList.add('active');
        });
      });
    });
  })();
</script>

<!-- Bootstrap 5 JS bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
