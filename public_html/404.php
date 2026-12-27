<?php
require_once __DIR__ . '/includes/functions.php';
http_response_code(404);
$pageTitle = 'Page Not Found — RatnaMahal';
$pageRobots = 'noindex, nofollow';
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container" style="max-width:620px; text-align:center;">
    <div style="background:#fff; border:1px solid var(--border-gold); border-radius:8px; padding:44px 30px;">
      <div style="font-size:12px; letter-spacing:0.16em; text-transform:uppercase; color:var(--gold-dark); font-weight:700; margin-bottom:10px;">404 · Page Not Found</div>
      <h1 class="display-font" style="font-size:36px; margin:0 0 12px; color:var(--burgundy);">This Jewellery Page Could Not Be Found</h1>
      <p style="font-size:15px; color:#5A4B45; margin:0 0 26px; line-height:1.6;">
        The page you requested may have moved or is no longer available. Explore our active made-to-order Real Gold designs and Imitation Jewellery collection below.
      </p>
      <div style="display:flex; gap:12px; justify-content:center; flex-wrap:wrap;">
        <a href="index.php" class="btn-primary">Return to Homepage</a>
        <a href="shop.php" class="btn-outline">Browse Jewellery Store</a>
      </div>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
