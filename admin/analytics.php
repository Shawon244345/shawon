<?php
require_once '../config/init.php';
requireAdmin();

$page_title = "Reports";

// Fetch date filter
$from_date = isset($_GET['from_date']) ? $_GET['from_date'] : date('Y-m-01'); // first day of month
$to_date = isset($_GET['to_date']) ? $_GET['to_date'] : date('Y-m-d'); // today

// Orders summary
$orders_summary = $db->conn->query("
    SELECT * FROM orders 
    WHERE created_at BETWEEN '$from_date 00:00:00' AND '$to_date 23:59:59'
");

// Total Orders
$total_orders = $orders_summary->num_rows;

// Total Sales
$total_sales = 0;
while($order = $orders_summary->fetch_assoc()){
    $total_sales += $order['total_amount'];
}

// Reset pointer for later usage
$orders_summary->data_seek(0);

// Users salary and commission
$users_result = $db->conn->query("SELECT * FROM users WHERE role='user' OR role='admin'");

$users_data = [];
while($u = $users_result->fetch_assoc()){
    // total commission earned in this period
    $user_orders = $db->conn->query("
        SELECT * FROM orders 
        WHERE assigned_to={$u['id']} AND created_at BETWEEN '$from_date 00:00:00' AND '$to_date 23:59:59'
    ");

    $total_commission = 0;
    while($o = $user_orders->fetch_assoc()){
        $total_commission += $u['commission_per_order'];
    }

    $users_data[] = [
        'name'=>$u['name'],
        'salary'=>$u['salary'],
        'commission'=>$total_commission,
        'total_orders'=>$user_orders->num_rows
    ];
}

// Best Selling Products
$best_products = $db->conn->query("
    SELECT p.name, SUM(oi.quantity) as total_qty
    FROM order_items oi
    JOIN products p ON p.id=oi.product_id
    JOIN orders o ON o.id=oi.order_id
    WHERE o.created_at BETWEEN '$from_date 00:00:00' AND '$to_date 23:59:59'
    GROUP BY oi.product_id
    ORDER BY total_qty DESC
    LIMIT 5
");

// Best Selling Variants
$best_variants = $db->conn->query("
    SELECT v.size, v.color, SUM(oi.quantity) as total_qty
    FROM order_items oi
    JOIN product_variants v ON v.id=oi.variant_id
    JOIN orders o ON o.id=oi.order_id
    WHERE o.created_at BETWEEN '$from_date 00:00:00' AND '$to_date 23:59:59'
    GROUP BY oi.variant_id
    ORDER BY total_qty DESC
    LIMIT 5
");

// Stock Alert
$low_stock = $db->conn->query("SELECT p.name, v.size, v.stock FROM product_variants v JOIN products p ON p.id=v.product_id WHERE v.stock <= 5");

include '../includes/header.php';
?>

<div class="container my-4">
    <h2 class="fw-bold mb-4">Admin Reports</h2>

    <!-- Date Filter -->
    <form method="GET" class="row g-2 mb-4">
        <div class="col-md-3">
            <label class="form-label">From Date</label>
            <input type="date" name="from_date" class="form-control" value="<?= $from_date ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label">To Date</label>
            <input type="date" name="to_date" class="form-control" value="<?= $to_date ?>">
        </div>
        <div class="col-md-3 align-self-end">
            <button class="btn btn-primary w-100">Filter</button>
        </div>
    </form>

    <!-- Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3 col-6">
            <div class="card shadow p-3 text-center">
                <h6>Total Orders</h6>
                <p class="fs-4 fw-bold"><?= $total_orders ?></p>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card shadow p-3 text-center">
                <h6>Total Sales</h6>
                <p class="fs-4 fw-bold"><?= number_format($total_sales,2) ?> ৳</p>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card shadow p-3 text-center">
                <h6>Low Stock Items</h6>
                <p class="fs-4 fw-bold"><?= $low_stock->num_rows ?></p>
            </div>
        </div>
    </div>

    <!-- Users Salary & Commission Table -->
    <div class="mb-4">
        <h4 class="mb-3">Users Salary & Commission</h4>
        <div class="table-responsive">
            <table class="table table-striped table-bordered">
                <thead class="table-dark">
                    <tr>
                        <th>Name</th>
                        <th>Total Orders</th>
                        <th>Salary (৳)</th>
                        <th>Commission (৳)</th>
                        <th>Total Earnings (৳)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($users_data as $u): ?>
                        <tr>
                            <td><?= htmlspecialchars($u['name']) ?></td>
                            <td><?= $u['total_orders'] ?></td>
                            <td><?= number_format($u['salary'],2) ?></td>
                            <td><?= number_format($u['commission'],2) ?></td>
                            <td><?= number_format($u['salary']+$u['commission'],2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Best Selling Products -->
    <div class="mb-4">
        <h4 class="mb-3">Best Selling Products</h4>
        <div class="table-responsive">
            <table class="table table-striped table-bordered">
                <thead class="table-dark">
                    <tr>
                        <th>Product Name</th>
                        <th>Total Quantity Sold</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($bp=$best_products->fetch_assoc()): ?>
                        <tr>
                            <td><?= htmlspecialchars($bp['name']) ?></td>
                            <td><?= $bp['total_qty'] ?></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Best Selling Variants -->
    <div class="mb-4">
        <h4 class="mb-3">Best Selling Variants</h4>
        <div class="table-responsive">
            <table class="table table-striped table-bordered">
                <thead class="table-dark">
                    <tr>
                        <th>Size</th>
                        <th>Color</th>
                        <th>Total Quantity Sold</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($bv=$best_variants->fetch_assoc()): ?>
                        <tr>
                            <td><?= htmlspecialchars($bv['size']) ?></td>
                            <td><?= htmlspecialchars($bv['color']) ?></td>
                            <td><?= $bv['total_qty'] ?></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Low Stock Items -->
    <div class="mb-4">
        <h4 class="mb-3">Low Stock Products (<=5)</h4>
        <div class="table-responsive">
            <table class="table table-striped table-bordered">
                <thead class="table-dark">
                    <tr>
                        <th>Product Name</th>
                        <th>Variant Size</th>
                        <th>Stock</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($ls=$low_stock->fetch_assoc()): ?>
                        <tr>
                            <td><?= htmlspecialchars($ls['name']) ?></td>
                            <td><?= htmlspecialchars($ls['size']) ?></td>
                            <td><?= $ls['stock'] ?></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php include '../includes/footer.php'; ?>
