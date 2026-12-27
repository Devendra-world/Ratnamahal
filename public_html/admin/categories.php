<?php
require_once __DIR__ . '/includes/admin-auth.php';
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $act = $_POST['act'] ?? '';

    if ($act === 'add') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $dept = in_array($_POST['department'] ?? '', ['both', 'original_gold', 'imitation_gold'], true) ? (string) $_POST['department'] : 'both';
        if ($name === '') {
            setFlash('error', 'Category name is required.');
            header('Location: categories.php');
            exit;
        }
        $slug = slugify($name);
        $imgPath = 'assets/images/categories/gold-necklace.jpg';
        if (!empty($_FILES['image']['name']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = handleSecureImageUpload($_FILES['image'], 'categories');
            if ($up['ok']) {
                $imgPath = $up['path'];
            } else {
                setFlash('error', $up['error'] ?? 'Invalid category image upload.');
                header('Location: categories.php');
                exit;
            }
        }
        try {
            $pdo->prepare(
                'INSERT INTO categories (name, slug, department, description, image_path, display_order, is_visible) VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $name,
                $slug,
                $dept,
                trim((string) ($_POST['description'] ?? '')),
                $imgPath,
                (int) ($_POST['display_order'] ?? 0),
                isset($_POST['is_visible']) ? 1 : 0,
            ]);
            logAdminAction((int) $admin['id'], 'CATEGORY_ADD', "Added category {$name}");
            setFlash('success', 'Category added.');
        } catch (PDOException $e) {
            if (str_starts_with($imgPath, 'uploads/')) {
                deleteUnusedUploadedMediaFile($imgPath);
            }
            error_log('Category create failed: ' . $e->getMessage());
            setFlash('error', 'A category with this name or slug already exists.');
        }
    } elseif ($act === 'edit') {
        $cid  = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $dept = in_array($_POST['department'] ?? '', ['both', 'original_gold', 'imitation_gold'], true) ? (string) $_POST['department'] : 'both';
        $curStmt = $pdo->prepare('SELECT * FROM categories WHERE id = ? LIMIT 1');
        $curStmt->execute([$cid]);
        $cur = $curStmt->fetch();
        if (!$cur || $name === '') {
            setFlash('error', 'Valid category details are required.');
            header('Location: categories.php');
            exit;
        }
        $oldImg = (string) ($cur['image_path'] ?? '');
        $imgPath = $oldImg ?: 'assets/images/categories/gold-necklace.jpg';
        if (!empty($_FILES['image']['name']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = handleSecureImageUpload($_FILES['image'], 'categories');
            if ($up['ok']) {
                $imgPath = $up['path'];
            } else {
                setFlash('error', $up['error'] ?? 'Invalid category image upload.');
                header('Location: categories.php?edit=' . $cid);
                exit;
            }
        }
        try {
            $pdo->prepare(
                'UPDATE categories SET name = ?, department = ?, description = ?, image_path = ?, display_order = ?, is_visible = ? WHERE id = ?'
            )->execute([
                $name,
                $dept,
                trim((string) ($_POST['description'] ?? '')),
                $imgPath,
                (int) ($_POST['display_order'] ?? 0),
                isset($_POST['is_visible']) ? 1 : 0,
                $cid,
            ]);
            if ($imgPath !== $oldImg && $oldImg !== '') {
                deleteUnusedUploadedMediaFile($oldImg);
            }
            logAdminAction((int) $admin['id'], 'CATEGORY_EDIT', "Updated category #{$cid} ({$name})");
            setFlash('success', 'Category updated.');
        } catch (PDOException $e) {
            error_log('Category update failed: ' . $e->getMessage());
            setFlash('error', 'Unable to update category right now.');
        }
    } elseif ($act === 'toggle') {
        $cid = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE categories SET is_visible = 1 - is_visible WHERE id = ?')->execute([$cid]);
        setFlash('success', 'Category visibility updated.');
    } elseif ($act === 'delete') {
        if (!in_array($admin['role'], ['super_admin', 'manager'], true)) {
            renderFriendlyErrorPage(
                403,
                'Permission Required',
                'Only authorized store managers may delete categories.',
                'categories.php',
                'Back to Categories'
            );
        }
        $cid = (int) ($_POST['id'] ?? 0);
        try {
            $cStmt = $pdo->prepare('SELECT id, name, image_path FROM categories WHERE id = ? LIMIT 1');
            $cStmt->execute([$cid]);
            $cRow = $cStmt->fetch();
            if (!$cRow) {
                setFlash('warning', 'Category was already removed.');
                header('Location: categories.php');
                exit;
            }

            $prodCntStmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE category_id = ?');
            $prodCntStmt->execute([$cid]);
            $assignedProducts = (int) $prodCntStmt->fetchColumn();
            if ($assignedProducts > 0) {
                setFlash('error', "Cannot delete category \"{$cRow['name']}\" because {$assignedProducts} product(s) are still assigned to it. Reassign those products to another category first.");
                header('Location: categories.php');
                exit;
            }

            $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$cid]);
            if (!empty($cRow['image_path'])) {
                deleteUnusedUploadedMediaFile((string) $cRow['image_path']);
            }
            logAdminAction((int) $admin['id'], 'CATEGORY_DELETE', "Deleted empty category #{$cid} ({$cRow['name']})");
            setFlash('success', "Category \"{$cRow['name']}\" deleted.");
        } catch (Throwable $e) {
            error_log('Category delete failed: ' . $e->getMessage());
            setFlash('error', 'Cannot delete a category that still has products or references assigned.');
        }
    }
    header('Location: categories.php');
    exit;
}

$categories = $pdo->query(
    'SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
     FROM categories c ORDER BY c.display_order ASC, c.id ASC'
)->fetchAll();
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$editingCat = null;
foreach ($categories as $c) {
    if ((int) $c['id'] === $editId) {
        $editingCat = $c;
        break;
    }
}
$adminTitle = 'Category Management';
include __DIR__ . '/includes/admin-header.php';
?>
<div class="admin-panel">
  <h3 style="margin:0 0 14px;"><?= $editingCat ? 'Edit Category: ' . e($editingCat['name']) : 'Add Category' ?></h3>
  <form method="post" enctype="multipart/form-data" class="form-grid-2">
    <?= csrfField() ?>
    <input type="hidden" name="act" value="<?= $editingCat ? 'edit' : 'add' ?>">
    <?php if ($editingCat): ?>
      <input type="hidden" name="id" value="<?= (int) $editingCat['id'] ?>">
    <?php endif; ?>
    <input type="text" name="name" value="<?= e($editingCat['name'] ?? '') ?>" required placeholder="Category Name" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
    <select name="department" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
      <option value="both" <?= ($editingCat['department'] ?? '') === 'both' ? 'selected' : '' ?>>Both Departments</option>
      <option value="original_gold" <?= ($editingCat['department'] ?? '') === 'original_gold' ? 'selected' : '' ?>>Original Gold</option>
      <option value="imitation_gold" <?= ($editingCat['department'] ?? '') === 'imitation_gold' ? 'selected' : '' ?>>Imitation Gold</option>
    </select>
    <input type="number" name="display_order" value="<?= (int) ($editingCat['display_order'] ?? 10) ?>" placeholder="Display Order" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
    <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
    <input type="text" name="description" value="<?= e($editingCat['description'] ?? '') ?>" placeholder="Short description" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
    <label style="display:flex; align-items:center; gap:8px;"><input type="checkbox" name="is_visible" <?= ($editingCat['is_visible'] ?? 1) ? 'checked' : '' ?>> Visible on Storefront</label>
    <div style="display:flex; gap:8px;">
      <button type="submit" class="btn-adm btn-adm-primary"><?= $editingCat ? 'Save Category' : 'Create Category' ?></button>
      <?php if ($editingCat): ?>
        <a href="categories.php" class="btn-adm btn-adm-outline">Cancel</a>
      <?php endif; ?>
    </div>
  </form>
</div>

<div class="admin-panel">
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr><th>Image</th><th>Name</th><th>Department</th><th>Products</th><th>Order</th><th>Visible</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($categories as $c): ?>
          <tr>
            <td><img src="../<?= e($c['image_path'] ?: 'assets/images/categories/gold-necklace.jpg') ?>" alt="" style="width:48px; height:36px; object-fit:cover; border-radius:4px;"></td>
            <td><strong><?= e($c['name']) ?></strong><br><span style="font-size:11px; color:#6C5D57;"><?= e($c['slug']) ?></span></td>
            <td><?= e($c['department']) ?></td>
            <td><?= (int) ($c['product_count'] ?? 0) ?></td>
            <td><?= (int) $c['display_order'] ?></td>
            <td><?= (int) $c['is_visible'] ? 'Yes' : 'Hidden' ?></td>
            <td>
              <div class="admin-action-row">
                <a href="categories.php?edit=<?= (int) $c['id'] ?>" class="btn-adm btn-adm-outline btn-adm-sm">Edit</a>
                <form method="post" style="margin:0;"><?= csrfField() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button type="submit" class="btn-adm btn-adm-outline btn-adm-sm">Toggle</button></form>
                <form method="post" style="margin:0;" onsubmit="return confirm('Delete category <?= e($c['name']) ?> permanently?');"><?= csrfField() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button type="submit" class="btn-adm btn-adm-danger btn-adm-sm">Delete</button></form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
