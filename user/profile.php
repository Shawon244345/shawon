<?php
require_once '../config/init.php';
requireLogin();

$user_id = $_SESSION['user_id'];
$errors = [];
$success = '';

// Fetch user
$stmt = $db->conn->prepare("SELECT *, COALESCE(commission,0) as commission, COALESCE(salary,0) as salary, COALESCE(commission_per_order,0) as commission_per_order FROM users WHERE id=?");
$stmt->bind_param("i",$user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Handle Profile Update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);

    if(empty($name)) $errors[] = "Name is required";
    if(empty($email)) $errors[] = "Email is required";

    if(empty($errors)) {
        $stmt = $db->conn->prepare("UPDATE users SET name=?, email=?, phone=? WHERE id=?");
        $stmt->bind_param("sssi",$name,$email,$phone,$user_id);
        if($stmt->execute()) $success = "Profile updated successfully!";
        else $errors[] = "Failed to update profile";
        // Refresh user data
        $stmt = $db->conn->prepare("SELECT *, COALESCE(commission,0) as commission, COALESCE(salary,0) as salary, COALESCE(commission_per_order,0) as commission_per_order FROM users WHERE id=?");
        $stmt->bind_param("i",$user_id);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
    }
}

// Fetch all orders
$orders = $db->conn->query("SELECT * FROM orders WHERE assigned_to=$user_id ORDER BY created_at DESC");

// ----------------------
// Commission Calculation
// ----------------------
$statuses = ['pending','confirmed','shipped','delivered','cancelled','returned'];
$status_data = [];

foreach($statuses as $st){
    $q = $db->conn->query("SELECT COUNT(*) as c, SUM(total_amount) as amount FROM orders WHERE assigned_to=$user_id AND status='$st'");
    $d = $q->fetch_assoc();

    $commission = 0;
    if($st=='pending') $commission = $d['c'] * ($user['commission_per_order'] * 0.1);
    if($st=='confirmed') $commission = $d['c'] * ($user['commission_per_order'] * 0.3);
    if($st=='shipped') $commission = $d['c'] * ($user['commission_per_order'] * 0.6);
    if($st=='delivered') $commission = $d['c'] * ($user['commission_per_order']);

    $status_data[$st] = [
        'count' => $d['c'] ?? 0,
        'amount' => $d['amount'] ?? 0,
        'commission' => $commission
    ];
}

$total_orders = $db->conn->query("SELECT COUNT(*) as t FROM orders WHERE assigned_to=$user_id")->fetch_assoc()['t'];
$total_commission = array_sum(array_column($status_data,'commission'));

include '../includes/header.php';
?>

<!-- Tailwind + Bootstrap CSS for modern responsive design -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">

<div class="max-w-6xl mx-auto px-4 py-6 space-y-6">

    <!-- Profile Top -->
    <div class="bg-white shadow rounded-lg p-5 flex flex-col sm:flex-row items-center gap-4">
        <div class="w-20 h-20 rounded-full bg-purple-300 flex items-center justify-center text-white text-3xl font-bold">
            <?= strtoupper(substr($user['name'],0,1)) ?>
        </div>
        <div class="flex-1 text-center sm:text-left">
            <h2 class="font-bold text-xl"><?= htmlspecialchars($user['name']) ?></h2>
            <div class="text-gray-600 text-sm flex gap-2 justify-center sm:justify-start items-center">
                <span class="bg-purple-100 text-purple-600 px-3 py-1 rounded-full text-xs"><?= ucfirst($user['role']) ?></span>
                <span>Joined <?= date("M Y", strtotime($user['created_at'])) ?></span>
            </div>
        </div>
    </div>

    <!-- Earnings Summary -->
    <div class="bg-white shadow rounded-lg p-5">
        <h4 class="font-semibold mb-3 flex items-center gap-2"><i class="bi bi-cash-coin text-purple-600"></i> Earnings Summary</h4>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div class="p-3 bg-gray-50 rounded-lg text-center">
                <div class="font-bold text-xl">৳<?= number_format($user['salary']) ?></div>
                <div class="text-gray-500 text-sm">Base Salary</div>
            </div>
            <div class="p-3 bg-gray-50 rounded-lg text-center">
                <div class="font-bold text-xl">৳<?= number_format($total_commission) ?></div>
                <div class="text-gray-500 text-sm">Commission</div>
            </div>
            <div class="p-3 bg-gray-50 rounded-lg text-center">
                <div class="font-bold text-xl">৳<?= number_format($user['salary'] + $total_commission) ?></div>
                <div class="text-gray-500 text-sm">Total Earnings</div>
            </div>
        </div>
    </div>

    <!-- Order Status Overview -->
    <div class="bg-white shadow rounded-lg p-5">
        <h4 class="font-semibold mb-3"><i class="bi bi-bar-chart"></i> Order Status Overview</h4>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <?php foreach($status_data as $status => $data): ?>
            <div class="bg-gray-50 p-3 rounded-lg text-center hover:bg-purple-50 transition">
                <div class="font-bold text-lg"><?= $data['count'] ?></div>
                <div class="text-xs uppercase text-gray-500"><?= ucfirst($status) ?></div>
                <div class="text-green-600 font-semibold text-sm">৳<?= number_format($data['commission']) ?></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- My Orders Cards -->
    <div class="bg-white shadow rounded-lg p-5">
        <h4 class="font-semibold mb-3 flex items-center gap-2"><i class="bi bi-list-check"></i> My Orders</h4>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php while($order = $orders->fetch_assoc()): ?>
            <div class="bg-gray-50 p-4 rounded-lg shadow hover:shadow-lg transition">
                <div class="flex justify-between items-center mb-2">
                    <span class="font-semibold">Order #<?= $order['order_number'] ?></span>
                    <span class="text-xs px-2 py-1 rounded-full <?= $order['status']=='delivered'?'bg-green-100 text-green-600':'bg-yellow-100 text-yellow-600' ?>"><?= ucfirst($order['status']) ?></span>
                </div>
                <div class="text-sm text-gray-600 mb-1">Total: ৳<?= number_format($order['total_amount']) ?></div>
                <div class="text-sm text-gray-500">Date: <?= date("d M Y", strtotime($order['created_at'])) ?></div>
            </div>
            <?php endwhile; ?>
        </div>
    </div>

    <!-- Update Profile Form -->
    <div class="bg-white shadow rounded-lg p-5">
        <h4 class="font-semibold mb-3 flex items-center gap-2"><i class="bi bi-person-gear"></i> Update Profile</h4>
        <?php if(!empty($errors)): ?>
            <div class="mb-3 text-red-600"><?php echo implode('<br>',$errors); ?></div>
        <?php elseif($success): ?>
            <div class="mb-3 text-green-600"><?= $success ?></div>
        <?php endif; ?>
        <form method="POST" class="space-y-3">
            <input type="text" name="name" value="<?= htmlspecialchars($user['name']) ?>" class="form-control w-full border px-3 py-2 rounded-lg" placeholder="Full Name" required>
            <input type="email" name="email" value="<?= htmlspecialchars($user['email']) ?>" class="form-control w-full border px-3 py-2 rounded-lg" placeholder="Email" required>
            <input type="text" name="phone" value="<?= htmlspecialchars($user['phone']) ?>" class="form-control w-full border px-3 py-2 rounded-lg" placeholder="Phone">
            <button type="submit" class="w-full bg-purple-600 hover:bg-purple-700 text-white py-2 rounded-lg flex justify-center items-center gap-2">
                <i class="bi bi-check2-circle"></i> Save Changes
            </button>
        </form>
    </div>

</div>

<?php include '../includes/footer.php'; ?>
