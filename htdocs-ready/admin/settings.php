<?php
// Authenticate any active admin first so non-super-admin roles receive a clear,
// helpful HTTP 403 explanation while strictly denying all reads/writes to Site Settings.
$requiredRoles = ['super_admin', 'manager', 'editor'];
require_once __DIR__ . '/includes/admin-auth.php';

if (($admin['role'] ?? '') !== 'super_admin') {
    http_response_code(403);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        renderFriendlyErrorPage(
            403,
            'Super Admin Access Required',
            'Site Settings are restricted to Super Admin accounts. Your current role (' . (string) ($admin['role'] ?? 'staff') . ') cannot modify these settings.',
            'index.php',
            'Back to Dashboard'
        );
    }
    $adminTitle = 'Site Settings — Access Restricted';
    include __DIR__ . '/includes/admin-header.php';
    ?>
    <div class="admin-panel" style="max-width:680px; border-left:4px solid #4A0E1B;">
      <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.12em; color:#8A6D3B; font-weight:700; margin-bottom:6px;">
        HTTP 403 · Permission Notice
      </div>
      <h3 style="margin:0 0 8px; color:#4A0E1B;">Site Settings Are Restricted to Super Admin</h3>
      <p style="margin:0 0 12px; font-size:14px; color:#4A3E39; line-height:1.6;">
        You are currently signed in as <strong><?= e($admin['full_name']) ?></strong> (role: <code><?= e($admin['role']) ?></code>).
        For security, official brand identity, division contacts, and payment credentials can only be viewed or updated by a <strong>Super Admin</strong> account.
      </p>
      <p style="margin:0 0 18px; font-size:13px; color:#6C5D57; line-height:1.5;">
        If you need storefront details or payment settings changed, please contact your Super Admin.
        You can continue managing products and staging designs normally in Bulk Design Studio.
      </p>
      <div style="display:flex; gap:10px; flex-wrap:wrap;">
        <a href="index.php" class="btn-adm btn-adm-primary">Back to Overview</a>
        <a href="bulk-design-studio.php" class="btn-adm btn-adm-outline">Open Bulk Design Studio</a>
      </div>
    </div>
    <?php
    include __DIR__ . '/includes/admin-footer.php';
    exit;
}

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $act = $_POST['act'] ?? '';

    if ($act === 'save_settings') {
        $keys = [
            'brand_name', 'brand_descriptor', 'brand_tagline', 'online_store_notice',
            'brand_story_title', 'brand_story_body',
            'real_gold_division_name', 'real_gold_phone', 'real_gold_location', 'real_gold_description',
            'imitation_division_name', 'imitation_description',
            'imitation_contact_1_name', 'imitation_contact_1_phone',
            'imitation_contact_2_name', 'imitation_contact_2_phone',
            'contact_email', 'contact_phone',
            'show_gold_rates_public', 'free_shipping_threshold', 'standard_shipping_charge',
            'bank_account_name', 'bank_name', 'bank_account_number', 'bank_ifsc', 'upi_id', 'upi_instructions',
            'instagram_url', 'facebook_url', 'youtube_url',
            'site_url', 'google_site_verification', 'low_stock_threshold', 'upi_reservation_expiry_hours'
        ];
        $upsert = $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?');
        foreach ($keys as $k) {
            if ($k === 'show_gold_rates_public') {
                $val = '0';
            } elseif ($k === 'contact_phone') {
                $val = trim((string) ($_POST['real_gold_phone'] ?? $_POST['contact_phone'] ?? '9737988789'));
            } elseif ($k === 'site_url') {
                $rawSiteUrl = trim((string) ($_POST['site_url'] ?? ''));
                if ($rawSiteUrl === '') {
                    $val = '';
                } else {
                    $normalizedUrl = normalizeTrustedCanonicalBaseUrl($rawSiteUrl);
                    $val = $normalizedUrl !== null ? $normalizedUrl : getSetting('site_url', '');
                }
            } elseif ($k === 'google_site_verification') {
                $val = preg_replace('/[^a-zA-Z0-9_\-]/', '', trim((string) ($_POST['google_site_verification'] ?? '')));
            } elseif ($k === 'low_stock_threshold') {
                $val = (string) max(1, min(100, (int) ($_POST['low_stock_threshold'] ?? 3)));
            } elseif ($k === 'upi_reservation_expiry_hours') {
                $val = (string) max(0, min(336, (int) ($_POST['upi_reservation_expiry_hours'] ?? 48)));
            } else {
                $val = trim((string) ($_POST[$k] ?? ''));
            }
            if (in_array($k, ['instagram_url', 'facebook_url', 'youtube_url'], true) && $val !== '' && $val !== '#') {
                $scheme = strtolower((string) parse_url($val, PHP_URL_SCHEME));
                if (!in_array($scheme, ['http', 'https'], true)) {
                    $val = '#';
                }
            }
            $upsert->execute([$k, $val, $val]);
        }
        getSiteSettings(true);
        logAdminAction((int) $admin['id'], 'SETTINGS_UPDATE', 'Updated brand identity, division contacts & payment settings');
        setFlash('success', 'Storefront brand identity and settings saved.');
    } elseif ($act === 'change_admin_pw') {
        $curPw = (string) ($_POST['current_password'] ?? '');
        $newPw = (string) ($_POST['new_password'] ?? '');
        $stmt  = $pdo->prepare('SELECT password_hash FROM admins WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $admin['id']]);
        $strong = strlen($newPw) >= 10
            && preg_match('/[A-Z]/', $newPw)
            && preg_match('/[a-z]/', $newPw)
            && preg_match('/\d/', $newPw);
        if (password_verify($curPw, (string) $stmt->fetchColumn()) && $strong) {
            $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([password_hash($newPw, PASSWORD_DEFAULT), (int) $admin['id']]);
            session_regenerate_id(true);
            logAdminAction((int) $admin['id'], 'ADMIN_PW_CHANGE', 'Updated admin password');
            setFlash('success', 'Admin password updated.');
        } else {
            setFlash('error', 'Current password incorrect or new password does not meet complexity requirements (10+ characters with uppercase, lowercase, and numbers).');
        }
    }
    header('Location: settings.php');
    exit;
}

$brand = getBrandIdentity();
$adminTitle = 'Site Settings & Brand Identity';
include __DIR__ . '/includes/admin-header.php';
?>
<div class="admin-panel">
  <h3 style="margin:0 0 6px;">Official Brand Identity, Division Contacts &amp; Store Settings</h3>
  <p style="margin:0 0 18px; font-size:13px; color:#6C5D57;">
    Changes saved here automatically update the header, homepage, About page, Contact page, product enquiry cards, footer, and WhatsApp links across the online store.
  </p>
  <form method="post" class="form-grid-2">
    <?= csrfField() ?>
    <input type="hidden" name="act" value="save_settings">

    <div style="grid-column:1 / -1; padding-top:4px; border-bottom:1px solid #ECE3D6; font-weight:700; color:#4A0E1B;">1. Official Brand Identity</div>
    <div><label>Brand Name</label><input type="text" name="brand_name" value="<?= e($brand['name']) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Brand Descriptor</label><input type="text" name="brand_descriptor" value="<?= e($brand['descriptor']) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Primary Tagline</label><input type="text" name="brand_tagline" value="<?= e($brand['tagline']) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Contact Email (Optional)</label><input type="email" name="contact_email" value="<?= e($brand['contact_email']) ?>" placeholder="Optional official email" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div style="grid-column:1 / -1;"><label>Online Store Notice</label><input type="text" name="online_store_notice" value="<?= e($brand['online_store_notice']) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Brand Story Heading</label><input type="text" name="brand_story_title" value="<?= e($brand['story_title']) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div style="grid-column:1 / -1;"><label>Brand Story Description</label><textarea name="brand_story_body" rows="2" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"><?= e($brand['story_body']) ?></textarea></div>

    <div style="grid-column:1 / -1; padding-top:10px; border-bottom:1px solid #ECE3D6; font-weight:700; color:#4A0E1B;">2. Real Gold Jewellery Division (Made-to-Order)</div>
    <div><label>Division Display Name</label><input type="text" name="real_gold_division_name" value="<?= e($brand['real_gold_title']) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Real Gold Contact &amp; WhatsApp Number</label><input type="text" name="real_gold_phone" value="<?= e($brand['real_gold_phone']) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div style="grid-column:1 / -1;"><label>Real Gold Business / Contact Location (Not a walk-in showroom)</label><input type="text" name="real_gold_location" value="<?= e($brand['real_gold_location']) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div style="grid-column:1 / -1;"><label>Real Gold Customer-Facing Description</label><textarea name="real_gold_description" rows="2" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"><?= e($brand['real_gold_description']) ?></textarea></div>

    <div style="grid-column:1 / -1; padding-top:10px; border-bottom:1px solid #ECE3D6; font-weight:700; color:#4A0E1B;">3. Imitation Jewellery Division (Online Collection)</div>
    <div style="grid-column:1 / -1;"><label>Division Display Name</label><input type="text" name="imitation_division_name" value="<?= e($brand['imitation_title']) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div style="grid-column:1 / -1;"><label>Imitation Customer-Facing Description</label><textarea name="imitation_description" rows="2" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"><?= e($brand['imitation_description']) ?></textarea></div>
    <div><label>Imitation Contact 1 — Name</label><input type="text" name="imitation_contact_1_name" value="<?= e($brand['imitation_contact_1_name']) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Imitation Contact 1 — Phone &amp; WhatsApp</label><input type="text" name="imitation_contact_1_phone" value="<?= e($brand['imitation_contact_1_phone']) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Imitation Contact 2 — Name</label><input type="text" name="imitation_contact_2_name" value="<?= e($brand['imitation_contact_2_name']) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Imitation Contact 2 — Phone &amp; WhatsApp</label><input type="text" name="imitation_contact_2_phone" value="<?= e($brand['imitation_contact_2_phone']) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>

    <div style="grid-column:1 / -1; padding-top:10px; border-bottom:1px solid #ECE3D6; font-weight:700; color:#4A0E1B;">4. Checkout, Bank/UPI &amp; Social Links</div>
    <div><label>Free Shipping Threshold (₹)</label><input type="number" name="free_shipping_threshold" value="<?= e(getSetting('free_shipping_threshold')) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Standard Shipping Fee (₹)</label><input type="number" name="standard_shipping_charge" value="<?= e(getSetting('standard_shipping_charge')) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Bank Account Name</label><input type="text" name="bank_account_name" value="<?= e(getSetting('bank_account_name')) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Bank &amp; Branch</label><input type="text" name="bank_name" value="<?= e(getSetting('bank_name')) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Bank Account Number</label><input type="text" name="bank_account_number" value="<?= e(getSetting('bank_account_number')) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>IFSC Code</label><input type="text" name="bank_ifsc" value="<?= e(getSetting('bank_ifsc')) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Official UPI ID</label><input type="text" name="upi_id" value="<?= e(getSetting('upi_id')) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Instagram URL</label><input type="url" name="instagram_url" value="<?= e(getSetting('instagram_url')) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Facebook URL</label><input type="url" name="facebook_url" value="<?= e(getSetting('facebook_url')) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>YouTube URL</label><input type="url" name="youtube_url" value="<?= e(getSetting('youtube_url')) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div style="display:flex; align-items:center; font-size:12px; color:#6C5D57; background:#FAF7F2; border:1px solid #E5C883; border-radius:6px; padding:8px 10px;">
      Public gold-rate display is disabled under Made-to-Order Gold mode. Use <strong style="margin:0 4px;">Gold Rates (Internal)</strong> for private business calculations.
    </div>
    <div style="grid-column:1 / -1;"><label>Bank / UPI Checkout Instructions</label><textarea name="upi_instructions" rows="2" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"><?= e(getSetting('upi_instructions')) ?></textarea></div>

    <div style="grid-column:1 / -1; padding-top:10px; border-bottom:1px solid #ECE3D6; font-weight:700; color:#4A0E1B;">4b. Technical SEO &amp; Inventory Controls</div>
    <div><label>Production Website URL (Canonical &amp; Sitemap, e.g. https://ratnamahal.site.je)</label><input type="url" name="site_url" value="<?= e(getSetting('site_url', 'https://ratnamahal.site.je')) ?>" placeholder="https://ratnamahal.site.je" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Google Search Console Verification Token</label><input type="text" name="google_site_verification" value="<?= e(getSetting('google_site_verification', 'kwHcjp-1qWgrcmi_4Nq3YrQgwbx9HD4OFp95WRML4E')) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Imitation Low-Stock Alert Threshold (Units)</label><input type="number" min="1" max="100" name="low_stock_threshold" value="<?= e(getSetting('low_stock_threshold', '3')) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><label>Unverified Bank/UPI Stock Reservation Expiry (Hours, 0 = disabled)</label><input type="number" min="0" max="336" name="upi_reservation_expiry_hours" value="<?= e(getSetting('upi_reservation_expiry_hours', '48')) ?>" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:6px;"></div>
    <div><button type="submit" class="btn-adm btn-adm-primary">Save Settings</button></div>
  </form>
</div>

<div class="admin-panel">
  <h3 style="margin:0 0 12px;">Change Admin Password</h3>
  <form method="post" style="display:grid; gap:10px; max-width:400px;">
    <?= csrfField() ?>
    <input type="hidden" name="act" value="change_admin_pw">
    <input type="password" name="current_password" required placeholder="Current Password" style="padding:8px; border:1px solid #ccc; border-radius:6px;">
    <input type="password" name="new_password" minlength="10" required placeholder="New Password (10+ characters)" style="padding:8px; border:1px solid #ccc; border-radius:6px;">
    <div><button type="submit" class="btn-adm btn-adm-outline">Update Password</button></div>
  </form>
</div>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
