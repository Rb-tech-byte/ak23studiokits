<?php
declare(strict_types=1);

namespace App\Api\V1\Controllers;

use App\Api\V1\Database\Database;
use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use PDO;
use Throwable;

/**
 * Microphone Testing & Sound Engine Controller
 * Serves microphone audition catalog, comparisons, frequency specs, and audio tests.
 */
class MicTestController
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    private function detectBrand(string $name, string $desc = ''): string
    {
        $knownBrands = ['Shure', 'Rode', 'RØDE', 'Audio-Technica', 'Audio Technica', 'Neumann', 'TAKSTAR', 'Behringer', 'DJI', 'AKG', 'Sony', 'Sennheiser', 'Focusrite', 'M-Audio'];
        $text = $name . ' ' . $desc;
        foreach ($knownBrands as $b) {
            if (stripos($text, $b) !== false) {
                if ($b === 'RØDE' || $b === 'Rode') return 'Rode';
                if ($b === 'Audio Technica' || $b === 'Audio-Technica') return 'Audio-Technica';
                return $b;
            }
        }
        return 'AK23';
    }

    private function detectType(string $name, string $desc = ''): string
    {
        $text = strtolower($name . ' ' . $desc);
        if (str_contains($text, 'dynamic')) return 'Dynamic';
        if (str_contains($text, 'condenser')) return 'Condenser';
        if (str_contains($text, 'ribbon')) return 'Ribbon';
        if (str_contains($text, 'usb') || str_contains($text, 'digital')) return 'USB';
        if (str_contains($text, 'wireless') || str_contains($text, 'lavalier')) return 'Wireless';
        return 'Condenser';
    }

    /**
     * GET /api/v1/mic-test/mics
     * Filterable list of microphones active in the mic test engine.
     */
    public function index(Request $request): Response
    {
        $search = trim((string)$request->getQueryParam('search', ''));
        $brandParam = trim((string)($request->getQueryParam('brand') ?? ''));
        $typeParam = trim((string)($request->getQueryParam('mic_type') ?? ''));
        $minPrice = $request->getQueryParam('min_price');
        $maxPrice = $request->getQueryParam('max_price');
        $sortBy = (string)$request->getQueryParam('sort_by', 'created_at');
        $sortOrder = strtoupper((string)$request->getQueryParam('sort_order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        $page = max(1, (int)$request->getQueryParam('page', 1));
        $perPage = min(50, max(1, (int)$request->getQueryParam('per_page', 12)));
        $offset = ($page - 1) * $perPage;

        $where = [
            "p.mic_test_active = 1",
            "p.is_active = 1",
            "(p.category_id = 'microphones' OR p.id IN (SELECT pc.product_id FROM product_categories pc JOIN categories c ON c.id = pc.category_id WHERE c.slug = 'microphones'))"
        ];
        $params = [];

        if ($search !== '') {
            $where[] = '(p.name LIKE ? OR p.description LIKE ?)';
            $searchTerm = '%' . $search . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        if ($brandParam !== '') {
            $brands = array_filter(array_map('trim', explode(',', $brandParam)));
            if (!empty($brands)) {
                $brandClauses = [];
                foreach ($brands as $b) {
                    $brandClauses[] = '(p.name LIKE ? OR p.description LIKE ?)';
                    $bWildcard = '%' . $b . '%';
                    $params[] = $bWildcard;
                    $params[] = $bWildcard;
                }
                $where[] = '(' . implode(' OR ', $brandClauses) . ')';
            }
        }

        if ($typeParam !== '') {
            $types = array_filter(array_map('trim', explode(',', $typeParam)));
            if (!empty($types)) {
                $typeClauses = [];
                foreach ($types as $t) {
                    $typeClauses[] = '(p.name LIKE ? OR p.description LIKE ?)';
                    $tWildcard = '%' . $t . '%';
                    $params[] = $tWildcard;
                    $params[] = $tWildcard;
                }
                $where[] = '(' . implode(' OR ', $typeClauses) . ')';
            }
        }

        if ($minPrice !== null && is_numeric($minPrice)) {
            $where[] = 'p.price_usd >= ?';
            $params[] = (float)$minPrice;
        }

        if ($maxPrice !== null && is_numeric($maxPrice)) {
            $where[] = 'p.price_usd <= ?';
            $params[] = (float)$maxPrice;
        }

        $whereClause = implode(' AND ', $where);

        $allowedSort = ['created_at' => 'p.created_at', 'price' => 'p.price_usd', 'name' => 'p.name'];
        $sortCol = $allowedSort[$sortBy] ?? 'p.created_at';

        // Count total
        $countStmt = $this->db->prepare("
            SELECT COUNT(DISTINCT p.id) AS total
            FROM products p
            WHERE $whereClause
        ");
        $countStmt->execute($params);
        $total = (int)($countStmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

        // Query microphones
        $stmt = $this->db->prepare("
            SELECT DISTINCT p.id, p.name, p.slug,
                   p.price_usd AS price, p.price_tzs, p.is_featured AS featured, p.is_active AS status,
                   p.image_url AS image, p.description, p.created_at, p.buy_url, p.mic_test_active
            FROM products p
            WHERE $whereClause
            ORDER BY $sortCol $sortOrder
            LIMIT $perPage OFFSET $offset
        ");
        $stmt->execute($params);
        $mics = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $siteUrl = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';
        foreach ($mics as &$mic) {
            $mic['price'] = (float)$mic['price'];
            $mic['featured'] = (bool)$mic['featured'];
            $mic['status'] = $mic['status'] ? 'active' : 'inactive';
            $mic['brand'] = $this->detectBrand((string)$mic['name'], (string)($mic['description'] ?? ''));
            $mic['mic_type'] = $this->detectType((string)$mic['name'], (string)($mic['description'] ?? ''));
            if (!empty($mic['image']) && !str_starts_with($mic['image'], 'http')) {
                $mic['image'] = $siteUrl . '/' . ltrim($mic['image'], '/');
            }
        }

        $totalPages = $perPage > 0 ? (int)ceil($total / $perPage) : 1;
        if ($totalPages < 1) $totalPages = 1;

        return Response::success($mics, [
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages
        ]);
    }

    /**
     * GET /api/v1/mic-test/mics/{id}
     * Single microphone details with audio test clips.
     */
    public function show(Request $request): Response
    {
        $identifier = $request->getAttribute('id') ?? $request->getQueryParam('id');
        if (empty($identifier)) {
            return Response::error('invalid_request', 'Microphone identifier or slug required.', 400);
        }

        $stmt = $this->db->prepare("
            SELECT DISTINCT p.id, p.name, p.slug,
                   p.price_usd AS price, p.price_tzs, p.description AS full_description, p.description,
                   p.image_url AS thumbnail, p.image_url AS image, p.is_active AS status, p.is_featured AS featured, p.buy_url, p.mic_test_active
            FROM products p
            LEFT JOIN categories c ON (c.id = p.category_id OR c.slug = p.category_id)
            LEFT JOIN product_categories pc ON pc.product_id = p.id
            LEFT JOIN categories c2 ON c2.id = pc.category_id
            WHERE p.is_active = 1
              AND (p.id = ? OR p.slug = ?)
            LIMIT 1
        ");
        $stmt->execute([$identifier, $identifier]);
        $mic = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$mic) {
            return Response::error('not_found', 'Microphone not found.', 404);
        }

        $mic['price'] = (float)$mic['price'];
        $mic['featured'] = (bool)$mic['featured'];
        $mic['status'] = $mic['status'] ? 'active' : 'inactive';
        $mic['brand'] = $this->detectBrand((string)$mic['name'], (string)($mic['description'] ?? ''));
        $mic['mic_type'] = $this->detectType((string)$mic['name'], (string)($mic['description'] ?? ''));

        $siteUrl = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';
        if (!empty($mic['thumbnail']) && !str_starts_with($mic['thumbnail'], 'http')) {
            $mic['thumbnail'] = $siteUrl . '/' . ltrim($mic['thumbnail'], '/');
        }
        if (!empty($mic['image']) && !str_starts_with($mic['image'], 'http')) {
            $mic['image'] = $siteUrl . '/' . ltrim($mic['image'], '/');
        }

        // Fetch audio tests
        $audioStmt = $this->db->prepare("SELECT * FROM mic_audio_tests WHERE mic_id = ? AND audio_file IS NOT NULL AND audio_file != '' ORDER BY test_type");
        $audioStmt->execute([$mic['id']]);
        $tests = $audioStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($tests as &$test) {
            if (!empty($test['audio_file']) && !str_starts_with($test['audio_file'], 'http')) {
                $test['audio_file'] = $siteUrl . '/' . ltrim($test['audio_file'], '/');
            }
        }
        $mic['audio_tests'] = $tests;

        // Fetch media
        $mediaStmt = $this->db->prepare("SELECT * FROM mic_test_media WHERE mic_id = ? ORDER BY sort_order ASC");
        $mediaStmt->execute([$mic['id']]);
        $media = $mediaStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($media as &$m) {
            if (!empty($m['file_path']) && !str_starts_with($m['file_path'], 'http')) {
                $m['file_path'] = $siteUrl . '/' . ltrim($m['file_path'], '/');
            }
        }
        $mic['media'] = $media;

        return Response::success($mic);
    }

    /**
     * GET /api/v1/mic-test/stats
     * Dashboard statistics for microphone engine.
     */
    public function stats(Request $request): Response
    {
        $stmt = $this->db->query("
            SELECT COUNT(DISTINCT p.id) as count 
            FROM products p
            WHERE p.mic_test_active = 1
              AND p.is_active = 1
              AND (p.category_id = 'microphones' OR p.id IN (SELECT pc.product_id FROM product_categories pc JOIN categories c ON c.id = pc.category_id WHERE c.slug = 'microphones'))
        ");
        $totalMics = (int)($stmt->fetch()['count'] ?? 0);

        $testStmt = $this->db->query("SELECT COUNT(*) as count FROM mic_audio_tests WHERE audio_file IS NOT NULL AND audio_file != ''");
        $totalAudioTests = (int)($testStmt->fetch()['count'] ?? 0);

        $recentStmt = $this->db->query("
            SELECT DISTINCT p.id, p.name, p.slug,
                   p.price_usd AS price, p.is_active AS status, p.image_url AS thumbnail, p.created_at, p.description
            FROM products p
            WHERE p.mic_test_active = 1
              AND p.is_active = 1
              AND (p.category_id = 'microphones' OR p.id IN (SELECT pc.product_id FROM product_categories pc JOIN categories c ON c.id = pc.category_id WHERE c.slug = 'microphones'))
            ORDER BY p.created_at DESC
            LIMIT 5
        ");
        $recent = $recentStmt->fetchAll(PDO::FETCH_ASSOC);

        $siteUrl = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';
        foreach ($recent as &$r) {
            $r['price'] = (float)$r['price'];
            $r['brand'] = $this->detectBrand((string)$r['name'], (string)($r['description'] ?? ''));
            $r['mic_type'] = $this->detectType((string)$r['name'], (string)($r['description'] ?? ''));
            if (!empty($r['thumbnail']) && !str_starts_with($r['thumbnail'], 'http')) {
                $r['thumbnail'] = $siteUrl . '/' . ltrim($r['thumbnail'], '/');
            }
        }

        return Response::success([
            'total_mics' => $totalMics,
            'total_brands' => 5,
            'total_audio_tests' => $totalAudioTests,
            'recent_mics' => $recent
        ]);
    }

    /**
     * GET /api/v1/mic-test/compare
     * Side-by-side comparison of microphones and their test clips.
     */
    public function compare(Request $request): Response
    {
        $idsParam = (string)($request->getQueryParam('ids') ?? '');
        $mic1Slug = (string)($request->getQueryParam('mic1') ?? '');
        $mic2Slug = (string)($request->getQueryParam('mic2') ?? '');

        $mics = [];
        if (!empty($idsParam)) {
            $ids = array_filter(array_map('trim', explode(',', $idsParam)));
            if (empty($ids)) {
                return Response::error('invalid_request', 'No valid IDs provided for comparison.', 400);
            }
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $this->db->prepare("
                SELECT DISTINCT p.id, p.name, p.slug,
                       p.price_usd AS price, p.price_tzs, p.description AS full_description, p.description,
                       p.image_url AS image, p.image_url AS thumbnail, p.is_active AS status, p.is_featured AS featured, p.buy_url
                FROM products p
                WHERE p.is_active = 1
                  AND p.id IN ($placeholders)
            ");
            $stmt->execute(array_values($ids));
            $mics = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($mic1Slug || $mic2Slug) {
            $slugs = array_filter([$mic1Slug, $mic2Slug]);
            $placeholders = implode(',', array_fill(0, count($slugs), '?'));
            $stmt = $this->db->prepare("
                SELECT DISTINCT p.id, p.name, p.slug,
                       p.price_usd AS price, p.price_tzs, p.description AS full_description, p.description,
                       p.image_url AS image, p.image_url AS thumbnail, p.is_active AS status, p.is_featured AS featured, p.buy_url
                FROM products p
                WHERE p.is_active = 1
                  AND p.slug IN ($placeholders)
            ");
            $stmt->execute(array_values($slugs));
            $mics = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            return Response::error('invalid_request', 'Specify comma-separated ?ids= or ?mic1=&mic2= slugs.', 400);
        }

        $siteUrl = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';
        foreach ($mics as &$mic) {
            $mic['price'] = (float)$mic['price'];
            $mic['featured'] = (bool)$mic['featured'];
            $mic['status'] = $mic['status'] ? 'active' : 'inactive';
            $mic['brand'] = $this->detectBrand((string)$mic['name'], (string)($mic['description'] ?? ''));
            $mic['mic_type'] = $this->detectType((string)$mic['name'], (string)($mic['description'] ?? ''));
            if (!empty($mic['image']) && !str_starts_with($mic['image'], 'http')) {
                $mic['image'] = $siteUrl . '/' . ltrim($mic['image'], '/');
                $mic['thumbnail'] = $mic['image'];
            }

            $audioStmt = $this->db->prepare("SELECT * FROM mic_audio_tests WHERE mic_id = ? AND audio_file IS NOT NULL AND audio_file != '' ORDER BY test_type");
            $audioStmt->execute([$mic['id']]);
            $tests = $audioStmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($tests as &$test) {
                if (!empty($test['audio_file']) && !str_starts_with($test['audio_file'], 'http')) {
                    $test['audio_file'] = $siteUrl . '/' . ltrim($test['audio_file'], '/');
                }
            }
            $mic['audio_tests'] = $tests;
        }

        return Response::success($mics);
    }

    /**
     * GET /api/v1/mic-test/test-types
     * Available audio test types with labels.
     */
    public function testTypes(Request $request): Response
    {
        $stmt = $this->db->query("SELECT DISTINCT test_type FROM mic_audio_tests WHERE audio_file IS NOT NULL AND audio_file != '' ORDER BY test_type");
        $types = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $result = [];
        foreach ($types as $type) {
            $result[] = [
                'key' => $type,
                'label' => ucwords(str_replace('_', ' ', (string)$type))
            ];
        }

        return Response::success($result);
    }

    /**
     * GET /api/v1/mic-test/brands
     * Returns dynamic list of brands with count of available microphones.
     */
    public function brands(Request $request): Response
    {
        $stmt = $this->db->query("
            SELECT DISTINCT p.name, p.description
            FROM products p
            WHERE p.mic_test_active = 1
              AND p.is_active = 1
              AND (p.category_id = 'microphones' OR p.id IN (SELECT pc.product_id FROM product_categories pc JOIN categories c ON c.id = pc.category_id WHERE c.slug = 'microphones'))
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $brandCounts = [];
        foreach ($rows as $r) {
            $b = $this->detectBrand((string)$r['name'], (string)($r['description'] ?? ''));
            $brandCounts[$b] = ($brandCounts[$b] ?? 0) + 1;
        }

        $result = [];
        foreach ($brandCounts as $name => $count) {
            $result[] = [
                'name' => $name,
                'mic_count' => $count
            ];
        }

        // Sort by count desc
        usort($result, fn($a, $b) => $b['mic_count'] <=> $a['mic_count']);

        return Response::success($result);
    }

    /**
     * GET /api/v1/mic-test/types
     * Returns dynamic list of mic types with counts.
     */
    public function types(Request $request): Response
    {
        $stmt = $this->db->query("
            SELECT DISTINCT p.name, p.description
            FROM products p
            WHERE p.mic_test_active = 1
              AND p.is_active = 1
              AND (p.category_id = 'microphones' OR p.id IN (SELECT pc.product_id FROM product_categories pc JOIN categories c ON c.id = pc.category_id WHERE c.slug = 'microphones'))
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $typeCounts = [];
        foreach ($rows as $r) {
            $t = $this->detectType((string)$r['name'], (string)($r['description'] ?? ''));
            $typeCounts[$t] = ($typeCounts[$t] ?? 0) + 1;
        }

        $result = [];
        foreach ($typeCounts as $name => $count) {
            $result[] = [
                'name' => $name,
                'mic_count' => $count
            ];
        }

        usort($result, fn($a, $b) => $b['mic_count'] <=> $a['mic_count']);

        return Response::success($result);
    }

    /**
     * POST /api/v1/mic-test/audio
     * Register a new audio test track for a microphone.
     */
    public function createAudioTest(Request $request): Response
    {
        $micId = trim((string)($request->getBodyParam('mic_id') ?? ''));
        $testType = trim((string)($request->getBodyParam('test_type') ?? 'vocal'));
        $audioFile = trim((string)($request->getBodyParam('audio_file') ?? ''));
        $duration = (float)($request->getBodyParam('duration') ?? 0);
        $waveformJson = $request->getBodyParam('waveform_json') ?? $request->getBodyParam('waveform_data');

        if (empty($micId) || empty($audioFile)) {
            return Response::error('validation_error', 'Fields mic_id and audio_file are required.', 422);
        }

        // Verify mic exists
        $pCheck = $this->db->prepare("SELECT id FROM products WHERE id = ? LIMIT 1");
        $pCheck->execute([$micId]);
        if (!$pCheck->fetch()) {
            return Response::error('not_found', "Microphone product '{$micId}' not found.", 404);
        }

        if (is_array($waveformJson)) {
            $waveformJson = json_encode($waveformJson);
        }

        $stmt = $this->db->prepare("
            INSERT INTO mic_audio_tests (mic_id, test_type, audio_file, duration, waveform_json, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$micId, $testType, $audioFile, $duration, $waveformJson]);
        $id = (int)$this->db->lastInsertId();

        return Response::json([
            'status'  => 'success',
            'message' => 'Audio test track created successfully.',
            'data'    => [
                'id'         => $id,
                'mic_id'     => $micId,
                'test_type'  => $testType,
                'audio_file' => $audioFile,
                'duration'   => $duration,
            ]
        ], 201);
    }

    /**
     * PUT|PATCH /api/v1/mic-test/audio/{id}
     * Update an existing audio test track.
     */
    public function updateAudioTest(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (empty($id)) {
            return Response::error('missing_id', 'Audio test ID is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT * FROM mic_audio_tests WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$existing) {
            return Response::error('not_found', "Audio test '{$id}' not found.", 404);
        }

        $fields = [];
        $params = [];

        if ($request->getBodyParam('test_type') !== null) {
            $fields[] = "test_type = ?";
            $params[] = trim((string)$request->getBodyParam('test_type'));
        }
        if ($request->getBodyParam('audio_file') !== null) {
            $fields[] = "audio_file = ?";
            $params[] = trim((string)$request->getBodyParam('audio_file'));
        }
        if ($request->getBodyParam('duration') !== null) {
            $fields[] = "duration = ?";
            $params[] = (float)$request->getBodyParam('duration');
        }
        if ($request->getBodyParam('waveform_json') !== null || $request->getBodyParam('waveform_data') !== null) {
            $w = $request->getBodyParam('waveform_json') ?? $request->getBodyParam('waveform_data');
            $fields[] = "waveform_json = ?";
            $params[] = is_array($w) ? json_encode($w) : (string)$w;
        }

        if (empty($fields)) {
            return Response::error('empty_payload', 'No fields provided to update.', 400);
        }

        $params[] = $id;
        $sql = "UPDATE mic_audio_tests SET " . implode(", ", $fields) . " WHERE id = ?";
        $this->db->prepare($sql)->execute($params);

        $refreshed = $this->db->prepare("SELECT * FROM mic_audio_tests WHERE id = ?");
        $refreshed->execute([$id]);
        $updated = $refreshed->fetch(PDO::FETCH_ASSOC);

        return Response::json([
            'status'  => 'success',
            'message' => 'Audio test track updated successfully.',
            'data'    => $updated,
        ]);
    }

    /**
     * DELETE /api/v1/mic-test/audio/{id}
     * Delete an audio test track.
     */
    public function deleteAudioTest(Request $request): Response
    {
        $id = $request->getAttribute('id') ?? $request->getAttribute('route_params')['id'] ?? $request->getQueryParam('id');
        if (empty($id)) {
            return Response::error('missing_id', 'Audio test ID is required.', 400);
        }

        $stmt = $this->db->prepare("SELECT * FROM mic_audio_tests WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$existing) {
            return Response::error('not_found', "Audio test '{$id}' not found.", 404);
        }

        $del = $this->db->prepare("DELETE FROM mic_audio_tests WHERE id = ?");
        $del->execute([$id]);

        return Response::json([
            'status'  => 'success',
            'message' => "Audio test track #{$id} deleted successfully.",
            'data'    => ['id' => $id]
        ]);
    }

    /**
     * POST /api/v1/mic-test/toggle-status
     * Admin toggle mic_test_active flag on a product.
     */
    public function toggleStatus(Request $request): Response
    {
        $id = trim((string)$request->getBodyParam('id', ''));
        $isActive = (int)$request->getBodyParam('mic_test_active', 0);

        if ($id === '') {
            return Response::error('invalid_request', 'Product ID is required.', 400);
        }

        $stmt = $this->db->prepare("UPDATE products SET mic_test_active = ? WHERE id = ?");
        $stmt->execute([$isActive, $id]);

        return Response::success(['message' => 'Status updated successfully', 'mic_test_active' => $isActive]);
    }
}
