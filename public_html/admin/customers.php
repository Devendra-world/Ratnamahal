<?php
$requiredRoles = ['super_admin', 'manager'];
require_once __DIR__ . '/includes/admin-auth.php';
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $act = (string) ($_POST['act'] ?? 'toggle_status');
    $cid = (int) ($_POST['customer_id'] ?? 0);

    if ($act === 'delete_customer' && $cid > 0) {
        if ($admin['role'] !== 'super_admin') {
            setFlash('error', 'Only Super Admin accounts can permanently delete customer accounts.');
        } else {
            $cStmt = $pdo->prepare('SELECT id, full_name, email FROM customers WHERE id = ? LIMIT 1');
            $cStmt->execute([$cid]);
            $cRow = $cStmt->fetch();
            if (!$cRow) {
                setFlash('warning', 'Customer account was already removed.');
            } else {
                $ordStmt = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE customer_id = ?');
                $ordStmt->execute([$cid]);
                $orderCount = (int) $ordStmt->fetchColumn();
                if ($orderCount > 0) {
                    setFlash('error', "Cannot permanently delete \"{$cRow['full_name']}\" because {$orderCount} order record(s) exist. Use Deactivate instead to preserve order & invoice history.");
                } else {
                    try {
                        $pdo->beginTransaction();
                        // Remove non-financial dependent records safely before deleting customer
                        $pdo->prepare('DELETE FROM wishlists WHERE customer_id = ?')->execute([$cid]);
                        $pdo->prepare('DELETE FROM customer_addresses WHERE customer_id = ?')->execute([$cid]);
                        $pdo->prepare('DELETE FROM carts WHERE customer_id = ?')->execute([$cid]);
                        $pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$cid]);
                        $pdo->commit();
                        logAdminAction((int) $admin['id'], 'CUSTOMER_DELETE', "Deleted 0-order customer #{$cid} ({$cRow['email']})");
                        setFlash('success', "Customer account \"{$cRow['full_name']}\" deleted permanently.");
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        error_log('Customer delete failed for #' . $cid . ': ' . $e->getMessage());
                        setFlash('error', 'Unable to delete this customer account because related historical records exist. Deactivate the account instead.');
                    }
                }
            }
        }
    } elseif ($cid > 0) {
        $pdo->prepare('UPDATE customers SET is_active = 1 - is_active WHERE id = ?')->execute([$cid]);
        logAdminAction((int) $admin['id'], 'CUSTOMER_STATUS', "Toggled status for customer #{$cid}");
        setFlash('success', 'Customer account status updated.');
    }
    header('Location: customers.php');
    exit;
}

$searchQ = trim((string) ($_GET['q'] ?? ''));
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;

$where  = [];
$params = [];
if ($searchQ !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchQ) . '%';
    $where[] = "(c.full_name LIKE ? ESCAPE '\\\\' OR c.email LIKE ? ESCAPE '\\\\' OR c.phone LIKE ? ESCAPE '\\\\')";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM customers c {$whereSql}");
$cntStmt->execute($params);
$totalCustomers = (int) $cntStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalCustomers / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

$sql = "SELECT c.id, c.full_name, c.email, c.phone, c.is_active, c.created_at,
               COUNT(o.id) AS order_count, COALESCE(SUM(o.total_amount),0) AS total_spent
        FROM customers c
        LEFT JOIN orders o ON o.customer_id = c.id
        {$whereSql}
        GROUP BY c.id
        ORDER BY c.id DESC
        LIMIT ? OFFSET ?";
$stmt = $pdo->prepare($sql);
$pos = 1;
foreach ($params as $pv) {
    $stmt->bindValue($pos++, $pv);
}
$stmt->bindValue($pos++, $perPage, PDO::PARAM_INT);
$stmt->bindValue($pos++, $offset, PDO::PARAM_INT);
$stmt->execute();
$customers = $stmt->fetchAll();

$isSuperAdmin = ($admin['role'] === 'super_admin');
$adminTitle = 'Customer Management';
include __DIR__ . '/includes/admin-header.php';
?>
<div class="admin-panel" style="padding:14px 18px;">
  <form method="get" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
    <input type="search" name="q" value="<?= e($searchQ) ?>" placeholder="Search customers by name, email, or phone..." style="flex:1; min-width:220px; padding:8px 11px; border:1px solid #D4C9BC; border-radius:6px;">
    <button type="submit" class="btn-adm btn-adm-primary">Search</button>
    <?php if ($searchQ !== ''): ?>
      <a href="customers.php" class="btn-adm btn-adm-outline">Reset</a>
    <?php endif; ?>
    <span style="font-size:12px; color:#6C5D57; margin-left:auto;"><?= $totalCustomers ?> customer(s)</span>
  </form>
</div>

<div class="admin-panel">
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Orders</th><th>Total Spent</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php if (empty($customers)): ?>
          <tr><td colspan="7" style="color:#6C5D57;">No registered customers match this view.</td></tr>
        <?php else: foreach ($customers as $c): ?>
          <tr>
            <td><strong><?= e($c['full_name']) ?></strong></td>
            <td><?= e($c['email']) ?></td>
            <td><?= e($c['phone']) ?></td>
            <td><?= (int) $c['order_count'] ?></td>
            <td style="font-variant-numeric:tabular-nums;"><?= e(formatINR($c['total_spent'])) ?></td>
            <td><?= (int) $c['is_active'] ? 'Active' : 'Suspended' ?></td>
            <td>
              <div class="admin-action-row">
                <form method="post" style="margin:0;">
                  <?= csrfField() ?>
                  <input type="hidden" name="act" value="toggle_status">
                  <input type="hidden" name="customer_id" value="<?= (int) $c['id'] ?>">
                  <button type="submit" class="btn-adm btn-adm-outline btn-adm-sm"><?= (int) $c['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                </form>
                <?php if ($isSuperAdmin && (int) $c['order_count'] === 0): ?>
                  <form method="post" style="margin:0;" onsubmit="return confirm('Permanently delete this 0-order customer account?');">
                    <?= csrfField() ?>
                    <input type="hidden" name="act" value="delete_customer">
                    <input type="hidden" name="customer_id" value="<?= (int) $c['id'] ?>">
                    <button type="submit" class="btn-adm btn-adm-danger btn-adm-sm">Delete</button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($totalPages > 1): ?>
    <div class="admin-pagination">
      <span>Page <?= $page ?> of <?= $totalPages ?></span>
      <?php if ($page > 1): ?><a class="btn-adm btn-adm-outline btn-adm-sm" href="customers.php?<?= http_build_query(array_filter(['q' => $searchQ, 'page' => $page - 1])) ?>">Previous</a><?php endif; ?>
      <?php if ($page < $totalPages): ?><a class="btn-adm btn-adm-outline btn-adm-sm" href="customers.php?<?= http_build_query(array_filter(['q' => $searchQ, 'page' => $page + 1])) ?>">Next</a><?php endif; ?>
    </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
