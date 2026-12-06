console.log("login.js loaded ✅");

const form = document.getElementById("loginForm");
const errorEl = document.getElementById("error");

function showError(msg) {
  if (!errorEl) return;
  errorEl.textContent = msg || "";
  errorEl.setAttribute("role", msg ? "alert" : "presentation");
}

const LOGIN_ERROR_MESSAGES = {
  INVALID_LOGIN: "Incorrect email or password. Please try again.",
  WRONG_ROLE: "You're trying to log in with the wrong account type (Student/Partner).",
  MISSING_FIELDS: "Please fill in both your email and password.",
  INVALID_TYPE: "Something went wrong with the login form. Please refresh the page and try again.",
  TOO_MANY_ATTEMPTS: "Too many login attempts. Please wait a moment before trying again.",
  SQL_ERROR: "We're having trouble reaching the server. Please try again shortly.",
};

function friendlyLoginError(code, fallback) {
  if (code && LOGIN_ERROR_MESSAGES[code]) return LOGIN_ERROR_MESSAGES[code];
  return fallback || "We couldn't log you in. Please try again.";
}

function isPartnerMode() {
  // 1) إذا عندك متغير partnerMode بالصفحة (inline script)
  if (typeof window.partnerMode !== "undefined") return !!window.partnerMode;

  // 2) افحص body
  if (document.body.classList.contains("partner-mode")) return true;

  // 3) افحص .page
  const page = document.querySelector(".page");
  return !!(page && page.classList.contains("partner-mode"));
}


if (form) {
  form.addEventListener("submit", async (e) => {
    e.preventDefault();

    const email = document.getElementById("email").value.trim().toLowerCase();
    const password = document.getElementById("password").value;

    const type = isPartnerMode() ? "partner" : "student";

    showError("");

    try {
      const res = await fetch("/utbn-backend/api/login.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        credentials: "include",
        body: JSON.stringify({ email, password, type }),
      });
      const data = await res.json().catch(() => ({}));
      console.log("LOGIN:", res.status, data);

      if (!res.ok || !data.ok) {
        showError(friendlyLoginError(data.error, data.message));
        return;
      }

      localStorage.setItem("csrf_token", data.csrf_token || "");

      const role = data.role || type;

      if (role === "admin") {
        window.location.replace("/utbn-web/dashboard.php");
      } else if (role === "partner") {
        window.location.replace("/utbn-web/company.php");
      } else {
        window.location.replace("student-dashboard.php#home");
      }

    } catch (err) {
      console.error(err);
      showError("مشكلة اتصال بالسيرفر. تأكد أنك مشغل Apache (XAMPP).");
    }
  });
}
