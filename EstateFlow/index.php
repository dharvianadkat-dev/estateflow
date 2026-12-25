<?php
/**
 * Real Estate Project Management System - Public Landing Page
 */

// Contact Form submission logic
$contact_submitted = false;
$contact_name = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_submit'])) {
    $contact_name = htmlspecialchars(trim($_POST['name'] ?? ''));
    $contact_submitted = true;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description"
        content="EstateFlow - Real Estate Project Management Platform. College Final Year Project.">
    <title>EstateFlow | Real Estate Project Management</title>

    <!-- Link styles from assets folder -->
    <link rel="icon" type="image/svg+xml" href="assets/images/favicon.svg">
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body class="landing-body">

    <!-- NAVIGATION BAR -->
    <nav class="landing-nav">
        <!-- Company Logo -->
        <a href="#home" class="landing-logo">
            <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path d="M12 2L2 7V17L12 22L22 17V7L12 2Z" />
            </svg>
            <span>EstateFlow</span>
        </a>

        <!-- Mobile Toggle Button -->
        <button class="landing-menu-toggle" id="mobile-menu-toggle" aria-label="Toggle menu">
            <span></span>
            <span></span>
            <span></span>
        </button>

        <!-- Navigation Links -->
        <ul class="landing-nav-links" id="landing-nav-links">
            <li><a href="#home" class="landing-nav-link">Home</a></li>
            <li><a href="#about" class="landing-nav-link">About</a></li>
            <li><a href="#contact" class="landing-nav-link">Contact</a></li>

            <!-- Mobile Auth Links inside Hamburger -->
            <li class="landing-mobile-auth">
                <a href="views/login.php" class="landing-btn landing-btn-login">Login</a>
                <a href="views/register.php" class="landing-btn landing-btn-register">Register</a>
            </li>
        </ul>

        <!-- Desktop Action Buttons -->
        <div class="landing-auth-buttons">
            <a href="views/login.php" class="landing-btn landing-btn-login">Login</a>
            <a href="views/register.php" class="landing-btn landing-btn-register">Register</a>
        </div>
    </nav>

    <!-- HERO SECTION (HOME) -->
    <header class="landing-hero" id="home">
        <div class="hero-content">
            <div class="hero-badge">
                <svg width="14" height="14" fill="currentColor" viewBox="0 0 20 20" style="margin-right: 0.4rem;">
                    <path fill-rule="evenodd"
                        d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z"
                        clip-rule="evenodd" />
                </svg>
                EstateFlow Enterprise Suite
            </div>
            <h1 class="hero-title">
                Manage Real Estate Projects <span>Effortlessly</span>
            </h1>
            <p class="hero-desc">
                An integrated platform to catalog developments, monitor contractor schemes, properties, and manage
                bookings seamlessly in one central interface.
            </p>
            <div class="hero-cta">
                <a href="#about" class="landing-btn landing-btn-register"
                    style="padding: 0.8rem 1.8rem; font-size: 1rem;">Learn More</a>
                <a href="views/login.php" class="landing-btn landing-btn-login"
                    style="padding: 0.8rem 1.8rem; font-size: 1rem;">System Login</a>
            </div>
        </div>
    </header>

    <!-- ABOUT SECTION -->
    <section class="landing-section" id="about"
        style="border-top: 1px solid var(--border-glass); border-bottom: 1px solid var(--border-glass); background: rgba(255, 255, 255, 0.01);">
        <div class="section-header">
            <h2 class="section-title">About the <span>System</span></h2>
            <p class="section-subtitle">Real Estate Project Management & Booking platform.</p>
        </div>

        <div class="about-grid">
            <div>
                <h3 style="font-size: 1.6rem; margin-bottom: 1.25rem; font-family: var(--font-heading);">
                    Streamlined Real Estate Management
                </h3>
                <p style="margin-bottom: 1.5rem;">
                    EstateFlow is a comprehensive Real Estate Project Management platform designed to optimize workflow
                    operations for modern developer firms and project managers.
                </p>
                <p style="margin-bottom: 1.5rem;">
                    Our centralized system integrates robust cataloging of residential and commercial properties, secure
                    tracking of client bookings, and structured oversight of developer partners in one cohesive
                    dashboard.
                </p>
                <div style="display: flex; gap: 1.5rem; flex-wrap: wrap; margin-top: 2rem;">
                    <div
                        style="background: var(--bg-card); border: 1px solid var(--border-glass); padding: 0.75rem 1.25rem; border-radius: var(--radius-sm); min-width: 110px;">
                        <strong
                            style="color: var(--accent-hover); display: block; font-size: 1.4rem; font-family: var(--font-heading);">250+</strong>
                        <span style="font-size: 0.8rem; color: var(--text-secondary);">Total Customers</span>
                    </div>
                    <div
                        style="background: var(--bg-card); border: 1px solid var(--border-glass); padding: 0.75rem 1.25rem; border-radius: var(--radius-sm); min-width: 110px;">
                        <strong
                            style="color: var(--accent-hover); display: block; font-size: 1.4rem; font-family: var(--font-heading);">1,200+</strong>
                        <span style="font-size: 0.8rem; color: var(--text-secondary);">Properties Listed</span>
                    </div>
                    <div
                        style="background: var(--bg-card); border: 1px solid var(--border-glass); padding: 0.75rem 1.25rem; border-radius: var(--radius-sm); min-width: 110px;">
                        <strong
                            style="color: var(--accent-hover); display: block; font-size: 1.4rem; font-family: var(--font-heading);">45+</strong>
                        <span style="font-size: 0.8rem; color: var(--text-secondary);">Active Projects</span>
                    </div>
                </div>
            </div>

            <div class="about-features">
                <div class="about-feature-card">
                    <div class="about-feature-icon">
                        <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                    </div>
                    <div>
                        <h4 style="font-size: 1.05rem; margin-bottom: 0.25rem; color: var(--text-primary);">Role-Based
                            Authentication</h4>
                        <p style="font-size: 0.85rem; color: var(--text-secondary);">Secure password-hashed login panel
                            preventing unauthorized admin dashboard alterations.</p>
                    </div>
                </div>

                <div class="about-feature-card">
                    <div class="about-feature-icon">
                        <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                        </svg>
                    </div>
                    <div>
                        <h4 style="font-size: 1.05rem; margin-bottom: 0.25rem; color: var(--text-primary);">Project
                            Tracking</h4>
                        <p style="font-size: 0.85rem; color: var(--text-secondary);">Track development stages from
                            planning, through construction, up to handover stage.</p>
                    </div>
                </div>

                <div class="about-feature-card">
                    <div class="about-feature-icon">
                        <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                        </svg>
                    </div>
                    <div>
                        <h4 style="font-size: 1.05rem; margin-bottom: 0.25rem; color: var(--text-primary);">Unified
                            Bookings</h4>
                        <p style="font-size: 0.85rem; color: var(--text-secondary);">Register and reserve specific
                            properties for prospective clients and log down payments.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- CONTACT SECTION -->
    <section class="landing-section" id="contact">
        <div class="section-header">
            <h2 class="section-title">Get in <span>Touch</span></h2>
            <p class="section-subtitle">Reach out to our customer care or leave an inquiry message.</p>
        </div>

        <div class="contact-container">
            <div class="contact-info">
                <div>
                    <h3 class="contact-info-heading">Contact Details</h3>
                    <p style="font-size: 0.95rem; margin-bottom: 1.5rem;">Have questions about our project directories
                        or properties? Write to us, and our representative will respond within 24 hours.</p>
                </div>

                <div class="contact-info-list">
                    <div class="contact-info-item">
                        <div class="contact-icon-wrapper">
                            <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M3 5a2 2 0 012-2h3.28a1 1 0 01.94.725l.548 2.2a1 1 0 01-.321.988l-1.305.98a10.582 10.582 0 004.872 4.872l.98-1.305a1 1 0 01.988-.321l2.2.548a1 1 0 01.725.94V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                            </svg>
                        </div>
                        <div class="contact-info-text">
                            <h4>Phone Support</h4>
                            <p>+91 98765 43210</p>
                        </div>
                    </div>

                    <div class="contact-info-item">
                        <div class="contact-icon-wrapper">
                            <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                            </svg>
                        </div>
                        <div class="contact-info-text">
                            <h4>Email Queries</h4>
                            <p>support@estateflow.com</p>
                        </div>
                    </div>

                    <div class="contact-info-item">
                        <div class="contact-icon-wrapper">
                            <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                        </div>
                        <div class="contact-info-text">
                            <h4>Office HQ</h4>
                            <p>Rajkot</p>
                        </div>
                    </div>
                </div>
            </div>

            <div>
                <?php if ($contact_submitted): ?>
                    <div
                        style="background: rgba(16, 185, 129, 0.12); border: 1px solid rgba(16, 185, 129, 0.2); padding: 1.5rem; border-radius: var(--radius-sm); color: #34d399; margin-bottom: 2rem;">
                        <h4 style="margin-bottom: 0.5rem; font-family: var(--font-heading);">Message Submitted Successfully!
                        </h4>
                        <p style="color: var(--text-secondary); font-size: 0.9rem;">Thank you,
                            <strong><?php echo $contact_name; ?></strong>. Your inquiry has been logged, and our team will
                            get in touch with you shortly.</p>
                    </div>
                <?php endif; ?>

                <form action="#contact" method="POST" style="display: flex; flex-direction: column; gap: 1.5rem;">
                    <input type="hidden" name="contact_submit" value="1">

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 0.5rem;">
                        <label for="name"
                            style="font-size: 0.9rem; font-weight: 500; color: var(--text-secondary);">Your Name</label>
                        <input type="text" id="name" name="name" class="form-control" placeholder=" " required
                            style="width: 100%;">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 0.5rem;">
                        <label for="email"
                            style="font-size: 0.9rem; font-weight: 500; color: var(--text-secondary);">Email
                            Address</label>
                        <input type="email" id="email" name="email" class="form-control" placeholder=" " required
                            style="width: 100%;">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 0.5rem;">
                        <label for="message"
                            style="font-size: 0.9rem; font-weight: 500; color: var(--text-secondary);">Message
                            Inquiry</label>
                        <textarea id="message" name="message" class="form-control" rows="5" placeholder=" " required
                            style="width: 100%; resize: vertical;"></textarea>
                    </div>

                    <button type="submit" class="landing-btn landing-btn-register"
                        style="padding: 0.75rem 1.5rem; align-self: flex-start; border: none; font-size: 0.95rem;">
                        Send Inquiry Message
                    </button>
                </form>
            </div>
        </div>
    </section>

    <!-- LANDING FOOTER -->
    <footer class="landing-footer">
        <div class="footer-grid">
            <!-- Brand Section -->
            <div class="footer-brand">
                <a href="#home" class="landing-logo" style="margin-bottom: 1.25rem;">
                    <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 2L2 7V17L12 22L22 17V7L12 2Z" />
                    </svg>
                    <span>EstateFlow</span>
                </a>
                <p class="footer-brand-desc">
                    A comprehensive enterprise portal designed to streamline real estate developments, project tracking,
                    listings, and client bookings in a centralized, secure interface.
                </p>
                <div class="footer-socials">
                    <a href="#" aria-label="Facebook">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z" />
                        </svg>
                    </a>

                    <a href="#" aria-label="Instagram">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <rect x="2" y="2" width="20" height="20" rx="5" ry="5" />
                            <path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z" />
                            <line x1="17.5" y1="6.5" x2="17.51" y2="6.5" />
                        </svg>
                    </a>
                    <a href="#" aria-label="LinkedIn">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6z" />
                            <rect x="2" y="9" width="4" height="12" />
                            <circle cx="4" cy="4" r="2" />
                        </svg>
                    </a>
                </div>
            </div>

            <!-- Quick Links -->
            <div class="footer-links-col">
                <h3>Navigation</h3>
                <ul>
                    <li><a href="#home">Home</a></li>
                    <li><a href="#about">About System</a></li>
                    <li><a href="#contact">Get In Touch</a></li>
                    <li><a href="views/login.php">Portal Login</a></li>
                    <li><a href="views/register.php">Create Account</a></li>
                </ul>
            </div>

            <!-- System Modules -->
            <div class="footer-links-col">
                <h3>Modules</h3>
                <ul>
                    <li><a href="views/login.php">Properties Directory</a></li>
                    <li><a href="views/login.php">Booking Management</a></li>
                    <li><a href="views/login.php">Builder Catalog</a></li>
                    <li><a href="views/login.php">Project Schemes</a></li>
                    <li><a href="views/login.php">Analytics Dashboard</a></li>
                </ul>
            </div>

            <!-- Contact info -->
            <div class="footer-links-col">
                <h3>Contact HQ</h3>
                <ul class="footer-contact-info">
                    <li>
                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <path
                                d="M3 5a2 2 0 012-2h3.28a1 1 0 01.94.725l.548 2.2a1 1 0 01-.321.988l-1.305.98a10.582 10.582 0 004.872 4.872l.98-1.305a1 1 0 01.988-.321l2.2.548a1 1 0 01.725.94V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                        </svg>
                        <span>+91 98765 43210</span>
                    </li>
                    <li>
                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <path
                                d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                        </svg>
                        <span style="word-break: break-all;">support@estateflow.com</span>
                    </li>
                    <li>
                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <path
                                d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                            <path d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span>Rajkot, Gujarat</span>
                    </li>
                </ul>
            </div>
        </div>

        <div class="footer-bottom">
            <p>&copy; <?php echo date('Y'); ?> EstateFlow. All rights reserved.</p>
        </div>
    </footer>

    <!-- Mobile Navigation -->
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const menuToggle = document.getElementById('mobile-menu-toggle');
            const navLinks = document.getElementById('landing-nav-links');
            const navLinksItems = document.querySelectorAll('.landing-nav-link');

            // class on hamburger click
            menuToggle.addEventListener('click', (e) => {
                e.stopPropagation();
                navLinks.classList.toggle('active');
            });

            // Close mobile menu when clicking outside
            document.addEventListener('click', (e) => {
                if (navLinks.classList.contains('active') && !navLinks.contains(e.target) && e.target !== menuToggle) {
                    navLinks.classList.remove('active');
                }
            });

            // Close mobile menu when a nav link is clicked
            navLinksItems.forEach(link => {
                link.addEventListener('click', () => {
                    navLinks.classList.remove('active');
                });
            });
        });
    </script>
</body>

</html>