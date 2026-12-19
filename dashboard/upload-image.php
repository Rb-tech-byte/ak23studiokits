<?php
require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/includes/auth.php';

header('Content-Type: application/json');

// Create uploads directory if it doesn't exist
$uploadDir = __DIR__ . '/../uploads/products/';
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['image'])) {
    $file = $_FILES['image'];

    // Validate file
    $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    $maxSize = 5 * 1024 * 1024; // 5MB

    if (!in_array($file['type'], $allowedTypes)) {
        echo json_encode([
            'success' => false,
            'error' => 'Invalid file type. Only JPG, PNG, GIF, and WebP are allowed.'
        ]);
        exit;
    }

    if ($file['size'] > $maxSize) {
        echo json_encode([
            'success' => false,
            'error' => 'File too large. Maximum size is 5MB.'
        ]);
        exit;
    }

    // Generate unique filename
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = 'product_' . time() . '_' . uniqid() . '.' . $extension;
    $filepath = $uploadDir . $filename;

    // Move uploaded file
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        // Return URL relative to site root
        $imageUrl = '/uploads/products/' . $filename;

        echo json_encode([
            'success' => true,
            'url' => $imageUrl,
            'filename' => $filename
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Failed to upload file.'
        ]);
    }
} else {
    echo json_encode([
        'success' => false,
        'error' => 'No file uploaded.'
    ]);
}
?>
