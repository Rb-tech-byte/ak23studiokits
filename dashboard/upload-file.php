<?php
require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/includes/auth.php';

header('Content-Type: application/json');

// Create uploads directory if it doesn't exist
$uploadDir = __DIR__ . '/../uploads/files/';
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    $file = $_FILES['file'];

    // Validate file
    $allowedExtensions = ['zip', 'rar', 'pdf', 'mp3', 'wav', 'mp4', 'txt', 'png', 'jpg', 'doc', 'docx'];
    $maxSize = 100 * 1024 * 1024; // 100MB for digital products

    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    if (!in_array($extension, $allowedExtensions)) {
        echo json_encode([
            'success' => false,
            'error' => 'Invalid file type. Allowed: ' . implode(', ', $allowedExtensions)
        ]);
        exit;
    }

    if ($file['size'] > $maxSize) {
        echo json_encode([
            'success' => false,
            'error' => 'File too large. Maximum size is 100MB.'
        ]);
        exit;
    }

    // Generate unique filename
    $filename = 'product_file_' . time() . '_' . uniqid() . '.' . $extension;
    $filepath = $uploadDir . $filename;

    // Move uploaded file
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        // Return URL relative to site root
        $fileUrl = '/uploads/files/' . $filename;

        echo json_encode([
            'success' => true,
            'url' => $fileUrl,
            'filename' => $filename,
            'original_name' => $file['name']
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Failed to upload file. Check permissions.'
        ]);
    }
} else {
    echo json_encode([
        'success' => false,
        'error' => 'No file uploaded.'
    ]);
}
