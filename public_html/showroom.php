<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
$pdo = getDB();

$brand = getBrandIdentity();
$categories = getVisibleCategories();

$department = trim((string) ($_GET['department'] ?? ''));
if (!in_array($department, ['original_gold', 'imitation_gold'], true)) {
    $department = '';
}
$categorySlug = trim((string) ($_GET['category'] ?? ''));
$searchQ      = trim((string) ($_GET['q'] ?? ''));
$perBay       = 12;
$bay          = max(1, (int) ($_GET['bay'] ?? 1));

$where  = ['p.is_active = 1'];
$params = [];

if ($department !== '') {
    $where[]  = 'p.department = ?';
    $params[] = $department;
}
if ($categorySlug !== '') {
    $where[]  = 'c.slug = ?';
    $params[] = $categorySlug;
}
if ($searchQ !== '') {
    $where[]  = '(p.name LIKE ? OR p.sku LIKE ? OR p.short_description LIKE ?)';
    $like     = '%' . $searchQ . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

// Show ONLY real site products that actually have an uploaded image in product_images
$where[] = "EXISTS (SELECT 1 FROM product_images pi2 WHERE pi2.product_id = p.id AND pi2.image_path IS NOT NULL AND TRIM(pi2.image_path) != '')";
$whereSql = implode(' AND ', $where);

$countStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE {$whereSql}"
);
$countStmt->execute($params);
$totalProducts = (int) $countStmt->fetchColumn();
$totalBays     = max(1, (int) ceil($totalProducts / $perBay));
$bay           = min($bay, $totalBays);
$offset        = ($bay - 1) * $perBay;

$pricingModeSelect = hasProductExtendedColumns() ? 'p.pricing_mode,' : "'fixed' AS pricing_mode,";
$sql = "SELECT p.id, p.name, p.slug, p.sku, p.department, {$pricingModeSelect} p.gold_purity, p.plating_type,
               p.price, p.compare_at_price, p.stock_qty, p.short_description, p.description,
               c.name AS category_name, c.slug AS category_slug,
               (SELECT pi.image_path FROM product_images pi
                WHERE pi.product_id = p.id AND pi.image_path IS NOT NULL AND TRIM(pi.image_path) != ''
                ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS primary_image
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE {$whereSql}
        ORDER BY p.is_featured DESC, p.id DESC
        LIMIT ? OFFSET ?";

$stmt = $pdo->prepare($sql);
foreach ($params as $idx => $val) {
    $stmt->bindValue($idx + 1, $val);
}
$stmt->bindValue(count($params) + 1, $perBay, PDO::PARAM_INT);
$stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

// Fetch all gallery images for this bay's products so inspection modal supports switching angles
$productIds = array_map(static fn(array $r): int => (int) $r['id'], $rows);
$imagesByProduct = [];
if (!empty($productIds)) {
    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $imgStmt = $pdo->prepare(
        "SELECT product_id, image_path, alt_text
         FROM product_images
         WHERE product_id IN ({$placeholders}) AND image_path IS NOT NULL AND TRIM(image_path) != ''
         ORDER BY is_primary DESC, sort_order ASC, id ASC"
    );
    $imgStmt->execute($productIds);
    foreach ($imgStmt->fetchAll() as $im) {
        $pid = (int) $im['product_id'];
        $imagesByProduct[$pid][] = [
            'src' => (string) $im['image_path'],
            'alt' => (string) ($im['alt_text'] ?? ''),
        ];
    }
}

$showroomItems = [];
foreach ($rows as $row) {
    $pid      = (int) $row['id'];
    $isReal   = isMadeToOrderGold($row);
    $primary  = trim((string) ($row['primary_image'] ?? ''));
    if ($primary === '') {
        continue;
    }
    $gallery = $imagesByProduct[$pid] ?? [['src' => $primary, 'alt' => (string) $row['name']]];
    $desc    = trim(strip_tags((string) ($row['short_description'] ?: $row['description'] ?: '')));
    if (mb_strlen($desc) > 220) {
        $desc = mb_substr($desc, 0, 217) . '...';
    }
    $mrpVal   = (float) ($row['compare_at_price'] ?? 0);
    $priceVal = (float) ($row['price'] ?? 0);
    $hasMrp   = (!$isReal && $mrpVal > $priceVal && $priceVal > 0);

    $waMsg = $isReal
        ? ('Hello ' . $brand['real_gold_title'] . ', I viewed this design inside your 360° Virtual Showroom: ' . $row['name'] . ' (SKU: ' . $row['sku'] . '). Please share customization options and a quotation.')
        : ('Hello ' . $brand['imitation_contact_1_name'] . ', I viewed ' . $row['name'] . ' (SKU: ' . $row['sku'] . ') in your 360° Virtual Showroom.');
    $waPhone = $isReal ? $brand['real_gold_phone'] : $brand['imitation_contact_1_phone'];

    $showroomItems[] = [
        'id'                => $pid,
        'name'              => (string) $row['name'],
        'slug'              => (string) $row['slug'],
        'sku'               => (string) $row['sku'],
        'department'        => (string) $row['department'],
        'is_real_gold'      => $isReal,
        'division_label'    => $isReal ? 'Real Gold · Made to Order' : 'Imitation Jewellery · Online Store',
        'category_name'     => (string) ($row['category_name'] ?? ''),
        'gold_purity'       => (string) ($row['gold_purity'] ?? ''),
        'plating_type'      => (string) ($row['plating_type'] ?? ''),
        'price'             => $isReal ? null : $priceVal,
        'price_formatted'   => $isReal ? 'Price on Request' : formatINR($priceVal),
        'mrp_formatted'     => $hasMrp ? formatINR($mrpVal) : '',
        'stock_qty'         => $isReal ? null : max(0, (int) ($row['stock_qty'] ?? 0)),
        'short_description' => $desc,
        'primary_image'     => $primary,
        'images'            => $gallery,
        'product_url'       => 'product.php?slug=' . rawurlencode((string) $row['slug']),
        'enquiry_url'       => 'product.php?slug=' . rawurlencode((string) $row['slug']) . '#designEnquirySection',
        'whatsapp_url'      => buildWhatsAppUrl($waPhone, $waMsg),
    ];
}

// Preserve active query parameters for Prev/Next Bay links
$baseBayParams = [];
if ($department !== '') {
    $baseBayParams['department'] = $department;
}
if ($categorySlug !== '') {
    $baseBayParams['category'] = $categorySlug;
}
if ($searchQ !== '') {
    $baseBayParams['q'] = $searchQ;
}
$prevBayUrl = $bay > 1 ? ('showroom.php?' . http_build_query(array_merge($baseBayParams, ['bay' => $bay - 1]))) : '';
$nextBayUrl = $bay < $totalBays ? ('showroom.php?' . http_build_query(array_merge($baseBayParams, ['bay' => $bay + 1]))) : '';

$salonHeading = $department === 'original_gold'
    ? 'Real Gold Salon'
    : ($department === 'imitation_gold' ? 'Imitation Boutique' : 'Grand Royal Showroom');

$showroomPayload = [
    'brandName'    => $brand['name'],
    'salonTitle'   => $salonHeading,
    'department'   => $department,
    'category'     => $categorySlug,
    'searchQuery'  => $searchQ,
    'bay'          => $bay,
    'totalBays'    => $totalBays,
    'totalItems'   => $totalProducts,
    'prevBayUrl'   => $prevBayUrl,
    'nextBayUrl'   => $nextBayUrl,
    'csrfToken'    => csrfToken(),
    'cartCount'    => getCartItemCount(),
    'cartEndpoint' => 'actions/cart-actions.php',
    'cartUrl'      => 'cart.php',
    'checkoutUrl'  => 'checkout.php',
    'items'        => $showroomItems,
];

$pageTitle       = '360° Virtual Jewellery Showroom | ' . $brand['name'];
$pageDescription = 'Walk virtually through the ' . $brand['name'] . ' 360° jewellery showroom in Ahmedabad. Inspect real gold made-to-order designs and imitation jewellery up close with zoom, then add to bag and checkout.';
$pageCanonical   = 'showroom.php';
$pageSchemaGraph = [
    buildBreadcrumbSchema([
        ['name' => 'Home', 'url' => ''],
        ['name' => '360° Virtual Showroom', 'url' => 'showroom.php'],
    ]),
];

include __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="assets/css/showroom.css?v=31">

<main class="sr-page" id="showroomPage" aria-label="360 Degree Virtual Jewellery Showroom">
  <!-- Main Interactive 3D Viewport (WebGL or Universal CSS 3D 360° Engine) -->
  <section class="sr-stage" id="srStage" aria-label="Interactive 3D Jewellery Showroom">
    <canvas id="srCanvas" class="sr-canvas" role="img" aria-label="360-degree virtual luxury jewellery showroom"></canvas>
    <div id="srCssStage" class="sr-css-stage" hidden role="region" aria-label="Interactive 360-degree virtual jewellery showroom"></div>

    <!-- Top-Left Minimal Salon Title Badge -->
    <div class="sr-corner-title">
      <div class="sr-corner-kicker"><?= e($brand['name']) ?> &middot; 360&deg; Virtual Tour</div>
      <h1 class="sr-corner-heading"><?= e($salonHeading) ?></h1>
      <div class="sr-corner-meta tabular">
        Bay <?= $bay ?> of <?= $totalBays ?> &middot; <?= count($showroomItems) ?> shown (<?= $totalProducts ?> total)
      </div>
    </div>

    <!-- Top-Right Subtle Utility Toggle (2D Grid / Reset Camera) -->
    <div class="sr-corner-actions">
      <button type="button" class="sr-chip-btn" id="srViewToggleBtn" title="Switch between 3D Showroom and 2D Gallery Grid">
        2D Grid
      </button>
      <button type="button" class="sr-chip-btn" id="srResetCamBtn" title="Return to showroom entrance view">
        Reset View
      </button>
    </div>

    <!-- Loading Overlay -->
    <div class="sr-loader" id="srLoader" aria-live="polite">
      <div class="sr-loader-card">
        <div class="sr-loader-spinner" aria-hidden="true"></div>
        <div class="sr-loader-title">Opening <?= e($salonHeading) ?></div>
        <p class="sr-loader-sub">Arranging your jewellery pieces &amp; matching display colors&hellip;</p>
      </div>
    </div>

    <!-- Empty Database / No Matches State -->
    <?php if (empty($showroomItems)): ?>
      <div class="sr-empty-overlay">
        <div class="sr-empty-card">
          <h2 class="display-font">No Jewellery Found in This Gallery Filter</h2>
          <p>Only uploaded jewellery pieces with active photos are displayed inside the virtual showroom. Try clearing your search or switching divisions.</p>
          <div class="sr-empty-btns">
            <a href="showroom.php" class="btn-primary">Show All Jewellery</a>
            <a href="shop.php" class="btn-outline">Browse Online Store</a>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <!-- Subtle Walk Hint (dismisses on first interaction) -->
    <div class="sr-hint-bar" id="srHintBar">
      Drag to look 360&deg; &middot; Scroll or Arrows/WASD to roam &middot; Click any jewellery to zoom &amp; shop
    </div>

    <!-- Collapsible Bottom Showroom Dock -->
    <div class="sr-dock-wrap" id="srDockWrap">
      <button type="button" class="sr-dock-toggle" id="srDockToggle" aria-expanded="true" aria-controls="srDock" title="Show or hide showroom controls (H)">
        <span id="srDockToggleLabel">Hide Controls</span>
      </button>

      <div class="sr-dock" id="srDock" role="toolbar" aria-label="Showroom navigation and filters">
        <!-- Row 1: Division Tabs + Room Teleport + Bay Navigation -->
        <div class="sr-dock-row">
          <div class="sr-seg-group" role="group" aria-label="Jewellery division">
            <a href="showroom.php<?= $categorySlug !== '' || $searchQ !== '' ? '?' . e(http_build_query(array_filter(['category' => $categorySlug, 'q' => $searchQ]))) : '' ?>"
               class="sr-seg-btn <?= $department === '' ? 'is-active' : '' ?>">All</a>
            <a href="showroom.php?<?= e(http_build_query(array_filter(['department' => 'original_gold', 'category' => $categorySlug, 'q' => $searchQ]))) ?>"
               class="sr-seg-btn <?= $department === 'original_gold' ? 'is-active' : '' ?>">Real Gold</a>
            <a href="showroom.php?<?= e(http_build_query(array_filter(['department' => 'imitation_gold', 'category' => $categorySlug, 'q' => $searchQ]))) ?>"
               class="sr-seg-btn <?= $department === 'imitation_gold' ? 'is-active' : '' ?>">Imitation</a>
          </div>

          <div class="sr-zone-group" role="group" aria-label="Showroom viewpoints">
            <button type="button" class="sr-zone-btn is-active" data-sr-zone="entrance">Entrance</button>
            <button type="button" class="sr-zone-btn" data-sr-zone="island">Center</button>
            <button type="button" class="sr-zone-btn" data-sr-zone="left">Left Wing</button>
            <button type="button" class="sr-zone-btn" data-sr-zone="right">Right Wing</button>
            <button type="button" class="sr-zone-btn" data-sr-zone="back">Overview</button>
          </div>

          <?php if ($totalBays > 1): ?>
            <div class="sr-bay-nav" role="group" aria-label="Gallery bay navigation">
              <?php if ($prevBayUrl !== ''): ?>
                <a href="<?= e($prevBayUrl) ?>" class="sr-bay-btn" rel="prev">&larr; Prev Bay</a>
              <?php else: ?>
                <span class="sr-bay-btn is-disabled">&larr; Prev Bay</span>
              <?php endif; ?>

              <form method="get" action="showroom.php" class="sr-bay-jump">
                <?php if ($department !== ''): ?><input type="hidden" name="department" value="<?= e($department) ?>"><?php endif; ?>
                <?php if ($categorySlug !== ''): ?><input type="hidden" name="category" value="<?= e($categorySlug) ?>"><?php endif; ?>
                <?php if ($searchQ !== ''): ?><input type="hidden" name="q" value="<?= e($searchQ) ?>"><?php endif; ?>
                <label for="srBaySelect" class="sr-only">Jump to gallery bay</label>
                <select id="srBaySelect" name="bay" class="sr-select sr-select-compact" onchange="this.form.submit()">
                  <?php for ($b = 1; $b <= $totalBays; $b++): ?>
                    <option value="<?= $b ?>" <?= $b === $bay ? 'selected' : '' ?>>Bay <?= $b ?> / <?= $totalBays ?></option>
                  <?php endfor; ?>
                </select>
              </form>

              <?php if ($nextBayUrl !== ''): ?>
                <a href="<?= e($nextBayUrl) ?>" class="sr-bay-btn" rel="next">Next Bay &rarr;</a>
              <?php else: ?>
                <span class="sr-bay-btn is-disabled">Next Bay &rarr;</span>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>

        <!-- Row 2: Category & Search Filter -->
        <form method="get" action="showroom.php" class="sr-dock-filter">
          <?php if ($department !== ''): ?>
            <input type="hidden" name="department" value="<?= e($department) ?>">
          <?php endif; ?>
          <select name="category" class="sr-select" aria-label="Filter by jewellery category">
            <option value="">All Categories</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?= e((string) $cat['slug']) ?>" <?= $categorySlug === (string) $cat['slug'] ? 'selected' : '' ?>>
                <?= e((string) $cat['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <input type="search" name="q" value="<?= e($searchQ) ?>" placeholder="Search name or SKU..." class="sr-input" aria-label="Search showroom jewellery">
          <button type="submit" class="sr-filter-btn">Go</button>
          <?php if ($department !== '' || $categorySlug !== '' || $searchQ !== ''): ?>
            <a href="showroom.php" class="sr-filter-clear">Clear</a>
          <?php endif; ?>
        </form>
      </div>
    </div>

    <!-- Compact On-Screen Walk Pad (for Touch Devices & Easy One-Hand Roaming) -->
    <div class="sr-dpad" aria-label="Walk controls">
      <button type="button" class="sr-dpad-btn sr-dpad-up" data-sr-move="forward" aria-label="Walk forward">&uarr;</button>
      <div class="sr-dpad-mid">
        <button type="button" class="sr-dpad-btn" data-sr-move="left" aria-label="Turn or step left">&larr;</button>
        <button type="button" class="sr-dpad-btn" data-sr-move="right" aria-label="Turn or step right">&rarr;</button>
      </div>
      <button type="button" class="sr-dpad-btn sr-dpad-down" data-sr-move="back" aria-label="Walk backward">&darr;</button>
    </div>

    <!-- Subtle Hover Label When Pointing at a Display Case -->
    <div class="sr-hover-tag" id="srHoverTag" hidden></div>
  </section>

  <!-- 2D Fallback / Quick Gallery Grid (Shown when user clicks "2D Grid" or if WebGL unavailable) -->
  <section class="sr-grid-fallback" id="srGridFallback" hidden aria-label="Showroom Gallery Grid">
    <div class="container sr-grid-inner">
      <div class="sr-grid-head">
        <div>
          <div class="section-kicker"><?= e($brand['name']) ?> &middot; Bay <?= $bay ?> of <?= $totalBays ?></div>
          <h2 class="display-font sr-grid-title"><?= e($salonHeading) ?> Gallery</h2>
        </div>
        <button type="button" class="btn-primary" id="srBackTo3dBtn">Enter 3D Showroom</button>
      </div>

      <p class="sr-grid-notice" id="srWebglNotice" hidden>
        Showing gallery grid mode. You can switch back to the interactive 360&deg; showroom anytime or inspect every jewellery piece up close with zoom, add to bag, and checkout right here.
      </p>

      <?php if (!empty($showroomItems)): ?>
        <div class="sr-cards-grid">
          <?php foreach ($showroomItems as $idx => $item): ?>
            <article class="sr-grid-card" data-sr-index="<?= $idx ?>">
              <button type="button" class="sr-grid-card-img-btn" data-sr-inspect="<?= $idx ?>" aria-label="Inspect <?= e($item['name']) ?> up close">
                <img src="<?= e($item['primary_image']) ?>" alt="<?= e($item['name']) ?>" loading="lazy" decoding="async" data-sr-bg-match="1">
              </button>
              <div class="sr-grid-card-body">
                <div class="sr-grid-card-div"><?= e($item['is_real_gold'] ? 'Real Gold' : 'Imitation') ?> &middot; SKU <?= e($item['sku']) ?></div>
                <h3 class="sr-grid-card-name"><?= e($item['name']) ?></h3>
                <div class="sr-grid-card-price tabular"><?= e($item['price_formatted']) ?></div>
                <button type="button" class="btn-outline sr-grid-inspect-btn" data-sr-inspect="<?= $idx ?>">Inspect &amp; Zoom</button>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($totalBays > 1): ?>
        <div class="sr-grid-pager">
          <?php if ($prevBayUrl !== ''): ?>
            <a href="<?= e($prevBayUrl) ?>" class="pagination-btn">&larr; Previous Bay</a>
          <?php endif; ?>
          <span class="sr-grid-pager-info tabular">Bay <?= $bay ?> of <?= $totalBays ?></span>
          <?php if ($nextBayUrl !== ''): ?>
            <a href="<?= e($nextBayUrl) ?>" class="pagination-btn">Next Bay &rarr;</a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <!-- Close-Up Jewellery Inspection & Zoom Modal (Synchronized with Website Bag & Checkout) -->
  <div class="sr-modal" id="srInspectModal" role="dialog" aria-modal="true" aria-labelledby="srModalTitle" hidden>
    <div class="sr-modal-backdrop" id="srModalBackdrop"></div>
    <div class="sr-modal-dialog">
      <button type="button" class="sr-modal-close" id="srModalClose" aria-label="Close inspection view">&times;</button>

      <div class="sr-modal-layout">
        <!-- Left: Color-Matched Interactive Zoom Stage -->
        <div class="sr-modal-viewer" id="srModalViewer">
          <div class="sr-zoom-stage" id="srZoomStage" aria-label="Zoomable product image stage">
            <img id="srModalImg" src="" alt="" draggable="false">
          </div>

          <div class="sr-zoom-bar">
            <button type="button" class="sr-zoom-btn" id="srZoomOut" aria-label="Zoom out">&minus;</button>
            <input type="range" id="srZoomSlider" min="1" max="4" step="0.1" value="1" aria-label="Zoom level">
            <button type="button" class="sr-zoom-btn" id="srZoomIn" aria-label="Zoom in">+</button>
            <span class="sr-zoom-val tabular" id="srZoomVal">1.0&times;</span>
            <button type="button" class="sr-zoom-reset" id="srZoomReset">Reset</button>
          </div>

          <div class="sr-modal-thumbs" id="srModalThumbs" hidden></div>
        </div>

        <!-- Right: Details, Live Cart Actions & Prev/Next -->
        <div class="sr-modal-info">
          <div class="sr-modal-div" id="srModalDivision"></div>
          <h2 class="display-font sr-modal-title" id="srModalTitle"></h2>
          <div class="sr-modal-sku tabular" id="srModalSku"></div>

          <div class="sr-modal-price-row">
            <span class="sr-modal-price tabular" id="srModalPrice"></span>
            <span class="sr-modal-mrp tabular" id="srModalMrp" hidden></span>
          </div>

          <div class="sr-modal-stock" id="srModalStock"></div>
          <div class="sr-modal-meta" id="srModalMeta"></div>
          <p class="sr-modal-desc" id="srModalDesc"></p>

          <!-- Imitation Jewellery: Add to Bag & Checkout (AJAX syncs top-right website Bag badge) -->
          <div class="sr-modal-cart-area" id="srModalCartArea" hidden>
            <div class="sr-qty-row">
              <label for="srQtyInput">Quantity</label>
              <div class="sr-qty-box">
                <button type="button" class="sr-qty-btn" id="srQtyMinus" aria-label="Decrease quantity">&minus;</button>
                <input type="number" id="srQtyInput" min="1" value="1" class="sr-qty-input tabular" aria-label="Quantity">
                <button type="button" class="sr-qty-btn" id="srQtyPlus" aria-label="Increase quantity">+</button>
              </div>
            </div>

            <div class="sr-modal-actions">
              <button type="button" class="btn-primary sr-action-btn" id="srAddToBagBtn">Add to Bag</button>
              <button type="button" class="btn-gold sr-action-btn" id="srCheckoutBtn">Buy &amp; Checkout</button>
            </div>
          </div>

          <!-- Real Gold (Made to Order): Respect site business rules -->
          <div class="sr-modal-enquire-area" id="srModalEnquireArea" hidden>
            <div class="sr-mto-note">
              Genuine gold jewellery is crafted <strong>Made to Order</strong>. Request a personalized quotation for purity, weight, and customization.
            </div>
            <div class="sr-modal-actions">
              <a href="#" class="btn-primary sr-action-btn" id="srEnquireBtn">Enquire About Design</a>
              <a href="#" target="_blank" rel="noopener noreferrer" class="btn-whatsapp sr-action-btn" id="srWhatsappBtn">WhatsApp Showroom</a>
            </div>
          </div>

          <!-- Inline Bag Feedback / Confirmation -->
          <div class="sr-modal-feedback" id="srModalFeedback" hidden role="status" aria-live="polite"></div>

          <div class="sr-modal-foot">
            <a href="#" class="sr-detail-link" id="srViewProductLink">View Full Details &rarr;</a>
            <div class="sr-piece-nav">
              <button type="button" class="sr-piece-btn" id="srPrevPiece">&larr; Prev</button>
              <span class="sr-piece-counter tabular" id="srPieceCounter">1 / 1</span>
              <button type="button" class="sr-piece-btn" id="srNextPiece">Next &rarr;</button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Live Toast Notification -->
  <div class="sr-toast" id="srToast" role="status" aria-live="polite" hidden></div>
</main>

<script id="showroomData" type="application/json"><?= json_encode(
    $showroomPayload,
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?></script>

<script type="module" src="assets/js/showroom.js?v=31"></script>

<?php include __DIR__ . '/includes/footer.php'; ?>
