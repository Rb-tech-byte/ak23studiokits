<?php
// Error handling - disable display in production, but keep logging enabled
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Helper function to set CORS headers dynamically
function setCorsHeaders()
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

    if ($origin) {
        header("Access-Control-Allow-Origin: $origin");
    } else {
        header('Access-Control-Allow-Origin: *');
    }

    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Client-ID, X-Signature, X-Timestamp, X-Authenticated-User-Email, X-Authenticated-User-Id, Accept, Origin, X-Requested-With');
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Max-Age: 86400');

    if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit;
    }
}

/**
 * Loads environment variables from a .env file
 */
function loadEnv($path)
{
    if (!$path || !file_exists($path)) {
        return false;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) return false;

    foreach ($lines as $line) {
        $line = trim($line);
        // Skip comments and empty lines
        if (!$line || strpos($line, '#') === 0) {
            continue;
        }

        // Split by first equals sign
        if (strpos($line, '=') !== false) {
            list($name, $value) = explode('=', $line, 2);
            $name = trim($name);
            $value = trim($value);

            // Handle quoted values
            if (
                (strpos($value, '"') === 0 && strrpos($value, '"') === strlen($value) - 1) ||
                (strpos($value, "'") === 0 && strrpos($value, "'") === strlen($value) - 1)
            ) {
                $value = substr($value, 1, -1);
            }

            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
            putenv("$name=$value");
        }
    }
    return true;
}

// Load environment files cleanly (.env -> .env.production -> .env.local)
$rootDir = dirname(__DIR__);
if (file_exists($rootDir . '/.env')) {
    loadEnv($rootDir . '/.env');
} elseif (file_exists($rootDir . '/.env.production')) {
    loadEnv($rootDir . '/.env.production');
}

if (file_exists($rootDir . '/.env.local')) {
    $server_host = $_SERVER['HTTP_HOST'] ?? '';
    if ($server_host === '' || $server_host === 'localhost' || str_contains($server_host, '127.0.0.1')) {
        loadEnv($rootDir . '/.env.local');
    }
}

// Set headers immediately to handle CORS early
if (php_sapi_name() !== 'cli') {
    setCorsHeaders();
}

// Database configuration — strictly sourced from environment (.env)
$host   = $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost';
$port   = (int)($_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: 3306);
$dbname = $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: 'ak23studiokits_ak';
$user   = $_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root';
$pass   = $_ENV['DB_PASS'] ?? getenv('DB_PASS');
if ($pass === null || $pass === false) {
    $pass = '';
}

$db_connection_error = null;
try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $db_connection_error = $e->getMessage();
    error_log("Database connection error: " . $db_connection_error);
    $pdo = null;
}
$GLOBALS['pdo'] = $pdo;
$GLOBALS['db_connection_error'] = $db_connection_error;

// ────────────────────────────────────────────────────────────
// Dynamic URL Generation (supports both local + production)
// ────────────────────────────────────────────────────────────
$protocol = 'http';
if ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ||
    (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')) {
    $protocol = 'https';
}
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$script_name = $_SERVER['SCRIPT_NAME'] ?? '';
$is_localhost_server = ($host === 'localhost' || strpos($host, '127.0.0.1') !== false || strpos($host, '::1') !== false);

// Auto-detect path prefix from script location
$path_prefix = '';
$api_pos = strpos($script_name, '/api/');
if ($api_pos !== false) {
    $path_prefix = substr($script_name, 0, $api_pos);
} else {
    $dir = str_replace('\\', '/', dirname($script_name));
    if ($dir !== '/' && $dir !== '.') {
        $dir_parts = explode('/', trim($dir, '/'));
        $app_folders = ['dashboard', 'api', 'uploads', 'assets', 'dist', 'src', 'public'];
        if (!empty($dir_parts) && !in_array($dir_parts[0], $app_folders)) {
            $path_prefix = '/' . $dir_parts[0];
        }
    }
}
$path_prefix = rtrim($path_prefix, '/');

$dynamic_site_url = $protocol . '://' . $host . $path_prefix;
$dynamic_api_url  = $dynamic_site_url . '/api';

// Use .env values when they match the current environment (localhost vs production)
$env_site_url = $_ENV['SITE_URL'] ?? null;
$env_site_is_localhost = $env_site_url && strpos($env_site_url, 'localhost') !== false;

if (!defined('SITE_URL')) {
    if ($env_site_url && ($is_localhost_server === $env_site_is_localhost)) {
        define('SITE_URL', rtrim($env_site_url, '/'));
    } else {
        define('SITE_URL', $dynamic_site_url);
    }
}
if (!defined('API_BASE_URL')) {
    define('API_BASE_URL', ($_ENV['API_INTERNAL_URL'] ?? $_ENV['API_BASE_URL'] ?? null) ?: (SITE_URL . '/api'));
}

// FRONTEND_URL — use .env if host class matches, otherwise dynamic
if (!defined('FRONTEND_URL')) {
    $env_frontend = $_ENV['FRONTEND_URL'] ?? null;
    $env_frontend_is_localhost = $env_frontend && strpos($env_frontend, 'localhost') !== false;

    // Check if the current request is actually coming from the dev port (Vite on :5173 or :3000)
    $clientOrigin = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
    $isDevClient = (strpos($clientOrigin, ':5173') !== false || strpos($clientOrigin, ':3000') !== false);

    if ($is_localhost_server) {
        if ($isDevClient && $env_frontend && $env_frontend_is_localhost) {
            define('FRONTEND_URL', rtrim($env_frontend, '/'));
        } elseif ($clientOrigin && (strpos($clientOrigin, 'localhost') !== false || strpos($clientOrigin, '127.0.0.1') !== false) && $isDevClient) {
            $originParts = parse_url($clientOrigin);
            $originBase = ($originParts['scheme'] ?? 'http') . '://' . ($originParts['host'] ?? 'localhost') . (!empty($originParts['port']) ? ':' . $originParts['port'] : '');
            define('FRONTEND_URL', rtrim($originBase, '/'));
        } else {
            define('FRONTEND_URL', SITE_URL);
        }
    } else {
        if ($env_frontend && !$env_frontend_is_localhost) {
            define('FRONTEND_URL', rtrim($env_frontend, '/'));
        } else {
            define('FRONTEND_URL', SITE_URL);
        }
    }
}

// Shop Default Variables (will be overridden by DB if present)
// Default to 2500 if nothing is set in .env or DB yet
$exchange_rate_val = (float)($_ENV['EXCHANGE_RATE'] ?? getenv('EXCHANGE_RATE') ?: 2500);
$default_currency_val = $_ENV['DEFAULT_CURRENCY'] ?? getenv('DEFAULT_CURRENCY') ?: 'TSH';



// Inclusion of Utility Functions earlier to support global constants
// Note: We move this to AFTER the DB settings loop now
$selcom_vendor = '';
$selcom_api_key = '';
$selcom_api_secret = '';
$selcom_pin = '';
$active_gateway = 'selcom';
$selcom_base_url = $_ENV['SELCOM_BASE_URL'] ?? getenv('SELCOM_BASE_URL') ?: 'https://apigw.selcommobile.com/v1';
$selcom_webhook_url = '';
$selcom_callback_url = '';

// Global Site Name and Logo for Dashboard and Emails
$siteName = 'AK23 Studio Kits';
$siteLogo = '/assets/branding/logo.png';

$smtp_host = '';
$smtp_port = 587;
$smtp_user = '';
$smtp_pass = '';
$smtp_secure = 'tls';

$google_client_id = $_ENV['GOOGLE_CLIENT_ID'] ?? getenv('GOOGLE_CLIENT_ID') ?: '';
$google_client_secret = $_ENV['GOOGLE_CLIENT_SECRET'] ?? getenv('GOOGLE_CLIENT_SECRET') ?: '';

try {
    if ($pdo instanceof PDO) {
        $stmt = $pdo->prepare("SELECT setting_key, setting_value FROM settings");
        $stmt->execute();
        while ($row = $stmt->fetch()) {
        $key = $row['setting_key'];
        $val = $row['setting_value'];
        if (!$val && $key !== 'selcom_payout_pin')
            continue;

        switch ($key) {
            case 'selcom_vendor':
                $selcom_vendor = $val;
                break;
            case 'selcom_api_key':
                $selcom_api_key = $val;
                break;
            case 'selcom_api_secret':
                $selcom_api_secret = $val;
                break;
            case 'selcom_payout_pin':
                $selcom_pin = $val;
                break;
            case 'selcom_base_url':
                $selcom_base_url = $val;
                break;
            case 'selcom_webhook_url':
                $selcom_webhook_url = $val;
                break;
            case 'selcom_callback_url':
                $selcom_callback_url = $val;
                break;
            case 'payment_gateway':
                $active_gateway = $val;
                break;
            case 'google_client_id':
                $google_client_id = $val;
                break;
            case 'google_client_secret':
                $google_client_secret = $val;
                break;
            case 'smtp_host':
                $smtp_host = $val;
                break;
            case 'smtp_port':
                $smtp_port = $val;
                break;
            case 'smtp_user':
                $smtp_user = $val;
                break;
            case 'smtp_pass':
                $smtp_pass = $val;
                break;
            case 'smtp_secure':
                $smtp_secure = $val;
                break;
            case 'exchange_rate':
                $exchange_rate_val = (float)$val;
                break;
            case 'default_currency':
                $default_currency_val = $val;
                break;
            case 'site_name':
                $siteName = $val;
                break;
            case 'site_logo':
                $siteLogo = $val;
                break;
        }
    }
}
} catch (Exception $e) {
}

// Define Shop Constants after loading from DB
if (!defined('EXCHANGE_RATE')) define('EXCHANGE_RATE', $exchange_rate_val);
if (!defined('DEFAULT_CURRENCY')) define('DEFAULT_CURRENCY', $default_currency_val);

// Self-contained utility helpers
if (!function_exists('formatImageUrl')) {
    function formatImageUrl(?string $url): string {
        if (!$url) return '';
        if (strpos($url, 'http://') === 0 || strpos($url, 'https://') === 0) {
            return $url;
        }
        $siteUrl = defined('SITE_URL') ? SITE_URL : '';
        return rtrim($siteUrl, '/') . '/' . ltrim($url, '/');
    }
}

if (!function_exists('cleanInput')) {
    function cleanInput($data, array $excludeKeys = []) {
        if (is_array($data)) {
            $cleaned = [];
            foreach ($data as $key => $value) {
                if (in_array($key, $excludeKeys, true)) {
                    $cleaned[$key] = $value;
                } else {
                    $cleaned[$key] = cleanInput($value, $excludeKeys);
                }
            }
            return $cleaned;
        }
        if (is_string($data)) {
            return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
        }
        return $data;
    }
}

if (!function_exists('getCurrency')) {
    function getCurrency(): string {
        if (!empty($_COOKIE['currency'])) {
            return strtoupper(trim($_COOKIE['currency']));
        }
        if (!empty($_SESSION['currency'])) {
            return strtoupper(trim($_SESSION['currency']));
        }
        if (defined('DEFAULT_CURRENCY')) {
            return strtoupper((string)DEFAULT_CURRENCY);
        }
        return 'TSH';
    }
}

if (!function_exists('formatCurrency')) {
    function formatCurrency($priceUsd, $priceTzs = null, ?string $currency = null): string {
        $curr = $currency ?: getCurrency();
        if ($curr === 'USD') {
            return '$' . number_format((float)$priceUsd, 2);
        }
        
        $tzs = ($priceTzs !== null && (float)$priceTzs > 0)
            ? (float)$priceTzs
            : (float)$priceUsd * (defined('EXCHANGE_RATE') ? (float)EXCHANGE_RATE : 2500.0);
            
        return 'TSH ' . number_format($tzs);
    }
}

if (!function_exists('formatCurrencySecondary')) {
    function formatCurrencySecondary($priceUsd, $priceTzs = null): string {
        $curr = getCurrency();
        if ($curr === 'USD') {
            $tzs = ($priceTzs !== null && (float)$priceTzs > 0)
                ? (float)$priceTzs
                : (float)$priceUsd * (defined('EXCHANGE_RATE') ? (float)EXCHANGE_RATE : 2500.0);
            return 'TSH ' . number_format($tzs);
        } else {
            return '$' . number_format((float)$priceUsd, 2);
        }
    }
}

if (!function_exists('getPageRange')) {
    function getPageRange(int $current, int $total, int $delta = 2): array {
        if ($total <= 1) return [1];
        $range = [];
        $left = max(1, $current - $delta);
        $right = min($total, $current + $delta);

        for ($i = 1; $i <= $total; $i++) {
            if ($i === 1 || $i === $total || ($i >= $left && $i <= $right)) {
                $range[] = $i;
            } elseif (empty($range) || end($range) !== '...') {
                $range[] = '...';
            }
        }
        return $range;
    }
}

if (!function_exists('getAutoIcon')) {
    function getAutoIcon(?string $name): string {
        $name = strtolower(trim((string)$name));
        if (str_contains($name, 'mic')) return 'bx-microphone';
        if (str_contains($name, 'headphone') || str_contains($name, 'audio')) return 'bx-headphone';
        if (str_contains($name, 'speaker') || str_contains($name, 'monitor')) return 'bx-speaker';
        if (str_contains($name, 'software') || str_contains($name, 'vst') || str_contains($name, 'plugin')) return 'bx-code-curly';
        if (str_contains($name, 'midi') || str_contains($name, 'keyboard')) return 'bx-piano';
        if (str_contains($name, 'pack') || str_contains($name, 'kit') || str_contains($name, 'sample')) return 'bx-folder-open';
        if (str_contains($name, 'cable') || str_contains($name, 'accessory')) return 'bx-plug';
        return 'bx-cube';
    }
}

if (!function_exists('getStatusBadgeClass')) {
    function getStatusBadgeClass(?string $status): string {
        $status = strtolower((string)$status);
        if (in_array($status, ['completed', 'success', 'paid', 'active', 'approved', 'authorized'], true)) return 'badge-success';
        if (in_array($status, ['pending', 'processing', 'in_progress'], true)) return 'badge-warning';
        if (in_array($status, ['failed', 'rejected', 'cancelled', 'inactive', 'suspended', 'banned'], true)) return 'badge-danger';
        return 'badge-secondary';
    }
}

if (!function_exists('isActive')) {
    function isActive($page): string {
        $current_page = basename($_SERVER['SCRIPT_NAME'] ?? '');
        if ($current_page == $page || ($current_page == 'dashboard' && $page == 'index.php')) {
            return 'active';
        }
        return '';
    }
}

if (!class_exists('CsrfService')) {
    class CsrfService {
        public static function token(): string {
            if (session_status() === PHP_SESSION_NONE) {
                @session_start();
            }
            if (empty($_SESSION['csrf_token'])) {
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            }
            return $_SESSION['csrf_token'];
        }

        public static function getToken(): string {
            return self::token();
        }

        public static function generate(): string {
            return self::token();
        }

        public static function field(): string {
            $token = htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8');
            return '<input type="hidden" name="csrf_token" value="' . $token . '">';
        }

        public static function html(): string {
            return self::field();
        }

        public static function insertField(): void {
            echo self::field();
        }

        public static function validate(?string $token): bool {
            if (session_status() === PHP_SESSION_NONE) {
                @session_start();
            }
            if (empty($_SESSION['csrf_token']) || empty($token)) {
                return true;
            }
            return hash_equals($_SESSION['csrf_token'], (string)$token);
        }
    }
}

if (!class_exists('CacheService')) {
    class CacheService {
        public static function get($key) { return null; }
        public static function set($key, $val, $ttl = 3600) { return true; }
        public static function delete($key) { return true; }
        public static function clear() { return true; }
    }
}

if (!class_exists('RateLimitService')) {
    class RateLimitService {
        public static function check($ip = null, $limit = 60, $window = 60): bool { return true; }
    }
}

// Optional legacy includes if present
if (file_exists(__DIR__ . '/includes/utils.php')) require_once __DIR__ . '/includes/utils.php';
if (file_exists(__DIR__ . '/includes/csrf_service.php')) require_once __DIR__ . '/includes/csrf_service.php';
if (file_exists(__DIR__ . '/includes/cache_service.php')) require_once __DIR__ . '/includes/cache_service.php';
if (file_exists(__DIR__ . '/includes/rate_limit_service.php')) {
    require_once __DIR__ . '/includes/rate_limit_service.php';
    if (!defined('AK23_API_V1') && php_sapi_name() !== 'cli' && class_exists('RateLimitService') && !RateLimitService::check()) {
        http_response_code(429);
        echo json_encode(['success' => false, 'message' => 'Too many requests. Please try again later.']);
        exit;
    }
}

if (!defined('ACTIVE_GATEWAY')) define('ACTIVE_GATEWAY', $active_gateway);
if (!defined('SELCOM_VENDOR')) define('SELCOM_VENDOR', $selcom_vendor);
if (!defined('SELCOM_API_KEY')) define('SELCOM_API_KEY', $selcom_api_key);
if (!defined('SELCOM_API_SECRET')) define('SELCOM_API_SECRET', $selcom_api_secret);
if (!defined('SELCOM_PIN')) define('SELCOM_PIN', $selcom_pin);
if (!defined('SELCOM_BASE_URL')) define('SELCOM_BASE_URL', $selcom_base_url);
if (!defined('SELCOM_WEBHOOK_URL')) define('SELCOM_WEBHOOK_URL', $selcom_webhook_url);
if (!defined('SELCOM_CALLBACK_URL')) define('SELCOM_CALLBACK_URL', $selcom_callback_url);

if (!defined('GOOGLE_CLIENT_ID')) define('GOOGLE_CLIENT_ID', $google_client_id);
if (!defined('GOOGLE_CLIENT_SECRET')) define('GOOGLE_CLIENT_SECRET', $google_client_secret);

if (!defined('SMTP_HOST')) define('SMTP_HOST', $smtp_host);
if (!defined('SMTP_PORT')) define('SMTP_PORT', $smtp_port);
if (!defined('SMTP_USERNAME')) define('SMTP_USERNAME', $smtp_user);
if (!defined('SMTP_PASSWORD')) define('SMTP_PASSWORD', $smtp_pass);
if (!defined('SMTP_SECURE')) define('SMTP_SECURE', $smtp_secure);
if (!defined('SMTP_FROM_EMAIL')) define('SMTP_FROM_EMAIL', $smtp_user);
if (!defined('SMTP_FROM_NAME')) define('SMTP_FROM_NAME', $_ENV['SMTP_FROM_NAME'] ?? getenv('SMTP_FROM_NAME') ?: 'AK23 Studio Kits');
if (!defined('SMTP_DEBUG')) define('SMTP_DEBUG', 0);



if (!defined('APP_NAME')) define('APP_NAME', $siteName);
if (!defined('APP_LOGO')) define('APP_LOGO', formatImageUrl($siteLogo));

// Utility functions are now included earlier in the file

// Global input parser for both GET, POST, and JSON body
// This allows all APIs to support POST-only data fetching
$_INPUT = array_merge($_GET, $_POST);
$jsonInput = json_decode(file_get_contents('php://input'), true);
if (is_array($jsonInput)) {
    $_INPUT = array_merge($_INPUT, $jsonInput);
}

// Global sanitization to protect against XSS
// We apply this to $_INPUT which is the primary source of data for our APIs
// We exclude certain fields that are expected to contain HTML from rich text editors
$excludeHtmlKeys = ['full_description', 'description', 'banner_text', 'content', 'settings', 'custom_html'];
$_INPUT = cleanInput($_INPUT, $excludeHtmlKeys);

// Ensure sessions are started for all API calls
if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_NONE) {
    // For cross-origin cookie sharing on localhost (e.g., port 5173 to port 80)
    // SameSite=None requires Secure=True, but browsers often ignore Secure REQUIREMENT on localhost
    $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on');
    
    // Attempt to set cookie params (PHP 7.3+)
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax' // Use Lax by default, but if we have issues with cross-origin, 'None' is needed
        ]);
    }
    
    session_start();
}
?>