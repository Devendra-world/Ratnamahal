<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
sendNoCacheHeaders();
startSecureSession();

if (currentAdmin() !== null) {
    header('Location: index.php');
    exit;
}

$pdo = getDB();
$adminCount = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
if ($adminCount === 0) {
    header('Location: setup-admin.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    if (isLoginRateLimited('admin')) {
        $error = 'Too many failed attempts. Locked for 15 minutes.';
    } else {
        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $password   = (string) ($_POST['password'] ?? '');

        $stmt = $pdo->prepare('SELECT * FROM admins WHERE (email = ? OR username = ?) LIMIT 1');
        $stmt->execute([$identifier, $identifier]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password_hash'])) {
            if ((int) $admin['is_active'] !== 1) {
                $error = 'This administrator account is currently deactivated.';
            } else {
                recordLoginAttempt('admin', true);
                loginAdminSession($admin);
                header('Location: index.php');
                exit;
            }
        } else {
            recordLoginAttempt('admin', false);
            $error = 'Invalid administrator credentials.';
        }
    }
}
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Atelier Admin Login — RatnaMahal</title>
  <meta name="robots" content="noindex, nofollow, noarchive">
  <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='12' fill='%234A0E1B'/%3E%3Ctext x='50%25' y='56%25' text-anchor='middle' dominant-baseline='middle' font-family='Georgia,serif' font-size='34' font-weight='bold' fill='%23E2C078'%3ER%3C/text%3E%3C/svg%3E">
  <link rel="stylesheet" href="../assets/css/admin.css?v=23">
</head>
<body class="admin-body" style="display:flex; align-items:center; justify-content:center; min-height:100vh; background:#231210;">
  <div style="background:#fff; width:100%; max-width:420px; border-radius:10px; padding:32px; border:1px solid #C89B3C;">
    <h1 style="font-family:'Cormorant Garamond',serif; font-size:30px; margin:0 0 6px; color:#4A0E1B;">RatnaMahal Atelier</h1>
    <p style="font-size:13px; color:#6C5D57; margin:0 0 22px;">Protected Showroom Administration</p>
    <?php if ($flash): ?>
      <div style="padding:10px; background:#ECFDF5; color:#065F46; border-radius:6px; margin-bottom:14px; font-size:13px;"><?= e($flash['message']) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div style="padding:10px; background:#FEF2F2; color:#991B1B; border-radius:6px; margin-bottom:14px; font-size:13px;"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post" style="display:grid; gap:14px;">
      <?= csrfField() ?>
      <input type="text" name="identifier" required placeholder="Admin Email or Username" style="padding:11px; border:1px solid #ccc; border-radius:6px;">
      <input type="password" name="password" required placeholder="Password" style="padding:11px; border:1px solid #ccc; border-radius:6px;">
      <button type="submit" class="btn-adm btn-adm-primary" style="justify-content:center; padding:12px;">Sign In to Console</button>
    </form>
    <p style="font-size:12px; margin:18px 0 0; text-align:center;"><a href="../index.php" style="color:#4A0E1B;">Return to Storefront</a></p>
  </div>
</body>
</html>
