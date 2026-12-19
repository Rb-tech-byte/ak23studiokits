<?php
require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/../api/reviews/init.php';

// Get a few sample products
$products = $pdo->query('SELECT id, name, slug, price_tzs, price_usd, image_url FROM products LIMIT 5')->fetchAll(PDO::FETCH_ASSOC);
if (empty($products)) {
    exit("No products found\n");
}

$p1 = $products[0]['id'];
$p2 = $products[1]['id'] ?? $p1;
$p3 = $products[2]['id'] ?? $p1;

$sampleReviews = [
    [
        'product_id' => $p1,
        'customer_name' => 'Alessandro Uberti',
        'country_code' => 'IT',
        'country_name' => 'Italy',
        'variation' => 'Color: Silver',
        'message' => "Hello I have been a drummer and music producer for about 20 years. I had gear that I bought in 2001 in the Cagliari area. I purchased this studio unit of the highest quality from AK23, fast shipping, very well packaged, and support is very kind, professional, and attentive. The double pedal / studio unit has an extraordinary quality, is well finished, has an excellent response, does not squeak, and moves smoothly. balanced, extremely precise... THE BEST BY FAR. Better than many $1200 pedals! Great purchase, I hope it lasts a long time...",
        'rating' => 5,
        'tags' => json_encode(['Excellent service', 'Great supplier', 'Beautiful packaging', 'Fast shipping']),
        'helpful_count' => 18,
        'supplier_reply' => "Thank you very much for your positive feedback on our product quality. We're grateful for the opportunity to work with you, and we look forward to continuing to provide you with reliable products and service in the future.",
        'supplier_reply_at' => '2026-05-13 10:24:00',
        'media' => json_encode([
            ['type' => 'image', 'url' => 'https://images.unsplash.com/photo-1511671782779-c97d3d27a1d4?w=900&auto=format&fit=crop&q=80', 'thumbnail' => 'https://images.unsplash.com/photo-1511671782779-c97d3d27a1d4?w=400&auto=format&fit=crop&q=80'],
            ['type' => 'image', 'url' => 'https://images.unsplash.com/photo-1598488035139-bdbb2231ce04?w=900&auto=format&fit=crop&q=80', 'thumbnail' => 'https://images.unsplash.com/photo-1598488035139-bdbb2231ce04?w=400&auto=format&fit=crop&q=80'],
            ['type' => 'image', 'url' => 'https://images.unsplash.com/photo-1514525253161-7a46d19cd819?w=900&auto=format&fit=crop&q=80', 'thumbnail' => 'https://images.unsplash.com/photo-1514525253161-7a46d19cd819?w=400&auto=format&fit=crop&q=80']
        ]),
        'product_photo' => 'https://images.unsplash.com/photo-1511671782779-c97d3d27a1d4?w=900&auto=format&fit=crop&q=80',
        'created_at' => '2026-05-12 14:32:00'
    ],
    [
        'product_id' => $p2,
        'customer_name' => 'Oumar Traore',
        'country_code' => 'ML',
        'country_name' => 'Mali',
        'variation' => 'Color: Black',
        'message' => "the device works well, apart from the tuning option that is not functional in older DAW versions, all the rest works great. the battery lasts as long as 5 hours of play. it is a great product with clean sound and super responsive controls.",
        'rating' => 5,
        'tags' => json_encode(['Good order', 'Fast shipping', 'Crystal clear sound']),
        'helpful_count' => 9,
        'supplier_reply' => "Dear Oumar, thank you for your review! For DAW integration, please make sure to grab the latest firmware preset pack from our library. We are always here to assist!",
        'supplier_reply_at' => '2026-07-08 09:15:00',
        'media' => json_encode([
            ['type' => 'image', 'url' => 'https://images.unsplash.com/photo-1520523839898-5071282543e2?w=900&auto=format&fit=crop&q=80', 'thumbnail' => 'https://images.unsplash.com/photo-1520523839898-5071282543e2?w=400&auto=format&fit=crop&q=80'],
            ['type' => 'image', 'url' => 'https://images.unsplash.com/photo-1508700115892-45ecd05ae2ad?w=900&auto=format&fit=crop&q=80', 'thumbnail' => 'https://images.unsplash.com/photo-1508700115892-45ecd05ae2ad?w=400&auto=format&fit=crop&q=80']
        ]),
        'product_photo' => 'https://images.unsplash.com/photo-1520523839898-5071282543e2?w=900&auto=format&fit=crop&q=80',
        'created_at' => '2026-07-07 18:20:00'
    ],
    [
        'product_id' => $p3,
        'customer_name' => 'Jaspreet Ahluwalia',
        'country_code' => 'IN',
        'country_name' => 'India',
        'variation' => 'Color: Black',
        'message' => "The unit is in excellent brand new condition. No dents or scratch marks as expected for a brand new product. Extremely high build quality, works plug and play with Mac & Windows without any audio stutter.",
        'rating' => 5,
        'tags' => json_encode(['Excellent service', 'Beautiful packaging', 'Great supplier']),
        'helpful_count' => 14,
        'supplier_reply' => "Thanks a lot Jaspreet! We take immense pride in ensuring every studio gear arrives sealed in factory fresh condition.",
        'supplier_reply_at' => '2026-06-18 11:00:00',
        'media' => json_encode([
            ['type' => 'image', 'url' => 'https://images.unsplash.com/photo-1470225620780-dba8ba36b745?w=900&auto=format&fit=crop&q=80', 'thumbnail' => 'https://images.unsplash.com/photo-1470225620780-dba8ba36b745?w=400&auto=format&fit=crop&q=80']
        ]),
        'product_photo' => 'https://images.unsplash.com/photo-1470225620780-dba8ba36b745?w=900&auto=format&fit=crop&q=80',
        'created_at' => '2026-06-17 12:45:00'
    ],
    [
        'product_id' => $p1,
        'customer_name' => 'Juma Mwamburi',
        'country_code' => 'TZ',
        'country_name' => 'Tanzania',
        'variation' => 'Edition: Producer Suite',
        'message' => "Nimepokea mzigo wangu salama kabisa hapa Dar es Salaam ndani ya siku 1 tu. Kazi safi sana AK23, mic inarekodi sauti safi kabisa yenye kina bila noise yoyote. Highly recommended kwa studio zote za Bongo!",
        'rating' => 5,
        'tags' => json_encode(['Fast shipping', 'Great supplier', 'Crystal clear sound', 'Excellent service']),
        'helpful_count' => 22,
        'supplier_reply' => "Shukrani sana kaka Juma! Karibu tena wakati wowote kwa studio accessories zote.",
        'supplier_reply_at' => '2026-07-20 15:30:00',
        'media' => json_encode([
            ['type' => 'image', 'url' => 'https://images.unsplash.com/photo-1590602847861-f357a9332bbc?w=900&auto=format&fit=crop&q=80', 'thumbnail' => 'https://images.unsplash.com/photo-1590602847861-f357a9332bbc?w=400&auto=format&fit=crop&q=80'],
            ['type' => 'image', 'url' => 'https://images.unsplash.com/photo-1519683109079-d5f539e1542f?w=900&auto=format&fit=crop&q=80', 'thumbnail' => 'https://images.unsplash.com/photo-1519683109079-d5f539e1542f?w=400&auto=format&fit=crop&q=80']
        ]),
        'product_photo' => 'https://images.unsplash.com/photo-1590602847861-f357a9332bbc?w=900&auto=format&fit=crop&q=80',
        'created_at' => '2026-07-19 16:10:00'
    ]
];

foreach ($sampleReviews as $r) {
    $chk = $pdo->prepare('SELECT id FROM reviews WHERE customer_name = ?');
    $chk->execute([$r['customer_name']]);
    $existing = $chk->fetch();

    if (!$existing) {
        $ins = $pdo->prepare('
            INSERT INTO reviews (
                product_id, customer_name, country_code, country_name, variation, 
                message, rating, tags, helpful_count, supplier_reply, 
                supplier_reply_at, media, product_photo, verified_purchase, status, created_at
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, "approved", ?)
        ');
        $ins->execute([
            $r['product_id'],
            $r['customer_name'],
            $r['country_code'],
            $r['country_name'],
            $r['variation'],
            $r['message'],
            $r['rating'],
            $r['tags'],
            $r['helpful_count'],
            $r['supplier_reply'],
            $r['supplier_reply_at'],
            $r['media'],
            $r['product_photo'],
            $r['created_at']
        ]);
        echo "Inserted review for: {$r['customer_name']}\n";
    } else {
        $upd = $pdo->prepare('
            UPDATE reviews 
            SET product_id = ?, country_code = ?, country_name = ?, variation = ?, tags = ?, helpful_count = ?, supplier_reply = ?, supplier_reply_at = ?, media = ?, product_photo = ?
            WHERE id = ?
        ');
        $upd->execute([
            $r['product_id'],
            $r['country_code'],
            $r['country_name'],
            $r['variation'],
            $r['tags'],
            $r['helpful_count'],
            $r['supplier_reply'],
            $r['supplier_reply_at'],
            $r['media'],
            $r['product_photo'],
            $existing['id']
        ]);
        echo "Updated review for: {$r['customer_name']}\n";
    }
}
echo "Sample Alibaba reviews seeded successfully.\n";
