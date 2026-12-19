<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../api/config.php';

$selcomServiceFile = dirname(__DIR__) . '/api/v1/src/Services/SelcomClient.php';
if (file_exists($selcomServiceFile)) {
    require_once $selcomServiceFile;
}

// Initialize Selcom Client for balance check
$selcom = null;
$balance = null;
$balanceError = null;

$hasApiKey = defined('SELCOM_API_KEY') && !empty(SELCOM_API_KEY);
$hasApiSecret = defined('SELCOM_API_SECRET') && !empty(SELCOM_API_SECRET);
$hasVendor = defined('SELCOM_VENDOR') && !empty(SELCOM_VENDOR);
$hasBaseUrl = defined('SELCOM_BASE_URL') && !empty(SELCOM_BASE_URL);

if ($hasApiKey && $hasApiSecret && $hasVendor && class_exists('SelcomClient')) {
    try {
        $baseUrl = $hasBaseUrl ? SELCOM_BASE_URL : 'https://apigw.selcommobile.com';
        $pin = defined('SELCOM_PIN') && !empty(SELCOM_PIN) ? SELCOM_PIN : '0000';
        $selcom = new SelcomClient(SELCOM_API_KEY, SELCOM_API_SECRET, $baseUrl);
        $txId = 'BAL-' . time();
        $resp = $selcom->getFloatBalance(SELCOM_VENDOR, $pin, $txId);
        
        if ($resp && ($resp['resultcode'] ?? '') === '000') {
            $balance = $resp['data'][0] ?? null;
        } else {
            $balanceError = $resp['message'] ?? 'Failed to fetch balance';
        }
    } catch (\Throwable $e) {
        $balanceError = $e->getMessage();
    }
} elseif (!$hasApiKey || !$hasApiSecret || !$hasVendor) {
    $balanceError = 'Selcom credentials not configured in Settings.';
}

// Pagination settings
$itemsPerPage = 5;

// 1. Pagination for outgoing transactions
$pageOut = isset($_GET['page_out']) ? (int)$_GET['page_out'] : 1;
if ($pageOut < 1) $pageOut = 1;
$offsetOut = ($pageOut - 1) * $itemsPerPage;

$countStmt = $pdo->query("SELECT COUNT(*) FROM selcom_transactions");
$totalOut = $countStmt->fetchColumn();
$totalPagesOut = ceil($totalOut / $itemsPerPage);

$stmt = $pdo->prepare("SELECT * FROM selcom_transactions ORDER BY created_at DESC LIMIT ? OFFSET ?");
$stmt->bindValue(1, $itemsPerPage, PDO::PARAM_INT);
$stmt->bindValue(2, $offsetOut, PDO::PARAM_INT);
$stmt->execute();
$outTransactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. Pagination for incoming webhooks
$pageWh = isset($_GET['page_wh']) ? (int)$_GET['page_wh'] : 1;
if ($pageWh < 1) $pageWh = 1;
$offsetWh = ($pageWh - 1) * $itemsPerPage;

$countStmtWh = $pdo->query("SELECT COUNT(*) FROM selcom_webhook_events");
$totalWh = $countStmtWh->fetchColumn();
$totalPagesWh = ceil($totalWh / $itemsPerPage);

$stmt = $pdo->prepare("SELECT * FROM selcom_webhook_events ORDER BY created_at DESC LIMIT ? OFFSET ?");
$stmt->bindValue(1, $itemsPerPage, PDO::PARAM_INT);
$stmt->bindValue(2, $offsetWh, PDO::PARAM_INT);
$stmt->execute();
$webhooks = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!function_exists('getStatusBadgeClass')) {
    function getStatusBadgeClass($status) {
        $status = strtoupper((string)$status);
        if (in_array($status, ['SUCCESS', 'COMPLETED', 'PAID', 'PUSH_INITIATED', 'ORDER_CREATED'])) return 'badge-success';
        if (in_array($status, ['FAIL', 'FAILED', 'REJECTED', 'CANCELLED', 'USERCANCELLED'])) return 'badge-danger';
        if (in_array($status, ['PENDING', 'INPROGRESS', 'PROCESSING', 'INITIATED'])) return 'badge-warning';
        return 'badge-info';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Selcom Gateway | <?= APP_NAME ?> Admin</title>

    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include 'includes/theme_script.php'; ?>
    <style>
        .badge-info { background: rgba(79, 70, 229, 0.1); color: var(--brand-primary); }
        .badge-danger { background: rgba(239, 68, 68, 0.1); color: var(--danger-red); }
        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.85);
            backdrop-filter: blur(12px);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 2rem;
        }
        .modal-content {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 2rem;
            width: 100%;
            max-width: 800px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
        }
        .payload-box {
            background: rgba(0, 0, 0, 0.3);
            border-radius: 1rem;
            padding: 1.5rem;
            font-family: monospace;
            font-size: 0.8rem;
            color: var(--brand-primary);
            overflow-x: auto;
            border: 1px solid var(--border-color);
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>
        
        <main class="main-content">
            <?php include 'includes/topbar.php'; ?>

            <div class="content-wrapper">
                <div class="page-header" style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <h1 class="page-title">Selcom Gateway</h1>
                        <p style="color: var(--text-secondary);">Monitor float balance and transaction logs</p>
                    </div>
                    <a href="settings.php" class="btn btn-primary" style="gap: 0.5rem;">
                        <i class='bx bx-cog'></i> Settings
                    </a>
                </div>

                <!-- Balance Stats Grid -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-header">
                            <div class="stat-icon bg-blue">
                                <i class='bx bx-wallet'></i>
                            </div>
                            <span class="stat-label">Float Balance</span>
                        </div>
                        <div>
                            <?php if ($balance): ?>
                                <div class="stat-value"><?= formatCurrency(($balance['balance'] ?? 0) / EXCHANGE_RATE, $balance['balance'] ?? 0) ?></div>
                                <div class="badge badge-success" style="font-size: 0.65rem; padding: 0.15rem 0.5rem;">
                                    ACTIVE: <?= htmlspecialchars($balance['vendor']) ?>
                                </div>
                            <?php elseif ($balanceError): ?>
                                <div style="color: var(--danger-red); font-size: 0.8rem; font-weight: 600;">Error: <?= htmlspecialchars($balanceError) ?></div>
                                <div style="font-size: 0.65rem; color: var(--text-muted); margin-top: 0.25rem;">Check SELCOM_PIN in settings</div>
                            <?php else: ?>
                                <div class="stat-value" style="font-size: 1.5rem; color: var(--text-muted);">NOT CONFIGURED</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-header">
                            <div class="stat-icon bg-green">
                                <i class='bx bx-trending-up'></i>
                            </div>
                            <span class="stat-label">Today's Sales</span>
                        </div>
                        <div>
                            <?php
                            $today = date('Y-m-d');
                            $salesStmt = $pdo->prepare("SELECT SUM(amount) as total FROM selcom_transactions WHERE status = 'completed' AND DATE(created_at) = ?");
                            $salesStmt->execute([$today]);
                            $todaySales = $salesStmt->fetch()['total'] ?? 0;
                            ?>
                            <div class="stat-value"><?= formatCurrency($todaySales / EXCHANGE_RATE, $todaySales) ?></div>
                            <p style="font-size: 0.75rem; color: var(--text-secondary);">Successful Selcom orders</p>
                        </div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-header">
                            <div class="stat-icon bg-purple">
                                <i class='bx bx-transfer'></i>
                            </div>
                            <span class="stat-label">24h Activity</span>
                        </div>
                        <div>
                            <?php
                            $reqStmt = $pdo->query("SELECT COUNT(*) as count FROM selcom_transactions WHERE created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)");
                            $reqCount = $reqStmt->fetch()['count'] ?? 0;
                            ?>
                            <div class="stat-value"><?= number_format($reqCount) ?></div>
                            <p style="font-size: 0.75rem; color: var(--text-secondary);">API requests initiated</p>
                        </div>
                    </div>
                </div>

                <!-- Outgoing Transactions Table -->
                <div class="card" style="margin-bottom: 3rem;">
                    <div class="card-header">
                        <h3 class="card-title"><i class='bx bx-export' style="color: var(--brand-primary);"></i> Outgoing Requests</h3>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Date/Time</th>
                                    <th>Ref / Order</th>
                                    <th>Customer Phone</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($outTransactions as $tx): ?>
                                <tr>
                                    <td style="white-space: nowrap;"><?= date('M j, H:i', strtotime($tx['created_at'])) ?></td>
                                    <td>
                                        <div style="font-weight: 600; color: var(--brand-primary); font-family: monospace; font-size: 0.8rem;">
                                            <?= htmlspecialchars($tx['selcom_order'] ?: $tx['order_id']) ?>
                                        </div>
                                    </td>
                                    <td><?= htmlspecialchars($tx['phone']) ?></td>
                                    <td style="font-weight: 700;"><?= formatCurrency($tx['amount'] / EXCHANGE_RATE, $tx['amount']) ?></td>
                                    <td>
                                        <span class="badge <?= getStatusBadgeClass($tx['status']) ?>">
                                            <?= htmlspecialchars($tx['status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <button class="btn inspect-btn" data-tx='<?= htmlspecialchars(json_encode([
                                            "status" => $tx["status"],
                                            "result_code" => $tx["result_code"],
                                            "message" => $tx["message"],
                                            "request" => json_decode($tx["raw_request"] ?? "{}", true),
                                            "response" => json_decode($tx["raw_response"] ?? "{}", true)
                                        ]), ENT_QUOTES) ?>' style="padding: 0.4rem 0.8rem; background: rgba(255,255,255,0.05); border: 1px solid var(--border-color); font-size: 0.7rem; text-transform: uppercase; font-weight: 700;">
                                            Inspect
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Outgoing Pagination -->
                    <div class="pagination-container">
                        <span class="pagination-info">Page <?= $pageOut ?> / <?= $totalPagesOut ?></span>
                        <div class="pagination-pages">
                            <?php if ($pageOut > 1): ?>
                                <a href="?page_out=<?= $pageOut - 1 ?>&page_wh=<?= $pageWh ?>" class="page-link prev-next">PREV</a>
                            <?php endif; ?>
                            
                            <a href="#" class="page-link active"><?= $pageOut ?></a>

                            <?php if ($pageOut < $totalPagesOut): ?>
                                <a href="?page_out=<?= $pageOut + 1 ?>&page_wh=<?= $pageWh ?>" class="page-link prev-next">NEXT</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Incoming Webhooks Table -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class='bx bx-import' style="color: var(--success-green);"></i> Webhook Events</h3>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Date/Time</th>
                                    <th>Trans ID</th>
                                    <th>Channel</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Execution</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($webhooks as $wh): ?>
                                <tr>
                                    <td style="white-space: nowrap;"><?= date('M j, H:i', strtotime($wh['created_at'])) ?></td>
                                    <td>
                                        <div style="font-weight: 600; color: var(--success-green); font-family: monospace; font-size: 0.8rem;">
                                            <?= htmlspecialchars($wh['trans_id']) ?>
                                        </div>
                                    </td>
                                    <td style="text-transform: uppercase; font-size: 0.75rem; font-weight: 700; color: var(--text-secondary);"><?= htmlspecialchars($wh['channel']) ?></td>
                                    <td style="font-weight: 700;"><?= formatCurrency($wh['amount'] / EXCHANGE_RATE, $wh['amount']) ?></td>
                                    <td>
                                        <span class="badge <?= getStatusBadgeClass($wh['status']) ?>">
                                            <?= htmlspecialchars($wh['status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($wh['processed']): ?>
                                            <div style="display: flex; align-items: center; gap: 0.4rem; color: var(--success-green); font-weight: 700; font-size: 0.7rem;">
                                                <i class='bx bxs-check-circle' style="font-size: 1rem;"></i> PROCESSED
                                            </div>
                                        <?php else: ?>
                                            <div style="display: flex; align-items: center; gap: 0.4rem; color: var(--warning-amber); font-weight: 700; font-size: 0.7rem;">
                                                <i class='bx bxs-time-five' style="font-size: 1rem;"></i> QUEUED
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Webhook Pagination -->
                    <div class="pagination-container">
                        <span class="pagination-info">Page <?= $pageWh ?> / <?= $totalPagesWh ?></span>
                        <div class="pagination-pages">
                            <?php if ($pageWh > 1): ?>
                                <a href="?page_out=<?= $pageOut ?>&page_wh=<?= $pageWh - 1 ?>" class="page-link prev-next">PREV</a>
                            <?php endif; ?>

                            <a href="#" class="page-link active"><?= $pageWh ?></a>

                            <?php if ($pageWh < $totalPagesWh): ?>
                                <a href="?page_out=<?= $pageOut ?>&page_wh=<?= $pageWh + 1 ?>" class="page-link prev-next">NEXT</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Details Modal -->
    <div id="modal" class="modal">
        <div class="modal-content">
            <div style="padding: 1.5rem 2rem; border-bottom: 1px solid rgba(255, 255, 255, 0.08); display: flex; justify-content: space-between; align-items: center; background: rgba(255,255,255,0.02);">
                <div>
                    <h3 style="font-size: 1.25rem; font-weight: 800; text-transform: uppercase; letter-spacing: -0.025em;">Request Details</h3>
                    <p id="modal-status-text" style="font-size: 0.7rem; font-weight: 700; color: var(--text-secondary); margin-top: 0.25rem;"></p>
                </div>
                <button id="close-modal-btn" style="background: none; border: none; color: var(--text-secondary); cursor: pointer; font-size: 2rem;"><i class='bx bx-x'></i></button>
            </div>
            <div style="padding: 2rem; overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 2rem;">
                <div>
                    <label style="display: block; font-size: 0.65rem; font-weight: 800; color: var(--brand-primary); text-transform: uppercase; letter-spacing: 0.1em; margin-bottom: 0.75rem;">Request Payload</label>
                    <pre id="modal-request" class="payload-box"></pre>
                </div>
                <div>
                    <label style="display: block; font-size: 0.65rem; font-weight: 800; color: #06b6d4; text-transform: uppercase; letter-spacing: 0.1em; margin-bottom: 0.75rem;">Selcom Response</label>
                    <pre id="modal-response" class="payload-box" style="color: #67e8f9;"></pre>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Global Delegation
            document.addEventListener('click', function(e) {
                const inspectBtn = e.target.closest('.inspect-btn');
                if (inspectBtn) {
                    const data = JSON.parse(inspectBtn.getAttribute('data-tx'));
                    viewDetails(data);
                }

                if (e.target.id === 'close-modal-btn' || e.target.closest('#close-modal-btn')) {
                    closeModal();
                }

                if (e.target.id === 'modal') {
                    closeModal();
                }
            });
        });

        function viewDetails(data) {
            document.getElementById('modal-status-text').textContent = `STATUS: ${data.status} | RESULT CODE: ${data.result_code || 'N/A'} | MSG: ${data.message || 'None'}`;
            document.getElementById('modal-request').textContent = JSON.stringify(data.request, null, 4);
            document.getElementById('modal-response').textContent = JSON.stringify(data.response, null, 4);
            document.getElementById('modal').style.display = 'flex';
        }

        function closeModal() {
            const modal = document.getElementById('modal');
            if (modal) modal.style.display = 'none';
        }
    </script>
    <script src="assets/js/script.js"></script>
</body>
</html>
