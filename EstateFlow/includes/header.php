<?php
/**
 * Real Estate Project Management System - Main Header Layout
 */

// Dynamically calculate the application base URL
$script_path = str_replace('\\', '/', $_SERVER['SCRIPT_NAME']);
$base_dir = '/';
if (preg_match('/^(.*?)\/(views|actions|config|includes)/', $script_path, $matches)) {
    $base_dir = $matches[1] . '/';
} else {
    $base_dir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/';
}
$base_dir = str_replace('//', '/', $base_dir);
if (substr($base_dir, -1) !== '/') {
    $base_dir .= '/';
}
if (!defined('BASE_URL')) {
    define('BASE_URL', $base_dir);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="College Final Year Project - Real Estate Project Management System">
    <title>Real Estate Project Management System</title>
    
    <!-- Core Stylesheet -->
    <link rel="icon" type="image/svg+xml" href="<?php echo BASE_URL; ?>assets/images/favicon.svg">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/style.css">
</head>
<body>
    <div class="app-container">
        <!-- Sidebar Navigation -->
        <?php include_once __DIR__ . '/sidebar.php'; ?>
        
        <div class="main-content">
            <!-- Header -->
            <header class="top-header">
                <div class="header-left">
                    <button class="btn btn-secondary btn-icon" id="mobile-sidebar-toggle" style="display: none;">
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                        </svg>
                    </button>
                    <h3 style="font-weight: 600;">Real Estate Project Management System</h3>
                </div>
            </header>
            
            <style>
                @media (max-width: 1024px) {
                    #mobile-sidebar-toggle {
                        display: inline-flex !important;
                    }
                }
            </style>
