<?php
require_once '../config/init.php';
requireLogin();

$page_title = "Order Details";
$active_menu = "orders";

// Get order ID from URL
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: orders.php");
    exit();
}

$order_id = intval($_GET['id']);

// Fetch order details
$order_query = "SELECT 
                  o.*,
                  u.name as user_name,
                  u.email as user_email,
                  u.phone as user_phone,
                  sa.area_name as shipping_area_name,
                  sa.charge as shipping_charge,
                  au.name as assigned_user_name,
                  au.phone as assigned_user_phone
                FROM orders o
                LEFT JOIN users u ON o.user_id = u.id
                LEFT JOIN shipping_areas sa ON o.shipping_area_id = sa.id
                LEFT JOIN users au ON o.assigned_to = au.id
                WHERE o.id = ?";

$stmt = $db->conn->prepare($order_query);
$stmt->bind_param("i", $order_id);
$stmt->execute();
$order_result = $stmt->get_result();

if ($order_result->num_rows === 0) {
    $_SESSION['error_msg'] = "Order not found!";
    header("Location: orders.php");
    exit();
}

$order = $order_result->fetch_assoc();

// Fetch order items
$items_query = "SELECT 
                  oi.*,
                  p.name as product_name,
                  p.image_path as product_image,
                  p.sku as product_sku,
                  pv.size,
                  pv.color,
                  p.price as variant_price,
                  pv.stock as variant_stock
                FROM order_items oi
                LEFT JOIN products p ON oi.product_id = p.id
                LEFT JOIN product_variants pv ON oi.variant_id = pv.id
                WHERE oi.order_id = ?";
                
$items_stmt = $db->conn->prepare($items_query);
$items_stmt->bind_param("i", $order_id);
$items_stmt->execute();
$items_result = $items_stmt->get_result();

// Fetch order history
$history_query = "SELECT 
                    oh.*,
                    u.name as changed_by_name
                  FROM order_history oh
                  LEFT JOIN users u ON oh.changed_by = u.id
                  WHERE oh.order_id = ?
                  ORDER BY oh.changed_at DESC";
                  
$history_stmt = $db->conn->prepare($history_query);
$history_stmt->bind_param("i", $order_id);
$history_stmt->execute();
$history_result = $history_stmt->get_result();

// Status options for display
$statuses = [
    'pending' => ['label' => 'Pending', 'color' => 'warning'],
    'confirmed' => ['label' => 'Confirmed', 'color' => 'primary'],
    'processing' => ['label' => 'Processing', 'color' => 'info'],
    'shipped' => ['label' => 'Shipped', 'color' => 'secondary'],
    'delivered' => ['label' => 'Delivered', 'color' => 'success'],
    'cancelled' => ['label' => 'Cancelled', 'color' => 'danger'],
    'pre_order' => ['label' => 'Pre Order', 'color' => 'dark'],
    'hold' => ['label' => 'Hold', 'color' => 'secondary'],
    'return' => ['label' => 'Return', 'color' => 'danger']
];
?>

<?php include '../includes/header.php'; ?>

<div class="container-fluid">
    <!-- Back button -->
    <div class="mb-3">
        <a href="orders.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left"></i> Back to Orders
        </a>
    </div>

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

    <!-- Order Summary Card -->
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="mb-0">Order #<?php echo htmlspecialchars($order['order_number']); ?></h4>
            <span class="badge bg-<?php echo $statuses[$order['status']]['color'] ?? 'secondary'; ?> fs-6">
                <?php echo $statuses[$order['status']]['label'] ?? ucfirst($order['status']); ?>
            </span>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <table class="table table-sm">
                        <tr>
                            <th width="30%">Order Date:</th>
                            <td><?php echo date('d M Y, h:i A', strtotime($order['created_at'])); ?></td>
                        </tr>
                        <tr>
                            <th>Total Amount:</th>
                            <td><strong>৳<?php echo number_format($order['total_amount'], 2); ?></strong></td>
                        </tr>
                        <tr>
                            <th>Shipping Charge:</th>
                            <td>৳<?php echo number_format($order['shipping_charge'] ?? 0, 2); ?></td>
                        </tr>
                        <tr>
                            <th>Payment Method:</th>
                            <td><?php echo ucfirst($order['payment_method'] ?? 'COD'); ?></td>
                        </tr>
                        <?php if (!empty($order['consignment_id'])): ?>
                        <tr class="table-success">
                            <th>Consignment ID:</th>
                            <td><strong><?php echo htmlspecialchars($order['consignment_id']); ?></strong></td>
                        </tr>
                        <?php endif; ?>
                        <?php if (!empty($order['tracking_code'])): ?>
                        <tr class="table-success">
                            <th>Tracking Code:</th>
                            <td><strong><?php echo htmlspecialchars($order['tracking_code']); ?></strong></td>
                        </tr>
                        <?php endif; ?>
                    </table>
                </div>
                <div class="col-md-6">
                    <table class="table table-sm">
                        <tr>
                            <th width="30%">Customer Name:</th>
                            <td><?php echo htmlspecialchars($order['customer_name']); ?></td>
                        </tr>
                        <tr>
                            <th>Phone:</th>
                            <td><?php echo htmlspecialchars($order['customer_phone']); ?></td>
                        </tr>
                        <tr>
                            <th>Email:</th>
                            <td><?php echo htmlspecialchars($order['customer_email'] ?? 'N/A'); ?></td>
                        </tr>
                        <tr>
                            <th>Shipping Area:</th>
                            <td><?php echo htmlspecialchars($order['shipping_area_name'] ?? 'N/A'); ?></td>
                        </tr>
                        <tr>
                            <th>Address:</th>
                            <td><?php echo nl2br(htmlspecialchars($order['customer_address'])); ?></td>
                        </tr>
                        <?php if (!empty($order['notes'])): ?>
                        <tr>
                            <th>Notes:</th>
                            <td><?php echo nl2br(htmlspecialchars($order['notes'])); ?></td>
                        </tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Order Items Card -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0">Order Items (<?php echo $items_result->num_rows; ?>)</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Product</th>
                            <th>Variant</th>
                            <th>Price</th>
                            <th>Quantity</th>
                            <th>Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $counter = 1;
                        $total_items = 0;
                        while ($item = $items_result->fetch_assoc()): 
                            $total_items += $item['quantity'];
                            $image_url = !empty($item['product_image']) ? '../' . $item['product_image'] : '../assets/images/no-image.png';
                        ?>
                        <tr>
                            <td><?php echo $counter++; ?></td>
                            <td>
                                <div class="d-flex align-items-center">
                                    <img src="<?php echo $image_url; ?>" 
                                         alt="<?php echo htmlspecialchars($item['product_name']); ?>"
                                         class="img-thumbnail me-2" 
                                         style="width: 50px; height: 50px; object-fit: cover;">
                                    <div>
                                        <div><?php echo htmlspecialchars($item['product_name']); ?></div>
                                        <small class="text-muted">SKU: <?php echo htmlspecialchars($item['product_sku'] ?? 'N/A'); ?></small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if ($item['size'] || $item['color']): ?>
                                    <?php if ($item['size']): ?><span class="badge bg-light text-dark">Size: <?php echo $item['size']; ?></span><?php endif; ?>
                                    <?php if ($item['color']): ?><span class="badge bg-light text-dark ms-1">Color: <?php echo $item['color']; ?></span><?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted">Default</span>
                                <?php endif; ?>
                            </td>
                            <td>৳<?php echo number_format($item['price'], 2); ?></td>
                            <td><?php echo $item['quantity']; ?></td>
                            <td><strong>৳<?php echo number_format($item['price'] * $item['quantity'], 2); ?></strong></td>
                        </tr>
                        <?php endwhile; ?>
                        
                        <?php if ($items_result->num_rows == 0): ?>
                        <tr>
                            <td colspan="6" class="text-center py-3 text-muted">
                                No items found in this order
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="4" class="text-end"><strong>Items Total:</strong></td>
                            <td><strong><?php echo $total_items; ?></strong></td>
                            <td><strong>৳<?php echo number_format($order['total_amount'] - ($order['shipping_charge'] ?? 0), 2); ?></strong></td>
                        </tr>
                        <tr>
                            <td colspan="5" class="text-end"><strong>Shipping Charge:</strong></td>
                            <td><strong>৳<?php echo number_format($order['shipping_charge'] ?? 0, 2); ?></strong></td>
                        </tr>
                        <tr class="table-active">
                            <td colspan="5" class="text-end"><strong>Grand Total:</strong></td>
                            <td><strong class="fs-5">৳<?php echo number_format($order['total_amount'], 2); ?></strong></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <!-- Order History Card -->
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Order History</h5>
        </div>
        <div class="card-body">
            <?php if ($history_result->num_rows > 0): ?>
                <div class="timeline">
                    <?php while ($history = $history_result->fetch_assoc()): ?>
                    <div class="timeline-item mb-3">
                        <div class="timeline-marker bg-<?php echo $statuses[$history['new_status']]['color'] ?? 'secondary'; ?>"></div>
                        <div class="timeline-content">
                            <div class="d-flex justify-content-between">
                                <div>
                                    <strong><?php echo htmlspecialchars($history['changed_by_name'] ?? 'System'); ?></strong>
                                    changed status from 
                                    <span class="badge bg-<?php echo $statuses[$history['old_status']]['color'] ?? 'secondary'; ?>">
                                        <?php echo $statuses[$history['old_status']]['label'] ?? ucfirst($history['old_status']); ?>
                                    </span>
                                    to
                                    <span class="badge bg-<?php echo $statuses[$history['new_status']]['color'] ?? 'secondary'; ?>">
                                        <?php echo $statuses[$history['new_status']]['label'] ?? ucfirst($history['new_status']); ?>
                                    </span>
                                </div>
                                <small class="text-muted"><?php echo date('d M Y, h:i A', strtotime($history['changed_at'])); ?></small>
                            </div>
                            <?php if (!empty($history['reason'])): ?>
                            <div class="mt-1">
                                <small class="text-muted">Reason: <?php echo nl2br(htmlspecialchars($history['reason'])); ?></small>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-3 text-muted">
                    <i class="fas fa-history fa-2x mb-2"></i><br>
                    No history available for this order
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Action Buttons -->
    <div class="mt-4 d-flex justify-content-between">
        <div>
            <a href="edit_order.php?id=<?php echo $order_id; ?>" class="btn btn-warning">
                <i class="fas fa-edit"></i> Edit Order
            </a>
            
            <?php if (empty($order['consignment_id'])): ?>
                <a href="orders.php?send_to_courier=<?php echo $order_id; ?>" 
                   class="btn btn-success ms-2"
                   onclick="return confirm('Send this order to Courier?\nOrder status will be changed to SHIPPED.')">
                    <i class="fas fa-truck"></i> Send to Courier
                </a>
            <?php endif; ?>
            
            <a href="invoice.php?order_id=<?php echo $order_id; ?>" 
               class="btn btn-secondary ms-2" 
               target="_blank">
                <i class="fas fa-print"></i> Print Invoice
            </a>
        </div>
        
        <div>
            <?php if ($order['status'] === 'pending'): ?>
                <a href="orders.php?delete_order=<?php echo $order_id; ?>" 
                   class="btn btn-danger"
                   onclick="return confirm('Are you sure you want to delete this order?')">
                    <i class="fas fa-trash"></i> Delete Order
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.timeline {
    position: relative;
    padding-left: 30px;
}

.timeline-item {
    position: relative;
    padding-bottom: 10px;
}

.timeline-marker {
    position: absolute;
    left: -30px;
    top: 5px;
    width: 12px;
    height: 12px;
    border-radius: 50%;
}

.timeline-content {
    padding-left: 10px;
    border-left: 2px solid #dee2e6;
    padding-bottom: 15px;
}

.timeline-item:last-child .timeline-content {
    border-left: 2px solid transparent;
}

.img-thumbnail {
    border: 1px solid #dee2e6;
}

.table th {
    font-weight: 600;
    background-color: #f8f9fa;
}

.table-sm td, .table-sm th {
    padding: 0.5rem;
}
</style>

<script>
// Confirm before sending to courier
document.addEventListener('DOMContentLoaded', function() {
    const sendBtn = document.querySelector('a[href*="send_to_courier"]');
    if (sendBtn) {
        sendBtn.addEventListener('click', function(e) {
            if (!confirm('Send this order to Courier?\n✅ Order status will be changed to SHIPPED.')) {
                e.preventDefault();
            }
        });
    }
});

// Print invoice in new tab
function printInvoice() {
    window.open('invoice.php?order_id=<?php echo $order_id; ?>', '_blank');
}

// Copy order details
function copyOrderDetails() {
    const details = `
Order #: <?php echo $order['order_number']; ?>
Customer: <?php echo $order['customer_name']; ?>
Phone: <?php echo $order['customer_phone']; ?>
Address: <?php echo str_replace("\n", " ", $order['customer_address']); ?>
Total: ৳<?php echo number_format($order['total_amount'], 2); ?>
Status: <?php echo $statuses[$order['status']]['label']; ?>
    `.trim();
    
    navigator.clipboard.writeText(details).then(() => {
        alert('Order details copied to clipboard!');
    });
}
</script>

<?php include '../includes/footer.php'; ?>