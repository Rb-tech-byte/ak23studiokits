<?php
declare(strict_types=1);

/**
 * Swagger UI Live Credentials Generator for AK23 Studio Kits
 * Run: php scripts/generate_swagger_creds.php
 */

$clientId = $argv[1] ?? 'ak23_cc_gateway_prod';
$keyFile = __DIR__ . '/../storage/keys/' . $clientId . '_private.pem';

if (!file_exists($keyFile)) {
    echo "ERROR: Private key not found at {$keyFile}" . PHP_EOL;
    exit(1);
}

$privKey = openssl_pkey_get_private((string)file_get_contents($keyFile));
$timestamp = time();
$canonical = "{$clientId}|{$timestamp}";
openssl_sign($canonical, $sig, $privKey, OPENSSL_ALGO_SHA256);
$base64Sig = base64_encode($sig);

echo "=================================================================" . PHP_EOL;
echo "  SWAGGER UI COPY-PASTE CREDENTIALS (POST /oauth/token)          " . PHP_EOL;
echo "=================================================================" . PHP_EOL;
echo "X-Client-ID:  {$clientId}" . PHP_EOL;
echo "X-Timestamp:  {$timestamp}" . PHP_EOL;
echo "X-Signature:  {$base64Sig}" . PHP_EOL;
echo "=================================================================" . PHP_EOL;
