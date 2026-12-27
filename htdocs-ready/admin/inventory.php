<?php
/**
 * RatnaMahal Jewellery — Admin Imitation Jewellery Inventory & Stock Audit Console
 * Strictly tracks Imitation Jewellery stock; Original Gold remains Made to Order.
 * Protected by Super Admin / Manager RBAC + CSRF + atomic row-locked transactions.
 */

$requiredRoles = ['super_admin', 'manager'];
require_once __DIR__ . '/includes/admin-auth.php';
$pdo = getDB();

releaseExpiredUnverifiedReservations();

$invReadiness   = getInventorySchemaReadiness();
$hasLedgerTable = $invReadiness['has_ledger_table'];
$isLedgerReady  = $invReadiness['ledger_ready'];
$isAuditReady   = $invReadiness['ready'];
$lowThreshold   = max(1, (int) getSetting('low_stock_threshold', '3'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $act = (string) ($_POST['act'] ?? '');

    if ($act === 'adjust_stock') {
        if (!$isAuditReady) {
            setFlash('error', getInventoryReadinessWarningMessage());
            header('Location: inventory.php');
            exit;
        }
        $pid    = (int) ($_POST['product_id'] ?? 0);
        $mode   = (string) ($_POST['mode'] ?? '');
        $rawAmt = trim((string) ($_POST['amount'] ?? ''));
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $adjTok = trim((string) ($_POST['adjustment_token'] ?? ''));

        if ($rawAmt === '' || !preg_match('/^\d+$/', $rawAmt)) {
            setFlash('error', 'Please enter a valid non-negative whole number for the stock quantity.');
            header('Location: inventory.php');
            exit;
        }

        $res = adjustProductStockWithAudit($pdo, $pid, $mode, (int) $rawAmt, $reason, (int) $admin['id'], $adjTok !== '' ? $adjTok : null);
        if ($res['ok']) {
            $deltaLabel = $res['delta'] >= 0 ? ('+' . $res['delta']) : (string) $res['delta'];
            logAdminAction(
                (int) $admin['id'],
                'INVENTORY_ADJUST',
                "Adjusted stock for {$res['sku']} ({$res['product_name']}): {$res['previous_stock']} -> {$res['new_stock']} ({$deltaLabel}) | Reason: {$reason}"
            );
            setFlash(
                'success',
                "Stock updated for {$res['product_name']} ({$res['sku']}): {$res['previous_stock']} → {$res['new_stock']} ({$deltaLabel})."
            );
        } else {
            setFlash(!empty($res['duplicate']) ? 'warning' : 'error', $res['error'] ?? 'Could not adjust stock.');
        }
        header('Location: inventory.php' . (!empty($_POST['return_filter']) ? '?filter=' . urlencode((string) $_POST['return_filter']) : ''));
        exit;
    }

    if ($act === 'release_expired') {
        if (!$isAuditReady) {
            setFlash('error', getInventoryReadinessWarningMessage());
            header('Location: inventory.php');
            exit;
        }
        $released = releaseExpiredUnverifiedReservations(true);
        logAdminAction((int) $admin['id'], 'RESERVATION_SWEEP', "Manual expired reservation sweep released {$released} order(s)");
        setFlash('success', $released > 0
            ? "Released {$released} expired unverified Bank/UPI reservation(s) and restored inventory."
            : 'No expired unverified Bank/UPI reservations found.'
        );
        header('Location: inventory.php');
        exit;
    }

    header('Location: inventory.php');
    exit;
}

$filter   = (string) ($_GET['filter'] ?? 'all');
if (!in_array($filter, ['all', 'low', 'out'], true)) {
    $filter = 'all';
}
$search   = trim((string) ($_GET['q'] ?? ''));
$histProd = (int) ($_GET['history_product'] ?? 0);
$histType = (string) ($_GET['history_type'] ?? '');

// KPI summary strictly for Imitation Jewellery
$kpiRow = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_skus,
        COALESCE(SUM(GREATEST(stock_qty, 0)), 0) AS total_units,
        SUM(CASE WHEN stock_qty > 0 AND stock_qty <= ? THEN 1 ELSE 0 END) AS low_stock_count,
        SUM(CASE WHEN stock_qty <= 0 THEN 1 ELSE 0 END) AS out_of_stock_count
     FROM products
     WHERE department = 'imitation_gold'"
);
$kpiRow->execute([$lowThreshold]);
$kpi = $kpiRow->fetch() ?: ['total_skus' => 0, 'total_units' => 0, 'low_stock_count' => 0, 'out_of_stock_count' => 0];

// Product stock query
$where  = ["p.department = 'imitation_gold'"];
$params = [];
if ($filter === 'low') {
    $where[]  = 'p.stock_qty > 0 AND p.stock_qty <= ?';
    $params[] = $lowThreshold;
} elseif ($filter === 'out') {
    $where[] = 'p.stock_qty <= 0';
}
if ($search !== '') {
    $where[]  = '(p.name LIKE ? OR p.sku LIKE ?)';
    $like     = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}

$sql = 'SELECT p.id, p.name, p.sku, p.price, p.stock_qty, p.availability_status, p.is_active, c.name AS category_name,
        (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY p.stock_qty ASC, p.id DESC';
$pStmt = $pdo->prepare($sql);
$pStmt->execute($params);
$imitationProducts = $pStmt->fetchAll();

// Recent movement history
$movements = [];
$allowedMovTypes = [
    'order_deduction', 'order_cancellation_restore', 'order_reactivation_deduction',
    'reservation_expired_restore', 'manual_add', 'manual_reduce', 'manual_set', 'initial_stock'
];
if ($hasLedgerTable) {
    $mWhere  = ['1=1'];
    $mParams = [];
    if ($histProd > 0) {
        $mWhere[]  = 'm.product_id = ?';
        $mParams[] = $histProd;
    }
    if ($histType !== '' && in_array($histType, $allowedMovTypes, true)) {
        $mWhere[]  = 'm.movement_type = ?';
        $mParams[] = $histType;
    }

    $snapSelect = hasInventorySnapshotColumns()
        ? 'COALESCE(p.name, m.product_name_snapshot) AS product_name, COALESCE(p.sku, m.sku_snapshot) AS sku,'
        : 'p.name AS product_name, p.sku,';
    $mSql = "SELECT m.*, {$snapSelect} (p.id IS NULL) AS product_deleted, o.order_number, a.full_name AS admin_name
             FROM inventory_movements m
             LEFT JOIN products p ON p.id = m.product_id
             LEFT JOIN orders o ON o.id = m.order_id
             LEFT JOIN admins a ON a.id = m.admin_id
             WHERE " . implode(' AND ', $mWhere) . '
             ORDER BY m.id DESC
             LIMIT 100';
    $mStmt = $pdo->prepare($mSql);
    $mStmt->execute($mParams);
    $movements = $mStmt->fetchAll();
}

$adminTitle = 'Inventory & Stock Management';
include __DIR__ . '/includes/admin-header.php';
?>

<?php if (!$isAuditReady): ?>
  <div class="admin-panel" style="border-left:4px solid #DC2626; background:#FEF2F2; color:#7F1D1D;">
    <strong style="color:#991B1B; display:block; margin-bottom:6px;">Database Readiness Incomplete — Checkout &amp; Inventory Actions Restricted</strong>
    <div style="font-size:13px; line-height:1.55; margin-bottom:10px;">
      <?= e(getInventoryReadinessWarningMessage()) ?>
    </div>
    <div style="display:flex; flex-wrap:wrap; gap:8px; font-size:12px;">
      <span style="padding:4px 9px; border-radius:4px; background:<?= $invReadiness['engines_ready'] ? '#ECFDF5; color:#065F46;' : '#FEE2E2; color:#991B1B;' ?>">
        InnoDB Transactional Engines (<?= count($invReadiness['required_innodb_tables']) ?> Tables): <?= $invReadiness['engines_ready'] ? 'OK' : 'Action Required' ?>
      </span>
      <span style="padding:4px 9px; border-radius:4px; background:<?= $invReadiness['orders_inventory_ready'] ? '#ECFDF5; color:#065F46;' : '#FEE2E2; color:#991B1B;' ?>">
        Orders Inventory: <?= $invReadiness['orders_inventory_ready'] ? 'OK' : 'Incomplete' ?>
      </span>
      <span style="padding:4px 9px; border-radius:4px; background:<?= $invReadiness['idempotency_ready'] ? '#ECFDF5; color:#065F46;' : '#FEE2E2; color:#991B1B;' ?>">
        Checkout Idempotency (Column + UNIQUE Index): <?= $invReadiness['idempotency_ready'] ? 'OK' : 'Incomplete' ?>
      </span>
      <span style="padding:4px 9px; border-radius:4px; background:<?= $invReadiness['ledger_ready'] ? '#ECFDF5; color:#065F46;' : '#FEE2E2; color:#991B1B;' ?>">
        Inventory Ledger (12 Columns + UNIQUE event_key): <?= $invReadiness['ledger_ready'] ? 'OK' : 'Incomplete' ?>
      </span>
      <span style="padding:4px 9px; border-radius:4px; background:<?= $invReadiness['delete_safe'] ? '#ECFDF5; color:#065F46;' : '#FEE2E2; color:#991B1B;' ?>">
        Historical Delete Safety (Snapshots + Nullable product_id + FK SET NULL): <?= $invReadiness['delete_safe'] ? 'OK' : 'Incomplete' ?>
      </span>
    </div>
    <?php if (!$invReadiness['engines_ready'] && !empty($invReadiness['table_engine_status'])): ?>
      <div style="margin-top:10px; padding-top:10px; border-top:1px solid #FECACA; font-size:12px;">
        <strong style="display:block; margin-bottom:6px; color:#991B1B;">Per-Table Storage Engine Diagnostics:</strong>
        <div style="display:flex; flex-wrap:wrap; gap:6px;">
          <?php foreach ($invReadiness['table_engine_status'] as $tName => $tInfo): ?>
            <span style="padding:3px 8px; border-radius:4px; background:<?= $tInfo['is_innodb'] ? '#ECFDF5; color:#065F46;' : '#FEE2E2; color:#991B1B; font-weight:600;' ?>">
              <?= e($tName) ?>: <?= e($tInfo['engine']) ?>
            </span>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:14px; margin-bottom:20px;">
  <div class="admin-panel" style="margin-bottom:0;">
    <div style="font-size:12px; color:#6C5D57; text-transform:uppercase; letter-spacing:0.06em;">Imitation SKUs</div>
    <div style="font-size:28px; font-weight:700; color:#4A0E1B; margin-top:4px;"><?= (int) $kpi['total_skus'] ?></div>
  </div>
  <div class="admin-panel" style="margin-bottom:0;">
    <div style="font-size:12px; color:#6C5D57; text-transform:uppercase; letter-spacing:0.06em;">Total Units Available</div>
    <div style="font-size:28px; font-weight:700; color:#065F46; margin-top:4px;"><?= (int) $kpi['total_units'] ?></div>
  </div>
  <div class="admin-panel" style="margin-bottom:0;">
    <div style="font-size:12px; color:#6C5D57; text-transform:uppercase; letter-spacing:0.06em;">Low Stock (&le; <?= $lowThreshold ?>)</div>
    <div style="font-size:28px; font-weight:700; color:#B45309; margin-top:4px;"><?= (int) $kpi['low_stock_count'] ?></div>
  </div>
  <div class="admin-panel" style="margin-bottom:0;">
    <div style="font-size:12px; color:#6C5D57; text-transform:uppercase; letter-spacing:0.06em;">Out of Stock (0)</div>
    <div style="font-size:28px; font-weight:700; color:#991B1B; margin-top:4px;"><?= (int) $kpi['out_of_stock_count'] ?></div>
  </div>
</div>

<div class="admin-panel" style="margin-bottom:18px; display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap;">
  <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
    <a href="inventory.php" class="btn-adm <?= $filter === 'all' ? 'btn-adm-primary' : 'btn-adm-outline' ?>">All Imitation (<?= (int) $kpi['total_skus'] ?>)</a>
    <a href="inventory.php?filter=low" class="btn-adm <?= $filter === 'low' ? 'btn-adm-primary' : 'btn-adm-outline' ?>">Low Stock (<?= (int) $kpi['low_stock_count'] ?>)</a>
    <a href="inventory.php?filter=out" class="btn-adm <?= $filter === 'out' ? 'btn-adm-primary' : 'btn-adm-outline' ?>">Out of Stock (<?= (int) $kpi['out_of_stock_count'] ?>)</a>
  </div>
  <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
    <form method="get" style="display:flex; gap:6px; margin:0;">
      <input type="hidden" name="filter" value="<?= e($filter) ?>">
      <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search name or SKU..." style="padding:7px 10px; border:1px solid #ccc; border-radius:6px; font-size:13px;">
      <button type="submit" class="btn-adm btn-adm-outline">Search</button>
    </form>
    <form method="post" style="margin:0;">
      <?= csrfField() ?>
      <input type="hidden" name="act" value="release_expired">
      <button type="submit" class="btn-adm btn-adm-outline" <?= !$isAuditReady ? 'disabled' : '' ?> title="Release stock from unverified Bank/UPI orders past the configured reservation window">Check Expired UPI Reservations</button>
    </form>
  </div>
</div>

<div class="admin-panel">
  <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; gap:10px; flex-wrap:wrap;">
    <div>
      <h3 style="margin:0;">Imitation Jewellery Stock Control</h3>
      <p style="margin:4px 0 0; font-size:12px; color:#6C5D57;">
        Original Gold designs are Made to Order and intentionally excluded from inventory tracking. Every stock change below is locked in a database transaction and recorded in the audit log.
      </p>
    </div>
  </div>
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Product / SKU</th>
          <th>Price</th>
          <th>Current Stock</th>
          <th>Manual Stock Adjustment (Audited)</th>
          <th>History</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($imitationProducts)): ?>
          <tr><td colspan="5" style="color:#6C5D57;">No Imitation Jewellery products match this stock filter.</td></tr>
        <?php else: foreach ($imitationProducts as $p): ?>
          <?php
            $qty = max(0, (int) $p['stock_qty']);
            if ($qty <= 0) {
                $badgeBg = '#FEF2F2'; $badgeCol = '#991B1B'; $badgeTxt = 'Out of Stock (0)';
            } elseif ($qty <= $lowThreshold) {
                $badgeBg = '#FFFBEB'; $badgeCol = '#B45309'; $badgeTxt = 'Low Stock (' . $qty . ')';
            } else {
                $badgeBg = '#ECFDF5'; $badgeCol = '#065F46'; $badgeTxt = 'In Stock (' . $qty . ')';
            }
          ?>
          <tr>
            <td>
              <div style="display:flex; align-items:center; gap:10px;">
                <img src="../<?= e($p['primary_image'] ?: 'assets/images/products/imitation-set.jpg') ?>" alt="" style="width:46px; height:36px; object-fit:cover; border-radius:4px;">
                <div>
                  <strong><?= e($p['name']) ?></strong><?= (int) $p['is_active'] === 0 ? ' <span style="font-size:11px; color:#6C5D57;">(Draft)</span>' : '' ?><br>
                  <span style="font-size:12px; color:#6C5D57;"><?= e($p['sku']) ?> · <?= e($p['category_name'] ?? 'Imitation') ?></span>
                </div>
              </div>
            </td>
            <td style="font-variant-numeric:tabular-nums;"><?= e(formatINR($p['price'])) ?></td>
            <td>
              <span style="display:inline-block; padding:4px 9px; border-radius:4px; font-size:12px; font-weight:700; background:<?= $badgeBg ?>; color:<?= $badgeCol ?>; font-variant-numeric:tabular-nums;">
                <?= e($badgeTxt) ?>
              </span>
            </td>
            <td>
              <form method="post" class="inv-adjust-form" style="display:flex; gap:6px; flex-wrap:wrap; align-items:center; margin:0;">
                <?= csrfField() ?>
                <input type="hidden" name="act" value="adjust_stock">
                <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                <input type="hidden" name="return_filter" value="<?= e($filter) ?>">
                <input type="hidden" name="adjustment_token" value="<?= e(bin2hex(random_bytes(16))) ?>">
                <select name="mode" required <?= !$isLedgerReady ? 'disabled' : '' ?> style="padding:6px 8px; border:1px solid #ccc; border-radius:5px; font-size:12px;">
                  <option value="add">Add (+)</option>
                  <option value="reduce">Reduce (-)</option>
                  <option value="set">Set Exact (=)</option>
                </select>
                <input type="number" name="amount" min="0" step="1" required <?= !$isLedgerReady ? 'disabled' : '' ?> placeholder="Qty" style="width:72px; padding:6px 8px; border:1px solid #ccc; border-radius:5px; font-size:12px;">
                <input type="text" name="reason" required minlength="3" maxlength="200" <?= !$isLedgerReady ? 'disabled' : '' ?> placeholder="Reason (required)" style="min-width:170px; flex:1; padding:6px 8px; border:1px solid #ccc; border-radius:5px; font-size:12px;">
                <button type="submit" class="btn-adm btn-adm-primary" <?= !$isLedgerReady ? 'disabled' : '' ?> style="padding:6px 11px; font-size:12px;">Apply</button>
              </form>
            </td>
            <td>
              <a href="inventory.php?history_product=<?= (int) $p['id'] ?>#movementHistory" class="btn-adm btn-adm-outline" style="padding:5px 9px; font-size:12px;">Log</a>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="admin-panel" id="movementHistory">
  <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; gap:10px; flex-wrap:wrap;">
    <h3 style="margin:0;">Stock Movement History <?= $histProd > 0 ? '(Product #' . $histProd . ')' : '(Latest 100)' ?></h3>
    <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
      <form method="get" action="inventory.php#movementHistory" style="display:flex; gap:6px; margin:0; align-items:center;">
        <?php if ($histProd > 0): ?><input type="hidden" name="history_product" value="<?= $histProd ?>"><?php endif; ?>
        <select name="history_type" style="padding:6px 8px; border:1px solid #ccc; border-radius:5px; font-size:12px;">
          <option value="">All Movement Types</option>
          <?php foreach ($allowedMovTypes as $mt): ?>
            <option value="<?= e($mt) ?>" <?= $histType === $mt ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $mt))) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-adm btn-adm-outline" style="padding:6px 10px; font-size:12px;">Filter</button>
        <?php if ($histProd > 0 || $histType !== ''): ?>
          <a href="inventory.php#movementHistory" class="btn-adm btn-adm-outline" style="padding:6px 10px; font-size:12px;">Clear</a>
        <?php endif; ?>
      </form>
    </div>
  </div>
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Date &amp; Time</th>
          <th>Product / SKU</th>
          <th>Movement</th>
          <th>Delta</th>
          <th>Before &rarr; After</th>
          <th>Order</th>
          <th>Reason</th>
          <th>Admin / Actor</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($movements)): ?>
          <tr><td colspan="8" style="color:#6C5D57;">No stock movements recorded yet. Orders, cancellations, and manual stock adjustments will appear here automatically.</td></tr>
        <?php else: foreach ($movements as $m): ?>
          <?php $chg = (int) $m['quantity_change']; ?>
          <tr>
            <td style="white-space:nowrap; font-size:12px;"><?= e(date('d M Y H:i', strtotime((string) $m['created_at']))) ?></td>
            <td>
              <strong><?= e($m['product_name'] ?: ($m['product_id'] ? 'Product #' . $m['product_id'] : 'Deleted Product')) ?></strong>
              <?php if (!empty($m['product_deleted'])): ?><span style="font-size:11px; color:#991B1B;"> (Deleted)</span><?php endif; ?>
              <br>
              <span style="font-size:11px; color:#6C5D57;"><?= e($m['sku'] ?? '') ?></span>
            </td>
            <td><code style="font-size:11px;"><?= e($m['movement_type']) ?></code></td>
            <td style="font-weight:700; font-variant-numeric:tabular-nums; color:<?= $chg >= 0 ? '#065F46' : '#991B1B' ?>;">
              <?= $chg > 0 ? '+' . $chg : $chg ?>
            </td>
            <td style="font-variant-numeric:tabular-nums;"><?= (int) $m['previous_stock'] ?> &rarr; <strong><?= (int) $m['new_stock'] ?></strong></td>
            <td>
              <?php if (!empty($m['order_id'])): ?>
                <a href="order-detail.php?id=<?= (int) $m['order_id'] ?>" style="color:#4A0E1B; font-weight:600;"><?= e($m['order_number'] ?: ('#' . $m['order_id'])) ?></a>
              <?php else: ?>
                <span style="color:#6C5D57;">—</span>
              <?php endif; ?>
            </td>
            <td style="font-size:13px;"><?= e($m['reason']) ?></td>
            <td style="font-size:12px;"><?= e($m['admin_name'] ?: ($m['customer_id'] ? 'Customer #' . $m['customer_id'] : 'System / Guest')) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
(function() {
  document.querySelectorAll('.inv-adjust-form').forEach(function(form) {
    form.addEventListener('submit', function() {
      var btn = form.querySelector('button[type="submit"]');
      if (btn && !btn.disabled) {
        btn.disabled = true;
        btn.textContent = 'Saving...';
      }
    });
  });
})();
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>
