<?php
require_once __DIR__ . '/includes/functions.php';
$pdo = getDB();

$slug = trim((string) ($_GET['slug'] ?? ''));
$stmt = $pdo->prepare('SELECT p.*, c.name AS category_name, c.slug AS category_slug FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.slug = ? AND p.is_active = 1 LIMIT 1');
$stmt->execute([$slug]);
$product = $stmt->fetch();

if (!$product) {
    $brand = getBrandIdentity();
    http_response_code(404);
    $pageTitle  = 'Product Not Found — ' . $brand['name'];
    $pageRobots = 'noindex, nofollow';
    include __DIR__ . '/includes/header.php';
    ?>
    <section class="section">
      <div class="container" style="max-width:620px; text-align:center;">
        <div style="background:#fff; border:1px solid var(--border-gold); border-radius:8px; padding:44px 30px;">
          <div style="font-size:12px; letter-spacing:0.16em; text-transform:uppercase; color:var(--gold-dark); font-weight:700; margin-bottom:10px;">404 · Product Not Found</div>
          <h1 class="display-font" style="font-size:34px; margin:0 0 12px; color:var(--burgundy);">This Jewellery Piece Is Unavailable</h1>
          <p style="font-size:15px; color:#5A4B45; margin:0 0 26px; line-height:1.6;">
            The jewellery item you are looking for may have moved or is no longer active. Explore our current Made-to-Order Real Gold designs and online Imitation Jewellery collection below.
          </p>
          <div style="display:flex; gap:12px; justify-content:center; flex-wrap:wrap;">
            <a href="shop.php" class="btn-primary">Browse Jewellery Store</a>
            <a href="index.php" class="btn-outline">Return to Homepage</a>
          </div>
        </div>
      </div>
    </section>
    <?php
    include __DIR__ . '/includes/footer.php';
    exit;
}

// Increment views & track recently viewed in session
$pdo->prepare('UPDATE products SET views_count = views_count + 1 WHERE id = ?')->execute([(int) $product['id']]);
startSecureSession();
$_SESSION['recently_viewed'] = array_values(array_unique(array_merge([(int) $product['id']], $_SESSION['recently_viewed'] ?? [])));
$_SESSION['recently_viewed'] = array_slice($_SESSION['recently_viewed'], 0, 5);

$images = getProductImages((int) $product['id']);
if (empty($images)) {
    $images = [['image_path' => 'assets/images/products/gold-necklace.jpg', 'alt_text' => $product['name']]];
}
$videos = getProductVideos((int) $product['id']);

$isOrig = isMadeToOrderGold($product);
$loggedInCustomer = currentCustomer();

$revStmt = $pdo->prepare('SELECT * FROM reviews WHERE product_id = ? AND is_approved = 1 ORDER BY id DESC');
$revStmt->execute([(int) $product['id']]);
$reviews = $revStmt->fetchAll();

$relStmt = $pdo->prepare(
    'SELECT p.*, (SELECT image_path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.is_primary DESC LIMIT 1) AS primary_image
     FROM products p WHERE p.is_active=1 AND p.category_id = ? AND p.id != ? LIMIT 4'
);
$relStmt->execute([(int) $product['category_id'], (int) $product['id']]);
$related = $relStmt->fetchAll();

$wishlistIds = getCustomerWishlistIds();
$inWish = in_array((int) $product['id'], $wishlistIds, true);
$brand = getBrandIdentity();
$pageTitle = $product['name'] . ' — ' . ($isOrig ? 'Real Gold (Made to Order)' : 'Imitation Jewellery') . ' | ' . $brand['name'];
$rawSeoDesc = trim(strip_tags((string) ($product['short_description'] ?: $product['description'] ?: '')));
if ($rawSeoDesc === '') {
    $rawSeoDesc = $isOrig
        ? ($product['name'] . ' — Made-to-order genuine gold jewellery design by ' . $brand['real_gold_title'] . ', Ahmedabad. Price on Request.')
        : ($product['name'] . ' — Buy online at ' . formatINR($product['price']) . ' from ' . $brand['imitation_title'] . '.');
}
$pageDescription = mb_substr($rawSeoDesc, 0, 160);
$pageCanonical   = 'product.php?slug=' . rawurlencode((string) $product['slug']);
$pageOgType      = 'product';
$pageOgImage     = (string) ($images[0]['image_path'] ?? 'assets/images/products/gold-necklace.jpg');

$deptTitle = $isOrig ? 'Real Gold Jewellery' : 'Imitation Jewellery';
$deptUrl   = 'shop.php?department=' . rawurlencode((string) $product['department']);
$breadcrumbs = [
    ['name' => 'Home', 'url' => ''],
    ['name' => $deptTitle, 'url' => $deptUrl],
];
if (!empty($product['category_name']) && !empty($product['category_slug'])) {
    $breadcrumbs[] = ['name' => (string) $product['category_name'], 'url' => 'category.php?slug=' . rawurlencode((string) $product['category_slug'])];
}
$breadcrumbs[] = ['name' => (string) $product['name'], 'url' => $pageCanonical];

$schemaImages = [];
foreach ($images as $im) {
    if (!empty($im['image_path'])) {
        $schemaImages[] = buildAbsoluteUrl((string) $im['image_path']);
    }
}

$productSchema = [
    '@type'       => 'Product',
    'name'        => (string) $product['name'],
    'sku'         => (string) $product['sku'],
    'description' => $rawSeoDesc,
    'url'         => buildAbsoluteUrl($pageCanonical),
    'image'       => $schemaImages,
    'brand'       => [
        '@type' => 'Brand',
        'name'  => $brand['name'],
    ],
];
if (!empty($product['category_name'])) {
    $productSchema['category'] = (string) $product['category_name'];
}
if ($isOrig) {
    // Real Gold is strictly Made to Order / Price on Request: never emit fake price or price: 0 Offer
    $productSchema['material'] = trim('Gold ' . (string) ($product['gold_purity'] ?? ''));
} else {
    $productSchema['offers'] = [
        '@type'         => 'Offer',
        'url'           => buildAbsoluteUrl($pageCanonical),
        'priceCurrency' => 'INR',
        'price'         => number_format((float) $product['price'], 2, '.', ''),
        'availability'  => ((int) $product['stock_qty'] > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock'),
        'itemCondition' => 'https://schema.org/NewCondition',
        'seller'        => [
            '@type' => 'Organization',
            'name'  => $brand['name'],
        ],
    ];
}
if (!empty($reviews)) {
    $ratingSum = 0;
    $reviewNodes = [];
    foreach ($reviews as $rev) {
        $rVal = max(1, min(5, (int) $rev['rating']));
        $ratingSum += $rVal;
        $reviewNodes[] = [
            '@type'        => 'Review',
            'author'       => ['@type' => 'Person', 'name' => (string) $rev['reviewer_name']],
            'datePublished'=> date('Y-m-d', strtotime((string) $rev['created_at'])),
            'reviewBody'   => (string) $rev['comment'],
            'reviewRating' => [
                '@type'       => 'Rating',
                'ratingValue' => $rVal,
                'bestRating'  => 5,
                'worstRating' => 1,
            ],
        ];
    }
    $productSchema['aggregateRating'] = [
        '@type'       => 'AggregateRating',
        'ratingValue' => round($ratingSum / count($reviews), 1),
        'reviewCount' => count($reviews),
    ];
    $productSchema['review'] = $reviewNodes;
}

$pageSchemaGraph = [
    buildBreadcrumbSchema($breadcrumbs),
    $productSchema,
];

$waProductRealGold = buildWhatsAppUrl(
    $brand['real_gold_phone'],
    'Hello ' . $brand['real_gold_title'] . ', I would like to enquire about this made-to-order gold design: ' . $product['name'] . ' (SKU: ' . $product['sku'] . '). Please share customization options and a personalized quotation.'
);
$waProductImit1 = buildWhatsAppUrl(
    $brand['imitation_contact_1_phone'],
    'Hello ' . $brand['imitation_contact_1_name'] . ', I have a question regarding ' . $product['name'] . ' (SKU: ' . $product['sku'] . ') from ' . $brand['imitation_title'] . '.'
);
$waProductImit2 = buildWhatsAppUrl(
    $brand['imitation_contact_2_phone'],
    'Hello ' . $brand['imitation_contact_2_name'] . ', I have a question regarding ' . $product['name'] . ' (SKU: ' . $product['sku'] . ') from ' . $brand['imitation_title'] . '.'
);

include __DIR__ . '/includes/header.php';
?>
<section class="section" style="padding-top:38px;">
  <div class="container">
    <nav class="breadcrumb-nav" aria-label="Breadcrumb">
      <a href="index.php">Home</a>
      <span class="breadcrumb-sep">/</span>
      <a href="<?= e($deptUrl) ?>"><?= e($deptTitle) ?></a>
      <?php if (!empty($product['category_name']) && !empty($product['category_slug'])): ?>
        <span class="breadcrumb-sep">/</span>
        <a href="category.php?slug=<?= urlencode((string) $product['category_slug']) ?>"><?= e($product['category_name']) ?></a>
      <?php endif; ?>
      <span class="breadcrumb-sep">/</span>
      <span aria-current="page"><?= e($product['name']) ?></span>
    </nav>

    <div class="pdp-grid">
      <div>
        <div id="pdpMainImageBox" class="pdp-main-img-box">
          <img id="pdpMainImage" src="<?= e($images[0]['image_path']) ?>" alt="<?= e($images[0]['alt_text'] ?? $product['name']) ?>" width="800" height="600" fetchpriority="high" decoding="async">
          <video id="pdpMainVideo" controls playsinline muted loop preload="metadata" style="display:none;"></video>
        </div>
        <?php if (count($images) + count($videos) > 1): ?>
          <div class="pdp-thumbs">
            <?php foreach ($images as $idx => $img): ?>
              <button type="button" class="pdp-thumb <?= $idx === 0 ? 'active' : '' ?>" data-type="image" data-src="<?= e($img['image_path']) ?>">
                <img src="<?= e($img['image_path']) ?>" alt="<?= e($img['alt_text'] ?? $product['name']) ?>" width="76" height="60" loading="lazy" decoding="async">
              </button>
            <?php endforeach; ?>
            <?php foreach ($videos as $vIdx => $vid): ?>
              <button type="button" class="pdp-thumb pdp-thumb-video" data-type="video" data-src="<?= e($vid['video_path']) ?>" aria-label="Play product video <?= $vIdx + 1 ?>">
                <video src="<?= e($vid['video_path']) ?>" muted playsinline preload="metadata"></video>
                <span class="pdp-video-label">Video</span>
              </button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div>
        <div style="font-size:12px; text-transform:uppercase; letter-spacing:0.1em; color:var(--burgundy);">
          <?php if ($isOrig): ?>
            <?= e($brand['real_gold_title']) ?> · Made to Order<?= !empty($product['gold_purity']) ? ' · ' . e($product['gold_purity']) : '' ?> · SKU <?= e($product['sku']) ?>
          <?php else: ?>
            <?= e($brand['imitation_title']) ?> · <?= e($product['plating_type'] ?: 'Online Collection') ?> · SKU <?= e($product['sku']) ?>
          <?php endif; ?>
        </div>
        <h1 class="display-font" style="font-size:38px; line-height:1.12; margin:8px 0 12px;"><?= e($product['name']) ?></h1>

        <?php if ($isOrig): ?>
          <div style="display:flex; flex-wrap:wrap; align-items:center; gap:12px; margin-bottom:16px;">
            <span class="display-font" style="font-size:28px; font-weight:700; color:var(--burgundy);">Price on Request</span>
            <span style="font-size:12px; text-transform:uppercase; letter-spacing:0.08em; color:#8B651A; background:#FBF5E6; border:1px solid rgba(200,155,60,0.5); padding:4px 10px; border-radius:4px; font-weight:600;">Made to Order</span>
          </div>

          <p style="color:#3C302B; margin:0 0 16px;"><?= nl2br(e($product['description'] ?: $product['short_description'])) ?></p>

          <div style="font-size:13px; margin-bottom:20px; color:#5A4322; background:#FBF7EE; border:1px solid rgba(200,155,60,0.4); border-radius:6px; padding:12px 14px;">
            <strong>Contact for Customization:</strong> Our real gold jewellery is available on a made-to-order basis. Enquire about this design to discuss purity, weight, customization, and receive a personalized quotation.
          </div>

          <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:24px;">
            <a href="#designEnquirySection" class="btn-primary">Enquire About This Design</a>
            <a href="<?= e($waProductRealGold) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">WhatsApp for Customization</a>
            <form action="actions/wishlist-actions.php" method="post" style="margin:0;">
              <?= csrfField() ?>
              <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
              <button type="submit" class="btn-outline" style="font-size:13px; padding:10px 16px;">
                <?= $inWish ? 'Saved in Wishlist' : 'Save to Wishlist' ?>
              </button>
            </form>
          </div>

          <?php
            $specRows = [];
            $specRows[] = ['Craftsmanship', 'Made to Order — Genuine Gold'];
            if (!empty($product['category_name'])) {
                $specRows[] = ['Category', $product['category_name']];
            }
            if (!empty($product['gold_purity'])) {
                $specRows[] = ['Reference Purity', $product['gold_purity']];
            }
            if (!empty($product['weight_notes'])) {
                $specRows[] = ['Approximate Weight Reference', $product['weight_notes']];
            } elseif ((float) $product['net_gold_weight_grams'] > 0) {
                $specRows[] = ['Approximate Gold Weight', number_format((float) $product['net_gold_weight_grams'], 2) . 'g'];
            }
            if (!empty($product['design_style'])) {
                $specRows[] = ['Design Style', $product['design_style']];
            }
            if (!empty($product['hallmark_huid'])) {
                $specRows[] = ['Hallmark / HUID', $product['hallmark_huid']];
            }
            if (!empty($product['certification_info'])) {
                $specRows[] = ['Certification', $product['certification_info']];
            }
          ?>
          <div style="background:#fff; border:1px solid var(--border-gold); border-radius:8px; padding:20px; margin-bottom:20px;">
            <h3 class="display-font" style="font-size:22px; margin:0 0 12px;">Design Specifications</h3>
            <table class="luxury-table" style="border:none;">
              <?php foreach ($specRows as [$label, $val]): ?>
                <tr><td><?= e($label) ?></td><td><strong><?= e($val) ?></strong></td></tr>
              <?php endforeach; ?>
            </table>
          </div>
        <?php else: ?>
          <div style="display:flex; align-items:baseline; gap:14px; margin-bottom:16px;">
            <span class="tabular" style="font-size:28px; font-weight:700; color:var(--burgundy);"><?= e(formatINR($product['price'])) ?></span>
            <?php if (!empty($product['compare_at_price']) && (float) $product['compare_at_price'] > (float) $product['price']): ?>
              <span class="tabular" style="font-size:16px; color:#665852; text-decoration:line-through;"><?= e(formatINR($product['compare_at_price'])) ?></span>
            <?php endif; ?>
            <span style="font-size:12px; color:#665852;">(+ <?= e((string) $product['gst_percent']) ?>% GST at checkout)</span>
          </div>

          <p style="color:#3C302B; margin:0 0 20px;"><?= nl2br(e($product['description'] ?: $product['short_description'])) ?></p>

          <div style="font-size:13px; margin-bottom:20px; color:<?= $product['stock_qty'] > 0 ? '#065F46' : '#991B1B' ?>; font-weight:600;">
            Availability: <?= $product['stock_qty'] > 0 ? 'In Stock (' . (int) $product['stock_qty'] . ' available)' : 'Currently Out of Stock' ?>
          </div>

          <form action="actions/cart-actions.php" method="post" style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:14px;">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
            <input type="number" name="quantity" value="1" min="1" max="<?= max(1, (int) $product['stock_qty']) ?>" class="form-control" style="width:90px;">
            <button type="submit" class="btn-primary" <?= $product['stock_qty'] <= 0 ? 'disabled' : '' ?>>Add to Shopping Bag</button>
            <button type="submit" name="buy_now" value="1" class="btn-gold" <?= $product['stock_qty'] <= 0 ? 'disabled' : '' ?>>Buy Now</button>
          </form>

          <form action="actions/wishlist-actions.php" method="post" style="margin-bottom:28px;">
            <?= csrfField() ?>
            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
            <button type="submit" class="btn-outline" style="font-size:13px; padding:8px 16px;">
              <?= $inWish ? 'Saved in Wishlist (Remove)' : 'Save to Wishlist' ?>
            </button>
          </form>

          <div style="background:#fff; border:1px solid var(--border-gold); border-radius:8px; padding:20px; margin-bottom:20px;">
            <h3 class="display-font" style="font-size:22px; margin:0 0 12px;">Imitation Craft Specifications</h3>
            <table class="luxury-table" style="border:none;">
              <?php if (!empty($product['imitation_material'])): ?>
                <tr><td>Base Material</td><td><?= e($product['imitation_material']) ?></td></tr>
              <?php endif; ?>
              <?php if (!empty($product['plating_type'])): ?>
                <tr><td>Plating Type</td><td><?= e($product['plating_type']) ?></td></tr>
              <?php endif; ?>
              <?php if (!empty($product['colour'])): ?>
                <tr><td>Colour &amp; Finish</td><td><?= e($product['colour']) ?></td></tr>
              <?php endif; ?>
              <?php if (!empty($product['size_info'])): ?>
                <tr><td>Dimensions / Size</td><td><?= e($product['size_info']) ?></td></tr>
              <?php endif; ?>
              <?php if ((float) $product['imitation_weight_grams'] > 0): ?>
                <tr><td>Approximate Weight</td><td class="tabular"><?= e((string) $product['imitation_weight_grams']) ?>g</td></tr>
              <?php endif; ?>
              <?php if (!empty($product['design_style'])): ?>
                <tr><td>Design Style</td><td><?= e($product['design_style']) ?></td></tr>
              <?php endif; ?>
              <?php if (!empty($product['stone_details'])): ?>
                <tr><td>Stone Details</td><td><?= e($product['stone_details']) ?></td></tr>
              <?php endif; ?>
              <?php if (!empty($product['care_instructions'])): ?>
                <tr><td>Care Instructions</td><td><?= e($product['care_instructions']) ?></td></tr>
              <?php endif; ?>
            </table>
          </div>
        <?php endif; ?>

        <?php if ($isOrig): ?>
          <div style="font-size:13px; color:#4A3E39; padding:14px 16px; background:var(--bg-cream); border-radius:6px; display:grid; gap:6px;">
            <div><strong><?= e($brand['real_gold_title']) ?>:</strong> Made to Order · Price on Request · Contact for Customization.</div>
            <div><strong>Direct Contact:</strong> <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['real_gold_phone'])) ?>" class="tabular" style="color:var(--burgundy); font-weight:600;"><?= e($brand['real_gold_phone']) ?></a> · Business Location: <?= e($brand['real_gold_location']) ?></div>
          </div>
        <?php else: ?>
          <div style="font-size:13px; color:#4A3E39; padding:14px 16px; background:var(--bg-cream); border-radius:6px; display:grid; gap:8px;">
            <div><strong><?= e($brand['imitation_title']) ?> (Online Store):</strong> Need help with this design? Contact our Imitation Jewellery team directly on WhatsApp:</div>
            <div style="display:flex; gap:10px; flex-wrap:wrap;">
              <a href="<?= e($waProductImit1) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp" style="padding:7px 12px; font-size:12px;">WhatsApp <?= e($brand['imitation_contact_1_name']) ?> (<?= e($brand['imitation_contact_1_phone']) ?>)</a>
              <a href="<?= e($waProductImit2) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp" style="padding:7px 12px; font-size:12px;">WhatsApp <?= e($brand['imitation_contact_2_name']) ?> (<?= e($brand['imitation_contact_2_phone']) ?>)</a>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($isOrig): ?>
      <!-- Bespoke Real Gold Quote & Design Enquiry Form -->
      <div id="designEnquirySection" style="margin-top:56px; background:#fff; border:1px solid var(--border-gold); border-radius:10px; padding:32px; box-shadow:0 8px 28px rgba(74,14,27,0.06);">
        <div style="max-width:860px;">
          <div class="section-kicker" style="margin-bottom:6px;"><?= e($brand['real_gold_title']) ?> · Made to Order</div>
          <h2 class="display-font" style="font-size:32px; margin:0 0 8px; color:var(--burgundy);">Enquire About This Design — <?= e($product['name']) ?></h2>
          <p style="font-size:14px; color:#5A4D47; margin:0 0 18px;">
            <?= e($brand['real_gold_description']) ?>
          </p>
          <div class="online-notice-bar" style="margin-bottom:22px; display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
            <div>
              <strong>Real Gold Contact:</strong> <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['real_gold_phone'])) ?>" class="tabular" style="color:var(--burgundy); font-weight:700;"><?= e($brand['real_gold_phone']) ?></a>
              <span style="display:block; font-size:12px; color:#665852;">Business Location: <?= e($brand['real_gold_location']) ?></span>
            </div>
            <a href="<?= e($waProductRealGold) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">WhatsApp About This Design</a>
          </div>

          <form action="actions/enquiry-actions.php" method="post" style="display:grid; gap:16px;">
            <?= csrfField() ?>
            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
            <input type="hidden" name="slug" value="<?= e($product['slug']) ?>">

            <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:14px;">
              <div>
                <label style="font-size:13px; font-weight:600; display:block; margin-bottom:6px;">Customer Name *</label>
                <input type="text" name="customer_name" required maxlength="120" value="<?= e($loggedInCustomer['full_name'] ?? '') ?>" placeholder="Your full name" class="form-control">
              </div>
              <div>
                <label style="font-size:13px; font-weight:600; display:block; margin-bottom:6px;">Contact Number *</label>
                <input type="tel" name="contact_number" required maxlength="24" value="<?= e($loggedInCustomer['phone'] ?? '') ?>" placeholder="+91 98XXXXXXXX" class="form-control">
              </div>
              <div>
                <label style="font-size:13px; font-weight:600; display:block; margin-bottom:6px;">Email (Optional)</label>
                <input type="email" name="email" maxlength="160" value="<?= e($loggedInCustomer['email'] ?? '') ?>" placeholder="you@example.com" class="form-control">
              </div>
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:14px;">
              <div>
                <label style="font-size:13px; font-weight:600; display:block; margin-bottom:6px;">Design Reference</label>
                <input type="text" value="<?= e($product['name'] . ' (' . $product['sku'] . ')') ?>" readonly class="form-control" style="background:var(--bg-cream); color:#4A3E39;">
              </div>
              <div>
                <label style="font-size:13px; font-weight:600; display:block; margin-bottom:6px;">Preferred Purity (Optional)</label>
                <select name="preferred_purity" class="form-control">
                  <option value="">Discuss with Atelier</option>
                  <?php foreach (['22K', '18K', '20K', '24K'] as $purOpt): ?>
                    <option value="<?= $purOpt ?>" <?= ($product['gold_purity'] ?? '') === $purOpt ? 'selected' : '' ?>><?= $purOpt ?> Gold</option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div>
                <label style="font-size:13px; font-weight:600; display:block; margin-bottom:6px;">Approx. Weight Preference (Optional)</label>
                <input type="text" name="approx_weight" maxlength="80" placeholder="e.g. 20g – 25g, or Flexible" class="form-control">
              </div>
            </div>

            <div>
              <label style="font-size:13px; font-weight:600; display:block; margin-bottom:6px;">Size or Customization Requirements (Optional)</label>
              <input type="text" name="customization_notes" maxlength="500" placeholder="e.g. Bangle size 2.4, adjustable dori length, matching earrings, stone colour preference..." class="form-control">
            </div>

            <div>
              <label style="font-size:13px; font-weight:600; display:block; margin-bottom:6px;">Additional Message (Optional)</label>
              <textarea name="message" rows="3" maxlength="1500" placeholder="Tell us your occasion date, preferred call time, or any questions about this design..." class="form-control"></textarea>
            </div>

            <div style="display:flex; gap:14px; align-items:center; flex-wrap:wrap;">
              <button type="submit" class="btn-primary">Submit Quote Enquiry</button>
              <span style="font-size:12px; color:#665852;">No payment required now. Our atelier team responds personally with your custom quotation.</span>
            </div>
          </form>
        </div>
      </div>
    <?php endif; ?>

    <!-- Customer Reviews -->
    <div style="margin-top:64px; border-top:1px solid var(--border-hairline); padding-top:42px;">
      <div class="pdp-grid">
        <div>
          <h2 class="display-font" style="font-size:28px; margin:0 0 18px;">Client Reviews (<?= count($reviews) ?>)</h2>
          <?php if (empty($reviews)): ?>
            <p style="color:#665852;">Be the first customer to review this creation.</p>
          <?php else: ?>
            <div style="display:grid; gap:14px;">
              <?php foreach ($reviews as $rev): ?>
                <div style="background:#fff; border:1px solid var(--border-hairline); border-radius:8px; padding:18px;">
                  <div style="font-weight:600; color:var(--burgundy);"><?= e($rev['title'] ?: 'Verified Client Review') ?> · <?= (int) $rev['rating'] ?>/5</div>
                  <p style="margin:8px 0; font-size:14px;"><?= e($rev['comment']) ?></p>
                  <div style="font-size:12px; color:#665852;"><?= e($rev['reviewer_name']) ?> · <?= e(date('d M Y', strtotime($rev['created_at']))) ?></div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
        <div>
          <h3 class="display-font" style="font-size:24px; margin:0 0 14px;">Submit Your Review</h3>
          <form action="actions/review-actions.php" method="post" style="background:#fff; border:1px solid var(--border-hairline); border-radius:8px; padding:22px; display:grid; gap:12px;">
            <?= csrfField() ?>
            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
            <input type="hidden" name="slug" value="<?= e($product['slug']) ?>">
            <input type="text" name="reviewer_name" required placeholder="Your Full Name" class="form-control">
            <select name="rating" class="form-control">
              <option value="5">5 Stars — Exceptional</option>
              <option value="4">4 Stars — Very Good</option>
              <option value="3">3 Stars — Satisfactory</option>
              <option value="2">2 Stars — Fair</option>
              <option value="1">1 Star — Needs Improvement</option>
            </select>
            <input type="text" name="title" placeholder="Headline" class="form-control">
            <textarea name="comment" rows="3" required placeholder="Share your experience with craftsmanship and finish" class="form-control"></textarea>
            <button type="submit" class="btn-primary">Submit Review</button>
          </form>
        </div>
      </div>
    </div>

    <?php if (!empty($related)): ?>
      <div style="margin-top:64px;">
        <h2 class="display-font" style="font-size:30px; margin:0 0 22px;">Complementary Creations</h2>
        <div class="product-grid">
          <?php foreach ($related as $p): ?>
            <?php include __DIR__ . '/includes/product-card.php'; ?>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
