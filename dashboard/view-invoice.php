<?php
/**
 * AK23 Studio Kits - Standalone Invoice & POS Receipt Viewer
 * Renders branded A4 invoices or 80mm thermal receipts in-app without cross-origin framing issues.
 */

// Allow same-origin iframe embedding for POS receipt preview
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('Content-Type: text/html; charset=UTF-8');
}

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
require_once __DIR__ . '/../api/config.php';

// Ensure X-Frame-Options remains SAMEORIGIN
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
}

$invoiceServiceFile = dirname(__DIR__) . '/api/v1/src/Services/InvoiceService.php';
if (!file_exists($invoiceServiceFile)) {
    http_response_code(500);
    echo '<div style="font-family:sans-serif;padding:2rem;color:#ef4444;">Invoice service unavailable.</div>';
    exit;
}
require_once $invoiceServiceFile;

$id = trim((string)($_GET['id'] ?? $_GET['order_id'] ?? ''));
$format = strtolower(trim((string)($_GET['format'] ?? 'branded')));
if (!in_array($format, ['branded', 'thermal'], true)) {
    $format = 'branded';
}

if (empty($id)) {
    http_response_code(400);
    echo '<div style="font-family:sans-serif;padding:2rem;text-align:center;color:#64748b;">Missing order identifier parameter.</div>';
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? OR order_number = ? LIMIT 1");
$stmt->execute([$id, $id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    http_response_code(404);
    echo '<div style="font-family:sans-serif;padding:2rem;text-align:center;color:#ef4444;">Order not found.</div>';
    exit;
}

$invoiceService = new \App\Api\V1\Services\InvoiceService($pdo);
$invoiceNumber = $invoiceService->ensureInvoiceNumber($order);

$itemStmt = $pdo->prepare("
    SELECT oi.*, 
           COALESCE(NULLIF(oi.product_name, ''), p.name, 'Studio Product') AS product_name, 
           p.slug AS product_slug, 
           COALESCE(p.image_url, '') AS image_url 
    FROM order_items oi 
    LEFT JOIN products p ON oi.product_id = p.id 
    WHERE oi.order_id = ?
");
$itemStmt->execute([$order['id']]);
$items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

$settings = [];
$sStmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
while ($row = $sStmt->fetch(PDO::FETCH_ASSOC)) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

$html = $invoiceService->renderHtml($order, $items, $settings, $format);

if (!empty($_GET['autoprint'])) {
    $autoPrintScript = "<script>window.addEventListener('load', () => { setTimeout(() => window.print(), 300); });</script></body>";
    $html = str_replace('</body>', $autoPrintScript, $html);
}

echo $html;
