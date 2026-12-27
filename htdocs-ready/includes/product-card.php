<?php
/**
 * Reusable Luxury Product Card
 * Expects $p (product row with primary_image and category_name) and $wishlistIds (int[])
 */
$imgPath = $p['primary_image'] ?: 'assets/images/products/gold-necklace.jpg';
$isOrig  = isMadeToOrderGold($p);

if ($isOrig) {
    $metaParts = ['Real Gold', 'Made to Order'];
    if (!empty($p['gold_purity'])) {
        $metaParts[] = $p['gold_purity'];
    } elseif (!empty($p['design_style'])) {
        $metaParts[] = $p['design_style'];
    }
    $metaTxt = implode(' · ', $metaParts);
} else {
    $metaTxt = ($p['plating_type'] ?: 'Online Collection') . ' · Imitation Jewellery';
}
$inWish = in_array((int) $p['id'], $wishlistIds ?? [], true);
$productUrl = 'product.php?slug=' . urlencode($p['slug']);
$enquiryUrl = $productUrl . '#designEnquirySection';
?>
<article class="product-card">
  <a href="<?= e($productUrl) ?>" class="product-card-img-wrap">
    <img src="<?= e($imgPath) ?>" alt="<?= e($p['name'] . ' — RatnaMahal Jewellery') ?>" width="600" height="450" loading="lazy" decoding="async">
  </a>
  <div class="product-card-body">
    <div class="product-meta-line">
      <?= e($metaTxt) ?>
      <?php if ((int) $p['is_new_arrival'] === 1): ?> · New Arrival<?php elseif ((int) $p['is_bestseller'] === 1): ?> · Bestseller<?php endif; ?>
    </div>
    <h3 class="product-title">
      <a href="<?= e($productUrl) ?>"><?= e($p['name']) ?></a>
    </h3>
    <div style="font-size:12px; color:#665852;">SKU: <?= e($p['sku']) ?></div>

    <?php if ($isOrig): ?>
      <div class="product-price-row product-price-row--mto">
        <span class="product-price" style="font-size:16px; letter-spacing:0.02em;">Price on Request</span>
        <span class="mto-pill">Made to Order</span>
      </div>
      <div class="product-card-actions">
        <a href="<?= e($enquiryUrl) ?>" class="btn-primary product-card-btn product-card-btn--primary">Enquire About Design</a>
        <button type="button"
          class="btn-outline product-card-btn product-card-btn--secondary"
          data-quick-view="1"
          data-made-to-order="1"
          data-id="<?= (int) $p['id'] ?>"
          data-name="<?= e($p['name']) ?>"
          data-meta="<?= e($metaTxt . ' · SKU ' . $p['sku']) ?>"
          data-price="Price on Request · Made to Order"
          data-desc="<?= e($p['short_description'] ?: $p['description']) ?>"
          data-img="<?= e($imgPath) ?>"
          data-url="<?= e($productUrl) ?>"
          data-enquiry-url="<?= e($enquiryUrl) ?>">
          Quick View
        </button>
      </div>
    <?php else: ?>
      <div class="product-price-row">
        <span class="product-price tabular"><?= e(formatINR($p['price'])) ?></span>
        <?php if (!empty($p['compare_at_price']) && (float) $p['compare_at_price'] > (float) $p['price']): ?>
          <span class="product-compare tabular"><?= e(formatINR($p['compare_at_price'])) ?></span>
        <?php endif; ?>
      </div>
      <div class="product-card-actions">
        <form action="actions/cart-actions.php" method="post" class="product-card-action-form">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
          <input type="hidden" name="quantity" value="1">
          <button type="submit" class="btn-primary product-card-btn product-card-btn--primary">Add to Bag</button>
        </form>
        <button type="button"
          class="btn-outline product-card-btn product-card-btn--secondary"
          data-quick-view="1"
          data-made-to-order="0"
          data-id="<?= (int) $p['id'] ?>"
          data-name="<?= e($p['name']) ?>"
          data-meta="<?= e($metaTxt . ' · SKU ' . $p['sku']) ?>"
          data-price="<?= e(formatINR($p['price'])) ?>"
          data-desc="<?= e($p['short_description'] ?: $p['description']) ?>"
          data-img="<?= e($imgPath) ?>"
          data-url="<?= e($productUrl) ?>">
          Quick View
        </button>
      </div>
    <?php endif; ?>

    <?php if (!empty($showWishlistRemove)): ?>
      <form action="actions/wishlist-actions.php" method="post" class="wishlist-remove-form">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="remove">
        <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
        <button type="submit" class="btn-outline wishlist-remove-btn">Remove from Wishlist</button>
      </form>
    <?php endif; ?>
  </div>
</article>
