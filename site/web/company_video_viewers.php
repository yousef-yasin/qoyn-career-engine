<?php
require_once __DIR__ . "/includes/auth.php";
if (!isset($_SESSION["user_id"])) { header("Location: login.html"); exit; }
if (isset($_SESSION["role"]) && $_SESSION["role"] !== "partner") { header("Location: index.php"); exit; }

$video_id = (int)($_GET["video_id"] ?? 0);
if(!$video_id) die("video_id مفقود");
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title data-i18n="company_video_viewers_title_tag">طلاب الفيديو</title>
  <script src="assets/js/i18n.js"></script>
  <link rel="stylesheet" href="assets/css/style.css"/>
  <style>
    table{width:100%;border-collapse:collapse;margin-top:12px}
    th,td{padding:10px;border-bottom:1px solid rgba(255,255,255,.08);font-size:13px;text-align:right}
    tr:hover{background:rgba(255,255,255,.03)}
    .muted2{opacity:.8;font-size:13px}
    a.link{color:inherit;text-decoration:underline;cursor:pointer}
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
        <h1 id="title" data-i18n="company_video_viewers_title_tag">طلاب الفيديو</h1>
        <div class="muted" id="sub">...</div>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
          <span class="lang-switch-thumb" id="langSwitchThumb"></span>
          <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
          <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
        </div>
        <a class="btn ghost" href="company_analytics.php" data-i18n="back">رجوع</a>
      </div>
    </div>

    <div class="card" style="margin-top:14px">
      <div id="box" class="muted2" data-i18n="loading">جاري التحميل...</div>
    </div>
  </div>

<script>
const API="/utbn-backend/api";
const video_id = <?= (int)$video_id ?>;

function esc(s){return String(s??"").replace(/[&<>"']/g,m=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#039;"}[m]));}
function tSafe(key, fallback){ return (typeof t === "function") ? t(key) : (fallback ?? key); }

async function load(){
  const box=document.getElementById("box");
  box.textContent=tSafe("loading","جاري التحميل...");

  const res = await fetch(`${API}/partner_analytics_viewers.php?video_id=${video_id}`, {credentials:"include"});
  const j = await res.json().catch(()=>({}));
  if(!j.ok){ box.innerHTML=`<div class="muted2">${esc(tSafe("company_student_submission_failed_prefix"))}${esc(j.error||"")}</div>`; return; }

  document.getElementById("title").textContent = j.video?.title ? (tSafe("company_video_viewers_students_prefix") + j.video.title) : tSafe("company_video_viewers_title_tag");
  document.getElementById("sub").textContent = tSafe("company_video_viewers_click_hint","اضغط على اسم الطالب لرؤية كيف حل الأسئلة");

  const items = j.items || [];
  if(!items.length){ box.innerHTML = `<div class="muted2">${esc(tSafe("company_video_viewers_no_viewers","لا يوجد طلاب شاهدوا هذا الفيديو بعد"))}</div>`; return; }

  box.innerHTML = `
    <table>
      <thead>
        <tr>
          <th>${esc(tSafe("company_video_viewers_col_student"))}</th>
          <th>${esc(tSafe("company_video_viewers_col_watched"))}</th>
          <th>${esc(tSafe("completed"))}</th>
          <th>${esc(tSafe("score"))}</th>
          <th>${esc(tSafe("company_video_viewers_col_last_submission"))}</th>
        </tr>
      </thead>
      <tbody>
        ${items.map(s=>`
          <tr>
            <td>
              <a class="link" href="company_student_submission.php?video_id=${video_id}&student_id=${encodeURIComponent(s.student_id)}">
                ${esc(s.full_name)} (${esc(s.email)})
              </a>
            </td>
            <td>${Number(s.watched_seconds||0)}s</td>
            <td>${Number(s.completed||0) ? "✅" : "—"}</td>
            <td>${(s.score==null) ? "—" : (Number(s.score)+" / "+Number(s.total||0))}</td>
            <td class="muted2">${esc(s.submitted_at||"—")}</td>
          </tr>
        `).join("")}
      </tbody>
    </table>
  `;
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
