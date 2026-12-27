<?php
/**
 * RatnaMahal Jewellery — Dynamic robots.txt Endpoint (served at /robots.txt via .htaccess)
 * Emits clean crawl rules and an absolute Sitemap URL matching the live storefront domain.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$sitemapUrl = getCanonicalBaseUrl() . '/sitemap.xml';

header('Content-Type: text/plain; charset=utf-8');
header('X-Content-Type-Options: nosniff');

echo "# RatnaMahal Jewellery — Search Engine Crawling Policy\n";
echo "User-agent: *\n";
echo "Allow: /\n";
echo "Allow: /favicon.ico\n";
echo "Allow: /assets/\n";
echo "Allow: /uploads/\n";
echo "Disallow: /admin/\n";
echo "Disallow: /actions/\n";
echo "Disallow: /config/\n";
echo "Disallow: /includes/\n";
echo "Disallow: /database/\n";
echo "Disallow: /login.php\n";
echo "Disallow: /login\n";
echo "Disallow: /register.php\n";
echo "Disallow: /register\n";
echo "Disallow: /forgot-password.php\n";
echo "Disallow: /forgot-password\n";
echo "Disallow: /account.php\n";
echo "Disallow: /account\n";
echo "Disallow: /cart.php\n";
echo "Disallow: /cart\n";
echo "Disallow: /checkout.php\n";
echo "Disallow: /checkout\n";
echo "Disallow: /orders.php\n";
echo "Disallow: /orders\n";
echo "Disallow: /order-detail.php\n";
echo "Disallow: /order-detail\n";
echo "Disallow: /wishlist.php\n";
echo "Disallow: /wishlist\n";
echo "Disallow: /search.php\n";
echo "Disallow: /search\n";
echo "\n";
echo "User-agent: Googlebot-Image\n";
echo "Allow: /favicon.ico\n";
echo "Allow: /assets/\n";
echo "Allow: /uploads/\n";
echo "\n";
echo "Sitemap: " . $sitemapUrl . "\n";
