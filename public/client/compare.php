<?php
require_once __DIR__ . '/../../includes/config.php';
requireLogin();
header('Location: ' . BASE_URL . '/compare.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
exit;
