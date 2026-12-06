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

$user_id = (int)$_SESSION["user_id"];
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1"/>
  <title data-i18n="phase3_my_tasks_page_title">Phase 3 - My Tasks</title>
  <link rel="stylesheet" href="assets/css/style.css"/>
  <script src="assets/js/i18n.js"></script>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

  <style>
    :root{
      --navy:#0A2E5D;
      --navy2:#082B58;
      --blue:#2563eb;
      --yellow:#FFC24A;
      --bg:#F4F7FC;
      --card:#ffffff;
      --text:#0B2144;
      --muted:#5F6F86;
      --line:#E4EBF5;
      --shadow:0 20px 45px rgba(10,46,93,.10);
      --soft:#F2F6FD;
      --container:1268px;
    }

    *{box-sizing:border-box}

    body{
      margin:0;
      background:var(--bg);
      color:var(--text);
      font-family:"Poppins", system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
      direction:ltr;
      text-align:left;
      overflow-x:hidden;
    }

    h1,h2,h3,h4,b{font-family:"Montserrat", sans-serif;}
/* =========================================================
   HEADER — copied verbatim from student-dashboard.php's own
   .nav-wrap/.nav header (the site-wide canonical header), trimmed to
   this page's real nav items only: Home, AI Results, Career Fit,
   Logout. Design/markup only -- no functionality changed beyond
   matching that existing, already-correct component. See the
   student-dashboard.php reference for the untrimmed version.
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
  /* No avatar/coins on this page (removed per spec), but keep the same
     row height as student-dashboard.php's header -- that page's
     nav-right column is naturally this tall because of its own
     images, so an empty column here would otherwise render a
     visibly shorter header. */
  min-height:66.4px;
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
  border-radius: 999px;
  transition: color .2s ease, transform .2s ease, background .2s ease, font-weight .2s ease;
  white-space:nowrap;
}

.nav-links > li > a:hover:not(.phases-trigger){
  color: var(--yellow);
  transform: translateY(-2px);
  font-weight:700;
}

.nav-links a.active{
  background: var(--yellow);
  color:#fff !important;
  font-weight:800;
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

.phase3-hero{ padding-top:92px; }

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
    /* =========================================================
       PHASE 3 HERO -- recreated to match the "Phase3 Unlocked! / Time
       for the Big Project" trophy reference. Presentation only: the
       title/description text below still carry their original
       data-i18n keys/fallback copy unchanged; only new, purely
       decorative markup (save badge, stats row, trophy visual) was
       added around them.
       ========================================================= */
    .phase3-hero{
      position:relative;
      width:100%;
      margin:0;
      background:
        radial-gradient(circle at 80% 38%, rgba(37,99,235,.08), transparent 48%),
        linear-gradient(180deg, #ffffff 0%, #f3f6fc 100%);
      overflow:hidden;
    }

    .phase3-hero .container{
      width:100%;
      max-width:1220px;
      margin:0 auto;
      padding:56px 18px 60px;
      position:relative;
      z-index:2;
    }

    .phase3-frame{
      position:relative;
      display:grid;
      grid-template-columns: 1fr 1fr;
      align-items:center;
      gap:24px;
      min-height:440px;
    }

    .phase3-center{position:relative;z-index:5;max-width:530px;text-align:left;margin:0;padding:0;}

    .phase3-save-badge{
      display:inline-flex;
      align-items:center;
      gap:6px;
      color:#3c5d91;
      font-family:"Montserrat",sans-serif;
      font-weight:800;
      font-size:13px;
      border:2px solid rgba(255,194,74,.55);
      border-radius:999px;
      padding:7px 16px;
      margin-bottom:24px;
      background:#fff;
      box-shadow:0 6px 14px rgba(10,46,93,.05);
    }

    .phase3-title{
      margin:0 0 20px 0;
      font-family:"Montserrat",sans-serif;
      font-weight:900;
      font-size:44px;
      line-height:1.12;
      letter-spacing:-1.3px;
      color:var(--navy);
      max-width:530px;
    }
    .phase3-title .navy{color:var(--yellow);display:block;}

    .phase3-title::after{
      content:"";
      display:block;
      width:52px;height:4px;background:var(--yellow);border-radius:10px;margin-top:16px;
      box-shadow:26px 0 0 -1px var(--navy);
    }

    .phase3-desc{margin:0 0 26px;max-width:510px;font-size:15px;line-height:1.85;color:#4b5568;}
    .phase3-desc b,.phase3-desc strong{color:#17243B}

    /* ---------- Bottom stats card ---------- */
    .phase3-stats{
      display:flex;
      align-items:center;
      gap:18px;
      background:#fff;
      border:1px solid var(--line);
      border-radius:20px;
      box-shadow:0 10px 28px rgba(10,46,93,.06);
      padding:18px 24px;
      max-width:510px;
    }
    .phase3-stat{display:flex;align-items:center;gap:12px;min-width:0;}
    .phase3-stat-icon{
      flex:none;width:42px;height:42px;border-radius:50%;
      display:flex;align-items:center;justify-content:center;font-size:17px;
    }
    .phase3-stat-icon-coins{background:#FFE9BE;color:#B9790A;}
    .phase3-stat-icon-lock{background:#FDEFDC;color:#D08A2A;}
    .phase3-stat-text{display:flex;flex-direction:column;min-width:0;}
    .phase3-stat-text b{font-family:"Montserrat",sans-serif;font-weight:800;font-size:15.5px;color:var(--navy);line-height:1.3;white-space:nowrap;}
    .phase3-stat-text span{font-size:12px;color:var(--muted);white-space:nowrap;}
    .phase3-stat-divider{width:1px;align-self:stretch;background:var(--line);flex:none;}

    /* ---------- Right visual: trophy ---------- */
    .hero-visual{
      position:relative;
      min-height:400px;
      display:flex;
      align-items:center;
      justify-content:center;
    }

    /* Real cropped trophy/glow/sparkles/"New Phase Unlocked" card asset
       (utbn-web/uploads/phase3_hero_trophy.png) -- reused as-is, not
       redrawn; it already carries its own soft background so it drops
       straight into .phase3-hero's own background with no extra frame. */
    .hero-visual-img{
      width:100%;
      max-width:560px;
      height:auto;
      display:block;
    }

    @media (max-width:980px){
      .phase3-frame{grid-template-columns:1fr;gap:36px;min-height:auto;text-align:center;}
      .phase3-center{max-width:100%;margin:0 auto;}
      .phase3-save-badge{margin-left:auto;margin-right:auto;}
      .phase3-title, .phase3-desc{max-width:100%;}
      .phase3-title::after{margin-left:auto;margin-right:auto;box-shadow:none;}
      .phase3-stats{margin:0 auto;}
      .hero-visual{min-height:320px;}
      .hero-visual-img{max-width:420px;}
    }

    @media (max-width:640px){
      .phase3-hero .container{padding:40px 16px 46px;}
      .phase3-title{font-size:32px;}
      .phase3-stats{flex-direction:column;align-items:stretch;gap:14px;padding:16px;}
      .phase3-stat-divider{display:none;width:100%;height:1px;}
      .hero-visual-img{max-width:320px;}
    }

    /* ===== Content cards ===== */
    .wrap{max-width:1268px;margin:-78px auto 0;padding:0 20px 60px;direction:ltr;position:relative;z-index:5;}
    .card{background:transparent;border:0;border-radius:0;padding:0;box-shadow:none;}
    .card-intro{display:none}.muted{color:var(--muted);opacity:1}.small{font-size:13px}.hr{display:none}
    #tasksBox{min-height:80px;}
    #tasksBox.loading-center,#tasksBox.empty-center{text-align:center;padding:30px;border-radius:24px;background:#fff;box-shadow:var(--shadow);border:1px solid var(--line);}

    .task{margin:0 0 38px;background:transparent;border:0;padding:0;box-shadow:none;}
    .task-layout{display:grid;grid-template-columns: 1fr 1.25fr;gap:18px;align-items:stretch;direction:ltr;}
    .task-panel{position:relative;background:#fff;border:1px solid var(--line);border-radius:18px;box-shadow:var(--shadow);overflow:hidden;min-height:420px;display:flex;flex-direction:column;}
    .task-panel:first-child::before{content:"";position:absolute;left:0;top:0;bottom:0;width:24px;background:var(--navy);border-radius:18px 0 0 18px;}
    .task-panel-head{background:#fff;color:var(--navy);padding:34px 34px 14px 78px;font-family:"Montserrat",sans-serif;font-weight:900;font-size:20px;line-height:1.35;text-align:left;border:0;}
    .task-panel:first-child .task-panel-head::before{content:"";position:absolute;left:42px;top:44px;width:70px;height:70px;border-radius:50%;background:var(--navy);box-shadow:0 10px 24px rgba(10,46,93,.18);}
    .task-panel:first-child .task-panel-head{padding-left:132px;}
    .task-panel:first-child .task-panel-head::after{content:"🧠";position:absolute;left:58px;top:56px;font-size:34px;}
    .task-panel:nth-child(2) .task-panel-head{padding-left:82px;}
    .task-panel:nth-child(2) .task-panel-head::before{content:"▦";position:absolute;left:30px;top:32px;width:46px;height:46px;border-radius:50%;background:var(--navy);color:#fff;display:flex;align-items:center;justify-content:center;font-size:22px;}
    .task-panel-body{background:#fff;padding:8px 34px 28px;display:flex;flex-direction:column;gap:14px;flex:1;text-align:left;}
    .task-panel:first-child .task-panel-body{padding-left:72px;}
    .task-line{font-size:14.5px;line-height:1.78;color:#242B3B;text-align:left;word-break:break-word;}
    .task-line b{color:#17243B;}
    .task-group{display:flex;flex-direction:row;align-items:center;gap:14px;flex-wrap:wrap;}
    .task-group .small{margin:0;min-width:112px;font-weight:800;color:#17243B;}
    .pill{display:inline-block;padding:8px 18px;border-radius:999px;border:1px solid #D7E1F2;font-size:13px;margin:4px 6px 0 0;background:#F2F6FD;color:#2359A5;font-family:"Montserrat",sans-serif;font-weight:800;}
    .status-box{margin-top:auto;display:block;padding:22px 20px;border-radius:12px;background:#F0F4FC;border:1px solid #D7E1F2;color:#17243B;font-family:"Poppins",sans-serif;font-weight:500;}
    .status-box b{color:#1B5AA6;}
    details{margin-top:auto;text-align:left;background:#F1F5FB;border:1px solid #DDE7F5;border-radius:12px;padding:17px 18px;}
    details summary{cursor:pointer;font-family:"Montserrat",sans-serif;font-weight:800;color:#2760AE;text-align:left;list-style:none;}
    details summary::-webkit-details-marker{display:none;}
    details summary::after{content:"⌄";float:right;color:#2760AE;font-size:22px;line-height:.8;}

    .row{display:flex;gap:12px;flex-wrap:wrap;margin-top:12px;}
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:9px;padding:13px 20px;border-radius:14px;text-decoration:none;border:1px solid #DCE5F2;background:#fff;color:var(--navy);cursor:pointer;font-family:"Montserrat",sans-serif;font-weight:900;transition:.18s ease;}
    .btn:hover{transform:translateY(-2px);box-shadow:0 14px 24px rgba(10,46,93,.12);}
    .btn.primary{background:var(--navy);color:#fff;border-color:var(--navy);box-shadow:0 14px 26px rgba(10,46,93,.18);}
    .btn.primary:hover{background:#0D3A75;}
    .btn.back-main{min-width:150px;padding-left:28px;padding-right:28px;}

    textarea,input[type="text"],input[type="file"]{width:100%;padding:17px 18px;border-radius:12px;border:1px solid rgba(10,46,93,.18);font-family:"Poppins",sans-serif;background:#fff;box-sizing:border-box;font-size:15px;color:#18243A;}
    textarea:focus,input[type="text"]:focus,input[type="file"]:focus{outline:none;border-color:rgba(10,46,93,.42);box-shadow:0 0 0 4px rgba(10,46,93,.08);}
    textarea{min-height:126px;resize:vertical;}
    .grid2{display:grid;grid-template-columns:1fr 1fr;gap:12px;}

    /* Submit section matches second reference screen */
    .submit-box{position:relative;margin-top:56px;background:#fff;border:0;border-radius:0;padding:50px 92px 70px;box-shadow:none;overflow:hidden;}
    .submit-box::before{content:"";position:absolute;right:-115px;top:-115px;width:315px;height:315px;border-radius:50%;background:rgba(10,46,93,.035);border:1px solid rgba(10,46,93,.10);z-index:0;}
    .submit-box::after{content:"";position:absolute;right:18px;top:42px;width:175px;height:150px;background-image:radial-gradient(rgba(10,46,93,.24) 1.2px, transparent 1.2px);background-size:15px 15px;opacity:.55;z-index:0;}
    .submit-box > *{position:relative;z-index:1;}
    .submit-title{margin:0 0 38px;color:var(--navy);font-family:"Montserrat",sans-serif;font-size:50px;font-weight:900;line-height:1.08;text-align:left;letter-spacing:-1px;}
    .submit-title::after{content:"";display:block;width:86px;height:6px;background:var(--yellow);border-radius:20px;margin-top:18px;box-shadow:104px 0 0 -2px rgba(255,194,74,.7);}
    .submit-field{position:relative;margin-top:30px;padding-left:86px;text-align:left;}
    .submit-field::before{content:"";position:absolute;left:0;top:5px;width:56px;height:56px;border-radius:50%;background:#fff;border:1px solid #DDE6F3;box-shadow:0 10px 22px rgba(10,46,93,.05);display:block;}
    .submit-field:nth-of-type(1)::after{content:"🔗";position:absolute;left:16px;top:18px;font-size:24px;}
    .submit-field:nth-of-type(2)::after{content:"▣";position:absolute;left:17px;top:18px;font-size:24px;color:var(--navy);}
    .submit-field:nth-of-type(3)::after{content:"☁";position:absolute;left:14px;top:17px;font-size:26px;color:var(--navy);}
    .submit-field label{display:block;margin:0 0 10px;color:#17243B;font-family:"Montserrat",sans-serif;font-weight:900;font-size:16px;line-height:1.5;text-align:left;}
    .submit-note{margin-top:12px;color:#6A7380;font-size:14px;}
    .submit-actions{margin-top:42px;display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:flex-start;}
    .submit-actions .btn.primary{min-width:220px;height:64px;border-radius:14px;font-size:22px;}
    .submit-actions .btn.primary::before{content:"➤";font-size:22px;}
    .section-soft{background:transparent;border-radius:0;padding:0;}

    @media (max-width:1100px){
      .task-layout{grid-template-columns:1fr}.submit-box{padding:42px 28px 56px}.submit-field{padding-left:0}.submit-field::before,.submit-field::after{display:none}.submit-title{font-size:42px}
    }
    @media (max-width:720px){
      .wrap{padding:0 14px 38px}.task-panel-head{font-size:17px}.task-panel:first-child .task-panel-head{padding-left:100px}.task-panel:first-child .task-panel-head::before{left:32px}.task-panel:first-child .task-panel-head::after{left:48px}.task-panel:first-child .task-panel-body{padding-left:28px}.task-group{flex-direction:column;align-items:flex-start}.submit-title{font-size:32px}.submit-box{padding:34px 18px 46px}.submit-actions .btn.primary{min-width:100%;font-size:18px}.grid2{grid-template-columns:1fr;}
    }



/* =========================================================
   CONTENT POSITION
   Prevent cards from overlapping hero
   ========================================================= */

.wrap{
  max-width:1220px;
  margin:0 auto;
  padding:0 18px 60px;
  direction:ltr;
  position:relative;
  z-index:5;
}


@media (max-width:720px){
  .wrap{
    padding:0 14px 38px;
  }
}

/* =========================================================
   DYNAMIC PHASE FLOW
   Project -> AI-generated tasks (dynamic count/order) -> dependencies
   ========================================================= */

.project-group{margin:0 0 44px;}
.project-group + .project-group{padding-top:44px;border-top:1px solid var(--line);}

/* Title/description/company+status content -- no outer card box (removed
   per explicit request: sits directly on the page background now).
   Internal layout (rail/icons/dividers/decorative corner art) still
   matches refrences/WhatsApp Image 2026-08-31 at 9.10.40 PM.jpeg;
   only the surrounding background/border/shadow/radius were dropped. */
.qc-hero-card{
  position:relative;
  padding:32px 34px;margin-bottom:40px;
  overflow-x:hidden;
}

/* overflow-y left visible (only overflow-x is clipped): the soft glow's
   own radial-gradient already fades to transparent well before its own
   edge, but clipping it vertically at the card's box (whose height
   varies with the real project description length) was cutting that
   fade off mid-color, showing a hard-edged rectangle instead of a smooth
   blend into the page background. overflow-x stays clipped so the
   decoration never causes horizontal page overflow on narrow screens. */
.qc-hero-decor{position:absolute;inset:0;z-index:0;pointer-events:none;overflow-x:hidden;}
.qc-hero-dotgrid{
  position:absolute;left:0;top:70px;width:110px;height:110px;
  background-image:radial-gradient(rgba(10,46,93,.16) 1.4px, transparent 1.4px);
  background-size:16px 16px;
  -webkit-mask-image:linear-gradient(to bottom right, #000, transparent 72%);
  mask-image:linear-gradient(to bottom right, #000, transparent 72%);
}
.qc-hero-glow{
  /* Orange/amber glow removed per request -- this section now sits on the
     same flat page background as the rest of the page. */
  display:none;
}
.qc-hero-sparkle{position:absolute;color:#2f6fed;font-size:15px;}
.qc-hero-sparkle-1{right:150px;top:130px;}
.qc-hero-sparkle-2{right:70px;top:250px;font-size:11px;color:#2f6fed;}
.qc-hero-illustration{position:absolute;right:26px;bottom:18px;width:110px;height:auto;opacity:.9;}

.qc-hero-content{position:relative;z-index:1;}

.project-badge{
  display:inline-flex;align-items:center;gap:7px;
  padding:8px 18px;border-radius:999px;
  background:#DCE8FF;color:#1B4FA0;
  font-family:"Montserrat",sans-serif;font-weight:800;font-size:13px;
  letter-spacing:.2px;margin-bottom:16px;
}
.project-badge-icon{font-size:13px;line-height:1;}

.project-title{
  margin:0 0 14px;color:var(--navy);
  font-family:"Montserrat",sans-serif;font-weight:900;
  font-size:32px;line-height:1.18;letter-spacing:-.6px;
}
.project-title .role-tag{color:var(--blue);font-size:.62em;font-weight:800;vertical-align:middle;}
.project-title::after{
  content:"";display:block;width:52px;height:4px;background:var(--yellow);
  border-radius:10px;margin-top:14px;box-shadow:26px 0 0 -1px var(--navy);
}

.project-desc{margin:20px 0 20px;max-width:760px;color:var(--muted);font-size:15.5px;line-height:1.75;}

/* Rail: a shared vertical guide (yellow dot at the overview paragraph,
   blue dot where the first labeled field begins) running down the left
   edge, matching the reference exactly -- purely presentational, reads
   from the SAME real description string as before. */
.project-detail-rail{
  margin:24px 0 20px;
  padding-left:22px;
  border-left:2px solid var(--line);
}
.project-detail-overview{
  position:relative;margin:0 0 22px;max-width:760px;
  color:var(--muted);font-size:15.5px;line-height:1.75;
}
.project-detail-overview::before{
  content:"";position:absolute;left:-27px;top:6px;width:10px;height:10px;
  border-radius:50%;background:var(--yellow);box-shadow:0 0 0 3px #fff;
}
.project-detail-field{
  position:relative;
  display:flex;flex-wrap:wrap;align-items:flex-start;gap:6px 14px;
  padding:16px 0;
}
.project-detail-field + .project-detail-field{border-top:1px solid var(--line);}
.project-detail-field.first-field::before{
  content:"";position:absolute;left:-27px;top:20px;width:10px;height:10px;
  border-radius:50%;background:#2f6fed;box-shadow:0 0 0 3px #fff;
}
.project-detail-field-icon{flex:none;width:20px;font-size:15px;line-height:1.5;font-weight:800;}
.project-detail-field-icon.amber{color:#D08A2A;}
.project-detail-field-icon.blue{color:var(--blue);}
.project-detail-field-label{
  flex:0 0 auto;min-width:130px;
  font-family:"Montserrat",sans-serif;font-weight:800;font-size:15px;color:#17243B;
}
.project-detail-field-value{flex:1 1 320px;max-width:480px;color:var(--muted);font-size:15px;line-height:1.75;}

.project-meta{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:40px;}
.meta-pill{
  display:inline-flex;align-items:center;gap:7px;
  padding:9px 18px;border-radius:999px;background:var(--soft);
  color:var(--navy);font-family:"Montserrat",sans-serif;font-weight:700;
  font-size:13px;border:1px solid var(--line);
}
.meta-pill-icon{font-size:13px;line-height:1;}
.meta-pill.status{background:var(--navy);color:#fff;border-color:var(--navy);}
.meta-pill-dot{width:7px;height:7px;border-radius:50%;background:var(--yellow);flex:none;}

@media (max-width:640px){
  .project-detail-field-label{min-width:100%;}
  .qc-hero-illustration{width:80px;}
}

/* =========================================================
   GUIDED TASK JOURNEY -- one zigzag node per concept (Overview, Skills,
   Team Size, Dependencies, Acceptance Criteria, Implementation Details,
   Submit), matching refrences/phase3_reference.jpeg: no central spine --
   each node swings to the left/right edge of the flow and connects
   directly to the next node with a curved dashed path.
   ========================================================= */

.phase-flow{position:relative;display:flex;flex-direction:column;align-items:stretch;padding:6px 0 4px;}

/* Cards hug their own content width (like the reference's organic zigzag)
   instead of all sharing one fixed width, while min/max keep real dynamic
   task text (which varies a lot in length) from ever going too narrow or
   too wide. */
.phase-node{position:relative;display:inline-block;width:fit-content;min-width:320px;max-width:620px;margin-bottom:28px;}
.phase-node:last-child{margin-bottom:0;}
.phase-node.align-left{align-self:flex-start;}
.phase-node.align-right{align-self:flex-end;}

/* curved dashed connector bridging from this node's outer edge toward the
   next node. */
.phase-link{position:absolute;bottom:-28px;width:84px;height:28px;pointer-events:none;}
.phase-node.align-left .phase-link{right:-84px;border-bottom:2px dashed rgba(37,99,235,.35);border-right:2px dashed rgba(37,99,235,.35);border-bottom-right-radius:18px;}
.phase-node.align-right .phase-link{left:-84px;border-bottom:2px dashed rgba(37,99,235,.35);border-left:2px dashed rgba(37,99,235,.35);border-bottom-left-radius:18px;}
.phase-link-arrow{position:absolute;bottom:-11px;color:rgba(37,99,235,.55);font-size:15px;line-height:1;}
.phase-node.align-left .phase-link-arrow{right:-8px;}
.phase-node.align-right .phase-link-arrow{left:-8px;}

.phase-card-inner{
  position:relative;background:#fff;border:1px solid var(--line);
  border-radius:20px;box-shadow:var(--shadow);overflow:hidden;
  padding:24px 26px 24px 74px;
}

.phase-tab{
  position:absolute;left:0;top:0;bottom:0;width:42px;
  background:var(--navy);display:flex;align-items:center;justify-content:center;
}
.phase-tab span{
  writing-mode:vertical-rl;transform:rotate(180deg);
  color:#fff;font-family:"Montserrat",sans-serif;font-weight:800;
  font-size:12px;letter-spacing:.6px;white-space:nowrap;
}

.phase-head{display:flex;align-items:center;gap:12px;margin-bottom:10px;}
.phase-icon{
  flex:none;width:40px;height:40px;border-radius:50%;
  background:var(--soft);border:1px solid var(--line);
  display:flex;align-items:center;justify-content:center;font-size:18px;
}
.phase-title-text{margin:0;color:var(--navy);font-family:"Montserrat",sans-serif;font-weight:800;font-size:16.5px;line-height:1.3;}

.phase-task-tag{color:var(--blue);font-family:"Montserrat",sans-serif;font-weight:800;font-size:11.5px;letter-spacing:.4px;text-transform:uppercase;margin:0 0 8px;}

.phase-desc{margin:0 0 10px;color:#303A4B;font-size:14px;line-height:1.7;}
.phase-desc:last-child{margin-bottom:0;}

.phase-context{margin:0 0 10px;padding:10px 14px;background:var(--soft);border-left:3px solid var(--yellow);border-radius:8px;color:var(--muted);font-size:13px;line-height:1.65;font-style:italic;}
.phase-context b{color:#17243B;font-style:normal;}
.phase-context:last-child{margin-bottom:0;}

.phase-body{margin:0;color:var(--muted);font-size:13.5px;line-height:1.7;}
.phase-body:last-child{margin-bottom:0;}

.phase-deps-line{margin:0;font-size:13.5px;color:#17243B;}
.phase-deps-line b{color:#17243B;}

/* "View Details" pill-button trigger, matching the reference's button exactly */
.phase-view-summary{
  cursor:pointer;list-style:none;
  display:inline-flex;align-items:center;gap:6px;
  background:var(--soft);color:var(--navy);
  font-family:"Montserrat",sans-serif;font-weight:800;font-size:13px;
  padding:10px 18px;border-radius:999px;border:1px solid var(--line);
  margin-top:12px;
  transition:background .15s ease;
}
.phase-view-summary::-webkit-details-marker{display:none;}
.phase-view-summary::after{content:"›";font-size:16px;line-height:1;}
.phase-view-summary:hover{background:#E4ECFB;}
.phase-view-details[open] > .phase-view-summary::after{content:"⌄";}

.phase-details{margin-top:12px;background:#F1F5FB;border:1px solid #DDE7F5;border-radius:12px;padding:15px 16px;}

.phase-subblock{margin-bottom:16px;}
.phase-subblock:last-child{margin-bottom:0;}
.phase-subblock-label{display:block;margin:0 0 8px;font-family:"Montserrat",sans-serif;font-weight:800;font-size:12px;color:#17243B;text-transform:uppercase;letter-spacing:.4px;}

.phase-submit-node .phase-card-inner{padding-bottom:26px;}

/* Compact status pill matching the reference's "Status: ..." tag next to
   the Submit Task button, scoped to this card only -- .status-box's base
   rule (used nowhere else on this page) is left alone. */
.phase-submit-node .status-box{
  display:inline-flex;align-items:center;
  margin:0 0 16px;padding:9px 16px;
  border-radius:999px;background:var(--soft);border:1px solid var(--line);
  font-size:13px;
}

.phase-submit .field{margin-bottom:12px;}
.phase-submit label{display:block;margin:0 0 6px;font-family:"Montserrat",sans-serif;font-weight:700;font-size:13px;color:#17243B;}
.phase-submit input[type="text"],
.phase-submit textarea{padding:12px 14px;border-radius:10px;font-size:14px;}
.phase-submit textarea{min-height:80px;}
.phase-submit .row{align-items:center;}

@media (max-width:900px){
  .phase3-frame{grid-template-columns:1fr;row-gap:28px;}
  .phase-node{display:block;width:100%;min-width:0;max-width:100%;}
  .phase-node.align-left,
  .phase-node.align-right{align-self:stretch;margin-left:0;margin-right:0;}
  .phase-link{display:none;}
  .phase-node{margin-bottom:28px;}
  .phase-card-inner{padding:22px 20px 22px 60px;}
  .phase-tab{width:36px;}
  .project-title{font-size:26px;}
  .phase-icon{width:34px;height:34px;font-size:15px;}
  .phase-title-text{font-size:15px;}
}

/* =========================================================
   AI PROJECT BREAKDOWN
   Project -> AI Analysis -> Modules/Work Areas -> (existing) Atomic Tasks
   ========================================================= */

.ai-breakdown{
  margin:0 0 44px;
  background:#fff;
  border:1px solid var(--line);
  border-radius:20px;
  box-shadow:var(--shadow);
  padding:30px 32px;
}

.ai-breakdown-label{
  display:inline-flex;align-items:center;gap:8px;
  padding:7px 16px;border-radius:999px;
  background:var(--navy);color:#fff;
  font-family:"Montserrat",sans-serif;font-weight:800;font-size:12.5px;
  letter-spacing:.3px;margin-bottom:16px;
}

.ai-analysis-text{
  margin:0 0 26px;color:#242B3B;font-size:15px;line-height:1.8;
  max-width:900px;
}

.ai-modules-heading{
  margin:0 0 14px;color:var(--navy);
  font-family:"Montserrat",sans-serif;font-weight:800;font-size:15px;
  text-transform:uppercase;letter-spacing:.4px;
}

.ai-modules-grid{
  display:grid;grid-template-columns:repeat(auto-fit, minmax(240px,1fr));
  gap:16px;margin-bottom:20px;
}

/* =========================================================
   STUDENT PROJECT PACKAGE HIERARCHY -- groups the existing sections
   (unchanged content) under the explicit Project -> System -> Team ->
   My Role reading order a student should follow, per spec §14/§51.
   ========================================================= */

/* Vertical timeline: a rail column (number + connecting line) beside each
   group's content, so the whole numbered Project/System/Team/My Role
   progression reads as one continuous vertical timeline (reference
   design) instead of separate horizontal dividers. Pure presentation --
   still the same groups, same order, same content. */
.package-group{
  display:grid;
  grid-template-columns:44px 1fr;
  column-gap:18px;
  margin:0 0 40px;
  position:relative;
}
.package-group:last-child{margin-bottom:0;}
.package-group-rail{
  position:relative;
  display:flex;
  justify-content:center;
}
.package-group-rail::before{
  content:"";
  position:absolute;
  top:44px;
  bottom:-40px;
  left:50%;
  width:2px;
  transform:translateX(-50%);
  background:var(--line);
  z-index:0;
}
.package-group:last-child .package-group-rail::before{display:none;}
.package-group-content{min-width:0;}
.package-group-label{
  display:flex;align-items:center;gap:12px;
  margin:0 0 18px;
  font-family:"Montserrat",sans-serif;font-weight:900;font-size:19px;
  color:var(--navy);
}
.package-group-num{
  position:relative;z-index:1;
  display:inline-flex;align-items:center;justify-content:center;flex:none;
  width:44px;height:44px;border-radius:50%;
  background:var(--navy);color:#fff;font-size:17px;font-weight:800;
  font-family:"Montserrat",sans-serif;
  box-shadow:0 6px 16px rgba(10,46,93,.22);
}
.package-group-label::after{content:"";flex:1;height:1px;background:var(--line);}

@media (max-width:720px){
  .package-group{grid-template-columns:36px 1fr;column-gap:12px;}
  .package-group-rail::before{top:36px;}
  .package-group-num{width:36px;height:36px;font-size:15px;}
  .package-group-label{font-size:16px;}
}

/* =========================================================
   REFERENCE REDESIGN (docs/capstone-task-reference.png) -- card grid
   system reused by every M2 Tier 2 section below. Presentation only; every
   card is still filled from the exact same real data the old
   .phase-details/.phase-subblock markup read.
   ========================================================= */

.qc-grid{display:grid;grid-template-columns:repeat(auto-fit, minmax(260px, 1fr));gap:18px;margin-bottom:18px;}
.qc-grid:last-child{margin-bottom:0;}
.qc-grid-full{grid-template-columns:1fr;}

.qc-card{
  background:#fff;border:1px solid var(--line);border-radius:16px;
  box-shadow:0 8px 24px rgba(10,46,93,.06);padding:22px 24px;
}
.qc-card-head{display:flex;align-items:center;gap:10px;margin:0 0 14px;}
.qc-card-icon{
  display:inline-flex;align-items:center;justify-content:center;flex:none;
  width:30px;height:30px;border-radius:9px;background:var(--soft);font-size:14px;
}
.qc-card-title{margin:0;font-family:"Montserrat",sans-serif;font-weight:800;font-size:14.5px;color:var(--navy);}
.qc-card-body{font-size:13.5px;line-height:1.7;color:var(--muted);}
.qc-card-body p{margin:0 0 10px;}
.qc-card-body p:last-child{margin-bottom:0;}
.qc-card-body b{color:#17243B;}
.qc-card-body ul,.qc-card-body ol{margin:0;padding-left:18px;}
.qc-card-body li{margin-bottom:6px;}
.qc-card-body li:last-child{margin-bottom:0;}
.qc-card-sub{margin:14px 0 0;}
.qc-card-sub:first-child{margin-top:0;}
.qc-card-sub-label{display:block;margin:0 0 6px;font-family:"Montserrat",sans-serif;font-weight:800;font-size:11px;color:#17243B;text-transform:uppercase;letter-spacing:.3px;}

.qc-req-row{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid var(--line);}
.qc-req-row:first-child{padding-top:0;}
.qc-req-row:last-child{border-bottom:none;padding-bottom:0;}
.qc-req-key{color:var(--blue);font-family:"Montserrat",sans-serif;font-weight:800;font-size:12px;margin-right:8px;white-space:nowrap;}
.qc-req-title{font-size:13.5px;color:#17243B;}
.qc-status-pill{flex:none;padding:4px 12px;border-radius:999px;font-size:10.5px;font-weight:800;font-family:"Montserrat",sans-serif;white-space:nowrap;}
.qc-status-pill.done{background:#DCFCE7;color:#15803D;}
.qc-status-pill.pending{background:#FFF3DC;color:#B45309;}

.qc-role-grid{display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:16px;}
.qc-role-card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:18px 20px;}
.qc-role-card h5{margin:0 0 8px;font-family:"Montserrat",sans-serif;font-weight:800;font-size:14px;color:var(--navy);}
.qc-role-card p{margin:0 0 10px;font-size:13px;color:var(--muted);line-height:1.6;}

.qc-diagram{display:flex;flex-direction:column;align-items:center;gap:2px;margin:4px 0 2px;}
.qc-diagram-box{
  width:100%;padding:11px 14px;border-radius:10px;
  background:var(--soft);border:1px solid var(--line);text-align:center;
  font-family:"Montserrat",sans-serif;font-weight:700;font-size:12.5px;color:var(--navy);
}
.qc-diagram-arrow{color:var(--blue);font-size:15px;line-height:1;}

.qc-link-btn{
  display:inline-flex;align-items:center;gap:6px;margin-top:12px;
  color:var(--blue);font-family:"Montserrat",sans-serif;font-weight:800;font-size:12.5px;
}

/* My Tasks -- horizontal step flow */
.qc-steps{display:flex;flex-wrap:wrap;align-items:stretch;gap:2px 0;}
.qc-step{
  flex:1 1 220px;min-width:210px;max-width:280px;
  background:#fff;border:1px solid var(--line);border-radius:14px;
  box-shadow:0 8px 24px rgba(10,46,93,.06);padding:16px 18px;
}
.qc-step-connector{flex:none;display:flex;align-items:center;justify-content:center;width:26px;color:var(--blue);font-size:17px;align-self:center;}
.qc-step-head{display:flex;align-items:center;gap:8px;margin-bottom:10px;}
.qc-step-num{
  display:inline-flex;align-items:center;justify-content:center;flex:none;
  width:22px;height:22px;border-radius:50%;background:var(--navy);color:#fff;
  font-size:11px;font-weight:800;font-family:"Montserrat",sans-serif;
}
.qc-step-icon{font-size:14px;}
.qc-step-title{margin:0;font-family:"Montserrat",sans-serif;font-weight:800;font-size:12.5px;color:var(--navy);}
.qc-step-body{font-size:12.5px;color:var(--muted);line-height:1.6;}
.qc-step-body p{margin:0 0 8px;}
.qc-step-body p:last-child{margin-bottom:0;}
.qc-step-body ul,.qc-step-body ol{margin:0;padding-left:16px;}
.qc-step-body li{margin-bottom:4px;}
@media (max-width:820px){
  .qc-step-connector{display:none;}
  .qc-step{flex:1 1 100%;max-width:100%;}
}

.ai-module-card{
  background:var(--soft);border:1px solid var(--line);border-radius:14px;
  padding:18px 18px 16px;
}

.ai-module-title{
  margin:0 0 8px;color:var(--navy);
  font-family:"Montserrat",sans-serif;font-weight:800;font-size:14.5px;
}

.ai-module-why{
  margin:0 0 12px;color:var(--muted);font-size:13px;line-height:1.65;
}

.ai-module-tasks{display:flex;flex-wrap:wrap;gap:4px 6px;}

.ai-rationale{
  margin:0;padding:14px 18px;background:#FFF8EA;border:1px solid rgba(255,194,74,.4);
  border-radius:12px;color:#5B4A1F;font-size:13.5px;line-height:1.7;
}
.ai-rationale b{color:#8A6412;}

@media (max-width:720px){
  .ai-breakdown{padding:22px 18px;}
  .ai-modules-grid{grid-template-columns:1fr;}
}

  </style>
  <!-- Phone header layout (see the file's header comment). -->
  <link rel="stylesheet" href="assets/css/mobile-header.css">
</head>
<body data-project-id="<?= (int)($_GET['project_id'] ?? 0) ?>" data-team-id="<?= (int)($_GET['team_id'] ?? 0) ?>">
  <header class="nav-wrap" id="navWrap">
    <div class="progress"><div id="progressBar"></div></div>
    <nav class="nav">
      <a class="logo" href="student-dashboard.php#home">QOYN</a>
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
          <li><a href="student-dashboard.php#home" data-i18n="nav_home">Home</a></li>
          <li><a href="student_ai_results.php">AI Results</a></li>
          <li><a href="student_career_fit.php">Career Fit</a></li>
          <!-- Restored: the project/team Chat link that used to sit in this page's
               top bar (removed when the header was swapped for the shared one).
               Opens the existing student chat page (student_chat.php +
               api/chat/*). The href is upgraded on load (see script below) to
               deep-link straight into this student's real Phase 3 project/team
               chat thread; it stays a plain link to the chat page if they
               have no team chat yet. -->
          <li><a href="student_chat.php" id="capstoneChatLink" data-i18n="chat">Chat</a></li>
          <li><a href="#" id="logoutBtn" class="nav-logout" data-i18n="logout">Logout</a></li>
        </ul>
      </div>
      <div class="nav-right"></div>
    </nav>
  </header>

  <!-- docs/capstone-task-reference.png layout: welcome hero, then the full
       project package (projectHeaderBox: Project → System → Team → My
       Role) and the task-execution journey (tasksBox: My Tasks) in a
       single full-width column below it -- spec §13 "the student must not
       receive only the task". Pure DOM position/CSS, no render logic
       changed. -->
  <section class="phase3-hero">
    <div class="container">
      <div class="phase3-frame">
        <div class="phase3-center">
          <span class="phase3-save-badge">★&nbsp; Save</span>

          <h1 class="phase3-title" data-i18n="phase3_hero_title" data-i18n-html="true">
            <span class="navy">Phase3 Unlocked!</span> Time for the Big Project
          </h1>

          <p class="phase3-desc" data-i18n="phase3_hero_desc">
            Congratulations! By collecting 20,000 coins, you've proven your abilities and unlocked Phase Three.
            Now it's time to step into the big project, collaborate with others, and turn your knowledge into real impact.
          </p>

          <div class="phase3-stats">
            <div class="phase3-stat">
              <span class="phase3-stat-icon phase3-stat-icon-coins">★</span>
              <div class="phase3-stat-text">
                <b>20,000</b>
                <span>Coins Earned</span>
              </div>
            </div>
            <div class="phase3-stat-divider"></div>
            <div class="phase3-stat">
              <span class="phase3-stat-icon phase3-stat-icon-lock">🔒</span>
              <div class="phase3-stat-text">
                <b>Phase 3 Unlocked</b>
                <span>You're making great progress!</span>
              </div>
            </div>
          </div>
        </div>

        <div class="hero-visual">
          <img class="hero-visual-img" src="uploads/phase3_hero_trophy.png" alt="" aria-hidden="true">
        </div>
      </div>
    </div>
  </section>

  <div class="wrap">
    <div id="projectHeaderBox"></div>
    <div id="githubWorkspaceBox"></div>
    <div id="tasksBox" class="muted loading-center" data-i18n="loading">Loading...</div>
  </div>

<script>
const API_BASE = "../utbn-backend/api";

function __t(key, fallback = ""){
  if (typeof MESSAGES !== "undefined" && MESSAGES && MESSAGES[key]) return MESSAGES[key];
  return fallback || key;
}

async function apiGet(path){
  const res = await fetch(`${API_BASE}/${path}`, { credentials:"include" });
  const j = await res.json().catch(()=>({}));
  return { ok:res.ok, status:res.status, json:j };
}

async function apiPostForm(path, formData){
  // Security hardening (QOYN Security Audit - Finding M2): send the
  // session's CSRF token on every write through this helper (used by
  // phase3/task_submit.php only), same existing pattern used elsewhere
  // (e.g. assets/js/settings.js's csrfHeaders()).
  const res = await fetch(`${API_BASE}/${path}`, {
    method:"POST",
    credentials:"include",
    headers: { "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
    body: formData
  });
  const text = await res.text();
  let j = {};
  try { j = JSON.parse(text); } catch { j = {_raw:text}; }
  return { ok:res.ok, status:res.status, json:j };
}

function esc(s){
  return (s ?? "").toString()
    .replaceAll("&","&amp;")
    .replaceAll("<","&lt;")
    .replaceAll(">","&gt;")
    .replaceAll('"',"&quot;")
    .replaceAll("'","&#039;");
}

function arrSafe(v){
  if (Array.isArray(v)) return v;
  try {
    const j = JSON.parse(v);
    return Array.isArray(j) ? j : [];
  } catch {
    return [];
  }
}

function objSafe(v){
  if (v && typeof v === "object" && !Array.isArray(v)) return v;
  try {
    const j = JSON.parse(v);
    return (j && typeof j === "object" && !Array.isArray(j)) ? j : {};
  } catch {
    return {};
  }
}

function pills(items){
  items = items || [];
  if (!items.length) return `<span class="muted small">—</span>`;
  return items.map(x => `<span class="pill">${esc(x)}</span>`).join("");
}

// related_components/related_entities items are either a plain string
// (older projects, or a deterministic-only match with no "why") or
// {name, why} (this task's own AI-authored reasoning, or a validated
// cross-reference) -- render whichever shape is present, never crash on
// either.
function relevanceItemLine(item){
  const name = (typeof item === "string") ? item : (item && item.name) || "";
  const why = (typeof item === "object" && item && item.why) ? item.why : "";
  return `<li><b>${esc(name)}</b>${why ? ` — ${esc(why)}` : ``}</li>`;
}

function getStatusText(st){
  st = (st || "ASSIGNED").toUpperCase();

  if (st === "WAITING_COMPANY_REVIEW") return __t("phase3_status_waiting_review", "Submitted and waiting for company review");
  if (st === "REVIEWED") return __t("phase3_status_reviewed", "Your submission has been reviewed");
  if (st === "SELECTED") return __t("phase3_status_selected", "You have been selected in the project");
  if (st === "NOT_SELECTED") return __t("phase3_status_not_selected", "You were not selected");
  return __t("phase3_status_assigned", "Task assigned to you");
}

const ROLE_ICONS = {
  fullstack: "💻",
  ml_engineer: "🤖",
  algorithm_engineer: "🧮",
  pentester: "🛡️"
};

function roleIcon(roleKey){
  return ROLE_ICONS[(roleKey || "").toLowerCase()] || "🧩";
}

function findTaskDetail(architectJsonRaw, taskCode){
  const root = objSafe(architectJsonRaw);
  const tasks = Array.isArray(root.tasks) ? root.tasks : [];
  return tasks.find(x => x && x.task_code === taskCode) || null;
}

// Builds one task's info as a sequence of guided-journey nodes (Task
// Overview -> Skills -> Team Size -> Acceptance Criteria -> [Implementation
// Details] -> Submit), matching refrences/phase3_reference.jpeg's pattern
// of one numbered card per concept, rather than one big card per task.
function buildTaskNodes(t, taskIndex, requirements){
  requirements = requirements || [];
  const skills = arrSafe(t.skills || t.skills_json);
  const acc    = arrSafe(t.acceptance || t.acceptance_json);
  const deps   = arrSafe(t.dependencies || t.dependencies_json);

  // Implementation steps / deliverables / definition-of-done aren't stored as
  // their own phase3_tasks columns -- they live inside the project's
  // architect_json.tasks[] (same JSON blob the AI Project Breakdown section
  // already reads), matched here by task_code. Older tasks generated before
  // this existed simply won't have them, so those nodes are skipped
  // gracefully rather than rendering empty.
  const detail = findTaskDetail(t.architect_json, t.task_code) || {};
  const context = (detail.context || "").toString().trim();
  const steps = arrSafe(detail.steps);
  const filesComponents = arrSafe(detail.files_components);
  const inputs = arrSafe(detail.inputs);
  const outputs = arrSafe(detail.outputs);
  const technicalRequirements = arrSafe(detail.technical_requirements);
  const deliverables = arrSafe(detail.deliverables);
  const dod = arrSafe(detail.definition_of_done);
  const testingInstructions = arrSafe(detail.testing_instructions);

  const st = (t.assignment_status || t.status || "ASSIGNED").toUpperCase();
  const statusText = getStatusText(st);

  const taskId = t.task_id || t.id || 0;
  const submitted = !!t.submission_id;
  const canSubmit = !submitted && st === "ASSIGNED";
  const order = t.task_order || (taskIndex + 1);

  // M2 Tier 1: task -> requirement traceability, resolved from the
  // requirement keys my_tasks.php already attached to this task
  // (t.requirement_ids) against the project's own requirements list.
  // Empty/missing on an older project or an unlinked task -- renders
  // nothing extra, never fabricated.
  const myReqIds = arrSafe(t.requirement_ids);
  const myReqs = requirements.filter(r => myReqIds.includes(r.key));
  const traceabilityLine = myReqs.length
    ? `<p class="phase-body small"><b>${esc(__t("phase3_task_implements", "Implements"))}:</b> ${myReqs.map(r => `[${esc(r.key)}] ${esc(r.title || "")}`).join(", ")}</p>`
    : ``;

  // M2 Tier 1: live dependency status (spec §19) -- my_tasks.php computes
  // this from each dependency's actual latest reviewed decision, not a
  // static "has dependencies" flag. Falls back to nothing extra if the
  // backend didn't provide it (e.g. an older cached response shape),
  // leaving the existing static "Depends on" line as the only output --
  // never breaks on missing data.
  const depStatus = t.dependency_status;
  let liveDepsLine = ``;
  if (depStatus) {
    if (depStatus.ready) {
      liveDepsLine = `<p class="phase-body small"><span class="pill">${esc(__t("phase3_ready", "READY"))}</span> ${esc(__t("phase3_ready_caption", "All dependencies are complete — you can start."))}</p>`;
    } else {
      const blockingList = (depStatus.blocking || [])
        .map(b => `${esc(b.task_code)} (${esc(b.status)})`)
        .join(", ");
      liveDepsLine = `<p class="phase-body small"><span class="pill">${esc(__t("phase3_blocked", "BLOCKED"))}</span> ${esc(__t("phase3_blocked_by", "Blocked by"))}: ${blockingList}</p>`;
    }
  }

  // Spec §44 "Depends On You" -- the reverse direction: which OTHER tasks
  // (possibly a teammate's) are waiting on this one. my_tasks.php computes
  // this from the project's own sibling tasks; only rendered when non-empty,
  // same fallback discipline as liveDepsLine above.
  const dependents = arrSafe(t.dependents);
  const dependsOnYouLine = dependents.length
    ? `<p class="phase-body small"><b>${esc(__t("phase3_depends_on_you", "Depends On You"))}:</b> ${pills(dependents)}</p>`
    : ``;

  const nodes = [];

  nodes.push({
    tab: `${esc(__t("task_id", "Task"))} ${esc(order)}`,
    icon: "🔍",
    title: `${nodes.length + 1} ${esc(__t("phase3_task_overview", "Task Overview"))}`,
    body: `
      <div class="phase-task-tag">${esc(t.task_code || "—")} — ${esc(t.role_name || "—")}</div>
      <p class="phase-desc">${esc(t.description || "")}</p>
      ${context ? `<p class="phase-context"><b>${esc(__t("phase3_task_why", "Why"))}:</b> ${esc(context)}</p>` : ``}
      ${traceabilityLine}
      <p class="phase-deps-line">
        ${deps.length
          ? `<b>${esc(__t("phase3_task_depends_on", "Depends on"))}:</b> ${pills(deps)}`
          : `<span class="muted small">${esc(__t("phase3_no_dependencies", "No dependencies — you can start right away."))}</span>`
        }
      </p>
      ${liveDepsLine}
      ${dependsOnYouLine}
    `
  });

  nodes.push({
    tab: `${skills.length} ${esc(__t("skills", "Skills"))}`,
    icon: "📋",
    title: `${nodes.length + 1} ${esc(__t("skills", "Skills"))}`,
    body: `
      <div>${pills(skills)}</div>
      <p class="phase-body" style="margin-top:10px">${esc(__t("phase3_task_skills_caption", "Core skills required to successfully complete this task."))}</p>
    `
  });

  const teamSizeNum = Number(t.team_size);
  const teamSize = Number.isFinite(teamSizeNum) ? teamSizeNum : "?";

  nodes.push({
    tab: `${esc(teamSize)} ${esc(__t("students", "Students"))}`,
    icon: "👥",
    title: `${nodes.length + 1} ${esc(__t("team_size", "Team Size"))}`,
    body: `<p class="phase-body">${esc(__t("phase3_team_size_caption", "Total students assigned to this project."))}</p>`
  });

  // Acceptance criteria is company/AI-derived narrative content, not
  // platform-required metadata like skills/team_size above -- when the
  // company gave nothing to ground it in and the AI's own output was
  // genuinely thin, phase3_ensure_acceptance() now allows this to come
  // back empty (see architect.php) rather than padding with fabricated
  // placeholder text. An empty result omits the node entirely.
  if (acc.length) {
    nodes.push({
      tab: esc(__t("view_details", "View Details")),
      icon: "🛡️",
      title: `${nodes.length + 1} ${esc(__t("acceptance_criteria", "Acceptance Criteria"))}`,
      body: `
        <p class="phase-body">${esc(__t("phase3_task_acceptance_caption", "Click to view the detailed acceptance criteria for this task."))}</p>
        <details class="phase-view-details">
          <summary class="phase-view-summary">${esc(__t("view_details", "View Details"))}</summary>
          <div class="phase-details">
            <ul class="small">${acc.map(x => `<li>${esc(x)}</li>`).join("")}</ul>
          </div>
        </details>
      `
    });
  }

  if (steps.length || technicalRequirements.length || filesComponents.length || inputs.length || outputs.length || deliverables.length || dod.length || testingInstructions.length) {
    nodes.push({
      tab: esc(__t("view_details", "View Details")),
      icon: "🛠️",
      title: `${nodes.length + 1} ${esc(__t("phase3_task_implementation", "Implementation Details"))}`,
      body: `
        <p class="phase-body">${esc(__t("phase3_task_implementation_caption", "View the implementation plan, technical requirements, and deliverables for this task."))}</p>
        <details class="phase-view-details">
          <summary class="phase-view-summary">${esc(__t("view_details", "View Details"))}</summary>
          <div class="phase-details">
            ${steps.length ? `
            <div class="phase-subblock">
              <span class="phase-subblock-label">${esc(__t("phase3_task_steps", "Implementation Steps"))}</span>
              <ol class="small">${steps.map(x => `<li>${esc(x)}</li>`).join("")}</ol>
            </div>
            ` : ``}
            ${technicalRequirements.length ? `
            <div class="phase-subblock">
              <span class="phase-subblock-label">${esc(__t("phase3_task_technical_requirements", "Technical Requirements"))}</span>
              <ul class="small">${technicalRequirements.map(x => `<li>${esc(x)}</li>`).join("")}</ul>
            </div>
            ` : ``}
            ${filesComponents.length ? `
            <div class="phase-subblock">
              <span class="phase-subblock-label">${esc(__t("phase3_task_files_components", "Files / Components"))}</span>
              <div>${pills(filesComponents)}</div>
            </div>
            ` : ``}
            ${inputs.length ? `
            <div class="phase-subblock">
              <span class="phase-subblock-label">${esc(__t("phase3_task_inputs", "Inputs"))}</span>
              <div>${pills(inputs)}</div>
            </div>
            ` : ``}
            ${outputs.length ? `
            <div class="phase-subblock">
              <span class="phase-subblock-label">${esc(__t("phase3_task_outputs", "Outputs"))}</span>
              <div>${pills(outputs)}</div>
            </div>
            ` : ``}
            ${deliverables.length ? `
            <div class="phase-subblock">
              <span class="phase-subblock-label">${esc(__t("phase3_task_deliverables", "Deliverables"))}</span>
              <div>${pills(deliverables)}</div>
            </div>
            ` : ``}
            ${dod.length ? `
            <div class="phase-subblock">
              <span class="phase-subblock-label">${esc(__t("phase3_task_dod", "Definition of Done"))}</span>
              <ul class="small">${dod.map(x => `<li>${esc(x)}</li>`).join("")}</ul>
            </div>
            ` : ``}
            ${testingInstructions.length ? `
            <div class="phase-subblock">
              <span class="phase-subblock-label">${esc(__t("phase3_task_testing", "Testing"))}</span>
              <ol class="small">${testingInstructions.map(x => `<li>${esc(x)}</li>`).join("")}</ol>
            </div>
            ` : ``}
          </div>
        </details>
      `
    });
  }

  // Student Task Execution Package: this task's own slice of the
  // project-wide Tier 2 data (architect.php links these deterministically
  // per task -- see phase3_link_task_to_package()/phase3_compute_out_of_scope()).
  // Missing/empty on an older project (no Tier 2 data at all) or when
  // genuinely no relevant item was found -- renders nothing extra rather
  // than a fabricated placeholder.
  const relComponents = arrSafe(detail.related_components);
  const relEntities = arrSafe(detail.related_entities);
  const relEndpoints = arrSafe(detail.related_endpoints);
  const relSecurity = arrSafe(detail.related_security);
  const outOfScope = arrSafe(detail.out_of_scope);
  const hasExecutionContext = relComponents.length || relEntities.length || relEndpoints.length || relSecurity.length || outOfScope.length;

  if (hasExecutionContext) {
    const contextNum = nodes.length + 1;
    nodes.push({
      tab: esc(__t("view_details", "View Details")),
      icon: "🧭",
      title: `${contextNum} ${esc(__t("phase3_task_execution_context", "Project Context For This Task"))}`,
      body: `
        <p class="phase-body">${esc(__t("phase3_task_execution_context_caption", "Exactly which parts of the project this task touches — architecture, data, APIs, and security."))}</p>
        <details class="phase-view-details">
          <summary class="phase-view-summary">${esc(__t("view_details", "View Details"))}</summary>
          <div class="phase-details">
            ${relComponents.length ? `
            <div class="phase-subblock">
              <span class="phase-subblock-label">${esc(__t("phase3_related_components", "Related Architecture Components"))}</span>
              <ul class="small">${relComponents.map(c => relevanceItemLine(c)).join("")}</ul>
            </div>
            ` : ``}
            ${relEntities.length ? `
            <div class="phase-subblock">
              <span class="phase-subblock-label">${esc(__t("phase3_related_entities", "Related Data Entities"))}</span>
              <ul class="small">${relEntities.map(e => relevanceItemLine(e)).join("")}</ul>
            </div>
            ` : ``}
            ${relEndpoints.length ? `
            <div class="phase-subblock">
              <span class="phase-subblock-label">${esc(__t("phase3_related_endpoints", "Related API Endpoints"))}</span>
              <ul class="small">${relEndpoints.map(e => `<li><b>${esc(e.method || "GET")} ${esc(e.path || "")}</b> — ${esc(e.purpose || "")}${e.why && e.why !== e.purpose ? ` <span class="muted">(${esc(e.why)})</span>` : ``}</li>`).join("")}</ul>
            </div>
            ` : ``}
            ${relSecurity.length ? `
            <div class="phase-subblock">
              <span class="phase-subblock-label">${esc(__t("phase3_related_security", "Security Requirements That Apply"))}</span>
              <ul class="small">${relSecurity.map(s => `<li><b>[${esc(s.key || "")}]</b> ${esc(s.title || "")} — ${esc(s.description || "")}${s.why && s.why !== s.description ? ` <span class="muted">(${esc(s.why)})</span>` : ``}</li>`).join("")}</ul>
            </div>
            ` : ``}
            ${outOfScope.length ? `
            <div class="phase-subblock">
              <span class="phase-subblock-label">${esc(__t("phase3_out_of_scope", "Out of Scope (handled by other tasks)"))}</span>
              <ul class="small">${outOfScope.map(o => `<li><b>${esc(o.task_code || "")}</b>: ${esc(o.description || "")}</li>`).join("")}</ul>
            </div>
            ` : ``}
          </div>
        </details>
      `
    });
  }

  // Critical fix: this card's displayed status/decision/score/rating must
  // NEVER be driven by phase3_task_assignments.status text (assignment
  // workflow state, e.g. stale/out-of-sync "REVIEWED") -- only by whether
  // a real phase3_task_submissions row, and real partner_review_save.php
  // fields on it, actually exist for THIS student's THIS task (both
  // already scoped correctly by my_tasks.php's task_id+student_id join).
  // Three, and only three, states -- each gated on real data alone:
  //   1) no submission row at all      -> submit form, "No submission yet"
  //   2) submission row, no review yet -> real submission, "Awaiting Review"
  //   3) submission row + real review  -> real submission + real decision/score/rating
  if (!submitted) {
    const submitNum = nodes.length + 1;
    nodes.push({
      tab: esc(__t("phase3_no_submission_short", "No submission")).slice(0, 22),
      icon: "📤",
      title: `${submitNum} ${esc(__t("submit_the_project", "Submit the Project"))}`,
      extraClass: "phase-submit-node",
      body: `
        <div class="status-box small">
          <b>${esc(__t("status", "Status"))}:</b> ${esc(__t("phase3_no_submission_yet", "No submission yet"))}
        </div>
        <div class="phase-submit">
          <div class="field">
            <label for="repo_${taskId}">${esc(__t("repo_url_optional", "Repo URL (optional)"))}</label>
            <input type="text" placeholder="${esc(__t("repo_url_optional", "Repo URL (optional)"))}" id="repo_${taskId}" ${canSubmit ? "" : "disabled"}/>
          </div>

          <div class="field">
            <label for="zip_${taskId}">${esc(__t("zip_file", "ZIP File"))}</label>
            <input type="file" id="zip_${taskId}" ${canSubmit ? "" : "disabled"}/>
            <div class="muted small submit-note">${esc(__t("phase3_zip_note", "Preferably a ZIP containing your part files + a small README."))}</div>
          </div>

          <div class="field">
            <label for="notes_${taskId}">${esc(__t("comment_optional", "Comment / note for reviewer or company (optional)"))}</label>
            <textarea rows="3" placeholder="${esc(__t("comment_optional", "Comment / note for reviewer or company (optional)"))}" id="notes_${taskId}" ${canSubmit ? "" : "disabled"}></textarea>
          </div>

          <div class="row">
            ${canSubmit
              ? `<button class="btn primary" type="button" onclick="submitTask(${taskId})">${esc(__t("submit_task", "Submit Task"))}</button>`
              : `<span class="muted">${esc(__t("cannot_resubmit_now", "You cannot resubmit now."))}</span>`
            }
            <span class="muted" id="msg_${taskId}"></span>
          </div>

          ${canSubmit && t.github_account ? `
          <div class="row" style="margin-top:8px">
            <button class="btn ghost" type="button" onclick="submitTaskViaGithub(${taskId})">🐙 ${esc(__t("phase3_submit_via_github", "Submit via GitHub"))}${t.github_pr ? ` (PR #${esc(t.github_pr.pr_number)})` : ``}</button>
            <span class="muted" id="githubMsg_${taskId}"></span>
          </div>
          ` : ``}

          <div id="ai_${taskId}" style="margin-top:10px"></div>
        </div>
      `
    });
  } else {
    // Submission & Review (spec §29/§32): once submitted, the student
    // should keep seeing what they sent and what the company decided --
    // never just have the whole card go silent. Every field here is
    // already returned by my_tasks.php's real submission columns; a field
    // the review hasn't touched yet (e.g. no score until a human reviews
    // it) is simply omitted rather than shown as a fabricated 0/blank.
    const reviewNum = nodes.length + 1;
    const hasScore = t.score !== null && t.score !== undefined && t.score !== "";
    const hasDecision = !!(t.decision && String(t.decision).trim());
    const hasRating = t.partner_rating !== null && t.partner_rating !== undefined && t.partner_rating !== "";
    const hasComment = !!(t.partner_comment && String(t.partner_comment).trim());
    const hasReview = hasScore || hasDecision || hasRating || hasComment || !!t.partner_reviewed_at;
    const reviewStatusLabel = hasReview
      ? __t("phase3_status_reviewed", "Your submission has been reviewed")
      : __t("phase3_awaiting_review_status", "Submitted — Awaiting Review");

    nodes.push({
      tab: esc(reviewStatusLabel).slice(0, 22),
      icon: "📨",
      title: `${reviewNum} ${esc(__t("phase3_submission_review", "Submission & Review"))}`,
      body: `
        <div class="status-box small">
          <b>${esc(__t("status", "Status"))}:</b> ${esc(reviewStatusLabel)}
        </div>
        <div class="phase-details">
          <div class="phase-subblock">
            <span class="phase-subblock-label">${esc(__t("phase3_your_submission", "Your Submission"))}</span>
            ${t.repo_url ? `<p class="phase-body small"><b>${esc(__t("phase3_repo_url", "Repository"))}:</b> ${esc(t.repo_url)}</p>` : ``}
            ${t.zip_path ? `<p class="phase-body small">${esc(__t("phase3_zip_submitted", "A ZIP file was submitted."))}</p>` : ``}
            ${t.notes ? `<p class="phase-body small"><b>${esc(__t("phase3_your_note", "Your note"))}:</b> ${esc(t.notes)}</p>` : ``}
            ${t.latest_submitted_at ? `<p class="muted small">${esc(__t("phase3_submitted_at", "Submitted"))}: ${esc(t.latest_submitted_at)}</p>` : ``}
          </div>
          ${hasReview ? `
          <div class="phase-subblock">
            <span class="phase-subblock-label">${esc(__t("phase3_company_review", "Company Review"))}</span>
            ${hasDecision ? `<p class="phase-body small"><b>${esc(__t("phase3_decision", "Decision"))}:</b> ${esc(t.decision)}</p>` : ``}
            ${hasScore ? `<p class="phase-body small"><b>${esc(__t("phase3_score", "Score"))}:</b> ${esc(t.score)}</p>` : ``}
            ${hasRating ? `<p class="phase-body small"><b>${esc(__t("phase3_rating", "Rating"))}:</b> ${esc(t.partner_rating)}/5</p>` : ``}
            ${hasComment ? `<p class="phase-body small"><b>${esc(__t("phase3_reviewer_comment", "Reviewer comment"))}:</b> ${esc(t.partner_comment)}</p>` : ``}
            ${t.partner_reviewed_at ? `<p class="muted small">${esc(__t("phase3_reviewed_at", "Reviewed"))}: ${esc(t.partner_reviewed_at)}</p>` : ``}
          </div>
          ` : `
          <div class="phase-subblock">
            <span class="pill">${esc(__t("phase3_awaiting_review_pill", "Awaiting Review"))}</span>
            <p class="muted small" style="margin-top:8px">${esc(__t("phase3_awaiting_review", "Your submission was received. The company hasn't reviewed it yet -- no decision, score, or rating exists yet."))}</p>
          </div>
          `}
        </div>
      `
    });
  }

  return nodes;
}

// Renders one guided-journey node, alternating left/right along the flow
// (globalIndex spans ALL nodes across ALL of this project's tasks, so the
// zigzag stays continuous even across task boundaries) with a curved
// dashed connector down to the next node -- omitted on the very last one.
// Horizontal step card (docs/capstone-task-reference.png "My Tasks --
// Execution & Submission" row) -- node.title already carries "N Label"
// (built in buildTaskNodes); split off the leading number for the small
// circle badge, same content either way.
function renderFlowNode(node, globalIndex, isLast){
  const m = /^(\d+)\s+([\s\S]*)$/.exec(node.title || "");
  const num = m ? m[1] : String(globalIndex + 1);
  const titleText = m ? m[2] : (node.title || "");
  return `
    <div class="qc-step ${node.extraClass || ""}">
      <div class="qc-step-head">
        <span class="qc-step-num">${esc(num)}</span>
        <span class="qc-step-icon">${node.icon}</span>
        <h3 class="qc-step-title">${titleText}</h3>
      </div>
      <div class="qc-step-body">${node.body}</div>
    </div>
    ${isLast ? `` : `<div class="qc-step-connector">→</div>`}
  `;
}

// Split into two cards (docs/capstone-task-reference.png shows "AI Project
// Breakdown" and "Modules / Work Areas" as separate cards) -- same
// analysis.summary/rationale + architect.modules data as before, just two
// markup shells instead of one combined block.
function renderAiBreakdown(architectJsonRaw){
  const architect = objSafe(architectJsonRaw).architect || {};
  const analysis = (architect.analysis && typeof architect.analysis === "object") ? architect.analysis : {};
  const summary = (analysis.summary || "").toString().trim();
  const rationale = (analysis.rationale || "").toString().trim();
  if (!summary && !rationale) return "";
  const body = `
    ${summary ? `<p>${esc(summary)}</p>` : ``}
    ${rationale ? `<p><b>${esc(__t("phase3_ai_why", "Why it was split this way"))}:</b> ${esc(rationale)}</p>` : ``}
  `;
  return qcCard("🧠", "phase3_ai_breakdown", "AI Project Breakdown", body);
}

function renderModulesSection(architectJsonRaw){
  const architect = objSafe(architectJsonRaw).architect || {};
  const modules = Array.isArray(architect.modules) ? architect.modules : [];
  if (!modules.length) return "";
  const body = modules.map(m => `
    <div class="qc-card-sub">
      <span class="qc-card-sub-label">${esc(m.module_name || m.role_name || m.role_key || "—")}</span>
      <div>${pills(m.task_codes || [])}</div>
    </div>
  `).join("");
  return qcCard("🧩", "phase3_ai_modules", "Modules / Work Areas", body);
}

// M2 Tier 1: requirements section (spec §14 02_REQUIREMENTS.md), with
// reverse traceability (which of the student's OWN tasks implement each
// one) -- reuses data my_tasks.php already computed, nothing invented
// here. Renders nothing (returns "") for an old project with no
// requirements yet, rather than an empty/broken-looking section.
function renderRequirementsSection(requirements, group){
  if (!requirements.length) return "";
  const myTaskCodes = new Set(group.map(t => t.task_code));
  const rows = requirements.map(r => {
    const implemented = !!(r.task_codes && r.task_codes.length);
    const mine = implemented ? r.task_codes.filter(tc => myTaskCodes.has(tc)) : [];
    const statusPill = implemented
      ? `<span class="qc-status-pill done">${esc(__t("phase3_req_implemented", "Implemented"))}</span>`
      : `<span class="qc-status-pill pending">${esc(__t("phase3_req_not_yet_implemented_short", "Not yet implemented"))}</span>`;
    return `
      <div class="qc-req-row" title="${esc(r.description || "")}">
        <div class="qc-req-left">
          <span class="qc-req-key">${esc(r.key)}</span>
          <span class="qc-req-title">${esc(r.title || "")}${mine.length ? ` <span class="pill">${esc(__t("phase3_req_your_task", "your task"))}</span>` : ``}</span>
        </div>
        ${statusPill}
      </div>
    `;
  }).join("");
  return qcCard("📋", "phase3_requirements", "Requirements", rows);
}

// M2 Tier 1: project-level technology stack, rolled up from every task's
// own already-generated skills[] (not just the student's own tasks) --
// pure aggregation, no new data source.
function renderTechStackSection(techStack){
  if (!techStack.length) return "";
  return qcCard("&lt;/&gt;", "phase3_tech_stack", "Technology Stack", `<div>${pills(techStack)}</div>`);
}

// M2 Tier 1: "YOUR RESPONSIBILITIES" (spec §17) -- distinct, short summary
// of just this student's own tasks, still shown alongside the full project
// context above/below it. Built entirely from data already in `group`.
function renderResponsibilitiesSection(group){
  if (!group.length) return "";
  const items = group.map(t => `<li><b>${esc(t.task_code || "")}</b> — ${esc(t.description || "")}</li>`).join("");
  return qcCard("📌", "phase3_your_responsibilities", "Your Responsibilities", `<ul>${items}</ul>`);
}

// ===========================================================================
// M2 Tier 2 -- Student Project Package sections (spec §14). All read from
// the SAME architect_json blob Tier 1 already parses (first.architect_json)
// -- backend persists these as top-level keys alongside the existing
// "architect"/"requirements" keys. Every section returns "" when its data
// is empty/missing (old project, or the AI produced nothing for that
// section) so old projects render exactly as before -- never a broken or
// half-empty-looking block.
// ===========================================================================

function pkgFrom(architectJsonRaw){
  return objSafe(architectJsonRaw);
}

function renderBusinessContextSection(pkg){
  const bc = pkg.business_context;
  if (!bc) return "";
  const users = arrSafe(bc.target_users);
  const hasContent = bc.problem || bc.business_goal || bc.key_value || users.length;
  if (!hasContent) return "";
  const body = `
    ${bc.problem ? `<p><b>${esc(__t("phase3_problem", "Problem"))}:</b> ${esc(bc.problem)}</p>` : ``}
    ${bc.business_goal ? `<p><b>${esc(__t("phase3_business_goal", "Goal"))}:</b> ${esc(bc.business_goal)}</p>` : ``}
    ${bc.key_value ? `<p><b>${esc(__t("phase3_key_value", "Why It Matters"))}:</b> ${esc(bc.key_value)}</p>` : ``}
    ${users.length ? `<div class="qc-card-sub"><span class="qc-card-sub-label">${esc(__t("phase3_target_users", "Target Users"))}</span>${pills(users)}</div>` : ``}
  `;
  return qcCard("📄", "phase3_business_context", "Business Context", body);
}

function renderArchitectureSection(pkg){
  const arch = pkg.architecture;
  if (!arch) return "";
  const components = Array.isArray(arch.components) ? arch.components : [];
  const dataFlow = arrSafe(arch.data_flow);
  if (!arch.overview && !components.length && !dataFlow.length) return "";

  // Simple vertical box diagram (docs/capstone-task-reference.png) built
  // directly from architecture.components, in the order the AI returned
  // them -- never a separately-invented diagram, same discipline as
  // Project Map below.
  const diagramHtml = components.length ? `
    <div class="qc-diagram">
      ${components.map((c, i) => `
        ${i > 0 ? `<span class="qc-diagram-arrow">↓</span>` : ``}
        <div class="qc-diagram-box">${esc(c.name || "")}</div>
      `).join("")}
    </div>
  ` : ``;

  const body = `
    ${arch.overview ? `<p>${esc(arch.overview)}</p>` : ``}
    ${arch.architecture_style ? `<p><b>${esc(__t("phase3_architecture_style", "Style"))}:</b> ${esc(arch.architecture_style)}</p>` : ``}
    ${diagramHtml}
    ${dataFlow.length ? `<p><b>${esc(__t("phase3_data_flow", "Data Flow"))}:</b> ${dataFlow.map(esc).join(" → ")}</p>` : ``}
  `;
  return qcCard("🏗️", "phase3_architecture", "Architecture", body);
}

function renderTeamStructureSection(pkg){
  const ts = pkg.team_structure;
  let roles = ts && Array.isArray(ts.roles) ? ts.roles : null;

  // Fallback for projects persisted before team_structure existed (it's
  // computed only during a fresh /phase3/architect run -- an older project
  // simply never has it). The real ingredients it's built FROM are still
  // there: architect.roles_needed (role_key/role_name/responsibility, the
  // same fields Role Guide already reads) and architect.tasks[] (every
  // project task, not just this student's own, each with its own
  // role_key). Derive the identical {role_key, role_name, responsibility,
  // task_codes} shape from those real fields instead of showing nothing --
  // invents no role, no task, no responsibility text beyond what already
  // exists elsewhere in this same pkg.
  if (!roles) {
    const rolesNeeded = (pkg.architect && Array.isArray(pkg.architect.roles_needed)) ? pkg.architect.roles_needed : [];
    if (rolesNeeded.length) {
      const allTasks = Array.isArray(pkg.tasks) ? pkg.tasks : [];
      const taskCodesByRole = {};
      allTasks.forEach(t => {
        const rk = (t.role_key || "").toLowerCase();
        if (!rk || !t.task_code) return;
        (taskCodesByRole[rk] = taskCodesByRole[rk] || []).push(t.task_code);
      });
      roles = rolesNeeded.map(r => ({
        role_key: r.role_key,
        role_name: r.role_name,
        responsibility: r.responsibility || r.why || "",
        task_codes: taskCodesByRole[(r.role_key || "").toLowerCase()] || [],
      }));
    }
  }

  roles = roles || [];
  if (!roles.length) return "";
  const cards = roles.map(r => `
    <div class="qc-role-card">
      <h5>${esc(r.role_name || r.role_key || "")}</h5>
      ${r.responsibility ? `<p>${esc(r.responsibility)}</p>` : ``}
      <span class="qc-card-sub-label">${esc(__t("phase3_tasks", "Tasks"))}</span>
      ${arrSafe(r.task_codes).length ? pills(arrSafe(r.task_codes)) : `<span class="muted small">—</span>`}
    </div>
  `).join("");
  return `
    <div class="qc-card-sub-label" style="font-size:13px;margin-bottom:14px;">${esc(__t("phase3_team_structure", "Team Structure"))}</div>
    <div class="qc-role-grid">${cards}</div>
  `;
}

// Spec §10 ROLE DESCRIPTION / §14 MY_ROLE/ROLE_GUIDE.md -- the student's
// OWN role's guide only (not the whole team, unlike Team Structure above).
// Sourced from pkg.architect.roles_needed (same /phase3/roles-produced
// list architect.php persists), matched to this student by role_key with
// a role_name fallback for older/edge-case data. Renders "" (nothing
// extra) when the AI produced none of these fields, same backward-
// compatibility discipline as every other M2 Tier 2 section here.
function renderRoleGuideSection(first, pkg){
  const rolesNeeded = (pkg.architect && Array.isArray(pkg.architect.roles_needed)) ? pkg.architect.roles_needed : [];
  const myRoleKey = (first.role_key || "").toLowerCase();
  const myRole = rolesNeeded.find(r => (r.role_key || "").toLowerCase() === myRoleKey)
    || rolesNeeded.find(r => (r.role_name || "") === (first.role_name || ""));
  if (!myRole) return "";

  const mustUnderstand = arrSafe(myRole.must_understand);
  const notResponsibleFor = arrSafe(myRole.not_responsible_for);
  const workAffects = arrSafe(myRole.work_affects);
  const responsibility = (myRole.responsibility || "").toString().trim();

  if (!responsibility && !mustUnderstand.length && !notResponsibleFor.length && !workAffects.length) return "";

  const parts = [];
  if (responsibility) {
    parts.push(`
      <div class="qc-card-sub">
        <span class="qc-card-sub-label">🔑 ${esc(__t("phase3_role_responsibility", "Your Responsibility"))}</span>
        <p>${esc(responsibility)}</p>
      </div>
    `);
  }
  if (mustUnderstand.length) {
    parts.push(`
      <div class="qc-card-sub">
        <span class="qc-card-sub-label">📖 ${esc(__t("phase3_role_must_understand", "You Must Understand"))}</span>
        ${pills(mustUnderstand)}
      </div>
    `);
  }
  if (notResponsibleFor.length) {
    parts.push(`
      <div class="qc-card-sub">
        <span class="qc-card-sub-label">🚫 ${esc(__t("phase3_role_not_responsible_for", "You Are NOT Responsible For"))}</span>
        ${pills(notResponsibleFor)}
      </div>
    `);
  }
  if (workAffects.length) {
    parts.push(`
      <div class="qc-card-sub">
        <span class="qc-card-sub-label">🔗 ${esc(__t("phase3_role_work_affects", "Your Work Affects"))}</span>
        ${pills(workAffects)}
      </div>
    `);
  }

  return qcCard("🧭", "phase3_role_guide", "Role Guide", parts.join(""));
}

function renderDataModelSection(pkg){
  const dm = pkg.data_model;
  const entities = dm && Array.isArray(dm.entities) ? dm.entities : [];
  if (!entities.length) return "";
  const body = entities.map(e => `
    <div class="qc-card-sub">
      <span class="qc-card-sub-label">${esc(e.name || "")}</span>
      ${arrSafe(e.attributes).length ? `<p><b>${esc(__t("phase3_attributes", "Attributes"))}:</b> ${esc(arrSafe(e.attributes).join(", "))}</p>` : ``}
      ${arrSafe(e.relationships).length ? `<p><b>${esc(__t("phase3_relationships", "Relationships"))}:</b> ${esc(arrSafe(e.relationships).join(", "))}</p>` : ``}
    </div>
  `).join("");
  return qcCard("🗄️", "phase3_data_model", "Data Model", body);
}

function renderApiSpecSection(pkg){
  const api = pkg.api_spec;
  const endpoints = api && Array.isArray(api.endpoints) ? api.endpoints : [];
  if (!endpoints.length) return "";
  const shown = endpoints.slice(0, 3);
  const body = `
    ${shown.map(e => `<p><b>${esc(e.method || "GET")} ${esc(e.path || "")}</b><br>${esc(e.purpose || "")}</p>`).join("")}
    ${endpoints.length > 3 ? `<span class="qc-link-btn">${esc(__t("phase3_view_all_endpoints", "View All Endpoints"))} →</span>` : ``}
  `;
  return qcCard("🔌", "phase3_api_spec", "API Specification", body);
}

function renderUiFlowsSection(pkg){
  const uf = pkg.ui_flows;
  const flows = uf && Array.isArray(uf.flows) ? uf.flows : [];
  if (!flows.length) return "";
  const body = `
    ${flows.map(f => `<p>${esc(f.name || "")}${f.actor ? ` (${esc(f.actor)})` : ``}</p>`).join("")}
    <span class="qc-link-btn">${esc(__t("phase3_view_full_flow", "View Full Flow"))} →</span>
  `;
  return qcCard("🖥️", "phase3_ui_flows", "UI Flows", body);
}

function renderTestingStrategySection(pkg){
  const t = pkg.testing_strategy;
  if (!t) return "";
  const levels = Array.isArray(t.levels) ? t.levels : [];
  const cases = arrSafe(t.key_test_cases);
  if (!t.overview && !levels.length && !cases.length) return "";
  const levelsHtml = levels.map(l => `<li><b>${esc(l.type || "")}</b>: ${esc(l.purpose || "")}</li>`).join("");
  const body = `
    ${t.overview ? `<p>${esc(t.overview)}</p>` : ``}
    ${levelsHtml ? `<ul>${levelsHtml}</ul>` : ``}
    ${cases.length ? `<p><b>${esc(__t("phase3_key_test_cases", "Key Test Cases"))}:</b> ${esc(cases.join("; "))}</p>` : ``}
  `;
  return qcCard("✅", "phase3_testing_strategy", "Testing Strategy", body);
}

function renderSecurityRequirementsSection(pkg){
  const sr = pkg.security_requirements;
  const reqs = sr && Array.isArray(sr.requirements) ? sr.requirements : [];
  if (!reqs.length) return "";
  const rows = reqs.map(r => `<li><b>[${esc(r.key || "")}]</b> ${esc(r.title || "")} — ${esc(r.description || "")}</li>`).join("");
  return qcCard("🔒", "phase3_security_requirements", "Security Requirements", `<ul>${rows}</ul>`);
}

// Project Map: directly reflects architecture.components/connects_to,
// never a separately-invented diagram.
function renderProjectMapSection(pkg){
  const pm = pkg.project_map;
  const nodes = pm && Array.isArray(pm.nodes) ? pm.nodes : [];
  const edges = pm && Array.isArray(pm.edges) ? pm.edges : [];
  if (!nodes.length) return "";
  const edgeLines = edges.length
    ? edges.map(e => `<li>${esc(e.source || "")} → ${esc(e.target || "")}</li>`).join("")
    : `<li class="muted small">${esc(__t("phase3_no_connections", "No connections between components yet."))}</li>`;
  const body = `
    <div class="qc-card-sub">
      <span class="qc-card-sub-label">${esc(__t("phase3_components", "Components"))}</span>
      ${pills(nodes.map(n => n.label || n.id))}
    </div>
    <ul>${edgeLines}</ul>
  `;
  return qcCard("🗺️", "phase3_project_map", "Project Map", body);
}

// Wraps an ordered list of already-rendered CARD html strings under one
// numbered hierarchy heading (Project/System/Team/My Role), laid out as a
// responsive grid (docs/capstone-task-reference.png) -- pure presentation
// grouping, invents nothing. Returns "" when every member section is
// itself empty, so an old/thin project never shows an empty group heading
// with nothing under it.
function renderPackageGroup(num, labelKey, labelFallback, parts, fullWidthParts){
  const cards = parts.filter(Boolean);
  const fullWidth = (fullWidthParts || []).filter(Boolean);
  if (!cards.length && !fullWidth.length) return "";
  return `
    <div class="package-group">
      <div class="package-group-rail"><span class="package-group-num">${esc(num)}</span></div>
      <div class="package-group-content">
        <div class="package-group-label">${esc(__t(labelKey, labelFallback))}</div>
        ${cards.length ? `<div class="qc-grid">${cards.join("")}</div>` : ``}
        ${fullWidth.length ? `<div class="qc-grid qc-grid-full">${fullWidth.join("")}</div>` : ``}
      </div>
    </div>
  `;
}

// Wraps one section's content into the reference design's white card
// (icon + title header, body below). `bodyHtml` is whatever a
// render*Section() function already builds -- never re-derives data,
// only changes the markup shell around it.
function qcCard(icon, titleKey, titleFallback, bodyHtml){
  return `
    <div class="qc-card">
      <div class="qc-card-head">
        <span class="qc-card-icon">${icon}</span>
        <h4 class="qc-card-title">${esc(__t(titleKey, titleFallback))}</h4>
      </div>
      <div class="qc-card-body">${bodyHtml}</div>
    </div>
  `;
}

// Project Details card body (reference: WhatsApp Image 2026-08-31 at
// 9.10.40 PM.jpeg) -- splits the SAME real capstone_description string
// already rendered elsewhere into an overview paragraph plus labeled
// Technology/Authentication/Submission rows, purely by locating those
// literal "Label:" markers the AI already writes into that one string.
// Never invents, reorders, or drops any of the real text -- every
// character of the original description still appears somewhere in the
// output. Projects whose description doesn't contain any of these
// markers (older data, or a differently-worded AI response) fall back to
// rendering the whole string as a single overview paragraph, exactly as
// before this change.
const PROJECT_DETAIL_FIELDS = [
  { key: "Technology", icon: "&lt;/&gt;", iconClass: "amber" },
  { key: "Authentication", icon: "🛡️", iconClass: "blue" },
  { key: "Submission", icon: "📄", iconClass: "blue" },
];

function splitProjectDescription(description){
  description = (description || "").toString();
  const matches = [];
  PROJECT_DETAIL_FIELDS.forEach(f => {
    const idx = description.indexOf(f.key + ":");
    if (idx !== -1) matches.push({ ...f, idx });
  });
  matches.sort((a, b) => a.idx - b.idx);

  if (!matches.length) {
    return { overview: description.trim(), fields: [] };
  }

  const overview = description.slice(0, matches[0].idx).trim();
  const fields = matches.map((m, i) => {
    const start = m.idx + m.key.length + 1;
    const end = (i + 1 < matches.length) ? matches[i + 1].idx : description.length;
    return { icon: m.icon, iconClass: m.iconClass, label: m.key + ":", text: description.slice(start, end).trim() };
  });
  return { overview, fields };
}

function renderProjectDetailBody(description){
  const { overview, fields } = splitProjectDescription(description);

  // No recognized markers at all -- keep the exact previous rendering
  // (one plain paragraph, no rail) so older/differently-worded project
  // descriptions are completely unaffected.
  if (!fields.length) {
    return overview ? `<p class="project-desc">${esc(overview)}</p>` : ``;
  }

  const overviewHtml = overview
    ? `<p class="project-detail-row project-detail-overview">${esc(overview)}</p>`
    : ``;
  const fieldsHtml = fields.map((f, i) => `
    <div class="project-detail-field${i === 0 ? " first-field" : ""}">
      <span class="project-detail-field-icon ${esc(f.iconClass || "")}">${f.icon}</span>
      <span class="project-detail-field-label">${esc(f.label)}</span>
      <span class="project-detail-field-value">${esc(f.text)}</span>
    </div>
  `).join("");

  return `<div class="project-detail-rail">${overviewHtml}${fieldsHtml}</div>`;
}

// "00 Overview" -- composed entirely from data that already exists
// elsewhere (title/description/AI analysis/business_context/team/tech
// stack), not a new AI field -- avoids asking the model for content that's
// already fully derivable.
function renderOverviewSection(first, pkg, requirements, techStack){
  const analysis = objSafe(first.architect_json).architect?.analysis || {};
  const bc = pkg.business_context || {};
  const roles = (pkg.team_structure && Array.isArray(pkg.team_structure.roles)) ? pkg.team_structure.roles : [];
  const parts = [];
  if (analysis.summary) parts.push(`<p>${esc(analysis.summary)}</p>`);
  if (roles.length) parts.push(`<div class="qc-card-sub"><span class="qc-card-sub-label">${esc(__t("phase3_team_structure", "Team"))}</span>${pills(roles.map(r => r.role_name || r.role_key))}</div>`);
  // Business Context (Problem) and Technology Stack are NOT repeated here
  // -- both already have their own full cards in the same "Project" group;
  // showing the identical content twice back-to-back was pure duplication.
  if (!parts.length) return "";
  return qcCard("💬", "phase3_overview", "Overview", parts.join(""));
}

function renderProjectGroup(group, requirements, techStack){
  requirements = requirements || [];
  techStack = techStack || [];
  group = group.slice().sort((a, b) => (a.task_order || 0) - (b.task_order || 0));
  const first = group[0];
  const roleNames = [...new Set(group.map(t => t.role_name).filter(Boolean))].join(", ");
  const aiBreakdown = renderAiBreakdown(first.architect_json);
  const modulesHtml = renderModulesSection(first.architect_json);
  const requirementsHtml = renderRequirementsSection(requirements, group);
  const techStackHtml = renderTechStackSection(techStack);
  const responsibilitiesHtml = renderResponsibilitiesSection(group);

  // M2 Tier 2 -- all read from the same architect_json blob; each returns
  // "" when its section has no data (old project or AI produced nothing),
  // so nothing extra renders for a pre-Tier-2 project.
  const pkg = pkgFrom(first.architect_json);
  const overviewHtml = renderOverviewSection(first, pkg, requirements, techStack);
  const businessContextHtml = renderBusinessContextSection(pkg);
  const architectureHtml = renderArchitectureSection(pkg);
  const teamStructureHtml = renderTeamStructureSection(pkg);
  const roleGuideHtml = renderRoleGuideSection(first, pkg);
  const dataModelHtml = renderDataModelSection(pkg);
  const apiSpecHtml = renderApiSpecSection(pkg);
  const uiFlowsHtml = renderUiFlowsSection(pkg);
  const testingStrategyHtml = renderTestingStrategySection(pkg);
  const securityRequirementsHtml = renderSecurityRequirementsSection(pkg);
  const projectMapHtml = renderProjectMapSection(pkg);

  // Flatten every task's node sequence into ONE continuous journey, so the
  // left/right zigzag and connectors flow smoothly even across task
  // boundaries (the common case is exactly one task per project, matching
  // the reference's single 4-card journey 1:1).
  const allNodes = [];
  group.forEach((t, i) => { allNodes.push(...buildTaskNodes(t, i, requirements)); });
  const flowHtml = allNodes
    .map((node, gi) => renderFlowNode(node, gi, gi === allNodes.length - 1))
    .join("");

  // Title/description/company+status card first (docs/capstone-task-
  // reference.png), then the numbered Project/System/Team/My Role
  // sections below it -- same data as before, split across a card + plain
  // sections instead of one continuous block.
  const headerHtml = `
    <div class="project-group">
      <div class="qc-hero-card">
        <div class="qc-hero-decor" aria-hidden="true">
          <span class="qc-hero-dotgrid"></span>
          <span class="qc-hero-glow"></span>
          <span class="qc-hero-sparkle qc-hero-sparkle-1">✦</span>
          <span class="qc-hero-sparkle qc-hero-sparkle-2">✦</span>
          <img class="qc-hero-illustration" src="uploads/phase3_details_calendar.png" alt="">
        </div>
        <div class="qc-hero-content">
          <div class="project-badge"><span class="project-badge-icon">📁</span>${esc(__t("phase3_project_details", "Project Details"))}</div>
          <h2 class="project-title">${esc(first.capstone_title || "—")} <span class="role-tag">— ${esc(roleNames || "—")}</span></h2>
          ${renderProjectDetailBody(first.capstone_description || "")}
          <div class="project-meta" style="margin-bottom:0">
            <span class="meta-pill"><span class="meta-pill-icon">🏢</span>${esc(__t("company", "Company"))}: ${esc(first.company_name || "—")}</span>
            <span class="meta-pill status"><span class="meta-pill-dot"></span>${esc(first.project_status || "—")}</span>
          </div>
        </div>
      </div>

      ${renderPackageGroup(1, "phase3_group_project", "The Project", [overviewHtml, businessContextHtml, requirementsHtml], [techStackHtml])}
      ${renderPackageGroup(2, "phase3_group_system", "The System", [aiBreakdown, modulesHtml, architectureHtml, dataModelHtml, apiSpecHtml, uiFlowsHtml, projectMapHtml, testingStrategyHtml, securityRequirementsHtml])}
      ${renderPackageGroup(3, "phase3_group_team", "The Team", [], [teamStructureHtml])}
      ${renderPackageGroup(4, "phase3_group_my_role", "My Role", [roleGuideHtml, responsibilitiesHtml])}
    </div>
  `;

  const flowHtmlWrapped = `
    <div class="package-group-label"><span class="package-group-num">5</span> ${esc(__t("phase3_group_my_tasks", "My Tasks — Execution & Submission"))}</div>
    <div class="qc-steps">${flowHtml}</div>
  `;

  return { headerHtml, flowHtml: flowHtmlWrapped };
}

async function _loadTasksImpl(){
  const box = document.getElementById("tasksBox");
  const headerBox = document.getElementById("projectHeaderBox");
  box.classList.add("loading-center");
  box.textContent = __t("loading", "Loading...");
  headerBox.innerHTML = "";

  const r = await apiGet("phase3/my_tasks.php");

  if (!r.ok) {
    box.textContent = __t("failed_label", "Failed") + ": " + (r.json.error || r.status);
    return;
  }

  const tasks = r.json.tasks || [];
  const requirementsByProject = r.json.requirements_by_project || {};
  const techStackByProject = r.json.tech_stack_by_project || {};
  if (!tasks.length) {
    box.classList.remove("loading-center");
    box.classList.add("empty-center");
    box.textContent = __t("phase3_no_assigned_tasks", "No assigned tasks yet.");
    return;
  }

  box.classList.remove("loading-center", "empty-center");

  const groups = new Map();
  tasks.forEach(t => {
    const pid = t.project_id || 0;
    if (!groups.has(pid)) groups.set(pid, []);
    groups.get(pid).push(t);
  });

  // my_tasks.php legitimately returns every project a student has ever been
  // assigned Phase 3 tasks in (PUBLISHED/REVIEWING/FINAL) -- including older
  // projects already fully reviewed -- not just the one they're currently
  // working on. Phase 3 is designed to show a single current project at a
  // time, so pick the group holding the most recently created assignment
  // (highest assignment_id) rather than rendering every group back to back.
  let currentGroup = null;
  let latestAssignmentId = -Infinity;
  groups.forEach(group => {
    const groupMaxAssignmentId = Math.max(...group.map(t => t.assignment_id || 0));
    if (groupMaxAssignmentId > latestAssignmentId) {
      latestAssignmentId = groupMaxAssignmentId;
      currentGroup = group;
    }
  });

  if (currentGroup) {
    const pid = currentGroup[0].project_id || 0;
    const requirements = requirementsByProject[pid] || [];
    const techStack = techStackByProject[pid] || [];
    const { headerHtml, flowHtml } = renderProjectGroup(currentGroup, requirements, techStack);
    headerBox.innerHTML = headerHtml;
    box.innerHTML = flowHtml;
  } else {
    box.innerHTML = "";
  }
}

// Multiple triggers (i18n's setLanguage(), the languageChanged event it then
// dispatches, DOMContentLoaded, submitTask()) can call loadTasks() back-to-back.
// Since each run ends in a full box.innerHTML replace, overlapping calls can't
// stack duplicate markup -- but they do race independent fetches against each
// other, letting a stale response overwrite a fresher one. Collapse concurrent
// calls onto a single in-flight fetch/render instead.
let __tasksLoadPromise = null;

function loadTasks(){
  if (!__tasksLoadPromise) {
    __tasksLoadPromise = _loadTasksImpl().finally(() => {
      __tasksLoadPromise = null;
    });
  }
  return __tasksLoadPromise;
}

async function submitTask(taskId){
  const msg = document.getElementById("msg_" + taskId);
  const aiBox = document.getElementById("ai_" + taskId);

  msg.textContent = __t("submitting", "Submitting...");
  aiBox.innerHTML = "";

  const repoEl = document.getElementById("repo_" + taskId);
  const zipEl  = document.getElementById("zip_" + taskId);
  const notesEl = document.getElementById("notes_" + taskId);

  const repo = repoEl ? repoEl.value.trim() : "";
  const file = zipEl && zipEl.files ? zipEl.files[0] : null;
  const notes = notesEl ? notesEl.value.trim() : "";

  const fd = new FormData();
  fd.append("task_id", String(taskId));
  fd.append("repo_url", repo);
  fd.append("notes", notes);
  if (file) fd.append("zip", file);

  const r = await apiPostForm("phase3/task_submit.php", fd);
  if (!r.ok) {
    msg.textContent = __t("failed_label", "Failed") + ": " + (r.json.error || r.status);
    return;
  }

  const g = r.json.grade?.grade || {};
  const score = (g.score ?? r.json.score ?? 0);
  const decision = (g.decision ?? r.json.decision ?? "PENDING");

  msg.textContent = `${__t("done", "Done")} ✔ score=${score} decision=${decision}`;

  const feedback = g.feedback || r.json.grade?.feedback || "";
  const fixes = g.fixes || r.json.grade?.fixes || [];

  if (feedback || (Array.isArray(fixes) && fixes.length)) {
    aiBox.innerHTML = `
      <div style="padding:12px;border:1px dashed rgba(0,0,0,.2);border-radius:12px">
        ${feedback ? `<div class="small"><b>${esc(__t("ai_feedback", "AI Feedback"))}:</b> ${esc(feedback)}</div>` : ``}
        ${Array.isArray(fixes) && fixes.length
          ? `<div class="small" style="margin-top:8px"><b>${esc(__t("suggested_fixes", "Suggested Fixes"))}:</b><ul>${fixes.map(x => `<li>${esc(x)}</li>`).join("")}</ul></div>`
          : ``
        }
      </div>
    `;
  }

  await loadTasks();
}

// Phase 3.9 -- companion to submitTask() above for the "Submit via GitHub"
// button rendered only when t.github_pr exists (buildTaskNodes()). Same
// msg_${taskId} status line convention; does not touch the existing
// repo_/zip_/notes_ fields or submitTask() itself.
async function submitTaskViaGithub(taskId){
  const msg = document.getElementById("githubMsg_" + taskId) || document.getElementById("msg_" + taskId);
  if (msg) msg.textContent = __t("submitting", "Submitting...");

  const fd = new FormData();
  fd.append("task_id", String(taskId));

  const r = await apiPostForm("phase3/github_submit.php", fd);
  if (!r.ok || !r.json.ok) {
    if (msg) msg.textContent = __t("failed_label", "Failed") + ": " + (r.json.message || r.json.error || r.status);
    return;
  }

  if (msg) msg.textContent = `${__t("done", "Done")} ✔`;
  await loadTasks();
}

document.addEventListener("languageChanged", async () => {
  await loadTasks();
});

/*
|--------------------------------------------------------------------------
| Phase 3.9 -- GitHub Workspace section. Pure addition: its own container
| (#githubWorkspaceBox), its own load function, called once on
| DOMContentLoaded alongside the existing loadTasks() -- does not touch
| tasksBox/projectHeaderBox or any existing function above.
|--------------------------------------------------------------------------
*/
async function loadGithubWorkspace(){
  const box = document.getElementById("githubWorkspaceBox");
  if (!box) return;

  const r = await apiGet("phase3/github_workspace_get.php");
  if (!r.ok) {
    box.innerHTML = "";
    return;
  }
  const d = r.json;

  if (!d.has_assignment) {
    box.innerHTML = "";
    return;
  }

  if (!d.github_account) {
    box.innerHTML = `
      <div class="qc-card" id="github-workspace">
        <h3 class="qc-card-title">🐙 ${esc(__t("phase3_github_workspace", "GitHub Workspace"))}</h3>
        <p class="phase-body">${esc(__t("phase3_github_connect_prompt", "Connect your GitHub account to get a private repository, a branch for your task, and push access."))}</p>
        <a class="btn primary" href="${API_BASE}/phase3/github_oauth_start.php">${esc(__t("phase3_github_connect_btn", "Connect GitHub"))}</a>
      </div>
    `;
    return;
  }

  if (!d.repo) {
    box.innerHTML = `
      <div class="qc-card" id="github-workspace">
        <h3 class="qc-card-title">🐙 ${esc(__t("phase3_github_workspace", "GitHub Workspace"))}</h3>
        <p class="phase-body">${esc(__t("phase3_github_connected_as", "Connected as"))} <b>${esc(d.github_account.login)}</b></p>
        <button class="btn primary" type="button" id="githubSetupBtn">${esc(__t("phase3_github_setup_btn", "Set Up My GitHub Workspace"))}</button>
        <span class="muted" id="githubSetupMsg"></span>
      </div>
    `;
    document.getElementById("githubSetupBtn")?.addEventListener("click", async (e) => {
      const btn = e.currentTarget;
      const msg = document.getElementById("githubSetupMsg");
      btn.disabled = true;
      msg.textContent = __t("submitting", "Submitting...");
      const res = await apiPostForm("phase3/github_workspace_setup.php", new FormData());
      if (!res.ok || !res.json.ok) {
        msg.textContent = __t("failed_label", "Failed") + ": " + (res.json.error || res.status);
        btn.disabled = false;
        return;
      }
      await loadGithubWorkspace();
      await loadTasks();
    });
    return;
  }

  // PR creation is deferred until the student has actually pushed commits
  // (github_submit.php creates it lazily) -- d.pr may legitimately be null
  // here even with a ready repo/branch, so it's rendered as its own
  // conditional line rather than gating the whole card on its presence.
  const prLine = d.pr
    ? `<p class="phase-body small"><b>${esc(__t("phase3_github_pr_status", "Pull request"))}:</b> <a href="${esc(d.pr.pr_html_url)}" target="_blank" rel="noopener">#${esc(d.pr.pr_number)}</a> (${esc(d.pr.status)})</p>`
    : `<p class="phase-body small muted">${esc(__t("phase3_github_no_pr_yet", "No pull request yet — push a commit to your branch, then use \"Submit via GitHub\" on your task below."))}</p>`;

  box.innerHTML = `
    <div class="qc-card" id="github-workspace">
      <h3 class="qc-card-title">🐙 ${esc(__t("phase3_github_workspace", "GitHub Workspace"))}</h3>
      <div class="qc-card-sub">
        <p class="phase-body small"><b>${esc(__t("phase3_github_account", "GitHub account"))}:</b> ${esc(d.github_account.login)}</p>
        <p class="phase-body small"><b>${esc(__t("phase3_github_repo", "Repository"))}:</b> <a href="${esc(d.repo.html_url)}" target="_blank" rel="noopener">${esc(d.repo.full_name)}</a></p>
        <p class="phase-body small"><b>${esc(__t("team", "Team"))}:</b> ${esc(d.team.team_name || "—")}</p>
        <p class="phase-body small"><b>${esc(__t("phase3_task_role", "Role"))}:</b> ${esc(d.task.role_name || "—")}</p>
        <p class="phase-body small"><b>${esc(__t("task_id", "Task"))}:</b> ${esc(d.task.task_code || "—")}</p>
        <p class="phase-body small"><b>${esc(__t("phase3_github_branch", "Branch"))}:</b> ${esc(d.branch_name)}</p>
        ${prLine}
      </div>
    </div>
  `;
}

document.addEventListener("DOMContentLoaded", async () => {
  await loadTasks();
  await loadGithubWorkspace();
});
</script>
<script>
document.getElementById("logoutBtn")?.addEventListener("click", async function(e){
  e.preventDefault();

  try {
    await fetch("/utbn-backend/api/logout.php", {
      method: "POST",
      credentials: "include",
      headers: {
        "X-CSRF-Token": localStorage.getItem("csrf_token") || ""
      }
    });
  } catch (err) {}

  localStorage.removeItem("csrf_token");
  window.location.href = "login.html";
});
</script>

<script>
/* Restored Chat button -- deep-link it to this student's REAL, existing
   Phase 3 project/team chat thread. api/chat/team_thread.php is a read-only
   resolver that reuses the exact phase3_team_members membership the chat
   APIs already gate on; it creates nothing. Falls back to the plain chat
   page link if the student isn't in a team chat yet. No hardcoded ids. */
(async function upgradeCapstoneChatLink(){
  const link = document.getElementById("capstoneChatLink");
  if (!link) return;
  try {
    const r = await fetch("../utbn-backend/api/chat/team_thread.php", { credentials: "include" });
    const j = await r.json();
    if (j && j.ok && Number(j.thread_id) > 0) {
      const u = new URL("student_chat.php", window.location.href);
      u.searchParams.set("thread", String(j.thread_id));
      if (j.team_label) u.searchParams.set("tname", j.team_label);
      link.setAttribute("href", u.pathname.split("/").pop() + u.search);
    }
  } catch (e) { /* keep the plain student_chat.php link */ }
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
</body>
</html>