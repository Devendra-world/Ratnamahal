<?php
require_once __DIR__ . '/includes/functions.php';
$pdo   = getDB();
$brand = getBrandIdentity();

$pageTitle = 'Gold & Imitation Jewellery in Ratanpole, Ahmedabad | ' . $brand['name'];
$pageDescription = 'RATNAMAHAL – ROYAL JEWELLERY HOUSE at Vaghanpole, Ratanpole, Ahmedabad, Gujarat. Made-to-order Real Gold jewellery designs (Price on Request) and online Imitation Jewellery collection.';
$pageCanonical = 'ahmedabad-jewellers.php';
$pageOgImage   = 'assets/images/banners/hero-royal-bride.jpg';
$pageOgImageAlt = 'RATNAMAHAL – ROYAL JEWELLERY HOUSE, Vaghanpole, Ratanpole, Ahmedabad';

$mapsQuery = 'Vaghanpole, Ratanpole, Ahmedabad, Gujarat, India';
$mapsLink  = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($mapsQuery);
$mapsEmbed = 'https://www.google.com/maps?q=' . rawurlencode($mapsQuery) . '&output=embed';

$categories = getVisibleCategories();
$realGoldCats = [];
$imitationCats = [];
foreach ($categories as $cat) {
    $d = (string) ($cat['department'] ?? 'both');
    if ($d === 'original_gold' || $d === 'both') {
        $realGoldCats[] = $cat;
    }
    if ($d === 'imitation_gold' || $d === 'both') {
        $imitationCats[] = $cat;
    }
}

$pageSchemaGraph = array_merge(getOrganizationAndStoreSchemas(), [
    buildBreadcrumbSchema([
        ['name' => 'Home', 'url' => ''],
        ['name' => 'Ahmedabad Jewellers (Ratanpole)', 'url' => 'ahmedabad-jewellers.php'],
    ]),
]);

$waRealGold = buildWhatsAppUrl(
    $brand['real_gold_phone'],
    'Hello ' . $brand['real_gold_title'] . ', I found RATNAMAHAL in Ratanpole, Ahmedabad and would like to enquire about a made-to-order gold jewellery design.'
);
$waImit1 = buildWhatsAppUrl(
    $brand['imitation_contact_1_phone'],
    'Hello ' . $brand['imitation_contact_1_name'] . ', I would like to enquire about ' . $brand['imitation_title'] . ' from RATNAMAHAL.'
);
$waImit2 = buildWhatsAppUrl(
    $brand['imitation_contact_2_phone'],
    'Hello ' . $brand['imitation_contact_2_name'] . ', I would like to enquire about ' . $brand['imitation_title'] . ' from RATNAMAHAL.'
);

include __DIR__ . '/includes/header.php';
?>
<section class="section" style="padding-top:36px;">
  <div class="container">
    <nav class="breadcrumb-nav" aria-label="Breadcrumb">
      <a href="index.php">Home</a>
      <span class="breadcrumb-sep">/</span>
      <span aria-current="page">Ahmedabad Jewellers — Ratanpole</span>
    </nav>

    <div style="max-width:820px; margin-bottom:28px;">
      <div class="section-kicker"><?= e($brand['name']) ?> · <?= e($brand['descriptor']) ?> · AHMEDABAD</div>
      <h1 class="section-title" style="margin-bottom:12px;">Gold &amp; Imitation Jewellery in Ratanpole, Ahmedabad</h1>
      <p style="font-size:16px; color:#3C302B; margin:0 0 16px; line-height:1.7;">
        Rooted in Ahmedabad&rsquo;s historic jewellery district of <strong>Vaghanpole, Ratanpole, Ahmedabad, Gujarat</strong>,
        <strong><?= e($brand['name']) ?> &ndash; <?= e($brand['descriptor']) ?></strong> brings together two distinct jewellery divisions:
        bespoke made-to-order genuine gold jewellery designs crafted to your consultation preferences, and a curated online imitation
        jewellery collection for weddings, festivals, and everyday celebrations across Ahmedabad, Gujarat, and India.
      </p>
      <div class="online-notice-bar">
        <strong>Online Jewellery Store:</strong> <?= e($brand['online_store_notice']) ?> Connect directly by phone or WhatsApp for Real Gold custom orders, or order Imitation Jewellery online.
      </div>
    </div>

    <div class="division-contact-grid" style="margin-bottom:44px;">
      <article class="division-contact-card is-gold">
        <div class="section-kicker" style="margin-bottom:0;">Made to Order · Price on Request · Ahmedabad</div>
        <h2 class="display-font" style="font-size:26px; margin:0; color:var(--burgundy);"><?= e($brand['real_gold_title']) ?></h2>
        <p style="font-size:14px; color:#4A3E39; margin:0; line-height:1.65;">
          Explore traditional bridal gold necklaces, temple kadas, jhumkas, cocktail rings, and heritage chains crafted on a
          made-to-order basis. Rather than publishing automated estimates, our Real Gold team discusses your preferred purity,
          approximate weight, and customization details directly before sharing a personalized quotation.
        </p>
        <div style="border-top:1px solid var(--border-hairline); padding-top:14px; display:grid; gap:8px; font-size:14px;">
          <div><strong>Business Location:</strong> <?= e($brand['real_gold_location']) ?></div>
          <div>
            <strong>Real Gold Contact:</strong>
            <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['real_gold_phone'])) ?>" class="tabular" style="color:var(--burgundy); font-weight:700;"><?= e($brand['real_gold_phone']) ?></a>
          </div>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:auto;">
          <a href="shop.php?department=original_gold" class="btn-primary">Explore Real Gold Designs</a>
          <a href="<?= e($waRealGold) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">WhatsApp Real Gold</a>
        </div>
      </article>

      <article class="division-contact-card">
        <div class="section-kicker" style="margin-bottom:0;">Online Store · Transparent INR Pricing</div>
        <h2 class="display-font" style="font-size:26px; margin:0; color:var(--burgundy);"><?= e($brand['imitation_title']) ?></h2>
        <p style="font-size:14px; color:#4A3E39; margin:0; line-height:1.65;">
          Shop bridal imitation necklace sets, party wear chokers, antique matte temple bangles, and festive ensembles online
          with clearly displayed INR prices and verified stock availability. Orders ship across Ahmedabad, Gujarat, and India
          with Cash on Delivery or UPI / Bank Transfer options.
        </p>
        <div style="border-top:1px solid var(--border-hairline); padding-top:14px; display:grid; gap:10px;">
          <div class="contact-person-row">
            <div>
              <div style="font-weight:700; color:var(--espresso);"><?= e($brand['imitation_contact_1_name']) ?></div>
              <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['imitation_contact_1_phone'])) ?>" class="tabular" style="font-size:15px; font-weight:600; color:var(--burgundy);"><?= e($brand['imitation_contact_1_phone']) ?></a>
            </div>
            <a href="<?= e($waImit1) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">WhatsApp <?= e(explode(' ', $brand['imitation_contact_1_name'])[0]) ?></a>
          </div>
          <div class="contact-person-row">
            <div>
              <div style="font-weight:700; color:var(--espresso);"><?= e($brand['imitation_contact_2_name']) ?></div>
              <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['imitation_contact_2_phone'])) ?>" class="tabular" style="font-size:15px; font-weight:600; color:var(--burgundy);"><?= e($brand['imitation_contact_2_phone']) ?></a>
            </div>
            <a href="<?= e($waImit2) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">WhatsApp <?= e(explode(' ', $brand['imitation_contact_2_name'])[0]) ?></a>
          </div>
        </div>
        <div style="margin-top:auto;">
          <a href="shop.php?department=imitation_gold" class="btn-gold">Shop Imitation Jewellery Online</a>
        </div>
      </article>
    </div>

    <!-- Verified Business Location & Map -->
    <div style="background:#fff; border:1px solid var(--border-hairline); border-radius:10px; padding:26px; margin-bottom:44px; display:grid; grid-template-columns:repeat(auto-fit, minmax(290px, 1fr)); gap:24px; align-items:center;">
      <div>
        <div class="section-kicker">Ratanpole Jewellery District · Ahmedabad</div>
        <h2 class="display-font" style="font-size:28px; margin:0 0 10px; color:var(--burgundy);">Business &amp; Contact Location</h2>
        <p style="font-size:14px; color:#4A3E39; margin:0 0 14px; line-height:1.65;">
          <strong><?= e($brand['name']) ?> &ndash; <?= e($brand['descriptor']) ?></strong><br>
          <?= e($brand['real_gold_location']) ?>
        </p>
        <p style="font-size:13px; color:#665852; margin:0 0 18px; line-height:1.6;">
          <?= e($brand['online_store_notice']) ?> Please call or message our Real Gold or Imitation Jewellery team directly to discuss designs, availability, and custom quotations.
        </p>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
          <a href="<?= e($mapsLink) ?>" target="_blank" rel="noopener noreferrer" class="btn-outline">Open in Google Maps</a>
          <a href="contact.php" class="btn-primary">Contact Details &amp; Enquiry Form</a>
        </div>
      </div>
      <div style="border-radius:8px; overflow:hidden; border:1px solid var(--border-gold); min-height:260px; background:var(--bg-ivory);">
        <iframe
          title="Map of Vaghanpole, Ratanpole, Ahmedabad, Gujarat, India"
          src="<?= e($mapsEmbed) ?>"
          width="100%"
          height="280"
          style="border:0; display:block;"
          loading="lazy"
          referrerpolicy="no-referrer-when-downgrade"></iframe>
      </div>
    </div>

    <!-- Browse Existing Real Categories -->
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:24px;">
      <div style="background:#fff; border:1px solid var(--border-hairline); border-radius:10px; padding:24px;">
        <div class="section-kicker">Made-to-Order Real Gold Categories</div>
        <h2 class="display-font" style="font-size:24px; margin:0 0 12px; color:var(--burgundy);">Real Gold Jewellery Designs</h2>
        <ul style="list-style:none; padding:0; margin:0; display:grid; gap:8px;">
          <?php foreach ($realGoldCats as $rc): ?>
            <li>
              <a href="category.php?slug=<?= urlencode((string) $rc['slug']) ?>" style="display:flex; justify-content:space-between; align-items:center; padding:8px 12px; border:1px solid var(--border-hairline); border-radius:6px; color:var(--espresso); font-weight:600; font-size:14px;">
                <span><?= e($rc['name']) ?></span>
                <span style="color:var(--gold-dark); font-size:12px;">Explore &rarr;</span>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>

      <div style="background:#fff; border:1px solid var(--border-hairline); border-radius:10px; padding:24px;">
        <div class="section-kicker">Online Shopping Categories</div>
        <h2 class="display-font" style="font-size:24px; margin:0 0 12px; color:var(--burgundy);">Imitation Jewellery Collection</h2>
        <ul style="list-style:none; padding:0; margin:0; display:grid; gap:8px;">
          <?php foreach ($imitationCats as $ic): ?>
            <li>
              <a href="category.php?slug=<?= urlencode((string) $ic['slug']) ?>" style="display:flex; justify-content:space-between; align-items:center; padding:8px 12px; border:1px solid var(--border-hairline); border-radius:6px; color:var(--espresso); font-weight:600; font-size:14px;">
                <span><?= e($ic['name']) ?></span>
                <span style="color:var(--gold-dark); font-size:12px;">Explore &rarr;</span>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
