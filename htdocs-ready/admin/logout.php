<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
sendNoCacheHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $admin = currentAdmin();
    if ($admin) {
        logAdminAction((int) $admin['id'], 'ADMIN_LOGOUT', 'Signed out of admin console');
    }
    logoutAdmin();
    setFlash('success', 'Signed out of administrator console.');
}

header('Location: login.php');
exit;
