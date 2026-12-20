<?php
declare(strict_types=1);

namespace App\Api\V1\Controllers;

use App\Api\V1\Database\Database;
use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use App\Api\V1\Services\WebhookDispatcher;
use PDO;

/**
 * Growth, Marketing, and Engagement Ecosystem Controller
 * Manages affiliate tracking, viral social shares, customer reviews, and ad campaigns.
 */
class EcosystemController
{
    private PDO $db;
    private WebhookDispatcher $webhookDispatcher;

    public function __construct(?PDO $db = null, ?WebhookDispatcher $webhookDispatcher = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->webhookDispatcher = $webhookDispatcher ?? new WebhookDispatcher($this->db);
    }

    /**
     * POST /api/v1/ecosystem/affiliate/register-click
     * Logs an affiliate conversion tracking pixel event.
     */
    public function registerAffiliateClick(Request $request): Response
    {
        $affiliateCode = $request->getBodyParam('affiliate_code')
            ?? $request->getQueryParam('ref')
            ?? $request->getQueryParam('affiliate_code');

        if (empty($affiliateCode)) {
            return Response::error('invalid_request', 'Missing required affiliate_code parameter.', 400);
        }

        // Find affiliate by code
        $stmt = $this->db->prepare("
            SELECT id, user_id, affiliate_code, status 
            FROM affiliates 
            WHERE affiliate_code = :code AND status = 'active'
            LIMIT 1
        ");
        $stmt->execute([':code' => trim((string)$affiliateCode)]);
        $affiliate = $stmt->fetch();

        if (!$affiliate) {
            return Response::error('affiliate_not_found', 'No active affiliate found for this code.', 404);
        }

        $affiliateId = (string)$affiliate['id'];
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $userAgent = substr((string)$request->getHeader('User-Agent', 'Unknown'), 0, 500);
        $referrerUrl = substr((string)($request->getBodyParam('referrer_url') ?? $request->getHeader('Referer', '')), 0, 500);
        $landingPage = substr((string)($request->getBodyParam('landing_page') ?? '/'), 0, 500);

        // Record tracking event in affiliate_referrals
        $insertStmt = $this->db->prepare("
            INSERT INTO affiliate_referrals (affiliate_id, ip_address, user_agent, referrer_url, landing_page, converted, created_at)
            VALUES (:aff_id, :ip, :ua, :ref, :landing, 0, NOW())
        ");
        $insertStmt->execute([
            ':aff_id'  => $affiliateId,
            ':ip'      => $ipAddress,
            ':ua'      => $userAgent,
            ':ref'     => $referrerUrl,
            ':landing' => $landingPage,
        ]);

        $referralId = (int)$this->db->lastInsertId();

        // Increment total_clicks on affiliate profile
        $updStmt = $this->db->prepare("
            UPDATE affiliates 
            SET total_clicks = total_clicks + 1, updated_at = NOW() 
            WHERE id = :id
        ");
        $updStmt->execute([':id' => $affiliateId]);

        return Response::json([
            'status'  => 'success',
            'message' => 'Affiliate conversion click registered successfully.',
            'data'    => [
                'referral_id'    => $referralId,
                'affiliate_code' => $affiliateCode,
                'timestamp'      => gmdate('Y-m-d\TH:i:s\Z'),
            ]
        ], 201);
    }

    /**
     * POST /api/v1/ecosystem/reviews/submit
     * Processes user product feedback reviews and triggers moderation webhooks.
     */
    public function submitReview(Request $request): Response
    {
        $productId = $request->getBodyParam('product_id');
        $customerName = trim((string)($request->getBodyParam('customer_name') ?? ''));
        $message = trim((string)($request->getBodyParam('message') ?? ''));
        $rating = (int)($request->getBodyParam('rating') ?? 5);
        $customerPicture = $request->getBodyParam('customer_picture');
        $productPhoto = $request->getBodyParam('product_photo');
        $countryCode = substr(trim((string)($request->getBodyParam('country_code') ?? 'TZ')), 0, 10);
        $countryName = substr(trim((string)($request->getBodyParam('country_name') ?? 'Tanzania')), 0, 100);

        if (empty($productId) || empty($customerName) || empty($message)) {
            return Response::error(
                'invalid_request',
                'Fields product_id, customer_name, and message are required.',
                400
            );
        }

        if ($rating < 1 || $rating > 5) {
            return Response::error('invalid_rating', 'Rating must be an integer between 1 and 5.', 400);
        }

        // Verify product existence
        $prodStmt = $this->db->prepare("SELECT id, name FROM products WHERE id = :id LIMIT 1");
        $prodStmt->execute([':id' => $productId]);
        $product = $prodStmt->fetch();

        if (!$product) {
            return Response::error('product_not_found', 'Product not found.', 404);
        }

        $reviewId = 'rev_' . bin2hex(random_bytes(10));
        $token = bin2hex(random_bytes(16));

        $insertStmt = $this->db->prepare("
            INSERT INTO reviews (
                id, token, product_id, customer_name, customer_picture, product_photo,
                message, rating, status, country_code, country_name, verified_purchase, created_at
            ) VALUES (
                :id, :token, :product_id, :customer_name, :customer_picture, :product_photo,
                :message, :rating, 'pending', :country_code, :country_name, 1, NOW()
            )
        ");

        $insertStmt->execute([
            ':id'               => $reviewId,
            ':token'            => $token,
            ':product_id'       => $productId,
            ':customer_name'    => $customerName,
            ':customer_picture' => $customerPicture,
            ':product_photo'    => $productPhoto,
            ':message'          => $message,
            ':rating'           => $rating,
            ':country_code'     => $countryCode,
            ':country_name'     => $countryName,
        ]);

        // Dispatch real-time webhook event for Command Center moderation
        $this->webhookDispatcher->dispatch('review.submitted', [
            'review_id'     => $reviewId,
            'product_id'    => $productId,
            'product_name'  => $product['name'],
            'customer_name' => $customerName,
            'rating'        => $rating,
            'message'       => $message,
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => 'Review submitted successfully and queued for moderation.',
            'data'    => [
                'review_id'    => $reviewId,
                'status'       => 'pending',
                'product_name' => $product['name'],
                'rating'       => $rating,
            ]
        ], 201);
    }

    /**
     * POST /api/v1/ecosystem/share/track
     * Records viral social loop shares.
     */
    public function trackShare(Request $request): Response
    {
        $productIds = $request->getBodyParam('product_ids');
        $orderId = $request->getBodyParam('order_id');
        $label = $request->getBodyParam('label');

        if (empty($productIds) && empty($orderId) && empty($label)) {
            return Response::error('invalid_request', 'Missing required parameter (product_ids, order_id, or label).', 400);
        }

        $shareToken = 'sh_' . bin2hex(random_bytes(12));
        $encodedProducts = is_array($productIds) ? json_encode($productIds) : (string)($productIds ?? '');

        $stmt = $this->db->prepare("
            INSERT INTO shared_links (share_token, product_ids, order_id, created_at)
            VALUES (:token, :pids, :order_id, NOW())
        ");
        $stmt->execute([
            ':token'    => $shareToken,
            ':pids'     => $encodedProducts,
            ':order_id' => $orderId,
        ]);

        $siteUrl = defined('SITE_URL') && !empty(SITE_URL) ? rtrim(SITE_URL, '/') : '';
        if (empty($siteUrl) && isset($_SERVER['HTTP_HOST'])) {
            $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $siteUrl = "{$proto}://{$_SERVER['HTTP_HOST']}";
        }
        if (empty($siteUrl)) {
            $siteUrl = 'https://ak23studiokits.com';
        }
        $shareUrl = "{$siteUrl}/share?token={$shareToken}";

        return Response::json([
            'status'  => 'success',
            'message' => 'Social share recorded successfully.',
            'data'    => [
                'token'       => $shareToken,
                'share_token' => $shareToken,
                'url'         => $shareUrl,
                'share_url'   => $shareUrl,
                'timestamp'   => gmdate('Y-m-d\TH:i:s\Z'),
            ]
        ], 201);
    }

    /**
     * GET /api/v1/ecosystem/ads/campaigns
     * Returns targeted active ad creative banners and promo campaigns.
     */
    public function getAdCampaigns(Request $request): Response
    {
        $platform = $request->getQueryParam('platform');
        $limit = min(50, max(1, (int)$request->getQueryParam('limit', 10)));
        $page = max(1, (int)$request->getQueryParam('page', 1));
        $offset = ($page - 1) * $limit;

        $where = ["status = 'active'"];
        $params = [];

        if (!empty($platform)) {
            $where[] = "platform = :platform";
            $params[':platform'] = $platform;
        }

        $whereSql = "WHERE " . implode(" AND ", $where);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM ads_campaigns {$whereSql}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $stmt = $this->db->prepare("
            SELECT 
                id, 
                title, 
                slug, 
                platform, 
                short_description, 
                full_description, 
                thumbnail, 
                banner, 
                video_type, 
                video_url, 
                cta_text, 
                cta_url, 
                whatsapp_enabled, 
                whatsapp_number, 
                whatsapp_message, 
                views, 
                click_count, 
                whatsapp_clicks, 
                created_at 
            FROM ads_campaigns 
            {$whereSql}
            ORDER BY display_order ASC, created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $campaigns = $stmt->fetchAll();

        $formatted = array_map(function (array $c): array {
            $c['views'] = (int)$c['views'];
            $c['click_count'] = (int)$c['click_count'];
            $c['whatsapp_clicks'] = (int)$c['whatsapp_clicks'];
            $c['whatsapp_enabled'] = (bool)$c['whatsapp_enabled'];
            return $c;
        }, $campaigns);

        return Response::json([
            'status'   => 'success',
            'metadata' => [
                'current_page'  => $page,
                'limit'         => $limit,
                'total_records' => $total,
                'total_pages'   => (int)ceil($total / $limit),
            ],
            'data'     => $formatted,
        ]);
    }

    /**
     * GET /api/v1/ads/campaigns/{id}
     * Retrieve details of a single targeted ad campaign.
     */
    public function getAdCampaign(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (empty($id)) {
            return Response::error('missing_id', 'Campaign ID or slug is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT * FROM ads_campaigns WHERE id = :id OR slug = :slug LIMIT 1");
        $stmt->execute([':id' => $id, ':slug' => $id]);
        $campaign = $stmt->fetch();

        if (!$campaign) {
            return Response::error('not_found', "Campaign '{$id}' not found.", 404);
        }

        $campaign['views'] = (int)$campaign['views'];
        $campaign['click_count'] = (int)$campaign['click_count'];
        $campaign['whatsapp_clicks'] = (int)$campaign['whatsapp_clicks'];
        $campaign['whatsapp_enabled'] = (bool)$campaign['whatsapp_enabled'];

        return Response::json([
            'status' => 'success',
            'data'   => $campaign,
        ]);
    }

    /**
     * GET /api/v1/discounts
     * Retrieve paginated list of discount promo codes with status filter.
     */
    public function getDiscounts(Request $request): Response
    {
        $page = max(1, (int)$request->getQueryParam('page', 1));
        $limit = min(100, max(1, (int)($request->getQueryParam('limit') ?? $request->getQueryParam('per_page') ?? 20)));
        $offset = ($page - 1) * $limit;
        $isActive = $request->getQueryParam('is_active');
        $search = trim((string)$request->getQueryParam('search', ''));

        $where = ["1=1"];
        $params = [];

        if ($isActive !== null && $isActive !== '') {
            $where[] = "is_active = :active";
            $params[':active'] = (int)$isActive;
        }

        if ($search !== '') {
            $where[] = "(code LIKE :s OR description LIKE :s2)";
            $params[':s'] = "%{$search}%";
            $params[':s2'] = "%{$search}%";
        }

        $whereSql = implode(" AND ", $where);
        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM discount_codes WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $stmt = $this->db->prepare("
            SELECT * FROM discount_codes 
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
        $discounts = $stmt->fetchAll();

        $formatted = array_map(function (array $d): array {
            $d['discount_value'] = (float)$d['discount_value'];
            $d['min_purchase_usd'] = (float)$d['min_purchase_usd'];
            $d['max_discount_usd'] = $d['max_discount_usd'] !== null ? (float)$d['max_discount_usd'] : null;
            $d['usage_limit'] = $d['usage_limit'] !== null ? (int)$d['usage_limit'] : null;
            $d['usage_count'] = (int)$d['usage_count'];
            $d['is_active'] = (bool)$d['is_active'];
            return $d;
        }, $discounts);

        return Response::json([
            'status'     => 'success',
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
     * GET /api/v1/discounts/{id}
     * Retrieve single discount promo code by ID or code string.
     */
    public function getDiscount(Request $request): Response
    {
        $idOrCode = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (empty($idOrCode)) {
            return Response::error('missing_id', 'Discount ID or code is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT * FROM discount_codes WHERE id = :id OR code = :code LIMIT 1");
        $stmt->execute([':id' => $idOrCode, ':code' => strtoupper($idOrCode)]);
        $discount = $stmt->fetch();

        if (!$discount) {
            return Response::error('not_found', "Discount promo code '{$idOrCode}' not found.", 404);
        }

        $discount['discount_value'] = (float)$discount['discount_value'];
        $discount['min_purchase_usd'] = (float)$discount['min_purchase_usd'];
        $discount['max_discount_usd'] = $discount['max_discount_usd'] !== null ? (float)$discount['max_discount_usd'] : null;
        $discount['usage_limit'] = $discount['usage_limit'] !== null ? (int)$discount['usage_limit'] : null;
        $discount['usage_count'] = (int)$discount['usage_count'];
        $discount['is_active'] = (bool)$discount['is_active'];

        return Response::json([
            'status' => 'success',
            'data'   => $discount,
        ]);
    }

    /**
     * POST /api/v1/discounts
     * Creates a new promotional discount / coupon code.
     */
    public function createDiscount(Request $request): Response
    {
        $code = strtoupper(trim((string)($request->getBodyParam('code') ?? '')));
        $discountType = strtolower(trim((string)($request->getBodyParam('discount_type') ?? 'percentage')));
        $discountValue = (float)($request->getBodyParam('discount_value') ?? 0);
        $description = $request->getBodyParam('description');
        $minPurchaseUsd = (float)($request->getBodyParam('min_purchase_usd') ?? 0);
        $maxDiscountUsd = $request->getBodyParam('max_discount_usd') !== null ? (float)$request->getBodyParam('max_discount_usd') : null;
        $usageLimit = $request->getBodyParam('usage_limit') !== null ? (int)$request->getBodyParam('usage_limit') : null;
        $validFrom = $request->getBodyParam('valid_from') ?? date('Y-m-d H:i:s');
        $validUntil = $request->getBodyParam('valid_until');
        $isActive = (int)($request->getBodyParam('is_active') ?? 1);

        if (empty($code)) {
            return Response::error('validation_error', 'Discount code is required.', 422);
        }

        if ($discountValue <= 0) {
            return Response::error('validation_error', 'Discount value must be greater than zero.', 422);
        }

        if (!in_array($discountType, ['percentage', 'fixed_amount', 'fixed'], true)) {
            return Response::error('validation_error', 'Discount type must be percentage or fixed_amount.', 422);
        }

        if (empty($validUntil)) {
            return Response::error('validation_error', 'Expiration date (valid_until) is required.', 422);
        }

        // Check uniqueness
        $checkStmt = $this->db->prepare("SELECT id FROM discount_codes WHERE code = :code LIMIT 1");
        $checkStmt->execute([':code' => $code]);
        if ($checkStmt->fetch()) {
            return Response::error('duplicate_code', "Discount code '{$code}' already exists.", 409);
        }

        $id = $this->generateUuid();

        $stmt = $this->db->prepare("
            INSERT INTO discount_codes (
                id, code, description, discount_type, discount_value,
                min_purchase_usd, max_discount_usd, usage_limit, usage_count,
                valid_from, valid_until, is_active, created_at
            ) VALUES (
                :id, :code, :description, :type, :value,
                :min_p, :max_d, :limit, 0,
                :v_from, :v_until, :is_active, NOW()
            )
        ");

        $stmt->execute([
            ':id'          => $id,
            ':code'        => $code,
            ':description' => $description,
            ':type'        => $discountType,
            ':value'       => $discountValue,
            ':min_p'       => $minPurchaseUsd,
            ':max_d'       => $maxDiscountUsd,
            ':limit'       => $usageLimit,
            ':v_from'      => $validFrom,
            ':v_until'     => $validUntil,
            ':is_active'   => $isActive,
        ]);

        $this->webhookDispatcher->dispatch('discount.created', [
            'id'             => $id,
            'code'           => $code,
            'discount_type'  => $discountType,
            'discount_value' => $discountValue,
            'valid_until'    => $validUntil,
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => 'Discount code created successfully.',
            'data'    => [
                'id'               => $id,
                'code'             => $code,
                'description'      => $description,
                'discount_type'    => $discountType,
                'discount_value'   => $discountValue,
                'min_purchase_usd' => $minPurchaseUsd,
                'max_discount_usd' => $maxDiscountUsd,
                'usage_limit'      => $usageLimit,
                'usage_count'      => 0,
                'valid_from'       => $validFrom,
                'valid_until'      => $validUntil,
                'is_active'        => (bool)$isActive,
            ]
        ], 201);
    }

    /**
     * PATCH /api/v1/discounts/{id}
     * Updates an existing discount promo code.
     */
    public function updateDiscount(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getQueryParam('id');
        if (empty($id)) {
            return Response::error('missing_id', 'Discount ID path parameter is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT * FROM discount_codes WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $discount = $stmt->fetch();
        if (!$discount) {
            return Response::error('not_found', "Discount code with ID {$id} not found.", 404);
        }

        $fields = [];
        $params = [':id' => $id];

        if ($request->getBodyParam('code') !== null) {
            $newCode = strtoupper(trim((string)$request->getBodyParam('code')));
            $chk = $this->db->prepare("SELECT id FROM discount_codes WHERE code = :code AND id != :id LIMIT 1");
            $chk->execute([':code' => $newCode, ':id' => $id]);
            if ($chk->fetch()) {
                return Response::error('duplicate_code', "Discount code '{$newCode}' already exists.", 409);
            }
            $fields[] = "code = :code";
            $params[':code'] = $newCode;
        }

        if ($request->getBodyParam('description') !== null) {
            $fields[] = "description = :description";
            $params[':description'] = $request->getBodyParam('description');
        }

        if ($request->getBodyParam('discount_type') !== null) {
            $fields[] = "discount_type = :discount_type";
            $params[':discount_type'] = strtolower((string)$request->getBodyParam('discount_type'));
        }

        if ($request->getBodyParam('discount_value') !== null) {
            $fields[] = "discount_value = :discount_value";
            $params[':discount_value'] = (float)$request->getBodyParam('discount_value');
        }

        if ($request->getBodyParam('min_purchase_usd') !== null) {
            $fields[] = "min_purchase_usd = :min_purchase_usd";
            $params[':min_purchase_usd'] = (float)$request->getBodyParam('min_purchase_usd');
        }

        if ($request->getBodyParam('max_discount_usd') !== null) {
            $fields[] = "max_discount_usd = :max_discount_usd";
            $params[':max_discount_usd'] = (float)$request->getBodyParam('max_discount_usd');
        }

        if ($request->getBodyParam('usage_limit') !== null) {
            $fields[] = "usage_limit = :usage_limit";
            $params[':usage_limit'] = (int)$request->getBodyParam('usage_limit');
        }

        if ($request->getBodyParam('valid_from') !== null) {
            $fields[] = "valid_from = :valid_from";
            $params[':valid_from'] = $request->getBodyParam('valid_from');
        }

        if ($request->getBodyParam('valid_until') !== null) {
            $fields[] = "valid_until = :valid_until";
            $params[':valid_until'] = $request->getBodyParam('valid_until');
        }

        if ($request->getBodyParam('is_active') !== null) {
            $fields[] = "is_active = :is_active";
            $params[':is_active'] = (int)$request->getBodyParam('is_active');
        }

        if (empty($fields)) {
            return Response::error('empty_payload', 'No fields provided to update.', 400);
        }

        $sql = "UPDATE discount_codes SET " . implode(", ", $fields) . " WHERE id = :id";
        $updateStmt = $this->db->prepare($sql);
        $updateStmt->execute($params);

        // Fetch refreshed
        $refreshedStmt = $this->db->prepare("SELECT * FROM discount_codes WHERE id = :id");
        $refreshedStmt->execute([':id' => $id]);
        $updated = $refreshedStmt->fetch();

        $this->webhookDispatcher->dispatch('discount.updated', [
            'id'        => $id,
            'code'      => $updated['code'],
            'is_active' => (bool)$updated['is_active'],
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => 'Discount code updated successfully.',
            'data'    => $updated,
        ]);
    }

    /**
     * DELETE /api/v1/discounts/{id}
     * Deletes or terminates a promo code.
     */
    public function deleteDiscount(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getQueryParam('id');
        if (empty($id)) {
            return Response::error('missing_id', 'Discount ID parameter is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT * FROM discount_codes WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $discount = $stmt->fetch();
        if (!$discount) {
            return Response::error('not_found', "Discount code with ID {$id} not found.", 404);
        }

        $delStmt = $this->db->prepare("DELETE FROM discount_codes WHERE id = :id");
        $delStmt->execute([':id' => $id]);

        $this->webhookDispatcher->dispatch('discount.deleted', [
            'id'   => $id,
            'code' => $discount['code'],
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => "Discount code '{$discount['code']}' deleted successfully.",
            'data'    => [
                'id'   => $id,
                'code' => $discount['code'],
            ]
        ]);
    }

    /**
     * POST /api/v1/offers
     * Creates a promotional offer campaign and links offer items.
     */
    public function createOffer(Request $request): Response
    {
        $name = trim((string)($request->getBodyParam('name') ?? ''));
        $badgeLabel = trim((string)($request->getBodyParam('badge_label') ?? 'Special Offer'));
        $endsAt = $request->getBodyParam('ends_at');
        $bannerText = $request->getBodyParam('banner_text');
        $items = $request->getBodyParam('items');

        if (empty($name) || empty($endsAt)) {
            return Response::error('validation_error', 'Fields name and ends_at are required.', 422);
        }

        if (empty($items) || !is_array($items)) {
            return Response::error('validation_error', 'At least one offer item is required in the items array.', 422);
        }

        $offerId = 'off_' . bin2hex(random_bytes(10));
        $exchangeRate = 2500.0;

        $this->db->beginTransaction();
        try {
            // 1. Insert into offers table
            $offerStmt = $this->db->prepare("
                INSERT INTO offers (id, name, badge_label, ends_at, banner_text, created_at, updated_at)
                VALUES (:id, :name, :badge, :ends, :banner, NOW(), NOW())
            ");
            $offerStmt->execute([
                ':id'     => $offerId,
                ':name'   => $name,
                ':badge'  => $badgeLabel,
                ':ends'   => $endsAt,
                ':banner' => $bannerText,
            ]);

            // 2. Insert items
            $createdItems = [];
            $itemStmt = $this->db->prepare("
                INSERT INTO offer_items (
                    offer_id, product_id, discount_price_usd, discount_price_tzs, offer_stock, sold_count, created_at
                ) VALUES (
                    :offer_id, :product_id, :price_usd, :price_tzs, :stock, 0, NOW()
                )
            ");

            foreach ($items as $item) {
                $prodId = $item['product_id'] ?? null;
                if (empty($prodId)) {
                    throw new \InvalidArgumentException("Each offer item must specify product_id.");
                }

                // Verify product
                $pChk = $this->db->prepare("SELECT id, name FROM products WHERE id = :pid LIMIT 1");
                $pChk->execute([':pid' => $prodId]);
                $product = $pChk->fetch();
                if (!$product) {
                    throw new \InvalidArgumentException("Product not found: {$prodId}");
                }

                $discUsd = (float)($item['discount_price_usd'] ?? 0);
                $discTzs = isset($item['discount_price_tzs']) ? (float)$item['discount_price_tzs'] : round($discUsd * $exchangeRate, 2);
                $offerStock = isset($item['offer_stock']) ? (int)$item['offer_stock'] : 100;

                $itemStmt->execute([
                    ':offer_id'   => $offerId,
                    ':product_id' => $prodId,
                    ':price_usd'  => $discUsd,
                    ':price_tzs'  => $discTzs,
                    ':stock'      => $offerStock,
                ]);

                $createdItems[] = [
                    'product_id'         => $prodId,
                    'product_name'       => $product['name'],
                    'discount_price_usd' => $discUsd,
                    'discount_price_tzs' => $discTzs,
                    'offer_stock'        => $offerStock,
                ];
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            return Response::error('offer_creation_failed', $e->getMessage(), 422);
        }

        $this->webhookDispatcher->dispatch('offer.created', [
            'offer_id'    => $offerId,
            'name'        => $name,
            'ends_at'     => $endsAt,
            'items_count' => count($createdItems),
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => 'Offer campaign created successfully.',
            'data'    => [
                'id'          => $offerId,
                'name'        => $name,
                'badge_label' => $badgeLabel,
                'banner_text' => $bannerText,
                'ends_at'     => $endsAt,
                'items'       => $createdItems,
            ]
        ], 201);
    }

    /**
     * GET /api/v1/offers
     * Retrieve active or all promotional offer campaigns with products.
     */
    public function getOffers(Request $request): Response
    {
        $all = (bool)$request->getQueryParam('all', false);
        $where = $all ? "1=1" : "(o.ends_at IS NULL OR o.ends_at > NOW())";

        $stmt = $this->db->query("
            SELECT o.* 
            FROM offers o
            WHERE {$where}
            ORDER BY o.created_at DESC
        ");
        $offers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $offerIds = array_column($offers, 'id');
        $itemsByOffer = [];
        if (!empty($offerIds)) {
            $inClause = implode(',', array_fill(0, count($offerIds), '?'));
            $itemStmt = $this->db->prepare("
                SELECT oi.*,
                       COALESCE(p.name, b.name) AS product_name,
                       COALESCE(p.slug, b.slug) AS product_slug,
                       COALESCE(p.image_url, b.image_url) AS image_url,
                       COALESCE(p.price_usd, b.bundle_price) AS orig_price_usd,
                       COALESCE(p.price_tzs, b.bundle_price_tzs) AS orig_price_tzs,
                       COALESCE(p.rating_average, 0) AS rating_average,
                       CASE WHEN b.id IS NOT NULL AND p.id IS NULL THEN 'bundle' ELSE 'product' END AS item_type
                FROM offer_items oi
                LEFT JOIN products p ON oi.product_id = p.id
                LEFT JOIN bundles b ON oi.product_id = b.id
                WHERE oi.offer_id IN ({$inClause})
                  AND (p.id IS NOT NULL OR b.id IS NOT NULL)
                ORDER BY oi.id ASC
            ");
            $itemStmt->execute($offerIds);
            while ($row = $itemStmt->fetch(PDO::FETCH_ASSOC)) {
                $oId = $row['offer_id'];
                $row['discount_price_usd'] = (float)$row['discount_price_usd'];
                $row['discount_price_tzs'] = (float)$row['discount_price_tzs'];
                $row['orig_price_usd'] = (float)$row['orig_price_usd'];
                $row['orig_price_tzs'] = (float)$row['orig_price_tzs'];
                $row['offer_stock'] = (int)$row['offer_stock'];
                $row['sold_count'] = (int)$row['sold_count'];
                $row['rating_average'] = (float)$row['rating_average'];
                $itemsByOffer[$oId][] = $row;
            }
        }

        $formatted = array_map(function (array $off) use ($itemsByOffer): array {
            $off['items'] = $itemsByOffer[$off['id']] ?? [];
            $off['items_count'] = count($off['items']);
            return $off;
        }, $offers);

        return Response::json([
            'status' => 'success',
            'data'   => $formatted,
        ]);
    }

    /**
     * GET /api/v1/offers/{id}
     * Retrieve single offer campaign details with products.
     */
    public function getOffer(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (empty($id)) {
            return Response::error('missing_id', 'Offer ID is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT * FROM offers WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $offer = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$offer) {
            return Response::error('not_found', "Offer campaign '{$id}' not found.", 404);
        }

        $itemStmt = $this->db->prepare("
            SELECT oi.*,
                   COALESCE(p.name, b.name) AS product_name,
                   COALESCE(p.slug, b.slug) AS product_slug,
                   COALESCE(p.image_url, b.image_url) AS image_url,
                   COALESCE(p.price_usd, b.bundle_price) AS orig_price_usd,
                   COALESCE(p.price_tzs, b.bundle_price_tzs) AS orig_price_tzs,
                   COALESCE(p.rating_average, 0) AS rating_average,
                   CASE WHEN b.id IS NOT NULL AND p.id IS NULL THEN 'bundle' ELSE 'product' END AS item_type
            FROM offer_items oi
            LEFT JOIN products p ON oi.product_id = p.id
            LEFT JOIN bundles b ON oi.product_id = b.id
            WHERE oi.offer_id = :oid
              AND (p.id IS NOT NULL OR b.id IS NOT NULL)
            ORDER BY oi.id ASC
        ");
        $itemStmt->execute([':oid' => $offer['id']]);
        $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

        $offer['items'] = array_map(function (array $it): array {
            $it['discount_price_usd'] = (float)$it['discount_price_usd'];
            $it['discount_price_tzs'] = (float)$it['discount_price_tzs'];
            $it['orig_price_usd'] = (float)$it['orig_price_usd'];
            $it['orig_price_tzs'] = (float)$it['orig_price_tzs'];
            $it['offer_stock'] = (int)$it['offer_stock'];
            $it['sold_count'] = (int)$it['sold_count'];
            $it['rating_average'] = (float)$it['rating_average'];
            return $it;
        }, $items);
        $offer['items_count'] = count($offer['items']);

        return Response::json([
            'status' => 'success',
            'data'   => $offer,
        ]);
    }

    /**
     * PUT|PATCH /api/v1/offers/{id}
     * Update an offer campaign and sync items.
     */
    public function updateOffer(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (empty($id)) {
            return Response::error('missing_id', 'Offer ID is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT * FROM offers WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $offer = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$offer) {
            return Response::error('not_found', "Offer '{$id}' not found.", 404);
        }

        $fields = [];
        $params = [':id' => $id];

        if ($request->getBodyParam('name') !== null) {
            $fields[] = "name = :name";
            $params[':name'] = trim((string)$request->getBodyParam('name'));
        }
        if ($request->getBodyParam('badge_label') !== null) {
            $fields[] = "badge_label = :badge";
            $params[':badge'] = trim((string)$request->getBodyParam('badge_label'));
        }
        if ($request->getBodyParam('banner_text') !== null) {
            $fields[] = "banner_text = :banner";
            $params[':banner'] = $request->getBodyParam('banner_text');
        }
        if ($request->getBodyParam('ends_at') !== null) {
            $fields[] = "ends_at = :ends";
            $params[':ends'] = $request->getBodyParam('ends_at');
        }

        $items = $request->getBodyParam('items');

        try {
            $this->db->beginTransaction();

            if (!empty($fields)) {
                $fields[] = "updated_at = NOW()";
                $sql = "UPDATE offers SET " . implode(", ", $fields) . " WHERE id = :id";
                $this->db->prepare($sql)->execute($params);
            }

            if (is_array($items)) {
                $del = $this->db->prepare("DELETE FROM offer_items WHERE offer_id = :oid");
                $del->execute([':oid' => $id]);

                $itemStmt = $this->db->prepare("
                    INSERT INTO offer_items (offer_id, product_id, discount_price_usd, discount_price_tzs, offer_stock, sold_count, created_at)
                    VALUES (:offer_id, :product_id, :price_usd, :price_tzs, :stock, 0, NOW())
                ");
                $exchangeRate = 2500.0;
                foreach ($items as $item) {
                    $prodId = $item['product_id'] ?? null;
                    if (!empty($prodId)) {
                        $discUsd = (float)($item['discount_price_usd'] ?? 0);
                        $discTzs = isset($item['discount_price_tzs']) ? (float)$item['discount_price_tzs'] : round($discUsd * $exchangeRate, 2);
                        $offerStock = isset($item['offer_stock']) ? (int)$item['offer_stock'] : 100;

                        $itemStmt->execute([
                            ':offer_id'   => $id,
                            ':product_id' => $prodId,
                            ':price_usd'  => $discUsd,
                            ':price_tzs'  => $discTzs,
                            ':stock'      => $offerStock,
                        ]);
                    }
                }
            }

            $this->db->commit();

            return Response::json([
                'status'  => 'success',
                'message' => 'Offer campaign updated successfully.',
                'data'    => ['id' => $id]
            ]);
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return Response::error('update_failed', $e->getMessage(), 500);
        }
    }

    /**
     * DELETE /api/v1/offers/{id}
     * Deletes an offer campaign and its linked items.
     */
    public function deleteOffer(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (empty($id)) {
            return Response::error('missing_id', 'Offer ID is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT * FROM offers WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $offer = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$offer) {
            return Response::error('not_found', "Offer '{$id}' not found.", 404);
        }

        try {
            $this->db->beginTransaction();
            $delItems = $this->db->prepare("DELETE FROM offer_items WHERE offer_id = :oid");
            $delItems->execute([':oid' => $id]);

            $delOffer = $this->db->prepare("DELETE FROM offers WHERE id = :id");
            $delOffer->execute([':id' => $id]);

            $this->db->commit();

            return Response::json([
                'status'  => 'success',
                'message' => "Offer campaign '{$offer['name']}' deleted successfully.",
                'data'    => ['id' => $id]
            ]);
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return Response::error('delete_failed', $e->getMessage(), 500);
        }
    }

    /**
     * GET /api/v1/share/{token}
     * Resolve viral social share token to retrieve shared products or invoice.
     */
    public function resolveShare(Request $request): Response
    {
        $token = $request->getAttribute('token') ?? $request->getQueryParam('token');
        if (empty($token)) {
            return Response::error('invalid_request', 'Missing share token parameter.', 400);
        }

        $stmt = $this->db->prepare("SELECT product_ids, order_id FROM shared_links WHERE share_token = ?");
        $stmt->execute([$token]);
        $shared = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$shared) {
            return Response::error('not_found', 'Shared link not found or expired.', 404);
        }

        $siteUrl = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';

        if (!empty($shared['order_id'])) {
            $orderStmt = $this->db->prepare("SELECT * FROM orders WHERE id = ?");
            $orderStmt->execute([$shared['order_id']]);
            $order = $orderStmt->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                return Response::error('not_found', 'Associated order not found.', 404);
            }

            $itemStmt = $this->db->prepare("
                SELECT oi.*, 
                       COALESCE(p.name, oi.product_name) AS product_name, 
                       p.slug AS product_slug, 
                       COALESCE(p.image_url, '') AS product_image
                FROM order_items oi
                LEFT JOIN products p ON oi.product_id = p.id
                WHERE oi.order_id = ?
            ");
            $itemStmt->execute([$shared['order_id']]);
            $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($items as &$item) {
                $img = $item['product_image'] ?? '';
                if (!empty($img) && !str_starts_with($img, 'http')) {
                    $item['image_url'] = $siteUrl . '/' . ltrim($img, '/');
                } else {
                    $item['image_url'] = $img;
                }
                $item['name'] = $item['product_name'] ?? '';
                $item['price_usd'] = (float)($item['product_price_usd'] ?? $item['subtotal_usd'] ?? 0);
                $item['price_tzs'] = (float)($item['product_price_tzs'] ?? $item['subtotal_tzs'] ?? 0);
            }
            unset($item);

            return Response::success([
                'type' => 'order_invoice',
                'order' => $order,
                'items' => $items,
                'products' => $items
            ]);
        }

        $productIds = json_decode($shared['product_ids'] ?? '[]', true);
        if (empty($productIds) || !is_array($productIds)) {
            return Response::success(['type' => 'products', 'products' => []]);
        }

        $placeholders = implode(',', array_fill(0, count($productIds), '?'));
        $pStmt = $this->db->prepare("
            SELECT p.id, p.name, p.slug, p.price_usd, p.price_tzs, p.image_url, p.is_active, p.is_featured,
                   c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE p.id IN ($placeholders)
        ");
        $pStmt->execute(array_values($productIds));
        $fetched = $pStmt->fetchAll(PDO::FETCH_ASSOC);

        // Map by ID to preserve original selection ordering
        $productMap = [];
        foreach ($fetched as $item) {
            $item['price_usd'] = (float)$item['price_usd'];
            $item['price_tzs'] = (float)$item['price_tzs'];
            if (!empty($item['image_url']) && !str_starts_with($item['image_url'], 'http')) {
                $item['image_url'] = $siteUrl . '/' . ltrim($item['image_url'], '/');
            }
            $productMap[(string)$item['id']] = $item;
        }

        $products = [];
        foreach ($productIds as $pid) {
            $pidStr = (string)$pid;
            if (isset($productMap[$pidStr])) {
                $products[] = $productMap[$pidStr];
            }
        }
        if (empty($products) && !empty($fetched)) {
            $products = $fetched;
        }

        return Response::success([
            'type' => 'products',
            'share_token' => $token,
            'products' => $products
        ]);
    }

    /**
     * POST /api/v1/ads/track
     * Record impression, click, or whatsapp click for an ad campaign.
     */
    public function trackAd(Request $request): Response
    {
        $id = (int)($request->getBodyParam('id') ?? $request->getBodyParam('campaign_id') ?? 0);
        $action = trim((string)($request->getBodyParam('action') ?? 'view'));

        if ($id <= 0 || !in_array($action, ['view', 'click', 'whatsapp_click'], true)) {
            return Response::error('invalid_request', 'Invalid parameters. Valid actions: view, click, whatsapp_click.', 400);
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $ua = substr((string)$request->getHeader('User-Agent', 'Unknown'), 0, 500);

        if ($action === 'view') {
            $stmt = $this->db->prepare("UPDATE ads_campaigns SET views = views + 1 WHERE id = ?");
        } elseif ($action === 'whatsapp_click') {
            $stmt = $this->db->prepare("UPDATE ads_campaigns SET whatsapp_clicks = whatsapp_clicks + 1 WHERE id = ?");
        } else {
            $stmt = $this->db->prepare("UPDATE ads_campaigns SET click_count = click_count + 1 WHERE id = ?");
        }
        $stmt->execute([$id]);

        $logStmt = $this->db->prepare("INSERT INTO ads_analytics_log (campaign_id, action_type, ip_address, user_agent, created_at) VALUES (?, ?, ?, ?, NOW())");
        $logStmt->execute([$id, $action, $ip, $ua]);

        return Response::success(['message' => "Ad {$action} tracked successfully.", 'campaign_id' => $id]);
    }

    /**
     * POST /api/v1/ads/campaigns
     * Admin create ad campaign.
     */
    public function createAdCampaign(Request $request): Response
    {
        $title = trim((string)($request->getBodyParam('title') ?? ''));
        $slug = trim((string)($request->getBodyParam('slug') ?? ''));
        $platform = trim((string)($request->getBodyParam('platform') ?? 'general'));
        $shortDesc = (string)($request->getBodyParam('short_description') ?? '');
        $fullDesc = (string)($request->getBodyParam('full_description') ?? '');
        $thumbnail = (string)($request->getBodyParam('thumbnail') ?? '');
        $banner = (string)($request->getBodyParam('banner') ?? '');
        $ctaText = (string)($request->getBodyParam('cta_text') ?? 'Learn More');
        $ctaUrl = (string)($request->getBodyParam('cta_url') ?? '');
        $whatsappEnabled = (int)($request->getBodyParam('whatsapp_enabled') ?? 0);
        $whatsappNumber = (string)($request->getBodyParam('whatsapp_number') ?? '');
        $whatsappMessage = (string)($request->getBodyParam('whatsapp_message') ?? '');
        $status = (string)($request->getBodyParam('status') ?? 'draft');

        if ($title === '') {
            return Response::error('invalid_request', 'Title is required.', 400);
        }

        if ($slug === '') {
            $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title)) . '-' . bin2hex(random_bytes(3));
        }

        $stmt = $this->db->prepare("
            INSERT INTO ads_campaigns 
                (title, slug, platform, short_description, full_description, thumbnail, banner,
                 cta_text, cta_url, whatsapp_enabled, whatsapp_number, whatsapp_message, status, created_at, updated_at)
            VALUES 
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");
        $stmt->execute([
            $title, $slug, $platform, $shortDesc, $fullDesc, $thumbnail, $banner,
            $ctaText, $ctaUrl, $whatsappEnabled, $whatsappNumber, $whatsappMessage, $status
        ]);

        $id = (int)$this->db->lastInsertId();

        return Response::success([
            'id' => $id,
            'title' => $title,
            'slug' => $slug,
            'status' => $status
        ], [], 201);
    }

    /**
     * PUT /api/v1/ads/campaigns/{id}
     * Admin update ad campaign.
     */
    public function updateAdCampaign(Request $request): Response
    {
        $id = (int)($request->getAttribute('id') ?? $request->getBodyParam('id') ?? 0);
        if ($id <= 0) {
            return Response::error('invalid_request', 'Valid campaign ID is required.', 400);
        }

        $fields = [];
        $params = [];
        $allowed = ['title', 'slug', 'platform', 'short_description', 'full_description', 'thumbnail', 'banner', 'cta_text', 'cta_url', 'whatsapp_enabled', 'whatsapp_number', 'whatsapp_message', 'status', 'display_order', 'featured'];

        foreach ($allowed as $f) {
            $val = $request->getBodyParam($f);
            if ($val !== null) {
                $fields[] = "{$f} = ?";
                $params[] = $val;
            }
        }

        if (empty($fields)) {
            return Response::error('invalid_request', 'No fields to update.', 400);
        }

        $fields[] = "updated_at = NOW()";
        $params[] = $id;

        $stmt = $this->db->prepare("UPDATE ads_campaigns SET " . implode(', ', $fields) . " WHERE id = ?");
        $stmt->execute($params);

        return Response::success(['message' => 'Ad campaign updated.', 'id' => $id]);
    }

    /**
     * DELETE /api/v1/ads/campaigns/{id}
     * Admin delete ad campaign.
     */
    public function deleteAdCampaign(Request $request): Response
    {
        $id = (int)($request->getAttribute('id') ?? $request->getBodyParam('id') ?? 0);
        if ($id <= 0) {
            return Response::error('invalid_request', 'Valid campaign ID is required.', 400);
        }

        $this->db->prepare("DELETE FROM ads_analytics_log WHERE campaign_id = ?")->execute([$id]);
        $this->db->prepare("DELETE FROM ads_campaign_categories WHERE campaign_id = ?")->execute([$id]);
        $this->db->prepare("DELETE FROM ads_gallery WHERE campaign_id = ?")->execute([$id]);
        $this->db->prepare("DELETE FROM ads_campaigns WHERE id = ?")->execute([$id]);

        return Response::success(['message' => 'Ad campaign deleted.', 'id' => $id]);
    }


    private function generateUuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
