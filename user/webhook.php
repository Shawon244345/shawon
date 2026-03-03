<?php
require_once '../config/init.php'; // Database connection + $db variable

$conn = $db->conn; // Make short alias

// ==========================
// AUTO CREATE TABLES (safe)
// ==========================

// 1) Table: courier_webhook_log
$conn->query("
CREATE TABLE IF NOT EXISTS courier_webhook_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    consignment_id VARCHAR(100),
    status VARCHAR(100),
    note TEXT,
    courier_payload JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
");

// 2) Table: courier_tracking_history
$conn->query("
CREATE TABLE IF NOT EXISTS courier_tracking_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    consignment_id VARCHAR(100),
    status VARCHAR(100),
    description TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
");

// 3) Ensure orders table has consignment_id column
$conn->query("ALTER TABLE orders ADD COLUMN IF NOT EXISTS consignment_id VARCHAR(100)");

// ==========================
// STATUS MAPPING
// ==========================
$status_map = [
    'partial_delivered_approval_pending' => 'return',
    'partial_delivered'                  => 'return',       // Added
    'delivered_approval_pending'         => 'delivered',
    'pending'                            => 'shipped',
    'cancelled'                          => 'return',
    'in_review'                          => 'confirmed'
];

// ==========================
// READ RAW JSON DATA
// ==========================
$rawJSON = file_get_contents("php://input");
$data = json_decode($rawJSON, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(["status" => "error", "msg" => "Invalid JSON"]);
    exit;
}

// ==========================
// Extract Important Fields
// ==========================
$consignment_id = $conn->real_escape_string($data['consignment_id'] ?? '');
$courier_status = $data['status'] ?? '';
$status         = $status_map[$courier_status] ?? $courier_status; // map to DB status
$description    = $conn->real_escape_string($data['tracking_message'] ?? $data['message'] ?? '');

$payload = json_encode($data, JSON_UNESCAPED_UNICODE);

// ==========================
// SAVE RAW PAYLOAD
// ==========================
$stmt = $conn->prepare("
    INSERT INTO courier_webhook_log (consignment_id, status, note, courier_payload)
    VALUES (?, ?, ?, ?)
");
$stmt->bind_param("ssss", $consignment_id, $status, $description, $payload);
$stmt->execute();
$stmt->close();

// ==========================
// CHECK ORDER EXISTS?
// ==========================
$orderCheck = $conn->query("
    SELECT id FROM orders WHERE consignment_id='$consignment_id' LIMIT 1
");

if ($orderCheck->num_rows > 0) {

    // Update order status
    $conn->query("
        UPDATE orders 
        SET status='$status'
        WHERE consignment_id='$consignment_id'
    ");

    // Insert tracking history
    $stmt2 = $conn->prepare("
        INSERT INTO courier_tracking_history (consignment_id, status, description)
        VALUES (?, ?, ?)
    ");
    $stmt2->bind_param("sss", $consignment_id, $status, $description);
    $stmt2->execute();
    $stmt2->close();

    echo json_encode([
        "status" => "success",
        "msg" => "Order status updated",
        "consignment_id" => $consignment_id,
        "db_status" => $status
    ]);

} else {

    // Order not found
    echo json_encode([
        "status" => "ignored",
        "msg" => "Consignment not found in your system",
        "consignment_id" => $consignment_id
    ]);
}

?>
