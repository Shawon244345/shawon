<?php
// db_config.php
error_reporting(E_ALL);
ini_set('display_errors', 1);

define('DB_HOST', 'localhost');
define('DB_USER', 'damalbdc_bkash'); // Change this
define('DB_PASS', 'damalbdc_bkash'); // Change this
define('DB_NAME', 'damalbdc_bkash');

function getDBConnection() {
    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        
        if ($conn->connect_error) {
            throw new Exception("Connection failed: " . $conn->connect_error);
        }
        
        $conn->set_charset("utf8mb4");
        return $conn;
    } catch (Exception $e) {
        // If database doesn't exist, try to create it
        if (strpos($e->getMessage(), 'Unknown database') !== false) {
            try {
                $conn = new mysqli(DB_HOST, DB_USER, DB_PASS);
                $conn->query("CREATE DATABASE IF NOT EXISTS " . DB_NAME);
                $conn->select_db(DB_NAME);
                
                // Create tables
                $conn->query("CREATE TABLE IF NOT EXISTS payments (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    transaction_id VARCHAR(50) UNIQUE,
                    payment_id VARCHAR(100),
                    amount DECIMAL(10,2),
                    currency VARCHAR(10) DEFAULT 'BDT',
                    customer_msisdn VARCHAR(20),
                    merchant_invoice_number VARCHAR(50),
                    payment_execute_time DATETIME,
                    payment_status VARCHAR(20) DEFAULT 'Pending',
                    reference_no VARCHAR(100),
                    payment_method VARCHAR(50) DEFAULT 'bKash Wallet',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_transaction_id (transaction_id),
                    INDEX idx_created_at (created_at)
                )");
                
                $conn->query("CREATE TABLE IF NOT EXISTS payment_logs (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    transaction_id VARCHAR(50),
                    log_type VARCHAR(50),
                    log_message TEXT,
                    ip_address VARCHAR(45),
                    user_agent TEXT,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_log_type (log_type),
                    INDEX idx_created_at (created_at)
                )");
                
                return $conn;
            } catch (Exception $e2) {
                die("Could not create database: " . $e2->getMessage());
            }
        }
        die("Database connection error: " . $e->getMessage());
    }
}

function savePaymentToDatabase($paymentData) {
    try {
        $conn = getDBConnection();
        
        // Check if payment exists
        $checkStmt = $conn->prepare("SELECT id FROM payments WHERE transaction_id = ?");
        $checkStmt->bind_param("s", $paymentData['trxID']);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        
        if ($checkResult->num_rows > 0) {
            // Update
            $stmt = $conn->prepare("UPDATE payments SET 
                payment_id = ?, 
                amount = ?, 
                customer_msisdn = ?, 
                merchant_invoice_number = ?, 
                payment_execute_time = ?,
                payment_status = 'Completed'
                WHERE transaction_id = ?");
                
            $stmt->bind_param("sdssss", 
                $paymentData['paymentID'],
                $paymentData['amount'],
                $paymentData['customerMsisdn'],
                $paymentData['merchantInvoiceNumber'],
                $paymentData['paymentExecuteTime'],
                $paymentData['trxID']
            );
        } else {
            // Insert
            $stmt = $conn->prepare("INSERT INTO payments 
                (transaction_id, payment_id, amount, customer_msisdn, merchant_invoice_number, payment_execute_time, payment_status, reference_no) 
                VALUES (?, ?, ?, ?, ?, ?, 'Completed', ?)");
                
            $stmt->bind_param("ssdssss", 
                $paymentData['trxID'],
                $paymentData['paymentID'],
                $paymentData['amount'],
                $paymentData['customerMsisdn'],
                $paymentData['merchantInvoiceNumber'],
                $paymentData['paymentExecuteTime'],
                $paymentData['paymentID']
            );
        }
        
        $result = $stmt->execute();
        $stmt->close();
        $conn->close();
        return $result;
        
    } catch (Exception $e) {
        error_log("Save payment error: " . $e->getMessage());
        logPaymentEvent($paymentData['trxID'] ?? 'unknown', 'DB_ERROR', $e->getMessage());
        return false;
    }
}

function logPaymentEvent($transaction_id, $log_type, $log_message) {
    try {
        $conn = getDBConnection();
        
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? '';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        $stmt = $conn->prepare("INSERT INTO payment_logs (transaction_id, log_type, log_message, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $transaction_id, $log_type, $log_message, $ip_address, $user_agent);
        $stmt->execute();
        $stmt->close();
        $conn->close();
    } catch (Exception $e) {
        error_log("Logging error: " . $e->getMessage());
    }
}
?>