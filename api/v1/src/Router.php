<?php
declare(strict_types=1);

namespace App\Api\V1;

use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use App\Api\V1\Middleware\MiddlewareInterface;
use Throwable;

/**
 * Extensible High-Performance REST Router with Middleware Pipeline
 */
class Router
{
    private array $routes = [];
    private array $globalMiddlewares = [];

    public function addMiddleware(MiddlewareInterface $middleware): self
    {
        $this->globalMiddlewares[] = $middleware;
        return $this;
    }

    public function addRoute(string $method, string $pattern, mixed $handler, array $middlewares = []): self
    {
        $method = strtoupper($method);
        $pattern = $this->normalizePattern($pattern);

        $this->routes[] = [
            'method'      => $method,
            'pattern'     => $pattern,
            'handler'     => $handler,
            'middlewares' => $middlewares,
        ];

        return $this;
    }

    public function get(string $pattern, mixed $handler, array $middlewares = []): self
    {
        return $this->addRoute('GET', $pattern, $handler, $middlewares);
    }

    public function post(string $pattern, mixed $handler, array $middlewares = []): self
    {
        return $this->addRoute('POST', $pattern, $handler, $middlewares);
    }

    public function put(string $pattern, mixed $handler, array $middlewares = []): self
    {
        return $this->addRoute('PUT', $pattern, $handler, $middlewares);
    }

    public function patch(string $pattern, mixed $handler, array $middlewares = []): self
    {
        return $this->addRoute('PATCH', $pattern, $handler, $middlewares);
    }

    public function delete(string $pattern, mixed $handler, array $middlewares = []): self
    {
        return $this->addRoute('DELETE', $pattern, $handler, $middlewares);
    }

    public function options(string $pattern, mixed $handler, array $middlewares = []): self
    {
        return $this->addRoute('OPTIONS', $pattern, $handler, $middlewares);
    }

    public function dispatch(Request $request): Response
    {
        // Global CORS Preflight handling for HTTP OPTIONS
        if ($request->getMethod() === 'OPTIONS') {
            return $this->handleCorsPreflight();
        }

        $requestPath = $this->resolveRequestPath($request);
        $requestMethod = $request->getMethod();
        $matchedPath = false;

        foreach ($this->routes as $route) {
            if ($this->matchPattern($route['pattern'], $requestPath, $params)) {
                $matchedPath = true;

                if ($route['method'] === $requestMethod) {
                    // Attach route params to request
                    $request = $request->withAttribute('route_params', $params);
                    foreach ($params as $paramKey => $paramVal) {
                        $request = $request->withAttribute((string)$paramKey, $paramVal);
                    }
                    $request = $request->withAttribute('matched_route', $route['pattern']);

                    return $this->runPipeline($request, $route);
                }
            }
        }

        if ($matchedPath) {
            return Response::error('method_not_allowed', "HTTP {$requestMethod} is not allowed for {$requestPath}", 405);
        }

        return Response::error('not_found', "Endpoint {$requestPath} not found", 404);
    }

    private function runPipeline(Request $request, array $route): Response
    {
        // Pipeline: global middlewares -> route-specific middlewares -> controller handler
        $pipeline = array_merge($this->globalMiddlewares, $route['middlewares']);
        $handler = $route['handler'];

        $runner = function (Request $req) use (&$runner, &$pipeline, $handler): Response {
            if (!empty($pipeline)) {
                $middleware = array_shift($pipeline);
                if ($middleware instanceof MiddlewareInterface) {
                    return $middleware->handle($req, $runner);
                }
            }

            // Execute final controller handler
            return $this->invokeHandler($handler, $req);
        };

        try {
            return $runner($request);
        } catch (Throwable $e) {
            error_log("Router execution exception: " . $e->getMessage() . "\n" . $e->getTraceAsString());
            return Response::error('internal_server_error', 'An unexpected error occurred during request processing.', 500, [
                'debug' => (defined('API_DEBUG') && API_DEBUG) ? $e->getMessage() : null
            ]);
        }
    }

    private function invokeHandler(mixed $handler, Request $request): Response
    {
        if (is_callable($handler)) {
            $result = $handler($request);
        } elseif (is_array($handler) && count($handler) === 2) {
            [$class, $method] = $handler;
            $instance = is_object($class) ? $class : new $class();
            $result = $instance->$method($request);
        } else {
            throw new \RuntimeException("Invalid route handler configuration");
        }

        if ($result instanceof Response) {
            return $result;
        }

        if (is_array($result)) {
            return Response::json($result);
        }

        return new Response(200, ['Content-Type' => 'text/plain'], (string)$result);
    }

    public function resolveRequestPath(Request $request): string
    {
        // 1. If passed via rewrite query: ?request=...
        $queryParam = $request->getQueryParam('request');
        if (!empty($queryParam)) {
            $clean = '/' . ltrim((string)$queryParam, '/');
            return $this->normalizePattern($clean);
        }

        // 2. Parse from request URI
        $path = $request->getPath();

        // Strip subfolder prefixes if hosted in /ak23studikit/api/v1 or /api/v1
        $prefixes = [
            '/ak23studikit/public_html/api/v1',
            '/ak23studikit/api/v1',
            '/public_html/api/v1',
            '/api/v1',
        ];

        foreach ($prefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $path = substr($path, strlen($prefix));
                break;
            }
        }

        $path = '/' . ltrim($path, '/');
        return $this->normalizePattern($path);
    }

    private function normalizePattern(string $pattern): string
    {
        $trimmed = trim($pattern, '/');
        return '/' . $trimmed;
    }

    private function matchPattern(string $pattern, string $path, ?array &$params): bool
    {
        $params = [];

        // Exact match
        if ($pattern === $path) {
            return true;
        }

        // Support root match
        if ($pattern === '/' && ($path === '' || $path === '/')) {
            return true;
        }

        // Regex conversion for parameters e.g. /products/{id}
        $regex = preg_replace('/\{([a-zA-Z0-9_]+)\}/', '(?P<$1>[^/]+)', $pattern);
        $regex = '#^' . $regex . '$#';

        if (preg_match($regex, $path, $matches)) {
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }
            return true;
        }

        return false;
    }

    public function handleCorsPreflight(): Response
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '*';

        return new Response(200, [
            'Access-Control-Allow-Origin'      => $origin ?: '*',
            'Access-Control-Allow-Methods'     => 'GET, POST, PUT, PATCH, DELETE, OPTIONS',
            'Access-Control-Allow-Headers'     => 'Content-Type, Authorization, X-Client-ID, X-Signature, X-Timestamp, X-Authenticated-User-Email, X-Authenticated-User-Id, Accept, Origin, X-Requested-With',
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Max-Age'           => '86400',
            'Content-Length'                   => '0',
        ], '');
    }
}
