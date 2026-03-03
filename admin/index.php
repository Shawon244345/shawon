<?php
require_once '../config/init.php';
requireAdmin();

// COUNT ORDERS
$total_orders = $db->conn->query("SELECT COUNT(*) AS c FROM orders")->fetch_assoc()['c'];
$pending_orders = $db->conn->query("SELECT COUNT(*) AS c FROM orders WHERE status='pending'")->fetch_assoc()['c'];
$delivered_orders = $db->conn->query("SELECT COUNT(*) AS c FROM orders WHERE status='delivered'")->fetch_assoc()['c'];

// COUNT PRODUCTS
$total_products = $db->conn->query("SELECT COUNT(*) AS c FROM products")->fetch_assoc()['c'];

// STOCK ALERT
$low_stock = $db->conn->query("SELECT COUNT(*) AS c FROM product_variants WHERE stock <= 5")->fetch_assoc()['c'];

// USERS
$total_users = $db->conn->query("SELECT COUNT(*) AS c FROM users")->fetch_assoc()['c'];

// Today's Orders
$today = date("Y-m-d");
$todayOrders = $db->conn->query("SELECT COUNT(*) AS total FROM orders WHERE DATE(created_at) = '$today'")->fetch_assoc()['total'];

// Total Order Value (excluding cancelled & returned)
$totalOrderValue = $db->conn->query("
    SELECT SUM(total_amount) AS total 
    FROM orders 
    WHERE status NOT IN ('cancelled', 'returned')
")->fetch_assoc()['total'] ?? 0;

// Total Product Value
$totalProductValue = $db->conn->query("
    SELECT SUM(price) AS total FROM products
")->fetch_assoc()['total'] ?? 0;

// Total Stock Available = SUM(stock - ordered)
$stockQuery = $db->conn->query("
    SELECT 
        pv.id,
        pv.stock,
        (
            SELECT COUNT(*) FROM orders o 
            JOIN order_items oi ON oi.order_id = o.id 
            WHERE oi.variant_id = pv.id 
            AND o.status NOT IN ('cancelled','returned')
        ) AS ordered
    FROM product_variants pv
");

$totalAvailableStock = 0;
while ($row = $stockQuery->fetch_assoc()) {
    $available = $row['stock'] - $row['ordered'];
    if ($available < 0) $available = 0;
    $totalAvailableStock += $available;
}
?>
<?php include '../includes/header.php'; ?>

<div class="container mx-auto px-4 py-4">


    <!-- Small Stats Cards -->
    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 mb-4">
        <div class="bg-white p-3 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Orders</span>
            <span class="text-lg font-bold text-gray-800"><?= $total_orders ?></span>
        </div>
        <div class="bg-white p-3 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Pending</span>
            <span class="text-lg font-bold text-yellow-500"><?= $pending_orders ?></span>
        </div>
        <div class="bg-white p-3 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Delivered</span>
            <span class="text-lg font-bold text-green-500"><?= $delivered_orders ?></span>
        </div>
        <div class="bg-white p-3 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Low Stock</span>
            <span class="text-lg font-bold text-red-500"><?= $low_stock ?></span>
        </div>
        <div class="bg-white p-3 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Products</span>
            <span class="text-lg font-bold text-purple-500"><?= $total_products ?></span>
        </div>
        <div class="bg-white p-3 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Users</span>
            <span class="text-lg font-bold text-indigo-500"><?= $total_users ?></span>
        </div>
        <div class="bg-white p-3 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Today</span>
            <span class="text-lg font-bold text-teal-500"><?= $todayOrders ?></span>
        </div>
        <div class="bg-white p-3 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Order Value</span>
            <span class="text-lg font-bold text-gray-800">৳ <?= number_format($totalOrderValue, 0) ?></span>
        </div>
        <div class="bg-white p-3 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Stock</span>
            <span class="text-lg font-bold text-cyan-500"><?= $totalAvailableStock ?></span>
        </div>
    </div>

    <!-- Quick Links -->
    <h2 class="text-md font-semibold mb-2 text-gray-700">Quick Links</h2>
    <div class="grid grid-cols-3 gap-2">
        <a href="orders.php" class="bg-blue-500 p-3 rounded-lg text-white text-center shadow hover:bg-blue-600 transition text-sm">
            Orders
        </a>
        <a href="create_order.php" class="bg-green-500 p-3 rounded-lg text-white text-center shadow hover:bg-green-600 transition text-sm">
            Create
        </a>
        <a href="products.php" class="bg-purple-500 p-3 rounded-lg text-white text-center shadow hover:bg-purple-600 transition text-sm">
            Products
        </a>
        <a href="stock.php" class="bg-red-500 p-3 rounded-lg text-white text-center shadow hover:bg-red-600 transition text-sm">
            Stock
        </a>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
