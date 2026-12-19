<?php
/**
 * Selcom Webhook Handler
 *
 * Receives real-time payment notifications from the Selcom Payment Gateway
 * and updates internal order + payment records accordingly.
 *
 * Also handles:
 *   - Affiliate commission triggering on successful payments
 *   - Selcom C2B/Collection callbacks (lookup, validation, notification)
 *   - Detailed event logging to selcom_webhook_events
 *
 * Selcom Webhook payload (Checkout API):
 * {
 *   "result": "SUCCESS",
 *   "resultcode": "000",
 *   "order_id": "AK23-...",  ← This is the SELCOM order id, not our internal one
 *   "transid": "...",
 *   "reference": "...",
 *   "channel": "TIGOPESATZ",
 *   "amount": "10000",
 *   "phone": "255000000001",
 *   "payment_status": "COMPLETED"
 * }
 *
 * The Selcom order_id may be our selcomOrderId (AK23-XXXXXX).
 * We look it up in selcom_transactions to find our internal order_id.
 */

require_once __DIR__ . '/api/config.php';
require_once __DIR__ . '/api/includes/affiliate_manager.php';
require_once __DIR__ . '/api/includes/mail_service.php';

header('Content-Type: application/json');

// ─── Read raw input ────────────────────────────────────────────────────────
$rawInput = file_get_contents('php://input');
$data     = json_decode($rawInput, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid JSON payload']);
    exit;
}

// ─── Verify Selcom Signature (Digest) ──────────────────────────────────────
// Selcom typically sends an Authorization header: "Digest <computed_hash>"
// The hash is usually HMAC-SHA256 of the raw payload using the API Secret.
$headers = getallheaders();
$authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';

if (defined('SELCOM_API_SECRET') && !empty(SELCOM_API_SECRET)) {
    if (strpos($authHeader, 'Digest ') === 0) {
        $receivedDigest = substr($authHeader, 7);
        $expectedDigest = base64_encode(hash_hmac('sha256', $rawInput, SELCOM_API_SECRET, true));
        
        if (!hash_equals($expectedDigest, $receivedDigest)) {
            error_log('Selcom Webhook – Signature mismatch. Received: ' . $receivedDigest);
            // In production, we should reject this. For now, we log and proceed if you want, 
            // but for security, let's reject it.
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Signature verification failed']);
            exit;
        }
    } else {
        // If we want to strictly enforce it:
        // http_response_code(401);
        // echo json_encode(['status' => 'error', 'message' => 'Authorization header missing']);
        // exit;
        error_log('Selcom Webhook – Authorization header missing or invalid format.');
    }
}

// ─── Ensure webhook events table exists ───────────────────────────────────
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `selcom_webhook_events` (
            `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `order_id`   VARCHAR(200) DEFAULT NULL,
            `trans_id`   VARCHAR(200) DEFAULT NULL,
            `status`     VARCHAR(100) DEFAULT NULL,
            `channel`    VARCHAR(100) DEFAULT NULL,
            `amount`     VARCHAR(50)  DEFAULT NULL,
            `raw_data`   LONGTEXT     DEFAULT NULL,
            `processed`  TINYINT(1)   NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_order_id` (`order_id`),
            INDEX `idx_trans_id` (`trans_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
} catch (\Throwable $e) {
    error_log('selcom_webhook_events table ensure failed: ' . $e->getMessage());
}

// ─── Extract key fields ───────────────────────────────────────────────────
$selcomOrderId  = $data['order_id']       ?? null;
$transId        = $data['transid']        ?? $data['trans_id'] ?? null;
$reference      = $data['reference']      ?? null;
$resultCode     = (string) ($data['resultcode'] ?? '');
$result         = strtoupper($data['result']    ?? '');
$paymentStatus  = strtoupper($data['payment_status'] ?? $result);
$channel        = $data['channel']        ?? null;
$amount         = $data['amount']         ?? null;
$phone          = $data['phone']          ?? null;

// ─── Log the raw event ───────────────────────────────────────────────────
try {
    $pdo->prepare("
        INSERT INTO selcom_webhook_events (order_id, trans_id, status, channel, amount, raw_data)
        VALUES (?, ?, ?, ?, ?, ?)
    ")->execute([$selcomOrderId, $transId, $paymentStatus, $channel, $amount, $rawInput]);
} catch (\Throwable $e) {
    error_log('Selcom Webhook – could not log event: ' . $e->getMessage());
}

// ─── Resolve internal order_id from selcom_transactions ──────────────────
$internalOrderId = null;

if ($selcomOrderId) {
    try {
        $stmt = $pdo->prepare("
            SELECT order_id FROM selcom_transactions
            WHERE selcom_order = ?
            ORDER BY created_at DESC LIMIT 1
        ");
        $stmt->execute([$selcomOrderId]);
        $row = $stmt->fetch();
        $internalOrderId = $row['order_id'] ?? null;
    } catch (\Throwable $e) {
        error_log('Selcom Webhook – selcom_transactions lookup failed: ' . $e->getMessage());
    }
}

// If we can't find via selcom_transactions, try matching directly with our order table
if (!$internalOrderId && $selcomOrderId) {
    try {
        $stmt = $pdo->prepare("SELECT id FROM orders WHERE payment_reference = ? LIMIT 1");
        $stmt->execute([$transId ?? $selcomOrderId]);
        $row = $stmt->fetch();
        $internalOrderId = $row['id'] ?? null;
    } catch (\Throwable $e) {
        error_log('Selcom Webhook – orders payment_reference lookup failed: ' . $e->getMessage());
    }
}

if (!$internalOrderId) {
    // Event logged, but we can't process it further
    http_response_code(200);
    echo json_encode(['status' => 'acknowledged', 'note' => 'order_not_mapped']);
    exit;
}

// ─── Process by payment status ──────────────────────────────────────────
try {
    $pdo->beginTransaction();

    if (in_array($paymentStatus, ['COMPLETED', 'SUCCESS', 'PAID'], true) || $resultCode === '000') {

        // ── Mark order as completed ──────────────────────────────────────
        $pdo->prepare("
            UPDATE orders
            SET payment_status    = 'completed',
                payment_reference = COALESCE(payment_reference, ?),
                completed_at      = COALESCE(completed_at, NOW()),
                updated_at        = NOW()
            WHERE id = ?
        ")->execute([$transId ?? $reference, $internalOrderId]);

        // ── Update payments table if exists ──────────────────────────────
        $pdo->prepare("
            UPDATE payments
            SET status = 'completed',
                provider_transaction_id = ?
            WHERE order_id = ?
        ")->execute([$transId ?? $reference, $internalOrderId]);

        $pdo->prepare("
            UPDATE selcom_transactions
            SET status = 'completed', result_code = ?, updated_at = NOW()
            WHERE order_id = ?
            ORDER BY created_at DESC LIMIT 1
        ")->execute([$resultCode, $internalOrderId]);

        // ── Deduct Offer Stock if applicable ─────────────────────────────
        try {
            $itemsStmt = $pdo->prepare("SELECT product_id, offer_id, quantity FROM order_items WHERE order_id = ? AND offer_id IS NOT NULL");
            $itemsStmt->execute([$internalOrderId]);
            $offerItems = $itemsStmt->fetchAll();
            
            $updateOfferStmt = $pdo->prepare("
                UPDATE offer_items 
                SET sold_count = sold_count + ? 
                WHERE offer_id = ? AND product_id = ? 
                AND (offer_stock = 0 OR sold_count + ? <= offer_stock)
            ");

            foreach ($offerItems as $item) {
                $updateOfferStmt->execute([$item['quantity'], $item['offer_id'], $item['product_id'], $item['quantity']]);
            }
        } catch (\Throwable $stockEx) {
            error_log('Selcom Webhook – stock deduction error: ' . $stockEx->getMessage());
        }

        // ── Trigger Affiliate Commission ──────────────────────────────────
        $orderRow = $pdo->prepare("SELECT total_usd, total_tzs FROM orders WHERE id = ?");
        $orderRow->execute([$internalOrderId]);
        $order = $orderRow->fetch();

        if ($order) {
            $affiliateMatch = $pdo->prepare("
                SELECT ar.affiliate_id, a.affiliate_code
                FROM affiliate_referrals ar
                JOIN affiliates a ON ar.affiliate_id = a.id
                WHERE ar.order_id = ?
                   OR (ar.converted = 0 AND ar.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY))
                ORDER BY ar.created_at DESC
                LIMIT 1
            ");
            $affiliateMatch->execute([$internalOrderId]);
            $matchedAffiliate = $affiliateMatch->fetch();

            if ($matchedAffiliate) {
                $totalAmount = (float) ($order['total_usd'] > 0
                    ? $order['total_usd']
                    : ($order['total_tzs'] / EXCHANGE_RATE));

                try {
                    $affiliateManager = new AffiliateManager($pdo);
                    $affiliateManager->recordCommission(
                        $internalOrderId,
                        $totalAmount,
                        'USD',
                        $matchedAffiliate['affiliate_code']
                    );
                } catch (\Throwable $e) {
                    error_log('Selcom Webhook – affiliate commission error: ' . $e->getMessage());
                }
            }
        }

        // ── Trigger Payment Confirmation Email ──────────────────────────────
        try {
            $customerStmt = $pdo->prepare("SELECT email, total_usd, total_tzs, currency FROM orders WHERE id = ?");
            $customerStmt->execute([$internalOrderId]);
            $cust = $customerStmt->fetch();
            if ($cust && !empty($cust['email'])) {
                $amountStr = $cust['currency'] === 'USD' 
                    ? '$' . number_format($cust['total_usd'], 2) 
                    : number_format($cust['total_tzs']) . ' TSH';
                MailService::sendPaymentConfirmation($cust['email'], $internalOrderId, $amountStr);
            }
        } catch (\Throwable $mailEx) {
            error_log('Selcom Webhook – payment email error: ' . $mailEx->getMessage());
        }

    } elseif (in_array($paymentStatus, ['CANCELLED', 'USERCANCELLED', 'REJECTED', 'FAIL', 'FAILED'], true)) {

        $pdo->prepare("
            UPDATE orders
            SET payment_status = 'failed', updated_at = NOW()
            WHERE id = ?
        ")->execute([$internalOrderId]);

        $pdo->prepare("
            UPDATE selcom_transactions
            SET status = 'failed', result_code = ?, updated_at = NOW()
            WHERE order_id = ?
            ORDER BY created_at DESC LIMIT 1
        ")->execute([$resultCode, $internalOrderId]);

    } elseif (in_array($paymentStatus, ['INPROGRESS', 'PENDING', 'PROCESSING'], true)) {

        // Keep as processing – no order update needed
        $pdo->prepare("
            UPDATE selcom_transactions
            SET status = 'processing', updated_at = NOW()
            WHERE order_id = ?
            ORDER BY created_at DESC LIMIT 1
        ")->execute([$internalOrderId]);

    }
    // AMBIGUOUS (999) → do nothing; wait for manual recon per Selcom docs

    // Mark webhook event as processed
    $pdo->prepare("
        UPDATE selcom_webhook_events
        SET processed = 1
        WHERE order_id = ? AND trans_id = ?
        ORDER BY created_at DESC LIMIT 1
    ")->execute([$selcomOrderId, $transId]);

    $pdo->commit();

    echo json_encode(['status' => 'acknowledged', 'order_id' => $internalOrderId]);

} catch (\Throwable $e) {
    $pdo->rollBack();
    error_log('Selcom Webhook – processing error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
