<?php
/**
 * AK23 Studio Kits - Server Permission Fixer Utility
 * 
 * Use this script if cPanel extraction failed with 'Permission denied' 
 * due to folders previously created with mode 0000.
 * 
 * Access via browser: https://ak23studiokits.com/fix_permissions.php
 * Once executed and permissions are fixed, delete this file!
 */

header('Content-Type: text/plain; charset=utf-8');

$baseDir = __DIR__;
$fixedDirs = 0;
$fixedFiles = 0;
$errors = [];

function fixPermissionsRecursively($dir, &$fixedDirs, &$fixedFiles, &$errors) {
    if (!@chmod($dir, 0755)) {
        $errors[] = "Failed to chmod dir 0755: " . $dir;
    } else {
        $fixedDirs++;
    }

    $items = @scandir($dir);
    if ($items === false) {
        $errors[] = "Failed to scan directory: " . $dir;
        return;
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $fullPath = $dir . DIRECTORY_SEPARATOR . $item;

        if (is_dir($fullPath)) {
            fixPermissionsRecursively($fullPath, $fixedDirs, $fixedFiles, $errors);
        } else {
            if (!@chmod($fullPath, 0644)) {
                $errors[] = "Failed to chmod file 0644: " . $fullPath;
            } else {
                $fixedFiles++;
            }
        }
    }
}

echo "========================================\n";
echo "AK23 Studio Kits - Permission Fixer\n";
echo "========================================\n";
echo "Scanning: {$baseDir}\n\n";

fixPermissionsRecursively($baseDir, $fixedDirs, $fixedFiles, $errors);

echo "Directories updated (0755): {$fixedDirs}\n";
echo "Files updated (0644): {$fixedFiles}\n";

if (!empty($errors)) {
    echo "\nEncountered " . count($errors) . " warnings/errors:\n";
    foreach (array_slice($errors, 0, 20) as $err) {
        echo " - {$err}\n";
    }
    if (count($errors) > 20) {
        echo " ... and " . (count($errors) - 20) . " more.\n";
    }
} else {
    echo "\nAll permissions reset to standard POSIX (0755 dirs, 0644 files) successfully!\n";
}

echo "\nDone. You may now safely extract your ZIP archive in cPanel File Manager.\n";
