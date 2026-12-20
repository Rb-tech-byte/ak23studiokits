<?php
declare(strict_types=1);

/**
 * AK23 Studio Kits - API v1 Master Front Controller & Bootstrapper
 * High-performance, low-latency entry point for OAuth 2.0, Data Sync, User Parity, and Ecosystem.
 */

// Global Error & Exception Handling -> Strict JSON output
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

set_exception_handler(function (Throwable $e): void {
    error_log("API v1 Unhandled Exception: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    $appEnv = strtolower((string)($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'production'));
    $isProd = ($appEnv === 'production');
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=UTF-8');
    }
    echo json_encode([
        'error'     => 'server_error',
        'message'   => $isProd ? 'An internal server error occurred while processing the request.' : ($e->getMessage() ?: 'An internal server error occurred while processing the request.'),
        'status'    => 500,
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    ], JSON_UNESCAPED_SLASHES);
    exit;
});

set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline): bool {
    if (!(error_reporting() & $errno)) {
        return false;
    }
    error_log("API v1 Error [{$errno}]: {$errstr} in {$errfile}:{$errline}");
    return true;
});

// Autoload Composer dependencies & Environment
$vendorAutoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
if (file_exists($vendorAutoload)) {
    require_once $vendorAutoload;
}

if (!defined('AK23_API_V1')) {
    define('AK23_API_V1', true);
}

require_once dirname(__DIR__, 2) . '/api/config.php';

use App\Api\V1\Controllers\AffiliateController;
use App\Api\V1\Controllers\AuthController;
use App\Api\V1\Controllers\BundleController;
use App\Api\V1\Controllers\CategoryController;
use App\Api\V1\Controllers\DataSyncController;
use App\Api\V1\Database\Database;
use App\Api\V1\Controllers\EcosystemController;
use App\Api\V1\Controllers\MicTestController;
use App\Api\V1\Controllers\OAuthTokenController;
use App\Api\V1\Controllers\OrderController;
use App\Api\V1\Controllers\PaymentController;
use App\Api\V1\Controllers\ProductController;
use App\Api\V1\Controllers\ReviewController;
use App\Api\V1\Controllers\SiteController;
use App\Api\V1\Controllers\UserController;
use App\Api\V1\Controllers\WebhookController;
use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use App\Api\V1\Middleware\JwtAuthMiddleware;
use App\Api\V1\Middleware\RateLimitMiddleware;
use App\Api\V1\Router;
use App\Api\V1\Services\WebhookDispatcher;

// Capture Incoming Request
$request = Request::createFromGlobals();

// Initialize Router & Register Global Middlewares
$router = new Router();

// Multi-Tier Rate Limiting Middleware (5000 machine calls/min for clients, 60/min for IP)
$router->addMiddleware(new RateLimitMiddleware(5000, 60, 60));

// ====================================================================
// 1. Health & Ping
// ====================================================================
$router->get('/health', function (Request $req): Response {
    $dbStatus = 'connected';
    $dbError = null;
    $appEnv = strtolower((string)($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'production'));
    $isProd = ($appEnv === 'production');
    try {
        $db = Database::getConnection();
        $db->query("SELECT 1");
    } catch (\Throwable $e) {
        error_log("API v1 Health DB Error: " . $e->getMessage());
        $dbStatus = 'disconnected';
        $dbError = $isProd ? 'Database connection unavailable' : $e->getMessage();
    }

    return Response::json([
        'status'    => ($dbStatus === 'connected') ? 'healthy' : 'degraded',
        'version'   => '1.2.0',
        'service'   => 'AK23 Studio Kits Core API',
        'database'  => [
            'status' => $dbStatus,
            'error'  => $dbError,
        ],
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    ], ($dbStatus === 'connected') ? 200 : 503);
});

// ====================================================================
// 2. OAuth 2.0 Asymmetric Key Exchange & JWT Issuance
// ====================================================================
$currentEnv = strtolower((string)($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'production'));
if ($currentEnv !== 'production') {
    $router->get('/oauth/sample-signature', [OAuthTokenController::class, 'sampleSignature']);
}
$router->post('/oauth/token', [OAuthTokenController::class, 'token']);

// ====================================================================
// 3. High-Performance Bulk Data Sync
// ====================================================================
$router->get(
    '/sync/products',
    [DataSyncController::class, 'syncProducts'],
    [new JwtAuthMiddleware(['products:sync'])]
);

$router->get(
    '/sync/orders',
    [DataSyncController::class, 'syncOrders'],
    [new JwtAuthMiddleware(['orders:sync'])]
);

$router->get(
    '/sync/bundles',
    [DataSyncController::class, 'syncBundles'],
    [new JwtAuthMiddleware(['products:sync'])]
);

// ====================================================================
// 4. User & Dashboard Ecosystem CRUD (Delegated Identity Isolated)
// ====================================================================

// --- Dashboard Overview ---
$router->get('/dashboard', [UserController::class, 'dashboard'], [new JwtAuthMiddleware(['users:read'])]);
$router->get('/user/dashboard', [UserController::class, 'dashboard'], [new JwtAuthMiddleware(['users:read'])]);

// --- Dashboard / User Digital Library CRUD ---
$router->get('/dashboard/library', [UserController::class, 'library'], [new JwtAuthMiddleware(['users:read'])]);
$router->get('/user/library', [UserController::class, 'library'], [new JwtAuthMiddleware(['users:read'])]);

$router->post('/dashboard/library', [UserController::class, 'addToLibrary'], [new JwtAuthMiddleware(['users:write'])]);
$router->post('/user/library', [UserController::class, 'addToLibrary'], [new JwtAuthMiddleware(['users:write'])]);

$router->patch('/dashboard/library/{id}/download', [UserController::class, 'downloadLibraryItem'], [new JwtAuthMiddleware(['users:read'])]);
$router->patch('/user/library/{id}/download', [UserController::class, 'downloadLibraryItem'], [new JwtAuthMiddleware(['users:read'])]);

$router->delete('/dashboard/library/{id}', [UserController::class, 'removeFromLibrary'], [new JwtAuthMiddleware(['users:write'])]);
$router->delete('/user/library/{id}', [UserController::class, 'removeFromLibrary'], [new JwtAuthMiddleware(['users:write'])]);

// --- Dashboard Orders CRUD ---
$router->get('/dashboard/orders', [UserController::class, 'orders'], [new JwtAuthMiddleware(['users:read'])]);
$router->get('/user/orders', [UserController::class, 'orders'], [new JwtAuthMiddleware(['users:read'])]);

$router->get('/dashboard/orders/{id}', [UserController::class, 'getOrderDetails'], [new JwtAuthMiddleware(['users:read'])]);
$router->get('/user/orders/{id}', [UserController::class, 'getOrderDetails'], [new JwtAuthMiddleware(['users:read'])]);

$router->post('/dashboard/orders', [OrderController::class, 'create'], [new JwtAuthMiddleware(['orders:write'])]);
$router->post('/user/orders', [OrderController::class, 'create'], [new JwtAuthMiddleware(['orders:write'])]);

$router->patch('/dashboard/orders/{id}', [UserController::class, 'updateOrder'], [new JwtAuthMiddleware(['users:write'])]);
$router->patch('/user/orders/{id}', [UserController::class, 'updateOrder'], [new JwtAuthMiddleware(['users:write'])]);

$router->delete('/dashboard/orders/{id}', [UserController::class, 'cancelUserOrder'], [new JwtAuthMiddleware(['users:write'])]);
$router->delete('/user/orders/{id}', [UserController::class, 'cancelUserOrder'], [new JwtAuthMiddleware(['users:write'])]);

// --- Affiliate Program CRUD ---
$router->get('/affiliate', [AffiliateController::class, 'getProfile'], [new JwtAuthMiddleware(['users:read'])]);
$router->get('/dashboard/affiliate', [AffiliateController::class, 'getProfile'], [new JwtAuthMiddleware(['users:read'])]);

$router->post('/affiliate', [AffiliateController::class, 'activate'], [new JwtAuthMiddleware(['users:write'])]);
$router->post('/dashboard/affiliate', [AffiliateController::class, 'activate'], [new JwtAuthMiddleware(['users:write'])]);

$router->patch('/affiliate', [AffiliateController::class, 'update'], [new JwtAuthMiddleware(['users:write'])]);
$router->patch('/dashboard/affiliate', [AffiliateController::class, 'update'], [new JwtAuthMiddleware(['users:write'])]);

$router->post('/affiliate/payout', [AffiliateController::class, 'requestPayout'], [new JwtAuthMiddleware(['users:write'])]);
$router->post('/dashboard/affiliate/payout', [AffiliateController::class, 'requestPayout'], [new JwtAuthMiddleware(['users:write'])]);

$router->delete('/affiliate', [AffiliateController::class, 'deactivate'], [new JwtAuthMiddleware(['users:write'])]);
$router->delete('/dashboard/affiliate', [AffiliateController::class, 'deactivate'], [new JwtAuthMiddleware(['users:write'])]);

// --- Dashboard Settings & Preferences CRUD ---
$router->get('/dashboard/settings', [UserController::class, 'getSettings'], [new JwtAuthMiddleware(['users:read'])]);
$router->get('/user/settings', [UserController::class, 'getSettings'], [new JwtAuthMiddleware(['users:read'])]);

$router->put('/dashboard/settings', [UserController::class, 'updateSettings'], [new JwtAuthMiddleware(['users:write'])]);
$router->put('/user/settings', [UserController::class, 'updateSettings'], [new JwtAuthMiddleware(['users:write'])]);

$router->patch('/dashboard/settings', [UserController::class, 'updateSettings'], [new JwtAuthMiddleware(['users:write'])]);
$router->patch('/user/settings', [UserController::class, 'updateSettings'], [new JwtAuthMiddleware(['users:write'])]);

$router->post('/dashboard/settings/password', [UserController::class, 'updatePassword'], [new JwtAuthMiddleware(['users:write'])]);
$router->post('/user/settings/password', [UserController::class, 'updatePassword'], [new JwtAuthMiddleware(['users:write'])]);

$router->delete('/dashboard/settings', [UserController::class, 'resetSettings'], [new JwtAuthMiddleware(['users:write'])]);
$router->delete('/user/settings', [UserController::class, 'resetSettings'], [new JwtAuthMiddleware(['users:write'])]);

// --- User Feature & Catalog Parity Routes ---
$router->get('/offers', [UserController::class, 'offers'], [new JwtAuthMiddleware(['users:read'], null, null, true)]);
$router->get('/user/offers', [UserController::class, 'offers'], [new JwtAuthMiddleware(['users:read'], null, null, true)]);
$router->get('/user/mic-tests', [UserController::class, 'micTests'], [new JwtAuthMiddleware(['users:read'])]);
$router->get('/user/bundles', [UserController::class, 'bundles'], [new JwtAuthMiddleware(['users:read'])]);
$router->put('/user/profile', [UserController::class, 'updateProfile'], [new JwtAuthMiddleware(['users:write'])]);
$router->patch('/user/profile', [UserController::class, 'updateProfile'], [new JwtAuthMiddleware(['users:write'])]);
$router->delete('/user/account', [UserController::class, 'deleteAccount'], [new JwtAuthMiddleware(['users:write'])]);

// ====================================================================
// 5. Products & Inventory CUD
// ====================================================================
$router->post(
    '/products',
    [ProductController::class, 'create'],
    [new JwtAuthMiddleware(['products:write'])]
);

$router->put(
    '/products/{id}',
    [ProductController::class, 'update'],
    [new JwtAuthMiddleware(['products:write'])]
);

$router->patch(
    '/products/{id}',
    [ProductController::class, 'update'],
    [new JwtAuthMiddleware(['products:write'])]
);

$router->post(
    '/inventory/adjust',
    [ProductController::class, 'adjustStock'],
    [new JwtAuthMiddleware(['products:write'])]
);

$router->delete(
    '/products/{id}',
    [ProductController::class, 'delete'],
    [new JwtAuthMiddleware(['products:write'])]
);

// ====================================================================
// 6. Orders & Checkout Engine CUD
// ====================================================================
$router->get(
    '/orders',
    [OrderController::class, 'index'],
    [new JwtAuthMiddleware(['orders:read'])]
);

$router->get(
    '/orders/{id}',
    [OrderController::class, 'show']
);

$router->post(
    '/orders',
    [OrderController::class, 'create'],
    [new JwtAuthMiddleware(['orders:write'])]
);

$router->post(
    '/orders/checkout',
    [OrderController::class, 'create']
);

$router->get(
    '/orders/{id}/invoice',
    [OrderController::class, 'invoice']
);

$router->get(
    '/dashboard/orders/{id}/invoice',
    [OrderController::class, 'invoice']
);

$router->patch(
    '/orders/{id}/status',
    [OrderController::class, 'updateStatus'],
    [new JwtAuthMiddleware(['orders:write'])]
);

$router->delete(
    '/orders/{id}',
    [OrderController::class, 'cancelOrder'],
    [new JwtAuthMiddleware(['orders:write'])]
);

// ====================================================================
// 7. Bundles CUD & Storefront Catalog
// ====================================================================
$router->get('/bundles', [BundleController::class, 'index']);
$router->get('/bundles/{id}', [BundleController::class, 'show']);

$router->post(
    '/bundles',
    [BundleController::class, 'create'],
    [new JwtAuthMiddleware(['bundles:write'])]
);

$router->put(
    '/bundles/{id}',
    [BundleController::class, 'update'],
    [new JwtAuthMiddleware(['bundles:write'])]
);

$router->patch(
    '/bundles/{id}',
    [BundleController::class, 'update'],
    [new JwtAuthMiddleware(['bundles:write'])]
);

$router->delete(
    '/bundles/{id}',
    [BundleController::class, 'delete'],
    [new JwtAuthMiddleware(['bundles:write'])]
);

// ====================================================================
// 8. Growth, Marketing, and Engagement Ecosystem CUD
// ====================================================================
$router->post(
    '/ecosystem/affiliate/register-click',
    [EcosystemController::class, 'registerAffiliateClick']
);

$router->post(
    '/ecosystem/reviews/submit',
    [EcosystemController::class, 'submitReview']
);

$router->post(
    '/ecosystem/share/track',
    [EcosystemController::class, 'trackShare']
);

$router->get(
    '/ecosystem/ads/campaigns',
    [EcosystemController::class, 'getAdCampaigns']
);

$router->get(
    '/discounts',
    [EcosystemController::class, 'getDiscounts'],
    [new JwtAuthMiddleware(['discounts:read'])]
);

$router->get(
    '/discounts/{id}',
    [EcosystemController::class, 'getDiscount'],
    [new JwtAuthMiddleware(['discounts:read'])]
);

$router->post(
    '/discounts',
    [EcosystemController::class, 'createDiscount'],
    [new JwtAuthMiddleware(['discounts:write'])]
);

$router->patch(
    '/discounts/{id}',
    [EcosystemController::class, 'updateDiscount'],
    [new JwtAuthMiddleware(['discounts:write'])]
);

$router->delete(
    '/discounts/{id}',
    [EcosystemController::class, 'deleteDiscount'],
    [new JwtAuthMiddleware(['discounts:write'])]
);

$router->get(
    '/offers',
    [EcosystemController::class, 'getOffers']
);

$router->get(
    '/offers/{id}',
    [EcosystemController::class, 'getOffer']
);

$router->post(
    '/offers',
    [EcosystemController::class, 'createOffer'],
    [new JwtAuthMiddleware(['discounts:write'])]
);

$router->put(
    '/offers/{id}',
    [EcosystemController::class, 'updateOffer'],
    [new JwtAuthMiddleware(['discounts:write'])]
);

$router->patch(
    '/offers/{id}',
    [EcosystemController::class, 'updateOffer'],
    [new JwtAuthMiddleware(['discounts:write'])]
);

$router->delete(
    '/offers/{id}',
    [EcosystemController::class, 'deleteOffer'],
    [new JwtAuthMiddleware(['discounts:write'])]
);

// ====================================================================
// 9. Webhooks Management & Dispatch Testing
// ====================================================================
$router->get(
    '/webhooks',
    [WebhookController::class, 'index'],
    [new JwtAuthMiddleware(['webhooks:manage'])]
);

$router->post(
    '/webhooks/subscribe',
    [WebhookController::class, 'subscribe'],
    [new JwtAuthMiddleware(['webhooks:manage'])]
);

$router->put(
    '/webhooks/{id}',
    [WebhookController::class, 'update'],
    [new JwtAuthMiddleware(['webhooks:manage'])]
);

$router->patch(
    '/webhooks/{id}',
    [WebhookController::class, 'update'],
    [new JwtAuthMiddleware(['webhooks:manage'])]
);

$router->delete(
    '/webhooks/{id}',
    [WebhookController::class, 'delete'],
    [new JwtAuthMiddleware(['webhooks:manage'])]
);

$router->post(
    '/webhooks/dispatch-test',
    function (Request $req): Response {
        $event = (string)($req->getBodyParam('event') ?? 'system.ping');
        $data = (array)($req->getBodyParam('data') ?? ['test' => true]);

        $dispatcher = new WebhookDispatcher();
        $results = $dispatcher->dispatch($event, $data);

        return Response::json([
            'status'  => 'success',
            'event'   => $event,
            'results' => $results,
        ]);
    },
    [new JwtAuthMiddleware(['webhooks:manage'])]
);

// ====================================================================
// 10. Storefront Catalog: Categories & Products
// ====================================================================
$router->get('/categories', [CategoryController::class, 'index']);
$router->get('/categories/{id}', [CategoryController::class, 'show']);
$router->post('/categories', [CategoryController::class, 'create'], [new JwtAuthMiddleware(['categories:write'])]);
$router->put('/categories/{id}', [CategoryController::class, 'update'], [new JwtAuthMiddleware(['categories:write'])]);
$router->patch('/categories/{id}', [CategoryController::class, 'update'], [new JwtAuthMiddleware(['categories:write'])]);
$router->delete('/categories/{id}', [CategoryController::class, 'delete'], [new JwtAuthMiddleware(['categories:write'])]);

$router->get('/subcategories', [CategoryController::class, 'subcategories']);
$router->post('/subcategories', [CategoryController::class, 'createSubcategory'], [new JwtAuthMiddleware(['categories:write'])]);
$router->put('/subcategories/{id}', [CategoryController::class, 'updateSubcategory'], [new JwtAuthMiddleware(['categories:write'])]);
$router->patch('/subcategories/{id}', [CategoryController::class, 'updateSubcategory'], [new JwtAuthMiddleware(['categories:write'])]);
$router->delete('/subcategories/{id}', [CategoryController::class, 'deleteSubcategory'], [new JwtAuthMiddleware(['categories:write'])]);

$router->get('/products', [ProductController::class, 'index']);
$router->get('/products/search', [ProductController::class, 'search']);
$router->get('/products/{id}', [ProductController::class, 'show']);

// ====================================================================
// 11. User Cart, Favorites & Notifications (Server-side Persistence)
// ====================================================================
$router->get('/user/cart', [UserController::class, 'getCart']);
$router->post('/user/cart', [UserController::class, 'addToCart']);
$router->put('/user/cart/{productId}', [UserController::class, 'updateCartItem']);
$router->delete('/user/cart/{productId}', [UserController::class, 'removeCartItem']);
$router->delete('/user/cart', [UserController::class, 'clearCart']);

$router->get('/user/favorites', [UserController::class, 'getFavorites']);
$router->post('/user/favorites/toggle', [UserController::class, 'toggleFavorite']);
$router->delete('/user/favorites/{productId}', [UserController::class, 'removeFavorite']);

$router->get('/user/notifications', [UserController::class, 'notifications'], [new JwtAuthMiddleware(['users:read'])]);
$router->get('/dashboard/notifications', [UserController::class, 'notifications'], [new JwtAuthMiddleware(['users:read'])]);
$router->patch('/user/notifications/{id}/read', [UserController::class, 'markNotificationRead'], [new JwtAuthMiddleware(['users:write'])]);
$router->post('/user/notifications/{id}/read', [UserController::class, 'markNotificationRead'], [new JwtAuthMiddleware(['users:write'])]);
$router->delete('/user/notifications/{id}', [UserController::class, 'deleteNotification'], [new JwtAuthMiddleware(['users:write'])]);

// ====================================================================
// 12. Microphone Testing & Audio Engine
// ====================================================================
$router->get('/mic-test/mics', [MicTestController::class, 'index']);
$router->get('/mic-test/mics/{id}', [MicTestController::class, 'show']);
$router->get('/mic-test/stats', [MicTestController::class, 'stats']);
$router->get('/mic-test/compare', [MicTestController::class, 'compare']);
$router->get('/mic-test/brands', [MicTestController::class, 'brands']);
$router->get('/mic-test/types', [MicTestController::class, 'types']);
$router->get('/mic-test/test-types', [MicTestController::class, 'testTypes']);
$router->post('/mic-test/toggle-status', [MicTestController::class, 'toggleStatus'], [new JwtAuthMiddleware(['products:write'])]);
$router->post('/mic-test/toggle-status.php', [MicTestController::class, 'toggleStatus'], [new JwtAuthMiddleware(['products:write'])]);

$router->post('/mic-test/audio', [MicTestController::class, 'createAudioTest'], [new JwtAuthMiddleware(['products:write'])]);
$router->put('/mic-test/audio/{id}', [MicTestController::class, 'updateAudioTest'], [new JwtAuthMiddleware(['products:write'])]);
$router->patch('/mic-test/audio/{id}', [MicTestController::class, 'updateAudioTest'], [new JwtAuthMiddleware(['products:write'])]);
$router->delete('/mic-test/audio/{id}', [MicTestController::class, 'deleteAudioTest'], [new JwtAuthMiddleware(['products:write'])]);

// ====================================================================
// 13. Customer Reviews & Alibaba-Style Ratings (Full RESTful CRUD)
// ====================================================================
$router->get('/reviews', [ReviewController::class, 'index']);
$router->get('/reviews/attributes', [ReviewController::class, 'attributes']);
$router->get('/reviews/admin', [ReviewController::class, 'adminList'], [new JwtAuthMiddleware(['reviews:read'])]);
$router->post('/reviews', [ReviewController::class, 'submit']);
$router->post('/reviews/vote', [ReviewController::class, 'vote']);
$router->get('/reviews/{id}', [ReviewController::class, 'show']);
$router->put('/reviews/{id}', [ReviewController::class, 'update'], [new JwtAuthMiddleware(['reviews:write'])]);
$router->patch('/reviews/{id}', [ReviewController::class, 'update'], [new JwtAuthMiddleware(['reviews:write'])]);
$router->patch('/reviews/{id}/status', [ReviewController::class, 'updateStatus'], [new JwtAuthMiddleware(['reviews:write'])]);
$router->post('/reviews/{id}/reply', [ReviewController::class, 'reply'], [new JwtAuthMiddleware(['reviews:write'])]);
$router->post('/reviews/{id}/vote', [ReviewController::class, 'vote']);
$router->post('/reviews/{id}/media', [ReviewController::class, 'uploadMedia']);
$router->delete('/reviews/{id}', [ReviewController::class, 'delete'], [new JwtAuthMiddleware(['reviews:write'])]);


// ====================================================================
// 14. Viral Social Share & Targeted Ads Management
// ====================================================================
$router->get('/share/{token}', [EcosystemController::class, 'resolveShare']);
$router->get('/ads/campaigns/{id}', [EcosystemController::class, 'getAdCampaign']);
$router->post('/ads/track', [EcosystemController::class, 'trackAd']);
$router->post('/ads/campaigns', [EcosystemController::class, 'createAdCampaign'], [new JwtAuthMiddleware(['ads:write'])]);
$router->put('/ads/campaigns/{id}', [EcosystemController::class, 'updateAdCampaign'], [new JwtAuthMiddleware(['ads:write'])]);
$router->delete('/ads/campaigns/{id}', [EcosystemController::class, 'deleteAdCampaign'], [new JwtAuthMiddleware(['ads:write'])]);

// ====================================================================
// 15. Site Configuration, Dynamic CMS Content & Global Analytics
// ====================================================================
$router->get('/site/settings', [SiteController::class, 'getSettings']);
$router->get('/settings', [SiteController::class, 'getSettings']);
$router->put('/site/settings', [SiteController::class, 'updateSettings'], [new JwtAuthMiddleware(['settings:write'])]);

$router->get('/site/content', [SiteController::class, 'getContent']);
$router->get('/content', [SiteController::class, 'getContent']);
$router->put('/site/content', [SiteController::class, 'updateContent'], [new JwtAuthMiddleware(['settings:write'])]);

$router->post('/analytics/track', [SiteController::class, 'trackAnalytics']);
$router->get('/analytics/stats', [SiteController::class, 'getAnalyticsStats'], [new JwtAuthMiddleware(['analytics:read'])]);

// ====================================================================
// 16. Payment Gateways, Selcom & Coupon Validation
// ====================================================================
$router->post('/orders/validate-coupon', [PaymentController::class, 'validateCoupon']);
$router->post('/payments/selcom/checkout', [PaymentController::class, 'selcomCheckout']);
$router->post('/payments/selcom/push', [PaymentController::class, 'selcomPush']);
$router->get('/payments/selcom/query/{orderId}', [PaymentController::class, 'selcomQuery']);
$router->post('/payments/selcom/query', [PaymentController::class, 'selcomQuery']);
$router->post('/payments/cash', [PaymentController::class, 'recordCash']);

// ====================================================================
// 17. User Authentication & Identity Exchange
// ====================================================================
$router->get('/auth/me', [AuthController::class, 'me']);
$router->post('/auth/google', [AuthController::class, 'google']);
$router->post('/auth/login', [AuthController::class, 'login']);
$router->post('/auth/register', [AuthController::class, 'register']);
$router->post('/auth/logout', [AuthController::class, 'logout']);

// Dispatch and send response downstream
$response = $router->dispatch($request);
$response->send();

