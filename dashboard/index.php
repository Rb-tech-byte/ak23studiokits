<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../api/config.php';

// Fetch Dashboard Stats
try {
    // 1. Total Products
    $stmt = $pdo->query("SELECT COUNT(*) FROM products WHERE is_active = 1");
    $totalProducts = $stmt->fetchColumn();

    // 2. Categories
    $stmt = $pdo->query("SELECT COUNT(*) FROM categories WHERE is_active = 1");
    $totalCategories = $stmt->fetchColumn();

    // 3. Orders (Completed)
    $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status = 'completed'");
    $totalOrders = $stmt->fetchColumn();

    // 4. Revenue
    $stmt = $pdo->query("SELECT SUM(total_usd) FROM orders WHERE payment_status = 'completed'");
    $totalRevenueUSD = $stmt->fetchColumn() ?: 0;
    
    $stmt = $pdo->query("SELECT SUM(total_tzs) FROM orders WHERE payment_status = 'completed'");
    $totalRevenueTZS = $stmt->fetchColumn() ?: 0;

    // 5. Total Users
    $stmt = $pdo->query("SELECT COUNT(*) FROM users");
    $totalUsers = $stmt->fetchColumn();


    // 7. Recent Orders
    $stmt = $pdo->query("
        SELECT 
            o.order_number, 
            o.billing_full_name, 
            o.payment_status, 
            o.total_usd,
            o.total_tzs,
            o.created_at
        FROM orders o
        ORDER BY o.created_at DESC 
        LIMIT 5
    ");
    $recentOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 8. Top Selling Products
    $stmt = $pdo->query("
        SELECT 
            p.id,
            p.name,
            p.image_url,
            p.price_usd,
            p.price_tzs,
            p.sales_count,
            p.rating_average,
            c.name as category_name
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.is_active = 1
        ORDER BY p.sales_count DESC
        LIMIT 5
    ");
    $topProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 9. Recent Activity (last 7 days stats)
    $stmt = $pdo->query("
        SELECT COUNT(*) FROM orders 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ");
    $ordersLast7Days = $stmt->fetchColumn();

    $stmt = $pdo->query("
        SELECT COUNT(*) FROM products 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ");
    $productsLast7Days = $stmt->fetchColumn();

    // 10. Category Distribution
    $stmt = $pdo->query("
        SELECT 
            c.name,
            COUNT(p.id) as product_count
        FROM categories c
        LEFT JOIN products p ON c.id = p.category_id AND p.is_active = 1
        WHERE c.is_active = 1
        GROUP BY c.id, c.name
        ORDER BY product_count DESC
        LIMIT 5
    ");
    $categoryStats = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Error fetching dashboard data: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Overview | <?= APP_NAME ?> Admin</title>

    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include 'includes/theme_script.php'; ?>
</head>

<body>

    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>

        <main class="main-content">
            <?php include 'includes/topbar.php'; ?>

            <div class="content-wrapper">
                <div class="page-header">
                    <h1 class="page-title">Dashboard Overview</h1>
                    <p style="color: var(--text-secondary);">Welcome back! Here's what's happening today.</p>
                </div>

                <!-- Main Stats Grid -->
                <div class="stats-grid">
                    <div class="stat-card" data-link="products.php">
                        <div class="stat-header">
                            <div class="stat-icon bg-blue">
                                <i class='bx bx-cube'></i>
                            </div>
                            <span class="badge badge-success">+12%</span>
                        </div>
                        <div>
                            <div class="stat-label">Total Products</div>
                            <div class="stat-value"><?= number_format($totalProducts) ?></div>
                        </div>
                    </div>

                    <div class="stat-card" data-link="orders.php">
                        <div class="stat-header">
                            <div class="stat-icon bg-green">
                                <i class='bx bx-dollar'></i>
                            </div>
                            <span class="badge badge-success">+24%</span>
                        </div>
                        <div>
                            <div class="stat-label">Total Revenue</div>
                            <div class="stat-value"><?= formatCurrency($totalRevenueUSD, $totalRevenueTZS) ?></div>
                        </div>
                    </div>

                    <div class="stat-card" data-link="orders.php">
                        <div class="stat-header">
                            <div class="stat-icon bg-purple">
                                <i class='bx bx-cart'></i>
                            </div>
                            <span class="badge badge-success">+8%</span>
                        </div>
                        <div>
                            <div class="stat-label">Total Orders</div>
                            <div class="stat-value"><?= number_format($totalOrders) ?></div>
                        </div>
                    </div>

                    <div class="stat-card" data-link="users.php">
                        <div class="stat-header">
                            <div class="stat-icon bg-cyan">
                                <i class='bx bx-user'></i>
                            </div>
                            <span class="badge badge-success">+15%</span>
                        </div>
                        <div>
                            <div class="stat-label">Active Users</div>
                            <div class="stat-value"><?= number_format($totalUsers) ?></div>
                        </div>
                    </div>
                </div>

                <!-- Lower Content Grid -->
                <div class="dashboard-lower-grid">
                    <!-- Recent Orders Card -->
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Recent Orders</h3>
                            <a href="orders.php" class="view-all">View All</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Order Number</th>
                                        <th>Customer</th>
                                        <th>Status</th>
                                        <th>Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($recentOrders) > 0): ?>
                                        <?php foreach ($recentOrders as $order): ?>
                                            <tr>
                                                <td style="font-weight: 600;">#<?= htmlspecialchars($order['order_number'] ?? '') ?></td>
                                                <td><?= htmlspecialchars($order['billing_full_name'] ?? '') ?></td>
                                                <td>
                                                    <span class="badge <?= $order['payment_status'] == 'completed' ? 'badge-success' : 'badge-warning' ?>">
                                                        <?= ucfirst($order['payment_status']) ?>
                                                    </span>
                                                </td>
                                                <td style="font-weight: 600;"><?= formatCurrency($order['total_usd'], $order['total_tzs'] ?? null) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="empty-state">
                                                <i class='bx bx-shopping-bag empty-icon'></i>
                                                <p>No recent orders found</p>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Quick Actions Card -->
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Quick Actions</h3>
                        </div>
                        <div class="quick-manage-grid">
                            <div class="action-card" id="add-product-action">
                                <div class="action-icon">
                                    <i class='bx bx-plus'></i>
                                </div>
                                <div class="action-info">
                                    <h4>Add Product</h4>
                                    <p>Launch a new kit</p>
                                </div>
                            </div>

                            <div class="action-card" id="add-category-action">
                                <div class="action-icon" style="background: var(--accent-cyan);">
                                    <i class='bx bx-folder-plus'></i>
                                </div>
                                <div class="action-info">
                                    <h4>Add Category</h4>
                                    <p>Organize your products</p>
                                </div>
                            </div>

                            <div class="action-card" id="settings-action">
                                <div class="action-icon" style="background: var(--warning-amber);">
                                    <i class='bx bx-cog'></i>
                                </div>
                                <div class="action-info">
                                    <h4>System Settings</h4>
                                    <p>Configure gateway</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Top Products Card -->
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Top Selling Products</h3>
                            <a href="products.php" class="view-all">View All</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th>Price</th>
                                        <th>Sales</th>
                                        <th>Rating</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($topProducts as $product): ?>
                                        <tr>
                                            <td>
                                                <div style="display: flex; align-items: center; gap: 1rem;">
                                                    <img src="<?= htmlspecialchars($product['image_url'] ?? '') ?>"
                                                         alt="" style="width: 40px; height: 40px; border-radius: var(--radius-sm); object-fit: cover;">
                                                    <span style="font-weight: 500;"><?= htmlspecialchars($product['name'] ?? '') ?></span>
                                                </div>
                                            </td>
                                            <td><?= formatCurrency($product['price_usd'], $product['price_tzs'] ?? null) ?></td>
                                            <td style="font-weight: 600;"><?= number_format($product['sales_count']) ?></td>
                                            <td>
                                                <div style="display: flex; align-items: center; gap: 0.25rem; color: var(--warning-amber);">
                                                    <i class='bx bxs-star'></i>
                                                    <span><?= number_format($product['rating_average'], 1) ?></span>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Distribution Card -->
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Category Distribution</h3>
                        </div>
                        <div style="padding: 1.5rem;">
                            <?php foreach ($categoryStats as $cat): ?>
                                <div style="margin-bottom: 1.5rem;">
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem; font-size: 0.875rem;">
                                        <span style="font-weight: 600;"><?= htmlspecialchars($cat['name'] ?? 'Other') ?></span>
                                        <span style="color: var(--text-secondary);"><?= $cat['product_count'] ?> Products</span>
                                    </div>
                                    <div style="background: var(--border-color); height: 8px; border-radius: 4px; overflow: hidden;">
                                        <?php 
                                        $maxPct = $categoryStats[0]['product_count'] ?: 1;
                                        $pct = ($cat['product_count'] / $maxPct) * 100;
                                        ?>
                                        <div style="background: var(--brand-primary); height: 100%; width: <?= $pct ?>%; border-radius: 4px;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
        // Redirect logic for stat cards
        document.querySelectorAll('.stat-card').forEach(card => {
            card.addEventListener('click', () => {
                const link = card.getAttribute('data-link');
                if (link) window.location.href = link;
            });
        });

        // Quick Actions logic
        document.addEventListener('DOMContentLoaded', function() {
            const addProductAction = document.getElementById('add-product-action');
            if (addProductAction) {
                addProductAction.addEventListener('click', () => window.location.href = 'products.php?action=new');
            }

            const addCategoryAction = document.getElementById('add-category-action');
            if (addCategoryAction) {
                addCategoryAction.addEventListener('click', () => window.location.href = 'categories.php?action=new');
            }

            const settingsAction = document.getElementById('settings-action');
            if (settingsAction) {
                settingsAction.addEventListener('click', () => window.location.href = 'settings.php');
            }
        });
    </script>
</body>

</html>
