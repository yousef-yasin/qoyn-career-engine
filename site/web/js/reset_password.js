const checkingEl = document.getElementById("resetChecking");
const invalidEl = document.getElementById("resetInvalid");
const successEl = document.getElementById("resetSuccess");
const formWrapEl = document.getElementById("resetFormWrap");
const form = document.getElementById("resetForm");
const msgEl = document.getElementById("formMsg");

function showMsg(text, type) {
  if (!msgEl) return;
  msgEl.textContent = text || "";
  msgEl.className = type || "";
}

function showPanel(el) {
  [checkingEl, invalidEl, successEl, formWrapEl].forEach((node) => {
    if (node) node.style.display = node === el ? "" : "none";
  });
}

const params = new URLSearchParams(window.location.search);
const token = params.get("token") || "";

(async function verifyToken() {
  if (!token) {
    showPanel(invalidEl);
    return;
  }
  try {
    const res = await fetch(`/utbn-backend/api/forgot_password_verify.php?token=${encodeURIComponent(token)}`, {
      credentials: "include",
    });
    const data = await res.json().catch(() => ({}));
    if (data.ok && data.valid) {
      showPanel(formWrapEl);
    } else {
      showPanel(invalidEl);
    }
  } catch (err) {
    console.error(err);
    showPanel(invalidEl);
  }
})();

if (form) {
  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    showMsg("", "");

    const password = document.getElementById("password").value;
    const confirmPassword = document.getElementById("confirmPassword").value;

    if (password.length < 8) {
      showMsg("Password must be at least 8 characters.", "error");
      return;
    }
    if (password !== confirmPassword) {
      showMsg("Passwords do not match.", "error");
      return;
    }

    const submitBtn = form.querySelector('button[type="submit"]');
    submitBtn.disabled = true;

    try {
      const res = await fetch("/utbn-backend/api/forgot_password_reset.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        credentials: "include",
        body: JSON.stringify({ token, password }),
      });
      const data = await res.json().catch(() => ({}));

      if (!res.ok || !data.ok) {
        if (data.error === "INVALID_OR_EXPIRED_TOKEN") {
          showPanel(invalidEl);
          return;
        }
        const text = data.error === "WEAK_PASSWORD"
          ? "Password must be at least 8 characters."
          : "Something went wrong. Please try again.";
        showMsg(text, "error");
        submitBtn.disabled = false;
        return;
      }

      showPanel(successEl);
    } catch (err) {
      console.error(err);
      showMsg("Connection problem. Make sure the server is running.", "error");
      submitBtn.disabled = false;
    }
  });
}
