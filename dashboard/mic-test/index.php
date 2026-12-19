<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../../api/config.php';

$action = $_GET['action'] ?? '';

// Handle AJAX toggle status directly within dashboard for zero-dependency reliability
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'toggle_status') {
    header('Content-Type: application/json; charset=UTF-8');
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true) ?? $_POST;
    $id = trim((string)($data['id'] ?? ''));
    $isActive = (int)($data['mic_test_active'] ?? 0);
    if ($id !== '') {
        $pdo->prepare("UPDATE products SET mic_test_active = ? WHERE id = ?")->execute([$isActive, $id]);
        if (class_exists('CacheService') && method_exists('CacheService', 'clear')) {
            CacheService::clear();
        }
        echo json_encode(['success' => true, 'status' => 'success', 'mic_test_active' => $isActive, 'id' => $id]);
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'status' => 'error', 'message' => 'Product ID is required']);
    }
    exit;
}

// Handle delete
if ($action === 'delete' && !empty($_GET['id'])) {
    $id = $_GET['id'];
    $pdo->prepare("DELETE FROM mic_test_media WHERE mic_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM mic_audio_tests WHERE mic_id = ?")->execute([$id]);
    header('Location: index.php?deleted=1');
    exit;
}

// Fetch all mics for DataTables from products table
$stmt = $pdo->query("
    SELECT p.id, p.name, p.slug, p.price_usd as price, p.is_active as status, p.mic_test_active, p.image_url as thumbnail, p.created_at, p.is_featured as featured
    FROM products p
    JOIN product_categories pc ON p.id = pc.product_id
    JOIN categories c ON c.id = pc.category_id
    WHERE c.slug = 'microphones'
    ORDER BY p.created_at DESC
");
$mics = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Stats
$totalMics = count($mics);
$activeMics = count(array_filter($mics, fn($m) => $m['status']));
$featuredMics = count(array_filter($mics, fn($m) => $m['featured']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mic Test Lab | <?= APP_NAME ?> Admin</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <?php include '../includes/theme_script.php'; ?>
    <style>
        :root {
            --accent-orange: #F59E0B;
            --accent-purple: #A855F7;
            --dark-bg: #0A0A0F;
            --card-bg: #16161D;
            --input-bg: #050507;
            --glass-border: rgba(255, 255, 255, 0.08);
        }

        body { font-family: 'Outfit', sans-serif; background: var(--dark-bg); color: #fff; overflow-x: hidden; }

        .dashboard-container { display: flex; min-height: 100vh; }
        .main-content { flex: 1; min-width: 0; }
        .content-wrapper { padding: 1.5rem; max-width: 1400px; margin: 0 auto; }

        .page-header {
            display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;
            background: linear-gradient(135deg, rgba(168, 85, 247, 0.1) 0%, rgba(245, 158, 11, 0.05) 100%);
            padding: 2rem; border-radius: 1.5rem; border: 1px solid var(--glass-border);
        }

        .inventory-card {
            background: var(--card-bg); border-radius: 1.5rem; border: 1px solid var(--glass-border);
        .dataTables_wrapper .row {
            display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
        }
        .dataTables_wrapper .row > div { width: auto; }
        .dataTables_paginate { display: flex; justify-content: flex-end; margin-top: 1.5rem; }
        .dataTables_paginate .pagination {
            display: flex; flex-direction: row; gap: 0.5rem; list-style: none; padding: 0; margin: 0;
        }
        .dataTables_wrapper .dataTables_filter input {
            background: var(--input-bg); border: 1px solid var(--glass-border); border-radius: 0.75rem;
            padding: 0.5rem 1rem; color: #fff; margin-left: 0.5rem;
        }
        .dataTables_wrapper .dataTables_filter input:focus {
            outline: none; border-color: var(--accent-orange); box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.1);
        }
        .dataTables_wrapper .dataTables_length select {
            background: var(--input-bg); border: 1px solid var(--glass-border); border-radius: 0.5rem;
            color: #fff; padding: 0.25rem 0.5rem; margin: 0 0.5rem;
        }
        .dataTables_wrapper .dataTables_length, 
        .dataTables_wrapper .dataTables_filter, 
        .dataTables_wrapper .dataTables_info {
            color: #94a3b8 !important; font-weight: 600; font-size: 0.85rem; margin-bottom: 1rem;
        }

        table.dataTable { border-collapse: separate !important; border-spacing: 0 0.75rem !important; }
        table.dataTable thead th { 
            background: transparent !important; color: #64748b !important; 
            text-transform: uppercase; font-size: 0.7rem; font-weight: 900; letter-spacing: 0.1em;
            border-bottom: none !important; padding: 1rem !important;
        }
        table.dataTable tbody tr { background: var(--card-bg) !important; border-radius: 1rem; transition: all 0.2s; border: 1px solid var(--glass-border); }
        table.dataTable tbody tr:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(0,0,0,0.4); border-color: var(--accent-purple); }
        table.dataTable tbody td { border: none !important; padding: 1.25rem 1rem !important; vertical-align: middle; border-top: 1px solid var(--glass-border); border-bottom: 1px solid var(--glass-border); color: #fff !important; }
        table.dataTable tbody tr td:first-child { border-top-left-radius: 1rem; border-bottom-left-radius: 1rem; border-left: 1px solid var(--glass-border); }
        table.dataTable tbody tr td:last-child { border-top-right-radius: 1rem; border-bottom-right-radius: 1rem; border-right: 1px solid var(--glass-border); }

        .mic-thumb { width: 50px; height: 50px; border-radius: 0.75rem; object-fit: contain; background: #000; padding: 4px; border: 1px solid var(--glass-border); }
        .mic-name { font-weight: 800; color: var(--accent-orange); font-size: 1rem; text-transform: uppercase; }
        .mic-brand { font-size: 0.65rem; font-weight: 900; color: #4ade80; text-transform: uppercase; letter-spacing: 0.05em; }
        .mic-price { font-weight: 900; color: #fff; }

        .badge-status { padding: 0.4rem 0.75rem; border-radius: 0.5rem; font-size: 0.65rem; font-weight: 800; text-transform: uppercase; }
        .badge-active { background: rgba(34, 197, 94, 0.1); color: #4ade80; border: 1px solid rgba(34, 197, 94, 0.2); }
        .badge-archived { background: rgba(148, 163, 184, 0.1); color: #94a3b8; border: 1px solid rgba(148, 163, 184, 0.2); }

        .btn-action {
            width: 36px; height: 36px; border-radius: 0.75rem; display: inline-flex; align-items: center; justify-content: center;
            border: 1px solid var(--glass-border); transition: all 0.2s; color: #94a3b8; margin-right: 0.25rem; background: var(--input-bg);
        }
        .btn-edit:hover { background: var(--accent-orange); color: #000; border-color: var(--accent-orange); }
        .btn-delete:hover { background: #ef4444; color: #fff; border-color: #ef4444; }

        .pagination .page-item .page-link {
            background: var(--input-bg); border: 1px solid var(--glass-border); color: #fff; border-radius: 0.5rem; margin: 0 2px;
            padding: 0.5rem 1rem; font-weight: 700; font-size: 0.85rem; display: inline-block;
        }
        .pagination .page-item.active .page-link { background: var(--accent-orange); border-color: var(--accent-orange); color: #000; }
        .pagination .page-item.disabled .page-link { opacity: 0.5; cursor: not-allowed; pointer-events: none; }
        .pagination .page-item:not(.active):not(.disabled) .page-link:hover { background: rgba(245, 158, 11, 0.1); color: var(--accent-orange); border-color: var(--accent-orange); }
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
                        <h1 class="text-3xl font-black text-white uppercase tracking-tight">Laboratory Inventory</h1>
                        <p class="text-slate-500 font-bold text-xs uppercase tracking-widest mt-1">Manage tests linked to /products?category=microphones</p>
                    </div>
                    <div>
                        <a href="add.php" class="btn btn-primary" style="background: var(--accent-orange); color: #000; border: none; padding: 0.85rem 1.75rem; border-radius: 1rem; font-weight: 900; text-transform: uppercase; letter-spacing: 0.05em; transition: all 0.3s; display: inline-flex; align-items: center; gap: 0.5rem; text-decoration: none;">
                            <i class='bx bx-plus-circle text-lg'></i> Add New Mic
                        </a>
                    </div>
                </div>

                <div class="inventory-card">
                    <table id="micTable" class="table table-hover">
                        <thead>
                            <tr>
                                <th>Microphone</th>
                                <th>Specs</th>
                                <th>Price</th>
                                <th>Product Status</th>
                                <th>Mic Test Active</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($mics as $mic): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-3">
                                        <img src="<?= formatImageUrl($mic['thumbnail']) ?>" class="mic-thumb" alt="">
                                        <div>
                                            <div class="mic-brand">PRODUCT</div>
                                            <div class="mic-name"><?= htmlspecialchars($mic['name']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="text-xs font-bold text-slate-400 uppercase">Microphone</div>
                                    <div class="text-[0.65rem] text-slate-500 mt-1"><?= $mic['slug'] ?></div>
                                </td>
                                <td>
                                    <div class="mic-price"><?= DEFAULT_CURRENCY ?> <?= number_format($mic['price'], 0) ?></div>
                                </td>
                                <td>
                                    <span class="badge-status <?= $mic['status'] ? 'badge-active' : 'badge-archived' ?>">
                                        <?= $mic['status'] ? 'ACTIVE' : 'ARCHIVED' ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="form-check form-switch" style="display: flex; justify-content: center;">
                                        <input class="form-check-input toggle-mic-test" type="checkbox" role="switch" style="cursor: pointer; width: 2.5em; height: 1.25em;" data-id="<?= $mic['id'] ?>" <?= $mic['mic_test_active'] ? 'checked' : '' ?>>
                                    </div>
                                </td>
                                <td class="text-end">
                                    <a href="edit.php?id=<?= $mic['id'] ?>" class="btn-action btn-edit" title="Edit Audio Tests">
                                        <i class='bx bx-edit-alt'></i>
                                    </a>
                                    <a href="../../mic-test/<?= $mic['slug'] ?>" target="_blank" class="btn-action" title="Preview">
                                        <i class='bx bx-show-alt'></i>
                                    </a>
                                    <a href="?action=delete&id=<?= $mic['id'] ?>" onclick="return confirm('Archive this laboratory test?')" class="btn-action btn-delete" title="Delete">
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
            $('#micTable').DataTable({
                pageLength: 4,
                lengthMenu: [[4, 10, 25, 50, -1], [4, 10, 25, 50, "All"]],
                order: [[0, 'asc']],
                language: {
                    search: "_INPUT_",
                    searchPlaceholder: "Search Lab...",
                    lengthMenu: "Display _MENU_",
                    paginate: {
                        previous: "<i class='bx bx-chevron-left'></i> Back",
                        next: "Next <i class='bx bx-chevron-right'></i>"
                    }
                },
                drawCallback: function() {
                    $('.dataTables_paginate > .pagination').addClass('pagination-sm');
                }
            });

            // Handle Mic Test toggle
            $(document).on('change', '.toggle-mic-test', function() {
                const checkbox = $(this);
                const id = checkbox.attr('data-id');
                const isActive = checkbox.is(':checked') ? 1 : 0;
                
                // Disable while processing
                checkbox.prop('disabled', true);

                function sendToggle(url, isFallback) {
                    $.ajax({
                        url: url,
                        type: 'POST',
                        contentType: 'application/json',
                        data: JSON.stringify({ id: id, mic_test_active: isActive }),
                        dataType: 'json',
                        success: function(response) {
                            checkbox.prop('disabled', false);
                            if (response && (response.success === true || response.status === 'success')) {
                                // Status updated successfully
                            } else {
                                alert((response && response.message) ? response.message : 'Error updating status');
                                checkbox.prop('checked', !isActive); // Revert
                            }
                        },
                        error: function(xhr) {
                            if (!isFallback) {
                                // Try inline dashboard fallback if API endpoint had an issue
                                sendToggle('index.php?action=toggle_status', true);
                            } else {
                                checkbox.prop('disabled', false);
                                alert('Network error occurred while updating status.');
                                checkbox.prop('checked', !isActive); // Revert
                            }
                        }
                    });
                }

                sendToggle('../../api/mic-test/toggle-status.php', false);
            });
        });
    </script>
</body>
</html>
