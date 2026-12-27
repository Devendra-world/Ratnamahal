<?php
$brand = getBrandIdentity();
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
?>
<footer class="site-footer">
  <div class="container">
    <div class="footer-grid">
      <div>
        <div class="brand-lockup" style="margin-bottom:12px;">
          <span class="brand-wordmark" style="color:#E2C078;"><?= e($brand['name']) ?></span>
          <span class="brand-descriptor" style="color:rgba(226,192,120,0.85);"><?= e($brand['descriptor']) ?></span>
        </div>
        <p style="font-size:14px; color:#E2C078; font-style:italic; margin:0 0 10px; font-family:var(--font-display); font-size:18px;">
          <?= e($brand['tagline']) ?>
        </p>
        <p style="font-size:13px; max-width:34ch; margin:0 0 12px; color:rgba(255,250,242,0.82);">
          <?= e($brand['online_store_notice']) ?>
        </p>
        <?php if ($brand['contact_email'] !== ''): ?>
          <div style="font-size:13px; color:#E2C078;"><?= e($brand['contact_email']) ?></div>
        <?php endif; ?>
      </div>

      <div>
        <h4 class="footer-heading"><?= e($brand['real_gold_title']) ?></h4>
        <ul class="footer-links" style="font-size:13px;">
          <li style="color:rgba(255,250,242,0.82);">Made to Order · Price on Request</li>
          <li><a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['real_gold_phone'])) ?>">Phone: <span class="tabular"><?= e($brand['real_gold_phone']) ?></span></a></li>
          <li style="color:rgba(255,250,242,0.75); line-height:1.5;">Business Location: <?= e($brand['real_gold_location']) ?></li>
          <li style="margin-top:6px;">
            <a href="<?= e($waRealGold) ?>" target="_blank" rel="noopener noreferrer" style="color:#E2C078; font-weight:600;">WhatsApp Real Gold Team &rarr;</a>
          </li>
        </ul>
      </div>

      <div>
        <h4 class="footer-heading"><?= e($brand['imitation_title']) ?></h4>
        <ul class="footer-links" style="font-size:13px;">
          <li style="color:rgba(255,250,242,0.82);">Online Imitation Jewellery Collection</li>
          <li>
            <strong style="color:#FFFDF9;"><?= e($brand['imitation_contact_1_name']) ?></strong>:
            <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['imitation_contact_1_phone'])) ?>" class="tabular"><?= e($brand['imitation_contact_1_phone']) ?></a>
            · <a href="<?= e($waImit1) ?>" target="_blank" rel="noopener noreferrer" style="color:#E2C078;">WhatsApp</a>
          </li>
          <li>
            <strong style="color:#FFFDF9;"><?= e($brand['imitation_contact_2_name']) ?></strong>:
            <a href="tel:+91<?= e(preg_replace('/\D+/', '', $brand['imitation_contact_2_phone'])) ?>" class="tabular"><?= e($brand['imitation_contact_2_phone']) ?></a>
            · <a href="<?= e($waImit2) ?>" target="_blank" rel="noopener noreferrer" style="color:#E2C078;">WhatsApp</a>
          </li>
          <li><a href="shop.php?department=imitation_gold">Shop Imitation Online &rarr;</a></li>
        </ul>
      </div>

      <div>
        <h4 class="footer-heading">Online Store</h4>
        <ul class="footer-links">
          <li><a href="shop.php?department=original_gold">Real Gold Jewellery Designs</a></li>
          <li><a href="shop.php?department=imitation_gold">Imitation Jewellery Collection</a></li>
          <li><a href="ahmedabad-jewellers.php">Ahmedabad Jewellers (Ratanpole)</a></li>
          <li><a href="about.php">About <?= e($brand['name']) ?></a></li>
          <li><a href="contact.php">Contact Our Jewellery Team</a></li>
          <li><a href="account.php">My Account</a></li>
          <li><a href="orders.php">Order History</a></li>
          <li><a href="shipping-returns.php">Shipping &amp; Returns</a></li>
        </ul>
      </div>
    </div>
    <div class="footer-bottom">
      <span>&copy; <?= date('Y') ?> <?= e($brand['name']) ?> · <?= e($brand['descriptor']) ?>. All rights reserved.</span>
      <span>
        <a href="privacy-policy.php" style="color:rgba(255,250,242,0.82); text-decoration:none;">Privacy Policy</a>
        &nbsp;·&nbsp;
        <a href="terms.php" style="color:rgba(255,250,242,0.82); text-decoration:none;">Terms</a>
        &nbsp;·&nbsp;
        <a href="shipping-returns.php" style="color:rgba(255,250,242,0.82); text-decoration:none;">Shipping &amp; Returns</a>
      </span>
    </div>
  </div>
</footer>

<!-- Quick View Modal -->
<div id="quickViewModal" style="display:none; position:fixed; inset:0; z-index:90; background:rgba(20,10,8,0.68); align-items:center; justify-content:center; padding:20px;">
  <div class="qv-card">
    <button type="button" id="qvCloseBtn" style="position:absolute; top:12px; right:12px; background:#fff; border:1px solid #ddd; border-radius:4px; padding:6px 10px; cursor:pointer;">Close</button>
    <img id="qvImg" src="" alt="" style="width:100%; height:100%; object-fit:cover; min-height:240px; max-height:360px;">
    <div style="padding:28px; display:flex; flex-direction:column; gap:12px;">
      <div id="qvMeta" style="font-size:12px; color:#665852;"></div>
      <h3 id="qvTitle" class="display-font" style="font-size:26px; margin:0; color:#231410;"></h3>
      <div id="qvPrice" class="tabular" style="font-size:20px; font-weight:700; color:#4A0E1B;"></div>
      <p id="qvDesc" style="font-size:14px; color:#4A3E39; margin:0;"></p>
      <div style="margin-top:auto; display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
        <form id="qvAddToBagForm" action="actions/cart-actions.php" method="post" style="display:inline-flex; gap:10px; flex-wrap:wrap; margin:0;">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="product_id" id="qvProductId" value="">
          <input type="hidden" name="quantity" value="1">
          <button type="submit" class="btn-primary">Add to Bag</button>
        </form>
        <a id="qvEnquireLink" href="#" class="btn-primary" style="display:none;">Enquire About This Design</a>
        <a id="qvLink" href="#" class="btn-outline">Full Details</a>
      </div>
    </div>
  </div>
</div>

<script src="assets/js/main.js?v=28" defer></script>
<script src="assets/js/animations.js?v=21" defer></script>
<script src="assets/js/cart.js?v=21" defer></script>
</body>
</html>
