<?php
require_once __DIR__ . "/includes/auth.php";
if (!isset($_SESSION["user_id"])) { header("Location: login.html"); exit; }
if (isset($_SESSION["role"]) && $_SESSION["role"] !== "partner") { header("Location: index.php"); exit; }
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title data-i18n="company_phase3_title_tag">Phase 3 -- QOYN</title>
  <script src="assets/js/i18n.js"></script>
  <link rel="stylesheet" href="assets/css/style.css"/>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
  <script src="https://cdnjs.cloudflare.com/ajax/libs/mermaid/10.9.1/mermaid.min.js"></script>

  <style>
    :root{
      --navy:#0A2E5D; --navyHover:#123F76; --yellow:#FFC24A; --gold:#EF9E3C;
      --bg:#F6F8FC; --panel:#FFFFFF; --text:#16273f; --muted:#657189; --line:#E7ECF5;
      --shadow-sm:0 1px 2px rgba(16,42,80,.04),0 1px 1px rgba(16,42,80,.03);
      --shadow-md:0 18px 44px -12px rgba(16,42,80,.16);
      --radius:16px; --container:1460px;
      --green:#12a56e; --red:#e0524a; --orange:#e0912f;
    }
    *{box-sizing:border-box} html{scroll-behavior:smooth}
    body{margin:0;min-height:100vh;font-family:"Poppins",system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:var(--text);background:var(--bg);font-size:14px}
    h1,h2,h3,h4{font-family:"Montserrat",sans-serif}

    /* ===== top nav ===== */
    .nav-wrap{position:fixed;top:0;left:0;right:0;z-index:9999;padding:16px 22px;transition:.25s ease;background:transparent}
    .nav-wrap.scrolled{background:rgba(255,255,255,.95);backdrop-filter:blur(14px);box-shadow:0 8px 24px rgba(16,42,80,.05);padding:11px 22px}
    .nav-wrap .nav{max-width:var(--container);margin:0 auto;display:flex;align-items:center;gap:18px}
    .logo{font-family:"Montserrat",sans-serif;font-weight:800;font-size:25px;letter-spacing:.5px;color:var(--navy);text-decoration:none}
    .nav-spacer{flex:1}
    .nav-links{display:flex;align-items:center;gap:4px;margin:0;padding:0;list-style:none}
    .nav-links a{text-decoration:none;color:#33415a;font-weight:600;font-size:13px;padding:8px 12px;border-radius:999px;transition:.18s}
    .nav-links a:hover{color:var(--navy);background:rgba(10,46,93,.05)}
    .nav-monkey{height:34px;width:auto;object-fit:contain;margin-inline-start:6px}
    .qoyn-header-spacer{height:84px}

    /* ===== project header ===== */
    .p3-topbar{max-width:var(--container);margin:0 auto;padding:20px 26px 0;display:flex;align-items:flex-start;gap:18px;flex-wrap:wrap}
    .p3-topbar .titleblock{min-width:0;flex:1}
    .p3-topbar h1{margin:0;font-size:23px;font-weight:800;color:var(--navy);letter-spacing:-.3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .p3-meta{display:flex;align-items:center;gap:10px 14px;flex-wrap:wrap;margin-top:7px;font-size:12px;color:var(--muted)}
    .p3-meta .sep{width:3px;height:3px;border-radius:50%;background:#c4cdda}
    .p3-chips{display:flex;gap:6px;flex-wrap:wrap}
    .chip{font-size:10.5px;font-weight:800;padding:3px 9px;border-radius:999px;border:1px solid var(--line);color:var(--muted);background:#fff;white-space:nowrap;letter-spacing:.2px}
    .chip.ok{color:#0a7c53;background:rgba(18,165,110,.09);border-color:rgba(18,165,110,.22)}
    .chip.run{color:#8a5a12;background:rgba(224,145,47,.1);border-color:rgba(224,145,47,.24)}
    .chip.fail{color:#a83a33;background:rgba(224,82,74,.09);border-color:rgba(224,82,74,.22)}
    .p3-topbar .actions{display:flex;align-items:center;gap:9px}
    .selctrl{appearance:none;border:1px solid var(--line);background:#fff;border-radius:10px;padding:9px 30px 9px 12px;font:inherit;font-size:12.5px;font-weight:600;color:var(--navy);cursor:pointer;max-width:220px;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6' viewBox='0 0 10 6'%3E%3Cpath d='M1 1l4 4 4-4' stroke='%23657189' stroke-width='1.6' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 11px center}

    .btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:40px;padding:9px 17px;border-radius:11px;text-decoration:none;white-space:nowrap;cursor:pointer;font-family:"Montserrat",sans-serif;font-weight:800;font-size:12.5px;border:1px solid transparent;background:var(--navy);color:#fff;transition:.16s ease}
    .btn:hover{background:var(--navyHover);transform:translateY(-1px)}
    .btn:disabled{opacity:.45;cursor:not-allowed;transform:none}
    .btn.secondary{background:#fff;color:var(--navy);border-color:var(--line)}
    .btn.secondary:hover{background:#f4f8fd;transform:none}
    .btn.gold{background:linear-gradient(135deg,var(--gold),var(--yellow));color:#3a2600;box-shadow:0 8px 20px -6px rgba(224,145,47,.5)}
    .btn.gold:hover{filter:brightness(1.04)}
    .btn.danger{background:#fff;color:var(--red);border-color:rgba(224,82,74,.35)}
    .btn.danger:hover{background:rgba(224,82,74,.08);transform:none}
    .btn.small{min-height:34px;padding:7px 13px;font-size:11.5px;border-radius:9px}
    .btn.ghost{background:transparent;border-color:transparent;color:var(--muted)}
    .btn.ghost:hover{color:var(--navy);background:rgba(10,46,93,.05);transform:none}
    .btn.block{width:100%}

    /* ===== 2-pane grid: main ~65% / copilot ~35% ===== */
    .p3-grid{max-width:var(--container);margin:0 auto;padding:18px 26px 96px;display:grid;grid-template-columns:minmax(0,1.92fr) minmax(400px,1fr);gap:26px;align-items:start}
    .p3-main{min-width:0;display:flex;flex-direction:column;gap:16px}
    .card{background:var(--panel);border:1px solid var(--line);border-radius:var(--radius);box-shadow:var(--shadow-sm)}

    /* ===== compose ===== */
    .compose{padding:30px 32px}
    .compose h2{margin:0 0 6px;font-size:19px;color:var(--navy);letter-spacing:-.2px}
    .compose .lead{margin:0 0 22px;color:var(--muted);font-size:13px;line-height:1.65;max-width:58ch}
    .flabel{display:block;margin:18px 0 7px;font-family:"Montserrat",sans-serif;font-weight:700;font-size:12px;color:var(--navy);letter-spacing:.1px}
    .field{width:100%;background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 14px;color:var(--text);font-family:inherit;font-size:14px;outline:none;transition:.15s}
    .field:focus{border-color:rgba(10,46,93,.4);box-shadow:0 0 0 3px rgba(10,46,93,.09)}
    textarea.field{min-height:130px;resize:vertical;line-height:1.65}
    textarea.field.big{min-height:200px}
    .grid2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
    details.extra{margin-top:16px;border:1px dashed var(--line);border-radius:12px;padding:2px 16px}
    details.extra summary{cursor:pointer;padding:12px 0;font-weight:700;color:var(--navy);font-size:12.5px}
    .drop{margin-top:9px;border:1.5px dashed var(--line);border-radius:12px;padding:18px;text-align:center;color:var(--muted);font-size:12.5px;cursor:pointer;transition:.15s}
    .drop:hover,.drop.drag{border-color:var(--navy);background:rgba(10,46,93,.03)}
    .srclist{margin-top:10px;display:grid;gap:7px}
    .srcitem{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:9px 13px;border:1px solid var(--line);border-radius:11px;font-size:12px;background:#fbfdff}
    .badge{display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-weight:800;font-size:10px;border:1px solid var(--line)}
    .badge.done{color:#0a7c53;background:rgba(18,165,110,.1);border-color:rgba(18,165,110,.22)}
    .badge.failed{color:#a83a33;background:rgba(224,82,74,.1);border-color:rgba(224,82,74,.22)}
    .badge.pending{color:#8a5a12;background:rgba(224,145,47,.12);border-color:rgba(224,145,47,.26)}
    .composeActions{display:flex;gap:12px;align-items:center;margin-top:26px}
    .hint{font-size:11.5px;color:var(--muted)}

    /* ===== workspace tabs -- grouped ===== */
    .tabbar{display:flex;align-items:center;gap:4px;padding:9px 12px;overflow-x:auto;border-bottom:1px solid var(--line);scrollbar-width:thin}
    .tabgroup{display:flex;align-items:center;gap:3px;flex:0 0 auto}
    .tabgroup + .tabgroup{margin-inline-start:6px;padding-inline-start:10px;border-inline-start:1px solid var(--line)}
    .tabgroup-label{font-size:9px;font-weight:800;letter-spacing:.7px;color:#9aa6ba;text-transform:uppercase;margin-inline-end:3px}
    .tab{flex:0 0 auto;border:0;background:transparent;border-radius:9px;padding:7px 12px;font-family:"Montserrat",sans-serif;font-weight:700;font-size:12px;color:var(--muted);cursor:pointer;white-space:nowrap;transition:.14s}
    .tab:hover{color:var(--navy);background:rgba(10,46,93,.05)}
    .tab.active{background:var(--navy);color:#fff}
    .tabpane{padding:26px 28px}
    .tabpane[hidden]{display:none}
    .pane-head{margin:0 0 4px;font-size:16px;color:var(--navy);letter-spacing:-.2px}
    .pane-sub{margin:0 0 18px;color:var(--muted);font-size:12.5px;line-height:1.6;max-width:62ch}

    /* summary tiles */
    .tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:10px;margin:0 0 20px}
    .tile{border:1px solid var(--line);border-radius:12px;padding:13px 14px;background:#fbfcfe}
    .tile .n{font-family:"Montserrat",sans-serif;font-weight:800;font-size:20px;color:var(--navy);line-height:1}
    .tile .l{font-size:10.5px;color:var(--muted);margin-top:5px;font-weight:600;letter-spacing:.2px}

    .kv{display:grid;grid-template-columns:120px 1fr;gap:7px 16px;font-size:13px;margin:0 0 4px}
    .kv dt{color:var(--muted);font-weight:600}
    .kv dd{margin:0;color:var(--text)}
    .readblock{white-space:pre-wrap;line-height:1.7;font-size:13px;color:#2b3c56;background:#fbfcfe;border:1px solid var(--line);border-radius:12px;padding:14px 16px}

    .subcard{border:1px solid var(--line);border-radius:13px;padding:18px 20px;margin-top:18px;background:#fff}
    .subcard > h4{margin:0 0 4px;font-size:13px;color:var(--navy)}
    .subcard > p.s{margin:0 0 12px;font-size:11.5px;color:var(--muted);line-height:1.55}
    .legacy-tag{font-size:9px;font-weight:800;letter-spacing:.4px;color:var(--muted);border:1px solid var(--line);border-radius:999px;padding:2px 6px;text-transform:uppercase;margin-inline-start:6px}
    details.advanced{margin-top:4px;border:1px solid var(--line);border-radius:13px;background:#fbfcfe}
    details.advanced > summary{cursor:pointer;padding:13px 18px;font-weight:700;font-size:11.5px;color:var(--muted);font-family:"Montserrat",sans-serif;list-style:none;letter-spacing:.2px}
    details.advanced > summary::-webkit-details-marker{display:none}
    details.advanced > summary::before{content:"▸  ";color:#a3adbf}
    details.advanced[open] > summary::before{content:"▾  "}
    details.advanced[open] > summary{color:var(--navy);border-bottom:1px solid var(--line)}
    .advanced-body{padding:16px 18px}
    .btnrow{display:flex;flex-wrap:wrap;gap:9px;margin-top:12px}
    .statusline{margin-top:12px;padding:10px 13px;border-radius:11px;background:#fbfcfe;border:1px solid var(--line);font-size:12px}
    .statusOk{color:#0f8a57;font-weight:700}.statusErr{color:#c0392f;font-weight:700}.muted{color:var(--muted)}
    pre.dbg{white-space:pre-wrap;font-size:11px;color:#5a6884;max-height:300px;overflow:auto;margin:10px 0 0;background:#fbfcfe;border:1px solid var(--line);border-radius:10px;padding:11px}
    .empty{color:var(--muted);font-size:12.5px;padding:16px;text-align:center;border:1px dashed var(--line);border-radius:12px}
    .emptyCTA{text-align:center;padding:28px 16px;border:1px dashed var(--line);border-radius:13px;background:#fbfcfe}
    .emptyCTA p{color:var(--muted);font-size:13px;margin:0 0 14px}

    /* ===== next-steps / project actions ===== */
    .actions-block{border:1px solid var(--line);border-radius:13px;padding:18px 20px;background:#fff}
    .actions-block h4{margin:0 0 4px;font-size:13px;color:var(--navy)}
    .actions-block p.s{margin:0 0 14px;font-size:11.5px;color:var(--muted)}
    .actions-primary{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
    .actions-more{margin-top:12px;border-top:1px solid var(--line);padding-top:12px}
    .actions-more summary{cursor:pointer;list-style:none;font-size:11px;font-weight:800;color:var(--muted);letter-spacing:.3px;text-transform:uppercase}
    .actions-more summary::-webkit-details-marker{display:none}
    .actions-more summary::before{content:"▸  "}
    .actions-more[open] summary::before{content:"▾  "}
    .done-tag{display:inline-flex;align-items:center;gap:6px;font-size:11.5px;font-weight:800;color:#0a7c53}

    /* ===== blueprint accordion ===== */
    .acc{border:1px solid var(--line);border-radius:12px;margin-top:10px;background:#fff;overflow:hidden}
    .acc > summary{cursor:pointer;list-style:none;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px 15px;font-family:"Montserrat",sans-serif;font-weight:700;font-size:12.5px;color:var(--navy)}
    .acc > summary::-webkit-details-marker{display:none}
    .acc > summary::after{content:"+";color:var(--muted);font-weight:700;font-size:15px}
    .acc[open] > summary::after{content:"–"}
    .acc[open] > summary{border-bottom:1px solid var(--line)}
    .acc-body{padding:13px 15px}
    .acc-copy{border:1px solid var(--line);background:#fff;color:var(--muted);border-radius:7px;padding:3px 8px;font-size:10px;font-weight:800;cursor:pointer;margin-inline-start:auto}
    .bp-content{font-size:12.7px;color:#33455e;line-height:1.75;white-space:pre-wrap}
    .bp-list{margin:6px 0 0;padding-inline-start:17px}
    .bp-list li{margin-bottom:5px;font-size:12.5px;line-height:1.65}
    .bp-tablewrap{overflow-x:auto}
    .bp-table{width:100%;border-collapse:collapse;margin-top:6px;font-size:11.5px}
    .bp-table th{background:var(--navy);color:#fff;text-align:start;padding:7px 9px;font-weight:800}
    .bp-table td{padding:7px 9px;border-bottom:1px solid var(--line);vertical-align:top}
    .mermaid-box{margin-top:10px;background:#fbfdff;border:1px solid var(--line);border-radius:12px;padding:12px;overflow-x:auto}
    .match-item{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 13px;border:1px solid var(--line);border-radius:11px;font-size:12.5px;margin-top:8px;background:#fff}
    .match-pct{font-weight:900;color:var(--navy)}

    /* ===== Luma copilot panel ===== */
    .luma{position:sticky;top:98px;height:calc(100vh - 122px);display:flex;flex-direction:column;background:var(--panel);border:1px solid var(--line);border-radius:18px;box-shadow:var(--shadow-md);overflow:hidden}
    .luma-head{display:flex;align-items:center;gap:11px;padding:15px 17px;border-bottom:1px solid var(--line)}
    .luma-mark{width:34px;height:34px;border-radius:10px;flex:0 0 auto;display:grid;place-items:center;background:linear-gradient(140deg,var(--navy),#20548f);color:var(--yellow);font-family:"Montserrat",sans-serif;font-weight:800;font-size:16px}
    .luma-head .t{font-family:"Montserrat",sans-serif;font-weight:800;color:var(--navy);font-size:14.5px;line-height:1.1}
    .luma-head .s{font-size:10.5px;color:var(--muted);margin-top:2px}
    .luma-head .grow{flex:1}
    .pill{font-size:10px;font-weight:800;padding:4px 10px;border-radius:999px;border:1px solid var(--line);color:var(--muted);white-space:nowrap;letter-spacing:.2px}
    .pill.run{color:#8a5a12;background:rgba(224,145,47,.1);border-color:rgba(224,145,47,.26)}
    .pill.ready{color:#0a7c53;background:rgba(18,165,110,.1);border-color:rgba(18,165,110,.24)}
    .pill.fail{color:#a83a33;background:rgba(224,82,74,.1);border-color:rgba(224,82,74,.24)}
    .luma-close{display:none;border:1px solid var(--line);background:#fff;border-radius:8px;width:30px;height:30px;cursor:pointer;font-size:15px;color:var(--muted)}

    /* single progress component */
    .progress-card{margin:13px 15px 4px;padding:14px 15px;border:1px solid var(--line);border-radius:13px;background:linear-gradient(180deg,#fbfcff,#f7f9fe)}
    .progress-card[hidden]{display:none}
    .progress-card .pc-title{font-family:"Montserrat",sans-serif;font-weight:700;font-size:12.5px;color:var(--navy)}
    .progress-card .pc-row{display:flex;align-items:center;gap:10px;margin-top:9px}
    .pbar{flex:1;height:7px;border-radius:999px;background:#e9eef7;overflow:hidden}
    .pbar > i{display:block;height:100%;background:linear-gradient(90deg,var(--navy),var(--gold));border-radius:999px;transition:width .35s ease}
    .pc-count{font-family:"Montserrat",sans-serif;font-weight:800;font-size:11.5px;color:var(--navy);white-space:nowrap}
    .pc-foot{margin-top:9px;display:flex;align-items:center;justify-content:space-between;gap:8px}
    .pc-state{font-size:11px;color:var(--muted)}
    .progress-card.done{background:linear-gradient(180deg,#f3fbf7,#eef9f3);border-color:rgba(18,165,110,.28)}
    .progress-card.done .pc-state{color:#0a7c53;font-weight:700}
    .agents-toggle{border:0;background:transparent;font-size:10px;font-weight:800;color:var(--muted);cursor:pointer;letter-spacing:.3px}
    .agent-grid{display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-top:10px}
    .agent-grid[hidden]{display:none}
    .agent-card{border:1px solid var(--line);border-radius:9px;padding:7px 8px;display:flex;align-items:center;gap:7px;background:#fff}
    .agent-dot{width:19px;height:19px;border-radius:50%;flex:0 0 auto;display:grid;place-items:center;font-weight:900;color:#fff;font-size:9px;background:#c3cede}
    .agent-card.running .agent-dot{background:var(--orange);animation:pulse 1.1s infinite}
    .agent-card.completed .agent-dot{background:var(--green)}
    .agent-card.failed .agent-dot{background:var(--red)}
    @keyframes pulse{0%{opacity:.5}50%{opacity:1}100%{opacity:.5}}
    .agent-title{font-weight:700;font-size:10px;color:var(--navy);line-height:1.25}
    .agent-status{font-size:9px;color:var(--muted);text-transform:capitalize}
    #btnRetryLuma{margin-top:10px}

    /* Finalize & Publish — progress modal (reuses .progress-card visual language) */
    .publish-scrim{position:fixed;inset:0;background:rgba(9,25,50,.46);z-index:10000;display:none;align-items:center;justify-content:center;padding:20px}
    .publish-scrim.show{display:flex}
    .publish-modal{width:100%;max-width:440px;max-height:92vh;overflow:auto;background:var(--panel);border:1px solid var(--line);border-radius:16px;box-shadow:var(--shadow-md);animation:pubIn .18s ease}
    @keyframes pubIn{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}
    .pub-head{display:flex;align-items:center;gap:11px;padding:16px 17px;border-bottom:1px solid var(--line)}
    .pub-head .luma-mark{width:34px;height:34px;border-radius:10px;flex:0 0 auto;display:grid;place-items:center;background:linear-gradient(140deg,var(--navy),#20548f);color:var(--yellow);font-family:"Montserrat",sans-serif;font-weight:800;font-size:16px}
    .pub-head .pm-title{font-family:"Montserrat",sans-serif;font-weight:800;color:var(--navy);font-size:14px;line-height:1.15}
    .pub-head .pm-sub{font-size:11.5px;color:var(--muted);margin-top:2px}
    .publish-modal .progress-card{margin:15px 17px}
    .pbar{position:relative}
    .pbar.busy::after{content:"";position:absolute;inset:0;background:linear-gradient(90deg,transparent,rgba(239,158,60,.6),transparent);animation:pubShimmer 1.15s linear infinite}
    @keyframes pubShimmer{0%{transform:translateX(-100%)}100%{transform:translateX(100%)}}
    .pub-steps{list-style:none;margin:11px 0 0;padding:0;display:flex;flex-direction:column;gap:7px}
    .pub-steps li{display:flex;align-items:center;gap:9px;font-size:11.5px;color:var(--muted)}
    .pub-steps li .st-ic{width:17px;height:17px;border-radius:50%;flex:0 0 auto;display:grid;place-items:center;font-size:9px;font-weight:900;color:#fff;background:#c3cede}
    .pub-steps li.active{color:var(--navy);font-weight:700}
    .pub-steps li.active .st-ic{background:var(--orange);animation:pulse 1.1s infinite}
    .pub-steps li.done .st-ic{background:var(--green)}
    .pub-steps li.error .st-ic{background:var(--red)}
    .pub-steps li .st-note{color:var(--muted);font-weight:400;font-size:10.5px}
    .pub-err{margin:0 17px;padding:9px 11px;border:1px solid rgba(224,82,74,.28);background:rgba(224,82,74,.08);border-radius:10px;color:#a83a33;font-size:11.5px;font-weight:600;word-break:break-word}
    .pub-err[hidden]{display:none}
    .pub-note{margin:13px 17px 0;padding:10px 12px;border:1px solid rgba(18,165,110,.28);background:rgba(18,165,110,.08);border-radius:10px;color:#0a7c53;font-size:11.5px;font-weight:600;line-height:1.45}
    .pub-note[hidden]{display:none}
    .pub-actions{display:flex;justify-content:flex-end;gap:8px;padding:14px 17px 16px}
    .pub-actions[hidden]{display:none}

    /* activity timeline (system events, secondary) */
    .timeline{margin:6px 15px 0;border-top:1px solid var(--line);padding-top:9px}
    .timeline[hidden]{display:none}
    .timeline .tl-h{font-size:9.5px;font-weight:800;letter-spacing:.5px;color:#9aa6ba;text-transform:uppercase;margin-bottom:5px}
    .timeline .tl-i{display:flex;align-items:flex-start;gap:7px;font-size:11px;color:var(--muted);padding:2px 0;line-height:1.45}
    .timeline .tl-i .tk{color:var(--green);font-weight:800;flex:0 0 auto}

    /* chat */
    .chat-log{flex:1;overflow-y:auto;padding:16px 16px 8px;display:flex;flex-direction:column;gap:12px}
    .chat-log::-webkit-scrollbar{width:8px}
    .chat-log::-webkit-scrollbar-thumb{background:#dbe3ef;border-radius:8px}
    .msg{max-width:92%;padding:11px 14px;border-radius:15px;font-size:13px;line-height:1.62;white-space:normal;word-wrap:break-word;overflow-wrap:anywhere}
    .msg.luma{align-self:flex-start;background:#fff;border:1px solid var(--line);border-bottom-left-radius:5px;color:#28374d;box-shadow:var(--shadow-sm)}
    .msg.user{align-self:flex-end;background:var(--navy);color:#fff;border-bottom-right-radius:5px}
    .msg .mt{font-family:"Montserrat",sans-serif;font-weight:800;color:var(--navy);display:flex;align-items:center;gap:6px;margin-bottom:5px;font-size:11px}
    .msg .mt::before{content:"";width:14px;height:14px;border-radius:4px;background:linear-gradient(140deg,var(--navy),#20548f);flex:0 0 auto}
    .msg b{color:var(--navy)}
    .msg.user b{color:#fff}
    .chips{display:flex;flex-wrap:wrap;gap:7px;margin-top:10px}
    .chipbtn{border:1px solid var(--line);background:#fff;border-radius:999px;padding:6px 12px;font-size:11.5px;font-weight:700;color:var(--navy);cursor:pointer;font-family:"Montserrat",sans-serif;transition:.14s}
    .chipbtn:hover{border-color:var(--gold);background:#fffdf6}

    /* chat empty state */
    .chat-empty{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:24px 22px;gap:6px}
    .chat-empty[hidden]{display:none}
    .chat-empty .ce-mark{width:44px;height:44px;border-radius:13px;display:grid;place-items:center;background:linear-gradient(140deg,var(--navy),#20548f);color:var(--yellow);font-family:"Montserrat",sans-serif;font-weight:800;font-size:20px;margin-bottom:6px}
    .chat-empty h3{margin:0;font-size:15px;color:var(--navy)}
    .chat-empty p{margin:0;font-size:12px;color:var(--muted);line-height:1.55;max-width:34ch}
    .chat-empty .ce-actions{display:flex;flex-wrap:wrap;gap:7px;justify-content:center;margin-top:12px}

    /* composer */
    .composer{border-top:1px solid var(--line);padding:12px 14px 14px}
    .composer .cbox{display:flex;gap:8px;align-items:flex-end;border:1px solid var(--line);border-radius:15px;padding:8px 8px 8px 13px;background:#fff;transition:.15s}
    .composer .cbox:focus-within{border-color:rgba(10,46,93,.42);box-shadow:0 0 0 3px rgba(10,46,93,.08)}
    .composer textarea{flex:1;border:0;padding:5px 0;font-family:inherit;font-size:13px;line-height:1.5;resize:none;max-height:150px;outline:none;background:transparent;color:var(--text)}
    .composer .send{flex:0 0 auto;width:34px;height:34px;border-radius:11px;border:0;background:var(--navy);color:#fff;font-size:15px;cursor:pointer;display:grid;place-items:center;transition:.14s}
    .composer .send:hover{background:var(--navyHover)}
    .composer .chint{font-size:10px;color:#9aa6ba;margin-top:6px;text-align:center}

    .luma-fab{position:fixed;right:16px;bottom:16px;z-index:9998;display:none;align-items:center;gap:8px;border:0;border-radius:999px;padding:12px 18px;background:var(--navy);color:#fff;font-family:"Montserrat",sans-serif;font-weight:800;font-size:12.5px;cursor:pointer;box-shadow:0 14px 30px -8px rgba(10,46,93,.5)}
    .luma-fab .m{width:19px;height:19px;border-radius:6px;display:grid;place-items:center;background:rgba(255,255,255,.16);color:var(--yellow);font-size:10px}
    .luma-scrim{position:fixed;inset:0;background:rgba(9,25,50,.4);z-index:9998;display:none}
    .luma-scrim.show{display:block}

    @media(max-width:1240px){ .p3-grid{grid-template-columns:minmax(0,1.7fr) minmax(360px,1fr)} }
    @media(max-width:1060px){
      .p3-grid{grid-template-columns:minmax(0,1fr);padding-bottom:112px}
      .luma{position:fixed;top:0;right:0;height:100vh;width:min(440px,94vw);border-radius:0;transform:translateX(101%);transition:transform .27s ease;z-index:9999}
      .luma.open{transform:none}
      .luma-close{display:block}
      .luma-fab{display:inline-flex}
    }
    @media(max-width:600px){
      .p3-topbar{padding:16px 16px 0}.p3-topbar h1{font-size:19px}
      .p3-grid{padding:14px 16px 112px}
      .compose,.tabpane{padding:20px 16px}
      .grid2{grid-template-columns:1fr}
      .luma{width:100vw;height:92vh;top:auto;bottom:0;border-radius:18px 18px 0 0;transform:translateY(101%)}
      .luma.open{transform:none}
      .agent-grid{grid-template-columns:1fr}
    }
    .lang-dropdown{position:relative;display:inline-flex;align-items:center;justify-content:center}
    .lang-switch{position:relative;width:86px;height:46px;border-radius:999px;background:linear-gradient(180deg,#f4f6fa 0%,#e9edf3 100%);border:1px solid rgba(8,42,94,.10);box-shadow:inset 0 2px 4px rgba(255,255,255,.75),0 8px 18px rgba(15,23,42,.06);display:flex;align-items:center;justify-content:space-between;padding:5px;overflow:hidden;direction:ltr}
    .lang-switch-thumb{position:absolute;top:5px;left:5px;width:36px;height:36px;border-radius:50%;background:#082A5E;box-shadow:0 8px 18px rgba(8,42,94,.28),inset 0 1px 0 rgba(255,255,255,.20);transition:left .28s ease;z-index:1}
    .lang-switch.is-ar .lang-switch-thumb{left:45px}
    .lang-option{position:relative;z-index:2;width:36px;height:36px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-family:"Montserrat",sans-serif;font-size:14px;font-weight:800;letter-spacing:.2px;color:rgba(8,42,94,.42);transition:color .22s ease,transform .18s ease}
    .lang-option:hover{transform:scale(1.04)}
    .lang-option.active{color:#fff}
    body{direction:ltr}
  </style>
  <!-- Phone header layout (see the file's header comment). -->
  <link rel="stylesheet" href="assets/css/mobile-header.css">
</head>

<body>
  <header class="nav-wrap" id="navWrap">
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
      <ul class="nav-links">
        <li><a href="company.php" data-i18n="back">Back</a></li>
        <li><a href="company_chat.php" data-i18n="nav_our_chat">Our Chat</a></li>
        <li><a href="company_dashboard.php" data-i18n="profile">Profile</a></li>
      </ul>
      <img src="uploads/MONKEY.png" class="nav-monkey" alt="QOYN" onerror="this.style.display='none'">
    </nav>
  </header>
  <div class="qoyn-header-spacer"></div>

  <!-- ===== project header ===== -->
  <div class="p3-topbar">
    <div class="titleblock">
      <h1 id="projTitle">Phase 3</h1>
      <div class="p3-meta" id="projMeta">
        <span id="projMetaText"></span>
        <div class="p3-chips" id="projChips"></div>
      </div>
    </div>
    <div class="actions">
      <select class="selctrl" id="projectSelector" aria-label="Switch project">
        <option value="" data-i18n="company_phase3_new_project_option">+ New project</option>
      </select>
      <button class="btn" type="button" id="btnNewProject" data-i18n="company_phase3_new_project_btn">+ New Project</button>
    </div>
  </div>

  <div class="p3-grid">

    <!-- ================= LEFT / MAIN ================= -->
    <main class="p3-main">

      <!-- ---- compose view (new project / edit brief) ---- -->
      <section class="card compose" id="composeView">
        <h2 id="composeHeading">Start a new capstone project</h2>
        <p class="lead" data-i18n="company_phase3_compose_lead">Give QOYN the business problem in your own words. QOYN's 11 agents turn it into a full structured Blueprint &mdash; requirements, architecture, tasks, milestones, skills and deliverables. You don't fill any of that in yourself.</p>

        <label class="flabel" for="capTitle" data-i18n="company_phase3_project_title_label">Project title</label>
        <input class="field" id="capTitle" placeholder="e.g. Campus Bike Sharing Platform" data-i18n-placeholder="company_phase3_project_title_placeholder"/>

        <label class="flabel" for="capDesc" data-i18n="company_phase3_business_problem_label">Business problem / project description</label>
        <textarea class="field big" id="capDesc" placeholder="Describe the problem you want solved, who it's for, and what a good solution looks like. Plain language is fine &mdash; e.g. &quot;Students waste time walking between campuses. We want an app to reserve and unlock shared bikes, billed by the minute, with a maintenance dashboard for our facilities team.&quot;" data-i18n-placeholder="company_phase3_business_problem_placeholder"></textarea>

        <details class="extra">
          <summary data-i18n="company_phase3_optional_context_summary">+ Optional context (objective, users, constraints, existing systems, tech, deadline)</summary>
          <div class="grid2">
            <div><label class="flabel" for="lBizObj" data-i18n="company_phase3_biz_objective_label">Business objective</label><textarea class="field" id="lBizObj" rows="2"></textarea></div>
            <div><label class="flabel" for="lTargetUsers" data-i18n="company_phase3_target_users_label">Target users</label><textarea class="field" id="lTargetUsers" rows="2"></textarea></div>
            <div><label class="flabel" for="lConstraints" data-i18n="company_phase3_constraints_label">Constraints</label><textarea class="field" id="lConstraints" rows="2"></textarea></div>
            <div><label class="flabel" for="lExistingSystems" data-i18n="company_phase3_existing_systems_label">Existing systems / integrations</label><textarea class="field" id="lExistingSystems" rows="2"></textarea></div>
            <div><label class="flabel" for="lPreferredTech" data-i18n="company_phase3_preferred_tech_label">Preferred technologies</label><input class="field" id="lPreferredTech"/></div>
            <div><label class="flabel" for="lDeadline" data-i18n="company_phase3_deadline_label">Deadline (planning only)</label><input class="field" id="lDeadline" placeholder="e.g. 2026-12-01" data-i18n-placeholder="company_phase3_deadline_placeholder"/></div>
          </div>
        </details>

        <label class="flabel" data-i18n="company_phase3_source_material_label">Supporting source material (optional &mdash; PDF / DOCX / TXT)</label>
        <div class="drop" id="fileDrop" data-i18n="company_phase3_file_drop_text">Click to choose a file, or drag one here</div>
        <input type="file" id="fileInput" accept=".pdf,.docx,.txt" style="display:none"/>
        <div class="srclist" id="sourceList"></div>

        <div class="composeActions">
          <button class="btn gold" type="button" id="btnAnalyzeLuma" data-i18n="company_phase3_start_with_qoyn_btn">Start with QOYN</button>
          <button class="btn ghost small" type="button" id="btnSavePhase3" data-i18n="company_phase3_save_draft_btn">Save draft</button>
          <span class="hint" id="phase3Msg" data-i18n="company_phase3_ready_status">Ready.</span>
        </div>
      </section>

      <!-- ---- workspace view (tabs) ---- -->
      <section class="card" id="workspaceView" hidden>
        <div class="tabbar" id="tabbar">
          <div class="tabgroup" data-group="build">
            <span class="tabgroup-label" data-i18n="company_phase3_tab_build_label">Build</span>
            <button class="tab active" data-tab="overview" type="button" data-i18n="company_phase3_tab_overview">Overview</button>
            <button class="tab" data-tab="requirements" type="button" hidden data-i18n="company_phase3_tab_requirements">Requirements</button>
            <button class="tab" data-tab="architecture" type="button" hidden data-i18n="company_phase3_tab_architecture">Architecture</button>
          </div>
          <div class="tabgroup" data-group="execute">
            <span class="tabgroup-label" data-i18n="company_phase3_tab_execute_label">Execute</span>
            <button class="tab" data-tab="tasks" type="button" data-i18n="company_phase3_tab_tasks">Tasks</button>
            <button class="tab" data-tab="milestones" type="button" hidden data-i18n="company_phase3_tab_milestones">Milestones</button>
            <button class="tab" data-tab="skills" type="button" hidden data-i18n="company_phase3_tab_skills">Skills</button>
          </div>
          <div class="tabgroup" data-group="deliver">
            <span class="tabgroup-label" data-i18n="company_phase3_tab_deliver_label">Deliver</span>
            <button class="tab" data-tab="deliverables" type="button" hidden data-i18n="company_phase3_tab_deliverables">Deliverables</button>
            <button class="tab" data-tab="matching" type="button" hidden data-i18n="company_phase3_tab_matching">Matching</button>
          </div>
        </div>

        <!-- Overview -->
        <div class="tabpane" data-tab="overview">
          <h3 class="pane-head" data-i18n="company_phase3_tab_overview">Overview</h3>
          <p class="pane-sub" data-i18n="company_phase3_overview_pane_sub">What QOYN understood, at a glance. Open a tab for the detail.</p>
          <div class="tiles" id="ovTiles" hidden></div>
          <dl class="kv" id="ovDetails"></dl>
          <div id="ovBrief"></div>
          <div class="srclist" id="ovSources" style="margin-top:12px"></div>
          <div id="ovBlueprint" style="margin-top:18px"></div>
          <div class="emptyCTA" id="ovRunCTA" hidden>
            <p data-i18n="company_phase3_no_analysis_yet">QOYN hasn't analyzed this project yet.</p>
            <button class="btn gold" type="button" id="btnRunFromOverview" data-i18n="company_phase3_start_with_qoyn_btn">Start with QOYN</button>
          </div>
        </div>

        <!-- Requirements -->
        <div class="tabpane" data-tab="requirements" hidden>
          <h3 class="pane-head" data-i18n="company_phase3_tab_requirements">Requirements</h3>
          <p class="pane-sub" data-i18n="company_phase3_requirements_pane_sub">Functional and non-functional requirements, actors and user journeys &mdash; derived by QOYN from your description.</p>
          <div id="paneRequirements"></div>
        </div>

        <!-- Architecture -->
        <div class="tabpane" data-tab="architecture" hidden>
          <h3 class="pane-head" data-i18n="company_phase3_tab_architecture">Architecture</h3>
          <p class="pane-sub" data-i18n="company_phase3_architecture_pane_sub">System architecture, database design, API specification, UI/UX, security, AI layer and testing approach.</p>
          <div id="paneArchitecture"></div>
        </div>

        <!-- Tasks -->
        <div class="tabpane" data-tab="tasks" hidden>
          <h3 class="pane-head" data-i18n="company_phase3_tab_tasks">Tasks</h3>
          <p class="pane-sub" data-i18n="company_phase3_tasks_pane_sub">Student task breakdown and team roles from the Blueprint, plus specification review &amp; approval.</p>
          <div id="paneTasks"></div>

          <div class="subcard" id="approvalCard">
            <h4 data-i18n="company_phase3_approval_title">Specification review &amp; approval</h4>
            <p class="s" data-i18n="company_phase3_approval_desc">Auto Assign Students is blocked until the generated specification is approved &mdash; works for a QOYN-converted or a legacy-analyzed project.</p>
            <div class="btnrow">
              <button class="btn secondary small" type="button" id="btnLoadReview" data-i18n="company_phase3_load_review_btn">Load specification for review</button>
              <button class="btn secondary small" type="button" id="btnApproveSpec" data-i18n="company_phase3_approve_spec_btn">Approve specification</button>
            </div>
            <div class="statusline">
              <span id="reviewMsg" class="muted" data-i18n="company_phase3_ready_status">Ready.</span>
              <div style="margin-top:5px"><span data-i18n="company_phase3_approval_status_prefix">Approval status: </span><b id="approvalStatusLabel" data-i18n="company_phase3_status_unknown">unknown</b></div>
              <pre id="reviewOut" class="dbg"></pre>
            </div>
          </div>
        </div>

        <!-- Milestones -->
        <div class="tabpane" data-tab="milestones" hidden>
          <h3 class="pane-head" data-i18n="company_phase3_tab_milestones">Milestones</h3>
          <p class="pane-sub" data-i18n="company_phase3_milestones_pane_sub">QOYN's phased project plan with dependencies and exit criteria.</p>
          <div id="paneMilestones"></div>
        </div>

        <!-- Skills -->
        <div class="tabpane" data-tab="skills" hidden>
          <h3 class="pane-head" data-i18n="company_phase3_tab_skills">Skills</h3>
          <p class="pane-sub" data-i18n="company_phase3_skills_pane_sub">Weighted skill matrix used to match students to this project.</p>
          <div id="paneSkills"></div>
        </div>

        <!-- Deliverables -->
        <div class="tabpane" data-tab="deliverables" hidden>
          <h3 class="pane-head" data-i18n="company_phase3_tab_deliverables">Deliverables</h3>
          <p class="pane-sub" data-i18n="company_phase3_deliverables_pane_sub">Expected deliverables, definition of done, and risks with mitigations.</p>
          <div id="paneDeliverables"></div>
        </div>

        <!-- Matching -->
        <div class="tabpane" data-tab="matching" hidden>
          <h3 class="pane-head" data-i18n="company_phase3_next_steps_head">Next steps</h3>
          <p class="pane-sub" data-i18n="company_phase3_next_steps_sub">Take the Blueprint into an assignable QOYN project, then match students.</p>

          <div class="actions-block">
            <h4 id="actionsHeading" data-i18n="company_phase3_convert_heading">Convert this Blueprint to a QOYN project</h4>
            <p class="s" id="actionsSub" data-i18n="company_phase3_convert_sub">This creates the milestones, tasks and skills students can be assigned to.</p>
            <div class="actions-primary">
              <button class="btn gold" type="button" id="btnConvertQoyn" data-i18n="company_phase3_convert_btn">Convert to QOYN</button>
              <span class="done-tag" id="convertedTag" hidden data-i18n="company_phase3_converted_tag">&#10003; Converted to QOYN</span>
              <button class="btn secondary" type="button" id="btnExportPdf" data-i18n="company_phase3_export_pdf_btn">Export PDF</button>
            </div>
            <div class="statusline muted" id="conversionSummary" hidden></div>
            <details class="actions-more" id="actionsMore">
              <summary data-i18n="company_phase3_more_actions_summary">More actions</summary>
              <div class="btnrow">
                <button class="btn secondary small" type="button" id="btnCopyBlueprint" data-i18n="company_phase3_copy_blueprint_btn">Copy full Blueprint</button>
                <button class="btn secondary small" type="button" id="btnMatchPhase3" data-i18n="company_phase3_auto_assign_btn">Auto Assign Students</button>
                <button class="btn secondary small" type="button" id="btnFinalizePhase3" data-i18n="company_phase3_finalize_publish_btn">Finalize &amp; Publish</button>
                <button class="btn danger small" type="button" id="btnResetPhase3Students" data-i18n="company_phase3_reset_students_btn">Reset Student Phase 3</button>
              </div>
              <div class="statusline muted" id="resetStudentsMsg" hidden></div>
            </details>
          </div>

          <div id="matchList" style="margin-top:16px"></div>
        </div>
      </section>

      <!-- ---- secondary: legacy / advanced tools (collapsed, out of the main flow) ---- -->
      <details class="advanced" id="advancedTools">
        <summary data-i18n="company_phase3_advanced_summary">Advanced &amp; legacy tools</summary>
        <div class="advanced-body">
          <div class="subcard">
            <h4><span data-i18n="company_phase3_legacy_analysis_title">Legacy analysis</span> <span class="legacy-tag" data-i18n="company_phase3_legacy_tag">original Phase 3</span></h4>
            <p class="s" data-i18n="company_phase3_legacy_analysis_desc" data-i18n-html="true">Single-shot AI Architect &mdash; generates a specification in one pass (the original Phase 3 behaviour). Running it resets the approval state. For the full multi-agent Blueprint, use <b>Start with QOYN</b>.</p>
            <div class="btnrow">
              <button class="btn secondary small" type="button" id="btnAnalyzePhase3" data-i18n="company_phase3_run_legacy_btn">Run legacy AI analysis</button>
            </div>
            <div class="statusline muted" id="legacyAnalysisMsg" hidden></div>
          </div>

          <div class="subcard">
            <h4><span data-i18n="company_phase3_opp_req_title">Opportunity requirements &amp; criteria</span> <span class="legacy-tag" data-i18n="company_phase3_advanced_tag">advanced</span></h4>
            <p class="s" data-i18n="company_phase3_opp_req_desc">Structured requirements/skills and company-authored acceptance criteria for a company Opportunity &mdash; used by the legacy AI Architect and grading. Independent of this project.</p>
            <label class="flabel" for="oppId" data-i18n="company_phase3_opp_id_label">Opportunity ID</label>
            <input class="field" id="oppId" placeholder="e.g. 4" data-i18n-placeholder="company_phase3_opp_id_placeholder"/>
            <label class="flabel" for="oppSkills" data-i18n="company_phase3_opp_skills_label">Required skills (comma-separated)</label>
            <textarea class="field" id="oppSkills" rows="2"></textarea>
            <div class="btnrow">
              <button class="btn secondary small" type="button" id="btnSaveOppSkills" data-i18n="company_phase3_save_skills_btn">Save skills</button>
              <button class="btn secondary small" type="button" id="btnLoadOppSkills" data-i18n="company_phase3_load_skills_btn">Load skills</button>
            </div>
            <label class="flabel" for="oppCriteria" data-i18n="company_phase3_opp_criteria_label">Acceptance / evaluation criteria (one per line)</label>
            <textarea class="field" id="oppCriteria" rows="4"></textarea>
            <div class="btnrow">
              <button class="btn secondary small" type="button" id="btnSaveOppCriteria" data-i18n="company_phase3_save_criteria_btn">Save criteria</button>
              <button class="btn secondary small" type="button" id="btnLoadOppCriteria" data-i18n="company_phase3_load_criteria_btn">Load criteria</button>
              <button class="btn secondary small" type="button" id="btnRunOppAnalysis" data-i18n="company_phase3_run_opp_analysis_btn">Run AI opportunity analysis</button>
            </div>
            <div class="statusline muted" id="oppMsg" data-i18n="company_phase3_ready_status">Ready.</div>
            <pre id="oppAnalysisOut" class="dbg"></pre>
          </div>
        </div>
      </details>

    </main>

    <!-- ================= RIGHT / QOYN COPILOT ================= -->
    <aside class="luma" id="lumaPanel">
      <div class="luma-head">
        <div class="luma-mark">Q</div>
        <div>
          <div class="t">QOYN</div>
          <div class="s" data-i18n="company_phase3_ai_copilot">AI Project Copilot</div>
        </div>
        <div class="grow"></div>
        <span class="pill" id="lumaPill">Idle</span>
        <button class="luma-close" id="lumaClose" type="button" aria-label="Close">&times;</button>
      </div>

      <!-- single progress component -->
      <div class="progress-card" id="runStrip" hidden>
        <div class="pc-title" id="runStripLabel" data-i18n="company_phase3_analyzing_project">QOYN is analyzing your project</div>
        <div class="pc-row">
          <div class="pbar"><i id="runStripBar" style="width:0%"></i></div>
          <span class="pc-count" id="runStripCount">0 / 11</span>
        </div>
        <div class="pc-foot">
          <span class="pc-state" id="runStripState" data-i18n="company_phase3_working_through_agents">Working through 11 agents…</span>
          <button class="agents-toggle" id="agentsToggle" type="button">Show agents</button>
        </div>
        <div class="agent-grid" id="agentGrid" hidden></div>
        <button class="btn secondary small" type="button" id="btnRetryLuma" style="display:none" data-i18n="company_phase3_retry_failed_agent">Retry failed agent</button>
      </div>

      <!-- activity timeline (system events, secondary) -->
      <div class="timeline" id="lumaTimeline" hidden>
        <div class="tl-h" data-i18n="company_phase3_activity_label">Activity</div>
        <div id="lumaTimelineList"></div>
      </div>

      <!-- chat empty / idle state -->
      <div class="chat-empty" id="chatEmpty" hidden>
        <div class="ce-mark">Q</div>
        <h3 data-i18n="company_phase3_chat_empty_title">Tell QOYN what you want to build</h3>
        <p data-i18n="company_phase3_chat_empty_desc">Describe a business problem, refine the project, or ask what to do next.</p>
        <div class="ce-actions" id="chatEmptyActions"></div>
      </div>

      <div class="chat-log" id="chatLog" hidden></div>

      <div class="composer">
        <div class="cbox">
          <textarea id="lumaInput" rows="1" placeholder="Message QOYN&hellip;" data-i18n-placeholder="company_phase3_message_qoyn_placeholder"></textarea>
          <button class="send" id="lumaSend" type="button" aria-label="Send">&#8593;</button>
        </div>
        <div class="chint" data-i18n="company_phase3_chint">QOYN turns your description into a structured project. Enter to send, Shift+Enter for a new line.</div>
      </div>
    </aside>
  </div>

  <button class="luma-fab" id="lumaFab" type="button"><span class="m">Q</span> <span data-i18n="company_phase3_ask_qoyn_fab">Ask QOYN</span></button>
  <div class="luma-scrim" id="lumaScrim"></div>

  <!-- Finalize & Publish — progress modal -->
  <div class="publish-scrim" id="publishScrim" role="dialog" aria-modal="true" aria-labelledby="pubModalTitle" aria-live="polite">
    <div class="publish-modal">
      <div class="pub-head">
        <div class="luma-mark">Q</div>
        <div>
          <div class="pm-title" id="pubModalTitle" data-i18n="company_phase3_publishing_title">Publishing project</div>
          <div class="pm-sub" id="pubModalSub" data-i18n="company_phase3_publishing_sub">Making this project available to students&hellip;</div>
        </div>
      </div>
      <div class="progress-card" id="pubProgressCard">
        <div class="pc-title" id="pubStepLabel" data-i18n="company_phase3_preparing_project">Preparing project&hellip;</div>
        <div class="pc-row">
          <div class="pbar" id="pubBar"><i id="pubBarFill" style="width:0%"></i></div>
          <span class="pc-count" id="pubStepCount">Step 1 / 4</span>
        </div>
        <div class="pc-foot"><span class="pc-state" id="pubStateText">0%</span></div>
        <ol class="pub-steps" id="pubStepsList"></ol>
      </div>
      <div class="pub-err" id="pubErrBox" hidden></div>
      <div class="pub-note" id="pubSuccessNote" hidden></div>
      <div class="pub-actions" id="pubActions" hidden>
        <button class="btn secondary small" type="button" id="btnPublishRetry" data-i18n="company_phase3_retry_btn">Retry</button>
        <button class="btn secondary small" type="button" id="btnPublishClose" data-i18n="close">Close</button>
      </div>
    </div>
  </div>

<script>
  (function () {
    const navWrap = document.getElementById("navWrap");
    function upd(){ navWrap.classList.toggle("scrolled", (window.scrollY||document.documentElement.scrollTop) > 10); }
    window.addEventListener("scroll", upd, { passive:true }); upd();
  })();
</script>

<script src="assets/js/company.js"></script>

<script>
/* =====================================================================
   Core helpers -- API base, project id, JSON fetch wrappers.
   Every network call in this file is identical to the previous page;
   only the surrounding UI changed. No API contract touched.
   ===================================================================== */
const API_BASE_PHASE3 = "../utbn-backend/api";
let LAST_PROJECT_ID = parseInt(localStorage.getItem("phase3_last_project_id") || "0", 10) || 0;

function setProjectId(id){
  LAST_PROJECT_ID = parseInt(id || "0", 10) || 0;
  localStorage.setItem("phase3_last_project_id", String(LAST_PROJECT_ID));
  const l = document.getElementById("currentProjectIdLabel");
  if (l) l.textContent = String(LAST_PROJECT_ID || 0);
}
function ensureProjectIdFromStorage(){
  if(!LAST_PROJECT_ID) LAST_PROJECT_ID = parseInt(localStorage.getItem("phase3_last_project_id") || "0", 10) || 0;
  return LAST_PROJECT_ID > 0;
}
function pmsg(t, ok){ const el=document.getElementById("phase3Msg"); if(!el)return; el.textContent=t||""; el.className="hint "+(ok===true?"statusOk":(ok===false?"statusErr":"muted")); }

async function postJson(path, data){
  const res = await fetch(`${API_BASE_PHASE3}/${path}`, {
    method: "POST",
    headers: { "Content-Type": "application/json", "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
    credentials: "include",
    body: JSON.stringify(data || {})
  });
  const text = await res.text();
  let j = {};
  try { j = JSON.parse(text); } catch { j = { ok:false, error:"BAD_JSON", _raw:text }; }
  return { ok: res.ok && !!j.ok, status: res.status, json: j };
}
async function getJson(path){
  const res = await fetch(`${API_BASE_PHASE3}/${path}`, { credentials:"include" });
  const j = await res.json().catch(() => ({ ok:false }));
  return { ok: res.ok && !!j.ok, status: res.status, json: j };
}
function escHtml(s){ return String(s ?? "").replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;"); }
function escAttr(s){ return String(s ?? "").replace(/[&<>"']/g, m => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[m])); }
</script>

<script>
/* =====================================================================
   View state -- compose vs workspace, topbar, project switcher,
   Luma chat shell + drawer.
   ===================================================================== */
const composeView   = document.getElementById("composeView");
const workspaceView = document.getElementById("workspaceView");
const lumaPanel     = document.getElementById("lumaPanel");
const lumaScrim     = document.getElementById("lumaScrim");

function openLuma(){ lumaPanel.classList.add("open"); lumaScrim.classList.add("show"); }
function closeLuma(){ lumaPanel.classList.remove("open"); lumaScrim.classList.remove("show"); }
document.getElementById("lumaFab").addEventListener("click", openLuma);
document.getElementById("lumaClose").addEventListener("click", closeLuma);
lumaScrim.addEventListener("click", closeLuma);

let VIEW_MODE = "compose";
let IS_COMPOSE_FRESH = true;
document.addEventListener("languageChanged", () => {
  document.getElementById("composeHeading").textContent = IS_COMPOSE_FRESH ? tSafe("company_phase3_compose_heading","Start a new capstone project") : tSafe("company_phase3_edit_brief_heading","Edit project brief");
});
function setMode(mode){
  VIEW_MODE = mode;
  composeView.hidden   = (mode !== "compose");
  workspaceView.hidden = (mode !== "workspace");
}

function setPill(text, kind){
  const el = document.getElementById("lumaPill");
  el.textContent = text; el.className = "pill" + (kind ? " " + kind : "");
}

/* ---- topbar ---- */
function friendlyLuma(s){
  return ({ analyzing:tSafe("company_phase3_friendly_luma_analyzing","QOYN analyzing"), blueprint_ready:tSafe("company_phase3_pill_blueprint_ready","Blueprint ready"), analysis_failed:tSafe("company_phase3_friendly_luma_analysis_failed","Analysis failed"), converted:tSafe("company_phase3_friendly_luma_converted","Converted to QOYN") })[s] || "";
}
function friendlyLegacy(s){
  return ({ ANALYZED:tSafe("company_phase3_friendly_legacy_analyzed","Analyzed"), PROJECT_READY_FOR_STUDENTS:tSafe("company_phase3_friendly_legacy_approved","Approved"), PUBLISHED:tSafe("company_phase3_friendly_legacy_published","Published") })[s] || "";
}
function renderTopbar(project){
  const titleEl = document.getElementById("projTitle");
  const chipsEl = document.getElementById("projChips");
  const metaEl  = document.getElementById("projMetaText");
  const metaWrap = document.getElementById("projMeta");
  if (!project || !LAST_PROJECT_ID){
    titleEl.textContent = "Phase 3";
    chipsEl.innerHTML = "";
    if (metaEl) metaEl.textContent = "";
    if (metaWrap) metaWrap.hidden = true;
    return;
  }
  if (metaWrap) metaWrap.hidden = false;
  titleEl.textContent = project.title || ("Project #" + LAST_PROJECT_ID);
  const bits = [tFmt("company_phase3_meta_project_id", {id: LAST_PROJECT_ID}, "Project #{id}")];
  if (project.created_at) bits.push(tFmt("company_phase3_meta_created", {date: String(project.created_at).slice(0, 10)}, "Created {date}"));
  if (metaEl) metaEl.textContent = bits.join("  ·  ");
  const chips = [];
  const fl = friendlyLuma(project.luma_status);
  if (fl) chips.push(`<span class="chip ${project.luma_status==="blueprint_ready"||project.luma_status==="converted"?"ok":(project.luma_status==="analysis_failed"?"fail":"run")}">${fl}</span>`);
  const fg = friendlyLegacy(project.legacy_status || project.status);
  if (fg) chips.push(`<span class="chip ${(project.legacy_status||project.status)==="PUBLISHED"||(project.legacy_status||project.status)==="PROJECT_READY_FOR_STUDENTS"?"ok":""}">${fg}</span>`);
  chipsEl.innerHTML = chips.join("");
}

/* ---- project switcher ---- */
async function loadProjectSelector(){
  const sel = document.getElementById("projectSelector");
  const r = await getJson("phase3/partner_projects.php");
  const projects = (r.ok && r.json.projects) ? r.json.projects : [];
  sel.innerHTML = `<option value="">+ New project</option>` + projects.map(p =>
    `<option value="${p.project_id}">#${p.project_id} ${escAttr(p.capstone_title || "(untitled)")}</option>`).join("");

  // Only auto-open the last selected project when it is still valid.
  // NEVER silently fall back to the newest project -- if there is no valid
  // last selection, show the project selector / empty state and let the
  // user pick one from the dropdown.
  const stillOwned = LAST_PROJECT_ID && projects.some(p => Number(p.project_id) === LAST_PROJECT_ID);
  if (stillOwned){ sel.value = String(LAST_PROJECT_ID); setProjectId(LAST_PROJECT_ID); await openProject(); }
  else { sel.value = ""; enterComposeMode(true); }
}
async function refreshProjectSelectorOptions(){
  const sel = document.getElementById("projectSelector");
  const r = await getJson("phase3/partner_projects.php");
  const projects = (r.ok && r.json.projects) ? r.json.projects : [];
  sel.innerHTML = `<option value="">+ New project</option>` + projects.map(p =>
    `<option value="${p.project_id}">#${p.project_id} ${escAttr(p.capstone_title || "(untitled)")}</option>`).join("");
  sel.value = LAST_PROJECT_ID ? String(LAST_PROJECT_ID) : "";
}
document.getElementById("projectSelector").addEventListener("change", async (e) => {
  const id = parseInt(e.target.value || "0", 10) || 0;
  if (!id){ enterComposeMode(true); return; }
  setProjectId(id);
  await openProject();
});
document.getElementById("btnNewProject").addEventListener("click", () => {
  document.getElementById("projectSelector").value = "";
  enterComposeMode(true);
});

function clearComposeForm(){
  ["capTitle","capDesc","lBizObj","lTargetUsers","lConstraints","lExistingSystems","lPreferredTech","lDeadline"].forEach(id => document.getElementById(id).value = "");
  document.getElementById("sourceList").innerHTML = "";
}
function enterComposeMode(fresh){
  if (fresh){
    setProjectId(0); clearComposeForm();
    CURRENT_BLUEPRINT = null; CURRENT_MARKDOWN = ""; CURRENT_PROJECT = null; IS_CONVERTED = false;
  }
  IS_COMPOSE_FRESH = fresh;
  document.getElementById("composeHeading").textContent = fresh ? tSafe("company_phase3_compose_heading","Start a new capstone project") : tSafe("company_phase3_edit_brief_heading","Edit project brief");
  setMode("compose");
  renderTopbar(null);
  setPill(tSafe("company_phase3_idle_status","Idle"));
  document.getElementById("runStrip").hidden = true;
  if (fresh){ resetChat(); }
}

/* ---- Luma chat ---- */
const chatLog = document.getElementById("chatLog");
const chatEmptyEl = document.getElementById("chatEmpty");

function resetChat(){
  chatLog.innerHTML = ""; chatLog.hidden = true;
  document.getElementById("lumaTimelineList").innerHTML = "";
  document.getElementById("lumaTimeline").hidden = true;
  chatEmptyEl.hidden = false;
  renderChatEmptyActions();
  __lastDone = -1; __matchAnnounced = 0;
}
function chatMsg(text, role, chips){
  role = role || "luma";
  chatEmptyEl.hidden = true;
  chatLog.hidden = false;
  const w = document.createElement("div");
  w.className = "msg " + role;
  if (role === "luma") w.innerHTML = `<span class="mt">QOYN</span>` + escHtml(text).replace(/\*\*(.+?)\*\*/g,"<b>$1</b>").replace(/\n/g,"<br>");
  else w.textContent = text;
  if (chips && chips.length){
    const c = document.createElement("div"); c.className = "chips";
    chips.forEach(ch => { const b=document.createElement("button"); b.className="chipbtn"; b.type="button"; b.textContent=ch.label; b.addEventListener("click",()=>{try{ch.fn()}catch(e){console.warn(e)}}); c.appendChild(b); });
    w.appendChild(c);
  }
  chatLog.appendChild(w); chatLog.scrollTop = chatLog.scrollHeight;
}
const chatLuma = (t,chips)=>chatMsg(t,"luma",chips);

/* system events -> compact secondary timeline, NOT chat bubbles.
   Identical events are deduplicated (never shown twice). */
function chatSys(t){
  const wrap = document.getElementById("lumaTimeline");
  const list = document.getElementById("lumaTimelineList");
  for (const row of list.children){ if (row.dataset && row.dataset.ev === t) return; }
  wrap.hidden = false;
  const row = document.createElement("div");
  row.className = "tl-i";
  row.dataset.ev = t;
  const tk = document.createElement("span"); tk.className = "tk"; tk.textContent = "✓";
  const tx = document.createElement("span"); tx.textContent = t;
  row.appendChild(tk); row.appendChild(tx);
  list.appendChild(row);
  while (list.children.length > 8) list.removeChild(list.firstChild);
}
function isConverted(){
  return IS_CONVERTED || !!(CURRENT_PROJECT && CURRENT_PROJECT.luma_status === "converted");
}

function renderChatEmptyActions(){
  const host = document.getElementById("chatEmptyActions");
  if (!host) return;
  const acts = [];
  if (typeof CURRENT_BLUEPRINT !== "undefined" && CURRENT_BLUEPRINT){
    acts.push(["Review project", ()=>showTab("overview")]);
    acts.push(["Explain requirements", ()=>showTab("requirements")]);
    acts.push(["Review tasks", ()=>showTab("tasks")]);
    acts.push(["What's next?", ()=>chatLuma("Here's what I can do from where this project is now:", contextChips())]);
  } else if (LAST_PROJECT_ID){
    acts.push(["Start with QOYN", ()=>document.getElementById("btnAnalyzeLuma").click()]);
    acts.push(["Edit the brief", ()=>{ setMode("compose"); document.getElementById("capDesc").focus(); }]);
    acts.push(["What's next?", ()=>chatLuma("Add or refine your business problem, then press **Start with QOYN** — I'll run all 11 agents and build the Blueprint.")]);
  } else {
    acts.push(["Describe a business problem", ()=>{ setMode("compose"); document.getElementById("capDesc").focus(); }]);
    acts.push(["What does QOYN do?", ()=>chatLuma("Give me your project's business problem in plain words. My 11 agents turn it into a full Blueprint — requirements, architecture, tasks, milestones, skills and deliverables — which you review and convert into an assignable QOYN project.")]);
  }
  host.innerHTML = "";
  acts.forEach(([label,fn])=>{ const b=document.createElement("button"); b.className="chipbtn"; b.type="button"; b.textContent=label; b.addEventListener("click",fn); host.appendChild(b); });
}

function contextChips(){
  const c = [];
  if (!CURRENT_BLUEPRINT && LAST_PROJECT_ID) c.push({label:"Start with QOYN", fn:()=>document.getElementById("btnAnalyzeLuma").click()});
  if (CURRENT_BLUEPRINT){
    c.push({label:"Open Overview", fn:()=>showTab("overview")});
    c.push({label:"Open Requirements", fn:()=>showTab("requirements")});
    if (isConverted()) c.push({label:"Open Matching", fn:()=>showTab("matching")});
    else c.push({label:"Convert to QOYN", fn:()=>{ showTab("matching"); document.getElementById("btnConvertQoyn").click(); }});
  }
  c.push({label:"Review & approve", fn:()=>{ showTab("tasks"); document.getElementById("btnLoadReview").click(); }});
  return c;
}
function lumaComposerSend(){
  const ta = document.getElementById("lumaInput");
  const t = ta.value.trim(); if (!t) return;
  chatMsg(t, "user"); ta.value = ""; ta.style.height = "auto";
  const descEl = document.getElementById("capDesc");
  const desc = descEl.value.trim();
  if (VIEW_MODE === "compose" || !desc || t.length >= 40){
    descEl.value = desc ? (desc + "\n" + t) : t;
    const title = document.getElementById("capTitle").value.trim();
    const chips = title ? [{label:"Start with QOYN", fn:()=>document.getElementById("btnAnalyzeLuma").click()}]
                        : [{label:"Add a title", fn:()=>{ setMode("compose"); document.getElementById("capTitle").focus(); }}];
    chatLuma(title ? "Added to your brief. Press **Start with QOYN** when you're ready and I'll run all 11 agents."
                   : "Added to your brief. Add a short project title, then I can analyze it.", chips);
  } else {
    chatLuma("Here's what I can do from where this project is now:", contextChips());
  }
}
document.getElementById("lumaSend").addEventListener("click", lumaComposerSend);
document.getElementById("lumaInput").addEventListener("keydown", (e)=>{ if(e.key==="Enter" && !e.shiftKey){ e.preventDefault(); lumaComposerSend(); } });
document.getElementById("lumaInput").addEventListener("input", (e)=>{ e.target.style.height="auto"; e.target.style.height=Math.min(120,e.target.scrollHeight)+"px"; });

/* ---- tabs ---- */
let __mermaidDone = false;
function showTab(name){
  document.querySelectorAll("#workspaceView .tabpane").forEach(p => p.hidden = (p.dataset.tab !== name));
  document.querySelectorAll("#tabbar .tab").forEach(b => b.classList.toggle("active", b.dataset.tab === name));
  if (name === "architecture" && !__mermaidDone) renderArchDiagrams();
  if (window.matchMedia("(max-width:1040px)").matches && name !== "chat") { /* keep chat drawer independent */ }
}
document.querySelectorAll("#tabbar .tab").forEach(b => b.addEventListener("click", () => showTab(b.dataset.tab)));
function setTabVisible(name, visible){
  const tabBtn = document.querySelector(`#tabbar .tab[data-tab="${name}"]`);
  if (tabBtn) tabBtn.hidden = !visible;
}
</script>

<script>
/* =====================================================================
   Compose -> Luma  (new project creation + run kickoff)
   Calls, in order:  partner_phase3_save.php  (creates/updates project)
                     phase3/company_project_brief_save.php  (optional ctx)
                     phase3/company_project_luma_run.php     (step the run)
   -- exactly the calls the previous page made; works for a brand-new
      project (project_id:0 -> INSERT) as well as an existing one.
   ===================================================================== */
async function saveLumaBrief(){
  if (!LAST_PROJECT_ID) return;
  await postJson("phase3/company_project_brief_save.php", {
    project_id: LAST_PROJECT_ID,
    business_objective: document.getElementById("lBizObj").value.trim(),
    target_users: document.getElementById("lTargetUsers").value.trim(),
    constraints: document.getElementById("lConstraints").value.trim(),
    existing_systems: document.getElementById("lExistingSystems").value.trim(),
    preferred_technologies: document.getElementById("lPreferredTech").value.trim(),
    deadline: document.getElementById("lDeadline").value.trim(),
  });
}

async function saveProjectFromForm(){
  const title = document.getElementById("capTitle").value.trim();
  const desc  = document.getElementById("capDesc").value.trim();
  if(!title || !desc){ pmsg("Add a project title and description first.", false); return 0; }
  pmsg("Saving project…");
  const r = await postJson("partner_phase3_save.php", { project_id: LAST_PROJECT_ID || 0, title, description: desc });
  if(!r.ok){ pmsg("Save failed: " + (r.json.error || r.status), false); return 0; }
  const newId = parseInt(r.json.project_id || r.json.id || "0", 10) || 0;
  if(!newId){ pmsg("Saved but no project id returned.", false); return 0; }
  setProjectId(newId);
  await saveLumaBrief();
  await refreshProjectSelectorOptions();
  document.getElementById("projectSelector").value = String(newId);
  return newId;
}

document.getElementById("btnSavePhase3").addEventListener("click", async ()=>{
  const id = await saveProjectFromForm();
  if (id){ pmsg(tFmt("company_phase3_draft_saved_msg", { id }), true); chatSys(tFmt("company_phase3_chat_draft_saved", { id })); }
});

async function startLuma(){
  const title = document.getElementById("capTitle").value.trim();
  const id = await saveProjectFromForm();
  if (!id) return;
  CURRENT_BLUEPRINT = null; CURRENT_MARKDOWN = "";
  await openProject(true);              // switch to workspace, hydrate (may start its own loop if a run already exists)
  __lastDone = 0;
  document.getElementById("runStrip").hidden = false;
  document.getElementById("runStrip").classList.remove("done");
  setPill(tFmt("company_phase3_pill_analyzing_progress", { done: 0, total: 11 }, "Analyzing 0/11"), "run");
  document.getElementById("runStripLabel").textContent = tSafe("company_phase3_analyzing_project","QOYN is analyzing your project");
  document.getElementById("runStripState").textContent = tSafe("company_phase3_working_through_agents","Working through 11 agents…");
  document.getElementById("runStripCount").textContent = "0 / 11";
  document.getElementById("runStripBar").style.width = "0%";
  chatLuma(tFmt("company_phase3_chat_analyzing_title", { title }));
  showTab("overview");
  startLumaLoop();
}
document.getElementById("btnAnalyzeLuma").addEventListener("click", startLuma);
document.getElementById("btnRunFromOverview").addEventListener("click", () => document.getElementById("btnAnalyzeLuma").click());

/* ---- source upload (used in compose view) ---- */
const fileDrop = document.getElementById("fileDrop");
const fileInput = document.getElementById("fileInput");
fileDrop.addEventListener("click", () => fileInput.click());
fileDrop.addEventListener("dragover", (e) => { e.preventDefault(); fileDrop.classList.add("drag"); });
fileDrop.addEventListener("dragleave", () => fileDrop.classList.remove("drag"));
fileDrop.addEventListener("drop", (e) => { e.preventDefault(); fileDrop.classList.remove("drag"); if (e.dataTransfer.files[0]) uploadSource(e.dataTransfer.files[0]); });
fileInput.addEventListener("change", () => { if (fileInput.files[0]) uploadSource(fileInput.files[0]); fileInput.value = ""; });

async function uploadSource(file){
  let id = LAST_PROJECT_ID;
  if (!id){
    id = await saveProjectFromForm();
    if (!id){ pmsg("Add a title + description before uploading a source.", false); return; }
  }
  const fd = new FormData();
  fd.append("project_id", String(id));
  fd.append("file", file);
  pmsg("Uploading " + file.name + "…");
  const res = await fetch(`${API_BASE_PHASE3}/phase3/company_project_source_upload.php`, {
    method: "POST", credentials: "include",
    headers: { "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
    body: fd
  });
  const j = await res.json().catch(() => ({ ok:false }));
  if (!j.ok){ pmsg("Upload failed: " + (j.error || res.status), false); return; }
  pmsg("Added " + file.name + " (" + j.extraction_status + ")", true);
  chatSys(tFmt("company_phase3_chat_source_added", { name: file.name, status: j.extraction_status }));
  await hydrateProject();
}
function renderSources(sources, elId){
  const el = document.getElementById(elId);
  if (!el) return;
  el.innerHTML = (sources || []).map(s => `
    <div class="srcitem"><span>${escHtml(s.original_name)}</span>
    <span class="badge ${s.extraction_status === "DONE" ? "done" : (s.extraction_status === "FAILED" ? "failed" : "pending")}">${s.extraction_status}</span></div>`).join("");
}
</script>

<script>
/* =====================================================================
   Luma run stepping + agent progress (narrated in chat)
   ===================================================================== */
const AGENT_TITLES = {
  agent_01_product:"Product & Problem", agent_02_requirements:"Requirements", agent_03_domain:"Domain & Users",
  agent_04_architecture:"Architecture", agent_05_data:"Data & Database", agent_06_api:"API & Integration",
  agent_07_ux:"UX/UI", agent_08_security:"Security & Privacy", agent_09_ai:"AI/Data", agent_10_testing:"Testing & QA",
  agent_11_delivery:"Delivery / PM",
};
let LUMA_LOOP = false;          // true only while an active polling loop is running
let LUMA_GEN = 0;               // bumped on every start/stop; a stale step chain sees a different value and exits
let LUMA_TIMER = null;          // pending next-step timeout
let LUMA_COUNTDOWN = null;      // 1s ticker while waiting out a backend retry backoff
let __lastDone = -1;            // last completed-agent count we narrated; -1 suppresses back-fill on reload

/* The backend owns the Gemini retry policy (lib/luma_orchestrator.php): a
   transient 5xx / per-minute 429 is retried automatically on a bounded
   5s -> 15s -> 30s -> 60s -> 120s schedule, and only a hard quota or an
   exhausted retry budget PAUSES the run. So the client never infers "stop"
   from error text -- it follows run.paused, and while run.retry_in_seconds
   is set it just waits that long before stepping again (the backend refuses
   to call Gemini early regardless of who polls). */
function lumaRunPaused(run){ return !!(run && run.paused); }
function lumaRetryText(run, secondsLeft){
  return tFmt("company_phase3_gemini_retrying_state", {
    agent: AGENT_TITLES[run.retrying_agent_id] || run.retrying_agent_id || "",
    seconds: Math.max(0, secondsLeft),
    n: run.retry_number || 1,
    max: run.max_auto_retries || 5,
  }, "Gemini is busy — retrying {agent} in {seconds}s (retry {n}/{max})");
}
let LUMA_LAST_PAUSE_NARRATED = null;   // narrate each pause once, not on every poll
function lumaFmtDuration(secs){
  secs = Math.max(0, Math.round(secs || 0));
  const h = Math.floor(secs / 3600), m = Math.floor((secs % 3600) / 60), s = secs % 60;
  if (h) return `${h}h ${m}m`;
  if (m) return `${m}m ${String(s).padStart(2, "0")}s`;
  return `${s}s`;
}
function lumaPauseVars(run, secsLeft){
  const secs = (secsLeft != null) ? secsLeft : (run.auto_resume_in_seconds || 0);
  const at = new Date(Date.now() + secs * 1000).toLocaleTimeString([], { hour:"2-digit", minute:"2-digit" });
  return { done: (run.completed_agents || 0), total: (run.total_agents || 11), time: lumaFmtDuration(secs), at };
}
function lumaPausedChatText(run){
  const vars = lumaPauseVars(run);
  return run.status === "paused_due_to_quota"
    ? tFmt("company_phase3_chat_gemini_quota_auto", vars, "Gemini's daily quota is used up, so I've paused at {done}/{total} agents. I'll continue automatically in {time} (around {at}) — no need to do anything.")
    : tFmt("company_phase3_chat_gemini_unavailable_auto", vars, "Gemini is overloaded, so I've paused at {done}/{total} agents. I'll retry automatically in {time}.");
}
function lumaPausedStateText(run, secsLeft){
  const vars = lumaPauseVars(run, secsLeft);
  if (secsLeft != null && secsLeft <= 0) return tSafe("company_phase3_gemini_resuming_now", "Resuming now…");
  return run.status === "paused_due_to_quota"
    ? tFmt("company_phase3_gemini_quota_waiting_state", vars, "Progress saved ({done}/{total}). Resuming automatically in {time} (around {at}).")
    : tFmt("company_phase3_gemini_unavailable_waiting_state", vars, "Progress saved ({done}/{total}). Retrying automatically in {time}.");
}
function lumaStartPauseCountdown(gen, run){
  clearInterval(LUMA_COUNTDOWN);
  let left = run.auto_resume_in_seconds || 0;
  document.getElementById("runStripState").textContent = lumaPausedStateText(run, left);
  LUMA_COUNTDOWN = setInterval(() => {
    if (gen !== LUMA_GEN){ clearInterval(LUMA_COUNTDOWN); return; }
    left -= 1;
    document.getElementById("runStripState").textContent = lumaPausedStateText(run, left);
    if (left <= 0) clearInterval(LUMA_COUNTDOWN);
  }, 1000);
}

/* Single source of truth for the Luma run display.
   `run` is the status object from company_project_get.php's `run` OR
   company_project_luma_run.php's response (same shape: {status, done,
   agents[], completed_agents, total_agents, error}).
   A completed run / an existing Blueprint ALWAYS wins over any stale
   "failed agent" left in the agents array from an earlier attempt. */
function paintRun(run, hasBlueprint){
  const agents = (run && Array.isArray(run.agents)) ? run.agents : [];
  const total  = agents.length || 11;
  const done   = agents.filter(a => a.status === "completed").length;
  const anyFailed = agents.some(a => a.status === "failed");
  const runStatus = run ? (run.status || "none") : "none";
  const isComplete = !!hasBlueprint || runStatus === "completed";
  const paused = !isComplete && lumaRunPaused(run);
  const retrying = !isComplete && !paused && runStatus === "running" && !!(run && run.retrying_agent_id);

  const grid = document.getElementById("agentGrid");
  if (agents.length){
    grid.innerHTML = agents.map(a => {
      const st = isComplete ? "completed" : (a.status === "retry_wait" ? "running" : a.status);
      const label = isComplete ? tSafe("company_phase3_agent_status_completed","completed") : (a.status === "retry_wait" ? tSafe("company_phase3_agent_status_retrying","retrying") : tSafe("company_phase3_agent_status_" + a.status, a.status));
      return `
      <div class="agent-card ${st}">
        <div class="agent-dot">${st==="completed"?"✓":(st==="failed"?"!":(st==="running"?"…":""))}</div>
        <div><div class="agent-title">${tSafe("company_phase3_agent_title_" + a.agent_id, AGENT_TITLES[a.agent_id]||a.agent_id)}</div><div class="agent-status">${label}${(!isComplete&&a.attempt>1)?" ·"+a.attempt:""}</div></div>
      </div>`;
    }).join("");
  }

  const shownDone = isComplete ? total : done;
  document.getElementById("runStripCount").textContent = `${shownDone} / ${total}`;
  document.getElementById("runStripBar").style.width = Math.round((shownDone/total)*100) + "%";

  const card  = document.getElementById("runStrip");
  const label = document.getElementById("runStripLabel");
  const state = document.getElementById("runStripState");
  const retry = document.getElementById("btnRetryLuma");
  card.classList.toggle("done", isComplete);
  if (isComplete){
    setPill(tSafe("company_phase3_pill_blueprint_ready","Blueprint ready"), "ready");
    label.textContent = tSafe("company_phase3_analysis_complete","Analysis complete");
    state.textContent = tSafe("company_phase3_pill_blueprint_ready","Blueprint ready");
    retry.style.display = "none";
  } else if (paused && runStatus === "paused_due_to_quota"){
    setPill(tSafe("company_phase3_pill_gemini_quota","Gemini quota reached"), "fail");
    label.textContent = tSafe("company_phase3_gemini_quota_waiting_label","Gemini daily quota reached — waiting for reset");
    state.textContent = lumaPausedStateText(run);
    retry.style.display = "none";
  } else if (paused){
    setPill(tSafe("company_phase3_pill_gemini_unavailable","Gemini unavailable"), "fail");
    label.textContent = tSafe("company_phase3_gemini_unavailable_waiting_label","Gemini is overloaded — pausing briefly");
    state.textContent = lumaPausedStateText(run);
    retry.style.display = "none";
  } else if (retrying){
    setPill(tSafe("company_phase3_pill_retrying","Retrying"), "run");
    label.textContent = tSafe("company_phase3_analyzing_project","QOYN is analyzing your project");
    state.textContent = lumaRetryText(run, run.retry_in_seconds || 0);
    retry.style.display = "none";
  } else if (runStatus === "failed"){
    setPill(tSafe("company_phase3_pill_run_failed","Run failed"), "fail");
    label.textContent = tSafe("company_phase3_qoyn_stopped_label","QOYN stopped");
    state.textContent = tSafe("company_phase3_run_stopped_label","The run stopped — you can retry");
    retry.style.display = "inline-flex";
  } else if (anyFailed){
    setPill(tSafe("company_phase3_pill_retrying","Retrying"), "run");
    label.textContent = tSafe("company_phase3_analyzing_project","QOYN is analyzing your project");
    state.textContent = tSafe("company_phase3_analyzing_agent_failed","An agent failed — retrying…");
    retry.style.display = "inline-flex";
  } else if (runStatus === "running"){
    setPill(tFmt("company_phase3_pill_analyzing_progress", { done, total }, `Analyzing ${done}/${total}`), "run");
    label.textContent = tSafe("company_phase3_analyzing_project","QOYN is analyzing your project");
    state.textContent = tSafe("company_phase3_working_through_agents","Working through 11 agents…");
    retry.style.display = "none";
  } else {
    setPill(tSafe("company_phase3_idle_status","Idle"));
    label.textContent = tSafe("company_phase3_analyzing_project","QOYN is analyzing your project");
    state.textContent = "";
    retry.style.display = "none";
  }
  __lastDone = done;   // track progress; individual agent steps are not narrated (the bar shows them)
}

/* resume=true only for an explicit user Resume/Retry: it's the one request
   that may flip a paused/failed run back to running. Plain polling never does. */
function startLumaLoop(resume){
  if (LUMA_LOOP) return;      // never run two concurrent polling loops
  LUMA_LOOP = true;
  const gen = ++LUMA_GEN;
  lumaStep(gen, !!resume);
}
function stopLumaLoop(){
  LUMA_LOOP = false;
  LUMA_GEN++;
  clearTimeout(LUMA_TIMER);
  clearInterval(LUMA_COUNTDOWN);
}
function lumaScheduleStep(gen, ms){
  clearTimeout(LUMA_TIMER);
  LUMA_TIMER = setTimeout(() => lumaStep(gen, false), ms);
}
function lumaStartCountdown(gen, run){
  clearInterval(LUMA_COUNTDOWN);
  let left = run.retry_in_seconds || 0;
  LUMA_COUNTDOWN = setInterval(() => {
    if (gen !== LUMA_GEN || left <= 0){ clearInterval(LUMA_COUNTDOWN); return; }
    left -= 1;
    document.getElementById("runStripState").textContent = lumaRetryText(run, left);
  }, 1000);
}

async function lumaStep(gen, resume){
  if (gen !== LUMA_GEN) return;
  clearInterval(LUMA_COUNTDOWN);
  const body = { project_id: LAST_PROJECT_ID };
  if (resume) body.resume = true;
  const r = await postJson("phase3/company_project_luma_run.php", body);
  if (gen !== LUMA_GEN) return;   // loop was stopped/restarted (e.g. project switched) while in flight
  if (!r.ok){
    LUMA_LOOP = false;
    paintRun({ status:"failed", agents:[] }, !!CURRENT_BLUEPRINT);
    chatLuma(tFmt("company_phase3_chat_run_error", { err: (r.json.error || r.status) }), [
      { label:tSafe("company_phase3_retry_btn","Retry"), fn:()=>document.getElementById("btnRetryLuma").click() }
    ]);
    return;
  }
  paintRun(r.json, !!CURRENT_BLUEPRINT);
  if (lumaRunPaused(r.json)){
    // Paused for quota / overload: the backend resumes the SAME run by itself
    // once its stored resume time passes (and tools/luma_worker.php does it
    // with no tab open). Keep the loop alive and step again at that time --
    // an earlier step is a no-op, so this never hammers Gemini.
    const secs = r.json.auto_resume_in_seconds;
    if (secs == null){ LUMA_LOOP = false; return; }
    const pauseKey = r.json.run_id + ":" + r.json.status + ":" + (r.json.auto_resume_at || "");
    if (LUMA_LAST_PAUSE_NARRATED !== pauseKey){
      LUMA_LAST_PAUSE_NARRATED = pauseKey;
      chatLuma(lumaPausedChatText(r.json), [
        { label:tSafe("company_phase3_chat_resume_run_label","Resume run"), fn:()=>{ stopLumaLoop(); startLumaLoop(true); } }
      ]);
    }
    lumaStartPauseCountdown(gen, r.json);
    lumaScheduleStep(gen, Math.min(secs * 1000 + 1500, 2147000000));
    return;
  }
  if (r.json.done){
    LUMA_LOOP = false;
    if (r.json.status === "completed"){
      await loadBlueprint();
      paintRun(r.json, true);
      chatSys(tSafe("company_phase3_chat_all_agents_completed","All 11 agents completed"));
      chatSys(tSafe("company_phase3_chat_blueprint_generated","Blueprint generated"));
      announceBlueprint();
    } else {
      paintRun({ status:"failed", agents:(r.json.agents||[]) }, false);
      chatLuma(tFmt("company_phase3_chat_run_stopped_colon", { err: (r.json.error || tSafe("company_phase3_unknown_error","unknown error")) }), [
        { label:tSafe("company_phase3_retry_btn","Retry"), fn:()=>document.getElementById("btnRetryLuma").click() }
      ]);
    }
    return;
  }
  if (!LUMA_LOOP) return;
  if (r.json.busy){                        // another worker holds this run -- check back shortly
    lumaScheduleStep(gen, 3000);
  } else if (r.json.retry_in_seconds != null){   // backend is waiting out a Gemini backoff
    lumaStartCountdown(gen, r.json);
    lumaScheduleStep(gen, r.json.retry_in_seconds * 1000 + 500);
  } else {
    lumaScheduleStep(gen, 400);
  }
}
document.getElementById("btnRetryLuma").addEventListener("click", ()=>{
  if (LUMA_LOOP) return;
  chatSys(tSafe("company_phase3_chat_retrying_failed_agent","Retrying the failed agent"));
  startLumaLoop(true);
});
function tSafe(key, fallback){ return (typeof t === "function") ? t(key) : (fallback || key); }
function tFmt(key, vars, fallback){
  let s = tSafe(key, fallback);
  Object.keys(vars || {}).forEach(k => { s = s.replace(new RegExp("\\{" + k + "\\}", "g"), vars[k]); });
  return s;
}
function updateAgentsToggleText(){
  const g = document.getElementById("agentGrid");
  document.getElementById("agentsToggle").textContent = g.hidden ? tSafe("company_phase3_show_agents", "Show agents") : tSafe("company_phase3_hide_agents", "Hide agents");
}
updateAgentsToggleText();
document.getElementById("agentsToggle").addEventListener("click", ()=>{
  const g = document.getElementById("agentGrid");
  g.hidden = !g.hidden;
  updateAgentsToggleText();
});
document.addEventListener("languageChanged", updateAgentsToggleText);

function bpCount(kind, field){
  if (!CURRENT_BLUEPRINT) return 0;
  const s = (CURRENT_BLUEPRINT.sections || []).find(x => x.kind === kind);
  return s && Array.isArray(s[field]) ? s[field].length : 0;
}
function announceBlueprint(){
  const reqs = bpCount("requirements","requirements");
  const tk   = bpCount("tasks","tasks");
  chatLuma(
    `Project analysis completed. QOYN generated the project blueprint from the submitted business problem — 11/11 specialized agents completed successfully.\n\n` +
    `From your description I structured **${reqs} requirements** and **${tk} student tasks**, plus the architecture, milestones, skills and deliverables. The counts are on the Overview tab; open any tab for the detail. When it looks right, convert it to a QOYN project.`,
    isConverted()
      ? [ { label:"Review the Blueprint", fn:()=>showTab("overview") }, { label:"Open Matching", fn:()=>showTab("matching") } ]
      : [ { label:"Review the Blueprint", fn:()=>showTab("overview") }, { label:"Convert to QOYN", fn:()=>{ showTab("matching"); document.getElementById("btnConvertQoyn").click(); } } ]
  );
}
</script>

<script>
/* =====================================================================
   Project hydrate + blueprint rendering into tabs
   ===================================================================== */
let CURRENT_BLUEPRINT = null;
let CURRENT_MARKDOWN = "";
let CURRENT_PROJECT = null;

const TAB_SECTIONS = {
  overview:      ["A","B","C","D","E","W"],
  requirements:  ["F","G","H","I"],
  architecture:  ["J","K","L","M","N","O","P"],
  tasks:         ["R","S","X","Y"],
  milestones:    ["Q"],
  skills:        ["T"],
  deliverables:  ["V","U"],
};

async function openProject(skipModeSwitch){
  if (!LAST_PROJECT_ID) { enterComposeMode(true); return; }
  if (!skipModeSwitch) setMode("workspace");
  else setMode("workspace");
  await hydrateProject();
}

async function hydrateProject(){
  if (!LAST_PROJECT_ID) return;
  // A pending step timer (backoffs can be up to ~2 min) must never fire for
  // a project that is no longer the one shown -- it would step, or even
  // start, a run on LAST_PROJECT_ID. Re-hydration restarts the loop below
  // if this project's run is still running.
  stopLumaLoop();
  const r = await getJson(`phase3/company_project_get.php?id=${LAST_PROJECT_ID}`);
  if (!r.ok) return;
  const p = r.json;
  CURRENT_PROJECT = p.project || null;

  // compose form prefill (used if the user chooses "Edit brief")
  if (p.project){
    document.getElementById("capTitle").value = p.project.title || "";
    document.getElementById("capDesc").value = p.project.brief || "";
  }
  const lb = p.luma_brief || {};
  document.getElementById("lBizObj").value = lb.business_objective || "";
  document.getElementById("lTargetUsers").value = lb.target_users || "";
  document.getElementById("lConstraints").value = lb.constraints || "";
  document.getElementById("lExistingSystems").value = lb.existing_systems || "";
  document.getElementById("lPreferredTech").value = lb.preferred_technologies || "";
  document.getElementById("lDeadline").value = lb.deadline || "";

  renderTopbar(p.project);
  renderSources(p.sources, "sourceList");
  renderSources(p.sources, "ovSources");

  // Overview details
  const d = document.getElementById("ovDetails");
  d.innerHTML = p.project ? `
    <dt>${tSafe("company_phase3_ov_project","Project")}</dt><dd>#${p.project.id}</dd>
    <dt>${tSafe("company_phase3_ov_status","Status")}</dt><dd>${escHtml(friendlyLuma(p.project.luma_status) || "Draft")}${p.project.legacy_status ? " · " + escHtml(friendlyLegacy(p.project.legacy_status) || p.project.legacy_status) : ""}</dd>
    <dt>${tSafe("company_phase3_ov_created","Created")}</dt><dd>${escHtml(p.project.created_at || "")}</dd>` : "";
  document.getElementById("ovBrief").innerHTML = p.project && p.project.brief
    ? `<div class="flabel" style="margin-top:14px">${tSafe("company_phase3_ov_business_problem","Business problem")} <button class="btn ghost small" type="button" id="btnEditBrief" style="margin-inline-start:8px">${tSafe("company_phase3_edit_brief_btn","Edit brief")}</button></div><div class="readblock">${escHtml(p.project.brief)}</div>`
    : "";
  const eb = document.getElementById("btnEditBrief");
  if (eb) eb.addEventListener("click", ()=>{ IS_COMPOSE_FRESH = false; document.getElementById("composeHeading").textContent = tSafe("company_phase3_edit_brief_heading","Edit project brief"); setMode("compose"); });

  // reset the conversation for this project first, so later async
  // announcements (matches, progress) land *after* the greeting.
  bootChatForProject(p);

  // run state -- paintRun is the single source of truth; a completed run
  // or an existing blueprint always wins over a stale failed agent.
  const run = p.run;
  const hasRun = !!(run && run.agents && run.agents.length);
  __lastDone = -1;                               // suppress back-fill narration on (re)hydrate
  document.getElementById("runStrip").hidden = !hasRun && !p.blueprint;
  paintRun(run, !!p.blueprint);

  IS_CONVERTED = !!p.conversion;

  // blueprint / tabs
  if (p.blueprint){ await loadBlueprint(); }
  else { CURRENT_BLUEPRINT = null; renderOverviewTiles(); applyTabVisibility(); renderProjectActions(); }

  // Poll an in-progress run, and a paused one too: the backend resumes a
  // paused run by itself once its quota-reset / cooldown time has passed
  // (polling before that never calls Gemini).
  if (hasRun && !run.done && (run.status === "running" || lumaRunPaused(run))) startLumaLoop();

  document.getElementById("ovRunCTA").hidden = !!p.blueprint || (hasRun && !run.done);

  if (p.conversion){ setTabVisible("matching", true); await loadMatches(); document.getElementById("conversionSummary").hidden = false;
    document.getElementById("conversionSummary").textContent =
      `Milestones ${p.conversion.milestones_created} · Tasks ${p.conversion.tasks_created} · Skills ${p.conversion.skills_created}`;
    renderProjectActions(); }

  await refreshApprovalStatus();
}

function bootChatForProject(p){
  resetChat();
  const t = (p.project && p.project.title) ? p.project.title : ("#" + LAST_PROJECT_ID);

  // Authoritative state -- MUST mirror paintRun(): a ready blueprint or a
  // completed run is the final word. Stale partial / failed-agent counts left
  // in p.run must NEVER be narrated as the current state once that is true,
  // and an obsolete "agent failed" / "retrying" is never shown here.
  const agents         = (p.run && Array.isArray(p.run.agents)) ? p.run.agents : [];
  const total          = agents.length || 11;
  const doneCount      = agents.filter(a => a.status === "completed").length;
  const blueprintReady = !!p.blueprint;
  const runComplete    = blueprintReady || (p.run && p.run.status === "completed");
  const paused         = !runComplete && lumaRunPaused(p.run);
  const inProgress     = !runComplete && !paused && p.run && !p.run.done && agents.length > 0;

  let line = tFmt("company_phase3_chat_project_line", {title: t}, "Project **{title}**.");
  const chips = [];

  if (runComplete){
    line += " " + tSafe("company_phase3_chat_analysis_completed", "Project analysis completed — QOYN generated the project blueprint from the submitted business problem. 11/11 specialized agents completed successfully.");
  } else if (paused){
    const resumeIn = lumaFmtDuration(p.run.auto_resume_in_seconds || 0);
    line += p.run.status === "paused_due_to_quota"
      ? ` QOYN analysis is paused at ${doneCount}/${total} agents — Gemini's daily quota is used up. It continues automatically in ${resumeIn}.`
      : ` QOYN analysis is paused at ${doneCount}/${total} agents — Gemini is temporarily overloaded. It retries automatically in ${resumeIn}.`;
    chips.push({label:"Resume run", fn:()=>{ if (!LUMA_LOOP) startLumaLoop(true); }});
  } else if (inProgress){
    line += ` QOYN analysis in progress — ${doneCount}/${total} agents completed.`;
  }

  if (p.conversion) line += " " + tSafe("company_phase3_chat_converted", "Converted to QOYN.");

  if (blueprintReady) chips.push({label:tSafe("company_phase3_chip_open_overview","Open Overview"), fn:()=>showTab("overview")});
  if (blueprintReady && !p.conversion) chips.push({label:"Convert to QOYN", fn:()=>{ showTab("matching"); document.getElementById("btnConvertQoyn").click(); }});
  if (p.conversion) chips.push({label:tSafe("company_phase3_chip_open_matching","Open Matching"), fn:()=>showTab("matching")});
  if (!p.run || !agents.length) chips.push({label:"Start with QOYN", fn:()=>document.getElementById("btnAnalyzeLuma").click()});

  chatLuma(line, chips);
  // pill/run-strip state is owned by paintRun()/loadBlueprint() -- not re-set here.
}

/* ---- blueprint section renderer -> collapsible accordion item ---- */
function renderSection(s, open){
  let body = "";
  switch (s.kind) {
    case "text":
      body = `<div class="bp-content">${escHtml(s.content || "Not specified.")}</div>`; break;
    case "list":
      body = (s.items && s.items.length) ? `<ul class="bp-list">${s.items.map(i=>`<li>${escHtml(i)}</li>`).join("")}</ul>` : `<div class="bp-content">None recorded.</div>`; break;
    case "context": {
      const c = s.context || {};
      const blk = (label, arr) => (arr && arr.length) ? `<div class="bp-content"><b>${label}:</b><ul class="bp-list">${arr.map(x=>`<li>${escHtml(x)}</li>`).join("")}</ul></div>` : "";
      body = (c.company_context ? `<div class="bp-content"><b>Company context:</b> ${escHtml(c.company_context)}</div>` : "")
        + blk("Constraints", c.constraints) + blk("Source files provided", c.source_files)
        + blk("Provided facts (source_facts)", c.source_facts) + blk("Recommendations (derived_recommendations)", c.recommendations)
        + blk("Assumptions", c.assumptions) + blk("Unknowns", c.unknowns);
      if (!body) body = `<div class="bp-content">None recorded.</div>`;
      break;
    }
    case "actors": {
      const rows = [];
      (s.actors||[]).forEach(a => rows.push(`<li><b>${escHtml(a.name)}</b> -- ${escHtml(a.description)}
        ${a.responsibilities?.length ? `<br><i>Responsibilities:</i> ${escHtml(a.responsibilities.join("; "))}` : ""}
        ${a.goals?.length ? `<br><i>Goals:</i> ${escHtml(a.goals.join("; "))}` : ""}
        ${a.permissions?.length ? `<br><i>Permissions:</i> ${escHtml(a.permissions.join("; "))}` : ""}
        ${a.interacts_with ? `<br><i>Interaction:</i> ${escHtml(a.interacts_with)}` : ""}
        ${a.needs_constraints?.length ? `<br><i>Needs/constraints:</i> ${escHtml(a.needs_constraints.join("; "))}` : ""}</li>`));
      (s.personas||[]).forEach(p => rows.push(`<li><b>Persona: ${escHtml(p.name)}</b> -- goals: ${escHtml((p.goals||[]).join("; "))}; pain points: ${escHtml((p.pain_points||[]).join("; "))}</li>`));
      body = rows.length ? `<ul class="bp-list">${rows.join("")}</ul>` : `<div class="bp-content">None recorded.</div>`;
      break;
    }
    case "usecases": {
      const rows = [];
      (s.use_cases||[]).forEach(u => rows.push(`<li><b>${escHtml(u.name)}</b> (actor: ${escHtml(u.actor)})
        ${u.preconditions?.length ? `<br><i>Preconditions:</i> ${escHtml(u.preconditions.join("; "))}` : ""}
        ${u.trigger ? `<br><i>Trigger:</i> ${escHtml(u.trigger)}` : ""}
        ${u.happy_path?.length ? `<br><i>Main flow:</i> ${escHtml(u.happy_path.join(" -> "))}` : ""}
        ${u.alternative_flows?.length ? `<br><i>Alternative flows:</i> ${escHtml(u.alternative_flows.join("; "))}` : ""}
        ${u.exceptions?.length ? `<br><i>Exceptions:</i> ${escHtml(u.exceptions.join("; "))}` : ""}
        ${u.postconditions?.length ? `<br><i>Postconditions:</i> ${escHtml(u.postconditions.join("; "))}` : ""}
        ${u.related_requirements?.length ? `<br><i>Related requirements:</i> ${escHtml(u.related_requirements.join(", "))}` : ""}</li>`));
      (s.journeys||[]).forEach(j => rows.push(`<li><b>Journey: ${escHtml(j.name)}</b> (actor: ${escHtml(j.actor)}) -- ${escHtml((j.steps||[]).join(" -> "))}</li>`));
      body = rows.length ? `<ul class="bp-list">${rows.join("")}</ul>` : `<div class="bp-content">None recorded.</div>`;
      break;
    }
    case "entities":
      body = (s.entities && s.entities.length) ? `<ul class="bp-list">${s.entities.map(e => `<li><b>${escHtml(e.name)}</b> -- ${escHtml(e.purpose)}
        <br><i>PK:</i> ${escHtml(e.primary_key)}; <i>Attributes:</i> ${escHtml((e.attributes||[]).map(a=>`${a.name} (${a.type}${a.required?", required":""}${a.default_value?", default: "+a.default_value:""})`).join(", "))}
        ${e.foreign_keys?.length ? `<br><i>FKs:</i> ${escHtml(e.foreign_keys.map(fk=>`${fk.field} -> ${fk.references_entity}`).join(", "))}` : ""}
        ${e.relationships?.length ? `<br><i>Relationships:</i> ${escHtml(e.relationships.join("; "))}` : ""}
        ${e.constraints?.length ? `<br><i>Constraints:</i> ${escHtml(e.constraints.join("; "))}` : ""}
        ${e.indexes?.length ? `<br><i>Indexes:</i> ${escHtml(e.indexes.join("; "))}` : ""}
        ${e.validation_rules?.length ? `<br><i>Validation:</i> ${escHtml(e.validation_rules.join("; "))}` : ""}
        ${e.lifecycle ? `<br><i>Lifecycle:</i> ${escHtml(e.lifecycle)}` : ""}
        ${e.delete_behavior ? `<br><i>Delete/update behavior:</i> ${escHtml(e.delete_behavior)}` : ""}</li>`).join("")}</ul>` : `<div class="bp-content">None recorded.</div>`;
      break;
    case "endpoints":
      body = (s.endpoints && s.endpoints.length) ? `<ul class="bp-list">${s.endpoints.map(e => `<li><b>${e.method} ${escHtml(e.path)}</b> -- ${escHtml(e.purpose)}
        <br><i>Auth:</i> ${escHtml(e.auth)}; <i>Authorization:</i> ${escHtml(e.authorization)}
        ${e.request_params?.length ? `<br><i>Params:</i> ${escHtml(e.request_params.join(", "))}` : ""}
        ${e.request_example ? `<br><i>Request example:</i> <code>${escHtml(e.request_example)}</code>` : ""}
        ${e.response_example ? `<br><i>Response example:</i> <code>${escHtml(e.response_example)}</code>` : ""}
        ${e.success_responses?.length ? `<br><i>Success:</i> ${escHtml(e.success_responses.map(r=>`${r.code} ${r.description}`).join("; "))}` : ""}
        ${e.error_responses?.length ? `<br><i>Errors:</i> ${escHtml(e.error_responses.map(r=>`${r.code} ${r.description}`.trim()).join("; "))}` : ""}
        ${e.validation_rules?.length ? `<br><i>Validation:</i> ${escHtml(e.validation_rules.join("; "))}` : ""}
        ${e.business_rules?.length ? `<br><i>Business rules:</i> ${escHtml(e.business_rules.join("; "))}` : ""}
        ${e.side_effects?.length ? `<br><i>Side effects:</i> ${escHtml(e.side_effects.join("; "))}` : ""}
        <br><i>${e.requirement_ids?.length ? "Implements: " + escHtml(e.requirement_ids.join(",")) : "UNLINKED -- see Consistency Validation"}</i>
        ${e.related_entities?.length ? ` | <i>Entities:</i> ${escHtml(e.related_entities.join(","))}` : ""}</li>`).join("")}</ul>` : `<div class="bp-content">None recorded.</div>`;
      break;
    case "screens": {
      const rows = [];
      (s.screens||[]).forEach(sc => rows.push(`<li><b>${escHtml(sc.name)}</b> (${escHtml(sc.user||"")}) -- ${escHtml(sc.purpose)}
        ${sc.entry_point ? `<br><i>Entry point:</i> ${escHtml(sc.entry_point)}` : ""}
        ${sc.layout ? `<br><i>Layout:</i> ${escHtml(sc.layout)}` : ""}
        ${sc.components?.length ? `<br><i>Components:</i> ${escHtml(sc.components.join(", "))}` : ""}
        ${sc.fields?.length ? `<br><i>Fields:</i> ${escHtml(sc.fields.join(", "))}` : ""}
        ${sc.loading_state ? `<br><i>Loading:</i> ${escHtml(sc.loading_state)}` : ""}
        ${sc.empty_state ? `<br><i>Empty:</i> ${escHtml(sc.empty_state)}` : ""}
        ${sc.error_state ? `<br><i>Error:</i> ${escHtml(sc.error_state)}` : ""}
        ${sc.success_state ? `<br><i>Success:</i> ${escHtml(sc.success_state)}` : ""}</li>`));
      (s.forms||[]).forEach(f => rows.push(`<li><b>Form: ${escHtml(f.name)}</b> -- fields: ${escHtml((f.fields||[]).join(", "))}; validation: ${escHtml((f.validation||[]).join("; "))}</li>`));
      let extra = "";
      if (s.navigation?.length) extra += `<div class="bp-content"><b>Navigation:</b><ul class="bp-list">${s.navigation.map(n=>`<li>${escHtml(n)}</li>`).join("")}</ul></div>`;
      if (s.responsive_notes) extra += `<div class="bp-content"><b>Responsive:</b> ${escHtml(s.responsive_notes)}</div>`;
      if (s.accessibility_notes) extra += `<div class="bp-content"><b>Accessibility:</b> ${escHtml(s.accessibility_notes)}</div>`;
      body = (rows.length ? `<ul class="bp-list">${rows.join("")}</ul>` : `<div class="bp-content">None recorded.</div>`) + extra;
      break;
    }
    case "requirements":
      body = (s.requirements && s.requirements.length) ? `<div class="bp-tablewrap"><table class="bp-table"><thead><tr><th>Key</th><th>Priority</th><th>Title</th><th>Source</th><th>Rationale/Rule</th><th>Acceptance</th></tr></thead><tbody>${
        s.requirements.map(r=>`<tr><td>${r.key}</td><td>${r.priority}</td><td>${escHtml(r.title)}${r.related_actor?` <i>(${escHtml(r.related_actor)})</i>`:""}${r.depends_on?.length?`<br><small>depends on: ${escHtml(r.depends_on.join(", "))}</small>`:""}</td><td>${r.source}</td><td>${escHtml([r.rationale,r.business_rule].filter(Boolean).join(" | "))}</td><td>${escHtml((r.acceptance_criteria||[]).join("; "))}</td></tr>`).join("")
      }</tbody></table></div>` : `<div class="bp-content">None recorded.</div>`;
      break;
    case "milestones":
      body = (s.milestones && s.milestones.length) ? `<ul class="bp-list">${s.milestones.map(m=>`<li><b>${m.key}</b> ${escHtml(m.title)} (${escHtml(m.estimate_label||"")})
        ${m.objective ? `<br><i>Objective:</i> ${escHtml(m.objective)}` : ""}
        ${m.dependencies?.length ? `<br><i>Depends on:</i> ${escHtml(m.dependencies.join(", "))}` : ""}
        ${m.deliverables?.length ? `<br><i>Deliverables:</i> ${escHtml(m.deliverables.join("; "))}` : ""}
        ${m.exit_criteria?.length ? `<br><i>Exit criteria:</i> ${escHtml(m.exit_criteria.join("; "))}` : ""}</li>`).join("")}</ul>` : `<div class="bp-content">None recorded.</div>`;
      break;
    case "tasks":
      body = (s.tasks && s.tasks.length) ? `<ul class="bp-list">${s.tasks.map(t=>`<li><b>${t.task_code}</b> [${escHtml(t.role_name)}, ${t.milestone_key}, ${t.difficulty||""}] ${escHtml(t.title)}
        <br>${escHtml(t.description)}
        <br><i>${tSafe("company_phase3_bp_label_skills","Skills:")}</i> ${escHtml((t.required_skills||[]).map(sk=>sk.name).join(", "))}
        ${t.prerequisites?.length ? `<br><i>${tSafe("company_phase3_bp_label_prerequisites","Prerequisites:")}</i> ${escHtml(t.prerequisites.join("; "))}` : ""}
        ${t.dependencies?.length ? `<br><i>${tSafe("company_phase3_bp_label_depends_on","Depends on:")}</i> ${escHtml(t.dependencies.join(", "))}` : ""}
        ${t.deliverables?.length ? `<br><i>${tSafe("company_phase3_bp_label_deliverables","Deliverables:")}</i> ${escHtml(t.deliverables.join("; "))}` : ""}
        ${t.affected_artifacts?.length ? `<br><i>${tSafe("company_phase3_bp_label_affected_artifacts","Affected artifacts:")}</i> ${escHtml(t.affected_artifacts.join(", "))}` : ""}
        ${t.acceptance_criteria?.length ? `<br><i>${tSafe("company_phase3_bp_label_acceptance","Acceptance:")}</i> ${escHtml(t.acceptance_criteria.join("; "))}` : ""}
        ${t.requirement_ids?.length ? `<br><i>${tSafe("company_phase3_bp_label_implements","Implements:")}</i> ${escHtml(t.requirement_ids.join(", "))}` : ""}</li>`).join("")}</ul>` : `<div class="bp-content">None recorded.</div>`;
      break;
    case "roles":
      body = (s.roles && s.roles.length) ? `<ul class="bp-list">${s.roles.map(r=>`<li><b>${escHtml(r.role_name)}</b> -- ${escHtml(r.why)}
        ${r.task_codes?.length ? `<br><i>Owns tasks:</i> ${escHtml(r.task_codes.join(", "))}` : ""}
        ${r.collaboration_notes ? `<br><i>Collaboration:</i> ${escHtml(r.collaboration_notes)}` : ""}
        ${r.dependencies?.length ? `<br><i>Depends on roles:</i> ${escHtml(r.dependencies.join(", "))}` : ""}</li>`).join("")}</ul>` : `<div class="bp-content">None recorded.</div>`;
      break;
    case "skills":
      body = (s.skills && s.skills.length) ? `<ul class="bp-list">${s.skills.map(sk=>`<li>${escHtml(sk.name)} -- weight ${sk.weight} (${sk.source})
        ${sk.related_roles?.length ? ` -- roles: ${escHtml(sk.related_roles.join(", "))}` : ""}
        ${sk.related_tasks?.length ? `; tasks: ${escHtml(sk.related_tasks.join(", "))}` : ""}</li>`).join("")}</ul>` : `<div class="bp-content">None recorded.</div>`;
      break;
    case "risks":
      body = (s.risks && s.risks.length) ? `<ul class="bp-list">${s.risks.map(r=>`<li><b>${escHtml(r.name)}</b> [${r.probability}/${r.impact}, severity: ${r.severity||""}] -- ${escHtml(r.mitigation)}
        ${r.contingency ? `<br><i>Contingency:</i> ${escHtml(r.contingency)}` : ""}
        ${r.owner ? `<br><i>Owner:</i> ${escHtml(r.owner)}` : ""}</li>`).join("")}</ul>` : `<div class="bp-content">None recorded.</div>`;
      break;
    case "traceability":
      body = (s.rows && s.rows.length) ? `<ul class="bp-list">${s.rows.map(r=>`<li>${r.task_code} → ${(r.requirement_ids||[]).join(", ") || "-"}</li>`).join("")}</ul>` : `<div class="bp-content">None recorded.</div>`;
      break;
    case "validation": {
      const sevClass = { high:"failed", medium:"pending", low:"done" };
      const summary = `<div class="bp-content"><b>${escHtml(s.summary || "")}</b></div>`;
      const rows = (s.issues && s.issues.length) ? `<div class="bp-tablewrap"><table class="bp-table"><thead><tr><th>Severity</th><th>Issue</th><th>Affected artifact</th><th>Explanation</th><th>Resolution</th></tr></thead><tbody>${
        s.issues.map(i => `<tr><td><span class="badge ${sevClass[i.severity]||"pending"}">${escHtml(i.severity)}</span></td><td>${escHtml(i.issue)}</td><td>${escHtml(i.affected_artifact)}</td><td>${escHtml(i.explanation)}</td><td>${escHtml(i.resolution)}</td></tr>`).join("")
      }</tbody></table></div>` : "";
      body = summary + rows;
      break;
    }
    default:
      body = `<div class="bp-content">Not specified.</div>`;
  }
  return `<details class="acc" data-section-key="${s.key}"${open ? " open" : ""}>
      <summary>${escHtml(tSafe("company_phase3_bp_section_" + s.key, s.title))}<button class="acc-copy" type="button" onclick="event.preventDefault();event.stopPropagation();copySection('${s.key}')">${tSafe("company_phase3_copy_btn","Copy")}</button></summary>
      <div class="acc-body">${body}</div>
    </details>`;
}

function sectionsFor(tab){
  const keys = TAB_SECTIONS[tab] || [];
  const sections = (CURRENT_BLUEPRINT && CURRENT_BLUEPRINT.sections) ? CURRENT_BLUEPRINT.sections : [];
  return sections.filter(s => keys.includes(s.key));
}
function fillPane(tab, elId){
  const el = document.getElementById(elId);
  if (!el) return 0;
  const secs = sectionsFor(tab);
  el.innerHTML = secs.length
    ? secs.map((s, i) => renderSection(s, i === 0)).join("")
    : `<div class="empty">Nothing recorded for this section.</div>`;
  return secs.length;
}

function applyTabVisibility(){
  // Overview + Tasks always available once a project is open.
  setTabVisible("overview", true);
  setTabVisible("tasks", true);
  const has = (tab) => sectionsFor(tab).length > 0;
  setTabVisible("requirements", has("requirements"));
  setTabVisible("architecture", has("architecture"));
  setTabVisible("milestones", has("milestones"));
  setTabVisible("skills", has("skills"));
  setTabVisible("deliverables", has("deliverables"));
  setTabVisible("matching", !!CURRENT_BLUEPRINT || (CURRENT_PROJECT && CURRENT_PROJECT.luma_status === "converted"));
  // hide a whole group + its label when it has no visible tabs
  document.querySelectorAll("#tabbar .tabgroup").forEach(g => {
    const anyVisible = [...g.querySelectorAll(".tab")].some(t => !t.hidden);
    g.hidden = !anyVisible;
  });
}

async function loadBlueprint(){
  if (!LAST_PROJECT_ID) return;
  const r = await getJson(`phase3/company_project_blueprint_get.php?id=${LAST_PROJECT_ID}`);
  if (!r.ok || !r.json.has_blueprint) return;
  CURRENT_BLUEPRINT = r.json.blueprint;
  CURRENT_MARKDOWN = r.json.compiled_markdown || "";
  __mermaidDone = false;

  fillPane("overview", "ovBlueprint");
  fillPane("requirements", "paneRequirements");
  fillPane("architecture", "paneArchitecture");
  fillPane("tasks", "paneTasks");
  fillPane("milestones", "paneMilestones");
  fillPane("skills", "paneSkills");
  fillPane("deliverables", "paneDeliverables");

  renderOverviewTiles();
  applyTabVisibility();
  renderProjectActions();
  document.getElementById("ovRunCTA").hidden = true;
  setPill(tSafe("company_phase3_pill_blueprint_ready","Blueprint ready"), "ready");
}

function renderOverviewTiles(){
  const t = document.getElementById("ovTiles");
  if (!t) return;
  if (!CURRENT_BLUEPRINT){ t.hidden = true; t.innerHTML = ""; return; }
  const tiles = [
    [bpCount("requirements","requirements"), tSafe("company_phase3_tile_requirements","Requirements")],
    [bpCount("milestones","milestones"), tSafe("company_phase3_tile_milestones","Milestones")],
    [bpCount("tasks","tasks"), tSafe("company_phase3_tile_student_tasks","Student tasks")],
    [bpCount("skills","skills"), tSafe("company_phase3_tile_skills","Skills")],
  ];
  t.innerHTML = tiles.map(([n,l]) => `<div class="tile"><div class="n">${n}</div><div class="l">${escHtml(l)}</div></div>`).join("");
  t.hidden = false;
}

let IS_CONVERTED = false;
function renderProjectActions(){
  const hasBp = !!CURRENT_BLUEPRINT;
  const conv  = IS_CONVERTED || (CURRENT_PROJECT && CURRENT_PROJECT.luma_status === "converted");
  const set = (id, show) => { const el = document.getElementById(id); if (el) el.hidden = !show; };
  const cvt = document.getElementById("btnConvertQoyn");
  if (cvt){ cvt.hidden = !(hasBp && !conv); cvt.disabled = !!conv; }
  set("convertedTag", !!conv);
  set("btnExportPdf", hasBp);
  set("btnCopyBlueprint", hasBp);
  set("btnMatchPhase3", !!conv);
  set("btnFinalizePhase3", !!conv);
  set("btnResetPhase3Students", !!conv);
  const h = document.getElementById("actionsHeading");
  const s = document.getElementById("actionsSub");
  if (h && s){
    if (conv){
      h.textContent = "Assign students & publish";
      s.textContent = "The Blueprint is now a QOYN project. Review & approve the spec (Tasks tab), auto-assign students, then publish.";
    } else {
      h.textContent = "Convert this Blueprint to a QOYN project";
      s.textContent = "This creates the milestones, tasks and skills students can be assigned to.";
    }
  }
  const more = document.getElementById("actionsMore");
  if (more) more.hidden = !hasBp;
}

function renderArchDiagrams(){
  if (!CURRENT_BLUEPRINT || !(CURRENT_BLUEPRINT.diagrams || []).length || !window.mermaid) { __mermaidDone = true; return; }
  const host = document.getElementById("paneArchitecture");
  if (document.getElementById("archDiagrams")) { __mermaidDone = true; return; }
  const box = document.createElement("div");
  box.id = "archDiagrams";
  box.innerHTML = `<h3 style="color:var(--navy);margin-top:18px;font-size:13.5px">Diagrams</h3>` +
    CURRENT_BLUEPRINT.diagrams.map((d,i) => `<div class="mermaid-box"><b>${escHtml(d.title)}</b><pre class="mermaid" id="amm${i}">${escHtml(d.mermaid)}</pre></div>`).join("");
  host.appendChild(box);
  try { mermaid.initialize({ startOnLoad:false }); mermaid.run({ querySelector: "#archDiagrams .mermaid" }); } catch(e){ console.warn("mermaid", e); }
  __mermaidDone = true;
}

function copySection(key){
  const s = (CURRENT_BLUEPRINT.sections || []).find(x => x.key === key);
  if (!s) return;
  const el = document.querySelector(`.acc[data-section-key="${key}"] .acc-body`);
  navigator.clipboard?.writeText(el ? el.textContent.trim() : JSON.stringify(s));
  chatSys(tFmt("company_phase3_chat_section_copied", { title: s.title }));
}
document.getElementById("btnCopyBlueprint").addEventListener("click", () => {
  navigator.clipboard?.writeText(CURRENT_MARKDOWN || "");
  chatSys(tSafe("company_phase3_chat_blueprint_copied","Full Blueprint copied to clipboard."));
});
document.getElementById("btnExportPdf").addEventListener("click", async () => {
  if (!LAST_PROJECT_ID) return;
  chatSys(tSafe("company_phase3_chat_generating_pdf","Generating PDF…"));
  const res = await fetch(`${API_BASE_PHASE3}/phase3/company_project_blueprint_export.php`, {
    method: "POST", credentials: "include",
    headers: { "Content-Type": "application/json", "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
    body: JSON.stringify({ project_id: LAST_PROJECT_ID })
  });
  if (!res.ok){ chatSys(tSafe("company_phase3_chat_pdf_export_failed","PDF export failed.")); return; }
  const blob = await res.blob();
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url; a.download = `blueprint-project-${LAST_PROJECT_ID}.pdf`;
  document.body.appendChild(a); a.click(); a.remove(); URL.revokeObjectURL(url);
  chatSys(tSafe("company_phase3_chat_pdf_exported","PDF exported."));
});
</script>

<script>
/* =====================================================================
   Convert / match / finalize / legacy analysis / approval / opportunity
   -- all existing endpoints, relocated into the right tabs.
   ===================================================================== */
document.getElementById("btnConvertQoyn").addEventListener("click", async () => {
  if (!LAST_PROJECT_ID) return;
  if (isConverted()){ setTabVisible("matching", true); showTab("matching"); renderProjectActions(); return; }
  const r = await postJson("phase3/company_project_convert_qoyn.php", { project_id: LAST_PROJECT_ID });
  if (!r.ok){ chatLuma(tFmt("company_phase3_chat_convert_failed", { err: (r.json.error || r.status) + (r.json.message ? " — " + r.json.message : "") })); return; }
  IS_CONVERTED = true;
  const sum = document.getElementById("conversionSummary");
  sum.hidden = false;
  sum.textContent = `Milestones ${r.json.milestones_created} · Tasks ${r.json.tasks_created} · Skills ${r.json.skills_created}` + (r.json.already_converted ? " (already converted)" : "");
  setTabVisible("matching", true);
  renderProjectActions();
  chatSys(r.json.already_converted ? "Already converted to QOYN" : "Converted to QOYN");
  chatLuma(`Converted to QOYN — ${r.json.milestones_created} milestones, ${r.json.tasks_created} tasks, ${r.json.skills_created} skills` + (r.json.already_converted ? " (already converted, nothing changed)." : ".") + "\nNext: review & approve the specification, then auto-assign students.", [
    { label:"Review & approve", fn:()=>{ showTab("tasks"); document.getElementById("btnLoadReview").click(); } },
    { label:"Auto Assign Students", fn:()=>document.getElementById("btnMatchPhase3").click() },
  ]);
  await loadMatches();
  await refreshApprovalStatus();
});

let __matchAnnounced = 0;
async function loadMatches(){
  if (!LAST_PROJECT_ID) return;
  const r = await getJson(`phase3/company_project_matches.php?id=${LAST_PROJECT_ID}`);
  if (!r.ok) return;
  setTabVisible("matching", true);
  const list = document.getElementById("matchList");
  if (!r.json.has_project_skill_data){ list.innerHTML = `<p class="muted" style="margin-top:12px;font-size:12.5px">${escHtml(r.json.message || "Not converted yet.")}</p>`; return; }
  if (!r.json.students.length){ list.innerHTML = `<p class="muted" style="margin-top:12px;font-size:12.5px">No matching students found yet.</p>`; return; }
  list.innerHTML = r.json.students.slice(0, 15).map(s => `
    <div class="match-item"><span>${escHtml(s.name)}${s.path_title ? " — " + escHtml(s.path_title) : ""}</span><span class="match-pct">${s.fit_percent}%</span></div>`).join("");
  if (__matchAnnounced !== LAST_PROJECT_ID){
    __matchAnnounced = LAST_PROJECT_ID;
    chatLuma(`Found ${r.json.students.length} candidate student(s). Top matches are in the Matching tab.`, [{ label:"Open Matching", fn:()=>showTab("matching") }]);
  }
}

document.getElementById("btnMatchPhase3").addEventListener("click", async ()=>{
  if(!ensureProjectIdFromStorage()){ chatLuma(tSafe("company_phase3_chat_save_project_first","Save the project first.")); return; }
  chatSys(tSafe("company_phase3_chat_auto_assigning","Auto-assigning students…"));
  const r = await postJson("phase3/match.php", { project_id: LAST_PROJECT_ID });
  if(!r.ok){ chatLuma(tFmt("company_phase3_chat_match_failed", { err: (r.json.error || r.status), msgSuffix: (r.json.message ? " — " + r.json.message : "") })); return; }
  if (r.json.project_id) setProjectId(r.json.project_id);
  const a = (r.json.match && Array.isArray(r.json.match.assignments)) ? r.json.match.assignments : (Array.isArray(r.json.assignments) ? r.json.assignments : []);
  chatLuma(tFmt("company_phase3_chat_auto_assign_complete", { n: a.length }));
  await loadMatches();
});

function resetStudentsMsg(t, ok){
  const el = document.getElementById("resetStudentsMsg");
  if (!el) return;
  el.hidden = !t;
  el.textContent = t || "";
  el.className = "statusline " + (ok === true ? "statusOk" : (ok === false ? "statusErr" : "muted"));
}
document.getElementById("btnResetPhase3Students").addEventListener("click", async ()=>{
  if(!ensureProjectIdFromStorage()){ chatLuma(tSafe("company_phase3_chat_save_project_first","Save the project first.")); return; }
  const confirmMsg = tSafe(
    "company_phase3_reset_students_confirm",
    "This permanently removes ALL student teams, task assignments, submissions, reviews and GitHub tracking for this project (including students who never started). The project's blueprint, tasks and requirements are kept. This cannot be undone. Continue?"
  );
  if (!window.confirm(confirmMsg)) return;

  const btn = document.getElementById("btnResetPhase3Students");
  btn.disabled = true;
  resetStudentsMsg(tSafe("company_phase3_reset_students_running","Resetting student Phase 3 state…"));
  const r = await postJson("phase3/reset_students.php", { project_id: LAST_PROJECT_ID });
  btn.disabled = false;

  if (!r.ok){
    resetStudentsMsg(tFmt("company_phase3_reset_students_failed", { err: (r.json.error || r.status) }), false);
    chatLuma(tFmt("company_phase3_reset_students_failed", { err: (r.json.error || r.status) }));
    return;
  }

  resetStudentsMsg(tSafe("company_phase3_reset_students_done","Student Phase 3 state reset. The project is ready to be matched again."), true);
  chatSys(tSafe("company_phase3_reset_students_done","Student Phase 3 state reset. The project is ready to be matched again."));

  // Reflect the clean state immediately: clear the cached match summary,
  // re-announce the next Auto Assign, and refresh the matching list +
  // approval/status chips from the backend (now authoritative/clean).
  const sum = document.getElementById("conversionSummary");
  if (sum) sum.hidden = true;
  const list = document.getElementById("matchList");
  if (list) list.innerHTML = "";
  __matchAnnounced = 0;
  await loadMatches();
  await refreshApprovalStatus();
  await hydrateProject();
});

/* Finalize & Publish — orchestrated with a real-progress modal.
   Each of the 4 steps maps to an ACTUAL completed operation:
     1 Preparing project        — resolve project id + CSRF token (frontend)
     2 Confirming assignments    — GET project_review_get.php (read-only check)
     3 Publishing project        — POST finalize.php  (THE single publish call)
     4 Updating student visibility — hydrateProject() re-reads the PUBLISHED status
   The percentage only advances when a step genuinely completes; the bar
   shows an indeterminate shimmer only while a step is actually in flight. */
const PUB_STEPS = [
  { label:"Preparing project" },
  { label:"Confirming assignments" },
  { label:"Publishing project" },
  { label:"Updating student visibility" },
];
let __publishInFlight = false;
let __publishDone = false;

function pubEl(id){ return document.getElementById(id); }
function publishModalShow(){
  pubEl("pubStepsList").innerHTML = PUB_STEPS.map((s,i) =>
    `<li id="pubStep${i}"><span class="st-ic">${i+1}</span><span>${escHtml(s.label)}</span><span class="st-note" id="pubStepNote${i}"></span></li>`).join("");
  pubEl("pubProgressCard").classList.remove("done");
  pubEl("pubBar").classList.remove("busy");
  pubEl("pubBarFill").style.width = "0%";
  pubEl("pubStateText").textContent = "0%";
  pubEl("pubStepCount").textContent = "Step 1 / " + PUB_STEPS.length;
  pubEl("pubStepLabel").textContent = PUB_STEPS[0].label + "…";
  pubEl("pubModalTitle").textContent = "Publishing project";
  pubEl("pubModalSub").textContent = "Making this project available to students…";
  pubEl("pubErrBox").hidden = true;
  pubEl("pubSuccessNote").hidden = true;
  pubEl("pubActions").hidden = true;
  pubEl("btnPublishRetry").hidden = false;
  pubEl("publishScrim").classList.add("show");
}
function publishModalHide(){ pubEl("publishScrim").classList.remove("show"); }

function publishSetStep(i, status, note){ // status: "active" | "done" | "error"
  const li = pubEl("pubStep" + i);
  if (li){
    li.classList.remove("active","done","error");
    li.classList.add(status);
    const ic = li.querySelector(".st-ic");
    if (ic) ic.textContent = status === "done" ? "✓" : (status === "error" ? "!" : String(i + 1));
  }
  if (note != null){ const n = pubEl("pubStepNote" + i); if (n) n.textContent = note ? "· " + note : ""; }

  const doneCount = PUB_STEPS.reduce((a,_,k) => {
    const e = pubEl("pubStep" + k); return a + (e && e.classList.contains("done") ? 1 : 0);
  }, 0);
  const pct = Math.round((doneCount / PUB_STEPS.length) * 100);
  pubEl("pubBarFill").style.width = pct + "%";
  pubEl("pubStateText").textContent = pct + "%";
  pubEl("pubStepCount").textContent = "Step " + Math.min(i + 1, PUB_STEPS.length) + " / " + PUB_STEPS.length;
  pubEl("pubBar").classList.toggle("busy", status === "active");
  if (status === "active") pubEl("pubStepLabel").textContent = PUB_STEPS[i].label + "…";
}

function publishShowSuccess(status){
  __publishDone = true;
  pubEl("pubProgressCard").classList.add("done");
  pubEl("pubBar").classList.remove("busy");
  pubEl("pubBarFill").style.width = "100%";
  pubEl("pubStateText").textContent = "100%";
  pubEl("pubStepLabel").textContent = tSafe("company_phase3_published_check","Published ✓");
  pubEl("pubModalTitle").textContent = tSafe("company_phase3_published_check","Published ✓");
  pubEl("pubModalSub").textContent = tFmt("company_phase3_publish_status_prefix", { status });
  const n = pubEl("pubSuccessNote");
  n.textContent = tSafe("company_phase3_publish_success_note","This project is now live and available to students. Assigned students can see their tasks and start working on them.");
  n.hidden = false;
  pubEl("btnPublishRetry").hidden = true;
  pubEl("pubActions").hidden = false;
}

function publishShowError(i, msg){
  publishSetStep(i, "error");
  pubEl("pubBar").classList.remove("busy");
  pubEl("pubStepLabel").textContent = tSafe("company_phase3_publish_stopped","Publish stopped");
  pubEl("pubModalTitle").textContent = tSafe("company_phase3_publish_failed_title","Publish failed");
  pubEl("pubModalSub").textContent = tSafe("company_phase3_publish_retry_safe","Nothing was left half-applied — you can retry safely.");
  const b = pubEl("pubErrBox");
  b.textContent = msg;
  b.hidden = false;
  pubEl("btnPublishRetry").hidden = false;
  pubEl("pubActions").hidden = false;
}

async function runFinalizePublish(){
  if (__publishInFlight) return;                       // hard guard — no double-submit / double-publish
  if (!ensureProjectIdFromStorage()){ chatLuma(tSafe("company_phase3_chat_save_project_first","Save the project first.")); return; }

  __publishInFlight = true;
  __publishDone = false;
  const btn = pubEl("btnFinalizePhase3");
  if (!btn.dataset.origLabel) btn.dataset.origLabel = btn.textContent;
  btn.disabled = true;
  btn.textContent = tSafe("company_phase3_publishing_ellipsis","Publishing…");
  publishModalShow();
  chatSys(tSafe("company_phase3_chat_finalizing","Finalizing & publishing…"));

  let step = 0;
  try {
    // 1 — Preparing project (frontend: project id + CSRF token must both exist)
    publishSetStep(0, "active");
    const pid = LAST_PROJECT_ID;
    const csrf = localStorage.getItem("csrf_token") || "";
    if (!pid) throw new Error(tSafe("company_phase3_err_no_project_selected","No project selected — save the project first."));
    if (!csrf) throw new Error(tSafe("company_phase3_err_missing_session","Missing session token — reload the page and sign in again."));
    publishSetStep(0, "done");

    // 2 — Confirming assignments (read-only; verifies the spec/tasks are in place)
    step = 1;
    publishSetStep(1, "active");
    const chk = await getJson(`phase3/project_review_get.php?project_id=${pid}`);
    if (!chk.ok) throw new Error(tFmt("company_phase3_err_confirm_state", { err: (chk.json.error || ("HTTP " + chk.status)) }));
    const nTasks = Array.isArray(chk.json.tasks) ? chk.json.tasks.length : 0;
    publishSetStep(1, "done", nTasks ? tFmt("company_phase3_n_tasks", { n: nTasks }) : "");

    // 3 — Publishing project (THE single publish request — one POST, ever)
    step = 2;
    publishSetStep(2, "active");
    const r = await postJson("phase3/finalize.php", { project_id: pid });
    if (!r.ok){
      const e = (r.json && r.json.error) ? r.json.error : ("HTTP " + r.status);
      const m = (r.json && r.json.message) ? " — " + r.json.message : "";
      throw new Error(e + m);
    }
    if (r.json.project_id) setProjectId(r.json.project_id);
    const status = r.json.status || "PUBLISHED";
    publishSetStep(2, "done", tFmt("company_phase3_status_prefix_short", { status }));

    // 4 — Updating student visibility (re-read the now-PUBLISHED project)
    step = 3;
    publishSetStep(3, "active");
    await hydrateProject();
    publishSetStep(3, "done");

    publishShowSuccess(status);
    chatSys(tSafe("company_phase3_chat_project_published","Project published"));
    chatLuma(tFmt("company_phase3_chat_published_note", { status }));
    btn.textContent = tSafe("company_phase3_published_check","Published ✓");                   // stays disabled — already published
  } catch (err){
    const msg = (err && err.message) ? err.message : String(err);
    publishShowError(step, msg);
    chatLuma(tFmt("company_phase3_chat_finalize_failed", { msg }));
    btn.disabled = false;                              // allow a safe retry
    btn.textContent = btn.dataset.origLabel || tSafe("company_phase3_finalize_publish_btn","Finalize & Publish");
  } finally {
    __publishInFlight = false;
  }
}

document.getElementById("btnFinalizePhase3").addEventListener("click", runFinalizePublish);
document.getElementById("btnPublishRetry").addEventListener("click", () => { if (!__publishInFlight) runFinalizePublish(); });
document.getElementById("btnPublishClose").addEventListener("click", () => {
  publishModalHide();
  if (!__publishDone){
    const btn = pubEl("btnFinalizePhase3");
    btn.disabled = false;
    btn.textContent = btn.dataset.origLabel || "Finalize & Publish";
  }
});

/* ---- legacy single-shot analysis (Overview tab) ---- */
document.getElementById("btnAnalyzePhase3").addEventListener("click", async ()=>{
  if(!ensureProjectIdFromStorage()){ legacyMsg(tSafe("company_phase3_chat_save_project_first","Save the project first."), false); return; }
  legacyMsg("Running legacy AI analysis…");
  const r = await postJson("phase3/architect.php", { project_id: LAST_PROJECT_ID });
  if(!r.ok){ legacyMsg("Legacy analysis failed: " + (r.json.error || r.status) + (r.json.message ? " — " + r.json.message : ""), false); return; }
  if (r.json.project_id) setProjectId(r.json.project_id);
  const n = (r.json.tasks_inserted || r.json.tasks_count || 0);
  legacyMsg("Legacy analysis done — " + n + " tasks. Approval reset.", true);
  document.getElementById("approvalStatusLabel").textContent = "not approved yet (regenerated)";
  chatSys(tFmt("company_phase3_chat_legacy_analysis_ran", { n }));
});
function legacyMsg(t, ok){ const el=document.getElementById("legacyAnalysisMsg"); if(!el)return; el.hidden=false; el.textContent=t||""; el.className="statusline "+(ok===true?"statusOk":(ok===false?"statusErr":"muted")); }

/* ---- specification review & approval (Tasks tab) ---- */
function reviewMsg(t, ok){ const el=document.getElementById("reviewMsg"); if(!el)return; el.textContent=t||""; el.className=(ok===true?"statusOk":(ok===false?"statusErr":"muted")); }
function updateApprovalLabel(project){
  document.getElementById("approvalStatusLabel").textContent =
    project.approved ? ("APPROVED at " + project.approved_at) : ("NOT APPROVED (status=" + project.status + ")");
}
async function refreshApprovalStatus(){
  if (!LAST_PROJECT_ID) return;
  try {
    const res = await fetch(`${API_BASE_PHASE3}/phase3/project_review_get.php?project_id=${LAST_PROJECT_ID}`, { credentials:"include" });
    const j = await res.json().catch(() => ({ ok:false }));
    if (j.ok && j.project) updateApprovalLabel(j.project);
  } catch (e) {}
}
document.getElementById("btnLoadReview").addEventListener("click", async ()=>{
  if(!ensureProjectIdFromStorage()){ reviewMsg(tSafe("company_phase3_chat_save_project_first","Save the project first."), false); return; }
  reviewMsg("Loading specification…");
  const res = await fetch(`${API_BASE_PHASE3}/phase3/project_review_get.php?project_id=${LAST_PROJECT_ID}`, { credentials:"include" });
  const j = await res.json();
  if(!j.ok){ reviewMsg("Load failed: " + (j.error || res.status), false); document.getElementById("reviewOut").textContent=""; return; }
  updateApprovalLabel(j.project);
  const lines = [];
  lines.push("Status: " + j.project.status);
  lines.push("Summary: " + (j.analysis.summary || "(none)"));
  lines.push(""); lines.push("Roles needed:");
  (j.roles_needed || []).forEach(r => lines.push("  - " + r.role_name + " (" + r.role_key + "): " + (r.why || "")));
  lines.push(""); lines.push("Requirements (" + (j.requirements || []).length + "):");
  (j.requirements || []).forEach(r => {
    lines.push("  [" + r.key + "] (" + r.type + ", " + r.source + ") " + (r.title || "") + " -- " + r.description);
    lines.push("    implemented by: " + (r.task_codes && r.task_codes.length ? r.task_codes.join(", ") : "(no task yet)"));
  });
  lines.push(""); lines.push("Tasks (" + j.tasks.length + "):");
  j.tasks.forEach(t => {
    lines.push("  [" + t.task_code + "] " + t.role_name + " -- " + t.description);
    lines.push("    depends on: " + (t.dependencies.length ? t.dependencies.join(", ") : "(none)"));
    lines.push("    implements: " + (t.requirement_ids && t.requirement_ids.length ? t.requirement_ids.join(", ") : "(none)"));
    lines.push("    acceptance: " + t.acceptance.join(" | "));
  });
  document.getElementById("reviewOut").textContent = lines.join("\n");
  reviewMsg("Loaded.", true);
});
document.getElementById("btnApproveSpec").addEventListener("click", async ()=>{
  if(!ensureProjectIdFromStorage()){ reviewMsg(tSafe("company_phase3_chat_save_project_first","Save the project first."), false); return; }
  reviewMsg("Approving specification…");
  const r = await postJson("phase3/project_approve.php", { project_id: LAST_PROJECT_ID });
  if(!r.ok){ reviewMsg("Approve failed: " + (r.json.error || r.status) + (r.json.message ? " — " + r.json.message : ""), false); return; }
  document.getElementById("approvalStatusLabel").textContent = "APPROVED (status=" + r.json.status + ")";
  reviewMsg("Approved — Auto Assign Students is now unlocked.", true);
  chatSys(tSafe("company_phase3_chat_spec_approved","Specification approved — Auto Assign unlocked."));
});

/* ---- Opportunity requirements & criteria (Overview > advanced) ---- */
function oppMsg(t, ok){ const el=document.getElementById("oppMsg"); if(!el)return; el.textContent=t||""; el.className="statusline "+(ok===true?"statusOk":(ok===false?"statusErr":"muted")); }
function getOppId(){ const v = parseInt(document.getElementById("oppId").value || "0", 10) || 0; if (!v) oppMsg("Enter an Opportunity ID first.", false); return v; }
document.getElementById("btnSaveOppSkills").addEventListener("click", async ()=>{
  const opportunity_id = getOppId(); if(!opportunity_id) return;
  const names = document.getElementById("oppSkills").value.split(",").map(s=>s.trim()).filter(Boolean);
  oppMsg("Saving skills…");
  const r = await postJson("company_opportunity_skills_save.php", { opportunity_id, skills: names.map(name => ({name})) });
  if(!r.ok){ oppMsg("Save failed: " + (r.json.error || r.status), false); return; }
  oppMsg("Skills saved (" + (r.json.skills || []).length + ").", true);
});
document.getElementById("btnLoadOppSkills").addEventListener("click", async ()=>{
  const opportunity_id = getOppId(); if(!opportunity_id) return;
  oppMsg("Loading skills…");
  const res = await fetch(`${API_BASE_PHASE3}/company_opportunity_skills_get.php?opportunity_id=${opportunity_id}`, { credentials:"include" });
  const j = await res.json().catch(()=>({ok:false}));
  if(!j.ok){ oppMsg("Load failed: " + (j.error || res.status), false); return; }
  document.getElementById("oppSkills").value = (j.skills || []).map(s=>s.name).join(", ");
  oppMsg("Skills loaded (" + (j.skills || []).length + ").", true);
});
document.getElementById("btnSaveOppCriteria").addEventListener("click", async ()=>{
  const opportunity_id = getOppId(); if(!opportunity_id) return;
  const lines = document.getElementById("oppCriteria").value.split("\n").map(s=>s.trim()).filter(Boolean);
  oppMsg("Saving criteria…");
  const r = await postJson("company_opportunity_criteria_save.php", { opportunity_id, criteria: lines });
  if(!r.ok){ oppMsg("Save failed: " + (r.json.error || r.status), false); return; }
  oppMsg("Criteria saved (" + (r.json.criteria || []).length + ").", true);
});
document.getElementById("btnLoadOppCriteria").addEventListener("click", async ()=>{
  const opportunity_id = getOppId(); if(!opportunity_id) return;
  oppMsg("Loading criteria…");
  const res = await fetch(`${API_BASE_PHASE3}/company_opportunity_criteria_get.php?opportunity_id=${opportunity_id}`, { credentials:"include" });
  const j = await res.json().catch(()=>({ok:false}));
  if(!j.ok){ oppMsg("Load failed: " + (j.error || res.status), false); return; }
  document.getElementById("oppCriteria").value = (j.criteria || []).map(c=>c.text).join("\n");
  oppMsg("Criteria loaded (" + (j.criteria || []).length + ").", true);
});
document.getElementById("btnRunOppAnalysis").addEventListener("click", async ()=>{
  const opportunity_id = getOppId(); if(!opportunity_id) return;
  oppMsg("Running AI opportunity analysis…");
  const r = await postJson("company_opportunity_ai_analyze.php", { opportunity_id });
  if(!r.ok){ oppMsg("Analysis failed: " + (r.json.error || r.status), false); return; }
  oppMsg("Analysis done (Career Path unchanged).", true);
  document.getElementById("oppAnalysisOut").textContent = JSON.stringify(r.json.analysis || {}, null, 2);
});

/* hidden label kept for the Arabic-UI fixer + legacy references */
(function(){ const s=document.createElement("span"); s.id="currentProjectIdLabel"; s.hidden=true; document.body.appendChild(s); })();

loadProjectSelector();
</script>

<script>
function fixPhase3ArabicUI(){
  const saveBtn = document.getElementById("btnSavePhase3");
  if(saveBtn && saveBtn.textContent.trim() === "حفظ Phase3"){
    saveBtn.textContent = (typeof t === "function") ? t("company_phase3_save_draft_btn") : "Save draft";
  }
}
fixPhase3ArabicUI();
const obs = new MutationObserver(() => fixPhase3ArabicUI());
obs.observe(document.body, { childList:true, subtree:true });
document.addEventListener("languageChanged", fixPhase3ArabicUI);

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
