document.addEventListener("DOMContentLoaded", () => {
  const hero = document.getElementById("profileHero");
  if (!hero) return;

  function tSafe(key) {
    return (typeof t === "function") ? t(key) : key;
  }

  function csrfHeaders() {
    const token = localStorage.getItem("csrf_token") || "";
    return token ? { "X-CSRF-Token": token } : {};
  }

  const field = (name) => hero.querySelector('[data-field="' + name + '"]');

  let currentProfile = null;
  let currentProjects = [];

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

  const { escapeHtml, stripProtocol, formatProjectDate, formatStatNumber, buildProjectCard, buildSkillChip, buildCertificateCard } = window.QoynPortfolioRender;

  function renderProfile(p) {
    const avatarEl = field("avatar");
    if (avatarEl) window.QoynAvatar.render(avatarEl, p);

    const nameEl = field("name");
    if (nameEl) nameEl.textContent = p.name || tSafe("portfolio_unnamed_student");

    const visEl = field("visibility");
    if (visEl) {
      if (p.is_portfolio_public) {
        visEl.className = "visibility-pill is-public";
        visEl.innerHTML = "<i></i>" + escapeHtml(tSafe("portfolio_public_badge"));
      } else {
        visEl.className = "visibility-pill is-private";
        visEl.innerHTML = "<i></i>" + escapeHtml(tSafe("portfolio_private_badge"));
      }
    }

    // Portfolio Settings' status readout mirrors this same value — it has
    // no toggle of its own, so it never fights the Edit Profile modal for
    // ownership of is_portfolio_public.
    const settingsVisEl = document.getElementById("settingsVisibilityStatus");
    if (settingsVisEl) settingsVisEl.textContent = p.is_portfolio_public ? tSafe("portfolio_public_badge") : tSafe("portfolio_private_badge");

    const roleEl = field("role-line");
    if (roleEl) {
      const major = p.major ? p.major.trim() : "";
      const gradYear = p.graduation_year;
      if (major && gradYear) {
        roleEl.textContent = major + " · " + tSafe("portfolio_class_of").replace("{year}", gradYear);
      } else if (major) {
        roleEl.textContent = major;
      } else if (gradYear) {
        roleEl.textContent = tSafe("portfolio_class_of").replace("{year}", gradYear);
      } else {
        roleEl.textContent = tSafe("portfolio_add_major");
      }
    }

    const bioEl = field("bio");
    if (bioEl) {
      bioEl.textContent = p.bio && p.bio.trim() ? p.bio : tSafe("portfolio_add_bio");
    }

    setChip("country", p.country);
    setChip("github", p.github_username ? "github.com/" + p.github_username : null);
    setChip("linkedin", p.linkedin_url ? stripProtocol(p.linkedin_url) : null);

    renderShareCta(p);
  }

  /* =========================================================
     Share CTA — the public link is only real once is_portfolio_public
     is true; there is no username/slug column anywhere in the schema
     (checked: users only has id/full_name/email/major_text/...), so
     the link is id-based rather than a fabricated pretty slug.
     ========================================================= */
  function renderShareCta(p) {
    const textEl = document.getElementById("shareCtaText");
    const linkEl = document.getElementById("shareCtaLink");
    const copyBtn = document.getElementById("copyPortfolioLinkBtn");
    if (!textEl || !linkEl || !copyBtn) return;

    if (p.is_portfolio_public) {
      const url = window.location.origin + "/utbn-web/portfolio_public.php?id=" + encodeURIComponent(p.id);
      textEl.textContent = tSafe("portfolio_share_public_text");
      linkEl.textContent = url;
      copyBtn.disabled = false;
      copyBtn.onclick = () => {
        navigator.clipboard.writeText(url).then(() => {
          const original = copyBtn.textContent;
          copyBtn.textContent = tSafe("portfolio_copied");
          setTimeout(() => { copyBtn.textContent = original; }, 1500);
        });
      };
    } else {
      textEl.textContent = tSafe("portfolio_share_private_text");
      linkEl.textContent = tSafe("portfolio_share_default_link_text");
      copyBtn.disabled = true;
      copyBtn.onclick = null;
    }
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

  /* =========================================================
     Projects (Featured + All) — real data only, no fabricated
     titles, technologies, or scores. See portfolio_get.php for
     exactly which tables back each field.
     ========================================================= */
  function renderProjects(projects) {
    const list = Array.isArray(projects) ? projects : [];
    currentProjects = list;

    const featuredGrid = document.getElementById("featuredProjectsGrid");
    const featuredEmpty = document.getElementById("featuredProjectsEmpty");
    const allGrid = document.getElementById("allProjectsGrid");
    const allEmpty = document.getElementById("allProjectsEmpty");

    // Respect saved order, not just which ones are featured.
    const featured = list
      .filter((p) => p.is_featured)
      .sort((a, b) => (a.feature_rank ?? 0) - (b.feature_rank ?? 0));

    if (featuredGrid && featuredEmpty) {
      featuredGrid.querySelectorAll(".project-card").forEach((el) => el.remove());
      if (featured.length) {
        featuredEmpty.style.display = "none";
        featured.forEach((p) => featuredGrid.insertAdjacentHTML("beforeend", buildProjectCard(p, true)));
      } else {
        featuredEmpty.style.display = "";
      }
    }

    if (allGrid && allEmpty) {
      allGrid.querySelectorAll(".project-card").forEach((el) => el.remove());
      if (list.length) {
        allEmpty.style.display = "none";
        list.forEach((p) => allGrid.insertAdjacentHTML("beforeend", buildProjectCard(p, false)));
      } else {
        allEmpty.style.display = "";
      }
    }
  }

  /* =========================================================
     Skills — user_skills joined to skills only. Never inferred from
     project text, never AI-generated. "Verified" grouping comes from
     portfolio_verifications; skill level is intentionally not rendered
     (see portfolio_get.php for why). Cards are built without the
     .reveal class for the same reason Projects cards are — see last
     turn's fix, this content only exists after the fetch resolves, so
     the page's one-time scroll-reveal observer never sees it.
     ========================================================= */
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

  /* =========================================================
     Certificates — certificates table only, no joins (there are none
     to make: no other table in the schema references certificates).
     No .reveal on dynamically created cards — see the Projects fix.
     ========================================================= */
  function renderCertificates(certificates) {
    const list = Array.isArray(certificates) ? certificates : [];
    const grid = document.getElementById("certificatesGrid");
    const empty = document.getElementById("certificatesEmpty");
    if (!grid || !empty) return;

    if (!list.length) {
      grid.innerHTML = "";
      grid.style.display = "none";
      empty.style.display = "";
      return;
    }
    grid.style.display = "";
    empty.style.display = "none";
    grid.innerHTML = list.map(buildCertificateCard).join("");
  }

  /* =========================================================
     Portfolio Settings — theme + section visibility only.
     Visibility (public/private) is deliberately NOT handled here;
     it stays owned by the Edit Profile modal (see renderProfile
     above) so only one control ever writes is_portfolio_public.
     Clicking "Edit in Profile" reuses openModal() from the Edit
     Profile modal below (function declarations are hoisted, so
     this reference is valid even though openModal is defined
     later in this same DOMContentLoaded callback).
     ========================================================= */
  let currentSettings = {
    theme: "navy",
    sections: { projects: true, skills: true, certificates: true, experience: true, achievements: true }
  };

  function renderSettings(settings) {
    if (settings) currentSettings = settings;

    const themeRow = document.getElementById("settingsThemeRow");
    if (themeRow) {
      themeRow.querySelectorAll(".theme-swatch").forEach((sw) => {
        sw.classList.toggle("active", sw.getAttribute("data-theme") === currentSettings.theme);
      });
    }

    const sectionsList = document.getElementById("settingsSectionsList");
    if (sectionsList) {
      sectionsList.querySelectorAll("input[data-section]").forEach((cb) => {
        const key = cb.getAttribute("data-section");
        cb.checked = currentSettings.sections ? currentSettings.sections[key] !== false : true;
      });
    }
  }

  function saveSettings() {
    fetch("/utbn-backend/api/portfolio_update_settings.php", {
      method: "POST",
      credentials: "include",
      headers: Object.assign({ "Content-Type": "application/json" }, csrfHeaders()),
      body: JSON.stringify(currentSettings)
    })
      .then((res) => res.json())
      .then((data) => {
        if (!data.ok) console.error("portfolio_update_settings.php error:", data.error);
      })
      .catch((err) => console.error("Failed to save portfolio settings:", err));
  }

  const settingsThemeRowEl = document.getElementById("settingsThemeRow");
  if (settingsThemeRowEl) {
    settingsThemeRowEl.querySelectorAll(".theme-swatch").forEach((sw) => {
      sw.addEventListener("click", () => {
        currentSettings.theme = sw.getAttribute("data-theme");
        renderSettings();
        saveSettings();
      });
    });
  }

  const settingsSectionsListEl = document.getElementById("settingsSectionsList");
  if (settingsSectionsListEl) {
    settingsSectionsListEl.querySelectorAll("input[data-section]").forEach((cb) => {
      cb.addEventListener("change", () => {
        currentSettings.sections[cb.getAttribute("data-section")] = cb.checked;
        saveSettings();
      });
    });
  }

  const settingsEditVisibilityBtn = document.getElementById("settingsEditVisibilityBtn");
  if (settingsEditVisibilityBtn) {
    settingsEditVisibilityBtn.addEventListener("click", () => openModal());
  }

  /* =========================================================
     Manage Featured Projects — reuses currentProjects (already
     loaded by portfolio_get.php via renderProjects) instead of
     fetching or storing a second copy of project data. Explicit
     up/down ordering rather than drag-and-drop — simpler, more
     accessible, no extra dependency, and the task's own wording
     allows either. Saves via portfolio_set_featured.php, which
     owns the actual ownership/validation checks; this UI only
     needs to stay within the same MAX_FEATURED limit so the
     Save button doesn't surprise the student with a rejection.
     ========================================================= */
  const MAX_FEATURED = 6;
  let featuredDraft = []; // ordered array of {ref_type, ref_id} while the modal is open

  const manageFeaturedOverlay = document.getElementById("manageFeaturedOverlay");
  const manageFeaturedBtn = document.getElementById("manageFeaturedBtn");
  const manageFeaturedClose = document.getElementById("manageFeaturedClose");
  const manageFeaturedCancel = document.getElementById("manageFeaturedCancel");
  const manageFeaturedSave = document.getElementById("manageFeaturedSave");
  const manageFeaturedList = document.getElementById("manageFeaturedList");
  const manageFeaturedMessage = document.getElementById("manageFeaturedMessage");

  function mfKey(p) {
    return p.ref_type + ":" + p.ref_id;
  }

  function showManageFeaturedMessage(type, text) {
    if (!manageFeaturedMessage) return;
    manageFeaturedMessage.className = "modal-message " + type;
    manageFeaturedMessage.textContent = text;
    manageFeaturedMessage.style.display = "block";
  }

  function hideManageFeaturedMessage() {
    if (!manageFeaturedMessage) return;
    manageFeaturedMessage.style.display = "none";
    manageFeaturedMessage.textContent = "";
  }

  function renderManageFeaturedList() {
    if (!manageFeaturedList) return;

    manageFeaturedList.innerHTML = currentProjects.map((p) => {
      const featurable = !!p.ref_type;
      const key = featurable ? mfKey(p) : null;
      const rank = featurable ? featuredDraft.findIndex((f) => f.ref_type === p.ref_type && f.ref_id === p.ref_id) : -1;
      const isChecked = rank !== -1;
      const disabledAttr = featurable ? "" : " disabled";
      const itemClass = "manage-featured-item" + (featurable ? "" : " disabled-item");

      const orderControls = isChecked
        ? '<div class="mf-order-controls">'
          + '<button type="button" class="mf-up" data-key="' + escapeHtml(key) + '"' + (rank === 0 ? " disabled" : "") + ' aria-label="Move up">↑</button>'
          + '<button type="button" class="mf-down" data-key="' + escapeHtml(key) + '"' + (rank === featuredDraft.length - 1 ? " disabled" : "") + ' aria-label="Move down">↓</button>'
          + "</div>"
        : "";

      return (
        '<div class="' + itemClass + '">'
        + '<label class="checkbox-row">'
        + '<input type="checkbox" class="mf-checkbox" data-key="' + (key ? escapeHtml(key) : "") + '"' + (isChecked ? " checked" : "") + disabledAttr + '>'
        + '<span class="mf-title">' + escapeHtml(p.title) + (featurable ? "" : " " + escapeHtml(tSafe("portfolio_not_featurable_yet"))) + "</span>"
        + "</label>"
        + orderControls
        + "</div>"
      );
    }).join("");

    manageFeaturedList.querySelectorAll(".mf-checkbox").forEach((cb) => {
      cb.addEventListener("change", () => {
        const key = cb.getAttribute("data-key");
        const p = currentProjects.find((proj) => proj.ref_type && mfKey(proj) === key);
        if (!p) return;

        if (cb.checked) {
          if (featuredDraft.length >= MAX_FEATURED) {
            cb.checked = false;
            showManageFeaturedMessage("error", tSafe("portfolio_max_featured_msg").replace("{n}", MAX_FEATURED));
            return;
          }
          hideManageFeaturedMessage();
          featuredDraft.push({ ref_type: p.ref_type, ref_id: p.ref_id });
        } else {
          featuredDraft = featuredDraft.filter((f) => !(f.ref_type === p.ref_type && f.ref_id === p.ref_id));
        }
        renderManageFeaturedList();
      });
    });

    manageFeaturedList.querySelectorAll(".mf-up").forEach((btn) => {
      btn.addEventListener("click", () => {
        const idx = featuredDraft.findIndex((f) => f.ref_type + ":" + f.ref_id === btn.getAttribute("data-key"));
        if (idx > 0) {
          [featuredDraft[idx - 1], featuredDraft[idx]] = [featuredDraft[idx], featuredDraft[idx - 1]];
          renderManageFeaturedList();
        }
      });
    });

    manageFeaturedList.querySelectorAll(".mf-down").forEach((btn) => {
      btn.addEventListener("click", () => {
        const idx = featuredDraft.findIndex((f) => f.ref_type + ":" + f.ref_id === btn.getAttribute("data-key"));
        if (idx !== -1 && idx < featuredDraft.length - 1) {
          [featuredDraft[idx + 1], featuredDraft[idx]] = [featuredDraft[idx], featuredDraft[idx + 1]];
          renderManageFeaturedList();
        }
      });
    });
  }

  function openManageFeaturedModal() {
    hideManageFeaturedMessage();
    featuredDraft = currentProjects
      .filter((p) => p.is_featured && p.ref_type)
      .sort((a, b) => (a.feature_rank ?? 0) - (b.feature_rank ?? 0))
      .map((p) => ({ ref_type: p.ref_type, ref_id: p.ref_id }));
    renderManageFeaturedList();

    manageFeaturedOverlay.classList.add("open");
    manageFeaturedOverlay.setAttribute("aria-hidden", "false");
    document.body.style.overflow = "hidden";
  }

  function closeManageFeaturedModal() {
    manageFeaturedOverlay.classList.remove("open");
    manageFeaturedOverlay.setAttribute("aria-hidden", "true");
    document.body.style.overflow = "";
  }

  if (manageFeaturedBtn) manageFeaturedBtn.addEventListener("click", openManageFeaturedModal);
  if (manageFeaturedClose) manageFeaturedClose.addEventListener("click", closeManageFeaturedModal);
  if (manageFeaturedCancel) manageFeaturedCancel.addEventListener("click", closeManageFeaturedModal);
  if (manageFeaturedOverlay) {
    manageFeaturedOverlay.addEventListener("click", (e) => {
      if (e.target === manageFeaturedOverlay) closeManageFeaturedModal();
    });
  }

  if (manageFeaturedSave) {
    manageFeaturedSave.addEventListener("click", () => {
      hideManageFeaturedMessage();
      manageFeaturedSave.disabled = true;
      manageFeaturedSave.textContent = tSafe("portfolio_saving");

      fetch("/utbn-backend/api/portfolio_set_featured.php", {
        method: "POST",
        credentials: "include",
        headers: Object.assign({ "Content-Type": "application/json" }, csrfHeaders()),
        body: JSON.stringify({ featured: featuredDraft })
      })
        .then((res) => res.json())
        .then((data) => {
          manageFeaturedSave.disabled = false;
          manageFeaturedSave.textContent = tSafe("portfolio_save_btn");

          if (!data.ok) {
            const messages = {
              TOO_MANY_FEATURED: tSafe("portfolio_max_featured_msg").replace("{n}", MAX_FEATURED),
              NOT_OWNER: tSafe("portfolio_err_not_owner"),
              INVALID_REF_TYPE: tSafe("portfolio_err_invalid_ref_type")
            };
            showManageFeaturedMessage("error", messages[data.error] || tSafe("portfolio_err_save_generic"));
            return;
          }

          // Update the already-loaded project list in place — no re-fetch,
          // no second copy of the data, matching the rest of this feature.
          const rankByKey = {};
          data.featured.forEach((f) => { rankByKey[f.ref_type + ":" + f.ref_id] = f.rank; });
          currentProjects.forEach((p) => {
            if (!p.ref_type) return;
            const key = mfKey(p);
            if (Object.prototype.hasOwnProperty.call(rankByKey, key)) {
              p.is_featured = true;
              p.feature_rank = rankByKey[key];
            } else {
              p.is_featured = false;
              p.feature_rank = null;
            }
          });
          renderProjects(currentProjects);

          showManageFeaturedMessage("success", tSafe("portfolio_featured_updated"));
          setTimeout(closeManageFeaturedModal, 900);
        })
        .catch(() => {
          manageFeaturedSave.disabled = false;
          manageFeaturedSave.textContent = tSafe("portfolio_save_btn");
          showManageFeaturedMessage("error", tSafe("portfolio_network_error"));
        });
    });
  }

  function loadProfile() {
    return fetch("/utbn-backend/api/portfolio_get.php", { credentials: "include" })
      .then((res) => res.json())
      .then((data) => {
        if (!data.ok) {
          console.error("portfolio_get.php error:", data.error);
          return;
        }
        currentProfile = data.profile;
        renderProfile(currentProfile);
        renderStats(data.stats);
        renderProjects(data.projects);
        renderSkills(data.skills);
        renderCertificates(data.certificates);
        renderSettings(data.settings);
      })
      .catch((err) => {
        console.error("Failed to load portfolio profile:", err);
      });
  }

  loadProfile();

  /* =========================================================
     Edit Profile modal
     ========================================================= */
  const overlay = document.getElementById("editProfileOverlay");
  if (!overlay) return;

  const openBtn = document.getElementById("editProfileBtn");
  const closeBtn = document.getElementById("editProfileClose");
  const cancelBtn = document.getElementById("editProfileCancel");
  const saveBtn = document.getElementById("editProfileSave");
  const messageEl = document.getElementById("editProfileMessage");

  const modalAvatarPreview = document.getElementById("modalAvatarPreview");
  const avatarFileInput = document.getElementById("avatarFileInput");
  const avatarError = document.getElementById("avatarError");
  const bioInput = document.getElementById("editBio");
  const bioCount = document.getElementById("bioCount");
  const countryInput = document.getElementById("editCountry");
  const gradYearInput = document.getElementById("editGradYear");
  const githubInput = document.getElementById("editGithub");
  const linkedinInput = document.getElementById("editLinkedin");
  const visibilityToggle = document.getElementById("editVisibilityToggle");

  let modalIsPublic = false;
  let pendingAvatarPath = null;

  function setFieldError(wrapId, errorId, message) {
    const wrap = document.getElementById(wrapId);
    const errEl = document.getElementById(errorId);
    if (wrap) wrap.classList.add("has-error");
    if (errEl) errEl.textContent = message;
  }

  function clearFieldError(wrapId, errorId) {
    const wrap = document.getElementById(wrapId);
    const errEl = document.getElementById(errorId);
    if (wrap) wrap.classList.remove("has-error");
    if (errEl) errEl.textContent = "";
  }

  function clearAllFieldErrors() {
    clearFieldError("bioField", "bioError");
    clearFieldError("countryField", "countryError");
    clearFieldError("gradYearField", "gradYearError");
    clearFieldError("githubField", "githubError");
    clearFieldError("linkedinField", "linkedinError");
    if (avatarError) avatarError.textContent = "";
  }

  function showModalMessage(type, text) {
    messageEl.className = "modal-message " + type;
    messageEl.textContent = text;
    messageEl.style.display = "block";
  }

  function hideModalMessage() {
    messageEl.style.display = "none";
    messageEl.textContent = "";
  }

  function setModalAvatarPreview(avatarPath, name) {
    window.QoynAvatar.render(modalAvatarPreview, { avatar_path: avatarPath, name: name });
  }

  function openModal() {
    if (!currentProfile) return;

    clearAllFieldErrors();
    hideModalMessage();
    pendingAvatarPath = currentProfile.avatar_path || null;

    setModalAvatarPreview(currentProfile.avatar_path, currentProfile.name);

    bioInput.value = currentProfile.bio || "";
    bioCount.textContent = String(bioInput.value.length);
    countryInput.value = currentProfile.country || "";
    gradYearInput.value = currentProfile.graduation_year || "";
    githubInput.value = currentProfile.github_username || "";
    linkedinInput.value = currentProfile.linkedin_url || "";

    modalIsPublic = !!currentProfile.is_portfolio_public;
    visibilityToggle.classList.toggle("on", modalIsPublic);
    visibilityToggle.setAttribute("aria-checked", modalIsPublic ? "true" : "false");

    overlay.classList.add("open");
    overlay.setAttribute("aria-hidden", "false");
    document.body.style.overflow = "hidden";
  }

  function closeModal() {
    overlay.classList.remove("open");
    overlay.setAttribute("aria-hidden", "true");
    document.body.style.overflow = "";
  }

  if (openBtn) openBtn.addEventListener("click", openModal);
  if (closeBtn) closeBtn.addEventListener("click", closeModal);
  if (cancelBtn) cancelBtn.addEventListener("click", closeModal);

  overlay.addEventListener("click", (e) => {
    if (e.target === overlay) closeModal();
  });

  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && overlay.classList.contains("open")) closeModal();
  });

  bioInput.addEventListener("input", () => {
    bioCount.textContent = String(bioInput.value.length);
  });

  function toggleVisibility() {
    modalIsPublic = !modalIsPublic;
    visibilityToggle.classList.toggle("on", modalIsPublic);
    visibilityToggle.setAttribute("aria-checked", modalIsPublic ? "true" : "false");
  }
  visibilityToggle.addEventListener("click", toggleVisibility);
  visibilityToggle.addEventListener("keydown", (e) => {
    if (e.key === "Enter" || e.key === " ") {
      e.preventDefault();
      toggleVisibility();
    }
  });

  /* ---- Avatar upload: happens immediately on file select, not on Save ---- */
  avatarFileInput.addEventListener("change", () => {
    const file = avatarFileInput.files[0];
    if (!file) return;

    avatarError.textContent = "";

    const allowedTypes = ["image/jpeg", "image/png", "image/webp"];
    if (!allowedTypes.includes(file.type)) {
      avatarError.textContent = tSafe("portfolio_err_avatar_type");
      avatarFileInput.value = "";
      return;
    }
    if (file.size > 3 * 1024 * 1024) {
      avatarError.textContent = tSafe("portfolio_err_avatar_size");
      avatarFileInput.value = "";
      return;
    }

    const fd = new FormData();
    fd.append("avatar", file);
    modalAvatarPreview.style.opacity = "0.5";

    fetch("/utbn-backend/api/portfolio_upload_avatar.php", {
      method: "POST",
      credentials: "include",
      headers: csrfHeaders(),
      body: fd
    })
      .then((res) => res.json())
      .then((data) => {
        modalAvatarPreview.style.opacity = "";
        if (!data.ok) {
          avatarError.textContent = tSafe("portfolio_err_avatar_upload_failed");
          return;
        }
        pendingAvatarPath = data.avatar_path;
        setModalAvatarPreview(data.avatar_path, currentProfile.name);

        currentProfile.avatar_path = data.avatar_path;
        renderProfile(currentProfile);
      })
      .catch(() => {
        modalAvatarPreview.style.opacity = "";
        avatarError.textContent = tSafe("portfolio_err_avatar_network");
      });
  });

  /* ---- Client-side validation (mirrors the server-side checks) ---- */
  function validateForm() {
    clearAllFieldErrors();
    let valid = true;

    if (bioInput.value.length > 1000) {
      setFieldError("bioField", "bioError", tSafe("portfolio_err_bio_too_long"));
      valid = false;
    }

    if (countryInput.value.trim().length > 100) {
      setFieldError("countryField", "countryError", tSafe("portfolio_err_country_too_long"));
      valid = false;
    }

    const gradYearRaw = gradYearInput.value.trim();
    if (gradYearRaw !== "") {
      const y = Number(gradYearRaw);
      if (!Number.isInteger(y) || y < 1950 || y > 2100) {
        setFieldError("gradYearField", "gradYearError", tSafe("portfolio_err_grad_year_range"));
        valid = false;
      }
    }

    const githubVal = githubInput.value.trim();
    if (githubVal !== "" && !/^[a-zA-Z\d](?:[a-zA-Z\d]|-(?=[a-zA-Z\d])){0,38}$/.test(githubVal)) {
      setFieldError("githubField", "githubError", tSafe("portfolio_err_github_format"));
      valid = false;
    }

    const linkedinVal = linkedinInput.value.trim();
    if (linkedinVal !== "") {
      let validUrl = false;
      try {
        const u = new URL(linkedinVal);
        validUrl = u.protocol === "http:" || u.protocol === "https:";
      } catch (e) {
        validUrl = false;
      }
      if (!validUrl) {
        setFieldError("linkedinField", "linkedinError", tSafe("portfolio_err_linkedin_format"));
        valid = false;
      }
    }

    return valid;
  }

  function getServerErrorMessages() {
    return {
      BIO_TOO_LONG: tSafe("portfolio_err_bio_too_long_server"),
      COUNTRY_TOO_LONG: tSafe("portfolio_err_country_too_long_server"),
      INVALID_GRADUATION_YEAR: tSafe("portfolio_err_grad_year_invalid_server"),
      GRADUATION_YEAR_OUT_OF_RANGE: tSafe("portfolio_err_grad_year_range_server"),
      INVALID_GITHUB_USERNAME: tSafe("portfolio_err_github_server"),
      INVALID_LINKEDIN_URL: tSafe("portfolio_err_linkedin_server"),
      NOT_LOGGED_IN: tSafe("portfolio_err_session_expired")
    };
  }

  const FIELD_MAP = {
    bio: ["bioField", "bioError"],
    country: ["countryField", "countryError"],
    graduation_year: ["gradYearField", "gradYearError"],
    github_username: ["githubField", "githubError"],
    linkedin_url: ["linkedinField", "linkedinError"]
  };

  saveBtn.addEventListener("click", () => {
    hideModalMessage();

    if (!validateForm()) {
      showModalMessage("error", tSafe("portfolio_fix_highlighted_fields"));
      return;
    }

    const payload = {
      bio: bioInput.value.trim(),
      country: countryInput.value.trim(),
      graduation_year: gradYearInput.value.trim() === "" ? null : Number(gradYearInput.value.trim()),
      github_username: githubInput.value.trim(),
      linkedin_url: linkedinInput.value.trim(),
      is_portfolio_public: modalIsPublic
    };

    saveBtn.disabled = true;
    saveBtn.textContent = tSafe("portfolio_saving");

    fetch("/utbn-backend/api/portfolio_update_profile.php", {
      method: "POST",
      credentials: "include",
      headers: Object.assign({ "Content-Type": "application/json" }, csrfHeaders()),
      body: JSON.stringify(payload)
    })
      .then((res) => res.json())
      .then((data) => {
        saveBtn.disabled = false;
        saveBtn.textContent = tSafe("portfolio_save_changes_btn");

        if (!data.ok) {
          const serverErrorMessages = getServerErrorMessages();
          showModalMessage("error", serverErrorMessages[data.error] || tSafe("portfolio_err_save_failed_generic"));
          if (data.field && FIELD_MAP[data.field]) {
            const mapped = FIELD_MAP[data.field];
            setFieldError(mapped[0], mapped[1], serverErrorMessages[data.error] || tSafe("portfolio_invalid_value"));
          }
          return;
        }

        currentProfile = Object.assign({}, currentProfile, data.profile, {
          avatar_path: pendingAvatarPath !== null ? pendingAvatarPath : currentProfile.avatar_path
        });
        renderProfile(currentProfile);

        showModalMessage("success", tSafe("portfolio_profile_updated"));
        setTimeout(closeModal, 900);
      })
      .catch(() => {
        saveBtn.disabled = false;
        saveBtn.textContent = tSafe("portfolio_save_changes_btn");
        showModalMessage("error", tSafe("portfolio_network_error"));
      });
  });
});
