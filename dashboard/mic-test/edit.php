<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../../api/config.php';

$id = isset($_GET['id']) ? $_GET['id'] : '';
if (!$id) {
    header('Location: index.php');
    exit;
}

$mic = null;
$audioTests = [];

$stmt = $pdo->prepare("SELECT id, name, slug, image_url as thumbnail, price_usd as price, buy_url FROM products WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$mic = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$mic) {
    header('Location: index.php');
    exit;
}

$audioStmt = $pdo->prepare("SELECT * FROM mic_audio_tests WHERE mic_id = ? ORDER BY test_type");
$audioStmt->execute([$id]);
$audioTests = $audioStmt->fetchAll(PDO::FETCH_ASSOC);

// Handle AJAX audio deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_audio' && isset($_POST['audio_id'])) {
    header('Content-Type: application/json');
    $deleteId = (int)$_POST['audio_id'];
    try {
        $pdo->prepare("DELETE FROM mic_audio_tests WHERE id = ? AND mic_id = ?")->execute([$deleteId, $id]);
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST['action'])) {
    
    // Save Buy Now Target Link
    if (isset($_POST['buy_url'])) {
        $buyUrl = trim($_POST['buy_url']);
        $pdo->prepare("UPDATE products SET buy_url = ? WHERE id = ?")->execute([$buyUrl !== '' ? $buyUrl : null, $id]);
    }

    // Audio test management
    if (isset($_POST['delete_audio_id']) && !empty($_POST['delete_audio_id'])) {
        $deleteId = (int)$_POST['delete_audio_id'];
        $pdo->prepare("DELETE FROM mic_audio_tests WHERE id = ? AND mic_id = ?")->execute([$deleteId, $id]);
    }

    if (!empty($_POST['new_test_type_select']) && (isset($_FILES['new_audio_file']) || !empty($_POST['new_audio_url']))) {
        $testType = $_POST['new_test_type_select'] === 'Custom' ? ($_POST['new_test_type_custom'] ?? 'Custom') : $_POST['new_test_type_select'];
        $audioPath = $_POST['new_audio_url'] ?? '';

        if (isset($_FILES['new_audio_file']) && $_FILES['new_audio_file']['error'] === UPLOAD_ERR_OK) {
            $audioDir = __DIR__ . '/../../uploads/mic-tests/audio/';
            if (!is_dir($audioDir)) mkdir($audioDir, 0755, true);
            $ext = strtolower(pathinfo($_FILES['new_audio_file']['name'], PATHINFO_EXTENSION));
            $filename = $mic['slug'] . '-' . $testType . '-' . time() . '.' . $ext;
            $targetPath = $audioDir . $filename;
            if (move_uploaded_file($_FILES['new_audio_file']['tmp_name'], $targetPath)) {
                $audioPath = '/uploads/mic-tests/audio/' . $filename;
            }
        }

        if (!empty($audioPath)) {
            $pdo->prepare("INSERT INTO mic_audio_tests (mic_id, test_type, audio_file) VALUES (?, ?, ?)")->execute([$id, $testType, $audioPath]);
        }
    }

    header("Location: edit.php?id=$id&saved=1");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Audio Tests | Lab Admin</title>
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
        .content-wrapper { padding: 1rem; max-width: 1000px; margin: 0 auto; }

        .edit-card {
            background: var(--card-bg); border-radius: 1.5rem; border: 1px solid var(--glass-border);
            padding: 1.5rem; margin-bottom: 1rem; position: relative;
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
        
        .mic-title-edit { color: var(--accent-orange) !important; font-weight: 900 !important; text-transform: uppercase; font-size: 1.5rem; }

        .thumbnail-box {
            width: 120px; height: 120px; border-radius: 1.25rem; background: #000;
            border: 1px solid var(--glass-border); display: flex; align-items: center; justify-content: center;
            overflow: hidden; margin-bottom: 1rem; padding: 10px;
        }
        .thumbnail-box img { max-width: 100%; max-height: 100%; object-fit: contain; }

        .btn-sync {
            background: var(--accent-orange); color: #000; padding: 1rem 2rem; border-radius: 1rem;
            font-weight: 900; text-transform: uppercase; letter-spacing: 0.05em; transition: all 0.3s;
            border: none; display: inline-flex; align-items: center; gap: 0.5rem; cursor: pointer; width: 100%; justify-content: center;
        }
        .btn-sync:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(245, 158, 11, 0.3); }

        .audio-item {
            background: var(--input-bg); border: 1px solid var(--glass-border); border-radius: 1rem;
            padding: 1rem; margin-bottom: 0.75rem; display: flex; justify-content: space-between; align-items: center;
        }
        .audio-details { display: flex; align-items: center; gap: 1rem; }
        .audio-type { font-weight: 800; color: #fff; font-size: 0.9rem; }
        .audio-file { font-size: 0.7rem; color: #64748b; }

        .btn-icon {
            width: 32px; height: 32px; border-radius: 0.5rem; background: rgba(239, 68, 68, 0.1);
            color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.2); display: flex; align-items: center; justify-content: center;
            cursor: pointer; transition: all 0.2s;
        }
        .btn-icon:hover { background: #ef4444; color: #fff; }

        .file-upload-wrapper {
            position: relative; overflow: hidden; display: inline-block; width: 100%;
        }
        .file-upload-input {
            position: absolute; top: 0; right: 0; margin: 0; padding: 0; font-size: 20px;
            cursor: pointer; opacity: 0; filter: alpha(opacity=0); height: 100%; width: 100%;
        }
        .file-upload-btn {
            background: var(--input-bg); border: 1px dashed var(--accent-orange);
            color: var(--accent-orange); padding: 1.5rem; border-radius: 1rem; text-align: center;
            transition: all 0.3s; font-weight: 700; font-size: 0.9rem;
            display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.5rem;
        }
        .file-upload-wrapper:hover .file-upload-btn { background: rgba(245, 158, 11, 0.1); }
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
                        <h1 class="mic-title-edit"><?= htmlspecialchars($mic['name']) ?></h1>
                    </div>
                </div>

                <?php if (isset($_GET['saved'])): ?>
                <div class="alert alert-success" style="background: rgba(34, 197, 94, 0.1); border: 1px solid rgba(34, 197, 94, 0.2); color: #4ade80; border-radius: 1rem; padding: 1rem; margin-bottom: 1.5rem; font-weight: 700; display: flex; align-items: center; gap: 0.5rem;">
                    <i class='bx bx-check-circle text-xl'></i> Audio tests updated successfully!
                </div>
                <?php endif; ?>

                <div class="row">
                    <div class="col-lg-4 mb-4">
                        <div class="edit-card sticky-top" style="top: 2rem;">
                            <div class="section-title">Product Info</div>
                            
                            <div class="text-center mb-4">
                                <div class="thumbnail-box mx-auto">
                                    <?php if (!empty($mic['thumbnail'])): ?>
                                        <img src="<?= htmlspecialchars($mic['thumbnail']) ?>" alt="Thumbnail">
                                    <?php else: ?>
                                        <i class='bx bx-microphone text-4xl text-slate-600'></i>
                                    <?php endif; ?>
                                </div>
                                <h3 class="font-bold text-white mt-3"><?= htmlspecialchars($mic['name']) ?></h3>
                                <p class="text-slate-400 text-sm font-bold uppercase tracking-widest mt-1">PRODUCT</p>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-8">
                        <!-- AUDIO TESTS SECTION -->
                        <div class="edit-card">
                            <div class="section-title">Audio Tests</div>
                            
                            <?php if (empty($audioTests)): ?>
                                <div class="text-center py-5 text-slate-500 font-bold uppercase tracking-widest text-sm">
                                    <i class='bx bx-music text-4xl mb-3 opacity-50 block'></i>
                                    No audio tests found for this product.
                                </div>
                            <?php else: ?>
                                <div class="mb-4">
                                    <?php foreach ($audioTests as $audio): ?>
                                    <div class="audio-item" id="audio-item-<?= $audio['id'] ?>">
                                        <div class="audio-details" style="flex: 1; min-width: 0;">
                                            <div style="flex: 1; min-width: 0;">
                                                <div class="audio-type"><?= htmlspecialchars($audio['test_type']) ?></div>
                                                <div class="audio-file" style="margin-bottom: 0.5rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 300px;" title="<?= htmlspecialchars($audio['audio_file']) ?>"><?= basename($audio['audio_file']) ?></div>
                                                <audio controls style="height: 32px; width: 100%; max-width: 250px;">
                                                    <?php $audioUrl = str_starts_with($audio['audio_file'], 'http') ? $audio['audio_file'] : '../../' . ltrim($audio['audio_file'], '/'); ?>
                                                    <source src="<?= htmlspecialchars($audioUrl) ?>" type="audio/mpeg">
                                                </audio>
                                            </div>
                                        </div>
                                        <button type="button" class="btn-icon" onclick="deleteAudio(<?= $audio['id'] ?>)" title="Delete Audio">
                                            <i class='bx bx-trash'></i>
                                        </button>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <hr style="border-color: var(--glass-border); margin: 2rem 0;">

                            <div class="section-title">Upload New Audio Test</div>
                            <form action="" method="POST" enctype="multipart/form-data">
                                <?php CsrfService::insertField(); ?>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label>Test Type (Optional if only updating Buy link)</label>
                                        <select name="new_test_type_select" class="input-field" onchange="if(this.value==='Custom') document.getElementById('custom_type_input').style.display='block'; else document.getElementById('custom_type_input').style.display='none';">
                                            <option value="">-- Select Test Type --</option>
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
                                            <input type="file" name="new_audio_file" accept=".wav,.mp3" class="file-upload-input" onchange="updateFileName(this)">
                                            <div class="file-upload-btn" id="upload-btn-text">
                                                <i class='bx bx-cloud-upload text-xl'></i> Choose Audio File
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label>OR Set Audio URL</label>
                                        <input type="url" name="new_audio_url" class="input-field" placeholder="https://example.com/audio.wav">
                                    </div>
                                </div>

                                <div class="form-group mb-4" style="margin-top: 1rem;">
                                    <label><i class='bx bx-cart'></i> Buy Now Target Link (Product / External Store / WhatsApp)</label>
                                    <input type="text" name="buy_url" class="input-field" value="<?= htmlspecialchars($mic['buy_url'] ?? '') ?>" placeholder="e.g. /products/<?= htmlspecialchars($mic['slug']) ?> or https://example.com/product">
                                    <small class="text-slate-500 font-medium text-xs mt-1 block">When a user likes the product on the mic test page and clicks "BUY NOW", they will go directly to this target link. If left blank, it defaults to <code>/products/<?= htmlspecialchars($mic['slug']) ?></code>.</small>
                                </div>

                                <div class="mt-4">
                                    <button type="submit" class="btn-sync">
                                        <i class='bx bx-save'></i> Save Changes
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script>
        function updateFileName(input) {
            const btnText = document.getElementById('upload-btn-text');
            if (input.files && input.files[0]) {
                btnText.innerHTML = `<i class='bx bx-check-circle text-xl'></i> ${input.files[0].name}`;
                btnText.style.borderColor = '#4ade80';
                btnText.style.color = '#4ade80';
            } else {
                btnText.innerHTML = `<i class='bx bx-cloud-upload text-xl'></i> Choose Audio File`;
                btnText.style.borderColor = 'var(--accent-purple)';
                btnText.style.color = 'var(--accent-purple)';
            }
        }

        function deleteAudio(id) {
            if (confirm('Are you sure you want to delete this audio test?')) {
                const item = $(`#audio-item-${id}`);
                item.css('opacity', '0.5');
                
                $.post('', { action: 'delete_audio', audio_id: id, csrf_token: '<?= CsrfService::getToken() ?>' }, function(response) {
                    if (response.success) {
                        item.slideUp(function() { $(this).remove(); });
                    } else {
                        alert('Failed to delete: ' + (response.error || 'Unknown error'));
                        item.css('opacity', '1');
                    }
                }).fail(function() {
                    alert('Network error occurred.');
                    item.css('opacity', '1');
                });
            }
        }
    </script>
</body>
</html>
