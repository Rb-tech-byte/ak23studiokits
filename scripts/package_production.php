<?php
$zipPath = 'c:/wamp64/www/ak23studikit/ak23studiokits_production_deploy.zip';
if (file_exists($zipPath)) @unlink($zipPath);

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    die("Could not create ZIP archive at $zipPath\n");
}

$includes = [
    'api', 'assets', 'dashboard', 'database', 'dist', 'public', 'storage', 'uploads', 'vendor',
    '.htaccess', '.env.example', '.env.production', 'favicon.png', 'logo.png', 'index.php', 'index.html',
    'webhook_selcom.php', 'composer.json', 'package.json'
];

$baseDir = 'c:/wamp64/www/ak23studikit/';

foreach ($includes as $item) {
    $path = $baseDir . $item;
    if (is_file($path)) {
        $zip->addFile($path, $item);
    } elseif (is_dir($path)) {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($files as $file) {
            if (!$file->isDir()) {
                $filePath = $file->getRealPath();
                $relativePath = substr($filePath, strlen($baseDir));
                $relativePath = str_replace('\\', '/', $relativePath);
                $zip->addFile($filePath, $relativePath);
            }
        }
    }
}

$zip->close();
$sizeMB = round(filesize($zipPath) / (1024 * 1024), 2);
echo "SUCCESS! Production deployment package created: $zipPath ({$sizeMB} MB)\n";
