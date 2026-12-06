<?php
require_once __DIR__ . "/../utbn-backend/api/session_bootstrap.php";

if (
  !isset($_SESSION["user_id"]) ||
  !isset($_SESSION["role"]) ||
  $_SESSION["role"] !== "student"
) {
  // Pricing is tied to a signed-in student's account (plan state, checkout).
  // Explain why we're sending them to login instead of just bouncing them.
  header("Location: login.html?notice=pricing");
  exit;
}
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
  <meta charset="UTF-8">
  <title data-i18n="pricing_page_title">QOYN | Pricing Plans</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <script src="assets/js/i18n.js"></script>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

  <style>
    :root{
      --navy:#0A2E5D;
      --navy-2:#082754;
      --yellow:#FFC24A;
      --yellow-2:#FFD875;
      --bg:#F6F7F9;
      --card:#ffffff;
      --text:#0A1938;
      --muted:#6D7890;
      --line:#E8ECF3;
      --shadow-soft:0 10px 24px rgba(10,46,93,.08);
      --shadow-elevate:0 2px 4px rgba(10,46,93,.05), 0 26px 50px rgba(10,46,93,.16);
      --glass-bg:rgba(255,255,255,.72);
      --ease-premium:cubic-bezier(.16,1,.3,1);
      --container:1320px;
    }

    *{box-sizing:border-box}
    html{scroll-behavior:smooth}

    body{
      margin:0;
      font-family:'Poppins', sans-serif;
      background:var(--bg);
      color:var(--text);
      position:relative;
      overflow-x:hidden;
    }

    body::before{
      content:"";
      position:fixed;
      inset:0;
      background:
        radial-gradient(circle at 15% 10%, rgba(10,46,93,.05), transparent 42%),
        radial-gradient(circle at 85% 60%, rgba(255,194,74,.06), transparent 40%),
        linear-gradient(180deg,#F6F7F9 0%,#FFFFFF 100%);
      z-index:-2;
    }

    .content-shell{max-width:var(--container);margin:0 auto;padding:0 48px;position:relative}

    .skip-link{
      position:absolute;left:16px;top:-60px;z-index:9999;
      background:var(--navy);color:#fff;padding:12px 18px;border-radius:10px;
      font-weight:800;font-size:13px;text-decoration:none;transition:top .25s var(--ease-premium)
    }
    .skip-link:focus{top:16px}
    a:focus-visible,button:focus-visible{outline:2.5px solid var(--navy);outline-offset:3px;border-radius:6px}

    /* ---------- Page head ---------- */
    .page-head{padding:56px 0 40px;text-align:center}
    .page-head h1{margin:0 0 8px;font-family:"Montserrat",sans-serif;font-size:26px;font-weight:800;color:var(--navy);letter-spacing:-.3px}
    .page-head p{margin:0;font-size:13.5px;color:var(--muted);font-weight:500}

    /* ---------- Pricing cards ---------- */
    .price-section{padding:0 0 80px}
    .price-grid{display:grid;grid-template-columns:repeat(5,1fr);gap:18px;align-items:stretch}
    .price-card{
      background:var(--card);border:1px solid var(--line);border-radius:22px;padding:26px 22px;display:flex;flex-direction:column;
      transition:transform .3s var(--ease-premium),box-shadow .3s var(--ease-premium),border-color .3s var(--ease-premium)
    }
    .price-card:hover{transform:translateY(-6px);box-shadow:var(--shadow-elevate);border-color:rgba(10,46,93,.16)}
    .price-card.featured{
      background:var(--navy);border-color:var(--navy);color:#fff;box-shadow:0 24px 48px rgba(10,46,93,.28);position:relative;transform:translateY(-10px)
    }
    .price-card.featured:hover{transform:translateY(-16px)}
    .price-badge{position:absolute;top:-13px;left:50%;transform:translateX(-50%);background:var(--yellow);color:var(--navy);font-size:10.5px;font-weight:800;padding:6px 14px;border-radius:999px;white-space:nowrap;box-shadow:0 8px 16px rgba(255,194,74,.35)}
    .price-name{font-family:"Montserrat",sans-serif;font-size:17px;font-weight:800;margin-bottom:6px}
    .price-tagline{font-size:12px;color:var(--muted);margin-bottom:18px;line-height:1.6}
    .price-card.featured .price-tagline{color:rgba(255,255,255,.7)}
    .price-amount{display:flex;align-items:baseline;gap:6px;margin-bottom:2px}
    .price-currency{font-size:14px;font-weight:800}
    .price-value{font-family:"Montserrat",sans-serif;font-size:34px;font-weight:900}
    .price-period{font-size:12px;font-weight:700;color:var(--muted)}
    .price-card.featured .price-period{color:rgba(255,255,255,.65)}
    .price-usd{font-size:11.5px;color:var(--muted);margin-bottom:20px}
    .price-card.featured .price-usd{color:rgba(255,255,255,.6)}
    .price-features{list-style:none;margin:0 0 24px;padding:0;display:grid;gap:11px;flex:1}
    .price-features li{display:flex;align-items:flex-start;gap:9px;font-size:12px;line-height:1.5;color:#20304C}
    .price-card.featured .price-features li{color:rgba(255,255,255,.88)}
    .price-features li svg{width:15px;height:15px;flex-shrink:0;margin-top:1px;color:#10a368}
    .price-card.featured .price-features li svg{color:var(--yellow)}
    .price-card .btn-primary,.price-card .btn-secondary{justify-content:center;width:100%;padding:12px 18px;font-size:13px}

    .btn-primary{
      display:inline-flex;align-items:center;gap:10px;text-decoration:none;
      padding:12px 18px;border-radius:14px;background:var(--navy);color:#fff;font-family:"Montserrat",sans-serif;font-size:13px;font-weight:800;
      box-shadow:0 14px 26px rgba(10,46,93,.2);transition:.3s var(--ease-premium);border:0;cursor:pointer
    }
    .btn-primary:hover{transform:translateY(-3px);background:var(--navy-2);box-shadow:0 18px 30px rgba(10,46,93,.26)}
    .btn-secondary{
      display:inline-flex;align-items:center;gap:10px;text-decoration:none;color:var(--navy);font-weight:800;font-size:13px;
      padding:12px 18px;border-radius:14px;border:1.5px solid var(--line);background:#fff;transition:.3s var(--ease-premium)
    }
    .btn-secondary:hover{transform:translateY(-3px);box-shadow:0 12px 24px rgba(10,46,93,.09);border-color:var(--navy)}
    .price-card.featured .btn-primary{background:var(--yellow);color:var(--navy);box-shadow:0 14px 26px rgba(255,194,74,.3)}
    .price-card.featured .btn-primary:hover{background:var(--yellow-2)}

    @media(max-width:1180px){
      .price-grid{grid-template-columns:repeat(3,1fr)}
      .price-card.featured{transform:none}
      .price-card.featured:hover{transform:translateY(-6px)}
    }
    @media(max-width:1100px){
      .content-shell{padding:0 32px}
    }
    @media(max-width:980px){
      .price-grid{grid-template-columns:repeat(2,1fr)}
    }
    @media(max-width:680px){
      .nav{height:auto;min-height:72px;align-items:flex-start;flex-direction:column;padding:14px 18px}
      .nav-links{gap:8px}
      .content-shell{padding:0 18px}
      .price-grid{grid-template-columns:1fr}
      .price-card.featured{transform:none}
    }
  </style>
</head>
<body>

<a class="skip-link" href="#main-content" data-i18n="pricing_skip_link">Skip to content</a>

<?php $active_nav = "pricing"; $hide_header_items = ["phases", "courses"]; include __DIR__ . "/includes/header.php"; ?>

<main class="page" id="main-content">
  <div class="content-shell">

    <div class="page-head">
      <h1 data-i18n="pricing_heading">Pricing Plans</h1>
      <p data-i18n="pricing_subheading">Choose the plan that fits your learning journey.</p>
    </div>

    <section class="price-section">
      <div class="price-grid">

        <div class="price-card">
          <div class="price-name" data-i18n="pricing_free_name">Free</div>
          <div class="price-tagline" data-i18n="pricing_free_tagline">See how QOYN is different before you commit</div>
          <div class="price-amount"><span class="price-value" data-i18n="pricing_free_name">Free</span></div>
          <div class="price-usd" data-i18n="pricing_free_cost_note">No cost, ever</div>
          <ul class="price-features">
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_free_feature1">Career-path browsing</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_free_feature2">One introductory project</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_free_feature3">Limited AI mentoring</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_free_feature4">No card required</span></li>
          </ul>
          <a href="student-dashboard.php#home" class="btn-secondary" data-i18n="pricing_get_started_btn">Get Started</a>
        </div>

        <div class="price-card">
          <div class="price-name" data-i18n="pricing_single_name">Single Course</div>
          <div class="price-tagline" data-i18n="pricing_single_tagline">Prove one skill, fast</div>
          <div class="price-amount"><span class="price-currency">JOD</span><span class="price-value">6.50</span></div>
          <div class="price-period" data-i18n="pricing_period_one_time">one-time</div>
          <div class="price-usd" data-i18n="pricing_single_usd">≈ $9.17 USD</div>
          <ul class="price-features">
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_single_feature1">One project-based skill track</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_single_feature2">AI mentoring included</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_single_feature3">Single skill assessment</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_single_feature4">One competency verification</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_single_feature5">One-time payment, no subscription</span></li>
          </ul>
          <a href="student-dashboard.php#home" class="btn-secondary" data-i18n="pricing_get_started_btn">Get Started</a>
        </div>

        <div class="price-card featured">
          <div class="price-badge" data-i18n="pricing_badge_core">Core Offering</div>
          <div class="price-name" data-i18n="pricing_career_name">Career Path</div>
          <div class="price-tagline" data-i18n="pricing_career_tagline">QOYN's core offering</div>
          <div class="price-amount"><span class="price-currency">JOD</span><span class="price-value">10.50</span></div>
          <div class="price-period" data-i18n="pricing_period_month">/month</div>
          <div class="price-usd" data-i18n="pricing_career_usd">≈ $14.81 USD</div>
          <ul class="price-features">
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_career_feature1">Full career-path enrollment</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_career_feature2">Full project-based learning</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_career_feature3">Full skills assessment</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_career_feature4">Competency verification &amp; portfolio</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_career_feature5">Company evaluation</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_career_feature6">Talent-pipeline visibility</span></li>
          </ul>
          <a href="student-dashboard.php#home" class="btn-primary" data-i18n="pricing_choose_career_btn">Choose Career Path</a>
        </div>

        <div class="price-card">
          <div class="price-name" data-i18n="pricing_premium_core_name">Premium Core</div>
          <div class="price-tagline" data-i18n="pricing_premium_core_tagline">Maximize your outcome</div>
          <div class="price-amount"><span class="price-currency">JOD</span><span class="price-value">17.50</span></div>
          <div class="price-period" data-i18n="pricing_period_month">/month</div>
          <div class="price-usd" data-i18n="pricing_premium_core_usd">≈ $24.68 USD</div>
          <ul class="price-features">
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_premium_core_feature1">Everything in Career Path</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_premium_core_feature2">Deeper AI mentoring</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_premium_core_feature3">Extra assessment attempts</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_premium_core_feature4">Priority pipeline visibility</span></li>
          </ul>
          <a href="student-dashboard.php#home" class="btn-secondary" data-i18n="pricing_choose_premium_core_btn">Choose Premium Core</a>
        </div>

        <div class="price-card">
          <div class="price-name" data-i18n="pricing_premium_plus_name">Premium Plus</div>
          <div class="price-tagline" data-i18n="pricing_premium_plus_tagline">The complete QOYN experience</div>
          <div class="price-amount"><span class="price-currency">JOD</span><span class="price-value">25.00</span></div>
          <div class="price-period" data-i18n="pricing_period_month">/month</div>
          <div class="price-usd" data-i18n="pricing_premium_plus_usd">≈ $35.26 USD</div>
          <ul class="price-features">
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_premium_plus_feature1">Everything in Premium Core</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_premium_plus_feature2">Maximum depth, all capabilities</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_premium_plus_feature3">Multiple concurrent career paths</span></li>
            <li><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span data-i18n="pricing_premium_plus_feature4">Top-priority pipeline placement</span></li>
          </ul>
          <a href="student-dashboard.php#home" class="btn-secondary" data-i18n="pricing_choose_premium_plus_btn">Choose Premium Plus</a>
        </div>

      </div>
    </section>

  </div>
</main>

</body>
</html>
