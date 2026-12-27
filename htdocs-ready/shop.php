<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/promo-banners.php';
$pdo = getDB();

$department = $_GET['department'] ?? '';
$categorySlug = $_GET['category'] ?? '';
$collection = $_GET['collection'] ?? '';
$purity = $_GET['purity'] ?? '';
$availability = $_GET['availability'] ?? '';
$minPrice = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? max(0.0, (float) $_GET['min_price']) : null;
$maxPrice = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? max(0.0, (float) $_GET['max_price']) : null;
$sort = $_GET['sort'] ?? 'newest';
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 12;

$where = ['p.is_active = 1'];
$params = [];

$isOriginalOnly = ($department === 'original_gold');

if (in_array($department, ['original_gold', 'imitation_gold'], true)) {
    $where[] = 'p.department = ?';
    $params[] = $department;
}
if ($categorySlug !== '') {
    $where[] = 'c.slug = ?';
    $params[] = $categorySlug;
}
if ($collection !== '' && in_array($collection, ['bridal', 'royal', 'festive', 'daily_wear', 'limited_edition', 'party_wear'], true)) {
    $where[] = 'p.collection_tag = ?';
    $params[] = $collection;
}
if ($purity !== '' && in_array($purity, ['18K', '20K', '22K', '24K'], true)) {
    $where[] = 'p.gold_purity = ?';
    $params[] = $purity;
}
if ($availability !== '' && in_array($availability, ['in_stock', 'made_to_order'], true)) {
    $where[] = 'p.availability_status = ?';
    $params[] = $availability;
}
// Price filters apply exclusively to fixed-price Imitation Gold inventory so Real Gold stays Price on Request
if (!$isOriginalOnly && $minPrice !== null) {
    $where[] = "(p.department = 'imitation_gold' AND p.price >= ?)";
    $params[] = $minPrice;
}
if (!$isOriginalOnly && $maxPrice !== null) {
    $where[] = "(p.department = 'imitation_gold' AND p.price <= ?)";
    $params[] = $maxPrice;
}

if ($isOriginalOnly && in_array($sort, ['price_asc', 'price_desc'], true)) {
    $sort = 'newest';
}

$orderSql = match ($sort) {
    'price_asc'  => "CASE WHEN p.department = 'imitation_gold' THEN 0 ELSE 1 END ASC, CASE WHEN p.department = 'imitation_gold' THEN p.price ELSE 0 END ASC, p.id DESC",
    'price_desc' => "CASE WHEN p.department = 'imitation_gold' THEN 0 ELSE 1 END ASC, CASE WHEN p.department = 'imitation_gold' THEN p.price ELSE 0 END DESC, p.id DESC",
    'popular'    => 'p.is_bestseller DESC, p.views_count DESC',
    default      => 'p.id DESC',
};

$whereSql = implode(' AND ', $where);
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE $whereSql");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT p.*, c.name AS category_name,
        (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE $whereSql
        ORDER BY $orderSql
        LIMIT ? OFFSET ?";
$stmt = $pdo->prepare($sql);
foreach ($params as $idx => $val) {
    $stmt->bindValue($idx + 1, $val);
}
$stmt->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
$stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
$stmt->execute();
$products = $stmt->fetchAll();

$categories = getVisibleCategories();
$wishlistIds = getCustomerWishlistIds();
$brand = getBrandIdentity();
if ($department === 'original_gold') {
    $pageTitle       = 'Real Gold Jewellery Designs in Ahmedabad — Made to Order | ' . $brand['name'];
    $pageDescription = 'Browse made-to-order real gold jewellery designs from RATNAMAHAL, Ratanpole, Ahmedabad. Bridal gold necklaces, earrings, bangles, and rings — Price on Request.';
} elseif ($department === 'imitation_gold') {
    $pageTitle       = 'Imitation Jewellery Online Store — Bridal & Festive Sets | ' . $brand['name'];
    $pageDescription = 'Shop imitation jewellery online at RATNAMAHAL, Ahmedabad. Affordable bridal imitation necklace sets, party wear chokers, and temple bangles with INR pricing.';
} else {
    $pageTitle       = 'Gold & Imitation Jewellery Collections — Ahmedabad | ' . $brand['name'];
    $pageDescription = 'Explore made-to-order Real Gold jewellery designs (Price on Request) and ready-to-order Imitation Jewellery collections from RATNAMAHAL, Ahmedabad.';
}

$hasExtraFilter = ($collection !== '' || $purity !== '' || $availability !== '' || $minPrice !== null || $maxPrice !== null || $sort !== 'newest' || $page > 1);
if ($categorySlug !== '' && $department === '' && !$hasExtraFilter) {
    $pageCanonical = 'category.php?slug=' . rawurlencode($categorySlug);
    $pageRobots    = 'noindex, follow';
} elseif ($hasExtraFilter || ($categorySlug !== '' && $department !== '')) {
    $pageRobots = 'noindex, follow';
    $pageCanonical = in_array($department, ['original_gold', 'imitation_gold'], true)
        ? 'shop.php?department=' . $department
        : 'shop.php';
} elseif (in_array($department, ['original_gold', 'imitation_gold'], true)) {
    $pageCanonical = 'shop.php?department=' . $department;
} else {
    $pageCanonical = 'shop.php';
}

$shopCrumbName = $department === 'original_gold'
    ? 'Real Gold Jewellery'
    : ($department === 'imitation_gold' ? 'Imitation Jewellery' : 'All Collections');
$pageSchemaGraph = [
    buildBreadcrumbSchema([
        ['name' => 'Home', 'url' => ''],
        ['name' => $shopCrumbName, 'url' => $pageCanonical],
    ]),
    [
        '@type'       => 'CollectionPage',
        'name'        => $shopCrumbName . ' — ' . $brand['name'],
        'description' => $pageDescription,
        'url'         => buildAbsoluteUrl($pageCanonical),
    ],
];

$waRealGold = buildWhatsAppUrl(
    $brand['real_gold_phone'],
    'Hello ' . $brand['real_gold_title'] . ', I am exploring your made-to-order gold jewellery designs and would like to discuss customization.'
);

include __DIR__ . '/includes/header.php';
renderPromotionalBannerSlot('shop_top');
?>
<section class="section" style="padding-top:36px;">
  <div class="container">
    <nav class="breadcrumb-nav" aria-label="Breadcrumb">
      <a href="index.php">Home</a>
      <span class="breadcrumb-sep">/</span>
      <span aria-current="page"><?= e($shopCrumbName) ?></span>
    </nav>
    <div class="section-head">
      <div>
        <div class="section-kicker">
          <?= $department === 'original_gold'
              ? 'Made to Order · Price on Request · Contact for Customization'
              : ($department === 'imitation_gold'
                  ? 'Online Jewellery Collection · Shop Online'
                  : ($brand['name'] . ' · ' . $brand['descriptor'] . ' · Online Store')) ?>
        </div>
        <h1 class="section-title">
          <?= $department === 'original_gold'
              ? e($brand['real_gold_title'])
              : ($department === 'imitation_gold'
                  ? e($brand['imitation_title'])
                  : 'Online Jewellery Collection') ?>
        </h1>
      </div>
      <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
        <div style="font-size:14px; color:#665852;"><span class="tabular"><?= $totalRows ?></span> designs</div>
        <a href="showroom.php<?= in_array($department, ['original_gold', 'imitation_gold'], true) ? '?department=' . e($department) : '' ?>" class="btn-outline" style="padding:7px 14px; font-size:12.5px;">View in 360&deg; Showroom</a>
      </div>
    </div>

    <?php if ($department === 'original_gold'): ?>
      <div class="online-notice-bar" style="margin-bottom:24px; display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap;">
        <div style="max-width:72ch;">
          <?= e($brand['real_gold_description']) ?>
          <span style="display:block; margin-top:4px; font-size:12px; color:#665852;">
            Contact: <strong class="tabular"><?= e($brand['real_gold_phone']) ?></strong> · Business Location: <?= e($brand['real_gold_location']) ?>
          </span>
        </div>
        <a href="<?= e($waRealGold) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">WhatsApp for Customization</a>
      </div>
    <?php elseif ($department === 'imitation_gold'): ?>
      <div class="online-notice-bar" style="margin-bottom:24px;">
        <?= e($brand['imitation_description']) ?>
      </div>
    <?php endif; ?>

    <form method="get" action="shop.php" style="background:#fff; border:1px solid var(--border-hairline); border-radius:8px; padding:18px; margin-bottom:32px; display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:12px; align-items:end;">
      <?php if ($collection !== ''): ?>
        <input type="hidden" name="collection" value="<?= e($collection) ?>">
      <?php endif; ?>
      <?php if ($availability !== ''): ?>
        <input type="hidden" name="availability" value="<?= e($availability) ?>">
      <?php endif; ?>
      <div>
        <label style="font-size:12px; display:block; margin-bottom:4px;">Department</label>
        <select name="department" class="form-control">
          <option value="">Both Departments</option>
          <option value="original_gold" <?= $department === 'original_gold' ? 'selected' : '' ?>>Original Gold (Made to Order)</option>
          <option value="imitation_gold" <?= $department === 'imitation_gold' ? 'selected' : '' ?>>Imitation Gold (In Stock)</option>
        </select>
      </div>
      <div>
        <label style="font-size:12px; display:block; margin-bottom:4px;">Category</label>
        <select name="category" class="form-control">
          <option value="">All Categories</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= e($cat['slug']) ?>" <?= $categorySlug === $cat['slug'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label style="font-size:12px; display:block; margin-bottom:4px;">Gold Purity</label>
        <select name="purity" class="form-control">
          <option value="">Any Purity</option>
          <?php foreach (['18K','20K','22K','24K'] as $pur): ?>
            <option value="<?= $pur ?>" <?= $purity === $pur ? 'selected' : '' ?>><?= $pur ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label style="font-size:12px; display:block; margin-bottom:4px;">Sort By</label>
        <select name="sort" class="form-control">
          <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest Arrivals</option>
          <option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>>Popularity &amp; Bestsellers</option>
          <?php if (!$isOriginalOnly): ?>
            <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Imitation Price: Low to High</option>
            <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Imitation Price: High to Low</option>
          <?php endif; ?>
        </select>
      </div>
      <?php if (!$isOriginalOnly): ?>
      <div>
        <label style="font-size:12px; display:block; margin-bottom:4px;">Max Imitation Price (₹)</label>
        <input type="number" min="0" name="max_price" value="<?= $maxPrice !== null ? e((string) $maxPrice) : '' ?>" placeholder="e.g. 5000" class="form-control">
      </div>
      <?php endif; ?>
      <div style="display:flex; gap:8px;">
        <button type="submit" class="btn-primary" style="flex:1;">Apply</button>
        <a href="shop.php" class="btn-outline">Reset</a>
      </div>
    </form>

    <?php if (empty($products)): ?>
      <div style="background:#fff; border:1px solid var(--border-hairline); border-radius:8px; padding:48px; text-align:center;">
        <h3 class="display-font" style="font-size:26px; margin:0 0 8px;">No Jewellery Pieces Match Your Filter</h3>
        <p style="color:#665852; margin:0 0 20px;">Try clearing purity or price limits to view the full RatnaMahal atelier collection.</p>
        <a href="shop.php" class="btn-primary">View All Jewellery</a>
      </div>
    <?php else: ?>
      <div class="product-grid">
        <?php foreach ($products as $p): ?>
          <?php include __DIR__ . '/includes/product-card.php'; ?>
        <?php endforeach; ?>
      </div>

      <?= renderPaginationBar($page, $totalPages, 'shop.php', $_GET, 'Collection pagination') ?>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
