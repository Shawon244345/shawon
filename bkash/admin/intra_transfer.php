<?php
// admin/intra_transfer.php - Intra-Account Transfer
$page_title = 'Intra-Account Transfer';
require_once 'includes/auth.php';
require_once 'includes/header.php';

$conn = getDBConnection();
$message = '';
$error = '';

// Get recent transfers
$recent_transfers = $conn->query("SELECT * FROM intra_transfers ORDER BY created_at DESC LIMIT 20")->fetch_all(MYSQLI_ASSOC);

// Get token function
function getIntraToken() {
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
        ]),
        CURLOPT_SSL_VERIFYPEER => false, // Set to true in production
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

// Process intra-account transfer
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['process_transfer'])) {
    $amount = $_POST['amount'];
    $transfer_type = $_POST['transfer_type'];
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $initiated_by = $_SESSION['admin_username'] ?? 'admin';
    
    // Validate
    if (empty($amount) || empty($transfer_type)) {
        $error = "Amount and Transfer Type are required";
    } elseif ($amount < 10) {
        $error = "Minimum amount is 10 BDT";
    } else {
        // Get token
        $id_token = getIntraToken();
        
        if (!$id_token) {
            $error = "Failed to get authentication token";
            
            // Log failed attempt
            logIntraTransfer('', $amount, $transfer_type, 'TOKEN_ERROR', 'Failed to get token', $ip, $initiated_by);
        } else {
            // Prepare intra-account transfer data
            $transfer_data = [
                'amount' => $amount,
                'currency' => 'BDT',
                'transferType' => $transfer_type
            ];
            
            // Make API call
            $ch = curl_init('https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout/payment/intraAccountTransfer');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($transfer_data),
                CURLOPT_HTTPHEADER => [
                    'accept: application/json',
                    'content-type: application/json',
                    "Authorization: $id_token",
                    "X-APP-Key: cHDSQ3vX2eDv5ZMAPoPNPlnFtc"
                ],
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_TIMEOUT => 30
            ]);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);
            
            if ($curlError) {
                $error = "Connection error: " . $curlError;
                logIntraTransfer('', $amount, $transfer_type, 'CURL_ERROR', $curlError, $ip, $initiated_by);
            } else {
                $result = json_decode($response, true);
                
                // Determine status
                $transfer_id = $result['trxID'] ?? null;
                $status = ($httpCode == 200 && isset($result['trxID'])) ? 'SUCCESS' : 'FAILED';
                $error_message = $result['statusMessage'] ?? $result['errorMessage'] ?? json_encode($result);
                
                // Log to database
                logIntraTransfer($transfer_id, $amount, $transfer_type, $status, $error_message, $ip, $initiated_by, $response);
                
                if ($status == 'SUCCESS') {
                    $message = "Transfer successful! Transaction ID: " . $result['trxID'];
                    
                    // Get account details from response
                    $from_account = $result['fromAccount'] ?? ($transfer_type == 'Collection2Disbursement' ? 'Collection' : 'Disbursement');
                    $to_account = $result['toAccount'] ?? ($transfer_type == 'Collection2Disbursement' ? 'Disbursement' : 'Collection');
                    
                    $message .= "<br>From: $from_account";
                    $message .= "<br>To: $to_account";
                    $message .= "<br>Amount: ৳" . number_format($amount, 2);
                } else {
                    $error = "Transfer failed: " . ($result['statusMessage'] ?? 'Unknown error');
                }
            }
        }
    }
}

$conn->close();

/**
 * Log intra-account transfer
 */
function logIntraTransfer($transfer_id, $amount, $transfer_type, $status, $message, $ip, $initiated_by, $response = null) {
    try {
        $conn = getDBConnection();
        
        $stmt = $conn->prepare("INSERT INTO intra_transfers 
            (transfer_id, amount, transfer_type, status, response_data, error_message, ip_address, initiated_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        
        $stmt->bind_param("sdssssss", 
            $transfer_id, 
            $amount, 
            $transfer_type, 
            $status, 
            $response, 
            $message, 
            $ip, 
            $initiated_by
        );
        
        $stmt->execute();
        $stmt->close();
        $conn->close();
    } catch (Exception $e) {
        error_log("Intra transfer log error: " . $e->getMessage());
    }
}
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
            <div class="card-title">Intra-Account Transfer</div>
            <p style="color: #666; margin-bottom: 20px;">Transfer funds between your own bKash accounts</p>
            
            <form method="post" onsubmit="return confirmTransfer()">
                <div class="form-group">
                    <label>Amount (BDT) <span style="color: red;">*</span></label>
                    <input type="number" step="0.01" name="amount" min="10" required placeholder="Enter amount">
                    <small style="color: #999;">Minimum amount: 10 BDT</small>
                </div>
                
                <div class="form-group">
                    <label>Transfer Type <span style="color: red;">*</span></label>
                    <select name="transfer_type" required>
                        <option value="">Select Transfer Type</option>
                        <option value="Collection2Disbursement">Collection → Disbursement</option>
                        <option value="Disbursement2Collection">Disbursement → Collection</option>
                    </select>
                </div>
                
                <div style="background: #f8f9fa; padding: 15px; border-radius: 5px; margin-bottom: 20px;">
                    <h4 style="margin-bottom: 10px;">Transfer Information:</h4>
                    <p style="font-size: 14px; color: #666;">
                        <i class="fas fa-info-circle" style="color: #e2136e;"></i> 
                        <strong>Collection2Disbursement:</strong> Move money from collection account to disbursement account<br>
                        <i class="fas fa-info-circle" style="color: #e2136e;"></i> 
                        <strong>Disbursement2Collection:</strong> Move money from disbursement account to collection account
                    </p>
                </div>
                
                <button type="submit" name="process_transfer" class="btn btn-primary">Process Transfer</button>
                <button type="reset" class="btn btn-secondary">Reset</button>
            </form>
        </div>
    </div>
    
    <div class="col-4">
        <div class="card">
            <div class="card-title">Transfer Statistics</div>
            
            <?php
            $conn = getDBConnection();
            $stats = $conn->query("SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'SUCCESS' THEN 1 ELSE 0 END) as success,
                SUM(CASE WHEN status = 'FAILED' THEN 1 ELSE 0 END) as failed,
                SUM(CASE WHEN status = 'SUCCESS' THEN amount ELSE 0 END) as total_amount
                FROM intra_transfers")->fetch_assoc();
            $conn->close();
            ?>
            
            <table style="width: 100%;">
                <tr>
                    <td>Total Transfers:</td>
                    <td><strong><?= $stats['total'] ?? 0 ?></strong></td>
                </tr>
                <tr>
                    <td>Successful:</td>
                    <td><span style="color: #28a745;"><?= $stats['success'] ?? 0 ?></span></td>
                </tr>
                <tr>
                    <td>Failed:</td>
                    <td><span style="color: #dc3545;"><?= $stats['failed'] ?? 0 ?></span></td>
                </tr>
                <tr>
                    <td>Total Amount:</td>
                    <td><strong style="color: #e2136e;">৳ <?= number_format($stats['total_amount'] ?? 0, 2) ?></strong></td>
                </tr>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-title">Recent Intra-Account Transfers</div>
    
    <table>
        <thead>
            <tr>
                <th>Date/Time</th>
                <th>Transfer ID</th>
                <th>Amount</th>
                <th>Transfer Type</th>
                <th>Status</th>
                <th>Initiated By</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($recent_transfers)): ?>
            <tr>
                <td colspan="7" style="text-align: center; padding: 30px;">
                    <i class="fas fa-exchange-alt" style="font-size: 48px; color: #ccc; margin-bottom: 10px; display: block;"></i>
                    No transfers found
                </td>
            </tr>
            <?php else: ?>
                <?php foreach ($recent_transfers as $transfer): ?>
                <tr>
                    <td><?= date('d-m-Y H:i', strtotime($transfer['created_at'])) ?></td>
                    <td><strong><?= $transfer['transfer_id'] ?? 'N/A' ?></strong></td>
                    <td><strong style="color: #e2136e;">৳ <?= number_format($transfer['amount'], 2) ?></strong></td>
                    <td>
                        <?php if ($transfer['transfer_type'] == 'Collection2Disbursement'): ?>
                            <span class="badge badge-info">Collection → Disbursement</span>
                        <?php else: ?>
                            <span class="badge badge-warning">Disbursement → Collection</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge badge-<?= $transfer['status'] == 'SUCCESS' ? 'success' : 'danger' ?>">
                            <?= $transfer['status'] ?>
                        </span>
                    </td>
                    <td><?= $transfer['initiated_by'] ?></td>
                    <td>
                        <button class="action-btn" onclick="viewTransferDetails(<?= htmlspecialchars(json_encode($transfer)) ?>)">
                            <i class="fas fa-eye"></i> View
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Transfer Details Modal -->
<div id="transferModal" class="modal">
    <div class="modal-content" style="max-width: 600px;">
        <div class="modal-header">
            <h3>Transfer Details</h3>
            <span class="close" onclick="closeModal()">&times;</span>
        </div>
        <div id="transferDetails"></div>
    </div>
</div>

<script>
function confirmTransfer() {
    var amount = document.querySelector('input[name="amount"]').value;
    var type = document.querySelector('select[name="transfer_type"]').value;
    var typeText = type == 'Collection2Disbursement' ? 'Collection to Disbursement' : 'Disbursement to Collection';
    
    return confirm(`Are you sure you want to transfer ৳${amount} from ${typeText}?`);
}

function viewTransferDetails(transfer) {
    let response = null;
    try {
        response = JSON.parse(transfer.response_data);
    } catch(e) {
        response = { raw: transfer.response_data };
    }
    
    let transferType = transfer.transfer_type == 'Collection2Disbursement' ? 'Collection → Disbursement' : 'Disbursement → Collection';
    
    let html = `
        <table style="width: 100%;">
            <tr><td colspan="2"><hr></td></tr>
            <tr><td><strong>Transfer ID:</strong></td><td>${transfer.transfer_id || 'N/A'}</td></tr>
            <tr><td><strong>Amount:</strong></td><td><span style="color: #e2136e;">৳ ${parseFloat(transfer.amount).toFixed(2)}</span></td></tr>
            <tr><td><strong>Transfer Type:</strong></td><td>${transferType}</td></tr>
            <tr><td><strong>Status:</strong></td><td><span class="badge badge-${transfer.status == 'SUCCESS' ? 'success' : 'danger'}">${transfer.status}</span></td></tr>
            <tr><td><strong>Initiated By:</strong></td><td>${transfer.initiated_by}</td></tr>
            <tr><td><strong>IP Address:</strong></td><td>${transfer.ip_address || 'N/A'}</td></tr>
            <tr><td><strong>Date:</strong></td><td>${new Date(transfer.created_at).toLocaleString()}</td></tr>
    `;
    
    if (transfer.error_message && transfer.error_message != 'null' && transfer.error_message != '') {
        html += `<tr><td><strong>Error:</strong></td><td style="color: #dc3545;">${transfer.error_message}</td></tr>`;
    }
    
    if (response && response != 'null') {
        html += `
            <tr><td colspan="2"><hr></td></tr>
            <tr><td colspan="2"><strong>API Response:</strong></td></tr>
            <tr><td colspan="2"><pre style="background: #f5f5f5; padding: 10px; border-radius: 5px; overflow-x: auto; font-size: 12px;">${JSON.stringify(response, null, 2)}</pre></td></tr>
        `;
    }
    
    html += `</table>`;
    
    document.getElementById('transferDetails').innerHTML = html;
    document.getElementById('transferModal').style.display = 'flex';
}

function closeModal() {
    document.getElementById('transferModal').style.display = 'none';
}

// Close modal when clicking outside
window.onclick = function(event) {
    let modal = document.getElementById('transferModal');
    if (event.target == modal) {
        modal.style.display = 'none';
    }
}
</script>

<?php require_once 'includes/footer.php'; ?>