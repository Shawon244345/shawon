<?php
require_once '../config/init.php'; // Database connection

$conn = $db->conn;

// Initialize
$search = $_GET['search'] ?? '';

// Fetch order if search provided
$order = null;
$tracking_history = [];

if ($search) {
    $search_safe = $conn->real_escape_string($search);

    // Search orders table by order_number, customer_phone, or consignment_id
    $sql = "
        SELECT id, order_number, customer_phone, consignment_id
        FROM orders
        WHERE order_number LIKE '%$search_safe%'
           OR customer_phone LIKE '%$search_safe%'
           OR consignment_id LIKE '%$search_safe%'
        LIMIT 1
    ";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        $order = $result->fetch_assoc();

        // Fetch courier tracking history for this consignment
        $consignment_id_safe = $conn->real_escape_string($order['consignment_id']);
        $history_sql = "
            SELECT status, description, updated_at
            FROM courier_tracking_history
            WHERE consignment_id='$consignment_id_safe'
            ORDER BY updated_at ASC
        ";
        $history_result = $conn->query($history_sql);

        if ($history_result && $history_result->num_rows > 0) {
            while ($row = $history_result->fetch_assoc()) {
                $tracking_history[] = $row;
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Order Tracking</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container py-5">
    <h2 class="mb-4">Order Tracking</h2>

    <form method="GET" class="mb-4">
        <div class="input-group">
            <input type="text" name="search" class="form-control" placeholder="Search by Order Number, Phone, or Consignment ID" value="<?= htmlspecialchars($search) ?>">
            <button class="btn btn-primary" type="submit">Track Order</button>
        </div>
    </form>

    <?php if ($search && !$order): ?>
        <div class="alert alert-danger">No order found for "<?= htmlspecialchars($search) ?>"</div>
    <?php endif; ?>

    <?php if ($order): ?>
        <div class="card mb-4">
            <div class="card-body">
                <h5 class="card-title">Order Details</h5>
                <p><strong>Order Number:</strong> <?= htmlspecialchars($order['order_number']) ?></p>
                <p><strong>Customer Phone:</strong> <?= htmlspecialchars($order['customer_phone']) ?></p>
                <p><strong>Consignment ID:</strong> <?= htmlspecialchars($order['consignment_id']) ?></p>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <h5 class="card-title">Tracking History</h5>
                <?php if (count($tracking_history) > 0): ?>
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th>Status</th>
                                <th>Description</th>
                                <th>Updated At</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tracking_history as $h): ?>
                                <tr>
                                    <td><?= htmlspecialchars($h['status']) ?></td>
                                    <td><?= htmlspecialchars($h['description']) ?></td>
                                    <td><?= htmlspecialchars($h['updated_at']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p>No tracking history available for this order.</p>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
