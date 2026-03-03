<?php
// admin/refund.php
$page_title = 'Process Refund';
require_once 'includes/auth.php';
require_once 'includes/header.php';

$conn = getDBConnection();
$message = '';
$error = '';

// Function to generate truly unique refund ID
function generateUniqueRefundId($conn) {
    do {
        // Use uniqid() with more entropy and add random string
        $refund_id = 'REF' . date('YmdHis') . mt_rand(1000, 9999) . substr(uniqid(), -5);
        
        // Check if this ID already exists
        $check = $conn->prepare("SELECT refund_id FROM refunds WHERE refund_id = ?");
        $check->bind_param("s", $refund_id);
        $check->execute();
        $check->store_result();
        $exists = $check->num_rows > 0;
        $check->close();
        
    } while ($exists); // Keep generating until we find a unique one
    
    return $refund_id;
}

// Get payment for refund if transaction ID is provided
$transaction = null;
if (isset($_GET['trx_id'])) {
    $trx_id = $_GET['trx_id'];
    $stmt = $conn->prepare("SELECT * FROM payments WHERE transaction_id = ?");
    $stmt->bind_param("s", $trx_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $transaction = $result->fetch_assoc();
    $stmt->close();
}

// Get recent refunds
$recent_refunds = $conn->query("SELECT * FROM refunds ORDER BY created_at DESC LIMIT 20")->fetch_all(MYSQLI_ASSOC);

// Get token for API call
function getRefundToken() {
    $app_key = 'cHDSQ3vX2eDv5ZMAPoPNPlnFtc';
$app_secret = 'V1hSnG1vAsc79MSjyPUC4K0RdOqWyKv28tZPb1Uol8HSRCvwzF83';
$username = '01997473177';
$password = 'V9^@JbA_$6x';
    $base_url = 'https://tokenized.pay.bka.sh/v1.2.0-beta';
    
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
        ])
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

// Process refund
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['process_refund'])) {
    $amount = $_POST['amount'];
    $paymentId = $_POST['paymentId'];
    $trxID = $_POST['trxID'];
    $sku = $_POST['sku'] ?? 'REFUND';
    $reason = $_POST['reason'] ?? 'Customer requested refund';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $initiated_by = $_SESSION['admin_username'] ?? 'admin';
    
    // Validate
    if (empty($amount) || empty($paymentId) || empty($trxID)) {
        $error = "Amount, Payment ID, and Transaction ID are required";
    } else {
        // Check if this transaction has already been refunded
        $check_refund = $conn->prepare("SELECT refund_id, status FROM refunds WHERE original_trx_id = ? AND status IN ('COMPLETED', 'PENDING')");
        $check_refund->bind_param("s", $trxID);
        $check_refund->execute();
        $check_refund->store_result();
        
        if ($check_refund->num_rows > 0) {
            $error = "This transaction has already been refunded or has a pending refund request";
            $check_refund->close();
        } else {
            $check_refund->close();
            
            // Get token
            $id_token = getRefundToken();
            
            if (!$id_token) {
                $error = "Failed to get authentication token";
                
                // Log the error
                logPaymentEvent($trxID, 'REFUND_TOKEN_ERROR', "Failed to get token for refund");
                
                // Save failed attempt with unique ID
                $refund_id = generateUniqueRefundId($conn);
                $stmt = $conn->prepare("INSERT INTO refunds 
                    (refund_id, original_trx_id, original_payment_id, amount, sku, reason, status, response_data, ip_address, initiated_by) 
                    VALUES (?, ?, ?, ?, ?, ?, 'TOKEN_FAILED', ?, ?, ?)");
                
                $response_data = json_encode(['error' => 'Token failed']);
                
                $stmt->bind_param("sssdsssss", 
                    $refund_id,
                    $trxID,
                    $paymentId,
                    $amount,
                    $sku,
                    $reason,
                    $response_data,
                    $ip,
                    $initiated_by
                );
                
                if (!$stmt->execute()) {
                    $error = "Database error: " . $stmt->error;
                }
                $stmt->close();
                
            } else {
                // Prepare refund data
                $refund_data = [
                    'amount' => $amount,
                    'paymentID' => $paymentId,
                    'trxID' => $trxID,
                    'sku' => $sku,
                    'reason' => $reason
                ];
                
                // Make refund API call
                $ch = curl_init();
                curl_setopt_array($ch, [
                    CURLOPT_URL => "https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout/payment/refund",
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode($refund_data),
                    CURLOPT_HTTPHEADER => [
                        "accept: application/json",
                        "content-type: application/json",
                        "Authorization: $id_token",
                        "X-APP-Key: cHDSQ3vX2eDv5ZMAPoPNPlnFtc"
                    ],
                ]);
                
                $response = curl_exec($ch);
                $err = curl_error($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                
                $result = null;
                if (!$err && $response) {
                    $result = json_decode($response, true);
                }
                
                // Generate unique refund ID
                $refund_id = generateUniqueRefundId($conn);
                $refund_amount = $result['amount'] ?? $amount;
                $execution_time = isset($result['completedTime']) ? date('Y-m-d H:i:s', strtotime($result['completedTime'])) : null;
                $response_data = json_encode($result ?? ['curl_error' => $err]);
                
                if ($err) {
                    $error = "cURL Error: " . $err;
                    $status = 'CURL_ERROR';
                    
                } elseif ($httpCode == 200 && isset($result['refundTrxID'])) {
                    // Success - use the actual refundTrxID from bKash instead of our generated one
                    $refund_id = $result['refundTrxID']; // Override with actual bKash refund ID
                    $status = 'COMPLETED';
                    $message = "Refund processed successfully! Refund ID: " . $result['refundTrxID'];
                    logPaymentEvent($trxID, 'REFUND_SUCCESS', "Refund processed: " . $result['refundTrxID']);
                    
                } else {
                    // API returned error
                    $status = 'FAILED';
                    $error = "Refund API returned: " . ($result['statusMessage'] ?? $result['errorMessage'] ?? json_encode($result));
                    logPaymentEvent($trxID, 'REFUND_API_ERROR', json_encode($result));
                }
                
                // Check if refund ID already exists (for bKash refund ID case)
                if ($status == 'COMPLETED') {
                    $check_existing = $conn->prepare("SELECT refund_id FROM refunds WHERE refund_id = ?");
                    $check_existing->bind_param("s", $refund_id);
                    $check_existing->execute();
                    $check_existing->store_result();
                    
                    if ($check_existing->num_rows > 0) {
                        // Refund ID already exists, append timestamp to make it unique
                        $refund_id = $refund_id . '_' . time();
                    }
                    $check_existing->close();
                }
                
                // Save refund attempt to database
                $stmt = $conn->prepare("INSERT INTO refunds 
                    (refund_id, original_trx_id, original_payment_id, amount, refund_amount, sku, reason, status, refund_execution_time, response_data, ip_address, initiated_by) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                
                $stmt->bind_param("sssddsssssss", 
                    $refund_id,
                    $trxID,
                    $paymentId,
                    $amount,
                    $refund_amount,
                    $sku,
                    $reason,
                    $status,
                    $execution_time,
                    $response_data,
                    $ip,
                    $initiated_by
                );
                
                if (!$stmt->execute()) {
                    // If insert fails, try one more time with a timestamp suffix
                    $refund_id = $refund_id . '_' . time();
                    
                    $stmt = $conn->prepare("INSERT INTO refunds 
                        (refund_id, original_trx_id, original_payment_id, amount, refund_amount, sku, reason, status, refund_execution_time, response_data, ip_address, initiated_by) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    
                    $stmt->bind_param("sssddsssssss", 
                        $refund_id,
                        $trxID,
                        $paymentId,
                        $amount,
                        $refund_amount,
                        $sku,
                        $reason,
                        $status,
                        $execution_time,
                        $response_data,
                        $ip,
                        $initiated_by
                    );
                    
                    if (!$stmt->execute()) {
                        $error = "Database error: " . $stmt->error;
                    }
                }
                $stmt->close();
            }
        }
    }
}

$conn->close();
?>

<!-- Rest of your HTML remains exactly the same -->
<?php if ($message): ?>
<div class="alert alert-success"><?= $message ?></div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert alert-danger"><?= $error ?></div>
<?php endif; ?>

<div class="row">
    <div class="col-4">
        <div class="card">
            <div class="card-title">Process Refund</div>
            <form method="post" onsubmit="return confirm('Are you sure you want to process this refund?')">
                <div class="form-group">
                    <label>Amount <span style="color: red;">*</span></label>
                    <input type="number" step="0.01" name="amount" value="<?= $transaction['amount'] ?? '' ?>" required>
                </div>
                
                <div class="form-group">
                    <label>Payment ID <span style="color: red;">*</span></label>
                    <input type="text" name="paymentId" value="<?= $transaction['payment_id'] ?? '' ?>" required>
                    <small style="color: #999;">From bKash response</small>
                </div>
                
                <div class="form-group">
                    <label>Transaction ID <span style="color: red;">*</span></label>
                    <input type="text" name="trxID" value="<?= $transaction['transaction_id'] ?? '' ?>" required>
                </div>
                
                <div class="form-group">
                    <label>SKU (Optional)</label>
                    <input type="text" name="sku" value="REFUND-<?= date('Ymd') ?>">
                </div>
                
                <div class="form-group">
                    <label>Reason (Optional)</label>
                    <textarea name="reason" rows="3">Customer requested refund</textarea>
                </div>
                
                <button type="submit" name="process_refund" class="btn btn-primary">Process Refund</button>
                <a href="refund.php" class="btn btn-secondary">Reset</a>
            </form>
        </div>
    </div>
    
    <div class="col-4">
        <div class="card">
            <div class="card-title">Search Transaction</div>
            <form method="get">
                <div class="form-group">
                    <label>Enter Transaction ID</label>
                    <input type="text" name="trx_id" placeholder="e.g., TST123456" value="<?= $_GET['trx_id'] ?? '' ?>">
                </div>
                <button type="submit" class="btn btn-primary">Search</button>
            </form>
            
            <?php if ($transaction): ?>
            <div style="margin-top: 20px; padding: 15px; background: #f8f9fa; border-radius: 5px;">
                <h4>Transaction Details</h4>
                <table style="width: 100%;">
                    <tr>
                        <td>Transaction ID:</td>
                        <td><strong><?= $transaction['transaction_id'] ?></strong></td>
                    </tr>
                    <tr>
                        <td>Amount:</td>
                        <td><strong style="color: #e2136e;">৳ <?= number_format($transaction['amount'], 2) ?></strong></td>
                    </tr>
                    <tr>
                        <td>Payment ID:</td>
                        <td><?= $transaction['payment_id'] ?></td>
                    </tr>
                    <tr>
                        <td>Date:</td>
                        <td><?= date('d-m-Y H:i', strtotime($transaction['created_at'])) ?></td>
                    </tr>
                    <tr>
                        <td>Customer:</td>
                        <td><?= $transaction['customer_msisdn'] ?? 'N/A' ?></td>
                    </tr>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-title">Recent Refund Requests</div>
    
    <table>
        <thead>
            <tr>
                <th>Date/Time</th>
                <th>Refund ID</th>
                <th>Original TrxID</th>
                <th>Amount</th>
                <th>Status</th>
                <th>Reason</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($recent_refunds)): ?>
            <tr>
                <td colspan="7" style="text-align: center; padding: 30px;">
                    No refund requests found
                </td>
            </tr>
            <?php else: ?>
                <?php foreach ($recent_refunds as $refund): ?>
                <tr>
                    <td><?= date('d-m-Y H:i', strtotime($refund['created_at'])) ?></td>
                    <td><strong><?= $refund['refund_id'] ?></strong></td>
                    <td><?= $refund['original_trx_id'] ?></td>
                    <td><strong style="color: #e2136e;">৳ <?= number_format($refund['amount'], 2) ?></strong></td>
                    <td>
                        <span class="badge badge-<?= 
                            $refund['status'] == 'COMPLETED' ? 'success' : 
                            ($refund['status'] == 'PENDING' ? 'warning' : 
                            ($refund['status'] == 'FAILED' ? 'danger' : 'secondary')) 
                        ?>">
                            <?= $refund['status'] ?>
                        </span>
                    </td>
                    <td><?= substr($refund['reason'] ?? '', 0, 30) ?>...</td>
                    <td>
                        <button class="action-btn" onclick='viewRefund(<?= json_encode($refund) ?>)'>
                            View
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Refund Details Modal -->
<div id="refundModal" class="modal">
    <div class="modal-content" style="max-width: 600px;">
        <div class="modal-header">
            <h3>Refund Details</h3>
            <span class="close" onclick="closeRefundModal()">&times;</span>
        </div>
        <div id="refundDetails"></div>
    </div>
</div>

<script>
function viewRefund(refund) {
    let response = null;
    try {
        response = JSON.parse(refund.response_data);
    } catch(e) {
        response = { raw: refund.response_data };
    }
    
    let html = `
        <table style="width: 100%;">
            <tr><td colspan="2"><hr></td></tr>
            <tr><td><strong>Refund ID:</strong></td><td>${refund.refund_id}</td></tr>
            <tr><td><strong>Original TrxID:</strong></td><td>${refund.original_trx_id}</td></tr>
            <tr><td><strong>Original Payment ID:</strong></td><td>${refund.original_payment_id}</td></tr>
            <tr><td><strong>Amount:</strong></td><td><span style="color: #e2136e;">৳ ${parseFloat(refund.amount).toFixed(2)}</span></td></tr>
            <tr><td><strong>Refund Amount:</strong></td><td>৳ ${parseFloat(refund.refund_amount || refund.amount).toFixed(2)}</td></tr>
            <tr><td><strong>Status:</strong></td><td><span class="badge badge-${refund.status == 'COMPLETED' ? 'success' : (refund.status == 'PENDING' ? 'warning' : 'danger')}">${refund.status}</span></td></tr>
            <tr><td><strong>SKU:</strong></td><td>${refund.sku || 'N/A'}</td></tr>
            <tr><td><strong>Reason:</strong></td><td>${refund.reason || 'N/A'}</td></tr>
            <tr><td><strong>Initiated By:</strong></td><td>${refund.initiated_by}</td></tr>
            <tr><td><strong>IP Address:</strong></td><td>${refund.ip_address}</td></tr>
            <tr><td><strong>Created At:</strong></td><td>${new Date(refund.created_at).toLocaleString()}</td></tr>
    `;
    
    if (refund.refund_execution_time) {
        html += `<tr><td><strong>Execution Time:</strong></td><td>${new Date(refund.refund_execution_time).toLocaleString()}</td></tr>`;
    }
    
    if (response) {
        html += `
            <tr><td colspan="2"><hr></td></tr>
            <tr><td colspan="2"><strong>API Response:</strong></td></tr>
            <tr><td colspan="2"><pre style="background: #f5f5f5; padding: 10px; border-radius: 5px; overflow-x: auto; font-size: 12px;">${JSON.stringify(response, null, 2)}</pre></td></tr>
        `;
    }
    
    html += `</table>`;
    
    document.getElementById('refundDetails').innerHTML = html;
    document.getElementById('refundModal').style.display = 'flex';
}

function closeRefundModal() {
    document.getElementById('refundModal').style.display = 'none';
}

// Close modal when clicking outside
window.onclick = function(event) {
    let modal = document.getElementById('refundModal');
    if (event.target == modal) {
        modal.style.display = 'none';
    }
}
</script>

<?php require_once 'includes/footer.php'; ?>