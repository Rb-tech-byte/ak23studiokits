<?php
require_once __DIR__ . '/../../api/config.php';

// session_start() is already called in config.php

// Prevent any caching of dashboard pages
if (!headers_sent()) {
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    header("Pragma: no-cache");
    header("Expires: 0");
    header("X-Frame-Options: SAMEORIGIN");
    header("X-XSS-Protection: 1; mode=block");
    header("X-Content-Type-Options: nosniff");
    header("Referrer-Policy: strict-origin-when-cross-origin");
}

// CSRF check for all POST requests in the dashboard
// Protects against unauthorized form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    
    // If not in POST, check $_INPUT (which includes JSON body from config.php)
    if (!$token && isset($_INPUT['csrf_token'])) {
        $token = $_INPUT['csrf_token'];
    }

    if (!CsrfService::validate($token)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'CSRF validation failed.', 'error' => 'Security validation failed (CSRF). Page may have expired, please refresh.']);
        die();
    }
}

// Check session or restore admin session if user is logged in
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    $sessionUserId = $_SESSION['ak23_user_id'] ?? $_SESSION['user_id'] ?? $_SESSION['admin_user_id'] ?? null;
    $role = $_SESSION['user_role'] ?? '';

    // If session user ID is present, verify role from database
    if ($sessionUserId && isset($pdo)) {
        try {
            $stmt = $pdo->prepare("SELECT id, role, full_name, email FROM users WHERE id = ? AND is_active = 1 LIMIT 1");
            $stmt->execute([$sessionUserId]);
            $u = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($u && in_array(strtolower((string)$u['role']), ['admin', 'super_admin', 'superadmin'], true)) {
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_user_id'] = $u['id'];
                $_SESSION['admin_name'] = $u['full_name'];
                $_SESSION['admin_user_name'] = $u['full_name'];
                $_SESSION['admin_email'] = $u['email'];
                $_SESSION['user_role'] = $u['role'];
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    // If still not authenticated, attempt JWT resolution from Cookie, Query Param, or Auth Header
    if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
        $rawJwt = $_GET['token'] ?? $_GET['auth_token'] ?? $_COOKIE['ak23_admin_token'] ?? $_COOKIE['admin_token'] ?? $_COOKIE['ak23_token'] ?? $_COOKIE['token'] ?? null;
        if (!$rawJwt && isset($_SERVER['HTTP_AUTHORIZATION']) && str_starts_with($_SERVER['HTTP_AUTHORIZATION'], 'Bearer ')) {
            $rawJwt = substr($_SERVER['HTTP_AUTHORIZATION'], 7);
        }

        if ($rawJwt && is_string($rawJwt) && isset($pdo)) {
            try {
                $parts = explode('.', trim($rawJwt));
                if (count($parts) === 3) {
                    $payloadJson = base64_decode(str_replace(['-', '_'], ['+', '/'], $parts[1]));
                    $payload = json_decode((string)$payloadJson, true);
                    
                    if (is_array($payload) && (!isset($payload['exp']) || $payload['exp'] >= time())) {
                        $jwtUserId = $payload['sub'] ?? null;
                        $jwtEmail = $payload['email'] ?? null;

                        if ($jwtUserId || $jwtEmail) {
                            $stmt = $pdo->prepare("SELECT id, role, full_name, email FROM users WHERE (id = ? OR email = ?) AND is_active = 1 LIMIT 1");
                            $stmt->execute([$jwtUserId ?? '', $jwtEmail ?? '']);
                            $u = $stmt->fetch(PDO::FETCH_ASSOC);

                            if ($u && in_array(strtolower((string)$u['role']), ['admin', 'super_admin', 'superadmin'], true)) {
                                $_SESSION['admin_logged_in'] = true;
                                $_SESSION['admin_user_id'] = $u['id'];
                                $_SESSION['admin_name'] = $u['full_name'];
                                $_SESSION['admin_user_name'] = $u['full_name'];
                                $_SESSION['admin_email'] = $u['email'];
                                $_SESSION['user_role'] = $u['role'];
                                $_SESSION['ak23_user_id'] = $u['id'];

                                // Also persist dedicated admin token cookie for subsequent requests
                                $isSecure = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ||
                                            (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
                                @setcookie('ak23_admin_token', $rawJwt, time() + (86400 * 7), '/', '', $isSecure, false);
                            }
                        }
                    }
                }
            } catch (Throwable $e) {
                // ignore
            }
        }
    }
}

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    // Clear any stale admin token cookies to prevent repeat failures
    @setcookie('ak23_admin_token', '', time() - 3600, '/');
    @setcookie('admin_token', '', time() - 3600, '/');

    // Clean current URI to avoid passing dead tokens or expired flags back to redirect param
    $currentUri = $_SERVER['REQUEST_URI'] ?? '/dashboard/';
    $uriParts = parse_url($currentUri);
    $path = $uriParts['path'] ?? '/dashboard/';
    $queryParams = [];
    if (!empty($uriParts['query'])) {
        parse_str($uriParts['query'], $queryParams);
        unset($queryParams['token'], $queryParams['auth_token'], $queryParams['session_expired']);
    }
    $cleanUri = $path . (!empty($queryParams) ? '?' . http_build_query($queryParams) : '');

    // Redirect to the dedicated Admin Login page with redirect parameter and session_expired flag
    $frontendBase = defined('FRONTEND_URL') ? rtrim(FRONTEND_URL, '/') : rtrim(SITE_URL, '/');
    $loginUrl = $frontendBase . '/admin/login?redirect=' . urlencode($cleanUri) . '&session_expired=1';
    header('Location: ' . $loginUrl);
    exit;
}

// Regenerate session ID periodically to prevent fixation (Skip for AJAX to avoid race conditions)
if (php_sapi_name() !== 'cli' && !isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') === false) {
    if (!isset($_SESSION['last_regeneration'])) {
        session_regenerate_id(true);
        $_SESSION['last_regeneration'] = time();
    } elseif (time() - $_SESSION['last_regeneration'] > 1800) { // every 30 mins
        session_regenerate_id(true);
        $_SESSION['last_regeneration'] = time();
    }
}
?>
