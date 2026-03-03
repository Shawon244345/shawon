<?php
require_once '../config/init.php';

// Fetch site settings
$settings = $db->conn->query("SELECT * FROM settings LIMIT 1")->fetch_assoc();

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: ' . (isAdmin() ? '../admin/index.php' : '../user/index.php'));
    exit();
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $remember_me = isset($_POST['remember_me']);

    if (empty($email) || empty($password)) {
        $errors[] = "Email and password are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    if (empty($errors)) {
        $stmt = $db->conn->prepare("SELECT id, name, password, role, is_active FROM users WHERE email=? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password'])) {
                if ($user['is_active']) {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_name'] = $user['name'];
                    $_SESSION['user_role'] = $user['role'];
                    session_regenerate_id(true);

                    if ($remember_me) {
                        $token = bin2hex(random_bytes(32));
                        $expiry = time() + 30*24*60*60;
                        $update = $db->conn->prepare("UPDATE users SET remember_token=?, token_expiry=? WHERE id=?");
                        $update->bind_param("sii", $token, $expiry, $user['id']);
                        $update->execute();
                        setcookie('remember_email', $email, $expiry, '/', '', isset($_SERVER['HTTPS']), true);
                        setcookie('remember_token', $token, $expiry, '/', '', isset($_SERVER['HTTPS']), true);
                    }

                    header('Location: ' . ($user['role']==='admin' ? '../admin/index.php' : '../user/index.php'));
                    exit();
                } else {
                    $errors[] = "Your account is not activated yet.";
                }
            } else {
                $errors[] = "Invalid email or password.";
            }
        } else {
            $errors[] = "Invalid email or password.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login - <?= htmlspecialchars($settings['name']) ?></title>
<style>
    * { box-sizing: border-box; font-family: system-ui, -apple-system, BlinkMacSystemFont, sans-serif; }
    body { margin:0; min-height:100vh; background:linear-gradient(135deg,#0f0f0f,#1c1c1c); display:flex; align-items:center; justify-content:center; color:#fff; }
    .card { width:100%; max-width:420px; background:#111; padding:32px; border-radius:14px; box-shadow:0 20px 50px rgba(0,0,0,.5); animation:fadeUp .5s ease; }
    @keyframes fadeUp { from{opacity:0;transform:translateY(10px);} to{opacity:1;transform:translateY(0);} }
    h2 { margin-bottom:10px; font-size:26px; text-align:center; }
    p.sub { margin-bottom:24px; color:#aaa; font-size:14px; text-align:center; }
    input { width:100%; padding:14px; border-radius:8px; border:1px solid #333; background:#000; color:#fff; font-size:15px; margin-bottom:16px; }
    input:focus { outline:none; border-color:#fff; }
    button { width:100%; padding:14px; border:none; border-radius:8px; background:#fff; color:#000; font-weight:600; cursor:pointer; transition:.2s; }
    button:hover { background:#ddd; }
    .alert { padding:12px; border-radius:8px; margin-bottom:16px; font-size:14px; }
    .error { background:#2b0000; color:#ff9b9b; border:1px solid #500; }
    .success { background:#002b18; color:#7dffc2; border:1px solid #064; }
    .link { text-align:right; margin-bottom:16px; font-size:13px; }
    .link a { color:#7dffc2; text-decoration:none; }
    @media (max-width:480px){.card{margin:16px;padding:24px;}}
</style>
</head>
<body>

<div class="card">
    <h2>Welcome Back</h2>
    <p class="sub">Sign in to continue</p>

    <?php foreach ($errors as $e): ?>
        <div class="alert error"><?= htmlspecialchars($e) ?></div>
    <?php endforeach; ?>

    <form method="POST" autocomplete="off">
        <input type="email" name="email" placeholder="Email" value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>" required>
        <input type="password" name="password" placeholder="Password" required>
        <div class="link"><a href="forgot-password.php">Forgot password?</a></div>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:16px;">
            <input type="checkbox" name="remember_me" <?= isset($_POST['remember_me']) ? 'checked' : '' ?>>
            Remember me
        </label>
        <button type="submit">Sign In</button>
    </form>

    <div class="link" style="text-align:center; margin-top:12px;">
        Don't have an account? <a href="register.php">Request Access</a>
    </div>
</div>

</body>
</html>
