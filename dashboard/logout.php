<?php
require_once __DIR__ . '/../api/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Clear all session variables
$_SESSION = [];

// Expire PHP session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Clear admin & auth cookies
$cookieDomain = '';
$isSecure = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ||
            (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

$cookiesToClear = ['ak23_admin_token', 'admin_token', 'ak23_token', 'token'];
foreach ($cookiesToClear as $cName) {
    setcookie($cName, '', time() - 86400, '/', $cookieDomain, $isSecure, false);
}

session_destroy();

// Redirect safely to admin login with explicit logout confirmation
$frontendBase = defined('FRONTEND_URL') ? rtrim(FRONTEND_URL, '/') : rtrim(SITE_URL, '/');
$loginUrl = $frontendBase . '/admin/login?logout=1';
header('Location: ' . $loginUrl);
exit;
