<?php
// failed.php
require_once 'db_config.php';

$paymentID = isset($_GET['paymentID']) ? $_GET['paymentID'] : 'unknown';
$status = isset($_GET['status']) ? $_GET['status'] : 'unknown';
$error = isset($_GET['error']) ? $_GET['error'] : 'unknown';

logPaymentEvent($paymentID, 'FAILED_PAGE', "Failed page viewed - Status: $status, Error: $error");

// Update payment attempt status if paymentID is known
if ($paymentID != 'unknown') {
    try {
        $conn = getDBConnection();
        $stmt = $conn->prepare("UPDATE payment_attempts SET status = 'FAILED' WHERE payment_id = ?");
        $stmt->bind_param("s", $paymentID);
        $stmt->execute();
        $stmt->close();
        $conn->close();
    } catch (Exception $e) {
        error_log("Update failed status error: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payment Failed</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f5f6fa;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
            padding: 20px;
        }
        .box {
            background: #fff;
            padding: 40px;
            border-radius: 10px;
            text-align: center;
            box-shadow: 0 2px 20px rgba(0,0,0,0.1);
            max-width: 400px;
            width: 100%;
        }
        .error-icon {
            font-size: 48px;
            color: #dc3545;
            margin-bottom: 20px;
        }
        h2 {
            color: #dc3545;
            margin-bottom: 15px;
        }
        p {
            color: #666;
            margin-bottom: 10px;
        }
        .error-detail {
            background: #f8d7da;
            color: #721c24;
            padding: 10px;
            border-radius: 5px;
            margin: 20px 0;
            font-size: 14px;
        }
        a {
            display: inline-block;
            margin-top: 20px;
            text-decoration: none;
            background: #e2136e;
            color: #fff;
            padding: 12px 30px;
            border-radius: 5px;
            transition: background 0.3s;
        }
        a:hover {
            background: #c40c5e;
        }
    </style>
</head>
<body>
    <div class="box">
        <div class="error-icon">❌</div>
        <h2>Payment Failed</h2>
        <p>Your payment could not be processed.</p>
        
        <?php if ($error != 'unknown'): ?>
        <div class="error-detail">
            Error: <?= htmlspecialchars($error) ?>
        </div>
        <?php endif; ?>
        
        <p>Please try again or contact support.</p>
        <a href="index.php">Try Again</a>
    </div>
</body>
</html>