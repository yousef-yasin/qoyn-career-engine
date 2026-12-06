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
  <title data-i18n="company_dashboard_title_tag">My Company</title>
  <script src="assets/js/i18n.js"></script>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

  <style>
    :root{
      --navy:#082d5f;
      --navy-2:#123d73;
      --blue:#2578ff;
      --bg:#eef1f8;
      --text:#0b2856;
      --muted:#64748b;
      --line:#e8edf5;
      --card:#ffffff;
      --shadow:0 1px 2px rgba(11,40,86,.04), 0 18px 45px rgba(11,40,86,.08);
      --soft-shadow:0 1px 2px rgba(11,40,86,.03), 0 10px 30px rgba(11,40,86,.06);
      --container:1320px;
      --radius:22px;
      --good:#1F8A5F;
      --good-bg:rgba(31,138,95,.10);
      --warn:#B26A00;
      --warn-bg:#fff5e0;
      --bad:#C0392B;
      --bad-bg:#FBE9E7;
    }

    *{box-sizing:border-box}

    body{
      margin:0;
      font-family:"Poppins",system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;
      color:var(--text);
      background:
        radial-gradient(circle at 92% 10%, rgba(37,120,255,.07), transparent 40%),
        linear-gradient(180deg,#f2f4fa 0%,#f8f9fd 100%);
      overflow-x:hidden;
      min-height:100vh;
    }

    /* ---------- Top navigation ---------- */
    .top-nav{position:sticky;top:0;left:0;width:100%;z-index:9999;background:#fff;border-bottom:1px solid var(--line)}
    .top-nav-inner{width:min(var(--container), calc(100% - 88px));margin:0 auto;height:76px;display:flex;align-items:center;gap:10px}
    .top-nav .logo{font-family:"Montserrat",sans-serif;font-weight:800;font-size:26px;letter-spacing:.5px;color:var(--navy);text-decoration:none;line-height:1;flex-shrink:0;margin-right:22px}
    .top-nav-links{display:flex;align-items:center;gap:4px;height:100%}
    .top-nav-link{
      display:inline-flex;align-items:center;gap:7px;height:100%;padding:0 13px;
      font-family:"Montserrat",sans-serif;font-weight:700;font-size:12.5px;color:#42526e;
      text-decoration:none;position:relative;border-radius:0;transition:.15s ease;white-space:nowrap;
    }
    .top-nav-link svg{width:16px;height:16px;stroke-width:1.9;flex-shrink:0}
    .top-nav-link:hover{color:var(--navy)}
    .top-nav-link.active{color:var(--blue)}
    .top-nav-link.active::after{content:"";position:absolute;left:13px;right:13px;bottom:0;height:2px;background:var(--blue);border-radius:2px 2px 0 0}
    .top-nav-link.disabled{color:#c3cbd9;pointer-events:none;cursor:default}
    .top-nav-spacer{flex:1}
    .top-nav-right{display:flex;align-items:center;gap:16px;flex-shrink:0}

    .meta-pill{display:inline-flex;align-items:flex-start;gap:8px;font-size:12px;font-weight:600;color:var(--muted);white-space:nowrap}
    .meta-pill.is-hidden{display:none}
    .meta-pill-icon{width:14px;height:14px;color:var(--navy);flex-shrink:0;margin-top:2px}
    .meta-pill-icon svg{width:100%;height:100%}
    .meta-pill-text{display:flex;flex-direction:column;gap:2px;line-height:1.25}
    .meta-pill-date{font-weight:700;color:var(--navy);font-size:12px}
    .meta-pill-model{font-size:11px;color:var(--muted)}

    main{width:min(var(--container), calc(100% - 88px));margin:0 auto;padding:26px 0 64px;display:flex;flex-direction:column;gap:22px}

    .page-head h1{margin:0 0 4px;font-family:"Montserrat",sans-serif;font-size:26px;font-weight:900;color:var(--navy);letter-spacing:-.5px}
    .page-head p{margin:0;color:var(--muted);font-size:13px;max-width:60ch;line-height:1.6}

    .btn{
      display:inline-flex;align-items:center;justify-content:center;gap:8px;
      padding:12px 20px;border-radius:999px;text-decoration:none;cursor:pointer;user-select:none;
      font-family:"Montserrat",sans-serif;font-weight:800;font-size:13px;border:1px solid transparent;
      background:var(--navy);color:#fff;box-shadow:0 14px 28px rgba(8,45,95,.18);
      transition:transform .18s ease, box-shadow .18s ease, background .18s ease, border-color .18s ease;
    }
    .btn:hover{transform:translateY(-2px);background:var(--navy-2);box-shadow:0 18px 38px rgba(8,45,95,.22)}
    .btn.secondary{background:#fff;color:var(--navy);border:1px solid #dbe5f4;box-shadow:0 8px 22px rgba(8,45,95,.04)}
    .btn.secondary:hover{background:#f7faff;border-color:#bfd2ee}
    .btn.small{padding:9px 16px;font-size:12px;border-radius:10px}
    .btn:disabled{opacity:.5;cursor:not-allowed;transform:none !important;box-shadow:none !important}

    .btn-ic{padding-left:38px;position:relative}
    .btn-ic::before{
      content:"";position:absolute;left:16px;top:50%;width:15px;height:15px;transform:translateY(-50%);
      background-size:contain;background-repeat:no-repeat;background-position:center;
    }
    #runAnalysisBtn.btn-ic::before{
      background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='white'%3E%3Cpath d='M12 2l1.8 5.7L19 9l-5.2 1.8L12 16l-1.8-5.2L5 9l5.2-1.3L12 2Z'/%3E%3C/svg%3E");
    }

    /* ---------- Icon buttons (pencil / check / cross) ---------- */
    .icon-btn{
      width:26px;height:26px;border-radius:8px;border:1px solid var(--line);background:#fff;color:var(--muted);
      display:inline-grid;place-items:center;cursor:pointer;flex-shrink:0;padding:0;
      transition:.18s ease;opacity:.55;
    }
    .icon-btn svg{width:13px;height:13px;stroke-width:2.4}
    .icon-btn:hover,.icon-btn:focus-visible{opacity:1;border-color:var(--navy);color:var(--navy)}
    .icon-btn.save{color:var(--good);border-color:rgba(31,138,95,.3);opacity:1}
    .icon-btn.save:hover{background:var(--good);color:#fff;border-color:var(--good)}
    .icon-btn.cancel{color:var(--bad);border-color:rgba(192,57,43,.3);opacity:1}
    .icon-btn.cancel:hover{background:var(--bad);color:#fff;border-color:var(--bad)}

    /* ---------- Company hero card ---------- */
    .company-hero{
      background:rgba(255,255,255,.97);border:1px solid var(--line);border-radius:var(--radius);
      box-shadow:var(--shadow);display:flex;align-items:stretch;overflow:hidden;
    }

    .hero-photo-panel{
      position:relative;flex:0 0 240px;background:linear-gradient(165deg,var(--navy),var(--navy-2));
      display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;padding:30px 24px;overflow:hidden;text-align:center;
    }

    .logo-wrap-company{position:relative;flex-shrink:0}
    .company-logo{
      width:110px;height:110px;border-radius:50%;background:linear-gradient(135deg,var(--navy-2),var(--navy));
      color:#fff;display:grid;place-items:center;font-family:"Montserrat",sans-serif;font-weight:900;font-size:34px;
      box-shadow:0 14px 34px rgba(0,0,0,.28);overflow:hidden;border:4px solid rgba(255,255,255,.9);
    }
    .company-logo img{width:100%;height:100%;object-fit:cover;display:block}
    .logo-edit-btn{
      position:absolute;bottom:0;right:0;width:30px;height:30px;border-radius:50%;
      background:var(--blue);color:#fff;border:3px solid #fff;display:grid;place-items:center;cursor:pointer;
      box-shadow:0 8px 18px rgba(0,0,0,.3);transition:.18s ease;
    }
    .logo-edit-btn:hover{background:#1a63e0;transform:scale(1.06)}
    .logo-edit-btn svg{width:12px;height:12px;stroke-width:2.4}

    .hero-photo-name{font-family:"Montserrat",sans-serif;font-weight:800;font-size:15px;color:#fff}
    .status-badge{display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:999px;font-size:10.5px;font-weight:800;text-transform:uppercase;letter-spacing:.3px}
    .status-badge.active{background:var(--good-bg);color:var(--good)}
    .status-badge.inactive,.status-badge.pending{background:var(--warn-bg);color:var(--warn)}

    .profile-ai-banner{display:flex;align-items:center;gap:14px;padding:16px 20px;border-radius:var(--radius);border:1px solid var(--line);margin-bottom:20px}
    .profile-ai-banner.analyzed{background:var(--good-bg);border-color:rgba(31,138,95,.25)}
    .profile-ai-banner.pending{background:var(--warn-bg);border-color:rgba(178,106,0,.25)}
    .profile-ai-banner.failed{background:var(--bad-bg);border-color:rgba(192,57,43,.25)}
    .profile-ai-banner-icon{width:34px;height:34px;border-radius:10px;display:grid;place-items:center;flex-shrink:0}
    .profile-ai-banner-icon svg{width:18px;height:18px;stroke-width:2}
    .profile-ai-banner.analyzed .profile-ai-banner-icon{background:#fff;color:var(--good)}
    .profile-ai-banner.pending .profile-ai-banner-icon{background:#fff;color:var(--warn)}
    .profile-ai-banner.failed .profile-ai-banner-icon{background:#fff;color:var(--bad)}
    .profile-ai-banner-title{font-family:"Montserrat",sans-serif;font-weight:800;font-size:13.5px}
    .profile-ai-banner.analyzed .profile-ai-banner-title{color:var(--good)}
    .profile-ai-banner.pending .profile-ai-banner-title{color:var(--warn)}
    .profile-ai-banner.failed .profile-ai-banner-title{color:var(--bad)}
    .profile-ai-banner-sub{font-size:11.5px;color:var(--muted, #5b6b85);margin-top:2px}

    .roles-list{display:flex;flex-direction:column;gap:10px;margin-top:14px}
    .role-item{border:1px solid var(--line);border-radius:12px;padding:14px 16px;background:#fbfcff}
    .role-item-top{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
    .role-title{font-family:"Montserrat",sans-serif;font-weight:800;font-size:13.5px;color:var(--navy)}
    .role-tags{display:flex;gap:6px;flex-wrap:wrap}
    .role-tag{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.3px;padding:3px 9px;border-radius:999px;background:#eaf2ff;color:var(--blue)}
    .role-desc{font-size:11.8px;color:#455063;margin-top:6px;line-height:1.5}
    .role-extra{font-size:11px;color:var(--muted, #5b6b85);margin-top:6px}

    .hero-content{flex:1;min-width:0;display:flex;align-items:center;gap:30px;padding:28px 32px;flex-wrap:wrap}
    .hero-main{flex:1;min-width:240px}
    .hero-field{margin-bottom:8px}
    .hero-field .field-row{display:flex;align-items:center;gap:10px}
    .hero-field.name-field .field-row{align-items:center}
    .hero-field h1.field-display{margin:0;font-family:"Montserrat",sans-serif;font-size:24px;font-weight:800;color:var(--navy);letter-spacing:-.3px}
    .hero-field p.field-display{margin:0;font-size:13px;line-height:1.8;color:var(--muted);max-width:560px}
    .hero-field .field-display.placeholder{color:#b2bccb;font-style:italic}

    .hero-meta-row{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-top:12px;font-size:12px;color:var(--muted);font-weight:600}
    .hero-meta-item{display:inline-flex;align-items:center;gap:6px}
    .hero-meta-item svg{width:14px;height:14px;color:#9aa6b6;flex-shrink:0}
    .hero-meta-dot{color:#c3cbd9}

    /* ---------- Right: completion + save ---------- */
    .hero-divider{width:1px;align-self:stretch;background:var(--line);flex-shrink:0}
    .hero-right{display:flex;align-items:center;gap:20px;flex-shrink:0;flex-wrap:wrap;position:relative}
    .completion-ring{position:relative;width:104px;height:104px;flex-shrink:0}
    .completion-ring svg{width:100%;height:100%;transform:rotate(-90deg)}
    .completion-ring circle{fill:none;stroke-width:9}
    .completion-ring .ring-bg{stroke:#eaf1ff}
    .completion-ring .ring-fg{stroke:var(--blue);stroke-linecap:round;transition:stroke-dashoffset .5s ease}
    .completion-ring-label{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center}
    .completion-ring-pct{font-family:"Montserrat",sans-serif;font-weight:800;font-size:21px;color:var(--navy);line-height:1}
    .completion-ring-sub{font-size:9px;color:var(--muted);font-weight:700;text-transform:uppercase;letter-spacing:.3px;margin-top:3px}
    .completion-copy{max-width:180px}
    .completion-copy h3{margin:0 0 5px;font-family:"Montserrat",sans-serif;font-size:14px;font-weight:800;color:var(--navy)}
    .completion-copy p{margin:0;font-size:12px;line-height:1.6;color:var(--muted)}
    .hero-spark{width:120px;height:48px;flex-shrink:0;align-self:flex-end}
    .hero-spark svg{width:100%;height:100%;display:block}
    .hero-save-btn{display:none;gap:8px}
    .hero-save-btn.show{display:flex}

    /* ---------- Field editors (shared: hero + grid) ---------- */
    .field-input,.field-textarea{
      width:100%;padding:9px 11px;border:1px solid #cfd8e6;border-radius:9px;outline:none;background:#fff;
      font-family:inherit;font-size:13px;color:var(--text);transition:.18s ease;
    }
    .field-input:focus,.field-textarea:focus{border-color:var(--navy);box-shadow:0 0 0 3px rgba(8,45,95,.1)}
    .field-textarea{resize:vertical;min-height:64px;line-height:1.6}
    .field-editor{display:flex;align-items:flex-start;gap:6px;width:100%}
    .field-editor-controls{display:flex;gap:4px;flex-shrink:0;padding-top:1px}
    .field-error-msg{font-size:10.5px;color:var(--bad);font-weight:700;margin-top:5px}

    /* ---------- Field grid ---------- */
    .fields-panel{background:rgba(255,255,255,.97);border:1px solid var(--line);border-radius:var(--radius);box-shadow:var(--shadow);padding:26px 30px}
    .fields-panel-head{display:flex;align-items:center;justify-content:space-between;margin:0 0 8px;flex-wrap:wrap;gap:12px}
    .fields-panel-head-left{display:flex;align-items:center;gap:12px}
    .fields-panel-icon{width:36px;height:36px;border-radius:10px;background:#eaf2ff;color:var(--blue);display:grid;place-items:center;flex-shrink:0}
    .fields-panel-icon svg{width:17px;height:17px;stroke-width:2}
    .fields-panel-title{font-family:"Montserrat",sans-serif;font-weight:800;color:var(--navy);font-size:16px;margin:0}

    .company-fields-top{display:grid;grid-template-columns:repeat(4,1fr);gap:8px 28px;padding-top:14px}
    .company-fields-long{display:grid;grid-template-columns:repeat(3,1fr);gap:8px 28px;padding-top:14px;border-top:1px solid #f1f4fa;margin-top:6px}
    .field-item{display:flex;gap:11px;min-width:0;padding:12px 0}
    .field-icon{width:34px;height:34px;border-radius:10px;background:#eaf2ff;color:var(--blue);display:grid;place-items:center;flex-shrink:0}
    .field-icon svg{width:16px;height:16px;stroke-width:2}
    .field-item-body{min-width:0;flex:1}
    .field-label{font-size:10.5px;font-weight:700;letter-spacing:.2px;color:#9aa6b6;display:block;margin-bottom:4px}
    .field-item .field-row{display:flex;align-items:flex-start;gap:8px;min-height:20px}
    .field-value{font-size:13px;font-weight:700;color:var(--text);overflow-wrap:anywhere;line-height:1.55}
    .field-value.placeholder{color:#b2bccb;font-weight:500;font-style:italic}
    .field-value a{color:var(--blue);text-decoration:none;font-weight:700}
    .field-value a:hover{text-decoration:underline}
    .field-item.readonly .field-row{opacity:.85}
    .field-item .icon-btn{margin-top:1px}

    /* ---------- Stats / KPI cards ---------- */
    .stats-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px}
    .stat-card{
      background:rgba(255,255,255,.96);border:1px solid var(--line);border-radius:18px;
      box-shadow:var(--soft-shadow);padding:18px 20px;display:flex;flex-direction:column;gap:10px;overflow:hidden;position:relative;
      transition:transform .25s cubic-bezier(.16,1,.3,1),box-shadow .25s cubic-bezier(.16,1,.3,1);
    }
    .stat-card:hover{transform:translateY(-4px);box-shadow:var(--shadow)}
    .stat-icon{width:44px;height:44px;border-radius:12px;display:grid;place-items:center;flex:0 0 auto}
    .stat-icon svg{width:20px;height:20px;stroke-width:2.2}
    .stat-icon.purple{background:#f0eafe;color:#755cff}
    .stat-icon.gold{background:#fff5e5;color:#e09a00}
    .stat-icon.blue{background:#eaf4ff;color:#277bdc}
    .stat-icon.green{background:#e7fbf3;color:#25ad86}
    .stat-label{font-size:12px;color:var(--navy);font-weight:800;font-family:"Montserrat",sans-serif}
    .stat-number{font-family:"Montserrat",sans-serif;font-weight:800;font-size:24px;line-height:1;color:var(--navy);margin-top:2px}
    .stat-caption{font-size:11.5px;color:var(--muted);font-weight:500}
    .stat-spark{width:100%;height:30px;margin-top:auto}
    .stat-spark svg{width:100%;height:100%;display:block}

    /* ---------- Bottom matched-section panels ---------- */
    .bottom-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:start}
    .match-panel{background:rgba(255,255,255,.97);border:1px solid var(--line);border-radius:var(--radius);box-shadow:var(--shadow);padding:22px 24px}
    .match-panel-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:6px;flex-wrap:wrap}
    .match-panel-head-left{display:flex;align-items:center;gap:11px}
    .match-panel-icon{width:34px;height:34px;border-radius:10px;background:#eaf2ff;color:var(--blue);display:grid;place-items:center;flex-shrink:0}
    .match-panel-icon svg{width:16px;height:16px;stroke-width:2}
    .match-panel-title{font-family:"Montserrat",sans-serif;font-weight:800;color:var(--navy);font-size:15px;margin:0}
    .match-panel-view-all{padding:8px 14px;font-size:11.5px}

    .match-row{display:flex;align-items:center;gap:12px;padding:14px 0;border-top:1px solid #f1f4fa}
    .match-row:first-of-type{border-top:none}
    .match-row-icon{width:42px;height:42px;border-radius:12px;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0}
    .match-row-icon svg{width:19px;height:19px}
    .match-row-avatar{width:42px;height:42px;border-radius:50%;overflow:hidden;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;background:#eef1f7;position:relative}
    .match-row-avatar img{width:100%;height:100%;object-fit:cover;display:block}
    .match-row-avatar-fallback{width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-family:"Montserrat",sans-serif;font-weight:800;font-size:15px}
    .match-row-rank{position:absolute;top:-4px;left:-4px;width:18px;height:18px;border-radius:6px;display:inline-flex;align-items:center;justify-content:center;font-family:"Montserrat",sans-serif;font-weight:800;font-size:9.5px;color:#fff;box-shadow:0 0 0 2px #fff}
    .match-row-main{flex:1;min-width:0;display:flex;flex-direction:column;gap:2px}
    .match-row-title{font-family:"Montserrat",sans-serif;font-weight:800;font-size:13.5px;color:var(--navy)}
    .match-row-sub{font-size:11px;color:var(--muted);display:flex;align-items:center;gap:4px;flex-wrap:wrap}
    .match-row-sub svg{width:11px;height:11px;flex-shrink:0}
    .match-row-tags{display:flex;flex-wrap:wrap;gap:5px;margin-top:3px}
    .row-pill{display:inline-flex;align-items:center;padding:3px 9px;border-radius:999px;background:#f1f4fa;color:var(--navy);font-size:10px;font-weight:700}
    .row-pill.good{background:var(--good-bg);color:var(--good)}
    .ring{border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0}
    .ring-inner{border-radius:50%;background:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;line-height:1.05}
    .match-row-ring{width:46px;height:46px;flex-shrink:0}
    .match-row-ring .ring-inner{width:35px;height:35px}
    .match-row-ring-num{font-family:"Montserrat",sans-serif;font-weight:800;font-size:12px}
    .match-row-ring-sub{font-size:7px;color:var(--muted);font-weight:700}
    .match-row-pct{display:flex;flex-direction:column;align-items:flex-end;gap:0;flex-shrink:0;min-width:44px}
    .match-row-pct-num{font-family:"Montserrat",sans-serif;font-weight:800;font-size:15px;color:var(--navy)}
    .match-row-pct-sub{font-size:10px;color:var(--muted);font-weight:600}
    .match-row-arrow{width:26px;height:26px;border-radius:50%;background:#f6f8fc;color:#9aa6b6;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0}
    .match-row-arrow svg{width:13px;height:13px}
    .match-row-btn{padding:8px 14px;font-size:11px;flex-shrink:0}
    .empty{padding:18px 4px;color:#8894a8;font-size:13px}

    @media(max-width:1050px){
      main{width:calc(100% - 36px);padding-top:22px}
      .stats-grid{grid-template-columns:repeat(2,1fr)}
      .bottom-grid{grid-template-columns:1fr}
      .top-nav-inner{width:calc(100% - 36px)}
      .top-nav-links{overflow-x:auto}
    }
    @media(max-width:800px){
      .company-fields-top{grid-template-columns:repeat(2,1fr)}
      .company-fields-long{grid-template-columns:1fr}
      .company-hero{flex-direction:column;align-items:stretch}
      .hero-photo-panel{flex:0 0 auto;flex-direction:row;padding:20px 24px;gap:16px}
      .hero-content{flex-direction:column;align-items:stretch;gap:20px}
      .hero-divider{width:100%;height:1px}
      .hero-right{flex-wrap:wrap;justify-content:flex-start;width:100%}
    }
    @media(max-width:650px){
      .top-nav-inner{padding:0}
      .top-nav .logo{font-size:22px;margin-right:10px}
      .top-nav-right .meta-pill{display:none}
      .stats-grid{grid-template-columns:1fr}
      .company-fields-top{grid-template-columns:1fr}
      .hero-content{padding:22px 20px}
      .fields-panel{padding:20px 18px}
      .company-logo{width:88px;height:88px;font-size:26px}
    }
    .lang-dropdown{position:relative;display:inline-flex;align-items:center;justify-content:center}
    .lang-switch{position:relative;width:86px;height:46px;border-radius:999px;background:linear-gradient(180deg,#f4f6fa 0%,#e9edf3 100%);border:1px solid rgba(8,42,94,.10);box-shadow:inset 0 2px 4px rgba(255,255,255,.75),0 8px 18px rgba(15,23,42,.06);display:flex;align-items:center;justify-content:space-between;padding:5px;overflow:hidden;direction:ltr;flex-shrink:0}
    .lang-switch-thumb{position:absolute;top:5px;left:5px;width:36px;height:36px;border-radius:50%;background:var(--navy);box-shadow:0 8px 18px rgba(8,42,94,.28),inset 0 1px 0 rgba(255,255,255,.20);transition:left .28s ease;z-index:1}
    .lang-switch.is-ar .lang-switch-thumb{left:45px}
    .lang-option{position:relative;z-index:2;width:36px;height:36px;border:none;background:transparent;border-radius:50%;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;font-family:"Montserrat",sans-serif;font-size:14px;font-weight:800;letter-spacing:.2px;color:rgba(8,42,94,.42);transition:color .22s ease,transform .18s ease}
    .lang-option:hover{transform:scale(1.04)}
    .lang-option.active{color:#fff}
    body{direction:ltr}
  </style>
</head>
<body>

  <header class="top-nav">
    <div class="top-nav-inner">
      <a class="logo" href="company.php">QOYN</a>
      <nav class="top-nav-links">
         <a class="top-nav-link" href="company.php">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/></svg>
          <span data-i18n="back">Back</span>
        </a>





      </nav>
      <div class="top-nav-spacer"></div>
      <div class="top-nav-right">
        <div class="lang-dropdown" id="langDropdown">
          <div class="lang-switch" id="langSwitch" role="tablist" aria-label="Language switcher">
            <span class="lang-switch-thumb" id="langSwitchThumb"></span>
            <button class="lang-option" id="langOptionEn" data-lang="en" type="button" role="tab" aria-selected="true">EN</button>
            <button class="lang-option" id="langOptionAr" data-lang="ar" type="button" role="tab" aria-selected="false">AR</button>
          </div>
        </div>
        <span class="meta-pill is-hidden" id="analysisMetaPill">
          <span class="meta-pill-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4.5" width="18" height="16" rx="2.5"/><path d="M3 9.5h18"/><path d="M8 3v3M16 3v3"/></svg></span>
          <span class="meta-pill-text">
            <span class="meta-pill-date" id="analysisMetaDate"></span>
            <span class="meta-pill-model" id="analysisMetaModel"></span>
          </span>
        </span>
        <button class="btn btn-ic" id="runAnalysisBtn" type="button" data-i18n="company_dashboard_run_analysis_btn">Run Analysis</button>
      </div>
    </div>
  </header>

  <main>

    <div class="page-head">
      <h1 data-i18n="company_dashboard_page_title">Company Dashboard</h1>
      <p data-i18n="company_dashboard_page_desc">Manage your company profile, track performance, and see your top matches — all in one place.</p>
    </div>

    <section class="company-hero" id="companyHero">
      <div class="hero-photo-panel">
        <div class="logo-wrap-company">
          <div class="company-logo" id="companyLogo" aria-hidden="true"></div>
          <button class="logo-edit-btn" id="logoEditBtn" type="button" aria-label="Change logo">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M4 8h3l1.6-2.4A2 2 0 0 1 10.3 4.6h3.4a2 2 0 0 1 1.7 1L17 8h3a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-9a2 2 0 0 1 2-2Z"/><circle cx="12" cy="13.5" r="3.5"/></svg>
          </button>
          <input type="file" id="logoFileInput" accept="image/png,image/jpeg,image/webp" hidden>
        </div>
        <div class="hero-photo-name" id="heroPhotoName"></div>
        <span class="status-badge" id="companyStatus"></span>
      </div>

      <div class="hero-content">
        <div class="hero-main">
          <div class="hero-field name-field" data-field-key="name">
            <div class="field-row">
              <h1 class="field-display" id="disp_name" data-i18n="company_dashboard_loading_ellipsis">Loading…</h1>
            </div>
          </div>

          <div class="hero-field" data-field-key="description">
            <div class="field-row">
              <p class="field-display" id="disp_description"></p>
            </div>
          </div>

          <div class="hero-meta-row" id="heroMetaRow"></div>
        </div>

        <div class="hero-divider"></div>

        <div class="hero-right">
          <div class="completion-ring" aria-label="Profile completion">
            <svg viewBox="0 0 100 100">
              <circle class="ring-bg" cx="50" cy="50" r="42"/>
              <circle class="ring-fg" id="ringFg" cx="50" cy="50" r="42"/>
            </svg>
            <div class="completion-ring-label">
              <span class="completion-ring-pct" id="completionPct">0%</span>
              <span class="completion-ring-sub" data-i18n="company_dashboard_complete_label">Complete</span>
            </div>
          </div>
          <div class="completion-copy">
            <h3 data-i18n="company_dashboard_profile_completion_title">Profile Completion</h3>
            <p id="completionCopyText"></p>
          </div>
          <div class="hero-spark" aria-hidden="true">
            <svg viewBox="0 0 120 48" fill="none">
              <path d="M2 34 16 30 30 38 44 22 58 26 72 14 86 18 100 6 118 4" stroke="#2578ff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" opacity=".55"/>
              <circle cx="118" cy="4" r="3.2" fill="#2578ff"/>
            </svg>
          </div>
          <button class="btn small hero-save-btn" id="heroSaveBtn" type="button">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="m5 13 4 4L19 7"/></svg>
            <span data-i18n="company_dashboard_save_btn">Save</span>
          </button>
        </div>
      </div>
    </section>

    <section class="profile-ai-banner" id="profileAiBanner" hidden>
      <div class="profile-ai-banner-icon" id="profileAiBannerIcon"></div>
      <div class="profile-ai-banner-text">
        <div class="profile-ai-banner-title" id="profileAiBannerTitle"></div>
        <div class="profile-ai-banner-sub" id="profileAiBannerSub"></div>
      </div>
    </section>

    <section class="stats-grid" aria-label="Company statistics">
      <div class="stat-card">
        <div class="stat-icon purple"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M9 6V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v1"/><rect x="3" y="6" width="18" height="14" rx="2"/><path d="M3 12h18"/></svg></div>
        <div>
          <div class="stat-label" data-i18n="company_dashboard_stat_total_paths">Total Paths</div>
          <span class="stat-number" id="statTotalPaths">—</span>
          <div class="stat-caption" data-i18n="company_dashboard_stat_total_paths_caption">All learning paths</div>
        </div>
        <div class="stat-spark" aria-hidden="true"><svg viewBox="0 0 200 40" fill="none"><path d="M2 26 20 20 38 24 56 12 74 18 92 8 110 14 128 4 146 10 200 2" stroke="#755cff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon gold"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M13 2 3 14h7l-1 8 11-13h-7l1-7Z"/></svg></div>
        <div>
          <div class="stat-label" data-i18n="company_dashboard_stat_active_paths">Active Paths</div>
          <span class="stat-number" id="statActivePaths">—</span>
          <div class="stat-caption" data-i18n="company_dashboard_stat_active_paths_caption">Currently active</div>
        </div>
        <div class="stat-spark" aria-hidden="true"><svg viewBox="0 0 200 40" fill="none"><path d="M2 22 20 28 38 14 56 20 74 6 92 12 110 8 128 16 200 4" stroke="#e09a00" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon blue"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div>
        <div>
          <div class="stat-label" data-i18n="company_dashboard_stat_applicants">Applicants</div>
          <span class="stat-number" id="statApplicants">—</span>
          <div class="stat-caption" data-i18n="company_dashboard_stat_applicants_caption">Total applicants</div>
        </div>
        <div class="stat-spark" aria-hidden="true"><svg viewBox="0 0 200 40" fill="none"><path d="M2 20 200 20" stroke="#277bdc" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M16 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="9.5" cy="7" r="4"/><path d="M17 11l2 2 4-4"/></svg></div>
        <div>
          <div class="stat-label" data-i18n="company_dashboard_stat_matched">Matched</div>
          <span class="stat-number" id="statMatchedStudents">—</span>
          <div class="stat-caption" data-i18n="company_dashboard_stat_matched_caption">High potential matches</div>
        </div>
        <div class="stat-spark" aria-hidden="true"><svg viewBox="0 0 200 40" fill="none"><path d="M2 32 20 24 38 27 56 16 74 20 92 10 110 12 128 2 200 2" stroke="#25ad86" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
      </div>
    </section>

    <section class="fields-panel">
      <div class="fields-panel-head">
        <div class="fields-panel-head-left">
          <div class="fields-panel-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M4 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M14 9h4a2 2 0 0 1 2 2v10"/><path d="M9 7h.01M9 11h.01M9 15h.01"/><path d="M2 21h20"/></svg></div>
          <h2 class="fields-panel-title" data-i18n="company_dashboard_company_info_title">Company Information</h2>
        </div>
        <button class="btn secondary small" id="editInfoBtn" type="button" style="display:none" disabled aria-hidden="true">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
          Edit Information
        </button>
      </div>
      <div class="company-fields-top" id="companyFieldsTop"></div>
      <div class="company-fields-long" id="companyFieldsLong"></div>
    </section>

    <section class="fields-panel" id="rolesPanel">
      <div class="fields-panel-head">
        <div class="fields-panel-head-left">
          <div class="fields-panel-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m17 11 2 2 4-4"/></svg></div>
          <h2 class="fields-panel-title" data-i18n="company_dashboard_job_roles_title">Job Roles / Open Positions</h2>
        </div>
      </div>
      <div id="rolesList" class="roles-list"></div>
      <div class="empty" id="rolesEmpty" data-i18n="company_dashboard_no_roles">No job roles extracted from your company profile yet.</div>
    </section>

    <section class="bottom-grid">
      <div class="match-panel">
        <div class="match-panel-head">
          <div class="match-panel-head-left">
            <span class="match-panel-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4h6a4 4 0 0 1 4 4v13a3 3 0 0 0-3-3H2V4Z"/><path d="M22 4h-6a4 4 0 0 0-4 4v13a3 3 0 0 1 3-3h7V4Z"/></svg></span>
            <h2 class="match-panel-title" data-i18n="company_dashboard_top_paths_title">Top Matched Learning Paths</h2>
          </div>
          <a class="btn secondary match-panel-view-all" href="company_results.php"><span data-i18n="company_dashboard_view_all_paths">View All Paths</span> <span aria-hidden="true">→</span></a>
        </div>
        <div id="topPathsBody">
          <div class="empty" id="topPathsEmpty" data-i18n="company_dashboard_no_path_matches">No path matches on record yet.</div>
        </div>
      </div>

      <div class="match-panel">
        <div class="match-panel-head">
          <div class="match-panel-head-left">
            <span class="match-panel-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="8.5" cy="8" r="3.2"/><path d="M2 20c0-3.4 2.9-5.7 6.5-5.7S15 16.6 15 20"/><circle cx="17" cy="9" r="2.4"/><path d="M13.8 20c.3-2.6 2.2-4.4 4.9-4.4"/></svg></span>
            <h2 class="match-panel-title" data-i18n="company_dashboard_top_students_title">Top Matched Students</h2>
          </div>
          <a class="btn secondary match-panel-view-all" href="company_results.php"><span data-i18n="company_dashboard_view_all_students">View All Students</span> <span aria-hidden="true">→</span></a>
        </div>
        <div id="topStudentsBody">
          <div class="empty" id="topStudentsEmpty" data-i18n="company_dashboard_no_matched_students">No matched students yet.</div>
        </div>
      </div>
    </section>

  </main>

<script>
const API = "/utbn-backend/api";

function esc(s){
  return String(s ?? "").replace(/[&<>"']/g, m => ({
    "&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#039;"
  }[m]));
}

function tSafe(key, fallback){ return (typeof t === "function") ? t(key) : (fallback ?? key); }
function tFmt(key, vars, fallback){
  let s = tSafe(key, fallback);
  Object.keys(vars || {}).forEach(k => { s = s.replace(new RegExp("\\{" + k + "\\}", "g"), vars[k]); });
  return s;
}
function fieldLabel(key){
  const def = FIELD_BY_KEY[key];
  return tSafe("company_dashboard_field_" + key, def ? def.label : key);
}

function initialsFrom(name){
  const parts = String(name || "").trim().split(/\s+/).filter(Boolean);
  const first = parts[0] ? parts[0][0] : "";
  const second = parts.length > 1 ? parts[1][0] : "";
  return (first + second).toUpperCase() || "?";
}

const PENCIL_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>';
const CHECK_SVG  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="m5 13 4 4L19 7"/></svg>';
const CROSS_SVG  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';

/* =========================================================
   Field registry. `key` matches the field name used by
   company_dashboard_get.php's response ("company" object).
   POST_KEY_OVERRIDES covers the two spots where the save
   endpoint (company_profile_update.php) expects a different
   key name than the GET response uses.
   ========================================================= */
// Each grid field's icon is purely decorative (matches the design
// reference) and carries no behavior of its own.
const FIELD_ICONS = {
  industry:            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M22 10v6M2 10l10-5 10 5-10 5-10-5Z"/><path d="M6 12v5c0 1.1 2.7 3 6 3s6-1.9 6-3v-5"/></svg>',
  size:                 '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
  location:             '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 21s-7-5.2-9.3-9.5C1.2 8 2.8 4.5 6.2 4a4.9 4.9 0 0 1 5.8 3 4.9 4.9 0 0 1 5.8-3c3.4.5 5 4 3.5 7.5C19 15.8 12 21 12 21Z"/></svg>',
  website_url:          '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>',
  email:                '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg>',
  phone:                '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6 19.8 19.8 0 0 1-3.1-8.7A2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .3 2 .7 3a2 2 0 0 1-.5 2.1L8 10.1a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2-.5c1 .3 2 .5 3 .7a2 2 0 0 1 1.7 2Z"/></svg>',
  founded_year:         '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>',
  company_type:         '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M9 6V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v1"/><rect x="3" y="6" width="18" height="14" rx="2"/><path d="M3 12h18"/></svg>',
  services:             '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>',
  departments:          '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>',
  skills:               '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M9 18h6"/><path d="M10 22h4"/><path d="M12 2a7 7 0 0 0-4 12.7c.6.5 1 1.2 1 2.05V17h6v-.25c0-.85.4-1.55 1-2.05A7 7 0 0 0 12 2Z"/></svg>',
  hiring_requirements:  '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m17 11 2 2 4-4"/></svg>',
  languages:            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v10Z"/></svg>',
  certifications:       '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="8" r="5"/><path d="M8.2 12.9 7 21l5-2.5L17 21l-1.2-8.1"/></svg>',
  technologies:         '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="m8 17-5-5 5-5M16 7l5 5-5 5"/></svg>'
};

// Manual profile editing has been replaced by the admin-uploaded PDF -> AI
// extraction flow (api/admin_company_profile_pdf_upload.php). FIELD_DEFS
// itself is left with its original `editable` metadata (COMPLETION_FIELD_KEYS
// and buildPayload() below still read it) -- this single flag is the real
// on/off switch: enterEditMode() (the one entry point every pencil/Edit
// Information trigger funnels through) is a no-op while it's false.
const PROFILE_EDITING_ENABLED = false;

const FIELD_DEFS = [
  { key: "name",        label: "Company Name", type: "text",     maxLength: 150, editable: true,  required: true },
  { key: "description", label: "Description",  type: "textarea", maxLength: 2000, editable: true },
  { key: "industry",            label: "Industry",             type: "text",     maxLength: 100, editable: true,  grid: "top" },
  { key: "size",                label: "Company Size",         type: "text",     maxLength: 50,  editable: true,  grid: "top" },
  { key: "founded_year",         label: "Founded Year",         type: "number",   editable: true,  grid: "top" },
  { key: "location",            label: "Headquarters",         type: "text",     maxLength: 150, editable: true,  grid: "top" },
  { key: "website_url",         label: "Website",              type: "url",      maxLength: 255, editable: true,  grid: "top" },
  { key: "phone",                label: "Phone",                type: "text",     maxLength: 30,  editable: true,  grid: "top" },
  { key: "email",                label: "Email",                type: "text",     editable: false, grid: "top" },
  { key: "company_type",         label: "Company Type",         type: "text",     maxLength: 100, editable: true,  grid: "top" },
  { key: "services",             label: "Services",             type: "textarea", maxLength: 2000, editable: true, grid: "long" },
  { key: "technologies",         label: "Technologies",         type: "textarea", maxLength: 2000, editable: true, grid: "long" },
  { key: "skills",               label: "Skills",               type: "textarea", maxLength: 2000, editable: true, grid: "long" },
  { key: "departments",          label: "Departments",          type: "textarea", maxLength: 2000, editable: true, grid: "long" },
  { key: "hiring_requirements",  label: "Hiring Requirements",  type: "textarea", maxLength: 2000, editable: true, grid: "long" },
  { key: "languages",            label: "Languages",            type: "textarea", maxLength: 2000, editable: true, grid: "long" },
  { key: "certifications",       label: "Certifications",       type: "textarea", maxLength: 2000, editable: true, grid: "long" }
];
const FIELD_BY_KEY = Object.fromEntries(FIELD_DEFS.map(f => [f.key, f]));
const POST_KEY_OVERRIDES = { name: "company_name", size: "company_size" };

// Fields counted toward the completion ring — every editable field except
// the always-set company name, plus the logo (checked separately). Email
// is excluded too: it's read-only, never something a company "completes."
const COMPLETION_FIELD_KEYS = FIELD_DEFS.filter(f => f.editable && f.key !== "name").map(f => f.key);

let currentCompany = {};
let currentRoles = [];
let editingKey = null;

function fieldDisplayValue(key){
  const def = FIELD_BY_KEY[key];
  const value = currentCompany[key];
  if (value === null || value === undefined || String(value).trim() === "") {
    return { html: esc(tFmt("company_dashboard_add_field_template", { label: fieldLabel(key) })), empty: true };
  }
  if (def.type === "url") {
    const href = /^https?:\/\//i.test(value) ? value : "https://" + value;
    return { html: `<a href="${esc(href)}" target="_blank" rel="noopener">${esc(value)}</a>`, empty: false };
  }
  return { html: esc(value), empty: false };
}

function computeCompletionPct(){
  let total = COMPLETION_FIELD_KEYS.length + 1; // +1 for logo
  let filled = 0;
  COMPLETION_FIELD_KEYS.forEach((key) => {
    const v = currentCompany[key];
    if (v !== null && v !== undefined && String(v).trim() !== "") filled++;
  });
  if (currentCompany.logo_url) filled++;
  return Math.round((filled / total) * 100);
}

function completionCopyFor(pct){
  if (pct >= 100) return tSafe("company_dashboard_completion_full");
  if (pct >= 60) return tSafe("company_dashboard_completion_good");
  return tSafe("company_dashboard_completion_low");
}

function renderCompletionRing(){
  const pct = computeCompletionPct();
  const circle = document.getElementById("ringFg");
  const r = 42;
  const circumference = 2 * Math.PI * r;
  circle.style.strokeDasharray = circumference.toFixed(2);
  circle.style.strokeDashoffset = (circumference * (1 - pct / 100)).toFixed(2);
  document.getElementById("completionPct").textContent = pct + "%";
  document.getElementById("completionCopyText").textContent = completionCopyFor(pct);
}

function renderLogo(){
  const el = document.getElementById("companyLogo");
  if (currentCompany.logo_url) {
    el.innerHTML = `<img src="${esc(currentCompany.logo_url)}" alt="">`;
  } else {
    el.textContent = initialsFrom(currentCompany.name);
  }
  document.getElementById("heroPhotoName").textContent = currentCompany.name || "";
}

function renderStatusBadge(){
  const el = document.getElementById("companyStatus");
  const status = (currentCompany.status || "active").toLowerCase();
  el.className = "status-badge " + status;
  el.textContent = tSafe("company_dashboard_status_" + status, status.charAt(0).toUpperCase() + status.slice(1));
}

function renderHeroMeta(){
  const wrap = document.getElementById("heroMetaRow");
  const items = [];
  if (currentCompany.founded_year) {
    items.push(`<span class="hero-meta-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>${esc(tSafe("company_dashboard_member_since_prefix"))}${esc(currentCompany.founded_year)}</span>`);
  }
  if (currentCompany.size && String(currentCompany.size).trim() !== "") {
    items.push(`<span class="hero-meta-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20.6 15.5a2.6 2.6 0 0 1 0 3.7l-1.4 1.4a2.6 2.6 0 0 1-3.7 0L3 8.1V3h5.1L20.6 15.5Z"/><path d="M7 7h.01"/></svg>${esc(currentCompany.size)}</span>`);
  }
  wrap.innerHTML = items.join('<span class="hero-meta-dot">&middot;</span>');
}

/* ---- Read-mode rendering ---- */
function renderHeroField(key){
  const disp = document.getElementById("disp_" + key);
  if (!disp) return;
  const { html, empty } = fieldDisplayValue(key);
  disp.innerHTML = html;
  disp.classList.toggle("placeholder", empty);
}

function buildGridFieldItem(key){
  const def = FIELD_BY_KEY[key];
  const { html, empty } = fieldDisplayValue(key);
  const pencil = (PROFILE_EDITING_ENABLED && def.editable)
    ? `<button class="icon-btn" data-pencil="${key}" type="button" aria-label="Edit ${esc(def.label)}">${PENCIL_SVG}</button>`
    : "";
  const icon = FIELD_ICONS[key]
    ? `<div class="field-icon" aria-hidden="true">${FIELD_ICONS[key]}</div>`
    : "";
  return `
    <div class="field-item${def.editable ? "" : " readonly"}" data-field-key="${key}">
      ${icon}
      <div class="field-item-body">
        <span class="field-label">${esc(fieldLabel(key))}</span>
        <div class="field-row">
          <span class="field-value${empty ? " placeholder" : ""}" id="disp_${key}">${html}</span>
          ${pencil}
        </div>
      </div>
    </div>
  `;
}

function renderGrid(){
  document.getElementById("companyFieldsTop").innerHTML = FIELD_DEFS.filter(f => f.grid === "top").map(f => buildGridFieldItem(f.key)).join("");
  document.getElementById("companyFieldsLong").innerHTML = FIELD_DEFS.filter(f => f.grid === "long").map(f => buildGridFieldItem(f.key)).join("");
}

function renderAll(){
  renderHeroField("name");
  renderHeroField("description");
  renderLogo();
  renderStatusBadge();
  renderHeroMeta();
  renderGrid();
  renderCompletionRing();
  renderProfileAiBanner();
  renderRolesList();
}

/* ---- Profile AI status banner ---- */
function renderProfileAiBanner(){
  const el = document.getElementById("profileAiBanner");
  const iconEl = document.getElementById("profileAiBannerIcon");
  const titleEl = document.getElementById("profileAiBannerTitle");
  const subEl = document.getElementById("profileAiBannerSub");
  const status = currentCompany.profile_ai_status || "pending";

  const ICONS = {
    analyzed: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="m5 13 4 4L19 7"/></svg>',
    pending:  '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>',
    failed:   '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>'
  };
  const COPY = {
    analyzed: [tSafe("company_dashboard_ai_analyzed_title"), currentCompany.profile_ai_updated_at ? tSafe("company_dashboard_ai_last_updated_prefix") + esc(formatDate(currentCompany.profile_ai_updated_at)) : tSafe("company_dashboard_ai_analyzed_sub")],
    pending:  [tSafe("company_dashboard_ai_pending_title"), tSafe("company_dashboard_ai_pending_sub")],
    failed:   [tSafe("company_dashboard_ai_failed_title"), currentCompany.profile_ai_error ? tSafe("company_dashboard_ai_error_code_prefix") + esc(currentCompany.profile_ai_error) : tSafe("company_dashboard_ai_failed_sub")]
  };

  const key = ["analyzed", "pending", "failed"].includes(status) ? status : "pending";
  el.className = "profile-ai-banner " + key;
  el.hidden = false;
  iconEl.innerHTML = ICONS[key];
  titleEl.textContent = COPY[key][0];
  subEl.textContent = COPY[key][1];
}

/* ---- Job Roles / Open Positions (read-only, AI-extracted) ---- */
function renderRolesList(){
  const listEl = document.getElementById("rolesList");
  const emptyEl = document.getElementById("rolesEmpty");
  const roles = Array.isArray(currentRoles) ? currentRoles : [];

  if (!roles.length) {
    listEl.innerHTML = "";
    emptyEl.style.display = "";
    return;
  }
  emptyEl.style.display = "none";

  listEl.innerHTML = roles.map((r) => {
    const tags = [];
    if (r.role_level) tags.push(esc(r.role_level));
    if (r.employment_type) tags.push(esc(r.employment_type));
    const extras = [];
    if (r.salary_range) extras.push(esc(tSafe("company_dashboard_salary_label")) + esc(r.salary_range));
    if (r.benefits) extras.push(esc(tSafe("company_dashboard_benefits_label")) + esc(r.benefits));
    return `
      <div class="role-item">
        <div class="role-item-top">
          <div class="role-title">${esc(r.role_title || tSafe("company_dashboard_untitled_role"))}</div>
          <div class="role-tags">${tags.map(t => `<span class="role-tag">${t}</span>`).join("")}</div>
        </div>
        ${r.description ? `<div class="role-desc">${esc(r.description)}</div>` : ""}
        ${extras.length ? `<div class="role-extra">${extras.join(" &middot; ")}</div>` : ""}
      </div>
    `;
  }).join("");
}

/* ---- Edit-mode ---- */
function editorInputHtml(key){
  const def = FIELD_BY_KEY[key];
  const raw = currentCompany[key];
  const value = raw === null || raw === undefined ? "" : raw;
  if (def.type === "textarea") {
    return `<textarea class="field-textarea" data-editor="${key}" maxlength="${def.maxLength}">${esc(value)}</textarea>`;
  }
  if (def.type === "number") {
    return `<input class="field-input" data-editor="${key}" type="number" value="${esc(value)}">`;
  }
  const inputType = def.type === "url" ? "url" : "text";
  return `<input class="field-input" data-editor="${key}" type="${inputType}" value="${esc(value)}" ${def.maxLength ? 'maxlength="' + def.maxLength + '"' : ""}>`;
}

function enterEditMode(key){
  if (!PROFILE_EDITING_ENABLED) return;
  const def = FIELD_BY_KEY[key];
  if (!def || !def.editable) return;

  // Only one field editable at a time — cancel whatever was open first.
  if (editingKey && editingKey !== key) cancelEdit(editingKey);
  if (editingKey === key) return;

  editingKey = key;

  const rowHost = document.querySelector(`[data-field-key="${key}"] .field-row`);
  if (!rowHost) return;

  rowHost.innerHTML = `
    <div class="field-editor">
      ${editorInputHtml(key)}
      <div class="field-editor-controls">
        <button class="icon-btn save" data-save="${key}" type="button" aria-label="Save">${CHECK_SVG}</button>
        <button class="icon-btn cancel" data-cancel="${key}" type="button" aria-label="Cancel">${CROSS_SVG}</button>
      </div>
    </div>
  `;

  const input = rowHost.querySelector("[data-editor]");
  if (input) {
    input.focus();
    if (input.select) input.select();
    input.scrollIntoView({ block: "center", behavior: "smooth" });
  }

  document.getElementById("heroSaveBtn").classList.add("show");
}

function exitEditModeMarkup(key){
  const fieldWrap = document.querySelector(`[data-field-key="${key}"]`);
  if (!fieldWrap) return;
  const def = FIELD_BY_KEY[key];
  const isHero = key === "name" || key === "description";

  if (isHero) {
    const tag = key === "name" ? "h1" : "p";
    fieldWrap.querySelector(".field-row").innerHTML = `
      <${tag} class="field-display" id="disp_${key}"></${tag}>
      <button class="icon-btn" data-pencil="${key}" type="button" aria-label="Edit ${esc(def.label)}">${PENCIL_SVG}</button>
    `;
    const staleError = fieldWrap.querySelector(".field-error-msg");
    if (staleError) staleError.remove();
  } else {
    fieldWrap.outerHTML = buildGridFieldItem(key);
  }
}

function cancelEdit(key){
  editingKey = null;
  exitEditModeMarkup(key);
  renderHeroField(key);
  document.getElementById("heroSaveBtn").classList.remove("show");
}

function getEditorRawValue(key){
  const input = document.querySelector(`[data-editor="${key}"]`);
  return input ? input.value : "";
}

function showFieldError(key, message){
  const fieldWrap = document.querySelector(`[data-field-key="${key}"]`);
  if (!fieldWrap) return;
  let errEl = fieldWrap.querySelector(".field-error-msg");
  if (!errEl) {
    errEl = document.createElement("div");
    errEl.className = "field-error-msg";
    fieldWrap.appendChild(errEl);
  }
  errEl.textContent = message;
}

function clientValidate(key, rawValue){
  const def = FIELD_BY_KEY[key];
  const value = String(rawValue).trim();

  if (def.required && value === "") return def.label + " is required.";
  if (def.maxLength && value.length > def.maxLength) return def.label + " must be " + def.maxLength + " characters or fewer.";

  if (key === "founded_year" && value !== "") {
    const n = Number(value);
    const currentYear = new Date().getFullYear();
    if (!Number.isInteger(n)) return "Enter a valid year.";
    if (n < 1800 || n > currentYear) return "Enter a year between 1800 and " + currentYear + ".";
  }

  if (def.type === "url" && value !== "") {
    let validUrl = false;
    try {
      const u = new URL(/^https?:\/\//i.test(value) ? value : "https://" + value);
      validUrl = u.protocol === "http:" || u.protocol === "https:";
    } catch (e) { validUrl = false; }
    if (!validUrl) return "Enter a valid website URL.";
  }

  return null;
}

function buildPayload(overrideKey, overrideValue){
  const payload = {};
  FIELD_DEFS.filter(f => f.editable).forEach((f) => {
    const postKey = POST_KEY_OVERRIDES[f.key] || f.key;
    const val = f.key === overrideKey ? overrideValue : currentCompany[f.key];
    payload[postKey] = val === null || val === undefined ? "" : val;
  });
  return payload;
}

const SERVER_ERROR_MESSAGES = {
  COMPANY_NAME_REQUIRED: "Company name is required.",
  COMPANY_NAME_TOO_LONG: "Company name is too long.",
  INDUSTRY_TOO_LONG: "Industry is too long.",
  LOCATION_TOO_LONG: "Location is too long.",
  SIZE_TOO_LONG: "Company size is too long.",
  INVALID_WEBSITE_URL: "Enter a valid website URL.",
  DESCRIPTION_TOO_LONG: "Description is too long.",
  PHONE_TOO_LONG: "Phone is too long.",
  INVALID_FOUNDED_YEAR: "Enter a valid year.",
  FOUNDED_YEAR_OUT_OF_RANGE: "Founded year is out of range.",
  COMPANY_TYPE_TOO_LONG: "Company type is too long.",
  SERVICES_TOO_LONG: "Services is too long.",
  DEPARTMENTS_TOO_LONG: "Departments is too long.",
  TECHNOLOGIES_TOO_LONG: "Technologies is too long.",
  SKILLS_TOO_LONG: "Skills is too long.",
  HIRING_REQUIREMENTS_TOO_LONG: "Hiring requirements is too long.",
  LANGUAGES_TOO_LONG: "Languages is too long.",
  CERTIFICATIONS_TOO_LONG: "Certifications is too long.",
  NOT_LOGGED_IN: "Your session expired. Please log in again.",
  COMPANY_NOT_FOUND: "No company profile is linked to this account."
};

// Maps the update endpoint's response ("company" object) back onto the
// GET-response key names this page's state uses internally (only "size"
// differs — the update response mirrors company_dashboard_get.php already).
function mergeServerCompany(serverCompany){
  Object.assign(currentCompany, serverCompany);
}

async function saveField(key){
  const def = FIELD_BY_KEY[key];
  let rawValue = getEditorRawValue(key).trim();

  // Normalize before validating so the value that passes client validation
  // is exactly the value sent to the server — company_profile_update.php
  // requires an explicit http(s):// prefix, same as clientValidate checks.
  if (def.type === "url" && rawValue !== "" && !/^https?:\/\//i.test(rawValue)) {
    rawValue = "https://" + rawValue;
  }

  const clientError = clientValidate(key, rawValue);
  if (clientError) {
    showFieldError(key, clientError);
    return;
  }

  const saveBtn = document.querySelector(`[data-save="${key}"]`);
  const heroSaveBtn = document.getElementById("heroSaveBtn");
  if (saveBtn) saveBtn.disabled = true;
  heroSaveBtn.disabled = true;

  const payload = buildPayload(key, rawValue);

  let data;
  try {
    const r = await fetch(`${API}/company_profile_update.php`, {
      method: "POST",
      credentials: "include",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": localStorage.getItem("csrf_token") || "" },
      body: JSON.stringify(payload)
    });
    data = await r.json();
  } catch (e) {
    data = { ok: false, error: "NETWORK_ERROR" };
  }

  if (saveBtn) saveBtn.disabled = false;
  heroSaveBtn.disabled = false;

  if (!data.ok) {
    showFieldError(key, SERVER_ERROR_MESSAGES[data.error] || "Could not save. Please try again.");
    return;
  }

  mergeServerCompany(data.company);
  editingKey = null;
  exitEditModeMarkup(key);
  renderAll();
}

/* ---- Logo upload (own endpoint, immediate on file select) ---- */
document.getElementById("logoEditBtn").addEventListener("click", () => {
  document.getElementById("logoFileInput").click();
});

document.getElementById("logoFileInput").addEventListener("change", () => {
  const input = document.getElementById("logoFileInput");
  const file = input.files[0];
  if (!file) return;

  const allowedTypes = ["image/jpeg", "image/png", "image/webp"];
  if (!allowedTypes.includes(file.type)) {
    alert_replacement(tSafe("company_dashboard_logo_invalid_type"));
    input.value = "";
    return;
  }
  if (file.size > 3 * 1024 * 1024) {
    alert_replacement(tSafe("company_dashboard_logo_too_large"));
    input.value = "";
    return;
  }

  const fd = new FormData();
  fd.append("logo", file);
  const logoEl = document.getElementById("companyLogo");
  logoEl.style.opacity = "0.5";

  fetch(`${API}/company_logo_upload.php`, { method: "POST", credentials: "include", headers: { "X-CSRF-Token": localStorage.getItem("csrf_token") || "" }, body: fd })
    .then(res => res.json())
    .then(data => {
      logoEl.style.opacity = "";
      if (!data.ok) {
        alert_replacement(tSafe("company_dashboard_logo_upload_failed"));
        return;
      }
      currentCompany.logo_url = data.logo_url;
      renderLogo();
      renderCompletionRing();
    })
    .catch(() => {
      logoEl.style.opacity = "";
      alert_replacement(tSafe("company_dashboard_logo_upload_failed_network"));
    });
});

// No popups per the spec — a same-place inline note under the logo instead
// of window.alert(). Auto-clears after a few seconds.
function alert_replacement(message){
  const host = document.querySelector(".logo-wrap-company");
  let note = host.querySelector(".logo-note");
  if (!note) {
    note = document.createElement("div");
    note.className = "field-error-msg logo-note";
    note.style.position = "absolute";
    note.style.top = "110px";
    note.style.width = "160px";
    note.style.color = "#ffd7d2";
    host.appendChild(note);
  }
  note.textContent = message;
  clearTimeout(note._t);
  note._t = setTimeout(() => note.remove(), 4000);
}

/* ---- Event delegation ---- */
document.addEventListener("click", (e) => {
  const pencilBtn = e.target.closest("[data-pencil]");
  if (pencilBtn) { enterEditMode(pencilBtn.getAttribute("data-pencil")); return; }

  const saveBtn = e.target.closest("[data-save]");
  if (saveBtn) { saveField(saveBtn.getAttribute("data-save")); return; }

  const cancelBtn = e.target.closest("[data-cancel]");
  if (cancelBtn) { cancelEdit(cancelBtn.getAttribute("data-cancel")); return; }

  if (e.target.id === "heroSaveBtn" && editingKey) { saveField(editingKey); return; }
});

// Header convenience button — no new edit mechanism, just opens the first
// field in the grid using the exact same per-field editor every pencil
// icon already uses.
document.getElementById("editInfoBtn").addEventListener("click", () => {
  enterEditMode("industry");
});

function setStat(id, value){
  const el = document.getElementById(id);
  if (el) el.textContent = Number(value ?? 0).toLocaleString();
}

async function loadCompany(){
  let data;
  try {
    const r = await fetch(`${API}/company_dashboard_get.php`, { credentials: "include" });
    data = await r.json();
  } catch (e) {
    data = { ok: false, error: "NETWORK_ERROR" };
  }

  if (!data.ok) {
    document.getElementById("disp_name").textContent = tSafe("company_dashboard_couldnt_load");
    return;
  }

  currentCompany = data.company;
  currentRoles = Array.isArray(data.roles) ? data.roles : [];
  renderAll();

  const s = data.stats;
  setStat("statTotalPaths", s.total_paths);
  setStat("statActivePaths", s.active_paths);
  setStat("statApplicants", s.applicants);
  setStat("statMatchedStudents", s.matched_students);
}

/* =========================================================
   Top Matched Learning Paths / Top Matched Students —
   reuses the existing company_results_get.php endpoint (the
   same live data company_results.php already renders in full);
   this page just shows the top 3 of each, no new backend.
   ========================================================= */

function scoreColor(score){
  if (score >= 70) return "var(--good)";
  if (score >= 40) return "var(--warn)";
  return "var(--bad)";
}

function formatDate(v){
  if (!v) return "";
  const d = new Date(String(v).replace(" ", "T"));
  if (isNaN(d.getTime())) return "";
  return d.toLocaleString(undefined, { month: "short", day: "numeric", year: "numeric", hour: "2-digit", minute: "2-digit" });
}

const ICON_BRAIN = '<path d="M8 3.5a2.5 2.5 0 0 0-2.4 3.2A3 3 0 0 0 4 9.5c0 .9.4 1.7 1 2.2a3 3 0 0 0-.5 3.6A2.8 2.8 0 0 0 7 19h1a2 2 0 0 0 2-2V6a2.5 2.5 0 0 0-2-2.5Z"/><path d="M16 3.5a2.5 2.5 0 0 1 2.4 3.2A3 3 0 0 1 20 9.5c0 .9-.4 1.7-1 2.2a3 3 0 0 1 .5 3.6A2.8 2.8 0 0 1 17 19h-1a2 2 0 0 1-2-2V6a2.5 2.5 0 0 1 2-2.5Z"/>';
const ICON_CODE = '<path d="M9 8l-4 4 4 4M15 8l4 4-4 4"/>';
const ICON_LAYERS = '<path d="M12 3 3 8l9 5 9-5-9-5Z"/><path d="M3 12l9 5 9-5"/><path d="M3 16l9 5 9-5"/>';
const ICON_SHIELD = '<path d="M12 3l7 3v6c0 4.8-3.2 8-7 9-3.8-1-7-4.2-7-9V6l7-3Z"/><path d="M9 12l2 2 4-4"/>';
const ICON_TARGET = '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="4"/><circle cx="12" cy="12" r=".8" fill="currentColor" stroke="none"/>';
const ICON_PIN = '<path d="M12 21s-6.5-5.6-6.5-11A6.5 6.5 0 0 1 18.5 10c0 5.4-6.5 11-6.5 11Z"/><circle cx="12" cy="10" r="2.3"/>';

function pathIconSvg(text){
  const t = String(text || "").toLowerCase();
  let inner = ICON_TARGET;
  if (/pentest|security|cyber/.test(t)) inner = ICON_SHIELD;
  else if (/ml|machine|\bai\b|data/.test(t)) inner = ICON_BRAIN;
  else if (/algorithm/.test(t)) inner = ICON_CODE;
  else if (/full ?stack|backend|frontend|web|stack/.test(t)) inner = ICON_LAYERS;
  return `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${inner}</svg>`;
}

const PATH_ACCENTS = [
  { badge:"#1F8A5F", tint:"#DAF3E4" },
  { badge:"#B26A00", tint:"#FCEACB" },
  { badge:"#7C4FE0", tint:"#E7E0FB" },
  { badge:"#C0392B", tint:"#FBE0E6" }
];
const AVATAR_ACCENTS = [
  { bg:"#E7E0FB", color:"#7C4FE0" },
  { bg:"#FCEACB", color:"#C6820A" },
  { bg:"#FBE0E6", color:"#D6336C" },
  { bg:"#DCEAFE", color:"#2F6FED" },
  { bg:"#DAF3E4", color:"#1F9254" }
];

function ringHtml(sizeClass, score, subLabel){
  const n = Math.round(Number(score) || 0);
  const color = scoreColor(n);
  return `
    <div class="ring ${sizeClass}" style="background:conic-gradient(${color} ${n}%, #eef1f7 0)">
      <div class="ring-inner">
        <span class="${sizeClass}-num" style="color:${color}">${n}</span>
        <span class="${sizeClass}-sub">${subLabel}</span>
      </div>
    </div>
  `;
}

function renderTopPaths(matches){
  const empty = document.getElementById("topPathsEmpty");
  const body = document.getElementById("topPathsBody");
  if (!matches || !matches.length) { empty.style.display = ""; return; }
  empty.style.display = "none";

  const top = matches.slice(0, 3);
  const rows = top.map((m, i) => {
    const accent = PATH_ACCENTS[i % PATH_ACCENTS.length];
    const icon = pathIconSvg((m.role_key || "") + " " + (m.title || ""));
    const hasScore = Number.isFinite(m.match_score);
    return `
      <div class="match-row">
        <span class="match-row-icon" style="background:${accent.tint};color:${accent.badge}">${icon}</span>
        <div class="match-row-main">
          <div class="match-row-title">${esc(m.title || ("Path #" + m.path_id))}</div>
          <div class="match-row-sub">${esc(m.role_key || "")}</div>
        </div>
        ${hasScore ? `
          <div class="ring match-row-ring" style="background:conic-gradient(var(--blue) ${Math.round(m.match_score)}%, #eef1f7 0)">
            <div class="ring-inner"></div>
          </div>
          <div class="match-row-pct">
            <span class="match-row-pct-num">${Math.round(m.match_score)}%</span>
            <span class="match-row-pct-sub">${esc(tSafe("company_dashboard_match_label"))}</span>
          </div>
        ` : ""}
        <span class="match-row-arrow"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg></span>
      </div>
    `;
  }).join("");

  body.innerHTML = "";
  body.appendChild(empty);
  const wrap = document.createElement("div");
  wrap.innerHTML = rows;
  while (wrap.firstChild) body.appendChild(wrap.firstChild);
}

function renderTopStudents(matches){
  const empty = document.getElementById("topStudentsEmpty");
  const body = document.getElementById("topStudentsBody");
  if (!matches || !matches.length) { empty.style.display = ""; return; }
  empty.style.display = "none";

  const top = matches.slice(0, 3);
  const rows = top.map((m, i) => {
    const accent = AVATAR_ACCENTS[i % AVATAR_ACCENTS.length];
    const rankAccent = PATH_ACCENTS[i % PATH_ACCENTS.length];
    const name = m.name || ("Student #" + m.student_id);
    const initial = name.trim() ? name.trim()[0].toUpperCase() : "?";
    const matching = m.matching_skills || [];
    const missing = m.missing_skills || [];
    const combinedSkills = matching.map(s => ({ name: s.skill_name, good: true }))
      .concat(missing.map(s => ({ name: s.skill_name, good: false })));
    const shown = combinedSkills.slice(0, 3);
    const extra = combinedSkills.length - shown.length;
    const tagsHtml = m.has_company_skills_data
      ? shown.map(s => `<span class="row-pill${s.good ? " good" : ""}">${esc(s.name)}</span>`).join("")
        + (extra > 0 ? `<span class="row-pill">+${extra}</span>` : "")
      : `<span class="row-pill">${esc(tSafe("company_dashboard_requirements_not_listed"))}</span>`;
    const loc = m.student_location_governorate
      ? (m.student_location_area ? `${m.student_location_area}, ${m.student_location_governorate}` : m.student_location_governorate)
      : null;
    const avatarInner = m.avatar_url
      ? `<img src="${esc(m.avatar_url)}" alt="">`
      : `<span class="match-row-avatar-fallback" style="background:${accent.bg};color:${accent.color}">${esc(initial)}</span>`;

    return `
      <div class="match-row">
        <span class="match-row-avatar">
          ${avatarInner}
          <span class="match-row-rank" style="background:${rankAccent.badge}">${i + 1}</span>
        </span>
        <div class="match-row-main">
          <div class="match-row-title">${esc(name)}</div>
          <div class="match-row-sub">${esc(m.path_title || ("Path #" + m.path_id))}${loc ? ` · <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">${ICON_PIN}</svg>${esc(loc)}` : ""}</div>
          ${tagsHtml ? `<div class="match-row-tags">${tagsHtml}</div>` : ""}
        </div>
        ${ringHtml("match-row-ring", m.fit_percent, "/100")}
        <a class="btn secondary match-row-btn" href="company_student_profile.php?student_id=${encodeURIComponent(m.student_id)}">${esc(tSafe("company_dashboard_view_profile_btn"))}</a>
      </div>
    `;
  }).join("");

  body.innerHTML = "";
  body.appendChild(empty);
  const wrap = document.createElement("div");
  wrap.innerHTML = rows;
  while (wrap.firstChild) body.appendChild(wrap.firstChild);
}

async function loadTopMatches(){
  let data;
  try {
    const r = await fetch(`${API}/company_results_get.php`, { credentials: "include" });
    data = await r.json();
  } catch (e) {
    data = { ok: false };
  }
  if (!data.ok) return;

  renderTopPaths(data.path_matches);
  renderTopStudents(data.student_matches);

  const meta = document.getElementById("analysisMetaPill");
  if (data.latest_analysis) {
    document.getElementById("analysisMetaDate").textContent = tSafe("company_dashboard_generated_prefix") + formatDate(data.latest_analysis.created_at);
    document.getElementById("analysisMetaModel").textContent = data.latest_analysis.ai_model ? data.latest_analysis.ai_model.replace("models/", "") : "";
    meta.classList.remove("is-hidden");
  } else {
    meta.classList.add("is-hidden");
  }
}

function showRunStatus(text){
  // Minimal inline feedback next to Run Analysis — no dedicated status
  // bar exists on this page (unlike company_results.php), so reuse the
  // meta pill's model line briefly.
  const modelEl = document.getElementById("analysisMetaModel");
  if (modelEl) modelEl.textContent = text;
}

document.getElementById("runAnalysisBtn").addEventListener("click", async () => {
  const btn = document.getElementById("runAnalysisBtn");
  btn.disabled = true;
  const original = btn.textContent;
  btn.textContent = tSafe("company_dashboard_running");

  let data;
  try {
    const r = await fetch(`${API}/company_ai_analyze.php`, { method: "POST", credentials: "include" });
    data = await r.json();
  } catch (e) {
    data = { ok: false, error: "NETWORK_ERROR" };
  }

  btn.disabled = false;
  btn.textContent = original;

  if (!data.ok) {
    showRunStatus(data.message || (tSafe("company_dashboard_analysis_failed_prefix") + (data.error || "unknown error")));
    return;
  }
  await loadTopMatches();
});

loadCompany();
loadTopMatches();
document.addEventListener("languageChanged", () => { renderAll(); loadTopMatches(); });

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
