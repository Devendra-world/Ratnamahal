<?php
require_once __DIR__ . '/includes/functions.php';
$brand = getBrandIdentity();
$pageTitle = 'Privacy Policy — ' . $brand['name'] . ' Jewellery';
$pageDescription = 'Read the Privacy Policy of ' . $brand['name'] . ' Jewellery explaining how customer accounts, online orders, and Real Gold enquiries are protected.';
$pageCanonical = 'privacy-policy.php';
$pageSchemaGraph = [
    buildBreadcrumbSchema([
        ['name' => 'Home', 'url' => ''],
        ['name' => 'Privacy Policy', 'url' => 'privacy-policy.php'],
    ]),
];
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container" style="max-width:860px;">
    <nav class="breadcrumb-nav" aria-label="Breadcrumb">
      <a href="index.php">Home</a>
      <span class="breadcrumb-sep">/</span>
      <span aria-current="page">Privacy Policy</span>
    </nav>
    <div style="background:#fff; border:1px solid var(--border-gold); border-radius:8px; padding:36px 32px;">
      <div style="font-size:12px; letter-spacing:0.16em; text-transform:uppercase; color:var(--gold-dark); font-weight:700; margin-bottom:8px;">
        <?= e($brand['name']) ?> · <?= e($brand['descriptor']) ?>
      </div>
      <h1 class="display-font" style="font-size:36px; margin:0 0 12px; color:var(--burgundy);">Privacy Policy</h1>
      <p style="font-size:14px; color:#665852; margin:0 0 24px;">
        Effective Date: <?= date('F Y') ?> · Official Online Storefront
      </p>

      <div style="display:grid; gap:18px; font-size:15px; line-height:1.7; color:#3A2E2A;">
        <div>
          <h2 class="display-font" style="font-size:24px; color:var(--burgundy); margin:0 0 6px;">1. Information We Collect</h2>
          <p style="margin:0;">
            When you create a customer account, place an Imitation Jewellery order, or submit a Made-to-Order Real Gold design enquiry on <?= e($brand['name']) ?>, we collect only the details necessary to fulfil your request: your name, mobile number, email address, delivery address, and order or design enquiry notes.
          </p>
        </div>

        <div>
          <h2 class="display-font" style="font-size:24px; color:var(--burgundy); margin:0 0 6px;">2. Payment Privacy &amp; Security</h2>
          <p style="margin:0;">
            <?= e($brand['name']) ?> <strong>never</strong> requests, collects, or stores debit/credit card numbers, CVV codes, net-banking passwords, OTPs, or UPI PINs on this website. Orders support Cash on Delivery (COD) or direct manual bank/UPI transfer verified solely by your transaction reference number (UTR).
          </p>
        </div>

        <div>
          <h2 class="display-font" style="font-size:24px; color:var(--burgundy); margin:0 0 6px;">3. How We Use Your Information</h2>
          <p style="margin:0;">
            Your contact and delivery details are used strictly to process orders, provide Made-to-Order Real Gold quotes via phone or WhatsApp when you request them, manage customer accounts and order history, and respond to customer support messages. We never sell or rent customer data to third parties.
          </p>
        </div>

        <div>
          <h2 class="display-font" style="font-size:24px; color:var(--burgundy); margin:0 0 6px;">4. Account Protection &amp; Cookies</h2>
          <p style="margin:0;">
            Customer passwords are stored using one-way cryptographic password hashing. Essential session cookies are used solely to keep your shopping bag, wishlist, and signed-in account session functioning securely.
          </p>
        </div>

        <div>
          <h2 class="display-font" style="font-size:24px; color:var(--burgundy); margin:0 0 6px;">5. Contact Our Privacy &amp; Customer Team</h2>
          <p style="margin:0;">
            For questions, corrections, or account deletion requests, please visit our <a href="contact.php" style="color:var(--burgundy); font-weight:600; text-decoration:underline;">Contact Page</a> or reach our official team directly:
          </p>
          <ul style="margin:8px 0 0 20px; padding:0;">
            <li><strong><?= e($brand['real_gold_title']) ?>:</strong> <?= e($brand['real_gold_phone']) ?> (<?= e($brand['real_gold_location']) ?>)</li>
            <li><strong><?= e($brand['imitation_title']) ?>:</strong> <?= e($brand['imitation_contact_1_name']) ?> (<?= e($brand['imitation_contact_1_phone']) ?>) / <?= e($brand['imitation_contact_2_name']) ?> (<?= e($brand['imitation_contact_2_phone']) ?>)</li>
            <?php if ($brand['contact_email'] !== ''): ?>
              <li><strong>Email:</strong> <?= e($brand['contact_email']) ?></li>
            <?php endif; ?>
          </ul>
        </div>
      </div>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
