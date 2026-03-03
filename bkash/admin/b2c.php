<?php
// admin/b2c_payout.php - B2C Payout (Send money to customer)
$page_title = 'B2C Payout';
$page_icon = 'exchange-alt';
require_once 'includes/auth.php';
require_once 'includes/header.php';

$conn = getDBConnection();
$payout_result = null;
$error = '';
$success = '';

// Create B2C payouts table if not exists
$conn->query("CREATE TABLE IF NOT EXISTS b2c_payouts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trx_id VARCHAR(50),
    amount DECIMAL(15,2),
    currency VARCHAR(10) DEFAULT 'BDT',
    receiver_msisdn VARCHAR(20),
    merchant_invoice_number VARCHAR(100),
    transaction_status VARCHAR(50),
    b2c_fee DECIMAL(10,2),
    completed_time DATETIME,
    raw_response TEXT,
    status VARCHAR(20),
    error_message TEXT,
    ip_address VARCHAR(45),
    initiated_by VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_trx_id (trx_id),
    INDEX idx_receiver (receiver_msisdn),
    INDEX idx_invoice (merchant_invoice_number),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Configuration
$app_key = 'cHDSQ3vX2eDv5ZMAPoPNPlnFtc';
$app_secret = 'V1hSnG1vAsc79MSjyPUC4K0RdOqWyKv28tZPb1Uol8HSRCvwzF83';
$username = '01997473177';
$password = 'V9^@JbA_$6x';
$base_url = 'https://tokenized.pay.bka.sh/v1.2.0-beta';

// Function to get token
function getB2CToken() {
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

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_payout'])) {
    $amount = trim($_POST['amount']);
    $receiver = trim($_POST['receiver_msisdn']);
    $invoice = trim($_POST['invoice']) ?? 'INV' . time();
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $initiated_by = $_SESSION['admin_username'] ?? 'admin';
    
    // Validate inputs
    $errors = [];
    
    if (empty($amount)) {
        $errors[] = "Amount is required";
    } elseif (!is_numeric($amount) || $amount < 10) {
        $errors[] = "Amount must be at least 10 BDT";
    }
    
    if (empty($receiver)) {
        $errors[] = "Receiver MSISDN is required";
    } elseif (!preg_match('/^01[0-9]{9}$/', $receiver)) {
        $errors[] = "Receiver MSISDN must be 11 digits starting with 01 (e.g., 017XXXXXXX)";
    }
    
    if (empty($errors)) {
        // Get token
        $id_token = getB2CToken();
        
        if (!$id_token) {
            $error = "Failed to authenticate with bKash API";
        } else {
            // Prepare request body
            $request_body = [
                'amount' => $amount,
                'currency' => 'BDT',
                'merchantInvoiceNumber' => $invoice,
                'receiverMSISDN' => $receiver
            ];
            
            $request_body_json = json_encode($request_body);
            
            // API URL
            $url = 'https://checkout.pay.bka.sh/v1.2.0-beta/checkout/payment/b2cPayment';
            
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
                CURLOPT_POSTFIELDS => $request_body_json,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HEADER => true,
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4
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
                
                // Log failed attempt
                logB2CPayout($conn, null, $amount, $receiver, $invoice, 'FAILED', $error, $ip, $initiated_by, $response_body);
                
            } else {
                $result = json_decode($response_body, true);
                
                // Check if successful
                if ($httpCode == 200 && isset($result['trxID']) && $result['transactionStatus'] == 'Completed') {
                    $payout_result = $result;
                    $success = "Payment sent successfully!";
                    
                    // Format time for display
                    if (isset($result['completedTime'])) {
                        $payout_result['completedTime_formatted'] = formatBkashTime($result['completedTime']);
                    }
                    
                    // Log successful payout
                    logB2CPayout($conn, $result['trxID'], $amount, $receiver, $invoice, 'SUCCESS', '', $ip, $initiated_by, $response_body);
                    
                } else {
                    $errorMsg = $result['errorMessage'] ?? $result['statusMessage'] ?? 'Payout failed';
                    $error = "Payout failed: $errorMsg";
                    
                    // Log failed attempt
                    logB2CPayout($conn, null, $amount, $receiver, $invoice, 'FAILED', $errorMsg, $ip, $initiated_by, $response_body);
                    
                    $payout_result = ['error_response' => $result];
                }
            }
        }
    } else {
        $error = implode("<br>", $errors);
    }
}

// Get recent payouts
$recent_payouts = [];
try {
    $result = $conn->query("SELECT * FROM b2c_payouts ORDER BY created_at DESC LIMIT 20");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $recent_payouts[] = $row;
        }
    }
} catch (Exception $e) {
    error_log("Error fetching payouts: " . $e->getMessage());
}

/**
 * Format bKash time string
 */
function formatBkashTime($timeStr) {
    if (empty($timeStr)) return 'N/A';
    
    try {
        // Parse format: "2019-07-14T09:54:08:815 GMT+0000"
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
 * Log B2C payout to database
 */
function logB2CPayout($conn, $trx_id, $amount, $receiver, $invoice, $status, $error_message, $ip, $initiated_by, $raw_response) {
    try {
        $stmt = $conn->prepare("INSERT INTO b2c_payouts 
            (trx_id, amount, receiver_msisdn, merchant_invoice_number, transaction_status, b2c_fee, completed_time, raw_response, status, error_message, ip_address, initiated_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $transaction_status = ($status == 'SUCCESS') ? 'Completed' : 'Failed';
        $b2c_fee = 0;
        $completed_time = null;
        
        if ($status == 'SUCCESS') {
            $response = json_decode($raw_response, true);
            $b2c_fee = $response['b2cFee'] ?? 0;
            $completed_time = isset($response['completedTime']) ? date('Y-m-d H:i:s', strtotime($response['completedTime'])) : null;
        }
        
        $stmt->bind_param("sdsssdssssss", 
            $trx_id, 
            $amount, 
            $receiver, 
            $invoice, 
            $transaction_status, 
            $b2c_fee, 
            $completed_time, 
            $raw_response, 
            $status, 
            $error_message, 
            $ip, 
            $initiated_by
        );
        
        $stmt->execute();
        $stmt->close();
    } catch (Exception $e) {
        error_log("B2C payout log error: " . $e->getMessage());
    }
}

$conn->close();
?>

<div class="row">
    <div class="col-4">
        <div class="card">
            <div class="card-title">
                <i class="fas fa-exchange-alt"></i> B2C Payout
                <span class="badge badge-info">Send Money to Customer</span>
            </div>
            
            <div class="info-box" style="background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                <p style="color: #666; font-size: 13px;">
                    <i class="fas fa-info-circle" style="color: #e2136e;"></i> 
                    Send money from your business account to a customer's bKash wallet.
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
            
            <form method="POST" action="" id="payoutForm" onsubmit="return confirmPayout()">
                <div class="form-group">
                    <label><i class="fas fa-mobile-alt"></i> Receiver MSISDN <span style="color: red;">*</span></label>
                    <input type="text" 
                           name="receiver_msisdn" 
                           id="receiver_msisdn" 
                           value="<?= htmlspecialchars($_POST['receiver_msisdn'] ?? '') ?>"
                           placeholder="01XXXXXXXXX" 
                           required
                           pattern="01[0-9]{9}"
                           title="11 digits starting with 01">
                    <small style="color: #999;">Customer's bKash wallet number (11 digits)</small>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-dollar-sign"></i> Amount (BDT) <span style="color: red;">*</span></label>
                    <input type="number" 
                           name="amount" 
                           id="amount" 
                           value="<?= htmlspecialchars($_POST['amount'] ?? '') ?>"
                           placeholder="Enter amount" 
                           required
                           min="10"
                           step="0.01">
                    <small style="color: #999;">Minimum amount: 10 BDT</small>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-file-invoice"></i> Invoice Number (Optional)</label>
                    <input type="text" 
                           name="invoice" 
                           id="invoice" 
                           value="<?= htmlspecialchars($_POST['invoice'] ?? 'INV' . time()) ?>"
                           placeholder="Enter invoice number">
                    <small style="color: #999;">Unique invoice number for tracking</small>
                </div>
                
                <div class="form-group">
                    <button type="submit" name="send_payout" class="btn btn-primary" style="width: 100%;">
                        <i class="fas fa-paper-plane"></i> Send Payment
                    </button>
                </div>
            </form>
            
            <div class="info-box" style="background: #fff3cd; padding: 15px; border-radius: 8px; margin-top: 20px;">
                <p style="color: #856404; font-size: 12px; margin: 0;">
                    <i class="fas fa-exclamation-triangle"></i> 
                    <strong>Important:</strong> This will send real money from your business account. Please verify the receiver number carefully.
                </p>
            </div>
        </div>
    </div>
    
    <div class="col-4">
        <div class="card">
            <div class="card-title">
                <i class="fas fa-clock"></i> Recent Payouts
            </div>
            
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>trxID</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recent_payouts)): ?>
                        <tr>
                            <td colspan="5" style="text-align: center; padding: 30px;">
                                <i class="fas fa-history" style="font-size: 32px; color: #ccc; margin-bottom: 10px; display: block;"></i>
                                No payouts yet
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($recent_payouts as $payout): ?>
                            <tr>
                                <td><?= date('d-m-Y H:i', strtotime($payout['created_at'])) ?></td>
                                <td><code><?= htmlspecialchars($payout['trx_id'] ?? 'N/A') ?></code></td>
                                <td><strong style="color: #e2136e;">৳ <?= number_format($payout['amount'], 2) ?></strong></td>
                                <td>
                                    <span class="badge badge-<?= $payout['status'] == 'SUCCESS' ? 'success' : 'danger' ?>">
                                        <?= $payout['status'] ?>
                                    </span>
                                </td>
                                <td>
                                    <button class="action-btn" onclick="viewPayoutDetails(<?= htmlspecialchars(json_encode($payout)) ?>)">
                                        <i class="fas fa-eye"></i>
                                    </button>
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
                <i class="fas fa-chart-pie"></i> Quick Stats
            </div>
            
            <?php
            $stats = [];
            if (!empty($recent_payouts)) {
                $total_sent = 0;
                $total_fee = 0;
                $success_count = 0;
                
                foreach ($recent_payouts as $p) {
                    if ($p['status'] == 'SUCCESS') {
                        $total_sent += $p['amount'];
                        $total_fee += $p['b2c_fee'];
                        $success_count++;
                    }
                }
                
                $stats = [
                    'total_sent' => $total_sent,
                    'total_fee' => $total_fee,
                    'success_count' => $success_count,
                    'total_count' => count($recent_payouts)
                ];
            }
            ?>
            
            <table>
                <tr>
                    <td>Total Sent:</td>
                    <td><strong style="color: #e2136e;">৳ <?= number_format($stats['total_sent'] ?? 0, 2) ?></strong></td>
                </tr>
                <tr>
                    <td>Total Fees:</td>
                    <td>৳ <?= number_format($stats['total_fee'] ?? 0, 2) ?></td>
                </tr>
                <tr>
                    <td>Success Rate:</td>
                    <td>
                        <?php 
                        $rate = ($stats['total_count'] ?? 0) > 0 
                            ? round(($stats['success_count'] ?? 0) / $stats['total_count'] * 100, 1) 
                            : 0;
                        ?>
                        <span class="badge badge-<?= $rate > 80 ? 'success' : 'warning' ?>">
                            <?= $rate ?>%
                        </span>
                    </td>
                </tr>
            </table>
        </div>
    </div>
</div>

<?php if ($payout_result && isset($payout_result['trxID'])): ?>
<!-- Success Result Modal/Display -->
<div class="card" style="border: 2px solid #28a745;">
    <div class="card-title">
        <i class="fas fa-check-circle" style="color: #28a745;"></i> Payment Successful
        <span class="badge badge-success">trxID: <?= $payout_result['trxID'] ?></span>
    </div>
    
    <div class="row">
        <div class="col-3">
            <div class="stat-box">
                <h3>Amount Sent</h3>
                <div class="stat-value">৳ <?= number_format($payout_result['amount'], 2) ?></div>
            </div>
        </div>
        
        <div class="col-3">
            <div class="stat-box">
                <h3>B2C Fee</h3>
                <div class="stat-value">৳ <?= number_format($payout_result['b2cFee'] ?? 0, 2) ?></div>
            </div>
        </div>
        
        <div class="col-3">
            <div class="stat-box">
                <h3>Receiver</h3>
                <div class="stat-value" style="font-size: 20px;"><?= $payout_result['receiverMSISDN'] ?></div>
            </div>
        </div>
        
        <div class="col-3">
            <div class="stat-box">
                <h3>Status</h3>
                <div class="stat-value" style="font-size: 20px;">
                    <span class="badge badge-success"><?= $payout_result['transactionStatus'] ?></span>
                </div>
            </div>
        </div>
    </div>
    
    <div style="background: #f8f9fa; padding: 20px; border-radius: 8px; margin-top: 20px;">
        <h4 style="margin-bottom: 15px;">Transaction Details</h4>
        
        <table>
            <tr>
                <td style="width: 200px;"><strong>Transaction ID:</strong></td>
                <td><?= $payout_result['trxID'] ?></td>
            </tr>
            <tr>
                <td><strong>Amount:</strong></td>
                <td>৳ <?= number_format($payout_result['amount'], 2) ?> <?= $payout_result['currency'] ?></td>
            </tr>
            <tr>
                <td><strong>Receiver MSISDN:</strong></td>
                <td><?= $payout_result['receiverMSISDN'] ?></td>
            </tr>
            <tr>
                <td><strong>Invoice Number:</strong></td>
                <td><?= $payout_result['merchantInvoiceNumber'] ?></td>
            </tr>
            <tr>
                <td><strong>B2C Fee:</strong></td>
                <td>৳ <?= number_format($payout_result['b2cFee'] ?? 0, 2) ?></td>
            </tr>
            <tr>
                <td><strong>Completed Time (GMT):</strong></td>
                <td><?= $payout_result['completedTime'] ?? 'N/A' ?></td>
            </tr>
            <?php if (isset($payout_result['completedTime_formatted'])): ?>
            <tr>
                <td><strong>Completed Time (BDT):</strong></td>
                <td><?= $payout_result['completedTime_formatted'] ?></td>
            </tr>
            <?php endif; ?>
        </table>
    </div>
    
    <div style="margin-top: 20px; text-align: right;">
        <button class="btn btn-primary" onclick="window.print()">
            <i class="fas fa-print"></i> Print Receipt
        </button>
        <button class="btn btn-success" onclick="exportPayout()">
            <i class="fas fa-download"></i> Export JSON
        </button>
    </div>
</div>
<?php endif; ?>

<?php if ($payout_result && isset($payout_result['error_response'])): ?>
<div class="card">
    <div class="card-title">
        <i class="fas fa-exclamation-triangle" style="color: #dc3545;"></i> Error Response
    </div>
    
    <div class="alert alert-danger">
        <pre style="background: transparent; border: none; color: #721c24; padding: 0;"><?= htmlspecialchars(print_r($payout_result['error_response'], true)) ?></pre>
    </div>
</div>
<?php endif; ?>

<!-- Payout Details Modal -->
<div id="payoutModal" class="modal">
    <div class="modal-content" style="max-width: 600px;">
        <div class="modal-header">
            <h3>Payout Details</h3>
            <span class="close" onclick="closeModal()">&times;</span>
        </div>
        <div id="payoutDetails"></div>
    </div>
</div>

<script>
function confirmPayout() {
    const amount = document.getElementById('amount').value;
    const receiver = document.getElementById('receiver_msisdn').value;
    
    if (!amount || !receiver) {
        alert('Please fill all required fields');
        return false;
    }
    
    return confirm(`Are you sure you want to send ৳${amount} to ${receiver}? This action cannot be undone.`);
}

function viewPayoutDetails(payout) {
    let response = null;
    try {
        response = JSON.parse(payout.raw_response);
    } catch(e) {
        response = { raw: payout.raw_response };
    }
    
    let html = `
        <table style="width: 100%;">
            <tr><td colspan="2"><hr></td></tr>
            <tr><td><strong>Transaction ID:</strong></td><td>${payout.trx_id || 'N/A'}</td></tr>
            <tr><td><strong>Amount:</strong></td><td><span style="color: #e2136e;">৳ ${parseFloat(payout.amount).toFixed(2)}</span></td></tr>
            <tr><td><strong>Receiver:</strong></td><td>${payout.receiver_msisdn}</td></tr>
            <tr><td><strong>Invoice:</strong></td><td>${payout.merchant_invoice_number}</td></tr>
            <tr><td><strong>B2C Fee:</strong></td><td>৳ ${parseFloat(payout.b2c_fee || 0).toFixed(2)}</td></tr>
            <tr><td><strong>Status:</strong></td><td><span class="badge badge-${payout.status == 'SUCCESS' ? 'success' : 'danger'}">${payout.transaction_status || payout.status}</span></td></tr>
            <tr><td><strong>Initiated By:</strong></td><td>${payout.initiated_by}</td></tr>
            <tr><td><strong>Date:</strong></td><td>${new Date(payout.created_at).toLocaleString()}</td></tr>
    `;
    
    if (payout.completed_time) {
        html += `<tr><td><strong>Completed Time:</strong></td><td>${new Date(payout.completed_time).toLocaleString()}</td></tr>`;
    }
    
    if (payout.error_message) {
        html += `<tr><td><strong>Error:</strong></td><td style="color: #dc3545;">${payout.error_message}</td></tr>`;
    }
    
    if (response && typeof response === 'object') {
        html += `
            <tr><td colspan="2"><hr></td></tr>
            <tr><td colspan="2"><strong>API Response:</strong></td></tr>
            <tr><td colspan="2"><pre style="background: #f8f9fa; padding: 10px; border-radius: 5px; overflow-x: auto; font-size: 12px;">${JSON.stringify(response, null, 2)}</pre></td></tr>
        `;
    }
    
    html += `</table>`;
    
    document.getElementById('payoutDetails').innerHTML = html;
    document.getElementById('payoutModal').style.display = 'flex';
}

function closeModal() {
    document.getElementById('payoutModal').style.display = 'none';
}

function exportPayout() {
    const data = <?= json_encode($payout_result) ?>;
    const dataStr = JSON.stringify(data, null, 2);
    const dataUri = 'data:application/json;charset=utf-8,'+ encodeURIComponent(dataStr);
    
    const exportFileDefaultName = 'b2c_payout_' + (data.trxID || 'failed') + '_' + new Date().toISOString().slice(0,10) + '.json';
    
    const linkElement = document.createElement('a');
    linkElement.setAttribute('href', dataUri);
    linkElement.setAttribute('download', exportFileDefaultName);
    linkElement.click();
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById('payoutModal');
    if (event.target == modal) {
        modal.style.display = 'none';
    }
}
</script>

<style>
.info-box {
    border-left: 4px solid #e2136e;
}

@media print {
    .sidebar,
    .top-bar,
    .btn,
    .action-btn,
    .card:first-child,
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