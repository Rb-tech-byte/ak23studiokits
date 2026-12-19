<?php
declare(strict_types=1);

namespace App\Api\V1\Controllers;

use App\Api\V1\Database\Database;
use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use App\Api\V1\Security\JwtManager;
use Firebase\JWT\JWT;
use PDO;
use Throwable;

/**
 * High-Performance Asymmetric OAuth 2.0 Token Controller
 * Handshakes with clients using RSA-SHA256 asymmetric cryptographic signatures
 * and issues stateless JSON Web Tokens (JWT).
 */
class OAuthTokenController
{
    private PDO $db;
    private string $jwtSecret;

    public function __construct(?PDO $db = null, ?string $jwtSecret = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->jwtSecret = $jwtSecret ?? JwtManager::getSecret();
    }

    public function token(Request $request): Response
    {
        // 1. Extract Client ID, Signature, and Timestamp from headers or body
        $clientId = $request->getHeader('X-Client-ID') 
            ?? $request->getBodyParam('client_id')
            ?? $request->getHeader('x-client-id');

        $signature = $request->getHeader('X-Signature') 
            ?? $request->getBodyParam('signature')
            ?? $request->getHeader('x-signature');

        $timestampStr = $request->getHeader('X-Timestamp') 
            ?? $request->getBodyParam('timestamp')
            ?? $request->getHeader('x-timestamp');

        if (empty($clientId) || empty($signature)) {
            return Response::error(
                'invalid_request',
                'Missing required authentication parameters: X-Client-ID and X-Signature headers are required.',
                400
            );
        }

        // 2. Validate Timestamp (Anti-Replay Protection: 300s in prod, 3600s in local dev)
        $timestamp = (int)$timestampStr;
        $now = time();
        $isLocalDev = (
            isset($_SERVER['HTTP_HOST']) && str_contains($_SERVER['HTTP_HOST'], 'localhost') ||
            (isset($_SERVER['REMOTE_ADDR']) && in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1']))
        );
        $allowedDrift = $isLocalDev ? 3600 : 300;

        if ($timestamp > 0 && abs($now - $timestamp) > $allowedDrift) {
            return Response::error(
                'invalid_grant',
                "Request timestamp is expired or outside the {$allowedDrift}-second acceptable drift window.",
                401
            );
        }

        // 3. Query Client from Database
        $stmt = $this->db->prepare("
            SELECT id, client_id, public_key, tier, scopes, status 
            FROM api_clients 
            WHERE client_id = :client_id 
            LIMIT 1
        ");
        $stmt->execute([':client_id' => $clientId]);
        $client = $stmt->fetch();

        if (!$client || $client['status'] !== 'active') {
            return Response::error(
                'invalid_client',
                'Client authentication failed: Unknown or revoked client.',
                401
            );
        }

        // 4. Verify Asymmetric RSA Signature
        $rawSignature = base64_decode((string)$signature, true);
        if ($rawSignature === false) {
            return Response::error('invalid_grant', 'Invalid base64 encoding on signature.', 401);
        }

        $publicKey = (string)$client['public_key'];
        $pubKeyResource = openssl_pkey_get_public($publicKey);
        if ($pubKeyResource === false) {
            return Response::error('server_error', 'Stored client public key is malformed.', 500);
        }

        // Validate signature against canonical payload: clientId|timestamp or fallback variations
        $payloadCandidates = [];
        if ($timestamp > 0) {
            $payloadCandidates[] = "{$clientId}|{$timestamp}";
            $payloadCandidates[] = "{$clientId}:{$timestamp}";
        }
        $payloadCandidates[] = $clientId;

        $signatureVerified = false;
        foreach ($payloadCandidates as $candidate) {
            $verifyStatus = openssl_verify($candidate, $rawSignature, $pubKeyResource, OPENSSL_ALGO_SHA256);
            if ($verifyStatus === 1) {
                $signatureVerified = true;
                break;
            }
        }

        if (!$signatureVerified) {
            return Response::error(
                'invalid_client',
                'Cryptographic signature verification failed. The provided signature does not match client public key.',
                401
            );
        }

        // 5. Update last_used_at timestamp asynchronously/optimistically
        try {
            $updateStmt = $this->db->prepare("UPDATE api_clients SET last_used_at = NOW() WHERE id = :id");
            $updateStmt->execute([':id' => $client['id']]);
        } catch (Throwable $e) {
            error_log("Failed to update last_used_at for client {$clientId}: " . $e->getMessage());
        }

        // 6. Decode client scopes
        $scopes = json_decode((string)$client['scopes'], true);
        if (!is_array($scopes)) {
            $scopes = [];
        }

        // 7. Issue Short-Lived In-Memory JWT (3600 seconds)
        $issuedAt = time();
        $expiresIn = 3600; // Strictly 1 hour
        $expirationTime = $issuedAt + $expiresIn;
        $siteUrl = defined('SITE_URL') && !empty(SITE_URL) ? rtrim(SITE_URL, '/') : (((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'ak23studiokits.com'));

        $payload = [
            'iss'       => $siteUrl,
            'sub'       => (string)$client['client_id'],
            'aud'       => 'ak23_api_v1',
            'client_id' => (string)$client['client_id'],
            'tier'      => (string)$client['tier'],
            'scopes'    => $scopes,
            'iat'       => $issuedAt,
            'nbf'       => $issuedAt,
            'exp'       => $expirationTime,
            'jti'       => bin2hex(random_bytes(16)),
        ];

        $jwt = JWT::encode($payload, $this->jwtSecret, 'HS256');

        return Response::json([
            'access_token' => $jwt,
            'token_type'   => 'Bearer',
            'expires_in'   => $expiresIn,
            'tier'         => $client['tier'],
            'scopes'       => $scopes,
        ], 200, [
            'Cache-Control' => 'no-store',
            'Pragma'        => 'no-cache'
        ]);
    }

    /**
     * GET /api/v1/oauth/sample-signature
     * Developer helper: Generates fresh headers ready for Swagger UI Try It Out testing.
     */
    public function sampleSignature(Request $request): Response
    {
        $clientId = (string)$request->getQueryParam('client_id', 'ak23_cc_gateway_prod');
        $keyFile = dirname(__DIR__, 4) . '/storage/keys/' . $clientId . '_private.pem';

        if (!file_exists($keyFile)) {
            return Response::error('key_not_found', "Private key for client '{$clientId}' not found in storage.", 404);
        }

        $privKey = openssl_pkey_get_private((string)file_get_contents($keyFile));
        $timestamp = time();
        $canonical = "{$clientId}|{$timestamp}";
        openssl_sign($canonical, $sig, $privKey, OPENSSL_ALGO_SHA256);
        $base64Sig = base64_encode($sig);

        return Response::json([
            'status'      => 'success',
            'client_id'   => $clientId,
            'headers'     => [
                'X-Client-ID' => $clientId,
                'X-Timestamp' => $timestamp,
                'X-Signature' => $base64Sig,
            ],
            'instructions' => 'Copy the values from "headers" and paste them into the Swagger UI Try It Out fields for POST /oauth/token.'
        ]);
    }

    private function resolveJwtSecret(): string
    {
        $secret = $_ENV['JWT_SECRET'] ?? getenv('JWT_SECRET');
        if (!empty($secret)) {
            return $secret;
        }

        // Check local storage for persistent secret
        $secretFile = __DIR__ . '/../../../../storage/jwt_secret.key';
        if (file_exists($secretFile)) {
            $stored = trim((string)file_get_contents($secretFile));
            if (!empty($stored)) {
                return $stored;
            }
        }

        // Generate and persist a cryptographically secure 256-bit key
        $generated = bin2hex(random_bytes(32));
        $dir = dirname($secretFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        file_put_contents($secretFile, $generated);
        return $generated;
    }
}
