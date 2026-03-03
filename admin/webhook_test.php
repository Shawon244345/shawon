<?php

// ---------------------------
// SIMPLE WEBHOOK TEST TOOL
// ---------------------------

// Your webhook URL
$webhook_url = "https://app.egoluck.com/admin/webhook.php";

// Choose test type
$type = $_GET['type'] ?? 'status';

// Sample data for delivery_status
$delivery_status_payload = [
    "notification_type" => "delivery_status",
    "consignment_id" => 
198514722,
    "status" => "delivered",
    "tracking_message" => "Product successfully delivered",
    "updated_at" => date("Y-m-d H:i:s")
];

// Sample data for tracking_update
$tracking_update_payload = [
    "notification_type" => "tracking_update",
    "consignment_id" => 197489287,
    "tracking_message" => "Reached local hub",
    "updated_at" => date("Y-m-d H:i:s")
];

// Choose payload
$payload = ($type === 'tracking') ? $tracking_update_payload : $delivery_status_payload;

// Convert to JSON
$json_payload = json_encode($payload);

// cURL send request
$ch = curl_init($webhook_url);
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, $json_payload);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json'
]);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

// Show result
echo "<h2>Webhook Test Result</h2>";
echo "<strong>Webhook URL:</strong> $webhook_url<br><br>";
echo "<strong>Payload Sent:</strong><br>";
echo "<pre>" . print_r($payload, true) . "</pre>";

echo "<strong>Server Response ($http_code):</strong><br>";
echo "<pre>$response</pre>";

?>
