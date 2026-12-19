<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../api/config.php';

$exchangeRate = (float)EXCHANGE_RATE;
if ($exchangeRate <= 0) {
    $exchangeRate = 1;
}

// Handle form submissions
$message = '';
$messageType = '';

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'created') {
        $message = 'Product created successfully!';
        $messageType = 'success';
    } elseif ($_GET['msg'] === 'updated') {
        $message = 'Product updated successfully!';
        $messageType = 'success';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!CsrfService::validate($_POST['csrf_token'] ?? '')) {
        $message = "Security validation failed. Please refresh and try again.";
        $messageType = "error";
    } else {
        // CREATE Product
        if ($_POST['action'] === 'create') {
            try {
                $productId = 'p' . str_pad(rand(1, 9999999), 7, '0', STR_PAD_LEFT);
                $slug = trim(preg_replace('/-+/', '-', strtolower(preg_replace('/[^A-Za-z0-9-]+/', '-', $_POST['name']))), '-');
                
                // Uniqueness check
                $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM products WHERE slug = ?");
                $stmtCheck->execute([$slug]);
                if ($stmtCheck->fetchColumn() > 0) {
                    $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
                }
                
                $stmt = $pdo->prepare("
                    INSERT INTO products (
                        id, name, slug, banner_text, category_id, subcategory_id,
                        price_usd, price_tzs, description, full_description,
                        image_url, video_url, file_url, is_active, is_featured
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?, ?
                    )
                ");

                $price_tzs = (float) ($_POST['price_tzs'] ?? 0);
                $price_usd = (float) ($_POST['price_usd'] ?? ($price_tzs / $exchangeRate));
                if ($price_tzs <= 0 && $price_usd > 0) $price_tzs = $price_usd * $exchangeRate;

                $finalGallery = [];
                $postUrls = $_POST['gallery_url_array'] ?? [];
                $fileCount = isset($_FILES['gallery_files']['name']) ? count($_FILES['gallery_files']['name']) : 0;
                $urlCount = is_array($postUrls) ? count($postUrls) : 0;
                $maxRows = max($fileCount, $urlCount);
                
                $uploadDir = __DIR__ . '/../uploads/products/';
                for ($i = 0; $i < $maxRows; $i++) {
                    $fileUploaded = false;
                    if (isset($_FILES['gallery_files']['error'][$i]) && $_FILES['gallery_files']['error'][$i] === UPLOAD_ERR_OK) {
                        if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);
                        $filename = time() . '_' . rand(1000,9999) . '_' . preg_replace('/[^a-zA-Z0-9.\-_]/', '', basename($_FILES['gallery_files']['name'][$i]));
                        if (move_uploaded_file($_FILES['gallery_files']['tmp_name'][$i], $uploadDir . $filename)) {
                            $finalGallery[] = '/uploads/products/' . $filename;
                            $fileUploaded = true;
                        }
                    }
                    
                    if (!$fileUploaded && isset($postUrls[$i])) {
                        $u = trim($postUrls[$i]);
                        if ($u) $finalGallery[] = $u;
                    }
                }

                $imageUrl = $_POST['image_url'] ?? '';
                if (!empty($finalGallery)) {
                    $imageUrl = $finalGallery[0];
                }

                $stmt->execute([
                    $productId,
                    $_POST['name'],
                    $slug,
                    $_POST['banner_text'] ?? null,
                    $_POST['category_ids'][0] ?? null,
                    $_POST['subcategory_ids'][0] ?? null,
                    $price_usd,
                    $price_tzs,
                    $_POST['description'],
                    $_POST['full_description'] ?? null,
                    $imageUrl,
                    $_POST['video_url'] ?? null,
                    $_POST['file_url'] ?? null,
                    isset($_POST['is_active']) ? 1 : 0,
                    isset($_POST['is_featured']) ? 1 : 0
                ]);

                // Save multiple categories
                $categoryIds = $_POST['category_ids'] ?? [];
                if (!empty($categoryIds)) {
                    $catPivotStmt = $pdo->prepare("INSERT INTO product_categories (product_id, category_id) VALUES (?, ?)");
                    foreach ($categoryIds as $catId) {
                        $catPivotStmt->execute([$productId, $catId]);
                    }
                }

                // Save multiple subcategories
                $subcategoryIds = $_POST['subcategory_ids'] ?? [];
                if (!empty($subcategoryIds)) {
                    $subPivotStmt = $pdo->prepare("INSERT INTO product_subcategories (product_id, subcategory_id) VALUES (?, ?)");
                    foreach ($subcategoryIds as $subId) {
                        $subPivotStmt->execute([$productId, $subId]);
                    }
                }

                // Save gallery images
                if (!empty($finalGallery)) {
                    $imgStmt = $pdo->prepare("INSERT INTO product_images (id, product_id, image_url, sort_order) VALUES (?, ?, ?, ?)");
                    foreach ($finalGallery as $index => $imgUrl) {
                        $imgId = 'img' . str_pad(rand(1, 99999999), 8, '0', STR_PAD_LEFT);
                        $imgStmt->execute([$imgId, $productId, $imgUrl, $index]);
                    }
                }

                CacheService::clear();
                header("Location: products.php?msg=created");
                exit;
            } catch (PDOException $e) {
                $message = 'Error creating product: ' . $e->getMessage();
                $messageType = 'error';
            }
        }

        // UPDATE Product
        if ($_POST['action'] === 'update') {
            try {
                $stmt = $pdo->prepare("
                    UPDATE products SET
                        name = ?,
                        banner_text = ?,
                        category_id = ?,
                        subcategory_id = ?,
                        price_usd = ?,
                        price_tzs = ?,
                        description = ?,
                        full_description = ?,
                        image_url = ?,
                        video_url = ?,
                        file_url = ?,
                        is_active = ?,
                        is_featured = ?
                    WHERE id = ?
                ");

                $price_tzs = (float) ($_POST['price_tzs'] ?? 0);
                $price_usd = (float) ($_POST['price_usd'] ?? ($price_tzs / $exchangeRate));
                if ($price_tzs <= 0 && $price_usd > 0) $price_tzs = $price_usd * $exchangeRate;

                $finalGallery = [];
                $postUrls = $_POST['gallery_url_array'] ?? [];
                $fileCount = isset($_FILES['gallery_files']['name']) ? count($_FILES['gallery_files']['name']) : 0;
                $urlCount = is_array($postUrls) ? count($postUrls) : 0;
                $maxRows = max($fileCount, $urlCount);
                
                $uploadDir = __DIR__ . '/../uploads/products/';
                for ($i = 0; $i < $maxRows; $i++) {
                    $fileUploaded = false;
                    if (isset($_FILES['gallery_files']['error'][$i]) && $_FILES['gallery_files']['error'][$i] === UPLOAD_ERR_OK) {
                        if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);
                        $filename = time() . '_' . rand(1000,9999) . '_' . preg_replace('/[^a-zA-Z0-9.\-_]/', '', basename($_FILES['gallery_files']['name'][$i]));
                        if (move_uploaded_file($_FILES['gallery_files']['tmp_name'][$i], $uploadDir . $filename)) {
                            $finalGallery[] = '/uploads/products/' . $filename;
                            $fileUploaded = true;
                        }
                    }
                    
                    if (!$fileUploaded && isset($postUrls[$i])) {
                        $u = trim($postUrls[$i]);
                        if ($u) $finalGallery[] = $u;
                    }
                }

                $imageUrl = $_POST['image_url'] ?? '';
                if (!empty($finalGallery)) {
                    $imageUrl = $finalGallery[0];
                }

                $stmt->execute([
                    $_POST['name'],
                    $_POST['banner_text'] ?? null,
                    $_POST['category_ids'][0] ?? null,
                    $_POST['subcategory_ids'][0] ?? null,
                    $price_usd,
                    $price_tzs,
                    $_POST['description'],
                    $_POST['full_description'] ?? null,
                    $imageUrl,
                    $_POST['video_url'] ?? null,
                    $_POST['file_url'] ?? null,
                    isset($_POST['is_active']) ? 1 : 0,
                    isset($_POST['is_featured']) ? 1 : 0,
                    $_POST['product_id']
                ]);

                // Update categories pivot
                $pdo->prepare("DELETE FROM product_categories WHERE product_id = ?")->execute([$_POST['product_id']]);
                $categoryIds = $_POST['category_ids'] ?? [];
                if (!empty($categoryIds)) {
                    $catPivotStmt = $pdo->prepare("INSERT INTO product_categories (product_id, category_id) VALUES (?, ?)");
                    foreach ($categoryIds as $catId) {
                        $catPivotStmt->execute([$_POST['product_id'], $catId]);
                    }
                }

                // Update subcategories pivot
                $pdo->prepare("DELETE FROM product_subcategories WHERE product_id = ?")->execute([$_POST['product_id']]);
                $subcategoryIds = $_POST['subcategory_ids'] ?? [];
                if (!empty($subcategoryIds)) {
                    $subPivotStmt = $pdo->prepare("INSERT INTO product_subcategories (product_id, subcategory_id) VALUES (?, ?)");
                    foreach ($subcategoryIds as $subId) {
                        $subPivotStmt->execute([$_POST['product_id'], $subId]);
                    }
                }

                // Update gallery images - delete old and insert new
                $pdo->prepare("DELETE FROM product_images WHERE product_id = ?")->execute([$_POST['product_id']]);
                
                if (!empty($finalGallery)) {
                    $imgStmt = $pdo->prepare("INSERT INTO product_images (id, product_id, image_url, sort_order) VALUES (?, ?, ?, ?)");
                    foreach ($finalGallery as $index => $imgUrl) {
                        $imgId = 'img' . str_pad(rand(1, 99999999), 8, '0', STR_PAD_LEFT);
                        $imgStmt->execute([$imgId, $_POST['product_id'], $imgUrl, $index]);
                    }
                }

                CacheService::clear();
                header("Location: products.php?msg=updated");
                exit;
            } catch (PDOException $e) {
                $message = 'Error updating product: ' . $e->getMessage();
                $messageType = 'error';
            }
        }

        // DELETE Product
        if ($_POST['action'] === 'delete') {
            $productId = $_POST['product_id'];
            $forceDelete = isset($_POST['force_delete']) && $_POST['force_delete'] === '1';

            try {
                // Check if product has order history (order_items)
                $orderCheck = $pdo->prepare("SELECT COUNT(*) FROM order_items WHERE product_id = ?");
                $orderCheck->execute([$productId]);
                $orderCount = (int) $orderCheck->fetchColumn();

                if ($orderCount > 0 && !$forceDelete) {
                    $stmt = $pdo->prepare("UPDATE products SET is_active = 0 WHERE id = ?");
                    $stmt->execute([$productId]);
                    $message = "Product has $orderCount order record(s). It has been deactivated instead of deleted.";
                    $messageType = 'error';
                    CacheService::clear();
                } else {
                    $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
                    try {
                        foreach (['cart_items', 'favorites', 'product_views', 'product_tags', 'product_features', 'order_items', 'user_library', 'reviews', 'product_categories', 'product_subcategories', 'product_images'] as $relTable) {
                            try {
                                $pdo->prepare("DELETE FROM `$relTable` WHERE product_id = ?")->execute([$productId]);
                            } catch (Exception $ex) {}
                        }
                        $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
                        $stmt->execute([$productId]);
                        $message = 'Product deleted successfully!';
                        $messageType = 'success';
                        CacheService::clear();
                    } finally {
                        $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
                    }
                }
            } catch (PDOException $e) {
                $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
                $message = 'Error deleting product: ' . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
}

// Handle Bulk Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action'])) {
    if (!CsrfService::validate($_POST['csrf_token'] ?? '')) {
        $message = "Security validation failed. Please refresh and try again.";
        $messageType = "error";
    } else {
        $action = $_POST['bulk_action'];
        $ids = $_POST['selected_products'] ?? [];
        
        if ($action === 'reset_empty') {
            $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
            try {
                foreach (['cart_items', 'favorites', 'product_views', 'product_tags', 'product_features', 'order_items', 'user_library', 'reviews', 'product_categories', 'product_subcategories', 'product_images'] as $relTable) {
                    try {
                        $pdo->exec("DELETE FROM `$relTable`");
                    } catch (Exception $ex) {}
                }
                $pdo->exec("DELETE FROM products");
                $message = "All products have been deleted and the catalog reset to empty.";
                $messageType = 'success';
                CacheService::clear();
            } catch (PDOException $e) {
                $message = 'Error resetting catalog: ' . $e->getMessage();
                $messageType = 'error';
            } finally {
                $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
            }
        } else if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            if ($action === 'delete') {
                $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
                try {
                    foreach (['cart_items', 'favorites', 'product_views', 'product_tags', 'product_features', 'order_items', 'user_library', 'reviews', 'product_categories', 'product_subcategories', 'product_images'] as $relTable) {
                        try {
                            $pdo->prepare("DELETE FROM `$relTable` WHERE product_id IN ($placeholders)")->execute($ids);
                        } catch (Exception $ex) {}
                    }
                    $stmt = $pdo->prepare("DELETE FROM products WHERE id IN ($placeholders)");
                    $stmt->execute($ids);
                    $message = count($ids) . " products deleted.";
                    $messageType = 'success';
                    CacheService::clear();
                } catch (PDOException $e) {
                    $message = 'Error deleting products: ' . $e->getMessage();
                    $messageType = 'error';
                } finally {
                    $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
                }
            } else if ($action === 'activate') {
                $stmt = $pdo->prepare("UPDATE products SET is_active = 1 WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                $message = count($ids) . " products activated.";
                $messageType = 'success';
                CacheService::clear();
            } else if ($action === 'deactivate') {
                $stmt = $pdo->prepare("UPDATE products SET is_active = 0 WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                $message = count($ids) . " products deactivated.";
                $messageType = 'success';
                CacheService::clear();
            }
        }
        
        if (!isset($_GET['ajax'])) {
            header("Location: " . $_SERVER['PHP_SELF'] . "?" . http_build_query($_GET));
            exit;
        }
    }
}

// Fetch categories and subcategories
$categories = $pdo->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$subcategories = $pdo->query("SELECT id, name, category_id FROM subcategories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

// Pagination and Filters
$productsPerPage = 10;
$currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($currentPage - 1) * $productsPerPage;

$search = $_GET['search'] ?? '';
$category_id = $_GET['category_id'] ?? '';
$status = $_GET['status'] ?? '';

$where = [];
$params = [];

if ($search) {
    $where[] = "(p.name LIKE ? OR p.description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($category_id) {
    $where[] = "EXISTS (SELECT 1 FROM product_categories pc WHERE pc.product_id = p.id AND pc.category_id = ?)";
    $params[] = $category_id;
}
if ($status !== '') {
    $where[] = "p.is_active = ?";
    $params[] = $status;
}

$whereClause = !empty($where) ? " WHERE " . implode(" AND ", $where) : "";

// Fetch Products
try {
    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM products p" . $whereClause);
    $stmtCount->execute($params);
    $totalProducts = (int)$stmtCount->fetchColumn();
    $totalPages = ceil($totalProducts / $productsPerPage);

    $stmt = $pdo->prepare("
        SELECT 
            p.*, 
            GROUP_CONCAT(DISTINCT c.name ORDER BY c.name SEPARATOR ', ') as category_names,
            GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ', ') as subcategory_names,
            (SELECT GROUP_CONCAT(category_id) FROM product_categories WHERE product_id = p.id) as category_ids_csv,
            (SELECT GROUP_CONCAT(subcategory_id) FROM product_subcategories WHERE product_id = p.id) as subcategory_ids_csv
        FROM products p 
        LEFT JOIN product_categories pc ON p.id = pc.product_id
        LEFT JOIN categories c ON pc.category_id = c.id 
        LEFT JOIN product_subcategories ps ON p.id = ps.product_id
        LEFT JOIN subcategories s ON ps.subcategory_id = s.id
        $whereClause
        GROUP BY p.id
        ORDER BY p.created_at DESC
        LIMIT $productsPerPage OFFSET $offset
    ");
    $stmt->execute($params);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Attach gallery images
    if (!empty($products)) {
        $pIds = array_column($products, 'id');
        $placeholders = implode(',', array_fill(0, count($pIds), '?'));
        $imgStmt = $pdo->prepare("SELECT product_id, image_url FROM product_images WHERE product_id IN ($placeholders) ORDER BY sort_order ASC");
        $imgStmt->execute($pIds);
        $allImages = $imgStmt->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);
        foreach ($products as &$p) {
            $p['gallery'] = $allImages[$p['id']] ?? [];
        }
    }
} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

// Build base URL for pagination
$queryParams = $_GET;
unset($queryParams['page'], $queryParams['ajax']);
$paginationBaseUrl = "products.php?" . http_build_query($queryParams) . (empty($queryParams) ? "" : "&");

// AJAX Handler
if (isset($_GET['ajax']) || isset($isInitial)) {
    if (isset($isInitial)) {
        unset($isInitial); // Prevent recursion
        $renderingInitial = true;
    }

    ?>
    <form id="bulkActionForm" method="POST" action="products.php">
        <?php CsrfService::insertField(); ?>
        <input type="hidden" name="bulk_action" id="bulkActionInput" value="">
        <div class="table-responsive">
            <table class="table" id="productsTable">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="selectAll"></th>
                        <th>Asset Detail</th>
                        <th>Classification</th>
                        <th>Pricing</th>
                        <th>Performance</th>
                        <th>Status</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $product): ?>
                        <tr>
                            <td><input type="checkbox" name="selected_products[]" value="<?= $product['id'] ?>" class="product-checkbox"></td>
                            <td>
                                <div style="display: flex; align-items: center; gap: 1rem;">
                                    <div class="product-preview-wrapper">
                                        <img src="<?= formatImageUrl($product['image_url']) ?>" alt="">
                                    </div>
                                    <div>
                                        <span class="product-name-title edit-product-btn" data-product='<?= htmlspecialchars(json_encode($product), ENT_QUOTES, 'UTF-8') ?>'>
                                            <?= htmlspecialchars($product['name']) ?>
                                        </span>
                                        <div style="font-size: 0.65rem; color: var(--text-secondary); font-weight: 800; text-transform: uppercase;">ID: <?= substr($product['id'], 0, 8) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge badge-neutral"><?= htmlspecialchars($product['category_names'] ?: 'Uncategorized') ?></span>
                            </td>
                            <td>
                                <div style="font-weight: 900; color: #fff;">USD <?= number_format($product['price_usd'], 2) ?></div>
                                <div style="font-size: 0.6rem; color: var(--text-secondary); font-weight: 800;">TSH <?= number_format($product['price_tzs'], 0) ?></div>
                            </td>
                            <td>
                                <div style="display: flex; align-items: center; gap: 4px; color: #f59e0b; font-weight: 900; font-size: 0.85rem;">
                                    <i class='bx bxs-star'></i> <?= number_format($product['rating_average'], 1) ?>
                                </div>
                                <div style="font-size: 0.65rem; color: var(--text-secondary); font-weight: 800;"><?= $product['sales_count'] ?> SOLD</div>
                            </td>
                            <td>
                                <span class="badge <?= $product['is_active'] ? 'badge-success' : 'badge-neutral' ?>">
                                    <?= $product['is_active'] ? 'ACTIVE' : 'INACTIVE' ?>
                                </span>
                            </td>
                            <td>
                                <div class="action-btns">
                                    <button type="button" class="btn-action edit-product-btn" data-product='<?= htmlspecialchars(json_encode($product), ENT_QUOTES, 'UTF-8') ?>'>
                                        <i class='bx bx-edit-alt'></i>
                                    </button>
                                    <form method="POST" style="display:inline;" class="confirm-delete">
                                        <?php CsrfService::insertField(); ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                                        <button type="submit" class="btn-action delete"><i class='bx bx-trash'></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($products)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 5rem; color: var(--text-secondary);">
                                <i class='bx bx-package' style="font-size: 3rem; opacity: 0.2;"></i>
                                <div style="margin-top: 1rem; font-weight: 900; text-transform: uppercase;">No Assets Found</div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </form>

    <?php if ($totalPages > 1): ?>
        <div class="pagination-container" style="padding: 1.5rem; background: rgba(255,255,255,0.02); border-top: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
            <div style="font-size: 0.7rem; font-weight: 900; color: var(--text-secondary); text-transform: uppercase;">Showing <?= count($products) ?> of <?= $totalProducts ?> assets</div>
            <div class="pagination-pages" style="display: flex; gap: 0.5rem;">
                <?php if ($currentPage > 1): ?>
                    <a href="<?= $paginationBaseUrl ?>page=<?= $currentPage - 1 ?>" class="page-link ajax-page"><i class='bx bx-chevron-left'></i></a>
                <?php endif; ?>
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="<?= $paginationBaseUrl ?>page=<?= $i ?>" class="page-link ajax-page <?= $i == $currentPage ? 'active' : '' ?>"><?= $i ?></a>
                <?php endfor; ?>
                <?php if ($currentPage < $totalPages): ?>
                    <a href="<?= $paginationBaseUrl ?>page=<?= $currentPage + 1 ?>" class="page-link ajax-page"><i class='bx bx-chevron-right'></i></a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
    <?php
    if (isset($_GET['ajax'])) {
        exit;
    }
    if (isset($renderingInitial)) {
        return;
    }
}

// Main Page Template
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Master Catalog | <?= APP_NAME ?> Admin</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include 'includes/theme_script.php'; ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/tinymce/6.8.3/tinymce.min.js"></script>
    <style>
        :root {
            --brand-primary: #F59E0B;
            --brand-secondary: #A855F7;
            --bg-body: #0A0A0F;
            --bg-card: #16161D;
            --text-primary: #ffffff;
            --text-secondary: #64748b;
            --border-color: rgba(255, 255, 255, 0.08);
        }

        body { font-family: 'Outfit', sans-serif; background: var(--bg-body); color: var(--text-primary); margin: 0; line-height: 1.5; overflow-x: hidden; }
        .dashboard-container { display: flex; min-height: 100vh; }
        .main-content { flex: 1; min-width: 0; }
        .content-wrapper { padding: 2.5rem; max-width: 1400px; margin: 0 auto; }

        .page-header { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 2.5rem; gap: 2rem; flex-wrap: wrap; }
        .page-title { font-size: 2.25rem; font-weight: 900; margin: 0; text-transform: uppercase; letter-spacing: -1px; }
        .page-subtitle { margin: 0.5rem 0 0 0; color: var(--text-secondary); font-size: 0.95rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.1em; }

        .header-stats { display: flex; gap: 0.75rem; }
        .stat-badge { background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); padding: 0.75rem 1.25rem; border-radius: 1rem; min-width: 120px; }
        .stat-label { font-size: 0.6rem; font-weight: 900; color: var(--text-secondary); text-transform: uppercase; letter-spacing: 0.1em; }
        .stat-value { font-size: 1.1rem; font-weight: 900; }
        .stat-value.highlight { color: var(--brand-primary); }

        .card { background: var(--bg-card); border-radius: 1.5rem; border: 1px solid var(--border-color); overflow: hidden; box-shadow: 0 20px 50px rgba(0,0,0,0.3); }
        .table { width: 100%; border-collapse: separate; border-spacing: 0; }
        .table th { background: rgba(255,255,255,0.02); padding: 1.25rem 1.5rem; text-align: left; font-size: 0.7rem; font-weight: 900; color: var(--text-secondary); text-transform: uppercase; border-bottom: 1px solid var(--border-color); }
        .table td { padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--border-color); vertical-align: middle; }
        .table tr:hover td { background: rgba(255,255,255,0.01); }

        .product-preview-wrapper { width: 52px; height: 52px; border-radius: 12px; background: #000; border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: center; overflow: hidden; }
        .product-preview-wrapper img { width: 100%; height: 100%; object-fit: contain; padding: 4px; }
        .product-name-title { font-weight: 800; font-size: 1rem; cursor: pointer; transition: color 0.2s; }
        .product-name-title:hover { color: var(--brand-primary); }

        .badge { padding: 0.4rem 0.8rem; font-size: 0.65rem; font-weight: 800; border-radius: 2rem; border: 1px solid currentColor; display: inline-block; }
        .badge-success { background: rgba(16, 185, 129, 0.1); color: #10b981; }
        .badge-neutral { background: rgba(255,255,255,0.05); color: #94a3b8; }

        .btn-action { width: 38px; height: 38px; border-radius: 10px; display: flex; align-items: center; justify-content: center; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); color: #fff; cursor: pointer; transition: all 0.2s; }
        .btn-action:hover { background: var(--brand-primary); color: #000; transform: translateY(-2px); }
        .btn-action.delete:hover { background: #ef4444; color: #fff; }

        .btn-main { padding: 0.875rem 1.75rem; background: var(--brand-primary); color: #000; border-radius: 1rem; font-weight: 900; text-transform: uppercase; border: none; cursor: pointer; display: flex; align-items: center; gap: 0.75rem; transition: all 0.2s; }
        .btn-main:hover { transform: translateY(-2px); box-shadow: 0 10px 20px rgba(245, 158, 11, 0.2); }

        .search-box { position: relative; min-width: 350px; }
        .search-box i { position: absolute; left: 1.25rem; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 1.25rem; }
        .search-box input { width: 100%; padding: 0.875rem 1rem 0.875rem 3.25rem; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 1rem; color: #fff; outline: none; transition: all 0.3s; }
        .search-box input:focus { border-color: var(--brand-primary); box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.1); }

        .pagination-link { display: flex; align-items: center; justify-content: center; min-width: 36px; height: 36px; border-radius: 10px; background: rgba(255,255,255,0.05); color: #fff; text-decoration: none; font-weight: 800; font-size: 0.85rem; transition: all 0.2s; }
        .pagination-link.active { background: var(--brand-primary); color: #000; }
        .page-link { display: flex; align-items: center; justify-content: center; min-width: 36px; height: 36px; border-radius: 10px; background: rgba(255,255,255,0.05); color: #fff; text-decoration: none; font-weight: 800; font-size: 0.85rem; transition: all 0.2s; border: 1px solid rgba(255,255,255,0.1); }
        .page-link:hover { background: rgba(255,255,255,0.1); transform: translateY(-1px); }
        .page-link.active { background: var(--brand-primary); color: #000; border-color: var(--brand-primary); }

        /* Modal */
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.85); backdrop-filter: blur(10px); z-index: 2000; align-items: center; justify-content: center; padding: 2rem; }
        .modal.active { display: flex; }
        .modal-content { background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 2rem; width: 100%; max-width: 900px; max-height: 90vh; overflow-y: auto; padding: 3rem; position: relative; }
        .modal-close { position: absolute; top: 1.5rem; right: 1.5rem; font-size: 2rem; color: var(--text-secondary); cursor: pointer; }

        .form-group { margin-bottom: 1.5rem; }
        .form-group label { display: block; margin-bottom: 0.5rem; font-weight: 800; text-transform: uppercase; font-size: 0.7rem; color: var(--text-secondary); letter-spacing: 1px; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 1rem; background: rgba(0,0,0,0.3); border: 1px solid var(--border-color); border-radius: 0.75rem; color: #fff; outline: none; }
        .form-group input:focus { border-color: var(--brand-primary); }

        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; }

        .image-gallery { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 1rem; margin-top: 1rem; }
        .gallery-item { position: relative; border-radius: 1rem; overflow: hidden; border: 2px solid transparent; aspect-ratio: 1; background: #000; }
        .gallery-item.main-image { border-color: var(--brand-primary); }
        .gallery-item img { width: 100%; height: 100%; object-fit: cover; }
        .gallery-item-actions { position: absolute; top: 0.5rem; right: 0.5rem; display: flex; gap: 0.4rem; }
        .gallery-btn { width: 28px; height: 28px; border-radius: 6px; background: rgba(0,0,0,0.7); color: #fff; border: none; cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 0.9rem; }
        .gallery-btn:hover { background: var(--brand-primary); color: #000; }

        .alert { padding: 1.25rem; border-radius: 1rem; margin-bottom: 2rem; display: flex; align-items: center; gap: 0.75rem; font-weight: 700; animation: slideIn 0.3s ease-out; }
        @keyframes slideIn { from { transform: translateY(-10px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        .alert.success { background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.2); color: #10b981; }
        .alert.error { background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.2); color: #ef4444; }

        .tox-tinymce { border-radius: 1rem !important; border: 1px solid var(--border-color) !important; }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="content-wrapper">
                <div class="page-header">
                    <div>
                        <h1 class="page-title">Master Catalog</h1>
                        <p class="page-subtitle">Inventory Control & Global Asset Management</p>
                    </div>
                    <div class="header-stats">
                        <div class="stat-badge">
                            <div class="stat-label">Total Assets</div>
                            <div class="stat-value"><?= number_format($totalProducts) ?></div>
                        </div>
                        <div class="stat-badge">
                            <div class="stat-label">Active Units</div>
                            <div class="stat-value highlight"><?= number_format($pdo->query("SELECT COUNT(*) FROM products WHERE is_active = 1")->fetchColumn()) ?></div>
                        </div>
                    </div>
                </div>

                <?php if ($message): ?>
                    <div class="alert <?= $messageType === 'success' ? 'success' : 'error' ?>">
                        <i class='bx <?= $messageType === 'success' ? 'bx-check-circle' : 'bx-error-circle' ?>'></i>
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>

                <div class="page-header" style="margin-bottom: 1.5rem; align-items: center; justify-content: space-between; width: 100%;">
                    <div style="display: flex; gap: 1rem; align-items: center;">
                        <button class="btn-main" id="addProductBtn">
                            <i class='bx bx-plus-circle'></i> NEW PRODUCT
                        </button>
                        <button type="button" class="btn-main" id="resetCatalogBtn" style="background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.3); color: #ef4444;" onclick="triggerResetCatalog()">
                            <i class='bx bx-trash'></i> RESET CATALOG
                        </button>
                    </div>
                    <div class="search-box">
                        <i class='bx bx-search'></i>
                        <input type="text" id="searchInput" placeholder="Search master catalog..." value="<?= htmlspecialchars($search) ?>">
                    </div>
                </div>

                <!-- Bulk Actions Toolbar -->
                <div class="bulk-actions-toolbar" id="bulkActionsToolbar" style="display: none; align-items: center; justify-content: space-between; padding: 1rem 1.5rem; background: rgba(245, 158, 11, 0.05); border: 1px solid rgba(245, 158, 11, 0.2); border-radius: 1rem; margin-bottom: 1.5rem; animation: slideIn 0.2s ease-out;">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <span style="font-weight: 800; font-size: 0.85rem; text-transform: uppercase; color: var(--brand-primary);" id="selectedCountText">0 items selected</span>
                    </div>
                    <div style="display: flex; gap: 0.75rem;">
                        <button type="button" class="btn-main" style="padding: 0.5rem 1rem; font-size: 0.75rem; background: rgba(16, 185, 129, 0.2); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.3);" onclick="submitBulkAction('activate')">
                            <i class='bx bx-check-circle'></i> ACTIVATE
                        </button>
                        <button type="button" class="btn-main" style="padding: 0.5rem 1rem; font-size: 0.75rem; background: rgba(255, 255, 255, 0.05); color: #fff; border: 1px solid rgba(255,255,255,0.1);" onclick="submitBulkAction('deactivate')">
                            <i class='bx bx-x-circle'></i> DEACTIVATE
                        </button>
                        <button type="button" class="btn-main" style="padding: 0.5rem 1rem; font-size: 0.75rem; background: rgba(239, 68, 68, 0.2); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.3);" onclick="submitBulkAction('delete')">
                            <i class='bx bx-trash'></i> DELETE
                        </button>
                    </div>
                </div>

                <div class="card">
                    <div id="ajaxContent">
                        <!-- AJAX content will be injected here -->
                        <?php 
                        // Initial load
                        $isInitial = true;
                        include 'products.php'; 
                        ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Product Modal -->
    <div id="productModal" class="modal">
        <div class="modal-content">
            <span class="modal-close">&times;</span>
            <h2 id="modalTitle" style="margin-bottom: 2rem; text-transform: uppercase; font-weight: 900; letter-spacing: -1px;">Add Product</h2>
            <form id="productForm" method="POST" enctype="multipart/form-data">
                <?php CsrfService::insertField(); ?>
                <input type="hidden" name="action" id="formAction" value="create">
                <input type="hidden" name="product_id" id="productId">

                <div class="form-group">
                    <label>Product Name *</label>
                    <input type="text" name="name" id="p_name" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Categories *</label>
                        <select name="category_ids[]" id="p_categories" multiple required style="height: 120px;">
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Subcategories</label>
                        <select name="subcategory_ids[]" id="p_subcategories" multiple style="height: 120px;">
                            <?php foreach ($subcategories as $sub): ?>
                                <option value="<?= $sub['id'] ?>" data-category-id="<?= htmlspecialchars($sub['category_id']) ?>"><?= htmlspecialchars($sub['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Price (USD) *</label>
                        <input type="number" step="0.01" name="price_usd" id="p_price_usd" required>
                    </div>
                    <div class="form-group">
                        <label>Price (TZS) *</label>
                        <input type="number" name="price_tzs" id="p_price_tzs" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Short Description *</label>
                    <textarea name="description" id="p_description" required rows="3"></textarea>
                </div>

                <div class="form-group">
                    <label>Full Description</label>
                    <textarea id="fullDescEditor" name="full_description"></textarea>
                </div>

                <div class="form-group">
                    <label style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
                        <span>Product Images <small style="font-weight:normal; color:var(--text-secondary);">(First image is thumbnail)</small></span>
                        <button type="button" class="btn btn-secondary" id="addImageBtn" style="padding: 0.25rem 0.5rem; font-size: 0.85rem;">+ Add More Images</button>
                    </label>
                    <div id="imageInputsContainer">
                        <!-- Dynamic rows will be added here -->
                    </div>
                </div>
                <input type="hidden" name="image_url" id="p_image_url">

                <div class="form-row">
                    <div class="form-group">
                        <label>Video URL (Optional)</label>
                        <input type="url" name="video_url" id="p_video_url">
                    </div>
                    <div class="form-group">
                        <label>File URL (Optional)</label>
                        <input type="url" name="file_url" id="p_file_url">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label><input type="checkbox" name="is_active" id="p_is_active" checked> Active</label>
                    </div>
                    <div class="form-group">
                        <label><input type="checkbox" name="is_featured" id="p_is_featured"> Featured</label>
                    </div>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 1rem; margin-top: 2rem;">
                    <button type="button" class="btn-action" style="width: auto; padding: 0 1.5rem;" onclick="document.querySelector('.modal').classList.remove('active')">Cancel</button>
                    <button type="submit" class="btn-main">Save Product</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const EXCHANGE_RATE = <?= $exchangeRate ?>;
        
        function initTinyMCE() {
            tinymce.init({
                selector: '#fullDescEditor',
                skin: 'oxide-dark',
                content_css: 'dark',
                height: 300,
                plugins: 'link lists code table',
                toolbar: 'undo redo | bold italic | alignleft aligncenter alignright | bullist numlist | link table code'
            });
        }

        document.addEventListener('DOMContentLoaded', () => {
            const modal = document.getElementById('productModal');
            const ajaxContent = document.getElementById('ajaxContent');
            const searchInput = document.getElementById('searchInput');

            function refreshTable(url = 'products.php?ajax=1') {
                const search = searchInput.value;
                const targetUrl = new URL(url, window.location.href);
                targetUrl.searchParams.set('ajax', '1');
                if (search) targetUrl.searchParams.set('search', search);

                ajaxContent.style.opacity = '0.5';
                fetch(targetUrl)
                    .then(r => r.text())
                    .then(html => {
                        ajaxContent.innerHTML = html;
                        ajaxContent.style.opacity = '1';
                        attachTableEvents();
                    });
            }

            function updateBulkToolbar() {
                const checkboxes = document.querySelectorAll('.product-checkbox:checked');
                const toolbar = document.getElementById('bulkActionsToolbar');
                const countText = document.getElementById('selectedCountText');
                if (toolbar && countText) {
                    if (checkboxes.length > 0) {
                        countText.innerText = `${checkboxes.length} item(s) selected`;
                        toolbar.style.display = 'flex';
                    } else {
                        toolbar.style.display = 'none';
                    }
                }
            }

            function attachTableEvents() {
                updateBulkToolbar();

                const selectAll = document.getElementById('selectAll');
                if (selectAll) {
                    selectAll.onchange = (e) => {
                        document.querySelectorAll('.product-checkbox').forEach(cb => {
                            cb.checked = e.target.checked;
                        });
                        updateBulkToolbar();
                    };
                }

                document.querySelectorAll('.product-checkbox').forEach(cb => {
                    cb.onchange = () => {
                        const allCbs = document.querySelectorAll('.product-checkbox');
                        const checkedCbs = document.querySelectorAll('.product-checkbox:checked');
                        if (selectAll) {
                            selectAll.checked = allCbs.length === checkedCbs.length && allCbs.length > 0;
                        }
                        updateBulkToolbar();
                    };
                });

                document.querySelectorAll('.edit-product-btn').forEach(btn => {
                    btn.onclick = () => {
                        const p = JSON.parse(btn.dataset.product);
                        document.getElementById('modalTitle').innerText = 'Edit Product';
                        document.getElementById('formAction').value = 'update';
                        document.getElementById('productId').value = p.id;
                        document.getElementById('p_name').value = p.name;
                        document.getElementById('p_price_usd').value = p.price_usd;
                        document.getElementById('p_price_tzs').value = p.price_tzs;
                        document.getElementById('p_description').value = p.description;
                        document.getElementById('p_image_url').value = p.image_url;
                        document.getElementById('imageInputsContainer').innerHTML = '';
                        if (p.gallery && p.gallery.length > 0) {
                            p.gallery.forEach(url => addImageRow(url));
                        } else if (p.image_url) {
                            addImageRow(p.image_url);
                        } else {
                            addImageRow();
                        }
                        document.getElementById('p_video_url').value = p.video_url || '';
                        document.getElementById('p_file_url').value = p.file_url || '';
                        document.getElementById('p_is_active').checked = p.is_active == 1;
                        document.getElementById('p_is_featured').checked = p.is_featured == 1;
                        
                        // Set categories
                        const catIds = p.category_ids_csv ? p.category_ids_csv.split(',') : [];
                        Array.from(document.getElementById('p_categories').options).forEach(opt => {
                            opt.selected = catIds.includes(opt.value);
                        });
                        
                        if (typeof filterSubcategories === 'function') filterSubcategories();
                        
                        // Set subcategories
                        const subIds = p.subcategory_ids_csv ? p.subcategory_ids_csv.split(',') : [];
                        Array.from(document.getElementById('p_subcategories').options).forEach(opt => {
                            opt.selected = subIds.includes(opt.value);
                        });
                        
                        if (tinymce.get('fullDescEditor')) {
                            tinymce.get('fullDescEditor').setContent(p.full_description || '');
                        }

                        modal.classList.add('active');
                    };
                });

                document.querySelectorAll('.ajax-page').forEach(link => {
                    link.onclick = (e) => {
                        e.preventDefault();
                        refreshTable(link.href);
                    };
                });
            }

            window.submitBulkAction = (action) => {
                const checkedCbs = document.querySelectorAll('.product-checkbox:checked');
                if (checkedCbs.length === 0) {
                    alert('Please select at least one product.');
                    return;
                }
                
                let confirmMsg = `Are you sure you want to perform this action on ${checkedCbs.length} selected product(s)?`;
                if (action === 'delete') {
                    confirmMsg = `WARNING: Are you sure you want to delete the ${checkedCbs.length} selected product(s) permanently? This action cannot be undone.`;
                }
                
                if (confirm(confirmMsg)) {
                    document.getElementById('bulkActionInput').value = action;
                    document.getElementById('bulkActionForm').submit();
                }
            };

            window.triggerResetCatalog = () => {
                if (confirm('CRITICAL WARNING: Are you sure you want to completely empty the product catalog? ALL products, images, categories, and reference records will be permanently deleted! This action cannot be undone.')) {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = 'products.php';
                    
                    const csrf = document.createElement('input');
                    csrf.type = 'hidden';
                    csrf.name = 'csrf_token';
                    csrf.value = document.querySelector('input[name="csrf_token"]').value;
                    form.appendChild(csrf);
                    
                    const action = document.createElement('input');
                    action.type = 'hidden';
                    action.name = 'bulk_action';
                    action.value = 'reset_empty';
                    form.appendChild(action);
                    
                    document.body.appendChild(form);
                    form.submit();
                }
            };

            window.updatePreview = function(input, type) {
                const previewContainer = input.parentElement.querySelector('.image-preview-container');
                if (!previewContainer) return;

                if (type === 'url' && input.value) {
                    previewContainer.innerHTML = `<img src="${input.value}" style="width:100%; height:100%; object-fit:cover;" onerror="this.parentElement.innerHTML='<i class=\\\'bx bx-image\\\' style=\\\'color:#64748b;\\\'></i>'">`;
                    // Clear the file input if URL is pasted
                    const fileInput = input.parentElement.querySelector('input[type="file"]');
                    if (fileInput) fileInput.value = '';
                } else if (type === 'file' && input.files && input.files[0]) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        previewContainer.innerHTML = `<img src="${e.target.result}" style="width:100%; height:100%; object-fit:cover;">`;
                    };
                    reader.readAsDataURL(input.files[0]);
                    // Clear the URL input if file is selected
                    const urlInput = input.parentElement.querySelector('input[type="url"]');
                    if (urlInput) urlInput.value = '';
                } else if (!input.value && type === 'url') {
                    // Check if file has value, if not show placeholder
                    const fileInput = input.parentElement.querySelector('input[type="file"]');
                    if (!fileInput || !fileInput.files.length) {
                         previewContainer.innerHTML = `<i class='bx bx-image' style="color:#64748b;"></i>`;
                    }
                }
            };

            function addImageRow(url = '') {
                const container = document.getElementById('imageInputsContainer');
                const row = document.createElement('div');
                row.className = 'image-input-row';
                row.style.display = 'flex';
                row.style.gap = '10px';
                row.style.marginBottom = '10px';
                row.style.alignItems = 'center';
                row.innerHTML = `
                    <div class="image-preview-container" style="width:40px; height:40px; border-radius:5px; background:rgba(255,255,255,0.05); display:flex; align-items:center; justify-content:center; overflow:hidden; flex-shrink:0;">
                        ${url ? `<img src="${url}" style="width:100%; height:100%; object-fit:cover;">` : `<i class='bx bx-image' style="color:#64748b;"></i>`}
                    </div>
                    <input type="file" name="gallery_files[]" accept="image/*" style="flex:1" onchange="updatePreview(this, 'file')">
                    <input type="url" name="gallery_url_array[]" placeholder="Or Image URL" value="${url}" style="flex:1" oninput="updatePreview(this, 'url')">
                    <button type="button" class="btn btn-danger remove-image-btn" style="padding: 0.25rem 0.75rem; min-width: 40px; height: 38px; display: flex; align-items: center; justify-content: center; font-weight: bold;" onclick="this.parentElement.remove()">X</button>
                `;
                container.appendChild(row);
            }
            
            document.getElementById('addImageBtn').onclick = () => addImageRow();

            document.getElementById('addProductBtn').onclick = () => {
                document.getElementById('productForm').reset();
                document.getElementById('imageInputsContainer').innerHTML = '';
                addImageRow();
                document.getElementById('formAction').value = 'create';
                document.getElementById('modalTitle').innerText = 'New Product';
                if (typeof filterSubcategories === 'function') filterSubcategories();
                if (tinymce.get('fullDescEditor')) tinymce.get('fullDescEditor').setContent('');
                modal.classList.add('active');
            };

            document.querySelector('.modal-close').onclick = () => modal.classList.remove('active');
            
            let searchTimer;
            searchInput.oninput = () => {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(refreshTable, 300);
            };

            // Price conversion
            document.getElementById('p_price_usd').oninput = (e) => {
                document.getElementById('p_price_tzs').value = Math.round(e.target.value * EXCHANGE_RATE);
            };
            document.getElementById('p_price_tzs').oninput = (e) => {
                document.getElementById('p_price_usd').value = (e.target.value / EXCHANGE_RATE).toFixed(2);
            };

            // Subcategory filtering logic
            window.filterSubcategories = function() {
                const categorySelect = document.getElementById('p_categories');
                const subcategorySelect = document.getElementById('p_subcategories');
                const selectedCategories = Array.from(categorySelect.selectedOptions).map(opt => opt.value);
                
                Array.from(subcategorySelect.options).forEach(opt => {
                    if (selectedCategories.length === 0 || selectedCategories.includes(opt.getAttribute('data-category-id'))) {
                        opt.style.display = '';
                    } else {
                        opt.style.display = 'none';
                        opt.selected = false; // Deselect hidden subcategories
                    }
                });
            };
            
            document.getElementById('p_categories').addEventListener('change', window.filterSubcategories);
            window.filterSubcategories(); // Initial run to hide subcategories if no category selected

            initTinyMCE();
            attachTableEvents();
        });
    </script>
</body>
</html>
