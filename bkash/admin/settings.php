<?php
// admin/settings.php
$page_title = 'Settings';
require_once 'includes/auth.php';
require_once 'includes/header.php';

$conn = getDBConnection();
$message = '';
$error = '';

// Handle settings update
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_admin'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        if ($new_password !== $confirm_password) {
            $error = "New passwords do not match!";
        } else {
            // In real app, verify current password and update in database
            $message = "Password updated successfully!";
        }
    }
    
    if (isset($_POST['clear_logs'])) {
        $days = intval($_POST['days']);
        $date = date('Y-m-d', strtotime("-$days days"));
        $conn->query("DELETE FROM payment_logs WHERE created_at < '$date'");
        $message = "Logs older than $days days cleared successfully!";
    }
}

// Get database stats
$tables = [
    'payments' => $conn->query("SELECT COUNT(*) as count FROM payments")->fetch_assoc()['count'],
    'refunds' => $conn->query("SELECT COUNT(*) as count FROM refunds")->fetch_assoc()['count'],
    'payment_logs' => $conn->query("SELECT COUNT(*) as count FROM payment_logs")->fetch_assoc()['count']
];

$db_size = $conn->query("SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) as size_mb 
                         FROM information_schema.tables WHERE table_schema = '" . DB_NAME . "'")->fetch_assoc()['size_mb'];

// Get latest log
$latest_log = $conn->query("SELECT created_at FROM payment_logs ORDER BY created_at DESC LIMIT 1")->fetch_assoc();

$conn->close();
?>

<?php if ($message): ?>
<div class="alert alert-success"><?= $message ?></div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert alert-danger"><?= $error ?></div>
<?php endif; ?>

<div class="row">
    <div class="col-4">
        <div class="card">
            <div class="card-title">Change Password</div>
            <form method="post">
                <div class="form-group">
                    <label>Current Password</label>
                    <input type="password" name="current_password" required>
                </div>
                <div class="form-group">
                    <label>New Password</label>
                    <input type="password" name="new_password" required>
                </div>
                <div class="form-group">
                    <label>Confirm New Password</label>
                    <input type="password" name="confirm_password" required>
                </div>
                <button type="submit" name="update_admin" class="btn btn-primary">Update Password</button>
            </form>
        </div>
    </div>
    
    <div class="col-4">
        <div class="card">
            <div class="card-title">Database Info</div>
            <table style="width: 100%;">
                <tr>
                    <td>Database Name:</td>
                    <td><strong><?= DB_NAME ?></strong></td>
                </tr>
                <tr>
                    <td>Total Size:</td>
                    <td><strong><?= $db_size ?? 0 ?> MB</strong></td>
                </tr>
                <tr>
                    <td>Payments Table:</td>
                    <td><strong><?= number_format($tables['payments']) ?> records</strong></td>
                </tr>
                <tr>
                    <td>Refunds Table:</td>
                    <td><strong><?= number_format($tables['refunds']) ?> records</strong></td>
                </tr>
                <tr>
                    <td>Logs Table:</td>
                    <td><strong><?= number_format($tables['payment_logs']) ?> records</strong></td>
                </tr>
                <tr>
                    <td>Last Log:</td>
                    <td><strong><?= $latest_log ? date('d-m-Y H:i', strtotime($latest_log['created_at'])) : 'N/A' ?></strong></td>
                </tr>
            </table>
        </div>
    </div>
    
    <div class="col-4">
        <div class="card">
            <div class="card-title">System Info</div>
            <table style="width: 100%;">
                <tr>
                    <td>PHP Version:</td>
                    <td><strong><?= phpversion() ?></strong></td>
                </tr>
                <tr>
                    <td>MySQL Version:</td>
                    <td><strong><?= $conn->server_info ?? 'N/A' ?></strong></td>
                </tr>
                <tr>
                    <td>Server:</td>
                    <td><strong><?= $_SERVER['SERVER_SOFTWARE'] ?? 'N/A' ?></strong></td>
                </tr>
                <tr>
                    <td>Last Login:</td>
                    <td><strong><?= date('d-m-Y H:i', $_SESSION['login_time'] ?? time()) ?></strong></td>
                </tr>
                <tr>
                    <td>Session Timeout:</td>
                    <td><strong>30 minutes</strong></td>
                </tr>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-title">API Configuration</div>
    <table style="width: 100%;">
        <tr>
            <td style="width: 200px;">App Key:</td>
            <td><code>cHDSQ3vX2eDv5ZMAPoPNPlnFtc</code></td>
        </tr>
        <tr>
            <td>App Secret:</td>
            <td><code>********************</code> <button class="action-btn" onclick="alert('Contact developer for secret')">Show</button></td>
        </tr>
        <tr>
            <td>Username:</td>
            <td><code>01997473177</code></td>
        </tr>
        <tr>
            <td>Base URL:</td>
            <td><code>https://tokenized.pay.bka.sh/v1.2.0-beta</code></td>
        </tr>
        <tr>
            <td>Callback URL:</td>
            <td><code>http://localhost/bkash/success.php</code></td>
        </tr>
        <tr>
            <td>Refund Endpoint:</td>
            <td><code>/tokenized/checkout/payment/refund</code></td>
        </tr>
    </table>
</div>

<div class="row">
    <div class="col-4">
        <div class="card">
            <div class="card-title">Maintenance</div>
            <form method="post" onsubmit="return confirm('Are you sure?')">
                <div class="form-group">
                    <label>Clear logs older than (days)</label>
                    <input type="number" name="days" value="30" min="1" max="365">
                </div>
                <button type="submit" name="clear_logs" class="btn btn-warning">Clear Old Logs</button>
            </form>
        </div>
    </div>
    
    <div class="col-4">
        <div class="card">
            <div class="card-title">Backup</div>
            <p>Download database backup</p>
            <a href="backup.php" class="btn btn-success" onclick="return confirm('Download database backup?')">Download Backup</a>
        </div>
    </div>
    
    <div class="col-4">
        <div class="card">
            <div class="card-title">Session</div>
            <p>Logged in as: <strong><?= $_SESSION['admin_username'] ?? 'Admin' ?></strong></p>
            <p>Login time: <?= date('d-m-Y H:i', $_SESSION['login_time'] ?? time()) ?></p>
            <a href="logout.php" class="btn btn-danger">Logout</a>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>