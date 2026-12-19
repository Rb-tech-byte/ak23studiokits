<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../api/config.php';

// Handle settings update
$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Handle Section-based updates
        $action = $_POST['action'] ?? 'system_settings';

        if ($action === 'change_password') {
            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
                throw new Exception("All password fields are required.");
            }

            if ($newPassword !== $confirmPassword) {
                throw new Exception("New passwords do not match.");
            }

            if (strlen($newPassword) < 8) {
                throw new Exception("New password must be at least 8 characters long.");
            }

            // Verify current password
            $userId = $_SESSION['ak23_user_id'];
            $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($currentPassword, $user['password_hash'])) {
                throw new Exception("Incorrect current password.");
            }

            // Update password
            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $updateStmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            $updateStmt->execute([$newHash, $userId]);

            $message = 'Password changed successfully!';
        } else {
            // Prepare statement for upsert
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");

            // Save each post value
            foreach ($_POST as $key => $value) {
                if ($key === 'submit' || $key === 'action' || stripos($key, 'password') !== false || stripos($key, 'csrf') !== false) continue;
                $stmt->execute([$key, $value]);
            }

            // Handle file uploads (Logo)
            if (isset($_FILES['site_logo']) && $_FILES['site_logo']['error'] === UPLOAD_ERR_OK) {
                $logoPath = handleFileUpload($_FILES['site_logo']);
                if ($logoPath) {
                    $stmt->execute(['site_logo', $logoPath]);
                }
            }

            $message = 'Settings updated successfully!';
        }
    } catch (Exception $e) {
        $error = 'Error updating settings: ' . $e->getMessage();
    }
}

// Fetch all settings into an associative array
$stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
$settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Ensure defaults exist for the form
$defaults = [
    'site_name' => 'AK23 Studio Kits',
    'site_logo' => '/logo.png',
    'site_description' => '',
    'contact_email' => 'admin@studiokits.com',
    'currency' => 'USD',
    'exchange_rate' => (string) EXCHANGE_RATE,
    'timezone' => 'UTC',
    'payment_gateway' => 'selcom',
    'selcom_vendor' => '',
    'selcom_api_key' => '',
    'selcom_api_secret' => '',
    'selcom_payout_pin' => '',
    'selcom_base_url' => 'https://apigw.selcommobile.com/v1',
    'selcom_webhook_url' => '',
    'selcom_callback_url' => '',
    'google_client_id' => '',
    'google_client_secret' => '',
    'smtp_host' => '',
    'smtp_port' => '587',
    'smtp_user' => '',
    'smtp_pass' => '',
    'smtp_secure' => 'tls'
];

$settings = array_merge($defaults, $settings);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings | <?= APP_NAME ?> Admin</title>

    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include 'includes/theme_script.php'; ?>
</head>

<body>
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>
        
        <main class="main-content">
            <?php include 'includes/topbar.php'; ?>

            <div class="content-wrapper">
                <div class="page-header">
                    <h1 class="page-title">System Settings</h1>
                    <p style="color: var(--text-secondary);">Configure your global application parameters and third-party integrations.</p>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-success">
                        <i class='bx bx-check-circle' style="font-size: 1.5rem;"></i>
                        <span><?= $message ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-error">
                        <i class='bx bx-error-circle' style="font-size: 1.5rem;"></i>
                        <span><?= $error ?></span>
                    </div>
                <?php endif; ?>

                <form action="settings.php" method="POST" enctype="multipart/form-data" class="settings-form">
                    <?php CsrfService::insertField(); ?>
                    <div class="settings-grid">
                        <!-- Settings Navigation -->
                        <div class="settings-nav" id="settings-tabs">
                            <button type="button" class="settings-nav-item active" data-tab="general">
                                <i class='bx bx-globe'></i>
                                <span>General</span>
                            </button>
                            <button type="button" class="settings-nav-item" data-tab="payments">
                                <i class='bx bx-credit-card'></i>
                                <span>Payments</span>
                            </button>
                            <button type="button" class="settings-nav-item" data-tab="auth">
                                <i class='bx bx-shield-quarter'></i>
                                <span>Authentication</span>
                            </button>
                            <button type="button" class="settings-nav-item" data-tab="security">
                                <i class='bx bx-lock-alt'></i>
                                <span>Security</span>
                            </button>
                            <button type="button" class="settings-nav-item" data-tab="email">
                                <i class='bx bx-envelope'></i>
                                <span>Email & SMTP</span>
                            </button>
                        </div>

                        <!-- Settings Content -->
                        <div class="settings-content">
                            <!-- General Section -->
                            <div class="card tab-pane active" id="general">
                                <div class="card-header">
                                    <h3 class="card-title">General Configuration</h3>
                                </div>
                                <div style="padding: 2rem;">
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label class="form-label">Site Name</label>
                                            <input type="text" class="form-control" name="site_name" value="<?= htmlspecialchars($settings['site_name']) ?>" placeholder="e.g. My Studio">
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Contact Email</label>
                                            <input type="email" class="form-control" name="contact_email" value="<?= htmlspecialchars($settings['contact_email']) ?>" placeholder="admin@example.com">
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Site Logo</label>
                                        <div style="display: flex; align-items: center; gap: 1.5rem; background: var(--bg-card); padding: 1rem; border-radius: var(--radius-md); border: 1px solid var(--border-color);">
                                            <div style="width: 80px; height: 80px; background: var(--bg-body); border-radius: var(--radius-md); overflow: hidden; display: flex; align-items: center; justify-content: center; border: 1px solid var(--border-color);">
                                                <img src="<?= formatImageUrl($settings['site_logo']) ?>" id="logo-preview" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                                            </div>
                                            <div style="flex: 1;">
                                                <input type="file" name="site_logo" id="logo-input" style="display: none;" accept="image/*">
                                                <button type="button" id="upload-logo-btn" class="btn btn-secondary" style="margin-bottom: 0.5rem;">
                                                    <i class='bx bx-upload'></i> Choose New Logo
                                                </button>
                                                <p style="font-size: 11px; color: var(--text-secondary);">Recommended: 512x512px, PNG or WebP with transparent background.</p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label class="form-label">Currency</label>
                                            <select class="form-control" name="currency">
                                                <option value="USD" <?= $settings['currency'] == 'USD' ? 'selected' : '' ?>>USD - US Dollar</option>
                                                <option value="TZS" <?= $settings['currency'] == 'TZS' ? 'selected' : '' ?>>TZS - Tanzanian Shilling</option>
                                                <option value="EUR" <?= $settings['currency'] == 'EUR' ? 'selected' : '' ?>>EUR - Euro</option>
                                            </select>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Exchange Rate (1 USD = ? TZS)</label>
                                            <input type="number" class="form-control" name="exchange_rate" value="<?= htmlspecialchars($settings['exchange_rate']) ?>" placeholder="2500">
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Timezone</label>
                                            <input type="text" class="form-control" name="timezone" value="<?= htmlspecialchars($settings['timezone']) ?>" placeholder="UTC">
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Site Description</label>
                                        <textarea class="form-control" name="site_description" rows="3" placeholder="Enter a brief description..."><?= htmlspecialchars($settings['site_description']) ?></textarea>
                                    </div>
                                </div>
                            </div>

                            <!-- Payment Section -->
                            <div class="card tab-pane" id="payments" style="display: none;">
                                <div class="card-header">
                                    <h3 class="card-title">Payment Gateway (Selcom)</h3>
                                </div>
                                <div style="padding: 2rem;">
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label class="form-label">Active Gateway</label>
                                            <select class="form-control" name="payment_gateway">
                                                <option value="selcom" <?= $settings['payment_gateway'] == 'selcom' ? 'selected' : '' ?>>Selcom</option>
                                                <option value="stripe" <?= $settings['payment_gateway'] == 'stripe' ? 'selected' : '' ?>>Stripe</option>
                                                <option value="cash" <?= $settings['payment_gateway'] == 'cash' ? 'selected' : '' ?>>Manual Cash</option>
                                            </select>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Vendor ID (TILL...)</label>
                                            <input type="text" class="form-control" name="selcom_vendor" value="<?= htmlspecialchars($settings['selcom_vendor']) ?>">
                                        </div>
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label class="form-label">API Key</label>
                                            <input type="text" class="form-control" name="selcom_api_key" value="<?= htmlspecialchars($settings['selcom_api_key']) ?>">
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">API Secret</label>
                                            <input type="password" class="form-control" name="selcom_api_secret" value="<?= htmlspecialchars($settings['selcom_api_secret']) ?>">
                                        </div>
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label class="form-label">Base URL</label>
                                            <input type="text" class="form-control" name="selcom_base_url" value="<?= htmlspecialchars($settings['selcom_base_url']) ?>">
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Payout PIN</label>
                                            <input type="password" class="form-control" name="selcom_payout_pin" value="<?= htmlspecialchars($settings['selcom_payout_pin']) ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Auth Section -->
                            <div class="card tab-pane" id="auth" style="display: none;">
                                <div class="card-header">
                                    <h3 class="card-title">Google OAuth Settings</h3>
                                </div>
                                <div style="padding: 2rem;">
                                    <div class="form-group">
                                        <label class="form-label">Client ID</label>
                                        <input type="text" class="form-control" name="google_client_id" value="<?= htmlspecialchars($settings['google_client_id']) ?>">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Client Secret</label>
                                        <input type="password" class="form-control" name="google_client_secret" value="<?= htmlspecialchars($settings['google_client_secret']) ?>">
                                    </div>
                                </div>
                            </div>

                            <!-- Email Section -->
                            <div class="card tab-pane" id="email" style="display: none;">
                                <div class="card-header">
                                    <h3 class="card-title">SMTP Configuration</h3>
                                </div>
                                <div style="padding: 2rem;">
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label class="form-label">SMTP Host</label>
                                            <input type="text" class="form-control" name="smtp_host" value="<?= htmlspecialchars($settings['smtp_host']) ?>">
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">SMTP Port</label>
                                            <input type="text" class="form-control" name="smtp_port" value="<?= htmlspecialchars($settings['smtp_port']) ?>">
                                        </div>
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label class="form-label">SMTP User</label>
                                            <input type="text" class="form-control" name="smtp_user" value="<?= htmlspecialchars($settings['smtp_user']) ?>">
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">SMTP Password</label>
                                            <input type="password" class="form-control" name="smtp_pass" value="<?= htmlspecialchars($settings['smtp_pass']) ?>">
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">SMTP Secure (tls/ssl)</label>
                                        <input type="text" class="form-control" name="smtp_secure" value="<?= htmlspecialchars($settings['smtp_secure']) ?>">
                                    </div>
                                </div>
                            </div>

                            <!-- Security Section -->
                            <div class="card tab-pane" id="security" style="display: none;">
                                <div class="card-header">
                                    <h3 class="card-title">Account Security</h3>
                                </div>
                                <div style="padding: 2rem;">
                                    <input type="hidden" name="action" id="settings_action" value="system_settings">
                                    <div class="form-group">
                                        <label class="form-label">Current Password</label>
                                        <input type="password" class="form-control" name="current_password" placeholder="Enter current password">
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label class="form-label">New Password</label>
                                            <input type="password" class="form-control" name="new_password" placeholder="Min 8 characters">
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Confirm New Password</label>
                                            <input type="password" class="form-control" name="confirm_password" placeholder="Repeat new password">
                                        </div>
                                    </div>
                                    <div style="margin-top: 1rem; padding: 1rem; background: rgba(251, 191, 36, 0.1); border-radius: 0.5rem; border-left: 4px solid #fbbf24;">
                                        <p style="font-size: 0.85rem; color: #fbbf24;">
                                            <i class='bx bx-info-circle'></i>
                                            Changing your password will NOT affect your Google OAuth login. This password is for local administrative access only.
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div style="margin-top: 2rem; display: flex; justify-content: flex-end;">
                                <button type="submit" name="submit" class="btn btn-primary">
                                    <i class='bx bx-save'></i>
                                    Save System Settings
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </main>
    </div>

    <script>
        document.querySelectorAll('.settings-nav-item').forEach(button => {
            button.addEventListener('click', () => {
                const tabId = button.getAttribute('data-tab');
                
                // Update buttons
                document.querySelectorAll('.settings-nav-item').forEach(btn => btn.classList.remove('active'));
                button.classList.add('active');
                
                // Update panes
                document.querySelectorAll('.tab-pane').forEach(pane => {
                    pane.style.display = 'none';
                    if (pane.id === tabId) {
                        pane.style.display = 'block';
                    }
                });

                // Update action hidden field
                const actionField = document.getElementById('settings_action');
                if (actionField) {
                    actionField.value = (tabId === 'security') ? 'change_password' : 'system_settings';
                }
            });
        });

        // Mobile sidebar toggle (already in main script but just in case)
        const sidebar = document.getElementById('sidebar');
        const sidebarOpen = document.getElementById('sidebar-toggle');
        const sidebarClose = document.getElementById('sidebar-close');

        if (sidebarOpen) {
            sidebarOpen.addEventListener('click', () => sidebar.classList.add('active'));
        }
        if (sidebarClose) {
            sidebarClose.addEventListener('click', () => sidebar.classList.remove('active'));
        }

        // Logo preview logic
        const logoInput = document.getElementById('logo-input');
        const logoPreview = document.getElementById('logo-preview');
        const uploadLogoBtn = document.getElementById('upload-logo-btn');

        if (uploadLogoBtn && logoInput) {
            uploadLogoBtn.addEventListener('click', () => logoInput.click());
        }

        if (logoInput && logoPreview) {
            logoInput.addEventListener('change', function() {
                const file = this.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        logoPreview.src = e.target.result;
                    }
                    reader.readAsDataURL(file);
                }
            });
        }
    </script>
</body>

</html>
