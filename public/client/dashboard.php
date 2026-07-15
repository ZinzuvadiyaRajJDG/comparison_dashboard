<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/layout.php';

requireLogin();
if (isAdmin()) {
    header('Location: ' . BASE_URL . '/admin/dashboard.php');
    exit;
}

$db = getDB();
$user = currentUser();
$clientId = (int)$user['client_id'];

$clientStmt = $db->prepare("SELECT * FROM clients WHERE id = ?");
$clientStmt->execute([$clientId]);
$client = $clientStmt->fetch();

$statsStmt = $db->prepare("
    SELECT
      COUNT(*) AS uploads,
      COALESCE(SUM((SELECT COUNT(*) FROM products p WHERE p.upload_id = u.id)), 0) AS products,
      COUNT(DISTINCT competitor_id) AS competitors
    FROM uploads u
    WHERE u.client_id = ?
");
$statsStmt->execute([$clientId]);
$stats = $statsStmt->fetch();

$uploadsStmt = $db->prepare("
    SELECT u.*, co.name AS competitor_name,
           (SELECT COUNT(*) FROM products p WHERE p.upload_id = u.id) AS product_count
    FROM uploads u
    JOIN competitors co ON co.id = u.competitor_id
    WHERE u.client_id = ?
    ORDER BY u.created_at DESC
    LIMIT 20
");
$uploadsStmt->execute([$clientId]);
$uploads = $uploadsStmt->fetchAll();

renderHeader('Client Dashboard', 'dashboard');
?>

<div class="page-header flex-between">
  <div>
    <div class="page-title"><?= e($client['name'] ?? 'Client') ?> Dashboard</div>
    <div class="page-subtitle">Your competitor upload history and product data.</div>
  </div>
  <a href="<?= BASE_URL ?>/client/upload.php" class="btn btn-primary">Upload Data</a>
</div>

<div class="grid-3 mb-3">
  <div class="stat-card"><div class="stat-value"><?= (int)$stats['uploads'] ?></div><div class="stat-label">Uploads</div></div>
  <div class="stat-card"><div class="stat-value"><?= number_format((int)$stats['products']) ?></div><div class="stat-label">Products</div></div>
  <div class="stat-card"><div class="stat-value"><?= (int)$stats['competitors'] ?></div><div class="stat-label">Competitors</div></div>
</div>

<div class="card" style="padding:0;overflow:hidden;">
  <table>
    <thead>
      <tr><th>#</th><th>Competitor</th><th>Data Date</th><th>Products</th><th>File</th><th>Status</th><th>Actions</th></tr>
    </thead>
    <tbody>
      <?php if (!$uploads): ?>
      <tr><td colspan="7" style="text-align:center;padding:48px;color:var(--text3);">No uploads yet.</td></tr>
      <?php else: foreach ($uploads as $u): ?>
      <tr>
        <td class="mono text-muted">#<?= (int)$u['id'] ?></td>
        <td style="font-weight:600;"><?= e($u['competitor_name']) ?></td>
        <td class="mono"><?= e(date('M j, Y', strtotime($u['upload_date']))) ?></td>
        <td class="mono"><?= number_format((int)$u['product_count']) ?></td>
        <td class="text-muted" style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= e($u['original_filename']) ?></td>
        <td><span class="badge badge-<?= $u['status'] === 'done' ? 'green' : ($u['status'] === 'error' ? 'red' : 'amber') ?>"><?= e($u['status']) ?></span></td>
        <td>
          <div class="flex gap-2">
            <a href="<?= BASE_URL ?>/view_upload.php?id=<?= (int)$u['id'] ?>" class="btn btn-ghost btn-sm">View</a>
            <a href="<?= BASE_URL ?>/compare.php?upload_id=<?= (int)$u['id'] ?>" class="btn btn-secondary btn-sm">Compare</a>
          </div>
        </td>
      </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<?php renderFooter(); ?>
