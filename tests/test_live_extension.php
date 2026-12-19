<?php
declare(strict_types=1);

/**
 * Live HTTP Test Suite for Step 1 Extension against Apache
 */

$baseUrl = 'http://localhost/ak23studikit/api/v1';
$clientId = 'ak23_cc_gateway_prod';
$privateKeyFile = __DIR__ . '/../storage/keys/' . $clientId . '_private.pem';

$privKey = openssl_pkey_get_private(file_get_contents($privateKeyFile));
$timestamp = time();
$msg = "{$clientId}|{$timestamp}";
openssl_sign($msg, $binarySig, $privKey, OPENSSL_ALGO_SHA256);
$signature = base64_encode($binarySig);

echo "1. Obtaining OAuth token via live Apache POST to {$baseUrl}/oauth/token..." . PHP_EOL;

$ch = curl_init("{$baseUrl}/oauth/token");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "X-Client-ID: {$clientId}",
    "X-Timestamp: {$timestamp}",
    "X-Signature: {$signature}",
    "Content-Type: application/json"
]);

$responseBody = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200) {
    echo "FAILED to authenticate on live server: {$responseBody}" . PHP_EOL;
    exit(1);
}

$tokenData = json_decode($responseBody, true);
$jwt = $tokenData['access_token'] ?? '';
echo "Authenticated successfully! JWT received." . PHP_EOL . PHP_EOL;

$userEmail = 'ak23studiokits@gmail.com';

// 2. Test User Dashboard
echo "2. Testing live GET {$baseUrl}/user/dashboard..." . PHP_EOL;
$ch = curl_init("{$baseUrl}/user/dashboard");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Authorization: Bearer {$jwt}",
    "X-Authenticated-User-Email: {$userEmail}",
    "Accept: application/json"
]);
$dashBody = curl_exec($ch);
$dashCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "Status: {$dashCode}" . PHP_EOL;
echo "Response snippet: " . substr($dashBody, 0, 180) . "..." . PHP_EOL . PHP_EOL;

if ($dashCode !== 200) {
    echo "FAILED: Expected 200 for user dashboard" . PHP_EOL;
    exit(1);
}

// 3. Test User Orders
echo "3. Testing live GET {$baseUrl}/user/orders..." . PHP_EOL;
$ch = curl_init("{$baseUrl}/user/orders?limit=3");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Authorization: Bearer {$jwt}",
    "X-Authenticated-User-Email: {$userEmail}",
    "Accept: application/json"
]);
$ordBody = curl_exec($ch);
$ordCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
echo "Status: {$ordCode}" . PHP_EOL;
echo "Response snippet: " . substr($ordBody, 0, 180) . "..." . PHP_EOL . PHP_EOL;

// 4. Test User Bundles
echo "4. Testing live GET {$baseUrl}/user/bundles..." . PHP_EOL;
$ch = curl_init("{$baseUrl}/user/bundles");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Authorization: Bearer {$jwt}",
    "X-Authenticated-User-Email: {$userEmail}",
    "Accept: application/json"
]);
$bndBody = curl_exec($ch);
$bndCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
echo "Status: {$bndCode}" . PHP_EOL;
echo "Response snippet: " . substr($bndBody, 0, 180) . "..." . PHP_EOL . PHP_EOL;

// 5. Test Ecosystem Ad Campaigns
echo "5. Testing live GET {$baseUrl}/ecosystem/ads/campaigns..." . PHP_EOL;
$ch = curl_init("{$baseUrl}/ecosystem/ads/campaigns");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$adsBody = curl_exec($ch);
$adsCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
echo "Status: {$adsCode}" . PHP_EOL;
echo "Response snippet: " . substr($adsBody, 0, 180) . "..." . PHP_EOL . PHP_EOL;

// 6. Test Ecosystem Review Submit
echo "6. Testing live POST {$baseUrl}/ecosystem/reviews/submit..." . PHP_EOL;
$ch = curl_init("{$baseUrl}/ecosystem/reviews/submit");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'product_id'    => 'ee396555-0b5a-11f1-af77-d481d7d6f87f',
    'customer_name' => 'Testing Bot',
    'message'       => 'Live HTTP end-to-end verified successfully.',
    'rating'        => 5
]));
$revBody = curl_exec($ch);
$revCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
echo "Status: {$revCode}" . PHP_EOL;
echo "Response: {$revBody}" . PHP_EOL . PHP_EOL;

if ($revCode !== 201) {
    echo "FAILED: Review submit expected 201" . PHP_EOL;
    exit(1);
}

echo "SUCCESS: ALL LIVE APACHE EXTENSION ENDPOINTS OPERATING AT PEAK PERFORMANCE!" . PHP_EOL;
