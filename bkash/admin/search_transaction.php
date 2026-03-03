<?php
// admin/search_transaction.php - Search Transaction by trxID
$page_title = 'Search Transaction';
$page_icon = 'search';
require_once 'includes/auth.php';
require_once 'includes/header.php';

$conn = getDBConnection();
$search_result = null;
$error = '';
$success = '';

// Create search history table if not exists with proper defaults
$conn->query("CREATE TABLE IF NOT EXISTS transaction_search_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trx_id VARCHAR(50),
    search_response TEXT,
    status_code VARCHAR(10) DEFAULT 'UNKNOWN',
    status_message VARCHAR(255) DEFAULT '',
    ip_address VARCHAR(45),
    searched_by VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_trx_id (trx_id),
    INDEX idx_status_code (status_code),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Configuration
$app_key = 'cHDSQ3vX2eDv5ZMAPoPNPlnFtc';
$app_secret = 'V1hSnG1vAsc79MSjyPUC4K0RdOqWyKv28tZPb1Uol8HSRCvwzF83';
$username = '01997473177';
$password = 'V9^@JbA_$6x';
$base_url = 'https://tokenized.pay.bka.sh/v1.2.0-beta';

// Function to get token
function getSearchToken() {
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

// Handle search request
if (isset($_POST['trxID']) && !empty($_POST['trxID'])) {
    $trxID = trim($_POST['trxID']);
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $searched_by = $_SESSION['admin_username'] ?? 'admin';
    
    // Get token
    $id_token = getSearchToken();
    
    if (!$id_token) {
        $error = "Failed to authenticate with bKash API";
    } else {
        // Prepare request body
        $request_body = json_encode([
            'trxID' => $trxID
        ]);
        
        // API URL
        $url = $base_url . '/tokenized/checkout/general/searchTransaction';
        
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
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $request_body,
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
            
            // Log search attempt
            logSearchAttempt($conn, $trxID, $result, $ip, $searched_by, $response_body);
            
            // Check if successful (statusCode = 0000 means success)
            if ($httpCode == 200 && isset($result['statusCode']) && $result['statusCode'] == '0000') {
                $search_result = $result;
                $success = "Transaction found successfully!";
                
                // Format customer MSISDN (remove 88 if present)
                if (isset($search_result['customerMsisdn'])) {
                    $search_result['customerMsisdn_formatted'] = preg_replace('/^88/', '', $search_result['customerMsisdn']);
                }
                
                // Format times for display
                if (isset($search_result['initiationTime'])) {
                    $search_result['initiationTime_formatted'] = formatBkashTime($search_result['initiationTime']);
                }
                if (isset($search_result['completedTime'])) {
                    $search_result['completedTime_formatted'] = formatBkashTime($search_result['completedTime']);
                }
                
                // Check local database for additional info
                $local_data = getLocalTransactionData($conn, $trxID);
                if ($local_data) {
                    $search_result['local_data'] = $local_data;
                }
            } else {
                $errorMsg = $result['errorMessage'] ?? $result['statusMessage'] ?? 'Transaction not found';
                $error = "Search failed: $errorMsg";
                if (isset($result['statusCode'])) {
                    $error .= " (Status Code: " . $result['statusCode'] . ")";
                }
                $search_result = ['error_response' => $result];
            }
        }
    }
}

// Get search history
$history = [];
try {
    $result = $conn->query("SELECT * FROM transaction_search_history ORDER BY created_at DESC LIMIT 20");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $history[] = $row;
        }
    }
} catch (Exception $e) {
    error_log("Error fetching search history: " . $e->getMessage());
}

/**
 * Format bKash time string
 */
function formatBkashTime($timeStr) {
    if (empty($timeStr)) return 'N/A';
    
    // Parse format: "2020-03-18T15:16:51:000 GMT+0000"
    try {
        // Remove the milliseconds colon and parse
        $cleanTime = preg_replace('/:(\d{3})/', '.$1', $timeStr);
        $cleanTime = str_replace(' GMT+0000', '', $cleanTime);
        $date = new DateTime($cleanTime, new DateTimeZone('GMT'));
        $date->setTimezone(new DateTimeZone('Asia/Dhaka')); // Convert to Bangladesh time
        return $date->format('d-m-Y H:i:s') . ' BDT';
    } catch (Exception $e) {
        return $timeStr;
    }
}

/**
 * Log search attempt
 */
function logSearchAttempt($conn, $trxID, $result, $ip, $searched_by, $raw_response) {
    try {
        $status_code = isset($result['statusCode']) ? $result['statusCode'] : 'ERROR';
        $status_message = $result['statusMessage'] ?? $result['errorMessage'] ?? 'Unknown';
        
        // Ensure status_code is never null
        if (empty($status_code)) {
            $status_code = 'UNKNOWN';
        }
        
        $stmt = $conn->prepare("INSERT INTO transaction_search_history (trx_id, search_response, status_code, status_message, ip_address, searched_by) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssss", $trxID, $raw_response, $status_code, $status_message, $ip, $searched_by);
        $stmt->execute();
        $stmt->close();
    } catch (Exception $e) {
        error_log("Search log error: " . $e->getMessage());
    }
}

/**
 * Get transaction data from local database
 */
function getLocalTransactionData($conn, $trxID) {
    try {
        // Check in payments table
        $stmt = $conn->prepare("SELECT * FROM payments WHERE transaction_id = ?");
        $stmt->bind_param("s", $trxID);
        $stmt->execute();
        $result = $stmt->get_result();
        $payment = $result->fetch_assoc();
        $stmt->close();
        
        if ($payment) {
            return [
                'source' => 'payments',
                'amount' => $payment['amount'],
                'customer_msisdn' => $payment['customer_msisdn'],
                'created_at' => $payment['created_at']
            ];
        }
        
        // Check in b2c_payments table
        $stmt = $conn->prepare("SELECT * FROM b2c_payments WHERE transaction_id = ?");
        $stmt->bind_param("s", $trxID);
        $stmt->execute();
        $result = $stmt->get_result();
        $b2c = $result->fetch_assoc();
        $stmt->close();
        
        if ($b2c) {
            return [
                'source' => 'b2c_payments',
                'amount' => $b2c['amount'],
                'receiver_msisdn' => $b2c['receiver_msisdn'],
                'created_at' => $b2c['created_at']
            ];
        }
        
        return null;
    } catch (Exception $e) {
        return null;
    }
}

$conn->close();
?>

<div class="row">
    <div class="col-4">
        <div class="card">
            <div class="card-title">
                <i class="fas fa-search"></i> Search Transaction
            </div>
            
            <div class="info-box" style="background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                <p style="color: #666; font-size: 13px;">
                    <i class="fas fa-info-circle" style="color: #e2136e;"></i> 
                    Search for transaction details using the Transaction ID (trxID) from successful payments.
                </p>
            </div>
            
            <form method="POST" action="" id="searchForm">
                <div class="form-group">
                    <label><i class="fas fa-hashtag"></i> Transaction ID (trxID) <span style="color: red;">*</span></label>
                    <div style="display: flex; gap: 10px;">
                        <input type="text" 
                               name="trxID" 
                               id="trxID" 
                               value="<?= htmlspecialchars($_POST['trxID'] ?? '') ?>"
                               placeholder="Enter trxID (e.g., 6H7XXXX1XS)" 
                               required
                               style="flex: 1;"
                               pattern="[A-Za-z0-9]+"
                               title="Alphanumeric characters only">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> Search
                        </button>
                    </div>
                    <small style="color: #999;">Enter the transaction ID from bKash payment response</small>
                </div>
            </form>
            
            <div class="example-list" style="margin-top: 15px;">
                <p style="font-size: 13px; color: #666; margin-bottom: 8px;">Sample Transaction IDs:</p>
                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <span class="badge badge-info" style="cursor: pointer; padding: 8px 12px;" onclick="setTrxID('6H7XXXXTCT')">6H7XXXXTCT</span>
                    <span class="badge badge-info" style="cursor: pointer; padding: 8px 12px;" onclick="setTrxID('CDL8ISY4HC')">CDL8ISY4HC</span>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-4">
        <div class="card">
            <div class="card-title">
                <i class="fas fa-clock"></i> Recent Searches
            </div>
            
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>trxID</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($history)): ?>
                        <tr>
                            <td colspan="4" style="text-align: center; padding: 30px;">
                                <i class="fas fa-history" style="font-size: 32px; color: #ccc; margin-bottom: 10px; display: block;"></i>
                                No search history yet
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($history as $item): ?>
                            <tr>
                                <td><?= date('d-m-Y H:i', strtotime($item['created_at'] ?? 'now')) ?></td>
                                <td><code><?= htmlspecialchars($item['trx_id'] ?? 'N/A') ?></code></td>
                                <td>
                                    <?php 
                                    $status_code = $item['status_code'] ?? 'UNKNOWN';
                                    $badge_class = ($status_code == '0000') ? 'success' : 
                                                  (($status_code == 'UNKNOWN') ? 'secondary' : 'danger');
                                    ?>
                                    <span class="badge badge-<?= $badge_class ?>">
                                        <?= htmlspecialchars($status_code) ?>
                                    </span>
                                </td>
                                <td>
                                    <button class="action-btn" onclick="setTrxID('<?= htmlspecialchars($item['trx_id'] ?? '') ?>')" title="Search again">
                                        <i class="fas fa-redo"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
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

<?php if ($search_result && isset($search_result['statusCode']) && $search_result['statusCode'] == '0000'): ?>
<div class="card">
    <div class="card-title">
        <i class="fas fa-file-invoice"></i> Transaction Details
        <span class="badge badge-success">trxID: <?= $search_result['trxID'] ?></span>
    </div>
    
    <!-- Summary Stats -->
    <div class="row">
        <div class="col-3">
            <div class="stat-box">
                <h3>Amount</h3>
                <div class="stat-value">৳ <?= number_format($search_result['amount'] ?? 0, 2) ?></div>
                <div class="stat-label"><?= $search_result['currency'] ?? 'BDT' ?></div>
            </div>
        </div>
        
        <div class="col-3">
            <div class="stat-box">
                <h3>Status</h3>
                <div class="stat-value" style="font-size: 24px;">
                    <span class="badge badge-success"><?= $search_result['transactionStatus'] ?? 'N/A' ?></span>
                </div>
            </div>
        </div>
        
        <div class="col-3">
            <div class="stat-box">
                <h3>Max Refundable</h3>
                <div class="stat-value">৳ <?= number_format($search_result['maxRefundableAmount'] ?? 0, 2) ?></div>
            </div>
        </div>
        
        <div class="col-3">
            <div class="stat-box">
                <h3>Service Fee</h3>
                <div class="stat-value">৳ <?= number_format($search_result['serviceFee'] ?? 0, 2) ?></div>
            </div>
        </div>
    </div>
    
    <!-- Transaction Details Table -->
    <div style="background: #f8f9fa; padding: 20px; border-radius: 8px; margin-top: 20px;">
        <h4 style="margin-bottom: 15px;">Complete Transaction Information</h4>
        
        <div class="table-responsive">
            <table style="min-width: auto;">
                <tr>
                    <td style="width: 200px;"><strong>trxID:</strong></td>
                    <td><?= $search_result['trxID'] ?></td>
                </tr>
                <tr>
                    <td><strong>Status Code:</strong></td>
                    <td><span class="badge badge-success"><?= $search_result['statusCode'] ?></span> - <?= $search_result['statusMessage'] ?></td>
                </tr>
                <tr>
                    <td><strong>Transaction Status:</strong></td>
                    <td><span class="badge badge-success"><?= $search_result['transactionStatus'] ?></span></td>
                </tr>
                <tr>
                    <td><strong>Transaction Type:</strong></td>
                    <td><?= $search_result['transactionType'] ?? 'N/A' ?></td>
                </tr>
                <tr>
                    <td><strong>Amount:</strong></td>
                    <td><strong style="color: #e2136e;">৳ <?= number_format($search_result['amount'], 2) ?> <?= $search_result['currency'] ?></strong></td>
                </tr>
                <tr>
                    <td><strong>Sale Amount:</strong></td>
                    <td>৳ <?= number_format($search_result['saleAmount'] ?? $search_result['amount'], 2) ?></td>
                </tr>
                <?php if (isset($search_result['creditedAmount'])): ?>
                <tr>
                    <td><strong>Credited Amount:</strong></td>
                    <td>৳ <?= number_format($search_result['creditedAmount'], 2) ?></td>
                </tr>
                <?php endif; ?>
                <?php if (isset($search_result['couponAmount'])): ?>
                <tr>
                    <td><strong>Coupon Amount:</strong></td>
                    <td>৳ <?= number_format($search_result['couponAmount'], 2) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <td><strong>Customer MSISDN:</strong></td>
                    <td>
                        <?= $search_result['customerMsisdn'] ?? 'N/A' ?>
                        <?php if (isset($search_result['customerMsisdn'])): ?>
                            <button class="action-btn" onclick="copyToClipboard('<?= $search_result['customerMsisdn'] ?>')">
                                <i class="far fa-copy"></i>
                            </button>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td><strong>Payer Account:</strong></td>
                    <td><?= $search_result['payerAccount'] ?? 'N/A' ?></td>
                </tr>
                <tr>
                    <td><strong>Payer Type:</strong></td>
                    <td><?= $search_result['payerType'] ?? 'N/A' ?></td>
                </tr>
                <tr>
                    <td><strong>Organization Short Code:</strong></td>
                    <td><?= $search_result['organizationShortCode'] ?? 'N/A' ?></td>
                </tr>
                <tr>
                    <td><strong>Service Fee:</strong></td>
                    <td>৳ <?= number_format($search_result['serviceFee'] ?? 0, 2) ?></td>
                </tr>
                <tr>
                    <td><strong>Max Refundable Amount:</strong></td>
                    <td><strong style="color: #28a745;">৳ <?= number_format($search_result['maxRefundableAmount'] ?? 0, 2) ?></strong></td>
                </tr>
                <tr>
                    <td><strong>Initiation Time (GMT):</strong></td>
                    <td><?= $search_result['initiationTime'] ?? 'N/A' ?></td>
                </tr>
                <?php if (isset($search_result['initiationTime_formatted'])): ?>
                <tr>
                    <td><strong>Initiation Time (BDT):</strong></td>
                    <td><?= $search_result['initiationTime_formatted'] ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <td><strong>Completed Time (GMT):</strong></td>
                    <td><?= $search_result['completedTime'] ?? 'N/A' ?></td>
                </tr>
                <?php if (isset($search_result['completedTime_formatted'])): ?>
                <tr>
                    <td><strong>Completed Time (BDT):</strong></td>
                    <td><?= $search_result['completedTime_formatted'] ?></td>
                </tr>
                <?php endif; ?>
                <?php if (isset($search_result['transactionReference'])): ?>
                <tr>
                    <td><strong>Transaction Reference:</strong></td>
                    <td><?= $search_result['transactionReference'] ?></td>
                </tr>
                <?php endif; ?>
            </table>
        </div>
    </div>
    
    <?php if (isset($search_result['local_data'])): ?>
    <div style="margin-top: 20px; padding: 15px; background: #e3f2fd; border-radius: 8px;">
        <h4 style="color: #0c5460; margin-bottom: 10px;">
            <i class="fas fa-database"></i> Local Database Information
        </h4>
        <p><strong>Source:</strong> <?= $search_result['local_data']['source'] ?></p>
        <p><strong>Local Amount:</strong> ৳ <?= number_format($search_result['local_data']['amount'], 2) ?></p>
        <?php if (isset($search_result['local_data']['customer_msisdn'])): ?>
            <p><strong>Customer:</strong> <?= $search_result['local_data']['customer_msisdn'] ?></p>
        <?php endif; ?>
        <?php if (isset($search_result['local_data']['receiver_msisdn'])): ?>
            <p><strong>Receiver:</strong> <?= $search_result['local_data']['receiver_msisdn'] ?></p>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    
    <div style="margin-top: 20px; text-align: right;">
        <button class="btn btn-primary" onclick="window.print()">
            <i class="fas fa-print"></i> Print
        </button>
        <button class="btn btn-success" onclick="exportTransaction()">
            <i class="fas fa-download"></i> Export JSON
        </button>
    </div>
</div>
<?php endif; ?>

<?php if ($search_result && isset($search_result['error_response'])): ?>
<div class="card">
    <div class="card-title">
        <i class="fas fa-exclamation-triangle" style="color: #dc3545;"></i> Error Response
    </div>
    
    <div class="alert alert-danger">
        <pre style="background: transparent; border: none; color: #721c24; padding: 0;"><?= htmlspecialchars(print_r($search_result['error_response'], true)) ?></pre>
    </div>
</div>
<?php endif; ?>

<script>
function setTrxID(trxID) {
    document.getElementById('trxID').value = trxID;
    document.getElementById('searchForm').submit();
}

function copyToClipboard(text) {
    navigator.clipboard.writeText(text).then(() => {
        showNotification('Copied to clipboard!', 'success');
    });
}

function exportTransaction() {
    const data = <?= json_encode($search_result) ?>;
    const dataStr = JSON.stringify(data, null, 2);
    const dataUri = 'data:application/json;charset=utf-8,'+ encodeURIComponent(dataStr);
    
    const exportFileDefaultName = 'transaction_' + (data.trxID || 'details') + '.json';
    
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

// Auto-submit on paste
document.getElementById('trxID').addEventListener('paste', function(e) {
    setTimeout(() => {
        if (this.value.length >= 5) {
            document.getElementById('searchForm').submit();
        }
    }, 100);
});

// Validate input
document.getElementById('searchForm').addEventListener('submit', function(e) {
    const trxID = document.getElementById('trxID').value.trim();
    if (!trxID.match(/^[A-Za-z0-9]+$/)) {
        e.preventDefault();
        showNotification('Please enter a valid alphanumeric Transaction ID', 'danger');
    }
});
</script>

<style>
.info-box {
    border-left: 4px solid #e2136e;
}

.example-list .badge {
    transition: all 0.3s;
    cursor: pointer;
}

.example-list .badge:hover {
    background: #e2136e;
    color: white;
    transform: translateY(-2px);
}

@media print {
    .sidebar,
    .top-bar,
    .btn,
    .action-btn,
    .example-list,
    .card:first-child {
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