<?php
require_once '../config/init.php';

// Redirect if already logged in
if (isLoggedIn()) {
    if (isAdmin()) {
        header('Location: ../admin/index.php');
    } else {
        header('Location: ../user/index.php');
    }
    exit();
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    if (empty($name)) $errors[] = "Name is required";
    if (empty($email)) $errors[] = "Email is required";
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email format";

    if (empty($password)) $errors[] = "Password is required";
    elseif (strlen($password) < 6) $errors[] = "Password must be at least 6 characters";

    if ($password !== $confirm_password) $errors[] = "Passwords do not match";

    // Check existing email
    $stmt = $db->conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) $errors[] = "Email already registered";

    if (empty($errors)) {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $db->conn->prepare("INSERT INTO users (name, email, password) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $name, $email, $hashed_password);
        if ($stmt->execute()) {
            echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
            <script>
            Swal.fire({
                icon: 'success',
                title: 'Registration Successful!',
                text: 'Your account has been created. Please wait for admin approval.',
                confirmButtonColor: '#8b5fbf'
            }).then(() => { window.location.href = 'login.php'; });
            </script>";
            exit();
        } else $errors[] = "Registration failed. Please try again.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register </title>

<!-- Tailwind CSS -->
<script src="https://cdn.tailwindcss.com"></script>
<!-- Font Awesome -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<!-- SweetAlert2 -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">

<style>
    body { font-family: 'Inter', sans-serif; }
    [data-theme="dark"] { background: #0f172a; color: #f1f5f9; }
</style>
</head>
<body class="min-h-screen flex items-center justify-center bg-gradient-to-br from-purple-500 to-indigo-700 p-4">

<div class="w-full max-w-md">
    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-lg overflow-hidden border border-gray-200 dark:border-gray-700">
        <div class="p-6 text-center relative bg-gradient-to-r from-purple-600 to-indigo-700 text-white">
            <div class="flex items-center justify-center gap-2 mb-2">
                <div class="w-10 h-10 flex items-center justify-center bg-white/20 rounded-lg">
                    <i class="fas fa-crown"></i>
                </div>
            </div>
            <p class="text-sm opacity-90">Create Your Account</p>
        </div>
        <div class="p-6">
            <?php if (!empty($errors)): ?>
            <div class="bg-red-100 text-red-700 p-4 rounded mb-4">
                <ul class="list-disc list-inside">
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>

            <form method="POST" id="registerForm" class="space-y-4">
                <div class="relative">
                    <i class="fas fa-user absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                    <input type="text" name="name" id="name" placeholder="Full Name" required
                        class="w-full pl-10 pr-3 py-2 rounded border border-gray-300 focus:border-purple-500 focus:ring focus:ring-purple-200 dark:bg-gray-700 dark:border-gray-600 dark:text-white"
                        value="<?= isset($_POST['name']) ? htmlspecialchars($_POST['name']) : '' ?>">
                </div>

                <div class="relative">
                    <i class="fas fa-envelope absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                    <input type="email" name="email" id="email" placeholder="Email Address" required
                        class="w-full pl-10 pr-3 py-2 rounded border border-gray-300 focus:border-purple-500 focus:ring focus:ring-purple-200 dark:bg-gray-700 dark:border-gray-600 dark:text-white"
                        value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>">
                </div>

                <div class="relative">
                    <i class="fas fa-lock absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                    <input type="password" name="password" id="password" placeholder="Password" required
                        class="w-full pl-10 pr-10 py-2 rounded border border-gray-300 focus:border-purple-500 focus:ring focus:ring-purple-200 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    <button type="button" id="passwordToggle" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400">
                        <i class="fas fa-eye"></i>
                    </button>
                    <div class="h-1 rounded bg-gray-300 mt-1 overflow-hidden">
                        <div id="passwordStrengthBar" class="h-full w-0 bg-red-500 transition-all"></div>
                    </div>
                </div>

                <div class="relative">
                    <i class="fas fa-lock absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                    <input type="password" name="confirm_password" id="confirm_password" placeholder="Confirm Password" required
                        class="w-full pl-10 pr-10 py-2 rounded border border-gray-300 focus:border-purple-500 focus:ring focus:ring-purple-200 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    <button type="button" id="confirmPasswordToggle" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400">
                        <i class="fas fa-eye"></i>
                    </button>
                    <div id="passwordMatch" class="text-sm mt-1"></div>
                </div>

                <div class="flex items-center">
                    <input type="checkbox" id="agreeTerms" class="mr-2">
                    <label for="agreeTerms" class="text-sm">I agree to the <a href="#" class="text-purple-600">Terms of Service</a> and <a href="#" class="text-purple-600">Privacy Policy</a></label>
                </div>

                <button type="submit" class="w-full py-2 rounded bg-gradient-to-r from-purple-600 to-indigo-700 text-white font-semibold hover:shadow-lg transition-all flex items-center justify-center gap-2">
                    <i class="fas fa-user-plus"></i> Create Account
                </button>

                <p class="text-center text-sm text-gray-500 dark:text-gray-400 mt-4">Already have an account? <a href="login.php" class="text-purple-600">Login here</a></p>
            </form>
        </div>
    </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>
<script>
const themeToggle = document.createElement('button');
themeToggle.className = 'fixed top-5 right-5 w-12 h-12 rounded-full bg-white dark:bg-gray-800 flex items-center justify-center shadow-lg';
themeToggle.innerHTML = '<i class="fas fa-moon"></i>';
document.body.appendChild(themeToggle);

// Theme toggle
themeToggle.addEventListener('click', () => {
    const theme = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', theme);
    localStorage.setItem('theme', theme);
    themeToggle.innerHTML = theme === 'dark' ? '<i class="fas fa-sun"></i>' : '<i class="fas fa-moon"></i>';
});

// Load saved theme
document.documentElement.setAttribute('data-theme', localStorage.getItem('theme') || 'light');

// Password toggle
const pwInput = document.getElementById('password');
const pwToggle = document.getElementById('passwordToggle');
pwToggle.addEventListener('click', () => {
    const type = pwInput.type === 'password' ? 'text' : 'password';
    pwInput.type = type;
    pwToggle.innerHTML = type === 'password' ? '<i class="fas fa-eye"></i>' : '<i class="fas fa-eye-slash"></i>';
});

const cpwInput = document.getElementById('confirm_password');
const cpwToggle = document.getElementById('confirmPasswordToggle');
cpwToggle.addEventListener('click', () => {
    const type = cpwInput.type === 'password' ? 'text' : 'password';
    cpwInput.type = type;
    cpwToggle.innerHTML = type === 'password' ? '<i class="fas fa-eye"></i>' : '<i class="fas fa-eye-slash"></i>';
});

// Password strength
pwInput.addEventListener('input', () => {
    const val = pwInput.value;
    let strength = 0;
    if (val.length >= 6) strength++;
    if (/[A-Z]/.test(val)) strength++;
    if (/[a-z]/.test(val)) strength++;
    if (/[0-9]/.test(val)) strength++;
    if (/[^A-Za-z0-9]/.test(val)) strength++;
    const bar = document.getElementById('passwordStrengthBar');
    bar.className = 'h-full transition-all';
    if (strength <= 2) { bar.classList.add('bg-red-500'); bar.style.width = '33%'; }
    else if (strength <= 4) { bar.classList.add('bg-yellow-400'); bar.style.width = '66%'; }
    else { bar.classList.add('bg-green-500'); bar.style.width = '100%'; }
});

// Password match
cpwInput.addEventListener('input', () => {
    const match = cpwInput.value === pwInput.value && cpwInput.value !== '';
    const msg = document.getElementById('passwordMatch');
    msg.textContent = match ? 'Passwords match' : 'Passwords do not match';
    msg.className = match ? 'text-green-500 text-sm mt-1' : 'text-red-500 text-sm mt-1';
});

// Form submit validation
document.getElementById('registerForm').addEventListener('submit', function(e) {
    const agree = document.getElementById('agreeTerms').checked;
    if (!agree) {
        e.preventDefault();
        Swal.fire({
            icon: 'warning',
            title: 'Terms Required',
            text: 'Please agree to Terms of Service and Privacy Policy.',
            confirmButtonColor: '#8b5fbf'
        });
    }
    if (pwInput.value !== cpwInput.value) {
        e.preventDefault();
        Swal.fire({
            icon: 'error',
            title: 'Password Mismatch',
            text: 'Passwords do not match.',
            confirmButtonColor: '#8b5fbf'
        });
    }
});
</script>
</body>
</html>
