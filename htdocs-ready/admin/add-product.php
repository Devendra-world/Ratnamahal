<?php
require_once __DIR__ . '/includes/admin-auth.php';
$pdo = getDB();
$categories = $pdo->query('SELECT * FROM categories ORDER BY display_order ASC, name ASC')->fetchAll();
$hasExtended = hasProductExtendedColumns();
$hasHashCol  = hasProductImageHashColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $dept = ($_POST['department'] ?? '') === 'imitation_gold' ? 'imitation_gold' : 'original_gold';
    $name = trim((string) ($_POST['name'] ?? ''));
    $sku  = strtoupper(trim((string) ($_POST['sku'] ?? '')));
    $slug = slugify($name) . '-' . strtolower(bin2hex(random_bytes(2)));

    $isOrig = ($dept === 'original_gold');
    $price  = $isOrig ? 0.00 : (float) ($_POST['price'] ?? 0);
    $stock  = $isOrig ? 0 : max(0, (int) ($_POST['stock_qty'] ?? 0));

    if ($name === '' || $sku === '') {
        setFlash('error', 'Product name and SKU are required.');
        header('Location: add-product.php');
        exit;
    }
    if (!$isOrig && $price <= 0) {
        setFlash('error', 'A valid positive price is required for Imitation Gold products.');
        header('Location: add-product.php');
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

    // Verify InnoDB storage engines of EVERY table written in this transaction BEFORE the first write
    $addTxnTables = ['products', 'product_images'];
    $hasVideoUploads = false;
    if (!empty($_FILES['videos']['name'][0])) {
        foreach ((array) $_FILES['videos']['error'] as $vErr) {
            if ((int) $vErr !== UPLOAD_ERR_NO_FILE) {
                $hasVideoUploads = true;
                break;
            }
        }
    }
    if ($hasVideoUploads) {
        $addTxnTables[] = 'product_videos';
    }
    if (!$isOrig && $stock > 0) {
        $addTxnTables[] = 'inventory_movements';
    }
    $addEngineCheck = checkTablesInnoDBReadiness($pdo, $addTxnTables);
    if (!$addEngineCheck['ready']) {
        setFlash('error', formatTableEngineReadinessError($addEngineCheck, 'Product creation'));
        header('Location: add-product.php');
        exit;
    }

    if (!$isOrig && $stock > 0 && (!isInventoryLedgerReady() || !areTransactionalTablesInnoDB())) {
        setFlash('error', getInventoryReadinessWarningMessage());
        header('Location: add-product.php');
        exit;
    }

    $uploadedMediaToCleanup = [];
    try {
        $pdo->beginTransaction();

        if ($hasExtended) {
            $stmt = $pdo->prepare(
                'INSERT INTO products (
                    category_id, department, name, slug, sku, short_description, description, collection_tag,
                    price, compare_at_price, pricing_mode, stock_qty, track_stock, availability_status,
                    design_style, keywords, weight_notes,
                    is_featured, is_bestseller, is_new_arrival, is_active,
                    gold_purity, gross_weight_grams, net_gold_weight_grams, stone_weight_grams, making_charges, gst_percent, hallmark_huid, certification_info,
                    imitation_material, plating_type, colour, size_info, imitation_weight_grams, stone_details, care_instructions, return_policy
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                (int) ($_POST['category_id'] ?? 0),
                $dept,
                $name,
                $slug,
                $sku,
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
            ]);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO products (
                    category_id, department, name, slug, sku, short_description, description, collection_tag,
                    price, compare_at_price, stock_qty, availability_status, is_featured, is_bestseller, is_new_arrival, is_active,
                    gold_purity, gross_weight_grams, net_gold_weight_grams, stone_weight_grams, making_charges, gst_percent, hallmark_huid, certification_info,
                    imitation_material, plating_type, colour, size_info, imitation_weight_grams, stone_details, care_instructions, return_policy
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                (int) ($_POST['category_id'] ?? 0),
                $dept,
                $name,
                $slug,
                $sku,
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
            ]);
        }

        $newProductId = (int) $pdo->lastInsertId();

        if (!$isOrig && $stock > 0) {
            recordInventoryMovement($pdo, [
                'product_id'            => $newProductId,
                'product_name_snapshot' => $name,
                'sku_snapshot'          => $sku,
                'order_id'              => null,
                'movement_type'         => 'initial_stock',
                'quantity_change'       => $stock,
                'previous_stock'        => 0,
                'new_stock'             => $stock,
                'reason'                => 'Initial stock set on product creation',
                'admin_id'              => (int) $admin['id'],
                'customer_id'           => null,
                'event_key'             => 'init:prod:' . $newProductId,
            ]);
        }

        $uploadErrors = [];
        if (!empty($_FILES['images']['name'][0])) {
            $count = count($_FILES['images']['name']);
            $uploadedCount = 0;
            for ($i = 0; $i < $count; $i++) {
                $singleFile = [
                    'name'     => $_FILES['images']['name'][$i],
                    'type'     => $_FILES['images']['type'][$i],
                    'tmp_name' => $_FILES['images']['tmp_name'][$i],
                    'error'    => $_FILES['images']['error'][$i],
                    'size'     => $_FILES['images']['size'][$i],
                ];
                if ($singleFile['error'] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $up = handleSecureImageUpload($singleFile, 'products');
                if ($up['ok']) {
                    $uploadedMediaToCleanup[] = (string) $up['path'];
                    if ($hasHashCol) {
                        $pdo->prepare('INSERT INTO product_images (product_id, image_path, file_hash, alt_text, is_primary, sort_order) VALUES (?, ?, ?, ?, ?, ?)')->execute([
                            $newProductId, $up['path'], $up['hash'] ?? null, $name, $uploadedCount === 0 ? 1 : 0, $i + 1
                        ]);
                    } else {
                        $pdo->prepare('INSERT INTO product_images (product_id, image_path, alt_text, is_primary, sort_order) VALUES (?, ?, ?, ?, ?)')->execute([
                            $newProductId, $up['path'], $name, $uploadedCount === 0 ? 1 : 0, $i + 1
                        ]);
                    }
                    $uploadedCount++;
                } else {
                    $uploadErrors[] = $up['error'] ?? 'One or more images were rejected.';
                }
            }
        }

        if (!empty($_FILES['videos']['name'][0])) {
            $vCount = count($_FILES['videos']['name']);
            for ($i = 0; $i < $vCount; $i++) {
                $singleVideo = [
                    'name'     => $_FILES['videos']['name'][$i],
                    'type'     => $_FILES['videos']['type'][$i],
                    'tmp_name' => $_FILES['videos']['tmp_name'][$i],
                    'error'    => $_FILES['videos']['error'][$i],
                    'size'     => $_FILES['videos']['size'][$i],
                ];
                if ($singleVideo['error'] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $vUp = handleSecureVideoUpload($singleVideo);
                if ($vUp['ok']) {
                    $uploadedMediaToCleanup[] = (string) $vUp['path'];
                    try {
                        $pdo->prepare('INSERT INTO product_videos (product_id, video_path, title, sort_order) VALUES (?, ?, ?, ?)')->execute([
                            $newProductId, $vUp['path'], $name, $i + 1
                        ]);
                    } catch (PDOException $e) {
                        $uploadErrors[] = 'Please run migration-security-fix.sql to enable product video storage.';
                    }
                } else {
                    $uploadErrors[] = $vUp['error'] ?? 'One or more videos were rejected.';
                }
            }
        }

        $pdo->commit();
        logAdminAction((int) $admin['id'], 'PRODUCT_CREATE', "Created product {$sku} ({$name})");
        if (!empty($uploadErrors)) {
            setFlash('error', 'Product saved, but media upload had an issue: ' . implode(' ', array_unique($uploadErrors)));
        } else {
            setFlash('success', $isOrig ? 'Made-to-Order Original Gold design published (Price on Request).' : 'Imitation Gold jewellery product published.');
        }
        header('Location: products.php');
        exit;
    } catch (InventoryLedgerUnavailableException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($uploadedMediaToCleanup as $mp) {
            deleteUnusedUploadedMediaFile($mp);
        }
        setFlash('error', $e->getMessage());
        header('Location: add-product.php');
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($uploadedMediaToCleanup as $mp) {
            deleteUnusedUploadedMediaFile($mp);
        }
        error_log('Add product failed: ' . $e->getMessage());
        setFlash('error', 'Could not save product. Please ensure the SKU is unique and all required fields are valid.');
        header('Location: add-product.php');
        exit;
    }
}

$adminTitle = 'Add Jewellery Product';
include __DIR__ . '/includes/admin-header.php';
?>
<div class="admin-panel">
  <form method="post" enctype="multipart/form-data" style="display:grid; gap:18px;">
    <?= csrfField() ?>
    <div class="form-grid-2">
      <div>
        <label>Product Type / Department *</label>
        <select name="department" id="deptSelector" class="form-control" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:6px;">
          <option value="original_gold">Original Gold Jewellery (Made to Order · Price on Request)</option>
          <option value="imitation_gold">Imitation Gold Jewellery (Regular Inventory)</option>
        </select>
      </div>
      <div>
        <label>Category *</label>
        <select name="category_id" required style="width:100%; padding:10px; border:1px solid #ccc; border-radius:6px;">
          <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label>Product Name *</label><input type="text" name="name" required style="width:100%; padding:10px; border:1px solid #ccc; border-radius:6px;"></div>
      <div><label>SKU *</label><input type="text" name="sku" required placeholder="e.g. RM-OG-1099" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:6px;"></div>

      <div id="priceFieldWrap" style="display:none;">
        <label>Listed Price (₹) *</label>
        <input type="number" step="0.01" min="1" id="priceInput" name="price" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:6px;">
      </div>
      <div id="comparePriceWrap" style="display:none;">
        <label>Compare-At Price (₹)</label>
        <input type="number" step="0.01" min="0" name="compare_at_price" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:6px;">
      </div>
      <div id="stockFieldWrap" style="display:none;">
        <label>Stock Quantity *</label>
        <input type="number" id="stockInput" name="stock_qty" min="0" value="10" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:6px;">
      </div>

      <div>
        <label>Collection</label>
        <select name="collection_tag" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:6px;">
          <option value="none">Standard</option>
          <option value="bridal">Bridal Collection</option>
          <option value="royal">Royal Collection</option>
          <option value="festive">Festive Collection</option>
          <option value="daily_wear">Daily Wear</option>
          <option value="party_wear">Party Wear</option>
          <option value="limited_edition">Limited Edition</option>
        </select>
      </div>
      <div>
        <label>Design Style (Optional)</label>
        <input type="text" name="design_style" placeholder="e.g. Temple Nakshi, Kundan Polki, Antique Filigree" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:6px;">
      </div>
      <div>
        <label>Search Keywords (Optional)</label>
        <input type="text" name="keywords" placeholder="e.g. bridal, haram, wedding, heritage" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:6px;">
      </div>
    </div>

    <div id="madeToOrderNotice" style="background:#FBF7EE; border:1px solid #E5C883; border-radius:8px; padding:12px 16px; font-size:13px; color:#5A4322;">
      <strong>Made-to-Order Original Gold Mode:</strong> Public price and physical stock are automatically disabled. Shoppers will see <strong>Price on Request</strong>, <strong>Made to Order</strong>, and a quote enquiry form.
    </div>

    <div><label>Short Summary</label><input type="text" name="short_description" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Full Description *</label><textarea name="description" rows="4" required style="width:100%; padding:10px; border:1px solid #ccc; border-radius:6px;"></textarea></div>

    <div id="origGoldFields" style="background:#FAF7F2; padding:18px; border-radius:8px; border:1px solid #E5C883;">
      <h4 style="margin:0 0 8px;">Original Gold Design Details (All Optional — Leave Blank if Customised per Order)</h4>
      <p style="font-size:12px; color:#6C5D57; margin:0 0 12px;">Only enter verified purity, hallmark, or approximate weight if known. Internal making charges are never shown publicly.</p>
      <div class="form-grid-2">
        <select name="gold_purity" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
          <option value="">Purity: Confirm with Client / Not Specified</option>
          <option value="22K">22K Gold</option>
          <option value="24K">24K Gold</option>
          <option value="20K">20K Gold</option>
          <option value="18K">18K Gold</option>
        </select>
        <input type="text" name="weight_notes" placeholder="Approx. Weight Note (e.g. ~22g–26g customisable)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="number" step="0.001" name="gross_weight_grams" placeholder="Internal Gross Weight (g) - Optional" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="number" step="0.001" name="net_gold_weight_grams" placeholder="Internal Net Gold Weight (g) - Optional" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="number" step="0.001" name="stone_weight_grams" placeholder="Internal Stone Weight (g) - Optional" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="number" step="0.01" name="making_charges" placeholder="Internal Making Estimate (₹) - Private" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="text" name="hallmark_huid" placeholder="Verified Hallmark / HUID (Only if verified)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="text" name="certification_info" placeholder="Certification Details (Only if verified)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
    </div>

    <div id="imitGoldFields" style="display:none; background:#FAF7F2; padding:18px; border-radius:8px; border:1px solid #E5C883;">
      <h4 style="margin:0 0 12px;">Imitation Gold Specifications</h4>
      <div class="form-grid-2">
        <input type="text" name="imitation_material" placeholder="Base Material" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="text" name="plating_type" placeholder="Plating Type" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="text" name="colour" placeholder="Colour" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="text" name="size_info" placeholder="Size / Length" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="number" step="0.01" name="imitation_weight_grams" placeholder="Weight (g)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="text" name="stone_details" placeholder="Stone Details" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
        <input type="number" step="0.01" name="gst_percent" value="3.00" placeholder="GST %" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
      <textarea name="care_instructions" rows="2" placeholder="Care Instructions" style="width:100%; margin-top:10px; padding:9px; border:1px solid #ccc; border-radius:6px;"></textarea>
    </div>

    <div><label>Service / Customization Note (Optional)</label><input type="text" name="return_policy" placeholder="Optional note for this design" style="width:100%; padding:10px; border:1px solid #ccc; border-radius:6px;"></div>
    <div class="form-grid-2">
      <div>
        <label>Upload Product Images (JPG, PNG, WebP, max 3 MB each)</label>
        <input type="file" name="images[]" multiple accept="image/jpeg,image/png,image/webp" style="display:block; margin-top:6px;">
      </div>
      <div>
        <label>Upload Product Videos (MP4, WebM, MOV showcase clips)</label>
        <input type="file" name="videos[]" multiple accept="video/mp4,video/webm,video/quicktime" style="display:block; margin-top:6px;">
      </div>
    </div>
    <div style="display:flex; gap:18px; flex-wrap:wrap;">
      <label><input type="checkbox" name="is_active" checked> Active / Visible</label>
      <label><input type="checkbox" name="is_featured"> Featured</label>
      <label><input type="checkbox" name="is_bestseller"> Bestseller</label>
      <label><input type="checkbox" name="is_new_arrival" checked> New Arrival</label>
    </div>
    <div><button type="submit" class="btn-adm btn-adm-primary" style="padding:12px 24px;">Publish Jewellery Product</button></div>
  </form>
</div>
<script>
(function() {
  const sel = document.getElementById('deptSelector');
  const orig = document.getElementById('origGoldFields');
  const imit = document.getElementById('imitGoldFields');
  const priceWrap = document.getElementById('priceFieldWrap');
  const compareWrap = document.getElementById('comparePriceWrap');
  const stockWrap = document.getElementById('stockFieldWrap');
  const priceInput = document.getElementById('priceInput');
  const stockInput = document.getElementById('stockInput');
  const mtoNotice = document.getElementById('madeToOrderNotice');

  function syncDeptUI() {
    const isOrig = sel.value === 'original_gold';
    orig.style.display = isOrig ? 'block' : 'none';
    imit.style.display = isOrig ? 'none' : 'block';
    priceWrap.style.display = isOrig ? 'none' : 'block';
    compareWrap.style.display = isOrig ? 'none' : 'block';
    stockWrap.style.display = isOrig ? 'none' : 'block';
    mtoNotice.style.display = isOrig ? 'block' : 'none';
    if (priceInput) priceInput.required = !isOrig;
    if (stockInput) stockInput.required = !isOrig;
  }

  sel.addEventListener('change', syncDeptUI);
  syncDeptUI();
})();
</script>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
