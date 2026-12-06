<?php
// Public, read-only portfolio page. Deliberately has NO session_start()/auth
// gate — that's the point of this page. Visibility is enforced entirely by
// api/portfolio_public_view.php, which the JS below calls; this file only
// renders whatever that endpoint is willing to hand back.
$viewed_user_id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
  <meta charset="UTF-8">
  <title>QOYN | Portfolio</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex">

  <script defer src="assets/js/avatar.js"></script>
  <script defer src="assets/js/portfolio-render.js"></script>
  <script defer src="assets/js/portfolio-public.js"></script>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

  <link rel="stylesheet" href="assets/css/portfolio.css">
</head>
<body data-viewed-user-id="<?= (int)$viewed_user_id ?>">

<a class="skip-link" href="#main-content">Skip to content</a>

<header class="nav-wrap">
  <nav class="nav" aria-label="Primary">
    <div class="logo-wrap">
      <img
        src="uploads/MONKEY.png"
        alt="logo"
        class="nav-monkey"
        onerror="this.style.display='none'"
      >
      <a class="logo" href="role-select.php">QOYN</a>
    </div>

    <div class="nav-spacer"></div>

    <ul class="nav-links">
      <li><a href="role-select.php">Explore QOYN</a></li>
      <li><a href="login.html" class="nav-logout">Log in</a></li>
    </ul>
  </nav>
</header>

<main class="page" id="main-content">
  <div class="content-shell">

    <div class="public-banner" id="publicBanner" style="display:none">
      <svg viewBox="0 0 24 24" fill="none"><path d="M12 21s-7-5.2-9.3-9.5C1.2 8 2.8 4.5 6.2 4a4.9 4.9 0 0 1 5.8 3 4.9 4.9 0 0 1 5.8-3c3.4.5 5 4 3.5 7.5C19 15.8 12 21 12 21Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
      You're viewing a public QOYN portfolio.
    </div>

    <!-- Shown only if the endpoint rejects the request (private / not found) -->
    <div class="public-unavailable" id="publicUnavailable" style="display:none">
      <h1 id="publicUnavailableTitle">This portfolio isn't available</h1>
      <p id="publicUnavailableText">It may be private, or the link may be incorrect.</p>
    </div>

    <div id="publicPortfolioContent" style="display:none">

      <!-- 1. Profile hero (no Edit Profile button, no visibility pill toggle) -->
      <section class="sim-section tight">
        <div class="profile-hero" id="profileHero">
          <div class="avatar-circle" aria-hidden="true" data-field="avatar"></div>

          <div class="profile-main">
            <div class="profile-name-row">
              <h1 data-field="name">Loading…</h1>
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
        </div>
      </section>

      <!-- 2. Stats strip -->
      <section class="sim-section tight" style="padding-top:0">
        <div class="stat-grid" id="statsGrid">
          <div class="stat-card">
            <div class="icon-tile" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><rect x="4" y="4" width="16" height="16" rx="2" stroke="currentColor" stroke-width="2"/><path d="M8 12h8M8 16h5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></div>
            <div><div class="stat-num" data-stat="projects_completed">—</div><div class="stat-label">Projects Completed</div></div>
          </div>
          <div class="stat-card">
            <div class="icon-tile" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 2l2.6 5.4 6 .8-4.3 4.1 1 6-5.3-2.8-5.3 2.8 1-6L3.4 8.2l6-.8L12 2Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg></div>
            <div><div class="stat-num" data-stat="certificates">—</div><div class="stat-label">Certificates</div></div>
          </div>
          <div class="stat-card">
            <div class="icon-tile" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <div><div class="stat-num" data-stat="verified_skills">—</div><div class="stat-label">Verified Skills</div></div>
          </div>
          <div class="stat-card">
            <div class="icon-tile" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><rect x="4" y="4" width="16" height="16" rx="2" stroke="currentColor" stroke-width="2"/><rect x="9" y="9" width="6" height="6" stroke="currentColor" stroke-width="2"/></svg></div>
            <div><div class="stat-num" data-stat="ai_average_score">—</div><div class="stat-label">AI Average Score</div></div>
          </div>
          <div class="stat-card">
            <div class="icon-tile" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2"/><path d="M12 7v10M9 10a2.5 2.5 0 0 1 2.5-2h1a2 2 0 1 1 0 4h-1a2 2 0 1 0 0 4h1a2.5 2.5 0 0 0 2.5-2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></div>
            <div><div class="stat-num" data-stat="qoyn_coins">—</div><div class="stat-label">QOYN Coins</div></div>
          </div>
        </div>
      </section>

      <!-- 3. Featured Projects (no "Manage featured" button) -->
      <section class="sim-section tight section-band" id="projectsSection">
        <div class="section-title-row">
          <div class="sim-section-head left">
            <div class="badge-pill">Featured</div>
            <h2>Featured Projects</h2>
          </div>
        </div>

        <div class="projects-grid" id="featuredProjectsGrid">
          <div class="projects-empty" id="featuredProjectsEmpty" style="display:none">
            <strong>No featured projects yet</strong>
          </div>
        </div>

        <!-- 4. All Projects -->
        <div class="section-title-row" style="margin-top:56px">
          <div class="sim-section-head left">
            <div class="badge-pill">Archive</div>
            <h2>All Projects</h2>
          </div>
        </div>

        <div class="projects-grid dense" id="allProjectsGrid">
          <div class="projects-empty" id="allProjectsEmpty" style="display:none">
            <strong>No projects yet</strong>
          </div>
        </div>
      </section>

      <!-- 5. Skills -->
      <section class="sim-section tight section-band" id="skillsSection">
        <div class="sim-section-head left">
          <div class="badge-pill">Skills</div>
          <h2>Skills</h2>
        </div>

        <div class="skills-panel" id="skillsPanel">
          <div class="skill-group-card">
            <div class="skill-group-title">Verified Skills<span class="count" id="verifiedSkillsCount">0</span></div>
            <div class="skill-chip-row" id="verifiedSkillsRow"></div>
            <p class="placeholder-note">Backed by a passed Phase 2/3 submission or graded task.</p>
          </div>

          <div class="skill-group-card">
            <div class="skill-group-title">Other Skills<span class="count" id="learningSkillsCount">0</span></div>
            <div class="skill-chip-row" id="learningSkillsRow"></div>
            <p class="placeholder-note">Not yet backed by a passed submission or graded task.</p>
          </div>
        </div>

        <div class="projects-empty" id="skillsEmpty" style="display:none">
          <strong>No skills yet</strong>
        </div>
      </section>

      <!-- 6. Certificates -->
      <section class="sim-section tight section-band" id="certificatesSection">
        <div class="sim-section-head left">
          <div class="badge-pill">Certificates</div>
          <h2>Certificates</h2>
        </div>

        <div class="cert-grid" id="certificatesGrid"></div>
        <div class="projects-empty" id="certificatesEmpty" style="display:none">
          <strong>No certificates yet</strong>
        </div>
      </section>

      <!-- 7. Experience (no "+ Add experience") -->
      <section class="sim-section tight" id="experienceSection">
        <div class="section-title-row">
          <div class="sim-section-head left">
            <div class="badge-pill">Experience</div>
            <h2>Experience</h2>
          </div>
        </div>

        <div class="projects-empty" id="experienceEmpty">
          <strong>Experience isn't available yet</strong>
          QOYN doesn't have a way to record internships, employment, or volunteer work for students yet.
        </div>
      </section>

      <!-- 8. Achievements (no "+ Add achievement") -->
      <section class="sim-section tight section-band" id="achievementsSection">
        <div class="section-title-row">
          <div class="sim-section-head left">
            <div class="badge-pill">Achievements</div>
            <h2>Achievements</h2>
          </div>
        </div>

        <div class="projects-empty" id="achievementsEmpty">
          <strong>Achievements aren't available yet</strong>
          QOYN doesn't yet store competition results, awards, or publications for students.
        </div>
      </section>

    </div>

  </div>
</main>

<footer class="site-footer">
  <div class="content-shell">
    <div class="footer-grid">
      <div>
        <div class="footer-brand">QO<span>YN</span></div>
        <p class="footer-desc">
          QOYN is an AI-powered platform that transforms learning into measurable value.
          We guide students through structured skill paths, reward achievements with Coins, and connect them to real projects and career opportunities before graduation.
        </p>
      </div>

      <div>
        <div class="footer-title">Quick Links</div>
        <nav class="footer-links" aria-label="Footer">
          <a href="role-select.php">Explore QOYN</a>
          <a href="login.html">Log in</a>
        </nav>
      </div>

      <div>
        <div class="footer-title">Follow Us</div>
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
    <div class="footer-bottom">QOYN is a skill-based learning and career platform powered by AI. © 2026 QOYN.</div>
  </div>
</footer>

</body>
</html>
