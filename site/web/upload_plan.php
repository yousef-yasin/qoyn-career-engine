<?php
require_once __DIR__ . "/includes/auth.php";
if (!isset($_SESSION["user_id"])) { header("Location: login.html"); exit; }
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title data-i18n="uplan_title_tag">إرفاق الخطة + التحليل</title>
  <script src="assets/js/i18n.js"></script>
  <link rel="stylesheet" href="assets/css/style.css" />
  <style>
    body{display:block}
    .container{width:min(1100px,94vw)}
    .grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
    @media (max-width: 980px){.grid{grid-template-columns:1fr}}
    .drop{border:1px dashed rgba(255,255,255,.22);border-radius:18px;padding:18px;background:rgba(0,0,0,.16);transition:.15s ease}
    .drop.drag{transform:scale(1.01);border-color:rgba(34,197,94,.7);background:rgba(34,197,94,.08)}
    .preview{width:100%;min-height:520px;border:1px solid rgba(255,255,255,.12);border-radius:16px;overflow:hidden;background:rgba(0,0,0,.2)}
    .preview iframe{width:100%;height:100%;border:0}
    .preview img{width:100%;height:100%;object-fit:contain;display:block}
    .toolbar{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
    .small{font-size:12px}
    .hr{height:1px;background:rgba(255,255,255,.12);margin:12px 0}

    .filesList{margin-top:10px;display:grid;gap:8px}
    .fileRow{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px;border:1px solid rgba(255,255,255,.10);border-radius:14px;background:rgba(0,0,0,.12)}
    .fileRow b{font-weight:600}
    .fileRow .muted{opacity:.85}
    .thumbs{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;padding:12px}
    .thumb{border:1px solid rgba(255,255,255,.12);border-radius:14px;overflow:hidden;background:rgba(0,0,0,.18);aspect-ratio:3/4;display:grid;place-items:center}
    .thumb img{width:100%;height:100%;object-fit:cover}
    .thumb .muted{padding:10px;text-align:center}
    .lang-switch{position:relative;width:76px;height:40px;border-radius:999px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);display:flex;align-items:center;justify-content:space-between;padding:4px;overflow:hidden;direction:ltr}
    .lang-switch-thumb{position:absolute;top:4px;left:4px;width:32px;height:32px;border-radius:50%;background:#3b82f6;transition:left .28s ease;z-index:1}
    .lang-switch.is-ar .lang-switch-thumb{left:40px}
    .lang-option{position:relative;z-index:2;width:32px;height:32px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-weight:800;font-size:12px;color:rgba(255,255,255,.6);transition:color .2s ease}
    .lang-option.active{color:#fff}
  </style>
</head>
<body>
  <div class="container">
    <div class="topbar">
      <div>
        <h1 style="margin:0 0 6px" data-i18n="uplan_heading">إرفاق الخطة (صور) + التحليل بالذكاء</h1>
        <div class="muted" id="who">...</div>
      </div>
      <div class="toolbar">
        <a class="btn ghost" href="index.php" data-i18n="uplan_back_home">⬅ رجوع للرئيسية</a>
        <a class="btn gray" href="logout.php" data-i18n="logout">Logout</a>
        <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
          <span class="lang-switch-thumb" id="langSwitchThumb"></span>
          <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
          <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
        </div>
      </div>
    </div>

    <div class="grid" style="margin-top:14px">
      <div class="card">
        <h2 style="margin:0 0 10px" data-i18n="uplan_step1_heading">1) ارفع الخطة (صور)</h2>
        <div class="muted" id="step1Hint">
          لأسرع تحليل: ارفع <b>3 صور</b> (كل صفحة صورة). <br/>
          *PDF تم تعطيله هنا عشان السرعة (بدون Python).
        </div>

        <div id="drop" class="drop" style="margin-top:12px">
          <form id="uploadForm" class="list" style="gap:10px">
            <input class="input" name="title" placeholder="عنوان (اختياري) مثل: خطة 2026" data-i18n-placeholder="uplan_title_placeholder" />

            <!-- ✅ صور فقط + اختيار متعدد -->
            <input id="file" name="file" type="file" accept="image/*" multiple style="display:none" />
            <button type="button" class="btn ghost" id="pickBtn" data-i18n="uplan_pick_images_btn">اختيار صور (حتى 3)</button>

            <div class="item" style="justify-content:flex-start;gap:12px">
              <span class="badge" id="fileBadge">ما في صور مختارة</span>
              <span class="muted small" id="fileInfo"></span>
            </div>

            <div id="filesList" class="filesList" style="display:none"></div>

            <button class="btn primary" type="submit" data-i18n="uplan_upload_images_btn">رفع الصور</button>
            <div class="muted" id="uploadMsg" style="min-height:22px"></div>
          </form>

          <div class="muted small" style="margin-top:10px" data-i18n="uplan_drag_hint">تقدر تسحب الصور وتفلّتها هون.</div>
        </div>

        <div class="hr"></div>

        <h2 style="margin:0 0 10px" id="analyze" data-i18n="uplan_step2_heading">2) تحليل الخطة</h2>
        <div class="toolbar">
          <label class="muted" data-i18n="uplan_hours_label">ساعات الفصل:</label>
          <select id="hours" class="btn ghost" style="padding:8px 10px">
            <option value="9">9</option>
            <option value="12">12</option>
            <option value="15" selected>15</option>
            <option value="18">18</option>
            <option value="21">21</option>
          </select>

          <!-- بدل صفحات PDF: عدد الصور -->
          <label class="muted" data-i18n="uplan_images_count_label">عدد الصور للتحليل:</label>
          <select id="imagesCount" class="btn ghost" style="padding:8px 10px">
            <option value="1">1</option>
            <option value="2">2</option>
            <option value="3" selected>3</option>
          </select>

          <button type="button" class="btn ghost" id="analyzeBtn" data-i18n="uplan_analyze_btn">تحليل بالذكاء الاصطناعي</button>
        </div>

        <div class="muted" id="analyzeMsg" style="margin-top:10px;min-height:22px">
          ارفع الصور أولاً، ثم اضغط تحليل.
        </div>
      </div>

      <div class="card">
        <h2 style="margin:0 0 10px" data-i18n="uplan_preview_heading">عرض آخر صور الخطة</h2>
        <div class="muted" id="planMeta">...</div>
        <div class="preview" style="margin-top:12px" id="preview">
          <div class="muted" style="padding:16px" data-i18n="uplan_no_images_uploaded">لا يوجد صور مرفوعة بعد.</div>
        </div>
        <div style="margin-top:10px" class="muted small" id="planLink"></div>
      </div>
    </div>

    <div class="card" style="margin-top:14px">
      <h2 style="margin:0 0 10px" data-i18n="uplan_result_heading">نتيجة التحليل (تظهر هنا)</h2>
      <div class="muted" id="analysisHint" data-i18n="uplan_result_hint">بعد الضغط على "تحليل بالذكاء الاصطناعي" ستظهر النتائج هنا.</div>
      <div id="analysisBox" style="display:none">
        <div class="item">
          <div>
            <div><b data-i18n="uplan_gpa_label">المعدل:</b> <span id="gpa">-</span></div>
            <div class="muted"><span data-i18n="uplan_remaining_hours_label">الساعات المتبقية:</span> <span id="remaining">-</span> | <span data-i18n="uplan_total_hours_label">مجموع الساعات:</span> <span id="total">-</span></div>
          </div>
          <span class="badge ok" id="updatedAt">-</span>
        </div>

        <h3 style="margin-top:14px" data-i18n="uplan_completed_heading">✅ المنجزة حسب الفصول</h3>
        <div id="completed"></div>

        <h3 style="margin-top:14px" data-i18n="uplan_registered_heading">📝 المسجّلة حسب الفصول</h3>
        <div id="registered"></div>

        <h3 style="margin-top:14px" data-i18n="uplan_suggested_heading">📌 اقتراح الفصول القادمة</h3>
        <div id="suggested"></div>
      </div>
    </div>
  </div>

  <script src="assets/js/app.js"></script>

  <script>
    const API = "/utbn-backend/api";

    function tSafe(key, fallback){ return (typeof t === "function") ? t(key) : (fallback ?? key); }
    function tFmt(key, vars, fallback){
      let s = tSafe(key, fallback);
      Object.keys(vars || {}).forEach(k => { s = s.replace(new RegExp("\\{" + k + "\\}", "g"), vars[k]); });
      return s;
    }

    document.addEventListener("DOMContentLoaded", () => {

      document.getElementById("step1Hint").innerHTML =
        tFmt("uplan_step1_hint1", { n: "<b>3</b>" }) + " <br/>\n          " + tSafe("uplan_step1_hint2");
      document.getElementById("analyzeMsg").textContent = tSafe("uplan_analyze_hint","ارفع الصور أولاً، ثم اضغط تحليل.");
      document.addEventListener("languageChanged", () => {
        document.getElementById("step1Hint").innerHTML =
          tFmt("uplan_step1_hint1", { n: "<b>3</b>" }) + " <br/>\n          " + tSafe("uplan_step1_hint2");
        if (!analyzing) document.getElementById("analyzeMsg").textContent = tSafe("uplan_analyze_hint","ارفع الصور أولاً، ثم اضغط تحليل.");
        renderSelectedFiles();
        loadLatestPlanImages();
      });

      const elFile  = document.getElementById("file");
      const elPick  = document.getElementById("pickBtn");
      const elBadge = document.getElementById("fileBadge");
      const elInfo  = document.getElementById("fileInfo");
      const elDrop  = document.getElementById("drop");
      const elFilesList = document.getElementById("filesList");

      function bytesToSize(bytes){
        if(!bytes && bytes !== 0) return "";
        const sizes = ["B","KB","MB","GB"];
        let i=0, v=bytes;
        while(v>=1024 && i<sizes.length-1){ v/=1024; i++; }
        return `${v.toFixed(i===0?0:1)} ${sizes[i]}`;
      }

      function getSelectedFiles(){
        const files = Array.from(elFile.files || []);
        // ✅ حد أقصى 3
        return files.slice(0, 3);
      }

      function renderSelectedFiles(){
        const files = getSelectedFiles();
        if(files.length === 0){
          elBadge.textContent = tSafe("uplan_no_images_selected","ما في صور مختارة");
          elInfo.textContent = "";
          elFilesList.style.display = "none";
          elFilesList.innerHTML = "";
          return;
        }
        elBadge.textContent = tFmt("uplan_images_selected_count", { count: files.length });
        const total = files.reduce((s,f)=>s + (f.size||0), 0);
        elInfo.textContent = tFmt("uplan_total_and_will_upload", { size: bytesToSize(total), count: files.length });

        elFilesList.style.display = "grid";
        elFilesList.innerHTML = files.map((f, idx)=> `
          <div class="fileRow">
            <div style="display:flex;flex-direction:column;gap:2px">
              <b>${idx+1}) ${f.name}</b>
              <div class="muted small">${bytesToSize(f.size)} • ${f.type || ""}</div>
            </div>
            <span class="badge">${tSafe("uplan_image_word","صورة")}</span>
          </div>
        `).join("");
      }

      elPick.addEventListener("click", ()=> elFile.click());
      elFile.addEventListener("change", renderSelectedFiles);

      ["dragenter","dragover"].forEach(evt=>{
        elDrop.addEventListener(evt, (e)=>{ e.preventDefault(); e.stopPropagation(); elDrop.classList.add("drag"); });
      });
      ["dragleave","drop"].forEach(evt=>{
        elDrop.addEventListener(evt, (e)=>{ e.preventDefault(); e.stopPropagation(); elDrop.classList.remove("drag"); });
      });
      elDrop.addEventListener("drop", (e)=>{
        const files = e.dataTransfer.files;
        if(files && files.length){
          elFile.files = files; // browser يسمح
          renderSelectedFiles();
        }
      });

      async function loadMe(){
        try{
          const me = await apiGet("me.php");
          document.getElementById("who").textContent = tFmt("uplan_welcome", { name: me.full_name, email: me.email });
        }catch(e){ location.replace("login.html"); }
      }

      async function loadLatestPlanImages(){
        const box  = document.getElementById("preview");
        const meta = document.getElementById("planMeta");
        const link = document.getElementById("planLink");

        const list = await fetch(`${API}/attachments/list.php?type=plan`, {credentials:"include"}).then(r=>r.json());
        if(!Array.isArray(list) || list.length === 0){
          meta.textContent = tSafe("uplan_no_plan_images","لا يوجد صور خطة مرفوعة.");
          box.innerHTML = `<div class="muted" style="padding:16px">${tSafe("uplan_no_images_uploaded","لا يوجد صور مرفوعة بعد.")}</div>`;
          link.textContent = "";
          return null;
        }

        // ✅ عرض آخر 3 صور
      const latest3 = list.slice(-3).reverse();

        meta.textContent = tFmt("uplan_latest_images_meta", { count: latest3.length, date: latest3[0].created_at });

        const thumbsHtml = latest3.map((it)=>{
          const url = `/utbn-backend/${it.file_path}`;
          return `
            <div class="thumb">
              <a href="${url}" target="_blank" style="width:100%;height:100%;display:block">
                <img src="${url}" alt="plan" />
              </a>
            </div>
          `;
        }).join("");

        box.innerHTML = `<div class="thumbs">${thumbsHtml}</div>`;

        link.innerHTML = latest3.map((it, idx)=>{
          const url = `/utbn-backend/${it.file_path}`;
          return `${tFmt("uplan_page_label", { n: idx+1 })} <a href="${url}" target="_blank">${tSafe("open","فتح")}</a>`;
        }).join(" • ");

        return latest3;
      }

      async function uploadPlan(e){
        e.preventDefault();
        const msg = document.getElementById("uploadMsg");
        msg.textContent = tSafe("upload_experience_uploading","جاري الرفع...");

        const files = getSelectedFiles();
        if(files.length === 0){ msg.textContent = tSafe("uplan_select_images_first","اختر صور أولاً"); return; }

        // ✅ نرفع واحدة واحدة بنفس endpoint الحالي (بدون تعديل backend)
        const title = (e.target.querySelector('input[name="title"]')?.value || "").trim();

        for(let i=0; i<files.length; i++){
          const f = files[i];

          // تحقق سريع نوع الملف
          if(!(f.type || "").startsWith("image/")){
            msg.textContent = tFmt("uplan_file_not_image", { n: i+1 });
            return;
          }

          msg.textContent = tFmt("uplan_uploading_image_progress", { current: i+1, total: files.length });

          const fd = new FormData();
          fd.append("type", "plan");
          // لو حاب تخلي عنوان لكل صفحة:
          fd.append("title", title ? tFmt("uplan_title_with_page", { title, n: i+1 }, "{title} (page {n})") : tFmt("uplan_default_title_with_page", { n: i+1 }));
          fd.append("file", f);

          // Security hardening (QOYN Security Audit - Finding M2): send
          // the session's CSRF token, same existing pattern used
          // elsewhere (e.g. assets/js/settings.js's csrfHeaders()).
          const res = await fetch(`${API}/attachments/upload.php`, {
            method:"POST",
            credentials:"include",
            headers: { "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
            body: fd
          });

          const j = await res.json().catch(()=>({}));
          if(!(res.ok && j.ok)){
            msg.textContent = tSafe("uplan_upload_image_failed","فشل رفع صورة ❌ ") + (j.msg || j.error || "");
            return;
          }
        }

        msg.textContent = tSafe("uplan_images_uploaded_ok","تم رفع الصور ✅ الآن اضغط تحليل.");
        document.getElementById("analysisHint").style.display = "block";
        document.getElementById("analysisBox").style.display = "none";

        // تحديث العرض
        await loadLatestPlanImages();

        // reset
        e.target.reset();
        renderSelectedFiles();
      }

 let analyzing = false;

function sleep(ms){ return new Promise(r => setTimeout(r, ms)); }

async function analyzePlan(){
  if (analyzing) return;
  analyzing = true;

  const msg = document.getElementById("analyzeMsg");
  const btn = document.getElementById("analyzeBtn");

  try{
    if (btn) btn.disabled = true;

    const hours = parseInt(document.getElementById("hours").value || "15", 10);
    const imagesCount = parseInt(document.getElementById("imagesCount").value || "3", 10);

    let attempts = 0;

    while (attempts < 6) { // أقصى 6 محاولات
      attempts++;

      msg.textContent = tFmt("uplan_analyzing_attempt", { n: attempts });

      const res = await fetch(`${API}/ai/plan_analyze_gemini.php`, {
        method: "POST",
        credentials:"include",
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-Token": localStorage.getItem("csrf_token") || ""
        },
        body: JSON.stringify({ hours, images: imagesCount })
      });

      const j = await res.json().catch(()=>({}));

      // ✅ إذا Gemini قال Rate limit: انتظر وعدّل رسالة للمستخدم
      if (j && j.error === "GEMINI_RATE_LIMIT") {
        const s = Number(j.retry_after || 60);

        for (let t = s; t >= 1; t--) {
          msg.textContent = tFmt("uplan_gemini_rate_limit_wait", { n: t });
          await sleep(1000);
        }
        continue; // جرّب مرة ثانية
      }

      // ❌ أي فشل ثاني
      if (!(res.ok && j && j.ok)) {
        msg.textContent = (j.message || j.msg || j.error || tSafe("uplan_analysis_failed","فشل التحليل"));
        return;
      }

      // ✅ نجاح
      msg.innerHTML = `${tSafe("uplan_analysis_saved","تم التحليل ✅ وتم حفظه في قاعدة البيانات.")}<br><br><a class="btn primary" href="courses.php">${tSafe("uplan_open_courses_link","افتح صفحة الدورات (مواد إجباري + YouTube)")}</a>`;
      alert(tSafe("uplan_analysis_success_alert","تم التحليل بنجاح ✅"));
      return;
    }

    msg.textContent = tSafe("uplan_gemini_quota_blocked","⛔ ما زال Gemini يرفض الطلب (quota). جرّب لاحقاً أو فعّل Billing.");
  } finally {
    analyzing = false;
    if (btn) btn.disabled = false;
  }
}


      document.getElementById("uploadForm").addEventListener("submit", uploadPlan);
      document.getElementById("analyzeBtn").addEventListener("click", analyzePlan);

      loadMe();
      loadLatestPlanImages();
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
