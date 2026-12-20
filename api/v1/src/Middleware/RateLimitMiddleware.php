<?php
declare(strict_types=1);

namespace App\Api\V1\Middleware;

use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use App\Api\V1\Security\JwtManager;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * High-Speed Memory-Cached Rate Limiting Middleware
 * Enforces multi-tier velocity profiles early in the request lifecycle.
 */
class RateLimitMiddleware implements MiddlewareInterface
{
    private int $machineLimit;
    private int $ipLimit;
    private int $windowSeconds;
    private string $cacheDir;

    public function __construct(
        int $machineLimit = 5000,
        int $ipLimit = 60,
        int $windowSeconds = 60
    ) {
        $this->machineLimit = $machineLimit;
        $this->ipLimit = $ipLimit;
        $this->windowSeconds = $windowSeconds;
        $this->cacheDir = dirname(__DIR__, 4) . '/storage/cache/ratelimit';
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0755, true);
        }
    }

    public function handle(Request $request, callable $next): Response
    {
        // 1. Fast-path: CORS preflight requests are never rate-limited
        if ($request->getMethod() === 'OPTIONS') {
            return $next($request);
        }

        // 2. Identify connection identifier and limit.
        // Security: Never trust raw unverified X-Client-ID headers or unverified JWT payloads
        // to grant elevated machine rate limits. Only verified signed JWTs or already-authenticated
        // request attributes qualify for the machine tier.
        $clientId = $request->getAttribute('client_id');

        if (empty($clientId)) {
            $authHeader = $request->getHeader('Authorization') ?? $request->getHeader('authorization');
            if (!empty($authHeader) && preg_match('/Bearer\s+(\S+)/i', (string)$authHeader, $matches)) {
                try {
                    $decoded = JWT::decode($matches[1], new Key(JwtManager::getSecret(), 'HS256'));
                    if (!empty($decoded->client_id)) {
                        $clientId = (string)$decoded->client_id;
                    } elseif (!empty($decoded->sub)) {
                        $clientId = (string)$decoded->sub;
                    }
                } catch (\Throwable $e) {
                    // Invalid/expired token — fall through to strict IP-based rate limit
                    $clientId = null;
                }
            }
        }

        if (!empty($clientId)) {
            $identifier = 'client_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string)$clientId);
            $limit = $this->machineLimit;
        } else {
            $remoteIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $identifier = 'ip_' . md5($remoteIp);
            $limit = $this->ipLimit;
        }

        $now = time();
        $currentWindow = (int)floor($now / $this->windowSeconds);
        $windowReset = ($currentWindow + 1) * $this->windowSeconds;
        $key = "rl_{$identifier}_{$currentWindow}";

        // 3. Atomically increment counter via APCu, Redis, or high-speed cache
        $currentCount = $this->incrementCount($key, $this->windowSeconds);

        $remaining = max(0, $limit - $currentCount);
        $retryAfter = max(1, $windowReset - $now);

        // 4. If limit breached, drop immediately with 429 Too Many Requests
        if ($currentCount > $limit) {
            $jsonFlags = JSON_UNESCAPED_SLASHES;
            $appEnv = strtolower((string)($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'production'));
            if ($appEnv !== 'production') {
                $jsonFlags |= JSON_PRETTY_PRINT;
            }
            return new Response(429, [
                'Content-Type'              => 'application/json; charset=UTF-8',
                'Retry-After'               => (string)$retryAfter,
                'X-RateLimit-Limit'         => (string)$limit,
                'X-RateLimit-Remaining'     => '0',
                'X-RateLimit-Reset'         => (string)$windowReset,
                'Access-Control-Allow-Origin' => $_SERVER['HTTP_ORIGIN'] ?? '*',
            ], (string)json_encode([
                'error'       => 'rate_limit_exceeded',
                'message'     => 'Velocity limit exceeded. Too many requests. Please throttle your traffic.',
                'status'      => 429,
                'limit'       => $limit,
                'retry_after' => $retryAfter,
                'timestamp'   => gmdate('Y-m-d\TH:i:s\Z'),
            ], $jsonFlags));
        }

        // 5. Pass downstream to next handler
        $response = $next($request);

        // 6. Attach rate limit tracking headers to response
        return $response
            ->withHeader('X-RateLimit-Limit', (string)$limit)
            ->withHeader('X-RateLimit-Remaining', (string)$remaining)
            ->withHeader('X-RateLimit-Reset', (string)$windowReset);
    }

    private function incrementCount(string $key, int $ttl): int
    {
        // 1. APCu fast path
        if (function_exists('apcu_inc')) {
            $success = false;
            $val = apcu_inc($key, 1, $success, $ttl);
            if ($success) {
                return (int)$val;
            }
            apcu_store($key, 1, $ttl);
            return 1;
        }

        // 2. High-speed file-based atomic counter
        // Probabilistic garbage collection of expired cache files (~0.2% of requests)
        if (mt_rand(1, 500) === 1) {
            $cutoff = time() - max($ttl * 5, 300);
            $stale = @glob($this->cacheDir . '/*.cache');
            if (is_array($stale)) {
                foreach ($stale as $oldFile) {
                    if (@filemtime($oldFile) < $cutoff) {
                        @unlink($oldFile);
                    }
                }
            }
        }
        $file = $this->cacheDir . '/' . md5($key) . '.cache';
        $fp = @fopen($file, 'c+');
        if ($fp) {
            if (flock($fp, LOCK_EX)) {
                $content = stream_get_contents($fp);
                $count = 1;
                if (!empty($content)) {
                    $count = ((int)$content) + 1;
                }
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, (string)$count);
                fflush($fp);
                flock($fp, LOCK_UN);
                fclose($fp);
                return $count;
            }
            fclose($fp);
        }

        // Fallback in-memory session or static counter
        static $memoryStore = [];
        $memoryStore[$key] = ($memoryStore[$key] ?? 0) + 1;
        return $memoryStore[$key];
    }
}
