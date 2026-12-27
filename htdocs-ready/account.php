<?php
require_once __DIR__ . '/includes/functions.php';
$customer = requireCustomerLogin();
$pdo = getDB();

$newRecoveryCode = $_SESSION['new_recovery_code'] ?? null;
unset($_SESSION['new_recovery_code']);

$addrStmt = $pdo->prepare('SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, id DESC');
$addrStmt->execute([(int) $customer['id']]);
$addresses = $addrStmt->fetchAll();

$editAddrId = isset($_GET['edit_address']) ? (int) $_GET['edit_address'] : 0;
$editingAddr = null;
foreach ($addresses as $a) {
    if ((int) $a['id'] === $editAddrId) {
        $editingAddr = $a;
        break;
    }
}

$pageTitle = 'My Atelier Account — RatnaMahal';
include __DIR__ . '/includes/header.php';
?>
<section class="section" style="padding-top:40px;">
  <div class="container">
    <div class="section-head">
      <div>
        <div class="section-kicker">My Profile</div>
        <h1 class="section-title">Welcome, <?= e($customer['full_name']) ?></h1>
      </div>
      <div style="display:flex; gap:10px; flex-wrap:wrap;">
        <a href="orders.php" class="btn-outline">Order History</a>
        <a href="wishlist.php" class="btn-outline">Wishlist</a>
        <form action="actions/auth-actions.php" method="post" style="margin:0;">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="logout">
          <button type="submit" class="btn-primary">Sign Out</button>
        </form>
      </div>
    </div>

    <?php if ($newRecoveryCode): ?>
      <div class="backup-code-warning-box" role="alert" style="margin-bottom:24px;">
        <div class="backup-code-warning-title">Important: Save Your Account Backup Code</div>
        <p class="backup-code-warning-text">
          This backup code is required to reset your password if you cannot access your account. Save it somewhere safe. You may not be able to view it again.
        </p>
        <div class="backup-code-value-row">
          <span id="accountBackupCodeDisplay" class="backup-code-value tabular"><?= e($newRecoveryCode) ?></span>
          <button type="button" class="btn-outline" data-copy-backup-code="accountBackupCodeDisplay" style="padding:8px 14px; font-size:12px; white-space:nowrap;">Copy Backup Code</button>
        </div>
        <p class="backup-code-privacy-note">
          Keep this backup code strictly private and never share it with anyone.
        </p>
      </div>
    <?php endif; ?>

    <div class="pdp-grid">
      <div style="background:#fff; border:1px solid var(--border-hairline); border-radius:8px; padding:24px;">
        <h3 class="display-font" style="font-size:24px; margin:0 0 14px;">Edit Profile</h3>
        <form action="actions/auth-actions.php" method="post" style="display:grid; gap:12px;">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="update_profile">
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">Full Name</label>
            <input type="text" name="full_name" required value="<?= e($customer['full_name']) ?>" class="form-control">
          </div>
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">Email Address</label>
            <input type="email" disabled value="<?= e($customer['email']) ?>" class="form-control" style="background:#F3ECE1;">
          </div>
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">Mobile Number</label>
            <input type="text" name="phone" required value="<?= e($customer['phone']) ?>" class="form-control">
          </div>
          <button type="submit" class="btn-primary">Save Profile</button>
        </form>

        <h3 class="display-font" style="font-size:24px; margin:28px 0 14px;">Change Password</h3>
        <form action="actions/auth-actions.php" method="post" data-pw-match-form style="display:grid; gap:12px;">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="change_password">
          <div class="password-field-wrap">
            <input type="password" name="current_password" required autocomplete="current-password" placeholder="Current Password" class="form-control">
            <button type="button" class="pw-toggle-btn" data-pw-toggle aria-label="Show current password">Show</button>
          </div>
          <div class="password-field-wrap">
            <input type="password" name="new_password" data-pw-primary minlength="8" maxlength="128" required autocomplete="new-password" placeholder="New Password (min 8 chars)" class="form-control">
            <button type="button" class="pw-toggle-btn" data-pw-toggle aria-label="Show new password">Show</button>
          </div>
          <div class="password-field-wrap">
            <input type="password" name="confirm_password" data-pw-confirm minlength="8" maxlength="128" required autocomplete="new-password" placeholder="Confirm New Password" class="form-control">
            <button type="button" class="pw-toggle-btn" data-pw-toggle aria-label="Show confirm password">Show</button>
          </div>
          <div class="pw-match-msg" data-pw-match-msg aria-live="polite"></div>
          <button type="submit" class="btn-outline">Update Password</button>
        </form>

        <div style="margin-top:24px; border-top:1px solid var(--border-hairline); padding-top:18px;">
          <h4 class="display-font" style="font-size:20px; margin:0 0 8px;">Account Backup Code</h4>
          <p style="font-size:13px; color:#665852; margin:0 0 12px;">Need a fresh Backup Code? Create a new one below and store it safely.</p>
          <form action="actions/auth-actions.php" method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="regenerate_recovery_key">
            <button type="submit" class="btn-outline" style="font-size:13px;">Create New Backup Code</button>
          </form>
        </div>
      </div>

      <div style="background:#fff; border:1px solid var(--border-hairline); border-radius:8px; padding:24px;">
        <h3 class="display-font" style="font-size:24px; margin:0 0 14px;">Saved Delivery Addresses</h3>
        <?php if (empty($addresses)): ?>
          <p style="font-size:13px; color:#665852;">No saved delivery addresses yet.</p>
        <?php else: foreach ($addresses as $addr): ?>
          <div style="border:1px solid <?= $addr['is_default'] ? '#C89B3C' : 'var(--border-hairline)' ?>; border-radius:6px; padding:14px; margin-bottom:12px;">
            <div style="display:flex; justify-content:space-between; gap:12px; align-items:flex-start;">
              <div style="font-size:13px;">
                <strong><?= e($addr['label']) ?> — <?= e($addr['recipient_name']) ?></strong>
                <?php if ($addr['is_default']): ?><span style="font-size:11px; color:var(--burgundy); font-weight:700;"> · Default</span><?php endif; ?><br>
                <?= e($addr['address_line1']) ?> <?= e($addr['address_line2']) ?><br>
                <?= e($addr['city']) ?>, <?= e($addr['state']) ?> — <span class="tabular"><?= e($addr['pincode']) ?></span><br>
                Phone: <?= e($addr['phone']) ?>
              </div>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:10px;">
              <?php if (!$addr['is_default']): ?>
                <form action="actions/auth-actions.php" method="post" style="margin:0;">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="set_default_address">
                  <input type="hidden" name="address_id" value="<?= (int) $addr['id'] ?>">
                  <button type="submit" class="btn-outline" style="padding:5px 10px; font-size:12px;">Set as Default</button>
                </form>
              <?php endif; ?>
              <a href="account.php?edit_address=<?= (int) $addr['id'] ?>" class="btn-outline" style="padding:5px 10px; font-size:12px;">Edit</a>
              <form action="actions/auth-actions.php" method="post" style="margin:0;">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete_address">
                <input type="hidden" name="address_id" value="<?= (int) $addr['id'] ?>">
                <button type="submit" class="btn-outline" style="padding:5px 10px; font-size:12px; color:#991B1B; border-color:#FECACA;">Delete</button>
              </form>
            </div>
          </div>
        <?php endforeach; endif; ?>

        <h4 class="display-font" style="font-size:20px; margin:18px 0 10px;">
          <?= $editingAddr ? 'Edit Address' : 'Add New Address' ?>
        </h4>
        <form action="actions/auth-actions.php" method="post" style="display:grid; gap:10px;">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="<?= $editingAddr ? 'edit_address' : 'add_address' ?>">
          <?php if ($editingAddr): ?>
            <input type="hidden" name="address_id" value="<?= (int) $editingAddr['id'] ?>">
          <?php endif; ?>
          <div class="form-row-2">
            <input type="text" name="label" value="<?= e($editingAddr['label'] ?? '') ?>" placeholder="Label (Home / Office)" required class="form-control">
            <input type="text" name="recipient_name" value="<?= e($editingAddr['recipient_name'] ?? '') ?>" placeholder="Recipient Name" required class="form-control">
          </div>
          <input type="text" name="phone" value="<?= e($editingAddr['phone'] ?? '') ?>" placeholder="Mobile Number" required class="form-control">
          <input type="text" name="address_line1" value="<?= e($editingAddr['address_line1'] ?? '') ?>" placeholder="House / Street / Landmark" required class="form-control">
          <input type="text" name="address_line2" value="<?= e($editingAddr['address_line2'] ?? '') ?>" placeholder="Apartment / Area (optional)" class="form-control">
          <div class="form-row-3">
            <input type="text" name="city" value="<?= e($editingAddr['city'] ?? '') ?>" placeholder="City" required class="form-control">
            <input type="text" name="state" value="<?= e($editingAddr['state'] ?? '') ?>" placeholder="State" required class="form-control">
            <input type="text" name="pincode" value="<?= e($editingAddr['pincode'] ?? '') ?>" placeholder="PIN Code" required pattern="[0-9]{6}" class="form-control">
          </div>
          <?php if (!$editingAddr): ?>
            <label style="font-size:13px;"><input type="checkbox" name="is_default"> Set as default shipping address</label>
          <?php endif; ?>
          <div style="display:flex; gap:8px;">
            <button type="submit" class="btn-primary"><?= $editingAddr ? 'Update Address' : 'Save Address' ?></button>
            <?php if ($editingAddr): ?>
              <a href="account.php" class="btn-outline">Cancel</a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
