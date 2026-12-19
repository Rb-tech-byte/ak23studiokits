<?php
declare(strict_types=1);

namespace App\Api\V1\Controllers;

use App\Api\V1\Database\Database;
use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use PDO;

/**
 * Webhooks Management CUD Controller
 * Enables API clients to register, inspect, update, and revoke real-time webhook subscriptions.
 */
class WebhookController
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * GET /api/v1/webhooks
     * Lists all webhook subscriptions registered for the authenticated client.
     */
    public function index(Request $request): Response
    {
        $clientId = $this->resolveClientId($request);

        $stmt = $this->db->prepare("
            SELECT 
                id, 
                client_id, 
                target_url, 
                events, 
                status, 
                created_at, 
                last_dispatched_at, 
                failure_count 
            FROM webhook_subscriptions 
            WHERE client_id = :client_id 
            ORDER BY created_at DESC
        ");
        $stmt->execute([':client_id' => $clientId]);
        $rows = $stmt->fetchAll();

        $formatted = array_map(function (array $row): array {
            $row['id'] = (int)$row['id'];
            $row['failure_count'] = (int)$row['failure_count'];
            $events = json_decode((string)$row['events'], true);
            $row['events'] = is_array($events) ? $events : [];
            return $row;
        }, $rows);

        return Response::json([
            'status'   => 'success',
            'metadata' => [
                'client_id'           => $clientId,
                'total_subscriptions' => count($formatted),
            ],
            'data'     => $formatted,
        ]);
    }

    /**
     * POST /api/v1/webhooks/subscribe
     * Registers a new target URL, generates an HMAC secret key, and saves subscribed events.
     */
    public function subscribe(Request $request): Response
    {
        $clientId = $this->resolveClientId($request);
        $targetUrl = trim((string)($request->getBodyParam('target_url') ?? ''));
        $events = $request->getBodyParam('events');
        $customSecret = $request->getBodyParam('secret_key');

        if (empty($targetUrl)) {
            return Response::error('validation_error', 'Target URL is required.', 422);
        }

        if (!filter_var($targetUrl, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $targetUrl)) {
            return Response::error('invalid_url', 'Target URL must be a valid HTTP or HTTPS URL.', 422);
        }

        if (empty($events) || (!is_array($events) && !is_string($events))) {
            return Response::error('validation_error', 'The events field must be an array of event names or wildcard ["*"].', 422);
        }

        if (is_string($events)) {
            $events = array_map('trim', explode(',', $events));
        }

        $secretKey = !empty($customSecret)
            ? (string)$customSecret
            : 'whsec_' . bin2hex(random_bytes(24));

        $jsonEvents = json_encode(array_values(array_unique($events)), JSON_UNESCAPED_SLASHES);

        $stmt = $this->db->prepare("
            INSERT INTO webhook_subscriptions (
                client_id, target_url, events, secret_key, status, created_at, failure_count
            ) VALUES (
                :client_id, :target_url, :events, :secret_key, 'active', NOW(), 0
            )
        ");

        $stmt->execute([
            ':client_id'  => $clientId,
            ':target_url' => $targetUrl,
            ':events'     => $jsonEvents,
            ':secret_key' => $secretKey,
        ]);

        $subId = (int)$this->db->lastInsertId();

        return Response::json([
            'status'  => 'success',
            'message' => 'Webhook subscription registered successfully. Keep your secret_key safe for signature verification.',
            'data'    => [
                'id'         => $subId,
                'client_id'  => $clientId,
                'target_url' => $targetUrl,
                'events'     => $events,
                'secret_key' => $secretKey,
                'status'     => 'active',
                'created_at' => date('Y-m-d H:i:s'),
            ]
        ], 201);
    }

    /**
     * PUT|PATCH /api/v1/webhooks/{id}
     * Updates an existing webhook endpoint, toggles active/inactive status, or changes events.
     */
    public function update(Request $request): Response
    {
        $clientId = $this->resolveClientId($request);
        $id = (int)($request->getAttribute('id') ?? $request->getQueryParam('id'));

        if ($id <= 0) {
            return Response::error('invalid_id', 'A valid webhook subscription ID is required.', 400);
        }

        $stmt = $this->db->prepare("
            SELECT * FROM webhook_subscriptions 
            WHERE id = :id AND client_id = :client_id 
            LIMIT 1
        ");
        $stmt->execute([':id' => $id, ':client_id' => $clientId]);
        $sub = $stmt->fetch();

        if (!$sub) {
            return Response::error('not_found', "Webhook subscription {$id} not found for this client.", 404);
        }

        $fields = [];
        $params = [':id' => $id, ':client_id' => $clientId];

        if ($request->getBodyParam('target_url') !== null) {
            $newUrl = trim((string)$request->getBodyParam('target_url'));
            if (!filter_var($newUrl, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $newUrl)) {
                return Response::error('invalid_url', 'Target URL must be a valid HTTP or HTTPS URL.', 422);
            }
            $fields[] = "target_url = :target_url";
            $params[':target_url'] = $newUrl;
        }

        if ($request->getBodyParam('events') !== null) {
            $newEvents = $request->getBodyParam('events');
            if (is_string($newEvents)) {
                $newEvents = array_map('trim', explode(',', $newEvents));
            }
            if (!is_array($newEvents) || empty($newEvents)) {
                return Response::error('invalid_events', 'The events field must contain at least one event name.', 422);
            }
            $fields[] = "events = :events";
            $params[':events'] = json_encode(array_values(array_unique($newEvents)), JSON_UNESCAPED_SLASHES);
        }

        if ($request->getBodyParam('status') !== null) {
            $newStatus = strtolower(trim((string)$request->getBodyParam('status')));
            if (!in_array($newStatus, ['active', 'inactive'], true)) {
                return Response::error('invalid_status', 'Status must be active or inactive.', 422);
            }
            $fields[] = "status = :status";
            $params[':status'] = $newStatus;
        }

        if (empty($fields)) {
            return Response::error('empty_payload', 'No valid fields provided to update.', 400);
        }

        $sql = "UPDATE webhook_subscriptions SET " . implode(", ", $fields) . " WHERE id = :id AND client_id = :client_id";
        $updateStmt = $this->db->prepare($sql);
        $updateStmt->execute($params);

        // Fetch refreshed
        $refStmt = $this->db->prepare("SELECT id, client_id, target_url, events, status, created_at, failure_count FROM webhook_subscriptions WHERE id = :id");
        $refStmt->execute([':id' => $id]);
        $updated = $refStmt->fetch();
        $updated['id'] = (int)$updated['id'];
        $updated['failure_count'] = (int)$updated['failure_count'];
        $updated['events'] = json_decode((string)$updated['events'], true) ?: [];

        return Response::json([
            'status'  => 'success',
            'message' => 'Webhook subscription updated successfully.',
            'data'    => $updated,
        ]);
    }

    /**
     * DELETE /api/v1/webhooks/{id}
     * Revokes and removes a webhook subscription.
     */
    public function delete(Request $request): Response
    {
        $clientId = $this->resolveClientId($request);
        $id = (int)($request->getAttribute('id') ?? $request->getQueryParam('id'));

        if ($id <= 0) {
            return Response::error('invalid_id', 'A valid webhook subscription ID is required.', 400);
        }

        $stmt = $this->db->prepare("
            SELECT id FROM webhook_subscriptions 
            WHERE id = :id AND client_id = :client_id 
            LIMIT 1
        ");
        $stmt->execute([':id' => $id, ':client_id' => $clientId]);
        if (!$stmt->fetch()) {
            return Response::error('not_found', "Webhook subscription {$id} not found for this client.", 404);
        }

        $delStmt = $this->db->prepare("DELETE FROM webhook_subscriptions WHERE id = :id AND client_id = :client_id");
        $delStmt->execute([':id' => $id, ':client_id' => $clientId]);

        return Response::json([
            'status'  => 'success',
            'message' => "Webhook subscription {$id} unsubscribed and deleted successfully.",
            'data'    => [
                'id'        => $id,
                'client_id' => $clientId,
            ]
        ]);
    }

    private function resolveClientId(Request $request): string
    {
        $clientId = $request->getAttribute('client_id')
            ?? $request->getHeader('X-Client-ID')
            ?? $request->getHeader('x-client-id');

        if (!empty($clientId)) {
            return trim((string)$clientId);
        }

        return 'ak23_cc_gateway_prod';
    }
}
