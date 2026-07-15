<?php
// public/login.php
require_once __DIR__ . '/../includes/config.php';

if (isLoggedIn()) {
    header('Location: ' . (isAdmin() ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/client/dashboard.php'));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username && $password) {
        $db = getDB();
        $stmt = $db->prepare("SELECT u.*, c.id AS client_id FROM users u LEFT JOIN clients c ON c.user_id = u.id WHERE u.username = ? AND u.is_active = 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['username']  = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role']      = $user['role'];
            $_SESSION['client_id'] = $user['client_id'];

            header('Location: ' . ($user['role'] === 'admin' ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/client/dashboard.php'));
            exit;
        } else {
            $error = 'Invalid username or password.';
        }
    } else {
        $error = 'Please enter both username and password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Login — <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"/>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Mono:wght@300;400;500&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet"/>
<link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css"/>
</head>
<body>
<div class="login-wrap">
  <div class="login-box">
    <div class="login-logo">
      <img src="<?= ASSET_URL ?>/public/assets/logo-do-better.svg" class="login-brand-logo" alt="Do better"/>
      <div class="login-tagline">Cannabis Competitive Intelligence Platform</div>
    </div>

    <?php if ($error): ?>
    <div class="flash flash-error" style="margin-bottom:20px;">
      <?= e($error) ?>
    </div>
    <?php endif; ?>

    <form method="POST">
      <div class="form-group">
        <label class="form-label">Username</label>
        <input type="text" name="username" class="form-control" placeholder="Enter your username"
               value="<?= e($_POST['username'] ?? '') ?>" autocomplete="username" required/>
      </div>
      <div class="form-group">
        <label class="form-label">Password</label>
        <input type="password" name="password" class="form-control" placeholder="••••••••" autocomplete="current-password" required/>
      </div>
      <button type="submit" class="btn btn-primary btn-lg" style="width:100%;justify-content:center;">
        Sign In →
      </button>
    </form>

    <div style="margin-top:24px;padding-top:20px;border-top:1px solid var(--border);">
      <div style="font-size:11px;color:var(--text3);margin-bottom:8px;text-transform:uppercase;letter-spacing:0.5px;font-weight:600;">Demo Accounts</div>
      <div style="font-family:var(--font-mono);font-size:12px;color:var(--text2);line-height:2;">
        <div>⚡ <strong>admin</strong> / admin123</div>
        <div>👤 <strong>gynsyng</strong> / client123</div>
        <div>👤 <strong>root22</strong> / client123</div>
      </div>
    </div>
  </div>
</div>
</body>
</html>
