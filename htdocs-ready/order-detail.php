<?php
require_once __DIR__ . '/includes/functions.php';
sendNoCacheHeaders();
$customer = currentCustomer();
$orderId  = (int) ($_GET['id'] ?? 0);

$order = false;
if ($customer) {
    // Strict ownership check to prevent IDOR
    $stmt = getDB()->prepare('SELECT * FROM orders WHERE id = ? AND customer_id = ? LIMIT 1');
    $stmt->execute([$orderId, (int) $customer['id']]);
    $order = $stmt->fetch();
} else {
    startSecureSession();
    $guestOrders = array_map('intval', (array) ($_SESSION['recent_guest_orders'] ?? []));
    if ($orderId > 0 && in_array($orderId, $guestOrders, true)) {
        $stmt = getDB()->prepare('SELECT * FROM orders WHERE id = ? AND customer_id IS NULL LIMIT 1');
        $stmt->execute([$orderId]);
        $candidate = $stmt->fetch();
        if ($candidate) {
            $hasClaimCol = hasOrderGuestLinkColumns();
            if ($hasClaimCol && !empty($candidate['guest_claim_token_hash'])) {
                $sessionClaim = (string) ($_SESSION['guest_order_claim_tokens'][$orderId] ?? '');
                if ($sessionClaim !== '' && hash_equals((string) $candidate['guest_claim_token_hash'], hash('sha256', $sessionClaim))) {
                    $order = $candidate;
                }
            } else {
                $order = $candidate;
            }
        }
    } else {
        requireCustomerLogin();
    }
}

if (!$order) {
    renderFriendlyErrorPage(
        403,
        'Order Not Available',
        'This order could not be found in your account history.',
        $customer ? 'orders.php' : 'index.php',
        $customer ? 'Back to My Orders' : 'Return to Boutique'
    );
}

$itemsStmt = getDB()->prepare('SELECT * FROM order_items WHERE order_id = ?');
$itemsStmt->execute([$orderId]);
$items = $itemsStmt->fetchAll();

$payStmt = getDB()->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
$payStmt->execute([$orderId]);
$payment = $payStmt->fetch();

$pageTitle = 'Order ' . $order['order_number'] . ' — RatnaMahal';
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container container-readable">
    <div class="section-head">
      <div>
        <div class="section-kicker">Order Summary</div>
        <h1 class="section-title tabular"><?= e($order['order_number']) ?></h1>
      </div>
      <div style="display:flex; gap:10px; flex-wrap:wrap;">
        <?php if ($customer): ?>
          <a href="orders.php" class="btn-outline">Back to Orders</a>
        <?php endif; ?>
        <a href="shop.php" class="btn-primary">Continue Shopping</a>
      </div>
    </div>

    <div style="background:#fff; border:1px solid var(--border-gold); border-radius:8px; padding:24px; margin-bottom:24px; display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:16px;">
      <div><div style="font-size:12px; color:#665852;">Order Status</div><strong><?= e(ucfirst($order['order_status'])) ?></strong></div>
      <div><div style="font-size:12px; color:#665852;">Payment Method</div><strong><?= $order['payment_method'] === 'cod' ? 'Cash on Delivery' : 'Manual Bank / UPI' ?></strong></div>
      <div><div style="font-size:12px; color:#665852;">Payment Verification</div><strong><?= e(ucwords(str_replace('_', ' ', $order['payment_status']))) ?></strong></div>
      <div><div style="font-size:12px; color:#665852;">Order Total</div><strong class="tabular"><?= e(formatINR($order['total_amount'])) ?></strong></div>
    </div>

    <?php if ($customer && $order['order_status'] === 'pending' && $order['payment_status'] !== 'verified'): ?>
      <div style="background:#FFFDF9; border:1px solid var(--border-hairline); border-radius:8px; padding:16px 20px; margin-bottom:20px; display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap;">
        <div style="font-size:13px; color:#4A3E39;">
          Need to cancel before dispatch? Pending orders can be cancelled here and reserved stock will be released immediately.
        </div>
        <form action="actions/order-actions.php" method="post" style="margin:0;" onsubmit="return confirm('Cancel order <?= e($order['order_number']) ?>?');">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="cancel_order">
          <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
          <button type="submit" class="btn-outline" style="color:#991B1B; border-color:#FECACA; padding:8px 14px; font-size:13px;">Cancel Pending Order</button>
        </form>
      </div>
    <?php endif; ?>

    <?php if ($payment && !empty($payment['transaction_reference'])): ?>
      <div class="alert alert-warning">
        Submitted Payment Reference: <strong class="tabular"><?= e($payment['transaction_reference']) ?></strong> — Status: <?= e(ucfirst($payment['verification_status'])) ?>
      </div>
    <?php endif; ?>

    <div class="table-scroll-wrap" style="margin-bottom:24px;">
      <table class="luxury-table">
        <thead>
          <tr>
            <th>Creation (Snapshot)</th>
            <th>SKU</th>
            <th>Specs</th>
            <th>Qty</th>
            <th>Total</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td><?= e($it['product_name_snapshot']) ?></td>
              <td class="tabular"><?= e($it['sku_snapshot']) ?></td>
              <td><?= e($it['purity_or_material_snapshot']) ?> <?= $it['weight_snapshot'] ? '· ' . e($it['weight_snapshot']) : '' ?></td>
              <td class="tabular"><?= (int) $it['quantity'] ?></td>
              <td class="tabular"><?= e(formatINR($it['line_total'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div style="background:#fff; border:1px solid var(--border-hairline); border-radius:8px; padding:20px;">
      <strong>Shipping To:</strong><br>
      <?= e($order['customer_name']) ?> · <?= e($order['customer_phone']) ?><br>
      <?= e($order['shipping_address']) ?>, <?= e($order['shipping_city']) ?>, <?= e($order['shipping_state']) ?> — <?= e($order['shipping_pincode']) ?>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
