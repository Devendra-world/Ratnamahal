<?php
/**
 * RatnaMahal Jewellery — Strictly Isolated Customer & Admin Authentication + RBAC
 */

declare(strict_types=1);

require_once __DIR__ . '/security.php';

define('CUSTOMER_SESSION_TTL', 7200); // 2 hours idle timeout
define('ADMIN_SESSION_TTL', 1800);    // 30 minutes idle timeout

// ===========================================================================
// CUSTOMER AUTHENTICATION (Completely isolated from Admin state)
// ===========================================================================

function isCustomerLoggedIn(): bool
{
    startSecureSession();
    if (empty($_SESSION['customer_auth']) || !is_array($_SESSION['customer_auth'])) {
        return false;
    }
    $auth = $_SESSION['customer_auth'];
    if (empty($auth['id']) || !is_int($auth['id'])) {
        return false;
    }
    if (($auth['ua'] ?? '') !== getUserAgentHash()) {
        logoutCustomer();
        return false;
    }
    if ((time() - (int) ($auth['last_active'] ?? 0)) > CUSTOMER_SESSION_TTL) {
        logoutCustomer();
        return false;
    }
    return true;
}

function currentCustomerId(): ?int
{
    return isCustomerLoggedIn() ? (int) $_SESSION['customer_auth']['id'] : null;
}

function currentCustomer(): ?array
{
    $id = currentCustomerId();
    if ($id === null) {
        return null;
    }

    $stmt = getDB()->prepare('SELECT id, full_name, email, phone, is_active, created_at FROM customers WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $user = $stmt->fetch();

    if (!$user || (int) $user['is_active'] !== 1) {
        logoutCustomer();
        return null;
    }

    $_SESSION['customer_auth']['last_active'] = time();
    return $user;
}

function requireCustomerLogin(string $redirectTo = 'login.php'): array
{
    sendNoCacheHeaders();
    $customer = currentCustomer();
    if (!$customer) {
        setFlash('warning', 'Please sign in to access your RatnaMahal account.');
        header('Location: ' . $redirectTo);
        exit;
    }
    return $customer;
}

function loginCustomerSession(int $customerId, string $fullName): void
{
    startSecureSession();
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }
    $_SESSION['customer_auth'] = [
        'id'          => $customerId,
        'name'        => $fullName,
        'ua'          => getUserAgentHash(),
        'last_active' => time(),
    ];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $stmt = getDB()->prepare('UPDATE customers SET last_login_at = NOW() WHERE id = ?');
    $stmt->execute([$customerId]);
}

function logoutCustomer(): void
{
    startSecureSession();
    unset($_SESSION['customer_auth']);
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }
}

// ===========================================================================
// ADMINISTRATOR AUTHENTICATION & RBAC (Customer sessions NEVER grant access)
// ===========================================================================

function isAdminLoggedIn(): bool
{
    startSecureSession();
    if (empty($_SESSION['admin_auth']) || !is_array($_SESSION['admin_auth'])) {
        return false;
    }
    $auth = $_SESSION['admin_auth'];
    if (empty($auth['id']) || !is_int($auth['id']) || empty($auth['role'])) {
        return false;
    }
    if (($auth['ua'] ?? '') !== getUserAgentHash()) {
        logoutAdmin();
        return false;
    }
    if ((time() - (int) ($auth['last_active'] ?? 0)) > ADMIN_SESSION_TTL) {
        logoutAdmin();
        return false;
    }
    return true;
}

function currentAdmin(): ?array
{
    if (!isAdminLoggedIn()) {
        return null;
    }

    $stmt = getDB()->prepare('SELECT id, full_name, email, username, role, is_active FROM admins WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['admin_auth']['id']]);
    $admin = $stmt->fetch();

    if (!$admin || (int) $admin['is_active'] !== 1) {
        logoutAdmin();
        return null;
    }

    $_SESSION['admin_auth']['role']        = $admin['role'];
    $_SESSION['admin_auth']['last_active'] = time();
    return $admin;
}

/**
 * Enforces strict server-side administrator authentication and role authorization.
 * - Unauthenticated users & logged-in customers are redirected to admin/login.php.
 * - Authenticated admins without the required role receive HTTP 403 Forbidden.
 */
function requireAdminLogin(array $allowedRoles = ['super_admin', 'manager', 'editor'], string $loginPath = 'login.php'): array
{
    sendNoCacheHeaders();
    $admin = currentAdmin();

    if (!$admin) {
        header('Location: ' . $loginPath);
        exit;
    }

    if (!in_array($admin['role'], $allowedRoles, true)) {
        renderFriendlyErrorPage(
            403,
            'Access Restricted',
            'Your account does not have permission to view this section.',
            'index.php',
            'Back to Dashboard'
        );
    }

    return $admin;
}

function loginAdminSession(array $admin): void
{
    startSecureSession();
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }
    $_SESSION['admin_auth'] = [
        'id'          => (int) $admin['id'],
        'role'        => (string) $admin['role'],
        'name'        => (string) $admin['full_name'],
        'ua'          => getUserAgentHash(),
        'last_active' => time(),
    ];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $stmt = getDB()->prepare('UPDATE admins SET last_login_at = NOW() WHERE id = ?');
    $stmt->execute([(int) $admin['id']]);
    logAdminAction((int) $admin['id'], 'ADMIN_LOGIN', 'Signed into admin console');
}

function logoutAdmin(): void
{
    startSecureSession();
    unset($_SESSION['admin_auth']);
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }
}

function logAdminAction(int $adminId, string $actionType, string $description): void
{
    try {
        $stmt = getDB()->prepare(
            'INSERT INTO admin_activity_logs (admin_id, action_type, description, ip_address) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$adminId, substr($actionType, 0, 80), substr($description, 0, 500), getClientIp()]);
    } catch (Throwable $e) {
        error_log('Audit log failed: ' . $e->getMessage());
    }
}
