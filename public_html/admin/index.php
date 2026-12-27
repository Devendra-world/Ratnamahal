<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin-auth.php';
$adminTitle = 'Dashboard Overview';
$pdo = getDB();
$dashboardWarnings = [];

$totalProducts = 0;
$origProducts  = 0;
$imitProducts  = 0;
try {
    $prodStats = $pdo->query(
        "SELECT COUNT(*) AS total_products,
                SUM(CASE WHEN department = 'original_gold' THEN 1 ELSE 0 END) AS orig_products,
                SUM(CASE WHEN department = 'imitation_gold' THEN 1 ELSE 0 END) AS imit_products
         FROM products"
    )->fetch() ?: [];
    $totalProducts = (int) ($prodStats['total_products'] ?? 0);
    $origProducts  = (int) ($prodStats['orig_products'] ?? 0);
    $imitProducts  = (int) ($prodStats['imit_products'] ?? 0);
} catch (Throwable $e) {
    error_log('Admin dashboard products stats query failed: ' . $e->getMessage());
    $dashboardWarnings[] = 'Product summary metrics could not be loaded cleanly. Verify database schema in Site Settings.';
}

$totalCustomers = 0;
try {
    $totalCustomers = (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
} catch (Throwable $e) {
    error_log('Admin dashboard customers count query failed: ' . $e->getMessage());
    $dashboardWarnings[] = 'Customer count could not be loaded.';
}

$totalOrders     = 0;
$pendingOrders   = 0;
$completedOrders = 0;
$totalSales      = 0.0;
try {
    $orderStats = $pdo->query(
        "SELECT COUNT(*) AS total_orders,
                SUM(CASE WHEN order_status IN ('pending','confirmed','processing') THEN 1 ELSE 0 END) AS pending_orders,
                SUM(CASE WHEN order_status = 'delivered' THEN 1 ELSE 0 END) AS completed_orders,
                COALESCE(SUM(CASE WHEN order_status != 'cancelled' THEN total_amount ELSE 0 END), 0) AS total_sales
         FROM orders"
    )->fetch() ?: [];
    $totalOrders     = (int) ($orderStats['total_orders'] ?? 0);
    $pendingOrders   = (int) ($orderStats['pending_orders'] ?? 0);
    $completedOrders = (int) ($orderStats['completed_orders'] ?? 0);
    $totalSales      = (float) ($orderStats['total_sales'] ?? 0);
} catch (Throwable $e) {
    error_log('Admin dashboard order stats query failed: ' . $e->getMessage());
    $dashboardWarnings[] = 'Order summary metrics could not be loaded.';
}

$recentOrders = [];
try {
    $recentOrders = $pdo->query('SELECT id, order_number, customer_name, order_status, total_amount FROM orders ORDER BY id DESC LIMIT 6')->fetchAll();
} catch (Throwable $e) {
    error_log('Admin dashboard recent orders query failed: ' . $e->getMessage());
}

$lowStock = [];
try {
    $lowStock = $pdo->query("SELECT id, name, sku, stock_qty, department FROM products WHERE department='imitation_gold' AND stock_qty <= 5 AND is_active=1 ORDER BY stock_qty ASC LIMIT 6")->fetchAll();
} catch (Throwable $e) {
    error_log('Admin dashboard low stock query failed: ' . $e->getMessage());
}

$totalEnquiries = 0;
$newEnquiries   = 0;
try {
    $enqStats = $pdo->query(
        "SELECT COUNT(*) AS total_enq,
                SUM(CASE WHEN status = 'new' THEN 1 ELSE 0 END) AS new_enq
         FROM design_enquiries"
    )->fetch() ?: [];
    $totalEnquiries = (int) ($enqStats['total_enq'] ?? 0);
    $newEnquiries   = (int) ($enqStats['new_enq'] ?? 0);
} catch (Throwable $e) {
    // Migration pending — safe fallback to zero
}

$chartRows = [];
try {
    $chartRows = $pdo->query(
        "SELECT DATE(created_at) AS d, COALESCE(SUM(total_amount),0) AS rev
         FROM orders WHERE order_status != 'cancelled' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
         GROUP BY DATE(created_at) ORDER BY d ASC"
    )->fetchAll();
} catch (Throwable $e) {
    error_log('Admin dashboard revenue chart query failed: ' . $e->getMessage());
}
$chartMap = [];
foreach ($chartRows as $r) {
    $chartMap[(string) $r['d']] = (float) $r['rev'];
}
$labels = [];
$values = [];
for ($i = 6; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime("-{$i} days"));
    $labels[] = date('d M', strtotime($day));
    $values[] = $chartMap[$day] ?? 0;
}

include __DIR__ . '/includes/admin-header.php';
$invAuditReady = true;
try {
    $invAuditReady = isInventoryAuditReady();
} catch (Throwable $e) {
    error_log('Admin dashboard inventory readiness check failed: ' . $e->getMessage());
    $invAuditReady = false;
}
?>
<?php if (!empty($dashboardWarnings)): ?>
  <div class="admin-panel" style="background:#FFFBEB; border-color:#FDE68A; margin-bottom:18px;">
    <strong style="color:#92400E; display:block; margin-bottom:4px;">Dashboard Diagnostic Notice</strong>
    <ul style="margin:4px 0 0 18px; padding:0; font-size:13px; color:#78350F; line-height:1.5;">
      <?php foreach ($dashboardWarnings as $dw): ?>
        <li><?= e($dw) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>
<?php if (!$invAuditReady): ?>
  <div class="admin-panel" style="background:#FEF2F2; border-color:#FECACA; margin-bottom:18px;">
    <strong style="color:#991B1B; display:block; margin-bottom:4px;">Action Required: Inventory &amp; Checkout Schema Migration Incomplete</strong>
    <div style="font-size:13px; color:#7F1D1D; line-height:1.5;">
      <?= e(getInventoryReadinessWarningMessage()) ?>
      <a href="inventory.php" style="color:#991B1B; font-weight:600; text-decoration:underline; margin-left:6px;">View Inventory Diagnostics</a>
    </div>
  </div>
<?php endif; ?>
<div class="kpi-grid">
  <div class="kpi-card"><div class="kpi-label">Total Sales (Active Orders)</div><div class="kpi-value"><?= e(formatINR($totalSales)) ?></div></div>
  <div class="kpi-card"><div class="kpi-label">Total Orders / Pending</div><div class="kpi-value"><?= $totalOrders ?> / <?= $pendingOrders ?></div></div>
  <div class="kpi-card"><div class="kpi-label">Gold Quote Enquiries (New / All)</div><div class="kpi-value"><a href="enquiries.php" style="color:inherit; text-decoration:none;"><?= $newEnquiries ?> / <?= $totalEnquiries ?></a></div></div>
  <div class="kpi-card"><div class="kpi-label">Registered Customers</div><div class="kpi-value"><?= $totalCustomers ?></div></div>
  <div class="kpi-card"><div class="kpi-label">Total Products</div><div class="kpi-value"><?= $totalProducts ?></div></div>
  <div class="kpi-card"><div class="kpi-label">Original Gold (Made to Order)</div><div class="kpi-value"><?= $origProducts ?></div></div>
  <div class="kpi-card"><div class="kpi-label">Imitation Gold (Inventory)</div><div class="kpi-value"><?= $imitProducts ?></div></div>
  <div class="kpi-card"><div class="kpi-label">Imitation Low Stock (&le;5)</div><div class="kpi-value"><?= count($lowStock) ?></div></div>
</div>

<div class="admin-panel">
  <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
    <h3 style="margin:0; font-size:16px;">7-Day Revenue Overview</h3>
    <a href="reports.php" class="btn-adm btn-adm-outline">Full Reports</a>
  </div>
  <canvas id="salesChartCanvas" height="110" style="width:100%; max-height:220px;"></canvas>
</div>

<div class="form-grid-2">
  <div class="admin-panel">
    <h3 style="margin:0 0 14px; font-size:16px;">Recent Orders</h3>
    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead><tr><th>Order #</th><th>Customer</th><th>Status</th><th>Total</th></tr></thead>
        <tbody>
          <?php if (empty($recentOrders)): ?>
            <tr><td colspan="4" style="color:#6C5D57;">No orders placed yet.</td></tr>
          <?php else: foreach ($recentOrders as $ro): ?>
            <tr>
              <td><a href="order-detail.php?id=<?= (int) $ro['id'] ?>" style="color:#4A0E1B; font-weight:600;"><?= e($ro['order_number']) ?></a></td>
              <td><?= e($ro['customer_name']) ?></td>
              <td><?= e(ucfirst($ro['order_status'])) ?></td>
              <td style="font-variant-numeric:tabular-nums;"><?= e(formatINR($ro['total_amount'])) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="admin-panel">
    <h3 style="margin:0 0 14px; font-size:16px;">Low Stock &amp; Popular Creations</h3>
    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead><tr><th>Product</th><th>SKU</th><th>Stock</th></tr></thead>
        <tbody>
          <?php if (empty($lowStock)): ?>
            <tr><td colspan="3" style="color:#6C5D57;">All active imitation jewellery items have healthy stock.</td></tr>
          <?php else: foreach ($lowStock as $ls): ?>
            <tr>
              <td><a href="edit-product.php?id=<?= (int) $ls['id'] ?>"><?= e($ls['name']) ?></a></td>
              <td><?= e($ls['sku']) ?></td>
              <td style="color:#991B1B; font-weight:700;"><?= (int) $ls['stock_qty'] ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
(function() {
  const canvas = document.getElementById('salesChartCanvas');
  if (!canvas || !canvas.getContext) return;
  const ctx = canvas.getContext('2d');
  if (!ctx) return;
  const labels = <?= json_encode($labels) ?>;
  const values = <?= json_encode($values) ?>;
  const cssW = Math.max(320, canvas.offsetWidth || (canvas.parentElement ? canvas.parentElement.clientWidth : 600) || 600);
  const w = canvas.width = cssW * 2;
  const h = canvas.height = 320;
  const maxVal = Math.max(1000, ...values);
  const pad = 50;
  const barW = (w - pad * 2) / Math.max(1, labels.length);

  ctx.clearRect(0, 0, w, h);
  ctx.font = '20px Plus Jakarta Sans, sans-serif';
  labels.forEach((lbl, idx) => {
    const val = Number(values[idx] || 0);
    const barH = ((h - 90) * val) / maxVal;
    const x = pad + idx * barW + barW * 0.22;
    const y = h - 45 - barH;
    ctx.fillStyle = '#4A0E1B';
    ctx.fillRect(x, y, barW * 0.56, Math.max(4, barH));
    ctx.fillStyle = '#6C5D57';
    ctx.textAlign = 'center';
    ctx.fillText(lbl, x + barW * 0.28, h - 18);
  });
})();
</script>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
