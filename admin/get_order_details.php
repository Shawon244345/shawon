<?php 
require_once '../config/init.php';
requireLogin();

if (!isset($_GET['order_id'])) {
    echo '<div class="alert alert-danger">Order ID required</div>';
    exit();
}

$order_id = intval($_GET['order_id']);

// Fetch order details
$query = "SELECT 
            o.*,
            u.name as created_by,
            sa.area_name as shipping_area,
            sa.charge as shipping_charge,
            au.name as assigned_to_name
          FROM orders o
          LEFT JOIN users u ON o.user_id = u.id
          LEFT JOIN shipping_areas sa ON o.shipping_area_id = sa.id
          LEFT JOIN users au ON o.assigned_to = au.id
          WHERE o.id = ?";

$stmt = $db->conn->prepare($query);
$stmt->bind_param("i", $order_id);
$stmt->execute();
$result = $stmt->get_result();

if (!$result || $result->num_rows == 0) {
    echo '<div class="alert alert-danger">Order not found</div>';
    exit();
}

$order = $result->fetch_assoc();

// Fetch order items
$items_query = "SELECT 
                  oi.*,
                  p.name as product_name,
                  p.image_path,
                  pv.size,
                  pv.color
                FROM order_items oi
                LEFT JOIN products p ON oi.product_id = p.id
                LEFT JOIN product_variants pv ON oi.variant_id = pv.id
                WHERE oi.order_id = ?
                ORDER BY oi.id";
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

// Fetch courier webhook logs
$courier_query = "SELECT * FROM courier_webhook_log WHERE consignment_id = ?";
$courier_stmt = $db->conn->prepare($courier_query);
$courier_stmt->bind_param("s", $order['consignment_id']);
$courier_stmt->execute();
$courier_result = $courier_stmt->get_result();

// Merge order history and courier logs
$timeline = [];
while ($history = $history_result->fetch_assoc()) {
    $timeline[] = [
        'type' => 'order_history',
        'old_status' => $history['old_status'],
        'new_status' => $history['new_status'],
        'changed_by_name' => $history['changed_by_name'],
        'changed_at' => $history['changed_at'],
        'reason' => $history['reason']
    ];
}
while ($log = $courier_result->fetch_assoc()) {
    $timeline[] = [
        'type' => 'courier_log',
        'note' => $log['note'],
        'created_at' => $log['created_at']
    ];
}
// Sort timeline by date descending
usort($timeline, function($a, $b) {
    $dateA = isset($a['changed_at']) ? strtotime($a['changed_at']) : strtotime($a['created_at']);
    $dateB = isset($b['changed_at']) ? strtotime($b['changed_at']) : strtotime($b['created_at']);
    return $dateB <=> $dateA;
});
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Order Details #<?php echo $order['order_number']; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .timeline {
            position: relative;
            padding-left: 20px;
        }
        .timeline-item {
            position: relative;
        }
        .timeline-marker {
            position: absolute;
            left: -20px;
            top: 6px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background-color: #0d6efd;
        }
        .timeline-courier .timeline-marker {
            background-color: #198754; /* green for courier */
        }
        .timeline-content {
            padding-bottom: 10px;
            border-left: 2px solid #dee2e6;
            padding-left: 15px;
        }
        .timeline-item:last-child .timeline-content {
            border-left: none;
        }
        .table img {
            object-fit: cover;
        }
    </style>
</head>
<body>
<div class="container-fluid py-3">

    <!-- Order Header -->
    <div class="row mb-4">
        <div class="col-md-6">
            <h4>Order #<?php echo $order['order_number']; ?></h4>
            <p class="text-muted mb-0">
                Placed on: <?php echo date('F d, Y h:i A', strtotime($order['created_at'])); ?>
            </p>
        </div>
        <div class="col-md-6 text-end">
            <?php
            $status_colors = [
                'pending' => 'warning',
                'confirmed' => 'primary',
                'processing' => 'info',
                'shipped' => 'secondary',
                'delivered' => 'success',
                'cancelled' => 'danger',
                'returned' => 'dark'
            ];
            $status_color = $status_colors[$order['status']] ?? 'secondary';
            ?>
            <span class="badge bg-<?php echo $status_color; ?> fs-6">
                <?php echo ucfirst($order['status']); ?>
            </span>
        </div>
    </div>

    <!-- Customer & Order Info -->
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card mb-3">
                <div class="card-header">
                    <h6 class="mb-0">Customer Information</h6>
                </div>
                <div class="card-body">
                    <p class="mb-1"><strong>Name:</strong> <?php echo htmlspecialchars($order['customer_name']); ?></p>
                    <p class="mb-1"><strong>Phone:</strong> <?php echo $order['customer_phone']; ?></p>
                    <p class="mb-1"><strong>Address:</strong> <?php echo htmlspecialchars($order['customer_address']); ?></p>
                    <p class="mb-0"><strong>Shipping Area:</strong> <?php echo $order['shipping_area']; ?></p>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card mb-3">
                <div class="card-header">
                    <h6 class="mb-0">Order Information</h6>
                </div>
                <div class="card-body">
                    <p class="mb-1"><strong>Created By:</strong> <?php echo $order['created_by']; ?></p>
                    <p class="mb-1"><strong>Assigned To:</strong> <?php echo $order['assigned_to_name'] ?: 'Not assigned'; ?></p>
                    <p class="mb-1"><strong>Shipping Charge:</strong> ৳<?php echo number_format($order['shipping_charge'], 2); ?></p>
                    <p class="mb-0"><strong>Notes:</strong> <?php echo htmlspecialchars($order['notes'] ?: 'None'); ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Order Items -->
    <div class="card mb-4">
        <div class="card-header"><h6 class="mb-0">Order Items</h6></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered align-middle">
                    <thead>
                        <tr>
                            <th width="50">#</th>
                            <th>Product</th>
                            <th>Variant</th>
                            <th>Quantity</th>
                            <th>Price</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $counter = 1;
                        $subtotal = 0;
                        while ($item = $items_result->fetch_assoc()): 
                            $item_total = $item['quantity'] * $item['price'];
                            $subtotal += $item_total;
                        ?>
                        <tr>
                            <td><?php echo $counter++; ?></td>
                            <td class="d-flex align-items-center">
                                <?php if ($item['image_path']): ?>
                                    <img src="../<?php echo $item['image_path']; ?>" 
                                         alt="<?php echo htmlspecialchars($item['product_name']); ?>" 
                                         width="40" height="40" class="rounded me-2">
                                <?php endif; ?>
                                <?php echo htmlspecialchars($item['product_name']); ?>
                            </td>
                            <td>
                                <?php if ($item['size'] || $item['color']): ?>
                                    Size: <?php echo $item['size']; ?>, 
                                    Color: <?php echo $item['color']; ?>
                                <?php else: ?>
                                    <span class="text-muted">Standard</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $item['quantity']; ?></td>
                            <td>৳<?php echo number_format($item['price'], 2); ?></td>
                            <td>৳<?php echo number_format($item_total, 2); ?></td>
                        </tr>
                        <?php endwhile; ?>
                        <?php if ($items_result->num_rows == 0): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted">No items found</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Status History & Order Summary -->
    <div class="row">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header"><h6 class="mb-0">Status History</h6></div>
                <div class="card-body">
                    <?php if (!empty($timeline)): ?>
                        <div class="timeline">
                            <?php foreach ($timeline as $item): ?>
                                <div class="timeline-item mb-3 <?php echo ($item['type'] === 'courier_log') ? 'timeline-courier' : ''; ?>">
                                    <div class="timeline-marker"></div>
                                    <div class="timeline-content">
                                        <?php if ($item['type'] === 'order_history'): ?>
                                            <p class="mb-1">
                                                <strong>Changed from <?php echo ucfirst($item['old_status']); ?> 
                                                to <?php echo ucfirst($item['new_status']); ?></strong>
                                            </p>
                                            <p class="text-muted small mb-1">
                                                By <?php echo $item['changed_by_name']; ?> 
                                                on <?php echo date('M d, Y h:i A', strtotime($item['changed_at'])); ?>
                                            </p>
                                            <?php if (!empty($item['reason'])): ?>
                                                <p class="mb-0"><em>"<?php echo htmlspecialchars($item['reason']); ?>"</em></p>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <p class="mb-1"><strong>Courier Update:</strong> <?php echo htmlspecialchars($item['note']); ?></p>
                                            <p class="text-muted small mb-0">
                                                At <?php echo date('M d, Y h:i A', strtotime($item['created_at'])); ?>
                                            </p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted text-center mb-0">No status history available</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card">
                <div class="card-header"><h6 class="mb-0">Order Summary</h6></div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span>Subtotal:</span>
                        <span>৳<?php echo number_format($subtotal, 2); ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Shipping Charge:</span>
                        <span>৳<?php echo number_format($order['shipping_charge'], 2); ?></span>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between fw-bold fs-5">
                        <span>Total Amount:</span>
                        <span>৳<?php echo number_format($order['total_amount'], 2); ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
