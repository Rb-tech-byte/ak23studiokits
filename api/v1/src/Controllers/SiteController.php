<?php
declare(strict_types=1);

namespace App\Api\V1\Controllers;

use App\Api\V1\Database\Database;
use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use PDO;
use Throwable;

/**
 * Site Settings, Dynamic Content, and Global Analytics Controller
 * Serves platform configuration, marketing content CMS, exchange rates, and event tracking.
 */
class SiteController
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * GET /api/v1/site/settings
     * Public site settings, exchange rates, branding, contact details.
     */
    public function getSettings(Request $request): Response
    {
        try {
            $stmt = $this->db->query("SELECT setting_key, setting_value FROM settings");
            $raw = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (Throwable $e) {
            error_log("Site settings query error: " . $e->getMessage());
            $raw = [];
        }

        $siteUrl = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';
        $logo = $raw['site_logo'] ?? '/logo.png';
        if (!empty($logo) && !str_starts_with($logo, 'http')) {
            $logo = $siteUrl . '/' . ltrim($logo, '/');
        }

        $exchangeRate = isset($raw['exchange_rate'])
            ? (float)$raw['exchange_rate']
            : (defined('EXCHANGE_RATE') ? (float)EXCHANGE_RATE : 2500.0);

        $data = [
            'site_name' => $raw['site_name'] ?? 'AK23 Studio Kits',
            'site_logo' => $logo,
            'site_description' => $raw['site_description'] ?? 'Premium digital products for music producers and creators',
            'contact_email' => $raw['contact_email'] ?? 'support@ak23studiokits.com',
            'contact_phone' => $raw['contact_phone'] ?? '+255 700 000 000',
            'social_facebook' => $raw['social_facebook'] ?? '',
            'social_twitter' => $raw['social_twitter'] ?? '',
            'social_instagram' => $raw['social_instagram'] ?? '',
            'currency' => $raw['currency'] ?? 'USD',
            'timezone' => $raw['timezone'] ?? 'Africa/Dar_es_Salaam',
            'google_client_id' => $raw['google_client_id'] ?? (defined('GOOGLE_CLIENT_ID') ? GOOGLE_CLIENT_ID : ''),
            'exchange_rate' => $exchangeRate,
        ];

        return Response::success($data);
    }

    /**
     * PUT /api/v1/site/settings
     * Admin update site settings.
     */
    public function updateSettings(Request $request): Response
    {
        $settings = $request->getBody();
        if (empty($settings) || !is_array($settings)) {
            return Response::error('invalid_request', 'Payload must be a key-value object of settings.', 400);
        }

        $stmt = $this->db->prepare("
            INSERT INTO settings (setting_key, setting_value, updated_at)
            VALUES (?, ?, NOW())
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
        ");

        foreach ($settings as $key => $val) {
            $stringVal = is_bool($val) ? ($val ? '1' : '0') : (string)$val;
            $stmt->execute([(string)$key, $stringVal]);
        }

        return Response::success(['message' => 'Site settings updated successfully.']);
    }

    /**
     * GET /api/v1/site/content
     * Public dynamic site content sections, banners, FAQs, hero text.
     */
    public function getContent(Request $request): Response
    {
        try {
            $stmt = $this->db->query("SELECT section_key, content_key, content_value FROM site_content");
            $raw = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log("Site content query error: " . $e->getMessage());
            $raw = [];
        }

        $content = [];
        foreach ($raw as $item) {
            $content[$item['section_key']][$item['content_key']] = $item['content_value'];
        }

        return Response::success($content);
    }

    /**
     * PUT /api/v1/site/content
     * Admin update dynamic content blocks.
     */
    public function updateContent(Request $request): Response
    {
        $section = trim((string)($request->getBodyParam('section_key') ?? ''));
        $key = trim((string)($request->getBodyParam('content_key') ?? ''));
        $value = (string)($request->getBodyParam('content_value') ?? '');

        if ($section === '' || $key === '') {
            return Response::error('invalid_request', 'section_key and content_key are required.', 400);
        }

        $stmt = $this->db->prepare("
            INSERT INTO site_content (section_key, content_key, content_value, updated_at)
            VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE content_value = VALUES(content_value), updated_at = NOW()
        ");
        $stmt->execute([$section, $key, $value]);

        return Response::success([
            'message' => 'Site content updated.',
            'section_key' => $section,
            'content_key' => $key,
            'content_value' => $value
        ]);
    }

    /**
     * POST /api/v1/analytics/track
     * High-performance unified tracking endpoint for sessions, pageviews, and custom telemetry events.
     */
    public function trackAnalytics(Request $request): Response
    {
        $action = trim((string)($request->getBodyParam('action') ?? 'event'));
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $ua = substr((string)$request->getHeader('User-Agent', 'Unknown'), 0, 500);

        try {
            if ($action === 'pageview') {
                $url = (string)($request->getBodyParam('url') ?? '/');
                $title = (string)($request->getBodyParam('title') ?? '');
                $sessionId = (string)($request->getBodyParam('session_id') ?? session_id() ?: bin2hex(random_bytes(16)));

                $stmt = $this->db->prepare("INSERT INTO analytics_pageviews (session_id, page_url, page_title, created_at) VALUES (?, ?, ?, NOW())");
                $stmt->execute([$sessionId, $url, $title]);

                return Response::success(['message' => 'Pageview tracked.']);
            }

            if ($action === 'session') {
                $sessionId = (string)($request->getBodyParam('session_id') ?? session_id() ?: bin2hex(random_bytes(16)));
                $userId = $request->getBodyParam('user_id');
                $referrer = (string)($request->getBodyParam('referrer') ?? $_SERVER['HTTP_REFERER'] ?? '');
                $source = (string)($request->getBodyParam('utm_source') ?? $request->getBodyParam('source') ?? 'direct');
                $medium = (string)($request->getBodyParam('utm_medium') ?? $request->getBodyParam('medium') ?? 'none');
                $campaign = (string)($request->getBodyParam('utm_campaign') ?? $request->getBodyParam('campaign') ?? '');
                $country = (string)($request->getBodyParam('country') ?? 'TZ');
                $city = (string)($request->getBodyParam('city') ?? 'Dar es Salaam');
                $deviceType = (string)($request->getBodyParam('device_type') ?? (str_contains($ua, 'Mobi') ? 'mobile' : 'desktop'));

                $stmt = $this->db->prepare("
                    INSERT INTO analytics_sessions 
                        (session_id, user_id, ip_address, user_agent, referrer, source, medium, campaign, country, city, device_type, created_at)
                    VALUES 
                        (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ON DUPLICATE KEY UPDATE is_returning = 1
                ");
                $stmt->execute([$sessionId, $userId, $ip, $ua, $referrer, $source, $medium, $campaign, $country, $city, $deviceType]);

                return Response::success(['message' => 'Session tracked.', 'session_id' => $sessionId]);
            }

            // Default: Event
            $category = (string)($request->getBodyParam('event_category') ?? $request->getBodyParam('category') ?? 'general');
            $eventAction = (string)($request->getBodyParam('event_action') ?? 'click');
            $label = $request->getBodyParam('event_label') ?? $request->getBodyParam('label');
            $value = $request->getBodyParam('event_value') ?? $request->getBodyParam('value');
            $sessionId = (string)($request->getBodyParam('session_id') ?? session_id() ?: bin2hex(random_bytes(16)));

            $stmt = $this->db->prepare("
                INSERT INTO analytics_events 
                    (session_id, event_category, event_action, event_label, event_value, created_at)
                VALUES 
                    (?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$sessionId, $category, $eventAction, $label ? (string)$label : null, $value !== null ? (float)$value : null]);

            return Response::success(['message' => 'Event tracked.']);
        } catch (Throwable $e) {
            error_log("Analytics tracking error: " . $e->getMessage());
            return Response::success(['message' => 'Telemetry buffered.']);
        }
    }

    /**
     * GET /api/v1/analytics/stats
     * Admin analytics report aggregating sources, pageviews, and visitor geo.
     */
    public function getAnalyticsStats(Request $request): Response
    {
        $days = min(365, max(1, (int)$request->getQueryParam('days', 30)));

        // Traffic by source
        $srcStmt = $this->db->prepare("
            SELECT source, COUNT(*) AS count
            FROM analytics_sessions
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY source
            ORDER BY count DESC
            LIMIT 10
        ");
        $srcStmt->execute([$days]);
        $sources = $srcStmt->fetchAll(PDO::FETCH_ASSOC);

        // Traffic by country
        $countryStmt = $this->db->prepare("
            SELECT country, COUNT(*) AS count
            FROM analytics_sessions
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY country
            ORDER BY count DESC
            LIMIT 10
        ");
        $countryStmt->execute([$days]);
        $countries = $countryStmt->fetchAll(PDO::FETCH_ASSOC);

        // Device distribution
        $deviceStmt = $this->db->prepare("
            SELECT device_type, COUNT(*) AS count
            FROM analytics_sessions
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY device_type
        ");
        $deviceStmt->execute([$days]);
        $devices = $deviceStmt->fetchAll(PDO::FETCH_ASSOC);

        // Top pages
        $pageStmt = $this->db->prepare("
            SELECT page_url AS url, COUNT(*) AS views
            FROM analytics_pageviews
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY page_url
            ORDER BY views DESC
            LIMIT 10
        ");
        $pageStmt->execute([$days]);
        $topPages = $pageStmt->fetchAll(PDO::FETCH_ASSOC);

        return Response::success([
            'days' => $days,
            'sources' => $sources,
            'countries' => $countries,
            'devices' => $devices,
            'top_pages' => $topPages
        ]);
    }
}
