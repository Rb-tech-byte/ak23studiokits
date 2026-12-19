<?php
declare(strict_types=1);

/**
 * Automated Test Suite for STEP 1 EXTENSION:
 * User Parity, Ecosystem Endpoints, Webhook Dispatcher, and Rate Limiter
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../api/config.php';

use App\Api\V1\Controllers\DataSyncController;
use App\Api\V1\Controllers\EcosystemController;
use App\Api\V1\Controllers\OAuthTokenController;
use App\Api\V1\Controllers\UserController;
use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use App\Api\V1\Middleware\JwtAuthMiddleware;
use App\Api\V1\Middleware\RateLimitMiddleware;
use App\Api\V1\Router;
use App\Api\V1\Services\WebhookDispatcher;

echo "=================================================================" . PHP_EOL;
echo "  AK23 STEP 1 EXTENSION: USER PARITY, WEBHOOKS & LIMITERS TEST  " . PHP_EOL;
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

// 1. Setup Router with RateLimit and JWT routes
$router = new Router();
$rateLimiter = new RateLimitMiddleware(5000, 60, 60);
$router->addMiddleware($rateLimiter);

// Health
$router->get('/health', fn() => Response::json(['status' => 'healthy']));

// Auth
$router->post('/oauth/token', [OAuthTokenController::class, 'token']);

// User routes
$router->get('/user/dashboard', [UserController::class, 'dashboard'], [new JwtAuthMiddleware(['users:read'])]);
$router->get('/user/orders', [UserController::class, 'orders'], [new JwtAuthMiddleware(['users:read'])]);
$router->get('/user/offers', [UserController::class, 'offers'], [new JwtAuthMiddleware(['users:read'])]);
$router->get('/user/mic-tests', [UserController::class, 'micTests'], [new JwtAuthMiddleware(['users:read'])]);
$router->get('/user/bundles', [UserController::class, 'bundles'], [new JwtAuthMiddleware(['users:read'])]);

// Ecosystem routes
$router->post('/ecosystem/affiliate/register-click', [EcosystemController::class, 'registerAffiliateClick']);
$router->post('/ecosystem/reviews/submit', [EcosystemController::class, 'submitReview']);
$router->post('/ecosystem/share/track', [EcosystemController::class, 'trackShare']);
$router->get('/ecosystem/ads/campaigns', [EcosystemController::class, 'getAdCampaigns']);

// Obtain valid JWT for Command Center
$clientId = 'ak23_cc_gateway_prod';
$privateKeyFile = __DIR__ . '/../storage/keys/' . $clientId . '_private.pem';
$privKey = openssl_pkey_get_private(file_get_contents($privateKeyFile));
$timestamp = time();
$msg = "{$clientId}|{$timestamp}";
openssl_sign($msg, $binarySig, $privKey, OPENSSL_ALGO_SHA256);
$signature = base64_encode($binarySig);

$tokenReq = new Request('POST', '/oauth/token', [
    'X-Client-ID' => $clientId,
    'X-Timestamp' => (string)$timestamp,
    'X-Signature' => $signature,
]);
$tokenRes = $router->dispatch($tokenReq);
$tokenData = json_decode($tokenRes->getBody(), true);
$jwt = $tokenData['access_token'] ?? '';

assertTest("Authentication: Command Center JWT generated", !empty($jwt), "Status: " . $tokenRes->getStatusCode());

$targetEmail = 'ak23studiokits@gmail.com';

// --- TEST 1: User Dashboard Aggregation ---
$reqDash = new Request('GET', '/user/dashboard', [
    'Authorization'               => "Bearer {$jwt}",
    'X-Authenticated-User-Email' => $targetEmail,
]);
$resDash = $router->dispatch($reqDash);
$bodyDash = json_decode($resDash->getBody(), true);

assertTest(
    "Test 1: GET /user/dashboard returns 200 with user profile & metrics",
    $resDash->getStatusCode() === 200 && isset($bodyDash['data']['user']['email']),
    "Status: {$resDash->getStatusCode()}, Body: " . $resDash->getBody()
);
assertTest(
    "Test 1: User profile email matches delegated header",
    ($bodyDash['data']['user']['email'] ?? '') === $targetEmail,
    "Got email: " . ($bodyDash['data']['user']['email'] ?? 'none')
);

// --- TEST 2: User Isolation Missing / Invalid Header ---
$reqBad1 = new Request('GET', '/user/dashboard', [
    'Authorization' => "Bearer {$jwt}",
]);
$resBad1 = $router->dispatch($reqBad1);
assertTest(
    "Test 2: Missing delegated identity header blocked with HTTP 400",
    $resBad1->getStatusCode() === 400,
    "Status: " . $resBad1->getStatusCode()
);

$reqBad2 = new Request('GET', '/user/dashboard', [
    'Authorization'               => "Bearer {$jwt}",
    'X-Authenticated-User-Email' => 'not-an-email-address',
]);
$resBad2 = $router->dispatch($reqBad2);
assertTest(
    "Test 2: Malformed delegated email rejected with HTTP 400",
    $resBad2->getStatusCode() === 400,
    "Status: " . $resBad2->getStatusCode()
);

$reqBad3 = new Request('GET', '/user/dashboard', [
    'Authorization'               => "Bearer {$jwt}",
    'X-Authenticated-User-Email' => 'nonexistent_user_99999@domain.xyz',
]);
$resBad3 = $router->dispatch($reqBad3);
assertTest(
    "Test 2: Non-existent delegated user returns HTTP 404",
    $resBad3->getStatusCode() === 404,
    "Status: " . $resBad3->getStatusCode()
);

// --- TEST 3: User Orders History ---
$reqOrders = new Request('GET', '/user/orders?limit=10&page=1', [
    'Authorization'               => "Bearer {$jwt}",
    'X-Authenticated-User-Email' => $targetEmail,
], ['limit' => '10', 'page' => '1']);
$resOrders = $router->dispatch($reqOrders);
$bodyOrders = json_decode($resOrders->getBody(), true);

assertTest(
    "Test 3: GET /user/orders returns 200 and paginated history",
    $resOrders->getStatusCode() === 200 && isset($bodyOrders['metadata']['total_records']),
    "Status: {$resOrders->getStatusCode()}"
);

// --- TEST 4: User Offers & Discounts ---
$reqOffers = new Request('GET', '/user/offers', [
    'Authorization'               => "Bearer {$jwt}",
    'X-Authenticated-User-Email' => $targetEmail,
]);
$resOffers = $router->dispatch($reqOffers);
$bodyOffers = json_decode($resOffers->getBody(), true);

assertTest(
    "Test 4: GET /user/offers returns 200 with discount codes array",
    $resOffers->getStatusCode() === 200 && is_array($bodyOffers['data']['discount_codes'] ?? null),
    "Status: {$resOffers->getStatusCode()}"
);

// --- TEST 5: User Microphone Audio Calibration Tests ---
$reqMics = new Request('GET', '/user/mic-tests?limit=5', [
    'Authorization'               => "Bearer {$jwt}",
    'X-Authenticated-User-Email' => $targetEmail,
], ['limit' => '5']);
$resMics = $router->dispatch($reqMics);
$bodyMics = json_decode($resMics->getBody(), true);

assertTest(
    "Test 5: GET /user/mic-tests returns 200 with historic mic benchmarks",
    $resMics->getStatusCode() === 200 && ($bodyMics['metadata']['total_records'] ?? 0) > 0,
    "Status: {$resMics->getStatusCode()}, Count: " . ($bodyMics['metadata']['total_records'] ?? 0)
);

// --- TEST 6: User Bundles & Kits ---
$reqBundles = new Request('GET', '/user/bundles', [
    'Authorization'               => "Bearer {$jwt}",
    'X-Authenticated-User-Email' => $targetEmail,
]);
$resBundles = $router->dispatch($reqBundles);
$bodyBundles = json_decode($resBundles->getBody(), true);

assertTest(
    "Test 6: GET /user/bundles returns 200 with bundled kits and child products",
    $resBundles->getStatusCode() === 200 && count($bodyBundles['data'] ?? []) > 0,
    "Status: {$resBundles->getStatusCode()}"
);

// --- TEST 7: Ecosystem Affiliate Click Tracking ---
$reqAff = new Request('POST', '/ecosystem/affiliate/register-click', [
    'Content-Type' => 'application/json'
], [], [
    'affiliate_code' => 'AK23-DEMO',
    'referrer_url'   => 'https://instagram.com/producer_reel',
    'landing_page'   => '/products/audio-technica-at2020-usb-',
]);
$resAff = $router->dispatch($reqAff);
$bodyAff = json_decode($resAff->getBody(), true);

assertTest(
    "Test 7: POST /ecosystem/affiliate/register-click returns 201 Created",
    $resAff->getStatusCode() === 201 && isset($bodyAff['data']['referral_id']),
    "Status: {$resAff->getStatusCode()}, Body: " . $resAff->getBody()
);

// --- TEST 8: Ecosystem Review Submission ---
$reqRev = new Request('POST', '/ecosystem/reviews/submit', [
    'Content-Type' => 'application/json'
], [], [
    'product_id'    => 'ee396555-0b5a-11f1-af77-d481d7d6f87f',
    'customer_name' => 'John K.',
    'message'       => 'Crisp high-end frequency response. Exceptional value for the price.',
    'rating'        => 5,
    'country_code'  => 'TZ',
    'country_name'  => 'Tanzania',
]);
$resRev = $router->dispatch($reqRev);
$bodyRev = json_decode($resRev->getBody(), true);

assertTest(
    "Test 8: POST /ecosystem/reviews/submit returns 201 Created and queues moderation",
    $resRev->getStatusCode() === 201 && ($bodyRev['data']['status'] ?? '') === 'pending',
    "Status: {$resRev->getStatusCode()}, Body: " . $resRev->getBody()
);

// --- TEST 9: Ecosystem Social Share Tracking ---
$reqShare = new Request('POST', '/ecosystem/share/track', [
    'Content-Type' => 'application/json'
], [], [
    'product_ids' => ['ee396555-0b5a-11f1-af77-d481d7d6f87f', 'p0214173'],
    'order_id'    => 'demo_order_123',
]);
$resShare = $router->dispatch($reqShare);
$bodyShare = json_decode($resShare->getBody(), true);

assertTest(
    "Test 9: POST /ecosystem/share/track returns 201 with viral share URL",
    $resShare->getStatusCode() === 201 && !empty($bodyShare['data']['share_url']),
    "Status: {$resShare->getStatusCode()}"
);

// --- TEST 10: Ecosystem Ad Campaigns ---
$reqAds = new Request('GET', '/ecosystem/ads/campaigns', []);
$resAds = $router->dispatch($reqAds);
$bodyAds = json_decode($resAds->getBody(), true);

assertTest(
    "Test 10: GET /ecosystem/ads/campaigns returns 200 with active campaigns",
    $resAds->getStatusCode() === 200 && is_array($bodyAds['data'] ?? null),
    "Status: {$resAds->getStatusCode()}"
);

// --- TEST 11: Webhook Dispatcher & HMAC-SHA256 Signature Verification ---
$webhookSecret = 'ak23_test_webhook_secret_key_12345';
$webhookPayload = [
    'order_id'     => 'ORD-2026-999',
    'total_usd'    => 149.99,
    'event_reason' => 'test_dispatch',
];

$rawPayload = json_encode([
    'id'        => 'evt_test123',
    'event'     => 'order.created',
    'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    'data'      => $webhookPayload,
]);
$computedSignature = hash_hmac('sha256', $rawPayload, $webhookSecret);

$signatureValid = WebhookDispatcher::verifySignature($rawPayload, $computedSignature, $webhookSecret);
$signatureInvalid = WebhookDispatcher::verifySignature($rawPayload, 'forged_tampered_signature', $webhookSecret);

assertTest(
    "Test 11: Webhook HMAC-SHA256 non-repudiation signature verifies successfully",
    $signatureValid === true && $signatureInvalid === false,
    "Valid: " . var_export($signatureValid, true) . ", Invalid: " . var_export($signatureInvalid, true)
);

// --- TEST 12: Rate Limiting Velocity Headers & 429 Threshold ---
$reqRl = new Request('GET', '/health', [
    'X-Client-ID' => 'test_machine_client',
]);
$resRl = $router->dispatch($reqRl);
$limitVal = (int)($resRl->getHeader('X-RateLimit-Limit') ?? 0);

assertTest(
    "Test 12: RateLimiter injects X-RateLimit headers (Limit: 5000)",
    $limitVal === 5000,
    "Limit header: " . ($resRl->getHeader('X-RateLimit-Limit') ?? 'missing')
);

// Trigger rate limit breach with low threshold test instance
$strictLimiter = new RateLimitMiddleware(2, 2, 60);
$routerStrict = new Router();
$routerStrict->addMiddleware($strictLimiter);
$routerStrict->get('/ping', fn() => Response::json(['ok' => true]));

$reqPing = new Request('GET', '/ping');
$resP1 = $routerStrict->dispatch($reqPing); // 1
$resP2 = $routerStrict->dispatch($reqPing); // 2
$resP3 = $routerStrict->dispatch($reqPing); // 3 -> Breach!

assertTest(
    "Test 12: Exceeding rate limit drops traffic immediately with HTTP 429 Too Many Requests",
    $resP3->getStatusCode() === 429,
    "Got status: {$resP3->getStatusCode()}"
);

echo PHP_EOL . "=================================================================" . PHP_EOL;
echo "  TEST SUMMARY: {$passed} PASSED / " . ($failed > 0 ? "\033[31m{$failed} FAILED\033[0m" : "0 FAILED") . PHP_EOL;
echo "=================================================================" . PHP_EOL;

if ($failed > 0) {
    exit(1);
}
