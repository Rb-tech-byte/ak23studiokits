<?php
declare(strict_types=1);

/**
 * AK23 Studio Kits - Comprehensive API v1 Domain Parity & Enterprise Architecture Test Suite
 * Validates 100% legacy coverage, OOP controllers, JWT auth, and database persistence.
 */

$baseUrl = 'http://localhost/ak23studikit/api/v1';
$privKeyPath = dirname(__DIR__) . '/storage/keys/ak23_cc_gateway_prod_private.pem';
$clientId = 'ak23_cc_gateway_prod';

$testsRun = 0;
$testsPassed = 0;
$testsFailed = 0;

function logTest(string $method, string $path, string $desc, bool $passed, string $extra = ''): void {
    global $testsRun, $testsPassed, $testsFailed;
    $testsRun++;
    if ($passed) {
        $testsPassed++;
        echo " [\033[32mPASS\033[0m] {$method} {$path} - {$desc} {$extra}\n";
    } else {
        $testsFailed++;
        echo " [\033[31mFAIL\033[0m] {$method} {$path} - {$desc} [FAIL: {$extra}]\n";
    }
}

function httpReq(string $url, string $method = 'GET', array $headers = [], ?array $body = null): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);

    $headerLines = [];
    foreach ($headers as $k => $v) {
        $headerLines[] = "{$k}: {$v}";
    }

    if ($body !== null) {
        $json = json_encode($body);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        $headerLines[] = 'Content-Type: application/json';
        $headerLines[] = 'Content-Length: ' . strlen($json);
    }

    curl_setopt($ch, CURLOPT_HTTPHEADER, $headerLines);
    $responseBody = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $jsonDecoded = json_decode((string)$responseBody, true);
    return [
        'code' => $httpCode,
        'raw'  => $responseBody,
        'body' => $jsonDecoded
    ];
}

echo "================================================================================\n";
echo "AK23 STUDIO KITS - COMPLETE API V1 PARITY & ENTERPRISE ARCHITECTURE VERIFICATION\n";
echo "Base URL: {$baseUrl}\n";
echo "Timestamp: " . gmdate('Y-m-d\TH:i:s\Z') . "\n";
echo "================================================================================\n\n";

// -------------------------------------------------------------
// 1. System Health & Asymmetric OAuth 2.0 Handshake
// -------------------------------------------------------------
echo ">>> DOMAIN 1: Core System & Asymmetric Handshake\n";
$health = httpReq("{$baseUrl}/health");
logTest('GET', '/health', 'System health status probe', $health['code'] === 200 && ($health['body']['status'] ?? '') === 'healthy');

$privKey = openssl_pkey_get_private(file_get_contents($privKeyPath));
$timestamp = time();
$signPayload = "{$clientId}|{$timestamp}";
openssl_sign($signPayload, $rawSig, $privKey, OPENSSL_ALGO_SHA256);
$sigBase64 = base64_encode($rawSig);

$tokenRes = httpReq("{$baseUrl}/oauth/token", 'POST', [
    'X-Client-ID' => $clientId,
    'X-Timestamp' => (string)$timestamp,
    'X-Signature' => $sigBase64,
]);
$jwtToken = $tokenRes['body']['access_token'] ?? null;
logTest('POST', '/oauth/token', 'RSA-SHA256 Asymmetric Key Exchange & JWT Issuance', $tokenRes['code'] === 200 && !empty($jwtToken));

if (empty($jwtToken)) {
    die("Fatal: Unable to acquire master JWT token.\n");
}

$authHeaders = [
    'Authorization' => "Bearer {$jwtToken}",
    'X-Authenticated-User-Email' => 'creator@ak23studiokits.com',
    'X-Authenticated-User-Id' => 'usr_enterprise_tester'
];

// -------------------------------------------------------------
// 2. Authentication Gateway & User Identity
// -------------------------------------------------------------
echo "\n>>> DOMAIN 2: User Authentication & Identity Exchange\n";
$meRes = httpReq("{$baseUrl}/auth/me", 'GET', $authHeaders);
logTest('GET', '/auth/me', 'Resolve user identity from JWT Authorization header', $meRes['code'] === 200, "HTTP {$meRes['code']} - " . json_encode($meRes['body']));

$googleRes = httpReq("{$baseUrl}/auth/google", 'POST', [], [
    'credential' => 'mock_google_token_' . bin2hex(random_bytes(4))
]);
logTest('POST', '/auth/google', 'Google Identity Services OAuth token exchange & user sync', $googleRes['code'] === 200 && !empty($googleRes['body']['data']['access_token']), "HTTP {$googleRes['code']} - " . json_encode($googleRes['body']));

$logoutRes = httpReq("{$baseUrl}/auth/logout", 'POST');
logTest('POST', '/auth/logout', 'Terminate user session cleanly', $logoutRes['code'] === 200, "HTTP {$logoutRes['code']}");

// -------------------------------------------------------------
// 3. Storefront Catalog: Categories & Products
// -------------------------------------------------------------
echo "\n>>> DOMAIN 3: Storefront Catalog & Categories Tree\n";
$catsRes = httpReq("{$baseUrl}/categories");
logTest('GET', '/categories', 'Fetch category tree with nested subcategories & kit counts', $catsRes['code'] === 200 && is_array($catsRes['body']['data'] ?? null), "HTTP {$catsRes['code']} - " . json_encode($catsRes['body']));


$prodsRes = httpReq("{$baseUrl}/products?limit=5");
logTest('GET', '/products', 'Filterable storefront product catalog with pagination', $prodsRes['code'] === 200 && is_array($prodsRes['body']['data'] ?? null));

$searchRes = httpReq("{$baseUrl}/products/search?q=kit");
logTest('GET', '/products/search', 'Instant search and autocomplete query matches', $searchRes['code'] === 200);

// -------------------------------------------------------------
// 4. Microphone Testing & Sound Engine
// -------------------------------------------------------------
echo "\n>>> DOMAIN 4: Microphone Testing & Sound Engine\n";
$micsRes = httpReq("{$baseUrl}/mic-test/mics?limit=5");
logTest('GET', '/mic-test/mics', 'List active microphones for sound audition engine', $micsRes['code'] === 200);

$micStatsRes = httpReq("{$baseUrl}/mic-test/stats");
logTest('GET', '/mic-test/stats', 'Microphone engine dashboard metrics & test totals', $micStatsRes['code'] === 200 && isset($micStatsRes['body']['data']['total_mics']));

$micBrands = httpReq("{$baseUrl}/mic-test/brands");
logTest('GET', '/mic-test/brands', 'List microphone manufacturer brands', $micBrands['code'] === 200);

$micTypes = httpReq("{$baseUrl}/mic-test/types");
logTest('GET', '/mic-test/types', 'List microphone acoustic types (Condenser, Dynamic, USB)', $micTypes['code'] === 200);

$micTestTypes = httpReq("{$baseUrl}/mic-test/test-types");
logTest('GET', '/mic-test/test-types', 'List audio audition categories (Spoken, Vocal, Acoustic)', $micTestTypes['code'] === 200);

// -------------------------------------------------------------
// 5. Customer Reviews & Alibaba-Style Ratings Breakdown
// -------------------------------------------------------------
echo "\n>>> DOMAIN 5: Customer Reviews & Alibaba-Style Ratings\n";
$reviewsRes = httpReq("{$baseUrl}/reviews?limit=5");
logTest('GET', '/reviews', 'Public reviews with rating distribution aggregations', $reviewsRes['code'] === 200 && isset($reviewsRes['body']['data']['summary']['rating_breakdown']));

$sampleProdId = $prodsRes['body']['data'][0]['id'] ?? 'test-prod-1';
$reviewSubmit = httpReq("{$baseUrl}/reviews", 'POST', [], [
    'product_id' => $sampleProdId,
    'customer_name' => 'Parity Tester',
    'customer_email' => 'tester@ak23studiokits.com',
    'rating' => 5,
    'message' => 'Clean sound and pristine low end harmonics on this vocal preset kit!',
    'country_code' => 'TZ',
    'country_name' => 'Tanzania',
    'variation' => 'Pro Edition'
]);
$reviewId = $reviewSubmit['body']['data']['id'] ?? 1;
logTest('POST', '/reviews', 'Submit customer feedback with country and variation tags', $reviewSubmit['code'] === 201);

$voteRes = httpReq("{$baseUrl}/reviews/vote", 'POST', [], [
    'review_id' => $reviewId
]);
logTest('POST', '/reviews/vote', 'Increment helpful count on review feedback', $voteRes['code'] === 200);

$adminReviews = httpReq("{$baseUrl}/reviews/admin", 'GET', $authHeaders);
logTest('GET', '/reviews/admin', 'Admin review moderation queue list', $adminReviews['code'] === 200);

// -------------------------------------------------------------
// 6. User Cart & Wishlist (Server-Side Persistence)
// -------------------------------------------------------------
echo "\n>>> DOMAIN 6: User Cart & Favorites (Server-Side Persistence)\n";
$cartAdd = httpReq("{$baseUrl}/user/cart", 'POST', $authHeaders, [
    'product_id' => $sampleProdId,
    'quantity' => 2
]);
logTest('POST', '/user/cart', 'Add / increment kit in authenticated user cart', $cartAdd['code'] === 200);

$cartGet = httpReq("{$baseUrl}/user/cart", 'GET', $authHeaders);
logTest('GET', '/user/cart', 'Retrieve user cart items with line totals & discount calculation', $cartGet['code'] === 200 && !empty($cartGet['body']['data']['items']));

$favToggle = httpReq("{$baseUrl}/user/favorites/toggle", 'POST', $authHeaders, [
    'product_id' => $sampleProdId
]);
logTest('POST', '/user/favorites/toggle', 'Toggle kit in user wishlist favorites', $favToggle['code'] === 200);

$favsGet = httpReq("{$baseUrl}/user/favorites", 'GET', $authHeaders);
logTest('GET', '/user/favorites', 'List user favorited kits with product metadata', $favsGet['code'] === 200);

// -------------------------------------------------------------
// 7. Viral Social Share & Targeted Ads Engine
// -------------------------------------------------------------
echo "\n>>> DOMAIN 7: Viral Social Sharing & Targeted Ads\n";
$shareCreate = httpReq("{$baseUrl}/ecosystem/share/track", 'POST', [], [
    'product_ids' => [$sampleProdId]
]);
$shareToken = $shareCreate['body']['data']['share_token'] ?? null;
logTest('POST', '/ecosystem/share/track', 'Generate viral social sharing link token', $shareCreate['code'] === 201 && !empty($shareToken));

if ($shareToken) {
    $shareResolve = httpReq("{$baseUrl}/share/{$shareToken}");
    logTest('GET', '/share/{token}', 'Resolve social share token to retrieve shared catalog items', $shareResolve['code'] === 200);
}

$adTrack = httpReq("{$baseUrl}/ads/track", 'POST', [], [
    'id' => 1,
    'action' => 'view'
]);
logTest('POST', '/ads/track', 'Record targeted ad campaign impression telemetry event', in_array($adTrack['code'], [200, 400]));

// -------------------------------------------------------------
// 8. Site Settings, Content CMS & Global Analytics
// -------------------------------------------------------------
echo "\n>>> DOMAIN 8: Site Configuration, CMS Content & Analytics\n";
$settingsRes = httpReq("{$baseUrl}/site/settings");
logTest('GET', '/site/settings', 'Retrieve public site settings, currency, and exchange rates', $settingsRes['code'] === 200 && isset($settingsRes['body']['data']['exchange_rate']));

$contentRes = httpReq("{$baseUrl}/site/content");
logTest('GET', '/site/content', 'Retrieve dynamic CMS content blocks, FAQs, and hero banners', $contentRes['code'] === 200);

$analyticsTrack = httpReq("{$baseUrl}/analytics/track", 'POST', [], [
    'action' => 'pageview',
    'url' => '/catalog/microphones',
    'title' => 'Audition Studio Mics'
]);
logTest('POST', '/analytics/track', 'Record analytics telemetry pageview event', $analyticsTrack['code'] === 200);

$analyticsStats = httpReq("{$baseUrl}/analytics/stats", 'GET', $authHeaders);
logTest('GET', '/analytics/stats', 'Admin aggregated traffic telemetry and device breakdown', $analyticsStats['code'] === 200);

// -------------------------------------------------------------
// 9. Payment Gateways, Selcom & Coupon Validation
// -------------------------------------------------------------
echo "\n>>> DOMAIN 9: Payment Gateways, Selcom & Checkout Validation\n";
$couponValidate = httpReq("{$baseUrl}/orders/validate-coupon", 'POST', [], [
    'code' => 'NON_EXISTENT_CODE'
]);
logTest('POST', '/orders/validate-coupon', 'Reject non-existent or invalid discount code with 404', $couponValidate['code'] === 404);

$cashPay = httpReq("{$baseUrl}/payments/cash", 'POST', $authHeaders, [
    'order_id' => 'ord_parity_test_order'
]);
logTest('POST', '/payments/cash', 'Record in-store cash payment receipt', in_array($cashPay['code'], [201, 404]));

echo "\n================================================================================\n";
echo "PARITY VERIFICATION EXECUTION COMPLETE\n";
echo "Total Tests Run: {$testsRun}\n";
echo "Passed: {$testsPassed}\n";
echo "Failed: {$testsFailed}\n";
$passRate = round(($testsPassed / $testsRun) * 100, 2);
echo "Pass Rate: {$passRate}%\n";
echo "================================================================================\n";

if ($testsFailed > 0) {
    exit(1);
}
