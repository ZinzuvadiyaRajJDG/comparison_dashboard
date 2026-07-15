<?php
// includes/render_tabs.php

/**
 * Render a tab interface for all sheets in an upload.
 *
 * @param PDO    $db
 * @param int    $uploadId
 * @param string $groupId    Unique string for this tab group (allows multiple on one page)
 * @param string $prefix     CSS prefix for table IDs
 */
function renderProductTabs(PDO $db, int $uploadId, string $groupId = 'main', string $prefix = 'tbl'): void {
    // Get distinct sheets in order
    $stmt = $db->prepare("SELECT sheet_name FROM products WHERE upload_id = ? GROUP BY sheet_name ORDER BY MIN(row_order), sheet_name");
    $stmt->execute([$uploadId]);
    $sheets = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (!$sheets) {
        echo '<div class="empty-state"><div class="empty-state-icon">📭</div><div class="empty-state-text">No product data found for this upload.</div></div>';
        return;
    }

    // Sheet order matching the original XLSX
    $sheetOrder = [
        'Flower 1g','Flower 3.5g','Flower 7g','Flower 14g','Flower 28g',
        'Preroll 1g','Preroll 2.5g',
        'Vapes Disposable 0.5g','Vapes Disposable 1g','Vapes Disposable 2g',
        'Vapes Non-disposable 0.5g','Vapes Non-disposable 1g','Vapes Non-disposable 2g',
        'Edible 10 pack gummies'
    ];
    usort($sheets, function ($a, $b) use ($sheetOrder) {
        $ai = array_search($a, $sheetOrder);
        $bi = array_search($b, $sheetOrder);
        $ai = $ai === false ? 99 : $ai;
        $bi = $bi === false ? 99 : $bi;
        return $ai - $bi;
    });

    // ── TAB BAR ──
    echo "<div data-tab-group=\"{$groupId}\" class=\"tabs-wrapper mb-0\">";
    echo '<div class="tabs-scroll">';
    $first = true;
    foreach ($sheets as $sheet) {
        $tabId = 'tab-' . $groupId . '-' . preg_replace('/[^a-z0-9]/', '', strtolower($sheet));
        $active = $first ? 'active' : '';
        echo "<button class=\"tab-btn {$active}\" data-tab=\"{$tabId}\">" . e($sheet) . "</button>";
        $first = false;
    }
    echo '</div></div>';

    // ── TAB PANELS ──
    echo "<div data-tab-content=\"{$groupId}\">";
    $first = true;
    foreach ($sheets as $sheet) {
        $tabId = 'tab-' . $groupId . '-' . preg_replace('/[^a-z0-9]/', '', strtolower($sheet));
        $active = $first ? 'active' : '';
        $tableId = $prefix . '_' . preg_replace('/[^a-z0-9]/', '', strtolower($sheet));

        // Fetch products for this sheet
        $pStmt = $db->prepare("SELECT * FROM products WHERE upload_id = ? AND sheet_name = ? ORDER BY row_order");
        $pStmt->execute([$uploadId, $sheet]);
        $products = $pStmt->fetchAll();

        echo "<div class=\"tab-panel {$active}\" data-panel=\"{$tabId}\">";
        renderProductTable($products, $tableId, $sheet);
        echo '</div>';
        $first = false;
    }
    echo '</div>';
}

function renderProductTable(array $products, string $tableId, string $sheet): void {
    $count = count($products);
    ?>
    <div class="table-toolbar">
      <div style="display:flex;align-items:center;gap:8px;">
        <input class="table-search" type="text" placeholder="Search products..." data-table="#<?= e($tableId) ?>" data-count="#count-<?= e($tableId) ?>"/>
      </div>
      <span class="table-count" id="count-<?= e($tableId) ?>"><?= $count ?> products</span>
    </div>
    <div class="table-wrapper">
      <table id="<?= e($tableId) ?>">
        <thead>
          <tr>
            <th style="width:50px;">Img</th>
            <th data-sort="name">Product Name</th>
            <th data-sort="brand">Brand</th>
            <th data-sort="strain">Strain</th>
            <th data-sort="thc">THC</th>
            <th data-sort="terps">Terpenes</th>
            <th data-sort="price" data-type="num">Price</th>
            <th data-sort="orig" data-type="num">Orig. Price</th>
            <th data-sort="disc">Discount</th>
            <th data-sort="badge">Badge</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$products): ?>
          <tr><td colspan="10" style="text-align:center;color:var(--text3);padding:40px;">No products in this category.</td></tr>
          <?php else: ?>
          <?php foreach ($products as $p): ?>
          <tr>
            <td>
              <?php if (!empty($p['image_url'])): ?>
                <img src="<?= e($p['image_url']) ?>" class="product-img" alt="" loading="lazy" onerror="this.style.display='none';this.nextElementSibling.style.display='flex'"/>
                <div class="product-img-placeholder" style="display:none;">🌿</div>
              <?php else: ?>
                <div class="product-img-placeholder">🌿</div>
              <?php endif; ?>
            </td>
            <td>
              <?php if (!empty($p['product_url'])): ?>
                <a href="<?= e($p['product_url']) ?>" target="_blank" class="product-link" data-col="name" title="<?= e($p['name']) ?>"><?= e($p['name'] ?: '—') ?></a>
              <?php else: ?>
                <span class="product-link" data-col="name"><?= e($p['name'] ?: '—') ?></span>
              <?php endif; ?>
            </td>
            <td data-col="brand" style="color:var(--text2);font-size:12px;"><?= e($p['brand'] ?: '—') ?></td>
            <td data-col="strain"><?= renderStrainBadge($p['strain_type']) ?></td>
            <td data-col="thc" class="potency"><?php if (!empty($p['thc'])): ?><strong><?= e($p['thc']) ?></strong><?php else: ?>—<?php endif; ?></td>
            <td data-col="terps" class="potency"><?= e($p['terpenes'] ?: '—') ?></td>
            <td data-col="price" class="price-current mono"><?= !empty($p['price']) ? '$' . number_format((float)$p['price'], 2) : '—' ?></td>
            <td data-col="orig"><span class="price-original"><?= !empty($p['original_price']) ? '$' . number_format((float)$p['original_price'], 2) : '' ?></span></td>
            <td data-col="disc"><?php if (!empty($p['discount'])): ?><span class="discount-badge"><?= e($p['discount']) ?></span><?php else: ?>—<?php endif; ?></td>
            <td data-col="badge" style="font-size:12px;color:var(--text3);"><?= e($p['badge'] ?: $p['special_offer'] ?: '—') ?></td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php
}

function renderStrainBadge(?string $strain): string {
    if (!$strain) return '<span class="strain-badge strain-other">—</span>';
    $lower = strtolower(trim($strain));
    $cls = 'strain-other';
    if (str_contains($lower, 'sativa-hybrid') || str_contains($lower, 'sativa hybrid')) $cls = 'strain-sativa-hybrid';
    elseif (str_contains($lower, 'indica-hybrid') || str_contains($lower, 'indica hybrid')) $cls = 'strain-indica-hybrid';
    elseif (str_contains($lower, 'sativa')) $cls = 'strain-sativa';
    elseif (str_contains($lower, 'indica')) $cls = 'strain-indica';
    elseif (str_contains($lower, 'hybrid')) $cls = 'strain-hybrid';
    return '<span class="strain-badge ' . $cls . '">' . e($strain) . '</span>';
}
