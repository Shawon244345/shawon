<?php
require_once '../config/init.php';
requireLogin();

$page_title = "My Orders";
$active_menu = "myorders";

// Get current user ID
$user_id = $_SESSION['user_id'];

// Status options
$statuses = [
    'pending' => 'Pending',
    'confirmed' => 'Confirmed',
    'processing' => 'Processing',
    'shipped' => 'Shipped',
    'delivered' => 'Delivered',
    'cancelled' => 'Cancelled'
];

// Filter parameter
$status_filter = $_GET['status'] ?? 'all';

// Build query - Only show orders assigned to current user
$query = "SELECT o.*, sa.area_name as shipping_area_name
          FROM orders o
          LEFT JOIN shipping_areas sa ON o.shipping_area_id = sa.id
          WHERE o.assigned_to = ?";

$params = [$user_id];
$types = "i";

if (!empty($status_filter) && $status_filter != 'all') {
    $query .= " AND o.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

$query .= " ORDER BY o.created_at DESC";

// Prepare and execute query
$stmt = $db->conn->prepare($query);

// Bind parameters correctly
if (count($params) > 0) {
    $bind_params = [$types];
    foreach ($params as $key => $value) {
        $bind_params[] = &$params[$key];
    }
    call_user_func_array([$stmt, 'bind_param'], $bind_params);
}

$stmt->execute();
$orders_result = $stmt->get_result();

// Get order counts for current user only
$count_query = "SELECT status, COUNT(*) as count FROM orders WHERE assigned_to = ? GROUP BY status";
$count_stmt = $db->conn->prepare($count_query);
$count_stmt->bind_param("i", $user_id);
$count_stmt->execute();
$count_result = $count_stmt->get_result();

$order_counts = [];
$total_orders = 0;
$total_delivered = 0;
$total_cancelled = 0;

while ($row = $count_result->fetch_assoc()) {
    $order_counts[$row['status']] = $row['count'];
    $total_orders += $row['count'];
    
    if ($row['status'] == 'delivered') {
        $total_delivered = $row['count'];
    }
    if ($row['status'] == 'cancelled') {
        $total_cancelled = $row['count'];
    }
}

// Handle status update
if (isset($_POST['update_status'])) {
    $order_id = intval($_POST['order_id']);
    $new_status = trim($_POST['status']);
    
    // Check if order belongs to current user
    $check_stmt = $db->conn->prepare("SELECT id FROM orders WHERE id = ? AND assigned_to = ?");
    $check_stmt->bind_param("ii", $order_id, $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        if (empty($new_status)) {
            $_SESSION['error_msg'] = "Order status cannot be empty!";
        } else {
            $update_stmt = $db->conn->prepare("UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ? AND assigned_to = ?");
            $update_stmt->bind_param("sii", $new_status, $order_id, $user_id);
            
            if ($update_stmt->execute()) {
                $_SESSION['success_msg'] = "Order status updated successfully!";
            } else {
                $_SESSION['error_msg'] = "Failed to update order status!";
            }
        }
    } else {
        $_SESSION['error_msg'] = "Order not found or not assigned to you!";
    }
    
    header("Location: myorder.php" . ($status_filter != 'all' ? "?status=" . $status_filter : ""));
    exit();
}
?>

<?php include '../includes/header.php'; ?>

<!-- Success/Error Messages -->
<?php if (isset($_SESSION['success_msg'])): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?php echo htmlspecialchars($_SESSION['success_msg']); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php unset($_SESSION['success_msg']); ?>
<?php endif; ?>

<?php if (isset($_SESSION['error_msg'])): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?php echo htmlspecialchars($_SESSION['error_msg']); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php unset($_SESSION['error_msg']); ?>
<?php endif; ?>

<!-- Fraud Check Modal -->
<div class="modal fade" id="fraudModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title text-white">Customer Fraud Check</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="fraudContent">
                <div class="text-center py-4">
                    <div class="spinner-border text-warning"></div>
                    <p class="mt-2">Checking customer information...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Update Status Modal -->
<div class="modal fade" id="statusModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="order_id" id="modalOrderId">
                <div class="modal-header">
                    <h5 class="modal-title">Update Order Status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Select New Status</label>
                        <select name="status" class="form-select" required>
                            <option value="">-- Select Status --</option>
                            <?php foreach ($statuses as $value => $label): ?>
                                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_status" class="btn btn-primary">Update</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="container-fluid py-3">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2>My Orders</h2>
            <p class="text-muted mb-0">Orders assigned to you</p>
        </div>
    </div>

    <!-- Status Filter Cards -->
    <div class="row g-2 mb-4">
        <div class="col-6 col-md-3">
            <div class="card <?php echo $status_filter == 'all' ? 'bg-primary text-white' : 'bg-light'; ?> clickable-card" 
                 onclick="window.location.href='myorder.php'">
                <div class="card-body text-center p-3">
                    <h6 class="mb-1">All Orders</h6>
                    <h2 class="mb-0"><?php echo $total_orders; ?></h2>
                </div>
            </div>
        </div>
        
        <?php 
        $statusColors = [
            'pending' => 'warning',
            'confirmed' => 'info',
            'processing' => 'primary',
            'shipped' => 'secondary',
            'delivered' => 'success',
            'cancelled' => 'danger'
        ];
        
        $statusIcons = [
            'pending' => 'clock',
            'confirmed' => 'check-circle',
            'processing' => 'cog',
            'shipped' => 'truck',
            'delivered' => 'check-double',
            'cancelled' => 'times-circle'
        ];
        
        foreach ($statuses as $status_value => $status_label): 
            $count = $order_counts[$status_value] ?? 0;
            $is_active = $status_filter == $status_value;
            $color = $statusColors[$status_value] ?? 'secondary';
            $icon = $statusIcons[$status_value] ?? 'circle';
        ?>
        <div class="col-6 col-md-3">
            <div class="card <?php echo $is_active ? "bg-$color text-white" : "bg-light"; ?> clickable-card" 
                 onclick="window.location.href='myorder.php?status=<?php echo $status_value; ?>'">
                <div class="card-body text-center p-3">
                    <i class="fas fa-<?php echo $icon; ?> fa-2x mb-2 <?php echo $is_active ? '' : 'text-' . $color; ?>"></i>
                    <h6 class="mb-1"><?php echo $status_label; ?></h6>
                    <h2 class="mb-0"><?php echo $count; ?></h2>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Orders Table -->
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Phone</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($order = $orders_result->fetch_assoc()): 
                            $status_color = $statusColors[$order['status']] ?? 'secondary';
                        ?>
                        <tr>
                            <td>
                                <strong><?php echo $order['order_number']; ?></strong>
                                <div class="small text-muted">
                                    <?php echo date('M d, Y', strtotime($order['created_at'])); ?>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($order['customer_name']); ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-1">
                                    <?php echo $order['customer_phone']; ?>
                                    <button class="btn btn-sm btn-outline-warning fraud-check-btn" 
                                            data-phone="<?php echo $order['customer_phone']; ?>"
                                            data-name="<?php echo htmlspecialchars($order['customer_name']); ?>">
                                        <i class="fas fa-shield-alt"></i>
                                    </button>
                                </div>
                            </td>
                            <td class="fw-bold">৳<?php echo number_format($order['total_amount'], 2); ?></td>
                            <td>
                                <span class="badge bg-<?php echo $status_color; ?>">
                                    <?php echo $statuses[$order['status']]; ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <a href="view_order.php?id=<?php echo $order['id']; ?>" 
                                       class="btn btn-outline-info" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    
                                    <a href="edit_order.php?id=<?php echo $order['id']; ?>" 
                                       class="btn btn-outline-warning" title="Edit Order">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    
                                    <button class="btn btn-outline-primary update-status-btn" 
                                            data-id="<?php echo $order['id']; ?>"
                                            title="Update Status">
                                        <i class="fas fa-exchange-alt"></i>
                                    </button>
                                    
                                    <a href="invoice.php?order_id=<?php echo $order['id']; ?>" 
                                       class="btn btn-outline-secondary" target="_blank" title="Print Invoice">
                                        <i class="fas fa-print"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                        
                        <?php if ($orders_result->num_rows == 0): ?>
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted">
                                <i class="fas fa-shopping-cart fa-3x mb-3"></i>
                                <h5>No orders found</h5>
                                <p><?php echo $status_filter == 'all' ? 'You have no orders assigned to you.' : 'No ' . $statuses[$status_filter] . ' orders found.'; ?></p>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<style>
.clickable-card {
    cursor: pointer;
    transition: all 0.3s ease;
    border: none;
    height: 100%;
}

.clickable-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}

/* Status Colors */
.bg-warning { background: linear-gradient(135deg, #ffc107, #ff9800) !important; }
.bg-primary { background: linear-gradient(135deg, #007bff, #0056b3) !important; }
.bg-info { background: linear-gradient(135deg, #17a2b8, #138496) !important; }
.bg-secondary { background: linear-gradient(135deg, #6c757d, #545b62) !important; }
.bg-success { background: linear-gradient(135deg, #28a745, #1e7e34) !important; }
.bg-danger { background: linear-gradient(135deg, #dc3545, #bd2130) !important; }

/* Text colors for inactive cards */
.text-warning { color: #ffc107 !important; }
.text-primary { color: #007bff !important; }
.text-info { color: #17a2b8 !important; }
.text-secondary { color: #6c757d !important; }
.text-success { color: #28a745 !important; }
.text-danger { color: #dc3545 !important; }

@media (max-width: 768px) {
    .btn-group-sm .btn {
        padding: 0.2rem 0.3rem;
        font-size: 0.75rem;
    }
    
    .table td, .table th {
        padding: 0.5rem;
        font-size: 0.9rem;
    }
    
    .clickable-card .fa-2x {
        font-size: 1.5rem;
    }
    
    .clickable-card h2 {
        font-size: 1.5rem;
    }
}
</style>

<script>
// Open status modal
document.addEventListener('click', function(e) {
    if (e.target.closest('.update-status-btn')) {
        const btn = e.target.closest('.update-status-btn');
        const orderId = btn.dataset.id;
        document.getElementById('modalOrderId').value = orderId;
        new bootstrap.Modal(document.getElementById('statusModal')).show();
    }
    
    // Fraud check button
    if (e.target.closest('.fraud-check-btn')) {
        const btn = e.target.closest('.fraud-check-btn');
        const phone = btn.dataset.phone;
        const name = btn.dataset.name;
        checkFraud(phone, name);
    }
});

// Fraud check function
function checkFraud(phone, name) {
    const modal = new bootstrap.Modal(document.getElementById('fraudModal'));
    const content = document.getElementById('fraudContent');
    
    content.innerHTML = `
        <div class="text-center py-4">
            <div class="spinner-border text-warning"></div>
            <p class="mt-2">Checking customer information...</p>
        </div>
    `;
    
    modal.show();
    
    // Fetch fraud data
    fetch(`https://egoluck.com/api/admin/customer/order/info?customer_phone=${phone}`)
        .then(response => response.json())
        .then(data => {
            // Get totals for display
            const totalOrders = <?php echo $total_orders; ?>;
            const totalDelivered = <?php echo $total_delivered; ?>;
            const totalCancelled = <?php echo $total_cancelled; ?>;
            const deliveredRate = totalOrders > 0 ? Math.round((totalDelivered / totalOrders) * 100) : 0;
            
            let html = `
                <div class="mb-4">
                    <h5>Customer Verification</h5>
                    <p><strong>Name:</strong> ${name}</p>
                    <p><strong>Phone:</strong> ${phone}</p>
                    <hr>
                </div>
                
                <!-- Overall Stats -->
                <div class="row mb-4">
                    <div class="col-md-4">
                        <div class="card text-center">
                            <div class="card-body">
                                <h6 class="text-muted">Total Orders</h6>
                                <h3>${totalOrders}</h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card text-center">
                            <div class="card-body">
                                <h6 class="text-muted">Delivered</h6>
                                <h3 class="text-success">${totalDelivered}</h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card text-center">
                            <div class="card-body">
                                <h6 class="text-muted">Cancelled</h6>
                                <h3 class="text-danger">${totalCancelled}</h3>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="progress mb-4" style="height: 20px;">
                    <div class="progress-bar bg-success" style="width: ${deliveredRate}%">
                        ${deliveredRate}% Delivered
                    </div>
                </div>
            `;
            
            // Steadfast data
            if (data.steadfast_response) {
                const sf = data.steadfast_response;
                const fraudCount = sf.total_fraud_reports?.length || 0;
                
                html += `
                    <div class="card mb-3">
                        <div class="card-header bg-primary text-white">
                            <h6 class="mb-0"><i class="fas fa-truck"></i> Steadfast Courier</h6>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-3 text-center">
                                    <h4>${sf.total_parcels || 0}</h4>
                                    <small>Total Parcels</small>
                                </div>
                                <div class="col-md-3 text-center">
                                    <h4 class="text-success">${sf.total_delivered || 0}</h4>
                                    <small>Delivered</small>
                                </div>
                                <div class="col-md-3 text-center">
                                    <h4 class="text-warning">${sf.total_cancelled || 0}</h4>
                                    <small>Cancelled</small>
                                </div>
                                <div class="col-md-3 text-center">
                                    <h4 class="${fraudCount > 0 ? 'text-danger' : 'text-success'}">${fraudCount}</h4>
                                    <small>Fraud Reports</small>
                                </div>
                            </div>
                            ${fraudCount > 0 ? `
                            <div class="alert alert-danger mt-3">
                                <i class="fas fa-exclamation-triangle"></i>
                                <strong>Warning:</strong> ${fraudCount} fraud report(s) found!
                            </div>
                            ` : ''}
                        </div>
                    </div>
                `;
            }
            
            // Pathao data
            if (data.pathao_response) {
                const pathao = data.pathao_response;
                
                html += `
                    <div class="card mb-3">
                        <div class="card-header bg-success text-white">
                            <h6 class="mb-0"><i class="fas fa-motorcycle"></i> Pathao Courier</h6>
                        </div>
                        <div class="card-body">
                            <p><strong>Status:</strong> 
                                <span class="badge ${pathao.type === 'success' ? 'bg-success' : 'bg-warning'}">
                                    ${pathao.type || 'N/A'}
                                </span>
                            </p>
                            <p><strong>Customer Rating:</strong> ${pathao.data?.customer_rating || 'N/A'}</p>
                            <p><strong>Addresses:</strong> ${pathao.data?.address_book?.length || 0}</p>
                        </div>
                    </div>
                `;
            }
            
            // Redx data
            if (data.redx_response) {
                const redx = data.redx_response;
                
                html += `
                    <div class="card mb-3">
                        <div class="card-header bg-danger text-white">
                            <h6 class="mb-0"><i class="fas fa-shipping-fast"></i> Redx Courier</h6>
                        </div>
                        <div class="card-body">
                            <p><strong>Total Parcels:</strong> ${redx.totalParcels || 0}</p>
                            <p><strong>Delivery Rate:</strong> ${redx.deliveryPercentage || 0}%</p>
                            <p><strong>Customer Segment:</strong> ${redx.customerSegment || 'N/A'}</p>
                        </div>
                    </div>
                `;
            }
            
            // Risk Assessment
            html += `
                <div class="card">
                    <div class="card-header bg-warning">
                        <h6 class="mb-0 text-white"><i class="fas fa-chart-line"></i> Risk Assessment</h6>
                    </div>
                    <div class="card-body">
                        <p><strong>Total Orders Checked:</strong> ${totalOrders}</p>
                        <p><strong>Success Rate:</strong> ${deliveredRate}% delivered</p>
                        <p><strong>Recommendation:</strong> ${getRecommendation(data)}</p>
                    </div>
                </div>
            `;
            
            content.innerHTML = html;
        })
        .catch(error => {
            content.innerHTML = `
                <div class="text-center text-danger py-4">
                    <i class="fas fa-exclamation-triangle fa-2x mb-3"></i>
                    <h5>Error</h5>
                    <p>Failed to load customer data</p>
                    <p class="small">${error.message}</p>
                </div>
            `;
        });
}

function getRecommendation(data) {
    const totalOrders = <?php echo $total_orders; ?>;
    const totalDelivered = <?php echo $total_delivered; ?>;
    const deliveredRate = totalOrders > 0 ? (totalDelivered / totalOrders) * 100 : 0;
    
    let recommendation = "Customer appears reliable.";
    let riskLevel = "LOW";
    
    // Check for fraud reports
    if (data.steadfast_response?.total_fraud_reports?.length > 0) {
        recommendation = "⚠️ High risk - Fraud reports found!";
        riskLevel = "HIGH";
    }
    // Check delivery rate
    else if (deliveredRate < 50 && totalOrders > 5) {
        recommendation = "⚠️ Medium risk - Low delivery rate.";
        riskLevel = "MEDIUM";
    }
    // Check if new customer
    else if (data.pathao_response?.data?.customer_rating === 'new_customer') {
        recommendation = "New customer - Standard verification needed.";
        riskLevel = "MEDIUM";
    }
    
    return `<span class="badge ${riskLevel === 'HIGH' ? 'bg-danger' : riskLevel === 'MEDIUM' ? 'bg-warning' : 'bg-success'}">${riskLevel}</span> ${recommendation}`;
}
</script>

<?php include '../includes/footer.php'; ?>