<?php
require_once '../config/init.php';
requireAdmin();

$errors = [];
$success = '';

// Handle Add/Edit Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $role = trim($_POST['role']);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $salary = floatval($_POST['salary']);
    $commission = floatval($_POST['commission']);
    $commission_per_order = floatval($_POST['commission_per_order']);
    $password = $_POST['password'] ?? null;

    if (empty($name)) $errors[] = "Name is required";
    if (empty($email)) $errors[] = "Email is required";
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email format";

    // Check email uniqueness
    $stmt = $db->conn->prepare("SELECT id FROM users WHERE email=? AND id!=?");
    $stmt->bind_param("si", $email, $id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res->num_rows > 0) $errors[] = "Email already exists";

    // Profile pic upload
    $profile_pic = null;
    if (!empty($_FILES['profile_pic']['name'])) {
        $allowed = ['jpg','jpeg','png','gif'];
        $ext = strtolower(pathinfo($_FILES['profile_pic']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed)) $errors[] = "Invalid profile picture format";
        else {
            $profile_pic = 'uploads/' . uniqid() . '.' . $ext;
            move_uploaded_file($_FILES['profile_pic']['tmp_name'], '../' . $profile_pic);
        }
    }

    if (empty($errors)) {
        if ($id) {
            // Edit user
            $fields = "name=?, email=?, phone=?, address=?, role=?, is_active=?, salary=?, commission=?, commission_per_order=?";
            $types = "sssssiidd";
            $params = [$name,$email,$phone,$address,$role,$is_active,$salary,$commission,$commission_per_order];

            if ($password) {
                $fields .= ", password=?";
                $types .= "s";
                $params[] = password_hash($password,PASSWORD_DEFAULT);
            }
            if ($profile_pic) {
                $fields .= ", profile_pic=?";
                $types .= "s";
                $params[] = $profile_pic;
            }
            $params[] = $id;
            $types .= "i";

            $stmt = $db->conn->prepare("UPDATE users SET $fields WHERE id=?");
            $stmt->bind_param($types, ...$params);
            if ($stmt->execute()) $success = "User updated successfully!";
            else $errors[] = "Failed to update user";
        } else {
            // Add new user
            if (!$password) $errors[] = "Password required for new user";
            else {
                $hashed = password_hash($password,PASSWORD_DEFAULT);
                $stmt = $db->conn->prepare("INSERT INTO users (name,email,phone,address,role,is_active,salary,commission,commission_per_order,password,profile_pic,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())");
                $stmt->bind_param("sssssiiddss",$name,$email,$phone,$address,$role,$is_active,$salary,$commission,$commission_per_order,$hashed,$profile_pic);
                if ($stmt->execute()) $success = "User added successfully!";
                else $errors[] = "Failed to add user";
            }
        }
    }
}

// Handle delete
if (isset($_GET['delete'])) {
    $del_id = intval($_GET['delete']);
    $db->conn->query("DELETE FROM users WHERE id=$del_id");
    header("Location: users.php");
    exit;
}

// Handle activate/deactivate
if (isset($_GET['toggle'])) {
    $uid = intval($_GET['toggle']);
    $u = $db->conn->query("SELECT is_active FROM users WHERE id=$uid")->fetch_assoc();
    $new_status = $u['is_active'] ? 0 : 1;
    $db->conn->query("UPDATE users SET is_active=$new_status WHERE id=$uid");
    header("Location: users.php");
    exit;
}

// Fetch users
$users = $db->conn->query("SELECT * FROM users ORDER BY id DESC");

// Get user statistics
$total_users = $db->conn->query("SELECT COUNT(*) as total FROM users")->fetch_assoc()['total'];
$active_users = $db->conn->query("SELECT COUNT(*) as total FROM users WHERE is_active = 1")->fetch_assoc()['total'];
$admin_users = $db->conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'admin'")->fetch_assoc()['total'];
$moderator_users = $db->conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'moderator'")->fetch_assoc()['total'];

// Set page title
$page_title = "User Management - Ego Luck";
?>
<?php include '../includes/header.php'; ?>

<div class="container mx-auto px-4 py-6 max-w-6xl">
    <!-- Page Title -->

    <!-- User Stats Cards (Responsive) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white shadow rounded-lg p-4 text-center">
            <div class="text-gray-500 text-sm">Total Users</div>
            <div class="text-xl font-bold text-gray-800"><?= $total_users ?></div>
        </div>
        <div class="bg-white shadow rounded-lg p-4 text-center">
            <div class="text-gray-500 text-sm">Active Users</div>
            <div class="text-xl font-bold text-green-500"><?= $active_users ?></div>
        </div>
        <div class="bg-white shadow rounded-lg p-4 text-center">
            <div class="text-gray-500 text-sm">Admins</div>
            <div class="text-xl font-bold text-indigo-500"><?= $admin_users ?></div>
        </div>
        <div class="bg-white shadow rounded-lg p-4 text-center">
            <div class="text-gray-500 text-sm">Moderators</div>
            <div class="text-xl font-bold text-purple-500"><?= $moderator_users ?></div>
        </div>
    </div>

    <!-- Add New User Button -->
    <div class="mb-4 text-right">
        <button onclick="openUserModal()" class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg shadow text-sm md:text-base">Add New User</button>
    </div>

    <!-- Users List (Responsive Cards) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <?php while ($user = $users->fetch_assoc()): ?>
            <div class="bg-white shadow rounded-lg p-4 flex flex-col justify-between">
                <div class="flex items-center space-x-3 mb-3">
                    <?php if($user['profile_pic'] && file_exists('../'.$user['profile_pic'])): ?>
                        <img src="../<?= $user['profile_pic'] ?>" class="w-12 h-12 rounded-full object-cover">
                    <?php else: ?>
                        <div class="w-12 h-12 bg-gray-200 rounded-full flex items-center justify-center text-gray-400 text-sm">N/A</div>
                    <?php endif; ?>
                    <div class="flex-1">
                        <div class="font-semibold text-gray-800 text-sm md:text-base"><?= htmlspecialchars($user['name']) ?></div>
                        <div class="text-gray-500 text-xs md:text-sm"><?= htmlspecialchars($user['email']) ?></div>
                        <div class="text-gray-400 text-xs md:text-sm"><?= ucfirst($user['role']) ?> | Salary: <?= $user['salary'] ?> | Comm: <?= $user['commission'] ?></div>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <!-- Toggle Active -->
                    <a href="?toggle=<?= $user['id'] ?>" class="flex-1 text-center px-2 py-1 text-xs sm:text-sm rounded <?= $user['is_active'] ? 'bg-green-100 text-green-600' : 'bg-gray-100 text-gray-600' ?>">
                        <?= $user['is_active'] ? 'Active' : 'Inactive' ?>
                    </a>
                    <!-- Edit -->
                    <button onclick='editUser(<?= htmlspecialchars(json_encode($user), ENT_QUOTES) ?>)' class="flex-1 text-center px-2 py-1 text-xs sm:text-sm bg-blue-500 hover:bg-blue-600 text-white rounded">Edit</button>
                    <!-- Delete -->
                    <a href="?delete=<?= $user['id'] ?>" onclick="return confirm('Are you sure?')" class="flex-1 text-center px-2 py-1 text-xs sm:text-sm bg-red-500 hover:bg-red-600 text-white rounded">Delete</a>
                </div>
            </div>
        <?php endwhile; ?>
    </div>
</div>

<!-- Add/Edit User Modal -->
<div id="userModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center hidden z-50">
    <div class="bg-white rounded-lg shadow-lg w-full max-w-md p-6 relative">
        <button onclick="closeUserModal()" class="absolute top-2 right-2 text-gray-400 hover:text-gray-600 text-xl">&times;</button>
        <h2 class="text-lg font-bold mb-4">Add / Edit User</h2>
        <form method="POST" enctype="multipart/form-data" class="space-y-3">
            <input type="hidden" name="id" id="userId">
            <input type="text" name="name" id="userName" placeholder="Name" class="w-full border px-3 py-2 rounded-lg" required>
            <input type="email" name="email" id="userEmail" placeholder="Email" class="w-full border px-3 py-2 rounded-lg" required>
            <input type="text" name="phone" id="userPhone" placeholder="Phone" class="w-full border px-3 py-2 rounded-lg">
            <input type="text" name="address" id="userAddress" placeholder="Address" class="w-full border px-3 py-2 rounded-lg">
            <select name="role" id="userRole" class="w-full border px-3 py-2 rounded-lg">
                <option value="admin">Admin</option>
                <option value="user">Moderator</option>
                <option value="user">Staff</option>
            </select>
            <input type="number" name="salary" id="userSalary" placeholder="Salary" class="w-full border px-3 py-2 rounded-lg" step="0.01">
            <input type="number" name="commission" id="userCommission" placeholder="Commission" class="w-full border px-3 py-2 rounded-lg" step="0.01">
            <input type="number" name="commission_per_order" id="userCommissionPerOrder" placeholder="Commission per order" class="w-full border px-3 py-2 rounded-lg" step="0.01">
            <input type="password" name="password" id="userPassword" placeholder="Password" class="w-full border px-3 py-2 rounded-lg">
            <input type="file" name="profile_pic" id="userProfilePic" class="w-full text-sm text-gray-600">
            <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white py-2 rounded-lg">Save</button>
        </form>
    </div>
</div>

<script>
function openUserModal() {
    document.getElementById('userModal').classList.remove('hidden');
}
function closeUserModal() {
    document.getElementById('userModal').classList.add('hidden');
}
function editUser(user) {
    openUserModal();
    document.getElementById('userId').value = user.id;
    document.getElementById('userName').value = user.name;
    document.getElementById('userEmail').value = user.email;
    document.getElementById('userPhone').value = user.phone;
    document.getElementById('userAddress').value = user.address;
    document.getElementById('userRole').value = user.role;
    document.getElementById('userSalary').value = user.salary;
    document.getElementById('userCommission').value = user.commission;
    document.getElementById('userCommissionPerOrder').value = user.commission_per_order;
    document.getElementById('userPassword').value = '';
}
</script>

<?php include '../includes/footer.php'; ?>
