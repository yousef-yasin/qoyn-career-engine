<?php
require_once __DIR__ . "/includes/auth.php";
if (!isset($_SESSION["user_id"])) { header("Location: login.html"); exit; }
$cert_id = (int)($_GET["cert_id"] ?? 0);
if ($cert_id <= 0) { header("Location: certificates.html"); exit; }
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title data-i18n="certificate_view_title_tag">Certificate</title>
  <script src="assets/js/i18n.js"></script>
  <style>
    body{margin:0;font-family:Arial;background:#f3f4f6}
    .page{max-width:900px;margin:24px auto;padding:24px}
    .cert{
      background:#fff;border:10px solid #111827;border-radius:18px;
      padding:36px;text-align:center
    }
    h1{margin:0 0 12px}
    .muted{color:#475569}
    .name{font-size:34px;font-weight:800;margin:18px 0;color:#111827}
    .btn{margin-top:16px;padding:10px 14px;border:none;border-radius:12px;background:#111827;color:#fff;cursor:pointer}
    @media print {.btn{display:none} .lang-dropdown{display:none} body{background:#fff} .page{margin:0;padding:0} .cert{border-radius:0}}
    .lang-dropdown{position:fixed;top:14px;right:14px;z-index:10}
    .lang-switch{position:relative;width:76px;height:40px;border-radius:999px;background:#fff;border:1px solid #dfe3ea;box-shadow:0 4px 12px rgba(0,0,0,.08);display:flex;align-items:center;justify-content:space-between;padding:4px;overflow:hidden;direction:ltr}
    .lang-switch-thumb{position:absolute;top:4px;left:4px;width:32px;height:32px;border-radius:50%;background:#111827;transition:left .28s ease;z-index:1}
    .lang-switch.is-ar .lang-switch-thumb{left:40px}
    .lang-option{position:relative;z-index:2;width:32px;height:32px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-weight:800;font-size:12px;color:#6b7280;transition:color .2s ease}
    .lang-option.active{color:#fff}
  </style>
</head>
<body>
  <div class="lang-dropdown" id="langDropdown">
    <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
      <span class="lang-switch-thumb" id="langSwitchThumb"></span>
      <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
      <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
    </div>
  </div>
  <div class="page">
    <div class="cert">
      <h1 id="title">...</h1>
      <div class="muted" data-i18n="certificate_view_subtitle">هذه الشهادة تُثبت إتمامك للمرحلة الأولى في UTBN</div>
      <div class="name" id="studentName">...</div>
      <div class="muted" id="issuedAt">...</div>
      <button class="btn" onclick="window.print()" data-i18n="certificate_view_print_btn">طباعة / حفظ PDF</button>
    </div>
  </div>

  <script>
    const API_BASE = "/utbn-backend/api";
    function tSafe(key, fallback){ return (typeof t === "function") ? t(key) : (fallback ?? key); }
    let LAST_CERT_ISSUED_AT = null;
    async function apiGet(path){
      const res = await fetch(API_BASE + "/" + path, {credentials:"include"});
      const j = await res.json();
      if (!res.ok) throw j;
      return j;
    }
    async function load(){
      const me = await apiGet("me.php");
      const r = await apiGet("certificate_my.php");
      const cert = r.certificates.find(x => Number(x.id) === <?php echo $cert_id; ?>);
      if (!cert) { location.href="certificates.html"; return; }
      document.getElementById("title").textContent = cert.title;
      document.getElementById("studentName").textContent = me.full_name;
      LAST_CERT_ISSUED_AT = cert.issued_at;
      document.getElementById("issuedAt").textContent = tSafe("certificate_view_issued_at_prefix") + cert.issued_at;
    }
    load().catch(()=>location.href="certificates.html");
    document.addEventListener("languageChanged", () => {
      if (LAST_CERT_ISSUED_AT) document.getElementById("issuedAt").textContent = tSafe("certificate_view_issued_at_prefix") + LAST_CERT_ISSUED_AT;
    });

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
