<?php
// includes/layout.php

function renderHeader(string $title = '', string $activeNav = ''): void {
    $user = currentUser();
    $dashUrl = $user['role'] === 'admin' ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/client/dashboard.php';
    $flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title><?= e($title ?: APP_NAME) ?> — <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"/>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Mono:wght@300;400;500&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet"/>
<link rel="stylesheet" href="<?= ASSET_URL ?>/css/style.css"/>
<script>window.APP_BASE_URL = <?= json_encode(BASE_URL) ?>;</script>
</head>
<body>

<nav class="navbar">
  <a href="<?= $dashUrl ?>" class="navbar-brand">
    <img src="<?= ASSET_URL ?>/public/assets/logo-do-better.svg" class="brand-logo" alt="Do better"/>
  </a>
  <div class="navbar-links">
    <?php if ($user['role'] === 'admin'): ?>
      <a href="<?= BASE_URL ?>/admin/dashboard.php" class="nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
      <a href="<?= BASE_URL ?>/admin/clients.php" class="nav-link <?= $activeNav === 'clients' ? 'active' : '' ?>">Clients</a>
      <a href="<?= BASE_URL ?>/admin/uploads.php" class="nav-link <?= $activeNav === 'uploads' ? 'active' : '' ?>">All Uploads</a>
      <a href="<?= BASE_URL ?>/admin/compare.php" class="nav-link <?= $activeNav === 'compare' ? 'active' : '' ?>">Compare</a>
    <?php else: ?>
      <a href="<?= BASE_URL ?>/client/dashboard.php" class="nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
      <a href="<?= BASE_URL ?>/client/upload.php" class="nav-link <?= $activeNav === 'upload' ? 'active' : '' ?>">Upload Data</a>
      <a href="<?= BASE_URL ?>/client/compare.php" class="nav-link <?= $activeNav === 'compare' ? 'active' : '' ?>">Compare</a>
    <?php endif; ?>
  </div>
  <div class="navbar-user">
    <span class="user-badge <?= $user['role'] ?>"><?= $user['role'] === 'admin' ? '⚡ Admin' : '👤 Client' ?></span>
    <span class="user-name"><?= e($user['full_name']) ?></span>
    <a href="<?= BASE_URL ?>/logout.php" class="btn-logout">Logout</a>
  </div>
</nav>

<main class="main-content">
<?php if ($flash): ?>
<div class="flash flash-<?= e($flash['type']) ?>">
  <?= e($flash['message']) ?>
  <button class="flash-close" onclick="this.parentElement.remove()">×</button>
</div>
<?php endif; ?>
<?php
}

function renderFooter(): void {
?>
</main>
<footer class="site-footer">
  <span><?= APP_NAME ?> v<?= APP_VERSION ?> — Cannabis Competitive Intelligence</span>
</footer>
<script src="<?= ASSET_URL ?>/js/app.js"></script>
</body>
</html>
<?php
}
