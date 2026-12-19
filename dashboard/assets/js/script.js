document.addEventListener('DOMContentLoaded', () => {
    // Sidebar toggle for mobile
    const toggleBtn = document.getElementById('sidebar-toggle');
    const closeBtn = document.getElementById('sidebar-close');
    const sidebar = document.querySelector('.sidebar');
    const overlay = document.querySelector('.overlay');

    if (toggleBtn && sidebar && overlay) {
        toggleBtn.addEventListener('click', () => {
            sidebar.classList.add('active');
            overlay.classList.add('active');
            document.body.style.overflow = 'hidden';
        });
    }

    if (closeBtn) {
        closeBtn.addEventListener('click', closeSidebar);
    }

    if (overlay) {
        overlay.addEventListener('click', closeSidebar);
    }

    function closeSidebar() {
        if (sidebar && overlay) {
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
            document.body.style.overflow = 'auto';
        }
    }

    // Active link highlighting
    const currentPath = window.location.pathname;
    const navLinks = document.querySelectorAll('.nav-link');
    
    navLinks.forEach(link => {
        const href = link.getAttribute('href');
        if (href && href.includes(currentPath.split('/').pop())) {
            link.classList.add('active');
        }
    });

    // Global Image Error Handler (SES Compatible)
    window.addEventListener('error', function(e) {
        if (e.target.tagName === 'IMG') {
            const placeholder = 'assets/img/placeholder.jpg';
            if (e.target.src !== window.location.origin + '/' + placeholder && !e.target.src.includes(placeholder)) {
                e.target.style.opacity = '0.5';
                e.target.src = placeholder;
            }
        }
    }, true);
});
