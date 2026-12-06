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
  <title data-i18n="student_career_fit_title_tag">Career Fit | QOYN</title>
  <script src="assets/js/i18n.js"></script>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

  <style>
    /*
      Visual redesign only — matches refrences/career_fit_reference.png.
      No business logic lives in this file's markup/CSS; every number,
      list, and ordering below still comes straight from the existing
      student_company_fit_get.php response, unchanged.
    */
    :root{
      --navy:#0A2E5D; --navyHover:#144270; --navySoft:#1A4B86;
      --bg:#F5F6FC; --card:#ffffff; --text:#0f172a; --textSoft:#334155; --muted:#64748b;
      --stroke:rgba(10,46,93,.10); --stroke2:rgba(10,46,93,.08);
      --shadow:0 18px 45px rgba(15,23,42,.08); --shadow-soft:0 10px 24px rgba(15,23,42,.06);
      --radius:16px; --radius-lg:20px; --container:1360px;
      --green:#1f9d55; --green-bg:#e3f8ea;
      --amber:#c9740c; --amber-bg:#fdf0dc;
      --grey:#7c869c; --grey-bg:#eef0f5;
      --lav-bg:#eceffb; --lav-bg-soft:#f2f3fc;
    }
    *{box-sizing:border-box}
    body{
      margin:0; font-family:"Poppins", system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
      color:var(--text); background:var(--bg);
    }
    h1,h2,h3{ font-family:"Montserrat", sans-serif; font-weight:800; color:var(--navy); }

    .qoyn-layout{ min-height:100vh; width:100%; background:var(--bg); }
    .qoyn-main{ background:transparent; }
    .container{ max-width:var(--container); margin:0 auto; padding:26px 30px 70px; }

    /* .qoyn-sidebar / .sidebar-* structural + visual rules now come from
       assets/css/sidebar-nav.css (shared with index.php and
       student_ai_results.php) so all three pages stay visually identical. */
    .sidebar-learn-card{
      margin-top:auto; background:var(--lav-bg-soft); border-radius:var(--radius);
      padding:16px 16px 18px; font-size:12px; position:relative; overflow:hidden;
    }
    .sidebar-learn-icon{ font-size:19px; margin-bottom:8px; }
    .sidebar-learn-card b{ display:block; color:var(--navy); font-size:13.5px; margin-bottom:6px; line-height:1.3; }
    .sidebar-learn-card p{ color:var(--muted); margin:0; line-height:1.5; }
    .sidebar-learn-deco{ position:absolute; right:8px; bottom:6px; opacity:.55; }

    @media(max-width:980px){
      .sidebar-learn-card{ display:none; }
    }

    /* ===== Page header ===== */
    .results-hero{ display:flex; justify-content:space-between; align-items:flex-start; gap:16px; flex-wrap:wrap; margin-bottom:18px; }
    .results-hero h1{ margin:0 0 4px; font-size:26px; }
    .results-hero p{ margin:0; color:var(--muted); max-width:640px; font-size:13.5px; }
    .edit-profile-btn{
      display:inline-flex; align-items:center; gap:6px; background:#fff; color:var(--navy);
      border:1px solid var(--stroke); border-radius:999px; padding:11px 20px; font-weight:700;
      font-size:13px; text-decoration:none; box-shadow:var(--shadow-soft); white-space:nowrap; flex-shrink:0;
      transition:transform .15s ease, box-shadow .15s ease;
    }
    .edit-profile-btn:hover{ transform:translateY(-2px); box-shadow:var(--shadow); }

    .rcard{
      background:var(--card); border:1px solid var(--stroke); border-radius:var(--radius-lg);
      box-shadow:var(--shadow-soft); padding:20px 22px;
    }

    .empty-state{ text-align:center; padding:70px 20px; }
    .empty-state a{ display:inline-block; margin-top:14px; background:var(--navy); color:#fff; text-decoration:none; padding:12px 24px; border-radius:14px; font-weight:700; }
    .muted{ color:var(--muted); font-size:13px; }

    /* ===== Career path banner ===== */
    .path-banner{
      background:linear-gradient(135deg, var(--lav-bg) 0%, #e4e7fa 100%);
      border-radius:var(--radius-lg); padding:22px 26px; margin-bottom:20px;
      display:flex; align-items:center; gap:18px; position:relative; overflow:hidden; border:1px solid rgba(10,46,93,.06);
    }
    .path-banner-badge{
      width:56px; height:56px; border-radius:50%; background:#fff; flex-shrink:0;
      display:flex; align-items:center; justify-content:center; box-shadow:var(--shadow-soft);
    }
    .path-banner-badge svg{ width:28px; height:28px; stroke:var(--navySoft); }
    .path-banner-text{ position:relative; z-index:1; }
    .path-banner-eyebrow{ font-size:12px; font-weight:700; color:#5c6690; text-transform:none; margin-bottom:3px; }
    .path-banner-title{ font-size:21px; font-weight:800; color:var(--navy); margin:0 0 4px; }
    .path-banner-sub{ font-size:13px; color:#5c6690; margin:0; }
    .path-banner-deco{ margin-left:auto; flex-shrink:0; opacity:.9; }
    @media(max-width:700px){ .path-banner-deco{ display:none; } }

    /* ===== Company fit cards ===== */
    .fit-list{ display:flex; flex-direction:column; gap:16px; }
    .fit-card{
      display:flex; align-items:center; gap:22px; flex-wrap:wrap; padding:20px 24px;
    }

    /* left: identity */
    .fit-identity{ display:flex; align-items:flex-start; gap:14px; flex:1 1 260px; min-width:220px; }
    .fit-logo{
      width:56px; height:56px; border-radius:50%; flex-shrink:0; overflow:hidden;
      display:flex; align-items:center; justify-content:center; background:var(--grey-bg);
      box-shadow:0 0 0 1px var(--stroke2);
    }
    .fit-logo img{ width:100%; height:100%; object-fit:cover; display:block; }
    .fit-logo-fallback{ width:100%; height:100%; display:flex; align-items:center; justify-content:center; color:#fff; font-weight:800; font-size:18px; font-family:"Montserrat",sans-serif; }
    .fit-identity-text{ min-width:0; }
    .best-match-pill{
      display:inline-block; background:var(--green-bg); color:var(--green); font-size:10.5px; font-weight:800;
      text-transform:uppercase; letter-spacing:.04em; padding:3px 10px; border-radius:999px; margin-bottom:6px;
    }
    .fit-title{ font-size:17px; margin:0; color:var(--navy); font-weight:800; line-height:1.25; }
    .fit-company{ color:var(--muted); font-weight:700; font-size:11px; text-transform:uppercase; letter-spacing:.03em; margin:4px 0 0; line-height:1.4; }
    .fit-location{ font-size:12.5px; color:var(--muted); margin-top:6px; display:flex; align-items:center; gap:5px; }
    .status-badge{ display:inline-block; padding:4px 12px; border-radius:999px; font-size:10.5px; font-weight:800; text-transform:uppercase; letter-spacing:.03em; margin-top:8px; }
    .status-strong{ background:var(--green-bg); color:var(--green); }
    .status-moderate{ background:var(--amber-bg); color:var(--amber); }
    .status-weak{ background:var(--grey-bg); color:var(--grey); }

    /* center: fit ring */
    .fit-ring-wrap{ flex:0 0 auto; display:flex; flex-direction:column; align-items:center; justify-content:center; width:118px; }
    .fit-ring{
      width:104px; height:104px; border-radius:50%; display:flex; align-items:center; justify-content:center;
      background:conic-gradient(var(--ring-color, var(--grey)) calc(var(--pct,0)*3.6deg), #eef0f6 0deg);
    }
    .fit-ring-inner{
      width:82px; height:82px; border-radius:50%; background:#fff; display:flex; flex-direction:column;
      align-items:center; justify-content:center; box-shadow:inset 0 0 0 1px var(--stroke2);
    }
    .fit-ring-pct{ font-size:18px; font-weight:800; color:var(--navy); font-family:"Montserrat",sans-serif; line-height:1.1; }
    .fit-ring-label{ font-size:8.5px; color:var(--muted); font-weight:700; text-transform:uppercase; letter-spacing:.05em; margin-top:2px; }

    /* skills */
    .fit-skills{ flex:2 1 320px; min-width:240px; }
    .skills-block{ margin-top:0; }
    .skills-block + .skills-block{ margin-top:12px; }
    .skills-block-label{ font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:.03em; margin-bottom:8px; }
    .skills-block-label.matching{ color:var(--green); }
    .skills-block-label.missing{ color:var(--amber); }
    .skill-chips{ display:flex; flex-wrap:wrap; gap:7px; }
    .skill-chip{ display:inline-block; padding:5px 12px; border-radius:999px; font-size:12px; font-weight:600; }
    .skill-chip.matched{ background:var(--green-bg); color:var(--green); }
    .skill-chip.missing{ background:var(--amber-bg); color:var(--amber); }
    .no-data-note{
      display:flex; align-items:flex-start; gap:8px; font-size:12.5px; color:var(--muted);
      background:var(--grey-bg); border-radius:12px; padding:12px 14px; line-height:1.5;
    }
    .no-data-note svg{ flex-shrink:0; margin-top:1px; stroke:var(--muted); width:15px; height:15px; }

    /* actions */
    .fit-actions{ display:flex; flex-direction:column; gap:8px; flex:0 0 auto; width:168px; }
    .fit-action-btn{
      display:flex; align-items:center; justify-content:center; gap:7px; text-decoration:none;
      border-radius:10px; padding:10px 14px; font-weight:700; font-size:13px; cursor:pointer; border:0;
      transition:transform .15s ease, box-shadow .15s ease;
    }
    .fit-action-btn svg{ width:15px; height:15px; flex-shrink:0; }
    .fit-action-btn.primary{ background:var(--navy); color:#fff; }
    .fit-action-btn.primary:hover{ background:var(--navyHover); transform:translateY(-1px); }
    .fit-action-btn.ghost{ background:#fff; color:var(--navy); border:1px solid var(--stroke); }
    .fit-action-btn.ghost:hover{ box-shadow:var(--shadow-soft); transform:translateY(-1px); }

    @media(max-width:1180px){
      .fit-actions{ width:100%; flex-direction:row; }
      .fit-action-btn{ flex:1 1 0; }
    }
    @media(max-width:760px){
      .fit-card{ flex-direction:column; align-items:stretch; }
      .fit-identity{ flex:1 1 auto; }
      .fit-ring-wrap{ width:100%; flex-direction:row; gap:14px; justify-content:flex-start; }
      .fit-skills{ flex:1 1 auto; }
      .fit-actions{ flex-direction:column; }
    }

    /* ===== How it works ===== */
    .how-it-works{
      background:var(--lav-bg-soft); border-radius:var(--radius-lg); padding:20px 24px; margin-top:22px;
      display:flex; align-items:flex-start; gap:14px;
    }
    .how-it-works-icon{
      width:38px; height:38px; border-radius:50%; background:#fff; flex-shrink:0;
      display:flex; align-items:center; justify-content:center; box-shadow:var(--shadow-soft);
    }
    .how-it-works-icon svg{ width:19px; height:19px; stroke:var(--navySoft); }
    .how-it-works h3{ font-size:15.5px; margin:2px 0 6px; }
    .how-it-works p{ margin:0; font-size:13px; color:#5c6690; line-height:1.6; max-width:760px; }

    /* =========================================================
   CAREER FIT — CLEAN WHITE DESIGN
   CSS ONLY — NO PHP / JS / FUNCTIONALITY CHANGES
   ========================================================= */


/* =========================================================
   1. MAIN BACKGROUND — PURE WHITE
   ========================================================= */

body{
  background:#fff !important;
}

.qoyn-layout{
  background:#fff !important;
}

.qoyn-main{
  background:#fff !important;
}

.container{
  background:#fff !important;
}


/* =========================================================
   2. SEPARATOR UNDER PAGE HEADER
   Career Fit + description
   --------------------------------
   All content below
   ========================================================= */

.results-hero{
  position:relative !important;

  margin-bottom:28px !important;
  padding-bottom:18px !important;

  border-bottom:1px solid #E2E7EE !important;
}


/* Small premium accent on the separator */
.results-hero::after{
  content:"";

  position:absolute;
  left:0;
  bottom:-1px;

  width:55px;
  height:2px;

  background:#FFC24A;

  border-radius:99px;
}


/* Keep the Back button above the separator */
.results-hero > *{
  position:relative;
  z-index:1;
}


/* =========================================================
   3. REMOVE THE "YOUR SELECTED CAREER PATH" BANNER
   WITHOUT TOUCHING ITS FUNCTIONALITY
   ========================================================= */

.path-banner{
  display:none !important;
}


/* =========================================================
   4. REMOVE ANY EMPTY SPACE LEFT BY THE BANNER
   ========================================================= */

#content > .path-banner{
  display:none !important;
}

#content{
  margin-top:0 !important;
  padding-top:0 !important;
}


/* =========================================================
   5. MAKE THE FIRST COMPANY CARD MOVE UP NATURALLY
   ========================================================= */

#content > .fit-list{
  margin-top:0 !important;
}


/* =========================================================
   6. KEEP COMPANY CARDS EXACTLY AS THEY ARE
   Only make sure their spacing remains clean
   ========================================================= */

.fit-list{
  gap:16px !important;
}


/* =========================================================
   7. SIDEBAR REMAINS PURE WHITE
   ========================================================= */

.qoyn-sidebar{
  background:#fff !important;
}


/* =========================================================
   8. RESPONSIVE
   ========================================================= */

@media(max-width:980px){

  .qoyn-main{
    width:100% !important;
    background:#fff !important;
  }

  .container{
    background:#fff !important;
  }
}

/* =========================================================
   CAREER FIT — REMOVE BOTTOM CARDS
   CSS ONLY — NOTHING ELSE IS CHANGED
   ========================================================= */


/* Remove sidebar "Road fit, real skills" card */
.sidebar-learn-card{
  display:none !important;
}


/* Remove main "How it works" card */
.how-it-works{
  display:none !important;
}


/* Make absolutely sure they cannot leave layout space */
.sidebar-learn-card,
.how-it-works{
  margin:0 !important;
  padding:0 !important;
  width:0 !important;
  height:0 !important;
  min-height:0 !important;
  max-height:0 !important;
  overflow:hidden !important;
}

/* =========================================================
   SIDEBAR BACK BUTTON
   ========================================================= */

.sidebar-back{
  display:flex !important;
  flex-direction:column !important;
  align-items:center !important;
  justify-content:center !important;

  width:100% !important;
  min-height:62px !important;

  margin:4px 0 2px !important;

  color:#52657D !important;
  background:transparent !important;

  text-decoration:none !important;

  font-size:14px !important;
  font-weight:500 !important;

  border-radius:12px !important;

  transition:
    background .2s ease,
    color .2s ease !important;
}


/* Back icon */
.sidebar-back-icon{
  font-size:20px !important;
  line-height:20px !important;

  margin-bottom:5px !important;

  color:#52657D !important;
}


/* Hover */
.sidebar-back:hover{
  background:#F3F6FC !important;
  color:#0A2E5D !important;
}

.sidebar-back:hover .sidebar-back-icon{
  color:#0A2E5D !important;
}


/* Keep Logout directly underneath */
.sidebar-back + .sidebar-item{
  margin-top:0 !important;
}
/* =========================================================
   BACK TO OPPORTUNITIES — COMPACT STYLE
   CSS ONLY
   ========================================================= */

#backToOppBtn{
  display:inline-flex !important;
  align-items:center !important;
  justify-content:center !important;

  width:auto !important;
  min-width:0 !important;
  height:38px !important;

  padding:0 16px !important;

  margin:0 !important;

  background:#fff !important;
  color:#0A2E5D !important;

  border:1px solid #DCE3EC !important;
  border-radius:20px !important;

  font-size:12px !important;
  font-weight:700 !important;

  box-shadow:0 3px 10px rgba(10,46,93,.04) !important;

  transition:
    background .2s ease,
    border-color .2s ease,
    box-shadow .2s ease,
    transform .2s ease !important;
}


/* Hover */
#backToOppBtn:hover{
  background:#F7F9FC !important;
  border-color:#C8D3E1 !important;

  box-shadow:
    0 5px 14px rgba(10,46,93,.07) !important;

  transform:translateY(-1px) !important;
}


/* Keep the arrow/text nicely balanced */
#backToOppBtn{
  white-space:nowrap !important;
  line-height:1 !important;
}


/* Smaller screens */
@media(max-width:600px){

  #backToOppBtn{
    height:36px !important;
    padding:0 13px !important;
    font-size:11px !important;
  }
}

/* =========================================================
   EDIT PROFILE / BACK TO OPPORTUNITIES BUTTON
   ========================================================= */

.edit-profile-btn{
  display:inline-flex !important;
  align-items:center !important;
  justify-content:center !important;

  width:auto !important;
  min-width:0 !important;
  height:38px !important;

  padding:0 18px !important;
  margin:0 !important;

  background:#FFB52E !important;
  color:#fff !important;

  border:1px solid #FFB52E !important;
  border-radius:999px !important;

  font-family:"Poppins",sans-serif !important;
  font-size:0 !important;
  font-weight:700 !important;

  text-decoration:none !important;
  white-space:nowrap !important;

  box-shadow:none !important;

  transition:
    background .2s ease,
    color .2s ease,
    border-color .2s ease,
    transform .2s ease !important;
}


/* Replace the original "← Back to Opportunities" text */
.edit-profile-btn::after{
  content:" Opportunities";

  font-family:"Poppins",sans-serif !important;
  font-size:13px !important;
  font-weight:700 !important;

  color:#fff !important;
}


/* Hover */
.edit-profile-btn:hover{
  background:#fff !important;
  color:#FFB52E !important;

  border-color:#FFB52E !important;

  box-shadow:none !important;

  transform:translateY(-1px) !important;
}

.edit-profile-btn:hover::after{
  color:#FFB52E !important;
}


/* Mobile */
@media(max-width:600px){

  .edit-profile-btn{
    height:36px !important;
    padding:0 16px !important;
  }

  .edit-profile-btn::after{
    font-size:12px !important;
  }
}

/* =========================================================
   CAREER FIT — CREATIVE COMPANY ROWS
   CSS ONLY — NO HTML / PHP / JS CHANGES
   ========================================================= */

/* Remove the traditional card look */
.fit-list{
  display:flex !important;
  flex-direction:column !important;
  gap:8px !important;
}

.fit-card{
  position:relative !important;

  display:grid !important;
  grid-template-columns:
    minmax(260px, 1.15fr)
    125px
    minmax(300px, 1.35fr)
    168px !important;

  align-items:center !important;
  gap:28px !important;

  min-height:150px !important;

  padding:24px 22px 24px 28px !important;

  background:#fff !important;

  border:0 !important;
  border-bottom:1px solid #E8EDF3 !important;
  border-radius:0 !important;

  box-shadow:none !important;

  overflow:hidden !important;

  transition:
    background .25s ease,
    transform .25s ease,
    box-shadow .25s ease !important;
}


/* =========================================================
   CREATIVE LEFT ACCENT
   ========================================================= */

.fit-card::before{
  content:"";

  position:absolute;
  left:0;
  top:18px;
  bottom:18px;

  width:4px;

  background:#CBD5E1;

  border-radius:0 8px 8px 0;

  transition:
    width .25s ease,
    background .25s ease !important;
}


/* Best / first company */
.fit-card:first-child::before{
  background:#1F9D55 !important;
}


/* Second company */
.fit-card:nth-child(2)::before{
  background:#FFB52E !important;
}


/* Other companies */
.fit-card:nth-child(n+3)::before{
  background:#AEB8C8 !important;
}


/* =========================================================
   SUBTLE HOVER
   ========================================================= */

.fit-card:hover{
  background:#FAFCFF !important;

  transform:translateX(3px) !important;

  box-shadow:
    0 8px 28px rgba(10,46,93,.055) !important;

  border-radius:14px !important;

  border-bottom-color:transparent !important;
}

.fit-card:hover::before{
  width:6px !important;
}


/* =========================================================
   COMPANY IDENTITY
   ========================================================= */

.fit-identity{
  position:relative !important;

  display:flex !important;
  align-items:center !important;

  gap:16px !important;

  min-width:0 !important;
}


/* Logo slightly cleaner */
.fit-logo{
  width:58px !important;
  height:58px !important;

  border-radius:50% !important;

  box-shadow:
    0 0 0 5px #F5F8FC,
    0 4px 12px rgba(10,46,93,.08) !important;
}


/* Company text */
.fit-title{
  font-size:18px !important;
  margin:0 0 3px !important;

  color:#0A2E5D !important;

  letter-spacing:-.2px !important;
}

.fit-company{
  font-size:10.5px !important;
  margin-top:3px !important;

  color:#64748B !important;
}

.fit-location{
  margin-top:5px !important;
  font-size:12px !important;
}


/* =========================================================
   BEST MATCH — QUIETER
   ========================================================= */

.best-match-pill{
  margin-bottom:7px !important;

  padding:4px 10px !important;

  font-size:9.5px !important;

  background:#EAF8F0 !important;
  color:#159447 !important;

  border-radius:999px !important;
}


/* Status */
.status-badge{
  margin-top:7px !important;

  padding:4px 11px !important;

  font-size:9.5px !important;
}


/* =========================================================
   FIT RING
   ========================================================= */

.fit-ring-wrap{
  width:125px !important;

  position:relative !important;
}


/* Make ring more elegant */
.fit-ring{
  width:94px !important;
  height:94px !important;

  box-shadow:
    0 5px 18px rgba(10,46,93,.08) !important;

  transition:
    transform .3s ease,
    box-shadow .3s ease !important;
}

.fit-card:hover .fit-ring{
  transform:scale(1.04) !important;

  box-shadow:
    0 8px 24px rgba(10,46,93,.12) !important;
}

.fit-ring-inner{
  width:74px !important;
  height:74px !important;
}

.fit-ring-pct{
  font-size:17px !important;
}

.fit-ring-label{
  font-size:7.5px !important;
}


/* =========================================================
   SKILLS AREA
   ========================================================= */

.fit-skills{
  min-width:0 !important;

  padding-left:4px !important;
}

.skills-block + .skills-block{
  margin-top:14px !important;
}

.skills-block-label{
  font-size:10px !important;

  margin-bottom:7px !important;

  letter-spacing:.05em !important;
}

.skill-chips{
  gap:6px !important;
}

.skill-chip{
  padding:5px 11px !important;

  font-size:11px !important;

  border-radius:999px !important;

  transition:
    transform .2s ease,
    box-shadow .2s ease !important;
}

.skill-chip:hover{
  transform:translateY(-1px) !important;

  box-shadow:
    0 4px 10px rgba(10,46,93,.07) !important;
}


/* =========================================================
   ACTIONS
   ========================================================= */

.fit-actions{
  width:168px !important;

  gap:8px !important;

  padding-left:8px !important;

  border-left:1px solid #E7ECF2 !important;
}

.fit-action-btn{
  min-height:40px !important;

  border-radius:10px !important;

  font-size:12px !important;

  transition:
    transform .2s ease,
    box-shadow .2s ease,
    background .2s ease !important;
}

.fit-action-btn.primary{
  background:#0A2E5D !important;
}

.fit-action-btn.primary:hover{
  background:#144270 !important;

  transform:translateY(-2px) !important;

  box-shadow:
    0 7px 16px rgba(10,46,93,.16) !important;
}

.fit-action-btn.ghost{
  background:#fff !important;

  border:1px solid #DCE3EC !important;
}

.fit-action-btn.ghost:hover{
  background:#F8FAFD !important;

  border-color:#C8D3E1 !important;
}


/* =========================================================
   NO DATA STATE
   ========================================================= */

.no-data-note{
  background:#F6F8FB !important;

  border:1px solid #E7ECF2 !important;

  border-radius:12px !important;

  padding:11px 13px !important;

  font-size:11.5px !important;
}


/* =========================================================
   NUMBER / RANK DECORATION
   Created entirely with CSS — no HTML changes
   ========================================================= */

.fit-card::after{
  position:absolute;

  top:16px;
  right:20px;

  font-family:"Montserrat",sans-serif;

  font-size:10px;
  font-weight:800;

  color:#CBD5E1;

  opacity:.75;
}


/* Rank numbers */
.fit-card:nth-child(1)::after{
  content:"01";
  color:#B9E8CA;
}

.fit-card:nth-child(2)::after{
  content:"02";
  color:#F5D49A;
}

.fit-card:nth-child(3)::after{
  content:"03";
}

.fit-card:nth-child(4)::after{
  content:"04";
}

.fit-card:nth-child(5)::after{
  content:"05";
}


/* =========================================================
   REMOVE RANK DECORATION FROM VERY SMALL SCREENS
   ========================================================= */

@media(max-width:1180px){

  .fit-card{
    grid-template-columns:
      minmax(230px,1fr)
      110px
      minmax(260px,1fr) !important;

    gap:20px !important;
  }

  .fit-actions{
    grid-column:1 / -1 !important;

    width:100% !important;

    display:flex !important;
    flex-direction:row !important;

    border-left:0 !important;
    border-top:1px solid #E7ECF2 !important;

    padding:14px 0 0 !important;
  }

  .fit-action-btn{
    flex:1 !important;
  }
}


@media(max-width:760px){

  .fit-card{
    display:flex !important;
    flex-direction:column !important;
    align-items:stretch !important;

    gap:18px !important;

    padding:22px 18px 22px 22px !important;
  }

  .fit-identity{
    width:100% !important;
  }

  .fit-ring-wrap{
    width:100% !important;

    flex-direction:row !important;

    justify-content:flex-start !important;
  }

  .fit-skills{
    width:100% !important;

    padding-left:0 !important;
  }

  .fit-actions{
    width:100% !important;
  }

  .fit-card::after{
    right:14px !important;
    top:12px !important;
  }
}
  <style>
    .lang-dropdown{position:relative;display:inline-flex;align-items:center;justify-content:center}
    .lang-switch{position:relative;width:86px;height:46px;border-radius:999px;background:linear-gradient(180deg,#f4f6fa 0%,#e9edf3 100%);border:1px solid rgba(8,42,94,.10);box-shadow:inset 0 2px 4px rgba(255,255,255,.75),0 8px 18px rgba(15,23,42,.06);display:flex;align-items:center;justify-content:space-between;padding:5px;overflow:hidden;direction:ltr;flex-shrink:0}
    .lang-switch-thumb{position:absolute;top:5px;left:5px;width:36px;height:36px;border-radius:50%;background:var(--navy);box-shadow:0 8px 18px rgba(8,42,94,.28),inset 0 1px 0 rgba(255,255,255,.20);transition:left .28s ease;z-index:1}
    .lang-switch.is-ar .lang-switch-thumb{left:45px}
    .lang-option{position:relative;z-index:2;width:36px;height:36px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-family:"Montserrat",sans-serif;font-size:14px;font-weight:800;letter-spacing:.2px;color:rgba(8,42,94,.42);transition:color .22s ease,transform .18s ease}
    .lang-option:hover{transform:scale(1.04)}
    .lang-option.active{color:#fff}
    .qoyn-layout{direction:ltr}
  </style>
  <link rel="stylesheet" href="assets/css/sidebar-nav.css"/>
</head>
<body>
  <div class="qoyn-layout">

    <!-- LEFT: Sidebar — identical shell to the other student pages, "Career Fit" marked active -->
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

        <a class="sidebar-link active" href="student_career_fit.php">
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
        <a href="index.php" class="sidebar-back">
  <span data-i18n="sidebar_back_my_page">My Page</span>
</a>

      </nav>
      <div class="sidebar-learn-card">
        <div class="sidebar-learn-icon">📖</div>
        <b data-i18n="sidebar_learn_card3_title" data-i18n-html="true">Road fit,<br>real skills</b>
        <p data-i18n="sidebar_learn_card3_desc">Let's match your future.</p>
        <svg class="sidebar-learn-deco" width="60" height="40" viewBox="0 0 60 40" fill="none" aria-hidden="true">
          <path d="M6 36c2-10 6-16 10-16s6 8 10 8 4-10 10-10" stroke="#c9cdf0" stroke-width="1.6" stroke-linecap="round"/>
        </svg>
      </div>
    </aside>

    <!-- RIGHT: Main -->
    <main class="qoyn-main">
      <div class="container">

        <div class="results-hero">
          <div>
            <h1 data-i18n="student_career_fit_title">Career Fit</h1>
            <p data-i18n="student_career_fit_desc">We match companies to your recommended career path based on your real skills.</p>
          </div>
          <div class="lang-dropdown" id="langDropdown">
            <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
              <span class="lang-switch-thumb" id="langSwitchThumb"></span>
              <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
              <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
            </div>
          </div>
        </div>

        <div id="content">
          <div class="muted" data-i18n="student_career_fit_loading">Loading your career fit...</div>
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
function esc(s){ return String(s ?? "").replace(/[&<>"']/g, m => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#039;"}[m])); }
async function fetchJSON(url, opts){ const r = await fetch(url, Object.assign({ credentials:"include" }, opts||{})); return r.json(); }

function emptyState(title, message, ctaHref, ctaText){
  return `
    <div class="rcard empty-state">
      <h2>${esc(title)}</h2>
      <p class="muted">${esc(message)}</p>
      ${ctaHref ? `<a href="${esc(ctaHref)}">${esc(ctaText)} →</a>` : ""}
    </div>
  `;
}

function statusInfo(pct){
  if (pct >= 70) return { cls: "status-strong", label: tSafe("status_strong_fit"), ring: "var(--green)" };
  if (pct >= 40) return { cls: "status-moderate", label: tSafe("status_moderate_fit"), ring: "var(--amber)" };
  if (pct > 0) return { cls: "status-weak", label: tSafe("status_needs_improvement"), ring: "var(--grey)" };
  return { cls: "status-weak", label: tSafe("status_needs_improvement"), ring: "#e3e6ef" };
}

function skillChips(list, kind){
  if (!list || !list.length) return `<span class="muted">${esc(tSafe("student_career_fit_none"))}</span>`;
  return list.map(s => `<span class="skill-chip ${kind}">${esc(s.skill_name)}</span>`).join("");
}

function companyLocationLine(c){
  const area = c.company_location_area;
  const gov = c.company_location_governorate;
  if (gov) return `<div class="fit-location">📍 ${esc(area ? `${area}, ${gov}` : gov)}</div>`;
  if (c.company_location) return `<div class="fit-location">📍 ${esc(c.company_location)}</div>`;
  return "";
}

// Deterministic (not random) fallback colors so the same company always
// gets the same avatar tint across loads — only used when the company
// genuinely has no uploaded logo (company_logo_url is null).
const AVATAR_COLORS = ["#0A2E5D", "#7C5CE0", "#E0663A", "#1F9D55", "#B2547A", "#2E7DAF"];
function avatarColorFor(companyId){
  return AVATAR_COLORS[Math.abs(companyId) % AVATAR_COLORS.length];
}
function initialsFor(name){
  const parts = String(name || "?").trim().split(/\s+/).filter(Boolean);
  const first = parts[0] ? parts[0][0] : "?";
  const second = parts.length > 1 ? parts[1][0] : "";
  return (first + second).toUpperCase();
}
function companyLogo(c){
  if (c.company_logo_url) {
    return `<div class="fit-logo"><img src="${esc(c.company_logo_url)}" alt="${esc(c.company_name)} logo"></div>`;
  }
  return `<div class="fit-logo"><div class="fit-logo-fallback" style="background:${avatarColorFor(c.company_id)}">${esc(initialsFor(c.company_name))}</div></div>`;
}

function fitRing(pct, ringColor){
  return `
    <div class="fit-ring-wrap">
      <div class="fit-ring" style="--pct:${pct};--ring-color:${ringColor}">
        <div class="fit-ring-inner">
          <div class="fit-ring-pct">${pct}%</div>
          <div class="fit-ring-label">${esc(tSafe("student_career_fit_skill_fit_label"))}</div>
        </div>
      </div>
    </div>
  `;
}

function actionButtons(c){
  // Both point at the real, existing Opportunities page — the only place
  // a student actually views/acts on a company or opportunity today.
  // "View Opportunity" only appears when this company genuinely has one
  // (c.opportunity_id, from the existing API — never invented here).
  const eyeIcon = `<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.8"/></svg>`;
  const bookmarkIcon = `<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 3h12v18l-6-4-6 4V3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>`;
  const viewCompany = `<a class="fit-action-btn primary" href="student_opportunities.php">${eyeIcon}${esc(tSafe("student_career_fit_view_company"))}</a>`;
  const viewOpportunity = c.opportunity_id
    ? `<a class="fit-action-btn ghost" href="student_opportunities.php">${bookmarkIcon}${esc(tSafe("student_career_fit_view_opportunity"))}</a>`
    : "";
  return `<div class="fit-actions">${viewCompany}${viewOpportunity}</div>`;
}

function renderCard(c, index){
  // The ring/badge below is explicitly labeled "Skill Fit" -- it must show
  // the real skill-overlap percentage, never a number inflated by the
  // role-alignment bonus (c.fit_percent may include that bonus; a pair
  // with zero real skill overlap must never read as a nonzero fit here).
  // Real fix for a reported bug: role alignment used to be folded
  // silently into this exact number. It's now surfaced separately, below,
  // as its own small indicator when present.
  const pct = c.skill_fit_percent;
  const st = statusInfo(pct);
  const oppLine = c.opportunity_id
    ? `<div class="fit-company">${esc(tSafe("student_career_fit_open_opportunity_prefix"))}${esc(c.opportunity_title)}</div>`
    : `<div class="fit-company">${esc(tSafe("student_career_fit_related_to_path"))}</div>`;

  return `
    <div class="rcard fit-card" data-company-id="${c.company_id}" data-opportunity-id="${c.opportunity_id ?? ""}">
      <div class="fit-identity">
        ${companyLogo(c)}
        <div class="fit-identity-text">
          ${index === 0 && pct > 0 ? `<div class="best-match-pill">${esc(tSafe("student_career_fit_best_match"))}</div>` : ""}
          <h3 class="fit-title">${esc(c.company_name)}</h3>
          ${oppLine}
          ${companyLocationLine(c)}
          <span class="status-badge ${st.cls}">${esc(st.label)}</span>
          ${c.role_alignment_bonus_applied ? `<span class="status-badge" style="background:#eaf0ff;color:#2f6fe0;margin-inline-start:6px">${esc(tSafe("student_career_fit_role_match_badge"))}</span>` : ""}
        </div>
      </div>

      ${fitRing(pct, st.ring)}

      <div class="fit-skills">
        ${!c.has_company_skills_data ? `
          <div class="no-data-note">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke-width="1.8"/><path d="M12 8v.01M12 11v5" stroke-width="1.8" stroke-linecap="round"/></svg>
            <span>${esc(tSafe("student_career_fit_no_company_skills"))}</span>
          </div>
        ` : `
          <div class="skills-block">
            <div class="skills-block-label matching">${esc(tFmt("student_career_fit_matching_skills", { n: c.matching_skill_count }))}</div>
            <div class="skill-chips">${skillChips(c.matching_skills, "matched")}</div>
          </div>
          <div class="skills-block">
            <div class="skills-block-label missing">${esc(tFmt("student_career_fit_skills_to_learn", { n: c.missing_skill_count }))}</div>
            <div class="skill-chips">${skillChips(c.missing_skills, "missing")}</div>
          </div>
        `}
      </div>

      ${actionButtons(c)}
    </div>
  `;
}

function pathBanner(pathTitle){
  return `
    <div class="path-banner">
      <div class="path-banner-badge">
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="9" r="5" stroke-width="1.8"/><path d="M8.5 13.5 7 21l5-2.5 5 2.5-1.5-7.5" stroke-width="1.8" stroke-linejoin="round"/></svg>
      </div>
      <div class="path-banner-text">
        <div class="path-banner-eyebrow">${esc(tSafe("student_career_fit_path_banner_eyebrow"))}</div>
        <h2 class="path-banner-title">${esc(pathTitle)}</h2>
        <p class="path-banner-sub">${esc(tSafe("student_career_fit_path_banner_sub"))}</p>
      </div>
      <svg class="path-banner-deco" width="92" height="72" viewBox="0 0 92 72" fill="none" aria-hidden="true">
        <circle cx="60" cy="34" r="26" stroke="#b9bff0" stroke-width="2"/>
        <circle cx="60" cy="34" r="17" stroke="#b9bff0" stroke-width="2"/>
        <circle cx="60" cy="34" r="8" stroke="#b9bff0" stroke-width="2"/>
        <path d="M60 34 L76 18" stroke="#8b93e0" stroke-width="2.4" stroke-linecap="round"/>
        <path d="M72 14 L80 10 L82 18 Z" fill="#8b93e0"/>
        <rect x="8" y="46" width="26" height="20" rx="3" stroke="#c7cbf3" stroke-width="2"/>
        <path d="M15 46v-4a3 3 0 0 1 3-3h5a3 3 0 0 1 3 3v4" stroke="#c7cbf3" stroke-width="2"/>
      </svg>
    </div>
  `;
}

let LAST_LOAD_OK = false;
async function load(){
  const j = await fetchJSON(`${API}/student_company_fit_get.php`);
  const content = document.getElementById("content");

  if (!j.ok) {
    LAST_LOAD_OK = true;
    if (j.error === "NO_SELECTED_PATH") {
      content.innerHTML = emptyState(
        tSafe("student_opportunities_empty_path_title"),
        tSafe("student_career_fit_empty_path_desc"),
        "index.php#buildAiProfile", tSafe("student_opportunities_empty_path_cta")
      );
    } else {
      content.innerHTML = emptyState(tSafe("student_opportunities_error_generic_title"), j.message || j.error || tSafe("student_career_fit_error_fallback"), null, null);
    }
    return;
  }

  const banner = j.path_title ? pathBanner(j.path_title) : "";

  if (!j.companies || !j.companies.length) {
    content.innerHTML = banner + emptyState(
      tSafe("student_career_fit_empty_none_title"),
      tSafe("student_career_fit_empty_none_desc"),
      "student_opportunities.php", tSafe("student_path_progress_view_opportunities_cta")
    );
    return;
  }

  content.innerHTML = banner
    + `<div class="fit-list">${j.companies.map(renderCard).join("")}</div>`
    + `
      <div class="how-it-works">
        <div class="how-it-works-icon">
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9 18h6M10 21h4M12 3a6 6 0 0 0-3.5 10.9c.5.4.8 1 .8 1.6V16h5.4v-.5c0-.6.3-1.2.8-1.6A6 6 0 0 0 12 3Z" stroke-width="1.7" stroke-linejoin="round"/></svg>
        </div>
        <div>
          <h3>${esc(tSafe("student_career_fit_how_it_works_title"))}</h3>
          <p>${esc(tSafe("student_career_fit_how_it_works_desc"))}</p>
        </div>
      </div>
    `;
}

load();
LAST_LOAD_OK = true;
document.addEventListener("languageChanged", () => { if (LAST_LOAD_OK) load(); });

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
