<?php
require_once __DIR__ . "/includes/auth.php";
if (!isset($_SESSION["user_id"])) { header("Location: login.html"); exit; }
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <title data-i18n="upload_experience_title_tag">إرفاق الخبرات / الدورات</title>
  <script src="assets/js/i18n.js"></script>
  <link rel="stylesheet" href="assets/css/app.css">
  <style>
    .wrap{max-width:800px;margin:30px auto;color:#fff}
    .card{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:16px;padding:16px}
    .row{display:flex;gap:10px;flex-wrap:wrap}
    input,button{padding:10px;border-radius:10px;border:1px solid rgba(255,255,255,.15);background:rgba(0,0,0,.2);color:#fff}
    button{cursor:pointer}
    a{color:#fff}
    .item{padding:10px;border-bottom:1px solid rgba(255,255,255,.12)}
    .lang-switch{position:relative;width:76px;height:40px;border-radius:999px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);display:inline-flex;align-items:center;justify-content:space-between;padding:4px;overflow:hidden;direction:ltr;vertical-align:middle;margin-inline-start:10px}
    .lang-switch-thumb{position:absolute;top:4px;left:4px;width:32px;height:32px;border-radius:50%;background:#3b82f6;transition:left .28s ease;z-index:1}
    .lang-switch.is-ar .lang-switch-thumb{left:40px}
    .lang-option{position:relative;z-index:2;width:32px;height:32px;border:none;background:transparent;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-weight:800;font-size:12px;color:rgba(255,255,255,.6);transition:color .2s ease}
    .lang-option.active{color:#fff}
  </style>
</head>
<body>
<div class="wrap">
  <a href="index.php" data-i18n="partner_course_videos_back">⬅ رجوع</a>
  <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
    <span class="lang-switch-thumb" id="langSwitchThumb"></span>
    <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
    <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
  </div>
  <h2 data-i18n="upload_experience_title_tag">إرفاق الخبرات / الدورات</h2>

  <div class="card">
    <form id="f" class="row">
      <input name="title" placeholder="عنوان (اختياري) مثل: شهادة Python / خبرة تدريب" style="flex:1;min-width:240px" data-i18n-placeholder="upload_experience_title_placeholder">
      <input type="file" name="file" accept=".pdf,image/*" required>
      <button type="submit" data-i18n="upload_experience_upload_btn">رفع</button>
    </form>
    <p id="msg"></p>
  </div>

  <h3 data-i18n="upload_experience_your_attachments">مرفقاتك</h3>
  <div class="card" id="list"></div>
</div>

<script>
const API = "/utbn-backend/api/attachments";
function tSafe(key, fallback){ return (typeof t === "function") ? t(key) : (fallback ?? key); }

async function loadList(){
  const res = await fetch(`${API}/list.php?type=experience`, {credentials:"include"});
  const data = await res.json();
  const box = document.getElementById("list");
  box.innerHTML = "";
  data.forEach(x=>{
    const url = `/utbn-backend/${x.file_path}`;
    box.innerHTML += `
      <div class="item">
        <b>${x.title || x.original_name}</b><br>
        <a href="${url}" target="_blank">${tSafe("upload_experience_open_file","فتح الملف")}</a>
        <div style="opacity:.8;font-size:12px">${x.created_at}</div>
      </div>
    `;
  });
}

document.getElementById("f").addEventListener("submit", async (e)=>{
  e.preventDefault();
  const msg = document.getElementById("msg");
  msg.textContent = tSafe("upload_experience_uploading","جاري الرفع...");

  const fd = new FormData(e.target);
  fd.append("type","experience");

  const res = await fetch(`${API}/upload.php`, {
    method:"POST",
    credentials:"include",
    body: fd
  });

  const j = await res.json().catch(()=>({}));
  if(res.ok){
    msg.textContent = tSafe("upload_experience_uploaded_ok","تم رفع الخبرات/الدورات ✅");
    e.target.reset();
    loadList();
  }else{
    msg.textContent = tSafe("upload_experience_upload_failed","فشل الرفع ❌ ") + (j.error || "");
  }
});

loadList();
document.addEventListener("languageChanged", loadList);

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
