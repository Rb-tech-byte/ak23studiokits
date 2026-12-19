<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/config.php';

global $pdo;

$has = $pdo->query("SHOW COLUMNS FROM products LIKE 'stock_quantity'")->fetch();
if (!$has) {
    $pdo->exec("ALTER TABLE products ADD COLUMN stock_quantity INT NOT NULL DEFAULT 100 AFTER sales_count");
    echo "Added stock_quantity column to products table." . PHP_EOL;
} else {
    echo "stock_quantity column already exists." . PHP_EOL;
}
