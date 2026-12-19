<?php
declare(strict_types=1);

namespace App\Api\V1\Services;

use Selcom\ApigwClient\Client;

if (!class_exists(Client::class, false) && file_exists(__DIR__ . '/Selcom/Client.php')) {
    require_once __DIR__ . '/Selcom/Client.php';
}

/**
 * Selcom API Gateway Client Wrapper (API v1 Core)
 */
class SelcomClient
{
    private Client $client;

    public function __construct(string $apiKey, string $apiSecret, string $baseUrl)
    {
        $baseUrl = rtrim($baseUrl, '/');
        if (str_ends_with($baseUrl, '/v1')) {
            $baseUrl = substr($baseUrl, 0, -3);
        }
        $this->client = new Client($baseUrl, $apiKey, $apiSecret);
    }

    private function post(string $path, array $payload): ?array
    {
        return $this->client->postFunc($path, $payload);
    }

    private function get(string $path, array $params): ?array
    {
        return $this->client->getFunc($path, $params);
    }

    private function delete(string $path, array $params): ?array
    {
        return $this->client->deleteFunc($path, $params);
    }

    public function createOrder(array $payload): ?array
    {
        return $this->post('/v1/checkout/create-order', $payload);
    }

    public function createOrderMinimal(array $payload): ?array
    {
        return $this->post('/v1/checkout/create-order-minimal', $payload);
    }

    public function cancelOrder(string $orderId): ?array
    {
        return $this->delete('/v1/checkout/cancel-order', ['order_id' => $orderId]);
    }

    public function getOrderStatus(string $orderId): ?array
    {
        return $this->get('/v1/checkout/order-status', ['order_id' => $orderId]);
    }

    public function listOrders(string $fromdate, string $todate): ?array
    {
        return $this->get('/v1/checkout/list-orders', [
            'fromdate' => $fromdate,
            'todate'   => $todate,
        ]);
    }

    public function cardPayment(array $payload): ?array
    {
        return $this->post('/v1/checkout/card-payment', $payload);
    }

    public function walletPayment(array $payload): ?array
    {
        return $this->post('/v1/checkout/wallet-payment', $payload);
    }

    public function selcompesaPayment(array $payload): ?array
    {
        return $this->post('/v1/checkout/selcompesa-payment', $payload);
    }

    public function walletPushUssd(array $payload): ?array
    {
        return $this->post('/v1/wallet/pushussd', $payload);
    }

    public function c2bPush(array $payload): ?array
    {
        if (isset($payload['phone']) && !isset($payload['msisdn'])) {
            $payload['msisdn'] = $payload['phone'];
        }
        return $this->walletPushUssd($payload) ?? $this->createOrderMinimal($payload);
    }

    public function c2bQuery(array $params): ?array
    {
        $orderId = (string)($params['order_id'] ?? $params['transid'] ?? '');
        if ($orderId !== '') {
            return $this->getOrderStatus($orderId);
        }
        return $this->get('/v1/checkout/order-status', $params);
    }

    public function getFloatBalance(string $vendor, string $pin, string $transId): ?array
    {
        return $this->get('/v1/float/balance', [
            'vendor'  => $vendor,
            'pin'     => $pin,
            'transid' => $transId,
        ]);
    }
}

if (!class_exists('SelcomClient', false)) {
    class_alias(SelcomClient::class, 'SelcomClient');
}
