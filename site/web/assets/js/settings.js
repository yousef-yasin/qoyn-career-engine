document.addEventListener("DOMContentLoaded", () => {
  function tSafe(key) {
    return (typeof t === "function") ? t(key) : key;
  }

  function csrfHeaders() {
    const token = localStorage.getItem("csrf_token") || "";
    return token ? { "X-CSRF-Token": token } : {};
  }

  const EYE_OPEN = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.8"/></svg>';
  const EYE_CLOSED = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none"><path d="M3 3l18 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M9.9 5.2A10.4 10.4 0 0 1 12 5c6.5 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6C4 8.3 2 12 2 12s3.5 7 10 7c1.4 0 2.6-.3 3.7-.8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';

  /* =========================================================
     Sidebar navigation — plain in-page scroll, with a scroll-spy
     to keep the active row in sync with whichever section is
     actually in view (not just the one last clicked).
     ========================================================= */
  const navItems = [
    { link: document.getElementById("settingsNavProfile"), section: document.getElementById("profileSection") },
    { link: document.getElementById("settingsNavPassword"), section: document.getElementById("passwordSection") },
    { link: document.getElementById("settingsNavForgot"), section: document.getElementById("forgotSection") }
  ].filter((entry) => entry.link && entry.section);

  function setActiveNav(link) {
    navItems.forEach((entry) => entry.link.classList.toggle("active", entry.link === link));
  }

  navItems.forEach((entry) => {
    entry.link.addEventListener("click", () => setActiveNav(entry.link));
  });

  if (navItems.length && "IntersectionObserver" in window) {
    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        const match = navItems.find((n) => n.section === entry.target);
        if (match) setActiveNav(match.link);
      });
    }, { rootMargin: "-120px 0px -60% 0px", threshold: 0.01 });
    navItems.forEach((entry) => observer.observe(entry.section));
  }

  /* =========================================================
     Field error helpers (same shape as assets/js/portfolio.js)
     ========================================================= */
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
  function showMsg(el, type, text) {
    if (!el) return;
    el.className = "settings-msg " + type;
    el.textContent = text;
  }
  function hideMsg(el) {
    if (!el) return;
    el.className = "settings-msg";
    el.textContent = "";
  }

  /* =========================================================
     Load current account data
     ========================================================= */
  const avatarPreview = document.getElementById("settingsAvatarPreview");
  const fullNameInput = document.getElementById("settingsFullName");
  const emailInput = document.getElementById("settingsEmail");

  let currentAccount = { full_name: "", email: "", avatar_path: null };

  function renderAvatar() {
    if (!avatarPreview || !window.QoynAvatar) return;
    window.QoynAvatar.render(avatarPreview, { avatar_path: currentAccount.avatar_path, name: currentAccount.full_name });
  }

  function loadAccount() {
    return fetch("/utbn-backend/api/me.php", { credentials: "include" })
      .then((res) => res.json())
      .then((data) => {
        if (!data || data.error) return;
        currentAccount = {
          full_name: data.full_name || "",
          email: data.email || "",
          avatar_path: data.avatar_path || null
        };
        if (fullNameInput) fullNameInput.value = currentAccount.full_name;
        if (emailInput) emailInput.value = currentAccount.email;
        renderAvatar();
      })
      .catch(() => {});
  }
  loadAccount();

  /* =========================================================
     Profile picture upload — reuses the same endpoint and
     security rules (type/size validated both client + server
     side) as the Portfolio page's avatar upload.
     ========================================================= */
  const avatarInput = document.getElementById("settingsAvatarInput");
  const avatarError = document.getElementById("settingsAvatarError");
  const camBtn = document.getElementById("settingsAvatarCamBtn");
  const chooseImageBtn = document.getElementById("settingsChooseImageBtn");

  if (camBtn && avatarInput) camBtn.addEventListener("click", () => avatarInput.click());
  if (chooseImageBtn && avatarInput) chooseImageBtn.addEventListener("click", () => avatarInput.click());

  if (avatarInput) {
    avatarInput.addEventListener("change", () => {
      const file = avatarInput.files[0];
      if (!file) return;

      if (avatarError) avatarError.textContent = "";

      const allowedTypes = ["image/jpeg", "image/png", "image/webp"];
      if (!allowedTypes.includes(file.type)) {
        if (avatarError) avatarError.textContent = tSafe("settings_err_avatar_type");
        avatarInput.value = "";
        return;
      }
      if (file.size > 3 * 1024 * 1024) {
        if (avatarError) avatarError.textContent = tSafe("settings_err_avatar_size");
        avatarInput.value = "";
        return;
      }

      const fd = new FormData();
      fd.append("avatar", file);
      if (avatarPreview) avatarPreview.style.opacity = "0.5";

      fetch("/utbn-backend/api/portfolio_upload_avatar.php", {
        method: "POST",
        credentials: "include",
        headers: csrfHeaders(),
        body: fd
      })
        .then((res) => res.json())
        .then((data) => {
          if (avatarPreview) avatarPreview.style.opacity = "";
          if (!data.ok) {
            if (avatarError) avatarError.textContent = tSafe("settings_err_avatar_upload_failed");
            return;
          }
          currentAccount.avatar_path = data.avatar_path;
          renderAvatar();
        })
        .catch(() => {
          if (avatarPreview) avatarPreview.style.opacity = "";
          if (avatarError) avatarError.textContent = tSafe("settings_err_avatar_network");
        })
        .finally(() => { avatarInput.value = ""; });
    });
  }

  /* =========================================================
     Profile Information — Save Changes
     ========================================================= */
  const profileSaveBtn = document.getElementById("settingsProfileSaveBtn");
  const profileMsg = document.getElementById("settingsProfileMsg");

  function validateProfileForm() {
    clearFieldError("settingsFullNameField", "settingsFullNameError");
    clearFieldError("settingsEmailField", "settingsEmailError");
    let valid = true;

    const name = fullNameInput ? fullNameInput.value.trim() : "";
    if (name === "") {
      setFieldError("settingsFullNameField", "settingsFullNameError", tSafe("settings_err_full_name_required"));
      valid = false;
    } else if (name.length > 100) {
      setFieldError("settingsFullNameField", "settingsFullNameError", tSafe("settings_err_full_name_too_long"));
      valid = false;
    }

    const email = emailInput ? emailInput.value.trim() : "";
    if (email === "") {
      setFieldError("settingsEmailField", "settingsEmailError", tSafe("settings_err_email_required"));
      valid = false;
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      setFieldError("settingsEmailField", "settingsEmailError", tSafe("settings_err_invalid_email"));
      valid = false;
    }

    return valid;
  }

  const PROFILE_SERVER_ERRORS = {
    FULL_NAME_REQUIRED: "settings_err_full_name_required",
    FULL_NAME_TOO_LONG: "settings_err_full_name_too_long",
    EMAIL_REQUIRED: "settings_err_email_required",
    INVALID_EMAIL: "settings_err_invalid_email",
    EMAIL_EXISTS: "settings_err_email_exists",
    NOT_LOGGED_IN: "settings_err_session_expired"
  };
  const PROFILE_FIELD_MAP = {
    full_name: ["settingsFullNameField", "settingsFullNameError"],
    email: ["settingsEmailField", "settingsEmailError"]
  };

  if (profileSaveBtn) {
    profileSaveBtn.addEventListener("click", () => {
      hideMsg(profileMsg);

      if (!validateProfileForm()) {
        showMsg(profileMsg, "error", tSafe("settings_fix_highlighted_fields"));
        return;
      }

      const payload = {
        full_name: fullNameInput.value.trim(),
        email: emailInput.value.trim().toLowerCase()
      };

      profileSaveBtn.disabled = true;
      const originalLabel = profileSaveBtn.textContent;
      profileSaveBtn.textContent = tSafe("settings_saving");

      fetch("/utbn-backend/api/account_update.php", {
        method: "POST",
        credentials: "include",
        headers: Object.assign({ "Content-Type": "application/json" }, csrfHeaders()),
        body: JSON.stringify(payload)
      })
        .then((res) => res.json())
        .then((data) => {
          profileSaveBtn.disabled = false;
          profileSaveBtn.textContent = originalLabel;

          if (!data.ok) {
            const key = PROFILE_SERVER_ERRORS[data.error] || "settings_err_save_failed";
            showMsg(profileMsg, "error", tSafe(key));
            if (data.field && PROFILE_FIELD_MAP[data.field]) {
              const mapped = PROFILE_FIELD_MAP[data.field];
              setFieldError(mapped[0], mapped[1], tSafe(key));
            }
            return;
          }

          currentAccount.full_name = data.full_name;
          currentAccount.email = data.email;
          renderAvatar();
          showMsg(profileMsg, "success", tSafe("settings_profile_updated"));
        })
        .catch(() => {
          profileSaveBtn.disabled = false;
          profileSaveBtn.textContent = originalLabel;
          showMsg(profileMsg, "error", tSafe("settings_network_error"));
        });
    });
  }

  /* =========================================================
     Change Password
     ========================================================= */
  document.querySelectorAll(".toggle-visibility").forEach((btn) => {
    btn.addEventListener("click", () => {
      const targetId = btn.getAttribute("data-target");
      const input = document.getElementById(targetId);
      if (!input) return;
      const showing = input.type === "text";
      input.type = showing ? "password" : "text";
      btn.innerHTML = showing ? EYE_OPEN : EYE_CLOSED;
    });
  });

  const currentPasswordInput = document.getElementById("settingsCurrentPassword");
  const newPasswordInput = document.getElementById("settingsNewPassword");
  const confirmPasswordInput = document.getElementById("settingsConfirmPassword");
  const passwordUpdateBtn = document.getElementById("settingsPasswordUpdateBtn");
  const passwordMsg = document.getElementById("settingsPasswordMsg");

  function clearPasswordErrors() {
    clearFieldError("settingsCurrentPasswordField", "settingsCurrentPasswordError");
    clearFieldError("settingsNewPasswordField", "settingsNewPasswordError");
    clearFieldError("settingsConfirmPasswordField", "settingsConfirmPasswordError");
  }

  function validatePasswordForm() {
    clearPasswordErrors();
    let valid = true;

    const current = currentPasswordInput ? currentPasswordInput.value : "";
    const next = newPasswordInput ? newPasswordInput.value : "";
    const confirm = confirmPasswordInput ? confirmPasswordInput.value : "";

    if (current === "") {
      setFieldError("settingsCurrentPasswordField", "settingsCurrentPasswordError", tSafe("settings_err_missing_password_fields"));
      valid = false;
    }
    if (next === "" || confirm === "") {
      setFieldError("settingsConfirmPasswordField", "settingsConfirmPasswordError", tSafe("settings_err_missing_password_fields"));
      valid = false;
    } else if (next.length < 8) {
      setFieldError("settingsNewPasswordField", "settingsNewPasswordError", tSafe("settings_err_weak_password"));
      valid = false;
    } else if (next !== confirm) {
      setFieldError("settingsConfirmPasswordField", "settingsConfirmPasswordError", tSafe("settings_err_password_mismatch"));
      valid = false;
    }

    return valid;
  }

  const PASSWORD_SERVER_ERRORS = {
    MISSING_FIELDS: "settings_err_missing_password_fields",
    PASSWORD_MISMATCH: "settings_err_password_mismatch",
    WEAK_PASSWORD: "settings_err_weak_password",
    INVALID_CURRENT_PASSWORD: "settings_err_current_password_wrong",
    TOO_MANY_ATTEMPTS: "settings_err_too_many_attempts",
    NOT_LOGGED_IN: "settings_err_session_expired"
  };
  const PASSWORD_FIELD_MAP = {
    current_password: ["settingsCurrentPasswordField", "settingsCurrentPasswordError"],
    new_password: ["settingsNewPasswordField", "settingsNewPasswordError"],
    confirm_password: ["settingsConfirmPasswordField", "settingsConfirmPasswordError"]
  };

  if (passwordUpdateBtn) {
    passwordUpdateBtn.addEventListener("click", () => {
      hideMsg(passwordMsg);

      if (!validatePasswordForm()) {
        showMsg(passwordMsg, "error", tSafe("settings_fix_highlighted_fields"));
        return;
      }

      const payload = {
        current_password: currentPasswordInput.value,
        new_password: newPasswordInput.value,
        confirm_password: confirmPasswordInput.value
      };

      passwordUpdateBtn.disabled = true;
      const originalLabel = passwordUpdateBtn.textContent;
      passwordUpdateBtn.textContent = tSafe("settings_updating");

      fetch("/utbn-backend/api/account_change_password.php", {
        method: "POST",
        credentials: "include",
        headers: Object.assign({ "Content-Type": "application/json" }, csrfHeaders()),
        body: JSON.stringify(payload)
      })
        .then((res) => res.json())
        .then((data) => {
          passwordUpdateBtn.disabled = false;
          passwordUpdateBtn.textContent = originalLabel;

          if (!data.ok) {
            const key = PASSWORD_SERVER_ERRORS[data.error] || "settings_err_save_failed";
            showMsg(passwordMsg, "error", tSafe(key));
            if (data.field && PASSWORD_FIELD_MAP[data.field]) {
              const mapped = PASSWORD_FIELD_MAP[data.field];
              setFieldError(mapped[0], mapped[1], tSafe(key));
            }
            return;
          }

          currentPasswordInput.value = "";
          newPasswordInput.value = "";
          confirmPasswordInput.value = "";
          showMsg(passwordMsg, "success", tSafe("settings_password_updated"));
        })
        .catch(() => {
          passwordUpdateBtn.disabled = false;
          passwordUpdateBtn.textContent = originalLabel;
          showMsg(passwordMsg, "error", tSafe("settings_network_error"));
        });
    });
  }
});
