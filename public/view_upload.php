<?php
// public/view_upload.php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/render_tabs.php';

requireLogin();
$user = currentUser();

$uploadId = (int)($_GET['id'] ?? 0);
if (!$uploadId) { header('Location: ' . BASE_URL . (isAdmin() ? '/admin/uploads.php' : '/client/dashboard.php')); exit; }

$db = getDB();

// Load upload with join
$stmt = $db->prepare("
    SELECT u.*, cl.name AS client_name, co.name AS competitor_name, us.full_name AS uploader_name
    FROM uploads u
    JOIN clients cl ON cl.id = u.client_id
    JOIN competitors co ON co.id = u.competitor_id
    JOIN users us ON us.id = u.uploaded_by
    WHERE u.id = ?
");
$stmt->execute([$uploadId]);
$upload = $stmt->fetch();

if (!$upload) { setFlash('error', 'Upload not found.'); header('Location: ' . BASE_URL . '/admin/uploads.php'); exit; }

// Access control
if (!isAdmin() && $user['client_id'] != $upload['client_id']) {
    setFlash('error', 'Access denied.'); header('Location: ' . BASE_URL . '/client/dashboard.php'); exit;
}

// Product counts per sheet
$sheetCounts = $db->prepare("SELECT sheet_name, COUNT(*) AS cnt FROM products WHERE upload_id = ? GROUP BY sheet_name");
$sheetCounts->execute([$uploadId]);
$counts = array_column($sheetCounts->fetchAll(), 'cnt', 'sheet_name');
$totalProducts = array_sum($counts);

renderHeader("Upload #{$uploadId} — {$upload['client_name']} vs {$upload['competitor_name']}", '');
?>

<div class="page-header flex-between">
  <div>
    <div class="page-title">📊 Upload #<?= $uploadId ?></div>
    <div class="page-subtitle">
      <span class="badge badge-blue"><?= e($upload['client_name']) ?></span>
      <span style="color:var(--text3);margin:0 6px;">vs</span>
      <span class="badge badge-amber"><?= e($upload['competitor_name']) ?></span>
      &nbsp;·&nbsp; <?= e(date('M j, Y', strtotime($upload['upload_date']))) ?>
      &nbsp;·&nbsp; <span class="mono text-muted"><?= $totalProducts ?> products</span>
    </div>
  </div>
  <div class="flex gap-2">
    <?php if (isAdmin()): ?>
    <a href="<?= BASE_URL ?>/admin/uploads.php" class="btn btn-ghost btn-sm">← All Uploads</a>
    <?php else: ?>
    <a href="<?= BASE_URL ?>/client/dashboard.php" class="btn btn-ghost btn-sm">← Dashboard</a>
    <?php endif; ?>
    <a href="<?= BASE_URL ?>/compare.php?upload_id=<?= $uploadId ?>" class="btn btn-secondary btn-sm">⚖️ Compare View</a>
  </div>
</div>

<!-- Upload meta info -->
<div class="card mb-3">
  <div class="grid-4">
    <div>
      <div class="form-label">Client</div>
      <div style="font-weight:600;"><?= e($upload['client_name']) ?></div>
    </div>
    <div>
      <div class="form-label">Competitor</div>
      <div style="font-weight:600;"><?= e($upload['competitor_name']) ?></div>
    </div>
    <div>
      <div class="form-label">Upload Date</div>
      <div style="font-weight:600;"><?= e(date('M j, Y', strtotime($upload['upload_date']))) ?></div>
    </div>
    <div>
      <div class="form-label">Status</div>
      <span class="badge badge-<?= $upload['status'] === 'done' ? 'green' : ($upload['status'] === 'error' ? 'red' : 'amber') ?>">
        <?= strtoupper(e($upload['status'])) ?>
      </span>
    </div>
  </div>
  <?php if ($upload['notes']): ?>
  <div style="margin-top:14px;padding-top:14px;border-top:1px solid var(--border);">
    <div class="form-label">Notes</div>
    <div style="color:var(--text2);font-size:13px;"><?= e($upload['notes']) ?></div>
  </div>
  <?php endif; ?>
</div>

<!-- Tab data view -->
<div class="card" style="padding:0;overflow:hidden;">
  <?php renderProductTabs($db, $uploadId, 'main', 'tbl'); ?>
</div>

<?php renderFooter(); ?>