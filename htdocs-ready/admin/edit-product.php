<?php
require_once __DIR__ . '/includes/admin-auth.php';
$pdo = getDB();
$id = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$product = $stmt->fetch();
if (!$product) {
    setFlash('error', 'Product not found.');
    header('Location: products.php');
    exit;
}

$categories  = $pdo->query('SELECT * FROM categories ORDER BY display_order ASC, name ASC')->fetchAll();
$hasExtended = hasProductExtendedColumns();
$hasHashCol  = hasProductImageHashColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $action = $_POST['form_action'] ?? 'save';

    if ($action === 'set_primary') {
        $imgId = (int) ($_POST['image_id'] ?? 0);
        $pdo->prepare('UPDATE product_images SET is_primary = 0 WHERE product_id = ?')->execute([$id]);
        $pdo->prepare('UPDATE product_images SET is_primary = 1 WHERE id = ? AND product_id = ?')->execute([$imgId, $id]);
        setFlash('success', 'Primary image updated.');
        header('Location: edit-product.php?id=' . $id);
        exit;
    }

    if ($action === 'delete_image') {
        $imgId = (int) ($_POST['image_id'] ?? 0);
        $pathStmt = $pdo->prepare('SELECT image_path FROM product_images WHERE id = ? AND product_id = ? LIMIT 1');
        $pathStmt->execute([$imgId, $id]);
        $removedPath = $pathStmt->fetchColumn();

        $pdo->prepare('DELETE FROM product_images WHERE id = ? AND product_id = ?')->execute([$imgId, $id]);
        $hasPrimary = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE product_id = ? AND is_primary = 1');
        $hasPrimary->execute([$id]);
        if ((int) $hasPrimary->fetchColumn() === 0) {
            $pdo->prepare('UPDATE product_images SET is_primary = 1 WHERE product_id = ? ORDER BY sort_order ASC, id ASC LIMIT 1')->execute([$id]);
        }
        if (is_string($removedPath) && $removedPath !== '') {
            deleteUnusedUploadedMediaFile($removedPath);
        }
        setFlash('success', 'Image deleted.');
        header('Location: edit-product.php?id=' . $id);
        exit;
    }

    if ($action === 'delete_video') {
        $vidId = (int) ($_POST['video_id'] ?? 0);
        try {
            $vPathStmt = $pdo->prepare('SELECT video_path FROM product_videos WHERE id = ? AND product_id = ? LIMIT 1');
            $vPathStmt->execute([$vidId, $id]);
            $removedVidPath = $vPathStmt->fetchColumn();

            $pdo->prepare('DELETE FROM product_videos WHERE id = ? AND product_id = ?')->execute([$vidId, $id]);
            if (is_string($removedVidPath) && $removedVidPath !== '') {
                deleteUnusedUploadedMediaFile($removedVidPath);
            }
            setFlash('success', 'Video deleted.');
        } catch (PDOException $e) {
            setFlash('error', 'Could not delete video.');
        }
        header('Location: edit-product.php?id=' . $id);
        exit;
    }

    $dept   = ($_POST['department'] ?? '') === 'imitation_gold' ? 'imitation_gold' : 'original_gold';
    $isOrig = ($dept === 'original_gold');
    $pName  = trim((string) ($_POST['name'] ?? ''));
    $pSku   = strtoupper(trim((string) ($_POST['sku'] ?? '')));
    $price  = $isOrig ? 0.00 : (float) ($_POST['price'] ?? 0);
    $prevStockVal = max(0, (int) ($product['stock_qty'] ?? 0));
    $rawStockPost = isset($_POST['stock_qty']) ? trim((string) $_POST['stock_qty']) : '';
    $stock  = $isOrig
        ? 0
        : ($rawStockPost !== '' && preg_match('/^\d+$/', $rawStockPost) ? max(0, (int) $rawStockPost) : $prevStockVal);

    if ($pName === '' || $pSku === '') {
        setFlash('error', 'Product name and SKU are required.');
        header('Location: edit-product.php?id=' . $id);
        exit;
    }
    if (!$isOrig && $price <= 0) {
        setFlash('error', 'A positive price is required for Imitation Gold products.');
        header('Location: edit-product.php?id=' . $id);
        exit;
    }

    if ($isOrig) {
        $availStatus = 'made_to_order';
        $pricingMode = 'price_on_request';
        $trackStock  = 0;
        $compareAt   = null;
    } else {
        $pricingMode = 'fixed';
        $trackStock  = 1;
        $compareAt   = ($_POST['compare_at_price'] ?? '') !== '' ? (float) $_POST['compare_at_price'] : null;
        $availStatus = in_array($_POST['availability_status'] ?? '', ['in_stock', 'made_to_order', 'out_of_stock'], true)
            ? (string) $_POST['availability_status']
            : ($stock > 0 ? 'in_stock' : 'out_of_stock');
        if ($stock <= 0 && $availStatus === 'in_stock') {
            $availStatus = 'out_of_stock';
        } elseif ($stock > 0 && $availStatus === 'out_of_stock') {
            $availStatus = 'in_stock';
        }
    }

    $purityInput = trim((string) ($_POST['gold_purity'] ?? ''));
    $goldPurity  = ($isOrig && in_array($purityInput, ['18K', '20K', '22K', '24K'], true)) ? $purityInput : null;
    $designStyle = mb_substr(trim((string) ($_POST['design_style'] ?? '')), 0, 120);
    $keywords    = mb_substr(trim((string) ($_POST['keywords'] ?? '')), 0, 500);
    $weightNotes = mb_substr(trim((string) ($_POST['weight_notes'] ?? '')), 0, 100);

    // Verify InnoDB storage engine BEFORE starting the transaction or writing any row
    $editEngineCheck = checkTablesInnoDBReadiness($pdo, ['products']);
    if (!$editEngineCheck['ready']) {
        setFlash('error', formatTableEngineReadinessError($editEngineCheck, 'Product update'));
        header('Location: edit-product.php?id=' . $id);
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Lock current row inside the transaction so previous_stock is authoritative
        $lockCur = $pdo->prepare('SELECT department, stock_qty FROM products WHERE id = ? FOR UPDATE');
        $lockCur->execute([$id]);
        $lockedProd = $lockCur->fetch();
        if (!$lockedProd) {
            throw new RuntimeException('Product no longer exists.');
        }
        $lockedPrevStock = max(0, (int) ($lockedProd['stock_qty'] ?? 0));
        $stockChanged    = !$isOrig && ($stock !== $lockedPrevStock);

        if ($stockChanged && (!isInventoryLedgerReady() || !areTransactionalTablesInnoDB())) {
            throw new InventoryLedgerUnavailableException(getInventoryReadinessWarningMessage());
        }

        if ($hasExtended) {
            $upd = $pdo->prepare(
                'UPDATE products SET category_id=?, department=?, name=?, sku=?, short_description=?, description=?, collection_tag=?,
                 price=?, compare_at_price=?, pricing_mode=?, stock_qty=?, track_stock=?, availability_status=?,
                 design_style=?, keywords=?, weight_notes=?,
                 is_featured=?, is_bestseller=?, is_new_arrival=?, is_active=?,
                 gold_purity=?, gross_weight_grams=?, net_gold_weight_grams=?, stone_weight_grams=?, making_charges=?, gst_percent=?, hallmark_huid=?, certification_info=?,
                 imitation_material=?, plating_type=?, colour=?, size_info=?, imitation_weight_grams=?, stone_details=?, care_instructions=?, return_policy=?
                 WHERE id = ?'
            );
            $upd->execute([
                (int) ($_POST['category_id'] ?? $product['category_id']),
                $dept,
                $pName,
                $pSku,
                trim((string) ($_POST['short_description'] ?? '')),
                trim((string) ($_POST['description'] ?? '')),
                in_array($_POST['collection_tag'] ?? '', ['none','bridal','royal','festive','daily_wear','limited_edition','party_wear'], true) ? $_POST['collection_tag'] : 'none',
                $price,
                $compareAt,
                $pricingMode,
                $stock,
                $trackStock,
                $availStatus,
                $designStyle !== '' ? $designStyle : null,
                $keywords !== '' ? $keywords : null,
                $weightNotes !== '' ? $weightNotes : null,
                isset($_POST['is_featured']) ? 1 : 0,
                isset($_POST['is_bestseller']) ? 1 : 0,
                isset($_POST['is_new_arrival']) ? 1 : 0,
                isset($_POST['is_active']) ? 1 : 0,
                $goldPurity,
                $isOrig && ($_POST['gross_weight_grams'] ?? '') !== '' ? (float) $_POST['gross_weight_grams'] : null,
                $isOrig && ($_POST['net_gold_weight_grams'] ?? '') !== '' ? (float) $_POST['net_gold_weight_grams'] : null,
                $isOrig && ($_POST['stone_weight_grams'] ?? '') !== '' ? (float) $_POST['stone_weight_grams'] : null,
                $isOrig && ($_POST['making_charges'] ?? '') !== '' ? (float) $_POST['making_charges'] : null,
                max(0.0, (float) (($_POST['gst_percent'] ?? '') !== '' ? $_POST['gst_percent'] : 3.00)),
                $isOrig ? (trim((string) ($_POST['hallmark_huid'] ?? '')) ?: null) : null,
                $isOrig ? (trim((string) ($_POST['certification_info'] ?? '')) ?: null) : null,
                !$isOrig ? (trim((string) ($_POST['imitation_material'] ?? '')) ?: null) : null,
                !$isOrig ? (trim((string) ($_POST['plating_type'] ?? '')) ?: null) : null,
                !$isOrig ? (trim((string) ($_POST['colour'] ?? '')) ?: null) : null,
                !$isOrig ? (trim((string) ($_POST['size_info'] ?? '')) ?: null) : null,
                !$isOrig && ($_POST['imitation_weight_grams'] ?? '') !== '' ? (float) $_POST['imitation_weight_grams'] : null,
                !$isOrig ? (trim((string) ($_POST['stone_details'] ?? '')) ?: null) : null,
                !$isOrig ? (trim((string) ($_POST['care_instructions'] ?? '')) ?: null) : null,
                trim((string) ($_POST['return_policy'] ?? '')),
                $id,
            ]);
        } else {
            $upd = $pdo->prepare(
                'UPDATE products SET category_id=?, department=?, name=?, sku=?, short_description=?, description=?, collection_tag=?,
                 price=?, compare_at_price=?, stock_qty=?, availability_status=?, is_featured=?, is_bestseller=?, is_new_arrival=?, is_active=?,
                 gold_purity=?, gross_weight_grams=?, net_gold_weight_grams=?, stone_weight_grams=?, making_charges=?, gst_percent=?, hallmark_huid=?, certification_info=?,
                 imitation_material=?, plating_type=?, colour=?, size_info=?, imitation_weight_grams=?, stone_details=?, care_instructions=?, return_policy=?
                 WHERE id = ?'
            );
            $upd->execute([
                (int) ($_POST['category_id'] ?? $product['category_id']),
                $dept,
                $pName,
                $pSku,
                trim((string) ($_POST['short_description'] ?? '')),
                trim((string) ($_POST['description'] ?? '')),
                in_array($_POST['collection_tag'] ?? '', ['none','bridal','royal','festive','daily_wear','limited_edition','party_wear'], true) ? $_POST['collection_tag'] : 'none',
                $price,
                $compareAt,
                $stock,
                $availStatus,
                isset($_POST['is_featured']) ? 1 : 0,
                isset($_POST['is_bestseller']) ? 1 : 0,
                isset($_POST['is_new_arrival']) ? 1 : 0,
                isset($_POST['is_active']) ? 1 : 0,
                $goldPurity,
                $isOrig && ($_POST['gross_weight_grams'] ?? '') !== '' ? (float) $_POST['gross_weight_grams'] : null,
                $isOrig && ($_POST['net_gold_weight_grams'] ?? '') !== '' ? (float) $_POST['net_gold_weight_grams'] : null,
                $isOrig && ($_POST['stone_weight_grams'] ?? '') !== '' ? (float) $_POST['stone_weight_grams'] : null,
                $isOrig && ($_POST['making_charges'] ?? '') !== '' ? (float) $_POST['making_charges'] : null,
                max(0.0, (float) (($_POST['gst_percent'] ?? '') !== '' ? $_POST['gst_percent'] : 3.00)),
                $isOrig ? (trim((string) ($_POST['hallmark_huid'] ?? '')) ?: null) : null,
                $isOrig ? (trim((string) ($_POST['certification_info'] ?? '')) ?: null) : null,
                !$isOrig ? (trim((string) ($_POST['imitation_material'] ?? '')) ?: null) : null,
                !$isOrig ? (trim((string) ($_POST['plating_type'] ?? '')) ?: null) : null,
                !$isOrig ? (trim((string) ($_POST['colour'] ?? '')) ?: null) : null,
                !$isOrig ? (trim((string) ($_POST['size_info'] ?? '')) ?: null) : null,
                !$isOrig && ($_POST['imitation_weight_grams'] ?? '') !== '' ? (float) $_POST['imitation_weight_grams'] : null,
                !$isOrig ? (trim((string) ($_POST['stone_details'] ?? '')) ?: null) : null,
                !$isOrig ? (trim((string) ($_POST['care_instructions'] ?? '')) ?: null) : null,
                trim((string) ($_POST['return_policy'] ?? '')),
                $id,
            ]);
        }

        if ($stockChanged) {
            $stockReason = trim((string) ($_POST['stock_change_reason'] ?? ''));
            if ($stockReason === '') {
                $stockReason = 'Stock updated on Edit Product page';
            }
            recordInventoryMovement($pdo, [
                'product_id'            => $id,
                'product_name_snapshot' => $pName,
                'sku_snapshot'          => $pSku,
                'order_id'              => null,
                'movement_type'         => 'manual_set',
                'quantity_change'       => $stock - $lockedPrevStock,
                'previous_stock'        => $lockedPrevStock,
                'new_stock'             => $stock,
                'reason'                => $stockReason,
                'admin_id'              => (int) $admin['id'],
                'customer_id'           => null,
                'event_key'             => null,
            ]);
        }

        $pdo->commit();
    } catch (InventoryLedgerUnavailableException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('error', $e->getMessage());
        header('Location: edit-product.php?id=' . $id);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Update product failed: ' . $e->getMessage());
        setFlash('error', 'Could not update product. Please verify that the SKU is unique and all numeric fields are valid.');
        header('Location: edit-product.php?id=' . $id);
        exit;
    }

    $uploadErrors = [];
    if (!empty($_FILES['new_images']['name'][0])) {
        $count = count($_FILES['new_images']['name']);
        for ($i = 0; $i < $count; $i++) {
            $filePayload = [
                'name'     => $_FILES['new_images']['name'][$i],
                'type'     => $_FILES['new_images']['type'][$i],
                'tmp_name' => $_FILES['new_images']['tmp_name'][$i],
                'error'    => $_FILES['new_images']['error'][$i],
                'size'     => $_FILES['new_images']['size'][$i],
            ];
            if ($filePayload['error'] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $up = handleSecureImageUpload($filePayload, 'products');
            if ($up['ok']) {
                if ($hasHashCol) {
                    $pdo->prepare('INSERT INTO product_images (product_id, image_path, file_hash, alt_text, is_primary, sort_order) VALUES (?, ?, ?, ?, 0, 10)')->execute([
                        $id, $up['path'], $up['hash'] ?? null, $pName
                    ]);
                } else {
                    $pdo->prepare('INSERT INTO product_images (product_id, image_path, alt_text, is_primary, sort_order) VALUES (?, ?, ?, 0, 10)')->execute([
                        $id, $up['path'], $pName
                    ]);
                }
            } else {
                $uploadErrors[] = $up['error'] ?? 'One or more images were rejected.';
            }
        }
    }

    if (!empty($_FILES['new_videos']['name'][0])) {
        $vCount = count($_FILES['new_videos']['name']);
        for ($i = 0; $i < $vCount; $i++) {
            $videoPayload = [
                'name'     => $_FILES['new_videos']['name'][$i],
                'type'     => $_FILES['new_videos']['type'][$i],
                'tmp_name' => $_FILES['new_videos']['tmp_name'][$i],
                'error'    => $_FILES['new_videos']['error'][$i],
                'size'     => $_FILES['new_videos']['size'][$i],
            ];
            if ($videoPayload['error'] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $vUp = handleSecureVideoUpload($videoPayload);
            if ($vUp['ok']) {
                try {
                    $pdo->prepare('INSERT INTO product_videos (product_id, video_path, title, sort_order) VALUES (?, ?, ?, 10)')->execute([
                        $id, $vUp['path'], $pName
                    ]);
                } catch (PDOException $e) {
                    $uploadErrors[] = 'Please run migration-security-fix.sql to enable product video storage.';
                }
            } else {
                $uploadErrors[] = $vUp['error'] ?? 'One or more videos were rejected.';
            }
        }
    }

    logAdminAction((int) $admin['id'], 'PRODUCT_UPDATE', "Updated product #{$id}");
    if (!empty($uploadErrors)) {
        setFlash('error', 'Product details saved, but media upload had an issue: ' . implode(' ', array_unique($uploadErrors)));
    } else {
        setFlash('success', 'Product saved.');
    }
    header('Location: edit-product.php?id=' . $id);
    exit;
}

$images = getProductImages($id);
$videos = getProductVideos($id);
$isOrigProd = isMadeToOrderGold($product);
$adminTitle = 'Edit Jewellery Product';
include __DIR__ . '/includes/admin-header.php';
?>
<div class="admin-panel">
  <h3 style="margin:0 0 16px;">Editing: <?= e($product['name']) ?></h3>
  <form method="post" id="editProductForm" enctype="multipart/form-data" style="display:grid; gap:16px;">
    <?= csrfField() ?>
    <div class="form-grid-2">
      <div>
        <label>Product Type / Department</label>
        <select name="department" id="editDeptSelector" data-initial-dept="<?= $isOrigProd ? 'original_gold' : 'imitation_gold' ?>" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
          <option value="original_gold" <?= $isOrigProd ? 'selected' : '' ?>>Original Gold (Made to Order · Price on Request)</option>
          <option value="imitation_gold" <?= !$isOrigProd ? 'selected' : '' ?>>Imitation Gold (Regular Inventory)</option>
        </select>
      </div>
      <div>
        <label>Category</label>
        <select name="category_id" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
          <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= (int) $product['category_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label>Name *</label><input type="text" name="name" value="<?= e($product['name']) ?>" required style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;"></div>
      <div><label>SKU *</label><input type="text" name="sku" value="<?= e($product['sku']) ?>" required style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;"></div>

      <div id="editPriceWrap" style="display:<?= $isOrigProd ? 'none' : 'block' ?>;">
        <label>Listed Price (₹) *</label>
        <input type="number" step="0.01" min="1" id="editPriceInput" name="price" value="<?= e((string) $product['price']) ?>" <?= $isOrigProd ? '' : 'required' ?> style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
      <div id="editCompareWrap" style="display:<?= $isOrigProd ? 'none' : 'block' ?>;">
        <label>Compare-At Price (₹)</label>
        <input type="number" step="0.01" min="0" name="compare_at_price" value="<?= e((string) ($product['compare_at_price'] ?? '')) ?>" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
      <div id="editStockWrap" style="display:<?= $isOrigProd ? 'none' : 'block' ?>;">
        <label>Stock Qty * <a href="inventory.php?history_product=<?= (int) $product['id'] ?>#movementHistory" style="font-size:11px; color:#4A0E1B; text-decoration:underline; margin-left:6px;">View Stock Log</a></label>
        <input type="number" id="editStockInput" name="stock_qty" min="0" value="<?= (int) $product['stock_qty'] ?>" <?= $isOrigProd ? '' : 'required' ?> style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="text" name="stock_change_reason" maxlength="200" placeholder="Optional reason if changing stock (logged in audit)" style="width:100%; margin-top:6px; padding:7px 9px; border:1px solid #ddd; border-radius:6px; font-size:12px;">
      </div>

      <div>
        <label>Collection</label>
        <select name="collection_tag" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
          <?php foreach (['none','bridal','royal','festive','daily_wear','party_wear','limited_edition'] as $ct): ?>
            <option value="<?= $ct ?>" <?= $product['collection_tag'] === $ct ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $ct)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label>Design Style (Optional)</label>
        <input type="text" name="design_style" value="<?= e((string) ($product['design_style'] ?? '')) ?>" placeholder="e.g. Temple Nakshi, Kundan Polki" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
      <div>
        <label>Search Keywords (Optional)</label>
        <input type="text" name="keywords" value="<?= e((string) ($product['keywords'] ?? '')) ?>" placeholder="e.g. bridal, haram, wedding" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
    </div>

    <div id="editTypeSwitchNotice" style="display:none; background:#FFFBEB; border:1px solid #F59E0B; border-radius:8px; padding:11px 14px; font-size:13px; color:#78350F;"></div>

    <div id="editMtoNotice" style="display:<?= $isOrigProd ? 'block' : 'none' ?>; background:#FBF7EE; border:1px solid #E5C883; border-radius:8px; padding:12px 16px; font-size:13px; color:#5A4322;">
      <strong>Made-to-Order Original Gold Mode:</strong> Public price and stock tracking are disabled. Customers see <strong>Price on Request</strong>, <strong>Made to Order</strong>, and the quote enquiry form.
    </div>

    <input type="text" name="short_description" value="<?= e((string) ($product['short_description'] ?? '')) ?>" placeholder="Short Description" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
    <textarea name="description" rows="4" required style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;"><?= e((string) ($product['description'] ?? '')) ?></textarea>

    <div id="editOrigFields" style="display:<?= $isOrigProd ? 'block' : 'none' ?>; background:#FAF7F2; padding:16px; border-radius:6px; border:1px solid #E5C883;">
      <h4 style="margin:0 0 12px;">Original Gold Design Details (Optional)</h4>
      <div class="form-grid-2">
        <select name="gold_purity" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
          <option value="">Purity: Confirm with Client / Not Specified</option>
          <?php foreach (['18K','20K','22K','24K'] as $pur): ?>
            <option value="<?= $pur ?>" <?= ($product['gold_purity'] ?? '') === $pur ? 'selected' : '' ?>><?= $pur ?> Gold</option>
          <?php endforeach; ?>
        </select>
        <input type="text" name="weight_notes" value="<?= e((string) ($product['weight_notes'] ?? '')) ?>" placeholder="Approx. Weight Note (e.g. ~22g–26g)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="number" step="0.001" name="gross_weight_grams" value="<?= e((string) ($product['gross_weight_grams'] ?? '')) ?>" placeholder="Internal Gross Weight (g)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="number" step="0.001" name="net_gold_weight_grams" value="<?= e((string) ($product['net_gold_weight_grams'] ?? '')) ?>" placeholder="Internal Net Gold Weight (g)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="number" step="0.001" name="stone_weight_grams" value="<?= e((string) ($product['stone_weight_grams'] ?? '')) ?>" placeholder="Internal Stone Weight (g)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="number" step="0.01" name="making_charges" value="<?= e((string) ($product['making_charges'] ?? '')) ?>" placeholder="Internal Making Estimate (₹)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="text" name="hallmark_huid" value="<?= e((string) ($product['hallmark_huid'] ?? '')) ?>" placeholder="Hallmark / HUID (Only if verified)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="text" name="certification_info" value="<?= e((string) ($product['certification_info'] ?? '')) ?>" placeholder="Certification Info (Only if verified)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
    </div>

    <div id="editImitFields" style="display:<?= !$isOrigProd ? 'block' : 'none' ?>; background:#FAF7F2; padding:16px; border-radius:6px; border:1px solid #E5C883;">
      <h4 style="margin:0 0 12px;">Imitation Gold Specifications</h4>
      <div class="form-grid-2">
        <input type="text" name="imitation_material" value="<?= e((string) ($product['imitation_material'] ?? '')) ?>" placeholder="Imitation Material" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="text" name="plating_type" value="<?= e((string) ($product['plating_type'] ?? '')) ?>" placeholder="Plating Type" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="text" name="colour" value="<?= e((string) ($product['colour'] ?? '')) ?>" placeholder="Colour" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="text" name="size_info" value="<?= e((string) ($product['size_info'] ?? '')) ?>" placeholder="Size Info" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="number" step="0.01" name="imitation_weight_grams" value="<?= e((string) ($product['imitation_weight_grams'] ?? '')) ?>" placeholder="Imitation Weight (g)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="text" name="stone_details" value="<?= e((string) ($product['stone_details'] ?? '')) ?>" placeholder="Stone Details" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="number" step="0.01" name="gst_percent" value="<?= e((string) ($product['gst_percent'] ?? '3.00')) ?>" placeholder="GST %" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
      <textarea name="care_instructions" rows="2" placeholder="Care Instructions" style="width:100%; margin-top:10px; padding:9px; border:1px solid #ccc; border-radius:6px;"><?= e((string) ($product['care_instructions'] ?? '')) ?></textarea>
    </div>

    <input type="text" name="return_policy" value="<?= e((string) ($product['return_policy'] ?? '')) ?>" placeholder="Delivery & Service Policy" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">

    <div class="form-grid-2">
      <div><label>Add Additional Photos (JPG, PNG, WebP)</label><input type="file" name="new_images[]" multiple accept="image/jpeg,image/png,image/webp" style="display:block; margin-top:6px;"></div>
      <div><label>Add Product Videos (MP4, WebM, MOV)</label><input type="file" name="new_videos[]" multiple accept="video/mp4,video/webm,video/quicktime" style="display:block; margin-top:6px;"></div>
    </div>

    <div style="display:flex; gap:18px; flex-wrap:wrap;">
      <label><input type="checkbox" name="is_active" <?= $product['is_active'] ? 'checked' : '' ?>> Active</label>
      <label><input type="checkbox" name="is_featured" <?= $product['is_featured'] ? 'checked' : '' ?>> Featured</label>
      <label><input type="checkbox" name="is_bestseller" <?= $product['is_bestseller'] ? 'checked' : '' ?>> Bestseller</label>
      <label><input type="checkbox" name="is_new_arrival" <?= $product['is_new_arrival'] ? 'checked' : '' ?>> New Arrival</label>
    </div>

    <div><button type="submit" class="btn-adm btn-adm-primary">Save Changes</button></div>
  </form>
</div>

<!-- In-Page Confirmation Dialog for Discarding Incompatible Fields on Product Type Change -->
<div id="editTypeConfirmModal" style="display:none; position:fixed; inset:0; background:rgba(35,18,16,0.58); z-index:9999; align-items:center; justify-content:center; padding:16px;" role="dialog" aria-modal="true">
  <div style="width:100%; max-width:500px; background:#FFFDF9; border:1px solid #D8CBB8; border-top:4px solid #4A0E1B; border-radius:8px; overflow:hidden; box-shadow:0 18px 42px rgba(28,12,10,0.28);">
    <div style="padding:14px 18px; background:#FAF7F2; border-bottom:1px solid #ECE3D6; font-weight:700; color:#4A0E1B;">
      Confirm Discarding Incompatible Division Fields
    </div>
    <div id="editTypeConfirmBody" style="padding:16px 18px; font-size:13px; color:#2D221E; line-height:1.55;"></div>
    <div style="padding:12px 18px; background:#FAF7F2; border-top:1px solid #ECE3D6; display:flex; justify-content:flex-end; gap:8px;">
      <button type="button" id="editTypeCancelBtn" class="btn-adm btn-adm-outline">Cancel &amp; Keep Current Data</button>
      <button type="button" id="editTypeProceedBtn" class="btn-adm btn-adm-primary">Confirm &amp; Save Changes</button>
    </div>
  </div>
</div>

<script>
(function() {
  const form = document.getElementById('editProductForm');
  const sel = document.getElementById('editDeptSelector');
  const orig = document.getElementById('editOrigFields');
  const imit = document.getElementById('editImitFields');
  const priceWrap = document.getElementById('editPriceWrap');
  const compareWrap = document.getElementById('editCompareWrap');
  const stockWrap = document.getElementById('editStockWrap');
  const priceInput = document.getElementById('editPriceInput');
  const stockInput = document.getElementById('editStockInput');
  const mtoNotice = document.getElementById('editMtoNotice');
  const switchNotice = document.getElementById('editTypeSwitchNotice');
  const modal = document.getElementById('editTypeConfirmModal');
  const modalBody = document.getElementById('editTypeConfirmBody');
  const cancelBtn = document.getElementById('editTypeCancelBtn');
  const proceedBtn = document.getElementById('editTypeProceedBtn');

  const REAL_FIELDS = [
    ['gold_purity', 'Gold Purity'],
    ['weight_notes', 'Approx. Weight Note'],
    ['gross_weight_grams', 'Gross Weight (g)'],
    ['net_gold_weight_grams', 'Net Gold Weight (g)'],
    ['stone_weight_grams', 'Stone Weight (g)'],
    ['making_charges', 'Internal Making Estimate'],
    ['hallmark_huid', 'Hallmark / HUID'],
    ['certification_info', 'Certification Info'],
  ];
  const IMIT_FIELDS = [
    ['price', 'Listed Price (₹)'],
    ['compare_at_price', 'Compare-At Price (₹)'],
    ['imitation_material', 'Imitation Material'],
    ['plating_type', 'Plating Type'],
    ['colour', 'Colour'],
    ['size_info', 'Size Info'],
    ['imitation_weight_grams', 'Imitation Weight (g)'],
    ['stone_details', 'Stone Details'],
    ['care_instructions', 'Care Instructions'],
  ];

  function getPopulatedIncompatibleFields(targetDept) {
    if (!form) return [];
    const list = targetDept === 'original_gold' ? IMIT_FIELDS : REAL_FIELDS;
    const found = [];
    list.forEach(([name, label]) => {
      const el = form.querySelector('[name="' + name + '"]');
      if (!el) return;
      const val = String(el.value || '').trim();
      if (val !== '' && !(name === 'price' && Number(val) === 0)) {
        found.push(label);
      }
    });
    return found;
  }

  function syncEditDept() {
    if (!sel) return;
    const isOrig = sel.value === 'original_gold';
    orig.style.display = isOrig ? 'block' : 'none';
    imit.style.display = isOrig ? 'none' : 'block';
    priceWrap.style.display = isOrig ? 'none' : 'block';
    compareWrap.style.display = isOrig ? 'none' : 'block';
    stockWrap.style.display = isOrig ? 'none' : 'block';
    mtoNotice.style.display = isOrig ? 'block' : 'none';
    if (priceInput) priceInput.required = !isOrig;
    if (stockInput) stockInput.required = !isOrig;

    const hiddenFilled = getPopulatedIncompatibleFields(sel.value);
    if (switchNotice) {
      if (hiddenFilled.length > 0) {
        const hiddenDiv = isOrig ? 'Imitation Gold' : 'Original Gold';
        const targetDiv = isOrig ? 'Original Gold (Made to Order)' : 'Imitation Gold';
        switchNotice.textContent = '';
        const b1 = document.createElement('strong');
        b1.textContent = 'Preserved Fields Notice: ';
        switchNotice.appendChild(b1);
        switchNotice.appendChild(document.createTextNode('Saved ' + hiddenDiv + ' fields (' + hiddenFilled.join(', ') + ') are still preserved in this form while editing. When you click '));
        const b2 = document.createElement('strong');
        b2.textContent = 'Save Changes';
        switchNotice.appendChild(b2);
        switchNotice.appendChild(document.createTextNode(' as '));
        const b3 = document.createElement('strong');
        b3.textContent = targetDiv;
        switchNotice.appendChild(b3);
        switchNotice.appendChild(document.createTextNode(', you will be asked to confirm before those incompatible fields are cleared.'));
        switchNotice.style.display = 'block';
      } else {
        switchNotice.style.display = 'none';
      }
    }
  }

  let confirmedDiscard = false;
  if (form && sel) {
    form.addEventListener('submit', function(e) {
      if (confirmedDiscard) return;
      const initialDept = sel.getAttribute('data-initial-dept') || '';
      const hiddenFilled = getPopulatedIncompatibleFields(sel.value);
      if (sel.value !== initialDept && hiddenFilled.length > 0) {
        e.preventDefault();
        const targetDiv = sel.value === 'original_gold' ? 'Original Gold (Made to Order)' : 'Imitation Gold';
        modalBody.textContent = '';
        const p1 = document.createElement('p');
        p1.style.margin = '0 0 8px';
        p1.appendChild(document.createTextNode('Saving this product as '));
        const strongDiv = document.createElement('strong');
        strongDiv.textContent = targetDiv;
        p1.appendChild(strongDiv);
        p1.appendChild(document.createTextNode(' will discard the following incompatible fields from the other jewellery division:'));
        modalBody.appendChild(p1);
        const ul = document.createElement('ul');
        ul.style.margin = '0 0 10px 18px';
        ul.style.padding = '0';
        hiddenFilled.forEach(function(lbl) {
          const li = document.createElement('li');
          li.textContent = lbl;
          ul.appendChild(li);
        });
        modalBody.appendChild(ul);
        const p2 = document.createElement('p');
        p2.style.margin = '0';
        p2.style.fontSize = '12px';
        p2.style.color = '#6C5D57';
        p2.textContent = 'Click Cancel to stay on this form and keep your entered values intact.';
        modalBody.appendChild(p2);
        modal.style.display = 'flex';
      }
    });
  }

  if (cancelBtn && modal) {
    cancelBtn.addEventListener('click', function() { modal.style.display = 'none'; });
  }
  if (proceedBtn && modal && form) {
    proceedBtn.addEventListener('click', function() {
      confirmedDiscard = true;
      modal.style.display = 'none';
      form.submit();
    });
  }

  if (sel) {
    sel.addEventListener('change', syncEditDept);
    syncEditDept();
  }
})();
</script>

<div class="admin-panel">
  <h4 style="margin:0 0 12px;">Product Gallery</h4>
  <div style="display:flex; gap:16px; flex-wrap:wrap;">
    <?php foreach ($images as $img): ?>
      <div style="border:1px solid <?= $img['is_primary'] ? '#C89B3C' : '#ddd' ?>; border-radius:8px; padding:10px; width:170px;">
        <img src="../<?= e($img['image_path']) ?>" alt="" style="width:100%; height:110px; object-fit:cover; border-radius:4px; margin-bottom:8px;">
        <div style="display:flex; gap:6px;">
          <?php if (!$img['is_primary']): ?>
            <form method="post" style="margin:0;">
              <?= csrfField() ?>
              <input type="hidden" name="form_action" value="set_primary">
              <input type="hidden" name="image_id" value="<?= (int) $img['id'] ?>">
              <button type="submit" class="btn-adm btn-adm-outline" style="padding:5px 8px; font-size:11px;">Set Primary</button>
            </form>
          <?php else: ?>
            <span style="font-size:11px; font-weight:700; color:#4A0E1B;">Primary</span>
          <?php endif; ?>
          <form method="post" style="margin:0;">
            <?= csrfField() ?>
            <input type="hidden" name="form_action" value="delete_image">
            <input type="hidden" name="image_id" value="<?= (int) $img['id'] ?>">
            <button type="submit" class="btn-adm btn-adm-danger" style="padding:5px 8px; font-size:11px;">Remove</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <h4 style="margin:22px 0 12px;">Product Videos (<?= count($videos) ?>)</h4>
  <?php if (empty($videos)): ?>
    <p style="font-size:13px; color:#6C5D57; margin:0;">No showcase videos uploaded yet. Use the form above to add MP4, WebM, or MOV clips.</p>
  <?php else: ?>
    <div style="display:flex; gap:16px; flex-wrap:wrap;">
      <?php foreach ($videos as $vid): ?>
        <div style="border:1px solid #ddd; border-radius:8px; padding:10px; width:210px;">
          <video src="../<?= e($vid['video_path']) ?>" controls muted playsinline style="width:100%; height:130px; object-fit:cover; border-radius:4px; background:#000; margin-bottom:8px;"></video>
          <form method="post" style="margin:0;">
            <?= csrfField() ?>
            <input type="hidden" name="form_action" value="delete_video">
            <input type="hidden" name="video_id" value="<?= (int) $vid['id'] ?>">
            <button type="submit" class="btn-adm btn-adm-danger" style="padding:5px 8px; font-size:11px;">Remove Video</button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
