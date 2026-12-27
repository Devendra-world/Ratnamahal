<?php
require_once __DIR__ . '/includes/functions.php';
$pdo   = getDB();
$brand = getBrandIdentity();
$slug  = trim((string) ($_GET['slug'] ?? ''));

$category = null;
if ($slug !== '') {
    $stmt = $pdo->prepare('SELECT * FROM categories WHERE slug = ? AND is_visible = 1 LIMIT 1');
    $stmt->execute([$slug]);
    $category = $stmt->fetch() ?: null;
}

if (!$category) {
    http_response_code(404);
    $pageTitle  = 'Category Not Found — ' . $brand['name'];
    $pageRobots = 'noindex, nofollow';
    include __DIR__ . '/includes/header.php';
    ?>
    <section class="section">
      <div class="container" style="max-width:620px; text-align:center;">
        <div style="background:#fff; border:1px solid var(--border-gold); border-radius:8px; padding:44px 30px;">
          <div style="font-size:12px; letter-spacing:0.16em; text-transform:uppercase; color:var(--gold-dark); font-weight:700; margin-bottom:10px;">404 · Category Not Found</div>
          <h1 class="display-font" style="font-size:34px; margin:0 0 12px; color:var(--burgundy);">This Jewellery Category Could Not Be Found</h1>
          <p style="font-size:15px; color:#5A4B45; margin:0 0 26px; line-height:1.6;">
            The jewellery category you requested is unavailable or no longer active. Explore our full Made-to-Order Real Gold showcase and online Imitation Jewellery store below.
          </p>
          <div style="display:flex; gap:12px; justify-content:center; flex-wrap:wrap;">
            <a href="shop.php" class="btn-primary">Browse All Jewellery</a>
            <a href="index.php" class="btn-outline">Return to Homepage</a>
          </div>
        </div>
      </div>
    </section>
    <?php
    include __DIR__ . '/includes/footer.php';
    exit;
}

$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 12;

$countStmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE is_active = 1 AND category_id = ?');
$countStmt->execute([(int) $category['id']]);
$totalProducts = (int) $countStmt->fetchColumn();
$totalPages    = max(1, (int) ceil($totalProducts / $perPage));
$page          = min($page, $totalPages);
$offset        = ($page - 1) * $perPage;

$pStmt = $pdo->prepare(
    'SELECT p.*, c.name AS category_name,
            (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS primary_image
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.is_active = 1 AND p.category_id = ?
     ORDER BY p.is_featured DESC, p.id DESC
     LIMIT ? OFFSET ?'
);
$pStmt->bindValue(1, (int) $category['id'], PDO::PARAM_INT);
$pStmt->bindValue(2, $perPage, PDO::PARAM_INT);
$pStmt->bindValue(3, $offset, PDO::PARAM_INT);
$pStmt->execute();
$products = $pStmt->fetchAll();

$otherCatsStmt = $pdo->prepare('SELECT * FROM categories WHERE is_visible = 1 AND id != ? ORDER BY display_order ASC, name ASC LIMIT 8');
$otherCatsStmt->execute([(int) $category['id']]);
$otherCategories = $otherCatsStmt->fetchAll();

$wishlistIds = getCustomerWishlistIds();
$catDept     = (string) ($category['department'] ?? 'both');
$isRealGoldCat  = ($catDept === 'original_gold');
$isImitationCat = ($catDept === 'imitation_gold');

$deptLabel = $isRealGoldCat
    ? 'Real Gold Jewellery (Made to Order)'
    : ($isImitationCat ? 'Imitation Jewellery (Online Store)' : 'Real Gold & Imitation Jewellery');
$deptUrl = $isRealGoldCat
    ? 'shop.php?department=original_gold'
    : ($isImitationCat ? 'shop.php?department=imitation_gold' : 'shop.php');

$catSlugKey = strtolower((string) $category['slug']);
$catSeoCopy = [
    'gold-necklaces' => [
        'title' => 'Gold Necklace Designs in Ahmedabad — Bridal & Traditional | ' . $brand['name'],
        'desc'  => 'Explore made-to-order gold necklace designs from RATNAMAHAL, Ratanpole, Ahmedabad. Kundan, Polki, and heritage bridal gold necklaces available on Price on Request.',
        'intro' => 'Discover made-to-order gold necklace designs crafted for weddings, bridal trousseaus, and family heirlooms. Consult our Ahmedabad Real Gold Jewellery team to customize length, purity, and stone setting.',
    ],
    'gold-earrings' => [
        'title' => 'Gold Earrings Designs in Ahmedabad — Jhumkas & Chandbalis | ' . $brand['name'],
        'desc'  => 'Browse made-to-order gold earrings designs by RATNAMAHAL, Ahmedabad. Traditional gold jhumkas, chandbalis, and bridal earrings crafted to order with personalized quotes.',
        'intro' => 'Hand-carved gold jhumkas, chandbalis, and timeless drop earrings crafted on a made-to-order basis in Ahmedabad. Share your preferred style and comfort weight for a custom quotation.',
    ],
    'gold-rings' => [
        'title' => 'Gold Rings Designs in Ahmedabad — Custom Made to Order | ' . $brand['name'],
        'desc'  => 'Explore made-to-order gold rings designs from RATNAMAHAL, Ratanpole, Ahmedabad. Polki cocktail rings and classic gold bands tailored to your ring size.',
        'intro' => 'Statement Polki cocktail rings and heritage gold bands tailored to your exact ring size and purity preference through our Ahmedabad Real Gold consultation team.',
    ],
    'gold-bangles' => [
        'title' => 'Gold Bangles & Temple Kada Designs in Ahmedabad | ' . $brand['name'],
        'desc'  => 'View made-to-order gold bangles and Nakshi temple kada designs by RATNAMAHAL, Ahmedabad. Crafted to your wrist size on a Price on Request basis.',
        'intro' => 'Sculptural Nakshi temple kadas and classic bridal gold bangles crafted to your exact wrist measurement on a made-to-order basis in Ahmedabad.',
    ],
    'bridal-jewellery' => [
        'title' => 'Bridal Gold & Imitation Jewellery Collection — Ahmedabad | ' . $brand['name'],
        'desc'  => 'Discover bridal jewellery at RATNAMAHAL, Ahmedabad — featuring made-to-order bridal gold jewellery designs alongside fixed-price bridal imitation jewellery sets online.',
        'intro' => 'Curated wedding ensembles spanning made-to-order bridal gold designs (Price on Request) and online bridal imitation jewellery sets with transparent INR pricing.',
    ],
    'gold-chains' => [
        'title' => 'Gold Chain & Temple Pendant Designs — Made to Order | ' . $brand['name'],
        'desc'  => 'Explore made-to-order gold chain and pendant designs by RATNAMAHAL, Ahmedabad. Heritage rope chains and traditional pendants customized to length and weight.',
        'intro' => 'Traditional braided gold chains and detachable temple pendants crafted on order to your preferred chain length and gold purity.',
    ],
    'traditional-jewellery' => [
        'title' => 'Traditional Gold & Imitation Jewellery Designs | ' . $brand['name'],
        'desc'  => 'Explore traditional jewellery inspired by Nakshi, Kemp, and royal heritage craft at RATNAMAHAL, Ahmedabad — available in made-to-order Real Gold and online Imitation.',
        'intro' => 'Heritage Nakshi, Kundan, and Kemp jewellery celebrating Indian cultural artistry across made-to-order gold designs and ready-to-order imitation creations.',
    ],
    'imitation-jewellery' => [
        'title' => 'Imitation Jewellery Online in Ahmedabad — Bridal & Festive | ' . $brand['name'],
        'desc'  => 'Shop imitation jewellery online at RATNAMAHAL, Ahmedabad. Curated Kemp, Polki-finish, and antique matte temple imitation necklace sets and bangles with INR pricing.',
        'intro' => 'Shop our curated online imitation jewellery collection crafted for weddings, festivals, and celebrations, with clear INR pricing and nationwide delivery from Ahmedabad.',
    ],
    'party-wear-jewellery' => [
        'title' => 'Party Wear Imitation Jewellery Online — Chokers & Sets | ' . $brand['name'],
        'desc'  => 'Buy party wear imitation jewellery online from RATNAMAHAL. Lightweight champagne-gold chokers, festive earrings, and celebration ensembles available to order.',
        'intro' => 'Lightweight party wear chokers, shimmering stone sets, and festive imitation jewellery designed for receptions, sangeets, and evening celebrations.',
    ],
];

$catDesc = trim((string) ($category['description'] ?? ''));
if (isset($catSeoCopy[$catSlugKey])) {
    $pageTitle       = $catSeoCopy[$catSlugKey]['title'];
    $pageDescription = mb_substr($catSeoCopy[$catSlugKey]['desc'], 0, 160);
    if ($catDesc === '') {
        $catDesc = $catSeoCopy[$catSlugKey]['intro'];
    }
} else {
    if ($catDesc === '') {
        $catDesc = $isRealGoldCat
            ? ('Explore made-to-order ' . $category['name'] . ' crafted in genuine gold by ' . $brand['name'] . ', Ahmedabad. Price on Request with bespoke customization.')
            : ($isImitationCat
                ? ('Shop ' . $category['name'] . ' online at ' . $brand['name'] . '. Fixed-price imitation jewellery with pan-India delivery and Cash on Delivery or UPI payment.')
                : ('Explore ' . $category['name'] . ' across ' . $brand['name'] . ' made-to-order Real Gold and online Imitation Jewellery collections.'));
    }
    $pageTitle       = $category['name'] . ' — ' . $deptLabel . ' | ' . $brand['name'];
    $pageDescription = mb_substr($catDesc, 0, 160);
}

$pageCanonical   = 'category.php?slug=' . rawurlencode((string) $category['slug']);
$pageOgImage     = !empty($category['image_path']) ? (string) $category['image_path'] : 'assets/images/products/gold-necklace.jpg';
$pageOgImageAlt  = $category['name'] . ' — ' . $brand['name'] . ' Jewellery';
if ($page > 1) {
    $pageRobots = 'noindex, follow';
}

$breadcrumbs = [
    ['name' => 'Home', 'url' => ''],
    ['name' => $deptLabel, 'url' => $deptUrl],
    ['name' => (string) $category['name'], 'url' => $pageCanonical],
];

$itemListElements = [];
foreach ($products as $idx => $pItem) {
    $itemListElements[] = [
        '@type'    => 'ListItem',
        'position' => $offset + $idx + 1,
        'name'     => (string) $pItem['name'],
        'url'      => buildAbsoluteUrl('product.php?slug=' . rawurlencode((string) $pItem['slug'])),
    ];
}

$collectionSchema = [
    '@type'       => 'CollectionPage',
    'name'        => $category['name'] . ' — ' . $brand['name'],
    'description' => $pageDescription,
    'url'         => buildAbsoluteUrl($pageCanonical),
];
if (!empty($itemListElements)) {
    $collectionSchema['mainEntity'] = [
        '@type'           => 'ItemList',
        'numberOfItems'   => $totalProducts,
        'itemListElement' => $itemListElements,
    ];
}

$pageSchemaGraph = [
    buildBreadcrumbSchema($breadcrumbs),
    $collectionSchema,
];

$waRealGold = buildWhatsAppUrl(
    $brand['real_gold_phone'],
    'Hello ' . $brand['real_gold_title'] . ', I am viewing your ' . $category['name'] . ' designs and would like to discuss a made-to-order customization.'
);

include __DIR__ . '/includes/header.php';
?>
<section class="section" style="padding-top:36px;">
  <div class="container">
    <nav class="breadcrumb-nav" aria-label="Breadcrumb">
      <a href="index.php">Home</a>
      <span class="breadcrumb-sep">/</span>
      <a href="<?= e($deptUrl) ?>"><?= e($deptLabel) ?></a>
      <span class="breadcrumb-sep">/</span>
      <span aria-current="page"><?= e($category['name']) ?></span>
    </nav>

    <div class="section-head" style="margin-bottom:22px;">
      <div>
        <div class="section-kicker"><?= e($deptLabel) ?></div>
        <h1 class="section-title" style="margin:0 0 8px;"><?= e($category['name']) ?></h1>
        <p style="margin:0; color:#4A3E39; max-width:68ch; font-size:15px;"><?= e($catDesc) ?></p>
      </div>
      <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
        <span style="font-size:14px; color:#665852;"><span class="tabular"><?= $totalProducts ?></span> <?= $totalProducts === 1 ? 'design' : 'designs' ?></span>
        <a href="shop.php?category=<?= urlencode((string) $category['slug']) ?>" class="btn-outline">Filter &amp; Sort</a>
      </div>
    </div>

    <?php if ($isRealGoldCat): ?>
      <div class="online-notice-bar" style="margin-bottom:26px; display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap;">
        <div style="max-width:72ch;">
          <strong>Made-to-Order Genuine Gold:</strong> <?= e($brand['real_gold_description']) ?>
          <span style="display:block; margin-top:4px; font-size:12px; color:#665852;">
            Contact: <strong class="tabular"><?= e($brand['real_gold_phone']) ?></strong> · <?= e($brand['real_gold_location']) ?>
          </span>
        </div>
        <a href="<?= e($waRealGold) ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">WhatsApp for Customization</a>
      </div>
    <?php elseif ($isImitationCat): ?>
      <div class="online-notice-bar" style="margin-bottom:26px;">
        <strong>Online Imitation Jewellery Store:</strong> <?= e($brand['imitation_description']) ?>
      </div>
    <?php endif; ?>

    <?php if (empty($products)): ?>
      <div style="background:#fff; border:1px solid var(--border-hairline); border-radius:8px; padding:44px; text-align:center;">
        <h2 class="display-font" style="font-size:26px; margin:0 0 8px;">New <?= e($category['name']) ?> Designs Arriving Soon</h2>
        <p style="color:#665852; margin:0 0 20px;">Browse our complete active collection or contact our jewellery team for custom requests.</p>
        <div style="display:flex; justify-content:center; gap:12px; flex-wrap:wrap;">
          <a href="shop.php" class="btn-primary">Explore All Jewellery</a>
          <a href="contact.php" class="btn-outline">Contact Our Team</a>
        </div>
      </div>
    <?php else: ?>
      <div class="product-grid">
        <?php foreach ($products as $p): ?>
          <?php include __DIR__ . '/includes/product-card.php'; ?>
        <?php endforeach; ?>
      </div>

      <?= renderPaginationBar($page, $totalPages, 'category.php', ['slug' => $category['slug']], 'Category pagination') ?>
    <?php endif; ?>

    <?php if (!empty($otherCategories)): ?>
      <div style="margin-top:56px; border-top:1px solid var(--border-hairline); padding-top:34px;">
        <h2 class="display-font" style="font-size:28px; margin:0 0 18px;">Explore Other Jewellery Categories</h2>
        <div style="display:flex; flex-wrap:wrap; gap:10px;">
          <?php foreach ($otherCategories as $oc): ?>
            <a href="category.php?slug=<?= urlencode((string) $oc['slug']) ?>" class="btn-outline" style="font-size:13px; padding:8px 16px;">
              <?= e($oc['name']) ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
