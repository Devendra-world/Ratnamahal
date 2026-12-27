<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
sendNoCacheHeaders();
requireValidCsrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../login.php');
    exit;
}

$pdo    = getDB();
$action = $_POST['action'] ?? '';

if ($action === 'register') {
    if (currentCustomer() !== null) {
        header('Location: ../account.php');
        exit;
    }

    if (isLoginRateLimited('register', 5, 900)) {
        setFlash('error', 'Too many registration attempts from this network. Please wait 15 minutes before trying again.');
        header('Location: ../register.php');
        exit;
    }

    $fullName  = trim((string) ($_POST['full_name'] ?? ''));
    $email     = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone     = preg_replace('/\s+/', ' ', trim((string) ($_POST['phone'] ?? '')));
    $password  = (string) ($_POST['password'] ?? '');
    $confirmPw = (string) ($_POST['confirm_password'] ?? '');
    $secQ      = trim((string) ($_POST['security_question'] ?? ''));
    $secA      = strtolower(trim((string) ($_POST['security_answer'] ?? '')));

    if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[+0-9\s-]{8,20}$/', $phone) || strlen($password) < 8 || strlen($password) > 128 || $secQ === '' || $secA === '') {
        recordLoginAttempt('register', false);
        setFlash('error', 'Please enter a valid name, email, mobile number, password (8–128 characters), and security question answer.');
        header('Location: ../register.php');
        exit;
    }

    if ($confirmPw === '' || $password !== $confirmPw) {
        recordLoginAttempt('register', false);
        setFlash('error', 'Password and confirmation password do not match.');
        header('Location: ../register.php');
        exit;
    }

    $exists = $pdo->prepare('SELECT id FROM customers WHERE email = ? LIMIT 1');
    $exists->execute([$email]);
    if ($exists->fetch()) {
        recordLoginAttempt('register', false);
        setFlash('error', 'An account with this email address already exists.');
        header('Location: ../register.php');
        exit;
    }

    $hash         = password_hash($password, PASSWORD_DEFAULT);
    $ansHash      = password_hash($secA, PASSWORD_DEFAULT);
    $recoveryCode = generateRecoveryCode();
    $recHash      = password_hash($recoveryCode, PASSWORD_DEFAULT);

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO customers (full_name, email, phone, password_hash, security_question, security_answer_hash, recovery_code_hash, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $stmt->execute([$fullName, $email, $phone, $hash, $secQ, $ansHash, $recHash]);
        $newId = (int) $pdo->lastInsertId();
    } catch (PDOException $e) {
        error_log('Customer registration failed: ' . $e->getMessage());
        recordLoginAttempt('register', false);
        setFlash('error', 'We could not complete your registration. Please try again.');
        header('Location: ../register.php');
        exit;
    }

    // Count successful account creation against register rate limit to curb automated account spam
    recordLoginAttempt('register', false);
    loginCustomerSession($newId, $fullName);
    getOrCreateCartId(); // Preserves and merges any guest cart items
    $linkedGuestOrders = linkVerifiedGuestOrdersForCustomer([
        'id'         => $newId,
        'email'      => $email,
        'phone'      => $phone,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    $_SESSION['new_recovery_code'] = $recoveryCode;
    $welcomeMsg = "Welcome to RatnaMahal, {$fullName}. Save your Account Backup Code shown below in a safe place.";
    if ($linkedGuestOrders > 0) {
        $welcomeMsg .= " {$linkedGuestOrders} verified guest order(s) from this session were linked to your Order History.";
    }
    setFlash('success', $welcomeMsg);
    header('Location: ../account.php');
    exit;
}

if ($action === 'login') {
    if (currentCustomer() !== null) {
        header('Location: ../index.php');
        exit;
    }

    if (isLoginRateLimited('customer')) {
        setFlash('error', 'Too many failed sign-in attempts. Please wait 15 minutes before trying again.');
        header('Location: ../login.php');
        exit;
    }

    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    $stmt = $pdo->prepare('SELECT id, full_name, email, phone, password_hash, is_active, created_at FROM customers WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    // Constant-time mitigation: always execute password_verify
    $dummyHash = '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234';
    $validPw = $user ? password_verify($password, (string) $user['password_hash']) : (password_verify($password, $dummyHash) && false);

    if (!$user || !$validPw) {
        recordLoginAttempt('customer', false);
        setFlash('error', 'Invalid email address or password.');
        header('Location: ../login.php');
        exit;
    }

    if ((int) $user['is_active'] !== 1) {
        setFlash('error', 'This account has been deactivated by an administrator. Please contact concierge support.');
        header('Location: ../login.php');
        exit;
    }

    recordLoginAttempt('customer', true);
    loginCustomerSession((int) $user['id'], $user['full_name']);
    getOrCreateCartId(); // Preserves guest cart items into customer cart
    $linkedGuestOrders = linkVerifiedGuestOrdersForCustomer($user);

    $loginMsg = 'Welcome back, ' . $user['full_name'] . '.';
    if ($linkedGuestOrders > 0) {
        $loginMsg .= " {$linkedGuestOrders} verified guest order(s) have been added to your Order History.";
    }
    setFlash('success', $loginMsg);
    header('Location: ../index.php');
    exit;
}

if ($action === 'logout') {
    unset($_SESSION['pw_recovery'], $_SESSION['new_recovery_code'], $_SESSION['recovery_success_code']);
    logoutCustomer();
    setFlash('success', 'You have signed out safely.');
    header('Location: ../login.php');
    exit;
}

if ($action === 'cancel_recovery') {
    unset($_SESSION['pw_recovery']);
    header('Location: ../forgot-password.php');
    exit;
}

/**
 * Step 1 of Password Recovery (Server-Side Verification Only — Never Exposes Email Existence or Security Question via GET)
 */
if ($action === 'start_recovery') {
    unset($_SESSION['pw_recovery'], $_SESSION['recovery_success_code']);

    if (isLoginRateLimited('reset')) {
        setFlash('error', 'Too many password reset attempts. Please wait 15 minutes before trying again.');
        header('Location: ../forgot-password.php');
        exit;
    }

    $email        = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone        = preg_replace('/\D+/', '', (string) ($_POST['phone'] ?? ''));
    $recoveryCode = strtoupper(preg_replace('/\s+/', '', (string) ($_POST['recovery_code'] ?? '')));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($phone) < 8 || $recoveryCode === '') {
        recordLoginAttempt('reset', false);
        setFlash('error', 'The details provided could not be verified. Please check your information and try again.');
        header('Location: ../forgot-password.php');
        exit;
    }

    $stmt = $pdo->prepare(
        'SELECT id, phone, security_question, recovery_code_hash, is_active FROM customers WHERE email = ? LIMIT 1'
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    $dummyHash   = '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234';
    $recHash     = ($user && !empty($user['recovery_code_hash'])) ? (string) $user['recovery_code_hash'] : $dummyHash;
    $recMatch    = password_verify($recoveryCode, $recHash) && $user && !empty($user['recovery_code_hash']);
    $storedPhone = $user ? preg_replace('/\D+/', '', (string) $user['phone']) : '';
    $phoneMatch  = $user && $storedPhone !== '' && (
        $phone === $storedPhone ||
        (strlen($phone) >= 10 && strlen($storedPhone) >= 10 && substr($phone, -10) === substr($storedPhone, -10))
    );

    if (!$user || (int) $user['is_active'] !== 1 || !$phoneMatch || !$recMatch || empty($user['security_question'])) {
        recordLoginAttempt('reset', false);
        setFlash('error', 'The details provided could not be verified. Please check your information and try again.');
        header('Location: ../forgot-password.php');
        exit;
    }

    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }
    $_SESSION['pw_recovery'] = [
        'customer_id'    => (int) $user['id'],
        'question'       => (string) $user['security_question'],
        'verified_step1' => true,
        'nonce'          => bin2hex(random_bytes(16)),
        'ua'             => getUserAgentHash(),
        'started_at'     => time(),
    ];

    header('Location: ../forgot-password.php');
    exit;
}

/**
 * Step 2 of Password Recovery: Verifies Security Answer, Updates Password & Rotates Backup Code Atomically,
 * Then Stores One-Time Replacement Code in Session for Dedicated Recovery-Success Screen.
 */
if ($action === 'complete_recovery') {
    if (isLoginRateLimited('reset')) {
        unset($_SESSION['pw_recovery']);
        setFlash('error', 'Too many password reset attempts. Please wait 15 minutes before trying again.');
        header('Location: ../forgot-password.php');
        exit;
    }

    $rec = $_SESSION['pw_recovery'] ?? null;
    $postedNonce = (string) ($_POST['recovery_nonce'] ?? '');

    if (
        !is_array($rec) ||
        empty($rec['verified_step1']) ||
        empty($rec['customer_id']) ||
        ($rec['ua'] ?? '') !== getUserAgentHash() ||
        (time() - (int) ($rec['started_at'] ?? 0)) > 600 ||
        empty($rec['nonce']) ||
        !hash_equals((string) $rec['nonce'], $postedNonce)
    ) {
        unset($_SESSION['pw_recovery']);
        setFlash('error', 'Your password reset session has expired. Please enter your details again.');
        header('Location: ../forgot-password.php');
        exit;
    }

    $answer    = strtolower(trim((string) ($_POST['security_answer'] ?? '')));
    $newPw     = (string) ($_POST['new_password'] ?? '');
    $confirmPw = (string) ($_POST['confirm_password'] ?? '');

    if ($answer === '' || strlen($newPw) < 8 || strlen($newPw) > 128 || $confirmPw === '' || $newPw !== $confirmPw) {
        $_SESSION['pw_recovery']['nonce'] = bin2hex(random_bytes(16));
        setFlash('error', 'Please enter your security answer and ensure your new password (8–128 characters) matches confirmation.');
        header('Location: ../forgot-password.php');
        exit;
    }

    $targetId = (int) $rec['customer_id'];

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT id, security_answer_hash, recovery_code_hash, is_active FROM customers WHERE id = ? LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([$targetId]);
        $user = $stmt->fetch();

        $ansMatch = $user && (int) $user['is_active'] === 1 && !empty($user['security_answer_hash'])
            && password_verify($answer, (string) $user['security_answer_hash']);

        if (!$ansMatch) {
            $pdo->rollBack();
            recordLoginAttempt('reset', false);
            if (isLoginRateLimited('reset')) {
                unset($_SESSION['pw_recovery']);
                setFlash('error', 'Too many failed reset attempts. Please wait 15 minutes before trying again.');
            } else {
                $_SESSION['pw_recovery']['nonce'] = bin2hex(random_bytes(16));
                setFlash('error', 'The details provided could not be verified. Please check your security answer and try again.');
            }
            header('Location: ../forgot-password.php');
            exit;
        }

        // Generate new cryptographically secure 16-character Backup Code before updating DB
        $nextBackupCode = generateRecoveryCode();
        $nextBackupHash = password_hash($nextBackupCode, PASSWORD_DEFAULT);
        $nextPwHash     = password_hash($newPw, PASSWORD_DEFAULT);

        $upd = $pdo->prepare('UPDATE customers SET password_hash = ?, recovery_code_hash = ? WHERE id = ?');
        $upd->execute([$nextPwHash, $nextBackupHash, $targetId]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Password recovery failed: ' . $e->getMessage());
        setFlash('error', 'Unable to update your password right now. Please try again.');
        header('Location: ../forgot-password.php');
        exit;
    }

    // Old backup code was replaced only after commit succeeded; deliver new code once via server session
    recordLoginAttempt('reset', true);
    unset($_SESSION['pw_recovery']);
    logoutCustomer();

    $_SESSION['recovery_success_code'] = [
        'code'      => $nextBackupCode,
        'ua'        => getUserAgentHash(),
        'issued_at' => time(),
    ];

    header('Location: ../forgot-password.php?step=complete');
    exit;
}

// Every action below requires an active, authenticated customer session
$customer = requireCustomerLogin('../login.php');
$cid = (int) $customer['id'];

if ($action === 'update_profile') {
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $phone    = preg_replace('/\s+/', ' ', trim((string) ($_POST['phone'] ?? '')));
    if ($fullName === '' || !preg_match('/^[+0-9\s-]{8,20}$/', $phone)) {
        setFlash('error', 'Please enter a valid full name and mobile number.');
    } else {
        $pdo->prepare('UPDATE customers SET full_name = ?, phone = ? WHERE id = ?')->execute([$fullName, $phone, $cid]);
        $_SESSION['customer_auth']['name'] = $fullName;
        setFlash('success', 'Profile details updated.');
    }
    header('Location: ../account.php');
    exit;
}

if ($action === 'regenerate_recovery_key') {
    if (isLoginRateLimited('backup_code', 5, 900)) {
        setFlash('error', 'Too many backup code requests. Please wait 15 minutes before generating another code.');
        header('Location: ../account.php');
        exit;
    }
    recordLoginAttempt('backup_code', false);
    $newKey = generateRecoveryCode();
    $pdo->prepare('UPDATE customers SET recovery_code_hash = ? WHERE id = ?')->execute([
        password_hash($newKey, PASSWORD_DEFAULT),
        $cid,
    ]);
    $_SESSION['new_recovery_code'] = $newKey;
    setFlash('success', 'A new Account Backup Code has been created. Please save it in a safe place.');
    header('Location: ../account.php');
    exit;
}

if ($action === 'change_password') {
    if (isLoginRateLimited('password_change', 5, 900)) {
        setFlash('error', 'Too many password change attempts. Please wait 15 minutes before trying again.');
        header('Location: ../account.php');
        exit;
    }

    $currentPw = (string) ($_POST['current_password'] ?? '');
    $newPw     = (string) ($_POST['new_password'] ?? '');
    $confirmPw = (string) ($_POST['confirm_password'] ?? '');

    $stmt = $pdo->prepare('SELECT password_hash FROM customers WHERE id = ? LIMIT 1');
    $stmt->execute([$cid]);
    $hash = (string) $stmt->fetchColumn();

    if (!password_verify($currentPw, $hash)) {
        recordLoginAttempt('password_change', false);
        setFlash('error', 'Your current password is incorrect.');
        header('Location: ../account.php');
        exit;
    }
    if (strlen($newPw) < 8 || strlen($newPw) > 128) {
        setFlash('error', 'New password must be between 8 and 128 characters.');
        header('Location: ../account.php');
        exit;
    }
    if ($confirmPw === '' || $newPw !== $confirmPw) {
        setFlash('error', 'New password and confirmation do not match.');
        header('Location: ../account.php');
        exit;
    }

    $pdo->prepare('UPDATE customers SET password_hash = ? WHERE id = ?')->execute([password_hash($newPw, PASSWORD_DEFAULT), $cid]);
    recordLoginAttempt('password_change', true);
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }
    setFlash('success', 'Password changed successfully. Your previous password is no longer valid.');
    header('Location: ../account.php');
    exit;
}

if ($action === 'link_guest_order') {
    $orderNum = (string) ($_POST['order_number'] ?? '');
    $phone    = (string) ($_POST['customer_phone'] ?? '');
    $pincode  = (string) ($_POST['shipping_pincode'] ?? '');

    $res = linkGuestOrderByOwnershipVerification($customer, $orderNum, $phone, $pincode);
    setFlash($res['ok'] ? 'success' : 'error', $res['message']);
    header('Location: ../orders.php');
    exit;
}

if ($action === 'add_address') {
    $label     = mb_substr(trim((string) ($_POST['label'] ?? 'Home')), 0, 50);
    $recipient = mb_substr(trim((string) ($_POST['recipient_name'] ?? '')), 0, 120);
    $phone     = preg_replace('/\s+/', ' ', trim((string) ($_POST['phone'] ?? '')));
    $phoneDigits = preg_replace('/\D+/', '', $phone);
    $line1     = mb_substr(trim((string) ($_POST['address_line1'] ?? '')), 0, 255);
    $line2     = mb_substr(trim((string) ($_POST['address_line2'] ?? '')), 0, 255);
    $city      = mb_substr(trim((string) ($_POST['city'] ?? '')), 0, 100);
    $state     = mb_substr(trim((string) ($_POST['state'] ?? '')), 0, 100);
    $pincode   = trim((string) ($_POST['pincode'] ?? ''));
    $isDefault = isset($_POST['is_default']) ? 1 : 0;

    if ($recipient === '' || !preg_match('/^[+0-9\s\-]{10,20}$/', $phone) || strlen($phoneDigits) < 10 || $line1 === '' || $city === '' || $state === '' || !preg_match('/^[1-9][0-9]{5}$/', $pincode)) {
        setFlash('error', 'Please fill in all address fields with a valid 10+ digit phone number and 6-digit PIN code.');
        header('Location: ../account.php');
        exit;
    }

    $pdo->beginTransaction();
    try {
        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM customer_addresses WHERE customer_id = ?');
        $cntStmt->execute([$cid]);
        if ((int) $cntStmt->fetchColumn() === 0) {
            $isDefault = 1;
        }
        if ($isDefault === 1) {
            $pdo->prepare('UPDATE customer_addresses SET is_default = 0 WHERE customer_id = ?')->execute([$cid]);
        }
        $pdo->prepare(
            'INSERT INTO customer_addresses (customer_id, label, recipient_name, phone, address_line1, address_line2, city, state, pincode, is_default)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$cid, $label ?: 'Home', $recipient, $phone, $line1, $line2, $city, $state, $pincode, $isDefault]);
        $pdo->commit();
        setFlash('success', 'Delivery address saved.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Add address failed: ' . $e->getMessage());
        setFlash('error', 'Unable to save address. Please try again.');
    }
    header('Location: ../account.php');
    exit;
}

if ($action === 'edit_address') {
    $addrId    = (int) ($_POST['address_id'] ?? 0);
    $label     = mb_substr(trim((string) ($_POST['label'] ?? 'Home')), 0, 50);
    $recipient = mb_substr(trim((string) ($_POST['recipient_name'] ?? '')), 0, 120);
    $phone     = preg_replace('/\s+/', ' ', trim((string) ($_POST['phone'] ?? '')));
    $phoneDigits = preg_replace('/\D+/', '', $phone);
    $line1     = mb_substr(trim((string) ($_POST['address_line1'] ?? '')), 0, 255);
    $line2     = mb_substr(trim((string) ($_POST['address_line2'] ?? '')), 0, 255);
    $city      = mb_substr(trim((string) ($_POST['city'] ?? '')), 0, 100);
    $state     = mb_substr(trim((string) ($_POST['state'] ?? '')), 0, 100);
    $pincode   = trim((string) ($_POST['pincode'] ?? ''));

    if ($addrId <= 0 || $recipient === '' || !preg_match('/^[+0-9\s\-]{10,20}$/', $phone) || strlen($phoneDigits) < 10 || $line1 === '' || $city === '' || $state === '' || !preg_match('/^[1-9][0-9]{5}$/', $pincode)) {
        setFlash('error', 'Invalid address, mobile number, or 6-digit PIN code.');
        header('Location: ../account.php');
        exit;
    }

    // Strict ownership enforcement before update
    $ownCheck = $pdo->prepare('SELECT id FROM customer_addresses WHERE id = ? AND customer_id = ? LIMIT 1');
    $ownCheck->execute([$addrId, $cid]);
    if (!$ownCheck->fetch()) {
        renderFriendlyErrorPage(
            403,
            'Action Not Permitted',
            'This delivery address is not associated with your account.',
            '../account.php',
            'Back to My Account'
        );
    }

    $upd = $pdo->prepare(
        'UPDATE customer_addresses SET label=?, recipient_name=?, phone=?, address_line1=?, address_line2=?, city=?, state=?, pincode=?
         WHERE id = ? AND customer_id = ?'
    );
    $upd->execute([$label ?: 'Home', $recipient, $phone, $line1, $line2, $city, $state, $pincode, $addrId, $cid]);
    setFlash('success', 'Delivery address updated.');
    header('Location: ../account.php');
    exit;
}

if ($action === 'set_default_address') {
    $addrId = (int) ($_POST['address_id'] ?? 0);
    $check = $pdo->prepare('SELECT id FROM customer_addresses WHERE id = ? AND customer_id = ? LIMIT 1');
    $check->execute([$addrId, $cid]);
    if ($check->fetch()) {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE customer_addresses SET is_default = 0 WHERE customer_id = ?')->execute([$cid]);
        $pdo->prepare('UPDATE customer_addresses SET is_default = 1 WHERE id = ? AND customer_id = ?')->execute([$addrId, $cid]);
        $pdo->commit();
        setFlash('success', 'Default delivery address updated.');
    } else {
        renderFriendlyErrorPage(
            403,
            'Action Not Permitted',
            'This delivery address is not associated with your account.',
            '../account.php',
            'Back to My Account'
        );
    }
    header('Location: ../account.php');
    exit;
}

if ($action === 'delete_address') {
    $addrId = (int) ($_POST['address_id'] ?? 0);
    $del = $pdo->prepare('DELETE FROM customer_addresses WHERE id = ? AND customer_id = ?');
    $del->execute([$addrId, $cid]);
    if ($del->rowCount() === 0) {
        renderFriendlyErrorPage(
            403,
            'Action Not Permitted',
            'This delivery address is not associated with your account.',
            '../account.php',
            'Back to My Account'
        );
    }
    setFlash('success', 'Address removed.');
    header('Location: ../account.php');
    exit;
}

header('Location: ../account.php');
exit;
