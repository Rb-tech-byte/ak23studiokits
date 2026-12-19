<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../api/config.php';

// Fetch all content grouped by section
$stmt = $pdo->query("SELECT * FROM site_content ORDER BY section_key, content_key");
$contents = $stmt->fetchAll(PDO::FETCH_ASSOC);

$sections = [];
foreach ($contents as $content) {
    $sections[$content['section_key']][] = $content;
}
$sectionKeys = array_keys($sections);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_NAME ?> Admin | CMS Architecture</title>

    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    
    <!-- TinyMCE -->
    <script src="https://cdn.tiny.cloud/1/no-api-key/tinymce/6/tinymce.min.js" referrerpolicy="origin"></script>
    
    <style>
        body { font-family: 'Inter', sans-serif; }

        .cms-layout {
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: 32px;
            align-items: start;
        }

        .glass-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 24px;
            padding: 32px;
            position: relative;
            box-shadow: var(--shadow-sm);
        }

        .nav-tabs {
            display: flex;
            flex-direction: column;
            gap: 8px;
            position: sticky;
            top: 100px;
        }

        .tab-trigger {
            padding: 14px 20px;
            border-radius: 12px;
            background: transparent;
            border: 1px solid transparent;
            color: var(--text-muted);
            font-weight: 600;
            text-align: left;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 12px;
            text-transform: capitalize;
        }

        .tab-trigger i { font-size: 1.2rem; }

        .tab-trigger:hover {
            background: var(--bg-body);
            color: var(--text-primary);
        }

        .tab-trigger.active {
            background: rgba(251, 176, 52, 0.1);
            border-color: var(--brand-primary);
            color: var(--brand-primary);
            box-shadow: 0 4px 12px rgba(251, 176, 52, 0.2);
        }

        .section-panel { display: none; animation: fadeIn 0.4s ease-out; }
        .section-panel.active { display: block; }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .form-group { margin-bottom: 24px; }
        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 700;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: var(--text-muted);
        }

        .form-control {
            width: 100%;
            padding: 14px 18px;
            background: var(--bg-body);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            color: var(--text-primary);
            font-size: 0.95rem;
            transition: 0.3s;
        }

        .form-control:focus {
            border-color: var(--brand-primary);
            background: var(--bg-body);
            outline: none;
            box-shadow: 0 0 0 4px rgba(251, 176, 52, 0.2);
        }

        .btn-premium {
            background: var(--brand-primary);
            color: #fff;
            border: none;
            padding: 14px 32px;
            border-radius: 14px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-size: 0.85rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 4px 15px rgba(251, 176, 52, 0.3);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .btn-premium:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(251, 176, 52, 0.4);
            filter: brightness(1.1);
        }

        .sticky-footer {
            position: fixed;
            bottom: 32px;
            right: 32px;
            z-index: 1000;
        }

        .tox-tinymce {
            border-radius: 14px !important;
            border: 1px solid var(--glass-border) !important;
        }

        .success-toast {
            position: fixed;
            top: 32px;
            right: 32px;
            background: #10b981;
            color: #fff;
            padding: 16px 24px;
            border-radius: 12px;
            font-weight: 700;
            display: none;
            z-index: 1100;
            animation: slideIn 0.3s ease-out;
            box-shadow: 0 10px 30px rgba(16, 185, 129, 0.3);
        }

        @keyframes slideIn { from { transform: translateX(100%); } to { transform: translateX(0); } }
    </style>
</head>

<body>
    <div id="toast" class="success-toast">
        <i class='bx bx-check-double'></i> Content Globally Synchronized
    </div>

    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>
        <main class="main-content">
            <?php include 'includes/topbar.php'; ?>

            <div class="content-wrapper" style="padding-bottom: 120px;">
                <div style="margin-bottom: 40px;">
                    <h1 class="page-title" style="font-size: 2.5rem; font-weight: 800; letter-spacing: -1px;">CMS Architecture</h1>
                    <p style="color: var(--text-muted); margin-top: 8px;">Dynamic content management with real-time site synchronization</p>
                </div>

                <div class="cms-layout">
                    <!-- NAVIGATION SLIDER -->
                    <div class="nav-tabs">
                        <?php foreach ($sectionKeys as $index => $key): ?>
                            <button class="tab-trigger <?= $index === 0 ? 'active' : '' ?>" 
                                    onclick="switchTab('<?= $key ?>', this)">
                                <i class='bx bx-category-alt'></i>
                                <?= str_replace('_', ' ', $key) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <!-- CONTENT AREA -->
                    <div class="glass-card">
                        <form id="cmsForm" onsubmit="handleSave(event)">
                            <?php CsrfService::insertField(); ?>
                            
                            <?php foreach ($sections as $sectionKey => $items): ?>
                                <div id="panel-<?= $sectionKey ?>" class="section-panel <?= $sectionKey === $sectionKeys[0] ? 'active' : '' ?>">
                                    <h2 style="margin-bottom: 32px; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; color: var(--brand-primary);">
                                        <?= str_replace('_', ' ', $sectionKey) ?> Configuration
                                    </h2>
                                    
                                    <?php foreach ($items as $item): ?>
                                        <div class="form-group">
                                            <label><?= str_replace('_', ' ', $item['content_key']) ?></label>
                                            <?php if ($item['content_type'] === 'rich_text'): ?>
                                                <textarea class="rich-editor" name="content[<?= $item['id'] ?>]"><?= htmlspecialchars($item['content_value'] ?? '') ?></textarea>
                                            <?php elseif (strlen($item['content_value'] ?? '') > 150): ?>
                                                <textarea class="form-control" name="content[<?= $item['id'] ?>]" rows="5"><?= htmlspecialchars($item['content_value'] ?? '') ?></textarea>
                                            <?php else: ?>
                                                <input type="text" class="form-control" name="content[<?= $item['id'] ?>]" value="<?= htmlspecialchars($item['content_value'] ?? '') ?>">
                                            <?php endif; ?>
                                            <div style="margin-top: 8px; font-size: 0.65rem; color: var(--text-muted); font-weight: 600; text-transform: uppercase;">
                                                Type: <?= $item['content_type'] ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>

                            <div class="sticky-footer">
                                <button type="submit" class="btn-premium">
                                    <i class='bx bx-cloud-upload'></i> Publish Changes
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Tab system
        function switchTab(section, btn) {
            document.querySelectorAll('.tab-trigger').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            
            document.querySelectorAll('.section-panel').forEach(p => p.classList.remove('active'));
            document.getElementById('panel-' + section).classList.add('active');
            
            // Re-sync TinyMCE if needed
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        // TinyMCE Init
        tinymce.init({
            selector: '.rich-editor',
            plugins: 'anchor autolink charmap codesample emoticons image link lists media searchreplace table vdom wordcount',
            toolbar: 'undo redo | blocks fontfamily fontsize | bold italic underline strikethrough | link image media table | align lineheight | numlist bullist indent outdent | emoticons charmap | removeformat',
            skin: 'oxide',
            content_css: 'default',
            height: 400,
            setup: function (editor) {
                editor.on('change', function () {
                    tinymce.triggerSave();
                });
            }
        });

        // AJAX Save
        async function handleSave(e) {
            e.preventDefault();
            const btn = e.target.querySelector('.btn-premium');
            const originalContent = btn.innerHTML;
            
            btn.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> Syncing...";
            btn.disabled = true;

            const formData = new FormData(e.target);
            formData.append('action', 'update');

            try {
                const res = await fetch('../api/admin/content.php', {
                    method: 'POST',
                    body: formData
                });
                const result = await res.json();
                
                if (result.success) {
                    showToast();
                } else {
                    alert('Error: ' + result.message);
                }
            } catch (err) {
                alert('Connection Error');
            }

            btn.innerHTML = originalContent;
            btn.disabled = false;
        }

        function showToast() {
            const toast = document.getElementById('toast');
            toast.style.display = 'block';
            setTimeout(() => {
                toast.style.display = 'none';
            }, 3000);
        }
    </script>
</body>

</html>
