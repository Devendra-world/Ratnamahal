<?php
/**
 * RatnaMahal Jewellery House — Promotional Banner Engine & Cache Layer (ZIP 21)
 *
 * Features:
 *  - Scheduled campaign visibility (active + non-archived + within start/end window)
 *  - Lightweight per-request + JSON file cache invalidated immediately on admin edits
 *  - Responsive <picture> rendering (separate desktop/mobile imagery, lazy-loading below fold)
 *  - Accessible luxury campaign templates with reduced-motion support & crawlable HTML text/CTAs
 *  - Graceful degradation if promotional_banners migration has not yet been applied
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

function getPromotionalBannerCategories(): array
{
    return [
        'New Offers',
        'Festive Offers',
        'Wedding / Bridal Collection',
        'Gift Hampers',
        'Special Occasions',
        'Diwali',
        'Navratri',
        'Raksha Bandhan',
        'Valentine\'s Day',
        'Anniversary',
        'Birthday',
        'New Arrivals',
        'Seasonal Collection',
        'Custom Campaign',
    ];
}

function getPromotionalBannerTypes(): array
{
    return [
        'hero_campaign'        => 'Luxury Hero Campaign (Full Banner)',
        'featured_strip'       => 'Featured Editorial Campaign',
        'collection_highlight' => 'Collection / Occasion Spotlight',
        'compact_promo'        => 'Compact Promotional Strip',
    ];
}

function getPromotionalBannerPositions(): array
{
    return [
        'homepage_hero'   => 'Homepage Hero Showcase (Top Full-Width)',
        'homepage_top'    => 'Homepage Top Campaign Band (Below Hero)',
        'homepage_mid'    => 'Homepage Mid-Page Editorial Band',
        'homepage_bottom' => 'Homepage Lower Campaign Band',
        'shop_top'        => 'Shop / Collections Top Campaign Band',
    ];
}

function getPromotionalBannerThemes(): array
{
    return [
        'royal_gold'      => 'Royal Gold & Deep Espresso',
        'bridal_crimson'  => 'Bridal Burgundy & Champagne Gold',
        'festive_amber'   => 'Festive Warm Gold & Ivory',
        'gift_champagne'  => 'Gift Hamper Champagne & Silk Cream',
        'obsidian_luxury' => 'Obsidian Noir & Antique Gold',
    ];
}

function getPromoBannersCachePath(): string
{
    return __DIR__ . '/../uploads/cache/promo-banners.json';
}

function invalidatePromoBannersCache(): void
{
    $path = getPromoBannersCachePath();
    if (is_file($path)) {
        @unlink($path);
    }
}

/**
 * Checks whether the promotional_banners table exists (cached per request).
 */
function hasPromotionalBannersTable(): bool
{
    static $exists = null;
    if ($exists !== null) {
        return $exists;
    }
    try {
        $rows = getDB()->query("SHOW TABLES LIKE 'promotional_banners'")->fetchAll();
        $exists = !empty($rows);
    } catch (Throwable $e) {
        $exists = false;
    }
    return $exists;
}

/**
 * Computes exact human-readable campaign lifecycle status.
 * Returns: 'archived' | 'inactive' | 'scheduled' | 'expired' | 'live'
 */
function getPromotionalBannerRuntimeStatus(array $row, ?int $nowTs = null): string
{
    $now = $nowTs ?? time();
    if (!empty($row['is_archived'])) {
        return 'archived';
    }
    if (empty($row['is_active'])) {
        return 'inactive';
    }
    $start = trim((string) ($row['start_datetime'] ?? ''));
    if ($start !== '') {
        $startTs = strtotime($start);
        if ($startTs !== false && $startTs > $now) {
            return 'scheduled';
        }
    }
    $end = trim((string) ($row['end_datetime'] ?? ''));
    if ($end !== '') {
        $endTs = strtotime($end);
        if ($endTs !== false && $endTs < $now) {
            return 'expired';
        }
    }
    return 'live';
}

/**
 * Validates and sanitizes an optional banner CTA URL (blocks javascript:, data:, vbscript:).
 */
function sanitizePromotionalBannerUrl(string $rawUrl): string
{
    $url = trim($rawUrl);
    if ($url === '') {
        return '';
    }
    if (preg_match('/^\s*(javascript|data|vbscript|file):/i', $url)) {
        return 'shop.php';
    }
    return $url;
}

/**
 * Loads all active, non-archived banners from cache or DB, then enforces exact real-time
 * start_datetime / end_datetime filtering so scheduled/expired campaigns NEVER appear publicly.
 */
function getActivePromotionalBanners(?string $position = null, bool $refresh = false): array
{
    static $allCached = null;

    if ($allCached === null || $refresh) {
        $allCached = [];
        if (!hasPromotionalBannersTable()) {
            return [];
        }

        $cacheFile = getPromoBannersCachePath();
        $loadedFromFile = false;
        if (!$refresh && is_file($cacheFile) && (time() - (int) @filemtime($cacheFile)) <= 300) {
            $raw = @file_get_contents($cacheFile);
            if ($raw !== false) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && isset($decoded['rows']) && is_array($decoded['rows'])) {
                    $allCached = $decoded['rows'];
                    $loadedFromFile = true;
                }
            }
        }

        if (!$loadedFromFile) {
            try {
                $stmt = getDB()->query(
                    'SELECT id, title, subtitle, description, desktop_image, mobile_image, image_alt,
                            cta_text, cta_url, banner_category, banner_type, display_position,
                            theme_style, start_datetime, end_datetime, is_active, is_archived, display_priority
                     FROM promotional_banners
                     WHERE is_active = 1 AND is_archived = 0
                     ORDER BY display_priority ASC, id DESC'
                );
                $allCached = $stmt->fetchAll() ?: [];
                $cacheDir = dirname($cacheFile);
                if (!is_dir($cacheDir)) {
                    @mkdir($cacheDir, 0755, true);
                }
                if (is_dir($cacheDir) && is_writable($cacheDir)) {
                    @file_put_contents($cacheFile, json_encode(['cached_at' => time(), 'rows' => $allCached], JSON_UNESCAPED_SLASHES));
                }
            } catch (Throwable $e) {
                error_log('Promotional banners fetch failed: ' . $e->getMessage());
                $allCached = [];
            }
        }
    }

    $nowTs = time();
    $live = [];
    foreach ($allCached as $row) {
        if (getPromotionalBannerRuntimeStatus($row, $nowTs) !== 'live') {
            continue;
        }
        if ($position !== null && ($row['display_position'] ?? '') !== $position) {
            continue;
        }
        $live[] = $row;
    }

    return $live;
}

/**
 * Renders an accessible, crawlable luxury animated promotional banner slot (single or carousel).
 * Returns true if at least one live campaign was rendered, false otherwise.
 */
function renderPromotionalBannerSlot(string $position, array $options = []): bool
{
    $banners = getActivePromotionalBanners($position);
    if (empty($banners)) {
        return false;
    }

    $isHero        = ($position === 'homepage_hero');
    $headingTag    = !empty($options['use_h1']) ? 'h1' : 'h2';
    $slotId        = 'pbSlot_' . preg_replace('/[^a-z0-9_]/i', '_', $position);
    $isCarousel    = count($banners) > 1;
    $sectionClass  = $isHero ? 'promo-campaign-hero' : 'promo-campaign-band';
    $fetchPriority = $isHero ? 'high' : 'auto';
    $loadingAttr   = $isHero ? 'eager' : 'lazy';
    ?>
    <section class="<?= e($sectionClass) ?>" aria-label="<?= e($isHero ? 'Featured Jewellery Campaign' : 'Promotional Jewellery Campaigns') ?>">
      <?php if (!$isHero): ?><div class="container"><?php endif; ?>
      <div class="pb-carousel <?= $isHero ? 'pb-is-hero' : 'pb-is-band' ?>" id="<?= e($slotId) ?>" data-pb-carousel="<?= $isCarousel ? '1' : '0' ?>" data-pb-interval="6500">
        <div class="pb-track">
          <?php foreach ($banners as $idx => $b): ?>
            <?php
              $theme      = preg_replace('/[^a-z0-9_]/', '', (string) ($b['theme_style'] ?? 'royal_gold')) ?: 'royal_gold';
              $type       = preg_replace('/[^a-z0-9_]/', '', (string) ($b['banner_type'] ?? 'featured_strip')) ?: 'featured_strip';
              $desktopImg = trim((string) ($b['desktop_image'] ?? '')) ?: 'assets/images/banners/hero-royal-bride.jpg';
              $mobileImg  = trim((string) ($b['mobile_image'] ?? ''));
              $altText    = trim((string) ($b['image_alt'] ?? ''));
              if ($altText === '') {
                  $altText = trim((string) $b['title']) . ' — RATNAMAHAL ' . trim((string) ($b['banner_category'] ?? 'Jewellery Campaign'));
              }
              $ctaText    = trim((string) ($b['cta_text'] ?? ''));
              $ctaUrl     = sanitizePromotionalBannerUrl((string) ($b['cta_url'] ?? ''));
              $slideHeading = ($idx === 0) ? $headingTag : 'h2';
            ?>
            <article class="pb-slide pb-theme-<?= e($theme) ?> pb-type-<?= e($type) ?><?= $idx === 0 ? ' is-active' : '' ?>" data-pb-slide="<?= (int) $idx ?>" aria-hidden="<?= $idx === 0 ? 'false' : 'true' ?>">
              <div class="pb-media-layer">
                <picture>
                  <?php if ($mobileImg !== ''): ?>
                    <source media="(max-width: 767px)" srcset="<?= e($mobileImg) ?>">
                  <?php endif; ?>
                  <img
                    src="<?= e($desktopImg) ?>"
                    alt="<?= e($altText) ?>"
                    class="pb-media-img"
                    loading="<?= $idx === 0 ? $loadingAttr : 'lazy' ?>"
                    fetchpriority="<?= $idx === 0 ? $fetchPriority : 'auto' ?>"
                    decoding="async">
                </picture>
                <div class="pb-scrim" aria-hidden="true"></div>
                <div class="pb-shimmer-veil" aria-hidden="true"></div>
              </div>

              <div class="<?= $isHero ? 'container ' : '' ?>pb-content-wrap">
                <div class="pb-content-card">
                  <div class="pb-kicker"><?= e((string) ($b['banner_category'] ?: 'RATNAMAHAL Campaign')) ?></div>
                  <<?= $slideHeading ?> class="pb-title"><?= e((string) $b['title']) ?></<?= $slideHeading ?>>
                  <?php if (!empty($b['subtitle'])): ?>
                    <p class="pb-subtitle"><?= e((string) $b['subtitle']) ?></p>
                  <?php endif; ?>
                  <?php if (!empty($b['description'])): ?>
                    <p class="pb-desc"><?= e((string) $b['description']) ?></p>
                  <?php endif; ?>
                  <?php if ($ctaText !== '' && $ctaUrl !== ''): ?>
                    <div class="pb-cta-row">
                      <a href="<?= e($ctaUrl) ?>" class="btn-gold pb-cta-btn"><?= e($ctaText) ?></a>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>

        <?php if ($isCarousel): ?>
          <button type="button" class="pb-nav-btn pb-prev" data-pb-prev aria-label="Previous promotional banner">&#8249;</button>
          <button type="button" class="pb-nav-btn pb-next" data-pb-next aria-label="Next promotional banner">&#8250;</button>
          <div class="pb-dots" role="tablist" aria-label="Choose promotional campaign slide">
            <?php foreach ($banners as $idx => $b): ?>
              <button
                type="button"
                class="pb-dot<?= $idx === 0 ? ' is-active' : '' ?>"
                data-pb-dot="<?= (int) $idx ?>"
                role="tab"
                aria-selected="<?= $idx === 0 ? 'true' : 'false' ?>"
                aria-label="Show slide <?= (int) ($idx + 1) ?>: <?= e((string) $b['title']) ?>"></button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <?php if (!$isHero): ?></div><?php endif; ?>
    </section>
    <?php
    return true;
}
