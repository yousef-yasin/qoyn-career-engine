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
  <title data-i18n="student_ai_results_title_tag">Your AI Career Results | QOYN</title>
  <script src="assets/js/i18n.js"></script>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

  <style>
    /* ===== Same tokens as index.php's qoyn-layout shell — this page is a
       continuation of that dashboard, not a separate visual system. ===== */
    :root{
      --navy:#0A2E5D; --navyHover:#144270; --navySoft:#1A4B86; --yellow:#FFC24A; --yellowSoft:#ffd978;
      --bg:#F6F7F9; --card:#ffffff; --text:#0f172a; --textSoft:#334155; --muted:#64748b;
      --stroke:rgba(10,46,93,.10); --stroke2:rgba(10,46,93,.08);
      --shadow:0 18px 45px rgba(15,23,42,.08); --shadow-soft:0 10px 24px rgba(15,23,42,.06);
      --radius:18px; --radius-lg:26px; --container:1360px;
      --green:#1f9d55; --amber:#c98a12; --grey:#8a93a6; --red:#c0392b;
    }
    *{box-sizing:border-box}
    body{
      margin:0; font-family:"Poppins", system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
      color:var(--text);
      background:
        radial-gradient(circle at 15% 20%, rgba(255,194,74,.10), transparent 25%),
        radial-gradient(circle at 85% 25%, rgba(10,46,93,.06), transparent 28%),
        linear-gradient(180deg, #ffffff 0%, #f9fbff 100%);
    }
    h1,h2,h3{ font-family:"Montserrat", sans-serif; font-weight:800; color:var(--navy); }

    .qoyn-layout{ min-height:100vh; width:100%; background:var(--bg); }
    .qoyn-main{ background:transparent; }
    .container{ max-width:var(--container); margin:0 auto; padding:0 28px 76px; }

    /* .qoyn-sidebar / .sidebar-* structural + visual rules now come from
       assets/css/sidebar-nav.css (shared with index.php and
       student_career_fit.php) so all three pages stay visually identical. */
    .sidebar-learn-card{
      margin-top:auto; background:#fff; border:1px solid var(--stroke); border-radius:var(--radius);
      box-shadow:var(--shadow-soft); padding:14px 12px; text-align:center; font-size:12px;
    }
    .sidebar-learn-icon{ font-size:20px; margin-bottom:6px; }
    .sidebar-learn-card b{ display:block; color:var(--navy); font-size:12.5px; margin-bottom:4px; }
    .sidebar-learn-card p{ color:var(--muted); margin:0 0 8px; }
    .sidebar-learn-card a{ color:var(--navy); font-weight:700; text-decoration:none; font-size:12px; }

    @media(max-width:980px){
      .sidebar-learn-card{ display:none; }
    }

    /* ===== Page header ===== */
    .results-hero{ padding-top:26px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:flex-start; gap:16px; flex-wrap:wrap; }
    .results-hero .step{ color:var(--muted); font-weight:700; font-size:12.5px; letter-spacing:.05em; text-transform:uppercase; }
    .results-hero h1{ margin:4px 0 6px; font-size:28px; }
    .results-hero p{ margin:0; color:var(--muted); max-width:640px; font-size:14px; }
    .edit-profile-btn{
      display:inline-flex; align-items:center; gap:6px; background:#fff; color:var(--navy);
      border:1px solid var(--stroke); border-radius:999px; padding:11px 20px; font-weight:700;
      font-size:13.5px; text-decoration:none; box-shadow:var(--shadow-soft); white-space:nowrap; flex-shrink:0;
      transition:transform .15s ease, box-shadow .15s ease;
    }
    .edit-profile-btn:hover{ transform:translateY(-2px); box-shadow:var(--shadow); }

    /* ===== Result cards — same recipe as index.php's .aiprofile-block ===== */
    .results-grid{ display:grid; grid-template-columns:2fr 1fr; gap:20px; align-items:start; }
    @media(max-width:980px){ .results-grid{ grid-template-columns:1fr; } }
    .results-col{ display:flex; flex-direction:column; gap:20px; }

    .rcard{
      background:var(--card); border:1px solid var(--stroke); border-radius:var(--radius-lg);
      box-shadow:var(--shadow-soft); padding:22px 24px;
    }
    .rcard-title{ font-size:16px; margin:0 0 4px; }
    .rcard-sub{ color:var(--muted); font-size:13px; margin:0 0 14px; }

    .fit-badge{ display:inline-block; padding:5px 13px; border-radius:999px; font-size:11.5px; font-weight:800; text-transform:uppercase; letter-spacing:.04em; }
    .fit-High{ background:#e6f7ec; color:var(--green); }
    .fit-Moderate{ background:#fdf3dc; color:var(--amber); }
    .fit-Exploratory{ background:#f0f1f5; color:var(--grey); }

    .match-title{ font-size:23px; margin:10px 0 4px; color:var(--navy); }

    .coverage-row{ display:flex; align-items:center; gap:18px; }
    .coverage-pct{ font-size:32px; font-weight:800; color:var(--navy); font-family:"Montserrat",sans-serif; min-width:78px; }
    .bar-track{ flex:1; height:12px; background:#eef0f6; border-radius:999px; overflow:hidden; }
    .bar-fill{ height:100%; background:linear-gradient(90deg,var(--yellow),#f7a53a); border-radius:999px; transition:width .3s ease; }

    .reason-list{ list-style:none; margin:0; padding:0; }
    .reason-list li{ padding:8px 0 8px 26px; position:relative; font-size:13.5px; color:var(--text); border-bottom:1px solid var(--stroke2); }
    .reason-list li:last-child{ border-bottom:none; }
    .reason-list li:before{ content:"✓"; position:absolute; left:0; top:8px; color:var(--green); font-weight:800; }

    .skill-chip{ display:inline-block; background:#f0f3ff; color:var(--navy); padding:5px 12px; border-radius:999px; font-size:12px; font-weight:700; margin:0 6px 6px 0; }

    .side-list{ list-style:none; margin:0; padding:0; }
    .side-item{ display:flex; justify-content:space-between; align-items:center; padding:12px 8px; border-radius:14px; cursor:pointer; transition:background .15s ease; }
    .side-item:hover{ background:#f6f8ff; }
    .side-item.active{ background:#eef2ff; }
    .side-role{ font-weight:700; font-size:13.5px; }
    .side-rank{ color:var(--muted); font-weight:600; font-size:12px; margin-right:6px; }
    .side-score{ font-weight:800; color:var(--navy); font-size:13.5px; }
    .side-fit{ font-size:10.5px; font-weight:800; padding:2px 8px; border-radius:999px; margin-left:8px; }

    .evidence-row{ font-size:13px; color:var(--muted); margin:0 0 6px; }
    .evidence-row strong{ color:var(--text); }
    .evidence-quality-box{ margin-top:12px; padding:10px 14px; background:#f6f8ff; border-radius:12px; font-size:12.5px; color:var(--navy); }

    .source-item{ padding:10px 0; border-bottom:1px solid var(--stroke2); font-size:13px; }
    .source-item:last-child{ border-bottom:none; }
    .source-item a{ color:var(--navy); }
    .muted{ color:var(--muted); font-size:13px; }

    .empty-state{ text-align:center; padding:70px 20px; }
    .empty-state a{ display:inline-block; margin-top:14px; background:var(--navy); color:#fff; text-decoration:none; padding:12px 24px; border-radius:14px; font-weight:700; }
    .market-note{ margin-top:10px; font-size:12px; color:var(--muted); }

    /* =========================================================
   AI CAREER RESULTS — DESIGN ONLY
   CSS ONLY — NO PHP / JS / FUNCTIONALITY CHANGES
   ========================================================= */


/* =========================================================
   1. MAKE THE ENTIRE PAGE BACKGROUND PURE WHITE
   Same white as the sidebar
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
   2. REMOVE "STEP 2 OF 2"
   ========================================================= */

.results-hero .step{
  display:none !important;
}


/* Since the step is removed, slightly tighten the title */
.results-hero h1{
  margin-top:0 !important;
}


/* =========================================================
   3. HORIZONTAL SEPARATOR
   Between page header and the results below
   ========================================================= */

.results-hero{
  position:relative !important;

  padding-top:26px !important;
  padding-bottom:20px !important;

  margin-bottom:28px !important;

  border-bottom:1px solid #E1E6ED !important;
}


/* Small QOYN yellow accent */
.results-hero::after{
  content:"";

  position:absolute;
  left:0;
  bottom:-1px;

  width:55px;
  height:2px;

  background:var(--yellow);

  border-radius:999px;
}


/* =========================================================
   4. REMOVE SIDEBAR "KEEP LEARNING, KEEP GROWING" CARD
   ========================================================= */

.sidebar-learn-card{
  display:none !important;
}


/* Make sure the hidden card doesn't affect layout */
.sidebar-learn-card{
  margin:0 !important;
  padding:0 !important;

  width:0 !important;
  height:0 !important;
  min-height:0 !important;

  overflow:hidden !important;
}


/* =========================================================
   5. KEEP SIDEBAR NAVIGATION WHERE IT IS
   Removing the card must NOT move the nav items
   ========================================================= */

.sidebar-nav{
  flex-shrink:0 !important;
}


/* =========================================================
   6. KEEP RESULT CARDS UNCHANGED
   Only the page background/header were changed
   ========================================================= */

.results-grid{
  margin-top:0 !important;
}


/* =========================================================
   7. RESPONSIVE
   ========================================================= */

@media(max-width:980px){

  body,
  .qoyn-layout,
  .qoyn-main,
  .container{
    background:#fff !important;
  }

  .results-hero{
    padding-bottom:18px !important;
    margin-bottom:22px !important;
  }
}
/* =========================================================
   AI CAREER RESULTS
   FLAT SECTIONS — 8 CONTENT BLOCKS IN ONE COLUMN
   CSS ONLY
   ========================================================= */


/* =========================================================
   1. ONE FULL-WIDTH VERTICAL FLOW
   ========================================================= */

.results-grid{
  display:flex !important;
  flex-direction:column !important;

  width:100% !important;

  gap:0 !important;

  align-items:stretch !important;
}


/* Let both original columns merge into the same flow */
.results-col{
  display:contents !important;
}


/* =========================================================
   2. REMOVE ALL OUTER BOXES
   Keep the content itself completely untouched
   ========================================================= */

.results-grid .rcard{
  width:100% !important;
  max-width:none !important;
  min-width:0 !important;

  background:transparent !important;

  border:none !important;
  border-radius:0 !important;

  box-shadow:none !important;

  padding:0 !important;
  margin:0 !important;

  box-sizing:border-box !important;
}


/* =========================================================
   3. CLEAN SPACE BETWEEN THE 8 SECTIONS
   ========================================================= */

.results-grid > .rcard{
  margin-bottom:34px !important;
}


/* Last section doesn't need extra bottom space */
.results-grid > .rcard:last-child{
  margin-bottom:0 !important;
}


/* =========================================================
   4. GIVE EACH SECTION A CLEAN VISUAL START
   ========================================================= */

.results-grid > .rcard:not(:first-child){
  padding-top:4px !important;
}


/* =========================================================
   5. SUBTLE SEPARATOR BETWEEN SECTIONS
   Very light — NOT a box
   ========================================================= */

.results-grid > .rcard:not(:last-child){
  border-bottom:1px solid #EEF1F5 !important;

  padding-bottom:28px !important;
}


/* =========================================================
   6. KEEP THE CONTENT INSIDE EACH SECTION UNTOUCHED
   ========================================================= */

/* Main recommendation */
#overviewCard{
  background:transparent !important;
}


/* Skill Coverage */
#coverageCard{
  background:transparent !important;
}


/* Why This Career Matches You */
#whyCard{
  background:transparent !important;
}


/* Skill Gap */
#gapCard{
  background:transparent !important;
}


/* Evidence */
#evidenceCard{
  background:transparent !important;
}


/* Top Career Paths */
#topList{
  background:transparent !important;
}


/* Next Step */
#nextStepCard{
  background:transparent !important;
}


/* Sources */
#sourcesCard{
  background:transparent !important;
}


/* =========================================================
   7. KEEP TOP CAREER PATH ITEMS' OWN DESIGN
   Only the outer card is removed.
   ========================================================= */

.side-item{
  position:relative !important;
}


/* Active career path can keep its light highlight */
.side-item.active{
  background:#EEF2FF !important;
}


/* =========================================================
   8. KEEP SKILL COVERAGE BAR FULL WIDTH
   ========================================================= */

.coverage-row{
  width:100% !important;
}


/* =========================================================
   9. KEEP THE PAGE HEADER SEPARATE
   ========================================================= */

.results-hero{
  width:100% !important;
}


/* =========================================================
   10. MOBILE
   ========================================================= */

@media(max-width:980px){

  .results-grid{
    display:flex !important;
    flex-direction:column !important;
  }

  .results-col{
    display:contents !important;
  }

  .results-grid .rcard{
    width:100% !important;
  }

  .results-grid > .rcard{
    margin-bottom:28px !important;
    padding-bottom:24px !important;
  }
}

/* =========================================================
   AI CAREER RESULTS
   CLEAN SPACING BETWEEN EVERY SECTION
   NO BOXES — ONLY WHITE SPACE
   ========================================================= */


/* Every main section gets its own breathing room */
.results-grid .rcard{
  margin-bottom:42px !important;

  padding-top:0 !important;
  padding-bottom:0 !important;

  border-bottom:none !important;
}


/* Don't add unnecessary space after the final section */
.results-grid .rcard:last-child{
  margin-bottom:0 !important;
}


/* ---------------------------------------------------------
   Extra separation between section heading and its content
   --------------------------------------------------------- */

.results-grid .rcard h2,
.results-grid .rcard h3{
  margin-bottom:10px !important;
}


/* ---------------------------------------------------------
   Main recommendation
   --------------------------------------------------------- */

#overviewCard{
  margin-bottom:40px !important;
}


/* ---------------------------------------------------------
   Skill Coverage
   --------------------------------------------------------- */

#coverageCard{
  margin-bottom:42px !important;
}


/* ---------------------------------------------------------
   Why This Career Matches You
   --------------------------------------------------------- */

#whyCard{
  margin-bottom:42px !important;
}


/* ---------------------------------------------------------
   Skill Gap
   --------------------------------------------------------- */

#gapCard{
  margin-bottom:42px !important;
}


/* ---------------------------------------------------------
   Your Profile Evidence
   --------------------------------------------------------- */

#evidenceCard{
  margin-bottom:42px !important;
}


/* ---------------------------------------------------------
   Top Career Paths
   --------------------------------------------------------- */

#topList{
  margin-bottom:42px !important;
}


/* ---------------------------------------------------------
   Next Step
   --------------------------------------------------------- */

#nextStepCard{
  margin-bottom:42px !important;
}


/* ---------------------------------------------------------
   Sources
   --------------------------------------------------------- */

#sourcesCard{
  margin-bottom:20px !important;
}


/* =========================================================
   KEEP INTERNAL CONTENT COMPACT
   We only separate the MAIN sections from each other.
   ========================================================= */

.results-grid .rcard > *{
  box-sizing:border-box !important;
}


/* Don't accidentally add huge gaps inside lists */
.results-grid .rcard ul,
.results-grid .rcard ol{
  margin-bottom:0 !important;
}


/* =========================================================
   MOBILE
   ========================================================= */

@media(max-width:980px){

  .results-grid .rcard{
    margin-bottom:32px !important;
  }

  #overviewCard,
  #coverageCard,
  #whyCard,
  #gapCard,
  #evidenceCard,
  #topList,
  #nextStepCard{
    margin-bottom:32px !important;
  }

}

/* =========================================================
   AI CAREER RESULTS
   MAIN SECTION TITLES
   Profile Summary Style
   CSS ONLY
   ========================================================= */


/* =========================================================
   GENERAL TITLE STYLE
   ========================================================= */

#overviewCard > h2,
#coverageCard > h2,
#whyCard > h2,
#gapCard > h2,
#evidenceCard > h2,
#topList > h2,
#nextStepCard > h2,
#sourcesCard > h2,

#overviewCard > h3,
#coverageCard > h3,
#whyCard > h3,
#gapCard > h3,
#evidenceCard > h3,
#topList > h3,
#nextStepCard > h3,
#sourcesCard > h3{

  position:relative !important;

  display:block !important;

  width:max-content !important;
  max-width:100% !important;

  margin-top:0 !important;
  margin-bottom:15px !important;

  padding-bottom:9px !important;

  color:#0A2E5D !important;

  font-size:17px !important;
  line-height:1.25 !important;

  font-weight:800 !important;

  letter-spacing:-.15px !important;
}


/* =========================================================
   SMALL GOLD UNDERLINE
   ========================================================= */

#overviewCard > h2::after,
#coverageCard > h2::after,
#whyCard > h2::after,
#gapCard > h2::after,
#evidenceCard > h2::after,
#topList > h2::after,
#nextStepCard > h2::after,
#sourcesCard > h2::after,

#overviewCard > h3::after,
#coverageCard > h3::after,
#whyCard > h3::after,
#gapCard > h3::after,
#evidenceCard > h3::after,
#topList > h3::after,
#nextStepCard > h3::after,
#sourcesCard > h3::after{

  content:"";

  position:absolute;

  left:0;
  bottom:0;

  width:24px;
  height:2px;

  background:#FFB52E;

  border-radius:999px;
}


/* =========================================================
   ICON BESIDE EACH MAIN TITLE
   ========================================================= */

#overviewCard > h2::before,
#coverageCard > h2::before,
#whyCard > h2::before,
#gapCard > h2::before,
#evidenceCard > h2::before,
#topList > h2::before,
#nextStepCard > h2::before,
#sourcesCard > h2::before,

#overviewCard > h3::before,
#coverageCard > h3::before,
#whyCard > h3::before,
#gapCard > h3::before,
#evidenceCard > h3::before,
#topList > h3::before,
#nextStepCard > h3::before,
#sourcesCard > h3::before{

  display:inline-flex;

  align-items:center;
  justify-content:center;

  width:20px;
  height:20px;

  margin-right:9px;

  color:#0A2E5D;

  font-size:15px;
  font-weight:600;

  vertical-align:-2px;
}


/* =========================================================
   DIFFERENT ICON FOR EACH SECTION
   ========================================================= */


/* Career / main recommendation */
#overviewCard > h2::before,
#overviewCard > h3::before{
  content:"✦";
}


/* Skill Coverage */
#coverageCard > h2::before,
#coverageCard > h3::before{
  content:"◉";
}


/* Why This Career Matches You */
#whyCard > h2::before,
#whyCard > h3::before{
  content:"✓";
}


/* Skill Gap */
#gapCard > h2::before,
#gapCard > h3::before{
  content:"⌁";
}


/* Your Profile Evidence */
#evidenceCard > h2::before,
#evidenceCard > h3::before{
  content:"♙";
}


/* Top Career Paths */
#topList > h2::before,
#topList > h3::before{
  content:"↗";
}


/* Next Step */
#nextStepCard > h2::before,
#nextStepCard > h3::before{
  content:"→";
}


/* Sources */
#sourcesCard > h2::before,
#sourcesCard > h3::before{
  content:"◈";
}


/* =========================================================
   KEEP INTERNAL SUBHEADINGS NORMAL
   Examples:
   Top Missing Skills
   etc.
   ========================================================= */

#gapCard h4,
#evidenceCard h4,
#topList h4,
#nextStepCard h4,
#sourcesCard h4{

  font-size:12px !important;
  font-weight:800 !important;

  padding:0 !important;
  margin-top:14px !important;
  margin-bottom:8px !important;

  color:#0A2E5D !important;
}


/* =========================================================
   SECTION CONTENT SPACING
   ========================================================= */

#overviewCard > h2 + *,
#overviewCard > h3 + *,
#coverageCard > h2 + *,
#coverageCard > h3 + *,
#whyCard > h2 + *,
#whyCard > h3 + *,
#gapCard > h2 + *,
#gapCard > h3 + *,
#evidenceCard > h2 + *,
#evidenceCard > h3 + *,
#topList > h2 + *,
#topList > h3 + *,
#nextStepCard > h2 + *,
#nextStepCard > h3 + *,
#sourcesCard > h2 + *,
#sourcesCard > h3 + *{

  margin-top:0 !important;
}


/* =========================================================
   MOBILE
   ========================================================= */

@media(max-width:600px){

  #overviewCard > h2,
  #coverageCard > h2,
  #whyCard > h2,
  #gapCard > h2,
  #evidenceCard > h2,
  #topList > h2,
  #nextStepCard > h2,
  #sourcesCard > h2,

  #overviewCard > h3,
  #coverageCard > h3,
  #whyCard > h3,
  #gapCard > h3,
  #evidenceCard > h3,
  #topList > h3,
  #nextStepCard > h3,
  #sourcesCard > h3{

    font-size:16px !important;
  }

}
/* =========================================================
   REMOVE AI CAREER OVERVIEW SECTION
   CSS ONLY — NO FUNCTIONALITY CHANGES
   ========================================================= */

#overviewCard{
  display:none !important;
  margin:0 !important;
  padding:0 !important;
  width:0 !important;
  height:0 !important;
  min-height:0 !important;
  max-height:0 !important;
  overflow:hidden !important;
}
/* =========================================================
   REMOVE ONLY THE SKILL COVERAGE DESCRIPTION
   Keep Skill Coverage + percentage + progress bar
   ========================================================= */

#coverageCard .rcard-sub{
  display:none !important;
}
/* =========================================================
   SKILL COVERAGE — PREMIUM / CLEAN DESIGN
   CSS ONLY
   ========================================================= */

#coverageCard{
  position:relative !important;
}


/* Main percentage row */
#coverageCard .coverage-row{
  display:flex !important;
  align-items:center !important;
  gap:28px !important;

  width:100% !important;

  margin-top:18px !important;
}


/* =========================================================
   PERCENTAGE
   ========================================================= */

#coverageCard .coverage-pct{
  flex:0 0 68px !important;

  position:relative !important;

  font-size:32px !important;
  line-height:1 !important;

  font-weight:900 !important;

  color:#0A2E5D !important;

  letter-spacing:-1px !important;
}


/* Small descriptive label */
#coverageCard .coverage-pct::after{
  content:"SKILL MATCH";

  display:block !important;

  margin-top:5px !important;

  font-size:8px !important;
  line-height:1 !important;

  font-weight:700 !important;

  letter-spacing:.7px !important;

  color:#8794A8 !important;
}


/* =========================================================
   PROGRESS AREA
   ========================================================= */

#coverageCard .progress-track{
  position:relative !important;

  flex:1 !important;

  height:10px !important;

  background:#EEF1F6 !important;

  border-radius:999px !important;

  overflow:visible !important;

  box-shadow:
    inset 0 1px 2px rgba(10,46,93,.04) !important;
}


/* Progress itself */
#coverageCard .progress-fill{
  position:relative !important;

  height:100% !important;

  min-width:14px !important;

  border-radius:999px !important;

  background:linear-gradient(
    90deg,
    #FFB52E 0%,
    #FFC65A 100%
  ) !important;

  box-shadow:
    0 0 7px rgba(255,181,46,.38),
    0 0 14px rgba(255,181,46,.14) !important;

  transition:width .5s ease !important;
}


/* =========================================================
   GLOW / INDICATOR AT THE END OF THE PROGRESS
   ========================================================= */

#coverageCard .progress-fill::after{
  content:"";

  position:absolute;

  right:-4px;
  top:50%;

  width:14px;
  height:14px;

  transform:translateY(-50%);

  border-radius:50%;

  background:#FFB52E;

  border:3px solid #fff;

  box-shadow:
    0 0 0 3px rgba(255,181,46,.16),
    0 0 10px rgba(255,181,46,.35);
}


/* =========================================================
   0% / VERY LOW VALUE SAFETY
   ========================================================= */

#coverageCard .progress-fill[style*="width: 0%"],
#coverageCard .progress-fill[style*="width:0%"]{
  width:0 !important;

  min-width:0 !important;

  background:transparent !important;

  box-shadow:none !important;
}


/* =========================================================
   LITTLE 100% INDICATOR
   ========================================================= */

#coverageCard .progress-track::after{
  content:"100%";

  position:absolute;

  right:0;
  top:15px;

  font-size:8px;

  font-weight:700;

  color:#A0A9B8;

  letter-spacing:.2px;
}


/* =========================================================
   RESPONSIVE
   ========================================================= */

@media(max-width:600px){

  #coverageCard .coverage-row{
    gap:18px !important;
  }

  #coverageCard .coverage-pct{
    flex-basis:58px !important;

    font-size:28px !important;
  }

  #coverageCard .progress-track{
    height:9px !important;
  }

}
/* =========================================================
   EDIT MY PROFILE — HOME BUTTON STYLE
   ========================================================= */

.results-hero a[href*="profile"]{
  display:inline-flex !important;
  align-items:center !important;
  justify-content:center !important;

  width:auto !important;
  min-width:0 !important;
  height:38px !important;

  padding:0 18px !important;

  background:#FFB52E !important;
  color:#fff !important;

  border:1px solid #FFB52E !important;
  border-radius:22px !important;

  font-size:13px !important;
  font-weight:700 !important;

  text-decoration:none !important;

  box-shadow:none !important;

  transition:
    background .2s ease,
    color .2s ease,
    border-color .2s ease,
    transform .2s ease !important;
}


/* Remove the arrow and keep only the button text */
.results-hero a[href*="profile"]{
  font-size:0 !important;
}

.results-hero a[href*="profile"]::after{
  content:"Edit My Profile";

  font-size:13px !important;
  font-weight:700 !important;

  color:#fff !important;
}


/* Hover */
.results-hero a[href*="profile"]:hover{
  background:#fff !important;
  color:#FFB52E !important;

  border-color:#FFB52E !important;

  box-shadow:none !important;

  transform:translateY(-1px) !important;
}

.results-hero a[href*="profile"]:hover::after{
  color:#FFB52E !important;
}
/* =========================================================
   EDIT MY PROFILE — MATCH HOME BUTTON STYLE
   ========================================================= */

.edit-profile-btn{
  display:inline-flex !important;
  align-items:center !important;
  justify-content:center !important;

  width:auto !important;
  min-width:0 !important;
  height:38px !important;

  padding:0 18px !important;

  background:#FFB52E !important;
  color:#fff !important;

  border:1px solid #FFB52E !important;
  border-radius:999px !important;

  font-family:"Poppins",sans-serif !important;
  font-size:13px !important;
  font-weight:700 !important;

  text-decoration:none !important;

  box-shadow:none !important;

  gap:0 !important;

  transition:
    background .2s ease,
    color .2s ease,
    border-color .2s ease,
    transform .2s ease !important;
}


/* Remove the ← from the actual text */
.edit-profile-btn{
  font-size:0 !important;
}

.edit-profile-btn::after{
  content:"Edit My Profile";

  font-family:"Poppins",sans-serif !important;
  font-size:13px !important;
  font-weight:700 !important;

  color:#fff !important;
}


/* =========================================================
   HOVER
   White background + orange text
   ========================================================= */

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


/* =========================================================
   MOBILE
   ========================================================= */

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
   QOYN AI CAREER RESULTS — CREATIVE CONTENT DESIGN
   CSS ONLY
   ========================================================= */

/* =========================
   GENERAL PAGE RHYTHM
   ========================= */

.results-grid{
  display:flex !important;
  flex-direction:column !important;
  width:100% !important;
  gap:0 !important;
}

.results-col{
  display:contents !important;
}

.results-grid .rcard{
  position:relative !important;

  width:100% !important;
  max-width:none !important;

  background:transparent !important;
  border:none !important;
  border-radius:0 !important;
  box-shadow:none !important;

  padding:0 0 0 22px !important;
  margin:0 0 55px !important;
}


/* Small vertical creative accent */
.results-grid .rcard::before{
  content:"";
  position:absolute;

  left:0;
  top:2px;
  bottom:2px;

  width:3px;
  border-radius:999px;

  background:#E9EDF3;
}

#coverageCard::before{
  background:#FFB52E;
}

#whyCard::before{
  background:#2EAA67;
}

#gapCard::before{
  background:#7889E6;
}

#evidenceCard::before{
  background:#0A2E5D;
}

#nextStepCard::before{
  background:#FFB52E;
}


/* =========================
   PAGE HEADER
   ========================= */

.results-hero{
  position:relative !important;

  padding-top:26px !important;
  padding-bottom:20px !important;

  margin-bottom:32px !important;

  border-bottom:1px solid #E1E6ED !important;
}

.results-hero h1{
  margin:0 0 7px !important;

  font-size:30px !important;
  line-height:1.15 !important;

  letter-spacing:-.7px !important;
}

.results-hero p{
  max-width:760px !important;

  font-size:13.5px !important;
  line-height:1.7 !important;
}

.results-hero::after{
  width:70px !important;
  height:3px !important;
}


/* =========================
   SECTION TITLES
   ========================= */

#coverageCard > h3,
#whyCard > h3,
#gapCard > h3,
#evidenceCard > h3,
#nextStepCard > h3,
#sourcesCard > h3,

.results-grid .results-col:nth-child(2)
> .rcard:first-child > h3{

  position:relative !important;

  display:flex !important;
  align-items:center !important;

  width:max-content !important;
  max-width:100% !important;

  margin:0 0 25px !important;
  padding:0 0 10px !important;

  font-size:18px !important;
  line-height:1.25 !important;

  letter-spacing:-.2px !important;

  gap:10px !important;
}


/* Small yellow underline */
#coverageCard > h3::after,
#whyCard > h3::after,
#gapCard > h3::after,
#evidenceCard > h3::after,
#nextStepCard > h3::after,
#sourcesCard > h3::after,

.results-grid .results-col:nth-child(2)
> .rcard:first-child > h3::after{

  content:"";

  position:absolute;

  left:0;
  bottom:0;

  width:30px;
  height:3px;

  background:#FFB52E;

  border-radius:999px;
}


/* =========================
   SECTION ICONS
   ========================= */

#coverageCard > h3::before,
#whyCard > h3::before,
#gapCard > h3::before,
#evidenceCard > h3::before,
#nextStepCard > h3::before,
#sourcesCard > h3::before,

.results-grid .results-col:nth-child(2)
> .rcard:first-child > h3::before{

  display:inline-flex;

  align-items:center;
  justify-content:center;

  width:30px;
  height:30px;

  min-width:30px;

  border-radius:9px;

  background:#F3F6FC;

  font-size:13px;

  color:#0A2E5D;
}


/* Individual icons */

#coverageCard > h3::before{
  content:"◉";
  background:#FFF6E5;
  color:#D78A08;
}

#whyCard > h3::before{
  content:"✓";
  background:#EAF8F0;
  color:#1F9D55;
}

#gapCard > h3::before{
  content:"⌁";
  background:#EEF0FF;
  color:#6878D9;
}

#evidenceCard > h3::before{
  content:"♙";
  background:#EEF4FB;
  color:#0A2E5D;
}

#nextStepCard > h3::before{
  content:"→";
  background:#FFF6E5;
  color:#D78A08;
}

.results-grid .results-col:nth-child(2)
> .rcard:first-child > h3::before{
  content:"↗";
  background:#EEF4FB;
  color:#0A2E5D;
}

#sourcesCard > h3::before{
  content:"◈";
  background:#F1F3F7;
  color:#64748B;
}


/* =========================
   SKILL COVERAGE
   ========================= */

#coverageCard{
  padding-left:22px !important;
}

#coverageCard .coverage-row{
  display:grid !important;

  grid-template-columns:86px minmax(0,1fr) !important;

  align-items:center !important;

  gap:22px !important;

  width:100% !important;

  margin-top:5px !important;

  padding:14px 0 10px !important;
}


/* Percentage */

#coverageCard .coverage-pct{
  display:flex !important;

  flex-direction:column !important;
  justify-content:center !important;

  min-width:86px !important;

  font-size:35px !important;

  line-height:.95 !important;

  font-weight:900 !important;

  letter-spacing:-1.5px !important;

  color:#0A2E5D !important;
}

#coverageCard .coverage-pct::after{
  content:"SKILL MATCH" !important;

  margin-top:7px !important;

  font-size:8px !important;

  line-height:1 !important;

  letter-spacing:1px !important;

  color:#8794A8 !important;

  font-weight:700 !important;
}

html[dir="rtl"] #coverageCard .coverage-pct::after{
  content:"نسبة التطابق" !important;

  letter-spacing:0 !important;
}


/* Progress */

#coverageCard .bar-track{
  position:relative !important;

  height:14px !important;

  background:#F0F3F8 !important;

  border:1px solid #E6EAF1 !important;

  border-radius:999px !important;

  overflow:visible !important;
}

#coverageCard .bar-fill{
  height:100% !important;

  background:linear-gradient(
    90deg,
    #FFB52E,
    #FFD36D
  ) !important;

  border-radius:999px !important;

  box-shadow:
    0 3px 10px rgba(255,181,46,.20) !important;
}

#coverageCard .bar-fill::after{
  width:16px !important;
  height:16px !important;

  right:-5px !important;

  border:3px solid #fff !important;

  box-shadow:
    0 0 0 3px rgba(255,181,46,.13) !important;
}

#coverageCard .bar-track::before{
  content:"0%";

  position:absolute;

  left:0;
  top:20px;

  font-size:8px;

  font-weight:700;

  color:#A0A9B8;
}

#coverageCard .bar-track::after{
  content:"100%";

  position:absolute;

  right:0;
  top:20px;

  font-size:8px;

  font-weight:700;

  color:#A0A9B8;
}


/* =========================
   WHY THIS CAREER
   ========================= */

#whyCard{
  padding-left:22px !important;
}

#whyCard .reason-list{
  position:relative !important;

  margin:0 !important;

  padding:0 !important;
}

#whyCard .reason-list::before{
  content:"";

  position:absolute;

  left:8px;

  top:15px;
  bottom:15px;

  width:1px;

  background:#DCE8E1;
}

#whyCard .reason-list li{
  position:relative !important;

  display:flex !important;

  align-items:center !important;

  min-height:49px !important;

  padding:10px 12px 10px 38px !important;

  margin:0 !important;

  border-bottom:1px solid #EEF1F4 !important;

  border-radius:9px !important;

  font-size:13.5px !important;

  line-height:1.5 !important;

  transition:
    background .2s ease,
    transform .2s ease !important;
}

#whyCard .reason-list li:last-child{
  border-bottom:none !important;
}

#whyCard .reason-list li:hover{
  background:#FAFCFB !important;

  transform:translateX(3px) !important;
}

#whyCard .reason-list li::before{
  content:"✓" !important;

  position:absolute !important;

  left:0 !important;
  top:50% !important;

  transform:translateY(-50%) !important;

  display:flex !important;

  align-items:center !important;
  justify-content:center !important;

  width:18px !important;
  height:18px !important;

  border-radius:50% !important;

  background:#EAF8F0 !important;

  color:#1F9D55 !important;

  font-size:10px !important;

  z-index:2 !important;
}


/* =========================
   SKILL GAP
   ========================= */

#gapCard{
  padding-left:22px !important;
}

#gapCard .rcard-sub{
  max-width:850px !important;

  line-height:1.65 !important;

  margin-bottom:18px !important;
}


/* Top Missing Skills */

#gapCard > div[style*="margin-bottom"]{
  margin:20px 0 12px !important;

  color:#64748B !important;

  font-size:10px !important;

  font-weight:800 !important;

  text-transform:uppercase !important;

  letter-spacing:.8px !important;
}


/* Skill chips */

#gapCard .skill-chip{
  display:inline-block !important;

  padding:8px 12px !important;

  margin:0 7px 8px 0 !important;

  background:#F3F6FF !important;

  color:#0A2E5D !important;

  border:1px solid #E4E9F7 !important;

  border-radius:11px !important;

  font-size:11.5px !important;

  font-weight:600 !important;

  transition:
    background .2s ease,
    border-color .2s ease,
    transform .2s ease !important;
}

#gapCard .skill-chip:hover{
  background:#FFF8EA !important;

  border-color:#FFD37A !important;

  transform:translateY(-2px) !important;
}


/* AI summary */

#gapCard p.muted[style*="margin-top"]{
  position:relative !important;

  margin-top:18px !important;

  padding:13px 15px 13px 42px !important;

  background:#F8FAFD !important;

  border:1px solid #E9EDF3 !important;

  border-radius:12px !important;

  line-height:1.6 !important;
}

#gapCard p.muted[style*="margin-top"]::before{
  content:"✦";

  position:absolute;

  left:15px;
  top:13px;

  color:#FFB52E;

  font-weight:800;
}


/* =========================
   PROFILE EVIDENCE
   ========================= */

#evidenceCard{
  padding-left:22px !important;
}

#evidenceCard .evidence-row{
  padding:8px 0 !important;

  margin:0 !important;

  font-size:13px !important;
}

#evidenceCard > div[style*="margin:10px"]{
  display:flex !important;

  flex-wrap:wrap !important;

  gap:7px !important;

  margin:16px 0 !important;
}

#evidenceCard .skill-chip{
  margin:0 !important;

  padding:6px 10px !important;

  background:#F6F8FC !important;

  border:1px solid #E7ECF3 !important;

  color:#334155 !important;

  font-size:11px !important;
}

#evidenceCard .evidence-quality-box{
  position:relative !important;

  margin-top:16px !important;

  padding:14px 16px 14px 43px !important;

  background:#F8FAFD !important;

  border:1px solid #E8EDF3 !important;

  border-radius:13px !important;

  line-height:1.55 !important;
}

#evidenceCard .evidence-quality-box::before{
  content:"✓";

  position:absolute;

  left:14px;
  top:50%;

  transform:translateY(-50%);

  width:20px;
  height:20px;

  display:flex;

  align-items:center;
  justify-content:center;

  border-radius:50%;

  background:#EAF8F0;

  color:#1F9D55;

  font-size:11px;

  font-weight:800;
}


/* =========================
   TOP CAREER PATHS
   ========================= */

.results-grid .results-col:nth-child(2)
> .rcard:first-child{
  padding-left:22px !important;
}

.side-list{
  position:relative !important;

  margin:0 !important;
  padding:0 !important;
}

.side-item{
  position:relative !important;

  min-height:52px !important;

  padding:10px 12px !important;

  margin:0 0 5px !important;

  border:1px solid transparent !important;

  border-radius:12px !important;

  transition:
    background .2s ease,
    border-color .2s ease,
    transform .2s ease !important;
}

.side-item:hover{
  background:#FAFBFD !important;

  border-color:#E9EDF3 !important;

  transform:translateX(3px) !important;
}

.side-item.active{
  background:#F2F5FF !important;

  border-color:#E2E8FF !important;
}

.side-rank{
  display:inline-block !important;

  width:24px !important;

  color:#94A0B2 !important;
}

.side-role{
  color:#0A2E5D !important;
}

.side-score{
  min-width:34px !important;

  text-align:right !important;
}

/* Career path selection (writes user_selected_path) */
.side-item{ flex-wrap:wrap !important; }
.side-path-row{ flex-basis:100%; display:flex; justify-content:flex-end; margin-top:6px; }
.path-select-btn{
  font:inherit; font-size:12px; font-weight:700; color:var(--navy);
  background:#fff; border:1px solid var(--stroke); border-radius:999px;
  padding:4px 12px; cursor:pointer; transition:background .15s ease, border-color .15s ease;
}
.path-select-btn:hover{ background:#F2F5FF; border-color:#C9D4FF; }
.path-select-btn:disabled{ opacity:.6; cursor:default; }
.path-selected-badge{
  font-size:12px; font-weight:800; color:var(--green);
  background:rgba(31,157,85,.10); border-radius:999px; padding:4px 12px;
}
.path-footer:empty{ display:none; }
.path-footer{ margin-top:12px; padding-top:12px; border-top:1px solid var(--stroke2); font-size:13px; color:var(--textSoft); }
.path-footer strong{ color:var(--navy); }
.path-footer-cta{
  display:inline-block; margin-top:10px; padding:8px 16px; border-radius:999px;
  background:var(--navy); color:#fff; font-weight:700; font-size:13px; text-decoration:none;
}
.path-footer-cta:hover{ background:var(--navyHover); }
.path-select-status{ margin-top:8px; font-size:12.5px; color:var(--red); min-height:0; }


/* =========================
   NEXT STEP
   ========================= */

#nextStepCard{
  padding-left:22px !important;
}

#nextStepCard > p:first-of-type{
  display:inline-flex !important;

  align-items:center !important;

  margin:2px 0 9px !important;

  padding:9px 13px !important;

  background:#FFF7E8 !important;

  border:1px solid #FFE2A8 !important;

  border-radius:10px !important;

  color:#9A6500 !important;

  font-size:13px !important;
}

#nextStepCard > p:first-of-type::before{
  content:"LEARN NEXT";

  margin-right:9px;

  font-size:8px;

  font-weight:800;

  letter-spacing:.6px;

  color:#C98508;
}

#nextStepCard > p:nth-of-type(2){
  margin:3px 0 6px !important;

  color:#64748B !important;

  font-size:12px !important;
}

#nextStepCard > p:nth-of-type(3){
  max-width:850px !important;

  line-height:1.65 !important;
}


/* =========================
   SOURCES
   ========================= */

#sourcesCard{
  padding-left:22px !important;
}

#sourcesCard .source-item{
  padding:12px 0 !important;

  border-bottom:1px solid #EEF1F4 !important;
}

#sourcesCard .source-item strong{
  color:#0A2E5D !important;
}

#sourcesCard .source-item a{
  display:inline-block !important;

  margin-top:4px !important;

  color:#6B7A90 !important;

  font-size:11px !important;

  text-decoration:none !important;

  word-break:break-all !important;
}

#sourcesCard .source-item a:hover{
  color:#0A2E5D !important;

  text-decoration:underline !important;
}

#sourcesCard .market-note{
  margin-top:14px !important;

  padding:12px 14px !important;

  background:#F8FAFD !important;

  border-radius:11px !important;

  line-height:1.6 !important;
}


/* =========================
   MOBILE
   ========================= */

@media(max-width:700px){

  .results-grid .rcard{
    padding-left:16px !important;

    margin-bottom:42px !important;
  }

  .results-hero h1{
    font-size:25px !important;
  }

  #coverageCard .coverage-row{
    grid-template-columns:70px minmax(0,1fr) !important;

    gap:15px !important;
  }

  #coverageCard .coverage-pct{
    min-width:70px !important;

    font-size:29px !important;
  }

  #whyCard .reason-list li{
    font-size:12.5px !important;

    padding-left:34px !important;
  }

  #gapCard .skill-chip{
    font-size:10.5px !important;

    padding:7px 10px !important;
  }
}
  .lang-dropdown{position:relative;display:inline-flex;align-items:center;justify-content:center}
  .lang-switch{position:relative;width:86px;height:46px;border-radius:999px;background:linear-gradient(180deg,#f4f6fa 0%,#e9edf3 100%);border:1px solid rgba(8,42,94,.10);box-shadow:inset 0 2px 4px rgba(255,255,255,.75),0 8px 18px rgba(15,23,42,.06);display:flex;align-items:center;justify-content:space-between;padding:5px;overflow:hidden;direction:ltr;flex-shrink:0}
  .lang-switch-thumb{position:absolute;top:5px;left:5px;width:36px;height:36px;border-radius:50%;background:var(--navy);box-shadow:0 8px 18px rgba(8,42,94,.28),inset 0 1px 0 rgba(255,255,255,.20);transition:left .28s ease;z-index:1}
  .lang-switch.is-ar .lang-switch-thumb{left:45px}
  .lang-option{position:relative;z-index:2;width:36px;height:36px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-family:"Montserrat",sans-serif;font-size:14px;font-weight:800;letter-spacing:.2px;color:rgba(8,42,94,.42);transition:color .22s ease,transform .18s ease}
  .lang-option:hover{transform:scale(1.04)}
  .lang-option.active{color:#fff}
  @media (max-width:640px){.lang-switch{width:82px;height:44px}.lang-switch-thumb{width:34px;height:34px}.lang-switch.is-ar .lang-switch-thumb{left:43px}.lang-option{width:34px;height:34px;font-size:13px}}
  .qoyn-layout{direction:ltr}
  </style>
  <link rel="stylesheet" href="assets/css/sidebar-nav.css"/>
</head>
<body>
  <div class="qoyn-layout">

    <!-- LEFT: Sidebar — identical to index.php's, "AI Results" marked active -->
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


        <a class="sidebar-link active" href="student_ai_results.php">
          <span class="sidebar-icon">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <path d="M4 19V5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
              <path d="M4 19h16" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
              <path d="M7 15l3.2-3.4 2.6 2.4L18 8.5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </span>
          <span class="sidebar-text" data-i18n="sidebar_ai_results">AI Results</span>
        </a>


    

        <a class="sidebar-link" href="student_career_fit.php">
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

        
      </nav>
      <div class="sidebar-learn-card"><div class="sidebar-learn-icon">👑</div><b data-i18n="sidebar_learn_card4_title" data-i18n-html="true">Keep learning,<br>keep growing</b><p data-i18n="sidebar_learn_card4_desc">Complete courses, earn coins and unlock new opportunities.</p><a href="courses.php" data-i18n="student_ai_results_learn_more">Learn More →</a></div>
    </aside>

    <!-- RIGHT: Main -->
    <main class="qoyn-main">
      <div class="container">

        <div class="results-hero">
          <div>
            <div class="step" data-i18n="student_ai_results_step_label">Step 2 of 2</div>
            <h1 data-i18n="student_ai_results_title">Your AI Career Results</h1>
            <p data-i18n="student_ai_results_desc">Based on your real profile — skills, interests, projects, and experience — matched against role/skill data already in QOYN.</p>
          </div>
          <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap">
            <div class="lang-dropdown" id="langDropdown">
              <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
                <span class="lang-switch-thumb" id="langSwitchThumb"></span>
                <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
                <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
              </div>
            </div>
            <a href="index.php#buildAiProfile" class="edit-profile-btn" data-i18n="student_ai_results_edit_profile">← Edit My Profile</a>
          </div>
        </div>

        <div id="content">
          <div class="muted" data-i18n="student_ai_results_loading">Loading your results...</div>
        </div>

      </div>
    </main>
  </div>

<script>
const API = "/utbn-backend/api";
function esc(s){ return String(s ?? "").replace(/[&<>"']/g, m => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#039;"}[m])); }
async function fetchJSON(url, opts){ const r = await fetch(url, Object.assign({ credentials:"include" }, opts||{})); return r.json(); }
function tSafe(key, fallback){ return (typeof t === "function") ? t(key) : (fallback ?? key); }
function tFmt(key, vars, fallback){
  let s = tSafe(key, fallback);
  Object.keys(vars || {}).forEach(k => { s = s.replace(new RegExp("\\{" + k + "\\}", "g"), vars[k]); });
  return s;
}
// fit_label is a fixed 3-value backend enum (High/Moderate/Exploratory),
// never free-form student/DB text, so it's safe to translate by exact match.
function translateFitLabel(label){ return tSafe("fit_label_" + label, label); }

let DATA = null;
let activeRoleId = null;

function renderOverview(){
  const recs = DATA.recommendations;
  const best = recs.find(r => r.role_id == activeRoleId) || recs[0];

  document.getElementById("overviewCard").innerHTML = `
    <span class="fit-badge fit-${esc(best.fit_label)}">${esc(translateFitLabel(best.fit_label))} ${esc(tSafe("fit_suffix"))}</span>
    <div class="match-title">${esc(best.role_name)}</div>
    <p class="muted" style="margin:0">${esc(tFmt("student_ai_results_fit_desc", { v: best.algorithm_version }))}</p>
  `;

  document.getElementById("coverageCard").innerHTML = `
    <h3 class="rcard-title">${esc(tSafe("student_ai_results_skill_coverage_title"))}</h3>
    <p class="rcard-sub">${esc(tSafe("student_ai_results_skill_coverage_desc"))}</p>
    <div class="coverage-row">
      <div class="coverage-pct">${Math.round(best.match_score)}%</div>
      <div class="bar-track"><div class="bar-fill" style="width:${Math.min(100, best.match_score)}%"></div></div>
    </div>
  `;

  const reasons = [];
  if (best.reason) reasons.push(best.reason);
  reasons.push(tFmt("student_ai_results_interest_rank", { n: best.interest_rank }));
  reasons.push(tFmt("student_ai_results_evidence_rank", { n: best.evidence_rank }));
  reasons.push(tFmt("student_ai_results_learning_rank", { n: best.learning_rank }));
  reasons.push(tFmt("student_ai_results_academic_fit", { v: esc(best.education_fit_label) }));
  document.getElementById("whyCard").innerHTML = `
    <h3 class="rcard-title">${esc(tSafe("student_ai_results_why_title"))}</h3>
    <ul class="reason-list">${reasons.map(r => `<li>${esc(r)}</li>`).join("")}</ul>
  `;

  const gap = DATA.skill_gaps.find(g => g.role_id == best.role_id);
  document.getElementById("gapCard").innerHTML = gap ? `
    <h3 class="rcard-title">${esc(tSafe("student_ai_results_skill_gap_title"))}</h3>
    <p class="rcard-sub">${esc(tFmt("student_ai_results_skill_gap_desc", { n: gap.missing_skills.length, role: esc(best.role_name) }))}</p>
    <div style="margin-bottom:4px"><strong style="font-size:13px;color:var(--text)">${esc(tSafe("student_ai_results_top_missing_skills"))}</strong></div>
    <div>${gap.missing_skills.slice(0, 12).map(m => `<span class="skill-chip">${esc(m.skill_name)}</span>`).join("") || `<span class="muted">${esc(tSafe("student_ai_results_no_gaps"))}</span>`}</div>
    ${gap.ai_summary ? `<p class="muted" style="margin-top:12px">${esc(gap.ai_summary)}</p>` : ""}
  ` : `<h3 class="rcard-title">${esc(tSafe("student_ai_results_skill_gap_title"))}</h3><p class="muted">${esc(tSafe("student_ai_results_skill_gap_unavailable"))}</p>`;
}

// "Top Career Paths" is where the student picks their career path
// (user_selected_path, via the existing set_selected_path.php). This is
// the learning path that gates Career Fit — not Career Interests.
function selectedPathId(){ return DATA.selected_path ? Number(DATA.selected_path.path_id) : null; }

function renderTopList(){
  const recs = DATA.recommendations;
  const selId = selectedPathId();
  document.getElementById("topList").innerHTML = recs.map((r, i) => {
    const pathId = r.path_id ? Number(r.path_id) : null;
    const pathCtl = !pathId ? "" : (pathId === selId
      ? `<span class="path-selected-badge">${esc(tSafe("student_ai_results_path_selected"))}</span>`
      : `<button type="button" class="path-select-btn" data-path-id="${pathId}">${esc(tSafe("student_ai_results_select_path"))}</button>`);
    return `
    <li class="side-item${r.role_id==activeRoleId?' active':''}" data-role-id="${r.role_id}">
      <span><span class="side-rank">${i+1}.</span><span class="side-role">${esc(r.role_name)}</span><span class="side-fit fit-${esc(r.fit_label)}">${esc(translateFitLabel(r.fit_label))}</span></span>
      <span class="side-score">${Math.round(r.match_score)}%</span>
      ${pathCtl ? `<div class="side-path-row">${pathCtl}</div>` : ""}
    </li>`;
  }).join("");
  document.querySelectorAll(".side-item").forEach(el => el.addEventListener("click", () => {
    activeRoleId = parseInt(el.dataset.roleId);
    renderOverview();
    renderTopList();
  }));
  document.querySelectorAll(".path-select-btn").forEach(btn => btn.addEventListener("click", (e) => {
    e.stopPropagation(); // selecting a path doesn't also switch the overview
    selectCareerPath(Number(btn.dataset.pathId), btn);
  }));
  renderPathFooter();
}

function renderPathFooter(){
  const el = document.getElementById("pathFooter");
  if(!el) return;
  const selId = selectedPathId();
  if(!selId){ el.innerHTML = ""; return; }
  const rec = DATA.recommendations.find(r => Number(r.path_id) === selId);
  const name = rec ? rec.role_name : (DATA.selected_path.title || "");
  el.innerHTML = `
    <div>${esc(tSafe("student_ai_results_your_path"))} <strong>${esc(name)}</strong></div>
    <a class="path-footer-cta" href="student_career_fit.php">${esc(tSafe("student_ai_results_view_career_fit"))}</a>
  `;
}

async function selectCareerPath(pathId, btn){
  const statusEl = document.getElementById("pathSelectStatus");
  statusEl.textContent = "";
  btn.disabled = true;
  btn.textContent = tSafe("saving");
  let res = null;
  try {
    res = await fetchJSON(`${API}/set_selected_path.php`, {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
      body: JSON.stringify({ path_id: pathId })
    });
  } catch(e) { res = null; }
  if(!res || !res.ok){
    statusEl.textContent = tSafe("student_ai_results_path_save_failed");
    renderTopList();
    return;
  }
  const rec = DATA.recommendations.find(r => Number(r.path_id) === pathId);
  DATA.selected_path = { path_id: pathId, role_key: rec ? rec.role_key : null, title: null };
  renderTopList();
}

function renderProfileEvidence(){
  const p = DATA.profile;
  const skills = (p.skills || []).map(s => `<span class="skill-chip">${esc(s.skill_name)} (${esc(s.self_reported_level)})</span>`).join("");
  const interests = (p.interests || []).map(i => esc(i.role_name)).join(", ") || tSafe("student_ai_results_none_selected");
  const projectsCount = (p.projects || []).length;
  const expCount = (p.experiences || []).length;
  const entryWord = tSafe(expCount === 1 ? "student_ai_results_entry_singular" : "student_ai_results_entry_plural");

  document.getElementById("evidenceCard").innerHTML = `
    <h3 class="rcard-title">${esc(tSafe("student_ai_results_evidence_title"))}</h3>
    <p class="evidence-row"><strong>${esc(tSafe("student_ai_results_major_label"))}</strong> ${esc(p.intake ? p.intake.major_text : "—")} &middot; <strong>${esc(tSafe("student_ai_results_status_label"))}</strong> ${esc(p.intake ? p.intake.status : "—")}</p>
    <p class="evidence-row"><strong>${esc(tSafe("student_ai_results_top_interests_label"))}</strong> ${interests}</p>
    <div style="margin:10px 0">${skills || `<span class="muted">${esc(tSafe("student_ai_results_no_skills"))}</span>`}</div>
    <p class="evidence-row" style="margin-bottom:0">${esc(tFmt("student_ai_results_projects_and_experiences", { p: projectsCount, e: expCount, entryWord }))}</p>
    <div class="evidence-quality-box"><strong>${esc(tSafe("student_ai_results_evidence_quality_label"))}</strong> ${esc(DATA.evidence_quality)}</div>
  `;
}

function renderNextStep(){
  const ns = DATA.next_step;
  document.getElementById("nextStepCard").innerHTML = ns ? `
    <h3 class="rcard-title">${esc(tSafe("student_ai_results_next_step_title"))}</h3>
    <p style="margin:0 0 4px;font-weight:700">${esc(ns.focus_skill || tSafe("student_ai_results_na"))}</p>
    <p class="muted" style="margin:0 0 4px">${esc(tFmt("student_ai_results_for_role_prefix", { role: esc(ns.role_name) }))}</p>
    <p class="muted" style="margin:0">${esc(ns.reason)}</p>
  ` : `<h3 class="rcard-title">${esc(tSafe("student_ai_results_next_step_title"))}</h3><p class="muted">${esc(tSafe("student_ai_results_next_step_none"))}</p>`;
}

function renderSources(){
  const sources = DATA.sources || [];
  document.getElementById("sourcesCard").innerHTML = `
    <h3 class="rcard-title">${esc(tSafe("student_ai_results_sources_title"))}</h3>
    ${sources.map(s => `
      <div class="source-item">
        <strong>${esc(s.source_name)}</strong> ${s.source_version ? `<span class="muted">(v${esc(s.source_version)})</span>` : ""}<br>
        ${s.reference_url ? `<a href="${esc(s.reference_url)}" target="_blank" rel="noopener">${esc(s.reference_url)}</a>` : ""}
      </div>
    `).join("") || `<p class="muted">${esc(tSafe("student_ai_results_no_sources"))}</p>`}
    <p class="market-note">${esc(tSafe("student_ai_results_market_note"))}</p>
  `;
}

let LAST_RESULTS_OK = false;
async function init(){
  const j = await fetchJSON(`${API}/student_recommendations_get.php`);
  if (!j.ok || !j.recommendations || !j.recommendations.length) {
    document.getElementById("content").innerHTML = `
      <div class="rcard empty-state">
        <h2>${esc(tSafe("student_ai_results_empty_title"))}</h2>
        <p class="muted">${esc(tSafe("student_ai_results_empty_desc"))}</p>
        <a href="index.php#buildAiProfile">${esc(tSafe("student_ai_results_build_profile_cta"))}</a>
      </div>
    `;
    return;
  }
  LAST_RESULTS_OK = true;

  DATA = j;
  activeRoleId = j.recommendations[0].role_id;

  document.getElementById("content").innerHTML = `
    <div class="results-grid">
      <div class="results-col">
        <div class="rcard" id="overviewCard"></div>
        <div class="rcard" id="coverageCard"></div>
        <div class="rcard" id="whyCard"></div>
        <div class="rcard" id="gapCard"></div>
        <div class="rcard" id="evidenceCard"></div>
      </div>
      <div class="results-col">
        <div class="rcard">
          <h3 class="rcard-title" data-i18n="student_ai_results_top_paths_title">Top Career Paths</h3>
          <ul class="side-list" id="topList"></ul>
          <div class="path-select-status" id="pathSelectStatus" role="status"></div>
          <div class="path-footer" id="pathFooter"></div>
        </div>
        <div class="rcard" id="nextStepCard"></div>
        <div class="rcard" id="sourcesCard"></div>
      </div>
    </div>
  `;

  renderOverview();
  renderTopList();
  renderProfileEvidence();
  renderNextStep();
  renderSources();
}
init();
document.addEventListener("languageChanged", () => { if (LAST_RESULTS_OK) init(); });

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
