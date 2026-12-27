<?php
require_once __DIR__ . '/includes/functions.php';
sendNoCacheHeaders();

if (currentCustomer() !== null) {
    header('Location: account.php');
    exit;
}

$step = $_GET['step'] ?? '';

// Dedicated one-time recovery-success state (displays replacement Backup Code exactly once)
$replacementCode = null;
$showCompletionView = ($step === 'complete');
if ($showCompletionView) {
    $recSuccess = $_SESSION['recovery_success_code'] ?? null;
    // Consume immediately before rendering so refresh/back button cannot reveal it again
    unset($_SESSION['recovery_success_code']);

    if (
        is_array($recSuccess) &&
        !empty($recSuccess['code']) &&
        ($recSuccess['ua'] ?? '') === getUserAgentHash() &&
        (time() - (int) ($recSuccess['issued_at'] ?? 0)) <= 300
    ) {
        $replacementCode = (string) $recSuccess['code'];
    }
}

// Validate Step 2 session recovery state (never read email or question from URL/GET)
$recoveryState = $_SESSION['pw_recovery'] ?? null;
$inStep2 = false;
if (
    !$showCompletionView &&
    is_array($recoveryState) &&
    !empty($recoveryState['verified_step1']) &&
    !empty($recoveryState['customer_id']) &&
    !empty($recoveryState['question']) &&
    !empty($recoveryState['nonce']) &&
    ($recoveryState['ua'] ?? '') === getUserAgentHash() &&
    (time() - (int) ($recoveryState['started_at'] ?? 0)) <= 600
) {
    $inStep2 = true;
} elseif (!$showCompletionView && isset($_SESSION['pw_recovery'])) {
    unset($_SESSION['pw_recovery']);
}

$pageTitle = 'Reset Password — RatnaMahal';
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container" style="max-width:520px;">
    <div style="background:#fff; border:1px solid var(--border-gold); border-radius:8px; padding:32px;">
      <?php if ($showCompletionView): ?>
        <h1 class="display-font" style="font-size:30px; margin:0 0 12px; color:var(--burgundy);">Password Updated</h1>
        <?php if ($replacementCode !== null): ?>
          <div class="backup-code-warning-box" role="alert">
            <div class="backup-code-warning-title">Important: Save Your Account Backup Code</div>
            <p class="backup-code-warning-text">
              This backup code is required to reset your password if you cannot access your account. Save it somewhere safe. You may not be able to view it again.
            </p>
            <div class="backup-code-value-row">
              <span id="backupCodeDisplay" class="backup-code-value tabular"><?= e($replacementCode) ?></span>
              <button type="button" class="btn-outline" data-copy-backup-code="backupCodeDisplay" style="padding:8px 14px; font-size:12px; white-space:nowrap;">Copy Backup Code</button>
            </div>
            <p class="backup-code-privacy-note">
              Keep this backup code strictly private and never share it with anyone.
            </p>
          </div>
          <a href="login.php" class="btn-primary" style="display:block; text-align:center; width:100%;">I Have Saved My Code — Sign In</a>
        <?php else: ?>
          <p style="font-size:14px; color:#665852; margin:0 0 20px;">
            This one-time Backup Code view has expired or was already viewed. Please sign in with your new password.
          </p>
          <a href="login.php" class="btn-primary" style="display:block; text-align:center; width:100%;">Go to Sign In</a>
        <?php endif; ?>

      <?php elseif ($inStep2): ?>
        <h1 class="display-font" style="font-size:30px; margin:0 0 8px;">Set a New Password</h1>
        <p style="font-size:14px; color:#665852; margin:0 0 20px;">
          Answer your security question below and choose a new password.
        </p>

        <form action="actions/auth-actions.php" method="post" data-pw-match-form style="display:grid; gap:14px;">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="complete_recovery">
          <input type="hidden" name="recovery_nonce" value="<?= e((string) $recoveryState['nonce']) ?>">
          <div style="background:var(--bg-cream); padding:12px; border-radius:6px; font-size:13px;">
            <strong>Security Question:</strong><br><?= e((string) $recoveryState['question']) ?>
          </div>
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">Security Answer</label>
            <input type="text" name="security_answer" required autocomplete="off" placeholder="Enter your answer" class="form-control">
          </div>
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">New Password (minimum 8 characters)</label>
            <div class="password-field-wrap">
              <input type="password" name="new_password" data-pw-primary minlength="8" maxlength="128" required autocomplete="new-password" placeholder="New password" class="form-control">
              <button type="button" class="pw-toggle-btn" data-pw-toggle aria-label="Show new password">Show</button>
            </div>
          </div>
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">Confirm New Password</label>
            <div class="password-field-wrap">
              <input type="password" name="confirm_password" data-pw-confirm minlength="8" maxlength="128" required autocomplete="new-password" placeholder="Re-enter new password" class="form-control">
              <button type="button" class="pw-toggle-btn" data-pw-toggle aria-label="Show confirm password">Show</button>
            </div>
          </div>
          <div class="pw-match-msg" data-pw-match-msg aria-live="polite"></div>
          <button type="submit" class="btn-primary">Update Password</button>
        </form>

        <form action="actions/auth-actions.php" method="post" style="margin-top:14px; text-align:center;">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="cancel_recovery">
          <button type="submit" style="background:none; border:none; color:#665852; font-size:13px; text-decoration:underline; cursor:pointer;">Start Over</button>
        </form>

      <?php else: ?>
        <h1 class="display-font" style="font-size:30px; margin:0 0 8px;">Reset Your Password</h1>
        <p style="font-size:14px; color:#665852; margin:0 0 20px;">
          Enter your registered email address, mobile number, and saved Account Backup Code to verify your account.
        </p>

        <form action="actions/auth-actions.php" method="post" style="display:grid; gap:14px;">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="start_recovery">
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">Registered Email Address</label>
            <input type="email" name="email" required placeholder="you@example.com" class="form-control">
          </div>
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">Registered Mobile Number</label>
            <input type="text" name="phone" required placeholder="10-digit mobile number" class="form-control">
          </div>
          <div>
            <label style="font-size:12px; display:block; margin-bottom:4px;">Account Backup Code</label>
            <input type="text" name="recovery_code" required autocomplete="off" placeholder="RM-XXXX-XXXX-XXXX" class="form-control tabular">
          </div>
          <button type="submit" class="btn-primary">Continue</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
