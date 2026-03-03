<?php
// admin/includes/auth.php
session_start();

// Database connection
require_once dirname(__DIR__, 2) . '/db_config.php';

// Admin credentials (change these)
define('ADMIN_USERNAME', 'admin');
define('ADMIN_PASSWORD', 'admin123');

// Check if logged in
if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: login.php");
    exit;
}

// Get current page for active menu
$current_page = basename($_SERVER['PHP_SELF']);
?>