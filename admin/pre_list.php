<?php
require_once '../config/init.php';
requireLogin();

$page_title = "Pre Order Management";
$active_menu = "pre_orders";

// Filter parameters
$product_filter = isset($_GET['product']) ? intval($_GET['product']) : 0;
$size_filter = isset($_GET['size']) ? $_GET['size'] : '';
$color_filter = isset($_GET['color']) ? $_GET['color'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'pre_order';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Get products for filter
$products_query = "SELECT id, name, sku FROM products WHERE status = 'active' ORDER BY name";
$products_result = $db->conn->query($products_query);

// Get unique sizes and colors from pre-ordered items
$variants_query = "SELECT DISTINCT pv.size, pv.color 
                   FROM orders o
                   JOIN order_items oi ON o.id = oi.order_id
                   JOIN product_variants pv ON oi.variant_id = pv.id
                   WHERE o.status = 'pre_order'
                   AND (pv.size IS NOT NULL OR pv.color IS NOT NULL)
                   ORDER BY pv.size, pv.color";
$variants_result = $db->conn->query($variants_query);
$sizes = [];
$colors = [];
while ($variant = $variants_result->fetch_assoc()) {
    if ($variant['size']) $sizes[] = $variant['size'];
    if ($variant['color']) $colors[] = $variant['color'];
}
$sizes = array_unique($sizes);
$colors = array_unique($colors);

// Build query
$query = "SELECT 
            o.*,
            u.name as user_name,
            sa.area_name as shipping_area_name,
            sa.charge as shipping_charge,
            au.name as assigned_user_name,
            GROUP_CONCAT(CONCAT(p.name, ' (', 
              CASE WHEN pv.size IS NOT NULL THEN pv.size ELSE '' END,
              CASE WHEN pv.size IS NOT NULL AND pv.color IS NOT NULL THEN '/' ELSE '' END,
              CASE WHEN pv.color IS NOT NULL THEN pv.color ELSE '' END,
              ') x ', oi.quantity) SEPARATOR '; ') as items_description
          FROM orders o
          LEFT JOIN users u ON o.user_id = u.id
          LEFT JOIN shipping_areas sa ON o.shipping_area_id = sa.id
          LEFT JOIN users au ON o.assigned_to = au.id
          LEFT JOIN order_items oi ON o.id = oi.order_id
          LEFT JOIN product_variants pv ON oi.variant_id = pv.id
          LEFT JOIN products p ON pv.product_id = p.id
          WHERE 1=1";

// Default to pre_order status
$query .= " AND o.status = 'pre_order'";

$params = [];
$types = '';

// Add filters
if ($product_filter > 0) {
    $query .= " AND p.id = ?";
    $params[] = $product_filter;
    $types .= 'i';
}

if (!empty($size_filter)) {
    $query .= " AND pv.size = ?";
    $params[] = $size_filter;
    $types .= 's';
}

if (!empty($color_filter)) {
    $query .= " AND pv.color = ?";
    $params[] = $color_filter;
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

$query .= " GROUP BY o.id ORDER BY o.created_at DESC";

// Prepare and execute
$stmt = $db->conn->prepare($query);
if (!empty($params)) {
    $bind_params = array_merge([$types], $params);
    $refs = [];
    foreach ($bind_params as $key => $value) {
        $refs[$key] = &$bind_params[$key];
    }
    call_user_func_array([$stmt, 'bind_param'], $refs);
}
$stmt->execute();
$orders_result = $stmt->get_result();

// Get WhatsApp message template from settings
$whatsapp_msg = "Hello! Your pre-order is ready for confirmation. Please contact us to proceed.";
$settings_result = $db->conn->query("SELECT whatsapp_message FROM settings LIMIT 1");
if ($settings_result && $row = $settings_result->fetch_assoc()) {
    $whatsapp_msg = $row['whatsapp_message'] ?? $whatsapp_msg;
}

// Handle status update
if (isset($_POST['update_status'])) {
    $order_id = intval($_POST['order_id']);
    $new_status = $_POST['status'];
    $update_reason = $_POST['update_reason'] ?? '';
    
    // Get current order info
    $current_order = $db->conn->query("SELECT status FROM orders WHERE id = $order_id")->fetch_assoc();
    $old_status = $current_order['status'];
    
    $stmt = $db->conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
    $stmt->bind_param("si", $new_status, $order_id);
    
    if ($stmt->execute()) {
        // Add to order history
        $history_stmt = $db->conn->prepare("INSERT INTO order_history (order_id, old_status, new_status, changed_by, reason) VALUES (?, ?, ?, ?, ?)");
        $history_stmt->bind_param("issis", $order_id, $old_status, $new_status, $_SESSION['user_id'], $update_reason);
        $history_stmt->execute();
        
        $_SESSION['success_msg'] = "Pre-order status updated successfully!";
    } else {
        $_SESSION['error_msg'] = "Failed to update pre-order status!";
    }
    
    header("Location: pre_list.php");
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

<!-- Fraud Check Modal (Reuse from orders.php) -->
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
        <h2 class="card-title">📋 Pre Order Management</h2>
        <div class="btn-group">
            <a href="pre.php" class="btn btn-info">
                <i class="fas fa-chart-bar"></i> Analytics
            </a>
            <a href="create_order.php" class="btn btn-success">
                <i class="fas fa-plus"></i> New Pre Order
            </a>
        </div>
    </div>
    
    <div class="card-body">
        <!-- Filters -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <form method="GET" class="row g-2">
                            <div class="col-md-3">
                                <label class="form-label">Product</label>
                                <select name="product" class="form-select">
                                    <option value="0">All Products</option>
                                    <?php while ($product = $products_result->fetch_assoc()): ?>
                                        <option value="<?php echo $product['id']; ?>" 
                                            <?php echo $product_filter == $product['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($product['name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-2">
                                <label class="form-label">Size</label>
                                <select name="size" class="form-select">
                                    <option value="">All Sizes</option>
                                    <?php foreach ($sizes as $size): ?>
                                        <option value="<?php echo htmlspecialchars($size); ?>"
                                            <?php echo $size_filter == $size ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($size); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-2">
                                <label class="form-label">Color</label>
                                <select name="color" class="form-select">
                                    <option value="">All Colors</option>
                                    <?php foreach ($colors as $color): ?>
                                        <option value="<?php echo htmlspecialchars($color); ?>"
                                            <?php echo $color_filter == $color ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($color); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-3">
                                <label class="form-label">Search</label>
                                <input type="text" name="search" class="form-control" 
                                       placeholder="Order #, Customer, Phone" 
                                       value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            
                            <div class="col-md-2 d-flex align-items-end">
                                <div class="btn-group w-100">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-filter"></i> Filter
                                    </button>
                                    <button type="button" onclick="resetFilters()" class="btn btn-secondary">
                                        <i class="fas fa-redo"></i> Reset
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pre Orders Table -->
        <div class="table-responsive">
            <table class="table table-hover" id="preOrdersTable">
                <thead class="table-light">
                    <tr>
                        <th>Order #</th>
                        <th>Customer</th>
                        <th>Phone</th>
                        <th>Items</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($order = $orders_result->fetch_assoc()): ?>
                    <tr>
                        <td>
                            <strong><?php echo $order['order_number']; ?></strong><br>
                            <small class="text-muted">
                                ৳<?php echo number_format($order['total_amount'], 2); ?>
                            </small>
                        </td>
                        <td>
                            <strong><?php echo htmlspecialchars($order['customer_name']); ?></strong><br>
                            <small class="text-muted">
                                <?php echo substr($order['customer_address'], 0, 30); ?>...
                            </small>
                        </td>
                        <td>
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
                            <?php
$phone = '+88' . $order['customer_phone']; // শুধু +88 যোগ
$message = urlencode($whatsapp_msg);

$wa_url = "https://api.whatsapp.com/send/?phone=" . urlencode($phone) .
          "&text=" . $message .
          "&type=phone_number&app_absent=0";
?>

<a href="<?php echo $wa_url; ?>" 
   class="btn btn-success btn-sm mt-1"
   target="_blank"
   title="Send WhatsApp">
    <i class="fab fa-whatsapp"></i>
</a>

                                
                                <!-- Call Button -->
                                <a href="tel:<?php echo $order['customer_phone']; ?>" 
                                   class="btn btn-primary"
                                   title="Call Customer">
                                    <i class="fas fa-phone"></i>
                                </a>
                            </div>
                        </td>
                        <td>
                            <div class="small">
                                <?php 
                                $items = explode('; ', $order['items_description']);
                                foreach (array_slice($items, 0, 2) as $item) {
                                    echo '<span class="badge bg-light text-dark mb-1 d-block">' . $item . '</span>';
                                }
                                if (count($items) > 2) {
                                    echo '<span class="badge bg-secondary">+' . (count($items) - 2) . ' more</span>';
                                }
                                ?>
                            </div>
                        </td>
                        <td>
                            <?php echo date('d M Y', strtotime($order['created_at'])); ?><br>
                            <small class="text-muted">
                                <?php echo date('h:i A', strtotime($order['created_at'])); ?>
                            </small>
                        </td>
                        <td>
                            <div class="btn-group btn-group-sm">
                                <!-- View Button -->
                                <button type="button" class="btn btn-outline-info view-order" 
                                        data-order-id="<?php echo $order['id']; ?>"
                                        data-bs-toggle="modal" 
                                        data-bs-target="#orderDetailsModal"
                                        title="View Details">
                                    <i class="fas fa-eye"></i>
                                </button>
                                
                                <!-- Update Status Button -->
                                <button type="button" class="btn btn-outline-primary update-status-btn" 
                                        data-order-id="<?php echo $order['id']; ?>"
                                        data-current-status="<?php echo $order['status']; ?>"
                                        data-order-number="<?php echo $order['order_number']; ?>"
                                        data-bs-toggle="modal" 
                                        data-bs-target="#updateStatusModal"
                                        title="Update Status">
                                    <i class="fas fa-exchange-alt"></i>
                                </button>
                                
                                <!-- Invoice Button -->
                                <a href="invoice.php?order_id=<?php echo $order['id']; ?>" 
                                   class="btn btn-outline-secondary" 
                                   target="_blank"
                                   title="Print Invoice">
                                    <i class="fas fa-print"></i>
                                </a>
                                
                                <!-- Edit Button -->
                                <a href="edit_order.php?id=<?php echo $order['id']; ?>" 
                                   class="btn btn-outline-warning"
                                   title="Edit Order">
                                    <i class="fas fa-edit"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    
                    <?php if ($orders_result->num_rows == 0): ?>
                    <tr>
                        <td colspan="6" class="text-center py-4">
                            <div class="text-muted">
                                <i class="fas fa-clock fa-2x mb-3"></i><br>
                                No pre orders found
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Order Details Modal -->
<div class="modal fade" id="orderDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Pre Order Details</h5>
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
                <h5 class="modal-title">Update Pre Order Status</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Order: <strong id="statusOrderNumber"></strong></p>
                <form method="POST" id="updateStatusForm">
                    <input type="hidden" name="order_id" id="updateOrderId">
                    
                    <div class="mb-3">
                        <label class="form-label">Current Status</label>
                        <input type="text" class="form-control" id="currentStatus" value="Pre Order" readonly>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">New Status</label>
                        <select name="status" class="form-select" id="newStatus" required>
                            <option value="">Select Status</option>
                            <option value="pending">Pending</option>
                            <option value="confirmed">Confirmed</option>
                            <option value="cancelled">Cancelled</option>
                            <option value="hold">Hold</option>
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
.btn-xs {
    padding: 0.1rem 0.25rem;
    font-size: 0.75rem;
    line-height: 1.2;
    border-radius: 0.2rem;
}

.badge.bg-success { background-color: #25D366 !important; }
.badge.bg-primary { background-color: #007bff !important; }
.badge.bg-warning { background-color: #ffc107 !important; color: #000; }
.badge.bg-danger { background-color: #dc3545 !important; }
.badge.bg-secondary { background-color: #6c757d !important; }
.badge.bg-info { background-color: #17a2b8 !important; }

.fab.fa-whatsapp {
    font-size: 1.1em;
}

.table th {
    background-color: #f8f9fa;
    font-weight: 600;
}

.table td {
    vertical-align: middle;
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
                    '<div class="text-center text-danger p-4">Error loading order details</div>';
            });
    }
});

// Update status modal
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('update-status-btn') || e.target.closest('.update-status-btn')) {
        const button = e.target.classList.contains('update-status-btn') ? e.target : e.target.closest('.update-status-btn');
        const orderId = button.dataset.orderId;
        const orderNumber = button.dataset.orderNumber;
        
        document.getElementById('statusOrderNumber').textContent = orderNumber;
        document.getElementById('updateOrderId').value = orderId;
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
    
    // Make API request (using same API as orders.php)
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
    
    if (data.steadfast_response) {
        const sf = data.steadfast_response;
        const fraudCount = sf.total_fraud_reports ? sf.total_fraud_reports.length : 0;
        
        html += `
            <div class="card mb-3">
                <div class="card-body">
                    <h6>Steadfast Courier Data</h6>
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
    
    html += `
        <div class="alert ${fraudCount > 0 ? 'alert-danger' : 'alert-success'}">
            <h6>Risk Assessment:</h6>
            <p>${fraudCount > 0 ? 
                '⚠️ High risk customer. Consider additional verification.' : 
                '✅ Customer appears to be safe for delivery.'}
            </p>
        </div>
    `;
    
    modalContent.innerHTML = html;
}

function refreshFraudCheck() {
    if (currentFraudCheckPhone && currentFraudCheckName) {
        performFraudCheck(currentFraudCheckPhone, currentFraudCheckName);
    }
}

// Reset filters
function resetFilters() {
    window.location.href = 'pre_list.php';
}

// Confirm status update
document.getElementById('updateStatusForm')?.addEventListener('submit', function(e) {
    const newStatus = document.getElementById('newStatus').value;
    if (!newStatus) {
        e.preventDefault();
        alert('Please select a new status');
        return false;
    }
    
    if (newStatus === 'cancelled') {
        if (!confirm('Are you sure you want to cancel this pre-order?')) {
            e.preventDefault();
            return false;
        }
    }
    return true;
});
</script>

<?php include '../includes/footer.php'; ?>