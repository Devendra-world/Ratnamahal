<?php
/**
 * One-Time Super Admin Initializer
 * Locks permanently once an administrator exists in MySQL.
 * Recommended: Delete or rename this file after installation completes.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
sendNoCacheHeaders();
startSecureSession();
$pdo = getDB();

$adminCount = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
if ($adminCount > 0) {
    renderFriendlyErrorPage(
        403,
        'Initial Setup Completed',
        'An administrator account has already been initialized for this store. Please sign in at the administrator console.',
        'login.php',
        'Go to Admin Sign In'
    );
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();

    if (isLoginRateLimited('admin')) {
        $error = 'Too many attempts. Please wait 15 minutes before retrying.';
    } else {
        $fullName  = trim((string) ($_POST['full_name'] ?? ''));
        $email     = strtolower(trim((string) ($_POST['email'] ?? '')));
        $username  = trim((string) ($_POST['username'] ?? ''));
        $password  = (string) ($_POST['password'] ?? '');
        $confirmPw = (string) ($_POST['confirm_password'] ?? '');

        $hasUpper  = (bool) preg_match('/[A-Z]/', $password);
        $hasLower  = (bool) preg_match('/[a-z]/', $password);
        $hasDigit  = (bool) preg_match('/[0-9]/', $password);

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
            $error = 'Enter a valid full name, email address, and username (3–50 letters, numbers, dots, or underscores).';
        } elseif (strlen($password) < 10 || !$hasUpper || !$hasLower || !$hasDigit) {
            $error = 'Password must be at least 10 characters and include uppercase, lowercase, and numeric characters.';
        } elseif ($password !== $confirmPw) {
            $error = 'Password and confirmation password do not match.';
        } else {
            try {
                $pdo->beginTransaction();
                // Lock admins table check inside transaction to prevent race-condition second admin creation
                $lockedCount = (int) $pdo->query('SELECT COUNT(*) FROM admins FOR UPDATE')->fetchColumn();
                if ($lockedCount > 0) {
                    $pdo->rollBack();
                    renderFriendlyErrorPage(
                        403,
                        'Initial Setup Completed',
                        'An administrator account has already been initialized for this store. Please sign in at the administrator console.',
                        'login.php',
                        'Go to Admin Sign In'
                    );
                }

                $stmt = $pdo->prepare(
                    'INSERT INTO admins (full_name, email, username, password_hash, role, is_active) VALUES (?, ?, ?, ?, "super_admin", 1)'
                );
                $stmt->execute([$fullName, $email, $username, password_hash($password, PASSWORD_DEFAULT)]);
                $newAdminId = (int) $pdo->lastInsertId();
                $pdo->commit();

                recordLoginAttempt('admin', true);
                logAdminAction($newAdminId, 'ADMIN_INITIAL_SETUP', 'Created initial Super Admin account');
                setFlash('success', 'Super Admin initialized securely. For extra protection, remove or rename admin/setup-admin.php on your host, then sign in below.');
                header('Location: login.php');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Admin initial setup failed: ' . $e->getMessage());
                recordLoginAttempt('admin', false);
                $error = 'Could not initialize administrator account. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Initialize Atelier Admin — RatnaMahal</title>
  <meta name="robots" content="noindex, nofollow, noarchive">
  <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='12' fill='%234A0E1B'/%3E%3Ctext x='50%25' y='56%25' text-anchor='middle' dominant-baseline='middle' font-family='Georgia,serif' font-size='34' font-weight='bold' fill='%23E2C078'%3ER%3C/text%3E%3C/svg%3E">
  <link rel="stylesheet" href="../assets/css/admin.css?v=23">
</head>
<body class="admin-body" style="display:flex; align-items:center; justify-content:center; min-height:100vh; background:#231210;">
  <div style="background:#fff; width:100%; max-width:440px; border-radius:10px; padding:32px; border:1px solid #C89B3C;">
    <h1 style="font-family:'Cormorant Garamond',serif; font-size:30px; margin:0 0 8px; color:#4A0E1B;">Initial Admin Setup</h1>
    <p style="font-size:13px; color:#6C5D57; margin:0 0 20px;">Create your private Super Admin account. This installer locks automatically after completion.</p>
    <?php if ($error): ?>
      <div style="padding:10px; background:#FEF2F2; color:#991B1B; border-radius:6px; margin-bottom:14px; font-size:13px;"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post" style="display:grid; gap:12px;">
      <?= csrfField() ?>
      <input type="text" name="full_name" required placeholder="Full Name" style="padding:10px; border:1px solid #ccc; border-radius:6px;">
      <input type="email" name="email" required placeholder="Admin Email" style="padding:10px; border:1px solid #ccc; border-radius:6px;">
      <input type="text" name="username" required pattern="[A-Za-z0-9_.-]{3,50}" placeholder="Admin Username (3+ chars)" style="padding:10px; border:1px solid #ccc; border-radius:6px;">
      <input type="password" name="password" minlength="10" required placeholder="Password (10+ chars, upper, lower & number)" style="padding:10px; border:1px solid #ccc; border-radius:6px;">
      <input type="password" name="confirm_password" minlength="10" required placeholder="Confirm Password" style="padding:10px; border:1px solid #ccc; border-radius:6px;">
      <button type="submit" class="btn-adm btn-adm-primary" style="justify-content:center; padding:12px;">Create Super Admin</button>
    </form>
  </div>
</body>
</html>
