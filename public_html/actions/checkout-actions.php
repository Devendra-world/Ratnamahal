<?php
/**
 * RatnaMahal Jewellery — Concurrency-Safe Checkout Processor
 *
 * Guarantees First Come, First Served inventory protection:
 * 1. Idempotency key prevents duplicate orders on double-clicks / retries.
 * 2. Releases any expired unverified Bank/UPI reservations safely before checking stock.
 * 3. Begins a MySQL InnoDB transaction with limited deadlock retry (SQLSTATE 40001 / 1213 / 1205).
 * 4. Locks product rows in deterministic product_id ASC order via SELECT ... FOR UPDATE.
 * 5. Reads latest stock & authoritative prices from MySQL (never trusts browser values).
 * 6. Rejects the entire order safely if ANY product has insufficient stock (zero partial deductions).
 * 7. Atomically deducts stock with WHERE id = ? AND department = 'imitation_gold' AND stock_qty >= ?
 *    and records auditable inventory_movements entries with UNIQUE event_key.
 * 8. Keeps manual Bank/UPI orders in verification_pending (never treats UTR as proof of payment).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
sendNoCacheHeaders();
requireValidCsrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../checkout.php');
    exit;
}

// Fail closed if InnoDB engines, inventory, idempotency, ledger, or FK schema readiness is incomplete (never expose DB details to customers)
$schemaReadiness = getInventorySchemaReadiness();
if (
    !$schemaReadiness['overall_ready']
    || !$schemaReadiness['engines_ready']
    || !$schemaReadiness['idempotency_ready']
    || !$schemaReadiness['ledger_ready']
) {
    error_log('Checkout blocked — incomplete inventory/engine/idempotency readiness: ' . implode('; ', $schemaReadiness['missing']));
    setFlash('error', 'Checkout is temporarily unavailable. Please try again shortly.');
    header('Location: ../checkout.php');
    exit;
}

// Safely release any expired unverified Bank/UPI reservations before validating stock
releaseExpiredUnverifiedReservations();

$pdo              = getDB();
$hadAuth          = !empty($_SESSION['customer_auth']);
$customer         = currentCustomer();
$hasGuestLinkCols = hasOrderGuestLinkColumns();

if ($hadAuth && !$customer) {
    setFlash('error', 'Your customer session expired or your account is inactive. Please sign in again.');
    header('Location: ../login.php');
    exit;
}

/**
 * Verifies whether an existing order matched by idempotency_key genuinely belongs
 * to the current authenticated customer or verified guest browser session.
 * Never assumes possession of an idempotency_key alone proves ownership.
 */
function isCheckoutOrderOwnedByCurrentSession(array $orderRow, ?array $customer, bool $hasGuestLinkCols): bool
{
    $orderId = (int) ($orderRow['id'] ?? 0);
    if ($orderId <= 0) {
        return false;
    }

    if ($customer !== null) {
        return $orderRow['customer_id'] !== null && (int) $orderRow['customer_id'] === (int) $customer['id'];
    }

    // Guest checkout: order must be unlinked (customer_id IS NULL) and owned by this browser session
    if ($orderRow['customer_id'] !== null) {
        return false;
    }

    startSecureSession();
    $guestOrderIds = array_map('intval', (array) ($_SESSION['recent_guest_orders'] ?? []));
    $inRecentList  = in_array($orderId, $guestOrderIds, true);

    if ($hasGuestLinkCols && !empty($orderRow['guest_claim_token_hash'])) {
        $sessionToken = (string) ($_SESSION['guest_order_claim_tokens'][$orderId] ?? '');
        if ($sessionToken === '') {
            return false;
        }
        return hash_equals((string) $orderRow['guest_claim_token_hash'], hash('sha256', $sessionToken));
    }

    return $inRecentList;
}

/**
 * Looks up an existing order by idempotency_key and handles it safely:
 * - If owned by current customer/guest session -> redirects to order detail (legitimate retry).
 * - If NOT owned by current session -> NEVER exposes order ID/number and NEVER creates a duplicate order;
 *   rotates session idempotency key and redirects safely with a generic message.
 */
function handleExistingIdempotencyOrder(PDO $pdo, string $idempKey, ?array $customer, bool $hasGuestLinkCols): void
{
    $selectSql = $hasGuestLinkCols
        ? 'SELECT id, order_number, customer_id, guest_claim_token_hash FROM orders WHERE idempotency_key = ? LIMIT 1'
        : 'SELECT id, order_number, customer_id FROM orders WHERE idempotency_key = ? LIMIT 1';
    $dupStmt = $pdo->prepare($selectSql);
    $dupStmt->execute([$idempKey]);
    $existingOrder = $dupStmt->fetch();

    if (!$existingOrder) {
        return;
    }

    if (isCheckoutOrderOwnedByCurrentSession($existingOrder, $customer, $hasGuestLinkCols)) {
        $existingOrderId = (int) $existingOrder['id'];
        unset($_SESSION['checkout_idempotency_key']);
        if ($customer === null) {
            $_SESSION['recent_guest_orders'] = array_slice(
                array_values(array_unique(array_merge([$existingOrderId], (array) ($_SESSION['recent_guest_orders'] ?? [])))),
                0,
                10
            );
        }
        setFlash('success', 'Order ' . $existingOrder['order_number'] . ' was already placed.');
        header('Location: ../order-detail.php?id=' . $existingOrderId);
        exit;
    }

    // Ownership could not be verified: never leak order details or create another order
    error_log('Checkout idempotency ownership verification failed for key prefix ' . substr($idempKey, 0, 8));
    $_SESSION['checkout_idempotency_key'] = bin2hex(random_bytes(24));
    setFlash('warning', 'This checkout request has already been processed or expired. Please review your shopping bag before retrying.');
    header('Location: ../cart.php');
    exit;
}

// Mandatory idempotency key check (never silently disables duplicate checkout protection)
$rawIdempKey = trim((string) ($_POST['idempotency_key'] ?? ''));
$idempKey    = preg_match('/^[a-f0-9]{32,64}$/i', $rawIdempKey) ? strtolower($rawIdempKey) : null;
$hasIdempCol = isCheckoutIdempotencyReady();

if (!$hasIdempCol) {
    error_log('Checkout blocked — checkout idempotency schema or unique index unavailable.');
    setFlash('error', 'Checkout is temporarily unavailable. Please try again shortly.');
    header('Location: ../checkout.php');
    exit;
}

if ($idempKey === null) {
    $_SESSION['checkout_idempotency_key'] = bin2hex(random_bytes(24));
    setFlash('warning', 'Your checkout session expired. Please refresh and submit your order again.');
    header('Location: ../checkout.php');
    exit;
}

handleExistingIdempotencyOrder($pdo, $idempKey, $customer, $hasGuestLinkCols);

$cartId = getOrCreateCartId();

$name        = mb_substr(trim((string) ($_POST['customer_name'] ?? '')), 0, 120);
$phone       = preg_replace('/\s+/', ' ', trim((string) ($_POST['customer_phone'] ?? '')));
$phoneDigits = preg_replace('/\D+/', '', (string) $phone);
$email       = strtolower(trim((string) ($_POST['customer_email'] ?? '')));
$address     = mb_substr(trim((string) ($_POST['shipping_address'] ?? '')), 0, 500);
$city        = mb_substr(trim((string) ($_POST['shipping_city'] ?? '')), 0, 100);
$state       = mb_substr(trim((string) ($_POST['shipping_state'] ?? '')), 0, 100);
$pincode     = trim((string) ($_POST['shipping_pincode'] ?? ''));
$notes       = mb_substr(trim((string) ($_POST['customer_notes'] ?? '')), 0, 500);
$method      = ($_POST['payment_method'] ?? 'cod') === 'bank_upi' ? 'bank_upi' : 'cod';
$utr         = strtoupper(trim((string) ($_POST['transaction_reference'] ?? '')));

if (
    mb_strlen($name) < 2 ||
    !preg_match('/^[+0-9\s\-]{10,20}$/', (string) $phone) ||
    strlen((string) $phoneDigits) < 10 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    mb_strlen($address) < 6 ||
    mb_strlen($city) < 2 ||
    mb_strlen($state) < 2 ||
    !preg_match('/^[1-9][0-9]{5}$/', $pincode)
) {
    setFlash('error', 'Please fill in valid delivery details, a 10+ digit mobile number, and a valid 6-digit PIN code.');
    header('Location: ../checkout.php');
    exit;
}

if ($method === 'bank_upi' && !preg_match('/^[A-Z0-9\-\/]{6,64}$/', $utr)) {
    setFlash('error', 'Please enter a valid alphanumeric UTR or Bank Transaction Reference (6–64 characters) for manual payment verification.');
    header('Location: ../checkout.php');
    exit;
}

$hasInvCols       = hasOrderInventoryColumns();
$freeThreshold    = (float) getSetting('free_shipping_threshold', '15000');
$stdShipping      = (float) getSetting('standard_shipping_charge', '250');
$upiExpiryHours   = max(0, (int) getSetting('upi_reservation_expiry_hours', '48'));

$maxRetries = 3;

for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
    try {
        $pdo->beginTransaction();

        // Lock cart header & read current cart items inside the transaction
        $cartLock = $pdo->prepare('SELECT id, coupon_code FROM carts WHERE id = ? FOR UPDATE');
        $cartLock->execute([$cartId]);
        $cartRow = $cartLock->fetch();
        if (!$cartRow) {
            throw new RuntimeException('Your shopping bag is empty.');
        }

        $ciStmt = $pdo->prepare(
            'SELECT ci.id AS cart_item_id, ci.product_id, ci.quantity
             FROM cart_items ci
             WHERE ci.cart_id = ?
             ORDER BY ci.product_id ASC, ci.id ASC'
        );
        $ciStmt->execute([$cartId]);
        $cartRows = $ciStmt->fetchAll();

        if (empty($cartRows)) {
            throw new RuntimeException('Your shopping bag is empty.');
        }

        // Aggregate requested quantities per product_id in ascending order (deadlock prevention)
        $requestedByProduct = [];
        foreach ($cartRows as $cr) {
            $pid = (int) $cr['product_id'];
            $qty = (int) $cr['quantity'];
            if ($pid <= 0 || $qty < 1) {
                throw new RuntimeException('Your bag contains an invalid item quantity. Please review your bag.');
            }
            $requestedByProduct[$pid] = ($requestedByProduct[$pid] ?? 0) + $qty;
        }
        ksort($requestedByProduct, SORT_NUMERIC);

        // Lock every ordered product row in ascending ID order & read authoritative MySQL prices and stock
        $lockProd = $pdo->prepare(
            'SELECT p.id, p.name, p.sku, p.department, p.price, p.gst_percent,
                    p.stock_qty, p.availability_status, p.is_active,
                    p.gold_purity, p.net_gold_weight_grams, p.plating_type, p.imitation_weight_grams,
                    (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image
             FROM products p
             WHERE p.id = ?
             FOR UPDATE'
        );

        $lockedItems = [];
        $subtotal    = 0.0;

        foreach ($requestedByProduct as $pid => $qtyOrdered) {
            $lockProd->execute([$pid]);
            $dbProd = $lockProd->fetch();
            if (!$dbProd || (int) $dbProd['is_active'] !== 1) {
                throw new RuntimeException('One of the selected items is no longer available in our store.');
            }
            if (isMadeToOrderGold($dbProd)) {
                throw new RuntimeException($dbProd['name'] . ' is a Made-to-Order original gold creation and must be ordered via a quote enquiry.');
            }

            $availStock = max(0, (int) $dbProd['stock_qty']);
            if ($availStock < $qtyOrdered) {
                $stockMsg = $availStock <= 0
                    ? '"' . $dbProd['name'] . '" is now out of stock.'
                    : 'Only ' . $availStock . ' unit(s) of "' . $dbProd['name'] . '" remain in stock (you requested ' . $qtyOrdered . ').';
                throw new RuntimeException('Insufficient stock: ' . $stockMsg . ' Please update your shopping bag.');
            }

            $unitPrice = round((float) $dbProd['price'], 2);
            if ($unitPrice <= 0) {
                throw new RuntimeException('Pricing for "' . $dbProd['name'] . '" is currently unavailable. Please contact support.');
            }

            $lineTotal = round($unitPrice * $qtyOrdered, 2);
            $subtotal += $lineTotal;

            $lockedItems[] = [
                'product_id'             => $pid,
                'name'                   => (string) $dbProd['name'],
                'sku'                    => (string) $dbProd['sku'],
                'department'             => (string) $dbProd['department'],
                'gold_purity'            => $dbProd['gold_purity'] ?? null,
                'net_gold_weight_grams'  => $dbProd['net_gold_weight_grams'] ?? null,
                'plating_type'           => $dbProd['plating_type'] ?? null,
                'imitation_weight_grams' => $dbProd['imitation_weight_grams'] ?? null,
                'primary_image'          => $dbProd['primary_image'] ?? null,
                'unit_price'             => $unitPrice,
                'gst_percent'            => (float) ($dbProd['gst_percent'] ?? 3.0),
                'quantity'               => $qtyOrdered,
                'line_total'             => $lineTotal,
            ];
        }

        $subtotal = round($subtotal, 2);

        // Authoritative coupon validation & lock inside transaction
        $discount      = 0.0;
        $appliedCoupon = null;
        $couponCodeRaw = strtoupper(trim((string) ($cartRow['coupon_code'] ?? '')));

        if ($couponCodeRaw !== '' && $subtotal > 0) {
            $cLock = $pdo->prepare('SELECT * FROM coupons WHERE code = ? FOR UPDATE');
            $cLock->execute([$couponCodeRaw]);
            $cRow = $cLock->fetch();
            $today = date('Y-m-d');

            if (
                !$cRow ||
                (int) $cRow['is_active'] !== 1 ||
                (!empty($cRow['valid_from']) && $today < $cRow['valid_from']) ||
                (!empty($cRow['valid_until']) && $today > $cRow['valid_until']) ||
                ($cRow['usage_limit'] !== null && (int) $cRow['used_count'] >= (int) $cRow['usage_limit']) ||
                $subtotal < (float) $cRow['min_order_amount']
            ) {
                throw new RuntimeException('The applied coupon is no longer valid or has reached its redemption limit. Please update your bag.');
            }

            $eligibleSubtotal = 0.0;
            foreach ($lockedItems as $it) {
                if ($cRow['applicable_department'] === 'all' || $cRow['applicable_department'] === $it['department']) {
                    $eligibleSubtotal += (float) $it['line_total'];
                }
            }
            if ($eligibleSubtotal <= 0) {
                throw new RuntimeException('The applied coupon does not apply to the items in your bag. Please update your bag.');
            }

            if ($cRow['discount_type'] === 'percentage') {
                $discount = round($eligibleSubtotal * ((float) $cRow['discount_value'] / 100), 2);
                if ($cRow['max_discount_amount'] !== null) {
                    $discount = min($discount, (float) $cRow['max_discount_amount']);
                }
            } else {
                $discount = min($eligibleSubtotal, (float) $cRow['discount_value']);
            }
            $discount      = round(max(0.0, $discount), 2);
            $appliedCoupon = $cRow;
        }

        // Allocate discount proportionally & compute authoritative line GST
        $eligibleTotal = 0.0;
        $eligibleCount = 0;
        if ($discount > 0 && $appliedCoupon) {
            foreach ($lockedItems as $it) {
                if ($appliedCoupon['applicable_department'] === 'all' || $appliedCoupon['applicable_department'] === $it['department']) {
                    $eligibleTotal += (float) $it['line_total'];
                    $eligibleCount++;
                }
            }
        }

        $taxTotal      = 0.0;
        $remainingDisc = $discount;
        $eligibleSeen  = 0;

        foreach ($lockedItems as &$it) {
            $itemDisc = 0.0;
            if (
                $discount > 0 &&
                $eligibleTotal > 0 &&
                $appliedCoupon &&
                ($appliedCoupon['applicable_department'] === 'all' || $appliedCoupon['applicable_department'] === $it['department'])
            ) {
                $eligibleSeen++;
                if ($eligibleSeen === $eligibleCount) {
                    $itemDisc = min((float) $it['line_total'], max(0.0, round($remainingDisc, 2)));
                } else {
                    $itemDisc = min((float) $it['line_total'], round($discount * ((float) $it['line_total'] / $eligibleTotal), 2));
                    $remainingDisc -= $itemDisc;
                }
            }
            $taxableLine    = max(0.0, round((float) $it['line_total'] - $itemDisc, 2));
            $it['line_tax'] = round($taxableLine * ((float) $it['gst_percent'] / 100), 2);
            $taxTotal      += $it['line_tax'];
        }
        unset($it);

        $taxTotal       = round($taxTotal, 2);
        $shippingCharge = ($subtotal === 0.0 || $subtotal >= $freeThreshold) ? 0.0 : round($stdShipping, 2);
        $grandTotal     = max(0.0, round($subtotal - $discount + $taxTotal + $shippingCharge, 2));

        // Build authoritative order record (Bank/UPI ALWAYS starts as verification_pending — never auto-verified)
        $orderNumber     = 'RM-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $payStatus       = ($method === 'bank_upi') ? 'verification_pending' : 'pending';
        $guestClaimToken = $customer ? null : bin2hex(random_bytes(32));
        $guestClaimHash  = $guestClaimToken !== null ? hash('sha256', $guestClaimToken) : null;
        $resExpiresAt    = ($method === 'bank_upi' && $upiExpiryHours > 0)
            ? date('Y-m-d H:i:s', time() + ($upiExpiryHours * 3600))
            : null;

        $cols = [
            'order_number', 'customer_id', 'customer_name', 'customer_email', 'customer_phone',
            'shipping_address', 'shipping_city', 'shipping_state', 'shipping_pincode',
            'subtotal', 'discount_amount', 'coupon_code', 'tax_amount', 'shipping_charge', 'total_amount',
            'payment_method', 'payment_status', 'order_status', 'customer_notes',
        ];
        $vals = [
            $orderNumber,
            $customer ? (int) $customer['id'] : null,
            $name,
            $email,
            $phone,
            $address,
            $city,
            $state,
            $pincode,
            $subtotal,
            $discount,
            $appliedCoupon['code'] ?? null,
            $taxTotal,
            $shippingCharge,
            $grandTotal,
            $method,
            $payStatus,
            'pending',
            $notes,
        ];

        if ($hasIdempCol && $idempKey !== null) {
            $cols[] = 'idempotency_key';
            $vals[] = $idempKey;
        }
        if ($hasGuestLinkCols) {
            $cols[] = 'guest_claim_token_hash';
            $vals[] = $guestClaimHash;
        }
        if ($hasInvCols) {
            $cols[] = 'stock_state';
            $vals[] = 'deducted';
            $cols[] = 'stock_cycle';
            $vals[] = 1;
            $cols[] = 'reservation_expires_at';
            $vals[] = $resExpiresAt;
        }

        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $colSql       = implode(', ', $cols);
        $insOrder     = $pdo->prepare("INSERT INTO orders ({$colSql}) VALUES ({$placeholders})");
        $insOrder->execute($vals);
        $orderId = (int) $pdo->lastInsertId();

        // Insert immutable order item snapshots
        $insItem = $pdo->prepare(
            'INSERT INTO order_items (
                order_id, product_id, product_name_snapshot, sku_snapshot, department_snapshot,
                purity_or_material_snapshot, weight_snapshot, image_snapshot,
                unit_price, gst_percent, tax_amount, quantity, line_total
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($lockedItems as $item) {
            $specSnapshot   = $item['plating_type'] ?: 'Imitation Gold';
            $weightSnapshot = $item['imitation_weight_grams'] ? $item['imitation_weight_grams'] . 'g' : null;
            $insItem->execute([
                $orderId,
                $item['product_id'],
                $item['name'],
                $item['sku'],
                $item['department'],
                $specSnapshot,
                $weightSnapshot,
                $item['primary_image'],
                $item['unit_price'],
                $item['gst_percent'],
                $item['line_tax'],
                $item['quantity'],
                $item['line_total'],
            ]);
        }

        // Conditional atomic stock deduction + auditable inventory_movements ledger
        deductOrderStockInTransaction(
            $pdo,
            $orderId,
            $lockedItems,
            1,
            'order_deduction',
            'Checkout order ' . $orderNumber . ' (' . strtoupper($method) . ')',
            null,
            $customer ? (int) $customer['id'] : null
        );

        // Record payment intent / UTR reference (strictly verification_status = "pending")
        $insPay = $pdo->prepare(
            'INSERT INTO payments (order_id, payment_method, amount, transaction_reference, payer_name, verification_status)
             VALUES (?, ?, ?, ?, ?, "pending")'
        );
        $insPay->execute([
            $orderId,
            $method,
            $grandTotal,
            $method === 'bank_upi' ? $utr : null,
            $name,
        ]);

        // Atomic coupon usage increment with usage_limit guard
        if ($appliedCoupon !== null) {
            $cUpd = $pdo->prepare(
                'UPDATE coupons
                 SET used_count = used_count + 1
                 WHERE id = ? AND (usage_limit IS NULL OR used_count < usage_limit)'
            );
            $cUpd->execute([(int) $appliedCoupon['id']]);
            if ($cUpd->rowCount() !== 1) {
                throw new RuntimeException('The applied coupon just reached its redemption limit. Please remove it and retry.');
            }
            $pdo->prepare('INSERT INTO coupon_usage (coupon_id, order_id, customer_id, discount_applied) VALUES (?, ?, ?, ?)')->execute([
                (int) $appliedCoupon['id'],
                $orderId,
                $customer ? (int) $customer['id'] : null,
                $discount,
            ]);
        }

        // Clear cart only after all operations succeed
        $pdo->prepare('DELETE FROM cart_items WHERE cart_id = ?')->execute([$cartId]);
        $pdo->prepare('UPDATE carts SET coupon_code = NULL WHERE id = ?')->execute([$cartId]);

        $pdo->commit();

        unset($_SESSION['checkout_idempotency_key']);

        $msg = $method === 'bank_upi'
            ? "Order {$orderNumber} received! Your UTR reference ({$utr}) is logged for manual payment verification — stock is reserved while our team verifies your transfer."
            : "Order {$orderNumber} placed with Cash on Delivery. Our team will review and process your order.";
        setFlash('success', $msg);

        if (!$customer) {
            $_SESSION['recent_guest_orders'] = array_slice(
                array_values(array_unique(array_merge([$orderId], $_SESSION['recent_guest_orders'] ?? []))),
                0,
                10
            );
            if ($guestClaimToken !== null) {
                if (!is_array($_SESSION['guest_order_claim_tokens'] ?? null)) {
                    $_SESSION['guest_order_claim_tokens'] = [];
                }
                $_SESSION['guest_order_claim_tokens'][$orderId] = $guestClaimToken;
                if (count($_SESSION['guest_order_claim_tokens']) > 10) {
                    $_SESSION['guest_order_claim_tokens'] = array_slice($_SESSION['guest_order_claim_tokens'], -10, null, true);
                }
            }
        }

        header('Location: ../order-detail.php?id=' . $orderId);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        // Handle concurrent duplicate idempotency_key insert safely WITH strict ownership verification
        if ($idempKey !== null && $hasIdempCol && isDuplicateKeyException($e)) {
            handleExistingIdempotencyOrder($pdo, $idempKey, $customer, $hasGuestLinkCols);
        }

        // Retry transient InnoDB deadlock / lock-wait timeout up to $maxRetries times
        if ($attempt < $maxRetries && isRetryableDeadlockException($e)) {
            usleep(120000 * $attempt);
            continue;
        }

        if ($e instanceof InventoryLedgerUnavailableException) {
            error_log('Checkout blocked — inventory audit ledger unavailable: ' . $e->getMessage());
            setFlash('error', 'Unable to place your order right now. Please try again shortly.');
            header('Location: ../checkout.php');
            exit;
        }

        if (!($e instanceof RuntimeException)) {
            error_log('Checkout failed: ' . $e->getMessage());
        }
        setFlash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Unable to place order right now. Please try again.');
        header('Location: ../checkout.php');
        exit;
    }
}
