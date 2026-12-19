<?php
declare(strict_types=1);

namespace Selcom\ApigwClient;

/**
 * Selcom API Gateway Client (Native PSR-4 Implementation)
 *
 * Implements HMAC-SHA256 authentication headers and cURL transport
 * for Selcom API calls (POST, GET, DELETE).
 */
class Client
{
    protected string $baseUrl;
    protected string $apiKey;
    protected string $apiSecret;

    /** Timeout in seconds for each cURL request */
    private int $timeout = 90;

    /** Whether to verify SSL certificates */
    private bool $verifySsl = true;

    public function __construct(string $baseUrl, string $apiKey, string $apiSecret)
    {
        $baseUrl = rtrim($baseUrl, '/');
        if (str_ends_with($baseUrl, '/v1')) {
            $baseUrl = substr($baseUrl, 0, -3);
        }
        $this->baseUrl   = $baseUrl;
        $this->apiKey    = $apiKey;
        $this->apiSecret = $apiSecret;

        // Disable SSL verification in local environments if needed
        if (
            (defined('DISABLE_SSL_VERIFICATION') && DISABLE_SSL_VERIFICATION) ||
            (isset($_SERVER['HTTP_HOST']) && (
                strpos($_SERVER['HTTP_HOST'], 'localhost') !== false ||
                strpos($_SERVER['HTTP_HOST'], '127.0.0.1') !== false
            ))
        ) {
            $this->verifySsl = false;
        }
    }

    /**
     * Build the authentication headers required by the Selcom API.
     *
     * @param  array  $data  The payload that will be signed (field order matters).
     * @return array         [authToken, timestamp, digest, signedFields]
     */
    public function computeHeader(array $data): array
    {
        $tz = new \DateTimeZone('Africa/Dar_es_Salaam');
        $dt = new \DateTime('now', $tz);

        // ISO 8601 with offset e.g. 2019-02-26T09:30:46+03:00
        $timestamp = $dt->format('Y-m-d\TH:i:sP');

        // Authorization: SELCOM <base64(apiKey)>
        $authToken = 'SELCOM ' . base64_encode($this->apiKey);

        // Signed-Fields: comma-separated keys in the same order as the payload
        $signedFields = implode(',', array_keys($data));
        $fieldOrder   = array_keys($data);

        // Build signing string: timestamp=<ts>&key1=val1&key2=val2...
        $signingString = "timestamp={$timestamp}";
        foreach ($fieldOrder as $key) {
            $signingString .= "&{$key}=" . ((string) $data[$key]);
        }

        // HMAC-SHA256 digest (raw binary -> base64)
        $digest = base64_encode(hash_hmac('sha256', $signingString, $this->apiSecret, true));

        return [$authToken, $timestamp, $digest, $signedFields];
    }

    /**
     * Execute a cURL request and return the decoded JSON response.
     */
    private function execute(string $method, string $url, array $headers, ?string $body = null): ?array
    {
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_SSL_VERIFYPEER => $this->verifySsl,
            CURLOPT_SSL_VERIFYHOST => $this->verifySsl ? 2 : 0,
        ]);

        switch (strtoupper($method)) {
            case 'POST':
                curl_setopt($ch, CURLOPT_POST, true);
                if ($body !== null) {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
                }
                break;

            case 'DELETE':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
                break;

            case 'GET':
            default:
                break;
        }

        $result = curl_exec($ch);

        if ($result === false) {
            $errno  = curl_errno($ch);
            $errmsg = curl_error($ch);
            curl_close($ch);
            throw new \RuntimeException("Selcom API cURL error [{$errno}]: {$errmsg}");
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = json_decode((string)$result, true);

        if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
            return [
                'result'     => 'FAIL',
                'resultcode' => (string) $httpCode,
                'message'    => "Invalid JSON from Selcom API. Raw: " . substr((string)$result, 0, 500),
                'data'       => [],
            ];
        }

        return $decoded;
    }

    /**
     * Build standard API request headers from the computed auth values.
     */
    private function buildHeaders(string $authToken, string $timestamp, string $digest, string $signedFields): array
    {
        return [
            'Content-Type: application/json',
            "Authorization: {$authToken}",
            'Digest-Method: HS256',
            "Digest: {$digest}",
            "Timestamp: {$timestamp}",
            "Signed-Fields: {$signedFields}",
        ];
    }

    public function postFunc(string $path, array $arrayData): ?array
    {
        [$authToken, $timestamp, $digest, $signedFields] = $this->computeHeader($arrayData);
        $url     = $this->baseUrl . $path;
        $headers = $this->buildHeaders($authToken, $timestamp, $digest, $signedFields);
        $body    = json_encode($arrayData);

        return $this->execute('POST', $url, $headers, $body);
    }

    public function getFunc(string $path, array $arrayData): ?array
    {
        [$authToken, $timestamp, $digest, $signedFields] = $this->computeHeader($arrayData);
        $url     = $this->baseUrl . $path . '?' . http_build_query($arrayData);
        $headers = $this->buildHeaders($authToken, $timestamp, $digest, $signedFields);

        return $this->execute('GET', $url, $headers);
    }

    public function deleteFunc(string $path, array $arrayData): ?array
    {
        [$authToken, $timestamp, $digest, $signedFields] = $this->computeHeader($arrayData);
        $url     = $this->baseUrl . $path . '?' . http_build_query($arrayData);
        $headers = $this->buildHeaders($authToken, $timestamp, $digest, $signedFields);

        return $this->execute('DELETE', $url, $headers);
    }
}
