<?php
require_once __DIR__ . "/includes/auth.php";
if (!isset($_SESSION["user_id"])) { header("Location: login.html"); exit; }
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title data-i18n="plan_title_tag">الخطة الدراسية</title>
  <script src="assets/js/i18n.js"></script>
  <link rel="stylesheet" href="assets/css/style.css"/>
  <style>
    body{display:block}
    .navrow{display:flex;gap:10px;flex-wrap:wrap;margin-top:10px;align-items:center}
    .navrow .btn{white-space:nowrap}
    .attachments{display:flex;gap:10px;flex-wrap:wrap;margin-top:12px}
    .att{flex:1;min-width:220px}
    .att .thumb{margin-top:10px;border-radius:12px;overflow:hidden;border:1px solid rgba(255,255,255,.12);background:#0b1220}
    .att img{width:100%;height:180px;object-fit:cover;display:block}
    .att .thumb iframe{width:100%;height:180px;border:0}

    .attcard{position:relative}
    .attactions{display:flex;gap:8px;justify-content:flex-start;align-items:center;margin-top:10px}
    .delbtn{cursor:pointer}
    .lang-switch{position:relative;width:76px;height:40px;border-radius:999px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);display:flex;align-items:center;justify-content:space-between;padding:4px;overflow:hidden;direction:ltr}
    .lang-switch-thumb{position:absolute;top:4px;left:4px;width:32px;height:32px;border-radius:50%;background:#3b82f6;transition:left .28s ease;z-index:1}
    .lang-switch.is-ar .lang-switch-thumb{left:40px}
    .lang-option{position:relative;z-index:2;width:32px;height:32px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-weight:800;font-size:12px;color:rgba(255,255,255,.6);transition:color .2s ease}
    .lang-option.active{color:#fff}
  </style>
</head>
<body style="display:block">
  <div class="container">
    <div class="topbar">
      <div>
        <h1 data-i18n="plan_title_tag">الخطة الدراسية</h1>
        <div class="muted" id="majorName">...</div>
      </div>
      <div class="navrow">
        <a class="btn ghost" href="index.php" data-i18n="home">الرئيسية</a>
        <button class="btn primary" type="button" id="toggleUpload" data-i18n="plan_toggle_upload_btn">إرفاق خطة (PDF/صورة)</button>
        <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
          <span class="lang-switch-thumb" id="langSwitchThumb"></span>
          <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
          <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
        </div>
      </div>
    </div>

    <div class="row" style="margin-top:14px">
      <div class="col">
        <div class="card">
          <h2 data-i18n="plan_attachments_title">مرفقات الخطة</h2>
          <div class="muted" data-i18n="experiences_click_hint">اضغط على أي مرفق لعرضه بحجم كامل.</div>

          <!-- Inline upload (بدون صفحة جديدة) -->
          <div class="card" id="uploadBox" style="margin-top:12px;display:none">
            <form id="uploadForm" class="row" style="display:flex;gap:10px;flex-wrap:wrap">
              <input name="title" placeholder="عنوان (اختياري) مثل: خطة IT 2026" style="flex:1;min-width:240px" class="input" data-i18n-placeholder="plan_title_placeholder" />
              <input type="file" name="file" accept=".pdf,image/*" required class="input" />
              <button class="btn primary" type="submit" data-i18n="upload_experience_upload_btn">رفع</button>
            </form>
            <div class="muted" id="uploadMsg" style="margin-top:8px;min-height:18px"></div>
          </div>

          <div class="attachments" id="planAttachments"></div>
          <div class="muted" id="noPlanAtt" style="margin-top:10px;display:none" data-i18n="experiences_no_attachments">لا يوجد مرفقات بعد.</div>
        </div>

        <div class="card" style="margin-top:14px">
          <h2 data-i18n="plan_tree_title">شجرة الخطة الدراسية</h2>
          <ul class="list" id="coursesList" style="margin-top:12px"></ul>
          <div class="muted" id="emptyTree" style="margin-top:10px;display:none" data-i18n="plan_empty_tree">الخطة فاضية حاليًا — طبيعي إذا لسه ما أضفت مساقات في قاعدة البيانات.</div>
        </div>
      </div>
    </div>
  </div>

  <script src="assets/js/app.js"></script>
  <script>
    const API_ATTACH = "/utbn-backend/api/attachments";

    function esc(s){ return String(s||"").replace(/[&<>"']/g, c=>({ "&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","'":"&#39;" }[c])); }
    function tSafe(key, fallback){ return (typeof t === "function") ? t(key) : (fallback ?? key); }
    function tFmt(key, vars, fallback){
      let s = tSafe(key, fallback);
      Object.keys(vars || {}).forEach(k => { s = s.replace(new RegExp("\\{" + k + "\\}", "g"), vars[k]); });
      return s;
    }

    // حذف مرفق
    async function delAtt(id, type){
      if(!confirm(tSafe("experiences_confirm_delete","متأكد بدك تمسح هالملف؟"))) return;
      const fd = new FormData();
      fd.append("id", id);
      fd.append("type", type);
      const r = await fetch(`${API_ATTACH}/delete.php`, {method:"POST", body:fd, credentials:"include"});
      if(!r.ok){ alert(tSafe("experiences_delete_error","صار خطأ بالحذف")); return; }
      await loadAttachments();
    }

    let LAST_PLAN_TREE = null;
    async function loadTree(){
      const tree = await apiGet("plan_tree.php");
      LAST_PLAN_TREE = tree;
      document.getElementById("majorName").textContent = tSafe("plan_major_prefix") + tree.major.name;

      const ul = document.getElementById("coursesList");
      ul.innerHTML = "";
      if(!tree.courses || tree.courses.length === 0){
        document.getElementById("emptyTree").style.display = "block";
        return;
      }
      document.getElementById("emptyTree").style.display = "none";
      tree.courses.forEach(c => {
        const li = document.createElement("li");
        li.className = "item";
        li.innerHTML = `
          <div style="flex:1">
            <div><b>${esc(c.code)}</b> - ${esc(c.name)}</div>
            <div class="muted">${tFmt("plan_trainings_label", { done: c.trainings_done, total: c.trainings_total })}</div>
          </div>
          <div style="display:flex;align-items:center;gap:10px">
            <div class="progress"><div style="width:${c.progress}%"></div></div>
            <a class="btn ghost" href="course.html?course_id=${c.id}">${tSafe("open","فتح")}</a>
          </div>
        `;
        ul.appendChild(li);
      });
    }

    async function loadAttachments(){
      const res = await fetch(`${API_ATTACH}/list.php?type=plan`, {credentials:"include"});
      if(!res.ok){ location.replace("login.html"); return; }
      const arr = await res.json();
      const box = document.getElementById("planAttachments");
      box.innerHTML = "";
      if(!arr || arr.length === 0){
        document.getElementById("noPlanAtt").style.display = "block";
        return;
      }
      document.getElementById("noPlanAtt").style.display = "none";

      // show last 6
      arr.slice(0,6).forEach(it=>{
        const url = `/utbn-backend/${it.file_path}`;
        const isImg = (it.mime_type||"").startsWith("image/");
        box.innerHTML += `
          <div class="card att attcard">
            <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start;flex-wrap:wrap">
              <div>
                <a href="view_attachment.php?type=plan&id=${it.id}" style="text-decoration:none;color:inherit">
                  <b>${esc(it.title || it.original_name)}</b>
                </a>
                <div class="muted" style="margin-top:4px">${it.created_at || ""}</div>
              </div>
              <div class="attactions">
                <a class="btn ghost" href="view_attachment.php?type=plan&id=${it.id}">${tSafe("experiences_view_full","عرض كامل")}</a>
                <button class="btn danger delbtn" type="button" onclick="delAtt(${it.id}, 'plan')">${tSafe("delete","حذف")}</button>
              </div>
            </div>

            <a href="view_attachment.php?type=plan&id=${it.id}" style="text-decoration:none">
              <div class="thumb">
                ${isImg ? `<img src="${url}" alt="${esc(it.title||it.original_name)}">`
                        : `<iframe src="${url}"></iframe>`}
              </div>
            </a>
          </div>
        `;
      });
    }

    // رفع مرفق داخل نفس الصفحة
    async function bindUpload(){
      const btn = document.getElementById("toggleUpload");
      const box = document.getElementById("uploadBox");
      btn.addEventListener("click", ()=>{
        box.style.display = (box.style.display === "none" ? "block" : "none");
      });

      const form = document.getElementById("uploadForm");
      const msg = document.getElementById("uploadMsg");
      form.addEventListener("submit", async (e)=>{
        e.preventDefault();
        msg.textContent = tSafe("upload_experience_uploading","جاري الرفع...");
        const fd = new FormData(form);
        fd.append("type","plan");
        const res = await fetch(`${API_ATTACH}/upload.php`, {method:"POST", credentials:"include", body:fd});
        const j = await res.json().catch(()=>({}));
        if(res.ok){
          msg.textContent = tSafe("plan_uploaded_ok","تم رفع الخطة ✅");
          form.reset();
          await loadAttachments();
        }else{
          msg.textContent = tSafe("upload_experience_upload_failed","فشل الرفع ❌ ") + (j.error || "");
        }
      });
    }

    async function boot(){
      try{
        bindUpload();
        await loadAttachments();
        await loadTree();
      }catch(e){
        console.error(e);
      }
    }
    boot();
    document.addEventListener("languageChanged", () => { loadAttachments(); if (LAST_PLAN_TREE) loadTree(); });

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
