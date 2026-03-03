<?php
require_once '../config/init.php';
requireLogin();

$page_title = "Order Management";
$active_menu = "orders";

// Status options
$statuses = [
    'pending' => 'Pending',
    'confirmed' => 'Confirmed',
    'confirmed' => 'confirmed',
    'shipped' => 'Shipped',
    'delivered' => 'Delivered',
    'cancelled' => 'Cancelled',
    'pre_order' => 'Pre Order',
    'hold' => 'Hold',
    'return' => 'Return'
];

// Filter parameters - DEFAULT TO 'pending'
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'pending';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Build query with filters
$query = "SELECT 
            o.*,
            u.name as user_name,
            sa.area_name as shipping_area_name,
            sa.charge as shipping_charge,
            au.name as assigned_user_name
          FROM orders o
          LEFT JOIN users u ON o.user_id = u.id
          LEFT JOIN shipping_areas sa ON o.shipping_area_id = sa.id
          LEFT JOIN users au ON o.assigned_to = au.id
          WHERE 1=1";

$params = [];
$types = '';

if (!empty($status_filter) && $status_filter != 'all') {
    $query .= " AND o.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

if (!empty($date_from)) {
    $query .= " AND DATE(o.created_at) >= ?";
    $params[] = $date_from;
    $types .= 's';
}

if (!empty($date_to)) {
    $query .= " AND DATE(o.created_at) <= ?";
    $params[] = $date_to;
    $types .= 's';
}

if (!empty($search)) {
    $query .= " AND (o.order_number LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ?)";
    $search_term = "%{$search}%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= 'sss';
}

$query .= " ORDER BY o.created_at DESC";

// Prepare and execute query - FIXED BIND_PARAM ERROR
$stmt = $db->conn->prepare($query);
if (!empty($params)) {
    // Fix for mysqli bind_param reference error
    $bind_params = array_merge([$types], $params);
    
    // Create references array properly
    $refs = [];
    foreach ($bind_params as $key => $value) {
        $refs[$key] = &$bind_params[$key];
    }
    
    call_user_func_array([$stmt, 'bind_param'], $refs);
}
$stmt->execute();
$orders_result = $stmt->get_result();

// Get order counts by status for summary
$count_query = "SELECT 
                  status, 
                  COUNT(*) as count,
                  SUM(total_amount) as total_amount
                FROM orders 
                GROUP BY status";
$count_result = $db->conn->query($count_query);
$order_counts = [];
$total_orders = 0;
$total_revenue = 0;
while ($row = $count_result->fetch_assoc()) {
    $order_counts[$row['status']] = $row;
    $total_orders += $row['count'];
    $total_revenue += $row['total_amount'];
}

// Get today's orders count
$today = date('Y-m-d');
$today_query = "SELECT 
                  COUNT(*) as count,
                  SUM(total_amount) as total_amount
                FROM orders 
                WHERE DATE(created_at) = '$today'";
$today_result = $db->conn->query($today_query);
$today_data = $today_result->fetch_assoc();
$today_count = $today_data['count'] ?? 0;
$today_amount = $today_data['total_amount'] ?? 0;

// Handle order status update
if (isset($_POST['update_status'])) {
    $order_id = intval($_POST['order_id']);
    $new_status = $_POST['status'];
    $update_reason = $_POST['update_reason'] ?? '';
    
    // Get current order info for history
    $current_order = $db->conn->query("SELECT status FROM orders WHERE id = $order_id")->fetch_assoc();
    $old_status = $current_order['status'];
    
    $stmt = $db->conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
    $stmt->bind_param("si", $new_status, $order_id);
    
    if ($stmt->execute()) {
        // Check if order_history table exists, create if not
        $check_table = $db->conn->query("SHOW TABLES LIKE 'order_history'");
        if ($check_table->num_rows == 0) {
            $create_table_sql = "CREATE TABLE order_history (
                id INT PRIMARY KEY AUTO_INCREMENT,
                order_id INT NOT NULL,
                old_status VARCHAR(50) NOT NULL,
                new_status VARCHAR(50) NOT NULL,
                changed_by INT NOT NULL,
                reason TEXT,
                changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )";
            $db->conn->query($create_table_sql);
        }
        
        // Add to order history
        $history_stmt = $db->conn->prepare("INSERT INTO order_history (order_id, old_status, new_status, changed_by, reason) VALUES (?, ?, ?, ?, ?)");
        $history_stmt->bind_param("issis", $order_id, $old_status, $new_status, $_SESSION['user_id'], $update_reason);
        $history_stmt->execute();
        
        $_SESSION['success_msg'] = "Order status updated successfully!";
    } else {
        $_SESSION['error_msg'] = "Failed to update order status!";
    }
    
    header("Location: orders.php");
    exit();
}

// Handle Send to Courier - FIXED BIND_PARAM ERROR
if (isset($_GET['send_to_courier'])) {
    $order_id = intval($_GET['send_to_courier']);
    
    // Fetch order details
    $order_query = "SELECT 
                      o.*,
                      sa.area_name
                    FROM orders o
                    LEFT JOIN shipping_areas sa ON o.shipping_area_id = sa.id
                    WHERE o.id = ?";
    $order_stmt = $db->conn->prepare($order_query);
    $order_stmt->bind_param("i", $order_id);
    $order_stmt->execute();
    $order_data = $order_stmt->get_result()->fetch_assoc();
    
    if ($order_data) {
        // Check if already sent to courier
        if (!empty($order_data['consignment_id'])) {
            $_SESSION['error_msg'] = "Order #{$order_data['order_number']} already sent to courier!";
            header("Location: orders.php");
            exit();
        }
        
        // Get order items for description
        $items_query = "SELECT 
                          p.name,
                          oi.quantity,
                          pv.size,
                          pv.color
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
                if ($item['size']) $desc .= "Size: " . $item['size'];
                if ($item['size'] && $item['color']) $desc .= ", ";
                if ($item['color']) $desc .= "Color: " . $item['color'];
                $desc .= ")";
            }
            $desc .= " x " . $item['quantity'];
            $item_descriptions[] = $desc;
        }
        
        $item_description = implode(", ", $item_descriptions);
        if (empty($item_description)) {
            $item_description = "Shoes Order";
        }
        
        
// Fetch API info from database
$settings_result = $db->conn->query("SELECT courier_base_url, api_key, api_secret FROM settings LIMIT 1");
$settings = $settings_result->fetch_assoc();

$api_url    = $settings['courier_base_url'] ?? '';  // fallback to empty if not set
$api_key    = $settings['api_key'] ?? '';
$secret_key = $settings['api_secret'] ?? '';

// Prepare data for Packzy API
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
    'note' => 'Order from Shoes Management System. Shipping Area: ' . ($order_data['area_name'] ?? 'N/A') . '. ' . ($order_data['notes'] ?? '')
];

// Example: Adding authentication headers for Packzy API request
$headers = [
    "Content-Type: application/json",
    "X-API-KEY: $api_key",
    "X-API-SECRET: $secret_key"
];

// Send request with cURL
$ch = curl_init($api_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($post_data));

$response = curl_exec($ch);
$http_status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$response_data = json_decode($response, true);

// You can now check $http_status and $response_data for success/failure

        // Initialize cURL
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $api_url);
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
                $update_stmt = $db->conn->prepare("UPDATE orders SET consignment_id = ?, tracking_code = ?, status = 'confirmed', updated_at = NOW() WHERE id = ?");
                $update_stmt->bind_param("ssi", $consignment_id, $tracking_code, $order_id);
                
                if ($update_stmt->execute()) {
                    // Add to order history
                    $history_stmt = $db->conn->prepare("INSERT INTO order_history (order_id, old_status, new_status, changed_by, reason) VALUES (?, ?, ?, ?, ?)");
                    $old_status = $order_data['status'];
                    $reason = "Sent to Packzy Courier. Consignment ID: $consignment_id, Tracking Code: $tracking_code";
                    $history_stmt->bind_param("issis", $order_id, $old_status, 'shipped', $_SESSION['user_id'], $reason);
                    $history_stmt->execute();
                    
                    // Store success data in session to show in modal
                    $_SESSION['courier_success'] = [
                        'order_number' => $order_data['order_number'],
                        'consignment_id' => $consignment_id,
                        'tracking_code' => $tracking_code,
                        'customer_name' => $order_data['customer_name'],
                        'customer_phone' => $order_data['customer_phone']
                    ];
                    
                    $_SESSION['success_msg'] = "Order sent to courier successfully! Status updated to 'Shipped'.";
                } else {
                    $_SESSION['error_msg'] = "Failed to update order with consignment info!";
                }
            } else {
                $_SESSION['error_msg'] = "API Error: " . ($result['message'] ?? 'Unknown error');
            }
        } else {
            $_SESSION['error_msg'] = "Failed to connect to courier API. HTTP Code: $http_code" . ($curl_error ? " - cURL Error: $curl_error" : "");
        }
    } else {
        $_SESSION['error_msg'] = "Order not found!";
    }
    
    header("Location: orders.php");
    exit();
}

// Handle order delete
if (isset($_GET['delete_order'])) {
    $order_id = intval($_GET['delete_order']);
    
    // Check if order can be deleted (only pending orders)
    $check_stmt = $db->conn->prepare("SELECT status FROM orders WHERE id = ?");
    $check_stmt->bind_param("i", $order_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $order = $check_result->fetch_assoc();
    
    if ($order['status'] === 'pending') {
        $delete_stmt = $db->conn->prepare("DELETE FROM orders WHERE id = ?");
        $delete_stmt->bind_param("i", $order_id);
        
        if ($delete_stmt->execute()) {
            $_SESSION['success_msg'] = "Order deleted successfully!";
        } else {
            $_SESSION['error_msg'] = "Failed to delete order!";
        }
    } else {
        $_SESSION['error_msg'] = "Only pending orders can be deleted!";
    }
    
    header("Location: orders.php");
    exit();
}
?>

<?php include '../includes/header.php'; ?>

<!-- Success/Error Messages -->
<?php if (isset($_SESSION['success_msg'])): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?php echo nl2br(htmlspecialchars($_SESSION['success_msg'])); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php unset($_SESSION['success_msg']); ?>
<?php endif; ?>

<?php if (isset($_SESSION['error_msg'])): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?php echo nl2br(htmlspecialchars($_SESSION['error_msg'])); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php unset($_SESSION['error_msg']); ?>
<?php endif; ?>

<!-- Courier Success Modal -->
<?php if (isset($_SESSION['courier_success'])): ?>
<div class="modal fade show" id="courierSuccessModal" tabindex="-1" aria-modal="true" style="display: block; padding-right: 16px;">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title">✅ Courier Dispatch Successful</h5>
                <button type="button" class="btn-close btn-close-white" onclick="closeSuccessModal()"></button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-4">
                    <i class="fas fa-check-circle fa-4x text-success mb-3"></i>
                    <h4>Order Successfully Dispatched!</h4>
                </div>
                
                <div class="card mb-3">
                    <div class="card-body">
                        <h6 class="card-title">Order Information</h6>
                        <table class="table table-sm">
                            <tr>
                                <th>Order Number:</th>
                                <td><?php echo htmlspecialchars($_SESSION['courier_success']['order_number']); ?></td>
                            </tr>
                            <tr>
                                <th>Customer:</th>
                                <td><?php echo htmlspecialchars($_SESSION['courier_success']['customer_name']); ?></td>
                            </tr>
                            <tr>
                                <th>Phone:</th>
                                <td><?php echo htmlspecialchars($_SESSION['courier_success']['customer_phone']); ?></td>
                            </tr>
                        </table>
                    </div>
                </div>
                
                <div class="card mb-3">
                    <div class="card-body">
                        <h6 class="card-title">Courier Information</h6>
                        <table class="table table-sm">
                            <tr class="table-success">
                                <th>Consignment ID:</th>
                                <td><strong><?php echo htmlspecialchars($_SESSION['courier_success']['consignment_id']); ?></strong></td>
                            </tr>
                            <tr class="table-success">
                                <th>Tracking Code:</th>
                                <td><strong><?php echo htmlspecialchars($_SESSION['courier_success']['tracking_code']); ?></strong></td>
                            </tr>
                        </table>
                    </div>
                </div>
                
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> 
                    <strong>Status Updated:</strong> Order status has been changed to <span class="badge bg-secondary">Shipped</span>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeSuccessModal()">Close</button>
                <button type="button" class="btn btn-success" onclick="copyTrackingInfo()">
                    <i class="fas fa-copy"></i> Copy Tracking Info
                </button>
            </div>
        </div>
    </div>
</div>
<div class="modal-backdrop fade show"></div>
<?php 
    unset($_SESSION['courier_success']);
endif; 
?>

<!-- Fraud Check Modal -->
<div class="modal fade" id="fraudCheckModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title text-white"><i class="fas fa-shield-alt"></i> Customer Fraud Check</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="fraudCheckContent">
                <div class="text-center">
                    <div class="spinner-border text-warning" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Checking customer information...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-warning" onclick="refreshFraudCheck()">
                    <i class="fas fa-sync-alt"></i> Refresh
                </button>
            </div>
        </div>
    </div>
</div>

<div class="content-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h2 class="card-title">Order Management</h2>
        <a href="create_order.php" class="btn btn-success">
            <i class="fas fa-plus"></i> <span class="d-none d-md-inline">Create New Order</span>
        </a>
    </div>
    
    <div class="card-body">
        <!-- Enhanced Order Summary Cards (Status Filter Cards) -->
        <div class="row mb-4">
            <!-- Today's Orders Card -->
            <div class="col-6 col-md-4 col-lg-3 mb-3">
                <div class="card bg-primary text-white clickable-card" 
                     onclick="filterOrders('all', 'today')"
                     style="cursor: pointer; transition: all 0.3s; <?php echo ($status_filter == 'all' && $date_from == $today && $date_to == $today) ? 'transform: scale(1.05); box-shadow: 0 4px 12px rgba(0,0,0,0.15);' : ''; ?>">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="card-title mb-1">Today's Orders</h6>
                                <h4 class="mb-0"><?php echo $today_count; ?></h4>
                                <small>৳<?php echo number_format($today_amount, 0); ?></small>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-calendar-day fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- All Orders Card -->
            <div class="col-6 col-md-4 col-lg-3 mb-3">
                <div class="card bg-info text-white clickable-card" 
                     onclick="filterOrders('all')"
                     style="cursor: pointer; transition: all 0.3s; <?php echo $status_filter == 'all' ? 'transform: scale(1.05); box-shadow: 0 4px 12px rgba(0,0,0,0.15);' : ''; ?>">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="card-title mb-1">All Orders</h6>
                                <h4 class="mb-0"><?php echo $total_orders; ?></h4>
                                <small>৳<?php echo number_format($total_revenue, 0); ?></small>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-shopping-cart fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Status Cards -->
            <?php 
            // Define status colors and icons
            $status_config = [
                'pending' => ['color' => 'warning', 'icon' => 'clock'],
                'confirmed' => ['color' => 'primary', 'icon' => 'check-circle'],
                'confirmed' => ['color' => 'info', 'icon' => 'cog'],
                'shipped' => ['color' => 'secondary', 'icon' => 'truck'],
                'delivered' => ['color' => 'success', 'icon' => 'check-double'],
                'cancelled' => ['color' => 'danger', 'icon' => 'times-circle'],
                'pre_order' => ['color' => 'dark', 'icon' => 'box'],
                'hold' => ['color' => 'secondary', 'icon' => 'pause-circle'],
                'return' => ['color' => 'danger', 'icon' => 'undo']
            ];
            
            // Display all status cards
            foreach ($statuses as $status_value => $status_label): 
                $status_data = $order_counts[$status_value] ?? ['count' => 0, 'total_amount' => 0];
                $config = $status_config[$status_value] ?? ['color' => 'secondary', 'icon' => 'circle'];
            ?>
            <div class="col-6 col-md-4 col-lg-3 mb-3">
                <div class="card bg-<?php echo $config['color']; ?> text-white clickable-card" 
                     onclick="filterOrders('<?php echo $status_value; ?>')"
                     style="cursor: pointer; transition: all 0.3s; <?php echo $status_filter == $status_value ? 'transform: scale(1.05); box-shadow: 0 4px 12px rgba(0,0,0,0.15);' : ''; ?>">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="card-title mb-1"><?php echo $status_label; ?></h6>
                                <h4 class="mb-0"><?php echo $status_data['count']; ?></h4>
                                <small>৳<?php echo number_format($status_data['total_amount'], 0); ?></small>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-<?php echo $config['icon']; ?> fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Filters (Mobile Responsive) -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <form method="GET" class="row g-2">
                           
                            
                            <div class="col-6 col-md-2">
                                <label class="form-label">From</label>
                                <input type="date" name="date_from" class="form-control" value="<?php echo $date_from; ?>">
                            </div>
                            
                            <div class="col-6 col-md-2">
                                <label class="form-label">To</label>
                                <input type="date" name="date_to" class="form-control" value="<?php echo $date_to; ?>">
                            </div>
                            
                            <div class="col-12 col-md-3">
                                <label class="form-label">Search</label>
                                <input type="text" name="search" class="form-control" 
                                       placeholder="Order #, Customer, Phone" 
                                       value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            
                            <div class="col-6 col-md-2">
                                <button type="submit" class="btn btn-primary w-100 mt-4">
                                    <i class="fas fa-filter"></i> <span class="d-none d-md-inline">Filter</span>
                                </button>
                            </div>
                            
                            <div class="col-6 col-md-2">
                                <button type="button" onclick="resetFilters()" class="btn btn-secondary w-100 mt-4">
                                    <i class="fas fa-redo"></i> <span class="d-none d-md-inline">Reset</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Orders Table (Mobile Responsive) -->
        <div class="table-responsive">
            <table class="table table-hover" id="ordersTable">
                <thead class="table-light d-none d-md-table-header-group">
                    <tr>
                        <th width="100">Order #</th>
                        <th>Customer</th>
                        <th>Phone</th>
                        <th>Items</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th width="220" class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($order = $orders_result->fetch_assoc()): 
                        // Get order items with images and variants
                        $items_query = "SELECT 
                                          oi.*,
                                          p.name as product_name,
                                          p.image_path,
                                          pv.size,
                                          pv.color,
                                          p.image_path as variant_image
                                        FROM order_items oi
                                        LEFT JOIN products p ON oi.product_id = p.id
                                        LEFT JOIN product_variants pv ON oi.variant_id = pv.id
                                        WHERE oi.order_id = {$order['id']}
                                        LIMIT 3";
                        $items_result = $db->conn->query($items_query);
                        $items_count = $items_result->num_rows;
                        
                        // Status badge color
                        $status_colors = [
                            'pending' => 'warning',
                            'confirmed' => 'primary',
                            'confirmed' => 'info',
                            'shipped' => 'secondary',
                            'delivered' => 'success',
                            'cancelled' => 'danger',
                            'pre_order' => 'info',
                            'hold' => 'secondary',
                            'return' => 'dark'
                        ];
                        $status_color = $status_colors[$order['status']] ?? 'secondary';
                    ?>
                    <tr class="order-row">
                        <!-- Mobile View -->
                        <td class="d-md-none">
                            <div class="mobile-order-card">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <strong class="fs-6"><?php echo $order['order_number']; ?></strong>
                                        <?php if ($order['consignment_id']): ?>
                                            <div class="small text-success">
                                                <i class="fas fa-shipping-fast"></i> <?php echo $order['consignment_id']; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <span class="badge bg-<?php echo $status_color; ?>">
                                        <?php echo $statuses[$order['status']]; ?>
                                    </span>
                                </div>
                                
                                <div class="mb-2">
                                    <strong><?php echo htmlspecialchars($order['customer_name']); ?></strong><br>
                                    <div class="d-flex align-items-center mt-1">
                                        <small class="text-muted me-2"><?php echo $order['customer_phone']; ?></small>
                                        <button type="button" class="btn btn-xs btn-warning fraud-check-btn" 
                                                data-phone="<?php echo $order['customer_phone']; ?>"
                                                data-customer-name="<?php echo htmlspecialchars($order['customer_name']); ?>"
                                                data-bs-toggle="modal" 
                                                data-bs-target="#fraudCheckModal"
                                                title="Check Fraud Status">
                                            <i class="fas fa-shield-alt"></i>
                                        </button>
                                    </div>
                                </div>
                                
                                <!-- Item Images and Variants (Mobile) -->
                                <div class="mb-2">
                                    <small class="text-muted">Items:</small>
                                    <div class="d-flex flex-wrap gap-2 mt-1">
                                        <?php while ($item = $items_result->fetch_assoc()): ?>
                                        <div class="item-thumbnail">
                                            <?php 
                                            $image = !empty($item['variant_image']) ? $item['variant_image'] : $item['image'];
                                            $image_url = !empty($image) ? '' . $image : '../assets/images/no-image.png';
                                            ?>
                                            <img src="../<?php echo $image_url; ?>" 
                                                 alt="<?php echo htmlspecialchars($item['product_name']); ?>"
                                                 class="img-thumbnail" 
                                                 style="width: 50px; height: 50px; object-fit: cover;">
                                            <div class="small text-center">
                                                <?php if ($item['size'] || $item['color']): ?>
                                                    <span class="badge bg-light text-dark">
                                                        <?php if ($item['size']) echo $item['size']; ?>
                                                        <?php if ($item['size'] && $item['color']) echo '/'; ?>
                                                        <?php if ($item['color']) echo $item['color']; ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <?php endwhile; 
                                        // Reset pointer for desktop view
                                        $items_result->data_seek(0);
                                        ?>
                                        <?php if ($items_count > 3): ?>
                                            <div class="item-thumbnail">
                                                <div class="img-thumbnail d-flex align-items-center justify-content-center" 
                                                     style="width: 50px; height: 50px; background: #f8f9fa;">
                                                    <span class="text-muted">+<?php echo $items_count - 3; ?></span>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div>
                                        <strong>৳<?php echo number_format($order['total_amount'], 2); ?></strong>
                                        <div class="small text-muted">Shipping: ৳<?php echo number_format($order['shipping_charge'] ?? 0, 2); ?></div>
                                    </div>
                                </div>
                                
                                <!-- Mobile Actions -->
                                <div class="d-flex justify-content-between mt-2 pt-2 border-top">
                                    <button type="button" class="btn btn-sm btn-outline-info view-order" 
                                            data-order-id="<?php echo $order['id']; ?>"
                                            data-bs-toggle="modal" 
                                            data-bs-target="#orderDetailsModal"
                                            title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    
                                    <!-- EDIT ORDER BUTTON -->
                                    <a href="edit_order.php?id=<?php echo $order['id']; ?>" 
                                       class="btn btn-sm btn-outline-warning"
                                       title="Edit Order">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    
                                    <button type="button" class="btn btn-sm btn-outline-primary update-status-btn" 
                                            data-order-id="<?php echo $order['id']; ?>"
                                            data-current-status="<?php echo $order['status']; ?>"
                                            data-order-number="<?php echo $order['order_number']; ?>"
                                            data-bs-toggle="modal" 
                                            data-bs-target="#updateStatusModal"
                                            title="Update Status">
                                        <i class="fas fa-exchange-alt"></i>
                                    </button>
                                    
                                    <!-- ALWAYS SHOW SEND TO COURIER BUTTON -->
                                    <?php if (empty($order['consignment_id'])): ?>
                                        <a href="orders.php?send_to_courier=<?php echo $order['id']; ?>" 
                                           class="btn btn-sm btn-outline-success send-to-courier"
                                           onclick="return confirm('Send this order to Packzy Courier?\nOrder status will be changed to SHIPPED.')"
                                           title="Send to Courier">
                                            <i class="fas fa-truck"></i>
                                        </a>
                                    <?php else: ?>
                                        <span class="btn btn-sm btn-success disabled"
                                              title="Already sent to courier">
                                            <i class="fas fa-check"></i>
                                        </span>
                                    <?php endif; ?>
                                    
                                    <a href="invoice.php?order_id=<?php echo $order['id']; ?>" 
                                       class="btn btn-sm btn-outline-secondary" 
                                       target="_blank"
                                       title="Print Invoice">
                                        <i class="fas fa-print"></i>
                                    </a>
                                    
                                    <?php if ($order['status'] === 'pending'): ?>
                                        <a href="orders.php?delete_order=<?php echo $order['id']; ?>" 
                                           class="btn btn-sm btn-outline-danger delete-order"
                                           onclick="return confirm('Delete this order?')"
                                           title="Delete Order">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        
                        <!-- Desktop View -->
                        <td class="d-none d-md-table-cell">
                            <strong><?php echo $order['order_number']; ?></strong>
                            <?php if ($order['consignment_id']): ?>
                                <div class="small text-success">
                                    <i class="fas fa-shipping-fast"></i> <?php echo $order['consignment_id']; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="d-none d-md-table-cell">
                            <div><strong><?php echo htmlspecialchars($order['customer_name']); ?></strong></div>
                            <?php if (!empty($order['assigned_user_name'])): ?>
                                <small class="text-muted">
                                    <i class="fas fa-user"></i> <?php echo htmlspecialchars($order['assigned_user_name']); ?>
                                </small>
                            <?php endif; ?>
                        </td>
                        <td class="d-none d-md-table-cell">
                            <div class="d-flex align-items-center">
                                <span class="me-2"><?php echo $order['customer_phone']; ?></span>
                                <button type="button" class="btn btn-xs btn-warning fraud-check-btn" 
                                        data-phone="<?php echo $order['customer_phone']; ?>"
                                        data-customer-name="<?php echo htmlspecialchars($order['customer_name']); ?>"
                                        data-bs-toggle="modal" 
                                        data-bs-target="#fraudCheckModal"
                                        title="Check Fraud Status">
                                    <i class="fas fa-shield-alt"></i>
                                </button>
                            </div>
                        </td>
                        <td class="d-none d-md-table-cell">
                            <div class="d-flex align-items-center">
                                <!-- Item Images -->
                                <div class="d-flex me-3">
                                    <?php 
                                    $item_counter = 0;
                                    while ($item = $items_result->fetch_assoc()): 
                                        $item_counter++;
                                        if ($item_counter > 3) break;
                                        
                                        $image = !empty($item['variant_image']) ? $item['variant_image'] : $item['image'];
                                        $image_url = !empty($image) ? '' . $image : '../assets/images/no-image.png';
                                    ?>
                                    <div class="position-relative me-1">
                                        <img src="../<?php echo $image_url; ?>" 
                                             alt="<?php echo htmlspecialchars($item['product_name']); ?>"
                                             class="img-thumbnail" 
                                             style="width: 40px; height: 40px; object-fit: cover;"
                                             title="<?php echo htmlspecialchars($item['product_name']); ?>">
                                        <?php if ($item['size'] || $item['color']): ?>
                                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-info" 
                                                  style="font-size: 8px; min-width: 16px; height: 16px;">
                                                <?php if ($item['size']) echo substr($item['size'], 0, 1); ?>
                                                <?php if ($item['color']) echo substr($item['color'], 0, 1); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php endwhile; 
                                    // Reset pointer
                                    $items_result->data_seek(0);
                                    ?>
                                </div>
                                
                                <!-- Item Count -->
                                <div>
                                    <span class="badge bg-light text-dark"><?php echo $items_count; ?> items</span>
                                    <?php if ($items_count > 3): ?>
                                        <span class="badge bg-secondary">+<?php echo $items_count - 3; ?> more</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td class="d-none d-md-table-cell">
                            <strong>৳<?php echo number_format($order['total_amount'], 2); ?></strong><br>
                            <small class="text-muted">Shipping: ৳<?php echo number_format($order['shipping_charge'] ?? 0, 2); ?></small>
                        </td>
                        <td class="d-none d-md-table-cell">
                            <span class="badge bg-<?php echo $status_color; ?>">
                                <?php echo $statuses[$order['status']]; ?>
                            </span>
                        </td>
                        <td class="d-none d-md-table-cell text-center">
                            <div class="btn-group btn-group-sm" role="group">
                                <button type="button" class="btn btn-outline-info view-order" 
                                        data-order-id="<?php echo $order['id']; ?>"
                                        data-bs-toggle="modal" 
                                        data-bs-target="#orderDetailsModal"
                                        title="View Details">
                                    <i class="fas fa-eye"></i>
                                </button>
                                
                                <!-- EDIT ORDER BUTTON -->
                                <a href="edit_order.php?id=<?php echo $order['id']; ?>" 
                                   class="btn btn-outline-warning"
                                   title="Edit Order">
                                    <i class="fas fa-edit"></i>
                                </a>
                                
                                <button type="button" class="btn btn-outline-primary update-status-btn" 
                                        data-order-id="<?php echo $order['id']; ?>"
                                        data-current-status="<?php echo $order['status']; ?>"
                                        data-order-number="<?php echo $order['order_number']; ?>"
                                        data-bs-toggle="modal" 
                                        data-bs-target="#updateStatusModal"
                                        title="Update Status">
                                    <i class="fas fa-exchange-alt"></i>
                                </button>
                                
                                <!-- ALWAYS SHOW SEND TO COURIER BUTTON -->
                                <?php if (empty($order['consignment_id'])): ?>
                                    <a href="orders.php?send_to_courier=<?php echo $order['id']; ?>" 
                                       class="btn btn-outline-success send-to-courier"
                                       onclick="return confirm('Send this order to Packzy Courier?\nOrder status will be changed to SHIPPED.')"
                                       title="Send to Courier">
                                        <i class="fas fa-truck"></i>
                                    </a>
                                <?php else: ?>
                                    <span class="btn btn-success disabled"
                                          title="Already sent to courier">
                                        <i class="fas fa-check"></i>
                                    </span>
                                <?php endif; ?>
                                
                                <a href="invoice.php?order_id=<?php echo $order['id']; ?>" 
                                   class="btn btn-outline-secondary" 
                                   target="_blank"
                                   title="Print Invoice">
                                    <i class="fas fa-print"></i>
                                </a>
                                
                                <?php if ($order['status'] === 'pending'): ?>
                                    <a href="orders.php?delete_order=<?php echo $order['id']; ?>" 
                                       class="btn btn-outline-danger delete-order"
                                       onclick="return confirm('Delete this order?')"
                                       title="Delete Order">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    
                    <?php if ($orders_result->num_rows == 0): ?>
                    <tr>
                        <td colspan="8" class="text-center py-4">
                            <div class="text-muted">
                                <i class="fas fa-shopping-cart fa-2x mb-3"></i><br>
                                No orders found
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination (if needed) -->
        <div class="d-flex justify-content-between align-items-center mt-3">
            <div class="text-muted small">
                Showing <?php echo $orders_result->num_rows; ?> orders
            </div>
            <div>
                <button class="btn btn-outline-primary" onclick="exportOrders()">
                    <i class="fas fa-file-excel"></i> <span class="d-none d-md-inline">Export to Excel</span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Order Details Modal -->
<div class="modal fade" id="orderDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Order Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="orderDetailsContent">
                Loading order details...
            </div>
        </div>
    </div>
</div>

<!-- Update Status Modal -->
<div class="modal fade" id="updateStatusModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Update Order Status</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Order: <strong id="statusOrderNumber"></strong></p>
                <form method="POST" id="updateStatusForm">
                    <input type="hidden" name="order_id" id="updateOrderId">
                    
                    <div class="mb-3">
                        <label class="form-label">Current Status</label>
                        <input type="text" class="form-control" id="currentStatus" readonly>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">New Status</label>
                        <select name="status" class="form-select" id="newStatus" required>
                            <option value="">Select Status</option>
                            <?php foreach ($statuses as $value => $label): ?>
                                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Reason for Change (Optional)</label>
                        <textarea name="update_reason" class="form-control" rows="2" 
                                  placeholder="Enter reason for status change..."></textarea>
                    </div>
                    
                    <div class="text-end">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_status" class="btn btn-primary">Update</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<style>
/* Status Cards Styling */
.clickable-card {
    transition: all 0.3s ease;
    border: 2px solid transparent;
    height: 100%;
    position: relative;
    overflow: hidden;
}

.clickable-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 20px rgba(0,0,0,0.1);
    border-color: rgba(255,255,255,0.5);
}

.clickable-card:active {
    transform: translateY(-2px);
}

.card-body.p-3 {
    padding: 1rem !important;
}

.card-title {
    font-size: 0.85rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 0.5rem;
}

.clickable-card h4 {
    font-weight: 700;
    font-size: 1.75rem;
}

.clickable-card small {
    font-size: 0.85rem;
    opacity: 0.9;
}

/* Card colors with gradients */
.bg-warning { 
    background: linear-gradient(135deg, #ffc107, #ff9800) !important; 
    border-color: #ffc107 !important;
}
.bg-primary { 
    background: linear-gradient(135deg, #007bff, #0056b3) !important;
    border-color: #007bff !important;
}
.bg-info { 
    background: linear-gradient(135deg, #17a2b8, #138496) !important;
    border-color: #17a2b8 !important;
}
.bg-secondary { 
    background: linear-gradient(135deg, #6c757d, #545b62) !important;
    border-color: #6c757d !important;
}
.bg-success { 
    background: linear-gradient(135deg, #28a745, #1e7e34) !important;
    border-color: #28a745 !important;
}
.bg-danger { 
    background: linear-gradient(135deg, #dc3545, #bd2130) !important;
    border-color: #dc3545 !important;
}
.bg-dark { 
    background: linear-gradient(135deg, #343a40, #1d2124) !important;
    border-color: #343a40 !important;
}

/* Active card indicator */
.clickable-card[style*="transform: scale"]::before {
    content: '✓';
    position: absolute;
    top: 5px;
    right: 5px;
    width: 20px;
    height: 20px;
    background-color: rgba(255,255,255,0.2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: bold;
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% { transform: scale(0.8); opacity: 0.5; }
    50% { transform: scale(1.2); opacity: 1; }
    100% { transform: scale(0.8); opacity: 0.5; }
}

/* Loading indicator for card clicks */
.card.loading {
    position: relative;
    overflow: hidden;
}

.card.loading::after {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(255,255,255,0.3);
    z-index: 1;
}

.card.loading::before {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    width: 30px;
    height: 30px;
    margin: -15px 0 0 -15px;
    border: 3px solid rgba(255,255,255,0.3);
    border-top: 3px solid #fff;
    border-radius: 50%;
    animation: spin 1s linear infinite;
    z-index: 2;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

/* Fraud Check Button */
.fraud-check-btn {
    padding: 2px 6px !important;
    font-size: 10px !important;
    border-radius: 4px !important;
}

.fraud-check-btn:hover {
    background-color: #e0a800 !important;
    border-color: #d39e00 !important;
}

/* Item Thumbnails */
.item-thumbnail {
    position: relative;
    text-align: center;
}

.item-thumbnail .badge {
    position: absolute;
    top: -5px;
    right: -5px;
    font-size: 8px;
    padding: 2px 4px;
    min-width: 16px;
    height: 16px;
}

/* Fraud Check Modal Styles */
#fraudCheckModal .modal-content {
    border: 3px solid #ffc107;
}

#fraudCheckModal .modal-header {
    background: linear-gradient(135deg, #ffc107, #ff9800);
}

/* Courier Service Status Cards */
.courier-card {
    border-left: 4px solid;
    transition: all 0.3s;
}

.courier-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

.steadfast-card { border-left-color: #3498db !important; }
.pathao-card { border-left-color: #2ecc71 !important; }
.redx-card { border-left-color: #e74c3c !important; }
.paperfly-card { border-left-color: #9b59b6 !important; }

/* Status indicators */
.status-indicator {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    display: inline-block;
    margin-right: 5px;
}

.status-success { background-color: #28a745; }
.status-warning { background-color: #ffc107; }
.status-danger { background-color: #dc3545; }
.status-info { background-color: #17a2b8; }

/* Responsive adjustments */
@media (max-width: 768px) {
    .col-6.col-md-4.col-lg-3 {
        padding: 0.25rem;
    }
    
    .clickable-card .card-body.p-3 {
        padding: 0.75rem !important;
    }
    
    .clickable-card h4 {
        font-size: 1.5rem;
    }
    
    .card-title {
        font-size: 0.75rem;
    }
    
    .fas.fa-2x {
        font-size: 1.5rem !important;
    }
    
    .item-thumbnail img {
        width: 40px !important;
        height: 40px !important;
    }
}

/* Mobile Responsive Styles */
@media (max-width: 768px) {
    .card-header .btn {
        padding: 0.375rem 0.75rem;
        font-size: 0.875rem;
    }
    
    .mobile-order-card {
        padding: 0;
    }
    
    .btn-group-sm > .btn {
        padding: 0.25rem 0.5rem;
        margin: 0 2px;
    }
    
    .table th, .table td {
        padding: 0.5rem;
    }
    
    .modal-dialog {
        margin: 0.5rem;
    }
    
    .modal-body {
        max-height: calc(100vh - 200px);
        overflow-y: auto;
    }
    
    .d-md-table-header-group {
        display: none !important;
    }
    
    .d-none.d-md-table-cell {
        display: none !important;
    }
    
    .order-row > td.d-md-none {
        display: block !important;
        padding: 1rem;
        border-bottom: 2px solid #dee2e6;
    }
    
    .mobile-order-card {
        background: #fff;
        border-radius: 8px;
        padding: 1rem;
        margin-bottom: 0.5rem;
    }
    
    #courierSuccessModal .modal-dialog {
        margin: 1rem;
    }
    
    /* Mobile Action Buttons */
    .mobile-order-card .d-flex.justify-content-between {
        flex-wrap: wrap;
        gap: 5px;
    }
    
    .mobile-order-card .btn-sm {
        flex: 1;
        min-width: 40px;
        margin: 2px;
        font-size: 0.75rem;
        padding: 0.25rem 0.5rem;
    }
}

@media (min-width: 769px) {
    .order-row > td.d-md-none {
        display: none !important;
    }
}

/* General Styles */
.btn-group-sm > .btn {
    padding: 0.25rem 0.5rem;
    font-size: 0.875rem;
}

.badge {
    font-weight: 500;
    font-size: 0.75em;
}

.table td {
    vertical-align: middle;
}

.card {
    border: none;
    box-shadow: 0 2px 4px rgba(0,0,0,.1);
}

.card-header {
    background-color: #fff;
    border-bottom: 1px solid rgba(0,0,0,.125);
}

/* Status Badge Colors */
.bg-warning { background-color: #ffc107 !important; }
.bg-primary { background-color: #007bff !important; }
.bg-info { background-color: #17a2b8 !important; }
.bg-secondary { background-color: #6c757d !important; }
.bg-success { background-color: #28a745 !important; }
.bg-danger { background-color: #dc3545 !important; }
.bg-dark { background-color: #343a40 !important; }

/* Hover Effects */
.order-row:hover {
    background-color: #f8f9fa;
}

.btn-outline-success:hover {
    background-color: #28a745;
    border-color: #28a745;
}

.btn-outline-warning:hover {
    background-color: #ffc107;
    border-color: #ffc107;
}

/* Success Modal Styles */
#courierSuccessModal .modal-content {
    border: none;
    box-shadow: 0 5px 20px rgba(0,0,0,0.2);
}

#courierSuccessModal .modal-header {
    border-radius: 0.375rem 0.375rem 0 0;
}

#courierSuccessModal .table-sm th {
    width: 40%;
    font-weight: 600;
}

#courierSuccessModal .table-success {
    background-color: rgba(40, 167, 69, 0.1);
}

/* Card animations */
.card:hover {
    transform: translateY(-2px);
    transition: transform 0.2s ease;
}

/* Modal backdrop */
.modal-backdrop {
    opacity: 0.5;
}

/* Table responsive */
.table-responsive {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

/* Better mobile buttons */
@media (max-width: 576px) {
    .btn {
        padding: 0.375rem 0.75rem;
        font-size: 0.875rem;
        line-height: 1.5;
    }
    
    .btn-sm {
        padding: 0.25rem 0.5rem;
        font-size: 0.75rem;
    }
    
    .btn-group-sm > .btn {
        padding: 0.2rem 0.4rem;
        font-size: 0.7rem;
    }
}
</style>

<script>
// View order details
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('view-order') || e.target.closest('.view-order')) {
        const button = e.target.classList.contains('view-order') ? e.target : e.target.closest('.view-order');
        const orderId = button.dataset.orderId;
        
        fetch(`get_order_details.php?order_id=${orderId}`)
            .then(response => response.text())
            .then(html => {
                document.getElementById('orderDetailsContent').innerHTML = html;
            })
            .catch(error => {
                console.error('Error:', error);
                document.getElementById('orderDetailsContent').innerHTML = 
                    '<div class="text-center text-danger p-4">' +
                    '<i class="fas fa-exclamation-triangle fa-2x mb-3"></i><br>' +
                    'Error loading order details' +
                    '</div>';
            });
    }
});

// Update status modal
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('update-status-btn') || e.target.closest('.update-status-btn')) {
        const button = e.target.classList.contains('update-status-btn') ? e.target : e.target.closest('.update-status-btn');
        const orderId = button.dataset.orderId;
        const currentStatus = button.dataset.currentStatus;
        const orderNumber = button.dataset.orderNumber;
        
        document.getElementById('statusOrderNumber').textContent = orderNumber;
        document.getElementById('updateOrderId').value = orderId;
        document.getElementById('currentStatus').value = 
            <?php echo json_encode($statuses); ?>[currentStatus] || currentStatus;
        
        // Set default new status based on current status
        const nextStatuses = {
            'pending': 'confirmed',
            'confirmed': 'confirmed',
            'confirmed': 'shipped',
            'shipped': 'delivered'
        };
        
        const nextStatus = nextStatuses[currentStatus] || currentStatus;
        document.getElementById('newStatus').value = nextStatus;
    }
});

// Fraud Check functionality
let currentFraudCheckPhone = '';
let currentFraudCheckName = '';

document.addEventListener('click', function(e) {
    if (e.target.classList.contains('fraud-check-btn') || e.target.closest('.fraud-check-btn')) {
        const button = e.target.classList.contains('fraud-check-btn') ? e.target : e.target.closest('.fraud-check-btn');
        currentFraudCheckPhone = button.dataset.phone;
        currentFraudCheckName = button.dataset.customerName;
        
        performFraudCheck(currentFraudCheckPhone, currentFraudCheckName);
    }
});

function performFraudCheck(phone, name) {
    const modalContent = document.getElementById('fraudCheckContent');
    
    // Show loading
    modalContent.innerHTML = `
        <div class="text-center">
            <div class="spinner-border text-warning" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="mt-2">Checking customer information for ${phone}...</p>
        </div>
    `;
    
    // Make API request
    fetch(`https://egoluck.com/api/admin/customer/order/info?customer_phone=${phone}`)
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            displayFraudCheckResults(data, phone, name);
        })
        .catch(error => {
            console.error('Error:', error);
            modalContent.innerHTML = `
                <div class="text-center text-danger">
                    <i class="fas fa-exclamation-triangle fa-3x mb-3"></i>
                    <h5>Error Loading Fraud Check</h5>
                    <p>Failed to fetch customer information. Please try again.</p>
                    <p class="small text-muted">Error: ${error.message}</p>
                </div>
            `;
        });
}

function displayFraudCheckResults(data, phone, name) {
    const modalContent = document.getElementById('fraudCheckContent');
    
    let html = `
        <div class="mb-4">
            <h5><i class="fas fa-user-shield text-warning"></i> Customer Fraud Check</h5>
            <div class="row">
                <div class="col-md-6">
                    <p><strong>Customer:</strong> ${name}</p>
                </div>
                <div class="col-md-6">
                    <p><strong>Phone:</strong> ${phone}</p>
                </div>
            </div>
        </div>
    `;
    
    // Overall Status
    html += `
        <div class="card mb-3 ${data.status ? 'border-success' : 'border-danger'}">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="card-title mb-0">Overall Status</h6>
                        <p class="mb-0">API Response: ${data.status ? 'Success' : 'Failed'}</p>
                    </div>
                    <div>
                        <span class="badge ${data.status ? 'bg-success' : 'bg-danger'}">
                            ${data.status ? 'SAFE' : 'CHECK NEEDED'}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Steadfast Information
    if (data.steadfast_response) {
        const sf = data.steadfast_response;
        const fraudCount = sf.total_fraud_reports ? sf.total_fraud_reports.length : 0;
        
        html += `
            <div class="card mb-3 steadfast-card">
                <div class="card-header bg-transparent">
                    <h6 class="mb-0"><i class="fas fa-truck"></i> Steadfast Courier</h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <div class="text-center p-2">
                                <h4 class="text-primary">${sf.total_parcels || 0}</h4>
                                <small class="text-muted">Total Parcels</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-center p-2">
                                <h4 class="text-success">${sf.total_delivered || 0}</h4>
                                <small class="text-muted">Delivered</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-center p-2">
                                <h4 class="text-warning">${sf.total_cancelled || 0}</h4>
                                <small class="text-muted">Cancelled</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-center p-2">
                                <h4 class="${fraudCount > 0 ? 'text-danger' : 'text-success'}">${fraudCount}</h4>
                                <small class="text-muted">Fraud Reports</small>
                            </div>
                        </div>
                    </div>
                    ${fraudCount > 0 ? `
                    <div class="alert alert-danger mt-2">
                        <i class="fas fa-exclamation-triangle"></i> 
                        <strong>Warning:</strong> ${fraudCount} fraud report(s) found!
                    </div>
                    ` : ''}
                </div>
            </div>
        `;
    }
    
    // Pathao Information
    if (data.pathao_response) {
        const pathao = data.pathao_response;
        
        html += `
            <div class="card mb-3 pathao-card">
                <div class="card-header bg-transparent">
                    <h6 class="mb-0"><i class="fas fa-motorcycle"></i> Pathao Courier</h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <p><strong>Status:</strong> 
                                <span class="badge ${pathao.type === 'success' ? 'bg-success' : 'bg-danger'}">
                                    ${pathao.type || 'N/A'}
                                </span>
                            </p>
                            <p><strong>Message:</strong> ${pathao.message || 'N/A'}</p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>Customer Rating:</strong> 
                                <span class="badge ${pathao.data && pathao.data.customer_rating === 'new_customer' ? 'bg-info' : 'bg-warning'}">
                                    ${pathao.data && pathao.data.customer_rating ? pathao.data.customer_rating.replace('_', ' ').toUpperCase() : 'N/A'}
                                </span>
                            </p>
                            <p><strong>Address Book:</strong> ${pathao.data && pathao.data.address_book ? pathao.data.address_book.length : 0} addresses</p>
                        </div>
                    </div>
                </div>
            </div>
        `;
    }
    
    // Redx Information
    if (data.redx_response) {
        const redx = data.redx_response;
        const delivered = parseInt(redx.deliveredParcels) || 0;
        const total = parseInt(redx.totalParcels) || 0;
        const deliveryRate = total > 0 ? Math.round((delivered / total) * 100) : 0;
        
        html += `
            <div class="card mb-3 redx-card">
                <div class="card-header bg-transparent">
                    <h6 class="mb-0"><i class="fas fa-shipping-fast"></i> Redx Courier</h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <div class="text-center p-2">
                                <h4>${total}</h4>
                                <small class="text-muted">Total Parcels</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-center p-2">
                                <h4 class="${deliveryRate >= 80 ? 'text-success' : deliveryRate >= 50 ? 'text-warning' : 'text-danger'}">
                                    ${deliveryRate}%
                                </h4>
                                <small class="text-muted">Delivery Rate</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-center p-2">
                                <h4>${redx.returnPercentage || 0}%</h4>
                                <small class="text-muted">Return Rate</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-center p-2">
                                <h5>
                                    <span class="badge ${redx.customerSegment === 'Normal Customer' ? 'bg-success' : 'bg-warning'}">
                                        ${redx.customerSegment || 'Unknown'}
                                    </span>
                                </h5>
                                <small class="text-muted">Customer Segment</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;
    }
    
    // Paperfly Information
    if (data.paperfly_response) {
        html += `
            <div class="card mb-3 paperfly-card">
                <div class="card-header bg-transparent">
                    <h6 class="mb-0"><i class="fas fa-plane"></i> Paperfly Courier</h6>
                </div>
                <div class="card-body">
                    <p>Data available from Paperfly</p>
                </div>
            </div>
        `;
    } else {
        html += `
            <div class="card mb-3 paperfly-card">
                <div class="card-header bg-transparent">
                    <h6 class="mb-0"><i class="fas fa-plane"></i> Paperfly Courier</h6>
                </div>
                <div class="card-body">
                    <p class="text-muted">No data available from Paperfly</p>
                </div>
            </div>
        `;
    }
    
    // Risk Assessment
    html += `
        <div class="card">
            <div class="card-header bg-light">
                <h6 class="mb-0"><i class="fas fa-chart-line"></i> Risk Assessment</h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <h6>Recommendation:</h6>
                        ${getRiskRecommendation(data)}
                    </div>
                    <div class="col-md-6">
                        <h6>Last Checked:</h6>
                        <p>${new Date().toLocaleString()}</p>
                        <button class="btn btn-sm btn-outline-warning" onclick="refreshFraudCheck()">
                            <i class="fas fa-sync-alt"></i> Refresh Data
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    modalContent.innerHTML = html;
}

function getRiskRecommendation(data) {
    let riskLevel = 'LOW';
    let recommendation = 'Customer appears to be safe for delivery.';
    let colorClass = 'text-success';
    
    // Check for fraud reports
    if (data.steadfast_response && data.steadfast_response.total_fraud_reports && 
        data.steadfast_response.total_fraud_reports.length > 0) {
        riskLevel = 'HIGH';
        recommendation = '⚠️ High risk customer with fraud reports. Consider COD verification.';
        colorClass = 'text-danger';
    }
    // Check delivery rates
    else if (data.redx_response) {
        const delivered = parseInt(data.redx_response.deliveredParcels) || 0;
        const total = parseInt(data.redx_response.totalParcels) || 0;
        if (total > 0) {
            const deliveryRate = (delivered / total) * 100;
            if (deliveryRate < 50) {
                riskLevel = 'MEDIUM';
                recommendation = '⚠️ Low delivery rate. Consider additional verification.';
                colorClass = 'text-warning';
            }
        }
    }
    // Check if new customer
    else if (data.pathao_response && data.pathao_response.data && 
             data.pathao_response.data.customer_rating === 'new_customer') {
        riskLevel = 'MEDIUM';
        recommendation = '⚠️ New customer. Standard verification recommended.';
        colorClass = 'text-warning';
    }
    
    return `
        <p class="${colorClass}"><strong>${riskLevel} RISK</strong></p>
        <p>${recommendation}</p>
        <div class="progress" style="height: 8px;">
            <div class="progress-bar ${riskLevel === 'HIGH' ? 'bg-danger' : riskLevel === 'MEDIUM' ? 'bg-warning' : 'bg-success'}" 
                 style="width: ${riskLevel === 'HIGH' ? '100%' : riskLevel === 'MEDIUM' ? '60%' : '20%'}">
            </div>
        </div>
    `;
}

function refreshFraudCheck() {
    if (currentFraudCheckPhone && currentFraudCheckName) {
        performFraudCheck(currentFraudCheckPhone, currentFraudCheckName);
    }
}

// Filter orders when clicking on status cards
function filterOrders(status, dateFilter = '') {
    // Add loading class to clicked card
    const clickedCard = event.target.closest('.clickable-card');
    if (clickedCard) {
        clickedCard.classList.add('loading');
    }
    
    setTimeout(() => {
        let url = 'orders.php?status=' + encodeURIComponent(status);
        
        if (dateFilter === 'today') {
            const today = new Date().toISOString().split('T')[0];
            url += '&date_from=' + today + '&date_to=' + today;
        }
        
        // If clicking the same status that's already active, show all
        const currentStatus = getParameterByName('status');
        const currentDateFrom = getParameterByName('date_from');
        const currentDateTo = getParameterByName('date_to');
        const today = new Date().toISOString().split('T')[0];
        
        if (currentStatus === status && dateFilter === 'today' && currentDateFrom === today && currentDateTo === today) {
            // If already showing today's orders for this status, show all dates
            url = 'orders.php?status=' + encodeURIComponent(status);
        }
        
        window.location.href = url;
    }, 300); // Small delay for visual feedback
}

// Helper function to get URL parameters
function getParameterByName(name, url = window.location.href) {
    name = name.replace(/[\[\]]/g, '\\$&');
    const regex = new RegExp('[?&]' + name + '(=([^&#]*)|&|#|$)'),
        results = regex.exec(url);
    if (!results) return null;
    if (!results[2]) return '';
    return decodeURIComponent(results[2].replace(/\+/g, ' '));
}

// Confirm actions
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('delete-order') || e.target.closest('.delete-order')) {
        if (!confirm('Are you sure you want to delete this order?\nThis action cannot be undone.')) {
            e.preventDefault();
        }
    }
    
    if (e.target.classList.contains('send-to-courier') || e.target.closest('.send-to-courier')) {
        if (!confirm('Send this order to Packzy Courier?\n✅ Order status will be changed to SHIPPED.')) {
            e.preventDefault();
        }
    }
});

// Export orders to Excel
function exportOrders() {
    const table = document.getElementById('ordersTable');
    const html = table.outerHTML;
    
    const blob = new Blob([`<html><head><meta charset="UTF-8"></head><body><table>${html}</table></body></html>`], {
        type: 'application/vnd.ms-excel'
    });
    
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `orders_${new Date().toISOString().slice(0,10)}.xls`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

// Reset filters (reset to default 'pending')
function resetFilters() {
    window.location.href = 'orders.php?status=pending';
}

// Close success modal
function closeSuccessModal() {
    const modal = document.getElementById('courierSuccessModal');
    const backdrop = document.querySelector('.modal-backdrop');
    if (modal) {
        modal.style.display = 'none';
    }
    if (backdrop) {
        backdrop.style.display = 'none';
    }
}

// Copy tracking info to clipboard
function copyTrackingInfo() {
    const consignmentId = document.querySelector('.modal-body tr:nth-child(1) td:nth-child(2) strong')?.textContent;
    const trackingCode = document.querySelector('.modal-body tr:nth-child(2) td:nth-child(2) strong')?.textContent;
    
    const textToCopy = `Consignment ID: ${consignmentId}\nTracking Code: ${trackingCode}`;
    
    navigator.clipboard.writeText(textToCopy).then(() => {
        // Show copied notification
        const copyBtn = document.querySelector('.modal-footer .btn-success');
        const originalText = copyBtn.innerHTML;
        copyBtn.innerHTML = '<i class="fas fa-check"></i> Copied!';
        copyBtn.classList.remove('btn-success');
        copyBtn.classList.add('btn-info');
        
        setTimeout(() => {
            copyBtn.innerHTML = originalText;
            copyBtn.classList.remove('btn-info');
            copyBtn.classList.add('btn-success');
        }, 2000);
    }).catch(err => {
        console.error('Failed to copy: ', err);
        alert('Failed to copy tracking information.');
    });
}

// Mobile menu toggle for filters
document.addEventListener('DOMContentLoaded', function() {
    // Add responsive classes
    const tables = document.querySelectorAll('.table');
    tables.forEach(table => {
        table.classList.add('table-responsive');
    });
    
    // Auto-close success modal after 10 seconds
    setTimeout(() => {
        closeSuccessModal();
    }, 10000);
    
    // Add click animation to all clickable cards
    const clickableCards = document.querySelectorAll('.clickable-card');
    clickableCards.forEach(card => {
        card.addEventListener('click', function() {
            this.style.transform = 'scale(0.95)';
            setTimeout(() => {
                this.style.transform = '';
            }, 300);
        });
    });
});
</script>

<?php include '../includes/footer.php'; ?>