<?php
// send_to_courier.php
require_once '../config/init.php';
requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $order_id = intval($_POST['order_id']);
    $user_id = $_SESSION['user_id'];
    
    // Check if order belongs to current user
    $check_stmt = $db->conn->prepare("SELECT id, order_number, customer_name, customer_phone, customer_address, total_amount, consignment_id 
                                     FROM orders WHERE id = ? AND assigned_to = ?");
    $check_stmt->bind_param("ii", $order_id, $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $order_data = $check_result->fetch_assoc();
    
    if (!$order_data) {
        echo json_encode(['success' => false, 'message' => 'Order not found or not assigned to you']);
        exit;
    }
    
    if (!empty($order_data['consignment_id'])) {
        echo json_encode(['success' => false, 'message' => 'Order already sent to courier']);
        exit;
    }
    
    // Get API settings
    $settings_result = $db->conn->query("SELECT courier_base_url, api_key, api_secret FROM settings LIMIT 1");
    $settings = $settings_result->fetch_assoc();
    
    $api_url = $settings['courier_base_url'] ?? '';
    $api_key = $settings['api_key'] ?? '';
    $secret_key = $settings['api_secret'] ?? '';
    
    // Check if API settings are configured
    if (empty($api_url) || empty($api_key) || empty($secret_key)) {
        echo json_encode(['success' => false, 'message' => 'Courier API not configured']);
        exit;
    }
    
    // Get order items for description
    $items_query = "SELECT p.name, oi.quantity, pv.size, pv.color 
                    FROM order_items oi
                    LEFT JOIN products p ON oi.product_id = p.id
                    LEFT JOIN product_variants pv ON oi.variant_id = pv.id
                    WHERE oi.order_id = ?";
    $items_stmt = $db->conn->prepare($items_query);
    $items_stmt->bind_param("i", $order_id);
    $items_stmt->execute();
    $items_result = $items_stmt->get_result();
    
    $item_descriptions = [];
    while ($item = $items_result->fetch_assoc()) {
        $desc = $item['name'];
        if ($item['size'] || $item['color']) {
            $desc .= " (";
            if ($item['size']) $desc .= $item['size'];
            if ($item['size'] && $item['color']) $desc .= "/";
            if ($item['color']) $desc .= $item['color'];
            $desc .= ")";
        }
        $desc .= " x" . $item['quantity'];
        $item_descriptions[] = $desc;
    }
    
    $item_description = implode(", ", $item_descriptions);
    if (empty($item_description)) {
        $item_description = "Shoes Order";
    }
    
    // Prepare API data for Packzy
    $post_data = [
        'invoice' => $order_data['order_number'],
        'recipient_name' => $order_data['customer_name'],
        'recipient_phone' => $order_data['customer_phone'],
        'recipient_address' => $order_data['customer_address'],
        'recipient_email' => '',
        'alternative_phone' => '',
        'item_description' => $item_description,
        'cod_amount' => (string)$order_data['total_amount'],
        'status' => 'in_review',
        'note' => 'Order from Shoes Management System'
    ];
    
    // Send to API
    $ch = curl_init($api_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($post_data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'api-key: ' . $api_key,
        'secret-key: ' . $secret_key,
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    
    if ($response && $http_code == 200) {
        $result = json_decode($response, true);
        
        if (isset($result['status']) && $result['status'] == 200 && isset($result['consignment'])) {
            $consignment_id = $result['consignment']['consignment_id'];
            $tracking_code = $result['consignment']['tracking_code'];
            
            // Update order with consignment info AND SET STATUS TO 'shipped'
            $update_stmt = $db->conn->prepare("UPDATE orders SET consignment_id = ?, tracking_code = ?, status = 'shipped', updated_at = NOW() WHERE id = ?");
            $update_stmt->bind_param("ssi", $consignment_id, $tracking_code, $order_id);
            
            if ($update_stmt->execute()) {
                // Add to order history
                $history_stmt = $db->conn->prepare("INSERT INTO order_history (order_id, old_status, new_status, changed_by, reason) VALUES (?, ?, ?, ?, ?)");
                $old_status = $order_data['status'];
                $reason = "Sent to Packzy Courier. Consignment ID: $consignment_id, Tracking Code: $tracking_code";
                $history_stmt->bind_param("issis", $order_id, $old_status, 'shipped', $user_id, $reason);
                $history_stmt->execute();
                
                echo json_encode([
                    'success' => true,
                    'message' => 'Order sent to courier successfully!',
                    'consignment_id' => $consignment_id,
                    'tracking_code' => $tracking_code
                ]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to update order']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'API Error: ' . ($result['message'] ?? 'Unknown error')]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => "Failed to connect to courier API. HTTP Code: $http_code" . ($curl_error ? " - cURL Error: $curl_error" : "")]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}
?>