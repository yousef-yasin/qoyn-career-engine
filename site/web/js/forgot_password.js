const form = document.getElementById("forgotForm");
const msgEl = document.getElementById("formMsg");

function showMsg(text, type) {
  if (!msgEl) return;
  msgEl.textContent = text || "";
  msgEl.className = type || "";
}

if (form) {
  form.addEventListener("submit", async (e) => {
    e.preventDefault();

    const email = document.getElementById("email").value.trim().toLowerCase();
    showMsg("", "");

    const submitBtn = form.querySelector('button[type="submit"]');
    submitBtn.disabled = true;

    try {
      const res = await fetch("/utbn-backend/api/forgot_password_request.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        credentials: "include",
        body: JSON.stringify({ email }),
      });
      const data = await res.json().catch(() => ({}));

      if (!res.ok || !data.ok) {
        const text = data.error === "INVALID_EMAIL"
          ? "Please enter a valid email address."
          : (data.message || data.error || "Something went wrong. Please try again.");
        showMsg(text, "error");
        submitBtn.disabled = false;
        return;
      }

      showMsg(data.message || "If an account exists for that email, a reset link has been sent.", "success");
      form.reset();
      submitBtn.disabled = false;
    } catch (err) {
      console.error(err);
      showMsg("Connection problem. Make sure the server is running.", "error");
      submitBtn.disabled = false;
    }
  });
}
