async function postJSON(url, payload) {
  const res = await fetch(url, {
    method: "POST",
    headers: {
      "Content-Type": "application/json"
    },
    credentials: "include",
    body: JSON.stringify(payload || {})
  });

  const text = await res.text();
  let data = {};
  try {
    data = JSON.parse(text);
  } catch (e) {
    throw new Error(text || "Invalid JSON response");
  }

  if (!res.ok) {
    throw new Error(data.error || "Request failed");
  }

  return data;
}

function esc(s) {
  return String(s ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;");
}

async function loadRecommendations() {
  const box = document.getElementById("recommendBox");
  box.innerHTML = "Loading...";

  try {
    const data = await postJSON("/utbn-backend/api/recommend_playlists.php", {});

    if (!data.ok) {
      box.innerHTML = `<div style="color:red;">${esc(data.error || "Recommendations failed")}</div>`;
      return;
    }

    const items = (data.recommendations || []).map(r => `
      <div style="border:1px solid #ddd; border-radius:10px; padding:10px; margin-bottom:10px;">
        <div><strong>${esc(r.title)}</strong></div>
        <div>${esc(r.description || "")}</div>
        <div><small>Score: ${esc(r.score)}</small></div>
        <div><small>Reason: ${esc(r.reason)}</small></div>
      </div>
    `).join("");

    box.innerHTML = items || "<div>No recommendations found.</div>";
  } catch (e) {
    box.innerHTML = `<div style="color:red;">${esc(e.message)}</div>`;
  }
}

document.addEventListener("DOMContentLoaded", function () {
  const btnRec = document.getElementById("btnLoadRecommendations");

  if (btnRec) {
    btnRec.addEventListener("click", loadRecommendations);
  }
});