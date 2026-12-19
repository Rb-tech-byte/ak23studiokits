<?php
require_once __DIR__ . '/../api/v1/src/Database/Database.php';
$pdo = \App\Api\V1\Database\Database::getConnection();

$allScopes = [
    'products:sync',
    'orders:sync',
    'orders:write',
    'inventory:read',
    'users:read',
    'users:write',
    'products:write',
    'bundles:write',
    'discounts:write',
    'webhooks:manage',
    'ecosystem:write',
];

$stmt = $pdo->prepare("SELECT id, client_id, scopes FROM api_clients WHERE client_id = 'ak23_cc_gateway_prod'");
$stmt->execute();
$client = $stmt->fetch(PDO::FETCH_ASSOC);

if ($client) {
    $existingScopes = json_decode($client['scopes'] ?? '[]', true) ?: [];
    $merged = array_values(array_unique(array_merge($existingScopes, $allScopes)));
    $upd = $pdo->prepare("UPDATE api_clients SET scopes = :scopes WHERE client_id = 'ak23_cc_gateway_prod'");
    $upd->execute([':scopes' => json_encode($merged)]);
    echo "Updated scopes for ak23_cc_gateway_prod:\n";
    print_r($merged);
} else {
    echo "Client ak23_cc_gateway_prod not found.\n";
}
