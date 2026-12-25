/**
 * Instant Session Verification & Back-Button Protection
 */
function verifySessionAndProtectBackNav() {
    const path = window.location.pathname;
    const isDashboardPage = path.includes('/views/') && !path.includes('login.php') && !path.includes('register.php');
    if (!isDashboardPage) return;

    const enforceKickout = () => {
        window.location.replace('login.php?action=logout');
    };

    // Instant Ping to Server to check if session is active in database/PHP
    fetch(window.location.pathname + '?action=check_session_status', { cache: 'no-store' })
        .then(res => res.json())
        .then(data => {
            if (!data || !data.authenticated) {
                enforceKickout();
            }
        })
        .catch(() => {});

    // BFCache / History Navigation Listener
    window.addEventListener('pageshow', function (event) {
        if (event.persisted || (window.performance && window.performance.navigation && window.performance.navigation.type === 2)) {
            enforceKickout();
        }
    });

    // Anti-Tamper Click Interceptor if session check fails
    document.addEventListener('click', function (e) {
        fetch(window.location.pathname + '?action=check_session_status', { cache: 'no-store' })
            .then(res => res.json())
            .then(data => {
                if (!data || !data.authenticated) {
                    enforceKickout();
                }
            })
            .catch(() => {});
    }, { capture: true, passive: true });
}

verifySessionAndProtectBackNav();

document.addEventListener('DOMContentLoaded', () => {
    // Initialize UI features
    initDrawers();
    initMobileNav();
});

/**
 * Toast Notification Utility
 */
window.showToast = (message, type = 'success', duration = 4000) => {
    let container = document.querySelector('.toast-container');
    if (!container) {
        container = document.createElement('div');
        container.className = 'toast-container';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    
    // Icon selection
    const icon = type === 'success' 
        ? `<svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>`
        : `<svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>`;

    toast.innerHTML = `${icon} <span>${escapeHTML(message)}</span>`;
    container.appendChild(toast);

    // Auto dismiss
    setTimeout(() => {
        toast.classList.add('toast-exit');
        toast.addEventListener('animationend', () => {
            toast.remove();
        });
    }, duration);
};

/**
 * Escape HTML to prevent XSS
 */
function escapeHTML(str) {
    return str.replace(/[&<>'"]/g, 
        tag => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            "'": '&#39;',
            '"': '&quot;'
        }[tag] || tag)
    );
}

/**
 * Progressive Disclosure Drawers
 */
function initDrawers() {
    const backdrop = document.createElement('div');
    backdrop.className = 'drawer-backdrop';
    document.body.appendChild(backdrop);

    window.openDrawer = (drawerId) => {
        const drawer = document.getElementById(drawerId);
        if (drawer) {
            backdrop.classList.add('active');
            drawer.classList.add('active');
        }
    };

    window.closeDrawer = (drawerId) => {
        const drawer = document.getElementById(drawerId);
        if (drawer) {
            drawer.classList.remove('active');
            // Hide backdrop if no active drawer exists
            if (!document.querySelector('.drawer.active')) {
                backdrop.classList.remove('active');
            }
        }
    };

    // Close drawers when clicking backdrop
    backdrop.addEventListener('click', () => {
        document.querySelectorAll('.drawer.active').forEach(drawer => {
            drawer.classList.remove('active');
        });
        backdrop.classList.remove('active');
    });
}

/**
 * Mobile Navigation Sidebar Toggle
 */
function initMobileNav() {
    const toggleBtn = document.getElementById('mobile-sidebar-toggle');
    const sidebar = document.querySelector('.sidebar');
    
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            sidebar.classList.toggle('active');
        });

        document.addEventListener('click', (e) => {
            if (sidebar.classList.contains('active') && !sidebar.contains(e.target) && e.target !== toggleBtn) {
                sidebar.classList.remove('active');
            }
        });
    }
}

/**
 * Helper to handle fetch requests cleanly
 */
window.apiFetch = async (url, options = {}) => {
    try {
        const response = await fetch(url, options);
        
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        
        const data = await response.json();
        return data;
    } catch (error) {
        console.error('API Fetch Error:', error);
        window.showToast('Fetch failed: ' + error.message + ' (URL: ' + url + ')', 'error');
        return { success: false, message: 'Server communication error.' };
    }
};

