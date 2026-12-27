<?php
/**
 * RatnaMahal Jewellery — Core Business Logic & Storefront Helpers
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/inventory.php';

function formatINR(float|int|string $amount): string
{
    $num = (float) $amount;
    $neg = $num < 0 ? '-' : '';
    $num = abs($num);
    $parts = explode('.', number_format($num, 2, '.', ''));
    $intPart = $parts[0];
    $decPart = $parts[1] ?? '00';

    if (strlen($intPart) > 3) {
        $last3 = substr($intPart, -3);
        $rest  = substr($intPart, 0, -3);
        $rest  = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $formatted = $rest . ',' . $last3;
    } else {
        $formatted = $intPart;
    }

    return $neg . '₹' . $formatted . ($decPart !== '00' ? '.' . $decPart : '');
}

function getSiteSettings(bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }
    $rows = getDB()->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll();
    $cache = [];
    foreach ($rows as $row) {
        $cache[$row['setting_key']] = $row['setting_value'];
    }
    return $cache;
}

function getSetting(string $key, string $default = ''): string
{
    $settings = getSiteSettings();
    return $settings[$key] ?? $default;
}

function upsertSiteSetting(string $key, string $value): void
{
    $stmt = getDB()->prepare(
        'INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?'
    );
    $stmt->execute([$key, $value, $value]);
    getSiteSettings(true);
}

/**
 * Formats an Indian phone number into a direct https://wa.me/91XXXXXXXXXX link
 * with an optional prefilled enquiry message.
 */
function buildWhatsAppUrl(string $phone, string $message = ''): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
        $digits = '91' . substr($digits, 1);
    } elseif (strlen($digits) === 10) {
        $digits = '91' . $digits;
    }
    if ($digits === '') {
        return '#';
    }
    $url = 'https://wa.me/' . $digits;
    if ($message !== '') {
        $url .= '?text=' . rawurlencode($message);
    }
    return $url;
}

/**
 * Centralized official RATNAMAHAL brand identity and division contacts.
 * Editable from Admin -> Site Settings without duplicating values across templates.
 */
function getBrandIdentity(): array
{
    $s = getSiteSettings();

    $rawName = trim((string) ($s['brand_name'] ?? ''));
    $brandName = ($rawName === '' || $rawName === 'RatnaMahal') ? 'RATNAMAHAL' : $rawName;

    $rawTagline = trim((string) ($s['brand_tagline'] ?? ''));
    $brandTagline = ($rawTagline === '' || $rawTagline === 'House of Royal Gold & Heritage Imitation')
        ? 'The Art of Timeless Elegance.'
        : $rawTagline;

    $rawStoryTitle = trim((string) ($s['brand_story_title'] ?? ''));
    $brandStoryTitle = ($rawStoryTitle === '' || stripos($rawStoryTitle, 'Four Generations') !== false)
        ? 'The Art of Timeless Elegance.'
        : $rawStoryTitle;

    $rawStoryBody = trim((string) ($s['brand_story_body'] ?? ''));
    $brandStoryBody = ($rawStoryBody === '' || stripos($rawStoryBody, 'Jaipur') !== false)
        ? 'RATNAMAHAL is a Royal Jewellery House operating as a dedicated online store—presenting timeless genuine gold jewellery designs on a made-to-order basis alongside a curated online collection of imitation jewellery for everyday styling, celebrations, and special occasions.'
        : $rawStoryBody;

    $rawEmail = trim((string) ($s['contact_email'] ?? ''));
    $contactEmail = ($rawEmail === 'concierge@ratnamahal.example') ? '' : $rawEmail;

    $realGoldPhone = trim((string) ($s['real_gold_phone'] ?? ''));
    if ($realGoldPhone === '') {
        $realGoldPhone = '9737988789';
    }

    $imitation1Phone = trim((string) ($s['imitation_contact_1_phone'] ?? ''));
    if ($imitation1Phone === '') {
        $imitation1Phone = '9106187776';
    }

    $imitation2Phone = trim((string) ($s['imitation_contact_2_phone'] ?? ''));
    if ($imitation2Phone === '') {
        $imitation2Phone = '9265643180';
    }

    return [
        'name'                    => $brandName,
        'descriptor'              => trim((string) ($s['brand_descriptor'] ?? '')) ?: 'ROYAL JEWELLERY HOUSE',
        'tagline'                 => $brandTagline,
        'positioning'             => trim((string) ($s['brand_positioning'] ?? '')) ?: 'A premium online jewellery destination offering genuine gold jewellery designs on a made-to-order basis and a curated collection of imitation jewellery.',
        'online_store_notice'     => trim((string) ($s['online_store_notice'] ?? '')) ?: 'RATNAMAHAL currently operates as an online jewellery store.',
        'story_title'             => $brandStoryTitle,
        'story_body'              => $brandStoryBody,
        'contact_email'           => $contactEmail,
        'real_gold_title'         => trim((string) ($s['real_gold_division_name'] ?? '')) ?: 'RATNAMAHAL – REAL GOLD JEWELLERY',
        'real_gold_phone'         => $realGoldPhone,
        'real_gold_location'      => trim((string) ($s['real_gold_location'] ?? '')) ?: 'Vaghanpole, Ratanpole, Ahmedabad, Gujarat, India',
        'real_gold_description'   => trim((string) ($s['real_gold_description'] ?? '')) ?: 'Discover timeless gold jewellery designs crafted to reflect your individuality. Our real gold jewellery is available on a made-to-order basis. Contact us to enquire about a design, discuss customization and receive a personalized quotation.',
        'imitation_title'         => trim((string) ($s['imitation_division_name'] ?? '')) ?: 'RATNAMAHAL – IMITATION JEWELLERY',
        'imitation_description'   => trim((string) ($s['imitation_description'] ?? '')) ?: 'Explore our curated collection of elegant imitation jewellery, featuring beautiful designs for everyday styling, celebrations and special occasions. Discover your favourite designs through our online store.',
        'imitation_contact_1_name'  => trim((string) ($s['imitation_contact_1_name'] ?? '')) ?: 'Devendra Patadiya',
        'imitation_contact_1_phone' => $imitation1Phone,
        'imitation_contact_2_name'  => trim((string) ($s['imitation_contact_2_name'] ?? '')) ?: 'Devashish Modi',
        'imitation_contact_2_phone' => $imitation2Phone,
    ];
}

function getGoldRateSettings(): array
{
    $mode = getSetting('gold_rate_mode', 'live_online');
    if (!in_array($mode, ['live_online', 'manual'], true)) {
        $mode = 'live_online';
    }
    return [
        'mode'            => $mode,
        'premium_percent' => (float) getSetting('gold_rate_premium_percent', '0'),
        'last_sync'       => getSetting('gold_rate_last_sync', ''),
        'source'          => getSetting('gold_rate_source', $mode === 'manual' ? 'Manual Showroom Entry' : 'Live Spot (XAU/INR)'),
    ];
}

function httpGetJson(string $url, int $timeout = 4): ?array
{
    $body = null;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch !== false) {
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_HTTPHEADER     => ['Accept: application/json', 'User-Agent: RatnaMahal/1.0'],
            ]);
            $resp = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (is_string($resp) && $code >= 200 && $code < 300) {
                $body = $resp;
            }
        }
    }

    if ($body === null && ini_get('allow_url_fopen')) {
        $ctx = stream_context_create([
            'http' => [
                'method'  => 'GET',
                'timeout' => $timeout,
                'header'  => "Accept: application/json\r\nUser-Agent: RatnaMahal/1.0\r\n",
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);
        $resp = @file_get_contents($url, false, $ctx);
        if (is_string($resp) && $resp !== '') {
            $body = $resp;
        }
    }

    if ($body === null) {
        return null;
    }
    $decoded = json_decode($body, true);
    return is_array($decoded) ? $decoded : null;
}

function fetchOnlineGoldRatesFromApi(float $premiumPercent = 0.0): ?array
{
    $ozToGram   = 31.1034768;
    $multiplier = max(0.5, 1.0 + ($premiumPercent / 100.0));
    $inrPerOz   = null;
    $source     = 'Live Spot (XAU/INR)';

    // Primary: real-time XAU/USD + USD/INR (30-min FX cache to keep requests lightweight)
    $goldJson = httpGetJson('https://api.gold-api.com/price/XAU', 4);
    if ($goldJson && !empty($goldJson['price']) && (float) $goldJson['price'] > 0) {
        $xauUsd = (float) $goldJson['price'];
        $cachedFx    = (float) getSetting('cached_usd_inr_rate', '0');
        $cachedFxAt  = (int) getSetting('cached_usd_inr_at', '0');
        $usdInr      = ($cachedFx > 0 && (time() - $cachedFxAt) < 1800) ? $cachedFx : 0.0;

        if ($usdInr <= 0) {
            $fxJson = httpGetJson('https://open.er-api.com/v6/latest/USD', 4);
            if ($fxJson && !empty($fxJson['rates']['INR'])) {
                $usdInr = (float) $fxJson['rates']['INR'];
            } else {
                $fxBackup = httpGetJson('https://api.frankfurter.dev/v1/latest?base=USD&symbols=INR', 4);
                if ($fxBackup && !empty($fxBackup['rates']['INR'])) {
                    $usdInr = (float) $fxBackup['rates']['INR'];
                }
            }
            if ($usdInr > 0) {
                upsertSiteSetting('cached_usd_inr_rate', (string) $usdInr);
                upsertSiteSetting('cached_usd_inr_at', (string) time());
            } elseif ($cachedFx > 0) {
                $usdInr = $cachedFx;
            }
        }

        if ($usdInr > 0) {
            $inrPerOz = $xauUsd * $usdInr;
            $source   = 'Live Online Spot (Gold-API + OpenFX)';
        }
    }

    // Fallback: direct XAU -> INR feed via jsDelivr CDN
    if ($inrPerOz === null || $inrPerOz <= 0) {
        $cdnJson = httpGetJson('https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/xau.json', 4);
        if ($cdnJson && !empty($cdnJson['xau']['inr']) && (float) $cdnJson['xau']['inr'] > 0) {
            $inrPerOz = (float) $cdnJson['xau']['inr'];
            $source   = 'Live Online Spot (XAU/INR CDN)';
        }
    }

    if ($inrPerOz === null || $inrPerOz <= 0) {
        return null;
    }

    $rate24 = round(($inrPerOz / $ozToGram) * $multiplier, 2);
    return [
        'ok'     => true,
        'source' => $source,
        'rates'  => [
            '24K' => $rate24,
            '22K' => round($rate24 * (22 / 24), 2),
            '20K' => round($rate24 * (20 / 24), 2),
            '18K' => round($rate24 * (18 / 24), 2),
        ],
    ];
}

function syncOnlineGoldRatesToDb(bool $force = false): array
{
    $cfg = getGoldRateSettings();
    if ($cfg['mode'] !== 'live_online' && !$force) {
        return ['synced' => false, 'server_sync_ok' => true, 'mode' => 'manual'];
    }

    $lastSyncTs = $cfg['last_sync'] !== '' ? (int) strtotime($cfg['last_sync']) : 0;
    if (!$force && $lastSyncTs > 0 && (time() - $lastSyncTs) < 40) {
        return ['synced' => false, 'server_sync_ok' => true, 'mode' => $cfg['mode'], 'cached' => true];
    }

    $fetched = fetchOnlineGoldRatesFromApi($cfg['premium_percent']);
    if (!$fetched || empty($fetched['rates'])) {
        return ['synced' => false, 'server_sync_ok' => false, 'mode' => $cfg['mode']];
    }

    $currentRates = [];
    foreach (getLatestGoldRates() as $row) {
        $currentRates[$row['purity']] = (float) $row['rate_per_gram'];
    }

    $changed = false;
    foreach (['24K', '22K', '20K', '18K'] as $pur) {
        $prev = $currentRates[$pur] ?? 0.0;
        if (abs($prev - (float) $fetched['rates'][$pur]) >= 0.01) {
            $changed = true;
            break;
        }
    }

    $nowSql = date('Y-m-d H:i:s');
    $note   = $fetched['source'] . ($cfg['premium_percent'] != 0.0 ? ' (' . ($cfg['premium_percent'] > 0 ? '+' : '') . $cfg['premium_percent'] . '% adj)' : '');

    if ($changed || empty($currentRates)) {
        $pdo = getDB();
        $ins = $pdo->prepare('INSERT INTO gold_rates (purity, rate_per_gram, effective_at, updated_by_admin_id, notes) VALUES (?, ?, ?, NULL, ?)');
        foreach (['24K', '22K', '20K', '18K'] as $pur) {
            $ins->execute([$pur, $fetched['rates'][$pur], $nowSql, $note]);
        }
    }

    upsertSiteSetting('gold_rate_last_sync', $nowSql);
    upsertSiteSetting('gold_rate_source', $fetched['source']);

    return [
        'synced'         => true,
        'changed'        => $changed,
        'server_sync_ok' => true,
        'mode'           => $cfg['mode'],
        'source'         => $fetched['source'],
        'rates'          => $fetched['rates'],
    ];
}

function getLatestGoldRates(bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }
    $sql = 'SELECT g1.* FROM gold_rates g1
            INNER JOIN (
                SELECT purity, MAX(id) AS max_id FROM gold_rates GROUP BY purity
            ) g2 ON g1.id = g2.max_id
            ORDER BY FIELD(g1.purity, "24K", "22K", "20K", "18K")';
    $cache = getDB()->query($sql)->fetchAll();
    return $cache;
}

function getVisibleCategories(?string $department = null, bool $refresh = false): array
{
    static $cache = [];
    $key = ($department && in_array($department, ['original_gold', 'imitation_gold'], true)) ? $department : 'all';
    if (!$refresh && isset($cache[$key])) {
        return $cache[$key];
    }
    $pdo = getDB();
    if ($key !== 'all') {
        $stmt = $pdo->prepare(
            'SELECT * FROM categories WHERE is_visible = 1 AND (department = ? OR department = "both") ORDER BY display_order ASC, name ASC'
        );
        $stmt->execute([$key]);
        $cache[$key] = $stmt->fetchAll();
        return $cache[$key];
    }
    $cache['all'] = $pdo->query('SELECT * FROM categories WHERE is_visible = 1 ORDER BY display_order ASC, name ASC')->fetchAll();
    return $cache['all'];
}

function getProductPrimaryImage(int $productId): string
{
    $stmt = getDB()->prepare(
        'SELECT image_path FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC, id ASC LIMIT 1'
    );
    $stmt->execute([$productId]);
    $row = $stmt->fetch();
    return $row ? $row['image_path'] : 'assets/images/products/gold-necklace.jpg';
}

function getProductImages(int $productId): array
{
    $stmt = getDB()->prepare(
        'SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC, id ASC'
    );
    $stmt->execute([$productId]);
    return $stmt->fetchAll();
}

function getProductVideos(int $productId): array
{
    try {
        $stmt = getDB()->prepare(
            'SELECT * FROM product_videos WHERE product_id = ? ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute([$productId]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Safely deletes an uploaded image/video file inside uploads/ if no database record still references it.
 * Never deletes built-in campaign or product assets inside assets/.
 */
function deleteUnusedUploadedMediaFile(?string $relativePath): bool
{
    $rel = ltrim(str_replace('\\', '/', trim((string) $relativePath)), '/');
    if ($rel === '' || !str_starts_with($rel, 'uploads/')) {
        return false;
    }

    $uploadsRoot = realpath(__DIR__ . '/../uploads');
    $candidate   = realpath(__DIR__ . '/../' . $rel);
    if ($uploadsRoot === false || $candidate === false || !is_file($candidate)) {
        return false;
    }
    if (!str_starts_with($candidate, $uploadsRoot . DIRECTORY_SEPARATOR)) {
        return false;
    }

    $pdo = getDB();
    $checks = [
        'SELECT COUNT(*) FROM product_images WHERE image_path = ?',
        'SELECT COUNT(*) FROM categories WHERE image_path = ?',
        'SELECT COUNT(*) FROM banners WHERE image_path = ?',
    ];
    foreach ($checks as $sql) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$rel]);
        if ((int) $stmt->fetchColumn() > 0) {
            return false;
        }
    }
    try {
        $vStmt = $pdo->prepare('SELECT COUNT(*) FROM product_videos WHERE video_path = ?');
        $vStmt->execute([$rel]);
        if ((int) $vStmt->fetchColumn() > 0) {
            return false;
        }
    } catch (PDOException $e) {
        // Ignore if product_videos table has not been migrated yet
    }
    try {
        $bStmt = $pdo->prepare('SELECT COUNT(*) FROM bulk_design_items WHERE stored_image_path = ? AND import_status != "removed"');
        $bStmt->execute([$rel]);
        if ((int) $bStmt->fetchColumn() > 0) {
            return false;
        }
    } catch (PDOException $e) {
        // Ignore if bulk_design_items table has not been migrated yet
    }
    try {
        $pbStmt = $pdo->prepare('SELECT COUNT(*) FROM promotional_banners WHERE desktop_image = ? OR mobile_image = ?');
        $pbStmt->execute([$rel, $rel]);
        if ((int) $pbStmt->fetchColumn() > 0) {
            return false;
        }
    } catch (PDOException $e) {
        // Ignore if promotional_banners table has not been migrated yet
    }

    return (bool) @unlink($candidate);
}

/**
 * Determines whether a product is Real Gold (Made-to-Order / Price on Request).
 * Real gold products never expose public pricing or stock quantities and cannot enter fixed-price checkout.
 */
function isMadeToOrderGold(array $product): bool
{
    if (($product['department'] ?? '') === 'original_gold') {
        return true;
    }
    return ($product['pricing_mode'] ?? '') === 'price_on_request';
}

/**
 * Checks once per request if the safe Made-to-Order + Bulk Studio product columns exist.
 */
function hasProductExtendedColumns(): bool
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        $cols = getDB()->query("SHOW COLUMNS FROM products LIKE 'pricing_mode'")->fetchAll();
        $cached = !empty($cols);
    } catch (Throwable $e) {
        $cached = false;
    }
    return $cached;
}

/**
 * Checks once per request if product_images.file_hash exists.
 */
function hasProductImageHashColumn(): bool
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        $cols = getDB()->query("SHOW COLUMNS FROM product_images LIKE 'file_hash'")->fetchAll();
        $cached = !empty($cols);
    } catch (Throwable $e) {
        $cached = false;
    }
    return $cached;
}

/**
 * Checks once per request if the image_alt_text column exists on bulk_design_items.
 */
function hasBulkItemAltTextColumn(): bool
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        $cols = getDB()->query("SHOW COLUMNS FROM bulk_design_items LIKE 'image_alt_text'")->fetchAll();
        $cached = !empty($cols);
    } catch (Throwable $e) {
        $cached = false;
    }
    return $cached;
}

/**
 * Checks once per request if the complete dynamic product specification & pricing columns
 * exist on bulk_design_items (database/migration-bulk-studio-complete-fields.sql).
 */
function hasBulkItemCompleteColumns(): bool
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        $cols = getDB()->query("SHOW COLUMNS FROM bulk_design_items LIKE 'imitation_material'")->fetchAll();
        $cached = !empty($cols);
    } catch (Throwable $e) {
        $cached = false;
    }
    return $cached;
}

function slugify(string $text): string
{
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $text) ?? '', '-'));
    return $slug !== '' ? $slug : 'item-' . bin2hex(random_bytes(3));
}

/**
 * Ensures an active persistent or session-bound cart ID exists.
 */
function getOrCreateCartId(): int
{
    startSecureSession();
    $pdo = getDB();
    $customerId = currentCustomerId();

    if (empty($_SESSION['cart_token'])) {
        $_SESSION['cart_token'] = bin2hex(random_bytes(24));
    }
    $token = $_SESSION['cart_token'];

    if ($customerId !== null) {
        $stmt = $pdo->prepare('SELECT id FROM carts WHERE customer_id = ? LIMIT 1');
        $stmt->execute([$customerId]);
        $cart = $stmt->fetch();
        if ($cart) {
            // Merge guest cart items if any exist under current session token
            $guestStmt = $pdo->prepare('SELECT id FROM carts WHERE session_token = ? AND customer_id IS NULL LIMIT 1');
            $guestStmt->execute([$token]);
            $guestCart = $guestStmt->fetch();
            if ($guestCart) {
                mergeCarts((int) $guestCart['id'], (int) $cart['id']);
            }
            return (int) $cart['id'];
        }

        // Convert guest cart if present
        $guestStmt = $pdo->prepare('SELECT id FROM carts WHERE session_token = ? AND customer_id IS NULL LIMIT 1');
        $guestStmt->execute([$token]);
        $guestCart = $guestStmt->fetch();
        if ($guestCart) {
            $upd = $pdo->prepare('UPDATE carts SET customer_id = ? WHERE id = ?');
            $upd->execute([$customerId, (int) $guestCart['id']]);
            return (int) $guestCart['id'];
        }

        $ins = $pdo->prepare('INSERT INTO carts (customer_id, session_token) VALUES (?, ?)');
        $ins->execute([$customerId, $token]);
        return (int) $pdo->lastInsertId();
    }

    $stmt = $pdo->prepare('SELECT id FROM carts WHERE session_token = ? AND customer_id IS NULL LIMIT 1');
    $stmt->execute([$token]);
    $cart = $stmt->fetch();
    if ($cart) {
        return (int) $cart['id'];
    }

    $ins = $pdo->prepare('INSERT INTO carts (session_token) VALUES (?)');
    $ins->execute([$token]);
    return (int) $pdo->lastInsertId();
}

function mergeCarts(int $sourceCartId, int $targetCartId): void
{
    if ($sourceCartId === $targetCartId) {
        return;
    }
    $pdo = getDB();
    $items = $pdo->prepare('SELECT product_id, variant_label, quantity FROM cart_items WHERE cart_id = ?');
    $items->execute([$sourceCartId]);
    foreach ($items->fetchAll() as $item) {
        $upsert = $pdo->prepare(
            'INSERT INTO cart_items (cart_id, product_id, variant_label, quantity)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE quantity = quantity + ?'
        );
        $upsert->execute([$targetCartId, $item['product_id'], $item['variant_label'], $item['quantity'], $item['quantity']]);
    }
    $pdo->prepare('DELETE FROM carts WHERE id = ?')->execute([$sourceCartId]);
}

/**
 * Computes authoritative server-side cart items, subtotal, coupon discount, tax, shipping, and grand total.
 */
function calculateCartSummary(): array
{
    $pdo    = getDB();
    $cartId = getOrCreateCartId();

    $cartRow = $pdo->prepare('SELECT * FROM carts WHERE id = ? LIMIT 1');
    $cartRow->execute([$cartId]);
    $cart = $cartRow->fetch() ?: ['id' => $cartId, 'coupon_code' => null];

    // Ensure Made-to-Order Real Gold items can never remain in fixed-price cart
    $pdo->prepare(
        'DELETE ci FROM cart_items ci
         INNER JOIN products p ON p.id = ci.product_id
         WHERE ci.cart_id = ? AND p.department = "original_gold"'
    )->execute([$cartId]);

    $stmt = $pdo->prepare(
        'SELECT ci.id AS cart_item_id, ci.quantity, ci.variant_label, p.*,
                (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image
         FROM cart_items ci
         INNER JOIN products p ON p.id = ci.product_id
         WHERE ci.cart_id = ? AND p.is_active = 1 AND p.department = "imitation_gold"'
    );
    $stmt->execute([$cartId]);
    $items = $stmt->fetchAll();

    $subtotal      = 0.0;
    $itemCount     = 0;
    $hasStockIssue = false;

    foreach ($items as &$item) {
        $qty       = max(1, (int) $item['quantity']);
        $availQty  = max(0, (int) $item['stock_qty']);
        $unitPrice = (float) $item['price'];
        $lineTotal = round($unitPrice * $qty, 2);

        $item['unit_price']         = $unitPrice;
        $item['line_total']         = $lineTotal;
        $item['item_discount']      = 0.0;
        $item['stock_available']    = $availQty;
        $item['insufficient_stock'] = ($availQty < $qty);
        if ($item['insufficient_stock']) {
            $hasStockIssue = true;
        }

        $subtotal  += $lineTotal;
        $itemCount += $qty;
    }
    unset($item);

    $discount      = 0.0;
    $appliedCoupon = null;
    $couponNotice  = null;
    if (!empty($cart['coupon_code']) && $subtotal > 0) {
        $couponEval = evaluateCouponForCart((string) $cart['coupon_code'], $items, $subtotal);
        if ($couponEval['valid']) {
            $discount      = $couponEval['discount'];
            $appliedCoupon = $couponEval['coupon'];
        } else {
            $couponNotice = $couponEval['error'] ?? null;
            $pdo->prepare('UPDATE carts SET coupon_code = NULL WHERE id = ?')->execute([$cartId]);
        }
    }

    // Allocate coupon discount proportionally across eligible items so item-level GST matches order GST
    $eligibleTotal = 0.0;
    if ($discount > 0 && $appliedCoupon) {
        foreach ($items as $it) {
            if ($appliedCoupon['applicable_department'] === 'all' || $appliedCoupon['applicable_department'] === $it['department']) {
                $eligibleTotal += (float) $it['line_total'];
            }
        }
    }

    $taxTotal       = 0.0;
    $remainingDisc  = $discount;
    $eligibleSeen   = 0;
    $eligibleCount  = 0;
    if ($discount > 0 && $appliedCoupon) {
        foreach ($items as $it) {
            if ($appliedCoupon['applicable_department'] === 'all' || $appliedCoupon['applicable_department'] === $it['department']) {
                $eligibleCount++;
            }
        }
    }

    foreach ($items as &$item) {
        $itemDisc = 0.0;
        if ($discount > 0 && $eligibleTotal > 0 && $appliedCoupon && ($appliedCoupon['applicable_department'] === 'all' || $appliedCoupon['applicable_department'] === $item['department'])) {
            $eligibleSeen++;
            if ($eligibleSeen === $eligibleCount) {
                $itemDisc = min((float) $item['line_total'], max(0.0, round($remainingDisc, 2)));
            } else {
                $itemDisc = round($discount * ((float) $item['line_total'] / $eligibleTotal), 2);
                $itemDisc = min((float) $item['line_total'], $itemDisc);
                $remainingDisc -= $itemDisc;
            }
        }
        $gstRate           = (float) ($item['gst_percent'] ?? 3.0);
        $taxableLine       = max(0.0, round((float) $item['line_total'] - $itemDisc, 2));
        $lineTax           = round($taxableLine * ($gstRate / 100), 2);
        $item['item_discount'] = $itemDisc;
        $item['line_tax']      = $lineTax;
        $taxTotal             += $lineTax;
    }
    unset($item);

    $freeThreshold  = (float) getSetting('free_shipping_threshold', '15000');
    $stdShipping    = (float) getSetting('standard_shipping_charge', '250');
    $shippingCharge = ($subtotal === 0.0 || $subtotal >= $freeThreshold) ? 0.0 : $stdShipping;

    $grandTotal = max(0, round($subtotal - $discount + $taxTotal + $shippingCharge, 2));

    return [
        'cart_id'         => $cartId,
        'items'           => $items,
        'item_count'      => $itemCount,
        'has_stock_issue' => $hasStockIssue,
        'coupon_notice'   => $couponNotice,
        'subtotal'        => round($subtotal, 2),
        'discount'        => round($discount, 2),
        'coupon'          => $appliedCoupon,
        'tax_total'       => round($taxTotal, 2),
        'shipping_charge' => round($shippingCharge, 2),
        'grand_total'     => $grandTotal,
    ];
}

function evaluateCouponForCart(string $code, array $items, float $subtotal): array
{
    $stmt = getDB()->prepare('SELECT * FROM coupons WHERE code = ? AND is_active = 1 LIMIT 1');
    $stmt->execute([strtoupper(trim($code))]);
    $coupon = $stmt->fetch();

    if (!$coupon) {
        return ['valid' => false, 'error' => 'Coupon code not found or inactive.'];
    }
    $today = date('Y-m-d');
    if (!empty($coupon['valid_from']) && $today < $coupon['valid_from']) {
        return ['valid' => false, 'error' => 'This privilege code is not active yet.'];
    }
    if (!empty($coupon['valid_until']) && $today > $coupon['valid_until']) {
        return ['valid' => false, 'error' => 'This privilege code has expired.'];
    }
    if ($coupon['usage_limit'] !== null && (int) $coupon['used_count'] >= (int) $coupon['usage_limit']) {
        return ['valid' => false, 'error' => 'Coupon redemption limit reached.'];
    }

    $eligibleSubtotal = 0.0;
    foreach ($items as $item) {
        if ($coupon['applicable_department'] === 'all' || $coupon['applicable_department'] === $item['department']) {
            $eligibleSubtotal += (float) $item['line_total'];
        }
    }

    if ($eligibleSubtotal <= 0) {
        return ['valid' => false, 'error' => 'No items in your bag qualify for this coupon department.'];
    }
    if ($subtotal < (float) $coupon['min_order_amount']) {
        return ['valid' => false, 'error' => 'Minimum order of ' . formatINR($coupon['min_order_amount']) . ' required.'];
    }

    if ($coupon['discount_type'] === 'percentage') {
        $discount = round($eligibleSubtotal * ((float) $coupon['discount_value'] / 100), 2);
        if ($coupon['max_discount_amount'] !== null) {
            $discount = min($discount, (float) $coupon['max_discount_amount']);
        }
    } else {
        $discount = min($eligibleSubtotal, (float) $coupon['discount_value']);
    }

    return ['valid' => true, 'discount' => $discount, 'coupon' => $coupon];
}

function getCartItemCount(bool $refresh = false): int
{
    static $cache = [];
    startSecureSession();
    $cartId = getOrCreateCartId();
    if (!$refresh && isset($cache[$cartId])) {
        return $cache[$cartId];
    }
    $stmt = getDB()->prepare(
        'SELECT COALESCE(SUM(ci.quantity), 0)
         FROM cart_items ci
         INNER JOIN products p ON p.id = ci.product_id
         WHERE ci.cart_id = ? AND p.is_active = 1 AND p.department = "imitation_gold"'
    );
    $stmt->execute([$cartId]);
    $cache[$cartId] = (int) $stmt->fetchColumn();
    return $cache[$cartId];
}

function getCustomerWishlistIds(bool $refresh = false): array
{
    static $cache = [];
    $cid = currentCustomerId();
    if ($cid === null) {
        return [];
    }
    if (!$refresh && isset($cache[$cid])) {
        return $cache[$cid];
    }
    $stmt = getDB()->prepare('SELECT product_id FROM wishlists WHERE customer_id = ?');
    $stmt->execute([$cid]);
    $cache[$cid] = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    return $cache[$cid];
}

/**
 * Transparent Original Gold price breakdown (metal value vs making vs GST).
 */
function calculateGoldBreakdown(array $product, array $latestRates): array
{
    $netGrams = (float) ($product['net_gold_weight_grams'] ?? 0);
    $making   = (float) ($product['making_charges'] ?? 0);
    $listed   = (float) $product['price'];
    $gstPct   = (float) ($product['gst_percent'] ?? 3.0);

    $ratePerGram = 0.0;
    foreach ($latestRates as $r) {
        if ($r['purity'] === $product['gold_purity']) {
            $ratePerGram = (float) $r['rate_per_gram'];
            break;
        }
    }

    $referenceGoldValue = round($netGrams * $ratePerGram, 2);
    $metalPortion       = max(0, $listed - $making);
    $gstAmount          = round($listed * ($gstPct / 100), 2);

    return [
        'rate_per_gram'        => $ratePerGram,
        'reference_gold_value' => $referenceGoldValue,
        'metal_portion'        => $metalPortion,
        'making_charges'       => $making,
        'listed_price'         => $listed,
        'gst_percent'          => $gstPct,
        'gst_amount'           => $gstAmount,
        'estimated_total'      => round($listed + $gstAmount, 2),
    ];
}

/**
 * Checks once per request if orders.guest_claim_token_hash exists (safe pre-migration compatibility).
 */
function hasOrderGuestLinkColumns(): bool
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        $cols = getDB()->query("SHOW COLUMNS FROM orders LIKE 'guest_claim_token_hash'")->fetchAll();
        $cached = !empty($cols);
    } catch (Throwable $e) {
        $cached = false;
    }
    return $cached;
}

/**
 * Normalizes an Indian/international mobile phone string to its last 10 digits for exact comparison.
 */
function normalizePhoneLast10(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($digits) >= 10) {
        return substr($digits, -10);
    }
    return $digits;
}

/**
 * Securely links eligible unlinked guest orders to an authenticated customer account inside a DB transaction.
 * NEVER links purely by email alone — requires either:
 *   1. Cryptographic same-session claim token created when this browser placed the guest order, OR
 *   2. Pre-existing password-protected customer account (created_at <= order.created_at) whose verified
 *      email AND last-10-digit mobile number both match the guest order.
 * Never modifies order totals, items, payment status, shipping details, or created_at.
 */
function linkVerifiedGuestOrdersForCustomer(array $customer): int
{
    $customerId    = (int) ($customer['id'] ?? 0);
    $customerEmail = strtolower(trim((string) ($customer['email'] ?? '')));
    $customerPhone = normalizePhoneLast10((string) ($customer['phone'] ?? ''));
    $acctCreatedTs = !empty($customer['created_at']) ? strtotime((string) $customer['created_at']) : false;

    if ($customerId <= 0 || !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
        return 0;
    }

    startSecureSession();
    $sessionTokens = is_array($_SESSION['guest_order_claim_tokens'] ?? null)
        ? $_SESSION['guest_order_claim_tokens']
        : [];
    $sessionRecentIds = array_map('intval', (array) ($_SESSION['recent_guest_orders'] ?? []));
    $hasCols = hasOrderGuestLinkColumns();

    $pdo = getDB();
    $linkedCount = 0;
    $claimedIds  = [];

    try {
        $pdo->beginTransaction();

        $selectSql = $hasCols
            ? 'SELECT id, customer_email, customer_phone, guest_claim_token_hash, created_at
               FROM orders
               WHERE customer_id IS NULL AND LOWER(customer_email) = LOWER(?)
               FOR UPDATE'
            : 'SELECT id, customer_email, customer_phone, created_at
               FROM orders
               WHERE customer_id IS NULL AND LOWER(customer_email) = LOWER(?)
               FOR UPDATE';

        $stmt = $pdo->prepare($selectSql);
        $stmt->execute([$customerEmail]);
        $candidates = $stmt->fetchAll();

        $updateOrderSql = $hasCols
            ? 'UPDATE orders
               SET customer_id = ?, guest_claim_token_hash = NULL, guest_linked_at = NOW()
               WHERE id = ? AND customer_id IS NULL'
            : 'UPDATE orders
               SET customer_id = ?
               WHERE id = ? AND customer_id IS NULL';
        $updOrder  = $pdo->prepare($updateOrderSql);
        $updCoupon = $pdo->prepare('UPDATE coupon_usage SET customer_id = ? WHERE order_id = ? AND customer_id IS NULL');

        foreach ($candidates as $ord) {
            $ordId = (int) $ord['id'];
            $verified = false;

            // Proof 1: Same-session cryptographic claim token issued when this browser placed the guest order
            if ($hasCols && !empty($ord['guest_claim_token_hash']) && !empty($sessionTokens[$ordId])) {
                $candidateHash = hash('sha256', (string) $sessionTokens[$ordId]);
                if (hash_equals((string) $ord['guest_claim_token_hash'], $candidateHash)) {
                    $verified = true;
                }
            } elseif (!$hasCols && in_array($ordId, $sessionRecentIds, true)) {
                $verified = true;
            }

            // Proof 2: Pre-existing authenticated account (created before the guest order) with matching email + 10-digit mobile
            if (!$verified && $acctCreatedTs !== false && strlen($customerPhone) >= 10) {
                $ordCreatedTs = !empty($ord['created_at']) ? strtotime((string) $ord['created_at']) : false;
                $ordPhone     = normalizePhoneLast10((string) ($ord['customer_phone'] ?? ''));
                if (
                    $ordCreatedTs !== false &&
                    $acctCreatedTs <= $ordCreatedTs &&
                    $ordPhone !== '' &&
                    hash_equals($customerPhone, $ordPhone)
                ) {
                    $verified = true;
                }
            }

            if ($verified) {
                $updOrder->execute([$customerId, $ordId]);
                if ($updOrder->rowCount() > 0) {
                    $updCoupon->execute([$customerId, $ordId]);
                    $linkedCount++;
                    $claimedIds[] = $ordId;
                }
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Guest order auto-link failed: ' . $e->getMessage());
        return 0;
    }

    foreach ($claimedIds as $cid) {
        unset($_SESSION['guest_order_claim_tokens'][$cid]);
        if (!empty($_SESSION['recent_guest_orders']) && is_array($_SESSION['recent_guest_orders'])) {
            $_SESSION['recent_guest_orders'] = array_values(array_filter(
                $_SESSION['recent_guest_orders'],
                static fn($id) => (int) $id !== $cid
            ));
        }
    }

    return $linkedCount;
}

/**
 * Explicit rate-limited multi-factor ownership verification for linking an older guest order
 * placed from another browser/device before registration or with a different phone number.
 * Requires matching Order Number + authenticated Email + Delivery Mobile (last 10 digits) + Delivery PIN Code.
 *
 * @return array{ok:bool, message:string, order_id?:int, order_number?:string}
 */
function linkGuestOrderByOwnershipVerification(array $customer, string $orderNumber, string $phone, string $pincode): array
{
    if (isLoginRateLimited('order_link')) {
        return [
            'ok'      => false,
            'message' => 'Too many unsuccessful verification attempts. Please wait 15 minutes before trying again.',
        ];
    }

    $customerId    = (int) ($customer['id'] ?? 0);
    $customerEmail = strtolower(trim((string) ($customer['email'] ?? '')));
    $orderNum      = strtoupper(trim($orderNumber));
    $phoneLast10   = normalizePhoneLast10($phone);
    $pinClean      = trim($pincode);

    if (
        $customerId <= 0 ||
        !filter_var($customerEmail, FILTER_VALIDATE_EMAIL) ||
        !preg_match('/^[A-Z0-9\-]{6,40}$/', $orderNum) ||
        strlen($phoneLast10) < 10 ||
        !preg_match('/^[1-9][0-9]{5}$/', $pinClean)
    ) {
        recordLoginAttempt('order_link', false);
        return [
            'ok'      => false,
            'message' => 'Please enter a valid Order Number, 10-digit delivery mobile number, and 6-digit PIN code.',
        ];
    }

    $pdo     = getDB();
    $hasCols = hasOrderGuestLinkColumns();

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT id, order_number, customer_id, customer_email, customer_phone, shipping_pincode
             FROM orders
             WHERE order_number = ? AND customer_id IS NULL
             LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([$orderNum]);
        $order = $stmt->fetch();

        $emailMatch = $order && hash_equals($customerEmail, strtolower(trim((string) $order['customer_email'])));
        $phoneMatch = $order && hash_equals($phoneLast10, normalizePhoneLast10((string) $order['customer_phone']));
        $pinMatch   = $order && hash_equals($pinClean, trim((string) $order['shipping_pincode']));

        if (!$order || !$emailMatch || !$phoneMatch || !$pinMatch) {
            $pdo->rollBack();
            recordLoginAttempt('order_link', false);
            return [
                'ok'      => false,
                'message' => 'We could not verify that guest order with your signed-in account email, mobile number, and PIN code.',
            ];
        }

        $ordId = (int) $order['id'];
        $updateSql = $hasCols
            ? 'UPDATE orders SET customer_id = ?, guest_claim_token_hash = NULL, guest_linked_at = NOW() WHERE id = ? AND customer_id IS NULL'
            : 'UPDATE orders SET customer_id = ? WHERE id = ? AND customer_id IS NULL';
        $upd = $pdo->prepare($updateSql);
        $upd->execute([$customerId, $ordId]);

        if ($upd->rowCount() === 0) {
            $pdo->rollBack();
            recordLoginAttempt('order_link', false);
            return [
                'ok'      => false,
                'message' => 'We could not verify that guest order with your signed-in account email, mobile number, and PIN code.',
            ];
        }

        $pdo->prepare('UPDATE coupon_usage SET customer_id = ? WHERE order_id = ? AND customer_id IS NULL')
            ->execute([$customerId, $ordId]);

        $pdo->commit();
        recordLoginAttempt('order_link', true);

        return [
            'ok'           => true,
            'message'      => "Guest order {$order['order_number']} has been securely linked to your Order History.",
            'order_id'     => $ordId,
            'order_number' => (string) $order['order_number'],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Manual guest order verification failed: ' . $e->getMessage());
        return [
            'ok'      => false,
            'message' => 'Unable to verify guest order right now. Please try again shortly.',
        ];
    }
}

/**
 * Strictly validates and normalizes a configured canonical base URL (scheme + host + optional port/path).
 * Accepts ONLY http/https schemes, rejects userinfo/query/fragment/path-traversal, and preserves
 * valid subdirectory installation paths without a trailing slash.
 */
function normalizeTrustedCanonicalBaseUrl(string $rawUrl): ?string
{
    $candidate = trim($rawUrl);
    if ($candidate === '' || preg_match('/[\r\n\t\x00-\x1F\x7F]/', $candidate)) {
        return null;
    }
    if (!preg_match('#^https?://#i', $candidate) || !filter_var($candidate, FILTER_VALIDATE_URL)) {
        return null;
    }

    $parsed = parse_url($candidate);
    if (!is_array($parsed)) {
        return null;
    }

    // Disallow credentials, query strings, or fragments inside a canonical base URL
    if (isset($parsed['user']) || isset($parsed['pass']) || isset($parsed['query']) || isset($parsed['fragment'])) {
        return null;
    }

    $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
    $host   = strtolower((string) ($parsed['host'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true) || $host === '' || strlen($host) > 253) {
        return null;
    }

    // Strict RFC-compliant hostname validation (no spaces, wildcards, slashes, or invalid labels)
    if (!preg_match('/^[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?)*$/i', $host)) {
        return null;
    }

    $portStr = '';
    if (isset($parsed['port'])) {
        $port = (int) $parsed['port'];
        if ($port < 1 || $port > 65535) {
            return null;
        }
        $isDefaultPort = ($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80);
        if (!$isDefaultPort) {
            $portStr = ':' . $port;
        }
    }

    $path = '';
    if (isset($parsed['path']) && $parsed['path'] !== '' && $parsed['path'] !== '/') {
        $rawPath = (string) $parsed['path'];
        if (str_contains($rawPath, '\\') || str_contains($rawPath, '//') || preg_match('#(^|/)\.\.(/|$)#', $rawPath)) {
            return null;
        }
        $path = '/' . trim($rawPath, '/');
        if ($path === '/') {
            $path = '';
        }
    }

    return $scheme . '://' . $host . $portStr . $path;
}

/**
 * Returns the trusted canonical public base URL (scheme + host + optional configured path, no trailing slash).
 *
 * Security guarantees:
 * 1. Prefers the configured production `site_settings.site_url` (editable by Super Admin).
 * 2. Falls back to explicitly configured `SITE_BASE_URL` (config/database.local.php or config/database.php).
 * 3. Falls back to explicitly configured `SITE_FALLBACK_URL` or the fixed production domain `https://ratnamahal.site.je`.
 * 4. NEVER trusts request-supplied `HTTP_HOST`, `X-Forwarded-Host`, `X-Forwarded-Proto`, or `SERVER_NAME`
 *    headers, preventing Host-header cache poisoning across canonical tags, Open Graph, JSON-LD, robots.txt, and sitemap.xml.
 */
function getCanonicalBaseUrl(bool $refresh = false): string
{
    static $cached = null;
    if ($cached !== null && !$refresh) {
        return $cached;
    }

    $configuredSiteUrl = '';
    try {
        $configuredSiteUrl = trim((string) getSetting('site_url', ''));
    } catch (Throwable $e) {
        // Safely fall through to static config constants if DB is unavailable
        $configuredSiteUrl = '';
    }

    $candidates = [
        $configuredSiteUrl,
        defined('SITE_BASE_URL') ? trim((string) SITE_BASE_URL) : '',
        defined('SITE_FALLBACK_URL') ? trim((string) SITE_FALLBACK_URL) : '',
        'https://ratnamahal.site.je',
    ];

    foreach ($candidates as $candidate) {
        $normalized = normalizeTrustedCanonicalBaseUrl($candidate);
        if ($normalized !== null) {
            $cached = $normalized;
            return $cached;
        }
    }

    $cached = 'https://ratnamahal.site.je';
    return $cached;
}

/**
 * Resolves a relative storefront path or asset path to an absolute canonical URL.
 */
function buildAbsoluteUrl(string $path = ''): string
{
    $trimmed = trim($path);
    if ($trimmed === '' || $trimmed === '/') {
        return getCanonicalBaseUrl() . '/';
    }
    if (preg_match('#^https?://#i', $trimmed)) {
        return $trimmed;
    }
    return getCanonicalBaseUrl() . '/' . ltrim($trimmed, '/');
}

/**
 * Builds valid Organization and JewelryStore JSON-LD nodes using only verified RatnaMahal business data.
 */
function getOrganizationAndStoreSchemas(): array
{
    $brand         = getBrandIdentity();
    $baseUrl       = getCanonicalBaseUrl();
    $storeImageUrl = buildAbsoluteUrl('assets/images/banners/hero-royal-bride.jpg');
    $logoUrl       = buildAbsoluteUrl('assets/favicon-512.png');
    $mapsUrl       = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode('Vaghanpole, Ratanpole, Ahmedabad, Gujarat, India');

    $sameAs = [];
    foreach (['instagram_url', 'facebook_url', 'youtube_url'] as $socialKey) {
        $sVal = trim((string) getSetting($socialKey, ''));
        if ($sVal !== '' && $sVal !== '#' && preg_match('#^https?://#i', $sVal) && filter_var($sVal, FILTER_VALIDATE_URL)) {
            $sameAs[] = $sVal;
        }
    }

    $formatTel = static function (string $num): string {
        $digits = preg_replace('/\D+/', '', $num) ?? '';
        if (strlen($digits) === 10) {
            return '+91-' . $digits;
        }
        return $digits !== '' ? '+' . $digits : '';
    };

    $realGoldTel = $formatTel($brand['real_gold_phone']);
    $imitTel1    = $formatTel($brand['imitation_contact_1_phone']);
    $imitTel2    = $formatTel($brand['imitation_contact_2_phone']);

    $contactPoints = [];
    if ($realGoldTel !== '') {
        $contactPoints[] = [
            '@type'             => 'ContactPoint',
            'telephone'         => $realGoldTel,
            'contactType'       => 'sales',
            'areaServed'        => 'IN',
            'availableLanguage' => ['en', 'hi', 'gu'],
            'description'       => $brand['real_gold_title'] . ' (Made to Order)',
        ];
    }
    if ($imitTel1 !== '') {
        $contactPoints[] = [
            '@type'             => 'ContactPoint',
            'telephone'         => $imitTel1,
            'contactType'       => 'customer service',
            'areaServed'        => 'IN',
            'availableLanguage' => ['en', 'hi', 'gu'],
            'description'       => $brand['imitation_title'] . ' — ' . $brand['imitation_contact_1_name'],
        ];
    }
    if ($imitTel2 !== '') {
        $contactPoints[] = [
            '@type'             => 'ContactPoint',
            'telephone'         => $imitTel2,
            'contactType'       => 'customer service',
            'areaServed'        => 'IN',
            'availableLanguage' => ['en', 'hi', 'gu'],
            'description'       => $brand['imitation_title'] . ' — ' . $brand['imitation_contact_2_name'],
        ];
    }

    $address = [
        '@type'           => 'PostalAddress',
        'streetAddress'   => 'Vaghanpole, Ratanpole',
        'addressLocality' => 'Ahmedabad',
        'addressRegion'   => 'Gujarat',
        'addressCountry'  => 'IN',
    ];

    $logoObject = [
        '@type'      => 'ImageObject',
        '@id'        => $baseUrl . '/#logo',
        'url'        => $logoUrl,
        'contentUrl' => $logoUrl,
        'width'      => 512,
        'height'     => 512,
        'caption'    => $brand['name'] . ' – ' . $brand['descriptor'],
    ];

    $fullBrandTitle = $brand['name'] . ' – ' . $brand['descriptor'];

    $org = [
        '@type'         => 'Organization',
        '@id'           => $baseUrl . '/#organization',
        'name'          => $fullBrandTitle,
        'alternateName' => [$brand['name'], 'RatnaMahal Royal Jewellery House'],
        'url'           => $baseUrl . '/',
        'logo'          => $logoObject,
        'image'         => $storeImageUrl,
        'description'   => $brand['positioning'],
        'address'       => $address,
        'contactPoint'  => $contactPoints,
    ];
    if (!empty($brand['contact_email'])) {
        $org['email'] = $brand['contact_email'];
    }
    if (!empty($sameAs)) {
        $org['sameAs'] = $sameAs;
    }

    $store = [
        '@type'              => 'JewelryStore',
        '@id'                => $baseUrl . '/#jewelrystore',
        'name'               => $fullBrandTitle,
        'alternateName'      => $brand['name'],
        'url'                => $baseUrl . '/',
        'logo'               => $logoObject,
        'image'              => $storeImageUrl,
        'description'        => $brand['positioning'],
        'telephone'          => $realGoldTel !== '' ? $realGoldTel : $imitTel1,
        'address'            => $address,
        'hasMap'             => $mapsUrl,
        'areaServed'         => [
            ['@type' => 'City', 'name' => 'Ahmedabad'],
            ['@type' => 'State', 'name' => 'Gujarat'],
            ['@type' => 'Country', 'name' => 'India'],
        ],
        'parentOrganization' => ['@id' => $baseUrl . '/#organization'],
    ];
    if (!empty($brand['contact_email'])) {
        $store['email'] = $brand['contact_email'];
    }
    if (!empty($sameAs)) {
        $store['sameAs'] = $sameAs;
    }

    return [$org, $store];
}

/**
 * Builds a valid Schema.org BreadcrumbList node from [['name' => ..., 'url' => ...], ...].
 */
function buildBreadcrumbSchema(array $items): array
{
    $list = [];
    $pos  = 1;
    foreach ($items as $item) {
        $name = trim((string) ($item['name'] ?? ''));
        if ($name === '') {
            continue;
        }
        $entry = [
            '@type'    => 'ListItem',
            'position' => $pos++,
            'name'     => $name,
        ];
        if (array_key_exists('url', $item) && $item['url'] !== null) {
            $entry['item'] = buildAbsoluteUrl((string) $item['url']);
        }
        $list[] = $entry;
    }

    return [
        '@type'           => 'BreadcrumbList',
        'itemListElement' => $list,
    ];
}

/**
 * Safely JSON-encodes a Schema.org @graph for embedding inside <script type="application/ld+json">.
 */
function encodeJsonLdGraph(array $nodes): string
{
    $payload = [
        '@context' => 'https://schema.org',
        '@graph'   => array_values($nodes),
    ];
    $json = json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );
    return $json !== false ? $json : '{}';
}

/**
 * Converts PHP ini shorthand byte values (e.g. 10M, 512K, 1G) into integer bytes.
 */
function parsePhpSizeToBytes(string $size): int
{
    $val = trim($size);
    if ($val === '' || $val === '-1') {
        return 0;
    }
    $unit = strtolower(substr($val, -1));
    $num  = (float) $val;
    return match ($unit) {
        'g'     => (int) round($num * 1024 * 1024 * 1024),
        'm'     => (int) round($num * 1024 * 1024),
        'k'     => (int) round($num * 1024),
        default => (int) round($num),
    };
}

/**
 * Computes conservative adaptive upload limits based on current PHP server ini settings.
 * Prevents InfinityFree/shared-hosting POST payload rejections during bulk uploads.
 */
function getServerUploadLimits(): array
{
    $postMax   = parsePhpSizeToBytes((string) ini_get('post_max_size'));
    $uploadMax = parsePhpSizeToBytes((string) ini_get('upload_max_filesize'));
    $maxFiles  = (int) ini_get('max_file_uploads');

    if ($postMax <= 0) {
        $postMax = 10 * 1024 * 1024;
    }
    if ($uploadMax <= 0) {
        $uploadMax = 8 * 1024 * 1024;
    }
    if ($maxFiles <= 0) {
        $maxFiles = 20;
    }

    // Reserve ~28% headroom for multipart/form-data boundaries & CSRF fields
    $safePostBudget = max(1024 * 1024, (int) floor($postMax * 0.72));
    $maxChunkBytes  = min(4500 * 1024, $safePostBudget);
    $maxFileBytes   = min(8 * 1024 * 1024, $uploadMax, $safePostBudget);
    $maxZipBytes    = min(40 * 1024 * 1024, $uploadMax, max(1024 * 1024, (int) floor($postMax * 0.85)));

    return [
        'post_max_bytes'      => $postMax,
        'upload_max_bytes'    => $uploadMax,
        'max_chunk_bytes'     => $maxChunkBytes,
        'max_file_bytes'      => $maxFileBytes,
        'max_zip_bytes'       => $maxZipBytes,
        'max_files_per_chunk' => max(1, min(5, $maxFiles)),
        'post_max_label'      => (string) (ini_get('post_max_size') ?: '10M'),
        'upload_max_label'    => (string) (ini_get('upload_max_filesize') ?: '8M'),
    ];
}

/**
 * Safely resolves and verifies a staged bulk image path inside uploads/.
 * Never deletes or mutates database rows or disk files.
 *
 * @return array{
 *   exists:bool,
 *   status:string,
 *   normalized_path:string,
 *   abs_path:?string,
 *   suggested_relink_path:?string,
 *   reason:string
 * }
 */
function resolveStagedBulkImagePath(string $storedPath): array
{
    $raw = trim(str_replace('\\', '/', $storedPath));
    $raw = preg_replace('#^\./+#', '', $raw) ?? $raw;
    $rel = ltrim($raw, '/');

    if ($rel === '') {
        return [
            'exists'                => false,
            'status'                => 'invalid_path',
            'normalized_path'       => '',
            'abs_path'              => null,
            'suggested_relink_path' => null,
            'reason'                => 'Database record has an empty stored_image_path.',
        ];
    }

    if (str_contains($rel, '..') || !str_starts_with($rel, 'uploads/')) {
        return [
            'exists'                => false,
            'status'                => 'invalid_path',
            'normalized_path'       => $rel,
            'abs_path'              => null,
            'suggested_relink_path' => null,
            'reason'                => 'Stored path "' . $rel . '" is outside the allowed uploads/ directory.',
        ];
    }

    $uploadsRoot = realpath(__DIR__ . '/../uploads');
    if ($uploadsRoot === false || !is_dir($uploadsRoot)) {
        return [
            'exists'                => false,
            'status'                => 'missing',
            'normalized_path'       => $rel,
            'abs_path'              => null,
            'suggested_relink_path' => null,
            'reason'                => 'The server uploads/ directory does not exist.',
        ];
    }

    $candidateAbs = __DIR__ . '/../' . $rel;
    $realAbs      = realpath($candidateAbs);

    if ($realAbs !== false && is_file($realAbs)) {
        if (!str_starts_with($realAbs, $uploadsRoot . DIRECTORY_SEPARATOR)) {
            return [
                'exists'                => false,
                'status'                => 'invalid_path',
                'normalized_path'       => $rel,
                'abs_path'              => null,
                'suggested_relink_path' => null,
                'reason'                => 'Resolved file path escaped the uploads/ directory boundary.',
            ];
        }
        if (!is_readable($realAbs)) {
            return [
                'exists'                => false,
                'status'                => 'unreadable',
                'normalized_path'       => $rel,
                'abs_path'              => $realAbs,
                'suggested_relink_path' => null,
                'reason'                => 'Image file exists on disk but is not readable by PHP (check 0644 permissions).',
            ];
        }
        $sz = @filesize($realAbs);
        if ($sz === false || $sz <= 0) {
            return [
                'exists'                => false,
                'status'                => 'empty',
                'normalized_path'       => $rel,
                'abs_path'              => $realAbs,
                'suggested_relink_path' => null,
                'reason'                => 'Image file exists on disk at "' . $rel . '" but is 0 bytes (corrupted or incomplete transfer). Re-upload the image.',
            ];
        }
        return [
            'exists'                => true,
            'status'                => 'ok',
            'normalized_path'       => $rel,
            'abs_path'              => $realAbs,
            'suggested_relink_path' => null,
            'reason'                => '',
        ];
    }

    // Check for case-sensitive filename mismatch inside the same uploads subdirectory
    $subDirRel = dirname($rel);
    $baseName  = basename($rel);
    $subDirAbs = realpath(__DIR__ . '/../' . $subDirRel);
    if (
        $subDirAbs !== false
        && is_dir($subDirAbs)
        && str_starts_with($subDirAbs . DIRECTORY_SEPARATOR, $uploadsRoot . DIRECTORY_SEPARATOR)
    ) {
        $entries = @scandir($subDirAbs);
        if (is_array($entries)) {
            $needle = strtolower($baseName);
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                    continue;
                }
                if (strtolower($entry) === $needle && is_file($subDirAbs . DIRECTORY_SEPARATOR . $entry)) {
                    $suggestedRel = $subDirRel . '/' . $entry;
                    return [
                        'exists'                => false,
                        'status'                => 'case_mismatch',
                        'normalized_path'       => $rel,
                        'abs_path'              => null,
                        'suggested_relink_path' => $suggestedRel,
                        'reason'                => 'Case-sensitive filename mismatch: DB expects "' . $baseName . '" but disk has "' . $entry . '". Click "Relink Suggested Match" to repair immediately.',
                    ];
                }
            }
        }
    }

    return [
        'exists'                => false,
        'status'                => 'missing',
        'normalized_path'       => $rel,
        'abs_path'              => null,
        'suggested_relink_path' => null,
        'reason'                => 'Image file "' . $rel . '" is missing on server disk. Re-upload the original photo or relink an existing file from uploads/products/.',
    ];
}

/**
 * READ-ONLY Database & File Storage Consistency Audit (ZERO automatic deletions!).
 * Inspects staged bulk_design_items, published product_images, and unreferenced files in uploads/products/.
 */
function auditBulkAndCatalogFileConsistency(PDO $pdo): array
{
    $missingStaged        = [];
    $caseMismatchCount    = 0;
    $totalStagedChecked   = 0;
    $productImagesChecked = 0;
    $missingProductImgs   = [];
    $referencedPaths      = [];
    $orphanedDiskFiles    = [];
    $dbError              = '';

    try {
        $sql = "SELECT id, batch_id, original_filename, stored_image_path, import_status, product_name, short_description, design_style
                FROM bulk_design_items WHERE import_status != 'removed' ORDER BY id DESC LIMIT 2000";
        $rows = $pdo->query($sql)->fetchAll();
        $totalStagedChecked = count($rows);

        foreach ($rows as $row) {
            $rawPath = trim((string) ($row['stored_image_path'] ?? ''));
            $norm    = ltrim(str_replace('\\', '/', $rawPath), '/');
            if ($norm !== '') {
                $referencedPaths[$norm] = true;
            }
            $chk = resolveStagedBulkImagePath($rawPath);
            if (!$chk['exists']) {
                if ($chk['status'] === 'case_mismatch') {
                    $caseMismatchCount++;
                }
                $missingStaged[] = [
                    'id'                    => (int) $row['id'],
                    'batch_id'              => (int) $row['batch_id'],
                    'original_filename'     => (string) ($row['original_filename'] ?? ''),
                    'stored_image_path'     => $rawPath,
                    'storage_status'        => (string) $chk['status'],
                    'suggested_relink_path' => $chk['suggested_relink_path'],
                    'import_status'         => (string) ($row['import_status'] ?? 'awaiting_review'),
                    'product_name'          => (string) ($row['product_name'] ?? ''),
                    'short_description'     => (string) ($row['short_description'] ?? ''),
                    'design_style'          => (string) ($row['design_style'] ?? ''),
                    'reason'                => (string) $chk['reason'],
                ];
            }
        }
    } catch (Throwable $e) {
        $dbError = 'Could not query bulk_design_items: ' . $e->getMessage();
    }

    try {
        $piRows = $pdo->query(
            'SELECT pi.id, pi.product_id, pi.image_path, p.name AS product_name, p.sku
             FROM product_images pi
             LEFT JOIN products p ON p.id = pi.product_id
             ORDER BY pi.id DESC LIMIT 5000'
        )->fetchAll();
        $productImagesChecked = count($piRows);
        foreach ($piRows as $pi) {
            $p = ltrim(str_replace('\\', '/', trim((string) ($pi['image_path'] ?? ''))), '/');
            if ($p === '') {
                continue;
            }
            $referencedPaths[$p] = true;
            if (str_starts_with($p, 'uploads/')) {
                $chk = resolveStagedBulkImagePath($p);
                if (!$chk['exists'] && count($missingProductImgs) < 25) {
                    $missingProductImgs[] = [
                        'id'           => (int) $pi['id'],
                        'product_id'   => (int) $pi['product_id'],
                        'product_name' => (string) ($pi['product_name'] ?? ''),
                        'sku'          => (string) ($pi['sku'] ?? ''),
                        'image_path'   => $p,
                        'status'       => (string) $chk['status'],
                    ];
                }
            }
        }
    } catch (Throwable $e) {
        // Non-fatal
    }

    $extraRefQueries = [
        'SELECT image_path FROM categories WHERE image_path IS NOT NULL AND image_path != ""',
        'SELECT image_path FROM banners WHERE image_path IS NOT NULL AND image_path != ""',
        'SELECT desktop_image FROM promotional_banners WHERE desktop_image IS NOT NULL AND desktop_image != ""',
        'SELECT mobile_image FROM promotional_banners WHERE mobile_image IS NOT NULL AND mobile_image != ""',
        'SELECT video_path FROM product_videos WHERE video_path IS NOT NULL AND video_path != ""',
    ];
    foreach ($extraRefQueries as $q) {
        try {
            foreach ($pdo->query($q)->fetchAll(PDO::FETCH_COLUMN) as $val) {
                $norm = ltrim(str_replace('\\', '/', trim((string) $val)), '/');
                if ($norm !== '') {
                    $referencedPaths[$norm] = true;
                }
            }
        } catch (Throwable $e) {
            // Optional table/column
        }
    }

    $productsDir = realpath(__DIR__ . '/../uploads/products');
    if ($productsDir !== false && is_dir($productsDir)) {
        $entries = @scandir($productsDir);
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                    continue;
                }
                $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                    continue;
                }
                $relPath = 'uploads/products/' . $entry;
                if (!isset($referencedPaths[$relPath])) {
                    $absFile = $productsDir . DIRECTORY_SEPARATOR . $entry;
                    $orphanedDiskFiles[] = [
                        'path'     => $relPath,
                        'filename' => $entry,
                        'size'     => (int) (@filesize($absFile) ?: 0),
                    ];
                }
            }
        }
    }

    return [
        'db_error'                     => $dbError,
        'bulk_total_checked'           => $totalStagedChecked,
        'bulk_valid_count'             => max(0, $totalStagedChecked - count($missingStaged)),
        'missing_staged_count'         => count($missingStaged),
        'case_mismatch_count'          => $caseMismatchCount,
        'missing_bulk_items'           => $missingStaged,
        'product_images_checked'       => $productImagesChecked,
        'missing_product_images_count' => count($missingProductImgs),
        'missing_product_images'       => $missingProductImgs,
        'orphaned_disk_files_count'    => count($orphanedDiskFiles),
        'orphaned_disk_files'          => array_slice($orphanedDiskFiles, 0, 50),
    ];
}

/**
 * Renders a compact, responsive windowed pagination bar with ellipses
 * so large catalogues (e.g. 500+ designs / 40+ pages) never overflow off-screen.
 */
function renderPaginationBar(
    int $currentPage,
    int $totalPages,
    string $baseUrl,
    array $queryParams = [],
    string $ariaLabel = 'Pagination'
): string {
    if ($totalPages <= 1) {
        return '';
    }

    $currentPage = max(1, min($currentPage, $totalPages));
    $cleanParams = $queryParams;
    unset($cleanParams['page']);

    $buildUrl = static function (int $p) use ($baseUrl, $cleanParams): string {
        $qs = array_merge($cleanParams, ['page' => $p]);
        return e($baseUrl . '?' . http_build_query($qs));
    };

    $window = 2;
    $pagesToShow = [1, $totalPages];
    for ($i = max(1, $currentPage - $window); $i <= min($totalPages, $currentPage + $window); $i++) {
        $pagesToShow[] = $i;
    }
    $pagesToShow = array_values(array_unique($pagesToShow));
    sort($pagesToShow);

    $html = '<nav class="pagination-bar" aria-label="' . e($ariaLabel) . '">';

    if ($currentPage > 1) {
        $html .= '<a href="' . $buildUrl($currentPage - 1) . '" class="pagination-btn pagination-nav" rel="prev">&larr; Prev</a>';
    } else {
        $html .= '<span class="pagination-btn pagination-nav is-disabled" aria-disabled="true">&larr; Prev</span>';
    }

    $prev = 0;
    foreach ($pagesToShow as $p) {
        if ($prev > 0 && $p > $prev + 1) {
            $html .= '<span class="pagination-ellipsis" aria-hidden="true">&hellip;</span>';
        }
        if ($p === $currentPage) {
            $html .= '<a href="' . $buildUrl($p) . '" class="pagination-btn is-active tabular" aria-current="page">' . $p . '</a>';
        } else {
            $isEdge = ($p !== 1 && $p !== $totalPages && abs($p - $currentPage) > 1);
            $cls = $isEdge ? 'pagination-btn pagination-num-extra tabular' : 'pagination-btn tabular';
            $html .= '<a href="' . $buildUrl($p) . '" class="' . $cls . '">' . $p . '</a>';
        }
        $prev = $p;
    }

    if ($currentPage < $totalPages) {
        $html .= '<a href="' . $buildUrl($currentPage + 1) . '" class="pagination-btn pagination-nav" rel="next">Next &rarr;</a>';
    } else {
        $html .= '<span class="pagination-btn pagination-nav is-disabled" aria-disabled="true">Next &rarr;</span>';
    }

    $html .= '<span class="pagination-summary tabular">Page ' . $currentPage . ' of ' . $totalPages . '</span>';
    $html .= '</nav>';

    return $html;
}


