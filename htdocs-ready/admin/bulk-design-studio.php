<?php
declare(strict_types=1);

$requiredRoles = ['super_admin', 'manager', 'editor'];
require_once __DIR__ . '/includes/admin-auth.php';
$pdo = getDB();

$adminTitle = 'Bulk Design Studio — RatnaMahal Admin';
$pageTitle  = 'Bulk Design Studio';
$activeNav  = 'bulk_studio';

// Verify bulk tables exist safely without crashing the admin shell
$tablesReady = true;
try {
    $pdo->query('SELECT 1 FROM bulk_design_batches LIMIT 1');
    $pdo->query('SELECT 1 FROM bulk_design_items LIMIT 1');
} catch (Throwable $e) {
    $tablesReady = false;
}

$activeBatchId   = (int) ($_GET['batch_id'] ?? 0);
$batches         = [];
$categories      = [];
$hasCompleteCols = $tablesReady ? hasBulkItemCompleteColumns() : false;
$hasAltTextCol   = $tablesReady ? hasBulkItemAltTextColumn() : false;
$uploadLimits    = getServerUploadLimits();

if ($tablesReady) {
    $categories = $pdo->query('SELECT id, name, slug, department FROM categories ORDER BY display_order ASC, name ASC')->fetchAll();
    $batches    = $pdo->query('SELECT id, batch_code, total_uploaded, imported_count, draft_count, created_at FROM bulk_design_batches ORDER BY id DESC LIMIT 15')->fetchAll();

    if ($activeBatchId <= 0 && !empty($batches)) {
        $activeBatchId = (int) $batches[0]['id'];
    }
    if ($activeBatchId <= 0) {
        $code = 'BDS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $pdo->prepare('INSERT INTO bulk_design_batches (batch_code, admin_id) VALUES (?, ?)')->execute([$code, (int) $admin['id']]);
        $activeBatchId = (int) $pdo->lastInsertId();
        $batches = $pdo->query('SELECT id, batch_code, total_uploaded, imported_count, draft_count, created_at FROM bulk_design_batches ORDER BY id DESC LIMIT 15')->fetchAll();
    }
}

$invReadiness = getInventorySchemaReadiness();
$canCreateCategory = in_array($admin['role'], ['super_admin', 'manager'], true);

require __DIR__ . '/includes/admin-header.php';
?>
<style>
  .bds-wrap { display: grid; gap: 18px; }
  .bds-header-bar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; }
  .bds-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(132px, 1fr)); gap: 10px; }
  .bds-stat { background: #fff; border: 1px solid #EAE2D6; border-radius: 6px; padding: 12px 14px; }
  .bds-stat-num { font-size: 22px; font-weight: 700; color: #4A0E1B; line-height: 1.1; }
  .bds-stat-lbl { font-size: 10px; text-transform: uppercase; letter-spacing: 0.06em; color: #6C5D57; margin-top: 4px; }
  .bds-stat-warn .bds-stat-num { color: #B45309; }
  .bds-stat-ok .bds-stat-num { color: #166534; }
  .bds-stat-err .bds-stat-num { color: #991B1B; }

  .bds-top-grid { display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr); gap: 16px; }
  @media (max-width: 1060px) { .bds-top-grid { grid-template-columns: 1fr; } }

  .bds-dropzone { border: 2px dashed #C89B3C; background: #FAF7F2; border-radius: 8px; padding: 24px 18px; text-align: center; transition: 0.2s ease; cursor: pointer; }
  .bds-dropzone.drag-over { background: #FFF5E4; border-color: #4A0E1B; }
  .bds-progress { display: none; margin-top: 12px; }
  .bds-progress.show { display: block; }
  .bds-progress-track { height: 8px; background: #EAE2D6; border-radius: 99px; overflow: hidden; margin-top: 6px; }
  .bds-progress-fill { height: 100%; width: 0%; background: linear-gradient(90deg, #4A0E1B, #C89B3C); transition: width 0.2s ease; }

  .bds-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 12px 14px; background: #FAF7F2; border: 1px solid #EAE2D6; border-radius: 6px; }
  .bds-select-all-box { display: inline-flex; align-items: center; gap: 8px; padding: 6px 12px; background: #fff; border: 1.5px solid #C89B3C; border-radius: 6px; font-size: 12px; font-weight: 700; color: #4A0E1B; cursor: pointer; user-select: none; }
  .bds-select-all-box input { width: 16px; height: 16px; accent-color: #4A0E1B; cursor: pointer; margin: 0; }
  .bds-selected-pill { display: inline-flex; align-items: center; gap: 5px; padding: 5px 10px; border-radius: 4px; background: #4A0E1B; color: #fff; font-size: 11px; font-weight: 700; letter-spacing: 0.02em; }
  .bds-selected-pill.is-empty { background: #EFE8DD; color: #5C4F4A; }

  .bds-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 16px; }
  @media (min-width: 1600px) { .bds-grid { grid-template-columns: repeat(auto-fill, minmax(390px, 1fr)); gap: 18px; } }
  @media (max-width: 560px) { .bds-grid { grid-template-columns: 1fr; } }

  .bds-card { background: #fff; border: 1.5px solid #EAE2D6; border-radius: 8px; overflow: hidden; display: flex; flex-direction: column; transition: border-color 0.16s ease, box-shadow 0.16s ease, background 0.16s ease; }
  .bds-card.is-selected { border-color: #4A0E1B; box-shadow: 0 0 0 2px rgba(74, 14, 27, 0.14), 0 6px 18px rgba(74, 14, 27, 0.08); background: #FFFDF9; }
  .bds-card.is-dup { border-color: #E09F3E; box-shadow: inset 0 0 0 1px #E09F3E; }
  .bds-card.is-dup.is-selected { border-color: #4A0E1B; box-shadow: 0 0 0 2px rgba(74, 14, 27, 0.18), inset 0 0 0 1px #E09F3E; }
  .bds-card.is-published { opacity: 0.86; background: #F9FBF9; border-color: #BBF7D0; }
  .bds-card.is-failed { border-color: #DC2626; }
  .bds-card.is-missing-img { border-color: #DC2626; box-shadow: inset 0 0 0 1px #FCA5A5; }

  .bds-missing-box { width: 100%; height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 14px; background: #FEF2F2; color: #991B1B; }
  .bds-card-top { position: relative; background: #F5EFE6; aspect-ratio: 4 / 3; overflow: hidden; display: flex; align-items: center; justify-content: center; }
  .bds-card-top img { width: 100%; height: 100%; object-fit: cover; }
  .bds-card-check { position: absolute; top: 10px; left: 10px; background: rgba(255,255,255,0.96); padding: 4px 9px; border-radius: 4px; display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700; box-shadow: 0 1px 4px rgba(0,0,0,0.14); cursor: pointer; border: 1px solid rgba(74,14,27,0.16); }
  .bds-card.is-selected .bds-card-check { background: #4A0E1B; color: #fff; border-color: #4A0E1B; }
  .bds-card-check input { width: 15px; height: 15px; accent-color: #C89B3C; cursor: pointer; margin: 0; }
  .bds-card-badges { position: absolute; top: 10px; right: 10px; display: flex; flex-direction: column; gap: 4px; align-items: flex-end; max-width: 60%; }
  .bds-badge { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; padding: 3px 7px; border-radius: 3px; white-space: nowrap; }
  .bds-badge-gold { background: #4A0E1B; color: #F5E6C4; }
  .bds-badge-imit { background: #1E3A5F; color: #fff; }
  .bds-badge-warn { background: #FEF3C7; color: #92400E; border: 1px solid #F59E0B; }
  .bds-badge-dup { background: #FFF7ED; color: #9A3412; border: 1px solid #F97316; }
  .bds-badge-ok { background: #DCFCE7; color: #166534; }
  .bds-badge-err { background: #FEE2E2; color: #991B1B; }
  .bds-badge-ready { background: #ECFDF5; color: #065F46; border: 1px solid #86EFAC; }
  .bds-badge-incomplete { background: #FEF3C7; color: #92400E; border: 1px solid #FCD34D; }

  .bds-card-body { padding: 13px; display: grid; gap: 9px; font-size: 12px; flex: 1; align-content: start; }
  .bds-lbl { display: block; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #6C5D57; margin-bottom: 3px; }
  .bds-row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
  @media (max-width: 460px) { .bds-row-2 { grid-template-columns: 1fr; } }
  .bds-input, .bds-select, .bds-textarea { width: 100%; border: 1px solid #D8CFC2; border-radius: 4px; padding: 6px 8px; font-size: 12px; font-family: inherit; background: #fff; color: #231210; }
  .bds-input:focus, .bds-select:focus, .bds-textarea:focus { outline: none; border-color: #4A0E1B; box-shadow: 0 0 0 2px rgba(74,14,27,0.08); }
  .bds-input.is-missing, .bds-select.is-missing { border-color: #DC2626; background: #FFFDFD; }
  .bds-textarea { min-height: 54px; resize: vertical; }
  .bds-section { border: 1px solid #EFE8DD; border-radius: 6px; padding: 9px 10px; background: #FDFBF8; display: grid; gap: 8px; }
  .bds-section-head { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.07em; color: #4A0E1B; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #EFE8DD; padding-bottom: 5px; }
  .bds-section-gold { background: #FFFDF7; border-color: #E8D5A8; }
  .bds-section-imit { background: #F7FAFF; border-color: #C7DBF4; }
  .bds-note-box { background: #FAF7F2; border-left: 3px solid #C89B3C; padding: 7px 9px; font-size: 11px; color: #4A3E39; border-radius: 2px; line-height: 1.45; }
  .bds-err-box { background: #FEF2F2; border-left: 3px solid #DC2626; padding: 7px 9px; font-size: 11px; color: #991B1B; border-radius: 2px; line-height: 1.45; }
  .bds-card-foot { padding: 10px 13px; border-top: 1px solid #EFE8DD; background: #FAF7F2; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 6px; }
  .bds-toast { display: none; padding: 11px 14px; border-radius: 6px; font-size: 13px; }
  .bds-toast.show { display: block; }
  .bds-toast-ok { background: #ECFDF5; color: #065F46; border: 1px solid #A7F3D0; }
  .bds-toast-err { background: #FEF2F2; color: #991B1B; border: 1px solid #FECACA; }
  .bds-toast-warn { background: #FFFBEB; color: #92400E; border: 1px solid #FDE68A; }

  .bds-modal-backdrop { position: fixed; inset: 0; background: rgba(25,10,13,0.58); z-index: 9999; display: none; align-items: center; justify-content: center; padding: 16px; }
  .bds-modal-backdrop.open { display: flex; }
  .bds-modal { background: #fff; border: 1px solid #E5D7C3; border-radius: 10px; max-width: 600px; width: 100%; padding: 22px; box-shadow: 0 22px 48px rgba(0,0,0,0.28); max-height: 88vh; overflow-y: auto; }
  .bds-modal h4 { margin: 0 0 8px; font-size: 17px; color: #4A0E1B; }
  .bds-modal p { margin: 0 0 12px; font-size: 13px; color: #4A3E39; line-height: 1.55; }
  .bds-modal-list { margin: 0 0 14px; padding: 10px 12px; background: #FFFBEB; border: 1px solid #FDE68A; border-radius: 6px; max-height: 240px; overflow-y: auto; font-size: 12px; color: #78350F; }
  .bds-modal-list ul { margin: 6px 0 0 18px; padding: 0; display: grid; gap: 6px; }
  .bds-modal-actions { display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap; }
</style>

<?php if (!$tablesReady): ?>
  <div class="admin-panel" style="border-left:4px solid #DC2626;">
    <h3 style="margin-top:0; color:#991B1B;">Bulk Design Studio Database Tables Not Yet Installed</h3>
    <p style="font-size:14px; color:#4A3E39;">
      Please import <code>database/database.sql</code> (or run the Bulk Design Studio table migration) in phpMyAdmin.
      No existing tables, products, customers, orders, or images will be modified or deleted.
    </p>
  </div>
<?php else: ?>

<div class="bds-wrap" id="bdsApp" data-batch-id="<?= $activeBatchId ?>" data-csrf="<?= e(csrfToken()) ?>">

  <?php if (!$hasCompleteCols): ?>
    <div class="admin-panel" style="border-left:4px solid #C89B3C; background:#FFFBEB; padding:12px 16px;">
      <strong style="color:#92400E;">Optional Complete Product Schema Notice:</strong>
      <span style="font-size:13px; color:#78350F;">
        Import <code>database/migration-bulk-studio-complete-fields.sql</code> in phpMyAdmin to enable SKU, HUID, Gross/Net/Stone Weights, Making Charges, Compare-at Price, GST %, Plating, Stone Details &amp; Care Instructions in Bulk Design Studio.
      </span>
    </div>
  <?php endif; ?>

  <?php if (!$invReadiness['ledger_ready'] || !$invReadiness['engines_ready']): ?>
    <div class="admin-panel" style="border-left:4px solid #DC2626; background:#FEF2F2; padding:12px 16px;">
      <strong style="color:#991B1B;">Inventory / InnoDB Schema Notice:</strong>
      <span style="font-size:13px; color:#7F1D1D;">
        <?= e(getInventoryReadinessWarningMessage()) ?>
      </span>
    </div>
  <?php endif; ?>

  <!-- Top Header + Batch Selector -->
  <div class="admin-panel">
    <div class="bds-header-bar">
      <div>
        <h3 style="margin:0; font-size:18px; color:#4A0E1B;">Bulk Design Studio — Manual Jewellery Catalogue Publisher</h3>
        <p style="margin:4px 0 0; font-size:13px; color:#6C5D57;">
          Upload a PDF catalogue and apply sequential JSON data, review &amp; complete every product card with full Real Gold (Made to Order) or Imitation Jewellery details, select products individually or with Select All, and publish safely in bulk.
        </p>
      </div>
      <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
        <select id="bdsBatchSelect" class="bds-select" style="width:auto; min-width:210px;" aria-label="Select Upload Batch">
          <?php foreach ($batches as $b): ?>
            <option value="<?= (int) $b['id'] ?>" <?= (int) $b['id'] === $activeBatchId ? 'selected' : '' ?>>
              <?= e($b['batch_code']) ?> (<?= (int) $b['total_uploaded'] ?> uploaded · <?= (int) $b['imported_count'] ?> live)
            </option>
          <?php endforeach; ?>
        </select>
        <button type="button" id="bdsNewBatchBtn" class="btn-adm btn-adm-outline">+ New Batch</button>
        <button type="button" id="bdsStorageAuditBtn" class="btn-adm btn-adm-outline" title="Check whether all staged and catalog image files exist on disk">Storage Audit</button>
        <?php if ($canCreateCategory): ?>
          <button type="button" id="bdsDeleteBatchBtn" class="btn-adm btn-adm-outline" style="color:#991B1B; border-color:#FECACA;" title="Remove unstaged items or delete an empty/unpublished batch (never deletes published products)">Delete Batch</button>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Live Status Notice -->
  <div id="bdsToast" class="bds-toast" role="status" aria-live="polite"></div>

  <!-- Missing Image Warning Banner (shown only when staged files are missing on disk) -->
  <div id="bdsMissingImageBanner" class="admin-panel" style="display:none; border-left:4px solid #DC2626; background:#FEF2F2; padding:12px 16px;">
    <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:10px;">
      <div style="font-size:13px; color:#7F1D1D;">
        <strong style="color:#991B1B;" id="bdsMissingBannerTitle">Missing Staged Image File(s) Detected</strong>
        <div id="bdsMissingBannerSub" style="margin-top:3px;"></div>
      </div>
      <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <button type="button" id="bdsFilterMissingBtn" class="btn-adm btn-adm-outline" style="border-color:#DC2626; color:#991B1B;">Show Missing Images</button>
        <button type="button" id="bdsBannerAuditBtn" class="btn-adm btn-adm-outline">Open Storage Audit</button>
      </div>
    </div>
  </div>

  <!-- Live Batch Report KPIs -->
  <div class="bds-stats" id="bdsStats">
    <div class="bds-stat"><div class="bds-stat-num" data-stat="total_uploaded">0</div><div class="bds-stat-lbl">Uploaded</div></div>
    <div class="bds-stat"><div class="bds-stat-num" data-stat="awaiting_review">0</div><div class="bds-stat-lbl">Awaiting Review</div></div>
    <div class="bds-stat bds-stat-ok"><div class="bds-stat-num" data-stat="ready_count">0</div><div class="bds-stat-lbl">Ready to Publish</div></div>
    <div class="bds-stat bds-stat-warn"><div class="bds-stat-num" data-stat="incomplete_count">0</div><div class="bds-stat-lbl">Incomplete</div></div>
    <div class="bds-stat bds-stat-ok"><div class="bds-stat-num" data-stat="imported_count">0</div><div class="bds-stat-lbl">Published Live</div></div>
    <div class="bds-stat"><div class="bds-stat-num" data-stat="draft_count">0</div><div class="bds-stat-lbl">Saved Drafts</div></div>
    <div class="bds-stat bds-stat-warn"><div class="bds-stat-num" data-stat="duplicate_flagged">0</div><div class="bds-stat-lbl">Duplicates Flagged</div></div>
    <div class="bds-stat bds-stat-err"><div class="bds-stat-num" data-stat="missing_image_count">0</div><div class="bds-stat-lbl">Missing Files</div></div>
  </div>

  <!-- Step 1 (PDF Upload) + Step 2 (Sequential JSON Data) -->
  <div class="bds-top-grid">
    <!-- Step 1: Unlimited PDF Upload -->
    <div class="admin-panel">
      <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:10px; flex-wrap:wrap;">
        <h4 style="margin:0; font-size:15px; color:#4A0E1B;">Step 1: Upload PDF Catalogue</h4>
        <span style="font-size:11px; color:#6C5D57;">
          PDF: <strong>No File Size Limit</strong> · Chunk: <strong><?= e($uploadLimits['post_max_label']) ?></strong> / max <?= (int) $uploadLimits['max_files_per_chunk'] ?> pages
        </span>
      </div>

      <div class="bds-dropzone" id="bdsDropzone">
        <div style="font-size:15px; font-weight:700; color:#4A0E1B;">Drop PDF Catalogue Here</div>
        <p style="font-size:12px; color:#6C5D57; margin:6px 0 14px;">
          Supports <strong>PDF catalogues of any file size or page count</strong>. Pages are extracted in sequence in your browser and uploaded in safe chunks with SHA-256 duplicate checks.
        </p>
        <div style="display:flex; flex-wrap:wrap; gap:10px; justify-content:center;">
          <button type="button" class="btn-adm btn-adm-gold" id="bdsPickPdfBtn">Upload PDF Catalogue</button>
        </div>
        <input type="file" id="bdsPdfInput" accept=".pdf,application/pdf" multiple style="display:none;">
      </div>

      <div class="bds-progress" id="bdsUploadProgress">
        <div style="display:flex; justify-content:space-between; font-size:12px; color:#4A0E1B; font-weight:600;">
          <span id="bdsUploadProgressText">Uploading...</span>
          <span id="bdsUploadProgressPct">0%</span>
        </div>
        <div class="bds-progress-track"><div class="bds-progress-fill" id="bdsUploadProgressFill"></div></div>
      </div>

      <div class="bds-note-box" style="margin-top:12px;">
        <strong>Safe Staging Guarantee:</strong> Extracted PDF pages are stored in staging only — nothing goes live until you review specifications, select valid cards, and click <strong>Publish Selected Together</strong> or <strong>Save Selected as Draft</strong>.
      </div>
    </div>

    <!-- Step 2: Sequential JSON Data Import -->
    <div class="admin-panel" style="display:grid; gap:12px; align-content:start;">
      <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
        <h4 style="margin:0; font-size:15px; color:#4A0E1B;">Step 2: Sequential JSON Data</h4>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
          <a href="bulk-design-api.php?action=download_template&format=json" class="btn-adm btn-adm-outline" style="padding:4px 9px; font-size:11px;">JSON Template</a>
        </div>
      </div>

      <p style="margin:0; font-size:12px; color:#6C5D57; line-height:1.5;">
        Paste sequential JSON data directly below to pre-fill names, categories, product types, descriptions, prices, and stock across staged PDF page cards (#1 → #1, #2 → #2).
      </p>

      <div style="display:grid; gap:10px;">
        <div>
          <label class="bds-lbl" for="bdsMatchMode">Row Matching Mode</label>
          <select id="bdsMatchMode" class="bds-select">
            <option value="auto">Auto (Match Filename, else Sequential Order)</option>
            <option value="sequence">Sequential Order (#1 → #1, #2 → #2)</option>
            <option value="filename">Match by Image Filename Only</option>
          </select>
        </div>

        <div>
          <label class="bds-lbl" for="bdsJsonPaste">JSON Data</label>
          <textarea id="bdsJsonPaste" class="bds-textarea" style="min-height:110px; font-family:monospace; font-size:11px;" placeholder='[{"page":1,"product_name":"Royal Temple Gold Bridal Haram","category":"Gold Necklaces","product_type":"original_gold","short_description":"Handcrafted bridal gold haram made to order."}]'></textarea>
        </div>

        <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
          <button type="button" id="bdsImportMetaBtn" class="btn-adm btn-adm-gold">Apply JSON Data to Staged Cards</button>
          <button type="button" id="bdsClearJsonBtn" class="btn-adm btn-adm-outline" style="font-size:11px;">Clear</button>
        </div>
        <div id="bdsMetaStatus" class="bds-toast" role="status" aria-live="polite" style="font-size:12px;"></div>
      </div>
    </div>
  </div>

  <!-- Step 3: Review Product Cards, Complete Specifications & Publish -->
  <div class="admin-panel" style="display:grid; gap:14px;">
    <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:10px;">
      <div>
        <h4 style="margin:0; font-size:16px; color:#4A0E1B;">Step 3: Review Product Cards, Complete Specifications &amp; Publish</h4>
        <div style="font-size:12px; color:#6C5D57; margin-top:3px;">
          Complete required fields on each card (Product Name, Product Type, Category, and for Imitation Jewellery: Selling Price ₹ &amp; Stock). Use <strong>Select All Products</strong> to bulk-assign or publish valid designs together.
        </div>
      </div>
      <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
        <input type="search" id="bdsSearchInput" class="bds-input" placeholder="Search name, filename, SKU..." style="width:200px;">
        <select id="bdsFilterSelect" class="bds-select" style="width:auto; min-width:170px;" aria-label="Filter Staged Designs">
          <option value="all">Show All Designs</option>
          <option value="awaiting_review">Awaiting Review</option>
          <option value="ready">Ready to Publish</option>
          <option value="incomplete">Incomplete (Needs Fields)</option>
          <option value="unassigned">Unassigned Product Type</option>
          <option value="original_gold">Real Gold (Made to Order)</option>
          <option value="imitation_gold">Imitation Jewellery</option>
          <option value="duplicates">Duplicates Only</option>
          <option value="missing_image">Missing Image File</option>
          <option value="published">Published Live</option>
          <option value="draft_saved">Saved Drafts</option>
        </select>
      </div>
    </div>

    <!-- Master Select All & Bulk Action Toolbar -->
    <div class="bds-toolbar">
      <label class="bds-select-all-box" for="bdsSelectAllCheckbox" title="Select or deselect all currently visible eligible (unpublished) product cards">
        <input type="checkbox" id="bdsSelectAllCheckbox" aria-label="Select All Products">
        <span>Select All Products</span>
      </label>

      <span id="bdsSelectedCount" class="bds-selected-pill is-empty">0 selected</span>

      <button type="button" class="btn-adm btn-adm-outline" id="bdsDeselectAllBtn" style="padding:5px 10px; font-size:11px;">Deselect All</button>

      <span style="color:#D8CFC2;">|</span>

      <select id="bdsBulkTypeSelect" class="bds-select" style="width:auto; min-width:175px;" aria-label="Bulk Product Type">
        <option value="">Bulk Set Product Type...</option>
        <option value="original_gold">Real Gold (Made to Order)</option>
        <option value="imitation_gold">Imitation Jewellery (Online Store)</option>
      </select>
      <button type="button" class="btn-adm btn-adm-outline" id="bdsBulkTypeBtn">Apply Type</button>

      <select id="bdsBulkCatSelect" class="bds-select" style="width:auto; min-width:175px;" aria-label="Bulk Category">
        <option value="">Bulk Set Category...</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?= (int) $cat['id'] ?>" data-dept="<?= e($cat['department']) ?>">
            <?= e($cat['name']) ?> (<?= $cat['department'] === 'both' ? 'Both' : ($cat['department'] === 'original_gold' ? 'Real Gold' : 'Imitation') ?>)
          </option>
        <?php endforeach; ?>
      </select>
      <button type="button" class="btn-adm btn-adm-outline" id="bdsBulkCatBtn">Apply Category</button>

      <button type="button" class="btn-adm btn-adm-outline" id="bdsSkipDupsBtn">Skip Duplicates</button>
      <button type="button" class="btn-adm btn-adm-outline" id="bdsBulkRemoveBtn" style="color:#991B1B; border-color:#FECACA;">Remove Selected</button>

      <div style="margin-left:auto; display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
        <button type="button" class="btn-adm btn-adm-outline" id="bdsSaveDraftBtn">Save Selected as Draft</button>
        <button type="button" class="btn-adm btn-adm-gold" id="bdsPublishBtn">Publish Selected Together</button>
      </div>
    </div>

    <!-- Review Grid -->
    <div id="bdsGrid" class="bds-grid"></div>
    <div id="bdsEmpty" style="display:none; text-align:center; padding:42px 20px; color:#6C5D57; background:#FAF7F2; border-radius:6px; border:1px dashed #D8CFC2;">
      No designs match the current filter. Upload a PDF catalogue in Step 1 to start.
    </div>
  </div>
</div>

<!-- Confirmation & Pre-Publish Validation Modal -->
<div class="bds-modal-backdrop" id="bdsModal" role="dialog" aria-modal="true" aria-labelledby="bdsModalTitle">
  <div class="bds-modal">
    <h4 id="bdsModalTitle">Confirm Action</h4>
    <p id="bdsModalBody"></p>
    <div id="bdsModalExtra"></div>
    <div class="bds-modal-actions">
      <button type="button" class="btn-adm btn-adm-outline" id="bdsModalCancel">Cancel</button>
      <button type="button" class="btn-adm btn-adm-gold" id="bdsModalConfirm">Confirm</button>
    </div>
  </div>
</div>

<!-- Storage Audit Modal (Read-only diagnostic; never auto-deletes any files or DB rows) -->
<div class="bds-modal-backdrop" id="bdsAuditModal" role="dialog" aria-modal="true" aria-labelledby="bdsAuditTitle">
  <div class="bds-modal" style="max-width:740px;">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:10px;">
      <h4 id="bdsAuditTitle" style="margin:0;">Read-Only Storage &amp; Database Consistency Audit</h4>
      <button type="button" class="btn-adm btn-adm-outline" id="bdsAuditClose" style="padding:4px 10px;">Close</button>
    </div>
    <p style="font-size:12px; color:#6C5D57;">
      Compares staged Bulk Design Studio records and live catalog product images against actual files inside <code>uploads/products/</code>. Nothing is ever auto-deleted.
    </p>
    <div id="bdsAuditBody" style="font-size:12px; color:#231210;">Running audit...</div>
  </div>
</div>

<!-- Relink Existing Image Modal -->
<div class="bds-modal-backdrop" id="bdsRelinkModal" role="dialog" aria-modal="true" aria-labelledby="bdsRelinkTitle">
  <div class="bds-modal" style="max-width:720px;">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:10px;">
      <h4 id="bdsRelinkTitle" style="margin:0;">Relink Staged Design to Existing Server Image</h4>
      <button type="button" class="btn-adm btn-adm-outline" id="bdsRelinkClose" style="padding:4px 10px;">Close</button>
    </div>
    <p id="bdsRelinkDesc" style="font-size:12px; color:#6C5D57;"></p>
    <input type="search" id="bdsRelinkSearch" class="bds-input" placeholder="Filter existing files in uploads/products/..." style="margin-bottom:10px;">
    <div id="bdsRelinkList" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(150px, 1fr)); gap:10px; max-height:360px; overflow-y:auto;"></div>
  </div>
</div>

<!-- Hidden single-item replacement image uploader -->
<input type="file" id="bdsReuploadInput" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" style="display:none;">

<script>
(function () {
  const app = document.getElementById('bdsApp');
  if (!app) return;

  const csrfToken         = app.dataset.csrf || '';
  const canCreateCategory = <?= $canCreateCategory ? 'true' : 'false' ?>;
  let activeBatchId       = parseInt(app.dataset.batchId || '0', 10);
  let state               = { batch: null, items: [], categories: [], batches: [], has_alt_text_column: <?= $hasAltTextCol ? 'true' : 'false' ?>, has_complete_columns: <?= $hasCompleteCols ? 'true' : 'false' ?>, upload_limits: <?= json_encode($uploadLimits, JSON_UNESCAPED_UNICODE) ?> };
  let selectedIds         = new Set();
  let dirtyCardIds        = new Set();
  let publishBusy         = false;
  let reuploadTargetItemId = 0;
  let relinkTargetItemId   = 0;
  let relinkCandidates     = [];
  let modalConfirmHandler  = null;

  const toastEl            = document.getElementById('bdsToast');
  const gridEl             = document.getElementById('bdsGrid');
  const emptyEl            = document.getElementById('bdsEmpty');
  const searchInput        = document.getElementById('bdsSearchInput');
  const filterSelect       = document.getElementById('bdsFilterSelect');
  const batchSelect        = document.getElementById('bdsBatchSelect');
  const selectAllCheckbox  = document.getElementById('bdsSelectAllCheckbox');
  const selectedCountEl    = document.getElementById('bdsSelectedCount');
  const deselectAllBtn     = document.getElementById('bdsDeselectAllBtn');
  const publishBtn         = document.getElementById('bdsPublishBtn');
  const saveDraftBtn       = document.getElementById('bdsSaveDraftBtn');
  const bulkTypeSelect     = document.getElementById('bdsBulkTypeSelect');
  const bulkCatSelect      = document.getElementById('bdsBulkCatSelect');
  const dropzone           = document.getElementById('bdsDropzone');
  const pdfInput           = document.getElementById('bdsPdfInput');
  const jsonPasteInput     = document.getElementById('bdsJsonPaste');
  const importMetaBtn      = document.getElementById('bdsImportMetaBtn');
  const metaStatusEl       = document.getElementById('bdsMetaStatus');
  const upProg             = document.getElementById('bdsUploadProgress');
  const upProgText         = document.getElementById('bdsUploadProgressText');
  const upProgPct          = document.getElementById('bdsUploadProgressPct');
  const upProgFill         = document.getElementById('bdsUploadProgressFill');
  const modalBackdrop      = document.getElementById('bdsModal');
  const modalTitleEl       = document.getElementById('bdsModalTitle');
  const modalBodyEl        = document.getElementById('bdsModalBody');
  const modalExtraEl       = document.getElementById('bdsModalExtra');
  const modalConfirmBtn    = document.getElementById('bdsModalConfirm');
  const modalCancelBtn     = document.getElementById('bdsModalCancel');
  const reuploadInput      = document.getElementById('bdsReuploadInput');
  const auditModal         = document.getElementById('bdsAuditModal');
  const auditBody          = document.getElementById('bdsAuditBody');
  const relinkModal        = document.getElementById('bdsRelinkModal');
  const relinkDesc         = document.getElementById('bdsRelinkDesc');
  const relinkSearch       = document.getElementById('bdsRelinkSearch');
  const relinkList         = document.getElementById('bdsRelinkList');

  function esc(str) {
    return String(str ?? '').replace(/[&<>"']/g, (m) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m]));
  }

  function showNotice(type, msg) {
    toastEl.className = 'bds-toast show ' + (type === 'error' ? 'bds-toast-err' : (type === 'warn' ? 'bds-toast-warn' : 'bds-toast-ok'));
    toastEl.textContent = msg;
    toastEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function openConfirmModal(opts) {
    modalTitleEl.textContent = opts.title || 'Confirm Action';
    modalBodyEl.textContent = opts.body || '';
    modalExtraEl.innerHTML = opts.extraHtml || '';
    modalConfirmBtn.textContent = opts.confirmLabel || 'Confirm';
    modalConfirmBtn.style.display = opts.hideConfirm ? 'none' : '';
    modalCancelBtn.textContent = opts.cancelLabel || 'Cancel';
    modalConfirmHandler = typeof opts.onConfirm === 'function' ? opts.onConfirm : null;
    modalBackdrop.classList.add('open');
  }

  function closeConfirmModal() {
    modalBackdrop.classList.remove('open');
    modalConfirmHandler = null;
  }

  modalCancelBtn.addEventListener('click', closeConfirmModal);
  modalBackdrop.addEventListener('click', (e) => {
    if (e.target === modalBackdrop) closeConfirmModal();
  });
  modalConfirmBtn.addEventListener('click', () => {
    const fn = modalConfirmHandler;
    closeConfirmModal();
    if (fn) fn();
  });

  async function apiRequest(action, formData, isGet) {
    if (isGet) {
      const res = await fetch('bulk-design-api.php?action=' + encodeURIComponent(action) + (formData ? '&' + formData : ''), {
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json' }
      });
      const data = await res.json();
      if (!res.ok || !data.ok) throw new Error(data.error || ('Request failed (HTTP ' + res.status + ')'));
      return data;
    }

    const fd = formData instanceof FormData ? formData : new FormData();
    fd.append('action', action);
    fd.append('csrf_token', csrfToken);
    if (!fd.has('batch_id') && activeBatchId > 0) fd.append('batch_id', String(activeBatchId));

    const res = await fetch('bulk-design-api.php', {
      method: 'POST',
      credentials: 'same-origin',
      body: fd
    });
    let data;
    try {
      data = await res.json();
    } catch (_) {
      throw new Error('Server returned an unexpected response (HTTP ' + res.status + ').');
    }
    if (!res.ok || !data.ok) {
      const err = new Error(data.error || ('Request failed (HTTP ' + res.status + ')'));
      err.payload = data;
      throw err;
    }
    return data;
  }

  function isEligibleItem(item) {
    return item && item.import_status !== 'published' && item.import_status !== 'draft_saved' && item.import_status !== 'removed';
  }

  function isPlaceholderName(name) {
    const n = String(name || '').trim().toLowerCase();
    if (!n || n === 'untitled jewellery design' || /^(pending\b|untitled\b)/i.test(n)) return true;
    if (/\.(jpe?g|png|webp|gif)$/i.test(n)) return true;
    if (/^(fb[\s_-]*img|img|dsc|pxl|whatsapp|screenshot)[\s_-]*\d+/i.test(n)) return true;
    return false;
  }

  function isCategoryCompatible(catId, productType) {
    if (!catId) return true;
    const cat = (state.categories || []).find((c) => Number(c.id) === Number(catId));
    if (!cat) return false;
    if (productType !== 'original_gold' && productType !== 'imitation_gold') return true;
    return cat.department === 'both' || cat.department === productType;
  }

  /**
   * Reads live DOM values from a rendered card if present, falling back to saved item state.
   */
  function getEffectiveItemData(item) {
    const id = Number(item.id);
    const card = gridEl.querySelector(`.bds-card[data-item-id="${id}"]`);
    if (!card) return { ...item };

    const getVal = (field) => {
      const el = card.querySelector(`[data-field="${field}"]`);
      return el ? el.value : (item[field] ?? '');
    };
    const catRaw = getVal('category_id');
    const priceRaw = getVal('imitation_price');
    const cmpRaw = getVal('imitation_compare_price');
    const stockRaw = getVal('imitation_stock_qty');

    return {
      ...item,
      product_name: String(getVal('product_name') || '').trim(),
      product_type: String(getVal('product_type') || 'unassigned'),
      category_id: catRaw ? parseInt(catRaw, 10) : null,
      imitation_price: priceRaw !== '' ? parseFloat(priceRaw) : null,
      imitation_compare_price: cmpRaw !== '' ? parseFloat(cmpRaw) : null,
      imitation_stock_qty: stockRaw !== '' ? parseInt(stockRaw, 10) : 0,
      sku: String(getVal('sku') || '').trim(),
    };
  }

  /**
   * Strictly validates a staged card for live publish or draft save.
   * Returns { valid: boolean, missing: string[], itemName: string }.
   */
  function validateItemForMode(item, mode) {
    const eff = getEffectiveItemData(item);
    const missing = [];
    const pName = String(eff.product_name || '').trim();
    const pType = String(eff.product_type || 'unassigned');
    const catId = eff.category_id ? Number(eff.category_id) : 0;
    const isOrig = pType === 'original_gold';
    const isImit = pType === 'imitation_gold';

    if (item.image_file_exists === false) {
      missing.push('Image file missing on server disk (Re-Upload or Relink first)');
    }
    if (!pName || (mode === 'publish' && isPlaceholderName(pName))) {
      missing.push('Product Name');
    }
    if (!isOrig && !isImit) {
      missing.push('Product Type (Real Gold or Imitation)');
    }
    if (mode === 'publish' && catId <= 0) {
      missing.push('Category');
    } else if (catId > 0 && (isOrig || isImit) && !isCategoryCompatible(catId, pType)) {
      missing.push('Category compatible with Product Type');
    }
    if (isImit) {
      const priceVal = Number(eff.imitation_price || 0);
      const cmpVal = eff.imitation_compare_price !== null && eff.imitation_compare_price !== '' ? Number(eff.imitation_compare_price) : null;
      const stockVal = Number(eff.imitation_stock_qty);
      if (mode === 'publish' && (!Number.isFinite(priceVal) || priceVal <= 0)) {
        missing.push('Selling Price (₹ > 0)');
      }
      if (!Number.isFinite(stockVal) || stockVal < 0) {
        missing.push('Stock Quantity (0 or higher)');
      }
      if (cmpVal !== null && Number.isFinite(cmpVal) && cmpVal > 0 && priceVal > 0 && cmpVal < priceVal) {
        missing.push('Compare-at Price (must be ≥ Selling Price)');
      }
    }

    return {
      valid: missing.length === 0,
      missing,
      itemName: pName || String(item.original_filename || ('Design #' + item.id)),
    };
  }

  function getFilteredItems() {
    const f = filterSelect.value;
    const q = (searchInput.value || '').trim().toLowerCase();

    return (state.items || []).filter((item) => {
      if (q) {
        const hay = [
          item.product_name, item.original_filename, item.sku, item.category_name,
          item.design_style, item.keywords, item.short_description
        ].join(' ').toLowerCase();
        if (!hay.includes(q)) return false;
      }
      if (f === 'awaiting_review') return item.import_status === 'awaiting_review' || item.import_status === 'failed';
      if (f === 'ready') return isEligibleItem(item) && validateItemForMode(item, 'publish').valid;
      if (f === 'incomplete') return isEligibleItem(item) && !validateItemForMode(item, 'publish').valid;
      if (f === 'unassigned') return item.product_type === 'unassigned' && isEligibleItem(item);
      if (f === 'original_gold') return item.product_type === 'original_gold';
      if (f === 'imitation_gold') return item.product_type === 'imitation_gold';
      if (f === 'duplicates') return Number(item.is_duplicate) === 1;
      if (f === 'missing_image') return item.image_file_exists === false;
      if (f === 'published') return item.import_status === 'published';
      if (f === 'draft_saved') return item.import_status === 'draft_saved';
      return true;
    });
  }

  function syncSelectionUI() {
    // Keep only IDs that still exist and are eligible
    const eligibleById = new Set((state.items || []).filter(isEligibleItem).map((i) => Number(i.id)));
    for (const sid of Array.from(selectedIds)) {
      if (!eligibleById.has(sid)) selectedIds.delete(sid);
    }

    const visibleItems = getFilteredItems();
    const visibleEligibleIds = visibleItems.filter(isEligibleItem).map((i) => Number(i.id));
    const visibleSelectedCount = visibleEligibleIds.filter((id) => selectedIds.has(id)).length;

    // Master Select All checkbox 3-state sync (checked / unchecked / indeterminate)
    if (visibleEligibleIds.length === 0) {
      selectAllCheckbox.checked = false;
      selectAllCheckbox.indeterminate = false;
      selectAllCheckbox.disabled = true;
    } else {
      selectAllCheckbox.disabled = false;
      if (visibleSelectedCount === 0) {
        selectAllCheckbox.checked = false;
        selectAllCheckbox.indeterminate = false;
      } else if (visibleSelectedCount === visibleEligibleIds.length) {
        selectAllCheckbox.checked = true;
        selectAllCheckbox.indeterminate = false;
      } else {
        selectAllCheckbox.checked = false;
        selectAllCheckbox.indeterminate = true;
      }
    }

    const totalSel = selectedIds.size;
    const totalEligible = eligibleById.size;
    selectedCountEl.textContent = totalSel > 0
      ? `${totalSel} of ${totalEligible} selected`
      : `0 selected`;
    selectedCountEl.classList.toggle('is-empty', totalSel === 0);

    deselectAllBtn.disabled = totalSel === 0;
    publishBtn.disabled = publishBusy || totalSel === 0;
    saveDraftBtn.disabled = publishBusy || totalSel === 0;

    // Sync rendered card highlight & checkbox without losing focus
    gridEl.querySelectorAll('.bds-card[data-item-id]').forEach((card) => {
      const cid = Number(card.dataset.itemId);
      const isSel = selectedIds.has(cid);
      card.classList.toggle('is-selected', isSel);
      const chk = card.querySelector('.bds-item-check');
      if (chk && !chk.disabled) {
        chk.checked = isSel;
        const lbl = chk.closest('.bds-card-check');
        if (lbl) {
          const span = lbl.querySelector('span');
          if (span) span.textContent = isSel ? 'Selected' : 'Select';
        }
      }
    });
  }

  function updateStatsAndBanners() {
    const b = state.batch || {};
    const eligibleItems = (state.items || []).filter(isEligibleItem);
    let readyCount = 0;
    let incompleteCount = 0;
    eligibleItems.forEach((it) => {
      if (validateItemForMode(it, 'publish').valid) readyCount++;
      else incompleteCount++;
    });

    const map = {
      total_uploaded: b.total_uploaded || 0,
      awaiting_review: b.awaiting_review || 0,
      ready_count: readyCount,
      incomplete_count: incompleteCount,
      imported_count: b.imported_count || 0,
      draft_count: b.draft_count || 0,
      duplicate_flagged: b.duplicate_flagged || 0,
      missing_image_count: b.missing_image_count || 0,
    };
    Object.entries(map).forEach(([k, v]) => {
      const el = document.querySelector(`[data-stat="${k}"]`);
      if (el) el.textContent = String(v);
    });

    // Missing image banner
    const missCount = Number(b.missing_image_count || 0);
    const missBanner = document.getElementById('bdsMissingImageBanner');
    if (missCount > 0) {
      missBanner.style.display = 'block';
      document.getElementById('bdsMissingBannerTitle').textContent = `${missCount} Staged Image File(s) Missing on Server Disk`;
      document.getElementById('bdsMissingBannerSub').textContent = 'Publishing is blocked for items whose file is missing. Use Re-Upload Image or Relink Existing File on each highlighted card.';
    } else {
      missBanner.style.display = 'none';
    }

    // Refresh batch selector options
    if (Array.isArray(state.batches) && state.batches.length > 0) {
      batchSelect.innerHTML = state.batches.map((row) => {
        const sel = Number(row.id) === Number(activeBatchId) ? 'selected' : '';
        return `<option value="${Number(row.id)}" ${sel}>${esc(row.batch_code)} (${Number(row.total_uploaded)} uploaded · ${Number(row.imported_count)} live)</option>`;
      }).join('');
    }

    // Refresh bulk category dropdown
    if (Array.isArray(state.categories)) {
      const curBulkCat = bulkCatSelect.value;
      bulkCatSelect.innerHTML = '<option value="">Bulk Set Category...</option>' + state.categories.map((cat) => {
        const dLbl = cat.department === 'both' ? 'Both' : (cat.department === 'original_gold' ? 'Real Gold' : 'Imitation');
        return `<option value="${Number(cat.id)}" data-dept="${esc(cat.department)}">${esc(cat.name)} (${dLbl})</option>`;
      }).join('');
      if (curBulkCat) bulkCatSelect.value = curBulkCat;
    }
  }

  function buildCategoryOptionsHtml(selectedCatId, productType) {
    let html = '<option value="">-- Select Category --</option>';
    (state.categories || []).forEach((cat) => {
      const compat = (productType !== 'original_gold' && productType !== 'imitation_gold')
        || cat.department === 'both'
        || cat.department === productType;
      const sel = Number(selectedCatId) === Number(cat.id) ? 'selected' : '';
      const dLbl = cat.department === 'both' ? 'Both' : (cat.department === 'original_gold' ? 'Real Gold' : 'Imitation');
      if (compat || sel) {
        html += `<option value="${Number(cat.id)}" ${sel} ${!compat ? 'style="color:#991B1B;"' : ''}>${esc(cat.name)} (${dLbl})${!compat ? ' — Incompatible' : ''}</option>`;
      }
    });
    return html;
  }

  function renderCards() {
    updateStatsAndBanners();
    const list = getFilteredItems();

    if (list.length === 0) {
      gridEl.innerHTML = '';
      emptyEl.style.display = 'block';
      syncSelectionUI();
      return;
    }

    emptyEl.style.display = 'none';
    const hasComplete = Boolean(state.has_complete_columns);
    const hasAltText  = Boolean(state.has_alt_text_column);

    gridEl.innerHTML = list.map((item) => {
      const id           = Number(item.id);
      const isPublished  = item.import_status === 'published' || item.import_status === 'draft_saved';
      const isEligible   = isEligibleItem(item);
      const isSelected   = isEligible && selectedIds.has(id);
      const isDup        = Number(item.is_duplicate) === 1;
      const isMissingImg = item.image_file_exists === false;
      const pType        = String(item.product_type || 'unassigned');
      const isOrig       = pType === 'original_gold';
      const isImit       = pType === 'imitation_gold';
      const valCheck     = isEligible ? validateItemForMode(item, 'publish') : { valid: true, missing: [] };
      const dis          = isPublished ? 'disabled' : '';

      const cardClasses = [
        'bds-card',
        isSelected ? 'is-selected' : '',
        isDup ? 'is-dup' : '',
        isPublished ? 'is-published' : '',
        isMissingImg ? 'is-missing-img' : '',
        item.import_status === 'failed' ? 'is-failed' : '',
      ].filter(Boolean).join(' ');

      const typeBadge = isOrig
        ? '<span class="bds-badge bds-badge-gold">Real Gold · Made to Order</span>'
        : (isImit
            ? '<span class="bds-badge bds-badge-imit">Imitation · Online Store</span>'
            : '<span class="bds-badge bds-badge-warn">Select Product Type</span>');

      let statusBadge = '';
      if (item.import_status === 'published') {
        statusBadge = '<span class="bds-badge bds-badge-ok">Published Live</span>';
      } else if (item.import_status === 'draft_saved') {
        statusBadge = '<span class="bds-badge bds-badge-ok">Saved as Draft</span>';
      } else if (item.import_status === 'skipped_duplicate') {
        statusBadge = '<span class="bds-badge bds-badge-dup">Skipped Duplicate</span>';
      } else if (valCheck.valid) {
        statusBadge = '<span class="bds-badge bds-badge-ready">Ready to Publish</span>';
      } else {
        statusBadge = `<span class="bds-badge bds-badge-incomplete">${valCheck.missing.length} Field(s) Needed</span>`;
      }

      const imgSrc = '../' + String(item.stored_image_path || '').replace(/^\/+/, '');
      const showCreateSuggested = canCreateCategory && !isPublished && item.suggested_category_name && !item.category_id;

      return `
      <article class="${cardClasses}" data-item-id="${id}">
        <div class="bds-card-top">
          ${isMissingImg ? `
            <div class="bds-missing-box">
              <strong style="font-size:13px;">Image File Missing on Disk</strong>
              <span style="font-size:11px; margin-top:4px; max-width:260px;">${esc(item.image_file_issue || 'Original file not found inside uploads/products/.')}</span>
              <div style="display:flex; gap:6px; margin-top:10px; flex-wrap:wrap; justify-content:center;">
                <button type="button" class="btn-adm btn-adm-gold" data-reupload="${id}" style="padding:4px 9px; font-size:11px;">Re-Upload Image</button>
                <button type="button" class="btn-adm btn-adm-outline" data-relink="${id}" style="padding:4px 9px; font-size:11px; background:#fff;">Relink Existing File</button>
              </div>
            </div>
          ` : `
            <img src="${esc(imgSrc)}" alt="${esc(item.image_alt_text || item.product_name || item.original_filename)}" loading="lazy">
          `}

          <label class="bds-card-check">
            <input type="checkbox" class="bds-item-check" value="${id}" ${isSelected ? 'checked' : ''} ${isPublished ? 'disabled' : ''}>
            <span>${isPublished ? 'Done' : (isSelected ? 'Selected' : 'Select')}</span>
          </label>

          <div class="bds-card-badges">
            ${typeBadge}
            ${statusBadge}
            ${isDup ? '<span class="bds-badge bds-badge-dup">Duplicate</span>' : ''}
          </div>
        </div>

        <div class="bds-card-body">
          <div style="display:flex; justify-content:space-between; align-items:center; gap:6px; font-size:11px; color:#6C5D57;">
            <span style="overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="${esc(item.original_filename)}">
              <strong>File:</strong> ${esc(item.original_filename)}
            </span>
            <span style="white-space:nowrap;">#${id}</span>
          </div>

          ${isDup && item.duplicate_reason ? `<div class="bds-note-box"><strong>Duplicate Notice:</strong> ${esc(item.duplicate_reason)}</div>` : ''}
          ${item.error_message ? `<div class="bds-err-box">${esc(item.error_message)}</div>` : ''}

          <!-- Section 1: Core Product Identity -->
          <div class="bds-section">
            <div class="bds-section-head">
              <span>1. Core Product Identity</span>
              ${!isPublished && !valCheck.valid ? `<span style="color:#B45309; font-weight:600; text-transform:none;">Needs: ${esc(valCheck.missing.slice(0, 2).join(', '))}${valCheck.missing.length > 2 ? '…' : ''}</span>` : ''}
            </div>
            <div>
              <label class="bds-lbl">Product Name *</label>
              <input type="text" class="bds-input ${!isPublished && (!item.product_name || isPlaceholderName(item.product_name)) ? 'is-missing' : ''}" data-field="product_name" value="${esc(item.product_name || '')}" placeholder="e.g. Royal Temple Gold Bridal Haram" ${dis}>
            </div>

            <div class="bds-row-2">
              <div>
                <label class="bds-lbl">Product Type (Division) *</label>
                <select class="bds-select ${!isPublished && pType === 'unassigned' ? 'is-missing' : ''}" data-field="product_type" ${dis}>
                  <option value="unassigned" ${pType === 'unassigned' ? 'selected' : ''}>-- Choose Division --</option>
                  <option value="original_gold" ${isOrig ? 'selected' : ''}>Real Gold (Made to Order)</option>
                  <option value="imitation_gold" ${isImit ? 'selected' : ''}>Imitation Jewellery (Online Store)</option>
                </select>
              </div>
              <div>
                <label class="bds-lbl">Category *</label>
                <select class="bds-select ${!isPublished && !item.category_id ? 'is-missing' : ''}" data-field="category_id" ${dis}>
                  ${buildCategoryOptionsHtml(item.category_id, pType)}
                </select>
              </div>
            </div>

            ${showCreateSuggested ? `
              <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; background:#FFFBEB; border:1px solid #FDE68A; padding:6px 8px; border-radius:4px; font-size:11px;">
                <span>Unmatched category: <strong>${esc(item.suggested_category_name)}</strong></span>
                <button type="button" class="btn-adm btn-adm-outline" data-create-cat="${id}" data-cat-name="${esc(item.suggested_category_name)}" style="padding:3px 8px; font-size:10px;">+ Create Category</button>
              </div>
            ` : ''}

            ${hasComplete ? `
              <div class="bds-row-2">
                <div>
                  <label class="bds-lbl">SKU (Optional — Auto if Blank)</label>
                  <input type="text" class="bds-input" data-field="sku" value="${esc(item.sku || '')}" placeholder="e.g. RM-OG-1042" ${dis}>
                </div>
                <div>
                  <label class="bds-lbl">Collection Tag</label>
                  <select class="bds-select" data-field="collection_tag" ${dis}>
                    ${['none','bridal','royal','festive','daily_wear','limited_edition','party_wear'].map((t) =>
                      `<option value="${t}" ${(item.collection_tag || 'none') === t ? 'selected' : ''}>${t === 'none' ? 'None' : t.replace('_', ' ').replace(/\b\w/g, (c) => c.toUpperCase())}</option>`
                    ).join('')}
                  </select>
                </div>
              </div>
            ` : ''}
          </div>

          <!-- Section 2: Division-Specific Pricing & Specifications -->
          ${isOrig ? `
            <div class="bds-section bds-section-gold">
              <div class="bds-section-head"><span>2. Real Gold Specifications (Made to Order · Price on Request)</span></div>
              <div class="bds-row-2">
                <div>
                  <label class="bds-lbl">Gold Purity</label>
                  <select class="bds-select" data-field="purity" ${dis}>
                    <option value="">Not Specified</option>
                    ${['24K','22K','18K','14K'].map((pu) => `<option value="${pu}" ${item.purity === pu ? 'selected' : ''}>${pu}</option>`).join('')}
                  </select>
                </div>
                <div>
                  <label class="bds-lbl">Approx. Weight Note</label>
                  <input type="text" class="bds-input" data-field="weight_text" value="${esc(item.weight_text || '')}" placeholder="e.g. 42.5g approx." ${dis}>
                </div>
              </div>
              ${hasComplete ? `
                <div class="bds-row-2">
                  <div>
                    <label class="bds-lbl">Gross Weight (g)</label>
                    <input type="number" step="0.001" min="0" class="bds-input" data-field="gross_weight_grams" value="${esc(item.gross_weight_grams ?? '')}" placeholder="Optional" ${dis}>
                  </div>
                  <div>
                    <label class="bds-lbl">Net Gold Weight (g)</label>
                    <input type="number" step="0.001" min="0" class="bds-input" data-field="net_gold_weight_grams" value="${esc(item.net_gold_weight_grams ?? '')}" placeholder="Optional" ${dis}>
                  </div>
                </div>
                <div class="bds-row-2">
                  <div>
                    <label class="bds-lbl">BIS Hallmark / HUID</label>
                    <input type="text" class="bds-input" data-field="hallmark_huid" value="${esc(item.hallmark_huid || '')}" placeholder="Optional" ${dis}>
                  </div>
                  <div>
                    <label class="bds-lbl">Certification Info</label>
                    <input type="text" class="bds-input" data-field="certification_info" value="${esc(item.certification_info || '')}" placeholder="e.g. BIS 916 Hallmarked" ${dis}>
                  </div>
                </div>
              ` : ''}
            </div>
          ` : isImit ? `
            <div class="bds-section bds-section-imit">
              <div class="bds-section-head"><span>2. Imitation Jewellery Pricing &amp; Inventory</span></div>
              <div class="bds-row-2">
                <div>
                  <label class="bds-lbl">Selling Price (₹) *</label>
                  <input type="number" step="0.01" min="1" class="bds-input ${!isPublished && !(Number(item.imitation_price) > 0) ? 'is-missing' : ''}" data-field="imitation_price" value="${esc(item.imitation_price ?? '')}" placeholder="e.g. 1450" ${dis}>
                </div>
                <div>
                  <label class="bds-lbl">Stock Quantity *</label>
                  <input type="number" step="1" min="0" class="bds-input" data-field="imitation_stock_qty" value="${esc(item.imitation_stock_qty ?? 5)}" ${dis}>
                </div>
              </div>
              ${hasComplete ? `
                <div class="bds-row-2">
                  <div>
                    <label class="bds-lbl">Compare-at MRP (₹)</label>
                    <input type="number" step="0.01" min="0" class="bds-input" data-field="imitation_compare_price" value="${esc(item.imitation_compare_price ?? '')}" placeholder="Optional" ${dis}>
                  </div>
                  <div>
                    <label class="bds-lbl">GST %</label>
                    <input type="number" step="0.01" min="0" max="28" class="bds-input" data-field="gst_percent" value="${esc(item.gst_percent ?? '3.00')}" ${dis}>
                  </div>
                </div>
                <div class="bds-row-2">
                  <div>
                    <label class="bds-lbl">Base Material</label>
                    <input type="text" class="bds-input" data-field="imitation_material" value="${esc(item.imitation_material || '')}" placeholder="e.g. Brass Alloy" ${dis}>
                  </div>
                  <div>
                    <label class="bds-lbl">Plating / Finish</label>
                    <input type="text" class="bds-input" data-field="plating_type" value="${esc(item.plating_type || '')}" placeholder="e.g. Matte Antique Gold" ${dis}>
                  </div>
                </div>
                <div class="bds-row-2">
                  <div>
                    <label class="bds-lbl">Colour / Stone Details</label>
                    <input type="text" class="bds-input" data-field="stone_details" value="${esc(item.stone_details || '')}" placeholder="e.g. Ruby Kemp &amp; Pearls" ${dis}>
                  </div>
                  <div>
                    <label class="bds-lbl">Size / Fit Info</label>
                    <input type="text" class="bds-input" data-field="size_info" value="${esc(item.size_info || '')}" placeholder="e.g. Adjustable / Free Size" ${dis}>
                  </div>
                </div>
              ` : ''}
            </div>
          ` : `
            <div class="bds-note-box">
              Choose <strong>Real Gold (Made to Order)</strong> or <strong>Imitation Jewellery (Online Store)</strong> above to unlock its specifications.
            </div>
          `}

          <!-- Section 3: Descriptions & SEO -->
          <details ${(!item.short_description && !isPublished) ? '' : ''}>
            <summary style="cursor:pointer; font-size:11px; font-weight:700; color:#4A0E1B; padding:4px 0;">
              3. Descriptions, Design Style, Keywords &amp; Image Alt Text
            </summary>
            <div style="display:grid; gap:8px; margin-top:8px;">
              <div class="bds-row-2">
                <div>
                  <label class="bds-lbl">Design Style</label>
                  <input type="text" class="bds-input" data-field="design_style" value="${esc(item.design_style || '')}" placeholder="e.g. South Indian Temple Nakshi" ${dis}>
                </div>
                <div>
                  <label class="bds-lbl">Search Keywords</label>
                  <input type="text" class="bds-input" data-field="keywords" value="${esc(item.keywords || '')}" placeholder="bridal, necklace, festive" ${dis}>
                </div>
              </div>
              <div>
                <label class="bds-lbl">Short Description</label>
                <input type="text" class="bds-input" data-field="short_description" value="${esc(item.short_description || '')}" placeholder="Concise 1-sentence showcase summary" ${dis}>
              </div>
              <div>
                <label class="bds-lbl">Full Product Description</label>
                <textarea class="bds-textarea" data-field="full_description" placeholder="Detailed craftsmanship, styling notes, and wearing occasion..." ${dis}>${esc(item.full_description || '')}</textarea>
              </div>
              ${hasAltText ? `
                <div>
                  <label class="bds-lbl">SEO Image Alt Text</label>
                  <input type="text" class="bds-input" data-field="image_alt_text" value="${esc(item.image_alt_text || '')}" placeholder="Descriptive alt text for search engines &amp; accessibility" ${dis}>
                </div>
              ` : ''}
            </div>
          </details>
        </div>

        <div class="bds-card-foot">
          ${isPublished ? `
            <span style="font-size:11px; color:#166534; font-weight:600;">
              ${item.import_status === 'published' ? 'Live in Store Catalogue' : 'Saved as Hidden Draft'}
            </span>
            <div style="display:flex; gap:6px; flex-wrap:wrap;">
              ${item.published_product_id ? `<a href="edit-product.php?id=${Number(item.published_product_id)}" class="btn-adm btn-adm-outline" style="padding:4px 9px; font-size:11px;">Edit Product</a>` : ''}
              ${item.published_slug && item.import_status === 'published' ? `<a href="../product.php?slug=${encodeURIComponent(item.published_slug)}" target="_blank" rel="noopener" class="btn-adm btn-adm-gold" style="padding:4px 9px; font-size:11px;">View Live</a>` : ''}
            </div>
          ` : `
            <div style="display:flex; gap:6px; flex-wrap:wrap;">
              <button type="button" class="btn-adm btn-adm-gold" data-save-item="${id}" style="padding:5px 10px; font-size:11px;">Save Card</button>
              <button type="button" class="btn-adm btn-adm-outline" data-reupload="${id}" style="padding:5px 9px; font-size:11px;" title="Replace this image">Replace Photo</button>
            </div>
            <button type="button" class="btn-adm btn-adm-outline" data-remove-item="${id}" style="padding:5px 9px; font-size:11px; color:#991B1B; border-color:#FECACA;">Remove</button>
          `}
        </div>
      </article>`;
    }).join('');

    syncSelectionUI();
  }

  function applyStatePayload(payload, preserveDirty) {
    state = {
      ...state,
      batch: payload.batch || state.batch,
      items: Array.isArray(payload.items) ? payload.items : state.items,
      categories: Array.isArray(payload.categories) ? payload.categories : state.categories,
      batches: Array.isArray(payload.batches) ? payload.batches : state.batches,
      has_alt_text_column: payload.has_alt_text_column !== undefined ? Boolean(payload.has_alt_text_column) : state.has_alt_text_column,
      has_complete_columns: payload.has_complete_columns !== undefined ? Boolean(payload.has_complete_columns) : state.has_complete_columns,
      upload_limits: payload.upload_limits || state.upload_limits,
    };
    if (state.batch && state.batch.id) {
      activeBatchId = Number(state.batch.id);
      app.dataset.batchId = String(activeBatchId);
    }
    if (!preserveDirty) dirtyCardIds.clear();
    renderCards();
  }

  async function loadBatch(batchId) {
    try {
      const data = await apiRequest('get_batch', 'batch_id=' + encodeURIComponent(batchId), true);
      selectedIds.clear();
      applyStatePayload(data);
    } catch (err) {
      showNotice('error', err.message || 'Failed to load batch.');
    }
  }

  function collectCardFormData(card, itemId) {
    const fd = new FormData();
    fd.append('batch_id', String(activeBatchId));
    fd.append('item_id', String(itemId));
    card.querySelectorAll('[data-field]').forEach((el) => {
      fd.append(el.dataset.field, el.value);
    });
    return fd;
  }

  async function saveSingleCard(itemId, silent) {
    const card = gridEl.querySelector(`.bds-card[data-item-id="${itemId}"]`);
    if (!card) return true;
    const fd = collectCardFormData(card, itemId);
    try {
      const data = await apiRequest('update_item', fd, false);
      dirtyCardIds.delete(itemId);
      // Preserve current selection across card edits!
      applyStatePayload(data, true);
      if (!silent) showNotice('ok', `Saved changes for design #${itemId}.`);
      return true;
    } catch (err) {
      if (!silent) showNotice('error', err.message || `Could not save design #${itemId}.`);
      return false;
    }
  }

  // Persist unsaved edits on any selected dirty cards before running bulk publish/draft
  async function flushDirtySelectedCards(ids) {
    for (const id of ids) {
      if (dirtyCardIds.has(id)) {
        const card = gridEl.querySelector(`.bds-card[data-item-id="${id}"]`);
        if (card) {
          const nameInput = card.querySelector('[data-field="product_name"]');
          if (nameInput && nameInput.value.trim() !== '') {
            await saveSingleCard(id, true);
          }
        }
      }
    }
  }

  function formatUploadFailures(list) {
    return (list || []).map((f) => {
      if (typeof f === 'string') return f;
      if (f && typeof f === 'object') {
        return f.filename ? `${f.filename}: ${f.error || 'Failed'}` : (f.error || 'Failed');
      }
      return String(f);
    });
  }

  function showMetaStatus(type, msg) {
    if (!metaStatusEl) return;
    if (!msg) {
      metaStatusEl.className = 'bds-toast';
      metaStatusEl.textContent = '';
      return;
    }
    metaStatusEl.className = 'bds-toast show ' + (type === 'error' ? 'bds-toast-err' : (type === 'warn' ? 'bds-toast-warn' : 'bds-toast-ok'));
    metaStatusEl.textContent = msg;
  }

  function setProgress(pct, text) {
    upProg.classList.add('show');
    const clamped = Math.max(0, Math.min(100, Math.round(pct)));
    upProgFill.style.width = clamped + '%';
    upProgPct.textContent = clamped + '%';
    if (text) upProgText.textContent = text;
  }

  function getSafeImageMaxBytes() {
    const limits = state.upload_limits || {};
    const serverMax = Number(limits.max_file_bytes || (3 * 1024 * 1024));
    return Math.max(300 * 1024, Math.min(2650 * 1024, Math.floor(serverMax * 0.88)));
  }

  async function canvasToJpegBlob(canvas, maxBytes) {
    let quality = 0.90;
    let blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
    while (blob && blob.size > maxBytes && quality > 0.45) {
      quality = Math.max(0.42, quality - 0.12);
      blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
    }
    if (blob && blob.size > maxBytes) {
      const ratio = Math.sqrt(maxBytes / blob.size) * 0.92;
      const small = document.createElement('canvas');
      small.width = Math.max(320, Math.floor(canvas.width * ratio));
      small.height = Math.max(320, Math.floor(canvas.height * ratio));
      const sctx = small.getContext('2d', { alpha: false });
      sctx.fillStyle = '#ffffff';
      sctx.fillRect(0, 0, small.width, small.height);
      sctx.drawImage(canvas, 0, 0, small.width, small.height);
      blob = await new Promise((resolve) => small.toBlob(resolve, 'image/jpeg', 0.82));
      small.width = 0;
      small.height = 0;
    }
    return blob;
  }

  let pdfJsPromise = null;
  function loadScriptOnce(src) {
    return new Promise((resolve, reject) => {
      const s = document.createElement('script');
      s.src = src;
      s.async = true;
      s.crossOrigin = 'anonymous';
      s.onload = () => resolve();
      s.onerror = () => reject(new Error('Failed to load ' + src));
      document.head.appendChild(s);
    });
  }

  async function ensurePdfJs() {
    if (window.pdfjsLib) return window.pdfjsLib;
    if (!pdfJsPromise) {
      pdfJsPromise = (async () => {
        const sources = [
          {
            lib: 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js',
            worker: 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js',
          },
          {
            lib: 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.min.js',
            worker: 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.worker.min.js',
          }
        ];
        let loadedSrc = null;
        for (const src of sources) {
          try {
            await loadScriptOnce(src.lib);
            if (window.pdfjsLib) {
              loadedSrc = src;
              break;
            }
          } catch (_) {
            // Try fallback CDN
          }
        }
        if (!window.pdfjsLib || !loadedSrc) {
          pdfJsPromise = null;
          throw new Error('Could not load browser PDF reader library. Please check internet connection or upload extracted JPG/PNG images.');
        }

        // Build same-origin Blob worker so cross-origin Worker errors never occur
        let workerReady = false;
        try {
          const wRes = await fetch(loadedSrc.worker, { mode: 'cors' });
          if (wRes.ok) {
            const wCode = await wRes.text();
            const blobUrl = URL.createObjectURL(new Blob([wCode], { type: 'application/javascript' }));
            window.pdfjsLib.GlobalWorkerOptions.workerSrc = blobUrl;
            workerReady = true;
          }
        } catch (_) {
          // Will fall back to main-thread PDF parsing if worker fetch is blocked
        }
        window.pdfjsLib.__rmWorkerReady = workerReady;
        return window.pdfjsLib;
      })();
    }
    return pdfJsPromise;
  }

  // Unlimited PDF catalogue uploader (no PDF file size or page count limit; renders page-by-page in browser)
  async function uploadPdfFiles(fileList) {
    const pdfFiles = Array.from(fileList || []).filter((f) => f && (/\.pdf$/i.test(f.name) || f.type === 'application/pdf'));
    if (pdfFiles.length === 0) return;

    setProgress(3, 'Preparing browser PDF reader...');
    let pdfjsLib;
    try {
      pdfjsLib = await ensurePdfJs();
    } catch (err) {
      upProg.classList.remove('show');
      showNotice('error', err.message || 'Could not initialize PDF reader.');
      return;
    }

    const limits = state.upload_limits || {};
    const maxChunkFiles = Math.max(1, Math.min(8, Number(limits.max_files_per_chunk || 4)));
    const maxChunkBytes = Math.max(1024 * 1024, Number(limits.max_chunk_bytes || (4 * 1024 * 1024)));
    const safeImgBytes  = getSafeImageMaxBytes();

    let totalAdded = 0;
    let totalDups  = 0;
    const allFailures = [];

    for (let fIdx = 0; fIdx < pdfFiles.length; fIdx++) {
      const pdfFile = pdfFiles[fIdx];
      const pdfStem = String(pdfFile.name || 'catalogue').replace(/\.pdf$/i, '').replace(/[^a-zA-Z0-9_\-]+/g, '-').replace(/^-+|-+$/g, '') || 'catalogue';
      const objUrl  = URL.createObjectURL(pdfFile);
      let pdfDoc    = null;

      try {
        setProgress(5, `Opening ${pdfFile.name} (no file size limit)...`);
        const docOpts = { url: objUrl };
        if (!pdfjsLib.__rmWorkerReady) {
          docOpts.disableWorker = true;
        }
        try {
          pdfDoc = await pdfjsLib.getDocument(docOpts).promise;
        } catch (workerErr) {
          if (!docOpts.disableWorker) {
            pdfDoc = await pdfjsLib.getDocument({ url: objUrl, disableWorker: true }).promise;
          } else {
            throw workerErr;
          }
        }

        const totalPages = pdfDoc.numPages || 0;
        if (totalPages === 0) {
          allFailures.push(`${pdfFile.name}: PDF has 0 readable pages.`);
          continue;
        }

        const padWidth = Math.max(3, String(totalPages).length);
        let chunk = [];
        let chunkBytes = 0;
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d', { alpha: false });

        const flushChunk = async (labelPage) => {
          if (chunk.length === 0) return;
          const fd = new FormData();
          fd.append('batch_id', String(activeBatchId));
          chunk.forEach((file) => fd.append('images[]', file, file.name));
          try {
            const data = await apiRequest('upload_images', fd, false);
            const s = data.chunk_summary || data.upload_summary || {};
            totalAdded += Number(s.added ?? s.added_count ?? 0);
            totalDups += Array.isArray(s.duplicates) ? s.duplicates.length : Number(s.duplicates || 0);
            formatUploadFailures(s.failures).forEach((msg) => allFailures.push(msg));
            applyStatePayload(data);
          } catch (err) {
            allFailures.push(`${pdfFile.name} (near page ${labelPage}): ${err.message || 'Upload failed'}`);
          }
          chunk = [];
          chunkBytes = 0;
        };

        for (let pageNum = 1; pageNum <= totalPages; pageNum++) {
          const pct = Math.round((pageNum / totalPages) * 90) + 5;
          setProgress(pct, `Extracting & uploading ${pdfFile.name}: page ${pageNum} of ${totalPages}...`);

          const page = await pdfDoc.getPage(pageNum);
          const baseVp = page.getViewport({ scale: 1 });
          const maxDim = Math.max(baseVp.width || 1, baseVp.height || 1);
          const renderScale = Math.min(2.2, Math.max(1.0, 1800 / maxDim));
          const viewport = page.getViewport({ scale: renderScale });

          canvas.width = Math.max(1, Math.round(viewport.width));
          canvas.height = Math.max(1, Math.round(viewport.height));
          ctx.fillStyle = '#ffffff';
          ctx.fillRect(0, 0, canvas.width, canvas.height);

          await page.render({ canvasContext: ctx, viewport }).promise;
          if (typeof page.cleanup === 'function') page.cleanup();

          const blob = await canvasToJpegBlob(canvas, safeImgBytes);
          if (!blob) {
            allFailures.push(`${pdfFile.name} page ${pageNum}: Could not render page image.`);
            continue;
          }

          const pageFileName = `${pdfStem}-page-${String(pageNum).padStart(padWidth, '0')}.jpg`;
          const pageFile = new File([blob], pageFileName, { type: 'image/jpeg' });

          if (chunk.length > 0 && (chunk.length >= maxChunkFiles || chunkBytes + pageFile.size > maxChunkBytes)) {
            await flushChunk(pageNum);
          }
          chunk.push(pageFile);
          chunkBytes += pageFile.size;
        }

        await flushChunk(totalPages);
        canvas.width = 0;
        canvas.height = 0;
      } catch (err) {
        allFailures.push(`${pdfFile.name}: ${err.message || 'Could not process PDF.'}`);
      } finally {
        if (pdfDoc && typeof pdfDoc.destroy === 'function') {
          try { await pdfDoc.destroy(); } catch (_) {}
        }
        URL.revokeObjectURL(objUrl);
      }
    }

    setProgress(100, 'PDF upload complete');
    setTimeout(() => upProg.classList.remove('show'), 900);

    const msg = `Uploaded ${totalAdded} PDF page image(s)` +
      (totalDups > 0 ? ` (${totalDups} flagged as duplicate)` : '') +
      (allFailures.length > 0 ? ` · ${allFailures.length} issue(s): ${allFailures.slice(0, 3).join('; ')}` : '. You can now apply sequential JSON data in Step 2.');
    showNotice(allFailures.length > 0 ? 'warn' : 'ok', msg);
  }

  // Dropzone & PDF picker
  document.getElementById('bdsPickPdfBtn').addEventListener('click', (e) => { e.stopPropagation(); pdfInput.click(); });
  dropzone.addEventListener('click', () => pdfInput.click());
  dropzone.addEventListener('dragover', (e) => { e.preventDefault(); dropzone.classList.add('drag-over'); });
  dropzone.addEventListener('dragleave', () => dropzone.classList.remove('drag-over'));
  dropzone.addEventListener('drop', async (e) => {
    e.preventDefault();
    dropzone.classList.remove('drag-over');
    const dropped = Array.from(e.dataTransfer?.files || []);
    if (dropped.length === 0) return;
    const pdfs = dropped.filter((f) => /\.pdf$/i.test(f.name) || f.type === 'application/pdf');
    if (pdfs.length === 0) {
      showNotice('warn', 'Please upload a PDF file (.pdf).');
      return;
    }
    await uploadPdfFiles(pdfs);
  });
  pdfInput.addEventListener('change', () => {
    if (pdfInput.files.length > 0) uploadPdfFiles(pdfInput.files);
    pdfInput.value = '';
  });

  // Sequential JSON Data Import
  jsonPasteInput.addEventListener('input', () => {
    if (jsonPasteInput.value.trim() !== '') {
      showMetaStatus('', '');
    }
  });

  document.getElementById('bdsClearJsonBtn').addEventListener('click', () => {
    jsonPasteInput.value = '';
    showMetaStatus('', '');
  });

  importMetaBtn.addEventListener('click', async () => {
    const jsonText = (jsonPasteInput.value || '').trim();
    if (!jsonText) {
      const warnMsg = 'Paste JSON data first.';
      showMetaStatus('warn', warnMsg);
      showNotice('warn', warnMsg);
      return;
    }

    const fd = new FormData();
    fd.append('batch_id', String(activeBatchId));
    fd.append('match_mode', document.getElementById('bdsMatchMode').value || 'auto');
    fd.append('metadata_json', jsonText);
    fd.append('json_payload', jsonText);

    const prevLabel = importMetaBtn.textContent;
    importMetaBtn.disabled = true;
    importMetaBtn.textContent = 'Applying JSON Data...';
    showMetaStatus('', '');

    try {
      const data = await apiRequest('import_metadata', fd, false);
      const s = data.import_summary || {};
      applyStatePayload(data);
      const hasWarn = (s.compat_warnings && s.compat_warnings.length > 0) || (Number(s.matched_count || 0) === 0);
      const msg = `JSON data applied to ${s.matched_count || 0} of ${s.total_rows || 0} row(s)` +
        (s.matched_by_seq ? ` (${s.matched_by_seq} sequential` + (s.matched_by_name ? `, ${s.matched_by_name} filename` : '') + `)` : '') +
        `.` +
        (s.unmatched_files && s.unmatched_files.length ? ` Unmatched: ${s.unmatched_files.slice(0, 3).join(', ')}.` : '') +
        (s.compat_warnings && s.compat_warnings.length ? ` Warning: ${s.compat_warnings[0]}` : '');
      showMetaStatus(hasWarn ? 'warn' : 'ok', msg);
      showNotice(hasWarn ? 'warn' : 'ok', msg);
    } catch (err) {
      const errMsg = err.message || 'JSON import failed.';
      showMetaStatus('error', errMsg);
      showNotice('error', errMsg);
    } finally {
      importMetaBtn.disabled = false;
      importMetaBtn.textContent = prevLabel;
    }
  });

  // Master Select All checkbox (toggles ALL currently visible eligible cards)
  selectAllCheckbox.addEventListener('change', () => {
    const visibleEligible = getFilteredItems().filter(isEligibleItem);
    if (selectAllCheckbox.checked) {
      visibleEligible.forEach((it) => selectedIds.add(Number(it.id)));
    } else {
      visibleEligible.forEach((it) => selectedIds.delete(Number(it.id)));
    }
    syncSelectionUI();
  });

  deselectAllBtn.addEventListener('click', () => {
    selectedIds.clear();
    syncSelectionUI();
  });

  // Search & Filter controls
  searchInput.addEventListener('input', renderCards);
  filterSelect.addEventListener('change', renderCards);

  // Batch switcher, New Batch, Delete Batch
  batchSelect.addEventListener('change', () => {
    const nextId = parseInt(batchSelect.value, 10);
    if (nextId > 0) loadBatch(nextId);
  });

  document.getElementById('bdsNewBatchBtn').addEventListener('click', async () => {
    try {
      const data = await apiRequest('create_batch', new FormData(), false);
      selectedIds.clear();
      applyStatePayload(data);
      showNotice('ok', `Created new batch ${data.batch?.batch_code || ''}.`);
    } catch (err) {
      showNotice('error', err.message || 'Could not create new batch.');
    }
  });

  const deleteBatchBtn = document.getElementById('bdsDeleteBatchBtn');
  if (deleteBatchBtn) {
    deleteBatchBtn.addEventListener('click', () => {
      const bCode = state.batch?.batch_code || ('#' + activeBatchId);
      openConfirmModal({
        title: `Delete / Clean Batch ${bCode}?`,
        body: 'This removes unstaged items and unreferenced temporary files in this batch. Already-published products and live catalog images are NEVER deleted.',
        confirmLabel: 'Delete / Clean Batch',
        onConfirm: async () => {
          try {
            const fd = new FormData();
            fd.append('batch_id', String(activeBatchId));
            const data = await apiRequest('delete_batch', fd, false);
            selectedIds.clear();
            applyStatePayload(data);
            const ds = data.delete_batch_summary || {};
            showNotice('ok', `Batch ${ds.batch_code || bCode} cleaned: ${ds.removed_unstaged || 0} unstaged item(s) removed, ${ds.retained_published || 0} published item(s) preserved.`);
          } catch (err) {
            showNotice('error', err.message || 'Batch deletion failed.');
          }
        }
      });
    });
  }

  // Bulk operations (Type, Category, Skip Duplicates, Remove)
  async function runBulkOp(operation, extraFields) {
    const ids = Array.from(selectedIds);
    if (operation !== 'skip_all_duplicates' && ids.length === 0) {
      showNotice('warn', 'Select at least one product card first.');
      return;
    }
    const fd = new FormData();
    fd.append('batch_id', String(activeBatchId));
    fd.append('operation', operation);
    ids.forEach((id) => fd.append('item_ids[]', String(id)));
    Object.entries(extraFields || {}).forEach(([k, v]) => fd.append(k, String(v)));
    try {
      const data = await apiRequest('bulk_update', fd, false);
      if (operation === 'remove') ids.forEach((id) => selectedIds.delete(id));
      applyStatePayload(data);
      showNotice('ok', `Updated ${operation === 'skip_all_duplicates' ? 'duplicate designs' : ids.length + ' selected design(s)'}.`);
    } catch (err) {
      showNotice('error', err.message || 'Bulk update failed.');
    }
  }

  document.getElementById('bdsBulkTypeBtn').addEventListener('click', () => {
    const val = bulkTypeSelect.value;
    if (!val) { showNotice('warn', 'Choose a Product Type to apply.'); return; }
    runBulkOp('set_product_type', { product_type: val });
  });

  document.getElementById('bdsBulkCatBtn').addEventListener('click', () => {
    const val = bulkCatSelect.value;
    if (!val) { showNotice('warn', 'Choose a Category to apply.'); return; }
    runBulkOp('set_category', { category_id: val });
  });

  document.getElementById('bdsSkipDupsBtn').addEventListener('click', () => runBulkOp('skip_all_duplicates'));

  document.getElementById('bdsBulkRemoveBtn').addEventListener('click', () => {
    const ids = Array.from(selectedIds);
    if (ids.length === 0) { showNotice('warn', 'Select at least one card to remove.'); return; }
    openConfirmModal({
      title: `Remove ${ids.length} Selected Design(s)?`,
      body: 'Selected unpublished cards will be removed from this staging batch. Live published products are never affected.',
      confirmLabel: 'Remove Selected',
      onConfirm: () => runBulkOp('remove')
    });
  });

  // Strict Pre-Publish Validation + Confirmation Summary Modal + Duplicate-Click Protection
  async function initiatePublishOrDraft(mode) {
    if (publishBusy) return;
    const ids = Array.from(selectedIds);
    if (ids.length === 0) {
      showNotice('warn', 'Select at least one product card first (or click Select All Products).');
      return;
    }

    // Flush any unsaved inline edits on selected cards first
    await flushDirtySelectedCards(ids);

    const byId = new Map((state.items || []).map((it) => [Number(it.id), it]));
    const validItems = [];
    const incompleteItems = [];

    ids.forEach((id) => {
      const it = byId.get(id);
      if (!it || !isEligibleItem(it)) return;
      const check = validateItemForMode(it, mode);
      if (check.valid) validItems.push({ id, item: it, name: check.itemName });
      else incompleteItems.push({ id, item: it, name: check.itemName, missing: check.missing });
    });

    const actionWord = mode === 'publish' ? 'publish' : 'save as draft';
    const actionLabel = mode === 'publish' ? 'Publish Live' : 'Save as Draft';

    if (validItems.length === 0) {
      const listHtml = `
        <div class="bds-modal-list">
          <strong>${incompleteItems.length} selected product(s) cannot be ${mode === 'publish' ? 'published' : 'saved as draft'} yet:</strong>
          <ul>
            ${incompleteItems.map((x) => `<li><strong>#${x.id} ${esc(x.name)}</strong> — Missing: ${esc(x.missing.join(', '))}</li>`).join('')}
          </ul>
        </div>`;
      openConfirmModal({
        title: `Complete Required Fields Before ${actionLabel}`,
        body: 'None of the currently selected products pass validation. Complete the missing fields listed below and try again.',
        extraHtml: listHtml,
        hideConfirm: true,
        cancelLabel: 'Back to Edit Cards',
      });
      return;
    }

    let summaryText = `You are about to ${actionWord} ${validItems.length} valid product(s).`;
    let extraHtml = '';
    if (incompleteItems.length > 0) {
      summaryText += ` ${incompleteItems.length} incomplete product(s) will be skipped and left untouched for editing.`;
      extraHtml = `
        <div class="bds-modal-list">
          <strong>Skipped Incomplete Products (${incompleteItems.length}):</strong>
          <ul>
            ${incompleteItems.map((x) => `<li><strong>#${x.id} ${esc(x.name)}</strong> — Missing: ${esc(x.missing.join(', '))}</li>`).join('')}
          </ul>
        </div>`;
    }

    openConfirmModal({
      title: mode === 'publish' ? 'Confirm Bulk Live Publish' : 'Confirm Save Selected as Draft',
      body: summaryText,
      extraHtml,
      confirmLabel: incompleteItems.length > 0
        ? `${actionLabel} (${validItems.length} Valid Only)`
        : `${actionLabel} (${validItems.length} Product${validItems.length === 1 ? '' : 's'})`,
      cancelLabel: incompleteItems.length > 0 ? 'Cancel & Fix Incomplete' : 'Cancel',
      onConfirm: async () => {
        if (publishBusy) return;
        publishBusy = true;
        publishBtn.disabled = true;
        saveDraftBtn.disabled = true;
        const prevPubText = publishBtn.textContent;
        const prevDrfText = saveDraftBtn.textContent;
        if (mode === 'publish') publishBtn.textContent = 'Publishing...';
        else saveDraftBtn.textContent = 'Saving Drafts...';

        try {
          const fd = new FormData();
          fd.append('batch_id', String(activeBatchId));
          fd.append('mode', mode);
          fd.append('skip_duplicates', '1');
          // Submit ONLY validated IDs so incomplete cards stay untouched and editable
          validItems.forEach((v) => fd.append('item_ids[]', String(v.id)));

          const data = await apiRequest('publish_items', fd, false);
          const ps = data.publish_summary || {};
          validItems.forEach((v) => selectedIds.delete(v.id));
          applyStatePayload(data);

          const okCount = mode === 'publish' ? (ps.published_count || 0) : (ps.draft_count || 0);
          const serverFailed = (ps.failures || []).length;
          const totalSkipped = incompleteItems.length + (ps.skipped_count || 0) + serverFailed;

          let msg = mode === 'publish'
            ? `Published ${okCount} product(s) live to your RatnaMahal catalogue.`
            : `Saved ${okCount} product(s) as hidden drafts in your catalogue.`;
          if (totalSkipped > 0) {
            msg += ` ${totalSkipped} incomplete or duplicate item(s) were skipped and remain editable.`;
          }
          showNotice((serverFailed > 0 || incompleteItems.length > 0) ? 'warn' : 'ok', msg);
        } catch (err) {
          showNotice('error', err.message || 'Bulk publish failed.');
        } finally {
          publishBusy = false;
          publishBtn.textContent = prevPubText;
          saveDraftBtn.textContent = prevDrfText;
          syncSelectionUI();
        }
      }
    });
  }

  publishBtn.addEventListener('click', () => initiatePublishOrDraft('publish'));
  saveDraftBtn.addEventListener('click', () => initiatePublishOrDraft('draft'));

  // Delegated card events (Selection, Editing, Save, Remove, Create Category, Re-Upload, Relink)
  gridEl.addEventListener('change', (e) => {
    const chk = e.target.closest('.bds-item-check');
    if (chk) {
      const id = Number(chk.value);
      if (chk.checked) selectedIds.add(id);
      else selectedIds.delete(id);
      syncSelectionUI();
      return;
    }

    const fieldEl = e.target.closest('[data-field]');
    if (fieldEl) {
      const card = fieldEl.closest('.bds-card[data-item-id]');
      if (!card) return;
      const id = Number(card.dataset.itemId);
      dirtyCardIds.add(id);
      // When switching product_type, save immediately so division-specific fields (Gold vs Imitation) & compatible categories render cleanly while preserving selection
      if (fieldEl.dataset.field === 'product_type') {
        const nameEl = card.querySelector('[data-field="product_name"]');
        if (nameEl && nameEl.value.trim() === '') nameEl.value = 'Untitled Jewellery Design';
        saveSingleCard(id, true);
      }
    }
  });

  gridEl.addEventListener('input', (e) => {
    const fieldEl = e.target.closest('[data-field]');
    if (!fieldEl) return;
    const card = fieldEl.closest('.bds-card[data-item-id]');
    if (card) dirtyCardIds.add(Number(card.dataset.itemId));
  });

  gridEl.addEventListener('click', async (e) => {
    const saveBtn = e.target.closest('[data-save-item]');
    if (saveBtn) {
      await saveSingleCard(Number(saveBtn.dataset.saveItem), false);
      return;
    }

    const remBtn = e.target.closest('[data-remove-item]');
    if (remBtn) {
      const id = Number(remBtn.dataset.removeItem);
      const fd = new FormData();
      fd.append('batch_id', String(activeBatchId));
      fd.append('operation', 'remove');
      fd.append('item_ids[]', String(id));
      try {
        const data = await apiRequest('bulk_update', fd, false);
        selectedIds.delete(id);
        dirtyCardIds.delete(id);
        applyStatePayload(data);
        showNotice('ok', `Removed staged design #${id}.`);
      } catch (err) {
        showNotice('error', err.message || 'Could not remove item.');
      }
      return;
    }

    const createCatBtn = e.target.closest('[data-create-cat]');
    if (createCatBtn) {
      const id = Number(createCatBtn.dataset.createCat);
      const catName = createCatBtn.dataset.catName || '';
      const card = createCatBtn.closest('.bds-card');
      const pType = card?.querySelector('[data-field="product_type"]')?.value || 'both';
      const dept = (pType === 'original_gold' || pType === 'imitation_gold') ? pType : 'both';
      const fd = new FormData();
      fd.append('batch_id', String(activeBatchId));
      fd.append('item_id', String(id));
      fd.append('category_name', catName);
      fd.append('department', dept);
      try {
        const data = await apiRequest('create_suggested_category', fd, false);
        applyStatePayload(data);
        showNotice('ok', `Created & assigned category "${catName}".`);
      } catch (err) {
        showNotice('error', err.message || 'Could not create category.');
      }
      return;
    }

    const reupBtn = e.target.closest('[data-reupload]');
    if (reupBtn) {
      reuploadTargetItemId = Number(reupBtn.dataset.reupload);
      reuploadInput.click();
      return;
    }

    const relinkBtn = e.target.closest('[data-relink]');
    if (relinkBtn) {
      openRelinkModal(Number(relinkBtn.dataset.relink));
    }
  });

  // Replacement image upload
  reuploadInput.addEventListener('change', async () => {
    if (!reuploadInput.files || reuploadInput.files.length === 0 || reuploadTargetItemId <= 0) return;
    const fd = new FormData();
    fd.append('batch_id', String(activeBatchId));
    fd.append('item_id', String(reuploadTargetItemId));
    fd.append('image', reuploadInput.files[0]);
    try {
      const data = await apiRequest('reupload_item_image', fd, false);
      applyStatePayload(data);
      showNotice('ok', `Replaced image for design #${reuploadTargetItemId}.`);
    } catch (err) {
      showNotice('error', err.message || 'Image replacement failed.');
    } finally {
      reuploadInput.value = '';
      reuploadTargetItemId = 0;
    }
  });

  // Storage Audit modal
  async function runStorageAudit() {
    auditModal.classList.add('open');
    auditBody.innerHTML = 'Checking staged items, catalog product images, and disk files...';
    try {
      const data = await apiRequest('consistency_audit', '', true);
      const a = data.audit || {};
      const missBulk = a.missing_bulk_items || [];
      const missProd = a.missing_product_images || [];
      const orphans  = a.orphaned_disk_files || [];
      auditBody.innerHTML = `
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(140px,1fr)); gap:8px; margin-bottom:14px;">
          <div class="bds-stat"><div class="bds-stat-num">${Number(a.bulk_total_checked || 0)}</div><div class="bds-stat-lbl">Staged Checked</div></div>
          <div class="bds-stat bds-stat-ok"><div class="bds-stat-num">${Number(a.bulk_valid_count || 0)}</div><div class="bds-stat-lbl">Staged Valid</div></div>
          <div class="bds-stat ${missBulk.length ? 'bds-stat-err' : 'bds-stat-ok'}"><div class="bds-stat-num">${missBulk.length}</div><div class="bds-stat-lbl">Staged Missing</div></div>
          <div class="bds-stat ${missProd.length ? 'bds-stat-err' : 'bds-stat-ok'}"><div class="bds-stat-num">${missProd.length}</div><div class="bds-stat-lbl">Catalog Missing</div></div>
          <div class="bds-stat"><div class="bds-stat-num">${orphans.length}</div><div class="bds-stat-lbl">Unlinked Disk Files</div></div>
        </div>
        ${missBulk.length > 0 ? `<div class="bds-err-box" style="margin-bottom:10px;"><strong>Missing Staged Files:</strong> ${missBulk.slice(0, 10).map((m) => `#${m.id} (${esc(m.stored_image_path)})`).join(', ')}</div>` : '<div class="bds-note-box" style="margin-bottom:10px;">All staged Bulk Design Studio images exist and are readable on server disk.</div>'}
        ${missProd.length > 0 ? `<div class="bds-err-box"><strong>Missing Catalog Files:</strong> ${missProd.slice(0, 10).map((m) => `${esc(m.product_name || 'Product')} (${esc(m.image_path)})`).join(', ')}</div>` : ''}
      `;
    } catch (err) {
      auditBody.innerHTML = `<div class="bds-err-box">${esc(err.message || 'Storage audit failed.')}</div>`;
    }
  }

  document.getElementById('bdsStorageAuditBtn').addEventListener('click', runStorageAudit);
  document.getElementById('bdsBannerAuditBtn').addEventListener('click', runStorageAudit);
  document.getElementById('bdsFilterMissingBtn').addEventListener('click', () => {
    filterSelect.value = 'missing_image';
    renderCards();
  });
  document.getElementById('bdsAuditClose').addEventListener('click', () => auditModal.classList.remove('open'));
  auditModal.addEventListener('click', (e) => { if (e.target === auditModal) auditModal.classList.remove('open'); });

  // Relink Existing Image Modal
  function renderRelinkCandidates() {
    const q = (relinkSearch.value || '').trim().toLowerCase();
    const list = relinkCandidates.filter((f) => !q || f.filename.toLowerCase().includes(q));
    if (list.length === 0) {
      relinkList.innerHTML = '<div style="grid-column:1/-1; color:#6C5D57; padding:16px; text-align:center;">No matching files found in uploads/products/.</div>';
      return;
    }
    relinkList.innerHTML = list.map((f) => `
      <div style="border:1px solid #EAE2D6; border-radius:6px; overflow:hidden; background:#fff; display:flex; flex-direction:column;">
        <img src="../${esc(f.path)}" alt="${esc(f.filename)}" style="width:100%; aspect-ratio:4/3; object-fit:cover;">
        <div style="padding:7px; font-size:11px; display:grid; gap:5px;">
          <div style="overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="${esc(f.filename)}">${esc(f.filename)}</div>
          <button type="button" class="btn-adm btn-adm-gold" data-pick-relink="${esc(f.path)}" style="padding:4px 6px; font-size:10px;">Link This File</button>
        </div>
      </div>
    `).join('');
  }

  async function openRelinkModal(itemId) {
    relinkTargetItemId = itemId;
    relinkDesc.textContent = `Choose an existing valid image inside uploads/products/ to link to staged design #${itemId}.`;
    relinkList.innerHTML = 'Loading available images...';
    relinkModal.classList.add('open');
    try {
      const data = await apiRequest('list_relink_candidates', '', true);
      relinkCandidates = data.files || [];
      renderRelinkCandidates();
    } catch (err) {
      relinkList.innerHTML = `<div class="bds-err-box">${esc(err.message || 'Could not load files.')}</div>`;
    }
  }

  relinkSearch.addEventListener('input', renderRelinkCandidates);
  relinkList.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-pick-relink]');
    if (!btn || relinkTargetItemId <= 0) return;
    const fd = new FormData();
    fd.append('batch_id', String(activeBatchId));
    fd.append('item_id', String(relinkTargetItemId));
    fd.append('target_path', btn.dataset.pickRelink);
    try {
      const data = await apiRequest('relink_item_image', fd, false);
      relinkModal.classList.remove('open');
      applyStatePayload(data);
      showNotice('ok', `Relinked design #${relinkTargetItemId} successfully.`);
    } catch (err) {
      showNotice('error', err.message || 'Relink failed.');
    }
  });
  document.getElementById('bdsRelinkClose').addEventListener('click', () => relinkModal.classList.remove('open'));
  relinkModal.addEventListener('click', (e) => { if (e.target === relinkModal) relinkModal.classList.remove('open'); });

  // Initial load
  loadBatch(activeBatchId);
})();
</script>

<?php endif; ?>
<?php require __DIR__ . '/includes/admin-footer.php'; ?>
