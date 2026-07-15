<?php
// public/admin/upload.php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/layout.php';

requireAdmin();
$db = getDB();

$clients = $db->query("SELECT id, name FROM clients ORDER BY name")->fetchAll();

renderHeader('Upload Data', 'uploads');
?>

<div class="page-header">
  <div class="page-title">📤 Upload Competitor Data</div>
  <div class="page-subtitle">Import an XLSX file to track competitive pricing and products</div>
</div>

<div class="upload-wizard">
  <!-- Steps -->
  <div class="steps mb-3">
    <div class="step done">
      <div class="step-num">✓</div>
      <div class="step-label">Admin Login</div>
    </div>
    <div class="step active">
      <div class="step-num">2</div>
      <div class="step-label">Select Client & Competitor</div>
    </div>
    <div class="step">
      <div class="step-num">3</div>
      <div class="step-label">Upload XLSX</div>
    </div>
  </div>

  <div class="wizard-card">
    <form method="POST" action="<?= BASE_URL ?>/upload_process.php" enctype="multipart/form-data" id="upload-form">

      <!-- Step 1: Client -->
      <div class="form-group">
        <label class="form-label">Step 1 — Select Client</label>
        <select name="client_id" id="client_id" class="form-control" required>
          <option value="">— Choose a client —</option>
          <?php foreach ($clients as $c): ?>
          <option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Step 2: Competitor -->
      <div class="form-group">
        <label class="form-label">Step 2 — Select Competitor Site</label>
        <select name="competitor_id" id="competitor_id" class="form-control" disabled required>
          <option value="">— Select Client First —</option>
        </select>
        <div style="font-size:11px;color:var(--text3);margin-top:5px;">Competitors are linked to the selected client.</div>
      </div>

      <!-- Date -->
      <div class="form-group">
        <label class="form-label">Data Date</label>
        <input type="date" name="upload_date" class="form-control" value="<?= date('Y-m-d') ?>" required/>
        <div style="font-size:11px;color:var(--text3);margin-top:5px;">Date when this data was collected from the competitor's site.</div>
      </div>

      <!-- Step 3: File -->
      <div class="form-group">
        <label class="form-label">Step 3 — Upload XLSX File</label>
        <div class="file-drop">
          <input type="file" name="xlsx_file" accept=".xlsx,.xls" required/>
          <span class="file-drop-icon">📊</span>
          <div class="file-drop-text">Drop XLSX file here or click to browse</div>
          <div class="file-drop-hint">Supports .xlsx and .xls — same format as Gynsyng sample</div>
          <div class="file-selected" style="display:none;"></div>
        </div>
      </div>

      <!-- Notes -->
      <div class="form-group">
        <label class="form-label">Notes (optional)</label>
        <textarea name="notes" class="form-control" rows="2" placeholder="e.g. Holiday sale pricing, Weekend snapshot..."></textarea>
      </div>

      <div class="progress" id="upload-progress" style="display:none;">
        <div class="progress-bar" style="width:0%;"></div>
      </div>

      <div class="flex-between mt-2">
        <a href="<?= BASE_URL ?>/admin/dashboard.php" class="btn btn-ghost">Cancel</a>
        <button type="submit" class="btn btn-primary btn-lg" onclick="document.getElementById('upload-progress').style.display='block'">
          📤 Upload & Process
        </button>
      </div>
    </form>
  </div>
</div>

<?php renderFooter(); ?>