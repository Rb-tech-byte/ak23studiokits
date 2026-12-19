<?php
declare(strict_types=1);

namespace App\Api\V1\Controllers;

use App\Api\V1\Database\Database;
use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use PDO;
use Throwable;

/**
 * Reviews & Customer Feedback Engine Controller
 * Full RESTful CRUD for Mobile apps, Integrators, Admin, and Web Storefront.
 * Provides Alibaba-style ratings, media attachments, verified badges, and attribute aggregations.
 */
class ReviewController
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Dynamically resolve site base URL
     */
    private function getSiteUrl(): string
    {
        if (defined('SITE_URL') && !empty(SITE_URL)) {
            return rtrim(SITE_URL, '/');
        }
        if (isset($_SERVER['HTTP_HOST'])) {
            $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ? 'https' : 'http';
            return "{$proto}://{$_SERVER['HTTP_HOST']}";
        }
        return 'https://ak23studiokits.com';
    }


    /**
     * Helper to convert 2-letter ISO country code into Unicode Flag Emoji
     */
    private function getCountryFlag(string $code): string
    {
        $code = strtoupper(trim($code));
        if (strlen($code) !== 2) {
            return '🇹🇿';
        }
        $codePoints = [
            127397 + ord($code[0]),
            127397 + ord($code[1])
        ];
        return mb_chr($codePoints[0], 'UTF-8') . mb_chr($codePoints[1], 'UTF-8');
    }

    /**
     * Helper to mask customer name for privacy (e.g., "John Doe" -> "J*** D***")
     */
    private function maskName(string $name): string
    {
        $parts = explode(' ', trim($name));
        $maskedParts = [];
        foreach ($parts as $part) {
            if ($part === '') continue;
            $len = mb_strlen($part);
            if ($len <= 2) {
                $maskedParts[] = $part;
            } else {
                $maskedParts[] = mb_substr($part, 0, 1) . '***' . ($len > 4 ? mb_substr($part, -1) : '');
            }
        }
        return !empty($maskedParts) ? implode(' ', $maskedParts) : $name;
    }

    /**
     * Normalize and format a database review row into a standardized Review Card object
     */
    private function formatReviewRow(array $row, string $siteUrl): array
    {
        $mediaList = [];
        if (!empty($row['media'])) {
            $decoded = is_array($row['media']) ? $row['media'] : json_decode((string)$row['media'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $item) {
                    $url = is_string($item) ? $item : ($item['url'] ?? '');
                    $type = is_array($item) ? ($item['type'] ?? 'photo') : 'photo';
                    if ($url !== '') {
                        $formattedUrl = str_starts_with($url, 'http') ? $url : ($siteUrl . '/' . ltrim($url, '/'));
                        $mediaList[] = [
                            'type'      => ($type === 'video' || str_ends_with(strtolower($url), '.mp4') || str_ends_with(strtolower($url), '.webm')) ? 'video' : 'photo',
                            'url'       => $formattedUrl,
                            'thumbnail' => $formattedUrl,
                        ];
                    }
                }
            }
        }

        $tagsList = [];
        if (!empty($row['tags'])) {
            $decodedTags = is_array($row['tags']) ? $row['tags'] : json_decode((string)$row['tags'], true);
            if (is_array($decodedTags)) {
                $tagsList = array_values(array_filter(array_map('trim', $decodedTags)));
            } else {
                $tagsList = array_values(array_filter(array_map('trim', explode(',', (string)$row['tags']))));
            }
        }

        $customerPic = $row['customer_picture'] ?? null;
        if (!empty($customerPic) && !str_starts_with($customerPic, 'http')) {
            $customerPic = $siteUrl . '/' . ltrim($customerPic, '/');
        }

        $prodPhoto = $row['product_photo'] ?? null;
        if (!empty($prodPhoto) && !str_starts_with($prodPhoto, 'http')) {
            $prodPhoto = $siteUrl . '/' . ltrim($prodPhoto, '/');
        }

        if (empty($mediaList) && !empty($prodPhoto)) {
            $mediaList[] = [
                'type'      => 'photo',
                'url'       => $prodPhoto,
                'thumbnail' => $prodPhoto,
            ];
        }

        $prodImage = $row['product_image'] ?? null;
        if (!empty($prodImage) && !str_starts_with($prodImage, 'http')) {
            $prodImage = $siteUrl . '/' . ltrim($prodImage, '/');
        }

        $countryCode = strtoupper(trim((string)($row['country_code'] ?? 'TZ')));
        $countryName = trim((string)($row['country_name'] ?? 'Tanzania'));

        $productData = null;
        if (!empty($row['product_id']) || !empty($row['product_name'])) {
            $productData = [
                'id'        => $row['product_id'] ?? null,
                'name'      => $row['product_name'] ?? null,
                'slug'      => $row['product_slug'] ?? null,
                'image'     => $prodImage,
                'image_url' => $prodImage,
                'price_usd' => (float)($row['product_price_usd'] ?? 0),
                'price_tzs' => (float)($row['product_price_tzs'] ?? 0),
            ];
        }

        return [
            'id'                => (int)$row['id'],
            'product_id'        => $row['product_id'] ?? null,
            'customer_name'     => $row['customer_name'] ?? 'Anonymous',
            'masked_name'       => $this->maskName((string)($row['customer_name'] ?? 'Anonymous')),
            'customer_picture'  => $customerPic,
            'product_photo'     => $prodPhoto,
            'country_code'      => $countryCode,
            'country_name'      => $countryName,
            'country_flag'      => $this->getCountryFlag($countryCode),
            'variation'         => $row['variation'] ?? null,
            'message'           => $row['message'] ?? '',
            'rating'            => (int)($row['rating'] ?? 5),
            'media'             => $mediaList,
            'tags'              => $tagsList,
            'helpful_count'     => (int)($row['helpful_count'] ?? 0),
            'supplier_reply'    => $row['supplier_reply'] ?? null,
            'supplier_reply_at' => $row['supplier_reply_at'] ?? null,
            'verified_purchase' => !empty($row['verified_purchase']),
            'status'            => $row['status'] ?? 'approved',
            'token'             => $row['token'] ?? null,
            'created_at'        => $row['created_at'] ?? null,
            'updated_at'        => $row['updated_at'] ?? null,
            'product'           => $productData,
        ];
    }

    /**
     * Recalculate average rating and review counts on the products table
     */
    private function recalculateProductRating(?string $productId): void
    {
        if (empty($productId)) {
            return;
        }

        try {
            $statsStmt = $this->db->prepare("
                SELECT COUNT(*) as cnt, COALESCE(AVG(rating), 0) as avg_rating 
                FROM reviews 
                WHERE product_id = ? AND status = 'approved'
            ");
            $statsStmt->execute([$productId]);
            $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

            if ($stats) {
                $updStmt = $this->db->prepare("
                    UPDATE products 
                    SET reviews_count = ?, rating_average = ?, rating_count = ?
                    WHERE id = ?
                ");
                $updStmt->execute([
                    (int)$stats['cnt'],
                    round((float)$stats['avg_rating'], 1),
                    (int)$stats['cnt'],
                    $productId
                ]);
            }
        } catch (Throwable $e) {
            error_log("Failed to recalculate product rating for {$productId}: " . $e->getMessage());
        }
    }

    /**
     * GET /api/v1/reviews
     * List reviews with filtering, sorting, and pagination (supports page/per_page and limit/offset).
     */
    public function index(Request $request): Response
    {
        // Support both mobile page/per_page and web limit/offset
        $page = $request->getQueryParam('page');
        $perPage = $request->getQueryParam('per_page');

        if ($page !== null) {
            $pageNum = max(1, (int)$page);
            $pageSize = min(100, max(1, (int)($perPage ?? 20)));
            $limit = $pageSize;
            $offset = ($pageNum - 1) * $pageSize;
        } else {
            $limit = min(100, max(1, (int)$request->getQueryParam('limit', 20)));
            $offset = max(0, (int)$request->getQueryParam('offset', 0));
            $pageNum = (int)floor($offset / $limit) + 1;
            $pageSize = $limit;
        }

        $filter = trim((string)$request->getQueryParam('filter', 'all'));
        $tag = trim((string)$request->getQueryParam('tag', ''));
        $variation = trim((string)$request->getQueryParam('variation', ''));
        $country = trim((string)$request->getQueryParam('country', ''));
        $search = trim((string)($request->getQueryParam('search') ?? $request->getQueryParam('q') ?? ''));
        $productId = $request->getQueryParam('product_id');
        $ratingParam = $request->getQueryParam('rating');
        $statusParam = trim((string)$request->getQueryParam('status', 'approved'));
        $sort = trim((string)$request->getQueryParam('sort', 'relevant'));

        // By default, public reads only approved reviews.
        // If status query is specified and not 'approved', check if client has reviews:read or admin scopes.
        $statusFilter = 'approved';
        if ($statusParam !== 'approved' && $statusParam !== '') {
            $claims = $request->getAttribute('jwt_claims');
            $scopes = $request->getAttribute('client_scopes') ?? [];
            $role = is_array($claims) ? ($claims['role'] ?? '') : '';
            $hasAuth = in_array('*', $scopes, true) || in_array('admin', $scopes, true) || in_array('reviews:read', $scopes, true) || in_array($role, ['admin', 'superadmin'], true);

            if ($hasAuth) {
                $statusFilter = $statusParam === 'all' ? 'all' : $statusParam;
            }
        }

        $whereParts = [];
        $params = [];

        if ($statusFilter !== 'all') {
            $whereParts[] = "r.status = :status_filter";
            $params[':status_filter'] = $statusFilter;
        }

        if (!empty($productId)) {
            $whereParts[] = "r.product_id = :product_id";
            $params[':product_id'] = $productId;
        }

        if ($ratingParam !== null && $ratingParam !== '') {
            $whereParts[] = "r.rating = :rating_direct";
            $params[':rating_direct'] = (int)$ratingParam;
        } elseif ($filter === 'media') {
            $whereParts[] = "((r.media IS NOT NULL AND r.media != '' AND r.media != '[]') OR (r.product_photo IS NOT NULL AND r.product_photo != ''))";
        } elseif ($filter === 'verified') {
            $whereParts[] = "r.verified_purchase = 1";
        } elseif (in_array($filter, ['1', '2', '3', '4', '5'], true)) {
            $whereParts[] = "r.rating = :rating_filter";
            $params[':rating_filter'] = (int)$filter;
        }

        if ($tag !== '') {
            $whereParts[] = "(r.tags LIKE :tag_search OR r.message LIKE :tag_search)";
            $params[':tag_search'] = '%' . $tag . '%';
        }

        if ($variation !== '') {
            $whereParts[] = "r.variation LIKE :variation_search";
            $params[':variation_search'] = '%' . $variation . '%';
        }

        if ($country !== '') {
            $whereParts[] = "(r.country_code = :country_exact OR r.country_name LIKE :country_name_search)";
            $params[':country_exact'] = strtoupper($country);
            $params[':country_name_search'] = '%' . $country . '%';
        }

        if ($search !== '') {
            $whereParts[] = "(r.message LIKE :text_search OR r.customer_name LIKE :text_search OR p.name LIKE :text_search OR r.variation LIKE :text_search)";
            $params[':text_search'] = '%' . $search . '%';
        }

        $whereSql = !empty($whereParts) ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

        $orderBy = match ($sort) {
            'newest'      => "r.created_at DESC",
            'oldest'      => "r.created_at ASC",
            'rating_high' => "r.rating DESC, r.created_at DESC",
            'rating_low'  => "r.rating ASC, r.created_at DESC",
            'media_first' => "CASE WHEN (r.media IS NOT NULL AND r.media != '' AND r.media != '[]') OR (r.product_photo IS NOT NULL AND r.product_photo != '') THEN 0 ELSE 1 END, r.helpful_count DESC, r.created_at DESC",
            default       => "r.helpful_count DESC, CASE WHEN (r.media IS NOT NULL AND r.media != '' AND r.media != '[]') OR (r.product_photo IS NOT NULL AND r.product_photo != '') THEN 0 ELSE 1 END, r.created_at DESC",
        };

        // Query reviews with pagination
        $query = "
            SELECT 
                r.id, r.product_id, r.customer_name, r.customer_picture, r.product_photo,
                r.country_code, r.country_name, r.variation, r.message, r.rating, r.media,
                r.tags, r.helpful_count, r.supplier_reply, r.supplier_reply_at, r.verified_purchase,
                r.status, r.token, r.created_at, r.updated_at,
                p.name AS product_name, p.slug AS product_slug, p.image_url AS product_image,
                p.price_tzs AS product_price_tzs, p.price_usd AS product_price_usd
            FROM reviews r
            LEFT JOIN products p ON r.product_id = p.id
            $whereSql
            ORDER BY $orderBy
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->db->prepare($query);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rawReviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $siteUrl = $this->getSiteUrl();
        $reviews = [];
        foreach ($rawReviews as $row) {
            $reviews[] = $this->formatReviewRow($row, $siteUrl);
        }

        // Total count matching query
        $countQuery = "
            SELECT COUNT(*) 
            FROM reviews r
            LEFT JOIN products p ON r.product_id = p.id
            $whereSql
        ";
        $countStmt = $this->db->prepare($countQuery);
        foreach ($params as $key => $val) {
            $countStmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $countStmt->execute();
        $totalMatching = (int)$countStmt->fetchColumn();

        // Summary calculations (on approved reviews for this product/store)
        $aggWhere = ["status = 'approved'"];
        $aggParams = [];
        if (!empty($productId)) {
            $aggWhere[] = "product_id = ?";
            $aggParams[] = $productId;
        }
        $aggSql = implode(' AND ', $aggWhere);

        $statsStmt = $this->db->prepare("
            SELECT 
                COUNT(*) AS total,
                COALESCE(AVG(rating), 0) AS average,
                SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) AS star_5,
                SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) AS star_4,
                SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) AS star_3,
                SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) AS star_2,
                SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) AS star_1,
                SUM(CASE WHEN verified_purchase = 1 THEN 1 ELSE 0 END) AS verified_count,
                SUM(CASE WHEN (media IS NOT NULL AND media != '' AND media != '[]') OR (product_photo IS NOT NULL AND product_photo != '') THEN 1 ELSE 0 END) AS media_count
            FROM reviews
            WHERE $aggSql
        ");
        $statsStmt->execute($aggParams);
        $stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $totalPages = $pageSize > 0 ? (int)ceil($totalMatching / $pageSize) : 1;

        $summary = [
            'total_reviews'      => (int)($stats['total'] ?? 0),
            'average_rating'     => round((float)($stats['average'] ?? 0), 1),
            'verified_purchases' => (int)($stats['verified_count'] ?? 0),
            'with_media_count'   => (int)($stats['media_count'] ?? 0),
            'rating_breakdown'   => [
                '5' => (int)($stats['star_5'] ?? 0),
                '4' => (int)($stats['star_4'] ?? 0),
                '3' => (int)($stats['star_3'] ?? 0),
                '2' => (int)($stats['star_2'] ?? 0),
                '1' => (int)($stats['star_1'] ?? 0),
            ]
        ];

        return Response::success([
            'reviews'    => $reviews,
            'summary'    => $summary,
            'pagination' => [
                'total'       => $totalMatching,
                'page'        => $pageNum,
                'per_page'    => $pageSize,
                'limit'       => $limit,
                'offset'      => $offset,
                'count'       => count($reviews),
                'total_pages' => $totalPages,
                'has_next'    => $pageNum < $totalPages,
                'has_prev'    => $pageNum > 1,
            ]
        ]);
    }

    /**
     * GET /api/v1/reviews/{id}
     * Retrieve a single review card by ID with all attributes.
     */
    public function show(Request $request): Response
    {
        $id = (int)($request->getAttribute('id') ?? $request->getQueryParam('id') ?? 0);
        if ($id <= 0) {
            return Response::error('invalid_request', 'A valid review ID is required.', 400);
        }

        $stmt = $this->db->prepare("
            SELECT 
                r.*,
                p.name AS product_name, p.slug AS product_slug, p.image_url AS product_image,
                p.price_tzs AS product_price_tzs, p.price_usd AS product_price_usd
            FROM reviews r
            LEFT JOIN products p ON r.product_id = p.id
            WHERE r.id = ?
            LIMIT 1
        ");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return Response::error('not_found', "Review #{$id} not found.", 404);
        }

        // If not approved, verify client access
        if ($row['status'] !== 'approved') {
            $claims = $request->getAttribute('jwt_claims');
            $scopes = $request->getAttribute('client_scopes') ?? [];
            $role = is_array($claims) ? ($claims['role'] ?? '') : '';
            $tokenParam = $request->getQueryParam('token');
            $hasAuth = in_array('*', $scopes, true) || in_array('admin', $scopes, true) || in_array('reviews:read', $scopes, true) || in_array($role, ['admin', 'superadmin'], true) || (!empty($tokenParam) && $tokenParam === $row['token']);

            if (!$hasAuth) {
                return Response::error('not_found', "Review #{$id} not found.", 404);
            }
        }

        $siteUrl = $this->getSiteUrl();
        $formatted = $this->formatReviewRow($row, $siteUrl);

        return Response::success($formatted);
    }

    /**
     * GET /api/v1/reviews/attributes
     * Aggregated review attributes, rating breakdowns, popular tags, countries, and variations.
     * Perfect for mobile apps and integrators to render filter sheets and review summary widgets.
     */
    public function attributes(Request $request): Response
    {
        $productId = $request->getQueryParam('product_id');

        $where = ["status = 'approved'"];
        $params = [];
        if (!empty($productId)) {
            $where[] = "product_id = ?";
            $params[] = $productId;
        }
        $whereSql = implode(' AND ', $where);

        // 1. Overall stats & Star breakdown
        $statsStmt = $this->db->prepare("
            SELECT 
                COUNT(*) AS total,
                COALESCE(AVG(rating), 0) AS average,
                SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) AS star_5,
                SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) AS star_4,
                SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) AS star_3,
                SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) AS star_2,
                SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) AS star_1,
                SUM(CASE WHEN verified_purchase = 1 THEN 1 ELSE 0 END) AS verified_count,
                SUM(CASE WHEN (media IS NOT NULL AND media != '' AND media != '[]') OR (product_photo IS NOT NULL AND product_photo != '') THEN 1 ELSE 0 END) AS media_count
            FROM reviews
            WHERE $whereSql
        ");
        $statsStmt->execute($params);
        $stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $totalReviews = (int)($stats['total'] ?? 0);
        $avgRating = round((float)($stats['average'] ?? 0), 1);

        // 2. Popular Tags aggregation
        $tagsStmt = $this->db->prepare("SELECT tags FROM reviews WHERE $whereSql AND tags IS NOT NULL AND tags != ''");
        $tagsStmt->execute($params);
        $tagRows = $tagsStmt->fetchAll(PDO::FETCH_COLUMN);

        $tagCounts = [];
        foreach ($tagRows as $tagField) {
            $parsed = json_decode((string)$tagField, true);
            $tags = is_array($parsed) ? $parsed : explode(',', (string)$tagField);
            foreach ($tags as $t) {
                $t = trim($t);
                if ($t === '') continue;
                $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
            }
        }
        arsort($tagCounts);
        $popularTags = [];
        foreach (array_slice($tagCounts, 0, 15, true) as $tName => $cnt) {
            $popularTags[] = ['tag' => $tName, 'count' => $cnt];
        }

        // 3. Countries breakdown
        $countryStmt = $this->db->prepare("
            SELECT country_code, country_name, COUNT(*) AS count
            FROM reviews
            WHERE $whereSql AND country_code IS NOT NULL AND country_code != ''
            GROUP BY country_code, country_name
            ORDER BY count DESC
            LIMIT 20
        ");
        $countryStmt->execute($params);
        $countryRows = $countryStmt->fetchAll(PDO::FETCH_ASSOC);
        $countries = [];
        foreach ($countryRows as $cRow) {
            $cCode = strtoupper(trim((string)$cRow['country_code']));
            $countries[] = [
                'code'  => $cCode,
                'name'  => trim((string)$cRow['country_name']),
                'flag'  => $this->getCountryFlag($cCode),
                'count' => (int)$cRow['count']
            ];
        }

        // 4. Variations distribution
        $varStmt = $this->db->prepare("
            SELECT variation, COUNT(*) as count
            FROM reviews
            WHERE $whereSql AND variation IS NOT NULL AND variation != ''
            GROUP BY variation
            ORDER BY count DESC
            LIMIT 15
        ");
        $varStmt->execute($params);
        $varRows = $varStmt->fetchAll(PDO::FETCH_ASSOC);
        $variations = [];
        foreach ($varRows as $vRow) {
            $variations[] = [
                'variation' => trim((string)$vRow['variation']),
                'count'     => (int)$vRow['count']
            ];
        }

        return Response::success([
            'total_reviews'            => $totalReviews,
            'average_rating'           => $avgRating,
            'verified_purchases_count' => (int)($stats['verified_count'] ?? 0),
            'with_media_count'         => (int)($stats['media_count'] ?? 0),
            'rating_breakdown'         => [
                '5' => (int)($stats['star_5'] ?? 0),
                '4' => (int)($stats['star_4'] ?? 0),
                '3' => (int)($stats['star_3'] ?? 0),
                '2' => (int)($stats['star_2'] ?? 0),
                '1' => (int)($stats['star_1'] ?? 0),
            ],
            'popular_tags'             => $popularTags,
            'countries'                => $countries,
            'variations'               => $variations,
        ]);
    }

    /**
     * POST /api/v1/reviews
     * Submit a customer review card. Supports both JSON (mobile/integrator) and multipart/form-data.
     */
    public function submit(Request $request): Response
    {
        $productId = trim((string)($request->getBodyParam('product_id') ?? ''));
        $rating = (int)($request->getBodyParam('rating') ?? 5);
        $message = trim((string)($request->getBodyParam('message') ?? ''));
        $customerName = trim((string)($request->getBodyParam('customer_name') ?? ''));
        $customerEmail = trim((string)($request->getBodyParam('customer_email') ?? ''));
        $countryCode = strtoupper(trim((string)($request->getBodyParam('country_code') ?? 'TZ')));
        $countryName = trim((string)($request->getBodyParam('country_name') ?? 'Tanzania'));
        $variation = trim((string)($request->getBodyParam('variation') ?? 'Standard'));
        $tags = $request->getBodyParam('tags');
        $media = $request->getBodyParam('media');
        $customerPicture = $request->getBodyParam('customer_picture');
        $productPhoto = $request->getBodyParam('product_photo');
        $token = $request->getBodyParam('token');
        $statusParam = trim((string)($request->getBodyParam('status') ?? 'approved'));
        $verifiedParam = $request->getBodyParam('verified_purchase');

        if ($customerName === '' || $message === '') {
            return Response::error('invalid_request', 'Fields customer_name and message are required.', 400);
        }

        if ($rating < 1 || $rating > 5) {
            return Response::error('invalid_request', 'Rating must be an integer between 1 and 5.', 400);
        }

        // Verify product if product_id provided
        if ($productId !== '') {
            $checkProd = $this->db->prepare("SELECT id FROM products WHERE id = ? LIMIT 1");
            $checkProd->execute([$productId]);
            if (!$checkProd->fetch()) {
                // If not found by ID, try slug
                $checkSlug = $this->db->prepare("SELECT id FROM products WHERE slug = ? LIMIT 1");
                $checkSlug->execute([$productId]);
                $slugMatch = $checkSlug->fetch();
                if ($slugMatch) {
                    $productId = (string)$slugMatch['id'];
                }
            }
        } else {
            $productId = null;
        }

        // Determine verified purchase status
        $verified = 0;
        if ($verifiedParam !== null) {
            $verified = !empty($verifiedParam) ? 1 : 0;
        } elseif ($customerEmail !== '' && $productId !== null) {
            $orderCheck = $this->db->prepare("
                SELECT o.id 
                FROM orders o
                JOIN order_items oi ON o.id = oi.order_id
                WHERE oi.product_id = ? AND o.email = ? AND o.payment_status = 'completed'
                LIMIT 1
            ");
            $orderCheck->execute([$productId, $customerEmail]);
            if ($orderCheck->fetch()) {
                $verified = 1;
            }
        } else {
            // Default new submissions to verified badge for positive credibility
            $verified = 1;
        }

        // Format tags
        $tagsJson = null;
        if (is_array($tags)) {
            $tagsJson = json_encode(array_values(array_filter(array_map('trim', $tags))));
        } elseif (is_string($tags) && trim($tags) !== '') {
            $decoded = json_decode($tags, true);
            $tagsJson = is_array($decoded) ? json_encode($decoded) : $tags;
        }

        // Handle uploaded files (photos[] and video)
        $uploadDir = dirname(__DIR__, 4) . '/uploads/reviews/';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0775, true);
        }

        $mediaItems = [];
        $allowedImages = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        $allowedVideos = ['video/mp4', 'video/webm', 'video/quicktime'];

        // Photos (photos[])
        if (!empty($_FILES['photos']['name'])) {
            $photos = $_FILES['photos'];
            $count = is_array($photos['name']) ? count($photos['name']) : 1;
            for ($i = 0; $i < min($count, 6); $i++) {
                $tmpName = is_array($photos['tmp_name']) ? $photos['tmp_name'][$i] : $photos['tmp_name'];
                $mimeType = is_array($photos['type'])  ? $photos['type'][$i]  : $photos['type'];
                $errCode  = is_array($photos['error']) ? $photos['error'][$i] : $photos['error'];
                if ($errCode !== UPLOAD_ERR_OK || !in_array($mimeType, $allowedImages, true)) continue;
                $ext = match($mimeType) {
                    'image/png'  => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', default => 'jpg'
                };
                $filename = 'review-' . uniqid('', true) . '.' . $ext;
                if (move_uploaded_file($tmpName, $uploadDir . $filename)) {
                    $mediaItems[] = ['type' => 'photo', 'url' => '/uploads/reviews/' . $filename];
                }
            }
        }

        // Video (video)
        if (!empty($_FILES['video']['tmp_name']) && $_FILES['video']['error'] === UPLOAD_ERR_OK) {
            $vMime = $_FILES['video']['type'] ?? '';
            if (in_array($vMime, $allowedVideos, true)) {
                $vExt = match($vMime) {
                    'video/webm' => 'webm', 'video/quicktime' => 'mov', default => 'mp4'
                };
                $vFilename = 'review-vid-' . uniqid('', true) . '.' . $vExt;
                if (move_uploaded_file($_FILES['video']['tmp_name'], $uploadDir . $vFilename)) {
                    $mediaItems[] = ['type' => 'video', 'url' => '/uploads/reviews/' . $vFilename];
                }
            }
        }

        // Fall back to pre-encoded media JSON/array if no files were uploaded
        if (empty($mediaItems) && !empty($media)) {
            $mediaItems = is_array($media) ? $media : (is_string($media) ? json_decode($media, true) ?? [] : []);
        }

        if (empty($productPhoto) && !empty($mediaItems)) {
            foreach ($mediaItems as $m) {
                if (($m['type'] ?? '') === 'photo' && !empty($m['url'])) {
                    $productPhoto = $m['url'];
                    break;
                }
            }
        }

        $mediaJson = !empty($mediaItems) ? json_encode($mediaItems) : null;

        // Status: 'approved' by default for instant availability
        $allowedStatuses = ['approved', 'pending', 'hidden', 'rejected'];
        $status = in_array($statusParam, $allowedStatuses, true) ? $statusParam : 'approved';

        $stmt = $this->db->prepare("
            INSERT INTO reviews 
                (product_id, customer_name, customer_picture, product_photo, country_code, country_name,
                 variation, message, rating, media, tags, verified_purchase, status, token, created_at, updated_at)
            VALUES 
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");
        $stmt->execute([
            $productId,
            $customerName,
            is_string($customerPicture) ? $customerPicture : null,
            is_string($productPhoto) ? $productPhoto : null,
            $countryCode,
            $countryName,
            $variation,
            $message,
            $rating,
            $mediaJson,
            $tagsJson,
            $verified,
            $status,
            is_string($token) ? $token : null
        ]);

        $reviewId = (int)$this->db->lastInsertId();

        // Recalculate product rating & reviews_count
        if ($productId && $status === 'approved') {
            $this->recalculateProductRating($productId);
        }

        // Fetch inserted review with formatted attributes
        $fetchStmt = $this->db->prepare("
            SELECT r.*, p.name AS product_name, p.slug AS product_slug, p.image_url AS product_image,
                   p.price_tzs AS product_price_tzs, p.price_usd AS product_price_usd
            FROM reviews r
            LEFT JOIN products p ON r.product_id = p.id
            WHERE r.id = ?
        ");
        $fetchStmt->execute([$reviewId]);
        $createdRow = $fetchStmt->fetch(PDO::FETCH_ASSOC);

        $siteUrl = $this->getSiteUrl();
        $reviewCard = $createdRow ? $this->formatReviewRow($createdRow, $siteUrl) : ['id' => $reviewId];

        return Response::success($reviewCard, [
            'message'   => 'Review submitted successfully.',
            'review_id' => $reviewId,
            'id'        => $reviewId,
        ], 201);
    }

    /**
     * PUT/PATCH /api/v1/reviews/{id}
     * Full or partial update of a review card and its attributes.
     */
    public function update(Request $request): Response
    {
        $id = (int)($request->getAttribute('id') ?? $request->getBodyParam('id') ?? 0);
        if ($id <= 0) {
            return Response::error('invalid_request', 'A valid review ID is required.', 400);
        }

        $existingStmt = $this->db->prepare("SELECT * FROM reviews WHERE id = ?");
        $existingStmt->execute([$id]);
        $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

        if (!$existing) {
            return Response::error('not_found', "Review #{$id} not found.", 404);
        }

        $fields = [];
        $values = [];

        // Updatable attributes
        if ($request->hasBodyParam('customer_name')) {
            $name = trim((string)$request->getBodyParam('customer_name'));
            if ($name !== '') {
                $fields[] = "customer_name = ?";
                $values[] = $name;
            }
        }

        if ($request->hasBodyParam('message')) {
            $msg = trim((string)$request->getBodyParam('message'));
            if ($msg !== '') {
                $fields[] = "message = ?";
                $values[] = $msg;
            }
        }

        if ($request->hasBodyParam('rating')) {
            $rating = (int)$request->getBodyParam('rating');
            if ($rating >= 1 && $rating <= 5) {
                $fields[] = "rating = ?";
                $values[] = $rating;
            }
        }

        if ($request->hasBodyParam('variation')) {
            $fields[] = "variation = ?";
            $values[] = trim((string)$request->getBodyParam('variation'));
        }

        if ($request->hasBodyParam('country_code')) {
            $fields[] = "country_code = ?";
            $values[] = strtoupper(trim((string)$request->getBodyParam('country_code')));
        }

        if ($request->hasBodyParam('country_name')) {
            $fields[] = "country_name = ?";
            $values[] = trim((string)$request->getBodyParam('country_name'));
        }

        if ($request->hasBodyParam('customer_picture')) {
            $fields[] = "customer_picture = ?";
            $values[] = $request->getBodyParam('customer_picture');
        }

        if ($request->hasBodyParam('product_photo')) {
            $fields[] = "product_photo = ?";
            $values[] = $request->getBodyParam('product_photo');
        }

        if ($request->hasBodyParam('tags')) {
            $tags = $request->getBodyParam('tags');
            $tagsJson = is_array($tags) ? json_encode($tags) : (is_string($tags) ? $tags : null);
            $fields[] = "tags = ?";
            $values[] = $tagsJson;
        }

        if ($request->hasBodyParam('media')) {
            $media = $request->getBodyParam('media');
            $mediaJson = is_array($media) ? json_encode($media) : (is_string($media) ? $media : null);
            $fields[] = "media = ?";
            $values[] = $mediaJson;
        }

        if ($request->hasBodyParam('verified_purchase')) {
            $fields[] = "verified_purchase = ?";
            $values[] = !empty($request->getBodyParam('verified_purchase')) ? 1 : 0;
        }

        if ($request->hasBodyParam('helpful_count')) {
            $fields[] = "helpful_count = ?";
            $values[] = max(0, (int)$request->getBodyParam('helpful_count'));
        }

        if ($request->hasBodyParam('status')) {
            $status = trim((string)$request->getBodyParam('status'));
            $allowed = ['approved', 'pending', 'hidden', 'rejected'];
            if (in_array($status, $allowed, true)) {
                $fields[] = "status = ?";
                $values[] = $status;
            }
        } elseif ($request->hasBodyParam('action')) {
            $action = trim((string)$request->getBodyParam('action'));
            $mappedStatus = match($action) {
                'approve' => 'approved',
                'hide'    => 'hidden',
                'pending' => 'pending',
                'reject'  => 'rejected',
                default   => null
            };
            if ($mappedStatus !== null) {
                $fields[] = "status = ?";
                $values[] = $mappedStatus;
            }
        }


        if ($request->hasBodyParam('supplier_reply')) {
            $reply = $request->getBodyParam('supplier_reply');
            $fields[] = "supplier_reply = ?";
            $values[] = $reply !== null ? (string)$reply : null;
            $fields[] = "supplier_reply_at = NOW()";
        }

        if (empty($fields)) {
            return Response::error('invalid_request', 'No valid attributes provided for update.', 400);
        }

        $fields[] = "updated_at = NOW()";
        $values[] = $id;

        $setSql = implode(', ', $fields);
        $updateSql = "UPDATE reviews SET $setSql WHERE id = ?";
        $stmt = $this->db->prepare($updateSql);
        $stmt->execute($values);

        // Recalculate product rating if rating or status was altered
        $oldProductId = $existing['product_id'];
        if ($oldProductId) {
            $this->recalculateProductRating((string)$oldProductId);
        }

        // Return refreshed review card
        $fetchStmt = $this->db->prepare("
            SELECT r.*, p.name AS product_name, p.slug AS product_slug, p.image_url AS product_image,
                   p.price_tzs AS product_price_tzs, p.price_usd AS product_price_usd
            FROM reviews r
            LEFT JOIN products p ON r.product_id = p.id
            WHERE r.id = ?
        ");
        $fetchStmt->execute([$id]);
        $updatedRow = $fetchStmt->fetch(PDO::FETCH_ASSOC);

        $siteUrl = $this->getSiteUrl();
        $reviewCard = $updatedRow ? $this->formatReviewRow($updatedRow, $siteUrl) : ['id' => $id];

        return Response::success($reviewCard, [
            'message' => 'Review card updated successfully.',
            'id'      => $id
        ]);
    }

    /**
     * PATCH /api/v1/reviews/{id}/status
     * Moderate review status and attach supplier response. Backward compatible.
     */
    public function updateStatus(Request $request): Response
    {
        return $this->update($request);
    }

    /**
     * POST /api/v1/reviews/{id}/reply
     * Dedicated supplier reply endpoint for merchant response to a review card.
     */
    public function reply(Request $request): Response
    {
        $id = (int)($request->getAttribute('id') ?? $request->getBodyParam('id') ?? 0);
        $reply = trim((string)($request->getBodyParam('supplier_reply') ?? $request->getBodyParam('reply') ?? ''));

        if ($id <= 0) {
            return Response::error('invalid_request', 'A valid review ID is required.', 400);
        }

        if ($reply === '') {
            return Response::error('invalid_request', 'Field supplier_reply is required.', 400);
        }

        $stmt = $this->db->prepare("
            UPDATE reviews 
            SET supplier_reply = ?, supplier_reply_at = NOW(), updated_at = NOW() 
            WHERE id = ?
        ");
        $stmt->execute([$reply, $id]);

        return Response::success([
            'id'                => $id,
            'supplier_reply'    => $reply,
            'supplier_reply_at' => date('Y-m-d H:i:s'),
            'message'           => 'Supplier reply posted successfully.'
        ]);
    }

    /**
     * POST /api/v1/reviews/{id}/media
     * Attach photos or videos to an existing review card.
     */
    public function uploadMedia(Request $request): Response
    {
        $id = (int)($request->getAttribute('id') ?? 0);
        if ($id <= 0) {
            return Response::error('invalid_request', 'A valid review ID is required.', 400);
        }

        $existingStmt = $this->db->prepare("SELECT id, media FROM reviews WHERE id = ?");
        $existingStmt->execute([$id]);
        $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

        if (!$existing) {
            return Response::error('not_found', "Review #{$id} not found.", 404);
        }

        $currentMedia = [];
        if (!empty($existing['media'])) {
            $decoded = json_decode($existing['media'], true);
            if (is_array($decoded)) {
                $currentMedia = $decoded;
            }
        }

        $uploadDir = dirname(__DIR__, 4) . '/uploads/reviews/';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0775, true);
        }

        $newMedia = [];
        $allowedImages = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        $allowedVideos = ['video/mp4', 'video/webm', 'video/quicktime'];

        if (!empty($_FILES['photos']['name'])) {
            $photos = $_FILES['photos'];
            $count = is_array($photos['name']) ? count($photos['name']) : 1;
            for ($i = 0; $i < min($count, 6); $i++) {
                $tmpName = is_array($photos['tmp_name']) ? $photos['tmp_name'][$i] : $photos['tmp_name'];
                $mimeType = is_array($photos['type'])  ? $photos['type'][$i]  : $photos['type'];
                $errCode  = is_array($photos['error']) ? $photos['error'][$i] : $photos['error'];
                if ($errCode !== UPLOAD_ERR_OK || !in_array($mimeType, $allowedImages, true)) continue;
                $ext = match($mimeType) {
                    'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', default => 'jpg'
                };
                $filename = 'review-' . uniqid('', true) . '.' . $ext;
                if (move_uploaded_file($tmpName, $uploadDir . $filename)) {
                    $newMedia[] = ['type' => 'photo', 'url' => '/uploads/reviews/' . $filename];
                }
            }
        }

        if (!empty($_FILES['video']['tmp_name']) && $_FILES['video']['error'] === UPLOAD_ERR_OK) {
            $vMime = $_FILES['video']['type'] ?? '';
            if (in_array($vMime, $allowedVideos, true)) {
                $vExt = match($vMime) {
                    'video/webm' => 'webm', 'video/quicktime' => 'mov', default => 'mp4'
                };
                $vFilename = 'review-vid-' . uniqid('', true) . '.' . $vExt;
                if (move_uploaded_file($_FILES['video']['tmp_name'], $uploadDir . $vFilename)) {
                    $newMedia[] = ['type' => 'video', 'url' => '/uploads/reviews/' . $vFilename];
                }
            }
        }

        if (empty($newMedia)) {
            return Response::error('invalid_request', 'No valid photos or video uploaded.', 400);
        }

        $mergedMedia = array_merge($currentMedia, $newMedia);
        $updStmt = $this->db->prepare("UPDATE reviews SET media = ?, updated_at = NOW() WHERE id = ?");
        $updStmt->execute([json_encode($mergedMedia), $id]);

        $siteUrl = $this->getSiteUrl();
        $formatted = array_map(function($m) use ($siteUrl) {
            $u = $m['url'] ?? '';
            return [
                'type' => $m['type'] ?? 'photo',
                'url'  => str_starts_with($u, 'http') ? $u : ($siteUrl . '/' . ltrim($u, '/'))
            ];
        }, $mergedMedia);

        return Response::success([
            'id'      => $id,
            'media'   => $formatted,
            'message' => 'Media attached to review successfully.'
        ]);
    }

    /**
     * POST /api/v1/reviews/vote or POST /api/v1/reviews/{id}/vote
     * Increment helpful vote for a review card.
     */
    public function vote(Request $request): Response
    {
        $reviewId = (int)($request->getAttribute('id') ?? $request->getBodyParam('review_id') ?? 0);
        if ($reviewId <= 0) {
            return Response::error('invalid_request', 'A valid review_id is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT id, helpful_count FROM reviews WHERE id = ?");
        $stmt->execute([$reviewId]);
        $review = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$review) {
            return Response::error('not_found', 'Review not found.', 404);
        }

        $newCount = (int)$review['helpful_count'] + 1;
        $upd = $this->db->prepare("UPDATE reviews SET helpful_count = ?, updated_at = NOW() WHERE id = ?");
        $upd->execute([$newCount, $reviewId]);

        return Response::success([
            'review_id'     => $reviewId,
            'id'            => $reviewId,
            'helpful_count' => $newCount,
            'voted'         => true,
            'message'       => 'Thank you for your feedback!'
        ]);
    }

    /**
     * DELETE /api/v1/reviews/{id}
     * Delete a review card and recalculate product rating statistics.
     */
    public function delete(Request $request): Response
    {
        $id = (int)($request->getAttribute('id') ?? $request->getBodyParam('id') ?? 0);
        if ($id <= 0) {
            return Response::error('invalid_request', 'A valid review ID is required.', 400);
        }

        $getStmt = $this->db->prepare("SELECT id, product_id FROM reviews WHERE id = ?");
        $getStmt->execute([$id]);
        $existing = $getStmt->fetch(PDO::FETCH_ASSOC);

        if (!$existing) {
            return Response::error('not_found', "Review #{$id} not found.", 404);
        }

        $delStmt = $this->db->prepare("DELETE FROM reviews WHERE id = ?");
        $delStmt->execute([$id]);

        if (!empty($existing['product_id'])) {
            $this->recalculateProductRating((string)$existing['product_id']);
        }

        return Response::success([
            'message' => 'Review deleted successfully.',
            'id'      => $id
        ]);
    }

    /**
     * GET /api/v1/reviews/admin
     * Admin review management list with status and search filters.
     */
    public function adminList(Request $request): Response
    {
        $status = (string)$request->getQueryParam('status', 'all');
        $limit = min(200, max(1, (int)$request->getQueryParam('limit', 50)));
        $offset = max(0, (int)$request->getQueryParam('offset', 0));
        $search = trim((string)($request->getQueryParam('search') ?? $request->getQueryParam('q') ?? ''));

        $whereParts = [];
        $params = [];

        if ($status !== 'all') {
            $whereParts[] = "status = ?";
            $params[] = $status;
        }

        if ($search !== '') {
            $whereParts[] = "(customer_name LIKE ? OR message LIKE ? OR product_id LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }

        $where = !empty($whereParts) ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

        $stmt = $this->db->prepare("
            SELECT * FROM reviews $where ORDER BY created_at DESC LIMIT $limit OFFSET $offset
        ");
        $stmt->execute($params);
        $rawReviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $siteUrl = $this->getSiteUrl();
        $reviews = [];
        foreach ($rawReviews as $row) {
            $reviews[] = $this->formatReviewRow($row, $siteUrl);
        }

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM reviews $where");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        // Status counts for tabs
        $statusCountsStmt = $this->db->query("
            SELECT status, COUNT(*) as cnt 
            FROM reviews 
            GROUP BY status
        ");
        $statusCounts = ['all' => 0, 'approved' => 0, 'pending' => 0, 'hidden' => 0, 'rejected' => 0];
        $totalAll = 0;
        while ($cRow = $statusCountsStmt->fetch(PDO::FETCH_ASSOC)) {
            $s = (string)$cRow['status'];
            $cnt = (int)$cRow['cnt'];
            $statusCounts[$s] = $cnt;
            $totalAll += $cnt;
        }
        $statusCounts['all'] = $totalAll;

        return Response::json([
            'status'     => 'success',
            'success'    => true,
            'data'       => $reviews,
            'total'      => $total,
            'limit'      => $limit,
            'offset'     => $offset,
            'counts'     => $statusCounts,
            'metadata'   => [
                'total'  => $total,
                'limit'  => $limit,
                'offset' => $offset,
                'counts' => $statusCounts,
            ],
            'pagination' => [
                'total'  => $total,
                'limit'  => $limit,
                'offset' => $offset,
                'counts' => $statusCounts,
            ],
        ]);
    }
}
