<?php
require_once __DIR__ . '/includes/functions.php';
$pdo   = getDB();
$brand = getBrandIdentity();

$rawQ         = trim((string) ($_GET['q'] ?? ''));
$q            = mb_substr(preg_replace('/\s+/u', ' ', $rawQ) ?? '', 0, 120);
$department   = trim((string) ($_GET['department'] ?? ''));
$categorySlug = trim((string) ($_GET['category'] ?? ''));
$availability = trim((string) ($_GET['availability'] ?? ''));
$maxPriceRaw  = trim((string) ($_GET['max_price'] ?? ''));
$maxPrice     = ($maxPriceRaw !== '' && is_numeric($maxPriceRaw)) ? max(0.0, (float) $maxPriceRaw) : null;
$sort         = trim((string) ($_GET['sort'] ?? ($q !== '' ? 'relevance' : 'newest')));
$page         = max(1, (int) ($_GET['page'] ?? 1));
$perPage      = 12;

if (!in_array($department, ['', 'original_gold', 'imitation_gold'], true)) {
    $department = '';
}
if (!in_array($availability, ['', 'in_stock', 'made_to_order'], true)) {
    $availability = '';
}
$isOriginalOnly = ($department === 'original_gold');
if ($isOriginalOnly) {
    $maxPrice = null;
    if (in_array($sort, ['price_asc', 'price_desc'], true)) {
        $sort = $q !== '' ? 'relevance' : 'newest';
    }
}
$allowedSorts = ['relevance', 'newest', 'popular', 'price_asc', 'price_desc'];
if (!in_array($sort, $allowedSorts, true)) {
    $sort = $q !== '' ? 'relevance' : 'newest';
}

$escapeLike = static function (string $value): string {
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
};

$where  = ['p.is_active = 1'];
$params = [];

$searchTokens = [];
if ($q !== '') {
    $rawTokens = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    foreach ($rawTokens as $tok) {
        $tok = trim($tok);
        if ($tok !== '') {
            $searchTokens[] = $tok;
        }
        if (count($searchTokens) >= 6) {
            break;
        }
    }
}

$searchFieldSql = "(
    p.name LIKE ? ESCAPE '\\\\'
    OR p.sku LIKE ? ESCAPE '\\\\'
    OR p.short_description LIKE ? ESCAPE '\\\\'
    OR p.description LIKE ? ESCAPE '\\\\'
    OR COALESCE(c.name, '') LIKE ? ESCAPE '\\\\'
    OR COALESCE(p.design_style, '') LIKE ? ESCAPE '\\\\'
    OR COALESCE(p.keywords, '') LIKE ? ESCAPE '\\\\'
    OR COALESCE(p.plating_type, '') LIKE ? ESCAPE '\\\\'
    OR COALESCE(p.imitation_material, '') LIKE ? ESCAPE '\\\\'
    OR COALESCE(p.gold_purity, '') LIKE ? ESCAPE '\\\\'
    OR COALESCE(p.colour, '') LIKE ? ESCAPE '\\\\'
)";

if (!empty($searchTokens)) {
    foreach ($searchTokens as $tok) {
        $likeVal = '%' . $escapeLike($tok) . '%';
        $where[] = $searchFieldSql;
        for ($f = 0; $f < 11; $f++) {
            $params[] = $likeVal;
        }
    }
}

if ($department !== '') {
    $where[]  = 'p.department = ?';
    $params[] = $department;
}
if ($categorySlug !== '') {
    $where[]  = 'c.slug = ?';
    $params[] = $categorySlug;
}
if ($availability !== '') {
    $where[]  = 'p.availability_status = ?';
    $params[] = $availability;
}
// Price range filtering applies strictly to Imitation Jewellery so Real Gold remains Price on Request
if (!$isOriginalOnly && $maxPrice !== null) {
    $where[]  = "(p.department = 'imitation_gold' AND p.price <= ?)";
    $params[] = $maxPrice;
}

$hasActiveQueryOrFilter = ($q !== '' || $department !== '' || $categorySlug !== '' || $availability !== '' || $maxPrice !== null);

$whereSql = implode(' AND ', $where);
$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE $whereSql"
);
$countStmt->execute($params);
$totalRows  = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$orderParams = [];
if ($sort === 'relevance' && $q !== '') {
    $exactSku    = $q;
    $prefixQuery = $escapeLike($q) . '%';
    $substrQuery = '%' . $escapeLike($q) . '%';
    $orderSql = "(
        CASE
            WHEN p.sku = ? THEN 120
            WHEN p.name LIKE ? ESCAPE '\\\\' THEN 95
            WHEN p.name LIKE ? ESCAPE '\\\\' THEN 75
            WHEN COALESCE(c.name, '') LIKE ? ESCAPE '\\\\' THEN 55
            WHEN COALESCE(p.design_style, '') LIKE ? ESCAPE '\\\\' OR COALESCE(p.keywords, '') LIKE ? ESCAPE '\\\\' THEN 40
            ELSE 15
        END
    ) DESC, p.is_featured DESC, p.is_bestseller DESC, p.id DESC";
    $orderParams = [$exactSku, $prefixQuery, $substrQuery, $substrQuery, $substrQuery, $substrQuery];
} else {
    $orderSql = match ($sort) {
        'price_asc'  => "CASE WHEN p.department = 'imitation_gold' THEN 0 ELSE 1 END ASC, CASE WHEN p.department = 'imitation_gold' THEN p.price ELSE 0 END ASC, p.id DESC",
        'price_desc' => "CASE WHEN p.department = 'imitation_gold' THEN 0 ELSE 1 END ASC, CASE WHEN p.department = 'imitation_gold' THEN p.price ELSE 0 END DESC, p.id DESC",
        'popular'    => 'p.is_bestseller DESC, p.views_count DESC, p.id DESC',
        default      => 'p.id DESC',
    };
}

$sql = "SELECT p.*, c.name AS category_name,
        (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS primary_image
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE $whereSql
        ORDER BY $orderSql
        LIMIT ? OFFSET ?";

$stmt = $pdo->prepare($sql);
$bindIdx = 1;
foreach ($params as $val) {
    $stmt->bindValue($bindIdx++, $val);
}
foreach ($orderParams as $val) {
    $stmt->bindValue($bindIdx++, $val);
}
$stmt->bindValue($bindIdx++, $perPage, PDO::PARAM_INT);
$stmt->bindValue($bindIdx++, $offset, PDO::PARAM_INT);
$stmt->execute();
$results = $stmt->fetchAll();

$categories  = getVisibleCategories();
$wishlistIds = getCustomerWishlistIds();

$suggestedTerms = ['Necklace', 'Jhumka', 'Bangles', 'Bridal', 'Kundan', '22K Gold', 'Rings', 'Mangalsutra'];

$baseQueryParams = array_filter([
    'q'            => $q,
    'department'   => $department,
    'category'     => $categorySlug,
    'availability' => $availability,
    'max_price'    => $maxPrice !== null ? (string) $maxPrice : '',
    'sort'         => $sort,
], static fn($v): bool => $v !== '');

$pageTitle = ($q !== '' ? 'Search: ' . $q . ' — ' : 'Search Jewellery — ') . $brand['name'];
$pageDescription = 'Search ' . $brand['name'] . ' made-to-order Real Gold jewellery designs and fixed-price Imitation Jewellery by name, category, SKU, purity, or style.';
$pageRobots = 'noindex, follow';
include __DIR__ . '/includes/header.php';
?>
<section class="section" style="padding-top:34px;">
  <div class="container">
    <nav class="breadcrumb-nav" aria-label="Breadcrumb">
      <a href="index.php">Home</a>
      <span class="breadcrumb-sep">/</span>
      <span aria-current="page">Search Jewellery</span>
    </nav>

    <div class="section-head" style="margin-bottom:20px;">
      <div>
        <div class="section-kicker"><?= e($brand['name']) ?> · Catalogue Search</div>
        <h1 class="section-title">
          <?php if ($q !== ''): ?>
            Search Results for &ldquo;<?= e($q) ?>&rdquo;
          <?php else: ?>
            Search Jewellery Creations
          <?php endif; ?>
        </h1>
      </div>
      <div style="font-size:14px; color:#665852;">
        <span class="tabular"><strong><?= $totalRows ?></strong></span> <?= $totalRows === 1 ? 'creation found' : 'creations found' ?>
        <?php if ($totalPages > 1): ?>
          · Page <span class="tabular"><?= $page ?></span> of <span class="tabular"><?= $totalPages ?></span>
        <?php endif; ?>
      </div>
    </div>

    <!-- Primary Search Input Box -->
    <div class="search-hero-box">
      <form method="get" action="search.php" class="search-main-form" role="search" aria-label="Search RatnaMahal catalogue">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by product name, SKU, category, bridal style, plating, or purity (e.g. Kundan, 22K, Jhumka)..." class="form-control" aria-label="Search query">
        <?php if ($department !== ''): ?><input type="hidden" name="department" value="<?= e($department) ?>"><?php endif; ?>
        <?php if ($categorySlug !== ''): ?><input type="hidden" name="category" value="<?= e($categorySlug) ?>"><?php endif; ?>
        <?php if ($availability !== ''): ?><input type="hidden" name="availability" value="<?= e($availability) ?>"><?php endif; ?>
        <?php if ($maxPrice !== null): ?><input type="hidden" name="max_price" value="<?= e((string) $maxPrice) ?>"><?php endif; ?>
        <button type="submit" class="btn-primary">Search Catalogue</button>
        <?php if ($hasActiveQueryOrFilter): ?>
          <a href="search.php" class="btn-outline">Clear</a>
        <?php endif; ?>
      </form>

      <div class="search-chips" aria-label="Popular search terms">
        <span style="font-size:12px; color:#665852; align-self:center; margin-right:4px;">Popular searches:</span>
        <?php foreach ($suggestedTerms as $term): ?>
          <a href="search.php?<?= e(http_build_query(['q' => $term])) ?>" class="search-chip"><?= e($term) ?></a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Filter & Sort Controls -->
    <form method="get" action="search.php" class="search-filter-bar">
      <?php if ($q !== ''): ?>
        <input type="hidden" name="q" value="<?= e($q) ?>">
      <?php endif; ?>

      <div>
        <label for="searchDepartment" style="font-size:12px; font-weight:600; display:block; margin-bottom:4px;">Jewellery Type</label>
        <select id="searchDepartment" name="department" class="form-control">
          <option value="">All Jewellery Types</option>
          <option value="original_gold" <?= $department === 'original_gold' ? 'selected' : '' ?>>Real Gold (Made to Order)</option>
          <option value="imitation_gold" <?= $department === 'imitation_gold' ? 'selected' : '' ?>>Imitation Jewellery (Online)</option>
        </select>
      </div>

      <div>
        <label for="searchCategory" style="font-size:12px; font-weight:600; display:block; margin-bottom:4px;">Category</label>
        <select id="searchCategory" name="category" class="form-control">
          <option value="">All Categories</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= e($cat['slug']) ?>" <?= $categorySlug === $cat['slug'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="searchAvailability" style="font-size:12px; font-weight:600; display:block; margin-bottom:4px;">Availability</label>
        <select id="searchAvailability" name="availability" class="form-control">
          <option value="">Any Availability</option>
          <option value="in_stock" <?= $availability === 'in_stock' ? 'selected' : '' ?>>In Stock (Ready to Ship)</option>
          <option value="made_to_order" <?= $availability === 'made_to_order' ? 'selected' : '' ?>>Made to Order</option>
        </select>
      </div>

      <?php if (!$isOriginalOnly): ?>
      <div>
        <label for="searchMaxPrice" style="font-size:12px; font-weight:600; display:block; margin-bottom:4px;">Max Imitation Price (₹)</label>
        <input id="searchMaxPrice" type="number" min="0" step="100" name="max_price" value="<?= $maxPrice !== null ? e((string) $maxPrice) : '' ?>" placeholder="e.g. 5000" class="form-control">
      </div>
      <?php endif; ?>

      <div>
        <label for="searchSort" style="font-size:12px; font-weight:600; display:block; margin-bottom:4px;">Sort Results</label>
        <select id="searchSort" name="sort" class="form-control">
          <?php if ($q !== ''): ?>
            <option value="relevance" <?= $sort === 'relevance' ? 'selected' : '' ?>>Best Match (Relevance)</option>
          <?php endif; ?>
          <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest Arrivals</option>
          <option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>>Most Popular</option>
          <?php if (!$isOriginalOnly): ?>
            <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Imitation Price: Low to High</option>
            <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Imitation Price: High to Low</option>
          <?php endif; ?>
        </select>
      </div>

      <div style="display:flex; gap:8px;">
        <button type="submit" class="btn-primary" style="flex:1;">Apply</button>
        <a href="search.php<?= $q !== '' ? '?q=' . urlencode($q) : '' ?>" class="btn-outline">Reset</a>
      </div>
    </form>

    <?php if ($maxPrice !== null && $department === ''): ?>
      <div class="online-notice-bar" style="margin-bottom:22px;">
        Showing fixed-price <strong>Imitation Jewellery</strong> up to <strong class="tabular"><?= e(formatINR($maxPrice)) ?></strong>. Made-to-Order Real Gold pieces are always <strong>Price on Request</strong> and are excluded when a numeric price filter is applied.
      </div>
    <?php endif; ?>

    <!-- Search Results Grid or Empty State -->
    <?php if (empty($results)): ?>
      <div class="empty-state-card">
        <div class="section-kicker" style="margin-bottom:8px;">No Matching Creations</div>
        <h2 class="display-font" style="font-size:28px; margin:0 0 10px; color:var(--espresso);">
          <?php if ($q !== ''): ?>
            We could not find jewellery matching &ldquo;<?= e($q) ?>&rdquo;
          <?php else: ?>
            No jewellery pieces match your current filters
          <?php endif; ?>
        </h2>
        <p style="color:#665852; max-width:56ch; margin:0 auto 22px;">
          Try checking your spelling, searching with a broader term (such as <em>Necklace</em>, <em>Earrings</em>, <em>Bangles</em>, or <em>Kundan</em>), or clearing active filters below.
        </p>

        <div style="display:flex; justify-content:center; gap:10px; flex-wrap:wrap; margin-bottom:26px;">
          <a href="search.php" class="btn-primary">Reset Search &amp; Filters</a>
          <a href="shop.php?department=original_gold" class="btn-outline">Explore Real Gold Designs</a>
          <a href="shop.php?department=imitation_gold" class="btn-gold">Shop Imitation Online</a>
        </div>

        <?php if (!empty($categories)): ?>
          <div style="border-top:1px solid var(--border-hairline); padding-top:22px; text-align:left;">
            <div style="font-size:12px; text-transform:uppercase; letter-spacing:0.1em; color:var(--burgundy); font-weight:600; margin-bottom:12px;">Browse Popular Categories</div>
            <div class="search-chips" style="margin-top:0;">
              <?php foreach (array_slice($categories, 0, 8) as $cat): ?>
                <a href="category.php?slug=<?= urlencode((string) $cat['slug']) ?>" class="search-chip"><?= e($cat['name']) ?></a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="product-grid">
        <?php foreach ($results as $p): ?>
          <?php include __DIR__ . '/includes/product-card.php'; ?>
        <?php endforeach; ?>
      </div>

      <?= renderPaginationBar($page, $totalPages, 'search.php', $baseQueryParams, 'Search results pagination') ?>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
