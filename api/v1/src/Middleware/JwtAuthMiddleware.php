<?php
declare(strict_types=1);

namespace App\Api\V1\Middleware;

use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use App\Api\V1\Security\JwtManager;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\SignatureInvalidException;
use Throwable;

/**
 * High-Performance In-Memory JWT Authentication & Authorization Middleware
 * Completely bypasses database queries for zero overhead token validation.
 */
class JwtAuthMiddleware implements MiddlewareInterface
{
    private array $requiredScopes;
    private ?string $requiredTier;
    private string $jwtSecret;
    private bool $isOptional;

    public function __construct(
        array $requiredScopes = [],
        ?string $requiredTier = null,
        ?string $jwtSecret = null,
        bool $isOptional = false
    ) {
        $this->requiredScopes = $requiredScopes;
        $this->requiredTier = $requiredTier;
        $this->jwtSecret = $jwtSecret ?? JwtManager::getSecret();
        $this->isOptional = $isOptional;
    }

    public function handle(Request $request, callable $next): Response
    {
        // 1. Fast-path CORS preflight bypass
        if ($request->getMethod() === 'OPTIONS') {
            return $this->handleCorsPreflight();
        }

        // 2. Extract Authorization Bearer header, Cookie token, or active Session
        $jwtToken = null;
        $authHeader = $request->getHeader('Authorization') 
            ?? $request->getHeader('authorization');

        if (!empty($authHeader) && preg_match('/^Bearer\s+(.+)$/i', (string)$authHeader, $matches)) {
            $jwtToken = trim($matches[1]);
        } elseif (!empty($_COOKIE['ak23_token'])) {
            $jwtToken = trim($_COOKIE['ak23_token']);
        }

        $claims = [];

        if (!empty($jwtToken)) {
            // 3. Cryptographically validate JWT signature and exp in memory
            try {
                $decoded = JWT::decode($jwtToken, new Key($this->jwtSecret, 'HS256'));
                $claims = (array)$decoded;
            } catch (ExpiredException $e) {
                if ($this->isOptional) {
                    return $next($request);
                }
                return Response::error(
                    'token_expired',
                    'The access token provided has expired. Please re-authenticate.',
                    401
                );
            } catch (SignatureInvalidException $e) {
                if ($this->isOptional) {
                    return $next($request);
                }
                return Response::error(
                    'invalid_signature',
                    'The token signature is invalid or corrupted.',
                    401
                );
            } catch (Throwable $e) {
                if ($this->isOptional) {
                    return $next($request);
                }
                return Response::error(
                    'invalid_token',
                    'Token verification failed: ' . $e->getMessage(),
                    401
                );
            }
        } else {
            // Check PHP Session as fallback
            if (session_status() !== PHP_SESSION_ACTIVE) {
                @session_start();
            }
            $sessionUserId = $_SESSION['ak23_user_id'] ?? $_SESSION['user_id'] ?? $_SESSION['admin_user_id'] ?? null;
            if (!empty($sessionUserId)) {
                $claims = [
                    'sub'   => (string)$sessionUserId,
                    'email' => (string)($_SESSION['user_email'] ?? $_SESSION['admin_email'] ?? ''),
                    'role'  => (string)($_SESSION['user_role'] ?? (!empty($_SESSION['admin_logged_in']) ? 'admin' : 'user')),
                    'scopes' => ['*'],
                ];
            } elseif ($this->isOptional) {
                return $next($request);
            } else {
                return Response::error(
                    'unauthorized',
                    'Authentication required. Please provide a Bearer token or log in.',
                    401
                );
            }
        }

        // 4. Verify Granted Scopes
        $grantedScopes = [];
        if (isset($claims['scopes'])) {
            $rawScopes = is_array($claims['scopes']) ? $claims['scopes'] : (array)$claims['scopes'];
            foreach ($rawScopes as $s) {
                $grantedScopes[] = $s;
                // Scope alias mapping (e.g. read:user <-> users:read)
                if ($s === 'read:user') $grantedScopes[] = 'users:read';
                if ($s === 'write:user') $grantedScopes[] = 'users:write';
                if ($s === 'read:orders') $grantedScopes[] = 'orders:read';
                if ($s === 'write:orders') $grantedScopes[] = 'orders:write';
                if ($s === 'read:products') $grantedScopes[] = 'products:read';
                if ($s === 'write:products') $grantedScopes[] = 'products:write';
            }
        }

        // Standard logged in users automatically have basic user-level scopes
        if (!empty($claims['sub'])) {
            $grantedScopes[] = 'users:read';
            $grantedScopes[] = 'users:write';
            $grantedScopes[] = 'orders:read';
            $grantedScopes[] = 'orders:write';
            $grantedScopes[] = 'products:read';
        }

        // Admin roles and Command Center tier grant full administrative access
        $userRole = strtolower((string)($claims['role'] ?? ''));
        $tokenTier = (string)($claims['tier'] ?? 'developer');
        if (in_array($userRole, ['admin', 'super_admin', 'superadmin'], true) || $tokenTier === 'command_center') {
            $grantedScopes[] = '*';
            $grantedScopes[] = 'admin';
        }

        if (!empty($this->requiredScopes)) {
            $isSuperScope = in_array('*', $grantedScopes, true) || in_array('admin', $grantedScopes, true);
            if (!$isSuperScope) {
                $missingScopes = [];
                foreach ($this->requiredScopes as $scope) {
                    if (!in_array($scope, $grantedScopes, true)) {
                        $missingScopes[] = $scope;
                    }
                }

                if (!empty($missingScopes)) {
                    return Response::error(
                        'insufficient_scope',
                        'Access denied. The token does not have the required scope privileges.',
                        403,
                        [
                            'missing_scopes'  => $missingScopes,
                            'required_scopes' => $this->requiredScopes,
                            'granted_scopes'  => $grantedScopes,
                        ]
                    );
                }
            }
        }

        // 5. Verify Tier Access if restricted
        $tokenTier = (string)($claims['tier'] ?? 'developer');
        if ($this->requiredTier !== null && $tokenTier !== $this->requiredTier) {
            return Response::error(
                'insufficient_tier',
                "Access restricted to '{$this->requiredTier}' tier accounts.",
                403,
                [
                    'required_tier' => $this->requiredTier,
                    'client_tier'   => $tokenTier,
                ]
            );
        }

        // 6. Enrich Request with verified token context
        $request = $request->withAttribute('jwt_claims', $claims)
            ->withAttribute('client_id', $claims['client_id'] ?? $claims['sub'] ?? null)
            ->withAttribute('client_tier', $tokenTier)
            ->withAttribute('client_scopes', $grantedScopes);

        // 7. Proceed through downstream pipeline to Controller
        $response = $next($request);

        // Ensure CORS headers are present on downstream responses
        return $this->attachCorsHeaders($response);
    }

    private function handleCorsPreflight(): Response
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
        return new Response(200, [
            'Access-Control-Allow-Origin'      => $origin,
            'Access-Control-Allow-Methods'     => 'GET, POST, PUT, DELETE, OPTIONS',
            'Access-Control-Allow-Headers'     => 'Content-Type, Authorization, X-Client-ID, X-Signature, X-Timestamp',
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Max-Age'           => '86400',
            'Content-Length'                   => '0',
        ], '');
    }

    private function attachCorsHeaders(Response $response): Response
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
        return $response
            ->withHeader('Access-Control-Allow-Origin', $origin)
            ->withHeader('Access-Control-Allow-Credentials', 'true');
    }

    private function resolveJwtSecret(): string
    {
        $secret = $_ENV['JWT_SECRET'] ?? getenv('JWT_SECRET');
        if (!empty($secret)) {
            return $secret;
        }

        $secretFile = __DIR__ . '/../../../../storage/jwt_secret.key';
        if (file_exists($secretFile)) {
            $stored = trim((string)file_get_contents($secretFile));
            if (!empty($stored)) {
                return $stored;
            }
        }

        // Fallback default
        return 'ak23_secure_in_memory_jwt_default_key_production_stage_2026';
    }
}
