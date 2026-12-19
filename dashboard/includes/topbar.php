<header class="top-bar">
    <div class="user-profile" id="user-profile-toggle">
        <img src="https://ui-avatars.com/api/?name=<?= urlencode($_SESSION['admin_name'] ?? 'Admin User') ?>&background=FBB034&color=fff&bold=true"
            alt="Profile" class="profile-img">
        
        <div class="profile-info">
            <h4><?= htmlspecialchars($_SESSION['admin_name'] ?? 'Admin User') ?></h4>
            <i class='bx bxs-shield-alt-2 icon-badge' title="Administrator"></i>
        </div>

        <div class="profile-link-label">
            <i class='bx bx-user-circle' style="font-size: 1.2rem;"></i>
            <i class='bx bx-chevron-down' style="font-size: 0.9rem; margin-left: -2px;"></i>
        </div>
        
        <?php
        $currentCurrency = getCurrency();
        ?>
        <div class="currency-switcher">
            <button data-currency="TSH" class="switch-btn currency-btn <?= $currentCurrency === 'TSH' ? 'active' : '' ?>">TSH</button>
            <button data-currency="USD" class="switch-btn currency-btn <?= $currentCurrency === 'USD' ? 'active' : '' ?>">USD</button>
        </div>

        <!-- Profile Dropdown -->
        <div class="profile-dropdown" id="profile-dropdown" style="left: 0; right: auto;">
            <div style="padding: 10px 15px; border-bottom: 1px solid var(--border-color); margin-bottom: 5px;">
                <p style="font-size: 11px; font-weight: 800; color: var(--text-muted); text-transform: uppercase;">Signed in as</p>
                <p style="font-weight: 700; font-size: 13px; color: var(--text-primary);"><?= htmlspecialchars($_SESSION['admin_name'] ?? 'admin@studiokits.com') ?></p>
            </div>
            <a href="settings.php" class="dropdown-item">
                <i class='bx bx-user'></i>
                <span>Account Profile</span>
            </a>
            <a href="settings.php" class="dropdown-item">
                <i class='bx bx-cog'></i>
                <span>System Settings</span>
            </a>
            <div class="dropdown-divider"></div>
            <a href="logout.php" class="dropdown-item logout">
                <i class='bx bx-log-out'></i>
                <span>Sign Out</span>
            </a>
        </div>
    </div>

    <button class="toggle-btn" id="sidebar-toggle">
        <i class='bx bx-menu'></i>
    </button>
</header>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const profileToggle = document.getElementById('user-profile-toggle');
        const dropdown = document.getElementById('profile-dropdown');

        if (profileToggle && dropdown) {
            profileToggle.addEventListener('click', function (e) {
                e.stopPropagation();
                dropdown.classList.toggle('active');
            });

            document.addEventListener('click', function () {
                dropdown.classList.remove('active');
            });
        }

        // Currency switcher
        document.querySelectorAll('.currency-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                setGlobalCurrency(this.dataset.currency);
            });
        });
    });

    function setGlobalCurrency(currency) {
        document.cookie = "currency=" + currency + "; path=/; max-age=" + (365 * 24 * 60 * 60);
        window.location.reload();
    }
</script>
