<?php
declare(strict_types=1);

/**
 * AK23 Studio Kits - Mic Test Status Toggle Endpoint
 * Used by /dashboard/mic-test/index.php and external admin tools
 */

header('Content-Type: application/json; charset=UTF-8');

// Load central configuration and database
require_once __DIR__ . '/../config.php';

// Enable CORS if requested from frontend origin
if (function_exists('setCorsHeaders')) {
    setCorsHeaders();
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'status'  => 'error',
        'message' => 'Method Not Allowed. POST is required.'
    ]);
    exit;
}

// Ensure session is started for admin verification
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

// Verify authorization: admin session OR Authorization Bearer token
$isAuthorized = false;

if (!empty($_SESSION['admin_logged_in'])) {
    $isAuthorized = true;
} elseif (!empty($_SESSION['user_role']) && in_array(strtolower((string)$_SESSION['user_role']), ['admin', 'super_admin', 'superadmin'], true)) {
    $isAuthorized = true;
}

// Fallback: check JWT Bearer token if provided in header
if (!$isAuthorized) {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!empty($authHeader) && preg_match('/^Bearer\s+(.+)$/i', trim($authHeader), $matches)) {
        try {
            if (class_exists(\App\Api\V1\Security\JwtManager::class) && class_exists(\Firebase\JWT\JWT::class)) {
                $decoded = \Firebase\JWT\JWT::decode($matches[1], new \Firebase\JWT\Key(\App\Api\V1\Security\JwtManager::getSecret(), 'HS256'));
                $claims = (array)$decoded;
                $role = strtolower((string)($claims['role'] ?? ''));
                if (in_array($role, ['admin', 'super_admin', 'superadmin'], true) || in_array('products:write', (array)($claims['scopes'] ?? []), true) || in_array('*', (array)($claims['scopes'] ?? []), true)) {
                    $isAuthorized = true;
                }
            }
        } catch (\Throwable $e) {
            // Invalid JWT
        }
    }
}

if (!$isAuthorized) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'status'  => 'error',
        'message' => 'Unauthorized. Administrator authentication required.'
    ]);
    exit;
}

// Parse request payload (supports JSON body and form-urlencoded)
$rawInput = file_get_contents('php://input');
$data = [];
if (!empty($rawInput)) {
    $decoded = json_decode($rawInput, true);
    if (is_array($decoded)) {
        $data = $decoded;
    }
}
if (empty($data)) {
    $data = $_POST;
}

$id = trim((string)($data['id'] ?? ''));
$isActive = isset($data['mic_test_active']) ? (int)$data['mic_test_active'] : (isset($data['active']) ? (int)$data['active'] : 0);

if ($id === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'status'  => 'error',
        'message' => 'Product ID is required.'
    ]);
    exit;
}

try {
    if (!isset($pdo) || !$pdo) {
        throw new \RuntimeException('Database connection is not available.');
    }

    $stmt = $pdo->prepare("UPDATE products SET mic_test_active = ? WHERE id = ?");
    $stmt->execute([$isActive, $id]);

    if (class_exists('CacheService') && method_exists('CacheService', 'clear')) {
        \CacheService::clear();
    }

    echo json_encode([
        'success'         => true,
        'status'          => 'success',
        'message'         => 'Microphone test status updated successfully.',
        'id'              => $id,
        'mic_test_active' => $isActive
    ]);
    exit;
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'status'  => 'error',
        'message' => 'Database error: ' . $e->getMessage()
    ]);
    exit;
}
