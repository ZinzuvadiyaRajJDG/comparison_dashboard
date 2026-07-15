<?php
// public/admin/uploads.php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/layout.php';

requireAdmin();
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_upload') {
    $uploadId = (int)($_POST['upload_id'] ?? 0);

    if (!$uploadId) {
        setFlash('error', 'Invalid upload selected.');
        header('Location: ' . BASE_URL . '/admin/uploads.php');
        exit;
    }

    try {
        $stmt = $db->prepare("SELECT filename, original_filename FROM uploads WHERE id = ?");
        $stmt->execute([$uploadId]);
        $upload = $stmt->fetch();

        if (!$upload) {
            setFlash('error', 'Upload not found.');
        } else {
            $db->beginTransaction();
            $deleteStmt = $db->prepare("DELETE FROM uploads WHERE id = ?");
            $deleteStmt->execute([$uploadId]);
            $db->commit();

            $filePath = UPLOAD_DIR . $upload['filename'];
            if ($upload['filename'] && is_file($filePath)) {
                unlink($filePath);
            }

            setFlash('success', 'Upload deleted: ' . $upload['original_filename']);
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        setFlash('error', 'Delete failed: ' . $e->getMessage());
    }

    $qs = $_GET ? '?' . http_build_query($_GET) : '';
    header('Location: ' . BASE_URL . '/admin/uploads.php' . $qs);
    exit;
}

// Filters
$filterClient   = (int)($_GET['client_id'] ?? 0);
$filterComp     = (int)($_GET['competitor_id'] ?? 0);
$filterDate     = trim($_GET['date'] ?? '');

$where  = ['1=1'];
$params = [];
if ($filterClient) { $where[] = 'u.client_id = ?'; $params[] = $filterClient; }
if ($filterComp)   { $where[] = 'u.competitor_id = ?'; $params[] = $filterComp; }
if ($filterDate)   { $where[] = 'u.upload_date = ?'; $params[] = $filterDate; }
$whereSQL = implode(' AND ', $where);

$uploads = $db->prepare("
    SELECT u.*, cl.name AS client_name, co.name AS competitor_name,
           (SELECT COUNT(*) FROM products p WHERE p.upload_id = u.id) AS product_count
    FROM uploads u
    JOIN clients cl ON cl.id = u.client_id
    JOIN competitors co ON co.id = u.competitor_id
    WHERE {$whereSQL}
    ORDER BY u.created_at DESC
");
$uploads->execute($params);
$uploads = $uploads->fetchAll();

$clients = $db->query("SELECT id, name FROM clients ORDER BY name")->fetchAll();

renderHeader('All Uploads', 'uploads');
?>

<div class="page-header flex-between">
  <div>
    <div class="page-title">📁 All Uploads</div>
    <div class="page-subtitle"><?= count($uploads) ?> upload records</div>
  </div>
  <a href="<?= BASE_URL ?>/admin/upload.php" class="btn btn-primary">+ New Upload</a>
</div>

<!-- Filters -->
<div class="card mb-3">
  <form method="GET" class="flex gap-2" style="flex-wrap:wrap;align-items:flex-end;">
    <div class="form-group mb-0">
      <label class="form-label">Client</label>
      <select name="client_id" id="client_id" class="form-control" style="width:180px;">
        <option value="">All Clients</option>
        <?php foreach ($clients as $c): ?>
        <option value="<?= $c['id'] ?>" <?= $filterClient == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group mb-0">
      <label class="form-label">Competitor</label>
      <select name="competitor_id" id="competitor_id" class="form-control" style="width:180px;" <?= !$filterClient ? 'disabled' : '' ?>>
        <option value="">All Competitors</option>
        <?php if ($filterClient):
          $comps = $db->prepare("SELECT id, name FROM competitors WHERE client_id = ?");
          $comps->execute([$filterClient]);
          foreach ($comps->fetchAll() as $c):
        ?>
        <option value="<?= $c['id'] ?>" <?= $filterComp == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; endif; ?>
      </select>
    </div>
    <div class="form-group mb-0">
      <label class="form-label">Date</label>
      <input type="date" name="date" class="form-control" style="width:160px;" value="<?= e($filterDate) ?>"/>
    </div>
    <div class="form-group mb-0" style="margin-top:auto;">
      <button type="submit" class="btn btn-secondary">Filter</button>
      <a href="<?= BASE_URL ?>/admin/uploads.php" class="btn btn-ghost">Reset</a>
    </div>
  </form>
</div>

<!-- Table -->
<div class="card" style="padding:0;overflow:hidden;">
  <table>
    <thead>
      <tr>
        <th>#</th>
        <th>Client</th>
        <th>Competitor</th>
        <th>Data Date</th>
        <th>Products</th>
        <th>File</th>
        <th>Uploaded</th>
        <th>Status</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$uploads): ?>
      <tr><td colspan="9" style="text-align:center;padding:48px;color:var(--text3);">No uploads found.</td></tr>
      <?php else: ?>
      <?php foreach ($uploads as $u): ?>
      <tr>
        <td class="mono text-muted" style="font-size:11px;">#<?= $u['id'] ?></td>
        <td style="font-weight:600;"><?= e($u['client_name']) ?></td>
        <td style="color:var(--text2);"><?= e($u['competitor_name']) ?></td>
        <td class="mono" style="font-size:12px;"><?= e(date('M j, Y', strtotime($u['upload_date']))) ?></td>
        <td class="mono" style="font-size:12px;"><?= number_format($u['product_count']) ?></td>
        <td style="font-size:11px;color:var(--text3);max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= e($u['original_filename']) ?>"><?= e($u['original_filename']) ?></td>
        <td class="mono text-muted" style="font-size:11px;"><?= date('M j, H:i', strtotime($u['created_at'])) ?></td>
        <td><span class="badge badge-<?= $u['status'] === 'done' ? 'green' : ($u['status'] === 'error' ? 'red' : 'amber') ?>"><?= $u['status'] ?></span></td>
        <td>
          <div class="flex gap-2">
            <a href="<?= BASE_URL ?>/view_upload.php?id=<?= $u['id'] ?>" class="btn btn-ghost btn-sm">View</a>
            <a href="<?= BASE_URL ?>/compare.php?upload_id=<?= $u['id'] ?>" class="btn btn-secondary btn-sm">Compare</a>
            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this upload and all imported product data? This cannot be undone.');">
              <input type="hidden" name="action" value="delete_upload"/>
              <input type="hidden" name="upload_id" value="<?= (int)$u['id'] ?>"/>
              <button type="submit" class="btn btn-danger btn-sm">Delete</button>
            </form>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php renderFooter(); ?>
