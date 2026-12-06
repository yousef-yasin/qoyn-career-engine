<?php
require_once __DIR__ . "/../utbn-backend/api/session_bootstrap.php";

if (!isset($_SESSION["user_id"])) {
  // Anonymous visitors should land on the public marketing homepage,
  // not be sent straight to a login wall.
  header("Location: role-select.php");
  exit;
}

if (!isset($_SESSION["role"]) || $_SESSION["role"] !== "student") {
  header("Location: login.html");
  exit;
}

require_once __DIR__ . "/../utbn-backend/api/db.php";
require_once __DIR__ . "/../utbn-backend/api/avatar_helper.php";

$user_id = (int)$_SESSION["user_id"];
// Real profile photo when the student has uploaded one (single source of
// truth: student_profiles.avatar_path, same helper includes/header.php
// already uses for partner pages) — falls back to the initial-letter
// avatar in the markup below when null.
$student_avatar_url = qoyn_avatar_url(qoyn_get_avatar_path($conn, $user_id));
$show_phase3_level2_btn = false;
$phase3_level2_project_id = 0;

/*
  الزر يظهر إذا الطالب سلّم على الأقل تسليم واحد في phase3 level1
  من جدول phase3_task_submissions
*/
$sql = "
  SELECT project_id
  FROM phase3_task_submissions
  WHERE student_id = ?
    AND submitted_at IS NOT NULL
  ORDER BY submitted_at DESC
  LIMIT 1
";

$stmt = $conn->prepare($sql);
if ($stmt) {
  $stmt->bind_param("i", $user_id);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  $stmt->close();

  if ($row && !empty($row["project_id"])) {
    $show_phase3_level2_btn = true;
    $phase3_level2_project_id = (int)$row["project_id"];
  }
}
?>

<!doctype html>
<html lang="en" dir="ltr"><head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title>UTBN - Student</title>
  <link rel="stylesheet" href="assets/css/style.css"/>
  <link rel="stylesheet" href="assets/css/assistant.css"/>
  <!-- Canonical sidebar/nav styling, shared with student_ai_results.php and
       student_career_fit.php. Loaded before this page's own <style> block
       below so the page's existing (mostly !important) sidebar overrides
       keep the final say and this page's look is unchanged. -->
  <link rel="stylesheet" href="assets/css/sidebar-nav.css"/>

  <!-- ✅ Fonts (QOYN theme) -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

 <style>

  :root{
    --navy:#0A2E5D;
    --navyHover:#144270;
    --navySoft:#1A4B86;
    --yellow:#FFC24A;
    --yellowSoft:#ffd978;
    --bg:#F6F7F9;
    --card:#ffffff;
    --text:#0f172a;
    --textSoft:#334155;
    --muted:#64748b;
    --stroke:rgba(10,46,93,.10);
    --stroke2:rgba(10,46,93,.08);
    --shadow:0 18px 45px rgba(15,23,42,.08);
    --shadow-soft:0 10px 24px rgba(15,23,42,.06);
    --radius:18px;
    --radius-lg:26px;
    --radius-xl:32px;
    --container:1360px;
  }

  *{box-sizing:border-box}

  html{scroll-behavior:smooth}

 body{
  margin:0;
  font-family:"Poppins", system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif !important;
  color:var(--text) !important;

  background:
    radial-gradient(circle at 15% 20%, rgba(255,194,74,.10), transparent 25%),
    radial-gradient(circle at 85% 25%, rgba(10,46,93,.06), transparent 28%),
    radial-gradient(circle at 50% 80%, rgba(10,46,93,.04), transparent 35%),
    linear-gradient(180deg, #ffffff 0%, #f9fbff 100%) !important;

  padding-top:0 !important;
}

  .container{
    max-width:1320px !important;
    margin-left:0 !important;
    margin-right:auto !important;
    padding:0 16px 76px !important;
  }

  h1,h2{
    font-family:"Montserrat", sans-serif !important;
    font-weight:800 !important;
    letter-spacing:-.4px;
    color:#111 !important;
  }

  .muted{
    color:var(--muted) !important;
    opacity:1 !important;
    font-size:16px !important;
    line-height:1.9 !important;
  }

  .card{
    background:rgba(255,255,255,.85) !important;
    backdrop-filter:blur(6px);
    border:1px solid rgba(10,46,93,.08) !important;
    box-shadow:var(--shadow-soft) !important;
    border-radius:26px !important;
  }

  .btn{
    font-family:"Montserrat", sans-serif !important;
    font-weight:800 !important;
    letter-spacing:.2px !important;
    background:linear-gradient(135deg, var(--navy) 0%, var(--navySoft) 100%) !important;
    color:#fff !important;
    border:1px solid rgba(10,46,93,.08) !important;
    border-radius:16px !important;
    box-shadow:0 14px 28px rgba(10,46,93,.16) !important;
    transition:transform .18s ease, box-shadow .18s ease, background .18s ease !important;
    width:fit-content;
    min-height:60px;
    padding:16px 24px !important;
    font-size:16px !important;
  }

  .btn:hover{
    transform:translateY(-2px) !important;
    background:linear-gradient(135deg, var(--navyHover) 0%, var(--navy) 100%) !important;
    box-shadow:0 20px 42px rgba(10,46,93,.20) !important;
  }

  .btn.ghost,.btn.gray,.btn.primary{
    background:linear-gradient(135deg, var(--navy) 0%, var(--navySoft) 100%) !important;
    color:#fff !important;
  }
  .btn.ghost:hover,.btn.gray:hover,.btn.primary:hover{
    color:#fff !important;
  }

  .input, input, textarea, select,
  input.input, textarea.input, select.input{
    background:#fff !important;
    border:1px solid rgba(10,46,93,.12) !important;
    border-radius:16px !important;
    color:#111 !important;
    font-family:"Poppins", system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif !important;
    box-shadow:none !important;
    outline:none !important;
    transition:border-color .18s ease, box-shadow .18s ease, transform .18s ease;
    font-size:17px !important;
  }

  input:focus, textarea:focus, select:focus, .input:focus{
    border-color:rgba(10,46,93,.35) !important;
    box-shadow:0 0 0 4px rgba(10,46,93,.08) !important;
    transform:translateY(-1px);
  }

  .pill{
    background:#fff !important;
    border:1px solid rgba(10,46,93,.08) !important;
    border-radius:999px !important;
    box-shadow:0 10px 24px rgba(15,23,42,.05) !important;
    color:#111 !important;
    font-weight:700;
    padding:12px 16px !important;
    font-size:15px;
  }

  .item{
    background:#fff !important;
    border:1px solid rgba(10,46,93,.08) !important;
    border-radius:22px !important;
    box-shadow:0 12px 26px rgba(15,23,42,.06) !important;
  }

  .badge{
    border-radius:999px !important;
    padding:10px 14px !important;
    font-weight:800 !important;
    font-family:"Montserrat", sans-serif !important;
    font-size:14px !important;
  }

  .badge.ok{
    background:rgba(10,46,93,.08) !important;
    color:var(--navy) !important;
    border:1px solid rgba(10,46,93,.16) !important;
  }

  .qoyn-layout{
    min-height:100vh;
    display:flex;
    width:100%;
    background:var(--bg);
    direction:ltr;
    gap:8px;
  }

  .qoyn-main .container{
    max-width:var(--container) !important;
    padding:0 28px 76px !important;
  }

  .sidebar-link{
    width:100%;
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    gap:10px;
    text-decoration:none;
    color:rgba(10,46,93,.58);
    padding:14px 8px;
    border-radius:20px;
    transition:background .18s ease, transform .18s ease, color .18s ease, opacity .18s ease;
    font-weight:600;
    text-align:center;
    background:transparent;
    border:0;
  }

  .sidebar-link:hover{
    background:rgba(10,46,93,.05);
    color:var(--navy);
    transform:translateY(-1px);
  }

  .sidebar-link.active{
    color:var(--navy);
    background:rgba(10,46,93,.06);
  }

  .sidebar-icon{
    width:26px;
    height:26px;
    display:flex;
    align-items:center;
    justify-content:center;
    line-height:0;
  }

  .sidebar-icon svg{
    width:24px;
    height:24px;
    display:block;
    stroke:currentColor;
  }

  .sidebar-text{
    display:block;
    font-size:13px;
    line-height:1.5;
    max-width:105px;
    text-align:center;
    word-break:break-word;
    font-family:"Poppins", sans-serif;
    font-weight:600;
  }

  .sidebar-btn{
    appearance:none;
    -webkit-appearance:none;
    font:inherit;
    cursor:pointer;
    text-align:center;
  }

  .sidebar-btn:focus{
    outline:none;
  }

  .phase-link{
    background:transparent !important;
    border:0 !important;
  }

  .qoyn-main{
    width:calc(100% - 150px);
    background:transparent;
    direction:rtl;
  }

  .qoyn-sidebar{
    width:150px;
    min-width:150px;
    color:var(--navy);
    padding:22px 12px 24px;
    display:flex;
    flex-direction:column;
    align-items:center;
    gap:18px;
    border-right:1px solid rgba(10,46,93,.10);
    box-shadow:none;
    position:relative;
    background:transparent;
  }

  .sidebar-brand{
    width:100%;
    display:flex;
    justify-content:center;
    align-items:center;
    margin-top:0;
    margin-bottom:22px;
  }

  .sidebar-logo-text{
    text-decoration:none;
    color:var(--navy);
    font-family:"Montserrat", sans-serif;
    font-weight:900;
    font-size:32px;
    letter-spacing:1px;
    line-height:1;
    text-align:center;
    display:block;
  }

  .sidebar-nav{
    margin-top:2px;
    width:100%;
    display:flex;
    flex-direction:column;
    align-items:center;
    gap:10px;
  }

  .qoyn-welcome{
    margin-bottom:26px;
    text-align:left;
    font-size:18px;
    color:rgba(15,23,42,.72);
    font-weight:600;
    direction:ltr;
    padding:0 2px;
  }

  .flat-section{
    margin-top:36px;
    direction:ltr;
    text-align:left;
  }

  .flat-section h2{
    margin:0 0 18px 0;
    font-size:44px;
    line-height:1.12;
    text-align:left !important;
    color:#0A2E5D !important;
  }

  .flat-inline{
    display:flex;
    gap:14px;
    flex-wrap:wrap;
    align-items:center;
  }

  .flat-stack{
    display:flex;
    flex-direction:column;
    gap:16px;
    align-items:flex-start;
  }

  .small-btn{
    padding:14px 18px !important;
    min-width:auto !important;
    width:fit-content !important;
    font-size:15px !important;
    box-shadow:0 10px 24px rgba(10,46,93,.12) !important;
  }

  .paths-grid{
    display:grid !important;
    grid-template-columns:repeat(4, 1fr) !important;
    gap:22px !important;
    margin-top:12px;
    width:100%;
  }

  .path-select-card{
    width:100% !important;
    min-width:0 !important;
    display:flex;
    flex-direction:column;
    align-items:stretch;
    padding:0;
    overflow:hidden;
    border-radius:24px;
    background:#fff;
    border:1px solid rgba(10,46,93,.08);
    box-shadow:var(--shadow-soft);
    transition:transform .18s ease, box-shadow .18s ease, background .18s ease, border-color .18s ease;
    transform:scale(1.03);
  }

  .path-select-card:hover{
    transform:scale(1.03) translateY(-4px);
    box-shadow:0 20px 42px rgba(15,23,42,.12);
    background:rgba(10,46,93,.02);
    border-color:rgba(10,46,93,.22);
  }

  .path-select-media{
    width:100%;
    height:165px;
    flex:0 0 165px;
    display:block;
    object-fit:cover;
    background:#0B0B0B;
  }

  .path-select-title{
    font-size:15px;
    padding:20px;
    font-family:"Montserrat", sans-serif;
    font-weight:800;
    color:#0A2E5D;
    text-align:left;
    line-height:1.45;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
  }

  .flat-info{
    display:flex;
    flex-direction:column;
    gap:12px;
    align-items:flex-start;
  }

  .flat-row{
    display:flex;
    flex-wrap:wrap;
    gap:14px;
    align-items:center;
  }

  .plain-block{
    display:flex;
    flex-direction:column;
    gap:9px;
    align-items:flex-start;
  }

  .plain-block b,.plain-block div,.plain-block span{
    text-align:left;
  }

  .no-box{
    background:transparent !important;
    border:0 !important;
    box-shadow:none !important;
    padding:0 !important;
    border-radius:0 !important;
  }

  .row{margin-top:22px !important}
  .col{margin-top:18px !important}
  .row{
    display:flex !important;
    gap:22px !important;
    align-items:stretch !important;
    flex-wrap:wrap !important;
  }

  .col{
    flex:1 1 360px !important;
    width:auto !important;
    margin-top:0 !important;
  }

  .major-row{margin-top:-6px !important}

  .major-card{
    background:transparent !important;
    border:0 !important;
    box-shadow:none !important;
    border-radius:0 !important;
    padding:0 !important;
    direction:ltr !important;
    text-align:left !important;
    max-width:1020px;
  }

  #majorInput{
    width:540px;
    max-width:100%;
    height:64px;
    font-size:17px;
    padding:16px 18px;
  }

  .major-card h2{
    font-family:"Montserrat", sans-serif;
    font-weight:800;
    margin-bottom:8px;
  }

  .major-card .muted{
    text-align:left !important;
    margin-bottom:12px;
  }

  .major-input-row{
    justify-content:flex-start !important;
  }

  .coins-card,
  .reward-card{
    background:transparent !important;
    border:0 !important;
    box-shadow:none !important;
    border-radius:0 !important;
    padding:0 !important;
    direction:ltr !important;
    text-align:left !important;
  }

  .stats-two-col{
    display:flex;
    gap:64px;
    align-items:flex-start;
    justify-content:flex-start;
    flex-wrap:wrap;
    margin-top:36px;
    direction:ltr;
  }

  .stats-two-col > section{
    flex:1 1 360px;
    margin-top:0;
  }

  .coins-card,
  .reward-card{
    min-width:0;
  }

  .reward-card .plain-block,
  .coins-card .plain-block{
    gap:8px;
  }

  #generateCertBtn{
    display:none !important;
  }

  @media (max-width:1100px){
    .paths-grid{
      grid-template-columns:repeat(3, minmax(0,1fr)) !important;
    }
  }
@media (max-width:980px){
  .qoyn-layout{flex-direction:column}
  .qoyn-sidebar{
    width:100%;
    min-width:0;
    flex-direction:row;
    justify-content:flex-start;
    align-items:center;
    overflow-x:auto;
    padding:16px 14px;
    border-right:0;
    border-bottom:1px solid rgba(10,46,93,.10);
    gap:14px;
  }
  .sidebar-brand{
    width:auto;
    flex:0 0 auto;
    margin-bottom:0;
    align-items:center;
    margin-top:6px;
  }

  .sidebar-logo-text{
    font-size:22px;
  }
  .sidebar-nav{
    width:auto;
    flex-direction:row;
    align-items:flex-start;
    gap:8px;
    flex:0 0 auto;
    margin-top:0;
  }
  .sidebar-link{
    width:96px;
    min-height:80px;
    flex:0 0 auto;
    padding:10px 6px;
  }
  .qoyn-main{width:100%}
  .qoyn-main .container{padding:20px 18px 54px !important}
  .flat-section h2{font-size:30px}
  .paths-grid{grid-template-columns:repeat(2, minmax(0,1fr)) !important}
  .row{display:block !important}
  .col{width:100% !important;margin-top:18px !important}
  .container{padding:22px 18px 54px !important}
  h1{font-size:28px !important}
  .stats-two-col{
    flex-direction:column;
    gap:24px;
  }
  .stats-two-col > section{
    width:100%;
  }
}

  @media (max-width:640px){

    .qoyn-sidebar{
      padding:16px 12px;
    }

    .container,
    .qoyn-main .container{
      padding:0 10px 60px !important;
    }

    .flat-section{
      margin-top:24px;
    }

    .flat-section h2{
      font-size:24px;
    }

    .qoyn-welcome{
      margin-bottom:16px;
      font-size:16px;
    }

    .paths-grid{
      grid-template-columns:1fr !important;
    }

    #majorInput{
      width:100%;
    }

    .flat-inline,
    .major-input-row{
      width:100%;
    }

    .flat-inline .btn,
    .major-input-row .btn{
      width:100%;
    }
  }

/* ===== QOYN index redesign: same functions, new layout only ===== */
:root{--navy:#0A2E5D;--navy2:#123d78;--yellow:#FFC24A;--bg:#F7F9FC;--text:#10233f;--muted:#6b7788;--line:#dfe6ef}
body{margin:0!important;background:var(--bg)!important;color:var(--text)!important;font-family:"Poppins",system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif!important;overflow-x:hidden}
h1,h2,h3,b{font-family:"Montserrat",sans-serif!important}.qoyn-layout{min-height:100vh;display:flex!important;width:100%;background:var(--bg)!important;direction:ltr!important;gap:0!important}.qoyn-sidebar{width:122px!important;min-width:122px!important;min-height:100vh!important;background:#fff!important;border-right:1px solid rgba(10,46,93,.08)!important;padding:24px 14px 18px!important;display:flex!important;flex-direction:column!important;align-items:center!important;gap:22px!important;position:sticky!important;top:0!important;align-self:flex-start!important;z-index:20!important;box-shadow:none!important}.sidebar-brand{width:100%!important;margin:0 0 18px!important;display:flex!important;justify-content:center!important}.sidebar-logo-text{color:var(--navy)!important;text-decoration:none!important;font-family:"Montserrat",sans-serif!important;font-weight:900!important;font-size:25px!important;letter-spacing:.5px!important;line-height:1!important}.sidebar-nav{width:100%!important;display:flex!important;flex-direction:column!important;gap:16px!important;align-items:stretch!important;margin:0!important}.sidebar-link{position:relative!important;width:100%!important;min-height:48px!important;display:grid!important;grid-template-columns:22px 1fr!important;align-items:center!important;gap:10px!important;padding:12px 10px!important;border-radius:12px!important;border:0!important;background:transparent!important;text-decoration:none!important;color:#506176!important;cursor:pointer!important;font:inherit!important;transition:.18s ease!important;text-align:left!important}.sidebar-link:hover,.sidebar-link.active,.sidebar-link:first-child{background:#f4f7fc!important;color:var(--navy)!important}.sidebar-link.active::before,.sidebar-link:first-child::before{content:""!important;position:absolute!important;left:-14px!important;top:7px!important;bottom:7px!important;width:3px!important;border-radius:20px!important;background:var(--navy)!important}.sidebar-icon{width:22px!important;height:22px!important;display:grid!important;place-items:center!important;line-height:0!important}.sidebar-icon svg{width:19px!important;height:19px!important;stroke:currentColor!important;display:block!important}.sidebar-text{font-size:10px!important;line-height:1.25!important;font-weight:700!important;text-align:left!important;color:inherit!important;max-width:none!important}.sidebar-btn{appearance:none!important;-webkit-appearance:none!important;text-align:left!important}#generateCertBtn{display:none!important}.qoyn-main{width:calc(100% - 122px)!important;background:var(--bg)!important;direction:ltr!important}.container,.qoyn-main .container{width:100%!important;max-width:none!important;padding:24px 28px 24px!important;margin:0!important}.qoyn-welcome{margin:0 0 18px!important;color:#25364d!important;font-size:11px!important;font-weight:700!important;direction:ltr!important;text-align:left!important;padding:0!important}.qoyn-welcome::before{content:"👋 "}.flat-section{margin-top:22px!important;direction:ltr!important;text-align:left!important}.flat-section h2,.major-card h2,.coins-card h2,.reward-card h2{margin:0 0 16px!important;color:var(--navy)!important;font-size:22px!important;line-height:1.15!important;font-weight:900!important;letter-spacing:-.5px!important;text-align:left!important}.flat-section h2::after,.major-card h2::after{content:"";display:block;width:28px;height:3px;background:var(--yellow);border-radius:99px;margin-top:9px}.coins-card h2::after,.reward-card h2::after{display:none!important}.major-card,.coins-card,.reward-card{background:transparent!important;border:0!important;box-shadow:none!important;padding:0!important;border-radius:0!important;direction:ltr!important;text-align:left!important}.flat-inline{display:flex!important;gap:12px!important;align-items:center!important;flex-wrap:wrap!important}.flat-stack{display:flex!important;flex-direction:column!important;gap:12px!important;align-items:stretch!important}.major-input-row{max-width:640px!important;flex-wrap:nowrap!important}input,textarea,select,.input{font-family:"Poppins",system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif!important;background:#fff!important;color:#23344d!important;border:1px solid #d9e1ec!important;border-radius:9px!important;outline:none!important;box-shadow:0 2px 8px rgba(16,35,63,.025)!important;font-size:11px!important;transition:.18s ease!important}input:focus,textarea:focus,select:focus,.input:focus{border-color:#8fa4c1!important;box-shadow:0 0 0 3px rgba(10,46,93,.07)!important;transform:none!important}#majorInput{width:520px!important;height:38px!important;min-height:38px!important;padding:0 42px 0 18px!important;font-size:12px!important;font-weight:700!important;border-radius:10px!important;appearance:auto!important}.btn,.btn.primary,.btn.ghost,.btn.gray{font-family:"Montserrat",sans-serif!important;display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:9px!important;min-height:38px!important;height:38px!important;padding:0 19px!important;border:0!important;border-radius:10px!important;background:linear-gradient(135deg,#173d78,#092a5b)!important;color:#fff!important;font-size:10px!important;font-weight:900!important;box-shadow:0 8px 18px rgba(10,46,93,.20)!important;cursor:pointer!important;transition:.18s ease!important;width:auto!important;min-width:auto!important}.btn:hover{transform:translateY(-2px)!important;box-shadow:0 12px 24px rgba(10,46,93,.25)!important}.small-btn{min-width:76px!important}#saveMajorBtn::before{content:"▣";font-size:12px;opacity:.9}.muted{color:var(--muted)!important;font-size:11px!important;line-height:1.55!important;font-weight:600!important;opacity:1!important}#majorMsg{color:#27a577!important;position:relative!important;padding-left:22px!important;margin-top:8px!important}#majorMsg::before{content:"✓";position:absolute;left:0;top:0;width:14px;height:14px;border-radius:50%;border:1px solid #27a577;display:grid;place-items:center;font-size:9px;line-height:1}.paths-grid{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:16px!important;width:100%!important;margin-top:8px!important}.path-select-card{position:relative!important;width:100%!important;min-width:0!important;height:176px!important;padding:0!important;overflow:hidden!important;background:#fff!important;border:1px solid #dfe6ef!important;border-radius:10px!important;box-shadow:0 8px 20px rgba(16,35,63,.06)!important;display:flex!important;flex-direction:column!important;align-items:stretch!important;cursor:pointer!important;transition:.18s ease!important;text-align:left!important;transform:none!important}.path-select-card:hover,.path-select-card.selected{border-color:#173d78!important;box-shadow:0 12px 28px rgba(16,35,63,.10)!important;transform:translateY(-2px)!important}.path-select-card::before{content:"Course";position:absolute;top:18px;left:20px;z-index:2;background:#173d78;color:#fff;border-radius:99px;padding:4px 12px;font-size:8px;font-weight:900;font-family:"Montserrat",sans-serif}.path-select-card.selected::after{content:"🟡 Selected";position:absolute;top:-11px;left:18px;z-index:3;background:#fff7df;color:#d59a00;border:1px solid #ffe4a5;border-radius:99px;padding:5px 11px;font-size:8px;font-weight:900;box-shadow:0 6px 14px rgba(16,35,63,.08)}.path-select-media{width:100%!important;height:112px!important;object-fit:cover!important;background:#f3f6fb!important;display:block!important;padding-top:18px!important;flex:0 0 112px!important}.path-select-title{padding:13px 48px 12px 20px!important;font-family:"Montserrat",sans-serif!important;color:var(--navy)!important;font-size:10px!important;font-weight:900!important;white-space:nowrap!important;overflow:hidden!important;text-overflow:ellipsis!important;line-height:1.3!important;text-align:left!important}.path-select-title::after{content:"→";position:absolute;right:13px;bottom:12px;width:25px;height:25px;border-radius:50%;display:grid;place-items:center;background:#fff;border:1px solid #dfe6ef;color:var(--navy);font-size:14px;font-weight:900;box-shadow:0 4px 10px rgba(16,35,63,.06)}.path-select-card.selected .path-select-title::after{background:#123d78;color:#fff;border-color:#123d78}.coins-card h2,.reward-card h2{display:flex!important;align-items:center!important;gap:12px!important}.item,.card{background:#fff!important;border:1px solid #dfe6ef!important;border-radius:12px!important;box-shadow:0 8px 20px rgba(16,35,63,.06)!important}.stats-two-col{display:grid!important;grid-template-columns:1fr 1fr!important;gap:20px!important;margin-top:20px!important;direction:ltr!important}.stats-two-col>section{margin-top:0!important;height:100%!important;box-sizing:border-box!important}.coins-card,.reward-card{min-height:158px!important;height:100%!important;box-sizing:border-box!important;background:#fff!important;border:1px solid #dfe6ef!important;border-radius:12px!important;box-shadow:0 8px 20px rgba(16,35,63,.06)!important;padding:18px!important;position:relative!important;overflow:hidden!important}.coins-card::after{content:"🪙";position:absolute;right:30px;top:28px;font-size:48px;filter:drop-shadow(0 8px 12px rgba(255,194,74,.18))}.coins-card h2,.reward-card h2{font-size:16px!important;margin-bottom:12px!important}.coins-card h2::before,.reward-card h2::before{display:none!important}.flat-info,.plain-block{display:flex!important;flex-direction:column!important;gap:7px!important;align-items:flex-start!important;text-align:left!important}#coinsTotal{font-size:15px!important;color:var(--navy)!important}.badge{display:inline-flex!important;align-items:center!important;gap:6px!important;border-radius:99px!important;padding:8px 14px!important;font-size:10px!important;font-weight:900!important;font-family:"Montserrat",sans-serif!important}.badge.ok{background:#fff4d4!important;color:#8a6a00!important;border:0!important}.badge.ok::before{content:"👑"}#lrBox{position:relative!important;padding-left:152px!important;min-height:94px!important;margin-top:4px!important}#lrBox::before{content:"▶";position:absolute;left:0;top:0;width:130px;height:90px;border-radius:13px;background:linear-gradient(135deg,#234f99,#071f4b);color:#fff;display:grid;place-items:center;font-size:38px;box-shadow:0 10px 26px rgba(10,46,93,.18)}#lrBox .plain-block{gap:9px!important;font-size:11px!important;padding-top:4px!important}#lrTotal{color:var(--navy)!important;font-size:15px!important}#lrEmpty{margin-top:10px!important}.pill{display:inline-flex!important;background:#fff!important;border:1px solid #dfe6ef!important;border-radius:99px!important;box-shadow:0 5px 14px rgba(16,35,63,.04)!important;color:#25364d!important;font-size:10px!important;font-weight:700!important;padding:8px 12px!important}.qoyne-floating-assistant,#qoyneFloatingAssistant{right:22px!important;bottom:16px!important;z-index:9999!important}@media(max-width:1100px){.paths-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}.stats-two-col{grid-template-columns:1fr!important}}@media(max-width:820px){.qoyn-layout{flex-direction:column!important}.qoyn-sidebar{position:relative!important;width:100%!important;min-width:0!important;min-height:auto!important;flex-direction:row!important;justify-content:flex-start!important;overflow-x:auto!important;border-right:0!important;border-bottom:1px solid rgba(10,46,93,.08)!important}.sidebar-brand{width:auto!important;margin:0 12px 0 0!important}.sidebar-nav{flex-direction:row!important;width:auto!important}.sidebar-link{min-width:96px!important}.qoyn-main{width:100%!important}}@media(max-width:560px){.container,.qoyn-main .container{padding:18px 14px 36px!important}.paths-grid{grid-template-columns:1fr!important}.major-input-row{flex-wrap:wrap!important}#majorInput{width:100%!important}.btn{width:100%!important}.flat-section h2{font-size:20px!important}#lrBox{padding-left:0!important;padding-top:104px!important}}



/* ===== Final requested tweaks: paths, course details, sidebar promo, AI bot ===== */
.sidebar-learn-card,
.qoyne-floating-assistant,
#qoyneFloatingAssistant{
  display:none !important;
  visibility:hidden !important;
  opacity:0 !important;
  pointer-events:none !important;
}
.paths-grid{grid-template-columns:repeat(4,310px)!important;justify-content:space-between!important;gap:22px!important;align-items:stretch!important;}
.path-select-card{height:215px!important;border-radius:12px!important;}
.path-select-media{height:138px!important;flex-basis:138px!important;object-fit:cover!important;padding-top:18px!important;}
.path-select-title{min-height:77px!important;padding:17px 52px 16px 20px!important;font-size:10.5px!important;display:flex!important;align-items:center!important;}
.path-select-title::after{right:15px!important;bottom:18px!important;width:27px!important;height:27px!important;}
@media(max-width:1350px){.paths-grid{grid-template-columns:repeat(4,minmax(240px,1fr))!important;gap:18px!important;}}
@media(max-width:1100px){.paths-grid{grid-template-columns:repeat(2,minmax(260px,1fr))!important;justify-content:stretch!important;}}
@media(max-width:560px){.paths-grid{grid-template-columns:1fr!important;}}

  

/* FINAL requested sizing: bigger Choose Major select and right-side buttons */
.major-card h2{
  font-size:28px!important;
  line-height:1.15!important;
  margin-bottom:20px!important;
}

.major-card h2::after{
  width:34px!important;
  height:3px!important;
  margin-top:11px!important;
}

.major-input-row{
  max-width:820px!important;
  gap:14px!important;
  align-items:center!important;
}

#majorInput{
  width:650px!important;
  height:48px!important;
  min-height:48px!important;
  padding:0 48px 0 22px!important;
  font-size:14px!important;
  font-weight:800!important;
  border-radius:12px!important;
}

#saveMajorBtn{
  height:48px!important;
  min-height:48px!important;
  min-width:112px!important;
  padding:0 28px!important;
  font-size:13px!important;
  border-radius:12px!important;
}

#saveMajorBtn::before{
  font-size:14px!important;
}

.path-select-title::after{
  width:32px!important;
  height:32px!important;
  right:16px!important;
  bottom:17px!important;
  font-size:16px!important;
}

@media(max-width:820px){
  .major-input-row{max-width:100%!important;}
  #majorInput{width:100%!important;}
  #saveMajorBtn{width:auto!important;}
}

@media(max-width:560px){
  #saveMajorBtn{width:100%!important;}
}

  

/* ===== Final tweak: bigger sidebar menu items ===== */
.qoyn-sidebar{
  width:150px!important;
  min-width:150px!important;
  padding:28px 16px 18px!important;
}

.sidebar-brand{
  margin-bottom:28px!important;
}

.sidebar-logo-text{
  font-size:30px!important;
  letter-spacing:.7px!important;
}

.sidebar-nav{
  gap:22px!important;
}

.sidebar-link{
  min-height:58px!important;
  grid-template-columns:30px 1fr!important;
  gap:12px!important;
  padding:15px 14px!important;
  border-radius:14px!important;
}

.sidebar-link.active::before,
.sidebar-link:first-child::before{
  left:-16px!important;
  top:8px!important;
  bottom:8px!important;
  width:4px!important;
}

.sidebar-icon{
  width:30px!important;
  height:30px!important;
}

.sidebar-icon svg{
  width:24px!important;
  height:24px!important;
  stroke-width:2.2!important;
}

.sidebar-text{
  font-size:13px!important;
  line-height:1.12!important;
  font-weight:800!important;
  letter-spacing:-.15px!important;
}

.qoyn-main{
  width:calc(100% - 150px)!important;
}

@media(max-width:820px){
  .qoyn-sidebar{
    width:100%!important;
    min-width:0!important;
  }
  .qoyn-main{
    width:100%!important;
  }
  .sidebar-link{
    min-width:126px!important;
  }
}


/* ===== Sidebar final fix: no broken text ===== */
.qoyn-sidebar{
  width:220px!important;
  min-width:220px!important;
  padding:28px 18px 18px!important;
  align-items:stretch!important;
}
.sidebar-brand{
  justify-content:flex-start!important;
  padding-left:10px!important;
  margin-bottom:28px!important;
}
.sidebar-logo-text{
  font-size:32px!important;
  white-space:nowrap!important;
}
.sidebar-nav{
  width:100%!important;
  gap:20px!important;
  align-items:stretch!important;
}
.sidebar-link{
  width:100%!important;
  min-height:60px!important;
  display:flex!important;
  align-items:center!important;
  justify-content:flex-start!important;
  gap:16px!important;
  padding:15px 18px!important;
  border-radius:18px!important;
  white-space:nowrap!important;
  overflow:visible!important;
  text-align:left!important;
}
.sidebar-icon{
  flex:0 0 28px!important;
  width:28px!important;
  height:28px!important;
}
.sidebar-icon svg{
  width:23px!important;
  height:23px!important;
}
.sidebar-text{
  display:block!important;
  flex:1 1 auto!important;
  min-width:0!important;
  max-width:none!important;
  white-space:nowrap!important;
  overflow:visible!important;
  text-overflow:clip!important;
  word-break:normal!important;
  overflow-wrap:normal!important;
  line-break:auto!important;
  font-size:14px!important;
  line-height:1!important;
  font-weight:800!important;
  letter-spacing:-.1px!important;
  text-align:left!important;
}
.sidebar-link.active::before,
.sidebar-link:first-child::before{
  left:-18px!important;
  top:9px!important;
  bottom:9px!important;
  width:4px!important;
}
.qoyn-main{
  width:calc(100% - 220px)!important;
}
@media(max-width:820px){
  .qoyn-sidebar{
    width:100%!important;
    min-width:0!important;
    padding:16px!important;
    align-items:center!important;
  }
  .sidebar-brand{
    padding-left:0!important;
    margin-bottom:0!important;
  }
  .sidebar-link{
    min-width:auto!important;
    width:auto!important;
  }
  .qoyn-main{
    width:100%!important;
  }
}
  
/* ===== Requested tweak: make Choose a Path cards narrower ===== */
.paths-grid{grid-template-columns:repeat(4,270px)!important;justify-content:space-between!important;gap:18px!important;align-items:stretch!important;}
.path-select-card{width:270px!important;max-width:270px!important;}
@media(max-width:1350px){.paths-grid{grid-template-columns:repeat(4,250px)!important;gap:16px!important}.path-select-card{width:250px!important;max-width:250px!important}}
@media(max-width:1100px){.paths-grid{grid-template-columns:repeat(2,minmax(260px,1fr))!important;justify-content:stretch!important}.path-select-card{width:100%!important;max-width:none!important}}
@media(max-width:560px){.paths-grid{grid-template-columns:1fr!important}}
.phase-progress-wrap{
  margin-top:14px;
  width:100%;
  max-width:420px;
}

.phase-progress-bar{
  width:100%;
  height:10px;
  background:#e6ebf2;
  border-radius:999px;
  overflow:hidden;
}

.phase-progress-fill{
  height:100%;
  width:0%;
  background:#0A2E5D;
  border-radius:999px;
  transition:width .5s ease;
}

.phase-progress-text{
  margin-top:6px;
  font-size:13px;
  font-weight:700;
  color:#0A2E5D;
  text-align:right;
}

/* ===== "Discover Your Best Path" feature ===== */
:root{--discover-accent:#6C4CE0;--discover-accent-light:#F1EDFB}

.discover-path-card{
  position:relative;
  display:flex;
  align-items:center;
  gap:24px;
  margin-top:14px;
  padding:22px;
  background:#fff;
  border:1px solid var(--line);
  border-radius:18px;
  box-shadow:0 8px 20px rgba(16,35,63,.06);
}

.discover-path-badge{
  position:absolute;
  top:16px;
  left:16px;
  z-index:2;
  background:var(--discover-accent);
  color:#fff;
  font-size:10px;
  font-weight:900;
  font-family:"Montserrat",sans-serif;
  letter-spacing:.3px;
  padding:5px 12px;
  border-radius:999px;
  box-shadow:0 6px 14px rgba(108,76,224,.28);
}

.discover-path-visual{
  position:relative;
  flex:0 0 160px;
  height:130px;
  border-radius:16px;
  background:linear-gradient(135deg,var(--discover-accent-light),#e7f0ff);
  display:flex;
  align-items:center;
  justify-content:center;
}

.discover-path-visual-icon{font-size:52px;filter:drop-shadow(0 8px 12px rgba(108,76,224,.18))}
.discover-path-visual-target{position:absolute;right:16px;bottom:14px;font-size:30px}

.discover-path-body{flex:1 1 auto;min-width:0}

.discover-path-title{
  display:flex;
  align-items:center;
  gap:8px;
  font-family:"Montserrat",sans-serif;
  font-weight:900;
  font-size:19px;
  color:var(--navy);
}

.discover-sparkle{color:var(--discover-accent)}

.discover-path-desc{
  margin:8px 0 14px;
  color:var(--muted);
  font-size:12.5px;
  font-weight:600;
  line-height:1.6;
  max-width:560px;
}

.discover-path-features{
  display:flex;
  flex-wrap:wrap;
  gap:22px;
}

.discover-feature{
  display:flex;
  align-items:center;
  gap:10px;
  font-size:11px;
}

.discover-feature b{color:var(--navy);font-size:12px}
.discover-feature .muted{font-size:10.5px}

.discover-feature-icon{
  width:34px;
  height:34px;
  flex:0 0 34px;
  border-radius:10px;
  background:var(--discover-accent-light);
  display:grid;
  place-items:center;
  font-size:16px;
}

.discover-path-cta{
  flex:0 0 auto;
  display:flex;
  flex-direction:column;
  align-items:center;
  gap:10px;
  padding-left:14px;
}

#startDiscoveryBtn{
  background:linear-gradient(135deg,var(--discover-accent),#4b32ad)!important;
  box-shadow:0 10px 22px rgba(108,76,224,.30)!important;
  white-space:nowrap;
}

.discover-path-time{font-size:10px!important;text-align:center}

.or-divider{
  display:flex;
  align-items:center;
  gap:16px;
  margin:22px 0;
  color:var(--muted);
  font-size:11px;
  font-weight:800;
  letter-spacing:.5px;
}
.or-divider::before,.or-divider::after{content:"";flex:1;height:1px;background:var(--line)}

@media (max-width:820px){
  .discover-path-card{flex-direction:column;align-items:stretch;text-align:center}
  .discover-path-visual{width:100%;flex:0 0 120px}
  .discover-path-features{justify-content:center}
  .discover-path-cta{padding-left:0;width:100%}
  #startDiscoveryBtn{width:100%!important}
}

/* ---- Modal base (shared by the discovery modal) ---- */
.modal-overlay{
  display:none;
  position:fixed;
  inset:0;
  background:rgba(10,20,40,.55);
  align-items:center;
  justify-content:center;
  z-index:2000;
  padding:20px;
}
.modal-overlay.open{display:flex}
.modal-panel{
  background:#fff;
  width:100%;
  border-radius:18px;
  box-shadow:0 24px 60px rgba(10,20,40,.28);
  overflow:hidden;
  display:flex;
  flex-direction:column;
  max-height:88vh;
}
.modal-header{
  display:flex;
  align-items:center;
  justify-content:space-between;
  gap:12px;
  padding:18px 22px;
  border-bottom:1px solid var(--line);
}
.modal-header h3{
  margin:0;
  font-family:"Montserrat",sans-serif;
  font-weight:900;
  font-size:16px;
  color:var(--navy);
  display:flex;
  align-items:center;
  gap:8px;
}
.modal-close{
  border:0;
  background:#f3f6fb;
  width:32px;
  height:32px;
  border-radius:50%;
  font-size:18px;
  line-height:1;
  color:var(--muted);
  cursor:pointer;
}
.modal-body{padding:22px;overflow-y:auto}

/* ---- Discovery modal specifics ---- */
.discovery-modal-panel{max-width:760px}

.discovery-progress{margin-bottom:22px}
.discovery-progress-bar{height:8px;background:#eef1f6;border-radius:999px;overflow:hidden}
.discovery-progress-fill{height:100%;width:0%;background:linear-gradient(90deg,var(--discover-accent),#8f7bf0);border-radius:999px;transition:width .35s cubic-bezier(.4,0,.2,1)}
.discovery-progress-text{
  margin-top:9px;
  font-size:10.5px;
  font-weight:800;
  letter-spacing:.3px;
  text-transform:uppercase;
  color:var(--discover-accent)!important;
}

/* Fresh DOM node per question -> animation replays automatically on every render */
.discovery-step{animation:discoveryStepIn .32s cubic-bezier(.16,1,.3,1)}
@keyframes discoveryStepIn{
  from{opacity:0;transform:translateY(10px)}
  to{opacity:1;transform:translateY(0)}
}

.discovery-question-title{
  font-family:"Montserrat",sans-serif;
  font-weight:900;
  font-size:22px;
  line-height:1.3;
  letter-spacing:-.3px;
  color:var(--navy);
  margin-bottom:8px;
}

.discovery-question-subtitle{
  font-size:12.5px;
  font-weight:600;
  color:var(--muted);
  line-height:1.6;
  margin-bottom:20px;
  max-width:520px;
}

.discovery-multi-hint{
  margin-top:12px;
  font-size:10.5px!important;
  font-weight:700!important;
}

.discovery-options{
  display:grid;
  grid-template-columns:repeat(2,minmax(0,1fr));
  gap:12px;
}
@media (max-width:640px){
  .discovery-options{grid-template-columns:1fr}
}

.discovery-option-card{
  display:flex;
  align-items:center;
  gap:12px;
  width:100%;
  padding:15px 16px;
  border:2px solid var(--line);
  border-radius:14px;
  background:#fff;
  cursor:pointer;
  font-family:"Poppins",system-ui,sans-serif;
  font-size:12.5px;
  font-weight:700;
  color:var(--text);
  text-align:left;
  line-height:1.4;
  transition:border-color .18s ease, background .18s ease, box-shadow .18s ease, transform .12s ease;
}
.discovery-option-card:hover{
  border-color:#c8b9f5;
  transform:translateY(-2px);
  box-shadow:0 10px 20px rgba(108,76,224,.10);
}
.discovery-option-card:active{transform:translateY(0)}
.discovery-option-card.selected{
  border-color:var(--discover-accent);
  background:linear-gradient(135deg,var(--discover-accent-light),#ffffff);
  color:var(--navy);
  box-shadow:0 10px 22px rgba(108,76,224,.18);
}

.discovery-option-mark{
  flex:0 0 22px;
  width:22px;
  height:22px;
  border-radius:50%;
  border:2px solid #d6dce8;
  background:#fff;
  display:grid;
  place-items:center;
  font-size:12px;
  font-weight:900;
  color:#fff;
  transition:.18s ease;
}
.discovery-option-card.multi .discovery-option-mark{border-radius:7px}
.discovery-option-card.selected .discovery-option-mark{
  background:var(--discover-accent);
  border-color:var(--discover-accent);
  transform:scale(1.08);
}

.discovery-nav{display:flex;justify-content:space-between;align-items:center;margin-top:26px}
.discovery-nav .btn{min-width:96px}
.discovery-nav .btn:disabled{
  opacity:.4!important;
  cursor:not-allowed!important;
  transform:none!important;
  box-shadow:none!important;
}

.discovery-spinner{
  width:44px;height:44px;margin:30px auto 18px;
  border-radius:50%;
  border:4px solid var(--discover-accent-light);
  border-top-color:var(--discover-accent);
  animation:discoverySpin .8s linear infinite;
}
@keyframes discoverySpin{to{transform:rotate(360deg)}}
.discovery-loading-text{text-align:center;color:var(--muted);font-size:12px;font-weight:600;max-width:420px;margin:0 auto;line-height:1.6}

.discovery-results-grid{
  display:grid;
  grid-template-columns:repeat(3,minmax(0,1fr));
  gap:16px;
  margin-top:14px;
}
@media (max-width:900px){.discovery-results-grid{grid-template-columns:1fr}}

.discovery-result-card{
  border:1px solid var(--line);
  border-radius:14px;
  padding:16px;
  display:flex;
  flex-direction:column;
  gap:10px;
  background:#fbfcfe;
}
.discovery-result-card.discovery-best{border-color:var(--discover-accent);box-shadow:0 0 0 3px rgba(108,76,224,.10)}

.discovery-result-head{display:flex;align-items:center;justify-content:space-between;gap:8px}
.discovery-result-score{
  flex:0 0 auto;
  width:42px;height:42px;
  border-radius:50%;
  background:linear-gradient(135deg,var(--discover-accent),#4b32ad);
  color:#fff;
  display:grid;place-items:center;
  font-size:11px;font-weight:900;font-family:"Montserrat",sans-serif;
}
.discovery-result-title{font-family:"Montserrat",sans-serif;font-weight:900;color:var(--navy);font-size:13.5px;line-height:1.3}
.discovery-result-tag{
  display:inline-block;
  font-size:9px;
  font-weight:800;
  padding:3px 9px;
  border-radius:999px;
  background:#eef4fb;
  color:var(--navy);
  width:fit-content;
}
.discovery-result-tag.external{background:var(--discover-accent-light);color:var(--discover-accent)}

.discovery-result-section b{display:block;font-size:10px;color:var(--navy);margin-bottom:4px;text-transform:uppercase;letter-spacing:.3px}
.discovery-result-section p,.discovery-result-section{font-size:11.5px;color:#3a4a63;line-height:1.55}

.discovery-chip-list{display:flex;flex-wrap:wrap;gap:6px}
.discovery-chip{background:#fff;border:1px solid var(--line);border-radius:999px;padding:4px 10px;font-size:10px;font-weight:700;color:#3a4a63}
.discovery-chip.gap{background:#fff5ea;border-color:#f2dcb8;color:#8a5a00}

.discovery-result-source{font-size:9.5px;color:var(--muted);font-style:italic;border-top:1px dashed var(--line);padding-top:8px}

.discovery-choose-btn{width:100%;justify-content:center!important;margin-top:4px}

.discovery-confirm-box{
  text-align:center;
  padding:20px 10px 6px;
}
.discovery-confirm-icon{font-size:44px;margin-bottom:10px}
.discovery-confirm-title{font-family:"Montserrat",sans-serif;font-weight:900;color:var(--navy);font-size:16px;margin-bottom:8px}
.discovery-confirm-desc{color:var(--muted);font-size:12px;font-weight:600;max-width:440px;margin:0 auto 18px;line-height:1.6}

/* ===== Build Your AI Profile (Phase 1) — reuses this page's own tokens (--navy/--yellow/--card/--stroke/--shadow-soft/--radius), no new palette ===== */

/* Choose Your Major — compact horizontal card */
.major-card-box{
  background:#fff; border:1px solid var(--stroke); border-radius:var(--radius-lg);
  box-shadow:var(--shadow-soft); padding:20px 24px;
}
.major-card-row{ display:flex; align-items:center; justify-content:space-between; gap:20px; flex-wrap:wrap; }
.major-card-title{ font-size:20px !important; margin:0 !important; white-space:nowrap; }

/* One profile workspace (Academic / Interests / Skills, or the 4-column
   Experience & Learning group) — a single bordered surface with internal
   dividers, not several separate shadowed cards. */
.aip-workspace{
  background:var(--card); border:1px solid var(--stroke); border-radius:var(--radius-lg);
  box-shadow:var(--shadow-soft); padding:24px 26px; margin-top:16px;
}
.aip-workspace-row{ display:grid; grid-template-columns:repeat(3, minmax(0,1fr)); gap:0; align-items:start; }
.aip-col{ padding:0 24px; border-right:1px solid var(--stroke2); display:flex; flex-direction:column; min-width:0; }
.aip-col:first-child{ padding-left:0; }
.aip-col:last-child{ border-right:none; padding-right:0; }
.aip-add-btn{ margin-top:10px; align-self:flex-start; }

.aip-exp-head{ margin-bottom:14px; }
.aip-exp-row{ display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:0; align-items:start; }
.aip-exp-col{ padding:0 20px; border-right:1px solid var(--stroke2); min-width:0; }
.aip-exp-col:first-child{ padding-left:0; }
.aip-exp-col:last-child{ border-right:none; padding-right:0; }
.aip-exp-icon{
  width:22px; height:22px; display:inline-flex; align-items:center; justify-content:center; color:var(--navy); flex-shrink:0;
}
.aip-exp-icon svg{ width:18px; height:18px; display:block; }

@media(max-width:1100px){
  .aip-workspace-row{ grid-template-columns:1fr; }
  .aip-col{ padding:0; border-right:none; border-bottom:1px solid var(--stroke2); padding-bottom:18px; margin-bottom:18px; }
  .aip-col:last-child{ border-bottom:none; margin-bottom:0; padding-bottom:0; }
  .aip-exp-row{ grid-template-columns:repeat(2, minmax(0,1fr)); gap:20px 0; }
  .aip-exp-col{ border-right:none; }
  .aip-exp-col:nth-child(odd){ border-right:1px solid var(--stroke2); padding-right:20px; }
}
@media(max-width:640px){
  .aip-exp-row{ grid-template-columns:1fr; }
  .aip-exp-col{ padding:0 !important; border-right:none !important; border-bottom:1px solid var(--stroke2); padding-bottom:16px !important; margin-bottom:16px; }
  .aip-exp-col:last-child{ border-bottom:none; margin-bottom:0; padding-bottom:0 !important; }
}

.aiprofile-block-header{ display:flex; align-items:center; gap:10px; margin-bottom:4px; }
.aiprofile-block-num{
  width:32px; height:32px; border-radius:10px; background:rgba(10,46,93,.08); color:var(--navy);
  display:flex; align-items:center; justify-content:center; font-weight:800; font-size:14.5px; flex-shrink:0;
}
.aiprofile-block-num.small{ width:26px; height:26px; font-size:12.5px; border-radius:8px; }
.aiprofile-block-title{
  font-family:"Montserrat",sans-serif; font-weight:800; font-size:17px; color:var(--navy);
}
.aiprofile-block-sub{ color:var(--muted); font-size:13.5px; margin-bottom:12px; }
.aiprofile-label{ display:block; font-size:13px; font-weight:700; color:var(--text); margin-bottom:6px; }
.aiprofile-error{ color:#c0392b; font-size:12.5px; margin-top:6px; min-height:16px; }

.aiprofile-stack{ display:flex; flex-direction:column; gap:14px; }
.aiprofile-stack .aiprofile-label{ margin-bottom:8px; }

.toggle-group{ display:flex; gap:8px; }
.toggle-chip{
  padding:9px 18px; border-radius:999px; border:1px solid var(--stroke); background:#fff;
  cursor:pointer; font-weight:700; font-size:14px; color:var(--navy); font-family:"Poppins",sans-serif;
}
.toggle-chip.active{ background:var(--navy); color:#fff; border-color:var(--navy); }

.chip-row{ display:flex; flex-wrap:wrap; gap:8px; margin-bottom:10px; }
.aip-chip{
  display:inline-flex; align-items:center; gap:6px; background:var(--navy); color:#fff;
  padding:7px 14px; border-radius:999px; font-size:13px; font-weight:700;
}
.aip-chip button{ background:none; border:none; color:#fff; cursor:pointer; font-size:14px; line-height:1; padding:0; }
.aip-chip-option{
  padding:7px 14px; border-radius:999px; border:1px dashed var(--navy); background:#fff;
  color:var(--navy); font-weight:700; font-size:13px; cursor:pointer;
}
.aip-search-results{
  position:relative; margin-top:6px; max-width:100%; border:1px solid var(--stroke); border-radius:14px;
  background:#fff; box-shadow:var(--shadow-soft); max-height:220px; overflow-y:auto; display:none;
}
.aip-search-results.open{ display:block; }
.aip-search-result-item{ padding:9px 14px; cursor:pointer; font-size:14px; }
.aip-search-result-item:hover{ background:#f0f3ff; }

/* Edit/add form for a project/experience/course/certificate entry */
.aip-entry-card{
  border:1px solid var(--stroke); border-radius:16px; padding:14px 16px; margin-bottom:10px;
  background:#fbfcff; position:relative;
}
.aip-entry-card .aip-remove{ position:absolute; top:10px; right:10px; }
.aip-remove{
  width:30px; height:30px; border-radius:9px; border:1px solid var(--stroke); background:#fff;
  color:#c0392b; cursor:pointer; font-size:14px;
}
.aip-skill-row{ display:grid; grid-template-columns:1fr 150px 32px; gap:8px; align-items:center; margin-bottom:8px; }
@media(max-width:640px){ .aip-skill-row{ grid-template-columns:1fr; } }

/* Compact summary row (view mode) for a saved project/experience/course/certificate */
.aip-compact-item{
  border:1px solid var(--stroke); border-radius:12px; padding:10px 12px; margin-bottom:8px;
  background:#fbfcff; display:flex; align-items:flex-start; justify-content:space-between; gap:10px;
}
.aip-compact-main{ flex:1; min-width:0; }
.aip-compact-title{ font-weight:700; font-size:13.5px; color:var(--text); }
.aip-compact-sub{
  font-size:12px; color:var(--muted); margin-top:2px; overflow:hidden; text-overflow:ellipsis;
  display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical;
}
.aip-compact-tags{ display:flex; flex-wrap:wrap; gap:4px; margin-top:6px; }
.aip-compact-tag{ background:#eef1fb; color:var(--navy); font-size:10.5px; font-weight:700; padding:2px 8px; border-radius:999px; }
.aip-compact-actions{ display:flex; gap:6px; flex-shrink:0; }
.aip-icon-btn{
  width:28px; height:28px; border-radius:8px; border:1px solid var(--stroke); background:#fff;
  cursor:pointer; font-size:12px; display:flex; align-items:center; justify-content:center; padding:0;
}
.aip-icon-btn.edit{ color:var(--navy); }
.aip-icon-btn.delete{ color:#c0392b; }

/* Profile Analysis — full-width horizontal: text left, icon center, actions right */
.aip-analysis-box{
  background:var(--card); border:1px solid var(--stroke); border-radius:var(--radius-lg);
  box-shadow:var(--shadow-soft); padding:24px 28px; margin-top:16px;
  display:flex; align-items:center; gap:28px; flex-wrap:wrap;
}
.aip-analysis-left{ flex:2 1 320px; min-width:260px; }
.aip-analyze-note{ color:var(--muted); font-size:13.5px; margin:8px 0 6px; max-width:520px; }
.aip-analyze-time{ color:var(--muted); font-size:12px; margin:0; }
.aip-analysis-center{
  flex:0 0 auto; width:64px; height:64px; border-radius:50%;
  background:linear-gradient(135deg, rgba(124,92,252,.12), rgba(10,46,93,.06));
  display:flex; align-items:center; justify-content:center; color:#5B3FD6;
}
.aip-analysis-center svg{ width:30px; height:30px; }
.aip-analysis-right{ flex:1 1 200px; display:flex; flex-direction:column; align-items:stretch; gap:8px; min-width:200px; max-width:260px; }

.aip-analyze-primary-btn.btn{
  background:linear-gradient(135deg,#7C5CFC,#5B3FD6) !important; color:#fff !important; border:none !important;
  box-shadow:0 14px 28px rgba(91,63,214,.28) !important;
}
.aip-analyze-primary-btn.btn:hover{ transform:translateY(-2px) !important; box-shadow:0 20px 36px rgba(91,63,214,.34) !important; }

.aip-reanalyze-btn.btn.ghost{
  background:#fff !important; border:1px solid var(--navy) !important; color:var(--navy) !important; box-shadow:none !important;
}
.aip-reanalyze-btn.btn.ghost:hover{ background:rgba(10,46,93,.04) !important; transform:none !important; }

.aip-add-btn.btn.ghost{
  background:transparent !important; border:1px dashed rgba(10,46,93,.45) !important; color:var(--navy) !important;
  box-shadow:none !important; font-size:12.5px !important; min-height:34px !important; height:34px !important; padding:0 14px !important;
}
.aip-add-btn.btn.ghost:hover{ background:rgba(10,46,93,.04) !important; transform:none !important; }

.aip-last-analyzed{ color:var(--muted); font-size:11.5px; }

@media(max-width:900px){
  .aip-analysis-box{ flex-direction:column; align-items:stretch; text-align:left; }
  .aip-analysis-center{ display:none; }
  .aip-analysis-right{ max-width:none; }
}

/* =====================================================================
   Visual redesign pass — reference-image alignment (frontend/CSS only).
   Everything below is an additive override layer appended after all
   existing rules, so it always wins on source order without needing to
   touch a single line of the styles above. No IDs/classes used by JS are
   renamed; only presentation changes.
   ===================================================================== */

/* Hide the floating AI assistant widget only — its functionality/backend
   is completely untouched, this purely hides the visual bubble. Actual
   element confirmed via live DOM inspection: #utbnAiWidget. */
.qoyne-floating-assistant, #qoyneFloatingAssistant,
#utbnAiWidget, .utbnAiWidget { display:none !important; }

/* ---------- Sidebar: wider, icon+text nav rows, filled active state ---------- */
.qoyn-sidebar{
  width:238px !important; min-width:238px !important;
  padding:26px 18px 22px !important;
  justify-content:flex-start !important;
  gap:6px !important;
}
.qoyn-main{ width:calc(100% - 238px) !important; background:#EEF1F8 !important; }
.sidebar-brand{ justify-content:flex-start !important; margin:0 6px 26px !important; }
.sidebar-nav{ gap:6px !important; }
.sidebar-link{
  grid-template-columns:22px 1fr !important;
  padding:12px 14px !important;
  border-radius:12px !important;
  gap:12px !important;
  min-height:44px !important;
}
.sidebar-link .sidebar-text{ font-size:13.5px !important; font-weight:700 !important; }
.sidebar-link:hover, .sidebar-link.active{ background:#EAF0FF !important; color:var(--navy) !important; }
.sidebar-link:first-child{ background:transparent !important; }
.sidebar-link.active{ background:#EAF0FF !important; }
.sidebar-link.active::before, .sidebar-link:first-child::before{ display:none !important; }
/* #generateCertBtn is force-hidden by a legacy rule above; restore it using
   the same flex layout every other .sidebar-link already renders with
   (not display:grid, which broke icon/text alignment for this one item). */
#generateCertBtn{ display:flex !important; }

.sidebar-profile-card{
  margin-top:auto !important;
  width:100% !important;
  background:#fff !important;
  border:1px solid var(--stroke,#e5e9f2) !important;
  border-radius:16px !important;
  padding:18px 14px !important;
  display:flex !important; flex-direction:column !important; align-items:center !important;
  gap:6px !important;
  text-align:center !important;
  box-shadow:0 10px 24px rgba(15,23,42,.05) !important;
}
.sidebar-profile-avatar{
  width:44px; height:44px; border-radius:50%;
  background:var(--navy); color:#fff;
  display:flex; align-items:center; justify-content:center;
  font-weight:800; font-size:16px; margin-bottom:4px;
}
.sidebar-profile-name{ color:var(--navy); font-size:13.5px; }
.sidebar-profile-role{ color:var(--muted,#64748b); font-size:11.5px; margin-bottom:8px; }
.sidebar-profile-btn{
  display:inline-flex !important; align-items:center; gap:6px;
  border:1px solid var(--stroke,#dfe6ef) !important; border-radius:9px !important;
  padding:8px 14px !important; font-size:11.5px !important; font-weight:700 !important;
  color:var(--navy) !important; text-decoration:none !important; background:#fff !important;
  width:100% !important; justify-content:center !important; box-sizing:border-box !important;
}
.sidebar-profile-btn:hover{ background:#F4F7FC !important; }

/* ---------- Top bar ---------- */
.qoyn-topbar{ display:flex !important; align-items:center !important; justify-content:space-between !important; margin:0 0 20px !important; }
.qoyn-topbar .qoyn-welcome{ margin:0 !important; font-size:15px !important; }
.qoyn-topbar-right{ display:flex !important; align-items:center !important; gap:14px !important; }
.qoyn-topbar-bell{
  width:38px; height:38px; border-radius:50%; background:#fff;
  display:flex; align-items:center; justify-content:center; color:var(--navy);
  border:1px solid var(--stroke,#e5e9f2);
}
.qoyn-topbar-avatar{
  width:38px; height:38px; border-radius:50%; background:var(--navy); color:#fff;
  display:flex; align-items:center; justify-content:center; font-weight:800; font-size:14px;
}

/* ---------- Choose Your Major card ---------- */
.major-card-box{
  background:#fff !important; border:1px solid var(--stroke,#e5e9f2) !important;
  border-radius:20px !important; padding:26px 30px !important;
  box-shadow:0 10px 24px rgba(15,23,42,.05) !important;
}
.major-card-row{ display:flex !important; align-items:center !important; gap:18px !important; flex-wrap:wrap !important; }
.major-card-icon{
  width:56px; height:56px; border-radius:50%; background:#EEF1FE; color:var(--navy);
  display:flex; align-items:center; justify-content:center; flex:0 0 auto;
}
.major-card-heading{ margin-right:auto !important; }
.major-card-title{ font-size:19px !important; }
.major-card-title::after{ display:none !important; }
.major-card-sub{ margin:4px 0 0 !important; color:var(--muted,#64748b) !important; font-size:12.5px !important; font-weight:500 !important; }
/* Reference shows the "already selected" state as a small green pill
   badge, not a plain text line — this is the same pre-existing #majorMsg
   element/content, restyled only. */
#majorMsg:not(:empty){
  display:inline-flex !important; align-items:center !important;
  background:#E9F9F1 !important; color:#1F9D64 !important;
  border-radius:99px !important; padding:5px 12px 5px 26px !important;
  font-size:11.5px !important; font-weight:700 !important; margin-top:8px !important;
}
#majorMsg:not(:empty)::before{
  left:8px !important; width:13px !important; height:13px !important;
  border-color:#1F9D64 !important; color:#1F9D64 !important; font-size:8px !important;
}

/* Topbar avatar dropdown chevron (decorative only, no menu attached) */
.qoyn-topbar-avatar::after{
  content:""; display:inline-block; width:6px; height:6px;
  border-right:1.6px solid #C7CEDB; border-bottom:1.6px solid #C7CEDB;
  transform:rotate(45deg); position:relative; left:20px; top:-1px;
}
.major-card-icon{ width:64px !important; height:64px !important; }

/* ---------- Section headings ---------- */
#buildAiProfile > h2{ font-size:20px !important; }

/* ---------- 3-column workspace: real cards ---------- */
.aip-workspace-row{ display:flex !important; gap:18px !important; align-items:stretch !important; }
.aip-col{
  background:#fff !important; border:1px solid var(--stroke,#e5e9f2) !important;
  border-radius:18px !important; padding:22px !important; position:relative !important;
  box-shadow:0 10px 24px rgba(15,23,42,.05) !important; flex:1 1 0 !important; min-width:0 !important;
  box-sizing:border-box !important;
}
.aip-col-deco{ position:absolute !important; top:20px !important; right:22px !important; font-size:20px !important; opacity:.55 !important; }
.aiprofile-block-num{
  display:inline-flex !important; align-items:center !important; justify-content:center !important;
  width:24px !important; height:24px !important; border-radius:50% !important;
  background:var(--navy) !important; color:#fff !important; font-size:12px !important; font-weight:800 !important;
  margin-right:4px !important;
}
.aiprofile-block-header{ display:flex !important; align-items:center !important; gap:10px !important; }
.aiprofile-block-title{ font-size:15px !important; font-weight:800 !important; color:var(--navy) !important; }
.aiprofile-block-sub{ color:var(--muted,#64748b) !important; font-size:12px !important; margin:4px 0 14px !important; }

.toggle-group{ display:inline-flex !important; background:#F1F3F8 !important; border-radius:10px !important; padding:4px !important; gap:4px !important; }
.toggle-chip{ border:0 !important; background:transparent !important; border-radius:8px !important; padding:8px 18px !important; font-size:12.5px !important; font-weight:700 !important; color:var(--muted,#64748b) !important; cursor:pointer !important; }
.toggle-chip.active{ background:var(--navy) !important; color:#fff !important; }

.chip-row{ display:flex !important; flex-wrap:wrap !important; gap:8px !important; }
#aipInterestChips .chip, .aip-interest-chip, #aipStrengthChips .chip{
  display:flex !important; align-items:center !important; gap:8px !important;
  background:#fff !important; border:1px solid var(--stroke,#e5e9f2) !important;
  border-radius:10px !important; padding:9px 12px !important; font-size:12.5px !important; font-weight:600 !important;
  width:100% !important; box-sizing:border-box !important;
}

/* ---------- Experience & Learning + Profile Analysis ---------- */
.aip-exp-head{ margin-bottom:14px !important; }
.aip-exp-row{ display:flex !important; gap:18px !important; background:#fff !important; border:1px solid var(--stroke,#e5e9f2) !important; border-radius:18px !important; padding:22px !important; box-shadow:0 10px 24px rgba(15,23,42,.05) !important; box-sizing:border-box !important; }
.aip-exp-col{ flex:1 1 0 !important; min-width:0 !important; }
.aip-exp-icon{ width:26px; height:26px; border-radius:8px; background:#EEF1FE; color:var(--navy); display:inline-flex; align-items:center; justify-content:center; }
.aip-exp-icon svg{ width:15px; height:15px; }
.aip-add-btn{ margin-top:10px !important; }

.stats-two-col{ margin-top:24px !important; }
.aip-analysis-box{
  display:flex !important; align-items:center !important; gap:24px !important; margin-top:18px !important;
  background:#fff !important; border:1px solid var(--stroke,#e5e9f2) !important; border-radius:18px !important;
  padding:24px !important; box-shadow:0 10px 24px rgba(15,23,42,.05) !important; box-sizing:border-box !important;
}
.aip-analysis-left{ flex:1 1 auto !important; }
.aip-analysis-center{ width:56px; height:56px; border-radius:50%; background:#EEF1FE; color:var(--navy); display:flex; align-items:center; justify-content:center; flex:0 0 auto; }
.aip-analysis-right{ flex:0 0 auto !important; display:flex !important; flex-direction:column !important; gap:8px !important; min-width:190px !important; }
.aip-analyze-primary-btn, .aip-reanalyze-btn{ width:100% !important; }
/* Reference uses navy for the primary analysis CTA (matches "View AI
   Results"), not the pre-existing purple accent — visual-only override. */
#aipAnalyzeBtn.aip-analyze-primary-btn.btn{
  background:linear-gradient(135deg,#173d78,#092a5b) !important;
  box-shadow:0 8px 18px rgba(10,46,93,.20) !important;
}
#aipAnalyzeBtn.aip-analyze-primary-btn.btn:hover{ box-shadow:0 12px 24px rgba(10,46,93,.25) !important; }

/* ---------- Coins & Video Reward ---------- */
.stats-two-col{ display:grid !important; grid-template-columns:1fr 1fr !important; gap:18px !important; }
.coins-card, .reward-card{ border-radius:18px !important; }
.phase-progress-bar{ height:8px !important; border-radius:99px !important; background:#EDF0F6 !important; overflow:hidden !important; }
.phase-progress-fill{ height:100% !important; background:var(--navy) !important; border-radius:99px !important; }
.phase-progress-wrap{ margin:10px 0 !important; }
/* Reference shows the coin total + progress bar directly, without this
   redundant raw text line — content/data untouched, purely hidden. */
[data-i18n="phase_targets"]{ display:none !important; }
#coinsTotal{ font-size:26px !important; font-weight:900 !important; }

@media(max-width:1100px){
  .aip-workspace-row, .aip-exp-row{ flex-direction:column !important; }
}
@media(max-width:820px){
  .qoyn-sidebar{ width:100% !important; min-width:0 !important; }
  .qoyn-main{ width:100% !important; }
  .sidebar-profile-card{ display:none !important; }
}

/* =====================================================================
   Reference-image redesign pass 2 (frontend/CSS + layout only).
   Darker navy per spec, new compact cards (Continue Your Journey /
   Profile Summary / AI Career Recommendation / Quick Actions), Career
   Interests as a 4-tile grid, a cleaner Skills & Strengths list, and a
   single 2x2 Experience & Learning card. No IDs/classes used by JS were
   removed — everything the scripts below query still exists in the DOM,
   only re-positioned/re-skinned. Appended last so it always wins.
   ===================================================================== */
:root{ --navy:#081B33; --navy-2:#0d2747; }

.qoyn-topbar-sub{ margin:2px 0 0; color:var(--muted,#64748b); font-size:12.5px; font-weight:500; }

/* ---------- Notification bell: functional popover ---------- */
.qoyn-topbar-right{ position:relative !important; }
.qoyn-topbar-bell{ cursor:pointer; border:1px solid var(--stroke,#e5e9f2); }
.qoyn-topbar-bell.is-off{ color:#94a3b8 !important; }
.notif-popover{
  position:absolute; top:48px; right:56px; z-index:40;
  width:220px; background:#fff; border:1px solid var(--stroke,#e5e9f2);
  border-radius:14px; box-shadow:0 16px 36px rgba(15,23,42,.14);
  padding:14px; display:none;
}
.notif-popover.open{ display:block; }
.notif-popover-title{ font-weight:800; font-size:12.5px; color:var(--navy); margin-bottom:10px; }
.notif-toggle-row{ display:flex; align-items:center; justify-content:space-between; gap:10px; }
.notif-toggle-row span{ font-size:12.5px; font-weight:600; color:#334155; }
.notif-switch{
  position:relative; width:38px; height:22px; border-radius:99px; background:#dbe1ec;
  border:0; cursor:pointer; padding:0; flex:0 0 auto; transition:background .18s ease;
}
.notif-switch::after{
  content:""; position:absolute; top:2px; left:2px; width:18px; height:18px; border-radius:50%;
  background:#fff; box-shadow:0 2px 4px rgba(0,0,0,.2); transition:left .18s ease;
}
.notif-switch.on{ background:var(--navy); }
.notif-switch.on::after{ left:18px; }
.notif-popover-note{ margin:10px 0 0; font-size:11px; color:#94a3b8; line-height:1.5; }

/* ---------- Avatar image support (falls back to initials already in the DOM) ---------- */
.sidebar-profile-avatar, .qoyn-topbar-avatar{ overflow:hidden; position:relative; }
.sidebar-profile-avatar img, .qoyn-topbar-avatar img{
  position:absolute; inset:0; width:100%; height:100%; object-fit:cover; border-radius:50%;
}

/* ---------- Generic compact home card, reused by every new section ---------- */
.home-card{
  background:#fff; border:1px solid var(--stroke,#e5e9f2); border-radius:18px;
  padding:20px 22px; box-shadow:0 10px 24px rgba(15,23,42,.05); box-sizing:border-box;
  min-width:0;
}
.home-card-head{ display:flex; align-items:center; gap:10px; margin-bottom:4px; }
.home-card-head svg{ width:18px; height:18px; color:var(--navy); flex:0 0 auto; }
.home-card-title{ font-family:"Montserrat",sans-serif; font-weight:800; font-size:15px; color:var(--navy); margin:0; }
.home-card-sub{ color:var(--muted,#64748b); font-size:11.5px; margin:2px 0 14px; }
.home-row-3{ display:grid; grid-template-columns:1fr 1fr 1fr; gap:18px; margin-top:18px; align-items:stretch; }
@media(max-width:1100px){ .home-row-3{ grid-template-columns:1fr; } }

/* ---------- Continue Your Journey (phase stepper) ---------- */
.phase-journey-card{ margin-top:18px; }
.phase-journey-card .home-card-head{ margin-bottom:6px; }
.phase-stepper{ display:flex; align-items:flex-start; justify-content:space-between; margin-top:18px; padding:0 8px; }
.phase-step{ display:flex; flex-direction:column; align-items:center; gap:8px; flex:0 0 auto; width:120px; text-align:center; }
.phase-step-line{ flex:1 1 auto; height:2px; background:#dbe1ec; margin-top:21px; border-radius:2px; }
.phase-step-line.done{ background:var(--navy); }
.phase-step-circle{
  width:42px; height:42px; border-radius:50%; display:flex; align-items:center; justify-content:center;
  font-weight:800; font-size:15px; background:#EDF0F6; color:#94a3b8; border:2px solid #dbe1ec;
}
.phase-step-circle.done{ background:var(--navy); color:#fff; border-color:var(--navy); }
.phase-step-circle.current{ background:var(--navy); color:#fff; border-color:var(--navy); }
.phase-step-name{ font-weight:800; font-size:13px; color:var(--navy); }
.phase-step-target{ font-size:11.5px; color:var(--muted,#64748b); }

/* ---------- Profile Summary ---------- */
.profile-summary-row{ display:flex; align-items:center; justify-content:space-between; gap:10px; padding:9px 0; border-bottom:1px solid #EEF1F6; }
.profile-summary-row:last-of-type{ border-bottom:0; }
.profile-summary-label{ font-size:12.5px; color:var(--muted,#64748b); font-weight:600; }
.profile-summary-value{ font-size:12.5px; font-weight:800; color:#1e293b; text-align:right; }
.profile-summary-pill{
  display:inline-flex; background:#EAF0FF; color:var(--navy); font-weight:800; font-size:11px;
  padding:4px 12px; border-radius:99px;
}
.home-card-action-btn{
  border:0; background:#EAF0FF; color:var(--navy); font-weight:800; font-size:11px;
  padding:6px 12px; border-radius:8px; cursor:pointer; text-decoration:none; display:inline-flex; align-items:center;
}
.home-card-action-btn:hover{ background:#dee8ff; }
.profile-summary-edit-toggle{
  border:1px dashed var(--stroke,#dfe6ef); background:transparent; color:var(--navy); font-weight:700;
  font-size:11px; padding:7px 10px; border-radius:9px; cursor:pointer; width:100%; margin-top:12px; text-align:center;
}
.profile-summary-edit-panel{ display:none; margin-top:12px; padding-top:12px; border-top:1px solid #EEF1F6; }
.profile-summary-edit-panel.open{ display:block; }

/* ---------- AI Career Recommendation ---------- */
.reco-empty{ font-size:12.5px; color:var(--muted,#64748b); font-style:italic; margin:6px 0 14px; }
.reco-result{
  display:flex; align-items:center; justify-content:space-between; gap:10px;
  background:#F5F7FC; border:1px solid var(--stroke,#e5e9f2); border-radius:14px; padding:14px 16px; margin-bottom:14px;
}
.reco-result-icon{
  width:34px; height:34px; border-radius:9px; background:var(--navy); color:#fff;
  display:flex; align-items:center; justify-content:center; flex:0 0 auto; margin-right:10px;
}
.reco-result-name{ font-weight:800; font-size:14px; color:var(--navy); }
.reco-result-note{ font-size:11px; color:var(--muted,#64748b); margin-top:2px; }
.reco-badge{ background:#E4F8EE; color:#1F9D64; font-weight:800; font-size:10.5px; padding:4px 10px; border-radius:99px; flex:0 0 auto; }
#aipAnalyzeBtn.aip-analyze-primary-btn.btn, #aipReanalyzeBtn.aip-reanalyze-btn.btn{ width:100% !important; margin-top:4px !important; }

/* ---------- Quick Actions ---------- */
.quick-actions-grid{ display:grid; grid-template-columns:1fr 1fr; gap:10px 14px; margin-top:4px; }
.quick-action-item{
  display:flex; align-items:flex-start; gap:10px; text-align:left; background:transparent; border:0;
  cursor:pointer; padding:6px 0; font-family:"Poppins",sans-serif;
}
.quick-action-icon{
  width:34px; height:34px; border-radius:9px; background:#EEF1FE; color:var(--navy); flex:0 0 auto;
  display:flex; align-items:center; justify-content:center;
}
.quick-action-icon svg{ width:16px; height:16px; }
.quick-action-title{ font-weight:800; font-size:12px; color:#1e293b; }
.quick-action-sub{ font-size:10.5px; color:var(--muted,#64748b); margin-top:1px; }

/* ---------- Career Interests: 4-tile selectable grid ---------- */
.interest-grid{ display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:4px; }
.interest-tile{
  position:relative; text-align:left; background:#fff; border:1.5px solid var(--stroke,#e5e9f2);
  border-radius:14px; padding:14px; cursor:pointer; font-family:"Poppins",sans-serif;
  transition:.15s ease;
}
.interest-tile:hover{ border-color:#c7d3ea; }
.interest-tile.selected{ border-color:var(--navy); background:#F5F8FF; }
.interest-tile-icon{
  width:32px; height:32px; border-radius:9px; display:flex; align-items:center; justify-content:center;
  font-size:16px; margin-bottom:8px;
}
.interest-tile-title{ font-weight:800; font-size:12.5px; color:#1e293b; margin-bottom:3px; }
.interest-tile-desc{ font-size:10.5px; color:var(--muted,#64748b); line-height:1.4; }
.interest-tile-check{
  position:absolute; top:12px; right:12px; width:18px; height:18px; border-radius:5px;
  border:1.5px solid #cbd5e1; background:#fff; display:flex; align-items:center; justify-content:center;
}
.interest-tile.selected .interest-tile-check{ background:var(--navy); border-color:var(--navy); color:#fff; }
.interest-tile-check svg{ width:11px; height:11px; display:none; }
.interest-tile.selected .interest-tile-check svg{ display:block; }

/* ---------- Skills & Strengths: clean list + add row ---------- */
.skills-add-row{ display:flex; gap:8px; margin-bottom:12px; }
.skills-add-row input{ flex:1; min-width:0; }
.skills-add-btn{
  border:0; background:var(--navy); color:#fff; font-weight:800; font-size:11.5px;
  padding:0 16px; border-radius:9px; cursor:pointer; white-space:nowrap;
}
.skills-add-btn:hover{ background:var(--navy-2); }
.aip-skill-row{
  grid-template-columns:1fr 130px 30px !important; background:#F8F9FC; border:1px solid #EEF1F6 !important;
  border-radius:10px !important; padding:6px 8px !important; margin-bottom:6px !important;
}
.aip-skill-row input[readonly]{ background:transparent !important; border:0 !important; box-shadow:none !important; font-weight:700 !important; font-size:12px !important; padding:0 4px !important; }
.aip-skill-row select{ font-size:11.5px !important; padding:0 8px !important; height:30px !important; min-height:30px !important; }
.aip-skill-row .aip-remove{ width:26px !important; height:26px !important; border-radius:7px !important; }
.strengths-compact{ display:flex; align-items:center; flex-wrap:wrap; gap:6px; margin:10px 0 14px; padding-top:10px; border-top:1px solid #EEF1F6; }
.strengths-compact-label{ font-size:10.5px; color:var(--muted,#64748b); font-weight:700; margin-right:2px; }

/* ---------- Experience & Learning: one card, 2x2 sub-grid ---------- */
.exp-learning-grid{ display:grid !important; grid-template-columns:1fr 1fr !important; gap:16px 20px !important; flex-direction:unset !important; background:transparent !important; border:0 !important; box-shadow:none !important; padding:0 !important; }
.exp-learning-grid .aip-exp-col{ min-width:0; }
.exp-learning-grid .aip-compact-item, .exp-learning-grid .aip-entry-card{ margin-bottom:6px; padding:8px 10px; }
.exp-learning-grid #aipProjectRows, .exp-learning-grid #aipExperienceRows,
.exp-learning-grid #aipCourseRows, .exp-learning-grid #aipCertRows{ max-height:130px; overflow-y:auto; margin-bottom:6px; }

@media(max-width:1100px){
  .interest-grid, .quick-actions-grid, .exp-learning-grid{ grid-template-columns:1fr; }
  .phase-stepper{ flex-wrap:wrap; gap:16px; }
  .phase-step-line{ display:none; }
}

/* =====================================================================
   Reference-image redesign pass 3: Quick-Actions-only editing.
   Career Interests + Skills & Strengths become one large 2-column row;
   Experience & Learning has no visible section anymore — its data and
   add/edit controls moved into the matching Quick Action modals below.
   Nothing was deleted, only re-positioned. Appended last so it wins.
   ===================================================================== */
#buildAiProfile{ grid-template-columns:1fr 1fr; }
#buildAiProfile .home-card{ padding:26px 28px; }
#buildAiProfile .interest-grid{ gap:14px; }
@media(max-width:1100px){ #buildAiProfile{ grid-template-columns:1fr; } }

/* Read-only Skills & Strengths summary (main page) — adding/editing only
   happens in the "Update Your Skills" Quick Action modal. */
.skills-summary-row{
  display:flex; align-items:center; justify-content:space-between; gap:10px;
  padding:9px 0; border-bottom:1px solid #EEF1F6;
}
.skills-summary-row:last-of-type{ border-bottom:0; }
.skills-summary-name{ font-size:12.5px; font-weight:700; color:#1e293b; }
.skills-summary-level{
  display:inline-flex; background:#EAF0FF; color:var(--navy); font-weight:800; font-size:10.5px;
  padding:3px 10px; border-radius:99px; flex:0 0 auto;
}
.skills-summary-empty{ font-size:12.5px; color:var(--muted,#64748b); font-style:italic; }

/* Quick Action modals: reuse the shared .modal-overlay/.modal-panel base */
.qa-modal-panel{ max-width:560px; }
.qa-modal-panel.qa-modal-wide{ max-width:640px; }
.qa-modal-footer{
  display:flex; align-items:center; justify-content:flex-end; gap:12px;
  padding:16px 22px; border-top:1px solid var(--line,#EEF1F6);
}
.qa-modal-status{ font-size:11.5px; color:var(--muted,#64748b); margin-right:auto; min-height:16px; }
.qa-modal-body .exp-learning-grid{ grid-template-columns:1fr; }

/* =========================================================
   FINAL FLAT WHITE LAYOUT
   Design only — no HTML / JS / PHP changes
   ========================================================= */

/* 1. Main screen background = exact white like sidebar */
.qoyn-main{
  background:#fff !important;
}

.qoyn-main .container{
  background:#fff !important;
}

/* Keep the whole page white */
.qoyn-layout{
  background:#fff !important;
}


/* 2. Remove the outer cards from the homepage sections */
/* Continue Your Journey */
.phase-journey-card{
  background:transparent !important;
  border:0 !important;
  box-shadow:none !important;
  border-radius:0 !important;
  padding:0 !important;
}

/* Profile Summary / AI Recommendation / Quick Actions */
.home-row-3 > .home-card{
  background:transparent !important;
  border:0 !important;
  box-shadow:none !important;
  border-radius:0 !important;
  padding:0 !important;
}

/* Career Interests / Skills & Strengths */
#buildAiProfile > .home-card{
  background:transparent !important;
  border:0 !important;
  box-shadow:none !important;
  border-radius:0 !important;
  padding:0 !important;
}


/* 3. Make Continue Your Journey clean and separated */
.phase-journey-card{
  margin-top:18px !important;
  margin-bottom:32px !important;
}

.phase-journey-card .home-card-head{
  margin-bottom:12px !important;
}

.phase-journey-card .home-card-title{
  font-size:18px !important;
  font-weight:900 !important;
}

.phase-stepper{
  margin-top:20px !important;
  padding:0 !important;
}


/* 4. Stack the homepage components vertically */
/* This keeps every component and its JS functionality untouched */
.home-row-3{
  display:flex !important;
  flex-direction:column !important;
  gap:34px !important;
  margin-top:0 !important;
}

.home-row-3 > .home-card{
  width:100% !important;
}


/* 5. Keep each section visually organized without a surrounding box */
.home-card-head{
  margin-bottom:10px !important;
}

.home-card-sub{
  margin-bottom:14px !important;
}


/* 6. Profile Summary rows stay clean */
.profile-summary-row{
  padding:10px 0 !important;
  border-bottom:1px solid #EEF1F6 !important;
}

.profile-summary-edit-toggle{
  width:auto !important;
  margin-top:12px !important;
}


/* 7. AI recommendation inner result can stay as a small component */
.reco-result{
  background:#F8FAFD !important;
  border:1px solid #E5EAF2 !important;
  box-shadow:none !important;
}


/* 8. Career Interests + Skills section also stays flat */
#buildAiProfile{
  display:flex !important;
  flex-direction:column !important;
  gap:34px !important;
  margin-top:34px !important;
}

#buildAiProfile > .home-card{
  width:100% !important;
}


/* 9. Don't turn the actual course/path cards into flat elements */
/* These remain clickable/functionally identical */
.paths-grid,
.path-select-card{
  /* intentionally preserved */
}


/* 10. Remove unnecessary visual card styling from the
      surrounding sections while keeping internal controls */
#careerInterestsCard,
#skillsCard{
  background:transparent !important;
  border:0 !important;
  box-shadow:none !important;
}


/* 11. Better spacing between sections */
.phase-journey-card + .home-row-3{
  margin-top:0 !important;
}

#buildAiProfile{
  margin-bottom:20px !important;
}


/* 12. Desktop spacing */
@media(min-width:821px){
  .qoyn-main .container{
    padding:28px 34px 60px !important;
  }

  .phase-journey-card{
    max-width:100% !important;
  }

  .home-row-3{
    gap:38px !important;
  }

  #buildAiProfile{
    gap:38px !important;
  }
}


/* 13. Mobile */
@media(max-width:820px){
  .qoyn-main{
    background:#fff !important;
  }

  .qoyn-main .container{
    background:#fff !important;
  }

  .home-row-3,
  #buildAiProfile{
    gap:28px !important;
  }

  .phase-journey-card{
    margin-bottom:26px !important;
  }
}

/* =========================================================
   FINAL TOPBAR + PHASE STEPPER DESIGN
   CSS ONLY — DO NOT CHANGE HTML / JS / PHP
   ========================================================= */


/* =========================================================
   1. TOP BAR SEPARATOR
   ========================================================= */

/* Keep the welcome + notification/avatar in one clean top area */
.qoyn-topbar{
  position:relative !important;
  margin:0 0 26px !important;
  padding:0 0 18px !important;

  /* thin separator underneath the top bar */
  border-bottom:1px solid #E6EAF0 !important;
}


/* Welcome text */
.qoyn-topbar .qoyn-welcome{
  margin:0 !important;
  font-size:15px !important;
  line-height:1.35 !important;
  font-weight:800 !important;
}

.qoyn-topbar-sub{
  margin:3px 0 0 !important;
  font-size:12px !important;
  line-height:1.45 !important;
  color:#64748B !important;
}


/* Notification + profile remain on the top-right */
.qoyn-topbar-right{
  display:flex !important;
  align-items:center !important;
  gap:14px !important;
}


/* Notification */
.qoyn-topbar-bell{
  width:38px !important;
  height:38px !important;
  min-width:38px !important;
  min-height:38px !important;

  display:flex !important;
  align-items:center !important;
  justify-content:center !important;

  border-radius:50% !important;
  background:#fff !important;
  border:1px solid #E3E8F0 !important;
  color:#081B33 !important;

  box-shadow:none !important;
}


/* Profile */
.qoyn-topbar-avatar{
  width:38px !important;
  height:38px !important;
  min-width:38px !important;
  min-height:38px !important;

  border-radius:50% !important;
}


/* =========================================================
   2. CONTINUE YOUR JOURNEY
   ========================================================= */

.phase-journey-card{
  margin-top:0 !important;
  margin-bottom:30px !important;

  background:transparent !important;
  border:0 !important;
  box-shadow:none !important;
  border-radius:0 !important;
  padding:0 !important;
}


/* Heading */
.phase-journey-card .home-card-head{
  margin-bottom:8px !important;
}

.phase-journey-card .home-card-title{
  font-size:18px !important;
  font-weight:900 !important;
}


/* =========================================================
   3. PHASE STEPPER — CLEAN / SMALL / QUIET
   ========================================================= */

.phase-stepper{
  display:flex !important;
  align-items:flex-start !important;
  justify-content:space-between !important;

  width:100% !important;

  margin-top:18px !important;
  padding:0 24px !important;

  /* important: lines should connect naturally */
  gap:0 !important;
}


/* Each phase */
.phase-step{
  position:relative !important;

  display:flex !important;
  flex-direction:column !important;
  align-items:center !important;

  gap:6px !important;

  flex:0 0 auto !important;
  width:90px !important;

  text-align:center !important;
}


/* =========================================================
   4. SMALLER PHASE CIRCLES
   ========================================================= */

.phase-step-circle{
  width:30px !important;
  height:30px !important;
  min-width:30px !important;
  min-height:30px !important;

  display:flex !important;
  align-items:center !important;
  justify-content:center !important;

  border-radius:50% !important;

  border:2px solid #D7DEE8 !important;
  background:#F7F9FC !important;

  color:#94A3B8 !important;

  font-size:12px !important;
  font-weight:800 !important;

  box-shadow:none !important;
}


/* Completed/current phases */
.phase-step-circle.done,
.phase-step-circle.current{
  background:#081B33 !important;
  border-color:#081B33 !important;
  color:#fff !important;
}


/* =========================================================
   5. HORIZONTAL CONNECTING LINES
   ========================================================= */

.phase-step-line{
  flex:1 1 auto !important;

  height:1px !important;

  /* vertically align with center of 30px circle */
  margin-top:15px !important;

  background:#D8DFE9 !important;

  border-radius:0 !important;
}


/* Completed connection */
.phase-step-line.done{
  background:#081B33 !important;
}


/* =========================================================
   6. PHASE LABELS
   ========================================================= */

.phase-step-name{
  margin-top:1px !important;

  font-size:11px !important;
  line-height:1.3 !important;

  font-weight:800 !important;
  color:#081B33 !important;
}


.phase-step-target{
  margin-top:0 !important;

  font-size:10px !important;
  line-height:1.3 !important;

  color:#718096 !important;
  font-weight:500 !important;
}


/* =========================================================
   7. REMOVE ANY EXTRA VISUAL BULK
   ========================================================= */

.phase-stepper::before,
.phase-stepper::after{
  display:none !important;
}


/* =========================================================
   8. RESPONSIVE
   ========================================================= */

@media(max-width:820px){

  .qoyn-topbar{
    padding-bottom:16px !important;
    margin-bottom:22px !important;
  }

  .phase-stepper{
    padding:0 8px !important;
  }

  .phase-step{
    width:78px !important;
  }

  .phase-step-circle{
    width:28px !important;
    height:28px !important;
    min-width:28px !important;
    min-height:28px !important;
    font-size:11px !important;
  }

  .phase-step-line{
    margin-top:14px !important;
  }

  .phase-step-name{
    font-size:10px !important;
  }

  .phase-step-target{
    font-size:9px !important;
  }
}


@media(max-width:560px){

  .qoyn-topbar{
    align-items:flex-start !important;
  }

  .qoyn-topbar-right{
    gap:8px !important;
  }

  .qoyn-topbar-bell,
  .qoyn-topbar-avatar{
    width:34px !important;
    height:34px !important;
    min-width:34px !important;
    min-height:34px !important;
  }

  .phase-stepper{
    padding:0 !important;
  }

  .phase-step{
    width:65px !important;
  }

  .phase-step-circle{
    width:26px !important;
    height:26px !important;
    min-width:26px !important;
    min-height:26px !important;
  }

  .phase-step-line{
    margin-top:13px !important;
  }
}
/* =========================================================
   PREMIUM BACKGROUND — QOYN
   CSS ONLY
   ========================================================= */

:root{
  --premium-navy:#0A2E5D;
  --premium-yellow:#FFC24A;
}


/* Main page */
.qoyn-main{
  position:relative !important;
  background:#fff !important;
  overflow:hidden !important;
}


/* Soft premium ambient background */
.qoyn-main::before{
  content:"";
  position:fixed;
  top:-180px;
  right:-180px;

  width:520px;
  height:520px;

  border-radius:50%;

  background:
    radial-gradient(
      circle,
      rgba(10,46,93,.075) 0%,
      rgba(10,46,93,.035) 35%,
      rgba(10,46,93,0) 72%
    );

  pointer-events:none;
  z-index:0;
}


/* Second soft glow */
.qoyn-main::after{
  content:"";
  position:fixed;
  left:180px;
  bottom:-260px;

  width:520px;
  height:520px;

  border-radius:50%;

  background:
    radial-gradient(
      circle,
      rgba(255,194,74,.075) 0%,
      rgba(255,194,74,.025) 38%,
      rgba(255,194,74,0) 72%
    );

  pointer-events:none;
  z-index:0;
}


/* Keep all actual content above the background */
.qoyn-main .container{
  position:relative !important;
  z-index:1 !important;
}


/* =========================================================
   SUBTLE TOP AMBIENT LINE
   ========================================================= */

.qoyn-topbar{
  position:relative !important;
}


/* Tiny premium glow under the topbar */
.qoyn-topbar::after{
  content:"";
  position:absolute;
  left:0;
  bottom:-1px;

  width:110px;
  height:2px;

  background:linear-gradient(
    90deg,
    var(--premium-yellow),
    rgba(255,194,74,0)
  );

  border-radius:99px;
}


/* =========================================================
   CONTINUE YOUR JOURNEY — SLIGHT DEPTH
   ========================================================= */

.phase-journey-card{
  position:relative !important;
}


/* very subtle ambient glow behind the stepper */
.phase-journey-card::after{
  content:"";
  position:absolute;

  left:50%;
  top:70px;

  width:70%;
  height:90px;

  transform:translateX(-50%);

  background:radial-gradient(
    ellipse,
    rgba(10,46,93,.035),
    transparent 70%
  );

  pointer-events:none;
  z-index:-1;
}


/* =========================================================
   PHASE STEPPER — MORE PREMIUM
   ========================================================= */

.phase-step-circle{
  position:relative !important;

  box-shadow:
    0 3px 10px rgba(10,46,93,.08) !important;

  transition:
    transform .2s ease,
    box-shadow .2s ease !important;
}


.phase-step-circle:hover{
  transform:scale(1.06) !important;

  box-shadow:
    0 6px 16px rgba(10,46,93,.13) !important;
}


/* completed circle subtle glow */
.phase-step-circle.done,
.phase-step-circle.current{
  box-shadow:
    0 5px 16px rgba(10,46,93,.16) !important;
}


/* =========================================================
   SECTION HEADINGS — PREMIUM UNDERLINE
   ========================================================= */

.home-card-title{
  position:relative !important;
}


/* keep headings clean but give them a tiny accent */
.home-card-title::after{
  content:"";
  display:block;

  width:24px;
  height:2px;

  margin-top:7px;

  border-radius:99px;

  background:var(--premium-yellow);
}


/* =========================================================
   PROFILE / CONTENT DETAILS
   ========================================================= */

.profile-summary-row{
  transition:
    background .18s ease,
    padding-left .18s ease,
    padding-right .18s ease !important;

  border-radius:8px !important;
}


.profile-summary-row:hover{
  background:rgba(10,46,93,.018) !important;
}


/* =========================================================
   BUTTONS — MORE EXPENSIVE LOOK
   ========================================================= */

.btn{
  transition:
    transform .2s ease,
    box-shadow .2s ease,
    filter .2s ease !important;
}


.btn:hover{
  filter:brightness(1.03) !important;
}


/* =========================================================
   SCROLLBAR — SMALL DETAIL, BIG DIFFERENCE
   ========================================================= */

.qoyn-main::-webkit-scrollbar{
  width:7px;
}

.qoyn-main::-webkit-scrollbar-track{
  background:#fff;
}

.qoyn-main::-webkit-scrollbar-thumb{
  background:#D8DFE8;
  border-radius:99px;
}

.qoyn-main::-webkit-scrollbar-thumb:hover{
  background:#B9C4D2;
}


/* =========================================================
   MOBILE — KEEP IT VERY CLEAN
   ========================================================= */

@media(max-width:820px){

  .qoyn-main::before{
    width:350px;
    height:350px;
    top:-120px;
    right:-150px;
  }

  .qoyn-main::after{
    width:350px;
    height:350px;
    left:-120px;
    bottom:-180px;
  }
}

/* =========================================================
   FINAL PHASE STEPPER CLEANUP
   CSS ONLY — functionality untouched
   ========================================================= */


/* 1. Hide "Continue Your Journey" header completely
      without removing it from the DOM */
.phase-journey-card .home-card-head{
  display:none !important;
}


/* 2. Remove the empty space that belonged to the heading */
.phase-journey-card{
  margin-top:0 !important;
  margin-bottom:28px !important;
  padding:0 !important;
}


/* 3. Move the phase circles/stepper naturally upward */
.phase-stepper{
  margin-top:0 !important;
  padding-top:4px !important;
}


/* 4. Make the circles slightly smaller + premium glow */
.phase-step-circle{
  width:30px !important;
  height:30px !important;
  min-width:30px !important;
  min-height:30px !important;

  border-radius:50% !important;

  background:#081B33 !important;
  border:2px solid #081B33 !important;

  color:#fff !important;

  box-shadow:
    0 0 0 4px rgba(10,46,93,.055),
    0 5px 14px rgba(10,46,93,.16) !important;

  transition:
    transform .2s ease,
    box-shadow .25s ease !important;
}


/* 5. Soft blue/navy halo around completed circles */
.phase-step-circle.done,
.phase-step-circle.current{
  background:
    radial-gradient(
      circle at 35% 30%,
      #214f8d 0%,
      #0A2E5D 45%,
      #061A32 100%
    ) !important;

  border-color:#0A2E5D !important;

  box-shadow:
    0 0 0 4px rgba(10,46,93,.055),
    0 0 18px rgba(10,46,93,.18),
    0 6px 16px rgba(10,46,93,.18) !important;
}


/* 6. Small extra glow behind the check mark */
.phase-step-circle.done::after,
.phase-step-circle.current::after{
  content:"";
  position:absolute;

  width:8px;
  height:8px;

  border-radius:50%;

  background:rgba(255,255,255,.18);

  filter:blur(3px);

  pointer-events:none;
}


/* 7. Gentle hover effect */
.phase-step:hover .phase-step-circle{
  transform:scale(1.08) !important;

  box-shadow:
    0 0 0 5px rgba(10,46,93,.06),
    0 0 22px rgba(10,46,93,.22),
    0 8px 20px rgba(10,46,93,.18) !important;
}


/* 8. Keep the connecting lines thin and elegant */
.phase-step-line{
  height:1px !important;
  margin-top:15px !important;

  background:
    linear-gradient(
      90deg,
      rgba(10,46,93,.28),
      rgba(10,46,93,.16)
    ) !important;
}


.phase-step-line.done{
  background:
    linear-gradient(
      90deg,
      #0A2E5D,
      rgba(10,46,93,.55)
    ) !important;

  box-shadow:
    0 0 5px rgba(10,46,93,.08);
}


/* 9. Slightly tighten the labels */
.phase-step-name{
  margin-top:2px !important;
  font-size:11px !important;
  font-weight:800 !important;
}


.phase-step-target{
  margin-top:0 !important;
  font-size:9.5px !important;
  color:#718096 !important;
}


/* 10. Make the whole journey section compact */
.phase-journey-card .phase-stepper{
  margin-bottom:0 !important;
}


/* =========================================================
   MOBILE
   ========================================================= */

@media(max-width:820px){

  .phase-journey-card{
    margin-bottom:24px !important;
  }

  .phase-step-circle{
    width:28px !important;
    height:28px !important;
    min-width:28px !important;
    min-height:28px !important;
  }

  .phase-step-line{
    margin-top:14px !important;
  }
}
/* =========================================================
   PROFILE SUMMARY — 2 x 2 GRID
   CSS ONLY — functionality untouched
   ========================================================= */

.profile-summary{
  display:grid !important;
  grid-template-columns:1fr 1fr !important;
  column-gap:34px !important;
  row-gap:0 !important;
}


/* Each item becomes a compact horizontal block */
.profile-summary-row{
  display:flex !important;
  align-items:center !important;
  justify-content:space-between !important;

  min-width:0 !important;
  padding:11px 0 !important;

  border-bottom:1px solid #EEF1F6 !important;
}


/* Keep the labels on the left */
.profile-summary-label{
  font-size:12.5px !important;
  color:#64748B !important;
  font-weight:600 !important;
}


/* Values on the right */
.profile-summary-value{
  font-size:12.5px !important;
  font-weight:800 !important;
  color:#1E293B !important;
  text-align:right !important;

  white-space:nowrap !important;
}


/* Remove the bottom line from the last row */
.profile-summary-row:last-child{
  border-bottom:0 !important;
}


/* Student pill stays exactly as it is */
.profile-summary-pill{
  display:inline-flex !important;
  align-items:center !important;
  justify-content:center !important;

  background:#EAF0FF !important;
  color:var(--navy) !important;

  font-size:11px !important;
  font-weight:800 !important;

  padding:4px 12px !important;
  border-radius:999px !important;
}


/* =========================================================
   MOBILE
   ========================================================= */

@media(max-width:820px){

  .profile-summary{
    grid-template-columns:1fr !important;
    column-gap:0 !important;
  }

  .profile-summary-row{
    width:100% !important;
  }
}
/* =========================================================
   PROFILE SUMMARY — 2 ITEMS PER ROW
   CSS ONLY — NO HTML / JS CHANGES
   ========================================================= */

/* The actual container holding the 4 summary rows */
.home-row-3 > section:first-child > div[style*="margin-top:10px"]{
  display:grid !important;
  grid-template-columns:1fr 1fr !important;
  column-gap:36px !important;
  row-gap:0 !important;
  width:100% !important;
}


/* Each summary item */
.home-row-3 > section:first-child > div[style*="margin-top:10px"] > .profile-summary-row{
  display:flex !important;
  align-items:center !important;
  justify-content:space-between !important;

  width:100% !important;
  min-width:0 !important;

  padding:11px 0 !important;

  border-bottom:1px solid #EEF1F6 !important;
}


/* Labels */
.home-row-3 > section:first-child > div[style*="margin-top:10px"] .profile-summary-label{
  font-size:12.5px !important;
  color:#64748B !important;
  font-weight:600 !important;
  white-space:nowrap !important;
}


/* Values */
.home-row-3 > section:first-child > div[style*="margin-top:10px"] .profile-summary-value{
  font-size:12.5px !important;
  font-weight:800 !important;
  color:#1E293B !important;

  text-align:right !important;
  white-space:nowrap !important;
}


/* Student status pill */
.home-row-3 > section:first-child > div[style*="margin-top:10px"] .profile-summary-pill{
  display:inline-flex !important;
  align-items:center !important;
  justify-content:center !important;

  background:#EAF0FF !important;
  color:#0A2E5D !important;

  font-size:11px !important;
  font-weight:800 !important;

  padding:4px 12px !important;
  border-radius:999px !important;
}


/* =========================================================
   2 × 2 LAYOUT — remove bottom border from row 3/4
   ========================================================= */

.home-row-3 > section:first-child
> div[style*="margin-top:10px"]
> .profile-summary-row:nth-child(3),
.home-row-3 > section:first-child
> div[style*="margin-top:10px"]
> .profile-summary-row:nth-child(4){
  border-bottom:0 !important;
}


/* =========================================================
   MOBILE — return to one column
   ========================================================= */

@media(max-width:700px){

  .home-row-3 > section:first-child
  > div[style*="margin-top:10px"]{
    grid-template-columns:1fr !important;
    column-gap:0 !important;
  }

  .home-row-3 > section:first-child
  > div[style*="margin-top:10px"]
  > .profile-summary-row{
    border-bottom:1px solid #EEF1F6 !important;
  }

  .home-row-3 > section:first-child
  > div[style*="margin-top:10px"]
  > .profile-summary-row:last-child{
    border-bottom:0 !important;
  }
}
/* =========================================================
   PROFILE SUMMARY — 4 HORIZONTAL ITEMS
   Label above + value inside box
   CSS ONLY
   ========================================================= */


/* Container of the four profile items */
.home-row-3 > section:first-child
> div[style*="margin-top:10px"]{
  display:grid !important;
  grid-template-columns:repeat(4, minmax(0, 1fr)) !important;
  gap:18px !important;

  width:100% !important;
  margin-top:18px !important;
}


/* Each item becomes vertical:
   label on top / value box underneath */
.home-row-3 > section:first-child
> div[style*="margin-top:10px"]
> .profile-summary-row{
  display:flex !important;
  flex-direction:column !important;
  align-items:stretch !important;
  justify-content:flex-start !important;

  width:100% !important;
  min-width:0 !important;

  padding:0 !important;
  margin:0 !important;

  border:0 !important;
  background:transparent !important;

  gap:7px !important;
}


/* =========================================================
   LABEL — above the box
   ========================================================= */

.home-row-3 > section:first-child
> div[style*="margin-top:10px"]
> .profile-summary-row
> .profile-summary-label{
  display:block !important;

  color:#64748B !important;

  font-size:12px !important;
  font-weight:600 !important;

  line-height:1.3 !important;

  text-align:left !important;

  padding:0 2px !important;

  white-space:nowrap !important;
}


/* =========================================================
   VALUE — inside its own box
   ========================================================= */

.home-row-3 > section:first-child
> div[style*="margin-top:10px"]
> .profile-summary-row
> .profile-summary-value{
  width:100% !important;
  min-height:42px !important;

  display:flex !important;
  align-items:center !important;
  justify-content:flex-start !important;

  padding:0 13px !important;

  background:#fff !important;

  border:1px solid #E1E7EF !important;
  border-radius:10px !important;

  color:#1E293B !important;

  font-size:12px !important;
  font-weight:800 !important;

  text-align:left !important;

  white-space:nowrap !important;
  overflow:hidden !important;
  text-overflow:ellipsis !important;

  box-shadow:0 3px 10px rgba(15,23,42,.025) !important;

  box-sizing:border-box !important;
}


/* =========================================================
   STUDENT PILL — stays inside the box
   ========================================================= */

.home-row-3 > section:first-child
> div[style*="margin-top:10px"]
> .profile-summary-row
> .profile-summary-value
> .profile-summary-pill{
  display:inline-flex !important;
  align-items:center !important;
  justify-content:center !important;

  background:#EAF0FF !important;
  color:#0A2E5D !important;

  border-radius:999px !important;

  padding:5px 12px !important;

  font-size:10.5px !important;
  font-weight:800 !important;
}


/* =========================================================
   GPA empty value
   ========================================================= */

.home-row-3 > section:first-child
> div[style*="margin-top:10px"]
> .profile-summary-row:nth-child(3)
> .profile-summary-value{
  color:#94A3B8 !important;
  font-weight:600 !important;
}


/* =========================================================
   HOVER — very subtle premium effect
   ========================================================= */

.home-row-3 > section:first-child
> div[style*="margin-top:10px"]
> .profile-summary-row:hover
> .profile-summary-value{
  border-color:#C9D4E3 !important;

  box-shadow:
    0 5px 14px rgba(10,46,93,.05) !important;
}


/* =========================================================
   REMOVE OLD ROW BORDERS
   ========================================================= */

.home-row-3 > section:first-child
> div[style*="margin-top:10px"]
> .profile-summary-row{
  border-bottom:0 !important;
}


/* =========================================================
   MOBILE
   ========================================================= */

@media(max-width:900px){

  .home-row-3 > section:first-child
  > div[style*="margin-top:10px"]{
    grid-template-columns:repeat(2, minmax(0,1fr)) !important;
  }
}


@media(max-width:560px){

  .home-row-3 > section:first-child
  > div[style*="margin-top:10px"]{
    grid-template-columns:1fr !important;
  }
}

/* =========================================================
   REORDER ONLY
   Profile Summary → Quick Actions → AI Career Recommendation
   CSS ONLY — NO CONTENT / JS / PHP CHANGES
   ========================================================= */

/* Make the three sections stack vertically */
.home-row-3{
  display:flex !important;
  flex-direction:column !important;
  gap:34px !important;
}


/* Profile Summary — stays first */
.home-row-3 > section:nth-child(1){
  order:1 !important;
}


/* Quick Actions — move to second */
.home-row-3 > section:nth-child(3){
  order:2 !important;
}


/* AI Career Recommendation — move to third */
.home-row-3 > section:nth-child(2){
  order:3 !important;
}


/* Make each section full width */
.home-row-3 > section{
  width:100% !important;
  min-width:0 !important;
}


/* Keep all the existing content inside Quick Actions untouched */
.quick-actions-grid{
  display:grid !important;
  grid-template-columns:1fr 1fr !important;
}


/* Keep AI Recommendation content untouched */
.reco-result{
  width:100% !important;
}


/* Mobile */
@media(max-width:820px){
  .home-row-3{
    gap:28px !important;
  }

  .quick-actions-grid{
    grid-template-columns:1fr 1fr !important;
  }
}

/* =========================================================
   QUICK ACTIONS — INDIVIDUAL OUTLINED BOXES
   CSS ONLY
   ========================================================= */

.quick-actions-grid{
  display:grid !important;
  grid-template-columns:1fr 1fr !important;
  gap:12px 16px !important;
}


/* Each Quick Action */
.quick-action-item{
  display:flex !important;
  align-items:center !important;
  gap:12px !important;

  width:100% !important;
  min-height:58px !important;

  padding:10px 14px !important;

  background:#fff !important;

  border:1px solid #E1E7EF !important;
  border-radius:10px !important;

  box-shadow:none !important;

  transition:
    border-color .18s ease,
    box-shadow .18s ease,
    transform .18s ease,
    background .18s ease !important;
}


/* Icon area */
.quick-action-icon{
  width:34px !important;
  height:34px !important;
  min-width:34px !important;

  display:flex !important;
  align-items:center !important;
  justify-content:center !important;

  border-radius:9px !important;

  background:#EEF3FF !important;
  color:#0A2E5D !important;
}


/* Text */
.quick-action-title{
  font-size:12px !important;
  font-weight:800 !important;
  color:#1E293B !important;
}

.quick-action-sub{
  font-size:10px !important;
  color:#64748B !important;
  margin-top:2px !important;
}


/* Subtle hover */
.quick-action-item:hover{
  border-color:#C9D4E3 !important;

  background:#FCFDFF !important;

  box-shadow:
    0 4px 12px rgba(10,46,93,.045) !important;

  transform:translateY(-1px) !important;
}


/* =========================================================
   MOBILE
   ========================================================= */

@media(max-width:560px){

  .quick-actions-grid{
    grid-template-columns:1fr !important;
  }

  .quick-action-item{
    min-height:56px !important;
  }
}


/* =========================================================
   ONLY REORDER:
   Profile Summary
        ↓
   Quick Actions
        ↓
   Skills & Strengths
        ↓
   AI Career Recommendation

   Everything else stays exactly where it is.
   CSS ONLY.
   ========================================================= */


/* ---------------------------------------------------------
   1. Allow the sections inside both wrappers to participate
      in the same visual flow.
   --------------------------------------------------------- */

.home-row-3,
#buildAiProfile{
  display:contents !important;
}


/* ---------------------------------------------------------
   2. The main container becomes a vertical flow ONLY for
      the visible page sections.

      This is required so Skills can visually sit between
      Quick Actions and AI Recommendation.
   --------------------------------------------------------- */

.qoyn-main .container{
  display:flex !important;
  flex-direction:column !important;
}


/* ---------------------------------------------------------
   3. Keep Topbar first
   --------------------------------------------------------- */

.qoyn-topbar{
  order:1 !important;
}


/* ---------------------------------------------------------
   4. Keep Phase Stepper second
   --------------------------------------------------------- */

.phase-journey-card{
  order:2 !important;
}


/* ---------------------------------------------------------
   5. Profile Summary
   --------------------------------------------------------- */

.home-row-3 > section:nth-child(1){
  order:3 !important;
}


/* ---------------------------------------------------------
   6. Quick Actions
   --------------------------------------------------------- */

.home-row-3 > section:nth-child(3){
  order:4 !important;
}


/* ---------------------------------------------------------
   7. Skills & Strengths
   --------------------------------------------------------- */

#skillsCard{
  order:5 !important;
}


/* ---------------------------------------------------------
   8. AI Career Recommendation
   --------------------------------------------------------- */

.home-row-3 > section:nth-child(2){
  order:6 !important;
}


/* ---------------------------------------------------------
   9. Career Interests stays after the above sections
   --------------------------------------------------------- */

#careerInterestsCard{
  order:7 !important;
}


/* ---------------------------------------------------------
   10. IMPORTANT:
       Coins & Phases + Latest Video Reward must NOT jump
       to the top.

       Keep the entire stats section after the main content.
   --------------------------------------------------------- */

.stats-two-col{
  order:100 !important;
}


/* ---------------------------------------------------------
   11. Keep the discovery / modal overlays out of the layout.
       They remain fixed/hidden exactly as before.
   --------------------------------------------------------- */

.modal-overlay,
.discovery-modal-overlay{
  position:fixed !important;
}


/* ---------------------------------------------------------
   12. Preserve widths — don't alter the content itself
   --------------------------------------------------------- */

.home-row-3 > section,
#skillsCard,
#careerInterestsCard{
  width:100% !important;
  max-width:none !important;
  min-width:0 !important;
}


/* ---------------------------------------------------------
   13. Preserve the existing internal Skills design
   --------------------------------------------------------- */

#skillsCard .home-card-head,
#skillsCard .home-card-sub,
#skillsSummaryList,
#strengthsSummaryWrap{
  /* intentionally untouched */
}


/* ---------------------------------------------------------
   14. Preserve Quick Actions internal layout
   --------------------------------------------------------- */

.quick-actions-grid{
  /* existing grid stays untouched */
}


/* ---------------------------------------------------------
   15. Preserve AI Recommendation internal layout
   --------------------------------------------------------- */

.reco-result,
#aipAnalyzeBtn,
#aipReanalyzeBtn{
  /* existing styling stays untouched */
}


/* ---------------------------------------------------------
   MOBILE
   --------------------------------------------------------- */

@media(max-width:820px){

  .qoyn-main .container{
    display:flex !important;
    flex-direction:column !important;
  }

  .home-row-3,
  #buildAiProfile{
    display:contents !important;
  }

  .qoyn-topbar{
    order:1 !important;
  }

  .phase-journey-card{
    order:2 !important;
  }

  .home-row-3 > section:nth-child(1){
    order:3 !important;
  }

  .home-row-3 > section:nth-child(3){
    order:4 !important;
  }

  #skillsCard{
    order:5 !important;
  }

  .home-row-3 > section:nth-child(2){
    order:6 !important;
  }

  #careerInterestsCard{
    order:7 !important;
  }

  .stats-two-col{
    order:100 !important;
  }
}

/* =========================================================
   RESTORE CLEAN VERTICAL SPACING
   Keep the new order — only fix spacing
   ========================================================= */

.home-row-3 > section:nth-child(1){
  margin-bottom:34px !important;
}

.home-row-3 > section:nth-child(3){
  margin-bottom:34px !important;
}

#skillsCard{
  margin-bottom:34px !important;
}

.home-row-3 > section:nth-child(2){
  margin-bottom:34px !important;
}

#careerInterestsCard{
  margin-bottom:34px !important;
}


/* Extra breathing room before each section heading */
.home-row-3 > section:nth-child(3) .home-card-head,
#skillsCard .home-card-head,
.home-row-3 > section:nth-child(2) .home-card-head,
#careerInterestsCard .home-card-head{
  margin-top:0 !important;
}


/* Keep Profile Summary comfortable from the section above */
.home-row-3 > section:nth-child(1){
  padding-top:2px !important;
}


/* Quick Actions content should have enough space
   from its heading */
.home-row-3 > section:nth-child(3) .quick-actions-grid{
  margin-top:14px !important;
}


/* Skills content should have breathing room */
#skillsCard .home-card-sub{
  margin-top:4px !important;
  margin-bottom:16px !important;
}


/* AI Recommendation content spacing */
.home-row-3 > section:nth-child(2) .home-card-sub{
  margin-top:4px !important;
  margin-bottom:14px !important;
}


/* Career Interests spacing */
#careerInterestsCard .home-card-sub{
  margin-top:4px !important;
  margin-bottom:14px !important;
}


/* Mobile */
@media(max-width:820px){

  .home-row-3 > section:nth-child(1),
  .home-row-3 > section:nth-child(3),
  #skillsCard,
  .home-row-3 > section:nth-child(2){
    margin-bottom:28px !important;
  }
}
/* =========================================================
   SKILLS & STRENGTHS
   2 SKILLS PER ROW
   CSS ONLY — CONTENT & FUNCTIONALITY UNTOUCHED
   ========================================================= */

#skillsSummaryList{
  display:grid !important;
  grid-template-columns:repeat(2, minmax(0, 1fr)) !important;
  column-gap:28px !important;
  row-gap:0 !important;
  width:100% !important;
}


/* Each skill keeps its original content */
#skillsSummaryList .skills-summary-row{
  width:100% !important;
  min-width:0 !important;

  display:flex !important;
  align-items:center !important;
  justify-content:space-between !important;

  padding:10px 0 !important;

  border-bottom:1px solid #EEF1F6 !important;
  box-sizing:border-box !important;
}


/* Skill name */
#skillsSummaryList .skills-summary-name{
  min-width:0 !important;

  font-size:12px !important;
  font-weight:600 !important;
  color:#1E293B !important;

  white-space:nowrap !important;
  overflow:hidden !important;
  text-overflow:ellipsis !important;
}


/* Skill level */
#skillsSummaryList .skills-summary-level{
  flex:0 0 auto !important;

  display:inline-flex !important;
  align-items:center !important;
  justify-content:center !important;

  background:#EAF0FF !important;
  color:var(--navy) !important;

  font-size:10.5px !important;
  font-weight:800 !important;

  padding:3px 10px !important;
  border-radius:999px !important;
}


/* =========================================================
   MOBILE
   ========================================================= */

@media(max-width:650px){

  #skillsSummaryList{
    grid-template-columns:1fr !important;
  }

}
/* =========================================================
   ONLY REORDER
   Career Interests → AI Career Recommendation
   CSS ONLY — EVERYTHING INSIDE STAYS UNTOUCHED
   ========================================================= */

/* Career Interests comes first */
#careerInterestsCard{
  order:6 !important;
}


/* AI Career Recommendation comes after it */
.home-row-3 > section:nth-child(2){
  order:7 !important;
}


/* Keep everything else exactly where it is */
.home-row-3 > section:nth-child(1){
  order:3 !important;
}

.home-row-3 > section:nth-child(3){
  order:4 !important;
}

#skillsCard{
  order:5 !important;
}


/* Keep Coins & Phases / Latest Video Reward in their place */
.stats-two-col{
  order:100 !important;
}
/* =========================================================
   CAREER INTERESTS — 4 CARDS IN ONE HORIZONTAL ROW
   CSS ONLY — CONTENT & FUNCTIONALITY UNTOUCHED
   ========================================================= */

.interest-grid{
  display:grid !important;
  grid-template-columns:repeat(4, minmax(0, 1fr)) !important;
  gap:14px !important;
  width:100% !important;
}


/* Keep every interest card exactly the same internally */
.interest-tile{
  width:100% !important;
  min-width:0 !important;
  box-sizing:border-box !important;
}


/* Prevent text from forcing the cards wider */
.interest-tile-title,
.interest-tile-desc{
  min-width:0 !important;
  overflow:hidden !important;
}


/* Desktop / normal screen */
@media(min-width:1101px){
  .interest-grid{
    grid-template-columns:repeat(4, minmax(0, 1fr)) !important;
  }
}


/* Smaller screens: 2 x 2 */
@media(max-width:1100px){
  .interest-grid{
    grid-template-columns:repeat(2, minmax(0, 1fr)) !important;
  }
}


/* Mobile: one under another */
@media(max-width:560px){
  .interest-grid{
    grid-template-columns:1fr !important;
  }
}

/* =========================================================
   REMOVE UNWANTED UI ELEMENTS
   CSS ONLY — NO HTML / PHP / JS CHANGES
   ========================================================= */


/* ---------------------------------------------------------
   1. Remove "View Certificates" from sidebar
   --------------------------------------------------------- */

#showCertsBtn{
  display:none !important;
}


/* ---------------------------------------------------------
   2. Remove "View Profile" button from sidebar
      Keep the profile card itself untouched.
   --------------------------------------------------------- */

.sidebar-profile-btn{
  display:none !important;
}


/* ---------------------------------------------------------
   3. Remove the entire Coins & Phases /
      Latest Video Reward section
   --------------------------------------------------------- */

.stats-two-col{
  display:none !important;
}


/* ---------------------------------------------------------
   4. Prevent hidden section from leaving any spacing
   --------------------------------------------------------- */

.stats-two-col,
.stats-two-col > section,
.coins-card,
.reward-card{
  margin:0 !important;
  padding:0 !important;
  height:0 !important;
  min-height:0 !important;
}


/* ---------------------------------------------------------
   5. Keep sidebar profile card clean after removing
      View Profile button
   --------------------------------------------------------- */

.sidebar-profile-card{
  gap:6px !important;
}

.sidebar-profile-role{
  margin-bottom:0 !important;
}


/* ---------------------------------------------------------
   6. Make sure nothing hidden affects layout
   --------------------------------------------------------- */

#showCertsBtn,
.sidebar-profile-btn,
.stats-two-col{
  visibility:hidden !important;
  pointer-events:none !important;
}


/* display:none is still the actual removal from layout */
#showCertsBtn,
.sidebar-profile-btn,
.stats-two-col{
  display:none !important;
}

/* =========================================================
   REMOVE SIDEBAR PROFILE CARD COMPLETELY
   Keep the sidebar navigation exactly where it is
   CSS ONLY
   ========================================================= */

.sidebar-profile-card{
  display:none !important;
}


/* Make sure nothing related to the profile card
   leaves spacing or affects the sidebar layout */
.sidebar-profile-card,
.sidebar-profile-card *{
  visibility:hidden !important;
  pointer-events:none !important;
}

/* =========================================================
   AI CAREER RECOMMENDATION
   Calm / Clean / Premium Design
   CSS ONLY — NO FUNCTIONALITY CHANGES
   ========================================================= */


/* Main AI recommendation section */
.home-row-3 > section:nth-child(2){
  background:transparent !important;
  border:0 !important;
  box-shadow:none !important;
  padding:0 !important;
}


/* Keep heading clean */
.home-row-3 > section:nth-child(2) .home-card-head{
  margin-bottom:12px !important;
}


/* =========================================================
   RECOMMENDED CAREER
   Remove the heavy outer card look
   ========================================================= */

.reco-result{
  display:flex !important;
  align-items:center !important;

  width:100% !important;
  min-height:64px !important;

  padding:10px 14px !important;

  background:#F8FAFD !important;

  border:1px solid #E3E8F0 !important;
  border-radius:11px !important;

  box-shadow:none !important;

  transition:
    border-color .2s ease,
    background .2s ease !important;
}


/* Subtle hover */
.reco-result:hover{
  background:#F6F9FD !important;
  border-color:#D5DEE9 !important;
}


/* Recommendation icon */
.reco-result .reco-icon{
  width:36px !important;
  height:36px !important;
  min-width:36px !important;

  display:flex !important;
  align-items:center !important;
  justify-content:center !important;

  border-radius:9px !important;

  background:#0A2E5D !important;
  color:#fff !important;

  box-shadow:none !important;
}


/* Career title */
.reco-result .reco-title{
  font-size:13px !important;
  font-weight:800 !important;
  color:#0A2E5D !important;
}


/* Small recommendation description */
.reco-result .reco-sub{
  font-size:10.5px !important;
  color:#64748B !important;
  margin-top:2px !important;
}


/* High badge */
.reco-result .reco-badge{
  margin-left:auto !important;

  padding:5px 10px !important;

  border-radius:999px !important;

  font-size:10px !important;
  font-weight:800 !important;

  box-shadow:none !important;
}


/* =========================================================
   ACTION BUTTONS
   Make them smaller and calmer
   ========================================================= */

#aipAnalyzeBtn,
#aipReanalyzeBtn{
  width:auto !important;
  min-height:38px !important;

  border-radius:9px !important;

  font-size:11px !important;
  font-weight:800 !important;

  box-shadow:none !important;

  transition:
    background .2s ease,
    border-color .2s ease,
    transform .2s ease !important;
}


/* View AI Results */
#aipAnalyzeBtn{
  display:inline-flex !important;
  align-items:center !important;
  justify-content:center !important;

  margin-top:14px !important;

  padding:0 22px !important;

  background:#0A2E5D !important;
  color:#fff !important;

  border:1px solid #0A2E5D !important;
}


/* Hover */
#aipAnalyzeBtn:hover{
  background:#123D72 !important;
  border-color:#123D72 !important;
  transform:translateY(-1px) !important;
}


/* Re-analyze */
#aipReanalyzeBtn{
  display:inline-flex !important;
  align-items:center !important;
  justify-content:center !important;

  margin-top:14px !important;
  margin-left:8px !important;

  padding:0 18px !important;

  background:#fff !important;
  color:#0A2E5D !important;

  border:1px solid #D9E1EB !important;
}


/* Hover */
#aipReanalyzeBtn:hover{
  background:#F7F9FC !important;
  border-color:#BFCBDA !important;
  transform:translateY(-1px) !important;
}


/* =========================================================
   LAST ANALYZED
   ========================================================= */

#aipLastAnalyzed{
  margin-top:12px !important;

  font-size:10px !important;
  color:#7A8798 !important;
}


/* =========================================================
   MOBILE
   ========================================================= */

@media(max-width:600px){

  .reco-result{
    min-height:60px !important;
    padding:9px 11px !important;
  }

  #aipAnalyzeBtn,
  #aipReanalyzeBtn{
    width:100% !important;
    margin-left:0 !important;
    margin-top:9px !important;
  }
}
/* =========================================================
   QOYN HOME DASHBOARD
   CREATIVE / CLEAN / PREMIUM REDESIGN
   CSS ONLY — NO HTML / PHP / JS CHANGES
   ========================================================= */


/* =========================================================
   1. GLOBAL PAGE
   ========================================================= */

body{
  background:#fff !important;
}

.qoyn-layout{
  background:#fff !important;
}

.qoyn-main{
  background:#fff !important;
}

.qoyn-main .container{
  background:#fff !important;
  padding-top:24px !important;
  padding-bottom:70px !important;
}


/* =========================================================
   2. TOP WELCOME AREA
   ========================================================= */

.qoyn-topbar{
  position:relative !important;

  margin:0 0 30px !important;
  padding:0 0 18px !important;

  border-bottom:1px solid #E7EBF1 !important;
}


/* Small yellow accent */
.qoyn-topbar::after{
  content:"";

  position:absolute;

  left:0;
  bottom:-1px;

  width:68px;
  height:3px;

  background:#FFB52E;

  border-radius:999px;
}


/* Welcome */
.qoyn-topbar .qoyn-welcome{
  font-family:"Montserrat",sans-serif !important;

  font-size:16px !important;
  font-weight:800 !important;

  color:#0A2E5D !important;

  letter-spacing:-.2px !important;
}

.qoyn-topbar-sub{
  font-size:12px !important;

  color:#718096 !important;

  margin-top:4px !important;
}


/* Bell */
.qoyn-topbar-bell{
  width:40px !important;
  height:40px !important;

  border:1px solid #E1E7EF !important;

  background:#fff !important;

  border-radius:50% !important;

  transition:
    background .2s ease,
    border-color .2s ease,
    transform .2s ease !important;
}

.qoyn-topbar-bell:hover{
  background:#F8FAFD !important;

  border-color:#CBD5E1 !important;

  transform:translateY(-2px) !important;
}


/* Avatar */
.qoyn-topbar-avatar{
  width:40px !important;
  height:40px !important;

  border:2px solid #F1F4F8 !important;

  box-shadow:
    0 4px 12px rgba(10,46,93,.08) !important;
}


/* =========================================================
   4. MAIN SECTIONS
   ========================================================= */


/* Remove heavy card appearance */
.home-row-3 > .home-card,
#buildAiProfile > .home-card{
  background:#fff !important;

  border:0 !important;

  border-radius:0 !important;

  box-shadow:none !important;
}


/* Section spacing */
.home-row-3{
  gap:42px !important;

  margin-top:0 !important;
}


/* Section headings */
.home-card-head{
  display:flex !important;

  align-items:center !important;

  gap:10px !important;

  margin-bottom:14px !important;
}

.home-card-head svg{
  width:20px !important;
  height:20px !important;

  color:#0A2E5D !important;
}

.home-card-title{
  font-size:18px !important;

  font-weight:900 !important;

  color:#0A2E5D !important;

  letter-spacing:-.25px !important;
}


/* Small yellow underline below headings */
.home-card-head{
  position:relative !important;

  padding-bottom:10px !important;
}

.home-card-head::after{
  content:"";

  position:absolute;

  left:0;
  bottom:0;

  width:30px;
  height:3px;

  background:#FFB52E;

  border-radius:999px;
}


/* =========================================================
   5. PROFILE SUMMARY
   ========================================================= */

.home-row-3 > section:nth-child(1){
  position:relative !important;

  padding-left:18px !important;
}


/* Vertical accent */
.home-row-3 > section:nth-child(1)::before{
  content:"";

  position:absolute;

  left:0;
  top:0;
  bottom:0;

  width:3px;

  background:#FFB52E;

  border-radius:999px;
}


/* Summary rows */
.home-row-3 > section:first-child
> div[style*="margin-top:10px"]{
  display:grid !important;

  grid-template-columns:repeat(2,minmax(0,1fr)) !important;

  gap:10px 14px !important;

  margin-top:18px !important;
}


/* Individual item */
.profile-summary-row{
  display:flex !important;

  flex-direction:column !important;

  align-items:flex-start !important;
  justify-content:center !important;

  gap:5px !important;

  min-height:65px !important;

  padding:12px 14px !important;

  background:#FAFBFD !important;

  border:1px solid #E9EDF3 !important;

  border-radius:12px !important;

  transition:
    background .2s ease,
    border-color .2s ease,
    transform .2s ease !important;
}

.profile-summary-row:hover{
  background:#fff !important;

  border-color:#D8E0EA !important;

  transform:translateY(-2px) !important;
}


/* Label */
.profile-summary-label{
  font-size:10px !important;

  color:#8793A5 !important;

  font-weight:700 !important;

  text-transform:uppercase !important;

  letter-spacing:.5px !important;
}


/* Value */
.profile-summary-value{
  width:100% !important;

  text-align:left !important;

  font-size:12.5px !important;

  font-weight:800 !important;

  color:#1E293B !important;
}


/* Status */
.profile-summary-pill{
  background:#EEF4FF !important;

  color:#0A2E5D !important;

  padding:4px 10px !important;

  font-size:10px !important;
}


/* Edit academic details */
.profile-summary-edit-toggle{
  margin-top:14px !important;

  padding:7px 12px !important;

  border:1px dashed #D5DDE8 !important;

  background:#fff !important;

  color:#0A2E5D !important;

  border-radius:9px !important;

  font-size:10.5px !important;

  transition:
    background .2s ease,
    border-color .2s ease !important;
}

.profile-summary-edit-toggle:hover{
  background:#F8FAFD !important;

  border-color:#BFCBDD !important;
}


/* =========================================================
   6. QUICK ACTIONS
   ========================================================= */

.home-row-3 > section:nth-child(3){
  position:relative !important;

  padding-left:18px !important;
}

.home-row-3 > section:nth-child(3)::before{
  content:"";

  position:absolute;

  left:0;
  top:0;
  bottom:0;

  width:3px;

  background:#0A2E5D;

  border-radius:999px;
}


/* Action grid */
.quick-actions-grid{
  display:grid !important;

  grid-template-columns:repeat(2,minmax(0,1fr)) !important;

  gap:12px 18px !important;

  margin-top:18px !important;
}


/* Individual action */
.quick-action-item{
  position:relative !important;

  display:flex !important;

  align-items:center !important;

  gap:12px !important;

  min-height:62px !important;

  padding:11px 13px !important;

  background:#fff !important;

  border:1px solid #E7ECF2 !important;

  border-radius:13px !important;

  box-shadow:none !important;

  transition:
    border-color .2s ease,
    background .2s ease,
    transform .2s ease,
    box-shadow .2s ease !important;
}

.quick-action-item:hover{
  background:#FBFCFE !important;

  border-color:#CDD8E6 !important;

  box-shadow:
    0 7px 18px rgba(10,46,93,.055) !important;

  transform:translateY(-2px) !important;
}


/* Icon */
.quick-action-icon{
  width:37px !important;
  height:37px !important;

  min-width:37px !important;

  border-radius:10px !important;

  background:#F0F4FB !important;

  color:#0A2E5D !important;

  transition:
    background .2s ease,
    transform .2s ease !important;
}

.quick-action-item:hover .quick-action-icon{
  background:#FFF4D9 !important;

  color:#C47A00 !important;

  transform:scale(1.04) !important;
}

.quick-action-icon svg{
  width:17px !important;
  height:17px !important;
}


/* Text */
.quick-action-title{
  font-size:11.5px !important;

  font-weight:800 !important;

  color:#1E293B !important;
}

.quick-action-sub{
  font-size:9.5px !important;

  color:#718096 !important;

  line-height:1.4 !important;
}


/* =========================================================
   7. AI CAREER RECOMMENDATION
   ========================================================= */

.home-row-3 > section:nth-child(2){
  position:relative !important;

  padding-left:18px !important;
}

.home-row-3 > section:nth-child(2)::before{
  content:"";

  position:absolute;

  left:0;
  top:0;
  bottom:0;

  width:3px;

  background:#6C7FE5;

  border-radius:999px;
}


/* Recommendation result */
.reco-result{
  position:relative !important;

  display:flex !important;

  align-items:center !important;

  width:100% !important;

  min-height:78px !important;

  padding:13px 15px !important;

  background:#F8FAFD !important;

  border:1px solid #E5EAF1 !important;

  border-radius:14px !important;

  box-shadow:none !important;

  transition:
    background .2s ease,
    border-color .2s ease,
    transform .2s ease !important;
}

.reco-result:hover{
  background:#fff !important;

  border-color:#D4DDE9 !important;

  transform:translateY(-2px) !important;

  box-shadow:
    0 8px 20px rgba(10,46,93,.055) !important;
}


/* Recommendation icon */
.reco-result-icon{
  width:40px !important;
  height:40px !important;

  min-width:40px !important;

  border-radius:11px !important;

  background:#0A2E5D !important;

  box-shadow:
    0 5px 12px rgba(10,46,93,.12) !important;
}


/* Career name */
.reco-result-name{
  font-size:14px !important;

  font-weight:900 !important;

  color:#0A2E5D !important;
}


/* Description */
.reco-result-note{
  font-size:10.5px !important;

  color:#758297 !important;
}


/* Badge */
.reco-badge{
  padding:5px 10px !important;

  background:#E8F8EF !important;

  color:#1F9D64 !important;

  font-size:9.5px !important;

  border-radius:999px !important;
}


/* Analyze button */
#aipAnalyzeBtn.aip-analyze-primary-btn.btn{
  min-height:43px !important;

  margin-top:10px !important;

  border-radius:11px !important;

  background:#0A2E5D !important;

  font-size:12px !important;

  font-weight:800 !important;

  box-shadow:
    0 7px 16px rgba(10,46,93,.13) !important;

  transition:
    transform .2s ease,
    box-shadow .2s ease,
    background .2s ease !important;
}

#aipAnalyzeBtn.aip-analyze-primary-btn.btn:hover{
  background:#123E72 !important;

  transform:translateY(-2px) !important;

  box-shadow:
    0 10px 22px rgba(10,46,93,.18) !important;
}


/* Re-analyze */
#aipReanalyzeBtn.aip-reanalyze-btn.btn{
  border-radius:11px !important;

  min-height:40px !important;

  font-size:11px !important;
}


/* =========================================================
   8. CAREER INTERESTS
   ========================================================= */

#careerInterestsCard{
  position:relative !important;

  padding-left:18px !important;
}

#careerInterestsCard::before{
  content:"";

  position:absolute;

  left:0;
  top:0;
  bottom:0;

  width:3px;

  background:#FFB52E;

  border-radius:999px;
}


/* Interest tiles remain clickable */
.interest-grid{
  display:grid !important;

  grid-template-columns:repeat(4,minmax(0,1fr)) !important;

  gap:14px !important;

  margin-top:18px !important;
}

.interest-tile{
  position:relative !important;

  min-height:135px !important;

  padding:15px !important;

  background:#fff !important;

  border:1px solid #E5EAF1 !important;

  border-radius:14px !important;

  transition:
    transform .2s ease,
    border-color .2s ease,
    background .2s ease,
    box-shadow .2s ease !important;
}

.interest-tile:hover{
  transform:translateY(-3px) !important;

  border-color:#CBD6E5 !important;

  box-shadow:
    0 9px 22px rgba(10,46,93,.06) !important;
}

.interest-tile.selected{
  background:#F7F9FF !important;

  border:1.5px solid #0A2E5D !important;

  box-shadow:
    0 7px 18px rgba(10,46,93,.08) !important;
}


/* =========================================================
   9. SKILLS & STRENGTHS
   ========================================================= */

#skillsCard{
  position:relative !important;

  padding-left:18px !important;
}

#skillsCard::before{
  content:"";

  position:absolute;

  left:0;
  top:0;
  bottom:0;

  width:3px;

  background:#1F9D55;

  border-radius:999px;
}


/* Skills list */
#skillsSummaryList{
  display:grid !important;

  grid-template-columns:repeat(2,minmax(0,1fr)) !important;

  column-gap:28px !important;

  row-gap:0 !important;

  margin-top:18px !important;
}

#skillsSummaryList .skills-summary-row{
  min-height:45px !important;

  padding:9px 0 !important;

  border-bottom:1px solid #EEF1F5 !important;

  transition:
    padding-left .2s ease,
    background .2s ease !important;
}

#skillsSummaryList .skills-summary-row:hover{
  padding-left:7px !important;

  background:#FBFCFE !important;
}

#skillsSummaryList .skills-summary-name{
  font-size:12px !important;

  font-weight:700 !important;

  color:#1E293B !important;
}

#skillsSummaryList .skills-summary-level{
  padding:4px 10px !important;

  border-radius:999px !important;

  background:#EEF4FF !important;

  color:#0A2E5D !important;

  font-size:9.5px !important;
}


/* =========================================================
   10. GENERAL SECTION SPACING
   ========================================================= */

#buildAiProfile{
  gap:42px !important;

  margin-top:42px !important;
}


/* Keep descriptions elegant */
.home-card-sub{
  font-size:11.5px !important;

  color:#718096 !important;

  line-height:1.55 !important;

  margin-top:0 !important;

  margin-bottom:15px !important;
}


/* =========================================================
   11. HOVER EFFECTS FOR MAIN SECTIONS
   ========================================================= */

.home-row-3 > .home-card,
#buildAiProfile > .home-card{
  transition:
    transform .2s ease !important;
}


/* =========================================================
   12. MOBILE
   ========================================================= */

@media(max-width:1100px){

  .interest-grid{
    grid-template-columns:repeat(2,minmax(0,1fr)) !important;
  }

  #skillsSummaryList{
    grid-template-columns:1fr 1fr !important;
  }
}


@media(max-width:820px){

  .qoyn-main .container{
    padding:20px 20px 55px !important;
  }

  .home-row-3{
    gap:32px !important;
  }

  .quick-actions-grid{
    grid-template-columns:1fr 1fr !important;
  }

  .interest-grid{
    grid-template-columns:1fr 1fr !important;
  }

  #buildAiProfile{
    gap:32px !important;

    margin-top:32px !important;
  }
}


@media(max-width:560px){

  .qoyn-topbar .qoyn-welcome{
    font-size:14px !important;
  }

  .phase-journey-card{
    padding:17px 15px !important;
  }

  .phase-step{
    width:90px !important;
  }

  .phase-step-name{
    font-size:11px !important;
  }

  .phase-step-target{
    font-size:9px !important;
  }

  .quick-actions-grid{
    grid-template-columns:1fr !important;
  }

  .interest-grid{
    grid-template-columns:1fr !important;
  }

  #skillsSummaryList{
    grid-template-columns:1fr !important;
  }

  .home-row-3 > section:first-child
  > div[style*="margin-top:10px"]{
    grid-template-columns:1fr !important;
  }
}
/* FIX ONLY Skills & Strengths + Career Interests */
#skillsCard,
#careerInterestsCard {
    padding-left: 20px !important;
}

/* The 3px left accent bar (::before) was running through the heading and every
   row of the list: the padding-left above is out-specified and zeroed by an
   earlier rule (#buildAiProfile > .home-card { padding:0 !important }). Re-add
   it with higher specificity so the whole column of text clears the bar. */
#buildAiProfile > #skillsCard,
#buildAiProfile > #careerInterestsCard {
    padding-left: 26px !important;
}

</style>
</head>

<body style="display:block">
  <div class="qoyn-layout">

<!-- LEFT: Sidebar -->
<aside class="qoyn-sidebar" dir="ltr">
  <div class="sidebar-brand">
    <a class="sidebar-logo-text" href="#">QOYN</a>
  </div>

  <nav class="sidebar-nav">
    <a class="sidebar-link active" href="student-dashboard.php#home">
      <span class="sidebar-icon">
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path d="M3 10.5L12 3l9 7.5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
          <path d="M5 10v10a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V10" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
      </span>
      <span class="sidebar-text" data-i18n="home">Home</span>
    </a>

  

    

    <a class="sidebar-link" href="student_ai_results.php">
      <span class="sidebar-icon">
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path d="M4 19V5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
          <path d="M4 19h16" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
          <path d="M7 15l3.2-3.4 2.6 2.4L18 8.5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
      </span>
      <span class="sidebar-text">AI Results</span>
    </a>

    <a class="sidebar-link" href="student_career_fit.php">
      <span class="sidebar-icon">
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path d="M12 21s-7-4.6-9.5-9.1C1 8.6 2.4 5 6 5c2 0 3.3 1.1 4 2.1C10.7 6.1 12 5 14 5c3.6 0 5 3.6 3.5 6.9C19 16.4 12 21 12 21z" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"/>
        </svg>
      </span>
      <span class="sidebar-text">Career Fit</span>
    </a>

    <button class="sidebar-link sidebar-btn" id="showCertsBtn" type="button">
      <span class="sidebar-icon">
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path d="M7 3h7l5 5v11a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"/>
          <path d="M14 3v5h5" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"/>
          <path d="M9 13h6M9 17h6" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
        </svg>
      </span>
      <span class="sidebar-text" data-i18n="view_certificates">View Certificates</span>
    </button>

<a class="sidebar-link" href="#" id="logoutBtn">
        <span class="sidebar-icon">
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path d="M15 17l5-5-5-5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
          <path d="M20 12H9" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
          <path d="M11 20H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
      </span>
      <span class="sidebar-text" data-i18n="logout">Logout</span>
    </a>
  </nav>
  <div class="sidebar-profile-card">
    <div class="sidebar-profile-avatar" id="sidebarProfileAvatar"><?php if ($student_avatar_url): ?><img src="<?php echo htmlspecialchars($student_avatar_url); ?>" alt=""><?php else: ?>Y<?php endif; ?></div>
    <b class="sidebar-profile-name" id="sidebarProfileName">Student</b>
    <span class="sidebar-profile-role">Student</span>
    <a class="sidebar-profile-btn" href="job_simulator.php">
      <svg viewBox="0 0 24 24" fill="none" width="14" height="14" aria-hidden="true"><circle cx="12" cy="8" r="3.4" stroke="currentColor" stroke-width="1.8"/><path d="M5 20c1.4-3.4 4.2-5.2 7-5.2s5.6 1.8 7 5.2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
      View Profile
    </a>
  </div>
</aside>

    <!-- RIGHT: Main -->
    <main class="qoyn-main">
      <div class="container">
        <div class="qoyn-topbar">
          <div>
            <div class="qoyn-welcome" id="welcome">...</div>
            <p class="qoyn-topbar-sub" data-i18n="welcome_subtitle">Keep learning and improving. You're doing great!</p>
          </div>
          <div class="qoyn-topbar-right">
            <button type="button" class="qoyn-topbar-bell" id="notifBellBtn" aria-haspopup="true" aria-expanded="false" aria-label="Notifications">
              <svg viewBox="0 0 24 24" fill="none" width="19" height="19"><path d="M6 9a6 6 0 1 1 12 0c0 4 1.5 5.5 1.5 5.5h-15S6 13 6 9Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M10 19a2 2 0 0 0 4 0" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
            </button>
            <div class="notif-popover" id="notifPopover" role="menu" aria-label="Notification settings">
              <div class="notif-popover-title">Notifications</div>
              <div class="notif-toggle-row">
                <span id="notifToggleLabel">On</span>
                <button type="button" class="notif-switch" id="notifSwitch" role="switch" aria-checked="true" aria-label="Toggle notifications"></button>
              </div>
              <p class="notif-popover-note">Turn off to stop notification alerts on this device.</p>
            </div>
            <span class="qoyn-topbar-avatar" id="topbarAvatar"><?php if ($student_avatar_url): ?><img src="<?php echo htmlspecialchars($student_avatar_url); ?>" alt=""><?php else: ?>Y<?php endif; ?></span>
          </div>
        </div>

        <!-- ===== Continue Your Journey (phase stepper) ===== -->
        <section class="flat-section home-card phase-journey-card" dir="ltr">
          <div class="home-card-head">
            <svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.7"/><circle cx="12" cy="12" r="4.5" stroke="currentColor" stroke-width="1.7"/><circle cx="12" cy="12" r="1" fill="currentColor"/></svg>
            <h2 class="home-card-title" style="font-size:17px">Continue Your Journey</h2>
          </div>
          <div class="phase-stepper" id="phaseStepper"></div>
        </section>

        <!-- ===== Row 1: Profile Summary / AI Career Recommendation / Quick Actions ===== -->
        <div class="home-row-3">

          <section class="home-card" dir="ltr">
            <div class="home-card-head" style="justify-content:space-between">
              <div style="display:flex;align-items:center;gap:10px">
                <svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="3.6" stroke="currentColor" stroke-width="1.7"/><path d="M4.5 20c1.6-3.8 4.6-5.8 7.5-5.8s5.9 2 7.5 5.8" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                <h2 class="home-card-title">Profile Summary</h2>
              </div>
              <a class="home-card-action-btn" href="student_profile.php">View Profile</a>
            </div>
            <div style="margin-top:10px">
              <div class="profile-summary-row"><span class="profile-summary-label">Major</span><span class="profile-summary-value" id="summaryMajor">—</span></div>
              <div class="profile-summary-row"><span class="profile-summary-label">Study Year</span><span class="profile-summary-value" id="summaryStudyYear">—</span></div>
              <div class="profile-summary-row"><span class="profile-summary-label">GPA</span><span class="profile-summary-value" id="summaryGpa">—</span></div>
              <div class="profile-summary-row"><span class="profile-summary-label">Current Status</span><span class="profile-summary-value"><span class="profile-summary-pill" id="summaryStatus">Student</span></span></div>
            </div>

            <button type="button" class="profile-summary-edit-toggle" id="profileSummaryEditToggle" aria-expanded="false">Edit academic details</button>
            <div class="profile-summary-edit-panel" id="profileSummaryEditPanel">
              <label class="aiprofile-label">Major</label>
              <div class="flat-inline major-input-row" style="margin-top:0">
                <select id="majorInput" style="min-width:180px">
                  <option value="" data-i18n="choose_major_option">Choose your Major</option>
                  <option value="AI" data-i18n="major_ai">Artificial Intelligence (AI)</option>
                  <option value="CS" data-i18n="major_cs">Computer Science (CS)</option>
                  <option value="SE" data-i18n="major_se">Software Engineering (SE)</option>
                  <option value="Cyber Security" data-i18n="major_cyber">Cyber Security</option>
                </select>
                <button class="btn primary small-btn" id="saveMajorBtn" data-i18n="save">Save</button>
              </div>
              <div class="muted" id="majorMsg" style="margin-top:8px; min-height:18px"></div>

              <label class="aiprofile-label" style="margin-top:10px">Current Status</label>
              <div class="toggle-group" id="aipStatusToggle">
                <button type="button" class="toggle-chip active" data-value="student">Student</button>
                <button type="button" class="toggle-chip" data-value="graduate">Graduate</button>
              </div>

              <div id="aipStudyYearWrap" style="margin-top:10px">
                <label class="aiprofile-label">Study Year</label>
                <select id="aipStudyYear">
                  <option value="">Select...</option>
                  <option value="1">1st Year</option>
                  <option value="2">2nd Year</option>
                  <option value="3">3rd Year</option>
                  <option value="4">4th Year</option>
                  <option value="5">5th Year+</option>
                </select>
              </div>

              <label class="aiprofile-label" style="margin-top:10px">GPA</label>
              <div class="flat-inline" style="gap:6px">
                <input type="number" id="aipGpaValue" step="0.01" min="0" max="10" placeholder="Value" style="width:100px">
                <span class="muted">/</span>
                <input type="number" id="aipGpaScale" step="0.01" min="1" max="10" value="4.00" style="width:80px">
              </div>
              <div class="aiprofile-error" id="aipErr_academic"></div>
            </div>
          </section>

          <section class="home-card" dir="ltr">
            <div class="home-card-head">
              <svg viewBox="0 0 24 24" fill="none"><path d="M12 3l1.6 4.6L18 9l-4.4 1.4L12 15l-1.6-4.6L6 9l4.4-1.4L12 3Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
              <h2 class="home-card-title">AI Career Recommendation</h2>
            </div>
            <div class="home-card-sub">Based on your profile, skills and interests</div>

            <div id="recoEmptyText" class="reco-empty">Analyze your profile to see your best path</div>
            <div id="recoResultBox" class="reco-result" style="display:none">
              <div style="display:flex;align-items:center;min-width:0">
                <span class="reco-result-icon" aria-hidden="true">
                  <svg viewBox="0 0 24 24" fill="none" width="16" height="16"><path d="M4 8h16v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M8 8V6a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
                </span>
                <div style="min-width:0">
                  <div class="reco-result-name" id="recoRoleName">—</div>
                  <div class="reco-result-note">Highly recommended for you</div>
                </div>
              </div>
              <span class="reco-badge" id="recoBadge">Best Match</span>
            </div>

            <button class="btn primary aip-analyze-primary-btn" id="aipAnalyzeBtn" type="button">Analyze My Profile</button>
            <button class="btn ghost small-btn aip-reanalyze-btn" id="aipReanalyzeBtn" type="button" style="display:none">Re-analyze Profile</button>
            <div class="muted" id="aipStatus" style="min-height:18px;margin-top:6px"></div>
            <div class="aip-last-analyzed" id="aipLastAnalyzed" style="display:none"></div>
          </section>

          <section class="home-card" dir="ltr">
            <div class="home-card-head">
              <svg viewBox="0 0 24 24" fill="none"><path d="M13 2 4 14h6l-1 8 9-12h-6l1-8Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
              <h2 class="home-card-title">Quick Actions</h2>
            </div>
            <div class="quick-actions-grid">
              <button type="button" class="quick-action-item" id="qaUpdateSkills">
                <span class="quick-action-icon"><svg viewBox="0 0 24 24" fill="none"><path d="M4 20l4.3-1L19 8.3a2 2 0 0 0 0-2.8l-.5-.5a2 2 0 0 0-2.8 0L5 15.7 4 20Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg></span>
                <span><span class="quick-action-title">Update Your Skills</span><br><span class="quick-action-sub">Keep your skills up to date</span></span>
              </button>
              <button type="button" class="quick-action-item" id="qaAddProject">
                <span class="quick-action-icon"><svg viewBox="0 0 24 24" fill="none"><path d="M4 8h16v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg></span>
                <span><span class="quick-action-title">Add Project</span><br><span class="quick-action-sub">Showcase your projects</span></span>
              </button>
              <button type="button" class="quick-action-item" id="qaAddExperience">
                <span class="quick-action-icon"><svg viewBox="0 0 24 24" fill="none"><path d="M4 8h16v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M8 8V6a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg></span>
                <span><span class="quick-action-title">Add Experience</span><br><span class="quick-action-sub">Add your work experience</span></span>
              </button>
              <button type="button" class="quick-action-item" id="qaAddCertificate">
                <span class="quick-action-icon"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="5" stroke="currentColor" stroke-width="1.6"/><path d="M8.5 12.5 7 21l5-3 5 3-1.5-8.5" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg></span>
                <span><span class="quick-action-title">Add Certificate</span><br><span class="quick-action-sub">Add your certificates</span></span>
              </button>
              <button type="button" class="quick-action-item" id="qaAddCourse">
                <span class="quick-action-icon"><svg viewBox="0 0 24 24" fill="none"><path d="M4 19.5V5a2 2 0 0 1 2-2h13v15H6a2 2 0 0 0-2 2Zm0 0a2 2 0 0 0 2 2h13" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg></span>
                <span><span class="quick-action-title">Add Course</span><br><span class="quick-action-sub">Add your courses</span></span>
              </button>
              <button type="button" class="quick-action-item" id="qaReanalyze">
                <span class="quick-action-icon"><svg viewBox="0 0 24 24" fill="none"><path d="M4 4v6h6M20 20v-6h-6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/><path d="M5 14a8 8 0 0 0 14.5 3M19 10A8 8 0 0 0 4.5 7" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></span>
                <span><span class="quick-action-title">Re-analyze Profile</span><br><span class="quick-action-sub">Run AI analysis again</span></span>
              </button>
            </div>
          </section>

        </div>

        <!-- ===== Row 2: Career Interests / Skills & Strengths =====
             id="buildAiProfile" preserved here on purpose: other pages
             (student_ai_results.php, student_career_fit.php,
             student_opportunities.php, student_path_progress.php) link to
             index.php#buildAiProfile expecting to land on the actual
             profile-building UI (interests/skills), not an empty
             placeholder. Experience & Learning (projects/work experience/
             courses/certificates) has no visible section on the page
             anymore — its data and add/edit controls now live in the
             matching Quick Action modals below; nothing was deleted. -->
        <div class="home-row-3" id="buildAiProfile">

          <section class="home-card" id="careerInterestsCard" dir="ltr">
            <div class="home-card-head">
              <svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.7"/><circle cx="12" cy="12" r="4.5" stroke="currentColor" stroke-width="1.7"/><circle cx="12" cy="12" r="1" fill="currentColor"/></svg>
              <h2 class="home-card-title">Career Interests</h2>
            </div>
            <div class="home-card-sub">Choose your interests (select as many as you like)</div>
            <div class="interest-grid" id="aipInterestGrid"></div>
            <div class="aiprofile-error" id="aipErr_interests"></div>
          </section>

          <section class="home-card" id="skillsCard" dir="ltr">
            <div class="home-card-head">
              <svg viewBox="0 0 24 24" fill="none"><path d="M12 3l1.6 4.6L18 9l-4.4 1.4L12 15l-1.6-4.6L6 9l4.4-1.4L12 3Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
              <h2 class="home-card-title">Skills &amp; Strengths</h2>
            </div>
            <div class="home-card-sub">Use "Update Your Skills" in Quick Actions to add or edit</div>
            <div id="skillsSummaryList"></div>
            <div class="strengths-compact" id="strengthsSummaryWrap" style="border-top:0;padding-top:0;margin-top:4px">
              <span class="strengths-compact-label">Also interested in:</span>
              <div class="chip-row" id="skillsSummaryStrengths" style="margin:0"></div>
            </div>
          </section>

        </div>

        <!-- ===== Quick Action modals: the only way to add/edit skills,
             projects, experience, courses and certificates. Each modal
             reuses this page's existing fields/markup/JS as-is — Save
             persists only that modal's section (student_profile_skills_save.php
             / student_profile_section_save.php), then closes; Cancel/X restores the pre-open state
             without saving. ===== -->

        <div class="modal-overlay qa-modal-overlay" id="qaModalSkills" aria-hidden="true">
          <div class="modal-panel qa-modal-panel qa-modal-wide" role="dialog" aria-modal="true" aria-labelledby="qaModalSkillsTitle">
            <div class="modal-header">
              <h3 id="qaModalSkillsTitle">Update Your Skills</h3>
              <button class="modal-close" id="qaModalSkillsClose" type="button" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body qa-modal-body">
              <div class="skills-add-row">
                <input type="text" id="aipSkillSearch" placeholder="Search or add a skill...">
                <button type="button" class="skills-add-btn" id="aipAddSkillBtn">Add Skill</button>
              </div>
              <div class="aip-search-results" id="aipSkillResults"></div>
              <div id="aipSkillRows"></div>
              <div class="aiprofile-error" id="aipErr_skills"></div>

              <div class="strengths-compact">
                <span class="strengths-compact-label">Also interested in:</span>
                <div class="chip-row" id="aipStrengthChips" style="margin:0"></div>
                <input type="text" id="aipStrengthSearch" placeholder="+ add" style="width:100px;flex:0 0 auto">
              </div>
              <div class="aip-search-results" id="aipStrengthResults"></div>
              <div class="aiprofile-error" id="aipErr_strengths"></div>
            </div>
            <div class="qa-modal-footer">
              <span class="qa-modal-status" id="aipSaveSkillsStatus"></span>
              <button type="button" class="btn ghost small-btn" id="qaModalSkillsCancel">Cancel</button>
              <button type="button" class="btn primary small-btn" id="aipSaveSkillsBtn">Save</button>
            </div>
          </div>
        </div>

        <div class="modal-overlay qa-modal-overlay" id="qaModalProject" aria-hidden="true">
          <div class="modal-panel qa-modal-panel" role="dialog" aria-modal="true" aria-labelledby="qaModalProjectTitle">
            <div class="modal-header">
              <h3 id="qaModalProjectTitle">Add Project</h3>
              <button class="modal-close" id="qaModalProjectClose" type="button" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body qa-modal-body">
              <div id="aipProjectRows"></div>
              <button type="button" class="btn ghost small-btn aip-add-btn" id="aipAddProject">+ Add Project</button>
            </div>
            <div class="qa-modal-footer">
              <span class="qa-modal-status" id="qaProjectSaveStatus"></span>
              <button type="button" class="btn ghost small-btn" id="qaModalProjectCancel">Cancel</button>
              <button type="button" class="btn primary small-btn" id="qaProjectSaveBtn">Save</button>
            </div>
          </div>
        </div>

        <div class="modal-overlay qa-modal-overlay" id="qaModalExperience" aria-hidden="true">
          <div class="modal-panel qa-modal-panel" role="dialog" aria-modal="true" aria-labelledby="qaModalExperienceTitle">
            <div class="modal-header">
              <h3 id="qaModalExperienceTitle">Add Experience</h3>
              <button class="modal-close" id="qaModalExperienceClose" type="button" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body qa-modal-body">
              <div id="aipExperienceRows"></div>
              <button type="button" class="btn ghost small-btn aip-add-btn" id="aipAddExperience">+ Add Experience</button>
              <div class="aiprofile-error" id="aipErr_experiences"></div>
            </div>
            <div class="qa-modal-footer">
              <span class="qa-modal-status" id="qaExperienceSaveStatus"></span>
              <button type="button" class="btn ghost small-btn" id="qaModalExperienceCancel">Cancel</button>
              <button type="button" class="btn primary small-btn" id="qaExperienceSaveBtn">Save</button>
            </div>
          </div>
        </div>

        <div class="modal-overlay qa-modal-overlay" id="qaModalCourse" aria-hidden="true">
          <div class="modal-panel qa-modal-panel" role="dialog" aria-modal="true" aria-labelledby="qaModalCourseTitle">
            <div class="modal-header">
              <h3 id="qaModalCourseTitle">Add Course</h3>
              <button class="modal-close" id="qaModalCourseClose" type="button" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body qa-modal-body">
              <div id="aipCourseRows"></div>
              <button type="button" class="btn ghost small-btn aip-add-btn" id="aipAddCourse">+ Add Course</button>
            </div>
            <div class="qa-modal-footer">
              <span class="qa-modal-status" id="qaCourseSaveStatus"></span>
              <button type="button" class="btn ghost small-btn" id="qaModalCourseCancel">Cancel</button>
              <button type="button" class="btn primary small-btn" id="qaCourseSaveBtn">Save</button>
            </div>
          </div>
        </div>

        <div class="modal-overlay qa-modal-overlay" id="qaModalCertificate" aria-hidden="true">
          <div class="modal-panel qa-modal-panel" role="dialog" aria-modal="true" aria-labelledby="qaModalCertificateTitle">
            <div class="modal-header">
              <h3 id="qaModalCertificateTitle">Add Certificate</h3>
              <button class="modal-close" id="qaModalCertificateClose" type="button" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body qa-modal-body">
              <div id="aipCertRows"></div>
              <button type="button" class="btn ghost small-btn aip-add-btn" id="aipAddCert">+ Add Certificate</button>
            </div>
            <div class="qa-modal-footer">
              <span class="qa-modal-status" id="qaCertificateSaveStatus"></span>
              <button type="button" class="btn ghost small-btn" id="qaModalCertificateCancel">Cancel</button>
              <button type="button" class="btn primary small-btn" id="qaCertificateSaveBtn">Save</button>
            </div>
          </div>
        </div>

        <div class="modal-overlay qa-modal-overlay" id="qaModalReanalyze" aria-hidden="true">
          <div class="modal-panel qa-modal-panel" role="dialog" aria-modal="true" aria-labelledby="qaModalReanalyzeTitle">
            <div class="modal-header">
              <h3 id="qaModalReanalyzeTitle">Re-analyze Profile</h3>
              <button class="modal-close" id="qaModalReanalyzeClose" type="button" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body qa-modal-body">
              <p class="muted" style="margin:0">Run the AI analysis again using your latest profile, skills and interests.</p>
            </div>
            <div class="qa-modal-footer">
              <span class="qa-modal-status" id="qaReanalyzeStatus"></span>
              <button type="button" class="btn ghost small-btn" id="qaModalReanalyzeCancel">Cancel</button>
              <button type="button" class="btn primary small-btn" id="qaReanalyzeConfirmBtn">Re-analyze</button>
            </div>
          </div>
        </div>

        <!-- ===== Discover Your Best Path — questionnaire + results modal ===== -->
        <div class="modal-overlay discovery-modal-overlay" id="discoveryOverlay" aria-hidden="true">
          <div class="modal-panel discovery-modal-panel" role="dialog" aria-modal="true" aria-labelledby="discoveryModalTitle">
            <div class="modal-header discovery-modal-header">
              <h3 id="discoveryModalTitle">
                <span class="discover-sparkle">✦</span>
                <span data-i18n="discover_best_path_title">Discover Your Best Path</span>
              </h3>
              <button class="modal-close" id="discoveryCloseBtn" type="button" aria-label="Close">&times;</button>
            </div>

            <div class="modal-body discovery-modal-body">

              <!-- Step 1: Questionnaire -->
              <div id="discoveryQuestionnaire">
                <div class="discovery-progress">
                  <div class="discovery-progress-bar"><div class="discovery-progress-fill" id="discoveryProgressFill"></div></div>
                  <div class="discovery-progress-text muted" id="discoveryProgressText"></div>
                </div>
                <div id="discoveryQuestionBox"></div>
                <div class="discovery-nav">
                  <button class="btn ghost small-btn" id="discoveryBackBtn" type="button" data-i18n="back">Back</button>
                  <button class="btn primary small-btn" id="discoveryNextBtn" type="button" data-i18n="next">Next</button>
                </div>
                <div class="muted discovery-msg" id="discoveryFormMsg" style="min-height:18px"></div>
              </div>

              <!-- Step 2: Loading -->
              <div id="discoveryLoading" style="display:none">
                <div class="discovery-spinner"></div>
                <div class="discovery-loading-text" data-i18n="discovery_analyzing">Analyzing your answers and profile against real QOYN data and general market knowledge…</div>
              </div>

              <!-- Step 3: Results -->
              <div id="discoveryResultsBox" style="display:none">
                <p class="muted" data-i18n="discovery_results_intro">Here are your top 3 matches. Review each one, then choose the path you want to pursue.</p>
                <div class="discovery-results-grid" id="discoveryResultsGrid"></div>
                <div class="muted discovery-msg" id="discoveryResultsMsg" style="min-height:18px"></div>
              </div>

              <!-- Step 4: Confirmation -->
              <div id="discoveryConfirm" style="display:none"></div>

            </div>
          </div>
        </div>

        <div class="stats-two-col">

          <section class="flat-section" dir="ltr">
            <div class="coins-card">
              <h2 data-i18n="coins_phases">Coins &amp; Phases</h2>

              <div class="flat-info" style="margin-top:12px">
                <div data-i18n="phase_targets">Phase1 → 10000 | Phase2 → 20000 | Phase3</div>
<div class="phase-progress-wrap">
  <div class="phase-progress-bar">
    <div class="phase-progress-fill" id="phaseProgressFill"></div>
  </div>
  <div class="phase-progress-text" id="phaseProgressText">0%</div>
</div>
                <div class="plain-block">
                  <div><b id="coinsTotal">0</b> <span data-i18n="coins">coins</span></div>
                  <div class="muted">
                    <span data-i18n="phase">Phase</span>: <b id="phaseNow">1</b> |
                    <span data-i18n="next_target">Next target</span>: <b id="nextTarget">10000</b>
                  </div>
                  <span class="badge ok" id="subBadge">...</span>
                </div>

                <div class="muted" id="certMsg" style="min-height:20px"></div>

                <div id="certListBox" style="margin-top:12px; display:none">
                  <div class="muted" style="margin-bottom:8px" data-i18n="your_certificates">Your Certificates:</div>
                  <div id="certList" class="list" style="gap:10px"></div>
                </div>
              </div>
            </div>
          </section>

          <section class="flat-section" dir="ltr">
            <div class="reward-card">
              <h2 data-i18n="latest_video_reward">Latest Video Reward</h2>

              <div id="lrEmpty" class="muted" style="margin-top:10px">
                <span data-i18n="no_rewards_yet">There are no rewards yet.</span>
              </div>

              <div id="lrBox" style="margin-top:10px; display:none">
                <div class="plain-block">
                  <div><b id="lrTitle">-</b></div>
                  <div><span data-i18n="views">Views</span>: <b id="lrBase">0</b> <span data-i18n="coin">coin</span></div>
                  <div><span data-i18n="questions">Questions</span>: <b id="lrQuiz">0</b> <span data-i18n="coin">coin</span></div>
                  <div class="muted"><span data-i18n="total">Total</span>: <b id="lrTotal">0</b> <span data-i18n="coin">coin</span></div>
                </div>
              </div>
            </div>
          </section>

        </div>

      </div>
    </main>
  </div>

<script>
const API_BASE = "/utbn-backend/api";

function t(key){
  const lang = localStorage.getItem("lang") || "en";
  const dict = window.translations && window.translations[lang] ? window.translations[lang] : {};
  return dict[key] || key;
}

async function apiGet(f){
  const r = await fetch(API_BASE+"/"+f,{credentials:"include"});
  const t2 = await r.text();
  try{ return JSON.parse(t2); }
  catch(e){
    console.error("❌ BAD JSON from:", f, "\nStatus:", r.status, "\nBody:", t2.slice(0,300));
    return { ok:false, error:"BAD_JSON", endpoint:f, status:r.status, raw:t2 };
  }
}

async function apiPostJson(f,b={}){
  // Security hardening (QOYN Security Audit - Finding M2): send the
  // session's CSRF token on every write through this shared helper.
  // Harmless no-op for any endpoint that doesn't check it yet.
  const r = await fetch(API_BASE+"/"+f,{
    method:"POST",
    credentials:"include",
    headers:{"Content-Type":"application/json","X-CSRF-Token":localStorage.getItem("csrf_token")||""},
    body:JSON.stringify(b)
  });
  const t2 = await r.text();
  try{ return JSON.parse(t2); }
  catch(e){
    console.error("❌ BAD JSON from:", f, "\nStatus:", r.status, "\nBody:", t2.slice(0,300));
    return { ok:false, error:"BAD_JSON", endpoint:f, status:r.status, raw:t2 };
  }
}

async function apiPostForm(f, obj = {}) {
  const body = new URLSearchParams(obj).toString();

  // Security hardening (QOYN Security Audit - Finding M2): send the
  // session's CSRF token on every write through this helper (used by
  // set_major.php/assign_plan.php only), same existing pattern used
  // elsewhere (e.g. assets/js/settings.js's csrfHeaders()).
  const r = await fetch(API_BASE + "/" + f, {
    method: "POST",
    credentials: "include",
    headers: {
      "Content-Type": "application/x-www-form-urlencoded",
      "X-CSRF-Token": localStorage.getItem("csrf_token") || ""
    },
    body
  });

  const t2 = await r.text();
  try { return JSON.parse(t2); }
  catch (e) {
    console.error("❌ BAD JSON from:", f, "\nStatus:", r.status, "\nBody:", t2.slice(0, 300));
    return { ok: false, error: "BAD_JSON", endpoint: f, status: r.status, raw: t2 };
  }
}

async function loadLastReward(){
  const r = await apiGet("last_video_reward.php");
  if(!r || !r.found) return;
  lrEmpty.style.display="none";
  lrBox.style.display="block";
  lrTitle.textContent = r.title;
  lrBase.textContent  = r.base_coin;
  lrQuiz.textContent  = r.quiz_coin;
  lrTotal.textContent = r.total_coin;
}

const majorInput = document.getElementById("majorInput");
const majorMsg = document.getElementById("majorMsg");
const saveMajorBtn = document.getElementById("saveMajorBtn");

async function loadMajor(){
  const r = await apiGet("get_major.php");
  if(!r || !r.ok) return;

  if(r.major_text){
    majorInput.value = r.major_text;
    majorMsg.textContent = t("done");
    majorInput.disabled = false;
    saveMajorBtn.disabled = false;
  } else {
    majorMsg.textContent = t("choose_your_major");
    majorInput.disabled = false;
    saveMajorBtn.disabled = false;
  }
  if(typeof renderProfileSummary === "function") renderProfileSummary();
}

saveMajorBtn.onclick = async ()=>{
  const major = majorInput.value.trim();

  if(!major){
    majorMsg.textContent = t("choose_major_first");
    return;
  }

  majorMsg.textContent = t("waiting");
  saveMajorBtn.disabled = true;

  const r1 = await apiPostForm("set_major.php", { major });

  if(!(r1 && r1.ok)){
    majorMsg.textContent = t("try_again");
    saveMajorBtn.disabled = false;
    return;
  }

  majorMsg.textContent = t("preparing_major_materials");
  const r2 = await apiPostForm("assign_plan.php", { major });

  if(r2 && r2.ok){
    majorMsg.textContent = t("major_updated_and_materials_prepared");
  } else {
    majorMsg.textContent = t("major_saved_no_matching_plan");
  }

  saveMajorBtn.disabled = false;
  if(typeof renderProfileSummary === "function") renderProfileSummary();
};

function renderPhaseStepper(isPhase2, isPhase3){
  const el = document.getElementById("phaseStepper");
  if(!el) return;
  const steps = [
    { name:"Phase 1", target:"10,000 coins", done:true, current:!isPhase2 },
    { name:"Phase 2", target:"20,000 coins", done:isPhase2, current:isPhase2 && !isPhase3 },
    { name:"Phase 3", target:"30,000 coins", done:isPhase3, current:isPhase3 },
  ];
  el.innerHTML = steps.map((s, i) => `
    ${i > 0 ? `<div class="phase-step-line ${steps[i-1].done ? 'done' : ''}"></div>` : ""}
    <div class="phase-step">
      <div class="phase-step-circle ${s.done ? 'done' : ''} ${s.current && !s.done ? 'current' : ''}">${s.done ? "✓" : (i+1)}</div>
      <div class="phase-step-name">${s.name}</div>
      <div class="phase-step-target">${s.target}</div>
    </div>
  `).join("");
}

async function load(){
  const me = await apiGet("me.php");
  welcome.textContent = `${t("welcome")} ${me.full_name}`;

  // Frontend-only: reuse the already-fetched profile name for the new
  // sidebar/topbar avatar elements (no new API calls, no new data).
  const fullName = (me.full_name || "").trim();
  const initial = fullName ? fullName.charAt(0).toUpperCase() : "?";
  const nameEl = document.getElementById("sidebarProfileName");
  const avatarEl = document.getElementById("sidebarProfileAvatar");
  const topAvatarEl = document.getElementById("topbarAvatar");
  if (nameEl) nameEl.textContent = fullName || "Student";
  // Only fall back to the initial letter when there's no real avatar photo
  // (server-rendered <img> already in the DOM) — never clobber it.
  if (avatarEl && !avatarEl.querySelector("img")) avatarEl.textContent = initial;
  if (topAvatarEl && !topAvatarEl.querySelector("img")) topAvatarEl.textContent = initial;

  const coins = await apiGet("coins.php");
  const total = parseInt(coins.coins_total || "0", 10);

  coinsTotal.textContent = total;
updatePhaseProgress(total);
function updatePhaseProgress(total){
  total = Number(total || 0);

  let currentStart = 0;
  let nextTarget = 10000;

  if(total >= 20000){
    currentStart = 20000;
    nextTarget = 30000;
  }else if(total >= 10000){
    currentStart = 10000;
    nextTarget = 20000;
  }

  const progress = total - currentStart;
  const range = nextTarget - currentStart;

  const percent = Math.min(Math.round((progress / range) * 100), 100);

  const fill = document.getElementById("phaseProgressFill");
  const text = document.getElementById("phaseProgressText");

  if(fill) fill.style.width = percent + "%";
  if(text) text.textContent = percent + "%";
}
  const isPhase2 = total >= 10000;
  const isPhase3 = total >= 20000;

  phaseNow.textContent = isPhase3 ? "3" : (isPhase2 ? "2" : "1");
  nextTarget.textContent = isPhase3 ? "30000" : (isPhase2 ? "20000" : "10000");
  renderPhaseStepper(isPhase2, isPhase3);

  const goBtn2 = document.getElementById("goPhase2Btn");
  if (goBtn2) goBtn2.style.display = isPhase2 ? "flex" : "none";

  const goBtn3 = document.getElementById("goPhase3Btn");
  if (goBtn3) goBtn3.style.display = isPhase3 ? "flex" : "none";

  const certBtn = document.getElementById("generateCertBtn");
  // Target the label span only — setting textContent on the button itself
  // would wipe out its icon (pre-existing bug, fixed as part of this pass
  // since it visibly breaks the redesigned sidebar).
  if (certBtn) {
    const certBtnLabel = certBtn.querySelector(".sidebar-text");
    if (certBtnLabel) certBtnLabel.textContent = t("generate_phase1_certificate");
    else certBtn.textContent = t("generate_phase1_certificate");
  }

  const sub = await apiGet("subscription_status.php");
  subBadge.textContent = sub.active ? t("active_subscription") : t("no_subscription");
}

function escapeHtml(s){
  return (s ?? "").toString()
    .replaceAll("&","&amp;")
    .replaceAll("<","&lt;")
    .replaceAll(">","&gt;")
    .replaceAll('"',"&quot;")
    .replaceAll("'","&#039;");
}

showCertsBtn.onclick = ()=>{
  location.href = "certificates.php";
};

load();
loadMajor();
loadLastReward();

// ---- Notification bell: on/off toggle (client-side preference; no
// backend notification system exists yet, so this is the whole feature). ----
(function () {
  const KEY = "qoyn_notifications_enabled";
  const bellBtn = document.getElementById("notifBellBtn");
  const popover = document.getElementById("notifPopover");
  const switchBtn = document.getElementById("notifSwitch");
  const label = document.getElementById("notifToggleLabel");
  if (!bellBtn || !popover || !switchBtn) return;

  function isEnabled() {
    const v = localStorage.getItem(KEY);
    return v === null ? true : v === "1";
  }
  function applyState(enabled) {
    switchBtn.classList.toggle("on", enabled);
    switchBtn.setAttribute("aria-checked", enabled ? "true" : "false");
    if (label) label.textContent = enabled ? "On" : "Off";
    bellBtn.classList.toggle("is-off", !enabled);
  }
  applyState(isEnabled());

  function togglePopover(open) {
    const willOpen = open !== undefined ? open : !popover.classList.contains("open");
    popover.classList.toggle("open", willOpen);
    bellBtn.setAttribute("aria-expanded", willOpen ? "true" : "false");
  }

  bellBtn.addEventListener("click", (e) => { e.stopPropagation(); togglePopover(); });
  switchBtn.addEventListener("click", () => {
    const next = !isEnabled();
    localStorage.setItem(KEY, next ? "1" : "0");
    applyState(next);
  });
  document.addEventListener("click", (e) => {
    if (!e.target.closest("#notifPopover") && !e.target.closest("#notifBellBtn")) togglePopover(false);
  });
  document.addEventListener("keydown", (e) => { if (e.key === "Escape") togglePopover(false); });
})();
</script>

<script src="assets/js/assistant.js"></script>
<script src="assets/js/i18n.js"></script>

<script>
async function loadAllPaths(){
  const box = document.getElementById("allPathsGrid");
  const msg = document.getElementById("pathPickMsg");
  msg.textContent = t("loading_paths");

  const r = await apiGet("get_all_paths.php");
  if(!r.ok){
    msg.textContent = t("failed_to_load_paths");
    return;
  }

  box.innerHTML = "";

  const pathImages = {
    "FULLSTACK AI Path": "assets/fullstack.png",
    "ML_ENGINEER AI Path": "assets/ml.png",
    "PENTESTER AI Path": "assets/pentester.png",
    "ALGORITHM_ENGINEER AI Path": "assets/algorithm.png"
  };

  r.paths.forEach(p => {
    const b = document.createElement("button");
    b.type = "button";
    b.className = "path-select-card";

    const imagePath = pathImages[p.title] || "uploads/default-path.png";

    b.innerHTML = `
      <img class="path-select-media" src="${imagePath}" alt="${escapeHtml(p.title)}">
      <div class="path-select-title">${escapeHtml(p.title)}</div>
    `;

    b.onclick = async ()=>{
      msg.textContent = t("saving");
      const rr = await apiPostJson("set_selected_path.php", { path_id: Number(p.id) });
      msg.textContent = rr.ok ? t("path_selected") : t("failed_to_save");
    };

    box.appendChild(b);
  });

  msg.textContent = "";
}

// loadAllPaths() no longer auto-runs: its target elements (#allPathsGrid,
// #pathPickMsg) were replaced by the "Build Your AI Profile" section below.
// Function kept, unused, in case this manual-pick UI is reinstated later.

/* ===== Discover Your Best Path ===== */
let discoveryQuestions = [];
let discoveryStepIndex = 0;
let discoveryAnswers = {};
let discoverySessionId = null;
let discoveryResults = [];

async function ensureDiscoveryQuestionsLoaded(){
  if(discoveryQuestions.length) return;
  const r = await apiGet("discover_path_questions.php");
  if(r && r.ok && Array.isArray(r.questions)) discoveryQuestions = r.questions;
}

function resetDiscoveryFlow(){
  discoveryStepIndex = 0;
  discoveryAnswers = {};
  discoverySessionId = null;
  discoveryResults = [];
  document.getElementById("discoveryQuestionnaire").style.display = "block";
  document.getElementById("discoveryLoading").style.display = "none";
  document.getElementById("discoveryResultsBox").style.display = "none";
  const confirmBox = document.getElementById("discoveryConfirm");
  confirmBox.style.display = "none";
  confirmBox.innerHTML = "";
  document.getElementById("discoveryFormMsg").textContent = "";
}

function closeDiscoveryModal(){
  document.getElementById("discoveryOverlay").classList.remove("open");
}

function discoveryOptionSelected(qid, value){
  const entry = discoveryAnswers[qid];
  return !!(entry && entry.values && entry.values.includes(value));
}

function discoveryHasValidAnswer(q){
  const answer = discoveryAnswers[q.id];
  if(!answer) return false;
  return q.type === "multi" ? !!(answer.values && answer.values.length) : !!answer.value;
}

function renderDiscoveryQuestion(){
  const q = discoveryQuestions[discoveryStepIndex];
  if(!q) return;

  const total = discoveryQuestions.length;
  const fill = document.getElementById("discoveryProgressFill");
  const text = document.getElementById("discoveryProgressText");
  if(fill) fill.style.width = Math.round((discoveryStepIndex / total) * 100) + "%";
  if(text) text.textContent = `${t("question")} ${discoveryStepIndex + 1} ${t("of")} ${total}`;

  const box = document.getElementById("discoveryQuestionBox");
  const isMulti = q.type === "multi";
  const max = q.max_select || q.options.length;
  const selectedCount = isMulti ? ((discoveryAnswers[q.id] && discoveryAnswers[q.id].values) || []).length : 0;

  const optsHtml = q.options.map(o => {
    const sel = isMulti ? discoveryOptionSelected(q.id, o.value) : (discoveryAnswers[q.id] && discoveryAnswers[q.id].value === o.value);
    return `<button type="button" class="discovery-option-card${isMulti ? " multi" : ""}${sel ? " selected" : ""}" data-value="${escapeHtml(o.value)}">
      <span class="discovery-option-mark">${sel ? "✓" : ""}</span>
      <span>${escapeHtml(o.label)}</span>
    </button>`;
  }).join("");

  box.innerHTML = `
    <div class="discovery-step">
      <div class="discovery-question-title">${escapeHtml(q.text)}</div>
      ${q.subtitle ? `<div class="discovery-question-subtitle">${escapeHtml(q.subtitle)}</div>` : ""}
      <div class="discovery-options">${optsHtml}</div>
      ${isMulti ? `<div class="muted discovery-multi-hint">${t("select_up_to").replace("{n}", max)} — ${selectedCount}/${max} ${t("selected_count_label")}</div>` : ""}
    </div>
  `;

  box.querySelectorAll(".discovery-option-card").forEach(btn => {
    btn.addEventListener("click", () => {
      const value = btn.dataset.value;
      if(isMulti){
        const entry = discoveryAnswers[q.id] || { question_id: q.id, values: [] };
        const idx = entry.values.indexOf(value);
        if(idx >= 0){
          entry.values.splice(idx, 1);
        } else {
          if(entry.values.length >= max) entry.values.shift();
          entry.values.push(value);
        }
        discoveryAnswers[q.id] = entry;
      } else {
        discoveryAnswers[q.id] = { question_id: q.id, value };
      }
      renderDiscoveryQuestion();
    });
  });

  const backBtn = document.getElementById("discoveryBackBtn");
  const nextBtn = document.getElementById("discoveryNextBtn");
  if(backBtn) backBtn.style.visibility = discoveryStepIndex === 0 ? "hidden" : "visible";
  if(nextBtn){
    nextBtn.textContent = (discoveryStepIndex === total - 1) ? t("get_my_results") : t("next");
    nextBtn.disabled = !discoveryHasValidAnswer(q);
  }
  document.getElementById("discoveryFormMsg").textContent = "";
}

async function submitDiscoveryAnswers(){
  document.getElementById("discoveryQuestionnaire").style.display = "none";
  document.getElementById("discoveryLoading").style.display = "block";

  const answersPayload = discoveryQuestions.map(q => discoveryAnswers[q.id]).filter(Boolean);
  const r = await apiPostJson("discover_best_path.php", { answers: answersPayload });

  document.getElementById("discoveryLoading").style.display = "none";

  if(!r || !r.ok){
    document.getElementById("discoveryQuestionnaire").style.display = "block";
    document.getElementById("discoveryFormMsg").textContent = t("discovery_failed_try_again");
    return;
  }

  discoverySessionId = r.session_id;
  discoveryResults = r.results || [];
  renderDiscoveryResults();
}

function renderDiscoveryResults(){
  const grid = document.getElementById("discoveryResultsGrid");
  document.getElementById("discoveryResultsBox").style.display = "block";
  document.getElementById("discoveryResultsMsg").textContent = "";

  grid.innerHTML = discoveryResults.map((res, idx) => {
    const strengths = (res.strengths || []).map(s => `<span class="discovery-chip">${escapeHtml(s)}</span>`).join("");
    const gaps = (res.skill_gaps || []).map(s => `<span class="discovery-chip gap">${escapeHtml(s)}</span>`).join("");
    const required = (res.required_skills || []).map(s => `<span class="discovery-chip">${escapeHtml(s)}</span>`).join("");
    const tag = res.is_internal
      ? `<span class="discovery-result-tag">${t("qoyn_path_tag")}</span>`
      : `<span class="discovery-result-tag external">${t("external_career_tag")}</span>`;

    return `
      <div class="discovery-result-card${idx === 0 ? " discovery-best" : ""}">
        <div class="discovery-result-head">
          <div class="discovery-result-title">${escapeHtml(res.title)}</div>
          <div class="discovery-result-score">${Number(res.score) || 0}%</div>
        </div>
        ${tag}
        <div class="discovery-result-section"><b>${t("why_it_matches")}</b><p>${escapeHtml(res.why_it_matches || "")}</p></div>
        ${strengths ? `<div class="discovery-result-section"><b>${t("strengths")}</b><div class="discovery-chip-list">${strengths}</div></div>` : ""}
        ${gaps ? `<div class="discovery-result-section"><b>${t("skill_gaps")}</b><div class="discovery-chip-list">${gaps}</div></div>` : ""}
        <div class="discovery-result-section"><b>${t("market_demand")}</b><p>${escapeHtml(res.market_demand || "")}</p></div>
        ${required ? `<div class="discovery-result-section"><b>${t("required_skills")}</b><div class="discovery-chip-list">${required}</div></div>` : ""}
        <div class="discovery-result-source">${escapeHtml(res.source || "")}</div>
        <button type="button" class="btn primary discovery-choose-btn" data-index="${idx}">${t("choose_this_path")}</button>
      </div>
    `;
  }).join("");

  grid.querySelectorAll(".discovery-choose-btn").forEach(btn => {
    btn.addEventListener("click", () => chooseDiscoveryResult(Number(btn.dataset.index)));
  });
}

async function chooseDiscoveryResult(index){
  const msg = document.getElementById("discoveryResultsMsg");
  msg.textContent = t("saving");

  const r = await apiPostJson("discover_path_select.php", { session_id: discoverySessionId, result_index: index });
  if(!r || !r.ok){
    msg.textContent = t("failed_to_save");
    return;
  }

  document.getElementById("discoveryResultsBox").style.display = "none";
  renderDiscoveryConfirm(r);
}

function renderDiscoveryConfirm(r){
  const box = document.getElementById("discoveryConfirm");
  box.style.display = "block";

  if(r.mode === "internal"){
    box.innerHTML = `
      <div class="discovery-confirm-box">
        <div class="discovery-confirm-icon">🎉</div>
        <div class="discovery-confirm-title">${t("discovery_internal_confirm_title")}</div>
        <div class="discovery-confirm-desc">${t("discovery_internal_confirm_desc")}: <b>${escapeHtml(r.role_name || "")}</b></div>
        <button class="btn primary" id="discoveryGoToPathBtn" type="button">${t("go_to_my_courses")}</button>
        <button class="btn ghost" id="discoveryGoToCareerFitBtn" type="button">${t("see_career_fit")}</button>
      </div>
    `;
    document.getElementById("discoveryGoToPathBtn")?.addEventListener("click", () => {
      window.location.href = r.redirect_url || "my_courses.php";
    });
    document.getElementById("discoveryGoToCareerFitBtn")?.addEventListener("click", () => {
      window.location.href = "student_career_fit.php";
    });
  } else {
    box.innerHTML = `
      <div class="discovery-confirm-box">
        <div class="discovery-confirm-icon">✅</div>
        <div class="discovery-confirm-title">${t("discovery_external_confirm_title")}</div>
        <div class="discovery-confirm-desc">${t("discovery_external_confirm_desc")}: <b>${escapeHtml(r.title || "")}</b></div>
        <button class="btn ghost" id="discoveryDoneBtn" type="button">${t("done")}</button>
      </div>
    `;
    document.getElementById("discoveryDoneBtn")?.addEventListener("click", closeDiscoveryModal);
  }
}

document.getElementById("discoveryCloseBtn")?.addEventListener("click", closeDiscoveryModal);
document.getElementById("discoveryOverlay")?.addEventListener("click", (e) => {
  if(e.target.id === "discoveryOverlay") closeDiscoveryModal();
});

document.getElementById("discoveryBackBtn")?.addEventListener("click", () => {
  if(discoveryStepIndex > 0){
    discoveryStepIndex--;
    renderDiscoveryQuestion();
  }
});

document.getElementById("discoveryNextBtn")?.addEventListener("click", () => {
  const q = discoveryQuestions[discoveryStepIndex];
  if(!q || !discoveryHasValidAnswer(q)) return; // defensive — the button is disabled in this state already

  if(discoveryStepIndex === discoveryQuestions.length - 1){
    submitDiscoveryAnswers();
  } else {
    discoveryStepIndex++;
    renderDiscoveryQuestion();
  }
});

document.getElementById("startDiscoveryBtn")?.addEventListener("click", async () => {
  resetDiscoveryFlow();
  document.getElementById("discoveryOverlay").classList.add("open");

  const msg = document.getElementById("discoveryFormMsg");
  msg.textContent = t("loading");
  await ensureDiscoveryQuestionsLoaded();

  if(!discoveryQuestions.length){
    msg.textContent = t("failed_to_load_questions");
    return;
  }
  renderDiscoveryQuestion();
});
</script>

<script>
/* ===== Build Your AI Profile (Phase 1) =====
 * Reuses this page's existing apiGet/apiPostJson/escapeHtml helpers and the
 * already-implemented Phase 1 backend (utbn-backend/api/student_profile_get.php,
 * student_profile_save.php, skills_search.php, student_recommendations_analyze.php).
 * No new backend logic here — this is presentation + wiring only.
 */
let aipCareerRoles = [];
let aipInterests = [];   // [{id, role_key, role_name}]
let aipStrengths = [];   // [{id, skill_name}]
let aipSkills = [];      // [{id, skill_name, level}]
let aipProjects = [];    // [{title, description, technologies_text}]
let aipCourses = [];     // [{title, provider, completed_at}]
let aipCerts = [];       // [{name, provider, issued_at}]
let aipExperiences = []; // [{type, organization, role_title, start_at, end_at, description}]
let aipStatus = "student";
let aipHasExperience = false;
let aipHasExistingResults = false;
let aipLastAnalyzedAt = null;
let aipRecommendation = null; // top row from student_recommendations_get.php, or null

document.getElementById("aipStatusToggle")?.addEventListener("click", (e) => {
  const btn = e.target.closest(".toggle-chip");
  if(!btn) return;
  document.querySelectorAll("#aipStatusToggle .toggle-chip").forEach(b => b.classList.remove("active"));
  btn.classList.add("active");
  aipStatus = btn.dataset.value;
  document.getElementById("aipStudyYearWrap").style.display = (aipStatus === "student") ? "" : "none";
  renderProfileSummary();
});
["aipStudyYear", "aipGpaValue", "aipGpaScale"].forEach(id => {
  document.getElementById(id)?.addEventListener("input", () => renderProfileSummary());
  document.getElementById(id)?.addEventListener("change", () => renderProfileSummary());
});

// Presentation-only metadata for the 4 real career_roles (icon/color/blurb).
// Falls back to a generic look for any role_key not listed here, so a new
// role added later never breaks rendering.
const AIP_ROLE_META = {
  fullstack:          { icon:"</>", color:"#EDE9FE", ink:"#6D4CE0", blurb:"Build complete web applications from front-end to back-end." },
  ml_engineer:         { icon:"◔", color:"#FDE8EF", ink:"#D6497A", blurb:"Create intelligent systems that learn from data." },
  algorithm_engineer:  { icon:"⚙", color:"#F1E9FE", ink:"#8B5CF6", blurb:"Design efficient algorithms and solve complex problems." },
  pentester:           { icon:"🛡", color:"#E4F8EE", ink:"#1F9D64", blurb:"Protect systems, networks, and data from cyber threats." },
};
function aipRoleMeta(role_key){
  return AIP_ROLE_META[role_key] || { icon:"★", color:"#EEF1FE", ink:"var(--navy)", blurb:"A real QOYN career path." };
}

// Career Interests: a fixed grid of all real career_roles, each independently
// toggleable — students may select as many as they like (up to all of them).
function aipRenderInterests(){
  const gridEl = document.getElementById("aipInterestGrid");
  if(!gridEl) return;
  gridEl.innerHTML = aipCareerRoles.map(r => {
    const selected = aipInterests.some(s => s.id == r.id);
    const meta = aipRoleMeta(r.role_key);
    return `
      <button type="button" class="interest-tile ${selected ? 'selected' : ''}" data-id="${r.id}" data-key="${escapeHtml(r.role_key)}" data-name="${escapeHtml(r.role_name)}">
        <span class="interest-tile-check" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
        <span class="interest-tile-icon" style="background:${meta.color};color:${meta.ink}">${meta.icon}</span>
        <div class="interest-tile-title">${escapeHtml(r.role_name)}</div>
        <div class="interest-tile-desc">${escapeHtml(meta.blurb)}</div>
      </button>
    `;
  }).join("");
  gridEl.querySelectorAll(".interest-tile").forEach(tile => tile.addEventListener("click", () => {
    const id = parseInt(tile.dataset.id);
    if(aipInterests.some(s => s.id == id)){
      aipInterests = aipInterests.filter(s => s.id != id);
    } else {
      aipInterests.push({ id, role_key: tile.dataset.key, role_name: tile.dataset.name });
    }
    aipRenderInterests();
  }));
}

function aipRenderStrengths(){
  document.getElementById("aipStrengthChips").innerHTML = aipStrengths.map(s => `
    <span class="aip-chip">${escapeHtml(s.skill_name)}<button type="button" data-id="${s.id}" class="aip-rm-strength">×</button></span>
  `).join("");
  document.querySelectorAll(".aip-rm-strength").forEach(b => b.addEventListener("click", () => {
    aipStrengths = aipStrengths.filter(s => s.id != b.dataset.id);
    aipRenderStrengths();
  }));
  aipRenderSkillsSummary();
}

// Read-only Skills & Strengths summary shown on the main page — adding/
// editing only happens inside the "Update Your Skills" Quick Action modal.
function aipRenderSkillsSummary(){
  const listEl = document.getElementById("skillsSummaryList");
  if(listEl){
    listEl.innerHTML = aipSkills.map(s => `
      <div class="skills-summary-row">
        <span class="skills-summary-name">${escapeHtml(s.skill_name)}</span>
        <span class="skills-summary-level">${escapeHtml(s.level)}</span>
      </div>
    `).join("") || `<p class="skills-summary-empty">No skills added yet.</p>`;
  }
  const strengthsWrap = document.getElementById("strengthsSummaryWrap");
  const strengthsEl = document.getElementById("skillsSummaryStrengths");
  if(strengthsEl) strengthsEl.innerHTML = aipStrengths.map(s => `<span class="aip-chip">${escapeHtml(s.skill_name)}</span>`).join("");
  if(strengthsWrap) strengthsWrap.style.display = aipStrengths.length ? "" : "none";
}

let aipStrengthSearchTimer = null;
document.getElementById("aipStrengthSearch")?.addEventListener("input", (e) => {
  clearTimeout(aipStrengthSearchTimer);
  const q = e.target.value.trim();
  const resultsEl = document.getElementById("aipStrengthResults");
  if(q.length < 2){ resultsEl.classList.remove("open"); return; }
  aipStrengthSearchTimer = setTimeout(async () => {
    const j = await apiGet(`skills_search.php?q=${encodeURIComponent(q)}`);
    const skills = (j.ok ? j.skills : []).filter(s => !aipStrengths.some(x => x.id == s.id));
    resultsEl.innerHTML = skills.slice(0, 12).map(s => `<div class="aip-search-result-item" data-id="${s.id}" data-name="${escapeHtml(s.skill_name)}">${escapeHtml(s.skill_name)}</div>`).join("") || `<div class="aip-search-result-item muted">No matches</div>`;
    resultsEl.classList.add("open");
    resultsEl.querySelectorAll(".aip-search-result-item[data-id]").forEach(item => item.addEventListener("click", () => {
      if(aipStrengths.length >= 5){ resultsEl.classList.remove("open"); return; }
      aipStrengths.push({ id: parseInt(item.dataset.id), skill_name: item.dataset.name });
      document.getElementById("aipStrengthSearch").value = "";
      resultsEl.classList.remove("open");
      aipRenderStrengths();
    }));
  }, 220);
});

function aipRenderSkills(){
  document.getElementById("aipSkillRows").innerHTML = aipSkills.map((s, i) => `
    <div class="aip-skill-row">
      <input type="text" value="${escapeHtml(s.skill_name)}" readonly>
      <select data-i="${i}" class="aip-skill-level">
        <option value="Beginner" ${s.level==='Beginner'?'selected':''}>Beginner</option>
        <option value="Intermediate" ${s.level==='Intermediate'?'selected':''}>Intermediate</option>
        <option value="Advanced" ${s.level==='Advanced'?'selected':''}>Advanced</option>
      </select>
      <button type="button" class="aip-remove aip-rm-skill" data-i="${i}">✕</button>
    </div>
  `).join("");
  document.querySelectorAll(".aip-skill-level").forEach(sel => sel.addEventListener("change", (e) => {
    aipSkills[parseInt(e.target.dataset.i)].level = e.target.value;
    aipRenderSkillsSummary();
  }));
  document.querySelectorAll(".aip-rm-skill").forEach(b => b.addEventListener("click", (e) => {
    aipSkills.splice(parseInt(e.target.dataset.i), 1);
    aipRenderSkills();
  }));
  aipRenderSkillsSummary();
}

let aipSkillSearchTimer = null;
document.getElementById("aipSkillSearch")?.addEventListener("input", (e) => {
  clearTimeout(aipSkillSearchTimer);
  const q = e.target.value.trim();
  const resultsEl = document.getElementById("aipSkillResults");
  if(q.length < 2){ resultsEl.classList.remove("open"); return; }
  aipSkillSearchTimer = setTimeout(async () => {
    const j = await apiGet(`skills_search.php?q=${encodeURIComponent(q)}`);
    const skills = (j.ok ? j.skills : []).filter(s => !aipSkills.some(x => x.id == s.id));
    let html = skills.slice(0, 12).map(s => `<div class="aip-search-result-item" data-id="${s.id}" data-name="${escapeHtml(s.skill_name)}">${escapeHtml(s.skill_name)}</div>`).join("");
    html += `<div class="aip-search-result-item" data-newname="${escapeHtml(q)}" style="color:var(--navy);font-weight:700">+ Add "${escapeHtml(q)}" as a new skill</div>`;
    resultsEl.innerHTML = html;
    resultsEl.classList.add("open");
    resultsEl.querySelectorAll(".aip-search-result-item[data-id]").forEach(item => item.addEventListener("click", () => {
      aipSkills.push({ id: parseInt(item.dataset.id), skill_name: item.dataset.name, level: "Beginner" });
      document.getElementById("aipSkillSearch").value = "";
      resultsEl.classList.remove("open");
      aipRenderSkills();
    }));
    const newItem = resultsEl.querySelector("[data-newname]");
    if(newItem) newItem.addEventListener("click", () => {
      aipSkills.push({ id: null, skill_name: newItem.dataset.newname, level: "Beginner" });
      document.getElementById("aipSkillSearch").value = "";
      resultsEl.classList.remove("open");
      aipRenderSkills();
    });
  }, 220);
});

document.addEventListener("click", (e) => {
  if(!e.target.closest("#aipStrengthSearch") && !e.target.closest("#aipStrengthResults")) document.getElementById("aipStrengthResults")?.classList.remove("open");
  if(!e.target.closest("#aipSkillSearch") && !e.target.closest("#aipSkillResults")) document.getElementById("aipSkillResults")?.classList.remove("open");
});

// "Add Skill" button (and Enter in the search field): adds the top search
// match if the dropdown is open, otherwise adds the typed text as a new
// skill — same two code paths the dropdown items already use above, just
// reachable without opening the dropdown first.
function aipAddTypedSkill(){
  const input = document.getElementById("aipSkillSearch");
  const resultsEl = document.getElementById("aipSkillResults");
  const q = (input?.value || "").trim();
  if(!q) return;
  const topMatch = resultsEl?.querySelector(".aip-search-result-item[data-id]");
  if(resultsEl?.classList.contains("open") && topMatch){
    aipSkills.push({ id: parseInt(topMatch.dataset.id), skill_name: topMatch.dataset.name, level: "Beginner" });
  } else {
    aipSkills.push({ id: null, skill_name: q, level: "Beginner" });
  }
  input.value = "";
  resultsEl?.classList.remove("open");
  aipRenderSkills();
}
document.getElementById("aipAddSkillBtn")?.addEventListener("click", aipAddTypedSkill);
document.getElementById("aipSkillSearch")?.addEventListener("keydown", (e) => {
  if(e.key === "Enter"){ e.preventDefault(); aipAddTypedSkill(); }
});

/* Each project/experience/course/certificate item carries a UI-only
 * `_open` flag (edit mode vs. compact summary). It is never sent to the
 * backend by name — the save payload below only reads the named fields
 * (title/description/... ) it already read before this redesign. */

function aipRenderProjects(){
  document.getElementById("aipProjectRows").innerHTML = aipProjects.map((p, i) => {
    if(p._open){
      return `
      <div class="aip-entry-card">
        <button type="button" class="aip-remove aip-rm-project" data-i="${i}" title="Delete">✕</button>
        <label class="aiprofile-label">Project name</label>
        <input type="text" class="aip-proj-title" data-i="${i}" value="${escapeHtml(p.title)}" placeholder="e.g. Smart Traffic System">
        <label class="aiprofile-label" style="margin-top:10px">Description</label>
        <textarea class="aip-proj-desc" data-i="${i}" rows="3" style="resize:vertical">${escapeHtml(p.description)}</textarea>
        <label class="aiprofile-label" style="margin-top:10px">Technologies (comma-separated)</label>
        <input type="text" class="aip-proj-tech" data-i="${i}" value="${escapeHtml(p.technologies_text)}" placeholder="Python, YOLO, OpenCV">
        <button type="button" class="btn ghost small-btn aip-done-project" data-i="${i}" style="margin-top:10px">Done</button>
      </div>`;
    }
    const techTags = (p.technologies_text||"").split(",").map(t=>t.trim()).filter(Boolean);
    return `
      <div class="aip-compact-item">
        <div class="aip-compact-main">
          <div class="aip-compact-title">${escapeHtml(p.title || "Untitled project")}</div>
          ${p.description ? `<div class="aip-compact-sub">${escapeHtml(p.description)}</div>` : ""}
          ${techTags.length ? `<div class="aip-compact-tags">${techTags.map(t=>`<span class="aip-compact-tag">${escapeHtml(t)}</span>`).join("")}</div>` : ""}
        </div>
        <div class="aip-compact-actions">
          <button type="button" class="aip-icon-btn edit aip-edit-project" data-i="${i}" title="Edit">✎</button>
          <button type="button" class="aip-icon-btn delete aip-rm-project" data-i="${i}" title="Delete">✕</button>
        </div>
      </div>`;
  }).join("") || `<p class="muted" style="font-size:13px">No projects yet.</p>`;

  document.querySelectorAll(".aip-rm-project").forEach(b => b.addEventListener("click", (e) => { aipProjects.splice(parseInt(e.target.dataset.i),1); aipRenderProjects(); }));
  document.querySelectorAll(".aip-edit-project").forEach(b => b.addEventListener("click", (e) => { aipProjects[e.target.dataset.i]._open = true; aipRenderProjects(); }));
  document.querySelectorAll(".aip-done-project").forEach(b => b.addEventListener("click", (e) => { aipProjects[e.target.dataset.i]._open = false; aipRenderProjects(); }));
  document.querySelectorAll(".aip-proj-title").forEach(el => el.addEventListener("input", e => aipProjects[e.target.dataset.i].title = e.target.value));
  document.querySelectorAll(".aip-proj-desc").forEach(el => el.addEventListener("input", e => aipProjects[e.target.dataset.i].description = e.target.value));
  document.querySelectorAll(".aip-proj-tech").forEach(el => el.addEventListener("input", e => aipProjects[e.target.dataset.i].technologies_text = e.target.value));
}
document.getElementById("aipAddProject")?.addEventListener("click", () => { aipProjects.push({ title:"", description:"", technologies_text:"", _open:true }); aipRenderProjects(); });

function aipRenderExperiences(){
  document.getElementById("aipExperienceRows").innerHTML = aipExperiences.map((x, i) => {
    if(x._open){
      return `
      <div class="aip-entry-card">
        <button type="button" class="aip-remove aip-rm-exp" data-i="${i}" title="Delete">✕</button>
        <div class="flat-inline">
          <div>
            <label class="aiprofile-label">Type</label>
            <select class="aip-exp-type" data-i="${i}">
              <option value="internship" ${x.type==='internship'?'selected':''}>Internship</option>
              <option value="employment" ${x.type==='employment'?'selected':''}>Employment</option>
              <option value="volunteer" ${x.type==='volunteer'?'selected':''}>Volunteer</option>
            </select>
          </div>
          <div>
            <label class="aiprofile-label">Job / role</label>
            <input type="text" class="aip-exp-role" data-i="${i}" value="${escapeHtml(x.role_title)}">
          </div>
          <div>
            <label class="aiprofile-label">Organization (optional)</label>
            <input type="text" class="aip-exp-org" data-i="${i}" value="${escapeHtml(x.organization)}">
          </div>
        </div>
        <div class="flat-inline" style="margin-top:10px">
          <div>
            <label class="aiprofile-label">Start date</label>
            <input type="date" class="aip-exp-start" data-i="${i}" value="${escapeHtml(x.start_at)}">
          </div>
          <div>
            <label class="aiprofile-label">End date (blank if current)</label>
            <input type="date" class="aip-exp-end" data-i="${i}" value="${escapeHtml(x.end_at)}">
          </div>
        </div>
        <label class="aiprofile-label" style="margin-top:10px">Description</label>
        <textarea class="aip-exp-desc" data-i="${i}" rows="3" style="resize:vertical">${escapeHtml(x.description)}</textarea>
        <button type="button" class="btn ghost small-btn aip-done-exp" data-i="${i}" style="margin-top:10px">Done</button>
      </div>`;
    }
    const sub = [x.organization, x.start_at].filter(Boolean).join(" · ");
    return `
      <div class="aip-compact-item">
        <div class="aip-compact-main">
          <div class="aip-compact-title">${escapeHtml(x.role_title || "Untitled role")}${x.type ? ` <span class="muted" style="font-weight:600">(${escapeHtml(x.type)})</span>` : ""}</div>
          ${sub ? `<div class="aip-compact-sub">${escapeHtml(sub)}</div>` : ""}
        </div>
        <div class="aip-compact-actions">
          <button type="button" class="aip-icon-btn edit aip-edit-exp" data-i="${i}" title="Edit">✎</button>
          <button type="button" class="aip-icon-btn delete aip-rm-exp" data-i="${i}" title="Delete">✕</button>
        </div>
      </div>`;
  }).join("") || `<p class="muted" style="font-size:13px">No experience added — that's fine, it's optional.</p>`;

  document.querySelectorAll(".aip-rm-exp").forEach(b => b.addEventListener("click", (e) => { aipExperiences.splice(parseInt(e.target.dataset.i),1); aipHasExperience = aipExperiences.length > 0; aipRenderExperiences(); }));
  document.querySelectorAll(".aip-edit-exp").forEach(b => b.addEventListener("click", (e) => { aipExperiences[e.target.dataset.i]._open = true; aipRenderExperiences(); }));
  document.querySelectorAll(".aip-done-exp").forEach(b => b.addEventListener("click", (e) => { aipExperiences[e.target.dataset.i]._open = false; aipRenderExperiences(); }));
  document.querySelectorAll(".aip-exp-type").forEach(el => el.addEventListener("change", e => aipExperiences[e.target.dataset.i].type = e.target.value));
  document.querySelectorAll(".aip-exp-role").forEach(el => el.addEventListener("input", e => aipExperiences[e.target.dataset.i].role_title = e.target.value));
  document.querySelectorAll(".aip-exp-org").forEach(el => el.addEventListener("input", e => aipExperiences[e.target.dataset.i].organization = e.target.value));
  document.querySelectorAll(".aip-exp-start").forEach(el => el.addEventListener("input", e => aipExperiences[e.target.dataset.i].start_at = e.target.value));
  document.querySelectorAll(".aip-exp-end").forEach(el => el.addEventListener("input", e => aipExperiences[e.target.dataset.i].end_at = e.target.value));
  document.querySelectorAll(".aip-exp-desc").forEach(el => el.addEventListener("input", e => aipExperiences[e.target.dataset.i].description = e.target.value));
}
document.getElementById("aipAddExperience")?.addEventListener("click", () => {
  aipHasExperience = true;
  aipExperiences.push({ type:"employment", organization:"", role_title:"", start_at:"", end_at:"", description:"", _open:true });
  aipRenderExperiences();
});

function aipRenderCourses(){
  document.getElementById("aipCourseRows").innerHTML = aipCourses.map((c, i) => {
    if(c._open){
      return `
      <div class="aip-entry-card">
        <button type="button" class="aip-remove aip-rm-course" data-i="${i}" title="Delete">✕</button>
        <div class="flat-inline">
          <div><label class="aiprofile-label">Course name</label><input type="text" class="aip-course-title" data-i="${i}" value="${escapeHtml(c.title)}"></div>
          <div><label class="aiprofile-label">Provider (optional)</label><input type="text" class="aip-course-provider" data-i="${i}" value="${escapeHtml(c.provider)}"></div>
          <div><label class="aiprofile-label">Completion date (optional)</label><input type="date" class="aip-course-date" data-i="${i}" value="${escapeHtml(c.completed_at)}"></div>
        </div>
        <button type="button" class="btn ghost small-btn aip-done-course" data-i="${i}" style="margin-top:10px">Done</button>
      </div>`;
    }
    const sub = [c.provider, c.completed_at].filter(Boolean).join(" · ");
    return `
      <div class="aip-compact-item">
        <div class="aip-compact-main">
          <div class="aip-compact-title">${escapeHtml(c.title || "Untitled course")}</div>
          ${sub ? `<div class="aip-compact-sub">${escapeHtml(sub)}</div>` : ""}
        </div>
        <div class="aip-compact-actions">
          <button type="button" class="aip-icon-btn edit aip-edit-course" data-i="${i}" title="Edit">✎</button>
          <button type="button" class="aip-icon-btn delete aip-rm-course" data-i="${i}" title="Delete">✕</button>
        </div>
      </div>`;
  }).join("") || `<p class="muted" style="font-size:13px">No courses added yet.</p>`;

  document.querySelectorAll(".aip-rm-course").forEach(b => b.addEventListener("click", (e) => { aipCourses.splice(parseInt(e.target.dataset.i),1); aipRenderCourses(); }));
  document.querySelectorAll(".aip-edit-course").forEach(b => b.addEventListener("click", (e) => { aipCourses[e.target.dataset.i]._open = true; aipRenderCourses(); }));
  document.querySelectorAll(".aip-done-course").forEach(b => b.addEventListener("click", (e) => { aipCourses[e.target.dataset.i]._open = false; aipRenderCourses(); }));
  document.querySelectorAll(".aip-course-title").forEach(el => el.addEventListener("input", e => aipCourses[e.target.dataset.i].title = e.target.value));
  document.querySelectorAll(".aip-course-provider").forEach(el => el.addEventListener("input", e => aipCourses[e.target.dataset.i].provider = e.target.value));
  document.querySelectorAll(".aip-course-date").forEach(el => el.addEventListener("input", e => aipCourses[e.target.dataset.i].completed_at = e.target.value));
}
document.getElementById("aipAddCourse")?.addEventListener("click", () => { aipCourses.push({ title:"", provider:"", completed_at:"", _open:true }); aipRenderCourses(); });

function aipRenderCerts(){
  document.getElementById("aipCertRows").innerHTML = aipCerts.map((c, i) => {
    if(c._open){
      return `
      <div class="aip-entry-card">
        <button type="button" class="aip-remove aip-rm-cert" data-i="${i}" title="Delete">✕</button>
        <div class="flat-inline">
          <div><label class="aiprofile-label">Certificate name</label><input type="text" class="aip-cert-name" data-i="${i}" value="${escapeHtml(c.name)}"></div>
          <div><label class="aiprofile-label">Provider</label><input type="text" class="aip-cert-provider" data-i="${i}" value="${escapeHtml(c.provider)}"></div>
          <div><label class="aiprofile-label">Year (optional)</label><input type="date" class="aip-cert-date" data-i="${i}" value="${escapeHtml(c.issued_at)}"></div>
        </div>
        <button type="button" class="btn ghost small-btn aip-done-cert" data-i="${i}" style="margin-top:10px">Done</button>
      </div>`;
    }
    const sub = [c.provider, c.issued_at].filter(Boolean).join(" · ");
    return `
      <div class="aip-compact-item">
        <div class="aip-compact-main">
          <div class="aip-compact-title">${escapeHtml(c.name || "Untitled certificate")}</div>
          ${sub ? `<div class="aip-compact-sub">${escapeHtml(sub)}</div>` : ""}
        </div>
        <div class="aip-compact-actions">
          <button type="button" class="aip-icon-btn edit aip-edit-cert" data-i="${i}" title="Edit">✎</button>
          <button type="button" class="aip-icon-btn delete aip-rm-cert" data-i="${i}" title="Delete">✕</button>
        </div>
      </div>`;
  }).join("") || `<p class="muted" style="font-size:13px">No certificates added yet.</p>`;

  document.querySelectorAll(".aip-rm-cert").forEach(b => b.addEventListener("click", (e) => { aipCerts.splice(parseInt(e.target.dataset.i),1); aipRenderCerts(); }));
  document.querySelectorAll(".aip-edit-cert").forEach(b => b.addEventListener("click", (e) => { aipCerts[e.target.dataset.i]._open = true; aipRenderCerts(); }));
  document.querySelectorAll(".aip-done-cert").forEach(b => b.addEventListener("click", (e) => { aipCerts[e.target.dataset.i]._open = false; aipRenderCerts(); }));
  document.querySelectorAll(".aip-cert-name").forEach(el => el.addEventListener("input", e => aipCerts[e.target.dataset.i].name = e.target.value));
  document.querySelectorAll(".aip-cert-provider").forEach(el => el.addEventListener("input", e => aipCerts[e.target.dataset.i].provider = e.target.value));
  document.querySelectorAll(".aip-cert-date").forEach(el => el.addEventListener("input", e => aipCerts[e.target.dataset.i].issued_at = e.target.value));
}
document.getElementById("aipAddCert")?.addEventListener("click", () => { aipCerts.push({ name:"", provider:"", issued_at:"", _open:true }); aipRenderCerts(); });

async function aipInit(){
  const j = await apiGet("student_profile_get.php");
  if(!j.ok) return;
  aipCareerRoles = j.career_roles || [];

  const p = j.profile || {};
  if(p.intake){
    aipStatus = p.intake.status || "student";
    document.querySelectorAll("#aipStatusToggle .toggle-chip").forEach(b => b.classList.toggle("active", b.dataset.value === aipStatus));
    document.getElementById("aipStudyYearWrap").style.display = (aipStatus === "student") ? "" : "none";
    if(p.intake.study_year) document.getElementById("aipStudyYear").value = p.intake.study_year;
    if(p.intake.gpa_value) document.getElementById("aipGpaValue").value = p.intake.gpa_value;
    if(p.intake.gpa_scale) document.getElementById("aipGpaScale").value = p.intake.gpa_scale;
  }
  aipInterests = (p.interests || []).map(r => ({ id: r.role_id, role_key: r.role_key, role_name: r.role_name }));
  aipStrengths = (p.strengths || []).map(s => ({ id: s.skill_id, skill_name: s.skill_name }));
  aipSkills = (p.skills || []).map(s => ({ id: s.skill_id, skill_name: s.skill_name, level: s.self_reported_level || "Beginner" }));
  aipProjects = (p.projects || []).map(pr => ({ title: pr.title, description: pr.description || "", technologies_text: pr.technologies_text || "" }));
  aipCourses = (p.courses || []).map(c => ({ title: c.title, provider: c.provider || "", completed_at: c.completed_at || "" }));
  aipCerts = (p.certificates || []).map(c => ({ name: c.name, provider: c.provider || "", issued_at: c.issued_at || "" }));
  aipExperiences = (p.experiences || []).map(x => ({ type: x.type, organization: x.organization, role_title: x.role_title, start_at: x.start_at, end_at: x.end_at || "", description: x.description || "" }));
  aipHasExperience = aipExperiences.length > 0;

  aipRenderInterests();
  aipRenderStrengths();
  aipRenderSkills();
  aipRenderProjects();
  aipRenderExperiences();
  aipRenderCourses();
  aipRenderCerts();

  // Existing-results check: reuses the same read-only endpoint the results
  // page itself calls (student_recommendations_get.php) — no new backend,
  // no re-running the analysis pipeline just to know whether one exists.
  try {
    const r = await apiGet("student_recommendations_get.php");
    aipHasExistingResults = !!(r.ok && Array.isArray(r.recommendations) && r.recommendations.length);
    aipLastAnalyzedAt = aipHasExistingResults ? (r.recommendations[0].updated_at || null) : null;
    aipRecommendation = aipHasExistingResults ? r.recommendations[0] : null;
  } catch(e) {
    aipHasExistingResults = false;
    aipLastAnalyzedAt = null;
    aipRecommendation = null;
  }
  aipUpdateAnalyzeButtonState();
  renderProfileSummary();
}
aipInit();

// Requirement: before a real recommendation exists, the AI Career
// Recommendation card must say exactly "Analyze your profile to see your
// best path" — once student_recommendations_get.php returns a top result,
// show it (role_name + fit label) instead.
function aipRenderRecommendation(){
  const emptyEl = document.getElementById("recoEmptyText");
  const boxEl = document.getElementById("recoResultBox");
  if(!emptyEl || !boxEl) return;
  if(aipRecommendation){
    emptyEl.style.display = "none";
    boxEl.style.display = "flex";
    const nameEl = document.getElementById("recoRoleName");
    const badgeEl = document.getElementById("recoBadge");
    if(nameEl) nameEl.textContent = aipRecommendation.role_name || "—";
    if(badgeEl) badgeEl.textContent = aipRecommendation.fit_label || "Best Match";
  } else {
    emptyEl.textContent = "Analyze your profile to see your best path";
    emptyEl.style.display = "block";
    boxEl.style.display = "none";
  }
}

function aipUpdateAnalyzeButtonState(){
  const btn = document.getElementById("aipAnalyzeBtn");
  const reBtn = document.getElementById("aipReanalyzeBtn");
  const lastEl = document.getElementById("aipLastAnalyzed");
  if(!btn || !reBtn) return;
  aipRenderRecommendation();
  if(aipHasExistingResults){
    btn.textContent = "View AI Results";
    reBtn.style.display = "";
    if(lastEl && aipLastAnalyzedAt){
      lastEl.textContent = "Last analyzed: " + aipLastAnalyzedAt.replace("T", " ").slice(0, 16);
      lastEl.style.display = "";
    }
  } else {
    btn.textContent = "Analyze My Profile";
    reBtn.style.display = "none";
    if(lastEl) lastEl.style.display = "none";
  }
}

// ---- Profile Summary (read-only display card) ----
function renderProfileSummary(){
  const majorEl = document.getElementById("summaryMajor");
  const yearEl = document.getElementById("summaryStudyYear");
  const gpaEl = document.getElementById("summaryGpa");
  const statusEl = document.getElementById("summaryStatus");
  if(majorEl){
    const majorSelect = document.getElementById("majorInput");
    const majorText = majorSelect?.selectedOptions?.[0]?.textContent?.trim();
    majorEl.textContent = (majorText && majorSelect.value) ? majorText : "Not set yet";
  }
  if(statusEl) statusEl.textContent = aipStatus === "graduate" ? "Graduate" : "Student";
  if(yearEl){
    const y = document.getElementById("aipStudyYear")?.value;
    yearEl.textContent = (aipStatus === "student" && y) ? (y + (["1","2","3"].includes(y) ? ["st","nd","rd"]["123".indexOf(y)] : "th") + " Year") : "—";
  }
  if(gpaEl){
    const v = document.getElementById("aipGpaValue")?.value;
    const s = document.getElementById("aipGpaScale")?.value || "4.00";
    gpaEl.textContent = v ? (parseFloat(v).toFixed(2) + " / " + parseFloat(s).toFixed(2)) : "—";
  }
}
function aipSetAcademicPanelOpen(open){
  const panel = document.getElementById("profileSummaryEditPanel");
  const toggle = document.getElementById("profileSummaryEditToggle");
  if(!panel) return;
  panel.classList.toggle("open", open);
  if(toggle){
    toggle.setAttribute("aria-expanded", open ? "true" : "false");
    toggle.textContent = open ? "Hide academic details" : "Edit academic details";
  }
}
document.getElementById("profileSummaryEditToggle")?.addEventListener("click", () => {
  aipSetAcademicPanelOpen(!document.getElementById("profileSummaryEditPanel").classList.contains("open"));
});

function aipClearErrors(){
  document.querySelectorAll(".aiprofile-error").forEach(el => el.textContent = "");
}
// Academic fields' errors render inside the collapsed "Edit academic
// details" panel, so open it and bring the first offending field into view.
const AIP_ACADEMIC_FIELD_INPUTS = { study_year:"aipStudyYear", major_text:"majorInput", gpa_value:"aipGpaValue", gpa_scale:"aipGpaScale" };
function aipShowErrors(fields){
  aipClearErrors();
  Object.keys(fields || {}).forEach(k => {
    const target = AIP_ACADEMIC_FIELD_INPUTS[k] ? "academic" : k;
    const el = document.getElementById("aipErr_" + target);
    if(el) el.textContent = fields[k];
  });
  const academicKey = Object.keys(AIP_ACADEMIC_FIELD_INPUTS).find(k => fields && fields[k]);
  if(academicKey){
    aipSetAcademicPanelOpen(true);
    const input = document.getElementById(AIP_ACADEMIC_FIELD_INPUTS[academicKey]);
    if(input){
      input.scrollIntoView({ behavior:"smooth", block:"center" });
      input.focus({ preventScroll:true });
    }
  }
}

// Builds the wizard-wide payload — single source of truth for every save
// on this page ("Save Skills" sends just its skills/strengths slice).
function aipBuildProfilePayload(){
  // Major comes from the existing "Choose Your Major" section above — reused, not duplicated.
  // The "Choose your Major" placeholder has value "" — send "" for it so the
  // backend's required-major check rejects it instead of accepting the label.
  const majorSelect = document.getElementById("majorInput");
  const majorText = majorSelect?.value ? (majorSelect.selectedOptions?.[0]?.textContent || majorSelect.value).trim() : "";

  return {
    status: aipStatus,
    study_year: aipStatus === "student" ? (document.getElementById("aipStudyYear").value || null) : null,
    major_text: majorText,
    gpa_value: document.getElementById("aipGpaValue").value || null,
    gpa_scale: document.getElementById("aipGpaScale").value || 4.00,
    goal_context: "",
    interests: aipInterests.map(r => r.id),
    strengths: aipStrengths.map(s => ({ id: s.id })),
    skills: aipSkills.map(s => s.id ? { id: s.id, level: s.level } : { name: s.skill_name, level: s.level }),
    projects: aipProjects.filter(p => p.title.trim() !== ""),
    courses: aipCourses.filter(c => c.title.trim() !== ""),
    certificates: aipCerts.filter(c => c.name.trim() !== ""),
    has_experience: aipHasExperience,
    experiences: aipHasExperience ? aipExperiences : [],
  };
}

// Persists the whole wizard payload via student_profile_save.php. Used only
// by the Analyze/Re-analyze flow; the Quick Action modals save just their
// own section (skills-only / section endpoints).
async function aipSaveProfileOnly(){
  aipClearErrors();
  return apiPostJson("student_profile_save.php", aipBuildProfilePayload());
}

document.getElementById("aipSaveSkillsBtn")?.addEventListener("click", async () => {
  const btn = document.getElementById("aipSaveSkillsBtn");
  const statusEl = document.getElementById("aipSaveSkillsStatus");
  btn.disabled = true;
  statusEl.textContent = "Saving...";

  // Skills-only save: the full-profile endpoint would reject this when the
  // rest of the wizard (study year, interests, ...) isn't filled in yet.
  aipClearErrors();
  const fullPayload = aipBuildProfilePayload();
  const saveRes = await apiPostJson("student_profile_skills_save.php", {
    skills: fullPayload.skills,
    strengths: fullPayload.strengths,
  });

  btn.disabled = false;
  if(!saveRes.ok){
    if(saveRes.error === "VALIDATION_FAILED"){
      aipShowErrors(saveRes.fields);
      statusEl.textContent = "Please fix the highlighted fields.";
    } else {
      statusEl.textContent = "Something went wrong saving your skills. Please try again.";
    }
    return;
  }
  statusEl.textContent = "";
  renderProfileSummary();
  qaCloseModal("qaModalSkills");
});

async function aipRunAnalyze(statusElId){
  const statusEl = document.getElementById(statusElId || "aipStatus");
  const btns = [document.getElementById("aipAnalyzeBtn"), document.getElementById("aipReanalyzeBtn"), document.getElementById("qaReanalyzeConfirmBtn")].filter(Boolean);

  btns.forEach(b => b.disabled = true);
  statusEl.textContent = "Saving your profile...";

  const saveRes = await aipSaveProfileOnly();
  if(!saveRes.ok){
    btns.forEach(b => b.disabled = false);
    if(saveRes.error === "VALIDATION_FAILED"){
      aipShowErrors(saveRes.fields);
      statusEl.textContent = "Please fix the highlighted fields.";
    } else {
      statusEl.textContent = "Something went wrong saving your profile. Please try again.";
    }
    return;
  }

  statusEl.textContent = "Analyzing your profile — this can take up to a minute...";
  const analyzeRes = await apiPostJson("student_recommendations_analyze.php", {});

  if(!analyzeRes.ok){
    btns.forEach(b => b.disabled = false);
    statusEl.textContent = "Analysis failed (" + (analyzeRes.stage || "unknown stage") + "). Please try again.";
    return;
  }

  window.location.href = "student_ai_results.php";
}

// Primary button: if a result already exists, this just opens it — it does
// NOT re-run the (Gemini-calling) pipeline. Re-analyzing is an explicit,
// separate secondary action ("Re-analyze Profile").
document.getElementById("aipAnalyzeBtn")?.addEventListener("click", () => {
  if(aipHasExistingResults){
    window.location.href = "student_ai_results.php";
  } else {
    aipRunAnalyze();
  }
});
document.getElementById("aipReanalyzeBtn")?.addEventListener("click", () => aipRunAnalyze());

// ---- Quick Actions: the only way to add/edit skills, projects, experience,
// courses and certificates. Each opens its own centered modal (hidden until
// clicked); Save persists only that modal's section and
// closes the modal; Cancel/X restores the pre-open state without saving. ----
function aipDeepClone(x){ return JSON.parse(JSON.stringify(x)); }
function qaOpenModal(id){
  const m = document.getElementById(id);
  if(!m) return;
  m.classList.add("open");
  m.setAttribute("aria-hidden", "false");
}
function qaCloseModal(id){
  const m = document.getElementById(id);
  if(!m) return;
  m.classList.remove("open");
  m.setAttribute("aria-hidden", "true");
}

let qaSkillsSnapshot = null, qaProjectSnapshot = null, qaExperienceSnapshot = null,
    qaCourseSnapshot = null, qaCertSnapshot = null;

document.getElementById("qaUpdateSkills")?.addEventListener("click", () => {
  qaSkillsSnapshot = { skills: aipDeepClone(aipSkills), strengths: aipDeepClone(aipStrengths) };
  qaOpenModal("qaModalSkills");
  setTimeout(() => document.getElementById("aipSkillSearch")?.focus(), 50);
});
function qaCancelSkills(){
  if(qaSkillsSnapshot){
    aipSkills = qaSkillsSnapshot.skills;
    aipStrengths = qaSkillsSnapshot.strengths;
    aipRenderSkills();
    aipRenderStrengths();
  }
  const statusEl = document.getElementById("aipSaveSkillsStatus");
  if(statusEl) statusEl.textContent = "";
  qaCloseModal("qaModalSkills");
}
document.getElementById("qaModalSkillsCancel")?.addEventListener("click", qaCancelSkills);
document.getElementById("qaModalSkillsClose")?.addEventListener("click", qaCancelSkills);

document.getElementById("qaAddProject")?.addEventListener("click", () => {
  qaProjectSnapshot = aipDeepClone(aipProjects);
  document.getElementById("aipAddProject")?.click();
  qaOpenModal("qaModalProject");
});
function qaCancelProject(){
  if(qaProjectSnapshot){ aipProjects = qaProjectSnapshot; aipRenderProjects(); }
  const statusEl = document.getElementById("qaProjectSaveStatus");
  if(statusEl) statusEl.textContent = "";
  qaCloseModal("qaModalProject");
}
document.getElementById("qaModalProjectCancel")?.addEventListener("click", qaCancelProject);
document.getElementById("qaModalProjectClose")?.addEventListener("click", qaCancelProject);

document.getElementById("qaAddExperience")?.addEventListener("click", () => {
  qaExperienceSnapshot = { list: aipDeepClone(aipExperiences), has: aipHasExperience };
  document.getElementById("aipAddExperience")?.click();
  qaOpenModal("qaModalExperience");
});
function qaCancelExperience(){
  if(qaExperienceSnapshot){
    aipExperiences = qaExperienceSnapshot.list;
    aipHasExperience = qaExperienceSnapshot.has;
    aipRenderExperiences();
  }
  const statusEl = document.getElementById("qaExperienceSaveStatus");
  if(statusEl) statusEl.textContent = "";
  qaCloseModal("qaModalExperience");
}
document.getElementById("qaModalExperienceCancel")?.addEventListener("click", qaCancelExperience);
document.getElementById("qaModalExperienceClose")?.addEventListener("click", qaCancelExperience);

document.getElementById("qaAddCourse")?.addEventListener("click", () => {
  qaCourseSnapshot = aipDeepClone(aipCourses);
  document.getElementById("aipAddCourse")?.click();
  qaOpenModal("qaModalCourse");
});
function qaCancelCourse(){
  if(qaCourseSnapshot){ aipCourses = qaCourseSnapshot; aipRenderCourses(); }
  const statusEl = document.getElementById("qaCourseSaveStatus");
  if(statusEl) statusEl.textContent = "";
  qaCloseModal("qaModalCourse");
}
document.getElementById("qaModalCourseCancel")?.addEventListener("click", qaCancelCourse);
document.getElementById("qaModalCourseClose")?.addEventListener("click", qaCancelCourse);

document.getElementById("qaAddCertificate")?.addEventListener("click", () => {
  qaCertSnapshot = aipDeepClone(aipCerts);
  document.getElementById("aipAddCert")?.click();
  qaOpenModal("qaModalCertificate");
});
function qaCancelCert(){
  if(qaCertSnapshot){ aipCerts = qaCertSnapshot; aipRenderCerts(); }
  const statusEl = document.getElementById("qaCertificateSaveStatus");
  if(statusEl) statusEl.textContent = "";
  qaCloseModal("qaModalCertificate");
}
document.getElementById("qaModalCertificateCancel")?.addEventListener("click", qaCancelCert);
document.getElementById("qaModalCertificateClose")?.addEventListener("click", qaCancelCert);

document.getElementById("qaReanalyze")?.addEventListener("click", () => {
  const statusEl = document.getElementById("qaReanalyzeStatus");
  if(statusEl) statusEl.textContent = "";
  qaOpenModal("qaModalReanalyze");
});
document.getElementById("qaModalReanalyzeCancel")?.addEventListener("click", () => qaCloseModal("qaModalReanalyze"));
document.getElementById("qaModalReanalyzeClose")?.addEventListener("click", () => qaCloseModal("qaModalReanalyze"));
document.getElementById("qaReanalyzeConfirmBtn")?.addEventListener("click", () => aipRunAnalyze("qaReanalyzeStatus"));

// Save buttons for the Project/Experience/Course/Certificate modals: each
// persists ONLY its own section via student_profile_section_save.php, so it
// doesn't require the rest of the profile (study year, interests, ...).
// The section slice comes from aipBuildProfilePayload() — same data the
// full Analyze/Re-analyze save sends.
async function qaSaveAndClose(modalId, btnId, statusId, section, fields){
  const btn = document.getElementById(btnId);
  const statusEl = document.getElementById(statusId);
  btn.disabled = true;
  if(statusEl) statusEl.textContent = "Saving...";

  aipClearErrors();
  const fullPayload = aipBuildProfilePayload();
  const body = { section };
  fields.forEach(f => body[f] = fullPayload[f]);
  const res = await apiPostJson("student_profile_section_save.php", body);

  btn.disabled = false;
  if(!res.ok){
    if(res.error === "VALIDATION_FAILED"){
      aipShowErrors(res.fields);
      if(statusEl) statusEl.textContent = "Please fix the highlighted fields.";
    } else if(statusEl){
      statusEl.textContent = "Something went wrong. Please try again.";
    }
    return;
  }
  if(statusEl) statusEl.textContent = "";
  renderProfileSummary();
  qaCloseModal(modalId);
}
document.getElementById("qaProjectSaveBtn")?.addEventListener("click", () => qaSaveAndClose("qaModalProject", "qaProjectSaveBtn", "qaProjectSaveStatus", "projects", ["projects"]));
// Opening this modal auto-adds a blank row; drop completely empty rows
// before saving (like blank projects/courses/certificates are dropped) so
// an untouched row isn't sent and rejected. Partially filled rows are kept
// and validated normally.
function aipIsBlankExperience(x){
  return ["organization", "role_title", "start_at", "end_at", "description"].every(k => String(x[k] || "").trim() === "");
}
document.getElementById("qaExperienceSaveBtn")?.addEventListener("click", () => {
  aipExperiences = aipExperiences.filter(x => !aipIsBlankExperience(x));
  aipHasExperience = aipExperiences.length > 0;
  aipRenderExperiences();
  qaSaveAndClose("qaModalExperience", "qaExperienceSaveBtn", "qaExperienceSaveStatus", "experiences", ["has_experience", "experiences"]);
});
document.getElementById("qaCourseSaveBtn")?.addEventListener("click", () => qaSaveAndClose("qaModalCourse", "qaCourseSaveBtn", "qaCourseSaveStatus", "courses", ["courses"]));
document.getElementById("qaCertificateSaveBtn")?.addEventListener("click", () => qaSaveAndClose("qaModalCertificate", "qaCertificateSaveBtn", "qaCertificateSaveStatus", "certificates", ["certificates"]));

// Clicking the dimmed backdrop cancels/closes, matching the existing discovery modal's pattern.
[["qaModalSkills", qaCancelSkills], ["qaModalProject", qaCancelProject], ["qaModalExperience", qaCancelExperience],
 ["qaModalCourse", qaCancelCourse], ["qaModalCertificate", qaCancelCert],
 ["qaModalReanalyze", () => qaCloseModal("qaModalReanalyze")]].forEach(([id, fn]) => {
  document.getElementById(id)?.addEventListener("click", (e) => { if(e.target.id === id) fn(); });
});
</script>

<script>
document.getElementById("logoutBtn")?.addEventListener("click", async function(e){
  e.preventDefault();

  try {
    await fetch("/utbn-backend/api/logout.php", {
      method: "POST",
      credentials: "include",
      headers: {
        "X-CSRF-Token": localStorage.getItem("csrf_token") || ""
      }
    });
  } catch (err) {}

  localStorage.removeItem("csrf_token");
  window.location.href = "login.html";
});
</script>
</body>
</html>

