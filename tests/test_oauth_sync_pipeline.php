<?php
declare(strict_types=1);

/**
 * End-to-End Automated Test Suite for OAuth2 Asymmetric Handshake & Data Sync Core
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../api/config.php';

use App\Api\V1\Controllers\DataSyncController;
use App\Api\V1\Controllers\OAuthTokenController;
use App\Api\V1\Http\Request;
use App\Api\V1\Middleware\JwtAuthMiddleware;
use App\Api\V1\Router;
use Firebase\JWT\JWT;

echo "=================================================================" . PHP_EOL;
echo "  AK23 STUDIO KITS: OAUTH2 + JWT BLOCKCHAIN-READY TEST SUITE    " . PHP_EOL;
echo "=================================================================" . PHP_EOL . PHP_EOL;

$passed = 0;
$failed = 0;

function assertTest(string $name, bool $condition, string $details = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [\033[32mPASS\033[0m] {$name}" . PHP_EOL;
    } else {
        $failed++;
        echo "  [\033[31mFAIL\033[0m] {$name} - {$details}" . PHP_EOL;
    }
}

// Setup Router
$router = new Router();
$router->get('/health', function () {
    return \App\Api\V1\Http\Response::json(['status' => 'healthy']);
});
$router->post('/oauth/token', [OAuthTokenController::class, 'token']);
$router->get(
    '/sync/products',
    [DataSyncController::class, 'syncProducts'],
    [new JwtAuthMiddleware(['products:sync'])]
);
$router->get(
    '/sync/orders',
    [DataSyncController::class, 'syncOrders'],
    [new JwtAuthMiddleware(['orders:sync'])]
);

// Load test client RSA private key
$clientId = 'ak23_cc_gateway_prod';
$privateKeyFile = __DIR__ . '/../storage/keys/' . $clientId . '_private.pem';

if (!file_exists($privateKeyFile)) {
    echo "ERROR: Private key not found at {$privateKeyFile}. Please run seed_api_client.php first." . PHP_EOL;
    exit(1);
}

$privateKey = file_get_contents($privateKeyFile);
$privKeyResource = openssl_pkey_get_private($privateKey);

// --- TEST 1: Valid Asymmetric RSA Handshake -> 200 OK & JWT Issued ---
$timestamp = time();
$canonicalMessage = "{$clientId}|{$timestamp}";
openssl_sign($canonicalMessage, $binarySig, $privKeyResource, OPENSSL_ALGO_SHA256);
$validSignature = base64_encode($binarySig);

$req1 = new Request(
    'POST',
    '/oauth/token',
    [
        'X-Client-ID' => $clientId,
        'X-Timestamp' => (string)$timestamp,
        'X-Signature' => $validSignature,
    ]
);

$res1 = $router->dispatch($req1);
$body1 = json_decode($res1->getBody(), true);

assertTest(
    "Test 1: Valid Asymmetric Handshake returns HTTP 200",
    $res1->getStatusCode() === 200,
    "Expected 200, got {$res1->getStatusCode()}"
);
assertTest(
    "Test 1: Response contains valid access_token and 3600s expiration",
    !empty($body1['access_token']) && ($body1['expires_in'] ?? 0) === 3600 && ($body1['token_type'] ?? '') === 'Bearer',
    "Body: " . $res1->getBody()
);

$validJwt = $body1['access_token'] ?? '';

// --- TEST 2: Forged / Invalid RSA Signature -> 401 Unauthorized ---
$req2 = new Request(
    'POST',
    '/oauth/token',
    [
        'X-Client-ID' => $clientId,
        'X-Timestamp' => (string)$timestamp,
        'X-Signature' => base64_encode("forged_signature_bytes_that_fail_verification"),
    ]
);

$res2 = $router->dispatch($req2);
assertTest(
    "Test 2: Forged RSA Signature returns HTTP 401 Unauthorized",
    $res2->getStatusCode() === 401,
    "Expected 401, got {$res2->getStatusCode()}"
);

// --- TEST 3: Expired Timestamp (Anti-Replay Protection) -> 401 Unauthorized ---
$oldTimestamp = time() - 600; // 10 minutes ago
$oldMessage = "{$clientId}|{$oldTimestamp}";
openssl_sign($oldMessage, $oldBinarySig, $privKeyResource, OPENSSL_ALGO_SHA256);
$oldSignature = base64_encode($oldBinarySig);

$req3 = new Request(
    'POST',
    '/oauth/token',
    [
        'X-Client-ID' => $clientId,
        'X-Timestamp' => (string)$oldTimestamp,
        'X-Signature' => $oldSignature,
    ]
);

$res3 = $router->dispatch($req3);
assertTest(
    "Test 3: Expired Timestamp (>300s drift) returns HTTP 401 Anti-Replay",
    $res3->getStatusCode() === 401,
    "Expected 401, got {$res3->getStatusCode()}"
);

// --- TEST 4: Unknown Client ID -> 401 Unauthorized ---
$req4 = new Request(
    'POST',
    '/oauth/token',
    [
        'X-Client-ID' => 'non_existent_client_id_404',
        'X-Timestamp' => (string)$timestamp,
        'X-Signature' => $validSignature,
    ]
);

$res4 = $router->dispatch($req4);
assertTest(
    "Test 4: Non-existent Client ID returns HTTP 401",
    $res4->getStatusCode() === 401,
    "Expected 401, got {$res4->getStatusCode()}"
);

// --- TEST 5: In-Memory JWT Validation on /sync/products -> 200 OK & Metadata ---
$req5 = new Request(
    'GET',
    '/sync/products?limit=10&page=1',
    [
        'Authorization' => "Bearer {$validJwt}"
    ],
    ['limit' => '10', 'page' => '1']
);

$res5 = $router->dispatch($req5);
$body5 = json_decode($res5->getBody(), true);

assertTest(
    "Test 5: Valid JWT accesses /sync/products with HTTP 200",
    $res5->getStatusCode() === 200,
    "Expected 200, got {$res5->getStatusCode()}"
);
assertTest(
    "Test 5: Product sync response includes total_records (96) and execution metadata",
    ($body5['metadata']['total_records'] ?? 0) === 96 && count($body5['data'] ?? []) === 10,
    "Total: " . ($body5['metadata']['total_records'] ?? 0) . ", Returned: " . count($body5['data'] ?? [])
);

// --- TEST 6: Cursor Pagination & Page Boundary Check ---
$req6 = new Request(
    'GET',
    '/sync/products?limit=25&page=4',
    [
        'Authorization' => "Bearer {$validJwt}"
    ],
    ['limit' => '25', 'page' => '4']
);

$res6 = $router->dispatch($req6);
$body6 = json_decode($res6->getBody(), true);

assertTest(
    "Test 6: Page 4 pagination (limit 25) returns correct page and remaining items (21)",
    ($body6['metadata']['current_page'] ?? 0) === 4 && count($body6['data'] ?? []) === 21,
    "Page: " . ($body6['metadata']['current_page'] ?? 0) . ", Count: " . count($body6['data'] ?? [])
);

// --- TEST 7: High-Performance Orders Sync on /sync/orders ---
$req7 = new Request(
    'GET',
    '/sync/orders?limit=50&page=1',
    [
        'Authorization' => "Bearer {$validJwt}"
    ],
    ['limit' => '50', 'page' => '1']
);

$res7 = $router->dispatch($req7);
$body7 = json_decode($res7->getBody(), true);

assertTest(
    "Test 7: Valid JWT accesses /sync/orders with HTTP 200",
    $res7->getStatusCode() === 200,
    "Expected 200, got {$res7->getStatusCode()}"
);
assertTest(
    "Test 7: Orders sync response contains total_records (13) and clean JSON schema",
    ($body7['metadata']['total_records'] ?? 0) === 13 && ($body7['metadata']['entity'] ?? '') === 'orders',
    "Total: " . ($body7['metadata']['total_records'] ?? 0)
);

// --- TEST 8: Missing Authorization Header -> 401 Unauthorized ---
$req8 = new Request(
    'GET',
    '/sync/products'
);

$res8 = $router->dispatch($req8);
assertTest(
    "Test 8: Missing Bearer token halts immediately with HTTP 401",
    $res8->getStatusCode() === 401,
    "Expected 401, got {$res8->getStatusCode()}"
);

// --- TEST 9: Forged / Tampered JWT Token -> 401 Unauthorized ---
$tamperedJwt = $validJwt . "corrupted";
$req9 = new Request(
    'GET',
    '/sync/products',
    ['Authorization' => "Bearer {$tamperedJwt}"]
);

$res9 = $router->dispatch($req9);
assertTest(
    "Test 9: Forged/Tampered JWT signature blocked with HTTP 401",
    $res9->getStatusCode() === 401,
    "Expected 401, got {$res9->getStatusCode()}"
);

// --- TEST 10: Scope Evaluation -> 403 Forbidden on Insufficient Scope ---
// Issue a token with only 'orders:sync' (no 'products:sync')
$jwtSecretFile = __DIR__ . '/../storage/jwt_secret.key';
$secret = trim(file_get_contents($jwtSecretFile));
$restrictedPayload = [
    'iss'       => 'https://ak23studiokits.com',
    'sub'       => $clientId,
    'tier'      => 'developer',
    'scopes'    => ['orders:sync'], // Missing 'products:sync'
    'iat'       => time(),
    'exp'       => time() + 3600,
];
$restrictedJwt = JWT::encode($restrictedPayload, $secret, 'HS256');

$req10 = new Request(
    'GET',
    '/sync/products',
    ['Authorization' => "Bearer {$restrictedJwt}"]
);

$res10 = $router->dispatch($req10);
assertTest(
    "Test 10: Insufficient Scope blocked with HTTP 403 Forbidden",
    $res10->getStatusCode() === 403,
    "Expected 403, got {$res10->getStatusCode()}"
);

// --- TEST 11: Global CORS Preflight OPTIONS Handling -> 200 OK ---
$req11 = new Request(
    'OPTIONS',
    '/sync/products',
    ['Origin' => 'https://commandcenter.ak23studiokits.com']
);

$res11 = $router->dispatch($req11);
$corsHeaders = $res11->getHeaders();

assertTest(
    "Test 11: HTTP OPTIONS preflight returns HTTP 200 with explicit CORS headers",
    $res11->getStatusCode() === 200 && !empty($corsHeaders['Access-Control-Allow-Origin']),
    "Status: {$res11->getStatusCode()}, Headers: " . json_encode($corsHeaders)
);

echo PHP_EOL . "=================================================================" . PHP_EOL;
echo "  TEST SUMMARY: {$passed} PASSED / " . ($failed > 0 ? "\033[31m{$failed} FAILED\033[0m" : "0 FAILED") . PHP_EOL;
echo "=================================================================" . PHP_EOL;

if ($failed > 0) {
    exit(1);
}
