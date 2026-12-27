<?php
require_once __DIR__ . '/includes/functions.php';
sendNoCacheHeaders();
$hadAuth  = !empty($_SESSION['customer_auth']);
$customer = currentCustomer();
if ($hadAuth && !$customer) {
    setFlash('error', 'Your customer session expired or your account has been deactivated.');
    header('Location: login.php');
    exit;
}

releaseExpiredUnverifiedReservations();

$summary = calculateCartSummary();
if (empty($summary['items'])) {
    setFlash('warning', 'Your bag is empty. Add jewellery items before checkout.');
    header('Location: shop.php');
    exit;
}
if ($summary['has_stock_issue']) {
    setFlash('error', 'Please adjust quantities in your bag to match available atelier stock before checkout.');
    header('Location: cart.php');
    exit;
}

$addresses = [];
if ($customer) {
    $stmt = getDB()->prepare('SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, id DESC');
    $stmt->execute([(int) $customer['id']]);
    $addresses = $stmt->fetchAll();
}
$defaultAddr = $addresses[0] ?? null;

if (empty($_SESSION['checkout_idempotency_key']) || !is_string($_SESSION['checkout_idempotency_key'])) {
    $_SESSION['checkout_idempotency_key'] = bin2hex(random_bytes(24));
}
$checkoutIdempKey = $_SESSION['checkout_idempotency_key'];

$pageTitle = 'Secure Checkout — RatnaMahal';
include __DIR__ . '/includes/header.php';
?>
<section class="section" style="padding-top:40px;">
  <div class="container">
    <h1 class="section-title" style="margin-bottom:26px;">Insured Atelier Checkout</h1>

    <form action="actions/checkout-actions.php" method="post" class="split-checkout-grid" id="checkoutForm" data-single-submit="1">
      <?= csrfField() ?>
      <input type="hidden" name="idempotency_key" value="<?= e($checkoutIdempKey) ?>">

      <div style="background:#fff; border:1px solid var(--border-hairline); border-radius:8px; padding:28px; display:grid; gap:16px;">
        <h3 class="display-font" style="font-size:24px; margin:0;">Delivery Details</h3>
        <?php if (count($addresses) > 1): ?>
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">Choose Saved Delivery Address</label>
            <select id="savedAddressSelect" class="form-control">
              <?php foreach ($addresses as $addr): ?>
                <option
                  value="<?= (int) $addr['id'] ?>"
                  data-name="<?= e($addr['recipient_name']) ?>"
                  data-phone="<?= e($addr['phone']) ?>"
                  data-address="<?= e(trim($addr['address_line1'] . ' ' . ($addr['address_line2'] ?? ''))) ?>"
                  data-city="<?= e($addr['city']) ?>"
                  data-state="<?= e($addr['state']) ?>"
                  data-pincode="<?= e($addr['pincode']) ?>">
                  <?= e($addr['label']) ?> — <?= e($addr['recipient_name']) ?>, <?= e($addr['city']) ?> (<?= e($addr['pincode']) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div class="form-row-2">
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">Recipient Full Name</label>
            <input type="text" id="chkCustomerName" name="customer_name" required minlength="2" maxlength="120" value="<?= e($defaultAddr['recipient_name'] ?? ($customer['full_name'] ?? '')) ?>" class="form-control">
          </div>
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">Mobile Number</label>
            <input type="tel" id="chkCustomerPhone" name="customer_phone" required pattern="[+0-9\s\-]{10,20}" title="Enter a valid 10+ digit mobile number" value="<?= e($defaultAddr['phone'] ?? ($customer['phone'] ?? '')) ?>" class="form-control">
          </div>
        </div>

        <div>
          <label style="font-size:12px; display:block; margin-bottom:4px;">Email Address</label>
          <input type="email" name="customer_email" required value="<?= e($customer['email'] ?? '') ?>" class="form-control">
        </div>

        <div>
          <label style="font-size:12px; display:block; margin-bottom:4px;">Shipping Street Address</label>
          <textarea id="chkShippingAddress" name="shipping_address" rows="2" required minlength="6" maxlength="500" class="form-control"><?= e(trim(($defaultAddr['address_line1'] ?? '') . ' ' . ($defaultAddr['address_line2'] ?? ''))) ?></textarea>
        </div>

        <div class="form-row-3">
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">City</label>
            <input type="text" id="chkShippingCity" name="shipping_city" required maxlength="100" value="<?= e($defaultAddr['city'] ?? '') ?>" class="form-control">
          </div>
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">State</label>
            <input type="text" id="chkShippingState" name="shipping_state" required maxlength="100" value="<?= e($defaultAddr['state'] ?? '') ?>" class="form-control">
          </div>
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">PIN Code</label>
            <input type="text" id="chkShippingPincode" name="shipping_pincode" required pattern="[1-9][0-9]{5}" title="Valid 6-digit Indian PIN code" value="<?= e($defaultAddr['pincode'] ?? '') ?>" class="form-control">
          </div>
        </div>

        <div style="border-top:1px solid var(--border-hairline); padding-top:18px; margin-top:6px;">
          <h3 class="display-font" style="font-size:24px; margin:0 0 12px;">Payment Method</h3>
          <div style="display:grid; gap:10px;">
            <label style="display:flex; gap:10px; align-items:flex-start; padding:12px; border:1px solid var(--border-hairline); border-radius:6px; cursor:pointer;">
              <input type="radio" name="payment_method" value="cod" checked style="margin-top:4px;">
              <div>
                <strong>Cash on Delivery (COD)</strong>
                <div style="font-size:12px; color:#665852;">Pay in cash at delivery handover.</div>
              </div>
            </label>

            <label style="display:flex; gap:10px; align-items:flex-start; padding:12px; border:1px solid var(--border-hairline); border-radius:6px; cursor:pointer;">
              <input type="radio" name="payment_method" value="bank_upi" style="margin-top:4px;">
              <div>
                <strong>Manual Bank Transfer / UPI Verification</strong>
                <div style="font-size:12px; color:#665852;">Transfer directly to our business account and submit your UTR/transaction reference for verification.</div>
              </div>
            </label>
          </div>

          <div id="bankUpiDetailsBox" style="display:none; margin-top:14px; background:var(--bg-cream); border:1px solid var(--border-gold); border-radius:6px; padding:16px; font-size:13px;">
            <div><strong>Account Name:</strong> <?= e(getSetting('bank_account_name')) ?></div>
            <div><strong>Bank:</strong> <?= e(getSetting('bank_name')) ?> · IFSC: <span class="tabular"><?= e(getSetting('bank_ifsc')) ?></span></div>
            <div><strong>Account Number:</strong> <span class="tabular"><?= e(getSetting('bank_account_number')) ?></span></div>
            <div><strong>UPI ID:</strong> <span class="tabular"><?= e(getSetting('upi_id')) ?></span></div>
            <p style="margin:8px 0 12px; color:#4A3E39;"><?= e(getSetting('upi_instructions')) ?></p>
            <label style="font-size:12px; display:block; margin-bottom:4px;"><strong>UTR / Bank Transaction Reference Number *</strong></label>
            <input type="text" id="transactionReferenceInput" name="transaction_reference" placeholder="Enter 12-digit UTR or IMPS/NEFT reference" class="form-control">
          </div>
        </div>

        <div>
          <label style="font-size:12px; display:block; margin-bottom:4px;">Order Notes (Optional ring size / gift message)</label>
          <input type="text" name="customer_notes" class="form-control">
        </div>
      </div>

      <div style="background:#fff; border:1px solid var(--border-gold); border-radius:8px; padding:24px;">
        <h3 class="display-font" style="font-size:24px; margin:0 0 16px;">Order Review</h3>
        <div style="display:grid; gap:12px; margin-bottom:16px;">
          <?php foreach ($summary['items'] as $item): ?>
            <div style="display:flex; justify-content:space-between; gap:10px; font-size:13px;">
              <span><?= e($item['name']) ?> &times; <?= (int) $item['quantity'] ?></span>
              <span class="tabular"><?= e(formatINR($item['line_total'])) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
        <div style="border-top:1px solid var(--border-hairline); padding-top:12px; display:grid; gap:8px; font-size:14px;">
          <div style="display:flex; justify-content:space-between;"><span>Subtotal</span><span class="tabular"><?= e(formatINR($summary['subtotal'])) ?></span></div>
          <?php if ($summary['discount'] > 0): ?>
            <div style="display:flex; justify-content:space-between; color:#065F46;"><span>Discount</span><span class="tabular">-<?= e(formatINR($summary['discount'])) ?></span></div>
          <?php endif; ?>
          <div style="display:flex; justify-content:space-between;"><span>GST</span><span class="tabular"><?= e(formatINR($summary['tax_total'])) ?></span></div>
          <div style="display:flex; justify-content:space-between;"><span>Shipping</span><span class="tabular"><?= $summary['shipping_charge'] > 0 ? e(formatINR($summary['shipping_charge'])) : 'Complimentary' ?></span></div>
          <div style="display:flex; justify-content:space-between; font-size:18px; font-weight:700; color:var(--burgundy); border-top:1px solid var(--border-hairline); padding-top:10px;">
            <span>Payable Total</span>
            <span class="tabular"><?= e(formatINR($summary['grand_total'])) ?></span>
          </div>
        </div>

        <button type="submit" id="placeOrderBtn" class="btn-primary" style="width:100%; margin-top:20px;">Place Atelier Order</button>
        <p style="font-size:12px; color:#665852; margin:12px 0 0; line-height:1.55;">
          All prices and live inventory are locked and verified on the server during order placement on a First Come, First Served basis. Manual UPI/Bank UTR references are reviewed by our team before payment is marked verified. No card or PIN credentials are ever collected.
          View our <a href="privacy-policy.php" style="color:var(--burgundy); text-decoration:underline;">Privacy Policy</a>,
          <a href="shipping-returns.php" style="color:var(--burgundy); text-decoration:underline;">Shipping &amp; Returns</a>, and
          <a href="terms.php" style="color:var(--burgundy); text-decoration:underline;">Terms &amp; Conditions</a>.
        </p>
      </div>
    </form>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
