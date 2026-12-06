<?php
require_once __DIR__ . "/../utbn-backend/api/session_bootstrap.php";

if (!isset($_SESSION["user_id"]) || !isset($_SESSION["role"]) || $_SESSION["role"] !== "student") {
  header("Location: login.html");
  exit;
}

$full_name = isset($_SESSION["full_name"]) ? trim($_SESSION["full_name"]) : "";
$email     = isset($_SESSION["email"]) ? trim($_SESSION["email"]) : "";
$avatar_initial = "U";
if ($full_name !== "") {
  $avatar_initial = mb_strtoupper(mb_substr($full_name, 0, 1, "UTF-8"), "UTF-8");
} elseif ($email !== "") {
  $avatar_initial = strtoupper(substr($email, 0, 1));
}
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title data-i18n="qpe_title">QOYN | AI Career Potential</title>
  <script src="assets/js/i18n.js"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root{
      --navy:#07285a;
      --blue:#2f80ff;
      --purple:#7c5cff;
      --pink:#bb62ff;
      --green:#23d18b;
      --yellow:#ffb928;
      --orange:#ff8b24;
      --cyan:#25c7f7;
      --red:#ff4d7d;
      --text:#07142e;
      --muted:#66758f;
      --soft:#f6f9fe;
      --line:#e8edf7;
      --card:#ffffff;
      --shadow:0 22px 60px rgba(20,48,90,.08);
      --shadow2:0 10px 28px rgba(30,70,120,.08);
      --radius:28px;
      --max:1320px;
    }
    *{box-sizing:border-box}
    body{
      margin:0;
      font-family:"Poppins",system-ui,sans-serif;
      color:var(--text);
      background:
        radial-gradient(circle at 6% 8%,rgba(124,92,255,.08),transparent 30%),
        radial-gradient(circle at 92% 18%,rgba(47,128,255,.10),transparent 30%),
        linear-gradient(180deg,#ffffff 0%,#f5f8fd 100%);
      min-height:100vh;
    }
    a{text-decoration:none;color:inherit}
    .page{max-width:var(--max);margin:0 auto;padding:150px 28px 70px}

    /* NAV - same style as student-dashboard, simplified */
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
    .nav{
      max-width: 1200px;
      margin: 0 auto;
      display:flex;
      align-items:center;
      gap:16px;
    }
    .logo{
      font-family:"Montserrat", sans-serif;
      font-weight:800;
      font-size:28px;
      letter-spacing:.5px;
      color:#0A2E5D;
      text-decoration:none;
      user-select:none;
    }
    .nav-spacer{flex:1}
    .nav-links{
      display:flex;
      align-items:center;
      gap:18px;
      margin:0;
      padding:0;
      list-style:none;
      justify-content:flex-end;
    }
    .nav-links a{
      position:relative;
      text-decoration:none;
      color:#111;
      font-weight:500;
      font-size:15px;
      padding:10px 14px;
      border-radius:999px;
      transition: color .2s ease, transform .2s ease, background .2s ease, font-weight .2s ease;
      white-space:nowrap;
    }
    .nav-links > li > a:hover{
      color:#FFC24A;
      transform:translateY(-2px);
      font-weight:700;
    }
    .nav-links a.active{
      background:#FFC24A;
      color:#fff !important;
      font-weight:800;
    }
    .nav-logout{
      border:1px solid rgba(10,46,93,.25);
      font-weight:700 !important;
      background:transparent;
    }
    .nav-logout:hover{
      background:#0A2E5D;
      color:#fff !important;
    }
    .lang-dropdown{position:relative;display:inline-flex;align-items:center;justify-content:center}
    .lang-switch{position:relative;width:86px;height:46px;border-radius:999px;background:linear-gradient(180deg,#f4f6fa 0%,#e9edf3 100%);border:1px solid rgba(8,42,94,.10);box-shadow:inset 0 2px 4px rgba(255,255,255,.75),0 8px 18px rgba(15,23,42,.06);display:flex;align-items:center;justify-content:space-between;padding:5px;overflow:hidden;direction:ltr}
    .lang-switch-thumb{position:absolute;top:5px;left:5px;width:36px;height:36px;border-radius:50%;background:var(--navy);box-shadow:0 8px 18px rgba(8,42,94,.28),inset 0 1px 0 rgba(255,255,255,.20);transition:left .28s ease;z-index:1}
    .lang-switch.is-ar .lang-switch-thumb{left:45px}
    .lang-option{position:relative;z-index:2;width:36px;height:36px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-family:"Montserrat",sans-serif;font-size:14px;font-weight:800;letter-spacing:.2px;color:rgba(8,42,94,.42);transition:color .22s ease,transform .18s ease}
    .lang-option:hover{transform:scale(1.04)}
    .lang-option.active{color:#fff}
    @media (max-width:640px){.lang-switch{width:82px;height:44px}.lang-switch-thumb{width:34px;height:34px}.lang-switch.is-ar .lang-switch-thumb{left:43px}.lang-option{width:34px;height:34px;font-size:13px}}
    /* This page's grid/flex layout was built LTR-only (matches company.php's
       own convention of forcing direction:ltr on its content sections) --
       keep the exact existing layout in both languages; Arabic text still
       renders its own glyphs right-to-left correctly inside it. */
    .page{direction:ltr}

    /* HERO */
    .hero{
      background:rgba(255,255,255,.92);
      border:1px solid rgba(12,45,98,.07);
      border-radius:32px;
      box-shadow:var(--shadow);
      padding:34px 40px;
      display:grid;
      grid-template-columns:1.05fr 310px .85fr;
      gap:36px;
      align-items:center;
      min-height:255px;
      position:relative;
      overflow:hidden;
    }
    .hero:before{
      content:"";
      position:absolute;
      inset:auto auto -150px 45%;
      width:420px;height:420px;
      background:radial-gradient(circle,rgba(124,92,255,.13),transparent 60%);
      pointer-events:none;
    }
    .tag{
      display:inline-flex;
      align-items:center;
      gap:8px;
      padding:9px 14px;
      border-radius:999px;
      background:#f5f7fb;
      border:1px solid #edf1f7;
      color:var(--navy);
      font-size:13px;
      font-weight:800;
      margin-bottom:16px;
    }
    h1{margin:0 0 12px;font-family:"Montserrat";font-size:40px;line-height:1.08;letter-spacing:-.9px;color:var(--navy)}
    .gradient-text{background:linear-gradient(90deg,var(--blue),var(--purple),var(--pink));-webkit-background-clip:text;background-clip:text;color:transparent}
    .hero p{margin:0;color:#40506b;line-height:1.9;font-size:15px;max-width:560px}
    .date-line{margin-top:26px;display:flex;gap:12px;align-items:center;color:#64748b;font-size:14px}
    .help-btn{
      border:1px solid #dce5f2;
      background:#fff;
      color:var(--navy);
      padding:10px 16px;
      border-radius:14px;
      font-weight:800;
      cursor:pointer;
      box-shadow:0 10px 20px rgba(12,45,98,.04);
    }
    .score-wrap{display:grid;place-items:center;position:relative;z-index:1}
    .ring{
      width:220px;height:220px;border-radius:50%;
      display:grid;place-items:center;
      background:conic-gradient(var(--yellow) 0deg,var(--purple) 0deg,#eef3fb 0deg);
      box-shadow:0 18px 45px rgba(124,92,255,.18);
      position:relative;
    }
    .ring:after{content:"";position:absolute;width:162px;height:162px;border-radius:50%;background:#fff;box-shadow:inset 0 0 0 1px #eff3f9}
    .score-text{position:relative;z-index:2;text-align:center}.score-text b{display:block;font-family:"Montserrat";font-size:58px;line-height:1;color:var(--navy)}.score-text span{font-weight:800;color:#61708b}
    .status h3{margin:0 0 12px;color:#f59e0b;font-family:"Montserrat";font-size:19px}.status p{font-size:14px;max-width:330px}.status .help-btn{margin-top:16px}

    /* GENERAL CARDS */
    .grid-top{display:grid;grid-template-columns:1fr 1fr 1fr;gap:18px;margin-top:18px}
    .grid-main{display:grid;grid-template-columns:2fr .9fr;gap:18px;margin-top:18px}
    .card{
      background:rgba(255,255,255,.92);
      border:1px solid rgba(12,45,98,.08);
      border-radius:24px;
      box-shadow:var(--shadow2);
      padding:24px;
    }
    .card-head{display:flex;align-items:center;justify-content:space-between;gap:14px;margin-bottom:18px}
    .card h2{font-family:"Montserrat";font-size:19px;margin:0;color:var(--navy)}
    .mini-help{width:24px;height:24px;border-radius:50%;border:1px solid #cfd9ea;background:#fff;color:var(--navy);font-weight:900;cursor:pointer}
    .text-link{border:0;background:transparent;color:#315bff;font-weight:800;cursor:pointer}

    /* PROGRESS */
    .progress-card{min-height:214px}.progress-numbers{display:flex;gap:38px;margin:4px 0 12px}.big-percent{font-family:"Montserrat";font-size:25px;font-weight:900;color:var(--purple)}.big-percent.green{color:var(--green)}.big-percent small{display:block;font-size:11px;color:#5d6b82;margin-top:4px}.chart{height:92px;border-left:1px solid #d9e2ef;border-bottom:1px solid #d9e2ef;position:relative;margin-top:8px;background:linear-gradient(180deg,transparent,rgba(124,92,255,.04))}.chart svg{width:100%;height:100%;overflow:visible}.chart-caption{color:#627089;font-size:13px;margin-top:12px;line-height:1.6}

    /* PATHS */
    .path-list,.strength-list,.factor-list{display:grid;gap:12px}.path-item,.strength-item,.factor-item{
      display:grid;grid-template-columns:44px 1fr auto;gap:13px;align-items:center;
      background:#fbfcff;border:1px solid #e8eef7;border-radius:16px;padding:10px 12px;
    }
    .icon{width:42px;height:42px;border-radius:13px;display:grid;place-items:center;color:#fff;font-weight:900;box-shadow:0 10px 24px rgba(124,92,255,.16)}
    .icon.purple{background:linear-gradient(135deg,#906cff,#5d45f6)}.icon.blue{background:linear-gradient(135deg,#36a7ff,#2b7bff)}.icon.green{background:linear-gradient(135deg,#42e899,#23bd76)}.icon.yellow{background:#fff7e3;color:#f59e0b}.icon.pink{background:#fff0f6;color:#ff4d8b}.icon.orange{background:#fff3e8;color:#ff8b24}
    .item-title{font-weight:900;color:var(--navy);font-size:14px}.item-bar{height:6px;background:#e8edf5;border-radius:999px;margin-top:7px;overflow:hidden}.item-fill{height:100%;border-radius:999px;background:linear-gradient(90deg,var(--purple),var(--cyan));width:0;transition:width .7s ease}.item-percent{font-weight:900;color:#07142e}
    .strength-item{grid-template-columns:44px 1fr auto}.strength-item .score-pill{background:#e9fff5;color:#10a368;border-radius:999px;padding:7px 11px;font-weight:900}

    /* FACTORS */
    .factor-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.factor-item{grid-template-columns:44px 1fr 52px}.factor-item .item-bar{height:7px}

    /* RIGHT */
    .side{display:grid;gap:18px}.action-card{display:grid;grid-template-columns:1fr 120px;gap:12px;align-items:center}.target{width:112px;height:112px;border-radius:50%;background:radial-gradient(circle,#fff 35%,#f2eaff 36%,#fff 70%);display:grid;place-items:center;font-size:48px;color:var(--purple);justify-self:end}.action-card p,.data-card p{margin:0;color:#46556e;line-height:1.8}.start-btn{margin-top:16px;border:0;background:linear-gradient(90deg,#3f3aff,#b14cff);color:#fff;border-radius:14px;height:46px;width:100%;font-weight:900;cursor:pointer;box-shadow:0 16px 30px rgba(124,92,255,.22)}
    .data-card{display:grid;grid-template-columns:80px 1fr;gap:16px;align-items:center}.data-icon{width:74px;height:74px;border-radius:20px;background:#f3f7ff;display:grid;place-items:center;font-size:35px;color:var(--purple)}.data-card b{font-family:"Montserrat";font-size:33px;color:#2f80ff;display:block}.data-card strong{display:block;color:var(--navy);font-size:16px}

    .how-card{margin-top:18px}.steps{display:grid;grid-template-columns:repeat(5,1fr);gap:12px}.step{text-align:center}.step .circle{width:60px;height:60px;border-radius:20px;margin:0 auto 10px;background:#f5f7ff;border:1px solid #e7edf8;display:grid;place-items:center;font-size:26px}.step p{margin:0;color:#4c5c76;font-size:13px;font-weight:700;line-height:1.5}.privacy{text-align:center;color:#7a8597;font-size:13px;margin-top:16px}

    .modal-backdrop{display:none;position:fixed;inset:0;background:rgba(7,20,46,.38);z-index:100;align-items:center;justify-content:center;padding:20px}.modal-backdrop.show{display:flex}.modal{max-width:560px;background:#fff;border-radius:24px;padding:26px;box-shadow:0 28px 80px rgba(7,20,46,.22)}.modal h3{margin:0 0 10px;color:var(--navy);font-family:"Montserrat"}.modal p{color:#4a5870;line-height:1.8;margin:0}.close{margin-top:18px;border:0;background:var(--navy);color:#fff;border-radius:13px;padding:12px 18px;font-weight:900;cursor:pointer}
    .loading{display:none;text-align:center;padding:24px;color:var(--navy);font-weight:900}.loading.show{display:block}.spinner{width:26px;height:26px;border-radius:50%;border:4px solid #dfe8f7;border-top-color:var(--purple);display:inline-block;vertical-align:middle;margin-right:9px;animation:spin .75s linear infinite}@keyframes spin{to{transform:rotate(360deg)}}.error{display:none;background:#fff1f2;color:#be123c;border:1px solid #fecdd3;border-radius:18px;padding:15px;margin-top:14px}.error.show{display:block}.results{display:none}.results.show{display:block;animation:fade .3s ease both}@keyframes fade{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}

    @media(max-width:1100px){.hero{grid-template-columns:1fr;text-align:left}.grid-top,.grid-main{grid-template-columns:1fr}.factor-grid,.steps{grid-template-columns:1fr 1fr}.status{max-width:100%}.score-wrap{order:2}.status{order:3}}
    @media(max-width:700px){.page{padding:120px 16px 40px}.nav-wrap{padding:12px 14px;background:rgba(255,255,255,.94);backdrop-filter:blur(10px);box-shadow:0 10px 30px rgba(0,0,0,.08)}.nav{gap:10px}.nav-links{gap:8px}.nav-links a{font-size:14px;padding:9px 12px}.logo{font-size:30px}.hero{padding:24px}.hero h1{font-size:32px}.factor-grid,.steps{grid-template-columns:1fr}.action-card,.data-card{grid-template-columns:1fr}.target{justify-self:start}.ring{width:190px;height:190px}.ring:after{width:140px;height:140px}.score-text b{font-size:46px}}
  </style>
  <!-- Phone header layout (see the file's header comment). -->
  <link rel="stylesheet" href="assets/css/mobile-header.css">
</head>
<body>
  <header class="nav-wrap" id="navWrap">
    <nav class="nav">
      <a class="logo" href="student-dashboard.php#home">QOYN</a>

      <div class="nav-spacer"></div>

      <div class="lang-dropdown" id="langDropdown">
        <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
          <span class="lang-switch-thumb" id="langSwitchThumb"></span>
          <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
          <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
        </div>
      </div>

      <ul class="nav-links" id="navLinks">
        <li><a href="student-dashboard.php#home" class="active" data-i18n="nav_home">Home</a></li>
        <li><a href="#" id="logoutBtn" class="nav-logout" data-i18n="nav_logout">Logout</a></li>
      </ul>
    </nav>
  </header>

  <main class="page">
    <section class="hero">
      <div>
        <div class="tag" data-i18n="qpe_tag">🧠 QOYN Potential Engine</div>
        <h1 data-i18n="qpe_hero_title" data-i18n-html="true">Your AI <span class="gradient-text">Career Potential</span></h1>
        <p data-i18n="qpe_hero_desc">تحليل ذكي مبني على بياناتك الحقيقية داخل QOYN لتحديد مستواك الحالي وتوقع فرصك المهنية وخطواتك القادمة نحو المستقبل.</p>
        <div class="date-line">▣ <span data-i18n="qpe_last_update">آخر تحديث: اليوم</span> <button class="help-btn" data-help-key="qpe_how_calc_help" data-i18n="qpe_how_calc_btn">كيف نحسب النتيجة؟ ⓘ</button></div>
      </div>
      <div class="score-wrap">
        <div class="ring" id="scoreRing"><div class="score-text"><b id="qpeScore">0</b><span>/100</span></div></div>
      </div>
      <div class="status">
        <h3 id="potentialLabel" data-i18n="qpe_potential_analyzing">Analyzing...</h3>
        <p id="shortStatus" data-i18n="qpe_short_status_default">استمر في التعلم وزد من نشاطك للحصول على تقييم أدق.</p>
        <button class="help-btn" data-help-key="qpe_what_means_help" data-i18n="qpe_what_means_btn">ما معنى هذا؟ ⓘ</button>
      </div>
    </section>

    <div class="loading" id="loading"><span class="spinner"></span><span data-i18n="qpe_loading">QPE is analyzing your real data...</span></div>
    <div class="error" id="errorBox"></div>

    <section class="results" id="results">
      <div class="grid-top">
        <article class="card progress-card">
          <div class="card-head"><h2 data-i18n="qpe_progress_card_title">تطورك المتوقع</h2><button class="mini-help" data-help-key="qpe_progress_help">?</button></div>
          <div class="progress-numbers"><div class="big-percent" id="after30">0%<small data-i18n="qpe_after_30">بعد 30 يوم</small></div><div class="big-percent green" id="after90">0%<small data-i18n="qpe_after_90">بعد 90 يوم</small></div></div>
          <div class="chart"><svg viewBox="0 0 300 90" preserveAspectRatio="none"><defs><linearGradient id="g" x1="0" x2="1"><stop offset="0" stop-color="#7c5cff"/><stop offset=".55" stop-color="#2f80ff"/><stop offset="1" stop-color="#23d18b"/></linearGradient></defs><polyline id="progressLine" fill="none" stroke="url(#g)" stroke-width="4" points="0,74 45,60 95,58 150,48 205,50 250,40 300,26"/><polygon id="progressArea" fill="rgba(124,92,255,.08)" points="0,90 0,74 45,60 95,58 150,48 205,50 250,40 300,26 300,90"/></svg></div>
          <div class="chart-caption" data-i18n="qpe_progress_caption">استمر بهذا المعدل وسترى تحسنًا ملحوظًا خلال الأسابيع القادمة.</div>
        </article>

        <article class="card">
          <div class="card-head"><h2 data-i18n="qpe_career_paths_title">أفضل المسارات المهنية</h2><button class="text-link" data-help-key="qpe_career_paths_help" data-i18n="qpe_view_all_paths">عرض كل المسارات</button></div>
          <div class="path-list" id="careerPaths"></div>
        </article>

        <article class="card">
          <div class="card-head"><h2 data-i18n="qpe_strengths_title">أقوى نقاطك</h2><button class="text-link" data-help-key="qpe_strengths_help" data-i18n="qpe_view_details">عرض التفاصيل</button></div>
          <div class="strength-list" id="strengths"></div>
        </article>
      </div>

      <div class="grid-main">
        <article class="card">
          <div class="card-head"><h2 data-i18n="qpe_factors_title">عوامل التقييم الرئيسية</h2><button class="mini-help" data-help-key="qpe_factors_help">?</button></div>
          <div class="factor-grid" id="factors"></div>
        </article>

        <aside class="side">
          <article class="card action-card">
            <div><div class="card-head"><h2 data-i18n="qpe_next_action_title">خطوتك التالية</h2><button class="mini-help" data-help-key="qpe_next_action_help">?</button></div><p id="nextAction">-</p><button class="start-btn" onclick="location.href='student-dashboard.php#home'" data-i18n="qpe_start_now_btn">ابدأ الآن 🚀</button></div>
            <div class="target">◎</div>
          </article>

          <article class="card data-card">
            <div class="data-icon">▣</div>
            <div><div class="card-head" style="margin:0 0 4px"><h2 data-i18n="qpe_data_level_title">مستوى البيانات</h2><button class="mini-help" data-help-key="qpe_data_level_help">?</button></div><b id="evidenceScore">0%</b><strong id="evidenceLabel" data-i18n="qpe_data_level_title">قوة البيانات</strong><p data-i18n="qpe_evidence_desc">التحليل مبني على بيانات حقيقية من حسابك.</p></div>
          </article>
        </aside>
      </div>

      <article class="card how-card">
        <div class="card-head"><h2 data-i18n="qpe_how_title">كيف يحسب QPE نتيجتك؟</h2><button class="mini-help" data-help-key="qpe_how_help">?</button></div>
        <div class="steps">
          <div class="step"><div class="circle">▰</div><p data-i18n="qpe_step1">نجمع بياناتك الحقيقية فقط</p></div>
          <div class="step"><div class="circle">✦</div><p data-i18n="qpe_step2">نحول البيانات لعوامل واضحة</p></div>
          <div class="step"><div class="circle">⚙</div><p data-i18n="qpe_step3">نطبق خوارزمية قابلة للتفسير</p></div>
          <div class="step"><div class="circle">↗</div><p data-i18n="qpe_step4">نستخدم توقع تكيفي حسب تقدمك</p></div>
          <div class="step"><div class="circle">🎯</div><p data-i18n="qpe_step5">نعطيك أفضل خطوة تالية</p></div>
        </div>
        <div class="privacy" data-i18n="qpe_privacy_note">جميع المقارنات مع الطلاب تتم بشكل مجهول وبدون أي بيانات شخصية 🔒</div>
      </article>
    </section>
  </main>

  <div class="modal-backdrop" id="modalBackdrop">
    <div class="modal"><h3 id="modalTitle">شرح</h3><p id="modalText"></p><button class="close" id="modalClose" data-i18n="qpe_modal_close">تمام</button></div>
  </div>

  <script>
    const navWrap = document.getElementById('navWrap');
    function updateNav(){
      if(window.scrollY > 10) navWrap?.classList.add('scrolled');
      else navWrap?.classList.remove('scrolled');
    }
    updateNav();
    window.addEventListener('scroll', updateNav, {passive:true});

    document.getElementById('logoutBtn')?.addEventListener('click', async function(e){
      e.preventDefault();
      try{ await fetch('/utbn-backend/api/logout.php', {method:'POST', credentials:'include'}); }catch(err){}
      window.location.href = 'login.html';
    });

    const loading = document.getElementById('loading');
    const results = document.getElementById('results');
    const errorBox = document.getElementById('errorBox');
    const modalBackdrop = document.getElementById('modalBackdrop');
    const modalText = document.getElementById('modalText');

    function tSafe(key, fallback){ return (typeof t === 'function') ? t(key) : (fallback || key); }

    function showHelp(text){ modalText.textContent = text; modalBackdrop.classList.add('show'); }
    document.querySelectorAll('[data-help-key]').forEach(btn => btn.addEventListener('click', () => showHelp(tSafe(btn.dataset.helpKey))));
    document.getElementById('modalClose').addEventListener('click', () => modalBackdrop.classList.remove('show'));
    modalBackdrop.addEventListener('click', e => { if(e.target === modalBackdrop) modalBackdrop.classList.remove('show'); });

    // The backend (qpe_analyze.php) always returns a small fixed English
    // vocabulary for these three fields -- not free-form student/DB text --
    // so they're safe to map to translation keys by exact string match,
    // rather than left untranslated or blindly re-translated as if they
    // were arbitrary user content.
    const POTENTIAL_LABEL_KEYS = {
      'Very High Potential': 'qpe_potential_very_high',
      'High Potential': 'qpe_potential_high',
      'Medium Potential': 'qpe_potential_medium',
      'Needs More Real Data': 'qpe_potential_low',
    };
    const FACTOR_LABEL_KEYS = {
      'Projects Quality': 'qpe_factor_projects',
      'Skills & Knowledge': 'qpe_factor_skills',
      'Learning Velocity': 'qpe_factor_velocity',
      'Consistency': 'qpe_factor_consistency',
      'Problem Solving': 'qpe_factor_problem_solving',
      'Interview / CV Readiness': 'qpe_factor_interview',
      'Market Match': 'qpe_factor_market',
    };
    const CAREER_PATH_NAME_KEYS = {
      'AI Engineer': 'qpe_career_ai_engineer',
      'Backend AI Developer': 'qpe_career_backend_ai',
      'Data Scientist': 'qpe_career_data_scientist',
      'LLM App Developer': 'qpe_career_llm_dev',
    };
    function translateFixedLabel(map, label){
      const key = map[label];
      return key ? tSafe(key, label) : label; // unrecognized value -> shown as-is, never guessed
    }

    function setRing(score){
      const deg = Math.max(0, Math.min(100, Number(score)||0)) * 3.6;
      document.getElementById('scoreRing').style.background = `conic-gradient(#ffb928 0deg, #7c5cff ${deg}deg, #eef3fb ${deg}deg)`;
    }
    function iconClass(i){ return ['purple','blue','green','yellow','pink','orange'][i % 6]; }
    function iconText(name, i){
      const icons = ['</>','🧠','▥','⚙','✦','▣'];
      return icons[i % icons.length];
    }
    function pathItem(x, i){
      const name = translateFixedLabel(CAREER_PATH_NAME_KEYS, x.name);
      return `<div class="path-item"><div class="icon ${iconClass(i)}">${iconText(x.name,i)}</div><div><div class="item-title">${name}</div><div class="item-bar"><div class="item-fill" style="width:${x.match}%"></div></div></div><div class="item-percent">${x.match}%</div></div>`;
    }
    function strengthItem(x, i){
      const label = translateFixedLabel(FACTOR_LABEL_KEYS, x.label);
      return `<div class="strength-item"><div class="icon ${iconClass(i)}">${iconText(x.label,i)}</div><div class="item-title">${label}</div><div class="score-pill">${x.score}%</div></div>`;
    }
    function factorItem(f, i){
      const label = translateFixedLabel(FACTOR_LABEL_KEYS, f.label);
      return `<div class="factor-item"><div class="icon ${iconClass(i)}">${iconText(f.label,i)}</div><div><div class="item-title">${label}</div><div class="item-bar"><div class="item-fill" style="width:${f.score}%"></div></div></div><div class="item-percent">${f.score}%</div></div>`;
    }

    let LAST_QPE_DATA = null;
    function renderQPE(data){
      LAST_QPE_DATA = data;
      const qpe = Number(data.qpe_score || 0);
      document.getElementById('qpeScore').textContent = qpe;
      document.getElementById('potentialLabel').textContent = translateFixedLabel(POTENTIAL_LABEL_KEYS, data.potential_label || 'Potential');
      document.getElementById('shortStatus').textContent = qpe < 50 ? tSafe('qpe_status_low') : tSafe('qpe_status_ok');
      document.getElementById('after30').innerHTML = `${data.expected?.after_30_days ?? 0}%<small>${tSafe('qpe_after_30')}</small>`;
      document.getElementById('after90').innerHTML = `${data.expected?.after_90_days ?? 0}%<small>${tSafe('qpe_after_90')}</small>`;
      document.getElementById('careerPaths').innerHTML = (data.career_paths || []).slice(0,3).map(pathItem).join('');
      document.getElementById('strengths').innerHTML = (data.strengths || []).slice(0,3).map(strengthItem).join('');
      document.getElementById('factors').innerHTML = Object.values(data.factors || {}).slice(0,6).map(factorItem).join('');
      document.getElementById('nextAction').textContent = data.next_action || tSafe('qpe_next_action_fallback');
      document.getElementById('evidenceScore').textContent = (data.evidence_score ?? 0) + '%';
      document.getElementById('evidenceLabel').textContent = (data.evidence_score ?? 0) >= 80 ? tSafe('qpe_evidence_excellent') : tSafe('qpe_evidence_needs_more');
      setRing(qpe);
    }
    // Re-render the already-fetched result (not the whole static shell) on
    // every language switch, so the dynamic AI-derived content flips too.
    document.addEventListener('languageChanged', () => { if (LAST_QPE_DATA) renderQPE(LAST_QPE_DATA); });

    async function analyze(){
      errorBox.classList.remove('show');
      loading.classList.add('show');
      try{
        const res = await fetch('../utbn-backend/api/qpe_analyze.php', {credentials:'include'});
        const data = await res.json();
        if(!data.ok) throw new Error(data.error || 'QPE analysis failed');
        renderQPE(data);
        results.classList.add('show');
      }catch(err){
        errorBox.textContent = tSafe('qpe_error_generic');
        errorBox.classList.add('show');
      }finally{
        loading.classList.remove('show');
      }
    }
    window.addEventListener('load', analyze);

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
