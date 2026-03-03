<?php
require_once '../config/init.php';

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Enter a valid email address.";
    } else {
        $stmt = $db->conn->prepare(
            "SELECT id, name FROM users WHERE email=? AND is_active=1 LIMIT 1"
        );
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();

            $token  = bin2hex(random_bytes(32));
            $expiry = date('Y-m-d H:i:s', time() + 3600);

            $update = $db->conn->prepare(
                "UPDATE users SET reset_token=?, token_expiry=? WHERE id=?"
            );
            $update->bind_param("ssi", $token, $expiry, $user['id']);
            $update->execute();

            $resetLink = "https://app.egoluck.com/auth/reset-password.php?token=" . $token;

            $subject = "Reset Your Password";
            $message = "
                <p>Hey {$user['name']},</p>
                <p>You asked for a password reset. Click the button below:</p>
                <p>
                    <a href='{$resetLink}' 
                       style='padding:12px 20px;background:#111;color:#fff;
                       text-decoration:none;border-radius:6px;display:inline-block'>
                       Reset Password
                    </a>
                </p>
                <p>This link expires in 1 hour.</p>
                <p>If this wasn’t you, ignore this email.</p>
            ";

            $headers  = "MIME-Version: 1.0\r\n";
            $headers .= "Content-type:text/html;charset=UTF-8\r\n";
            $headers .= "From: no-reply@egoluck.com\r\n";

            if (mail($email, $subject, $message, $headers)) {
                $success = "Reset link sent. Check your inbox.";
            } else {
                $errors[] = "Email sending failed. Try again later.";
            }
        } else {
            $errors[] = "No active account found with this email.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Forgot Password</title>

<style>
    * {
        box-sizing: border-box;
        font-family: system-ui, -apple-system, BlinkMacSystemFont, sans-serif;
    }

    body {
        margin: 0;
        min-height: 100vh;
        background: linear-gradient(135deg, #0f0f0f, #1c1c1c);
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
        box-shadow: 0 20px 50px rgba(0,0,0,.5);
        animation: fadeUp .5s ease;
    }

    @keyframes fadeUp {
        from {opacity:0; transform: translateY(10px);}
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
        background: #ddd;
    }

    .alert {
        padding: 12px;
        border-radius: 8px;
        margin-bottom: 16px;
        font-size: 14px;
    }

    .error {
        background: #2b0000;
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
        margin-top: 20px;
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
    <h2>Forgot password?</h2>
    <p class="sub">No drama. Drop your email and we’ll fix it.</p>

    <?php foreach ($errors as $e): ?>
        <div class="alert error"><?= htmlspecialchars($e) ?></div>
    <?php endforeach; ?>

    <?php if ($success): ?>
        <div class="alert success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <form method="POST" autocomplete="off">
        <input 
            type="email" 
            name="email" 
            placeholder="you@example.com" 
            required
        >
        <button type="submit">Send reset link</button>
    </form>

    <div class="footer">
        Remembered your password?  
        <a href="login.php">Back to login</a>
    </div>
</div>

</body>
</html>
