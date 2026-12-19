<?php
require_once __DIR__ . '/../api/config.php';

// Pagination Settings
$items_per_page = 5;



// Current Pages
$aff_page = isset($_GET['aff_page']) ? (int)$_GET['aff_page'] : 1;
$comm_page = isset($_GET['comm_page']) ? (int)$_GET['comm_page'] : 1;
$pay_page = isset($_GET['pay_page']) ? (int)$_GET['pay_page'] : 1;

// Search & Filter Settings
$search = $_GET['search'] ?? '';

$aff_offset = ($aff_page - 1) * $items_per_page;
$comm_offset = ($comm_page - 1) * $items_per_page;
$pay_offset = ($pay_page - 1) * $items_per_page;

$affWhere = [];
$affParams = [];
if ($search) {
    $affWhere[] = "(a.affiliate_code LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)";
    $affParams[] = "%$search%";
    $affParams[] = "%$search%";
    $affParams[] = "%$search%";
}
$affWhereClause = !empty($affWhere) ? " WHERE " . implode(" AND ", $affWhere) : "";

// Handle Actions (CUD)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        $id = $_POST['id'] ?? null;

        try {
            if ($action === 'create_affiliate') {
                $user_id = $_POST['user_id'];
                $tier_id = $_POST['tier_id'];
                $code = $_POST['affiliate_code'];
                $aff_id = 'aff' . str_pad(rand(1, 999999), 6, '0', STR_PAD_LEFT);
                
                $stmt = $pdo->prepare("INSERT INTO affiliates (id, user_id, affiliate_code, tier_id, status) VALUES (?, ?, ?, ?, 'active')");
                $stmt->execute([$aff_id, $user_id, $code, $tier_id]);
                $success_msg = "Affiliate created successfully.";

            } elseif ($action === 'update_affiliate') {
                $tier_id = $_POST['tier_id'];
                $status = $_POST['status'];
                $earnings = $_POST['total_earnings'];
                
                $stmt = $pdo->prepare("UPDATE affiliates SET tier_id = ?, status = ?, total_earnings = ? WHERE id = ?");
                $stmt->execute([$tier_id, $status, $earnings, $id]);
                $success_msg = "Affiliate updated successfully.";

            } elseif ($action === 'delete_affiliate') {
                $stmt = $pdo->prepare("DELETE FROM affiliates WHERE id = ?");
                $stmt->execute([$id]);
                $success_msg = "Affiliate deleted successfully.";

            } elseif ($action === 'approve_affiliate') {
                $stmt = $pdo->prepare("UPDATE affiliates SET status = 'active' WHERE id = ?");
                $stmt->execute([$id]);
            } elseif ($action === 'suspend_affiliate') {
                $stmt = $pdo->prepare("UPDATE affiliates SET status = 'suspended' WHERE id = ?");
                $stmt->execute([$id]);
            } elseif ($action === 'approve_commission') {
                $stmt = $pdo->prepare("UPDATE affiliate_sales SET status = 'approved' WHERE id = ? AND status = 'pending'");
                $stmt->execute([$id]);
            } elseif ($action === 'reject_commission') {
                $stmt = $pdo->prepare("UPDATE affiliate_sales SET status = 'rejected' WHERE id = ? AND status = 'pending'");
                $stmt->execute([$id]);
            } elseif ($action === 'complete_payout') {
                $stmt = $pdo->prepare("UPDATE affiliate_payouts SET status = 'completed', completed_at = NOW() WHERE id = ? AND status != 'completed'");
                if ($stmt->execute([$id])) {
                    $stmtUpdate = $pdo->prepare("UPDATE affiliate_sales SET status = 'paid' WHERE payout_id = ?");
                    $stmtUpdate->execute([$id]);
                    
                    $stmtAffiliateInfo = $pdo->prepare("SELECT affiliate_id, amount FROM affiliate_payouts WHERE id = ?");
                    $stmtAffiliateInfo->execute([$id]);
                    $payout = $stmtAffiliateInfo->fetch(PDO::FETCH_ASSOC);
                    if ($payout) {
                        $updateAffiliate = $pdo->prepare("UPDATE affiliates SET amount_paid = amount_paid + ?, amount_pending = amount_pending - ? WHERE id = ?");
                        $updateAffiliate->execute([$payout['amount'], $payout['amount'], $payout['affiliate_id']]);
                    }
                }
            }
            
            if (!isset($error)) {
                if (isset($_GET['ajax'])) {
                    echo json_encode(['success' => true, 'message' => $success_msg ?? "Action completed"]);
                    exit;
                }
                header("Location: affiliates.php?aff_page=$aff_page&comm_page=$comm_page&pay_page=$pay_page&success=" . urlencode($success_msg ?? "Action completed"));
                exit;
            }
        } catch (PDOException $e) {
            if (isset($_GET['ajax'])) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                exit;
            }
            $error = "Database Error: " . $e->getMessage();
        }
    }
}

// Handle Bulk Actions for Affiliates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action'])) {
    $action = $_POST['bulk_action'];
    $ids = $_POST['selected_affiliates'] ?? [];

    if (!empty($ids)) {
        try {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            if ($action === 'delete') {
                $stmt = $pdo->prepare("DELETE FROM affiliates WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                $success_msg = count($ids) . " affiliates deleted.";
            } elseif ($action === 'suspend') {
                $stmt = $pdo->prepare("UPDATE affiliates SET status = 'suspended' WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                $success_msg = count($ids) . " affiliates suspended.";
            } elseif ($action === 'activate') {
                $stmt = $pdo->prepare("UPDATE affiliates SET status = 'active' WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                $success_msg = count($ids) . " affiliates activated.";
            }
            header("Location: affiliates.php?success=" . urlencode($success_msg));
            exit;
        } catch (PDOException $e) {
            $error = "Bulk Action Error: " . $e->getMessage();
        }
    }
}

// --- CSV EXPORT LOGIC ---
if (isset($_GET['action']) && $_GET['action'] === 'export_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="affiliates_export_' . date('Y-m-d_His') . '.csv"');

    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM

    fputcsv($output, ['ID', 'Name', 'Email', 'Code', 'Tier', 'Status', 'Earnings', 'Sales', 'Clicks', 'Created At']);

    $stmt = $pdo->prepare("
        SELECT a.*, u.full_name, u.email, t.name as tier_name 
        FROM affiliates a 
        JOIN users u ON a.user_id = u.id
        LEFT JOIN affiliate_tiers t ON a.tier_id = t.id
        $affWhereClause
        ORDER BY a.created_at DESC
    ");
    $stmt->execute($affParams);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, [
            $row['id'],
            $row['full_name'],
            $row['email'],
            $row['affiliate_code'],
            $row['tier_name'],
            ucfirst($row['status']),
            $row['total_earnings'],
            $row['total_sales'],
            $row['total_clicks'],
            $row['created_at']
        ]);
    }
    fclose($output);
    exit;
}

// Fetch Affiliates with Pagination & Search
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM affiliates a JOIN users u ON a.user_id = u.id $affWhereClause");
$stmtCount->execute($affParams);
$total_affiliates = $stmtCount->fetchColumn();
$aff_pages = ceil($total_affiliates / $items_per_page);

$stmt = $pdo->prepare("
    SELECT a.*, u.full_name, u.email, t.name as tier_name 
    FROM affiliates a 
    JOIN users u ON a.user_id = u.id
    LEFT JOIN affiliate_tiers t ON a.tier_id = t.id
    $affWhereClause
    ORDER BY a.created_at DESC
    LIMIT ? OFFSET ?
");
$paramIdx = 1;
foreach ($affParams as $val) {
    $stmt->bindValue($paramIdx++, $val);
}
$stmt->bindValue($paramIdx++, $items_per_page, PDO::PARAM_INT);
$stmt->bindValue($paramIdx++, $aff_offset, PDO::PARAM_INT);
$stmt->execute();
$affiliates = $stmt->fetchAll(PDO::FETCH_ASSOC);

// --- AJAX TABLE HANDLER ---
if (isset($_GET['ajax'])) {
    $tab = $_GET['tab'] ?? 'affiliates';
    ob_start();
    
    if ($tab === 'affiliates'): ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 40px;"><input type="checkbox" id="selectAll"></th>
                        <th>Name</th>
                        <th>Code</th>
                        <th>Tier</th>
                        <th>Status</th>
                        <th>Clicks</th>
                        <th>Sales</th>
                        <th>Earned</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($affiliates as $affiliate): ?>
                        <tr>
                            <td><input type="checkbox" name="selected_affiliates[]" value="<?= $affiliate['id'] ?>" class="affiliate-checkbox" form="bulkForm"></td>
                            <td>
                                <div style="font-weight: 600; color: #fff;"><?= htmlspecialchars($affiliate['full_name']) ?></div>
                                <div style="font-size: 0.75rem; color: #94a3b8;"><?= htmlspecialchars($affiliate['email']) ?></div>
                            </td>
                            <td><span class="badge" style="background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); color: #94a3b8;"><?= htmlspecialchars($affiliate['affiliate_code']) ?></span></td>
                            <td><div style="color: #cbd5e1; font-size: 0.85rem;"><?= htmlspecialchars($affiliate['tier_name']) ?></div></td>
                            <td>
                                <span class="badge <?= $affiliate['status'] == 'active' ? 'badge-success' : ($affiliate['status'] == 'pending' ? 'badge-warning' : 'badge-danger') ?>" style="padding: 4px 10px; border-radius: 6px; font-size: 10px; text-transform: uppercase; font-weight: 800;">
                                    <?= ucfirst($affiliate['status']) ?>
                                </span>
                            </td>
                            <td><div style="color: #94a3b8; font-size: 0.85rem;"><?= number_format($affiliate['total_clicks']) ?></div></td>
                            <td><div style="color: #94a3b8; font-size: 0.85rem;"><?= number_format($affiliate['total_sales']) ?></div></td>
                            <td style="font-weight: 700; color: #10b981;"><?= formatCurrency($affiliate['total_earnings']) ?></td>
                            <td style="text-align: right;">
                                <div style="display: flex; gap: 8px; justify-content: flex-end;">
                                    <button class="btn-sm edit-affiliate-btn" data-affiliate='<?= htmlspecialchars(json_encode($affiliate), ENT_QUOTES, "UTF-8") ?>' style="background: rgba(255,255,255,0.05); color: #fff; border: 1px solid rgba(255,255,255,0.1);"><i class='bx bx-edit-alt'></i></button>
                                    <form method="POST" class="action-form delete-affiliate-form" style="display:inline;">
                                        <?php CsrfService::insertField(); ?>
                                        <input type="hidden" name="action" value="delete_affiliate">
                                        <input type="hidden" name="id" value="<?= $affiliate['id'] ?>">
                                        <button type="submit" class="btn-sm" style="background: rgba(239, 68, 68, 0.1); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.2);"><i class='bx bx-trash'></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= renderAffiliatePagination($aff_page, $aff_pages, $total_affiliates, 'affiliates', $search) ?>

    <?php elseif ($tab === 'commissions'): ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Affiliate</th>
                        <th>Order #</th>
                        <th>Sale Amount</th>
                        <th>Commission</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($commissions as $commission): ?>
                        <tr>
                            <td>
                                <div style="font-weight: 600; color: #fff;"><?= htmlspecialchars($commission['affiliate_name']) ?></div>
                                <div style="font-size: 0.75rem; color: #94a3b8;"><?= htmlspecialchars($commission['affiliate_code']) ?></div>
                            </td>
                            <td><span style="color: #94a3b8; font-size: 0.85rem;">#<?= htmlspecialchars($commission['order_number']) ?></span></td>
                            <td><div style="color: #cbd5e1; font-size: 0.85rem;"><?= formatCurrency($commission['order_amount']) ?></div></td>
                            <td style="font-weight: 700; color: #10b981;"><?= formatCurrency($commission['commission_amount']) ?></td>
                            <td>
                                <span class="badge <?= $commission['status'] == 'approved' ? 'badge-success' : ($commission['status'] == 'paid' ? 'badge-info' : ($commission['status'] == 'pending' ? 'badge-warning' : 'badge-danger')) ?>" style="padding: 4px 10px; border-radius: 6px; font-size: 10px; text-transform: uppercase; font-weight: 800;">
                                    <?= ucfirst($commission['status']) ?>
                                </span>
                            </td>
                            <td><div style="color: #94a3b8; font-size: 0.85rem;"><?= date('M d, Y', strtotime($commission['created_at'])) ?></div></td>
                            <td style="text-align: right;">
                                <?php if ($commission['status'] === 'pending'): ?>
                                    <div style="display: flex; gap: 8px; justify-content: flex-end;">
                                        <form method="POST" class="action-form">
                                            <?php CsrfService::insertField(); ?>
                                            <input type="hidden" name="action" value="approve_commission">
                                            <input type="hidden" name="id" value="<?= $commission['id'] ?>">
                                            <button type="submit" class="btn-sm" style="background: rgba(16, 185, 129, 0.1); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.2);"><i class='bx bx-check'></i></button>
                                        </form>
                                        <form method="POST" class="action-form reject-commission-form">
                                            <?php CsrfService::insertField(); ?>
                                            <input type="hidden" name="action" value="reject_commission">
                                            <input type="hidden" name="id" value="<?= $commission['id'] ?>">
                                            <button type="submit" class="btn-sm" style="background: rgba(239, 68, 68, 0.1); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.2);"><i class='bx bx-x'></i></button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= renderAffiliatePagination($comm_page, $comm_pages, $total_commissions, 'commissions') ?>

    <?php elseif ($tab === 'payouts'): ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Affiliate</th>
                        <th>Amount</th>
                        <th>Method</th>
                        <th>Status</th>
                        <th>Request Date</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payouts as $payout): ?>
                        <tr>
                            <td>
                                <div style="font-weight: 600; color: #fff;"><?= htmlspecialchars($payout['affiliate_name']) ?></div>
                                <div style="font-size: 0.75rem; color: #94a3b8;">Code: <?= htmlspecialchars($payout['affiliate_code']) ?></div>
                            </td>
                            <td style="font-weight: 700; color: #10b981;"><?= formatCurrency($payout['amount']) ?></td>
                            <td><div style="color: #cbd5e1; font-size: 0.85rem;"><?= ucwords(str_replace('_', ' ', $payout['method'])) ?></div></td>
                            <td>
                                <span class="badge <?= $payout['status'] == 'completed' ? 'badge-success' : ($payout['status'] == 'pending' ? 'badge-warning' : ($payout['status'] == 'processing' ? 'badge-info' : 'badge-danger')) ?>" style="padding: 4px 10px; border-radius: 6px; font-size: 10px; text-transform: uppercase; font-weight: 800;">
                                    <?= ucfirst($payout['status']) ?>
                                </span>
                            </td>
                            <td><div style="color: #94a3b8; font-size: 0.85rem;"><?= date('M d, Y', strtotime($payout['requested_at'])) ?></div></td>
                            <td style="text-align: right;">
                                <?php if ($payout['status'] !== 'completed' && $payout['status'] !== 'cancelled' && $payout['status'] !== 'failed'): ?>
                                    <form method="POST" class="action-form complete-payout-form">
                                        <?php CsrfService::insertField(); ?>
                                        <input type="hidden" name="action" value="complete_payout">
                                        <input type="hidden" name="id" value="<?= $payout['id'] ?>">
                                        <button type="submit" class="btn-sm" style="background: rgba(16, 185, 129, 0.1); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.2); font-weight: 700; font-size: 10px; padding: 6px 12px; text-transform: uppercase;">Complete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= renderAffiliatePagination($pay_page, $pay_pages, $total_payouts, 'payouts') ?>
    <?php endif;

    echo ob_get_clean();
    exit;
}

/**
 * Helper to render standardized pagination with Back/Next icons for Affiliates dashboard
 */
function renderAffiliatePagination($currentPage, $totalPages, $totalItems, $tab, $search = '') {
    if ($totalPages <= 1) return '';
    $nextPage = $currentPage + 1;
    $prevPage = $currentPage - 1;
    $searchParam = $search ? "&search=" . urlencode($search) : "";
    
    // Select which parameter to use based on tab
    $pParam = ($tab === 'affiliates') ? 'aff_page' : (($tab === 'commissions') ? 'comm_page' : 'pay_page');
    
    ob_start();
    ?>
    <div style="margin-top: 2rem; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 1rem; background: rgba(255,255,255,0.03); padding: 1.25rem; rounded: 16px; border: 1px solid rgba(255,255,255,0.05); border-radius: 16px;">
        <p style="margin: 0; font-size: 10px; font-weight: 900; text-transform: uppercase; letter-spacing: 0.1em; color: #94a3b8;">
            Page <span style="color: #fff;"><?= $currentPage ?></span> of <span style="color: #fff;"><?= $totalPages ?></span> 
            <span style="margin-left: 8px; opacity: 0.5;">(<?= $totalItems ?> Total Rows)</span>
        </p>
        <div style="display: flex; gap: 0.5rem; align-items: center;">
            <?php if ($currentPage > 1): ?>
                <a href="?<?= $pParam ?>=<?= $prevPage ?><?= $searchParam ?>&ajax=1&tab=<?= $tab ?>" 
                   style="display: flex; align-items: center; gap: 6px; padding: 8px 16px; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; color: #fff; text-decoration: none; font-size: 10px; font-weight: 900; text-transform: uppercase; transition: all 0.2s;" class="ajax-page">
                   <i class='bx bx-chevron-left' style="font-size: 1.2rem;"></i> Back
                </a>
            <?php else: ?>
                <span style="display: flex; align-items: center; gap: 6px; padding: 8px 16px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.05); border-radius: 12px; color: #475569; font-size: 10px; font-weight: 900; text-transform: uppercase; cursor: not-allowed; opacity: 0.5;">
                    <i class='bx bx-chevron-left' style="font-size: 1.2rem;"></i> Back
                </span>
            <?php endif; ?>
            
            <div style="display: flex; gap: 4px; margin: 0 8px;">
                <?php foreach (getPageRange($currentPage, $totalPages, 1) as $i): 
                    if ($i === '...'): ?>
                        <span style="padding: 8px 4px; color: #475569; font-size: 10px; font-weight: 900;">...</span>
                    <?php else: ?>
                        <a href="?<?= $pParam ?>=<?= $i ?><?= $searchParam ?>&ajax=1&tab=<?= $tab ?>" 
                           style="display: inline-block; padding: 8px 14px; border-radius: 12px; font-size: 10px; font-weight: 900; text-decoration: none; transition: all 0.2s; 
                           <?= $i === $currentPage ? 'background: var(--brand-primary); color: #fff; box-shadow: 0 6px 15px rgba(79, 70, 229, 0.3); border: 1px solid var(--brand-primary);' : 'background: rgba(255,255,255,0.05); color: #94a3b8; border: 1px solid rgba(255,255,255,0.08);' ?>" class="ajax-page">
                           <?= $i ?>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <?php if ($currentPage < $totalPages): ?>
                <a href="?<?= $pParam ?>=<?= $nextPage ?><?= $searchParam ?>&ajax=1&tab=<?= $tab ?>" 
                   style="display: flex; align-items: center; gap: 6px; padding: 8px 16px; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; color: #fff; text-decoration: none; font-size: 10px; font-weight: 900; text-transform: uppercase; transition: all 0.2s;" class="ajax-page">
                   Next <i class='bx bx-chevron-right' style="font-size: 1.2rem;"></i>
                </a>
            <?php else: ?>
                <span style="display: flex; align-items: center; gap: 6px; padding: 8px 16px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.05); border-radius: 12px; color: #475569; font-size: 10px; font-weight: 900; text-transform: uppercase; cursor: not-allowed; opacity: 0.5;">
                    Next <i class='bx bx-chevron-right' style="font-size: 1.2rem;"></i>
                </span>
            <?php endif; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

// Fetch Commissions with Pagination
$total_commissions = $pdo->query("SELECT COUNT(*) FROM affiliate_sales")->fetchColumn();
$comm_pages = ceil($total_commissions / $items_per_page);

$stmt_commissions = $pdo->prepare("
    SELECT c.*, a.affiliate_code, o.order_number, u.full_name as affiliate_name
    FROM affiliate_sales c
    JOIN affiliates a ON c.affiliate_id = a.id
    JOIN users u ON a.user_id = u.id
    JOIN orders o ON c.order_id = o.id
    ORDER BY c.created_at DESC
    LIMIT ? OFFSET ?
");
$stmt_commissions->bindValue(1, $items_per_page, PDO::PARAM_INT);
$stmt_commissions->bindValue(2, $comm_offset, PDO::PARAM_INT);
$stmt_commissions->execute();
$commissions = $stmt_commissions->fetchAll(PDO::FETCH_ASSOC);

// Fetch Payouts with Pagination
$total_payouts = $pdo->query("SELECT COUNT(*) FROM affiliate_payouts")->fetchColumn();
$pay_pages = ceil($total_payouts / $items_per_page);

$stmt_payouts = $pdo->prepare("
    SELECT p.*, a.affiliate_code, u.full_name as affiliate_name 
    FROM affiliate_payouts p
    JOIN affiliates a ON p.affiliate_id = a.id
    JOIN users u ON a.user_id = u.id
    ORDER BY p.requested_at DESC
    LIMIT ? OFFSET ?
");
$stmt_payouts->bindValue(1, $items_per_page, PDO::PARAM_INT);
$stmt_payouts->bindValue(2, $pay_offset, PDO::PARAM_INT);
$stmt_payouts->execute();
$payouts = $stmt_payouts->fetchAll(PDO::FETCH_ASSOC);

// Fetch Users (for Create Affiliate) - Only users not already affiliates
$non_affiliates = $pdo->query("
    SELECT id, full_name, email FROM users 
    WHERE id NOT IN (SELECT user_id FROM affiliates)
    ORDER BY full_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Fetch Tiers
$tiers = $pdo->query("SELECT * FROM affiliate_tiers ORDER BY sales_required ASC")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Affiliates";
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_NAME ?> Admin | Affiliates</title>

    <!-- CSS and Fonts -->
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include 'includes/theme_script.php'; ?>
    <style>
        .tabs {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 0.5rem;
        }

        .tab-btn {
            background: none;
            border: none;
            color: var(--text-color);
            padding: 0.5rem 1rem;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 500;
            border-radius: 6px;
            transition: all 0.2s;
        }

        .tab-btn:hover {
            background-color: var(--hover-color);
        }

        .tab-btn.active {
            background-color: var(--primary-color);
            color: white;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        .action-form {
            display: inline-block;
        }

        .btn-sm {
            padding: 0.25rem 0.5rem;
            font-size: 0.875rem;
            border-radius: 4px;
            cursor: pointer;
            border: none;
            color: white;
        }

        .btn-success { background-color: #28a745; }
        .btn-danger { background-color: #dc3545; }
        .btn-info { background-color: #17a2b8; }
        .btn-warning { background-color: #ffc107; color: #212529; }

        .pagination {
            display: flex;
            justify-content: center;
            gap: 0.5rem;
            margin-top: 1.5rem;
        }

        .pagination a, .pagination span {
            padding: 0.5rem 0.75rem;
            border: 1px solid var(--border-color);
            border-radius: 4px;
            text-decoration: none;
            color: var(--text-color);
            font-size: 0.875rem;
        }

        .pagination a:hover {
            background-color: var(--hover-color);
        }

        .pagination .active {
            background-color: var(--primary-color);
            color: white;
            border-color: var(--primary-color);
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 9999; /* Ensure it is above everything */
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.8);
            backdrop-filter: blur(4px);
        }

        .modal-content {
            background-color: #1a202c !important; /* Force a dark background */
            color: #ffffff !important;
            margin: 5% auto;
            padding: 2rem;
            border-radius: 16px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.5);
            border: 1px solid rgba(255,255,255,0.1);
        }

        .modal-header h2 {
            margin: 0;
            font-size: 1.5rem;
            font-weight: 700;
        }

        .form-group {
            margin-bottom: 1.25rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: #cbd5e0;
            font-size: 0.9rem;
        }

        .form-control {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #4a5568 !important;
            border-radius: 8px;
            background: #2d3748 !important;
            color: #ffffff !important;
            font-size: 1rem;
            transition: border-color 0.2s;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary-color) !important;
        }

        .form-control:disabled {
            background: #1a202c !important;
            color: #a0aec0 !important;
            cursor: not-allowed;
            opacity: 0.7;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            border-bottom: 1px solid rgba(255,255,255,0.05);
            padding-bottom: 1rem;
        }

        .close-modal {
            font-size: 1.5rem;
            cursor: pointer;
            color: #a0aec0;
            transition: color 0.2s;
        }

        .close-modal:hover {
            color: #ffffff;
        }

        .btn-modal-save {
            width: 100%;
            padding: 0.875rem;
            background: var(--primary-color);
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 700;
            cursor: pointer;
            margin-top: 1rem;
            transition: transform 0.1s;
        }

        .btn-modal-save:active {
            transform: scale(0.98);
        }
        /* New Search and Bulk Action Styles */
        .page-header { display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 1rem; margin-bottom: 2rem; }
        .search-container { position: relative; width: 300px; }
        .search-container i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #718096; }
        .search-container input { width: 100%; padding: 10px 12px 10px 40px; border-radius: 12px; border: 1px solid var(--border-color); background: var(--card-bg); color: var(--text-color); }
        .bulk-actions-bar { 
            display: none; 
            background: rgba(66, 153, 225, 0.1); 
            padding: 12px 20px; 
            border-radius: 12px; 
            border: 1px solid #4299e1; 
            margin-bottom: 1.5rem; 
            align-items: center; 
            justify-content: space-between; 
            animation: fadeIn 0.3s ease;
        }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(-5px); } to { opacity: 1; transform: translateY(0); } }
        .bulk-info { display: flex; align-items: center; gap: 10px; color: #4299e1; font-weight: 600; }
        .data-table-container { position: relative; }
        .loading-overlay { 
            display: none; 
            position: absolute; 
            inset: 0; 
            background: rgba(0,0,0,0.2); 
            backdrop-filter: blur(2px); 
            z-index: 10; 
            align-items: center; 
            justify-content: center; 
            border-radius: 16px;
        }
    </style>
</head>

<body>
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>
        <main class="main-content">
            <header class="top-bar">
                <button class="toggle-btn" id="sidebar-toggle"><i class='bx bx-menu'></i></button>
                <div class="user-profile">
                    <div class="profile-info">
                        <h4>Admin User</h4><span>Administrator</span>
                    </div>
                    <img src="https://ui-avatars.com/api/?name=Admin+User&background=0D8ABC&color=fff" alt="Profile"
                        class="profile-img">
                </div>
            </header>

            <div class="content-wrapper">
                <div class="page-header">
                    <div>
                        <h1 class="page-title" style="margin: 0;">Affiliates Dashboard</h1>
                        <p style="color: var(--text-color); opacity: 0.7; font-size: 0.9rem;">Manage your affiliate network and tracked commissions</p>
                    </div>
                    <div style="display: flex; gap: 1rem; align-items: center;">
                        <div class="search-container">
                            <i class='bx bx-search'></i>
                            <input type="text" id="affiliateSearch" placeholder="Search affiliates..." value="<?= htmlspecialchars($search) ?>">
                        </div>
                        <a href="?action=export_csv&search=<?= urlencode($search) ?>" class="btn btn-info" style="display: flex; align-items: center; gap: 6px; padding: 0.75rem 1rem; border-radius: 8px; text-decoration: none;">
                            <i class='bx bx-download'></i> Export CSV
                        </a>
                        <button class="btn btn-primary" id="add-affiliate-btn">
                            <i class='bx bx-plus'></i> Add Affiliate
                        </button>
                    </div>
                </div>
                
                <?php if (isset($error)): ?>
                    <div style="background:var(--danger-color);color:white;padding:1rem;border-radius:8px;margin-bottom:1rem;">
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <?php if (isset($_GET['success'])): ?>
                    <div style="background:#28a745;color:white;padding:1rem;border-radius:8px;margin-bottom:1rem;">
                        <?= htmlspecialchars($_GET['success']) ?>
                    </div>
                <?php endif; ?>

                <div class="bulk-actions-bar" id="bulkBar" style="background: rgba(79, 70, 229, 0.1); border: 1px solid rgba(79, 70, 229, 0.2); padding: 12px 20px; border-radius: 16px; margin-bottom: 24px; display: none; align-items: center; justify-content: space-between; backdrop-filter: blur(10px);">
                    <div class="bulk-info" style="color: var(--brand-primary); display: flex; align-items: center; gap: 8px; font-weight: 700; font-size: 0.8rem; text-transform: uppercase; letter-spacing: 1px;">
                        <i class='bx bx-check-square' style="font-size: 1.2rem;"></i>
                        <span id="selectedCount">0 selected</span>
                    </div>
                    <form id="bulkForm" method="POST" style="display: flex; gap: 12px;">
                        <?php CsrfService::insertField(); ?>
                        <select name="bulk_action" class="form-control" style="width: auto; padding: 6px 16px; background: rgba(0,0,0,0.2); border: 1px solid rgba(255,255,255,0.1); color: #fff; border-radius: 10px; font-size: 0.8rem;" required>
                            <option value="">Bulk Actions</option>
                            <option value="activate">Activate</option>
                            <option value="suspend">Suspend</option>
                            <option value="delete">Delete</option>
                        </select>
                        <button type="submit" class="btn-primary" style="padding: 6px 20px; border-radius: 10px; font-size: 0.8rem; font-weight: 800;">Apply</button>
                    </form>
                </div>

                <div class="card" style="background: rgba(255,255,255,0.03); backdrop-filter: blur(20px); border: 1px solid rgba(255,255,255,0.05); padding: 24px; border-radius: 24px; box-shadow: 0 20px 40px rgba(0,0,0,0.2);">
                    <div class="tabs" style="display: flex; gap: 8px; margin-bottom: 32px; background: rgba(0,0,0,0.2); padding: 6px; border-radius: 16px; width: fit-content; border: 1px solid rgba(255,255,255,0.05);">
                        <button class="tab-btn active" data-tab="affiliates" style="padding: 10px 24px; border-radius: 12px; font-size: 0.85rem; font-weight: 700; transition: all 0.3s; border: none; cursor: pointer; color: #94a3b8; background: transparent;">Affiliates List</button>
                        <button class="tab-btn" data-tab="commissions" style="padding: 10px 24px; border-radius: 12px; font-size: 0.85rem; font-weight: 700; transition: all 0.3s; border: none; cursor: pointer; color: #94a3b8; background: transparent;">Recent Commissions</button>
                        <button class="tab-btn" data-tab="payouts" style="padding: 10px 24px; border-radius: 12px; font-size: 0.85rem; font-weight: 700; transition: all 0.3s; border: none; cursor: pointer; color: #94a3b8; background: transparent;">Payout Requests</button>
                    </div>

                    <!-- Affiliates List -->
                    <div id="affiliates" class="tab-content active data-table-container" style="position: relative; min-height: 200px;">
                        <div class="loading-overlay" id="affLoading" style="display: none; position: absolute; inset: 0; background: rgba(0,0,0,0.4); backdrop-filter: blur(4px); z-index: 100; align-items: center; justify-content: center; border-radius: 16px;">
                            <div class="loader-spinner" style="width: 40px; height: 40px; border: 3px solid rgba(79, 70, 229, 0.1); border-top-color: var(--brand-primary); border-radius: 50%; animation: spin 1s linear infinite;"></div>
                        </div>
                        <div id="affTableWrapper">
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th style="width: 40px;"><input type="checkbox" id="selectAll"></th>
                                            <th>Name</th>
                                            <th>Code</th>
                                            <th>Tier</th>
                                            <th>Status</th>
                                            <th>Clicks</th>
                                            <th>Sales</th>
                                            <th>Earned</th>
                                            <th style="text-align: right;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($affiliates as $affiliate): ?>
                                            <tr>
                                                <td><input type="checkbox" name="selected_affiliates[]" value="<?= $affiliate['id'] ?>" class="affiliate-checkbox" form="bulkForm"></td>
                                                <td>
                                                    <div style="font-weight: 600; color: #fff;"><?= htmlspecialchars($affiliate['full_name']) ?></div>
                                                    <div style="font-size: 0.75rem; color: #94a3b8;"><?= htmlspecialchars($affiliate['email']) ?></div>
                                                </td>
                                                <td><span class="badge" style="background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); color: #94a3b8;"><?= htmlspecialchars($affiliate['affiliate_code']) ?></span></td>
                                                <td><div style="color: #cbd5e1; font-size: 0.85rem;"><?= htmlspecialchars($affiliate['tier_name']) ?></div></td>
                                                <td>
                                                    <span class="badge <?= $affiliate['status'] == 'active' ? 'badge-success' : ($affiliate['status'] == 'pending' ? 'badge-warning' : 'badge-danger') ?>" style="padding: 4px 10px; border-radius: 6px; font-size: 10px; text-transform: uppercase; font-weight: 800;">
                                                        <?= ucfirst($affiliate['status']) ?>
                                                    </span>
                                                </td>
                                                <td><div style="color: #94a3b8; font-size: 0.85rem;"><?= number_format($affiliate['total_clicks']) ?></div></td>
                                                <td><div style="color: #94a3b8; font-size: 0.85rem;"><?= number_format($affiliate['total_sales']) ?></div></td>
                                                <td style="font-weight: 700; color: #10b981;"><?= formatCurrency($affiliate['total_earnings']) ?></td>
                                                <td style="text-align: right;">
                                                    <div style="display: flex; gap: 8px; justify-content: flex-end;">
                                                        <button class="btn-sm edit-affiliate-btn" data-affiliate='<?= htmlspecialchars(json_encode($affiliate), ENT_QUOTES, "UTF-8") ?>' style="background: rgba(255,255,255,0.05); color: #fff; border: 1px solid rgba(255,255,255,0.1);"><i class='bx bx-edit-alt'></i></button>
                                                        <form method="POST" class="action-form delete-affiliate-form" style="display:inline;">
                                                            <?php CsrfService::insertField(); ?>
                                                            <input type="hidden" name="action" value="delete_affiliate">
                                                            <input type="hidden" name="id" value="<?= $affiliate['id'] ?>">
                                                            <button type="submit" class="btn-sm" style="background: rgba(239, 68, 68, 0.1); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.2);"><i class='bx bx-trash'></i></button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?= renderAffiliatePagination($aff_page, $aff_pages, $total_affiliates, 'affiliates', $search) ?>
                        </div>
                    </div>

                    <!-- Commissions -->
                    <div id="commissions" class="tab-content data-table-container" style="position: relative; min-height: 200px; display: none;">
                        <div class="loading-overlay" id="commLoading" style="display: none; position: absolute; inset: 0; background: rgba(0,0,0,0.4); backdrop-filter: blur(4px); z-index: 100; align-items: center; justify-content: center; border-radius: 16px;">
                            <div class="loader-spinner" style="width: 40px; height: 40px; border: 3px solid rgba(79, 70, 229, 0.1); border-top-color: var(--brand-primary); border-radius: 50%; animation: spin 1s linear infinite;"></div>
                        </div>
                        <div id="commTableWrapper">
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Affiliate</th>
                                            <th>Order #</th>
                                            <th>Sale Amount</th>
                                            <th>Commission</th>
                                            <th>Status</th>
                                            <th>Date</th>
                                            <th style="text-align: right;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($commissions as $commission): ?>
                                            <tr>
                                                <td>
                                                    <div style="font-weight: 600; color: #fff;"><?= htmlspecialchars($commission['affiliate_name']) ?></div>
                                                    <div style="font-size: 0.75rem; color: #94a3b8;"><?= htmlspecialchars($commission['affiliate_code']) ?></div>
                                                </td>
                                                <td><span style="color: #94a3b8; font-size: 0.85rem;">#<?= htmlspecialchars($commission['order_number']) ?></span></td>
                                                <td><div style="color: #cbd5e1; font-size: 0.85rem;"><?= formatCurrency($commission['order_amount']) ?></div></td>
                                                <td style="font-weight: 700; color: #10b981;"><?= formatCurrency($commission['commission_amount']) ?></td>
                                                <td>
                                                    <span class="badge <?= $commission['status'] == 'approved' ? 'badge-success' : ($commission['status'] == 'paid' ? 'badge-info' : ($commission['status'] == 'pending' ? 'badge-warning' : 'badge-danger')) ?>" style="padding: 4px 10px; border-radius: 6px; font-size: 10px; text-transform: uppercase; font-weight: 800;">
                                                        <?= ucfirst($commission['status']) ?>
                                                    </span>
                                                </td>
                                                <td><div style="color: #94a3b8; font-size: 0.85rem;"><?= date('M d, Y', strtotime($commission['created_at'])) ?></div></td>
                                                <td style="text-align: right;">
                                                    <?php if ($commission['status'] === 'pending'): ?>
                                                        <div style="display: flex; gap: 8px; justify-content: flex-end;">
                                                            <form method="POST" class="action-form">
                                                                <?php CsrfService::insertField(); ?>
                                                                <input type="hidden" name="action" value="approve_commission">
                                                                <input type="hidden" name="id" value="<?= $commission['id'] ?>">
                                                                <button type="submit" class="btn-sm" style="background: rgba(16, 185, 129, 0.1); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.2);"><i class='bx bx-check'></i></button>
                                                            </form>
                                                            <form method="POST" class="action-form reject-commission-form">
                                                                <?php CsrfService::insertField(); ?>
                                                                <input type="hidden" name="action" value="reject_commission">
                                                                <input type="hidden" name="id" value="<?= $commission['id'] ?>">
                                                                <button type="submit" class="btn-sm" style="background: rgba(239, 68, 68, 0.1); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.2);"><i class='bx bx-x'></i></button>
                                                            </form>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?= renderAffiliatePagination($comm_page, $comm_pages, $total_commissions, 'commissions') ?>
                        </div>
                    </div>

                    <!-- Payouts -->
                    <div id="payouts" class="tab-content data-table-container" style="position: relative; min-height: 200px; display: none;">
                        <div class="loading-overlay" id="payLoading" style="display: none; position: absolute; inset: 0; background: rgba(0,0,0,0.4); backdrop-filter: blur(4px); z-index: 100; align-items: center; justify-content: center; border-radius: 16px;">
                            <div class="loader-spinner" style="width: 40px; height: 40px; border: 3px solid rgba(79, 70, 229, 0.1); border-top-color: var(--brand-primary); border-radius: 50%; animation: spin 1s linear infinite;"></div>
                        </div>
                        <div id="payTableWrapper">
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Affiliate</th>
                                            <th>Amount</th>
                                            <th>Method</th>
                                            <th>Status</th>
                                            <th>Request Date</th>
                                            <th style="text-align: right;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($payouts as $payout): ?>
                                            <tr>
                                                <td>
                                                    <div style="font-weight: 600; color: #fff;"><?= htmlspecialchars($payout['affiliate_name']) ?></div>
                                                    <div style="font-size: 0.75rem; color: #94a3b8;">Code: <?= htmlspecialchars($payout['affiliate_code']) ?></div>
                                                </td>
                                                <td style="font-weight: 700; color: #10b981;"><?= formatCurrency($payout['amount']) ?></td>
                                                <td><div style="color: #cbd5e1; font-size: 0.85rem;"><?= ucwords(str_replace('_', ' ', $payout['method'])) ?></div></td>
                                                <td>
                                                    <span class="badge <?= $payout['status'] == 'completed' ? 'badge-success' : ($payout['status'] == 'pending' ? 'badge-warning' : ($payout['status'] == 'processing' ? 'badge-info' : 'badge-danger')) ?>" style="padding: 4px 10px; border-radius: 6px; font-size: 10px; text-transform: uppercase; font-weight: 800;">
                                                        <?= ucfirst($payout['status']) ?>
                                                    </span>
                                                </td>
                                                <td><div style="color: #94a3b8; font-size: 0.85rem;"><?= date('M d, Y', strtotime($payout['requested_at'])) ?></div></td>
                                                <td style="text-align: right;">
                                                    <?php if ($payout['status'] !== 'completed' && $payout['status'] !== 'cancelled' && $payout['status'] !== 'failed'): ?>
                                                        <form method="POST" class="action-form complete-payout-form">
                                                            <?php CsrfService::insertField(); ?>
                                                            <input type="hidden" name="action" value="complete_payout">
                                                            <input type="hidden" name="id" value="<?= $payout['id'] ?>">
                                                            <button type="submit" class="btn-sm" style="background: rgba(16, 185, 129, 0.1); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.2); font-weight: 700; font-size: 10px; padding: 6px 12px; text-transform: uppercase;">Complete</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?= renderAffiliatePagination($pay_page, $pay_pages, $total_payouts, 'payouts') ?>
                        </div>
                    </div>

                </div>
            </div>
        </main>
    </div>

    <!-- Add Affiliate Modal -->
    <div id="addAffiliateModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Add New Affiliate</h2>
                <span class="close-modal closeModalBtn">&times;</span>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="create_affiliate">
                <div class="form-group">
                    <label>Select User</label>
                    <select name="user_id" class="form-control" required>
                        <option value="">-- Choose User --</option>
                        <?php foreach ($non_affiliates as $u): ?>
                            <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['full_name']) ?> (<?= htmlspecialchars($u['email']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Tier</label>
                    <select name="tier_id" class="form-control" required>
                        <?php foreach ($tiers as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?> (<?= (float)$t['commission_rate'] ?>%)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Affiliate Code</label>
                    <input type="text" name="affiliate_code" class="form-control" placeholder="e.g. VIP-PROMO" required>
                </div>
                <button type="submit" class="btn-modal-save">Create Affiliate</button>
            </form>
        </div>
    </div>

    <!-- Edit Affiliate Modal -->
    <div id="editAffiliateModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Edit Affiliate</h2>
                <span class="close-modal closeModalBtn">&times;</span>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="update_affiliate">
                <input type="hidden" name="id" id="edit_aff_id">
                <div class="form-group">
                    <label>Affiliate Name</label>
                    <input type="text" id="edit_aff_name" class="form-control" disabled>
                </div>
                <div class="form-group">
                    <label>Tier</label>
                    <select name="tier_id" id="edit_aff_tier" class="form-control" required>
                        <?php foreach ($tiers as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status" id="edit_aff_status" class="form-control">
                        <option value="active">Active</option>
                        <option value="pending">Pending</option>
                        <option value="suspended">Suspended</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Total Earnings ($)</label>
                    <input type="number" step="0.01" name="total_earnings" id="edit_aff_earnings" class="form-control">
                </div>
                <button type="submit" class="btn-modal-save">Save Changes</button>
            </form>
        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Tab switching
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const tabId = this.getAttribute('data-tab');
                    showTab(tabId);
                });
            });

            // Add affiliate modal
            const addAffBtn = document.getElementById('add-affiliate-btn');
            if (addAffBtn) {
                addAffBtn.addEventListener('click', () => openModal('addAffiliateModal'));
            }

            // Global delegation for dynamic content and security
            document.addEventListener('click', function(e) {
                // Close modals
                if (e.target.classList.contains('closeModalBtn')) {
                    const modal = e.target.closest('.modal');
                    if (modal) closeModal(modal.id);
                }
                if (e.target.classList.contains('modal')) {
                    closeModal(e.target.id);
                }

                // Edit affiliate
                const editBtn = e.target.closest('.edit-affiliate-btn');
                if (editBtn) {
                    const data = JSON.parse(editBtn.getAttribute('data-affiliate'));
                    editAffiliate(data);
                }
            });

            // Confirmation handling
            document.addEventListener('submit', function(e) {
                if (e.target.classList.contains('delete-affiliate-form')) {
                    if (!confirm('Permanently delete this affiliate?')) {
                        e.preventDefault();
                    }
                }
                if (e.target.classList.contains('reject-commission-form')) {
                    if (!confirm('Reject this commission?')) {
                        e.preventDefault();
                    }
                }
                if (e.target.classList.contains('complete-payout-form')) {
                    if (!confirm('Mark this payout as complete?')) {
                        e.preventDefault();
                    }
                }
            });
        });

        function showTab(id) { 
            document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
            document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
            const targetContent = document.getElementById(id);
            if (targetContent) targetContent.classList.add('active');
            const targetBtn = document.querySelector(`[data-tab="${id}"]`);
            if (targetBtn) targetBtn.classList.add('active');
        }

        function openModal(id) { 
            const m = document.getElementById(id);
            if (m) m.style.display = 'block'; 
        }
        
        function closeModal(id) { 
            const m = document.getElementById(id);
            if (m) m.style.display = 'none'; 
        }

        function editAffiliate(data) {
            document.getElementById('edit_aff_id').value = data.id;
            document.getElementById('edit_aff_name').value = data.full_name;
            document.getElementById('edit_aff_tier').value = data.tier_id;
            document.getElementById('edit_aff_status').value = data.status;
            document.getElementById('edit_aff_earnings').value = data.total_earnings;
            openModal('editAffiliateModal');
        }

        // --- Modernization Features: Search & AJAX Refresh ---
        let searchTimeout;
        const searchInput = document.getElementById('affiliateSearch');

        if (searchInput) {
            searchInput.addEventListener('input', () => {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => refreshTable('affiliates'), 500);
            });
        }

        function refreshTable(tab, url = null) {
            const wrapper = document.getElementById(`${tab.substring(0,3)}TableWrapper`);
            const loading = document.getElementById(`${tab.substring(0,3)}Loading`);
            const search = searchInput ? searchInput.value : '';
            
            const targetUrl = url || `affiliates.php?ajax=1&tab=${tab}&search=${encodeURIComponent(search)}`;
            
            if (loading) loading.style.display = 'flex';
            if (wrapper) wrapper.style.opacity = '0.5';
            
            fetch(targetUrl)
                .then(r => r.text())
                .then(html => {
                    if (wrapper) {
                        wrapper.innerHTML = html;
                        wrapper.style.opacity = '1';
                    }
                    if (loading) loading.style.display = 'none';
                    
                    if (tab === 'affiliates') {
                        initBulkActions();
                        updateExportLink(search);
                    }
                });
        }

        function updateExportLink(search) {
            const exportBtn = document.querySelector('a[href*="action=export_csv"]');
            if (exportBtn) {
                exportBtn.href = `?action=export_csv&search=${encodeURIComponent(search)}`;
            }
        }

        // Pagination/Link delegation for ALL tabs
        document.addEventListener('click', (e) => {
            const link = e.target.closest('.ajax-page');
            if (link) {
                e.preventDefault();
                const url = new URL(link.href, window.location.origin);
                const tab = url.searchParams.get('tab') || 'affiliates';
                refreshTable(tab, link.href);
            }
        });

        // Tab Switching Premium Logic
        function showTab(id) { 
            // Update buttons
            document.querySelectorAll('.tab-btn').forEach(btn => {
                const isActive = btn.getAttribute('data-tab') === id;
                btn.classList.toggle('active', isActive);
                btn.style.background = isActive ? 'rgba(79, 70, 229, 0.1)' : 'transparent';
                btn.style.color = isActive ? 'var(--brand-primary)' : '#94a3b8';
                btn.style.boxShadow = isActive ? '0 4px 15px rgba(79, 70, 229, 0.1)' : 'none';
            });

            // Update content visibility with smooth transition
            document.querySelectorAll('.tab-content').forEach(content => {
                if (content.id === id) {
                    content.style.display = 'block';
                    setTimeout(() => content.style.opacity = '1', 10);
                } else {
                    content.style.opacity = '0';
                    content.style.display = 'none';
                }
            });
        }

        // Bulk Actions Logic
        function initBulkActions() {
            const selectAll = document.getElementById('selectAll');
            const bulkBar = document.getElementById('bulkBar');
            const selectedCount = document.getElementById('selectedCount');

            if (selectAll) {
                selectAll.addEventListener('change', () => {
                    document.querySelectorAll('.affiliate-checkbox').forEach(cb => cb.checked = selectAll.checked);
                    updateBulkBar();
                });
            }

            document.addEventListener('change', (e) => {
                if (e.target.classList.contains('affiliate-checkbox')) {
                    updateBulkBar();
                }
            });

            function updateBulkBar() {
                if (!bulkBar) return;
                const checkboxes = document.querySelectorAll('.affiliate-checkbox:checked');
                const count = checkboxes.length;
                bulkBar.style.display = count > 0 ? 'flex' : 'none';
                if (selectedCount) selectedCount.textContent = count + ' selected';
            }
        }

        initBulkActions();
    </script>
    <script src="assets/js/script.js"></script>
</body>

</html>
