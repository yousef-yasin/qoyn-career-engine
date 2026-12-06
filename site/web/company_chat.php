<?php
require_once __DIR__ . "/../utbn-backend/api/session_bootstrap.php";
if (!isset($_SESSION["user_id"])) {
  header("Location: login.html");
  exit;
}

$role = strtolower(trim((string)($_SESSION["role"] ?? "")));
if ($role !== "partner" && $role !== "company") {
  header("Location: index.php");
  exit;
}
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title data-i18n="company_chat_title">Our Chat - Company</title>
  <link rel="stylesheet" href="assets/css/style.css"/>

  <script src="assets/js/i18n.js"></script>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

  <style>
    :root{
      --navy:#0A2E5D;
      --gold:#D4AF37;
      --bg:#F6F7F9;
      --card:#ffffff;
      --text:#111827;
      --muted:#6b7280;
      --line:#e5e7eb;
      --danger:#d93025;
      --soft:#eef3f9;
      --shadow:0 10px 30px rgba(0,0,0,.08);
      --radius:999px;
      --container:1400px;
      --sidebar-width:320px;
    }

    *{box-sizing:border-box}

    html,body{
      height:100%;
      overflow:hidden;
    }

    body{
      margin:0;
      font-family:"Poppins", Arial, Helvetica, sans-serif;
      background:var(--bg);
      color:var(--text);
    }

    h1,h2,h3,h4,b,strong,.btn,.qoyn-logo,.chat-name,.side-title,.student-name{
      font-family:"Montserrat", sans-serif;
    }

    /* ===== Header -- exact copy of company.php/company_reviews.php's
       nav-wrap/nav, colors hard-coded to company.php's own --navy/--blue
       (#082A5E/#2F6BFF) since this page's --navy (#0A2E5D) is a different
       color used elsewhere on the page and must not change. ===== */
    .nav-wrap{position:fixed;top:0;left:0;right:0;z-index:1000;padding:18px 18px 0;background:transparent;transition:.25s ease}
    .nav-wrap.scrolled{padding-top:10px}
    .nav{width:min(var(--container),calc(100% - 16px));margin:0 auto;height:68px;padding:0 32px;display:flex;align-items:center;gap:22px;direction:ltr;background:rgba(255,255,255,.9);border:1px solid rgba(8,42,94,.06);border-radius:0 0 18px 18px;box-shadow:0 14px 40px rgba(8,42,94,.05);backdrop-filter:blur(12px)}
    .logo{font-family:"Montserrat",sans-serif;font-weight:800;font-size:32px;letter-spacing:.8px;color:#082A5E;text-decoration:none;line-height:1}
    .nav-spacer{flex:1}
    .nav-links{display:flex;align-items:center;gap:36px;margin:0;padding:0;list-style:none;direction:ltr}
    .nav-links a{position:relative;display:inline-flex;align-items:center;min-height:38px;color:#111827;text-decoration:none;font-size:13px;font-weight:600;padding:7px 0;transition:.2s ease;white-space:nowrap}
    .nav-links a::after{content:"";position:absolute;left:50%;bottom:0;width:0;height:2px;background:#2F6BFF;transform:translateX(-50%);transition:.2s ease;border-radius:999px}
    .nav-links a:hover{color:#2F6BFF;transform:translateY(-1px)}
    .nav-links a:hover::after,.nav-links a.active::after{width:100%}
    .nav-links a.active{color:#2F6BFF;font-weight:700;background:transparent!important}
    .nav-monkey{width:43px;height:54px;object-fit:contain;display:block;flex:0 0 auto}
    .progress{display:none}
    .progress>div{display:none}
    .lang-dropdown{position:relative;display:inline-flex;align-items:center;justify-content:center}
    .lang-switch{position:relative;width:86px;height:46px;border-radius:999px;background:linear-gradient(180deg,#f4f6fa 0%,#e9edf3 100%);border:1px solid rgba(8,42,94,.10);box-shadow:inset 0 2px 4px rgba(255,255,255,.75),0 8px 18px rgba(15,23,42,.06);display:flex;align-items:center;justify-content:space-between;padding:5px;overflow:hidden;direction:ltr}
    .lang-switch-thumb{position:absolute;top:5px;left:5px;width:36px;height:36px;border-radius:50%;background:#082A5E;box-shadow:0 8px 18px rgba(8,42,94,.28),inset 0 1px 0 rgba(255,255,255,.20);transition:left .28s ease;z-index:1}
    .lang-switch.is-ar .lang-switch-thumb{left:45px}
    .lang-option{position:relative;z-index:2;width:36px;height:36px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-family:"Montserrat",sans-serif;font-size:14px;font-weight:800;letter-spacing:.2px;color:rgba(8,42,94,.42);transition:color .22s ease,transform .18s ease}
    .lang-option:hover{transform:scale(1.04)}
    .lang-option.active{color:#fff}
    @media (max-width:640px){.lang-switch{width:82px;height:44px}.lang-switch-thumb{width:34px;height:34px}.lang-switch.is-ar .lang-switch-thumb{left:43px}.lang-option{width:34px;height:34px;font-size:13px}}
    /* company.php's "FINAL FIX" layer -- pins the header full-width/fixed
       at 86px tall, overriding the base .nav-wrap/.nav sizing above. */
    .nav-wrap,.nav-wrap.scrolled{position:fixed !important;top:0 !important;left:0 !important;right:0 !important;width:100% !important;padding:0 !important;margin:0 !important;background:rgba(255,255,255,.94) !important;backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);box-shadow:0 10px 34px rgba(8,42,94,.06);z-index:9999 !important}
    .nav{width:100% !important;max-width:none !important;height:86px !important;margin:0 !important;padding:0 clamp(28px,4vw,58px) !important;border-radius:0 !important;border:0 !important;border-bottom:1px solid rgba(8,42,94,.08) !important;background:transparent !important;box-shadow:none !important}
    .logo{font-size:34px !important}
    .nav-links a.active{color:#2F6BFF !important}
    @media (max-width:1100px){.nav-links{gap:16px}.nav{height:auto !important;min-height:78px !important;gap:14px !important}}
    @media (max-width:760px){.nav{padding:0 18px;overflow-x:auto}.nav-links{gap:14px}.nav-monkey{display:none}.nav{padding:0 18px !important;border-radius:0 !important}}

    .page{
      width:min(100vw, var(--container));
      height:calc(100vh - 86px);
      /* was position:sticky, which occupied its own 86px of layout space;
         now the header is fixed (matches company.php exactly), so this
         margin-top replaces that space instead of the header hiding content. */
      margin:86px auto 0;
      padding:18px 0 20px;
      direction:ltr;
      overflow:hidden;
    }

    .layout{
      height:100%;
      display:grid;
      grid-template-columns:minmax(0, 1fr) var(--sidebar-width);
      grid-template-areas:"chat side";
      gap:0;
      align-items:stretch;
      direction:ltr;
    }

    .left-panel{
      grid-area:side;
      height:100%;
      padding:4px 0 4px 18px;
      border-left:1px solid var(--line);
      display:flex;
      flex-direction:column;
      min-width:0;
      overflow:hidden;
      justify-self:end;
      width:100%;
    }

    .side-title{
      padding:2px 0 14px;
      font-size:16px;
      font-weight:800;
      color:var(--navy);
      text-align:right;
    }

    .list-wrap{
      flex:1;
      min-height:0;
      overflow:auto;
      padding-right:0;
      padding-left:10px;
    }

    .student-item,
    .thread-item{
      padding:12px 0 14px;
      border-bottom:1px solid var(--line);
      background:transparent;
    }

    .student-item:last-child,
    .thread-item:last-child{
      border-bottom:none;
    }

    .student-name,
    .thread-name{
      font-size:14px;
      font-weight:800;
      margin-bottom:4px;
      color:#111;
      line-height:1.35;
    }

    .student-meta,
    .thread-meta{
      font-size:12px;
      color:var(--muted);
      line-height:1.45;
      margin-bottom:2px;
      word-break:break-word;
    }

    .student-actions{
      margin-top:10px;
      display:flex;
      gap:8px;
      flex-wrap:wrap;
    }

    .btn{
      border:none;
      border-radius:12px;
      padding:9px 14px;
      font-weight:800;
      cursor:pointer;
      transition:.2s ease;
    }

    .btn-primary{
      background:var(--navy);
      color:#fff;
      box-shadow:0 8px 20px rgba(10,46,93,.12);
    }

    .btn-primary:hover{
      opacity:.95;
      transform:translateY(-1px);
    }

    .btn-soft{
      background:var(--soft);
      color:var(--navy);
    }

    .thread-item{
      cursor:pointer;
      transition:.15s ease;
    }

    .thread-item:hover{
      background:#fafbfd;
    }

    .thread-item.active{
      background:#eef4ff;
      border-right:4px solid var(--navy);
      padding-right:10px;
    }

    .thread-row{
      display:flex;
      align-items:center;
      justify-content:space-between;
      gap:10px;
    }

    .badge{
      min-width:22px;
      height:22px;
      padding:0 7px;
      display:inline-flex;
      align-items:center;
      justify-content:center;
      border-radius:999px;
      background:var(--danger);
      color:#fff;
      font-size:12px;
      font-weight:800;
      font-family:"Montserrat", sans-serif;
    }

    .chat-card{
      grid-area:chat;
      height:100%;
      display:flex;
      flex-direction:column;
      background:transparent;
      border:none;
      box-shadow:none;
      overflow:hidden;
      padding:8px 28px 8px 0;
      width:100%;
      min-width:0;
    }

    .chat-header{
      flex:0 0 auto;
      padding:8px 0 18px;
      text-align:center;
      width:100%;
    }

    .chat-name{
      font-size:40px;
      line-height:1.15;
      font-weight:800;
      color:var(--navy);
      letter-spacing:-.02em;
      margin:0;
    }

    .chat-sub{
      margin-top:10px;
      color:var(--muted);
      font-size:15px;
      line-height:1.7;
      text-align:center;
    }

    .messages{
      flex:1;
      min-height:0;
      overflow:auto;
      padding:8px 6px 18px;
      background:transparent;
      width:100%;
    }

    .empty-chat{
      height:100%;
      display:flex;
      align-items:center;
      justify-content:center;
      text-align:center;
      color:var(--muted);
      font-size:16px;
      padding:24px;
    }

    .msg{
      width:fit-content;
  max-width:80%;     /* يزيد العرض الأقصى */
  padding:8px 14px;   /* يقلل الارتفاع العامودي */
  line-height:1.4; 

      margin-bottom:12px;

      border-radius:16px;

      word-wrap:break-word;
      white-space:pre-wrap;
      box-shadow:0 4px 10px rgba(0,0,0,.04);
      font-family:"Poppins", sans-serif;
    }

    .msg.mine{
      margin-right:auto;
      background:var(--navy);
      color:#fff;
      border-bottom-right-radius:6px;
    }

    .msg.other{
      margin-left:auto;
      background:#fff;
      color:#111;
      border:1px solid var(--line);
      border-bottom-left-radius:6px;
    }

    .msg-time{
      margin-top:6px;
      font-size:11px;
      opacity:.75;
    }

    .composer{
      flex:0 0 auto;
      width:100%;
margin-left:auto;
      max-width:1000px; 
      background:#fff;
      border:1.5px solid #cfd8e3;
      border-radius:14px;
      box-shadow:0 2px 8px rgba(10,46,93,.04);
      overflow:hidden;
      align-self:stretch;
    }

    .composer textarea{
      width:100%;
      min-height:54px;
      height:54px;
      max-height:160px;
      resize:none;
      border:none;
      border-bottom:1px solid #e7edf3;
      padding:16px 54px 12px 16px;
      font-size:14px;
      outline:none;
      font-family:"Poppins", sans-serif;
      background:#fff;
      color:#111;
      line-height:1.45;
    }

    .composer textarea::placeholder{
      color:#8b96a7;
    }

    .composer-actions{
      min-height:48px;
      padding:10px 14px;
      display:flex;
      align-items:center;
      justify-content:space-between;
      gap:12px;
      direction:ltr;
      background:#fff;
    }

    .hint{
      color:var(--muted);
      font-size:12px;
      white-space:nowrap;
      overflow:hidden;
      text-overflow:ellipsis;
    }

    .send-icon-btn{
      width:30px;
      height:30px;
      border:none;
      background:transparent;
      display:inline-flex;
      align-items:center;
      justify-content:center;
      border-radius:50%;
      cursor:pointer;
      transition:transform .18s ease, background .18s ease;
      flex:0 0 auto;
    }

    .send-icon-btn:hover{
      transform:translateY(-1px);
      background:#f2f6fb;
    }

    .send-icon-btn svg{
      width:18px;
      height:18px;
      display:block;
      stroke:var(--navy);
      stroke-width:2;
      fill:none;
      stroke-linecap:round;
      stroke-linejoin:round;
    }

    .muted-box{
      padding:14px 0;
      color:var(--muted);
      font-size:14px;
      background:transparent;
    }

    .hidden-threads{
      display:none !important;
    }

    @media (max-width: 1100px){
      html,body{
        overflow:auto;
      }

      .page{
        height:auto;
        min-height:calc(100vh - 86px);
        overflow:visible;
        padding-inline:14px;
      }

      .layout{
        grid-template-columns:1fr;
        grid-template-areas:
          "chat"
          "side";
        gap:24px;
      }

      .left-panel{
        border-left:none;
        border-top:1px solid var(--line);
        padding:22px 0 0;
        height:auto;
      }

      .chat-card{
        height:auto;
        padding:8px 0;
      }

      .messages{
        min-height:380px;
        max-height:380px;
      }
    }

    @media (max-width: 980px){
      .page{
        min-height:calc(100vh - 78px);
      }

      .chat-name{
        font-size:32px;
      }
    }

    @media (max-width: 640px){
      .page{
        padding:16px 14px 18px;
      }

      .chat-card{
        padding:0;
      }

      .chat-name{
        font-size:28px;
      }

      .composer-actions{
        padding:10px 12px;
      }

      .hint{
        max-width:70%;
      }
    }
  </style>
</head>
<body>

  <header class="nav-wrap" id="navWrap">
    <div class="progress"><div id="progressBar"></div></div>

    <nav class="nav">
      <a class="logo" href="company.php">QOYN</a>
      <div class="nav-spacer"></div>

      <div class="lang-dropdown" id="langDropdown">
        <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
          <span class="lang-switch-thumb" id="langSwitchThumb"></span>
          <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
          <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
        </div>
      </div>

      <ul class="nav-links" id="navLinks" aria-label="Main navigation">
        <li><a href="company.php" data-i18n="back">Back</a></li>
      </ul>

      <img src="uploads/MONKEY.png" class="nav-monkey" alt="MONKEY Logo">
    </nav>
  </header>

  <script>
    // ===== Navbar scroll behavior + progress -- exact copy of company.php's =====
    (function () {
      const navWrap = document.getElementById("navWrap");
      const progressBar = document.getElementById("progressBar");
      if (!navWrap || !progressBar) return;

      function updateScrollUI(){
        const y = window.scrollY || document.documentElement.scrollTop;
        navWrap.classList.toggle("scrolled", y > 10);

        const doc = document.documentElement;
        const scrollTop = doc.scrollTop;
        const scrollHeight = doc.scrollHeight - doc.clientHeight;
        const p = scrollHeight > 0 ? (scrollTop / scrollHeight) * 100 : 0;
        progressBar.style.width = p.toFixed(2) + "%";
      }

      window.addEventListener("scroll", updateScrollUI, { passive:true });
      updateScrollUI();
    })();
  </script>

  <div class="page">
    
    <div class="layout">
      <div class="left-panel">
        <div class="side-title" data-i18n="company_chat_students_title"> Students who submitted projects
  </div>
        <div class="list-wrap" id="studentsBox">
          <div class="muted-box" data-i18n="loading">Loading...</div>
        </div>

        <div id="threadsBox" class="hidden-threads"></div>
      </div>

      <div class="chat-card">
        <div class="chat-header">
          <div class="chat-name" id="chatTitle" data-i18n="company_chat_choose_conversation">Choose a conversation</div>
          <div class="chat-sub" id="chatSub" data-i18n="company_chat_default_sub">Start a chat with the student or open an existing conversation.</div>
        </div>

        <div class="messages" id="messagesBox">
          <div class="empty-chat" data-i18n="company_chat_no_messages_display">لا توجد رسائل لعرضها حالياً</div>
        </div>

        <div class="composer">
          <textarea id="messageInput" data-i18n-placeholder="write_message" placeholder="اكتب رسالتك هنا..."></textarea>
          <div class="composer-actions">
            <div class="hint" data-i18n="company_chat_send_hint">اضغط على أيقونة الإرسال لإرسال الرسالة</div>
            <button class="send-icon-btn" id="sendBtn" type="button" aria-label="Send">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M5 12h11"></path>
                <path d="M13 6l6 6-6 6"></path>
              </svg>
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>

<script>
const API = "../utbn-backend/api/chat";

let currentThreadId = 0;
let currentThreadName = "";
let refreshTimer = null;

function esc(str){
  return String(str ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#039;");
}

// Waits for the shared i18n dictionary (assets/js/i18n.js) to finish its
// first load -- same guard courses.php / company.php use, since this
// inline script (at the end of <body>) otherwise runs before i18n.js's
// DOMContentLoaded handler resolves and t() would show raw keys briefly.
function waitForI18nReady(){
  return new Promise((resolve) => {
    if (typeof MESSAGES !== "undefined" && Object.keys(MESSAGES).length) { resolve(); return; }
    let tries = 0;
    const iv = setInterval(() => {
      tries++;
      if ((typeof MESSAGES !== "undefined" && Object.keys(MESSAGES).length) || tries > 150) {
        clearInterval(iv);
        resolve();
      }
    }, 20);
  });
}

function tSafe(key){
  return (typeof t === "function") ? t(key) : key;
}

async function getJSON(url){
  const res = await fetch(url, {
    credentials: "include"
  });
  return await res.json();
}

async function postJSON(url, data){
  const fd = new FormData();
  Object.keys(data).forEach(key => fd.append(key, data[key]));
  const csrfToken = localStorage.getItem("csrf_token") || "";
  const res = await fetch(url, {
    method: "POST",
    body: fd,
    credentials: "include",
    headers: csrfToken ? { "X-CSRF-Token": csrfToken } : {}
  });
  return await res.json();
}

async function loadStudents(){
  const box = document.getElementById("studentsBox");
  box.innerHTML = `<div class="muted-box">${esc(tSafe("loading"))}</div>`;

  try{
    const res = await getJSON(`${API}/company_students.php`);

    if(!res.ok){
      box.innerHTML = `<div class="muted-box">${esc(tSafe("company_chat_error_load_students"))}</div>`;
      return;
    }

    const items = Array.isArray(res.students) ? res.students : [];

    if(items.length === 0){
      box.innerHTML = `<div class="muted-box">${esc(tSafe("company_chat_no_students"))}</div>`;
      return;
    }

    // Security hardening (QOYN Security Audit - Finding H1): student_name
    // used to be interpolated into onclick="..." as a JS string literal.
    // Browsers HTML-decode attribute values before compiling them as JS,
    // so esc()'s entity-encoding round-trips back to raw characters at
    // that point, letting a student's own full_name break out of the
    // intended argument. data-* attributes are never re-interpreted as
    // code -- see the delegated click listener below.
    box.innerHTML = items.map(s => {
      const studentId = Number(s.student_id || 0);
      const sourceType = esc(s.source_type || "mixed");
      const refTitle = esc(s.ref_title || "");
      const studentName = esc(s.student_name || tSafe("student"));
      const studentEmail = esc(s.student_email || "");
      return `
        <div class="student-item">
          <div class="student-name">${studentName}</div>
          <div class="student-meta">${studentEmail}</div>
          <div class="student-meta">${refTitle}</div>
          <div class="student-actions">
            <button class="btn btn-primary"
              data-student-id="${studentId}" data-source-type="${sourceType}" data-student-name="${studentName}">
              ${esc(tSafe("company_chat_start_chat_btn"))}
            </button>
          </div>
        </div>
      `;
    }).join("");

  }catch(e){
    box.innerHTML = `<div class="muted-box">${esc(tSafe("company_chat_error_load_students"))}</div>`;
  }
}

async function loadThreads(selectedId = null){
  const box = document.getElementById("threadsBox");

  try{
    const res = await getJSON(`${API}/threads.php`);

    if(!res.ok){
      box.innerHTML = `<div class="muted-box">${esc(tSafe("failed_load_chats"))}</div>`;
      return;
    }

    const threads = Array.isArray(res.threads) ? res.threads : [];

    if(threads.length === 0){
      box.innerHTML = `<div class="muted-box">${esc(tSafe("company_chat_no_threads_yet"))}</div>`;
      return;
    }

    box.innerHTML = threads.map(t => {
      const threadId = Number(t.id || 0);
      const active = Number(selectedId || currentThreadId) === threadId ? "active" : "";
      const unread = Number(t.unread_count || 0);
      const name = esc(t.other_name || tSafe("student"));
      const email = esc(t.other_email || "");
      const phase = esc(t.phase_source || "");
      // Security hardening (QOYN Security Audit - Finding H1): this used
      // to backslash-escape single quotes and interpolate the result into
      // onclick="..." as a JS string literal -- but that backslash ran on
      // the already HTML-entity-encoded `name` (so it never matched a
      // literal quote), and browsers HTML-decode attribute values before
      // compiling them as JS anyway, so `&#39;` reappearing as `'` at that
      // point could still break out of the intended argument regardless.
      // data-* attributes are never re-interpreted as code -- see the
      // delegated click listener below.
      return `
        <div class="thread-item ${active}" data-thread-id="${threadId}" data-thread-name="${name}" data-thread-email="${email}">
          <div class="thread-row">
            <div class="thread-name">${name}</div>
            ${unread > 0 ? `<span class="badge">${unread > 99 ? '99+' : unread}</span>` : ``}
          </div>
          <div class="thread-meta">${email}</div>
          <div class="thread-meta">${phase}</div>
        </div>
      `;
    }).join("");

  }catch(e){
    box.innerHTML = `<div class="muted-box">${esc(tSafe("company_chat_error_load_threads"))}</div>`;
  }
}

async function startChat(studentId, phaseSource = "mixed", studentName = ""){
  try{
    const res = await postJSON(`${API}/start_thread.php`, {
      student_id: studentId,
      phase_source: phaseSource,
      phase2_submission_id: 0,
      phase3_project_id: 0,
      phase3_task_id: 0
    });

    if(!res.ok){
      alert(tSafe("company_chat_failed_create_thread"));
      return;
    }

    currentThreadId = Number(res.thread_id || 0);
    currentThreadName = studentName || tSafe("student");

    await loadThreads(currentThreadId);
    await openThread(currentThreadId, currentThreadName, "");

  }catch(e){
    alert(tSafe("company_chat_error_start_chat"));
  }
}

async function openThread(threadId, otherName = "", otherEmail = ""){
  currentThreadId = Number(threadId || 0);
  currentThreadName = otherName || tSafe("student");

  document.getElementById("chatTitle").textContent = currentThreadName;
  document.getElementById("chatSub").textContent = otherEmail || tSafe("company_chat_direct_conversation");

  try{
    await postJSON(`${API}/mark_read.php`, { thread_id: currentThreadId });

    const res = await getJSON(`${API}/messages.php?thread_id=${currentThreadId}`);
    const box = document.getElementById("messagesBox");

    if(!res.ok){
      box.innerHTML = `<div class="empty-chat">${esc(tSafe("company_chat_failed_load_messages"))}</div>`;
      return;
    }

    const msgs = Array.isArray(res.messages) ? res.messages : [];

    if(msgs.length === 0){
      box.innerHTML = `<div class="empty-chat">${esc(tSafe("company_chat_no_messages_start"))}</div>`;
    }else{
      box.innerHTML = msgs.map(m => `
        <div class="msg ${m.sender_role === 'company' ? 'mine' : 'other'}">
          <div>${esc(m.message)}</div>
          <div class="msg-time">${esc(m.created_at)}</div>
        </div>
      `).join("");
    }

    box.scrollTop = box.scrollHeight;
    await loadThreads(currentThreadId);

  }catch(e){
    document.getElementById("messagesBox").innerHTML = `<div class="empty-chat">${esc(tSafe("company_chat_error_load_messages"))}</div>`;
  }
}

async function sendMessage(){
  const input = document.getElementById("messageInput");
  const text = input.value.trim();

  if(!currentThreadId){
    alert(tSafe("select_chat_first"));
    return;
  }

  if(!text){
    return;
  }

  try{
    const res = await postJSON(`${API}/send.php`, {
      thread_id: currentThreadId,
      message: text
    });

    if(!res.ok){
      alert(tSafe("failed_send"));
      return;
    }

    input.value = "";
    input.style.height = "54px";
    await openThread(currentThreadId, currentThreadName);

  }catch(e){
    alert(tSafe("company_chat_error_send_message"));
  }
}

document.getElementById("sendBtn").addEventListener("click", sendMessage);

document.getElementById("messageInput").addEventListener("input", function(){
  this.style.height = "54px";
  this.style.height = Math.min(this.scrollHeight, 160) + "px";
});

document.getElementById("messageInput").addEventListener("keydown", function(e){
  if(e.key === "Enter" && !e.shiftKey){
    e.preventDefault();
    sendMessage();
  }
});

// Re-render the currently visible lists on language switch, same pattern
// used on company.php -- the open thread's messages themselves aren't
// re-fetched (their content doesn't change), only the surrounding UI text.
document.addEventListener("languageChanged", () => {
  loadStudents();
  loadThreads(currentThreadId || null);
});

// Security hardening (QOYN Security Audit - Finding H1): single delegated
// listeners on the static containers instead of per-row onclick="..."
// attributes -- studentsBox/threadsBox themselves are never replaced (only
// their innerHTML), so these only need to be attached once, here, not
// inside loadStudents()/loadThreads().
document.getElementById("studentsBox").addEventListener("click", (e) => {
  const btn = e.target.closest("[data-student-id]");
  if (!btn) return;
  startChat(Number(btn.dataset.studentId), btn.dataset.sourceType || "mixed", btn.dataset.studentName || "");
});
document.getElementById("threadsBox").addEventListener("click", (e) => {
  const row = e.target.closest(".thread-item");
  if (!row) return;
  openThread(Number(row.dataset.threadId), row.dataset.threadName || "", row.dataset.threadEmail || "");
});

async function init(){
  await loadStudents();
  await loadThreads();

  if(refreshTimer) clearInterval(refreshTimer);
  refreshTimer = setInterval(async () => {
    await loadThreads(currentThreadId || null);
    if(currentThreadId){
      await openThread(currentThreadId, currentThreadName);
    }
  }, 10000);
}

waitForI18nReady().then(init);
</script>

<script>
  // ===== Language switch (same component/behavior as company.php /
  // company_reviews.php) =====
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
      enBtn.setAttribute("aria-selected", !isAr ? "true" : "false");
      arBtn.setAttribute("aria-selected", isAr ? "true" : "false");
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