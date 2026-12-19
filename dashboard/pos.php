<?php
/**
 * Point of Sale (POS) Terminal
 * dashboard/pos.php
 *
 * Features:
 *  - Live product search + add to cart
 *  - Customer selector
 *  - Discount & coupon support
 *  - Payment method: cash | card | selcom | mpesa
 *  - Creates order + order_items in DB
 *  - Invoice (branded A4 + thermal) linked per transaction
 *  - All orders tab showing POS & online orders
 *  - CSV export
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/includes/cashlog_backend.php';

$exchangeRate = (float)EXCHANGE_RATE;
if ($exchangeRate <= 0) {
    $exchangeRate = 1;
}
$taxRate = 0.18;
try {
    $taxStmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'tax_rate' LIMIT 1");
    $taxStmt->execute();
    $taxSetting = $taxStmt->fetchColumn();
    if ($taxSetting !== false && $taxSetting !== null && $taxSetting !== '') {
        $rawTaxRate = (float)$taxSetting;
        $taxRate = $rawTaxRate > 1 ? ($rawTaxRate / 100) : $rawTaxRate;
    }
} catch (Exception $e) {}

/* ────────────────────────────────────────────────────────────
   AUTO-MIGRATION: Add POS columns to orders table if missing.
   Runs silently on every page load; safe on repeated calls.
   ──────────────────────────────────────────────────────────── */
$_posMigrations = [
    "ALTER TABLE orders ADD COLUMN source       VARCHAR(20)      NOT NULL DEFAULT 'online' AFTER payment_status",
    "ALTER TABLE orders ADD COLUMN discount_usd DECIMAL(10,2)    NOT NULL DEFAULT 0.00     AFTER tax_tzs",
    "ALTER TABLE orders ADD COLUMN discount_tzs DECIMAL(14,2)    NOT NULL DEFAULT 0.00     AFTER discount_usd",
    "ALTER TABLE orders ADD COLUMN notes        TEXT             NULL                      AFTER discount_tzs",
];
foreach ($_posMigrations as $_sql) {
    try { $pdo->exec($_sql); } catch (PDOException $_e) { /* column already exists — ignore */ }
}
unset($_posMigrations, $_sql, $_e);

/* ════════════════════════════════════════════════════════════
   AJAX HANDLERS
   ════════════════════════════════════════════════════════════ */

// --- Product Search ---
if (isset($_GET['ajax']) && $_GET['ajax'] === 'search_products') {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? '');
    $cat = $_GET['category'] ?? '';
    $params = [];
    $where = "WHERE p.is_active = 1";
    if ($q) { $where .= " AND (p.name LIKE ? OR p.slug LIKE ?)"; $params[] = "%$q%"; $params[] = "%$q%"; }
    if ($cat) { $where .= " AND pc.category_id = ?"; $params[] = $cat; }
    $join = $cat ? "JOIN product_categories pc ON pc.product_id = p.id" : "";
    $perPage = max(1, min(60, (int)($_GET['per_page'] ?? 6)));
    $pg      = max(1, (int)($_GET['pg'] ?? 1));
    $offset  = ($pg - 1) * $perPage;

    // Count for pagination
    $cntStmt = $pdo->prepare("SELECT COUNT(DISTINCT p.id) FROM products p LEFT JOIN product_categories pc2 ON pc2.product_id = p.id LEFT JOIN categories c ON c.id = pc2.category_id $where");
    $cntStmt->execute($params);
    $total = (int)$cntStmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT p.id, p.name, p.price_usd, p.price_tzs, p.image_url, p.slug,
               GROUP_CONCAT(DISTINCT c.name SEPARATOR ', ') AS category_names
        FROM products p
        LEFT JOIN product_categories pc2 ON pc2.product_id = p.id
        LEFT JOIN categories c ON c.id = pc2.category_id
        $where
        GROUP BY p.id
        ORDER BY p.name ASC
        LIMIT $perPage OFFSET $offset
    ");
    $stmt->execute($params);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format and calculate dynamic prices for dashboard use
    foreach ($products as &$p) {
        if ($p['image_url']) {
            $p['image_url'] = formatImageUrl($p['image_url']);
        }
        
        // Ensure displayed prices reflect CURRENT exchange rate
        $p['price_tzs'] = (float)$p['price_tzs'];
        $p['price_usd'] = (float)$p['price_usd'];
        if ($p['price_tzs'] > 0) {
            $p['price_usd'] = round($p['price_tzs'] / $exchangeRate, 2);
        } elseif ($p['price_usd'] > 0) {
            $p['price_tzs'] = round($p['price_usd'] * $exchangeRate, 0);
        }
    }

    echo json_encode([
        'success'  => true,
        'data'     => $products,
        'total'    => $total,
        'page'     => $pg,
        'per_page' => $perPage,
        'pages'    => (int)ceil($total / $perPage),
    ]);
    exit;
}

// --- Create POS Order ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['pos_action'] ?? '') === 'create_order') {
    header('Content-Type: application/json');
    try {
        $userId      = $_POST['user_id'] ?? '';
        $items       = json_decode($_POST['items'] ?? '[]', true);
        $currency    = $_POST['currency'] ?? 'TZS';
        $payMethod   = $_POST['payment_method'] ?? 'cash';
        $payStatus   = $_POST['payment_status'] ?? 'completed';
        $discount    = (float)($_POST['discount'] ?? 0);
        $discType    = $_POST['discount_type'] ?? 'amount'; // amount | percent
        $notes       = trim($_POST['notes'] ?? '');
        $cashierName = $_SESSION['admin_user_name'] ?? 'Admin';

        if (empty($items)) throw new Exception('Cart is empty');
        if (empty($userId)) throw new Exception('Customer is required');

        // Fetch user email
        $userStmt = $pdo->prepare("SELECT email, full_name FROM users WHERE id = ? LIMIT 1");
        $userStmt->execute([$userId]);
        $userRow = $userStmt->fetch();
        if (!$userRow) throw new Exception('User not found');
        
        // Fetch local walkin ID for comparison
        $wStmt = $pdo->prepare("SELECT id FROM users WHERE email = 'walkin@pos.local'");
        $wStmt->execute();
        $localWalkinId = $wStmt->fetchColumn();

        $billingName = $userRow['full_name'];
        if ($userId === $localWalkinId && !empty($_POST['custom_name'])) {
            $billingName = trim($_POST['custom_name']);
        }

        // Build totals
        $subtotalUsd = 0; $subtotalTzs = 0;
        $lineItems = [];
        foreach ($items as $it) {
            $pStmt = $pdo->prepare("SELECT id, name, price_usd, price_tzs FROM products WHERE id = ? AND is_active = 1 LIMIT 1");
            $pStmt->execute([$it['id']]);
            $prod = $pStmt->fetch();
            if (!$prod) throw new Exception("Product not found: " . $it['id']);
            $qty = max(1, (int)$it['qty']);
            // Use TZS as master for dynamic conversion if available
            $priceTzs = (float)$prod['price_tzs'];
            $priceUsd = (float)$prod['price_usd'];
            if ($priceTzs > 0) {
                $priceUsd = round($priceTzs / $exchangeRate, 2);
            } elseif ($priceUsd > 0) {
                $priceTzs = round($priceUsd * $exchangeRate, 0);
            }

            $lineItems[] = [
                'product_id'        => $prod['id'],
                'product_name'      => $prod['name'],
                'product_price_usd' => $priceUsd,
                'product_price_tzs' => $priceTzs,
                'quantity'          => $qty,
                'subtotal_usd'      => round($priceUsd * $qty, 2),
                'subtotal_tzs'      => round($priceTzs * $qty, 0),
            ];
            $subtotalUsd += $priceUsd * $qty;
            $subtotalTzs += $priceTzs * $qty;
        }

        // Apply discount
        if ($discType === 'percent') {
            $discountUsd = round($subtotalUsd * ($discount / 100), 2);
            $discountTzs = round($subtotalTzs * ($discount / 100), 0);
        } else {
            $discountUsd = $currency === 'USD' ? $discount : round($discount / $exchangeRate, 2);
            $discountTzs = $currency === 'TZS' ? $discount : round($discount * $exchangeRate, 0);
        }
        $afterDiscUsd = max(0, $subtotalUsd - $discountUsd);
        $afterDiscTzs = max(0, $subtotalTzs - $discountTzs);

        // VAT calculation
        $includeVat = isset($_POST['include_vat']) && $_POST['include_vat'] == 1;
        $currentTaxRate = $includeVat ? $taxRate : 0;
        
        $taxUsd = round($afterDiscUsd * ($currentTaxRate / (1 + $currentTaxRate)), 2);
        $taxTzs = round($afterDiscTzs * ($currentTaxRate / (1 + $currentTaxRate)), 0);

        // Generate IDs
        $orderId   = 'ord-pos-' . bin2hex(random_bytes(6));
        $orderNum  = 'POS-' . strtoupper(bin2hex(random_bytes(4)));

        $pdo->beginTransaction();

        // Create order
        $pdo->prepare("
            INSERT INTO orders (
                id, order_number, user_id, email,
                subtotal_usd, subtotal_tzs, tax_usd, tax_tzs,
                discount_usd, discount_tzs,
                total_usd, total_tzs, currency,
                payment_method, payment_status,
                billing_full_name, billing_email,
                notes, source, completed_at, created_at, updated_at
            ) VALUES (
                ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?,
                ?, ?, ?,
                ?, ?,
                ?, ?,
                ?, 'pos', NOW(), NOW(), NOW()
            )
        ")->execute([
            $orderId, $orderNum, $userId, $userRow['email'],
            round($afterDiscUsd - $taxUsd, 2), round($afterDiscTzs - $taxTzs, 0), $taxUsd, $taxTzs,
            $discountUsd, $discountTzs,
            $afterDiscUsd, $afterDiscTzs, $currency,
            $payMethod, $payStatus,
            $billingName, $userRow['email'],
            $notes ? "[POS/$cashierName] $notes" : "[POS/$cashierName]",
        ]);

        // Create order items
        $iStmt = $pdo->prepare("
            INSERT INTO order_items (id, order_id, product_id, product_name, product_price_usd, product_price_tzs, quantity, subtotal_usd, subtotal_tzs)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($lineItems as $li) {
            $iStmt->execute([
                'oi-' . bin2hex(random_bytes(6)),
                $orderId, $li['product_id'], $li['product_name'],
                $li['product_price_usd'], $li['product_price_tzs'],
                $li['quantity'], $li['subtotal_usd'], $li['subtotal_tzs'],
            ]);
        }

        // Record cash payment entry (for cash/card POS payments)
        if (in_array($payMethod, ['cash', 'card'])) {
            $amount = $currency === 'TZS' ? $afterDiscTzs : $afterDiscUsd;
            $pdo->prepare("
                INSERT INTO cash_payments (id, order_id, user_id, amount, currency, status, admin_notes)
                VALUES (?, ?, ?, ?, ?, 'approved', ?)
            ")->execute([
                'cpay-' . bin2hex(random_bytes(7)),
                $orderId, $userId, $amount, $currency,
                "[POS/$cashierName] $payMethod payment"
            ]);
        }

        $pdo->commit();

        echo json_encode([
            'success'      => true,
            'order_id'     => $orderId,
            'order_number' => $orderNum,
            'invoice_url'  => "view-invoice.php?id={$orderId}&format=branded",
            'receipt_url'  => "view-invoice.php?id={$orderId}&format=thermal",
            'total_tzs'    => $afterDiscTzs,
            'total_usd'    => $afterDiscUsd,
        ]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --- Share Selection ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['pos_action'] ?? '') === 'share_selection') {
    header('Content-Type: application/json');
    try {
        $items = json_decode($_POST['items'] ?? '[]', true);
        if (empty($items)) throw new Exception('Cart is empty');

        $productIds = array_map(fn($it) => $it['id'], $items);
        $token = bin2hex(random_bytes(16));

        $stmt = $pdo->prepare("INSERT INTO shared_links (share_token, product_ids, created_at) VALUES (?, ?, NOW())");
        $stmt->execute([$token, json_encode($productIds)]);

        echo json_encode([
            'success' => true,
            'token'   => $token,
            'url'     => FRONTEND_URL . '/shared/' . $token
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --- Share Order ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['pos_action'] ?? '') === 'share_order') {
    header('Content-Type: application/json');
    try {
        $orderId = $_POST['order_id'] ?? '';
        if (empty($orderId)) throw new Exception('Order ID is required');

        // Check if order exists
        $stmt = $pdo->prepare("SELECT id FROM orders WHERE id = ? LIMIT 1");
        $stmt->execute([$orderId]);
        if (!$stmt->fetch()) throw new Exception('Order not found');

        // Check if already shared
        $stmt = $pdo->prepare("SELECT share_token FROM shared_links WHERE order_id = ? LIMIT 1");
        $stmt->execute([$orderId]);
        $existing = $stmt->fetch();

        if ($existing) {
            $token = $existing['share_token'];
        } else {
            $token = bin2hex(random_bytes(16));
            $stmt = $pdo->prepare("INSERT INTO shared_links (share_token, order_id, created_at) VALUES (?, ?, NOW())");
            $stmt->execute([$token, $orderId]);
        }

        echo json_encode([
            'success' => true,
            'token'   => $token,
            'url'     => FRONTEND_URL . '/shared/invoice/' . $token
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --- Get Order Details for Editing ---
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['ajax'] ?? '') === 'get_order_details') {
    header('Content-Type: application/json');
    try {
        $orderId = $_GET['id'] ?? '';
        if (!$orderId) throw new Exception('Order ID missing');

        $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$order) throw new Exception('Order not found');
        
        $iStmt = $pdo->prepare("SELECT product_id as id, product_name as name, product_price_usd as price_usd, product_price_tzs as price_tzs, quantity as qty FROM order_items WHERE order_id = ?");
        $iStmt->execute([$orderId]);
        $items = $iStmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'order' => $order, 'items' => $items]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --- Update Entire Order ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['pos_action'] ?? '') === 'update_order') {
    header('Content-Type: application/json');
    try {
        if (!isset($_POST['csrf_token']) || !CsrfService::validate($_POST['csrf_token'])) {
            throw new Exception("Invalid CSRF token.");
        }

        $orderId = $_POST['order_id'] ?? '';
        $userId  = $_POST['user_id'] ?? '';
        $items   = json_decode($_POST['items'] ?? '[]', true);
        $cashierName = $_SESSION['admin_user_name'] ?? 'Admin';
        
        if (!$orderId) throw new Exception('Order ID is required');
        if (empty($items)) throw new Exception('Cart is empty.');
        
        $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND payment_status = 'pending' LIMIT 1");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) throw new Exception('Order not found or not pending.');

        $currency   = $_POST['currency'] ?? 'TZS';
        $payMethod  = $_POST['payment_method'] ?? 'cash';
        $payStatus  = $_POST['payment_status'] ?? 'pending';
        $discount   = (float)($_POST['discount'] ?? 0);
        $discType   = $_POST['discount_type'] ?? 'amount';
        $notes      = trim($_POST['notes'] ?? '');

        // Fetch local walkin ID
        $wStmt = $pdo->prepare("SELECT id FROM users WHERE email = 'walkin@pos.local' LIMIT 1");
        $wStmt->execute();
        $localWalkinId = $wStmt->fetchColumn();

        // Fetch user email
        $userStmt = $pdo->prepare("SELECT email, full_name FROM users WHERE id = ? LIMIT 1");
        $userStmt->execute([$userId]);
        $userRow = $userStmt->fetch();
        
        // If user no longer exists in DB, fallback to walk-in
        if (!$userRow) {
            $userId = $localWalkinId;
            $userRow = ['full_name' => 'Walk-In Customer', 'email' => 'walkin@pos.local'];
        }

        $billingName = $userRow['full_name'];
        if ($userId === $localWalkinId && !empty($_POST['custom_name'])) {
            $billingName = trim($_POST['custom_name']);
        }

        $subtotalUsd = 0; $subtotalTzs = 0;
        $lineItems = [];

        foreach ($items as $it) {
            $pStmt = $pdo->prepare("SELECT id, name, price_usd, price_tzs FROM products WHERE id = ? AND is_active = 1 LIMIT 1");
            $pStmt->execute([$it['id']]);
            $prod = $pStmt->fetch();
            if (!$prod) throw new Exception("Product not found: " . $it['id']);
            $qty = max(1, (int)$it['qty']);
            
            $priceTzs = (float)$prod['price_tzs'];
            $priceUsd = (float)$prod['price_usd'];
            if ($priceTzs > 0) {
                $priceUsd = round($priceTzs / $exchangeRate, 2);
            } elseif ($priceUsd > 0) {
                $priceTzs = round($priceUsd * $exchangeRate, 0);
            }

            $lineItems[] = [
                'product_id'        => $prod['id'],
                'product_name'      => $prod['name'],
                'product_price_usd' => $priceUsd,
                'product_price_tzs' => $priceTzs,
                'quantity'          => $qty,
                'subtotal_usd'      => round($priceUsd * $qty, 2),
                'subtotal_tzs'      => round($priceTzs * $qty, 0),
            ];
            $subtotalUsd += $priceUsd * $qty;
            $subtotalTzs += $priceTzs * $qty;
        }

        // Apply discount
        if ($discType === 'percent') {
            $discountUsd = round($subtotalUsd * ($discount / 100), 2);
            $discountTzs = round($subtotalTzs * ($discount / 100), 0);
        } else {
            $discountUsd = $currency === 'USD' ? $discount : round($discount / $exchangeRate, 2);
            $discountTzs = $currency === 'TZS' ? $discount : round($discount * $exchangeRate, 0);
        }
        $afterDiscUsd = max(0, $subtotalUsd - $discountUsd);
        $afterDiscTzs = max(0, $subtotalTzs - $discountTzs);

        // VAT calculation
        $includeVat = isset($_POST['include_vat']) && $_POST['include_vat'] == 1;
        $currentTaxRate = $includeVat ? $taxRate : 0;
        
        $taxUsd = round($afterDiscUsd * ($currentTaxRate / (1 + $currentTaxRate)), 2);
        $taxTzs = round($afterDiscTzs * ($currentTaxRate / (1 + $currentTaxRate)), 0);

        $pdo->beginTransaction();

        // 1. Update orders table
        $pdo->prepare("
            UPDATE orders SET 
                user_id = ?, billing_full_name = ?, email = ?, billing_email = ?,
                subtotal_usd = ?, subtotal_tzs = ?, tax_usd = ?, tax_tzs = ?,
                discount_usd = ?, discount_tzs = ?,
                total_usd = ?, total_tzs = ?, currency = ?,
                payment_method = ?, payment_status = ?,
                notes = ?, updated_at = NOW()
            WHERE id = ?
        ")->execute([
            $userId, $billingName, $userRow['email'], $userRow['email'],
            round($afterDiscUsd - $taxUsd, 2), round($afterDiscTzs - $taxTzs, 0), $taxUsd, $taxTzs,
            $discountUsd, $discountTzs,
            $afterDiscUsd, $afterDiscTzs, $currency,
            $payMethod, $payStatus,
            $notes ? "[POS/$cashierName] (Edited) $notes" : "[POS/$cashierName] (Edited)",
            $orderId
        ]);

        // 2. Delete old items
        $pdo->prepare("DELETE FROM order_items WHERE order_id = ?")->execute([$orderId]);

        // 3. Insert new items
        $iStmt = $pdo->prepare("
            INSERT INTO order_items (id, order_id, product_id, product_name, product_price_usd, product_price_tzs, quantity, subtotal_usd, subtotal_tzs)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($lineItems as $li) {
            $iStmt->execute([
                'oi-' . bin2hex(random_bytes(6)),
                $orderId, $li['product_id'], $li['product_name'],
                $li['product_price_usd'], $li['product_price_tzs'],
                $li['quantity'], $li['subtotal_usd'], $li['subtotal_tzs'],
            ]);
        }

        // Record cash payment entry if status changed to paid
        if ($payStatus === 'completed' || $payStatus === 'paid') {
            if (in_array($payMethod, ['cash', 'card'])) {
                $amount = $currency === 'TZS' ? $afterDiscTzs : $afterDiscUsd;
                $pdo->prepare("
                    INSERT INTO cash_payments (id, order_id, user_id, amount, currency, status, admin_notes)
                    VALUES (?, ?, ?, ?, ?, 'approved', ?)
                ")->execute([
                    'csh-' . bin2hex(random_bytes(6)),
                    $orderId,
                    $userId,
                    $amount,
                    $currency,
                    $notes ? "POS Paid via $payMethod: $notes" : "POS Paid via $payMethod"
                ]);
            }
            $pdo->prepare("UPDATE orders SET completed_at = NOW() WHERE id = ? AND completed_at IS NULL")->execute([$orderId]);
        }

        $pdo->commit();

        echo json_encode([
            'success' => true,
            'order_id' => $orderId,
            'order_number' => $order['order_number'],
            'total' => $currency === 'TZS' ? 'TZS ' . number_format($afterDiscTzs) : '$' . number_format($afterDiscUsd, 2),
            'invoice_url'  => "view-invoice.php?id={$orderId}&format=branded",
            'receipt_url'  => "view-invoice.php?id={$orderId}&format=thermal"
        ]);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

/* ════════════════════════════════════════════════════════════
   ORDERS TAB DATA
   ════════════════════════════════════════════════════════════ */

// Fetch recent 200 orders for the orders tab
$recentOrders = $pdo->query("
    SELECT o.id, o.order_number, o.total_usd, o.total_tzs, o.currency,
           o.discount_usd, o.discount_tzs, o.subtotal_usd, o.subtotal_tzs,
           o.payment_method, o.payment_status, o.source, o.created_at,
           COALESCE(NULLIF(o.billing_full_name, ''), u.full_name) as full_name, 
           COALESCE(NULLIF(o.billing_email, ''), u.email) as email
    FROM orders o
    LEFT JOIN users u ON u.id = o.user_id
    ORDER BY o.created_at DESC
    LIMIT 500
")->fetchAll(PDO::FETCH_ASSOC);

// Categories for filter
$categories = $pdo->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// --- Ensure Walk-In Customer Exists ---
$walkinStmt = $pdo->prepare("SELECT id FROM users WHERE email = 'walkin@pos.local'");
$walkinStmt->execute();
$walkinId = $walkinStmt->fetchColumn();
if (!$walkinId) {
    $walkinId = 'usr-' . bin2hex(random_bytes(6));
    $pdo->prepare("INSERT INTO users (id, full_name, email, password, role) VALUES (?, 'Walk-In Customer', 'walkin@pos.local', '', 'customer')")->execute([$walkinId]);
}

// Users list
$usersList = $pdo->query("SELECT id, full_name, email FROM users WHERE is_active = 1 ORDER BY full_name ASC LIMIT 300")->fetchAll(PDO::FETCH_ASSOC);

// CSV export for orders
if (isset($_GET['export_orders'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="pos_orders_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, ['Order #', 'Customer', 'Email', 'Total TZS', 'Total USD', 'Payment', 'Status', 'Source', 'Date']);
    foreach ($recentOrders as $ro) {
        fputcsv($out, [
            $ro['order_number'], $ro['full_name'], $ro['email'],
            number_format($ro['total_tzs']), 
            ($ro['total_tzs'] > 0 ? number_format($ro['total_tzs'] / EXCHANGE_RATE, 2) : number_format($ro['total_usd'], 2)),
            $ro['payment_method'], $ro['payment_status'], $ro['source'] ?? 'online',
            date('Y-m-d H:i', strtotime($ro['created_at']))
        ]);
    }
    fclose($out);
    exit;
}

$tab = $_GET['tab'] ?? 'terminal';
if (!in_array($tab, ['terminal', 'orders', 'cashlog'])) $tab = 'terminal';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_NAME ?> Admin | Point of Sale</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include 'includes/theme_script.php'; ?>
    <style>
        /* ── FIX FLEXBOX OVERFLOW ── */
        .main-content, .content-wrapper, .dashboard-container, .orders-panel, .card {
            min-width: 0 !important;
        }

        /* ── POS LAYOUT ── */
        .pos-layout {
            display: grid;
            grid-template-columns: 1fr 380px;
            gap: 1.5rem;
            height: calc(100vh - 160px);
            min-height: 600px;
        }
        .pos-left { display: flex; flex-direction: column; gap: 1rem; overflow: hidden; }
        .pos-right { display: flex; flex-direction: column; gap: 0; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 16px; overflow: hidden; box-shadow: var(--shadow-md); }

        /* ── PRODUCT GRID ── */
        .product-grid-wrapper { display: flex; flex-direction: column; flex: 1; overflow: hidden; background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 16px; }
        .product-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            grid-auto-rows: min-content;
            align-content: start;
            gap: 0.875rem;
            overflow-y: auto;
            flex: 1;
            padding: 1rem;
        }
        @media (max-width: 1200px) { .product-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 700px)  { .product-grid { grid-template-columns: 1fr; } }

        .product-card {
            background: var(--bg-body);
            border: 1.5px solid var(--border-color);
            border-radius: 14px;
            padding: 0;
            cursor: pointer;
            transition: border-color 0.18s, box-shadow 0.18s, transform 0.18s;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            position: relative;
        }
        .product-card:hover {
            border-color: var(--brand-primary);
            transform: translateY(-3px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.3);
        }
        .product-card:active { transform: scale(0.97); }
        .product-card .pc-img-wrap {
            width: 100%; aspect-ratio: 4/3;
            background: #0f172a;
            overflow: hidden; position: relative; flex-shrink: 0;
        }
        .product-card .pc-img-wrap img {
            width: 100%; height: 100%; object-fit: cover;
            transition: transform 0.3s;
        }
        .product-card:hover .pc-img-wrap img { transform: scale(1.06); }
        .pc-no-img {
            width: 100%; height: 100%;
            display: flex; align-items: center; justify-content: center;
            background: #0f172a;
        }
        .product-card .pc-body { padding: 0.75rem; flex: 1; display: flex; flex-direction: column; gap: 0.2rem; background: #ffffff; }
        .product-card .p-cat { font-size: 0.62rem; font-weight: 700; letter-spacing: 0.07em; text-transform: uppercase; color: var(--brand-primary); opacity: 0.8; }
        .product-card .p-name { font-size: 0.85rem; font-weight: 700; color: var(--text-primary); line-height: 1.3; }
        .product-card .pc-footer { display: flex; align-items: center; justify-content: space-between; padding: 0.5rem 0.75rem; border-top: 1px solid var(--border-color); background: #f8fafc; }
        .product-card .p-price { font-size: 0.9rem; font-weight: 800; color: var(--brand-primary); }
        .add-badge {
            width: 28px; height: 28px; border-radius: 8px;
            background: var(--brand-primary); color: white;
            display: flex; align-items: center; justify-content: center;
            font-size: 18px; font-weight: 700; transition: background 0.2s;
            flex-shrink: 0;
        }
        .product-card:hover .add-badge { background: #e07020; }
        /* Pagination */
        .pg-bar { display: flex; align-items: center; justify-content: space-between; padding: 0.6rem 1rem; border-top: 1px solid var(--border-color); flex-shrink: 0; flex-wrap: wrap; gap: 0.5rem; font-size: 0.78rem; color: var(--text-secondary); }
        .pg-btns { display: flex; gap: 4px; flex-wrap: wrap; }
        .pg-btn { padding: 4px 10px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-body); color: var(--text-secondary); cursor: pointer; font-size: 0.75rem; font-weight: 600; transition: all 0.15s;}
        .pg-btn:hover { background: var(--brand-primary); border-color: var(--brand-primary); color: white; }
        .pg-btn.active { background: var(--brand-primary); border-color: var(--brand-primary); color: white; }
        .pg-btn:disabled { opacity: 0.3; cursor: not-allowed; }

        /* ── CART ── */
        .cart-header { padding: 1rem 1.25rem; border-bottom: 1px solid var(--border-color); }
        .cart-header h3 { font-size: 1rem; font-weight: 700; margin: 0; display: flex; align-items: center; gap: 0.5rem; }
        .cart-body { flex: 1; overflow-y: auto; padding: 0.75rem; }
        .cart-item {
            display: grid;
            grid-template-columns: 1fr auto auto;
            align-items: center;
            gap: 0.5rem;
            padding: 0.6rem 0.5rem;
            border-bottom: 1px solid var(--border-color);
            font-size: 0.82rem;
        }
        .cart-item .ci-name { font-weight: 600; }
        .cart-item .ci-price { color: var(--text-secondary); font-size: 0.75rem; }
        .qty-ctrl { display: flex; align-items: center; gap: 4px; }
        .qty-ctrl button { width: 22px; height: 22px; border-radius: 6px; border: 1px solid var(--border-color); background: var(--bg-body); color: var(--text-primary); cursor: pointer; font-size: 14px; display: flex; align-items: center; justify-content: center; }
        .qty-ctrl span { min-width: 24px; text-align: center; font-weight: 700; font-size: 0.8rem; }
        .cart-empty { text-align: center; padding: 3rem 1rem; color: var(--text-secondary); font-size: 0.9rem; }
        .cart-footer { padding: 1rem; border-top: 1px solid var(--border-color); background: var(--bg-body); }
        .cart-totals { font-size: 0.82rem; margin-bottom: 0.75rem; }
        .total-row { display: flex; justify-content: space-between; padding: 3px 0; color: var(--text-secondary); }
        .total-row.grand { font-size: 1.1rem; font-weight: 800; color: var(--text-primary); border-top: 1px solid var(--border-color); padding-top: 0.5rem; margin-top: 0.5rem; }

        /* ── TABS ── */
        .pos-tabs { display: flex; gap: 0.5rem; margin-bottom: 1rem; }
        .pos-tab { padding: 0.5rem 1.25rem; border-radius: 10px; border: 1px solid var(--border-color); background: transparent; color: var(--text-secondary); font-size: 0.85rem; font-weight: 600; cursor: pointer; transition: all 0.2s; text-decoration: none; }
        .pos-tab.active { background: var(--brand-primary); border-color: var(--brand-primary); color: white; box-shadow: 0 4px 12px rgba(251, 176, 52, 0.3); }

        /* ── SEARCH BAR ── */
        .pos-search-bar { display: flex; gap: 0.75rem; align-items: center; padding: 0.75rem 1rem; background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 12px; }
        .pos-search-bar input { flex: 1; background: transparent; border: none; outline: none; color: var(--text-primary); font-size: 0.9rem; }
        .pos-search-bar select { background: var(--bg-body); border: 1px solid var(--border-color); border-radius: 8px; color: var(--text-primary); padding: 0.4rem 0.75rem; font-size: 0.82rem; }

        /* ── STATS ── */
        .pos-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1rem; margin-bottom: 1.5rem; }

        /* ── ORDERS TABLE ── */
        .orders-panel { display: none; }
        .orders-panel.active { display: block; }
        .pos-panel { display: none; }
        .pos-panel.active { display: flex; flex-direction: column; gap: 1rem; }

        /* ── MODALS ── */
        .pos-modal { display: none; position: fixed; inset: 0; background: rgba(0, 0, 0, 0.5); z-index: 9000; align-items: center; justify-content: center; backdrop-filter: blur(8px); padding: 1rem; }
        .pos-modal.open { display: flex; }
        .pos-modal-box { 
            background: var(--bg-card); /* Use variable instead of hardcoded dark slate */
            border: 1px solid var(--border-color); 
            border-radius: 20px; 
            padding: 2.25rem 2rem; 
            width: 480px; 
            max-width: 100%; 
            max-height: calc(100vh - 2rem); 
            overflow-y: auto; 
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            color: var(--text-primary); /* Ensure text is readable */
        }
        .pos-modal-box h2 { font-size: 1.35rem; font-weight: 800; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 0.6rem; color: var(--text-primary); }
        .form-row { margin-bottom: 1rem; }
        .form-row label { display: block; font-size: 0.8rem; font-weight: 700; color: var(--text-secondary); margin-bottom: 0.4rem; letter-spacing: 0.02em; }
        .form-row select, .form-row input, .form-row textarea {
            width: 100%; padding: 0.75rem 0.875rem; 
            background: #ffffff; 
            border: 1px solid var(--border-color); border-radius: 10px;
            color: var(--text-primary); font-size: 0.9rem; font-weight: 500;
            outline: none; transition: all 0.2s;
        }
        .form-row select:focus, .form-row input:focus, .form-row textarea:focus {
            border-color: var(--brand-primary);
            box-shadow: 0 4px 12px rgba(251, 176, 52, 0.1);
        }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .btn-success-lg { width: 100%; padding: 0.875rem; background: #10b981; border: none; border-radius: 12px; color: white; font-weight: 700; font-size: 1rem; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 0.5rem; margin-top: 1rem; transition: transform 0.2s, box-shadow 0.2s; }
        .btn-success-lg:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(16,185,129,0.3); }

        /* ── CUSTOMER DROPDOWN ── */
        .cust-dropdown { display: none; position: absolute; top: calc(100% + 4px); left: 0; right: 0; background: var(--bg-dark); border: 1px solid var(--border-color); border-radius: 10px; z-index: 100; max-height: 220px; overflow-y: auto; box-shadow: 0 10px 25px rgba(0,0,0,0.5); }
        .cust-item { padding: 0.75rem 1rem; cursor: pointer; border-bottom: 1px solid var(--border-color); color: var(--text-secondary); font-size: 0.85rem; }
        .cust-item:hover { background: #f1f5f9; color: var(--text-primary); }
        .cust-item.walkin { background: rgba(251, 176, 52, 0.1); color: var(--brand-primary); font-weight: 700; }
        .cust-item:last-child { border-bottom: none; }

        /* ── SUCCESS RECEIPT MODAL ── */
        .receipt-summary { background: var(--bg-body); border-radius: 12px; padding: 1.25rem; margin: 1rem 0; text-align: center; }
        .receipt-summary .order-num { font-size: 1.5rem; font-weight: 900; color: var(--brand-primary); }
        .receipt-btns { display: flex; gap: 0.75rem; flex-wrap: wrap; }
        .receipt-btns a { flex: 1; text-align: center; padding: 0.75rem; border-radius: 10px; font-weight: 700; font-size: 0.85rem; text-decoration: none; }

        @media (max-width: 900px) {
            .pos-layout { grid-template-columns: 1fr; height: auto; }
            .pos-right { min-height: 400px; }
            .pos-stats { grid-template-columns: 1fr 1fr; }
        }
    </style>
</head>
<body>
<div class="dashboard-container">
    <?php include 'includes/sidebar.php'; ?>
    <main class="main-content">
        <?php include 'includes/topbar.php'; ?>
        <div class="content-wrapper">

            <!-- Page Header -->
            <div class="page-header" style="margin-bottom: 1.5rem;">
                <div>
                    <h1 class="page-title" style="margin:0; display:flex; align-items:center; gap:0.5rem;">
                        <i class='bx bx-store-alt' style="color:var(--brand-primary)"></i> Point of Sale
                    </h1>
                    <p style="color:var(--text-secondary); margin:0;">In-person sales terminal — create orders, print receipts, track all sales</p>
                </div>
                <div style="display:flex; gap:0.75rem; align-items:center;">
                    <a href="?export_orders=1" class="btn" style="display:flex;align-items:center;gap:6px;background:var(--bg-body);border:1px solid var(--border-color);color:var(--text-primary);text-decoration:none;">
                        <i class='bx bx-download'></i> Export Orders
                    </a>
                </div>
            </div>

            <!-- Page Tabs -->
            <div class="pos-tabs">
                <a href="?tab=terminal" class="pos-tab <?= $tab === 'terminal' ? 'active' : '' ?>"><i class='bx bx-laptop'></i> Terminal</a>
                <a href="?tab=orders" class="pos-tab <?= $tab === 'orders' ? 'active' : '' ?>"><i class='bx bx-store-alt'></i> POS Orders</a>
                <a href="?tab=cashlog" class="pos-tab <?= $tab === 'cashlog' ? 'active' : '' ?>"><i class='bx bx-money'></i> Cash Log</a>
            </div>

            <!-- ══ POS TERMINAL ══ -->
            <div id="tab-pos" class="pos-panel <?= ($tab === 'terminal' || $tab === 'cashlog') ? 'active' : '' ?>">
                <?php if ($tab === 'terminal'): ?>
                <div class="pos-search-bar">
                    <i class='bx bx-search' style="color:var(--text-secondary)"></i>
                    <input type="text" id="productSearch" placeholder="Search product by name…">
                    <select id="catFilter">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span id="productCount" style="font-size:0.78rem;color:var(--text-secondary);white-space:nowrap;"></span>
                </div>

                <div class="pos-layout">
                    <!-- Left: Product Grid -->
                    <div class="pos-left">
                        <div class="product-grid-wrapper">
                            <div class="product-grid" id="productGrid">
                                <div style="grid-column:1/-1;text-align:center;padding:3rem;color:var(--text-secondary);">
                                    <i class='bx bx-loader-alt bx-spin' style="font-size:2.5rem;display:block;margin-bottom:0.75rem;opacity:0.4"></i>
                                    Loading products…
                                </div>
                            </div>
                            <div class="pg-bar" id="pgBar" style="display:none">
                                <span id="pgInfo"></span>
                                <div class="pg-btns" id="pgBtns"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Right: Cart -->
                    <div class="pos-right">
                        <div class="cart-header">
                            <h3><i class='bx bx-cart'></i> Cart <span id="cartBadge" style="background:var(--brand-primary);color:white;border-radius:999px;padding:1px 8px;font-size:0.75rem;display:none">0</span></h3>
                        </div>
                        <div class="cart-body" id="cartBody">
                            <div class="cart-empty" id="cartEmpty"><i class='bx bx-cart-alt' style="font-size:2rem;opacity:0.2;display:block;margin-bottom:0.5rem"></i>Add products to get started</div>
                        </div>
                        <div class="cart-footer">
                            <div class="cart-totals" id="cartTotals" style="display:none">
                                <div class="total-row"><span>Subtotal</span><span id="subtotalDisplay">—</span></div>
                                <div class="total-row" id="discountRow" style="display:none;color:#10b981"><span>Discount</span><span id="discountDisplay">—</span></div>
                                <div class="total-row" id="cart-tax-row"><span>VAT (<?= number_format($taxRate * 100, 0) ?>%)</span><span id="taxDisplay">—</span></div>
                                <div class="total-row grand"><span>TOTAL</span><span id="totalDisplay">—</span></div>
                            </div>
                            <div style="display:flex; gap:0.5rem;">
                                <button class="btn btn-primary" style="flex:2;display:flex;align-items:center;justify-content:center;gap:0.5rem;font-size:0.95rem;" id="checkoutBtn" disabled>
                                    <i class='bx bx-credit-card'></i> Process Payment
                                </button>
                                <button class="btn" style="flex:1;display:flex;align-items:center;justify-content:center;gap:0.4rem;font-size:0.85rem;background:var(--bg-body);border:1px solid var(--border-color);color:var(--brand-primary);" id="shareSelectionBtn" disabled>
                                    <i class='bx bx-share-alt'></i> Share
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if ($tab === 'cashlog'): ?>
                    <?php include __DIR__ . '/includes/cashlog_frontend.php'; ?>
                <?php endif; ?>

            </div>

            <!-- ══ ALL ORDERS ══ -->
            <div id="tab-orders" class="orders-panel <?= $tab === 'orders' ? 'active' : '' ?>" style="max-width: 100%; overflow-x: hidden; width: 100%;">
                <div class="card" style="max-width: 100%; overflow-x: hidden; width: 100%; padding: 1.5rem;">
                    
                    <!-- Search & Filters Toolbar -->
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.25rem; gap:1rem; flex-wrap:wrap;">
                        <div style="display:flex; gap:0.6rem; align-items:center; flex-wrap:wrap; flex:1;">
                            <div style="position:relative; min-width:240px; flex:1; max-width:360px;">
                                <i class='bx bx-search' style="position:absolute; left:12px; top:50%; transform:translateY(-50%); color:var(--text-secondary); font-size:1.1rem; pointer-events:none;"></i>
                                <input type="text" id="orderSearch" placeholder="Search orders (ID, customer, email, method)…" style="width:100%; padding:0.6rem 1rem 0.6rem 2.2rem; background:var(--bg-body); border:1px solid var(--border-color); border-radius:10px; color:var(--text-primary); font-size:0.85rem;">
                            </div>

                            <select id="sourceFilter" style="padding:0.6rem 0.75rem; background:var(--bg-body); border:1px solid var(--border-color); border-radius:10px; color:var(--text-primary); font-size:0.82rem; cursor:pointer;">
                                <option value="">All Sources</option>
                                <option value="pos">POS Only</option>
                                <option value="online">Online Only</option>
                            </select>

                            <select id="statusFilter" style="padding:0.6rem 0.75rem; background:var(--bg-body); border:1px solid var(--border-color); border-radius:10px; color:var(--text-primary); font-size:0.82rem; cursor:pointer;">
                                <option value="">All Statuses</option>
                                <option value="completed">Completed / Paid</option>
                                <option value="pending">Pending</option>
                                <option value="failed">Failed / Cancelled</option>
                            </select>

                            <select id="dateFilter" style="padding:0.6rem 0.75rem; background:var(--bg-body); border:1px solid var(--border-color); border-radius:10px; color:var(--text-primary); font-size:0.82rem; cursor:pointer;">
                                <option value="">All Dates</option>
                                <option value="today">Today</option>
                                <option value="yesterday">Yesterday</option>
                                <option value="7days">Last 7 Days</option>
                                <option value="30days">Last 30 Days</option>
                            </select>

                            <button type="button" id="resetOrdersFiltersBtn" class="btn btn-sm" onclick="resetOrdersFilters()" style="padding:0.6rem 0.9rem; background:rgba(255,255,255,0.04); border:1px solid var(--border-color); color:var(--text-secondary); border-radius:10px; cursor:pointer; display:inline-flex; align-items:center; gap:4px;" title="Reset filters">
                                <i class='bx bx-reset'></i> Reset
                            </button>
                        </div>

                        <div style="display:flex; gap:0.6rem; align-items:center;">
                            <label for="pageSizeFilter" style="font-size:0.8rem; color:var(--text-secondary); font-weight:600;">Per page:</label>
                            <select id="pageSizeFilter" style="padding:0.6rem 0.75rem; background:var(--bg-body); border:1px solid var(--border-color); border-radius:10px; color:var(--text-primary); font-size:0.82rem; cursor:pointer;">
                                <option value="5" selected>5</option>
                                <option value="10">10</option>
                                <option value="20">20</option>
                                <option value="50">50</option>
                            </select>
                            <a href="?export_orders=1" class="btn btn-sm" style="background:var(--bg-body); border:1px solid var(--border-color); color:var(--text-primary); padding:0.6rem 1rem; border-radius:10px; display:inline-flex; align-items:center; gap:4px; text-decoration:none; font-weight:600;" title="Export CSV">
                                <i class='bx bx-download'></i> Export
                            </a>
                        </div>
                    </div>

                    <!-- Orders Table -->
                    <div class="table-responsive" style="display: block; max-width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; width: 100%; padding-bottom: 0.5rem;">
                        <table class="table" id="ordersTable" style="min-width: 1000px; width: 100%;">
                            <thead><tr>
                                <th>Order #</th>
                                <th>Customer</th>
                                <th>Total</th>
                                <th>Method</th>
                                <th>Status</th>
                                <th>Source</th>
                                <th>Date</th>
                                <th style="text-align:right">Actions</th>
                            </tr></thead>
                            <tbody id="ordersBody">
                            <?php foreach ($recentOrders as $o): ?>
                            <tr class="order-item-row"
                                data-source="<?= htmlspecialchars(strtolower($o['source'] ?? 'online')) ?>" 
                                data-status="<?= htmlspecialchars(strtolower($o['payment_status'] ?? '')) ?>" 
                                data-date="<?= date('Y-m-d', strtotime($o['created_at'])) ?>" 
                                data-search="<?= htmlspecialchars(strtolower(($o['order_number']??'').' '.($o['full_name']??'').' '.($o['email']??'').' '.($o['payment_method']??'').' '.($o['payment_status']??'').' '.($o['source']??'').' '.($o['total_tzs']??'')), ENT_QUOTES) ?>">
                                <td><span style="font-weight:700">#<?= htmlspecialchars($o['order_number']) ?></span><div style="font-size:0.75rem;color:var(--text-secondary)"><?= date('M d, Y', strtotime($o['created_at'])) ?></div></td>
                                <td><div><?= htmlspecialchars($o['full_name'] ?? 'Guest') ?></div><div style="font-size:0.75rem;color:var(--text-secondary)"><?= htmlspecialchars($o['email'] ?? '') ?></div></td>
                                <td style="font-weight:700;color:var(--accent-cyan)">TZS <?= number_format($o['total_tzs']) ?></td>
                                <td><span style="text-transform:capitalize"><?= htmlspecialchars($o['payment_method'] ?? '—') ?></span></td>
                                <td><span class="badge badge-<?= $o['payment_status'] === 'completed' ? 'success' : ($o['payment_status'] === 'pending' ? 'warning' : 'danger') ?>"><?= ucfirst($o['payment_status']) ?></span></td>
                                <td><span style="background: rgba(251, 176, 52, 0.1); color: var(--brand-primary); padding:2px 10px;border-radius:999px;font-size:0.72rem;font-weight:700"><?= strtoupper($o['source'] ?? 'ONLINE') ?></span></td>
                                <td style="font-size:0.78rem"><?= date('H:i', strtotime($o['created_at'])) ?></td>
                                <td style="text-align:right">
                                    <div style="display:flex;gap:6px;justify-content:flex-end;white-space:nowrap;">
                                        <?php if ($o['payment_status'] === 'pending'): ?>
                                            <button onclick="loadOrderForEditing('<?= $o['id'] ?>')" class="btn btn-sm" style="background:rgba(16,185,129,0.1);color:#10b981;border:1px solid var(--border-color);cursor:pointer;display:inline-flex;align-items:center;gap:4px;" title="Edit Full Order"><i class='bx bx-edit'></i> Edit</button>
                                        <?php endif; ?>
                                        <button onclick="previewInvoice('view-invoice.php?id=<?= $o['id'] ?>&format=branded')" class="btn btn-sm" style="background:var(--bg-body);color:var(--text-primary);border:1px solid var(--border-color);cursor:pointer;display:inline-flex;align-items:center;gap:4px;" title="A4 Invoice"><i class='bx bx-file'></i> A4</button>
                                        <button onclick="previewInvoice('view-invoice.php?id=<?= $o['id'] ?>&format=thermal')" class="btn btn-sm" style="background:var(--bg-body);color:var(--brand-primary);border:1px solid var(--border-color);cursor:pointer;display:inline-flex;align-items:center;gap:4px;" title="Thermal Receipt"><i class='bx bx-receipt'></i> Receipt</button>
                                        <button onclick="shareOrder('<?= $o['id'] ?>')" class="btn btn-sm" style="background:rgba(251,176,52,0.1);color:var(--brand-primary);border:1px solid var(--border-color);cursor:pointer;display:inline-flex;align-items:center;gap:4px;font-weight:700;" title="Share Invoice"><i class='bx bx-share-alt'></i> Share</button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <tr id="noOrdersRow" style="display:none;">
                                <td colspan="8" style="text-align:center;padding:3rem 1rem;color:var(--text-secondary);">
                                    <i class='bx bx-search' style="font-size:2.2rem;display:block;margin-bottom:0.5rem;opacity:0.35;"></i>
                                    <div style="font-weight:600;font-size:0.95rem;color:var(--text-primary);margin-bottom:0.25rem;">No orders match your criteria</div>
                                    <div style="font-size:0.8rem;">Try adjusting your search query or filters.</div>
                                </td>
                            </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Real-Time Pagination Bar -->
                    <div class="orders-pagination-bar" style="display:flex; justify-content:space-between; align-items:center; margin-top:1.25rem; padding-top:1rem; border-top:1px solid var(--border-color); flex-wrap:wrap; gap:1rem;">
                        <div id="ordersPaginationInfo" style="font-size:0.82rem; color:var(--text-secondary); font-weight:600;">
                            Showing 0 orders
                        </div>
                        <div id="ordersPaginationNav" style="display:flex; gap:0.35rem; align-items:center;">
                            <!-- Page buttons dynamically rendered here -->
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </main>
</div>

<!-- ══ SHARE LINK MODAL ══ -->
<div class="pos-modal" id="shareLinkModal">
    <div class="pos-modal-box" style="text-align:center; width: 420px;">
        <h2 style="justify-content:center"><i class='bx bx-share-alt' style="color:var(--brand-primary)"></i> Share Selection</h2>
        <p style="color:var(--text-secondary); font-size:0.85rem; margin-bottom:1.5rem;">Copy the link below or share directly via social apps.</p>
        
        <div style="background:var(--bg-body); border:1px solid var(--border-color); border-radius:12px; padding:0.75rem; display:flex; align-items:center; gap:0.5rem; margin-bottom:1.5rem;">
            <input type="text" id="shareUrlInput" readonly style="flex:1; background:transparent; border:none; outline:none; color:var(--text-primary); font-size:0.85rem; font-family:monospace;">
            <button onclick="previewInvoice(document.getElementById('shareUrlInput').value)" class="btn btn-sm" style="background:rgba(0,217,255,0.1); color:var(--brand-primary); border:1px solid var(--brand-primary); border-radius:8px; padding:6px 12px; cursor:pointer;" title="Preview Public Link">Preview</button>
            <button onclick="copyShareUrl()" class="btn btn-sm" style="background:var(--brand-primary); color:white; border:none; border-radius:8px; padding:6px 12px; cursor:pointer;">Copy</button>
        </div>

        <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:0.75rem; margin-bottom:1.5rem;">
            <a id="shareWa" href="#" target="_blank" style="display:flex; flex-direction:column; align-items:center; gap:0.4rem; padding:0.75rem; border-radius:12px; background:#25D36615; color:#25D366; text-decoration:none; font-weight:700; font-size:0.75rem; border:1px solid #25D36630;">
                <i class='bx bxl-whatsapp' style="font-size:1.5rem;"></i> WhatsApp
            </a>
            <a id="shareEmail" href="#" target="_blank" style="display:flex; flex-direction:column; align-items:center; gap:0.4rem; padding:0.75rem; border-radius:12px; background:#6366f115; color:#6366f1; text-decoration:none; font-weight:700; font-size:0.75rem; border:1px solid #6366f130;">
                <i class='bx bx-envelope' style="font-size:1.5rem;"></i> Email
            </a>
            <a id="shareSms" href="#" target="_blank" style="display:flex; flex-direction:column; align-items:center; gap:0.4rem; padding:0.75rem; border-radius:12px; background:#f59e0b15; color:#f59e0b; text-decoration:none; font-weight:700; font-size:0.75rem; border:1px solid #f59e0b30;">
                <i class='bx bx-message-detail' style="font-size:1.5rem;"></i> SMS
            </a>
        </div>

        <div id="shareTotal" style="color:var(--text-secondary); font-size:0.85rem; margin-bottom:1rem;"></div>

        <button class="btn" style="width:100%; background:var(--bg-body); border:1px solid var(--border-color);" onclick="closeModal('shareLinkModal')">Close</button>
    </div>
</div>

<!-- ══ INVOICE PREVIEW MODAL ══ -->
<div class="pos-modal" id="invoicePreviewModal">
    <div class="pos-modal-box" style="width: 800px; max-width: 95vw; padding: 1.25rem; position: relative;">
        <button type="button" onclick="closeModal('invoicePreviewModal')" style="position: absolute; top: 12px; right: 12px; background: var(--bg-body); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 50%; width: 32px; height: 32px; cursor: pointer; z-index: 100; display:flex; align-items:center; justify-content:center;">&times;</button>
        <div style="height: 70vh;">
            <iframe id="invoiceFrame" src="about:blank" style="width: 100%; height: 100%; border: none; border-radius: 8px; background: white;"></iframe>
        </div>
        <div style="margin-top: 1rem; display: flex; gap: 0.75rem; justify-content: flex-end; flex-wrap: wrap;">
            <button type="button" class="btn" onclick="printInvoiceFrame()" style="background: var(--brand-primary); color: white; padding: 0.6rem 1.5rem; border: none; border-radius: 8px; font-weight: 700; cursor: pointer; display: flex; align-items: center; gap: 6px;">
                <i class='bx bx-printer'></i> Print Receipt
            </button>
            <button type="button" class="btn" onclick="openInvoiceInNewTab()" style="background: rgba(255,255,255,0.06); color: var(--text-primary); border: 1px solid var(--border-color); padding: 0.6rem 1.2rem; border-radius: 8px; cursor: pointer; display: flex; align-items: center; gap: 6px;">
                <i class='bx bx-external-link'></i> Open in New Tab
            </button>
            <button type="button" class="btn" onclick="closeModal('invoicePreviewModal')" style="background: var(--bg-body); color: var(--text-primary); border: 1px solid var(--border-color); padding: 0.6rem 1.5rem; border-radius: 8px; cursor: pointer;">Close</button>
        </div>
    </div>
</div>

<!-- ══ CHECKOUT MODAL ══ -->
<div class="pos-modal" id="checkoutModal">
    <div class="pos-modal-box">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:2rem; padding-bottom: 1.5rem; border-bottom: 2px dashed var(--border-color);">
            <div>
                <h2 style="margin:0; font-size: 1.4rem; color: var(--text-primary); display: flex; align-items: center; gap: 0.5rem; font-weight: 900; letter-spacing: -0.5px;">
                    <span style="background: rgba(245, 158, 11, 0.1); color: var(--brand-primary); padding: 8px; border-radius: 12px; display: flex;"><i class='bx bxs-star'></i></span>
                    Anzisha Studio Ya Ndoto Zako!
                </h2>
                <p style="margin: 0.5rem 0 0 0; color: var(--text-secondary); font-size: 0.85rem; font-weight: 500;">Complete this transaction securely and instantly.</p>
            </div>
            <button type="button" onclick="closeModal('checkoutModal')" style="background:var(--bg-body); border:1px solid var(--border-color); color:var(--text-secondary); width: 36px; height: 36px; border-radius: 50%; cursor:pointer; font-size:1.5rem; display: flex; align-items: center; justify-content: center; transition: all 0.2s;"><i class='bx bx-x'></i></button>
        </div>
        <form id="checkoutForm">
            <?php CsrfService::insertField(); ?>
            <input type="hidden" id="editingOrderId" value="">
            <div class="form-row" style="position:relative;">
                <label>Customer *</label>
                <input type="hidden" id="posCustomer" value="<?= $walkinId ?>">
                <input type="text" id="posCustomerSearch" class="input-field" placeholder="Type name or search users..." autocomplete="off">
                <div id="cDropdown" class="cust-dropdown">
                    <div class="cust-item walkin" data-id="<?= $walkinId ?>" data-name="Walk-In Customer">
                        <i class='bx bx-walk'></i> Walk-In Customer
                    </div>
                    <?php foreach ($usersList as $u): if ($u['id'] === $walkinId) continue; ?>
                        <div class="cust-item c-searchable" data-id="<?= $u['id'] ?>" data-name="<?= htmlspecialchars(addslashes($u['full_name'])) ?>" data-search="<?= htmlspecialchars(strtolower($u['full_name'] . ' ' . $u['email'])) ?>">
                            <div style="font-weight:600; color:var(--text-primary);"><?= htmlspecialchars($u['full_name']) ?></div>
                            <div style="font-size:0.75rem; opacity:0.7; color:var(--text-secondary);"><?= htmlspecialchars($u['email']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem;">
                <div class="form-row">
                    <label>Payment Method</label>
                    <select id="co-method">
                        <option value="cash">Cash</option>
                        <option value="card">Card / POS Machine</option>
                        <option value="selcom">Selcom / M-Pesa</option>
                        <option value="bank_transfer">Bank Transfer</option>
                    </select>
                </div>
                <div class="form-row">
                    <label>Currency</label>
                    <select id="co-currency">
                        <option value="TZS">TZS</option>
                        <option value="USD">USD</option>
                    </select>
                </div>
                <div class="form-row">
                    <label>Status</label>
                    <select id="co-status">
                        <option value="completed">Completed</option>
                        <option value="paid">Paid</option>
                        <option value="pending">Pending</option>
                    </select>
                </div>
            </div>
        <div class="grid-2">
            <div class="form-row">
                <label>Discount</label>
                <input type="number" id="co-discount" value="0" min="0">
            </div>
            <div class="form-row">
                <label>Discount Type</label>
                <select id="co-discount-type" onchange="updateCartTotals()">
                    <option value="amount">Fixed Amount</option>
                    <option value="percent">Percentage (%)</option>
                </select>
            </div>
        </div>
        
        <!-- VAT Toggle -->
        <label style="margin-top: 1rem; margin-bottom: 1.5rem; background: var(--bg-body); border: 2px solid var(--border-color); padding: 1rem; border-radius: 12px; display: flex; align-items: center; gap: 1rem; cursor: pointer; transition: all 0.2s;" onmouseover="this.style.borderColor='var(--brand-primary)'" onmouseout="this.style.borderColor='var(--border-color)'">
            <input type="checkbox" id="co-include-vat" onchange="updateCartTotals()" style="width: 24px; height: 24px; accent-color: var(--brand-primary); cursor: pointer;">
            <div>
                <div style="font-weight: 800; color: var(--text-primary); font-size: 0.9rem;">Include VAT (18%)</div>
                <div style="font-size: 0.75rem; color: var(--text-secondary); margin-top: 2px;">Extract tax from the final amount for official receipts. (Unchecked by default)</div>
            </div>
        </label>
        <div class="form-row">
            <label>Notes (optional)</label>
            <textarea id="co-notes" rows="2" placeholder="Transaction reference, cashier note…"></textarea>
        </div>

        <!-- Order preview -->
        <div style="background:var(--bg-body);border-radius:12px;padding:1rem;margin:0.75rem 0;font-size:0.85rem;">
            <div style="display:flex;justify-content:space-between;margin-bottom:4px;color:var(--text-secondary)"><span>Subtotal</span><span id="co-subtotal">—</span></div>
            <div style="display:flex;justify-content:space-between;margin-bottom:4px;color:#10b981" id="co-disc-row" style="display:none"><span>Discount</span><span id="co-disc-val">—</span></div>
            <div style="display:flex;justify-content:space-between;margin-bottom:4px;color:var(--text-secondary)" id="co-tax-row"><span>VAT <?= number_format($taxRate * 100, 0) ?>%</span><span id="co-tax">—</span></div>
            <div style="display:flex;justify-content:space-between;font-size:1.1rem;font-weight:800;border-top:1px solid var(--border-color);padding-top:0.5rem;margin-top:0.5rem"><span>TOTAL</span><span id="co-total" style="color:var(--brand-primary)">—</span></div>
        </div>

        <div style="display:flex;gap:0.75rem;margin-top:1rem;">
            <button class="btn" style="flex:1;background:var(--bg-body);border:1px solid var(--border-color);" id="cancelCheckout">Cancel</button>
            <button class="btn-success-lg" style="flex:2;margin-top:0" id="completeSale"><i class='bx bx-check-circle'></i> Complete Sale</button>
        </div>
    </div>
</div>


<!-- ══ SUCCESS MODAL ══ -->
<div class="pos-modal" id="successModal">
    <div class="pos-modal-box" style="text-align:center">
        <i class='bx bx-check-circle' style="font-size:4rem;color:#10b981;display:block;margin-bottom:1rem"></i>
        <h2 style="justify-content:center">Sale Complete!</h2>
        <div class="receipt-summary">
            <div style="font-size:0.8rem;color:var(--text-secondary);margin-bottom:0.3rem">ORDER NUMBER</div>
            <div class="order-num" id="s-order-num">—</div>
            <div style="font-size:1.4rem;font-weight:800;margin-top:0.5rem" id="s-total">—</div>
        </div>
        <div class="receipt-btns" style="margin-bottom:1rem">
            <a id="s-invoice-link" href="#" target="_blank" style="background:rgba(251, 176, 52,0.12);color:var(--brand-primary);border-radius:10px;padding:0.75rem;font-weight:700;text-decoration:none;flex:1">
                <i class='bx bx-file'></i> A4 Invoice
            </a>
            <a id="s-receipt-link" href="#" target="_blank" style="background:rgba(251, 176, 52,0.12);color:#6366f1;border-radius:10px;padding:0.75rem;font-weight:700;text-decoration:none;flex:1">
                <i class='bx bx-printer'></i> Print Receipt
            </a>
        </div>
        <button class="btn btn-primary" style="width:100%" id="newSaleBtn"><i class='bx bx-refresh'></i> New Sale</button>
    </div>
</div>

<script>
/* ══════════════════════════════════════
   MODAL UTILS
   ══════════════════════════════════════ */
function openModal(id) { document.getElementById(id)?.classList.add('open'); }
function closeModal(id) { 
    document.getElementById(id)?.classList.remove('open'); 
    if (id === 'invoicePreviewModal') {
        const frame = document.getElementById('invoiceFrame');
        if (frame) frame.src = 'about:blank';
    }
}

/* ══════════════════════════════════════
   CART STATE
   ══════════════════════════════════════ */
let cart = {}; // { productId: { id, name, price_usd, price_tzs, qty } }
const TAX = <?= json_encode($taxRate) ?>;
const EXCHANGE_RATE = <?= json_encode($exchangeRate) ?>;

/* ══════════════════════════════════════
   PRODUCT SEARCH
   ══════════════════════════════════════ */
const PLACEHOLDER_SVG = `data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='200' height='150' viewBox='0 0 200 150'%3E%3Crect width='200' height='150' fill='%231e293b'/%3E%3Crect x='70' y='45' width='60' height='45' rx='6' fill='%23334155'/%3E%3Ccircle cx='85' cy='58' r='7' fill='%23475569'/%3E%3Cpolygon points='70,90 95,62 115,78 130,62 130,90' fill='%23475569'/%3E%3Ctext x='100' y='115' font-family='sans-serif' font-size='11' fill='%2364748b' text-anchor='middle'%3ENo Image%3C/text%3E%3C/svg%3E`;

let _currentPage = 1;
let _lastQ = '';
let _lastCat = '';

let searchTimeout;
function searchProducts(resetPage = true) {
    clearTimeout(searchTimeout);
    if (resetPage) _currentPage = 1;
    searchTimeout = setTimeout(_doSearch, 280);
}

function _doSearch() {
    const searchInput = document.getElementById('productSearch');
    if (!searchInput) return; // Not on the terminal tab
    
    const q   = searchInput.value.trim();
    const cat = document.getElementById('catFilter').value;
    _lastQ   = q;
    _lastCat = cat;
    const grid = document.getElementById('productGrid');
    grid.innerHTML = `<div style="grid-column:1/-1;text-align:center;padding:2.5rem;color:var(--text-secondary)"><i class="bx bx-loader-alt bx-spin" style="font-size:2rem;display:block;margin-bottom:0.5rem"></i>Searching…</div>`;

    fetch(`pos.php?ajax=search_products&q=${encodeURIComponent(q)}&category=${encodeURIComponent(cat)}&pg=${_currentPage}&per_page=6`)
        .then(r => r.json())
        .then(res => {
            const count = res.total ?? res.data.length;
            document.getElementById('productCount').textContent = `${count} product${count !== 1 ? 's' : ''}`;

            if (!res.data.length) {
                grid.innerHTML = `<div style="grid-column:1/-1;text-align:center;padding:3rem;color:var(--text-secondary)">
                    <i class='bx bx-search-alt' style="font-size:2.5rem;opacity:0.25;display:block;margin-bottom:0.75rem"></i>
                    No products match your search
                </div>`;
                document.getElementById('pgBar').style.display = 'none';
                return;
            }

            grid.innerHTML = res.data.map(p => `
                <div class="product-card" data-id="${p.id}" data-name="${escHtml(p.name).replace(/"/g,'&quot;')}" data-price-usd="${parseFloat(p.price_usd)||0}" data-price-tzs="${parseFloat(p.price_tzs)||0}">
                    <div class="pc-img-wrap">
                        ${p.image_url
                            ? `<img src="${escHtml(p.image_url)}" alt="${escHtml(p.name).replace(/"/g,'&quot;')}" loading="lazy">`
                            : `<div class="pc-no-img"><svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="%2334495e" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg></div>`
                        }
                    </div>
                    <div class="pc-body">
                        <div class="p-cat">${p.category_names ? escHtml(p.category_names) : '&nbsp;'}</div>
                        <div class="p-name">${escHtml(p.name)}</div>
                    </div>
                    <div class="pc-footer">
                        <span class="p-price">TZS&nbsp;${numFmt(p.price_tzs)}</span>
                        <span class="add-badge">+</span>
                    </div>
                </div>
            `).join('');

            // Pagination
            const pgBar  = document.getElementById('pgBar');
            const pgInfo = document.getElementById('pgInfo');
            const pgBtns = document.getElementById('pgBtns');
            const totalPages = res.pages ?? 1;
            if (totalPages > 1) {
                pgBar.style.display = 'flex';
                const start = (_currentPage - 1) * 6 + 1;
                const end   = Math.min(_currentPage * 6, res.total);
                pgInfo.textContent = `${start}–${end} of ${res.total}`;
                pgBtns.innerHTML = '';

                const addBtn = (label, pg, disabled, active) => {
                    const b = document.createElement('button');
                    b.className = 'pg-btn' + (active ? ' active' : '');
                    b.textContent = label;
                    b.disabled = disabled;
                    b.onclick = () => { _currentPage = pg; searchProducts(false); };
                    pgBtns.appendChild(b);
                };

                addBtn('‹', _currentPage - 1, _currentPage === 1, false);
                const delta = 2;
                for (let i = 1; i <= totalPages; i++) {
                    if (i === 1 || i === totalPages || (i >= _currentPage - delta && i <= _currentPage + delta)) {
                        addBtn(i, i, false, i === _currentPage);
                    } else if (i === _currentPage - delta - 1 || i === _currentPage + delta + 1) {
                        const s = document.createElement('span'); s.textContent = '…'; s.style.cssText = 'padding:4px 6px;color:var(--text-secondary);font-size:0.75rem';
                        pgBtns.appendChild(s);
                    }
                }
                addBtn('›', _currentPage + 1, _currentPage === totalPages, false);
            } else {
                pgBar.style.display = 'none';
            }
        })
        .catch(() => {
            grid.innerHTML = `<div style="grid-column:1/-1;text-align:center;padding:2rem;color:#f87171"><i class='bx bx-error-circle' style="font-size:2rem;display:block;margin-bottom:0.5rem"></i>Failed to load products</div>`;
        });
}

function escHtml(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
function numFmt(n) { return Number(n).toLocaleString(); }

/* ══════════════════════════════════════
   CART LOGIC
   ══════════════════════════════════════ */
function addToCart(id, name, pUsd, pTzs) {
    if (cart[id]) { cart[id].qty++; }
    else { cart[id] = { id, name, price_usd: parseFloat(pUsd), price_tzs: parseFloat(pTzs), qty: 1 }; }
    renderCart();
    updateCartTotals();
}

function changeQty(id, delta) {
    if (!cart[id]) return;
    cart[id].qty += delta;
    if (cart[id].qty <= 0) delete cart[id];
    renderCart();
    updateCartTotals();
}

function renderCart() {
    const body = document.getElementById('cartBody');
    const empty = document.getElementById('cartEmpty');
    const badge = document.getElementById('cartBadge');
    const btn = document.getElementById('checkoutBtn');
    const totals = document.getElementById('cartTotals');
    const items = Object.values(cart);

    badge.textContent = items.reduce((s, i) => s + i.qty, 0);
    badge.style.display = items.length ? 'inline' : 'none';
    btn.disabled = !items.length;
    if (document.getElementById('shareSelectionBtn')) document.getElementById('shareSelectionBtn').disabled = !items.length;
    totals.style.display = items.length ? 'block' : 'none';

    if (!items.length) { body.innerHTML = ''; body.appendChild(empty); return; }
    if (body.contains(empty)) body.removeChild(empty);

    body.innerHTML = items.map(it => `
        <div class="cart-item">
            <div>
                <div class="ci-name">${escHtml(it.name)}</div>
                <div class="ci-price">TZS ${numFmt(it.price_tzs)} each</div>
            </div>
            <div class="qty-ctrl">
                <button class="qty-btn" data-id="${it.id}" data-delta="-1">−</button>
                <span>${it.qty}</span>
                <button class="qty-btn" data-id="${it.id}" data-delta="1">+</button>
            </div>
            <div style="font-weight:700;font-size:0.82rem;min-width:80px;text-align:right">TZS ${numFmt(it.price_tzs * it.qty)}</div>
        </div>
    `).join('');
}

function getCartTotals() {
    const items = Object.values(cart);
    let subTzs = items.reduce((s, i) => s + i.price_tzs * i.qty, 0);
    let subUsd = items.reduce((s, i) => s + i.price_usd * i.qty, 0);

    const disc = parseFloat(document.getElementById('co-discount')?.value || 0);
    const discType = document.getElementById('co-discount-type')?.value || 'amount';
    const currency = document.getElementById('co-currency')?.value || 'TZS';

    let discTzs = 0, discUsd = 0;
    if (disc > 0) {
        if (discType === 'percent') { discTzs = subTzs * disc / 100; discUsd = subUsd * disc / 100; }
        else { discTzs = currency === 'TZS' ? disc : disc * EXCHANGE_RATE; discUsd = currency === 'USD' ? disc : disc / EXCHANGE_RATE; }
    }
    const afterTzs = Math.max(0, subTzs - discTzs);
    const afterUsd = Math.max(0, subUsd - discUsd);
    const includeVat = document.getElementById('co-include-vat') ? document.getElementById('co-include-vat').checked : false;
    const currentTaxRate = includeVat ? TAX : 0;
    
    const taxTzs = afterTzs * currentTaxRate / (1 + currentTaxRate);
    const taxUsd = afterUsd * currentTaxRate / (1 + currentTaxRate);
    return { subTzs, subUsd, discTzs, discUsd, afterTzs, afterUsd, taxTzs, taxUsd };
}

function updateCartTotals() {
    const t = getCartTotals();
    const fmt = (n) => 'TZS ' + numFmt(Math.round(n));

    // Cart footer
    document.getElementById('subtotalDisplay').textContent = fmt(t.subTzs);
    const ctr = document.getElementById('cart-tax-row');
    if (ctr) {
        if (t.taxTzs > 0) { ctr.style.display = 'flex'; document.getElementById('taxDisplay').textContent = fmt(t.taxTzs); }
        else { ctr.style.display = 'none'; }
    } else {
        document.getElementById('taxDisplay').textContent = fmt(t.taxTzs);
    }
    document.getElementById('totalDisplay').textContent = fmt(t.afterTzs);
    const dr = document.getElementById('discountRow');
    if (t.discTzs > 0) { dr.style.display = 'flex'; document.getElementById('discountDisplay').textContent = '− ' + fmt(t.discTzs); }
    else dr.style.display = 'none';

    // Modal preview
    if (document.getElementById('co-subtotal')) {
        document.getElementById('co-subtotal').textContent = fmt(t.subTzs);
        const coTr = document.getElementById('co-tax-row');
        if (coTr) {
            if (t.taxTzs > 0) { coTr.style.display = 'flex'; document.getElementById('co-tax').textContent = fmt(t.taxTzs); }
            else { coTr.style.display = 'none'; }
        } else {
            document.getElementById('co-tax').textContent = fmt(t.taxTzs);
        }
        document.getElementById('co-total').textContent = fmt(t.afterTzs);
        const cdr = document.getElementById('co-disc-row');
        if (t.discTzs > 0) { cdr.style.display = 'flex'; document.getElementById('co-disc-val').textContent = '− ' + fmt(t.discTzs); }
        else cdr.style.display = 'none';
    }
}

/* ══════════════════════════════════════
   CHECKOUT
   ══════════════════════════════════════ */
function openCheckoutModal() {
    if (!Object.keys(cart).length) return;
    updateCartTotals();
    openModal('checkoutModal');
}

/* ── CUSTOMER DROPDOWN LOGIC ── */
function filterCustomers() {
    const searchInput = document.getElementById('posCustomerSearch');
    const q = searchInput.value.toLowerCase();
    
    // While typing, default to Walk-In so custom typed name is used
    document.getElementById('posCustomer').value = '<?= $walkinId ?>';

    document.querySelectorAll('.c-searchable').forEach(el => {
        if (el.dataset.search.includes(q)) el.style.display = 'block';
        else el.style.display = 'none';
    });
    document.getElementById('cDropdown').style.display = 'block';
}
function selectCust(id, name) {
    document.getElementById('posCustomer').value = id;
    document.getElementById('posCustomerSearch').value = name;
    document.getElementById('cDropdown').style.display = 'none';
}


async function submitOrder() {
    const customer = document.getElementById('posCustomer').value;
    if (!customer) { alert('Please select a customer'); return; }
    if (!Object.keys(cart).length) { alert('Cart is empty'); return; }

    if (!navigator.onLine) {
        alert('Your browser reports you are OFFLINE. Please check your network connection.');
        return;
    }

    const items = Object.values(cart).map(i => ({ id: i.id, qty: i.qty }));
    const body = new FormData();
    const editingId = document.getElementById('editingOrderId')?.value;
    
    if (editingId) {
        body.append('pos_action', 'update_order');
        body.append('order_id', editingId);
    } else {
        body.append('pos_action', 'create_order');
    }
    
    body.append('csrf_token', '<?= CsrfService::getToken() ?>');
    body.append('user_id', customer);
    
    if (customer === '<?= $walkinId ?>') {
        const typedName = document.getElementById('posCustomerSearch').value.trim();
        if (typedName && typedName.toLowerCase() !== 'walk-in customer') {
            body.append('custom_name', typedName);
        }
    }

    body.append('items', JSON.stringify(items));
    body.append('currency', document.getElementById('co-currency').value);
    body.append('payment_method', document.getElementById('co-method').value);
    body.append('payment_status', document.getElementById('co-status').value);
    body.append('discount', document.getElementById('co-discount').value);
    body.append('discount_type', document.getElementById('co-discount-type').value);
    body.append('include_vat', document.getElementById('co-include-vat') ? (document.getElementById('co-include-vat').checked ? 1 : 0) : 0);
    body.append('notes', document.getElementById('co-notes').value);

    const btn = document.querySelector('#checkoutModal .btn-success-lg');
    const originalText = btn.innerHTML;
    btn.disabled = true; btn.innerHTML = '<i class="bx bx-loader-alt bx-spin"></i> Processing…';

    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 15000); // 15s timeout

    try {
        // POS order submission
        const res = await fetch('pos.php', { 
            method: 'POST', 
            body,
            signal: controller.signal 
        });
        clearTimeout(timeoutId);
        
        if (!res.ok) {
            throw new Error(`Server responded with ${res.status}: ${res.statusText}`);
        }

        const data = await res.json();
        btn.disabled = false; btn.innerHTML = originalText;

        if (data.success) {
            closeModal('checkoutModal');
            showSuccess(data);
        } else {
            console.error('POS: Order failed at server level', data);
            alert('Order Error: ' + (data.message || 'Unknown error'));
        }
    } catch (e) {
        clearTimeout(timeoutId);
        btn.disabled = false; btn.innerHTML = originalText;
        console.error('POS: Network or Execution Error', e);
        
        if (e.name === 'AbortError') {
            alert('The request timed out. The server might be slow or unreachable.');
        } else if (e.message.includes('INTERNET_DISCONNECTED') || !navigator.onLine) {
            alert('Network Disconnected: The browser thinks you are offline. Check your internet/local connection.');
        } else {
            alert('Network/System Error: ' + e.message + '\n\nCheck the browser console (F12) for deep details.');
        }
    }
}

function showSuccess(data) {
    document.getElementById('s-order-num').textContent = '#' + data.order_number;
    document.getElementById('s-total').textContent = 'TZS ' + numFmt(Math.round(data.total_tzs));
    document.getElementById('s-invoice-link').onclick = (e) => { e.preventDefault(); previewInvoice(data.invoice_url); };
    document.getElementById('s-receipt-link').onclick = (e) => { e.preventDefault(); previewInvoice(data.receipt_url); };
    openModal('successModal');

    // Auto-open thermal preview in-app instead of new tab
    previewInvoice(data.receipt_url);
}

function previewInvoice(url) {
    if (!url) return;

    // For shared links (React pages e.g. /shared/invoice/:token), open in new tab
    if (url.includes('/shared/')) {
        window.open(url, '_blank');
        return;
    }

    // Normalize any legacy or absolute URLs to local view-invoice.php
    let targetUrl = url;
    const routeMatch = url.match(/view-invoice\/([a-zA-Z0-9_\-]+)\/([a-zA-Z0-9_\-]+)/);
    if (routeMatch) {
        targetUrl = `view-invoice.php?id=${encodeURIComponent(routeMatch[1])}&format=${encodeURIComponent(routeMatch[2])}`;
    } else if (url.includes('view-invoice.php')) {
        const idx = url.indexOf('view-invoice.php');
        targetUrl = url.substring(idx);
    }

    const iframe = document.getElementById('invoiceFrame');
    if (iframe) {
        iframe.src = targetUrl;
        openModal('invoicePreviewModal');
    } else {
        window.open(targetUrl, '_blank');
    }
}

function printInvoiceFrame() {
    const iframe = document.getElementById('invoiceFrame');
    if (!iframe) return;
    try {
        if (iframe.contentWindow) {
            iframe.contentWindow.focus();
            iframe.contentWindow.print();
            return;
        }
    } catch (e) {
        console.warn('Direct frame printing blocked, falling back to window.open:', e);
    }
    // Fallback: open in new tab with autoprint
    if (iframe.src && iframe.src !== 'about:blank') {
        const sep = iframe.src.includes('?') ? '&' : '?';
        window.open(iframe.src + sep + 'autoprint=1', '_blank');
    }
}

function openInvoiceInNewTab() {
    const iframe = document.getElementById('invoiceFrame');
    if (iframe && iframe.src && iframe.src !== 'about:blank') {
        window.open(iframe.src, '_blank');
    }
}

/* ══════════════════════════════════════
   SHARING LOGIC
   ══════════════════════════════════════ */
async function shareSelection() {
    const items = Object.values(cart);
    if (!items.length) return;

    const btn = document.getElementById('shareSelectionBtn');
    const originalHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="bx bx-loader-alt bx-spin"></i>';

    try {
        const body = new FormData();
        body.append('pos_action', 'share_selection');
        body.append('csrf_token', '<?= CsrfService::getToken() ?>');
        body.append('items', JSON.stringify(items));
        
        const res = await fetch('pos.php', { method: 'POST', body });
        const data = await res.json();
        
        if (data.success) {
            openShareModal(data.url, "Check out this selection from AK23 Studio!");
        } else {
            alert('Sharing failed: ' + (data.message || 'Unknown error'));
        }
    } catch (e) {
        console.error('Sharing Error:', e);
        alert('Network error while sharing selection.');
    } finally {
        btn.disabled = false;
        btn.innerHTML = originalHtml;
    }
}

async function shareOrder(orderId) {
    try {
        const body = new FormData();
        body.append('pos_action', 'share_order');
        body.append('csrf_token', '<?= CsrfService::getToken() ?>');
        body.append('order_id', orderId);
        
        const res = await fetch('pos.php', { method: 'POST', body });
        const data = await res.json();
        
        if (data.success) {
            openShareModal(data.url, "Your invoice from AK23 Studio is ready!");
        } else {
            alert('Sharing failed: ' + (data.message || 'Unknown error'));
        }
    } catch (e) {
        console.error('Sharing Error:', e);
        alert('Network error while sharing order.');
    }
}

function openShareModal(url, message) {
    document.getElementById('shareUrlInput').value = url;
    
    const encodedUrl = encodeURIComponent(url);
    const encodedText = encodeURIComponent(message);
    
    document.getElementById('shareWa').href = `https://wa.me/?text=${encodedText}%20${encodedUrl}`;
    document.getElementById('shareEmail').href = `mailto:?subject=${encodedText}&body=Hello,%20view%20it%20here:%20${encodedUrl}`;
    document.getElementById('shareSms').href = `sms:?body=${encodedText}%20${encodedUrl}`;
    
    updateShareModalTotal();
    
    openModal('shareLinkModal');
}

function updateShareModalTotal() {
    const items = Object.values(cart);
    let total = 0;
    items.forEach(item => {
        total += item.price_tzs * item.qty;
    });
    const shareTotal = document.getElementById('shareTotal');
    if (shareTotal) {
        shareTotal.textContent = 'Total: TZS ' + total.toLocaleString();
    }
}

function copyShareUrl() {
    const input = document.getElementById('shareUrlInput');
    input.select();
    input.setSelectionRange(0, 99999);
    navigator.clipboard.writeText(input.value);
    
    const btn = event.target;
    const originalText = btn.textContent;
    btn.textContent = 'Copied!';
    btn.style.background = '#10b981';
    setTimeout(() => {
        btn.textContent = originalText;
        btn.style.background = '';
    }, 2000);
}

/* ══════════════════════════════════════
   ORDERS TAB: REAL-TIME SEARCH, FILTER & PAGINATION
   ══════════════════════════════════════ */
let ordersCurrentPage = 1;
let orderSearchTimeout = null;

function getFilterDates() {
    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    const toYmd = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

    const todayStr = toYmd(now);

    const yDate = new Date(now);
    yDate.setDate(now.getDate() - 1);
    const yesterdayStr = toYmd(yDate);

    const d7Date = new Date(now);
    d7Date.setDate(now.getDate() - 7);
    const d7Str = toYmd(d7Date);

    const d30Date = new Date(now);
    d30Date.setDate(now.getDate() - 30);
    const d30Str = toYmd(d30Date);

    return { todayStr, yesterdayStr, d7Str, d30Str };
}

function onOrderSearchInput() {
    clearTimeout(orderSearchTimeout);
    orderSearchTimeout = setTimeout(() => {
        ordersCurrentPage = 1;
        applyOrdersFilter();
    }, 150);
}

function filterOrders() {
    ordersCurrentPage = 1;
    applyOrdersFilter();
}

function applyOrdersFilter() {
    const tableBody = document.getElementById('ordersBody');
    if (!tableBody) return;

    const rows = Array.from(tableBody.querySelectorAll('tr.order-item-row'));
    if (!rows.length) return;

    const searchInput = document.getElementById('orderSearch');
    const sourceSelect = document.getElementById('sourceFilter');
    const statusSelect = document.getElementById('statusFilter');
    const dateSelect = document.getElementById('dateFilter');
    const pageSizeSelect = document.getElementById('pageSizeFilter');

    const q = (searchInput?.value || '').trim().toLowerCase();
    const source = (sourceSelect?.value || '').toLowerCase();
    const status = (statusSelect?.value || '').toLowerCase();
    const dateFilter = dateSelect?.value || '';
    const pageSize = parseInt(pageSizeSelect?.value || '5', 10) || 5;

    const { todayStr, yesterdayStr, d7Str, d30Str } = getFilterDates();

    const matchingRows = rows.filter(row => {
        const rowSearch = (row.dataset.search || '').toLowerCase();
        const rowSource = (row.dataset.source || '').toLowerCase();
        const rowStatus = (row.dataset.status || '').toLowerCase();
        const rowDate = row.dataset.date || '';

        // Search text check (order #, customer name, email, payment method, status, source, total)
        if (q && !rowSearch.includes(q)) return false;

        // Source check
        if (source && rowSource !== source) return false;

        // Status check
        if (status) {
            if (status === 'completed') {
                if (rowStatus !== 'completed' && rowStatus !== 'paid') return false;
            } else if (status === 'pending') {
                if (rowStatus !== 'pending') return false;
            } else if (status === 'failed') {
                if (rowStatus !== 'failed' && rowStatus !== 'cancelled') return false;
            } else if (rowStatus !== status) {
                return false;
            }
        }

        // Date check
        if (dateFilter) {
            if (dateFilter === 'today' && rowDate !== todayStr) return false;
            if (dateFilter === 'yesterday' && rowDate !== yesterdayStr) return false;
            if (dateFilter === '7days' && (rowDate < d7Str || rowDate > todayStr)) return false;
            if (dateFilter === '30days' && (rowDate < d30Str || rowDate > todayStr)) return false;
        }

        return true;
    });

    const total = matchingRows.length;
    const totalPages = Math.max(1, Math.ceil(total / pageSize));

    if (ordersCurrentPage > totalPages) ordersCurrentPage = totalPages;
    if (ordersCurrentPage < 1) ordersCurrentPage = 1;

    const startIndex = (ordersCurrentPage - 1) * pageSize;
    const endIndex = Math.min(startIndex + pageSize, total);

    // Hide all rows
    rows.forEach(r => r.style.display = 'none');

    // Show current page matching rows
    for (let i = startIndex; i < endIndex; i++) {
        matchingRows[i].style.display = '';
    }

    // Toggle No Orders Found row
    const noRow = document.getElementById('noOrdersRow');
    if (noRow) {
        noRow.style.display = total === 0 ? '' : 'none';
    }

    // Update pagination info text
    const infoEl = document.getElementById('ordersPaginationInfo');
    if (infoEl) {
        if (total === 0) {
            infoEl.textContent = 'Showing 0 orders';
        } else {
            const startNum = startIndex + 1;
            const endNum = endIndex;
            const isFiltered = total < rows.length;
            infoEl.innerHTML = `Showing <strong style="color:var(--text-primary)">${startNum}–${endNum}</strong> of <strong style="color:var(--text-primary)">${total}</strong> orders` +
                (isFiltered ? ` <span style="opacity:0.75;font-weight:400">(filtered from ${rows.length})</span>` : '');
        }
    }

    // Render pagination navigation
    renderOrdersPaginationNav(totalPages, total);
}

function renderOrdersPaginationNav(totalPages, total) {
    const nav = document.getElementById('ordersPaginationNav');
    if (!nav) return;
    nav.innerHTML = '';

    if (totalPages <= 1 && total <= 5) {
        return;
    }

    const btnStyle = 'padding:0.4rem 0.75rem; border-radius:8px; border:1px solid var(--border-color); background:var(--bg-body); color:var(--text-primary); font-size:0.82rem; font-weight:600; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; min-width:34px; height:34px; transition:all 0.15s;';
    const activeBtnStyle = 'padding:0.4rem 0.75rem; border-radius:8px; border:1px solid var(--brand-primary); background:var(--brand-primary); color:#000; font-size:0.82rem; font-weight:700; cursor:default; display:inline-flex; align-items:center; justify-content:center; min-width:34px; height:34px;';
    const disabledBtnStyle = 'padding:0.4rem 0.75rem; border-radius:8px; border:1px solid var(--border-color); background:rgba(255,255,255,0.02); color:var(--text-secondary); opacity:0.4; font-size:0.82rem; font-weight:600; cursor:not-allowed; display:inline-flex; align-items:center; justify-content:center; min-width:34px; height:34px;';

    // Prev Button
    const prevBtn = document.createElement('button');
    prevBtn.type = 'button';
    prevBtn.innerHTML = "<i class='bx bx-chevron-left' style='font-size:1.1rem'></i>";
    prevBtn.title = 'Previous Page';
    if (ordersCurrentPage > 1) {
        prevBtn.style.cssText = btnStyle;
        prevBtn.onclick = () => { ordersCurrentPage--; applyOrdersFilter(); };
    } else {
        prevBtn.style.cssText = disabledBtnStyle;
        prevBtn.disabled = true;
    }
    nav.appendChild(prevBtn);

    // Number Buttons with smart delta
    const delta = 2;
    for (let i = 1; i <= totalPages; i++) {
        if (i === 1 || i === totalPages || (i >= ordersCurrentPage - delta && i <= ordersCurrentPage + delta)) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = i;
            if (i === ordersCurrentPage) {
                btn.style.cssText = activeBtnStyle;
            } else {
                btn.style.cssText = btnStyle;
                btn.onclick = () => { ordersCurrentPage = i; applyOrdersFilter(); };
            }
            nav.appendChild(btn);
        } else if (i === ordersCurrentPage - delta - 1 || i === ordersCurrentPage + delta + 1) {
            const dots = document.createElement('span');
            dots.textContent = '…';
            dots.style.cssText = 'padding:0.4rem 0.35rem; color:var(--text-secondary); font-size:0.85rem; user-select:none;';
            nav.appendChild(dots);
        }
    }

    // Next Button
    const nextBtn = document.createElement('button');
    nextBtn.type = 'button';
    nextBtn.innerHTML = "<i class='bx bx-chevron-right' style='font-size:1.1rem'></i>";
    nextBtn.title = 'Next Page';
    if (ordersCurrentPage < totalPages) {
        nextBtn.style.cssText = btnStyle;
        nextBtn.onclick = () => { ordersCurrentPage++; applyOrdersFilter(); };
    } else {
        nextBtn.style.cssText = disabledBtnStyle;
        nextBtn.disabled = true;
    }
    nav.appendChild(nextBtn);
}

function resetOrdersFilters() {
    const searchInput = document.getElementById('orderSearch');
    const sourceSelect = document.getElementById('sourceFilter');
    const statusSelect = document.getElementById('statusFilter');
    const dateSelect = document.getElementById('dateFilter');
    const pageSizeSelect = document.getElementById('pageSizeFilter');

    if (searchInput) searchInput.value = '';
    if (sourceSelect) sourceSelect.value = '';
    if (statusSelect) statusSelect.value = '';
    if (dateSelect) dateSelect.value = '';
    if (pageSizeSelect) pageSizeSelect.value = '5';

    ordersCurrentPage = 1;
    applyOrdersFilter();
}

function initOrdersPagination() {
    const searchInput = document.getElementById('orderSearch');
    const sourceSelect = document.getElementById('sourceFilter');
    const statusSelect = document.getElementById('statusFilter');
    const dateSelect = document.getElementById('dateFilter');
    const pageSizeSelect = document.getElementById('pageSizeFilter');

    searchInput?.addEventListener('input', onOrderSearchInput);
    sourceSelect?.addEventListener('change', () => { ordersCurrentPage = 1; applyOrdersFilter(); });
    statusSelect?.addEventListener('change', () => { ordersCurrentPage = 1; applyOrdersFilter(); });
    dateSelect?.addEventListener('change', () => { ordersCurrentPage = 1; applyOrdersFilter(); });
    pageSizeSelect?.addEventListener('change', () => { ordersCurrentPage = 1; applyOrdersFilter(); });

    // Initial render
    applyOrdersFilter();
}

/* ══════════════════════════════════════
   EVENT LISTENERS
   ══════════════════════════════════════ */
function initPOSEvents() {
    // Search
    document.getElementById('productSearch')?.addEventListener('input', () => searchProducts());
    document.getElementById('catFilter')?.addEventListener('change', () => searchProducts());

    // Product Grid Delegation
    document.getElementById('productGrid')?.addEventListener('click', (e) => {
        const card = e.target.closest('.product-card');
        if (card) {
            const { id, name, priceUsd, priceTzs } = card.dataset;
            addToCart(id, name, priceUsd, priceTzs);
        }
    });

    // Cart Body Delegation
    document.getElementById('cartBody')?.addEventListener('click', (e) => {
        const btn = e.target.closest('.qty-btn');
        if (btn) {
            changeQty(btn.dataset.id, parseInt(btn.dataset.delta));
        }
    });

    // Checkout Modal
    document.getElementById('checkoutBtn')?.addEventListener('click', openCheckoutModal);
    document.getElementById('shareSelectionBtn')?.addEventListener('click', shareSelection);
    document.getElementById('cancelCheckout')?.addEventListener('click', () => closeModal('checkoutModal'));
    document.getElementById('completeSale')?.addEventListener('click', submitOrder);

    // Customer Search
    const custSearch = document.getElementById('posCustomerSearch');
    if (custSearch) {
        custSearch.addEventListener('focus', () => document.getElementById('cDropdown').style.display = 'block');
        custSearch.addEventListener('input', filterCustomers);
        custSearch.addEventListener('blur', () => setTimeout(() => document.getElementById('cDropdown').style.display = 'none', 200));
    }

    // Customer Selection Delegation
    document.getElementById('cDropdown')?.addEventListener('click', (e) => {
        const item = e.target.closest('.cust-item');
        if (item) {
            selectCust(item.dataset.id, item.dataset.name);
        }
    });

    // Discount/Currency triggers
    ['co-discount', 'co-discount-type', 'co-currency'].forEach(id => {
        document.getElementById(id)?.addEventListener('input', updateCartTotals);
        document.getElementById(id)?.addEventListener('change', updateCartTotals);
    });

    // Success Modal
    document.getElementById('newSaleBtn')?.addEventListener('click', newSale);

    // Cash Log Events
    document.addEventListener('click', (e) => {
        if (e.target.closest('.btn-record-cash')) {
            const modal = document.getElementById('recordCashModal');
            if (modal) modal.style.display = 'flex';
        }
        if (e.target.closest('.modal-overlay')) {
            if (e.target.classList.contains('modal-overlay')) {
                e.target.style.display = 'none';
            }
        }
    });

    document.addEventListener('submit', (e) => {
        if (e.target.closest('.delete-cash-form')) {
            if (!confirm('Are you sure you want to delete this cash record?')) {
                e.preventDefault();
            }
        }
    });

    // Orders Tab Pagination & Filters Initialization
    initOrdersPagination();
}

function newSale() {
    cart = {};
    renderCart();
    updateCartTotals();
    closeModal('successModal');
    if (document.getElementById('co-discount')) document.getElementById('co-discount').value = 0;
    if (document.getElementById('co-notes')) document.getElementById('co-notes').value = '';
    if (document.getElementById('productSearch')) document.getElementById('productSearch').value = '';
    document.getElementById('productGrid').innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:3rem;color:var(--text-secondary)"><i class="bx bx-search-alt" style="font-size:2.5rem;display:block;margin-bottom:0.75rem;opacity:0.3"></i>Search or browse products above</div>';
    if (document.getElementById('productCount')) document.getElementById('productCount').textContent = '';
    
    // Smooth reload instead of full location.reload if possible
    // For now, reload to ensure state is completely clean
    location.reload();
}

function loadOrderForEditing(orderId) {
    if (!document.getElementById('cartBody')) {
        window.location.href = '?tab=terminal&edit_order=' + encodeURIComponent(orderId);
        return;
    }
    
    fetch('pos.php?ajax=get_order_details&id=' + encodeURIComponent(orderId))
    .then(r => r.json())
    .then(res => {
        if (!res.success) {
            alert('Error loading order: ' + res.message);
            return;
        }
        
        const { order, items } = res;
        
        // Clear and populate cart
        cart = {};
        items.forEach(it => {
            cart[it.id] = {
                id: it.id,
                name: it.name,
                price_usd: parseFloat(it.price_usd),
                price_tzs: parseFloat(it.price_tzs),
                qty: parseInt(it.qty)
            };
        });
        renderCart();
        
        // Set hidden editing ID
        document.getElementById('editingOrderId').value = order.id;
        
        // Populate Checkout Form
        if (order.user_id) {
            document.getElementById('posCustomer').value = order.user_id;
            document.getElementById('posCustomerSearch').value = order.billing_full_name || order.email || 'Customer';
        }
        
        document.getElementById('co-currency').value = order.currency || 'TZS';
        document.getElementById('co-method').value = order.payment_method || 'cash';
        document.getElementById('co-status').value = order.payment_status || 'pending';
        
        // Set discount
        const discountAmount = order.currency === 'TZS' ? order.discount_tzs : order.discount_usd;
        document.getElementById('co-discount').value = discountAmount || 0;
        document.getElementById('co-discount-type').value = 'amount'; // Assuming amount for simplicity
        
        // Set VAT if previously applied
        const hadTax = parseFloat(order.tax_usd) > 0 || parseFloat(order.tax_tzs) > 0;
        const vatCheckbox = document.getElementById('co-include-vat');
        if (vatCheckbox) {
            vatCheckbox.checked = hadTax;
        }
        
        let notes = order.notes || '';
        // Remove old [POS] tags from notes for cleaner editing
        notes = notes.replace(/\[POS\/.*?\]\s*(\(Edited\))?\s*/g, '');
        document.getElementById('co-notes').value = notes;
        
        // Open checkout modal
        openCheckoutModal();
        
        // Change Modal Title to indicate editing
        const titleSpan = document.querySelector('#checkoutModal h2');
        if (titleSpan) {
            titleSpan.innerHTML = `<span style="background: rgba(16, 185, 129, 0.1); color: #10b981; padding: 8px; border-radius: 12px; display: flex;"><i class='bx bx-edit'></i></span> Editing Order #${order.order_number}`;
        }
        const subtitle = document.querySelector('#checkoutModal h2 + p');
        if (subtitle) subtitle.textContent = 'Modify items, customer, discounts, or taxes and complete the sale to overwrite.';
        
        const btn = document.querySelector('#checkoutModal .btn-success-lg');
        if (btn) btn.innerHTML = `<i class='bx bx-save'></i> Update Order`;
        
    })
    .catch(err => {
        console.error(err);
        alert('Failed to fetch order details.');
    });
}

window.addEventListener('DOMContentLoaded', () => { 
    initPOSEvents();
    searchProducts(); 
    
    // Check if we need to load an order for editing
    const urlParams = new URLSearchParams(window.location.search);
    const editOrderId = urlParams.get('edit_order');
    if (editOrderId && document.getElementById('cartBody')) {
        // Use a small timeout to let the UI finish rendering before fetching
        setTimeout(() => loadOrderForEditing(editOrderId), 200);
        // Clean up URL
        window.history.replaceState({}, '', '?tab=terminal');
    }
});
</script>
</body>
</html>
