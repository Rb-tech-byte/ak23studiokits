<?php
require_once __DIR__ . '/../api/config.php';



/**
 * Automatically determines an icon based on category name
 */
if (!function_exists('getAutoIcon')) {
    function getAutoIcon($name, $currentIcon = null) {
        if ($currentIcon && !empty($currentIcon) && $currentIcon !== 'bx bx-category' && $currentIcon !== 'bx bx-category-alt' && $currentIcon !== 'bx bx-category-alt-2') {
            return $currentIcon;
        }
        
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

// Handle form submissions
$message = '';
$messageType = '';

// Detect actual icon column name (handle icon vs icon_name)
$iconColumn = 'icon';
try {
    $colCheck = $pdo->query("SHOW COLUMNS FROM categories LIKE 'icon_name'");
    if ($colCheck->rowCount() > 0) {
        $iconColumn = 'icon_name';
    }
} catch (Exception $e) {
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!CsrfService::validate($_POST['csrf_token'] ?? '')) {
        $message = "Security validation failed. Please refresh and try again.";
        $messageType = "error";
    } else {

        // CREATE Category
        if ($_POST['action'] === 'create') {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO categories (
                        id, name, slug, description, `$iconColumn`, is_active, display_order
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?
                    )
                ");

                $categoryId = 'cat' . str_pad(rand(1, 9999999), 7, '0', STR_PAD_LEFT);
                $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $_POST['name'])));
                // Ensure unique slug
                $slugBase = $slug;
                $slugCount = 1;
                while (true) {
                    $slugCheck = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE slug = ?");
                    $slugCheck->execute([$slug]);
                    if ($slugCheck->fetchColumn() == 0)
                        break;
                    $slug = $slugBase . '-' . $slugCount++;
                }

                $stmt->execute([
                    $categoryId,
                    $_POST['name'],
                    $slug,
                    $_POST['description'] ?? '',
                    $_POST['icon'] ?? 'bx bx-category',
                    isset($_POST['is_active']) ? 1 : 0,
                    (int) ($_POST['display_order'] ?? 0)
                ]);

                $message = 'Category created successfully!';
                $messageType = 'success';
            } catch (PDOException $e) {
                $message = 'Error creating category: ' . $e->getMessage();
                $messageType = 'error';
            }
        }

        // UPDATE Category
        if ($_POST['action'] === 'update') {
            try {
                $newName = $_POST['name'];
                $newSlug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $newName)));
                // Ensure unique slug (excluding current category)
                $slugBase = $newSlug;
                $slugCount = 1;
                while (true) {
                    $slugCheck = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE slug = ? AND id != ?");
                    $slugCheck->execute([$newSlug, $_POST['category_id']]);
                    if ($slugCheck->fetchColumn() == 0)
                        break;
                    $newSlug = $slugBase . '-' . $slugCount++;
                }

                $stmt = $pdo->prepare("
                    UPDATE categories SET
                        name = ?,
                        slug = ?,
                        description = ?,
                        `$iconColumn` = ?,
                        is_active = ?,
                        display_order = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $newName,
                    $newSlug,
                    $_POST['description'] ?? '',
                    $_POST['icon'] ?? 'bx bx-category',
                    isset($_POST['is_active']) ? 1 : 0,
                    (int) ($_POST['display_order'] ?? 0),
                    $_POST['category_id']
                ]);

                $message = 'Category updated successfully!';
                $messageType = 'success';
            } catch (PDOException $e) {
                $message = 'Error updating category: ' . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
}

// DELETE Category
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $catId = $_POST['category_id'];
    $forceDelete = isset($_POST['force_delete']) && $_POST['force_delete'] === '1';

    try {
        // Count products in this category
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
        $countStmt->execute([$catId]);
        $productCount = (int) $countStmt->fetchColumn();

        if ($productCount > 0 && !$forceDelete) {
            // Show confirmation warning - don't delete yet
            $catNameStmt = $pdo->prepare("SELECT name FROM categories WHERE id = ?");
            $catNameStmt->execute([$catId]);
            $catName = $catNameStmt->fetchColumn();
            $message = "Cannot delete \"$catName\": it has $productCount product(s) assigned to it. Use the Force Delete button below to delete the category AND all its products, or reassign products first.";
            $messageType = 'error';
            $pendingDeleteId = $catId;
            $pendingDeleteCount = $productCount;
        } else {
            // Force delete: disable FK checks temporarily, delete related products first, then category
            $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
            try {
                // Delete dependent records for products in this category
                $prodIds = $pdo->prepare("SELECT id FROM products WHERE category_id = ?");
                $prodIds->execute([$catId]);
                $productIds = $prodIds->fetchAll(PDO::FETCH_COLUMN);

                if (!empty($productIds)) {
                    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
                    // Remove cart items, favorites, product_views, product_tags, product_features for these products
                    foreach (['cart_items', 'favorites', 'product_views', 'product_tags', 'product_features'] as $relTable) {
                        try {
                            $pdo->prepare("DELETE FROM `$relTable` WHERE product_id IN ($placeholders)")->execute($productIds);
                        } catch (Exception $ex) {/* table may not exist */
                        }
                    }
                    // Delete the products themselves
                    $pdo->prepare("DELETE FROM products WHERE id IN ($placeholders)")->execute($productIds);
                }

                // Now delete the category
                $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
                $stmt->execute([$catId]);

                $message = 'Category' . ($productCount > 0 ? " and $productCount product(s)" : '') . ' deleted successfully!';
                $messageType = 'success';
            } finally {
                $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
            }
        }
    } catch (PDOException $e) {
        $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
        $message = 'Error deleting category: ' . $e->getMessage();
        $messageType = 'error';
    }
}

// Pagination settings
$categoriesPerPage = 5;
$currentPage = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$offset = ($currentPage - 1) * $categoriesPerPage;

// Filters
$search = $_GET['search'] ?? '';
$where = [];
$params = [];

if ($search) {
    $where[] = "(name LIKE ? OR description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$whereClause = !empty($where) ? " WHERE " . implode(" AND ", $where) : "";

// Build base URL for pagination
$queryParams = $_GET;
unset($queryParams['page']);
unset($queryParams['ajax']);
$paginationBaseUrl = "categories.php?" . http_build_query($queryParams);
if (!empty($queryParams)) $paginationBaseUrl .= "&";

// --- CSV EXPORT LOGIC ---
if (isset($_GET['action']) && $_GET['action'] === 'export_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="categories_export_' . date('Y-m-d_His') . '.csv"');
    
    $output = fopen('php://output', 'w');
    // UTF-8 BOM for Excel
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    fputcsv($output, ['ID', 'Category Name', 'Slug', 'Icon Class', 'Display Order', 'Status', 'Created At']);
    
    $stmt = $pdo->prepare("SELECT id, name, slug, `$iconColumn`, display_order, is_active, created_at FROM categories $whereClause ORDER BY display_order, name");
    $stmt->execute($params);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $cleanRow = [
            $row['id'],
            $row['name'],
            $row['slug'],
            $row[$iconColumn],
            $row['display_order'],
            $row['is_active'] ? 'Active' : 'Inactive',
            $row['created_at']
        ];
        fputcsv($output, $cleanRow);
    }
    fclose($output);
    exit;
}

// Fetch Categories with pagination
try {
    // Get total count
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM categories" . $whereClause);
    $stmt->execute($params);
    $totalCategories = $stmt->fetchColumn();
    $totalPages = ceil($totalCategories / $categoriesPerPage);

    // Get paginated categories
    $stmt = $pdo->prepare("
        SELECT * FROM categories 
        $whereClause
        ORDER BY display_order, name
        LIMIT $categoriesPerPage OFFSET $offset
    ");
    $stmt->execute($params);
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Error: " . $e->getMessage());
}

// Handle Bulk Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action'])) {
    $action = $_POST['bulk_action'];
    $ids = $_POST['selected_categories'] ?? [];
    
    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        if ($action === 'delete') {
            $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
            try {
                // Delete dependent records for products in these categories
                $prodIds = $pdo->prepare("SELECT id FROM products WHERE category_id IN ($placeholders)");
                $prodIds->execute($ids);
                $productIds = $prodIds->fetchAll(PDO::FETCH_COLUMN);

                if (!empty($productIds)) {
                    $prodPlaceholders = implode(',', array_fill(0, count($productIds), '?'));
                    foreach (['cart_items', 'favorites', 'product_views', 'product_tags', 'product_features'] as $relTable) {
                        try {
                            $pdo->prepare("DELETE FROM `$relTable` WHERE product_id IN ($prodPlaceholders)")->execute($productIds);
                        } catch (Exception $ex) {/* table may not exist */}
                    }
                    $pdo->prepare("DELETE FROM products WHERE id IN ($prodPlaceholders)")->execute($productIds);
                }

                $stmt = $pdo->prepare("DELETE FROM categories WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                $message = count($ids) . " categories and their products deleted.";
            } finally {
                $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
            }
        } else if ($action === 'activate') {
            $stmt = $pdo->prepare("UPDATE categories SET is_active = 1 WHERE id IN ($placeholders)");
            $stmt->execute($ids);
            $message = count($ids) . " categories activated.";
        } else if ($action === 'deactivate') {
            $stmt = $pdo->prepare("UPDATE categories SET is_active = 0 WHERE id IN ($placeholders)");
            $stmt->execute($ids);
            $message = count($ids) . " categories deactivated.";
        }
        $messageType = 'success';
        
        // Refresh list
        header("Location: " . $_SERVER['PHP_SELF'] . "?" . http_build_query($_GET));
        exit;
    }
}
?>
<form method="POST" id="bulkForm" action="categories.php">
    <?php CsrfService::insertField(); ?>
    <input type="hidden" name="bulk_action" id="bulkActionInput">
</form>
<?php
if (isset($_GET['ajax'])) {
    ob_start();
    ?>
    <div class="table-responsive">
        <table class="table" id="categoriesTable">
            <thead>
                <tr>
                    <th style="width: 40px;"><input type="checkbox" id="selectAll" class="cat-checkbox"></th>
                    <th>Icon</th>
                    <th>Name</th>
                    <th>Slug</th>
                    <th>Order</th>
                    <th>Status</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categories as $category): ?>
                    <tr>
                        <td>
                            <input type="checkbox" name="selected_categories[]" value="<?= $category['id'] ?>" form="bulkForm" class="cat-checkbox category-select">
                        </td>
                        <td>
                            <div class="category-icon">
                                <?php $iconVal = getAutoIcon($category['name'], $category[$iconColumn] ?? ''); ?>
                                <i class='<?= htmlspecialchars($iconVal) ?>'></i>
                            </div>
                        </td>
                        <td>
                            <strong style="color: var(--text-primary); font-size: 1rem;"><?= htmlspecialchars($category['name']) ?></strong><br>
                            <span style="font-size: 0.75rem; color: var(--text-secondary); line-height: 1.5;">
                                <?= substr(strip_tags($category['description'] ?? ''), 0, 70) ?>...
                            </span>
                        </td>
                        <td>
                                            <span class="badge" style="color: var(--brand-primary); border-color: rgba(79, 70, 229, 0.3); background: rgba(251, 176, 52, 0.05);">
                                <?= htmlspecialchars($category['slug']) ?>
                            </span>
                        </td>
                        <td><span style="font-weight: 700; color: var(--text-primary);">#<?= $category['display_order'] ?></span></td>
                        <td>
                            <span class="badge <?= $category['is_active'] ? 'badge-success' : 'badge-warning' ?>">
                                <?= $category['is_active'] ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td>
                            <div class="action-btns" style="justify-content: flex-end;">
                                <button class="btn-icon edit edit-category-btn" data-category='<?= htmlspecialchars(json_encode($category), ENT_QUOTES, "UTF-8") ?>'>
                                    <i class='bx bx-edit'></i>
                                </button>
                                <button class="btn-icon delete delete-category-btn" data-id="<?= $category['id'] ?>" data-name="<?= htmlspecialchars($category['name']) ?>">
                                    <i class='bx bx-trash'></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($categories)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 3rem; color: rgba(255,255,255,0.3);">
                            <i class='bx bx-package' style="font-size: 3rem; display: block; margin-bottom: 1rem;"></i>
                            No categories found matching your criteria.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="pagination-container">
            <div class="pagination-info">
                Page <?= $currentPage ?> of <?= $totalPages ?> (<?= $totalCategories ?> total)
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
    <title><?= APP_NAME ?> Admin | Categories</title>

    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include 'includes/theme_script.php'; ?>

    <!-- Quill Rich Text Editor (GPL Licensed) -->
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>

    <style>
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-bottom: 2.5rem;
            gap: 2rem;
            flex-wrap: wrap;
        }

        .page-title-section {
            flex: 1;
            min-width: 300px;
        }

        .page-title {
            font-size: 2.25rem;
            font-weight: 900;
            margin: 0 0 0.5rem 0;
            color: var(--text-primary);
            letter-spacing: -1px;
        }

        .page-subtitle {
            margin: 0;
            color: var(--text-secondary);
            font-size: 0.95rem;
            line-height: 1.5;
        }

        .page-actions-row {
            display: flex;
            gap: 1rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .search-box {
            position: relative;
            min-width: 300px;
        }

        .search-box i {
            position: absolute;
            left: 1.25rem;
            top: 50%;
            transform: translateY(-50%);
            color: rgba(255, 255, 255, 0.4);
            font-size: 1.25rem;
            pointer-events: none;
        }

        .search-box input {
            width: 100%;
            padding: 0.875rem 1rem 0.875rem 3.25rem;
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 1rem;
            color: var(--text-primary);
            font-size: 0.95rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .search-box input:focus {
            outline: none;
            border-color: var(--brand-primary);
            background: var(--bg-card);
            box-shadow: 0 4px 12px rgba(251, 176, 52, 0.1);
        }

        .action-buttons {
            display: flex;
            gap: 0.75rem;
        }

        .btn-primary {
            background: var(--brand-primary);
            color: var(--text-primary);
            padding: 0.875rem 1.75rem;
            border-radius: 1rem;
            border: none;
            font-weight: 800;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            transition: all 0.3s;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 1px;
            box-shadow: 0 10px 20px rgba(251, 176, 52, 0.2);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.3);
        }

        .category-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: rgba(251, 176, 52, 0.15);
            border: 1px solid rgba(79, 70, 229, 0.3);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.6rem;
            color: var(--brand-primary);
        }

        .category-icon i {
            display: block;
        }

        /* Bulk Actions Row */
        .bulk-actions-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding: 1rem 1.5rem;
            background: rgba(255, 255, 255, 0.02);
            border-radius: 1rem;
            border: 1px solid rgba(255, 255, 255, 0.05);
        }

        .bulk-controls {
            display: flex;
            gap: 1rem;
            align-items: center;
        }

        .bulk-select {
            padding: 0.75rem 1rem;
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 0.75rem;
            color: var(--text-primary);
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            outline: none;
        }

        .bulk-select:focus {
            border-color: var(--brand-primary);
        }

        .cat-checkbox {
            width: 18px;
            height: 18px;
            accent-color: var(--brand-primary);
            cursor: pointer;
        }

        /* Quill Editor Fixes */
        .ql-toolbar.ql-snow {
            background: #f1f5f9;
            border-color: var(--border-color) !important;
            border-top-left-radius: 12px;
            border-top-right-radius: 12px;
            padding: 8px !important;
        }
        .ql-toolbar.ql-snow .ql-stroke {
            stroke: #0f172a !important;
        }
        .ql-toolbar.ql-snow .ql-fill {
            fill: #0f172a !important;
        }
        .ql-toolbar.ql-snow .ql-picker {
            color: #0f172a !important;
        }
        .ql-container.ql-snow {
            background: #ffffff;
            border-color: var(--border-color) !important;
            border-bottom-left-radius: 12px;
            border-bottom-right-radius: 12px;
            min-height: 150px;
        }
        .ql-editor {
            color: var(--text-primary);
            font-size: 0.95rem;
        }
        .ql-editor.ql-blank::before {
            color: var(--text-secondary);
            font-style: normal;
        }

        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.9);
            z-index: 1000;
            overflow-y: auto;
            backdrop-filter: blur(8px);
        }

        .modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
        }

        .modal-content {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 1.5rem;
            padding: 2.5rem;
            max-width: 600px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 40px 100px rgba(0, 0, 0, 0.6);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }

        .modal-header h2 {
            margin: 0;
            color: var(--text-primary);
            font-size: 1.75rem;
            font-weight: 800;
            letter-spacing: -0.5px;
        }

        .close-btn {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--text-primary);
            transition: all 0.3s;
        }

        .close-btn:hover {
            background: #ef4444;
            color: var(--text-primary);
            border-color: #ef4444;
            transform: rotate(90deg);
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.75rem;
            font-weight: 800;
            color: #0f172a;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 1rem;
            border-radius: 1rem;
            border: 1px solid var(--border-color);
            background: #ffffff;
            color: #0f172a;
            font-family: inherit;
            font-size: 0.95rem;
            transition: all 0.3s;
        }

        .form-group input::placeholder {
            color: #64748b;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--brand-primary);
            background: var(--bg-body);
            box-shadow: 0 4px 12px rgba(251, 176, 52, 0.1);
        }

        .form-group textarea {
            min-height: 120px;
            resize: vertical;
        }

        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 1rem;
            background: var(--bg-body);
            padding: 1rem;
            border-radius: 1rem;
            border: 1px solid var(--border-color);
        }

        .checkbox-group label {
            margin-bottom: 0;
            color: var(--text-primary);
            text-transform: none;
            letter-spacing: normal;
        }

        .checkbox-group input[type="checkbox"] {
            width: 20px;
            height: 20px;
            accent-color: var(--brand-primary);
        }

        .btn-group {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            margin-top: 2.5rem;
        }

        .btn-secondary {
            background: rgba(255, 255, 255, 0.05);
            color: var(--text-primary);
            padding: 0.75rem 1.5rem;
            border-radius: 0.75rem;
            border: 1px solid rgba(255, 255, 255, 0.1);
            font-weight: 700;
            cursor: pointer;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 1px;
            transition: all 0.3s;
        }

        .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        .action-btns {
            display: flex;
            gap: 0.5rem;
        }

        .btn-icon {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.05);
            cursor: pointer;
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
        }

        .btn-icon:hover {
            background: rgba(255, 255, 255, 0.1);
            transform: translateY(-2px);
        }

        .btn-icon.edit {
            color: var(--brand-primary);
        }

        .btn-icon.edit:hover {
            background: rgba(251, 176, 52, 0.1);
            border-color: rgba(251, 176, 52, 0.3);
        }

        .btn-icon.delete {
            color: #ef4444;
        }

        .btn-icon.delete:hover {
            background: rgba(239, 68, 68, 0.2);
            border-color: rgba(239, 68, 68, 0.3);
        }

        .alert {
            padding: 1.25rem;
            border-radius: 1rem;
            margin-bottom: 2rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            animation: slideIn 0.4s ease-out;
        }

        @keyframes slideIn {
            from { transform: translateY(-10px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .alert.success {
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.2);
            color: #10b981;
        }

        .alert.error {
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: #ef4444;
        }

        /* Pagination Styles */
        .pagination-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 2rem;
            padding: 1.25rem 1.5rem;
            background: rgba(255, 255, 255, 0.03);
            border-top: 1px solid rgba(255, 255, 255, 0.08);
            border-bottom-left-radius: 1.5rem;
            border-bottom-right-radius: 1.5rem;
        }

        .pagination-info {
            color: rgba(255, 255, 255, 0.4);
            font-size: 0.8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .pagination-pages {
            display: flex;
            gap: 0.5rem;
            align-items: center;
        }

        .page-link {
            display: flex;
            align-items: center;
            justify-content: center;
            min-width: 36px;
            height: 36px;
            padding: 0 0.5rem;
            border-radius: 0.75rem;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: rgba(255, 255, 255, 0.7);
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 800;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .page-link:hover:not(.active):not(.dots) {
            background: rgba(255, 255, 255, 0.1);
            border-color: rgba(255, 255, 255, 0.2);
            color: #fff;
            transform: translateY(-1px);
        }

        .page-link.active {
            background: var(--brand-primary);
            border-color: var(--brand-primary);
            color: #fff;
            box-shadow: 0 4px 12px rgba(0,0,0,0.3);
        }

        .page-link.dots {
            background: none;
            border-color: transparent;
            cursor: default;
            min-width: 24px;
            color: rgba(255, 255, 255, 0.3);
        }

        .page-link.prev-next {
            padding: 0 1rem;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Mobile Adjustments */
        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 1.5rem;
            }
            .page-actions-row {
                width: 100%;
                flex-direction: column;
                align-items: stretch;
            }
            .search-box {
                min-width: 100%;
            }
            .action-buttons {
                justify-content: stretch;
            }
            .action-buttons > * {
                flex: 1;
            }
            .pagination-container {
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }
        }

        /* Quill Editor Styling */
        .ql-container {
            min-height: 180px;
            background: var(--bg-card);
            color: var(--text-primary);
            border-bottom-left-radius: 1rem;
            border-bottom-right-radius: 1rem;
            border-color: rgba(255, 255, 255, 0.1) !important;
        }

        .ql-editor {
            min-height: 180px;
            color: var(--text-primary);
            font-family: inherit;
        }

        .ql-editor.ql-blank::before {
            color: rgba(255, 255, 255, 0.3);
            font-style: normal;
        }

        .ql-toolbar {
            background: rgba(255, 255, 255, 0.03);
            border-top-left-radius: 1rem;
            border-top-right-radius: 1rem;
            border-color: rgba(255, 255, 255, 0.1) !important;
        }

        .ql-toolbar button,
        .ql-toolbar .ql-picker-label {
            color: #ffffff !important;
        }

        .ql-toolbar button:hover,
        .ql-toolbar button.ql-active {
            color: var(--brand-primary) !important;
        }

        .ql-toolbar .ql-stroke {
            stroke: #ffffff !important;
        }

        .ql-toolbar .ql-fill {
            fill: #ffffff !important;
        }

        /* High contrast for badges */
        .badge {
            padding: 0.4rem 0.8rem;
            font-size: 0.7rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-radius: 2rem;
            border: 1px solid currentColor;
        }
        .badge-success { background: rgba(16, 185, 129, 0.1); color: #10b981; }
        .badge-warning { background: rgba(245, 158, 11, 0.1); color: #f59e0b; }
    </style>
</head>

<body>

    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>

        <main class="main-content">
            <?php include 'includes/topbar.php'; ?>

            <div class="content-wrapper">
                <?php if ($message): ?>
                    <div class="alert <?= $messageType ?>">
                        <i class='bx <?= $messageType === 'success' ? 'bx-check-circle' : 'bx-error-circle' ?>'></i>
                        <span><?= htmlspecialchars($message) ?></span>
                        <?php if (!empty($pendingDeleteId)): ?>
                            <div style="margin-left:auto; display:flex; gap:1rem; align-items:center;">
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="category_id" value="<?= htmlspecialchars($pendingDeleteId) ?>">
                                    <input type="hidden" name="force_delete" value="1">
                                    <button type="submit"
                                        style="background:#ef4444;color:white;border:none;padding:0.6rem 1.2rem;border-radius:0.75rem;font-weight:800;cursor:pointer;display:inline-flex;align-items:center;gap:0.4rem;text-transform:uppercase;font-size:0.75rem;letter-spacing:0.5px;"
                                        class="force-delete-btn"
                                        data-confirm-msg="WARNING: This will permanently delete the category AND all <?= $pendingDeleteCount ?> product(s) in it. Are you sure?">
                                        <i class='bx bx-trash'></i> Force Delete
                                    </button>
                                </form>
                                <a href="products.php" style="color:var(--brand-primary);text-decoration:underline;font-size:0.8rem;font-weight:700;">Reassign products &rarr;</a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="page-header">
                    <div class="page-title-section">
                        <h1 class="page-title">Categories</h1>
                        <p class="page-subtitle">Manage product categories and catalog structure</p>
                    </div>
                    <div class="page-actions-row">
                        <div class="search-box">
                            <i class='bx bx-search'></i>
                            <input type="text" id="category-search" placeholder="Search categories..." value="<?= htmlspecialchars($search) ?>">
                        </div>
                        <div class="action-buttons">
                            <a href="?action=export_csv<?= $search ? '&search='.urlencode($search) : '' ?>" class="btn-secondary" title="Export CSV">
                                <i class='bx bx-download'></i> Export
                            </a>
                            <button class="btn-primary" id="add-category-btn">
                                <i class='bx bx-plus'></i> Add Category
                            </button>
                        </div>
                    </div>
                </div>

                <form method="POST" id="bulkForm" style="display: none;"></form>
                <div class="bulk-actions-row">
                    <div class="bulk-controls">
                        <select name="bulk_action" id="bulkAction" class="bulk-select" form="bulkForm">
                            <option value="">Bulk Actions</option>
                            <option value="activate">Set Active</option>
                            <option value="deactivate">Set Inactive</option>
                            <option value="delete">Delete Selected</option>
                        </select>
                        <button type="submit" class="btn-primary" form="bulkForm" style="padding: 0.6rem 1.2rem; font-size: 0.7rem;">Apply</button>
                    </div>
                    <div id="selectionCounter" style="color: rgba(255,255,255,0.4); font-size: 0.85rem; font-weight: 600;">0 selected</div>
                </div>

                <div class="card" id="table-container">
                    <div class="table-responsive">
                        <table class="table" id="categoriesTable">
                            <thead>
                                <tr>
                                    <th style="width: 40px;"><input type="checkbox" id="selectAll" class="cat-checkbox"></th>
                                    <th>Icon</th>
                                    <th>Name</th>
                                    <th>Slug</th>
                                    <th>Order</th>
                                    <th>Status</th>
                                    <th style="text-align: right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($categories as $category): ?>
                                    <tr>
                                        <td>
                                            <input type="checkbox" name="selected_categories[]" value="<?= $category['id'] ?>" form="bulkForm" class="cat-checkbox category-select">
                                        </td>
                                        <td>
                                            <div class="category-icon">
                                                <?php $iconVal = getAutoIcon($category['name'], $category[$iconColumn] ?? ''); ?>
                                                <i class='<?= htmlspecialchars($iconVal) ?>'></i>
                                            </div>
                                        </td>
                                        <td>
                                            <strong style="color: var(--text-primary); font-size: 1rem;"><?= htmlspecialchars($category['name']) ?></strong><br>
                                            <span style="font-size: 0.75rem; color: var(--text-secondary); line-height: 1.5;">
                                                <?= substr(strip_tags($category['description'] ?? ''), 0, 70) ?>...
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge" style="color: var(--brand-primary); border-color: rgba(79, 70, 229, 0.3); background: rgba(251, 176, 52, 0.05);">
                                                <?= htmlspecialchars($category['slug']) ?>
                                            </span>
                                        </td>
                                        <td><span style="font-weight: 700; color: var(--text-primary);">#<?= $category['display_order'] ?></span></td>
                                        <td>
                                            <span class="badge <?= $category['is_active'] ? 'badge-success' : 'badge-warning' ?>">
                                                <?= $category['is_active'] ? 'Active' : 'Inactive' ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="action-btns" style="justify-content: flex-end;">
                                                <button class="btn-icon edit edit-category-btn" data-category='<?= htmlspecialchars(json_encode($category), ENT_QUOTES, "UTF-8") ?>'>
                                                    <i class='bx bx-edit'></i>
                                                </button>
                                                <button class="btn-icon delete delete-category-btn" data-id="<?= $category['id'] ?>" data-name="<?= htmlspecialchars($category['name']) ?>">
                                                    <i class='bx bx-trash'></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($categories)): ?>
                                    <tr>
                                        <td colspan="7" style="text-align: center; padding: 3rem; color: rgba(255,255,255,0.3);">
                                            <i class='bx bx-package' style="font-size: 3rem; display: block; margin-bottom: 1rem;"></i>
                                            No categories found matching your criteria.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination Controls -->
                    <?php if ($totalPages > 1): ?>
                        <div class="pagination-container">
                            <div class="pagination-info">
                                Page <?= $currentPage ?> of <?= $totalPages ?> (<?= $totalCategories ?> total)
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
    <div id="categoryModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTitle">Add Category</h2>
                <button class="close-btn closeModalBtn">&times;</button>
            </div>

            <form id="categoryForm" method="POST">
                <?php CsrfService::insertField(); ?>
                <input type="hidden" name="action" id="formAction" value="create">
                <input type="hidden" name="category_id" id="categoryId">

                <div class="form-group">
                    <label for="name">Category Name *</label>
                    <input type="text" id="name" name="name" required>
                </div>

                <div class="form-group">
                    <label for="icon">Icon (Boxicons class) *</label>
                    <input type="text" id="icon" name="icon" required placeholder="bx bx-music">
                    <small style="color: var(--text-secondary); font-size: 0.8rem;">
                        Visit <a href="https://boxicons.com/" target="_blank"
                            style="color: var(--brand-primary);">boxicons.com</a> to find icons
                    </small>
                </div>

                <div class="form-group">
                    <label for="display_order">Display Order *</label>
                    <input type="number" id="display_order" name="display_order" required value="0" min="0">
                </div>

                <div class="form-group">
                    <label for="description">Description (Rich Text)</label>
                    <div id="editor"></div>
                    <input type="hidden" name="description" id="description">
                </div>

                <div class="form-group">
                    <div class="checkbox-group">
                        <input type="checkbox" id="is_active" name="is_active" checked>
                        <label for="is_active">Active</label>
                    </div>
                </div>

                <div class="btn-group">
                    <button type="button" class="btn-secondary closeModalBtn">Cancel</button>
                    <button type="submit" class="btn-primary">
                        <i class='bx bx-save'></i> Save Category
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
        // Initialize Quill Editor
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

        // --- AJAX TABLE UPDATES ---
        const tableContainer = document.getElementById('table-container');
        const searchInput = document.getElementById('category-search');
        let searchTimeout;

        async function updateTable(url) {
            tableContainer.style.opacity = '0.5';
            tableContainer.style.pointerEvents = 'none';
            
            try {
                const response = await fetch(url + (url.includes('?') ? '&' : '?') + 'ajax=1');
                const html = await response.text();
                tableContainer.innerHTML = html;
                
                // Re-bind pagination links
                bindAjaxPagination();
                
                // Update URL without reload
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
            initBulkActions();
        }

        function initBulkActions() {
            const selectAll = document.getElementById('selectAll');
            const checkboxes = document.querySelectorAll('.category-select');
            const counter = document.getElementById('selectionCounter');

            if (selectAll) {
                selectAll.onchange = () => {
                    checkboxes.forEach(cb => cb.checked = selectAll.checked);
                    updateCounter();
                };
            }

            checkboxes.forEach(cb => {
                cb.onchange = updateCounter;
            });

            function updateCounter() {
                const checked = document.querySelectorAll('.category-select:checked').length;
                if (counter) counter.textContent = `${checked} selected`;
            }
        }

        if (searchInput) {
            searchInput.addEventListener('input', (e) => {
                clearTimeout(searchTimeout);
                const query = e.target.value;
                searchTimeout = setTimeout(() => {
                    updateTable(`categories.php?search=${encodeURIComponent(query)}`);
                }, 300);
            });
        }

        // --- GLOBAL DELEGATION ---
        document.addEventListener('click', function(e) {
            // Close modal
            if (e.target.classList.contains('closeModalBtn') || e.target.classList.contains('close-btn')) {
                closeModal();
            }
            if (e.target === document.getElementById('categoryModal')) {
                closeModal();
            }

            // Edit button
            const editBtn = e.target.closest('.edit-category-btn');
            if (editBtn) {
                openEditModal(JSON.parse(editBtn.getAttribute('data-category')));
            }

            // Delete button
            const delBtn = e.target.closest('.delete-category-btn');
            if (delBtn) {
                deleteCategory(delBtn.dataset.id, delBtn.dataset.name);
            }

            // Force delete confirm
            if (e.target.closest('.force-delete-btn')) {
                const btn = e.target.closest('.force-delete-btn');
                if (!confirm(btn.getAttribute('data-confirm-msg'))) {
                    e.preventDefault();
                }
            }
        });

        // Add Category button
        document.getElementById('add-category-btn')?.addEventListener('click', openCreateModal);

        bindAjaxPagination();

        function openCreateModal() {
            document.getElementById('modalTitle').textContent = 'Add Category';
            document.getElementById('formAction').value = 'create';
            document.getElementById('categoryForm').reset();
            document.getElementById('categoryId').value = '';
            quill.setContents([]);
            document.getElementById('categoryModal').classList.add('active');
        }

        function openEditModal(category) {
            document.getElementById('modalTitle').textContent = 'Edit Category';
            document.getElementById('formAction').value = 'update';
            document.getElementById('categoryId').value = category.id;
            document.getElementById('name').value = category.name;
            const iconVal = category.icon || category.icon_name || 'bx bx-category';
            document.getElementById('icon').value = iconVal;
            document.getElementById('display_order').value = category.display_order;
            document.getElementById('is_active').checked = parseInt(category.is_active) === 1;

            if (category.description) {
                quill.root.innerHTML = category.description;
            } else {
                quill.setContents([]);
            }

            document.getElementById('categoryModal').classList.add('active');
        }

        function closeModal() {
            document.getElementById('categoryModal').classList.remove('active');
        }

        function deleteCategory(id, name) {
            if (confirm(`Are you sure you want to delete "${name}"?`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="category_id" value="${id}">
                    <input type="hidden" name="csrf_token" value="<?= CsrfService::getToken() ?>">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        document.getElementById('categoryForm').addEventListener('submit', function () {
            document.getElementById('description').value = quill.root.innerHTML;
        });

        // --- ICON AUTO-SUGGESTION ---
        const nameInput = document.getElementById('name');
        const iconInput = document.getElementById('icon');
        
        nameInput.addEventListener('input', function() {
            const name = this.value.toLowerCase();
            const currentIcon = iconInput.value;
            
            // Only auto-update if empty or a default icon
            if (currentIcon === '' || currentIcon === 'bx bx-category' || currentIcon === 'bx bx-category-alt' || currentIcon === 'bx bx-category-alt-2') {
                if (name.includes('mic')) iconInput.value = 'bx bx-microphone';
                else if (name.includes('speaker') || name.includes('spika') || name.includes('monitor')) iconInput.value = 'bx bx-speaker';
                else if (name.includes('headphone')) iconInput.value = 'bx bx-headphones';
                else if (name.includes('interface') || name.includes('usb')) iconInput.value = 'bx bx-usb';
                else if (name.includes('instrument') || name.includes('vyombo') || name.includes('guitar')) iconInput.value = 'bx bx-music';
                else if (name.includes('controller') || name.includes('midi') || name.includes('music')) iconInput.value = 'bx bx-category-alt';
                else if (name.includes('acoustic') || name.includes('matibabu') || name.includes('sauti')) iconInput.value = 'bx bx-volume-full';
                else if (name.includes('furniture') || name.includes('samani') || name.includes('desk')) iconInput.value = 'bx bx-closet';
                else if (name.includes('cable') || name.includes('nyaya') || name.includes('accessor')) iconInput.value = 'bx bx-plug';
                else if (name.length > 0) iconInput.value = 'bx bx-package';
            }
        });
    </script>
</body>

</html>
