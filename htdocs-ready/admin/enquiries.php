<?php
declare(strict_types=1);

$requiredRoles = ['super_admin', 'manager'];
require_once __DIR__ . '/includes/admin-auth.php';
$pdo = getDB();

$allowedStatuses = ['new', 'contacted', 'quoted', 'confirmed', 'completed', 'closed'];
$tableReady = true;

try {
    $pdo->query('SELECT 1 FROM design_enquiries LIMIT 1');
} catch (Throwable $e) {
    $tableReady = false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tableReady) {
    requireValidCsrf();
    $act = (string) ($_POST['act'] ?? '');
    $enqId = (int) ($_POST['enquiry_id'] ?? 0);

    if ($act === 'update_enquiry' && $enqId > 0) {
        $newStatus = (string) ($_POST['status'] ?? 'new');
        $adminNotes = mb_substr(trim((string) ($_POST['admin_notes'] ?? '')), 0, 2000);
        if (!in_array($newStatus, $allowedStatuses, true)) {
            $newStatus = 'new';
        }
        $upd = $pdo->prepare('UPDATE design_enquiries SET status = ?, admin_notes = ? WHERE id = ?');
        $upd->execute([$newStatus, $adminNotes !== '' ? $adminNotes : null, $enqId]);
        logAdminAction((int) $admin['id'], 'ENQUIRY_UPDATE', "Updated gold enquiry #{$enqId} status to {$newStatus}");
        setFlash('success', 'Enquiry status and notes updated.');
    } elseif ($act === 'delete_enquiry' && $enqId > 0) {
        if ($admin['role'] !== 'super_admin') {
            setFlash('error', 'Only Super Admin accounts can permanently delete enquiries.');
        } else {
            $pdo->prepare('DELETE FROM design_enquiries WHERE id = ?')->execute([$enqId]);
            logAdminAction((int) $admin['id'], 'ENQUIRY_DELETE', "Deleted gold enquiry #{$enqId}");
            setFlash('success', 'Enquiry deleted.');
        }
    }

    $redirFilter = in_array($_POST['return_status'] ?? '', $allowedStatuses, true)
        ? '?status=' . urlencode((string) $_POST['return_status'])
        : '';
    header('Location: enquiries.php' . $redirFilter);
    exit;
}

$statusFilter = in_array($_GET['status'] ?? '', $allowedStatuses, true) ? (string) $_GET['status'] : '';
$enquiries = [];
$counts = array_fill_keys($allowedStatuses, 0);
$totalAll = 0;

$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$filteredTotal = 0;
$totalPages = 1;

if ($tableReady) {
    foreach ($pdo->query('SELECT status, COUNT(*) AS cnt FROM design_enquiries GROUP BY status')->fetchAll() as $row) {
        $st = (string) $row['status'];
        if (isset($counts[$st])) {
            $counts[$st] = (int) $row['cnt'];
        }
        $totalAll += (int) $row['cnt'];
    }

    $filteredTotal = $statusFilter !== '' ? (int) ($counts[$statusFilter] ?? 0) : $totalAll;
    $totalPages = max(1, (int) ceil($filteredTotal / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $sql = 'SELECT e.*, p.slug AS product_slug,
            (SELECT image_path FROM product_images pi WHERE pi.product_id = e.product_id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS product_image
            FROM design_enquiries e
            LEFT JOIN products p ON p.id = e.product_id';
    $params = [];
    if ($statusFilter !== '') {
        $sql .= ' WHERE e.status = ?';
        $params[] = $statusFilter;
    }
    $sql .= ' ORDER BY e.id DESC LIMIT ? OFFSET ?';
    $stmt = $pdo->prepare($sql);
    $pos = 1;
    foreach ($params as $pv) {
        $stmt->bindValue($pos++, $pv);
    }
    $stmt->bindValue($pos++, $perPage, PDO::PARAM_INT);
    $stmt->bindValue($pos++, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $enquiries = $stmt->fetchAll();
}

$statusColors = [
    'new'       => ['#FEF3C7', '#92400E'],
    'contacted' => ['#DBEAFE', '#1E40AF'],
    'quoted'    => ['#F3E8FF', '#6B21A8'],
    'confirmed' => ['#D1FAE5', '#065F46'],
    'completed' => ['#ECFDF5', '#047857'],
    'closed'    => ['#F3F4F6', '#374151'],
];

$adminTitle = 'Made-to-Order Gold Enquiries';
include __DIR__ . '/includes/admin-header.php';
?>
<?php if (!$tableReady): ?>
  <div class="admin-panel" style="border-left:4px solid #991B1B;">
    <h3 style="margin:0 0 8px; color:#991B1B;">Database Migration Required</h3>
    <p style="margin:0; font-size:14px; color:#4A3E39;">
      The <code>design_enquiries</code> table has not been installed yet. Import <code>database/migration-made-to-order-bulk-studio.sql</code> in phpMyAdmin to activate Made-to-Order Gold Quote Enquiries.
    </p>
  </div>
<?php else: ?>
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:20px;">
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <a href="enquiries.php" class="btn-adm <?= $statusFilter === '' ? 'btn-adm-primary' : 'btn-adm-outline' ?>">All (<?= $totalAll ?>)</a>
      <?php foreach ($allowedStatuses as $st): ?>
        <a href="enquiries.php?status=<?= urlencode($st) ?>" class="btn-adm <?= $statusFilter === $st ? 'btn-adm-primary' : 'btn-adm-outline' ?>">
          <?= e(ucfirst($st)) ?> (<?= (int) $counts[$st] ?>)
        </a>
      <?php endforeach; ?>
    </div>
    <a href="gold-rates.php" class="btn-adm btn-adm-gold">Internal Gold Rates</a>
  </div>

  <?php if (empty($enquiries)): ?>
    <div class="admin-panel" style="text-align:center; padding:36px;">
      <h3 style="margin:0 0 8px;">No Gold Design Enquiries Found</h3>
      <p style="margin:0; color:#6C5D57; font-size:14px;">Customer quote requests submitted on Made-to-Order Real Gold product pages will appear here.</p>
    </div>
  <?php else: ?>
    <div style="display:grid; gap:16px;">
      <?php foreach ($enquiries as $enq): ?>
        <?php $badge = $statusColors[$enq['status']] ?? ['#F3F4F6', '#374151']; ?>
        <div class="admin-panel" style="margin-bottom:0;">
          <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:14px; border-bottom:1px solid #EFE7DC; padding-bottom:14px; margin-bottom:14px;">
            <div style="display:flex; gap:14px; align-items:center;">
              <img src="../<?= e($enq['product_image'] ?: 'assets/images/products/gold-necklace.jpg') ?>" alt="" style="width:68px; height:54px; object-fit:cover; border-radius:6px; border:1px solid #E5C883;">
              <div>
                <div style="font-size:12px; color:#6C5D57; font-family:monospace;">
                  <?= e($enq['enquiry_number']) ?> · <?= e(date('d M Y, h:i A', strtotime($enq['created_at']))) ?>
                </div>
                <div style="font-size:16px; font-weight:700; color:#231410; margin:2px 0;">
                  <?= e($enq['product_name_snapshot']) ?>
                  <?php if (!empty($enq['sku_snapshot'])): ?>
                    <span style="font-size:12px; font-weight:500; color:#6C5D57;">(<?= e($enq['sku_snapshot']) ?>)</span>
                  <?php endif; ?>
                </div>
                <div style="font-size:12px;">
                  <?php if (!empty($enq['product_slug'])): ?>
                    <a href="../product.php?slug=<?= urlencode($enq['product_slug']) ?>" target="_blank" rel="noopener" style="color:#4A0E1B;">View Design Page</a>
                  <?php endif; ?>
                  <?php if (!empty($enq['product_id'])): ?>
                    · <a href="edit-product.php?id=<?= (int) $enq['product_id'] ?>" style="color:#8B651A;">Edit Design</a>
                  <?php endif; ?>
                </div>
              </div>
            </div>
            <span style="padding:4px 12px; border-radius:4px; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.06em; background:<?= e($badge[0]) ?>; color:<?= e($badge[1]) ?>;">
              <?= e($enq['status']) ?>
            </span>
          </div>

          <div class="form-grid-2" style="gap:16px; margin-bottom:16px;">
            <div style="font-size:13px; display:grid; gap:6px;">
              <div><strong>Customer:</strong> <?= e($enq['customer_name']) ?></div>
              <div><strong>Contact Number:</strong> <a href="tel:<?= e(preg_replace('/[^+0-9]/', '', $enq['contact_number'])) ?>" style="color:#4A0E1B; font-weight:600;"><?= e($enq['contact_number']) ?></a></div>
              <?php if (!empty($enq['email'])): ?>
                <div><strong>Email:</strong> <?= e($enq['email']) ?></div>
              <?php endif; ?>
            </div>
            <div style="font-size:13px; display:grid; gap:6px;">
              <div><strong>Preferred Purity:</strong> <?= e($enq['preferred_purity'] ?: 'Discuss with Atelier') ?></div>
              <div><strong>Approx. Weight Preference:</strong> <?= e($enq['approx_weight'] ?: 'Not specified') ?></div>
              <?php if (!empty($enq['customization_notes'])): ?>
                <div><strong>Customization / Size:</strong> <?= e($enq['customization_notes']) ?></div>
              <?php endif; ?>
            </div>
          </div>

          <?php if (!empty($enq['message'])): ?>
            <div style="background:#FAF7F2; border:1px solid #EFE7DC; border-radius:6px; padding:10px 14px; font-size:13px; color:#3C302B; margin-bottom:14px;">
              <strong>Customer Message:</strong> <?= nl2br(e($enq['message'])) ?>
            </div>
          <?php endif; ?>

          <form method="post" class="admin-enquiry-update-form">
            <?= csrfField() ?>
            <input type="hidden" name="act" value="update_enquiry">
            <input type="hidden" name="enquiry_id" value="<?= (int) $enq['id'] ?>">
            <input type="hidden" name="return_status" value="<?= e($statusFilter) ?>">
            <div>
              <label style="font-size:11px; color:#6C5D57; display:block; margin-bottom:4px;">Status</label>
              <select name="status" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;">
                <?php foreach ($allowedStatuses as $st): ?>
                  <option value="<?= e($st) ?>" <?= $enq['status'] === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label style="font-size:11px; color:#6C5D57; display:block; margin-bottom:4px;">Internal Showroom Quote / Follow-Up Notes</label>
              <input type="text" name="admin_notes" value="<?= e((string) ($enq['admin_notes'] ?? '')) ?>" placeholder="Add internal quotation notes, weight estimate, or call log..." style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;">
            </div>
            <div style="display:flex; gap:6px; align-self:end;">
              <button type="submit" class="btn-adm btn-adm-primary">Save</button>
            </div>
          </form>

          <?php if ($admin['role'] === 'super_admin'): ?>
            <form method="post" style="margin-top:8px; text-align:right;" onsubmit="return confirm('Delete this enquiry permanently?');">
              <?= csrfField() ?>
              <input type="hidden" name="act" value="delete_enquiry">
              <input type="hidden" name="enquiry_id" value="<?= (int) $enq['id'] ?>">
              <input type="hidden" name="return_status" value="<?= e($statusFilter) ?>">
              <button type="submit" class="btn-adm btn-adm-danger btn-adm-sm">Delete</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if ($totalPages > 1): ?>
      <div class="admin-pagination">
        <span>Page <?= $page ?> of <?= $totalPages ?></span>
        <?php if ($page > 1): ?><a class="btn-adm btn-adm-outline btn-adm-sm" href="enquiries.php?<?= http_build_query(array_filter(['status' => $statusFilter, 'page' => $page - 1])) ?>">Previous</a><?php endif; ?>
        <?php if ($page < $totalPages): ?><a class="btn-adm btn-adm-outline btn-adm-sm" href="enquiries.php?<?= http_build_query(array_filter(['status' => $statusFilter, 'page' => $page + 1])) ?>">Next</a><?php endif; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
