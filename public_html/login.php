<?php
require_once __DIR__ . '/includes/functions.php';
sendNoCacheHeaders();
if (currentCustomer() !== null) {
    header('Location: index.php');
    exit;
}
$pageTitle = 'Customer Sign In — RatnaMahal';
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container" style="max-width:460px;">
    <div style="background:#fff; border:1px solid var(--border-gold); border-radius:8px; padding:32px;">
      <h1 class="display-font" style="font-size:32px; margin:0 0 8px;">Customer Sign In</h1>
      <p style="font-size:14px; color:#665852; margin:0 0 22px;">Access your saved wishlist, addresses, and insured order history.</p>

      <form action="actions/auth-actions.php" method="post" style="display:grid; gap:14px;">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="login">
        <div>
          <label style="font-size:12px; display:block; margin-bottom:4px;">Email Address</label>
          <input type="email" name="email" required autocomplete="email" class="form-control">
        </div>
        <div>
          <label style="font-size:12px; display:block; margin-bottom:4px;">Password</label>
          <div class="password-field-wrap">
            <input type="password" name="password" required autocomplete="current-password" class="form-control">
            <button type="button" class="pw-toggle-btn" data-pw-toggle aria-label="Show password">Show</button>
          </div>
        </div>
        <button type="submit" class="btn-primary" style="width:100%;">Sign In</button>
      </form>

      <div style="margin-top:18px; display:flex; justify-content:space-between; font-size:13px;">
        <a href="forgot-password.php" style="color:var(--burgundy);">Forgot Password?</a>
        <a href="register.php" style="color:var(--burgundy); font-weight:600;">Create Account</a>
      </div>
      <p style="font-size:12px; color:#665852; margin:16px 0 0; text-align:center;">
        Protected by RatnaMahal. View our <a href="privacy-policy.php" style="color:var(--burgundy); text-decoration:underline;">Privacy Policy</a> and <a href="terms.php" style="color:var(--burgundy); text-decoration:underline;">Terms</a>.
      </p>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
