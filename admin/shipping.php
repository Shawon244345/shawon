<?php
require_once '../config/init.php';
requireAdmin();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_shipping_area'])) {
        $area_name = trim($_POST['area_name']);
        $charge = floatval($_POST['charge']);
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        $stmt = $db->conn->prepare("INSERT INTO shipping_areas (area_name, charge, is_active) VALUES (?, ?, ?)");
        $stmt->bind_param("sdi", $area_name, $charge, $is_active);
        
        if ($stmt->execute()) {
            $success = "Shipping area added successfully!";
        } else {
            $error = "Failed to add shipping area. Please try again.";
        }
    }
    
    if (isset($_POST['update_shipping_area'])) {
        $area_id = intval($_POST['area_id']);
        $area_name = trim($_POST['area_name']);
        $charge = floatval($_POST['charge']);
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        $stmt = $db->conn->prepare("UPDATE shipping_areas SET area_name = ?, charge = ?, is_active = ? WHERE id = ?");
        $stmt->bind_param("sdii", $area_name, $charge, $is_active, $area_id);
        
        if ($stmt->execute()) {
            $success = "Shipping area updated successfully!";
        } else {
            $error = "Failed to update shipping area. Please try again.";
        }
    }
}

// Handle delete action
if (isset($_GET['delete_area'])) {
    $area_id = intval($_GET['delete_area']);
    
    // Check if area is used in any orders
    $check_result = $db->conn->query("SELECT COUNT(*) as order_count FROM orders WHERE shipping_area_id = $area_id");
    $check_data = $check_result->fetch_assoc();
    
    if ($check_data['order_count'] > 0) {
        $error = "Cannot delete shipping area. It is being used in existing orders.";
    } else {
        $db->conn->query("DELETE FROM shipping_areas WHERE id = $area_id");
        $success = "Shipping area deleted successfully!";
    }
}

// Handle toggle active status
if (isset($_GET['toggle_active'])) {
    $area_id = intval($_GET['toggle_active']);
    
    $result = $db->conn->query("SELECT is_active FROM shipping_areas WHERE id = $area_id");
    $area = $result->fetch_assoc();
    $new_status = $area['is_active'] ? 0 : 1;
    
    $db->conn->query("UPDATE shipping_areas SET is_active = $new_status WHERE id = $area_id");
    
    header('Location: shipping.php');
    exit();
}

// Get all shipping areas
$shipping_areas = $db->conn->query("SELECT * FROM shipping_areas ORDER BY area_name");

// Get shipping statistics
$total_areas = $db->conn->query("SELECT COUNT(*) as total FROM shipping_areas")->fetch_assoc()['total'];
$active_areas = $db->conn->query("SELECT COUNT(*) as total FROM shipping_areas WHERE is_active = TRUE")->fetch_assoc()['total'];
$areas_with_orders = $db->conn->query("SELECT COUNT(DISTINCT shipping_area_id) as total FROM orders")->fetch_assoc()['total'];
$total_shipping_revenue = $db->conn->query("SELECT SUM(sa.charge) as total FROM orders o JOIN shipping_areas sa ON o.shipping_area_id = sa.id WHERE o.status = 'delivered'")->fetch_assoc()['total'];

// Set page title
$page_title = "Shipping Management - Ego Luck";
?>

<?php include '../includes/header.php'; ?>

<!-- Stats Cards -->
<div class="row mb-4">
    <div class="col-xl-3 col-md-6">
        <div class="card stat-card border-left-primary">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <div class="text-label">Total Areas</div>
                        <div class="value"><?php echo $total_areas; ?></div>
                    </div>
                    <div class="icon text-primary">
                        <i class="fas fa-map-marker-alt"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card stat-card border-left-success">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <div class="text-label">Active Areas</div>
                        <div class="value"><?php echo $active_areas; ?></div>
                    </div>
                    <div class="icon text-success">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card stat-card border-left-info">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <div class="text-label">Areas with Orders</div>
                        <div class="value"><?php echo $areas_with_orders; ?></div>
                    </div>
                    <div class="icon text-info">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card stat-card border-left-warning">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <div class="text-label">Shipping Revenue</div>
                        <div class="value">৳<?php echo number_format($total_shipping_revenue ?: 0, 2); ?></div>
                    </div>
                    <div class="icon text-warning">
                        <i class="fas fa-dollar-sign"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Alerts -->
<?php if (isset($success)): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if (isset($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Shipping Areas Table -->
<div class="content-card">
    <div class="card-header">
        <h2 class="card-title">Shipping Areas & Charges</h2>
        <button class="btn-add" data-bs-toggle="modal" data-bs-target="#addShippingModal">
            <i class="fas fa-plus"></i> Add Area
        </button>
    </div>
    
    <div class="card-body">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Area Name</th>
                        <th>Shipping Charge</th>
                        <th>Status</th>
                        <th>Orders Using</th>
                        <th>Last Updated</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    if ($shipping_areas->num_rows > 0):
                        while ($area = $shipping_areas->fetch_assoc()):
                            // Count orders using this shipping area
                            $order_count_result = $db->conn->query("SELECT COUNT(*) as order_count FROM orders WHERE shipping_area_id = {$area['id']}");
                            $order_count = $order_count_result->fetch_assoc()['order_count'];
                    ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center">
                                    <div class="area-icon">
                                        <i class="fas fa-map-marker-alt"></i>
                                    </div>
                                    <div>
                                        <strong><?php echo htmlspecialchars($area['area_name']); ?></strong>
                                        <div class="text-muted small">ID: <?php echo $area['id']; ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="shipping-charge">
                                    <span class="charge-amount">৳<?php echo number_format($area['charge'], 2); ?></span>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge <?php echo $area['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                    <i class="fas fa-<?php echo $area['is_active'] ? 'check' : 'times'; ?> me-1"></i>
                                    <?php echo $area['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                            </td>
                            <td>
                                <div class="order-count">
                                    <span class="count-badge"><?php echo $order_count; ?></span>
                                    <small class="text-muted">orders</small>
                                </div>
                            </td>
                            <td>
                                <small class="text-muted">
                                    <?php 
                                    if ($area['updated_at'] && $area['updated_at'] != '0000-00-00 00:00:00') {
                                        echo date('M j, Y', strtotime($area['updated_at']));
                                    } else {
                                        echo date('M j, Y', strtotime($area['created_at']));
                                    }
                                    ?>
                                </small>
                            </td>
                            <td>
                                <div class="action-btns">
                                    <button class="action-btn btn-edit" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#editShippingModal<?php echo $area['id']; ?>">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    
                                    <a href="shipping.php?toggle_active=<?php echo $area['id']; ?>" 
                                       class="action-btn <?php echo $area['is_active'] ? 'btn-warning' : 'btn-success'; ?>">
                                        <i class="fas fa-<?php echo $area['is_active'] ? 'times' : 'check'; ?>"></i>
                                        <?php echo $area['is_active'] ? 'Deactivate' : 'Activate'; ?>
                                    </a>
                                    
                                    <a href="shipping.php?delete_area=<?php echo $area['id']; ?>" 
                                       class="action-btn btn-delete"
                                       onclick="return confirm('Are you sure you want to delete <?php echo htmlspecialchars($area['area_name']); ?>?')">
                                        <i class="fas fa-trash"></i> Delete
                                    </a>
                                </div>
                            </td>
                        </tr>

                        <!-- Edit Shipping Area Modal -->
                        <div class="modal fade" id="editShippingModal<?php echo $area['id']; ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Edit Shipping Area</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <form method="POST">
                                        <div class="modal-body">
                                            <input type="hidden" name="area_id" value="<?php echo $area['id']; ?>">
                                            
                                            <div class="mb-3">
                                                <label class="form-label">Area Name</label>
                                                <input type="text" class="form-control" name="area_name" 
                                                       value="<?php echo htmlspecialchars($area['area_name']); ?>" required>
                                                <small class="text-muted">Enter the name of the city or region</small>
                                            </div>
                                            
                                            <div class="mb-3">
                                                <label class="form-label">Shipping Charge</label>
                                                <div class="input-group">
                                                    <span class="input-group-text">৳</span>
                                                    <input type="number" step="0.01" class="form-control" name="charge" 
                                                           value="<?php echo $area['charge']; ?>" required min="0">
                                                </div>
                                                <small class="text-muted">Enter the shipping charge for this area</small>
                                            </div>
                                            
                                            <div class="mb-3">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" name="is_active" 
                                                           id="is_active_<?php echo $area['id']; ?>" 
                                                           <?php echo $area['is_active'] ? 'checked' : ''; ?>>
                                                    <label class="form-check-label" for="is_active_<?php echo $area['id']; ?>">
                                                        Active Area
                                                    </label>
                                                </div>
                                                <small class="text-muted">If inactive, this area won't be available for new orders</small>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" name="update_shipping_area" class="btn btn-primary">Update Area</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php
                        endwhile;
                    else:
                    ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-5">
                                <div class="empty-state">
                                    <i class="fas fa-truck fa-3x mb-3"></i>
                                    <h5>No Shipping Areas Found</h5>
                                    <p class="text-muted">Add your first shipping area to get started</p>
                                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addShippingModal">
                                        <i class="fas fa-plus me-2"></i>Add First Area
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Guidelines Card -->
<div class="content-card mt-4">
    <div class="card-header">
        <h2 class="card-title">
            <i class="fas fa-info-circle me-2"></i>Shipping Management Guidelines
        </h2>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6">
                <div class="guideline-section">
                    <h6 class="guideline-title">
                        <i class="fas fa-check-circle text-success me-2"></i>Best Practices
                    </h6>
                    <ul class="guideline-list">
                        <li>Use clear, recognizable area names</li>
                        <li>Set reasonable shipping charges based on distance</li>
                        <li>Keep popular areas active at all times</li>
                        <li>Review and update charges regularly</li>
                        <li>Group nearby areas with similar charges</li>
                    </ul>
                </div>
            </div>
            <div class="col-md-6">
                <div class="guideline-section">
                    <h6 class="guideline-title">
                        <i class="fas fa-exclamation-triangle text-warning me-2"></i>Important Notes
                    </h6>
                    <ul class="guideline-list">
                        <li>Cannot delete areas with existing orders</li>
                        <li>Inactive areas won't show in order forms</li>
                        <li>Changes affect new orders only</li>
                        <li>Update charges during off-peak hours</li>
                        <li>Backup your shipping data regularly</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add Shipping Area Modal -->
<div class="modal fade" id="addShippingModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Shipping Area</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Area Name</label>
                        <input type="text" class="form-control" name="area_name" 
                               placeholder="e.g., Dhaka, Chittagong, Sylhet" required>
                        <small class="text-muted">Enter the name of the city or region</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Shipping Charge</label>
                        <div class="input-group">
                            <span class="input-group-text">৳</span>
                            <input type="number" step="0.01" class="form-control" name="charge" 
                                   placeholder="0.00" required min="0">
                        </div>
                        <small class="text-muted">Enter the shipping charge for this area</small>
                    </div>
                    
                    <div class="mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_active" id="is_active_new" checked>
                            <label class="form-check-label" for="is_active_new">
                                Active Area
                            </label>
                        </div>
                        <small class="text-muted">If inactive, this area won't be available for new orders</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_shipping_area" class="btn btn-primary">Add Shipping Area</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* Additional Styles for Shipping Management */
.stat-card {
    background: var(--card-bg);
    border-radius: 12px;
    padding: 1.5rem;
    box-shadow: var(--shadow);
    transition: transform 0.3s ease;
    border-left: 4px solid;
    margin-bottom: 1.5rem;
}

.stat-card:hover {
    transform: translateY(-5px);
}

.stat-card .text-label {
    font-size: 0.875rem;
    color: var(--text-secondary);
    font-weight: 500;
    margin-bottom: 0.25rem;
}

.stat-card .value {
    font-size: 1.75rem;
    font-weight: 700;
    margin-bottom: 0.25rem;
}

.stat-card .icon {
    font-size: 1.5rem;
    opacity: 0.8;
}

.border-left-primary { border-left-color: var(--primary) !important; }
.border-left-success { border-left-color: var(--success) !important; }
.border-left-info { border-left-color: var(--info) !important; }
.border-left-warning { border-left-color: var(--warning) !important; }

.area-icon {
    width: 40px;
    height: 40px;
    background: var(--gradient-primary);
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    margin-right: 1rem;
}

.shipping-charge {
    font-weight: 600;
}

.charge-amount {
    font-size: 1.1rem;
    color: var(--success);
    font-weight: 700;
}

.status-badge {
    padding: 0.5rem 1rem;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 500;
    text-transform: capitalize;
    display: inline-flex;
    align-items: center;
}

.status-active { 
    background: rgba(16, 185, 129, 0.1); 
    color: var(--success); 
}

.status-inactive { 
    background: rgba(100, 116, 139, 0.1); 
    color: var(--secondary); 
}

.order-count {
    text-align: center;
}

.count-badge {
    display: block;
    font-size: 1.25rem;
    font-weight: 700;
    color: var(--primary);
}

.action-btn {
    padding: 0.5rem 1rem;
    border: none;
    border-radius: 6px;
    font-size: 0.875rem;
    font-weight: 500;
    transition: all 0.3s ease;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    cursor: pointer;
}

.btn-edit {
    background: rgba(59, 130, 246, 0.1);
    color: var(--info);
}

.btn-edit:hover {
    background: var(--info);
    color: white;
}

.btn-warning {
    background: rgba(245, 158, 11, 0.1);
    color: var(--warning);
}

.btn-warning:hover {
    background: var(--warning);
    color: white;
}

.btn-success {
    background: rgba(16, 185, 129, 0.1);
    color: var(--success);
}

.btn-success:hover {
    background: var(--success);
    color: white;
}

.btn-delete {
    background: rgba(239, 68, 68, 0.1);
    color: var(--danger);
}

.btn-delete:hover {
    background: var(--danger);
    color: white;
}

.btn-add {
    background: var(--primary);
    color: white;
    padding: 0.75rem 1.5rem;
    border-radius: 8px;
    font-weight: 500;
    transition: all 0.3s ease;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    border: none;
}

.btn-add:hover {
    background: var(--primary-dark);
    transform: translateY(-2px);
    color: white;
}

.action-btns {
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.empty-state {
    padding: 2rem;
    text-align: center;
}

.empty-state i {
    color: var(--text-secondary);
    margin-bottom: 1rem;
}

.guideline-section {
    margin-bottom: 1.5rem;
}

.guideline-title {
    font-weight: 600;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
}

.guideline-list {
    list-style: none;
    padding: 0;
    margin: 0;
}

.guideline-list li {
    padding: 0.5rem 0;
    border-bottom: 1px solid var(--border);
    display: flex;
    align-items: center;
}

.guideline-list li:before {
    content: "•";
    color: var(--primary);
    font-weight: bold;
    margin-right: 0.5rem;
}

.guideline-list li:last-child {
    border-bottom: none;
}

.table th {
    background: var(--light);
    border-bottom: 2px solid var(--border);
    padding: 1rem 0.75rem;
    font-weight: 600;
    color: var(--text-secondary);
    white-space: nowrap;
}

.table td {
    padding: 1rem 0.75rem;
    vertical-align: middle;
    border-bottom: 1px solid var(--border);
}

@media (max-width: 768px) {
    .action-btns {
        flex-direction: column;
    }
    
    .action-btn {
        width: 100%;
        justify-content: center;
    }
    
    .stat-card {
        margin-bottom: 1rem;
    }
    
    .area-icon {
        margin-right: 0.5rem;
    }
    
    .guideline-section {
        margin-bottom: 2rem;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Auto-focus on first input in modals
    const modals = document.querySelectorAll('.modal');
    modals.forEach(modal => {
        modal.addEventListener('shown.bs.modal', function() {
            const input = this.querySelector('input[type="text"]');
            if (input) input.focus();
        });
    });
    
    // Confirm before deactivating areas with orders
    const toggleButtons = document.querySelectorAll('a[href*="toggle_active"]');
    toggleButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            const row = this.closest('tr');
            const orderCount = row.querySelector('.order-count .count-badge');
            
            if (orderCount && parseInt(orderCount.textContent) > 0) {
                const isActive = row.querySelector('.status-active');
                if (isActive) {
                    if (!confirm('This area has existing orders. Are you sure you want to deactivate it?')) {
                        e.preventDefault();
                    }
                }
            }
        });
    });
    
    // Auto-close alerts after 5 seconds
    setTimeout(function() {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);
});
</script>

<?php include '../includes/footer.php'; ?>