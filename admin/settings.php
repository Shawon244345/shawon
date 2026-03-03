<?php
require_once '../config/init.php';
requireAdmin();
requireLogin();

$page_title = "Settings";
$active_menu = "settings";

// Fetch current settings
$settings = $db->conn->query("SELECT * FROM settings LIMIT 1")->fetch_assoc();

// Handle form submit
if (isset($_POST['save_settings'])) {

    $courier_base_url   = $db->conn->real_escape_string($_POST['courier_base_url']);
    $api_key            = $db->conn->real_escape_string($_POST['api_key']);
    $api_secret         = $db->conn->real_escape_string($_POST['api_secret']);
    $fraud_url          = $db->conn->real_escape_string($_POST['fraud_url']);
    $name               = $db->conn->real_escape_string($_POST['name']);
    $whatsapp_message   = $db->conn->real_escape_string($_POST['whatsapp_message']);

    // Logo upload
    $logo_path = $settings['logo'] ?? '';

    if (isset($_FILES['logo']) && $_FILES['logo']['error'] === 0) {
        $allowed = ['jpg','jpeg','png','gif','webp','svg'];
        $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));

        if (in_array($ext, $allowed)) {

            if (!empty($logo_path) && file_exists('../' . $logo_path)) {
                unlink('../' . $logo_path);
            }

            if (!is_dir('../uploads/')) {
                mkdir('../uploads/', 0755, true);
            }

            $filename = 'uploads/logo_' . time() . '.' . $ext;
            if (move_uploaded_file($_FILES['logo']['tmp_name'], '../' . $filename)) {
                $logo_path = $filename;
            }
        }
    }

    if ($settings) {
        $stmt = $db->conn->prepare("
            UPDATE settings SET 
                courier_base_url = ?, 
                api_key = ?, 
                api_secret = ?, 
                fraud_url = ?, 
                name = ?, 
                whatsapp_message = ?, 
                logo = ?, 
                updated_at = NOW()
            WHERE id = ?
        ");

        $stmt->bind_param(
            "sssssssi",
            $courier_base_url,
            $api_key,
            $api_secret,
            $fraud_url,
            $name,
            $whatsapp_message,
            $logo_path,
            $settings['id']
        );
    } else {
        $stmt = $db->conn->prepare("
            INSERT INTO settings 
            (courier_base_url, api_key, api_secret, fraud_url, name, whatsapp_message, logo)
            VALUES (?,?,?,?,?,?,?)
        ");

        $stmt->bind_param(
            "sssssss",
            $courier_base_url,
            $api_key,
            $api_secret,
            $fraud_url,
            $name,
            $whatsapp_message,
            $logo_path
        );
    }

    if ($stmt->execute()) {
        echo "
        <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
        <script>
            Swal.fire({
                icon: 'success',
                title: 'Settings Updated',
                text: 'Everything saved successfully!',
                timer: 2000,
                showConfirmButton: false,
                background: '#10b981',
                color: '#fff'
            }).then(() => window.location.reload());
        </script>";
    } else {
        echo "
        <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
        <script>
            Swal.fire({
                icon: 'error',
                title: 'Failed!',
                text: 'Something went wrong.',
                background: '#ef4444',
                color: '#fff'
            });
        </script>";
    }
}

// Safe values
$courier_base_url = $settings['courier_base_url'] ?? '';
$api_key = $settings['api_key'] ?? '';
$api_secret = $settings['api_secret'] ?? '';
$fraud_url = $settings['fraud_url'] ?? '';
$name = $settings['name'] ?? 'Courier Management System';
$whatsapp_message = $settings['whatsapp_message'] ?? '';
$logo = $settings['logo'] ?? '';
?>

<?php include '../includes/header.php'; ?>

<div class="container mx-auto px-4 py-6 max-w-3xl">

    <h1 class="text-2xl font-bold mb-6 text-gray-800"><?= $page_title ?></h1>

    <form method="POST" enctype="multipart/form-data" class="bg-white shadow rounded-lg p-6 space-y-4">

        <!-- System Name -->
        <div>
            <label class="block font-medium text-gray-600 mb-1">System Name</label>
            <input type="text" name="name" value="<?= htmlspecialchars($name) ?>" required
                class="w-full border rounded-lg px-3 py-2 focus:ring focus:ring-indigo-200">
        </div>

        <!-- Courier URL -->
        <div>
            <label class="block font-medium text-gray-600 mb-1">Courier Base URL</label>
            <input type="url" name="courier_base_url" value="<?= htmlspecialchars($courier_base_url) ?>" required
                class="w-full border rounded-lg px-3 py-2 focus:ring focus:ring-indigo-200">
        </div>

        <!-- API Key -->
        <div>
            <label class="block font-medium text-gray-600 mb-1">API Key</label>
            <input type="text" name="api_key" value="<?= htmlspecialchars($api_key) ?>" required
                class="w-full border rounded-lg px-3 py-2 focus:ring focus:ring-indigo-200">
        </div>

        <!-- API Secret -->
        <div>
            <label class="block font-medium text-gray-600 mb-1">API Secret</label>
            <input type="text" name="api_secret" value="<?= htmlspecialchars($api_secret) ?>" required
                class="w-full border rounded-lg px-3 py-2 focus:ring focus:ring-indigo-200">
        </div>

        <!-- Fraud URL -->
        <div>
            <label class="block font-medium text-gray-600 mb-1">Fraud URL</label>
            <input type="url" name="fraud_url" value="<?= htmlspecialchars($fraud_url) ?>"
                class="w-full border rounded-lg px-3 py-2 focus:ring focus:ring-indigo-200">
        </div>

        <!-- WhatsApp Message -->
        <div>
            <label class="block font-medium text-gray-600 mb-1">WhatsApp Message</label>
            <textarea name="whatsapp_message" rows="4"
                class="w-full border rounded-lg px-3 py-2 focus:ring focus:ring-indigo-200"
                placeholder="Hello! I want to place an order..."><?= htmlspecialchars($whatsapp_message) ?></textarea>
        </div>

        <!-- Logo -->
        <div>
            <label class="block font-medium text-gray-600 mb-2">Logo</label>
            <div class="flex items-center gap-4">
                <?php if ($logo && file_exists('../' . $logo)): ?>
                    <img src="../<?= $logo ?>" class="w-16 h-16 object-contain border rounded">
                <?php else: ?>
                    <div class="w-16 h-16 bg-gray-100 flex items-center justify-center rounded text-gray-400">No Logo</div>
                <?php endif; ?>
                <input type="file" name="logo" accept="image/*">
            </div>
        </div>

        <!-- Save -->
        <button type="submit" name="save_settings"
            class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-semibold py-2 rounded-lg transition">
            Save Settings
        </button>

    </form>
</div>

<?php include '../includes/footer.php'; ?>
