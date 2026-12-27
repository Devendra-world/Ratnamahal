<?php
$requiredRoles = ['super_admin', 'manager'];
require_once __DIR__ . '/includes/admin-auth.php';
$pdo = getDB();
$id = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$order = $stmt->fetch();
if (!$order) {
    setFlash('error', 'Order not found.');
    header('Location: orders.php');
    exit;
}

$invReadiness = getInventorySchemaReadiness();
$hasInvCols   = $invReadiness['orders_ready'];
$isAuditReady = $invReadiness['ready'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $allowedOrderStatuses = ['pending','confirmed','processing','shipped','delivered','cancelled','returned'];
    $allowedPayStatuses   = ['pending','verification_pending','verified','failed','refunded'];

    $newStatus    = in_array($_POST['order_status'] ?? '', $allowedOrderStatuses, true) ? (string) $_POST['order_status'] : (string) $order['order_status'];
    $newPayStatus = in_array($_POST['payment_status'] ?? '', $allowedPayStatuses, true) ? (string) $_POST['payment_status'] : (string) $order['payment_status'];
    $adminNotes   = trim((string) ($_POST['admin_notes'] ?? ''));

    $orderUpdateEngines = checkTablesInnoDBReadiness($pdo, ['orders', 'payments']);
    if (!$orderUpdateEngines['ready']) {
        setFlash('error', formatTableEngineReadinessError($orderUpdateEngines, 'Order update'));
        header('Location: order-detail.php?id=' . $id);
        exit;
    }

    $pdo->beginTransaction();
    try {
        $lockSql = $hasInvCols
            ? 'SELECT order_number, order_status, payment_status, stock_state, stock_cycle, reservation_expires_at FROM orders WHERE id = ? FOR UPDATE'
            : 'SELECT order_number, order_status, payment_status FROM orders WHERE id = ? FOR UPDATE';
        $lockStmt = $pdo->prepare($lockSql);
        $lockStmt->execute([$id]);
        $locked = $lockStmt->fetch();
        if (!$locked) {
            throw new RuntimeException('Order no longer exists.');
        }

        $lockedStatus = (string) $locked['order_status'];
        $stockState   = $hasInvCols
            ? (string) ($locked['stock_state'] ?? 'legacy_unverified')
            : 'legacy_unverified';
        $stockCycle   = $hasInvCols ? max(1, (int) ($locked['stock_cycle'] ?? 1)) : 1;

        $releasedStatuses = ['cancelled', 'returned'];
        $willRelease      = in_array($newStatus, $releasedStatuses, true);
        $wasReleased      = in_array($lockedStatus, $releasedStatuses, true);
        $newStockState    = $stockState;
        $newStockCycle    = $stockCycle;
        $legacyStockNote  = false;

        // Fail closed on partial/missing migration for any stock-affecting status transition
        if (!$isAuditReady && ($willRelease || $wasReleased)) {
            throw new InventoryLedgerUnavailableException(getInventoryReadinessWarningMessage());
        }

        // Idempotent atomic restoration: ONLY if stock is proven 'deducted' and moving into cancelled/returned.
        // Historical 'legacy_unverified' orders NEVER auto-restore stock to prevent false inventory inflation.
        if ($willRelease && $stockState === 'deducted') {
            $restoreReason = $newStatus === 'returned'
                ? 'Admin marked order ' . $locked['order_number'] . ' returned — stock restored'
                : 'Admin cancelled order ' . $locked['order_number'] . ' — stock restored';
            restoreOrderStockInTransaction(
                $pdo,
                $id,
                $stockCycle,
                'order_cancellation_restore',
                $restoreReason,
                (int) $admin['id'],
                null
            );
            $newStockState = 'restored';
        } elseif ($willRelease && $stockState === 'legacy_unverified' && !in_array($lockedStatus, $releasedStatuses, true)) {
            $legacyStockNote = true;
        } elseif (!$willRelease && $stockState === 'restored') {
            // Reactivating a previously cancelled/returned order: atomically re-deduct with incremented cycle
            $nextCycle = $stockCycle + 1;
            $itStmt = $pdo->prepare(
                'SELECT product_id, product_name_snapshot AS name, quantity
                 FROM order_items
                 WHERE order_id = ? AND product_id IS NOT NULL AND department_snapshot = "imitation_gold"
                 ORDER BY product_id ASC'
            );
            $itStmt->execute([$id]);
            $imitationItems = $itStmt->fetchAll();

            if (!empty($imitationItems)) {
                deductOrderStockInTransaction(
                    $pdo,
                    $id,
                    $imitationItems,
                    $nextCycle,
                    'order_reactivation_deduction',
                    'Admin reactivated order ' . $locked['order_number'] . ' -> ' . $newStatus,
                    (int) $admin['id'],
                    null
                );
            }
            $newStockState = 'deducted';
            $newStockCycle = $nextCycle;
        }

        // Clear reservation expiry once verified, confirmed/processed/shipped/delivered, or cancelled/returned
        $clearReservation = ($newPayStatus === 'verified') || ($newStatus !== 'pending');

        if ($hasInvCols) {
            $newResExpiry = $clearReservation ? null : ($locked['reservation_expires_at'] ?? null);
            $pdo->prepare(
                'UPDATE orders
                 SET order_status = ?, payment_status = ?, admin_notes = ?,
                     stock_state = ?, stock_cycle = ?, reservation_expires_at = ?
                 WHERE id = ?'
            )->execute([
                $newStatus, $newPayStatus, $adminNotes,
                $newStockState, $newStockCycle, $newResExpiry, $id
            ]);
        } else {
            $pdo->prepare('UPDATE orders SET order_status = ?, payment_status = ?, admin_notes = ? WHERE id = ?')->execute([
                $newStatus, $newPayStatus, $adminNotes, $id
            ]);
        }

        if (in_array($newPayStatus, ['verified', 'failed'], true)) {
            $verStatus = $newPayStatus === 'verified' ? 'verified' : 'rejected';
            $pdo->prepare('UPDATE payments SET verification_status = ?, verified_by_admin_id = ?, verified_at = NOW() WHERE order_id = ?')->execute([
                $verStatus, (int) $admin['id'], $id
            ]);
        }

        $pdo->commit();
        logAdminAction((int) $admin['id'], 'ORDER_UPDATE', "Updated order {$order['order_number']} -> status: {$newStatus}, payment: {$newPayStatus}, stock_state: {$newStockState}");
        if ($legacyStockNote) {
            setFlash('warning', 'Order updated. Because this is a pre-migration historical order (legacy_unverified), stock was NOT automatically added back. If stock should be returned, record a manual adjustment in Inventory Management.');
        } else {
            setFlash('success', 'Order updated.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (!($e instanceof RuntimeException)) {
            error_log('Order update failed: ' . $e->getMessage());
        }
        setFlash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Unable to update order right now.');
    }
    header('Location: order-detail.php?id=' . $id);
    exit;
}

$itemsStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
$itemsStmt->execute([$id]);
$items = $itemsStmt->fetchAll();

$payStmt = $pdo->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
$payStmt->execute([$id]);
$payment = $payStmt->fetch();

$invHistory = [];
if (hasInventoryMovementsTable()) {
    $snapSelect = hasInventorySnapshotColumns()
        ? 'COALESCE(p.name, m.product_name_snapshot) AS product_name, COALESCE(p.sku, m.sku_snapshot) AS sku,'
        : 'p.name AS product_name, p.sku,';
    $invStmt = $pdo->prepare(
        "SELECT m.*, {$snapSelect} (p.id IS NULL) AS product_deleted, a.full_name AS admin_name
         FROM inventory_movements m
         LEFT JOIN products p ON p.id = m.product_id
         LEFT JOIN admins a ON a.id = m.admin_id
         WHERE m.order_id = ?
         ORDER BY m.id DESC"
    );
    $invStmt->execute([$id]);
    $invHistory = $invStmt->fetchAll();
}

$adminTitle = 'Manage Order';
include __DIR__ . '/includes/admin-header.php';
?>
<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; gap:10px; flex-wrap:wrap;">
  <a href="orders.php" class="btn-adm btn-adm-outline">&larr; All Orders</a>
  <div style="display:flex; gap:8px;">
    <a href="inventory.php" class="btn-adm btn-adm-outline">Inventory Ledger</a>
    <a href="invoice.php?id=<?= $id ?>" target="_blank" class="btn-adm btn-adm-gold">Print Invoice</a>
  </div>
</div>

<?php if (!$isAuditReady): ?>
  <div class="admin-panel" style="border-left:4px solid #DC2626; background:#FEF2F2; color:#7F1D1D;">
    <strong style="color:#991B1B;">Database Migration Incomplete:</strong>
    <?= e(getInventoryReadinessWarningMessage()) ?>
  </div>
<?php endif; ?>

<div class="form-grid-2">
  <div class="admin-panel">
    <h3 style="margin:0 0 12px;">Order <?= e($order['order_number']) ?></h3>
    <p><strong>Customer:</strong> <?= e($order['customer_name']) ?> (<?= e($order['customer_phone']) ?>, <?= e($order['customer_email']) ?>)</p>
    <p><strong>Address:</strong> <?= e($order['shipping_address']) ?>, <?= e($order['shipping_city']) ?>, <?= e($order['shipping_state']) ?> - <?= e($order['shipping_pincode']) ?></p>
    <?php if ($payment): ?>
      <p><strong>Payment Reference (UTR):</strong> <?= e($payment['transaction_reference'] ?: 'N/A (COD)') ?></p>
    <?php endif; ?>
    <p><strong>Total:</strong> <?= e(formatINR($order['total_amount'])) ?></p>
    <?php if ($hasInvCols): ?>
      <?php $ordStockState = (string) ($order['stock_state'] ?? 'legacy_unverified'); ?>
      <p style="font-size:13px; color:#5A4B45;">
        <strong>Inventory State:</strong> <code><?= e($ordStockState) ?></code>
        <?php if (!empty($order['reservation_expires_at']) && $order['order_status'] === 'pending' && $order['payment_status'] !== 'verified'): ?>
          · Reservation expires: <?= e(date('d M Y H:i', strtotime((string) $order['reservation_expires_at']))) ?>
        <?php endif; ?>
      </p>
      <?php if ($ordStockState === 'legacy_unverified'): ?>
        <div style="margin-top:8px; padding:10px 12px; border-radius:6px; background:#FFFBEB; border:1px solid #F59E0B; color:#92400E; font-size:12px; line-height:1.5;">
          <strong>Historical Order Notice:</strong> This order predates the audited inventory ledger. Cancelling or returning it will <strong>not</strong> automatically add stock back to prevent accidental stock inflation. Review stock and adjust manually in <a href="inventory.php" style="color:#4A0E1B; font-weight:700; text-decoration:underline;">Inventory Management</a> if required.
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="admin-panel">
    <h3 style="margin:0 0 12px;">Update Status &amp; Verify Payment</h3>
    <form method="post" style="display:grid; gap:12px;">
      <?= csrfField() ?>
      <div>
        <label>Order Status</label>
        <select name="order_status" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
          <?php foreach (['pending','confirmed','processing','shipped','delivered','cancelled','returned'] as $st): ?>
            <option value="<?= $st ?>" <?= $order['order_status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label>Payment Verification Status</label>
        <select name="payment_status" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;">
          <?php foreach (['pending','verification_pending','verified','failed','refunded'] as $ps): ?>
            <option value="<?= $ps ?>" <?= $order['payment_status'] === $ps ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $ps)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label>Admin Verification Notes</label>
        <textarea name="admin_notes" rows="2" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:6px;"><?= e($order['admin_notes']) ?></textarea>
      </div>
      <button type="submit" class="btn-adm btn-adm-primary">Save Order Update</button>
    </form>
  </div>
</div>

<div class="admin-panel">
  <h3 style="margin:0 0 12px;">Order Items (Immutable Snapshot)</h3>
  <table class="admin-table">
    <thead><tr><th>Product</th><th>SKU</th><th>Department</th><th>Specs</th><th>Unit Price</th><th>Qty</th><th>Line Total</th></tr></thead>
    <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><?= e($it['product_name_snapshot']) ?></td>
          <td><?= e($it['sku_snapshot']) ?></td>
          <td><?= e($it['department_snapshot']) ?></td>
          <td><?= e($it['purity_or_material_snapshot']) ?> <?= $it['weight_snapshot'] ? '(' . e($it['weight_snapshot']) . ')' : '' ?></td>
          <td style="font-variant-numeric:tabular-nums;"><?= e(formatINR($it['unit_price'])) ?></td>
          <td><?= (int) $it['quantity'] ?></td>
          <td style="font-variant-numeric:tabular-nums;"><?= e(formatINR($it['line_total'])) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php if (!empty($invHistory)): ?>
<div class="admin-panel">
  <h3 style="margin:0 0 12px;">Order Stock Movement Audit</h3>
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr><th>Time</th><th>Product</th><th>Movement</th><th>Change</th><th>Before &rarr; After</th><th>Reason</th><th>Actor</th></tr></thead>
      <tbody>
        <?php foreach ($invHistory as $mh): ?>
          <tr>
            <td><?= e(date('d M Y H:i', strtotime((string) $mh['created_at']))) ?></td>
            <td>
              <strong><?= e($mh['product_name'] ?: ($mh['product_id'] ? 'Product #' . $mh['product_id'] : 'Deleted Product')) ?></strong>
              <?php if (!empty($mh['product_deleted'])): ?><span style="font-size:11px; color:#991B1B;"> (Deleted)</span><?php endif; ?>
              <br><span style="font-size:12px; color:#6C5D57;"><?= e($mh['sku'] ?? '') ?></span>
            </td>
            <td><code><?= e($mh['movement_type']) ?></code></td>
            <td style="font-weight:700; color:<?= (int) $mh['quantity_change'] >= 0 ? '#065F46' : '#991B1B' ?>;"><?= (int) $mh['quantity_change'] > 0 ? '+' . (int) $mh['quantity_change'] : (int) $mh['quantity_change'] ?></td>
            <td style="font-variant-numeric:tabular-nums;"><?= (int) $mh['previous_stock'] ?> &rarr; <?= (int) $mh['new_stock'] ?></td>
            <td><?= e($mh['reason']) ?></td>
            <td><?= e($mh['admin_name'] ?: ($mh['customer_id'] ? 'Customer #' . $mh['customer_id'] : 'System / Guest')) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
