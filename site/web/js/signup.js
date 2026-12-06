console.log("signup.js loaded ✅");

document.getElementById("goLogin")?.addEventListener("click", () => {
  window.location.href = "login.html";
});

const form = document.getElementById("signupForm");
const msg = document.getElementById("msg");

const SIGNUP_ERROR_MESSAGES = {
  MISSING_FIELDS: "Please fill in all the required fields.",
  INVALID_FULL_NAME: "Please enter your full name.",
  INVALID_EMAIL: "Please enter a valid email address.",
  INVALID_PHONE: "Please enter a valid phone number.",
  WEAK_PASSWORD: "Password must be at least 6 characters long.",
  TOO_MANY_ATTEMPTS: "Too many attempts. Please wait a moment and try again.",
  EMAIL_EXISTS_ANY: "An account with this email already exists. Try logging in instead.",
  SIGNUP_FAILED: "We couldn't create your account. Please try again shortly.",
  INVALID_COMPANY_NAME: "Please enter your company name.",
  INVALID_PARTNER_TYPE: "Please select a partner type.",
};

function friendlySignupError(code, fallback) {
  if (code && SIGNUP_ERROR_MESSAGES[code]) return SIGNUP_ERROR_MESSAGES[code];
  return fallback || "We couldn't create your account. Please try again.";
}

function showMsg(t, type) {
  if (!msg) return;
  msg.textContent = t || "";
  msg.setAttribute("role", t ? "alert" : "presentation");
  msg.classList.remove("msg-error", "msg-success");
  if (t && type) msg.classList.add(type === "success" ? "msg-success" : "msg-error");
}

function isPartnerMode() {
  // مصدر الحقيقة الوحيد
  if (typeof window.getSignupMode === "function") {
    return window.getSignupMode() === "partner";
  }
  return false;
}

const submitBtn = form?.querySelector('button[type="submit"]');
const submitBtnDefaultText = submitBtn ? submitBtn.textContent : "";

function setSubmitting(isSubmitting) {
  if (!submitBtn) return;
  submitBtn.disabled = isSubmitting;
  submitBtn.textContent = isSubmitting ? "Signing up…" : submitBtnDefaultText;
}

form?.addEventListener("submit", async (e) => {
  e.preventDefault();

  const partnerMode = isPartnerMode();

  const email = (document.getElementById("email")?.value || "").trim().toLowerCase();
  const password = document.getElementById("password")?.value || "";
  const confirm = document.getElementById("confirm")?.value || "";

  showMsg("");

  if (!email || !password) {
    showMsg("Please fill in your email and password.", "error");
    return;
  }

  if (password.length < 6) {
    showMsg("Password must be at least 6 characters long.", "error");
    return;
  }

  if (password !== confirm) {
    showMsg("Password and confirmation do not match.", "error");
    return;
  }

  let endpoint = "";
  let payload = {};

  if (partnerMode) {
    const company_name =
      ((document.getElementById("company_name")?.value) ||
       (document.getElementById("full_name")?.value) ||
       "").trim();

    const partner_type =
      ((document.getElementById("partner_type")?.value) ||
       (document.getElementById("type")?.value) ||
       "").trim();

    if (!company_name || !partner_type) {
      showMsg("Please fill in your company name and partner type.", "error");
      return;
    }

    endpoint = "/utbn-backend/api/signup_partner.php";
    payload = { company_name, email, partner_type, password };

  } else {
    const full_name = (document.getElementById("full_name")?.value || "").trim();
    const phone = (document.getElementById("phone")?.value || "").trim();

    if (!full_name) {
      showMsg("Please enter your full name.", "error");
      return;
    }

    endpoint = "/utbn-backend/api/signup.php";
    payload = { full_name, email, phone, password };
  }

  setSubmitting(true);

  try {
    const res = await fetch(endpoint, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      credentials: "include",
      body: JSON.stringify(payload),
    });

    const data = await res.json().catch(() => ({}));
    console.log("SIGNUP:", endpoint, res.status, data);

    const success = (data.ok === true || data.success === true);
    if (!res.ok || !success) {
      showMsg(friendlySignupError(data.error, data.message), "error");
      setSubmitting(false);
      return;
    }

    showMsg("Account created! Redirecting you to login…", "success");
    setTimeout(() => {
      window.location.href = "login.html";
    }, 1200);
  } catch (err) {
    console.error(err);
    showMsg("Connection problem. Make sure the server is running.", "error");
    setSubmitting(false);
  }
});
