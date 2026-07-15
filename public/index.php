<?php
require_once __DIR__ . '/../includes/config.php';

if (!isLoggedIn()) {
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

header('Location: ' . (isAdmin() ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/client/dashboard.php'));
exit;
