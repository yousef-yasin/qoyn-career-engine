(() => {
  const trigger = document.querySelector('.about-btn[data-i18n="qoyne"]');
  if (document.getElementById('qoyneChatRoot')) return;

  const styles = `
    #qoyneChatRoot, #qoyneChatRoot *{
      box-sizing:border-box;
    }

    #qoyneChatRoot{
      position:fixed;
      inset:0;
      z-index:10050;
      pointer-events:none;
      font-family:Poppins, Arial, sans-serif;
    }

    #qoyneChatRoot.open{
      pointer-events:auto;
    }

    .qoyne-chat-backdrop{
      position:absolute;
      inset:0;
      background:rgba(10,20,40,.20);
      opacity:0;
      transition:opacity .25s cubic-bezier(.16,1,.3,1);
    }

    #qoyneChatRoot.open .qoyne-chat-backdrop{
      opacity:1;
      pointer-events:auto;
    }

    /* =========================
       PANEL (default: ~641px - 1279px)
       ========================= */
    .qoyne-chat-panel{
      position:absolute;
      right:22px;
      bottom:120px;
      width:380px;
      max-width:calc(100vw - 40px);
      max-height:min(52vh, 460px);
      min-height:0;
      background:#fff;
      border:1px solid rgba(10,46,93,.10);
      border-radius:24px;
      box-shadow:0 2px 4px rgba(10,46,93,.05), 0 26px 60px rgba(10,46,93,.20);
      overflow:hidden;
      display:flex;
      flex-direction:column;
      align-items:stretch;
      transform-origin:bottom right;
      transform:translateY(12px) scale(.96);
      opacity:0;
      pointer-events:none;
      will-change:transform, opacity;
      transition:transform .32s cubic-bezier(.16,1,.3,1), opacity .22s ease;
    }

    #qoyneChatRoot.open .qoyne-chat-panel{
      transform:translateY(0) scale(1);
      opacity:1;
      pointer-events:auto;
    }

    .qoyne-chat-head{
      flex:0 0 60px;
      height:60px;
      padding:0 16px;
      background:linear-gradient(135deg,#0A2E5D 0%, #143f7a 100%);
      color:#fff;
      display:flex;
      align-items:center;
      justify-content:space-between;
      gap:14px;
    }

    .qoyne-chat-head-main{
      display:flex;
      align-items:center;
      gap:9px;
      min-width:0;
    }

    .qoyne-status-dot{
      width:8px;
      height:8px;
      border-radius:50%;
      background:#37C978;
      flex-shrink:0;
      box-shadow:0 0 0 3px rgba(55,201,120,.28);
    }

    .qoyne-chat-title{
      margin:0;
      font:800 16px Montserrat, sans-serif;
      letter-spacing:.2px;
    }

    .qoyne-chat-close{
      width:32px;
      height:32px;
      border:none;
      border-radius:999px;
      background:rgba(255,255,255,.14);
      color:#fff;
      font-size:18px;
      line-height:1;
      cursor:pointer;
      flex:0 0 32px;
      display:flex;
      align-items:center;
      justify-content:center;
      transition:transform .18s cubic-bezier(.16,1,.3,1), background .18s ease;
    }

    .qoyne-chat-close:hover{
      transform:translateY(-1px);
      background:rgba(255,255,255,.24);
    }

    .qoyne-chat-body{
      flex:1 1 auto;
      min-height:0;
      display:flex;
      flex-direction:column;
      background:#F6F7F9;
    }

    /* ---------- Welcome area ---------- */
    .qoyne-chat-welcome{
      flex:0 0 auto;
      text-align:center;
      padding:18px 16px 14px;
    }

    .qoyne-chat-welcome.is-hidden{
      display:none;
    }

    .qoyne-welcome-avatar{
      width:42px;
      height:42px;
      margin:0 auto 10px;
      border-radius:50%;
      background:linear-gradient(135deg, rgba(10,46,93,.10), rgba(255,194,74,.20));
      border:1px solid rgba(10,46,93,.08);
      box-shadow:0 6px 16px rgba(10,46,93,.10);
      display:grid;
      place-items:center;
      font-size:20px;
    }

    .qoyne-welcome-title{
      font:800 15px Montserrat, sans-serif;
      color:#0A2E5D;
      letter-spacing:.15px;
      margin-bottom:4px;
    }

    .qoyne-welcome-desc{
      margin:0 0 14px;
      font-size:12px;
      line-height:1.5;
      color:#6D7890;
      max-width:280px;
      margin-left:auto;
      margin-right:auto;
    }

    .qoyne-chat-suggestions{
      display:grid;
      grid-template-columns:1fr 1fr;
      gap:8px;
      text-align:left;
    }

    .qoyne-chat-chip{
      border:1px solid rgba(10,46,93,.10);
      background:#fff;
      color:#0A2E5D;
      border-radius:14px;
      padding:8px 10px;
      height:46px;
      display:flex;
      align-items:center;
      overflow:hidden;
      font-size:11.5px;
      font-weight:700;
      line-height:1.3;
      text-align:left;
      cursor:pointer;
      box-shadow:0 6px 14px rgba(10,46,93,.05);
      transition:transform .18s cubic-bezier(.16,1,.3,1), background .18s ease, box-shadow .18s ease, border-color .18s ease;
    }

    .qoyne-chat-chip:hover{
      transform:translateY(-2px);
      background:#F1F4FA;
      border-color:rgba(10,46,93,.2);
      box-shadow:0 10px 20px rgba(10,46,93,.08);
    }

    /* ---------- Message list ---------- */
    .qoyne-chat-list{
      flex:1 1 auto;
      min-height:0;
      overflow-y:auto;
      scroll-behavior:smooth;
      padding:12px 16px;
      display:flex;
      flex-direction:column;
      justify-content:flex-start;
      gap:12px;
      scrollbar-width:thin;
    }

    .qoyne-chat-row{
      display:flex;
      flex-direction:column;
      max-width:86%;
    }

    .qoyne-chat-row.user{
      align-self:flex-end;
      align-items:flex-end;
    }

    .qoyne-chat-row.bot{
      align-self:flex-start;
      align-items:flex-start;
    }

    .qoyne-chat-bubble{
      padding:12px 14px;
      border-radius:16px;
      font-size:13.5px;
      line-height:1.7;
      word-break:break-word;
    }

    .qoyne-chat-bubble p{margin:0 0 8px}
    .qoyne-chat-bubble p:last-child{margin-bottom:0}
    .qoyne-chat-bubble strong{font-weight:800}
    .qoyne-chat-bubble code{
      background:rgba(10,46,93,.08);
      padding:1px 5px;
      border-radius:5px;
      font-size:.92em;
      font-family:"SFMono-Regular",Consolas,monospace;
    }
    .qoyne-chat-bubble .qoyne-list{margin:0 0 8px;padding-left:18px}
    .qoyne-chat-bubble .qoyne-list:last-child{margin-bottom:0}
    .qoyne-chat-bubble .qoyne-list li{margin-bottom:3px}
    .qoyne-chat-bubble .qoyne-code{
      background:#0A2E5D;
      color:#eaf1ff;
      padding:10px 12px;
      border-radius:10px;
      font-size:12px;
      line-height:1.6;
      overflow-x:auto;
      font-family:"SFMono-Regular",Consolas,monospace;
      margin:0 0 8px;
    }
    .qoyne-chat-bubble .qoyne-code code{background:none;padding:0}
    .qoyne-chat-bubble .qoyne-table{
      border-collapse:collapse;
      width:100%;
      font-size:12px;
      margin:0 0 8px;
    }
    .qoyne-chat-bubble .qoyne-table th,
    .qoyne-chat-bubble .qoyne-table td{
      border:1px solid rgba(10,46,93,.12);
      padding:6px 8px;
      text-align:left;
    }
    .qoyne-chat-bubble .qoyne-table th{
      background:rgba(10,46,93,.06);
      font-weight:800;
    }

    .qoyne-chat-row.user .qoyne-chat-bubble{
      background:#0A2E5D;
      color:#fff;
      border-bottom-right-radius:6px;
      box-shadow:0 8px 20px rgba(10,46,93,.18);
    }

    .qoyne-chat-row.bot .qoyne-chat-bubble{
      background:#fff;
      color:#122033;
      border:1px solid rgba(10,46,93,.07);
      border-bottom-left-radius:6px;
      box-shadow:0 6px 16px rgba(0,0,0,.04);
    }

    .qoyne-msg-time{
      margin-top:4px;
      font-size:10px;
      font-weight:600;
      color:#9AA6BC;
      padding:0 3px;
    }

    .qoyne-typing-bubble{padding:14px 16px}
    .qoyne-typing{display:inline-flex;gap:4px}
    .qoyne-typing span{
      width:6px;height:6px;border-radius:50%;
      background:rgba(10,46,93,.35);
      animation:qoyneTypingBounce 1.1s infinite ease-in-out;
    }
    .qoyne-typing span:nth-child(2){animation-delay:.15s}
    .qoyne-typing span:nth-child(3){animation-delay:.3s}
    @keyframes qoyneTypingBounce{
      0%,60%,100%{transform:translateY(0);opacity:.5}
      30%{transform:translateY(-4px);opacity:1}
    }

    .qoyne-smart-links{
      margin-top:6px;
      display:flex;
      flex-wrap:wrap;
      gap:6px;
    }

    .qoyne-smart-link{
      display:inline-flex;
      align-items:center;
      gap:5px;
      font-size:11px;
      font-weight:800;
      color:#0A2E5D;
      background:#fff;
      border:1.5px solid rgba(10,46,93,.16);
      border-radius:999px;
      padding:6px 12px;
      text-decoration:none;
      transition:transform .18s cubic-bezier(.16,1,.3,1), background .18s ease, border-color .18s ease;
    }

    .qoyne-smart-link::after{content:"→"}

    .qoyne-smart-link:hover{
      transform:translateY(-2px);
      background:#0A2E5D;
      color:#fff;
      border-color:#0A2E5D;
    }

    /* ---------- Footer / input ---------- */
    .qoyne-chat-foot{
      flex:0 0 auto;
      padding:12px 16px;
      border-top:1px solid rgba(10,46,93,.08);
      background:#fff;
      display:flex;
      align-items:center;
      gap:8px;
    }

    .qoyne-chat-input{
      flex:1 1 auto;
      height:44px;
      border:1px solid rgba(10,46,93,.12);
      border-radius:14px;
      padding:0 14px;
      font-size:13.5px;
      outline:none;
      background:#fafbfc;
      transition:border-color .18s ease, background .18s ease, box-shadow .18s ease;
    }

    .qoyne-chat-input:focus{
      border-color:rgba(10,46,93,.28);
      background:#fff;
      box-shadow:0 0 0 4px rgba(10,46,93,.06);
    }

    .qoyne-chat-send{
      min-width:56px;
      height:44px;
      border:none;
      border-radius:14px;
      background:#FFC24A;
      color:#0A2E5D;
      font-weight:800;
      font-size:13px;
      cursor:pointer;
      padding:0 14px;
      display:flex;
      align-items:center;
      justify-content:center;
      box-shadow:0 10px 20px rgba(255,194,74,.30);
      transition:transform .18s cubic-bezier(.16,1,.3,1), filter .18s ease;
    }

    .qoyne-chat-send:hover{
      transform:translateY(-2px);
      filter:brightness(1.03);
    }

    /* =========================
       LARGE DESKTOP
       ========================= */
    @media (min-width: 1280px){
      .qoyne-chat-panel{
        width:420px;
        bottom:118px;
        right:20px;
      }
    }

    /* =========================
       SMALL LAPTOP / TABLET
       ========================= */
    @media (max-width: 1100px){
      .qoyne-chat-panel{
        right:14px;
        bottom:112px;
        width:340px;
      }
    }

    /* =========================
       MOBILE
       ========================= */
    @media (max-width: 640px){
      .qoyne-chat-panel{
        right:10px;
        left:10px;
        width:auto;
        bottom:108px;
        max-height:66vh;
        border-radius:22px;
      }

      .qoyne-chat-title{font-size:15px}
      .qoyne-welcome-desc{max-width:none}

      .qoyne-chat-suggestions{gap:7px}

      .qoyne-chat-chip{
        height:42px;
        font-size:11px;
        padding:7px 9px;
      }

      .qoyne-chat-list{padding:10px 12px}
      .qoyne-chat-bubble{max-width:100%;font-size:13px;padding:11px 12px}
      .qoyne-chat-foot{padding:10px 12px}
      .qoyne-chat-input{height:42px;font-size:13px}
      .qoyne-chat-send{min-width:48px;height:42px;padding:0 12px}
    }
  `;

  const styleTag = document.createElement('style');
  styleTag.textContent = styles;
  document.head.appendChild(styleTag);

  const root = document.createElement('div');
  root.id = 'qoyneChatRoot';
  root.innerHTML = `
    <div class="qoyne-chat-backdrop"></div>

    <section class="qoyne-chat-panel" aria-label="QOYNE chat panel">
      <div class="qoyne-chat-head">
        <div class="qoyne-chat-head-main">
          <span class="qoyne-status-dot" aria-hidden="true"></span>
          <h3 class="qoyne-chat-title">QOYNE</h3>
        </div>
        <button class="qoyne-chat-close" type="button" aria-label="Close">×</button>
      </div>

      <div class="qoyne-chat-body">
        <div class="qoyne-chat-list">
          <div class="qoyne-chat-welcome">
            <div class="qoyne-welcome-avatar" aria-hidden="true">🤖</div>
            <div class="qoyne-welcome-title">QOYNE AI Assistant</div>
            <p class="qoyne-welcome-desc">I can answer questions about every feature of QOYN.</p>
            <div class="qoyne-chat-suggestions">
              <button class="qoyne-chat-chip" type="button">How do subscriptions work?</button>
              <button class="qoyne-chat-chip" type="button">Explain AI Job Simulator</button>
              <button class="qoyne-chat-chip" type="button">Where are my certificates?</button>
              <button class="qoyne-chat-chip" type="button">How do I earn coins?</button>
            </div>
          </div>
        </div>

        <div class="qoyne-chat-foot">
          <input class="qoyne-chat-input" type="text" placeholder="Ask about any page or feature..." />
          <button class="qoyne-chat-send" type="button">Send</button>
        </div>
      </div>
    </section>
  `;

  document.body.appendChild(root);

  const list = root.querySelector('.qoyne-chat-list');
  const welcome = root.querySelector('.qoyne-chat-welcome');
  const input = root.querySelector('.qoyne-chat-input');
  const send = root.querySelector('.qoyne-chat-send');
  const closeBtn = root.querySelector('.qoyne-chat-close');
  const backdrop = root.querySelector('.qoyne-chat-backdrop');
  const currentPage = location.pathname.split('/').pop() || 'student-dashboard.php';

  function hasArabic(text) {
    return /[؀-ۿ]/.test(text || '');
  }

  function escapeHtml(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;');
  }

  function inlineFormat(str) {
    str = str.replace(/`([^`]+)`/g, '<code>$1</code>');
    str = str.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
    return str;
  }

  /* Lightweight markdown: paragraphs, **bold**, `code`, fenced code blocks,
     bullet/numbered lists, simple pipe tables. No external library, no HTML from the model. */
  function renderMarkdownLite(raw) {
    const text = escapeHtml(raw);
    const blocks = text.split(/\n\n+/);
    let html = '';

    blocks.forEach((block) => {
      const lines = block.split('\n').map((l) => l.trim()).filter((l) => l !== '');
      if (!lines.length) return;

      if (lines[0].indexOf('```') === 0) {
        const closeIdx = lines.length > 1 && lines[lines.length - 1].indexOf('```') === 0 ? lines.length - 1 : lines.length;
        const code = lines.slice(1, closeIdx).join('\n');
        html += '<pre class="qoyne-code"><code>' + code + '</code></pre>';
        return;
      }

      if (lines.length >= 2 && lines[0].indexOf('|') !== -1 && /^\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?$/.test(lines[1])) {
        const rows = lines
          .filter((_, i) => i !== 1)
          .map((l) => l.replace(/^\||\|$/g, '').split('|').map((c) => c.trim()));
        const head = rows[0];
        const body = rows.slice(1);
        html += '<table class="qoyne-table"><thead><tr>' +
          head.map((c) => '<th>' + inlineFormat(c) + '</th>').join('') +
          '</tr></thead><tbody>' +
          body.map((r) => '<tr>' + r.map((c) => '<td>' + inlineFormat(c) + '</td>').join('') + '</tr>').join('') +
          '</tbody></table>';
        return;
      }

      if (lines.every((l) => /^[-*•]\s+/.test(l))) {
        html += '<ul class="qoyne-list">' + lines.map((l) => '<li>' + inlineFormat(l.replace(/^[-*•]\s+/, '')) + '</li>').join('') + '</ul>';
        return;
      }

      if (lines.every((l) => /^\d+[.)]\s+/.test(l))) {
        html += '<ol class="qoyne-list">' + lines.map((l) => '<li>' + inlineFormat(l.replace(/^\d+[.)]\s+/, '')) + '</li>').join('') + '</ol>';
        return;
      }

      html += '<p>' + lines.map(inlineFormat).join('<br>') + '</p>';
    });

    return html || '<p></p>';
  }

  function nowLabel() {
    return new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  }

  function prettifyFile(file) {
    return String(file || '')
      .replace(/\.(php|html)$/i, '')
      .replace(/[-_]+/g, ' ')
      .replace(/\b\w/g, (c) => c.toUpperCase());
  }

  function hideWelcome() {
    if (welcome && !welcome.classList.contains('is-hidden')) {
      welcome.classList.add('is-hidden');
    }
  }

  function addMessage(opts) {
    const who = opts.who;
    const text = opts.text || '';
    const isHtml = !!opts.isHtml;
    const files = opts.files || [];

    const row = document.createElement('div');
    row.className = `qoyne-chat-row ${who}`;

    const bubble = document.createElement('div');
    bubble.className = 'qoyne-chat-bubble';
    if (isHtml) {
      bubble.innerHTML = renderMarkdownLite(text);
    } else {
      bubble.textContent = text;
    }

    if (hasArabic(text)) {
      bubble.style.direction = 'rtl';
      bubble.style.textAlign = 'right';
    } else {
      bubble.style.direction = 'ltr';
      bubble.style.textAlign = 'left';
    }

    row.appendChild(bubble);

    const time = document.createElement('div');
    time.className = 'qoyne-msg-time';
    time.textContent = nowLabel();
    row.appendChild(time);

    if (who === 'bot' && files.length) {
      const uniqueFiles = Array.from(new Set(files.filter(Boolean)));
      if (uniqueFiles.length) {
        const linksWrap = document.createElement('div');
        linksWrap.className = 'qoyne-smart-links';
        uniqueFiles.forEach((f) => {
          const a = document.createElement('a');
          a.href = f;
          a.className = 'qoyne-smart-link';
          a.textContent = 'Open ' + prettifyFile(f);
          linksWrap.appendChild(a);
        });
        row.appendChild(linksWrap);
      }
    }

    list.appendChild(row);
    list.scrollTop = list.scrollHeight;
    return { row, bubble };
  }

  function addTypingIndicator() {
    const row = document.createElement('div');
    row.className = 'qoyne-chat-row bot';

    const bubble = document.createElement('div');
    bubble.className = 'qoyne-chat-bubble qoyne-typing-bubble';
    bubble.innerHTML = '<span class="qoyne-typing"><span></span><span></span><span></span></span>';

    row.appendChild(bubble);
    list.appendChild(row);
    list.scrollTop = list.scrollHeight;
    return row;
  }

  function openPanel(e) {
    if (e) e.preventDefault();
    root.classList.add('open');
    list.scrollTop = list.scrollHeight;
    setTimeout(() => {
      input.focus();
      list.scrollTop = list.scrollHeight;
    }, 60);
  }

  function closePanel() {
    root.classList.remove('open');
  }

  window.openQoyneChat = openPanel;
  window.closeQoyneChat = closePanel;

  if (trigger) {
    trigger.addEventListener('click', openPanel);
  }

  closeBtn.addEventListener('click', closePanel);
  backdrop.addEventListener('click', closePanel);

  root.querySelectorAll('.qoyne-chat-chip').forEach((btn) => {
    btn.addEventListener('click', () => {
      doSend(btn.textContent.trim());
    });
  });

  async function doSend(overrideMessage) {
    const message = (overrideMessage !== undefined ? overrideMessage : (input.value || '')).trim();
    if (!message) return;

    hideWelcome();

    const isArabic = hasArabic(message);
    addMessage({ who: 'user', text: message, isHtml: false });
    input.value = '';

    const typingRow = addTypingIndicator();

    try {
      const response = await fetch('api/qoyne_chat.php', {
        method: 'POST',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          message,
          current_page: currentPage
        })
      });

      const text = await response.text();
      let data;

      try {
        data = JSON.parse(text);
      } catch (e) {
        typingRow.remove();
        addMessage({
          who: 'bot',
          isHtml: false,
          text: isArabic ? 'ردّ الخادم غير صالح.' : 'Server returned an invalid response.'
        });
        return;
      }

      typingRow.remove();
      const answer = data.answer || (isArabic ? 'لم يتم إرجاع جواب.' : 'No answer was returned.');
      addMessage({
        who: 'bot',
        isHtml: true,
        text: answer,
        files: Array.isArray(data.matched_files) ? data.matched_files : []
      });
    } catch (e) {
      typingRow.remove();
      addMessage({
        who: 'bot',
        isHtml: false,
        text: isArabic ? 'يوجد مشكلة في الاتصال. حاول مرة ثانية.' : 'Connection problem. Please try again.'
      });
    }

    list.scrollTop = list.scrollHeight;
  }

  send.addEventListener('click', () => doSend());

  input.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      doSend();
    }
  });
})();
