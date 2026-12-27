<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/promo-banners.php';
$brand = getBrandIdentity();
$pageTitle = $brand['name'] . ' | Royal Gold & Imitation Jewellery in Ahmedabad';
$pageDescription = 'RATNAMAHAL – ROYAL JEWELLERY HOUSE, Ahmedabad. Discover made-to-order Real Gold jewellery designs (Price on Request) and shop fixed-price Imitation Jewellery online.';
$pageCanonical = '';
$pdo = getDB();

$heroBanner = $pdo->query("SELECT * FROM banners WHERE placement='hero' AND is_active=1 ORDER BY sort_order ASC LIMIT 1")->fetch();
$pageOgImage = $heroBanner['image_path'] ?? 'assets/images/banners/hero-royal-bride.jpg';
$pageOgImageAlt = 'RATNAMAHAL – ROYAL JEWELLERY HOUSE, Royal Gold and Imitation Jewellery in Ahmedabad';
$baseUrl = getCanonicalBaseUrl();
$pageSchemaGraph = array_merge(getOrganizationAndStoreSchemas(), [
    [
        '@type'         => 'WebSite',
        '@id'           => $baseUrl . '/#website',
        'url'           => $baseUrl . '/',
        'name'          => $brand['name'],
        'alternateName' => ['RatnaMahal Royal Jewellery House', $brand['name'] . ' – ' . $brand['descriptor']],
        'description'   => $pageDescription,
        'publisher'     => ['@id' => $baseUrl . '/#organization'],
    ],
]);
$promoBanners = $pdo->query("SELECT * FROM banners WHERE placement!='hero' AND is_active=1 ORDER BY sort_order ASC LIMIT 3")->fetchAll();
$categories = getVisibleCategories();
$wishlistIds = getCustomerWishlistIds();

$heroKicker = trim((string) ($heroBanner['kicker'] ?? ''));
if ($heroKicker === '' || stripos($heroKicker, 'Jaipur') !== false) {
    $heroKicker = $brand['descriptor'] . ' · ONLINE STORE';
}
$heroTitle = trim((string) ($heroBanner['title'] ?? ''));
if ($heroTitle === '' || $heroTitle === 'Heirloom Gold & Royal Imitation Craft') {
    $heroTitle = $brand['tagline'];
}
$heroSubtitle = trim((string) ($heroBanner['subtitle'] ?? ''));
if ($heroSubtitle === '' || stripos($heroSubtitle, 'authenticated 18K') !== false) {
    $heroSubtitle = $brand['positioning'];
}

$waRealGold = buildWhatsAppUrl(
    $brand['real_gold_phone'],
    'Hello ' . $brand['real_gold_title'] . ', I would like to enquire about a made-to-order gold jewellery design and request a personalized quotation.'
);
$waImit1 = buildWhatsAppUrl(
    $brand['imitation_contact_1_phone'],
    'Hello ' . $brand['imitation_contact_1_name'] . ', I would like to enquire about ' . $brand['imitation_title'] . ' from your online store.'
);
$waImit2 = buildWhatsAppUrl(
    $brand['imitation_contact_2_phone'],
    'Hello ' . $brand['imitation_contact_2_name'] . ', I would like to enquire about ' . $brand['imitation_title'] . ' from your online store.'
);

$featured = $pdo->query(
    "SELECT p.*, c.name AS category_name,
     (SELECT image_path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image
     FROM products p LEFT JOIN categories c ON c.id=p.category_id
     WHERE p.is_active=1 AND p.is_featured=1 ORDER BY p.id DESC LIMIT 4"
)->fetchAll();

$bestsellers = $pdo->query(
    "SELECT p.*, c.name AS category_name,
     (SELECT image_path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image
     FROM products p LEFT JOIN categories c ON c.id=p.category_id
     WHERE p.is_active=1 AND p.is_bestseller=1 ORDER BY p.views_count DESC, p.id ASC LIMIT 4"
)->fetchAll();

$imitationFeatured = $pdo->query(
    "SELECT p.*, c.name AS category_name,
     (SELECT image_path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image
     FROM products p LEFT JOIN categories c ON c.id=p.category_id
     WHERE p.is_active=1 AND p.department='imitation_gold' ORDER BY p.is_featured DESC, p.id DESC LIMIT 4"
)->fetchAll();

$testimonials = $pdo->query("SELECT * FROM testimonials WHERE is_visible=1 ORDER BY id DESC LIMIT 3")->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<!-- A. Luxury Hero Section (Uses active Promotional Banner Hero Campaign when scheduled, else default Royal Hero) -->
<?php if (!renderPromotionalBannerSlot('homepage_hero', ['use_h1' => true])): ?>
<section class="hero-section">
  <img src="<?= e($heroBanner['image_path'] ?? 'assets/images/banners/hero-royal-bride.jpg') ?>" alt="<?= e($brand['name'] . ' — ' . $brand['descriptor']) ?>" class="hero-media" width="1600" height="900" fetchpriority="high" decoding="async">
  <div class="hero-scrim"></div>
  <div class="container">
    <div class="hero-content">
      <div class="hero-kicker"><?= e($heroKicker) ?></div>
      <h1 class="hero-title"><?= e($heroTitle) ?></h1>
      <p class="hero-subtitle">
        <?= e($heroSubtitle) ?>
      </p>
      <div class="hero-cta-row">
        <a href="shop.php?department=original_gold" class="btn-gold">Explore Real Gold Designs</a>
        <a href="shop.php?department=imitation_gold" class="btn-outline" style="color:#FFFDF9; border-color:rgba(226,192,120,0.65);">Shop Imitation Online</a>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<?php renderPromotionalBannerSlot('homepage_top'); ?>

<!-- Two Clearly Differentiated Jewellery Divisions -->
<section class="section">
  <div class="container">
    <div class="section-head" style="margin-bottom:28px;">
      <div>
        <div class="section-kicker"><?= e($brand['name']) ?> · Online Jewellery Collection</div>
        <h2 class="section-title">Two Distinct Jewellery Divisions</h2>
      </div>
      <a href="contact.php" class="btn-outline">Contact Our Jewellery Team</a>
    </div>

    <div class="dept-grid">
      <div class="dept-card">
        <div class="dept-card-body">
          <div>
            <div class="section-kicker">Made to Order · Price on Request</div>
            <h2 class="display-font" style="font-size:26px; margin:0 0 10px; line-height:1.2;"><?= e($brand['real_gold_title']) ?></h2>
            <p style="font-size:14px; color:#4A3E39; margin:0 0 14px;">
              <?= e($brand['real_gold_description']) ?>
            </p>
            <div style="font-size:12px; color:#665852; border-top:1px solid var(--border-hairline); padding-top:10px; display:grid; gap:4px;">
              <div><strong>Contact:</strong> <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['real_gold_phone'])) ?>" class="tabular" style="color:var(--burgundy); font-weight:600;"><?= e($brand['real_gold_phone']) ?></a></div>
              <div><strong>Business Location:</strong> <?= e($brand['real_gold_location']) ?></div>
            </div>
          </div>
          <div style="margin-top:18px; display:flex; gap:10px; flex-wrap:wrap;">
            <a href="shop.php?department=original_gold" class="btn-primary">Enquire About a Design</a>
            <a href="<?= e($waRealGold) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">WhatsApp for Customization</a>
          </div>
        </div>
        <img src="assets/images/products/gold-necklace.jpg" alt="<?= e($brand['real_gold_title']) ?>" class="dept-card-media" width="600" height="450" loading="lazy" decoding="async">
      </div>

      <div class="dept-card">
        <div class="dept-card-body">
          <div>
            <div class="section-kicker">Online Store · Shop Online</div>
            <h2 class="display-font" style="font-size:26px; margin:0 0 10px; line-height:1.2;"><?= e($brand['imitation_title']) ?></h2>
            <p style="font-size:14px; color:#4A3E39; margin:0 0 14px;">
              <?= e($brand['imitation_description']) ?>
            </p>
            <div style="font-size:12px; color:#665852; border-top:1px solid var(--border-hairline); padding-top:10px; display:grid; gap:4px;">
              <div>
                <strong><?= e($brand['imitation_contact_1_name']) ?>:</strong>
                <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['imitation_contact_1_phone'])) ?>" class="tabular" style="color:var(--burgundy); font-weight:600;"><?= e($brand['imitation_contact_1_phone']) ?></a>
                · <a href="<?= e($waImit1) ?>" target="_blank" rel="noopener noreferrer" style="color:#1B4D3E; font-weight:600;">WhatsApp</a>
              </div>
              <div>
                <strong><?= e($brand['imitation_contact_2_name']) ?>:</strong>
                <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['imitation_contact_2_phone'])) ?>" class="tabular" style="color:var(--burgundy); font-weight:600;"><?= e($brand['imitation_contact_2_phone']) ?></a>
                · <a href="<?= e($waImit2) ?>" target="_blank" rel="noopener noreferrer" style="color:#1B4D3E; font-weight:600;">WhatsApp</a>
              </div>
            </div>
          </div>
          <div style="margin-top:18px; display:flex; gap:10px; flex-wrap:wrap;">
            <a href="shop.php?department=imitation_gold" class="btn-gold">Shop Imitation Online</a>
            <a href="contact.php#imitationContactCard" class="btn-outline">Contact Team</a>
          </div>
        </div>
        <img src="assets/images/products/imitation-set.jpg" alt="<?= e($brand['imitation_title']) ?>" class="dept-card-media" width="600" height="450" loading="lazy" decoding="async">
      </div>
    </div>
  </div>
</section>

<!-- B. 3D Jewellery Advertisement Experience -->
<section class="ad-3d-section">
  <canvas id="goldParticlesCanvas" class="gold-particles-canvas"></canvas>
  <div class="container">
    <div class="ad-3d-grid">
      <div>
        <div class="hero-kicker"><?= e($brand['name']) ?> · Signature Showcase</div>
        <h2 class="display-font" style="font-size:clamp(2rem,3.4vw,3rem); margin:0 0 16px; line-height:1.12;">
          The Maharani Parure — Sculpted in Living Gold Light
        </h2>
        <p style="color:rgba(255,250,242,0.82); max-width:52ch; margin:0;">
          Explore traditional Indian heritage motifs and contemporary silhouettes across our made-to-order Real Gold design showcase and curated online Imitation Jewellery collection.
        </p>

        <div class="ad-hotspot-list">
          <a href="category.php?slug=gold-necklaces" class="ad-hotspot-card">
            <div class="ad-hotspot-title">Layered Royal Haram</div>
            <div class="ad-hotspot-meta">Made-to-Order Gold Necklace Designs</div>
          </a>
          <a href="category.php?slug=gold-earrings" class="ad-hotspot-card">
            <div class="ad-hotspot-title">Temple Dome Jhumkas</div>
            <div class="ad-hotspot-meta">Heritage Earring Silhouettes</div>
          </a>
          <a href="category.php?slug=gold-bangles" class="ad-hotspot-card">
            <div class="ad-hotspot-title">Nakshi Kada Stack</div>
            <div class="ad-hotspot-meta">Carved Traditional Bangle Designs</div>
          </a>
          <a href="category.php?slug=gold-rings" class="ad-hotspot-card">
            <div class="ad-hotspot-title">Statement Rings</div>
            <div class="ad-hotspot-meta">Custom-Fitted Bridal &amp; Festive Suites</div>
          </a>
        </div>
      </div>

      <div id="ad3dStage" class="ad-3d-stage">
        <div id="ad3dFrame" class="ad-3d-frame">
          <img src="assets/images/banners/ad-3d-royal-model.jpg" alt="Indian jewellery model wearing royal gold necklace, jhumkas, maang tikka, bangles, and ring" width="800" height="900" loading="lazy" decoding="async">
          <div class="ad-3d-sheen"></div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- C. Jewellery Categories -->
<section class="section">
  <div class="container">
    <div class="section-head">
      <div>
        <div class="section-kicker">Curated Silhouettes</div>
        <h2 class="section-title">Explore Jewellery Categories</h2>
      </div>
      <a href="shop.php" class="btn-outline">View All Creations</a>
    </div>
    <div class="category-grid">
      <?php foreach ($categories as $cat): ?>
        <a href="category.php?slug=<?= urlencode($cat['slug']) ?>" class="category-card">
          <img src="<?= e($cat['image_path'] ?: 'assets/images/products/gold-necklace.jpg') ?>" alt="<?= e($cat['name'] . ' — RatnaMahal Jewellery') ?>" width="600" height="450" loading="lazy" decoding="async">
          <div class="category-card-overlay">
            <div style="font-size:12px; color:#E2C078; text-transform:uppercase; letter-spacing:0.08em;">
              <?= $cat['department'] === 'original_gold' ? 'Real Gold · Made to Order' : ($cat['department'] === 'imitation_gold' ? 'Imitation · Online Store' : 'Real Gold & Imitation') ?>
            </div>
            <h3 class="display-font" style="font-size:24px; margin:4px 0 0;"><?= e($cat['name']) ?></h3>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- D. Real Gold & Imitation Showcases -->
<section class="section section-cream">
  <div class="container">
    <div class="section-head">
      <div>
        <div class="section-kicker"><?= e($brand['real_gold_title']) ?> · Made to Order</div>
        <h2 class="section-title">Featured Creations</h2>
      </div>
      <a href="shop.php?department=original_gold" class="btn-outline">Explore Real Gold Designs</a>
    </div>
    <div class="product-grid">
      <?php foreach ($featured as $p): ?>
        <?php include __DIR__ . '/includes/product-card.php'; ?>
      <?php endforeach; ?>
    </div>

    <div class="section-head" style="margin-top:64px;">
      <div>
        <div class="section-kicker"><?= e($brand['imitation_title']) ?> · Shop Online</div>
        <h2 class="section-title">Online Imitation Jewellery Collection</h2>
      </div>
      <a href="shop.php?department=imitation_gold" class="btn-outline">Shop All Imitation</a>
    </div>
    <div class="product-grid">
      <?php foreach ($imitationFeatured as $p): ?>
        <?php include __DIR__ . '/includes/product-card.php'; ?>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php renderPromotionalBannerSlot('homepage_mid'); ?>

<!-- E. Brand Story & Direct Contact Divisions -->
<section class="section">
  <div class="container">
    <div class="story-grid" style="margin-bottom:52px;">
      <div>
        <div class="section-kicker"><?= e($brand['name']) ?> · <?= e($brand['descriptor']) ?></div>
        <h2 class="section-title" style="margin-bottom:16px;"><?= e($brand['story_title']) ?></h2>
        <p style="color:#4A3E39; font-size:16px; margin:0 0 22px;"><?= e($brand['story_body']) ?></p>
        <div class="story-stats-grid">
          <div>
            <div class="display-font" style="font-size:26px; color:var(--burgundy); font-weight:700;">Made to Order</div>
            <div style="font-size:12px; color:#665852;">Real Gold Jewellery</div>
          </div>
          <div>
            <div class="display-font" style="font-size:26px; color:var(--burgundy); font-weight:700;">Online Store</div>
            <div style="font-size:12px; color:#665852;">Imitation Collection</div>
          </div>
          <div>
            <div class="display-font" style="font-size:26px; color:var(--burgundy); font-weight:700;">Personalized</div>
            <div style="font-size:12px; color:#665852;">Direct Team Assistance</div>
          </div>
        </div>
      </div>
      <div style="display:grid; gap:16px;">
        <?php foreach ($promoBanners as $pb): ?>
          <a href="<?= e($pb['cta_url'] ?: 'shop.php') ?>" class="promo-banner-card">
            <img src="<?= e($pb['image_path']) ?>" alt="<?= e($pb['title']) ?>" style="width:120px; height:110px; object-fit:cover;" width="120" height="110" loading="lazy" decoding="async">
            <div style="padding:14px 16px 14px 0;">
              <div style="font-size:11px; text-transform:uppercase; color:var(--burgundy); letter-spacing:0.08em;"><?= e($pb['kicker']) ?></div>
              <div class="display-font" style="font-size:21px; font-weight:600; color:var(--espresso);"><?= e($pb['title']) ?></div>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Two Distinct Contact Cards -->
    <div class="section-head" style="margin-bottom:22px;">
      <div>
        <div class="section-kicker">Contact Our Jewellery Team · Online Store</div>
        <h2 class="section-title">Connect with the Right Division</h2>
      </div>
    </div>
    <div class="division-contact-grid">
      <div class="division-contact-card is-gold">
        <div class="section-kicker" style="margin-bottom:0;">Made to Order · Price on Request</div>
        <h3 class="display-font" style="font-size:24px; margin:0; color:var(--burgundy);"><?= e($brand['real_gold_title']) ?></h3>
        <p style="font-size:14px; color:#4A3E39; margin:0;"><?= e($brand['real_gold_description']) ?></p>
        <div style="font-size:14px; display:grid; gap:6px; border-top:1px solid var(--border-hairline); padding-top:12px;">
          <div><strong>Phone:</strong> <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['real_gold_phone'])) ?>" class="tabular" style="color:var(--burgundy); font-weight:600;"><?= e($brand['real_gold_phone']) ?></a></div>
          <div><strong>Business / Contact Location:</strong> <?= e($brand['real_gold_location']) ?></div>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:auto; padding-top:6px;">
          <a href="<?= e($waRealGold) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">WhatsApp Real Gold (<?= e($brand['real_gold_phone']) ?>)</a>
          <a href="shop.php?department=original_gold" class="btn-outline">Browse Gold Designs</a>
        </div>
      </div>

      <div class="division-contact-card">
        <div class="section-kicker" style="margin-bottom:0;">Online Imitation Jewellery Collection</div>
        <h3 class="display-font" style="font-size:24px; margin:0; color:var(--burgundy);"><?= e($brand['imitation_title']) ?></h3>
        <p style="font-size:14px; color:#4A3E39; margin:0;"><?= e($brand['imitation_description']) ?></p>
        <div style="display:grid; gap:10px; border-top:1px solid var(--border-hairline); padding-top:12px;">
          <div class="contact-person-row">
            <div>
              <div style="font-weight:600; color:var(--espresso);"><?= e($brand['imitation_contact_1_name']) ?></div>
              <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['imitation_contact_1_phone'])) ?>" class="tabular" style="font-size:13px; color:var(--burgundy);"><?= e($brand['imitation_contact_1_phone']) ?></a>
            </div>
            <a href="<?= e($waImit1) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">WhatsApp</a>
          </div>
          <div class="contact-person-row">
            <div>
              <div style="font-weight:600; color:var(--espresso);"><?= e($brand['imitation_contact_2_name']) ?></div>
              <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['imitation_contact_2_phone'])) ?>" class="tabular" style="font-size:13px; color:var(--burgundy);"><?= e($brand['imitation_contact_2_phone']) ?></a>
            </div>
            <a href="<?= e($waImit2) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">WhatsApp</a>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<?php renderPromotionalBannerSlot('homepage_bottom'); ?>

<!-- G. Customer Testimonials & H. Local Newsletter -->
<section class="section section-cream">
  <div class="container">
    <?php if (!empty($testimonials)): ?>
    <div class="section-head">
      <div>
        <div class="section-kicker">Client Stories</div>
        <h2 class="section-title">Appreciated for Timeless Craft</h2>
      </div>
    </div>
    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(260px,1fr)); gap:22px; margin-bottom:56px;">
      <?php foreach ($testimonials as $t): ?>
        <blockquote style="margin:0; background:#fff; padding:26px; border:1px solid var(--border-hairline); border-radius:8px;">
          <p style="margin:0 0 16px; font-size:15px; color:#2D221E;">&ldquo;<?= e($t['quote']) ?>&rdquo;</p>
          <footer style="font-size:13px; color:#665852;">
            <strong style="color:var(--burgundy);"><?= e($t['customer_name']) ?></strong> · <?= e($t['city']) ?> · <?= e($t['occasion']) ?>
          </footer>
        </blockquote>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div style="background:var(--espresso); color:#FFFDF9; border-radius:10px; padding:36px; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:24px; border:1px solid rgba(200,155,60,0.35);">
      <div>
        <div style="font-size:12px; color:var(--gold-light); text-transform:uppercase; letter-spacing:0.1em;"><?= e($brand['name']) ?> · Online Lookbooks</div>
        <h3 class="display-font" style="font-size:28px; margin:4px 0 6px;">Receive Seasonal &amp; Bridal Design Updates</h3>
        <p style="margin:0; font-size:14px; color:rgba(255,250,242,0.78);">New made-to-order gold design editions and online imitation arrivals delivered to your inbox.</p>
      </div>
      <form action="actions/newsletter-actions.php" method="post" style="display:flex; gap:10px; flex-wrap:wrap; flex:1; max-width:460px;">
        <?= csrfField() ?>
        <input type="email" name="email" required placeholder="Enter your email address" class="form-control" style="flex:1; min-width:210px;">
        <button type="submit" class="btn-gold">Subscribe</button>
      </form>
    </div>
  </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
