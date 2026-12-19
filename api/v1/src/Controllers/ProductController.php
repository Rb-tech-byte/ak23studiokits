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
 * Product & Inventory CUD Controller
 * High-performance lifecycle management with atomic concurrency controls.
 */
class ProductController
{
    private PDO $db;
    private WebhookDispatcher $webhookDispatcher;

    public function __construct(?PDO $db = null, ?WebhookDispatcher $webhookDispatcher = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->webhookDispatcher = $webhookDispatcher ?? new WebhookDispatcher($this->db);
    }

    /**
     * POST /api/v1/products
     * Create a new product with automated slug generation and currency conversion.
     */
    public function create(Request $request): Response
    {
        $name = trim((string)($request->getBodyParam('name') ?? ''));
        $description = trim((string)($request->getBodyParam('description') ?? ''));
        $imageUrl = trim((string)($request->getBodyParam('image_url') ?? '/assets/products/default.webp'));
        $priceUsd = $request->getBodyParam('price_usd');
        $priceTzs = $request->getBodyParam('price_tzs');
        $stockQuantity = (int)($request->getBodyParam('stock_quantity') ?? 100);

        if (empty($name) || empty($description)) {
            return Response::error(
                'invalid_request',
                'Fields name and description are required.',
                422
            );
        }

        if ($priceUsd === null && $priceTzs === null) {
            return Response::error(
                'invalid_request',
                'Either price_usd or price_tzs must be specified.',
                400
            );
        }

        $exchangeRate = 2500.0;
        if (defined('EXCHANGE_RATE') && (float)EXCHANGE_RATE > 0) {
            $exchangeRate = (float)EXCHANGE_RATE;
        }

        if ($priceUsd !== null && $priceTzs === null) {
            $priceUsd = (float)$priceUsd;
            $priceTzs = round($priceUsd * $exchangeRate, 2);
        } elseif ($priceTzs !== null && $priceUsd === null) {
            $priceTzs = (float)$priceTzs;
            $priceUsd = round($priceTzs / $exchangeRate, 2);
        } else {
            $priceUsd = (float)$priceUsd;
            $priceTzs = (float)$priceTzs;
        }

        // Generate unique slug
        $baseSlug = $this->slugify($name);
        $slug = $baseSlug;
        $counter = 1;
        while (true) {
            $checkStmt = $this->db->prepare("SELECT id FROM products WHERE slug = :slug LIMIT 1");
            $checkStmt->execute([':slug' => $slug]);
            if (!$checkStmt->fetch()) {
                break;
            }
            $counter++;
            $slug = "{$baseSlug}-{$counter}";
        }

        $productId = 'prod_' . bin2hex(random_bytes(10));
        $categoryId = $request->getBodyParam('category_id');
        $subcategoryId = $request->getBodyParam('subcategory_id');
        $fullDescription = $request->getBodyParam('full_description');
        $audioPreviewUrl = $request->getBodyParam('audio_preview_url');
        $fileUrl = $request->getBodyParam('file_url');
        $fileFormat = $request->getBodyParam('file_format');
        $fileSizeMb = $request->getBodyParam('file_size_mb');
        $isFeatured = (int)($request->getBodyParam('is_featured') ?? 0);
        $isActive = (int)($request->getBodyParam('is_active') ?? 1);

        $stmt = $this->db->prepare("
            INSERT INTO products (
                id, name, slug, category_id, subcategory_id,
                price_usd, price_tzs, description, full_description,
                image_url, audio_preview_url, file_url, file_format,
                file_size_mb, stock_quantity, is_featured, is_active,
                created_at, updated_at
            ) VALUES (
                :id, :name, :slug, :cat_id, :subcat_id,
                :price_usd, :price_tzs, :desc, :full_desc,
                :img_url, :audio_url, :file_url, :file_format,
                :file_size, :stock_qty, :is_featured, :is_active,
                NOW(), NOW()
            )
        ");

        $stmt->execute([
            ':id'          => $productId,
            ':name'        => $name,
            ':slug'        => $slug,
            ':cat_id'      => $categoryId,
            ':subcat_id'   => $subcategoryId,
            ':price_usd'   => $priceUsd,
            ':price_tzs'   => $priceTzs,
            ':desc'        => $description,
            ':full_desc'   => $fullDescription,
            ':img_url'     => $imageUrl,
            ':audio_url'   => $audioPreviewUrl,
            ':file_url'    => $fileUrl,
            ':file_format' => $fileFormat,
            ':file_size'   => $fileSizeMb,
            ':stock_qty'   => $stockQuantity,
            ':is_featured' => $isFeatured,
            ':is_active'   => $isActive,
        ]);

        // Link category junction if applicable
        if (!empty($categoryId)) {
            try {
                $catStmt = $this->db->prepare("
                    INSERT IGNORE INTO product_categories (product_id, category_id) 
                    VALUES (:pid, :cid)
                ");
                $catStmt->execute([':pid' => $productId, ':cid' => $categoryId]);
            } catch (Throwable $e) {
                // Ignore junction duplicate or missing category gracefully
            }
        }

        // Trigger Webhook Event
        $this->webhookDispatcher->dispatch('product.created', [
            'product_id' => $productId,
            'name'       => $name,
            'slug'       => $slug,
            'price_usd'  => $priceUsd,
            'price_tzs'  => $priceTzs,
            'stock'      => $stockQuantity,
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => 'Product created successfully.',
            'data'    => [
                'id'             => $productId,
                'name'           => $name,
                'slug'           => $slug,
                'price_usd'      => $priceUsd,
                'price_tzs'      => $priceTzs,
                'stock_quantity' => $stockQuantity,
                'is_active'      => (bool)$isActive,
            ]
        ], 201);
    }

    /**
     * PUT|PATCH /api/v1/products/{id}
     * Update product details, pricing, stock, and media assets.
     */
    public function update(Request $request): Response
    {
        $id = $request->getAttribute('route_params')['id'] ?? null;
        if (!$id) {
            return Response::error('invalid_request', 'Missing product id in route.', 400);
        }

        $checkStmt = $this->db->prepare("SELECT * FROM products WHERE id = :id LIMIT 1");
        $checkStmt->execute([':id' => $id]);
        $existing = $checkStmt->fetch();

        if (!$existing) {
            return Response::error('product_not_found', "Product {$id} not found.", 404);
        }

        $allowedFields = [
            'name', 'slug', 'category_id', 'subcategory_id', 'price_usd', 'price_tzs',
            'description', 'full_description', 'image_url', 'audio_preview_url',
            'file_url', 'file_format', 'file_size_mb', 'stock_quantity', 'is_featured',
            'is_active', 'banner_text'
        ];

        $updateFields = [];
        $params = [':id' => $id];

        foreach ($allowedFields as $field) {
            $val = $request->getBodyParam($field);
            if ($val !== null) {
                $updateFields[] = "{$field} = :{$field}";
                $params[":{$field}"] = $val;
            }
        }

        // Auto-recalculate corresponding currency if only one is updated
        if (isset($params[':price_usd']) && !isset($params[':price_tzs'])) {
            $exchangeRate = defined('EXCHANGE_RATE') ? (float)EXCHANGE_RATE : 2500.0;
            $updateFields[] = "price_tzs = :calc_tzs";
            $params[':calc_tzs'] = round(((float)$params[':price_usd']) * $exchangeRate, 2);
        } elseif (isset($params[':price_tzs']) && !isset($params[':price_usd'])) {
            $exchangeRate = defined('EXCHANGE_RATE') ? (float)EXCHANGE_RATE : 2500.0;
            $updateFields[] = "price_usd = :calc_usd";
            $params[':calc_usd'] = round(((float)$params[':price_tzs']) / $exchangeRate, 2);
        }

        if (empty($updateFields)) {
            return Response::error('invalid_request', 'No updatable fields provided.', 400);
        }

        $updateFields[] = "updated_at = NOW()";
        $sql = "UPDATE products SET " . implode(", ", $updateFields) . " WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $this->webhookDispatcher->dispatch('product.updated', [
            'product_id' => $id,
            'updated_fields' => array_keys($params),
        ]);

        $refreshed = $this->db->prepare("SELECT * FROM products WHERE id = :id LIMIT 1");
        $refreshed->execute([':id' => $id]);
        $updatedProd = $refreshed->fetch();
        if ($updatedProd) {
            $updatedProd['price_usd'] = (float)$updatedProd['price_usd'];
            $updatedProd['price_tzs'] = (float)$updatedProd['price_tzs'];
            $updatedProd['stock_quantity'] = (int)$updatedProd['stock_quantity'];
        }

        return Response::json([
            'status'  => 'success',
            'message' => 'Product updated successfully.',
            'data'    => $updatedProd ?: ['id' => $id]
        ]);
    }

    /**
     * POST /api/v1/inventory/adjust
     * Atomic stock mutation with concurrent locking mechanism (FOR UPDATE).
     */
    public function adjustStock(Request $request): Response
    {
        $productId = $request->getBodyParam('product_id');
        $adjustment = $request->getBodyParam('adjustment');
        $reason = $request->getBodyParam('reason') ?? 'manual_adjustment';

        if (empty($productId) || $adjustment === null || !is_numeric($adjustment)) {
            return Response::error(
                'invalid_request',
                'Fields product_id and integer adjustment are required.',
                400
            );
        }

        $adjustment = (int)$adjustment;

        try {
            $this->db->beginTransaction();

            // Lock row for update
            $lockStmt = $this->db->prepare("
                SELECT id, name, stock_quantity 
                FROM products 
                WHERE id = :id 
                FOR UPDATE
            ");
            $lockStmt->execute([':id' => $productId]);
            $product = $lockStmt->fetch();

            if (!$product) {
                $this->db->rollBack();
                return Response::error('product_not_found', "Product {$productId} not found.", 404);
            }

            $currentStock = (int)$product['stock_quantity'];
            $newStock = $currentStock + $adjustment;

            if ($newStock < 0) {
                $this->db->rollBack();
                return Response::error(
                    'insufficient_inventory',
                    "Stock cannot be adjusted below zero. Current stock: {$currentStock}, requested adjustment: {$adjustment}.",
                    409,
                    ['current_stock' => $currentStock, 'requested_adjustment' => $adjustment]
                );
            }

            $upd = $this->db->prepare("
                UPDATE products 
                SET stock_quantity = :stock, updated_at = NOW() 
                WHERE id = :id
            ");
            $upd->execute([':stock' => $newStock, ':id' => $productId]);

            $this->db->commit();

            // Webhook event triggers
            $this->webhookDispatcher->dispatch('inventory.updated', [
                'product_id'     => $productId,
                'product_name'   => $product['name'],
                'previous_stock' => $currentStock,
                'adjustment'     => $adjustment,
                'new_stock'      => $newStock,
                'reason'         => $reason,
            ]);

            if ($newStock <= 5) {
                $this->webhookDispatcher->dispatch('inventory.low_stock', [
                    'product_id'   => $productId,
                    'product_name' => $product['name'],
                    'stock'        => $newStock,
                ]);
            }

            return Response::json([
                'status'  => 'success',
                'message' => 'Inventory adjusted successfully.',
                'data'    => [
                    'product_id'     => $productId,
                    'previous_stock' => $currentStock,
                    'adjustment'     => $adjustment,
                    'new_stock'      => $newStock,
                    'stock_quantity' => $newStock,
                    'reason'         => $reason,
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
     * DELETE /api/v1/products/{id}
     * Deactivate / soft-delete product.
     */
    public function delete(Request $request): Response
    {
        $id = $request->getAttribute('route_params')['id'] ?? null;
        if (!$id) {
            return Response::error('invalid_request', 'Missing product id in route.', 400);
        }

        $checkStmt = $this->db->prepare("SELECT id, name, is_active FROM products WHERE id = :id LIMIT 1");
        $checkStmt->execute([':id' => $id]);
        $product = $checkStmt->fetch();

        if (!$product) {
            return Response::error('product_not_found', "Product {$id} not found.", 404);
        }

        $stmt = $this->db->prepare("UPDATE products SET is_active = 0, updated_at = NOW() WHERE id = :id");
        $stmt->execute([':id' => $id]);

        $this->webhookDispatcher->dispatch('product.deactivated', [
            'product_id'   => $id,
            'product_name' => $product['name'],
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => "Product '{$product['name']}' deactivated successfully.",
            'data'    => [
                'id'        => $id,
                'is_active' => 0,
            ]
        ]);
    }

    /**
     * GET /api/v1/products
     * Storefront product catalog with multi-dimensional filtering, pagination, and sorting.
     */
    public function index(Request $request): Response
    {
        $limit = min(100, max(1, (int)$request->getQueryParam('limit', 20)));
        if ($request->getQueryParam('offset') !== null) {
            $offset = max(0, (int)$request->getQueryParam('offset'));
            $page = (int)floor($offset / $limit) + 1;
        } else {
            $page = max(1, (int)$request->getQueryParam('page', 1));
            $offset = ($page - 1) * $limit;
        }

        $conditions = ["p.is_active = 1"];
        $params = [];

        // Category filter (supports UUID or slug)
        $category = $request->getQueryParam('category');
        if (!empty($category)) {
            $conditions[] = "(p.category_id = :cat_id OR p.category_id IN (SELECT c.id FROM categories c WHERE c.id = :cat_id2 OR c.slug = :cat_slug))";
            $params[':cat_id'] = $category;
            $params[':cat_id2'] = $category;
            $params[':cat_slug'] = $category;
        }

        // Subcategory filter
        $subcategory = $request->getQueryParam('subcategory');
        if (!empty($subcategory)) {
            $conditions[] = "(p.subcategory_id = :sub_id OR p.subcategory_id IN (SELECT s.id FROM subcategories s WHERE s.id = :sub_id2 OR s.slug = :sub_slug))";
            $params[':sub_id'] = $subcategory;
            $params[':sub_id2'] = $subcategory;
            $params[':sub_slug'] = $subcategory;
        }

        // Featured flag
        if ($request->getQueryParam('featured') === '1' || $request->getQueryParam('featured') === 'true') {
            $conditions[] = "p.is_featured = 1";
        }

        // Price range
        $minPrice = $request->getQueryParam('min_price');
        if ($minPrice !== null && is_numeric($minPrice)) {
            $conditions[] = "p.price_usd >= :min_price";
            $params[':min_price'] = (float)$minPrice;
        }
        $maxPrice = $request->getQueryParam('max_price');
        if ($maxPrice !== null && is_numeric($maxPrice)) {
            $conditions[] = "p.price_usd <= :max_price";
            $params[':max_price'] = (float)$maxPrice;
        }

        // Keyword search
        $search = $request->getQueryParam('search') ?? $request->getQueryParam('q');
        if (!empty($search)) {
            $conditions[] = "(p.name LIKE :search_term OR p.description LIKE :search_term2)";
            $params[':search_term'] = '%' . trim((string)$search) . '%';
            $params[':search_term2'] = '%' . trim((string)$search) . '%';
        }

        $whereSql = "WHERE " . implode(" AND ", $conditions);

        // Count total
        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM products p {$whereSql}");
        $countStmt->execute($params);
        $totalRecords = (int)$countStmt->fetchColumn();

        // Sorting
        $sortBy = match ($request->getQueryParam('sort')) {
            'price_asc'   => "p.price_usd ASC",
            'price_desc'  => "p.price_usd DESC",
            'rating'      => "p.rating_average DESC, p.reviews_count DESC",
            'popular'     => "p.sales_count DESC, p.views_count DESC",
            'name_asc'    => "p.name ASC",
            default       => "p.is_featured DESC, p.created_at DESC",
        };

        $sql = "
            SELECT 
                p.id,
                p.name,
                p.slug,
                p.description,
                p.price_usd,
                p.price_tzs,
                p.image_url,
                p.rating_average,
                p.rating_count,
                p.reviews_count,
                p.sales_count,
                p.stock_quantity,
                p.is_featured,
                p.is_active,
                p.audio_preview_url,
                p.created_at,
                (SELECT c.name FROM categories c WHERE c.id = p.category_id LIMIT 1) as category_names,
                (SELECT oi.discount_price_usd FROM offer_items oi JOIN offers o ON oi.offer_id = o.id WHERE oi.product_id = p.id AND (o.ends_at IS NULL OR o.ends_at >= NOW()) LIMIT 1) as offer_price_usd,
                (SELECT o.badge_label FROM offer_items oi JOIN offers o ON oi.offer_id = o.id WHERE oi.product_id = p.id AND (o.ends_at IS NULL OR o.ends_at >= NOW()) LIMIT 1) as offer_badge
            FROM products p
            {$whereSql}
            ORDER BY {$sortBy}
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $products = $stmt->fetchAll();

        $formatted = array_map(function (array $p): array {
            $p['price_usd'] = (float)$p['price_usd'];
            $p['price_tzs'] = (float)$p['price_tzs'];
            $p['stock_quantity'] = (int)$p['stock_quantity'];
            $p['rating_average'] = (float)$p['rating_average'];
            $p['rating_count'] = (int)$p['rating_count'];
            $p['reviews_count'] = (int)$p['reviews_count'];
            $p['sales_count'] = (int)$p['sales_count'];
            $p['is_featured'] = (bool)$p['is_featured'];
            $p['is_on_offer'] = !empty($p['offer_price_usd']);
            if (!empty($p['offer_price_usd'])) {
                $p['offer_price_usd'] = (float)$p['offer_price_usd'];
            }
            return $p;
        }, $products);

        $totalPages = $totalRecords > 0 ? (int)ceil($totalRecords / $limit) : 1;

        return Response::json([
            'status'   => 'success',
            'metadata' => [
                'current_page'  => $page,
                'limit'         => $limit,
                'total_records' => $totalRecords,
                'total_pages'   => $totalPages,
                'has_more'      => $page < $totalPages,
            ],
            'data'     => $formatted,
        ]);
    }

    /**
     * GET /api/v1/products/{id}
     * Storefront single product detail with gallery, categories, active promotions, and rating stats.
     */
    public function show(Request $request): Response
    {
        $idOrSlug = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (empty($idOrSlug)) {
            return Response::error('missing_id', 'Product ID or slug is required.', 400);
        }

        $stmt = $this->db->prepare("
            SELECT 
                p.*,
                p.category_id as category_ids_csv,
                (SELECT c.name FROM categories c WHERE c.id = p.category_id LIMIT 1) as category_names_csv,
                (SELECT o.id FROM offers o JOIN offer_items oi ON o.id = oi.offer_id WHERE oi.product_id = p.id AND (o.ends_at IS NULL OR o.ends_at >= NOW()) LIMIT 1) as offer_id,
                (SELECT o.name FROM offers o JOIN offer_items oi ON o.id = oi.offer_id WHERE oi.product_id = p.id AND (o.ends_at IS NULL OR o.ends_at >= NOW()) LIMIT 1) as offer_name,
                (SELECT o.badge_label FROM offers o JOIN offer_items oi ON o.id = oi.offer_id WHERE oi.product_id = p.id AND (o.ends_at IS NULL OR o.ends_at >= NOW()) LIMIT 1) as offer_badge,
                (SELECT oi.discount_price_usd FROM offer_items oi JOIN offers o ON o.id = oi.offer_id WHERE oi.product_id = p.id AND (o.ends_at IS NULL OR o.ends_at >= NOW()) LIMIT 1) as discount_price_usd,
                (SELECT oi.discount_price_tzs FROM offer_items oi JOIN offers o ON o.id = oi.offer_id WHERE oi.product_id = p.id AND (o.ends_at IS NULL OR o.ends_at >= NOW()) LIMIT 1) as discount_price_tzs
            FROM products p
            WHERE (p.id = :id OR p.slug = :slug) AND p.is_active = 1
            LIMIT 1
        ");
        $stmt->execute([':id' => $idOrSlug, ':slug' => $idOrSlug]);
        $product = $stmt->fetch();

        if (!$product) {
            return Response::error('product_not_found', "Product '{$idOrSlug}' not found.", 404);
        }

        // Increment views count optimistically
        $this->db->prepare("UPDATE products SET views_count = views_count + 1 WHERE id = :id")->execute([':id' => $product['id']]);

        // Fetch gallery images
        $galleryStmt = $this->db->prepare("SELECT image_url FROM product_images WHERE product_id = :id ORDER BY sort_order ASC");
        $galleryStmt->execute([':id' => $product['id']]);
        $gallery = $galleryStmt->fetchAll(PDO::FETCH_COLUMN);

        if (empty($gallery) && !empty($product['image_url'])) {
            $gallery = [$product['image_url']];
        }

        // Related products in same category
        $related = [];
        if (!empty($product['category_id'])) {
            $relStmt = $this->db->prepare("
                SELECT DISTINCT p.id, p.name, p.slug, p.price_usd, p.price_tzs, p.image_url, p.rating_average
                FROM products p
                WHERE p.category_id = :cat_id AND p.id != :cur_id AND p.is_active = 1
                LIMIT 4
            ");
            $relStmt->execute([':cat_id' => $product['category_id'], ':cur_id' => $product['id']]);
            $related = $relStmt->fetchAll();
        }

        $product['price_usd'] = (float)$product['price_usd'];
        $product['price_tzs'] = (float)$product['price_tzs'];
        $product['stock_quantity'] = (int)$product['stock_quantity'];
        $product['rating_average'] = (float)$product['rating_average'];
        $product['rating_count'] = (int)$product['rating_count'];
        $product['reviews_count'] = (int)$product['reviews_count'];
        $product['sales_count'] = (int)$product['sales_count'];
        $product['gallery'] = $gallery;
        $product['is_on_offer'] = !empty($product['discount_price_usd']);
        $product['related_products'] = array_map(function (array $r): array {
            $r['price_usd'] = (float)$r['price_usd'];
            $r['price_tzs'] = (float)$r['price_tzs'];
            $r['rating_average'] = (float)$r['rating_average'];
            return $r;
        }, $related);

        return Response::json([
            'status' => 'success',
            'data'   => $product,
        ]);
    }

    /**
     * GET /api/v1/products/search
     * Real-time search with instant autocomplete and matching highlights.
     */
    public function search(Request $request): Response
    {
        $query = trim((string)($request->getQueryParam('q') ?? $request->getQueryParam('query') ?? ''));
        $limit = min(100, max(1, (int)$request->getQueryParam('limit', 8)));

        if (empty($query)) {
            // No query: return top products by popularity
            $stmt = $this->db->prepare("
                SELECT p.id, p.name, p.slug, p.price_usd, p.price_tzs, p.image_url,
                       p.rating_average, c.name AS category_name
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.is_active = 1
                ORDER BY p.sales_count DESC, p.is_featured DESC
                LIMIT :limit
            ");
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $top = $stmt->fetchAll();
            $formatted = array_map(function (array $p): array {
                $p['price_usd']      = (float)$p['price_usd'];
                $p['price_tzs']      = (float)$p['price_tzs'];
                $p['rating_average'] = (float)$p['rating_average'];
                return $p;
            }, $top);
            return Response::success($formatted);
        }

        $stmt = $this->db->prepare("
            SELECT p.id, p.name, p.slug, p.price_usd, p.price_tzs, p.image_url,
                   p.rating_average, c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE p.is_active = 1 AND (
                p.name LIKE :term 
                OR p.description LIKE :term2 
                OR c.name LIKE :term3 
                OR p.slug LIKE :term4
            )
            ORDER BY 
                CASE 
                    WHEN p.name LIKE :starts THEN 1 
                    WHEN p.name LIKE :term5 THEN 2 
                    ELSE 3 
                END,
                p.sales_count DESC, p.is_featured DESC
            LIMIT :limit
        ");
        $stmt->bindValue(':term',   '%' . $query . '%');
        $stmt->bindValue(':term2',  '%' . $query . '%');
        $stmt->bindValue(':term3',  '%' . $query . '%');
        $stmt->bindValue(':term4',  '%' . $query . '%');
        $stmt->bindValue(':term5',  '%' . $query . '%');
        $stmt->bindValue(':starts', $query . '%');
        $stmt->bindValue(':limit',  $limit, PDO::PARAM_INT);
        $stmt->execute();
        $results = $stmt->fetchAll();

        $formatted = array_map(function (array $p): array {
            $p['price_usd']      = (float)$p['price_usd'];
            $p['price_tzs']      = (float)$p['price_tzs'];
            $p['rating_average'] = (float)$p['rating_average'];
            return $p;
        }, $results);

        return Response::success($formatted);
    }

    private function slugify(string $text): string
    {
        $text = preg_replace('~[^\pL\d]+~u', '-', $text);
        $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text) ?: $text;
        $text = preg_replace('~[^-\w]+~', '', $text);
        $text = trim($text, '-');
        $text = preg_replace('~-+~', '-', $text);
        $text = strtolower($text);
        return empty($text) ? 'item-' . bin2hex(random_bytes(3)) : $text;
    }
}
