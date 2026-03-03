<?php
require_once '../config/init.php';

// Clear all session variables
$_SESSION = array();

// If it's desired to kill the session, also delete the session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Destroy the session
session_destroy();

// Clear remember me cookies from browser
setcookie('remember_email', '', time() - 3600, '/', '', true, true);
setcookie('remember_token', '', time() - 3600, '/', '', true, true);

// Clear remember token from database if user was logged in
if (isset($user_id)) {
    global $db;
    $stmt = $db->conn->prepare("UPDATE users SET remember_token = NULL, token_expiry = NULL WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
}

// Redirect to login page
header('Location: login.php?logout=1');
exit();
?>