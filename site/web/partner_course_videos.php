<?php
require_once __DIR__ . "/includes/auth.php";
if (!isset($_SESSION["user_id"])) { header("Location: login.html"); exit; }
$course = trim($_GET["course"] ?? "");
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title data-i18n="partner_course_videos_title_tag">فيديوهات الأساتذة</title>
  <script src="assets/js/i18n.js"></script>
  <link rel="stylesheet" href="assets/css/style.css"/>
  <style>
    .lang-switch{position:relative;width:76px;height:40px;border-radius:999px;background:#fff;border:1px solid #dfe3ea;box-shadow:0 4px 12px rgba(0,0,0,.08);display:flex;align-items:center;justify-content:space-between;padding:4px;overflow:hidden;direction:ltr}
    .lang-switch-thumb{position:absolute;top:4px;left:4px;width:32px;height:32px;border-radius:50%;background:#111827;transition:left .28s ease;z-index:1}
    .lang-switch.is-ar .lang-switch-thumb{left:40px}
    .lang-option{position:relative;z-index:2;width:32px;height:32px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-weight:800;font-size:12px;color:#6b7280;transition:color .2s ease}
    .lang-option.active{color:#fff}
  </style>
</head>
<body style="display:block">
<div class="container">

  <div class="topbar">
    <div>
      <h1 data-i18n="partner_course_videos_title_tag">فيديوهات الأساتذة</h1>
      <div class="muted" id="sub"><?= htmlspecialchars($course, ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
      <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
        <span class="lang-switch-thumb" id="langSwitchThumb"></span>
        <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
        <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
      </div>
      <a class="btn ghost" href="courses.php" data-i18n="partner_course_videos_back">⬅ رجوع</a>
    </div>
  </div>

  <div class="card" style="margin-top:14px">
    <ul class="list" id="list"></ul>
    <div class="muted" id="msg" style="min-height:22px"></div>
  </div>

</div>

<script>
const course = <?= json_encode($course, JSON_UNESCAPED_UNICODE) ?>;

function esc(s){
  return String(s ?? "").replace(/[&<>"']/g, m => ({
    "&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#039;"
  }[m]));
}

function tSafe(key, fallback){ return (typeof t === "function") ? t(key) : (fallback ?? key); }

async function load(){
  const msg = document.getElementById("msg");
  const ul = document.getElementById("list");
  msg.textContent = tSafe("loading","جاري التحميل...");
  ul.innerHTML = "";

  const r = await fetch("/utbn-backend/api/student_partner_course_videos.php?course=" + encodeURIComponent(course), {credentials:"include"});
  const j = await r.json().catch(()=>({}));
  if (!r.ok || !j.ok) {
    msg.textContent = tSafe("partner_course_videos_load_failed","تعذر تحميل الفيديوهات");
    return;
  }

  const items = j.items || [];
  if (!items.length) {
    msg.textContent = tSafe("partner_course_videos_empty","لا يوجد فيديوهات لهذه المادة بعد.");
    return;
  }

  msg.textContent = "";
  ul.innerHTML = items.map(v => `
    <li style="display:flex;justify-content:space-between;gap:10px;align-items:center">
      <div>
        <b>${esc(v.video_title)}</b>
        <div class="muted">${esc(v.partner_name)} — ${esc(v.playlist_name)}</div>
      </div>
      <a class="btn ghost" href="partner_video.php?vid=${encodeURIComponent(v.video_id)}">${esc(tSafe("open","فتح"))}</a>
    </li>
  `).join("");
}

load();
document.addEventListener("languageChanged", load);

(function () {
  const langSwitch = document.getElementById("langSwitch");
  const enBtn = document.getElementById("langOptionEn");
  const arBtn = document.getElementById("langOptionAr");
  if (!langSwitch || !enBtn || !arBtn) return;
  function getLangSafe() {
    if (typeof getCurrentLang === "function") return getCurrentLang() || "ar";
    return localStorage.getItem("lang") || "ar";
  }
  function updateLangSwitchUI(lang) {
    const isAr = lang === "ar";
    langSwitch.classList.toggle("is-ar", isAr);
    enBtn.classList.toggle("active", !isAr);
    arBtn.classList.toggle("active", isAr);
  }
  function setLangSafe(lang) {
    if (typeof setLanguage === "function") { setLanguage(lang); return; }
    localStorage.setItem("lang", lang);
    document.documentElement.lang = lang;
    document.documentElement.dir = lang === "ar" ? "rtl" : "ltr";
    document.dispatchEvent(new CustomEvent("languageChanged", { detail: { lang } }));
  }
  enBtn.addEventListener("click", function () { setLangSafe("en"); updateLangSwitchUI("en"); });
  arBtn.addEventListener("click", function () { setLangSafe("ar"); updateLangSwitchUI("ar"); });
  document.addEventListener("languageChanged", function () { updateLangSwitchUI(getLangSafe()); });
  updateLangSwitchUI(getLangSafe());
})();
</script>
</body>
</html>
