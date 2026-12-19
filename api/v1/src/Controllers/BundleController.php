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
 * Bundle Kit CUD Controller
 * Manages compound product packages, variant items, and child junction relationships.
 */
class BundleController
{
    private PDO $db;
    private WebhookDispatcher $webhookDispatcher;

    public function __construct(?PDO $db = null, ?WebhookDispatcher $webhookDispatcher = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->webhookDispatcher = $webhookDispatcher ?? new WebhookDispatcher($this->db);
    }

    /**
     * GET /api/v1/bundles
     * Filterable, searchable, and paginated listing of bundles with included product details.
     */
    public function index(Request $request): Response
    {
        $page = max(1, (int)$request->getQueryParam('page', 1));
        $perPage = min(50, max(1, (int)($request->getQueryParam('per_page') ?? $request->getQueryParam('limit') ?? 12)));
        $offset = ($page - 1) * $perPage;
        $category = trim((string)$request->getQueryParam('category', ''));
        $search = trim((string)$request->getQueryParam('search', ''));
        $inStock = $request->getQueryParam('in_stock');
        $isActive = $request->getQueryParam('is_active');
        $sortBy = (string)$request->getQueryParam('sort_by', 'created_at');
        $sortOrder = strtoupper((string)$request->getQueryParam('sort_order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

        $allowedSorts = ['created_at', 'bundle_price', 'bundle_price_tzs', 'discount_percentage', 'name'];
        if (!in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'created_at';
        }

        $where = ["b.is_active = 1"];
        $params = [];

        if ($isActive !== null && $isActive !== '') {
            $where[0] = "b.is_active = " . (int)$isActive;
        }

        if ($inStock !== null && $inStock !== '') {
            $where[] = "b.in_stock = " . (int)$inStock;
        }

        if ($category !== '') {
            $where[] = "b.category = :category";
            $params[':category'] = $category;
        }

        if ($search !== '') {
            $where[] = "(b.name LIKE :search OR b.description LIKE :search2)";
            $params[':search'] = "%{$search}%";
            $params[':search2'] = "%{$search}%";
        }

        $whereSql = implode(" AND ", $where);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM bundles b WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "
            SELECT 
                b.id, b.name, b.slug, b.description, b.long_description, b.image_url, b.video_url,
                b.original_price, b.original_price_tzs, b.bundle_price, b.bundle_price_tzs,
                b.discount_percentage, b.category, b.is_active, b.in_stock, b.created_at, b.updated_at
            FROM bundles b
            WHERE {$whereSql}
            ORDER BY b.{$sortBy} {$sortOrder}
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $bundles = $stmt->fetchAll();

        // Fetch products for all bundles in result
        $bundleIds = array_column($bundles, 'id');
        $productsByBundle = [];
        if (!empty($bundleIds)) {
            $inClause = implode(',', array_fill(0, count($bundleIds), '?'));
            $bpStmt = $this->db->prepare("
                SELECT bp.bundle_id, p.id, p.name, p.slug, p.price_usd, p.price_tzs, p.image_url, p.rating_average
                FROM bundle_products bp
                JOIN products p ON bp.product_id = p.id
                WHERE bp.bundle_id IN ({$inClause})
            ");
            $bpStmt->execute($bundleIds);
            while ($row = $bpStmt->fetch()) {
                $bId = $row['bundle_id'];
                unset($row['bundle_id']);
                $row['price_usd'] = (float)$row['price_usd'];
                $row['price_tzs'] = (float)$row['price_tzs'];
                $row['rating_average'] = (float)$row['rating_average'];
                $productsByBundle[$bId][] = $row;
            }
        }

        $formatted = array_map(function (array $b) use ($productsByBundle): array {
            $b['original_price'] = (float)$b['original_price'];
            $b['original_price_tzs'] = (float)$b['original_price_tzs'];
            $b['bundle_price'] = (float)$b['bundle_price'];
            $b['bundle_price_tzs'] = (float)$b['bundle_price_tzs'];
            $b['discount_percentage'] = (int)$b['discount_percentage'];
            $b['is_active'] = (bool)$b['is_active'];
            $b['in_stock'] = (bool)$b['in_stock'];
            $b['products'] = $productsByBundle[$b['id']] ?? [];
            $b['items_count'] = count($b['products']);
            return $b;
        }, $bundles);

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
     * GET /api/v1/bundles/{id}
     * Retrieve single bundle details with child products and features.
     */
    public function show(Request $request): Response
    {
        $idOrSlug = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (empty($idOrSlug)) {
            return Response::error('missing_id', 'Bundle ID or slug is required.', 400);
        }

        $stmt = $this->db->prepare("
            SELECT * FROM bundles 
            WHERE (id = :id OR slug = :slug) 
            LIMIT 1
        ");
        $stmt->execute([':id' => $idOrSlug, ':slug' => $idOrSlug]);
        $bundle = $stmt->fetch();

        if (!$bundle) {
            return Response::error('bundle_not_found', "Bundle '{$idOrSlug}' not found.", 404);
        }

        // Fetch child products
        $pStmt = $this->db->prepare("
            SELECT p.*
            FROM bundle_products bp
            JOIN products p ON bp.product_id = p.id
            WHERE bp.bundle_id = :bid
            ORDER BY p.name ASC
        ");
        $pStmt->execute([':bid' => $bundle['id']]);
        $products = $pStmt->fetchAll();

        $bundle['original_price'] = (float)$bundle['original_price'];
        $bundle['original_price_tzs'] = (float)$bundle['original_price_tzs'];
        $bundle['bundle_price'] = (float)$bundle['bundle_price'];
        $bundle['bundle_price_tzs'] = (float)$bundle['bundle_price_tzs'];
        $bundle['discount_percentage'] = (int)$bundle['discount_percentage'];
        $bundle['is_active'] = (bool)$bundle['is_active'];
        $bundle['in_stock'] = (bool)$bundle['in_stock'];
        $bundle['products'] = array_map(function (array $p): array {
            $p['price_usd'] = (float)$p['price_usd'];
            $p['price_tzs'] = (float)$p['price_tzs'];
            $p['rating_average'] = (float)$p['rating_average'];
            return $p;
        }, $products);
        $bundle['items_count'] = count($bundle['products']);

        return Response::json([
            'status' => 'success',
            'data'   => $bundle,
        ]);
    }

    /**
     * POST /api/v1/bundles
     * Create bundle entity and insert linked product IDs into bundle_products.
     */
    public function create(Request $request): Response
    {
        $name = trim((string)($request->getBodyParam('name') ?? $request->getBodyParam('title') ?? ''));
        $description = trim((string)($request->getBodyParam('description') ?? ''));
        $imageUrl = trim((string)($request->getBodyParam('image_url') ?? '/assets/bundles/default.webp'));
        $bundlePrice = $request->getBodyParam('bundle_price');
        $productIds = $request->getBodyParam('product_ids');

        if (empty($name) || empty($description) || $bundlePrice === null) {
            return Response::error(
                'invalid_request',
                'Fields name/title, description, and bundle_price are required.',
                422
            );
        }

        if (empty($productIds) || !is_array($productIds)) {
            return Response::error(
                'invalid_request',
                'Field product_ids must be a non-empty array of child product IDs.',
                400
            );
        }

        $bundlePrice = (float)$bundlePrice;
        $exchangeRate = defined('EXCHANGE_RATE') && (float)EXCHANGE_RATE > 0 ? (float)EXCHANGE_RATE : 2500.0;
        $bundlePriceTzs = (float)($request->getBodyParam('bundle_price_tzs') ?? round($bundlePrice * $exchangeRate, 2));

        // Generate unique slug
        $baseSlug = $this->slugify($name);
        $slug = $baseSlug;
        $counter = 1;
        while (true) {
            $stmt = $this->db->prepare("SELECT id FROM bundles WHERE slug = :slug LIMIT 1");
            $stmt->execute([':slug' => $slug]);
            if (!$stmt->fetch()) {
                break;
            }
            $counter++;
            $slug = "{$baseSlug}-{$counter}";
        }

        // Calculate original price sum from products
        $inPlaceholders = implode(',', array_fill(0, count($productIds), '?'));
        $pStmt = $this->db->prepare("SELECT SUM(price_usd) as sum_usd, SUM(price_tzs) as sum_tzs FROM products WHERE id IN ({$inPlaceholders})");
        $pStmt->execute($productIds);
        $sums = $pStmt->fetch();

        $originalPrice = (float)($request->getBodyParam('original_price') ?? ($sums['sum_usd'] ?? $bundlePrice * 1.3));
        $originalPriceTzs = (float)($request->getBodyParam('original_price_tzs') ?? ($sums['sum_tzs'] ?? round($originalPrice * $exchangeRate, 2)));

        $discountPercentage = (int)($request->getBodyParam('discount_percentage') ?? 
            ($originalPrice > $bundlePrice ? round((($originalPrice - $bundlePrice) / $originalPrice) * 100) : 0)
        );

        $bundleId = 'bnd_' . bin2hex(random_bytes(10));
        $category = (string)($request->getBodyParam('category') ?? 'production-kits');
        $longDescription = $request->getBodyParam('long_description') ?? $description;
        $videoUrl = $request->getBodyParam('video_url');

        try {
            $this->db->beginTransaction();

            $bStmt = $this->db->prepare("
                INSERT INTO bundles (
                    id, name, slug, description, long_description, image_url, video_url,
                    original_price, original_price_tzs, bundle_price, bundle_price_tzs,
                    discount_percentage, category, is_active, in_stock, created_at, updated_at
                ) VALUES (
                    :id, :name, :slug, :desc, :long_desc, :img, :vid,
                    :orig_price, :orig_tzs, :price, :price_tzs,
                    :discount, :cat, 1, 1, NOW(), NOW()
                )
            ");

            $bStmt->execute([
                ':id'         => $bundleId,
                ':name'       => $name,
                ':slug'       => $slug,
                ':desc'       => $description,
                ':long_desc'  => $longDescription,
                ':img'        => $imageUrl,
                ':vid'        => $videoUrl,
                ':orig_price' => $originalPrice,
                ':orig_tzs'   => $originalPriceTzs,
                ':price'      => $bundlePrice,
                ':price_tzs'  => $bundlePriceTzs,
                ':discount'   => $discountPercentage,
                ':cat'        => $category,
            ]);

            // Insert child junction entries
            $bpInsert = $this->db->prepare("INSERT INTO bundle_products (bundle_id, product_id) VALUES (:bid, :pid)");
            foreach ($productIds as $pid) {
                $bpInsert->execute([':bid' => $bundleId, ':pid' => $pid]);
            }

            $this->db->commit();

            $this->webhookDispatcher->dispatch('bundle.created', [
                'bundle_id'    => $bundleId,
                'name'         => $name,
                'bundle_price' => $bundlePrice,
                'items_count'  => count($productIds),
            ]);

            return Response::json([
                'status'  => 'success',
                'message' => 'Bundle created successfully.',
                'data'    => [
                    'id'                  => $bundleId,
                    'name'                => $name,
                    'slug'                => $slug,
                    'bundle_price'        => $bundlePrice,
                    'bundle_price_tzs'    => $bundlePriceTzs,
                    'discount_percentage' => $discountPercentage,
                    'product_ids'         => $productIds,
                ]
            ], 201);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return Response::error('database_error', $e->getMessage(), 500);
        }
    }

    /**
     * PUT|PATCH /api/v1/bundles/{id}
     * Update bundle details and sync junction entries in bundle_products.
     */
    public function update(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (!$id) {
            return Response::error('invalid_request', 'Missing bundle id in route.', 400);
        }

        $checkStmt = $this->db->prepare("SELECT * FROM bundles WHERE id = :id LIMIT 1");
        $checkStmt->execute([':id' => $id]);
        $existing = $checkStmt->fetch();

        if (!$existing) {
            return Response::error('bundle_not_found', "Bundle {$id} not found.", 404);
        }

        $allowedFields = [
            'name', 'slug', 'description', 'long_description', 'image_url', 'video_url',
            'original_price', 'original_price_tzs', 'bundle_price', 'bundle_price_tzs',
            'discount_percentage', 'category', 'is_active', 'in_stock'
        ];

        $updateFields = [];
        $params = [':id' => $id];

        // Support title as alias for name
        if ($request->getBodyParam('title') !== null && $request->getBodyParam('name') === null) {
            $updateFields[] = "name = :name";
            $params[':name'] = trim((string)$request->getBodyParam('title'));
        }

        foreach ($allowedFields as $field) {
            $val = $request->getBodyParam($field);
            if ($val !== null) {
                $updateFields[] = "{$field} = :{$field}";
                $params[":{$field}"] = $val;
            }
        }

        $productIds = $request->getBodyParam('product_ids');

        try {
            $this->db->beginTransaction();

            if (!empty($updateFields)) {
                $updateFields[] = "updated_at = NOW()";
                $sql = "UPDATE bundles SET " . implode(", ", $updateFields) . " WHERE id = :id";
                $stmt = $this->db->prepare($sql);
                $stmt->execute($params);
            }

            // Sync junction if product_ids is passed
            if (is_array($productIds)) {
                $delStmt = $this->db->prepare("DELETE FROM bundle_products WHERE bundle_id = :bid");
                $delStmt->execute([':bid' => $id]);

                $insStmt = $this->db->prepare("INSERT INTO bundle_products (bundle_id, product_id) VALUES (:bid, :pid)");
                foreach ($productIds as $pid) {
                    $insStmt->execute([':bid' => $id, ':pid' => $pid]);
                }
            }

            $this->db->commit();

            $refreshed = $this->db->prepare("SELECT * FROM bundles WHERE id = :id LIMIT 1");
            $refreshed->execute([':id' => $id]);
            $updatedBundle = $refreshed->fetch();
            if ($updatedBundle) {
                $updatedBundle['bundle_price'] = (float)$updatedBundle['bundle_price'];
                $updatedBundle['original_price'] = (float)$updatedBundle['original_price'];
            }

            return Response::json([
                'status'  => 'success',
                'message' => 'Bundle updated successfully.',
                'data'    => $updatedBundle ?: ['id' => $id]
            ]);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return Response::error('database_error', $e->getMessage(), 500);
        }
    }

    /**
     * DELETE /api/v1/bundles/{id}
     * Deactivate or drop bundle.
     */
    public function delete(Request $request): Response
    {
        $id = $request->getAttribute('route_params')['id'] ?? null;
        if (!$id) {
            return Response::error('invalid_request', 'Missing bundle id in route.', 400);
        }

        $checkStmt = $this->db->prepare("SELECT id, name FROM bundles WHERE id = :id LIMIT 1");
        $checkStmt->execute([':id' => $id]);
        $existing = $checkStmt->fetch();

        if (!$existing) {
            return Response::error('bundle_not_found', "Bundle {$id} not found.", 404);
        }

        try {
            $this->db->beginTransaction();

            // Delete junction entries safely
            $delJunc = $this->db->prepare("DELETE FROM bundle_products WHERE bundle_id = :bid");
            $delJunc->execute([':bid' => $id]);

            // Soft-delete bundle
            $delBnd = $this->db->prepare("UPDATE bundles SET is_active = 0, in_stock = 0, updated_at = NOW() WHERE id = :id");
            $delBnd->execute([':id' => $id]);

            $this->db->commit();

            return Response::json([
                'status'  => 'success',
                'message' => "Bundle {$id} deleted successfully.",
                'data'    => ['id' => $id]
            ]);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return Response::error('database_error', $e->getMessage(), 500);
        }
    }

    private function slugify(string $text): string
    {
        $text = preg_replace('~[^\pL\d]+~u', '-', $text);
        $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text) ?: $text;
        $text = preg_replace('~[^-\w]+~', '', $text);
        $text = trim($text, '-');
        $text = preg_replace('~-+~', '-', $text);
        $text = strtolower($text);
        return empty($text) ? 'bundle-' . bin2hex(random_bytes(3)) : $text;
    }
}
