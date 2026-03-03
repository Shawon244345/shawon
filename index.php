<?php
require_once 'config/init.php';

// Redirect if already logged in
if (isLoggedIn()) {
    $redirectUrl = isAdmin() ? '../admin/index.php' : '../user/index.php';
    // PHP header redirect
    header("Location: $redirectUrl");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Redirecting...</title>
    <script>
        // Instant JS redirect as a fallback
        window.location.href = "<?php echo isLoggedIn() ? (isAdmin() ? '../admin/index.php' : '../user/index.php') : 'auth/login.php'; ?>";
    </script>
</head>
<body>
    <p>If you are not redirected automatically, <a href="<?php echo isLoggedIn() ? (isAdmin() ? '../admin/index.php' : '../user/index.php') : 'auth/login.php'; ?>">click here</a>.</p>
</body>
</html>
