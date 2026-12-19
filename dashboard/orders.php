<?php
require_once __DIR__ . '/../api/config.php';

// Handle AJAX Status Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
    header('Content-Type: application/json');
    $orderId = $_POST['order_id'];
    $status = $_POST['status'];
    try {
        $stmt = $pdo->prepare("UPDATE orders SET payment_status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->execute([$status, $orderId]);
        echo json_encode(['success' => true, 'message' => 'Status updated']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// Handle Order Deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $orderId = $_POST['order_id'];
    try {
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM order_items WHERE order_id = ?")->execute([$orderId]);
        $pdo->prepare("DELETE FROM user_library WHERE order_id = ?")->execute([$orderId]);
        $pdo->prepare("DELETE FROM orders WHERE id = ?")->execute([$orderId]);
        $pdo->commit();
        $message = "Order deleted successfully";
        $messageType = "success";
    } catch (PDOException $e) {
        $pdo->rollBack();
        $message = "Error deleting order: " . $e->getMessage();
        $messageType = "error";
    }
}

// Handle Bulk Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action'])) {
    $orderIds = $_POST['order_ids'] ?? [];
    if (!empty($orderIds)) {
        try {
            $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
            if ($_POST['bulk_action'] === 'bulk_delete') {
                $pdo->beginTransaction();
                foreach ($orderIds as $id) {
                    $pdo->prepare("DELETE FROM order_items WHERE order_id = ?")->execute([$id]);
                    $pdo->prepare("DELETE FROM user_library WHERE order_id = ?")->execute([$id]);
                    $pdo->prepare("DELETE FROM orders WHERE id = ?")->execute([$id]);
                }
                $pdo->commit();
                $message = count($orderIds) . " orders deleted successfully";
            } elseif ($_POST['bulk_action'] === 'bulk_paid') {
                $stmt = $pdo->prepare("UPDATE orders SET payment_status = 'paid' WHERE id IN ($placeholders)");
                $stmt->execute($orderIds);
                $message = count($orderIds) . " orders marked as Paid";
            } elseif ($_POST['bulk_action'] === 'bulk_pending') {
                $stmt = $pdo->prepare("UPDATE orders SET payment_status = 'pending' WHERE id IN ($placeholders)");
                $stmt->execute($orderIds);
                $message = count($orderIds) . " orders marked as Pending";
            }
            $messageType = "success";
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $message = "Bulk action error: " . $e->getMessage();
            $messageType = "error";
        }
    }
}

// Handle Manual Order Creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_order') {
    try {
        $orderId = 'ord-' . bin2hex(random_bytes(8));
        $orderNum = 'AK23-MAN-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $email = $_POST['email'];
        $fullName = $_POST['full_name'];
        $totalUsd = (float)$_POST['total_usd'];
        $totalTzs = (float)$_POST['total_tzs'] ?: round($totalUsd * EXCHANGE_RATE);
        $status = $_POST['payment_status'] ?? 'pending';
        $stmt = $pdo->prepare("
            INSERT INTO orders (id, order_number, email, billing_full_name, total_usd, total_tzs, currency, payment_status, payment_method)
            VALUES (?, ?, ?, ?, ?, ?, 'USD', ?, 'manual')
        ");
        $stmt->execute([$orderId, $orderNum, $email, $fullName, $totalUsd, $totalTzs, $status]);
        $message = "Manual order $orderNum created";
        $messageType = "success";
    } catch (PDOException $e) {
        $message = "Error creating order: " . $e->getMessage();
        $messageType = "error";
    }
}

// Get Order Items (for Detail view)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'get_items') {
    header('Content-Type: application/json');
    $orderId = $_POST['order_id'];
    $stmt = $pdo->prepare("SELECT product_name, quantity, product_price_usd, product_price_tzs FROM order_items WHERE order_id = ?");
    $stmt->execute([$orderId]);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

// Pagination & Search settings
$itemsPerPage = 5;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$offset = ($page - 1) * $itemsPerPage;

$where = [];
$params = [];
if ($search) {
    $where[] = "(order_number LIKE ? OR billing_full_name LIKE ? OR email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($status_filter) {
    $where[] = "payment_status = ?";
    $params[] = $status_filter;
}
$whereClause = !empty($where) ? " WHERE " . implode(" AND ", $where) : "";

// --- CSV EXPORT LOGIC ---
if (isset($_GET['action']) && $_GET['action'] === 'export_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="orders_export_' . date('Y-m-d_His') . '.csv"');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
    fputcsv($output, ['Order #', 'Date', 'Customer', 'Email', 'Payment Status', 'Method', 'Total (USD)', 'Total (TZS)']);
    $stmt = $pdo->prepare("SELECT order_number, created_at, billing_full_name, email, payment_status, payment_method, total_usd, total_tzs FROM orders $whereClause ORDER BY created_at DESC");
    $stmt->execute($params);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $row['payment_status'] = ucfirst($row['payment_status']);
        // Dynamic USD calculation for export
        if ($row['total_tzs'] > 0) {
            $row['total_usd'] = round($row['total_tzs'] / EXCHANGE_RATE, 2);
        }
        fputcsv($output, $row);
    }
    fclose($output); exit;
}

// Fetch totals and paginated data
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders" . $whereClause);
    $stmt->execute($params);
    $totalOrders = $stmt->fetchColumn();
    $totalPages = ceil($totalOrders / $itemsPerPage);

    $stmt = $pdo->prepare("SELECT * FROM orders $whereClause ORDER BY created_at DESC LIMIT $itemsPerPage OFFSET $offset");
    $stmt->execute($params);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Error: " . $e->getMessage());
}

// Fetch Consolidated Stats for reporting
$reportStats = $pdo->query("
    SELECT 
        COUNT(*) as total_count,
        SUM(CASE WHEN payment_status = 'pending' THEN 1 ELSE 0 END) as pending_count,
        SUM(CASE WHEN payment_status IN ('paid', 'completed') THEN total_usd ELSE 0 END) as revenue_usd,
        SUM(CASE WHEN payment_status IN ('paid', 'completed') THEN total_tzs ELSE 0 END) as revenue_tzs,
        SUM(CASE WHEN DATE(created_at) = CURDATE() AND payment_status IN ('paid', 'completed') THEN total_tzs ELSE 0 END) as today_revenue_tzs
    FROM orders
")->fetch(PDO::FETCH_ASSOC);

// --- AJAX TABLE HANDLER ---
if (isset($_GET['ajax'])) {
    ob_start();
    ?>
    <div class="table-responsive">
        <table class="table" id="ordersTable">
            <thead>
                <tr>
                    <th style="width:40px;"><input type="checkbox" id="selectAll" class="order-cb"></th>
                    <th>Order #</th>
                    <th>Customer</th>
                    <th>Status</th>
                    <th>Payment</th>
                    <th>Total</th>
                    <th>Date</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $order): ?>
                <tr>
                    <td><input type="checkbox" name="order_ids[]" value="<?= $order['id'] ?>" class="order-check order-cb" form="bulkForm"></td>
                    <td><span style="font-family: monospace; font-weight: bold; color: var(--brand-primary);">#<?= htmlspecialchars($order['order_number']) ?></span></td>
                    <td>
                        <div style="font-weight: 600; color: white;"><?= htmlspecialchars($order['billing_full_name'] ?? $order['email'] ?? 'Guest') ?></div>
                        <div style="font-size: 0.75rem; color: var(--text-secondary);"><?= htmlspecialchars($order['email'] ?? '') ?></div>
                    </td>
                    <td>
                        <select class="status-select order-status-select" data-id="<?= $order['id'] ?>">
                            <option value="pending" <?= ($order['payment_status'] == 'pending') ? 'selected' : '' ?>>Pending</option>
                            <option value="paid" <?= ($order['payment_status'] == 'paid') ? 'selected' : '' ?>>Paid</option>
                            <option value="completed" <?= ($order['payment_status'] == 'completed') ? 'selected' : '' ?>>Completed</option>
                            <option value="cancelled" <?= ($order['payment_status'] == 'cancelled') ? 'selected' : '' ?>>Cancelled</option>
                        </select>
                    </td>
                    <td><span class="badge badge-<?= strtolower($order['payment_status']) ?>"><?= ucfirst($order['payment_status']) ?></span></td>
                    <td>
                        <div style="font-weight: bold; color: #10b981;"><?= formatCurrency($order['total_usd'], $order['total_tzs']) ?></div>
                        <div style="font-size: 0.7rem; color: var(--text-secondary);"><?= formatCurrencySecondary($order['total_usd'], $order['total_tzs']) ?></div>
                    </td>
                    <td><span style="color: var(--text-secondary);"><?= date('M d, Y', strtotime($order['created_at'])) ?></span></td>
                    <td>
                        <div style="display: flex; gap: 4px; justify-content: flex-end;">
                            <a href="../api/orders/invoice.php?id=<?= $order['id'] ?>&format=branded" target="_blank" class="action-btn btn-view" title="Branded Invoice"><i class='bx bx-file'></i></a>
                            <button type="button" class="action-btn btn-view view-items-btn" data-id="<?= $order['id'] ?>" data-number="<?= $order['order_number'] ?>" title="Quick View"><i class='bx bx-show-alt'></i></button>
                            <button type="button" class="action-btn btn-delete delete-order-btn" data-id="<?= $order['id'] ?>" title="Delete"><i class='bx bx-trash'></i></button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($orders)): ?>
                    <tr><td colspan="8" style="text-align: center; padding: 4rem; color: rgba(255,255,255,0.2);">No orders found matching your criteria.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="pagination-container">
            <p class="pagination-info">Page <?= $page ?> of <?= $totalPages ?> (<?= $totalOrders ?> total)</p>
            <div class="pagination-pages">
                <?php if ($page > 1): ?>
                    <a href="?page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>" class="page-link prev-next ajax-page">Prev</a>
                <?php endif; ?>
                <?php foreach (getPageRange($page, $totalPages) as $p): ?>
                    <?php if ($p === '...'): ?>
                        <span class="page-link dots">...</span>
                    <?php else: ?>
                        <a href="?page=<?= $p ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>" class="page-link <?= $p == $page ? 'active' : '' ?> ajax-page"><?= $p ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($page < $totalPages): ?>
                    <a href="?page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>" class="page-link prev-next ajax-page">Next</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
    <?php
    echo ob_get_clean(); exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_NAME ?> Admin | Orders Management</title>

    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include 'includes/theme_script.php'; ?>
    <style>
        .badge { padding: 4px 8px; border-radius: 6px; font-size: 0.75rem; font-weight: 600; text-align: center; display: inline-block; min-width: 80px; }
        .badge-pending { background: rgba(245, 158, 11, 0.1); color: #f59e0b; }
        .badge-paid { background: rgba(16, 185, 129, 0.1); color: #10b981; }
        /* Branded Completion Badge */
        .badge-completed { background: rgba(79, 70, 229, 0.1); color: var(--brand-primary); }
        .badge-cancelled { background: rgba(239, 68, 68, 0.1); color: #ef4444; }
        
        .status-select { background: #0f1117; color: white; border: 1px solid rgba(251, 176, 52, 0.2); border-radius: 8px; padding: 6px 10px; font-size: 0.8rem; cursor: pointer; }
        .action-btn { background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); color: white; cursor: pointer; padding: 8px; border-radius: 8px; transition: 0.2s; display: inline-flex; align-items: center; justify-content: center; }
        .action-btn:hover { background: rgba(79, 70, 229, 0.1); border-color: var(--brand-primary); transform: translateY(-1px); }
        .btn-view { color: var(--brand-primary); }
        .btn-delete { color: #ef4444; }
        
        .search-box { position: relative; width: 300px; }
        .search-box i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--brand-primary); }
        .search-box input { width: 100%; background: #1a1d29; border: 1px solid var(--border-color); color: white; padding: 10px 12px 10px 40px; border-radius: 12px; transition: 0.3s; }
        .search-box input:focus { border-color: var(--brand-primary); outline: none; box-shadow: 0 4px 12px rgba(0,0,0,0.3); }
        
        .bulk-actions-row { background: rgba(251, 176, 52, 0.05); padding: 12px 20px; border-radius: 14px; border: 1px solid rgba(251, 176, 52, 0.2); margin-bottom: 1.5rem; display: flex; align-items: center; justify-content: space-between; }
        .bulk-info { display: flex; align-items: center; gap: 10px; color: var(--brand-primary); font-weight: 600; }
        
        .modal { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.8); z-index: 1000; align-items: center; justify-content: center; backdrop-filter: blur(8px); }
        .modal-content { background: var(--bg-card); padding: 2.5rem; border-radius: 24px; width: 100%; max-width: 500px; border: 1px solid var(--border-color); box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5); }
        .form-group { margin-bottom: 1.2rem; }
        .form-group label { display: block; margin-bottom: 0.5rem; font-size: 0.85rem; color: #ffffff80; }
        .form-group input, .form-group select { width: 100%; padding: 0.8rem; border-radius: 12px; background: var(--bg-dark); border: 1px solid var(--border-color); color: white; transition: 0.3s; }
        .form-group input:focus, .form-group select:focus { outline: none; border-color: var(--brand-primary); box-shadow: 0 4px 12px rgba(0,0,0,0.3); }

        @keyframes slideDown { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>
        <main class="main-content">
            <?php include 'includes/topbar.php'; ?>

            <div class="content-wrapper">
                <div class="page-header" style="margin-bottom: 2rem;">
                    <div>
                        <h1 class="page-title">Orders Management</h1>
                        <p style="color: var(--text-secondary); font-size: 0.9rem;">Track and manage customer orders and payments</p>
                    </div>
                    <div style="display: flex; gap: 1rem; align-items: center;">
                        <div class="search-box">
                            <i class='bx bx-search'></i>
                            <input type="text" id="orderSearch" placeholder="Search orders..." value="<?= htmlspecialchars($search) ?>">
                        </div>
                        <a href="?action=export_csv&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>" class="btn btn-export">
                            <i class='bx bx-download'></i> Export CSV
                        </a>
                        <button class="btn btn-add" id="add-order-btn">
                            <i class='bx bx-plus'></i> Manual Order
                        </button>
                    </div>
                </div>

                <!-- Stats Overview -->
                <div class="stats-grid" style="margin-bottom: 2rem;">
                    <div class="stat-card">
                        <div class="stat-header">
                            <div class="stat-icon bg-blue"><i class='bx bx-shopping-bag'></i></div>
                        </div>
                        <div>
                            <div class="stat-label">Total Orders</div>
                            <div class="stat-value"><?= number_format($reportStats['total_count'] ?? 0) ?></div>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-header">
                            <div class="stat-icon bg-orange"><i class='bx bx-time'></i></div>
                        </div>
                        <div>
                            <div class="stat-label">Pending Orders</div>
                            <div class="stat-value" style="color: var(--brand-primary);"><?= number_format($reportStats['pending_count'] ?? 0) ?></div>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-header">
                            <div class="stat-icon bg-green"><i class='bx bx-dollar-circle'></i></div>
                        </div>
                        <div>
                            <div class="stat-label">Total Revenue (TZS)</div>
                            <div class="stat-value" style="color: #10b981;">TZS <?= number_format($reportStats['revenue_tzs'] ?? 0) ?></div>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-header">
                            <div class="stat-icon bg-purple"><i class='bx bx-line-chart'></i></div>
                        </div>
                        <div>
                            <div class="stat-label">Today's Revenue</div>
                            <div class="stat-value" style="color: #6366f1;">TZS <?= number_format($reportStats['today_revenue_tzs'] ?? 0) ?></div>
                        </div>
                    </div>
                </div>

                <?php if (isset($message)): ?>
                    <div class="alert alert-<?= $messageType ?>"><?= htmlspecialchars($message) ?></div>
                <?php endif; ?>

                <div class="bulk-actions-row" id="bulkBar" style="display: none;">
                    <div class="bulk-info">
                        <i class='bx bx-check-square'></i>
                        <span id="selectedCount">0 selected</span>
                    </div>
                    <form id="bulkForm" method="POST" style="display: flex; gap: 0.5rem; align-items: center;">
                        <?php CsrfService::insertField(); ?>
                        <select name="bulk_action" class="status-select" style="height: 38px;">
                            <option value="">Bulk Actions</option>
                            <option value="bulk_paid">Mark as Paid</option>
                            <option value="bulk_pending">Mark as Pending</option>
                            <option value="bulk_delete">Delete Selected</option>
                        </select>
                        <button type="submit" class="btn btn-add" style="padding: 0 1rem; height: 38px;">Apply</button>
                    </form>
                </div>

                <div id="table-container">
                    <div class="table-responsive">
                        <table class="table" id="ordersTable">
                            <thead>
                                <tr>
                                    <th style="width:40px;"><input type="checkbox" id="selectAll" class="order-cb"></th>
                                    <th>Order #</th>
                                    <th>Customer</th>
                                    <th>Status</th>
                                    <th>Payment</th>
                                    <th>Total</th>
                                    <th>Date</th>
                                    <th style="text-align: right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td><input type="checkbox" name="order_ids[]" value="<?= $order['id'] ?>" class="order-check order-cb" form="bulkForm"></td>
                                    <td><span style="font-family: monospace; font-weight: bold; color: var(--brand-primary);">#<?= htmlspecialchars($order['order_number']) ?></span></td>
                                    <td>
                                        <div style="font-weight: 600; color: white;"><?= htmlspecialchars($order['billing_full_name'] ?? $order['email'] ?? 'Guest') ?></div>
                                        <div style="font-size: 0.75rem; color: var(--text-secondary);"><?= htmlspecialchars($order['email'] ?? '') ?></div>
                                    </td>
                                    <td>
                                        <select class="status-select order-status-select" data-id="<?= $order['id'] ?>">
                                            <option value="pending" <?= ($order['payment_status'] == 'pending') ? 'selected' : '' ?>>Pending</option>
                                            <option value="paid" <?= ($order['payment_status'] == 'paid') ? 'selected' : '' ?>>Paid</option>
                                            <option value="completed" <?= ($order['payment_status'] == 'completed') ? 'selected' : '' ?>>Completed</option>
                                            <option value="cancelled" <?= ($order['payment_status'] == 'cancelled') ? 'selected' : '' ?>>Cancelled</option>
                                        </select>
                                    </td>
                                    <td><span class="badge badge-<?= strtolower($order['payment_status']) ?>"><?= ucfirst($order['payment_status']) ?></span></td>
                                    <td>
                                        <div style="font-weight: bold; color: #10b981;"><?= formatCurrency($order['total_usd'], $order['total_tzs']) ?></div>
                                        <div style="font-size: 0.7rem; color: var(--text-secondary);"><?= formatCurrencySecondary($order['total_usd'], $order['total_tzs']) ?></div>
                                    </td>
                                    <td><span style="color: var(--text-secondary);"><?= date('M d, Y', strtotime($order['created_at'])) ?></span></td>
                                    <td>
                                        <div style="display: flex; gap: 4px; justify-content: flex-end;">
                                            <a href="../api/orders/invoice.php?id=<?= $order['id'] ?>&format=branded" target="_blank" class="action-btn btn-view" title="Branded Invoice"><i class='bx bx-file'></i></a>
                                            <button type="button" class="action-btn btn-view view-items-btn" data-id="<?= $order['id'] ?>" data-number="<?= $order['order_number'] ?>" title="Quick View"><i class='bx bx-show-alt'></i></button>
                                            <button type="button" class="action-btn btn-delete delete-order-btn" data-id="<?= $order['id'] ?>" title="Delete"><i class='bx bx-trash'></i></button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($orders)): ?>
                                    <tr><td colspan="8" style="text-align: center; padding: 4rem; color: rgba(255,255,255,0.2);">No orders found matching your criteria.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($totalPages > 1): ?>
                        <div class="pagination-container">
                            <p class="pagination-info">Page <?= $page ?> of <?= $totalPages ?> (<?= $totalOrders ?> total)</p>
                            <div class="pagination-pages">
                                <?php if ($page > 1): ?>
                                    <a href="?page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>" class="page-link prev-next ajax-page">Prev</a>
                                <?php endif; ?>
                                <?php foreach (getPageRange($page, $totalPages) as $p): ?>
                                    <?php if ($p === '...'): ?>
                                        <span class="page-link dots">...</span>
                                    <?php else: ?>
                                        <a href="?page=<?= $p ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>" class="page-link <?= $p == $page ? 'active' : '' ?> ajax-page"><?= $p ?></a>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <?php if ($page < $totalPages): ?>
                                    <a href="?page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>" class="page-link prev-next ajax-page">Next</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            </div>
        </main>
    </div>

    <!-- Manual Order Modal -->
    <div id="orderModal" class="modal">
        <div class="modal-content">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:2rem;">
                <h2 style="margin:0; font-size:1.5rem; color:white;">Add Manual Order</h2>
                <button class="close-items-modal" style="background:none; border:none; color:var(--text-secondary); cursor:pointer; font-size:1.5rem;"><i class='bx bx-x'></i></button>
            </div>
            <form method="POST">
                <?php CsrfService::insertField(); ?>
                <input type="hidden" name="action" value="create_order">
                <div class="form-group">
                    <label>Customer Full Name</label>
                    <input type="text" name="full_name" placeholder="Enter name" required>
                </div>
                <div class="form-group">
                    <label>Customer Email</label>
                    <input type="email" name="email" placeholder="customer@example.com" required>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div class="form-group">
                        <label>Total (USD)</label>
                        <input type="number" name="total_usd" step="0.01" placeholder="0.00" required>
                    </div>
                    <div class="form-group">
                        <label>Total (TZS)</label>
                        <input type="number" name="total_tzs" placeholder="Optional">
                    </div>
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="payment_status">
                        <option value="pending">Pending</option>
                        <option value="paid">Paid</option>
                    </select>
                </div>
                <div style="display: flex; gap: 1rem; margin-top: 2rem;">
                    <button type="button" class="btn btn-export close-items-modal" style="flex:1;">Cancel</button>
                    <button type="submit" class="btn btn-add" style="flex:1;">Create Order</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Items View Modal -->
    <div id="itemsModal" class="modal">
        <div class="modal-content" style="max-width: 600px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:2rem;">
                <h2 id="itemsModalTitle" style="margin:0; font-size:1.5rem; color:white;">Order Details</h2>
                <button class="close-items-modal" style="background:none; border:none; color:var(--text-secondary); cursor:pointer; font-size:1.5rem;"><i class='bx bx-x'></i></button>
            </div>
            <div id="itemsList" style="max-height: 400px; overflow-y: auto; margin: -10px;">
                <p style="color: grey; padding: 20px; text-align:center;">Loading items...</p>
            </div>
            <div style="margin-top: 2rem;">
                <button type="button" class="btn btn-export close-items-modal" style="width:100%;">Close</button>
            </div>
        </div>
    </div>

    <script>
        // Global Delegation for Orders
        document.addEventListener('click', function(e) {
            // Close modals
            if (e.target.closest('.close-items-modal')) {
                const modal = e.target.closest('.modal');
                if (modal) toggleModal(modal.id, false);
            }
            if (e.target.classList.contains('modal')) {
                toggleModal(e.target.id, false);
            }

            // View Items
            const viewBtn = e.target.closest('.view-items-btn');
            if (viewBtn) {
                viewItems(viewBtn.dataset.id, viewBtn.dataset.number);
            }

            // Delete Order
            const delBtn = e.target.closest('.delete-order-btn');
            if (delBtn) {
                deleteOrder(delBtn.dataset.id);
            }

            // Manual Order button
            if (e.target.id === 'add-order-btn' || e.target.closest('#add-order-btn')) {
                toggleModal('orderModal', true);
            }
        });

        document.addEventListener('change', function(e) {
            if (e.target.classList.contains('order-status-select')) {
                updateStatus(e.target.dataset.id, e.target.value, e.target);
            }
        });

        function toggleModal(id, show) {
            const modal = document.getElementById(id);
            if (modal) modal.style.display = show ? 'flex' : 'none';
        }

        function updateStatus(orderId, status, selectElem) {
            if (selectElem) selectElem.disabled = true;
            const fd = new FormData();
            fd.append('action', 'update_status');
            fd.append('order_id', orderId);
            fd.append('status', status);
            fd.append('csrf_token', '<?= CsrfService::getToken() ?>');
            
            fetch('orders.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (!d.success) alert(d.message);
                if (selectElem) selectElem.disabled = false;
                refreshTable();
            });
        }

        function viewItems(id, number) {
            const list = document.getElementById('itemsList');
            document.getElementById('itemsModalTitle').innerText = 'Items for Order ' + number;
            list.innerHTML = '<p style="color: grey; padding: 20px; text-align:center;">Loading items...</p>';
            toggleModal('itemsModal', true);

            const fd = new FormData();
            fd.append('action', 'get_items');
            fd.append('order_id', id);
            fd.append('csrf_token', '<?= CsrfService::getToken() ?>');

            fetch('orders.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(items => {
                if (items.length === 0) {
                    list.innerHTML = '<p style="padding:20px; text-align:center;">No items found.</p>';
                    return;
                }
                let html = '<table class="table" style="margin:0;">';
                items.forEach(it => {
                    html += `<tr>
                        <td style="padding:1rem;">
                            <div style="font-weight:600; color:white;">${it.product_name}</div>
                            <div style="font-size:0.75rem; color:grey;">Qty: ${it.quantity}</div>
                        </td>
                        <td style="text-align:right; font-weight:bold; color:var(--brand-primary);">
                            ${it.product_price_tzs && it.product_price_tzs > 0 
                                ? (parseFloat(it.product_price_tzs) / <?= EXCHANGE_RATE ?>).toLocaleString('en-US', {style: 'currency', currency: 'USD'})
                                : '$' + parseFloat(it.product_price_usd).toFixed(2)}
                        </td>
                    </tr>`;
                });
                html += '</table>';
                list.innerHTML = html;
            });
        }

        function deleteOrder(id) {
            if (confirm('Are you sure you want to delete this order?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="order_id" value="${id}">
                    <input type="hidden" name="csrf_token" value="<?= CsrfService::getToken() ?>">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function refreshTable() {
            const url = window.location.href;
            fetch(url + (url.includes('?') ? '&' : '?') + 'ajax=1')
            .then(r => r.text())
            .then(html => {
                document.getElementById('table-container').innerHTML = html;
                window.initBulkListeners?.();
            });
        }
    </script>
</body>
</html>
