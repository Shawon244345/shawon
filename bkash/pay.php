<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'db_config.php';

$app_key = 'cHDSQ3vX2eDv5ZMAPoPNPlnFtc';
$app_secret = 'V1hSnG1vAsc79MSjyPUC4K0RdOqWyKv28tZPb1Uol8HSRCvwzF83';
$username = '01997473177';
$password = 'V9^@JbA_$6x';

$base_url = 'https://tokenized.pay.bka.sh/v1.2.0-beta';
$callbackURL = 'https://app.egoluck.com/bkash/success.php';

if (!isset($_GET['amount'])) {
    logPaymentEvent('', 'ERROR', 'Amount missing from request');
    die('Amount missing');
}

$amount = $_GET['amount'];
$invoice = 'INV' . time();
$ip_address = $_SERVER['REMOTE_ADDR'] ?? '';
$user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';

// Log payment initiation
logPaymentEvent('', 'INITIATED', "Payment initiated for amount: $amount, invoice: $invoice");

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

$tokenResponse = curl_exec($token);
$curlError = curl_error($token);
curl_close($token);

if ($curlError) {
    logPaymentEvent('', 'CURL_ERROR', "CURL Error: $curlError");
    die("Connection error: $curlError");
}

$tokenRes = json_decode($tokenResponse, true);

if (!isset($tokenRes['id_token'])) {
    $errorMsg = 'Token error: ' . json_encode($tokenRes);
    logPaymentEvent('', 'TOKEN_ERROR', $errorMsg);
    die('Token error - Check logs');
}

$id_token = $tokenRes['id_token'];
logPaymentEvent('', 'TOKEN_SUCCESS', 'Token obtained successfully');

/* ==== CREATE PAYMENT ==== */
$create = curl_init($base_url . '/tokenized/checkout/create');
curl_setopt_array($create, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: ' . $id_token,
        'X-APP-Key: ' . $app_key
    ],
    CURLOPT_POSTFIELDS => json_encode([
        'mode' => '0011',
        'amount' => $amount,
        'currency' => 'BDT',
        'intent' => 'sale',
        'payerReference' => $invoice,
        'merchantInvoiceNumber' => $invoice,
        'callbackURL' => $callbackURL
    ])
]);

$createResponse = curl_exec($create);
$curlError = curl_error($create);
curl_close($create);

if ($curlError) {
    logPaymentEvent('', 'CURL_ERROR', "Create payment CURL Error: $curlError");
    die("Connection error: $curlError");
}

$res = json_decode($createResponse, true);

// Save the create payment response to database
savePaymentAttempt($res, $amount, $invoice, $ip_address, $user_agent);

if (isset($res['bkashURL'])) {
    // Payment created successfully, redirect to bKash
    logPaymentEvent($res['paymentID'] ?? '', 'REDIRECT', "Redirecting to bKash URL for invoice: $invoice");
    header("Location: " . $res['bkashURL']);
    exit;
}

// If we get here, payment creation failed
logPaymentEvent('', 'CREATE_FAILED', "Payment creation failed: " . json_encode($res));
echo "<h3>Payment Creation Failed</h3>";
echo "<pre>";
print_r($res);
echo "</pre>";
echo "<p><a href='index.php'>Try Again</a></p>";

/**
 * Save payment attempt to database
 */
function savePaymentAttempt($response, $amount, $invoice, $ip, $user_agent) {
    try {
        $conn = getDBConnection();
        
        // Extract data from response
        $paymentID = $response['paymentID'] ?? null;
        $bkashURL = $response['bkashURL'] ?? null;
        $status = isset($response['bkashURL']) ? 'PENDING' : 'FAILED';
        $error_message = isset($response['errorMessage']) ? $response['errorMessage'] : (isset($response['statusMessage']) ? $response['statusMessage'] : json_encode($response));
        
        // Insert into a payment_attempts table (create this table if not exists)
        $conn->query("CREATE TABLE IF NOT EXISTS payment_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            payment_id VARCHAR(100),
            amount DECIMAL(10,2),
            invoice_number VARCHAR(50),
            status VARCHAR(20),
            bkash_url TEXT,
            response_data TEXT,
            error_message TEXT,
            ip_address VARCHAR(45),
            user_agent TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_payment_id (payment_id),
            INDEX idx_invoice (invoice_number)
        )");
        
        $stmt = $conn->prepare("INSERT INTO payment_attempts 
            (payment_id, amount, invoice_number, status, bkash_url, response_data, error_message, ip_address, user_agent) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $response_data = json_encode($response);
        $stmt->bind_param("sdsssssss", 
            $paymentID, 
            $amount, 
            $invoice, 
            $status, 
            $bkashURL, 
            $response_data, 
            $error_message, 
            $ip, 
            $user_agent
        );
        
        $stmt->execute();
        $stmt->close();
        $conn->close();
        
    } catch (Exception $e) {
        error_log("Save payment attempt error: " . $e->getMessage());
    }
}
?>