<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>QOYN | Reset Password</title>

  <!-- Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700;800&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">

  <style>
    :root{
      --navy:#0A2E5D;
      --bg-left:#F3F4F6;
      --text:#0B0B0B;
      --muted:#9AA3AF;
      --line:rgba(0,0,0,.18);
      --shadow: 0 18px 50px rgba(0,0,0,.12);
      --radius: 16px;
    }

    *{ box-sizing:border-box; }

    body{
      margin:0;
      font-family:"Poppins", system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
      color:var(--text);
      background:#fff;
      min-height:100vh;
    }

    .page{
      height: 100vh;
      min-height:100vh;
      position: relative;
      overflow: hidden;
    }

    .left, .right{
      position: absolute;
      top: 0;
      bottom: 0;
      height: 100vh;
    }

    .left{
      left:0;
      width:70%;
      background: var(--bg-left);
      display:flex;
      flex-direction:column;
      padding: 28px 42px;
    }

    .right{
      left:70%;
      width:30%;
      height: 100vh;
      color:#fff;
      display:flex;
      align-items:center;
      justify-content:center;
      padding: 26px;
      position:relative;
      overflow:hidden;

      background:
        radial-gradient(900px 500px at 30% 30%, rgba(255,255,255,.18), transparent 60%),
        radial-gradient(700px 420px at 70% 65%, rgba(0,0,0,.18), transparent 55%),
        linear-gradient(135deg, rgba(10,46,93,1), rgba(10,46,93,.86));
    }

    .logo{
      font-family:"Montserrat", sans-serif;
      font-weight:800;
      font-size: 26px;
      letter-spacing:.6px;
      color: var(--navy);
      user-select:none;
    }

    .left-center{
      flex:1;
      display:flex;
      flex-direction:column;
      align-items:center;
      justify-content:center;
      text-align:center;
      padding: 18px 0;
    }

    .title{
      font-family:"Montserrat", sans-serif;
      font-weight:800;
      font-size: 44px;
      letter-spacing:-.6px;
      margin: 0 0 14px 0;
      color:#111;
    }

    .subtitle{
      margin: 0 0 22px;
      color: rgba(0,0,0,.55);
      font-size: 13.5px;
      line-height: 1.75;
      max-width: 380px;
    }

    .form{
      width: min(420px, 92%);
      display:flex;
      flex-direction:column;
      gap: 12px;
      margin-top: 6px;
    }

    .field{
      position:relative;
      background:#fff;
      border: 1px solid rgba(0,0,0,.10);
      border-radius: 12px;
      padding: 14px 14px 14px 46px;
      box-shadow: 0 10px 26px rgba(0,0,0,.08);
      transition: border-color .18s ease, box-shadow .18s ease;
    }

    .field:focus-within{
      border-color: rgba(10,46,93,.45);
      box-shadow: 0 14px 34px rgba(0,0,0,.12);
    }

    .field .in-ic{
      position:absolute;
      left: 14px;
      top: 50%;
      transform: translateY(-50%);
      color: rgba(0,0,0,.35);
    }

    .field .in-ic svg{ width:18px; height:18px; }

    .field input{
      width:100%;
      border:0;
      outline:0;
      background: transparent;
      font-size: 14px;
      font-weight:500;
      color:#111;
    }

    .field input::placeholder{
      color: rgba(0,0,0,.35);
      font-weight:500;
    }

    .actions{
      display:flex;
      gap: 12px;
      justify-content:center;
      margin-top: 6px;
    }

    .btn{
      appearance:none;
      border:0;
      cursor:pointer;
      border-radius: 14px;
      padding: 12px 22px;
      font-family:"Montserrat", sans-serif;
      font-weight:800;
      font-size: 13px;
      letter-spacing:.3px;
      text-decoration:none;
      display:inline-flex;
      align-items:center;
      justify-content:center;
      min-width: 150px;
      transition: transform .18s ease, box-shadow .18s ease, background .18s ease, filter .18s ease;
      box-shadow: 0 16px 34px rgba(0,0,0,.14);
    }

    .btn-primary{
      background: var(--navy);
      color:#fff;
    }

    .btn-primary:hover{
      transform: translateY(-3px);
      filter: brightness(1.08);
      box-shadow: 0 22px 48px rgba(0,0,0,.20);
    }

    .btn-primary:active{
      transform: translateY(-1px);
      filter: brightness(.98);
    }

    .btn:disabled{
      opacity:.6;
      cursor:not-allowed;
      transform:none !important;
    }

    .back-link{
      margin: 14px 0 0;
      font-size: 13px;
      color:#111;
      font-weight:500;
      display:inline-block;
      text-decoration:none;
    }

    .back-link:hover{ text-decoration:underline; }

    .right::before,
    .right::after{
      content:"";
      position:absolute;
      width: 320px;
      height: 320px;
      border-radius: 40px;
      background: rgba(255,255,255,.10);
      transform: rotate(18deg);
      opacity:.55;
    }
    .right::before{ left:-120px; top: 40px; }
    .right::after{
      right:-140px;
      bottom: 70px;
      border-radius: 60px;
      opacity:.35;
    }

    .right-card{
      position:relative;
      text-align:center;
      max-width: 320px;
      padding: 10px 8px;
    }

    .right-title{
      font-family:"Montserrat", sans-serif;
      font-weight:800;
      font-size: 40px;
      margin: 0 0 10px 0;
      letter-spacing:-.5px;
    }

    .right-text{
      margin: 0;
      color: rgba(255,255,255,.90);
      font-size: 13.5px;
      line-height: 1.8;
    }

    /* form message */
    #formMsg{
      margin-top: 10px;
      min-height: 18px;
      font-weight:600;
      text-align:center;
      font-size: 13px;
    }
    #formMsg.error{ color:#b00020; }
    #formMsg.success{ color:#1F8A5F; }

    @media (max-width: 980px){
      .left, .right{
        position: relative;
        left: 0 !important;
        width: 100% !important;
      }
      .page{ overflow: visible; }
      .right{ min-height: 42vh; }
      .left{ padding: 22px 18px; }
      .title{ font-size: 36px; }
      .right-title{ font-size: 34px; }
    }
  </style>
</head>

<body>
  <div class="page">
    <!-- LEFT -->
    <section class="left" aria-label="Reset password">
      <div class="logo">QOYN</div>

      <div class="left-center">
        <div id="resetChecking">
          <h1 class="title">Checking your link…</h1>
        </div>

        <div id="resetInvalid" style="display:none">
          <h1 class="title">Link Expired</h1>
          <p class="subtitle">This reset link is invalid, already used, or has expired. Request a new one to continue.</p>
          <div class="actions">
            <a class="btn btn-primary" href="forgot_password.php">Request New Link</a>
          </div>
        </div>

        <div id="resetSuccess" style="display:none">
          <h1 class="title">Password Updated</h1>
          <p class="subtitle">Your password has been changed successfully. You can now log in.</p>
          <div class="actions">
            <a class="btn btn-primary" href="login.html">Continue to Login</a>
          </div>
        </div>

        <div id="resetFormWrap" style="display:none">
          <h1 class="title">Set New Password</h1>
          <p class="subtitle">Choose a new password for your QOYN account.</p>

          <form class="form" id="resetForm" autocomplete="off">
            <label class="field">
              <span class="in-ic" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none">
                  <path d="M7 11V8a5 5 0 0 1 10 0v3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                  <path d="M6 11h12v10H6V11Z" stroke="currentColor" stroke-width="2"/>
                </svg>
              </span>
              <input id="password" type="password" name="password" placeholder="New password" minlength="8" required />
            </label>

            <label class="field">
              <span class="in-ic" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none">
                  <path d="M7 11V8a5 5 0 0 1 10 0v3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                  <path d="M6 11h12v10H6V11Z" stroke="currentColor" stroke-width="2"/>
                </svg>
              </span>
              <input id="confirmPassword" type="password" name="confirm_password" placeholder="Confirm new password" minlength="8" required />
            </label>

            <div class="actions">
              <button class="btn btn-primary" type="submit">Reset Password</button>
            </div>

            <div id="formMsg"></div>
          </form>
        </div>
      </div>
    </section>

    <!-- RIGHT -->
    <section class="right" aria-label="QOYN">
      <div class="right-card">
        <h2 class="right-title">Almost There</h2>
        <p class="right-text">
          Pick a strong password you haven't used before to keep your account secure.
        </p>
      </div>
    </section>
  </div>

  <script src="js/reset_password.js"></script>
</body>
</html>
