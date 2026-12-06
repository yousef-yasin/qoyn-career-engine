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
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title data-i18n="phase2_project_page_title">Phase 2 - Project</title>
  <link rel="stylesheet" href="assets/css/style.css"/>
  <script src="assets/js/i18n.js"></script>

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
      --line:rgba(0,0,0,.08);
      --shadow: 0 10px 30px rgba(0,0,0,.08);
      --r: 18px;
      --container: 1200px;
      --homeLight:#EAF3FF;
    }

    *{box-sizing:border-box}

    html{scroll-behavior:smooth}

    body{
      margin:0;
      background: linear-gradient(135deg, #f4f6f9 0%, #e9edf3 100%);
      color: var(--text);
      font-family:"Poppins", system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
      direction: ltr;
      text-align: left;
    }

    .wrap{
      max-width:1200px;
      margin:0 auto;
      padding:18px;
      direction: ltr;
    }

    h1,h2,h3,b{
      font-family:"Montserrat", sans-serif;
    }

    .card{
      background: var(--card);
      border:1px solid var(--line);
      border-radius: 18px;
      padding:14px;
      margin-top:12px;
      box-shadow: var(--shadow);
    }

    #submitBox,
    #resultBox{
      background: transparent !important;
      border: none !important;
      box-shadow: none !important;
      border-radius: 0 !important;
      padding: 0 !important;
      margin: 0 auto 18px !important;
      max-width: 1100px;
    }

    #submitBox h3,
    #resultBox h3,
    .project-bottom-boxes h3{
      color: var(--navy);
      font-family:"Montserrat", sans-serif;
      font-weight:800;
      font-size: 30px;
      margin: 0 0 18px 0;
    }

    #submitBox label,
    #resultBox label{
      color: var(--navy) !important;
      font-weight: 700;
    }

    #submitBox .muted,
    #resultBox .muted{
      color: rgba(10,46,93,.82) !important;
    }

    #submitBox input,
    #submitBox textarea{
      border-radius: 16px;
      border: 1px solid rgba(10,46,93,.16);
      background: rgba(255,255,255,.78);
      padding: 14px 16px;
      font-size: 14px;
    }

    #submitBox input:focus,
    #submitBox textarea:focus{
      border-color: rgba(10,46,93,.35);
      box-shadow: 0 0 0 4px rgba(10,46,93,.08);
    }

    #submitBox .btn-primary{
      margin-top: 16px !important;
    }

    @media(max-width:900px){
      .project-bottom-boxes{
        padding: 30px 18px 28px;
      }

      #submitBox h3,
      #resultBox h3,
      .project-bottom-boxes h3{
        font-size: 24px;
      }
    }

    .milestone{
      margin-top:10px;
      padding:12px;
      border-radius:14px;
      border:1px solid var(--line);
      background: rgba(10,46,93,.02);
    }

    textarea,input{
      width:100%;
      border-radius:12px;
      border:1px solid rgba(0,0,0,.12);
      background:#fff;
      color:#111;
      padding:10px;
      outline:none;
      font-family:"Poppins", system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
    }

    textarea{min-height:120px}

    textarea:focus,input:focus{
      border-color: rgba(10,46,93,.35);
      box-shadow: 0 0 0 4px rgba(10,46,93,.08);
    }

    .btn{
      cursor:pointer;
      border:none;
      border-radius:14px;
      padding:10px 14px;
      font-weight:800;
      font-family:"Montserrat", sans-serif;
      letter-spacing:.2px;
    }

    .btn-primary{
      background: var(--navy);
      color:#fff;
      box-shadow: 0 14px 28px rgba(0,0,0,.12);
      transition: transform .18s ease, box-shadow .18s ease, background .18s ease;
    }

    .btn-primary:hover{
      transform: translateY(-1px);
      background: var(--navyHover);
      box-shadow: 0 20px 42px rgba(0,0,0,.16);
    }

    .muted{
      color: var(--muted);
      opacity:1;
      font-size:.95em;
    }

    .row{
      display:flex;
      gap:10px;
      flex-wrap:wrap;
      direction: ltr;
    }

    .pill{
      display:inline-flex;
      align-items:center;
      justify-content:center;
      padding:10px 16px;
      border-radius:999px;
      border:1px solid rgba(10,46,93,.18);
      background: rgba(10,46,93,.06);
      color: var(--navy);
      font-weight:900;
      font-family:"Montserrat", sans-serif;
    }

    .ok{color:#0F9D58}
    .bad{color:#D93025}

    ul{
      margin:8px 0 0 0;
      padding-left:18px;
      padding-right:0;
    }

    .grid2{
      display:grid;
      grid-template-columns:1fr 1fr;
      gap:10px;
    }

    .sep{
      height:1px;
      background: var(--line);
      margin:12px 0;
    }

    pre{
      white-space:pre-wrap;
      margin:8px 0 0 0;
    }

    .small{font-size:.9em}

    @media(max-width:800px){
      .grid2{grid-template-columns:1fr}
    }

    /* ===== HERO SECTION: full viewport height ===== */
    .phase2-home{
      min-height:100vh;
      background: var(--homeLight);
      display:flex;
      align-items:center;
    }

    .phase2-home-inner{
      width: 100%;
      max-width: none;
      margin: 0;
      padding: 50px 76px;
      display:grid;
      grid-template-columns: .95fr 1.05fr;
      gap: 54px;
      align-items:center;
      direction:ltr;
    }

    .phase2-home-visual{
      display:flex;
      justify-content:flex-start;
      align-items:center;
      overflow:visible;
    }

    .phase2-visual-wrap{
      position:relative;
      width:min(100%, 560px);
      min-height:560px;
      display:flex;
      align-items:flex-end;
      justify-content:center;
      overflow:visible;
    }

    .phase2-visual-wrap .shape{
      position:absolute;
      border-radius:18px;
      transform: skewX(-24deg) rotate(-6deg);
      box-shadow: var(--shadow);
    }

    .phase2-visual-wrap .shape-yellow{
      width: 220px;
      height: 300px;
      left: 190px;
      top: 180px;
      background: var(--yellow);
      z-index: 1;
    }

    .phase2-visual-wrap .shape-navy{
      width: 270px;
      height: 330px;
      left: 90px;
      top: 110px;
      background: var(--navy);
      z-index: 2;
    }

    .person-frame{
      overflow: visible;
      display:block;
      position: relative;
    }

    .person-young{
      position:absolute;
      left: -200px;
      bottom: 0;
      width: 350px;
      max-width:none;
      height:auto;
      object-fit:contain;
      z-index: 3;
      pointer-events:none;
    }

    .phase2-home-content{
      text-align:left;
    }

    /* ===== HERO TITLE: 2-line layout fix ===== */
    .phase2-home-title{
      margin:0 0 18px 0;
      font-family:"Montserrat", sans-serif;
      font-size:56px;
      line-height:1.08;
      font-weight:800;
      letter-spacing:-.6px;
      color:#111;
    }

    .phase2-home-title .yellow{
      color: var(--yellow);
      display:inline-block;
    }

    .phase2-home-title .navy{
      color: var(--navy);
      display:block;
      white-space: nowrap;
    }

    .phase2-home-text{
      margin:0;
      max-width:640px;
      font-size:15.5px;
      line-height:1.9;
      color:#111;
    }

    @media(max-width:980px){
      .phase2-home-inner{
        grid-template-columns: 1fr;
        gap: 30px;
        padding: 32px 22px;
      }

      .phase2-home-visual{
        justify-content:center;
        order:2;
        overflow:visible;
      }

      .phase2-home-content{
        order:1;
      }

      .phase2-home-title{
        font-size:40px;
      }

      .phase2-visual-wrap{
        width:min(100%, 470px);
        min-height:470px;
        overflow:visible;
      }

      .phase2-visual-wrap .shape-navy{
        width: 220px;
        height: 285px;
        left: 78px;
        top: 100px;
      }

      .phase2-visual-wrap .shape-yellow{
        width: 180px;
        height: 235px;
        left: 155px;
        top: 205px;
      }

      .person-young{
        width: 300px;
        left: -8px;
        bottom: 0;
      }
    }

    .overlay-image{
      position: absolute;
      top: -30px;
      left: 20px;
      width: 465px;
      height: auto;
      z-index: 5;
      object-fit: contain;
      pointer-events: none;
    }

    .coins-badge{
      position: absolute;
      top: 320px;
      right: 50px;
      display: flex;
      align-items: center;
      gap: 6px;
      padding: 8px 14px;
      border-radius: 999px;
      background: linear-gradient(
        90deg,
        rgba(255,255,255,0.45),
        rgba(112, 144, 175, 0.35)
      );
      backdrop-filter: blur(12px);
      border: 1px solid rgba(255,255,255,.4);
      box-shadow: 0 8px 20px rgba(0,0,0,.12);
      z-index: 6;
    }

    .coin-img{
      width: 35px;
      height: 35px;
      right: -10px;
      object-fit: contain;
      flex: 0 0 42px;
    }

    .coins-badge-text{
      display: flex;
      flex-direction: column;
      align-items: flex-start;
      line-height: 1;
    }

    .coins-value{
      font-family: "Montserrat", sans-serif;
      font-weight: 900;
      font-size: 18px;
      color: #ffffff;
      letter-spacing: -.4px;
      text-shadow: 0 2px 8px rgba(0,0,0,.18);
    }

    .coins-label{
      font-family: "Poppins", sans-serif;
      font-weight: 600;
      font-size: 12px;
      margin-top: 2px;
      color: rgba(255,255,255,.95);
      text-shadow: 0 2px 8px rgba(0,0,0,.14);
    }

    .project-badge{
      position: absolute;
      top: 80px;
      right: 320px;
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 8px 14px;
      border-radius: 999px;
      background: linear-gradient(
        90deg,
        rgba(191, 209, 236, 0.45),
        rgba(66, 112, 161, 0.35)
      );
      backdrop-filter: blur(12px);
      -webkit-backdrop-filter: blur(12px);
      border: 1px solid rgba(255,255,255,.4);
      box-shadow: 0 8px 20px rgba(0,0,0,.12);
      z-index: 6;
    }

    .project-main-icon{
      width: 40px;
      height: auto;
      max-height: 40px;
      object-fit: contain;
      flex: 0 0 40px;
    }

    .project-badge-text{
      display: flex;
      flex-direction: column;
      align-items: flex-start;
      line-height: 1;
    }

    .project-value{
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-family: "Montserrat", sans-serif;
      font-weight: 900;
      font-size: 16px;
      color: #fff;
      letter-spacing: -.3px;
      text-shadow: 0 2px 8px rgba(0,0,0,.12);
      white-space: nowrap;
    }

    .project-inline-icon{
      width: 28px;
      height: 28px;
      object-fit: contain;
      display: inline-block;
    }

    .phase2-divider{
      width:100%;
      height:8px;
      background: transparent;
    }

    .project-intro{
      position: relative;
      width: 100%;
      margin: 0;
      border-radius: 0;
      background: linear-gradient(135deg, #f8fafc 0%, #eef3f9 100%);
      padding: 58px 80px 50px;
      min-height: 52vh;
      display: flex;
      align-items: center;
      overflow: hidden;
    }

    .project-intro::before{
      content: "";
      position: absolute;
      top: -120px;
      right: -80px;
      width: 320px;
      height: 320px;
      border-radius: 50%;
      background: radial-gradient(circle, rgba(255,194,74,.20), transparent 68%);
      pointer-events: none;
    }

    .project-intro::after{
      content: "";
      position: absolute;
      left: -100px;
      bottom: -120px;
      width: 260px;
      height: 260px;
      border-radius: 50%;
      background: radial-gradient(circle, rgba(10,46,93,.10), transparent 70%);
      pointer-events: none;
    }

    .project-intro-layout{
      position: relative;
      z-index: 1;
      width: 100%;
      max-width: 1380px;
      margin: 0 auto;
      display: grid;
      grid-template-columns: 1.3fr .75fr;
      gap: 48px;
      align-items: start;
    }

    .project-copy-side{
      text-align: left;
      direction: ltr;
      padding-top: 6px;
    }

    .pageHero{
      text-align:left;
      padding: 0;
      margin: 0 0 14px 0;
    }

    .pageHero h1{
      margin:0;
      font-family:"Montserrat", sans-serif;
      font-weight:900;
      font-size:64px;
      line-height:1.03;
      color:#111;
      letter-spacing:-1px;
    }

    .pageHero h1 .navy{
      color:var(--navy);
    }

    .project-main-title{
      margin: 8px 0 16px 0;
      font-family:"Montserrat", sans-serif;
      font-weight:800;
      font-size:30px;
      line-height:1.18;
      color: var(--navy);
      letter-spacing:-.4px;
      text-align:left;
      max-width: 760px;
    }

    .project-main-desc{
      margin:0;
      max-width: 760px;
      font-size:18px;
      line-height:1.9;
      color:#243142;
      text-align:left;
    }

    .project-status-inline{
      margin: 14px 0 0 0;
      min-height: 24px;
      font-size: 14px;
      color: rgba(10,46,93,.72);
      text-align:left;
    }

    .project-meta-side{
      display:flex;
      justify-content:flex-end;
      align-items:flex-start;
    }

    #projectBox{
      width:100%;
      background: transparent !important;
      border: none !important;
      box-shadow: none !important;
      padding: 0 !important;
      margin: 0 !important;
    }

    .project-meta-layout{
      display:grid;
      grid-template-columns: 1fr 1fr;
      gap: 18px;
      align-items:start;
      width: 100%;
    }

    .project-meta-col,
    .project-stack-col{
      display:flex;
      flex-direction:column;
      gap:14px;
      align-items:stretch;
    }

    .project-meta-col .pill,
    .project-stack-col .pill,
    #pStack.stack-pills-vertical .pill{
      min-width: 100%;
    }

    .pill{
      display:flex;
      align-items:center;
      justify-content:center;
      min-height: 48px;
      padding: 14px 18px;
      border-radius: 18px;
      border: 1px solid rgba(10,46,93,.12);
      background: rgba(255,255,255,.72);
      backdrop-filter: blur(8px);
      color: var(--navy);
      font-weight:800;
      font-family:"Montserrat", sans-serif;
      font-size: 16px;
      text-align:center;
      box-shadow: 0 10px 24px rgba(10,46,93,.06);
      transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }

    .pill:hover{
      transform: translateY(-2px);
      box-shadow: 0 16px 30px rgba(10,46,93,.10);
      border-color: rgba(10,46,93,.22);
    }

    .stack-title-pill{
      background: var(--navy) !important;
      color: #fff !important;
      border-color: var(--navy) !important;
      box-shadow: 0 14px 30px rgba(10,46,93,.18);
    }

    #pStack.stack-pills-vertical{
      display:flex;
      flex-direction:column;
      gap:14px;
      align-items:stretch;
    }

    @media(max-width:1100px){
      .project-intro-layout{
        grid-template-columns: 1fr;
        gap: 28px;
      }

      .project-meta-side{
        justify-content:flex-start;
      }

      .pageHero h1{
        font-size:48px;
      }

      .project-main-title{
        font-size:25px;
      }
    }

    @media(max-width:700px){
      .project-intro{
        padding: 36px 20px 34px;
      }

      .pageHero h1{
        font-size:36px;
      }

      .project-main-title{
        font-size:22px;
      }

      .project-main-desc{
        font-size:16px;
        line-height:1.8;
      }

      .project-meta-layout{
        grid-template-columns: 1fr;
      }
    }

    .project-shell{
      width:100%;
      max-width:none;
      margin: 0;
      padding: 8px 0 0;
      background: transparent;
    }

    .project-meta .pill,
    .project-stack-row .pill{
      min-height: 44px;
      display:inline-flex;
      align-items:center;
      justify-content:center;
      padding: 10px 16px;
      border-radius:999px;
      border:1px solid rgba(10,46,93,.18);
      background: rgba(10,46,93,.06);
      color: var(--navy);
      font-weight:900;
      font-family:"Montserrat", sans-serif;
      box-shadow: none;
    }

    .stack-title-pill{
      background: rgba(10,46,93,.14) !important;
      color: var(--navy) !important;
    }

    /* ===== FIX 2: FEATURE GRID - centered, 3 equal boxes, bigger ===== */
    .project-feature-grid{
      margin-top: 34px;
      width:100%;
      max-width:none;
      display:flex;
      flex-direction: row;
      justify-content: center;
      align-items: stretch;
      gap: 22px;
      padding: 0 40px;
      background: transparent;
    }

    .project-feature-box{
      position: relative;
      padding: 28px 24px 24px;
      min-height: 240px;
      width: calc(33.333% - 16px);
      max-width: 420px;
      flex: 1 1 0;
      background: #ffffff;
      color: #111;
      text-align: left;
      display: flex;
      flex-direction: column;
      justify-content: flex-start;
      border-radius: 22px;
      border: 1px solid rgba(10,46,93,.08);
      box-shadow: 0 12px 30px rgba(10,46,93,.08);
      overflow: hidden;
      transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease;
    }

    .project-feature-box:hover{
      transform: translateY(-6px);
      box-shadow: 0 18px 40px rgba(10,46,93,.14);
      border-color: rgba(10,46,93,.16);
    }

    .project-feature-box::before{
      content:"";
      position:absolute;
      top:0;
      left:0;
      right:0;
      height:8px;
      border-radius: 22px 22px 0 0;
    }

    .project-feature-box.navy:first-child::before{
      background: linear-gradient(90deg, #0A2E5D, #1E4E8C);
    }

    .project-feature-box.black::before{
      background: linear-gradient(90deg, #B8C7DB, #D9E3F0);
    }

    .project-feature-box.navy:last-child::before{
      background: linear-gradient(90deg, #F2C66D, #FFE2A8);
    }

    .project-feature-title{
      margin: 8px 0 12px 0;
      font-family:"Montserrat", sans-serif;
      font-weight: 800;
      font-size: 18px;
      line-height: 1.2;
      color: #0A2E5D !important;
      letter-spacing: -.2px;
      text-align: left;
    }

    .project-feature-content,
    .project-feature-content .muted,
    .project-feature-content .small,
    .project-feature-box.black .project-feature-content,
    .project-feature-box.black .muted,
    .project-feature-box.black .small{
      color: #1A1A1A !important;
      font-family:"Poppins", sans-serif;
      font-size: 13px;
      line-height: 1.65;
      text-align: left;
    }

    .project-feature-content ul{
      list-style: none;
      padding: 0;
      margin: 0;
    }

    .project-feature-content li{
      position: relative;
      padding-left: 16px;
      margin: 6px 0;
      line-height: 1.5;
    }

    .project-feature-content li::before{
      content: "•";
      position: absolute;
      left: 0;
      top: 0;
      color: #0A2E5D;
      font-size: 16px;
      line-height: 1.2;
    }

    .project-feature-box::after{
      content:"";
      position:absolute;
      width:100px;
      height:100px;
      right:-25px;
      bottom:-25px;
      border-radius:50%;
      background: rgba(10,46,93,.04);
      pointer-events:none;
    }

    .project-feature-box.black::after{
      background: rgba(185,199,219,.20);
    }

    .project-feature-box.navy:last-child::after{
      background: rgba(242,198,109,.16);
    }

    @media(max-width:1100px){
      .project-feature-grid{
        flex-wrap: wrap;
        gap: 16px;
        padding: 0 18px;
      }
      .project-feature-box{
        width: calc(50% - 10px);
        max-width: none;
      }
    }

    @media(max-width:600px){
      .project-feature-grid{
        flex-direction: column;
        gap: 14px;
        padding: 0 14px;
      }
      .project-feature-box{
        width: 100%;
        max-width: none;
        min-height: auto;
      }

      .project-feature-title{
        font-size: 17px;
      }
    }

    /* ===== MILESTONES: full width, no yellow line ===== */
    .milestones-section{
      background: transparent;
      margin-top: 34px;
      padding: 8px 0 6px;
      width: 100%;
    }

    .milestones-head{
      text-align:center;
      margin-bottom: 22px;
    }

    .milestones-head h3{
      margin:0 0 8px 0;
      font-family:"Montserrat", sans-serif;
      font-weight:800;
      font-size: 34px;
      color: var(--navy);
      letter-spacing:-.4px;
    }

    .milestones-head .muted{
      font-size:14px;
    }

    /* FIX 3: Milestones section full width + 4 columns */
    #milestones{
      width:100%;
      max-width:none;
      margin:0;
      padding:0 40px;
      display:grid;
      grid-template-columns: repeat(4, 1fr);
      gap:18px;
      align-items:stretch;
    }

    .milestone{
      margin-top: 0;
      padding:14px;
      border-radius:14px;
      position: relative;
      overflow: hidden;
      background: linear-gradient(135deg, #ffffff 0%, #f1f4f9 100%);
      backdrop-filter: blur(10px);
      border: 1px solid rgba(0,0,0,0.08);
      box-shadow: 0 10px 30px rgba(0,0,0,.06);
      min-height: 160px;
    }

    .milestone::before{
      content: "";
      position: absolute;
      inset: 0;
      border-radius:14px;
      background: radial-gradient(circle at top right, rgba(255,200,100,0.15), transparent 60%);
      pointer-events: none;
    }

    @media(max-width:1200px){
      #milestones{
        grid-template-columns: repeat(3, 1fr);
      }
    }

    @media(max-width:900px){
      #milestones{
        grid-template-columns: repeat(2, 1fr);
        padding: 0 18px;
      }
    }

    @media(max-width:600px){
      #milestones{
        grid-template-columns: 1fr;
        padding: 0 14px;
      }
    }

    .milestone .row{
      justify-content: space-between;
      align-items: center;
      gap: 10px;
    }

    .milestone ul{
      margin: 8px 0 0 0;
      padding-left: 18px;
    }

    .milestone b{
      line-height: 1.4;
    }

    /* ===== SUBMIT SECTION: full viewport, themed background ===== */
    .project-bottom-boxes{
      max-width: none;
      width: 100%;
      margin: 0;
      padding: 0;
      background: transparent;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      position: relative;
      overflow: hidden;
    }

    .project-bottom-boxes::before{
      content: "";
      position: absolute;
      inset: 0;
      background: linear-gradient(135deg, #edf4ff 0%, #f8fafc 40%, #e9f0fb 100%);
      z-index: 0;
    }

    .project-bottom-boxes::after{
      content: "";
      position: absolute;
      top: -100px;
      right: -120px;
      width: 380px;
      height: 380px;
      border-radius: 50%;
      background: radial-gradient(circle, rgba(255,194,74,.18), transparent 68%);
      pointer-events: none;
      z-index: 0;
    }

    .project-bottom-boxes-decor{
      position: absolute;
      left: -90px;
      bottom: -110px;
      width: 300px;
      height: 300px;
      border-radius: 50%;
      background: radial-gradient(circle, rgba(10,46,93,.09), transparent 68%);
      pointer-events: none;
      z-index: 0;
    }

    .project-bottom-boxes-decor2{
      position: absolute;
      left: 50%;
      top: 40px;
      transform: translateX(-50%);
      width: 180px;
      height: 180px;
      border-radius: 50%;
      background: radial-gradient(circle, rgba(10,46,93,.05), transparent 70%);
      pointer-events: none;
      z-index: 0;
    }

    .project-bottom-boxes-inner{
      position: relative;
      z-index: 1;
      width: 100%;
      max-width: 900px;
      margin: 0 auto;
      padding: 60px 40px;
    }

    @media(max-width:900px){
      .project-bottom-boxes{
        min-height: auto;
        padding: 0;
      }
      .project-bottom-boxes-inner{
        padding: 40px 20px;
      }
      #submitBox h3,
      #resultBox h3{
        font-size: 24px;
      }
    }

    @media(max-width:980px){
      .pageHero h1{ font-size:40px; }
      .project-main-title{ font-size:24px; }
    }

    @media(max-width:700px){
      .pageHero h1{ font-size:34px; }
      .project-main-title{ font-size:22px; }
    }

    .heroCard{
      background: var(--navy) !important;
      border:1px solid rgba(255,255,255,.12) !important;
      box-shadow: 0 18px 50px rgba(0,0,0,.12) !important;
    }

    .heroText{
      color:#fff;
      text-align: center;
    }

    .heroStrong{
      font-family:"Montserrat", sans-serif;
      font-weight:900;
      font-size:18px;
      line-height:1.6;
      text-align:center;
    }

    .heroSub{
      margin-top:8px;
      font-family:"Poppins", sans-serif;
      font-weight:500;
      font-size:14.5px;
      opacity:.92;
      line-height:1.7;
    }

    .heroStatus{
      color: rgba(255,255,255,.92);
      font-size:14px;
      text-align:center;
    }

    .milestone b,
    .milestone .title,
    .milestone h4,
    .milestone h3{
      color: var(--navy) !important;
    }

    #submitBox h3::after{
      content:"";
      display:block;
      width:72px;
      height:5px;
      margin-top:12px;
      border-radius:999px;
      background: linear-gradient(90deg, var(--navy), var(--yellow));
    }

    .no-border{
      border: none !important;
      background: transparent !important;
      border-radius: 0 !important;
      box-shadow: none !important;
      padding: 0 !important;
    }

    .no-border:hover{
      color: var(--yellow) !important;
      background: transparent !important;
      transform: translateY(-2px);
    }

/* ===== QOYN Phase 2 exact visual redesign override ===== */
:root{--qoyn-navy:#082f63;--qoyn-yellow:#ffc247;--qoyn-bg:#f4f7fc;--qoyn-text:#111827;}
html,body{width:100%;overflow-x:hidden;background:var(--qoyn-bg)!important;color:var(--qoyn-text)!important;}
body{font-family:"Poppins",Arial,sans-serif!important;} h1,h2,h3,b,.qoyn-logo{font-family:"Montserrat",Arial,sans-serif!important;}
.qoyn-topbar{position:fixed!important;top:0!important;left:0!important;right:0!important;z-index:9999!important;width:100%!important;background:#fff!important;border-bottom:1px solid rgba(10,46,93,.08)!important;box-shadow:0 8px 24px rgba(10,46,93,.06)!important;border-radius:0!important;margin:0!important;}
.qoyn-topbar-inner{max-width:none!important;width:100%!important;height:76px!important;margin:0!important;padding:0 45px!important;display:flex!important;align-items:center!important;justify-content:space-between!important;gap:24px!important;}
.qoyn-logo{font-size:31px!important;line-height:1!important;letter-spacing:.5px!important;color:var(--qoyn-navy)!important;text-decoration:none!important;font-weight:900!important;}
.qoyn-right{display:flex!important;align-items:center!important;justify-content:flex-end!important;gap:34px!important;margin:0!important;}
.qoyn-link{border:0!important;background:transparent!important;box-shadow:none!important;color:#111827!important;border-radius:0!important;padding:7px 0!important;font-size:16px!important;font-weight:700!important;text-decoration:none!important;line-height:1!important;}
.qoyn-link:hover{color:var(--qoyn-yellow)!important;transform:translateY(-1px)!important;}.phase3-nav-btn{font-weight:800!important;color:var(--qoyn-navy)!important;}
.phase3-nav-btn:hover{color:var(--qoyn-yellow)!important;}
.qoyn-link.logout{border:1px solid rgba(10,46,93,.18)!important;border-radius:999px!important;background:#fff!important;padding:13px 25px!important;color:#111827!important;font-weight:700!important;}
.qoyn-link.logout:hover{background:var(--qoyn-navy)!important;color:#fff!important;border-color:var(--qoyn-navy)!important;}.back-link{border:0!important;background:transparent!important;padding:7px 0!important;}.topbar-logo{height:54px!important;width:auto!important;margin-left:2px!important;display:block!important;}
.phase2-home{position:relative!important;min-height:100vh!important;height:100vh!important;background:#edf4ff!important;display:flex!important;align-items:center!important;overflow:hidden!important;border-bottom:1px solid rgba(10,46,93,.08)!important;}
.phase2-home:before{content:"";position:absolute;inset:0;background:radial-gradient(circle at 8% 45%, rgba(255,194,74,.95) 0 10px, transparent 11px),radial-gradient(circle at 9% 18%, rgba(10,46,93,.08) 0 13px, transparent 14px),radial-gradient(circle at 95% 50%, rgba(255,194,74,.9) 0 10px, transparent 11px),linear-gradient(135deg, rgba(255,255,255,.78), rgba(234,242,255,.88));pointer-events:none;}
.phase2-home:after{content:"";position:absolute;right:-76px;top:-105px;width:280px;height:280px;border:1.5px solid rgba(10,46,93,.22);border-radius:50%;opacity:.85;}
.phase2-home-inner{position:relative!important;z-index:2!important;width:100%!important;height:100%!important;margin:0!important;padding:0 64px!important;display:grid!important;grid-template-columns:48% 52%!important;gap:0!important;align-items:center!important;direction:ltr!important;}
.phase2-home-visual{height:100%!important;display:flex!important;align-items:flex-end!important;justify-content:center!important;overflow:visible!important;order:1!important;}.phase2-visual-wrap{width:570px!important;height:100%!important;min-height:500px!important;position:relative!important;display:block!important;overflow:visible!important;}
.phase2-visual-wrap:before{content:"";position:absolute;left:-130px;top:-105px;width:545px;height:545px;border-radius:0 0 56% 0;background:linear-gradient(135deg, rgba(255,255,255,.28), rgba(255,255,255,0));z-index:0;}
.phase2-visual-wrap:after{content:"";position:absolute;left:-72px;top:250px;width:128px;height:120px;background-image:radial-gradient(rgba(10,46,93,.13) 1.3px, transparent 1.3px);background-size:18px 18px;z-index:0;}
.phase2-visual-wrap .shape{position:absolute!important;border-radius:22px!important;box-shadow:none!important;}.phase2-visual-wrap .shape-yellow{width:160px!important;height:270px!important;left:320px!important;top:125px!important;background:var(--qoyn-yellow)!important;transform:skewX(-15deg) rotate(-7deg)!important;z-index:1!important;}.phase2-visual-wrap .shape-navy{width:310px!important;height:340px!important;left:120px!important;top:88px!important;background:linear-gradient(145deg,#082f63,#113f78)!important;transform:skewX(-16deg) rotate(-7deg)!important;z-index:2!important;overflow:visible!important;}.person-frame{display:block!important;}
.person-young{position:absolute!important;left:-98px!important;bottom:-18px!important;width:395px!important;max-width:none!important;height:auto!important;z-index:4!important;transform:skewX(16deg) rotate(7deg)!important;object-fit:contain!important;filter:drop-shadow(0 16px 24px rgba(10,46,93,.20));}
.overlay-image{position:absolute!important;left:56px!important;top:3px!important;width:430px!important;height:auto!important;z-index:5!important;object-fit:contain!important;pointer-events:none!important;}.coins-badge{top:278px!important;right:42px!important;z-index:9!important;background:#fff!important;border:1px solid rgba(10,46,93,.14)!important;border-radius:999px!important;padding:10px 18px 10px 10px!important;box-shadow:0 14px 32px rgba(10,46,93,.18)!important;gap:10px!important;backdrop-filter:none!important;}.coin-img{width:38px!important;height:38px!important;flex:0 0 38px!important;object-fit:contain!important;}.coins-value{font-size:18px!important;color:var(--qoyn-navy)!important;text-shadow:none!important;line-height:1!important;}.coins-label{font-size:11px!important;color:#111827!important;text-shadow:none!important;font-weight:700!important;line-height:1.2!important;}.project-badge{top:64px!important;right:300px!important;z-index:10!important;background:linear-gradient(135deg, rgba(10,46,93,.96), rgba(10,46,93,.86))!important;color:#fff!important;border-radius:999px!important;border:1px solid rgba(255,255,255,.35)!important;padding:10px 18px 10px 10px!important;gap:10px!important;box-shadow:0 16px 30px rgba(10,46,93,.22)!important;}.project-main-icon{width:42px!important;max-height:42px!important;object-fit:contain!important;}.project-value{font-size:16px!important;color:#fff!important;text-shadow:none!important;font-weight:900!important;}
.phase2-home-content{order:2!important;text-align:left!important;padding-left:24px!important;align-self:center!important;}
/* ===== Hero title 2-line fix ===== */
.phase2-home-title{margin:0 0 26px!important;font-size:50px!important;line-height:1.12!important;letter-spacing:-1px!important;font-weight:900!important;color:#111!important;white-space:normal!important;}
.phase2-home-title .navy{color:var(--qoyn-navy)!important;display:block!important;white-space:nowrap!important;}
.phase2-home-title:after{content:"";display:block;width:54px;height:3px;background:linear-gradient(90deg,var(--qoyn-yellow) 0 72%,var(--qoyn-navy) 72%);margin-top:24px;border-radius:10px;}.phase2-home-text{font-size:15px!important;line-height:1.72!important;color:#1f2937!important;max-width:555px!important;margin:0!important;}
.phase2-divider{height:0!important;display:none!important;}.project-intro{position:relative!important;background:#f5f7fb!important;border-radius:0!important;box-shadow:none!important;border:0!important;margin:0!important;padding:30px 70px 26px!important;min-height:238px!important;overflow:hidden!important;}.project-intro:before{content:"";position:absolute;left:-58px;top:-12px;width:150px;height:170px;background:#082f63;border-radius:0 0 90px 0;z-index:0;}.project-intro:after{content:"";position:absolute;right:-70px;bottom:-95px;width:230px;height:230px;border-radius:50%;background:rgba(10,46,93,.06);z-index:0;}.project-intro-layout{position:relative!important;z-index:2!important;max-width:none!important;width:100%!important;margin:0!important;display:grid!important;grid-template-columns:48% 52%!important;gap:22px!important;align-items:center!important;}.project-copy-side{padding-left:72px!important;text-align:left!important;}.pageHero{margin:0 0 4px!important;}.pageHero h1{font-size:38px!important;line-height:1.12!important;letter-spacing:-.6px!important;font-weight:900!important;color:#050505!important;margin:0!important;}.pageHero h1 .navy{color:var(--qoyn-navy)!important;}.project-main-title{font-size:23px!important;margin:12px 0 12px!important;color:var(--qoyn-navy)!important;font-weight:800!important;}.project-main-title:after{content:"";display:block;width:42px;height:3px;background:var(--qoyn-yellow);border-radius:10px;margin-top:10px;}.project-main-desc{font-size:14px!important;line-height:1.65!important;color:#1f2937!important;max-width:500px!important;margin:0!important;}.project-status-inline{display:none!important;}.project-meta-side{justify-content:stretch!important;align-items:center!important;}#projectBox{width:100%!important;display:block;}.project-meta-layout{display:grid!important;grid-template-columns:1fr .82fr!important;gap:30px!important;align-items:center!important;position:relative!important;}.project-meta-layout:before{content:"";position:absolute;height:170px;width:1px;border-left:1px dashed rgba(10,46,93,.35);left:48.5%;top:18px;}.project-meta-col{display:flex!important;flex-direction:column!important;gap:12px!important;align-items:center!important;}.project-stack-col{display:flex!important;flex-direction:column!important;gap:10px!important;align-items:center!important;}.project-meta-col .pill,.project-stack-col .pill,#pStack.stack-pills-vertical .pill{width:260px!important;min-width:0!important;min-height:54px!important;border-radius:13px!important;background:#fff!important;border:0!important;box-shadow:0 10px 24px rgba(10,46,93,.07)!important;color:#10254a!important;font-size:14px!important;font-weight:800!important;justify-content:center!important;padding:13px 18px!important;}.project-meta-col .pill:nth-child(1):before{content:"🪙";font-size:24px;margin-right:14px;}.project-meta-col .pill:nth-child(2):before{content:"📋";font-size:22px;margin-right:14px;}.project-meta-col .pill:nth-child(3):before{content:"🏅";font-size:22px;margin-right:14px;}.stack-title-pill{background:var(--qoyn-navy)!important;color:#fff!important;border-radius:11px 11px 0 0!important;box-shadow:0 12px 26px rgba(10,46,93,.18)!important;min-height:40px!important;}#pStack.stack-pills-vertical{display:flex!important;flex-direction:column!important;gap:10px!important;align-items:center!important;}#pStack.stack-pills-vertical .pill{background:#fff!important;color:#10254a!important;text-transform:none!important;}#pStack.stack-pills-vertical .pill:nth-child(1):before{content:"🐍";font-size:23px;margin-right:14px;}#pStack.stack-pills-vertical .pill:nth-child(2):before{content:"🔶";font-size:23px;margin-right:14px;}#pStack.stack-pills-vertical .pill:nth-child(3):before{content:"🐳";font-size:23px;margin-right:14px;}
.project-shell{background:#f5f7fb!important;padding:18px 33px 24px!important;margin:0!important;}

/* ===== FIX 2 OVERRIDE: 3 feature boxes centered and equal ===== */
.project-feature-grid{
  margin:0!important;
  padding:34px 40px 0!important;
  display:flex!important;
  flex-direction:row!important;
  justify-content:center!important;
  align-items:stretch!important;
  gap:22px!important;
  flex-wrap:nowrap!important;
}
.project-feature-box{
  flex:1 1 0!important;
  width:0!important;
  max-width:420px!important;
  min-height:240px!important;
  background:#fff!important;
  border:1px solid rgba(10,46,93,.07)!important;
  border-radius:17px!important;
  padding:28px 22px 22px 22px!important;
  box-shadow:0 12px 30px rgba(10,46,93,.07)!important;
  overflow:hidden!important;
  position:relative!important;
  color:#111!important;
}
.project-feature-box:hover{transform:translateY(-4px)!important;box-shadow:0 18px 38px rgba(10,46,93,.11)!important;}
.project-feature-box:before{content:""!important;position:absolute!important;left:0!important;right:0!important;top:0!important;height:8px!important;border-radius:17px 17px 0 0!important;background:var(--qoyn-navy)!important;}
.project-feature-box.black:before{background:var(--qoyn-navy)!important;}
.project-feature-box.navy:last-child:before{background:var(--qoyn-yellow)!important;}
.project-feature-box:after{content:""!important;position:absolute!important;right:12px!important;bottom:0!important;width:80px!important;height:80px!important;border-radius:0!important;background:rgba(10,46,93,.035)!important;clip-path:polygon(30% 0,100% 0,100% 100%,0 100%,0 45%);}
.project-feature-box.navy:last-child:after{background:rgba(255,194,74,.11)!important;}
.project-feature-title{font-size:17px!important;margin:8px 0 18px 52px!important;color:#082f63!important;font-weight:900!important;position:relative!important;}
.project-feature-title:before{content:"";position:absolute;left:-50px;top:-10px;width:38px;height:38px;border-radius:50%;background:#082f63;box-shadow:0 6px 16px rgba(10,46,93,.15);}
.project-feature-box.black .project-feature-title:before{content:"★";display:grid;place-items:center;color:#fff;font-size:18px;line-height:38px;text-align:center;}
.project-feature-box.navy:first-child .project-feature-title:before{content:"▣";display:grid;place-items:center;color:#fff;font-size:18px;line-height:38px;text-align:center;}
.project-feature-box.navy:last-child .project-feature-title:before{content:"◇";display:grid;place-items:center;background:var(--qoyn-yellow);color:#fff;font-size:20px;line-height:38px;text-align:center;}
.project-feature-title:after{content:"";display:block;width:28px;height:3px;background:var(--qoyn-yellow);border-radius:99px;margin-top:6px;}
.project-feature-content,.project-feature-content .muted,.project-feature-content .small{font-size:12.5px!important;line-height:1.6!important;color:#111!important;}
.project-feature-content li{padding-left:16px!important;margin:5px 0!important;}
.project-feature-content li:before{color:#0a4d92!important;font-size:15px!important;}
.project-feature-box.navy:last-child .project-feature-content li:before{color:var(--qoyn-yellow)!important;}

@media(max-width:1100px){
  .project-feature-grid{flex-wrap:wrap!important;padding:18px!important;}
  .project-feature-box{flex:1 1 calc(50% - 22px)!important;max-width:none!important;}
}
@media(max-width:600px){
  .project-feature-grid{flex-direction:column!important;padding:14px!important;}
  .project-feature-box{flex:none!important;width:100%!important;max-width:none!important;min-height:auto!important;}
}

/* ===== FIX 3 OVERRIDE: Milestones full-width + 4 per row ===== */
.milestones-section{position:relative!important;max-width:none!important;width:100%!important;margin:0!important;padding:42px 38px 52px!important;background:linear-gradient(135deg,#f8fbff 0%,#fff 44%,#f3f7ff 100%)!important;border:0!important;border-radius:0!important;box-shadow:none!important;overflow:hidden!important;isolation:isolate!important;}
.milestones-section::before{content:""!important;position:absolute!important;left:-92px!important;top:-135px!important;width:280px!important;height:280px!important;background:#062e63!important;border-radius:0 0 70% 0!important;z-index:-1!important;}
.milestones-section::after{content:""!important;position:absolute!important;right:-70px!important;top:30px!important;width:190px!important;height:230px!important;background-image:radial-gradient(rgba(35,101,190,.18) 1.7px, transparent 1.7px)!important;background-size:16px 16px!important;z-index:-1!important;}
.milestones-head{text-align:center!important;display:block!important;margin:0 auto 34px!important;padding:0!important;}
.milestones-head h3{display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:14px!important;margin:0!important;font-size:42px!important;line-height:1.06!important;letter-spacing:-1.2px!important;color:#082f63!important;font-weight:900!important;position:relative!important;}
.milestones-head h3::before{content:"🪙"!important;width:58px!important;height:58px!important;display:inline-grid!important;place-items:center!important;border-radius:22px!important;background:#fff7df!important;font-size:38px!important;filter:drop-shadow(0 10px 18px rgba(255,194,74,.22))!important;}
.milestones-head h3::after{display:none!important;}
.milestones-head .muted{margin-top:12px!important;color:#5f6f85!important;font-size:16px!important;line-height:1.6!important;font-weight:500!important;}

/* 4 columns, full width */
#milestones{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:16px!important;max-width:none!important;width:100%!important;margin:0!important;padding:0!important;}

#milestones .milestone{position:relative!important;min-height:130px!important;margin:0!important;padding:18px 16px 16px 76px!important;background:#fff!important;border:1px solid rgba(10,46,93,.075)!important;border-radius:14px!important;box-shadow:0 10px 28px rgba(10,46,93,.05)!important;overflow:visible!important;transition:.25s ease!important;}
#milestones .milestone:hover{transform:translateY(-3px)!important;box-shadow:0 14px 36px rgba(10,46,93,.09)!important;}
#milestones .milestone::before{content:attr(data-icon)!important;position:absolute!important;left:18px!important;top:18px!important;width:42px!important;height:42px!important;border-radius:12px!important;display:grid!important;place-items:center!important;font-size:22px!important;background:#eef4ff!important;color:#1e6bdd!important;box-shadow:none!important;}
#milestones .milestone:nth-child(1)::before{background:#eef4ff!important;color:#2d6cdf!important;}
#milestones .milestone:nth-child(2)::before{background:#f2edff!important;color:#7458ff!important;}
#milestones .milestone:nth-child(3)::before{background:#e9fbf2!important;color:#22b883!important;}
#milestones .milestone:nth-child(4)::before{background:#fff4dd!important;color:#f4a61b!important;}
#milestones .milestone:nth-child(5)::before{background:#ffeceb!important;color:#ff5d5d!important;}
#milestones .milestone:nth-child(6)::before{background:#e8fbf8!important;color:#21b9ad!important;}
#milestones .milestone:nth-child(7)::before{background:#f1edff!important;color:#8064ff!important;}
#milestones .milestone:nth-child(8)::before{background:#e9f7ff!important;color:#1982d9!important;}
#milestones .milestone .row{display:block!important;margin:0!important;padding:0!important;}
#milestones .milestone b.ms-title,#milestones .milestone .row>b{display:block!important;color:#082f63!important;font-size:13.5px!important;line-height:1.35!important;font-weight:900!important;margin:0 0 7px!important;letter-spacing:-.1px!important;}
#milestones .milestone .pill,#milestones .milestone .ms-coins{display:inline-flex!important;align-items:center!important;gap:5px!important;height:24px!important;width:auto!important;padding:0 11px!important;border-radius:999px!important;background:#fff8e7!important;border:1px solid #f7e6bd!important;color:#082f63!important;font-size:12px!important;font-weight:800!important;box-shadow:none!important;}
#milestones .milestone .pill::before,#milestones .milestone .ms-coins::before{content:"🪙"!important;font-size:12px!important;}
#milestones .milestone .muted{color:#3d4b60!important;font-size:11.5px!important;line-height:1.5!important;margin-top:10px!important;}
#milestones .milestone .muted b,#milestones .milestone .ms-label{color:#0a4d92!important;font-weight:900!important;}
#milestones .milestone .acceptance-title{display:block!important;margin-top:9px!important;color:#0a4d92!important;font-size:11.5px!important;font-weight:900!important;}
#milestones .milestone ul{margin:5px 0 0!important;padding-left:15px!important;color:#273349!important;font-size:11.2px!important;line-height:1.5!important;}
#milestones .milestone li{margin:2px 0!important;padding-left:0!important;}
#milestones .milestone li::before{display:none!important;content:none!important;}

@media(max-width:1200px){#milestones{grid-template-columns:repeat(3,1fr)!important}}
@media(max-width:900px){#milestones{grid-template-columns:repeat(2,1fr)!important}.milestones-section{padding:28px 18px!important}.milestones-head h3{font-size:32px!important}}
@media(max-width:580px){#milestones{grid-template-columns:1fr!important}#milestones .milestone{padding-left:72px!important}}

/* ===== SUBMIT SECTION: full viewport, themed background ===== */
.project-bottom-boxes{max-width:none!important;width:100%!important;margin:0!important;padding:0!important;background:transparent!important;min-height:100vh!important;display:flex!important;align-items:center!important;justify-content:center!important;position:relative!important;overflow:hidden!important;}
.project-bottom-boxes::before{content:""!important;position:absolute!important;inset:0!important;background:linear-gradient(135deg, #edf4ff 0%, #f8fafc 40%, #e9f0fb 100%)!important;z-index:0!important;}
.project-bottom-boxes::after{content:""!important;position:absolute!important;top:-100px!important;right:-120px!important;width:380px!important;height:380px!important;border-radius:50%!important;background:radial-gradient(circle, rgba(255,194,74,.18), transparent 68%)!important;pointer-events:none!important;z-index:0!important;}
.project-bottom-boxes-inner{position:relative!important;z-index:1!important;width:100%!important;max-width:900px!important;margin:0 auto!important;padding:60px 40px!important;}
#submitBox,#resultBox{position:relative!important;z-index:1!important;max-width:860px!important;width:100%!important;margin:0 auto 32px!important;}
@media(max-width:900px){.project-bottom-boxes{min-height:auto!important;}.project-bottom-boxes-inner{padding:40px 20px!important;}}
@media(max-width:1100px){.qoyn-topbar-inner{padding:0 24px!important}.qoyn-right{gap:16px!important}.phase2-home{height:auto!important;min-height:100vh!important}.phase2-home-inner{grid-template-columns:1fr!important;padding:32px 22px!important}.phase2-home-visual{order:1!important}.phase2-home-content{order:2!important;padding:0!important}.phase2-home-title{font-size:38px!important}.project-intro{padding:34px 22px!important}.project-intro:before{display:none}.project-intro-layout,.project-meta-layout{grid-template-columns:1fr!important}.project-copy-side{padding-left:0!important}.project-meta-layout:before{display:none}.project-meta-col .pill,.project-stack-col .pill,#pStack.stack-pills-vertical .pill{width:100%!important}.project-shell{padding:18px!important}}


/* =========================================================
   PHASE 2 WELCOME HERO -- rebuilt to match
   refrences/8f3e28ca-66ae-4fcd-b6fa-2627e8d897cb.jpg. Only the top
   of the page changes; the project details / milestones / submit
   sections below keep their existing design. The title/description
   still carry their original data-i18n keys, and the coin numbers
   are bound live from coins.php (never hardcoded).
   ========================================================= */
.p2-welcome{
  position:relative;width:100%;
  background:linear-gradient(180deg,#fbfcff 0%,#eef2f9 100%);
  overflow:hidden;
  border-bottom:1px solid rgba(10,46,93,.06);
}
.p2-welcome::before{
  content:"";position:absolute;left:-160px;top:-140px;width:540px;height:540px;
  background:linear-gradient(135deg,rgba(255,255,255,.95),rgba(255,255,255,0));
  transform:rotate(13deg);pointer-events:none;
}
.p2-welcome::after{
  content:"";position:absolute;right:-190px;bottom:-170px;width:580px;height:580px;
  background:linear-gradient(135deg,rgba(224,232,246,.75),rgba(224,232,246,0));
  transform:rotate(-10deg);pointer-events:none;
}
.p2-welcome-inner{
  position:relative;z-index:2;
  max-width:1240px;margin:0 auto;
  padding:66px 40px 62px;
  direction:ltr;
}
.p2-welcome-top{
  display:grid;grid-template-columns:1fr 1fr;gap:40px;align-items:center;
}
.p2-welcome-copy{min-width:0;}
.p2-badge{
  display:inline-flex;align-items:center;gap:9px;
  background:#fff;border:1px solid rgba(10,46,93,.10);
  border-radius:999px;padding:8px 18px 8px 9px;
  box-shadow:0 10px 26px rgba(10,46,93,.08);
  font-family:"Montserrat",sans-serif;font-weight:800;font-size:13.5px;color:#123a6b;
  margin-bottom:24px;
}
.p2-badge-star{
  display:inline-flex;align-items:center;justify-content:center;
  width:24px;height:24px;border-radius:50%;flex:none;
  background:linear-gradient(180deg,#FFD36A,#FFB937);color:#fff;font-size:12px;
  box-shadow:0 4px 10px rgba(255,185,55,.5);
}
.p2-welcome-title{
  margin:0 0 22px;font-family:"Montserrat",sans-serif;font-weight:900;
  font-size:52px;line-height:1.12;letter-spacing:-1.4px;
}
.p2-welcome-title .ttop{display:block;color:#111319;}
.p2-welcome-title .tbottom{display:block;color:var(--navy);}
.p2-welcome-title::after{
  content:"";display:block;width:64px;height:5px;border-radius:999px;margin-top:20px;
  background:linear-gradient(90deg,var(--yellow) 0 55%,var(--navy) 55%);
}
.p2-welcome-text{
  margin:0;max-width:520px;
  font-size:15.5px;line-height:1.95;color:#54637a;
}
.p2-welcome-visual{display:flex;align-items:center;justify-content:center;min-width:0;}
.p2-welcome-visual svg{width:100%;max-width:475px;height:auto;display:block;}

/* full-width row of two cards below the text + badge */
.p2-welcome-cards{
  margin-top:46px;
  display:grid;grid-template-columns:1fr 1.12fr;gap:26px;
}
.p2-wcard{
  background:#fff;border:1px solid rgba(10,46,93,.06);border-radius:22px;
  box-shadow:0 22px 48px rgba(10,46,93,.09);
  padding:28px 32px;display:flex;align-items:center;gap:22px;
}
.p2-wcard-icon{
  flex:none;width:76px;height:76px;border-radius:50%;
  background:linear-gradient(160deg,#0C315F,#0A2545);
  display:flex;align-items:center;justify-content:center;
  box-shadow:0 14px 30px rgba(10,46,93,.30);
}
.p2-wcard-icon svg{width:34px;height:34px;display:block;}
.p2-wcard-body h3{
  margin:0 0 8px;font-family:"Montserrat",sans-serif;font-weight:800;font-size:19px;color:var(--navy);
}
.p2-wcard-body p{margin:0;font-size:14px;line-height:1.65;color:#5b6b82;max-width:350px;}

.p2-wcard-stats{gap:0;}
.p2-stat{display:flex;align-items:center;gap:16px;min-width:0;flex:0 0 auto;}
.p2-stat-icon{
  flex:none;width:64px;height:64px;border-radius:18px;
  background:#F5F2EC;display:flex;align-items:center;justify-content:center;
}
.p2-stat-icon svg{width:36px;height:36px;display:block;}
.p2-stat-label{display:block;font-size:13px;color:#7a889c;font-weight:500;margin-bottom:5px;}
.p2-stat-value{
  font-family:"Montserrat",sans-serif;font-weight:800;font-size:27px;color:var(--navy);
  line-height:1;letter-spacing:-.5px;
}
.p2-stat-divider{width:1px;align-self:stretch;background:rgba(10,46,93,.12);flex:none;margin:0 26px;}
.p2-stat-milestone{display:block;flex:1;min-width:0;}
.p2-stat-milestone .p2-stat-value{display:block;margin-bottom:13px;}
.p2-progress{height:9px;border-radius:999px;background:#e9edf4;overflow:hidden;margin-bottom:10px;}
.p2-progress > span{
  display:block;height:100%;border-radius:999px;width:0;
  background:linear-gradient(90deg,#ECB63C,#F6CB57);
  transition:width .8s ease;
}
.p2-progress-note{font-size:13px;color:#7a889c;font-weight:500;}

@media (max-width:1040px){
  .p2-welcome-inner{padding:52px 24px 48px;}
  .p2-welcome-top{grid-template-columns:1fr;gap:36px;}
  .p2-welcome-visual{order:-1;}
  .p2-welcome-visual svg{max-width:340px;}
  .p2-welcome-title{font-size:40px;}
  .p2-welcome-text{max-width:none;}
  .p2-welcome-cards{grid-template-columns:1fr;gap:20px;margin-top:36px;}
}
@media (max-width:560px){
  .p2-welcome-inner{padding:38px 16px 40px;}
  .p2-welcome-title{font-size:31px;letter-spacing:-1px;}
  .p2-wcard{padding:22px;gap:16px;}
  .p2-wcard-icon{width:62px;height:62px;}
  .p2-wcard-stats{flex-direction:column;align-items:flex-start;gap:18px;}
  .p2-stat-divider{width:100%;height:1px;align-self:auto;margin:0;}
  .p2-stat-milestone{width:100%;}
}

/* =========================================================
   SUBMIT THE PROJECT section -- rebuilt to match
   refrences/d16084db-66d5-4ec5-9471-d679e81a62c8.jpg. The old
   "Review Result" box is removed from view (a hidden #resultBox stub
   is kept so the existing submit/status JS keeps working untouched).
   No backend / API / data-flow change.
   ========================================================= */
#resultBox{display:none!important;}

.p2-submit{
  position:relative;width:100%;
  background:linear-gradient(180deg,#f7f9fc 0%,#eceff6 100%);
  overflow:hidden;
}
.p2-submit::before{
  content:"";position:absolute;right:-140px;top:-90px;width:460px;height:460px;
  background:radial-gradient(circle,rgba(255,203,110,.20),transparent 70%);
  pointer-events:none;
}
.p2-submit::after{
  content:"";position:absolute;left:0;top:0;bottom:0;width:300px;
  background:repeating-linear-gradient(118deg,rgba(10,46,93,.045) 0 1px,transparent 1px 30px);
  -webkit-mask-image:linear-gradient(90deg,#000,transparent);
  mask-image:linear-gradient(90deg,#000,transparent);
  pointer-events:none;
}
.p2-submit-dots{
  position:absolute;right:70px;top:120px;width:150px;height:120px;
  background-image:radial-gradient(rgba(255,194,74,.55) 1.5px,transparent 1.5px);
  background-size:17px 17px;opacity:.5;pointer-events:none;
}
.p2-submit-inner{
  position:relative;z-index:2;
  max-width:1120px;margin:0 auto;
  padding:74px 48px 96px;
}
#submitBox{max-width:none!important;width:100%!important;margin:0!important;background:transparent!important;border:0!important;box-shadow:none!important;padding:0!important;border-radius:0!important;}
.p2-submit-title{
  margin:0 0 34px!important;font-family:"Montserrat",sans-serif;font-weight:900;
  font-size:44px;line-height:1.1;letter-spacing:-1px;color:var(--navy);
}
.p2-submit-title::after{
  content:"";display:block;width:66px;height:5px;border-radius:999px;margin-top:16px;
  background:linear-gradient(90deg,var(--navy),var(--yellow));
}
.p2-submit-field{margin-bottom:26px;}
.p2-submit-field > label{
  display:block;margin:0 0 12px!important;
  font-family:"Montserrat",sans-serif;font-weight:800!important;font-size:15.5px;color:#17243B!important;
}
.p2-input{
  display:flex;align-items:center;
  background:#fff;border:1px solid #e3e8f1;border-radius:14px;
  box-shadow:0 6px 20px rgba(10,46,93,.04);
  transition:border-color .15s ease, box-shadow .15s ease;
  overflow:hidden;
}
.p2-input:focus-within{
  border-color:rgba(10,46,93,.35);
  box-shadow:0 0 0 4px rgba(10,46,93,.07);
}
.p2-input-icon{
  flex:none;width:44px;height:44px;border-radius:50%;margin:12px 6px 12px 12px;
  background:#f1f3f8;display:flex;align-items:center;justify-content:center;
}
.p2-input-icon svg{width:20px;height:20px;display:block;}
.p2-submit .p2-input input,
.p2-submit .p2-input textarea{
  flex:1;min-width:0;width:100%;
  border:0!important;background:transparent!important;border-radius:0!important;
  outline:none;box-shadow:none!important;
  font-family:"Poppins",sans-serif;font-size:15px;color:#18243A;
  padding:16px 18px 16px 8px!important;
}
.p2-submit .p2-input textarea{min-height:150px!important;resize:vertical;line-height:1.6;}
.p2-input-area{align-items:flex-start;}
.p2-input-area .p2-input-icon{margin-top:14px;}
.p2-input input::placeholder,
.p2-input textarea::placeholder{color:#9aa4b4;}
.p2-submit .p2-input-file input[type=file]{padding:14px 18px 14px 8px!important;color:#8a94a6;font-size:14px;}
.p2-input-file input[type=file]::-webkit-file-upload-button,
.p2-input-file input[type=file]::file-selector-button{
  margin-right:12px;padding:9px 16px;border-radius:9px;
  border:1px solid #dfe4ee;background:#fff;color:var(--navy);
  font-family:"Montserrat",sans-serif;font-weight:700;font-size:13px;cursor:pointer;
  transition:background .15s ease;
}
.p2-input-file input[type=file]::file-selector-button:hover{background:#f4f6fb;}

.p2-submit-btn{
  display:inline-flex;align-items:center;justify-content:center;
  margin-top:40px;padding:17px 34px;
  border:0;border-radius:14px;cursor:pointer;
  background:var(--navy);color:#fff;
  font-family:"Montserrat",sans-serif;font-weight:800;font-size:16px;letter-spacing:.2px;
  box-shadow:0 14px 34px rgba(255,194,74,.30), 0 10px 24px rgba(10,46,93,.20);
  transition:transform .18s ease, box-shadow .18s ease, background .18s ease;
}
.p2-submit-btn::before{
  content:"";display:inline-block;width:22px;height:22px;margin-right:11px;
  vertical-align:-5px;
  background:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='%23FFC24A'%3E%3Cpath d='M2.5 20.5 21 12 2.5 3.5v6.5l12 2-12 2z'/%3E%3C/svg%3E") no-repeat center/contain;
}
.p2-submit-btn:hover{transform:translateY(-2px);background:#0D3A75;box-shadow:0 20px 42px rgba(255,194,74,.38), 0 14px 30px rgba(10,46,93,.24);}
.p2-submit-btn:disabled{opacity:.65;cursor:default;transform:none;}

.p2-submit-note{
  display:flex;align-items:center;gap:11px;margin-top:24px;
  color:#6a7380;font-size:14px;
}
.p2-submit-note b{color:var(--navy);}
.p2-submit-note-i{
  flex:none;width:22px;height:22px;border-radius:50%;
  border:1.5px solid #c8d0de;color:#8a94a6;
  display:grid;place-items:center;
  font-family:Georgia,serif;font-style:italic;font-size:13px;font-weight:700;
}

@media (max-width:760px){
  .p2-submit-inner{padding:48px 20px 64px;}
  .p2-submit-title{font-size:32px;}
  .p2-submit-btn{width:100%;font-size:15px;padding:16px 22px;}
  .p2-submit::after{width:120px;}
  .p2-submit-dots{display:none;}
}

/* =========================================================
   PROJECT BRIEF + FEATURE CARDS + COINS DISTRIBUTION
   -- rebuilt to match refrences/d5a6a239-bbdc-4abb-aaf9-48e6bea82338.png.
   Front-end only. Every value still comes from renderProject() binding
   the real phase2_get_or_create_project.php payload into the SAME element
   ids (#pTitle #pDesc #pCoins #pId #pPass #pStack #pDeliverables #pMust
   #pNice #milestones). No backend / API / data-flow change.
   ========================================================= */
.p2-brief{position:relative;width:100%;background:linear-gradient(180deg,#f8fafd 0%,#eef2f8 100%);overflow:hidden;}
.p2-brief::before{content:"";position:absolute;left:-130px;top:-130px;width:300px;height:300px;border-radius:50%;background:linear-gradient(135deg,#0A2E5D,#123a6b);opacity:.92;pointer-events:none;}
.p2-brief::after{content:"";position:absolute;right:36px;bottom:34px;width:150px;height:120px;background-image:radial-gradient(rgba(10,46,93,.10) 1.4px,transparent 1.4px);background-size:16px 16px;opacity:.55;pointer-events:none;}
.p2-brief-inner{position:relative;z-index:2;max-width:1240px;margin:0 auto;padding:64px 40px 56px;}
.p2-brief-grid{display:grid;grid-template-columns:1.2fr .92fr .86fr;gap:40px;align-items:start;direction:ltr;}
#projectBox{display:contents;}

.p2-brief-kicker{margin:0 0 12px;font-family:"Montserrat",sans-serif;font-weight:900;font-size:33px;line-height:1.12;letter-spacing:-.8px;color:#0b1220;}
.p2-brief-kicker span:last-child{color:var(--navy);}
.p2-brief-title{margin:0 0 14px;font-family:"Montserrat",sans-serif;font-weight:800;font-size:21px;color:#1e5bb8;letter-spacing:-.2px;}
.p2-brief-rule{height:2px;width:100%;max-width:420px;background:linear-gradient(90deg,#dde3ee,rgba(221,227,238,0));margin:0 0 20px;}
.p2-brief-desc{margin:0;max-width:440px;font-size:14.5px;line-height:1.85;color:#5c6b82;}

.p2-brief-meta{display:flex;flex-direction:column;gap:16px;}
.p2-statc{display:flex;align-items:center;gap:14px;background:#fff;border:1px solid rgba(10,46,93,.06);border-radius:16px;box-shadow:0 12px 30px rgba(10,46,93,.06);padding:15px 20px;}
.p2-statc-ic{flex:none;width:42px;height:42px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:#FFF3DC;}
.p2-statc-ic svg{width:22px;height:22px;display:block;}
.p2-statc-ic-id{background:#eef3ff;}
.p2-statc-ic-pass{background:#fdeef0;}
.p2-statc > div{min-width:0;}
.p2-statc-label{display:block;font-size:12px;color:#8a94a6;font-weight:500;margin-bottom:3px;}
.p2-statc-val{font-family:"Montserrat",sans-serif;font-weight:900;font-size:19px;color:var(--navy);line-height:1;}

.p2-brief-stack{padding-left:36px;border-left:1px solid rgba(10,46,93,.10);}
.p2-stack-head{margin:0 0 16px;font-family:"Montserrat",sans-serif;font-weight:800;font-size:15px;color:var(--navy);text-align:left;}
#pStack.stack-pills-vertical{display:flex!important;flex-direction:column!important;gap:12px!important;align-items:stretch!important;}
#pStack.stack-pills-vertical .pill{display:flex!important;align-items:center!important;gap:12px!important;justify-content:flex-start!important;width:100%!important;min-width:0!important;min-height:0!important;background:#fff!important;border:1px solid rgba(10,46,93,.07)!important;border-radius:14px!important;box-shadow:0 10px 24px rgba(10,46,93,.05)!important;padding:12px 18px!important;font-family:"Montserrat",sans-serif!important;font-weight:800!important;font-size:14px!important;color:#12314f!important;text-transform:none!important;letter-spacing:0!important;text-align:left!important;}
#pStack.stack-pills-vertical .pill::before{display:none!important;content:none!important;}
#pStack .p2-stk-ic{flex:none;width:26px;height:26px;border-radius:8px;background:#f2f5fa;display:flex;align-items:center;justify-content:center;font-size:13px;font-family:"Montserrat",sans-serif;font-weight:900;color:var(--navy);}

@media (max-width:1080px){
  .p2-brief-grid{grid-template-columns:1fr 1fr;}
  .p2-brief-copy{grid-column:1 / -1;}
  .p2-brief-stack{padding-left:0;border-left:0;}
}
@media (max-width:620px){
  .p2-brief-inner{padding:44px 18px 40px;}
  .p2-brief-grid{grid-template-columns:1fr;gap:26px;}
  .p2-brief-kicker{font-size:26px;}
}

.p2-feat-wrap{width:100%;background:#eef2f8;}
.p2-feat{max-width:1240px;margin:0 auto;padding:8px 40px 40px;display:grid;grid-template-columns:repeat(3,1fr);gap:24px;align-items:start;}
.p2-feat-card{position:relative;overflow:hidden;background:#fff;border:1px solid rgba(10,46,93,.06);border-radius:18px;box-shadow:0 16px 40px rgba(10,46,93,.07);padding:26px 26px 24px;}
.p2-feat-head{display:flex;align-items:center;gap:14px;margin-bottom:2px;}
.p2-feat-ic{flex:none;width:44px;height:44px;border-radius:13px;display:flex;align-items:center;justify-content:center;}
.p2-feat-ic svg{width:22px;height:22px;display:block;}
.p2-feat-a .p2-feat-ic{background:var(--navy);}
.p2-feat-b .p2-feat-ic{background:var(--navy);border-radius:50%;}
.p2-feat-c .p2-feat-ic{background:#F5B841;}
.p2-feat-title{margin:0;font-family:"Montserrat",sans-serif;font-weight:800;font-size:17px;color:var(--navy);}
.p2-feat-title::after{content:"";display:block;width:34px;height:3px;border-radius:99px;margin-top:8px;background:var(--navy);}
.p2-feat-c .p2-feat-title::after{background:#F5B841;}
.p2-feat-body{margin-top:14px;font-size:13px;line-height:1.6;color:#4a5568;}
.p2-feat-body ul{list-style:none;margin:0;padding:0;}
.p2-feat-body li{position:relative;padding-left:18px;margin:9px 0;line-height:1.55;}
.p2-feat-body li::before{content:"";position:absolute;left:0;top:7px;width:6px;height:6px;border-radius:50%;background:#2563eb;}
.p2-feat-c .p2-feat-body li::before{background:#F5B841;}
.p2-feat-body .muted{color:#4a5568;}
@media (max-width:1000px){ .p2-feat{grid-template-columns:1fr;} }

.p2-coins{width:100%;background:linear-gradient(180deg,#eef2f8 0%,#f6f8fc 55%,#eef2f8 100%);position:relative;overflow:hidden;}
.p2-coins-inner{max-width:1240px;margin:0 auto;padding:44px 40px 60px;position:relative;z-index:2;}
.p2-coins-head{text-align:center;margin:0 auto 30px;}
.p2-coins-head h2{display:inline-flex;align-items:center;gap:14px;margin:0;font-family:"Montserrat",sans-serif;font-weight:900;font-size:30px;letter-spacing:-.6px;color:var(--navy);}
.p2-coins-head h2::before{content:"";width:44px;height:44px;border-radius:50%;flex:none;background:#FFF3DC url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none'%3E%3Ccircle cx='12' cy='12' r='8.5' fill='%23E0A32C'/%3E%3Ccircle cx='12' cy='12' r='6' fill='none' stroke='%23fff' stroke-width='1.4' stroke-dasharray='2 2'/%3E%3C/svg%3E") no-repeat center/40px;}
.p2-coins-head p{margin:12px 0 0;font-size:13.5px;color:#6a7686;}

#milestones{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:18px!important;max-width:none!important;width:100%!important;margin:0!important;padding:0!important;counter-reset:p2ms;}
#milestones .milestone{position:relative!important;background:#fff!important;border:1px solid rgba(10,46,93,.06)!important;border-radius:16px!important;box-shadow:0 12px 30px rgba(10,46,93,.06)!important;padding:20px 18px 18px!important;margin:0!important;min-height:0!important;overflow:visible!important;counter-increment:p2ms;}
#milestones .milestone::before{content:attr(data-icon)!important;position:absolute!important;left:18px!important;top:20px!important;width:38px!important;height:38px!important;border-radius:11px!important;display:grid!important;place-items:center!important;font-size:18px!important;background:#eef4ff!important;color:#2d6cdf!important;box-shadow:none!important;}
#milestones .milestone:nth-child(1)::before{background:#eef4ff!important;color:#2d6cdf!important;}
#milestones .milestone:nth-child(2)::before{background:#f2edff!important;color:#7458ff!important;}
#milestones .milestone:nth-child(3)::before{background:#e9fbf2!important;color:#22b883!important;}
#milestones .milestone:nth-child(4)::before{background:#fff4dd!important;color:#f4a61b!important;}
#milestones .milestone:nth-child(5)::before{background:#ffeceb!important;color:#ff5d5d!important;}
#milestones .milestone:nth-child(6)::before{background:#e8fbf8!important;color:#21b9ad!important;}
#milestones .milestone:nth-child(7)::before{background:#f1edff!important;color:#8064ff!important;}
#milestones .milestone:nth-child(8)::before{background:#e9f7ff!important;color:#1982d9!important;}
#milestones .milestone .row{display:block!important;margin:0!important;padding:0!important;}
#milestones .milestone .ms-title{display:flex!important;align-items:center!important;min-height:40px!important;padding-left:52px!important;color:var(--navy)!important;font-family:"Montserrat",sans-serif!important;font-weight:800!important;font-size:13.5px!important;line-height:1.3!important;letter-spacing:-.1px!important;margin:0!important;}
#milestones .milestone .ms-title::before{content:counter(p2ms) ". "!important;white-space:pre!important;}
#milestones .milestone .ms-coins{display:inline-flex!important;align-items:center!important;gap:5px!important;margin:12px 0 0!important;height:auto!important;width:auto!important;padding:5px 12px!important;border-radius:999px!important;background:#FFF6E2!important;border:1px solid #F3E3B8!important;color:#8a5a12!important;font-family:"Montserrat",sans-serif!important;font-weight:800!important;font-size:11.5px!important;box-shadow:none!important;}
#milestones .milestone .ms-coins::before{content:"🪙"!important;font-size:12px!important;}
#milestones .milestone .muted{margin:14px 0 0!important;color:#42506a!important;font-size:12px!important;line-height:1.55!important;}
#milestones .milestone .ms-label{color:#1e5bb8!important;font-weight:800!important;}
#milestones .milestone .acceptance-title{display:block!important;margin:12px 0 0!important;color:var(--navy)!important;font-family:"Montserrat",sans-serif!important;font-weight:800!important;font-size:11.5px!important;}
#milestones .milestone ul{margin:6px 0 0!important;padding-left:16px!important;}
#milestones .milestone li{margin:4px 0!important;padding-left:0!important;color:#42506a!important;font-size:11.5px!important;line-height:1.5!important;list-style:disc!important;}
#milestones .milestone li::before{display:none!important;content:none!important;}

@media (max-width:1180px){ #milestones{grid-template-columns:repeat(3,1fr)!important;} }
@media (max-width:860px){ #milestones{grid-template-columns:repeat(2,1fr)!important;} .p2-feat{padding:8px 18px 32px;} }
@media (max-width:560px){ #milestones{grid-template-columns:1fr!important;} .p2-coins-head h2{font-size:24px;} .p2-coins-inner{padding:36px 16px 44px;} }

.p2-foot{width:100%;background:#eef2f8;text-align:center;padding:36px 20px 46px;border-top:1px solid rgba(10,46,93,.05);}
.p2-foot-logo{font-family:"Montserrat",sans-serif;font-weight:900;font-size:24px;color:var(--navy);letter-spacing:.5px;}
.p2-foot-tag{margin-top:8px;font-size:13.5px;color:#8a94a6;}


  </style>
</head>
<body>

  <?php $active_nav = "phase2"; include __DIR__ . "/includes/header.php"; ?>

  <section class="p2-welcome">
    <div class="p2-welcome-inner">
      <div class="p2-welcome-top">
        <div class="p2-welcome-copy">
          <span class="p2-badge">
            <span class="p2-badge-star">★</span>
            <span data-i18n="phase2_great_progress">Great Progress!</span>
          </span>

          <h1 class="p2-welcome-title">
            <span class="ttop" data-i18n="congratulations">Congratulations!</span>
            <span class="tbottom" data-i18n="moved_to_phase2">You've moved to Phase 2.</span>
          </h1>

          <p class="p2-welcome-text" data-i18n="phase2_intro_text">
            During this phase, you will focus on completing your individual project.
            Successfully finish your tasks and collect 20,000 coins to unlock the next stage
            and join the major project.
          </p>
        </div>

        <div class="p2-welcome-visual" aria-hidden="true">
          <svg viewBox="0 0 480 480" xmlns="http://www.w3.org/2000/svg" role="img">
            <defs>
              <linearGradient id="p2hex" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#2a4a77"/>
                <stop offset="1" stop-color="#152947"/>
              </linearGradient>
              <linearGradient id="p2rib" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#F8CE5B"/>
                <stop offset="1" stop-color="#E1A72E"/>
              </linearGradient>
              <filter id="p2disc" x="-40%" y="-40%" width="180%" height="180%">
                <feDropShadow dx="0" dy="16" stdDeviation="22" flood-color="#0A2E5D" flood-opacity="0.14"/>
              </filter>
              <path id="p2arc" d="M 92,140 A 178,178 0 0 1 388,140"/>
            </defs>

            <circle cx="240" cy="240" r="214" fill="none" stroke="#eef1f7" stroke-width="8" opacity="0.7"/>
            <circle cx="240" cy="240" r="205" fill="none" stroke="#e2e8f0" stroke-width="2"/>
            <circle cx="61" cy="141" r="7" fill="#0A2E5D"/>
            <circle cx="419" cy="141" r="7" fill="#F5B841"/>

            <text font-family="Montserrat, sans-serif" font-size="19" font-weight="800" letter-spacing="3.5" fill="#0A2E5D">
              <textPath href="#p2arc" startOffset="50%" text-anchor="middle" data-i18n="phase_unlocked_badge">PHASE UNLOCKED</textPath>
            </text>

            <circle cx="240" cy="244" r="152" fill="#ffffff" filter="url(#p2disc)"/>

            <polygon points="344,208 292,298 188,298 136,208 188,118 292,118" fill="url(#p2hex)"/>
            <polygon points="334,208 287,289 193,289 146,208 193,127 287,127" fill="none" stroke="#C9A574" stroke-width="2" opacity="0.4"/>
            <text x="240" y="208" font-family="Montserrat, sans-serif" font-size="118" font-weight="800" fill="#ffffff" text-anchor="middle" dominant-baseline="central">2</text>

            <path d="M 80,314 L 44,314 L 44,382 L 66,363 L 80,382 Z" fill="#C68B2C"/>
            <path d="M 400,314 L 436,314 L 436,382 L 414,363 L 400,382 Z" fill="#C68B2C"/>
            <path d="M 80,310 L 80,372 L 56,353 Z" fill="#B77E22"/>
            <path d="M 400,310 L 400,372 L 424,353 Z" fill="#B77E22"/>
            <path d="M 80,314 Q 240,306 400,314 L 400,358 Q 240,368 80,358 Z" fill="url(#p2rib)"/>
            <text x="240" y="339" font-family="Montserrat, sans-serif" font-size="32" font-weight="800" fill="#0A2E5D" text-anchor="middle" dominant-baseline="central" data-i18n="phase2_ribbon_label">Phase 2</text>
          </svg>
        </div>
      </div>

      <div class="p2-welcome-cards">
        <div class="p2-wcard">
          <span class="p2-wcard-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <rect x="3.2" y="8.2" width="17.6" height="3.8" rx="1" stroke="#FFC24A" stroke-width="1.7"/>
              <path d="M5 12v7.8a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V12" stroke="#FFC24A" stroke-width="1.7"/>
              <path d="M12 8v12.8" stroke="#FFC24A" stroke-width="1.7"/>
              <path d="M12 8S11.2 3.2 8.6 3.2 6.2 7.6 8.9 7.7C10.6 7.8 12 8 12 8Z" stroke="#FFC24A" stroke-width="1.7" stroke-linejoin="round"/>
              <path d="M12 8S12.8 3.2 15.4 3.2 17.8 7.6 15.1 7.7C13.4 7.8 12 8 12 8Z" stroke="#FFC24A" stroke-width="1.7" stroke-linejoin="round"/>
            </svg>
          </span>
          <div class="p2-wcard-body">
            <h3 data-i18n="phase2_whats_next">What's Next?</h3>
            <p data-i18n="phase2_whats_next_text">Keep going! Every task you complete brings you closer to something amazing.</p>
          </div>
        </div>

        <div class="p2-wcard p2-wcard-stats">
          <div class="p2-stat">
            <span class="p2-stat-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M4 15c0-1.5 3.6-2.7 8-2.7s8 1.2 8 2.7v2.2c0 1.5-3.6 2.7-8 2.7s-8-1.2-8-2.7V15Z" fill="#DFA02B"/>
                <ellipse cx="12" cy="15" rx="8" ry="2.7" fill="#F4C64E"/>
                <path d="M4 11c0-1.5 3.6-2.7 8-2.7s8 1.2 8 2.7v2.2c0 1.5-3.6 2.7-8 2.7s-8-1.2-8-2.7V11Z" fill="#DFA02B"/>
                <ellipse cx="12" cy="11" rx="8" ry="2.7" fill="#F4C64E"/>
                <path d="M4 7c0-1.5 3.6-2.7 8-2.7s8 1.2 8 2.7v2.2c0 1.5-3.6 2.7-8 2.7S4 10.7 4 9.2V7Z" fill="#DFA02B"/>
                <ellipse cx="12" cy="7" rx="8" ry="2.7" fill="#F4C64E"/>
              </svg>
            </span>
            <div>
              <span class="p2-stat-label" data-i18n="phase2_coins_collected">Coins Collected</span>
              <b class="p2-stat-value" id="heroCoins">+0</b>
            </div>
          </div>

          <div class="p2-stat-divider"></div>

          <div class="p2-stat p2-stat-milestone">
            <span class="p2-stat-label" data-i18n="phase2_next_milestone">Next Milestone</span>
            <b class="p2-stat-value" id="heroMilestone">20,000</b>
            <div class="p2-progress"><span id="heroProgress"></span></div>
            <span class="p2-progress-note"><span id="heroProgressPct">0</span>% <span data-i18n="phase2_to_phase3">to phase 3</span></span>
          </div>
        </div>
      </div>
    </div>
  </section>

  <div class="phase2-divider"></div>

  <section id="project-intro" class="p2-brief">
    <div class="p2-brief-inner">
      <div class="p2-brief-grid">
        <div class="p2-brief-copy">
          <h2 class="p2-brief-kicker"><span data-i18n="phase2">Phase2</span> - <span data-i18n="your_project">Your Project</span></h2>
          <h3 id="pTitle" class="p2-brief-title">&nbsp;</h3>
          <div class="p2-brief-rule"></div>
          <p id="pDesc" class="p2-brief-desc"></p>
          <div id="status" class="project-status-inline" data-i18n="loading_project">Loading project...</div>
        </div>

        <div id="projectBox" style="display:none">
          <div class="p2-brief-meta">
            <div class="p2-statc">
              <span class="p2-statc-ic p2-statc-ic-coin" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="12" cy="12" r="9" fill="#E7AE36"/><circle cx="12" cy="12" r="6.2" fill="none" stroke="#fff" stroke-width="1.5" stroke-dasharray="2.2 2.2"/></svg>
              </span>
              <div>
                <span class="p2-statc-label" data-i18n="project_coins">Project Coins</span>
                <b class="p2-statc-val" id="pCoins"></b>
              </div>
            </div>
            <div class="p2-statc">
              <span class="p2-statc-ic p2-statc-ic-id" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="6" y="4" width="12" height="17" rx="2" stroke="#2d6cdf" stroke-width="1.7"/><rect x="9" y="2.5" width="6" height="3.4" rx="1.2" fill="#2d6cdf"/><path d="M9 11h6M9 14.5h6M9 18h3.5" stroke="#2d6cdf" stroke-width="1.6" stroke-linecap="round"/></svg>
              </span>
              <div>
                <span class="p2-statc-label" data-i18n="project_id">Project ID</span>
                <b class="p2-statc-val" id="pId"></b>
              </div>
            </div>
            <div class="p2-statc">
              <span class="p2-statc-ic p2-statc-ic-pass" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M8 3l1.8 3.2M16 3l-1.8 3.2" stroke="#e8564f" stroke-width="1.7" stroke-linecap="round"/><circle cx="12" cy="15" r="6" fill="#f6c64f" stroke="#e8564f" stroke-width="1.6"/><path d="M12 12.3l.9 1.9 2 .3-1.5 1.4.4 2-1.8-1-1.8 1 .4-2-1.5-1.4 2-.3.9-1.9z" fill="#e8564f"/></svg>
              </span>
              <div>
                <span class="p2-statc-label" data-i18n="pass_score">Pass Score</span>
                <b class="p2-statc-val" id="pPass"></b>
              </div>
            </div>
          </div>

          <div class="p2-brief-stack">
            <h4 class="p2-stack-head" data-i18n="suggested_stack">Suggested Stack</h4>
            <div id="pStack" class="stack-pills-vertical"></div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <div class="p2-feat-wrap">
    <div class="p2-feat">
      <div class="p2-feat-card p2-feat-a">
        <div class="p2-feat-head">
          <span class="p2-feat-ic" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="4" y="4" width="7" height="7" rx="1.6" stroke="#fff" stroke-width="1.8"/><rect x="13" y="4" width="7" height="7" rx="1.6" stroke="#fff" stroke-width="1.8"/><rect x="4" y="13" width="7" height="7" rx="1.6" stroke="#fff" stroke-width="1.8"/><rect x="13" y="13" width="7" height="7" rx="1.6" stroke="#fff" stroke-width="1.8"/></svg>
          </span>
          <h3 class="p2-feat-title" data-i18n="deliverables">Deliverables</h3>
        </div>
        <div id="pDeliverables" class="p2-feat-body"></div>
      </div>

      <div class="p2-feat-card p2-feat-b">
        <div class="p2-feat-head">
          <span class="p2-feat-ic" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="#fff" xmlns="http://www.w3.org/2000/svg"><path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 17l-5.2 2.6 1-5.8L3.5 9.7l5.9-.9L12 3.5z"/></svg>
          </span>
          <h3 class="p2-feat-title" data-i18n="must_have">Must-have</h3>
        </div>
        <div id="pMust" class="p2-feat-body"></div>
      </div>

      <div class="p2-feat-card p2-feat-c">
        <div class="p2-feat-head">
          <span class="p2-feat-ic" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12 3.2 20.8 12 12 20.8 3.2 12 12 3.2z" stroke="#fff" stroke-width="1.9" stroke-linejoin="round"/></svg>
          </span>
          <h3 class="p2-feat-title" data-i18n="nice_to_have">Nice-to-have</h3>
        </div>
        <div id="pNice" class="p2-feat-body"></div>
      </div>
    </div>
  </div>

  <section class="p2-coins">
    <div class="p2-coins-inner">
      <div class="p2-coins-head">
        <h2 data-i18n="coins_distribution">Coins Distribution</h2>
        <p class="muted" data-i18n="milestones_note">Each milestone has a clear deliverable + an acceptance checklist.</p>
      </div>
      <div id="milestones"></div>
    </div>
  </section>

  <section class="p2-submit">
    <span class="p2-submit-dots" aria-hidden="true"></span>
    <div class="p2-submit-inner">
      <div id="submitBox" style="display:none">
        <h2 class="p2-submit-title" data-i18n="submit_project">Submit the Project</h2>

        <div class="p2-submit-field">
          <label data-i18n="repo_link_optional">GitHub/GitLab Link (optional if you uploaded a ZIP)</label>
          <div class="p2-input">
            <span class="p2-input-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M9.6 14.4 14.4 9.6M8.2 12.2 6.4 14a3 3 0 0 0 4.2 4.2l1.8-1.8M15.8 11.8 17.6 10a3 3 0 0 0-4.2-4.2l-1.8 1.8" stroke="#0A2E5D" stroke-width="1.7" stroke-linecap="round"/>
              </svg>
            </span>
            <input id="repoUrl" type="text" data-i18n-placeholder="repo_placeholder" placeholder="https://github.com/username/repo" />
          </div>
        </div>

        <div class="p2-submit-field">
          <label data-i18n="upload_zip_optional">Upload ZIP (optional if you provided a repo)</label>
          <div class="p2-input p2-input-file">
            <span class="p2-input-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M12 15.5V5m0 0-4 4m4-4 4 4M5 18.5h14" stroke="#0A2E5D" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
            </span>
            <input id="zipFile" type="file" accept=".zip" />
          </div>
        </div>

        <div class="p2-submit-field">
          <label data-i18n="notes_demo_run">Notes + Demo Video Link + Run Instructions</label>
          <div class="p2-input p2-input-area">
            <span class="p2-input-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M4 5.5h16v10H8.5L4 19z" stroke="#0A2E5D" stroke-width="1.7" stroke-linejoin="round"/>
                <path d="M8 9h8M8 12h5" stroke="#0A2E5D" stroke-width="1.7" stroke-linecap="round"/>
              </svg>
            </span>
            <textarea id="notes" data-i18n-placeholder="notes_placeholder" placeholder="How do I run the project? Demo link? Any notes?"></textarea>
          </div>
        </div>

        <button class="p2-submit-btn" id="submitBtn" data-i18n="submit_project_for_review">Submit the Project for Review</button>

        <div class="p2-submit-note">
          <span class="p2-submit-note-i" aria-hidden="true">i</span>
          <span><b data-i18n="phase2_note_label">Note:</b> <span data-i18n="phase2_submit_note_body">You must upload a ZIP file or provide a repository link.</span></span>
        </div>
      </div>

      <!-- "Review Result" box removed per design (refrences/d16084db-...jpg).
           Hidden #resultBox stub keeps the existing submit/status JS working, untouched. -->
      <div id="resultBox" hidden>
        <span id="resMeta"></span><span id="resFeedback"></span><span id="resFixes"></span>
      </div>
    </div>
  </section>

  <footer class="p2-foot">
    <div class="p2-foot-logo">QOYN</div>
    <div class="p2-foot-tag" data-i18n="phase2_footer_tagline">Keep learning. Keep building. Achieve more.</div>
  </footer>

<script>
  let REVIEW_MODE = "ai";

  const API_BASE = "../utbn-backend/api";
  let PROJECT_ID = null;
  let BASE_COINS = 2000;
  let MILESTONES = [];
  const PHASE3_REQUIRED_COINS = 20000;

  function el(id){ return document.getElementById(id); }
  function esc(s){ return (s ?? "").toString().replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m])); }

  function listToHtml(arr){
    if(!Array.isArray(arr) || arr.length===0) return '<span class="muted">' + t("dash") + '</span>';
    return '<ul>' + arr.map(x=>`<li>${esc(x)}</li>`).join('') + '</ul>';
  }

  // Small presentational icon per suggested-stack entry (names still come
  // from the real backend p.stack). Unknown tech -> generic code glyph.
  const STACK_ICONS = {
    "html":"🌐","html/css":"🌐","css":"🎨","javascript":"JS","js":"JS","typescript":"TS",
    "php":"🐘","mysql":"🗄️","sql":"🗄️","postgresql":"🗄️","mongodb":"🍃","python":"🐍",
    "git":"🔧","github":"🐙","docker":"🐳","react":"⚛️","vue":"💚","node":"🟩","node.js":"🟩",
    "express":"🚂","fastapi":"⚡","flask":"🔥","django":"🎸","pandas":"🐼","numpy":"🔢",
    "scikit-learn":"🤖","tensorflow":"🧠","pytorch":"🔥","rest api":"🔌","rest":"🔌",
    "auth/sessions":"🔐","jupyter":"📓","ui components":"🧩","fetch/rest":"🔌"
  };
  function stackIcon(name){
    return esc(STACK_ICONS[(name || "").toString().trim().toLowerCase()] || "‹/›");
  }

  // Backend rule (coins.php phase3_eligible): coins over the gate OR a passed
  // Phase 2 project. Remembered so later coin-only refreshes don't hide the
  // button; without it (older backend) the coin threshold alone applies.
  let phase3Eligible = false;
  function setPhase3CtaVisible(total, eligible){
  const btn = el("goPhase3TopBtn");
  if(!btn) return;
  if(eligible === true) phase3Eligible = true;
  const ok = phase3Eligible || Number(total) >= PHASE3_REQUIRED_COINS;
  btn.style.display = ok ? "inline-flex" : "none";
}

  function updateWelcomeStats(total){
    const safe = Number.isFinite(total) ? total : 0;
    const coinsEl = el("heroCoins");
    if(coinsEl) coinsEl.textContent = "+" + safe.toLocaleString("en-US");
    const msEl = el("heroMilestone");
    if(msEl) msEl.textContent = PHASE3_REQUIRED_COINS.toLocaleString("en-US");
    const pct = Math.max(0, Math.min(100, Math.round(safe / PHASE3_REQUIRED_COINS * 100)));
    const bar = el("heroProgress");
    if(bar) bar.style.width = pct + "%";
    const pctEl = el("heroProgressPct");
    if(pctEl) pctEl.textContent = pct;
  }

  async function loadPhase3Cta(){
    try{
      const coins = await fetch(`${API_BASE}/coins.php?_t=${Date.now()}`, {credentials:"include"});
      const j = await coins.json();
      const total = parseInt(j.coins_total || "0", 10);
      setPhase3CtaVisible(total, j.phase3_eligible);
      updateWelcomeStats(total);
    }catch(e){
      console.error("phase3 cta error", e);
    }
  }

  function renderProject(payload){
    const j = payload || {};
    const p = j.project || {};

    PROJECT_ID = j.project_id ?? PROJECT_ID;
    BASE_COINS = j.base_coins ?? BASE_COINS;

    el("projectBox").style.display = "";
    el("submitBox").style.display = "";

    el("status").textContent = "";
    el("pId").textContent = PROJECT_ID ?? "-";
    el("pCoins").textContent = Number(BASE_COINS ?? 2000).toLocaleString("en-US");
    el("pPass").textContent = p.pass_score ?? 70;
    el("pTitle").textContent = p.title || t("project");
    el("pDesc").textContent = p.description || "";

    const stack = Array.isArray(p.stack) ? p.stack : [];
    el("pStack").innerHTML = stack.length
      ? stack.map(x=>`<span class="pill"><span class="p2-stk-ic">${stackIcon(x)}</span>${esc(x)}</span>`).join('')
      : '<span class="muted">' + t("dash") + '</span>';
    el("pStack").className = "stack-pills-vertical";

    el("pDeliverables").innerHTML = listToHtml(p.deliverables);
    const scope = p.scope || {};
    el("pMust").innerHTML = listToHtml(scope.must_have);
    el("pNice").innerHTML = listToHtml(scope.nice_to_have);

    MILESTONES = Array.isArray(p.milestones) ? p.milestones : (Array.isArray(p.tasks) ? p.tasks : []);

    const box = el("milestones");
    box.innerHTML = "";
    MILESTONES.forEach(m=>{
      const title = m.title || m.question || `${t("milestone")} #${m.id ?? ""}`;
      const coins = m.coins ?? "";
      const deliverable = m.deliverable || m.expected || "";
      const acceptance = Array.isArray(m.acceptance) ? m.acceptance : [];

      const div = document.createElement("div");
      div.className = "milestone";
      const icons = ["📋","📊","☁️","⚙️","🔗","🗄️","🖥️","🚀"];
      div.setAttribute("data-icon", icons[box.children.length % icons.length]);
      div.innerHTML = `
        <div class="row">
          <b class="ms-title">${esc(title)}</b>
          <span class="ms-coins">${esc(coins)} ${t("coins")}</span>
        </div>
        ${deliverable ? `<div class="muted"><span class="ms-label">${t("deliverable")}:</span> ${esc(deliverable)}</div>` : ""}
        ${acceptance.length ? `
          <div>
            <span class="acceptance-title">${t("acceptance_checklist")}</span>
            <ul>${acceptance.map(a=>`<li>${esc(a)}</li>`).join("")}</ul>
          </div>` : ""}
      `;
      box.appendChild(div);
    });
  }

  async function loadProject(){
    try{
      const cached = localStorage.getItem("phase2_cached_project");
      if(cached){
        const payload = JSON.parse(cached);
        renderProject(payload);
      } else {
        el("status").textContent = t("loading_or_generating_project");
      }
    }catch(e){
      el("status").textContent = t("loading_or_generating_project");
    }

    let r;
    try{
      r = await fetch(`${API_BASE}/phase2_get_or_create_project.php`, {credentials:"include"});
    }catch(err){
      el("status").textContent = t("api_fetch_failed");
      console.error(err);
      return;
    }

    let j;
    try{
      j = await r.json();
    }catch(e){
      el("status").textContent = t("api_non_json");
      return;
    }

    if(!j.ok){
      el("status").textContent = "";
      return;
    }

    localStorage.setItem("phase2_cached_project", JSON.stringify(j));
    renderProject(j);
  }

  async function loadLastSubmission(){
    try{
      if(!PROJECT_ID) return;
      const r = await fetch(`${API_BASE}/phase2_status.php?project_id=${PROJECT_ID}&_t=${Date.now()}`, {credentials:"include"});
      const j = await r.json();
      if(!j.ok || !j.has) return;

      el("resultBox").style.display = "";
      const s = j.submission || {};

      if (s.status === "awaiting_company") {
        el("resultBox").style.display = "";
        el("resMeta").innerHTML = `
          <div style="margin-bottom:10px">${t("sent_to_company_waiting")}</div>
          <span class="pill">${t("status")}: <b>awaiting_company</b></span>
          <span class="pill">${t("submission_id")}: <b>${s.id}</b></span>
        `;
        el("resFeedback").textContent = t("waiting_company_review");
        el("resFixes").innerHTML = "";
        return;
      }

      const decision = s.decision || "";
      const cls = (decision === "PASS") ? "ok" : (decision === "FAIL" ? "bad" : "");

      const awarded = Number(s.coins_awarded ?? 0);
      const total   = Number(s.coins_total ?? 0);

      setPhase3CtaVisible(total);

      let coinMsg = "";
      if (decision === "PASS") {
        coinMsg = awarded > 0
          ? `${t("last_submit_added")} <b>${awarded}</b> ${t("coins")}.`
          : `${t("last_submit_passed_no_coins")}`;
      } else {
        coinMsg = `${t("last_submit_not_successful")}`;
      }

      el("resMeta").innerHTML = `
        <div style="margin-bottom:10px">${coinMsg}</div>
        <span class="pill">${t("score")}: <b>${s.score}</b></span>
        <span class="pill">${t("decision")}: <b class="${cls}">${decision}</b></span>
        <span class="pill">${t("coins_added")}: <b>${awarded}</b></span>
        <span class="pill">${t("coins_total")}: <b>${total}</b></span>
        <span class="pill">${t("submission_id")}: <b>${s.id}</b></span>
      `;
      el("resFeedback").textContent = s.feedback || "";
      const fixes = Array.isArray(s.fixes) ? s.fixes : [];
      el("resFixes").innerHTML = fixes.length
        ? "<h4>" + t("suggested_fixes") + "</h4><ul>" + fixes.map(x=>`<li>${esc(x)}</li>`).join("") + "</ul>"
        : "";

    }catch(e){
      console.error(e);
    }
  }

  async function submitProject(){
    if(!PROJECT_ID){ alert(t("no_project")); return; }

    const repo_url = (el("repoUrl").value || "").trim();
    const notes = (el("notes").value || "").trim();
    const f = el("zipFile").files[0];

    if(!repo_url && !f){ alert(t("must_upload_zip_or_repo")); return; }

    const fd = new FormData();
    fd.append("project_id", String(PROJECT_ID));
    fd.append("repo_url", repo_url);
    fd.append("notes", notes);
    fd.append("review_mode", REVIEW_MODE);
    if(f) fd.append("artifact", f);
    fd.append("review_mode", REVIEW_MODE);

    el("submitBtn").disabled = true;
    el("submitBtn").textContent = (REVIEW_MODE === "company") ? t("sending_to_company") : t("reviewing");

    try{
      const r = await fetch(`${API_BASE}/phase2_submit_project.php`, {
        method:"POST",
        credentials:"include",
        headers: { "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
        body: fd
      });
      const j = await r.json();
      if(!j.ok){ alert(t("error") + ": " + (j.error || "UNKNOWN")); return; }

      if (j.mode === "company" || j.status === "awaiting_company") {
        el("resultBox").style.display = "";
        el("resMeta").innerHTML = `
          <div style="margin-bottom:10px">${t("sent_project_to_company")}</div>
          <span class="pill">${t("status")}: <b>awaiting_company</b></span>
          <span class="pill">${t("submission_id")}: <b>${j.submission_id}</b></span>
        `;
        el("resFeedback").textContent = j.message || t("waiting_company_review");
        el("resFixes").innerHTML = "";
        return;
      }

      el("resultBox").style.display = "";
      const decision = j.decision || "";
      const cls = (decision === "PASS") ? "ok" : (decision === "FAIL" ? "bad" : "");

      const awarded = Number(j.coins_awarded ?? 0);
      const total   = Number(j.coins_total ?? 0);
      const prev    = Number(j.prev_best_total ?? 0);
      const bestNow = Number(j.new_best_total ?? Math.max(prev, total));

      setPhase3CtaVisible(bestNow);

      let coinMsg = "";
      if (decision === "PASS") {
        if (awarded > 0) {
          coinMsg = `${t("congrats_added")} <b>${awarded}</b> ${t("coins")}.`;
        } else {
          coinMsg = `${t("passed_no_extra_coins")} <b>${prev}</b> ${t("coins_or_more")}.`;
        }
      } else {
        coinMsg = `${t("coins_only_on_pass")}`;
      }

      el("resMeta").innerHTML = `
        <div style="margin-bottom:10px">${coinMsg}</div>
        <span class="pill">${t("score")}: <b>${j.score}</b></span>
        <span class="pill">${t("decision")}: <b class="${cls}">${decision}</b></span>
        <span class="pill">${t("coins_added_now")}: <b>${awarded}</b></span>
        <span class="pill">${t("eligible_this_submit")}: <b>${total}</b></span>
        <span class="pill">${t("prev_best")}: <b>${prev}</b></span>
        <span class="pill">${t("best_now")}: <b>${bestNow}</b></span>
        <span class="pill">${t("submission_id")}: <b>${j.submission_id}</b></span>
      `;
      el("resFeedback").textContent = j.feedback || "";
      const fixes = Array.isArray(j.fixes) ? j.fixes : [];
      el("resFixes").innerHTML = fixes.length
        ? "<h4>" + t("suggested_fixes") + "</h4><ul>" + fixes.map(x=>`<li>${esc(x)}</li>`).join("") + "</ul>"
        : "";
    } finally {
      el("submitBtn").disabled = false;
      el("submitBtn").textContent = t("submit_project_for_review");
    }
  }

  el("submitBtn").addEventListener("click", submitProject);

  (async ()=>{
    await loadPhase3Cta();
    await loadProject();
    await loadLastSubmission();
  })();
</script>
</body>
</html>