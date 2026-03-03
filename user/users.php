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

<!-- Stats Cards -->
<div class="row mb-4">
    <div class="col-xl-3 col-md-6">
        <div class="card stat-card border-left-primary">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <div class="text-label">Total Users</div>
                        <div class="value"><?php echo $total_users; ?></div>
                    </div>
                    <div class="icon text-primary">
                        <i class="fas fa-users"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card stat-card border-left-success">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <div class="text-label">Active Users</div>
                        <div class="value"><?php echo $active_users; ?></div>
                    </div>
                    <div class="icon text-success">
                        <i class="fas fa-user-check"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card stat-card border-left-warning">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <div class="text-label">Admins</div>
                        <div class="value"><?php echo $admin_users; ?></div>
                    </div>
                    <div class="icon text-warning">
                        <i class="fas fa-user-shield"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card stat-card border-left-info">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <div class="text-label">Moderators</div>
                        <div class="value"><?php echo $moderator_users; ?></div>
                    </div>
                    <div class="icon text-info">
                        <i class="fas fa-user-cog"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Users Table -->
<div class="content-card">
    <div class="card-header">
        <h2 class="card-title">All Users</h2>
        <button class="btn-add" data-bs-toggle="modal" data-bs-target="#userModal" onclick="openUserModal()">
            <i class="fas fa-plus"></i> Add User
        </button>
    </div>
    
    <!-- Alerts -->
    <?php if ($errors): ?>
        <div class="alert alert-danger m-3">
            <?php foreach($errors as $e) echo "<div><i class='fas fa-exclamation-circle me-2'></i>$e</div>"; ?>
        </div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success m-3">
            <i class="fas fa-check-circle me-2"></i><?= $success ?>
        </div>
    <?php endif; ?>
    
    <div class="card-body">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Profile</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Salary</th>
                        <th>Commission</th>
                        <th>Comm/Order</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($u = $users->fetch_assoc()): 
                        $status_class = $u['is_active'] ? 'status-active' : 'status-inactive';
                        $role_class = 'role-' . $u['role'];
                    ?>
                        <tr>
                            <td>
                                <?php if(!empty($u['profile_pic'])): ?>
                                    <img src="../<?= $u['profile_pic'] ?>" class="user-avatar" alt="Profile">
                                <?php else: ?>
                                    <div class="user-avatar-placeholder">
                                        <i class="fas fa-user"></i>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><strong><?= htmlspecialchars($u['name']) ?></strong></td>
                            <td><?= htmlspecialchars($u['email']) ?></td>
                            <td><?= htmlspecialchars($u['phone']) ?></td>
                            <td>
                                <span class="role-badge <?= $role_class ?>">
                                    <?= ucfirst($u['role']) ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge <?= $status_class ?>">
                                    <?= $u['is_active'] ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>
                            <td><strong>৳<?= number_format($u['salary'],2) ?></strong></td>
                            <td>৳<?= number_format($u['commission'],2) ?></td>
                            <td>৳<?= number_format($u['commission_per_order'],2) ?></td>
                            <td>
                                <div class="action-btns">
                                    <button class="action-btn btn-edit" data-bs-toggle="modal" data-bs-target="#userModal"
                                        onclick="openUserModal(<?= $u['id'] ?>,'<?= addslashes($u['name']) ?>','<?= $u['email'] ?>','<?= $u['phone'] ?>','<?= addslashes($u['address']) ?>','<?= $u['role'] ?>','<?= $u['is_active'] ?>','<?= $u['salary'] ?>','<?= $u['commission'] ?>','<?= $u['commission_per_order'] ?>')">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    <a href="?toggle=<?= $u['id'] ?>" class="action-btn btn-toggle">
                                        <i class="fas fa-power-off"></i> <?= $u['is_active'] ? 'Deactivate' : 'Activate' ?>
                                    </a>
                                    <a href="?delete=<?= $u['id'] ?>" class="action-btn btn-delete" onclick="return confirm('Are you sure you want to delete this user?')">
                                        <i class="fas fa-trash"></i> Delete
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- User Modal -->
<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Add User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="user_id">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Name</label>
                            <input type="text" name="name" id="name" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" id="email" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" id="phone" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Address</label>
                            <input type="text" name="address" id="address" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Role</label>
                            <select name="role" id="role" class="form-select">
                                <option value="admin">Admin</option>
                                <option value="moderator">Moderator</option>
                                <option value="user">User</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <div class="form-check form-switch mt-4">
                                <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1">
                                <label class="form-check-label" for="is_active">Account Active</label>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Salary</label>
                            <input type="number" step="0.01" name="salary" id="salary" class="form-control" value="0">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Commission</label>
                            <input type="number" step="0.01" name="commission" id="commission" class="form-control" value="0">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Commission/Order</label>
                            <input type="number" step="0.01" name="commission_per_order" id="commission_per_order" class="form-control" value="0">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" placeholder="Leave blank to keep current">
                            <small class="text-muted">Required for new users</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Profile Picture</label>
                            <input type="file" name="profile_pic" class="form-control" accept="image/*">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">Save User</button>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* Additional Styles for User Management */
.stat-card {
    background: var(--card-bg);
    border-radius: 12px;
    padding: 1.5rem;
    box-shadow: var(--shadow);
    transition: transform 0.3s ease;
    border-left: 4px solid;
    margin-bottom: 1.5rem;
}

.stat-card:hover {
    transform: translateY(-5px);
}

.stat-card .text-label {
    font-size: 0.875rem;
    color: var(--text-secondary);
    font-weight: 500;
    margin-bottom: 0.25rem;
}

.stat-card .value {
    font-size: 1.75rem;
    font-weight: 700;
    margin-bottom: 0.25rem;
}

.stat-card .icon {
    font-size: 1.5rem;
    opacity: 0.8;
}

.border-left-primary { border-left-color: var(--primary) !important; }
.border-left-success { border-left-color: var(--success) !important; }
.border-left-warning { border-left-color: var(--warning) !important; }
.border-left-info { border-left-color: var(--info) !important; }

.user-avatar {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid var(--border);
}

.user-avatar-placeholder {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    background: var(--gradient-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 1.25rem;
}

.status-badge {
    padding: 0.5rem 1rem;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 500;
    text-transform: capitalize;
}

.status-active { background: rgba(16, 185, 129, 0.1); color: var(--success); }
.status-inactive { background: rgba(100, 116, 139, 0.1); color: var(--secondary); }

.role-badge {
    padding: 0.5rem 1rem;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 500;
    text-transform: capitalize;
}

.role-admin { background: rgba(139, 95, 191, 0.1); color: var(--primary); }
.role-moderator { background: rgba(59, 130, 246, 0.1); color: var(--info); }
.role-user { background: rgba(100, 116, 139, 0.1); color: var(--secondary); }

.action-btn {
    padding: 0.5rem 1rem;
    border: none;
    border-radius: 6px;
    font-size: 0.875rem;
    font-weight: 500;
    transition: all 0.3s ease;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    cursor: pointer;
}

.btn-edit {
    background: rgba(59, 130, 246, 0.1);
    color: var(--info);
}

.btn-edit:hover {
    background: var(--info);
    color: white;
}

.btn-toggle {
    background: rgba(245, 158, 11, 0.1);
    color: var(--warning);
}

.btn-toggle:hover {
    background: var(--warning);
    color: white;
}

.btn-delete {
    background: rgba(239, 68, 68, 0.1);
    color: var(--danger);
}

.btn-delete:hover {
    background: var(--danger);
    color: white;
}

.btn-add {
    background: var(--primary);
    color: white;
    padding: 0.75rem 1.5rem;
    border-radius: 8px;
    font-weight: 500;
    transition: all 0.3s ease;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    border: none;
}

.btn-add:hover {
    background: var(--primary-dark);
    transform: translateY(-2px);
    color: white;
}

.action-btns {
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.table th {
    background: var(--light);
    border-bottom: 2px solid var(--border);
    padding: 1rem 0.75rem;
    font-weight: 600;
    color: var(--text-secondary);
    white-space: nowrap;
}

.table td {
    padding: 1rem 0.75rem;
    vertical-align: middle;
    border-bottom: 1px solid var(--border);
}

@media (max-width: 768px) {
    .action-btns {
        flex-direction: column;
    }
    
    .action-btn {
        width: 100%;
        justify-content: center;
    }
    
    .stat-card {
        margin-bottom: 1rem;
    }
}
</style>

<script>
function openUserModal(id=0,name='',email='',phone='',address='',role='user',is_active=1,salary=0,commission=0,commission_per_order=0){
    document.getElementById('modalTitle').innerText = id ? 'Edit User' : 'Add User';
    document.getElementById('user_id').value = id;
    document.getElementById('name').value = name;
    document.getElementById('email').value = email;
    document.getElementById('phone').value = phone;
    document.getElementById('address').value = address;
    document.getElementById('role').value = role;
    document.getElementById('is_active').checked = is_active==1 ? true : false;
    document.getElementById('salary').value = salary;
    document.getElementById('commission').value = commission;
    document.getElementById('commission_per_order').value = commission_per_order;
    
    // Clear password field when editing
    if (id) {
        document.querySelector('input[name="password"]').value = '';
    }
}
</script>

<?php include '../includes/footer.php'; ?>