<?php
declare(strict_types=1);

namespace App\Api\V1\Controllers;

use App\Api\V1\Database\Database;
use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use App\Api\V1\Services\WebhookDispatcher;
use PDO;
use Throwable;

/**
 * Order & Checkout Engine Controller
 * Full lifecycle CUD operations with transactions, inventory decrements, and webhook hooks.
 */
class OrderController
{
    private PDO $db;
    private WebhookDispatcher $webhookDispatcher;

    public function __construct(?PDO $db = null, ?WebhookDispatcher $webhookDispatcher = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->webhookDispatcher = $webhookDispatcher ?? new WebhookDispatcher($this->db);
    }

    /**
     * GET /api/v1/orders
     * List all orders with status, date, and customer filters for admin and external integrators.
     */
    public function index(Request $request): Response
    {
        $page = max(1, (int)$request->getQueryParam('page', 1));
        $perPage = min(100, max(1, (int)($request->getQueryParam('per_page') ?? $request->getQueryParam('limit') ?? 20)));
        $offset = ($page - 1) * $perPage;
        $status = $request->getQueryParam('status');
        $paymentStatus = $request->getQueryParam('payment_status');
        $userId = $request->getQueryParam('user_id');
        $search = trim((string)$request->getQueryParam('search', ''));
        $fromDate = $request->getQueryParam('from_date');
        $toDate = $request->getQueryParam('to_date');
        $sortBy = (string)$request->getQueryParam('sort_by', 'created_at');
        $sortOrder = strtoupper((string)$request->getQueryParam('sort_order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

        $allowedSorts = ['created_at', 'total_usd', 'total_tzs', 'status', 'order_number'];
        if (!in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'created_at';
        }

        $where = ["1=1"];
        $params = [];

        if (!empty($status)) {
            $where[] = "o.status = :status";
            $params[':status'] = $status;
        }

        if (!empty($paymentStatus)) {
            $where[] = "o.payment_status = :pstatus";
            $params[':pstatus'] = $paymentStatus;
        }

        if (!empty($userId)) {
            $where[] = "o.user_id = :user_id";
            $params[':user_id'] = $userId;
        }

        if (!empty($fromDate)) {
            $where[] = "o.created_at >= :from_date";
            $params[':from_date'] = $fromDate . ' 00:00:00';
        }

        if (!empty($toDate)) {
            $where[] = "o.created_at <= :to_date";
            $params[':to_date'] = $toDate . ' 23:59:59';
        }

        if ($search !== '') {
            $where[] = "(o.order_number LIKE :search OR o.billing_email LIKE :search2 OR o.email LIKE :search3 OR o.billing_full_name LIKE :search4 OR o.billing_phone LIKE :search5)";
            $s = "%{$search}%";
            $params[':search'] = $s;
            $params[':search2'] = $s;
            $params[':search3'] = $s;
            $params[':search4'] = $s;
            $params[':search5'] = $s;
        }

        $whereSql = implode(" AND ", $where);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM orders o WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "
            SELECT 
                o.id, o.order_number, o.user_id,
                COALESCE(o.billing_full_name, 'Customer') AS customer_name,
                COALESCE(o.billing_email, o.email, '') AS customer_email,
                COALESCE(o.billing_phone, '') AS customer_phone,
                o.subtotal_usd, o.subtotal_tzs, o.discount_usd, o.discount_tzs, o.total_usd, o.total_tzs,
                o.currency, o.payment_status AS status, o.payment_status, o.payment_method, o.coupon_code, o.notes,
                o.created_at, o.updated_at,
                (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS items_count
            FROM orders o
            WHERE {$whereSql}
            ORDER BY o.{$sortBy} {$sortOrder}
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $formatted = array_map(function (array $o): array {
            $o['subtotal_usd'] = (float)$o['subtotal_usd'];
            $o['subtotal_tzs'] = (float)$o['subtotal_tzs'];
            $o['discount_usd'] = (float)$o['discount_usd'];
            $o['discount_tzs'] = (float)$o['discount_tzs'];
            $o['total_usd'] = (float)$o['total_usd'];
            $o['total_tzs'] = (float)$o['total_tzs'];
            $o['items_count'] = (int)$o['items_count'];
            return $o;
        }, $orders);

        return Response::json([
            'status'     => 'success',
            'pagination' => [
                'total'        => $total,
                'page'         => $page,
                'per_page'     => $perPage,
                'limit'        => $perPage,
                'offset'       => $offset,
                'total_pages'  => (int)ceil($total / max(1, $perPage)),
            ],
            'data'       => $formatted,
        ]);
    }

    /**
     * GET /api/v1/orders/{id}
     * Retrieve full order details including line items, customer info, and transactions.
     */
    public function show(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (empty($id)) {
            return Response::error('missing_id', 'Order ID or order_number is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT * FROM orders WHERE id = :id OR order_number = :onum LIMIT 1");
        $stmt->execute([':id' => $id, ':onum' => $id]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            return Response::error('not_found', "Order '{$id}' not found.", 404);
        }

        // Fetch line items
        $iStmt = $this->db->prepare("
            SELECT oi.*, p.name AS product_name, p.slug AS product_slug, p.image_url, p.file_url, p.file_format
            FROM order_items oi
            LEFT JOIN products p ON oi.product_id = p.id
            WHERE oi.order_id = :oid
        ");
        $iStmt->execute([':oid' => $order['id']]);
        $items = $iStmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch transactions / payments
        $pStmt = $this->db->prepare("SELECT * FROM payments WHERE order_id = :oid ORDER BY created_at DESC");
        $pStmt->execute([':oid' => $order['id']]);
        $payments = $pStmt->fetchAll(PDO::FETCH_ASSOC);

        $order['subtotal_usd'] = (float)$order['subtotal_usd'];
        $order['subtotal_tzs'] = (float)$order['subtotal_tzs'];
        $order['discount_usd'] = (float)$order['discount_usd'];
        $order['discount_tzs'] = (float)$order['discount_tzs'];
        $order['total_usd'] = (float)$order['total_usd'];
        $order['total_tzs'] = (float)$order['total_tzs'];
        $order['items'] = array_map(function (array $it): array {
            $it['unit_price_usd'] = (float)$it['unit_price_usd'];
            $it['unit_price_tzs'] = (float)$it['unit_price_tzs'];
            $it['total_price_usd'] = (float)$it['total_price_usd'];
            $it['total_price_tzs'] = (float)$it['total_price_tzs'];
            $it['quantity'] = (int)$it['quantity'];
            return $it;
        }, $items);
        $order['payments'] = $payments;

        return Response::json([
            'status' => 'success',
            'data'   => $order,
        ]);
    }

    /**
     * POST /api/v1/orders
     * Atomic checkout creation, inventory lock, coupon calculation, and library provisioning.
     */
    public function create(Request $request): Response
    {
        $items = $request->getBodyParam('items');
        if (empty($items) || !is_array($items)) {
            return Response::error('invalid_request', 'Field items must be a non-empty array of cart items.', 400);
        }

        $email = trim((string)($request->getBodyParam('email') ?? $request->getBodyParam('billing_email') ?? ''));
        $fullName = trim((string)($request->getBodyParam('full_name') ?? $request->getBodyParam('customer_name') ?? 'Guest Customer'));
        $phone = trim((string)($request->getBodyParam('phone') ?? $request->getBodyParam('phone_number') ?? ''));
        $paymentMethod = (string)($request->getBodyParam('payment_method') ?? 'selcom');
        $currency = strtoupper((string)($request->getBodyParam('currency') ?? 'TZS'));
        $couponCode = $request->getBodyParam('coupon_code') ?? $request->getBodyParam('discount_code');
        $notes = $request->getBodyParam('notes');

        // Resolve user id from payload or delegated auth headers
        $userId = $request->getBodyParam('user_id')
            ?? $request->getAttribute('client_id');

        $delegatedEmail = $request->getHeader('X-Authenticated-User-Email');
        if (!empty($delegatedEmail) && empty($email)) {
            $email = trim((string)$delegatedEmail);
        }

        if (empty($email) && empty($userId)) {
            return Response::error('invalid_request', 'Customer email or user_id is required for checkout.', 400);
        }

        // Resolve user if not provided directly
        if (empty($userId) && !empty($email)) {
            $uStmt = $this->db->prepare("SELECT id, full_name, phone_number FROM users WHERE email = :email LIMIT 1");
            $uStmt->execute([':email' => $email]);
            $u = $uStmt->fetch();
            if ($u) {
                $userId = $u['id'];
                if (empty($fullName) || $fullName === 'Guest Customer') {
                    $fullName = $u['full_name'] ?? $fullName;
                }
                if (empty($phone)) {
                    $phone = $u['phone_number'] ?? '';
                }
            }
        }

        $exchangeRate = defined('EXCHANGE_RATE') && (float)EXCHANGE_RATE > 0 ? (float)EXCHANGE_RATE : 2500.0;

        try {
            $this->db->beginTransaction();

            $subtotalUsd = 0.0;
            $subtotalTzs = 0.0;
            $orderLineItems = [];

            // Query & lock products
            $prodLockStmt = $this->db->prepare("
                SELECT id, name, price_usd, price_tzs, stock_quantity, file_url, is_active 
                FROM products 
                WHERE id = :id 
                FOR UPDATE
            ");

            foreach ($items as $index => $item) {
                $productId = $item['product_id'] ?? null;
                $quantity = max(1, (int)($item['quantity'] ?? 1));

                if (empty($productId)) {
                    $this->db->rollBack();
                    return Response::error('invalid_request', "Item at index {$index} missing product_id.", 400);
                }

                $prodLockStmt->execute([':id' => $productId]);
                $prod = $prodLockStmt->fetch();

                if (!$prod || (int)$prod['is_active'] !== 1) {
                    $this->db->rollBack();
                    return Response::error('product_unavailable', "Product {$productId} is inactive or not found.", 404);
                }

                $stock = (int)$prod['stock_quantity'];
                if ($stock < $quantity) {
                    $this->db->rollBack();
                    return Response::error(
                        'insufficient_inventory',
                        "Insufficient stock for '{$prod['name']}'. Requested {$quantity}, available {$stock}.",
                        422,
                        ['product_id' => $productId, 'available_stock' => $stock]
                    );
                }

                $unitPriceUsd = (float)$prod['price_usd'];
                $unitPriceTzs = (float)$prod['price_tzs'];

                $lineUsd = round($unitPriceUsd * $quantity, 2);
                $lineTzs = round($unitPriceTzs * $quantity, 2);

                $subtotalUsd += $lineUsd;
                $subtotalTzs += $lineTzs;

                $orderLineItems[] = [
                    'product_id'   => $prod['id'],
                    'product_name' => $prod['name'],
                    'price_usd'    => $unitPriceUsd,
                    'price_tzs'    => $unitPriceTzs,
                    'quantity'     => $quantity,
                    'subtotal_usd' => $lineUsd,
                    'subtotal_tzs' => $lineTzs,
                    'file_url'     => $prod['file_url'],
                ];
            }

            // Coupon Code Validation
            $discountAmountUsd = 0.0;
            $discountAmountTzs = 0.0;
            $validCouponApplied = null;

            if (!empty($couponCode)) {
                $cStmt = $this->db->prepare("
                    SELECT * FROM discount_codes 
                    WHERE code = :code AND is_active = 1 
                      AND (valid_until IS NULL OR valid_until >= NOW())
                      AND (usage_limit IS NULL OR usage_count < usage_limit)
                    LIMIT 1
                ");
                $cStmt->execute([':code' => trim((string)$couponCode)]);
                $coupon = $cStmt->fetch();

                if ($coupon) {
                    $discVal = (float)$coupon['discount_value'];
                    if ($coupon['discount_type'] === 'percentage') {
                        $discountAmountUsd = round($subtotalUsd * ($discVal / 100), 2);
                    } else {
                        $discountAmountUsd = min($subtotalUsd, $discVal);
                    }
                    $discountAmountTzs = round($discountAmountUsd * $exchangeRate, 2);
                    $validCouponApplied = $coupon['code'];

                    // Increment usage count
                    $updC = $this->db->prepare("UPDATE discount_codes SET usage_count = usage_count + 1 WHERE id = :id");
                    $updC->execute([':id' => $coupon['id']]);
                }
            }

            $totalUsd = max(0.0, round($subtotalUsd - $discountAmountUsd, 2));
            $totalTzs = max(0.0, round($subtotalTzs - $discountAmountTzs, 2));

            // Tax Calculation (18% inclusive standard)
            $taxRate = 0.18;
            $taxUsd = round($totalUsd * ($taxRate / (1 + $taxRate)), 2);
            $taxTzs = round($totalTzs * ($taxRate / (1 + $taxRate)), 2);

            $orderId = 'ord_' . bin2hex(random_bytes(10));
            $orderNumber = 'AK23-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));

            // Insert into orders
            $orderInsert = $this->db->prepare("
                INSERT INTO orders (
                    id, order_number, user_id, email, billing_full_name, billing_email,
                    billing_phone, subtotal_usd, subtotal_tzs, tax_usd, tax_tzs,
                    discount_usd, discount_tzs, total_usd, total_tzs, currency,
                    payment_method, payment_status, coupon_code, discount_amount,
                    notes, created_at, updated_at
                ) VALUES (
                    :id, :order_num, :user_id, :email, :billing_name, :billing_email,
                    :billing_phone, :sub_usd, :sub_tzs, :tax_usd, :tax_tzs,
                    :disc_usd, :disc_tzs, :tot_usd, :tot_tzs, :currency,
                    :pay_method, 'pending', :coupon, :disc_amt,
                    :notes, NOW(), NOW()
                )
            ");

            $orderInsert->execute([
                ':id'            => $orderId,
                ':order_num'     => $orderNumber,
                ':user_id'       => $userId ?: 'guest',
                ':email'         => $email,
                ':billing_name'  => $fullName,
                ':billing_email' => $email,
                ':billing_phone' => $phone,
                ':sub_usd'       => $subtotalUsd,
                ':sub_tzs'       => $subtotalTzs,
                ':tax_usd'       => $taxUsd,
                ':tax_tzs'       => $taxTzs,
                ':disc_usd'      => $discountAmountUsd,
                ':disc_tzs'      => $discountAmountTzs,
                ':tot_usd'       => $totalUsd,
                ':tot_tzs'       => $totalTzs,
                ':currency'      => $currency,
                ':pay_method'    => $paymentMethod,
                ':coupon'        => $validCouponApplied,
                ':disc_amt'      => $discountAmountUsd,
                ':notes'         => $notes,
            ]);

            // Insert order items & decrement inventory
            $itemInsert = $this->db->prepare("
                INSERT INTO order_items (
                    id, order_id, product_id, product_name, product_price_usd,
                    product_price_tzs, quantity, subtotal_usd, subtotal_tzs, created_at
                ) VALUES (
                    :id, :order_id, :product_id, :product_name, :price_usd,
                    :price_tzs, :qty, :sub_usd, :sub_tzs, NOW()
                )
            ");

            $stockDecStmt = $this->db->prepare("
                UPDATE products 
                SET stock_quantity = stock_quantity - :qty,
                    sales_count = sales_count + :qty2,
                    updated_at = NOW() 
                WHERE id = :id
            ");

            $libInsert = $this->db->prepare("
                INSERT INTO user_library (id, user_id, product_id, order_id, download_count, purchased_at)
                VALUES (:id, :uid, :pid, :oid, 0, NOW())
            ");

            foreach ($orderLineItems as $line) {
                $itemId = 'oi_' . bin2hex(random_bytes(8));
                $itemInsert->execute([
                    ':id'           => $itemId,
                    ':order_id'     => $orderId,
                    ':product_id'   => $line['product_id'],
                    ':product_name' => $line['product_name'],
                    ':price_usd'    => $line['price_usd'],
                    ':price_tzs'    => $line['price_tzs'],
                    ':qty'          => $line['quantity'],
                    ':sub_usd'      => $line['subtotal_usd'],
                    ':sub_tzs'      => $line['subtotal_tzs'],
                ]);

                // Decrement inventory
                $stockDecStmt->execute([
                    ':qty'  => $line['quantity'],
                    ':qty2' => $line['quantity'],
                    ':id'   => $line['product_id'],
                ]);

                // Grant library access if user exists
                if (!empty($userId) && $userId !== 'guest') {
                    try {
                        $libId = 'lib_' . bin2hex(random_bytes(8));
                        $libInsert->execute([
                            ':id'  => $libId,
                            ':uid' => $userId,
                            ':pid' => $line['product_id'],
                            ':oid' => $orderId,
                        ]);
                    } catch (Throwable $e) {
                        // Ignore duplicate library assignment
                    }
                }
            }

            $this->db->commit();

            // Dispatch Webhook Event
            $this->webhookDispatcher->dispatch('order.created', [
                'order_id'     => $orderId,
                'order_number' => $orderNumber,
                'user_id'      => $userId,
                'email'        => $email,
                'total_usd'    => $totalUsd,
                'total_tzs'    => $totalTzs,
                'currency'     => $currency,
                'items_count'  => count($orderLineItems),
            ]);

            return Response::json([
                'status'  => 'success',
                'message' => 'Order created successfully.',
                'data'    => [
                    'id'              => $orderId,
                    'order_id'        => $orderId,
                    'order_number'    => $orderNumber,
                    'subtotal_usd'    => $subtotalUsd,
                    'discount_usd'    => $discountAmountUsd,
                    'tax_usd'         => $taxUsd,
                    'total_usd'       => $totalUsd,
                    'total_tzs'       => $totalTzs,
                    'currency'        => $currency,
                    'payment_status'  => 'pending',
                    'items'           => $orderLineItems,
                ]
            ], 201);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return Response::error('order_creation_failed', $e->getMessage(), 500);
        }
    }

    /**
     * PATCH /api/v1/orders/{id}/status
     * State machine transitions (pending -> paid -> completed / cancelled).
     */
    public function updateStatus(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        $status = strtolower(trim((string)($request->getBodyParam('status') ?? '')));

        if (!$id || empty($status)) {
            return Response::error('invalid_request', 'Order id and new status are required.', 400);
        }

        $validStatuses = ['pending', 'paid', 'completed', 'shipped', 'cancelled', 'refunded', 'failed'];
        if (!in_array($status, $validStatuses, true)) {
            return Response::error('invalid_status', "Status must be one of: " . implode(', ', $validStatuses), 400);
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare("SELECT * FROM orders WHERE id = :id FOR UPDATE");
            $stmt->execute([':id' => $id]);
            $order = $stmt->fetch();

            if (!$order) {
                $this->db->rollBack();
                return Response::error('order_not_found', "Order {$id} not found.", 404);
            }

            $currentStatus = $order['payment_status'];

            $upd = $this->db->prepare("
                UPDATE orders 
                SET payment_status = :status,
                    completed_at = CASE WHEN :status IN ('paid', 'completed') AND completed_at IS NULL THEN NOW() ELSE completed_at END,
                    updated_at = NOW() 
                WHERE id = :id
            ");
            $upd->execute([':status' => $status, ':id' => $id]);

            // If transitioning to completed/paid and library not assigned, provision library
            if (in_array($status, ['paid', 'completed'], true) && !empty($order['user_id']) && $order['user_id'] !== 'guest') {
                $itemsStmt = $this->db->prepare("SELECT product_id FROM order_items WHERE order_id = :oid");
                $itemsStmt->execute([':oid' => $id]);
                $pids = $itemsStmt->fetchAll(PDO::FETCH_COLUMN);

                $libCheck = $this->db->prepare("
                    SELECT product_id FROM user_library WHERE user_id = :uid AND product_id = :pid
                ");
                $libInsert = $this->db->prepare("
                    INSERT INTO user_library (id, user_id, product_id, order_id, download_count, purchased_at)
                    VALUES (:id, :uid, :pid, :oid, 0, NOW())
                ");

                foreach ($pids as $pid) {
                    $libCheck->execute([':uid' => $order['user_id'], ':pid' => $pid]);
                    if (!$libCheck->fetch()) {
                        $libInsert->execute([
                            ':id'  => 'lib_' . bin2hex(random_bytes(8)),
                            ':uid' => $order['user_id'],
                            ':pid' => $pid,
                            ':oid' => $id,
                        ]);
                    }
                }
            }

            // If transitioning to cancelled from paid or pending, restore stock
            if ($status === 'cancelled' && $currentStatus !== 'cancelled') {
                $itemsStmt = $this->db->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = :oid");
                $itemsStmt->execute([':oid' => $id]);
                $items = $itemsStmt->fetchAll();

                $restoreStmt = $this->db->prepare("
                    UPDATE products 
                    SET stock_quantity = stock_quantity + :qty,
                        sales_count = GREATEST(0, sales_count - :qty2),
                        updated_at = NOW()
                    WHERE id = :pid
                ");

                foreach ($items as $it) {
                    $restoreStmt->execute([
                        ':qty'  => (int)$it['quantity'],
                        ':qty2' => (int)$it['quantity'],
                        ':pid'  => $it['product_id'],
                    ]);
                }
            }

            $this->db->commit();

            // Webhook trigger
            $event = in_array($status, ['paid', 'completed'], true) ? 'order.paid' : ($status === 'cancelled' ? 'order.cancelled' : 'order.status_updated');
            $this->webhookDispatcher->dispatch($event, [
                'order_id'        => $id,
                'order_number'    => $order['order_number'],
                'previous_status' => $currentStatus,
                'new_status'      => $status,
                'total_usd'       => (float)$order['total_usd'],
            ]);

            return Response::json([
                'status'  => 'success',
                'message' => "Order status updated to '{$status}'.",
                'data'    => [
                    'order_id'        => $id,
                    'previous_status' => $currentStatus,
                    'new_status'      => $status,
                ]
            ]);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return Response::error('database_error', $e->getMessage(), 500);
        }
    }

    /**
     * DELETE /api/v1/orders/{id}
     * Soft cancellation and inventory rollback.
     */
    public function cancelOrder(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (!$id) {
            return Response::error('invalid_request', 'Missing order id in route.', 400);
        }

        // Delegate to updateStatus with status 'cancelled'
        $body = ['status' => 'cancelled'];
        $proxyReq = new Request(
            'PATCH',
            "/orders/{$id}/status",
            $request->getHeaders(),
            [],
            $body
        );
        $proxyReq = $proxyReq->withAttribute('id', $id)->withAttribute('route_params', ['id' => $id]);

        return $this->updateStatus($proxyReq);
    }

    /**
     * GET /api/v1/orders/{id}/invoice
     * Render branded A4 PDF invoice or 80mm thermal receipt.
     */
    public function invoice(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getQueryParam('id');
        $format = (string)$request->getQueryParam('format', 'branded');
        $download = (bool)$request->getQueryParam('download', false);

        if (empty($id)) {
            return Response::error('invalid_request', 'Missing order id parameter.', 400);
        }

        $stmt = $this->db->prepare("SELECT * FROM orders WHERE id = ? OR order_number = ? LIMIT 1");
        $stmt->execute([$id, $id]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            return Response::error('not_found', 'Order not found.', 404);
        }

        $invoiceService = new \App\Api\V1\Services\InvoiceService($this->db);
        $invoiceNumber = $invoiceService->ensureInvoiceNumber($order);

        // Fetch order items with product details
        $itemStmt = $this->db->prepare("
            SELECT oi.*, p.name AS product_name, p.slug AS product_slug, p.image_url 
            FROM order_items oi 
            LEFT JOIN products p ON oi.product_id = p.id 
            WHERE oi.order_id = ?
        ");
        $itemStmt->execute([$order['id']]);
        $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch site settings
        $settings = [];
        $sStmt = $this->db->query("SELECT setting_key, setting_value FROM settings");
        while ($row = $sStmt->fetch(PDO::FETCH_ASSOC)) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }

        if ($download || $request->getHeader('Accept') === 'application/json') {
            return Response::success([
                'invoice_number' => $invoiceNumber,
                'order_number'   => $order['order_number'] ?? $order['id'],
                'format'         => $format,
                'total_usd'      => (float)$order['total_usd'],
                'total_tzs'      => (float)$order['total_tzs'],
                'items_count'    => count($items),
            ]);
        }

        $html = $invoiceService->renderHtml($order, $items, $settings, $format);

        return new Response(200, ['Content-Type' => 'text/html; charset=UTF-8'], $html);
    }
}
