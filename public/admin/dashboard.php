<?php
// public/admin/dashboard.php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/layout.php';

requireAdmin();
$db = getDB();

$stats = [
    'clients'   => $db->query("SELECT COUNT(*) FROM clients")->fetchColumn(),
    'uploads'   => $db->query("SELECT COUNT(*) FROM uploads WHERE status='done'")->fetchColumn(),
    'products'  => $db->query("SELECT COUNT(*) FROM products")->fetchColumn(),
    'today'     => $db->query("SELECT COUNT(*) FROM uploads WHERE DATE(created_at)=CURDATE()")->fetchColumn(),
];

$recentUploads = $db->query("
    SELECT u.*, cl.name AS client_name, co.name AS competitor_name, us.full_name AS uploader_name,
           (SELECT COUNT(*) FROM products p WHERE p.upload_id = u.id) AS product_count
    FROM uploads u
    JOIN clients cl ON cl.id = u.client_id
    JOIN competitors co ON co.id = u.competitor_id
    JOIN users us ON us.id = u.uploaded_by
    ORDER BY u.created_at DESC
    LIMIT 10
")->fetchAll();

$clients = $db->query("
    SELECT cl.*, u.username, u.full_name,
           (SELECT COUNT(*) FROM uploads up WHERE up.client_id = cl.id) AS upload_count
    FROM clients cl JOIN users u ON u.id = cl.user_id ORDER BY cl.name
")->fetchAll();

renderHeader('Admin Dashboard', 'dashboard');
?>

<div class="page-header">
  <div class="page-title">⚡ Admin Dashboard</div>
  <div class="page-subtitle">Full platform overview — all clients and competitive data</div>
</div>

<!-- Stats -->
<div class="grid-4 mb-3">
  <div class="stat-card">
    <div class="stat-icon">🏪</div>
    <div class="stat-value"><?= $stats['clients'] ?></div>
    <div class="stat-label">Active Clients</div>
  </div>
  <div class="stat-card">
    <div class="stat-icon">📁</div>
    <div class="stat-value"><?= $stats['uploads'] ?></div>
    <div class="stat-label">Total Uploads</div>
  </div>
  <div class="stat-card">
    <div class="stat-icon">🌿</div>
    <div class="stat-value"><?= number_format($stats['products']) ?></div>
    <div class="stat-label">Products Tracked</div>
  </div>
  <div class="stat-card">
    <div class="stat-icon">📅</div>
    <div class="stat-value"><?= $stats['today'] ?></div>
    <div class="stat-label">Uploads Today</div>
  </div>
</div>

<div class="grid-2 gap-3">
  <!-- Recent Uploads -->
  <div>
    <div class="flex-between mb-2">
      <div style="font-family:var(--font-display);font-weight:700;font-size:15px;">Recent Uploads</div>
      <a href="<?= BASE_URL ?>/admin/uploads.php" class="btn btn-ghost btn-sm">View All</a>
    </div>
    <div class="card" style="padding:0;overflow:hidden;">
      <table>
        <thead>
          <tr>
            <th>Client</th>
            <th>Competitor</th>
            <th>Date</th>
            <th>Products</th>
            <th>Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$recentUploads): ?>
          <tr><td colspan="6" style="text-align:center;padding:30px;color:var(--text3);">No uploads yet.</td></tr>
          <?php else: ?>
          <?php foreach ($recentUploads as $u): ?>
          <tr>
            <td style="font-weight:600;font-size:12px;"><?= e($u['client_name']) ?></td>
            <td style="color:var(--text2);font-size:12px;"><?= e($u['competitor_name']) ?></td>
            <td style="font-family:var(--font-mono);font-size:11px;color:var(--text3);"><?= date('M j', strtotime($u['upload_date'])) ?></td>
            <td style="font-family:var(--font-mono);font-size:12px;"><?= number_format($u['product_count']) ?></td>
            <td><span class="badge badge-<?= $u['status'] === 'done' ? 'green' : 'red' ?>"><?= $u['status'] ?></span></td>
            <td><a href="<?= BASE_URL ?>/view_upload.php?id=<?= $u['id'] ?>" class="btn btn-ghost btn-sm">View</a></td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Clients -->
  <div>
    <div class="flex-between mb-2">
      <div style="font-family:var(--font-display);font-weight:700;font-size:15px;">Clients</div>
      <a href="<?= BASE_URL ?>/admin/clients.php" class="btn btn-ghost btn-sm">Manage</a>
    </div>
    <div class="card" style="padding:0;overflow:hidden;">
      <table>
        <thead>
          <tr><th>Client</th><th>Username</th><th>Uploads</th><th></th></tr>
        </thead>
        <tbody>
          <?php if (!$clients): ?>
          <tr><td colspan="4" style="text-align:center;padding:30px;color:var(--text3);">No clients yet.</td></tr>
          <?php else: ?>
          <?php foreach ($clients as $c): ?>
          <tr>
            <td style="font-weight:600;"><?= e($c['name']) ?></td>
            <td style="font-family:var(--font-mono);font-size:12px;color:var(--text2);"><?= e($c['username']) ?></td>
            <td style="font-family:var(--font-mono);font-size:12px;"><?= $c['upload_count'] ?></td>
            <td><a href="<?= BASE_URL ?>/admin/uploads.php?client_id=<?= $c['id'] ?>" class="btn btn-ghost btn-sm">Uploads</a></td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="mt-2">
      <a href="<?= BASE_URL ?>/admin/upload.php" class="btn btn-primary" style="width:100%;justify-content:center;">
        + Upload New Data
      </a>
    </div>
  </div>
</div>

<?php renderFooter(); ?>