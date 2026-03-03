<?php
session_start();
require_once 'database.php';

// Create database connection
$db = new Database();

// Function to generate order number
function generateOrderNumber() {
    return 'ORD' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
}

// Auto-login from remember me cookies (persistent session)
if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember_email']) && isset($_COOKIE['remember_token'])) {
    $email = $_COOKIE['remember_email'];
    $token = $_COOKIE['remember_token'];
    $current_time = time();
    
    global $db;
    $stmt = $db->conn->prepare("SELECT * FROM users WHERE email = ? AND remember_token = ? AND is_active = 1");
    $stmt->bind_param("ss", $email, $token);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    if ($user) {
        // Check if token has expired (optional - remove for truly persistent sessions)
        // For persistent "never logout" functionality, you might want to remove token_expiry check
        if (!isset($user['token_expiry']) || $user['token_expiry'] > $current_time || $user['token_expiry'] == 0) {
            // Set session variables
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_role'] = $user['role'];
            
            // Set cookie to expire far in the future (10 years for "never" logout)
            $expiry = time() + (10 * 365 * 24 * 60 * 60); // 10 years
            setcookie('remember_email', $email, $expiry, '/', '', isset($_SERVER['HTTPS']), true);
            setcookie('remember_token', $token, $expiry, '/', '', isset($_SERVER['HTTPS']), true);
            
            // Option 1: Set token_expiry to NULL or 0 for never expire
            // $update_stmt = $db->conn->prepare("UPDATE users SET token_expiry = NULL WHERE id = ?");
            
            // Option 2: Extend token expiry by 1 year each time
            $update_expiry = time() + (365 * 24 * 60 * 60); // 1 year from now
            $update_stmt = $db->conn->prepare("UPDATE users SET token_expiry = ? WHERE id = ?");
            $update_stmt->bind_param("ii", $update_expiry, $user['id']);
            $update_stmt->execute();
            
            // Regenerate session ID for security
            session_regenerate_id(true);
            
            // Set session cookie to expire when browser closes
            // but we have persistent cookies to restore it
            if (isset($_COOKIE[session_name()])) {
                setcookie(session_name(), $_COOKIE[session_name()], 0, '/');
            }
        } else {
            // Clear expired cookies
            setcookie('remember_email', '', time() - 3600, '/');
            setcookie('remember_token', '', time() - 3600, '/');
        }
    } else {
        // Clear invalid cookies
        setcookie('remember_email', '', time() - 3600, '/');
        setcookie('remember_token', '', time() - 3600, '/');
    }
}

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Check if user is admin
function isAdmin() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] == 'admin';
}

// Check if user is a normal user
function isUser() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] == 'user';
}

// Redirect if not logged in
function requireLogin() {
    if (!isLoggedIn()) {
        $_SESSION['redirect_url'] = $_SERVER['REQUEST_URI'];
        header('Location: ../auth/login.php');
        exit();
    }
}

// Redirect if not admin (or not allowed)
function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        header('Location: /404.php'); // redirect to root 404 page
        exit();
    }
}

// Redirect if not normal user
function requireUser() {
    requireLogin();
    if (!isUser()) {
        header('Location: /404.php'); // redirect to root 404 page
        exit();
    }
}

// Get user data
function getUserData($user_id = null) {
    global $db;
    if (!$user_id && isset($_SESSION['user_id'])) {
        $user_id = $_SESSION['user_id'];
    }
    
    if ($user_id) {
        $stmt = $db->conn->prepare("SELECT id, name, email, phone, role, is_active, created_at FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }
    return null;
}

// CSRF Protection Functions
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCSRFToken($token) {
    if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        // Optional: Regenerate token on failure
        unset($_SESSION['csrf_token']);
        return false;
    }
    return true;
}

// Input sanitization
function sanitizeInput($input) {
    global $db;
    if (is_array($input)) {
        return array_map('sanitizeInput', $input);
    }
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

// Flash message system
function setFlashMessage($type, $message) {
    $_SESSION['flash_messages'][] = [
        'type' => $type,
        'message' => $message
    ];
}

function getFlashMessages() {
    if (isset($_SESSION['flash_messages'])) {
        $messages = $_SESSION['flash_messages'];
        unset($_SESSION['flash_messages']);
        return $messages;
    }
    return [];
}

// Logout function
function logout() {
    global $db;
    
    // Clear remember token from database
    if (isset($_SESSION['user_id'])) {
        $stmt = $db->conn->prepare("UPDATE users SET remember_token = NULL, token_expiry = NULL WHERE id = ?");
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
    }
    
    // Clear all session variables
    $_SESSION = array();
    
    // Destroy session cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    // Destroy the session
    session_destroy();
    
    // Clear remember me cookies
    setcookie('remember_email', '', time() - 3600, '/');
    setcookie('remember_token', '', time() - 3600, '/');
}

// Check if user has permission
function hasPermission($permission) {
    if (!isLoggedIn()) return false;
    
    $user_role = $_SESSION['user_role'];
    
    // Define role permissions
    $permissions = [
        'admin' => ['manage_users', 'manage_products', 'manage_orders', 'view_reports', 'manage_settings'],
        'user' => ['view_products', 'place_orders', 'view_own_orders', 'update_profile']
    ];
    
    return isset($permissions[$user_role]) && in_array($permission, $permissions[$user_role]);
}

// Redirect to previous page after login
function redirectAfterLogin() {
    if (isset($_SESSION['redirect_url'])) {
        $url = $_SESSION['redirect_url'];
        unset($_SESSION['redirect_url']);
        header("Location: $url");
        exit();
    }
    
    // Default redirect based on role
    if (isAdmin()) {
        header('Location: ../admin/index.php');
    } elseif (isUser()) {
        header('Location: ../user/index.php');
    }
    exit();
}

// Get site settings
function getSiteSettings() {
    global $db;
    static $settings = null;
    
    if ($settings === null) {
        $result = $db->conn->query("SELECT * FROM settings LIMIT 1");
        $settings = $result->fetch_assoc() ?: [];
    }
    
    return $settings;
}

// Generate secure token for various purposes
function generateSecureToken($length = 32) {
    return bin2hex(random_bytes($length));
}

// Validate email format
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Check if request is AJAX
function isAjaxRequest() {
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';
}

// JSON response helper
function jsonResponse($data, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit();
}

// Error handler
function handleError($error, $log = true) {
    if ($log) {
        // Log error to file (implement your logging system)
        $log_message = date('Y-m-d H:i:s') . " - " . $error . "\n";
        file_put_contents('../logs/errors.log', $log_message, FILE_APPEND);
    }
    
    // In development, show error
    if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
        die("Error: " . htmlspecialchars($error));
    }
    
    // In production, show generic error
    setFlashMessage('error', 'An error occurred. Please try again.');
    header('Location: ../error.php');
    exit();
}

// PWA Configuration
define('PWA_ENABLED', true);
define('PWA_CACHE_VERSION', 'v1');
define('PWA_OFFLINE_ENABLED', true);
define('PWA_BACKGROUND_SYNC', true);

// Environment Configuration
define('ENVIRONMENT', 'development'); // Change to 'production' when deploying

// Security Headers (only in production)
if (ENVIRONMENT === 'production') {
    header("X-Frame-Options: DENY");
    header("X-Content-Type-Options: nosniff");
    header("X-XSS-Protection: 1; mode=block");
    header("Referrer-Policy: strict-origin-when-cross-origin");
    
    // Force HTTPS in production
    if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === "off") {
        $redirect_url = "https://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
        header("Location: $redirect_url");
        exit();
    }
}

// Error reporting based on environment
if (ENVIRONMENT === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
    ini_set('error_log', '../logs/php_errors.log');
}

// Timezone setting
date_default_timezone_set('UTC');

// Check for maintenance mode
if (file_exists('../maintenance.lock')) {
    http_response_code(503);
    include '../maintenance.php';
    exit();
}

// Database connection check
if (!$db->conn || $db->conn->connect_error) {
    handleError("Database connection failed: " . ($db->conn ? $db->conn->connect_error : "Unknown error"));
}
?>