<?php
// update_order_status.php
require_once '../config/init.php';
requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $order_id = intval($_POST['order_id']);
    $status = trim($_POST['status']);
    $reason = $_POST['reason'] ?? '';
    $user_id = $_SESSION['user_id'];
    
    if (empty($status)) {
        echo json_encode(['success' => false, 'message' => 'Status cannot be empty']);
        exit;
    }
    
    // Check if order belongs to current user
    $check_stmt = $db->conn->prepare("SELECT id, status FROM orders WHERE id = ? AND assigned_to = ?");
    $check_stmt->bind_param("ii", $order_id, $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $order = $check_result->fetch_assoc();
    
    if (!$order) {
        echo json_encode(['success' => false, 'message' => 'Order not found or not assigned to you']);
        exit;
    }
    
    // Update order status
    $update_stmt = $db->conn->prepare("UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ?");
    $update_stmt->bind_param("si", $status, $order_id);
    
    if ($update_stmt->execute()) {
        // Log the status change
        $history_stmt = $db->conn->prepare("INSERT INTO order_history (order_id, old_status, new_status, changed_by, reason) VALUES (?, ?, ?, ?, ?)");
        $history_stmt->bind_param("issis", $order_id, $order['status'], $status, $user_id, $reason);
        $history_stmt->execute();
        
        echo json_encode(['success' => true, 'message' => 'Status updated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update status']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}
?>