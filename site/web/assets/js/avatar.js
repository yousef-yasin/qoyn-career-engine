/*
 * QOYN shared avatar renderer.
 *
 * student_profiles.avatar_path is the single source of truth for the
 * profile photo across the platform. Any script that needs to display a
 * user's avatar should call QoynAvatar.render(el, { avatar_path, name })
 * instead of writing its own img/initials logic — this keeps the fallback
 * rule (initials when no photo) identical everywhere it's used.
 */
window.QoynAvatar = (function () {
  function initialsFrom(name) {
    if (!name) return "";
    const parts = String(name).trim().split(/\s+/).filter(Boolean);
    const first = parts[0] ? parts[0][0] : "";
    const second = parts.length > 1 ? parts[1][0] : "";
    return (first + second).toUpperCase();
  }

  function urlFor(avatarPath) {
    if (!avatarPath) return null;
    return "/utbn-backend/" + String(avatarPath).replace(/^\/+/, "");
  }

  function render(el, profile) {
    if (!el) return;
    const avatarPath = profile && profile.avatar_path;
    const name = profile && profile.name;

    if (avatarPath) {
      el.innerHTML = "";
      const img = document.createElement("img");
      img.src = urlFor(avatarPath);
      img.alt = name ? name + "'s profile photo" : "Profile photo";
      img.className = "qoyn-avatar-fill";
      el.appendChild(img);
    } else {
      el.textContent = initialsFrom(name) || "?";
    }
  }

  return { render, initialsFrom, urlFor };
})();
