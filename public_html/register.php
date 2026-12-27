<?php
require_once __DIR__ . '/includes/functions.php';
sendNoCacheHeaders();
if (currentCustomer() !== null) {
    header('Location: account.php');
    exit;
}
$pageTitle = 'Create Account — RatnaMahal';
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container" style="max-width:520px;">
    <div style="background:#fff; border:1px solid var(--border-gold); border-radius:8px; padding:32px;">
      <h1 class="display-font" style="font-size:32px; margin:0 0 8px;">Create Your Account</h1>
      <p style="font-size:14px; color:#665852; margin:0 0 22px;">Create your RatnaMahal account to track orders, save delivery addresses, and curate your wishlist.</p>

      <form action="actions/auth-actions.php" method="post" data-pw-match-form style="display:grid; gap:14px;">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="register">
        <div>
          <label style="font-size:12px; display:block; margin-bottom:4px;">Full Name</label>
          <input type="text" name="full_name" autocomplete="name" required maxlength="120" class="form-control">
        </div>
        <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:12px;">
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">Email Address</label>
            <input type="email" name="email" autocomplete="email" required maxlength="190" class="form-control">
          </div>
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">Mobile Number</label>
            <input type="tel" name="phone" autocomplete="tel" required maxlength="20" class="form-control">
          </div>
        </div>
        <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:12px;">
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">Password (min 8 chars)</label>
            <div class="password-field-wrap">
              <input type="password" name="password" data-pw-primary autocomplete="new-password" minlength="8" maxlength="128" required class="form-control">
              <button type="button" class="pw-toggle-btn" data-pw-toggle aria-label="Show password">Show</button>
            </div>
          </div>
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">Confirm Password</label>
            <div class="password-field-wrap">
              <input type="password" name="confirm_password" data-pw-confirm autocomplete="new-password" minlength="8" maxlength="128" required class="form-control">
              <button type="button" class="pw-toggle-btn" data-pw-toggle aria-label="Show confirm password">Show</button>
            </div>
          </div>
        </div>
        <div class="pw-match-msg" data-pw-match-msg aria-live="polite"></div>
        <div>
          <label style="font-size:12px; display:block; margin-bottom:4px;">Security Verification Question</label>
          <select name="security_question" class="form-control" required>
            <option value="What is the name of your maternal grandmother?">What is the name of your maternal grandmother?</option>
            <option value="In which city were you born?">In which city were you born?</option>
            <option value="What was the name of your first school?">What was the name of your first school?</option>
          </select>
        </div>
        <div>
          <label style="font-size:12px; display:block; margin-bottom:4px;">Security Answer</label>
          <input type="text" name="security_answer" autocomplete="off" required class="form-control">
        </div>
        <button type="submit" class="btn-primary" style="width:100%;">Create Account</button>
      </form>
      <p style="font-size:13px; margin:16px 0 0; text-align:center;">Already registered? <a href="login.php" style="color:var(--burgundy); font-weight:600;">Sign In</a></p>
      <p style="font-size:12px; color:#665852; margin:14px 0 0; text-align:center; line-height:1.5;">
        By creating an account, you agree to our
        <a href="terms.php" style="color:var(--burgundy); text-decoration:underline;">Terms &amp; Conditions</a>
        and <a href="privacy-policy.php" style="color:var(--burgundy); text-decoration:underline;">Privacy Policy</a>.
      </p>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
