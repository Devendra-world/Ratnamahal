<?php
$requiredRoles = ['super_admin', 'manager'];
require_once __DIR__ . '/includes/admin-auth.php';
$pdo = getDB();
releaseExpiredUnverifiedReservations();

$statusFilter = $_GET['status'] ?? '';
$searchQ      = trim((string) ($_GET['q'] ?? ''));
$page         = max(1, (int) ($_GET['page'] ?? 1));
$perPage      = 25;

$where  = [];
$params = [];
if ($statusFilter !== '' && in_array($statusFilter, ['pending','confirmed','processing','shipped','delivered','cancelled','returned'], true)) {
    $where[] = 'order_status = ?';
    $params[] = $statusFilter;
} else {
    $statusFilter = '';
}
if ($searchQ !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchQ) . '%';
    $where[] = "(order_number LIKE ? ESCAPE '\\\\' OR customer_name LIKE ? ESCAPE '\\\\' OR customer_phone LIKE ? ESCAPE '\\\\')";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM orders {$whereSql}");
$cntStmt->execute($params);
$totalOrders = (int) $cntStmt->fetchColumn();
$totalPages  = max(1, (int) ceil($totalOrders / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$sql = "SELECT * FROM orders {$whereSql} ORDER BY id DESC LIMIT ? OFFSET ?";
$stmt = $pdo->prepare($sql);
$pos = 1;
foreach ($params as $pv) {
    $stmt->bindValue($pos++, $pv);
}
$stmt->bindValue($pos++, $perPage, PDO::PARAM_INT);
$stmt->bindValue($pos++, $offset, PDO::PARAM_INT);
$stmt->execute();
$orders = $stmt->fetchAll();

$adminTitle = 'Order Management';
include __DIR__ . '/includes/admin-header.php';
?>
<div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:14px;">
  <a href="orders.php" class="btn-adm <?= $statusFilter === '' ? 'btn-adm-primary' : 'btn-adm-outline' ?>">All</a>
  <?php foreach (['pending','confirmed','processing','shipped','delivered','cancelled','returned'] as $st): ?>
    <a href="orders.php?status=<?= $st ?>" class="btn-adm <?= $statusFilter === $st ? 'btn-adm-primary' : 'btn-adm-outline' ?>"><?= ucfirst($st) ?></a>
  <?php endforeach; ?>
</div>

<div class="admin-panel" style="padding:12px 16px; margin-bottom:18px;">
  <form method="get" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
    <?php if ($statusFilter !== ''): ?>
      <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
    <?php endif; ?>
    <input type="search" name="q" value="<?= e($searchQ) ?>" placeholder="Search by order number, customer name, or phone..." style="flex:1; min-width:220px; padding:8px 11px; border:1px solid #D4C9BC; border-radius:6px;">
    <button type="submit" class="btn-adm btn-adm-primary">Search</button>
    <?php if ($searchQ !== ''): ?>
      <a href="orders.php<?= $statusFilter !== '' ? '?status=' . urlencode($statusFilter) : '' ?>" class="btn-adm btn-adm-outline">Reset</a>
    <?php endif; ?>
    <span style="font-size:12px; color:#6C5D57; margin-left:auto;"><?= $totalOrders ?> order(s)</span>
  </form>
</div>

<div class="admin-panel">
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr><th>Order #</th><th>Customer</th><th>Payment</th><th>Pay Status</th><th>Order Status</th><th>Total</th><th>Date</th><th>Action</th></tr></thead>
      <tbody>
        <?php if (empty($orders)): ?>
          <tr><td colspan="8" style="color:#6C5D57;">No orders found for this filter.</td></tr>
        <?php else: foreach ($orders as $o): ?>
          <tr>
            <td><strong><?= e($o['order_number']) ?></strong></td>
            <td><?= e($o['customer_name']) ?><br><span style="font-size:12px; color:#6C5D57;"><?= e($o['customer_phone']) ?></span></td>
            <td><?= $o['payment_method'] === 'cod' ? 'COD' : 'Bank / UPI' ?></td>
            <td><?= e($o['payment_status']) ?></td>
            <td><strong><?= e(ucfirst($o['order_status'])) ?></strong></td>
            <td style="font-variant-numeric:tabular-nums;"><?= e(formatINR($o['total_amount'])) ?></td>
            <td><?= e(date('d M Y', strtotime($o['created_at']))) ?></td>
            <td>
              <div class="admin-action-row">
                <a href="order-detail.php?id=<?= (int) $o['id'] ?>" class="btn-adm btn-adm-primary btn-adm-sm">Manage</a>
                <a href="invoice.php?id=<?= (int) $o['id'] ?>" target="_blank" rel="noopener" class="btn-adm btn-adm-outline btn-adm-sm">Invoice</a>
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
      <?php if ($page > 1): ?><a class="btn-adm btn-adm-outline btn-adm-sm" href="orders.php?<?= http_build_query(array_filter(['status' => $statusFilter, 'q' => $searchQ, 'page' => $page - 1])) ?>">Previous</a><?php endif; ?>
      <?php if ($page < $totalPages): ?><a class="btn-adm btn-adm-outline btn-adm-sm" href="orders.php?<?= http_build_query(array_filter(['status' => $statusFilter, 'q' => $searchQ, 'page' => $page + 1])) ?>">Next</a><?php endif; ?>
    </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
