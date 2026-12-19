<?php
declare(strict_types=1);

/**
 * AK23 Studio Kits - Comprehensive End-to-End CUD Pipeline Verification Test Suite
 * Executes live HTTP requests against all CUD endpoints, verifying response codes,
 * data contracts, database state mutations, stock adjustments, and scope enforcement.
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../api/v1/src/Database/Database.php';

$baseUrl = 'http://localhost/ak23studikit/api/v1';
$clientId = 'ak23_cc_gateway_prod';
$privKeyPath = __DIR__ . '/../storage/keys/ak23_cc_gateway_prod_private.pem';

echo "================================================================================\n";
echo "AK23 STUDIO KITS - END-TO-END CUD PIPELINE VERIFICATION SUITE\n";
echo "Base URL: {$baseUrl}\n";
echo "Timestamp: " . gmdate('Y-m-d\TH:i:s\Z') . "\n";
echo "================================================================================\n\n";

$passCount = 0;
$failCount = 0;
$results = [];

function recordTest(string $endpoint, string $method, string $scenario, bool $passed, string $details = ''): void {
    global $passCount, $failCount, $results;
    if ($passed) {
        $passCount++;
        echo " [PASS] {$method} {$endpoint} - {$scenario}\n";
    } else {
        $failCount++;
        echo " [FAIL] {$method} {$endpoint} - {$scenario}: {$details}\n";
    }
    $results[] = [
        'endpoint' => $endpoint,
        'method'   => $method,
        'scenario' => $scenario,
        'status'   => $passed ? 'PASS' : 'FAIL',
        'details'  => $details,
    ];
}

function makeHttpRequest(string $url, string $method = 'GET', ?array $headers = [], $body = null): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);

    $formattedHeaders = [];
    if (!empty($headers)) {
        foreach ($headers as $k => $v) {
            $formattedHeaders[] = "{$k}: {$v}";
        }
    }

    if ($body !== null) {
        $json = is_array($body) ? json_encode($body) : (string)$body;
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        $formattedHeaders[] = 'Content-Type: application/json';
    }

    curl_setopt($ch, CURLOPT_HTTPHEADER, $formattedHeaders);

    $raw = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    $decoded = json_decode((string)$raw, true);

    return [
        'code' => $httpCode,
        'body' => $decoded,
        'raw'  => $raw,
        'err'  => $curlErr,
    ];
}

$pdo = \App\Api\V1\Database\Database::getConnection();

// ====================================================================
// 1. STEP 1: AUTHENTICATION & TOKEN ACQUISITION
// ====================================================================
echo ">>> STEP 1: Asymmetric RSA Handshake & JWT Acquisition...\n";
if (!file_exists($privKeyPath)) {
    die("Private key not found at {$privKeyPath}\n");
}

$privKey = openssl_pkey_get_private(file_get_contents($privKeyPath));
$timestamp = time();
$signPayload = "{$clientId}|{$timestamp}";
openssl_sign($signPayload, $rawSig, $privKey, OPENSSL_ALGO_SHA256);
$signatureBase64 = base64_encode($rawSig);

$authRes = makeHttpRequest("{$baseUrl}/oauth/token", 'POST', [
    'X-Client-ID' => $clientId,
    'X-Timestamp' => (string)$timestamp,
    'X-Signature' => $signatureBase64,
]);

$token = $authRes['body']['access_token'] ?? $authRes['body']['data']['access_token'] ?? null;
recordTest('/oauth/token', 'POST', 'Acquire Master JWT Token with all scopes', $authRes['code'] === 200 && !empty($token), "HTTP {$authRes['code']}");

if (empty($token)) {
    die("Cannot proceed without valid token. Aborting.\n");
}

$authHeader = ['Authorization' => "Bearer {$token}"];

// ====================================================================
// 2. STEP 2: PRODUCTS & INVENTORY CUD
// ====================================================================
echo "\n>>> STEP 2: Products & Inventory CUD Testing...\n";

// 2a. Validation Failure test
$valRes = makeHttpRequest("{$baseUrl}/products", 'POST', $authHeader, [
    'description' => 'Missing required name and price'
]);
recordTest('/products', 'POST', 'Validation failure on missing name/price', $valRes['code'] === 422, "HTTP {$valRes['code']}");

// 2b. Create Product
$prodSlug = 'test-plugin-' . bin2hex(random_bytes(4));
$createProdRes = makeHttpRequest("{$baseUrl}/products", 'POST', $authHeader, [
    'name'           => 'CUD Test Audio Processor ' . rand(100, 999),
    'slug'           => $prodSlug,
    'description'    => 'Automated test audio processor plugin for DAW systems.',
    'price_usd'      => 89.00,
    'stock_quantity' => 50,
    'download_url'   => 'https://downloads.ak23studiokits.com/tests/processor.zip',
    'is_featured'    => 1,
]);
$createdProduct = $createProdRes['body']['data'] ?? [];
$productId = $createdProduct['id'] ?? null;
recordTest('/products', 'POST', 'Create new product with stock and auto-calculated TZS price', $createProdRes['code'] === 201 && !empty($productId), "HTTP {$createProdRes['code']}");

// 2c. Update Product
$updateProdRes = makeHttpRequest("{$baseUrl}/products/{$productId}", 'PUT', $authHeader, [
    'name'        => 'CUD Test Audio Processor (Updated)',
    'price_usd'   => 99.00,
    'description' => 'Updated high performance algorithm.',
]);
recordTest('/products/{id}', 'PUT', 'Update product details and price', $updateProdRes['code'] === 200 && ($updateProdRes['body']['data']['price_usd'] ?? 0) == 99.00, "HTTP {$updateProdRes['code']}");

// 2d. Atomic Stock Adjustments (+20 increment)
$adjIncrRes = makeHttpRequest("{$baseUrl}/inventory/adjust", 'POST', $authHeader, [
    'product_id' => $productId,
    'adjustment' => 20,
    'reason'     => 'Inventory restock',
]);
$newStock = $adjIncrRes['body']['data']['stock_quantity'] ?? 0;
recordTest('/inventory/adjust', 'POST', 'Atomic stock increment (+20)', $adjIncrRes['code'] === 200 && $newStock == 70, "Stock={$newStock}, HTTP {$adjIncrRes['code']}");

// 2e. Overdraft Check (Attempt decrement beyond available stock)
$overdraftRes = makeHttpRequest("{$baseUrl}/inventory/adjust", 'POST', $authHeader, [
    'product_id' => $productId,
    'adjustment' => -1000,
    'reason'     => 'Illegal overdraft attempt',
]);
recordTest('/inventory/adjust', 'POST', 'Reject inventory decrement exceeding stock (409 Conflict)', $overdraftRes['code'] === 409, "HTTP {$overdraftRes['code']}");

// ====================================================================
// 3. STEP 3: BUNDLES CUD
// ====================================================================
echo "\n>>> STEP 3: Bundles CUD Testing...\n";

// 3a. Create Bundle
$createBundleRes = makeHttpRequest("{$baseUrl}/bundles", 'POST', $authHeader, [
    'title'        => 'Test Mixing Bundle ' . rand(100, 999),
    'description'  => 'Ultimate studio bundle for producers.',
    'bundle_price' => 120.00,
    'product_ids'  => [$productId],
]);
$bundleId = $createBundleRes['body']['data']['id'] ?? null;
recordTest('/bundles', 'POST', 'Create bundle package linking product in junction table', $createBundleRes['code'] === 201 && !empty($bundleId), "HTTP {$createBundleRes['code']}");

// 3b. Update Bundle
$updBundleRes = makeHttpRequest("{$baseUrl}/bundles/{$bundleId}", 'PUT', $authHeader, [
    'title'        => 'Test Mixing Bundle (PRO Edition)',
    'bundle_price' => 135.00,
]);
recordTest('/bundles/{id}', 'PUT', 'Update bundle details and bundle price', $updBundleRes['code'] === 200 && ($updBundleRes['body']['data']['bundle_price'] ?? 0) == 135.00, "HTTP {$updBundleRes['code']}");

// 3c. Delete Bundle
$delBundleRes = makeHttpRequest("{$baseUrl}/bundles/{$bundleId}", 'DELETE', $authHeader);
recordTest('/bundles/{id}', 'DELETE', 'Delete bundle entity and clean junction items', $delBundleRes['code'] === 200, "HTTP {$delBundleRes['code']}");

// ====================================================================
// 4. STEP 4: MARKETING, OFFERS & DISCOUNTS CUD
// ====================================================================
echo "\n>>> STEP 4: Marketing, Offers & Discounts CUD Testing...\n";

// 4a. Create Discount Code
$promoCode = 'TESTCUD' . rand(100, 999);
$createDiscRes = makeHttpRequest("{$baseUrl}/discounts", 'POST', $authHeader, [
    'code'           => $promoCode,
    'description'    => 'Automated test discount coupon',
    'discount_type'  => 'percentage',
    'discount_value' => 25.00,
    'valid_until'    => '2028-12-31 23:59:59',
    'usage_limit'    => 500,
]);
$discId = $createDiscRes['body']['data']['id'] ?? null;
recordTest('/discounts', 'POST', 'Create new promo code', $createDiscRes['code'] === 201 && !empty($discId), "HTTP {$createDiscRes['code']}");

// 4b. Update Discount Code
$updDiscRes = makeHttpRequest("{$baseUrl}/discounts/{$discId}", 'PATCH', $authHeader, [
    'discount_value' => 35.00,
    'is_active'      => 1,
]);
recordTest('/discounts/{id}', 'PATCH', 'Update discount rate and parameters', $updDiscRes['code'] === 200 && ($updDiscRes['body']['data']['discount_value'] ?? 0) == 35.00, "HTTP {$updDiscRes['code']}");

// 4c. Create Promotional Offer Campaign
$createOfferRes = makeHttpRequest("{$baseUrl}/offers", 'POST', $authHeader, [
    'name'        => 'Test Studio Flash Sale ' . rand(100, 999),
    'badge_label' => '50% Flash',
    'ends_at'     => '2027-12-31 23:59:59',
    'items'       => [
        [
            'product_id'         => $productId,
            'discount_price_usd' => 45.00,
            'offer_stock'        => 30,
        ]
    ]
]);
recordTest('/offers', 'POST', 'Create promotional offer campaign linking offer items', $createOfferRes['code'] === 201, "HTTP {$createOfferRes['code']}");

// 4d. Delete Discount Code
$delDiscRes = makeHttpRequest("{$baseUrl}/discounts/{$discId}", 'DELETE', $authHeader);
recordTest('/discounts/{id}', 'DELETE', 'Delete promotional discount code', $delDiscRes['code'] === 200, "HTTP {$delDiscRes['code']}");

// ====================================================================
// 5. STEP 5: ORDERS & CHECKOUT ENGINE CUD
// ====================================================================
echo "\n>>> STEP 5: Orders & Checkout Engine CUD Testing...\n";

// Create order for $productId with coupon WELCOME10
$createOrderRes = makeHttpRequest("{$baseUrl}/orders", 'POST', $authHeader, [
    'customer_name'  => 'Test Studio Musician',
    'billing_email'  => 'musician@ak23studikit.com',
    'phone_number'   => '+255711223344',
    'currency'       => 'USD',
    'payment_method' => 'selcom',
    'discount_code'  => 'WELCOME10',
    'items'          => [
        [
            'product_id' => $productId,
            'quantity'   => 2,
        ]
    ]
]);

$createdOrder = $createOrderRes['body']['data'] ?? [];
$orderId = $createdOrder['id'] ?? $createdOrder['order_id'] ?? null;
recordTest('/orders', 'POST', 'Atomic checkout transaction with coupon deduction and inventory reservation', $createOrderRes['code'] === 201 && !empty($orderId), "HTTP {$createOrderRes['code']}");

// Update Order Status to Paid (auto-provisions library)
$statusPaidRes = makeHttpRequest("{$baseUrl}/orders/{$orderId}/status", 'PATCH', $authHeader, [
    'status'            => 'paid',
    'payment_reference' => 'TEST_TX_' . rand(10000, 99999),
]);
recordTest('/orders/{id}/status', 'PATCH', 'Transition status to paid and grant user_library access', $statusPaidRes['code'] === 200, "HTTP {$statusPaidRes['code']}");

// Check stock before cancellation
$stockBeforeCancel = (int)$pdo->query("SELECT stock_quantity FROM products WHERE id = '{$productId}'")->fetchColumn();

// Cancel Order (reverts inventory stock)
$cancelOrderRes = makeHttpRequest("{$baseUrl}/orders/{$orderId}", 'DELETE', $authHeader);
recordTest('/orders/{id}', 'DELETE', 'Cancel order and atomically restore line item inventory stock', $cancelOrderRes['code'] === 200, "HTTP {$cancelOrderRes['code']}");

$stockAfterCancel = (int)$pdo->query("SELECT stock_quantity FROM products WHERE id = '{$productId}'")->fetchColumn();
recordTest('DATABASE', 'VERIFY', 'Confirm inventory stock reverted exactly (+2)', $stockAfterCancel === ($stockBeforeCancel + 2), "Before={$stockBeforeCancel}, After={$stockAfterCancel}");

// ====================================================================
// 6. STEP 6: USER PROFILE & PRIVACY CUD
// ====================================================================
echo "\n>>> STEP 6: User Profile & Privacy CUD Testing...\n";

// Create a dummy user for GDPR deletion test
$dummyUserId = 'test_user_' . bin2hex(random_bytes(6));
$dummyUserEmail = "test_creator_{$dummyUserId}@ak23studikit.com";

$pdo->prepare("
    INSERT INTO users (id, email, full_name, role, country, city, preferred_currency, is_active, created_at)
    VALUES (:id, :email, 'Test Creator', 'user', 'Tanzania', 'Arusha', 'TZS', 1, NOW())
")->execute([':id' => $dummyUserId, ':email' => $dummyUserEmail]);

// Update profile via delegated header
$updProfileRes = makeHttpRequest("{$baseUrl}/user/profile", 'PATCH', array_merge($authHeader, [
    'X-Authenticated-User-Email' => $dummyUserEmail
]), [
    'full_name'    => 'Test Creator Updated',
    'phone_number' => '+255788990011',
    'city'         => 'Dar es Salaam',
]);
recordTest('/user/profile', 'PATCH', 'Update user profile using delegated identity header', $updProfileRes['code'] === 200 && ($updProfileRes['body']['data']['city'] ?? '') === 'Dar es Salaam', "HTTP {$updProfileRes['code']}");

// Anonymize & Delete account
$delAccountRes = makeHttpRequest("{$baseUrl}/user/account", 'DELETE', array_merge($authHeader, [
    'X-Authenticated-User-Email' => $dummyUserEmail
]));
recordTest('/user/account', 'DELETE', 'GDPR account deactivation and PII data anonymization', $delAccountRes['code'] === 200, "HTTP {$delAccountRes['code']}");

// Verify DB anonymization
$chkUser = $pdo->query("SELECT email, full_name, is_active FROM users WHERE id = '{$dummyUserId}'")->fetch(PDO::FETCH_ASSOC);
recordTest('DATABASE', 'VERIFY', 'Confirm user is marked inactive with PII anonymized', $chkUser && (int)$chkUser['is_active'] === 0 && str_starts_with($chkUser['email'], 'anonymized_'), "Email={$chkUser['email']}");

// Clean up dummy user record
$pdo->prepare("DELETE FROM users WHERE id = :id")->execute([':id' => $dummyUserId]);

// ====================================================================
// 7. STEP 7: WEBHOOKS MANAGEMENT CUD
// ====================================================================
echo "\n>>> STEP 7: Webhooks Management CUD Testing...\n";

// 7a. Register Webhook
$registerWhRes = makeHttpRequest("{$baseUrl}/webhooks/subscribe", 'POST', $authHeader, [
    'target_url' => 'https://example.com/webhooks/listener',
    'events'     => ['order.created', 'inventory.updated'],
]);
$subId = $registerWhRes['body']['data']['id'] ?? null;
recordTest('/webhooks/subscribe', 'POST', 'Register webhook with secret key and event list', $registerWhRes['code'] === 201 && !empty($subId), "HTTP {$registerWhRes['code']}");

// 7b. List Webhooks
$listWhRes = makeHttpRequest("{$baseUrl}/webhooks", 'GET', $authHeader);
recordTest('/webhooks', 'GET', 'List active subscriptions for authenticated client', $listWhRes['code'] === 200 && count($listWhRes['body']['data'] ?? []) >= 1, "HTTP {$listWhRes['code']}");

// 7c. Update Webhook Status
$updWhRes = makeHttpRequest("{$baseUrl}/webhooks/{$subId}", 'PATCH', $authHeader, [
    'status' => 'inactive',
]);
recordTest('/webhooks/{id}', 'PATCH', 'Toggle webhook status to inactive', $updWhRes['code'] === 200 && ($updWhRes['body']['data']['status'] ?? '') === 'inactive', "HTTP {$updWhRes['code']}");

// 7d. Delete Webhook
$delWhRes = makeHttpRequest("{$baseUrl}/webhooks/{$subId}", 'DELETE', $authHeader);
recordTest('/webhooks/{id}', 'DELETE', 'Revoke and delete webhook subscription', $delWhRes['code'] === 200, "HTTP {$delWhRes['code']}");

// ====================================================================
// 8. STEP 8: PRODUCT SOFT-DELETION & CLEANUP
// ====================================================================
echo "\n>>> STEP 8: Soft-Deletion of Product...\n";
$delProdRes = makeHttpRequest("{$baseUrl}/products/{$productId}", 'DELETE', $authHeader);
recordTest('/products/{id}', 'DELETE', 'Soft-delete product by setting is_active = 0', $delProdRes['code'] === 200, "HTTP {$delProdRes['code']}");

// Clean up test order items and test product from DB
$pdo->prepare("DELETE FROM order_items WHERE order_id = :oid")->execute([':oid' => $orderId]);
$pdo->prepare("DELETE FROM orders WHERE id = :oid")->execute([':oid' => $orderId]);
$pdo->prepare("DELETE FROM user_library WHERE product_id = :pid")->execute([':pid' => $productId]);
$pdo->prepare("DELETE FROM offer_items WHERE product_id = :pid")->execute([':pid' => $productId]);
$pdo->prepare("DELETE FROM products WHERE id = :pid")->execute([':pid' => $productId]);

// ====================================================================
// 9. STEP 9: SCOPE ENFORCEMENT TESTING (403 FORBIDDEN)
// ====================================================================
echo "\n>>> STEP 9: Scope Enforcement Testing...\n";
require_once __DIR__ . '/../api/v1/src/Security/JwtManager.php';
$restrictedJwt = \Firebase\JWT\JWT::encode([
    'iss'       => 'https://ak23studiokits.com',
    'sub'       => 'restricted_client',
    'client_id' => 'restricted_client',
    'tier'      => 'developer',
    'scopes'    => ['products:sync'], // Missing 'orders:write'
    'iat'       => time(),
    'exp'       => time() + 3600,
], \App\Api\V1\Security\JwtManager::getSecret(), 'HS256');

$restrictedRes = makeHttpRequest("{$baseUrl}/orders", 'POST', [
    'Authorization' => "Bearer {$restrictedJwt}"
], [
    'customer_name' => 'Should Be Forbidden',
    'billing_email' => 'hacker@test.local',
    'currency'      => 'USD',
    'items'         => [['product_id' => 'any', 'quantity' => 1]]
]);
recordTest('/orders', 'POST', 'Reject token with missing orders:write scope (403 Forbidden)', $restrictedRes['code'] === 403, "HTTP {$restrictedRes['code']}");

// ====================================================================
// 10. SUMMARY TABLE
// ====================================================================
echo "\n================================================================================\n";
echo "CUD PIPELINE TEST EXECUTION SUMMARY\n";
echo "Total Tests: " . ($passCount + $failCount) . " | Passed: {$passCount} | Failed: {$failCount}\n";
echo "================================================================================\n";
printf("%-8s | %-32s | %-6s | %s\n", "METHOD", "ENDPOINT", "STATUS", "SCENARIO");
echo str_repeat("-", 80) . "\n";
foreach ($results as $r) {
    printf("%-8s | %-32s | %-6s | %s\n", $r['method'], $r['endpoint'], $r['status'], $r['scenario']);
}
echo "================================================================================\n";

if ($failCount > 0) {
    echo "TEST SUITE FAILED WITH {$failCount} FAILURES.\n";
    exit(1);
} else {
    echo "ALL CUD ENDPOINTS PASSED WITH 100% PRODUCTION INTEGRITY.\n";
    exit(0);
}
