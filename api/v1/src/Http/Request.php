<?php
declare(strict_types=1);

namespace App\Api\V1\Http;

/**
 * High-Performance PSR-compliant HTTP Request Abstraction
 */
class Request
{
    private string $method;
    private string $uri;
    private string $path;
    private array $headers;
    private array $queryParams;
    private ?array $parsedBody;
    private string $rawBody;
    private array $attributes = [];

    public function __construct(
        string $method,
        string $uri,
        array $headers = [],
        array $queryParams = [],
        ?array $parsedBody = null,
        string $rawBody = ''
    ) {
        $this->method = strtoupper($method);
        $this->uri = $uri;
        $this->path = parse_url($uri, PHP_URL_PATH) ?? '/';
        $this->headers = $this->normalizeHeaders($headers);
        $this->queryParams = $queryParams;
        $this->parsedBody = $parsedBody;
        $this->rawBody = $rawBody;
    }

    public static function createFromGlobals(): self
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        
        // Resolve request URI cleanly across rewrites
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        
        // Gather all HTTP headers
        $headers = [];
        if (function_exists('getallheaders')) {
            $headers = getallheaders() ?: [];
        } else {
            foreach ($_SERVER as $key => $value) {
                if (str_starts_with($key, 'HTTP_')) {
                    $name = str_replace('_', '-', substr($key, 5));
                    $headers[$name] = $value;
                } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                    $name = str_replace('_', '-', $key);
                    $headers[$name] = $value;
                }
            }
        }

        // Support FastCGI / Apache Content-Type and Content-Length headers
        if (!isset($headers['Content-Type']) && !isset($headers['content-type'])) {
            if (isset($_SERVER['CONTENT_TYPE'])) {
                $headers['Content-Type'] = $_SERVER['CONTENT_TYPE'];
            } elseif (isset($_SERVER['HTTP_CONTENT_TYPE'])) {
                $headers['Content-Type'] = $_SERVER['HTTP_CONTENT_TYPE'];
            }
        }
        if (!isset($headers['Content-Length']) && !isset($headers['content-length'])) {
            if (isset($_SERVER['CONTENT_LENGTH'])) {
                $headers['Content-Length'] = $_SERVER['CONTENT_LENGTH'];
            } elseif (isset($_SERVER['HTTP_CONTENT_LENGTH'])) {
                $headers['Content-Length'] = $_SERVER['HTTP_CONTENT_LENGTH'];
            }
        }

        // Support Apache Authorization header stripping
        if (!isset($headers['Authorization']) && !isset($headers['authorization'])) {
            if (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
                $headers['Authorization'] = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
            } elseif (isset($_SERVER['HTTP_AUTHORIZATION'])) {
                $headers['Authorization'] = $_SERVER['HTTP_AUTHORIZATION'];
            }
        }

        $rawBody = (string) file_get_contents('php://input');
        $parsedBody = null;

        $contentType = $headers['Content-Type'] ?? $headers['content-type'] ?? $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
        if (str_contains(strtolower($contentType), 'application/json')) {
            $decoded = json_decode($rawBody, true);
            if (is_array($decoded)) {
                $parsedBody = $decoded;
            }
        } elseif (!empty($_POST)) {
            $parsedBody = $_POST;
        }

        // Automatic fallback for JSON payloads (handles missing/altered Content-Type or proxy stripping)
        if ($parsedBody === null && !empty($rawBody)) {
            $trimmed = trim($rawBody);
            if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) {
                    $parsedBody = $decoded;
                }
            }
        }

        return new self(
            $method,
            $uri,
            $headers,
            $_GET,
            $parsedBody,
            $rawBody
        );
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getUri(): string
    {
        return $this->uri;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function setPath(string $path): void
    {
        $this->path = $path;
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getHeader(string $name, ?string $default = null): ?string
    {
        $normalized = strtolower($name);
        return $this->headers[$normalized] ?? $default;
    }

    public function hasHeader(string $name): bool
    {
        return isset($this->headers[strtolower($name)]);
    }

    public function getQueryParams(): array
    {
        return $this->queryParams;
    }

    public function getQueryParam(string $key, mixed $default = null): mixed
    {
        return $this->queryParams[$key] ?? $default;
    }

    public function getParsedBody(): ?array
    {
        return $this->parsedBody;
    }

    public function getBody(): ?array
    {
        return $this->parsedBody;
    }

    public function getBodyParam(string $key, mixed $default = null): mixed
    {
        return $this->parsedBody[$key] ?? $default;
    }

    public function hasBodyParam(string $key): bool
    {
        return is_array($this->parsedBody) && array_key_exists($key, $this->parsedBody);
    }

    public function getRawBody(): string
    {
        return $this->rawBody;
    }

    public function withAttribute(string $name, mixed $value): self
    {
        $clone = clone $this;
        $clone->attributes[$name] = $value;
        return $clone;
    }

    public function getAttribute(string $name, mixed $default = null): mixed
    {
        return $this->attributes[$name] ?? $default;
    }

    public function getAttributes(): array
    {
        return $this->attributes;
    }

    private function normalizeHeaders(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $key => $value) {
            $normalized[strtolower((string)$key)] = is_array($value) ? implode(', ', $value) : (string)$value;
        }
        return $normalized;
    }
}
