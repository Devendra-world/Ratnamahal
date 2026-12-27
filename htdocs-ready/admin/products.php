<?php
require_once __DIR__ . '/includes/admin-auth.php';
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $act = $_POST['act'] ?? '';
    $pid = (int) ($_POST['product_id'] ?? 0);

    if ($act === 'toggle_active' && $pid > 0) {
        $pdo->prepare('UPDATE products SET is_active = 1 - is_active WHERE id = ?')->execute([$pid]);
        logAdminAction((int) $admin['id'], 'PRODUCT_VISIBILITY', "Toggled visibility for product #{$pid}");
        setFlash('success', 'Product visibility updated.');
    } elseif ($act === 'delete' && $pid > 0) {
        if (!in_array($admin['role'], ['super_admin', 'manager'], true)) {
            renderFriendlyErrorPage(
                403,
                'Permission Required',
                'Only authorized store managers may delete catalog products.',
                'products.php',
                'Back to Products'
            );
        }
        $mediaPaths = [];
        $imgRows = $pdo->prepare('SELECT image_path FROM product_images WHERE product_id = ?');
        $imgRows->execute([$pid]);
        foreach ($imgRows->fetchAll(PDO::FETCH_COLUMN) as $mp) {
            $mediaPaths[] = (string) $mp;
        }
        try {
            $vidRows = $pdo->prepare('SELECT video_path FROM product_videos WHERE product_id = ?');
            $vidRows->execute([$pid]);
            foreach ($vidRows->fetchAll(PDO::FETCH_COLUMN) as $vp) {
                $mediaPaths[] = (string) $vp;
            }
        } catch (PDOException $e) {
            // Ignore if product_videos table has not been migrated yet
        }

        // Refresh schema metadata before delete so FK DELETE_RULE = SET NULL & InnoDB engines are verified live
        $delReadiness   = getInventorySchemaReadiness(true);
        $hasLedgerTable = $delReadiness['has_ledger_table'];
        $isDeleteSafe   = $delReadiness['delete_safe'];

        $delEngineTables = $hasLedgerTable
            ? ['products', 'inventory_movements', 'product_images']
            : ['products', 'product_images'];
        $delEngineCheck = checkTablesInnoDBReadiness($pdo, $delEngineTables);
        if (!$delEngineCheck['ready']) {
            setFlash('error', formatTableEngineReadinessError($delEngineCheck, 'Product deletion'));
            header('Location: products.php');
            exit;
        }

        try {
            $pdo->beginTransaction();

            $pLockStmt = $pdo->prepare('SELECT id, name, sku FROM products WHERE id = ? FOR UPDATE');
            $pLockStmt->execute([$pid]);
            $pSnap = $pLockStmt->fetch();
            if (!$pSnap) {
                $pdo->rollBack();
                setFlash('warning', 'Product was already removed.');
                header('Location: products.php');
                exit;
            }

            $preservedHistoryCount = 0;
            if ($hasLedgerTable) {
                $histChk = $pdo->prepare('SELECT COUNT(*) FROM inventory_movements WHERE product_id = ?');
                $histChk->execute([$pid]);
                $preservedHistoryCount = (int) $histChk->fetchColumn();

                if ($preservedHistoryCount > 0) {
                    if (!$isDeleteSafe) {
                        $pdo->rollBack();
                        setFlash('error', getInventoryDeleteSafetyWarningMessage());
                        header('Location: products.php');
                        exit;
                    }

                    // Preserve product name and SKU snapshots on every historical ledger row BEFORE deleting product
                    $pdo->prepare(
                        'UPDATE inventory_movements
                         SET product_name_snapshot = COALESCE(NULLIF(product_name_snapshot, ""), ?),
                             sku_snapshot = COALESCE(NULLIF(sku_snapshot, ""), ?)
                         WHERE product_id = ?'
                    )->execute([(string) $pSnap['name'], (string) $pSnap['sku'], $pid]);
                }
            }

            $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$pid]);
            $pdo->commit();

            foreach ($mediaPaths as $mPath) {
                deleteUnusedUploadedMediaFile($mPath);
            }
            logAdminAction(
                (int) $admin['id'],
                'PRODUCT_DELETE',
                "Deleted product #{$pid} ({$pSnap['sku']} — {$pSnap['name']}); preserved {$preservedHistoryCount} inventory movement row(s)"
            );
            setFlash(
                'success',
                $preservedHistoryCount > 0
                    ? "Product removed from catalog ({$preservedHistoryCount} historical inventory audit record(s) preserved with snapshots)."
                    : 'Product removed from catalog.'
            );
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Product delete failed for product #' . $pid . ': ' . $e->getMessage());
            setFlash('error', 'Unable to delete this product safely right now. Please hide/deactivate the product instead or verify your database migration.');
        }
    }
    header('Location: products.php');
    exit;
}

$deptFilter = $_GET['department'] ?? '';
$searchQ    = trim((string) ($_GET['q'] ?? ''));
$page       = max(1, (int) ($_GET['page'] ?? 1));
$perPage    = 25;

$where  = [];
$params = [];
if (in_array($deptFilter, ['original_gold', 'imitation_gold'], true)) {
    $where[] = 'p.department = ?';
    $params[] = $deptFilter;
}
if ($searchQ !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchQ) . '%';
    $where[] = "(p.name LIKE ? ESCAPE '\\\\' OR p.sku LIKE ? ESCAPE '\\\\' OR c.name LIKE ? ESCAPE '\\\\')";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM products p LEFT JOIN categories c ON c.id = p.category_id {$whereSql}");
$cntStmt->execute($params);
$totalProducts = (int) $cntStmt->fetchColumn();
$totalPages    = max(1, (int) ceil($totalProducts / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$sql = "SELECT p.*, c.name AS category_name,
        (SELECT image_path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.is_primary DESC LIMIT 1) AS primary_image
        FROM products p LEFT JOIN categories c ON c.id=p.category_id
        {$whereSql}
        ORDER BY p.id DESC
        LIMIT ? OFFSET ?";
$stmt = $pdo->prepare($sql);
$pos = 1;
foreach ($params as $pv) {
    $stmt->bindValue($pos++, $pv);
}
$stmt->bindValue($pos++, $perPage, PDO::PARAM_INT);
$stmt->bindValue($pos++, $offset, PDO::PARAM_INT);
$stmt->execute();
$products = $stmt->fetchAll();

$adminTitle = 'Product Management';
include __DIR__ . '/includes/admin-header.php';
$deleteSafeReady = isInventoryDeleteSafe();
?>
<?php if (!$deleteSafeReady): ?>
  <div class="admin-panel" style="border-left:4px solid #DC2626; background:#FEF2F2; color:#7F1D1D; margin-bottom:18px;">
    <strong style="color:#991B1B; display:block; margin-bottom:4px;">Historical Audit Protection Active: Product Deletion Restricted</strong>
    <div style="font-size:13px; line-height:1.5;">
      <?= e(getInventoryDeleteSafetyWarningMessage()) ?>
    </div>
  </div>
<?php endif; ?>
<div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px;">
  <div style="display:flex; gap:8px; flex-wrap:wrap;">
    <a href="products.php" class="btn-adm <?= $deptFilter === '' ? 'btn-adm-primary' : 'btn-adm-outline' ?>">All</a>
    <a href="products.php?department=original_gold" class="btn-adm <?= $deptFilter === 'original_gold' ? 'btn-adm-primary' : 'btn-adm-outline' ?>">Original Gold</a>
    <a href="products.php?department=imitation_gold" class="btn-adm <?= $deptFilter === 'imitation_gold' ? 'btn-adm-primary' : 'btn-adm-outline' ?>">Imitation Gold</a>
  </div>
  <div style="display:flex; gap:8px; flex-wrap:wrap;">
    <a href="bulk-design-studio.php" class="btn-adm btn-adm-outline">+ Bulk Design Studio</a>
    <a href="add-product.php" class="btn-adm btn-adm-gold">+ Add Jewellery Product</a>
  </div>
</div>

<div class="admin-panel" style="padding:12px 16px; margin-bottom:18px;">
  <form method="get" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
    <?php if (in_array($deptFilter, ['original_gold', 'imitation_gold'], true)): ?>
      <input type="hidden" name="department" value="<?= e($deptFilter) ?>">
    <?php endif; ?>
    <input type="search" name="q" value="<?= e($searchQ) ?>" placeholder="Search by product name, SKU, or category..." style="flex:1; min-width:220px; padding:8px 11px; border:1px solid #D4C9BC; border-radius:6px;">
    <button type="submit" class="btn-adm btn-adm-primary">Search</button>
    <?php if ($searchQ !== ''): ?>
      <a href="products.php<?= $deptFilter !== '' ? '?department=' . urlencode($deptFilter) : '' ?>" class="btn-adm btn-adm-outline">Reset</a>
    <?php endif; ?>
    <span style="font-size:12px; color:#6C5D57; margin-left:auto;"><?= $totalProducts ?> product(s)</span>
  </form>
</div>

<div class="admin-panel">
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Image</th><th>Product / SKU</th><th>Department</th><th>Specs</th><th>Price</th><th>Stock</th><th>Status</th><th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($products as $p): ?>
          <?php $isOrig = isMadeToOrderGold($p); ?>
          <tr>
            <td><img src="../<?= e($p['primary_image'] ?: 'assets/images/products/gold-necklace.jpg') ?>" alt="" style="width:52px; height:40px; object-fit:cover; border-radius:4px;"></td>
            <td><strong><?= e($p['name']) ?></strong><br><span style="color:#6C5D57; font-size:12px;"><?= e($p['sku']) ?> · <?= e($p['category_name']) ?></span></td>
            <td><?= $isOrig ? 'Original Gold (Made to Order)' : 'Imitation Gold (Inventory)' ?></td>
            <td>
              <?php if ($isOrig): ?>
                <?php
                  $specParts = [];
                  if (!empty($p['gold_purity'])) $specParts[] = $p['gold_purity'];
                  if (!empty($p['weight_notes'])) $specParts[] = $p['weight_notes'];
                  elseif ((float) $p['net_gold_weight_grams'] > 0) $specParts[] = number_format((float) $p['net_gold_weight_grams'], 2) . 'g';
                  if (!empty($p['design_style'])) $specParts[] = $p['design_style'];
                  echo e(!empty($specParts) ? implode(' · ', $specParts) : 'Bespoke Design');
                ?>
              <?php else: ?>
                <?= e($p['plating_type'] ?: 'Imitation Finish') ?>
              <?php endif; ?>
            </td>
            <td style="font-variant-numeric:tabular-nums;">
              <?php if ($isOrig): ?>
                <span style="font-weight:600; color:#4A0E1B;">Price on Request</span>
              <?php else: ?>
                <?= e(formatINR($p['price'])) ?>
              <?php endif; ?>
            </td>
            <td style="font-variant-numeric:tabular-nums;">
              <?php if ($isOrig): ?>
                <span style="font-size:12px; color:#8B651A; font-weight:600;">Made to Order</span>
              <?php else: ?>
                <?= (int) $p['stock_qty'] ?>
              <?php endif; ?>
            </td>
            <td><?= (int) $p['is_active'] ? 'Active' : 'Draft / Hidden' ?></td>
            <td style="display:flex; gap:6px; flex-wrap:wrap;">
              <a href="edit-product.php?id=<?= (int) $p['id'] ?>" class="btn-adm btn-adm-outline">Edit</a>
              <form method="post" style="margin:0;">
                <?= csrfField() ?>
                <input type="hidden" name="act" value="toggle_active">
                <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                <button type="submit" class="btn-adm btn-adm-outline"><?= (int) $p['is_active'] ? 'Hide' : 'Show' ?></button>
              </form>
              <form method="post" style="margin:0;" onsubmit="return confirm('Delete this product permanently?');">
                <?= csrfField() ?>
                <input type="hidden" name="act" value="delete">
                <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                <button type="submit" class="btn-adm btn-adm-danger">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($totalPages > 1): ?>
    <div class="admin-pagination">
      <span>Page <?= $page ?> of <?= $totalPages ?></span>
      <?php if ($page > 1): ?><a class="btn-adm btn-adm-outline btn-adm-sm" href="products.php?<?= http_build_query(array_filter(['department' => $deptFilter, 'q' => $searchQ, 'page' => $page - 1])) ?>">Previous</a><?php endif; ?>
      <?php if ($page < $totalPages): ?><a class="btn-adm btn-adm-outline btn-adm-sm" href="products.php?<?= http_build_query(array_filter(['department' => $deptFilter, 'q' => $searchQ, 'page' => $page + 1])) ?>">Next</a><?php endif; ?>
    </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
