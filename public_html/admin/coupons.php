<?php
$requiredRoles = ['super_admin', 'manager'];
require_once __DIR__ . '/includes/admin-auth.php';
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $act = (string) ($_POST['act'] ?? '');
    if ($act === 'add') {
        $code        = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $discType    = ($_POST['discount_type'] ?? 'percentage') === 'fixed' ? 'fixed' : 'percentage';
        $discountVal = (float) ($_POST['discount_value'] ?? 0);
        $appDept     = in_array($_POST['applicable_department'] ?? '', ['all', 'original_gold', 'imitation_gold'], true) ? (string) $_POST['applicable_department'] : 'all';
        $rawFrom     = trim((string) ($_POST['valid_from'] ?? ''));
        $rawUntil    = trim((string) ($_POST['valid_until'] ?? ''));
        $validFrom   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawFrom) ? $rawFrom : date('Y-m-d');
        $validUntil  = ($rawUntil !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawUntil)) ? $rawUntil : null;

        if ($code === '' || $discountVal <= 0 || ($discType === 'percentage' && $discountVal > 100)) {
            setFlash('error', 'Enter a valid coupon code and positive discount (max 100% for percentage coupons).');
            header('Location: coupons.php');
            exit;
        }
        if ($validUntil !== null && $validUntil < $validFrom) {
            setFlash('error', 'Expiry date must be on or after the start date.');
            header('Location: coupons.php');
            exit;
        }
        try {
            $pdo->prepare(
                'INSERT INTO coupons (code, description, discount_type, discount_value, min_order_amount, max_discount_amount, applicable_department, usage_limit, valid_from, valid_until, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
            )->execute([
                $code,
                trim((string) ($_POST['description'] ?? '')),
                $discType,
                $discountVal,
                max(0.0, (float) (($_POST['min_order_amount'] ?? '') !== '' ? $_POST['min_order_amount'] : 0)),
                ($_POST['max_discount_amount'] ?? '') !== '' ? max(0.0, (float) $_POST['max_discount_amount']) : null,
                $appDept,
                ($_POST['usage_limit'] ?? '') !== '' ? max(1, (int) $_POST['usage_limit']) : null,
                $validFrom,
                $validUntil,
            ]);
            logAdminAction((int) $admin['id'], 'COUPON_ADD', 'Created coupon ' . $code);
            setFlash('success', 'Coupon created.');
        } catch (PDOException $e) {
            error_log('Coupon create failed: ' . $e->getMessage());
            setFlash('error', 'This coupon code already exists or could not be saved.');
        }
    } elseif ($act === 'toggle') {
        $cid = (int) ($_POST['id'] ?? 0);
        if ($cid > 0) {
            $pdo->prepare('UPDATE coupons SET is_active = 1 - is_active WHERE id = ?')->execute([$cid]);
            logAdminAction((int) $admin['id'], 'COUPON_TOGGLE', "Toggled active status for coupon #{$cid}");
            setFlash('success', 'Coupon status updated.');
        }
    } elseif ($act === 'delete') {
        $cid = (int) ($_POST['id'] ?? 0);
        if ($cid > 0) {
            $cStmt = $pdo->prepare('SELECT id, code, used_count FROM coupons WHERE id = ? LIMIT 1');
            $cStmt->execute([$cid]);
            $cRow = $cStmt->fetch();
            if (!$cRow) {
                setFlash('warning', 'Coupon was already removed.');
            } else {
                $usageCount = 0;
                try {
                    $uStmt = $pdo->prepare('SELECT COUNT(*) FROM coupon_usage WHERE coupon_id = ?');
                    $uStmt->execute([$cid]);
                    $usageCount = (int) $uStmt->fetchColumn();
                } catch (Throwable $e) {
                    $usageCount = (int) ($cRow['used_count'] ?? 0);
                }

                if ($usageCount > 0 || (int) ($cRow['used_count'] ?? 0) > 0) {
                    // Preserve financial & order-discount history: deactivate instead of deleting
                    $pdo->prepare('UPDATE coupons SET is_active = 0 WHERE id = ?')->execute([$cid]);
                    logAdminAction((int) $admin['id'], 'COUPON_ARCHIVE', "Deactivated/archived used coupon {$cRow['code']} (#{$cid}; usage records preserved)");
                    setFlash('warning', "Coupon \"{$cRow['code']}\" has historical order usage and was deactivated (archived) instead of deleted to preserve order history.");
                } else {
                    $pdo->prepare('DELETE FROM coupons WHERE id = ?')->execute([$cid]);
                    logAdminAction((int) $admin['id'], 'COUPON_DELETE', "Deleted unused coupon {$cRow['code']} (#{$cid})");
                    setFlash('success', "Unused coupon \"{$cRow['code']}\" deleted permanently.");
                }
            }
        }
    }
    header('Location: coupons.php');
    exit;
}

$coupons = $pdo->query(
    'SELECT cp.*, (SELECT COUNT(*) FROM coupon_usage cu WHERE cu.coupon_id = cp.id) AS usage_rows
     FROM coupons cp ORDER BY cp.id DESC'
)->fetchAll();
$adminTitle = 'Coupon Management';
include __DIR__ . '/includes/admin-header.php';
?>
<div class="admin-panel">
  <h3 style="margin:0 0 14px;">Create Privilege Coupon</h3>
  <form method="post" class="form-grid-2">
    <?= csrfField() ?>
    <input type="hidden" name="act" value="add">
    <input type="text" name="code" required placeholder="Code (e.g. FESTIVE15)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
    <input type="text" name="description" placeholder="Description" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
    <select name="discount_type" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
      <option value="percentage">Percentage (%)</option>
      <option value="fixed">Fixed Amount (₹)</option>
    </select>
    <input type="number" step="0.01" name="discount_value" required placeholder="Discount Value" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
    <input type="number" step="0.01" name="min_order_amount" placeholder="Min Order (₹)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
    <input type="number" step="0.01" name="max_discount_amount" placeholder="Max Discount Cap (₹)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
    <select name="applicable_department" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
      <option value="all">Both Departments</option>
      <option value="original_gold">Original Gold Only</option>
      <option value="imitation_gold">Imitation Gold Only</option>
    </select>
    <input type="number" name="usage_limit" placeholder="Usage Limit (optional)" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
    <input type="date" name="valid_from" value="<?= date('Y-m-d') ?>" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
    <input type="date" name="valid_until" style="padding:9px; border:1px solid #ccc; border-radius:6px;">
    <div><button type="submit" class="btn-adm btn-adm-primary">Create Coupon</button></div>
  </form>
</div>

<div class="admin-panel">
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr><th>Code</th><th>Type / Value</th><th>Department</th><th>Used</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if (empty($coupons)): ?>
          <tr><td colspan="6" style="color:#6C5D57;">No privilege coupons created yet.</td></tr>
        <?php else: foreach ($coupons as $cp): ?>
          <?php $hasHistory = ((int) ($cp['usage_rows'] ?? 0) > 0 || (int) ($cp['used_count'] ?? 0) > 0); ?>
          <tr>
            <td><strong><?= e($cp['code']) ?></strong><br><span style="font-size:12px; color:#6C5D57;"><?= e($cp['description']) ?></span></td>
            <td><?= $cp['discount_type'] === 'percentage' ? e($cp['discount_value'] . '%') : e(formatINR($cp['discount_value'])) ?></td>
            <td><?= e($cp['applicable_department']) ?></td>
            <td><?= max((int) $cp['used_count'], (int) ($cp['usage_rows'] ?? 0)) ?></td>
            <td><?= (int) $cp['is_active'] ? 'Active' : 'Paused' ?></td>
            <td>
              <div class="admin-action-row">
                <form method="post" style="margin:0;"><?= csrfField() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= (int) $cp['id'] ?>"><button type="submit" class="btn-adm btn-adm-outline btn-adm-sm"><?= (int) $cp['is_active'] ? 'Pause' : 'Activate' ?></button></form>
                <form method="post" style="margin:0;" onsubmit="return confirm('<?= $hasHistory ? 'This coupon has order history and will be archived/deactivated to preserve records. Continue?' : 'Delete this unused coupon permanently?' ?>');">
                  <?= csrfField() ?>
                  <input type="hidden" name="act" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $cp['id'] ?>">
                  <button type="submit" class="btn-adm <?= $hasHistory ? 'btn-adm-danger-outline' : 'btn-adm-danger' ?> btn-adm-sm"><?= $hasHistory ? 'Archive' : 'Delete' ?></button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
