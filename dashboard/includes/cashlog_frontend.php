<?php
/* Cash Payments front-end for POS system */
$itemsPerPage = 10;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $itemsPerPage;

$statusFilter = $_GET['status'] ?? 'all';
$search = $_GET['search'] ?? '';

$where = "WHERE 1=1";
$params = [];
if ($statusFilter !== 'all') { $where .= " AND cp.status = ?"; $params[] = $statusFilter; }
if ($search) {
    $where .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR o.order_number LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm; $params[] = $searchTerm; $params[] = $searchTerm;
}

$countQuery = "SELECT COUNT(*) FROM cash_payments cp JOIN users u ON cp.user_id = u.id LEFT JOIN orders o ON cp.order_id = o.id $where";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalItems = $countStmt->fetchColumn();
$totalPages = ceil($totalItems / $itemsPerPage);

$query = "
    SELECT cp.*, u.full_name, u.email, o.order_number, o.total_tzs, o.total_usd
    FROM cash_payments cp
    JOIN users u ON cp.user_id = u.id
    LEFT JOIN orders o ON cp.order_id = o.id
    $where
    ORDER BY cp.created_at DESC
    LIMIT ? OFFSET ?
";
$stmt = $pdo->prepare($query);
$idx = 1;
foreach ($params as $p) { $stmt->bindValue($idx++, $p); }
$stmt->bindValue($idx++, $itemsPerPage, PDO::PARAM_INT);
$stmt->bindValue($idx++, $offset, PDO::PARAM_INT);
$stmt->execute();
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Stats
$stats = $pdo->query("
    SELECT COUNT(*) as total,
           SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
           SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved
    FROM cash_payments
")->fetch(PDO::FETCH_ASSOC);
?>
<div class="pos-panel <?= $tab === 'cashlog' ? 'active' : '' ?>" style="padding:1rem;">
    <div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:1rem;">
        <div>
            <h2 style="font-size:1.5rem; margin-bottom:0.25rem;">Cash Log</h2>
            <p style="color:var(--text-secondary); font-size:0.9rem;">Manage manual offline payments</p>
        </div>
        <div style="display:flex; gap:1rem;">
            <a href="?action=export_csv_cash&status=<?= $statusFilter ?>&search=<?= urlencode($search) ?>" class="btn" style="background:var(--bg-body); color:var(--text-primary); border-radius:10px; padding:0.5rem 1rem; border:1px solid var(--border-color); text-decoration:none;">
                <i class='bx bx-download'></i> Export
            </a>
            <button class="btn btn-record-cash" style="background:var(--brand-primary); color:white; border-radius:10px; padding:0.5rem 1rem; border:none; cursor:pointer;">
                <i class='bx bx-plus'></i> Record
            </button>
        </div>
    </div>

    <!-- Stats -->
    <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:1rem; margin-bottom:1.5rem;">
        <div style="background:var(--card-bg); border:1px solid var(--border-color); padding:1rem; border-radius:14px;">
            <div style="color:var(--text-secondary); font-size:0.8rem; font-weight:600;">Total Requests</div>
            <div style="font-size:1.5rem; font-weight:800;"><?= number_format($stats['total'] ?? 0) ?></div>
        </div>
        <div style="background:var(--card-bg); border:1px solid var(--border-color); padding:1rem; border-radius:14px;">
            <div style="color:var(--accent-orange); font-size:0.8rem; font-weight:600;">Pending</div>
            <div style="font-size:1.5rem; font-weight:800; color:var(--accent-orange);"><?= number_format($stats['pending'] ?? 0) ?></div>
        </div>
        <div style="background:var(--card-bg); border:1px solid var(--border-color); padding:1rem; border-radius:14px;">
            <div style="color:#10b981; font-size:0.8rem; font-weight:600;">Approved</div>
            <div style="font-size:1.5rem; font-weight:800; color:#10b981;"><?= number_format($stats['approved'] ?? 0) ?></div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div style="display:flex; gap:1rem; margin-bottom:1rem; background:var(--bg-card); padding:0.5rem; border-radius:12px; border:1px solid var(--border-color); align-items:center;">
        <form style="display:flex; flex:1;" method="GET">
            <input type="hidden" name="tab" value="cashlog">
            <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
            <input type="text" name="search" placeholder="Search..." value="<?= htmlspecialchars($search) ?>" style="flex:1; background:var(--bg-body); border:1px solid var(--border-color); border-radius:8px; padding:0.6rem 1rem; color:var(--text-primary); outline:none;">
            <button class="btn" style="background:var(--brand-primary); border:none; padding:0.6rem 1rem; margin-left:0.5rem; border-radius:8px; color:white; cursor:pointer;">Search</button>
        </form>
        <div style="display:flex; gap:0.5rem;">
            <a href="?tab=cashlog&status=all" class="btn <?= $statusFilter=='all'?'btn-primary':'' ?>" style="<?= $statusFilter=='all'?'background:var(--brand-primary);color:white;border:none;':'background:transparent;color:var(--text-secondary);' ?>">All</a>
            <a href="?tab=cashlog&status=pending" class="btn <?= $statusFilter=='pending'?'btn-primary':'' ?>" style="<?= $statusFilter=='pending'?'background:var(--brand-primary);color:white;border:none;':'background:transparent;color:var(--text-secondary);' ?>">Pending</a>
            <a href="?tab=cashlog&status=approved" class="btn <?= $statusFilter=='approved'?'btn-primary':'' ?>" style="<?= $statusFilter=='approved'?'background:var(--brand-primary);color:white;border:none;':'background:transparent;color:var(--text-secondary);' ?>">Approved</a>
        </div>
    </div>

    <?php if (isset($success)): ?>
        <div style="padding:1rem; background:rgba(16,185,129,0.1); border:1px solid rgba(16,185,129,0.2); color:#10b981; border-radius:12px; margin-bottom:1rem; font-weight:600;"><i class='bx bx-check-circle'></i> <?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if (isset($error)): ?>
        <div style="padding:1rem; background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.2); color:#ef4444; border-radius:12px; margin-bottom:1rem; font-weight:600;"><i class='bx bx-error-circle'></i> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div style="background:var(--card-bg); border-radius:16px; border:1px solid var(--border-color); overflow:hidden;">
        <table class="table" style="width:100%; border-collapse:collapse;">
            <thead style="background:#f8fafc;">
                <tr>
                    <th style="padding:1rem; text-align:left; font-size:0.75rem; text-transform:uppercase; color:var(--text-secondary); border-bottom:1px solid var(--border-color);">Order / Date</th>
                    <th style="padding:1rem; text-align:left; font-size:0.75rem; text-transform:uppercase; color:var(--text-secondary); border-bottom:1px solid var(--border-color);">Customer</th>
                    <th style="padding:1rem; text-align:left; font-size:0.75rem; text-transform:uppercase; color:var(--text-secondary); border-bottom:1px solid var(--border-color);">Amount</th>
                    <th style="padding:1rem; text-align:left; font-size:0.75rem; text-transform:uppercase; color:var(--text-secondary); border-bottom:1px solid var(--border-color);">Status</th>
                    <th style="padding:1rem; text-align:right; font-size:0.75rem; text-transform:uppercase; color:var(--text-secondary); border-bottom:1px solid var(--border-color);">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if(empty($payments)): ?>
                    <tr><td colspan="5" style="text-align:center; padding:3rem; color:var(--text-secondary);">No cash payments found</td></tr>
                <?php endif; ?>
                <?php foreach($payments as $p): ?>
                    <tr style="border-top:1px solid var(--border-color);">
                        <td style="padding:1rem;">
                            <div style="font-weight:600;">#<?= htmlspecialchars($p['order_number'] ?: 'N/A') ?></div>
                            <div style="font-size:0.8rem; color:var(--text-secondary);"><?= date('M d, Y', strtotime($p['created_at'])) ?></div>
                        </td>
                        <td style="padding:1rem;">
                            <div style="font-weight:600;"><?= htmlspecialchars($p['full_name']) ?></div>
                            <div style="font-size:0.8rem; color:var(--text-secondary);"><?= htmlspecialchars($p['email']) ?></div>
                        </td>
                        <td style="padding:1rem;">
                            <div style="font-weight:700; color:var(--brand-primary);">
                                <?= number_format($p['amount']) ?> <?= htmlspecialchars($p['currency']) ?>
                            </div>
                        </td>
                        <td style="padding:1rem;">
                            <span style="font-size:0.75rem; font-weight:800; text-transform:uppercase; padding:0.25rem 0.5rem; border-radius:6px; background:<?= $p['status']=='approved' ? 'rgba(16,185,129,0.1);color:#10b981;' : ($p['status']=='pending' ? 'rgba(245,158,11,0.1);color:#f59e0b;' : 'rgba(239,68,68,0.1);color:#ef4444;') ?>">
                                <?= ucfirst($p['status']) ?>
                            </span>
                        </td>
                        <td style="padding:1rem; text-align:right;">
                            <div style="display:flex; justify-content:flex-end; gap:0.5rem;">
                                <?php if($p['status'] == 'pending'): ?>
                                    <form method="POST" style="display:inline;">
                                        <?php CsrfService::insertField(); ?>
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                        <button class="btn" style="padding:0.4rem; background:rgba(16,185,129,0.1); color:#10b981; border:none; cursor:pointer; border-radius:6px;"><i class='bx bx-check'></i></button>
                                    </form>
                                <?php endif; ?>
                                <form method="POST" style="display:inline;" class="delete-cash-form">
                                    <?php CsrfService::insertField(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                    <button class="btn" style="padding:0.4rem; background:rgba(239,68,68,0.1); color:#ef4444; border:none; cursor:pointer; border-radius:6px;"><i class='bx bx-trash'></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <?php if ($totalPages > 1): ?>
        <div style="padding:1rem; border-top:1px solid var(--border-color); display:flex; justify-content:center; gap:0.5rem;">
            <?php foreach(getPageRange($page, $totalPages) as $i): ?>
                <?php if ($i === '...'): ?>
                    <span style="padding:0.5rem; color:var(--text-secondary);">...</span>
                <?php else: ?>
                    <a href="?tab=cashlog&page=<?= $i ?>&status=<?= $statusFilter ?>&search=<?= urlencode($search) ?>" style="padding:0.5rem 1rem; background:<?= $page === $i ? 'var(--brand-primary)' : 'var(--bg-body)' ?>; color:<?= $page === $i ? 'white' : 'var(--text-primary)' ?>; border:1px solid var(--border-color); border-radius:8px; text-decoration:none; font-weight:700;"><?= $i ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Simple Modals inside POS for cash log -->
<div id="recordCashModal" class="pos-modal modal-overlay" style="display:none;">
    <div class="pos-modal-box">
        <h2>Record Cash Payment</h2>
        <form method="POST">
            <?php CsrfService::insertField(); ?>
            <input type="hidden" name="action" value="create">
            <div class="form-row">
                <label>Customer ID (User ID)</label>
                <input type="text" name="user_id" placeholder="UUID of user" required>
            </div>
            <div class="grid-2">
                <div class="form-row">
                    <label>Amount</label>
                    <input type="number" name="amount" required>
                </div>
                <div class="form-row">
                    <label>Currency</label>
                    <select name="currency"><option value="TZS">TZS</option><option value="USD">USD</option></select>
                </div>
            </div>
            <div class="form-row">
                <label>Notes</label>
                <textarea name="admin_notes"></textarea>
            </div>
            <button type="submit" class="btn-success-lg">Record Payment</button>
        </form>
    </div>
</div>
