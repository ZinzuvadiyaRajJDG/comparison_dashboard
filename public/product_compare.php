<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/ComparisonEngine.php';
require_once __DIR__ . '/../includes/SheetNormalizer.php';

requireLogin();
$db = getDB();
$user = currentUser();

function moneyValue($value): string {
    return $value === null || $value === '' ? '-' : '$' . number_format((float)$value, 2);
}

function loadCompareUpload(PDO $db, int $uploadId): ?array {
    $stmt = $db->prepare("
        SELECT u.*, cl.name AS client_name, co.name AS competitor_name
        FROM uploads u
        JOIN clients cl ON cl.id = u.client_id
        JOIN competitors co ON co.id = u.competitor_id
        WHERE u.id = ?
    ");
    $stmt->execute([$uploadId]);
    return $stmt->fetch() ?: null;
}

function loadSheetProducts(PDO $db, int $uploadId, string $sheet): array {
    $stmt = $db->prepare("
        SELECT *
        FROM products
        WHERE upload_id = ?
        ORDER BY row_order, id
    ");
    $stmt->execute([$uploadId]);

    return array_values(array_filter($stmt->fetchAll(), function ($product) use ($sheet) {
        return SheetNormalizer::equals($product['sheet_name'] ?? '', $sheet);
    }));
}

$clientId = (int)($_GET['client_id'] ?? 0);
$sheet = trim($_GET['sheet'] ?? '');
$baseUploadId = (int)($_GET['base_upload_id'] ?? 0);
$competitorUploadId = (int)($_GET['competitor_upload_id'] ?? 0);
$date = trim($_GET['date'] ?? '');

if (!$clientId || $sheet === '' || !$baseUploadId || !$competitorUploadId) {
    setFlash('error', 'Missing product comparison details.');
    header('Location: ' . BASE_URL . '/compare.php');
    exit;
}

if (!isAdmin() && (int)$user['client_id'] !== $clientId) {
    setFlash('error', 'Access denied.');
    header('Location: ' . BASE_URL . '/client/dashboard.php');
    exit;
}

$baseUpload = loadCompareUpload($db, $baseUploadId);
$competitorUpload = loadCompareUpload($db, $competitorUploadId);

if (!$baseUpload || !$competitorUpload || (int)$baseUpload['client_id'] !== $clientId || (int)$competitorUpload['client_id'] !== $clientId) {
    setFlash('error', 'Upload comparison is invalid.');
    header('Location: ' . BASE_URL . '/compare.php?client_id=' . $clientId . '&date=' . urlencode($date));
    exit;
}

$baseProducts = loadSheetProducts($db, $baseUploadId, $sheet);
$competitorProducts = loadSheetProducts($db, $competitorUploadId, $sheet);
$comparison = ComparisonEngine::compare(
    $baseProducts,
    $competitorProducts,
    $baseUpload['competitor_name'],
    $competitorUpload['competitor_name']
);
$rows = $comparison['rows'];
$stats = $comparison['stats'];

$backUrl = BASE_URL . '/compare.php?client_id=' . $clientId . '&date=' . urlencode($date);

renderHeader('Product Compare', 'compare');
?>

<div class="page-header flex-between">
  <div>
    <div class="page-title">Product Compare</div>
    <div class="page-subtitle">
      <?= e($sheet) ?> - <?= e($baseUpload['competitor_name']) ?> vs <?= e($competitorUpload['competitor_name']) ?>
    </div>
  </div>
  <a href="<?= $backUrl ?>" class="btn btn-ghost btn-sm">Back to Compare</a>
</div>

<div class="card mb-3">
  <div class="grid-4">
    <div>
      <div class="form-label">Client Site</div>
      <div style="font-weight:700;"><?= e($baseUpload['competitor_name']) ?></div>
    </div>
    <div>
      <div class="form-label">Competitor</div>
      <div style="font-weight:700;"><?= e($competitorUpload['competitor_name']) ?></div>
    </div>
    <div>
      <div class="form-label">Category</div>
      <div class="mono"><?= e($sheet) ?></div>
    </div>
    <div>
      <div class="form-label">Rows</div>
      <div class="mono"><?= count($rows) ?></div>
    </div>
  </div>
</div>

<div class="grid-4 mb-3">
  <div class="stat-card"><div class="stat-value"><?= count($baseProducts) ?></div><div class="stat-label"><?= e($baseUpload['competitor_name']) ?> Items</div></div>
  <div class="stat-card"><div class="stat-value"><?= count($competitorProducts) ?></div><div class="stat-label"><?= e($competitorUpload['competitor_name']) ?> Items</div></div>
  <div class="stat-card"><div class="stat-value"><?= $stats['matched'] ?></div><div class="stat-label">Matched</div></div>
  <div class="stat-card"><div class="stat-value"><?= $stats['possible_matches'] ?></div><div class="stat-label">Possible Matches</div></div>
</div>

<div class="grid-4 mb-3">
  <div class="stat-card"><div class="stat-value"><?= $stats['base_only'] ?></div><div class="stat-label"><?= e($baseUpload['competitor_name']) ?> Only</div></div>
  <div class="stat-card"><div class="stat-value"><?= $stats['competitor_only'] ?></div><div class="stat-label"><?= e($competitorUpload['competitor_name']) ?> Only</div></div>
  <div class="stat-card"><div class="stat-value"><?= count($rows) ?></div><div class="stat-label">Compared Rows</div></div>
  <div class="stat-card"><div class="stat-value"><?= e($sheet) ?></div><div class="stat-label">Sheet</div></div>
</div>

<div class="card" style="padding:0;overflow:hidden;">
  <div class="table-toolbar">
    <input class="table-search" type="text" placeholder="Search products..." data-table="#product-compare-table" data-count="#product-compare-count">
    <span class="table-count" id="product-compare-count"><?= count($rows) ?> rows</span>
  </div>
  <div class="table-wrapper">
    <table id="product-compare-table" class="product-compare-table">
      <thead>
        <tr>
          <th data-sort="status">Status</th>
          <th data-sort="score" data-type="num">Match Score</th>
          <th data-sort="name">Product</th>
          <th><?= e($baseUpload['competitor_name']) ?> Brand</th>
          <th><?= e($baseUpload['competitor_name']) ?> Weight</th>
          <th><?= e($baseUpload['competitor_name']) ?> Normalized Name</th>
          <th><?= e($baseUpload['competitor_name']) ?> Price</th>
          <th><?= e($competitorUpload['competitor_name']) ?> Brand</th>
          <th><?= e($competitorUpload['competitor_name']) ?> Weight</th>
          <th><?= e($competitorUpload['competitor_name']) ?> Normalized Name</th>
          <th><?= e($competitorUpload['competitor_name']) ?> Price</th>
          <th>Price Diff</th>
          <th>THC</th>
          <th>Type</th>
          <th>Strain</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $row):
            $base = $row['base_product'];
            $competitor = $row['competitor_product'];
            $baseParsed = $row['base_parsed'] ?? [];
            $competitorParsed = $row['competitor_parsed'] ?? [];
            $statusClass = $row['status'] === 'Matched'
                ? 'badge-green'
                : ($row['status'] === 'Possible Match' ? 'badge-amber' : 'badge-blue');
            $diffClass = $row['price_diff'] === null || abs((float)$row['price_diff']) < 0.01
                ? 'diff-eq'
                : ($row['price_diff'] > 0 ? 'diff-up' : 'diff-down');
        ?>
        <tr class="<?= e($row['row_class']) ?>">
          <td data-col="status"><span class="badge <?= $statusClass ?>"><?= e($row['status']) ?></span><?= $row['missing_label'] !== '' ? '<div class="text-muted" style="font-size:11px;margin-top:4px;">' . e($row['missing_label']) . '</div>' : '' ?></td>
          <td data-col="score" class="mono"><?= number_format((float)$row['match_score'], 1) ?>%</td>
          <td data-col="name" style="font-weight:700;"><?= e($row['display_name']) ?></td>
          <td class="text-muted"><?= e($baseParsed['brand'] ?? ($base['brand'] ?? '-')) ?></td>
          <td class="mono"><?= e($baseParsed['weight'] ?? '-') ?></td>
          <td class="mono"><?= e($baseParsed['normalized_name'] ?? '-') ?></td>
          <td class="mono"><?= moneyValue($base['price'] ?? null) ?></td>
          <td class="text-muted"><?= e($competitorParsed['brand'] ?? ($competitor['brand'] ?? '-')) ?></td>
          <td class="mono"><?= e($competitorParsed['weight'] ?? '-') ?></td>
          <td class="mono"><?= e($competitorParsed['normalized_name'] ?? '-') ?></td>
          <td class="mono"><?= moneyValue($competitor['price'] ?? null) ?></td>
          <td class="mono <?= $diffClass ?>"><?= $row['price_diff'] === null ? '-' : (($row['price_diff'] > 0 ? '+' : '') . '$' . number_format((float)$row['price_diff'], 2)) ?></td>
          <td class="mono"><?= e($row['thc']) ?></td>
          <td><?= e($baseParsed['product_type'] ?? $competitorParsed['product_type'] ?? '-') ?></td>
          <td><?= e($row['strain_type']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php renderFooter(); ?>
