<?php
require_once __DIR__ . '/../includes/functions.php';
sendNoCacheHeaders();
requireValidCsrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../wishlist.php');
    exit;
}

$customer  = requireCustomerLogin('../login.php');
$productId = (int) ($_POST['product_id'] ?? 0);
$action    = (string) ($_POST['action'] ?? 'toggle');
$pdo       = getDB();

if ($productId <= 0) {
    header('Location: ../wishlist.php');
    exit;
}

if ($action === 'remove') {
    $del = $pdo->prepare('DELETE FROM wishlists WHERE customer_id = ? AND product_id = ?');
    $del->execute([(int) $customer['id'], $productId]);
    setFlash('success', $del->rowCount() > 0 ? 'Removed from your wishlist.' : 'That item was already removed from your wishlist.');
} else {
    $check = $pdo->prepare('SELECT id FROM wishlists WHERE customer_id = ? AND product_id = ? LIMIT 1');
    $check->execute([(int) $customer['id'], $productId]);
    $existing = $check->fetch();

    if ($existing) {
        $pdo->prepare('DELETE FROM wishlists WHERE id = ?')->execute([(int) $existing['id']]);
        setFlash('success', 'Removed from your wishlist.');
    } else {
        $prod = $pdo->prepare('SELECT id FROM products WHERE id = ? AND is_active = 1 LIMIT 1');
        $prod->execute([$productId]);
        if ($prod->fetch()) {
            $pdo->prepare('INSERT INTO wishlists (customer_id, product_id) VALUES (?, ?)')->execute([(int) $customer['id'], $productId]);
            setFlash('success', 'Saved to your wishlist.');
        }
    }
}

// Strict same-origin redirect check against trusted canonical host only (never reads HTTP_HOST)
$redirect    = '../wishlist.php';
$referer     = (string) ($_SERVER['HTTP_REFERER'] ?? '');
$trustedHost = strtolower((string) parse_url(getCanonicalBaseUrl(), PHP_URL_HOST));
if ($referer !== '' && !preg_match('/[\r\n\x00-\x1F\x7F\\\\]/', $referer)) {
    $parsed  = parse_url($referer);
    $refHost = strtolower((string) ($parsed['host'] ?? ''));
    $hostOk  = ($refHost === '') || ($trustedHost !== '' && strcasecmp($refHost, $trustedHost) === 0);
    if (
        is_array($parsed) &&
        $hostOk &&
        !empty($parsed['path']) &&
        str_starts_with($parsed['path'], '/') &&
        !str_starts_with($parsed['path'], '//') &&
        !str_contains($parsed['path'], '\\')
    ) {
        $redirect = $parsed['path'] . (!empty($parsed['query']) ? '?' . $parsed['query'] : '');
    }
}

header('Location: ' . $redirect);
exit;
