<?php
// get_order_details.php
require_once '../config/init.php';
requireLogin();

$order_id = intval($_GET['order_id']);
$user_id = $_SESSION['user_id'];

// Get order details
$order_query = "SELECT o.*, sa.area_name, sa.charge as shipping_charge
                FROM orders o
                LEFT JOIN shipping_areas sa ON o.shipping_area_id = sa.id
                WHERE o.id = ? AND o.assigned_to = ?";
$order_stmt = $db->conn->prepare($order_query);
$order_stmt->bind_param("ii", $order_id, $user_id);
$order_stmt->execute();
$order = $order_stmt->get_result()->fetch_assoc();

if (!$order) {
    echo '<div class="text-center text-danger p-4"><i class="fas fa-exclamation-triangle"></i> Order not found</div>';
    exit;
}

// Get order items
$items_query = "SELECT oi.*, p.name as product_name, pv.size, pv.color
                FROM order_items oi
                LEFT JOIN products p ON oi.product_id = p.id
                LEFT JOIN product_variants pv ON oi.variant_id = pv.id
                WHERE oi.order_id = ?";
$items_stmt = $db->conn->prepare($items_query);
$items_stmt->bind_param("i", $order_id);
$items_stmt->execute();
$items_result = $items_stmt->get_result();

// Status colors
$statusColors = [
    'pending' => 'warning',
    'confirmed' => 'primary',
    'processing' => 'info',
    'shipped' => 'secondary',
    'delivered' => 'success',
    'cancelled' => 'danger'
];
?>

<div class="row">
    <div class="col-md-6">
        <h5>Order Information</h5>
        <table class="table table-sm">
            <tr><th>Order #:</th><td><?php echo $order['order_number']; ?></td></tr>
            <tr><th>Date:</th><td><?php echo date('M d, Y h:i A', strtotime($order['created_at'])); ?></td></tr>
            <tr><th>Status:</th><td>
                <span class="badge bg-<?php echo $statusColors[$order['status']] ?? 'secondary'; ?>">
                    <?php echo ucfirst($order['status']); ?>
                </span>
            </td></tr>
            <?php if ($order['consignment_id']): ?>
            <tr><th>Consignment ID:</th><td><?php echo $order['consignment_id']; ?></td></tr>
            <tr><th>Tracking Code:</th><td><?php echo $order['tracking_code']; ?></td></tr>
            <?php endif; ?>
        </table>
    </div>
    
    <div class="col-md-6">
        <h5>Customer Information</h5>
        <table class="table table-sm">
            <tr><th>Name:</th><td><?php echo htmlspecialchars($order['customer_name']); ?></td></tr>
            <tr><th>Phone:</th><td><?php echo $order['customer_phone']; ?></td></tr>
            <tr><th>Address:</th><td><?php echo htmlspecialchars($order['customer_address']); ?></td></tr>
            <tr><th>Area:</th><td><?php echo $order['area_name']; ?></td></tr>
            <tr><th>Shipping Charge:</th><td>৳<?php echo number_format($order['shipping_charge'], 2); ?></td></tr>
        </table>
    </div>
</div>

<div class="mt-4">
    <h5>Order Items</h5>
    <table class="table table-sm">
        <thead>
            <tr>
                <th>Product</th>
                <th>Size/Color</th>
                <th>Quantity</th>
                <th>Price</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $subtotal = 0;
            while ($item = $items_result->fetch_assoc()): 
                $item_total = $item['price'] * $item['quantity'];
                $subtotal += $item_total;
            ?>
            <tr>
                <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                <td><?php echo ($item['size'] ?? '') . ' / ' . ($item['color'] ?? ''); ?></td>
                <td><?php echo $item['quantity']; ?></td>
                <td>৳<?php echo number_format($item['price'], 2); ?></td>
                <td>৳<?php echo number_format($item_total, 2); ?></td>
            </tr>
            <?php endwhile; ?>
        </tbody>
        <tfoot>
            <tr><td colspan="4" class="text-end">Subtotal:</td><td>৳<?php echo number_format($subtotal, 2); ?></td></tr>
            <tr><td colspan="4" class="text-end">Shipping:</td><td>৳<?php echo number_format($order['shipping_charge'], 2); ?></td></tr>
            <tr><td colspan="4" class="text-end"><strong>Total:</strong></td><td><strong>৳<?php echo number_format($order['total_amount'], 2); ?></strong></td></tr>
        </tfoot>
    </table>
</div>

<?php if (!empty($order['notes'])): ?>
<div class="mt-3">
    <h6>Notes:</h6>
    <div class="alert alert-light"><?php echo nl2br(htmlspecialchars($order['notes'])); ?></div>
</div>
<?php endif; ?>