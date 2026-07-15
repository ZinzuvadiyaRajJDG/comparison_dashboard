<?php
// public/upload_process.php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/XlsxParser.php';

requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/client/upload.php');
    exit;
}

$user     = currentUser();
$clientId = (int)($_POST['client_id'] ?? 0);
$compId   = (int)($_POST['competitor_id'] ?? 0);
$notes    = trim($_POST['notes'] ?? '');
$date     = trim($_POST['upload_date'] ?? date('Y-m-d'));

// Validate
if (!$clientId || !$compId) {
    setFlash('error', 'Please select a client and competitor.');
    header('Location: ' . BASE_URL . (isAdmin() ? '/admin/upload.php' : '/client/upload.php'));
    exit;
}

// Clients can only upload for their own ID
if (!isAdmin() && $user['client_id'] != $clientId) {
    setFlash('error', 'Unauthorized.');
    header('Location: ' . BASE_URL . '/client/upload.php');
    exit;
}

$db = getDB();
$compCheck = $db->prepare("SELECT COUNT(*) FROM competitors WHERE id = ? AND client_id = ?");
$compCheck->execute([$compId, $clientId]);
if (!$compCheck->fetchColumn()) {
    setFlash('error', 'Selected competitor does not belong to the selected client.');
    header('Location: ' . BASE_URL . (isAdmin() ? '/admin/upload.php' : '/client/upload.php'));
    exit;
}

// File validation
$file = $_FILES['xlsx_file'] ?? null;
if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
    setFlash('error', 'File upload failed. Please try again.');
    header('Location: ' . BASE_URL . (isAdmin() ? '/admin/upload.php' : '/client/upload.php'));
    exit;
}

$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['xlsx', 'xls'])) {
    setFlash('error', 'Only .xlsx or .xls files are allowed.');
    header('Location: ' . BASE_URL . (isAdmin() ? '/admin/upload.php' : '/client/upload.php'));
    exit;
}

// Save file
if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
$newFilename = 'upload_' . $clientId . '_' . $compId . '_' . date('Ymd_His') . '_' . uniqid() . '.' . $ext;
$destPath = UPLOAD_DIR . $newFilename;
if (!move_uploaded_file($file['tmp_name'], $destPath)) {
    setFlash('error', 'Failed to save the uploaded file.');
    header('Location: ' . BASE_URL . (isAdmin() ? '/admin/upload.php' : '/client/upload.php'));
    exit;
}

try {
    $db->beginTransaction();

    // Insert upload record
    $stmt = $db->prepare("INSERT INTO uploads (client_id, competitor_id, uploaded_by, filename, original_filename, file_size, upload_date, notes, status) VALUES (?,?,?,?,?,?,?,?,'processing')");
    $stmt->execute([$clientId, $compId, $user['id'], $newFilename, $file['name'], $file['size'], $date, $notes]);
    $uploadId = (int)$db->lastInsertId();

    // Parse XLSX
    $sheetsData = XlsxParser::parse($destPath);

    if (!$sheetsData) {
        throw new Exception('Could not parse the XLSX file. Please check its format.');
    }

    // Insert products
    $insertStmt = $db->prepare("
        INSERT INTO products (upload_id, sheet_name, product_url, image_url, name, brand, strain_type, thc, terpenes, cbd, price, original_price, discount, badge, special_offer, row_order)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $rowOrder = 0;
    foreach ($sheetsData as $sheetName => $rows) {
        foreach ($rows as $row) {
            $insertStmt->execute([
                $uploadId,
                $sheetName,
                $row['product_url']    ?? null,
                $row['image_url']      ?? null,
                $row['name']           ?? null,
                $row['brand']          ?? null,
                $row['strain_type']    ?? null,
                $row['thc']            ?? null,
                $row['terpenes']       ?? null,
                $row['cbd']            ?? null,
                $row['price']          ?? null,
                $row['original_price'] ?? null,
                $row['discount']       ?? null,
                $row['badge']          ?? null,
                $row['special_offer']  ?? null,
                $rowOrder++,
            ]);
        }
    }

    // Mark done
    $db->prepare("UPDATE uploads SET status='done' WHERE id=?")->execute([$uploadId]);

    $db->commit();

    setFlash('success', 'Upload successful! ' . array_sum(array_map('count', $sheetsData)) . ' products imported across ' . count($sheetsData) . ' categories.');
    header('Location: ' . BASE_URL . '/view_upload.php?id=' . $uploadId);
    exit;

} catch (Exception $e) {
    $db->rollBack();
    // Mark error
    if (isset($uploadId)) {
        $db->prepare("UPDATE uploads SET status='error' WHERE id=?")->execute([$uploadId]);
    }
    setFlash('error', 'Processing error: ' . $e->getMessage());
    header('Location: ' . BASE_URL . (isAdmin() ? '/admin/upload.php' : '/client/upload.php'));
    exit;
}
