<?php
// admin/email_helper.php - Email Helper Functions

function getEmailSettings() {
    $conn = getDBConnection();
    $settings = [];
    $result = $conn->query("SELECT setting_key, setting_value FROM email_settings");
    while ($row = $result->fetch_assoc()) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    $conn->close();
    return $settings;
}

function sendPaymentNotification($payment_details) {
    $settings = getEmailSettings();
    
    // Check if notifications are enabled
    if (($settings['enable_notifications'] ?? '0') != '1') {
        return ['success' => false, 'error' => 'Notifications disabled'];
    }
    
    $to_email = $settings['notification_email'] ?? '';
    if (empty($to_email)) {
        return ['success' => false, 'error' => 'No notification email configured'];
    }
    
    // Prepare email content
    $subject = "💰 New Payment Received - " . $payment_details['trxID'];
    
    $message = "
    <!DOCTYPE html>
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #e2136e; color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
            .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; }
            .details { width: 100%; border-collapse: collapse; }
            .details td { padding: 12px; border-bottom: 1px solid #ddd; }
            .details td:first-child { font-weight: bold; width: 40%; }
            .amount { font-size: 24px; color: #e2136e; font-weight: bold; text-align: center; padding: 20px; }
            .footer { text-align: center; margin-top: 20px; color: #999; font-size: 12px; }
            .badge { background: #e2136e; color: white; padding: 5px 10px; border-radius: 5px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>💰 New Payment Received</h2>
            </div>
            <div class='content'>
                <div class='amount'>
                    ৳ " . number_format($payment_details['amount'], 2) . "
                </div>
                
                <table class='details'>
                    <tr>
                        <td>Transaction ID:</td>
                        <td><strong>" . $payment_details['trxID'] . "</strong></td>
                    </tr>
                    <tr>
                        <td>Payment ID:</td>
                        <td>" . ($payment_details['paymentID'] ?? 'N/A') . "</td>
                    </tr>
                    <tr>
                        <td>Amount:</td>
                        <td><span style='color: #e2136e;'>৳ " . number_format($payment_details['amount'], 2) . "</span></td>
                    </tr>
                    <tr>
                        <td>Customer MSISDN:</td>
                        <td>" . ($payment_details['customerMsisdn'] ?? 'N/A') . "</td>
                    </tr>
                    <tr>
                        <td>Invoice Number:</td>
                        <td>" . ($payment_details['merchantInvoiceNumber'] ?? 'N/A') . "</td>
                    </tr>
                    <tr>
                        <td>Payment Time:</td>
                        <td>" . date('d-m-Y H:i:s') . "</td>
                    </tr>
                    <tr>
                        <td>Status:</td>
                        <td><span class='badge'>Completed</span></td>
                    </tr>
                </table>
                
                <div style='margin-top: 30px; padding: 15px; background: #fff3cd; border-radius: 5px;'>
                    <p style='margin: 0; color: #856404;'>
                        <strong>📌 Note:</strong> This payment has been automatically processed and recorded in your system.
                    </p>
                </div>
            </div>
            <div class='footer'>
                <p>Sent from your bKash Payment System</p>
                <p>© " . date('Y') . " Ego Luck. All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    // Send email
    return sendEmail($to_email, $subject, $message, $payment_details);
}

function sendTestEmail($to_email) {
    $subject = "🧪 Test Email from bKash Payment System";
    
    $message = "
    <!DOCTYPE html>
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #e2136e; color: white; padding: 20px; text-align: center; }
            .content { padding: 20px; }
            .success { color: #28a745; font-weight: bold; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>✅ Email Configuration Test</h2>
            </div>
            <div class='content'>
                <p>Hello,</p>
                <p>This is a test email from your bKash Payment System.</p>
                <p class='success'>✓ Your email settings are working correctly!</p>
                <p>You will now receive payment notifications at this email address.</p>
                <p>Time: " . date('d-m-Y H:i:s') . "</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    return sendEmail($to_email, $subject, $message, ['test' => true]);
}

function sendEmail($to, $subject, $html_message, $payment_details = []) {
    $settings = getEmailSettings();
    
    // Default to PHP mail if SMTP not configured
    if (empty($settings['smtp_host']) || empty($settings['smtp_user']) || empty($settings['smtp_pass'])) {
        return sendPhpMail($to, $subject, $html_message, $payment_details);
    } else {
        return sendSmtpMail($to, $subject, $html_message, $payment_details, $settings);
    }
}

function sendPhpMail($to, $subject, $html_message, $payment_details) {
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= "From: bKash Payments <noreply@" . $_SERVER['HTTP_HOST'] . ">\r\n";
    
    $success = mail($to, $subject, $html_message, $headers);
    
    // Log the email
    logEmail($to, $subject, $html_message, $payment_details, $success ? 'sent' : 'failed', $success ? '' : 'PHP mail failed');
    
    return ['success' => $success, 'error' => $success ? '' : 'Failed to send email'];
}

function sendSmtpMail($to, $subject, $html_message, $payment_details, $settings) {
    require_once 'PHPMailer/PHPMailer.php';
    require_once 'PHPMailer/SMTP.php';
    require_once 'PHPMailer/Exception.php';
    
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    
    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = $settings['smtp_host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $settings['smtp_user'];
        $mail->Password   = $settings['smtp_pass'];
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $settings['smtp_port'];
        
        // Recipients
        $mail->setFrom($settings['smtp_user'], 'bKash Payments');
        $mail->addAddress($to);
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $html_message;
        
        $mail->send();
        
        // Log success
        logEmail($to, $subject, $html_message, $payment_details, 'sent', '');
        
        return ['success' => true, 'error' => ''];
        
    } catch (Exception $e) {
        // Log failure
        logEmail($to, $subject, $html_message, $payment_details, 'failed', $mail->ErrorInfo);
        
        return ['success' => false, 'error' => $mail->ErrorInfo];
    }
}

function logEmail($to, $subject, $message, $payment_details, $status, $error) {
    try {
        $conn = getDBConnection();
        
        $stmt = $conn->prepare("INSERT INTO email_logs 
            (recipient_email, subject, message, payment_details, trx_id, amount, status, error_message) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        
        $trx_id = $payment_details['trxID'] ?? ($payment_details['trx_id'] ?? null);
        $amount = $payment_details['amount'] ?? 0;
        $payment_details_json = json_encode($payment_details);
        
        $stmt->bind_param("sssssdss", $to, $subject, $message, $payment_details_json, $trx_id, $amount, $status, $error);
        $stmt->execute();
        $stmt->close();
        $conn->close();
    } catch (Exception $e) {
        error_log("Email log error: " . $e->getMessage());
    }
}
?>