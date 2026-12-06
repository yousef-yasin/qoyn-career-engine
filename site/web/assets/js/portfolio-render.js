/*
 * QOYN shared portfolio render helpers.
 *
 * These builders turn portfolio_get.php / portfolio_public_view.php rows
 * into the exact same markup the Portfolio page's CSS (assets/css/portfolio.css)
 * already styles. Both the owner dashboard (portfolio.js) and the public
 * read-only page (portfolio-public.js) call these instead of each keeping
 * its own copy — a card only has one real implementation.
 */
window.QoynPortfolioRender = (function () {
  // t() only exists on pages that load assets/js/i18n.js (job_simulator.php
  // does; portfolio_public.php and company_student_profile.php -- this
  // file's other two callers -- don't), so every string below falls back to
  // its English default instead of throwing, leaving those two pages
  // rendering in English exactly as before.
  function tSafe(key, fallback) {
    return (typeof t === "function") ? t(key) : fallback;
  }

  const GITHUB_ICON = '<svg viewBox="0 0 24 24" fill="none"><path d="M9 19c-4.3 1.4-4.3-2.5-6-3m12 5v-3.4a2.7 2.7 0 0 0-.8-2.1c2.6-.3 5.3-1.3 5.3-5.8a4.5 4.5 0 0 0-1.2-3.1 4.2 4.2 0 0 0-.1-3.2s-1-.3-3.2 1.2a11 11 0 0 0-5.8 0C6.9 2 5.9 2.3 5.9 2.3a4.2 4.2 0 0 0-.1 3.2A4.5 4.5 0 0 0 4.6 8.6c0 4.5 2.7 5.5 5.3 5.8a2.7 2.7 0 0 0-.8 2.1V20" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  const DEMO_ICON = '<svg viewBox="0 0 24 24" fill="none"><path d="M14 3h7v7M21 3l-9 9M19 14v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  const COVER_PLACEHOLDER_ICON = '<svg viewBox="0 0 24 24" fill="none"><rect x="3" y="4" width="18" height="14" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 15l4.5-4.5L11 14l4-4 6 6" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>';
  const FEATURED_FLAG_ICON = '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l2.6 5.4 6 .8-4.3 4.1 1 6-5.3-2.8-5.3 2.8 1-6L3.4 8.2l6-.8L12 2Z"/></svg>';
  const CERT_ICON = '<svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="9" r="6" stroke="currentColor" stroke-width="1.8"/><path d="M8.5 14 7 21l5-2.5L17 21l-1.5-7" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>';

  function escapeHtml(value) {
    return String(value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  // Security hardening (QOYN Security Audit - Finding M12): only ever emit
  // an href for http(s) URLs. escapeHtml() alone protects attribute/tag
  // breakout but does not check the URL *scheme*, so a "javascript:..."
  // value would otherwise render as a normal, clickable, script-executing
  // link. Falls back to "" (no link rendered) for anything else.
  function safeHref(url) {
    const v = String(url || "");
    if (!/^https?:\/\//i.test(v)) return "";
    return escapeHtml(v);
  }

  function stripProtocol(url) {
    return String(url).replace(/^https?:\/\//i, "").replace(/\/$/, "");
  }

  function formatProjectDate(value) {
    if (!value) return "";
    const d = new Date(String(value).replace(" ", "T"));
    if (isNaN(d.getTime())) return "";
    return d.toLocaleDateString(undefined, { month: "short", day: "numeric", year: "numeric" });
  }

  function formatStatNumber(value) {
    const n = Number(value) || 0;
    if (Number.isInteger(n)) return n.toLocaleString();
    return n.toLocaleString(undefined, { minimumFractionDigits: 1, maximumFractionDigits: 1 });
  }

  function buildProjectCard(p, withCover) {
    const badges = [];
    if (p.status) {
      badges.push('<span class="status-pill ' + escapeHtml(p.status_class || "") + '">' + escapeHtml(p.status) + "</span>");
    }
    if (p.ai_score !== null && p.ai_score !== undefined) {
      const scoreDisplay = Number.isInteger(p.ai_score) ? p.ai_score : Number(p.ai_score).toFixed(1);
      badges.push('<span class="score-pill">' + escapeHtml(tSafe("portfolio_ai_score_label", "AI Score")) + " " + escapeHtml(scoreDisplay) + "</span>");
    }
    if (p.project_type) {
      badges.push('<span class="type-pill">' + escapeHtml(p.project_type) + "</span>");
    }

    const summaryHtml = p.summary
      ? '<p class="project-summary">' + escapeHtml(p.summary) + "</p>"
      : "";

    const techList = Array.isArray(p.technologies) ? p.technologies.filter(Boolean) : [];
    const techHtml = techList.length
      ? '<div class="tech-tags">' + techList.map((t) => '<span class="tech-tag">' + escapeHtml(t) + "</span>").join("") + "</div>"
      : "";

    const links = [];
    const safeRepoUrl = safeHref(p.repo_url);
    if (safeRepoUrl) {
      links.push('<a href="' + safeRepoUrl + '" target="_blank" rel="noopener" aria-label="GitHub repository">' + GITHUB_ICON + "</a>");
    }
    const safeDemoUrl = safeHref(p.live_demo_url);
    if (safeDemoUrl) {
      links.push('<a href="' + safeDemoUrl + '" target="_blank" rel="noopener" aria-label="Live demo">' + DEMO_ICON + "</a>");
    }

    const coverHtml = withCover
      ? '<div class="project-cover">'
        + (p.is_featured ? '<div class="featured-flag" aria-hidden="true">' + FEATURED_FLAG_ICON + "</div>" : "")
        + (p.cover_image_url
            ? '<img src="' + escapeHtml(p.cover_image_url) + '" alt="" style="width:100%;height:100%;object-fit:cover">'
            : COVER_PLACEHOLDER_ICON)
        + "</div>"
      : "";

    return (
      '<div class="project-card">'
      + coverHtml
      + '<div class="project-body"' + (withCover ? "" : ' style="padding-top:20px"') + ">"
      + '<div class="project-badges">' + badges.join("") + "</div>"
      + '<h3 class="project-title">' + escapeHtml(p.title) + "</h3>"
      + summaryHtml
      + techHtml
      + '<div class="project-footer-row">'
      + '<div class="project-links">' + links.join("") + "</div>"
      + '<span class="project-date">' + escapeHtml(formatProjectDate(p.completion_date)) + "</span>"
      + "</div>"
      + "</div>"
      + "</div>"
    );
  }

  function buildSkillChip(skill, isVerified) {
    const titleParts = [];
    if (skill.category) titleParts.push(tSafe("portfolio_category_label", "Category") + ": " + skill.category);
    if (isVerified && skill.verification_source) titleParts.push(tSafe("portfolio_verified_via", "Verified via") + " " + skill.verification_source);
    const titleAttr = titleParts.length ? ' title="' + escapeHtml(titleParts.join(" · ")) + '"' : "";

    const categoryHtml = skill.category
      ? ' <span class="skill-chip-category">(' + escapeHtml(skill.category) + ")</span>"
      : "";

    const icon = isVerified
      ? '<svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>'
      : "";

    const cls = isVerified ? "skill-chip verified" : "skill-chip learning";

    return '<span class="' + cls + '"' + titleAttr + ">" + icon + escapeHtml(skill.skill_name) + categoryHtml + "</span>";
  }

  function buildCertificateCard(c) {
    const tooltipParts = [tSafe("portfolio_certificate_id_label", "Certificate ID") + ": " + c.id];
    if (c.verification_code) tooltipParts.push(tSafe("portfolio_verification_code_label", "Verification code") + ": " + c.verification_code);
    const titleAttr = ' title="' + escapeHtml(tooltipParts.join(" · ")) + '"';

    const pdfLink = c.pdf_url
      ? '<a href="' + escapeHtml(c.pdf_url) + '" class="cert-verify" target="_blank" rel="noopener">' + escapeHtml(tSafe("portfolio_view_pdf", "View PDF →")) + '</a>'
      : "";

    return (
      '<div class="cert-card"' + titleAttr + ">"
      + '<div class="cert-icon" aria-hidden="true">' + CERT_ICON + "</div>"
      + '<h4 class="cert-title">' + escapeHtml(c.title) + "</h4>"
      + '<div class="cert-issuer">' + escapeHtml(tSafe("portfolio_issued_by_qoyn", "Issued by QOYN")) + "</div>"
      + '<div class="cert-footer">'
      + '<span class="cert-date">' + escapeHtml(formatProjectDate(c.issued_at)) + "</span>"
      + pdfLink
      + "</div>"
      + "</div>"
    );
  }

  return {
    escapeHtml,
    stripProtocol,
    formatProjectDate,
    formatStatNumber,
    buildProjectCard,
    buildSkillChip,
    buildCertificateCard
  };
})();
