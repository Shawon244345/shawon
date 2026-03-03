<?php
require_once '../config/init.php';
requireLogin();

if (!isset($_GET['phone'])) {
    die('Phone number required');
}

$phone = $_GET['phone'];

// Get customer info
$customer_query = "SELECT DISTINCT customer_name, customer_phone, customer_address 
                   FROM orders 
                   WHERE customer_phone = ? AND status = 'pre_order'
                   LIMIT 1";
$stmt = $db->conn->prepare($customer_query);
$stmt->bind_param("s", $phone);
$stmt->execute();
$customer_result = $stmt->get_result();
$customer = $customer_result->fetch_assoc();

// Get orders
$orders_query = "SELECT 
                   o.*,
                   GROUP_CONCAT(CONCAT(p.name, ' (', 
                     CASE WHEN pv.size IS NOT NULL THEN pv.size ELSE '' END,
                     CASE WHEN pv.size IS NOT NULL AND pv.color IS NOT NULL THEN '/' ELSE '' END,
                     CASE WHEN pv.color IS NOT NULL THEN pv.color ELSE '' END,
                     ') x ', oi.quantity) SEPARATOR '<br>') as items_list
                 FROM orders o
                 JOIN order_items oi ON o.id = oi.order_id
                 JOIN product_variants pv ON oi.variant_id = pv.id
                 JOIN products p ON pv.product_id = p.id
                 WHERE o.customer_phone = ? AND o.status = 'pre_order'
                 GROUP BY o.id
                 ORDER BY o.created_at DESC";
$stmt = $db->conn->prepare($orders_query);
$stmt->bind_param("s", $phone);
$stmt->execute();
$orders_result = $stmt->get_result();
?>

<div class="container-fluid">
    <?php if ($customer): ?>
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-body">
                    <h5>Customer Information</h5>
                    <div class="row">
                        <div class="col-md-4">
                            <p><strong>Name:</strong> <?php echo htmlspecialchars($customer['customer_name']); ?></p>
                        </div>
                        <div class="col-md-4">
                            <p><strong>Phone:</strong> <?php echo $customer['customer_phone']; ?></p>
                        </div>
                        <div class="col-md-4">
                            <p><strong>Address:</strong> <?php echo htmlspecialchars($customer['customer_address']); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="row">
        <div class="col-md-12">
            <h5>Pre Orders</h5>
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Date</th>
                            <th>Items</th>
                            <th>Total</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($order = $orders_result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo $order['order_number']; ?></td>
                            <td><?php echo date('d M Y', strtotime($order['created_at'])); ?></td>
                            <td><?php echo $order['items_list']; ?></td>
                            <td>৳<?php echo number_format($order['total_amount'], 2); ?></td>
                            <td>
                                <a href="../admin/orders.php?view_order=<?php echo $order['id']; ?>" 
                                   class="btn btn-sm btn-outline-primary" target="_blank">
                                    View
                                </a>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>