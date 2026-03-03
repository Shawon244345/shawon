<?php
require_once '../config/init.php';
requireLogin();

$page_title = "Orders";
$active_menu = "orders";

// Get WhatsApp message template
$whatsapp_msg = "Hello! Your order is ready. Please contact us for details.";
$settings_result = $db->conn->query("SELECT whatsapp_message FROM settings LIMIT 1");
if ($settings_result && $row = $settings_result->fetch_assoc()) {
    $whatsapp_msg = $row['whatsapp_message'] ?? $whatsapp_msg;
}

// Status options
$statuses = [
    'pending' => 'Pending',
    'confirmed' => 'Confirmed',
    'shipped' => 'Shipped',
    'delivered' => 'Delivered',
    'cancelled' => 'Cancelled',
    'pre_order' => 'Pre Order',
    'hold' => 'Hold',
    'return' => 'Return'
];

// Filter parameters
$status_filter = $_GET['status'] ?? 'all';
$search = $_GET['search'] ?? '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 100;
$offset = ($page - 1) * $per_page;

// Get duplicate phone numbers
$duplicate_query = "SELECT customer_phone, COUNT(*) as count 
                   FROM orders 
                   WHERE customer_phone != '' 
                   GROUP BY customer_phone 
                   HAVING count > 1";
$duplicate_result = $db->conn->query($duplicate_query);
$duplicate_phones = [];
while ($row = $duplicate_result->fetch_assoc()) {
    $duplicate_phones[] = $row['customer_phone'];
}

// Base query for counting
$count_query = "SELECT COUNT(*) as total FROM orders WHERE 1=1";
$params = [];
$types = '';

if ($status_filter != 'all') {
    $count_query .= " AND status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

if (!empty($search)) {
    $count_query .= " AND (customer_name LIKE ? OR customer_phone LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= 'ss';
}

// Get total count
$count_stmt = $db->conn->prepare($count_query);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$count_result = $count_stmt->get_result()->fetch_assoc();
$total_orders = $count_result['total'];
$total_pages = ceil($total_orders / $per_page);

// Base query for orders
$query = "SELECT * FROM orders WHERE 1=1";

if ($status_filter != 'all') {
    $query .= " AND status = ?";
}

if (!empty($search)) {
    $query .= " AND (customer_name LIKE ? OR customer_phone LIKE ?)";
}

$query .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
$params[] = $per_page;
$params[] = $offset;
$types .= 'ii';

// Execute query
$stmt = $db->conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$orders_result = $stmt->get_result();

// Handle Bulk Send to Courier
if (isset($_POST['bulk_send_to_courier'])) {
    $selected_orders = $_POST['selected_orders'] ?? [];
    
    if (empty($selected_orders)) {
        $_SESSION['error_msg'] = "Please select orders to send!";
        header("Location: orders.php?status=" . urlencode($status_filter) . "&search=" . urlencode($search) . "&page=" . $page);
        exit();
    }
    
    // Get API settings
    $settings_result = $db->conn->query("SELECT courier_base_url, api_key, api_secret FROM settings LIMIT 1");
    $settings = $settings_result->fetch_assoc();
    
    $api_url = $settings['courier_base_url'] ?? '';
    $api_key = $settings['api_key'] ?? '';
    $secret_key = $settings['api_secret'] ?? '';
    
    if (empty($api_url) || empty($api_key) || empty($secret_key)) {
        $_SESSION['error_msg'] = "Courier API not configured!";
        header("Location: orders.php?status=" . urlencode($status_filter) . "&search=" . urlencode($search) . "&page=" . $page);
        exit();
    }
    
    $bulk_data = [];
    $success_count = 0;
    $error_count = 0;
    
    foreach ($selected_orders as $order_id) {
        $order_id = intval($order_id);
        
        // Fetch order details
        $order_query = "SELECT o.* FROM orders o WHERE o.id = ? AND o.consignment_id IS NULL";
        $order_stmt = $db->conn->prepare($order_query);
        $order_stmt->bind_param("i", $order_id);
        $order_stmt->execute();
        $order_data = $order_stmt->get_result()->fetch_assoc();
        
        if ($order_data) {
            // Get order items with images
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
                    if ($item['size'] && $item['color']) $desc .= '/';
                    if ($item['color']) $desc .= $item['color'];
                    $desc .= ")";
                }
                $desc .= " x " . $item['quantity'];
                $item_descriptions[] = $desc;
            }
            
            $item_description = implode(", ", $item_descriptions);
            if (empty($item_description)) {
                $item_description = "Order Items";
            }
            
            // Prepare bulk data
            $bulk_data[] = [
                'invoice' => $order_data['order_number'],
                'recipient_name' => $order_data['customer_name'],
                'recipient_phone' => $order_data['customer_phone'],
                'recipient_address' => $order_data['customer_address'],
                'recipient_email' => '',
                'alternative_phone' => '',
                'item_description' => substr($item_description, 0, 150),
                'cod_amount' => (string)$order_data['total_amount'],
                'status' => 'in_review',
                'note' => 'Order from website'
            ];
        }
    }
    
    if (!empty($bulk_data)) {
        // Send bulk request
        $ch = curl_init($api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($bulk_data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'api-key: ' . trim($api_key),
            'secret-key: ' . trim($secret_key)
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($response && $http_code == 200) {
            $result = json_decode($response, true);
            
            if (isset($result['status']) && $result['status'] == 200 && isset($result['data'])) {
                // Update orders with consignment info
                foreach ($result['data'] as $response_data) {
                    if (isset($response_data['consignment_id'])) {
                        $consignment_id = $response_data['consignment_id'];
                        $invoice = $response_data['invoice'];
                        $tracking_code = $response_data['tracking_code'] ?? '';
                        
                        // Update order
                        $update_stmt = $db->conn->prepare("UPDATE orders SET 
                            consignment_id = ?, 
                            tracking_code = ?,
                            status = 'confirmed',
                            updated_at = NOW() 
                            WHERE order_number = ? AND consignment_id IS NULL");
                        $update_stmt->bind_param("sss", $consignment_id, $tracking_code, $invoice);
                        
                        if ($update_stmt->execute()) {
                            $success_count++;
                        } else {
                            $error_count++;
                        }
                    } else {
                        $error_count++;
                    }
                }
                
                if ($success_count > 0) {
                    $_SESSION['success_msg'] = "Successfully sent $success_count orders to courier!";
                }
                if ($error_count > 0) {
                    $_SESSION['error_msg'] = "$error_count orders failed to update.";
                }
            } else {
                $_SESSION['error_msg'] = "API Error: " . ($result['message'] ?? 'Unknown error');
            }
        } else {
            $_SESSION['error_msg'] = "Failed to connect to courier API. HTTP Code: $http_code";
        }
    } else {
        $_SESSION['error_msg'] = "No valid orders selected!";
    }
    
    header("Location: orders.php?status=" . urlencode($status_filter) . "&search=" . urlencode($search) . "&page=" . $page);
    exit();
}

// Handle Edit Order
if (isset($_GET['edit_order'])) {
    $order_id = intval($_GET['edit_order']);
    header("Location: edit_order.php?id=$order_id&page=$page&status=$status_filter&search=" . urlencode($search));
    exit();
}

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $order_id = intval($_POST['order_id']);
    $new_status = $_POST['status'];
    
    $stmt = $db->conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
    $stmt->bind_param("si", $new_status, $order_id);
    
    if ($stmt->execute()) {
        $_SESSION['success_msg'] = "Status updated!";
    } else {
        $_SESSION['error_msg'] = "Update failed!";
    }
    
    header("Location: orders.php?status=" . urlencode($status_filter) . "&search=" . urlencode($search) . "&page=" . $page);
    exit();
}

// Handle delete
if (isset($_GET['delete'])) {
    $order_id = intval($_GET['delete']);
    
    $check_stmt = $db->conn->prepare("SELECT status FROM orders WHERE id = ?");
    $check_stmt->bind_param("i", $order_id);
    $check_stmt->execute();
    $order = $check_stmt->get_result()->fetch_assoc();
    
    if ($order['status'] === 'pending') {
        // Delete order items
        $db->conn->query("DELETE FROM order_items WHERE order_id = $order_id");
        
        // Delete order
        $delete_stmt = $db->conn->prepare("DELETE FROM orders WHERE id = ?");
        $delete_stmt->bind_param("i", $order_id);
        
        if ($delete_stmt->execute()) {
            $_SESSION['success_msg'] = "Order deleted!";
        } else {
            $_SESSION['error_msg'] = "Delete failed!";
        }
    } else {
        $_SESSION['error_msg'] = "Only pending orders can be deleted!";
    }
    
    header("Location: orders.php?status=" . urlencode($status_filter) . "&search=" . urlencode($search) . "&page=" . $page);
    exit();
}
?>

<?php include '../includes/header.php'; ?>

<style>
/* Full page styling */
html, body {
    height: 100%;
    background: #f8f9fa;
}

.container-fluid {
    min-height: calc(100vh - 70px);
}

/* Status colors */
.status-badge {
    font-size: 0.75rem;
    padding: 4px 8px;
    border-radius: 4px;
}

.bg-pending { background-color: #ffc107 !important; }
.bg-confirmed { background-color: #0d6efd !important; }
.bg-shipped { background-color: #6c757d !important; }
.bg-delivered { background-color: #198754 !important; }
.bg-cancelled { background-color: #dc3545 !important; }
.bg-pre_order { background-color: #6610f2 !important; }
.bg-hold { background-color: #fd7e14 !important; }
.bg-return { background-color: #20c997 !important; }

/* Consignment ID styling */
.consignment-box {
    background: linear-gradient(135deg, #19875415 0%, #20c99715 100%);
    border: 1px solid #19875430;
    border-radius: 6px;
    padding: 8px 12px;
    font-family: 'Courier New', monospace;
    font-size: 0.9rem;
    color: #198754;
    font-weight: 900;
    display: inline-block;
    cursor: pointer;
    transition: all 0.3s ease;
    word-break: break-all;
    max-width: 100%;
}

.consignment-box:hover {
    background: linear-gradient(135deg, #19875425 0%, #20c99725 100%);
    transform: translateY(-1px);
    box-shadow: 0 3px 10px rgba(25, 135, 84, 0.15);
}

.consignment-box.not-sent {
    background: #6c757d15;
    border-color: #6c757d30;
    color: #6c757d;
}

/* Card styling */
.order-card {
    background: white;
    border-radius: 10px;
    border: 1px solid #e0e0e0;
    margin-bottom: 15px;
    transition: all 0.3s ease;
}

.order-card:hover {
    box-shadow: 0 5px 20px rgba(0,0,0,0.08);
    transform: translateY(-2px);
}

.order-card.duplicate {
    border-left: 4px solid #ffc107;
}

/* Phone number copy styling */
.phone-number-copy {
    position: relative;
    display: flex;
    align-items: center;
    gap: 4px;
    flex-wrap: wrap;
}

.copy-phone-btn {
    width: 28px;
    height: 28px;
    padding: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 4px;
    transition: all 0.2s;
    border: 1px solid #dee2e6;
    background: white;
    flex-shrink: 0;
}

.copy-phone-btn:hover {
    background-color: #e9ecef;
    transform: scale(1.05);
}

.copy-phone-btn.copied {
    background-color: #198754;
    color: white;
    border-color: #198754;
}

.copy-phone-btn.copied i {
    animation: bounce 0.3s ease;
}

.whatsapp-btn {
    width: 28px;
    height: 28px;
    padding: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 4px;
    flex-shrink: 0;
    background: #25D366;
    color: white;
    border: none;
}

.whatsapp-btn:hover {
    background: #128C7E;
    color: white;
}

/* Fraud check button */
.fraud-check-btn {
    width: 28px;
    height: 28px;
    padding: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 4px;
    flex-shrink: 0;
    background: linear-gradient(135deg, #ff6b6b, #ff8e8e);
    color: white;
    border: none;
    transition: all 0.3s ease;
}

.fraud-check-btn:hover {
    background: linear-gradient(135deg, #ff5252, #ff7b7b);
    transform: translateY(-1px);
    box-shadow: 0 3px 8px rgba(255, 107, 107, 0.3);
}

.fraud-check-btn.loading {
    background: #6c757d;
    cursor: not-allowed;
}

.fraud-check-btn.loading i {
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

/* Product images container */
.product-images-container {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin: 10px 0;
}


/* Circle shape for mobile */
@media (max-width: 768px) {
    .product-image-circle {
        width: 60px;
        height: 60px;
        border-radius: 50%;
        border: 2px solid #e0e0e0;
    }
    
    .product-image-circle img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        border-radius: 50%;
    }
    
    .variant-badge {
        position: auto;
        bottom: -5px;
        left: 50%;
        transform: translateX(-50%);
        background: #0d6efd;
        color: white;
        font-size: 10px;
        padding: 2px 6px;
        border-radius: 10px;
        white-space: nowrap;
        max-width: 50px;
        overflow: hidden;
        text-overflow: ellipsis;
        z-index: 2;
        border: 1px solid white;
    }
}

/* Square shape for desktop */
@media (min-width: 769px) {
    .product-image-circle {
        width: 50px;
        height: 50px;
        border-radius: 6px;
        border: 1px solid #e0e0e0;
    }
    
    .product-image-circle img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        border-radius: 6px;
    }
    
    .variant-badge {
        position: absolute;
        bottom: 2px;
        right: 2px;
        background: #0d6efd;
        color: white;
        font-size: 9px;
        padding: 1px 4px;
        border-radius: 4px;
        white-space: nowrap;
        max-width: 40px;
        overflow: hidden;
        text-overflow: ellipsis;
        z-index: 2;
    }
}

/* Plus more indicator */
.more-items-indicator {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    background: #6c757d;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: bold;
    border: 2px solid #e0e0e0;
}

@media (max-width: 768px) {
    .more-items-indicator {
        width: 60px;
        height: 60px;
    }
}

/* Image fallback styling */
.product-image-circle img {
    transition: transform 0.3s ease;
}

.product-image-circle:hover img {
    transform: scale(1.05);
}

/* Mobile responsive */
@media (max-width: 768px) {
    .order-card {
        margin: 0 0 15px 0;
        padding: 15px;
    }
    
    .status-filter-btns {
        overflow-x: auto;
        flex-wrap: nowrap;
        padding-bottom: 10px;
        margin: 0 -10px;
        padding: 0 10px 10px 10px;
    }
    
    .status-filter-btns .btn {
        white-space: nowrap;
        flex-shrink: 0;
        font-size: 0.8rem;
        padding: 4px 8px;
    }
    
    .consignment-box {
        font-size: 0.8rem;
        padding: 6px 10px;
    }
    
    .product-images-container {
        justify-content: center;
        gap: 10px;
        margin: 15px 0;
    }
    
    .container-fluid {
        padding-left: 10px;
        padding-right: 10px;
    }
    
    .phone-number-copy {
        font-size: 0.9rem;
    }
    
    .copy-phone-btn, .whatsapp-btn, .fraud-check-btn {
        width: 26px;
        height: 26px;
        font-size: 0.8rem;
    }
}

/* Tablet responsive */
@media (min-width: 769px) and (max-width: 1024px) {
    .product-image-circle {
        width: 45px;
        height: 45px;
    }
    
    .variant-badge {
        font-size: 8px;
        padding: 1px 3px;
        max-width: 35px;
    }
    
    .more-items-indicator {
        width: 45px;
        height: 45px;
        font-size: 11px;
    }
}

/* Desktop styling */
@media (min-width: 1025px) {
    .table-responsive {
        border-radius: 10px;
        overflow: hidden;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }
    
    .table th {
        background: #f8f9fa;
        font-weight: 600;
        padding: 12px 15px;
        border-bottom: 2px solid #dee2e6;
        white-space: nowrap;
    }
    
    .table td {
        padding: 12px 15px;
        vertical-align: middle;
    }
    
    .product-images-container {
        min-width: 180px;
    }
}

/* Action buttons */
.action-btns {
    display: flex;
    gap: 5px;
    flex-wrap: nowrap;
}

.action-btn {
    width: 36px;
    height: 36px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 6px;
    border: none;
    transition: all 0.2s;
    flex-shrink: 0;
}

.action-btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 3px 6px rgba(0,0,0,0.1);
}

/* Small mobile adjustments */
@media (max-width: 576px) {
    .action-btn {
        width: 32px;
        height: 32px;
        font-size: 0.8rem;
    }
    
    .product-image-circle {
        width: 55px;
        height: 55px;
    }
}

/* Fraud Check Modal Styling */
.fraud-modal .modal-content {
    border-radius: 12px;
    border: none;
    box-shadow: 0 10px 40px rgba(0,0,0,0.1);
}

.fraud-modal .modal-header {
    background: linear-gradient(135deg, #ff6b6b, #ff8e8e);
    color: white;
    border-radius: 12px 12px 0 0;
    padding: 1.2rem 1.5rem;
    border-bottom: none;
}

.fraud-modal .modal-title {
    font-weight: 600;
    font-size: 1.2rem;
}

.fraud-modal .modal-body {
    padding: 1.5rem;
}

.fraud-modal .modal-footer {
    border-top: 1px solid #e9ecef;
    padding: 1rem 1.5rem;
}

.courier-stats {
    background: #f8f9fa;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 15px;
}

.courier-stats h6 {
    color: #495057;
    font-weight: 600;
    margin-bottom: 10px;
    padding-bottom: 8px;
    border-bottom: 2px solid #e9ecef;
}

.stat-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 0;
    border-bottom: 1px solid #f1f1f1;
}

.stat-item:last-child {
    border-bottom: none;
}

.stat-label {
    color: #6c757d;
    font-weight: 500;
}

.stat-value {
    font-weight: 600;
    color: #343a40;
}

.stat-value.delivered {
    color: #198754;
}

.stat-value.cancelled {
    color: #dc3545;
}

.stat-value.total {
    color: #0d6efd;
}

.risk-indicator {
    display: inline-flex;
    align-items: center;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 600;
    margin-top: 10px;
}

.risk-low {
    background: #d4edda;
    color: #155724;
}

.risk-medium {
    background: #fff3cd;
    color: #856404;
}

.risk-high {
    background: #f8d7da;
    color: #721c24;
}

.loading-spinner {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
}

.loading-spinner .spinner-border {
    width: 3rem;
    height: 3rem;
    margin-bottom: 1rem;
    color: #ff6b6b;
}

.loading-spinner p {
    color: #6c757d;
    margin: 0;
}

/* Pagination */
.pagination {
    margin: 0;
}

.page-link {
    border: none;
    color: #495057;
    padding: 8px 16px;
    margin: 0 3px;
    border-radius: 6px;
    transition: all 0.2s;
}

.page-link:hover {
    background-color: #e9ecef;
    color: #0d6efd;
}

.page-item.active .page-link {
    background-color: #0d6efd;
    border-color: #0d6efd;
}

/* Search box */
.search-box {
    position: relative;
}

.search-box .form-control {
    padding-left: 45px;
    border-radius: 8px;
    border: 1px solid #dee2e6;
    transition: all 0.3s;
}

.search-box .form-control:focus {
    box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
    border-color: #86b7fe;
}

.search-box .search-icon {
    position: absolute;
    left: 15px;
    top: 50%;
    transform: translateY(-50%);
    color: #6c757d;
    pointer-events: none;
}

/* Checkbox styling */
.form-check-input:checked {
    background-color: #0d6efd;
    border-color: #0d6efd;
}

.form-check-input:focus {
    box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
}

.form-check-input {
    width: 18px;
    height: 18px;
    cursor: pointer;
}

/* Animations */
@keyframes bounce {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.2); }
}

@keyframes ripple-animation {
    to {
        transform: scale(4);
        opacity: 0;
    }
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

.order-card {
    animation: fadeIn 0.3s ease;
}

/* Tooltip for variants */
.variant-badge[title]:hover::after {
    content: attr(title);
    position: absolute;
    bottom: 100%;
    left: 50%;
    transform: translateX(-50%);
    background: #333;
    color: white;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 12px;
    white-space: nowrap;
    z-index: 1000;
}

/* Toast notification */
.toast-container {
    z-index: 9999;
}

/* Hover effects for images */
.product-image-circle {
    position: relative;
}

.product-image-circle::after {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0);
    transition: background 0.3s;
    border-radius: inherit;
}

.product-image-circle:hover::after {
    background: rgba(0,0,0,0.1);
}

/* Scrollbar styling */
.status-filter-btns::-webkit-scrollbar {
    height: 4px;
}

.status-filter-btns::-webkit-scrollbar-track {
    background: #f1f1f1;
    border-radius: 2px;
}

.status-filter-btns::-webkit-scrollbar-thumb {
    background: #c1c1c1;
    border-radius: 2px;
}

.status-filter-btns::-webkit-scrollbar-thumb:hover {
    background: #a8a8a8;
}
</style>

<!-- Messages -->
<?php if (isset($_SESSION['success_msg'])): ?>
    <div class="alert alert-success alert-dismissible fade show mx-2 mx-md-3 mt-3" role="alert">
        <i class="fas fa-check-circle me-2"></i>
        <?php echo htmlspecialchars($_SESSION['success_msg']); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php unset($_SESSION['success_msg']); ?>
<?php endif; ?>

<?php if (isset($_SESSION['error_msg'])): ?>
    <div class="alert alert-danger alert-dismissible fade show mx-2 mx-md-3 mt-3" role="alert">
        <i class="fas fa-exclamation-circle me-2"></i>
        <?php echo htmlspecialchars($_SESSION['error_msg']); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php unset($_SESSION['error_msg']); ?>
<?php endif; ?>

<div class="container-fluid px-2 px-md-3 py-3">
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-3">
        <div>
            <h1 class="h3 mb-2">Orders Management</h1>
            <p class="text-muted mb-0">Total: <?php echo number_format($total_orders); ?> orders</p>
        </div>
        <div class="d-flex gap-2">
            <a href="create_order.php" class="btn btn-primary btn-sm btn-md">
                <i class="fas fa-plus me-2"></i>New Order
            </a>
        </div>
    </div>

    <!-- Status Filter -->
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-body p-3">
            <div class="d-flex gap-2 status-filter-btns">
                <a href="orders.php?status=all&search=<?php echo urlencode($search); ?>" 
                   class="btn btn-sm <?php echo $status_filter == 'all' ? 'btn-dark' : 'btn-outline-dark'; ?>">
                    All (<?php echo $total_orders; ?>)
                </a>
                <?php foreach ($statuses as $value => $label): 
                    $is_active = ($status_filter == $value);
                ?>
                <a href="orders.php?status=<?php echo $value; ?>&search=<?php echo urlencode($search); ?>" 
                   class="btn btn-sm <?php echo $is_active ? 'btn-' . getStatusColor($value) : 'btn-outline-' . getStatusColor($value); ?>">
                    <?php echo $label; ?>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Search and Bulk Actions -->
    <div class="row mb-4 g-2">
        <div class="col-12 col-md-8">
            <form method="GET" class="search-box">
                <i class="fas fa-search search-icon"></i>
                <input type="hidden" name="status" value="<?php echo $status_filter; ?>">
                <input type="text" name="search" class="form-control form-control-sm form-control-md" 
                       placeholder="Search by Customer Name or Phone..." 
                       value="<?php echo htmlspecialchars($search); ?>">
            </form>
        </div>
        <div class="col-12 col-md-4">
            <form method="POST" id="bulkForm" class="d-flex align-items-center gap-2 flex-wrap">
                <button type="submit" name="bulk_send_to_courier" class="btn btn-success btn-sm">
                    <i class="fas fa-truck me-1"></i> Send Selected
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="selectAll()">
                    <i class="fas fa-check-square me-1"></i> All
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="deselectAll()">
                    <i class="far fa-square me-1"></i> None
                </button>
                <span id="selectedCount" class="badge bg-primary ms-auto">0</span>
            </form>
        </div>
    </div>

    <!-- Orders Table/List -->
    <?php if ($orders_result->num_rows > 0): ?>
        <!-- Desktop View -->
        <div class="d-none d-md-block">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 bg-white">
                    <thead class="table-light">
                        <tr>
                            <th width="50">
                                <input type="checkbox" id="selectAllCheckbox" onchange="toggleAll()" class="form-check-input">
                            </th>
                            <th>Customer Info</th>
                            <th>Order Details</th>
                            <th>Items</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Consignment ID</th>
                            <th width="180">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($order = $orders_result->fetch_assoc()): 
                            $status_color = getStatusColor($order['status']);
                            $is_duplicate = in_array($order['customer_phone'], $duplicate_phones);
                            
                            // Get order items with images and variants
                            $items_query = "SELECT p.name, oi.quantity, pv.size, pv.color, 
                                          COALESCE(p.image_path, 'assets/images/no-image.png') as image
                                          FROM order_items oi
                                          LEFT JOIN products p ON oi.product_id = p.id
                                          LEFT JOIN product_variants pv ON oi.variant_id = pv.id
                                          WHERE oi.order_id = ?";
                            $items_stmt = $db->conn->prepare($items_query);
                            $items_stmt->bind_param("i", $order['id']);
                            $items_stmt->execute();
                            $items_result = $items_stmt->get_result();
                            $items_count = $items_result->num_rows;
                        ?>
                        <tr>
                            <td>
                                <?php if (empty($order['consignment_id'])): ?>
                                    <input type="checkbox" name="selected_orders[]" 
                                           value="<?php echo $order['id']; ?>" 
                                           class="form-check-input order-checkbox"
                                           form="bulkForm">
                                <?php else: ?>
                                    <i class="fas fa-check text-success"></i>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div>
                                    <strong class="d-block"><?php echo htmlspecialchars($order['customer_name']); ?></strong>
                                    <div class="phone-number-copy mt-1">
                                        <span class="text-muted small"><?php echo $order['customer_phone']; ?></span>
                                        <button type="button" class="btn btn-xs btn-outline-secondary copy-phone-btn" 
                                                onclick="copyPhoneToClipboard('<?php echo $order['customer_phone']; ?>', this)"
                                                title="Copy Phone Number">
                                            <i class="fas fa-copy"></i>
                                        </button>
                                        <?php
                                        $phone = '+88' . $order['customer_phone'];
                                        $message = urlencode($whatsapp_msg);
                                        $wa_url = "https://wa.me/" . $phone . "?text=" . $message;
                                        ?>
                                        <a href="<?php echo $wa_url; ?>" 
                                           class="btn btn-xs whatsapp-btn"
                                           target="_blank"
                                           title="WhatsApp">
                                            <i class="fab fa-whatsapp"></i>
                                        </a>
                                        <button type="button" class="btn btn-xs fraud-check-btn" 
                                                onclick="checkFraud('<?php echo $order['customer_phone']; ?>', this)"
                                                title="Check Fraud History">
                                            <i class="fas fa-user-shield"></i>
                                        </button>
                                    </div>
                                    <div class="small mt-1">
                                        <?php if ($is_duplicate): ?>
                                            <span class="badge bg-warning text-dark">
                                                <i class="fas fa-exclamation-triangle me-1"></i>Duplicate Phone
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="small">
                                    <div><strong>#<?php echo $order['order_number']; ?></strong></div>
                                    <div class="text-muted"><?php echo date('d M Y, h:i A', strtotime($order['created_at'])); ?></div>
                                    <div class="mt-1">
                                        <span class="badge bg-light text-dark">
                                            <i class="fas fa-map-marker-alt me-1"></i><?php echo substr($order['customer_address'], 0, 25) . '...'; ?>
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="product-images-container">
                                    <?php 
                                    $items_result->data_seek(0);
                                    $item_counter = 0;
                                    while ($item = $items_result->fetch_assoc()): 
                                        $item_counter++;
                                        if ($item_counter > 3) break;
                                        
                                        $image_path = '../' . $item['image'];
                                        $variant_text = '';
                                        if ($item['size']) $variant_text .= $item['size'];
                                        if ($item['size'] && $item['color']) $variant_text .= '/';
                                        if ($item['color']) $variant_text .= $item['color'];
                                    ?>
                                    <div class="product-image-circle" title="<?php echo htmlspecialchars($item['name']); ?>">
                                        <img src="<?php echo $image_path; ?>" 
                                             alt="<?php echo htmlspecialchars($item['name']); ?>"
                                             onerror="this.src='../assets/images/no-image.png'">
                                        <?php if ($variant_text): ?>
                                            <span class="variant-badge" title="<?php echo htmlspecialchars($variant_text); ?>">
                                                <?php echo strlen($variant_text) > 8 ? substr($variant_text, 0, 6) . '..' : $variant_text; ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php endwhile; ?>
                                    <?php if ($items_count > 3): ?>
                                        <div class="more-items-indicator" title="<?php echo ($items_count - 3); ?> more items">
                                            +<?php echo $items_count - 3; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <strong class="text-primary">৳<?php echo number_format($order['total_amount'], 2); ?></strong>
                            </td>
                            <td>
                                <span class="badge status-badge bg-<?php echo $status_color; ?>">
                                    <?php echo $statuses[$order['status']]; ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($order['consignment_id'])): ?>
                                    <div class="consignment-box" 
                                         onclick="copyToClipboard('<?php echo $order['consignment_id']; ?>')"
                                         title="Click to copy full ID">
                                        <?php echo htmlspecialchars($order['consignment_id']); ?>
                                    </div>
                                <?php else: ?>
                                    <div class="consignment-box not-sent">
                                        <i class="fas fa-clock me-1"></i>Not Sent
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-btns">
                                    <a href="order_details.php?id=<?php echo $order['id']; ?>" 
                                       class="btn btn-info btn-sm action-btn"
                                       title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    
                                    <a href="orders.php?edit_order=<?php echo $order['id']; ?>&page=<?php echo $page; ?>&status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>" 
                                       class="btn btn-warning btn-sm action-btn"
                                       title="Edit Order">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    
                                    <button type="button" class="btn btn-primary btn-sm action-btn update-status-btn" 
                                            data-order-id="<?php echo $order['id']; ?>"
                                            data-current-status="<?php echo $order['status']; ?>"
                                            title="Update Status">
                                        <i class="fas fa-sync-alt"></i>
                                    </button>
                                    
                                    <?php if ($order['status'] === 'pending'): ?>
                                        <a href="orders.php?delete=<?php echo $order['id']; ?>&page=<?php echo $page; ?>&status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>" 
                                           class="btn btn-danger btn-sm action-btn delete-order"
                                           onclick="return confirm('Are you sure you want to delete this order?')"
                                           title="Delete Order">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Mobile View - Cards -->
        <div class="d-md-none">
            <?php 
            $orders_result->data_seek(0);
            while ($order = $orders_result->fetch_assoc()): 
                $status_color = getStatusColor($order['status']);
                $is_duplicate = in_array($order['customer_phone'], $duplicate_phones);
                
                // Get order items with images and variants
                $items_query = "SELECT p.name, oi.quantity, pv.size, pv.color, 
                              COALESCE(p.image_path, 'assets/images/no-image.png') as image
                              FROM order_items oi
                              LEFT JOIN products p ON oi.product_id = p.id
                              LEFT JOIN product_variants pv ON oi.variant_id = pv.id
                              WHERE oi.order_id = ?";
                $items_stmt = $db->conn->prepare($items_query);
                $items_stmt->bind_param("i", $order['id']);
                $items_stmt->execute();
                $items_result = $items_stmt->get_result();
                $items_count = $items_result->num_rows;
            ?>
            <div class="order-card <?php echo $is_duplicate ? 'duplicate' : ''; ?>">
                <!-- Card Header -->
                <div class="d-flex justify-content-between align-items-start p-3 pb-0">
                    <div class="flex-grow-1">
                        <h6 class="mb-1 fw-bold"><?php echo htmlspecialchars($order['customer_name']); ?></h6>
                        <div class="phone-number-copy mb-1">
                            <span class="text-muted"><?php echo $order['customer_phone']; ?></span>
                            <button type="button" class="btn btn-xs btn-outline-secondary copy-phone-btn" 
                                    onclick="copyPhoneToClipboard('<?php echo $order['customer_phone']; ?>', this)"
                                    title="Copy Phone Number">
                                <i class="fas fa-copy"></i>
                            </button>
                            <?php
                            $phone = '+88' . $order['customer_phone'];
                            $message = urlencode($whatsapp_msg);
                            $wa_url = "https://wa.me/" . $phone . "?text=" . $message;
                            ?>
                            <a href="<?php echo $wa_url; ?>" 
                               class="btn btn-xs whatsapp-btn"
                               target="_blank"
                               title="WhatsApp">
                                <i class="fab fa-whatsapp"></i>
                            </a>
                            <button type="button" class="btn btn-xs fraud-check-btn" 
                                    onclick="checkFraud('<?php echo $order['customer_phone']; ?>', this)"
                                    title="Check Fraud History">
                                <i class="fas fa-user-shield"></i>
                            </button>
                        </div>
                        <?php if ($is_duplicate): ?>
                            <span class="badge bg-warning text-dark small mt-1">
                                <i class="fas fa-exclamation-triangle me-1"></i>Duplicate
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="text-end ms-2">
                        <span class="badge status-badge bg-<?php echo $status_color; ?>">
                            <?php echo $statuses[$order['status']]; ?>
                        </span>
                        <div class="mt-2">
                            <strong class="text-primary">৳<?php echo number_format($order['total_amount'], 2); ?></strong>
                        </div>
                    </div>
                </div>
                
                <!-- Product Images - Centered -->
                <div class="px-3 py-2">
                    <div class="product-images-container justify-content-center">
                        <?php 
                        $items_result->data_seek(0);
                        $item_counter = 0;
                        while ($item = $items_result->fetch_assoc()): 
                            $item_counter++;
                            if ($item_counter > 4) break;
                            
                            $image_path = '../' . $item['image'];
                            $variant_text = '';
                            if ($item['size']) $variant_text .= $item['size'];
                            if ($item['size'] && $item['color']) $variant_text .= '/';
                            if ($item['color']) $variant_text .= $item['color'];
                        ?>
                        <div class="product-image-circle" title="<?php echo htmlspecialchars($item['name']); ?>">
                            <img src="<?php echo $image_path; ?>" 
                                 alt="<?php echo htmlspecialchars($item['name']); ?>"
                                 onerror="this.src='../assets/images/no-image.png'">
                            <?php if ($variant_text): ?>
                                <span class="variant-badge" title="<?php echo htmlspecialchars($variant_text); ?>">
                                    <?php echo strlen($variant_text) > 8 ? substr($variant_text, 0, 6) . '..' : $variant_text; ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <?php endwhile; ?>
                        <?php if ($items_count > 4): ?>
                            <div class="more-items-indicator" title="<?php echo ($items_count - 4); ?> more items">
                                +<?php echo $items_count - 4; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Order Info -->
                <div class="px-3 py-2">
                    <div class="row g-2">
                        <div class="col-6">
                            <small class="text-muted d-block">Order #</small>
                            <small class="fw-bold"><?php echo $order['order_number']; ?></small>
                        </div>
                        <div class="col-6 text-end">
                            <small class="text-muted d-block">Date</small>
                            <small><?php echo date('d M Y', strtotime($order['created_at'])); ?></small>
                        </div>
                        <div class="col-12 mt-1">
                            <small class="text-muted d-block">Address</small>
                            <small class="d-block text-truncate"><?php echo $order['customer_address']; ?></small>
                        </div>
                        <div class="col-12 mt-2">
                            <span class="badge bg-light text-dark">
                                <i class="fas fa-box me-1"></i><?php echo $items_count; ?> items
                            </span>
                        </div>
                    </div>
                </div>
                
                <!-- Consignment ID -->
                <div class="px-3 py-2">
                    <small class="text-muted d-block mb-1">Consignment ID</small>
                    <?php if (!empty($order['consignment_id'])): ?>
                        <div class="consignment-box" 
                             onclick="copyToClipboard('<?php echo $order['consignment_id']; ?>')"
                             title="Click to copy full ID">
                            <?php echo htmlspecialchars($order['consignment_id']); ?>
                        </div>
                    <?php else: ?>
                        <div class="consignment-box not-sent">
                            <i class="fas fa-clock me-1"></i>Not Sent
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Actions -->
                <div class="d-flex justify-content-between align-items-center border-top p-3">
                    <div class="d-flex gap-2 align-items-center">
                        <?php if (empty($order['consignment_id'])): ?>
                            <input type="checkbox" name="selected_orders[]" 
                                   value="<?php echo $order['id']; ?>" 
                                   class="form-check-input order-checkbox"
                                   form="bulkForm">
                            <small class="text-muted">Select</small>
                        <?php else: ?>
                            <i class="fas fa-check text-success"></i>
                            <small class="text-muted">Sent</small>
                        <?php endif; ?>
                    </div>
                    
                    <div class="action-btns">
                        <a href="order_details.php?id=<?php echo $order['id']; ?>" 
                           class="btn btn-info btn-sm action-btn"
                           title="View Details">
                            <i class="fas fa-eye"></i>
                        </a>
                        
                        <a href="orders.php?edit_order=<?php echo $order['id']; ?>&page=<?php echo $page; ?>&status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>" 
                           class="btn btn-warning btn-sm action-btn"
                           title="Edit Order">
                            <i class="fas fa-edit"></i>
                        </a>
                        
                        <button type="button" class="btn btn-primary btn-sm action-btn update-status-btn" 
                                data-order-id="<?php echo $order['id']; ?>"
                                data-current-status="<?php echo $order['status']; ?>"
                                title="Update Status">
                            <i class="fas fa-sync-alt"></i>
                        </button>
                        
                        <?php if ($order['status'] === 'pending'): ?>
                            <a href="orders.php?delete=<?php echo $order['id']; ?>&page=<?php echo $page; ?>&status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>" 
                               class="btn btn-danger btn-sm action-btn delete-order"
                               onclick="return confirm('Are you sure?')"
                               title="Delete Order">
                                <i class="fas fa-trash"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <nav aria-label="Page navigation" class="mt-4">
            <ul class="pagination justify-content-center">
                <?php if ($page > 1): ?>
                    <li class="page-item">
                        <a class="page-link" 
                           href="orders.php?status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>&page=<?php echo $page - 1; ?>">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                    </li>
                <?php endif; ?>
                
                <?php for ($i = 1; $i <= $total_pages; $i++): 
                    if ($i == 1 || $i == $total_pages || ($i >= $page - 2 && $i <= $page + 2)): ?>
                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                            <a class="page-link" 
                               href="orders.php?status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>&page=<?php echo $i; ?>">
                                <?php echo $i; ?>
                            </a>
                        </li>
                    <?php elseif ($i == $page - 3 || $i == $page + 3): ?>
                        <li class="page-item disabled">
                            <span class="page-link">...</span>
                        </li>
                    <?php endif; ?>
                <?php endfor; ?>
                
                <?php if ($page < $total_pages): ?>
                    <li class="page-item">
                        <a class="page-link" 
                           href="orders.php?status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>&page=<?php echo $page + 1; ?>">
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </nav>
        <?php endif; ?>

    <?php else: ?>
        <div class="text-center py-5">
            <div class="py-5">
                <i class="fas fa-shopping-cart fa-4x text-muted mb-4"></i>
                <h4 class="mb-3">No Orders Found</h4>
                <p class="text-muted mb-4">
                    <?php if (!empty($search)): ?>
                        No orders match your search "<?php echo htmlspecialchars($search); ?>"
                    <?php else: ?>
                        No orders found with <?php echo $status_filter == 'all' ? 'any' : $status_filter; ?> status
                    <?php endif; ?>
                </p>
                <a href="orders.php?status=all" class="btn btn-primary">
                    <i class="fas fa-redo me-2"></i>View All Orders
                </a>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Update Status Modal -->
<div class="modal fade" id="updateStatusModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title">Update Order Status</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form method="POST" id="updateStatusForm">
                    <input type="hidden" name="order_id" id="updateOrderId">
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold">Select New Status</label>
                        <select name="status" class="form-select form-select-lg" required>
                            <?php foreach ($statuses as $value => $label): ?>
                                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <button type="submit" name="update_status" class="btn btn-primary w-100 py-2">
                        <i class="fas fa-sync-alt me-2"></i>Update Status
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Fraud Check Modal -->
<div class="modal fade fraud-modal" id="fraudCheckModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Customer Fraud Check</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="fraudLoading" class="loading-spinner">
                    <div class="spinner-border" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p>Checking customer history...</p>
                </div>
                <div id="fraudContent" style="display: none;">
                    <div class="text-center mb-4">
                        <h6 id="customerPhone" class="mb-2"></h6>
                        <div id="riskIndicator" class="risk-indicator"></div>
                    </div>
                    
                    <div id="steadfastStats" class="courier-stats">
                        <h6><i class="fas fa-truck me-2"></i>Steadfast Courier</h6>
                        <div class="stat-item">
                            <span class="stat-label">Total Parcels:</span>
                            <span id="steadfastTotal" class="stat-value total">0</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Delivered:</span>
                            <span id="steadfastDelivered" class="stat-value delivered">0</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Cancelled:</span>
                            <span id="steadfastCancelled" class="stat-value cancelled">0</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Fraud Reports:</span>
                            <span id="steadfastFraud" class="stat-value">0</span>
                        </div>
                    </div>
                    
                    <div id="redxStats" class="courier-stats">
                        <h6><i class="fas fa-shipping-fast me-2"></i>RedX Courier</h6>
                        <div class="stat-item">
                            <span class="stat-label">Total Parcels:</span>
                            <span id="redxTotal" class="stat-value total">0</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Delivered:</span>
                            <span id="redxDelivered" class="stat-value delivered">0</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Return %:</span>
                            <span id="redxReturn" class="stat-value">0%</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-label">Customer Segment:</span>
                            <span id="redxSegment" class="stat-value">N/A</span>
                        </div>
                    </div>
                    
                    <div id="pathaoStats" class="courier-stats">
                        <h6><i class="fas fa-motorcycle me-2"></i>Pathao Courier</h6>
                        <div id="pathaoMessage" class="text-muted small"></div>
                        <div class="stat-item">
                            <span class="stat-label">Customer Rating:</span>
                            <span id="pathaoRating" class="stat-value">N/A</span>
                        </div>
                    </div>
                </div>
                <div id="fraudError" class="alert alert-danger text-center" style="display: none;">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <span id="errorMessage">Failed to fetch customer data</span>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
// Bulk selection functions
function toggleAll() {
    const selectAll = document.getElementById('selectAllCheckbox').checked;
    const checkboxes = document.querySelectorAll('.order-checkbox:not(:disabled)');
    checkboxes.forEach(cb => cb.checked = selectAll);
    updateSelectedCount();
}

function selectAll() {
    document.getElementById('selectAllCheckbox').checked = true;
    toggleAll();
}

function deselectAll() {
    document.getElementById('selectAllCheckbox').checked = false;
    toggleAll();
}

function updateSelectedCount() {
    const selected = document.querySelectorAll('.order-checkbox:checked').length;
    const badge = document.getElementById('selectedCount');
    badge.textContent = selected;
    
    if (selected > 0) {
        badge.className = 'badge bg-success';
    } else {
        badge.className = 'badge bg-primary';
    }
}

// Copy consignment ID to clipboard
function copyToClipboard(text) {
    navigator.clipboard.writeText(text).then(() => {
        showToast('Consignment ID copied to clipboard!', 'success');
    }).catch(err => {
        console.error('Failed to copy: ', err);
        showToast('Failed to copy!', 'error');
    });
}

// Copy phone number to clipboard
function copyPhoneToClipboard(phoneNumber, button) {
    navigator.clipboard.writeText(phoneNumber).then(() => {
        const originalHTML = button.innerHTML;
        button.innerHTML = '<i class="fas fa-check"></i>';
        button.classList.add('copied');
        
        showToast('Phone number copied to clipboard!', 'success');
        
        setTimeout(() => {
            button.innerHTML = originalHTML;
            button.classList.remove('copied');
        }, 2000);
        
    }).catch(err => {
        console.error('Failed to copy phone number: ', err);
        showToast('Failed to copy phone number!', 'error');
    });
}

// Show toast notification
function showToast(message, type = 'info') {
    let toastContainer = document.getElementById('toastContainer');
    if (!toastContainer) {
        toastContainer = document.createElement('div');
        toastContainer.id = 'toastContainer';
        toastContainer.className = 'toast-container position-fixed bottom-0 end-0 p-3';
        document.body.appendChild(toastContainer);
    }
    
    const toastId = 'toast-' + Date.now();
    const toast = document.createElement('div');
    toast.id = toastId;
    toast.className = `toast align-items-center text-white bg-${type === 'success' ? 'success' : 'danger'} border-0`;
    toast.setAttribute('role', 'alert');
    toast.setAttribute('aria-live', 'assertive');
    toast.setAttribute('aria-atomic', 'true');
    
    toast.innerHTML = `
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'} me-2"></i>
                ${message}
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    `;
    
    toastContainer.appendChild(toast);
    
    const bsToast = new bootstrap.Toast(toast, { delay: 3000 });
    bsToast.show();
    
    toast.addEventListener('hidden.bs.toast', function () {
        toast.remove();
    });
}

// Update status modal
document.addEventListener('click', function(e) {
    if (e.target.closest('.update-status-btn')) {
        const button = e.target.closest('.update-status-btn');
        const orderId = button.dataset.orderId;
        const currentStatus = button.dataset.currentStatus;
        
        document.getElementById('updateOrderId').value = orderId;
        document.getElementById('updateStatusForm').querySelector('select[name="status"]').value = currentStatus;
        
        const modal = new bootstrap.Modal(document.getElementById('updateStatusModal'));
        modal.show();
    }
});

// Confirm bulk send
document.getElementById('bulkForm').addEventListener('submit', function(e) {
    const selected = document.querySelectorAll('.order-checkbox:checked').length;
    if (selected === 0) {
        e.preventDefault();
        showToast('Please select at least one order to send!', 'error');
        return;
    }
    
    if (!confirm(`Are you sure you want to send ${selected} selected order(s) to courier?\nStatus will be updated to CONFIRMED.`)) {
        e.preventDefault();
    }
});

// Update selected count on checkbox change
document.addEventListener('change', function(e) {
    if (e.target.classList.contains('order-checkbox')) {
        updateSelectedCount();
        
        const allCheckboxes = document.querySelectorAll('.order-checkbox:not(:disabled)');
        const checkedCount = document.querySelectorAll('.order-checkbox:checked').length;
        const selectAllCheckbox = document.getElementById('selectAllCheckbox');
        
        if (checkedCount === 0) {
            selectAllCheckbox.checked = false;
            selectAllCheckbox.indeterminate = false;
        } else if (checkedCount === allCheckboxes.length) {
            selectAllCheckbox.checked = true;
            selectAllCheckbox.indeterminate = false;
        } else {
            selectAllCheckbox.checked = false;
            selectAllCheckbox.indeterminate = true;
        }
    }
});

// Auto-submit search on Enter
document.querySelector('input[name="search"]').addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
        this.form.submit();
    }
});

// Fraud check function
async function checkFraud(phoneNumber, button) {
    // Show loading state on button
    const originalHTML = button.innerHTML;
    button.innerHTML = '<i class="fas fa-spinner"></i>';
    button.classList.add('loading');
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('fraudCheckModal'));
    modal.show();
    
    // Show loading in modal
    document.getElementById('fraudLoading').style.display = 'flex';
    document.getElementById('fraudContent').style.display = 'none';
    document.getElementById('fraudError').style.display = 'none';
    
    try {
        // Call fraud check API
        const apiUrl = `https://egoluck.com/api/admin/customer/order/info?customer_phone=${phoneNumber}`;
        const response = await fetch(apiUrl);
        const data = await response.json();
        
        // Reset button state
        button.innerHTML = originalHTML;
        button.classList.remove('loading');
        
        if (data.status === true) {
            // Hide loading, show content
            document.getElementById('fraudLoading').style.display = 'none';
            document.getElementById('fraudContent').style.display = 'block';
            
            // Update customer phone
            document.getElementById('customerPhone').textContent = `Phone: ${phoneNumber}`;
            
            // Calculate risk level
            let riskLevel = 'low';
            let riskText = 'Low Risk';
            let riskClass = 'risk-low';
            
            if (data.steadfast_response) {
                const steadfast = data.steadfast_response;
                document.getElementById('steadfastTotal').textContent = steadfast.total_parcels || 0;
                document.getElementById('steadfastDelivered').textContent = steadfast.total_delivered || 0;
                document.getElementById('steadfastCancelled').textContent = steadfast.total_cancelled || 0;
                const fraudCount = Array.isArray(steadfast.total_fraud_reports) ? steadfast.total_fraud_reports.length : 0;
                document.getElementById('steadfastFraud').textContent = fraudCount;
                
                // Risk calculation based on Steadfast data
                const cancellationRate = steadfast.total_parcels > 0 ? 
                    (steadfast.total_cancelled / steadfast.total_parcels) * 100 : 0;
                
                if (fraudCount > 0 || cancellationRate > 50) {
                    riskLevel = 'high';
                    riskText = 'High Risk';
                    riskClass = 'risk-high';
                } else if (cancellationRate > 20) {
                    riskLevel = 'medium';
                    riskText = 'Medium Risk';
                    riskClass = 'risk-medium';
                }
            }
            
            if (data.redx_response) {
                const redx = data.redx_response;
                document.getElementById('redxTotal').textContent = redx.totalParcels || 0;
                document.getElementById('redxDelivered').textContent = redx.deliveredParcels || 0;
                document.getElementById('redxReturn').textContent = redx.returnPercentage ? `${redx.returnPercentage}%` : '0%';
                document.getElementById('redxSegment').textContent = redx.customerSegment || 'N/A';
                
                // Adjust risk based on RedX data
                const returnRate = parseInt(redx.returnPercentage) || 0;
                if (returnRate > 30 && riskLevel !== 'high') {
                    riskLevel = 'medium';
                    riskText = 'Medium Risk';
                    riskClass = 'risk-medium';
                }
            }
            
            if (data.pathao_response) {
                const pathao = data.pathao_response;
                document.getElementById('pathaoMessage').textContent = pathao.message || '';
                document.getElementById('pathaoRating').textContent = pathao.data?.customer_rating || 'N/A';
            } else {
                document.getElementById('pathaoStats').style.display = 'none';
            }
            
            // Update risk indicator
            const riskIndicator = document.getElementById('riskIndicator');
            riskIndicator.textContent = riskText;
            riskIndicator.className = `risk-indicator ${riskClass}`;
            
        } else {
            // API returned error
            document.getElementById('fraudLoading').style.display = 'none';
            document.getElementById('fraudError').style.display = 'block';
            document.getElementById('errorMessage').textContent = data.message || 'Failed to fetch customer data';
        }
        
    } catch (error) {
        console.error('Fraud check error:', error);
        
        // Reset button state
        button.innerHTML = originalHTML;
        button.classList.remove('loading');
        
        // Show error in modal
        document.getElementById('fraudLoading').style.display = 'none';
        document.getElementById('fraudError').style.display = 'block';
        document.getElementById('errorMessage').textContent = 'Network error. Please try again.';
    }
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    updateSelectedCount();
    
    // Add ripple effect to consignment boxes
    document.querySelectorAll('.consignment-box').forEach(box => {
        box.addEventListener('click', function(e) {
            const ripple = document.createElement('span');
            const rect = this.getBoundingClientRect();
            const size = Math.max(rect.width, rect.height);
            const x = e.clientX - rect.left - size / 2;
            const y = e.clientY - rect.top - size / 2;
            
            ripple.style.cssText = `
                position: absolute;
                border-radius: 50%;
                background: rgba(255, 255, 255, 0.7);
                transform: scale(0);
                animation: ripple-animation 0.6s linear;
                width: ${size}px;
                height: ${size}px;
                top: ${y}px;
                left: ${x}px;
            `;
            
            this.style.position = 'relative';
            this.style.overflow = 'hidden';
            this.appendChild(ripple);
            
            setTimeout(() => ripple.remove(), 600);
        });
    });
    
    // Handle image loading errors
    document.querySelectorAll('.product-image-circle img').forEach(img => {
        img.addEventListener('error', function() {
            this.src = '../assets/images/no-image.png';
        });
    });
    
    // Reset modal when closed
    document.getElementById('fraudCheckModal').addEventListener('hidden.bs.modal', function() {
        document.getElementById('fraudLoading').style.display = 'flex';
        document.getElementById('fraudContent').style.display = 'none';
        document.getElementById('fraudError').style.display = 'none';
        document.getElementById('pathaoStats').style.display = 'block';
    });
});

// Handle window resize for responsive adjustments
let resizeTimer;
window.addEventListener('resize', function() {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function() {
        // Recalculate any responsive elements if needed
    }, 250);
});
</script>

<?php 
function getStatusColor($status) {
    $colors = [
        'pending' => 'warning',
        'confirmed' => 'primary',
        'shipped' => 'secondary',
        'delivered' => 'success',
        'cancelled' => 'danger',
        'pre_order' => 'dark',
        'hold' => 'secondary',
        'return' => 'danger'
    ];
    return $colors[$status] ?? 'secondary';
}
?>

<?php include '../includes/footer.php'; ?>