<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../../api/config.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$campaign = null;

if ($id) {
    $stmt = $pdo->prepare("SELECT * FROM ads_campaigns WHERE id = ?");
    $stmt->execute([$id]);
    $campaign = $stmt->fetch(PDO::FETCH_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = $_POST['title'] ?? '';
    $slug = $_POST['slug'] ?? '';
    $platform = $_POST['platform'] ?? '';
    $short_desc = $_POST['short_description'] ?? '';
    $full_desc = $_POST['full_description'] ?? '';
    $video_type = $_POST['video_type'] ?? 'youtube';
    $video_url = $_POST['video_url'] ?? '';
    $cta_text = $_POST['cta_text'] ?? '';
    $cta_url = $_POST['cta_url'] ?? '';
    $status = $_POST['status'] ?? 'draft';
    $whatsapp_enabled = isset($_POST['whatsapp_enabled']) ? 1 : 0;
    $seller_name = $_POST['seller_name'] ?? '';
    $whatsapp_number = $_POST['whatsapp_number'] ?? '';
    $whatsapp_message = $_POST['whatsapp_message'] ?? '';
    $featured = isset($_POST['featured']) ? 1 : 0;
    $display_order = (int)($_POST['display_order'] ?? 0);

    // Sanitize slug
    if (empty($slug)) {
        $slug = $title;
    }
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $slug), '-'));

    if ($id) {
        $stmt = $pdo->prepare("UPDATE ads_campaigns SET title=?, slug=?, platform=?, short_description=?, full_description=?, video_type=?, video_url=?, cta_text=?, cta_url=?, status=?, whatsapp_enabled=?, seller_name=?, whatsapp_number=?, whatsapp_message=?, featured=?, display_order=? WHERE id=?");
        $stmt->execute([$title, $slug, $platform, $short_desc, $full_desc, $video_type, $video_url, $cta_text, $cta_url, $status, $whatsapp_enabled, $seller_name, $whatsapp_number, $whatsapp_message, $featured, $display_order, $id]);
    } else {
        $stmt = $pdo->prepare("INSERT INTO ads_campaigns (title, slug, platform, short_description, full_description, video_type, video_url, cta_text, cta_url, status, whatsapp_enabled, seller_name, whatsapp_number, whatsapp_message, featured, display_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$title, $slug, $platform, $short_desc, $full_desc, $video_type, $video_url, $cta_text, $cta_url, $status, $whatsapp_enabled, $seller_name, $whatsapp_number, $whatsapp_message, $featured, $display_order]);
        $id = $pdo->lastInsertId();
    }

    // Handle single thumbnail/banner upload (dummy paths for now, usually would handle $_FILES)
    if (!empty($_FILES['thumbnail']['name'])) {
        $path = '/uploads/ads/' . time() . '_' . $_FILES['thumbnail']['name'];
        if (move_uploaded_file($_FILES['thumbnail']['tmp_name'], __DIR__ . '/../../' . $path)) {
            $pdo->prepare("UPDATE ads_campaigns SET thumbnail=? WHERE id=?")->execute([$path, $id]);
        }
    }

    header("Location: index.php?saved=1");
    exit;
}

// Fetch platforms for dropdown
$platforms = $pdo->query("SELECT * FROM ads_platforms")->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $id ? 'Edit' : 'Add' ?> Campaign | <?= APP_NAME ?> Admin</title>
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        :root { --card-bg: #111115; --glass-border: rgba(255, 255, 255, 0.08); }
        body { font-family: 'Outfit', sans-serif; background: #09090b; color: #fff; }
        .form-control, .form-select { background: #16161D !important; border: 1px solid var(--glass-border) !important; color: #fff !important; }
        .form-control:focus, .form-select:focus { background: #16161D !important; color: #fff !important; border-color: #F59E0B !important; box-shadow: none !important; }
        .form-control::placeholder { color: rgba(255, 255, 255, 0.4) !important; }
        label { color: #e2e8f0; font-weight: 500; margin-bottom: 0.5rem; }
        .form-check-label { color: #e2e8f0; }
        .card { background: var(--card-bg); border-radius: 1.5rem; border: 1px solid var(--glass-border); padding: 2rem; }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <?php include '../includes/sidebar.php'; ?>
        <main class="main-content">
            <?php include '../includes/topbar.php'; ?>
            <div class="content-wrapper p-4">
                <h2 class="mb-4 text-warning"><?= $id ? 'Edit' : 'Add' ?> Campaign</h2>
                <div class="card">
                    <form method="POST" enctype="multipart/form-data">
                        <?php CsrfService::insertField(); ?>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label>Campaign Title</label>
                                <input type="text" name="title" class="form-control" value="<?= htmlspecialchars($campaign['title'] ?? '') ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label>Slug (optional)</label>
                                <input type="text" name="slug" class="form-control" value="<?= htmlspecialchars($campaign['slug'] ?? '') ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label>Platform</label>
                                <select name="platform" class="form-select">
                                    <?php foreach ($platforms as $p): ?>
                                        <option value="<?= $p['name'] ?>" <?= ($campaign['platform'] ?? '') === $p['name'] ? 'selected' : '' ?>><?= $p['name'] ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label>Status</label>
                                <select name="status" class="form-select">
                                    <option value="draft" <?= ($campaign['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft</option>
                                    <option value="published" <?= ($campaign['status'] ?? '') === 'published' ? 'selected' : '' ?>>Published</option>
                                    <option value="archived" <?= ($campaign['status'] ?? '') === 'archived' ? 'selected' : '' ?>>Archived</option>
                                </select>
                            </div>
                            
                            <div class="col-12 mb-3">
                                <label>Short Description</label>
                                <textarea name="short_description" class="form-control" rows="2"><?= htmlspecialchars($campaign['short_description'] ?? '') ?></textarea>
                            </div>
                            
                            <h5 class="mt-4 mb-3 text-warning">Media Content</h5>
                            <div class="col-md-4 mb-3">
                                <label>Thumbnail Image</label>
                                <input type="file" name="thumbnail" class="form-control" accept="image/*">
                                <?php if (!empty($campaign['thumbnail'])): ?>
                                    <img src="<?= $campaign['thumbnail'] ?>" class="mt-2 rounded" style="max-height: 80px;">
                                <?php endif; ?>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label>Video Type</label>
                                <select name="video_type" class="form-select">
                                    <option value="youtube" <?= ($campaign['video_type'] ?? '') === 'youtube' ? 'selected' : '' ?>>YouTube</option>
                                    <option value="vimeo" <?= ($campaign['video_type'] ?? '') === 'vimeo' ? 'selected' : '' ?>>Vimeo</option>
                                    <option value="upload" <?= ($campaign['video_type'] ?? '') === 'upload' ? 'selected' : '' ?>>Self Hosted (MP4)</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label>Video URL / Embed ID</label>
                                <input type="text" name="video_url" class="form-control" value="<?= htmlspecialchars($campaign['video_url'] ?? '') ?>">
                            </div>

                            <h5 class="mt-4 mb-3 text-warning">WhatsApp Lead Gen</h5>
                            <div class="col-md-3 mb-3 d-flex align-items-center">
                                <div class="form-check form-switch mt-4">
                                    <input class="form-check-input" type="checkbox" name="whatsapp_enabled" value="1" <?= ($campaign['whatsapp_enabled'] ?? 0) ? 'checked' : '' ?>>
                                    <label class="form-check-label">Enable WhatsApp</label>
                                </div>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label>WhatsApp Number</label>
                                <input type="text" name="whatsapp_number" class="form-control" placeholder="255712345678" value="<?= htmlspecialchars($campaign['whatsapp_number'] ?? '') ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label>Pre-filled Message</label>
                                <input type="text" name="whatsapp_message" class="form-control" value="<?= htmlspecialchars($campaign['whatsapp_message'] ?? 'Hello I saw your advertisement on AK23 Studio Kits') ?>">
                            </div>

                            <h5 class="mt-4 mb-3 text-warning">External Call to Action</h5>
                            <div class="col-md-6 mb-3">
                                <label>CTA Button Text</label>
                                <input type="text" name="cta_text" class="form-control" placeholder="e.g. Visit Website" value="<?= htmlspecialchars($campaign['cta_text'] ?? '') ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label>CTA URL</label>
                                <input type="url" name="cta_url" class="form-control" placeholder="https://" value="<?= htmlspecialchars($campaign['cta_url'] ?? '') ?>">
                            </div>

                            <div class="col-12 mt-4 text-end">
                                <a href="index.php" class="btn btn-secondary px-4 me-2">Cancel</a>
                                <button type="submit" class="btn btn-warning px-5 fw-bold">Save Campaign</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
