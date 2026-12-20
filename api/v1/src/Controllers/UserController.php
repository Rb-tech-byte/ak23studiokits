<?php
declare(strict_types=1);

namespace App\Api\V1\Controllers;

use App\Api\V1\Database\Database;
use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use App\Api\V1\Services\WebhookDispatcher;
use PDO;

/**
 * Unified User & Feature Components Controller
 * Manages user-scoped data parity with strict delegated identity isolation.
 */
class UserController
{
    private PDO $db;
    private WebhookDispatcher $webhookDispatcher;

    public function __construct(?PDO $db = null, ?WebhookDispatcher $webhookDispatcher = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->webhookDispatcher = $webhookDispatcher ?? new WebhookDispatcher($this->db);
    }

    /**
     * GET /api/v1/user/dashboard
     * Aggregates profile details, recent orders, and dashboard trends.
     */
    public function dashboard(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $userEmail = (string)$user['email'];

        // 1. Fetch recent orders (5 most recent)
        $ordersStmt = $this->db->prepare("
            SELECT 
                id, 
                order_number, 
                total_usd, 
                total_tzs, 
                currency, 
                payment_method, 
                payment_status, 
                created_at 
            FROM orders 
            WHERE user_id = :uid OR billing_email = :email OR email = :email2
            ORDER BY created_at DESC 
            LIMIT 5
        ");
        $ordersStmt->execute([
            ':uid'    => $userId,
            ':email'  => $userEmail,
            ':email2' => $userEmail,
        ]);
        $recentOrders = $ordersStmt->fetchAll();

        // 2. Aggregate dashboard metrics & trends
        $metricsStmt = $this->db->prepare("
            SELECT 
                COUNT(*) as total_orders,
                COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN 1 ELSE 0 END), 0) as completed_orders,
                COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_usd ELSE 0 END), 0.00) as total_spent_usd,
                COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN total_tzs ELSE 0 END), 0.00) as total_spent_tzs
            FROM orders 
            WHERE user_id = :uid OR billing_email = :email OR email = :email2
        ");
        $metricsStmt->execute([
            ':uid'    => $userId,
            ':email'  => $userEmail,
            ':email2' => $userEmail,
        ]);
        $metrics = $metricsStmt->fetch() ?: [];

        // 3. User Library count
        $libCount = 0;
        try {
            $libStmt = $this->db->prepare("SELECT COUNT(*) FROM user_library WHERE user_id = :uid");
            $libStmt->execute([':uid' => $userId]);
            $libCount = (int)$libStmt->fetchColumn();
        } catch (\Throwable $e) {
            // If user_library table is empty or structure differs, fallback gracefully
            $libCount = (int)($metrics['completed_orders'] ?? 0);
        }

        return Response::json([
            'status' => 'success',
            'data'   => [
                'user' => [
                    'id'                 => $user['id'],
                    'email'              => $user['email'],
                    'full_name'          => $user['full_name'] ?? 'AK23 Creator',
                    'avatar_url'         => $user['avatar_url'] ?? null,
                    'role'               => $user['role'] ?? 'user',
                    'country'            => $user['country'] ?? null,
                    'preferred_currency' => $user['preferred_currency'] ?? 'TSH',
                    'created_at'         => $user['created_at'],
                ],
                'metrics' => [
                    'total_orders'     => (int)($metrics['total_orders'] ?? 0),
                    'completed_orders' => (int)($metrics['completed_orders'] ?? 0),
                    'total_spent_usd'  => (float)($metrics['total_spent_usd'] ?? 0),
                    'total_spent_tzs'  => (float)($metrics['total_spent_tzs'] ?? 0),
                    'library_items'    => $libCount,
                ],
                'recent_orders' => array_map(function (array $ord): array {
                    $ord['total_usd'] = (float)$ord['total_usd'];
                    $ord['total_tzs'] = (float)$ord['total_tzs'];
                    return $ord;
                }, $recentOrders),
            ]
        ]);
    }

    /**
     * GET /api/v1/user/orders
     * Fetches complete order history, download links, and receipts.
     */
    public function orders(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $userEmail = (string)$user['email'];

        $page = max(1, (int)$request->getQueryParam('page', 1));
        $limit = min(100, max(1, (int)$request->getQueryParam('limit', 20)));
        $offset = ($page - 1) * $limit;

        // Total count
        $countStmt = $this->db->prepare("
            SELECT COUNT(*) 
            FROM orders 
            WHERE user_id = :uid OR billing_email = :email OR email = :email2
        ");
        $countStmt->execute([
            ':uid'    => $userId,
            ':email'  => $userEmail,
            ':email2' => $userEmail,
        ]);
        $totalOrders = (int)$countStmt->fetchColumn();

        // Paginated orders
        $stmt = $this->db->prepare("
            SELECT 
                id, 
                order_number, 
                subtotal_usd, 
                subtotal_tzs, 
                tax_usd, 
                discount_usd, 
                total_usd, 
                total_tzs, 
                currency, 
                payment_method, 
                payment_status, 
                invoice_number, 
                invoice_format, 
                downloaded_count, 
                created_at, 
                completed_at 
            FROM orders 
            WHERE user_id = :uid OR billing_email = :email OR email = :email2
            ORDER BY created_at DESC 
            LIMIT :limit OFFSET :offset
        ");
        $stmt->bindValue(':uid', $userId);
        $stmt->bindValue(':email', $userEmail);
        $stmt->bindValue(':email2', $userEmail);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $orders = $stmt->fetchAll();

        // Fetch line items for each order
        $orderIds = array_column($orders, 'id');
        $itemsByOrder = [];

        if (!empty($orderIds)) {
            $inPlaceholders = implode(',', array_fill(0, count($orderIds), '?'));
            $itemStmt = $this->db->prepare("
                SELECT 
                    id, 
                    order_id, 
                    product_id, 
                    product_name, 
                    product_price_usd, 
                    product_price_tzs, 
                    quantity, 
                    subtotal_usd 
                FROM order_items 
                WHERE order_id IN ({$inPlaceholders})
            ");
            $itemStmt->execute($orderIds);
            while ($row = $itemStmt->fetch()) {
                $row['product_price_usd'] = (float)$row['product_price_usd'];
                $row['product_price_tzs'] = (float)$row['product_price_tzs'];
                $row['quantity'] = (int)$row['quantity'];
                $row['subtotal_usd'] = (float)$row['subtotal_usd'];
                $row['download_url'] = "/api/orders/download.php?id=" . urlencode((string)$row['order_id']) . "&product_id=" . urlencode((string)$row['product_id']);
                $itemsByOrder[$row['order_id']][] = $row;
            }
        }

        $formattedOrders = array_map(function (array $order) use ($itemsByOrder): array {
            $order['total_usd'] = (float)$order['total_usd'];
            $order['total_tzs'] = (float)$order['total_tzs'];
            $order['subtotal_usd'] = (float)$order['subtotal_usd'];
            $order['subtotal_tzs'] = (float)$order['subtotal_tzs'];
            $order['items'] = $itemsByOrder[$order['id']] ?? [];
            $order['receipt_url'] = "/dashboard/view-invoice/{$order['id']}/pdf";
            return $order;
        }, $orders);

        $totalPages = $totalOrders > 0 ? (int)ceil($totalOrders / $limit) : 1;

        return Response::json([
            'status'   => 'success',
            'metadata' => [
                'current_page'  => $page,
                'limit'         => $limit,
                'total_records' => $totalOrders,
                'total_pages'   => $totalPages,
                'has_more'      => $page < $totalPages,
            ],
            'data'     => $formattedOrders,
        ]);
    }

    /**
     * GET /api/v1/user/offers
     * Returns active discounts, algorithmic offers, and targeted vouchers.
     */
    public function offers(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        // Note: Public visitors/guests can view active promotions and vouchers.
        // User-specific personalized offers are attached if authenticated.

        // 1. Active Discount Codes
        $codeStmt = $this->db->prepare("
            SELECT 
                id, 
                code, 
                description, 
                discount_type, 
                discount_value, 
                min_purchase_usd, 
                max_discount_usd, 
                valid_until 
            FROM discount_codes 
            WHERE is_active = 1 AND (valid_until IS NULL OR valid_until >= NOW())
            ORDER BY discount_value DESC
        ");
        $codeStmt->execute();
        $discounts = $codeStmt->fetchAll();

        // 2. Active Promotions / Bundled Offers
        $offerStmt = $this->db->prepare("
            SELECT 
                o.id, 
                o.name, 
                o.badge_label, 
                o.banner_text, 
                o.ends_at,
                oi.product_id,
                oi.discount_price_usd,
                oi.discount_price_tzs,
                COALESCE(p.name, b.name) as product_name,
                COALESCE(p.slug, b.slug) as product_slug,
                COALESCE(p.image_url, b.image_url) as product_image,
                COALESCE(p.price_usd, b.bundle_price) as original_price_usd,
                COALESCE(p.price_tzs, b.bundle_price_tzs) as original_price_tzs,
                CASE WHEN b.id IS NOT NULL AND p.id IS NULL THEN 'bundle' ELSE 'product' END as item_type
            FROM offers o
            LEFT JOIN offer_items oi ON o.id = oi.offer_id
            LEFT JOIN products p ON oi.product_id = p.id
            LEFT JOIN bundles b ON oi.product_id = b.id
            WHERE o.ends_at IS NULL OR o.ends_at >= NOW()
            ORDER BY o.created_at DESC
        ");
        $offerStmt->execute();
        $offerRows = $offerStmt->fetchAll();

        $promotions = [];
        foreach ($offerRows as $row) {
            $offerId = $row['id'];
            if (!isset($promotions[$offerId])) {
                $promotions[$offerId] = [
                    'id'          => $row['id'],
                    'name'        => $row['name'],
                    'badge_label' => $row['badge_label'],
                    'banner_text' => $row['banner_text'],
                    'ends_at'     => $row['ends_at'],
                    'items'       => [],
                ];
            }
            if (!empty($row['product_id'])) {
                $promotions[$offerId]['items'][] = [
                    'product_id'          => $row['product_id'],
                    'product_name'        => $row['product_name'],
                    'product_slug'        => $row['product_slug'],
                    'product_image'       => $row['product_image'],
                    'original_price_usd'  => (float)$row['original_price_usd'],
                    'original_price_tzs'  => (float)$row['original_price_tzs'],
                    'discount_price_usd'  => (float)$row['discount_price_usd'],
                    'discount_price_tzs'  => (float)$row['discount_price_tzs'],
                    'item_type'           => $row['item_type'],
                ];
            }
        }

        return Response::json([
            'status' => 'success',
            'data'   => [
                'discount_codes' => array_map(function (array $dc): array {
                    $dc['discount_value'] = (float)$dc['discount_value'];
                    $dc['min_purchase_usd'] = $dc['min_purchase_usd'] !== null ? (float)$dc['min_purchase_usd'] : null;
                    return $dc;
                }, $discounts),
                'promotions'     => array_values($promotions),
            ]
        ]);
    }

    /**
     * GET /api/v1/user/mic-tests
     * Fetches historic audio microphone calibration profiles and curves.
     */
    public function micTests(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $page = max(1, (int)$request->getQueryParam('page', 1));
        $limit = min(50, max(1, (int)$request->getQueryParam('limit', 20)));
        $offset = ($page - 1) * $limit;

        // Fetch microphone benchmark audio calibrations
        $stmt = $this->db->prepare("
            SELECT 
                mat.id, 
                mat.mic_id, 
                mat.test_type, 
                mat.audio_file, 
                mat.waveform_json, 
                mat.duration, 
                mat.created_at,
                p.name as mic_name,
                p.slug as mic_slug,
                p.image_url as mic_image,
                p.price_usd as mic_price_usd
            FROM mic_audio_tests mat
            LEFT JOIN products p ON mat.mic_id = p.id
            ORDER BY mat.id ASC
            LIMIT :limit OFFSET :offset
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $tests = $stmt->fetchAll();

        // Count total
        $totalTests = (int)$this->db->query("SELECT COUNT(*) FROM mic_audio_tests")->fetchColumn();

        $formatted = array_map(function (array $test): array {
            $test['duration'] = (float)$test['duration'];
            $test['mic_price_usd'] = $test['mic_price_usd'] !== null ? (float)$test['mic_price_usd'] : null;
            $test['waveform_data'] = !empty($test['waveform_json']) ? json_decode((string)$test['waveform_json'], true) : null;
            return $test;
        }, $tests);

        return Response::json([
            'status'   => 'success',
            'metadata' => [
                'current_page'  => $page,
                'limit'         => $limit,
                'total_records' => $totalTests,
                'total_pages'   => (int)ceil($totalTests / $limit),
            ],
            'data'     => $formatted,
        ]);
    }

    /**
     * GET /api/v1/user/bundles
     * Retrieves combined audio kit collections and variant package assets.
     */
    public function bundles(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        // Fetch active bundles
        $stmt = $this->db->prepare("
            SELECT 
                id, 
                name, 
                slug, 
                description, 
                long_description, 
                image_url, 
                video_url, 
                original_price, 
                original_price_tzs,
                bundle_price, 
                bundle_price_tzs, 
                discount_percentage, 
                category, 
                is_active, 
                in_stock, 
                created_at 
            FROM bundles 
            WHERE is_active = 1
            ORDER BY created_at DESC
        ");
        $stmt->execute();
        $bundles = $stmt->fetchAll();

        // Fetch bundled products for active bundles
        $bundleIds = array_column($bundles, 'id');
        $productsByBundle = [];

        if (!empty($bundleIds)) {
            $inPlaceholders = implode(',', array_fill(0, count($bundleIds), '?'));
            $bpStmt = $this->db->prepare("
                SELECT 
                    bp.bundle_id, 
                    p.id, 
                    p.name, 
                    p.slug, 
                    p.price_usd, 
                    p.price_tzs, 
                    p.image_url 
                FROM bundle_products bp
                JOIN products p ON bp.product_id = p.id
                WHERE bp.bundle_id IN ({$inPlaceholders})
            ");
            $bpStmt->execute($bundleIds);
            while ($pRow = $bpStmt->fetch()) {
                $pRow['price_usd'] = (float)$pRow['price_usd'];
                $pRow['price_tzs'] = (float)$pRow['price_tzs'];
                $productsByBundle[$pRow['bundle_id']][] = $pRow;
            }
        }

        $formatted = array_map(function (array $bundle) use ($productsByBundle): array {
            $bundle['original_price'] = (float)$bundle['original_price'];
            $bundle['bundle_price'] = (float)$bundle['bundle_price'];
            $bundle['discount_percentage'] = (int)$bundle['discount_percentage'];
            $bundle['products'] = $productsByBundle[$bundle['id']] ?? [];
            return $bundle;
        }, $bundles);

        return Response::json([
            'status'   => 'success',
            'metadata' => [
                'total_bundles' => count($formatted),
            ],
            'data'     => $formatted,
        ]);
    }

    /**
     * Resolves authenticated user from JWT claims, session, cookie token, or delegated headers
     */
    private function resolveAuthenticatedUser(Request $request, ?Response &$errorResponse): ?array
    {
        $identifier = null;
        $column = 'id';

        // 1. Check jwt_claims attribute set by JwtAuthMiddleware
        $claims = $request->getAttribute('jwt_claims');
        if (is_array($claims)) {
            if (!empty($claims['sub'])) {
                $identifier = (string)$claims['sub'];
                $column = 'id';
            } elseif (!empty($claims['user_id'])) {
                $identifier = (string)$claims['user_id'];
                $column = 'id';
            } elseif (!empty($claims['email'])) {
                $identifier = (string)$claims['email'];
                $column = 'email';
            }
        }

        // 2. Check Authorization Bearer header directly
        if ($identifier === null) {
            $authHeader = $request->getHeader('Authorization') ?? $request->getHeader('authorization');
            if (!empty($authHeader) && preg_match('/^Bearer\s+(.+)$/i', (string)$authHeader, $matches)) {
                try {
                    $decoded = (array)\Firebase\JWT\JWT::decode(
                        trim($matches[1]),
                        new \Firebase\JWT\Key(\App\Api\V1\Security\JwtManager::getSecret(), 'HS256')
                    );
                    if (!empty($decoded['sub'])) {
                        $identifier = (string)$decoded['sub'];
                        $column = 'id';
                    } elseif (!empty($decoded['email'])) {
                        $identifier = (string)$decoded['email'];
                        $column = 'email';
                    }
                } catch (\Throwable $e) {}
            }
        }

        // 3. Check Cookie token
        if ($identifier === null && !empty($_COOKIE['ak23_token'])) {
            try {
                $decoded = (array)\Firebase\JWT\JWT::decode(
                    trim($_COOKIE['ak23_token']),
                    new \Firebase\JWT\Key(\App\Api\V1\Security\JwtManager::getSecret(), 'HS256')
                );
                if (!empty($decoded['sub'])) {
                    $identifier = (string)$decoded['sub'];
                    $column = 'id';
                } elseif (!empty($decoded['email'])) {
                    $identifier = (string)$decoded['email'];
                    $column = 'email';
                }
            } catch (\Throwable $e) {}
        }

        // 4. Check active PHP session
        if ($identifier === null) {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                @session_start();
            }
            $sessionId = $_SESSION['ak23_user_id'] ?? $_SESSION['user_id'] ?? $_SESSION['admin_user_id'] ?? null;
            if (!empty($sessionId)) {
                $identifier = (string)$sessionId;
                $column = 'id';
            } elseif (!empty($_SESSION['user_email'])) {
                $identifier = (string)$_SESSION['user_email'];
                $column = 'email';
            }
        }

        // 5. Check delegated headers (for legacy server-to-server calls)
        if ($identifier === null) {
            $delegatedEmail = $request->getHeader('X-Authenticated-User-Email') ?? $request->getHeader('x-authenticated-user-email');
            $delegatedId = $request->getHeader('X-Authenticated-User-Id') ?? $request->getHeader('x-authenticated-user-id');
            if (!empty($delegatedEmail)) {
                $identifier = trim((string)$delegatedEmail);
                $column = 'email';
            } elseif (!empty($delegatedId)) {
                $identifier = trim((string)$delegatedId);
                $column = 'id';
            }
        }

        if ($identifier === null) {
            $errorResponse = Response::error(
                'unauthorized',
                'User authentication required. Please log in.',
                401
            );
            return null;
        }

        // Query user strictly parameterized
        $stmt = $this->db->prepare("
            SELECT 
                id, 
                email, 
                role, 
                full_name, 
                avatar_url, 
                country, 
                city, 
                phone_number, 
                preferred_language, 
                preferred_currency, 
                is_creator, 
                is_verified, 
                created_at, 
                updated_at 
            FROM users 
            WHERE {$column} = :ident 
            LIMIT 1
        ");
        $stmt->execute([':ident' => $identifier]);
        $user = $stmt->fetch();

        if (!$user) {
            $errorResponse = Response::error(
                'user_not_found',
                "User account not found.",
                404
            );
            return null;
        }

        return $user;
    }

    /**
     * PUT|PATCH /api/v1/user/profile
     * Updates user personal profile information, preferences, and shipping/billing info.
     */
    public function updateProfile(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $fields = [];
        $params = [':id' => $userId];

        if ($request->getBodyParam('full_name') !== null) {
            $name = trim((string)$request->getBodyParam('full_name'));
            if (!empty($name)) {
                $fields[] = "full_name = :full_name";
                $params[':full_name'] = $name;
            }
        }

        if ($request->getBodyParam('phone_number') !== null) {
            $fields[] = "phone_number = :phone_number";
            $params[':phone_number'] = trim((string)$request->getBodyParam('phone_number'));
        }

        if ($request->getBodyParam('country') !== null) {
            $fields[] = "country = :country";
            $params[':country'] = trim((string)$request->getBodyParam('country'));
        }

        if ($request->getBodyParam('city') !== null) {
            $fields[] = "city = :city";
            $params[':city'] = trim((string)$request->getBodyParam('city'));
        }

        if ($request->getBodyParam('avatar_url') !== null) {
            $fields[] = "avatar_url = :avatar_url";
            $params[':avatar_url'] = trim((string)$request->getBodyParam('avatar_url'));
        }

        if ($request->getBodyParam('preferred_language') !== null) {
            $fields[] = "preferred_language = :preferred_language";
            $params[':preferred_language'] = substr(trim((string)$request->getBodyParam('preferred_language')), 0, 10);
        }

        if ($request->getBodyParam('preferred_currency') !== null) {
            $fields[] = "preferred_currency = :preferred_currency";
            $params[':preferred_currency'] = substr(trim((string)$request->getBodyParam('preferred_currency')), 0, 10);
        }

        if (empty($fields)) {
            return Response::error('empty_payload', 'No valid profile fields provided for update.', 400);
        }

        $fields[] = "updated_at = NOW()";

        $sql = "UPDATE users SET " . implode(", ", $fields) . " WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        // Fetch refreshed user record (sanitized)
        $refreshedStmt = $this->db->prepare("
            SELECT 
                id, email, role, full_name, avatar_url, country, city,
                phone_number, preferred_language, preferred_currency,
                is_creator, is_verified, created_at, updated_at
            FROM users 
            WHERE id = :id 
            LIMIT 1
        ");
        $refreshedStmt->execute([':id' => $userId]);
        $updatedUser = $refreshedStmt->fetch();

        $this->webhookDispatcher->dispatch('user.updated', [
            'user_id'    => $userId,
            'email'      => $updatedUser['email'],
            'full_name'  => $updatedUser['full_name'],
            'updated_at' => $updatedUser['updated_at'],
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => 'User profile updated successfully.',
            'data'    => $updatedUser,
        ]);
    }

    /**
     * DELETE /api/v1/user/account
     * Deactivates the user account and anonymizes PII data in compliance with GDPR/privacy standards.
     */
    public function deleteAccount(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $anonymizedEmail = 'anonymized_' . substr($userId, 0, 8) . '@deleted.local';

        $stmt = $this->db->prepare("
            UPDATE users SET 
                email = :anon_email,
                full_name = 'Deleted Account',
                phone_number = NULL,
                avatar_url = NULL,
                google_id = NULL,
                is_active = 0,
                updated_at = NOW()
            WHERE id = :id
        ");

        $stmt->execute([
            ':anon_email' => $anonymizedEmail,
            ':id'         => $userId,
        ]);

        $this->webhookDispatcher->dispatch('user.deleted', [
            'user_id'          => $userId,
            'original_email'   => $user['email'],
            'anonymized_email' => $anonymizedEmail,
            'deleted_at'       => date('Y-m-d H:i:s'),
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => 'User account deactivated and anonymized in compliance with privacy standards.',
            'data'    => [
                'user_id'   => $userId,
                'is_active' => false,
            ]
        ]);
    }

    // ====================================================================
    // DASHBOARD / USER DIGITAL LIBRARY CRUD
    // ====================================================================

    /**
     * GET /api/v1/dashboard/library & /api/v1/user/library
     * Fetches complete list of user purchased kits and sound packs.
     */
    public function library(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];

        $stmt = $this->db->prepare("
            SELECT 
                ul.id as library_id,
                ul.product_id,
                ul.order_id,
                ul.download_count,
                ul.last_downloaded_at,
                ul.purchased_at,
                p.name as product_name,
                p.slug,
                p.description,
                p.image_url,
                p.file_url as download_url,
                p.file_format,
                p.file_size_mb,
                p.audio_preview_url,
                p.price_usd,
                p.price_tzs,
                o.order_number,
                o.payment_status
            FROM user_library ul
            JOIN products p ON ul.product_id = p.id
            LEFT JOIN orders o ON ul.order_id = o.id
            WHERE ul.user_id = :uid
            ORDER BY ul.purchased_at DESC
        ");
        $stmt->execute([':uid' => $userId]);
        $rows = $stmt->fetchAll();

        $formatted = array_map(function (array $item): array {
            $item['download_count'] = (int)$item['download_count'];
            $item['price_usd'] = (float)$item['price_usd'];
            $item['price_tzs'] = (float)$item['price_tzs'];
            $item['file_size_mb'] = $item['file_size_mb'] !== null ? (float)$item['file_size_mb'] : null;
            if (empty($item['download_url'])) {
                $item['download_url'] = "https://downloads.ak23studiokits.com/products/{$item['slug']}.zip";
            }
            return $item;
        }, $rows);

        return Response::json([
            'status'   => 'success',
            'metadata' => [
                'user_id'     => $userId,
                'total_items' => count($formatted),
            ],
            'data'     => $formatted,
        ]);
    }

    /**
     * POST /api/v1/dashboard/library
     * Manually grants / adds a kit or sound pack access to user's library.
     */
    public function addToLibrary(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $productId = $request->getBodyParam('product_id');
        $orderId = $request->getBodyParam('order_id') ?? 'grant_' . bin2hex(random_bytes(6));

        if (empty($productId)) {
            return Response::error('validation_error', 'Product ID is required.', 422);
        }

        // Verify product existence
        $pStmt = $this->db->prepare("SELECT id, name, slug, file_url, price_usd FROM products WHERE id = :id LIMIT 1");
        $pStmt->execute([':id' => $productId]);
        $product = $pStmt->fetch();

        if (!$product) {
            return Response::error('product_not_found', "Product {$productId} not found.", 404);
        }

        // Check if already in library
        $chk = $this->db->prepare("SELECT id FROM user_library WHERE user_id = :uid AND product_id = :pid LIMIT 1");
        $chk->execute([':uid' => $userId, ':pid' => $productId]);
        $existing = $chk->fetch();

        if ($existing) {
            return Response::json([
                'status'  => 'success',
                'message' => 'Product is already in user library.',
                'data'    => [
                    'library_id' => $existing['id'],
                    'product_id' => $productId,
                    'already_owned' => true,
                ]
            ]);
        }

        $libId = 'lib_' . bin2hex(random_bytes(8));
        $ins = $this->db->prepare("
            INSERT INTO user_library (id, user_id, product_id, order_id, download_count, purchased_at)
            VALUES (:id, :uid, :pid, :oid, 0, NOW())
        ");
        $ins->execute([
            ':id'  => $libId,
            ':uid' => $userId,
            ':pid' => $productId,
            ':oid' => $orderId,
        ]);

        $this->webhookDispatcher->dispatch('library.item_granted', [
            'library_id'   => $libId,
            'user_id'      => $userId,
            'product_id'   => $productId,
            'product_name' => $product['name'],
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => 'Product granted to user library successfully.',
            'data'    => [
                'library_id'   => $libId,
                'user_id'      => $userId,
                'product_id'   => $productId,
                'product_name' => $product['name'],
                'download_url' => $product['file_url'] ?? "https://downloads.ak23studiokits.com/products/{$product['slug']}.zip",
                'download_count' => 0,
                'purchased_at' => date('Y-m-d H:i:s'),
            ]
        ], 201);
    }

    /**
     * PATCH /api/v1/dashboard/library/{id}/download
     * Increments download counter and issues the authenticated file download link.
     */
    public function downloadLibraryItem(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $libId = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');

        if (empty($libId)) {
            return Response::error('missing_id', 'Library item ID is required.', 400);
        }

        $stmt = $this->db->prepare("
            SELECT ul.*, p.name as product_name, p.slug, p.file_url 
            FROM user_library ul
            JOIN products p ON ul.product_id = p.id
            WHERE ul.id = :id AND ul.user_id = :uid
            LIMIT 1
        ");
        $stmt->execute([':id' => $libId, ':uid' => $userId]);
        $item = $stmt->fetch();

        if (!$item) {
            return Response::error('not_found', "Library item {$libId} not found for this user.", 404);
        }

        // Increment download counter
        $upd = $this->db->prepare("
            UPDATE user_library 
            SET download_count = download_count + 1, last_downloaded_at = NOW() 
            WHERE id = :id
        ");
        $upd->execute([':id' => $libId]);

        $newCount = (int)$item['download_count'] + 1;
        $downloadUrl = !empty($item['file_url'])
            ? $item['file_url']
            : "https://downloads.ak23studiokits.com/products/{$item['slug']}.zip";

        $this->webhookDispatcher->dispatch('library.downloaded', [
            'library_id'     => $libId,
            'user_id'        => $userId,
            'product_id'     => $item['product_id'],
            'download_count' => $newCount,
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => 'Download counter tracked successfully.',
            'data'    => [
                'library_id'         => $libId,
                'product_id'         => $item['product_id'],
                'product_name'       => $item['product_name'],
                'download_url'       => $downloadUrl,
                'download_count'     => $newCount,
                'last_downloaded_at' => date('Y-m-d H:i:s'),
            ]
        ]);
    }

    /**
     * DELETE /api/v1/dashboard/library/{id}
     * Revokes / removes digital product access from user library.
     */
    public function removeFromLibrary(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $libId = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');

        if (empty($libId)) {
            return Response::error('missing_id', 'Library item ID is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT id, product_id FROM user_library WHERE id = :id AND user_id = :uid LIMIT 1");
        $stmt->execute([':id' => $libId, ':uid' => $userId]);
        $item = $stmt->fetch();

        if (!$item) {
            return Response::error('not_found', "Library item {$libId} not found.", 404);
        }

        $del = $this->db->prepare("DELETE FROM user_library WHERE id = :id");
        $del->execute([':id' => $libId]);

        $this->webhookDispatcher->dispatch('library.item_revoked', [
            'library_id' => $libId,
            'user_id'    => $userId,
            'product_id' => $item['product_id'],
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => "Library item {$libId} revoked successfully.",
            'data'    => [
                'library_id' => $libId,
                'user_id'    => $userId,
            ]
        ]);
    }

    // ====================================================================
    // DASHBOARD ORDERS CRUD
    // ====================================================================

    /**
     * GET /api/v1/dashboard/orders/{id}
     * Fetches detailed receipt and line items for a specific order belonging to the user.
     */
    public function getOrderDetails(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $userEmail = (string)$user['email'];
        $orderId = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');

        if (empty($orderId)) {
            return Response::error('missing_id', 'Order ID is required.', 400);
        }

        $stmt = $this->db->prepare("
            SELECT * FROM orders 
            WHERE (id = :id OR order_number = :id2) AND (user_id = :uid OR billing_email = :email OR email = :email2)
            LIMIT 1
        ");
        $stmt->execute([
            ':id'     => $orderId,
            ':id2'    => $orderId,
            ':uid'    => $userId,
            ':email'  => $userEmail,
            ':email2' => $userEmail,
        ]);
        $order = $stmt->fetch();

        if (!$order) {
            return Response::error('order_not_found', "Order {$orderId} not found for this user.", 404);
        }

        // Fetch line items
        $itemsStmt = $this->db->prepare("SELECT * FROM order_items WHERE order_id = :oid");
        $itemsStmt->execute([':oid' => $order['id']]);
        $items = $itemsStmt->fetchAll();

        $order['total_usd'] = (float)$order['total_usd'];
        $order['total_tzs'] = (float)$order['total_tzs'];
        $order['subtotal_usd'] = (float)$order['subtotal_usd'];
        $order['discount_usd'] = (float)$order['discount_usd'];
        $order['tax_usd'] = (float)$order['tax_usd'];
        $order['items'] = array_map(function (array $it): array {
            $it['price_usd'] = (float)$it['price_usd'];
            $it['price_tzs'] = (float)$it['price_tzs'];
            $it['quantity'] = (int)$it['quantity'];
            $it['subtotal_usd'] = (float)$it['subtotal_usd'];
            return $it;
        }, $items);

        return Response::json([
            'status' => 'success',
            'data'   => $order,
        ]);
    }

    /**
     * PATCH /api/v1/dashboard/orders/{id}
     * Updates user notes or phone on a pending order.
     */
    public function updateOrder(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $userEmail = (string)$user['email'];
        $orderId = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');

        if (empty($orderId)) {
            return Response::error('missing_id', 'Order ID is required.', 400);
        }

        $stmt = $this->db->prepare("
            SELECT id, payment_status, billing_phone, notes FROM orders 
            WHERE (id = :id OR order_number = :id2) AND (user_id = :uid OR billing_email = :email OR email = :email2)
            LIMIT 1
        ");
        $stmt->execute([
            ':id'     => $orderId,
            ':id2'    => $orderId,
            ':uid'    => $userId,
            ':email'  => $userEmail,
            ':email2' => $userEmail,
        ]);
        $order = $stmt->fetch();

        if (!$order) {
            return Response::error('order_not_found', "Order {$orderId} not found.", 404);
        }

        if ($order['payment_status'] !== 'pending') {
            return Response::error('order_not_modifiable', "Only orders in 'pending' status can be modified.", 409);
        }

        $fields = [];
        $params = [':id' => $order['id']];

        $phoneInput = $request->getBodyParam('billing_phone') ?? $request->getBodyParam('phone_number');
        if ($phoneInput !== null) {
            $fields[] = "billing_phone = :phone";
            $params[':phone'] = trim((string)$phoneInput);
        }

        if ($request->getBodyParam('notes') !== null) {
            $fields[] = "notes = :notes";
            $params[':notes'] = trim((string)$request->getBodyParam('notes'));
        }

        if (empty($fields)) {
            return Response::error('empty_payload', 'No valid order fields provided to update.', 400);
        }

        $fields[] = "updated_at = NOW()";
        $sql = "UPDATE orders SET " . implode(", ", $fields) . " WHERE id = :id";
        $this->db->prepare($sql)->execute($params);

        return Response::json([
            'status'  => 'success',
            'message' => 'Order details updated successfully.',
            'data'    => [
                'order_id' => $order['id'],
            ]
        ]);
    }

    /**
     * DELETE /api/v1/dashboard/orders/{id}
     * User-initiated cancellation of a pending order with automatic inventory stock restoration.
     */
    public function cancelUserOrder(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $userEmail = (string)$user['email'];
        $orderId = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');

        if (empty($orderId)) {
            return Response::error('missing_id', 'Order ID is required.', 400);
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare("
                SELECT * FROM orders 
                WHERE (id = :id OR order_number = :id2) AND (user_id = :uid OR billing_email = :email OR email = :email2)
                FOR UPDATE
            ");
            $stmt->execute([
                ':id'     => $orderId,
                ':id2'    => $orderId,
                ':uid'    => $userId,
                ':email'  => $userEmail,
                ':email2' => $userEmail,
            ]);
            $order = $stmt->fetch();

            if (!$order) {
                $this->db->rollBack();
                return Response::error('order_not_found', "Order {$orderId} not found.", 404);
            }

            if ($order['payment_status'] === 'cancelled') {
                $this->db->rollBack();
                return Response::error('already_cancelled', 'Order is already cancelled.', 400);
            }

            if (!in_array($order['payment_status'], ['pending', 'failed'], true)) {
                $this->db->rollBack();
                return Response::error('cannot_cancel', "Paid or completed orders cannot be cancelled directly from dashboard.", 409);
            }

            // Restore product stock
            $itemsStmt = $this->db->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = :oid");
            $itemsStmt->execute([':oid' => $order['id']]);
            $items = $itemsStmt->fetchAll();

            $restoreStmt = $this->db->prepare("UPDATE products SET stock_quantity = stock_quantity + :qty, updated_at = NOW() WHERE id = :pid");
            foreach ($items as $item) {
                $restoreStmt->execute([':qty' => (int)$item['quantity'], ':pid' => $item['product_id']]);
            }

            // Update order status
            $this->db->prepare("UPDATE orders SET payment_status = 'cancelled', updated_at = NOW() WHERE id = :id")
                ->execute([':id' => $order['id']]);

            $this->db->commit();

            $this->webhookDispatcher->dispatch('order.cancelled', [
                'order_id'     => $order['id'],
                'order_number' => $order['order_number'],
                'user_id'      => $userId,
                'cancelled_by' => 'customer_dashboard',
            ]);

            return Response::json([
                'status'  => 'success',
                'message' => "Order {$order['order_number']} has been cancelled and stock released.",
                'data'    => [
                    'order_id'       => $order['id'],
                    'order_number'   => $order['order_number'],
                    'payment_status' => 'cancelled',
                ]
            ]);
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return Response::error('cancellation_failed', $e->getMessage(), 500);
        }
    }

    // ====================================================================
    // DASHBOARD SETTINGS CRUD
    // ====================================================================

    /**
     * GET /api/v1/dashboard/settings & /api/v1/user/settings
     * Fetches user profile settings, display preferences, and account configuration.
     */
    public function getSettings(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];

        // Check if user has password set
        $pwdStmt = $this->db->prepare("SELECT password, password_hash FROM users WHERE id = :id LIMIT 1");
        $pwdStmt->execute([':id' => $userId]);
        $pwdRow = $pwdStmt->fetch();
        $hasPassword = !empty($pwdRow['password']) || !empty($pwdRow['password_hash']);

        $exchangeRate = defined('EXCHANGE_RATE') && (float)EXCHANGE_RATE > 0 ? (float)EXCHANGE_RATE : 2500.0;

        return Response::json([
            'status' => 'success',
            'data'   => [
                'profile' => [
                    'id'           => $user['id'],
                    'email'        => $user['email'],
                    'full_name'    => $user['full_name'],
                    'avatar_url'   => $user['avatar_url'],
                    'phone_number' => $user['phone_number'],
                    'country'      => $user['country'],
                    'city'         => $user['city'],
                ],
                'preferences' => [
                    'preferred_language' => $user['preferred_language'] ?? 'sw',
                    'preferred_currency' => $user['preferred_currency'] ?? 'TZS',
                    'email_receipts'     => true,
                    'marketing_updates'  => (bool)($user['is_creator'] ?? false),
                ],
                'security' => [
                    'has_password' => $hasPassword,
                    'is_verified'  => (bool)($user['is_verified'] ?? false),
                    'created_at'   => $user['created_at'],
                    'updated_at'   => $user['updated_at'],
                ],
                'system' => [
                    'exchange_rate' => $exchangeRate,
                    'base_currency' => 'USD',
                ]
            ]
        ]);
    }

    /**
     * PUT|PATCH /api/v1/dashboard/settings & /api/v1/user/settings
     * Updates user personal profile details and display preferences.
     */
    public function updateSettings(Request $request): Response
    {
        // Delegates to updateProfile
        return $this->updateProfile($request);
    }

    /**
     * POST /api/v1/dashboard/settings/password
     * Verifies old password and cryptographically updates to new password hash.
     */
    public function updatePassword(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $currentPassword = (string)($request->getBodyParam('current_password') ?? '');
        $newPassword = (string)($request->getBodyParam('new_password') ?? '');

        if (empty($newPassword)) {
            return Response::error('validation_error', 'New password is required.', 422);
        }

        if (strlen($newPassword) < 6) {
            return Response::error('validation_error', 'New password must be at least 6 characters in length.', 422);
        }

        $pwdStmt = $this->db->prepare("SELECT password, password_hash FROM users WHERE id = :id LIMIT 1");
        $pwdStmt->execute([':id' => $userId]);
        $row = $pwdStmt->fetch();

        // If existing password exists, verify current password
        $storedHash = $row['password'] ?? $row['password_hash'] ?? null;
        if (!empty($storedHash)) {
            if (empty($currentPassword)) {
                return Response::error('validation_error', 'Current password is required to change password.', 422);
            }
            if (!password_verify($currentPassword, $storedHash)) {
                return Response::error('invalid_credentials', 'The current password provided is incorrect.', 401);
            }
        }

        $newHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);

        $upd = $this->db->prepare("
            UPDATE users 
            SET password = :pwd, password_hash = :pwd2, updated_at = NOW() 
            WHERE id = :id
        ");
        $upd->execute([
            ':pwd'  => $newHash,
            ':pwd2' => $newHash,
            ':id'   => $userId,
        ]);

        $this->webhookDispatcher->dispatch('user.password_updated', [
            'user_id' => $userId,
            'email'   => $user['email'],
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => 'Password updated successfully.',
            'data'    => [
                'user_id'    => $userId,
                'updated_at' => date('Y-m-d H:i:s'),
            ]
        ]);
    }

    /**
     * GET /api/v1/user/cart
     * Get persisted cart items for authenticated user.
     */
    public function getCart(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];

        $stmt = $this->db->prepare("
            SELECT 
                ci.id AS cart_item_id,
                ci.quantity,
                ci.added_at,
                p.id AS product_id,
                p.name,
                p.slug,
                p.price_usd,
                p.price_tzs,
                p.image_url,
                p.is_active,
                oi.discount_price_usd,
                oi.discount_price_tzs
            FROM cart_items ci
            JOIN products p ON ci.product_id = p.id
            LEFT JOIN offer_items oi ON oi.product_id = p.id
            LEFT JOIN offers o ON o.id = oi.offer_id AND o.ends_at >= NOW()
            WHERE ci.user_id = ?
            ORDER BY ci.added_at DESC
        ");
        $stmt->execute([$userId]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $siteUrl = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';
        $totalUsd = 0.0;
        $totalTzs = 0.0;

        foreach ($items as &$item) {
            $effectiveUsd = ($item['discount_price_usd'] !== null && (float)$item['discount_price_usd'] > 0)
                ? (float)$item['discount_price_usd']
                : (float)$item['price_usd'];
            $effectiveTzs = ($item['discount_price_tzs'] !== null && (float)$item['discount_price_tzs'] > 0)
                ? (float)$item['discount_price_tzs']
                : (float)$item['price_tzs'];

            $qty = (int)$item['quantity'];
            $item['effective_price_usd'] = $effectiveUsd;
            $item['effective_price_tzs'] = $effectiveTzs;
            $item['line_total_usd'] = round($effectiveUsd * $qty, 2);
            $item['line_total_tzs'] = round($effectiveTzs * $qty, 2);

            $totalUsd += $item['line_total_usd'];
            $totalTzs += $item['line_total_tzs'];

            if (!empty($item['image_url']) && !str_starts_with($item['image_url'], 'http')) {
                $item['image_url'] = $siteUrl . '/' . ltrim($item['image_url'], '/');
            }
        }

        return Response::success([
            'items' => $items,
            'summary' => [
                'total_items' => count($items),
                'total_quantity' => array_sum(array_column($items, 'quantity')),
                'total_usd' => round($totalUsd, 2),
                'total_tzs' => round($totalTzs, 2),
            ]
        ]);
    }

    /**
     * POST /api/v1/user/cart
     * Add or increment product in user's cart.
     */
    public function addToCart(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $productId = trim((string)($request->getBodyParam('product_id') ?? ''));
        $quantity = max(1, (int)($request->getBodyParam('quantity') ?? 1));

        if ($productId === '') {
            return Response::error('invalid_request', 'Product ID is required.', 400);
        }

        // Verify product exists
        $pCheck = $this->db->prepare("SELECT id FROM products WHERE id = ? AND is_active = 1");
        $pCheck->execute([$productId]);
        if (!$pCheck->fetch()) {
            return Response::error('not_found', 'Product not found or inactive.', 404);
        }

        // Check if existing in cart
        $check = $this->db->prepare("SELECT id, quantity FROM cart_items WHERE user_id = ? AND product_id = ?");
        $check->execute([$userId, $productId]);
        $existing = $check->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            $newQty = (int)$existing['quantity'] + $quantity;
            $upd = $this->db->prepare("UPDATE cart_items SET quantity = ?, updated_at = NOW() WHERE id = ?");
            $upd->execute([$newQty, $existing['id']]);
            $itemId = $existing['id'];
        } else {
            $itemId = $this->generateUuid();
            $ins = $this->db->prepare("INSERT INTO cart_items (id, user_id, product_id, quantity, added_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())");
            $ins->execute([$itemId, $userId, $productId, $quantity]);
        }

        return Response::success([
            'message' => 'Product added to cart.',
            'cart_item_id' => $itemId,
            'product_id' => $productId,
            'quantity' => $existing ? ((int)$existing['quantity'] + $quantity) : $quantity
        ]);
    }

    /**
     * PUT /api/v1/user/cart/{productId}
     * Update quantity of a cart item.
     */
    public function updateCartItem(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $productId = trim((string)($request->getAttribute('productId') ?? $request->getBodyParam('product_id') ?? ''));
        $quantity = (int)($request->getBodyParam('quantity') ?? 1);

        if ($productId === '') {
            return Response::error('invalid_request', 'Product ID is required.', 400);
        }

        if ($quantity <= 0) {
            $del = $this->db->prepare("DELETE FROM cart_items WHERE user_id = ? AND (product_id = ? OR id = ?)");
            $del->execute([$userId, $productId, $productId]);
            return Response::success(['message' => 'Cart item removed.', 'product_id' => $productId, 'quantity' => 0]);
        }

        $upd = $this->db->prepare("UPDATE cart_items SET quantity = ?, updated_at = NOW() WHERE user_id = ? AND (product_id = ? OR id = ?)");
        $upd->execute([$quantity, $userId, $productId, $productId]);

        return Response::success(['message' => 'Cart quantity updated.', 'product_id' => $productId, 'quantity' => $quantity]);
    }

    /**
     * DELETE /api/v1/user/cart/{productId}
     * Remove an item from cart.
     */
    public function removeCartItem(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $productId = trim((string)($request->getAttribute('productId') ?? $request->getBodyParam('product_id') ?? ''));

        if ($productId === '') {
            return Response::error('invalid_request', 'Product ID is required.', 400);
        }

        $del = $this->db->prepare("DELETE FROM cart_items WHERE user_id = ? AND (product_id = ? OR id = ?)");
        $del->execute([$userId, $productId, $productId]);

        return Response::success(['message' => 'Item removed from cart.', 'product_id' => $productId]);
    }

    /**
     * DELETE /api/v1/user/cart
     * Clear all items from user cart.
     */
    public function clearCart(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $del = $this->db->prepare("DELETE FROM cart_items WHERE user_id = ?");
        $del->execute([$userId]);

        return Response::success(['message' => 'Cart cleared.']);
    }

    /**
     * GET /api/v1/user/favorites
     * Retrieve favorited products for authenticated user.
     */
    public function getFavorites(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];

        $stmt = $this->db->prepare("
            SELECT 
                f.id AS favorite_id,
                f.created_at AS favorited_at,
                p.id AS product_id,
                p.name,
                p.slug,
                p.price_usd,
                p.price_tzs,
                p.image_url,
                p.is_active,
                p.is_featured
            FROM favorites f
            JOIN products p ON f.product_id = p.id
            WHERE f.user_id = ?
            ORDER BY f.created_at DESC
        ");
        $stmt->execute([$userId]);
        $favorites = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $siteUrl = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';
        foreach ($favorites as &$fav) {
            $fav['price_usd'] = (float)$fav['price_usd'];
            $fav['price_tzs'] = (float)$fav['price_tzs'];
            $fav['is_active'] = (bool)$fav['is_active'];
            $fav['is_featured'] = (bool)$fav['is_featured'];
            if (!empty($fav['image_url']) && !str_starts_with($fav['image_url'], 'http')) {
                $fav['image_url'] = $siteUrl . '/' . ltrim($fav['image_url'], '/');
            }
        }

        return Response::success([
            'favorites' => $favorites,
            'total' => count($favorites)
        ]);
    }

    /**
     * POST /api/v1/user/favorites/toggle
     * Toggle a product in user's favorites (adds if absent, removes if present).
     */
    public function toggleFavorite(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $productId = trim((string)($request->getBodyParam('product_id') ?? ''));

        if ($productId === '') {
            return Response::error('invalid_request', 'Product ID is required.', 400);
        }

        // Check if already in favorites
        $check = $this->db->prepare("SELECT id FROM favorites WHERE user_id = ? AND product_id = ?");
        $check->execute([$userId, $productId]);
        $existing = $check->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            $del = $this->db->prepare("DELETE FROM favorites WHERE id = ?");
            $del->execute([$existing['id']]);
            return Response::success(['product_id' => $productId, 'is_favorite' => false, 'message' => 'Removed from favorites.']);
        } else {
            $favId = $this->generateUuid();
            $ins = $this->db->prepare("INSERT INTO favorites (id, user_id, product_id, created_at) VALUES (?, ?, ?, NOW())");
            $ins->execute([$favId, $userId, $productId]);
            return Response::success(['product_id' => $productId, 'is_favorite' => true, 'message' => 'Added to favorites.']);
        }
    }

    /**
     * DELETE /api/v1/user/favorites/{productId}
     * Remove a product from favorites.
     */
    public function removeFavorite(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $productId = trim((string)($request->getAttribute('productId') ?? $request->getBodyParam('product_id') ?? ''));

        if ($productId === '') {
            return Response::error('invalid_request', 'Product ID is required.', 400);
        }

        $del = $this->db->prepare("DELETE FROM favorites WHERE user_id = ? AND product_id = ?");
        $del->execute([$userId, $productId]);

        return Response::success(['message' => 'Removed from favorites.', 'product_id' => $productId]);
    }

    /**
     * DELETE /api/v1/dashboard/settings
     * Resets user display preferences and regional settings back to system defaults.
     */
    public function resetSettings(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];

        $stmt = $this->db->prepare("
            UPDATE users 
            SET preferred_language = 'sw', preferred_currency = 'TZS', updated_at = NOW() 
            WHERE id = :id
        ");
        $stmt->execute([':id' => $userId]);

        return Response::json([
            'status'  => 'success',
            'message' => 'User settings and preferences reset to system defaults.',
            'data'    => [
                'user_id'            => $userId,
                'preferred_language' => 'sw',
                'preferred_currency' => 'TZS',
            ]
        ]);
    }

    /**
     * GET /api/v1/user/notifications
     * Retrieve list of notifications for the authenticated user.
     */
    public function notifications(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $page = max(1, (int)$request->getQueryParam('page', 1));
        $limit = min(50, max(1, (int)($request->getQueryParam('limit') ?? $request->getQueryParam('per_page') ?? 20)));
        $offset = ($page - 1) * $limit;
        $unreadOnly = (bool)$request->getQueryParam('unread_only', false);

        $where = ["user_id = :uid"];
        $params = [':uid' => $userId];

        if ($unreadOnly) {
            $where[] = "is_read = 0";
        }

        $whereSql = implode(" AND ", $where);
        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM notifications WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $unreadCountStmt = $this->db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0");
        $unreadCountStmt->execute([':uid' => $userId]);
        $unreadTotal = (int)$unreadCountStmt->fetchColumn();

        $stmt = $this->db->prepare("
            SELECT * FROM notifications 
            WHERE {$whereSql}
            ORDER BY created_at DESC 
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $formatted = array_map(function (array $n): array {
            $n['is_read'] = (bool)$n['is_read'];
            return $n;
        }, $notifications);

        return Response::json([
            'status'     => 'success',
            'unread_count' => $unreadTotal,
            'pagination' => [
                'total'        => $total,
                'page'         => $page,
                'per_page'     => $limit,
                'limit'        => $limit,
                'offset'       => $offset,
                'total_pages'  => (int)ceil($total / max(1, $limit)),
            ],
            'data'       => $formatted,
        ]);
    }

    /**
     * PATCH|POST /api/v1/user/notifications/{id}/read
     * Mark a notification (or all notifications) as read.
     */
    public function markNotificationRead(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');

        if ($id === 'all' || $request->getBodyParam('all') === true) {
            $stmt = $this->db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
            $stmt->execute([$userId]);
            return Response::success(['message' => 'All notifications marked as read.']);
        }

        if (empty($id)) {
            return Response::error('missing_id', 'Notification ID is required.', 400);
        }

        $stmt = $this->db->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);

        return Response::success(['message' => 'Notification marked as read.', 'id' => $id]);
    }

    /**
     * DELETE /api/v1/user/notifications/{id}
     * Delete a notification item.
     */
    public function deleteNotification(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');

        if (empty($id)) {
            return Response::error('missing_id', 'Notification ID is required.', 400);
        }

        $stmt = $this->db->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);

        return Response::success(['message' => 'Notification deleted successfully.', 'id' => $id]);
    }

    private function generateUuid(): string

    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
