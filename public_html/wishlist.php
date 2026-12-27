<?php
require_once __DIR__ . '/includes/functions.php';
$customer = requireCustomerLogin();
$stmt = getDB()->prepare(
    'SELECT p.*, c.name AS category_name,
     (SELECT image_path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.is_primary DESC LIMIT 1) AS primary_image
     FROM wishlists w
     INNER JOIN products p ON p.id = w.product_id
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE w.customer_id = ? AND p.is_active = 1 ORDER BY w.id DESC'
);
$stmt->execute([(int) $customer['id']]);
$products = $stmt->fetchAll();
$wishlistIds = array_map(fn($r) => (int) $r['id'], $products);
$showWishlistRemove = true;
$pageTitle = 'Saved Wishlist — RatnaMahal';
$pageRobots = 'noindex, nofollow';
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <div class="section-head" style="margin-bottom:24px;">
      <div>
        <div class="section-kicker">Curated Favourites</div>
        <h1 class="section-title" style="margin:0;">Your Saved Wishlist</h1>
      </div>
      <a href="shop.php" class="btn-outline">Continue Shopping</a>
    </div>
    <?php if (empty($products)): ?>
      <div style="background:#fff; border:1px solid var(--border-hairline); border-radius:8px; padding:42px; text-align:center;">
        <p style="color:#665852; margin:0 0 18px;">Your wishlist is currently empty. Browse our collections to curate your favourites.</p>
        <a href="shop.php" class="btn-primary">Continue Shopping</a>
      </div>
    <?php else: ?>
      <div class="product-grid">
        <?php foreach ($products as $p): ?>
          <?php include __DIR__ . '/includes/product-card.php'; ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
