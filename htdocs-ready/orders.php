<?php
require_once __DIR__ . '/includes/functions.php';
$customer = requireCustomerLogin();
$stmt = getDB()->prepare('SELECT * FROM orders WHERE customer_id = ? ORDER BY id DESC');
$stmt->execute([(int) $customer['id']]);
$orders = $stmt->fetchAll();
$pageTitle = 'Order History — RatnaMahal';
$pageRobots = 'noindex, nofollow';
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <div class="section-head" style="margin-bottom:24px;">
      <div>
        <div class="section-kicker">Customer Account</div>
        <h1 class="section-title" style="margin:0;">Your Atelier Orders</h1>
      </div>
      <a href="shop.php" class="btn-outline">Continue Shopping</a>
    </div>

    <?php if (empty($orders)): ?>
      <div style="background:#fff; border:1px solid var(--border-hairline); border-radius:8px; padding:38px; text-align:center; margin-bottom:28px;">
        <p style="color:#665852; margin:0 0 18px;">You have not placed any orders on this account yet.</p>
        <a href="shop.php" class="btn-primary">Continue Shopping</a>
      </div>
    <?php else: ?>
      <div style="overflow-x:auto; margin-bottom:28px;">
        <table class="luxury-table">
          <thead>
            <tr>
              <th>Order #</th>
              <th>Date</th>
              <th>Payment</th>
              <th>Order Status</th>
              <th>Total</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($orders as $o): ?>
              <tr>
                <td class="tabular"><strong><?= e($o['order_number']) ?></strong></td>
                <td><?= e(date('d M Y', strtotime($o['created_at']))) ?></td>
                <td><?= $o['payment_method'] === 'cod' ? 'Cash on Delivery' : 'Bank / UPI (' . e($o['payment_status']) . ')' ?></td>
                <td><strong><?= e(ucfirst($o['order_status'])) ?></strong></td>
                <td class="tabular"><?= e(formatINR($o['total_amount'])) ?></td>
                <td><a href="order-detail.php?id=<?= (int) $o['id'] ?>" class="btn-outline" style="padding:6px 12px; font-size:12px;">View Details</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <div style="background:#fff; border:1px solid var(--border-gold); border-radius:8px; padding:24px; max-width:680px;">
      <div class="section-kicker" style="margin-bottom:4px;">Placed an Order Before Signing In?</div>
      <h2 class="display-font" style="margin:0 0 8px; font-size:24px; color:var(--burgundy);">Link a Previous Guest Order</h2>
      <p style="margin:0 0 16px; font-size:13.5px; color:#665852;">
        If you checked out as a guest using your account email (<strong><?= e($customer['email']) ?></strong>), verify your order details below to attach it permanently to your order history.
      </p>
      <form action="actions/auth-actions.php" method="post" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:12px; align-items:end;">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="link_guest_order">
        <div>
          <label style="font-size:12px; font-weight:600; display:block; margin-bottom:4px;">Order Number *</label>
          <input type="text" name="order_number" class="form-control" placeholder="e.g. RM-20261207-1234" required>
        </div>
        <div>
          <label style="font-size:12px; font-weight:600; display:block; margin-bottom:4px;">Delivery Mobile Number *</label>
          <input type="text" name="customer_phone" class="form-control" placeholder="10-digit mobile used" required>
        </div>
        <div>
          <label style="font-size:12px; font-weight:600; display:block; margin-bottom:4px;">Delivery PIN Code *</label>
          <input type="text" name="shipping_pincode" class="form-control" maxlength="6" pattern="[1-9][0-9]{5}" placeholder="6-digit PIN" required>
        </div>
        <div>
          <button type="submit" class="btn-primary" style="width:100%;">Verify &amp; Link Order</button>
        </div>
      </form>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
