<?php
declare(strict_types=1);

/**
 * AK23 Studio Kits - Root API Gateway & Automatic v1 Proxy
 */

// If a subpath was requested (e.g., /api/products, /api/categories, /api/reviews)
// transparently delegate to v1 front controller so both /api/... and /api/v1/... work seamlessly!
$uri = $_SERVER['REQUEST_URI'] ?? '';
$path = parse_url($uri, PHP_URL_PATH) ?? '';
$subPath = preg_replace('#^.*?/api/#', '', $path);
$subPath = ltrim((string)$subPath, '/');

if (!empty($subPath) && $subPath !== 'index.php') {
    $_GET['request'] = $subPath;
    require __DIR__ . '/v1/index.php';
    exit;
}

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$proto = ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')) ? 'https' : 'http';
$siteUrl = defined('SITE_URL') && !empty(SITE_URL) ? rtrim(SITE_URL, '/') : ($proto . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');

echo json_encode([
    'name'          => 'AK23 Studio Kits Enterprise API Gateway',
    'status'        => 'operational',
    'active_version'=> 'v1',
    'documentation' => "{$siteUrl}{$basePath}/v1/docs/",
    'spec'          => "{$siteUrl}{$basePath}/v1/docs/openapi.json",
    'clusters'      => [
        'v1' => [
            'base_url' => "{$siteUrl}{$basePath}/v1",
            'health'   => "{$siteUrl}{$basePath}/v1/health",
            'oauth'    => "{$siteUrl}{$basePath}/v1/oauth/token",
        ]
    ]
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
