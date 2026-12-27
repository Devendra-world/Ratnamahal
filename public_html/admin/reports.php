<?php
$requiredRoles = ['super_admin', 'manager'];
require_once __DIR__ . '/includes/admin-auth.php';
$pdo = getDB();

$rawFrom = (string) ($_GET['from'] ?? '');
$rawTo   = (string) ($_GET['to'] ?? '');
$from    = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawFrom) ? $rawFrom : date('Y-m-01');
$to      = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawTo) ? $rawTo : date('Y-m-d');

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $stmt = $pdo->prepare("SELECT order_number, customer_name, customer_email, payment_method, payment_status, order_status, subtotal, discount_amount, tax_amount, total_amount, created_at FROM orders WHERE DATE(created_at) BETWEEN ? AND ? ORDER BY id DESC");
    $stmt->execute([$from, $to]);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ratnamahal-sales-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Order Number', 'Customer', 'Email', 'Payment Method', 'Payment Status', 'Order Status', 'Subtotal', 'Discount', 'Tax', 'Total', 'Date']);
    foreach ($stmt->fetchAll() as $row) {
        $safeRow = array_map(static function ($val): string {
            $str = (string) $val;
            return preg_match('/^[=+\-@\t\r]/', $str) ? "'" . $str : $str;
        }, $row);
        fputcsv($out, $safeRow);
    }
    fclose($out);
    exit;
}

$stmt = $pdo->prepare("SELECT DATE(created_at) AS order_date, COUNT(*) AS order_count, COALESCE(SUM(total_amount),0) AS gross_sales FROM orders WHERE order_status != 'cancelled' AND DATE(created_at) BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY order_date DESC");
$stmt->execute([$from, $to]);
$daily = $stmt->fetchAll();

$totalsStmt = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount),0) AS rev FROM orders WHERE order_status != 'cancelled' AND DATE(created_at) BETWEEN ? AND ?");
$totalsStmt->execute([$from, $to]);
$totals = $totalsStmt->fetch();

$adminTitle = 'Date-Wise Sales Reports';
include __DIR__ . '/includes/admin-header.php';
?>
<div class="admin-panel">
  <form method="get" style="display:flex; gap:12px; flex-wrap:wrap; align-items:end;">
    <div><label style="font-size:12px; display:block;">From Date</label><input type="date" name="from" value="<?= e($from) ?>" style="padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label style="font-size:12px; display:block;">To Date</label><input type="date" name="to" value="<?= e($to) ?>" style="padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <button type="submit" class="btn-adm btn-adm-primary">Filter Report</button>
    <a href="reports.php?from=<?= urlencode($from) ?>&amp;to=<?= urlencode($to) ?>&amp;export=csv" class="btn-adm btn-adm-gold">Export CSV</a>
  </form>
</div>

<div class="kpi-grid">
  <div class="kpi-card"><div class="kpi-label">Orders in Period</div><div class="kpi-value"><?= (int) $totals['cnt'] ?></div></div>
  <div class="kpi-card"><div class="kpi-label">Total Sales in Period</div><div class="kpi-value"><?= e(formatINR($totals['rev'])) ?></div></div>
</div>

<div class="admin-panel">
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr><th>Date</th><th>Orders</th><th>Gross Revenue</th></tr></thead>
      <tbody>
        <?php if (empty($daily)): ?>
          <tr><td colspan="3" style="color:#6C5D57;">No completed or active orders in the selected date window.</td></tr>
        <?php else: foreach ($daily as $d): ?>
          <tr>
            <td><?= e(date('d M Y', strtotime($d['order_date']))) ?></td>
            <td><?= (int) $d['order_count'] ?></td>
            <td style="font-variant-numeric:tabular-nums;"><?= e(formatINR($d['gross_sales'])) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
