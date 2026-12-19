<?php
declare(strict_types=1);

namespace App\Api\V1\Controllers;

use App\Api\V1\Database\Database;
use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use PDO;

/**
 * Scalable High-Performance Data Sync Controller
 * Delivers optimized, paginated datasets using native PDO prepared statements.
 */
class DataSyncController
{
    private const DEFAULT_LIMIT = 50;
    private const MAX_LIMIT = 250;

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Bulk synchronize products catalog with server-side cursor pagination
     */
    public function syncProducts(Request $request): Response
    {
        $startTime = microtime(true);

        $limit = $this->resolveLimit($request);
        $page = $this->resolvePage($request);
        $offset = ($page - 1) * $limit;

        $updatedSince = $request->getQueryParam('updated_since');
        $categoryId = $request->getQueryParam('category_id');
        $isActive = $request->getQueryParam('is_active');

        // Build filtered query dynamically with prepared parameters
        $whereClauses = [];
        $params = [];

        if (!empty($updatedSince)) {
            $whereClauses[] = "updated_at >= :updated_since";
            $params[':updated_since'] = $this->normalizeDate($updatedSince);
        }

        if (!empty($categoryId)) {
            $whereClauses[] = "category_id = :category_id";
            $params[':category_id'] = $categoryId;
        }

        if ($isActive !== null && $isActive !== '') {
            $whereClauses[] = "is_active = :is_active";
            $params[':is_active'] = (int)$isActive;
        }

        $whereSql = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

        // 1. Efficient count query
        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM products {$whereSql}");
        foreach ($params as $key => $value) {
            $countStmt->bindValue($key, $value);
        }
        $countStmt->execute();
        $totalRecords = (int)$countStmt->fetchColumn();

        // 2. Select optimized column projection
        $dataSql = "
            SELECT 
                id, 
                name, 
                slug, 
                category_id, 
                subcategory_id, 
                price_usd, 
                price_tzs, 
                description, 
                image_url, 
                audio_preview_url,
                file_size_mb, 
                file_format, 
                rating_average, 
                rating_count,
                reviews_count,
                sales_count, 
                views_count,
                favorites_count,
                is_featured, 
                is_active, 
                created_at, 
                updated_at
            FROM products 
            {$whereSql}
            ORDER BY id ASC 
            LIMIT :limit OFFSET :offset
        ";

        $dataStmt = $this->db->prepare($dataSql);
        foreach ($params as $key => $value) {
            $dataStmt->bindValue($key, $value);
        }
        $dataStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $dataStmt->execute();

        $rows = $dataStmt->fetchAll();

        // Cast numerical columns properly for clean JSON output
        $items = array_map(function (array $row): array {
            $row['price_usd'] = (float)$row['price_usd'];
            $row['price_tzs'] = (float)$row['price_tzs'];
            $row['file_size_mb'] = $row['file_size_mb'] !== null ? (float)$row['file_size_mb'] : null;
            $row['rating_average'] = (float)$row['rating_average'];
            $row['rating_count'] = (int)$row['rating_count'];
            $row['reviews_count'] = (int)$row['reviews_count'];
            $row['sales_count'] = (int)$row['sales_count'];
            $row['views_count'] = (int)$row['views_count'];
            $row['favorites_count'] = (int)$row['favorites_count'];
            $row['is_featured'] = (bool)$row['is_featured'];
            $row['is_active'] = (bool)$row['is_active'];
            return $row;
        }, $rows);

        $totalPages = $totalRecords > 0 ? (int)ceil($totalRecords / $limit) : 1;
        $executionTimeMs = round((microtime(true) - $startTime) * 1000, 2);

        return Response::json([
            'status'   => 'success',
            'metadata' => [
                'entity'            => 'products',
                'current_page'      => $page,
                'limit'             => $limit,
                'total_records'     => $totalRecords,
                'total_pages'       => $totalPages,
                'has_more'          => $page < $totalPages,
                'execution_time_ms' => $executionTimeMs,
                'client_id'         => $request->getAttribute('client_id'),
                'tier'              => $request->getAttribute('client_tier'),
                'timestamp'         => gmdate('Y-m-d\TH:i:s\Z'),
            ],
            'data'     => $items,
        ]);
    }

    /**
     * Synchronize orders data with server-side cursor pagination
     */
    public function syncOrders(Request $request): Response
    {
        $startTime = microtime(true);

        $limit = $this->resolveLimit($request);
        $page = $this->resolvePage($request);
        $offset = ($page - 1) * $limit;

        $updatedSince = $request->getQueryParam('updated_since');
        $paymentStatus = $request->getQueryParam('payment_status');

        $whereClauses = [];
        $params = [];

        if (!empty($updatedSince)) {
            $whereClauses[] = "updated_at >= :updated_since";
            $params[':updated_since'] = $this->normalizeDate($updatedSince);
        }

        if (!empty($paymentStatus)) {
            $whereClauses[] = "payment_status = :payment_status";
            $params[':payment_status'] = $paymentStatus;
        }

        $whereSql = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

        // 1. Count query
        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM orders {$whereSql}");
        foreach ($params as $key => $value) {
            $countStmt->bindValue($key, $value);
        }
        $countStmt->execute();
        $totalRecords = (int)$countStmt->fetchColumn();

        // 2. Select orders
        $dataSql = "
            SELECT 
                id, 
                order_number, 
                user_id, 
                subtotal_usd, 
                subtotal_tzs, 
                tax_usd, 
                tax_tzs, 
                discount_usd, 
                discount_tzs, 
                total_usd, 
                total_tzs, 
                currency, 
                payment_method, 
                payment_status, 
                source, 
                payment_provider, 
                payment_transaction_id, 
                billing_full_name, 
                billing_email, 
                billing_country, 
                billing_city, 
                billing_phone, 
                coupon_code,
                invoice_number,
                downloaded_count,
                completed_at,
                refunded_at,
                created_at, 
                updated_at
            FROM orders 
            {$whereSql}
            ORDER BY created_at DESC 
            LIMIT :limit OFFSET :offset
        ";

        $dataStmt = $this->db->prepare($dataSql);
        foreach ($params as $key => $value) {
            $dataStmt->bindValue($key, $value);
        }
        $dataStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $dataStmt->execute();

        $rows = $dataStmt->fetchAll();

        $items = array_map(function (array $row): array {
            $row['subtotal_usd'] = (float)$row['subtotal_usd'];
            $row['subtotal_tzs'] = (float)$row['subtotal_tzs'];
            $row['tax_usd'] = (float)$row['tax_usd'];
            $row['tax_tzs'] = (float)$row['tax_tzs'];
            $row['discount_usd'] = (float)$row['discount_usd'];
            $row['discount_tzs'] = (float)$row['discount_tzs'];
            $row['total_usd'] = (float)$row['total_usd'];
            $row['total_tzs'] = (float)$row['total_tzs'];
            $row['downloaded_count'] = (int)$row['downloaded_count'];
            return $row;
        }, $rows);

        $totalPages = $totalRecords > 0 ? (int)ceil($totalRecords / $limit) : 1;
        $executionTimeMs = round((microtime(true) - $startTime) * 1000, 2);

        return Response::json([
            'status'   => 'success',
            'metadata' => [
                'entity'            => 'orders',
                'current_page'      => $page,
                'limit'             => $limit,
                'total_records'     => $totalRecords,
                'total_pages'       => $totalPages,
                'has_more'          => $page < $totalPages,
                'execution_time_ms' => $executionTimeMs,
                'client_id'         => $request->getAttribute('client_id'),
                'tier'              => $request->getAttribute('client_tier'),
                'timestamp'         => gmdate('Y-m-d\TH:i:s\Z'),
            ],
            'data'     => $items,
        ]);
    }

    /**
     * Synchronize combined audio kit bundles with server-side pagination
     */
    public function syncBundles(Request $request): Response
    {
        $startTime = microtime(true);

        $limit = $this->resolveLimit($request);
        $page = $this->resolvePage($request);
        $offset = ($page - 1) * $limit;

        $category = $request->getQueryParam('category');
        $whereClauses = ["is_active = 1"];
        $params = [];

        if (!empty($category)) {
            $whereClauses[] = "category = :category";
            $params[':category'] = $category;
        }

        $whereSql = "WHERE " . implode(" AND ", $whereClauses);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM bundles {$whereSql}");
        $countStmt->execute($params);
        $totalRecords = (int)$countStmt->fetchColumn();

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
                created_at, 
                updated_at 
            FROM bundles 
            {$whereSql}
            ORDER BY created_at DESC 
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $bundles = $stmt->fetchAll();

        $bundleIds = array_column($bundles, 'id');
        $productsByBundle = [];

        if (!empty($bundleIds)) {
            $inPlaceholders = implode(',', array_fill(0, count($bundleIds), '?'));
            $bpStmt = $this->db->prepare("
                SELECT bp.bundle_id, p.id, p.name, p.slug, p.price_usd, p.price_tzs, p.image_url 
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

        $items = array_map(function (array $bundle) use ($productsByBundle): array {
            $bundle['original_price'] = (float)$bundle['original_price'];
            $bundle['original_price_tzs'] = (float)$bundle['original_price_tzs'];
            $bundle['bundle_price'] = (float)$bundle['bundle_price'];
            $bundle['bundle_price_tzs'] = (float)$bundle['bundle_price_tzs'];
            $bundle['discount_percentage'] = (int)$bundle['discount_percentage'];
            $bundle['products'] = $productsByBundle[$bundle['id']] ?? [];
            return $bundle;
        }, $bundles);

        $totalPages = $totalRecords > 0 ? (int)ceil($totalRecords / $limit) : 1;
        $executionTimeMs = round((microtime(true) - $startTime) * 1000, 2);

        return Response::json([
            'status'   => 'success',
            'metadata' => [
                'entity'            => 'bundles',
                'current_page'      => $page,
                'limit'             => $limit,
                'total_records'     => $totalRecords,
                'total_pages'       => $totalPages,
                'has_more'          => $page < $totalPages,
                'execution_time_ms' => $executionTimeMs,
                'client_id'         => $request->getAttribute('client_id'),
                'tier'              => $request->getAttribute('client_tier'),
                'timestamp'         => gmdate('Y-m-d\TH:i:s\Z'),
            ],
            'data'     => $items,
        ]);
    }

    private function resolveLimit(Request $request): int
    {
        $limit = (int)$request->getQueryParam('limit', self::DEFAULT_LIMIT);
        if ($limit < 1) {
            $limit = self::DEFAULT_LIMIT;
        }
        return min($limit, self::MAX_LIMIT);
    }

    private function resolvePage(Request $request): int
    {
        $page = (int)$request->getQueryParam('page', 1);
        return max($page, 1);
    }

    private function normalizeDate(string $dateStr): string
    {
        $timestamp = strtotime($dateStr);
        if ($timestamp === false) {
            return date('Y-m-d H:i:s', 0);
        }
        return date('Y-m-d H:i:s', $timestamp);
    }
}
