<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../../api/config.php';

$action = $_GET['action'] ?? '';

// Handle delete
if ($action === 'delete' && !empty($_GET['id'])) {
    $id = (int)$_GET['id'];
    $pdo->prepare("DELETE FROM ads_campaigns WHERE id = ?")->execute([$id]);
    header('Location: index.php?deleted=1');
    exit;
}

// Handle feature/unfeature
if ($action === 'feature' && !empty($_GET['id'])) {
    $id = (int)$_GET['id'];
    $pdo->prepare("UPDATE ads_campaigns SET featured = NOT featured WHERE id = ?")->execute([$id]);
    header('Location: index.php');
    exit;
}

// Fetch all campaigns
$stmt = $pdo->query("SELECT id, title, platform, status, featured, views, click_count, whatsapp_clicks, created_at FROM ads_campaigns ORDER BY created_at DESC");
$campaigns = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ads Manager | <?= APP_NAME ?> Admin</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <?php include '../includes/theme_script.php'; ?>
    <style>
        :root {
            --accent-primary: #A855F7;
            --orange-text: #F59E0B;
            --card-bg: #111115;
            --glass-border: rgba(255, 255, 255, 0.08);
        }

        body { font-family: 'Outfit', sans-serif; background: #09090b; color: #fff; }

        .content-wrapper { padding: 1.5rem; max-width: 1400px; margin: 0 auto; }

        .page-header {
            display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;
            background: linear-gradient(135deg, rgba(168, 85, 247, 0.1) 0%, rgba(245, 158, 11, 0.05) 100%);
            padding: 2rem; border-radius: 1.5rem; border: 1px solid var(--glass-border);
        }

        .card {
            background: var(--card-bg); border-radius: 1.5rem; border: 1px solid var(--glass-border);
            padding: 1.5rem; margin-bottom: 1.5rem;
        }

        /* DataTables Custom Styling */
        .dataTables_wrapper .dataTables_length, 
        .dataTables_wrapper .dataTables_filter, 
        .dataTables_wrapper .dataTables_info, 
        .dataTables_wrapper .dataTables_paginate {
            color: #94a3b8 !important; font-weight: 600; font-size: 0.85rem; margin-bottom: 1rem;
        }
        .dataTables_wrapper .dataTables_filter input {
            background: #050507; border: 1px solid var(--glass-border); border-radius: 0.75rem;
            padding: 0.5rem 1rem; color: #fff; margin-left: 0.5rem;
        }
        .dataTables_wrapper .dataTables_length select {
            background: #050507; border: 1px solid var(--glass-border); border-radius: 0.5rem;
            color: #fff; padding: 0.25rem 0.5rem; margin: 0 0.5rem;
        }

        table.dataTable { border-collapse: separate !important; border-spacing: 0 0.75rem !important; }
        table.dataTable thead th { 
            background: transparent !important; color: #64748b !important; 
            text-transform: uppercase; font-size: 0.7rem; font-weight: 900; letter-spacing: 0.1em;
            border-bottom: none !important; padding: 1rem !important;
        }
        table.dataTable tbody tr { background: #16161D !important; border-radius: 1rem; transition: all 0.2s; }
        table.dataTable tbody tr:hover { transform: scale(1.005); box-shadow: 0 4px 20px rgba(0,0,0,0.3); }
        table.dataTable tbody td { border: none !important; padding: 1.25rem 1rem !important; vertical-align: middle; }
        table.dataTable tbody tr td:first-child { border-top-left-radius: 1rem; border-bottom-left-radius: 1rem; }
        table.dataTable tbody tr td:last-child { border-top-right-radius: 1rem; border-bottom-right-radius: 1rem; }

        .badge-status { padding: 0.4rem 0.75rem; border-radius: 0.5rem; font-size: 0.65rem; font-weight: 800; text-transform: uppercase; }
        .badge-published { background: rgba(34, 197, 94, 0.1); color: #4ade80; }
        .badge-draft { background: rgba(245, 158, 11, 0.1); color: #F59E0B; }
        .badge-archived { background: rgba(148, 163, 184, 0.1); color: #94a3b8; }

        .btn-action {
            width: 36px; height: 36px; border-radius: 0.75rem; display: inline-flex; align-items: center; justify-content: center;
            border: 1px solid var(--glass-border); transition: all 0.2s; color: #94a3b8; margin-right: 0.25rem;
        }
        .btn-edit:hover { background: var(--accent-primary); color: #fff; border-color: var(--accent-primary); }
        .btn-delete:hover { background: #ef4444; color: #fff; border-color: #ef4444; }
        .btn-feature:hover { background: var(--orange-text); color: #000; border-color: var(--orange-text); }
        
        .pagination { display: flex; list-style: none; padding: 0; margin: 1rem 0 0 0; justify-content: flex-end; }
        .pagination .page-item .page-link {
            background: #111115; border: 1px solid var(--glass-border); color: #94a3b8; border-radius: 0.5rem; margin: 0 2px; padding: 0.5rem 0.75rem; text-decoration: none; display: block;
        }
        .pagination .page-item.active .page-link { background: var(--accent-primary); border-color: var(--accent-primary); color: #fff; }
        .pagination .page-item.disabled .page-link { opacity: 0.5; cursor: not-allowed; }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <?php include '../includes/sidebar.php'; ?>
        <main class="main-content">
            <?php include '../includes/topbar.php'; ?>
            <div class="content-wrapper">
                <div class="page-header">
                    <div>
                        <h1 class="text-3xl font-black text-white uppercase">Ads Manager</h1>
                        <p class="text-slate-500 font-bold text-xs uppercase tracking-widest mt-1">Manage Advertising Campaigns</p>
                    </div>
                    <a href="edit.php" class="btn btn-primary" style="padding: 1rem 2rem; border-radius: 1rem; font-weight: 900; text-transform: uppercase; letter-spacing: 0.05em;">
                        <i class='bx bx-plus-circle'></i> Add Campaign
                    </a>
                </div>

                <div class="card">
                    <table id="adsTable" class="table table-hover">
                        <thead>
                            <tr>
                                <th>Campaign</th>
                                <th>Platform</th>
                                <th>Stats</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($campaigns as $ad): ?>
                            <tr>
                                <td>
                                    <div class="fw-bold" style="color: var(--orange-text);"><?= htmlspecialchars($ad['title']) ?></div>
                                    <div style="font-size: 0.75rem; color: #94a3b8;"><?= date('M d, Y', strtotime($ad['created_at'])) ?></div>
                                </td>
                                <td>
                                    <span style="font-weight: 800; color: #4ade80; text-transform: uppercase; font-size: 0.8rem; letter-spacing: 0.05em;">
                                        <?= htmlspecialchars($ad['platform']) ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="font-size: 0.8rem; color: #94a3b8;">
                                        <i class='bx bx-show'></i> <?= number_format($ad['views']) ?>
                                        <span class="mx-2">|</span>
                                        <i class='bx bx-mouse'></i> <?= number_format($ad['click_count']) ?>
                                        <span class="mx-2">|</span>
                                        <i class='bx bxl-whatsapp'></i> <?= number_format($ad['whatsapp_clicks']) ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge-status badge-<?= strtolower($ad['status']) ?>">
                                        <?= strtoupper($ad['status']) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a href="?action=feature&id=<?= $ad['id'] ?>" class="btn-action <?= $ad['featured'] ? 'btn-feature' : '' ?>" title="Toggle Featured" style="<?= $ad['featured'] ? 'background: var(--orange-text); color: black;' : '' ?>">
                                        <i class='bx bx-star'></i>
                                    </a>
                                    <a href="edit.php?id=<?= $ad['id'] ?>" class="btn-action btn-edit" title="Edit">
                                        <i class='bx bx-edit-alt'></i>
                                    </a>
                                    <a href="?action=delete&id=<?= $ad['id'] ?>" onclick="return confirm('Delete this campaign?')" class="btn-action btn-delete" title="Delete">
                                        <i class='bx bx-trash'></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(document).ready(function() {
            $('#adsTable').DataTable({
                pageLength: 10,
                order: [[0, 'desc']],
                language: {
                    search: "_INPUT_",
                    searchPlaceholder: "Search Campaigns...",
                    lengthMenu: "Display _MENU_",
                }
            });
        });
    </script>
</body>
</html>
