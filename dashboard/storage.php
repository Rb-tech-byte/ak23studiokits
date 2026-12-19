<?php
require_once __DIR__ . '/../api/config.php';
// Initial stats fetch for page load if needed, but we'll use AJAX for real-time.
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_NAME ?> Admin | Storage & Backups</title>

    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        :root {
            --brand-primary: #4F46E5;
            --brand-glow: rgba(251, 113, 133, 0.35);
            --glass-bg: rgba(15, 23, 42, 0.6);
            --glass-border: rgba(255, 255, 255, 0.08);
            --text-muted: #94a3b8;
        }

        body { font-family: 'Inter', sans-serif; background: #070b14; color: #f8fafc; }

        .storage-hero {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 24px;
            margin-bottom: 32px;
        }

        .glass-card {
            background: var(--glass-bg);
            backdrop-filter: blur(20px);
            border: 1px solid var(--glass-border);
            border-radius: 24px;
            padding: 32px;
            position: relative;
            overflow: hidden;
        }

        .stat-circle {
            width: 180px;
            height: 180px;
            border-radius: 50%;
            border: 12px solid rgba(255,255,255,0.03);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            position: relative;
            margin: 0 auto 24px;
        }

        .stat-circle::before {
            content: '';
            position: absolute;
            inset: -12px;
            border-radius: 50%;
            border: 12px solid var(--brand-primary);
            border-bottom-color: transparent;
            border-left-color: transparent;
            transform: rotate(-45deg);
            box-shadow: 0 0 20px var(--brand-glow);
        }

        .btn-premium {
            background: linear-gradient(135deg, #fb7185 0%, #e11d48 100%);
            color: #fff;
            border: none;
            padding: 14px 28px;
            border-radius: 14px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-size: 0.85rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 10px 25px var(--brand-glow);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .btn-premium:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px var(--brand-glow);
            filter: brightness(1.1);
        }

        .config-tabs {
            display: flex;
            gap: 8px;
            background: rgba(255,255,255,0.03);
            padding: 6px;
            border-radius: 14px;
            margin-bottom: 24px;
        }

        .tab-btn {
            flex: 1;
            padding: 10px;
            border-radius: 10px;
            border: none;
            background: transparent;
            color: var(--text-muted);
            font-weight: 700;
            font-size: 0.75rem;
            text-transform: uppercase;
            cursor: pointer;
            transition: 0.3s;
        }

        .tab-btn.active {
            background: rgba(255,255,255,0.08);
            color: #fff;
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
        }

        .history-table { width: 100%; border-collapse: separate; border-spacing: 0 12px; }
        .history-table th { text-align: left; padding: 0 20px; color: var(--text-muted); font-size: 0.7rem; text-transform: uppercase; letter-spacing: 1px; }
        .history-table tr { background: rgba(255,255,255,0.02); border-radius: 16px; transition: 0.3s; }
        .history-table tr:hover { background: rgba(255,255,255,0.04); }
        .history-table td { padding: 20px; font-size: 0.9rem; }
        .history-table td:first-child { border-radius: 16px 0 0 16px; }
        .history-table td:last-child { border-radius: 0 16px 16px 0; }

        .status-pill {
            padding: 6px 12px;
            border-radius: 100px;
            font-size: 0.65rem;
            font-weight: 900;
            text-transform: uppercase;
        }

        .status-success { background: rgba(16, 185, 129, 0.1); color: #10b981; }
        .status-failed { background: rgba(239, 68, 68, 0.1); color: #ef4444; }

        .loader-overlay {
            position: fixed;
            inset: 0;
            background: rgba(7, 11, 20, 0.8);
            backdrop-filter: blur(10px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            flex-direction: column;
            gap: 20px;
        }
    </style>
</head>

<body>
    <div id="loader" class="loader-overlay">
        <i class='bx bx-loader-alt bx-spin' style="font-size: 4rem; color: var(--brand-primary);"></i>
        <div style="font-weight: 800; text-transform: uppercase; letter-spacing: 2px;">Synchronizing System Assets...</div>
    </div>

    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>
        <main class="main-content">
            <?php include 'includes/topbar.php'; ?>

            <div class="content-wrapper">
                <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 40px;">
                    <div>
                        <h1 class="page-title" style="font-size: 2.5rem; font-weight: 800; letter-spacing: -1px;">Storage Architecture</h1>
                        <p style="color: var(--text-muted); margin-top: 8px;">Managed incremental backups and system health monitoring</p>
                    </div>
                    <div style="display: flex; gap: 16px;">
                        <button class="btn-premium" onclick="triggerBackup('incremental')">
                            <i class='bx bx-sync'></i> Incremental Sync
                        </button>
                        <button class="btn-premium" style="background: rgba(255,255,255,0.05); box-shadow: none; border: 1px solid var(--glass-border);" onclick="triggerBackup('full')">
                            <i class='bx bx-archive-in'></i> Full Snapshot
                        </button>
                    </div>
                </div>

                <div class="storage-hero">
                    <!-- DISK USAGE CARD -->
                    <div class="glass-card" style="display: flex; align-items: center; gap: 40px;">
                        <div class="stat-circle">
                            <div id="usagePercent" style="font-size: 2.5rem; font-weight: 800;">--%</div>
                            <div style="font-size: 0.65rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Utilized</div>
                        </div>
                        <div style="flex: 1;">
                            <h3 style="margin-bottom: 20px; font-weight: 800;">Resource Distribution</h3>
                            <div style="display: flex; flex-direction: column; gap: 16px;">
                                <div>
                                    <div style="display: flex; justify-content: space-between; font-size: 0.75rem; margin-bottom: 8px;">
                                        <span style="font-weight: 700;">System Storage</span>
                                        <span id="diskStats" style="color: var(--text-muted);">-- GB / -- GB</span>
                                    </div>
                                    <div style="height: 6px; background: rgba(255,255,255,0.05); border-radius: 100px; overflow: hidden;">
                                        <div id="diskProgress" style="height: 100%; width: 0%; background: var(--brand-primary); box-shadow: 0 0 10px var(--brand-glow);"></div>
                                    </div>
                                </div>
                                <div>
                                    <div style="display: flex; justify-content: space-between; font-size: 0.75rem; margin-bottom: 8px;">
                                        <span style="font-weight: 700;">Bundle Assets (Uploads)</span>
                                        <span id="uploadsSize" style="color: var(--text-muted);">-- MB</span>
                                    </div>
                                    <div style="height: 6px; background: rgba(255,255,255,0.05); border-radius: 100px; overflow: hidden;">
                                        <div id="uploadsProgress" style="height: 100%; width: 0%; background: #00d2ff;"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- SYNC STATUS CARD -->
                    <div class="glass-card" style="padding: 24px;">
                        <h4 style="margin-bottom: 20px; font-weight: 800; font-size: 0.75rem; text-transform: uppercase; color: var(--brand-primary);">Security Status</h4>
                        <div style="display: flex; flex-direction: column; gap: 16px;">
                            <div style="display: flex; align-items: center; gap: 12px;">
                                <div style="width: 40px; height: 40px; border-radius: 10px; background: rgba(16, 185, 129, 0.1); color: #10b981; display: flex; align-items: center; justify-content: center; font-size: 1.25rem;">
                                    <i class='bx bx-check-shield'></i>
                                </div>
                                <div>
                                    <div style="font-size: 0.8rem; font-weight: 800;">Auto-Backup Active</div>
                                    <div style="font-size: 0.7rem; color: var(--text-muted);">Frequency: Daily at 02:00 AM</div>
                                </div>
                            </div>
                            <div style="display: flex; align-items: center; gap: 12px;">
                                <div style="width: 40px; height: 40px; border-radius: 10px; background: rgba(251, 113, 133, 0.1); color: var(--brand-primary); display: flex; align-items: center; justify-content: center; font-size: 1.25rem;">
                                    <i class='bx bx-cloud-upload'></i>
                                </div>
                                <div>
                                    <div style="font-size: 0.8rem; font-weight: 800;">Target: <span id="current_target_display">Local</span></div>
                                    <div id="lastSyncDisplay" style="font-size: 0.7rem; color: var(--text-muted);">Last sync: --</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="storage-hero">
                    <!-- CONFIGURATION -->
                    <div class="glass-card">
                        <h3 style="margin-bottom: 24px; font-weight: 800;">Cloud Infrastructure</h3>
                        <div class="config-tabs">
                            <button class="tab-btn active" onclick="switchTarget('local', this)">Local Arch.</button>
                            <button class="tab-btn" onclick="switchTarget('gdrive', this)">Google Drive</button>
                            <button class="tab-btn" onclick="switchTarget('email', this)">Email Relay</button>
                        </div>
                        
                        <form id="configForm" onsubmit="saveSettings(event)">
                            <input type="hidden" name="target" id="target_input" value="local">
                            
                            <div id="local_config" class="config-panel">
                                <div style="background: rgba(255,255,255,0.03); padding: 16px; border-radius: 14px; border: 1px solid var(--glass-border);">
                                    <p style="font-size: 0.8rem; line-height: 1.6; color: var(--text-muted);">Current backup path: <br><code style="color: #fff;">/backups/*.zip</code></p>
                                </div>
                            </div>

                            <div id="gdrive_config" class="config-panel" style="display: none;">
                                <p style="font-size: 0.75rem; color: var(--text-muted); margin-bottom: 16px;">Connect your studio to Google Drive for off-site redundant storage.</p>
                                <button type="button" class="btn-premium" style="width: 100%; justify-content: center; background: #fff; color: #000; box-shadow: none;">
                                    <i class='bx bxl-google' style="font-size: 1.2rem;"></i> Authorize Drive API
                                </button>
                            </div>

                            <div id="email_config" class="config-panel" style="display: none;">
                                <div style="display: flex; flex-direction: column; gap: 12px;">
                                    <div class="form-group">
                                        <label style="font-size: 0.65rem; font-weight: 800; color: var(--text-muted); text-transform: uppercase;">Relay Recipient</label>
                                        <input type="email" name="email_recipient" class="form-control" style="background: rgba(255,255,255,0.03); border: 1px solid var(--glass-border); padding: 12px; border-radius: 10px; color: #fff; width: 100%;" placeholder="backup@example.com">
                                    </div>
                                </div>
                            </div>

                            <div style="margin-top: 32px; padding-top: 24px; border-top: 1px solid var(--glass-border); display: flex; justify-content: space-between; align-items: center;">
                                <div class="form-group" style="display: flex; align-items: center; gap: 10px;">
                                    <input type="checkbox" name="incremental" id="incremental_check" checked style="accent-color: var(--brand-primary); width: 20px; height: 20px;">
                                    <label style="font-weight: 700; font-size: 0.85rem;">Incremental Sync Only</label>
                                </div>
                                <button type="submit" class="btn-premium" style="padding: 10px 20px;">Update Policy</button>
                            </div>
                        </form>
                    </div>

                    <!-- RECENT ACTIVITY -->
                    <div class="glass-card" style="padding: 0;">
                        <div style="padding: 32px 32px 0;">
                            <h3 style="font-weight: 800;">Log Ledger</h3>
                        </div>
                        <div style="padding: 12px; max-height: 400px; overflow-y: auto;">
                            <table class="history-table">
                                <thead>
                                    <tr>
                                        <th>Timestamp</th>
                                        <th>Status</th>
                                        <th>Metric</th>
                                    </tr>
                                </thead>
                                <tbody id="historyBody">
                                    <!-- AJAX Content -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        function showLoader(show = true) {
            document.getElementById('loader').style.display = show ? 'flex' : 'none';
        }

        async function fetchStats() {
            const res = await fetch('../api/admin/backups.php?action=stats');
            const result = await res.json();
            if (result.success) {
                const s = result.data;
                const totalGB = (s.total / (1024**3)).toFixed(1);
                const usedGB = (s.used / (1024**3)).toFixed(1);
                const percent = ((s.used / s.total) * 100).toFixed(0);
                
                document.getElementById('usagePercent').innerText = percent + '%';
                document.getElementById('diskStats').innerText = usedGB + ' GB / ' + totalGB + ' GB';
                document.getElementById('diskProgress').style.width = percent + '%';
                
                const uploadsMB = (s.uploads_size / (1024**2)).toFixed(1);
                document.getElementById('uploadsSize').innerText = uploadsMB + ' MB';
                document.getElementById('uploadsProgress').style.width = Math.min(100, (s.uploads_size / (s.total * 0.1)) * 100) + '%';
            }
        }

        async function fetchHistory() {
            const res = await fetch('../api/admin/backups.php?action=history');
            const result = await res.json();
            if (result.success) {
                const body = document.getElementById('historyBody');
                if (result.data.length === 0) {
                    body.innerHTML = '<tr><td colspan="3" style="text-align: center; color: var(--text-muted);">No records found.</td></tr>';
                    return;
                }
                body.innerHTML = result.data.map(h => {
                    const filenameMatch = h.details.match(/Filename: (.*?) \|/);
                    const filename = filenameMatch ? filenameMatch[1] : '';
                    return `
                    <tr>
                        <td style="font-weight: 700;">${new Date(h.backup_time).toLocaleString()}</td>
                        <td><span class="status-pill status-${h.status}">${h.status}</span></td>
                        <td>
                            <div style="font-family: 'JetBrains Mono', monospace; font-size: 0.75rem;">${(h.file_size / (1024**2)).toFixed(2)} MB</div>
                            ${filename ? `
                                <div style="margin-top: 8px; display: flex; gap: 8px;">
                                    <button class="btn-premium" style="padding: 4px 8px; font-size: 0.6rem; background: #10b981;" onclick="triggerRestore('${filename}')">Restore</button>
                                    <a href="../backups/${filename}" download class="btn-premium" style="padding: 4px 8px; font-size: 0.6rem; background: #64748b;">Download</a>
                                </div>
                            ` : ''}
                        </td>
                    </tr>
                `}).join('');
                
                if (result.data[0]) {
                    document.getElementById('lastSyncDisplay').innerText = 'Last sync: ' + new Date(result.data[0].backup_time).toLocaleString();
                }
            }
        }

        function switchTarget(target, btn) {
            document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            document.getElementById('target_input').value = target;
            document.querySelectorAll('.config-panel').forEach(p => p.style.display = 'none');
            document.getElementById(target + '_config').style.display = 'block';
        }

        async function triggerBackup(type) {
            if (!confirm(`Initiate ${type} system synchronization?`)) return;
            showLoader(true);
            try {
                const res = await fetch(`../api/admin/backups.php?action=manual_backup&type=${type}`);
                const result = await res.json();
                if (result.success) {
                    alert('Synchronization Successful: ' + result.file);
                } else {
                    alert('Synchronization Failed: ' + result.message);
                }
            } catch (e) {
                alert('Connection Error');
            }
            showLoader(false);
            fetchStats();
            fetchHistory();
        }

        async function triggerRestore(filename) {
            if (!confirm(`CAUTION: Initiating system restoration from ${filename}. This will overwrite current data and files. Continue?`)) return;
            showLoader(true);
            try {
                const res = await fetch(`../api/admin/backups.php?action=restore&file=${filename}`);
                const result = await res.json();
                if (result.success) {
                    alert('System Successfully Restored.');
                    location.reload();
                } else {
                    alert('Restoration Failed: ' + result.message);
                }
            } catch (e) {
                alert('Connection Error during restoration');
            }
            showLoader(false);
        }

        async function saveSettings(e) {
            e.preventDefault();
            const formData = new FormData(e.target);
            formData.append('action', 'update_settings');
            
            showLoader(true);
            const res = await fetch('../api/admin/backups.php', {
                method: 'POST',
                body: formData
            });
            const result = await res.json();
            if (result.success) {
                alert('Storage Policy Updated');
                document.getElementById('current_target_display').innerText = formData.get('target').toUpperCase();
            }
            showLoader(false);
        }

        document.addEventListener('DOMContentLoaded', () => {
            fetchStats();
            fetchHistory();
        });
    </script>
</body>

</html>
