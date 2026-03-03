<?php
// admin/organization_balance.php - Query Organizational Balance
$page_title = 'Organization Balance';
$page_icon = 'wallet';
require_once 'includes/auth.php';
require_once 'includes/header.php';

$conn = getDBConnection();
$balance_data = null;
$error = '';
$success = '';
$last_check_time = '';

// Create balance history table if not exists
$conn->query("CREATE TABLE IF NOT EXISTS organization_balance_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    collection_balance DECIMAL(15,2),
    disbursement_balance DECIMAL(15,2),
    collection_available DECIMAL(15,2),
    disbursement_available DECIMAL(15,2),
    account_holder VARCHAR(255),
    currency VARCHAR(10) DEFAULT 'BDT',
    raw_response TEXT,
    status VARCHAR(20),
    ip_address VARCHAR(45),
    checked_by VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Configuration
$app_key = 'cHDSQ3vX2eDv5ZMAPoPNPlnFtc';
$app_secret = 'V1hSnG1vAsc79MSjyPUC4K0RdOqWyKv28tZPb1Uol8HSRCvwzF83';
$username = '01997473177';
$password = 'V9^@JbA_$6x';
$base_url = 'https://tokenized.pay.bka.sh/v1.2.0-beta';

// Function to get token
function getBalanceToken() {
    global $app_key, $app_secret, $username, $password, $base_url;
    
    $ch = curl_init($base_url . '/tokenized/checkout/token/grant');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            "username: $username",
            "password: $password"
        ],
        CURLOPT_POSTFIELDS => json_encode([
            'app_key' => $app_key,
            'app_secret' => $app_secret
        ]),
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT => 30
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode == 200) {
        $result = json_decode($response, true);
        return $result['id_token'] ?? null;
    }
    
    return null;
}

// Handle balance check request
if (isset($_GET['check']) || !isset($_GET['nocache'])) {
    // Check if last check was within 1 minute (API restriction)
    $last_check = $conn->query("SELECT created_at FROM organization_balance_history ORDER BY created_at DESC LIMIT 1")->fetch_assoc();
    
    if ($last_check) {
        $last_check_time = strtotime($last_check['created_at']);
        $time_diff = time() - $last_check_time;
        
        if ($time_diff < 60 && !isset($_GET['force'])) {
            $error = "Please wait " . (60 - $time_diff) . " seconds before next balance check. (API requires 1 minute interval)";
        }
    }
    
    if (empty($error)) {
        // Get token
        $id_token = getBalanceToken();
        
        if (!$id_token) {
            $error = "Failed to authenticate with bKash API";
        } else {
            // API URL
            $url = 'https://checkout.pay.bka.sh/v1.2.0-beta/checkout/payment/organizationBalance';
            
            // Prepare headers
            $headers = [
                'Content-Type: application/json',
                'Accept: application/json',
                "Authorization: $id_token",
                "X-APP-Key: $app_key"
            ];
            
            // Make API call
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPGET => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HEADER => true
            ]);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            $response_headers = substr($response, 0, $header_size);
            $response_body = substr($response, $header_size);
            $curlError = curl_error($ch);
            curl_close($ch);
            
            if ($curlError) {
                $error = "cURL Error: " . $curlError;
            } else {
                $result = json_decode($response_body, true);
                
                // Check if successful
                if ($httpCode == 200 && isset($result['organizationBalance'])) {
                    $balance_data = $result;
                    $success = "Balance fetched successfully!";
                    
                    // Format times for display
                    foreach ($balance_data['organizationBalance'] as &$account) {
                        if (isset($account['updateTime'])) {
                            $account['updateTime_formatted'] = formatBkashTime($account['updateTime']);
                        }
                    }
                    
                    // Log to database
                    logBalanceCheck($conn, $result, $ip, $_SESSION['admin_username'] ?? 'admin', $response_body);
                    
                } else {
                    $errorMsg = $result['errorMessage'] ?? $result['statusMessage'] ?? 'Failed to fetch balance';
                    $error = "Balance check failed: $errorMsg";
                    if (isset($result['errorCode'])) {
                        $error .= " (Code: " . $result['errorCode'] . ")";
                    }
                }
            }
        }
    }
}

// Get balance history
$history = [];
try {
    $result = $conn->query("SELECT * FROM organization_balance_history ORDER BY created_at DESC LIMIT 10");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $history[] = $row;
        }
    }
} catch (Exception $e) {
    error_log("Error fetching balance history: " . $e->getMessage());
}

/**
 * Format bKash time string
 */
function formatBkashTime($timeStr) {
    if (empty($timeStr)) return 'N/A';
    
    try {
        // Parse format: "2019-07-14T09:46:45:112 GMT+0000"
        $cleanTime = preg_replace('/:(\d{3})/', '.$1', $timeStr);
        $cleanTime = str_replace(' GMT+0000', '', $cleanTime);
        $date = new DateTime($cleanTime, new DateTimeZone('GMT'));
        $date->setTimezone(new DateTimeZone('Asia/Dhaka'));
        return $date->format('d-m-Y H:i:s') . ' BDT';
    } catch (Exception $e) {
        return $timeStr;
    }
}

/**
 * Log balance check to database
 */
function logBalanceCheck($conn, $data, $ip, $checked_by, $raw_response) {
    try {
        $collection_balance = 0;
        $disbursement_balance = 0;
        $collection_available = 0;
        $disbursement_available = 0;
        $account_holder = '';
        $currency = 'BDT';
        
        if (isset($data['organizationBalance']) && is_array($data['organizationBalance'])) {
            foreach ($data['organizationBalance'] as $account) {
                if ($account['accountTypeName'] == 'Organization eMoney Account') {
                    $collection_balance = $account['currentBalance'] ?? 0;
                    $collection_available = $account['availableBalance'] ?? 0;
                    $account_holder = $account['accountHolderName'] ?? '';
                    $currency = $account['currency'] ?? 'BDT';
                } elseif ($account['accountTypeName'] == 'Organization Disbursement eMoney Account') {
                    $disbursement_balance = $account['currentBalance'] ?? 0;
                    $disbursement_available = $account['availableBalance'] ?? 0;
                }
            }
        }
        
        $stmt = $conn->prepare("INSERT INTO organization_balance_history 
            (collection_balance, disbursement_balance, collection_available, disbursement_available, account_holder, currency, raw_response, status, ip_address, checked_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?, 'SUCCESS', ?, ?)");
        
        $stmt->bind_param("ddddsssss", 
            $collection_balance, 
            $disbursement_balance, 
            $collection_available, 
            $disbursement_available, 
            $account_holder, 
            $currency, 
            $raw_response, 
            $ip, 
            $checked_by
        );
        
        $stmt->execute();
        $stmt->close();
    } catch (Exception $e) {
        error_log("Balance log error: " . $e->getMessage());
    }
}

$conn->close();
?>

<div class="row">
    <div class="col-4">
        <div class="card">
            <div class="card-title">
                <i class="fas fa-wallet"></i> Organization Balance
                <div style="float: right;">
                    <a href="?check=1" class="btn btn-primary btn-sm">
                        <i class="fas fa-sync-alt"></i> Check Balance
                    </a>
                    <?php if (isset($_GET['check'])): ?>
                    <a href="?force=1" class="btn btn-warning btn-sm" title="Force check (bypass 1-minute interval)">
                        <i class="fas fa-exclamation-triangle"></i> Force
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="info-box" style="background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                <p style="color: #666; font-size: 13px;">
                    <i class="fas fa-info-circle" style="color: #e2136e;"></i> 
                    Query your organization's collection and disbursement wallet balances.
                </p>
                <p style="color: #666; font-size: 12px; margin-top: 10px;">
                    <strong>Note:</strong> API requires 1 minute interval between consecutive calls.
                </p>
            </div>
            
            <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i>
                <?= $error ?>
            </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?= $success ?>
            </div>
            <?php endif; ?>
            
            <?php if ($balance_data && isset($balance_data['organizationBalance'])): ?>
                <?php foreach ($balance_data['organizationBalance'] as $account): ?>
                <div class="card" style="margin-top: 15px; background: <?= ($account['accountTypeName'] == 'Organization eMoney Account') ? '#fff' : '#f8f9fa' ?>;">
                    <div class="card-title" style="font-size: 16px; border-bottom: none;">
                        <i class="fas fa-<?= ($account['accountTypeName'] == 'Organization eMoney Account') ? 'building' : 'hand-holding-usd' ?>"></i>
                        <?= $account['accountTypeName'] == 'Organization eMoney Account' ? 'Collection Wallet' : 'Disbursement Wallet' ?>
                        <span class="badge badge-<?= $account['accountStatus'] == 'Active' ? 'success' : 'danger' ?>" style="float: right;">
                            <?= $account['accountStatus'] ?>
                        </span>
                    </div>
                    
                    <div style="padding: 10px;">
                        <div style="text-align: center; margin-bottom: 20px;">
                            <div style="font-size: 14px; color: #666;">Current Balance</div>
                            <div style="font-size: 32px; font-weight: bold; color: #e2136e;">
                                ৳ <?= number_format($account['currentBalance'], 2) ?>
                            </div>
                        </div>
                        
                        <table style="width: 100%;">
                            <tr>
                                <td><strong>Available Balance:</strong></td>
                                <td class="text-right">৳ <?= number_format($account['availableBalance'], 2) ?></td>
                            </tr>
                            <tr>
                                <td><strong>Account Holder:</strong></td>
                                <td class="text-right"><?= $account['accountHolderName'] ?></td>
                            </tr>
                            <tr>
                                <td><strong>Currency:</strong></td>
                                <td class="text-right"><?= $account['currency'] ?></td>
                            </tr>
                            <tr>
                                <td><strong>Last Updated (GMT):</strong></td>
                                <td class="text-right"><?= $account['updateTime'] ?? 'N/A' ?></td>
                            </tr>
                            <?php if (isset($account['updateTime_formatted'])): ?>
                            <tr>
                                <td><strong>Last Updated (BDT):</strong></td>
                                <td class="text-right"><?= $account['updateTime_formatted'] ?></td>
                            </tr>
                            <?php endif; ?>
                        </table>
                    </div>
                </div>
                <?php endforeach; ?>
                
                <div style="margin-top: 20px; text-align: right;">
                    <button class="btn btn-primary" onclick="window.print()">
                        <i class="fas fa-print"></i> Print
                    </button>
                    <button class="btn btn-success" onclick="exportBalance()">
                        <i class="fas fa-download"></i> Export JSON
                    </button>
                </div>
            <?php else: ?>
                <div style="text-align: center; padding: 40px;">
                    <i class="fas fa-wallet" style="font-size: 64px; color: #ccc; margin-bottom: 20px;"></i>
                    <p>Click "Check Balance" to view your organization balances</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <div class="col-4">
        <div class="card">
            <div class="card-title">
                <i class="fas fa-chart-line"></i> Balance History
            </div>
            
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Collection</th>
                            <th>Disbursement</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($history)): ?>
                        <tr>
                            <td colspan="4" style="text-align: center; padding: 30px;">
                                <i class="fas fa-history" style="font-size: 32px; color: #ccc; margin-bottom: 10px; display: block;"></i>
                                No balance history yet
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($history as $item): ?>
                            <tr>
                                <td><?= date('d-m-Y H:i', strtotime($item['created_at'])) ?></td>
                                <td>
                                    <strong style="color: #28a745;">৳ <?= number_format($item['collection_balance'], 2) ?></strong>
                                </td>
                                <td>
                                    <strong style="color: #e2136e;">৳ <?= number_format($item['disbursement_balance'], 2) ?></strong>
                                </td>
                                <td>
                                    <span class="badge badge-success">Success</span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <div class="card">
            <div class="card-title">
                <i class="fas fa-info-circle"></i> Account Information
            </div>
            
            <table>
                <tr>
                    <td>App Key:</td>
                    <td><code><?= substr($app_key, 0, 10) ?>...<?= substr($app_key, -5) ?></code></td>
                </tr>
                <tr>
                    <td>Username:</td>
                    <td><?= $username ?></td>
                </tr>
                <tr>
                    <td>Environment:</td>
                    <td><span class="badge badge-info">Production</span></td>
                </tr>
                <tr>
                    <td>API Limit:</td>
                    <td><span class="badge badge-warning">1 minute interval</span></td>
                </tr>
            </table>
        </div>
    </div>
</div>

<script>
function exportBalance() {
    const data = <?= json_encode($balance_data) ?>;
    const dataStr = JSON.stringify(data, null, 2);
    const dataUri = 'data:application/json;charset=utf-8,'+ encodeURIComponent(dataStr);
    
    const exportFileDefaultName = 'organization_balance_' + new Date().toISOString().slice(0,10) + '.json';
    
    const linkElement = document.createElement('a');
    linkElement.setAttribute('href', dataUri);
    linkElement.setAttribute('download', exportFileDefaultName);
    linkElement.click();
}

function showNotification(message, type) {
    const notification = document.createElement('div');
    notification.className = `alert alert-${type}`;
    notification.innerHTML = `<i class="fas fa-${type === 'success' ? 'check-circle' : 'info-circle'}"></i> ${message}`;
    notification.style.position = 'fixed';
    notification.style.top = '20px';
    notification.style.right = '20px';
    notification.style.zIndex = '9999';
    notification.style.minWidth = '300px';
    document.body.appendChild(notification);
    
    setTimeout(() => {
        notification.remove();
    }, 3000);
}

// Disable check button if last check was less than 1 minute ago
<?php if ($last_check_time): ?>
const lastCheck = <?= $last_check_time ?>;
const timeDiff = Math.floor(Date.now() / 1000) - lastCheck;
if (timeDiff < 60) {
    const checkBtn = document.querySelector('a[href*="check=1"]');
    if (checkBtn) {
        checkBtn.classList.add('disabled');
        checkBtn.style.opacity = '0.5';
        checkBtn.style.pointerEvents = 'none';
        checkBtn.title = 'Please wait ' + (60 - timeDiff) + ' seconds';
    }
}
<?php endif; ?>
</script>

<style>
.info-box {
    border-left: 4px solid #e2136e;
}

.text-right {
    text-align: right;
}

@media print {
    .sidebar,
    .top-bar,
    .btn,
    .action-btn,
    .card:first-child .btn,
    .col-4:last-child {
        display: none !important;
    }
    
    .main {
        margin: 0;
        padding: 20px;
    }
    
    .card {
        box-shadow: none;
        border: 1px solid #ddd;
        break-inside: avoid;
    }
}
</style>

<?php require_once 'includes/footer.php'; ?>