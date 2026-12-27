<?php
require_once __DIR__ . '/includes/functions.php';
releaseExpiredUnverifiedReservations();
$summary = calculateCartSummary();
$pageTitle = 'Shopping Bag — RatnaMahal';
$pageRobots = 'noindex, nofollow';
include __DIR__ . '/includes/header.php';
?>
<section class="section" style="padding-top:40px;">
  <div class="container">
    <div class="section-head" style="margin-bottom:24px;">
      <div>
        <div class="section-kicker">Online Store Bag</div>
        <h1 class="section-title" style="margin:0;">Your Shopping Bag</h1>
      </div>
      <a href="shop.php" class="btn-outline">Continue Shopping</a>
    </div>

    <?php if (!empty($summary['coupon_notice'])): ?>
      <div class="alert alert-warning" id="cartCouponNotice"><?= e($summary['coupon_notice']) ?></div>
    <?php else: ?>
      <div class="alert alert-warning" id="cartCouponNotice" style="display:none;"></div>
    <?php endif; ?>

    <div class="alert alert-error" id="cartStockBanner" style="<?= $summary['has_stock_issue'] ? '' : 'display:none;' ?>">
      Some items in your bag exceed current atelier stock. Please update quantities before checkout.
    </div>

    <?php if (empty($summary['items'])): ?>
      <div style="background:#fff; border:1px solid var(--border-hairline); border-radius:8px; padding:48px; text-align:center;">
        <h3 class="display-font" style="font-size:26px; margin:0 0 10px;">Your Atelier Bag is Empty</h3>
        <p style="color:#665852; margin:0 0 22px;">Add ready-to-ship Imitation Jewellery creations to your bag, or explore our Made-to-Order Real Gold gallery to request a bespoke quote.</p>
        <div style="display:flex; justify-content:center; gap:12px; flex-wrap:wrap;">
          <a href="shop.php" class="btn-primary">Continue Shopping</a>
          <a href="shop.php?department=imitation_gold" class="btn-outline">Shop Imitation Jewellery</a>
          <a href="shop.php?department=original_gold" class="btn-outline">Explore Real Gold Designs</a>
        </div>
      </div>
    <?php else: ?>
      <div class="split-bag-grid">
        <div id="cartItemsContainer" style="background:#fff; border:1px solid var(--border-hairline); border-radius:8px; overflow:hidden;">
          <div style="overflow-x:auto;">
            <table class="luxury-table" style="border:none;">
              <thead>
                <tr>
                  <th>Creation</th>
                  <th>Unit Price</th>
                  <th>Quantity</th>
                  <th>Total</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($summary['items'] as $item): ?>
                  <?php
                    $itemId    = (int) $item['cart_item_id'];
                    $itemQty   = max(1, (int) $item['quantity']);
                    $maxStock  = max(1, (int) $item['stock_available']);
                    $outOfStk  = (int) $item['stock_available'] <= 0;
                  ?>
                  <tr data-cart-row="<?= $itemId ?>">
                    <td>
                      <div style="display:flex; align-items:center; gap:12px;">
                        <img src="<?= e($item['primary_image'] ?: 'assets/images/products/gold-necklace.jpg') ?>" alt="<?= e($item['name']) ?>" style="width:64px; height:48px; object-fit:cover; border-radius:4px; flex-shrink:0;">
                        <div>
                          <a href="product.php?slug=<?= urlencode($item['slug']) ?>" style="font-weight:600; color:var(--espresso);"><?= e($item['name']) ?></a>
                          <div style="font-size:12px; color:#665852;">
                            <?= $item['department'] === 'original_gold' ? e($item['gold_purity'] . ' Gold') : 'Imitation Jewellery' ?> · SKU <?= e($item['sku']) ?>
                          </div>
                          <div style="font-size:12px; color:#665852;" data-item-stock-label="<?= $itemId ?>">
                            <?php if ($outOfStk): ?>
                              <span style="color:#991B1B; font-weight:600;">Currently out of stock</span>
                            <?php elseif ($item['insufficient_stock']): ?>
                              <span style="color:#991B1B; font-weight:600;">Only <?= (int) $item['stock_available'] ?> left in stock</span>
                            <?php else: ?>
                              In stock (<?= (int) $item['stock_available'] ?> available)
                            <?php endif; ?>
                          </div>
                        </div>
                      </div>
                    </td>
                    <td class="tabular"><?= e(formatINR($item['unit_price'])) ?></td>
                    <td>
                      <form action="actions/cart-actions.php" method="post" class="cart-qty-form" data-qty-form="1" data-item-id="<?= $itemId ?>" data-max-stock="<?= (int) $item['stock_available'] ?>" style="margin:0;">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="cart_item_id" value="<?= $itemId ?>">
                        <div class="qty-stepper">
                          <button type="button" class="qty-step-btn" data-qty-minus="1" aria-label="Decrease quantity" <?= ($itemQty <= 1 || $outOfStk) ? 'disabled' : '' ?>>&minus;</button>
                          <input
                            type="number"
                            name="quantity"
                            value="<?= $itemQty ?>"
                            min="1"
                            max="<?= $maxStock ?>"
                            inputmode="numeric"
                            class="qty-step-input tabular"
                            data-qty-input="1"
                            data-committed-qty="<?= $itemQty ?>"
                            aria-label="Quantity for <?= e($item['name']) ?>"
                            <?= $outOfStk ? 'disabled' : '' ?>
                          >
                          <button type="button" class="qty-step-btn" data-qty-plus="1" aria-label="Increase quantity" <?= ($itemQty >= (int) $item['stock_available'] || $outOfStk) ? 'disabled' : '' ?>>+</button>
                        </div>
                        <noscript>
                          <button type="submit" class="btn-outline" style="padding:5px 10px; font-size:12px; margin-top:6px;">Update</button>
                        </noscript>
                        <div class="qty-feedback" data-qty-feedback="<?= $itemId ?>" aria-live="polite"></div>
                      </form>
                    </td>
                    <td class="tabular"><strong data-line-total="<?= $itemId ?>"><?= e(formatINR($item['line_total'])) ?></strong></td>
                    <td>
                      <form action="actions/cart-actions.php" method="post" style="margin:0;">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="remove">
                        <input type="hidden" name="cart_item_id" value="<?= $itemId ?>">
                        <button type="submit" class="btn-outline" style="padding:6px 10px; font-size:12px; color:#991B1B; border-color:#FECACA;">Remove</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <div style="padding:16px 20px; border-top:1px solid var(--border-hairline); background:#FAF7F2; display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
            <a href="shop.php" class="btn-outline">&larr; Continue Shopping</a>
            <div style="display:flex; gap:12px; flex-wrap:wrap; font-size:13px;">
              <a href="shop.php?department=imitation_gold" style="color:var(--burgundy); font-weight:600; text-decoration:underline;">Browse Imitation Jewellery</a>
              <span style="color:#B0A39A;">·</span>
              <a href="shop.php?department=original_gold" style="color:var(--burgundy); font-weight:600; text-decoration:underline;">Explore Real Gold Designs</a>
            </div>
          </div>
        </div>

        <div style="background:#fff; border:1px solid var(--border-gold); border-radius:8px; padding:24px;">
          <h3 class="display-font" style="font-size:24px; margin:0 0 16px;">Order Summary</h3>

          <form action="actions/cart-actions.php" method="post" style="display:flex; gap:8px; margin-bottom:20px;">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="apply_coupon">
            <input type="text" name="coupon_code" value="<?= e($summary['coupon']['code'] ?? '') ?>" placeholder="Privilege / Coupon Code" class="form-control">
            <button type="submit" class="btn-outline">Apply</button>
          </form>

          <div style="display:grid; gap:10px; font-size:14px; border-top:1px solid var(--border-hairline); padding-top:14px;">
            <div style="display:flex; justify-content:space-between;"><span>Subtotal</span><span class="tabular" id="cartSubtotal"><?= e(formatINR($summary['subtotal'])) ?></span></div>
            <div id="cartDiscountRow" style="<?= $summary['discount'] > 0 ? 'display:flex;' : 'display:none;' ?> justify-content:space-between; color:#065F46;">
              <span id="cartDiscountLabel">Privilege Discount<?= !empty($summary['coupon']['code']) ? ' (' . e($summary['coupon']['code']) . ')' : '' ?></span>
              <span class="tabular" id="cartDiscountValue">-<?= e(formatINR($summary['discount'])) ?></span>
            </div>
            <div style="display:flex; justify-content:space-between;"><span>Applicable GST</span><span class="tabular" id="cartTaxTotal"><?= e(formatINR($summary['tax_total'])) ?></span></div>
            <div style="display:flex; justify-content:space-between;">
              <span>Insured Shipping</span>
              <span class="tabular" id="cartShippingCharge"><?= $summary['shipping_charge'] > 0 ? e(formatINR($summary['shipping_charge'])) : 'Complimentary' ?></span>
            </div>
            <div style="display:flex; justify-content:space-between; font-size:18px; font-weight:700; color:var(--burgundy); border-top:1px solid var(--border-hairline); padding-top:12px; margin-top:4px;">
              <span>Grand Total</span>
              <span class="tabular" id="cartGrandTotal"><?= e(formatINR($summary['grand_total'])) ?></span>
            </div>
          </div>

          <div id="cartCheckoutActionWrap" style="margin-top:20px; display:grid; gap:10px;">
            <?php if ($summary['has_stock_issue']): ?>
              <button type="button" id="cartCheckoutDisabledBtn" disabled class="btn-primary" style="width:100%; opacity:0.6; cursor:not-allowed;">Adjust Quantities to Proceed</button>
              <a href="checkout.php" id="cartCheckoutLinkBtn" class="btn-primary" style="width:100%; display:none;">Proceed to Checkout</a>
            <?php else: ?>
              <button type="button" id="cartCheckoutDisabledBtn" disabled class="btn-primary" style="width:100%; opacity:0.6; cursor:not-allowed; display:none;">Adjust Quantities to Proceed</button>
              <a href="checkout.php" id="cartCheckoutLinkBtn" class="btn-primary" style="width:100%;">Proceed to Checkout</a>
            <?php endif; ?>
            <a href="shop.php" class="btn-outline" style="width:100%;">Continue Shopping</a>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
