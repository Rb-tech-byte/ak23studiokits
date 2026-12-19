<?php
/**
 * AK23 Studio Kits - Dynamic SEO Wrapper
 * This file intercepts requests to provide dynamic Open Graph tags for social sharing.
 * It loads the static index.html and injects product-specific metadata when applicable.
 */

// Never leak PHP errors to the browser as 500 — serve the SPA regardless
ini_set('display_errors', '0');
ini_set('log_errors', '1');

register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        // If a fatal happened before output started, fall back to the raw SPA shell
        if (!headers_sent()) {
            http_response_code(200);
            $fallback = @file_get_contents(__DIR__ . '/dist/index.html');
            if ($fallback) {
                header('Content-Type: text/html; charset=utf-8');
                echo $fallback;
            }
        }
        error_log('Fatal in index.php: ' . $err['message'] . ' @ ' . $err['file'] . ':' . $err['line']);
    }
});

try {
    require_once __DIR__ . '/api/config.php';
} catch (\Throwable $e) {
    error_log('config.php failed: ' . $e->getMessage());
    // Serve the SPA without SEO if backend is down
    $fallback = @file_get_contents(__DIR__ . '/dist/index.html');
    if ($fallback) {
        header('Content-Type: text/html; charset=utf-8');
        echo $fallback;
        exit;
    }
    http_response_code(500);
    echo 'Service temporarily unavailable.';
    exit;
}

// Initialize Analytics Tracking (Server-Side) — never allow analytics to 500 the page
try {
    if (file_exists(__DIR__ . '/api/includes/Analytics.php')) {
        require_once __DIR__ . '/api/includes/Analytics.php';
        Analytics::init($pdo);
        Analytics::trackSession([]);
    }
} catch (\Throwable $e) {
    error_log('Analytics init failed: ' . $e->getMessage());
}

$uri = $_SERVER['REQUEST_URI'];

// Robust Protocol Detection (Handles Proxies/Cloudflare)
$protocol = "http";
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    $protocol = "https";
} elseif (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {
    $protocol = "https";
}

$baseUrl = $protocol . "://$_SERVER[HTTP_HOST]";
$fullUrl = $baseUrl . $uri;

// Calculate Base Path early for subdirectory support (e.g. /ak23studikit/)
$basePath = defined('SITE_URL') ? (parse_url(SITE_URL, PHP_URL_PATH) ?: '/') : '/';
$basePath = rtrim($basePath, '/') . '/';
$siteRoot = rtrim($baseUrl, '/') . (rtrim($basePath, '/') === '' ? '' : rtrim($basePath, '/'));

// Encode spaces/special characters in URL path segments while preserving scheme, host, and query
$encodeUrlPath = static function (?string $url): string {
    if (!$url) return '';
    $parts = @parse_url($url);
    if (!$parts || empty($parts['path'])) {
        return $url;
    }
    $segments = explode('/', $parts['path']);
    $encodedSegments = array_map(static function ($seg) {
        return str_replace('%40', '@', rawurlencode(rawurldecode($seg)));
    }, $segments);
    $encodedPath = implode('/', $encodedSegments);

    $result = '';
    if (!empty($parts['scheme'])) {
        $result .= $parts['scheme'] . '://';
    }
    if (!empty($parts['host'])) {
        $result .= $parts['host'];
    }
    if (!empty($parts['port'])) {
        $result .= ':' . $parts['port'];
    }
    $result .= $encodedPath;
    if (isset($parts['query']) && $parts['query'] !== '') {
        $result .= '?' . $parts['query'];
    }
    if (isset($parts['fragment']) && $parts['fragment'] !== '') {
        $result .= '#' . $parts['fragment'];
    }
    return $result;
};

// Default Meta Tags
$siteName = defined('APP_NAME') ? APP_NAME : 'AK23 Studio Kits';
$title = "AK23 Studio Kits - Premium Digital Products for Music Producers";
$description = "Discover premium presets, sample packs, studio furniture and more for music producers. Shop the best digital studio equipment at AK23 Studio Kits.";

// Use APP_LOGO if defined, otherwise fallback to favicon
$image = defined('APP_LOGO') ? APP_LOGO : ($siteRoot . "/favicon.png");
$imageWidth = '';
$imageHeight = '';
$imageType = '';
$imageAlt = '';
$audioUrl = '';
$audioMime = '';
$type = "website";

// Dynamic meta tags via DB — wrapped in try/catch so any DB/schema error falls back to defaults (no 500)
try {
    if (preg_match('/\/mic-test\/([^\/?#]+)/', $uri, $matches)) {
        $slug = urldecode($matches[1]);
        $slugLower = strtolower($slug);

        if ($slugLower === 'all' || $slugLower === 'all-mics') {
            $title = "Mic Test Lab — Audition Studio Microphones | AK23 Studio Kits";
            $description = "Browse and audition real in-studio microphone recordings. Hear vocal and instrument benchmarks before you buy at AK23 Studio Kits.";
            $imageAlt = 'AK23 Studio Kits Mic Test Lab';
        } elseif ($slugLower === 'compare') {
            $title = "Compare Microphones Side-by-Side | AK23 Studio Kits";
            $description = "Compare studio microphones A/B/C with synchronized waveforms and real in-studio vocal recordings at AK23 Studio Kits.";
            $imageAlt = 'AK23 Studio Kits Microphone Comparison Lab';
        } else {
            $stmt = $pdo->prepare("SELECT id, name, slug, description, image_url FROM products WHERE (slug = ? OR id = ?) AND is_active = 1 LIMIT 1");
            $stmt->execute([$slug, $slug]);
            $mic = $stmt->fetch();

            if ($mic) {
                $trackParam = isset($_GET['track']) ? (int)$_GET['track'] : (isset($_GET['sample']) ? (int)$_GET['sample'] : 0);
                $selectedTrack = null;

                if ($trackParam > 0) {
                    $tStmt = $pdo->prepare("SELECT id, test_type, audio_file FROM mic_audio_tests WHERE id = ? AND mic_id = ? AND audio_file IS NOT NULL AND audio_file != '' LIMIT 1");
                    $tStmt->execute([$trackParam, $mic['id']]);
                    $selectedTrack = $tStmt->fetch() ?: null;
                }
                if (!$selectedTrack) {
                    $tStmt = $pdo->prepare("SELECT id, test_type, audio_file FROM mic_audio_tests WHERE mic_id = ? AND audio_file IS NOT NULL AND audio_file != '' ORDER BY test_type LIMIT 1");
                    $tStmt->execute([$mic['id']]);
                    $selectedTrack = $tStmt->fetch() ?: null;
                }

                $trackLabel = $selectedTrack ? ucwords(str_replace('_', ' ', trim((string)$selectedTrack['test_type']))) : '';

                // Thumbnail = the microphone's own product photo (fallback: first mic media image)
                $micImage = formatImageUrl($mic['image_url'] ?? '');
                if ($micImage === '') {
                    $mStmt = $pdo->prepare("SELECT file_path FROM mic_test_media WHERE mic_id = ? ORDER BY sort_order ASC LIMIT 1");
                    $mStmt->execute([$mic['id']]);
                    $mediaRow = $mStmt->fetch();
                    if ($mediaRow && !empty($mediaRow['file_path'])) {
                        $micImage = formatImageUrl($mediaRow['file_path']);
                    }
                }
                if ($micImage !== '') {
                    $image = $micImage;
                }

                if ($trackParam > 0 && $selectedTrack) {
                    $title = "🎙️ " . $mic['name'] . " — " . $trackLabel . " | AK23 Studio Kits";
                    $description = "Listen to the studio-recorded \"" . $trackLabel . "\" vocal benchmark on " . $mic['name'] . ". Hear real audio & compare microphones live at AK23 Studio Kits.";
                    $type = "music.song";
                } else {
                    $title = "🎙️ " . $mic['name'] . " — Studio Mic Test & Audio Benchmarks | AK23 Studio Kits";
                    $cleanDesc = trim(preg_replace('/\s+/', ' ', strip_tags((string)($mic['description'] ?? ''))));
                    $description = $cleanDesc
                        ? mb_substr($cleanDesc, 0, 150) . ' — Listen to studio audio benchmarks at AK23 Studio Kits.'
                        : "Listen to studio-recorded audio benchmarks for " . $mic['name'] . " and compare microphones live at AK23 Studio Kits.";
                    $type = "website";
                }

                $imageAlt = $mic['name'] . ' Studio Microphone Test';

                if ($selectedTrack && !empty($selectedTrack['audio_file'])) {
                    $rawAudio = trim((string)$selectedTrack['audio_file']);
                    if (stripos($rawAudio, 'http://') !== 0 && stripos($rawAudio, 'https://') !== 0) {
                        $rawAudio = $siteRoot . '/' . ltrim($rawAudio, '/');
                    }
                    $audioUrl = $encodeUrlPath($rawAudio);
                    $ext = strtolower(pathinfo(parse_url($rawAudio, PHP_URL_PATH) ?: $rawAudio, PATHINFO_EXTENSION));
                    $audioMime = match ($ext) {
                        'wav' => 'audio/wav',
                        'ogg' => 'audio/ogg',
                        'm4a' => 'audio/mp4',
                        default => 'audio/mpeg',
                    };
                }
            }
        }
    } else if (preg_match('/\/mic-test\/?($|\?)/', $uri)) {
        $title = "Mic Test Lab — Hear Microphones Before You Buy | AK23 Studio Kits";
        $description = "Test and compare studio microphones with real in-studio vocal and instrument recordings at AK23 Studio Kits.";
        $imageAlt = 'AK23 Studio Kits Mic Test Lab';
    } else if (preg_match('/\/products\/([^\/?#]+)/', $uri, $matches)) {
        $slug = $matches[1];
        $stmt = $pdo->prepare("SELECT name, description, image_url FROM products WHERE slug = ? OR id = ? LIMIT 1");
        $stmt->execute([$slug, $slug]);
        $product = $stmt->fetch();

        if ($product) {
            $title = $product['name'] . " | AK23 Studio Kits";
            $description = trim(preg_replace('/\s+/', ' ', strip_tags($product['description'] ?? '')));
            $productImg = formatImageUrl($product['image_url']);
            if ($productImg) $image = $productImg;
            $type = "product";
        }
    } else if (preg_match('/\/bundles\/([^\/?#]+)/', $uri, $matches)) {
        $slug = $matches[1];
        $stmt = $pdo->prepare("SELECT name, description, image_url FROM bundles WHERE slug = ? OR id = ? LIMIT 1");
        $stmt->execute([$slug, $slug]);
        $bundle = $stmt->fetch();

        if ($bundle) {
            $title = $bundle['name'] . " | AK23 Studio Kits";
            $description = trim(preg_replace('/\s+/', ' ', strip_tags($bundle['description'] ?? '')));
            $bundleImg = formatImageUrl($bundle['image_url']);
            if ($bundleImg) $image = $bundleImg;
            $type = "product";
        }
    } else if (preg_match('/\/shared\/invoice\/([^\/?#]+)/', $uri, $matches)) {
        $token = $matches[1];
        $stmt = $pdo->prepare("SELECT product_ids, order_id FROM shared_links WHERE share_token = ? LIMIT 1");
        $stmt->execute([$token]);
        $shared = $stmt->fetch();

        if ($shared && !empty($shared['order_id'])) {
            $stmt = $pdo->prepare("SELECT order_number, total_tzs, total_usd FROM orders WHERE id = ? LIMIT 1");
            $stmt->execute([$shared['order_id']]);
            $order = $stmt->fetch();
            if ($order) {
                $title = "Invoice #" . $order['order_number'] . " | AK23 Studio Kits";
                $description = "View your order summary and invoice details at AK23 Studio Kits.";
                $type = "website";
            }
        }
    } else if (preg_match('/\/shared\/([^\/?#]+)/', $uri, $matches) || preg_match('/[?&]token=([^&#]+)/', $uri, $matches)) {
        $token = $matches[1];
        $stmt = $pdo->prepare("SELECT product_ids, order_id FROM shared_links WHERE share_token = ? LIMIT 1");
        $stmt->execute([$token]);
        $shared = $stmt->fetch();

        // Check requested language
        $reqLang = $_GET['lang'] ?? $_COOKIE['language'] ?? 'sw';
        $isEnglish = (strtolower((string)$reqLang) === 'en');

        if ($shared) {
            if (!empty($shared['order_id'])) {
                $stmt = $pdo->prepare("SELECT order_number, total_tzs, total_usd FROM orders WHERE id = ? LIMIT 1");
                $stmt->execute([$shared['order_id']]);
                $order = $stmt->fetch();
                if ($order) {
                    $title = "Invoice #" . $order['order_number'] . " | AK23 Studio Kits";
                    $description = $isEnglish 
                        ? "View your order summary and invoice details at AK23 Studio Kits."
                        : "Angalia muhtasari wa ankara yako na taarifa za oda kwenye AK23 Studio Kits.";
                    $type = "website";
                }
            } else {
                $productIds = json_decode($shared['product_ids'] ?? '[]', true);
                if (!empty($productIds)) {
                    $stmt = $pdo->prepare("SELECT name, description, image_url FROM products WHERE id = ? LIMIT 1");
                    $stmt->execute([$productIds[0]]);
                    $product = $stmt->fetch();
                    if ($product) {
                        $hasMore = count($productIds) > 1 ? " & more" : "";
                        if ($isEnglish) {
                            $title = "Boss click here: " . $product['name'] . $hasMore . " | AK23 Studio Kits";
                            $description = "to see more details about the products I selected for you.";
                        } else {
                            $title = "Boss, tafadhali bonyeza link hii: " . $product['name'] . $hasMore . " | AK23 Studio Kits";
                            $description = "kuona taarifa zaidi za bidhaa nilizokuchagulia.";
                        }
                        $sharedImg = formatImageUrl($product['image_url']);
                        if ($sharedImg) $image = $sharedImg;
                        $type = "website";
                    } else {
                        if ($isEnglish) {
                            $title = "Boss click here | AK23 Studio Kits";
                            $description = "to see more details about the products I selected for you.";
                        } else {
                            $title = "Boss, tafadhali bonyeza link hii | AK23 Studio Kits";
                            $description = "kuona taarifa zaidi za bidhaa nilizokuchagulia.";
                        }
                        $type = "website";
                    }
                } else {
                    if ($isEnglish) {
                        $title = "Boss click here | AK23 Studio Kits";
                        $description = "to see more details about the products I selected for you.";
                    } else {
                        $title = "Boss, tafadhali bonyeza link hii | AK23 Studio Kits";
                        $description = "kuona taarifa zaidi za bidhaa nilizokuchagulia.";
                    }
                    $type = "website";
                }
            }
        }
    }
} catch (\Throwable $e) {
    error_log('SEO meta DB lookup failed: ' . $e->getMessage());
}

// Ensure $image is a full URL (if somehow it's still relative) and encode path spaces safely
if ($image && strpos($image, 'http') !== 0) {
    $image = rtrim($siteRoot, '/') . '/' . ltrim($image, '/');
}
if ($image) {
    $image = $encodeUrlPath($image);
}

// Detect environment: serve dev index.html locally, dist/ in production
$is_vite_dev = strpos($_SERVER['HTTP_HOST'] ?? '', ':5173') !== false;

$devIndex  = __DIR__ . '/index.html';
$distIndex = __DIR__ . '/dist/index.html';

$template = false;
// Only use raw index.html if we are explicitly on the Vite dev port
if ($is_vite_dev && file_exists($devIndex)) {
    $template = @file_get_contents($devIndex);
} elseif (file_exists($distIndex)) {
    $template = @file_get_contents($distIndex);
} elseif (file_exists($devIndex)) {
    // Fallback to dev index only if dist doesn't exist
    $template = @file_get_contents($devIndex);
}
if (!$template) {
    die("Error: index.html not found. Run 'npm run build' or ensure dev index.html exists.");
}

// Build Open Graph & Twitter Meta Tags
$escapedSiteName = htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8');
$escapedTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
$escapedDesc = htmlspecialchars($description, ENT_QUOTES, 'UTF-8');
$escapedImage = htmlspecialchars($image, ENT_QUOTES, 'UTF-8');
$escapedImageAlt = htmlspecialchars($imageAlt ?: $title, ENT_QUOTES, 'UTF-8');
$escapedUrl = htmlspecialchars($fullUrl, ENT_QUOTES, 'UTF-8');
$escapedType = htmlspecialchars($type, ENT_QUOTES, 'UTF-8');

$metaLines = [
    '<!-- AK23 SEO FIXED -->',
    '<title>' . $escapedTitle . '</title>',
    '<meta name="description" content="' . $escapedDesc . '" />',
    '<meta property="og:site_name" content="' . $escapedSiteName . '" />',
    '<meta property="og:title" content="' . $escapedTitle . '" />',
    '<meta property="og:description" content="' . $escapedDesc . '" />',
    '<meta property="og:image" content="' . $escapedImage . '" />',
];
if (stripos($image, 'https://') === 0) {
    $metaLines[] = '<meta property="og:image:secure_url" content="' . $escapedImage . '" />';
}
if ($imageType !== '') {
    $metaLines[] = '<meta property="og:image:type" content="' . htmlspecialchars($imageType, ENT_QUOTES, 'UTF-8') . '" />';
}
if ($imageWidth !== '' && $imageHeight !== '') {
    $metaLines[] = '<meta property="og:image:width" content="' . htmlspecialchars($imageWidth, ENT_QUOTES, 'UTF-8') . '" />';
    $metaLines[] = '<meta property="og:image:height" content="' . htmlspecialchars($imageHeight, ENT_QUOTES, 'UTF-8') . '" />';
}
$metaLines[] = '<meta property="og:image:alt" content="' . $escapedImageAlt . '" />';
if ($audioUrl !== '') {
    $escapedAudio = htmlspecialchars($audioUrl, ENT_QUOTES, 'UTF-8');
    $metaLines[] = '<meta property="og:audio" content="' . $escapedAudio . '" />';
    if (stripos($audioUrl, 'https://') === 0) {
        $metaLines[] = '<meta property="og:audio:secure_url" content="' . $escapedAudio . '" />';
    }
    if ($audioMime !== '') {
        $metaLines[] = '<meta property="og:audio:type" content="' . htmlspecialchars($audioMime, ENT_QUOTES, 'UTF-8') . '" />';
    }
}
$metaLines[] = '<meta property="og:url" content="' . $escapedUrl . '" />';
$metaLines[] = '<meta property="og:type" content="' . $escapedType . '" />';
$metaLines[] = '<meta name="twitter:card" content="summary_large_image" />';
$metaLines[] = '<meta name="twitter:title" content="' . $escapedTitle . '" />';
$metaLines[] = '<meta name="twitter:description" content="' . $escapedDesc . '" />';
$metaLines[] = '<meta name="twitter:image" content="' . $escapedImage . '" />';
$metaLines[] = '<meta name="twitter:image:alt" content="' . $escapedImageAlt . '" />';

$metaTags = "\n    " . implode("\n    ", $metaLines) . "\n";

// Remove existing title and meta tags to avoid duplicates (case-insensitive and handles quotes)
$template = preg_replace('/<title>.*?<\/title>/is', '', $template);
$template = preg_replace('/<meta\s+property=["\']og:(?:site_name|title|description|image(?::[a-z_]+)?|audio(?::[a-z_]+)?|url|type)["\'].*?>/is', '', $template);
$template = preg_replace('/<meta\s+name=["\']description["\'].*?>/is', '', $template);
$template = preg_replace('/<meta\s+name=["\']twitter:.*?["\'].*?>/is', '', $template);

// Reuse calculated Base Path for subdirectory support
$apiBaseUrl = rtrim($basePath, '/') . '/api/v1';

$configScript = '<script>window.__AK23_CONFIG__ = ' . json_encode([
    'apiBaseUrl' => $apiBaseUrl,
    'siteUrl'    => defined('SITE_URL') ? rtrim(SITE_URL, '/') : rtrim($siteRoot, '/'),
    'basePath'   => $basePath,
], JSON_UNESCAPED_SLASHES) . ';</script>';

// Inject new tags into <head> (case-insensitive)
if (preg_match('/<head>/i', $template)) {
    $template = preg_replace('/<head>/i', '<head>' . $metaTags . $configScript, $template);
    // Update or inject <base> tag
    if (preg_match('/<base\s+href=["\'].*?["\']>/i', $template)) {
        $template = preg_replace('/<base\s+href=["\'].*?["\']>/i', '<base href="' . $basePath . '">', $template);
    } else {
        $template = preg_replace('/<head>/i', '<head><base href="' . $basePath . '">', $template);
    }
} else {
    // Fallback if <head> is missing (unlikely but safe)
    $template = $metaTags . $configScript . $template;
}

echo $template;

