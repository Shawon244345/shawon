<?php
require_once '../config/init.php';
requireLogin();

$page_title = "My Orders";
$active_menu = "myorders";

// Get current user ID
$user_id = $_SESSION['user_id'];

// Status options - FIXED: No duplicate keys
$statuses = [
    'pending' => 'Pending',
    'confirmed' => 'Confirmed',
    'confirmed' => 'confirmed',
    'shipped' => 'Shipped',
        'hold' => 'hold',

    'delivered' => 'Delivered',
    'cancelled' => 'Cancelled'
];

// Filter parameters
$status_filter = $_GET['status'] ?? 'all';
$search = $_GET['search'] ?? '';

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

if (!empty($search)) {
    $query .= " AND (o.order_number LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ?)";
    $search_term = "%{$search}%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= 'sss';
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
while ($row = $count_result->fetch_assoc()) {
    $order_counts[$row['status']] = $row['count'];
    $total_orders += $row['count'];
}
?>

<?php include '../includes/header.php'; ?>

<!-- Success/Error Messages Container -->
<div id="messageContainer"></div>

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
                <button type="button" class="btn btn-warning" onclick="refreshFraudCheck()">
                    <i class="fas fa-sync-alt"></i> Refresh
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Update Status Modal -->
<div class="modal fade" id="statusModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Update Order Status</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="statusForm">
                    <input type="hidden" name="order_id" id="modalOrderId">
                    <div class="mb-3">
                        <label class="form-label">Select New Status</label>
                        <select name="status" class="form-select" required>
                            <option value="">-- Select Status --</option>
                            <?php foreach ($statuses as $value => $label): ?>
                                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reason (Optional)</label>
                        <textarea name="reason" class="form-control" rows="2" placeholder="Reason for status change..."></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="updateStatus()">Update Status</button>
            </div>
        </div>
    </div>
</div>

<!-- Order Details Modal -->
<div class="modal fade" id="orderDetailsModal" tabindex="-1">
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

<!-- Send to Courier Modal -->
<div class="modal fade" id="courierModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary">
                <h5 class="modal-title text-white">Send to Courier</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="courierOrderId">
                <p>Send this order to Packzy Courier?</p>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> Order status will be updated to <strong>Shipped</strong>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="sendToCourier()">Send to Courier</button>
            </div>
        </div>
    </div>
</div>

<div class="container-fluid py-3">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2>My Orders</h2>
            <p class="text-muted mb-0">Orders assigned to you: <?php echo $total_orders; ?> total</p>
        </div>
    </div>

    <!-- Status Filters -->
    <div class="row g-2 mb-4">
        <div class="col-6 col-md-3">
            <div class="card <?php echo $status_filter == 'all' ? 'bg-primary text-white' : 'bg-light'; ?> clickable-card" 
                 onclick="filterOrders('all')">
                <div class="card-body text-center p-2">
                    <h6 class="mb-1">All</h6>
                    <h4 class="mb-0"><?php echo $total_orders; ?></h4>
                </div>
            </div>
        </div>
        
        <?php 
        // FIXED: Correct status colors
        $statusColors = [
            'pending' => 'warning',
            'confirmed' => 'primary',
            'confirmed' => 'info',
            'shipped' => 'secondary',
            'hold' => 'secondary',
            'delivered' => 'success',
            'cancelled' => 'danger'
        ];
        
        foreach ($statuses as $status_value => $status_label): 
            $count = $order_counts[$status_value] ?? 0;
            $is_active = $status_filter == $status_value;
            $color = $is_active ? $statusColors[$status_value] : 'light';
            $text_color = $is_active ? 'text-white' : '';
        ?>
        <div class="col-6 col-md-3">
            <div class="card bg-<?php echo $color; ?> <?php echo $text_color; ?> clickable-card" 
                 onclick="filterOrders('<?php echo $status_value; ?>')">
                <div class="card-body text-center p-2">
                    <h6 class="mb-1"><?php echo $status_label; ?></h6>
                    <h4 class="mb-0"><?php echo $count; ?></h4>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Search -->
    <div class="card mb-4">
        <div class="card-body">
            <form id="searchForm" class="row g-2">
                <div class="col-md-4">
                    <input type="text" name="search" class="form-control" placeholder="Search orders..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Search</button>
                </div>
                <div class="col-md-2">
                    <button type="button" class="btn btn-secondary w-100" onclick="resetSearch()">Reset</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Orders Table -->
    <div id="ordersTableContainer">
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
                            <tr id="orderRow-<?php echo $order['id']; ?>">
                                <td>
                                    <strong><?php echo $order['order_number']; ?></strong>
                                    <div class="small text-muted">
                                        <?php echo date('M d', strtotime($order['created_at'])); ?>
                                    </div>
                                    <?php if ($order['consignment_id']): ?>
                                        <div class="small text-success">
                                            <i class="fas fa-truck"></i> <?php echo substr($order['consignment_id'], 0, 10); ?>...
                                        </div>
                                    <?php endif; ?>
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
                                    <span class="badge bg-<?php echo $status_color; ?>" id="statusBadge-<?php echo $order['id']; ?>">
                                        <?php echo $statuses[$order['status']]; ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <button class="btn btn-outline-info view-order-btn" 
                                                data-id="<?php echo $order['id']; ?>"
                                                title="View Details">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        
                                        <a href="edit_order.php?id=<?php echo $order['id']; ?>" 
                                           class="btn btn-outline-warning" title="Edit Order">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        
                                        <button class="btn btn-outline-primary update-status-btn" 
                                                data-id="<?php echo $order['id']; ?>"
                                                title="Update Status">
                                            <i class="fas fa-exchange-alt"></i>
                                        </button>
                                        
                                        <?php if (empty($order['consignment_id'])): ?>
                                            <button class="btn btn-outline-success send-courier-btn" 
                                                    data-id="<?php echo $order['id']; ?>"
                                                    title="Send to Courier">
                                                <i class="fas fa-truck"></i>
                                            </button>
                                        <?php else: ?>
                                            <span class="btn btn-success disabled" title="Already dispatched">
                                                <i class="fas fa-check"></i>
                                            </span>
                                        <?php endif; ?>
                                        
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
                                <td colspan="6" class="text-center py-4 text-muted">
                                    <i class="fas fa-shopping-cart fa-2x mb-2"></i>
                                    <p>No orders found</p>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.clickable-card {
    cursor: pointer;
    transition: all 0.2s;
    border: none;
}

.clickable-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}

.bg-primary { background: linear-gradient(135deg, #0d6efd, #0a58ca) !important; }
.bg-warning { background: linear-gradient(135deg, #ffc107, #e0a800) !important; }
.bg-info { background: linear-gradient(135deg, #0dcaf0, #0ba6c7) !important; }
.bg-success { background: linear-gradient(135deg, #198754, #157347) !important; }
.bg-danger { background: linear-gradient(135deg, #dc3545, #b02a37) !important; }
.bg-secondary { background: linear-gradient(135deg, #6c757d, #545b62) !important; }

@media (max-width: 768px) {
    .btn-group-sm .btn {
        padding: 0.2rem 0.3rem;
        font-size: 0.75rem;
    }
    
    .table td, .table th {
        padding: 0.5rem;
        font-size: 0.9rem;
    }
    
    .card-body.p-2 {
        padding: 0.5rem !important;
    }
}

#messageContainer {
    position: fixed;
    top: 80px;
    right: 20px;
    z-index: 9999;
    max-width: 400px;
}
</style>

<script>
// Show message function
function showMessage(type, message) {
    const container = document.getElementById('messageContainer');
    const alertId = 'alert-' + Date.now();
    
    const alert = document.createElement('div');
    alert.className = `alert alert-${type} alert-dismissible fade show`;
    alert.role = 'alert';
    alert.id = alertId;
    alert.innerHTML = `
        ${message}
        <button type="button" class="btn-close" onclick="document.getElementById('${alertId}').remove()"></button>
    `;
    
    container.appendChild(alert);
    
    // Auto remove after 5 seconds
    setTimeout(() => {
        if (document.getElementById(alertId)) {
            document.getElementById(alertId).remove();
        }
    }, 5000);
}

// Filter orders by status - FIXED: Use correct filename
const filterOrders = status => location.href = `myorders.php?status=${status}`;


// Search form submit
document.getElementById('searchForm').addEventListener('submit', e => {
    e.preventDefault();
    const search = e.target.search.value;
    location.href = `myorders.php?search=${encodeURIComponent(search)}`;
});

const resetSearch = () => location.href = 'myorders.php';


// View order details
document.addEventListener('click', function(e) {
    if (e.target.closest('.view-order-btn')) {
        const btn = e.target.closest('.view-order-btn');
        const orderId = btn.dataset.id;
        
        const modal = new bootstrap.Modal(document.getElementById('orderDetailsModal'));
        const content = document.getElementById('orderDetailsContent');
        
        content.innerHTML = `
            <div class="text-center py-4">
                <div class="spinner-border text-primary"></div>
                <p class="mt-2">Loading order details...</p>
            </div>
        `;
        
        modal.show();
        
        // Fetch order details
        fetch(`get_order_details.php?order_id=${orderId}`)
            .then(response => response.text())
            .then(html => {
                content.innerHTML = html;
            })
            .catch(error => {
                content.innerHTML = `
                    <div class="text-center text-danger py-4">
                        <i class="fas fa-exclamation-triangle fa-2x mb-3"></i>
                        <p>Error loading order details</p>
                    </div>
                `;
            });
    }
});

// Open status modal
document.addEventListener('click', function(e) {
    if (e.target.closest('.update-status-btn')) {
        const btn = e.target.closest('.update-status-btn');
        const orderId = btn.dataset.id;
        document.getElementById('modalOrderId').value = orderId;
        new bootstrap.Modal(document.getElementById('statusModal')).show();
    }
});

// Update status via AJAX
function updateStatus() {
    const orderId = document.getElementById('modalOrderId').value;
    const status = document.querySelector('select[name="status"]').value;
    const reason = document.querySelector('textarea[name="reason"]').value;
    
    if (!status) {
        showMessage('warning', 'Please select a status');
        return;
    }
    
    // Show loading
    const updateBtn = document.querySelector('#statusModal .btn-primary');
    const originalText = updateBtn.innerHTML;
    updateBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Updating...';
    updateBtn.disabled = true;
    
    // Send AJAX request
    fetch('update_order_status.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `order_id=${orderId}&status=${status}&reason=${encodeURIComponent(reason)}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Update status badge - FIXED: Correct status mapping
            const statusBadge = document.getElementById(`statusBadge-${orderId}`);
            if (statusBadge) {
                const statusColors = {
                    'pending': 'warning',
                    'confirmed': 'primary',
                    'confirmed': 'info',
                    'shipped': 'secondary',
                    'hold': 'secondary',
                    'delivered': 'success',
                    'cancelled': 'danger'
                };
                const statusLabels = {
                    'pending': 'Pending',
                    'confirmed': 'Confirmed',
                    'confirmed': 'confirmed',
                    'shipped': 'Shipped',
                    'hold': 'hold',
                    'delivered': 'Delivered',
                    'cancelled': 'Cancelled'
                };
                
                statusBadge.className = `badge bg-${statusColors[status] || 'secondary'}`;
                statusBadge.textContent = statusLabels[status] || status;
            }
            
            showMessage('success', data.message);
            bootstrap.Modal.getInstance(document.getElementById('statusModal')).hide();
        } else {
            showMessage('danger', data.message || 'Failed to update status');
        }
    })
    .catch(error => {
        showMessage('danger', 'Network error. Please try again.');
    })
    .finally(() => {
        updateBtn.innerHTML = originalText;
        updateBtn.disabled = false;
    });
}

// Open courier modal
document.addEventListener('click', function(e) {
    if (e.target.closest('.send-courier-btn')) {
        const btn = e.target.closest('.send-courier-btn');
        const orderId = btn.dataset.id;
        document.getElementById('courierOrderId').value = orderId;
        new bootstrap.Modal(document.getElementById('courierModal')).show();
    }
});

// Send to courier via AJAX
function sendToCourier() {
    const orderId = document.getElementById('courierOrderId').value;
    
    // Show loading
    const sendBtn = document.querySelector('#courierModal .btn-primary');
    const originalText = sendBtn.innerHTML;
    sendBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
    sendBtn.disabled = true;
    
    // Send AJAX request
    fetch('send_to_courier.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `order_id=${orderId}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Update row
            const row = document.getElementById(`orderRow-${orderId}`);
            if (row) {
                // Update status badge to shipped
                const statusBadge = document.getElementById(`statusBadge-${orderId}`);
                if (statusBadge) {
                    statusBadge.className = 'badge bg-secondary';
                    statusBadge.textContent = 'Shipped';
                }
                
                // Replace send button with check icon
                const sendBtn = row.querySelector('.send-courier-btn');
                if (sendBtn) {
                    sendBtn.outerHTML = '<span class="btn btn-success disabled" title="Already dispatched"><i class="fas fa-check"></i></span>';
                }
                
                // Add consignment info
                const orderNumberCell = row.querySelector('td:first-child');
                if (orderNumberCell && data.consignment_id) {
                    const consignmentDiv = document.createElement('div');
                    consignmentDiv.className = 'small text-success';
                    consignmentDiv.innerHTML = `<i class="fas fa-truck"></i> ${data.consignment_id.substring(0, 10)}...`;
                    orderNumberCell.appendChild(consignmentDiv);
                }
            }
            
            // Show success modal
            const successModal = new bootstrap.Modal(document.createElement('div'));
            successModal._element.innerHTML = `
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header bg-success text-white">
                            <h5 class="modal-title">✅ Success!</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body text-center">
                            <i class="fas fa-check-circle fa-4x text-success mb-3"></i>
                            <h4>Order Sent to Courier</h4>
                            <div class="alert alert-success mt-3">
                                <strong>Consignment ID:</strong> ${data.consignment_id || 'N/A'}<br>
                                <strong>Tracking Code:</strong> ${data.tracking_code || 'N/A'}
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-success" data-bs-dismiss="modal">OK</button>
                        </div>
                    </div>
                </div>
            `;
            document.body.appendChild(successModal._element);
            successModal.show();
            
            // Close courier modal
            bootstrap.Modal.getInstance(document.getElementById('courierModal')).hide();
            
            showMessage('success', 'Order successfully sent to courier!');
        } else {
            showMessage('danger', data.message || 'Failed to send to courier');
        }
    })
    .catch(error => {
        showMessage('danger', 'Network error. Please try again.');
    })
    .finally(() => {
        sendBtn.innerHTML = originalText;
        sendBtn.disabled = false;
    });
}

// Fraud check
let currentPhone = '';
let currentName = '';

document.addEventListener('click', function(e) {
    if (e.target.closest('.fraud-check-btn')) {
        const btn = e.target.closest('.fraud-check-btn');
        currentPhone = btn.dataset.phone;
        currentName = btn.dataset.name;
        checkFraud(currentPhone, currentName);
    }
});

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
            let html = `
                <h5>Customer: ${name}</h5>
                <p><strong>Phone:</strong> ${phone}</p>
                <hr>
                
                <div class="row">
            `;
            
            if (data.steadfast_response) {
                const sf = data.steadfast_response;
                const total = parseInt(sf.total_parcels) || 0;
                const delivered = parseInt(sf.total_delivered) || 0;
                const cancelled = parseInt(sf.total_cancelled) || 0;
                const fraudReports = sf.total_fraud_reports ? sf.total_fraud_reports.length : 0;
                
                html += `
                    <div class="col-md-6 mb-3">
                        <div class="card">
                            <div class="card-body">
                                <h6><i class="fas fa-truck text-primary"></i> Steadfast</h6>
                                <div class="row text-center">
                                    <div class="col-4">
                                        <h4 class="text-primary">${total}</h4>
                                        <small>Total Orders</small>
                                    </div>
                                    <div class="col-4">
                                        <h4 class="text-success">${delivered}</h4>
                                        <small>Delivered</small>
                                    </div>
                                    <div class="col-4">
                                        <h4 class="text-danger">${cancelled}</h4>
                                        <small>Cancelled</small>
                                    </div>
                                </div>
                                <div class="mt-2 text-center">
                                    <span class="badge ${fraudReports > 0 ? 'bg-danger' : 'bg-success'}">
                                        Fraud Reports: ${fraudReports}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            }
            
            if (data.pathao_response) {
                const pathao = data.pathao_response;
                const rating = pathao.data?.customer_rating || 'Unknown';
                const ratingColor = rating === 'new_customer' ? 'warning' : 'success';
                
                html += `
                    <div class="col-md-6 mb-3">
                        <div class="card">
                            <div class="card-body">
                                <h6><i class="fas fa-motorcycle text-success"></i> Pathao</h6>
                                <p><strong>Status:</strong> <span class="badge bg-${pathao.type === 'success' ? 'success' : 'warning'}">${pathao.type || 'N/A'}</span></p>
                                <p><strong>Customer Rating:</strong> <span class="badge bg-${ratingColor}">${rating.replace('_', ' ').toUpperCase()}</span></p>
                            </div>
                        </div>
                    </div>
                `;
            }
            
            if (data.redx_response) {
                const redx = data.redx_response;
                html += `
                    <div class="col-md-6 mb-3">
                        <div class="card">
                            <div class="card-body">
                                <h6><i class="fas fa-shipping-fast text-danger"></i> Redx</h6>
                                <p><strong>Total Orders:</strong> ${redx.totalParcels || 0}</p>
                                <p><strong>Customer Segment:</strong> ${redx.customerSegment || 'Unknown'}</p>
                            </div>
                        </div>
                    </div>
                `;
            }
            
            html += `</div>`;
            
            // Risk assessment
            let riskLevel = 'LOW';
            let riskColor = 'success';
            let recommendation = 'Customer appears safe.';
            
            if (data.steadfast_response?.total_fraud_reports?.length > 0) {
                riskLevel = 'HIGH';
                riskColor = 'danger';
                recommendation = '⚠️ High risk - Fraud reports found.';
            } else if (data.steadfast_response?.total_cancelled > (data.steadfast_response?.total_delivered || 0)) {
                riskLevel = 'MEDIUM';
                riskColor = 'warning';
                recommendation = '⚠️ Medium risk - High cancellation rate.';
            }
            
            html += `
                <div class="card mt-3 border-${riskColor}">
                    <div class="card-body">
                        <h6>Risk Assessment</h6>
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="text-${riskColor}">${riskLevel} RISK</h4>
                                <p class="mb-0">${recommendation}</p>
                            </div>
                            <span class="badge bg-${riskColor}">${riskLevel}</span>
                        </div>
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
                    <p class="small text-muted">${error.message}</p>
                </div>
            `;
        });
}

function refreshFraudCheck() {
    if (currentPhone && currentName) {
        checkFraud(currentPhone, currentName);
    }
}
</script>

<?php include '../includes/footer.php'; ?>