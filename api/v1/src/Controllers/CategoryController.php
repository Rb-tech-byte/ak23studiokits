<?php
declare(strict_types=1);

namespace App\Api\V1\Controllers;

use App\Api\V1\Database\Database;
use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use PDO;

/**
 * Storefront Category & Subcategory Controller
 * Delivers optimized catalog taxonomy with active product counts.
 */
class CategoryController
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * GET /api/v1/categories
     * Returns all active categories, nested subcategories, and active product counts.
     */
    public function index(Request $request): Response
    {
        $stmt = $this->db->query("
            SELECT 
                c.id,
                c.name,
                c.slug,
                c.description,
                c.display_order,
                c.is_active,
                (SELECT COUNT(*) FROM products p 
                 WHERE p.category_id = c.id AND p.is_active = 1) as products_count
            FROM categories c
            WHERE c.is_active = 1
            ORDER BY c.display_order ASC, c.name ASC
        ");
        $categories = $stmt->fetchAll();

        // Fetch all active subcategories in one single query
        $subStmt = $this->db->query("
            SELECT 
                s.id,
                s.category_id,
                s.name,
                s.slug,
                s.description,
                s.display_order,
                s.is_active,
                (SELECT COUNT(*) FROM products p 
                 WHERE p.subcategory_id = s.id AND p.is_active = 1) as products_count
            FROM subcategories s
            WHERE s.is_active = 1
            ORDER BY s.display_order ASC, s.name ASC
        ");
        $allSubcategories = $subStmt->fetchAll();

        $subMap = [];
        foreach ($allSubcategories as $sub) {
            $catId = $sub['category_id'];
            $sub['products_count'] = (int)$sub['products_count'];
            $sub['display_order'] = (int)$sub['display_order'];
            $subMap[$catId][] = $sub;
        }

        $formatted = array_map(function (array $cat) use ($subMap): array {
            $cat['products_count'] = (int)$cat['products_count'];
            $cat['display_order'] = (int)$cat['display_order'];
            $cat['subcategories'] = $subMap[$cat['id']] ?? [];
            return $cat;
        }, $categories);

        return Response::json([
            'status'   => 'success',
            'metadata' => [
                'total_categories' => count($formatted),
            ],
            'data'     => $formatted,
        ]);
    }

    /**
     * GET /api/v1/categories/{id}
     * Returns single category by ID or slug with its subcategories and featured products.
     */
    public function show(Request $request): Response
    {
        $idOrSlug = $request->getAttribute('id') ?? $request->getQueryParam('id');
        if (empty($idOrSlug)) {
            return Response::error('missing_id', 'Category ID or slug is required.', 400);
        }

        $stmt = $this->db->prepare("
            SELECT 
                c.id, c.name, c.slug, c.description, c.display_order, c.is_active,
                (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.is_active = 1) as products_count
            FROM categories c
            WHERE (c.id = :id OR c.slug = :slug) AND c.is_active = 1
            LIMIT 1
        ");
        $stmt->execute([':id' => $idOrSlug, ':slug' => $idOrSlug]);
        $category = $stmt->fetch();

        if (!$category) {
            return Response::error('category_not_found', "Category '{$idOrSlug}' not found.", 404);
        }

        // Subcategories
        $subStmt = $this->db->prepare("
            SELECT s.id, s.category_id, s.name, s.slug, s.description, s.display_order
            FROM subcategories s
            WHERE s.category_id = :cat_id AND s.is_active = 1
            ORDER BY s.display_order ASC
        ");
        $subStmt->execute([':cat_id' => $category['id']]);
        $subcategories = $subStmt->fetchAll();

        // Top 8 featured products in category
        $prodStmt = $this->db->prepare("
            SELECT p.id, p.name, p.slug, p.price_usd, p.price_tzs, p.image_url, p.rating_average, p.sales_count
            FROM products p
            WHERE p.category_id = :cat_id AND p.is_active = 1
            ORDER BY p.is_featured DESC, p.sales_count DESC
            LIMIT 8
        ");
        $prodStmt->execute([':cat_id' => $category['id']]);
        $products = $prodStmt->fetchAll();

        $category['products_count'] = (int)$category['products_count'];
        $category['subcategories'] = $subcategories;
        $category['featured_products'] = array_map(function (array $p): array {
            $p['price_usd'] = (float)$p['price_usd'];
            $p['price_tzs'] = (float)$p['price_tzs'];
            $p['rating_average'] = (float)$p['rating_average'];
            $p['sales_count'] = (int)$p['sales_count'];
            return $p;
        }, $products);

        return Response::json([
            'status' => 'success',
            'data'   => $category,
        ]);
    }

    /**
     * POST /api/v1/categories
     * Create a new category entity.
     */
    public function create(Request $request): Response
    {
        $name = trim((string)($request->getBodyParam('name') ?? ''));
        $description = trim((string)($request->getBodyParam('description') ?? ''));
        $displayOrder = (int)($request->getBodyParam('display_order') ?? 0);
        $isActive = (int)($request->getBodyParam('is_active') ?? 1);

        if (empty($name)) {
            return Response::error('validation_error', 'Category name is required.', 422);
        }

        $baseSlug = $this->slugify($name);
        $slug = $baseSlug;
        $counter = 1;
        while (true) {
            $stmt = $this->db->prepare("SELECT id FROM categories WHERE slug = :slug LIMIT 1");
            $stmt->execute([':slug' => $slug]);
            if (!$stmt->fetch()) {
                break;
            }
            $counter++;
            $slug = "{$baseSlug}-{$counter}";
        }

        $id = 'cat_' . bin2hex(random_bytes(8));

        $stmt = $this->db->prepare("
            INSERT INTO categories (id, name, slug, description, display_order, is_active, created_at, updated_at)
            VALUES (:id, :name, :slug, :desc, :order, :active, NOW(), NOW())
        ");
        $stmt->execute([
            ':id'     => $id,
            ':name'   => $name,
            ':slug'   => $slug,
            ':desc'   => $description,
            ':order'  => $displayOrder,
            ':active' => $isActive,
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => 'Category created successfully.',
            'data'    => [
                'id'            => $id,
                'name'          => $name,
                'slug'          => $slug,
                'description'   => $description,
                'display_order' => $displayOrder,
                'is_active'     => (bool)$isActive,
            ]
        ], 201);
    }

    /**
     * PUT|PATCH /api/v1/categories/{id}
     * Update category attributes.
     */
    public function update(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (empty($id)) {
            return Response::error('missing_id', 'Category ID is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT * FROM categories WHERE id = :id OR slug = :slug LIMIT 1");
        $stmt->execute([':id' => $id, ':slug' => $id]);
        $existing = $stmt->fetch();
        if (!$existing) {
            return Response::error('not_found', "Category '{$id}' not found.", 404);
        }

        $fields = [];
        $params = [':id' => $existing['id']];

        if ($request->getBodyParam('name') !== null) {
            $fields[] = "name = :name";
            $params[':name'] = trim((string)$request->getBodyParam('name'));
        }
        if ($request->getBodyParam('slug') !== null) {
            $fields[] = "slug = :slug";
            $params[':slug'] = trim((string)$request->getBodyParam('slug'));
        }
        if ($request->getBodyParam('description') !== null) {
            $fields[] = "description = :description";
            $params[':description'] = trim((string)$request->getBodyParam('description'));
        }
        if ($request->getBodyParam('display_order') !== null) {
            $fields[] = "display_order = :display_order";
            $params[':display_order'] = (int)$request->getBodyParam('display_order');
        }
        if ($request->getBodyParam('is_active') !== null) {
            $fields[] = "is_active = :is_active";
            $params[':is_active'] = (int)$request->getBodyParam('is_active');
        }

        if (empty($fields)) {
            return Response::error('empty_payload', 'No fields provided to update.', 400);
        }

        $fields[] = "updated_at = NOW()";
        $sql = "UPDATE categories SET " . implode(", ", $fields) . " WHERE id = :id";
        $this->db->prepare($sql)->execute($params);

        $refreshed = $this->db->prepare("SELECT * FROM categories WHERE id = :id");
        $refreshed->execute([':id' => $existing['id']]);
        $updated = $refreshed->fetch();

        return Response::json([
            'status'  => 'success',
            'message' => 'Category updated successfully.',
            'data'    => $updated,
        ]);
    }

    /**
     * DELETE /api/v1/categories/{id}
     * Soft delete/deactivate category.
     */
    public function delete(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (empty($id)) {
            return Response::error('missing_id', 'Category ID is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT id, name FROM categories WHERE id = :id OR slug = :slug LIMIT 1");
        $stmt->execute([':id' => $id, ':slug' => $id]);
        $existing = $stmt->fetch();
        if (!$existing) {
            return Response::error('not_found', "Category '{$id}' not found.", 404);
        }

        $del = $this->db->prepare("UPDATE categories SET is_active = 0, updated_at = NOW() WHERE id = :id");
        $del->execute([':id' => $existing['id']]);

        return Response::json([
            'status'  => 'success',
            'message' => "Category '{$existing['name']}' deactivated successfully.",
            'data'    => ['id' => $existing['id']]
        ]);
    }

    /**
     * GET /api/v1/subcategories
     * Retrieve list of subcategories with optional category_id filter.
     */
    public function subcategories(Request $request): Response
    {
        $categoryId = $request->getQueryParam('category_id');
        $where = ["s.is_active = 1"];
        $params = [];

        if (!empty($categoryId)) {
            $where[] = "s.category_id = :cat_id";
            $params[':cat_id'] = $categoryId;
        }

        $whereSql = implode(" AND ", $where);
        $stmt = $this->db->prepare("
            SELECT s.*, c.name AS category_name, c.slug AS category_slug,
                   (SELECT COUNT(*) FROM products p WHERE p.subcategory_id = s.id AND p.is_active = 1) AS products_count
            FROM subcategories s
            JOIN categories c ON s.category_id = c.id
            WHERE {$whereSql}
            ORDER BY s.display_order ASC, s.name ASC
        ");
        $stmt->execute($params);
        $subs = $stmt->fetchAll();

        return Response::json([
            'status' => 'success',
            'data'   => array_map(function (array $s): array {
                $s['products_count'] = (int)$s['products_count'];
                $s['display_order'] = (int)$s['display_order'];
                $s['is_active'] = (bool)$s['is_active'];
                return $s;
            }, $subs),
        ]);
    }

    /**
     * POST /api/v1/subcategories
     * Create subcategory under parent category.
     */
    public function createSubcategory(Request $request): Response
    {
        $categoryId = trim((string)($request->getBodyParam('category_id') ?? ''));
        $name = trim((string)($request->getBodyParam('name') ?? ''));
        $description = trim((string)($request->getBodyParam('description') ?? ''));
        $displayOrder = (int)($request->getBodyParam('display_order') ?? 0);
        $isActive = (int)($request->getBodyParam('is_active') ?? 1);

        if (empty($categoryId) || empty($name)) {
            return Response::error('validation_error', 'Fields category_id and name are required.', 422);
        }

        $catCheck = $this->db->prepare("SELECT id FROM categories WHERE id = :id LIMIT 1");
        $catCheck->execute([':id' => $categoryId]);
        if (!$catCheck->fetch()) {
            return Response::error('not_found', "Parent category '{$categoryId}' not found.", 404);
        }

        $baseSlug = $this->slugify($name);
        $slug = $baseSlug;
        $counter = 1;
        while (true) {
            $stmt = $this->db->prepare("SELECT id FROM subcategories WHERE slug = :slug AND category_id = :cat_id LIMIT 1");
            $stmt->execute([':slug' => $slug, ':cat_id' => $categoryId]);
            if (!$stmt->fetch()) {
                break;
            }
            $counter++;
            $slug = "{$baseSlug}-{$counter}";
        }

        $id = 'sub_' . bin2hex(random_bytes(8));
        $stmt = $this->db->prepare("
            INSERT INTO subcategories (id, category_id, name, slug, description, display_order, is_active, created_at, updated_at)
            VALUES (:id, :cat_id, :name, :slug, :desc, :order, :active, NOW(), NOW())
        ");
        $stmt->execute([
            ':id'     => $id,
            ':cat_id' => $categoryId,
            ':name'   => $name,
            ':slug'   => $slug,
            ':desc'   => $description,
            ':order'  => $displayOrder,
            ':active' => $isActive,
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => 'Subcategory created successfully.',
            'data'    => [
                'id'            => $id,
                'category_id'   => $categoryId,
                'name'          => $name,
                'slug'          => $slug,
                'description'   => $description,
                'display_order' => $displayOrder,
                'is_active'     => (bool)$isActive,
            ]
        ], 201);
    }

    /**
     * PUT|PATCH /api/v1/subcategories/{id}
     * Update subcategory details.
     */
    public function updateSubcategory(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (empty($id)) {
            return Response::error('missing_id', 'Subcategory ID is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT * FROM subcategories WHERE id = :id OR slug = :slug LIMIT 1");
        $stmt->execute([':id' => $id, ':slug' => $id]);
        $existing = $stmt->fetch();
        if (!$existing) {
            return Response::error('not_found', "Subcategory '{$id}' not found.", 404);
        }

        $fields = [];
        $params = [':id' => $existing['id']];

        if ($request->getBodyParam('name') !== null) {
            $fields[] = "name = :name";
            $params[':name'] = trim((string)$request->getBodyParam('name'));
        }
        if ($request->getBodyParam('category_id') !== null) {
            $fields[] = "category_id = :category_id";
            $params[':category_id'] = trim((string)$request->getBodyParam('category_id'));
        }
        if ($request->getBodyParam('slug') !== null) {
            $fields[] = "slug = :slug";
            $params[':slug'] = trim((string)$request->getBodyParam('slug'));
        }
        if ($request->getBodyParam('description') !== null) {
            $fields[] = "description = :description";
            $params[':description'] = trim((string)$request->getBodyParam('description'));
        }
        if ($request->getBodyParam('display_order') !== null) {
            $fields[] = "display_order = :display_order";
            $params[':display_order'] = (int)$request->getBodyParam('display_order');
        }
        if ($request->getBodyParam('is_active') !== null) {
            $fields[] = "is_active = :is_active";
            $params[':is_active'] = (int)$request->getBodyParam('is_active');
        }

        if (empty($fields)) {
            return Response::error('empty_payload', 'No fields provided to update.', 400);
        }

        $fields[] = "updated_at = NOW()";
        $sql = "UPDATE subcategories SET " . implode(", ", $fields) . " WHERE id = :id";
        $this->db->prepare($sql)->execute($params);

        $refreshed = $this->db->prepare("SELECT * FROM subcategories WHERE id = :id");
        $refreshed->execute([':id' => $existing['id']]);
        $updated = $refreshed->fetch();

        return Response::json([
            'status'  => 'success',
            'message' => 'Subcategory updated successfully.',
            'data'    => $updated,
        ]);
    }

    /**
     * DELETE /api/v1/subcategories/{id}
     * Soft delete/deactivate subcategory.
     */
    public function deleteSubcategory(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (empty($id)) {
            return Response::error('missing_id', 'Subcategory ID is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT id, name FROM subcategories WHERE id = :id OR slug = :slug LIMIT 1");
        $stmt->execute([':id' => $id, ':slug' => $id]);
        $existing = $stmt->fetch();
        if (!$existing) {
            return Response::error('not_found', "Subcategory '{$id}' not found.", 404);
        }

        $del = $this->db->prepare("UPDATE subcategories SET is_active = 0, updated_at = NOW() WHERE id = :id");
        $del->execute([':id' => $existing['id']]);

        return Response::json([
            'status'  => 'success',
            'message' => "Subcategory '{$existing['name']}' deactivated successfully.",
            'data'    => ['id' => $existing['id']]
        ]);
    }

    private function slugify(string $text): string
    {
        $text = preg_replace('~[^\pL\d]+~u', '-', $text);
        $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text) ?: $text;
        $text = preg_replace('~[^-\w]+~', '', $text);
        $text = trim($text, '-');
        $text = preg_replace('~-+~', '-', $text);
        $text = strtolower($text);
        return empty($text) ? 'cat-' . bin2hex(random_bytes(3)) : $text;
    }
}
