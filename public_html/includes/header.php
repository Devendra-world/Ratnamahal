<?php
require_once __DIR__ . '/functions.php';
startSecureSession();
$brand       = getBrandIdentity();
$brandName   = $brand['name'];
$cartCount   = getCartItemCount();
$customer    = currentCustomer();
$flash       = getFlash();
$currentPage = basename($_SERVER['PHP_SELF']);
$noIndexPages = [
    'login.php', 'register.php', 'forgot-password.php',
    'account.php', 'cart.php', 'checkout.php',
    'orders.php', 'order-detail.php', 'wishlist.php',
    'search.php', '404.php',
];
$robotsMeta = $pageRobots ?? (in_array($currentPage, $noIndexPages, true) ? 'noindex, nofollow' : 'index, follow');
$isIndexablePage = !str_starts_with(strtolower(trim($robotsMeta)), 'noindex');

$resolvedTitle = $pageTitle ?? ($brand['name'] . ' — ' . $brand['descriptor'] . ' | ' . $brand['tagline']);
$resolvedDesc  = $pageDescription ?? ($brand['name'] . ' — ' . $brand['descriptor'] . '. ' . $brand['tagline'] . ' ' . $brand['positioning']);

$googleVerifyToken = trim((string) getSetting('google_site_verification', 'kwHcjp-1qWgrcmi_4Nq3YrQgwbx9HD4OFp95WRML4E'));
if ($googleVerifyToken === '') {
    $googleVerifyToken = 'kwHcjp-1qWgrcmi_4Nq3YrQgwbx9HD4OFp95WRML4E';
}

if (isset($pageCanonical) && $pageCanonical !== null) {
    $canonicalUrl = buildAbsoluteUrl((string) $pageCanonical);
} else {
    $canonicalUrl = $currentPage === 'index.php'
        ? buildAbsoluteUrl('')
        : buildAbsoluteUrl($currentPage);
}

$resolvedOgType  = $pageOgType ?? 'website';
$resolvedOgImage = buildAbsoluteUrl($pageOgImage ?? 'assets/images/banners/hero-royal-bride.jpg');

// Dynamic Royal Heritage Navbar Data (read from existing site settings & categories; zero hardcoded contact info)
$headerSearchQuery = trim((string) ($_GET['q'] ?? ''));
$currentDepartment = trim((string) ($_GET['department'] ?? ''));
$currentCollection = trim((string) ($_GET['collection'] ?? ''));

$navPhoneRaw = trim((string) ($brand['real_gold_phone'] ?? ''));
$navPhoneDigits = preg_replace('/\D+/', '', $navPhoneRaw);
$navPhoneDisplay = '';
$navPhoneHref = '';
if ($navPhoneDigits !== '') {
    if (strlen($navPhoneDigits) === 10) {
        $navPhoneDisplay = '+91 ' . $navPhoneDigits;
        $navPhoneHref = 'tel:+91' . $navPhoneDigits;
    } elseif (str_starts_with($navPhoneDigits, '91') && strlen($navPhoneDigits) === 12) {
        $navPhoneDisplay = '+91 ' . substr($navPhoneDigits, 2);
        $navPhoneHref = 'tel:+' . $navPhoneDigits;
    } else {
        $navPhoneDisplay = $navPhoneRaw;
        $navPhoneHref = 'tel:+' . $navPhoneDigits;
    }
}

$navLocationFull = trim((string) ($brand['real_gold_location'] ?? ''));
$navLocationShort = $navLocationFull;
if ($navLocationShort !== '') {
    // Keep compact showroom display cleanly trimmed (e.g. "Vaghanpole, Ratanpole, Ahmedabad")
    $navLocationShort = preg_replace('/,\s*Gujarat,\s*India$/i', '', $navLocationShort) ?? $navLocationShort;
}

$navRealGoldCats  = [];
$navImitationCats = [];
try {
    $navRealGoldCats  = array_slice(getVisibleCategories('original_gold'), 0, 8);
    $navImitationCats = array_slice(getVisibleCategories('imitation_gold'), 0, 8);
} catch (Throwable $e) {
    $navRealGoldCats  = [];
    $navImitationCats = [];
}

$navCollections = [
    ['slug' => 'bridal',          'label' => 'Bridal Heritage'],
    ['slug' => 'royal',           'label' => 'Royal Classics'],
    ['slug' => 'festive',         'label' => 'Festive Celebrations'],
    ['slug' => 'daily_wear',      'label' => 'Daily Elegance'],
    ['slug' => 'party_wear',      'label' => 'Evening & Party Wear'],
    ['slug' => 'limited_edition', 'label' => 'Limited Editions'],
];

$isHomeActive        = ($currentPage === 'index.php');
$isRealGoldActive    = ($currentPage === 'shop.php' && $currentDepartment === 'original_gold')
    || ($currentPage === 'category.php' && isset($category['department']) && $category['department'] === 'original_gold');
$isImitationActive   = ($currentPage === 'shop.php' && $currentDepartment === 'imitation_gold')
    || ($currentPage === 'category.php' && isset($category['department']) && $category['department'] === 'imitation_gold');
$isCollectionsActive = ($currentPage === 'shop.php' && $currentDepartment === '')
    || ($currentPage === 'category.php' && !$isRealGoldActive && !$isImitationActive);
$isAboutActive       = ($currentPage === 'about.php');
$isShowroomActive    = ($currentPage === 'showroom.php');
$isContactActive     = ($currentPage === 'contact.php');
$isHeritageActive    = ($currentPage === 'ahmedabad-jewellers.php');
$isAccountActive     = in_array($currentPage, ['account.php', 'orders.php', 'order-detail.php', 'login.php', 'register.php', 'forgot-password.php'], true);
$isWishlistActive    = ($currentPage === 'wishlist.php');
$isBagActive         = in_array($currentPage, ['cart.php', 'checkout.php'], true);

$accountHref  = $customer ? 'account.php' : 'login.php';
$accountTitle = $customer ? 'My Account' : 'Sign In / Account';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="google-site-verification" content="<?= e($googleVerifyToken) ?>" />
  <title><?= e($resolvedTitle) ?></title>
  <meta name="description" content="<?= e($resolvedDesc) ?>">
  <meta name="robots" content="<?= e($robotsMeta) ?>">
  <?php if ($isIndexablePage): ?>
  <link rel="canonical" href="<?= e($canonicalUrl) ?>">
  <?php endif; ?>
  <meta name="theme-color" content="#4A0E1B">
  <meta property="og:type" content="<?= e($resolvedOgType) ?>">
  <meta property="og:site_name" content="<?= e($brand['name']) ?>">
  <meta property="og:locale" content="en_IN">
  <meta property="og:title" content="<?= e($resolvedTitle) ?>">
  <meta property="og:description" content="<?= e($resolvedDesc) ?>">
  <meta property="og:url" content="<?= e($canonicalUrl) ?>">
  <meta property="og:image" content="<?= e($resolvedOgImage) ?>">
  <meta property="og:image:alt" content="<?= e($pageOgImageAlt ?? ($brand['name'] . ' — ' . $brand['descriptor'])) ?>">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= e($resolvedTitle) ?>">
  <meta name="twitter:description" content="<?= e($resolvedDesc) ?>">
  <meta name="twitter:image" content="<?= e($resolvedOgImage) ?>">
  <link rel="icon" href="<?= e(buildAbsoluteUrl('favicon.ico')) ?>" sizes="48x48">
  <link rel="icon" type="image/png" sizes="48x48" href="<?= e(buildAbsoluteUrl('assets/favicon-48.png')) ?>">
  <link rel="icon" type="image/png" sizes="96x96" href="<?= e(buildAbsoluteUrl('assets/favicon-96.png')) ?>">
  <link rel="icon" type="image/png" sizes="192x192" href="<?= e(buildAbsoluteUrl('assets/favicon-192.png')) ?>">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= e(buildAbsoluteUrl('assets/apple-touch-icon.png')) ?>">
  <link rel="icon" type="image/svg+xml" href="<?= e(buildAbsoluteUrl('assets/logo.svg')) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=29">
  <link rel="stylesheet" href="assets/css/responsive.css?v=29">
  <link rel="stylesheet" href="assets/css/navbar-heritage.css?v=29">
  <?php if (!empty($pageSchemaGraph) && is_array($pageSchemaGraph)): ?>
  <script type="application/ld+json"><?= encodeJsonLdGraph($pageSchemaGraph) ?></script>
  <?php endif; ?>
</head>
<body class="rh-has-bottom-nav">

<header class="site-header rh-header" id="siteHeader">
  <!-- A. Heritage Announcement Bar -->
  <div class="rh-announcement-bar" role="region" aria-label="Heritage and showroom details">
    <div class="container rh-announcement-inner">
      <div class="rh-announce-left">
        <span class="rh-announce-item rh-announce-primary">
          <svg class="rh-ico rh-ico-gold" width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <path d="M3 18h18v2H3v-2zm0-2L2 7l5.5 4L12 4l4.5 7L22 7l-1 9H3z"/>
          </svg>
          <span>Royal Jewellery House</span>
        </span>
        <span class="rh-announce-sep rh-hide-sm" aria-hidden="true"></span>
        <span class="rh-announce-item rh-hide-sm">
          <svg class="rh-ico rh-ico-gold" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
            <path d="m9 12 2 2 4-4"/>
          </svg>
          <span>Trusted Since Generations</span>
        </span>
      </div>

      <?php if ($navPhoneDisplay !== '' || $navLocationShort !== ''): ?>
      <div class="rh-announce-right">
        <?php if ($navPhoneDisplay !== ''): ?>
          <a href="<?= e($navPhoneHref) ?>" class="rh-announce-item rh-announce-link rh-announce-phone" aria-label="Call showroom <?= e($navPhoneDisplay) ?>">
            <svg class="rh-ico rh-ico-gold" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
              <path d="M6.62 10.79a15.05 15.05 0 0 0 6.59 6.59l2.2-2.2a1 1 0 0 1 1.01-.24c1.12.37 2.33.57 3.58.57a1 1 0 0 1 1 1V20a1 1 0 0 1-1 1C10.61 21 3 13.39 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.46.57 3.58a1 1 0 0 1-.25 1.01l-2.2 2.2z"/>
            </svg>
            <span class="tabular"><?= e($navPhoneDisplay) ?></span>
          </a>
        <?php endif; ?>
        <?php if ($navPhoneDisplay !== '' && $navLocationShort !== ''): ?>
          <span class="rh-announce-sep rh-announce-loc-sep" aria-hidden="true"></span>
        <?php endif; ?>
        <?php if ($navLocationShort !== ''): ?>
          <a href="ahmedabad-jewellers.php" class="rh-announce-item rh-announce-link rh-announce-location" title="<?= e($navLocationFull) ?>">
            <svg class="rh-ico rh-ico-gold" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
              <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5a2.5 2.5 0 1 1 0-5 2.5 2.5 0 0 1 0 5z"/>
            </svg>
            <span><?= e($navLocationShort) ?></span>
          </a>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- B. Main Brand Header (Warm Ivory & Royal Gold) -->
  <div class="rh-brand-row">
    <div class="container rh-brand-inner">
      <div class="rh-brand-wrap">
        <a href="index.php" class="brand-lockup rh-brand-lockup" aria-label="<?= e($brand['name'] . ' — ' . $brand['descriptor']) ?>">
          <span class="rh-logo-emblem" aria-hidden="true">
            <img src="assets/logo.svg" alt="" class="rh-logo-img" width="52" height="52" decoding="async">
          </span>
          <span class="rh-brand-text">
            <span class="brand-wordmark rh-brand-wordmark"><?= e($brand['name']) ?></span>
            <span class="rh-brand-subline">
              <span class="rh-gold-rule" aria-hidden="true"></span>
              <span class="brand-descriptor rh-brand-descriptor"><?= e($brand['descriptor']) ?></span>
              <span class="rh-gold-rule" aria-hidden="true"></span>
            </span>
          </span>
        </a>
      </div>

      <!-- Mobile / Tablet Control Strip (Hamburger left + Quick Icons right on mobile) -->
      <div class="rh-controls-cluster">
        <button type="button" id="mobileMenuBtn" class="mobile-toggle rh-menu-btn" aria-label="Open navigation menu" aria-expanded="false" aria-controls="mobileNavDrawer">
          <span class="hamburger-lines" aria-hidden="true">
            <span></span>
            <span></span>
            <span></span>
          </span>
          <span class="mobile-toggle-label">Menu</span>
        </button>

        <form action="search.php" method="get" class="header-search-form rh-search-form" role="search" aria-label="Search jewellery catalogue">
          <input type="search" name="q" value="<?= e($headerSearchQuery) ?>" placeholder="Search jewellery, designs..." class="header-search-input rh-search-input" aria-label="Search jewellery, designs" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false">
          <button type="submit" class="header-search-submit rh-search-btn" aria-label="Submit search" title="Search">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="11" cy="11" r="7"></circle>
              <line x1="20" y1="20" x2="16.2" y2="16.2"></line>
            </svg>
          </button>
        </form>

        <div class="header-actions rh-actions" role="group" aria-label="Account, wishlist and shopping bag">
          <a href="<?= e($accountHref) ?>" class="rh-action-item <?= $isAccountActive ? 'active' : '' ?>" title="<?= e($accountTitle) ?>" aria-label="<?= e($accountTitle) ?>">
            <span class="rh-action-icon" aria-hidden="true">
              <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                <circle cx="12" cy="7" r="4"/>
              </svg>
            </span>
            <span class="rh-action-label">Account</span>
          </a>

          <span class="rh-action-sep" aria-hidden="true"></span>

          <a href="wishlist.php" class="rh-action-item <?= $isWishlistActive ? 'active' : '' ?>" title="Wishlist" aria-label="Wishlist">
            <span class="rh-action-icon" aria-hidden="true">
              <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
              </svg>
            </span>
            <span class="rh-action-label">Wishlist</span>
          </a>

          <span class="rh-action-sep" aria-hidden="true"></span>

          <a href="cart.php" class="rh-action-item header-bag-btn rh-bag-action <?= $isBagActive ? 'active' : '' ?>" aria-label="Shopping Bag with <?= (int) $cartCount ?> items" title="Shopping Bag">
            <span class="rh-action-icon rh-bag-icon-wrap" aria-hidden="true">
              <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/>
                <line x1="3" y1="6" x2="21" y2="6"/>
                <path d="M16 10a4 4 0 0 1-8 0"/>
              </svg>
              <span class="rh-bag-mobile-badge tabular" aria-hidden="true"><?= (int) $cartCount ?></span>
            </span>
            <span class="rh-action-label">Bag (<span class="tabular"><?= (int) $cartCount ?></span>)</span>
          </a>
        </div>
      </div>
    </div>
  </div>

  <!-- C. Distinctive Royal Burgundy Navigation Strip (Desktop & Landscape Tablet) -->
  <div class="rh-nav-band">
    <div class="container rh-nav-shell-wrap">
      <nav class="primary-nav rh-nav-ribbon" aria-label="Main Navigation">
        <ul class="rh-nav-list">
          <li class="rh-nav-item">
            <a href="index.php" class="rh-nav-link <?= $isHomeActive ? 'active' : '' ?>" <?= $isHomeActive ? 'aria-current="page"' : '' ?>>
              <svg class="rh-nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M12 3 3 10.5V21h6.5v-6h5v6H21V10.5L12 3z"/>
              </svg>
              <span>Home</span>
            </a>
          </li>

          <li class="rh-nav-sep" aria-hidden="true"></li>

          <li class="rh-nav-item rh-has-dropdown" data-rh-dropdown>
            <div class="rh-nav-split <?= $isRealGoldActive ? 'active' : '' ?>">
              <a href="shop.php?department=original_gold" class="rh-nav-link <?= $isRealGoldActive ? 'active' : '' ?>" <?= $isRealGoldActive ? 'aria-current="page"' : '' ?>>
                <svg class="rh-nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M6 3h12l4 6-10 13L2 9l4-6z"/>
                  <path d="M2 9h20"/>
                  <path d="m12 22 4-13-4-6-4 6 4 13z"/>
                </svg>
                <span>Real Gold</span>
              </a>
              <?php if (!empty($navRealGoldCats)): ?>
              <button type="button" class="rh-dropdown-toggle" aria-expanded="false" aria-haspopup="true" aria-label="Browse Real Gold categories" data-rh-dropdown-btn>
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <polyline points="6 9 12 15 18 9"/>
                </svg>
              </button>
              <?php endif; ?>
            </div>
            <?php if (!empty($navRealGoldCats)): ?>
            <div class="rh-dropdown-menu" role="menu" aria-label="Real Gold Jewellery categories">
              <div class="rh-dropdown-head">
                <span class="rh-dropdown-kicker">Made to Order · Price on Request</span>
                <a href="shop.php?department=original_gold" class="rh-dropdown-all" role="menuitem">View All Real Gold &rarr;</a>
              </div>
              <div class="rh-dropdown-grid">
                <?php foreach ($navRealGoldCats as $rc): ?>
                  <a href="category.php?slug=<?= urlencode((string) $rc['slug']) ?>" class="rh-dropdown-link" role="menuitem"><?= e((string) $rc['name']) ?></a>
                <?php endforeach; ?>
              </div>
            </div>
            <?php endif; ?>
          </li>

          <li class="rh-nav-sep" aria-hidden="true"></li>

          <li class="rh-nav-item rh-has-dropdown" data-rh-dropdown>
            <div class="rh-nav-split <?= $isImitationActive ? 'active' : '' ?>">
              <a href="shop.php?department=imitation_gold" class="rh-nav-link <?= $isImitationActive ? 'active' : '' ?>" <?= $isImitationActive ? 'aria-current="page"' : '' ?>>
                <svg class="rh-nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                  <path d="M4 18h16v2H4v-2zm0-2L2.5 8l5 3.5L12 5l4.5 6.5 5-3.5L20 16H4z"/>
                </svg>
                <span>Imitation Jewellery</span>
              </a>
              <?php if (!empty($navImitationCats)): ?>
              <button type="button" class="rh-dropdown-toggle" aria-expanded="false" aria-haspopup="true" aria-label="Browse Imitation Jewellery categories" data-rh-dropdown-btn>
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <polyline points="6 9 12 15 18 9"/>
                </svg>
              </button>
              <?php endif; ?>
            </div>
            <?php if (!empty($navImitationCats)): ?>
            <div class="rh-dropdown-menu" role="menu" aria-label="Imitation Jewellery categories">
              <div class="rh-dropdown-head">
                <span class="rh-dropdown-kicker">Online Store · Transparent Pricing</span>
                <a href="shop.php?department=imitation_gold" class="rh-dropdown-all" role="menuitem">Shop All Imitation &rarr;</a>
              </div>
              <div class="rh-dropdown-grid">
                <?php foreach ($navImitationCats as $ic): ?>
                  <a href="category.php?slug=<?= urlencode((string) $ic['slug']) ?>" class="rh-dropdown-link" role="menuitem"><?= e((string) $ic['name']) ?></a>
                <?php endforeach; ?>
              </div>
            </div>
            <?php endif; ?>
          </li>

          <li class="rh-nav-sep" aria-hidden="true"></li>

          <li class="rh-nav-item rh-has-dropdown" data-rh-dropdown>
            <div class="rh-nav-split <?= $isCollectionsActive ? 'active' : '' ?>">
              <a href="shop.php" class="rh-nav-link <?= $isCollectionsActive ? 'active' : '' ?>" <?= $isCollectionsActive ? 'aria-current="page"' : '' ?>>
                <svg class="rh-nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <circle cx="12" cy="12" r="2.6"/>
                  <path d="M12 2.5c1.8 2.2 1.8 4.8 0 6.8-1.8-2-1.8-4.6 0-6.8z"/>
                  <path d="M12 21.5c1.8-2.2 1.8-4.8 0-6.8-1.8 2-1.8 4.6 0 6.8z"/>
                  <path d="M2.5 12c2.2-1.8 4.8-1.8 6.8 0-2 1.8-4.6 1.8-6.8 0z"/>
                  <path d="M21.5 12c-2.2-1.8-4.8-1.8-6.8 0 2 1.8 4.6 1.8 6.8 0z"/>
                </svg>
                <span>Collections</span>
              </a>
              <button type="button" class="rh-dropdown-toggle" aria-expanded="false" aria-haspopup="true" aria-label="Browse jewellery collections" data-rh-dropdown-btn>
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <polyline points="6 9 12 15 18 9"/>
                </svg>
              </button>
            </div>
            <div class="rh-dropdown-menu" role="menu" aria-label="Curated jewellery collections">
              <div class="rh-dropdown-head">
                <span class="rh-dropdown-kicker">Curated Occasions</span>
                <a href="shop.php" class="rh-dropdown-all" role="menuitem">All Creations &rarr;</a>
              </div>
              <div class="rh-dropdown-grid">
                <?php foreach ($navCollections as $col): ?>
                  <a href="shop.php?collection=<?= urlencode($col['slug']) ?>" class="rh-dropdown-link <?= ($currentPage === 'shop.php' && $currentCollection === $col['slug']) ? 'is-current' : '' ?>" role="menuitem"><?= e($col['label']) ?></a>
                <?php endforeach; ?>
              </div>
            </div>
          </li>

          <li class="rh-nav-sep" aria-hidden="true"></li>

          <li class="rh-nav-item">
            <a href="showroom.php" class="rh-nav-link <?= $isShowroomActive ? 'active' : '' ?>" <?= $isShowroomActive ? 'aria-current="page"' : '' ?>>
              <svg class="rh-nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="9"/>
                <ellipse cx="12" cy="12" rx="4.2" ry="9"/>
                <line x1="3" y1="12" x2="21" y2="12"/>
              </svg>
              <span>Showroom</span>
            </a>
          </li>

          <li class="rh-nav-sep" aria-hidden="true"></li>

          <li class="rh-nav-item">
            <a href="about.php" class="rh-nav-link <?= $isAboutActive ? 'active' : '' ?>" <?= $isAboutActive ? 'aria-current="page"' : '' ?>>
              <svg class="rh-nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="9"/>
                <line x1="12" y1="16" x2="12" y2="12"/>
                <line x1="12" y1="8" x2="12.01" y2="8"/>
              </svg>
              <span>About</span>
            </a>
          </li>

          <li class="rh-nav-sep" aria-hidden="true"></li>

          <li class="rh-nav-item">
            <a href="contact.php" class="rh-nav-link <?= $isContactActive ? 'active' : '' ?>" <?= $isContactActive ? 'aria-current="page"' : '' ?>>
              <svg class="rh-nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="5" width="18" height="14" rx="2"/>
                <polyline points="3 7 12 13 21 7"/>
              </svg>
              <span>Contact</span>
            </a>
          </li>
        </ul>

        <!-- Sculpted Curved Gold Heritage CTA (links to real existing Ahmedabad Ratanpole Heritage page) -->
        <a href="ahmedabad-jewellers.php" class="rh-heritage-cta <?= $isHeritageActive ? 'active' : '' ?>" <?= $isHeritageActive ? 'aria-current="page"' : '' ?> title="Explore our Ratanpole, Ahmedabad heritage">
          <svg class="rh-heritage-ico" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M3 21h18"/>
            <path d="M5 21V11"/>
            <path d="M9 21V11"/>
            <path d="M15 21V11"/>
            <path d="M19 21V11"/>
            <path d="M4 11h16"/>
            <path d="M6 11c0-3.5 2.7-6 6-7.5 3.3 1.5 6 4 6 7.5"/>
            <path d="M12 2v1.5"/>
          </svg>
          <span class="rh-heritage-copy">
            <small>Our</small>
            <strong>Heritage</strong>
          </span>
          <svg class="rh-heritage-arrow" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <line x1="5" y1="12" x2="19" y2="12"/>
            <polyline points="12 5 19 12 12 19"/>
          </svg>
        </a>
      </nav>
    </div>
  </div>
</header>

<!-- Accessible Mobile & Tablet Navigation Drawer -->
<div id="mobileNavBackdrop" class="mobile-nav-backdrop rh-drawer-backdrop" aria-hidden="true"></div>
<nav id="mobileNavDrawer" class="mobile-drawer rh-drawer" aria-label="Mobile Navigation" aria-hidden="true">
  <div class="rh-drawer-header">
    <div class="rh-drawer-brand">
      <img src="assets/logo.svg" alt="" width="34" height="34" class="rh-drawer-logo" decoding="async">
      <div>
        <div class="rh-drawer-title"><?= e($brand['name']) ?></div>
        <div class="rh-drawer-sub"><?= e($brand['descriptor']) ?></div>
      </div>
    </div>
    <button type="button" class="rh-drawer-close" id="rhDrawerCloseBtn" aria-label="Close navigation menu">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <line x1="18" y1="6" x2="6" y2="18"/>
        <line x1="6" y1="6" x2="18" y2="18"/>
      </svg>
    </button>
  </div>

  <div class="mobile-drawer-inner rh-drawer-inner">
    <form action="search.php" method="get" class="mobile-drawer-search rh-drawer-search" role="search" aria-label="Search jewellery">
      <input type="search" name="q" value="<?= e($headerSearchQuery) ?>" placeholder="Search jewellery, designs, SKU..." class="form-control" aria-label="Search jewellery" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false">
      <button type="submit" class="btn-primary rh-drawer-search-btn">Search</button>
    </form>

    <div class="mobile-drawer-quick">
      <?php if ($customer): ?>
        <a href="account.php" class="mobile-quick-btn is-primary">My Account</a>
        <a href="orders.php" class="mobile-quick-btn">Orders</a>
      <?php else: ?>
        <a href="login.php" class="mobile-quick-btn is-primary">Sign In</a>
        <a href="wishlist.php" class="mobile-quick-btn">Wishlist</a>
      <?php endif; ?>
    </div>

    <div class="mobile-drawer-group">
      <div class="mobile-drawer-label">Jewellery Divisions</div>
      <a href="index.php" class="<?= $isHomeActive ? 'active' : '' ?>">
        <span>Home</span>
      </a>

      <div class="rh-drawer-accordion">
        <div class="rh-drawer-acc-row">
          <a href="shop.php?department=original_gold" class="<?= $isRealGoldActive ? 'active' : '' ?>">
            <span>Real Gold Jewellery</span>
            <small>Made to Order</small>
          </a>
          <?php if (!empty($navRealGoldCats)): ?>
          <button type="button" class="rh-drawer-acc-btn" aria-expanded="false" aria-label="Expand Real Gold categories" data-rh-acc-btn>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <polyline points="6 9 12 15 18 9"/>
            </svg>
          </button>
          <?php endif; ?>
        </div>
        <?php if (!empty($navRealGoldCats)): ?>
        <div class="rh-drawer-acc-panel" hidden>
          <?php foreach ($navRealGoldCats as $rc): ?>
            <a href="category.php?slug=<?= urlencode((string) $rc['slug']) ?>" class="rh-drawer-sublink"><?= e((string) $rc['name']) ?></a>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <div class="rh-drawer-accordion">
        <div class="rh-drawer-acc-row">
          <a href="shop.php?department=imitation_gold" class="<?= $isImitationActive ? 'active' : '' ?>">
            <span>Imitation Jewellery</span>
            <small>Online Store</small>
          </a>
          <?php if (!empty($navImitationCats)): ?>
          <button type="button" class="rh-drawer-acc-btn" aria-expanded="false" aria-label="Expand Imitation Jewellery categories" data-rh-acc-btn>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <polyline points="6 9 12 15 18 9"/>
            </svg>
          </button>
          <?php endif; ?>
        </div>
        <?php if (!empty($navImitationCats)): ?>
        <div class="rh-drawer-acc-panel" hidden>
          <?php foreach ($navImitationCats as $ic): ?>
            <a href="category.php?slug=<?= urlencode((string) $ic['slug']) ?>" class="rh-drawer-sublink"><?= e((string) $ic['name']) ?></a>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <div class="rh-drawer-accordion">
        <div class="rh-drawer-acc-row">
          <a href="shop.php" class="<?= $isCollectionsActive ? 'active' : '' ?>">
            <span>Collections</span>
            <small>All Creations</small>
          </a>
          <button type="button" class="rh-drawer-acc-btn" aria-expanded="false" aria-label="Expand curated collections" data-rh-acc-btn>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <polyline points="6 9 12 15 18 9"/>
            </svg>
          </button>
        </div>
        <div class="rh-drawer-acc-panel" hidden>
          <?php foreach ($navCollections as $col): ?>
            <a href="shop.php?collection=<?= urlencode($col['slug']) ?>" class="rh-drawer-sublink"><?= e($col['label']) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
      <a href="showroom.php" class="<?= $isShowroomActive ? 'active' : '' ?>">
        <span>360&deg; Virtual Showroom</span>
        <small>Walk-Through</small>
      </a>
    </div>

    <div class="mobile-drawer-group">
      <div class="mobile-drawer-label">Shopping &amp; Account</div>
      <a href="search.php" class="<?= $currentPage === 'search.php' ? 'active' : '' ?>">Search Jewellery</a>
      <a href="wishlist.php" class="<?= $isWishlistActive ? 'active' : '' ?>">Wishlist</a>
      <a href="cart.php" class="<?= $isBagActive ? 'active' : '' ?>">
        <span>Shopping Bag</span>
        <span class="mobile-drawer-badge tabular"><?= (int) $cartCount ?></span>
      </a>
      <?php if ($customer): ?>
        <a href="account.php" class="<?= $currentPage === 'account.php' ? 'active' : '' ?>">Customer Account</a>
        <a href="orders.php" class="<?= $currentPage === 'orders.php' ? 'active' : '' ?>">Order History</a>
      <?php endif; ?>
    </div>

    <div class="mobile-drawer-group">
      <div class="mobile-drawer-label">House of <?= e($brand['name']) ?></div>
      <a href="ahmedabad-jewellers.php" class="<?= $isHeritageActive ? 'active' : '' ?>">
        <span>Our Heritage</span>
        <small>Ratanpole</small>
      </a>
      <a href="about.php" class="<?= $isAboutActive ? 'active' : '' ?>">About <?= e($brand['name']) ?></a>
      <a href="contact.php" class="<?= $isContactActive ? 'active' : '' ?>">Contact Our Jewellery Team</a>
    </div>

    <?php if ($navPhoneDisplay !== '' || $navLocationShort !== ''): ?>
    <div class="rh-drawer-contact">
      <?php if ($navPhoneDisplay !== ''): ?>
        <a href="<?= e($navPhoneHref) ?>" class="rh-drawer-contact-line">
          <strong>Showroom:</strong> <span class="tabular"><?= e($navPhoneDisplay) ?></span>
        </a>
      <?php endif; ?>
      <?php if ($navLocationShort !== ''): ?>
        <div class="rh-drawer-contact-line"><?= e($navLocationShort) ?></div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</nav>

<!-- Mobile Fixed Bottom Royal Burgundy Navigation Bar (< 768px) -->
<nav class="rh-bottom-nav" aria-label="Mobile Quick Navigation">
  <a href="index.php" class="rh-bottom-item <?= $isHomeActive ? 'active' : '' ?>" <?= $isHomeActive ? 'aria-current="page"' : '' ?>>
    <svg class="rh-bottom-ico" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5.5v-6h-5v6H4a1 1 0 0 1-1-1v-9.5z"/>
    </svg>
    <span>Home</span>
  </a>

  <a href="shop.php?department=original_gold" class="rh-bottom-item <?= $isRealGoldActive ? 'active' : '' ?>" <?= $isRealGoldActive ? 'aria-current="page"' : '' ?>>
    <svg class="rh-bottom-ico" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M6 3h12l4 6-10 13L2 9l4-6z"/>
      <path d="M2 9h20"/>
    </svg>
    <span>Gold</span>
  </a>

  <a href="shop.php?department=imitation_gold" class="rh-bottom-item <?= $isImitationActive ? 'active' : '' ?>" <?= $isImitationActive ? 'aria-current="page"' : '' ?>>
    <svg class="rh-bottom-ico" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M3 18h18"/>
      <path d="M4 15 2.5 7.5l5 3.5L12 4.5 16.5 11l5-3.5L20 15H4z"/>
    </svg>
    <span>Imitation</span>
  </a>

  <a href="shop.php" class="rh-bottom-item <?= $isCollectionsActive ? 'active' : '' ?>" <?= $isCollectionsActive ? 'aria-current="page"' : '' ?>>
    <svg class="rh-bottom-ico" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <circle cx="12" cy="12" r="2.6"/>
      <path d="M12 2.5c1.8 2.2 1.8 4.8 0 6.8-1.8-2-1.8-4.6 0-6.8z"/>
      <path d="M12 21.5c1.8-2.2 1.8-4.8 0-6.8-1.8 2-1.8 4.6 0 6.8z"/>
      <path d="M2.5 12c2.2-1.8 4.8-1.8 6.8 0-2 1.8-4.6 1.8-6.8 0z"/>
      <path d="M21.5 12c-2.2-1.8-4.8-1.8-6.8 0 2 1.8 4.6 1.8 6.8 0z"/>
    </svg>
    <span>Collections</span>
  </a>

  <a href="<?= e($accountHref) ?>" class="rh-bottom-item <?= $isAccountActive ? 'active' : '' ?>" <?= $isAccountActive ? 'aria-current="page"' : '' ?>>
    <svg class="rh-bottom-ico" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
      <circle cx="12" cy="7" r="4"/>
    </svg>
    <span>Account</span>
  </a>

  <a href="cart.php" class="rh-bottom-item header-bag-btn <?= $isBagActive ? 'active' : '' ?>" <?= $isBagActive ? 'aria-current="page"' : '' ?> aria-label="Shopping Bag with <?= (int) $cartCount ?> items">
    <span class="rh-bottom-bag-wrap">
      <svg class="rh-bottom-ico" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/>
        <line x1="3" y1="6" x2="21" y2="6"/>
        <path d="M16 10a4 4 0 0 1-8 0"/>
      </svg>
      <span class="rh-bottom-badge tabular"><?= (int) $cartCount ?></span>
    </span>
    <span>Bag</span>
  </a>
</nav>

<?php if ($flash): ?>
  <div class="container" style="margin-top:18px;">
    <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
  </div>
<?php endif; ?>
