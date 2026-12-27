<?php
/**
 * RatnaMahal Jewellery — Clean Dynamic XML Sitemap (served at /sitemap.xml)
 * Lists ONLY public, indexable storefront pages, local Ahmedabad landing page,
 * visible categories, and active products with image sitemap entries.
 * Strictly excludes admin, login, register, password reset, cart, checkout, account, search, and inactive items.
 */

declare(strict_types=1);

// Buffer any incidental output before the XML declaration so <?xml is strictly byte 0
ob_start();

require_once __DIR__ . '/includes/functions.php';

$baseUrl = getCanonicalBaseUrl();
$today   = date('Y-m-d');

$urls = [
    [
        'loc'        => $baseUrl . '/',
        'lastmod'    => $today,
        'changefreq' => 'daily',
        'priority'   => '1.0',
        'images'     => [
            ['loc' => buildAbsoluteUrl('assets/images/banners/hero-royal-bride.jpg'), 'title' => 'RATNAMAHAL – ROYAL JEWELLERY HOUSE'],
        ],
    ],
    ['loc' => $baseUrl . '/shop.php', 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '0.9', 'images' => []],
    ['loc' => $baseUrl . '/shop.php?department=original_gold', 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '0.9', 'images' => []],
    ['loc' => $baseUrl . '/shop.php?department=imitation_gold', 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '0.9', 'images' => []],
    ['loc' => $baseUrl . '/ahmedabad-jewellers.php', 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.85', 'images' => []],
    ['loc' => $baseUrl . '/about.php', 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.7', 'images' => []],
    ['loc' => $baseUrl . '/contact.php', 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.7', 'images' => []],
    ['loc' => $baseUrl . '/privacy-policy.php', 'lastmod' => $today, 'changefreq' => 'yearly', 'priority' => '0.4', 'images' => []],
    ['loc' => $baseUrl . '/terms.php', 'lastmod' => $today, 'changefreq' => 'yearly', 'priority' => '0.4', 'images' => []],
    ['loc' => $baseUrl . '/shipping-returns.php', 'lastmod' => $today, 'changefreq' => 'yearly', 'priority' => '0.4', 'images' => []],
];

try {
    $pdo = getDB();

    $cats = $pdo->query(
        'SELECT slug, name, image_path, updated_at, created_at
         FROM categories
         WHERE is_visible = 1
         ORDER BY display_order ASC, id ASC'
    )->fetchAll();
    foreach ($cats as $cat) {
        $slug = trim((string) ($cat['slug'] ?? ''));
        if ($slug === '') {
            continue;
        }
        $ts      = (string) ($cat['updated_at'] ?? $cat['created_at'] ?? '');
        $lastmod = ($ts !== '' && strtotime($ts) !== false) ? date('Y-m-d', strtotime($ts)) : $today;
        $catImgs = [];
        $imgPath = trim((string) ($cat['image_path'] ?? ''));
        if ($imgPath !== '') {
            $catImgs[] = [
                'loc'   => buildAbsoluteUrl($imgPath),
                'title' => (string) ($cat['name'] ?? $slug),
            ];
        }
        $urls[] = [
            'loc'        => $baseUrl . '/category.php?slug=' . rawurlencode($slug),
            'lastmod'    => $lastmod,
            'changefreq' => 'weekly',
            'priority'   => '0.8',
            'images'     => $catImgs,
        ];
    }

    // Standard XML sitemap protocol supports up to 50,000 URLs per sitemap file
    $prods = $pdo->query(
        'SELECT p.id, p.slug, p.name, p.updated_at, p.created_at,
                (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS primary_image
         FROM products p
         WHERE p.is_active = 1
         ORDER BY p.id DESC
         LIMIT 49500'
    )->fetchAll();
    foreach ($prods as $prod) {
        $slug = trim((string) ($prod['slug'] ?? ''));
        if ($slug === '') {
            continue;
        }
        $ts      = (string) ($prod['updated_at'] ?? $prod['created_at'] ?? '');
        $lastmod = ($ts !== '' && strtotime($ts) !== false) ? date('Y-m-d', strtotime($ts)) : $today;
        $pImgs   = [];
        $pImg    = trim((string) ($prod['primary_image'] ?? ''));
        if ($pImg !== '') {
            $pImgs[] = [
                'loc'   => buildAbsoluteUrl($pImg),
                'title' => (string) ($prod['name'] ?? $slug),
            ];
        }
        $urls[] = [
            'loc'        => $baseUrl . '/product.php?slug=' . rawurlencode($slug),
            'lastmod'    => $lastmod,
            'changefreq' => 'weekly',
            'priority'   => '0.8',
            'images'     => $pImgs,
        ];
    }
} catch (Throwable $e) {
    error_log('Sitemap DB query fallback: ' . $e->getMessage());
}

// Clear any accidental buffered output before sending headers and XML declaration
while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/xml; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$xmlEsc = static fn(string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
foreach ($urls as $entry) {
    echo "  <url>\n";
    echo '    <loc>' . $xmlEsc((string) $entry['loc']) . "</loc>\n";
    echo '    <lastmod>' . $xmlEsc((string) $entry['lastmod']) . "</lastmod>\n";
    echo '    <changefreq>' . $xmlEsc((string) $entry['changefreq']) . "</changefreq>\n";
    echo '    <priority>' . $xmlEsc((string) $entry['priority']) . "</priority>\n";
    foreach ($entry['images'] ?? [] as $img) {
        if (!empty($img['loc'])) {
            echo "    <image:image>\n";
            echo '      <image:loc>' . $xmlEsc((string) $img['loc']) . "</image:loc>\n";
            if (!empty($img['title'])) {
                echo '      <image:title>' . $xmlEsc((string) $img['title']) . "</image:title>\n";
            }
            echo "    </image:image>\n";
        }
    }
    echo "  </url>\n";
}
echo "</urlset>\n";
