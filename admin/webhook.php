<?php
require_once '../config/init.php';

$conn = $db->conn;
header('Content-Type: application/json');

// ==========================
// READ RAW INPUT
// ==========================
$rawJSON = file_get_contents("php://input");
$data = json_decode($rawJSON, true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Invalid JSON"]);
    exit;
}

// ==========================
// BASIC FIELDS
// ==========================
$notification_type = $data['notification_type'] ?? '';
$consignment_id    = trim($data['consignment_id'] ?? '');
$tracking_message  = trim($data['tracking_message'] ?? '');
$raw_status        = trim($data['status'] ?? '');
$payload           = json_encode($data, JSON_UNESCAPED_UNICODE);

// ==========================
// VALIDATION
// ==========================
if ($consignment_id === '') {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Missing consignment_id"]);
    exit;
}

// ==========================
// LOG RAW WEBHOOK
// ==========================
$stmt = $conn->prepare("
    INSERT INTO courier_webhook_log 
    (consignment_id, status, note, courier_payload)
    VALUES (?, ?, ?, ?)
");
$stmt->bind_param("ssss", $consignment_id, $raw_status, $tracking_message, $payload);
$stmt->execute();
$stmt->close();

// ==========================
// CHECK ORDER EXISTS
// ==========================
$stmt = $conn->prepare("
    SELECT id, status 
    FROM orders 
    WHERE consignment_id = ?
    LIMIT 1
");
$stmt->bind_param("s", $consignment_id);
$stmt->execute();
$result = $stmt->get_result();
$order = $result->fetch_assoc();
$stmt->close();

if (!$order) {
    echo json_encode([
        "status" => "ignored",
        "message" => "Order not found"
    ]);
    exit;
}

// ==========================
// TRACKING MESSAGE → STATUS MAP
// ==========================
$final_status = null;

if (stripos($tracking_message, 'Product successfully delivered') !== false) {
    $final_status = 'delivered';

} elseif (stripos($tracking_message, 'Consignment status has been updated as Pending') !== false) {
    $final_status = 'shipped';

} elseif (stripos($tracking_message, 'Consignment status has been updated as Partial_delivered') !== false) {
    $final_status = 'return';
}

// ==========================
// UPDATE ORDERS (ONLY IF MATCH FOUND)
// ==========================
if ($final_status !== null) {

    $stmt = $conn->prepare("
        UPDATE orders 
        SET status = ?
        WHERE consignment_id = ?
    ");
    $stmt->bind_param("ss", $final_status, $consignment_id);
    $stmt->execute();
    $stmt->close();
}

// ==========================
// INSERT TRACKING HISTORY (ALWAYS)
// ==========================
$log_status = $final_status ?? 'tracking';

$stmt = $conn->prepare("
    INSERT INTO courier_tracking_history
    (consignment_id, status, description)
    VALUES (?, ?, ?)
");
$stmt->bind_param("sss", $consignment_id, $log_status, $tracking_message);
$stmt->execute();
$stmt->close();

// ==========================
// RESPONSE
// ==========================
echo json_encode([
    "status" => "success",
    "order_status_updated" => $final_status,
    "notification_type" => $notification_type
]);
exit;
