<?php
// public/api/get_competitors.php
require_once __DIR__ . '/../../includes/config.php';
header('Content-Type: application/json');

requireLogin();
$clientId = (int)($_GET['client_id'] ?? 0);
if (!$clientId) { echo '[]'; exit; }

// If not admin, restrict to own client
$user = currentUser();
if (!isAdmin() && $user['client_id'] != $clientId) {
    echo '[]'; exit;
}

$db = getDB();
$stmt = $db->prepare("SELECT id, name FROM competitors WHERE client_id = ? ORDER BY name");
$stmt->execute([$clientId]);
echo json_encode($stmt->fetchAll());