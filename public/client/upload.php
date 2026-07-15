<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/layout.php';

requireLogin();
if (isAdmin()) {
    header('Location: ' . BASE_URL . '/admin/upload.php');
    exit;
}

$db = getDB();
$user = currentUser();
$clientId = (int)$user['client_id'];

$clientStmt = $db->prepare("SELECT id, name FROM clients WHERE id = ?");
$clientStmt->execute([$clientId]);
$client = $clientStmt->fetch();

renderHeader('Upload Data', 'upload');
?>

<div class="page-header">
  <div class="page-title">Upload Competitor Data</div>
  <div class="page-subtitle">Choose a competitor, select the data date, and import the XLSX file.</div>
</div>

<div class="upload-wizard">
  <div class="wizard-card">
    <form method="POST" action="<?= BASE_URL ?>/upload_process.php" enctype="multipart/form-data" id="upload-form">
      <div class="form-group">
        <label class="form-label">Step 1 - Client</label>
        <select name="client_id" id="client_id" class="form-control" required>
          <option value="<?= (int)$client['id'] ?>" selected><?= e($client['name']) ?></option>
        </select>
      </div>

      <div class="form-group">
        <label class="form-label">Step 2 - Competitor Site</label>
        <select name="competitor_id" id="competitor_id" class="form-control" required>
          <option value="">Choose competitor</option>
          <?php
          $comps = $db->prepare("SELECT id, name FROM competitors WHERE client_id = ? ORDER BY name");
          $comps->execute([$clientId]);
          foreach ($comps->fetchAll() as $c):
          ?>
          <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label class="form-label">Data Date</label>
        <input type="date" name="upload_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
      </div>

      <div class="form-group">
        <label class="form-label">Step 3 - XLSX File</label>
        <div class="file-drop">
          <input type="file" name="xlsx_file" accept=".xlsx,.xls" required>
          <span class="file-drop-icon">XLSX</span>
          <div class="file-drop-text">Drop XLSX file here or click to browse</div>
          <div class="file-drop-hint">Supports .xlsx and .xls files.</div>
          <div class="file-selected" style="display:none;"></div>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Notes</label>
        <textarea name="notes" class="form-control" rows="2" placeholder="Optional upload notes"></textarea>
      </div>

      <div class="progress" id="upload-progress" style="display:none;"><div class="progress-bar" style="width:0%;"></div></div>

      <div class="flex-between mt-2">
        <a href="<?= BASE_URL ?>/client/dashboard.php" class="btn btn-ghost">Cancel</a>
        <button type="submit" class="btn btn-primary btn-lg" onclick="document.getElementById('upload-progress').style.display='block'">Upload & Process</button>
      </div>
    </form>
  </div>
</div>

<?php renderFooter(); ?>
