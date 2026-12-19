<?php
declare(strict_types=1);

/**
 * AK23 Studio Kits - Comprehensive Dashboard, Library, Orders, Affiliate, and Settings CRUD Verification Suite
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../api/v1/src/Database/Database.php';

use App\Api\V1\Database\Database;

$baseUrl = 'http://localhost/ak23studikit/api/v1';
$clientId = 'ak23_cc_gateway_prod';
$privKeyPath = __DIR__ . '/../storage/keys/ak23_cc_gateway_prod_private.pem';

echo "================================================================================\n";
echo "AK23 STUDIO KITS - DASHBOARD, LIBRARY, ORDERS, AFFILIATE & SETTINGS CRUD TEST SUITE\n";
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

// Ensure test user exists in DB
$db = Database::getConnection();
$testUserEmail = 'dashboard_tester_' . time() . '@ak23studikit.com';
$testUserId = 'usr_dash_' . bin2hex(random_bytes(6));
$initialPassword = 'OldSecretP@ss123';
$hashedPwd = password_hash($initialPassword, PASSWORD_BCRYPT, ['cost' => 12]);

$db->prepare("
    INSERT INTO users (id, email, password, password_hash, full_name, role, country, city, phone_number, preferred_language, preferred_currency, is_active, created_at, updated_at)
    VALUES (:id, :email, :pwd, :pwd2, 'Dashboard Test User', 'user', 'Tanzania', 'Dar es Salaam', '+255711223344', 'sw', 'TZS', 1, NOW(), NOW())
")->execute([
    ':id' => $testUserId,
    ':email' => $testUserEmail,
    ':pwd' => $hashedPwd,
    ':pwd2' => $hashedPwd,
]);

// Find a valid product for testing library and orders
$prodStmt = $db->query("SELECT id, name, price_usd, price_tzs, stock_quantity FROM products WHERE is_active = 1 LIMIT 1");
$testProduct = $prodStmt->fetch();
if (!$testProduct) {
    echo "Creating a test product...\n";
    $testProductId = 'prod_dash_' . bin2hex(random_bytes(4));
    $db->prepare("
        INSERT INTO products (id, name, slug, price_usd, price_tzs, stock_quantity, is_active, created_at, updated_at)
        VALUES (:id, 'Dashboard Test Product', 'dashboard-test-product', 29.99, 75000.00, 50, 1, NOW(), NOW())
    ")->execute([':id' => $testProductId]);
    $testProduct = ['id' => $testProductId, 'name' => 'Dashboard Test Product', 'price_usd' => 29.99, 'price_tzs' => 75000.00, 'stock_quantity' => 50];
}

// ----------------------------------------------------------------------------
// 1. Authenticate with OAuth 2.0 Asymmetric RSA Handshake
// ----------------------------------------------------------------------------
$privKey = file_get_contents($privKeyPath);
$timestamp = time();
$signPayload = "{$clientId}|{$timestamp}";
$signatureBinary = '';
openssl_sign($signPayload, $signatureBinary, $privKey, OPENSSL_ALGO_SHA256);
$base64Sig = base64_encode($signatureBinary);

$tokenResp = makeHttpRequest("{$baseUrl}/oauth/token", 'POST', [
    'X-Client-ID' => $clientId,
    'X-Timestamp' => (string)$timestamp,
    'X-Signature' => $base64Sig,
]);

$token = $tokenResp['body']['access_token'] ?? null;
recordTest('/oauth/token', 'POST', 'Asymmetric RSA-SHA256 Token Exchange', $tokenResp['code'] === 200 && !empty($token), "Code: {$tokenResp['code']}");

if (!$token) {
    echo "ERROR: Failed to acquire Bearer JWT token. Aborting test.\n";
    exit(1);
}

$authHeaders = [
    'Authorization' => "Bearer {$token}",
    'X-Authenticated-User-Email' => $testUserEmail,
    'X-Authenticated-User-Id' => $testUserId,
];

// ----------------------------------------------------------------------------
// 2. DASHBOARD OVERVIEW (/dashboard)
// ----------------------------------------------------------------------------
$dashResp = makeHttpRequest("{$baseUrl}/dashboard", 'GET', $authHeaders);
recordTest(
    '/dashboard',
    'GET',
    'Fetch User Dashboard Metrics & Aggregations',
    $dashResp['code'] === 200 && isset($dashResp['body']['data']['metrics']),
    "Code: {$dashResp['code']}"
);

// ----------------------------------------------------------------------------
// 3. DASHBOARD DIGITAL LIBRARY CRUD (/dashboard/library)
// ----------------------------------------------------------------------------
// A. Grant Product to Library (POST)
$libPostResp = makeHttpRequest("{$baseUrl}/dashboard/library", 'POST', $authHeaders, [
    'product_id' => $testProduct['id'],
]);
$libId = $libPostResp['body']['data']['library_id'] ?? null;
recordTest(
    '/dashboard/library',
    'POST',
    'Grant / Add Product to User Digital Library',
    $libPostResp['code'] === 201 && !empty($libId),
    "Code: {$libPostResp['code']}"
);

// B. List User Library (GET)
$libListResp = makeHttpRequest("{$baseUrl}/dashboard/library", 'GET', $authHeaders);
$items = $libListResp['body']['data'] ?? [];
$foundLibItem = false;
foreach ($items as $it) {
    if (($it['library_id'] ?? '') === $libId) {
        $foundLibItem = true;
        break;
    }
}
recordTest(
    '/dashboard/library',
    'GET',
    'List User Library Items & Verify Newly Granted Kit',
    $libListResp['code'] === 200 && $foundLibItem,
    "Code: {$libListResp['code']}"
);

// C. Increment Download Counter & Retrieve Download Link (PATCH /download)
$libDownloadResp = makeHttpRequest("{$baseUrl}/dashboard/library/{$libId}/download", 'PATCH', $authHeaders);
$dlCount = $libDownloadResp['body']['data']['download_count'] ?? 0;
recordTest(
    "/dashboard/library/{$libId}/download",
    'PATCH',
    'Increment Download Counter & Return Signed Link',
    $libDownloadResp['code'] === 200 && $dlCount >= 1 && !empty($libDownloadResp['body']['data']['download_url']),
    "Code: {$libDownloadResp['code']}, dlCount: {$dlCount}"
);

// D. Revoke / Remove Item from Library (DELETE)
$libDelResp = makeHttpRequest("{$baseUrl}/dashboard/library/{$libId}", 'DELETE', $authHeaders);
recordTest(
    "/dashboard/library/{$libId}",
    'DELETE',
    'Revoke Digital Product from User Library',
    $libDelResp['code'] === 200 && ($libDelResp['body']['status'] ?? '') === 'success',
    "Code: {$libDelResp['code']}"
);

// ----------------------------------------------------------------------------
// 4. DASHBOARD ORDERS CRUD (/dashboard/orders)
// ----------------------------------------------------------------------------
// A. User Checkout (POST)
$orderPostResp = makeHttpRequest("{$baseUrl}/dashboard/orders", 'POST', $authHeaders, [
    'customer_name' => 'Dashboard Test User',
    'billing_email' => $testUserEmail,
    'currency'      => 'USD',
    'payment_method'=> 'mpesa',
    'phone_number'  => '+255711223344',
    'notes'         => 'Initial test order notes',
    'items'         => [
        [
            'product_id' => $testProduct['id'],
            'quantity'   => 1,
        ]
    ]
]);
$orderId = $orderPostResp['body']['data']['order_id'] ?? null;
recordTest(
    '/dashboard/orders',
    'POST',
    'Create User Order Checkout (Pending Status)',
    $orderPostResp['code'] === 201 && !empty($orderId),
    "Code: {$orderPostResp['code']}"
);

// B. List User Orders (GET)
$ordersListResp = makeHttpRequest("{$baseUrl}/dashboard/orders", 'GET', $authHeaders);
$userOrders = $ordersListResp['body']['data'] ?? [];
$foundOrder = false;
foreach ($userOrders as $o) {
    if (($o['id'] ?? '') === $orderId) {
        $foundOrder = true;
        break;
    }
}
recordTest(
    '/dashboard/orders',
    'GET',
    'List User Purchase History & Verify Created Order',
    $ordersListResp['code'] === 200 && $foundOrder,
    "Code: {$ordersListResp['code']}"
);

// C. Get Single Order Details & Invoice (GET /{id})
$orderGetResp = makeHttpRequest("{$baseUrl}/dashboard/orders/{$orderId}", 'GET', $authHeaders);
recordTest(
    "/dashboard/orders/{$orderId}",
    'GET',
    'Get Order Details, Items & Invoice Breakdown',
    $orderGetResp['code'] === 200 && ($orderGetResp['body']['data']['id'] ?? '') === $orderId && !empty($orderGetResp['body']['data']['items']),
    "Code: {$orderGetResp['code']}"
);

// D. Update Notes/Contact on Pending Order (PATCH /{id})
$orderPatchResp = makeHttpRequest("{$baseUrl}/dashboard/orders/{$orderId}", 'PATCH', $authHeaders, [
    'notes'        => 'Updated instructions for delivery',
    'phone_number' => '+255788990011',
]);
recordTest(
    "/dashboard/orders/{$orderId}",
    'PATCH',
    'Update Notes and Contact on Pending Order',
    $orderPatchResp['code'] === 200 && ($orderPatchResp['body']['status'] ?? '') === 'success',
    "Code: {$orderPatchResp['code']}"
);

// E. Cancel Pending Order & Restore Stock (DELETE /{id})
$orderDelResp = makeHttpRequest("{$baseUrl}/dashboard/orders/{$orderId}", 'DELETE', $authHeaders);
recordTest(
    "/dashboard/orders/{$orderId}",
    'DELETE',
    'Cancel Pending Order & Release Stock to Inventory',
    $orderDelResp['code'] === 200 && ($orderDelResp['body']['data']['payment_status'] ?? '') === 'cancelled',
    "Code: {$orderDelResp['code']}"
);

// ----------------------------------------------------------------------------
// 5. AFFILIATE PROGRAM CRUD (/affiliate)
// ----------------------------------------------------------------------------
// A. Activate Affiliate Account (POST)
$affActivateResp = makeHttpRequest("{$baseUrl}/affiliate", 'POST', $authHeaders, [
    'payout_method'  => 'mpesa',
    'payout_details' => [
        'phone' => '+255755001122',
        'name'  => 'Dashboard Tester Mpesa',
    ]
]);
$affCode = $affActivateResp['body']['data']['affiliate_code'] ?? null;
recordTest(
    '/affiliate',
    'POST',
    'Enroll & Activate User into Affiliate Partner Program',
    $affActivateResp['code'] === 201 && !empty($affCode),
    "Code: {$affActivateResp['code']}"
);

// B. Get Affiliate Profile & Stats (GET)
$affGetResp = makeHttpRequest("{$baseUrl}/affiliate", 'GET', $authHeaders);
recordTest(
    '/affiliate',
    'GET',
    'Fetch Affiliate Profile, Commission Tier & Metrics',
    $affGetResp['code'] === 200 && ($affGetResp['body']['data']['is_affiliate'] ?? false) === true && ($affGetResp['body']['data']['affiliate_code'] ?? '') === $affCode,
    "Code: {$affGetResp['code']}"
);

// C. Update Payout Settings (PATCH)
$affPatchResp = makeHttpRequest("{$baseUrl}/affiliate", 'PATCH', $authHeaders, [
    'payout_method'  => 'airtel_money',
    'payout_details' => [
        'phone' => '+255788334455',
        'name'  => 'Tester Airtel Wallet',
    ]
]);
recordTest(
    '/affiliate',
    'PATCH',
    'Update Payout Method to Airtel Money and Details',
    $affPatchResp['code'] === 200 && ($affPatchResp['body']['data']['payout_method'] ?? '') === 'airtel_money',
    "Code: {$affPatchResp['code']}"
);

// D. Request Commission Payout (POST /affiliate/payout)
// First, inject test pending balance so user can request payout
$db->prepare("UPDATE affiliates SET amount_pending = 50.00 WHERE user_id = :uid")->execute([':uid' => $testUserId]);

$payoutResp = makeHttpRequest("{$baseUrl}/affiliate/payout", 'POST', $authHeaders, [
    'amount'        => 25.00,
    'payout_method' => 'airtel_money',
]);
$payoutId = $payoutResp['body']['data']['payout_id'] ?? null;
$remainingPending = $payoutResp['body']['data']['remaining_pending'] ?? null;
recordTest(
    '/affiliate/payout',
    'POST',
    'Request Commission Payout ($25.00 withdrawal from $50.00 pending balance)',
    $payoutResp['code'] === 201 && !empty($payoutId) && (float)$remainingPending === 25.00,
    "Code: {$payoutResp['code']}, Remaining: {$remainingPending}"
);

// E. Suspend Affiliate Account (DELETE)
$affDelResp = makeHttpRequest("{$baseUrl}/affiliate", 'DELETE', $authHeaders);
recordTest(
    '/affiliate',
    'DELETE',
    'Suspend / Deactivate Affiliate Account',
    $affDelResp['code'] === 200 && ($affDelResp['body']['data']['status'] ?? '') === 'suspended',
    "Code: {$affDelResp['code']}"
);

// ----------------------------------------------------------------------------
// 6. DASHBOARD SETTINGS & PREFERENCES CRUD (/dashboard/settings)
// ----------------------------------------------------------------------------
// A. Get Settings (GET)
$settingsGetResp = makeHttpRequest("{$baseUrl}/dashboard/settings", 'GET', $authHeaders);
recordTest(
    '/dashboard/settings',
    'GET',
    'Get User Settings, Preferences & Security Status',
    $settingsGetResp['code'] === 200 && isset($settingsGetResp['body']['data']['preferences']['preferred_currency']),
    "Code: {$settingsGetResp['code']}"
);

// B. Update Profile Preferences (PUT)
$settingsPutResp = makeHttpRequest("{$baseUrl}/dashboard/settings", 'PUT', $authHeaders, [
    'full_name'          => 'Updated Dashboard Tester',
    'phone_number'       => '+255799887766',
    'preferred_language' => 'en',
    'preferred_currency' => 'USD',
]);
recordTest(
    '/dashboard/settings',
    'PUT',
    'Update Full Profile & Display Preferences (en / USD)',
    $settingsPutResp['code'] === 200 && ($settingsPutResp['body']['status'] ?? '') === 'success',
    "Code: {$settingsPutResp['code']}"
);

// C. Partially Update Profile (PATCH)
$settingsPatchResp = makeHttpRequest("{$baseUrl}/dashboard/settings", 'PATCH', $authHeaders, [
    'city' => 'Arusha',
]);
recordTest(
    '/dashboard/settings',
    'PATCH',
    'Partially Update Profile City',
    $settingsPatchResp['code'] === 200 && ($settingsPatchResp['body']['status'] ?? '') === 'success',
    "Code: {$settingsPatchResp['code']}"
);

// D. Update Account Password (POST /settings/password)
$pwdUpdateResp = makeHttpRequest("{$baseUrl}/dashboard/settings/password", 'POST', $authHeaders, [
    'current_password' => $initialPassword,
    'new_password'     => 'BrandNewStrongP@ss2026!',
]);
recordTest(
    '/dashboard/settings/password',
    'POST',
    'Update Account Password with Bcrypt Verification',
    $pwdUpdateResp['code'] === 200 && ($pwdUpdateResp['body']['status'] ?? '') === 'success',
    "Code: {$pwdUpdateResp['code']}"
);

// E. Reset Preferences to Defaults (DELETE)
$settingsDelResp = makeHttpRequest("{$baseUrl}/dashboard/settings", 'DELETE', $authHeaders);
$resetLang = $settingsDelResp['body']['data']['preferred_language'] ?? null;
$resetCurr = $settingsDelResp['body']['data']['preferred_currency'] ?? null;
recordTest(
    '/dashboard/settings',
    'DELETE',
    'Reset Preferences to System Defaults (sw / TZS)',
    $settingsDelResp['code'] === 200 && $resetLang === 'sw' && $resetCurr === 'TZS',
    "Code: {$settingsDelResp['code']}, lang: {$resetLang}, curr: {$resetCurr}"
);

// Clean up test user & related records
$db->prepare("DELETE FROM affiliate_payouts WHERE affiliate_id IN (SELECT id FROM affiliates WHERE user_id = :uid)")->execute([':uid' => $testUserId]);
$db->prepare("DELETE FROM affiliates WHERE user_id = :uid")->execute([':uid' => $testUserId]);
$db->prepare("DELETE FROM user_library WHERE user_id = :uid")->execute([':uid' => $testUserId]);
$db->prepare("DELETE FROM order_items WHERE order_id IN (SELECT id FROM orders WHERE user_id = :uid)")->execute([':uid' => $testUserId]);
$db->prepare("DELETE FROM orders WHERE user_id = :uid")->execute([':uid' => $testUserId]);
$db->prepare("DELETE FROM users WHERE id = :uid")->execute([':uid' => $testUserId]);

echo "\n================================================================================\n";
echo "TEST RESULTS SUMMARY\n";
echo "Total Tests Run: " . ($passCount + $failCount) . "\n";
echo "Passed: {$passCount}\n";
echo "Failed: {$failCount}\n";
echo "Pass Rate: " . round(($passCount / max(1, $passCount + $failCount)) * 100, 2) . "%\n";
echo "================================================================================\n";

if ($failCount > 0) {
    exit(1);
}
exit(0);
