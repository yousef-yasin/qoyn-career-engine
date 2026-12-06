<?php
require_once __DIR__ . "/includes/auth.php";
require_login_page();
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title data-i18n="video_title_tag">مشاهدة فيديو</title>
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
        <h1 id="title">...</h1>
        <div class="muted" id="note"></div>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
          <span class="lang-switch-thumb" id="langSwitchThumb"></span>
          <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
          <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
        </div>
        <button class="btn primary" id="watchedBtn" data-i18n="video_watched_btn">تمت المشاهدة</button>
        <a class="btn ghost" id="backBtn" href="index.php" data-i18n="back">رجوع</a>
      </div>
    </div>

    <div class="card" style="margin-top:14px">
      <div style="position:relative;padding-top:56.25%">
        <iframe id="frame" src="" style="position:absolute;inset:0;width:100%;height:100%;border:0;border-radius:14px"
          allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
      </div>
      <div class="muted" id="msg" style="margin-top:10px;min-height:20px"></div>
    </div>
  </div>

  <script src="assets/js/app.js"></script>
  <script>
    function tSafe(key, fallback){ return (typeof t === "function") ? t(key) : (fallback ?? key); }
    let trainingId = null;

    async function load() {
      const video_id = Number(qs("video_id")||0);
      if (!video_id) return location.replace("index.php");

      const v = await apiGet(`video_get.php?video_id=${video_id}`);
      trainingId = v.training_id;

      document.getElementById("title").textContent = v.title;
      document.getElementById("frame").src = v.video_url;
      document.getElementById("backBtn").href = `course.php?course_id=${qs("course_id")||""}`;
      document.getElementById("note").textContent = tSafe("video_note","بعد المشاهدة اضغط: تمت المشاهدة (ليحسب التقدم).");
    }

    document.getElementById("watchedBtn").addEventListener("click", async () => {
      const msg = document.getElementById("msg");
      msg.textContent = tSafe("video_saving","جارٍ الحفظ...");
      try {
        const video_id = Number(qs("video_id")||0);
        await apiPost("video_watch.php", { video_id, watched: 1 });
        msg.textContent = tSafe("video_saved_ok","تم ✅");
        msg.style.color = "#86efac";
        setTimeout(() => history.back(), 500);
      } catch (e) {
        msg.textContent = tSafe("video_save_failed","فشل الحفظ ❌");
        msg.style.color = "#fca5a5";
      }
    });

    load().catch(err => {
      console.error(err);
      alert(tSafe("video_locked_alert","الفيديو مقفل (بدك اشتراك) أو لست مسجل دخول."));
      location.replace("subscription.html");
    });

    document.addEventListener("languageChanged", () => {
      const note = document.getElementById("note");
      if (note && note.textContent) note.textContent = tSafe("video_note");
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
