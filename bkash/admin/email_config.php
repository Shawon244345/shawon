<?php
// admin/email_config.php - Email Configuration
require_once 'includes/auth.php';

$page_title = 'Email Configuration';
$page_icon = 'envelope';
require_once 'includes/header.php';

$conn = getDBConnection();
$message = '';
$error = '';

// Create email settings table if not exists
$conn->query("CREATE TABLE IF NOT EXISTS email_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) UNIQUE,
    setting_value TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// Create email logs table
$conn->query("CREATE TABLE IF NOT EXISTS email_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    recipient_email VARCHAR(255),
    subject VARCHAR(255),
    message TEXT,
    payment_details TEXT,
    trx_id VARCHAR(50),
    amount DECIMAL(15,2),
    status VARCHAR(50),
    error_message TEXT,
    sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_trx_id (trx_id),
    INDEX idx_sent_at (sent_at)
)");

// Get current settings
$settings = [];
$result = $conn->query("SELECT setting_key, setting_value FROM email_settings");
while ($row = $result->fetch_assoc()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Default values
$notification_email = $settings['notification_email'] ?? 'mohammadshawon24434@gmail.com';
$smtp_host = $settings['smtp_host'] ?? 'smtp.gmail.com';
$smtp_port = $settings['smtp_port'] ?? '587';
$smtp_user = $settings['smtp_user'] ?? '';
$smtp_pass = $settings['smtp_pass'] ?? '';
$enable_notifications = $settings['enable_notifications'] ?? '1';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['save_settings'])) {
        $notification_email = $_POST['notification_email'];
        $smtp_host = $_POST['smtp_host'];
        $smtp_port = $_POST['smtp_port'];
        $smtp_user = $_POST['smtp_user'];
        $smtp_pass = $_POST['smtp_pass'];
        $enable_notifications = isset($_POST['enable_notifications']) ? '1' : '0';
        
        // Save settings
        $settings_data = [
            'notification_email' => $notification_email,
            'smtp_host' => $smtp_host,
            'smtp_port' => $smtp_port,
            'smtp_user' => $smtp_user,
            'smtp_pass' => $smtp_pass,
            'enable_notifications' => $enable_notifications
        ];
        
        foreach ($settings_data as $key => $value) {
            $stmt = $conn->prepare("INSERT INTO email_settings (setting_key, setting_value) VALUES (?, ?) 
                                    ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->bind_param("sss", $key, $value, $value);
            $stmt->execute();
            $stmt->close();
        }
        
        $message = "Email settings saved successfully!";
        
        // Test email if requested
        if (isset($_POST['test_email'])) {
            require_once 'email_helper.php';
            $test_result = sendTestEmail($notification_email);
            if ($test_result['success']) {
                $message .= " Test email sent successfully!";
            } else {
                $error = "Test email failed: " . $test_result['error'];
            }
        }
    }
}

$conn->close();
?>

<div class="row">
    <div class="col-4">
        <div class="card">
            <div class="card-title">
                <i class="fas fa-envelope"></i> Email Notification Settings
            </div>
            
            <?php if ($message): ?>
            <div class="alert alert-success"><?= $message ?></div>
            <?php endif; ?>
            
            <?php if ($error): ?>
            <div class="alert alert-danger"><?= $error ?></div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="form-group">
                    <label><i class="fas fa-bell"></i> Enable Email Notifications</label>
                    <label style="display: flex; align-items: center;">
                        <input type="checkbox" name="enable_notifications" value="1" <?= $enable_notifications == '1' ? 'checked' : '' ?>>
                        <span style="margin-left: 10px;">Send email notifications when payments are received</span>
                    </label>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-envelope"></i> Notification Email <span style="color: red;">*</span></label>
                    <input type="email" name="notification_email" value="<?= htmlspecialchars($notification_email) ?>" required placeholder="your-email@example.com">
                    <small style="color: #999;">Email address where payment notifications will be sent</small>
                </div>
                
                <h4 style="margin: 20px 0 10px;">SMTP Settings (for Gmail)</h4>
                
                <div class="form-group">
                    <label>SMTP Host</label>
                    <input type="text" name="smtp_host" value="<?= htmlspecialchars($smtp_host) ?>" placeholder="smtp.gmail.com">
                </div>
                
                <div class="form-group">
                    <label>SMTP Port</label>
                    <input type="text" name="smtp_port" value="<?= htmlspecialchars($smtp_port) ?>" placeholder="587">
                </div>
                
                <div class="form-group">
                    <label>SMTP Username (Email)</label>
                    <input type="email" name="smtp_user" value="<?= htmlspecialchars($smtp_user) ?>" placeholder="your-email@gmail.com">
                </div>
                
                <div class="form-group">
                    <label>SMTP Password (App Password)</label>
                    <input type="password" name="smtp_pass" value="<?= htmlspecialchars($smtp_pass) ?>" placeholder="Your Gmail App Password">
                    <small style="color: #999;">For Gmail, use an <a href="https://support.google.com/accounts/answer/185833" target="_blank">App Password</a></small>
                </div>
                
                <div style="display: flex; gap: 10px;">
                    <button type="submit" name="save_settings" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save Settings
                    </button>
                    <button type="submit" name="test_email" class="btn btn-success">
                        <i class="fas fa-paper-plane"></i> Send Test Email
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <div class="col-4">
        <div class="card">
            <div class="card-title">
                <i class="fas fa-history"></i> Email Logs
            </div>
            
            <?php
            $conn = getDBConnection();
            $logs = $conn->query("SELECT * FROM email_logs ORDER BY sent_at DESC LIMIT 20");
            ?>
            
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>trxID</th>
                            <th>Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($logs->num_rows == 0): ?>
                        <tr>
                            <td colspan="4" style="text-align: center;">No email logs yet</td>
                        </tr>
                        <?php else: ?>
                            <?php while ($log = $logs->fetch_assoc()): ?>
                            <tr>
                                <td><?= date('d-m-Y H:i', strtotime($log['sent_at'])) ?></td>
                                <td><code><?= $log['trx_id'] ?? 'N/A' ?></code></td>
                                <td>৳ <?= number_format($log['amount'] ?? 0, 2) ?></td>
                                <td>
                                    <span class="badge badge-<?= $log['status'] == 'sent' ? 'success' : 'danger' ?>">
                                        <?= $log['status'] ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php $conn->close(); ?>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>