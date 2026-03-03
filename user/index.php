<?php
require_once '../config/init.php';
requireLogin();

// Get current user ID
$user_id = $_SESSION['user_id'];

// Get user fixed commission
$user_query = $db->conn->query("SELECT commission, name FROM users WHERE id = '$user_id'");
$user_data = $user_query->fetch_assoc();
$commission_per_order = $user_data['commission'] ?? 0; // Fixed commission per order
$user_name = $user_data['name'] ?? 'Employee';

// Default date range (current month)
$start_date = date('Y-m-01');
$end_date = date('Y-m-t');

// Check if date filter is submitted
if (isset($_GET['start_date']) && isset($_GET['end_date'])) {
    $start_date = $db->conn->real_escape_string($_GET['start_date']);
    $end_date = $db->conn->real_escape_string($_GET['end_date']);
}

// Function to count orders for user with status
function countUserOrders($db, $user_id, $status = null, $start_date = null, $end_date = null) {
    $sql = "SELECT COUNT(*) as count FROM orders WHERE assigned_to = '$user_id'";
    
    if ($status) {
        $sql .= " AND status = '$status'";
    }
    
    if ($start_date && $end_date) {
        $sql .= " AND DATE(created_at) BETWEEN '$start_date' AND '$end_date'";
    }
    
    $result = $db->conn->query($sql);
    return $result->fetch_assoc()['count'];
}

// Function to calculate commission for orders (fixed per order)
function calculateCommission($db, $user_id, $status = null, $start_date = null, $end_date = null, $commission_per_order) {
    $count = countUserOrders($db, $user_id, $status, $start_date, $end_date);
    return $count * $commission_per_order;
}

// Count orders for the user with different statuses
$total_orders = countUserOrders($db, $user_id, null, $start_date, $end_date);
$today_orders = countUserOrders($db, $user_id, null, date('Y-m-d'), date('Y-m-d'));
$pending_orders = countUserOrders($db, $user_id, 'pending', $start_date, $end_date);
$confirmed_orders = countUserOrders($db, $user_id, 'confirmed', $start_date, $end_date);
$shipped_orders = countUserOrders($db, $user_id, 'shipped', $start_date, $end_date);
$delivered_orders = countUserOrders($db, $user_id, 'delivered', $start_date, $end_date);
$cancelled_orders = countUserOrders($db, $user_id, 'cancelled', $start_date, $end_date);
$returned_orders = countUserOrders($db, $user_id, 'returned', $start_date, $end_date);
$preorder_orders = countUserOrders($db, $user_id, 'pre_order', $start_date, $end_date);

// Calculate commissions for each status (fixed per order)
$total_commission = calculateCommission($db, $user_id, null, $start_date, $end_date, $commission_per_order);
$pending_commission = calculateCommission($db, $user_id, 'pending', $start_date, $end_date, $commission_per_order);
$confirmed_commission = calculateCommission($db, $user_id, 'confirmed', $start_date, $end_date, $commission_per_order);
$shipped_commission = calculateCommission($db, $user_id, 'shipped', $start_date, $end_date, $commission_per_order);
$delivered_commission = calculateCommission($db, $user_id, 'delivered', $start_date, $end_date, $commission_per_order);
$cancelled_commission = calculateCommission($db, $user_id, 'cancelled', $start_date, $end_date, $commission_per_order);
$returned_commission = calculateCommission($db, $user_id, 'returned', $start_date, $end_date, $commission_per_order);
$preorder_commission = calculateCommission($db, $user_id, 'pre_order', $start_date, $end_date, $commission_per_order);

// Get today's commission
$today_commission = calculateCommission($db, $user_id, null, date('Y-m-d'), date('Y-m-d'), $commission_per_order);
?>
<?php include '../includes/header.php'; ?>

<div class="container mx-auto px-4 py-4">
    <!-- Welcome Header -->
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-800">Welcome, <?= htmlspecialchars($user_name) ?></h1>
        <p class="text-gray-600">Your dashboard - Fixed Commission: <span class="font-semibold text-blue-600">৳ <?= number_format($commission_per_order, 2) ?> per order</span></p>
    </div>

    <!-- Date Filter -->
    <div class="bg-white p-4 rounded-lg shadow mb-6">
        <form method="GET" action="" class="flex flex-wrap gap-3 items-end">
            <div>
                <label class="block text-sm text-gray-600 mb-1">From Date</label>
                <input type="date" name="start_date" value="<?= $start_date ?>" 
                       class="p-2 border border-gray-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-sm text-gray-600 mb-1">To Date</label>
                <input type="date" name="end_date" value="<?= $end_date ?>" 
                       class="p-2 border border-gray-300 rounded-md text-sm">
            </div>
            <div class="flex gap-2">
                <button type="submit" 
                        class="bg-blue-500 text-white px-4 py-2 rounded-md text-sm hover:bg-blue-600 transition">
                    Apply
                </button>
                <a href="?start_date=<?= date('Y-m-01') ?>&end_date=<?= date('Y-m-t') ?>" 
                   class="bg-gray-200 text-gray-700 px-4 py-2 rounded-md text-sm hover:bg-gray-300 transition">
                    This Month
                </a>
                <a href="?start_date=<?= date('Y-m-d') ?>&end_date=<?= date('Y-m-d') ?>" 
                   class="bg-green-100 text-green-700 px-4 py-2 rounded-md text-sm hover:bg-green-200 transition">
                    Today
                </a>
            </div>
        </form>
        <div class="mt-3 text-sm text-gray-500">
            <span class="bg-blue-50 text-blue-700 px-2 py-1 rounded">Showing: <?= date('d M, Y', strtotime($start_date)) ?> to <?= date('d M, Y', strtotime($end_date)) ?></span>
        </div>
    </div>

    <!-- Commission Summary Cards -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
        <!-- Total Commission Card -->
        <div class="bg-gradient-to-r from-blue-50 to-blue-100 border border-blue-200 p-4 rounded-lg shadow">
            <div class="flex items-center">
                <div class="bg-blue-500 p-3 rounded-lg mr-4">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div>
                    <p class="text-gray-500 text-sm">Total Commission</p>
                    <p class="text-xl font-bold text-gray-800">৳ <?= number_format($total_commission, 2) ?></p>
                    <p class="text-xs text-gray-600">From <?= $total_orders ?> orders × ৳<?= number_format($commission_per_order, 2) ?></p>
                </div>
            </div>
        </div>

        <!-- Today's Commission Card -->
        <div class="bg-gradient-to-r from-green-50 to-green-100 border border-green-200 p-4 rounded-lg shadow">
            <div class="flex items-center">
                <div class="bg-green-500 p-3 rounded-lg mr-4">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div>
                    <p class="text-gray-500 text-sm">Today's Commission</p>
                    <p class="text-xl font-bold text-gray-800">৳ <?= number_format($today_commission, 2) ?></p>
                    <p class="text-xs text-gray-600">From <?= $today_orders ?> orders today</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Order Status Cards (Matching Admin Style) -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-6">
        <!-- Total Orders -->
        <div class="bg-white p-4 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Total Orders</span>
            <span class="text-xl font-bold text-gray-800"><?= $total_orders ?></span>
            <span class="text-xs text-blue-600 mt-1">৳ <?= number_format($total_commission, 2) ?></span>
        </div>

        <!-- Today's Orders -->
        <div class="bg-white p-4 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Today's Orders</span>
            <span class="text-xl font-bold text-teal-600"><?= $today_orders ?></span>
            <span class="text-xs text-teal-600 mt-1">৳ <?= number_format($today_commission, 2) ?></span>
        </div>

        <!-- Pending Orders -->
        <div class="bg-white p-4 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Pending</span>
            <span class="text-xl font-bold text-yellow-500"><?= $pending_orders ?></span>
            <span class="text-xs text-yellow-500 mt-1">৳ <?= number_format($pending_commission, 2) ?></span>
        </div>

        <!-- Confirmed Orders -->
        <div class="bg-white p-4 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Confirmed</span>
            <span class="text-xl font-bold text-blue-500"><?= $confirmed_orders ?></span>
            <span class="text-xs text-blue-500 mt-1">৳ <?= number_format($confirmed_commission, 2) ?></span>
        </div>

        <!-- Shipped Orders -->
        <div class="bg-white p-4 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Shipped</span>
            <span class="text-xl font-bold text-indigo-500"><?= $shipped_orders ?></span>
            <span class="text-xs text-indigo-500 mt-1">৳ <?= number_format($shipped_commission, 2) ?></span>
        </div>

        <!-- Delivered Orders -->
        <div class="bg-white p-4 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Delivered</span>
            <span class="text-xl font-bold text-green-500"><?= $delivered_orders ?></span>
            <span class="text-xs text-green-500 mt-1">৳ <?= number_format($delivered_commission, 2) ?></span>
        </div>

        <!-- Cancelled Orders -->
        <div class="bg-white p-4 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Cancelled</span>
            <span class="text-xl font-bold text-red-500"><?= $cancelled_orders ?></span>
            <span class="text-xs text-red-500 mt-1">৳ <?= number_format($cancelled_commission, 2) ?></span>
        </div>

        <!-- Returned Orders -->
        <div class="bg-white p-4 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Returned</span>
            <span class="text-xl font-bold text-orange-500"><?= $returned_orders ?></span>
            <span class="text-xs text-orange-500 mt-1">৳ <?= number_format($returned_commission, 2) ?></span>
        </div>

        <!-- Pre-order Orders -->
        <div class="bg-white p-4 rounded-lg shadow flex flex-col items-center">
            <span class="text-gray-500 text-sm">Pre-order</span>
            <span class="text-xl font-bold text-purple-500"><?= $preorder_orders ?></span>
            <span class="text-xs text-purple-500 mt-1">৳ <?= number_format($preorder_commission, 2) ?></span>
        </div>
    </div>

    <!-- Commission Summary Table -->
    <div class="bg-white p-4 rounded-lg shadow mb-6">
        <h2 class="text-md font-semibold mb-3 text-gray-700">Commission Summary (Fixed: ৳<?= number_format($commission_per_order, 2) ?> per order)</h2>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Orders</th>
                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Commission Each</th>
                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Total Commission</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php
                    $statuses = [
                        'pending' => ['name' => 'Pending', 'color' => 'yellow'],
                        'confirmed' => ['name' => 'Confirmed', 'color' => 'blue'],
                        'shipped' => ['name' => 'Shipped', 'color' => 'indigo'],
                        'delivered' => ['name' => 'Delivered', 'color' => 'green'],
                        'cancelled' => ['name' => 'Cancelled', 'color' => 'red'],
                        'returned' => ['name' => 'Returned', 'color' => 'orange'],
                        'pre_order' => ['name' => 'Pre-order', 'color' => 'purple']
                    ];
                    
                    foreach ($statuses as $status => $info):
                        $count = countUserOrders($db, $user_id, $status, $start_date, $end_date);
                        $commission = $count * $commission_per_order;
                    ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-2 whitespace-nowrap">
                            <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-<?= $info['color'] ?>-100 text-<?= $info['color'] ?>-800">
                                <?= $info['name'] ?>
                            </span>
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-900"><?= $count ?></td>
                        <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-900">৳ <?= number_format($commission_per_order, 2) ?></td>
                        <td class="px-3 py-2 whitespace-nowrap text-sm font-semibold text-<?= $info['color'] ?>-600">
                            ৳ <?= number_format($commission, 2) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <!-- Total Row -->
                    <tr class="bg-gray-50 font-semibold">
                        <td class="px-3 py-2 whitespace-nowrap">Total</td>
                        <td class="px-3 py-2 whitespace-nowrap"><?= $total_orders ?></td>
                        <td class="px-3 py-2 whitespace-nowrap">৳ <?= number_format($commission_per_order, 2) ?></td>
                        <td class="px-3 py-2 whitespace-nowrap text-blue-600">
                            ৳ <?= number_format($total_commission, 2) ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Quick Links (Matching Admin Style) -->
    <h2 class="text-md font-semibold mb-2 text-gray-700">Quick Links</h2>
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
        <a href="orders.php" class="bg-blue-500 p-3 rounded-lg text-white text-center shadow hover:bg-blue-600 transition text-sm">
            All Orders
        </a>
        <a href="create_order.php" class="bg-green-500 p-3 rounded-lg text-white text-center shadow hover:bg-green-600 transition text-sm">
            Create Order
        </a>
        <a href="orders.php?status=pending" class="bg-yellow-500 p-3 rounded-lg text-white text-center shadow hover:bg-yellow-600 transition text-sm">
            Pending
        </a>
        <a href="orders.php?status=confirmed" class="bg-purple-500 p-3 rounded-lg text-white text-center shadow hover:bg-purple-600 transition text-sm">
            Confirmed
        </a>
    </div>
</div>

<?php include '../includes/footer.php'; ?>