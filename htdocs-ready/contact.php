<?php
require_once __DIR__ . '/includes/functions.php';
$brand = getBrandIdentity();
$pageTitle = 'Contact ' . $brand['name'] . ' Jewellery — Ahmedabad | Real Gold & Imitation';
$pageDescription = 'Contact ' . $brand['name'] . ' Jewellery (Vaghanpole, Ratanpole, Ahmedabad) for Made-to-Order Real Gold quotations or online Imitation Jewellery support.';
$pageCanonical = 'contact.php';
$pageSchemaGraph = array_merge(getOrganizationAndStoreSchemas(), [
    buildBreadcrumbSchema([
        ['name' => 'Home', 'url' => ''],
        ['name' => 'Contact Us', 'url' => 'contact.php'],
    ]),
]);

$waRealGold = buildWhatsAppUrl(
    $brand['real_gold_phone'],
    'Hello ' . $brand['real_gold_title'] . ', I would like to enquire about a made-to-order gold jewellery design, discuss customization, and request a personalized quotation.'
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
  <div class="container">
    <nav class="breadcrumb-nav" aria-label="Breadcrumb">
      <a href="index.php">Home</a>
      <span class="breadcrumb-sep">/</span>
      <span aria-current="page">Contact Us</span>
    </nav>
    <div style="max-width:760px; margin-bottom:28px;">
      <div class="section-kicker"><?= e($brand['name']) ?> · <?= e($brand['descriptor']) ?></div>
      <h1 class="section-title" style="margin-bottom:12px;">Contact Our Jewellery Team</h1>
      <p style="color:#4A3E39; margin:0 0 16px;">
        Please choose the appropriate division below so our team can assist you directly with made-to-order real gold enquiries or our online imitation jewellery collection.
      </p>
      <div class="online-notice-bar">
        <strong>Online Store:</strong> <?= e($brand['online_store_notice']) ?>
      </div>
    </div>

    <!-- Two Distinct Division Contact Cards -->
    <div class="division-contact-grid" style="margin-bottom:44px;">
      <div id="realGoldContactCard" class="division-contact-card is-gold">
        <div class="section-kicker" style="margin-bottom:0;">Made to Order · Price on Request · Contact for Customization</div>
        <h2 class="display-font" style="font-size:26px; margin:0; color:var(--burgundy);"><?= e($brand['real_gold_title']) ?></h2>
        <p style="font-size:14px; color:#4A3E39; margin:0;"><?= e($brand['real_gold_description']) ?></p>

        <div style="display:grid; gap:10px; border-top:1px solid var(--border-hairline); padding-top:14px; font-size:14px;">
          <div class="contact-person-row">
            <div>
              <div style="font-size:12px; text-transform:uppercase; letter-spacing:0.08em; color:#665852;">Real Gold Contact Number</div>
              <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['real_gold_phone'])) ?>" class="tabular" style="font-size:18px; font-weight:700; color:var(--burgundy);"><?= e($brand['real_gold_phone']) ?></a>
            </div>
            <a href="<?= e($waRealGold) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">WhatsApp Real Gold</a>
          </div>
          <div style="padding:12px 14px; background:var(--bg-ivory); border:1px solid var(--border-hairline); border-radius:4px;">
            <div style="font-size:12px; text-transform:uppercase; letter-spacing:0.08em; color:#665852; margin-bottom:2px;">Business / Contact Location</div>
            <div style="font-weight:600; color:var(--espresso);"><?= e($brand['real_gold_location']) ?></div>
            <div style="font-size:12px; color:#665852; margin-top:4px;">Contact location for Real Gold Jewellery enquiries. <?= e($brand['name']) ?> currently operates as an online store.</div>
            <div style="margin-top:8px; display:flex; gap:12px; flex-wrap:wrap; font-size:12px; font-weight:600;">
              <a href="https://www.google.com/maps/search/?api=1&amp;query=Vaghanpole%2C+Ratanpole%2C+Ahmedabad%2C+Gujarat%2C+India" target="_blank" rel="noopener noreferrer" style="color:var(--burgundy); text-decoration:underline;">View Location on Google Maps &rarr;</a>
              <a href="ahmedabad-jewellers.php" style="color:var(--gold-dark); text-decoration:underline;">Ahmedabad Jewellery Guide &rarr;</a>
            </div>
          </div>
        </div>
      </div>

      <div id="imitationContactCard" class="division-contact-card">
        <div class="section-kicker" style="margin-bottom:0;">Online Imitation Jewellery Collection · Shop Online</div>
        <h2 class="display-font" style="font-size:26px; margin:0; color:var(--burgundy);"><?= e($brand['imitation_title']) ?></h2>
        <p style="font-size:14px; color:#4A3E39; margin:0;"><?= e($brand['imitation_description']) ?></p>

        <div style="display:grid; gap:12px; border-top:1px solid var(--border-hairline); padding-top:14px;">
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
          <a href="shop.php?department=imitation_gold" class="btn-gold">Explore Online Imitation Store</a>
        </div>
      </div>
    </div>

    <!-- Written Website Enquiry Form -->
    <div style="max-width:760px;">
      <form action="actions/contact-actions.php" method="post" style="background:#fff; border:1px solid var(--border-hairline); border-radius:8px; padding:28px; display:grid; gap:14px;">
        <?= csrfField() ?>
        <h3 class="display-font" style="font-size:26px; margin:0; color:var(--burgundy);">Send an Online Enquiry</h3>
        <p style="margin:0; font-size:13px; color:#665852;">Prefer to write to us directly on the website? Leave your details and design notes below.</p>
        <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px;">
          <input type="text" name="name" required placeholder="Full Name" class="form-control">
          <input type="email" name="email" required placeholder="Email Address" class="form-control">
        </div>
        <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px;">
          <input type="text" name="phone" required placeholder="Mobile Number" class="form-control">
          <input type="text" name="subject" required placeholder="Division / Subject (e.g. Real Gold Customization)" class="form-control">
        </div>
        <textarea name="message" rows="4" required placeholder="Share your jewellery design enquiry or customization requirements..." class="form-control"></textarea>
        <div>
          <button type="submit" class="btn-primary">Submit Enquiry</button>
        </div>
      </form>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
