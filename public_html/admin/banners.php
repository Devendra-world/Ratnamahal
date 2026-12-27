<?php
require_once __DIR__ . '/includes/admin-auth.php';
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $act = (string) ($_POST['act'] ?? '');

    if ($act === 'add_banner') {
        $allowedPlacements = ['hero', 'promo_wedding', 'promo_festive', 'promo_limited', 'promo_offer'];
        $placement = trim((string) ($_POST['placement'] ?? 'promo_offer'));
        if (!in_array($placement, $allowedPlacements, true)) {
            $placement = 'promo_offer';
        }
        $title = trim((string) ($_POST['title'] ?? ''));
        if ($title === '') {
            setFlash('error', 'Banner headline is required.');
            header('Location: banners.php');
            exit;
        }
        $img = 'assets/images/banners/hero-royal.jpg';
        if (!empty($_FILES['image']['name']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = handleSecureImageUpload($_FILES['image'], 'banners');
            if ($up['ok']) {
                $img = $up['path'];
            } else {
                setFlash('error', $up['error'] ?? 'Banner image upload failed.');
                header('Location: banners.php');
                exit;
            }
        }
        $ctaUrl = trim((string) ($_POST['cta_url'] ?? 'shop.php'));
        if ($ctaUrl === '' || preg_match('/^\s*(javascript|data|vbscript):/i', $ctaUrl)) {
            $ctaUrl = 'shop.php';
        }
        $maxSort = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM banners')->fetchColumn();
        $pdo->prepare(
            'INSERT INTO banners (placement, kicker, title, subtitle, cta_label, cta_url, image_path, sort_order, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $placement,
            trim((string) ($_POST['kicker'] ?? '')),
            $title,
            trim((string) ($_POST['subtitle'] ?? '')),
            trim((string) ($_POST['cta_label'] ?? 'Explore Collection')),
            $ctaUrl,
            $img,
            $maxSort + 1,
            isset($_POST['is_active']) ? 1 : 0,
        ]);
        logAdminAction((int) $admin['id'], 'BANNER_ADD', "Created {$placement} banner \"{$title}\"");
        setFlash('success', 'New banner created.');
    } elseif ($act === 'update_banner') {
        $bid    = (int) ($_POST['id'] ?? 0);
        $oldImg = (string) ($_POST['existing_image'] ?? '');
        $img    = $oldImg;
        if (!empty($_FILES['image']['name']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = handleSecureImageUpload($_FILES['image'], 'banners');
            if ($up['ok']) {
                $img = $up['path'];
            } else {
                setFlash('error', $up['error'] ?? 'Banner image upload failed.');
                header('Location: banners.php');
                exit;
            }
        }
        $ctaUrl = trim((string) ($_POST['cta_url'] ?? ''));
        if (preg_match('/^\s*(javascript|data|vbscript):/i', $ctaUrl)) {
            $ctaUrl = 'shop.php';
        }
        $pdo->prepare('UPDATE banners SET kicker=?, title=?, subtitle=?, cta_label=?, cta_url=?, image_path=?, is_active=? WHERE id=?')->execute([
            trim((string) ($_POST['kicker'] ?? '')),
            trim((string) ($_POST['title'] ?? '')),
            trim((string) ($_POST['subtitle'] ?? '')),
            trim((string) ($_POST['cta_label'] ?? '')),
            $ctaUrl,
            $img,
            isset($_POST['is_active']) ? 1 : 0,
            $bid,
        ]);
        if ($img !== $oldImg && $oldImg !== '') {
            deleteUnusedUploadedMediaFile($oldImg);
        }
        logAdminAction((int) $admin['id'], 'BANNER_UPDATE', "Updated banner #{$bid}");
        setFlash('success', 'Banner updated.');
    } elseif ($act === 'delete_banner') {
        if (!in_array($admin['role'], ['super_admin', 'manager'], true)) {
            setFlash('error', 'Only Super Admins and Managers can delete homepage banners.');
            header('Location: banners.php');
            exit;
        }
        $bid = (int) ($_POST['id'] ?? 0);
        $bStmt = $pdo->prepare('SELECT id, placement, title, image_path FROM banners WHERE id = ? LIMIT 1');
        $bStmt->execute([$bid]);
        $bRow = $bStmt->fetch();
        if (!$bRow) {
            setFlash('warning', 'Banner was already removed.');
        } else {
            if ($bRow['placement'] === 'hero') {
                $heroCount = (int) $pdo->query("SELECT COUNT(*) FROM banners WHERE placement = 'hero'")->fetchColumn();
                if ($heroCount <= 1) {
                    setFlash('error', 'Cannot delete the sole homepage Hero banner. Add another hero banner or edit/deactivate this one instead.');
                    header('Location: banners.php');
                    exit;
                }
            }
            $pdo->prepare('DELETE FROM banners WHERE id = ?')->execute([$bid]);
            if (!empty($bRow['image_path'])) {
                deleteUnusedUploadedMediaFile((string) $bRow['image_path']);
            }
            logAdminAction((int) $admin['id'], 'BANNER_DELETE', "Deleted {$bRow['placement']} banner #{$bid} ({$bRow['title']})");
            setFlash('success', 'Banner deleted and unused uploaded image cleaned up.');
        }
    } elseif ($act === 'update_story') {
        $upsert = $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?');
        $storyTitle = trim((string) ($_POST['brand_story_title'] ?? ''));
        $storyBody  = trim((string) ($_POST['brand_story_body'] ?? ''));
        $upsert->execute(['brand_story_title', $storyTitle, $storyTitle]);
        $upsert->execute(['brand_story_body', $storyBody, $storyBody]);
        getSiteSettings(true);
        logAdminAction((int) $admin['id'], 'STORY_UPDATE', 'Updated homepage brand story');
        setFlash('success', 'Brand story updated.');
    } elseif ($act === 'add_testimonial') {
        $cName = trim((string) ($_POST['customer_name'] ?? ''));
        $pdo->prepare('INSERT INTO testimonials (customer_name, city, occasion, quote, rating, is_visible) VALUES (?, ?, ?, ?, 5, 1)')->execute([
            $cName,
            trim((string) ($_POST['city'] ?? '')),
            trim((string) ($_POST['occasion'] ?? '')),
            trim((string) ($_POST['quote'] ?? '')),
        ]);
        logAdminAction((int) $admin['id'], 'TESTIMONIAL_ADD', "Added testimonial from {$cName}");
        setFlash('success', 'Testimonial added.');
    } elseif ($act === 'delete_testimonial') {
        $tid = (int) ($_POST['id'] ?? 0);
        if ($tid > 0) {
            $pdo->prepare('DELETE FROM testimonials WHERE id = ?')->execute([$tid]);
            logAdminAction((int) $admin['id'], 'TESTIMONIAL_DELETE', "Deleted testimonial #{$tid}");
            setFlash('success', 'Testimonial deleted.');
        }
    }
    header('Location: banners.php');
    exit;
}

$banners = $pdo->query('SELECT * FROM banners ORDER BY sort_order ASC, id ASC')->fetchAll();
$heroBannerCount = 0;
foreach ($banners as $bn) {
    if ($bn['placement'] === 'hero') {
        $heroBannerCount++;
    }
}
$testimonials = $pdo->query('SELECT * FROM testimonials ORDER BY id DESC')->fetchAll();
$canDeleteBanner = in_array($admin['role'], ['super_admin', 'manager'], true);
$adminTitle = 'Homepage Banners, Story & Testimonials';
include __DIR__ . '/includes/admin-header.php';
?>
<div class="admin-panel">
  <h3 style="margin:0 0 14px;">Hero &amp; Promotional Banners</h3>
  <?php foreach ($banners as $b): ?>
    <?php $isOnlyHero = ($b['placement'] === 'hero' && $heroBannerCount <= 1); ?>
    <div style="border:1px solid #E5E0D8; border-radius:8px; padding:16px; margin-bottom:16px;">
      <form method="post" enctype="multipart/form-data" style="display:grid; gap:10px;">
        <?= csrfField() ?>
        <input type="hidden" name="act" value="update_banner">
        <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
        <input type="hidden" name="existing_image" value="<?= e($b['image_path']) ?>">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
          <strong>Placement: <?= e(ucwords(str_replace('_', ' ', (string) $b['placement']))) ?> (#<?= (int) $b['id'] ?>)</strong>
          <?php if (!empty($b['image_path'])): ?>
            <img src="../<?= e($b['image_path']) ?>" alt="" style="height:40px; width:72px; object-fit:cover; border-radius:4px; border:1px solid #E5E0D8;">
          <?php endif; ?>
        </div>
        <div class="form-grid-2">
          <input type="text" name="kicker" value="<?= e($b['kicker']) ?>" placeholder="Kicker" style="padding:8px; border:1px solid #ccc; border-radius:6px;">
          <input type="text" name="title" value="<?= e($b['title']) ?>" required placeholder="Headline" style="padding:8px; border:1px solid #ccc; border-radius:6px;">
          <input type="text" name="cta_label" value="<?= e($b['cta_label']) ?>" placeholder="CTA Label" style="padding:8px; border:1px solid #ccc; border-radius:6px;">
          <input type="text" name="cta_url" value="<?= e($b['cta_url']) ?>" placeholder="CTA Link" style="padding:8px; border:1px solid #ccc; border-radius:6px;">
        </div>
        <textarea name="subtitle" rows="2" style="padding:8px; border:1px solid #ccc; border-radius:6px;"><?= e($b['subtitle']) ?></textarea>
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
          <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
          <label><input type="checkbox" name="is_active" <?= $b['is_active'] ? 'checked' : '' ?>> Active</label>
          <button type="submit" class="btn-adm btn-adm-primary">Save Banner</button>
        </div>
      </form>
      <?php if ($canDeleteBanner && !$isOnlyHero): ?>
        <form method="post" style="margin-top:10px; padding-top:10px; border-top:1px dashed #E5E0D8; text-align:right;" onsubmit="return confirm('Delete this banner permanently? Its unused uploaded image will also be removed.');">
          <?= csrfField() ?>
          <input type="hidden" name="act" value="delete_banner">
          <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
          <button type="submit" class="btn-adm btn-adm-danger-outline btn-adm-sm">Delete Banner</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>

  <details style="border:1px dashed #C89B3C; border-radius:8px; padding:12px 14px; background:#FAF7F2;">
    <summary style="cursor:pointer; font-weight:700; color:#4A0E1B;">+ Add New Promotional or Hero Banner</summary>
    <form method="post" enctype="multipart/form-data" class="form-grid-2" style="margin-top:14px;">
      <?= csrfField() ?>
      <input type="hidden" name="act" value="add_banner">
      <select name="placement" style="padding:8px; border:1px solid #ccc; border-radius:6px; background:#fff;">
        <option value="promo_wedding">Promotional Banner — Wedding / Bridal</option>
        <option value="promo_festive">Promotional Banner — Festive / Collection</option>
        <option value="promo_limited">Promotional Banner — Limited Edition</option>
        <option value="promo_offer">Promotional Banner — Special Offer</option>
        <option value="hero">Hero Banner (Homepage Top)</option>
      </select>
      <input type="text" name="kicker" placeholder="Kicker (e.g. Festive Edit)" style="padding:8px; border:1px solid #ccc; border-radius:6px;">
      <input type="text" name="title" required placeholder="Banner Headline" style="padding:8px; border:1px solid #ccc; border-radius:6px;">
      <input type="text" name="cta_label" value="Explore Collection" placeholder="CTA Button Text" style="padding:8px; border:1px solid #ccc; border-radius:6px;">
      <input type="text" name="cta_url" value="shop.php" placeholder="CTA Link (e.g. shop.php)" style="padding:8px; border:1px solid #ccc; border-radius:6px;">
      <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
      <textarea name="subtitle" rows="2" placeholder="Banner subtitle..." style="grid-column:1 / -1; padding:8px; border:1px solid #ccc; border-radius:6px;"></textarea>
      <label style="display:flex; align-items:center; gap:8px;"><input type="checkbox" name="is_active" checked> Active on Homepage</label>
      <div><button type="submit" class="btn-adm btn-adm-gold">Create Banner</button></div>
    </form>
  </details>
</div>

<div class="admin-panel">
  <h3 style="margin:0 0 12px;">Brand Story Section</h3>
  <form method="post" style="display:grid; gap:10px;">
    <?= csrfField() ?>
    <input type="hidden" name="act" value="update_story">
    <input type="text" name="brand_story_title" value="<?= e(getSetting('brand_story_title')) ?>" required style="padding:9px; border:1px solid #ccc; border-radius:6px;">
    <textarea name="brand_story_body" rows="3" required style="padding:9px; border:1px solid #ccc; border-radius:6px;"><?= e(getSetting('brand_story_body')) ?></textarea>
    <div><button type="submit" class="btn-adm btn-adm-primary">Save Brand Story</button></div>
  </form>
</div>

<div class="admin-panel">
  <h3 style="margin:0 0 12px;">Customer Testimonials</h3>
  <form method="post" class="form-grid-2" style="margin-bottom:18px;">
    <?= csrfField() ?>
    <input type="hidden" name="act" value="add_testimonial">
    <input type="text" name="customer_name" required placeholder="Customer Name" style="padding:8px; border:1px solid #ccc; border-radius:6px;">
    <input type="text" name="city" required placeholder="City" style="padding:8px; border:1px solid #ccc; border-radius:6px;">
    <input type="text" name="occasion" required placeholder="Occasion / Collection" style="padding:8px; border:1px solid #ccc; border-radius:6px;">
    <input type="text" name="quote" required placeholder="Testimonial Quote" style="padding:8px; border:1px solid #ccc; border-radius:6px;">
    <div><button type="submit" class="btn-adm btn-adm-gold">Add Testimonial</button></div>
  </form>
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr><th>Customer</th><th>Occasion</th><th>Quote</th><th>Action</th></tr></thead>
      <tbody>
        <?php if (empty($testimonials)): ?>
          <tr><td colspan="4" style="color:#6C5D57;">No customer testimonials added yet.</td></tr>
        <?php else: foreach ($testimonials as $t): ?>
          <tr>
            <td><?= e($t['customer_name']) ?> (<?= e($t['city']) ?>)</td>
            <td><?= e($t['occasion']) ?></td>
            <td><?= e($t['quote']) ?></td>
            <td>
              <form method="post" style="margin:0;" onsubmit="return confirm('Delete this testimonial permanently?');">
                <?= csrfField() ?>
                <input type="hidden" name="act" value="delete_testimonial">
                <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                <button type="submit" class="btn-adm btn-adm-danger btn-adm-sm">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
