<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/config.php';

global $pdo;
$count = $pdo->query('SELECT COUNT(*) FROM bundles')->fetchColumn();
if ($count == 0) {
    $pdo->exec("
        INSERT INTO bundles (id, name, slug, description, long_description, image_url, original_price, original_price_tzs, bundle_price, bundle_price_tzs, discount_percentage, category, is_active, in_stock, created_at)
        VALUES (
            'bnd_studio_starter',
            'AK23 Complete Studio Starter Bundle',
            'ak23-complete-studio-starter-bundle',
            'Everything you need to record high fidelity sound at home.',
            'Includes professional condenser mic, audio interface, and monitoring headphones.',
            'https://www.audio-technica.com/media/catalog/product/cache/fa44b156868243d1a7761f4fbc851c75/a/t/at2020_01a_1.png',
            1104.74,
            2761850.00,
            799.00,
            1997500.00,
            28,
            'studio-hardware',
            1,
            1,
            NOW()
        )
    ");
    $pdo->exec("
        INSERT INTO bundle_products (bundle_id, product_id)
        VALUES 
            ('bnd_studio_starter', 'ee396555-0b5a-11f1-af77-d481d7d6f87f'),
            ('bnd_studio_starter', 'p0214173'),
            ('bnd_studio_starter', 'p0319057')
    ");
    echo 'Seeded demo bundle successfully' . PHP_EOL;
} else {
    echo 'Bundles already exist' . PHP_EOL;
}
