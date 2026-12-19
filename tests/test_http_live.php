<?php
declare(strict_types=1);

/**
 * Live HTTP cURL Integration Test against Apache
 */

$baseUrl = 'http://localhost/ak23studikit/api/v1';
$clientId = 'ak23_cc_gateway_prod';
$privateKeyFile = __DIR__ . '/../storage/keys/' . $clientId . '_private.pem';

$privKey = openssl_pkey_get_private(file_get_contents($privateKeyFile));
$timestamp = time();
$msg = "{$clientId}|{$timestamp}";
openssl_sign($msg, $binarySig, $privKey, OPENSSL_ALGO_SHA256);
$signature = base64_encode($binarySig);

echo "1. Performing live HTTP POST to {$baseUrl}/oauth/token..." . PHP_EOL;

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

echo "HTTP Status: {$httpCode}" . PHP_EOL;
echo "Response: {$responseBody}" . PHP_EOL . PHP_EOL;

if ($httpCode !== 200) {
    echo "FAILED: Expected 200 from live server." . PHP_EOL;
    exit(1);
}

$tokenData = json_decode($responseBody, true);
$accessToken = $tokenData['access_token'] ?? '';

echo "2. Performing live HTTP GET to {$baseUrl}/sync/products?limit=3&page=1 with Bearer Token..." . PHP_EOL;

$ch = curl_init("{$baseUrl}/sync/products?limit=3&page=1");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Authorization: Bearer {$accessToken}",
    "Accept: application/json"
]);

$syncBody = curl_exec($ch);
$syncCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Status: {$syncCode}" . PHP_EOL;
echo "Response: {$syncBody}" . PHP_EOL . PHP_EOL;

if ($syncCode !== 200) {
    echo "FAILED: Expected 200 from live sync route." . PHP_EOL;
    exit(1);
}

echo "SUCCESS: Live Apache HTTP test passed with flying colors!" . PHP_EOL;
