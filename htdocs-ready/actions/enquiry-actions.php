<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
sendNoCacheHeaders();
requireValidCsrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../shop.php?department=original_gold');
    exit;
}

$pdo       = getDB();
$productId = (int) ($_POST['product_id'] ?? 0);
$slugInput = trim((string) ($_POST['slug'] ?? ''));

$redirectUrl = $slugInput !== ''
    ? '../product.php?slug=' . urlencode($slugInput) . '#designEnquirySection'
    : '../shop.php?department=original_gold';

// Light per-session cooldown to prevent automated flooding
startSecureSession();
$lastSubmit = (int) ($_SESSION['last_enquiry_submit_at'] ?? 0);
if ($lastSubmit > 0 && (time() - $lastSubmit) < 15) {
    setFlash('warning', 'Please wait a few seconds before submitting another design enquiry.');
    header('Location: ' . $redirectUrl);
    exit;
}

$stmt = $pdo->prepare('SELECT id, name, slug, sku, department FROM products WHERE id = ? AND is_active = 1 LIMIT 1');
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    setFlash('error', 'The selected design could not be found.');
    header('Location: ../shop.php?department=original_gold');
    exit;
}

if (($product['department'] ?? '') !== 'original_gold') {
    setFlash('error', 'Made-to-order gold enquiries are only available for Real Gold Jewellery designs.');
    header('Location: ../product.php?slug=' . urlencode((string) $product['slug']));
    exit;
}

$redirectUrl = '../product.php?slug=' . urlencode($product['slug']) . '#designEnquirySection';

$customerName       = mb_substr(trim((string) ($_POST['customer_name'] ?? '')), 0, 120);
$contactNumber      = preg_replace('/\s+/', ' ', trim((string) ($_POST['contact_number'] ?? '')));
$contactDigits      = preg_replace('/\D+/', '', $contactNumber);
$email              = strtolower(trim((string) ($_POST['email'] ?? '')));
$preferredPurity    = mb_substr(trim((string) ($_POST['preferred_purity'] ?? '')), 0, 30);
$approxWeight       = mb_substr(trim((string) ($_POST['approx_weight'] ?? '')), 0, 80);
$customizationNotes = mb_substr(trim((string) ($_POST['customization_notes'] ?? '')), 0, 500);
$message            = mb_substr(trim((string) ($_POST['message'] ?? '')), 0, 1500);

$allowedPurities = ['', '18K', '20K', '22K', '24K', 'Discuss with Atelier'];
if (!in_array($preferredPurity, $allowedPurities, true)) {
    $preferredPurity = '';
}

if (mb_strlen($customerName) < 2) {
    setFlash('error', 'Please enter your full name (at least 2 characters).');
    header('Location: ' . $redirectUrl);
    exit;
}

if (!preg_match('/^[+0-9\s\-()]{10,24}$/', $contactNumber) || strlen($contactDigits) < 10) {
    setFlash('error', 'Please provide a valid contact number with at least 10 digits.');
    header('Location: ' . $redirectUrl);
    exit;
}

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    setFlash('error', 'Please enter a valid email address or leave it blank.');
    header('Location: ' . $redirectUrl);
    exit;
}

$customer = currentCustomer();
$enquiryNumber = 'ENQ-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

try {
    $ins = $pdo->prepare(
        'INSERT INTO design_enquiries (
            enquiry_number, product_id, customer_id, product_name_snapshot, sku_snapshot,
            customer_name, contact_number, email, preferred_purity, approx_weight,
            customization_notes, message, status
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "new")'
    );
    $ins->execute([
        $enquiryNumber,
        (int) $product['id'],
        $customer ? (int) $customer['id'] : null,
        $product['name'],
        $product['sku'],
        $customerName,
        $contactNumber,
        $email !== '' ? $email : null,
        $preferredPurity !== '' ? $preferredPurity : null,
        $approxWeight !== '' ? $approxWeight : null,
        $customizationNotes !== '' ? $customizationNotes : null,
        $message !== '' ? $message : null,
    ]);

    $_SESSION['last_enquiry_submit_at'] = time();
    setFlash(
        'success',
        "Thank you! Your bespoke quote enquiry ({$enquiryNumber}) for {$product['name']} has been received. Our RATNAMAHAL – REAL GOLD JEWELLERY team will contact you shortly."
    );
} catch (Throwable $e) {
    error_log('Design enquiry submission failed: ' . $e->getMessage());
    setFlash('error', 'We could not record your enquiry right now. Please contact our Real Gold Jewellery team directly or try again shortly.');
}

header('Location: ' . $redirectUrl);
exit;
