<?php
require_once '../config/init.php';

$errors = [];
$success = '';
$token = $_GET['token'] ?? '';

if (!$token) {
    $errors[] = "Invalid or missing reset token.";
} else {
    $stmt = $db->conn->prepare(
        "SELECT id, token_expiry FROM users 
         WHERE reset_token=? LIMIT 1"
    );
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows !== 1) {
        $errors[] = "Invalid reset link.";
    } else {
        $user = $result->fetch_assoc();
        if (strtotime($user['token_expiry']) < time()) {
            $errors[] = "Reset link expired.";
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($errors)) {
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters.";
    } elseif ($password !== $confirm) {
        $errors[] = "Passwords do not match.";
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);

        $update = $db->conn->prepare(
            "UPDATE users 
             SET password=?, reset_token=NULL, token_expiry=NULL 
             WHERE id=?"
        );
        $update->bind_param("si", $hash, $user['id']);
        $update->execute();

        $success = "Password updated successfully.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reset Password</title>

<style>
    * {
        box-sizing: border-box;
        font-family: system-ui, -apple-system, BlinkMacSystemFont, sans-serif;
    }

    body {
        margin: 0;
        min-height: 100vh;
        background: linear-gradient(135deg, #0c0c0c, #1a1a1a);
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
    }

    .card {
        width: 100%;
        max-width: 420px;
        background: #111;
        padding: 32px;
        border-radius: 14px;
        box-shadow: 0 20px 50px rgba(0,0,0,.55);
        animation: rise .5s ease;
    }

    @keyframes rise {
        from {opacity:0; transform: translateY(12px);}
        to {opacity:1; transform: translateY(0);}
    }

    h2 {
        margin: 0 0 10px;
        font-size: 26px;
    }

    p.sub {
        margin-bottom: 24px;
        color: #aaa;
        font-size: 14px;
    }

    input {
        width: 100%;
        padding: 14px;
        border-radius: 8px;
        border: 1px solid #333;
        background: #000;
        color: #fff;
        font-size: 15px;
        margin-bottom: 16px;
    }

    input:focus {
        outline: none;
        border-color: #fff;
    }

    button {
        width: 100%;
        padding: 14px;
        border: none;
        border-radius: 8px;
        background: #fff;
        color: #000;
        font-weight: 600;
        cursor: pointer;
        transition: .2s;
    }

    button:hover {
        background: #e5e5e5;
    }

    .alert {
        padding: 12px;
        border-radius: 8px;
        margin-bottom: 16px;
        font-size: 14px;
    }

    .error {
        background: #2a0000;
        color: #ff9b9b;
        border: 1px solid #500;
    }

    .success {
        background: #002b18;
        color: #7dffc2;
        border: 1px solid #064;
    }

    .footer {
        text-align: center;
        margin-top: 18px;
        font-size: 13px;
        color: #888;
    }

    .footer a {
        color: #fff;
        text-decoration: none;
    }

    @media (max-width: 480px) {
        .card {
            margin: 16px;
            padding: 24px;
        }
    }
</style>
</head>

<body>

<div class="card">
    <h2>Set new password</h2>
    <p class="sub">Strong password in. Old one out.</p>

    <?php foreach ($errors as $e): ?>
        <div class="alert error"><?= htmlspecialchars($e) ?></div>
    <?php endforeach; ?>

    <?php if ($success): ?>
        <div class="alert success"><?= htmlspecialchars($success) ?></div>
        <div class="footer">
            <a href="login.php">Go to login</a>
        </div>
    <?php elseif (empty($errors)): ?>
        <form method="POST">
            <input 
                type="password" 
                name="password" 
                placeholder="New password" 
                required
            >
            <input 
                type="password" 
                name="confirm_password" 
                placeholder="Confirm new password" 
                required
            >
            <button type="submit">Update password</button>
        </form>
    <?php endif; ?>
</div>

</body>
</html>
