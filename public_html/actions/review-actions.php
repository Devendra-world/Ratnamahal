<?php
require_once __DIR__ . '/../includes/functions.php';
sendNoCacheHeaders();
requireValidCsrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../shop.php');
    exit;
}

$productId = (int) ($_POST['product_id'] ?? 0);
$slug      = trim((string) ($_POST['slug'] ?? ''));
$name      = mb_substr(trim((string) ($_POST['reviewer_name'] ?? '')), 0, 100);
$rating    = max(1, min(5, (int) ($_POST['rating'] ?? 5)));
$title     = mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 150);
$comment   = mb_substr(trim((string) ($_POST['comment'] ?? '')), 0, 1500);

startSecureSession();
$lastReviewAt = (int) ($_SESSION['last_review_ts'] ?? 0);
if ($lastReviewAt > 0 && (time() - $lastReviewAt) < 20) {
    setFlash('error', 'Please wait a moment before submitting another review.');
    header('Location: ../product.php?slug=' . urlencode($slug));
    exit;
}

if ($productId > 0 && $name !== '' && mb_strlen($comment) >= 4) {
    $pCheck = getDB()->prepare('SELECT slug FROM products WHERE id = ? AND is_active = 1 LIMIT 1');
    $pCheck->execute([$productId]);
    $prodRow = $pCheck->fetch();
    if ($prodRow) {
        $stmt = getDB()->prepare(
            'INSERT INTO reviews (product_id, customer_id, reviewer_name, rating, title, comment, is_approved)
             VALUES (?, ?, ?, ?, ?, ?, 0)'
        );
        $stmt->execute([$productId, currentCustomerId(), $name, $rating, $title, $comment]);
        $_SESSION['last_review_ts'] = time();
        $slug = (string) $prodRow['slug'];
        setFlash('success', 'Thank you! Your review has been submitted for moderation.');
    } else {
        setFlash('error', 'The selected creation could not be found.');
    }
} else {
    setFlash('error', 'Please enter your name and a detailed review comment.');
}

header('Location: ../product.php?slug=' . urlencode($slug));
exit;
