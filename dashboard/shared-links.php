<?php
require_once __DIR__ . '/includes/auth.php';

/**
 * Handle CRUD Actions
 */
$message = '';
$messageType = '';

// 1. Handle Delete Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_link') {
    $id = (int)$_POST['id'];
    try {
        $stmt = $pdo->prepare("DELETE FROM shared_links WHERE id = ?");
        $stmt->execute([$id]);
        $message = "Nexus branch terminated successfully.";
        $messageType = "success";
    } catch (PDOException $e) {
        $message = "Termination failed: " . $e->getMessage();
        $messageType = "danger";
    }
}

// 2. Handle Create Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create') {
    $productIds = $_POST['product_ids'] ?? [];
    if (!empty($productIds)) {
        try {
            $token = bin2hex(random_bytes(16));
            $stmt = $pdo->prepare("INSERT INTO shared_links (share_token, product_ids) VALUES (?, ?)");
            $stmt->execute([$token, json_encode($productIds)]);
            $message = "Interface initialized. Sharing network active.";
            $messageType = "success";
        } catch (PDOException $e) {
            $message = "Initialization error: " . $e->getMessage();
            $messageType = "danger";
        }
    } else {
        $message = "Initialization aborted: No modules selected.";
        $messageType = "warning";
    }
}

// 3. Handle Update Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update') {
    $id = (int)$_POST['id'];
    $productIds = $_POST['product_ids'] ?? [];
    if (!empty($productIds)) {
        try {
            $stmt = $pdo->prepare("UPDATE shared_links SET product_ids = ? WHERE id = ?");
            $stmt->execute([json_encode($productIds), $id]);
            $message = "Interface configuration updated successfully.";
            $messageType = "success";
        } catch (PDOException $e) {
            $message = "Configuration update failed: " . $e->getMessage();
            $messageType = "danger";
        }
    } else {
        $message = "Update aborted: Network must contain at least one module.";
        $messageType = "warning";
    }
}

/**
 * Pagination & Search Logic
 */
$itemsPerPage = 10;
$currentPage = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$offset = ($currentPage - 1) * $itemsPerPage;

$search = $_GET['search'] ?? '';
$where = $search ? " WHERE share_token LIKE :search " : "";
$params = $search ? ['search' => "%$search%"] : [];

// Get Total Count
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM shared_links $where");
$countStmt->execute($params);
$totalLinks = (int)$countStmt->fetchColumn();
$totalPages = ceil($totalLinks / $itemsPerPage);

// Build base URL for pagination
$queryParams = $_GET;
unset($queryParams['page']);
unset($queryParams['ajax']);
$paginationBaseUrl = "shared-links.php?" . http_build_query($queryParams);
if (!empty($queryParams)) $paginationBaseUrl .= "&";

// Fetch Paginated Links
$linksStmt = $pdo->prepare("SELECT * FROM shared_links $where ORDER BY created_at DESC LIMIT $itemsPerPage OFFSET $offset");
$linksStmt->execute($params);
$links = $linksStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch All Products for the creator
$allProducts = $pdo->query("SELECT id, name, image_url, price_usd FROM products WHERE is_active = 1 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

// Fetch Stats
$statsCreatedToday = $pdo->query("SELECT COUNT(*) FROM shared_links WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)")->fetchColumn();

/**
 * AJAX Table Handler
 */
if (isset($_GET['ajax'])) {
    ob_start();
    ?>
    <div class="table-container">
        <table class="table">
            <thead>
                <tr>
                    <th>Access Token</th>
                    <th>Composition</th>
                    <th>Chronology</th>
                    <th style="text-align: right; padding-right: 24px;">Operations</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($links)): ?>
                    <tr>
                        <td colspan="4" style="text-align: center; padding: 100px 0; color: rgba(255,255,255,0.2);">
                            <i class='bx bx-broadcast' style="font-size: 4rem; display: block; margin-bottom: 1rem; opacity: 0.2;"></i>
                            <p style="font-weight: 600;">No active share networks discovered.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($links as $link): 
                        $pIds = json_decode($link['product_ids'], true) ?: [];
                        $displayCount = count($pIds);
                    ?>
                        <tr>
                            <td>
                                <div class="token-badge copy-link-btn" data-url="<?= FRONTEND_URL ?>/shared/<?= $link['share_token'] ?>">
                                    <i class='bx bx-copy-alt'></i>
                                    <span><?= substr($link['share_token'], 0, 10) ?>...</span>
                                </div>
                            </td>
                            <td>
                                <div style="display: flex; align-items: center; gap: 16px;">
                                    <div class="product-stack" style="display: flex; margin-left: 12px;">
                                        <?php 
                                        $count = 0;
                                        foreach ($pIds as $pid) {
                                            if ($count >= 4) break;
                                            $pInfo = array_filter($allProducts, fn($p) => $p['id'] == $pid);
                                            $pInfo = reset($pInfo);
                                            if ($pInfo) {
                                                echo '<img src="'.htmlspecialchars(formatImageUrl($pInfo['image_url'])).'" class="product-stack-item" title="'.htmlspecialchars($pInfo['name']).'" style="margin-left: -14px;">';
                                                $count++;
                                            }
                                        }
                                        if ($displayCount > 4) {
                                            echo '<div class="product-stack-more">+'.($displayCount-4).'</div>';
                                        }
                                        ?>
                                    </div>
                                    <span style="font-weight: 700; font-size: 0.9rem; color: var(--brand-primary);"><?= $displayCount ?> Units</span>
                                </div>
                            </td>
                            <td>
                                <div style="font-weight: 600; color: #fff;"><?= date('d M Y', strtotime($link['created_at'])) ?></div>
                                <div style="font-size: 0.75rem; color: var(--text-muted);"><?= date('H:i T', strtotime($link['created_at'])) ?></div>
                            </td>
                            <td style="text-align: right; padding-right: 24px;">
                                <div style="display: flex; justify-content: flex-end; gap: 8px;">
                                    <?php
                                    $firstPid = $pIds[0] ?? null;
                                    $firstP = null;
                                    if ($firstPid) {
                                        foreach ($allProducts as $p) {
                                            if ($p['id'] == $firstPid) { $firstP = $p; break; }
                                        }
                                    }
                                    $firstPName = $firstP ? $firstP['name'] : 'Vifaa vya Studio';
                                    $hasMoreStr = count($pIds) > 1 ? ' & more' : '';
                                    $waMsg = "Boss wangu bonyeza hapa: " . $firstPName . $hasMoreStr . " | AK23 Studio Kits\nkuona taarifa zaidi za bidhaa nilizokuchagulia.\n👉 " . rtrim(FRONTEND_URL, '/') . "/shared/" . $link['share_token'];
                                    ?>
                                    <a href="https://api.whatsapp.com/send?text=<?= urlencode($waMsg) ?>" target="_blank" class="action-btn" style="color: #25D366; background: rgba(37,211,102,0.1); border-color: rgba(37,211,102,0.3);" title="Share via WhatsApp">
                                        <i class='bx bxl-whatsapp' style="font-size: 1.2rem;"></i>
                                    </a>
                                    <a href="<?= FRONTEND_URL ?>/shared/<?= $link['share_token'] ?>" target="_blank" class="action-btn view" title="Reality Preview">
                                        <i class='bx bx-planet'></i>
                                    </a>
                                    <button class="action-btn edit" onclick='openEditModal(<?= htmlspecialchars(json_encode($link), ENT_QUOTES, "UTF-8") ?>)' title="Reconfigure Network">
                                        <i class='bx bx-edit-alt'></i>
                                    </button>
                                    <button class="action-btn delete" onclick="deleteLink(<?= $link['id'] ?>, '<?= $link['share_token'] ?>')" title="Terminate Branch">
                                        <i class='bx bx-power-off'></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="pagination-container">
            <div class="pagination-info">
                NETWORK MAPPED: Page <?= $currentPage ?> of <?= $totalPages ?> (<?= $totalLinks ?> total)
            </div>
            <div class="pagination-pages">
                <?php if ($currentPage > 1): ?>
                    <a href="<?= $paginationBaseUrl ?>page=<?= $currentPage - 1 ?>" class="page-link prev-next ajax-page">Prev</a>
                <?php endif; ?>

                <?php foreach (getPageRange($currentPage, $totalPages) as $page): ?>
                    <?php if ($page === '...'): ?>
                        <span class="page-link dots">...</span>
                    <?php else: ?>
                        <a href="<?= $paginationBaseUrl ?>page=<?= $page ?>" 
                           class="page-link <?= $page == $currentPage ? 'active' : '' ?> ajax-page">
                            <?= $page ?>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php if ($currentPage < $totalPages): ?>
                    <a href="<?= $paginationBaseUrl ?>page=<?= $currentPage + 1 ?>" class="page-link prev-next ajax-page">Next</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
    <?php
    echo ob_get_clean();
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_NAME ?> Admin | Shared Links</title>

    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        :root {
            --brand-primary: #4F46E5;
            --brand-glow: rgba(251, 113, 133, 0.3);
            --glass-bg: rgba(15, 23, 42, 0.6);
            --glass-border: rgba(255, 255, 255, 0.08);
            --text-secondary: #94a3b8;
            --text-muted: #64748b;
        }

        body { font-family: 'Inter', sans-serif; background: #020617; color: #fff; line-height: 1.6; }

        .page-title {
            font-size: 2.5rem;
            font-weight: 800;
            background: linear-gradient(135deg, #fff 0%, var(--text-secondary) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin: 0;
            letter-spacing: -1px;
        }

        .card {
            background: var(--glass-bg);
            backdrop-filter: blur(12px);
            border: 1px solid var(--glass-border);
            border-radius: 20px;
            padding: 24px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .stat-card {
            display: flex;
            align-items: center;
            gap: 20px;
            padding: 24px;
        }
        .stat-icon {
            width: 56px;
            height: 56px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            background: rgba(251, 113, 133, 0.1);
            color: var(--brand-primary);
            border: 1px solid rgba(251, 113, 133, 0.2);
        }
        .stat-icon.purple {
            background: rgba(168, 85, 247, 0.1);
            color: #a855f7;
            border: 1px solid rgba(168, 85, 247, 0.2);
        }

        .table-container { border-radius: 16px; overflow-x: auto; }
        .table { width: 100%; border-collapse: separate; border-spacing: 0; }
        .table thead th {
            text-align: left;
            padding: 16px 24px;
            background: rgba(255,255,255,0.02);
            color: var(--text-secondary);
            font-size: 0.75rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            border-bottom: 2px solid var(--glass-border);
        }
        .table td { 
            padding: 20px 24px; 
            border-bottom: 1px solid var(--glass-border); 
            vertical-align: middle;
            font-size: 0.95rem;
        }
        .table tr:hover td { background: rgba(251, 113, 133, 0.03); }

        .token-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, 0.05);
            color: #fff;
            padding: 8px 16px;
            border-radius: 12px;
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.85rem;
            border: 1px solid var(--glass-border);
            cursor: pointer;
            transition: all 0.3s;
        }
        .token-badge:hover {
            background: rgba(251, 113, 133, 0.1);
            border-color: var(--brand-primary);
            color: var(--brand-primary);
            transform: translateY(-1px);
        }

        .product-stack-item {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            border: 2px solid #0f172a;
            object-fit: cover;
            transition: all 0.3s;
        }
        .product-stack-item:hover { transform: translateY(-5px) scale(1.2); z-index: 10; border-color: var(--brand-primary); }
        
        .product-stack-more {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            margin-left: -14px;
            background: rgba(255,255,255,0.1);
            color: #fff;
            font-size: 0.75rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid #0f172a;
        }

        .action-btn {
            width: 38px;
            height: 38px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255,255,255,0.05);
            border: 1px solid var(--glass-border);
            color: #fff;
            cursor: pointer;
            transition: 0.3s;
            text-decoration: none;
        }
        .action-btn:hover { border-color: var(--brand-primary); color: var(--brand-primary); transform: translateY(-2px); box-shadow: 0 0 15px var(--brand-glow); }
        .action-btn.delete:hover { border-color: #ef4444; color: #ef4444; box-shadow: 0 0 15px rgba(239, 68, 68, 0.3); }

        .btn-primary {
            background: linear-gradient(135deg, #fb7185, #f59e0b);
            color: #fff; padding: 12px 24px; border-radius: 12px; border: none; font-weight: 800; cursor: pointer; transition: 0.3s;
            display: inline-flex; align-items: center; gap: 10px; text-transform: uppercase; letter-spacing: 1px; font-size: 0.9rem;
        }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 8px 25px var(--brand-glow); }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(2, 6, 23, 0.9);
            backdrop-filter: blur(12px);
            z-index: 2000;
            padding: 24px;
            overflow-y: auto;
        }
        .modal.active { display: flex; align-items: flex-start; justify-content: center; }
        .modal-content {
            background: #0f172a;
            border: 1px solid var(--glass-border);
            border-radius: 24px;
            width: 100%;
            max-width: 800px;
            margin: auto;
            overflow: hidden;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
        }

        .modal-header { padding: 32px 40px; border-bottom: 1px solid var(--glass-border); display: flex; justify-content: space-between; align-items: center; background: rgba(0,0,0,0.1); }
        .modal-header h2 { margin: 0; font-size: 1.5rem; font-weight: 800; }
        .close-btn { background: rgba(255,255,255,0.05); border: 1px solid var(--glass-border); color: #fff; width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; cursor: pointer; transition: 0.3s; }
        .close-btn:hover { background: #ef4444; border-color: #ef4444; transform: rotate(90deg); }
        .modal-body { padding: 40px; }
        .modal-footer { padding: 32px 40px; border-top: 1px solid var(--glass-border); display: flex; justify-content: flex-end; gap: 16px; background: rgba(0,0,0,0.2); }

        .form-control {
            width: 100%;
            background: rgba(15, 23, 42, 0.4);
            border: 1px solid var(--glass-border);
            border-radius: 12px;
            padding: 14px 18px;
            color: #fff;
            font-size: 0.95rem;
            transition: all 0.3s;
            box-sizing: border-box;
        }
        .form-control:focus { outline: none; border-color: var(--brand-primary); box-shadow: 0 0 0 4px var(--brand-glow); }

        .product-option {
            padding: 12px;
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid var(--glass-border);
            border-radius: 12px;
            transition: all 0.2s;
            cursor: pointer;
            margin-bottom: 8px;
        }
        .product-option:hover { border-color: var(--brand-primary); }
        .product-option.selected { 
            background: rgba(251, 113, 133, 0.1); 
            border-color: var(--brand-primary); 
        }
        .product-selector-checkbox { display: none; }

        .check-indicator {
            width: 20px;
            height: 20px;
            border-radius: 6px;
            border: 2px solid var(--glass-border);
            display: flex;
            align-items: center;
            justify-content: center;
            transition: 0.3s;
        }
        .selected .check-indicator { background: var(--brand-primary); border-color: var(--brand-primary); }

        .pagination-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 2rem;
            padding: 1rem;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1rem;
        }
        .pagination-info { color: var(--text-secondary); font-size: 0.85rem; font-weight: 500; }
        .pagination-pages { display: flex; gap: 0.5rem; align-items: center; }
        .page-link {
            display: flex; align-items: center; justify-content: center; min-width: 36px; height: 36px; padding: 0 10px;
            border-radius: 10px; background: rgba(255, 255, 255, 0.05); border: 1px solid rgba(255, 255, 255, 0.1);
            color: var(--text-secondary); text-decoration: none; font-size: 0.85rem; font-weight: 700; transition: all 0.2s;
        }
        .page-link:hover:not(.active):not(.dots) { background: rgba(255, 255, 255, 0.1); border-color: var(--brand-primary); color: #fff; }
        .page-link.active { background: var(--brand-primary); border-color: var(--brand-primary); color: #fff; box-shadow: 0 4px 12px var(--brand-glow); }

        #copy-toast {
            position: fixed; bottom: 30px; right: 30px; z-index: 10000;
            background: var(--brand-primary); color: #fff; padding: 16px 32px;
            border-radius: 16px; font-weight: 800; text-transform: uppercase;
            letter-spacing: 1px; font-size: 0.85rem; box-shadow: 0 10px 40px var(--brand-glow);
            animation: slideUp 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        @keyframes slideUp { from { transform: translateY(100px) scale(0.9); opacity: 0; } to { transform: translateY(0) scale(1); opacity: 1; } }

        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: rgba(0,0,0,0.1); }
        ::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.1); border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: rgba(255,255,255,0.2); }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>

        <main class="main-content">
            <?php include 'includes/topbar.php'; ?>

            <div class="content-wrapper">
                <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 2.5rem;">
                    <div>
                        <h1 class="page-title">Interface Networks</h1>
                        <p style="color: var(--text-secondary); margin-top: 8px;">Synchronize multiple modules into single-point access links</p>
                    </div>
                    <button class="btn-primary" id="add-link-btn">
                        <i class='bx bx-plus-circle'></i> Initialize Network
                    </button>
                </div>

                <?php if ($message): ?>
                    <div style="background: <?= $messageType === 'success' ? 'rgba(16, 185, 129, 0.1)' : 'rgba(239, 68, 68, 0.1)' ?>; padding: 1.25rem; border-radius: 16px; color: <?= $messageType === 'success' ? '#10b981' : '#ef4444' ?>; border: 1px solid currentColor; margin-bottom: 2rem; font-weight: 600; display: flex; align-items: center; gap: 12px;">
                        <i class='bx <?= $messageType === 'success' ? 'bx-check-circle' : 'bx-error-circle' ?>' style="font-size: 1.5rem;"></i>
                        <?= $message ?>
                    </div>
                <?php endif; ?>

                <div class="stats-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 24px; margin-bottom: 2.5rem;">
                    <div class="card stat-card">
                        <div class="stat-icon"><i class='bx bx-link'></i></div>
                        <div>
                            <div style="font-size: 0.75rem; font-weight: 800; color: var(--text-secondary); text-transform: uppercase; letter-spacing: 1.5px;">Active Nodes</div>
                            <div style="font-size: 1.75rem; font-weight: 800;"><?= number_format($totalLinks) ?></div>
                        </div>
                    </div>
                    <div class="card stat-card">
                        <div class="stat-icon purple"><i class='bx bx-bolt-circle'></i></div>
                        <div>
                            <div style="font-size: 0.75rem; font-weight: 800; color: var(--text-secondary); text-transform: uppercase; letter-spacing: 1.5px;">Cycle Activity (24h)</div>
                            <div style="font-size: 1.75rem; font-weight: 800;"><?= number_format($statsCreatedToday) ?></div>
                        </div>
                    </div>
                </div>

                <div class="card" style="margin-bottom: 2rem; padding: 20px;">
                    <div style="position: relative;">
                        <i class='bx bx-search' style="position: absolute; left: 1.25rem; top: 50%; transform: translateY(-50%); color: var(--brand-primary); font-size: 1.25rem;"></i>
                        <input type="text" id="linkSearch" placeholder="Filter by Transmission Token..." class="form-control" style="padding-left: 3.5rem;" value="<?= htmlspecialchars($search) ?>">
                    </div>
                </div>

                <div class="card" id="tableContainer" style="padding: 0;">
                    <!-- AJAX TABLE CONTENT -->
                </div>
            </div>
        </main>
    </div>

    <!-- Modal Infrastructure -->
    <div id="shareModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTitle">Initialize Path</h2>
                <button type="button" class="close-btn closeModalBtn">&times;</button>
            </div>
            
            <form id="shareForm" method="POST">
                <?php CsrfService::insertField(); ?>
                <input type="hidden" name="action" id="formAction" value="create">
                <input type="hidden" name="id" id="linkId">

                <div class="modal-body">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; background: rgba(255,255,255,0.02); padding: 12px 20px; border-radius: 12px; border: 1px solid var(--glass-border);">
                        <div style="font-weight: 800; font-size: 0.85rem; color: var(--brand-primary); text-transform: uppercase; letter-spacing: 1px;">Module Selection</div>
                        <span id="selectedCount" style="font-size: 0.75rem; font-weight: 800; color: #fff; background: var(--brand-primary); padding: 4px 12px; border-radius: 100px;">0 SYNCED</span>
                    </div>

                    <div style="position: relative; margin-bottom: 20px;">
                        <i class='bx bx-search' style="position: absolute; left: 1.25rem; top: 50%; transform: translateY(-50%); color: var(--brand-primary); font-size: 1.25rem;"></i>
                        <input type="text" id="productSearch" placeholder="Filter inventory modules..." class="form-control" style="padding-left: 3.5rem;">
                    </div>

                    <div id="productList" style="max-height: 400px; overflow-y: auto; padding-right: 10px;">
                        <?php foreach ($allProducts as $p): ?>
                            <label class="product-option" data-name="<?= strtolower($p['name']) ?>" style="display: flex; align-items: center; gap: 16px;">
                                <input type="checkbox" name="product_ids[]" value="<?= $p['id'] ?>" class="product-selector-checkbox">
                                <div class="check-indicator"><i class='bx bx-check' style="color: #fff; font-size: 14px;"></i></div>
                                <img src="<?= htmlspecialchars(formatImageUrl($p['image_url'])) ?>" style="width: 48px; height: 48px; border-radius: 10px; object-fit: cover;">
                                <div style="flex: 1;">
                                    <div style="font-weight: 700; color: #fff; font-size: 0.95rem;"><?= htmlspecialchars($p['name']) ?></div>
                                    <div style="font-size: 0.8rem; color: var(--brand-primary); font-weight: 600;">$<?= number_format($p['price_usd'] ?? 0, 2) ?></div>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="closeModalBtn" style="background: transparent; border: 1px solid var(--glass-border); color: #fff; padding: 12px 24px; border-radius: 12px; font-weight: 700; cursor: pointer;">Abort</button>
                    <button type="submit" class="btn-primary">
                        <i class='bx bx-check-double'></i> Consolidate Path
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const CSRF_TOKEN = '<?= CsrfService::getToken() ?>';
        const modal = document.getElementById('shareModal');
        const tableContainer = document.getElementById('tableContainer');
        let searchTimeout;

        function fetchLinks(page = 1) {
            const q = document.getElementById('linkSearch')?.value || '';
            fetch(`shared-links.php?ajax=1&search=${q}&page=${page}`)
                .then(r => r.text())
                .then(html => {
                    tableContainer.innerHTML = html;
                    const url = new URL(window.location);
                    url.searchParams.set('search', q);
                    url.searchParams.set('page', page);
                    window.history.pushState({}, '', url);
                });
        }

        document.getElementById('linkSearch')?.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                fetchLinks(1);
            }, 500);
        });

        document.addEventListener('click', function(e) {
            const ajaxLink = e.target.closest('.ajax-page');
            if (ajaxLink) {
                e.preventDefault();
                const url = new URL(ajaxLink.href);
                const page = url.searchParams.get('page') || 1;
                fetchLinks(page);
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }

            if (e.target.closest('.closeModalBtn')) modal.classList.remove('active');
            
            const copyBtn = e.target.closest('.copy-link-btn');
            if (copyBtn) {
                navigator.clipboard.writeText(copyBtn.dataset.url).then(() => {
                    const toast = document.createElement('div');
                    toast.id = 'copy-toast';
                    toast.innerText = 'Network Path Copied';
                    document.body.appendChild(toast);
                    setTimeout(() => toast.remove(), 2500);
                });
            }
        });

        function deleteLink(id, token) {
            if (confirm(`Terminate access branch: ${token.substring(0, 8)}...?`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="csrf_token" value="${CSRF_TOKEN}">
                    <input type="hidden" name="action" value="delete_link">
                    <input type="hidden" name="id" value="${id}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function openCreateModal() {
            document.getElementById('shareForm').reset();
            document.getElementById('formAction').value = 'create';
            document.getElementById('modalTitle').innerText = 'Initialize Path';
            document.querySelectorAll('.product-option').forEach(opt => opt.classList.remove('selected'));
            updateSelectedCount();
            modal.classList.add('active');
        }

        function openEditModal(link) {
            document.getElementById('shareForm').reset();
            document.getElementById('formAction').value = 'update';
            document.getElementById('linkId').value = link.id;
            document.getElementById('modalTitle').innerText = 'Reconfigure Network';
            
            const pIds = JSON.parse(link.product_ids);
            document.querySelectorAll('.product-selector-checkbox').forEach(cb => {
                const isSelected = pIds.includes(cb.value) || pIds.includes(parseInt(cb.value));
                cb.checked = isSelected;
                cb.closest('.product-option').classList.toggle('selected', isSelected);
            });
            updateSelectedCount();
            modal.classList.add('active');
        }

        document.getElementById('add-link-btn').addEventListener('click', openCreateModal);

        document.getElementById('shareForm').addEventListener('change', function(e) {
            if (e.target.classList.contains('product-selector-checkbox')) {
                e.target.closest('.product-option').classList.toggle('selected', e.target.checked);
                updateSelectedCount();
            }
        });

        function updateSelectedCount() {
            const count = document.querySelectorAll('.product-selector-checkbox:checked').length;
            document.getElementById('selectedCount').innerText = `${count} SYNCED`;
        }

        document.getElementById('productSearch')?.addEventListener('input', function() {
            const q = this.value.toLowerCase();
            document.querySelectorAll('.product-option').forEach(opt => {
                const name = opt.getAttribute('data-name');
                opt.style.display = name.includes(q) ? 'flex' : 'none';
            });
        });

        document.addEventListener('DOMContentLoaded', () => fetchLinks());
    </script>
</body>
</html>
