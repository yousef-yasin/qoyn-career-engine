document.addEventListener("DOMContentLoaded", () => {
  const hero = document.getElementById("profileHero");
  if (!hero) return;

  const field = (name) => hero.querySelector('[data-field="' + name + '"]');
  const { stripProtocol, formatStatNumber, buildProjectCard, buildSkillChip, buildCertificateCard } = window.QoynPortfolioRender;

  function setChip(key, value) {
    const chip = field(key + "-chip");
    const text = field(key);
    if (!chip || !text) return;
    if (value) {
      text.textContent = value;
      chip.style.display = "";
    } else {
      chip.style.display = "none";
    }
  }

  function renderProfile(p) {
    const avatarEl = field("avatar");
    if (avatarEl) window.QoynAvatar.render(avatarEl, p);

    const nameEl = field("name");
    if (nameEl) nameEl.textContent = p.name || "Unnamed student";

    const roleEl = field("role-line");
    if (roleEl) {
      const major = p.major ? p.major.trim() : "";
      const gradYear = p.graduation_year;
      if (major && gradYear) {
        roleEl.textContent = major + " · Class of " + gradYear;
      } else if (major) {
        roleEl.textContent = major;
      } else if (gradYear) {
        roleEl.textContent = "Class of " + gradYear;
      } else {
        roleEl.textContent = "";
      }
    }

    const bioEl = field("bio");
    if (bioEl) bioEl.textContent = p.bio || "";

    setChip("country", p.country);
    setChip("github", p.github_username ? "github.com/" + p.github_username : null);
    setChip("linkedin", p.linkedin_url ? stripProtocol(p.linkedin_url) : null);
  }

  function renderStats(stats) {
    const grid = document.getElementById("statsGrid");
    if (!grid || !stats) return;
    grid.querySelectorAll("[data-stat]").forEach((el) => {
      const key = el.getAttribute("data-stat");
      if (key === "ai_average_score_n") return;
      if (Object.prototype.hasOwnProperty.call(stats, key)) {
        el.textContent = formatStatNumber(stats[key]);
      }
    });
  }

  function renderProjects(projects) {
    const list = Array.isArray(projects) ? projects : [];

    const featuredGrid = document.getElementById("featuredProjectsGrid");
    const featuredEmpty = document.getElementById("featuredProjectsEmpty");
    const allGrid = document.getElementById("allProjectsGrid");
    const allEmpty = document.getElementById("allProjectsEmpty");

    const featured = list
      .filter((p) => p.is_featured)
      .sort((a, b) => (a.feature_rank ?? 0) - (b.feature_rank ?? 0));

    if (featuredGrid && featuredEmpty) {
      if (featured.length) {
        featuredEmpty.style.display = "none";
        featured.forEach((p) => featuredGrid.insertAdjacentHTML("beforeend", buildProjectCard(p, true)));
      } else {
        featuredEmpty.style.display = "";
      }
    }

    if (allGrid && allEmpty) {
      if (list.length) {
        allEmpty.style.display = "none";
        list.forEach((p) => allGrid.insertAdjacentHTML("beforeend", buildProjectCard(p, false)));
      } else {
        allEmpty.style.display = "";
      }
    }
  }

  function renderSkills(skills) {
    const list = Array.isArray(skills) ? skills : [];

    const panel = document.getElementById("skillsPanel");
    const empty = document.getElementById("skillsEmpty");
    const verifiedRow = document.getElementById("verifiedSkillsRow");
    const verifiedCount = document.getElementById("verifiedSkillsCount");
    const learningRow = document.getElementById("learningSkillsRow");
    const learningCount = document.getElementById("learningSkillsCount");
    if (!panel || !empty || !verifiedRow || !learningRow) return;

    if (!list.length) {
      panel.style.display = "none";
      empty.style.display = "";
      return;
    }
    panel.style.display = "";
    empty.style.display = "none";

    const verified = list.filter((s) => s.is_verified);
    const learning = list.filter((s) => !s.is_verified);

    verifiedRow.innerHTML = verified.map((s) => buildSkillChip(s, true)).join("");
    if (verifiedCount) verifiedCount.textContent = String(verified.length);

    learningRow.innerHTML = learning.map((s) => buildSkillChip(s, false)).join("");
    if (learningCount) learningCount.textContent = String(learning.length);
  }

  function renderCertificates(certificates) {
    const list = Array.isArray(certificates) ? certificates : [];
    const grid = document.getElementById("certificatesGrid");
    const empty = document.getElementById("certificatesEmpty");
    if (!grid || !empty) return;

    if (!list.length) {
      grid.style.display = "none";
      empty.style.display = "";
      return;
    }
    grid.style.display = "";
    empty.style.display = "none";
    grid.innerHTML = list.map(buildCertificateCard).join("");
  }

  /* =========================================================
     Section visibility — hides whole sections the student turned
     off in Portfolio Settings. The endpoint already withholds the
     underlying data for a hidden section; this only hides the
     section chrome (heading, empty-state) that ships in the HTML.
     ========================================================= */
  function applySectionVisibility(sectionsVisible) {
    const sectionIdByKey = {
      projects: "projectsSection",
      skills: "skillsSection",
      certificates: "certificatesSection",
      experience: "experienceSection",
      achievements: "achievementsSection"
    };
    Object.keys(sectionIdByKey).forEach((key) => {
      const el = document.getElementById(sectionIdByKey[key]);
      if (!el) return;
      el.style.display = sectionsVisible && sectionsVisible[key] === false ? "none" : "";
    });
  }

  function showUnavailable(title, text) {
    const unavailable = document.getElementById("publicUnavailable");
    const titleEl = document.getElementById("publicUnavailableTitle");
    const textEl = document.getElementById("publicUnavailableText");
    if (titleEl) titleEl.textContent = title;
    if (textEl) textEl.textContent = text;
    if (unavailable) unavailable.style.display = "";
  }

  const viewedUserId = document.body.getAttribute("data-viewed-user-id");

  if (!viewedUserId || Number(viewedUserId) <= 0) {
    showUnavailable("This portfolio link is incomplete", "No student was specified in the link.");
    return;
  }

  fetch("/utbn-backend/api/portfolio_public_view.php?id=" + encodeURIComponent(viewedUserId))
    .then((res) => res.json())
    .then((data) => {
      if (!data.ok) {
        if (data.error === "NOT_PUBLIC") {
          showUnavailable("This portfolio is private", "The student hasn't made their portfolio public yet.");
        } else if (data.error === "USER_NOT_FOUND") {
          showUnavailable("This portfolio isn't available", "The link may be incorrect.");
        } else {
          showUnavailable("This portfolio isn't available", "Something went wrong loading this page.");
        }
        return;
      }

      renderProfile(data.profile);
      renderStats(data.stats);
      renderProjects(data.projects);
      renderSkills(data.skills);
      renderCertificates(data.certificates);
      applySectionVisibility(data.sections_visible);

      const banner = document.getElementById("publicBanner");
      if (banner) banner.style.display = "";
      const content = document.getElementById("publicPortfolioContent");
      if (content) content.style.display = "";
    })
    .catch(() => {
      showUnavailable("This portfolio isn't available", "Please check your connection and try again.");
    });
});
