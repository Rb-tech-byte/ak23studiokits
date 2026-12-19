<?php
require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/includes/auth.php';

// Handle form submissions
$message = '';
$messageType = '';

// CREATE User (Manual Admin Creation)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create') {
    try {
        $userId = 'usr' . bin2hex(random_bytes(6));
        $passHash = password_hash($_POST['password'], PASSWORD_DEFAULT);
        
        $stmt = $pdo->prepare("
            INSERT INTO users (
                id, full_name, email, password, role, is_active, is_verified, created_at
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, NOW()
            )
        ");

        $stmt->execute([
            $userId,
            $_POST['full_name'],
            $_POST['email'],
            $passHash,
            $_POST['role'] ?? 'user',
            isset($_POST['is_active']) ? 1 : 0,
            1 // Mark as verified by default if created by admin
        ]);

        $message = 'User created successfully!';
        $messageType = 'success';
    } catch (PDOException $e) {
        $message = 'Error creating user: ' . $e->getMessage();
        $messageType = 'error';
    }
}

// UPDATE User
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update') {
    try {
        $sql = "UPDATE users SET full_name = ?, email = ?, role = ?, is_active = ?, is_verified = ? ";
        $params = [
            $_POST['full_name'],
            $_POST['email'],
            $_POST['role'],
            isset($_POST['is_active']) ? 1 : 0,
            isset($_POST['is_verified']) ? 1 : 0
        ];

        // Only update password if provided
        if (!empty($_POST['password'])) {
            $sql .= ", password = ? ";
            $params[] = password_hash($_POST['password'], PASSWORD_DEFAULT);
        }

        $sql .= " WHERE id = ?";
        $params[] = $_POST['user_id'];
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $message = 'User updated successfully!';
        $messageType = 'success';
    } catch (PDOException $e) {
        $message = 'Error updating user: ' . $e->getMessage();
        $messageType = 'error';
    }
}

// DELETE User
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    try {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$_POST['user_id']]);
        $message = 'User deleted successfully!';
        $messageType = 'success';
    } catch (PDOException $e) {
        $message = 'Error deleting user: ' . $e->getMessage();
        $messageType = 'error';
    }
}

// Pagination & Search
$usersPerPage = 10;
$currentPage = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$offset = ($currentPage - 1) * $usersPerPage;
$searchTerm = $_GET['search'] ?? '';

try {
    $where = "WHERE 1=1";
    if ($searchTerm) {
        $where .= " AND (full_name LIKE :search OR email LIKE :search)";
    }

    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM users $where");
    if ($searchTerm) $stmtCount->bindValue(':search', "%$searchTerm%");
    $stmtCount->execute();
    $totalUsers = $stmtCount->fetchColumn();
    $totalPages = ceil($totalUsers / $usersPerPage);

    $stmt = $pdo->prepare("
        SELECT * FROM users 
        $where
        ORDER BY created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    if ($searchTerm) $stmt->bindValue(':search', "%$searchTerm%");
    $stmt->bindValue(':limit', (int)$usersPerPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
    $stmt->execute();
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_NAME ?> Admin | User Management</title>

    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include 'includes/theme_script.php'; ?>
    <style>
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-bottom: 2.5rem;
        }

        .page-header h1 {
            font-size: 2.25rem;
            font-weight: 800;
            color: var(--text-primary);
            letter-spacing: -0.04em;
            margin-bottom: 0.5rem;
        }

        .page-header p {
            color: var(--text-secondary);
            font-size: 0.95rem;
        }

        /* Stats Section */
        .users-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2.5rem;
        }

        .stat-badge {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            padding: 1.25rem;
            border-radius: var(--radius-lg);
            display: flex;
            align-items: center;
            gap: 1rem;
            transition: all 0.3s ease;
        }

        .stat-badge:hover {
            border-color: var(--brand-primary);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .stat-badge i {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            background: rgba(251, 176, 52, 0.1);
            color: var(--brand-primary);
        }

        .stat-badge-info h4 {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-secondary);
            margin-bottom: 0.25rem;
        }

        .stat-badge-info p {
            font-size: 1.25rem;
            font-weight: 800;
            color: var(--text-primary);
        }

        /* Table Design */
        .card-table {
            background: var(--bg-card);
            border-radius: var(--radius-xl);
            border: 1px solid var(--border-color);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
        }

        .card-table-header {
            padding: 1.5rem 2rem;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #fafafa;
        }

        .search-box {
            position: relative;
            max-width: 350px;
            width: 100%;
        }

        .search-box i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
            font-size: 1.1rem;
        }

        .search-box input {
            width: 100%;
            padding: 0.75rem 1rem 0.75rem 2.75rem;
            border-radius: var(--radius-md);
            border: 1px solid var(--border-color);
            background: white;
            font-size: 0.9rem;
            transition: all 0.2s;
        }

        .search-box input:focus {
            border-color: var(--brand-primary);
            box-shadow: 0 0 0 4px rgba(251, 176, 52, 0.1);
            outline: none;
        }

        .user-table {
            width: 100%;
            border-collapse: collapse;
        }

        .user-table th {
            text-align: left;
            padding: 1rem 2rem;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-muted);
            border-bottom: 1px solid var(--border-color);
            font-weight: 700;
        }

        .user-table td {
            padding: 1.25rem 2rem;
            border-bottom: 1px solid var(--border-color);
            vertical-align: middle;
        }

        .user-table tr:last-child td {
            border-bottom: none;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .user-avatar {
            width: 44px;
            height: 44px;
            border-radius: 14px;
            object-fit: cover;
            border: 2px solid var(--border-color);
        }

        .user-name {
            font-weight: 700;
            color: var(--text-primary);
            font-size: 0.95rem;
            display: block;
        }

        .user-email {
            font-size: 0.8rem;
            color: var(--text-secondary);
        }

        .role-pill {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 800;
            text-transform: uppercase;
            display: inline-block;
        }

        .role-admin { background: #fee2e2; color: #ef4444; }
        .role-user { background: #f1f5f9; color: #475569; }

        .status-dot {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .status-dot::before {
            content: '';
            width: 8px;
            height: 8px;
            border-radius: 50%;
        }

        .status-active { color: #10b981; }
        .status-active::before { background: #10b981; box-shadow: 0 0 8px #10b981; }
        .status-inactive { color: #94a3b8; }
        .status-inactive::before { background: #94a3b8; }

        .actions {
            display: flex;
            justify-content: flex-end;
            gap: 0.5rem;
        }

        .btn-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f8fafc;
            border: 1px solid var(--border-color);
            color: var(--text-secondary);
            transition: all 0.2s;
            cursor: pointer;
        }

        .btn-icon:hover {
            background: white;
            color: var(--brand-primary);
            border-color: var(--brand-primary);
            transform: translateY(-2px);
            box-shadow: var(--shadow-sm);
        }

        .btn-icon.delete:hover {
            color: var(--danger-red);
            border-color: var(--danger-red);
            background: #fef2f2;
        }

        /* Modal Overlay - Improved contrast */
        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.4);
            backdrop-filter: blur(8px);
            z-index: 1000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }

        .modal-overlay.active { display: flex; }

        .modal-card {
            background: var(--bg-card);
            width: 100%;
            max-width: 500px;
            border-radius: var(--radius-xl);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            border: 1px solid var(--border-color);
            overflow: hidden;
            animation: modalIn 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        @keyframes modalIn {
            from { opacity: 0; transform: scale(0.95) translateY(10px); }
            to { opacity: 1; transform: scale(1) translateY(0); }
        }

        .modal-header {
            padding: 2rem;
            border-bottom: 1px solid var(--border-color);
            background: #fafafa;
        }

        .modal-header h2 {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--text-primary);
            letter-spacing: -0.02em;
        }

        .modal-body {
            padding: 2rem;
        }

        .modal-footer {
            padding: 1.5rem 2rem;
            background: #fafafa;
            border-top: 1px solid var(--border-color);
            display: flex;
            justify-content: flex-end;
            gap: 1rem;
        }

        /* Form Controls - High Contrast */
        .form-group label {
            display: block;
            font-size: 0.85rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 0.625rem;
        }

        .form-input {
            width: 100%;
            padding: 0.875rem 1rem;
            border-radius: var(--radius-md);
            border: 1px solid var(--border-color);
            background: white;
            color: var(--text-primary);
            font-size: 0.95rem;
            transition: all 0.2s;
        }

        .form-input:focus {
            border-color: var(--brand-primary);
            box-shadow: 0 0 0 4px rgba(251, 176, 52, 0.1);
            outline: none;
        }

        .form-select {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%2364748b'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 1rem center;
            background-size: 1rem;
        }

        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 2rem;
            padding: 1rem;
            background: #f8fafc;
            border-radius: var(--radius-md);
            border: 1px solid var(--border-color);
        }

        .checkbox-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--text-secondary);
            cursor: pointer;
        }

        .checkbox-item input {
            width: 18px;
            height: 18px;
            accent-color: var(--brand-primary);
        }

        /* Alert styling */
        .dashboard-alert {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem 1.5rem;
            border-radius: var(--radius-lg);
            margin-bottom: 2rem;
            font-weight: 600;
            border: 1px solid;
        }

        .alert-success { background: #f0fdf4; border-color: #bbf7d0; color: #166534; }
        .alert-error { background: #fef2f2; border-color: #fecaca; color: #991b1b; }

        /* Pagination */
        .pagination-container {
            padding: 1.5rem 2rem;
            border-top: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .pagination-info {
            font-size: 0.85rem;
            color: var(--text-secondary);
        }

        .pagination-nav {
            display: flex;
            gap: 0.5rem;
        }

        .page-link {
            min-width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            font-size: 0.85rem;
            font-weight: 700;
            background: #f8fafc;
            border: 1px solid var(--border-color);
            color: var(--text-secondary);
            transition: all 0.2s;
        }

        .page-link:hover {
            border-color: var(--brand-primary);
            color: var(--brand-primary);
            background: white;
        }

        .page-link.active {
            background: var(--brand-primary);
            color: white;
            border-color: var(--brand-primary);
            box-shadow: 0 4px 12px rgba(251, 176, 52, 0.2);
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
                    <div>
                        <h1>User Management</h1>
                        <p>Control platform access and manage customer profiles.</p>
                    </div>
                    <button class="btn btn-primary" onclick="openCreateModal()">
                        <i class='bx bx-plus'></i> Add Operator
                    </button>
                </div>

                <?php if ($message): ?>
                    <div class="dashboard-alert alert-<?= $messageType ?>">
                        <i class='bx <?= $messageType === 'success' ? 'bx-check-circle' : 'bx-error-circle' ?>' style="font-size: 1.5rem;"></i>
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>

                <div class="users-stats">
                    <div class="stat-badge">
                        <i class='bx bx-group'></i>
                        <div class="stat-badge-info">
                            <h4>Total Users</h4>
                            <p><?= number_format($totalUsers) ?></p>
                        </div>
                    </div>
                    <div class="stat-badge">
                        <i class='bx bx-shield-quarter'></i>
                        <div class="stat-badge-info">
                            <h4>Administrators</h4>
                            <p><?= number_format($pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn()) ?></p>
                        </div>
                    </div>
                    <div class="stat-badge">
                        <i class='bx bx-user-check'></i>
                        <div class="stat-badge-info">
                            <h4>Active Access</h4>
                            <p><?= number_format($pdo->query("SELECT COUNT(*) FROM users WHERE is_active = 1")->fetchColumn()) ?></p>
                        </div>
                    </div>
                </div>

                <div class="card-table">
                    <div class="card-table-header">
                        <form method="GET" class="search-box">
                            <i class='bx bx-search'></i>
                            <input type="text" name="search" placeholder="Search by name or email..." value="<?= htmlspecialchars($searchTerm) ?>">
                        </form>
                    </div>

                    <div class="table-responsive">
                        <table class="user-table">
                            <thead>
                                <tr>
                                    <th>Operator Identity</th>
                                    <th>Access Role</th>
                                    <th>Security Status</th>
                                    <th>Member Since</th>
                                    <th style="text-align: right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($users)): ?>
                                    <tr>
                                        <td colspan="5" style="text-align: center; padding: 4rem; color: var(--text-muted);">
                                            No users found matching your criteria.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                                <?php foreach ($users as $user): ?>
                                    <tr>
                                        <td>
                                            <div class="user-info">
                                                <img src="<?= $user['avatar_url'] ?: 'https://ui-avatars.com/api/?name=' . urlencode($user['full_name']) . '&background=f1f5f9&color=64748b&bold=true' ?>" class="user-avatar">
                                                <div>
                                                    <span class="user-name"><?= htmlspecialchars($user['full_name']) ?></span>
                                                    <span class="user-email"><?= htmlspecialchars($user['email']) ?></span>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="role-pill role-<?= $user['role'] ?>">
                                                <?= ucfirst($user['role'] ?: 'user') ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-dot <?= $user['is_active'] ? 'status-active' : 'status-inactive' ?>">
                                                <?= $user['is_active'] ? 'Authorized' : 'Locked' ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div style="font-size: 0.85rem; color: var(--text-secondary);">
                                                <?= date('M d, Y', strtotime($user['created_at'])) ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="actions">
                                                <button class="btn-icon" onclick='openEditModal(<?= json_encode($user) ?>)'>
                                                    <i class='bx bx-edit-alt'></i>
                                                </button>
                                                <button class="btn-icon delete" onclick="deleteUser('<?= $user['id'] ?>', '<?= addslashes($user['full_name']) ?>')">
                                                    <i class='bx bx-trash'></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($totalPages > 1): ?>
                        <div class="pagination-container">
                            <div class="pagination-info">
                                Showing <b><?= count($users) ?></b> of <b><?= $totalUsers ?></b> records
                            </div>
                            <div class="pagination-nav">
                                <?php if ($currentPage > 1): ?>
                                    <a href="?page=<?= $currentPage - 1 ?>&search=<?= urlencode($searchTerm) ?>" class="page-link">
                                        <i class='bx bx-chevron-left'></i>
                                    </a>
                                <?php endif; ?>

                                <?php foreach (getPageRange($currentPage, $totalPages) as $page): ?>
                                    <?php if ($page === '...'): ?>
                                        <span class="page-link" style="border: none; background: transparent;">...</span>
                                    <?php else: ?>
                                        <a href="?page=<?= $page ?>&search=<?= urlencode($searchTerm) ?>" class="page-link <?= $page == $currentPage ? 'active' : '' ?>">
                                            <?= $page ?>
                                        </a>
                                    <?php endif; ?>
                                <?php endforeach; ?>

                                <?php if ($currentPage < $totalPages): ?>
                                    <a href="?page=<?= $currentPage + 1 ?>&search=<?= urlencode($searchTerm) ?>" class="page-link">
                                        <i class='bx bx-chevron-right'></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <!-- User Modal Overlay -->
    <div id="userModal" class="modal-overlay">
        <div class="modal-card">
            <div class="modal-header">
                <h2 id="modalTitle">Initialize Operator</h2>
            </div>
            <form id="userForm" method="POST">
                <?php CsrfService::insertField(); ?>
                <input type="hidden" name="action" id="formAction" value="create">
                <input type="hidden" name="user_id" id="userId">
                
                <div class="modal-body">
                    <div class="form-group">
                        <label>Full Legal Name</label>
                        <input type="text" name="full_name" id="full_name" required class="form-input" placeholder="e.g. Alex Johnson">
                    </div>

                    <div class="form-group">
                        <label>Corporate Email Address</label>
                        <input type="email" name="email" id="email" required class="form-input" placeholder="alex@studio.com">
                    </div>

                    <div class="form-group">
                        <label id="passLabel">Security Credentials</label>
                        <input type="password" name="password" id="password" class="form-input" placeholder="••••••••">
                        <small id="passHint" style="display: none; color: var(--text-muted); margin-top: 0.5rem; font-size: 0.75rem;">Leave empty to maintain existing security key</small>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Internal Access Level</label>
                            <select name="role" id="role" class="form-input form-select">
                                <option value="user">Platform User</option>
                                <option value="admin">System Admin</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label>System Authorization Flags</label>
                        <div class="checkbox-group">
                            <label class="checkbox-item">
                                <input type="checkbox" name="is_active" id="is_active" checked> Authorized
                            </label>
                            <label class="checkbox-item">
                                <input type="checkbox" name="is_verified" id="is_verified" checked> Identity Verified
                            </label>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn" style="background: transparent; color: var(--text-secondary);" onclick="closeModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Process Operator</button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
        const modal = document.getElementById('userModal');
        const form = document.getElementById('userForm');

        function openCreateModal() {
            document.getElementById('modalTitle').textContent = 'Initialize Operator';
            document.getElementById('formAction').value = 'create';
            form.reset();
            document.getElementById('userId').value = '';
            document.getElementById('password').required = true;
            document.getElementById('passLabel').textContent = 'Initial Security Key';
            document.getElementById('passHint').style.display = 'none';
            modal.classList.add('active');
        }

        function openEditModal(user) {
            document.getElementById('modalTitle').textContent = 'Modify Operator Access';
            document.getElementById('formAction').value = 'update';
            document.getElementById('userId').value = user.id;
            document.getElementById('full_name').value = user.full_name;
            document.getElementById('email').value = user.email;
            document.getElementById('role').value = user.role;
            document.getElementById('is_active').checked = user.is_active == 1;
            document.getElementById('is_verified').checked = user.is_verified == 1;
            
            document.getElementById('password').required = false;
            document.getElementById('passLabel').textContent = 'Rotate Security Key';
            document.getElementById('passHint').style.display = 'block';
            
            modal.classList.add('active');
        }

        function closeModal() {
            modal.classList.remove('active');
        }

        function deleteUser(id, name) {
            if (confirm(`CRITICAL: Are you sure you want to permanently revoke access for "${name}"?`)) {
                const f = document.createElement('form');
                f.method = 'POST';
                f.innerHTML = `
                    <input type="hidden" name="csrf_token" value="<?= CsrfService::getToken() ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="user_id" value="${id}">
                `;
                document.body.appendChild(f);
                f.submit();
            }
        }

        window.onclick = (e) => { if (e.target === modal) closeModal(); }
    </script>
</body>
</html>
