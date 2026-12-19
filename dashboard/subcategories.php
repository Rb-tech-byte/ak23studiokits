<?php
require_once __DIR__ . '/../api/config.php';

/**
 * Automatically determines an icon based on category name
 */
if (!function_exists('getAutoIcon')) {
    function getAutoIcon($name) {
        $str = strtolower($name);
        if (strpos($str, 'mic') !== false) return 'bx bx-microphone';
        if (strpos($str, 'speaker') !== false || strpos($str, 'spika') !== false || strpos($str, 'monitor') !== false) return 'bx bx-speaker';
        if (strpos($str, 'headphone') !== false) return 'bx bx-headphones';
        if (strpos($str, 'interface') !== false || strpos($str, 'usb') !== false) return 'bx bx-usb';
        if (strpos($str, 'instrument') !== false || strpos($str, 'vyombo') !== false || strpos($str, 'guitar') !== false) return 'bx bx-music';
        if (strpos($str, 'controller') !== false || strpos($str, 'midi') !== false || strpos($str, 'music') !== false) return 'bx bx-category-alt';
        if (strpos($str, 'acoustic') !== false || strpos($str, 'matibabu') !== false || strpos($str, 'sauti') !== false) return 'bx bx-volume-full';
        if (strpos($str, 'furniture') !== false || strpos($str, 'samani') !== false || strpos($str, 'desk') !== false) return 'bx bx-closet';
        if (strpos($str, 'cable') !== false || strpos($str, 'nyaya') !== false || strpos($str, 'accessor') !== false) return 'bx bx-plug';
        
        return 'bx bx-package';
    }
}

$parentCategories = $pdo->query("SELECT id, name FROM categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

$message = '';
$messageType = '';

// CREATE Subcategory
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create') {
    try {
        $stmt = $pdo->prepare("INSERT INTO subcategories (id, category_id, name, slug, description) VALUES (?, ?, ?, ?, ?)");
        $subcategoryId = 'sub' . str_pad(rand(1, 9999999), 7, '0', STR_PAD_LEFT);
        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $_POST['name'])));
        $slugBase = $slug;
        $slugCount = 1;
        while (true) {
            $slugCheck = $pdo->prepare("SELECT COUNT(*) FROM subcategories WHERE slug = ?");
            $slugCheck->execute([$slug]);
            if ($slugCheck->fetchColumn() == 0) break;
            $slug = $slugBase . '-' . $slugCount++;
        }
        $stmt->execute([$subcategoryId, $_POST['parent_category_id'], $_POST['name'], $slug, $_POST['description'] ?? '']);
        $message = 'Subcategory created successfully!';
        $messageType = 'success';
    } catch (PDOException $e) {
        $message = 'Error creating subcategory: ' . $e->getMessage();
        $messageType = 'error';
    }
}

// UPDATE Subcategory
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update') {
    try {
        $newName = $_POST['name'];
        $newSlug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $newName)));
        $slugBase = $newSlug;
        $slugCount = 1;
        while (true) {
            $slugCheck = $pdo->prepare("SELECT COUNT(*) FROM subcategories WHERE slug = ? AND id != ?");
            $slugCheck->execute([$newSlug, $_POST['subcategory_id']]);
            if ($slugCheck->fetchColumn() == 0) break;
            $newSlug = $slugBase . '-' . $slugCount++;
        }
        $stmt = $pdo->prepare("UPDATE subcategories SET category_id = ?, name = ?, slug = ?, description = ? WHERE id = ?");
        $stmt->execute([$_POST['parent_category_id'], $newName, $newSlug, $_POST['description'] ?? '', $_POST['subcategory_id']]);
        $message = 'Subcategory updated successfully!';
        $messageType = 'success';
    } catch (PDOException $e) {
        $message = 'Error updating subcategory: ' . $e->getMessage();
        $messageType = 'error';
    }
}

// DELETE Subcategory
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $subId = $_POST['subcategory_id'];
    $forceDelete = isset($_POST['force_delete']) && $_POST['force_delete'] === '1';
    try {
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM product_subcategories WHERE subcategory_id = ?");
        $countStmt->execute([$subId]);
        $productCount = (int)$countStmt->fetchColumn();
        if ($productCount > 0 && !$forceDelete) {
            $nameStmt = $pdo->prepare("SELECT name FROM subcategories WHERE id = ?");
            $nameStmt->execute([$subId]);
            $subName = $nameStmt->fetchColumn();
            $message = "Cannot delete \"$subName\": it has $productCount product(s) assigned to it.";
            $messageType = 'error';
            $pendingDeleteId = $subId;
            $pendingDeleteCount = $productCount;
        } else {
            $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
            $stmt = $pdo->prepare("DELETE FROM subcategories WHERE id = ?");
            $stmt->execute([$subId]);
            $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
            $message = 'Subcategory deleted successfully!';
            $messageType = 'success';
        }
    } catch (PDOException $e) {
        $message = 'Error deleting subcategory: ' . $e->getMessage();
        $messageType = 'error';
    }
}

$subcategoriesPerPage = 5;
$currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($currentPage - 1) * $subcategoriesPerPage;
$search = $_GET['search'] ?? '';
$where = [];
$params = [];
if ($search) {
    $where[] = "(s.name LIKE ? OR s.description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
$whereClause = !empty($where) ? " WHERE " . implode(" AND ", $where) : "";

// Build base URL for pagination
$queryParams = $_GET;
unset($queryParams['page']);
unset($queryParams['ajax']);
$paginationBaseUrl = "subcategories.php?" . http_build_query($queryParams);
if (!empty($queryParams)) $paginationBaseUrl .= "&";

if (isset($_GET['action']) && $_GET['action'] === 'export_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="subcategories_export_' . date('Y-m-d_His') . '.csv"');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($output, ['ID', 'Subcategory Name', 'Parent Category', 'Slug', 'Created At']);
    $stmt = $pdo->prepare("SELECT s.*, c.name as parent_name FROM subcategories s LEFT JOIN categories c ON s.category_id = c.id $whereClause ORDER BY s.name");
    $stmt->execute($params);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, [$row['id'], $row['name'], $row['parent_name'], $row['slug'], $row['created_at']]);
    }
    fclose($output);
    exit;
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM subcategories s" . $whereClause);
$stmt->execute($params);
$totalSubcategories = $stmt->fetchColumn();
$totalPages = ceil($totalSubcategories / $subcategoriesPerPage);

$stmt = $pdo->prepare("SELECT s.*, c.name as parent_category_name FROM subcategories s LEFT JOIN categories c ON s.category_id = c.id $whereClause ORDER BY s.name LIMIT $subcategoriesPerPage OFFSET $offset");
$stmt->execute($params);
$subcategories = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET['ajax'])) {
    ob_start();
    ?>
    <div class="table-responsive">
        <table class="table" id="subcategoriesTable">
            <thead>
                <tr>
                    <th style="width: 40px;"><input type="checkbox" id="selectAll"></th>
                    <th>Name</th>
                    <th>Parent Category</th>
                    <th>Slug</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($subcategories as $sub): ?>
                    <tr>
                        <td><input type="checkbox" name="selected_subcategories[]" value="<?= $sub['id'] ?>" class="subcategory-select"></td>
                        <td>
                            <div class="sub-name-wrapper">
                                <span class="sub-name"><?= htmlspecialchars($sub['name']) ?></span>
                                <span class="sub-desc"><?= mb_strimwidth(strip_tags($sub['description'] ?? ''), 0, 150, '...') ?></span>
                            </div>
                        </td>
                        <td>
                            <div class="badge-category">
                                <i class='<?= getAutoIcon($sub['parent_category_name'] ?? '') ?>'></i>
                                <span><?= htmlspecialchars($sub['parent_category_name'] ?? 'None') ?></span>
                            </div>
                        </td>
                        <td><code class="slug-pill"><?= htmlspecialchars($sub['slug']) ?></code></td>
                        <td>
                            <div class="action-btns" style="justify-content: flex-end;">
                                <button class="btn-icon edit edit-subcategory-btn" data-sub='<?= htmlspecialchars(json_encode($sub), ENT_QUOTES, "UTF-8") ?>' title="Edit">
                                    <i class="bx bx-edit-alt"></i>
                                </button>
                                <button class="btn-icon delete delete-subcategory-btn" data-id="<?= $sub['id'] ?>" data-name="<?= htmlspecialchars($sub['name']) ?>" title="Delete">
                                    <i class="bx bx-trash-alt"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($subcategories)): ?>
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 3rem; color: var(--text-secondary);">
                            <i class='bx bx-package' style="font-size: 3rem; display: block; margin-bottom: 1rem; opacity: 0.3;"></i>
                            No subcategories found.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="pagination-container">
            <div class="pagination-info">
                Page <?= $currentPage ?> of <?= $totalPages ?> (<?= $totalSubcategories ?> total)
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
    <title><?= APP_NAME ?> Admin | Subcategories</title>

    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include 'includes/theme_script.php'; ?>

    <!-- Quill Rich Text Editor -->
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>

    <style>
        /* Unified Light Theme synchronized with categories.php */
        :root {
            --brand-primary: #FBB034 !important;
            --brand-hover: #E5951F !important;
            --bg-dark: #F8FAFC !important;
            --bg-card: #FFFFFF !important;
            --text-primary: #111827 !important;
            --text-secondary: #64748b !important;
            --border-color: #E5E7EB !important;
        }

        body {
            background-color: var(--bg-dark) !important;
            color: var(--text-primary) !important;
            overflow-x: hidden;
            font-family: 'Inter', sans-serif;
        }

        .main-content {
            background-color: var(--bg-dark) !important;
            margin-left: 280px;
            min-height: 100vh;
            transition: all 0.3s;
        }

        .content-wrapper {
            padding: 2.5rem;
        }

        /* Page Header mirroring categories.php precisely */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-bottom: 2.5rem;
            gap: 2rem;
            flex-wrap: wrap;
        }

        .page-title-section { flex: 1; min-width: 300px; }
        .page-title { font-size: 2.25rem; font-weight: 900; margin: 0 0 0.5rem 0; color: var(--text-primary); letter-spacing: -1.5px; text-transform: uppercase; }
        .page-subtitle { margin: 0; color: var(--text-secondary); font-size: 0.95rem; line-height: 1.5; }

        .page-actions-row { display: flex; gap: 1rem; align-items: center; flex-wrap: wrap; }
        
        .search-box { position: relative; min-width: 320px; }
        .search-box i { position: absolute; left: 1.25rem; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 1.25rem; pointer-events: none; opacity: 0.5; }
        .search-box input { width: 100%; padding: 0.875rem 1rem 0.875rem 3.25rem; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 1rem; color: var(--text-primary); font-size: 0.95rem; transition: all 0.3s; }
        .search-box input:focus { outline: none; border-color: var(--brand-primary); box-shadow: 0 4px 12px rgba(251, 176, 52, 0.1); }

        .btn-primary {
            background: var(--brand-primary) !important;
            color: #000 !important;
            padding: 0.875rem 1.75rem !important;
            border-radius: 1rem !important;
            border: none !important;
            font-weight: 800 !important;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 1px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            box-shadow: 0 10px 20px rgba(251, 176, 52, 0.2) !important;
            transition: all 0.3s;
        }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 10px 25px rgba(251, 176, 52, 0.3) !important; }

        /* Card & Table */
        .card { background: var(--bg-card) !important; border: 1px solid var(--border-color) !important; border-radius: 1.5rem !important; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05) !important; }
        .table thead th { background-color: #F8FAFC !important; color: var(--text-secondary) !important; border-bottom: 1px solid var(--border-color) !important; padding: 1.25rem 1.5rem !important; font-size: 0.75rem !important; text-transform: uppercase !important; letter-spacing: 1px !important; }
        .table td { padding: 1.25rem 1.5rem !important; border-bottom: 1px solid var(--border-color) !important; background-color: #fff !important; vertical-align: middle; color: var(--text-primary) !important; }

        .sub-name { color: var(--text-primary); font-size: 1.1rem; font-weight: 800; display: block; margin-bottom: 0.25rem; }
        .sub-desc { color: var(--text-secondary); font-size: 0.85rem; line-height: 1.5; }
        .badge-category { background: rgba(251, 176, 52, 0.1) !important; color: var(--brand-hover) !important; padding: 0.5rem 1rem; border-radius: 0.75rem; border: 1px solid rgba(251, 176, 52, 0.2); font-size: 0.8rem; font-weight: 700; display: inline-flex; align-items: center; gap: 0.5rem; }
        .slug-pill { font-family: monospace; background: #F1F5F9; padding: 0.3rem 0.6rem; border-radius: 0.5rem; color: var(--text-secondary); border: 1px solid var(--border-color); }

        .btn-icon { width: 38px; height: 38px; border-radius: 0.75rem; background: #F1F5F9; border: 1px solid var(--border-color); color: var(--text-primary); display: inline-flex; align-items: center; justify-content: center; transition: all 0.2s; cursor: pointer; }
        .btn-icon:hover { background: var(--brand-primary); color: #000; border-color: var(--brand-primary); }

        /* Pagination */
        .pagination-container { padding: 1.5rem; display: flex; justify-content: space-between; align-items: center; background: #fff; border-top: 1px solid var(--border-color); }
        .pagination-info { color: var(--text-secondary); font-size: 0.85rem; }
        .page-link { padding: 0.6rem 1.1rem; background: #fff; border: 1px solid var(--border-color); border-radius: 0.75rem; color: var(--text-primary); text-decoration: none; font-weight: 700; transition: all 0.2s; margin-left: 0.5rem; }
        .page-link:hover { border-color: var(--brand-primary); color: var(--brand-primary); }
        .page-link.active { background: var(--brand-primary); color: #000; border-color: var(--brand-primary); }

        /* Modal Structure mirroring categories.php */
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.5); z-index: 10000; backdrop-filter: blur(4px); }
        .modal.active { display: flex; align-items: center; justify-content: center; }
        .modal-content { background: var(--bg-card) !important; border: 1px solid var(--border-color) !important; border-radius: 1.5rem !important; padding: 3rem !important; position: relative; max-width: 600px; width: 90%; max-height: 90vh; overflow-y: auto; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04); }
        
        .close-btn { position: absolute; top: 1.5rem; right: 1.5rem; width: 40px; height: 40px; background: #F1F5F9; border: 1px solid var(--border-color); border-radius: 50%; color: var(--text-primary); display: flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.3s; font-size: 1.5rem; }
        .close-btn:hover { background: #ef4444; color: #fff; transform: rotate(90deg); border-color: #ef4444; }

        .modal-header h2 { font-size: 1.75rem; font-weight: 800; color: var(--text-primary); margin-bottom: 2rem; letter-spacing: -0.5px; text-transform: uppercase; }

        .form-group { margin-bottom: 1.5rem; }
        .form-group label { display: block; margin-bottom: 0.75rem; font-weight: 800; color: var(--text-primary); font-size: 0.75rem; text-transform: uppercase; letter-spacing: 1px; }
        .form-group input, .form-group select { width: 100%; padding: 1rem; background: #fff !important; border: 1px solid var(--border-color) !important; color: var(--text-primary) !important; border-radius: 1rem !important; font-size: 0.95rem; }
        .form-group input:focus, .form-group select:focus { border-color: var(--brand-primary) !important; outline: none; }

        .btn-group { display: flex; gap: 1rem; justify-content: flex-end; margin-top: 2.5rem; }
        .btn-cancel { background: #F1F5F9; color: var(--text-primary); padding: 0.8rem 1.5rem; border-radius: 0.75rem; border: 1px solid var(--border-color); font-weight: 700; cursor: pointer; transition: all 0.2s; }
        .btn-cancel:hover { background: #E2E8F0; }
        .btn-save { background: var(--brand-primary) !important; color: #000 !important; padding: 0.8rem 2rem; border-radius: 0.75rem; border: none; font-weight: 900; text-transform: uppercase; cursor: pointer; box-shadow: 0 10px 20px rgba(251, 176, 52, 0.2); }

        /* Quill Theme (Light Mode) */
        .ql-toolbar.ql-snow { background-color: #F8FAFC !important; border-color: var(--border-color) !important; border-top-left-radius: 12px; border-top-right-radius: 12px; }
        .ql-container.ql-snow { background-color: #fff !important; border-color: var(--border-color) !important; border-bottom-left-radius: 12px; border-bottom-right-radius: 12px; }
        .ql-editor { color: var(--text-primary) !important; min-height: 150px; font-family: 'Inter', sans-serif; font-size: 0.95rem; }
    </style>
</head>

<body>

    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>

        <main class="main-content">
            <?php include 'includes/topbar.php'; ?>

            <div class="content-wrapper">
                <?php if ($message): ?>
                    <div class="alert <?= $messageType ?>" style="margin-bottom: 2rem; padding: 1rem 1.5rem; border-radius: 1rem; background: <?= $messageType === 'success' ? 'rgba(34, 197, 94, 0.1)' : 'rgba(239, 68, 68, 0.1)' ?>; color: <?= $messageType === 'success' ? '#22c55e' : '#ef4444' ?>; border: 1px solid <?= $messageType === 'success' ? '#22c55e' : '#ef4444' ?>; display: flex; align-items: center; gap: 0.75rem;">
                        <i class='bx <?= $messageType === 'success' ? 'bx-check-circle' : 'bx-error-circle' ?>' style="font-size: 1.25rem;"></i>
                        <span style="font-weight: 600;"><?= htmlspecialchars($message) ?></span>
                    </div>
                <?php endif; ?>

                <div class="page-header">
                    <div class="page-title-section">
                        <h1 class="page-title">Subcategories</h1>
                        <p class="page-subtitle">Manage product subcategories and associations</p>
                    </div>
                    <div class="page-actions-row">
                        <div class="search-box">
                            <i class='bx bx-search'></i>
                            <input type="text" id="subcategory-search" placeholder="Search subcategories..." value="<?= htmlspecialchars($search) ?>">
                        </div>
                        <div class="action-buttons">
                            <button class="btn-primary" id="add-subcategory-btn">
                                <i class='bx bx-plus'></i> Add Subcategory
                            </button>
                        </div>
                    </div>
                </div>

                <div class="card" id="table-container">
                    <!-- Table content loaded here via AJAX -->
                    <div class="table-responsive">
                        <table class="table" id="subcategoriesTable">
                            <thead>
                                <tr>
                                    <th style="width: 40px;"><input type="checkbox" id="selectAll"></th>
                                    <th>Name</th>
                                    <th>Parent Category</th>
                                    <th>Slug</th>
                                    <th style="text-align: right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($subcategories as $sub): ?>
                                    <tr>
                                        <td><input type="checkbox" name="selected_subcategories[]" value="<?= $sub['id'] ?>" class="subcategory-select"></td>
                                        <td>
                                            <div class="sub-name-wrapper">
                                                <span class="sub-name"><?= htmlspecialchars($sub['name']) ?></span>
                                                <span class="sub-desc"><?= mb_strimwidth(strip_tags($sub['description'] ?? ''), 0, 150, '...') ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="badge-category">
                                                <i class='<?= getAutoIcon($sub['parent_category_name'] ?? '') ?>'></i>
                                                <span><?= htmlspecialchars($sub['parent_category_name'] ?? 'None') ?></span>
                                            </div>
                                        </td>
                                        <td><code class="slug-pill"><?= htmlspecialchars($sub['slug']) ?></code></td>
                                        <td>
                                            <div class="action-btns" style="justify-content: flex-end;">
                                                <button class="btn-icon edit edit-subcategory-btn" data-sub='<?= htmlspecialchars(json_encode($sub), ENT_QUOTES, "UTF-8") ?>' title="Edit">
                                                    <i class="bx bx-edit-alt"></i>
                                                </button>
                                                <button class="btn-icon delete delete-subcategory-btn" data-id="<?= $sub['id'] ?>" data-name="<?= htmlspecialchars($sub['name']) ?>" title="Delete">
                                                    <i class="bx bx-trash-alt"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($subcategories)): ?>
                                    <tr>
                                        <td colspan="5" style="text-align: center; padding: 3rem; color: var(--text-secondary);">
                                            <i class='bx bx-package' style="font-size: 3rem; display: block; margin-bottom: 1rem; opacity: 0.3;"></i>
                                            No subcategories found.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($totalPages > 1): ?>
                        <div class="pagination-container">
                            <div class="pagination-info">
                                Page <?= $currentPage ?> of <?= $totalPages ?> (<?= $totalSubcategories ?> total)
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
                </div>
            </div>
        </main>
    </div>

    <!-- Create/Edit Modal -->
    <div id="subcategoryModal" class="modal">
        <div class="modal-content">
            <button class="close-btn closeModalBtn"><i class='bx bx-x'></i></button>
            <div class="modal-header">
                <h2 id="modalTitle">Add Subcategory</h2>
            </div>

            <form id="subcategoryForm" method="POST">
                <input type="hidden" name="action" id="formAction" value="create">
                <input type="hidden" name="subcategory_id" id="categoryId">
                <input type="hidden" name="csrf_token" value="<?= CsrfService::getToken() ?>">

                <div class="form-group">
                    <label for="parent_category_id">Parent Category</label>
                    <select id="parent_category_id" name="parent_category_id" required>
                        <option value="">Select Category</option>
                        <?php foreach ($parentCategories as $cat): ?>
                            <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="name">Subcategory Name</label>
                    <input type="text" id="name" name="name" required placeholder="e.g. Studio Monitors">
                </div>

                <div class="form-group">
                    <label>Description</label>
                    <input type="hidden" name="description" id="description">
                    <div id="editor"></div>
                </div>

                <div class="btn-group">
                    <button type="button" class="btn-cancel closeModalBtn">Cancel</button>
                    <button type="submit" class="btn-save">Save Subcategory</button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
        let quill = new Quill('#editor', {
            theme: 'snow',
            modules: {
                toolbar: [
                    [{ 'header': [1, 2, 3, false] }],
                    ['bold', 'italic', 'underline'],
                    [{ 'list': 'ordered' }, { 'list': 'bullet' }],
                    ['link'],
                    ['clean']
                ]
            }
        });

        const tableContainer = document.getElementById('table-container');
        const searchInput = document.getElementById('subcategory-search');
        let searchTimeout;

        async function updateTable(url) {
            tableContainer.style.opacity = '0.5';
            tableContainer.style.pointerEvents = 'none';
            try {
                const response = await fetch(url + (url.includes('?') ? '&' : '?') + 'ajax=1');
                const html = await response.text();
                tableContainer.innerHTML = html;
                bindAjaxPagination();
                window.history.pushState({}, '', url);
            } catch (error) {
                console.error('Search error:', error);
            } finally {
                tableContainer.style.opacity = '1';
                tableContainer.style.pointerEvents = 'auto';
            }
        }

        function bindAjaxPagination() {
            document.querySelectorAll('.ajax-page').forEach(link => {
                link.addEventListener('click', (e) => {
                    e.preventDefault();
                    updateTable(link.getAttribute('href'));
                });
            });
        }

        if (searchInput) {
            searchInput.addEventListener('input', (e) => {
                clearTimeout(searchTimeout);
                const query = e.target.value;
                searchTimeout = setTimeout(() => {
                    updateTable(`subcategories.php?search=${encodeURIComponent(query)}`);
                }, 300);
            });
        }

        // Global Delegation for dynamic elements
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('closeModalBtn') || e.target.closest('.closeModalBtn')) closeModal();
            if (e.target === document.getElementById('subcategoryModal')) closeModal();

            const editBtn = e.target.closest('.edit-subcategory-btn');
            if (editBtn) openEditModal(JSON.parse(editBtn.getAttribute('data-sub')));

            const delBtn = e.target.closest('.delete-subcategory-btn');
            if (delBtn) deleteSubcategory(delBtn.dataset.id, delBtn.dataset.name);
        });

        document.getElementById('add-subcategory-btn')?.addEventListener('click', openCreateModal);

        function openCreateModal() {
            document.getElementById('modalTitle').textContent = 'Add Subcategory';
            document.getElementById('formAction').value = 'create';
            document.getElementById('subcategoryForm').reset();
            document.getElementById('categoryId').value = '';
            quill.setContents([]);
            document.getElementById('subcategoryModal').classList.add('active');
        }

        function openEditModal(sub) {
            document.getElementById('modalTitle').textContent = 'Edit Subcategory';
            document.getElementById('formAction').value = 'update';
            document.getElementById('categoryId').value = sub.id;
            document.getElementById('parent_category_id').value = sub.category_id;
            document.getElementById('name').value = sub.name;
            if (sub.description) quill.root.innerHTML = sub.description;
            else quill.setContents([]);
            document.getElementById('subcategoryModal').classList.add('active');
        }

        function closeModal() {
            document.getElementById('subcategoryModal').classList.remove('active');
        }

        function deleteSubcategory(id, name) {
            if (confirm(`Are you sure you want to delete subcategory "${name}"?`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="subcategory_id" value="${id}">
                    <input type="hidden" name="csrf_token" value="<?= CsrfService::getToken() ?>">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        document.getElementById('subcategoryForm').addEventListener('submit', function () {
            document.getElementById('description').value = quill.root.innerHTML;
        });

        bindAjaxPagination();
    </script>
</body>
</html>
