<?php
// Function to determine active class
if (!function_exists('isActive')) {
    function isActive($page)
    {
        $current_page = basename($_SERVER['SCRIPT_NAME'] ?? '');
        if ($current_page == $page || ($current_page == 'dashboard' && $page == 'index.php')) {
            return 'active';
        }
        return '';
    }
}

// Define dynamic base path for dashboard links
$dashboardBase = rtrim(SITE_URL, '/') . '/dashboard/';
?>
<!-- Sidebar -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="logo-icon" style="background: none; overflow: hidden; display: flex; align-items: center; justify-content: center;">
            <?php if (defined('APP_LOGO') && APP_LOGO): ?>
                <img src="<?= APP_LOGO ?>" alt="<?= APP_NAME ?>" style="max-width: 100%; max-height: 100%; object-fit: contain;">
            <?php else: ?>
                <i class='bx bx-equalizer' style='color: white; font-size: 1.5rem;'></i>
            <?php endif; ?>
        </div>
        <div class="logo-text" style="margin-left: 0.75rem;"><?= APP_NAME ?> Admin</div>
        <!-- Close Toggle (Mobile) -->
        <i class='bx bx-x toggle-btn' id="sidebar-close" style="margin-left: auto;"></i>
    </div>


    <nav class="sidebar-nav">
        <ul>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>index.php" class="nav-link <?= isActive('index.php') && strpos($_SERVER['REQUEST_URI'], 'mic-test') === false ? 'active' : '' ?>">
                    <i class='bx bx-bar-chart-alt-2'></i>
                    <span>Overview</span>
                </a>
            </li>

            <li class="nav-header">SALES</li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>orders.php" class="nav-link <?= isActive('orders.php') ?>">
                    <i class='bx bx-cart-alt'></i>
                    <span>Orders</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>analytics.php" class="nav-link <?= isActive('analytics.php') ?>">
                    <i class='bx bx-line-chart'></i>
                    <span>Analytics</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>pos.php" class="nav-link <?= isActive('pos.php') ?>">
                    <i class='bx bx-store-alt'></i>
                    <span>Point of Sale</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>selcom-logs.php" class="nav-link <?= isActive('selcom-logs.php') ?>">
                    <i class='bx bx-history'></i>
                    <span>Selcom Logs</span>
                </a>
            </li>

            <li class="nav-header">CATALOG</li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>products.php" class="nav-link <?= isActive('products.php') ?>">
                    <i class='bx bx-cube'></i>
                    <span>Products</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>bundles.php" class="nav-link <?= isActive('bundles.php') ?>">
                    <i class='bx bx-package'></i>
                    <span>Bundles</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>categories.php" class="nav-link <?= isActive('categories.php') ?>">
                    <i class='bx bx-list-ul'></i>
                    <span>Categories</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>subcategories.php" class="nav-link <?= isActive('subcategories.php') ?>">
                    <i class='bx bx-git-branch'></i>
                    <span>Subcategories</span>
                </a>
            </li>

            <li class="nav-header">MIC TEST LAB</li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>mic-test/index.php" class="nav-link <?= isActive('index.php') && strpos($_SERVER['REQUEST_URI'], 'mic-test') !== false ? 'active' : '' ?>">
                    <i class='bx bx-microphone'></i>
                    <span>All Mics</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>mic-test/add.php" class="nav-link <?= isActive('add.php') && strpos($_SERVER['REQUEST_URI'], 'mic-test') !== false ? 'active' : '' ?>">
                    <i class='bx bx-plus-circle'></i>
                    <span>Add New Mic</span>
                </a>
            </li>

            <li class="nav-header">MARKETING</li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>shared-links.php" class="nav-link <?= isActive('shared-links.php') ?>">
                    <i class='bx bx-share-alt'></i>
                    <span>Shared Links</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>affiliates.php" class="nav-link <?= isActive('affiliates.php') ?>">
                    <i class='bx bx-group'></i>
                    <span>Affiliates</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>offers.php" class="nav-link <?= isActive('offers.php') ?>">
                    <i class='bx bx-purchase-tag-alt'></i>
                    <span>Offer Manager</span>
                </a>
            </li>

            <li class="nav-header">ACCOUNTS</li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>users.php" class="nav-link <?= isActive('users.php') ?>">
                    <i class='bx bx-user'></i>
                    <span>Users</span>
                </a>
            </li>
            
            <li class="nav-header">CONTENT</li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>manage-contents.php" class="nav-link <?= isActive('manage-contents.php') ?>">
                    <i class='bx bx-edit-alt'></i>
                    <span>Manage Content</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>ads/index.php" class="nav-link <?= strpos($_SERVER['REQUEST_URI'], '/ads/') !== false ? 'active' : '' ?>">
                    <i class='bx bx-tv'></i>
                    <span>Ads Manager</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= rtrim(SITE_URL, '/') ?>/dashboard/reviews" class="nav-link">
                    <i class='bx bx-message-square-dots'></i>
                    <span>Review Manager</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>storage.php" class="nav-link <?= isActive('storage.php') ?>">
                    <i class='bx bx-hdd'></i>
                    <span>Storage</span>
                </a>
            </li>
        </ul>

        <div style="border-top: 1px solid var(--border-color); margin: 1.5rem 0;"></div>

        <ul>
            <li class="nav-item">
                <a href="<?= $dashboardBase ?>settings.php" class="nav-link <?= isActive('settings.php') ?>">
                    <i class='bx bx-cog'></i>
                    <span>Settings</span>
                </a>
            </li>
        </ul>
    </nav>

    <div class="sidebar-footer">
        <a href="<?= $dashboardBase ?>logout.php" class="logout-btn">
            <i class='bx bx-log-out'></i>
            <span>Logout</span>
        </a>
    </div>
</aside>
