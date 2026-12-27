<?php
require_once __DIR__ . '/includes/functions.php';
$brand = getBrandIdentity();
$pageTitle = 'About ' . $brand['name'] . ' — Real Gold & Imitation Jewellery, Ahmedabad';
$pageDescription = 'Learn about ' . $brand['name'] . ' Jewellery in Ratanpole, Ahmedabad — offering Made-to-Order Real Gold designs and fixed-price Imitation Jewellery online.';
$pageCanonical = 'about.php';
$pageSchemaGraph = array_merge(getOrganizationAndStoreSchemas(), [
    buildBreadcrumbSchema([
        ['name' => 'Home', 'url' => ''],
        ['name' => 'About ' . $brand['name'], 'url' => 'about.php'],
    ]),
]);

$waRealGold = buildWhatsAppUrl(
    $brand['real_gold_phone'],
    'Hello ' . $brand['real_gold_title'] . ', I would like to enquire about a made-to-order gold jewellery design.'
);
$waImit1 = buildWhatsAppUrl(
    $brand['imitation_contact_1_phone'],
    'Hello ' . $brand['imitation_contact_1_name'] . ', I would like to enquire about ' . $brand['imitation_title'] . ' from your online store.'
);
$waImit2 = buildWhatsAppUrl(
    $brand['imitation_contact_2_phone'],
    'Hello ' . $brand['imitation_contact_2_name'] . ', I would like to enquire about ' . $brand['imitation_title'] . ' from your online store.'
);

include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container container-readable">
    <nav class="breadcrumb-nav" aria-label="Breadcrumb">
      <a href="index.php">Home</a>
      <span class="breadcrumb-sep">/</span>
      <span aria-current="page">About <?= e($brand['name']) ?></span>
    </nav>
    <div class="section-kicker"><?= e($brand['name']) ?> · <?= e($brand['descriptor']) ?></div>
    <h1 class="section-title" style="margin-bottom:14px;"><?= e($brand['story_title']) ?></h1>
    <p style="font-size:17px; color:#3C302B; margin:0 0 20px; max-width:74ch;"><?= e($brand['story_body']) ?></p>

    <div class="online-notice-bar" style="margin-bottom:28px;">
      <strong>Online Store:</strong> <?= e($brand['online_store_notice']) ?> Browse our online jewellery collection or connect directly with the dedicated team for either division below.
    </div>

    <img src="assets/images/banners/hero-royal-bride.jpg" alt="<?= e($brand['name'] . ' — ' . $brand['descriptor']) ?>" width="1200" height="440" loading="lazy" decoding="async" style="border-radius:10px; margin-bottom:36px; width:100%; max-height:440px; object-fit:cover;">

    <div class="division-contact-grid">
      <div class="division-contact-card is-gold">
        <div class="section-kicker" style="margin-bottom:0;">Made to Order · Price on Request</div>
        <h2 class="display-font" style="font-size:25px; margin:0; color:var(--burgundy);"><?= e($brand['real_gold_title']) ?></h2>
        <p style="margin:0; color:#4A3E39; font-size:14px;"><?= e($brand['real_gold_description']) ?></p>
        <div style="font-size:13px; color:#4A3E39; border-top:1px solid var(--border-hairline); padding-top:12px; display:grid; gap:6px;">
          <div><strong>Contact Number:</strong> <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['real_gold_phone'])) ?>" class="tabular" style="color:var(--burgundy); font-weight:600;"><?= e($brand['real_gold_phone']) ?></a></div>
          <div><strong>Business / Contact Location:</strong> <?= e($brand['real_gold_location']) ?></div>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:auto;">
          <a href="shop.php?department=original_gold" class="btn-primary">Enquire About a Design</a>
          <a href="<?= e($waRealGold) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">WhatsApp Real Gold</a>
        </div>
      </div>

      <div class="division-contact-card">
        <div class="section-kicker" style="margin-bottom:0;">Online Jewellery Collection</div>
        <h2 class="display-font" style="font-size:25px; margin:0; color:var(--burgundy);"><?= e($brand['imitation_title']) ?></h2>
        <p style="margin:0; color:#4A3E39; font-size:14px;"><?= e($brand['imitation_description']) ?></p>
        <div style="display:grid; gap:10px; border-top:1px solid var(--border-hairline); padding-top:12px;">
          <div class="contact-person-row">
            <div>
              <div style="font-weight:600;"><?= e($brand['imitation_contact_1_name']) ?></div>
              <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['imitation_contact_1_phone'])) ?>" class="tabular" style="font-size:13px; color:var(--burgundy);"><?= e($brand['imitation_contact_1_phone']) ?></a>
            </div>
            <a href="<?= e($waImit1) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">WhatsApp</a>
          </div>
          <div class="contact-person-row">
            <div>
              <div style="font-weight:600;"><?= e($brand['imitation_contact_2_name']) ?></div>
              <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['imitation_contact_2_phone'])) ?>" class="tabular" style="font-size:13px; color:var(--burgundy);"><?= e($brand['imitation_contact_2_phone']) ?></a>
            </div>
            <a href="<?= e($waImit2) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">WhatsApp</a>
          </div>
        </div>
        <div style="margin-top:auto;">
          <a href="shop.php?department=imitation_gold" class="btn-gold">Shop Imitation Online</a>
        </div>
      </div>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
