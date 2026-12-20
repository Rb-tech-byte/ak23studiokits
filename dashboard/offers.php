<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../api/config.php';

// Ensure tables exist
$pdo->exec("
    CREATE TABLE IF NOT EXISTS offers (
        id VARCHAR(64) PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        badge_label VARCHAR(64) DEFAULT 'Sale',
        banner_text VARCHAR(255) DEFAULT NULL,
        ends_at DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Remove legacy columns if they exist
try {
    $pdo->exec("ALTER TABLE offers DROP COLUMN starts_at");
} catch (PDOException $e) {}
try {
    $pdo->exec("ALTER TABLE offers DROP COLUMN max_items");
} catch (PDOException $e) {}


$pdo->exec("
    CREATE TABLE IF NOT EXISTS offer_items (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        offer_id VARCHAR(64) NOT NULL,
        product_id CHAR(36) NOT NULL,
        discount_price_usd DECIMAL(10,2) NOT NULL,
        discount_price_tzs DECIMAL(12,2) NOT NULL,
        offer_stock INT DEFAULT 0,
        sold_count INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uk_offer_product (offer_id, product_id),
        INDEX idx_offer_items_offer (offer_id),
        INDEX idx_offer_items_product (product_id),
        CONSTRAINT fk_offer_items_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!CsrfService::validate($_POST['csrf_token'] ?? '')) {
        $message = "Security validation failed. Please refresh and try again.";
        $messageType = "error";
    } else {
        try {
            if ($_POST['action'] === 'create_sample') {
                $sampleProducts = $pdo->query("SELECT id, price_usd, price_tzs FROM products WHERE is_active = 1 ORDER BY sales_count DESC, created_at DESC LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
                if (empty($sampleProducts)) {
                    throw new Exception('No active products available for sample offer.');
                }

                $offerId = 'off-' . bin2hex(random_bytes(4));
                $endsAt = date('Y-m-d H:i:s', strtotime("+7 days"));

                $stmt = $pdo->prepare("INSERT INTO offers (id, name, badge_label, ends_at) VALUES (?, ?, ?, ?)");
                $stmt->execute([$offerId, 'Weekend Studio Deals', 'Limited Offer', $endsAt]);

                $itemStmt = $pdo->prepare("INSERT INTO offer_items (offer_id, product_id, discount_price_usd, discount_price_tzs, offer_stock) VALUES (?, ?, ?, ?, ?)");
                foreach ($sampleProducts as $p) {
                    $usd = max(1, round(((float)$p['price_usd']) * 0.8, 2));
                    $tzs = max(1000, round(((float)$p['price_tzs']) * 0.8, 2));
                    $itemStmt->execute([$offerId, $p['id'], $usd, $tzs, 10]);
                }

                CacheService::clear();
                $message = 'Sample offer created successfully.';
            } elseif ($_POST['action'] === 'delete') {
                $stmt = $pdo->prepare("DELETE FROM offers WHERE id = ?");
                $stmt->execute([$_POST['offer_id']]);
                CacheService::clear();
                $message = 'Offer deleted successfully.';
            } else {
                $offerId = $_POST['offer_id'] ?: ('off-' . bin2hex(random_bytes(4)));
                $name = trim($_POST['name']);
                $badge = trim($_POST['badge_label'] ?: 'Sale');
                $banner = trim($_POST['banner_text'] ?: '');
                
                // Handle Duration vs Datetime
                if (isset($_POST['duration_type']) && $_POST['duration_type'] === 'days') {
                    $days = (int)$_POST['duration_days'];
                    $endsAt = date('Y-m-d H:i:s', strtotime("+$days days"));
                } else {
                    $endsAt = $_POST['ends_at'];
                }
                
                $productIds = $_POST['product_id'] ?? [];
                $usdPrices = $_POST['discount_price_usd'] ?? [];
                $tzsPrices = $_POST['discount_price_tzs'] ?? [];
                $stockLimits = $_POST['offer_stock'] ?? [];

                if (empty($productIds)) {
                    throw new Exception('Select at least one product.');
                }

                $pdo->beginTransaction();
                $existsStmt = $pdo->prepare("SELECT COUNT(*) FROM offers WHERE id = ?");
                $existsStmt->execute([$offerId]);
                $exists = (int)$existsStmt->fetchColumn() > 0;

                if ($exists) {
                    $stmt = $pdo->prepare("UPDATE offers SET name=?, badge_label=?, banner_text=?, ends_at=? WHERE id=?");
                    $stmt->execute([$name, $badge, $banner, $endsAt, $offerId]);
                    
                    // We don't delete all items if we want to preserve sold_count for existing items
                    // Better to update or smartly replace. For now, we'll replace but keep sold_count if product_id matches.
                    $existingItems = $pdo->prepare("SELECT product_id, sold_count FROM offer_items WHERE offer_id = ?");
                    $existingItems->execute([$offerId]);
                    $soldMap = $existingItems->fetchAll(PDO::FETCH_KEY_PAIR);
                    
                    $pdo->prepare("DELETE FROM offer_items WHERE offer_id = ?")->execute([$offerId]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO offers (id, name, badge_label, banner_text, ends_at) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$offerId, $name, $badge, $banner, $endsAt]);
                    $soldMap = [];
                }

                $insert = $pdo->prepare("INSERT INTO offer_items (offer_id, product_id, discount_price_usd, discount_price_tzs, offer_stock, sold_count) VALUES (?, ?, ?, ?, ?, ?)");
                foreach ($productIds as $idx => $pid) {
                    $u = isset($usdPrices[$idx]) ? (float)$usdPrices[$idx] : 0;
                    $t = isset($tzsPrices[$idx]) ? (float)$tzsPrices[$idx] : ($u * EXCHANGE_RATE);
                    $s = isset($stockLimits[$idx]) ? (int)$stockLimits[$idx] : 0;
                    $sold = $soldMap[$pid] ?? 0;
                    
                    if ($u <= 0 && $t > 0) $u = round($t / EXCHANGE_RATE, 2);
                    if ($t <= 0 && $u > 0) $t = round($u * EXCHANGE_RATE, 2);
                    $insert->execute([$offerId, $pid, $u, $t, $s, $sold]);
                }
                $pdo->commit();
                CacheService::clear();
                $message = 'Offer saved successfully.';
            }
            $messageType = 'success';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $message = $e->getMessage();
            $messageType = 'error';
        }
    }
}

$products = $pdo->query("
    SELECT id, name, price_usd, price_tzs, image_url, 'product' AS item_type
    FROM products
    WHERE is_active = 1
    ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$bundles = [];
try {
    $bundles = $pdo->query("
        SELECT id, name, bundle_price AS price_usd, bundle_price_tzs AS price_tzs, image_url, 'bundle' AS item_type
        FROM bundles
        WHERE is_active = 1
        ORDER BY name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $bundles = [];
}

$allOfferProducts = array_merge($products, $bundles);
usort($allOfferProducts, function ($a, $b) {
    return strcasecmp($a['name'] ?? '', $b['name'] ?? '');
});
$offers = $pdo->query("
    SELECT o.*,
           COUNT(oi.id) AS item_count
    FROM offers o
    LEFT JOIN offer_items oi ON oi.offer_id COLLATE utf8mb4_unicode_ci = o.id COLLATE utf8mb4_unicode_ci
    GROUP BY o.id
    ORDER BY o.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_NAME ?> Admin | Offer Manager</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include 'includes/theme_script.php'; ?>
    <style>
        .offer-item-row {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr auto;
            gap: 1rem;
            background: rgba(255, 255, 255, 0.03);
            padding: 1rem;
            border-radius: var(--radius-md);
            margin-bottom: 1rem;
            border: 1px solid var(--border-color);
            align-items: center;
        }
        @media (max-width: 768px) {
            .offer-item-row {
                grid-template-columns: 1fr;
                gap: 0.75rem;
            }
        }
        .currency-input-group {
            position: relative;
            display: flex;
            align-items: center;
        }
        .currency-input-group span {
            position: absolute;
            left: 1rem;
            color: var(--text-muted);
            font-size: 0.75rem;
            font-weight: 800;
            pointer-events: none;
            background: var(--bg-dark);
            padding: 2px 4px;
            border-radius: 4px;
            border: 1px solid var(--border-color);
        }
        .currency-input-group input {
            padding-left: 3.5rem !important;
        }
        .status-pill {
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        .status-active { background: rgba(16, 185, 129, 0.1); color: var(--success-green); }
        .status-scheduled { background: rgba(59, 130, 246, 0.1); color: #3b82f6; }
        .status-expired { background: rgba(239, 68, 68, 0.1); color: var(--danger-red); }
        
        .empty-offers {
            text-align: center;
            padding: 3rem;
            color: var(--text-muted);
        }
        
        /* Searchable Select Styles */
        .searchable-select-wrapper .product-option:hover {
            background: rgba(251, 176, 52, 0.1) !important;
        }
        .search-trigger:hover {
            border-color: var(--brand-primary) !important;
        }
        .product-search-input:focus {
            background: white !important;
            border-color: var(--brand-primary) !important;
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
                <div class="alert alert-<?= $messageType === 'success' ? 'success' : 'error' ?>">
                    <i class='bx <?= $messageType === 'success' ? 'bx-check-circle' : 'bx-error-circle' ?>'></i>
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <div class="page-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:1rem;">
                <div>
                    <h1 class="page-title">Offer Manager</h1>
                    <p style="color:var(--text-secondary)">Manage promotional offers and time-limited discounts.</p>
                </div>
                <form method="POST">
                    <?php CsrfService::insertField(); ?>
                    <input type="hidden" name="action" value="create_sample">
                    <button type="submit" class="btn btn-primary">
                        <i class='bx bx-plus-circle'></i> Generate Sample Offer
                    </button>
                </form>
            </div>

            <div class="card" style="margin-bottom: 3rem; overflow: visible;">
                <div class="card-header">
                    <h3 class="card-title" id="form-title">Create New Offer</h3>
                </div>
                <div class="card-body" style="padding: 1.5rem;">
                    <form method="POST" id="offerForm">
                        <?php CsrfService::insertField(); ?>
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="offer_id" id="offer_id">
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Offer Name</label>
                                <input name="name" id="name" class="form-control" placeholder="e.g. Black Friday Special" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Badge Label</label>
                                <input name="badge_label" id="badge_label" class="form-control" value="Sale" placeholder="e.g. HOT, -50%">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Banner Text (Optional)</label>
                                <input name="banner_text" id="banner_text" class="form-control" placeholder="e.g. Flash Sale, Limited time">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Offer Duration</label>
                                <div style="display: flex; gap: 0.5rem;">
                                    <select name="duration_type" id="duration_type" class="form-control" style="flex: 1;" onchange="toggleDurationInput()">
                                        <option value="days">Duration (Days)</option>
                                        <option value="custom">Specific Date/Time</option>
                                    </select>
                                    <input type="number" name="duration_days" id="duration_days" class="form-control" style="flex: 1;" placeholder="Number of days" min="1" value="7">
                                    <input type="datetime-local" name="ends_at" id="ends_at" class="form-control" style="flex: 1; display: none;">
                                </div>
                            </div>
                        </div>


                        <div style="margin-top: 1rem;">
                            <h4 style="margin-bottom: 1rem; display:flex; align-items:center; gap:0.5rem;">
                                <i class='bx bx-shopping-bag'></i> Offer Products
                            </h4>
                            <div id="offer-items-container">
                                <!-- Rows added via JS -->
                            </div>
                            <div style="display:flex; gap:1rem; margin-top:1rem;">
                                <button type="button" class="btn" style="background: rgba(79, 70, 229, 0.1); color: var(--brand-primary);" onclick="addRow()">
                                    <i class='bx bx-plus'></i> Add Product
                                </button>
                                <button type="submit" class="btn btn-primary" id="save-btn">Save Offer</button>
                                <button type="button" class="btn" style="display:none;" id="cancel-edit" onclick="resetForm()">Cancel Edit</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Existing Offers</h3>
                </div>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Period</th>
                                <th>Products</th>
                                <th>Status</th>
                                <th style="text-align:right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($offers)): ?>
                            <tr><td colspan="5" class="empty-offers">No offers found. Create one above!</td></tr>
                        <?php else: ?>
                            <?php foreach ($offers as $offer):
                                $now = time();
                                $endTs = strtotime($offer['ends_at']);
                                if ($endTs < $now) {
                                    $status = 'Expired';
                                    $statusClass = 'status-expired';
                                } else {
                                    $status = 'Active';
                                    $statusClass = 'status-active';
                                }
                            ?>
                                <tr>
                                    <td>
                                        <div style="font-weight:600;"><?= htmlspecialchars($offer['name']) ?></div>
                                        <div style="font-size:0.75rem; color:var(--text-muted);"><?= htmlspecialchars($offer['badge_label']) ?></div>
                                    </td>
                                    <td>
                                        <div style="font-size:0.8rem;">Ends on <?= date('M j, Y H:i', $endTs) ?></div>
                                    </td>
                                    <td><span class="badge" style="background:rgba(255,255,255,0.05)"><?= (int)$offer['item_count'] ?> items</span></td>
                                    <td><span class="status-pill <?= $statusClass ?>"><?= $status ?></span></td>
                                    <td style="text-align:right;">
                                        <div style="display:flex; justify-content:flex-end; gap:0.5rem;">
                                            <button class="btn" style="padding:0.5rem; background:rgba(59, 130, 246, 0.1); color:#3b82f6;" onclick="loadOffer('<?= $offer['id'] ?>')" title="Edit">
                                                <i class='bx bx-edit-alt'></i>
                                            </button>
                                            <form method="POST" onsubmit="return confirm('Are you sure you want to delete this offer?');">
                                                <?php CsrfService::insertField(); ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="offer_id" value="<?= htmlspecialchars($offer['id']) ?>">
                                                <button class="btn" style="padding:0.5rem; background:rgba(239, 68, 68, 0.1); color:var(--danger-red);" type="submit" title="Delete">
                                                    <i class='bx bx-trash'></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
const EXCHANGE_RATE = <?= EXCHANGE_RATE ?>;
const products = <?= json_encode($allOfferProducts, JSON_UNESCAPED_UNICODE) ?>;
const offerMap = {};
<?php foreach ($offers as $o):
    $it = $pdo->prepare("SELECT * FROM offer_items WHERE offer_id = ?");
    $it->execute([$o['id']]);
?>
offerMap['<?= $o['id'] ?>'] = {
  id: '<?= $o['id'] ?>',
  name: <?= json_encode($o['name']) ?>,
  badge_label: <?= json_encode($o['badge_label']) ?>,
  banner_text: <?= json_encode($o['banner_text']) ?>,
  ends_at: '<?= date('Y-m-d\TH:i', strtotime($o['ends_at'])) ?>',
  items: <?= json_encode($it->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE) ?>
};
<?php endforeach; ?>

function toggleDurationInput() {
    const type = document.getElementById('duration_type').value;
    const days = document.getElementById('duration_days');
    const ends = document.getElementById('ends_at');
    
    if (type === 'days') {
        days.style.display = 'block';
        ends.style.display = 'none';
        ends.required = false;
    } else {
        days.style.display = 'none';
        ends.style.display = 'block';
        ends.required = true;
    }
}

// Escape helper for safe HTML attributes / labels
function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function getTypeBadge(itemType) {
    if (itemType === 'bundle') {
        return `<span style="display:inline-block;margin-left:6px;padding:1px 6px;border-radius:4px;font-size:0.65rem;font-weight:700;text-transform:uppercase;background:rgba(251,176,52,0.18);color:#FBB034;border:1px solid rgba(251,176,52,0.35);vertical-align:middle;">Bundle</span>`;
    }
    return '';
}

// Custom Searchable Select Logic
function createSearchableSelect(selectedId = '') {
    const wrapper = document.createElement('div');
    wrapper.className = 'searchable-select-wrapper';
    wrapper.style.position = 'relative';
    
    const selectedProduct = products.find(p => p.id === selectedId);
    const placeholderImg = 'https://via.placeholder.com/40';
    
    wrapper.innerHTML = `
        <div class="search-trigger" style="display: flex; align-items: center; gap: 0.75rem; padding: 0.75rem; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 12px; cursor: pointer;">
            <img src="${escapeHtml(selectedProduct?.image_url || placeholderImg)}" style="width: 32px; height: 32px; border-radius: 6px; object-fit: cover;">
            <div class="trigger-label" style="flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 0.9rem;">
                ${selectedProduct ? `${escapeHtml(selectedProduct.name)}${getTypeBadge(selectedProduct.item_type)}` : 'Select a product or bundle...'}
            </div>
            <i class='bx bx-chevron-down'></i>
        </div>
        <input type="hidden" name="product_id[]" value="${escapeHtml(selectedId)}">
        <div class="search-dropdown" style="display: none; position: absolute; top: 100%; left: 0; right: 0; background: var(--bg-card); border: 2px solid var(--brand-primary); border-radius: 12px; z-index: 9999; margin-top: 8px; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.3), 0 8px 10px -6px rgba(0, 0, 0, 0.3); overflow: hidden;">
            <div style="padding: 0.5rem; border-bottom: 1px solid var(--border-color);">
                <input type="text" class="form-control product-search-input" placeholder="Search products or bundles..." style="background: var(--bg-dark); color: var(--text-primary); border: 1px solid var(--border-color);">
            </div>
            <div class="product-list" style="max-height: 250px; overflow-y: auto;">
                ${products.map(p => `
                    <div class="product-option" data-id="${escapeHtml(p.id)}" data-name="${escapeHtml(p.name)}" data-img="${escapeHtml(p.image_url || placeholderImg)}" data-type="${escapeHtml(p.item_type || 'product')}" style="display: flex; align-items: center; gap: 0.75rem; padding: 0.75rem; cursor: pointer; transition: 0.2s;">
                        <img src="${escapeHtml(p.image_url || placeholderImg)}" style="width: 32px; height: 32px; border-radius: 6px; object-fit: cover;">
                        <div style="min-width:0;">
                            <div style="font-size: 0.9rem; font-weight: 500;">${escapeHtml(p.name)}${getTypeBadge(p.item_type)}</div>
                            <div style="font-size: 0.75rem; color: var(--text-muted);">Normal: TZS ${parseFloat(p.price_tzs || 0).toLocaleString()}</div>
                        </div>
                    </div>
                `).join('')}
            </div>
        </div>
    `;
    
    const trigger = wrapper.querySelector('.search-trigger');
    const triggerLabel = wrapper.querySelector('.trigger-label');
    const dropdown = wrapper.querySelector('.search-dropdown');
    const searchInput = wrapper.querySelector('.product-search-input');
    const list = wrapper.querySelector('.product-list');
    const hiddenInput = wrapper.querySelector('input[name="product_id[]"]');
    
    trigger.addEventListener('click', () => {
        const isOpen = dropdown.style.display === 'block';
        document.querySelectorAll('.search-dropdown').forEach(d => d.style.display = 'none');
        document.querySelectorAll('.offer-item-row').forEach(r => r.style.zIndex = '1');
        dropdown.style.display = isOpen ? 'none' : 'block';
        if (!isOpen) {
            wrapper.closest('.offer-item-row').style.zIndex = '999';
            searchInput.focus();
        }
    });
    
    searchInput.addEventListener('input', (e) => {
        const term = e.target.value.toLowerCase();
        list.querySelectorAll('.product-option').forEach(opt => {
            const name = opt.dataset.name.toLowerCase();
            const type = (opt.dataset.type || 'product').toLowerCase();
            opt.style.display = (name.includes(term) || type.includes(term)) ? 'flex' : 'none';
        });
    });
    
    list.querySelectorAll('.product-option').forEach(opt => {
        opt.addEventListener('click', () => {
            const id = opt.dataset.id;
            const name = opt.dataset.name;
            const img = opt.dataset.img;
            const type = opt.dataset.type || 'product';
            
            trigger.querySelector('img').src = img;
            triggerLabel.innerHTML = `${escapeHtml(name)}${getTypeBadge(type)}`;
            hiddenInput.value = id;
            dropdown.style.display = 'none';
        });
    });
    
    return wrapper;
}

function handleConversion(input, type) {
    const row = input.closest('.offer-item-row');
    const tzsInput = row.querySelector('[name="discount_price_tzs[]"]');
    const usdInput = row.querySelector('[name="discount_price_usd[]"]');
    
    if (type === 'tzs') {
        const tzs = parseFloat(input.value) || 0;
        usdInput.value = (tzs / EXCHANGE_RATE).toFixed(2);
    } else {
        const usd = parseFloat(input.value) || 0;
        tzsInput.value = (usd * EXCHANGE_RATE).toFixed(2);
    }
}

function addRow(item = null) {
    const container = document.getElementById('offer-items-container');
    const row = document.createElement('div');
    row.className = 'offer-item-row';
    row.style.background = 'rgba(255,255,255,0.02)';
    row.style.border = '1px solid var(--border-color)';
    row.style.padding = '1.25rem';
    row.style.borderRadius = '16px';
    row.style.marginBottom = '1rem';
    row.style.position = 'relative';
    row.style.zIndex = '1';
    
    const usd = item ? parseFloat(item.discount_price_usd).toFixed(2) : '';
    const tzs = item ? parseFloat(item.discount_price_tzs).toFixed(2) : '';
    const stock = item ? (item.offer_stock || 0) : '';
    const sold = item ? (item.sold_count || 0) : 0;

    const selectCol = document.createElement('div');
    selectCol.className = 'form-group';
    selectCol.style.marginBottom = '0';
    selectCol.appendChild(createSearchableSelect(item?.product_id || ''));
    if (item) {
        const soldLabel = document.createElement('div');
        soldLabel.style.cssText = 'font-size:0.7rem; color:var(--text-muted); margin-top:0.5rem; display:flex; align-items:center; gap:0.25rem;';
        soldLabel.innerHTML = `<i class='bx bx-cart-alt'></i> Sold: ${sold} units`;
        selectCol.appendChild(soldLabel);
    }

    row.appendChild(selectCol);
    
    row.insertAdjacentHTML('beforeend', `
        <div class="currency-input-group">
            <span>TZS</span>
            <input type="number" name="discount_price_tzs[]" class="form-control" value="${tzs}" placeholder="0.00" step="0.01" oninput="handleConversion(this, 'tzs')" required>
        </div>
        <div class="currency-input-group">
            <span>USD</span>
            <input type="number" name="discount_price_usd[]" class="form-control" value="${usd}" placeholder="0.00" step="0.01" oninput="handleConversion(this, 'usd')" required>
        </div>
        <div class="form-group" style="margin-bottom:0;">
            <input type="number" name="offer_stock[]" class="form-control" value="${stock}" placeholder="Stock Limit" required>
        </div>
        <button type="button" class="btn" style="padding:0.75rem; color:var(--danger-red); background:rgba(239, 68, 68, 0.05); border-radius:12px;" onclick="this.closest('.offer-item-row').remove()">
            <i class='bx bx-trash' style="font-size:1.25rem;"></i>
        </button>
    `);
    
    container.appendChild(row);
}

function loadOffer(id) {
    const o = offerMap[id];
    if (!o) return;
    
    document.getElementById('form-title').innerText = 'Edit Offer: ' + o.name;
    document.getElementById('offer_id').value = o.id;
    document.getElementById('name').value = o.name || '';
    document.getElementById('badge_label').value = o.badge_label || 'Sale';
    document.getElementById('banner_text').value = o.banner_text || '';
    
    // For editing, we use custom date
    document.getElementById('duration_type').value = 'custom';
    document.getElementById('ends_at').value = o.ends_at || '';
    toggleDurationInput();
    
    document.getElementById('cancel-edit').style.display = 'inline-flex';
    document.getElementById('save-btn').innerText = 'Update Offer';
    
    const container = document.getElementById('offer-items-container');
    container.innerHTML = '';
    if (o.items && o.items.length > 0) {
        o.items.forEach(addRow);
    } else {
        addRow();
    }
    
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function resetForm() {
    document.getElementById('offerForm').reset();
    document.getElementById('offer_id').value = '';
    document.getElementById('form-title').innerText = 'Create New Offer';
    document.getElementById('cancel-edit').style.display = 'none';
    document.getElementById('save-btn').innerText = 'Save Offer';
    document.getElementById('offer-items-container').innerHTML = '';
    document.getElementById('duration_type').value = 'days';
    toggleDurationInput();
    addRow();
}

// Close dropdowns when clicking outside
document.addEventListener('click', (e) => {
    if (!e.target.closest('.searchable-select-wrapper')) {
        document.querySelectorAll('.search-dropdown').forEach(d => d.style.display = 'none');
    }
});

// Initialize with one row if empty
if (document.getElementById('offer-items-container').children.length === 0) {
    addRow();
}
</script>
</body>
</html>
