<?php
require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/../includes/promo-banners.php';

$pdo = getDB();
$tableReady = hasPromotionalBannersTable();

$presetCategories = getPromotionalBannerCategories();
$bannerTypes      = getPromotionalBannerTypes();
$displayPositions = getPromotionalBannerPositions();
$themeStyles      = getPromotionalBannerThemes();
$canDeleteBanner  = in_array($admin['role'] ?? '', ['super_admin', 'manager'], true);

$parseDateTimeInput = static function (string $raw): ?string {
    $v = trim($raw);
    if ($v === '') {
        return null;
    }
    $v = str_replace('T', ' ', $v);
    $ts = strtotime($v);
    return $ts !== false ? date('Y-m-d H:i:s', $ts) : null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tableReady) {
    requireValidCsrf();
    $act = (string) ($_POST['act'] ?? '');

    if ($act === 'save_promo_banner') {
        $editId   = (int) ($_POST['id'] ?? 0);
        $title    = trim((string) ($_POST['title'] ?? ''));
        $subtitle = trim((string) ($_POST['subtitle'] ?? ''));
        $desc     = trim((string) ($_POST['description'] ?? ''));
        $imgAlt   = trim((string) ($_POST['image_alt'] ?? ''));
        $ctaText  = trim((string) ($_POST['cta_text'] ?? ''));
        $ctaUrl   = sanitizePromotionalBannerUrl((string) ($_POST['cta_url'] ?? ''));

        $catChoice = trim((string) ($_POST['banner_category'] ?? 'New Offers'));
        $customCat = trim((string) ($_POST['custom_category'] ?? ''));
        $category  = ($catChoice === 'Custom Campaign' && $customCat !== '')
            ? mb_substr($customCat, 0, 80)
            : mb_substr($catChoice !== '' ? $catChoice : 'New Offers', 0, 80);

        $bannerType = (string) ($_POST['banner_type'] ?? 'featured_strip');
        if (!array_key_exists($bannerType, $bannerTypes)) {
            $bannerType = 'featured_strip';
        }
        $displayPos = (string) ($_POST['display_position'] ?? 'homepage_top');
        if (!array_key_exists($displayPos, $displayPositions)) {
            $displayPos = 'homepage_top';
        }
        $themeStyle = (string) ($_POST['theme_style'] ?? 'royal_gold');
        if (!array_key_exists($themeStyle, $themeStyles)) {
            $themeStyle = 'royal_gold';
        }

        $startDt  = $parseDateTimeInput((string) ($_POST['start_datetime'] ?? ''));
        $endDt    = $parseDateTimeInput((string) ($_POST['end_datetime'] ?? ''));
        $priority = max(1, min(999, (int) ($_POST['display_priority'] ?? 10)));
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($title === '') {
            setFlash('error', 'Banner title is required.');
            header('Location: promotional-banners.php' . ($editId > 0 ? '?edit=' . $editId : ''));
            exit;
        }
        if ($startDt !== null && $endDt !== null && strtotime($endDt) < strtotime($startDt)) {
            setFlash('error', 'End date/time must be after Start date/time.');
            header('Location: promotional-banners.php' . ($editId > 0 ? '?edit=' . $editId : ''));
            exit;
        }

        $existingRow = null;
        if ($editId > 0) {
            $st = $pdo->prepare('SELECT * FROM promotional_banners WHERE id = ? LIMIT 1');
            $st->execute([$editId]);
            $existingRow = $st->fetch() ?: null;
            if (!$existingRow) {
                setFlash('error', 'Requested promotional banner was not found.');
                header('Location: promotional-banners.php');
                exit;
            }
        }

        $desktopImg = $existingRow['desktop_image'] ?? 'assets/images/banners/hero-royal-bride.jpg';
        $mobileImg  = $existingRow['mobile_image'] ?? null;

        if (!empty($_FILES['desktop_image']['name']) && ($_FILES['desktop_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = handleSecureImageUpload($_FILES['desktop_image'], 'banners');
            if (!$up['ok']) {
                setFlash('error', 'Desktop image upload failed: ' . ($up['error'] ?? 'Invalid image'));
                header('Location: promotional-banners.php' . ($editId > 0 ? '?edit=' . $editId : ''));
                exit;
            }
            $desktopImg = $up['path'];
        }

        if (!empty($_FILES['mobile_image']['name']) && ($_FILES['mobile_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upMob = handleSecureImageUpload($_FILES['mobile_image'], 'banners');
            if (!$upMob['ok']) {
                setFlash('error', 'Mobile image upload failed: ' . ($upMob['error'] ?? 'Invalid image'));
                header('Location: promotional-banners.php' . ($editId > 0 ? '?edit=' . $editId : ''));
                exit;
            }
            $mobileImg = $upMob['path'];
        } elseif (!empty($_POST['clear_mobile_image'])) {
            $mobileImg = null;
        }

        if ($editId > 0) {
            $pdo->prepare(
                'UPDATE promotional_banners
                 SET title = ?, subtitle = ?, description = ?, desktop_image = ?, mobile_image = ?, image_alt = ?,
                     cta_text = ?, cta_url = ?, banner_category = ?, banner_type = ?, display_position = ?,
                     theme_style = ?, start_datetime = ?, end_datetime = ?, is_active = ?, display_priority = ?
                 WHERE id = ?'
            )->execute([
                $title,
                $subtitle !== '' ? $subtitle : null,
                $desc !== '' ? $desc : null,
                $desktopImg,
                $mobileImg,
                $imgAlt !== '' ? $imgAlt : null,
                $ctaText !== '' ? $ctaText : null,
                $ctaUrl !== '' ? $ctaUrl : null,
                $category,
                $bannerType,
                $displayPos,
                $themeStyle,
                $startDt,
                $endDt,
                $isActive,
                $priority,
                $editId,
            ]);
            invalidatePromoBannersCache();
            logAdminAction((int) $admin['id'], 'PROMO_BANNER_UPDATE', "Updated promotional banner #{$editId} (\"{$title}\")");
            setFlash('success', 'Promotional banner updated and storefront cache refreshed.');
        } else {
            $pdo->prepare(
                'INSERT INTO promotional_banners
                 (title, subtitle, description, desktop_image, mobile_image, image_alt,
                  cta_text, cta_url, banner_category, banner_type, display_position,
                  theme_style, start_datetime, end_datetime, is_active, is_archived, display_priority, created_by_admin_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)'
            )->execute([
                $title,
                $subtitle !== '' ? $subtitle : null,
                $desc !== '' ? $desc : null,
                $desktopImg,
                $mobileImg,
                $imgAlt !== '' ? $imgAlt : null,
                $ctaText !== '' ? $ctaText : null,
                $ctaUrl !== '' ? $ctaUrl : null,
                $category,
                $bannerType,
                $displayPos,
                $themeStyle,
                $startDt,
                $endDt,
                $isActive,
                $priority,
                (int) $admin['id'],
            ]);
            $newId = (int) $pdo->lastInsertId();
            invalidatePromoBannersCache();
            logAdminAction((int) $admin['id'], 'PROMO_BANNER_ADD', "Created promotional banner #{$newId} (\"{$title}\" · {$category})");
            setFlash('success', 'New promotional banner created.');
        }
    } elseif ($act === 'toggle_active') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare('UPDATE promotional_banners SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?')->execute([$id]);
            invalidatePromoBannersCache();
            logAdminAction((int) $admin['id'], 'PROMO_BANNER_TOGGLE', "Toggled active state for promotional banner #{$id}");
            setFlash('success', 'Banner visibility updated.');
        }
    } elseif ($act === 'toggle_archive') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare('UPDATE promotional_banners SET is_archived = IF(is_archived = 1, 0, 1), is_active = IF(is_archived = 0, 0, is_active) WHERE id = ?')->execute([$id]);
            invalidatePromoBannersCache();
            logAdminAction((int) $admin['id'], 'PROMO_BANNER_ARCHIVE', "Toggled archive status for promotional banner #{$id}");
            setFlash('success', 'Banner archive status updated. Uploaded files were preserved.');
        }
    } elseif ($act === 'delete_permanent') {
        if (!$canDeleteBanner) {
            setFlash('error', 'Only Super Admins and Managers can permanently delete promotional banners.');
            header('Location: promotional-banners.php');
            exit;
        }
        $id = (int) ($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT id, title, desktop_image, mobile_image FROM promotional_banners WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $row = $st->fetch();
        if ($row) {
            $pdo->prepare('DELETE FROM promotional_banners WHERE id = ?')->execute([$id]);
            if (!empty($row['desktop_image'])) {
                deleteUnusedUploadedMediaFile((string) $row['desktop_image']);
            }
            if (!empty($row['mobile_image'])) {
                deleteUnusedUploadedMediaFile((string) $row['mobile_image']);
            }
            invalidatePromoBannersCache();
            logAdminAction((int) $admin['id'], 'PROMO_BANNER_DELETE', "Permanently deleted promotional banner #{$id} ({$row['title']})");
            setFlash('success', 'Promotional banner deleted permanently and unused uploaded images cleaned up.');
        }
    }

    header('Location: promotional-banners.php');
    exit;
}

$statusFilter = (string) ($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'live', 'scheduled', 'expired', 'inactive', 'archived'], true)) {
    $statusFilter = 'all';
}

$editId  = (int) ($_GET['edit'] ?? 0);
$editRow = null;
$allBanners = [];
$counts = ['all' => 0, 'live' => 0, 'scheduled' => 0, 'expired' => 0, 'inactive' => 0, 'archived' => 0];
$filteredBanners = [];

if ($tableReady) {
    $allBanners = $pdo->query('SELECT * FROM promotional_banners ORDER BY is_archived ASC, display_priority ASC, id DESC')->fetchAll();
    $nowTs = time();
    foreach ($allBanners as $b) {
        $st = getPromotionalBannerRuntimeStatus($b, $nowTs);
        $b['_runtime_status'] = $st;
        $counts['all']++;
        if (isset($counts[$st])) {
            $counts[$st]++;
        }
        if ($statusFilter === 'all' || $statusFilter === $st) {
            $filteredBanners[] = $b;
        }
        if ($editId > 0 && (int) $b['id'] === $editId) {
            $editRow = $b;
        }
    }
}

$formatDtLocal = static function (?string $dt): string {
    if (!$dt) {
        return '';
    }
    $ts = strtotime($dt);
    return $ts !== false ? date('Y-m-d\TH:i', $ts) : '';
};

$editCat = (string) ($editRow['banner_category'] ?? 'New Offers');
$isCustomEditCat = ($editRow !== null && !in_array($editCat, $presetCategories, true));

$adminTitle = 'Promotional Banners';
include __DIR__ . '/includes/admin-header.php';
?>

<?php if (!$tableReady): ?>
  <div class="admin-panel" style="background:#FFFBEB; border-color:#FDE68A;">
    <h3 style="margin:0 0 8px; color:#92400E;">Database Migration Required: Promotional Banners Table</h3>
    <p style="margin:0; font-size:14px; color:#78350F; line-height:1.6;">
      Import <code>database/migration-zip21-promotional-banners.sql</code> in phpMyAdmin to enable scheduled luxury promotional banners.
      This additive migration never modifies or deletes any existing store data.
    </p>
  </div>
<?php else: ?>

<div class="admin-panel">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:16px;">
    <div>
      <h3 style="margin:0; font-size:18px; color:#4A0E1B;">
        <?= $editRow ? ('Edit Promotional Banner #' . (int) $editRow['id']) : 'Create Luxury Promotional Banner' ?>
      </h3>
      <div style="font-size:12px; color:#6C5D57; margin-top:3px;">
        Schedule festive, bridal, gift hamper, or new-offer campaigns with separate desktop &amp; mobile imagery and live preview.
      </div>
    </div>
    <?php if ($editRow): ?>
      <a href="promotional-banners.php" class="btn-adm btn-adm-outline">+ Create New Banner Instead</a>
    <?php endif; ?>
  </div>

  <!-- Live Luxury Preview Before Publishing -->
  <div id="pbLivePreviewBox" style="margin-bottom:20px; border-radius:10px; overflow:hidden; position:relative; min-height:210px; background:#231410; color:#FFFDF9; border:1px solid #C89B3C;">
    <img id="pbPrevImg" src="../<?= e($editRow['desktop_image'] ?? 'assets/images/banners/hero-royal-bride.jpg') ?>" alt="Preview" style="position:absolute; inset:0; width:100%; height:100%; object-fit:cover; opacity:0.52;">
    <div id="pbPrevOverlay" style="position:relative; z-index:2; padding:26px 28px; max-width:640px; background:linear-gradient(90deg, rgba(26,18,14,0.88) 0%, rgba(26,18,14,0.58) 70%, rgba(26,18,14,0.12) 100%); min-height:210px; display:flex; flex-direction:column; justify-content:center; gap:8px;">
      <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
        <span style="font-size:10px; letter-spacing:0.18em; text-transform:uppercase; padding:3px 9px; border:1px solid rgba(226,192,120,0.6); border-radius:3px; color:#F2D494; font-weight:700;">LIVE PREVIEW</span>
        <span id="pbPrevCat" style="font-size:11px; letter-spacing:0.16em; text-transform:uppercase; color:#E2C078; font-weight:700;"><?= e($editCat) ?></span>
      </div>
      <div id="pbPrevTitle" style="font-family:'Cormorant Garamond',Georgia,serif; font-size:30px; line-height:1.15; font-weight:700; color:#FFFDF9;">
        <?= e($editRow['title'] ?? 'Your Luxury Jewellery Campaign Headline') ?>
      </div>
      <div id="pbPrevSubtitle" style="font-size:15px; color:#F2D494; font-weight:500;">
        <?= e($editRow['subtitle'] ?? 'Optional refined subtitle for festive, bridal, or gift hamper highlights.') ?>
      </div>
      <div id="pbPrevDesc" style="font-size:13px; color:rgba(255,250,242,0.85); line-height:1.55;">
        <?= e($editRow['description'] ?? 'Optional editorial note displayed clearly outside the image for accessibility and search clarity.') ?>
      </div>
      <div id="pbPrevCtaWrap" style="margin-top:6px;">
        <span id="pbPrevCta" style="display:inline-block; background:linear-gradient(135deg,#C89B3C,#E2C078); color:#231410; padding:9px 18px; border-radius:4px; font-size:12px; font-weight:700; letter-spacing:0.08em; text-transform:uppercase;">
          <?= e($editRow['cta_text'] ?? 'Explore Collection') ?>
        </span>
      </div>
    </div>
  </div>

  <form method="post" enctype="multipart/form-data" id="pbAdminForm" style="display:grid; gap:14px;">
    <?= csrfField() ?>
    <input type="hidden" name="act" value="save_promo_banner">
    <input type="hidden" name="id" value="<?= (int) ($editRow['id'] ?? 0) ?>">

    <div class="form-grid-2">
      <div>
        <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">Banner Title *</label>
        <input type="text" name="title" id="pbInputTitle" required maxlength="200" value="<?= e($editRow['title'] ?? '') ?>" placeholder="e.g. The Royal Wedding Trousseau Showcase" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
      <div>
        <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">Subtitle (Optional)</label>
        <input type="text" name="subtitle" id="pbInputSubtitle" maxlength="260" value="<?= e($editRow['subtitle'] ?? '') ?>" placeholder="e.g. Made-to-Order Bridal Gold & Curated Imitation Sets" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
    </div>

    <div>
      <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">Description (Optional — Crawl-Friendly Text Shown Outside Image)</label>
      <textarea name="description" id="pbInputDesc" rows="2" placeholder="Describe the campaign, occasion, or collection highlights without fabricating discounts..." style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;"><?= e($editRow['description'] ?? '') ?></textarea>
    </div>

    <div class="form-grid-2">
      <div>
        <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">Campaign Category</label>
        <select name="banner_category" id="pbInputCategory" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px; background:#fff;">
          <?php foreach ($presetCategories as $catName): ?>
            <?php $sel = ($isCustomEditCat && $catName === 'Custom Campaign') || (!$isCustomEditCat && $editCat === $catName); ?>
            <option value="<?= e($catName) ?>" <?= $sel ? 'selected' : '' ?>><?= e($catName) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div id="pbCustomCatWrap" style="<?= $isCustomEditCat || $editCat === 'Custom Campaign' ? '' : 'display:none;' ?>">
        <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">Custom Campaign Category Name</label>
        <input type="text" name="custom_category" id="pbInputCustomCat" maxlength="80" value="<?= e($isCustomEditCat ? $editCat : '') ?>" placeholder="e.g. Akshaya Tritiya Edit" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
    </div>

    <div class="form-grid-2">
      <div>
        <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">Banner Layout Type</label>
        <select name="banner_type" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px; background:#fff;">
          <?php foreach ($bannerTypes as $k => $lbl): ?>
            <option value="<?= e($k) ?>" <?= ($editRow['banner_type'] ?? 'featured_strip') === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">Display Position</label>
        <select name="display_position" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px; background:#fff;">
          <?php foreach ($displayPositions as $k => $lbl): ?>
            <option value="<?= e($k) ?>" <?= ($editRow['display_position'] ?? 'homepage_top') === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="form-grid-2">
      <div>
        <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">Luxury Theme Palette</label>
        <select name="theme_style" id="pbInputTheme" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px; background:#fff;">
          <?php foreach ($themeStyles as $k => $lbl): ?>
            <option value="<?= e($k) ?>" <?= ($editRow['theme_style'] ?? 'royal_gold') === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">Display Priority (1 = Shown First)</label>
        <input type="number" name="display_priority" min="1" max="999" value="<?= (int) ($editRow['display_priority'] ?? 10) ?>" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
    </div>

    <div class="form-grid-2">
      <div>
        <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">CTA Button Text (Optional)</label>
        <input type="text" name="cta_text" id="pbInputCtaText" maxlength="80" value="<?= e($editRow['cta_text'] ?? '') ?>" placeholder="e.g. Explore Bridal Collection" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
      <div>
        <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">CTA Destination URL (Optional)</label>
        <input type="text" name="cta_url" maxlength="255" value="<?= e($editRow['cta_url'] ?? '') ?>" placeholder="e.g. category.php?slug=bridal-jewellery or shop.php?department=imitation_gold" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
    </div>

    <div class="form-grid-2">
      <div>
        <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">Desktop Image (JPG, PNG, WebP — Recommended 1600&times;680)</label>
        <input type="file" name="desktop_image" id="pbInputDesktopImg" accept="image/jpeg,image/png,image/webp" style="width:100%;">
        <?php if (!empty($editRow['desktop_image'])): ?>
          <div style="font-size:11px; color:#6C5D57; margin-top:4px;">Current: <code><?= e($editRow['desktop_image']) ?></code></div>
        <?php endif; ?>
      </div>
      <div>
        <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">Mobile Image (Optional — Recommended 900&times;900 or 900&times;1100)</label>
        <input type="file" name="mobile_image" accept="image/jpeg,image/png,image/webp" style="width:100%;">
        <?php if (!empty($editRow['mobile_image'])): ?>
          <div style="font-size:11px; color:#6C5D57; margin-top:4px; display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
            <span>Current: <code><?= e($editRow['mobile_image']) ?></code></span>
            <label><input type="checkbox" name="clear_mobile_image" value="1"> Revert to desktop image</label>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div>
      <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">Descriptive Image Alt Text (SEO &amp; Accessibility)</label>
      <input type="text" name="image_alt" maxlength="255" value="<?= e($editRow['image_alt'] ?? '') ?>" placeholder="e.g. RATNAMAHAL Bridal Gold Choker and Kemp Jewellery Showcase" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
    </div>

    <div class="form-grid-2">
      <div>
        <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">Schedule Start Date &amp; Time (Optional — Empty = Immediate)</label>
        <input type="datetime-local" name="start_datetime" value="<?= e($formatDtLocal($editRow['start_datetime'] ?? null)) ?>" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
      <div>
        <label style="display:block; font-size:12px; font-weight:700; margin-bottom:5px;">Schedule End Date &amp; Time (Optional — Empty = No Auto-Expiry)</label>
        <input type="datetime-local" name="end_datetime" value="<?= e($formatDtLocal($editRow['end_datetime'] ?? null)) ?>" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
      </div>
    </div>

    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; padding-top:8px; border-top:1px solid #EAE2D6;">
      <label style="display:inline-flex; align-items:center; gap:8px; font-weight:600; font-size:14px;">
        <input type="checkbox" name="is_active" <?= ($editRow === null || !empty($editRow['is_active'])) ? 'checked' : '' ?>>
        Active (eligible to display during scheduled window)
      </label>
      <div style="display:flex; gap:10px; flex-wrap:wrap;">
        <?php if ($editRow): ?>
          <a href="promotional-banners.php" class="btn-adm btn-adm-outline">Cancel</a>
        <?php endif; ?>
        <button type="submit" class="btn-adm btn-adm-gold"><?= $editRow ? 'Save Campaign Changes' : 'Publish / Schedule Banner' ?></button>
      </div>
    </div>
  </form>
</div>

<!-- Filter Tabs & Campaign List -->
<div class="admin-panel">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
    <h3 style="margin:0; font-size:17px;">Manage Promotional Campaigns</h3>
    <div style="display:flex; gap:6px; flex-wrap:wrap;">
      <?php
      $tabs = [
          'all'       => 'All',
          'live'      => 'Live Now',
          'scheduled' => 'Scheduled',
          'expired'   => 'Expired',
          'inactive'  => 'Inactive',
          'archived'  => 'Archived',
      ];
      foreach ($tabs as $tKey => $tLabel):
          $isAct = ($statusFilter === $tKey);
      ?>
        <a href="promotional-banners.php?status=<?= e($tKey) ?>" class="btn-adm btn-adm-sm <?= $isAct ? 'btn-adm-primary' : 'btn-adm-outline' ?>">
          <?= e($tLabel) ?> (<?= (int) $counts[$tKey] ?>)
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Preview</th>
          <th>Campaign &amp; Category</th>
          <th>Position &amp; Theme</th>
          <th>Schedule Window</th>
          <th>Status</th>
          <th>Priority</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($filteredBanners)): ?>
          <tr>
            <td colspan="7" style="color:#6C5D57; padding:22px; text-align:center;">
              No promotional banners in this view. Create your first luxury campaign above.
            </td>
          </tr>
        <?php else: foreach ($filteredBanners as $b): ?>
          <?php
            $st = $b['_runtime_status'];
            $badgeStyle = match ($st) {
                'live'      => 'background:#ECFDF5; color:#065F46; border:1px solid #A7F3D0;',
                'scheduled' => 'background:#EFF6FF; color:#1E40AF; border:1px solid #BFDBFE;',
                'expired'   => 'background:#FEF2F2; color:#991B1B; border:1px solid #FECACA;',
                'archived'  => 'background:#F3F4F6; color:#374151; border:1px solid #D1D5DB;',
                default     => 'background:#FFFBEB; color:#92400E; border:1px solid #FDE68A;',
            };
          ?>
          <tr>
            <td>
              <img src="../<?= e($b['desktop_image']) ?>" alt="" style="width:76px; height:44px; object-fit:cover; border-radius:4px; border:1px solid #E5E0D8;">
            </td>
            <td>
              <strong><?= e($b['title']) ?></strong>
              <div style="font-size:12px; color:#6C5D57; margin-top:2px;">
                <?= e($b['banner_category']) ?>
                <?php if (!empty($b['cta_text'])): ?>
                  &middot; CTA: <em><?= e($b['cta_text']) ?></em>
                <?php endif; ?>
              </div>
            </td>
            <td style="font-size:12px;">
              <div><?= e($displayPositions[$b['display_position']] ?? $b['display_position']) ?></div>
              <div style="color:#6C5D57;"><?= e($themeStyles[$b['theme_style']] ?? $b['theme_style']) ?></div>
            </td>
            <td style="font-size:12px; color:#4A3E39;">
              <div>Start: <?= $b['start_datetime'] ? e(date('d M Y, H:i', strtotime($b['start_datetime']))) : 'Immediate' ?></div>
              <div>End: <?= $b['end_datetime'] ? e(date('d M Y, H:i', strtotime($b['end_datetime']))) : 'No expiry' ?></div>
            </td>
            <td>
              <span style="display:inline-block; padding:3px 8px; border-radius:4px; font-size:11px; font-weight:700; text-transform:uppercase; <?= $badgeStyle ?>">
                <?= e($st) ?>
              </span>
            </td>
            <td style="font-weight:700;"><?= (int) $b['display_priority'] ?></td>
            <td>
              <div style="display:flex; gap:6px; flex-wrap:wrap;">
                <a href="promotional-banners.php?edit=<?= (int) $b['id'] ?>" class="btn-adm btn-adm-outline btn-adm-sm">Edit</a>
                <?php if (empty($b['is_archived'])): ?>
                  <form method="post" style="margin:0;">
                    <?= csrfField() ?>
                    <input type="hidden" name="act" value="toggle_active">
                    <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                    <button type="submit" class="btn-adm btn-adm-outline btn-adm-sm"><?= !empty($b['is_active']) ? 'Pause' : 'Activate' ?></button>
                  </form>
                <?php endif; ?>
                <form method="post" style="margin:0;">
                  <?= csrfField() ?>
                  <input type="hidden" name="act" value="toggle_archive">
                  <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                  <button type="submit" class="btn-adm btn-adm-outline btn-adm-sm"><?= !empty($b['is_archived']) ? 'Restore' : 'Archive' ?></button>
                </form>
                <?php if ($canDeleteBanner): ?>
                  <form method="post" style="margin:0;" onsubmit="return confirm('Permanently delete this promotional banner and clean up unused uploaded images?');">
                    <?= csrfField() ?>
                    <input type="hidden" name="act" value="delete_permanent">
                    <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                    <button type="submit" class="btn-adm btn-adm-danger-outline btn-adm-sm">Delete</button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
(function() {
  const catSel = document.getElementById('pbInputCategory');
  const customWrap = document.getElementById('pbCustomCatWrap');
  const customInp = document.getElementById('pbInputCustomCat');
  const titleInp = document.getElementById('pbInputTitle');
  const subInp = document.getElementById('pbInputSubtitle');
  const descInp = document.getElementById('pbInputDesc');
  const ctaInp = document.getElementById('pbInputCtaText');
  const themeSel = document.getElementById('pbInputTheme');
  const imgInp = document.getElementById('pbInputDesktopImg');

  const prevCat = document.getElementById('pbPrevCat');
  const prevTitle = document.getElementById('pbPrevTitle');
  const prevSub = document.getElementById('pbPrevSubtitle');
  const prevDesc = document.getElementById('pbPrevDesc');
  const prevCta = document.getElementById('pbPrevCta');
  const prevCtaWrap = document.getElementById('pbPrevCtaWrap');
  const prevOverlay = document.getElementById('pbPrevOverlay');
  const prevImg = document.getElementById('pbPrevImg');

  const themeOverlays = {
    royal_gold: 'linear-gradient(90deg, rgba(26,18,14,0.90) 0%, rgba(44,24,16,0.62) 68%, rgba(26,18,14,0.16) 100%)',
    bridal_crimson: 'linear-gradient(90deg, rgba(74,14,27,0.92) 0%, rgba(58,12,22,0.65) 68%, rgba(30,8,12,0.18) 100%)',
    festive_amber: 'linear-gradient(90deg, rgba(58,34,12,0.90) 0%, rgba(82,48,16,0.62) 68%, rgba(36,20,8,0.16) 100%)',
    gift_champagne: 'linear-gradient(90deg, rgba(38,28,22,0.90) 0%, rgba(64,46,32,0.62) 68%, rgba(38,28,22,0.18) 100%)',
    obsidian_luxury: 'linear-gradient(90deg, rgba(16,12,10,0.94) 0%, rgba(26,20,18,0.70) 68%, rgba(16,12,10,0.22) 100%)'
  };

  function syncPreview() {
    if (catSel && customWrap) {
      const isCustom = catSel.value === 'Custom Campaign';
      customWrap.style.display = isCustom ? '' : 'none';
      if (prevCat) {
        prevCat.textContent = (isCustom && customInp && customInp.value.trim()) ? customInp.value.trim() : catSel.value;
      }
    }
    if (prevTitle && titleInp) prevTitle.textContent = titleInp.value.trim() || 'Your Luxury Jewellery Campaign Headline';
    if (prevSub && subInp) {
      const sv = subInp.value.trim();
      prevSub.textContent = sv;
      prevSub.style.display = sv ? '' : 'none';
    }
    if (prevDesc && descInp) {
      const dv = descInp.value.trim();
      prevDesc.textContent = dv;
      prevDesc.style.display = dv ? '' : 'none';
    }
    if (prevCta && prevCtaWrap && ctaInp) {
      const cv = ctaInp.value.trim();
      prevCta.textContent = cv;
      prevCtaWrap.style.display = cv ? '' : 'none';
    }
    if (prevOverlay && themeSel && themeOverlays[themeSel.value]) {
      prevOverlay.style.background = themeOverlays[themeSel.value];
    }
  }

  [catSel, customInp, titleInp, subInp, descInp, ctaInp, themeSel].forEach((el) => {
    if (el) el.addEventListener('input', syncPreview);
    if (el) el.addEventListener('change', syncPreview);
  });

  if (imgInp && prevImg) {
    imgInp.addEventListener('change', () => {
      const file = imgInp.files && imgInp.files[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = (e) => { if (e.target && e.target.result) prevImg.src = e.target.result; };
      reader.readAsDataURL(file);
    });
  }
  syncPreview();
})();
</script>
<?php endif; ?>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
