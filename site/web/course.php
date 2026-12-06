<?php
require_once __DIR__ . "/../utbn-backend/api/session_bootstrap.php";

if (!isset($_SESSION["user_id"]) || !isset($_SESSION["role"]) || $_SESSION["role"] !== "student") {
    header("Location: login.html");
    exit;
}
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title data-i18n="course_title_tag">تفاصيل المادة</title>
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
        <div class="muted" id="desc"></div>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
          <span class="lang-switch-thumb" id="langSwitchThumb"></span>
          <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
          <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
        </div>
        <a class="btn ghost" href="index.php" data-i18n="back">رجوع</a>
        <a class="btn ghost" href="subscription.html" data-i18n="course_subscription_link">الاشتراك</a>
      </div>
    </div>

    <div class="card" style="margin-top:14px">
      <h2 data-i18n="course_trainings_title">الدورات/التدريبات داخل المادة</h2>
      <div class="muted" id="subNote" style="margin-bottom:10px"></div>
      <ul class="list" id="trainings"></ul>
    </div>
  </div>

  <script src="assets/js/app.js"></script>
  <script>
    function tSafe(key, fallback){ return (typeof t === "function") ? t(key) : (fallback ?? key); }
    function tFmt(key, vars, fallback){
      let s = tSafe(key, fallback);
      Object.keys(vars || {}).forEach(k => { s = s.replace(new RegExp("\\{" + k + "\\}", "g"), vars[k]); });
      return s;
    }
    let LAST_COURSE_DATA = null;

    async function load() {
      const course_id = Number(qs("course_id")||0);
      if (!course_id) return location.replace("index.php");

      const data = await apiGet(`course_detail.php?course_id=${course_id}`);
      LAST_COURSE_DATA = data;
      document.getElementById("title").textContent = data.course.title;
      document.getElementById("desc").textContent = data.course.description || "";
      document.getElementById("subNote").textContent = data.subscription_active
        ? tSafe("course_sub_active","اشتراكك فعّال ✅ الفيديوهات المدفوعة مفتوحة")
        : tSafe("course_sub_inactive","بدون اشتراك: الفيديوهات المدفوعة ستكون مقفلة 🔒");

      const ul = document.getElementById("trainings");
      ul.innerHTML = "";

      data.trainings.forEach(t => {
        const wrap = document.createElement("li");
        wrap.className = "item";
        wrap.style.alignItems = "flex-start";
        wrap.innerHTML = `
          <div style="flex:1">
            <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap">
              <div>
                <b>${escapeHtml(t.title)}</b>
                <div class="muted">${escapeHtml(t.description||"")}</div>
              </div>
              <span class="badge ok">+${t.coin_reward} coins</span>
            </div>

            <div style="margin-top:10px" class="muted">${tSafe("course_videos_label","الفيديوهات")}</div>
            <ul class="list" style="margin-top:8px">
              ${t.videos.map(v => `
                <li class="item">
                  <div style="flex:1">
                    ${escapeHtml(v.title)}
                    ${v.is_paid ? `<span class="badge warn">${tSafe("course_badge_paid","Paid")}</span>` : `<span class="badge ok">${tSafe("course_badge_free","Free")}</span>`}
                    ${v.watched ? `<span class="badge ok">${tSafe("course_badge_watched","Watched")}</span>` : ''}
                    ${v.locked ? `<span class="badge danger">${tSafe("course_badge_locked","Locked")}</span>` : ''}
                  </div>
                  ${v.locked ? `<a class="btn ghost" href="subscription.html">${tSafe("open","فتح")}</a>` : `<a class="btn ghost" href="video.php?video_id=${v.id}">${tSafe("course_watch_btn","مشاهدة")}</a>`}
                </li>
              `).join("")}
            </ul>

            <div style="margin-top:10px" class="muted">${tSafe("course_questions_label","الأسئلة (Quiz)")}</div>
            <div style="margin-top:8px">
              ${t.quiz ? `
                <div class="item">
                  <div style="flex:1">
                    <b>${escapeHtml(t.quiz.title)}</b>
                    <div class="muted">${tFmt("quiz_pass_score_label", { pct: t.quiz.pass_score })}</div>
                    ${t.quiz.last_score !== null ? `<div class="muted">${tFmt("course_last_score_label", { pct: t.quiz.last_score })} ${t.quiz.passed ? "✅" : "❌"}</div>` : ''}
                  </div>
                  <a class="btn primary" href="quiz.php?quiz_id=${t.quiz.id}">${tSafe("course_start_btn","ابدأ")}</a>
                </div>
              ` : `<div class="muted">${tSafe("course_no_quiz","لا يوجد أسئلة لهذا التدريب")}</div>`}
            </div>
          </div>
        `;
        ul.appendChild(wrap);
      });
    }

    load().catch(err => {
      console.error(err);
      alert(tSafe("course_login_error_alert","حدث خطأ. تأكد أنك مسجل دخول."));
      location.replace("login.html");
    });

    document.addEventListener("languageChanged", () => { if (LAST_COURSE_DATA) load(); });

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
