<?php
/**
 * RatnaMahal Jewellery — Authenticated Customer Order Actions
 * Supports safe, ownership-verified, transaction-locked, idempotent cancellation
 * of eligible pending orders (never cancels shipped/delivered/verified orders or double-restores stock).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
sendNoCacheHeaders();
requireValidCsrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../orders.php');
    exit;
}

$customer = requireCustomerLogin('../login.php');
$action   = (string) ($_POST['action'] ?? '');
$orderId  = (int) ($_POST['order_id'] ?? 0);

if ($action !== 'cancel_order' || $orderId <= 0) {
    setFlash('error', 'Invalid order request.');
    header('Location: ../orders.php');
    exit;
}

if (!isInventoryAuditReady()) {
    $readiness = getInventorySchemaReadiness();
    error_log('Customer order cancellation blocked — incomplete inventory schema: ' . implode(', ', $readiness['missing']));
    setFlash('error', 'Unable to cancel this order right now. Please contact support.');
    header('Location: ../order-detail.php?id=' . $orderId);
    exit;
}

$pdo        = getDB();
$hasInvCols = true; // Verified by isInventoryAuditReady() above
$maxRetries = 3;

for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
    try {
        $pdo->beginTransaction();

        // Strict ownership check + row-level lock prevents IDOR and duplicate concurrent cancellation
        $stmt = $pdo->prepare(
            'SELECT id, order_number, customer_id, order_status, payment_status, stock_state, stock_cycle
             FROM orders
             WHERE id = ? AND customer_id = ?
             FOR UPDATE'
        );
        $stmt->execute([$orderId, (int) $customer['id']]);
        $order = $stmt->fetch();

        if (!$order) {
            $pdo->rollBack();
            setFlash('error', 'Order not found in your account.');
            header('Location: ../orders.php');
            exit;
        }

        $curStatus = (string) $order['order_status'];
        $curPay    = (string) $order['payment_status'];

        if (in_array($curStatus, ['cancelled', 'returned'], true)) {
            $pdo->rollBack();
            setFlash('warning', 'Order ' . $order['order_number'] . ' has already been cancelled.');
            header('Location: ../order-detail.php?id=' . $orderId);
            exit;
        }

        if ($curStatus !== 'pending') {
            $pdo->rollBack();
            setFlash('error', 'Orders that are already ' . $curStatus . ' cannot be cancelled online. Please contact our Imitation Jewellery team for assistance.');
            header('Location: ../order-detail.php?id=' . $orderId);
            exit;
        }

        if ($curPay === 'verified') {
            $pdo->rollBack();
            setFlash('error', 'This order has verified payment. Please contact our support team to arrange cancellation and refund.');
            header('Location: ../order-detail.php?id=' . $orderId);
            exit;
        }

        $stockState = $hasInvCols ? (string) ($order['stock_state'] ?? 'legacy_unverified') : 'legacy_unverified';
        $stockCycle = $hasInvCols ? max(1, (int) ($order['stock_cycle'] ?? 1)) : 1;

        if ($stockState === 'deducted') {
            restoreOrderStockInTransaction(
                $pdo,
                $orderId,
                $stockCycle,
                'order_cancellation_restore',
                'Customer cancelled pending order ' . $order['order_number'],
                null,
                (int) $customer['id']
            );
        }

        if ($hasInvCols) {
            $pdo->prepare(
                "UPDATE orders
                 SET order_status = 'cancelled',
                     stock_state = CASE WHEN stock_state = 'deducted' THEN 'restored' ELSE stock_state END,
                     reservation_expires_at = NULL
                 WHERE id = ? AND customer_id = ? AND order_status = 'pending'"
            )->execute([$orderId, (int) $customer['id']]);
        } else {
            $pdo->prepare(
                "UPDATE orders
                 SET order_status = 'cancelled'
                 WHERE id = ? AND customer_id = ? AND order_status = 'pending'"
            )->execute([$orderId, (int) $customer['id']]);
        }

        $pdo->prepare(
            "UPDATE payments
             SET verification_status = 'rejected',
                 remarks = COALESCE(remarks, 'Order cancelled by customer prior to dispatch')
             WHERE order_id = ? AND verification_status = 'pending'"
        )->execute([$orderId]);

        $pdo->commit();
        setFlash('success', 'Order ' . $order['order_number'] . ' has been cancelled.');
        header('Location: ../order-detail.php?id=' . $orderId);
        exit;
    } catch (InventoryLedgerUnavailableException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Customer order cancellation blocked — inventory audit ledger unavailable: ' . $e->getMessage());
        setFlash('error', 'Unable to cancel this order right now. Please contact support.');
        header('Location: ../order-detail.php?id=' . $orderId);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($attempt < $maxRetries && isRetryableDeadlockException($e)) {
            usleep(100000 * $attempt);
            continue;
        }
        error_log('Customer order cancellation failed: ' . $e->getMessage());
        setFlash('error', 'Unable to cancel this order right now. Please try again.');
        header('Location: ../order-detail.php?id=' . $orderId);
        exit;
    }
}
