<?php
declare(strict_types=1);

namespace App\Api\V1\Services;

use App\Api\V1\Database\Database;
use PDO;
use Throwable;

/**
 * Real-Time Webhook Engine & Dispatcher
 * Dispatches cryptographically signed HMAC-SHA256 event payloads to registered webhooks.
 */
class WebhookDispatcher
{
    private const CONNECT_TIMEOUT_SECONDS = 3;
    private const TOTAL_TIMEOUT_SECONDS = 5;

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Dispatch an event to all matching active webhook subscriptions
     *
     * @param string $eventType e.g. 'order.created', 'review.approved', 'affiliate.balance_updated'
     * @param array $eventData Payload data
     * @return array Array of dispatch delivery results
     */
    public function dispatch(string $eventType, array $eventData): array
    {
        $stmt = $this->db->prepare("
            SELECT id, client_id, target_url, events, secret_key 
            FROM webhook_subscriptions 
            WHERE status = 'active'
        ");
        $stmt->execute();
        $subscriptions = $stmt->fetchAll();

        $results = [];
        $eventId = 'evt_' . bin2hex(random_bytes(12));
        $timestamp = gmdate('Y-m-d\TH:i:s\Z');

        $envelope = [
            'id'        => $eventId,
            'event'     => $eventType,
            'timestamp' => $timestamp,
            'data'      => $eventData,
        ];

        $jsonPayload = json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        foreach ($subscriptions as $sub) {
            $events = json_decode((string)$sub['events'], true);
            if (!is_array($events)) {
                $events = [];
            }

            // Check if subscription listens to this event or wildcard '*'
            if (!in_array('*', $events, true) && !in_array($eventType, $events, true)) {
                continue;
            }

            $delivery = $this->sendWebhook(
                (int)$sub['id'],
                (string)$sub['target_url'],
                (string)$sub['secret_key'],
                $eventType,
                $jsonPayload
            );

            $results[] = [
                'subscription_id' => $sub['id'],
                'client_id'       => $sub['client_id'],
                'target_url'      => $sub['target_url'],
                'success'         => $delivery['success'],
                'http_status'     => $delivery['http_status'],
                'error'           => $delivery['error'] ?? null,
            ];
        }

        return $results;
    }

    /**
     * Send HTTP POST to target URL with HMAC-SHA256 signature and strict 3s connection timeout
     */
    private function sendWebhook(
        int $subscriptionId,
        string $targetUrl,
        string $secretKey,
        string $eventType,
        string $jsonPayload
    ): array {
        // Compute cryptographic HMAC-SHA256 signature for non-repudiation
        $signature = hash_hmac('sha256', $jsonPayload, $secretKey);

        $headers = [
            'Content-Type: application/json',
            "X-AK23-Webhook-Signature: {$signature}",
            "X-AK23-Webhook-Event: {$eventType}",
            'User-Agent: AK23-Webhook-Engine/1.0',
        ];

        $ch = curl_init($targetUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST            => true,
            CURLOPT_POSTFIELDS      => $jsonPayload,
            CURLOPT_HTTPHEADER      => $headers,
            CURLOPT_RETURNTRANSFER  => true,
            CURLOPT_CONNECTTIMEOUT  => self::CONNECT_TIMEOUT_SECONDS, // Strict 3s connection timeout
            CURLOPT_TIMEOUT         => self::TOTAL_TIMEOUT_SECONDS,   // Prevent hanging PHP worker threads
            CURLOPT_SSL_VERIFYPEER  => false,                         // Allows staging & local test certificates
            CURLOPT_FOLLOWLOCATION  => false,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        $success = ($httpCode >= 200 && $httpCode < 300);

        // Update database delivery stats
        try {
            if ($success) {
                $upd = $this->db->prepare("
                    UPDATE webhook_subscriptions 
                    SET last_dispatched_at = NOW(), failure_count = 0 
                    WHERE id = :id
                ");
                $upd->execute([':id' => $subscriptionId]);
            } else {
                $upd = $this->db->prepare("
                    UPDATE webhook_subscriptions 
                    SET last_dispatched_at = NOW(), failure_count = failure_count + 1 
                    WHERE id = :id
                ");
                $upd->execute([':id' => $subscriptionId]);
            }
        } catch (Throwable $e) {
            error_log("Webhook stats update error: " . $e->getMessage());
        }

        return [
            'success'     => $success,
            'http_status' => $httpCode,
            'error'       => $success ? null : ($curlError ?: "HTTP Status {$httpCode}"),
            'response'    => $response,
        ];
    }

    /**
     * Register a new webhook subscription
     */
    public function subscribe(string $clientId, string $targetUrl, array $events, ?string $secretKey = null): array
    {
        $secretKey = $secretKey ?? bin2hex(random_bytes(24));

        $stmt = $this->db->prepare("
            INSERT INTO webhook_subscriptions (client_id, target_url, events, secret_key, status)
            VALUES (:client_id, :target_url, :events, :secret_key, 'active')
        ");
        $stmt->execute([
            ':client_id'  => $clientId,
            ':target_url' => $targetUrl,
            ':events'     => json_encode($events, JSON_UNESCAPED_SLASHES),
            ':secret_key' => $secretKey,
        ]);

        $id = (int)$this->db->lastInsertId();

        return [
            'id'         => $id,
            'client_id'  => $clientId,
            'target_url' => $targetUrl,
            'events'     => $events,
            'secret_key' => $secretKey,
            'status'     => 'active',
        ];
    }

    /**
     * Verify incoming webhook signature on receiving side
     */
    public static function verifySignature(string $payload, string $receivedSignature, string $secretKey): bool
    {
        $computed = hash_hmac('sha256', $payload, $secretKey);
        return hash_equals($computed, $receivedSignature);
    }
}
