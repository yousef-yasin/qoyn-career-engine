<?php
// utbn-web/includes/header.php
//
// Single shared header/navbar, extracted verbatim (HTML structure, CSS
// values, JS behavior) from student-dashboard.php -- the canonical source
// of truth for this component. Included (not duplicated) by every other
// student-facing page so all of them render the exact same header.
//
// Host page contract, set BEFORE including this file:
//   $active_nav  (optional string) one of:
//     "my_page" | "phase2" | "phase3" | "courses" | "my_courses" | "pricing"
//     -- leaves nothing marked active if omitted/unrecognized (honest,
//     never guesses).
//   $home_href   (optional string) href for the logo + "Home" link.
//     Defaults to "student-dashboard.php" since none of the pages that
//     include this partial IS the dashboard itself (unlike the dashboard's
//     own in-page "#home" anchor, which only makes sense there).
//   $hide_header_items  (optional array) top-level nav item keys to omit
//     entirely on this page only -- the shared header itself, and every
//     other page that includes it, is unaffected. Recognized keys:
//     "my_page" | "phases" | "courses" | "pricing". Anything else is ignored (never errors).
//
// Requires the host page to already have a valid logged-in student
// session (every current caller already checks this itself before
// including this file) -- this partial does not re-check auth, only
// reads $_SESSION for the avatar/name it needs, same as the dashboard did.

if (!isset($active_nav)) { $active_nav = ""; }
if (!isset($home_href) || $home_href === "") { $home_href = "student-dashboard.php"; }
if (!isset($hide_header_items) || !is_array($hide_header_items)) { $hide_header_items = []; }

function __hdr_hidden(string $key, array $hidden): bool {
  return in_array($key, $hidden, true);
}

// Same avatar resolution as student-dashboard.php, self-contained so no
// host page needs to precompute anything. Prefixed locals to avoid
// clobbering whatever variable names the host page already uses.
require_once __DIR__ . "/../../utbn-backend/api/db.php";
require_once __DIR__ . "/../../utbn-backend/api/avatar_helper.php";

$__hdr_user_id    = (int)($_SESSION["user_id"] ?? 0);
$__hdr_full_name  = isset($_SESSION["full_name"]) ? trim($_SESSION["full_name"]) : "";
$__hdr_email      = isset($_SESSION["email"]) ? trim($_SESSION["email"]) : "";

$__hdr_avatar_initial = "U";
if ($__hdr_full_name !== "") {
  $__hdr_avatar_initial = mb_strtoupper(mb_substr($__hdr_full_name, 0, 1, "UTF-8"), "UTF-8");
} elseif ($__hdr_email !== "") {
  $__hdr_avatar_initial = strtoupper(substr($__hdr_email, 0, 1));
}

$__hdr_avatar_url = qoyn_avatar_url(qoyn_get_avatar_path($conn, $__hdr_user_id));

function __hdr_active(string $key, string $active): string {
  return $key === $active ? " active" : "";
}
?>
<style>
/* =========================================================
   SHARED HEADER (single source of truth: student-dashboard.php)
   Extracted verbatim -- values, selectors, and behavior unchanged.
   ========================================================= */

.qoyn-shared-header .nav-wrap{
  position: fixed;
  top:0; left:0; right:0;
  z-index:9999;
  padding: 18px 22px;
  transition: background .25s ease, box-shadow .25s ease, padding .25s ease;
  background: transparent;
}

.qoyn-shared-header .nav-wrap.scrolled{
  background: rgba(255,255,255,.92);
  backdrop-filter: blur(10px);
  box-shadow: 0 10px 30px rgba(0,0,0,.08);
  padding: 12px 22px;
}

.qoyn-shared-header .nav{
  max-width: 1200px;
  margin: 0 auto;
  display:grid;
  grid-template-columns: 190px minmax(0, 1fr) 250px;
  align-items:center;
  gap:16px;
}

.qoyn-shared-header .nav-center{
  display:flex;
  align-items:center;
  justify-content:center;
  gap:18px;
  min-width:0;
}

.qoyn-shared-header .nav-right{
  display:flex;
  align-items:center;
  justify-content:flex-end;
  gap:14px;
  min-width:0;
}

.qoyn-shared-header .nav-monkey-wrap{
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  margin-left: 50px;
}

.qoyn-shared-header .nav-right .nav-monkey{
  height:60px;
  width:auto;
  display:block;
  margin-left:0;
}

.qoyn-shared-header .nav-coin-mini{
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

.qoyn-shared-header .nav-coin-mini.bump{
  transform:translateX(-50%) scale(1.08);
  box-shadow:0 14px 30px rgba(10,46,93,.22);
}

.qoyn-shared-header .nav-coin-mini-icon{
  width:18px;
  height:18px;
  border-radius:50%;
  background:linear-gradient(180deg, #FFD36A 0%, #FFC24A 100%);
  display:grid;
  place-items:center;
  flex:0 0 18px;
  box-shadow: inset 0 1px 0 rgba(255,255,255,.5);
}

.qoyn-shared-header .nav-coin-mini-icon img{
  width:10px;
  height:10px;
  object-fit:contain;
  display:block;
}

.qoyn-shared-header .nav-coin-mini-value{
  font-family:"Montserrat", sans-serif;
  font-size:12px;
  font-weight:800;
  color:#0A2E5D;
  line-height:1;
  letter-spacing:.1px;
}

.qoyn-shared-header .nav-coin-mini-delta{
  position:absolute;
  top:-20px;
  right:-6px;
  padding:4px 8px;
  border-radius:999px;
  background:rgba(255,194,74,.95);
  color:#0A2E5D;
  font-size:11px;
  font-weight:800;
  box-shadow:0 8px 18px rgba(255,194,74,.25);
  opacity:0;
  transform:translateY(8px) scale(.92);
  transition:.28s ease;
  pointer-events:none;
}

.qoyn-shared-header .nav-coin-mini-delta.show{
  opacity:1;
  transform:translateY(0) scale(1);
}

.qoyn-shared-header .logo{
  font-family:"Montserrat", sans-serif;
  font-weight:800;
  font-size: 28px;
  letter-spacing:.5px;
  color:#0A2E5D;
  text-decoration:none;
  user-select:none;
}

.qoyn-shared-header .nav-spacer{display:none}

.qoyn-shared-header .nav-links{
  display:flex;
  align-items:center;
  gap:18px;
  margin:0;
  padding:0;
  list-style:none;
  justify-content:center;
}

.qoyn-shared-header .nav-links a{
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

.qoyn-shared-header .nav-links > li > a:hover:not(.phases-trigger){
  color: #FFC24A;
  transform: translateY(-2px);
  font-weight:700;
}

.qoyn-shared-header .nav-links a.active{
  background: #FFC24A;
  color:#fff !important;
  font-weight:800;
}

.qoyn-shared-header .nav-logout{
  border: 1px solid rgba(10,46,93,.25);
  font-weight: 700;
  background: transparent;
}

.qoyn-shared-header .nav-logout:hover{
  background: #0A2E5D;
  color:#fff !important;
}

.qoyn-shared-header .avatar{
  width: 42px;
  height: 42px;
  border-radius: 999px;
  display:grid;
  place-items:center;
  text-decoration:none;
  background: rgba(10,46,93,.08);
  border: 1px solid rgba(10,46,93,.18);
  color: #0A2E5D;
  font-family:"Montserrat", sans-serif;
  font-weight:900;
  letter-spacing:.2px;
  transition: transform .18s ease, box-shadow .18s ease, background .18s ease, border-color .18s ease;
  box-shadow: 0 10px 22px rgba(0,0,0,.06);
  position: relative;
  overflow: hidden;
}
.qoyn-shared-header .avatar:hover{
  transform: translateY(-2px);
  background: rgba(10,46,93,.12);
  border-color: rgba(10,46,93,.28);
  box-shadow: 0 16px 34px rgba(0,0,0,.10);
}
.qoyn-shared-header .qoyn-avatar-fill{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center;border-radius:inherit;display:block}

.qoyn-shared-header .avatar-dropdown{
  position: relative;
  display: inline-block;
}

.qoyn-shared-header .avatar-btn{
  cursor: pointer;
  border: none;
  outline: none;
}

.qoyn-shared-header .avatar-menu{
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

.qoyn-shared-header .avatar-dropdown.open .avatar-menu{
  display: flex;
}

.qoyn-shared-header .avatar-menu-item{
  text-decoration: none;
  color: #0A2E5D;
  background: #fff;
  border-radius: 14px;
  padding: 12px 14px;
  font-weight: 700;
  font-size: 14px;
  transition: background .18s ease, color .18s ease, transform .18s ease;
}

.qoyn-shared-header .avatar-menu-item:hover{
  background: #FFC24A;
  color: #fff;
  transform: translateY(-2px);
}

/* phases/courses dropdown */
.qoyn-shared-header .phases-dropdown{
  position: relative;
}

.qoyn-shared-header .phases-trigger{
  display:inline-flex;
  align-items:center;
  gap:8px;
  text-decoration:none;
  color:#111 !important;
  font-weight:600;
  font-size:15px;
  padding:10px 14px;
  border-radius:999px;
  cursor:pointer;
  user-select:none;
  transition: none;
  background: transparent !important;
  white-space: nowrap;
  transform:none !important;
  position: relative;
  z-index: 10001;
}

.qoyn-shared-header .nav-links .phases-trigger:hover,
.qoyn-shared-header .nav-links .phases-dropdown.open .phases-trigger,
.qoyn-shared-header .nav-links .phases-trigger:focus,
.qoyn-shared-header .nav-links .phases-trigger:active{
  color:#111 !important;
  background: transparent !important;
  transform:none !important;
  font-weight:600 !important;
}

.qoyn-shared-header .phases-trigger .phases-caret{
  font-size:12px;
  transition: transform .22s ease;
}

.qoyn-shared-header .phases-dropdown.open .phases-trigger .phases-caret{
  transform: rotate(180deg);
}

.qoyn-shared-header .phases-menu{
  position:absolute;
  top: calc(100% + 10px);
  left: 0;
  min-width: 240px;
  background: rgba(255,255,255,.98);
  border: 1px solid rgba(10,46,93,.10);
  border-radius: 22px;
  box-shadow: 0 18px 40px rgba(0,0,0,.12);
  padding: 12px;
  display: none;
  flex-direction: column;
  gap: 8px;
  z-index: 10000;
  backdrop-filter: blur(10px);
}

.qoyn-shared-header .phases-dropdown.open .phases-menu{
  display:flex;
}

.qoyn-shared-header .phases-item{
  display:block;
  text-decoration:none;
  color: #0A2E5D;
  background:#fff;
  border-radius:14px;
  padding:12px 14px;
  font-weight:700;
  font-size:14px;
  transition: background .18s ease, color .18s ease, transform .18s ease;
}

.qoyn-shared-header .phases-item:hover{
  background: #FFC24A;
  color:#111;
  transform: translateY(-2px);
}
.qoyn-shared-header .phases-menu .phases-item:hover,
.qoyn-shared-header .phases-menu .phases-item:focus,
.qoyn-shared-header .phases-menu .phases-item:active{
  background: #FFC24A !important;
  color: #111 !important;
  transform: none !important;
  font-weight: 700 !important;
}
.qoyn-shared-header .phases-item.empty{
  pointer-events:none;
  opacity:.7;
  background:#f8fafc;
  color:#64748b;
}
/* Minimal, necessary addition: a dropdown item can itself be "the current
   page" (e.g. Phase 2/Courses/My courses) -- .nav-links a.active only
   targets top-level links, so this reuses the exact same active color
   already used everywhere else in this header. */
.qoyn-shared-header .phases-item.active{
  background: #FFC24A !important;
  color:#111 !important;
  font-weight:800 !important;
}

.qoyn-shared-header .progress{
  position:absolute;
  top:0; left:0;
  height:3px;
  width:100%;
  opacity:0;
  transition: opacity .25s ease;
  background: transparent;
}
.qoyn-shared-header .nav-wrap.scrolled .progress{ opacity:1; }
.qoyn-shared-header .progress > div{
  height:100%;
  width:0%;
  background: #0A2E5D;
  transition: width .08s linear;
}

.qoyn-shared-header .lang-dropdown{
  position:relative;
  display:inline-flex;
  align-items:center;
  justify-content:center;
}

.qoyn-shared-header .lang-switch{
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
     (positioned with plain left offsets) ends up over the wrong one. */
  direction:ltr;
}

.qoyn-shared-header .lang-switch-thumb{
  position:absolute;
  top:5px;
  left:5px;
  width:36px;
  height:36px;
  border-radius:50%;
  background: #0A2E5D;
  box-shadow:
    0 8px 18px rgba(10,46,93,.28),
    inset 0 1px 0 rgba(255,255,255,.20);
  transition:left .28s ease, right .28s ease, transform .28s ease;
  z-index:1;
}

.qoyn-shared-header .lang-switch.is-ar .lang-switch-thumb{
  left:45px;
}

.qoyn-shared-header .lang-option{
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

.qoyn-shared-header .lang-option:hover{
  transform:scale(1.04);
}

.qoyn-shared-header .lang-option.active{
  color:#fff;
  background: #0A2E5D;
  font-weight: 800;
}

.qoyn-shared-header .lang-switch:not(.is-ar) #langOptionAr{
  color:rgba(10,46,93,.42);
}

.qoyn-shared-header .lang-switch.is-ar #langOptionEn{
  color:rgba(10,46,93,.42);
}

@media (max-width: 640px){
  .qoyn-shared-header .lang-switch{
    width:82px;
    height:44px;
  }
  .qoyn-shared-header .lang-switch-thumb{
    width:34px;
    height:34px;
  }
  .qoyn-shared-header .lang-switch.is-ar .lang-switch-thumb{
    left:43px;
  }
  .qoyn-shared-header .lang-option{
    width:34px;
    height:34px;
    font-size:13px;
  }
}

.qoyn-shared-header .nav-monkey-dropdown{
  position:relative;
  display:inline-block;
}

.qoyn-shared-header .monkey-btn{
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

.qoyn-shared-header .monkey-btn .nav-monkey{
  cursor:pointer;
}

.qoyn-shared-header .monkey-menu{
  top:calc(100% + 10px);
  right:0;
}

.qoyn-shared-header .nav-monkey-dropdown.open .monkey-menu{
  display:flex;
}

/* Every page this header is included on must reserve space for it, since
   it's position:fixed (same as student-dashboard.php's own <main>). */
.qoyn-shared-header-spacer{ height: 92px; }

/* Responsive breakpoint extracted verbatim from student-dashboard.php. */
@media (max-width: 1180px){
  .qoyn-shared-header .nav{
    grid-template-columns: 150px minmax(0, 1fr) 210px;
    gap:12px;
  }
  .qoyn-shared-header .nav-center{ gap:12px; }
  .qoyn-shared-header .nav-links{ gap:10px; }
  .qoyn-shared-header .nav-links a{ padding:10px 10px; font-size:14px; }
  .qoyn-shared-header .lang-switch{ width:90px; }
}
</style>
<link rel="stylesheet" href="assets/css/mobile-header.css">

<div class="qoyn-shared-header">
  <header class="nav-wrap" id="navWrap">
    <div class="progress"><div id="progressBar"></div></div>

    <nav class="nav">
      <a class="logo" href="<?php echo htmlspecialchars($home_href); ?>">QOYN</a>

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
          <li><a data-section="home" href="<?php echo htmlspecialchars($home_href); ?>" data-i18n="nav_home">Home</a></li>

          <?php if (!__hdr_hidden("my_page", $hide_header_items)): ?>
          <li><a href="index.php" class="<?php echo __hdr_active("my_page", $active_nav) ? "active" : ""; ?>" data-i18n="my_page">My page</a></li>
          <?php endif; ?>

          <?php if (!__hdr_hidden("phases", $hide_header_items)): ?>
          <li class="phases-dropdown" id="phasesDropdown">
            <a href="#" class="phases-trigger" id="phasesTrigger">
              <span data-i18n="nav_phases">Phases</span>
              <span class="phases-caret">▲</span>
            </a>
            <div class="phases-menu" id="phasesMenu">
              <a href="my_project.php" class="phases-item<?php echo __hdr_active("phase2", $active_nav); ?>" id="phase2MenuItem" style="display:none;">Phase 2</a>
              <a href="my_capstone.php" class="phases-item<?php echo __hdr_active("phase3", $active_nav); ?>" id="phase3MenuItem" style="display:none;">Phase 3</a>
              <span class="phases-item empty" id="phasesEmptyItem" style="display:none;">No opened phases yet</span>
            </div>
          </li>
          <?php endif; ?>

          <?php if (!__hdr_hidden("courses", $hide_header_items)): ?>
          <li class="phases-dropdown" id="coursesDropdown">
            <a href="#" class="phases-trigger" id="coursesTrigger">
              <span data-i18n="nav_courses_dropdown">Courses</span>
              <span class="phases-caret">▲</span>
            </a>
            <div class="phases-menu" id="coursesMenu">
              <a href="courses.php" class="phases-item<?php echo __hdr_active("courses", $active_nav); ?>" data-i18n="all_courses">All courses</a>
              <a href="my_courses.php" class="phases-item<?php echo __hdr_active("my_courses", $active_nav); ?>" data-i18n="my_courses">My courses</a>
            </div>
          </li>
          <?php endif; ?>

          <?php if (!__hdr_hidden("pricing", $hide_header_items)): ?>
          <li><a href="pricing.php" class="<?php echo __hdr_active("pricing", $active_nav) ? "active" : ""; ?>" data-i18n="nav_subscriptions">Subscriptions</a></li>
          <?php endif; ?>

          <li><a href="#" id="logoutBtn" class="nav-logout" data-i18n="logout">Logout</a></li>
        </ul>
      </div>

      <div class="nav-right">
        <div class="avatar-dropdown" id="avatarDropdown">
          <button class="avatar avatar-btn" id="avatarBtn" type="button" aria-label="My menu">
            <?php if ($__hdr_avatar_url): ?>
              <img src="<?php echo htmlspecialchars($__hdr_avatar_url); ?>" alt="" class="qoyn-avatar-fill">
            <?php else: ?>
              <?php echo htmlspecialchars($__hdr_avatar_initial); ?>
            <?php endif; ?>
          </button>
          <div class="avatar-menu" id="avatarMenu">
            <a href="job_simulator.php" class="avatar-menu-item" data-i18n="portfolio">portfolio</a>
            <a href="settings.php" class="avatar-menu-item" data-i18n="settings_nav_link">Settings</a>
            <a href="student_profile.php" class="avatar-menu-item" data-i18n="achievement">achievement</a>
          </div>
        </div>

        <div class="nav-monkey-wrap">
          <div class="nav-coin-mini" id="navCoinMini">
            <span class="nav-coin-mini-icon">
              <img src="uploads/qoinn.png" alt="coin" onerror="this.style.display='none'">
            </span>
            <span class="nav-coin-mini-value" id="navCoinMiniValue">0</span>
            <span class="nav-coin-mini-delta" id="navCoinMiniDelta">+0</span>
          </div>

          <img src="uploads/MONKEY.png" alt="QOYN Logo" class="nav-monkey">
        </div>
      </div>
    </nav>
  </header>
</div>
<div class="qoyn-shared-header-spacer" aria-hidden="true"></div>

<script>
(function () {
  const navWrap = document.getElementById("navWrap");
  const progressBar = document.getElementById("progressBar");
  if (navWrap && progressBar) {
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
  }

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

  const dropdowns = document.querySelectorAll(".phases-dropdown");
  if (dropdowns.length) {
    dropdowns.forEach(function (dropdown) {
      const trigger = dropdown.querySelector(".phases-trigger");
      if (!trigger) return;
      trigger.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        dropdowns.forEach(function (other) { if (other !== dropdown) other.classList.remove("open"); });
        dropdown.classList.toggle("open");
      });
    });
    document.addEventListener("click", function (e) {
      dropdowns.forEach(function (dropdown) {
        if (!dropdown.contains(e.target)) dropdown.classList.remove("open");
      });
    });
  }

  function updatePhasesDropdown(total){
    const phase2MenuItem = document.getElementById("phase2MenuItem");
    const phase3MenuItem = document.getElementById("phase3MenuItem");
    const phasesEmptyItem = document.getElementById("phasesEmptyItem");
    if (phase2MenuItem) phase2MenuItem.style.display = total >= 10000 ? "block" : "none";
    if (phase3MenuItem) phase3MenuItem.style.display = total >= 20000 ? "block" : "none";
    const level2Items = document.querySelectorAll("#phasesMenu .phases-item:not(.empty)");
    let actualVisible = 0;
    level2Items.forEach(item => { if (window.getComputedStyle(item).display !== "none") actualVisible++; });
    if (phasesEmptyItem) phasesEmptyItem.style.display = actualVisible > 0 ? "none" : "block";
  }

  async function loadPhasesFromCoins(){
    try{
      const res = await fetch("/utbn-backend/api/coins.php", { credentials: "include", cache: "no-store" });
      const data = await res.json();
      if (!data || !data.ok) return;
      updatePhasesDropdown(parseInt(data.coins_total || "0", 10));
    }catch(e){}
  }
  loadPhasesFromCoins();

  const miniWrap  = document.getElementById("navCoinMini");
  const miniValue = document.getElementById("navCoinMiniValue");
  const miniDelta = document.getElementById("navCoinMiniDelta");
  if (miniWrap && miniValue) {
    let currentCoins = null;
    function formatCoins(num) { return Number(num || 0).toLocaleString("en-US"); }
    function animateMiniValue(from, to, duration) {
      duration = duration || 700;
      from = Number(from || 0); to = Number(to || 0);
      if (from === to) { miniValue.textContent = formatCoins(to); return; }
      const start = performance.now();
      function tick(now) {
        const progress = Math.min((now - start) / duration, 1);
        const eased = 1 - Math.pow(1 - progress, 3);
        miniValue.textContent = formatCoins(Math.round(from + (to - from) * eased));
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
      } catch (e) {}
    }
    loadMiniCoins();
    setInterval(loadMiniCoins, 10000);
  }

  const langSwitch = document.getElementById("langSwitch");
  const enBtn = document.getElementById("langOptionEn");
  const arBtn = document.getElementById("langOptionAr");
  const currentLangText = document.getElementById("currentLangText");
  if (langSwitch && enBtn && arBtn) {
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
  }

  const headerLogoutBtn = document.getElementById("logoutBtn");
  if (headerLogoutBtn) {
    headerLogoutBtn.addEventListener("click", async function(e){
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
  }
})();
</script>
