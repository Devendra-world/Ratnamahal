<?php
/**
 * Admin Layout Header (Call AFTER admin-auth.php and AFTER POST/Redirect handlers)
 */
if (!isset($admin) || !is_array($admin)) {
    require_once __DIR__ . '/admin-auth.php';
}
$flash = getFlash();
$cur   = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($adminTitle ?? 'Atelier Admin — RatnaMahal') ?></title>
  <meta name="robots" content="noindex, nofollow, noarchive">
  <link rel="icon" href="../favicon.ico" sizes="48x48">
  <link rel="icon" type="image/png" sizes="48x48" href="../assets/favicon-48.png">
  <link rel="icon" type="image/svg+xml" href="../assets/logo.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin.css?v=24">
</head>
<body class="admin-body">
<div id="adminSidebarBackdrop" class="admin-sidebar-backdrop" aria-hidden="true"></div>
<div class="admin-shell">
  <aside id="adminSidebar" class="admin-sidebar" aria-label="Admin Navigation">
    <div class="admin-brand-row">
      <a href="index.php" class="admin-brand">
        RatnaMahal
        <span class="admin-brand-sub">Atelier Console</span>
      </a>
      <button type="button" id="adminSidebarCloseBtn" class="admin-sidebar-close" aria-label="Close navigation">&times;</button>
    </div>

    <div class="admin-nav-section-label">Catalogue &amp; Stock</div>
    <a href="index.php" class="admin-nav-link <?= $cur === 'index.php' ? 'active' : '' ?>">Overview</a>
    <a href="products.php" class="admin-nav-link <?= in_array($cur, ['products.php','add-product.php','edit-product.php'], true) ? 'active' : '' ?>">Products</a>
    <?php if (in_array($admin['role'] ?? '', ['super_admin', 'manager'], true)): ?>
      <a href="inventory.php" class="admin-nav-link <?= $cur === 'inventory.php' ? 'active' : '' ?>">Inventory &amp; Stock</a>
    <?php endif; ?>
    <a href="bulk-design-studio.php" class="admin-nav-link <?= $cur === 'bulk-design-studio.php' ? 'active' : '' ?>">Bulk Design Studio</a>
    <a href="categories.php" class="admin-nav-link <?= $cur === 'categories.php' ? 'active' : '' ?>">Categories</a>

    <div class="admin-nav-section-label">Orders &amp; Clients</div>
    <a href="orders.php" class="admin-nav-link <?= in_array($cur, ['orders.php','order-detail.php'], true) ? 'active' : '' ?>">Orders &amp; Payments</a>
    <a href="enquiries.php" class="admin-nav-link <?= $cur === 'enquiries.php' ? 'active' : '' ?>">Gold Enquiries</a>
    <a href="customers.php" class="admin-nav-link <?= $cur === 'customers.php' ? 'active' : '' ?>">Customers</a>
    <a href="reviews.php" class="admin-nav-link <?= $cur === 'reviews.php' ? 'active' : '' ?>">Reviews &amp; Messages</a>

    <div class="admin-nav-section-label">Store &amp; Controls</div>
    <a href="gold-rates.php" class="admin-nav-link <?= $cur === 'gold-rates.php' ? 'active' : '' ?>">Gold Rates (Internal)</a>
    <a href="coupons.php" class="admin-nav-link <?= $cur === 'coupons.php' ? 'active' : '' ?>">Coupons</a>
    <a href="promotional-banners.php" class="admin-nav-link <?= $cur === 'promotional-banners.php' ? 'active' : '' ?>">Promotional Banners</a>
    <a href="banners.php" class="admin-nav-link <?= $cur === 'banners.php' ? 'active' : '' ?>">Homepage &amp; CMS</a>
    <a href="reports.php" class="admin-nav-link <?= $cur === 'reports.php' ? 'active' : '' ?>">Sales Reports</a>
    <?php if (($admin['role'] ?? '') === 'super_admin'): ?>
      <a href="settings.php" class="admin-nav-link <?= $cur === 'settings.php' ? 'active' : '' ?>">Site Settings</a>
    <?php endif; ?>
    <a href="activity-logs.php" class="admin-nav-link <?= $cur === 'activity-logs.php' ? 'active' : '' ?>">Activity Logs</a>

    <div class="admin-sidebar-footer">
      <a href="../index.php" class="admin-nav-link">View Storefront &rarr;</a>
    </div>
  </aside>

  <div class="admin-main">
    <header class="admin-topbar">
      <div class="admin-topbar-left">
        <button type="button" id="adminMenuToggleBtn" class="admin-menu-toggle" aria-label="Open navigation menu" aria-expanded="false" aria-controls="adminSidebar">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" aria-hidden="true">
            <line x1="3" y1="6" x2="21" y2="6"></line>
            <line x1="3" y1="12" x2="21" y2="12"></line>
            <line x1="3" y1="18" x2="21" y2="18"></line>
          </svg>
          <span>Menu</span>
        </button>
        <div class="admin-topbar-title"><?= e($adminTitle ?? 'Atelier Console') ?></div>
      </div>
      <div class="admin-topbar-right">
        <span class="admin-user-meta" style="font-size:13px; color:#6C5D57;"><?= e($admin['full_name']) ?> (<?= e($admin['role']) ?>)</span>
        <form action="logout.php" method="post" style="margin:0;">
          <?= csrfField() ?>
          <button type="submit" class="btn-adm btn-adm-outline">Sign Out</button>
        </form>
      </div>
    </header>
    <main class="admin-content">
      <?php if ($flash): ?>
        <div role="status" style="padding:12px 16px; border-radius:6px; margin-bottom:18px; background:<?= $flash['type'] === 'error' ? '#FEF2F2' : ($flash['type'] === 'warning' ? '#FFFBEB' : '#ECFDF5') ?>; color:<?= $flash['type'] === 'error' ? '#991B1B' : ($flash['type'] === 'warning' ? '#92400E' : '#065F46') ?>; border:1px solid <?= $flash['type'] === 'error' ? '#FECACA' : ($flash['type'] === 'warning' ? '#FDE68A' : '#A7F3D0') ?>;">
          <?= e($flash['message']) ?>
        </div>
      <?php endif; ?>
