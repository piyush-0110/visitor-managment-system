<?php
session_start();
require_once 'config/db.php';
require_once 'includes/auth.php';

if (isset($_SESSION['user_id'])) {
    header("Location: /views/dashboard.php");
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare("SELECT user_id, name, password_hash, role FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['name']    = $user['name'];
        $_SESSION['role']    = $user['role'];

        logAudit($pdo, (int)$user['user_id'], "Logged into VMS");
        header("Location: /views/dashboard.php");
        exit;
    } else {
        $error = "Invalid email or password.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Visitor Management System</title>
    <link rel="stylesheet" href="/assets/css/style.css?v=2">
</head>
<body>
    <div class="login-wrapper">
        <div class="card">
            <h2 style="margin-bottom: 0.25rem;">Visitor Management System</h2>
            <p style="color: var(--muted); font-size: 0.9rem; margin-bottom: 1.5rem;">Sign in with your staff credentials</p>

            <?php if ($error): ?>
                <div class="alert-error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <?php if (isset($_GET['reset'])): ?>
                <div style="background: #ecfdf5; color: #059669; padding: 10px 14px; border-radius: 8px; font-size: 13px; margin-bottom: 16px; border: 1px solid #a7f3d0;">
                    Password updated successfully! Sign in with your new password.
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" placeholder="Enter your email" required>
                </div>
                <div class="form-group" style="margin-bottom: 8px;">
                    <label for="password">Password</label>
                    <div style="position: relative; display: flex; align-items: center;">
                        <input type="password" id="password" name="password" placeholder="••••••••" required style="width: 100%; padding-right: 4.2rem;">
                        <button type="button" id="togglePasswordBtn" aria-label="Toggle password visibility"
                                style="position: absolute; right: 0.6rem; background: transparent; border: none; color: #0f766e; font-weight: 600; font-size: 0.82rem; cursor: pointer; padding: 0.25rem 0.45rem;">
                            Show
                        </button>
                    </div>
                </div>
                <div style="text-align: right; margin-bottom: 18px;">
                    <a href="/forgot_password.php" style="color: #0f766e; font-size: 13px; font-weight: 600; text-decoration: none;">Forgot Password?</a>
                </div>
                <button type="submit" class="btn" style="width: 100%;">Sign In</button>
            </form>
        </div>
    </div>
    <!-- Interactive Quick-Fill Role Chips for Fast Testing & Viva Demos -->
<div style="margin-top: 20px; padding-top: 16px; border-top: 1px solid #E2E8F0;">
  <div style="font-size: 12px; font-weight: 700; color: #64748B; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.4px;">
    Quick Demo Autofill
  </div>
  <div style="display: flex; flex-wrap: wrap; gap: 8px;">
    <button type="button" class="btn btn-outline btn-sm" onclick="quickFillLogin('admin@vms.local')">Admin</button>
    <button type="button" class="btn btn-outline btn-sm" onclick="quickFillLogin('security@vms.local')">Security</button>
    <button type="button" class="btn btn-outline btn-sm" onclick="quickFillLogin('host@vms.local')">Host</button>
  </div>
</div>

<script>
  function quickFillLogin(demoEmail) {
    const emailInput = document.getElementById('email');
    const pwdInput = document.getElementById('password');
    if (emailInput) {
      emailInput.value = demoEmail;
      emailInput.focus();
    }
    if (pwdInput && !pwdInput.value) {
      pwdInput.placeholder = 'Enter password for ' + demoEmail;
    }
  }
</script>

    <script>
        const passwordInput = document.getElementById("password");
        const togglePasswordBtn = document.getElementById("togglePasswordBtn");

        togglePasswordBtn.addEventListener("click", () => {
            const isHidden = passwordInput.type === "password";
            passwordInput.type = isHidden ? "text" : "password";
            togglePasswordBtn.textContent = isHidden ? "Hide" : "Show";
        });
    </script>
</body>
</html>