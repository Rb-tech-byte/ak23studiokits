<?php
declare(strict_types=1);

namespace App\Api\V1\Controllers;

use App\Api\V1\Database\Database;
use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use App\Api\V1\Services\WebhookDispatcher;
use App\Api\V1\Services\SelcomClient;
use PDO;
use Throwable;

/**
 * Payment Gateways & Transaction Controller
 * Handles mobile money USSD push, Selcom Card/Gateway checkout, status polling, and cash receipts.
 */
class PaymentController
{
    private PDO $db;
    private WebhookDispatcher $webhookDispatcher;

    public function __construct(?PDO $db = null, ?WebhookDispatcher $webhookDispatcher = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->webhookDispatcher = $webhookDispatcher ?? new WebhookDispatcher($this->db);

        $localSelcomPath = dirname(__DIR__) . '/Services/SelcomClient.php';
        if (file_exists($localSelcomPath)) {
            require_once $localSelcomPath;
        }
    }

    /**
     * POST /api/v1/orders/validate-coupon
     * Validate coupon code for checkout discount calculation.
     */
    public function validateCoupon(Request $request): Response
    {
        $code = strtoupper(trim((string)($request->getBodyParam('code') ?? $request->getQueryParam('code') ?? '')));
        if ($code === '') {
            return Response::error('invalid_request', 'Coupon code is required.', 400);
        }

        $stmt = $this->db->prepare("
            SELECT * FROM discount_codes
            WHERE code = ? AND is_active = 1
              AND (valid_until IS NULL OR valid_until > NOW())
              AND (usage_limit IS NULL OR usage_count < usage_limit)
            LIMIT 1
        ");
        $stmt->execute([$code]);
        $coupon = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$coupon) {
            return Response::error('not_found', 'Invalid, expired, or fully redeemed coupon code.', 404);
        }

        return Response::success([
            'id' => $coupon['id'],
            'code' => $coupon['code'],
            'discount_type' => $coupon['discount_type'] ?? 'percentage',
            'discount_value' => (float)($coupon['discount_value'] ?? 0),
            'min_purchase_usd' => (float)($coupon['min_purchase_usd'] ?? 0),
            'max_discount_usd' => $coupon['max_discount_usd'] !== null ? (float)$coupon['max_discount_usd'] : null,
            'description' => $coupon['description'] ?? ''
        ]);
    }

    /**
     * POST /api/v1/payments/selcom/checkout
     * Generate Selcom Payment Gateway hosted redirect URL for card/Masterpass checkout.
     */
    public function selcomCheckout(Request $request): Response
    {
        $orderId = trim((string)($request->getBodyParam('order_id') ?? ''));
        $buyerEmail = trim((string)($request->getBodyParam('buyer_email') ?? ''));
        $buyerName = trim((string)($request->getBodyParam('buyer_name') ?? ''));
        $buyerPhone = trim((string)($request->getBodyParam('buyer_phone') ?? ''));

        if ($orderId === '' || $buyerEmail === '' || $buyerName === '' || $buyerPhone === '') {
            return Response::error('invalid_request', 'Required fields: order_id, buyer_email, buyer_name, buyer_phone.', 400);
        }

        $apiKey = defined('SELCOM_API_KEY') ? SELCOM_API_KEY : '';
        $apiSecret = defined('SELCOM_API_SECRET') ? SELCOM_API_SECRET : '';
        $baseUrl = defined('SELCOM_BASE_URL') ? SELCOM_BASE_URL : 'https://apigw.selcommobile.com';
        $vendor = defined('SELCOM_VENDOR') ? SELCOM_VENDOR : '';

        if (empty($apiKey) || empty($apiSecret)) {
            return Response::error('service_unavailable', 'Selcom payment gateway credentials are not configured.', 503);
        }

        // Verify order
        $orderStmt = $this->db->prepare("SELECT * FROM orders WHERE id = ?");
        $orderStmt->execute([$orderId]);
        $order = $orderStmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            return Response::error('not_found', 'Order not found.', 404);
        }

        // Normalize phone
        $buyerPhone = preg_replace('/[^0-9]/', '', $buyerPhone);
        if (strlen($buyerPhone) === 10 && $buyerPhone[0] === '0') {
            $buyerPhone = '255' . substr($buyerPhone, 1);
        }

        $amountTzs = (int)round((float)$order['total_tzs']);
        if ($amountTzs <= 0) {
            $exchangeRate = defined('EXCHANGE_RATE') ? (float)EXCHANGE_RATE : 2500.0;
            $amountTzs = (int)round((float)$order['total_usd'] * $exchangeRate);
        }

        try {
            $selcom = new SelcomClient($apiKey, $apiSecret, $baseUrl);
            $selcomOrderId = 'AK23-' . $orderId . '-' . time();

            $redirectUrl = (defined('SITE_URL') ? rtrim(SITE_URL, '/') : '') . "/order-complete?order_id={$orderId}";
            $cancelUrl = (defined('SITE_URL') ? rtrim(SITE_URL, '/') : '') . "/checkout?order_id={$orderId}&cancelled=1";

            $payload = [
                'vendor' => $vendor,
                'order_id' => $selcomOrderId,
                'buyer_email' => $buyerEmail,
                'buyer_name' => $buyerName,
                'buyer_phone' => $buyerPhone,
                'amount' => $amountTzs,
                'currency' => 'TZS',
                'redirect_url' => base64_encode($redirectUrl),
                'cancel_url' => base64_encode($cancelUrl),
                'buyer_remarks' => "Payment for Order #{$orderId}",
                'merchant_remarks' => "AK23 Order #{$orderId}",
                'no_of_items' => 1
            ];

            $response = $selcom->createOrderMinimal($payload);

            if (isset($response['result']) && $response['result'] === 'SUCCESS' && !empty($response['data'][0]['payment_gateway_url'])) {
                $gatewayUrl = base64_decode($response['data'][0]['payment_gateway_url']);

                // Record transaction
                $txStmt = $this->db->prepare("
                    INSERT INTO selcom_transactions (order_id, selcom_order, amount, phone, status, created_at)
                    VALUES (?, ?, ?, ?, 'pending', NOW())
                ");
                $txStmt->execute([$orderId, $selcomOrderId, $amountTzs, $buyerPhone]);

                return Response::success([
                    'payment_gateway_url' => $gatewayUrl,
                    'selcom_order_id' => $selcomOrderId,
                    'order_id' => $orderId,
                    'amount_tzs' => $amountTzs
                ]);
            }

            $errMsg = $response['message'] ?? 'Unable to generate payment link with Selcom gateway.';
            return Response::error('gateway_error', $errMsg, 502);

        } catch (Throwable $e) {
            return Response::error('gateway_exception', $e->getMessage(), 500);
        }
    }

    /**
     * POST /api/v1/payments/selcom/push
     * Trigger instant USSD push to customer mobile wallet (M-Pesa, TigoPesa, AirtelMoney, Halopesa).
     */
    public function selcomPush(Request $request): Response
    {
        $orderId = trim((string)($request->getBodyParam('order_id') ?? ''));
        $phone = trim((string)($request->getBodyParam('phone') ?? ''));

        if ($orderId === '' || $phone === '') {
            return Response::error('invalid_request', 'Fields order_id and phone are required.', 400);
        }

        $apiKey = defined('SELCOM_API_KEY') ? SELCOM_API_KEY : '';
        $apiSecret = defined('SELCOM_API_SECRET') ? SELCOM_API_SECRET : '';
        $baseUrl = defined('SELCOM_BASE_URL') ? SELCOM_BASE_URL : 'https://apigw.selcommobile.com';
        $vendor = defined('SELCOM_VENDOR') ? SELCOM_VENDOR : '';

        if (empty($apiKey) || empty($apiSecret)) {
            return Response::error('service_unavailable', 'Selcom payment gateway credentials are not configured.', 503);
        }

        $orderStmt = $this->db->prepare("SELECT * FROM orders WHERE id = ?");
        $orderStmt->execute([$orderId]);
        $order = $orderStmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            return Response::error('not_found', 'Order not found.', 404);
        }

        // Clean phone
        $phone = preg_replace('/[^0-9]/', '', $phone);
        if (strlen($phone) === 10 && $phone[0] === '0') {
            $phone = '255' . substr($phone, 1);
        }

        $amountTzs = (int)round((float)$order['total_tzs']);
        if ($amountTzs <= 0) {
            $exchangeRate = defined('EXCHANGE_RATE') ? (float)EXCHANGE_RATE : 2500.0;
            $amountTzs = (int)round((float)$order['total_usd'] * $exchangeRate);
        }

        $transId = 'AK23P-' . $orderId . '-' . time();

        try {
            $selcom = new SelcomClient($apiKey, $apiSecret, $baseUrl);
            $payload = [
                'transid' => $transId,
                'order_id' => $transId,
                'vendor' => $vendor,
                'phone' => $phone,
                'amount' => $amountTzs,
                'currency' => 'TZS',
                'buyer_remarks' => "Push for #{$orderId}",
                'merchant_remarks' => "AK23 Push #{$orderId}"
            ];

            // C2B Push
            $response = $selcom->c2bPush($payload);

            $isSuccess = isset($response['result']) && in_array($response['result'], ['SUCCESS', 'PENDING'], true);

            // Log transaction
            $txStmt = $this->db->prepare("
                INSERT INTO selcom_transactions (order_id, selcom_order, trans_id, amount, phone, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            $txStmt->execute([$orderId, $transId, $transId, $amountTzs, $phone, $isSuccess ? 'pending' : 'failed']);

            if ($isSuccess) {
                return Response::success([
                    'message' => 'Payment request sent. Please approve the USSD prompt on your phone.',
                    'order_id' => $orderId,
                    'trans_id' => $transId,
                    'phone' => $phone,
                    'amount_tzs' => $amountTzs
                ]);
            }

            $errMsg = $response['message'] ?? 'Push initiation rejected by network.';
            return Response::error('push_failed', $errMsg, 400);

        } catch (Throwable $e) {
            return Response::error('gateway_exception', $e->getMessage(), 500);
        }
    }

    /**
     * GET /api/v1/payments/selcom/query/{orderId}
     * Check payment status of an order.
     */
    public function selcomQuery(Request $request): Response
    {
        $orderId = trim((string)($request->getAttribute('orderId') ?? $request->getQueryParam('order_id') ?? ''));
        if ($orderId === '') {
            return Response::error('invalid_request', 'Order ID is required.', 400);
        }

        $orderStmt = $this->db->prepare("SELECT id, payment_reference, payment_status, total_usd, total_tzs FROM orders WHERE id = ?");
        $orderStmt->execute([$orderId]);
        $order = $orderStmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            return Response::error('not_found', 'Order not found.', 404);
        }

        if (in_array($order['payment_status'], ['completed', 'failed', 'cancelled'], true)) {
            return Response::success([
                'order_id' => $orderId,
                'payment_status' => $order['payment_status'],
                'from_cache' => true
            ]);
        }

        $apiKey = defined('SELCOM_API_KEY') ? SELCOM_API_KEY : '';
        $apiSecret = defined('SELCOM_API_SECRET') ? SELCOM_API_SECRET : '';
        $baseUrl = defined('SELCOM_BASE_URL') ? SELCOM_BASE_URL : 'https://apigw.selcommobile.com';

        if (empty($apiKey) || empty($apiSecret)) {
            return Response::success([
                'order_id' => $orderId,
                'payment_status' => $order['payment_status'],
                'from_cache' => true
            ]);
        }

        try {
            $txStmt = $this->db->prepare("SELECT selcom_order, trans_id FROM selcom_transactions WHERE order_id = ? ORDER BY created_at DESC LIMIT 1");
            $txStmt->execute([$orderId]);
            $tx = $txStmt->fetch(PDO::FETCH_ASSOC);

            if ($tx) {
                $selcom = new SelcomClient($apiKey, $apiSecret, $baseUrl);
                $queryId = $tx['trans_id'] ?: $tx['selcom_order'];
                $res = $selcom->c2bQuery(['transid' => $queryId, 'order_id' => $queryId]);

                if (isset($res['data'][0]['payment_status']) && $res['data'][0]['payment_status'] === 'COMPLETED') {
                    $this->db->prepare("UPDATE orders SET payment_status = 'completed', updated_at = NOW() WHERE id = ?")->execute([$orderId]);
                    $this->db->prepare("UPDATE selcom_transactions SET status = 'completed', updated_at = NOW() WHERE order_id = ?")->execute([$orderId]);
                    $order['payment_status'] = 'completed';
                }
            }

            return Response::success([
                'order_id' => $orderId,
                'payment_status' => $order['payment_status'],
                'from_cache' => false
            ]);
        } catch (Throwable $e) {
            return Response::success([
                'order_id' => $orderId,
                'payment_status' => $order['payment_status'],
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * POST /api/v1/payments/cash
     * Record cash payment for in-store or manual checkout.
     */
    public function recordCash(Request $request): Response
    {
        $orderId = trim((string)($request->getBodyParam('order_id') ?? ''));
        $userId = $request->getBodyParam('user_id');

        if ($orderId === '') {
            return Response::error('invalid_request', 'Order ID is required.', 400);
        }

        $orderStmt = $this->db->prepare("SELECT total_usd, total_tzs, currency, user_id FROM orders WHERE id = ?");
        $orderStmt->execute([$orderId]);
        $order = $orderStmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            return Response::error('not_found', 'Order not found.', 404);
        }

        if (!$userId) {
            $userId = $order['user_id'];
        }

        $currency = strtoupper($order['currency'] ?? 'TZS');
        $amount = $currency === 'USD' ? (float)$order['total_usd'] : (float)$order['total_tzs'];

        $payId = 'cpay-' . bin2hex(random_bytes(7));

        $stmt = $this->db->prepare("
            INSERT INTO cash_payments (id, order_id, user_id, amount, currency, status, created_at)
            VALUES (?, ?, ?, ?, ?, 'pending', NOW())
        ");
        $stmt->execute([$payId, $orderId, $userId, $amount, $currency]);

        return Response::success([
            'payment_id' => $payId,
            'order_id' => $orderId,
            'amount' => $amount,
            'currency' => $currency,
            'status' => 'pending',
            'message' => 'Cash payment recorded. Awaiting admin confirmation.'
        ], [], 201);
    }
}
