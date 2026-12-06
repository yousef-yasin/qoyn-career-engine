<?php
require_once __DIR__ . "/includes/auth.php";
if (!isset($_SESSION["user_id"])) { header("Location: login.html"); exit; }
$type = $_GET["type"] ?? "";
$id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
if (($type !== "plan" && $type !== "experience") || $id <= 0) {
  header("Location: index.php");
  exit;
}
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title data-i18n="view_attachment_title_tag">عرض المرفق</title>
  <script src="assets/js/i18n.js"></script>
  <link rel="stylesheet" href="assets/css/app.css">
  <style>
    body{background:#0f172a;color:#fff;margin:0}
    .wrap{max-width:1100px;margin:20px auto;padding:0 14px}
    .top{display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between}
    .btn{display:inline-block;padding:10px 14px;border-radius:12px;border:1px solid rgba(255,255,255,.15);background:rgba(255,255,255,.06);color:#fff;text-decoration:none}
    .btn.primary{background:rgba(59,130,246,.25);border-color:rgba(59,130,246,.55)}
    .card{margin-top:14px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:16px;padding:12px}
    .title{font-size:18px;font-weight:700}
    .muted{opacity:.85;font-size:13px}
    .viewer{margin-top:10px;border-radius:14px;overflow:hidden;border:1px solid rgba(255,255,255,.12);background:#0b1220}
    iframe{width:100%;height:78vh;border:0}
    img{max-width:100%;height:auto;display:block;margin:0 auto}
    .center{display:flex;align-items:center;justify-content:center}
    .lang-switch{position:relative;width:76px;height:40px;border-radius:999px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);display:flex;align-items:center;justify-content:space-between;padding:4px;overflow:hidden;direction:ltr}
    .lang-switch-thumb{position:absolute;top:4px;left:4px;width:32px;height:32px;border-radius:50%;background:#3b82f6;transition:left .28s ease;z-index:1}
    .lang-switch.is-ar .lang-switch-thumb{left:40px}
    .lang-option{position:relative;z-index:2;width:32px;height:32px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-weight:800;font-size:12px;color:rgba(255,255,255,.6);transition:color .2s ease}
    .lang-option.active{color:#fff}
  </style>
</head>
<body>
<div class="wrap">
  <div class="top">
    <a class="btn" href="<?php echo ($type==='plan') ? 'plan.php' : 'experiences.php'; ?>" data-i18n="partner_course_videos_back">⬅ رجوع</a>
    <a class="btn" href="index.php" data-i18n="home">الرئيسية</a>
    <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
      <span class="lang-switch-thumb" id="langSwitchThumb"></span>
      <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
      <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
    </div>
    <a class="btn primary" id="openDirect" href="#" target="_blank" rel="noopener" data-i18n="view_attachment_open_direct">فتح مباشر</a>
  </div>

  <div class="card">
    <div class="title" id="t">...</div>
    <div class="muted" id="m">...</div>
    <div class="viewer" id="viewer">
      <div class="center" style="padding:30px" id="loading" data-i18n="loading">جاري التحميل...</div>
    </div>
  </div>
</div>

<script>
const API = "/utbn-backend/api/attachments";
const TYPE = <?php echo json_encode($type); ?>;
const ID = <?php echo (int)$id; ?>;

function esc(s){return String(s||"").replace(/[&<>"']/g, c=>({ "&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","'":"&#39;" }[c]));}
function tSafe(key, fallback){ return (typeof t === "function") ? t(key) : (fallback ?? key); }

async function load(){
  const res = await fetch(`${API}/list.php?type=${TYPE}`, {credentials:"include"});
  if(!res.ok){ location.replace("login.html"); return; }
  const arr = await res.json();
  const it = arr.find(x => Number(x.id) === Number(ID));
  if(!it){
    document.getElementById("t").textContent = tSafe("view_attachment_not_found_title","المرفق غير موجود");
    document.getElementById("m").textContent = "";
    document.getElementById("loading").textContent = tSafe("view_attachment_not_found_msg","لا يوجد ملف بهذا الرقم.");
    return;
  }

  const url = `/utbn-backend/${it.file_path}`;
  document.getElementById("t").textContent = it.title || it.original_name;
  document.getElementById("m").textContent = (it.created_at ? `${tSafe("view_attachment_uploaded_prefix")}${it.created_at}` : "");
  const open = document.getElementById("openDirect");
  open.href = url;

  const viewer = document.getElementById("viewer");
  const isImg = (it.mime_type || "").startsWith("image/");
  viewer.innerHTML = isImg
    ? `<img src="${url}" alt="${esc(it.title || it.original_name)}">`
    : `<iframe src="${url}"></iframe>`;
}

load();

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
