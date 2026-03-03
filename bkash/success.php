<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'db_config.php';

/* ==== CONFIG ==== */
$app_key = 'cHDSQ3vX2eDv5ZMAPoPNPlnFtc';
$app_secret = 'V1hSnG1vAsc79MSjyPUC4K0RdOqWyKv28tZPb1Uol8HSRCvwzF83';
$username = '01997473177';
$password = 'V9^@JbA_$6x';
$base_url = 'https://tokenized.pay.bka.sh/v1.2.0-beta';

// Log the callback
$paymentID = isset($_GET['paymentID']) ? $_GET['paymentID'] : 'unknown';
$status = isset($_GET['status']) ? $_GET['status'] : 'unknown';
logPaymentEvent($paymentID, 'CALLBACK', "Callback received - Status: $status, GET: " . json_encode($_GET));

/* ==== VALIDATE ==== */
if (!isset($_GET['paymentID']) || !isset($_GET['status'])) {
    logPaymentEvent('', 'ERROR', 'Invalid callback - missing parameters');
    header("Location: failed.php?error=invalid_callback");
    exit;
}

$paymentID = $_GET['paymentID'];
$status = $_GET['status'];

// Update payment attempt status
updatePaymentAttemptStatus($paymentID, $status);

if ($status !== 'success') {
    logPaymentEvent($paymentID, 'FAILED', "Payment failed with status: $status");
    header("Location: failed.php?paymentID=$paymentID&status=$status");
    exit;
}

/* ==== TOKEN ==== */
$token = curl_init($base_url . '/tokenized/checkout/token/grant');
curl_setopt_array($token, [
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
$t = json_decode(curl_exec($token), true);
curl_close($token);
$id_token = $t['id_token'] ?? null;

if (!$id_token) {
    logPaymentEvent($paymentID, 'TOKEN_ERROR', 'Failed to get token for execution');
    header("Location: failed.php?error=token_error");
    exit;
}

/* ==== EXECUTE ==== */
$exec = curl_init($base_url . '/tokenized/checkout/execute');
curl_setopt_array($exec, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: ' . $id_token,
        'X-APP-Key: ' . $app_key
    ],
    CURLOPT_POSTFIELDS => json_encode(['paymentID' => $paymentID])
]);
$execResponse = curl_exec($exec);
$curlError = curl_error($exec);
curl_close($exec);

if ($curlError) {
    logPaymentEvent($paymentID, 'EXECUTE_ERROR', "CURL Error: $curlError");
    header("Location: failed.php?error=curl_error");
    exit;
}

$res = json_decode($execResponse, true);

// Log the execute response
logPaymentEvent($paymentID, 'EXECUTE_RESPONSE', json_encode($res));

if (!isset($res['trxID'])) {
    logPaymentEvent($paymentID, 'EXECUTE_FAILED', "Execute failed: " . json_encode($res));
    header("Location: failed.php?error=execute_failed");
    exit;
}

// Save successful payment to database
$saveResult = savePaymentToDatabase($res);

if ($saveResult) {
    logPaymentEvent($res['trxID'], 'SUCCESS', 'Payment successfully saved to database');
    
    // Update payment attempt status
    updatePaymentAttemptStatus($paymentID, 'COMPLETED', $res['trxID']);
} else {
    logPaymentEvent($res['trxID'], 'DB_ERROR', 'Failed to save payment to database');
}

// Additional details for display
$customerName = isset($res['customerMsisdn']) ? 'Customer ' . substr($res['customerMsisdn'], -4) : 'Customer';
$invoiceNo = isset($res['merchantInvoiceNumber']) ? $res['merchantInvoiceNumber'] : 'INV-' . time();
$paymentMethod = 'bKash Wallet';
$paymentTime = date('d M Y, h:i A', strtotime($res['paymentExecuteTime'] ?? 'now'));
$currency = 'BDT';
$statusColor = '#00C853';
$statusText = 'Completed';
$referenceNo = $paymentID;
?>

<!-- Your existing HTML success page here -->
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Successful - bKash</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f5f5f5; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; padding: 20px; }
        .success-card { background: white; max-width: 500px; width: 100%; padding: 30px; border-radius: 10px; box-shadow: 0 2px 20px rgba(0,0,0,0.1); }
        .header { background: #e2136e; color: white; padding: 20px; text-align: center; margin: -30px -30px 20px -30px; border-radius: 10px 10px 0 0; }
        .amount { font-size: 36px; font-weight: bold; margin: 20px 0; color: #e2136e; text-align: center; }
        .detail-row { display: flex; justify-content: space-between; padding: 12px 0; border-bottom: 1px solid #eee; }
        .detail-label { color: #666; font-weight: 500; }
        .detail-value { font-weight: 600; color: #333; }
        .btn { display: inline-block; padding: 12px 30px; background: #e2136e; color: white; text-decoration: none; border-radius: 5px; margin-top: 20px; }
        .btn:hover { background: #c40c5e; }
        .footer { text-align: center; margin-top: 20px; color: #999; font-size: 12px; }
    </style>
</head>
<body>
    <div class="success-card">
        <div class="header">
            <h2>✅ Payment Successful</h2>
        </div>
        
        <div class="amount">৳ <?= number_format($res['amount'], 2) ?></div>
        
        <div class="detail-row">
            <span class="detail-label">Transaction ID:</span>
            <span class="detail-value"><?= $res['trxID'] ?></span>
        </div>
        
        <div class="detail-row">
            <span class="detail-label">Date & Time:</span>
            <span class="detail-value"><?= $paymentTime ?></span>
        </div>
        
        <div class="detail-row">
            <span class="detail-label">Customer:</span>
            <span class="detail-value"><?= $customerName ?></span>
        </div>
        
        <div class="detail-row">
            <span class="detail-label">Invoice No:</span>
            <span class="detail-value"><?= $invoiceNo ?></span>
        </div>
        
        <div class="detail-row">
            <span class="detail-label">Payment Method:</span>
            <span class="detail-value">bKash</span>
        </div>
        
        <div class="detail-row">
            <span class="detail-label">Status:</span>
            <span class="detail-value" style="color: #00C853;">Completed</span>
        </div>
        
        <div style="text-align: center;">
            <a href="index.php" class="btn">Pay Again</a>
        </div>
        
        <div class="footer">
            <p>Thank you for your payment</p>
            <p>Receipt generated: <?= date('d/m/Y H:i:s') ?></p>
        </div>
    </div>
</body>
</html>

<?php
/**
 * Update payment attempt status
 */
function updatePaymentAttemptStatus($paymentID, $status, $transactionID = null) {
    try {
        $conn = getDBConnection();
        
        // Check if payment_attempts table exists
        $conn->query("CREATE TABLE IF NOT EXISTS payment_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            payment_id VARCHAR(100),
            amount DECIMAL(10,2),
            invoice_number VARCHAR(50),
            status VARCHAR(20),
            bkash_url TEXT,
            response_data TEXT,
            error_message TEXT,
            transaction_id VARCHAR(50),
            ip_address VARCHAR(45),
            user_agent TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_payment_id (payment_id),
            INDEX idx_status (status)
        )");
        
        // Update status
        $stmt = $conn->prepare("UPDATE payment_attempts SET status = ?, transaction_id = ? WHERE payment_id = ?");
        $stmt->bind_param("sss", $status, $transactionID, $paymentID);
        $stmt->execute();
        $stmt->close();
        $conn->close();
    } catch (Exception $e) {
        error_log("Update payment attempt error: " . $e->getMessage());
    }
}
?>