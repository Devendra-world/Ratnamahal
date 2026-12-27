<?php
require_once __DIR__ . '/includes/functions.php';
$brand = getBrandIdentity();
$pageTitle = 'Terms & Conditions — ' . $brand['name'] . ' Jewellery';
$pageDescription = 'Terms and Conditions governing Made-to-Order Real Gold enquiries and fixed-price Imitation Jewellery purchases at ' . $brand['name'] . '.';
$pageCanonical = 'terms.php';
$pageSchemaGraph = [
    buildBreadcrumbSchema([
        ['name' => 'Home', 'url' => ''],
        ['name' => 'Terms & Conditions', 'url' => 'terms.php'],
    ]),
];
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container" style="max-width:860px;">
    <nav class="breadcrumb-nav" aria-label="Breadcrumb">
      <a href="index.php">Home</a>
      <span class="breadcrumb-sep">/</span>
      <span aria-current="page">Terms &amp; Conditions</span>
    </nav>
    <div style="background:#fff; border:1px solid var(--border-gold); border-radius:8px; padding:36px 32px;">
      <div style="font-size:12px; letter-spacing:0.16em; text-transform:uppercase; color:var(--gold-dark); font-weight:700; margin-bottom:8px;">
        <?= e($brand['name']) ?> · <?= e($brand['descriptor']) ?>
      </div>
      <h1 class="display-font" style="font-size:36px; margin:0 0 12px; color:var(--burgundy);">Terms &amp; Conditions</h1>
      <p style="font-size:14px; color:#665852; margin:0 0 24px;">
        Last Updated: <?= date('F Y') ?> · Online Store Operations
      </p>

      <div style="display:grid; gap:18px; font-size:15px; line-height:1.7; color:#3A2E2A;">
        <div>
          <h2 class="display-font" style="font-size:24px; color:var(--burgundy); margin:0 0 6px;">1. Two Distinct Jewellery Divisions</h2>
          <p style="margin:0;">
            <?= e($brand['name']) ?> operates online across two clearly separated jewellery divisions:
            <strong><?= e($brand['real_gold_title']) ?></strong> (genuine gold designs crafted strictly on a Made-to-Order basis with personalised pricing on request) and
            <strong><?= e($brand['imitation_title']) ?></strong> (fixed-price imitation jewellery available for direct online ordering).
          </p>
        </div>

        <div>
          <h2 class="display-font" style="font-size:24px; color:var(--burgundy); margin:0 0 6px;">2. Made-to-Order Real Gold Enquiries</h2>
          <p style="margin:0;">
            Real Gold designs displayed on this website do not carry fixed public online prices. Submitting a quote enquiry initiates a direct consultation with our Real Gold team to confirm current gold rate, preferred purity, approximate weight, crafting timeline, and final estimate before any manufacturing begins.
          </p>
        </div>

        <div>
          <h2 class="display-font" style="font-size:24px; color:var(--burgundy); margin:0 0 6px;">3. Imitation Jewellery Orders &amp; Pricing</h2>
          <p style="margin:0;">
            All Imitation Jewellery prices are listed in Indian Rupees (INR). Applicable GST, promotional coupon discounts, and shipping fees are calculated and verified on the server prior to order confirmation.
          </p>
        </div>

        <div>
          <h2 class="display-font" style="font-size:24px; color:var(--burgundy); margin:0 0 6px;">4. Authentic Product Representation</h2>
          <p style="margin:0;">
            We strive to display accurate photography and descriptions of every jewellery design. Minor visual variations in finish or colour tone may occur due to lighting and screen display settings.
          </p>
        </div>

        <div>
          <h2 class="display-font" style="font-size:24px; color:var(--burgundy); margin:0 0 6px;">5. Customer Support</h2>
          <p style="margin:0;">
            If you have any questions about an order, product specification, or consultation request, please reach out through our <a href="contact.php" style="color:var(--burgundy); font-weight:600; text-decoration:underline;">Contact Page</a>.
          </p>
        </div>
      </div>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
