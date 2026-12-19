<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../../api/config.php';

$error = '';
$success = '';

// Fetch existing microphone products for selection
$existingMicsStmt = $pdo->query("
    SELECT p.id, p.name, p.slug, p.price_usd as price, p.image_url as thumbnail, p.mic_test_active, p.buy_url
    FROM products p
    JOIN product_categories pc ON p.id = pc.product_id
    JOIN categories c ON c.id = pc.category_id
    WHERE c.slug = 'microphones'
    ORDER BY p.name ASC
");
$allMicProducts = $existingMicsStmt->fetchAll(PDO::FETCH_ASSOC);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!CsrfService::validate($_POST['csrf_token'] ?? '')) {
        $error = "Security validation failed. Please refresh and try again.";
    } else {
        $mode = $_POST['creation_mode'] ?? 'existing';
        $productId = null;
        $micSlug = '';
        $buyUrl = trim($_POST['buy_url'] ?? '');

        try {
            if ($mode === 'existing') {
                $productId = $_POST['existing_product_id'] ?? '';
                if (empty($productId)) {
                    throw new Exception("Please select a microphone product from the list.");
                }

                // Verify product exists
                $stmtCheck = $pdo->prepare("SELECT id, slug, name FROM products WHERE id = ? LIMIT 1");
                $stmtCheck->execute([$productId]);
                $prod = $stmtCheck->fetch(PDO::FETCH_ASSOC);
                if (!$prod) {
                    throw new Exception("Selected product does not exist.");
                }
                $micSlug = $prod['slug'];

                // Update product to activate mic test and save buy_url
                $updateStmt = $pdo->prepare("UPDATE products SET mic_test_active = 1, buy_url = ? WHERE id = ?");
                $updateStmt->execute([$buyUrl !== '' ? $buyUrl : null, $productId]);

            } else {
                // Create brand new product in products table
                $name = trim($_POST['new_mic_name'] ?? '');
                if (empty($name)) {
                    throw new Exception("Microphone name is required.");
                }

                $priceUsd = (float)($_POST['new_mic_price_usd'] ?? 0);
                $priceTzs = (float)($_POST['new_mic_price_tzs'] ?? ($priceUsd * (float)EXCHANGE_RATE));
                $description = trim($_POST['new_mic_description'] ?? '');

                // Generate slug
                $slug = trim(preg_replace('/-+/', '-', strtolower(preg_replace('/[^A-Za-z0-9-]+/', '-', $name))), '-');
                $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM products WHERE slug = ?");
                $stmtCheck->execute([$slug]);
                if ($stmtCheck->fetchColumn() > 0) {
                    $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
                }
                $micSlug = $slug;

                // Handle Image Upload
                $imageUrl = trim($_POST['new_mic_image_url'] ?? '');
                if (isset($_FILES['new_mic_image_file']) && $_FILES['new_mic_image_file']['error'] === UPLOAD_ERR_OK) {
                    $imgDir = __DIR__ . '/../../uploads/products/';
                    if (!is_dir($imgDir)) @mkdir($imgDir, 0755, true);
                    $imgExt = strtolower(pathinfo($_FILES['new_mic_image_file']['name'], PATHINFO_EXTENSION));
                    $imgFilename = 'mic_' . time() . '_' . rand(1000, 9999) . '.' . $imgExt;
                    if (move_uploaded_file($_FILES['new_mic_image_file']['tmp_name'], $imgDir . $imgFilename)) {
                        $imageUrl = '/uploads/products/' . $imgFilename;
                    }
                }

                $productId = 'p' . str_pad((string)rand(1, 9999999), 7, '0', STR_PAD_LEFT);

                // Insert into products
                $insertStmt = $pdo->prepare("
                    INSERT INTO products (
                        id, name, slug, category_id, price_usd, price_tzs,
                        description, full_description, image_url, buy_url,
                        is_active, mic_test_active
                    ) VALUES (
                        ?, ?, ?, 'microphones', ?, ?,
                        ?, ?, ?, ?,
                        1, 1
                    )
                ");
                $insertStmt->execute([
                    $productId, $name, $slug, $priceUsd, $priceTzs,
                    $description ?: $name, $description, $imageUrl, $buyUrl !== '' ? $buyUrl : null
                ]);

                // Ensure category relationship in product_categories
                $pcStmt = $pdo->prepare("INSERT IGNORE INTO product_categories (product_id, category_id) VALUES (?, 'microphones')");
                $pcStmt->execute([$productId]);
            }

            // Handle audio test upload if provided
            if (!empty($_POST['new_test_type_select']) && (isset($_FILES['new_audio_file']) || !empty($_POST['new_audio_url']))) {
                $testType = $_POST['new_test_type_select'] === 'Custom' ? ($_POST['new_test_type_custom'] ?? 'Custom') : $_POST['new_test_type_select'];
                $audioPath = $_POST['new_audio_url'] ?? '';

                if (isset($_FILES['new_audio_file']) && $_FILES['new_audio_file']['error'] === UPLOAD_ERR_OK) {
                    $audioDir = __DIR__ . '/../../uploads/mic-tests/audio/';
                    if (!is_dir($audioDir)) @mkdir($audioDir, 0755, true);
                    $ext = strtolower(pathinfo($_FILES['new_audio_file']['name'], PATHINFO_EXTENSION));
                    $filename = $micSlug . '-' . $testType . '-' . time() . '.' . $ext;
                    $targetPath = $audioDir . $filename;
                    if (move_uploaded_file($_FILES['new_audio_file']['tmp_name'], $targetPath)) {
                        $audioPath = '/uploads/mic-tests/audio/' . $filename;
                    }
                }

                if (!empty($audioPath)) {
                    $pdo->prepare("INSERT INTO mic_audio_tests (mic_id, test_type, audio_file) VALUES (?, ?, ?)")->execute([$productId, $testType, $audioPath]);
                }
            }

            header("Location: edit.php?id=$productId&saved=1");
            exit;

        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add New Mic Test | Lab Admin</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <?php include '../includes/theme_script.php'; ?>
    <style>
        :root {
            --accent-orange: #F59E0B;
            --accent-purple: #A855F7;
            --dark-bg: #0A0A0F;
            --card-bg: #16161D;
            --input-bg: #050507;
            --glass-border: rgba(255, 255, 255, 0.08);
        }

        body { font-family: 'Outfit', sans-serif; background: var(--dark-bg); color: #fff; overflow-x: hidden; }

        .dashboard-container { display: flex; min-height: 100vh; }
        .main-content { flex: 1; min-width: 0; }
        .content-wrapper { padding: 1.5rem; max-width: 1000px; margin: 0 auto; }

        .edit-card {
            background: var(--card-bg); border-radius: 1.5rem; border: 1px solid var(--glass-border);
            padding: 1.5rem; margin-bottom: 1.5rem; position: relative;
        }
        @media (min-width: 768px) { .edit-card { padding: 2.5rem; } }

        .section-title {
            font-size: 0.75rem; font-weight: 900; color: #64748b; margin-bottom: 1.5rem;
            text-transform: uppercase; letter-spacing: 0.2em; display: flex; align-items: center; gap: 0.75rem;
        }
        .section-title::after { content: ''; flex: 1; height: 1px; background: var(--glass-border); }

        .form-row { display: grid; grid-template-columns: 1fr; gap: 1rem; margin-bottom: 1.5rem; }
        @media (min-width: 640px) { .form-row { grid-template-columns: repeat(2, 1fr); } }

        .form-group label { display: block; font-size: 0.65rem; font-weight: 800; color: #94a3b8; margin-bottom: 0.5rem; text-transform: uppercase; letter-spacing: 0.1em; }
        
        .input-field {
            width: 100%; padding: 0.85rem 1.25rem; border-radius: 1rem;
            background: var(--input-bg); border: 1px solid var(--glass-border);
            color: #fff; font-size: 0.9rem; font-weight: 600; transition: all 0.3s;
        }
        .input-field:focus { outline: none; border-color: var(--accent-orange); box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.1); }
        
        .btn-sync {
            background: var(--accent-orange); color: #000; padding: 1rem 2rem; border-radius: 1rem;
            font-weight: 900; text-transform: uppercase; letter-spacing: 0.05em; transition: all 0.3s;
            border: none; display: inline-flex; align-items: center; gap: 0.5rem; cursor: pointer; width: 100%; justify-content: center;
        }
        .btn-sync:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(245, 158, 11, 0.3); }

        .mode-selector {
            display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 2rem;
        }
        .mode-btn {
            background: var(--input-bg); border: 1px solid var(--glass-border); border-radius: 1rem;
            padding: 1.25rem; text-align: center; cursor: pointer; transition: all 0.3s;
        }
        .mode-btn.active {
            border-color: var(--accent-orange); background: rgba(245, 158, 11, 0.08); box-shadow: 0 0 0 2px rgba(245, 158, 11, 0.2);
        }

        .file-upload-wrapper {
            position: relative; overflow: hidden; display: inline-block; width: 100%;
        }
        .file-upload-input {
            position: absolute; top: 0; right: 0; margin: 0; padding: 0; font-size: 20px;
            cursor: pointer; opacity: 0; filter: alpha(opacity=0); height: 100%; width: 100%;
        }
        .file-upload-btn {
            background: var(--input-bg); border: 1px dashed var(--accent-orange);
            color: var(--accent-orange); padding: 1.25rem; border-radius: 1rem; text-align: center;
            transition: all 0.3s; font-weight: 700; font-size: 0.85rem;
            display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.4rem;
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <?php include '../includes/sidebar.php'; ?>
        
        <main class="main-content">
            <?php include '../includes/topbar.php'; ?>
            
            <div class="content-wrapper">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <a href="index.php" class="text-slate-400 hover:text-white transition-colors text-sm font-bold flex items-center gap-2 uppercase tracking-widest mb-2" style="text-decoration:none;">
                            <i class='bx bx-arrow-back'></i> Back to Inventory
                        </a>
                        <h1 class="text-3xl font-black text-white uppercase tracking-tight">Add New Mic Test</h1>
                        <p class="text-slate-500 font-bold text-xs uppercase tracking-widest mt-1">Configure benchmarks & link directly to Buy Now target</p>
                    </div>
                </div>

                <?php if (!empty($error)): ?>
                <div class="alert alert-danger" style="background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.2); color: #f87171; border-radius: 1rem; padding: 1rem; margin-bottom: 1.5rem; font-weight: 700; display: flex; align-items: center; gap: 0.5rem;">
                    <i class='bx bx-error-circle text-xl'></i> <?= htmlspecialchars($error) ?>
                </div>
                <?php endif; ?>

                <form action="" method="POST" enctype="multipart/form-data">
                    <?php CsrfService::insertField(); ?>
                    <input type="hidden" name="creation_mode" id="creation_mode" value="existing">

                    <div class="edit-card">
                        <div class="section-title">Step 1: Choose Microphone</div>
                        
                        <div class="mode-selector">
                            <div class="mode-btn active" id="btn-mode-existing" onclick="setMode('existing')">
                                <i class='bx bx-list-ul text-2xl text-[#F59E0B] mb-2 block'></i>
                                <div class="font-bold text-sm text-white">Select Existing Product</div>
                                <div class="text-xs text-slate-500 mt-1">Choose a mic already in catalog</div>
                            </div>
                            <div class="mode-btn" id="btn-mode-new" onclick="setMode('new')">
                                <i class='bx bx-plus-circle text-2xl text-slate-400 mb-2 block' id="icon-mode-new"></i>
                                <div class="font-bold text-sm text-white">Create New Mic Product</div>
                                <div class="text-xs text-slate-500 mt-1">Add a new microphone item</div>
                            </div>
                        </div>

                        <!-- Existing Product Selection -->
                        <div id="section-existing">
                            <div class="form-group mb-4">
                                <label>Microphone Product from Store</label>
                                <select name="existing_product_id" id="existing_product_id" class="input-field" onchange="onExistingSelected(this)">
                                    <option value="">-- Choose Microphone --</option>
                                    <?php foreach ($allMicProducts as $p): ?>
                                    <option value="<?= $p['id'] ?>" data-slug="<?= htmlspecialchars($p['slug']) ?>" data-buyurl="<?= htmlspecialchars($p['buy_url'] ?? '') ?>">
                                        <?= htmlspecialchars($p['name']) ?> (<?= $p['slug'] ?>) <?= $p['mic_test_active'] ? '✓ In Lab' : '' ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <!-- New Product Fields -->
                        <div id="section-new" style="display: none;">
                            <div class="form-row">
                                <div class="form-group">
                                    <label>Microphone Name</label>
                                    <input type="text" name="new_mic_name" id="new_mic_name" class="input-field" placeholder="e.g. Neumann TLM 103 Clone">
                                </div>
                                <div class="form-group">
                                    <label>Price (USD)</label>
                                    <input type="number" step="0.01" name="new_mic_price_usd" class="input-field" placeholder="129.00">
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Microphone Image</label>
                                    <div class="file-upload-wrapper">
                                        <input type="file" name="new_mic_image_file" accept="image/*" class="file-upload-input" onchange="updateImageFileName(this)">
                                        <div class="file-upload-btn" id="img-upload-btn-text">
                                            <i class='bx bx-image text-xl'></i> Choose Product Image
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label>OR Image URL</label>
                                    <input type="url" name="new_mic_image_url" class="input-field" placeholder="https://example.com/mic.png">
                                </div>
                            </div>

                            <div class="form-group mb-4">
                                <label>Short Description</label>
                                <textarea name="new_mic_description" rows="2" class="input-field" placeholder="Short description of the microphone..."></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- AUDIO BENCHMARKS SECTION -->
                    <div class="edit-card">
                        <div class="section-title">Step 2: Initial Audio Benchmark (Optional)</div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label>Test Type</label>
                                <select name="new_test_type_select" class="input-field" onchange="if(this.value==='Custom') document.getElementById('custom_type_input').style.display='block'; else document.getElementById('custom_type_input').style.display='none';">
                                    <option value="">-- Select Test Type (Optional) --</option>
                                    <option value="Male Vocals">Male Vocals</option>
                                    <option value="Female Vocals">Female Vocals</option>
                                    <option value="Acoustic Guitar">Acoustic Guitar</option>
                                    <option value="Electric Guitar">Electric Guitar</option>
                                    <option value="Drums">Drums</option>
                                    <option value="Piano">Piano</option>
                                    <option value="Bass">Bass</option>
                                    <option value="Speech">Speech / Podcast</option>
                                    <option value="Custom">Other (Custom)</option>
                                </select>
                                <input type="text" id="custom_type_input" name="new_test_type_custom" class="input-field" style="display:none; margin-top: 0.5rem;" placeholder="Type custom test name...">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label>Upload .WAV / .MP3 File</label>
                                <div class="file-upload-wrapper">
                                    <input type="file" name="new_audio_file" accept=".wav,.mp3" class="file-upload-input" onchange="updateAudioFileName(this)">
                                    <div class="file-upload-btn" id="audio-upload-btn-text">
                                        <i class='bx bx-cloud-upload text-xl'></i> Choose Audio File
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label>OR Set Audio URL</label>
                                <input type="url" name="new_audio_url" class="input-field" placeholder="https://example.com/audio.wav">
                            </div>
                        </div>

                        <!-- BUY NOW TARGET LINK PLACED AFTER 'OR Set Audio URL' -->
                        <div class="form-group mb-4" style="margin-top: 1.5rem;">
                            <label><i class='bx bx-cart-add'></i> Buy Now Target Link (Product / External Store / WhatsApp)</label>
                            <input type="text" name="buy_url" id="buy_url" class="input-field" placeholder="e.g. /products/neumann-tlm-103-clone or https://example.com/product">
                            <small class="text-slate-500 font-medium text-xs mt-1 block">When a user likes the product on the mic test page and clicks "BUY NOW", they will go directly to this target link. If left blank, it automatically defaults to the product page.</small>
                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn-sync">
                                <i class='bx bx-plus-circle'></i> Save & Add to Mic Test Lab
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </main>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script>
        function setMode(mode) {
            document.getElementById('creation_mode').value = mode;
            if (mode === 'existing') {
                document.getElementById('btn-mode-existing').classList.add('active');
                document.getElementById('btn-mode-new').classList.remove('active');
                document.getElementById('section-existing').style.display = 'block';
                document.getElementById('section-new').style.display = 'none';
            } else {
                document.getElementById('btn-mode-new').classList.add('active');
                document.getElementById('btn-mode-existing').classList.remove('active');
                document.getElementById('section-new').style.display = 'block';
                document.getElementById('section-existing').style.display = 'none';
            }
        }

        function onExistingSelected(select) {
            const opt = select.options[select.selectedIndex];
            if (opt && opt.value) {
                const existingBuyUrl = opt.getAttribute('data-buyurl');
                const slug = opt.getAttribute('data-slug');
                const buyInput = document.getElementById('buy_url');
                if (existingBuyUrl) {
                    buyInput.value = existingBuyUrl;
                } else if (!buyInput.value) {
                    buyInput.placeholder = `/products/${slug}`;
                }
            }
        }

        function updateAudioFileName(input) {
            const btnText = document.getElementById('audio-upload-btn-text');
            if (input.files && input.files[0]) {
                btnText.innerHTML = `<i class='bx bx-check-circle text-xl'></i> ${input.files[0].name}`;
                btnText.style.borderColor = '#4ade80';
                btnText.style.color = '#4ade80';
            } else {
                btnText.innerHTML = `<i class='bx bx-cloud-upload text-xl'></i> Choose Audio File`;
                btnText.style.borderColor = 'var(--accent-orange)';
                btnText.style.color = 'var(--accent-orange)';
            }
        }

        function updateImageFileName(input) {
            const btnText = document.getElementById('img-upload-btn-text');
            if (input.files && input.files[0]) {
                btnText.innerHTML = `<i class='bx bx-check-circle text-xl'></i> ${input.files[0].name}`;
                btnText.style.borderColor = '#4ade80';
                btnText.style.color = '#4ade80';
            } else {
                btnText.innerHTML = `<i class='bx bx-image text-xl'></i> Choose Product Image`;
                btnText.style.borderColor = 'var(--accent-orange)';
                btnText.style.color = 'var(--accent-orange)';
            }
        }
    </script>
</body>
</html>
