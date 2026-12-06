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
  <title data-i18n="company_phase1_page_title">Phase 1</title>
  <script src="assets/js/i18n.js"></script>
  <link rel="stylesheet" href="assets/css/style.css"/>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root{
      --navy:#082B5F;
      --navy2:#0B3675;
      --bg:#F5F7FB;
      --line:#E7ECF5;
      --text:#081D42;
      --muted:#66758E;
      --card:#FFFFFF;
      --shadow:0 18px 40px rgba(8,43,95,.07);
      --radius:18px;
      --yellow:#FFC24A;
      --danger:#E84C5A;
      --icon-blue-bg:#EAF1FF; --icon-blue:#2F6BFF;
      --icon-purple-bg:#F1EDFF; --icon-purple:#6D63FF;
      --icon-green-bg:#E9FBF3; --icon-green:#1FBE87;
    }
    *{box-sizing:border-box}
    html{scroll-behavior:smooth}
    body{margin:0;background:var(--bg);color:var(--text);font-family:"Poppins",Arial,sans-serif;overflow-x:hidden;display:block!important}
    /* This page's grid/flex layout was built LTR-only and never designed
       for a mirrored RTL flow (see the nav's own hardcoded direction:ltr
       above) -- same convention company.php uses for its own content
       sections. Forcing direction:ltr here keeps the exact existing layout
       in both languages; Arabic text still renders its own glyphs
       right-to-left correctly inside it. */
    .phase-page{width:100%;min-height:100vh;background:var(--bg);direction:ltr}

    /* ===== Header -- exact copy of company.php's nav-wrap/nav in its final,
       fixed/full-width form (logo, lang switch, nav-links, monkey). Written
       as the single final rule set (matching what company.php's own cascade
       resolves to) instead of a base-rule + override-layer pair, so the
       height/spacing can't be shorted by cascade ordering. Colors are
       hard-coded to company.php's own navy/blue since this page's --navy is
       a different value. Only the nav-links list is trimmed (see markup). ===== */
    .nav-wrap{position:fixed;top:0;left:0;right:0;width:100%;z-index:9999;padding:0;margin:0;background:rgba(255,255,255,.94);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);box-shadow:0 10px 34px rgba(8,42,94,.06);transition:.25s ease}
    .nav{width:100%;max-width:none;height:86px;margin:0;padding:0 clamp(28px,4vw,58px);display:flex;align-items:center;gap:22px;direction:ltr;background:transparent;border:0;border-bottom:1px solid rgba(8,42,94,.08);border-radius:0;box-shadow:none}
    .nav .logo{font-family:"Montserrat",sans-serif;font-weight:800;font-size:34px;letter-spacing:.8px;color:#082A5E;text-decoration:none;line-height:1}
    .nav-spacer{flex:1}
    .nav-links{display:flex;align-items:center;gap:36px;margin:0;padding:0;list-style:none;direction:ltr}
    .nav-links a{position:relative;display:inline-flex;align-items:center;min-height:38px;color:#111827;text-decoration:none;font-size:13px;font-weight:600;padding:7px 0;transition:.2s ease;white-space:nowrap}
    .nav-links a::after{content:"";position:absolute;left:50%;bottom:0;width:0;height:2px;background:#2F6BFF;transform:translateX(-50%);transition:.2s ease;border-radius:999px}
    .nav-links a:hover{color:#2F6BFF;transform:translateY(-1px)}
    .nav-links a:hover::after,.nav-links a.active::after{width:100%}
    .nav-login{padding:11px 24px!important;border:1px solid #D8E2F0;border-radius:999px;color:#082A5E!important;font-weight:800!important;box-shadow:0 6px 18px rgba(8,42,94,.03)}
    .nav-login::after{display:none}
    .nav-login:hover{background:#082A5E;color:#fff!important;transform:translateY(-2px)}
    .nav-monkey{width:43px;height:54px;object-fit:contain;display:block;flex:0 0 auto}
    .progress{position:absolute;top:0;left:0;height:3px;width:100%;background:transparent}
    .progress>div{height:100%;width:0%;background:#2F6BFF;transition:width .08s linear}
    .lang-dropdown{position:relative;display:inline-flex;align-items:center;justify-content:center}
    .lang-switch{position:relative;width:86px;height:46px;border-radius:999px;background:linear-gradient(180deg,#f4f6fa 0%,#e9edf3 100%);border:1px solid rgba(8,42,94,.10);box-shadow:inset 0 2px 4px rgba(255,255,255,.75),0 8px 18px rgba(15,23,42,.06);display:flex;align-items:center;justify-content:space-between;padding:5px;overflow:hidden;direction:ltr}
    .lang-switch-thumb{position:absolute;top:5px;left:5px;width:36px;height:36px;border-radius:50%;background:#082A5E;box-shadow:0 8px 18px rgba(8,42,94,.28),inset 0 1px 0 rgba(255,255,255,.20);transition:left .28s ease;z-index:1}
    .lang-switch.is-ar .lang-switch-thumb{left:45px}
    .lang-option{position:relative;z-index:2;width:36px;height:36px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-family:"Montserrat",sans-serif;font-size:14px;font-weight:800;letter-spacing:.2px;color:rgba(8,42,94,.42);transition:color .22s ease,transform .18s ease}
    .lang-option:hover{transform:scale(1.04)}
    .lang-option.active{color:#fff}
    @media (max-width:1100px){.nav{height:auto;min-height:78px;gap:14px}.nav-links{gap:16px}}
    @media (max-width:760px){.nav{padding:0 18px;overflow-x:auto}.nav-links{gap:14px}.nav-monkey{display:none}}
    @media (max-width:640px){.lang-switch{width:82px;height:44px}.lang-switch-thumb{width:34px;height:34px}.lang-switch.is-ar .lang-switch-thumb{left:43px}.lang-option{width:34px;height:34px;font-size:13px}}

    .phase-shell{width:min(1260px,calc(100% - 36px));margin:0 auto;padding:104px 0 42px}
    .back-btn{display:inline-flex;align-items:center;gap:8px;background:#fff;color:var(--navy)!important;border:1px solid #DDE5F0!important;border-radius:10px;padding:10px 20px;text-decoration:none;font-family:"Montserrat",sans-serif;font-weight:800;font-size:13px;box-shadow:0 8px 20px rgba(8,43,95,.06);transition:.2s ease}
    .back-btn:hover{transform:translateY(-2px);border-color:#C6D6EC!important;box-shadow:0 12px 26px rgba(8,43,95,.1)}
    .hero-head{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;text-align:left;padding:8px 0 22px}
    .hero-head h1{margin:0 0 8px;font-family:"Montserrat",sans-serif;font-size:36px;line-height:1;font-weight:900;color:var(--text);letter-spacing:-.6px}
    .steps-line{color:var(--navy);font-size:13px;font-weight:700}.steps-line:after{content:"";display:block;width:22px;height:3px;background:var(--yellow);border-radius:30px;margin:10px 0 0}
    .section-card{background:var(--card);border:1px solid rgba(8,43,95,.05);border-radius:var(--radius);box-shadow:var(--shadow);padding:26px 28px;margin:0 0 22px;position:relative;overflow:visible}
    .section-card.tall,.section-card.medium{min-height:auto}.section-card.center{min-height:auto;display:flex;align-items:center;justify-content:center;text-align:center}
    .section-title{display:flex;align-items:flex-start;gap:16px;margin-bottom:20px}
    .icon-box{width:56px;height:56px;min-width:56px;border-radius:16px;display:grid;place-items:center;background:var(--icon-blue-bg);color:var(--icon-blue)}
    .icon-box.icon-purple{background:var(--icon-purple-bg);color:var(--icon-purple)}
    .icon-box.icon-green{background:var(--icon-green-bg);color:var(--icon-green)}
    .section-title-text{min-width:0;flex:1}
    .title-row{display:flex;align-items:center;gap:10px}
    .step-num{width:26px;height:26px;min-width:26px;border-radius:50%;display:grid;place-items:center;background:var(--navy);color:#fff;font-family:"Montserrat",sans-serif;font-weight:900;font-size:12px;box-shadow:0 8px 16px rgba(8,43,95,.12)}
    h2{margin:0;font-family:"Montserrat",sans-serif;font-size:19px;line-height:1.25;font-weight:900;color:var(--text);letter-spacing:-.2px}.muted{color:var(--muted);font-size:13px;line-height:1.75;margin:0}.section-subtitle{margin-top:4px;color:var(--muted);font-size:12.5px}
    .form-panel{background:transparent;border:0;border-radius:0;padding:0;box-shadow:none}
    .row{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;align-items:start}.row.two{grid-template-columns:repeat(2,minmax(0,1fr))}.row.auto{display:flex;flex-wrap:wrap;gap:12px;align-items:center}.row.auto>*{flex:1;min-width:170px}
    .input,input.input,select.input,textarea.input,input[type="file"]{width:100%;height:42px;background:#fff;border:1px solid #DDE5F0;border-radius:10px;padding:0 14px;color:var(--text);font-family:"Poppins",Arial,sans-serif;font-size:13px;outline:0;box-shadow:inset 0 1px 0 rgba(255,255,255,.7);transition:.18s ease}textarea.input{height:auto;min-height:104px;padding:13px 14px;resize:vertical}input[type="file"]{padding:9px;background:#fff}.input:focus{border-color:#9DB7DF;box-shadow:0 0 0 4px rgba(44,116,229,.08)}
    .btn,.miniBtn,button,a.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;height:38px;border-radius:8px;border:1px solid rgba(8,43,95,.12)!important;background:var(--navy)!important;color:#fff!important;text-decoration:none;cursor:pointer;padding:0 18px;font-family:"Montserrat",sans-serif;font-size:12px;font-weight:900;white-space:nowrap;box-shadow:0 10px 22px rgba(8,43,95,.16);transition:.18s ease}.btn:hover,.miniBtn:hover,button:hover,a.btn:hover{background:var(--navy2)!important;transform:translateY(-1px);box-shadow:0 14px 28px rgba(8,43,95,.22)}.btn.danger{background:#fff!important;color:var(--danger)!important;border-color:#F3D7DB!important;box-shadow:0 8px 18px rgba(232,76,90,.06)}.btn.danger:hover{background:#FFF4F5!important;color:var(--danger)!important}
    .btnRow{display:flex;gap:12px;flex-wrap:wrap;align-items:center}.file-actions{display:grid;grid-template-columns:1fr 1.05fr 1fr 1fr;gap:14px;margin-top:20px}.wide-btn{width:100%;margin-top:12px}.label{display:block;margin:12px 0 7px;font-size:12px;font-weight:800;color:var(--text)}
    hr{border:0;border-top:1px dashed #DDE5F0;margin:22px 0}.quizItem{background:#FAFBFE!important;border:1px solid var(--line)!important;border-radius:14px!important;box-shadow:none!important;padding:18px!important;margin-top:12px}.list{margin:10px 0 0 0;padding-left:20px;color:var(--muted);font-size:13px;line-height:1.8}.msg{min-height:20px;margin-top:8px}.code-grid{display:grid;grid-template-columns:1.4fr .45fr .45fr;gap:12px}.textarea-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-top:12px}.submit-final{text-align:center}.submit-final .icon-card{width:96px;height:96px;margin:0 auto 18px;border-radius:26px;background:linear-gradient(135deg,#EEF4FF,#fff);display:grid;place-items:center;font-size:52px;box-shadow:0 18px 34px rgba(44,116,229,.10)}.submit-final h3{margin:0 0 8px;font-family:"Montserrat",sans-serif;font-size:22px;font-weight:900}.submit-final .btn{height:52px;min-width:230px;border-radius:10px;margin-top:18px}.footer-submit{display:none}.ps-block{margin-top:0}.cover-block{margin-top:18px}.cover-row{display:grid;grid-template-columns:1fr auto;gap:12px;align-items:center}.phase-grid{display:grid;grid-template-columns:1fr;gap:0;align-items:start}.phase-grid .section-card{margin:0 0 22px}.full{grid-column:1 / -1}
    @media(max-width:980px){.phase-grid{grid-template-columns:1fr}.row,.row.two,.code-grid,.textarea-grid,.file-actions,.cover-row{grid-template-columns:1fr}.hero-head{flex-direction:column}.hero-head h1{font-size:30px}.phase-shell{width:min(100% - 24px,1260px)}}
  </style>
  <link rel="stylesheet" href="assets/css/mobile-header.css">
</head>
<body>
<div class="phase-page">
<header class="nav-wrap" id="navWrap">
  <div class="progress"><div id="progressBar"></div></div>
  <nav class="nav">
    <a class="logo" href="company.php">QOYN</a>
    <div class="nav-spacer"></div>

    <div class="lang-dropdown" id="langDropdown">
      <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
        <span class="lang-switch-thumb" id="langSwitchThumb"></span>
        <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
        <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
      </div>
    </div>

    <ul class="nav-links" id="navLinks">
      <li><a href="company.php" data-i18n="nav_back">← Back</a></li>
      <li><a href="company_chat.php" data-i18n="nav_our_chat">Our Chat</a></li>
      <li><a href="company_dashboard.php" data-i18n="profile">Profile</a></li>
      <li><a href="login.html" class="nav-login" data-i18n="nav_logout">Logout</a></li>
    </ul>

    <img src="uploads/MONKEY.png" class="nav-monkey" alt="MONKEY Logo">
  </nav>
</header>
<script>
  // ===== Navbar scroll behavior + progress + language switch --
  // exact copy of company.php's own header scripts. =====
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
      window.addEventListener("scroll", updateScrollUI, { passive:true });
      updateScrollUI();
    }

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
<main class="phase-shell">
  <section class="hero-head">
    <div><h1 data-i18n="company_phase1_page_title">Phase 1</h1><div class="steps-line" data-i18n="company_phase1_steps_line">File/Playlist → Title → Upload Video → Questions → Submit</div></div>
  </section>
  <div class="phase-grid">
    <section class="section-card tall">
      <div class="section-title">
        <span class="icon-box" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none"><path d="M3 7.5 12 3l9 4.5-9 4.5-9-4.5Z" stroke="currentColor" stroke-width="1.7"/><path d="M6 10v4.5c0 1.7 2.7 3.5 6 3.5s6-1.8 6-3.5V10" stroke="currentColor" stroke-width="1.7"/></svg></span>
        <div class="section-title-text"><div class="title-row"><span class="step-num">1</span><h2 data-i18n="company_phase1_step1_title">File / Playlist</h2></div><p class="section-subtitle" data-i18n="company_phase1_step1_desc">Select a path then one of your cloned playlists, or use the main selector below.</p></div>
      </div>
      <div class="form-panel">
        <div class="row two" style="margin-bottom:12px">
          <select id="pathPicker" class="input"><option value="" data-i18n="company_phase1_select_path">Select Path...</option></select>
          <select id="playlistPicker" class="input" disabled><option value="" data-i18n="company_phase1_select_playlist">Select Playlist...</option></select>
        </div>
        <button id="openPicked" class="btn" type="button" disabled>▣ <span data-i18n="open">Open</span></button>
        <div class="row auto" style="margin-top:18px">
          <select class="input" id="playlistSelect"><option value="" data-i18n="company_phase1_loading_files">... Loading files</option></select>
          <button class="btn" type="button" id="btnNewPlaylist">＋ <span data-i18n="company_phase1_btn_add_file">Add File</span></button>
          <button class="btn" type="button" id="btnPublishPlaylist">✈ <span data-i18n="publish">Publish</span></button>
          <button class="btn danger" type="button" id="btnDeletePlaylist">🗑 <span data-i18n="delete">Delete</span></button>
        </div>
      </div>
      <div class="muted msg" id="plMsg"></div>
      <div class="cover-block">
        <label class="label" data-i18n="company_phase1_playlist_cover_label">صورة البلاي ليست (اختياري)</label>
        <div class="cover-row"><input type="file" id="playlistCover" accept="image/*"><button class="btn" type="button" id="btnSavePlaylistCover" data-i18n="company_phase1_btn_save_playlist_cover">حفظ صورة البلاي ليست</button></div>
        <div class="muted msg" id="plCoverMsg"></div>
      </div>
      <div id="plVideosMsg" class="muted msg"></div><ul id="plVideosList" class="list"></ul>
    </section>
    <section class="section-card medium">
      <div class="section-title">
        <span class="icon-box" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none"><path d="M3 7h13v10H3z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="m16 10.5 5-3v9l-5-3" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg></span>
        <div class="section-title-text"><div class="title-row"><span class="step-num">2</span><h2 data-i18n="company_phase1_step2_title">Video Title</h2></div><p class="section-subtitle" data-i18n="company_phase1_step2_desc">You cannot upload a video without a title.</p></div>
      </div>
      <input class="input" id="videoTitle" placeholder="Write a clear video title..." data-i18n-placeholder="company_phase1_video_title_placeholder"/>
      <div style="margin-top:14px"><button class="btn" type="button" id="btnSaveVideoTitle">▣ <span data-i18n="company_phase1_btn_save_video_title">Save Video Title</span></button></div>
      <div class="muted msg" id="videoTitleMsg"></div>
    </section>
    <section class="section-card medium">
      <div class="section-title">
        <span class="icon-box" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none"><path d="M12 15V4M12 4 8 8M12 4l4 4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 15v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></span>
        <div class="section-title-text"><div class="title-row"><span class="step-num">3</span><h2 data-i18n="company_phase1_step3_title">Upload Video</h2></div><p class="section-subtitle" data-i18n="company_phase1_step3_desc">After upload, a Video ID will appear and the video will be linked to the selected file.</p></div>
      </div>
      <label class="label" data-i18n="company_phase1_video_cover_label">صورة الغلاف (اختياري)</label>
      <div class="cover-row"><input type="file" id="coverImage" accept="image/*"><button class="btn" type="button" id="btnSaveVideoCover" data-i18n="company_phase1_btn_save_video_cover">حفظ غلاف الفيديو</button></div>
      <div class="muted msg" id="coverMsg"></div>
      <div class="muted" style="margin:8px 0 12px" data-i18n="company_phase1_cover_hint">يفضل 1280x720 أو أي صورة واضحة.</div>
      <div class="row two"><input class="input" type="file" id="videoFile" accept="video/*"/><button class="btn" id="btnUploadVideo" type="button">↥ <span data-i18n="company_phase1_btn_upload_video">Upload Video</span></button></div>
      <div class="muted msg" id="uploadMsg"></div><input type="hidden" id="currentVideoId" value=""/>
    </section>
    <section class="section-card medium">
      <div class="section-title">
        <span class="icon-box icon-purple" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none"><path d="M4 5h16v10H8l-4 4V5Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M11 9.2c0-1 .8-1.6 1.7-1.6.9 0 1.6.6 1.6 1.4 0 1.4-1.6 1.3-1.6 2.7" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><circle cx="12.3" cy="13.6" r=".9" fill="currentColor"/></svg></span>
        <div class="section-title-text"><div class="title-row"><span class="step-num">4</span><h2 data-i18n="company_phase1_step4_title">Video Questions + Answers</h2></div><p class="section-subtitle" data-i18n="company_phase1_step4_desc">Each question: 4 choices + correct answer + explanation (optional).</p></div>
      </div>
      <div class="btnRow"><button class="btn" type="button" id="btnAddQuestion">＋ <span data-i18n="company_phase1_btn_add_question">Add Question</span></button><button class="btn" type="button" id="btnSaveQuiz">▣ <span data-i18n="company_phase1_btn_save_questions">Save Questions</span></button></div>
      <div class="muted msg" id="quizMsg"></div><div id="quizList"></div>
    </section>
    <section class="section-card medium">
      <div class="section-title">
        <span class="icon-box icon-green" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none"><path d="m9 8-4 4 4 4M15 8l4 4-4 4M13 5l-2 14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
        <div class="section-title-text"><div class="title-row"><span class="step-num">5</span><h2 data-i18n="company_phase1_step5_title">Problem Solving (Code Writing)</h2></div><p class="section-subtitle" data-i18n="company_phase1_step5_desc" data-i18n-html="true">If you enable this section, students will see a box to write code and submit it.<br>Evaluation is done by AI by comparing it to your solution (it does not have to match your code 100%).</p></div>
      </div>
      <div class="ps-block"><div class="code-grid"><input class="input" id="codeTitle" placeholder="Problem title (e.g., Sum of Two Numbers)" data-i18n-placeholder="company_phase1_code_title_placeholder"/><select class="input" id="codeLang"><option value="python" data-i18n="company_phase1_lang_python">Python</option><option value="javascript" data-i18n="company_phase1_lang_javascript">JavaScript</option><option value="cpp" data-i18n="company_phase1_lang_cpp">C++</option><option value="java" data-i18n="company_phase1_lang_java">Java</option></select><input class="input" id="codeMaxCoin" type="number" min="1" max="1000" value="50" placeholder="Max coin" data-i18n-placeholder="company_phase1_max_coin_placeholder"/></div><textarea class="input" id="codePrompt" style="margin-top:12px" placeholder="Problem statement + requirements + input/output + examples" data-i18n-placeholder="company_phase1_problem_statement_placeholder"></textarea><div class="textarea-grid"><textarea class="input" id="codeStarter" placeholder="Starter code (optional)" data-i18n-placeholder="company_phase1_starter_code_placeholder"></textarea><textarea class="input" id="codeSolution" placeholder="Instructor solution (required)" data-i18n-placeholder="company_phase1_solution_placeholder"></textarea></div><div class="btnRow" style="margin-top:14px"><button class="btn" type="button" id="btnSaveCodeProblem">▣ <span data-i18n="company_phase1_btn_save_code">Save Coding Problem</span></button><button class="btn danger" type="button" id="btnDeleteCodeProblem">🗑 <span data-i18n="company_phase1_btn_delete_code">Delete Coding Problem</span></button></div><div class="muted msg" id="codeMsg"></div></div>
    </section>
    <section class="section-card center">
      <div class="submit-final"><div class="icon-card">📋</div><h3 data-i18n="company_phase1_submit_heading">You're almost done!</h3><p class="muted" data-i18n="company_phase1_submit_desc">Review your content and submit Phase 1 when ready.</p><button class="btn" type="button" id="btnSubmitPhase1"><span data-i18n="company_phase1_btn_submit">Submit Phase 1</span> ✈</button><div class="muted msg" id="submitMsg"></div></div>
    </section>
  </div>
</main>
</div>
<script src="assets/js/company.js"></script>

<script>
  // =========================================================
  // UI Text Fixes (without touching company.js) -- now driven by the
  // page's own i18n dictionary instead of a fixed EN target, so a row
  // company.js injects in Arabic gets the CURRENT language, not always
  // English.
  // =========================================================
  const tSafe = (key, fallback) => (typeof t === "function" ? t(key) : fallback);

  const placeholderMap = new Map([
    ["اكتب السوال هنا", "company_phase1_quiz_question_placeholder"],
    ["اكتب السؤال هنا", "company_phase1_quiz_question_placeholder"],
    ["اختيار A", "company_phase1_quiz_choice_a"],
    ["اختيار B", "company_phase1_quiz_choice_b"],
    ["اختيار C", "company_phase1_quiz_choice_c"],
    ["اختيار D", "company_phase1_quiz_choice_d"],
    ["الإجابة الصحيحة", "company_phase1_quiz_correct_answer"],
    ["اكتب الشرح هنا", "company_phase1_quiz_explanation_placeholder"],
  ]);
  // Reverse lookup so a placeholder already translated to English (or to
  // the dictionary's Arabic value) is still recognized on the next pass.
  const placeholderKeyByAnyValue = new Map();
  placeholderMap.forEach((key, arText) => {
    placeholderKeyByAnyValue.set(arText, key);
    placeholderKeyByAnyValue.set(tSafe(key, arText), key);
  });

  function translatePlaceholders(root=document){
    root.querySelectorAll("input[placeholder], textarea[placeholder]").forEach(el => {
      const ph = el.getAttribute("placeholder");
      const key = ph && placeholderKeyByAnyValue.get(ph);
      if (key) el.setAttribute("placeholder", tSafe(key, ph));
    });
  }

  function removeVideosHint(){
    const msg = document.getElementById("plVideosMsg");
    if(!msg) return;
    if(msg.textContent.includes("اختر ملف لعرض الفيديوهات")) msg.textContent = "";
    if(msg.textContent.toLowerCase().includes("videos in this file")) msg.textContent = "";
  }

  function translatePlaylistLoading(){
    const sel = document.getElementById("playlistSelect");
    if(!sel) return;
    const opt = sel.querySelector("option");
    if(opt && opt.textContent.includes("تعذر تحميل الملفات")) opt.textContent = tSafe("company_phase1_files_load_failed", "Failed to load files");
  }

  function fixArabicUI(){
    translatePlaceholders(document);
    removeVideosHint();
    translatePlaylistLoading();
  }

  // Initial run
  fixArabicUI();

  // Watch dynamic changes from company.js, and re-run on every language
  // switch so already-rendered rows (quiz questions, etc.) flip too.
  const obs = new MutationObserver(() => fixArabicUI());
  obs.observe(document.body, { childList:true, subtree:true });
  document.addEventListener("languageChanged", fixArabicUI);
  async function deletePlaylist(){
  const playlistId = parseInt(document.getElementById("playlistSelect")?.value || "0", 10);
  if (!playlistId) { setMsg("plMsg", tSafe("company_phase1_msg_pick_file_first","اختر ملفًا أولاً")); return; }
  if (!confirm(tSafe("company_phase1_confirm_delete_playlist","متأكد أنك تريد حذف هذا الملف وكل فيديوهاته؟"))) return;

  const r = await apiPostJson("partner_playlist_delete.php", { playlist_id: playlistId });
  if (!r.ok) { setMsg("plMsg", r.json?.error ? `${tSafe("company_phase1_error_prefix","خطأ: ")}${r.json.error}` : tSafe("company_phase1_msg_delete_failed","فشل الحذف")); return; }

  setMsg("plMsg", tSafe("company_phase1_msg_delete_success","تم حذف الملف ✅"), true);
  await loadPlaylists("");
  document.getElementById("plVideosList").innerHTML = "";
  document.getElementById("plVideosMsg").textContent = "";
}

document.getElementById("btnDeletePlaylist")?.addEventListener("click", deletePlaylist);

</script>
<script>
async function saveVideoCover(){
  const vid = parseInt(document.getElementById("currentVideoId")?.value || "0", 10);
  const file = document.getElementById("coverImage")?.files?.[0];
  const msgEl = document.getElementById("coverMsg");

  if (!vid) { msgEl.textContent = (typeof t === "function" ? t("company_phase1_msg_need_video") : "لازم تختار فيديو (اضغط Edit على الفيديو أولاً)"); return; }
  if (!file) { msgEl.textContent = (typeof t === "function" ? t("company_phase1_msg_need_cover_file") : "اختَر صورة غلاف أولاً"); return; }

  msgEl.textContent = (typeof t === "function" ? t("company_phase1_msg_saving_cover") : "جاري حفظ الغلاف...");

  const fd = new FormData();
  fd.append("video_id", String(vid));
  fd.append("cover", file);

  // Security hardening (QOYN Security Audit - Finding M2): send the
  // session's CSRF token, same existing pattern used elsewhere (e.g.
  // assets/js/settings.js's csrfHeaders()).
  const r = await fetch("/utbn-backend/api/partner_video_cover_update.php", {
    method: "POST",
    credentials: "include",
    headers: { "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
    body: fd
  });

  const j = await r.json().catch(()=>({}));
  if (!r.ok || !j.ok){
    msgEl.textContent = (typeof t === "function" ? t("company_phase1_failed_prefix") : "فشل: ") + (j.error || "ERROR");
    return;
  }

  msgEl.textContent = (typeof t === "function" ? t("company_phase1_msg_cover_saved") : "تم حفظ غلاف الفيديو ✅");
  // إذا بدك: reload للقائمة حتى تشوفه (حسب company.js كيف بعرض القائمة)
  // location.reload();
}

document.getElementById("btnSaveVideoCover")?.addEventListener("click", saveVideoCover);
</script>
<script>
(function(){
  const qs = new URLSearchParams(location.search);
  const pid = parseInt(qs.get("playlist_id") || "0", 10);
  if(!pid) return;

  const sel = document.getElementById("playlistSelect");
  if(!sel) return;

  // انتظر لحد ما company.js يحمّل الخيارات
  const t = setInterval(()=>{
    const opt = sel.querySelector(`option[value="${pid}"]`);
    if(opt){
      sel.value = String(pid);
      sel.dispatchEvent(new Event("change"));
      clearInterval(t);
    }
  }, 200);

  setTimeout(()=> clearInterval(t), 8000);
})();
</script>


<script>
const API = "/utbn-backend/api";

async function getJson(url){
  const r = await fetch(url, { credentials:"include" });
  const j = await r.json().catch(()=> ({}));
  if(!r.ok || !j.ok) throw j;
  return j;
}

(async function initPathPlaylistPicker(){
  const pathPicker = document.getElementById("pathPicker");
  const playlistPicker = document.getElementById("playlistPicker");
  const openBtn = document.getElementById("openPicked");

  if(!pathPicker || !playlistPicker || !openBtn) return;

  // حمّل المسارات المتاحة للشركة
  try{
    const paths = await getJson(`${API}/company_available_paths.php`);
    (paths.items || []).forEach(p=>{
      const opt = document.createElement("option");
      opt.value = p.id;
      opt.textContent = `${p.title} (ID: ${p.id})`;
      pathPicker.appendChild(opt);
    });
  }catch(e){
    console.error(e);
  }

  async function loadMyPlaylists(pathId){
    playlistPicker.innerHTML = `<option value="">${(typeof t === "function" ? t("company_phase1_select_playlist") : "اختر Playlist...")}</option>`;
    playlistPicker.disabled = true;
    openBtn.disabled = true;

    if(!pathId) return;

    try{
      const pls = await getJson(`${API}/company_my_playlists.php?path_id=${encodeURIComponent(pathId)}`);
      (pls.items || []).forEach(pl=>{
        const opt = document.createElement("option");
        opt.value = pl.id;
        opt.textContent = `${pl.name} (ID: ${pl.id})`;
        playlistPicker.appendChild(opt);
      });
      playlistPicker.disabled = false;
    }catch(e){
      console.error(e);
    }
  }

  pathPicker.onchange = ()=> loadMyPlaylists(pathPicker.value);

  playlistPicker.onchange = ()=>{
    openBtn.disabled = !playlistPicker.value;
  };

  openBtn.onclick = ()=>{
    const pid = playlistPicker.value;
    if(!pid) return;
    window.location.href = `company_phase1.php?playlist_id=${encodeURIComponent(pid)}`;
  };
})();
</script>
</body>
</html>



