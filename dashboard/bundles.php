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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['action']) || isset($_POST['bulk_action']))) {
    if (!CsrfService::validate($_POST['csrf_token'] ?? '')) {
        $message = "Security validation failed. Please refresh and try again.";
        $messageType = "error";
    } else {
        // CREATE/UPDATE Bundle
        if (isset($_POST['action']) && ($_POST['action'] === 'create' || $_POST['action'] === 'update')) {
            try {
                $pdo->beginTransaction();

                $name = $_POST['name'];
                $description = $_POST['description'];
                $long_description = $_POST['long_description_value']; 
                $image_url = $_POST['image_url'];
                $video_url = $_POST['video_url'];
                $original_price = (float) $_POST['original_price'];
                $bundle_price = (float) $_POST['bundle_price'];
                $original_price_tzs = (float) $_POST['original_price_tzs'];
                $bundle_price_tzs = (float) $_POST['bundle_price_tzs'];
                $discount_percentage = (int) $_POST['discount_percentage'];
                $category = $_POST['category'];
                $is_active = isset($_POST['is_active']) ? 1 : 0;

                if ($_POST['action'] === 'create') {
                    $bundleId = 'bnd-' . bin2hex(random_bytes(4));
                    $slug = trim(preg_replace('/-+/', '-', strtolower(preg_replace('/[^A-Za-z0-9-]+/', '-', $name))), '-');
                    
                    // Uniqueness check
                    $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM bundles WHERE slug = ?");
                    $stmtCheck->execute([$slug]);
                    if ($stmtCheck->fetchColumn() > 0) {
                        $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
                    }

                    $stmt = $pdo->prepare("
                        INSERT INTO bundles (
                            id, name, slug, description, long_description,
                            image_url, video_url, original_price, bundle_price,
                            original_price_tzs, bundle_price_tzs,
                            discount_percentage, category, is_active
                        ) VALUES (
                            ?, ?, ?, ?, ?,
                            ?, ?, ?, ?,
                            ?, ?,
                            ?, ?, ?
                        )
                    ");
                    $stmt->execute([
                        $bundleId, $name, $slug, $description, $long_description,
                        $image_url, $video_url, $original_price, $bundle_price,
                        $original_price_tzs, $bundle_price_tzs,
                        $discount_percentage, $category, $is_active
                    ]);
                } else {
                    $bundleId = $_POST['bundle_id'];
                    $stmt = $pdo->prepare("
                        UPDATE bundles SET
                            name = ?, description = ?, long_description = ?,
                            image_url = ?, video_url = ?, 
                            original_price = ?, bundle_price = ?,
                            original_price_tzs = ?, bundle_price_tzs = ?,
                            discount_percentage = ?, category = ?, is_active = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        $name, $description, $long_description,
                        $image_url, $video_url, $original_price, $bundle_price,
                        $original_price_tzs, $bundle_price_tzs,
                        $discount_percentage, $category, $is_active, $bundleId
                    ]);

                    $pdo->prepare("DELETE FROM bundle_products WHERE bundle_id = ?")->execute([$bundleId]);
                    $pdo->prepare("DELETE FROM bundle_gallery WHERE bundle_id = ?")->execute([$bundleId]);
                }

                if (isset($_POST['product_ids']) && is_array($_POST['product_ids'])) {
                    $stmtP = $pdo->prepare("INSERT INTO bundle_products (bundle_id, product_id) VALUES (?, ?)");
                    foreach ($_POST['product_ids'] as $pid) {
                        $stmtP->execute([$bundleId, $pid]);
                    }
                }

                if (isset($_POST['gallery_images_json'])) {
                    $gallery = json_decode($_POST['gallery_images_json'], true);
                    if (is_array($gallery)) {
                        $stmtG = $pdo->prepare("INSERT INTO bundle_gallery (bundle_id, image_url, display_order) VALUES (?, ?, ?)");
                        foreach ($gallery as $idx => $url) {
                            if (trim($url)) $stmtG->execute([$bundleId, trim($url), $idx]);
                        }
                    }
                }

                $pdo->commit();
                $message = 'Bundle saved successfully!';
                $messageType = 'success';
                CacheService::clear();
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $message = 'Error: ' . $e->getMessage();
                $messageType = 'error';
            }
        }

        // DELETE Bundle
        if (isset($_POST['action']) && $_POST['action'] === 'delete') {
            try {
                $stmt = $pdo->prepare("DELETE FROM bundles WHERE id = ?");
                $stmt->execute([$_POST['bundle_id']]);
                $message = 'Bundle deleted successfully!';
                $messageType = 'success';
                CacheService::clear();
            } catch (PDOException $e) {
                $message = 'Error deleting bundle: ' . $e->getMessage();
                $messageType = 'error';
            }
        }

        // Bulk Actions
        if (isset($_POST['bulk_action'])) {
            $action = $_POST['bulk_action'];
            $ids = $_POST['selected_bundles'] ?? [];
            if (!empty($ids)) {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                if ($action === 'delete') {
                    $stmt = $pdo->prepare("DELETE FROM bundles WHERE id IN ($placeholders)");
                    $stmt->execute($ids);
                    $message = count($ids) . " bundles deleted.";
                    CacheService::clear();
                }
                $messageType = 'success';
            }
        }
    }
}

// Pagination settings
$bundlesPerPage = 4;
$currentPage = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$offset = ($currentPage - 1) * $bundlesPerPage;

// AJAX Search/Fetch Logic
$search = $_GET['search'] ?? '';
$where = $search ? " WHERE name LIKE :search OR description LIKE :search " : "";
$params = $search ? ['search' => "%$search%"] : [];

// Get total count for pagination
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM bundles $where");
$countStmt->execute($params);
$totalBundles = $countStmt->fetchColumn();
$totalPages = ceil($totalBundles / $bundlesPerPage);

// Build base URL for pagination
$queryParams = $_GET;
unset($queryParams['page']);
unset($queryParams['ajax']);
$paginationBaseUrl = "bundles.php?" . http_build_query($queryParams);
if (!empty($queryParams)) $paginationBaseUrl .= "&";

$stmt = $pdo->prepare("SELECT * FROM bundles $where ORDER BY created_at DESC LIMIT $bundlesPerPage OFFSET $offset");
$stmt->execute($params);
$bundles = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch all products for selector with gallery csv
$allProducts = $pdo->query("
    SELECT 
        p.id, 
        p.name, 
        p.price_tzs, 
        p.price_usd, 
        p.image_url,
        (SELECT GROUP_CONCAT(image_url) FROM product_images WHERE product_id = p.id) as gallery_csv
    FROM products p 
    ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$bundleCategories = [
    'complete' => 'Complete Studio',
    'starter' => 'Starter Pack',
    'podcast' => 'Podcast Kit',
    'dj' => 'DJ Setup',
    'voiceover' => 'Voiceover Kit',
    'recording' => 'Recording Bundle',
    'production' => 'Production Bundle'
];

if (isset($_GET['ajax'])) {
    ob_start();
    ?>
    <div class="table-container">
        <table class="table">
            <thead>
                <tr>
                    <th width="40" style="padding-left: 24px;"><input type="checkbox" id="selectAll" style="accent-color: var(--brand-primary);"></th>
                    <th>Bundle Definition</th>
                    <th>Classification</th>
                    <th>Composition</th>
                    <th>Valuation</th>
                    <th>Status</th>
                    <th style="text-align: right; padding-right: 24px;">Operations</th>
                </tr>
            </thead>
            <tbody id="bundleTableBody">
                <?php foreach ($bundles as $bundle): 
                    $pCountStmt = $pdo->prepare("SELECT COUNT(*) FROM bundle_products WHERE bundle_id = ?");
                    $pCountStmt->execute([$bundle['id']]);
                    $pCount = $pCountStmt->fetchColumn();
                ?>
                    <tr>
                        <td style="padding-left: 24px;"><input type="checkbox" name="selected_bundles[]" value="<?= $bundle['id'] ?>" class="bundle-checkbox" style="accent-color: var(--brand-primary);"></td>
                        <td>
                            <div class="bundle-preview">
                                <img src="<?= htmlspecialchars(formatImageUrl($bundle['image_url'])) ?>" class="bundle-img">
                                <div>
                                    <div style="font-weight: 800; color: var(--text-primary); font-size: 1rem;"><?= htmlspecialchars($bundle['name']) ?></div>
                                    <div style="font-size: 0.75rem; color: var(--text-secondary); font-family: 'JetBrains Mono', monospace; opacity: 0.7;"><?= $bundle['slug'] ?></div>
                                </div>
                            </div>
                        </td>
                        <td><span class="badge badge-category"><?= $bundleCategories[$bundle['category']] ?? $bundle['category'] ?></span></td>
                        <td>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <i class='bx bx-package' style="color: var(--brand-primary);"></i>
                                <span style="font-weight: 700;"><?= $pCount ?> Items</span>
                            </div>
                        </td>
                        <td>
                            <div style="font-weight: 800; color: var(--text-primary); font-size: 1.1rem; letter-spacing: -0.5px;"><?= formatCurrency($bundle['bundle_price'], $bundle['bundle_price_tzs']) ?></div>
                            <div style="font-size: 0.75rem; color: #64748b; text-decoration: line-through; opacity: 0.8; margin-top: 2px;"><?= formatCurrency($bundle['original_price'], $bundle['original_price_tzs']) ?></div>
                        </td>
                        <td>
                            <span class="badge <?= $bundle['is_active'] ? 'badge-active' : 'badge-inactive' ?>" style="padding: 6px 14px; border-radius: 100px; font-size: 0.65rem; font-weight: 900; box-shadow: <?= $bundle['is_active'] ? '0 4px 12px rgba(16, 185, 129, 0.15)' : 'none' ?>;">
                                <?= $bundle['is_active'] ? 'Operational' : 'Decommissioned' ?>
                            </span>
                        </td>
                        <td style="padding-right: 24px;">
                            <div style="display: flex; justify-content: flex-end; gap: 8px;">
                                <button class="action-btn edit" onclick='openEditModal(<?= htmlspecialchars(json_encode($bundle), ENT_QUOTES, "UTF-8") ?>)' title="Reconfigure Bundle">
                                    <i class='bx bx-edit-alt'></i>
                                </button>
                                <button class="action-btn delete" onclick="deleteBundle('<?= $bundle['id'] ?>', '<?= addslashes($bundle['name']) ?>')" title="Terminate Bundle">
                                    <i class='bx bx-trash'></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($bundles)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 3rem; color: rgba(255,255,255,0.3);">
                            <i class='bx bx-package' style="font-size: 3rem; display: block; margin-bottom: 1rem;"></i>
                            No bundles found matching your criteria.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <div style="margin-top: 2rem; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 1rem; background: rgba(255,255,255,0.03); padding: 1.25rem; border: 1px solid rgba(255,255,255,0.05); border-radius: 16px;">
            <p style="margin: 0; font-size: 10px; font-weight: 900; text-transform: uppercase; letter-spacing: 0.1em; color: var(--text-secondary);">
                Page <span style="color: var(--text-primary);"><?= $currentPage ?></span> of <span style="color: var(--text-primary);"><?= $totalPages ?></span> 
                <span style="margin-left: 8px; opacity: 0.5;">(<?= $totalBundles ?> Total)</span>
            </p>
            <div style="display: flex; gap: 0.5rem; align-items: center;">
                <?php if ($currentPage > 1): ?>
                    <a href="<?= $paginationBaseUrl ?>page=<?= $currentPage - 1 ?>" 
                       style="display: flex; align-items: center; gap: 6px; padding: 8px 16px; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; color: var(--text-primary); text-decoration: none; font-size: 10px; font-weight: 900; text-transform: uppercase; transition: all 0.2s;" class="ajax-page">
                       <i class='bx bx-chevron-left' style="font-size: 1.2rem;"></i> Prev
                    </a>
                <?php else: ?>
                    <span style="display: flex; align-items: center; gap: 6px; padding: 8px 16px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.05); border-radius: 12px; color: #475569; font-size: 10px; font-weight: 900; text-transform: uppercase; cursor: not-allowed; opacity: 0.5;">
                        <i class='bx bx-chevron-left' style="font-size: 1.2rem;"></i> Prev
                    </span>
                <?php endif; ?>
                
                <div style="display: flex; gap: 4px; margin: 0 8px;">
                    <?php foreach (getPageRange($currentPage, $totalPages, 1) as $i): 
                        if ($i === '...'): ?>
                            <span style="padding: 8px 4px; color: #475569; font-size: 10px; font-weight: 900;">...</span>
                        <?php else: ?>
                            <a href="<?= $paginationBaseUrl ?>page=<?= $i ?>" 
                               style="display: inline-block; padding: 8px 14px; border-radius: 12px; font-size: 10px; font-weight: 900; text-decoration: none; transition: all 0.2s; 
                               <?= $i == $currentPage ? 'background: #FBB034; color: var(--text-primary); box-shadow: 0 6px 15px rgba(251, 176, 52, 0.3); border: 1px solid #FBB034;' : 'background: rgba(255,255,255,0.05); color: #94a3b8; border: 1px solid rgba(255,255,255,0.08);' ?>" class="ajax-page">
                               <?= $i ?>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>

                <?php if ($currentPage < $totalPages): ?>
                    <a href="<?= $paginationBaseUrl ?>page=<?= $currentPage + 1 ?>" 
                       style="display: flex; align-items: center; gap: 6px; padding: 8px 16px; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; color: var(--text-primary); text-decoration: none; font-size: 10px; font-weight: 900; text-transform: uppercase; transition: all 0.2s;" class="ajax-page">
                       Next <i class='bx bx-chevron-right' style="font-size: 1.2rem;"></i>
                    </a>
                <?php else: ?>
                    <span style="display: flex; align-items: center; gap: 6px; padding: 8px 16px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.05); border-radius: 12px; color: #475569; font-size: 10px; font-weight: 900; text-transform: uppercase; cursor: not-allowed; opacity: 0.5;">
                        Next <i class='bx bx-chevron-right' style="font-size: 1.2rem;"></i>
                    </span>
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
    <title><?= APP_NAME ?> Admin | Bundles</title>

    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include 'includes/theme_script.php'; ?>
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>
    <style>
        /* Dashboard specific layout fixes */
        .content-wrapper { padding: 2rem; max-width: 1400px; margin: 0 auto; }
        
        .page-title {
            font-size: 2.25rem;
            font-weight: 900;
            color: var(--text-primary);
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
        .table tr:hover td { background: rgba(251, 176, 52, 0.03); }

        .bundle-preview { display: flex; align-items: center; gap: 16px; }
        .bundle-img {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            object-fit: cover;
            border: 1px solid var(--glass-border);
        }

        .badge {
            padding: 6px 12px;
            border-radius: 100px;
            font-size: 0.7rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .badge-category { background: rgba(79, 70, 229, 0.1); color: #f59e0b; border: 1px solid rgba(251, 176, 52, 0.2); }
        .badge-active { background: rgba(16, 185, 129, 0.1); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.2); }
        .badge-inactive { background: rgba(239, 68, 68, 0.1); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.2); }

        .action-btn {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: var(--bg-body);
            border: 1px solid var(--border-color);
            color: var(--text-primary);
            cursor: pointer;
            transition: 0.3s;
        }
        .action-btn:hover { transform: translateY(-2px); border-color: var(--brand-primary); color: var(--brand-primary); box-shadow: 0 4px 12px rgba(251, 176, 52, 0.2); }
        .action-btn.delete:hover { border-color: #ef4444; color: #ef4444; box-shadow: 0 0 15px rgba(239, 68, 68, 0.3); }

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
            background: var(--bg-card);
            border: 1px solid var(--glass-border);
            border-radius: 24px;
            width: 100%;
            max-width: 900px;
            margin: auto;
            overflow: hidden;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
        }

        .form-control { background: #ffffff; color: #0f172a;
            width: 100%;
            background: #ffffff;
            border: 1px solid var(--glass-border);
            border-radius: 12px;
            padding: 14px 18px;
            color: var(--text-primary);
            font-size: 0.95rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-sizing: border-box;
        }
        .form-control:focus { outline: none; border-color: var(--brand-primary); box-shadow: 0 0 0 4px var(--brand-glow); background: rgba(15, 23, 42, 0.6); }

        .modal-header {
            padding: 32px 40px;
            border-bottom: 1px solid var(--glass-border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: rgba(0,0,0,0.1);
        }
        .modal-header h2 { margin: 0; font-size: 1.5rem; font-weight: 800; }
        
        .close-btn {
            background: rgba(255,255,255,0.05);
            border: 1px solid var(--glass-border);
            color: var(--text-primary);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            cursor: pointer;
            transition: 0.3s;
        }
        .close-btn:hover { background: #ef4444; border-color: #ef4444; transform: rotate(90deg); }

        .modal-body { padding: 40px; }
        .form-group { margin-bottom: 28px; }
        .form-group label { color: #0f172a; font-weight: 800; display: block; margin-bottom: 10px; font-weight: 700; font-size: 0.85rem; color: var(--text-secondary); text-transform: uppercase; letter-spacing: 1px; }

        .ql-toolbar.ql-snow { background: #f1f5f9; padding: 8px !important; border: 1px solid var(--glass-border) !important; border-top-left-radius: 12px; border-top-right-radius: 12px; background: rgba(255,255,255,0.02); }
        .ql-container.ql-snow { border: 1px solid var(--glass-border) !important; border-bottom-left-radius: 12px; border-bottom-right-radius: 12px; background: #ffffff; }
        .ql-editor { padding: 20px !important; min-height: 200px; font-size: 1rem; color: var(--text-primary); border: none; }
        .ql-editor.ql-blank::before { color: rgba(255,255,255,0.3) !important; font-style: normal; }

        .switch { position: relative; display: inline-block; width: 44px; height: 24px; }
        .switch input { opacity: 0; width: 0; height: 0; }
        .slider {
            position: absolute; cursor: pointer; inset: 0; background-color: rgba(255,255,255,0.1); transition: .4s; border-radius: 34px;
        }
        .slider:before {
            position: absolute; content: ""; height: 18px; width: 18px; left: 3px; bottom: 3px; background-color: white; transition: .4s; border-radius: 50%;
        }
        input:checked + .slider { background-color: #10b981; }
        input:checked + .slider:before { transform: translateX(20px); }

        .products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 12px;
            max-height: 400px;
            overflow-y: auto;
            padding: 12px;
            background: rgba(0,0,0,0.2);
            border-radius: 16px;
        }
        .product-item {
            padding: 12px;
            background: rgba(255,255,255,0.02);
            border: 1px solid var(--glass-border);
            border-radius: 12px;
            transition: 0.2s;
        }
        .product-item:hover { border-color: var(--brand-primary); }
        .product-item.selected { background: rgba(251, 176, 52, 0.1); border-color: var(--brand-primary); }

        .image-gallery {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(100px, 1fr));
            gap: 12px;
            margin-top: 12px;
        }
        .gallery-item {
            position: relative;
            aspect-ratio: 1;
            border-radius: 12px;
            overflow: hidden;
            border: 2px solid transparent;
        }
        .gallery-item.main-image { border-color: var(--brand-primary); }
        .gallery-item img { width: 100%; height: 100%; object-fit: cover; }
        
        .gallery-item-actions {
            position: absolute; inset: 0; background: rgba(0,0,0,0.5);
            display: flex; align-items: center; justify-content: center; gap: 8px;
            opacity: 0; transition: 0.2s;
        }
        .gallery-item:hover .gallery-item-actions { opacity: 1; }
        .gallery-item-actions button {
            width: 32px; height: 32px; border: none; border-radius: 8px; cursor: pointer; color: var(--text-primary);
        }

        .btn-primary {
            background: var(--brand-primary);
            color: var(--text-primary); padding: 12px 24px; border-radius: 12px; border: none; font-weight: 800; cursor: pointer; transition: 0.3s;
            display: inline-flex; align-items: center; gap: 8px; text-transform: uppercase; letter-spacing: 1px;
        }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(251, 176, 52, 0.3); }
        
        /* Utility */
        .text-muted { color: var(--text-secondary); font-size: 0.85rem; }

        /* Pagination Styles copied from products.php */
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

        .pagination-info {
            color: rgba(255, 255, 255, 0.5);
            font-size: 0.85rem;
            font-weight: 500;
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
            font-weight: 600;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .page-link:hover:not(.active):not(.dots) {
            background: rgba(255, 255, 255, 0.1);
            border-color: rgba(255, 255, 255, 0.2);
            color: var(--text-primary);
            transform: translateY(-1px);
        }

        .page-link.active {
            background: var(--brand-primary);
            border-color: var(--brand-primary);
            color: var(--text-primary);
            box-shadow: 0 4px 12px var(--brand-glow);
        }

        .page-link.dots {
            background: none;
            border-color: transparent;
            cursor: default;
            min-width: 24px;
        }

        .page-link.prev-next {
            padding: 0 0.75rem;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>
        <main class="main-content">
            <?php include 'includes/topbar.php'; ?>
            <div class="content-wrapper">
                
                <?php if ($message): ?>
                    <div class="alert alert-<?= $messageType ?>" style="background: <?= $messageType === 'success' ? 'rgba(16, 185, 129, 0.1)' : 'rgba(239, 68, 68, 0.1)' ?>; padding: 1rem; border-radius: 12px; color: <?= $messageType === 'success' ? '#10b981' : '#ef4444' ?>; border: 1px solid; margin-bottom: 1.5rem;">
                        <?= $message ?>
                    </div>
                <?php endif; ?>

                <div class="header-flex" style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 2rem;">
                    <div>
                        <h1 class="page-title">Bundle Library</h1>
                        <p style="color: var(--text-secondary); margin-top: 8px;">Curate and manage your high-converting studio packages</p>
                    </div>
                    <button class="btn-primary" id="add-bundle-btn">
                        <i class='bx bx-plus-circle'></i> New Bundle
                    </button>
                </div>

                <div class="card" style="margin-bottom: 2rem;">
                    <div style="display: flex; gap: 1rem; align-items: center;">
                        <div style="position: relative; flex: 1;">
                            <i class='bx bx-search' style="position: absolute; left: 1.25rem; top: 50%; transform: translateY(-50%); color: var(--brand-primary); font-size: 1.25rem;"></i>
                            <input type="text" id="bundleSearch" placeholder="Find bundles by name or category..." class="form-control" style="padding-left: 3.5rem;">
                        </div>
                    </div>
                </div>

                <div class="card" id="tableContainer" style="padding: 0;">
                    <!-- Content will be loaded via AJAX -->
                    <div style="text-align: center; padding: 3rem; color: rgba(255,255,255,0.3);">
                        <i class='bx bx-loader-alt bx-spin' style="font-size: 3rem; display: block; margin-bottom: 1rem;"></i>
                        Loading bundles...
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Redesigned Modal -->
    <div id="bundleModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTitle">Create New Bundle</h2>
                <button type="button" class="close-btn closeModalBtn">&times;</button>
            </div>
            
            <form id="bundleForm" method="POST">
                <?php CsrfService::insertField(); ?>
                <input type="hidden" name="action" id="formAction" value="create">
                <input type="hidden" name="bundle_id" id="bundle_id">
                <input type="hidden" name="long_description_value" id="long_description_value">

                <div class="modal-body">
                    <!-- SECTION 1: CORE IDENTITY -->
                    <div style="font-weight: 800; color: var(--brand-primary); text-transform: uppercase; letter-spacing: 2px; font-size: 0.75rem; margin-bottom: 24px; border-bottom: 1px solid var(--glass-border); padding-bottom: 8px;">1. Bundle Manifesto</div>
                    
                    <div class="form-group">
                        <label>BUNDLE NAME</label>
                        <input type="text" name="name" id="bundle_name" required placeholder="e.g. Master Producer Suite" class="form-control">
                    </div>

                    <div class="form-row" style="display: grid; grid-template-columns: 1fr 1.5fr; gap: 24px;">
                        <div class="form-group">
                            <label>CATEGORY</label>
                            <select name="category" id="bundle_category" class="form-control">
                                <?php foreach ($bundleCategories as $id => $label): ?>
                                    <option value="<?= $id ?>"><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>STATUS</label>
                            <div style="display: flex; align-items: center; gap: 12px; background: rgba(255,255,255,0.02); padding: 12px 16px; border-radius: 12px; border: 1px solid var(--glass-border);">
                                <label class="switch">
                                    <input type="checkbox" name="is_active" id="is_active" checked>
                                    <span class="slider"></span>
                                </label>
                                <span style="font-weight: 600; font-size: 0.9rem;">Mark as Operational</span>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>SHORT DESCRIPTION</label>
                        <textarea name="description" id="bundle_description" required placeholder="A catchy 1-2 sentence hook..." class="form-control" style="min-height: 80px;"></textarea>
                    </div>

                    <div class="form-group">
                        <label>DETAILED MANIFESTO (LONG DESCRIPTION)</label>
                        <div id="editor-container"></div>
                    </div>

                    <!-- SECTION 2: INCLUDED INVENTORY (MOVED UP) -->
                    <div style="font-weight: 800; color: var(--brand-primary); text-transform: uppercase; letter-spacing: 2px; font-size: 0.75rem; margin-top: 48px; margin-bottom: 24px; border-bottom: 1px solid var(--glass-border); padding-bottom: 8px;">2. Included Inventory</div>
                    
                    <div class="products-selector" style="background: rgba(255,255,255,0.02); padding: 24px; border-radius: 16px; border: 1px solid var(--glass-border);">
                        <div style="position: relative; margin-bottom: 20px;">
                            <i class='bx bx-search' style="position: absolute; left: 1.25rem; top: 50%; transform: translateY(-50%); color: var(--brand-primary); font-size: 1.25rem;"></i>
                            <input type="text" id="prodSearch" placeholder="Filter inventory..." class="form-control" style="padding-left: 3.5rem;">
                        </div>
                        <div class="products-grid" id="productsGrid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 12px; max-height: 300px; overflow-y: auto; padding-right: 8px;">
                            <?php foreach ($allProducts as $p): ?>
                                <label class="product-item" data-name="<?= strtolower($p['name']) ?>" style="display: flex; align-items: center; gap: 12px; background: rgba(255,255,255,0.03); padding: 12px; border-radius: 12px; border: 1px solid var(--glass-border); cursor: pointer; transition: all 0.2s;">
                                    <input type="checkbox" name="product_ids[]" value="<?= $p['id'] ?>" 
                                           data-tzs="<?= $p['price_tzs'] ?>"
                                           data-image="<?= formatImageUrl($p['image_url']) ?>"
                                           data-gallery="<?= htmlspecialchars(!empty($p['gallery_csv']) ? implode(',', array_map('formatImageUrl', explode(',', $p['gallery_csv']))) : '') ?>"
                                           style="width: 20px; height: 20px; accent-color: var(--brand-primary);" class="prod-check">
                                    <span style="font-size: 0.9rem; color: var(--text-primary); font-weight: 600;"><?= htmlspecialchars($p['name']) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- SECTION 3: PRICING STRATEGY -->
                    <div style="font-weight: 800; color: var(--brand-primary); text-transform: uppercase; letter-spacing: 2px; font-size: 0.75rem; margin-top: 48px; margin-bottom: 24px; border-bottom: 1px solid var(--glass-border); padding-bottom: 8px;">3. Economic Model</div>
                    
                    <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
                        <div class="form-group">
                            <label>TOTAL INVENTORY VALUE (TZS)</label>
                            <input type="number" name="original_price_tzs" id="original_tzs" required class="form-control" 
                                   oninput="convertPrice(this, 'original_price')">
                        </div>
                        <div class="form-group">
                            <label>VALUATION ($)</label>
                            <input type="number" step="0.01" name="original_price" id="original_price" required 
                                   readonly class="form-control" style="background: #ffffff; opacity: 0.6;"
                                   placeholder="Automatic calculation">
                        </div>
                    </div>
                    
                    <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
                        <div class="form-group">
                            <label>BUNDLE INVESTMENT (TZS)</label>
                            <input type="number" name="bundle_price_tzs" id="bundle_tzs" required class="form-control"
                                   oninput="convertPrice(this, 'bundle_price')">
                        </div>
                        <div class="form-group">
                            <label>FINAL PRICE ($)</label>
                            <input type="number" step="0.01" name="bundle_price" id="bundle_price" required 
                                   readonly class="form-control" style="background: #ffffff; opacity: 0.6;"
                                   placeholder="Automatic calculation">
                        </div>
                    </div>
                    
                    <div id="priceWarning" style="display:none; background: rgba(239, 68, 68, 0.1); color: #ef4444; padding: 12px; border-radius: 12px; border: 1px solid rgba(239, 68, 68, 0.2); margin-top: -12px; margin-bottom: 24px; font-size: 0.85rem; font-weight: 600;">
                        <i class='bx bx-error-circle'></i> Economic Anomaly: Bundle price exceeds total inventory value!
                    </div>
                    
                    <div class="form-group">
                        <label>DISCOUNT LABEL (%)</label>
                        <input type="number" name="discount_percentage" id="discount_percentage" value="0" class="form-control" style="max-width: 150px;">
                    </div>

                    <!-- SECTION 4: VISUAL PRESENTATION -->
                    <div style="font-weight: 800; color: var(--brand-primary); text-transform: uppercase; letter-spacing: 2px; font-size: 0.75rem; margin-top: 48px; margin-bottom: 24px; border-bottom: 1px solid var(--glass-border); padding-bottom: 8px;">4. Visual Interface</div>

                    <div class="form-group">
                        <label>BUNDLE COVER THUMBNAIL</label>
                        <div id="thumbnailPreviewContainer" style="display: none; margin-bottom: 16px; position: relative; width: 200px; aspect-ratio: 16/9; border-radius: 12px; overflow: hidden; border: 2px solid var(--brand-primary);">
                            <img id="thumbnailPreview" src="" style="width: 100%; height: 100%; object-fit: cover;">
                            <button type="button" onclick="clearCustomThumbnail()" style="position: absolute; top: 8px; right: 8px; background: rgba(239, 68, 68, 0.8); border: none; color: var(--text-primary); border-radius: 4px; padding: 4px; cursor: pointer;"><i class='bx bx-trash'></i></button>
                        </div>
                        <div id="thumbnailUploadArea">
                            <button type="button" onclick="document.getElementById('thumbnailUpload').click()" class="btn-primary" style="background: rgba(255,255,255,0.05); border: 1px solid var(--glass-border); padding: 12px 24px; width: 100%; justify-content: center;">
                                <i class='bx bx-image-add'></i> Upload Dedicated Cover
                            </button>
                            <input type="file" id="thumbnailUpload" accept="image/*" style="display: none;" onchange="handleThumbnailUpload(event)">
                            <p class="text-muted" style="margin-top: 8px; font-size: 0.7rem;">Upload a custom cover or select a "Main Image" from the repository below.</p>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>ASSET REPOSITORY</label>
                        <div class="image-option-switcher" style="display: flex; gap: 8px; margin-bottom: 16px;">
                            <button type="button" class="image-option-btn active" id="uploadOptionBtn" onclick="switchImageOption('upload')" style="background: rgba(255,255,255,0.05); border: 1px solid var(--glass-border); padding: 12px; border-radius: 12px; flex: 1; color: var(--text-primary); cursor: pointer; transition: 0.3s; display: flex; align-items: center; justify-content: center; gap: 8px; font-weight: 700;">
                                <i class='bx bx-upload'></i> Uplink Assets
                            </button>
                            <button type="button" class="image-option-btn" id="urlOptionBtn" onclick="switchImageOption('url')" style="background: rgba(255,255,255,0.05); border: 1px solid var(--glass-border); padding: 12px; border-radius: 12px; flex: 1; color: var(--text-primary); cursor: pointer; transition: 0.3s; display: flex; align-items: center; justify-content: center; gap: 8px; font-weight: 700;">
                                <i class='bx bx-link'></i> Virtual Link
                            </button>
                        </div>

                        <div id="uploadOption">
                            <div class="upload-area" onclick="document.getElementById('galleryUpload').click()" style="border: 2px dashed var(--glass-border); border-radius: 16px; padding: 40px; text-align: center; cursor: pointer; transition: 0.3s;">
                                <i class='bx bx-cloud-upload' style="font-size: 3rem; color: var(--brand-primary);"></i>
                                <div style="margin-top: 12px; font-weight: 700;">Initiate Asset Upload</div>
                                <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 4px;">PNG, JPG, WEBP (MAX 5MB)</div>
                            </div>
                            <input type="file" id="galleryUpload" multiple accept="image/*" style="display: none;" onchange="handleMultipleImageUpload(event)">
                        </div>

                        <div id="urlOption" style="display: none;">
                            <div style="display: flex; gap: 8px;">
                                <input type="url" id="image_url_input" placeholder="https://..." class="form-control">
                                <button type="button" class="btn-primary" onclick="addImageFromUrl()" style="padding: 0 20px;"><i class='bx bx-plus'></i></button>
                            </div>
                        </div>

                        <div id="imageGallery" class="image-gallery" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(100px, 1fr)); gap: 12px; margin-top: 20px;">
                            <!-- AJAX Gallery -->
                        </div>

                        <input type="hidden" name="image_url" id="mainImageUrl">
                        <input type="hidden" name="gallery_images_json" id="galleryImagesInput">
                    </div>

                    <div class="form-group">
                        <label>PROJECTION MODULE (VIDEO URL)</label>
                        <input type="url" name="video_url" id="video_url" placeholder="YouTube/Vimeo Embed Link" class="form-control">
                    </div>
                </div>

                <div class="modal-footer" style="padding: 32px; border-top: 1px solid var(--glass-border); display: flex; justify-content: flex-end; gap: 16px; background: rgba(0,0,0,0.2);">
                    <button type="button" class="btn-secondary closeModalBtn" style="background: transparent; border: 1px solid var(--glass-border); color: var(--text-primary); padding: 12px 24px; border-radius: 12px; font-weight: 700; cursor: pointer;">Abort</button>
                    <button type="submit" class="btn-primary">
                        <i class='bx bx-check-double'></i> Consolidate Bundle
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // INIT QUILL
        const quill = new Quill('#editor-container', { theme: 'snow' });
        const RATE = <?= json_encode($exchangeRate) ?>;
        const CSRF_TOKEN = '<?= CsrfService::getToken() ?>';

        let galleryImages = [];
        let mainImageIndex = 0;
        let customThumbnailUrl = null;

        function convertPrice(el, targetId) {
            const val = parseFloat(el.value) || 0;
            const target = document.getElementById(targetId);
            
            if (targetId.includes('tzs')) {
                // Not really possible with targetId logic, but defensive
            } else {
                target.value = (val / RATE).toFixed(2);
            }
            validatePrices();
        }

        // Add exchange rate auto-conversion to original_tzs as well
        document.getElementById('original_tzs')?.addEventListener('input', function() {
            document.getElementById('original_price').value = (parseFloat(this.value) / RATE || 0).toFixed(2);
            validatePrices();
        });

        document.getElementById('bundle_tzs')?.addEventListener('input', function() {
            document.getElementById('bundle_price').value = (parseFloat(this.value) / RATE || 0).toFixed(2);
            validatePrices();
        });

        function deleteBundle(id, name) {
            if (confirm(`Are you sure you want to terminate Bundle: ${name}?`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="csrf_token" value="${CSRF_TOKEN}">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="bundle_id" value="${id}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function calculateTotalOriginal() {
            let total = 0;
            document.querySelectorAll('.prod-check:checked').forEach(cb => {
                total += parseFloat(cb.dataset.tzs) || 0;
            });
            const originalTzs = document.getElementById('original_tzs');
            if (originalTzs) {
                originalTzs.value = total;
                document.getElementById('original_price').value = (total / RATE).toFixed(2);
            }
            validatePrices();
        }

        function validatePrices() {
            const original = parseFloat(document.getElementById('original_price').value) || 0;
            const bundle = parseFloat(document.getElementById('bundle_price').value) || 0;
            const warning = document.getElementById('priceWarning');
            
            if (bundle > original && bundle > 0 && original > 0) {
                warning.style.display = 'block';
            } else {
                warning.style.display = 'none';
            }
        }

        let searchTimeout;
        const tableContainer = document.getElementById('tableContainer');

        function fetchBundles(page = 1) {
            const q = document.getElementById('bundleSearch')?.value || '';
            fetch(`bundles.php?ajax=1&search=${q}&page=${page}`)
                .then(r => r.text())
                .then(html => {
                    tableContainer.innerHTML = html;
                    // Update URL without reload
                    const url = new URL(window.location);
                    url.searchParams.set('search', q);
                    url.searchParams.set('page', page);
                    window.history.pushState({}, '', url);
                });
        }

        document.getElementById('bundleSearch')?.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                fetchBundles(1);
            }, 500);
        });

        // Delegate pagination link clicks
        document.addEventListener('click', function(e) {
            const ajaxLink = e.target.closest('.ajax-page');
            if (ajaxLink) {
                e.preventDefault();
                const url = new URL(ajaxLink.href);
                const page = url.searchParams.get('page') || 1;
                fetchBundles(page);
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        });

        // Gallery Management
        function switchImageOption(option) {
            const urlOption = document.getElementById('urlOption');
            const uploadOption = document.getElementById('uploadOption');
            const urlBtn = document.getElementById('urlOptionBtn');
            const uploadBtn = document.getElementById('uploadOptionBtn');

            if (option === 'url') {
                urlOption.style.display = 'block';
                uploadOption.style.display = 'none';
                urlBtn.classList.add('active');
                uploadBtn.classList.remove('active');
            } else {
                urlOption.style.display = 'none';
                uploadOption.style.display = 'block';
                urlBtn.classList.remove('active');
                uploadBtn.classList.add('active');
            }
        }

        function addImageFromUrl() {
            const urlInput = document.getElementById('image_url_input');
            const url = urlInput.value.trim();
            if (!url) return;
            addImageToGallery(url);
            urlInput.value = '';
        }

        async function handleMultipleImageUpload(event) {
            const files = event.target.files;
            if (!files || files.length === 0) return;

            for (let i = 0; i < files.length; i++) {
                const formData = new FormData();
                formData.append('image', files[i]);
                formData.append('csrf_token', CSRF_TOKEN);

                try {
                    const response = await fetch('upload-image.php', {
                        method: 'POST',
                        body: formData
                    });
                    const result = await response.json();
                    if (result.success) {
                        addImageToGallery(result.url);
                    } else {
                        alert(`Upload failed: ${result.error}`);
                    }
                } catch (error) {
                    alert(`Error: ${error.message}`);
                }
            }
            event.target.value = '';
        }

        function addImageToGallery(url) {
            galleryImages.push(url);
            renderGallery();
        }

        function removeImageFromGallery(index) {
            galleryImages.splice(index, 1);
            if (mainImageIndex >= galleryImages.length) mainImageIndex = Math.max(0, galleryImages.length - 1);
            renderGallery();
        }

        function setMainImage(index) {
            mainImageIndex = index;
            renderGallery();
        }

        async function handleThumbnailUpload(event) {
            const file = event.target.files?.[0];
            if (!file) return;

            const formData = new FormData();
            formData.append('image', file);
            formData.append('csrf_token', CSRF_TOKEN);

            try {
                const response = await fetch('upload-image.php', { method: 'POST', body: formData });
                const result = await response.json();
                if (result.success) {
                    customThumbnailUrl = result.url;
                    renderGallery();
                } else alert(`Upload failed: ${result.error}`);
            } catch (error) { alert(`Error: ${error.message}`); }
            event.target.value = '';
        }

        function clearCustomThumbnail() {
            customThumbnailUrl = null;
            renderGallery();
        }

        function renderGallery() {
            const gallery = document.getElementById('imageGallery');
            const mainInput = document.getElementById('mainImageUrl');
            const galleryInput = document.getElementById('galleryImagesInput');
            const thumbPreview = document.getElementById('thumbnailPreview');
            const thumbPreviewContainer = document.getElementById('thumbnailPreviewContainer');
            
            // Handle Custom Thumbnail Preview
            if (customThumbnailUrl) {
                thumbPreview.src = customThumbnailUrl;
                thumbPreviewContainer.style.display = 'block';
            } else {
                thumbPreviewContainer.style.display = 'none';
            }

            if (galleryImages.length === 0) {
                gallery.innerHTML = '<div class="gallery-empty"><i class="bx bx-images" style="font-size: 2rem; display: block; margin-bottom: 0.5rem;"></i>No images added yet</div>';
            } else {
                gallery.innerHTML = galleryImages.map((url, index) => `
                    <div class="gallery-item ${(index === mainImageIndex && !customThumbnailUrl) ? 'main-image' : ''}" data-index="${index}">
                        <img src="${url}" alt="Gallery item">
                        <div class="gallery-item-actions">
                            ${index !== mainImageIndex ? `<button type="button" class="set-main-btn" onclick="setMainImage(${index})" title="Set as main"><i class="bx bx-star"></i></button>` : ''}
                            <button type="button" class="delete-btn" onclick="removeImageFromGallery(${index})" title="Remove"><i class="bx bx-trash"></i></button>
                        </div>
                    </div>
                `).join('');
            }
            
            mainInput.value = customThumbnailUrl || galleryImages[mainImageIndex] || '';
            galleryInput.value = JSON.stringify(galleryImages);
        }

        function openCreateModal() {
            document.getElementById('bundleForm').reset();
            document.getElementById('formAction').value = 'create';
            document.getElementById('modalTitle').innerText = 'New Bundle';
            quill.setContents([]);
            galleryImages = [];
            mainImageIndex = 0;
            customThumbnailUrl = null;
            renderGallery();
            document.querySelectorAll('.product-item').forEach(i => i.classList.remove('selected'));
            document.getElementById('bundleModal').classList.add('active');
        }

        async function openEditModal(bundle) {
            document.getElementById('formAction').value = 'update';
            document.getElementById('bundle_id').value = bundle.id;
            document.getElementById('bundle_name').value = bundle.name;
            document.getElementById('bundle_category').value = bundle.category;
            document.getElementById('bundle_description').value = bundle.description;
            document.getElementById('video_url').value = bundle.video_url;
            document.getElementById('original_price').value = bundle.original_price;
            document.getElementById('bundle_price').value = bundle.bundle_price;
            document.getElementById('original_tzs').value = bundle.original_price_tzs;
            document.getElementById('bundle_tzs').value = bundle.bundle_price_tzs;
            document.getElementById('discount_percentage').value = bundle.discount_percentage;
            document.getElementById('is_active').checked = bundle.is_active == 1;
            quill.root.innerHTML = bundle.long_description || '';

            // Fetch and set products
            document.querySelectorAll('.prod-check').forEach(cb => {
                cb.checked = false;
                cb.closest('.product-item').classList.remove('selected');
            });

            // Need to fetch products for this bundle
            try {
                const response = await fetch(`../api/bundles/detail.php?id=${bundle.id}`);
                const result = await response.json();
                if (result.success && result.data.products) {
                    result.data.products.forEach(p => {
                        const cb = document.querySelector(`.prod-check[value="${p.id}"]`);
                        if (cb) {
                            cb.checked = true;
                            cb.closest('.product-item').classList.add('selected');
                        }
                    });
                    
                    // Populate gallery
                    galleryImages = result.data.gallery_images || [];
                    
                    // Logic to discern if image_url is a gallery image or a custom thumbnail
                    if (galleryImages.includes(bundle.image_url)) {
                        mainImageIndex = galleryImages.indexOf(bundle.image_url);
                        customThumbnailUrl = null;
                    } else {
                        customThumbnailUrl = bundle.image_url;
                        mainImageIndex = 0;
                    }
                    renderGallery();
                }
            } catch (e) {
                console.error("Error loading bundle details:", e);
                galleryImages = [bundle.image_url];
                mainImageIndex = 0;
                renderGallery();
            }

            document.getElementById('modalTitle').innerText = 'Edit Bundle';
            document.getElementById('bundleModal').classList.add('active');
        }

        function closeModal() {
            document.getElementById('bundleModal')?.classList.remove('active');
        }

        function filterSelector(q) {
            q = q.toLowerCase();
            document.querySelectorAll('.product-item').forEach(item => {
                const name = item.getAttribute('data-name') || '';
                item.style.display = name.includes(q) ? 'flex' : 'none';
            });
        }

        function toggleHighlight(cb) {
            const item = cb.closest('.product-item');
            if (item) {
                const imgUrl = cb.getAttribute('data-image');
                const galleryCsv = cb.getAttribute('data-gallery') || '';
                const pImages = galleryCsv ? galleryCsv.split(',').map(s => s.trim()).filter(s => s) : [];
                
                // Ensure main image is included in calculations
                if (imgUrl && !pImages.includes(imgUrl)) {
                    pImages.unshift(imgUrl);
                }

                if (cb.checked) {
                    item.classList.add('selected');
                    // Automatically add all product images to gallery if not already there
                    pImages.forEach(url => {
                        if (url && !galleryImages.includes(url)) {
                            addImageToGallery(url);
                        }
                    });
                } else {
                    item.classList.remove('selected');
                    // Remove images only if they are not shared by other checked products
                    const otherSelectedImages = [];
                    document.querySelectorAll('.prod-check:checked').forEach(otherCb => {
                        const otherImg = otherCb.getAttribute('data-image');
                        const otherCsv = otherCb.getAttribute('data-gallery') || '';
                        if (otherImg) otherSelectedImages.push(otherImg);
                        if (otherCsv) otherCsv.split(',').forEach(s => otherSelectedImages.push(s.trim()));
                    });

                    pImages.forEach(url => {
                        if (!otherSelectedImages.includes(url)) {
                            const index = galleryImages.indexOf(url);
                            if (index !== -1) {
                                removeImageFromGallery(index);
                            }
                        }
                    });
                }
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('prodSearch')?.addEventListener('input', function() {
                filterSelector(this.value);
            });
            document.getElementById('add-bundle-btn')?.addEventListener('click', openCreateModal);

            document.addEventListener('click', function(e) {
                if (e.target.closest('.closeModalBtn')) closeModal();
                if (e.target.closest('.edit-bundle-btn')) {
                    const btn = e.target.closest('.edit-bundle-btn');
                    openEditModal(JSON.parse(btn.getAttribute('data-bundle')));
                }
            });

            document.addEventListener('change', function(e) {
                if (e.target.classList.contains('prod-check')) {
                    toggleHighlight(e.target);
                    calculateTotalOriginal();
                }
            });

            document.addEventListener('submit', function(e) {
                if (e.target.id === 'bundleForm') {
                    document.getElementById('long_description_value').value = quill.root.innerHTML;
                }
            });

            fetchBundles();
        });
    </script>
</body>
</html>
