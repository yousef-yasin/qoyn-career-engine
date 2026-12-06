<?php
require_once __DIR__ . "/../utbn-backend/api/session_bootstrap.php";

if (
  !isset($_SESSION["user_id"]) ||
  !isset($_SESSION["role"]) ||
  $_SESSION["role"] !== "student"
) {
  header("Location: login.html");
  exit;
}
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
  <meta charset="UTF-8">
  <title data-i18n="settings_page_title">QOYN | Settings</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <script src="assets/js/i18n.js"></script>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800;900&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

  <style>
    :root{
      --navy:#0A2E5D;
      --navy-2:#082754;
      --yellow:#FFC24A;
      --yellow-2:#FFD875;
      --yellow-soft:#FFF4DF;
      --amber-text:#8A5A00;
      --bg:#F6F7F9;
      --card:#ffffff;
      --text:#0A1938;
      --muted:#6D7890;
      --line:#E8ECF3;
      --danger:#B00020;
      --danger-bg:#FDEAEA;
      --success:#1F8A5F;
      --success-bg:#E7F7EE;
      --shadow-soft:0 10px 24px rgba(10,46,93,.08);
      --ease-premium:cubic-bezier(.16,1,.3,1);
      --container:1320px;
    }

    *{box-sizing:border-box}
    html{scroll-behavior:smooth}

    body{
      margin:0;
      font-family:'Poppins', sans-serif;
      background:var(--bg);
      color:var(--text);
      position:relative;
    }

    body::before{
      content:"";
      position:fixed;
      inset:0;
      background:
        radial-gradient(circle at 15% 10%, rgba(10,46,93,.05), transparent 42%),
        radial-gradient(circle at 85% 60%, rgba(255,194,74,.06), transparent 40%),
        linear-gradient(180deg,#F6F7F9 0%,#FFFFFF 100%);
      z-index:-2;
    }

    .content-shell{max-width:var(--container);margin:0 auto;padding:0 48px;position:relative}

    .skip-link{
      position:absolute;left:16px;top:-60px;z-index:9999;
      background:var(--navy);color:#fff;padding:12px 18px;border-radius:10px;
      font-weight:800;font-size:13px;text-decoration:none;transition:top .25s var(--ease-premium)
    }
    .skip-link:focus{top:16px}
    a:focus-visible,button:focus-visible,input:focus-visible{outline:2.5px solid var(--navy);outline-offset:3px;border-radius:6px}

    .settings-page-head{padding:44px 0 8px}
    .settings-page-head h1{margin:0 0 6px;font-family:"Montserrat",sans-serif;font-size:30px;font-weight:800;color:var(--navy);letter-spacing:-.4px}
    .settings-page-head p{margin:0;font-size:13.5px;color:var(--muted);font-weight:500}

    .settings-layout{
      display:grid;
      grid-template-columns:270px 1fr;
      gap:24px;
      padding:28px 0 80px;
      align-items:start;
    }

    /* ---------- Sidebar ---------- */
    .settings-sidebar{
      background:var(--card);
      border:1px solid var(--line);
      border-radius:20px;
      box-shadow:var(--shadow-soft);
      padding:14px;
      position:sticky;
      top:112px;
      display:flex;
      flex-direction:column;
      gap:4px;
    }
    .settings-nav-item{
      display:flex;
      align-items:center;
      gap:12px;
      padding:13px 14px;
      border-radius:14px;
      font-weight:700;
      font-size:14px;
      color:var(--text);
      text-decoration:none;
      cursor:pointer;
      border:0;
      background:transparent;
      width:100%;
      text-align:left;
      transition:background .18s ease, color .18s ease;
    }
    [dir="rtl"] .settings-nav-item{text-align:right}
    .settings-nav-item svg{flex:0 0 auto;color:var(--muted)}
    .settings-nav-item:hover{background:#F6F7F9}
    .settings-nav-item.active{background:var(--yellow-soft);color:var(--amber-text)}
    .settings-nav-item.active svg{color:var(--amber-text)}
    .settings-nav-divider{height:1px;background:var(--line);margin:8px 6px}

    .settings-security-tip{
      margin-top:18px;
      display:flex;
      gap:12px;
      align-items:flex-start;
      background:#EAF3FF;
      border:1px solid rgba(10,46,93,.08);
      border-radius:16px;
      padding:16px;
    }
    .settings-security-tip svg{flex:0 0 auto;color:var(--navy);margin-top:2px}
    .settings-security-tip strong{display:block;font-size:13px;color:var(--navy);font-weight:800;margin-bottom:4px}
    .settings-security-tip span{font-size:12px;color:var(--muted);line-height:1.6}

    /* ---------- Cards ---------- */
    .settings-card{
      background:var(--card);
      border:1px solid var(--line);
      border-radius:22px;
      box-shadow:var(--shadow-soft);
      padding:30px 34px;
      margin-bottom:22px;
      scroll-margin-top:110px;
    }
    .settings-card-title{margin:0;font-family:"Montserrat",sans-serif;font-size:19px;font-weight:800;color:var(--navy)}
    .settings-card-desc{margin:6px 0 0;font-size:13px;color:var(--muted);font-weight:500}
    .settings-card-divider{border:0;border-top:1px solid var(--line);margin:20px 0}

    /* ---------- Profile picture ---------- */
    .settings-avatar-row{display:flex;align-items:center;gap:26px;flex-wrap:wrap}
    .settings-avatar-wrap{position:relative;width:104px;height:104px;flex:0 0 auto}
    .settings-avatar{
      width:104px;height:104px;border-radius:50%;overflow:hidden;
      background:rgba(10,46,93,.08);
      display:grid;place-items:center;
      font-family:"Montserrat",sans-serif;font-weight:800;font-size:30px;color:var(--navy);
      border:1px solid rgba(10,46,93,.12);
    }
    .settings-avatar img{width:100%;height:100%;object-fit:cover;display:block}
    .settings-avatar-cam-btn{
      position:absolute;bottom:-2px;right:-2px;
      width:32px;height:32px;border-radius:50%;
      background:#fff;border:2px solid var(--navy);
      display:grid;place-items:center;color:var(--navy);
      cursor:pointer;padding:0;
    }
    [dir="rtl"] .settings-avatar-cam-btn{right:auto;left:-2px}
    .settings-avatar-meta strong{display:block;font-family:"Montserrat",sans-serif;font-size:14px;color:var(--text);font-weight:800;margin-bottom:2px}
    .settings-avatar-meta p{margin:0 0 10px;font-size:12px;color:var(--muted)}
    .btn-choose-image{
      display:inline-flex;align-items:center;gap:8px;
      padding:10px 18px;border-radius:12px;
      background:#fff;border:1.5px solid var(--line);
      color:var(--navy);font-weight:800;font-size:13px;
      font-family:"Montserrat",sans-serif;
      cursor:pointer;transition:.2s var(--ease-premium)
    }
    .btn-choose-image:hover{border-color:var(--navy);box-shadow:0 8px 18px rgba(10,46,93,.08)}
    .settings-avatar-error{color:var(--danger);font-size:12px;font-weight:600;margin-top:8px;min-height:14px}

    /* ---------- Form fields ---------- */
    .settings-form-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:24px}
    .settings-field label{display:block;font-size:13px;font-weight:800;color:var(--text);margin-bottom:8px;font-family:"Montserrat",sans-serif}
    .settings-field .input-wrap{position:relative}
    .settings-field .input-icon{
      position:absolute;left:14px;top:50%;transform:translateY(-50%);
      color:var(--muted);display:flex;pointer-events:none;
    }
    [dir="rtl"] .settings-field .input-icon{left:auto;right:14px}
    .settings-field input{
      width:100%;padding:12px 14px 12px 42px;
      border:1.5px solid var(--line);border-radius:12px;
      font-size:14px;font-family:'Poppins',sans-serif;color:var(--text);
      background:#fff;transition:border-color .18s ease, box-shadow .18s ease;
    }
    [dir="rtl"] .settings-field input{padding:12px 42px 12px 14px}
    .settings-field input:focus{border-color:var(--navy);box-shadow:0 0 0 3px rgba(10,46,93,.08);outline:none}
    .settings-field.has-error input{border-color:var(--danger)}
    .settings-field .field-error{min-height:16px;font-size:12px;color:var(--danger);font-weight:600;margin-top:6px}

    .settings-password-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:20px;margin-top:20px}
    .settings-field .toggle-visibility{
      position:absolute;right:12px;top:50%;transform:translateY(-50%);
      border:0;background:transparent;cursor:pointer;color:var(--muted);
      display:flex;padding:4px;
    }
    [dir="rtl"] .settings-field .toggle-visibility{right:auto;left:12px}

    .settings-actions{display:flex;justify-content:flex-end;margin-top:22px}
    .btn-settings-primary{
      appearance:none;border:0;cursor:pointer;
      padding:12px 26px;border-radius:14px;
      background:var(--yellow);color:var(--navy);
      font-family:"Montserrat",sans-serif;font-weight:800;font-size:13px;
      box-shadow:0 14px 26px rgba(255,194,74,.28);
      transition:.25s var(--ease-premium);
    }
    .btn-settings-primary:hover{transform:translateY(-2px);background:var(--yellow-2)}
    .btn-settings-primary:disabled{opacity:.65;cursor:not-allowed;transform:none}

    .settings-msg{margin-top:16px;padding:12px 16px;border-radius:12px;font-size:13px;font-weight:600;display:none}
    .settings-msg.error{display:block;background:var(--danger-bg);color:var(--danger)}
    .settings-msg.success{display:block;background:var(--success-bg);color:var(--success)}

    /* ---------- Forgot password card ---------- */
    .settings-forgot-row{display:flex;align-items:center;justify-content:space-between;gap:20px;flex-wrap:wrap}
    .settings-forgot-left{display:flex;align-items:center;gap:16px}
    .settings-forgot-icon{
      width:46px;height:46px;border-radius:50%;background:var(--navy);
      display:grid;place-items:center;color:#fff;flex:0 0 auto;
    }
    .settings-forgot-left h3{margin:0 0 4px;font-family:"Montserrat",sans-serif;font-size:15px;font-weight:800;color:var(--text)}
    .settings-forgot-left p{margin:0;font-size:13px;color:var(--muted)}
    .btn-settings-outline{
      display:inline-flex;align-items:center;gap:8px;text-decoration:none;
      padding:12px 20px;border-radius:12px;border:1.5px solid var(--line);
      background:#fff;color:var(--navy);font-family:"Montserrat",sans-serif;font-weight:800;font-size:13px;
      transition:.2s var(--ease-premium);white-space:nowrap;
    }
    .btn-settings-outline:hover{border-color:var(--navy);transform:translateY(-2px);box-shadow:0 10px 20px rgba(10,46,93,.08)}
    [dir="rtl"] .btn-settings-outline svg{transform:scaleX(-1)}

    @media(max-width:980px){
      .content-shell{padding:0 24px}
      .settings-layout{grid-template-columns:1fr}
      .settings-sidebar{position:relative;top:0}
      .settings-form-grid,.settings-password-grid{grid-template-columns:1fr}
      .settings-card{padding:24px 20px}
    }
  </style>
</head>
<body>

<a class="skip-link" href="#main-content" data-i18n="pricing_skip_link">Skip to content</a>

<?php
$active_nav = "settings";
$hide_header_items = ["my_page", "phases", "courses", "pricing"];
include __DIR__ . "/includes/header.php";
?>

<main class="page" id="main-content">
  <div class="content-shell">

    <div class="settings-page-head">
      <h1 data-i18n="settings_heading">Settings</h1>
      <p data-i18n="settings_subheading">Manage your account information and security</p>
    </div>

    <div class="settings-layout">

      <!-- Sidebar -->
      <aside class="settings-sidebar">
        <a href="#profileSection" class="settings-nav-item active" id="settingsNavProfile">
          <svg viewBox="0 0 24 24" width="17" height="17" fill="none"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" stroke="currentColor" stroke-width="2"/><path d="M4 20c1.5-3.5 4.7-5.5 8-5.5s6.5 2 8 5.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
          <span data-i18n="settings_nav_profile">Profile Information</span>
        </a>
        <a href="#passwordSection" class="settings-nav-item" id="settingsNavPassword">
          <svg viewBox="0 0 24 24" width="17" height="17" fill="none"><path d="M7 11V8a5 5 0 0 1 10 0v3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M6 11h12v10H6V11Z" stroke="currentColor" stroke-width="2"/></svg>
          <span data-i18n="settings_nav_password">Change Password</span>
        </a>
        <div class="settings-nav-divider"></div>
        <a href="#forgotSection" class="settings-nav-item" id="settingsNavForgot">
          <svg viewBox="0 0 24 24" width="17" height="17" fill="none"><circle cx="8" cy="15" r="4" stroke="currentColor" stroke-width="2"/><path d="M11 12 20 3M17 6l2 2M14 9l2 2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
          <span data-i18n="settings_nav_forgot">Forgot your password?</span>
        </a>

        <div class="settings-security-tip">
          <svg viewBox="0 0 24 24" width="20" height="20" fill="none"><path d="M12 3l7 3v6c0 4.5-3 8-7 9-4-1-7-4.5-7-9V6l7-3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="m9 12 2 2 4-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
          <div>
            <strong data-i18n="settings_security_title">Your security is our priority</strong>
            <span data-i18n="settings_security_text">We keep your data safe and never share it with anyone.</span>
          </div>
        </div>
      </aside>

      <!-- Content -->
      <div class="settings-content">

        <!-- Profile Information -->
        <section class="settings-card" id="profileSection">
          <h2 class="settings-card-title" data-i18n="settings_profile_card_title">Profile Information</h2>
          <p class="settings-card-desc" data-i18n="settings_profile_card_desc">Update your personal information and profile picture.</p>
          <hr class="settings-card-divider">

          <div class="settings-avatar-row">
            <div class="settings-avatar-wrap">
              <div class="settings-avatar" id="settingsAvatarPreview">U</div>
              <button type="button" class="settings-avatar-cam-btn" id="settingsAvatarCamBtn" aria-label="Change profile picture">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none"><path d="M4 8h3l1.5-2h7L17 8h3a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="12" cy="14" r="3.2" stroke="currentColor" stroke-width="1.8"/></svg>
              </button>
              <input type="file" id="settingsAvatarInput" accept="image/png,image/jpeg,image/webp" style="display:none">
            </div>
            <div class="settings-avatar-meta">
              <strong data-i18n="settings_profile_picture_label">Profile Picture</strong>
              <p data-i18n="settings_profile_picture_hint">JPG, PNG or WEBP. Max size 3MB.</p>
              <button type="button" class="btn-choose-image" id="settingsChooseImageBtn">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none"><path d="M12 16V4M12 4 8 8M12 4l4 4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                <span data-i18n="settings_choose_image_btn">Choose Image</span>
              </button>
              <div class="settings-avatar-error" id="settingsAvatarError"></div>
            </div>
          </div>

          <div class="settings-form-grid">
            <div class="settings-field" id="settingsFullNameField">
              <label for="settingsFullName" data-i18n="settings_full_name_label">Full Name</label>
              <div class="input-wrap">
                <span class="input-icon"><svg viewBox="0 0 24 24" width="16" height="16" fill="none"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" stroke="currentColor" stroke-width="2"/><path d="M4 20c1.5-3.5 4.7-5.5 8-5.5s6.5 2 8 5.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></span>
                <input type="text" id="settingsFullName" maxlength="100" data-i18n-placeholder="settings_full_name_placeholder" placeholder="Enter your full name">
              </div>
              <div class="field-error" id="settingsFullNameError"></div>
            </div>
            <div class="settings-field" id="settingsEmailField">
              <label for="settingsEmail" data-i18n="settings_email_label">Email Address</label>
              <div class="input-wrap">
                <span class="input-icon"><svg viewBox="0 0 24 24" width="16" height="16" fill="none"><path d="M4 6h16v12H4V6Z" stroke="currentColor" stroke-width="2"/><path d="m4 7 8 6 8-6" stroke="currentColor" stroke-width="2"/></svg></span>
                <input type="email" id="settingsEmail" maxlength="150" data-i18n-placeholder="settings_email_placeholder" placeholder="Enter your email address">
              </div>
              <div class="field-error" id="settingsEmailError"></div>
            </div>
          </div>

          <div class="settings-actions">
            <button type="button" class="btn-settings-primary" id="settingsProfileSaveBtn" data-i18n="settings_save_changes_btn">Save Changes</button>
          </div>
          <div class="settings-msg" id="settingsProfileMsg"></div>
        </section>

        <!-- Change Password -->
        <section class="settings-card" id="passwordSection">
          <h2 class="settings-card-title" data-i18n="settings_password_card_title">Change Password</h2>
          <p class="settings-card-desc" data-i18n="settings_password_card_desc">Ensure your account is using a long, random password to stay secure.</p>
          <hr class="settings-card-divider">

          <div class="settings-password-grid">
            <div class="settings-field" id="settingsCurrentPasswordField">
              <label for="settingsCurrentPassword" data-i18n="settings_current_password_label">Current Password</label>
              <div class="input-wrap">
                <span class="input-icon"><svg viewBox="0 0 24 24" width="16" height="16" fill="none"><path d="M7 11V8a5 5 0 0 1 10 0v3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M6 11h12v10H6V11Z" stroke="currentColor" stroke-width="2"/></svg></span>
                <input type="password" id="settingsCurrentPassword" autocomplete="current-password" data-i18n-placeholder="settings_current_password_placeholder" placeholder="Enter current password">
                <button type="button" class="toggle-visibility" data-target="settingsCurrentPassword" aria-label="Toggle password visibility">
                  <svg viewBox="0 0 24 24" width="17" height="17" fill="none"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.8"/></svg>
                </button>
              </div>
              <div class="field-error" id="settingsCurrentPasswordError"></div>
            </div>
            <div class="settings-field" id="settingsNewPasswordField">
              <label for="settingsNewPassword" data-i18n="settings_new_password_label">New Password</label>
              <div class="input-wrap">
                <span class="input-icon"><svg viewBox="0 0 24 24" width="16" height="16" fill="none"><path d="M7 11V8a5 5 0 0 1 10 0v3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M6 11h12v10H6V11Z" stroke="currentColor" stroke-width="2"/></svg></span>
                <input type="password" id="settingsNewPassword" autocomplete="new-password" data-i18n-placeholder="settings_new_password_placeholder" placeholder="Enter new password">
                <button type="button" class="toggle-visibility" data-target="settingsNewPassword" aria-label="Toggle password visibility">
                  <svg viewBox="0 0 24 24" width="17" height="17" fill="none"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.8"/></svg>
                </button>
              </div>
              <div class="field-error" id="settingsNewPasswordError"></div>
            </div>
            <div class="settings-field" id="settingsConfirmPasswordField">
              <label for="settingsConfirmPassword" data-i18n="settings_confirm_password_label">Confirm New Password</label>
              <div class="input-wrap">
                <span class="input-icon"><svg viewBox="0 0 24 24" width="16" height="16" fill="none"><path d="M7 11V8a5 5 0 0 1 10 0v3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M6 11h12v10H6V11Z" stroke="currentColor" stroke-width="2"/></svg></span>
                <input type="password" id="settingsConfirmPassword" autocomplete="new-password" data-i18n-placeholder="settings_confirm_password_placeholder" placeholder="Confirm new password">
                <button type="button" class="toggle-visibility" data-target="settingsConfirmPassword" aria-label="Toggle password visibility">
                  <svg viewBox="0 0 24 24" width="17" height="17" fill="none"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.8"/></svg>
                </button>
              </div>
              <div class="field-error" id="settingsConfirmPasswordError"></div>
            </div>
          </div>

          <div class="settings-actions">
            <button type="button" class="btn-settings-primary" id="settingsPasswordUpdateBtn" data-i18n="settings_update_password_btn">Update Password</button>
          </div>
          <div class="settings-msg" id="settingsPasswordMsg"></div>
        </section>

        <!-- Forgot password -->
        <section class="settings-card" id="forgotSection">
          <div class="settings-forgot-row">
            <div class="settings-forgot-left">
              <div class="settings-forgot-icon">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none"><circle cx="8" cy="15" r="4" stroke="currentColor" stroke-width="2"/><path d="M11 12 20 3M17 6l2 2M14 9l2 2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
              </div>
              <div>
                <h3 data-i18n="settings_forgot_title">Forgot your password?</h3>
                <p data-i18n="settings_forgot_text">No worries! We'll help you reset your password.</p>
              </div>
            </div>
            <a class="btn-settings-outline" href="forgot_password.php" id="settingsResetPasswordBtn">
              <span data-i18n="settings_reset_password_btn">Reset Password</span>
              <svg viewBox="0 0 24 24" width="15" height="15" fill="none"><path d="M5 12h14M13 6l6 6-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
          </div>
        </section>

      </div>
    </div>
  </div>
</main>

<script src="assets/js/avatar.js"></script>
<script src="assets/js/settings.js"></script>
</body>
</html>
