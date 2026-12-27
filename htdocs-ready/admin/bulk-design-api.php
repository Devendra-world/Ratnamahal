<?php
/**
 * RatnaMahal — Admin-Only Bulk Design Studio API
 * Handles adaptive-chunk image uploads, secure ZIP extraction, SHA-256 duplicate detection,
 * optional CSV/JSON metadata import, category/type compatibility enforcement,
 * bulk staging edits, strict pre-publish validation, and explicit admin draft/live publishing.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
sendNoCacheHeaders();

$admin = currentAdmin();
if (!$admin || !in_array($admin['role'], ['super_admin', 'manager', 'editor'], true)) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Administrator authentication required.']);
    exit;
}

$pdo    = getDB();
$action = (string) ($_REQUEST['action'] ?? '');

/**
 * Helper to emit JSON and exit cleanly.
 */
function bulkJson(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Fix 1: Detect oversized POST payloads that exceed PHP post_max_size before CSRF check.
 * When post_max_size is exceeded, PHP empties both $_POST and $_FILES while CONTENT_LENGTH > 0.
 */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && empty($_POST)
    && empty($_FILES)
    && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
) {
    $limits = getServerUploadLimits();
    bulkJson([
        'ok'    => false,
        'error' => 'Upload exceeded the server post_max_size limit (' . $limits['post_max_label'] . '). Upload fewer or smaller images per chunk, or keep ZIP archives under the server limit.',
    ], 413);
}

/**
 * Serves downloadable CSV or JSON metadata templates (GET).
 */
if ($action === 'download_template') {
    $fmt = ($_GET['format'] ?? 'csv') === 'json' ? 'json' : 'csv';
    if ($fmt === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="ratnamahal-bulk-design-template.json"');
        $sample = [
            [
                'image_filename'    => 'bridal-haram-01.jpg',
                'product_name'      => 'Royal Temple Gold Bridal Haram',
                'category'          => 'Gold Necklaces',
                'product_type'      => 'original_gold',
                'design_style'      => 'South Indian Temple Nakshi',
                'short_description' => 'Heirloom bridal gold haram crafted made to order.',
                'full_description'  => 'Handcrafted traditional temple haram motif designed for bespoke bridal commissions. Crafted to order in your preferred gold purity and weight.',
                'keywords'          => 'bridal, haram, temple gold, wedding necklace, made to order',
                'image_alt_text'    => 'Royal temple bridal gold necklace design',
                'purity'            => '',
                'weight'            => '',
                'status'            => 'draft',
            ],
            [
                'image_filename'    => 'kemp-jhumka-02.jpg',
                'product_name'      => 'Kemp Pearl Drop Heritage Jhumkas',
                'category'          => 'Imitation Jewellery',
                'product_type'      => 'imitation_gold',
                'design_style'      => 'Antique Kemp Festive',
                'short_description' => 'Matte gold-tone festive jhumkas with pearl drops.',
                'full_description'  => 'Lightweight festive jhumkas finished in antique matte gold-tone plating with pearl-style bead drops.',
                'keywords'          => 'imitation, jhumka, kemp earrings, festive, pearl',
                'image_alt_text'    => 'Antique gold-tone kemp jhumka earrings with pearl drops',
                'purity'            => '',
                'weight'            => '28g',
                'price'             => '1450',
                'stock_qty'         => '12',
                'status'            => 'draft',
            ],
        ];
        echo json_encode($sample, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ratnamahal-bulk-design-template.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'image_filename', 'product_name', 'category', 'product_type', 'design_style',
        'short_description', 'full_description', 'keywords', 'image_alt_text', 'purity', 'weight',
        'price', 'stock_qty', 'status'
    ]);
    fputcsv($out, [
        'bridal-haram-01.jpg', 'Royal Temple Gold Bridal Haram', 'Gold Necklaces', 'original_gold',
        'South Indian Temple Nakshi', 'Heirloom bridal gold haram crafted made to order.',
        'Handcrafted traditional temple haram motif designed for bespoke bridal commissions. Leave purity and weight blank unless verified.',
        'bridal, haram, temple gold, wedding necklace', 'Royal temple bridal gold necklace design', '', '', '', '', 'draft'
    ]);
    fputcsv($out, [
        'kemp-jhumka-02.jpg', 'Kemp Pearl Drop Heritage Jhumkas', 'Imitation Jewellery', 'imitation_gold',
        'Antique Kemp Festive', 'Matte gold-tone festive jhumkas with pearl drops.',
        'Lightweight festive jhumkas finished in antique matte gold-tone plating with pearl-style drops.',
        'imitation, jhumka, kemp earrings, festive', 'Antique gold-tone kemp jhumka earrings with pearl drops', '', '28g', '1450', '12', 'draft'
    ]);
    fclose($out);
    exit;
}

// Verify bulk tables exist before proceeding
try {
    $pdo->query('SELECT 1 FROM bulk_design_batches LIMIT 1');
    $pdo->query('SELECT 1 FROM bulk_design_items LIMIT 1');
} catch (Throwable $e) {
    bulkJson(['ok' => false, 'error' => 'Bulk Design Studio tables are missing. Please import database/database.sql (or the Bulk Design Studio SQL migration) in phpMyAdmin.'], 500);
}

// All POST actions require valid CSRF token
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrfToken()) {
    bulkJson(['ok' => false, 'error' => 'Security session expired. Please refresh the page and try again.'], 403);
}

/**
 * Generates an initial clean staging title from a descriptive filename.
 * Raw camera/social filenames (e.g. FB_IMG_14895084264301.jpg, IMG_2025.jpg) become "Untitled Jewellery Design".
 */
function suggestProductNameFromFilename(string $filename): string
{
    $base  = pathinfo($filename, PATHINFO_FILENAME);
    $clean = preg_replace('/[_\-]+/', ' ', $base);
    $clean = preg_replace('/\s+/', ' ', trim((string) $clean));
    $looksLikeRawFilename = ($clean === '')
        || preg_match('/^(fb\s*img|img|dsc|pxl|wa|whatsapp|screenshot|photo|image|vid|dcim|snap|pic)\b/i', $clean)
        || preg_match('/^[0-9\s]+$/', $clean)
        || preg_match('/\d{6,}/', $clean);
    if ($looksLikeRawFilename) {
        return 'Untitled Jewellery Design';
    }
    return mb_substr(ucwords(strtolower($clean)), 0, 180);
}

/**
 * Returns true if a product name is still an unedited placeholder or raw camera/social filename.
 */
function isPlaceholderProductName(string $name): bool
{
    $n = strtolower(trim($name));
    if ($n === '' || $n === 'untitled jewellery design' || preg_match('/^(pending\b|untitled\b)/i', $n)) {
        return true;
    }
    if (preg_match('/\.(jpe?g|png|webp|gif)$/i', $n)) {
        return true;
    }
    if (preg_match('/^(fb[\s_-]*img|img|dsc|pxl|whatsapp|screenshot)[\s_-]*\d+/i', $n)) {
        return true;
    }
    return false;
}

/**
 * Parses an optional positive/non-negative decimal input cleanly.
 */
function parseOptionalDecimal(mixed $raw, float $min = 0.0, float $max = 99999999.99, int $scale = 2): ?float
{
    if ($raw === null) {
        return null;
    }
    $s = trim((string) $raw);
    if ($s === '' || !is_numeric($s)) {
        return null;
    }
    $val = round((float) $s, $scale);
    if ($val < $min || $val > $max) {
        return null;
    }
    return $val;
}

/**
 * Normalizes a filename for resilient matching (case-insensitive basename).
 */
function normalizeMatchKey(string $filename): string
{
    return strtolower(trim(basename(str_replace('\\', '/', $filename))));
}

/**
 * Fix 3: Validates that a category exists and its department is compatible with product_type.
 * Allows department='both' or exact department match. Allows any valid category when product_type='unassigned'.
 *
 * @return array{ok:bool, error?:string, category:?array}
 */
function validateCategoryProductTypeCompatibility(PDO $pdo, ?int $catId, string $productType): array
{
    if ($catId === null || $catId <= 0) {
        return ['ok' => true, 'category' => null];
    }

    $stmt = $pdo->prepare('SELECT id, name, slug, department FROM categories WHERE id = ? LIMIT 1');
    $stmt->execute([$catId]);
    $cat = $stmt->fetch();
    if (!$cat) {
        return ['ok' => false, 'error' => 'Selected category no longer exists. Please choose a valid category.', 'category' => null];
    }

    if (in_array($productType, ['original_gold', 'imitation_gold'], true)) {
        $catDept = (string) ($cat['department'] ?? 'both');
        if ($catDept !== 'both' && $catDept !== $productType) {
            $catLabel  = $catDept === 'original_gold' ? 'Real Gold' : 'Imitation Jewellery';
            $typeLabel = $productType === 'original_gold' ? 'Real Gold' : 'Imitation Jewellery';
            return [
                'ok'       => false,
                'error'    => 'Category "' . $cat['name'] . '" belongs to ' . $catLabel . ' and cannot be assigned to a ' . $typeLabel . ' product.',
                'category' => $cat,
            ];
        }
    }

    return ['ok' => true, 'category' => $cat];
}

/**
 * Checks whether a SHA-256 hash already exists in published product_images or active bulk_design_items.
 *
 * @return array{is_duplicate:bool, reason:?string}
 */
function checkDuplicateImageHash(PDO $pdo, string $sha256, int $currentBatchId): array
{
    if (hasProductImageHashColumn()) {
        $stmt = $pdo->prepare(
            'SELECT p.name, p.sku FROM product_images pi
             INNER JOIN products p ON p.id = pi.product_id
             WHERE pi.file_hash = ? LIMIT 1'
        );
        $stmt->execute([$sha256]);
        $existingProd = $stmt->fetch();
        if ($existingProd) {
            return [
                'is_duplicate' => true,
                'reason'       => 'Duplicate of catalog product "' . $existingProd['name'] . '" (' . $existingProd['sku'] . ')',
            ];
        }

        // Backfill hashes for up to 40 unhashed uploaded files lazily
        $unhashed = $pdo->query("SELECT id, product_id, image_path FROM product_images WHERE file_hash IS NULL AND image_path LIKE 'uploads/%' LIMIT 40")->fetchAll();
        foreach ($unhashed as $uRow) {
            $abs = __DIR__ . '/../' . ltrim((string) $uRow['image_path'], '/');
            if (is_file($abs) && is_readable($abs)) {
                $h = (string) hash_file('sha256', $abs);
                $pdo->prepare('UPDATE product_images SET file_hash = ? WHERE id = ?')->execute([$h, (int) $uRow['id']]);
                if (hash_equals($h, $sha256)) {
                    $pInfo = $pdo->prepare('SELECT name, sku FROM products WHERE id = ? LIMIT 1');
                    $pInfo->execute([(int) $uRow['product_id']]);
                    $pRow = $pInfo->fetch();
                    return [
                        'is_duplicate' => true,
                        'reason'       => 'Duplicate of catalog product "' . ($pRow['name'] ?? 'Existing Design') . '"',
                    ];
                }
            }
        }
    }

    $bStmt = $pdo->prepare(
        "SELECT id, batch_id, original_filename FROM bulk_design_items
         WHERE file_hash = ? AND import_status != 'removed'
         ORDER BY id ASC LIMIT 1"
    );
    $bStmt->execute([$sha256]);
    $existingBulk = $bStmt->fetch();
    if ($existingBulk) {
        $scope = ((int) $existingBulk['batch_id'] === $currentBatchId) ? 'this batch' : 'an earlier batch';
        return [
            'is_duplicate' => true,
            'reason'       => 'Duplicate of "' . $existingBulk['original_filename'] . '" already staged in ' . $scope,
        ];
    }

    return ['is_duplicate' => false, 'reason' => null];
}

/**
 * Recomputes and persists live counts for a batch.
 */
function refreshBatchMetrics(PDO $pdo, int $batchId): array
{
    $stmt = $pdo->prepare(
        "SELECT
            COUNT(*) AS active_items,
            SUM(CASE WHEN import_status = 'awaiting_review' THEN 1 ELSE 0 END) AS awaiting_review,
            SUM(CASE WHEN import_status = 'published' THEN 1 ELSE 0 END) AS imported_count,
            SUM(CASE WHEN import_status = 'draft_saved' THEN 1 ELSE 0 END) AS draft_count,
            SUM(CASE WHEN import_status = 'skipped_duplicate' THEN 1 ELSE 0 END) AS skipped_dup_count,
            SUM(CASE WHEN is_duplicate = 1 AND import_status != 'removed' THEN 1 ELSE 0 END) AS flagged_dup_count,
            SUM(CASE WHEN import_status = 'failed' THEN 1 ELSE 0 END) AS failed_items
         FROM bulk_design_items
         WHERE batch_id = ? AND import_status != 'removed'"
    );
    $stmt->execute([$batchId]);
    $agg = $stmt->fetch() ?: [];

    $batchStmt = $pdo->prepare('SELECT * FROM bulk_design_batches WHERE id = ? LIMIT 1');
    $batchStmt->execute([$batchId]);
    $batch = $batchStmt->fetch();
    if (!$batch) {
        return [];
    }

    $processedCount = (int) ($agg['active_items'] ?? 0);
    $importedCount  = (int) ($agg['imported_count'] ?? 0);
    $draftCount     = (int) ($agg['draft_count'] ?? 0);
    $skippedDup     = (int) ($agg['skipped_dup_count'] ?? 0);
    $flaggedDup     = (int) ($agg['flagged_dup_count'] ?? 0);
    $failedItems    = (int) ($agg['failed_items'] ?? 0);
    $totalUploaded  = max((int) $batch['total_uploaded'], $processedCount);

    $pdo->prepare(
        'UPDATE bulk_design_batches
         SET total_uploaded = ?, processed_count = ?, duplicate_count = ?, imported_count = ?, draft_count = ?
         WHERE id = ?'
    )->execute([$totalUploaded, $processedCount, $skippedDup, $importedCount, $draftCount, $batchId]);

    $failedCount = max((int) $batch['failed_count'], $failedItems);

    return [
        'id'                => (int) $batch['id'],
        'batch_code'        => $batch['batch_code'],
        'created_at'        => $batch['created_at'],
        'total_uploaded'    => $totalUploaded,
        'processed_count'   => $processedCount,
        'awaiting_review'   => (int) ($agg['awaiting_review'] ?? 0),
        'imported_count'    => $importedCount,
        'draft_count'       => $draftCount,
        'duplicate_skipped' => $skippedDup,
        'duplicate_flagged' => $flaggedDup,
        'failed_count'      => $failedCount,
    ];
}

/**
 * Loads batch summary + items + categories + recent batches + server upload metadata.
 */
function buildBatchStatePayload(PDO $pdo, int $batchId): array
{
    $report = refreshBatchMetrics($pdo, $batchId);
    $itemsStmt = $pdo->prepare(
        "SELECT i.*, c.name AS category_name, c.department AS category_department, p.slug AS published_slug
         FROM bulk_design_items i
         LEFT JOIN categories c ON c.id = i.category_id
         LEFT JOIN products p ON p.id = i.published_product_id
         WHERE i.batch_id = ? AND i.import_status != 'removed'
         ORDER BY i.id DESC"
    );
    $itemsStmt->execute([$batchId]);
    $items = $itemsStmt->fetchAll();

    // Verify staged image file existence on disk (never auto-deleting DB rows)
    $missingImageCount = 0;
    foreach ($items as &$it) {
        if (!isset($it['image_alt_text'])) {
            $it['image_alt_text'] = '';
        }

        $imgCheck = resolveStagedBulkImagePath((string) ($it['stored_image_path'] ?? ''));
        $it['image_file_exists']      = (bool) $imgCheck['exists'];
        $it['image_file_status']      = (string) $imgCheck['status'];
        $it['image_file_issue']       = (string) $imgCheck['reason'];
        $it['image_suggested_relink'] = $imgCheck['suggested_relink_path'];
        if (!$imgCheck['exists']) {
            $missingImageCount++;
        }
    }
    unset($it);

    $report['missing_image_count'] = $missingImageCount;

    $categories = $pdo->query('SELECT id, name, slug, department FROM categories ORDER BY display_order ASC, name ASC')->fetchAll();
    $batches    = $pdo->query('SELECT id, batch_code, total_uploaded, imported_count, draft_count, created_at FROM bulk_design_batches ORDER BY id DESC LIMIT 15')->fetchAll();

    return [
        'ok'                   => true,
        'batch'                => $report,
        'items'                => $items,
        'categories'           => $categories,
        'batches'              => $batches,
        'has_alt_text_column'  => hasBulkItemAltTextColumn(),
        'has_complete_columns' => hasBulkItemCompleteColumns(),
        'upload_limits'        => getServerUploadLimits(),
    ];
}

/**
 * Normalizes product_type from CSV/JSON strictly. Returns 'unassigned' when uncertain.
 */
function parseProductTypeStrict(?string $raw): string
{
    $v = strtolower(trim((string) $raw));
    $v = str_replace([' ', '-'], '_', $v);
    if (in_array($v, ['original_gold', 'real_gold', 'gold', 'real', 'made_to_order_gold', 'real_gold_made_to_order'], true)) {
        return 'original_gold';
    }
    if (in_array($v, ['imitation_gold', 'imitation', 'artificial', 'fashion', 'micro_plated', 'imitation_jewellery'], true)) {
        return 'imitation_gold';
    }
    return 'unassigned';
}

/**
 * Normalizes purity strictly — never invents values.
 */
function parsePurityStrict(?string $raw): ?string
{
    $v = strtoupper(trim((string) $raw));
    if (in_array($v, ['18K', '20K', '22K', '24K'], true)) {
        return $v;
    }
    if (preg_match('/^(18|20|22|24)\s*K(?:T|ARAT)?$/', $v, $m)) {
        return $m[1] . 'K';
    }
    return null;
}

// -----------------------------------------------------------------------------
// ACTION: create_batch
// -----------------------------------------------------------------------------
if ($action === 'create_batch' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = 'BDS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
    $ins = $pdo->prepare('INSERT INTO bulk_design_batches (batch_code, admin_id) VALUES (?, ?)');
    $ins->execute([$code, (int) $admin['id']]);
    $newBatchId = (int) $pdo->lastInsertId();
    logAdminAction((int) $admin['id'], 'BULK_BATCH_CREATE', "Opened Bulk Design Studio batch {$code}");
    bulkJson(buildBatchStatePayload($pdo, $newBatchId));
}

// -----------------------------------------------------------------------------
// ACTION: get_batch
// -----------------------------------------------------------------------------
if ($action === 'get_batch') {
    $batchId = (int) ($_GET['batch_id'] ?? 0);
    if ($batchId <= 0) {
        $batchId = (int) $pdo->query('SELECT id FROM bulk_design_batches ORDER BY id DESC LIMIT 1')->fetchColumn();
    }
    if ($batchId <= 0) {
        $code = 'BDS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $pdo->prepare('INSERT INTO bulk_design_batches (batch_code, admin_id) VALUES (?, ?)')->execute([$code, (int) $admin['id']]);
        $batchId = (int) $pdo->lastInsertId();
    }
    bulkJson(buildBatchStatePayload($pdo, $batchId));
}

// -----------------------------------------------------------------------------
// ACTION: consistency_audit (Read-only audit of staged bulk items, catalog images & orphaned disk files)
// -----------------------------------------------------------------------------
if ($action === 'consistency_audit') {
    $audit = auditBulkAndCatalogFileConsistency($pdo);
    bulkJson([
        'ok'    => true,
        'audit' => $audit,
    ]);
}

// -----------------------------------------------------------------------------
// ACTION: upload_images (adaptive-chunk multi-image upload)
// -----------------------------------------------------------------------------
if ($action === 'upload_images' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $batchId = (int) ($_POST['batch_id'] ?? 0);
    $bCheck = $pdo->prepare('SELECT id FROM bulk_design_batches WHERE id = ? LIMIT 1');
    $bCheck->execute([$batchId]);
    if (!$bCheck->fetchColumn()) {
        bulkJson(['ok' => false, 'error' => 'Invalid batch selected.'], 400);
    }

    if (empty($_FILES['images']['name']) || !is_array($_FILES['images']['name'])) {
        bulkJson(['ok' => false, 'error' => 'No image files were received.'], 400);
    }

    $count = count($_FILES['images']['name']);
    if ($count > 20) {
        bulkJson(['ok' => false, 'error' => 'Please upload at most 20 images per chunk request.'], 400);
    }

    $insItem = $pdo->prepare(
        'INSERT INTO bulk_design_items (
            batch_id, original_filename, stored_image_path, file_hash, file_size,
            is_duplicate, duplicate_reason, product_name, product_type, metadata_source, import_status
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, "unassigned", "manual", "awaiting_review")'
    );

    $added        = 0;
    $addedItemIds = [];
    $duplicates   = 0;
    $failures     = [];

    for ($i = 0; $i < $count; $i++) {
        $origName = (string) ($_FILES['images']['name'][$i] ?? 'image');
        $single = [
            'name'     => $origName,
            'type'     => $_FILES['images']['type'][$i] ?? '',
            'tmp_name' => $_FILES['images']['tmp_name'][$i] ?? '',
            'error'    => $_FILES['images']['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size'     => $_FILES['images']['size'][$i] ?? 0,
        ];
        if ($single['error'] === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        $pdo->prepare('UPDATE bulk_design_batches SET total_uploaded = total_uploaded + 1 WHERE id = ?')->execute([$batchId]);

        $up = handleSecureImageUpload($single, 'products');
        if (!$up['ok']) {
            $pdo->prepare('UPDATE bulk_design_batches SET failed_count = failed_count + 1 WHERE id = ?')->execute([$batchId]);
            $failures[] = ['filename' => $origName, 'error' => $up['error'] ?? 'Rejected by security validation.'];
            continue;
        }

        $persistedCheck = resolveStagedBulkImagePath((string) ($up['path'] ?? ''));
        if (!$persistedCheck['exists']) {
            $pdo->prepare('UPDATE bulk_design_batches SET failed_count = failed_count + 1 WHERE id = ?')->execute([$batchId]);
            $failures[] = ['filename' => $origName, 'error' => 'Image upload did not persist cleanly to server disk (' . $persistedCheck['reason'] . '). Please retry.'];
            continue;
        }

        $dup = checkDuplicateImageHash($pdo, (string) $up['hash'], $batchId);
        if ($dup['is_duplicate']) {
            $duplicates++;
        }

        $insItem->execute([
            $batchId,
            mb_substr(basename(str_replace('\\', '/', $origName)), 0, 255),
            $up['path'],
            $up['hash'],
            (int) ($up['size'] ?? 0),
            $dup['is_duplicate'] ? 1 : 0,
            $dup['reason'],
            suggestProductNameFromFilename($origName),
        ]);
        $addedItemIds[] = (int) $pdo->lastInsertId();
        $added++;
    }

    $payload = buildBatchStatePayload($pdo, $batchId);
    $payload['chunk_summary'] = [
        'added'          => $added,
        'added_item_ids' => $addedItemIds,
        'duplicates'     => $duplicates,
        'failures'       => $failures,
    ];
    bulkJson($payload);
}

// -----------------------------------------------------------------------------
// ACTION: upload_zip (secure ZIP extraction for InfinityFree shared hosting)
// -----------------------------------------------------------------------------
if ($action === 'upload_zip' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $batchId = (int) ($_POST['batch_id'] ?? 0);
    $bCheck = $pdo->prepare('SELECT id FROM bulk_design_batches WHERE id = ? LIMIT 1');
    $bCheck->execute([$batchId]);
    if (!$bCheck->fetchColumn()) {
        bulkJson(['ok' => false, 'error' => 'Invalid batch selected.'], 400);
    }

    if (!class_exists('ZipArchive')) {
        bulkJson(['ok' => false, 'error' => 'PHP ZipArchive extension is not enabled on this server. Please use multi-image upload instead.'], 400);
    }

    $limits = getServerUploadLimits();
    if (empty($_FILES['zip_file']) || ($_FILES['zip_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $err = (int) ($_FILES['zip_file']['error'] ?? UPLOAD_ERR_NO_FILE);
        $msg = ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE)
            ? 'ZIP file exceeds the server upload limit (' . $limits['upload_max_label'] . '). Split larger collections into smaller ZIPs or use multi-image upload.'
            : 'Please select a valid ZIP archive containing jewellery images.';
        bulkJson(['ok' => false, 'error' => $msg], 400);
    }

    $zipFile     = $_FILES['zip_file'];
    $maxZipBytes = max(1024 * 1024, (int) ($limits['max_zip_bytes'] ?? (10 * 1024 * 1024)));
    if ((int) $zipFile['size'] <= 0 || (int) $zipFile['size'] > $maxZipBytes) {
        $mbCap = round($maxZipBytes / (1024 * 1024), 1);
        bulkJson(['ok' => false, 'error' => "ZIP archive exceeds this server's upload limit ({$mbCap} MB). Use PDF or multi-image upload instead (no file size limit)."], 400);
    }

    if (!is_uploaded_file($zipFile['tmp_name'])) {
        bulkJson(['ok' => false, 'error' => 'Invalid ZIP upload source.'], 400);
    }

    $ext = strtolower(pathinfo((string) $zipFile['name'], PATHINFO_EXTENSION));
    if ($ext !== 'zip') {
        bulkJson(['ok' => false, 'error' => 'Only .zip archives are accepted.'], 400);
    }

    $zip = new ZipArchive();
    if ($zip->open($zipFile['tmp_name']) !== true) {
        bulkJson(['ok' => false, 'error' => 'Unable to open ZIP archive. Please verify the file is not corrupted.'], 400);
    }

    $insItem = $pdo->prepare(
        'INSERT INTO bulk_design_items (
            batch_id, original_filename, stored_image_path, file_hash, file_size,
            is_duplicate, duplicate_reason, product_name, product_type, metadata_source, import_status
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, "unassigned", "manual", "awaiting_review")'
    );

    $maxEntries           = 500;
    $maxTotalUncompressed = 250 * 1024 * 1024;
    $runningUncompressed  = 0;
    $processedImages      = 0;
    $added                = 0;
    $addedItemIds         = [];
    $duplicates           = 0;
    $failures             = [];

    for ($idx = 0; $idx < $zip->numFiles; $idx++) {
        $stat = $zip->statIndex($idx);
        if (!$stat || !isset($stat['name'])) {
            continue;
        }
        $entryName = (string) $stat['name'];

        if (str_ends_with($entryName, '/') || str_contains($entryName, '__MACOSX/') || str_starts_with(basename($entryName), '.')) {
            continue;
        }

        if (str_contains($entryName, '..') || str_starts_with($entryName, '/') || str_starts_with($entryName, '\\')) {
            $failures[] = ['filename' => basename($entryName), 'error' => 'Blocked unsafe archive path.'];
            continue;
        }

        $baseName = basename(str_replace('\\', '/', $entryName));
        $entryExt = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
        if (!in_array($entryExt, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $failures[] = ['filename' => $baseName, 'error' => 'Skipped non-image file (' . ($entryExt ?: 'no extension') . ').'];
            continue;
        }

        if ($processedImages >= $maxEntries) {
            $failures[] = ['filename' => $baseName, 'error' => 'Maximum 100 images per ZIP archive reached. Upload remaining images in a second ZIP.'];
            break;
        }

        $entrySize = (int) ($stat['size'] ?? 0);
        if ($entrySize <= 0 || $entrySize > UPLOAD_MAX_BYTES) {
            $pdo->prepare('UPDATE bulk_design_batches SET total_uploaded = total_uploaded + 1, failed_count = failed_count + 1 WHERE id = ?')->execute([$batchId]);
            $failures[] = ['filename' => $baseName, 'error' => 'Image exceeds 3 MB per-file limit or is empty.'];
            continue;
        }

        $runningUncompressed += $entrySize;
        if ($runningUncompressed > $maxTotalUncompressed) {
            $failures[] = ['filename' => $baseName, 'error' => 'Archive uncompressed size safety limit (60 MB) exceeded.'];
            break;
        }

        $processedImages++;
        $pdo->prepare('UPDATE bulk_design_batches SET total_uploaded = total_uploaded + 1 WHERE id = ?')->execute([$batchId]);

        $stream = $zip->getStream($entryName);
        if (!$stream) {
            $pdo->prepare('UPDATE bulk_design_batches SET failed_count = failed_count + 1 WHERE id = ?')->execute([$batchId]);
            $failures[] = ['filename' => $baseName, 'error' => 'Could not extract file stream from ZIP.'];
            continue;
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'rmzip_');
        if ($tmpFile === false) {
            fclose($stream);
            $pdo->prepare('UPDATE bulk_design_batches SET failed_count = failed_count + 1 WHERE id = ?')->execute([$batchId]);
            $failures[] = ['filename' => $baseName, 'error' => 'Server temporary folder unavailable.'];
            continue;
        }

        $outFh = fopen($tmpFile, 'wb');
        $bytesWritten = 0;
        $overflow = false;
        while (!feof($stream)) {
            $chunk = fread($stream, 65536);
            if ($chunk === false) {
                break;
            }
            $bytesWritten += strlen($chunk);
            if ($bytesWritten > UPLOAD_MAX_BYTES) {
                $overflow = true;
                break;
            }
            fwrite($outFh, $chunk);
        }
        fclose($stream);
        fclose($outFh);

        if ($overflow) {
            @unlink($tmpFile);
            $pdo->prepare('UPDATE bulk_design_batches SET failed_count = failed_count + 1 WHERE id = ?')->execute([$batchId]);
            $failures[] = ['filename' => $baseName, 'error' => 'Extracted image exceeded 3 MB safety cap.'];
            continue;
        }

        $validated = handleSecureExtractedImageFile($tmpFile, $baseName, 'products');
        if (is_file($tmpFile)) {
            @unlink($tmpFile);
        }

        if (!$validated['ok']) {
            $pdo->prepare('UPDATE bulk_design_batches SET failed_count = failed_count + 1 WHERE id = ?')->execute([$batchId]);
            $failures[] = ['filename' => $baseName, 'error' => $validated['error'] ?? 'Invalid or corrupted image rejected.'];
            continue;
        }

        $persistedCheck = resolveStagedBulkImagePath((string) ($validated['path'] ?? ''));
        if (!$persistedCheck['exists']) {
            $pdo->prepare('UPDATE bulk_design_batches SET failed_count = failed_count + 1 WHERE id = ?')->execute([$batchId]);
            $failures[] = ['filename' => $baseName, 'error' => 'Extracted image did not persist cleanly to server disk (' . $persistedCheck['reason'] . ').'];
            continue;
        }

        $dup = checkDuplicateImageHash($pdo, (string) $validated['hash'], $batchId);
        if ($dup['is_duplicate']) {
            $duplicates++;
        }

        $insItem->execute([
            $batchId,
            mb_substr($baseName, 0, 255),
            $validated['path'],
            $validated['hash'],
            (int) ($validated['size'] ?? 0),
            $dup['is_duplicate'] ? 1 : 0,
            $dup['reason'],
            suggestProductNameFromFilename($baseName),
        ]);
        $addedItemIds[] = (int) $pdo->lastInsertId();
        $added++;
    }

    $zip->close();
    logAdminAction((int) $admin['id'], 'BULK_ZIP_UPLOAD', "Extracted {$added} image(s) from ZIP into batch #{$batchId}");

    $payload = buildBatchStatePayload($pdo, $batchId);
    $payload['zip_summary'] = [
        'added'          => $added,
        'added_item_ids' => $addedItemIds,
        'duplicates'     => $duplicates,
        'failures'       => $failures,
    ];
    bulkJson($payload);
}


// -----------------------------------------------------------------------------
// ACTION: list_relink_candidates (Lists valid existing files in uploads/products/ for admin relinking)
// -----------------------------------------------------------------------------
if ($action === 'list_relink_candidates') {
    $dirAbs = realpath(__DIR__ . '/../uploads/products');
    if ($dirAbs === false || !is_dir($dirAbs)) {
        bulkJson(['ok' => true, 'files' => []]);
    }

    $linkedCounts = [];
    try {
        foreach ($pdo->query("SELECT image_path, COUNT(*) AS cnt FROM product_images GROUP BY image_path")->fetchAll() as $r) {
            $k = ltrim((string) $r['image_path'], '/');
            $linkedCounts[$k] = ($linkedCounts[$k] ?? 0) + (int) $r['cnt'];
        }
        foreach ($pdo->query("SELECT stored_image_path, COUNT(*) AS cnt FROM bulk_design_items WHERE import_status != 'removed' GROUP BY stored_image_path")->fetchAll() as $r) {
            $k = ltrim((string) $r['stored_image_path'], '/');
            $linkedCounts[$k] = ($linkedCounts[$k] ?? 0) + (int) $r['cnt'];
        }
    } catch (Throwable $e) {
        // Non-fatal; continue listing files
    }

    $entries = @scandir($dirAbs);
    $files   = [];
    if (is_array($entries)) {
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }
            $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                continue;
            }
            $abs = $dirAbs . DIRECTORY_SEPARATOR . $entry;
            $sz  = @filesize($abs);
            if (!is_file($abs) || !is_readable($abs) || $sz === false || $sz <= 0) {
                continue;
            }
            $rel = 'uploads/products/' . $entry;
            $files[] = [
                'path'         => $rel,
                'filename'     => $entry,
                'size'         => (int) $sz,
                'modified_at'  => date('Y-m-d H:i', (int) (@filemtime($abs) ?: time())),
                'linked_count' => (int) ($linkedCounts[$rel] ?? 0),
            ];
        }
    }

    usort($files, static fn(array $a, array $b): int => strcmp($b['modified_at'], $a['modified_at']));
    bulkJson(['ok' => true, 'files' => array_slice($files, 0, 200)]);
}

// -----------------------------------------------------------------------------
// ACTION: reupload_item_image (Re-upload missing or broken staged image without losing item metadata)
// -----------------------------------------------------------------------------
if ($action === 'reupload_item_image' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $batchId = (int) ($_POST['batch_id'] ?? 0);
    $itemId  = (int) ($_POST['item_id'] ?? 0);

    $stmt = $pdo->prepare(
        "SELECT * FROM bulk_design_items
         WHERE id = ? AND batch_id = ? AND import_status != 'removed'
         LIMIT 1"
    );
    $stmt->execute([$itemId, $batchId]);
    $item = $stmt->fetch();
    if (!$item) {
        bulkJson(['ok' => false, 'error' => 'Staged item not found.'], 404);
    }

    if (empty($_FILES['image']) || ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        bulkJson(['ok' => false, 'error' => 'Please select a replacement JPG, PNG, or WebP image file.'], 400);
    }

    $up = handleSecureImageUpload($_FILES['image'], 'products');
    if (!$up['ok']) {
        bulkJson(['ok' => false, 'error' => $up['error'] ?? 'Replacement image failed security validation.'], 400);
    }

    $persisted = resolveStagedBulkImagePath((string) ($up['path'] ?? ''));
    if (!$persisted['exists']) {
        bulkJson(['ok' => false, 'error' => 'Replacement image could not be verified on server disk: ' . $persisted['reason']], 500);
    }

    $dup = checkDuplicateImageHash($pdo, (string) $up['hash'], $batchId);
    $isPublished = in_array((string) $item['import_status'], ['published', 'draft_saved'], true);

    $pdo->prepare(
        "UPDATE bulk_design_items
         SET stored_image_path = ?, file_hash = ?, file_size = ?, is_duplicate = ?, duplicate_reason = ?,
             error_message = NULL,
             import_status = CASE WHEN import_status = 'failed' THEN 'awaiting_review' ELSE import_status END
         WHERE id = ? AND batch_id = ?"
    )->execute([
        $up['path'],
        $up['hash'],
        (int) ($up['size'] ?? 0),
        $dup['is_duplicate'] ? 1 : 0,
        $dup['reason'],
        $itemId,
        $batchId,
    ]);

    // If this item is already linked to a published/draft product whose primary image path matched the broken path, repair that link too without touching any other valid files
    if ($isPublished && !empty($item['published_product_id']) && !empty($item['stored_image_path'])) {
        $oldPath = (string) $item['stored_image_path'];
        $oldCheck = resolveStagedBulkImagePath($oldPath);
        if (!$oldCheck['exists']) {
            if (hasProductImageHashColumn()) {
                $pdo->prepare('UPDATE product_images SET image_path = ?, file_hash = ? WHERE product_id = ? AND image_path = ?')
                    ->execute([$up['path'], $up['hash'], (int) $item['published_product_id'], $oldPath]);
            } else {
                $pdo->prepare('UPDATE product_images SET image_path = ? WHERE product_id = ? AND image_path = ?')
                    ->execute([$up['path'], (int) $item['published_product_id'], $oldPath]);
            }
        }
    }

    logAdminAction((int) $admin['id'], 'BULK_IMAGE_REUPLOAD', "Re-uploaded replacement image for staged item #{$itemId} in batch #{$batchId} -> {$up['path']}");
    $payload = buildBatchStatePayload($pdo, $batchId);
    $payload['recovery_summary'] = ['action' => 'reupload', 'item_id' => $itemId, 'path' => $up['path']];
    bulkJson($payload);
}

// -----------------------------------------------------------------------------
// ACTION: relink_item_image (Relinks a staged item to an existing valid file inside uploads/products/)
// -----------------------------------------------------------------------------
if ($action === 'relink_item_image' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $batchId    = (int) ($_POST['batch_id'] ?? 0);
    $itemId     = (int) ($_POST['item_id'] ?? 0);
    $targetPath = ltrim(str_replace('\\', '/', trim((string) ($_POST['target_path'] ?? ''))), '/');

    if (!str_starts_with($targetPath, 'uploads/products/') || str_contains($targetPath, '..')) {
        bulkJson(['ok' => false, 'error' => 'Relink target must be a valid image inside uploads/products/.'], 400);
    }

    $stmt = $pdo->prepare(
        "SELECT * FROM bulk_design_items
         WHERE id = ? AND batch_id = ? AND import_status != 'removed'
         LIMIT 1"
    );
    $stmt->execute([$itemId, $batchId]);
    $item = $stmt->fetch();
    if (!$item) {
        bulkJson(['ok' => false, 'error' => 'Staged item not found.'], 404);
    }

    $check = resolveStagedBulkImagePath($targetPath);
    if (!$check['exists'] || empty($check['abs_path'])) {
        bulkJson(['ok' => false, 'error' => 'Selected file is not available on disk: ' . $check['reason']], 400);
    }

    $absPath = (string) $check['abs_path'];
    $finfo   = new finfo(FILEINFO_MIME_TYPE);
    $mime    = (string) $finfo->file($absPath);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || @getimagesize($absPath) === false) {
        bulkJson(['ok' => false, 'error' => 'Selected file is not a valid JPG, PNG, or WebP image.'], 400);
    }

    $hash = (string) hash_file('sha256', $absPath);
    $size = (int) (@filesize($absPath) ?: 0);
    if ($hash === '' || $size <= 0) {
        bulkJson(['ok' => false, 'error' => 'Could not verify file hash or size for selected image.'], 400);
    }

    $dup = checkDuplicateImageHash($pdo, $hash, $batchId);
    $isPublished = in_array((string) $item['import_status'], ['published', 'draft_saved'], true);

    $pdo->prepare(
        "UPDATE bulk_design_items
         SET stored_image_path = ?, file_hash = ?, file_size = ?, is_duplicate = ?, duplicate_reason = ?,
             error_message = NULL,
             import_status = CASE WHEN import_status = 'failed' THEN 'awaiting_review' ELSE import_status END
         WHERE id = ? AND batch_id = ?"
    )->execute([
        $check['normalized_path'],
        $hash,
        $size,
        $dup['is_duplicate'] ? 1 : 0,
        $dup['reason'],
        $itemId,
        $batchId,
    ]);

    if ($isPublished && !empty($item['published_product_id']) && !empty($item['stored_image_path'])) {
        $oldPath = (string) $item['stored_image_path'];
        $oldCheck = resolveStagedBulkImagePath($oldPath);
        if (!$oldCheck['exists']) {
            if (hasProductImageHashColumn()) {
                $pdo->prepare('UPDATE product_images SET image_path = ?, file_hash = ? WHERE product_id = ? AND image_path = ?')
                    ->execute([$check['normalized_path'], $hash, (int) $item['published_product_id'], $oldPath]);
            } else {
                $pdo->prepare('UPDATE product_images SET image_path = ? WHERE product_id = ? AND image_path = ?')
                    ->execute([$check['normalized_path'], (int) $item['published_product_id'], $oldPath]);
            }
        }
    }

    logAdminAction((int) $admin['id'], 'BULK_IMAGE_RELINK', "Relinked staged item #{$itemId} in batch #{$batchId} -> {$check['normalized_path']}");
    $payload = buildBatchStatePayload($pdo, $batchId);
    $payload['recovery_summary'] = ['action' => 'relink', 'item_id' => $itemId, 'path' => $check['normalized_path']];
    bulkJson($payload);
}

// -----------------------------------------------------------------------------
// ACTION: create_suggested_category (Creates a real DB category via admin workflow)
// -----------------------------------------------------------------------------
if ($action === 'create_suggested_category' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!in_array($admin['role'], ['super_admin', 'manager'], true)) {
        bulkJson(['ok' => false, 'error' => 'Only Super Admins and Managers can create new store categories.'], 403);
    }

    $batchId = (int) ($_POST['batch_id'] ?? 0);
    $itemId  = (int) ($_POST['item_id'] ?? 0);
    $catName = mb_substr(trim((string) ($_POST['category_name'] ?? '')), 0, 100);
    $dept    = (string) ($_POST['department'] ?? 'both');
    if (!in_array($dept, ['original_gold', 'imitation_gold', 'both'], true)) {
        $dept = 'both';
    }
    if ($catName === '') {
        bulkJson(['ok' => false, 'error' => 'Category name cannot be empty.'], 400);
    }

    // Check if already exists by name or slug
    $baseSlug = slugify($catName);
    $existStmt = $pdo->prepare('SELECT id, name, department FROM categories WHERE LOWER(name) = LOWER(?) OR slug = ? LIMIT 1');
    $existStmt->execute([$catName, $baseSlug]);
    $existing = $existStmt->fetch();

    if ($existing) {
        $newCatId = (int) $existing['id'];
    } else {
        $maxOrder = (int) $pdo->query('SELECT COALESCE(MAX(display_order), 0) FROM categories')->fetchColumn();
        $ins = $pdo->prepare(
            'INSERT INTO categories (name, slug, department, description, display_order, is_visible)
             VALUES (?, ?, ?, ?, ?, 1)'
        );
        $ins->execute([
            $catName,
            $baseSlug,
            $dept,
            $catName . ' collection crafted for RATNAMAHAL.',
            $maxOrder + 1,
        ]);
        $newCatId = (int) $pdo->lastInsertId();
        logAdminAction((int) $admin['id'], 'CATEGORY_CREATE', "Created category \"{$catName}\" ({$dept}) from Bulk Design Studio");
    }

    // Assign to triggering item if compatible
    if ($itemId > 0) {
        $itStmt = $pdo->prepare('SELECT product_type FROM bulk_design_items WHERE id = ? AND batch_id = ? LIMIT 1');
        $itStmt->execute([$itemId, $batchId]);
        $itRow = $itStmt->fetch();
        if ($itRow) {
            $compat = validateCategoryProductTypeCompatibility($pdo, $newCatId, (string) $itRow['product_type']);
            if ($compat['ok']) {
                $pdo->prepare('UPDATE bulk_design_items SET category_id = ?, error_message = NULL WHERE id = ? AND batch_id = ?')
                    ->execute([$newCatId, $itemId, $batchId]);
            }
        }
    }

    $payload = buildBatchStatePayload($pdo, $batchId);
    $payload['created_category_id'] = $newCatId;
    bulkJson($payload);
}

// -----------------------------------------------------------------------------
// ACTION: import_metadata (CSV / JSON / Sequential PDF+AI Chat JSON — never auto-publishes)
// -----------------------------------------------------------------------------
if ($action === 'import_metadata' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $batchId = (int) ($_POST['batch_id'] ?? 0);
    $bCheck = $pdo->prepare('SELECT id FROM bulk_design_batches WHERE id = ? LIMIT 1');
    $bCheck->execute([$batchId]);
    if (!$bCheck->fetchColumn()) {
        bulkJson(['ok' => false, 'error' => 'Invalid batch selected.'], 400);
    }

    $matchMode = strtolower(trim((string) ($_POST['match_mode'] ?? 'auto')));
    if (!in_array($matchMode, ['auto', 'sequence', 'filename'], true)) {
        $matchMode = 'auto';
    }

    // Optional strict subset of newly uploaded item IDs (e.g., pages just extracted from a PDF)
    $targetScopeIds = [];
    $rawScope = trim((string) ($_POST['target_item_ids'] ?? ''));
    if ($rawScope !== '') {
        foreach (explode(',', $rawScope) as $part) {
            $idVal = (int) trim($part);
            if ($idVal > 0) {
                $targetScopeIds[] = $idVal;
            }
        }
        $targetScopeIds = array_values(array_unique($targetScopeIds));
    }

    $normalizeJsonEntries = static function (string $raw): array {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', trim($raw)) ?? trim($raw);
        // Strip accidental ```json ... ``` markdown code fences if pasted from an editor
        if (preg_match('/^```(?:json)?\s*([\s\S]*?)\s*```$/i', $clean, $m)) {
            $clean = trim($m[1]);
        }

        $decoded = json_decode($clean, true);
        if (!is_array($decoded)) {
            // Attempt safe cleanup for curly quotes, trailing commas, or prose around JSON
            $candidate = str_replace(["\u{201C}", "\u{201D}", "\u{201E}", "\u{201F}"], '"', $clean);
            $candidate = str_replace(["\u{2018}", "\u{2019}"], "'", $candidate);
            $candidate = preg_replace('/,\s*([}\]])/', '$1', $candidate) ?? $candidate;
            $decoded   = json_decode($candidate, true);

            if (!is_array($decoded)) {
                $firstBracket = strpos($candidate, '[');
                $lastBracket  = strrpos($candidate, ']');
                $firstBrace   = strpos($candidate, '{');
                $lastBrace    = strrpos($candidate, '}');
                if ($firstBracket !== false && $lastBracket !== false && $lastBracket > $firstBracket && ($firstBrace === false || $firstBracket < $firstBrace)) {
                    $sub = substr($candidate, $firstBracket, $lastBracket - $firstBracket + 1);
                    $decoded = json_decode($sub, true);
                } elseif ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
                    $sub = substr($candidate, $firstBrace, $lastBrace - $firstBrace + 1);
                    $decoded = json_decode($sub, true);
                }
            }
        }

        if (!is_array($decoded)) {
            return ['ok' => false, 'error' => 'Invalid JSON syntax. Paste a valid JSON array [...] or {"items": [...]} (check quotes and commas).'];
        }
        foreach (['items', 'products', 'designs', 'jewellery', 'data', 'records', 'catalog', 'catalogue', 'results'] as $wrapKey) {
            if (isset($decoded[$wrapKey]) && is_array($decoded[$wrapKey])) {
                $decoded = $decoded[$wrapKey];
                break;
            }
        }
        // Handle a single object mistakenly passed without outer [...]
        if (!empty($decoded) && !array_is_list($decoded)) {
            $decoded = [$decoded];
        }
        $out = [];
        foreach ($decoded as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $norm = [];
            foreach ($entry as $k => $v) {
                $nk = strtolower(trim(str_replace([' ', '-'], '_', (string) $k)));
                if ($nk === '') {
                    continue;
                }
                if (is_array($v)) {
                    $flat = [];
                    foreach ($v as $sub) {
                        if (is_scalar($sub) && trim((string) $sub) !== '') {
                            $flat[] = trim((string) $sub);
                        }
                    }
                    $norm[$nk] = implode(', ', $flat);
                } elseif (is_bool($v)) {
                    $norm[$nk] = $v ? '1' : '0';
                } elseif (is_scalar($v)) {
                    $norm[$nk] = trim((string) $v);
                } else {
                    $norm[$nk] = '';
                }
            }
            if (!empty($norm)) {
                $out[] = $norm;
            }
        }
        return ['ok' => true, 'rows' => $out];
    };

    $rows       = [];
    $sourceType = 'json';
    $pastedJson = trim((string) ($_POST['metadata_json'] ?? $_POST['json_payload'] ?? ''));

    $fileErr = (int) ($_FILES['metadata_file']['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($fileErr === UPLOAD_ERR_INI_SIZE || $fileErr === UPLOAD_ERR_FORM_SIZE) {
        $limits = getServerUploadLimits();
        bulkJson(['ok' => false, 'error' => 'Metadata file exceeded the PHP upload limit (' . $limits['upload_max_label'] . '). Paste the JSON text directly below instead (no file limit).'], 400);
    }

    if (!empty($_FILES['metadata_file']) && $fileErr === UPLOAD_ERR_OK) {
        $mFile = $_FILES['metadata_file'];
        $mExt  = strtolower(pathinfo((string) $mFile['name'], PATHINFO_EXTENSION));
        if ($mExt === 'csv') {
            $sourceType = 'csv';
            $fh = fopen($mFile['tmp_name'], 'rb');
            if (!$fh) {
                bulkJson(['ok' => false, 'error' => 'Could not read uploaded CSV file.'], 400);
            }
            $header = fgetcsv($fh);
            if (!is_array($header) || empty($header)) {
                fclose($fh);
                bulkJson(['ok' => false, 'error' => 'CSV file has no header row.'], 400);
            }
            $normHeaders = array_map(static function ($h) {
                $h = preg_replace('/^\xEF\xBB\xBF/', '', (string) $h);
                return strtolower(trim(str_replace([' ', '-'], '_', $h)));
            }, $header);

            while (($line = fgetcsv($fh)) !== false) {
                if (count(array_filter($line, static fn($v) => trim((string) $v) !== '')) === 0) {
                    continue;
                }
                $assoc = [];
                foreach ($normHeaders as $idx => $key) {
                    if ($key !== '') {
                        $assoc[$key] = isset($line[$idx]) ? trim((string) $line[$idx]) : '';
                    }
                }
                $rows[] = $assoc;
            }
            fclose($fh);
        } elseif ($mExt === 'json' || $mExt === 'txt') {
            $sourceType = 'json';
            $rawJson = (string) file_get_contents($mFile['tmp_name']);
            $parsed = $normalizeJsonEntries($rawJson);
            if (!$parsed['ok']) {
                bulkJson(['ok' => false, 'error' => $parsed['error']], 400);
            }
            $rows = $parsed['rows'];
        } else {
            bulkJson(['ok' => false, 'error' => 'Only .csv and .json metadata files are supported.'], 400);
        }
    } elseif ($pastedJson !== '') {
        $sourceType = 'json';
        $parsed = $normalizeJsonEntries($pastedJson);
        if (!$parsed['ok']) {
            bulkJson(['ok' => false, 'error' => $parsed['error']], 400);
        }
        $rows = $parsed['rows'];
    } else {
        bulkJson(['ok' => false, 'error' => 'Upload a CSV/JSON file or paste JSON metadata to import.'], 400);
    }

    if (empty($rows)) {
        bulkJson(['ok' => false, 'error' => 'No metadata rows were found in the uploaded/pasted data.'], 400);
    }

    $catMap = [];
    foreach ($pdo->query('SELECT id, name, slug, department FROM categories')->fetchAll() as $c) {
        $catMap[strtolower(trim($c['name']))] = $c;
        $catMap[strtolower(trim($c['slug']))] = $c;
    }

    $stagedStmt = $pdo->prepare(
        "SELECT id, original_filename, product_type
         FROM bulk_design_items
         WHERE batch_id = ? AND import_status IN ('awaiting_review','failed','skipped_duplicate')
         ORDER BY id ASC"
    );
    $stagedStmt->execute([$batchId]);
    $stagedAll = $stagedStmt->fetchAll();

    // If caller scoped to freshly extracted PDF page item IDs, preserve that exact order
    if (!empty($targetScopeIds)) {
        $byIdLookup = [];
        foreach ($stagedAll as $it) {
            $byIdLookup[(int) $it['id']] = $it;
        }
        $scoped = [];
        foreach ($targetScopeIds as $sid) {
            if (isset($byIdLookup[$sid])) {
                $scoped[] = $byIdLookup[$sid];
            }
        }
        if (!empty($scoped)) {
            $stagedAll = $scoped;
        }
    }

    $byExact         = [];
    $byStem          = [];
    $orderedItems    = [];
    $existingTypeMap = [];
    foreach ($stagedAll as $it) {
        $iid = (int) $it['id'];
        $orderedItems[] = $iid;
        $existingTypeMap[$iid] = (string) ($it['product_type'] ?? 'unassigned');
        $k = normalizeMatchKey((string) $it['original_filename']);
        $byExact[$k][] = $iid;
        $stem = strtolower(pathinfo($k, PATHINFO_FILENAME));
        $byStem[$stem][] = $iid;
    }

    if (empty($orderedItems)) {
        bulkJson(['ok' => false, 'error' => 'There are no pending/editable images in this batch to apply metadata to. Upload images, ZIP, or a PDF first.'], 400);
    }

    $hasAltText  = hasBulkItemAltTextColumn();
    $hasComplete = hasBulkItemCompleteColumns();

    if ($hasComplete) {
        $altSetClause = $hasAltText ? 'image_alt_text = COALESCE(NULLIF(?, ""), image_alt_text),' : '';
        $updSql = "UPDATE bulk_design_items
                   SET product_name = COALESCE(NULLIF(?, \"\"), product_name),
                       sku = COALESCE(NULLIF(?, \"\"), sku),
                       category_id = COALESCE(?, category_id),
                       suggested_category_name = COALESCE(NULLIF(?, \"\"), suggested_category_name),
                       product_type = ?,
                       collection_tag = COALESCE(NULLIF(?, \"\"), collection_tag),
                       design_style = COALESCE(NULLIF(?, \"\"), design_style),
                       short_description = COALESCE(NULLIF(?, \"\"), short_description),
                       full_description = COALESCE(NULLIF(?, \"\"), full_description),
                       keywords = COALESCE(NULLIF(?, \"\"), keywords),
                       {$altSetClause}
                       return_policy = COALESCE(NULLIF(?, \"\"), return_policy),
                       purity = COALESCE(?, purity),
                       weight_text = COALESCE(NULLIF(?, \"\"), weight_text),
                       gross_weight_grams = COALESCE(?, gross_weight_grams),
                       net_gold_weight_grams = COALESCE(?, net_gold_weight_grams),
                       stone_weight_grams = COALESCE(?, stone_weight_grams),
                       making_charges = COALESCE(?, making_charges),
                       hallmark_huid = COALESCE(NULLIF(?, \"\"), hallmark_huid),
                       certification_info = COALESCE(NULLIF(?, \"\"), certification_info),
                       imitation_price = COALESCE(?, imitation_price),
                       imitation_compare_price = COALESCE(?, imitation_compare_price),
                       gst_percent = COALESCE(?, gst_percent),
                       imitation_stock_qty = COALESCE(?, imitation_stock_qty),
                       imitation_material = COALESCE(NULLIF(?, \"\"), imitation_material),
                       plating_type = COALESCE(NULLIF(?, \"\"), plating_type),
                       colour = COALESCE(NULLIF(?, \"\"), colour),
                       size_info = COALESCE(NULLIF(?, \"\"), size_info),
                       stone_details = COALESCE(NULLIF(?, \"\"), stone_details),
                       metadata_source = ?,
                       import_status = CASE WHEN import_status = 'failed' THEN 'awaiting_review' ELSE import_status END,
                       error_message = ?
                   WHERE id = ? AND batch_id = ?";
    } else {
        $altSetClause = $hasAltText ? 'image_alt_text = COALESCE(NULLIF(?, ""), image_alt_text),' : '';
        $updSql = "UPDATE bulk_design_items
                   SET product_name = COALESCE(NULLIF(?, \"\"), product_name),
                       category_id = COALESCE(?, category_id),
                       suggested_category_name = COALESCE(NULLIF(?, \"\"), suggested_category_name),
                       product_type = ?,
                       design_style = COALESCE(NULLIF(?, \"\"), design_style),
                       short_description = COALESCE(NULLIF(?, \"\"), short_description),
                       full_description = COALESCE(NULLIF(?, \"\"), full_description),
                       keywords = COALESCE(NULLIF(?, \"\"), keywords),
                       {$altSetClause}
                       purity = COALESCE(?, purity),
                       weight_text = COALESCE(NULLIF(?, \"\"), weight_text),
                       imitation_price = COALESCE(?, imitation_price),
                       imitation_stock_qty = COALESCE(?, imitation_stock_qty),
                       metadata_source = ?,
                       import_status = CASE WHEN import_status = 'failed' THEN 'awaiting_review' ELSE import_status END,
                       error_message = ?
                   WHERE id = ? AND batch_id = ?";
    }
    $upd = $pdo->prepare($updSql);

    $matchedCount     = 0;
    $matchedBySeq     = 0;
    $matchedByName    = 0;
    $matchedItemIds   = [];
    $unmatchedFiles   = [];
    $compatWarnings   = [];
    $validTags        = ['none', 'bridal', 'royal', 'festive', 'daily_wear', 'limited_edition', 'party_wear'];

    foreach ($rows as $rowIdx => $row) {
        $fname = trim((string) ($row['image_filename'] ?? $row['filename'] ?? $row['file_name'] ?? $row['file'] ?? $row['image'] ?? ''));

        // Optional explicit 1-based page / sequence position
        $explicitSeq = null;
        foreach (['page', 'page_number', 'sequence', 'seq', 'item_number', 'order', 'index', 'sr_no', 'sl_no', 'no'] as $seqKey) {
            if (isset($row[$seqKey]) && $row[$seqKey] !== '' && is_numeric($row[$seqKey])) {
                $n = (int) $row[$seqKey];
                if ($n >= 1) {
                    $explicitSeq = $n;
                    break;
                }
            }
        }

        $targetIds = [];
        $usedSeq   = false;

        if ($matchMode === 'sequence') {
            $pos = $explicitSeq !== null ? ($explicitSeq - 1) : $rowIdx;
            if (isset($orderedItems[$pos])) {
                $targetIds = [$orderedItems[$pos]];
                $usedSeq = true;
            }
        } elseif ($matchMode === 'filename') {
            if ($fname !== '') {
                $normKey   = normalizeMatchKey($fname);
                $stemKey   = strtolower(pathinfo($normKey, PATHINFO_FILENAME));
                $targetIds = $byExact[$normKey] ?? ($byStem[$stemKey] ?? []);
            }
        } else {
            // 'auto': filename match first if supplied & present; otherwise sequential position
            if ($fname !== '') {
                $normKey   = normalizeMatchKey($fname);
                $stemKey   = strtolower(pathinfo($normKey, PATHINFO_FILENAME));
                $targetIds = $byExact[$normKey] ?? ($byStem[$stemKey] ?? []);
            }
            if (empty($targetIds)) {
                $pos = $explicitSeq !== null ? ($explicitSeq - 1) : $rowIdx;
                if (isset($orderedItems[$pos])) {
                    $targetIds = [$orderedItems[$pos]];
                    $usedSeq = true;
                }
            }
        }

        if (empty($targetIds)) {
            $label = $fname !== '' ? $fname : ('Row #' . ($rowIdx + 1) . ($explicitSeq !== null ? " (page {$explicitSeq})" : ''));
            $unmatchedFiles[] = $label;
            continue;
        }

        $rawType    = trim((string) ($row['product_type'] ?? $row['type'] ?? $row['department'] ?? $row['division'] ?? ''));
        $parsedType = $rawType !== '' ? parseProductTypeStrict($rawType) : 'unassigned';

        $catName    = trim((string) ($row['category'] ?? $row['category_name'] ?? $row['suggested_category'] ?? $row['jewellery_type'] ?? ''));
        $purity     = parsePurityStrict($row['purity'] ?? $row['gold_purity'] ?? '');
        $weightText = mb_substr(trim((string) ($row['weight'] ?? $row['weight_text'] ?? $row['weight_notes'] ?? '')), 0, 80);

        $rawPrice   = $row['price'] ?? $row['imitation_price'] ?? $row['selling_price'] ?? '';
        $imitPrice  = ($rawPrice !== '' && is_numeric($rawPrice) && (float) $rawPrice > 0)
            ? round((float) $rawPrice, 2)
            : null;

        $rawCmp     = $row['compare_at_price'] ?? $row['imitation_compare_price'] ?? $row['mrp'] ?? '';
        $imitCmp    = ($rawCmp !== '' && is_numeric($rawCmp) && (float) $rawCmp > 0)
            ? round((float) $rawCmp, 2)
            : null;

        $rawStock   = $row['stock_qty'] ?? $row['stock'] ?? $row['qty'] ?? $row['quantity'] ?? $row['imitation_stock_qty'] ?? '';
        $imitStock  = ($rawStock !== '' && is_numeric($rawStock)) ? max(0, (int) $rawStock) : null;

        $rawGst     = $row['gst_percent'] ?? $row['gst'] ?? '';
        $gstPct     = ($rawGst !== '' && is_numeric($rawGst)) ? max(0.0, min(28.0, round((float) $rawGst, 2))) : null;

        $pName      = mb_substr(trim((string) ($row['product_name'] ?? $row['product_title'] ?? $row['title'] ?? $row['name'] ?? '')), 0, 200);
        $style      = mb_substr(trim((string) ($row['design_style'] ?? $row['style'] ?? '')), 0, 120);
        $shortDesc  = mb_substr(trim((string) ($row['short_description'] ?? $row['short_desc'] ?? $row['summary'] ?? '')), 0, 350);
        $fullDesc   = mb_substr(trim((string) ($row['full_description'] ?? $row['description'] ?? $row['details'] ?? '')), 0, 4000);
        $keywords   = mb_substr(trim((string) ($row['keywords'] ?? $row['tags'] ?? '')), 0, 500);
        $altText    = mb_substr(trim((string) ($row['image_alt_text'] ?? $row['alt_text'] ?? $row['alt'] ?? '')), 0, 240);

        $skuRaw     = strtoupper(trim((string) ($row['sku'] ?? '')));
        $skuVal     = $skuRaw !== '' ? mb_substr(preg_replace('/[^A-Z0-9\-_]/', '', $skuRaw) ?? '', 0, 64) : '';

        $rawTag     = strtolower(trim(str_replace([' ', '-'], '_', (string) ($row['collection_tag'] ?? $row['collection'] ?? ''))));
        $colTag     = in_array($rawTag, $validTags, true) ? $rawTag : '';

        $retPolicy  = mb_substr(trim((string) ($row['return_policy'] ?? '')), 0, 1000);
        $grossWt    = parseOptionalDecimal($row['gross_weight_grams'] ?? $row['gross_weight'] ?? null, 0.001, 99999.999, 3);
        $netWt      = parseOptionalDecimal($row['net_gold_weight_grams'] ?? $row['net_weight'] ?? null, 0.001, 99999.999, 3);
        $stoneWt    = parseOptionalDecimal($row['stone_weight_grams'] ?? $row['stone_weight'] ?? null, 0.0, 99999.999, 3);
        $makingChg  = parseOptionalDecimal($row['making_charges'] ?? null, 0.0, 9999999.99, 2);
        $huid       = mb_substr(trim((string) ($row['hallmark_huid'] ?? $row['huid'] ?? '')), 0, 64);
        $certInfo   = mb_substr(trim((string) ($row['certification_info'] ?? $row['certification'] ?? '')), 0, 255);
        $imitMat    = mb_substr(trim((string) ($row['imitation_material'] ?? $row['material'] ?? '')), 0, 120);
        $plating    = mb_substr(trim((string) ($row['plating_type'] ?? $row['plating'] ?? '')), 0, 120);
        $colour     = mb_substr(trim((string) ($row['colour'] ?? $row['color'] ?? '')), 0, 80);
        $sizeInfo   = mb_substr(trim((string) ($row['size_info'] ?? $row['size'] ?? '')), 0, 80);
        $stoneDet   = mb_substr(trim((string) ($row['stone_details'] ?? $row['stones'] ?? '')), 0, 255);

        foreach ($targetIds as $tid) {
            // Preserve existing item product_type if JSON row omitted product_type
            $effectiveType = ($parsedType !== 'unassigned')
                ? $parsedType
                : ($existingTypeMap[$tid] ?? 'unassigned');

            $catId  = null;
            $rowErr = null;
            if ($catName !== '') {
                $catRow = $catMap[strtolower($catName)] ?? ($catMap[slugify($catName)] ?? null);
                if ($catRow) {
                    $compat = validateCategoryProductTypeCompatibility($pdo, (int) $catRow['id'], $effectiveType);
                    if ($compat['ok']) {
                        $catId = (int) $catRow['id'];
                    } else {
                        $rowErr = $compat['error'] ?? 'Incompatible category/product type in metadata file.';
                        $compatWarnings[] = ($fname !== '' ? $fname : ('Item #' . ($rowIdx + 1))) . ': ' . $rowErr;
                    }
                }
            }

            if ($hasComplete) {
                $params = [
                    $pName,
                    $skuVal,
                    $catId,
                    $catName !== '' ? mb_substr($catName, 0, 120) : '',
                    $effectiveType,
                    $colTag,
                    $style,
                    $shortDesc,
                    $fullDesc,
                    $keywords,
                ];
                if ($hasAltText) {
                    $params[] = $altText;
                }
                array_push(
                    $params,
                    $retPolicy,
                    $effectiveType === 'imitation_gold' ? null : $purity,
                    $weightText,
                    $effectiveType === 'imitation_gold' ? null : $grossWt,
                    $effectiveType === 'imitation_gold' ? null : $netWt,
                    $effectiveType === 'imitation_gold' ? null : $stoneWt,
                    $effectiveType === 'imitation_gold' ? null : $makingChg,
                    $effectiveType === 'imitation_gold' ? '' : $huid,
                    $effectiveType === 'imitation_gold' ? '' : $certInfo,
                    $effectiveType === 'original_gold' ? null : $imitPrice,
                    $effectiveType === 'original_gold' ? null : $imitCmp,
                    $gstPct,
                    $effectiveType === 'original_gold' ? null : $imitStock,
                    $effectiveType === 'original_gold' ? '' : $imitMat,
                    $effectiveType === 'original_gold' ? '' : $plating,
                    $effectiveType === 'original_gold' ? '' : $colour,
                    $effectiveType === 'original_gold' ? '' : $sizeInfo,
                    $effectiveType === 'original_gold' ? '' : $stoneDet,
                    $sourceType,
                    $rowErr,
                    $tid,
                    $batchId
                );
            } else {
                $params = [
                    $pName,
                    $catId,
                    $catName !== '' ? mb_substr($catName, 0, 120) : '',
                    $effectiveType,
                    $style,
                    $shortDesc,
                    $fullDesc,
                    $keywords,
                ];
                if ($hasAltText) {
                    $params[] = $altText;
                }
                array_push(
                    $params,
                    $purity,
                    $weightText,
                    $effectiveType === 'original_gold' ? null : $imitPrice,
                    $effectiveType === 'original_gold' ? null : $imitStock,
                    $sourceType,
                    $rowErr,
                    $tid,
                    $batchId
                );
            }
            $upd->execute($params);
            $matchedCount++;
            $matchedItemIds[] = $tid;
            if ($usedSeq) {
                $matchedBySeq++;
            } else {
                $matchedByName++;
            }
        }
    }

    logAdminAction((int) $admin['id'], 'BULK_METADATA_IMPORT', "Imported {$sourceType} metadata (mode: {$matchMode}) into batch #{$batchId} ({$matchedCount} matched: {$matchedBySeq} sequential, {$matchedByName} filename)");

    $payload = buildBatchStatePayload($pdo, $batchId);
    $payload['import_summary'] = [
        'total_rows'       => count($rows),
        'matched_count'    => $matchedCount,
        'matched_by_seq'   => $matchedBySeq,
        'matched_by_name'  => $matchedByName,
        'matched_item_ids' => array_values(array_unique($matchedItemIds)),
        'match_mode'       => $matchMode,
        'unmatched_files'  => array_slice($unmatchedFiles, 0, 20),
        'compat_warnings'  => array_slice($compatWarnings, 0, 10),
    ];
    bulkJson($payload);
}

// -----------------------------------------------------------------------------
// ACTION: update_item (inline edit of one staged image; preserves cross-division
// staging values when switching product_type and enforces Fix 3 compatibility)
// -----------------------------------------------------------------------------
if ($action === 'update_item' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $batchId = (int) ($_POST['batch_id'] ?? 0);
    $itemId  = (int) ($_POST['item_id'] ?? 0);

    $pName = mb_substr(trim((string) ($_POST['product_name'] ?? '')), 0, 200);
    if ($pName === '') {
        bulkJson(['ok' => false, 'error' => 'Product name cannot be empty.'], 400);
    }

    $catId  = (int) ($_POST['category_id'] ?? 0);
    $catVal = $catId > 0 ? $catId : null;
    $pType  = in_array($_POST['product_type'] ?? '', ['unassigned', 'original_gold', 'imitation_gold'], true)
        ? (string) $_POST['product_type']
        : 'unassigned';

    // Fix 3: Enforce category & product_type department compatibility server-side
    $compat = validateCategoryProductTypeCompatibility($pdo, $catVal, $pType);
    if (!$compat['ok']) {
        bulkJson(['ok' => false, 'error' => $compat['error'] ?? 'Category and product type are incompatible.'], 400);
    }

    // Load existing row so switching product_type preserves previously saved fields for the other division
    $curStmt = $pdo->prepare('SELECT * FROM bulk_design_items WHERE id = ? AND batch_id = ? LIMIT 1');
    $curStmt->execute([$itemId, $batchId]);
    $existingRow = $curStmt->fetch();
    if (!$existingRow) {
        bulkJson(['ok' => false, 'error' => 'Staged design not found.'], 404);
    }

    $style     = mb_substr(trim((string) ($_POST['design_style'] ?? '')), 0, 120);
    $shortDesc = mb_substr(trim((string) ($_POST['short_description'] ?? '')), 0, 350);
    $fullDesc  = mb_substr(trim((string) ($_POST['full_description'] ?? '')), 0, 4000);
    $keywords  = mb_substr(trim((string) ($_POST['keywords'] ?? '')), 0, 500);
    $altText   = mb_substr(trim((string) ($_POST['image_alt_text'] ?? '')), 0, 240);

    // Real Gold staging specs (preserved even when temporarily switching to Imitation)
    $purity    = array_key_exists('purity', $_POST) ? parsePurityStrict($_POST['purity']) : ($existingRow['purity'] ?? null);
    $weightTxt = array_key_exists('weight_text', $_POST)
        ? mb_substr(trim((string) $_POST['weight_text']), 0, 80)
        : (string) ($existingRow['weight_text'] ?? '');

    // Imitation staging pricing/inventory (preserved even when temporarily switching to Real Gold;
    // strict zeroing happens ONLY on Real Gold publish into products table)
    $imitPrice = $existingRow['imitation_price'] !== null ? (float) $existingRow['imitation_price'] : null;
    if (array_key_exists('imitation_price', $_POST)) {
        $rawPrice  = trim((string) $_POST['imitation_price']);
        $imitPrice = ($rawPrice !== '' && is_numeric($rawPrice) && (float) $rawPrice > 0)
            ? round((float) $rawPrice, 2)
            : null;
    }

    $imitStock = isset($existingRow['imitation_stock_qty']) ? max(0, (int) $existingRow['imitation_stock_qty']) : 5;
    if (array_key_exists('imitation_stock_qty', $_POST)) {
        $rawStock  = trim((string) $_POST['imitation_stock_qty']);
        $imitStock = ($rawStock !== '' && is_numeric($rawStock)) ? max(0, (int) $rawStock) : $imitStock;
    }

    $hasAltText  = hasBulkItemAltTextColumn();
    $hasComplete = hasBulkItemCompleteColumns();

    if ($hasComplete) {
        $validTags = ['none', 'bridal', 'royal', 'festive', 'daily_wear', 'limited_edition', 'party_wear'];
        $colTag    = (string) ($_POST['collection_tag'] ?? ($existingRow['collection_tag'] ?? 'none'));
        if (!in_array($colTag, $validTags, true)) {
            $colTag = 'none';
        }

        $skuRaw = array_key_exists('sku', $_POST) ? strtoupper(trim((string) $_POST['sku'])) : (string) ($existingRow['sku'] ?? '');
        $skuVal = $skuRaw !== '' ? mb_substr(preg_replace('/[^A-Z0-9\-_]/', '', $skuRaw) ?? '', 0, 64) : null;
        if ($skuVal === '') {
            $skuVal = null;
        }

        $returnPolicy = array_key_exists('return_policy', $_POST)
            ? mb_substr(trim((string) $_POST['return_policy']), 0, 1000)
            : (string) ($existingRow['return_policy'] ?? '');

        $grossWt  = array_key_exists('gross_weight_grams', $_POST)
            ? parseOptionalDecimal($_POST['gross_weight_grams'], 0.001, 99999.999, 3)
            : ($existingRow['gross_weight_grams'] !== null ? (float) $existingRow['gross_weight_grams'] : null);
        $netWt    = array_key_exists('net_gold_weight_grams', $_POST)
            ? parseOptionalDecimal($_POST['net_gold_weight_grams'], 0.001, 99999.999, 3)
            : ($existingRow['net_gold_weight_grams'] !== null ? (float) $existingRow['net_gold_weight_grams'] : null);
        $stoneWt  = array_key_exists('stone_weight_grams', $_POST)
            ? parseOptionalDecimal($_POST['stone_weight_grams'], 0.0, 99999.999, 3)
            : ($existingRow['stone_weight_grams'] !== null ? (float) $existingRow['stone_weight_grams'] : null);
        $makingChg = array_key_exists('making_charges', $_POST)
            ? parseOptionalDecimal($_POST['making_charges'], 0.0, 9999999.99, 2)
            : ($existingRow['making_charges'] !== null ? (float) $existingRow['making_charges'] : null);
        $huid     = array_key_exists('hallmark_huid', $_POST)
            ? mb_substr(trim((string) $_POST['hallmark_huid']), 0, 64)
            : (string) ($existingRow['hallmark_huid'] ?? '');
        $certInfo = array_key_exists('certification_info', $_POST)
            ? mb_substr(trim((string) $_POST['certification_info']), 0, 255)
            : (string) ($existingRow['certification_info'] ?? '');

        $imitCompare = $existingRow['imitation_compare_price'] !== null ? (float) $existingRow['imitation_compare_price'] : null;
        if (array_key_exists('imitation_compare_price', $_POST)) {
            $rawCmp      = trim((string) $_POST['imitation_compare_price']);
            $imitCompare = ($rawCmp !== '' && is_numeric($rawCmp) && (float) $rawCmp > 0)
                ? round((float) $rawCmp, 2)
                : null;
        }
        if ($pType === 'imitation_gold' && $imitPrice !== null && $imitCompare !== null && $imitCompare < $imitPrice) {
            bulkJson(['ok' => false, 'error' => 'Compare-at price (₹) must be greater than or equal to the selling price.'], 400);
        }

        $gstPct = isset($existingRow['gst_percent']) ? (float) $existingRow['gst_percent'] : 3.00;
        if (array_key_exists('gst_percent', $_POST)) {
            $parsedGst = parseOptionalDecimal($_POST['gst_percent'], 0.0, 28.0, 2);
            if ($parsedGst !== null) {
                $gstPct = $parsedGst;
            }
        }

        $imitAvail = (string) ($_POST['imitation_availability'] ?? ($existingRow['imitation_availability'] ?? 'in_stock'));
        if (!in_array($imitAvail, ['in_stock', 'out_of_stock', 'made_to_order'], true)) {
            $imitAvail = 'in_stock';
        }

        $imitMaterial = array_key_exists('imitation_material', $_POST)
            ? mb_substr(trim((string) $_POST['imitation_material']), 0, 120)
            : (string) ($existingRow['imitation_material'] ?? '');
        $platingType  = array_key_exists('plating_type', $_POST)
            ? mb_substr(trim((string) $_POST['plating_type']), 0, 120)
            : (string) ($existingRow['plating_type'] ?? '');
        $colourVal    = array_key_exists('colour', $_POST)
            ? mb_substr(trim((string) $_POST['colour']), 0, 80)
            : (string) ($existingRow['colour'] ?? '');
        $sizeInfo     = array_key_exists('size_info', $_POST)
            ? mb_substr(trim((string) $_POST['size_info']), 0, 80)
            : (string) ($existingRow['size_info'] ?? '');
        $imitWtGrams  = array_key_exists('imitation_weight_grams', $_POST)
            ? parseOptionalDecimal($_POST['imitation_weight_grams'], 0.01, 99999.99, 2)
            : ($existingRow['imitation_weight_grams'] !== null ? (float) $existingRow['imitation_weight_grams'] : null);
        $stoneDetails = array_key_exists('stone_details', $_POST)
            ? mb_substr(trim((string) $_POST['stone_details']), 0, 255)
            : (string) ($existingRow['stone_details'] ?? '');
        $careInstr    = array_key_exists('care_instructions', $_POST)
            ? mb_substr(trim((string) $_POST['care_instructions']), 0, 1500)
            : (string) ($existingRow['care_instructions'] ?? '');

        $altSetClause = $hasAltText ? 'image_alt_text = ?,' : '';

        $sql = "UPDATE bulk_design_items
                SET product_name = ?, sku = ?, category_id = ?, product_type = ?, collection_tag = ?,
                    design_style = ?, short_description = ?, full_description = ?, keywords = ?,
                    return_policy = ?, purity = ?, weight_text = ?,
                    gross_weight_grams = ?, net_gold_weight_grams = ?, stone_weight_grams = ?, making_charges = ?,
                    hallmark_huid = ?, certification_info = ?,
                    imitation_price = ?, imitation_compare_price = ?, gst_percent = ?,
                    imitation_stock_qty = ?, imitation_availability = ?,
                    imitation_material = ?, plating_type = ?, colour = ?, size_info = ?,
                    imitation_weight_grams = ?, stone_details = ?, care_instructions = ?,
                    {$altSetClause}
                    import_status = CASE WHEN import_status = 'failed' THEN 'awaiting_review' ELSE import_status END,
                    error_message = NULL
                WHERE id = ? AND batch_id = ? AND import_status NOT IN ('published','draft_saved','removed')";

        $params = [
            $pName,
            $skuVal,
            $catVal,
            $pType,
            $colTag,
            $style !== '' ? $style : null,
            $shortDesc !== '' ? $shortDesc : null,
            $fullDesc !== '' ? $fullDesc : null,
            $keywords !== '' ? $keywords : null,
            $returnPolicy !== '' ? $returnPolicy : null,
            $purity,
            $weightTxt !== '' ? $weightTxt : null,
            $grossWt,
            $netWt,
            $stoneWt,
            $makingChg,
            $huid !== '' ? $huid : null,
            $certInfo !== '' ? $certInfo : null,
            $imitPrice,
            $imitCompare,
            $gstPct,
            $imitStock,
            $imitAvail,
            $imitMaterial !== '' ? $imitMaterial : null,
            $platingType !== '' ? $platingType : null,
            $colourVal !== '' ? $colourVal : null,
            $sizeInfo !== '' ? $sizeInfo : null,
            $imitWtGrams,
            $stoneDetails !== '' ? $stoneDetails : null,
            $careInstr !== '' ? $careInstr : null,
        ];
        if ($hasAltText) {
            $params[] = $altText !== '' ? $altText : null;
        }
        $params[] = $itemId;
        $params[] = $batchId;
        $pdo->prepare($sql)->execute($params);
    } elseif ($hasAltText) {
        $upd = $pdo->prepare(
            "UPDATE bulk_design_items
             SET product_name = ?, category_id = ?, product_type = ?, design_style = ?,
                 short_description = ?, full_description = ?, keywords = ?, image_alt_text = ?,
                 purity = ?, weight_text = ?, imitation_price = ?, imitation_stock_qty = ?,
                 import_status = CASE WHEN import_status = 'failed' THEN 'awaiting_review' ELSE import_status END,
                 error_message = NULL
             WHERE id = ? AND batch_id = ? AND import_status NOT IN ('published','draft_saved','removed')"
        );
        $upd->execute([
            $pName,
            $catVal,
            $pType,
            $style !== '' ? $style : null,
            $shortDesc !== '' ? $shortDesc : null,
            $fullDesc !== '' ? $fullDesc : null,
            $keywords !== '' ? $keywords : null,
            $altText !== '' ? $altText : null,
            $purity,
            $weightTxt !== '' ? $weightTxt : null,
            $imitPrice,
            $imitStock,
            $itemId,
            $batchId,
        ]);
    } else {
        $upd = $pdo->prepare(
            "UPDATE bulk_design_items
             SET product_name = ?, category_id = ?, product_type = ?, design_style = ?,
                 short_description = ?, full_description = ?, keywords = ?,
                 purity = ?, weight_text = ?, imitation_price = ?, imitation_stock_qty = ?,
                 import_status = CASE WHEN import_status = 'failed' THEN 'awaiting_review' ELSE import_status END,
                 error_message = NULL
             WHERE id = ? AND batch_id = ? AND import_status NOT IN ('published','draft_saved','removed')"
        );
        $upd->execute([
            $pName,
            $catVal,
            $pType,
            $style !== '' ? $style : null,
            $shortDesc !== '' ? $shortDesc : null,
            $fullDesc !== '' ? $fullDesc : null,
            $keywords !== '' ? $keywords : null,
            $purity,
            $weightTxt !== '' ? $weightTxt : null,
            $imitPrice,
            $imitStock,
            $itemId,
            $batchId,
        ]);
    }

    bulkJson(buildBatchStatePayload($pdo, $batchId));
}

// -----------------------------------------------------------------------------
// ACTION: bulk_update (enforces Fix 3 on set_category and set_product_type)
// -----------------------------------------------------------------------------
if ($action === 'bulk_update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $batchId = (int) ($_POST['batch_id'] ?? 0);
    $op      = (string) ($_POST['operation'] ?? '');
    $rawIds  = $_POST['item_ids'] ?? [];
    if (is_string($rawIds)) {
        $rawIds = array_filter(explode(',', $rawIds), 'strlen');
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $rawIds), static fn($v) => $v > 0)));

    if ($op === 'skip_all_duplicates') {
        $pdo->prepare(
            "UPDATE bulk_design_items
             SET import_status = 'skipped_duplicate'
             WHERE batch_id = ? AND is_duplicate = 1 AND import_status = 'awaiting_review'"
        )->execute([$batchId]);
        bulkJson(buildBatchStatePayload($pdo, $batchId));
    }

    if (empty($ids)) {
        bulkJson(['ok' => false, 'error' => 'Please select at least one design first.'], 400);
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    if ($op === 'set_category') {
        $catId = (int) ($_POST['category_id'] ?? 0);
        if ($catId <= 0) {
            bulkJson(['ok' => false, 'error' => 'Please choose a valid category.'], 400);
        }

        // Fix 3: Verify chosen category is compatible with all selected items' product_type
        $catStmt = $pdo->prepare('SELECT id, name, department FROM categories WHERE id = ? LIMIT 1');
        $catStmt->execute([$catId]);
        $catRow = $catStmt->fetch();
        if (!$catRow) {
            bulkJson(['ok' => false, 'error' => 'Selected category does not exist.'], 400);
        }

        $selStmt = $pdo->prepare(
            "SELECT id, product_name, product_type FROM bulk_design_items
             WHERE batch_id = ? AND id IN ($placeholders) AND import_status NOT IN ('published','draft_saved','removed')"
        );
        $selStmt->execute(array_merge([$batchId], $ids));
        $selectedRows = $selStmt->fetchAll();

        $conflicts = [];
        foreach ($selectedRows as $sr) {
            $compat = validateCategoryProductTypeCompatibility($pdo, $catId, (string) $sr['product_type']);
            if (!$compat['ok']) {
                $conflicts[] = $sr['product_name'];
            }
        }
        if (!empty($conflicts)) {
            $catDeptLabel = $catRow['department'] === 'original_gold' ? 'Real Gold' : 'Imitation Jewellery';
            bulkJson([
                'ok'    => false,
                'error' => 'Cannot assign category "' . $catRow['name'] . '" (' . $catDeptLabel . '-only): ' . count($conflicts) . ' selected item(s) belong to the opposite jewellery division.',
            ], 400);
        }

        $params = array_merge([$catId, $batchId], $ids);
        $pdo->prepare(
            "UPDATE bulk_design_items SET category_id = ?, error_message = NULL
             WHERE batch_id = ? AND id IN ($placeholders) AND import_status NOT IN ('published','draft_saved','removed')"
        )->execute($params);
    } elseif ($op === 'set_product_type') {
        $pType = (string) ($_POST['product_type'] ?? '');
        if (!in_array($pType, ['original_gold', 'imitation_gold'], true)) {
            bulkJson(['ok' => false, 'error' => 'Please choose Real Gold or Imitation Jewellery.'], 400);
        }

        // Fix 3: Check selected items for incompatible categories before applying product_type
        $selStmt = $pdo->prepare(
            "SELECT i.id, i.product_name, i.category_id, c.name AS category_name, c.department AS category_department
             FROM bulk_design_items i
             LEFT JOIN categories c ON c.id = i.category_id
             WHERE i.batch_id = ? AND i.id IN ($placeholders) AND i.import_status NOT IN ('published','draft_saved','removed')"
        );
        $selStmt->execute(array_merge([$batchId], $ids));
        $selectedRows = $selStmt->fetchAll();

        $incompatibleIds = [];
        foreach ($selectedRows as $sr) {
            if (!empty($sr['category_id'])) {
                $compat = validateCategoryProductTypeCompatibility($pdo, (int) $sr['category_id'], $pType);
                if (!$compat['ok']) {
                    $incompatibleIds[] = (int) $sr['id'];
                }
            }
        }

        $clearIncompat = ($_POST['clear_incompatible_category'] ?? '0') === '1';

        if (!empty($incompatibleIds) && !$clearIncompat) {
            $typeLabel = $pType === 'original_gold' ? 'Real Gold' : 'Imitation Jewellery';
            bulkJson([
                'ok'    => false,
                'error' => count($incompatibleIds) . ' selected item(s) currently have a category restricted to the other jewellery division. Confirm clearing their incompatible category or update them before switching to ' . $typeLabel . '.',
            ], 400);
        }

        if (!empty($incompatibleIds) && $clearIncompat) {
            $incompatPlaceholders = implode(',', array_fill(0, count($incompatibleIds), '?'));
            $clearParams = array_merge([$batchId], $incompatibleIds);
            $pdo->prepare(
                "UPDATE bulk_design_items SET category_id = NULL
                 WHERE batch_id = ? AND id IN ($incompatPlaceholders) AND import_status NOT IN ('published','draft_saved','removed')"
            )->execute($clearParams);
        }

        // Note: Hidden opposite-division staging fields are intentionally preserved here and never silently deleted.
        $params = array_merge([$pType, $batchId], $ids);
        $pdo->prepare(
            "UPDATE bulk_design_items SET product_type = ?, error_message = NULL
             WHERE batch_id = ? AND id IN ($placeholders) AND import_status NOT IN ('published','draft_saved','removed')"
        )->execute($params);
    } elseif ($op === 'skip_duplicates') {
        $params = array_merge([$batchId], $ids);
        $pdo->prepare(
            "UPDATE bulk_design_items SET import_status = 'skipped_duplicate'
             WHERE batch_id = ? AND id IN ($placeholders) AND import_status IN ('awaiting_review','failed')"
        )->execute($params);
    } elseif ($op === 'restore_review') {
        $params = array_merge([$batchId], $ids);
        $pdo->prepare(
            "UPDATE bulk_design_items SET import_status = 'awaiting_review', error_message = NULL
             WHERE batch_id = ? AND id IN ($placeholders) AND import_status IN ('skipped_duplicate','failed')"
        )->execute($params);
    } elseif ($op === 'remove') {
        $params = array_merge([$batchId], $ids);
        $sel = $pdo->prepare("SELECT id, stored_image_path FROM bulk_design_items WHERE batch_id = ? AND id IN ($placeholders) AND import_status NOT IN ('published','draft_saved')");
        $sel->execute($params);
        $toRemove = $sel->fetchAll();

        $pdo->prepare("UPDATE bulk_design_items SET import_status = 'removed' WHERE batch_id = ? AND id IN ($placeholders) AND import_status NOT IN ('published','draft_saved')")->execute($params);
        foreach ($toRemove as $rem) {
            if (!empty($rem['stored_image_path'])) {
                deleteUnusedUploadedMediaFile((string) $rem['stored_image_path']);
            }
        }
    } else {
        bulkJson(['ok' => false, 'error' => 'Unknown bulk operation.'], 400);
    }

    bulkJson(buildBatchStatePayload($pdo, $batchId));
}

// -----------------------------------------------------------------------------
// ACTION: publish_items (Save as Draft [is_active=0] OR Publish Together [is_active=1])
// Enforces Fix 3 strictly for BOTH draft and live publish! Never auto-publishes.
// -----------------------------------------------------------------------------
if ($action === 'publish_items' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $batchId = (int) ($_POST['batch_id'] ?? 0);
    $mode    = ($_POST['mode'] ?? 'draft') === 'publish' ? 'publish' : 'draft';
    $skipDup = ($_POST['skip_duplicates'] ?? '1') === '1';

    $rawIds  = $_POST['item_ids'] ?? [];
    if (is_string($rawIds)) {
        $rawIds = array_filter(explode(',', $rawIds), 'strlen');
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $rawIds), static fn($v) => $v > 0)));
    if (empty($ids)) {
        bulkJson(['ok' => false, 'error' => 'Select at least one design to ' . ($mode === 'publish' ? 'publish' : 'save as draft') . '.'], 400);
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT * FROM bulk_design_items
         WHERE batch_id = ? AND id IN ($placeholders) AND import_status IN ('awaiting_review','failed')"
    );
    $stmt->execute(array_merge([$batchId], $ids));
    $items = $stmt->fetchAll();

    $hasExtended = hasProductExtendedColumns();
    $hasHashCol  = hasProductImageHashColumn();

    // Pre-flight InnoDB verification BEFORE any INSERT or UPDATE so partial writes cannot occur
    $bulkEngineCheck = checkTablesInnoDBReadiness($pdo, [
        'products',
        'product_images',
        'bulk_design_items',
        'bulk_design_batches',
    ]);
    if (!$bulkEngineCheck['ready']) {
        $engineErr = formatTableEngineReadinessError($bulkEngineCheck, 'Bulk Design Studio publishing');
        error_log('Bulk Design Studio publish blocked — non-InnoDB/missing tables: ' . implode('; ', $bulkEngineCheck['issues']));
        bulkJson([
            'ok'            => false,
            'error'         => $engineErr,
            'table_engines' => $bulkEngineCheck['table_engines'],
        ], 503);
    }

    // If any selected item is an Imitation product with positive stock, verify full inventory ledger & InnoDB readiness BEFORE any write
    $batchHasStockedImitation = false;
    foreach ($items as $chkItem) {
        if ($skipDup && (int) ($chkItem['is_duplicate'] ?? 0) === 1) {
            continue;
        }
        if ((string) ($chkItem['product_type'] ?? '') === 'imitation_gold' && max(0, (int) ($chkItem['imitation_stock_qty'] ?? 5)) > 0) {
            $batchHasStockedImitation = true;
            break;
        }
    }
    if ($batchHasStockedImitation) {
        $invReadiness = getInventorySchemaReadiness(true);
        if (!$invReadiness['ledger_ready'] || !$invReadiness['engines_ready']) {
            $invErr = getInventoryReadinessWarningMessage();
            error_log('Bulk Design Studio publish blocked — incomplete inventory/engine readiness: ' . implode('; ', $invReadiness['missing']));
            bulkJson([
                'ok'            => false,
                'error'         => $invErr,
                'table_engines' => $invReadiness['table_engines'],
            ], 503);
        }
    }

    $publishedCount = 0;
    $draftCount     = 0;
    $skippedCount   = 0;
    $failedList     = [];

    foreach ($items as $item) {
        $itemId = (int) $item['id'];

        if ($skipDup && (int) $item['is_duplicate'] === 1) {
            $pdo->prepare("UPDATE bulk_design_items SET import_status = 'skipped_duplicate', error_message = NULL WHERE id = ?")->execute([$itemId]);
            $skippedCount++;
            continue;
        }

        // Strict independent pre-publish validation collecting ALL missing/invalid fields
        $missingFields = [];
        $pName         = trim((string) ($item['product_name'] ?? ''));
        $pType         = (string) ($item['product_type'] ?? 'unassigned');
        $catId         = (int) ($item['category_id'] ?? 0);
        $isOrig        = ($pType === 'original_gold');
        $isImit        = ($pType === 'imitation_gold');

        $imgDiskCheck = resolveStagedBulkImagePath((string) ($item['stored_image_path'] ?? ''));
        if (!$imgDiskCheck['exists']) {
            $missingFields[] = 'Image file missing on server disk (use Re-Upload or Relink)';
        }

        if ($pName === '' || ($mode === 'publish' && isPlaceholderProductName($pName))) {
            $missingFields[] = 'Product Name (enter a real jewellery name, not a placeholder or raw filename)';
        }

        if (!$isOrig && !$isImit) {
            $missingFields[] = 'Product Type (select Real Gold or Imitation Jewellery)';
        }

        if ($catId <= 0) {
            if ($mode === 'publish') {
                $missingFields[] = 'Category';
            } elseif ($isOrig || $isImit) {
                $fbStmt = $pdo->prepare('SELECT id FROM categories WHERE department IN (?, "both") ORDER BY display_order ASC, id ASC LIMIT 1');
                $fbStmt->execute([$pType]);
                $catId = (int) $fbStmt->fetchColumn();
                if ($catId <= 0) {
                    $missingFields[] = 'Compatible Category';
                }
            }
        } elseif ($isOrig || $isImit) {
            $compat = validateCategoryProductTypeCompatibility($pdo, $catId, $pType);
            if (!$compat['ok']) {
                $missingFields[] = $compat['error'] ?? 'Category compatible with Product Type';
            }
        }

        $price        = $isOrig ? 0.00 : (float) ($item['imitation_price'] ?? 0);
        $comparePrice = null;
        if ($isImit) {
            if ($mode === 'publish' && $price <= 0) {
                $missingFields[] = 'Selling Price (₹ > 0)';
            }
            if (isset($item['imitation_stock_qty']) && (int) $item['imitation_stock_qty'] < 0) {
                $missingFields[] = 'Valid Stock Quantity (0 or higher)';
            }
            if (isset($item['imitation_compare_price']) && $item['imitation_compare_price'] !== null && (float) $item['imitation_compare_price'] > 0) {
                $cmpVal = round((float) $item['imitation_compare_price'], 2);
                if ($price > 0 && $cmpVal < $price) {
                    $missingFields[] = 'Compare-at Price (must be ≥ Selling Price)';
                } else {
                    $comparePrice = $cmpVal;
                }
            }
        }

        $customSku = strtoupper(trim((string) ($item['sku'] ?? '')));
        if ($customSku !== '') {
            $skuChk = $pdo->prepare('SELECT id FROM products WHERE sku = ? LIMIT 1');
            $skuChk->execute([$customSku]);
            if ($skuChk->fetchColumn()) {
                $missingFields[] = 'Unique SKU ("' . $customSku . '" already exists)';
            }
        }

        if (!empty($missingFields)) {
            $err = 'Incomplete: ' . implode('; ', $missingFields) . '.';
            // Leave incomplete card untouched & editable in awaiting_review with clear validation feedback
            $pdo->prepare("UPDATE bulk_design_items SET import_status = 'awaiting_review', error_message = ? WHERE id = ?")->execute([mb_substr($err, 0, 500), $itemId]);
            $failedList[] = [
                'id'             => $itemId,
                'name'           => $pName !== '' ? $pName : (string) $item['original_filename'],
                'missing_fields' => $missingFields,
                'error'          => $err,
            ];
            continue;
        }

        if ($isOrig) {
            // Strict Made-to-Order Real Gold rules — zero public price, zero stock tracking
            $pricingMode  = 'price_on_request';
            $availStatus  = 'made_to_order';
            $trackStock   = 0;
            $stockQty     = 0;
            $price        = 0.00;
            $comparePrice = null;
            $gstPct       = 3.00;
        } else {
            $pricingMode  = 'fixed';
            $trackStock   = 1;
            $stockQty     = max(0, (int) ($item['imitation_stock_qty'] ?? 5));
            $reqAvail     = (string) ($item['imitation_availability'] ?? 'in_stock');
            if (!in_array($reqAvail, ['in_stock', 'out_of_stock', 'made_to_order'], true)) {
                $reqAvail = 'in_stock';
            }
            $availStatus  = ($reqAvail === 'in_stock' && $stockQty <= 0) ? 'out_of_stock' : $reqAvail;
            $gstPct       = isset($item['gst_percent']) && is_numeric($item['gst_percent'])
                ? max(0.0, min(28.0, round((float) $item['gst_percent'], 2)))
                : 3.00;
        }

        $isActive  = ($mode === 'publish') ? 1 : 0;
        $skuPrefix = $isOrig ? 'RM-OG-' : 'RM-IM-';
        $sku       = $customSku !== '' ? $customSku : ($skuPrefix . strtoupper(bin2hex(random_bytes(3))));

        $validTags = ['none', 'bridal', 'royal', 'festive', 'daily_wear', 'limited_edition', 'party_wear'];
        $colTag    = (string) ($item['collection_tag'] ?? 'none');
        if (!in_array($colTag, $validTags, true)) {
            $colTag = 'none';
        }

        $slug      = slugify($pName) . '-' . strtolower(bin2hex(random_bytes(3)));
        $shortDesc = trim((string) ($item['short_description'] ?? ''));
        $fullDesc  = trim((string) ($item['full_description'] ?? ''));
        $imgAlt    = trim((string) ($item['image_alt_text'] ?? '')) ?: $pName;

        if ($fullDesc === '') {
            $fullDesc = $shortDesc !== ''
                ? $shortDesc
                : ($isOrig
                    ? 'Genuine gold jewellery design available on a made-to-order basis. Contact RATNAMAHAL – REAL GOLD JEWELLERY for customization and a personalized quotation.'
                    : 'Curated imitation jewellery design available through the RATNAMAHAL online store.');
        }

        $weightTxt     = trim((string) ($item['weight_text'] ?? ''));
        $netWeightNum  = ($isOrig && isset($item['net_gold_weight_grams']) && $item['net_gold_weight_grams'] !== null)
            ? (float) $item['net_gold_weight_grams']
            : null;
        $grossWeightNum = ($isOrig && isset($item['gross_weight_grams']) && $item['gross_weight_grams'] !== null)
            ? (float) $item['gross_weight_grams']
            : null;
        $stoneWeightNum = ($isOrig && isset($item['stone_weight_grams']) && $item['stone_weight_grams'] !== null)
            ? (float) $item['stone_weight_grams']
            : null;
        $makingChgNum   = ($isOrig && isset($item['making_charges']) && $item['making_charges'] !== null)
            ? (float) $item['making_charges']
            : null;
        $imitWeightNum  = (!$isOrig && isset($item['imitation_weight_grams']) && $item['imitation_weight_grams'] !== null)
            ? (float) $item['imitation_weight_grams']
            : null;

        if ($weightTxt !== '' && preg_match('/^([0-9]+(?:\.[0-9]{1,3})?)\s*g(?:rams?)?$/i', $weightTxt, $wm)) {
            if ($isOrig && $netWeightNum === null) {
                $netWeightNum = (float) $wm[1];
            } elseif (!$isOrig && $imitWeightNum === null) {
                $imitWeightNum = (float) $wm[1];
            }
        }

        $returnPolicy = trim((string) ($item['return_policy'] ?? ''));
        if ($returnPolicy === '') {
            $returnPolicy = $isOrig
                ? 'Made to order — contact RATNAMAHAL – REAL GOLD JEWELLERY for customization and quotation.'
                : 'Available through our online store — contact RATNAMAHAL – IMITATION JEWELLERY for assistance.';
        }

        // Guard BEFORE beginTransaction() and BEFORE INSERT INTO products — never rely on recordInventoryMovement() post-insert
        if (!$isOrig && $stockQty > 0 && (!isInventoryLedgerReady() || !areTransactionalTablesInnoDB())) {
            $err = getInventoryReadinessWarningMessage();
            $pdo->prepare("UPDATE bulk_design_items SET import_status = 'failed', error_message = ? WHERE id = ?")->execute([$err, $itemId]);
            $failedList[] = ['id' => $itemId, 'name' => $pName, 'error' => $err];
            continue;
        }

        try {
            $pdo->beginTransaction();

            // Row-level lock prevents duplicate product insertion on concurrent clicks or retries
            $lockStmt = $pdo->prepare('SELECT id, import_status, published_product_id, file_hash FROM bulk_design_items WHERE id = ? AND batch_id = ? FOR UPDATE');
            $lockStmt->execute([$itemId, $batchId]);
            $lockedItem = $lockStmt->fetch();
            if (!$lockedItem || in_array((string) $lockedItem['import_status'], ['published', 'draft_saved', 'removed'], true) || !empty($lockedItem['published_product_id'])) {
                $pdo->rollBack();
                $skippedCount++;
                continue;
            }

            // Re-check product_images hash inside transaction when skip_duplicates is enabled
            if ($skipDup && $hasHashCol && !empty($lockedItem['file_hash'])) {
                $dupInTx = $pdo->prepare('SELECT product_id FROM product_images WHERE file_hash = ? LIMIT 1');
                $dupInTx->execute([(string) $lockedItem['file_hash']]);
                if ($dupInTx->fetchColumn()) {
                    $pdo->prepare("UPDATE bulk_design_items SET is_duplicate = 1, import_status = 'skipped_duplicate', error_message = NULL WHERE id = ?")->execute([$itemId]);
                    $pdo->commit();
                    $skippedCount++;
                    continue;
                }
            }

            if ($hasExtended) {
                $insProd = $pdo->prepare(
                    'INSERT INTO products (
                        category_id, department, pricing_mode, name, slug, sku,
                        short_description, description, collection_tag, design_style, keywords,
                        price, compare_at_price, stock_qty, track_stock, availability_status,
                        is_featured, is_bestseller, is_new_arrival, is_active,
                        gold_purity, gross_weight_grams, net_gold_weight_grams, stone_weight_grams,
                        making_charges, weight_notes, gst_percent, hallmark_huid, certification_info,
                        imitation_material, plating_type, colour, size_info,
                        imitation_weight_grams, stone_details, care_instructions, return_policy
                     ) VALUES (
                        ?, ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        0, 0, 1, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?
                     )'
                );
                $insProd->execute([
                    $catId,
                    $pType,
                    $pricingMode,
                    $pName,
                    $slug,
                    $sku,
                    $shortDesc !== '' ? $shortDesc : null,
                    $fullDesc,
                    $colTag,
                    $item['design_style'] ?: null,
                    $item['keywords'] ?: null,
                    $price,
                    $comparePrice,
                    $stockQty,
                    $trackStock,
                    $availStatus,
                    $isActive,
                    // Real Gold only columns (strictly NULL for Imitation)
                    $isOrig ? ($item['purity'] ?: null) : null,
                    $isOrig ? $grossWeightNum : null,
                    $isOrig ? $netWeightNum : null,
                    $isOrig ? $stoneWeightNum : null,
                    $isOrig ? $makingChgNum : null,
                    $isOrig && $weightTxt !== '' ? $weightTxt : null,
                    $gstPct,
                    $isOrig && !empty($item['hallmark_huid']) ? (string) $item['hallmark_huid'] : null,
                    $isOrig && !empty($item['certification_info']) ? (string) $item['certification_info'] : null,
                    // Imitation only columns (strictly NULL for Real Gold)
                    !$isOrig && !empty($item['imitation_material']) ? (string) $item['imitation_material'] : null,
                    !$isOrig && !empty($item['plating_type']) ? (string) $item['plating_type'] : null,
                    !$isOrig && !empty($item['colour']) ? (string) $item['colour'] : null,
                    !$isOrig && !empty($item['size_info']) ? (string) $item['size_info'] : null,
                    !$isOrig ? $imitWeightNum : null,
                    !$isOrig && !empty($item['stone_details']) ? (string) $item['stone_details'] : null,
                    !$isOrig && !empty($item['care_instructions']) ? (string) $item['care_instructions'] : null,
                    $returnPolicy,
                ]);
            } else {
                $insProd = $pdo->prepare(
                    'INSERT INTO products (
                        category_id, department, name, slug, sku,
                        short_description, description, collection_tag,
                        price, compare_at_price, stock_qty, availability_status,
                        is_featured, is_bestseller, is_new_arrival, is_active,
                        gold_purity, gross_weight_grams, net_gold_weight_grams, stone_weight_grams,
                        making_charges, gst_percent, hallmark_huid, certification_info,
                        imitation_material, plating_type, colour, size_info,
                        imitation_weight_grams, stone_details, care_instructions, return_policy
                     ) VALUES (
                        ?, ?, ?, ?, ?,
                        ?, ?, ?,
                        ?, ?, ?, ?,
                        0, 0, 1, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?
                     )'
                );
                $insProd->execute([
                    $catId,
                    $pType,
                    $pName,
                    $slug,
                    $sku,
                    $shortDesc !== '' ? $shortDesc : null,
                    $fullDesc,
                    $colTag,
                    $price,
                    $comparePrice,
                    $stockQty,
                    $availStatus,
                    $isActive,
                    $isOrig ? ($item['purity'] ?: null) : null,
                    $isOrig ? $grossWeightNum : null,
                    $isOrig ? $netWeightNum : null,
                    $isOrig ? $stoneWeightNum : null,
                    $isOrig ? $makingChgNum : null,
                    $gstPct,
                    $isOrig && !empty($item['hallmark_huid']) ? (string) $item['hallmark_huid'] : null,
                    $isOrig && !empty($item['certification_info']) ? (string) $item['certification_info'] : null,
                    !$isOrig && !empty($item['imitation_material']) ? (string) $item['imitation_material'] : null,
                    !$isOrig && !empty($item['plating_type']) ? (string) $item['plating_type'] : null,
                    !$isOrig && !empty($item['colour']) ? (string) $item['colour'] : null,
                    !$isOrig && !empty($item['size_info']) ? (string) $item['size_info'] : null,
                    !$isOrig ? $imitWeightNum : null,
                    !$isOrig && !empty($item['stone_details']) ? (string) $item['stone_details'] : null,
                    !$isOrig && !empty($item['care_instructions']) ? (string) $item['care_instructions'] : null,
                    $returnPolicy,
                ]);
            }

            $newProductId = (int) $pdo->lastInsertId();

            if (!$isOrig && $stockQty > 0) {
                recordInventoryMovement($pdo, [
                    'product_id'            => $newProductId,
                    'product_name_snapshot' => $pName,
                    'sku_snapshot'          => $sku,
                    'order_id'              => null,
                    'movement_type'         => 'initial_stock',
                    'quantity_change'       => $stockQty,
                    'previous_stock'        => 0,
                    'new_stock'             => $stockQty,
                    'reason'                => 'Initial stock created via Bulk Design Studio',
                    'admin_id'              => (int) $admin['id'],
                    'customer_id'           => null,
                    'event_key'             => 'init:prod:' . $newProductId,
                ]);
            }

            if ($hasHashCol) {
                $pdo->prepare(
                    'INSERT INTO product_images (product_id, image_path, file_hash, alt_text, is_primary, sort_order)
                     VALUES (?, ?, ?, ?, 1, 1)'
                )->execute([$newProductId, $item['stored_image_path'], $item['file_hash'], mb_substr($imgAlt, 0, 200)]);
            } else {
                $pdo->prepare(
                    'INSERT INTO product_images (product_id, image_path, alt_text, is_primary, sort_order)
                     VALUES (?, ?, ?, 1, 1)'
                )->execute([$newProductId, $item['stored_image_path'], mb_substr($imgAlt, 0, 200)]);
            }

            $newStatus = ($mode === 'publish') ? 'published' : 'draft_saved';
            $pdo->prepare(
                'UPDATE bulk_design_items SET import_status = ?, published_product_id = ?, error_message = NULL WHERE id = ?'
            )->execute([$newStatus, $newProductId, $itemId]);

            $pdo->commit();
            if ($mode === 'publish') {
                $publishedCount++;
            } else {
                $draftCount++;
            }
        } catch (InventoryLedgerUnavailableException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $err = getInventoryReadinessWarningMessage();
            $pdo->prepare("UPDATE bulk_design_items SET import_status = 'failed', error_message = ? WHERE id = ?")->execute([$err, $itemId]);
            $failedList[] = ['id' => $itemId, 'name' => $pName, 'error' => $err];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Bulk design publish item #' . $itemId . ' failed: ' . $e->getMessage());
            $err = 'Database save failed for this design. Please verify fields and retry.';
            $pdo->prepare("UPDATE bulk_design_items SET import_status = 'failed', error_message = ? WHERE id = ?")->execute([$err, $itemId]);
            $failedList[] = ['id' => $itemId, 'name' => $pName, 'error' => $err];
        }
    }

    logAdminAction(
        (int) $admin['id'],
        $mode === 'publish' ? 'BULK_PUBLISH' : 'BULK_DRAFT_SAVE',
        "Batch #{$batchId}: published={$publishedCount}, drafts={$draftCount}, skipped={$skippedCount}, failed=" . count($failedList)
    );

    $payload = buildBatchStatePayload($pdo, $batchId);
    $payload['publish_summary'] = [
        'mode'            => $mode,
        'published_count' => $publishedCount,
        'draft_count'     => $draftCount,
        'skipped_count'   => $skippedCount,
        'failures'        => $failedList,
    ];
    bulkJson($payload);
}

// -----------------------------------------------------------------------------
// ACTION: delete_batch (Safe batch cleanup / deletion — NEVER removes published product images)
// -----------------------------------------------------------------------------
if ($action === 'delete_batch' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!in_array($admin['role'], ['super_admin', 'manager'], true)) {
        bulkJson(['ok' => false, 'error' => 'Only Super Admins and Managers can delete bulk upload batches.'], 403);
    }

    $batchId = (int) ($_POST['batch_id'] ?? 0);
    $bStmt = $pdo->prepare('SELECT id, batch_code FROM bulk_design_batches WHERE id = ? LIMIT 1');
    $bStmt->execute([$batchId]);
    $batchRow = $bStmt->fetch();
    if (!$batchRow) {
        bulkJson(['ok' => false, 'error' => 'Batch not found.'], 404);
    }

    // Check how many items in this batch have already been published or saved as catalog drafts
    $pubStmt = $pdo->prepare("SELECT COUNT(*) FROM bulk_design_items WHERE batch_id = ? AND import_status IN ('published','draft_saved')");
    $pubStmt->execute([$batchId]);
    $catalogLinkedCount = (int) $pubStmt->fetchColumn();

    // Collect non-published staged items for safe media cleanup
    $unstagedStmt = $pdo->prepare("SELECT id, stored_image_path FROM bulk_design_items WHERE batch_id = ? AND import_status NOT IN ('published','draft_saved')");
    $unstagedStmt->execute([$batchId]);
    $unstagedItems = $unstagedStmt->fetchAll();

    $removedItemsCount = count($unstagedItems);
    $batchDeleted = false;

    if ($catalogLinkedCount === 0) {
        // Safe to delete all items and the batch record itself
        $pdo->prepare('DELETE FROM bulk_design_items WHERE batch_id = ?')->execute([$batchId]);
        $pdo->prepare('DELETE FROM bulk_design_batches WHERE id = ?')->execute([$batchId]);
        $batchDeleted = true;
    } else {
        // Keep the batch history record & published links, but delete all unstaged/pending rows
        $pdo->prepare("DELETE FROM bulk_design_items WHERE batch_id = ? AND import_status NOT IN ('published','draft_saved')")->execute([$batchId]);
    }

    // Safely remove ONLY unreferenced uploaded files (deleteUnusedUploadedMediaFile checks product_images, categories, banners, and remaining bulk_design_items)
    $filesDeleted = 0;
    foreach ($unstagedItems as $uItem) {
        $p = (string) ($uItem['stored_image_path'] ?? '');
        if ($p !== '' && deleteUnusedUploadedMediaFile($p)) {
            $filesDeleted++;
        }
    }

    logAdminAction(
        (int) $admin['id'],
        'BULK_BATCH_DELETE',
        "Batch {$batchRow['batch_code']} (#{$batchId}): deleted_batch=" . ($batchDeleted ? 'yes' : 'no') . ", removed_unstaged={$removedItemsCount}, retained_catalog_links={$catalogLinkedCount}, files_cleaned={$filesDeleted}"
    );

    // Load next available batch (or create a fresh one if none remain)
    $nextBatchId = $batchDeleted
        ? (int) $pdo->query('SELECT id FROM bulk_design_batches ORDER BY id DESC LIMIT 1')->fetchColumn()
        : $batchId;
    if ($nextBatchId <= 0) {
        $code = 'BDS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $pdo->prepare('INSERT INTO bulk_design_batches (batch_code, admin_id) VALUES (?, ?)')->execute([$code, (int) $admin['id']]);
        $nextBatchId = (int) $pdo->lastInsertId();
    }

    $payload = buildBatchStatePayload($pdo, $nextBatchId);
    $payload['delete_batch_summary'] = [
        'batch_code'         => $batchRow['batch_code'],
        'batch_deleted'      => $batchDeleted,
        'removed_unstaged'   => $removedItemsCount,
        'retained_published' => $catalogLinkedCount,
        'files_cleaned'      => $filesDeleted,
    ];
    bulkJson($payload);
}

bulkJson(['ok' => false, 'error' => 'Unsupported action.'], 400);
