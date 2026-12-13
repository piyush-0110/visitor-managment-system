<?php
date_default_timezone_set('Asia/Kolkata');
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: /views/dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? null;

    if (!verifyCsrfToken($csrfToken)) {
        $error = 'Invalid form token. Please refresh the page and try again.';
    } elseif (!enforceRateLimit('login', 5, 60)) {
        http_response_code(429);
        $error = 'Too many login attempts. Please wait 1 minute and try again.';
    } elseif ($email === '' || $password === '') {
        $error = 'Please enter both email address and password.';
    } else {
        $stmt = $pdo->prepare("SELECT user_id, name, email, password_hash, role FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['user_id'];
            $_SESSION['name']    = $user['name'];
            $_SESSION['email']   = $user['email'];
            $_SESSION['role']    = $user['role'];

            logAudit($pdo, (int)$user['user_id'], "Logged in to VMS ({$user['role']})");

            header('Location: /views/dashboard.php');
            exit;
        } else {
            $error = 'Invalid email or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In — Smart Visitor Management System</title>
  <link rel="stylesheet" href="/assets/css/style.css">
  <style>
    body.login-page {
      min-height: 100vh;
      margin: 0;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 20px;
      background-color: #0f172a;
      font-family: system-ui, -apple-system, sans-serif;
    }
    .intro-overlay {
      position: fixed;
      inset: 0;
      z-index: 999;
      background: #090f1d;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 14px;
      transition: opacity 0.45s ease;
    }
    .intro-overlay.hidden {
      opacity: 0;
      pointer-events: none;
    }
    .intro-overlay video {
      width: min(880px, 92vw);
      max-height: 76vh;
      border-radius: 14px;
      box-shadow: 0 20px 50px rgba(0, 0, 0, 0.55);
      background: #000;
    }
    .login-shell {
      width: 100%;
      max-width: 920px;
      display: grid;
      grid-template-columns: 1fr 1fr;
      background: #ffffff;
      border-radius: 16px;
      overflow: hidden;
      box-shadow: 0 24px 60px rgba(2, 6, 23, 0.45);
    }
    .login-brand {
      background: linear-gradient(160deg, #1e3a8a, #0f172a);
      color: #ffffff;
      padding: 32px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
    }
    .login-brand img {
      width: 100%;
      height: 165px;
      object-fit: cover;
      border-radius: 10px;
      margin: 14px 0;
      border: 1px solid rgba(255, 255, 255, 0.2);
    }
    .login-form-pane {
      padding: 36px 32px;
      display: flex;
      flex-direction: column;
      justify-content: center;
    }
    .password-field-wrap {
      position: relative;
      display: flex;
      align-items: center;
    }
    .password-field-wrap input[type="password"],
    .password-field-wrap input[type="text"] {
      padding-right: 4.2rem;
    }
    .toggle-password-btn {
      position: absolute;
      right: 0.55rem;
      background: transparent;
      border: none;
      color: #1d4ed8;
      font-size: 0.78rem;
      font-weight: 700;
      cursor: pointer;
      padding: 0.25rem 0.45rem;
      border-radius: 6px;
    }
    .toggle-password-btn:hover {
      background: #eff6ff;
      color: #1e40af;
    }
    @media (max-width: 780px) {
      .login-shell { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body class="login-page">
  <div class="vms-bg-layer" id="bgLayer"></div>

  <!-- Intro Video Before Login Form -->
  <div class="intro-overlay" id="introOverlay">
    <video id="entryIntroVideo" src="/assets/media/vms_entry_intro.mp4" autoplay muted playsinline></video>
    <div style="display:flex; gap:10px;">
      <button type="button" id="skipIntroBtn" class="btn btn-sm">Continue to Login &rarr;</button>
    </div>
  </div>

  <div class="login-shell">
    <div class="login-brand">
      <div>
        <span style="font-size:12px; letter-spacing:1px; text-transform:uppercase; opacity:0.8;">Campus &amp; Gate Security</span>
        <h1 style="font-size:24px; margin:6px 0 0;">Smart Visitor Management System</h1>
      </div>
      <img src="/assets/media/vms_lobby_art.png" alt="Smart reception and turnstile access control">
      <div style="font-size:13px; opacity:0.88;">
        Real-time approvals, QR gate check-in, blacklist screening, and host arrival alerts.
      </div>
    </div>

    <div class="login-form-pane">
      <h2 style="margin:0 0 6px; font-size:22px; color:#0f172a;">Staff Sign In</h2>
      <p style="margin:0 0 20px; font-size:14px; color:#64748b;">Sign in with your administrator, security, or host account.</p>

      <?php if ($error): ?>
        <div class="alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <form method="POST" action="">
        <?= csrfInputField() ?>
        <div class="form-group">
          <label for="email">Email Address</label>
          <input type="email" id="email" name="email" placeholder="name@organization.com" required>
        </div>
        <div class="form-group">
          <label for="password">Password</label>
          <div class="password-field-wrap">
            <input type="password" id="password" name="password" placeholder="Enter your password" required>
            <button type="button"
                    id="togglePasswordBtn"
                    class="toggle-password-btn"
                    aria-label="Show password"
                    aria-pressed="false">
              Show
            </button>
          </div>
        </div>
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; font-size:13px;">
          <a href="/forgot_password.php" style="color:#1d4ed8; text-decoration:none; font-weight:600;">Forgot Password?</a>
          <button type="button" id="replayIntroBtn" style="background:none; border:none; color:#475569; cursor:pointer; text-decoration:underline; font-size:12.5px;">Replay Intro Video</button>
        </div>
        <button type="submit" class="btn" style="width:100%;">Sign In</button>
      </form>
    </div>
  </div>

  <script>
    (function () {
      const overlay = document.getElementById("introOverlay");
      const video = document.getElementById("entryIntroVideo");
      const skipBtn = document.getElementById("skipIntroBtn");
      const replayBtn = document.getElementById("replayIntroBtn");
      const bgLayer = document.getElementById("bgLayer");
      const passwordInput = document.getElementById("password");
      const togglePasswordBtn = document.getElementById("togglePasswordBtn");

      if (passwordInput && togglePasswordBtn) {
        togglePasswordBtn.addEventListener("click", () => {
          const isHidden = passwordInput.type === "password";
          passwordInput.type = isHidden ? "text" : "password";
          togglePasswordBtn.textContent = isHidden ? "Hide" : "Show";
          togglePasswordBtn.setAttribute("aria-label", isHidden ? "Hide password" : "Show password");
          togglePasswordBtn.setAttribute("aria-pressed", isHidden ? "true" : "false");
          passwordInput.focus();
        });
      }

      function finishIntro() {
        if (!overlay) return;
        overlay.classList.add("hidden");
        setTimeout(() => { overlay.style.display = "none"; }, 480);
      }

      if (video) {
        video.addEventListener("ended", finishIntro);
        setTimeout(finishIntro, 7000);
      } else {
        finishIntro();
      }

      if (skipBtn) skipBtn.addEventListener("click", finishIntro);
      if (replayBtn && overlay && video) {
        replayBtn.addEventListener("click", () => {
          overlay.style.display = "flex";
          requestAnimationFrame(() => overlay.classList.remove("hidden"));
          video.currentTime = 0;
          video.play().catch(() => {});
        });
      }

      if (bgLayer) {
        window.addEventListener("pointermove", (e) => {
          const x = Math.round(((e.clientX / (window.innerWidth || 1)) - 0.5) * -20);
          const y = Math.round(((e.clientY / (window.innerHeight || 1)) - 0.5) * -20);
          bgLayer.style.setProperty("--vms-bg-x", x + "px");
          bgLayer.style.setProperty("--vms-bg-y", y + "px");
        }, { passive: true });
      }
    })();
  </script>
</body>
</html>