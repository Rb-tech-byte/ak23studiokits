<?php
declare(strict_types=1);

namespace App\Api\V1\Http;

/**
 * High-Performance PSR-Style HTTP Response Abstraction
 */
class Response
{
    private int $statusCode;
    private array $headers;
    private string $body;

    public function __construct(int $statusCode = 200, array $headers = [], string $body = '')
    {
        $this->statusCode = $statusCode;
        $this->headers = $headers;
        $this->body = $body;
    }

    public static function json(array $data, int $statusCode = 200, array $headers = []): self
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        $appEnv = strtolower((string)($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'production'));
        if ($appEnv !== 'production') {
            $flags |= JSON_PRETTY_PRINT;
        }
        $payload = json_encode($data, $flags);
        if ($payload === false) {
            $payload = json_encode(['error' => 'json_encode_failed', 'message' => json_last_error_msg()]);
            $statusCode = 500;
        }

        $headers['Content-Type'] = 'application/json; charset=UTF-8';
        return new self($statusCode, $headers, $payload);
    }

    public static function success(mixed $data, array $metadata = [], int $statusCode = 200, array $headers = []): self
    {
        $payload = [
            'status' => 'success',
            'data'   => $data,
        ];
        if (!empty($metadata)) {
            $payload['metadata'] = $metadata;
            $payload['pagination'] = $metadata;
        }

        return self::json($payload, $statusCode, $headers);
    }

    public static function error(string $error, string $message, int $statusCode = 400, array $extra = []): self
    {
        $data = array_merge([
            'error' => $error,
            'message' => $message,
            'status' => $statusCode,
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z')
        ], $extra);

        return self::json($data, $statusCode);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getHeader(string $name, ?string $default = null): ?string
    {
        $target = strtolower($name);
        foreach ($this->headers as $key => $val) {
            if (strtolower((string)$key) === $target) {
                return (string)$val;
            }
        }
        return $default;
    }

    public function withHeader(string $name, string $value): self
    {
        $clone = clone $this;
        $clone->headers[$name] = $value;
        return $clone;
    }

    public function withStatus(int $statusCode): self
    {
        $clone = clone $this;
        $clone->statusCode = $statusCode;
        return $clone;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->statusCode);

            $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
            if ($origin) {
                header("Access-Control-Allow-Origin: {$origin}");
            } else {
                header('Access-Control-Allow-Origin: *');
            }
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Client-ID, X-Signature, X-Timestamp, X-Authenticated-User-Email, X-Authenticated-User-Id, Accept, Origin, X-Requested-With');

            foreach ($this->headers as $name => $value) {
                header("{$name}: {$value}");
            }
        }

        echo $this->body;
    }
}
