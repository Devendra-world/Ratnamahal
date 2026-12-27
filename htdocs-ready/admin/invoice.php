<?php
$requiredRoles = ['super_admin', 'manager'];
require_once __DIR__ . '/includes/admin-auth.php';
$id = (int) ($_GET['id'] ?? 0);
$pdo = getDB();
$stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$order = $stmt->fetch();
if (!$order) {
    renderFriendlyErrorPage(
        404,
        'Invoice Not Found',
        'The requested order invoice could not be found.',
        'orders.php',
        'Back to Orders'
    );
}
$items = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
$items->execute([$id]);
$items = $items->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Invoice <?= e($order['order_number']) ?> — RatnaMahal</title>
  <style>
    body { font-family: 'Plus Jakarta Sans', Arial, sans-serif; color:#222; padding:36px; max-width:820px; margin:auto; }
    table { width:100%; border-collapse:collapse; margin-top:20px; }
    th, td { border-bottom:1px solid #ddd; padding:10px; text-align:left; font-size:13px; }
    .no-print { margin-bottom:20px; }
    @media print { .no-print { display:none; } }
  </style>
</head>
<body>
  <div class="no-print"><button onclick="window.print()">Print Atelier Invoice</button></div>
  <h1 style="margin:0; color:#4A0E1B;"><?= e(getSetting('brand_name', 'RatnaMahal')) ?></h1>
  <p style="margin:4px 0 20px; font-size:13px; color:#555;"><?= e(getSetting('contact_phone')) ?> · <?= e(getSetting('contact_email')) ?></p>
  <hr>
  <p><strong>Invoice / Order #:</strong> <?= e($order['order_number']) ?> &nbsp;|&nbsp; <strong>Date:</strong> <?= e(date('d M Y', strtotime($order['created_at']))) ?></p>
  <p><strong>Billed To:</strong> <?= e($order['customer_name']) ?> (<?= e($order['customer_phone']) ?>) — <?= e($order['shipping_address']) ?>, <?= e($order['shipping_city']) ?>, <?= e($order['shipping_state']) ?> <?= e($order['shipping_pincode']) ?></p>

  <table>
    <thead><tr><th>Item</th><th>SKU</th><th>Specifications</th><th>Qty</th><th>Price</th><th>Tax</th><th>Total</th></tr></thead>
    <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><?= e($it['product_name_snapshot']) ?></td>
          <td><?= e($it['sku_snapshot']) ?></td>
          <td><?= e($it['purity_or_material_snapshot']) ?> <?= e($it['weight_snapshot']) ?></td>
          <td><?= (int) $it['quantity'] ?></td>
          <td><?= e(formatINR($it['unit_price'])) ?></td>
          <td><?= e(formatINR($it['tax_amount'])) ?></td>
          <td><?= e(formatINR($it['line_total'])) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <div style="text-align:right; margin-top:20px; font-size:14px;">
    <div>Subtotal: <?= e(formatINR($order['subtotal'])) ?></div>
    <div>Discount: -<?= e(formatINR($order['discount_amount'])) ?></div>
    <div>GST: <?= e(formatINR($order['tax_amount'])) ?></div>
    <div>Shipping: <?= e(formatINR($order['shipping_charge'])) ?></div>
    <h2 style="margin:8px 0;">Grand Total: <?= e(formatINR($order['total_amount'])) ?></h2>
  </div>
</body>
</html>
