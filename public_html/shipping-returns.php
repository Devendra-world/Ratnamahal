<?php
require_once __DIR__ . '/includes/functions.php';
$brand = getBrandIdentity();
$freeShip = (float) getSetting('free_shipping_threshold', '10000');
$stdShip  = (float) getSetting('standard_shipping_charge', '250');
$pageTitle = 'Shipping, Cancellations & Returns — ' . $brand['name'] . ' Jewellery';
$pageDescription = 'Shipping, dispatch, cancellation, and return guidelines for ' . $brand['name'] . ' online Imitation Jewellery orders and Made-to-Order Real Gold designs.';
$pageCanonical = 'shipping-returns.php';
$pageSchemaGraph = [
    buildBreadcrumbSchema([
        ['name' => 'Home', 'url' => ''],
        ['name' => 'Shipping & Returns', 'url' => 'shipping-returns.php'],
    ]),
];
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container" style="max-width:860px;">
    <nav class="breadcrumb-nav" aria-label="Breadcrumb">
      <a href="index.php">Home</a>
      <span class="breadcrumb-sep">/</span>
      <span aria-current="page">Shipping &amp; Returns</span>
    </nav>
    <div style="background:#fff; border:1px solid var(--border-gold); border-radius:8px; padding:36px 32px;">
      <div style="font-size:12px; letter-spacing:0.16em; text-transform:uppercase; color:var(--gold-dark); font-weight:700; margin-bottom:8px;">
        <?= e($brand['name']) ?> · <?= e($brand['descriptor']) ?>
      </div>
      <h1 class="display-font" style="font-size:36px; margin:0 0 12px; color:var(--burgundy);">Shipping, Cancellations &amp; Returns</h1>
      <p style="font-size:14px; color:#665852; margin:0 0 24px;">
        Transparent dispatch and assistance guidelines for online customers.
      </p>

      <div style="display:grid; gap:18px; font-size:15px; line-height:1.7; color:#3A2E2A;">
        <div>
          <h2 class="display-font" style="font-size:24px; color:var(--burgundy); margin:0 0 6px;">1. Imitation Jewellery Dispatch &amp; Shipping</h2>
          <p style="margin:0;">
            Confirmed Imitation Jewellery orders are carefully packed and dispatched to the delivery address entered at checkout. Orders above <strong><?= e(formatINR($freeShip)) ?></strong> qualify for complimentary shipping; orders below this threshold carry a standard shipping fee of <strong><?= e(formatINR($stdShip)) ?></strong>.
          </p>
        </div>

        <div>
          <h2 class="display-font" style="font-size:24px; color:var(--burgundy); margin:0 0 6px;">2. Made-to-Order Real Gold Timelines</h2>
          <p style="margin:0;">
            Genuine gold designs are crafted or arranged specifically after customer consultation and order confirmation. Estimated crafting duration and handover or delivery details are confirmed directly with you by our Real Gold team prior to starting work.
          </p>
        </div>

        <div>
          <h2 class="display-font" style="font-size:24px; color:var(--burgundy); margin:0 0 6px;">3. Order Cancellations &amp; Assistance</h2>
          <p style="margin:0;">
            If you need to cancel an Imitation Jewellery order before dispatch, or report a transit issue upon delivery, please contact our Imitation Jewellery support team promptly via phone or WhatsApp listed on our <a href="contact.php" style="color:var(--burgundy); font-weight:600; text-decoration:underline;">Contact Page</a> with your order number.
          </p>
        </div>
      </div>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
