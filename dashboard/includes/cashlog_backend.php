<?php
/**
 * Cash Log Backend Logic
 * Handles approvals, creation, deletions, and exports for cash payments.
 */

// Handle POST actions (Approve, Delete, Create)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'approve') {
        $id = $_POST['id'] ?? '';
        $stmt = $pdo->prepare("UPDATE cash_payments SET status = 'approved' WHERE id = ?");
        if ($stmt->execute([$id])) {
            $success = "Payment approved successfully.";
        }
    }
    
    if ($action === 'delete') {
        $id = $_POST['id'] ?? '';
        $stmt = $pdo->prepare("DELETE FROM cash_payments WHERE id = ?");
        if ($stmt->execute([$id])) {
            $success = "Cash record deleted.";
        }
    }
    
    if ($action === 'create') {
        $userId = $_POST['user_id'] ?? '';
        $amount = $_POST['amount'] ?? 0;
        $currency = $_POST['currency'] ?? 'TZS';
        $notes = $_POST['admin_notes'] ?? '';
        
        $stmt = $pdo->prepare("INSERT INTO cash_payments (id, user_id, amount, currency, status, admin_notes, created_at) VALUES (UUID(), ?, ?, ?, 'pending', ?, NOW())");
        if ($stmt->execute([$userId, $amount, $currency, $notes])) {
            $success = "Manual payment recorded.";
        } else {
            $error = "Failed to record payment.";
        }
    }
}

// Handle CSV Export
if (isset($_GET['action']) && $_GET['action'] === 'export_csv_cash') {
    // Clear any previous buffer/output to ensure a clean CSV download
    if (ob_get_level()) ob_end_clean();

    $status = $_GET['status'] ?? 'all';
    $search = $_GET['search'] ?? '';
    
    $where = "WHERE 1=1";
    $params = [];
    if ($status !== 'all') { $where .= " AND cp.status = ?"; $params[] = $status; }
    if ($search) {
        $where .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR o.order_number LIKE ?)";
        $st = "%$search%"; $params[] = $st; $params[] = $st; $params[] = $st;
    }
    
    $stmt = $pdo->prepare("
        SELECT cp.amount, cp.currency, cp.status, cp.created_at, u.full_name, u.email, o.order_number
        FROM cash_payments cp
        JOIN users u ON cp.user_id = u.id
        LEFT JOIN orders o ON cp.order_id = o.id
        $where ORDER BY cp.created_at DESC
    ");
    $stmt->execute($params);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="cash_log_'.date('Y-m-d').'.csv"');
    
    $out = fopen('php://output', 'w');
    // Add UTF-8 BOM for Excel compatibility
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    
    fputcsv($out, ['Date', 'Customer', 'Email', 'Order #', 'Amount', 'Currency', 'Status']);
    if ($data) {
        foreach ($data as $row) {
            fputcsv($out, [
                $row['created_at'],
                $row['full_name'],
                $row['email'],
                $row['order_number'] ?: 'N/A',
                $row['amount'],
                $row['currency'],
                ucfirst($row['status'])
            ]);
        }
    }
    fclose($out);
    exit;
}
