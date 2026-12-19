<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../api/config.php';

$days = isset($_GET['days']) ? (int)$_GET['days'] : 30;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$sourceFilter = $_GET['source'] ?? null;
$countryFilter = $_GET['country'] ?? null;
$deviceFilter = $_GET['device'] ?? null;

// Build Filter SQL
$where = ["created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)"];
$params = [$days];
if ($sourceFilter) { $where[] = "source = ?"; $params[] = $sourceFilter; }
if ($countryFilter) { $where[] = "country = ?"; $params[] = $countryFilter; }
if ($deviceFilter) { $where[] = "device_type = ?"; $params[] = $deviceFilter; }
$whereSql = implode(" AND ", $where);

// Handle Analytics Purge
if (isset($_POST['action']) && $_POST['action'] === 'purge_analytics') {
    try {
        $olderThan = isset($_POST['purge_range']) ? (int)$_POST['purge_range'] : 0;
        
        if ($olderThan > 0) {
            // Partial Purge
            $stmt1 = $pdo->prepare("DELETE FROM analytics_sessions WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
            $stmt2 = $pdo->prepare("DELETE FROM analytics_pageviews WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
            $stmt3 = $pdo->prepare("DELETE FROM analytics_events WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
            $stmt1->execute([$olderThan]);
            $stmt2->execute([$olderThan]);
            $stmt3->execute([$olderThan]);
            $msg = "purged_partial";
        } else {
            // Full Purge
            $pdo->exec("DELETE FROM analytics_sessions");
            $pdo->exec("DELETE FROM analytics_pageviews");
            $pdo->exec("DELETE FROM analytics_events");
            $msg = "purged_full";
        }
        
        header("Location: analytics.php?msg=" . $msg);
        exit;
    } catch (PDOException $e) {
        $error = "Failed to clear data: " . $e->getMessage();
    }
}

try {
    // 1. Core Summary
    $stmt = $pdo->prepare("SELECT COUNT(*) as sessions, COUNT(DISTINCT ip_address) as visitors, SUM(is_returning) as `returning` FROM analytics_sessions WHERE $whereSql");
    $stmt->execute($params);
    $summary = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM analytics_pageviews WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)");
    $stmt->execute([$days]);
    $totalPageviews = $stmt->fetchColumn();

    // 2. Data for Charts
    $stmt = $pdo->prepare("SELECT DATE(created_at) as date, COUNT(*) as count FROM analytics_sessions WHERE $whereSql GROUP BY DATE(created_at) ORDER BY date ASC");
    $stmt->execute($params);
    $dailyVisits = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("SELECT source, COUNT(*) as count FROM analytics_sessions WHERE $whereSql GROUP BY source ORDER BY count DESC LIMIT 5");
    $stmt->execute($params);
    $sourceStats = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("SELECT country, COUNT(*) as count FROM analytics_sessions WHERE $whereSql GROUP BY country ORDER BY count DESC LIMIT 5");
    $stmt->execute($params);
    $countryStats = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Paginated Sessions
    $limit = 5;
    $offset = ($page - 1) * $limit;
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM analytics_sessions WHERE $whereSql");
    $stmt->execute($params);
    $totalRows = $stmt->fetchColumn();
    $totalPages = ceil($totalRows / $limit);

    $stmt = $pdo->prepare("SELECT * FROM analytics_sessions WHERE $whereSql ORDER BY created_at DESC LIMIT $limit OFFSET $offset");
    $stmt->execute($params);
    $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 4. Fetch available filters for dropdowns
    $allSources = $pdo->query("SELECT DISTINCT source FROM analytics_sessions WHERE source IS NOT NULL ORDER BY source ASC")->fetchAll(PDO::FETCH_COLUMN);
    $allCountries = $pdo->query("SELECT DISTINCT country FROM analytics_sessions WHERE country IS NOT NULL AND country != 'KE' ORDER BY country ASC")->fetchAll(PDO::FETCH_COLUMN);

} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Advanced Analytics | <?= APP_NAME ?> Admin</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <?php include 'includes/theme_script.php'; ?>
    <style>
        .filter-bar {
            background: var(--card-bg);
            padding: 1.25rem;
            border-radius: var(--radius-lg);
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            margin-bottom: 2rem;
            border: 1px solid var(--border-color);
            align-items: flex-end;
        }
        .filter-group { display: flex; flex-direction: column; gap: 0.5rem; }
        .filter-group label { font-size: 0.75rem; font-weight: 700; color: var(--text-secondary); text-transform: uppercase; }
        .filter-select { 
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            color: var(--text-primary);
            padding: 0.5rem 1rem;
            border-radius: var(--radius-md);
            font-size: 0.875rem;
            min-width: 150px;
        }
        .chart-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        @media (max-width: 1024px) { .chart-grid { grid-template-columns: 1fr; } }
        
        .card-chart { padding: 1.5rem; height: 100%; }
        .session-table img { width: 24px; height: 18px; border-radius: 2px; object-fit: cover; }
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 0.25rem;
            margin-top: 2rem;
        }
        .page-link {
            min-width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            color: var(--text-primary);
            text-decoration: none;
            transition: all 0.2s;
            font-weight: 600;
            font-size: 0.85rem;
        }
        .page-link.active { background: var(--brand-primary); color: white; border-color: var(--brand-primary); }
        .page-link:hover:not(.active) { background: var(--bg-secondary); border-color: var(--brand-primary); color: var(--brand-primary); }
        .page-link.disabled { opacity: 0.3; cursor: not-allowed; pointer-events: none; }
        
        .returning-badge {
            font-size: 0.65rem;
            background: var(--accent-purple);
            color: white;
            padding: 2px 6px;
            border-radius: 4px;
            font-weight: 800;
        }

        .purge-controls {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            background: rgba(244, 63, 94, 0.05);
            padding: 0.5rem 1rem;
            border-radius: 12px;
            border: 1px dashed rgba(244, 63, 94, 0.2);
            margin-left: auto;
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>
        <main class="main-content">
            <?php include 'includes/topbar.php'; ?>
            <div class="content-wrapper">
                <div class="page-header">
                    <h1 class="page-title">Website Analytics & Insights</h1>
                    <p style="color: var(--text-secondary);">Real-time monitoring and geographical traffic attribution. (DB Last Reset: <?= date('H:i:s') ?>)</p>
                </div>

                <!-- Filters -->
                <form class="filter-bar" method="GET">
                    <div class="filter-group">
                        <label>Period</label>
                        <select name="days" class="filter-select">
                            <option value="7" <?= $days == 7 ? 'selected' : '' ?>>Last 7 Days</option>
                            <option value="30" <?= $days == 30 ? 'selected' : '' ?>>Last 30 Days</option>
                            <option value="90" <?= $days == 90 ? 'selected' : '' ?>>Last 90 Days</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Device</label>
                        <select name="device" class="filter-select">
                            <option value="">All Devices</option>
                            <option value="desktop" <?= $deviceFilter == 'desktop' ? 'selected' : '' ?>>Desktop</option>
                            <option value="mobile" <?= $deviceFilter == 'mobile' ? 'selected' : '' ?>>Mobile</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Source</label>
                        <select name="source" class="filter-select">
                            <option value="">All Sources</option>
                            <?php foreach ($allSources as $src): ?>
                                <option value="<?= htmlspecialchars($src) ?>" <?= $sourceFilter == $src ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($src) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Country</label>
                        <select name="country" class="filter-select">
                            <option value="">All Countries</option>
                            <?php foreach ($allCountries as $c): ?>
                                <option value="<?= htmlspecialchars($c) ?>" <?= $countryFilter == $c ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary" style="padding: 0.6rem 1.5rem;">Apply Filters</button>
                    <a href="analytics.php" class="btn btn-secondary" style="padding: 0.6rem 1.5rem; text-decoration: none;">Reset</a>
                </form>

                <div class="purge-controls" style="margin-bottom: 2rem;">
                    <form method="POST" id="purgeForm" onsubmit="return confirm('WARNING: Selected data will be permanently deleted. Continue?')">
                        <?php CsrfService::insertField(); ?>
                        <input type="hidden" name="action" value="purge_analytics">
                        <div style="display:flex; gap:0.5rem; align-items:center; justify-content: flex-end;">
                            <span style="font-size: 0.75rem; font-weight: 700; color: var(--text-secondary); text-transform: uppercase;">Database Maintenance:</span>
                            <select name="purge_range" class="filter-select" style="min-width:180px; height:38px; padding:0 0.75rem;">
                                <option value="90">Older than 90 Days</option>
                                <option value="60">Older than 60 Days</option>
                                <option value="30">Older than 30 Days</option>
                                <option value="0">Delete ALL History</option>
                            </select>
                            <button type="submit" class="btn btn-danger" style="padding: 0 1rem; height:38px; background: var(--error-red); border:none; border-radius:8px; color:white; font-weight:700; cursor:pointer;">
                                <i class='bx bx-trash'></i> Purge Data
                            </button>
                        </div>
                    </form>
                </div>

                <?php if (isset($_GET['msg']) && strpos($_GET['msg'], 'purged') !== false): ?>
                    <div style="background: rgba(16, 185, 129, 0.1); color: #10b981; padding: 1rem; border-radius: 8px; margin-bottom: 2rem; border: 1px solid rgba(16, 185, 129, 0.2);">
                        <i class='bx bx-check-circle'></i> <?= $_GET['msg'] === 'purged_full' ? 'All analytics history has been wiped.' : 'Obsolete analytics data has been purged successfully.' ?>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($error)): ?>
                    <div style="background: rgba(244, 63, 94, 0.1); color: #f43f5e; padding: 1rem; border-radius: 8px; margin-bottom: 2rem; border: 1px solid rgba(244, 63, 94, 0.2);">
                        <i class='bx bx-error'></i> <?= $error ?>
                    </div>
                <?php endif; ?>

                <!-- High Level Stats -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-header"><div class="stat-icon bg-blue"><i class='bx bx-group'></i></div></div>
                        <div><div class="stat-label">Total Sessions</div><div class="stat-value"><?= number_format((float)($summary['sessions'] ?? 0)) ?></div></div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-header"><div class="stat-icon bg-green"><i class='bx bx-user-check'></i></div></div>
                        <div><div class="stat-label">Unique Visitors</div><div class="stat-value"><?= number_format((float)($summary['visitors'] ?? 0)) ?></div></div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-header"><div class="stat-icon bg-purple"><i class='bx bx-refresh'></i></div></div>
                        <div><div class="stat-label">Returning Users</div><div class="stat-value"><?= number_format((float)($summary['returning'] ?? 0)) ?></div></div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-header"><div class="stat-icon bg-cyan"><i class='bx bx-mouse-alt'></i></div></div>
                        <div><div class="stat-label">Total Pageviews</div><div class="stat-value"><?= number_format((float)($totalPageviews ?? 0)) ?></div></div>
                    </div>
                </div>

                <!-- Charts Section -->
                <div class="chart-grid">
                    <div class="card card-chart">
                        <h3 class="card-title" style="margin-bottom: 1.5rem;">Traffic Over Time</h3>
                        <div class="chart-container">
                            <canvas id="trafficChart"></canvas>
                        </div>
                    </div>
                    <div class="card card-chart">
                        <h3 class="card-title" style="margin-bottom: 1.5rem;">Traffic by Source</h3>
                        <div class="chart-container">
                            <canvas id="sourceChart"></canvas>
                        </div>
                    </div>
                </div>

                <!-- Detailed Attribution Table -->
                <div class="card">
                    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                        <h3 class="card-title">Granular Session Attribution</h3>
                        <span style="font-size: 0.75rem; color: var(--text-secondary);"><?= number_format($totalRows) ?> records found</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table session-table">
                            <thead>
                                <tr>
                                    <th>Visitor Detail</th>
                                    <th>Acquisition</th>
                                    <th>Geolocation & ISP</th>
                                    <th>Device / OS</th>
                                    <th>Activity Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($sessions as $s): ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight: 700; font-size: 0.85rem; display: flex; align-items: center; gap: 0.5rem;">
                                                <?= substr($s['session_id'], 0, 8) ?>...
                                                <?php if ($s['is_returning']): ?>
                                                    <span class="returning-badge">RETURNING</span>
                                                <?php endif; ?>
                                            </div>
                                            <div style="font-size: 0.7rem; color: var(--text-secondary);"><?= $s['ip_address'] ?></div>
                                        </td>
                                        <td>
                                            <div style="font-weight: 600; font-size: 0.85rem; color: var(--brand-primary);"><?= htmlspecialchars($s['source']) ?></div>
                                            <div style="font-size: 0.7rem; color: var(--text-secondary);"><?= htmlspecialchars($s['medium']) ?> / <?= htmlspecialchars($s['campaign'] ?: 'none') ?></div>
                                        </td>
                                        <td>
                                            <div style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem;">
                                                <img src="https://flagcdn.com/w40/<?= strtolower($s['country']) ?>.png" 
                                                     onerror="this.src='https://flagcdn.com/w40/un.png'" alt="<?= $s['country'] ?>">
                                                <span><?= htmlspecialchars($s['city']) ?>, <?= htmlspecialchars($s['country']) ?></span>
                                            </div>
                                            <div style="font-size: 0.7rem; color: var(--text-secondary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 150px;">
                                                <?= htmlspecialchars($s['isp'] ?: 'Unknown ISP') ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div style="font-size: 0.85rem; display: flex; align-items: center; gap: 0.4rem;">
                                                <i class='bx <?= $s['device_type'] == 'mobile' ? 'bx-mobile' : 'bx-desktop' ?>'></i>
                                                <?= htmlspecialchars($s['browser']) ?>
                                            </div>
                                            <div style="font-size: 0.7rem; color: var(--text-secondary);"><?= htmlspecialchars($s['os']) ?></div>
                                        </td>
                                        <td>
                                            <div style="font-size: 0.85rem; font-weight: 500;"><?= date('H:i', strtotime($s['created_at'])) ?></div>
                                            <div style="font-size: 0.7rem; color: var(--text-secondary);"><?= date('M d, Y', strtotime($s['created_at'])) ?></div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($totalPages > 1): ?>
                        <div class="pagination">
                            <?php 
                                $query = $_GET;
                                $prevQuery = $query; $prevQuery['page'] = max(1, $page - 1);
                                $nextQuery = $query; $nextQuery['page'] = min($totalPages, $page + 1);
                            ?>
                            
                            <a href="?<?= http_build_query($prevQuery) ?>" class="page-link <?= $page <= 1 ? 'disabled' : '' ?>">
                                <i class='bx bx-chevron-left'></i>
                            </a>

                            <?php 
                            $start = max(1, $page - 2);
                            $end = min($totalPages, $page + 2);
                            
                            if ($start > 1): ?>
                                <a href="?<?= http_build_query(array_merge($query, ['page' => 1])) ?>" class="page-link">1</a>
                                <?php if ($start > 2): ?><span style="padding:0 10px; opacity:0.5;">...</span><?php endif; ?>
                            <?php endif; ?>

                            <?php for ($i = $start; $i <= $end; $i++): 
                                $query['page'] = $i;
                            ?>
                                <a href="?<?= http_build_query($query) ?>" class="page-link <?= $page == $i ? 'active' : '' ?>"><?= $i ?></a>
                            <?php endfor; ?>

                            <?php if ($end < $totalPages): ?>
                                <?php if ($end < $totalPages - 1): ?><span style="padding:0 10px; opacity:0.5;">...</span><?php endif; ?>
                                <a href="?<?= http_build_query(array_merge($query, ['page' => $totalPages])) ?>" class="page-link"><?= $totalPages ?></a>
                            <?php endif; ?>

                            <a href="?<?= http_build_query($nextQuery) ?>" class="page-link <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                <i class='bx bx-chevron-right'></i>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Data for Charts
        const dailyData = <?= json_encode($dailyVisits) ?>;
        const sourceData = <?= json_encode($sourceStats) ?>;

        // Traffic Chart (Line)
        new Chart(document.getElementById('trafficChart'), {
            type: 'line',
            data: {
                labels: dailyData.map(d => d.date),
                datasets: [{
                    label: 'Sessions',
                    data: dailyData.map(d => d.count),
                    borderColor: '#FBB034',
                    backgroundColor: 'rgba(251, 176, 52, 0.1)',
                    fill: true,
                    tension: 0.4,
                    borderWidth: 3
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, grid: { color: 'rgba(255,255,255,0.05)' } },
                    x: { grid: { display: false } }
                }
            }
        });

        // Source Chart (Doughnut)
        new Chart(document.getElementById('sourceChart'), {
            type: 'doughnut',
            data: {
                labels: sourceData.map(s => s.source),
                datasets: [{
                    data: sourceData.map(s => s.count),
                    backgroundColor: ['#FBB034', '#3b82f6', '#10b981', '#8b5cf6', '#f43f5e'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { color: '#94a3b8', padding: 20 } }
                },
                cutout: '70%'
            }
        });
    </script>
    <script src="assets/js/script.js"></script>
</body>
</html>
