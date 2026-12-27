<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
sendNoCacheHeaders();

$isAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
    || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');

function sendCartJson(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($isAjax) {
        sendCartJson(['ok' => false, 'error' => 'Invalid request method.'], 405);
    }
    header('Location: ../cart.php');
    exit;
}

if (!verifyCsrfToken()) {
    if ($isAjax) {
        sendCartJson(['ok' => false, 'error' => 'Your session expired. Please refresh the page and try again.'], 403);
    }
    requireValidCsrf();
}

$pdo    = getDB();
$action = (string) ($_POST['action'] ?? '');
$cartId = getOrCreateCartId();

if ($action === 'add') {
    $productId = (int) ($_POST['product_id'] ?? 0);
    $qty       = max(1, (int) ($_POST['quantity'] ?? 1));

    $stmt = $pdo->prepare('SELECT id, stock_qty, name, slug, department FROM products WHERE id = ? AND is_active = 1 LIMIT 1');
    $stmt->execute([$productId]);
    $product = $stmt->fetch();

    if (!$product) {
        if ($isAjax) {
            sendCartJson(['ok' => false, 'error' => 'This piece is currently unavailable.'], 404);
        }
        setFlash('error', 'This piece is currently unavailable.');
        header('Location: ../shop.php');
        exit;
    }

    if (isMadeToOrderGold($product)) {
        $msg = $product['name'] . ' is crafted Made to Order in original gold. Please submit a quote enquiry on the design page.';
        $redir = 'product.php?slug=' . urlencode($product['slug']) . '#designEnquirySection';
        if ($isAjax) {
            sendCartJson(['ok' => false, 'is_made_to_order' => true, 'error' => $msg, 'redirect' => $redir], 422);
        }
        setFlash('warning', $msg);
        header('Location: ../' . $redir);
        exit;
    }

    if ((int) $product['stock_qty'] <= 0) {
        if ($isAjax) {
            sendCartJson(['ok' => false, 'error' => 'This piece is currently out of stock.'], 422);
        }
        setFlash('error', 'This piece is currently unavailable.');
        header('Location: ../shop.php');
        exit;
    }

    $maxStock = (int) $product['stock_qty'];
    $existStmt = $pdo->prepare('SELECT id, quantity FROM cart_items WHERE cart_id = ? AND product_id = ? AND variant_label = "" LIMIT 1');
    $existStmt->execute([$cartId, $productId]);
    $existing = $existStmt->fetch();
    $capped = false;

    if ($existing) {
        $requested = (int) $existing['quantity'] + $qty;
        $newQty    = min($maxStock, $requested);
        $capped    = $requested > $maxStock;
        $pdo->prepare('UPDATE cart_items SET quantity = ? WHERE id = ? AND cart_id = ?')->execute([$newQty, (int) $existing['id'], $cartId]);
    } else {
        $capped    = $qty > $maxStock;
        $insertQty = min($maxStock, $qty);
        $pdo->prepare('INSERT INTO cart_items (cart_id, product_id, variant_label, quantity) VALUES (?, ?, "", ?)')->execute([$cartId, $productId, $insertQty]);
    }

    $itemCount = getCartItemCount();
    $buyNow    = !empty($_POST['buy_now']);
    $msg = $capped
        ? "{$product['name']} added up to the maximum available stock ({$maxStock})."
        : ($product['name'] . ' added to your shopping bag.');

    if ($isAjax) {
        sendCartJson([
            'ok'           => true,
            'capped'       => $capped,
            'item_count'   => $itemCount,
            'product_id'   => $productId,
            'product_name' => $product['name'],
            'message'      => $msg,
            'redirect'     => $buyNow ? 'checkout.php' : 'cart.php',
        ]);
    }

    if ($buyNow) {
        if ($capped) {
            setFlash('warning', "Only {$maxStock} piece(s) of {$product['name']} available in stock.");
        }
        header('Location: ../checkout.php');
        exit;
    }
    if ($capped) {
        setFlash('warning', $msg);
    } else {
        setFlash('success', $msg);
    }
    header('Location: ../cart.php');
    exit;
}

if ($action === 'update') {
    $itemId   = (int) ($_POST['cart_item_id'] ?? 0);
    $rawQty   = $_POST['quantity'] ?? null;
    $isValidInt = is_string($rawQty) || is_int($rawQty) ? (preg_match('/^-?\d+$/', trim((string) $rawQty)) === 1) : false;
    $reqQty   = $isValidInt ? (int) $rawQty : 0;

    $stmt = $pdo->prepare(
        'SELECT ci.id, ci.quantity AS current_qty, p.stock_qty, p.name, p.department
         FROM cart_items ci
         INNER JOIN products p ON p.id = ci.product_id
         WHERE ci.id = ? AND ci.cart_id = ? AND p.is_active = 1 LIMIT 1'
    );
    $stmt->execute([$itemId, $cartId]);
    $row = $stmt->fetch();

    if (!$row) {
        if ($isAjax) {
            sendCartJson(['ok' => false, 'error' => 'This item is no longer in your shopping bag. Please refresh.'], 404);
        }
        header('Location: ../cart.php');
        exit;
    }

    if (isMadeToOrderGold($row)) {
        $pdo->prepare('DELETE FROM cart_items WHERE id = ? AND cart_id = ?')->execute([$itemId, $cartId]);
        $msg = $row['name'] . ' is Made to Order and has been removed from the fixed-price bag. Please use Enquire About Design on its product page.';
        if ($isAjax) {
            sendCartJson(['ok' => false, 'removed' => true, 'error' => $msg], 422);
        }
        setFlash('warning', $msg);
        header('Location: ../cart.php');
        exit;
    }

    $avail = max(0, (int) $row['stock_qty']);
    $currentQty = max(1, (int) $row['current_qty']);

    if ($avail <= 0) {
        $pdo->prepare('DELETE FROM cart_items WHERE id = ? AND cart_id = ?')->execute([$itemId, $cartId]);
        $msg = $row['name'] . ' is currently out of stock and has been removed from your bag.';
        if ($isAjax) {
            $summary = calculateCartSummary();
            sendCartJson([
                'ok'           => false,
                'removed'      => true,
                'error'        => $msg,
                'item_count'   => $summary['item_count'],
                'summary'      => [
                    'subtotal_formatted'  => formatINR($summary['subtotal']),
                    'discount'            => $summary['discount'],
                    'discount_formatted'  => formatINR($summary['discount']),
                    'coupon_code'         => $summary['coupon']['code'] ?? '',
                    'coupon_notice'       => $summary['coupon_notice'] ?? '',
                    'tax_formatted'       => formatINR($summary['tax_total']),
                    'shipping_formatted'  => $summary['shipping_charge'] > 0 ? formatINR($summary['shipping_charge']) : 'Complimentary',
                    'grand_total_formatted' => formatINR($summary['grand_total']),
                    'has_stock_issue'     => $summary['has_stock_issue'],
                ],
            ], 422);
        }
        setFlash('error', $msg);
        header('Location: ../cart.php');
        exit;
    }

    if ($reqQty < 1) {
        $msg = 'Quantity must be at least 1.';
        if ($isAjax) {
            sendCartJson([
                'ok'           => false,
                'error'        => $msg,
                'item_qty'     => min($currentQty, $avail),
                'item_stock'   => $avail,
            ], 422);
        }
        setFlash('error', $msg);
        header('Location: ../cart.php');
        exit;
    }

    $rejectedOverStock = false;
    if ($reqQty > $avail) {
        $rejectedOverStock = true;
        $safeQty = $avail;
    } else {
        $safeQty = $reqQty;
    }

    if ($safeQty !== $currentQty) {
        $pdo->prepare('UPDATE cart_items SET quantity = ? WHERE id = ? AND cart_id = ?')->execute([$safeQty, $itemId, $cartId]);
    }

    $summary = calculateCartSummary();
    $lineTotalFormatted = '';
    foreach ($summary['items'] as $it) {
        if ((int) $it['cart_item_id'] === $itemId) {
            $lineTotalFormatted = formatINR($it['line_total']);
            break;
        }
    }

    if ($isAjax) {
        $msg = $rejectedOverStock
            ? "Only {$avail} piece(s) available in stock."
            : 'Quantity updated.';
        sendCartJson([
            'ok'                 => !$rejectedOverStock,
            'clamped'            => $rejectedOverStock,
            'message'            => $msg,
            'error'              => $rejectedOverStock ? $msg : null,
            'cart_item_id'       => $itemId,
            'item_qty'           => $safeQty,
            'item_stock'         => $avail,
            'line_total_formatted' => $lineTotalFormatted,
            'item_count'         => $summary['item_count'],
            'summary'            => [
                'subtotal_formatted'    => formatINR($summary['subtotal']),
                'discount'              => $summary['discount'],
                'discount_formatted'    => formatINR($summary['discount']),
                'coupon_code'           => $summary['coupon']['code'] ?? '',
                'coupon_notice'         => $summary['coupon_notice'] ?? '',
                'tax_formatted'         => formatINR($summary['tax_total']),
                'shipping_formatted'    => $summary['shipping_charge'] > 0 ? formatINR($summary['shipping_charge']) : 'Complimentary',
                'grand_total_formatted' => formatINR($summary['grand_total']),
                'has_stock_issue'       => $summary['has_stock_issue'],
            ],
        ], $rejectedOverStock ? 422 : 200);
    }

    if ($rejectedOverStock) {
        setFlash('warning', "Only {$avail} piece(s) available for {$row['name']}; quantity adjusted.");
    } else {
        setFlash('success', 'Bag quantity updated.');
    }
    header('Location: ../cart.php');
    exit;
}

if ($action === 'remove') {
    $itemId = (int) ($_POST['cart_item_id'] ?? 0);
    $pdo->prepare('DELETE FROM cart_items WHERE id = ? AND cart_id = ?')->execute([$itemId, $cartId]);
    setFlash('success', 'Item removed from bag.');
    header('Location: ../cart.php');
    exit;
}

if ($action === 'apply_coupon') {
    $code = strtoupper(trim((string) ($_POST['coupon_code'] ?? '')));
    if ($code === '') {
        $pdo->prepare('UPDATE carts SET coupon_code = NULL WHERE id = ?')->execute([$cartId]);
        setFlash('success', 'Coupon cleared.');
        header('Location: ../cart.php');
        exit;
    }

    $summary = calculateCartSummary();
    $eval = evaluateCouponForCart($code, $summary['items'], $summary['subtotal']);
    if ($eval['valid']) {
        $pdo->prepare('UPDATE carts SET coupon_code = ? WHERE id = ?')->execute([$code, $cartId]);
        setFlash('success', 'Privilege code ' . $code . ' applied.');
    } else {
        setFlash('error', $eval['error']);
    }
    header('Location: ../cart.php');
    exit;
}

header('Location: ../cart.php');
exit;
