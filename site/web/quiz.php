<?php
require_once __DIR__ . "/includes/auth.php";
require_login_page();
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title data-i18n="quiz_title_tag">Quiz</title>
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
  <div class="container" style="max-width:860px">
    <div class="topbar">
      <div>
        <h1 id="title">Quiz</h1>
        <div class="muted" id="subtitle"></div>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
          <span class="lang-switch-thumb" id="langSwitchThumb"></span>
          <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
          <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
        </div>
        <a class="btn ghost" href="index.php" data-i18n="home">الرئيسية</a>
      </div>
    </div>

    <div class="card" style="margin-top:14px">
      <form id="quizForm" class="list"></form>
      <div style="margin-top:12px;display:flex;gap:10px;flex-wrap:wrap">
        <button class="btn primary" id="submitBtn" data-i18n="quiz_submit_btn">تسليم</button>
        <div class="muted" id="msg" style="min-height:20px"></div>
      </div>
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
    let quizId = 0;
    let LAST_QUIZ_DATA = null;

    async function load() {
      quizId = Number(qs("quiz_id")||0);
      if (!quizId) return location.replace("index.php");

      const data = await apiGet(`quiz_get.php?quiz_id=${quizId}`);
      LAST_QUIZ_DATA = data;
      document.getElementById("title").textContent = data.quiz.title;
      document.getElementById("subtitle").textContent = tFmt("quiz_pass_score_label", { pct: data.quiz.pass_score });

      const form = document.getElementById("quizForm");
      form.innerHTML = "";

      data.questions.forEach((q, idx) => {
        const block = document.createElement("div");
        block.className = "item";
        block.style.flexDirection = "column";
        block.style.alignItems = "stretch";
        block.innerHTML = `
          <div><b>${idx+1}) ${escapeHtml(q.text)}</b></div>
          <div style="margin-top:10px;display:grid;gap:8px">
            ${q.options.map(o => `
              <label class="item" style="cursor:pointer">
                <input type="radio" name="q_${q.id}" value="${o.id}" />
                <span>${escapeHtml(o.text)}</span>
              </label>
            `).join("")}
          </div>
        `;
        form.appendChild(block);
      });
    }

    document.getElementById("submitBtn").addEventListener("click", async (e) => {
      e.preventDefault();
      const msg = document.getElementById("msg");
      msg.textContent = tSafe("quiz_correcting","جارٍ التصحيح...");

      const answers = {};
      document.querySelectorAll("#quizForm input[type=radio]:checked").forEach(r => {
        const qid = r.name.replace("q_","");
        answers[qid] = Number(r.value);
      });

      try {
        const r = await apiPost("quiz_submit.php", { quiz_id: quizId, answers });
        msg.textContent = tFmt("quiz_score_result", { score: r.score, status: (r.passed ? tSafe("quiz_passed","ناجح ✅") : tSafe("quiz_failed","راسب ❌")) }) + (r.awarded_coins ? " | +"+r.awarded_coins+" coins" : "");
        msg.style.color = r.passed ? "#86efac" : "#fca5a5";
      } catch (e) {
        msg.textContent = tSafe("quiz_submit_failed","فشل الإرسال ❌");
        msg.style.color = "#fca5a5";
      }
    });

    load().catch(() => location.replace("login.html"));

    document.addEventListener("languageChanged", () => {
      if (LAST_QUIZ_DATA) document.getElementById("subtitle").textContent = tFmt("quiz_pass_score_label", { pct: LAST_QUIZ_DATA.quiz.pass_score });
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
