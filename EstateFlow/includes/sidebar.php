<?php
/**
 * Real Estate Project Management System - Navigation Sidebar
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_view = basename($_SERVER['PHP_SELF']);
$user_role = $_SESSION['role'] ?? 'admin';
$active_tab = $_GET['tab'] ?? 'overview';
?>
<aside class="sidebar">
    <div class="brand">
        <div class="brand-logo">
            <!-- Sleek Hexagon Icon -->
            <svg viewBox="0 0 24 24" fill="white" xmlns="http://www.w3.org/2000/svg">
                <path d="M12 2L2 7V17L12 22L22 17V7L12 2Z" />
            </svg>
        </div>
        <span class="brand-name">EstateFlow</span>
    </div>
    
    <nav class="sidebar-nav">
        <?php if ($user_role === 'builder'): ?>
            <!-- BUILDER TAB NAVIGATION LINKS -->
            <a href="<?php echo BASE_URL; ?>views/builder_dashboard.php?tab=overview" class="nav-item <?php echo ($current_view === 'builder_dashboard.php' && $active_tab === 'overview') ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                </svg>
                <span>Dashboard</span>
            </a>

            <a href="<?php echo BASE_URL; ?>views/builder_dashboard.php?tab=projects" class="nav-item <?php echo ($current_view === 'builder_dashboard.php' && $active_tab === 'projects') ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                </svg>
                <span>My Projects</span>
            </a>

            <a href="<?php echo BASE_URL; ?>views/builder_dashboard.php?tab=properties" class="nav-item <?php echo ($current_view === 'builder_dashboard.php' && $active_tab === 'properties') ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z" />
                </svg>
                <span>My Properties</span>
            </a>

            <a href="<?php echo BASE_URL; ?>views/builder_dashboard.php?tab=bookings" class="nav-item <?php echo ($current_view === 'builder_dashboard.php' && $active_tab === 'bookings') ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>My Bookings</span>
            </a>

            <a href="<?php echo BASE_URL; ?>views/builder_dashboard.php?tab=gallery" class="nav-item <?php echo ($current_view === 'builder_dashboard.php' && $active_tab === 'gallery') ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
                <span>Project Gallery</span>
            </a>

            <a href="<?php echo BASE_URL; ?>views/builder_dashboard.php?tab=profile" class="nav-item <?php echo ($current_view === 'builder_dashboard.php' && $active_tab === 'profile') ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                </svg>
                <span>My Profile</span>
            </a>
        <?php else: ?>
            <!-- ADMIN SIDEBAR MENU -->
            <a href="<?php echo BASE_URL; ?>views/dashboard.php" class="nav-item <?php echo $current_view === 'dashboard.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                </svg>
                <span>Dashboard</span>
            </a>

            <a href="<?php echo BASE_URL; ?>views/builders.php" class="nav-item <?php echo $current_view === 'builders.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                </svg>
                <span>Builders</span>
            </a>

            <a href="<?php echo BASE_URL; ?>views/projects.php" class="nav-item <?php echo $current_view === 'projects.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                </svg>
                <span>Projects</span>
            </a>

            <a href="<?php echo BASE_URL; ?>views/properties.php" class="nav-item <?php echo $current_view === 'properties.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z" />
                </svg>
                <span>Properties</span>
            </a>

            <a href="<?php echo BASE_URL; ?>views/bookings.php" class="nav-item <?php echo $current_view === 'bookings.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>Bookings</span>
            </a>

            <a href="<?php echo BASE_URL; ?>views/reports.php" class="nav-item <?php echo $current_view === 'reports.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                </svg>
                <span>Financial Reports</span>
            </a>
        <?php endif; ?>

        <!-- Logout Link (Shared) -->
        <a href="<?php echo BASE_URL; ?>views/login.php?action=logout" class="nav-item" style="margin-top: 2rem; border-top: 1px solid var(--border-glass); padding-top: 1.5rem; color: var(--danger);">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
            </svg>
            <span style="color: var(--danger);">Sign Out</span>
        </a>
    </nav>
</aside>
