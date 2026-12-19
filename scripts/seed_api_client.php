<?php
declare(strict_types=1);

/**
 * Seed API Client utility for AK23 Studio Kits
 * Generates an RSA 2048-bit keypair and registers a test client in `api_clients`.
 */

require_once __DIR__ . '/../api/config.php';

echo "=== AK23 API Client Registration & RSA Key Generator ===" . PHP_EOL;

$clientId = $argv[1] ?? 'ak23_cc_gateway_prod';
$tier = $argv[2] ?? 'command_center';
$scopes = ['products:sync', 'orders:sync', 'orders:write', 'inventory:read', 'users:read', 'ecosystem:write'];

// Locate openssl.cnf on Windows if necessary
$opensslCnf = getenv('OPENSSL_CONF');
if (!$opensslCnf || !file_exists($opensslCnf)) {
    $candidates = [
        dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf',
        'C:/wamp64/bin/php/php8.3.28/extras/ssl/openssl.cnf',
        'C:/wamp64/bin/apache/apache2.4.65/conf/openssl.cnf',
    ];
    foreach ($candidates as $cand) {
        if (file_exists($cand)) {
            $opensslCnf = $cand;
            putenv("OPENSSL_CONF={$cand}");
            break;
        }
    }
}

// 1. Generate RSA 2048-bit keypair
$config = [
    "digest_alg" => "sha256",
    "private_key_bits" => 2048,
    "private_key_type" => OPENSSL_KEYTYPE_RSA,
];
if ($opensslCnf && file_exists($opensslCnf)) {
    $config['config'] = $opensslCnf;
}

$res = openssl_pkey_new($config);
if ($res === false) {
    echo "ERROR: Failed to generate private key: " . openssl_error_string() . PHP_EOL;
    exit(1);
}

// Extract private key
$exportSuccess = openssl_pkey_export($res, $privateKey, null, $config);
if (!$exportSuccess) {
    echo "ERROR: Failed to export private key: " . openssl_error_string() . PHP_EOL;
    exit(1);
}

// Extract public key
$details = openssl_pkey_get_details($res);
$publicKey = $details['key'];

// 2. Insert or update in database
global $pdo;
$stmt = $pdo->prepare("
    INSERT INTO api_clients (client_id, public_key, tier, scopes, status)
    VALUES (:client_id, :public_key, :tier, :scopes, 'active')
    ON DUPLICATE KEY UPDATE
        public_key = VALUES(public_key),
        tier = VALUES(tier),
        scopes = VALUES(scopes),
        status = 'active',
        last_used_at = NULL
");

$stmt->execute([
    ':client_id' => $clientId,
    ':public_key' => $publicKey,
    ':tier' => $tier,
    ':scopes' => json_encode($scopes, JSON_UNESCAPED_SLASHES)
]);

// 3. Save private key to local file for test / integration usage
$keyDir = __DIR__ . '/../storage/keys';
if (!is_dir($keyDir)) {
    mkdir($keyDir, 0700, true);
}
$privateKeyPath = $keyDir . '/' . $clientId . '_private.pem';
$publicKeyPath = $keyDir . '/' . $clientId . '_public.pem';
file_put_contents($privateKeyPath, $privateKey);
file_put_contents($publicKeyPath, $publicKey);

echo "Client registered successfully!" . PHP_EOL;
echo "Client ID:    " . $clientId . PHP_EOL;
echo "Tier:         " . $tier . PHP_EOL;
echo "Scopes:       " . json_encode($scopes) . PHP_EOL;
echo "Private Key:  " . $privateKeyPath . PHP_EOL;
echo "Public Key:   " . $publicKeyPath . PHP_EOL;
echo PHP_EOL . "Sample Public Key:" . PHP_EOL . $publicKey . PHP_EOL;
