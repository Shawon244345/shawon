<?php
require_once '../config/init.php';
requireAdmin();
requireLogin();

$page_title = "Settings";
$active_menu = "settings";

// Fetch current settings
$settings = $db->conn->query("SELECT * FROM settings LIMIT 1")->fetch_assoc();

// Handle form submission
if (isset($_POST['save_settings'])) {
    $courier_base_url = $db->conn->real_escape_string($_POST['courier_base_url']);
    $api_key = $db->conn->real_escape_string($_POST['api_key']);
    $api_secret = $db->conn->real_escape_string($_POST['api_secret']);
    $fraud_url = $db->conn->real_escape_string($_POST['fraud_url']);
    $name = $db->conn->real_escape_string($_POST['name']);

    // Handle logo upload
    $logo_path = $settings['logo'] ?? '';
    if (isset($_FILES['logo']) && $_FILES['logo']['error'] == 0) {
        $allowed = ['jpg','jpeg','png','gif','webp','svg'];
        $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
        
        if (in_array($ext, $allowed)) {
            if ($settings['logo'] && file_exists('../' . $settings['logo'])) {
                unlink('../' . $settings['logo']);
            }
            
            $filename = 'uploads/logo_' . time() . '.' . $ext;
            $upload_path = '../' . $filename;
            
            if (!is_dir('../uploads/')) {
                mkdir('../uploads/', 0755, true);
            }
            
            if (move_uploaded_file($_FILES['logo']['tmp_name'], $upload_path)) {
                $logo_path = $filename;
            }
        }
    }

    // Update or insert
    if ($settings) {
        $stmt = $db->conn->prepare("UPDATE settings SET courier_base_url=?, api_key=?, api_secret=?, fraud_url=?, name=?, logo=?, updated_at=NOW() WHERE id=?");
        $stmt->bind_param("ssssssi", $courier_base_url, $api_key, $api_secret, $fraud_url, $name, $logo_path, $settings['id']);
    } else {
        $stmt = $db->conn->prepare("INSERT INTO settings (courier_base_url, api_key, api_secret, fraud_url, name, logo) VALUES (?,?,?,?,?,?)");
        $stmt->bind_param("ssssss", $courier_base_url, $api_key, $api_secret, $fraud_url, $name, $logo_path);
    }

    if ($stmt->execute()) {
        echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
        <script>
            Swal.fire({
                icon: 'success',
                title: 'Settings Saved!',
                text: 'All settings have been updated successfully.',
                timer: 2000,
                showConfirmButton: false,
                background: '#10b981',
                color: 'white',
                iconColor: 'white'
            }).then(()=>{ window.location.reload(); });
        </script>";
    } else {
        echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
        <script>
            Swal.fire({
                icon: 'error',
                title: 'Error!',
                text: 'Failed to save settings. Please try again.',
                background: '#ef4444',
                color: 'white',
                iconColor: 'white'
            });
        </script>";
    }
}

// Safe variables for form
$courier_base_url = $settings['courier_base_url'] ?? '';
$api_key = $settings['api_key'] ?? '';
$api_secret = $settings['api_secret'] ?? '';
$fraud_url = $settings['fraud_url'] ?? '';
$name = $settings['name'] ?? 'Courier Management System';
$logo = $settings['logo'] ?? '';
?>


<?php include '../includes/header.php'; ?>

<style>
    .settings-container {
        max-width: 1200px;
        margin: 2rem auto;
        padding: 0 1rem;
    }

    .settings-header {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border-radius: 16px;
        padding: 2rem;
        margin-bottom: 2rem;
        color: white;
        position: relative;
        overflow: hidden;
        box-shadow: 0 10px 25px rgba(102, 126, 234, 0.3);
    }

    .settings-header::before {
        content: '';
        position: absolute;
        top: -50%;
        right: -20%;
        width: 400px;
        height: 400px;
        background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 70%);
        border-radius: 50%;
    }

    .settings-card {
        background: white;
        border-radius: 16px;
        padding: 2rem;
        margin-bottom: 2rem;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        border: 1px solid #e5e7eb;
        transition: all 0.3s ease;
    }

    .settings-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.12);
    }

    .card-title {
        font-size: 1.25rem;
        font-weight: 600;
        color: #1f2937;
        margin-bottom: 1.5rem;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding-bottom: 0.75rem;
        border-bottom: 2px solid #f3f4f6;
    }

    .card-title i {
        color: #8b5cf6;
        font-size: 1.5rem;
    }

    .form-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 1.5rem;
    }

    .form-group {
        margin-bottom: 1.5rem;
    }

    .form-label {
        display: block;
        font-size: 0.875rem;
        font-weight: 500;
        color: #374151;
        margin-bottom: 0.5rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .form-label i {
        color: #8b5cf6;
        font-size: 1rem;
    }

    .form-control {
        width: 100%;
        padding: 0.75rem 1rem;
        border: 1px solid #d1d5db;
        border-radius: 10px;
        font-size: 0.875rem;
        transition: all 0.2s ease;
        background: #f9fafb;
    }

    .form-control:focus {
        outline: none;
        border-color: #8b5cf6;
        box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.1);
        background: white;
    }

    .form-control::placeholder {
        color: #9ca3af;
    }

    .file-upload-area {
        border: 2px dashed #d1d5db;
        border-radius: 10px;
        padding: 2rem;
        text-align: center;
        cursor: pointer;
        transition: all 0.3s ease;
        background: #f9fafb;
    }

    .file-upload-area:hover {
        border-color: #8b5cf6;
        background: #f5f3ff;
    }

    .file-upload-area.dragover {
        border-color: #8b5cf6;
        background: #f5f3ff;
        transform: scale(1.02);
    }

    .upload-icon {
        font-size: 3rem;
        color: #8b5cf6;
        margin-bottom: 1rem;
    }

    .preview-container {
        display: flex;
        gap: 2rem;
        flex-wrap: wrap;
        margin-top: 1.5rem;
    }

    .preview-box {
        text-align: center;
        flex: 1;
        min-width: 150px;
    }

    .preview-title {
        font-size: 0.875rem;
        color: #6b7280;
        margin-bottom: 0.5rem;
    }

    .preview-image {
        width: 120px;
        height: 120px;
        object-fit: contain;
        border-radius: 10px;
        border: 2px solid #e5e7eb;
        padding: 0.5rem;
        background: white;
        margin: 0 auto;
    }

    .badge {
        display: inline-flex;
        align-items: center;
        padding: 0.25rem 0.75rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 600;
        margin-left: 0.5rem;
    }

    .badge-info {
        background: #dbeafe;
        color: #1e40af;
    }

    .badge-success {
        background: #d1fae5;
        color: #065f46;
    }

    .btn-save {
        background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
        color: white;
        border: none;
        padding: 1rem 2.5rem;
        border-radius: 10px;
        font-size: 1rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        box-shadow: 0 4px 15px rgba(139, 92, 246, 0.3);
    }

    .btn-save:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(139, 92, 246, 0.4);
        background: linear-gradient(135deg, #7c3aed 0%, #6d28d9 100%);
    }

    .btn-save:active {
        transform: translateY(0);
    }

    .toggle-switch {
        position: relative;
        display: inline-block;
        width: 60px;
        height: 30px;
    }

    .toggle-switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }

    .toggle-slider {
        position: absolute;
        cursor: pointer;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: #d1d5db;
        transition: .4s;
        border-radius: 34px;
    }

    .toggle-slider:before {
        position: absolute;
        content: "";
        height: 22px;
        width: 22px;
        left: 4px;
        bottom: 4px;
        background-color: white;
        transition: .4s;
        border-radius: 50%;
    }

    input:checked + .toggle-slider {
        background-color: #8b5cf6;
    }

    input:checked + .toggle-slider:before {
        transform: translateX(30px);
    }

    @media (max-width: 768px) {
        .settings-container {
            margin: 1rem auto;
            padding: 0 0.5rem;
        }

        .settings-header {
            padding: 1.5rem;
            border-radius: 12px;
            margin-bottom: 1rem;
        }

        .settings-card {
            padding: 1.5rem;
            border-radius: 12px;
        }

        .form-grid {
            grid-template-columns: 1fr;
            gap: 1rem;
        }

        .preview-container {
            flex-direction: column;
            gap: 1.5rem;
        }

        .btn-save {
            width: 100%;
            justify-content: center;
            padding: 0.875rem 2rem;
        }
    }

    @media (max-width: 480px) {
        .settings-header {
            padding: 1rem;
            text-align: center;
        }

        .settings-card {
            padding: 1rem;
        }

        .file-upload-area {
            padding: 1.5rem;
        }

        .preview-image {
            width: 100px;
            height: 100px;
        }
    }
</style>

<div class="settings-container">
    <!-- Header Section -->
    <div class="settings-header">
        <h1 class="text-3xl font-bold mb-2">System Settings</h1>
        <p class="opacity-90">Manage your system configuration, API credentials, and appearance</p>
    </div>

    <!-- General Settings Card -->
    <div class="settings-card">
        <h2 class="card-title">
            <i class="fas fa-cog"></i>
            General Settings
            <span class="badge badge-success">Required</span>
        </h2>
        
        <form method="POST" enctype="multipart/form-data" id="settingsForm">
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-building"></i>
                        System Name
                    </label>
                    <input type="text" name="name" value="<?= htmlspecialchars($name); ?>" 
                           class="form-control" placeholder="Enter system/company name" required>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-envelope"></i>
                        Contact Email
                    </label>
                    <input type="email" name="email" value="<?= htmlspecialchars($email); ?>" 
                           class="form-control" placeholder="admin@example.com">
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-phone"></i>
                        Contact Phone
                    </label>
                    <input type="text" name="phone" value="<?= htmlspecialchars($phone); ?>" 
                           class="form-control" placeholder="+880 1XXX-XXXXXX">
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-map-marker-alt"></i>
                        Address
                    </label>
                    <input type="text" name="address" value="<?= htmlspecialchars($address); ?>" 
                           class="form-control" placeholder="Enter company address">
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-money-bill-wave"></i>
                        Currency
                    </label>
                    <input type="text" name="currency" value="<?= htmlspecialchars($currency); ?>" 
                           class="form-control" placeholder="৳" maxlength="5">
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-globe"></i>
                        Timezone
                    </label>
                    <select name="timezone" class="form-control">
                        <option value="Asia/Dhaka" <?= $timezone == 'Asia/Dhaka' ? 'selected' : '' ?>>Asia/Dhaka (Bangladesh)</option>
                        <option value="UTC" <?= $timezone == 'UTC' ? 'selected' : '' ?>>UTC</option>
                        <option value="America/New_York" <?= $timezone == 'America/New_York' ? 'selected' : '' ?>>America/New York</option>
                        <option value="Europe/London" <?= $timezone == 'Europe/London' ? 'selected' : '' ?>>Europe/London</option>
                    </select>
                </div>
            </div>
        </form>
    </div>

    <!-- API Settings Card -->
    <div class="settings-card">
        <h2 class="card-title">
            <i class="fas fa-key"></i>
            API Configuration
            <span class="badge badge-info">Secure</span>
        </h2>
        
        <div class="form-grid">
            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-link"></i>
                    Courier Base URL
                </label>
                <input type="text" name="courier_base_url" value="<?= htmlspecialchars($courier_base_url); ?>" 
                       class="form-control" placeholder="https://api.courier.com" required
                       form="settingsForm">
            </div>

            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-key"></i>
                    API Key
                </label>
                <input type="text" name="api_key" value="<?= htmlspecialchars($api_key); ?>" 
                       class="form-control" placeholder="Enter API key" required
                       form="settingsForm">
            </div>

            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-lock"></i>
                    API Secret
                </label>
                <input type="password" name="api_secret" value="<?= htmlspecialchars($api_secret); ?>" 
                       class="form-control" placeholder="Enter API secret" required
                       form="settingsForm">
            </div>

            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-shield-alt"></i>
                    Fraud Detection URL
                </label>
                <input type="text" name="fraud_url" value="<?= htmlspecialchars($fraud_url); ?>" 
                       class="form-control" placeholder="https://fraud-check.com/api"
                       form="settingsForm">
            </div>
        </div>
    </div>

   
    <!-- Branding Card -->
    <div class="settings-card">
        <h2 class="card-title">
            <i class="fas fa-palette"></i>
            Branding & Appearance
        </h2>
        
        <div class="form-grid">
            <!-- Logo Upload -->
            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-image"></i>
                    System Logo
                </label>
                <div class="file-upload-area" id="logoUploadArea" onclick="document.getElementById('logoInput').click()">
                    <div class="upload-icon">
                        <i class="fas fa-cloud-upload-alt"></i>
                    </div>
                    <div class="mb-2">
                        <div class="font-semibold text-gray-700">Upload Logo</div>
                        <small class="text-gray-500">PNG, JPG, SVG up to 5MB</small>
                    </div>
                    <input type="file" name="logo" id="logoInput" class="hidden" accept="image/*" 
                           form="settingsForm" onchange="previewImage('logoInput', 'logoPreview')">
                </div>
                
                <div class="preview-container">
                    <div class="preview-box">
                        <div class="preview-title">Current Logo</div>
                        <?php if(!empty($logo)): ?>
                            <img src="../<?= $logo; ?>" alt="Logo Preview" class="preview-image" id="logoPreview">
                        <?php else: ?>
                            <div class="preview-image bg-gray-100 flex items-center justify-center text-gray-400">
                                <i class="fas fa-image text-3xl"></i>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Favicon Upload -->
            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-flag"></i>
                    Favicon
                </label>
                <div class="file-upload-area" id="faviconUploadArea" onclick="document.getElementById('faviconInput').click()">
                    <div class="upload-icon">
                        <i class="fas fa-cloud-upload-alt"></i>
                    </div>
                    <div class="mb-2">
                        <div class="font-semibold text-gray-700">Upload Favicon</div>
                        <small class="text-gray-500">ICO, PNG up to 2MB</small>
                    </div>
                    <input type="file" name="favicon" id="faviconInput" class="hidden" accept=".ico,image/*" 
                           form="settingsForm" onchange="previewImage('faviconInput', 'faviconPreview')">
                </div>
                
                <div class="preview-container">
                    <div class="preview-box">
                        <div class="preview-title">Current Favicon</div>
                        <?php if(!empty($favicon)): ?>
                            <img src="../<?= $favicon; ?>" alt="Favicon Preview" class="preview-image" id="faviconPreview">
                        <?php else: ?>
                            <div class="preview-image bg-gray-100 flex items-center justify-center text-gray-400">
                                <i class="fas fa-flag text-3xl"></i>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Save Button -->
    <div class="text-center mt-8">
        <button type="submit" name="save_settings" class="btn-save" form="settingsForm">
            <i class="fas fa-save"></i>
            Save All Settings
        </button>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Drag and drop for file uploads
    const logoUploadArea = document.getElementById('logoUploadArea');
    const faviconUploadArea = document.getElementById('faviconUploadArea');
    
    [logoUploadArea, faviconUploadArea].forEach(area => {
        if (area) {
            area.addEventListener('dragover', function(e) {
                e.preventDefault();
                this.classList.add('dragover');
            });
            
            area.addEventListener('dragleave', function(e) {
                e.preventDefault();
                this.classList.remove('dragover');
            });
            
            area.addEventListener('drop', function(e) {
                e.preventDefault();
                this.classList.remove('dragover');
                
                const files = e.dataTransfer.files;
                if (files.length > 0) {
                    const input = this.querySelector('input[type="file"]');
                    if (input) {
                        input.files = files;
                        const event = new Event('change', { bubbles: true });
                        input.dispatchEvent(event);
                    }
                }
            });
        }
    });

    

    // Form validation
    const form = document.getElementById('settingsForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const requiredFields = form.querySelectorAll('[required]');
            let isValid = true;
            
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    isValid = false;
                    field.style.borderColor = '#ef4444';
                    field.style.boxShadow = '0 0 0 3px rgba(239, 68, 68, 0.1)';
                } else {
                    field.style.borderColor = '';
                    field.style.boxShadow = '';
                }
            });
            
            if (!isValid) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Missing Information',
                    text: 'Please fill in all required fields.',
                    background: '#fef3c7',
                    color: '#92400e',
                    iconColor: '#f59e0b'
                });
            }
        });
    }
});

function previewImage(inputId, previewId) {
    const input = document.getElementById(inputId);
    const preview = document.getElementById(previewId);
    
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            preview.src = e.target.result;
            preview.style.display = 'block';
        }
        reader.readAsDataURL(input.files[0]);
    }
}
</script>

<?php include '../includes/footer.php'; ?>