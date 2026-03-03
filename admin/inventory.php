<?php
require_once '../config/init.php';
requireAdmin();

$errors = [];
$success = '';

// Handle Add Product
if (isset($_POST['add_product'])) {
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $price = floatval($_POST['price']);
    $cost_price = floatval($_POST['cost_price']);
    $stock_quantity = intval($_POST['stock_quantity']);
    $min_stock_level = intval($_POST['min_stock_level']);
    $category = trim($_POST['category']);
    $brand = trim($_POST['brand']);
    $size = trim($_POST['size']);
    $color = trim($_POST['color']);
    $material = trim($_POST['material']);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $is_featured = isset($_POST['is_featured']) ? 1 : 0;

    // Handle image upload
    $image_path = null;
    if (!empty($_FILES['product_image']['name'])) {
        $allowed = ['jpg','jpeg','png','gif','webp'];
        $ext = strtolower(pathinfo($_FILES['product_image']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed)) {
            $errors[] = "Invalid image format. Allowed: JPG, PNG, GIF, WEBP";
        } else {
            $image_name = uniqid() . '.' . $ext;
            $image_path = 'uploads/products/' . $image_name;
            if (!move_uploaded_file($_FILES['product_image']['tmp_name'], '../' . $image_path)) {
                $errors[] = "Failed to upload image";
            }
        }
    }

    if (empty($errors)) {
        $stmt = $db->conn->prepare("INSERT INTO products (name, description, price, cost_price, stock_quantity, min_stock_level, category, brand, size, color, material, image_path, is_active, is_featured, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("ssddiissssssii", $name, $description, $price, $cost_price, $stock_quantity, $min_stock_level, $category, $brand, $size, $color, $material, $image_path, $is_active, $is_featured);
        
        if ($stmt->execute()) {
            $success = "Product added successfully!";
        } else {
            $errors[] = "Failed to add product";
        }
    }
}

// Handle Update Product
if (isset($_POST['update_product'])) {
    $product_id = intval($_POST['product_id']);
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $price = floatval($_POST['price']);
    $cost_price = floatval($_POST['cost_price']);
    $stock_quantity = intval($_POST['stock_quantity']);
    $min_stock_level = intval($_POST['min_stock_level']);
    $category = trim($_POST['category']);
    $brand = trim($_POST['brand']);
    $size = trim($_POST['size']);
    $color = trim($_POST['color']);
    $material = trim($_POST['material']);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $is_featured = isset($_POST['is_featured']) ? 1 : 0;

    // Handle image upload
    $image_path = $_POST['current_image'] ?? null;
    if (!empty($_FILES['product_image']['name'])) {
        $allowed = ['jpg','jpeg','png','gif','webp'];
        $ext = strtolower(pathinfo($_FILES['product_image']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed)) {
            $errors[] = "Invalid image format. Allowed: JPG, PNG, GIF, WEBP";
        } else {
            $image_name = uniqid() . '.' . $ext;
            $image_path = 'uploads/products/' . $image_name;
            if (!move_uploaded_file($_FILES['product_image']['tmp_name'], '../' . $image_path)) {
                $errors[] = "Failed to upload image";
            }
        }
    }

    if (empty($errors)) {
        $stmt = $db->conn->prepare("UPDATE products SET name=?, description=?, price=?, cost_price=?, stock_quantity=?, min_stock_level=?, category=?, brand=?, size=?, color=?, material=?, image_path=?, is_active=?, is_featured=? WHERE id=?");
        $stmt->bind_param("ssddiissssssiii", $name, $description, $price, $cost_price, $stock_quantity, $min_stock_level, $category, $brand, $size, $color, $material, $image_path, $is_active, $is_featured, $product_id);
        
        if ($stmt->execute()) {
            $success = "Product updated successfully!";
        } else {
            $errors[] = "Failed to update product";
        }
    }
}

// Handle Delete Product
if (isset($_GET['delete_product'])) {
    $product_id = intval($_GET['delete_product']);
    
    // Check if product has orders
    $check_result = $db->conn->query("SELECT COUNT(*) as order_count FROM order_items WHERE product_id = $product_id");
    $check_data = $check_result->fetch_assoc();
    
    if ($check_data['order_count'] > 0) {
        $errors[] = "Cannot delete product. It is associated with existing orders.";
    } else {
        $db->conn->query("DELETE FROM products WHERE id = $product_id");
        $success = "Product deleted successfully!";
    }
}

// Handle Toggle Status
if (isset($_GET['toggle_status'])) {
    $product_id = intval($_GET['toggle_status']);
    
    $result = $db->conn->query("SELECT is_active FROM products WHERE id = $product_id");
    $product = $result->fetch_assoc();
    $new_status = $product['is_active'] ? 0 : 1;
    
    $db->conn->query("UPDATE products SET is_active = $new_status WHERE id = $product_id");
    $success = "Product status updated successfully!";
}

// Handle Stock Update
if (isset($_POST['update_stock'])) {
    $product_id = intval($_POST['product_id']);
    $new_stock = intval($_POST['stock_quantity']);
    $reason = trim($_POST['reason']);
    
    // Get current stock
    $current_result = $db->conn->query("SELECT stock_quantity FROM products WHERE id = $product_id");
    $current_data = $current_result->fetch_assoc();
    $current_stock = $current_data['stock_quantity'];
    $difference = $new_stock - $current_stock;
    
    $stmt = $db->conn->prepare("UPDATE products SET stock_quantity = ? WHERE id = ?");
    $stmt->bind_param("ii", $new_stock, $product_id);
    
    if ($stmt->execute()) {
        // Log stock adjustment
        $log_stmt = $db->conn->prepare("INSERT INTO stock_adjustments (product_id, previous_stock, new_stock, difference, reason, adjusted_by, adjusted_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $log_stmt->bind_param("iiiisi", $product_id, $current_stock, $new_stock, $difference, $reason, $_SESSION['user_id']);
        $log_stmt->execute();
        
        $success = "Stock updated successfully!";
    } else {
        $errors[] = "Failed to update stock";
    }
}

// Get inventory statistics
$total_products = $db->conn->query("SELECT COUNT(*) as total FROM products")->fetch_assoc()['total'];
$active_products = $db->conn->query("SELECT COUNT(*) as total FROM products WHERE is_active = TRUE")->fetch_assoc()['total'];
$low_stock_products = $db->conn->query("SELECT COUNT(*) as total FROM products WHERE stock_quantity <= min_stock_level AND is_active = TRUE")->fetch_assoc()['total'];
$out_of_stock_products = $db->conn->query("SELECT COUNT(*) as total FROM products WHERE stock_quantity = 0 AND is_active = TRUE")->fetch_assoc()['total'];
$total_inventory_value = $db->conn->query("SELECT SUM(stock_quantity * cost_price) as total FROM products WHERE is_active = TRUE")->fetch_assoc()['total'];

// Get all products with categories and brands
$products = $db->conn->query("
    SELECT p.*, 
           COUNT(oi.id) as order_count,
           SUM(oi.quantity) as total_sold
    FROM products p 
    LEFT JOIN order_items oi ON p.id = oi.product_id 
    GROUP BY p.id 
    ORDER BY p.created_at DESC
");

// Get unique categories and brands for filters
$categories = $db->conn->query("SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category != '' ORDER BY category");
$brands = $db->conn->query("SELECT DISTINCT brand FROM products WHERE brand IS NOT NULL AND brand != '' ORDER BY brand");

// Set page title
$page_title = "Inventory Management - Ego Luck";
?>

<?php include '../includes/header.php'; ?>

<!-- Stats Cards -->
<div class="row mb-4">
    <div class="col-xl-3 col-md-6">
        <div class="card stat-card border-left-primary">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <div>
                        <div class="text-label">Total Products</div>
                        <div class="value"><?php echo $total_products; ?></div>
                    </div>
                    <div class="icon text-primary">
                        <i class="fas fa-cubes"></i>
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
                        <div class="text-label">Active Products</div>
                        <div class="value"><?php echo $active_products; ?></div>
                    </div>
                    <div class="icon text-success">
                        <i class="fas fa-check-circle"></i>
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
                        <div class="text-label">Low Stock</div>
                        <div class="value"><?php echo $low_stock_products; ?></div>
                    </div>
                    <div class="icon text-warning">
                        <i class="fas fa-exclamation-triangle"></i>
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
                        <div class="text-label">Inventory Value</div>
                        <div class="value">৳<?php echo number_format($total_inventory_value ?: 0, 2); ?></div>
                    </div>
                    <div class="icon text-info">
                        <i class="fas fa-dollar-sign"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Alerts -->
<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach($errors as $e) echo "<div><i class='fas fa-exclamation-circle me-2'></i>$e</div>"; ?>
    </div>
<?php endif; ?>
<?php if ($success): ?>
    <div class="alert alert-success">
        <i class="fas fa-check-circle me-2"></i><?= $success ?>
    </div>
<?php endif; ?>

<!-- Quick Actions -->
<div class="content-card mb-4">
    <div class="card-header">
        <h2 class="card-title">Quick Actions</h2>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <button class="btn-add w-100" data-bs-toggle="modal" data-bs-target="#addProductModal">
                    <i class="fas fa-plus"></i> Add New Product
                </button>
            </div>
            <div class="col-md-4">
                <a href="#low-stock" class="action-btn btn-warning w-100">
                    <i class="fas fa-exclamation-triangle"></i> View Low Stock
                </a>
            </div>
            <div class="col-md-4">
                <button class="action-btn btn-info w-100" data-bs-toggle="modal" data-bs-target="#bulkUpdateModal">
                    <i class="fas fa-sync-alt"></i> Bulk Stock Update
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="content-card mb-4">
    <div class="card-header">
        <h2 class="card-title">Product Filters</h2>
    </div>
    <div class="card-body">
        <form method="GET" id="filterForm">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Category</label>
                    <select class="form-select" name="category" onchange="document.getElementById('filterForm').submit()">
                        <option value="">All Categories</option>
                        <?php while ($cat = $categories->fetch_assoc()): ?>
                            <option value="<?php echo $cat['category']; ?>" <?php echo isset($_GET['category']) && $_GET['category'] == $cat['category'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat['category']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Brand</label>
                    <select class="form-select" name="brand" onchange="document.getElementById('filterForm').submit()">
                        <option value="">All Brands</option>
                        <?php while ($brand = $brands->fetch_assoc()): ?>
                            <option value="<?php echo $brand['brand']; ?>" <?php echo isset($_GET['brand']) && $_GET['brand'] == $brand['brand'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($brand['brand']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Stock Status</label>
                    <select class="form-select" name="stock_status" onchange="document.getElementById('filterForm').submit()">
                        <option value="">All Stock</option>
                        <option value="low" <?php echo isset($_GET['stock_status']) && $_GET['stock_status'] == 'low' ? 'selected' : ''; ?>>Low Stock</option>
                        <option value="out" <?php echo isset($_GET['stock_status']) && $_GET['stock_status'] == 'out' ? 'selected' : ''; ?>>Out of Stock</option>
                        <option value="in_stock" <?php echo isset($_GET['stock_status']) && $_GET['stock_status'] == 'in_stock' ? 'selected' : ''; ?>>In Stock</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Status</label>
                    <select class="form-select" name="status" onchange="document.getElementById('filterForm').submit()">
                        <option value="">All Status</option>
                        <option value="active" <?php echo isset($_GET['status']) && $_GET['status'] == 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="inactive" <?php echo isset($_GET['status']) && $_GET['status'] == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Products Table -->
<div class="content-card">
    <div class="card-header">
        <h2 class="card-title">Product Inventory</h2>
        <div class="text-muted">Showing <?php echo $products->num_rows; ?> products</div>
    </div>
    
    <div class="card-body">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Stock</th>
                        <th>Status</th>
                        <th>Sales</th>
                        <th>Last Updated</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    if ($products->num_rows > 0):
                        while ($product = $products->fetch_assoc()):
                            $stock_class = '';
                            if ($product['stock_quantity'] == 0) {
                                $stock_class = 'stock-out';
                            } elseif ($product['stock_quantity'] <= $product['min_stock_level']) {
                                $stock_class = 'stock-low';
                            }
                    ?>
                        <tr id="product-<?php echo $product['id']; ?>">
                            <td>
                                <div class="d-flex align-items-center">
                                    <div class="product-image me-3">
                                        <?php if (!empty($product['image_path'])): ?>
                                            <img src="../<?php echo $product['image_path']; ?>" alt="<?php echo htmlspecialchars($product['name']); ?>" class="product-img">
                                        <?php else: ?>
                                            <div class="product-img-placeholder">
                                                <i class="fas fa-shoe-prints"></i>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <strong><?php echo htmlspecialchars($product['name']); ?></strong>
                                        <?php if ($product['is_featured']): ?>
                                            <span class="badge bg-warning ms-2">Featured</span>
                                        <?php endif; ?>
                                        <div class="text-muted small">
                                            <?php if (!empty($product['brand'])): ?>
                                                <?php echo htmlspecialchars($product['brand']); ?> •
                                            <?php endif; ?>
                                            <?php if (!empty($product['size'])): ?>
                                                Size: <?php echo htmlspecialchars($product['size']); ?> •
                                            <?php endif; ?>
                                            <?php if (!empty($product['color'])): ?>
                                                Color: <?php echo htmlspecialchars($product['color']); ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="category-badge"><?php echo htmlspecialchars($product['category'] ?: 'Uncategorized'); ?></span>
                            </td>
                            <td>
                                <div class="price-info">
                                    <div class="selling-price">৳<?php echo number_format($product['price'], 2); ?></div>
                                    <?php if ($product['cost_price'] > 0): ?>
                                        <div class="cost-price text-muted small">Cost: ৳<?php echo number_format($product['cost_price'], 2); ?></div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="stock-info <?php echo $stock_class; ?>">
                                    <div class="stock-quantity"><?php echo $product['stock_quantity']; ?></div>
                                    <div class="stock-level">
                                        <?php if ($product['stock_quantity'] == 0): ?>
                                            <span class="text-danger">Out of Stock</span>
                                        <?php elseif ($product['stock_quantity'] <= $product['min_stock_level']): ?>
                                            <span class="text-warning">Low Stock</span>
                                        <?php else: ?>
                                            <span class="text-success">In Stock</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($product['min_stock_level'] > 0): ?>
                                        <div class="min-stock small text-muted">Min: <?php echo $product['min_stock_level']; ?></div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge <?php echo $product['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                    <i class="fas fa-<?php echo $product['is_active'] ? 'check' : 'times'; ?> me-1"></i>
                                    <?php echo $product['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                            </td>
                            <td>
                                <div class="sales-info text-center">
                                    <div class="total-sold"><?php echo $product['total_sold'] ?: 0; ?></div>
                                    <small class="text-muted">sold</small>
                                </div>
                            </td>
                            <td>
                                <small class="text-muted">
                                    <?php 
                                    if ($product['updated_at'] && $product['updated_at'] != '0000-00-00 00:00:00') {
                                        echo date('M j, Y', strtotime($product['updated_at']));
                                    } else {
                                        echo date('M j, Y', strtotime($product['created_at']));
                                    }
                                    ?>
                                </small>
                            </td>
                            <td>
                                <div class="action-btns">
                                    <button class="action-btn btn-edit" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#editProductModal<?php echo $product['id']; ?>">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    
                                    <button class="action-btn btn-info" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#stockModal<?php echo $product['id']; ?>">
                                        <i class="fas fa-box"></i> Stock
                                    </button>
                                    
                                    <a href="inventory.php?toggle_status=<?php echo $product['id']; ?>" 
                                       class="action-btn <?php echo $product['is_active'] ? 'btn-warning' : 'btn-success'; ?>">
                                        <i class="fas fa-<?php echo $product['is_active'] ? 'times' : 'check'; ?>"></i>
                                        <?php echo $product['is_active'] ? 'Deactivate' : 'Activate'; ?>
                                    </a>
                                    
                                    <a href="inventory.php?delete_product=<?php echo $product['id']; ?>" 
                                       class="action-btn btn-delete"
                                       onclick="return confirm('Are you sure you want to delete <?php echo htmlspecialchars($product['name']); ?>?')">
                                        <i class="fas fa-trash"></i> Delete
                                    </a>
                                </div>
                            </td>
                        </tr>

                        <!-- Edit Product Modal -->
                        <div class="modal fade" id="editProductModal<?php echo $product['id']; ?>" tabindex="-1">
                            <div class="modal-dialog modal-lg">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Edit Product: <?php echo htmlspecialchars($product['name']); ?></h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <form method="POST" enctype="multipart/form-data">
                                        <div class="modal-body">
                                            <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                            <input type="hidden" name="current_image" value="<?php echo $product['image_path']; ?>">
                                            <div class="row">
                                                <div class="col-md-6 mb-3">
                                                    <label class="form-label">Product Name</label>
                                                    <input type="text" class="form-control" name="name" value="<?php echo htmlspecialchars($product['name']); ?>" required>
                                                </div>
                                                <div class="col-md-6 mb-3">
                                                    <label class="form-label">Category</label>
                                                    <input type="text" class="form-control" name="category" value="<?php echo htmlspecialchars($product['category']); ?>" placeholder="e.g., Heels, Flats, Boots">
                                                </div>
                                            </div>
                                            
                                            <div class="mb-3">
                                                <label class="form-label">Description</label>
                                                <textarea class="form-control" name="description" rows="3"><?php echo htmlspecialchars($product['description']); ?></textarea>
                                            </div>
                                            
                                            <div class="row">
                                                <div class="col-md-4 mb-3">
                                                    <label class="form-label">Selling Price (৳)</label>
                                                    <input type="number" step="0.01" class="form-control" name="price" value="<?php echo $product['price']; ?>" required min="0">
                                                </div>
                                                <div class="col-md-4 mb-3">
                                                    <label class="form-label">Cost Price (৳)</label>
                                                    <input type="number" step="0.01" class="form-control" name="cost_price" value="<?php echo $product['cost_price']; ?>" min="0">
                                                </div>
                                                <div class="col-md-4 mb-3">
                                                    <label class="form-label">Brand</label>
                                                    <input type="text" class="form-control" name="brand" value="<?php echo htmlspecialchars($product['brand']); ?>">
                                                </div>
                                            </div>
                                            
                                            <div class="row">
                                                <div class="col-md-3 mb-3">
                                                    <label class="form-label">Size</label>
                                                    <input type="text" class="form-control" name="size" value="<?php echo htmlspecialchars($product['size']); ?>" placeholder="e.g., 38, M, L">
                                                </div>
                                                <div class="col-md-3 mb-3">
                                                    <label class="form-label">Color</label>
                                                    <input type="text" class="form-control" name="color" value="<?php echo htmlspecialchars($product['color']); ?>">
                                                </div>
                                                <div class="col-md-3 mb-3">
                                                    <label class="form-label">Material</label>
                                                    <input type="text" class="form-control" name="material" value="<?php echo htmlspecialchars($product['material']); ?>">
                                                </div>
                                                <div class="col-md-3 mb-3">
                                                    <label class="form-label">Current Stock</label>
                                                    <input type="number" class="form-control" value="<?php echo $product['stock_quantity']; ?>" readonly>
                                                </div>
                                            </div>
                                            
                                            <div class="row">
                                                <div class="col-md-6 mb-3">
                                                    <label class="form-label">Minimum Stock Level</label>
                                                    <input type="number" class="form-control" name="min_stock_level" value="<?php echo $product['min_stock_level']; ?>" min="0">
                                                </div>
                                                <div class="col-md-6 mb-3">
                                                    <label class="form-label">Product Image</label>
                                                    <input type="file" class="form-control" name="product_image" accept="image/*">
                                                    <?php if (!empty($product['image_path'])): ?>
                                                        <small class="text-muted">Current: <?php echo basename($product['image_path']); ?></small>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            
                                            <div class="row">
                                                <div class="col-md-6 mb-3">
                                                    <div class="form-check form-switch">
                                                        <input class="form-check-input" type="checkbox" name="is_active" 
                                                               id="is_active_<?php echo $product['id']; ?>" 
                                                               <?php echo $product['is_active'] ? 'checked' : ''; ?>>
                                                        <label class="form-check-label" for="is_active_<?php echo $product['id']; ?>">
                                                            Active Product
                                                        </label>
                                                    </div>
                                                </div>
                                                <div class="col-md-6 mb-3">
                                                    <div class="form-check form-switch">
                                                        <input class="form-check-input" type="checkbox" name="is_featured" 
                                                               id="is_featured_<?php echo $product['id']; ?>" 
                                                               <?php echo $product['is_featured'] ? 'checked' : ''; ?>>
                                                        <label class="form-check-label" for="is_featured_<?php echo $product['id']; ?>">
                                                            Featured Product
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" name="update_product" class="btn btn-primary">Update Product</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Stock Update Modal -->
                        <div class="modal fade" id="stockModal<?php echo $product['id']; ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Update Stock: <?php echo htmlspecialchars($product['name']); ?></h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <form method="POST">
                                        <div class="modal-body">
                                            <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                            
                                            <div class="mb-3">
                                                <label class="form-label">Current Stock</label>
                                                <input type="number" class="form-control" value="<?php echo $product['stock_quantity']; ?>" readonly>
                                            </div>
                                            
                                            <div class="mb-3">
                                                <label class="form-label">New Stock Quantity</label>
                                                <input type="number" class="form-control" name="stock_quantity" value="<?php echo $product['stock_quantity']; ?>" min="0" required>
                                            </div>
                                            
                                            <div class="mb-3">
                                                <label class="form-label">Reason for Adjustment</label>
                                                <select class="form-select" name="reason" required>
                                                    <option value="">Select Reason</option>
                                                    <option value="restock">Restock from Supplier</option>
                                                    <option value="return">Customer Return</option>
                                                    <option value="damaged">Damaged Goods</option>
                                                    <option value="lost">Lost Inventory</option>
                                                    <option value="correction">Stock Correction</option>
                                                    <option value="other">Other</option>
                                                </select>
                                            </div>
                                            
                                            <div class="alert alert-info">
                                                <i class="fas fa-info-circle"></i>
                                                This adjustment will be logged for inventory tracking.
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" name="update_stock" class="btn btn-primary">Update Stock</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php
                        endwhile;
                    else:
                    ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-5">
                                <div class="empty-state">
                                    <i class="fas fa-cubes fa-3x mb-3"></i>
                                    <h5>No Products Found</h5>
                                    <p class="text-muted">Add your first product to get started</p>
                                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addProductModal">
                                        <i class="fas fa-plus me-2"></i>Add First Product
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add Product Modal -->
<div class="modal fade" id="addProductModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Product</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Product Name</label>
                            <input type="text" class="form-control" name="name" required placeholder="Enter product name">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Category</label>
                            <input type="text" class="form-control" name="category" placeholder="e.g., Heels, Flats, Boots">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="3" placeholder="Product description"></textarea>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Selling Price (৳)</label>
                            <input type="number" step="0.01" class="form-control" name="price" required min="0" placeholder="0.00">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Cost Price (৳)</label>
                            <input type="number" step="0.01" class="form-control" name="cost_price" min="0" placeholder="0.00">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Brand</label>
                            <input type="text" class="form-control" name="brand" placeholder="Brand name">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Initial Stock</label>
                            <input type="number" class="form-control" name="stock_quantity" value="0" min="0" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Minimum Stock Level</label>
                            <input type="number" class="form-control" name="min_stock_level" value="5" min="0">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Size</label>
                            <input type="text" class="form-control" name="size" placeholder="e.g., 38, M, L">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Color</label>
                            <input type="text" class="form-control" name="color" placeholder="Color">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Material</label>
                            <input type="text" class="form-control" name="material" placeholder="e.g., Leather, Synthetic">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Product Image</label>
                            <input type="file" class="form-control" name="product_image" accept="image/*">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_active" id="is_active_new" checked>
                                <label class="form-check-label" for="is_active_new">
                                    Active Product
                                </label>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_featured" id="is_featured_new">
                                <label class="form-check-label" for="is_featured_new">
                                    Featured Product
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_product" class="btn btn-primary">Add Product</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* Additional Styles for Inventory Management */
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

.product-image {
    width: 60px;
    height: 60px;
}

.product-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 8px;
}

.product-img-placeholder {
    width: 100%;
    height: 100%;
    background: var(--gradient-primary);
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
}

.category-badge {
    background: rgba(139, 95, 191, 0.1);
    color: var(--primary);
    padding: 0.25rem 0.75rem;
    border-radius: 15px;
    font-size: 0.75rem;
    font-weight: 500;
}

.price-info .selling-price {
    font-weight: 700;
    font-size: 1.1rem;
    color: var(--success);
}

.price-info .cost-price {
    font-size: 0.8rem;
}

.stock-info {
    text-align: center;
}

.stock-info.stock-out {
    color: var(--danger);
}

.stock-info.stock-low {
    color: var(--warning);
}

.stock-quantity {
    font-size: 1.25rem;
    font-weight: 700;
}

.stock-level {
    font-size: 0.8rem;
    font-weight: 500;
}

.min-stock {
    font-size: 0.7rem;
}

.sales-info .total-sold {
    font-size: 1.1rem;
    font-weight: 700;
    color: var(--primary);
}

.status-badge {
    padding: 0.5rem 1rem;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 500;
    text-transform: capitalize;
    display: inline-flex;
    align-items: center;
}

.status-active { 
    background: rgba(16, 185, 129, 0.1); 
    color: var(--success); 
}

.status-inactive { 
    background: rgba(100, 116, 139, 0.1); 
    color: var(--secondary); 
}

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

.btn-info {
    background: rgba(139, 95, 191, 0.1);
    color: var(--primary);
}

.btn-info:hover {
    background: var(--primary);
    color: white;
}

.btn-warning {
    background: rgba(245, 158, 11, 0.1);
    color: var(--warning);
}

.btn-warning:hover {
    background: var(--warning);
    color: white;
}

.btn-success {
    background: rgba(16, 185, 129, 0.1);
    color: var(--success);
}

.btn-success:hover {
    background: var(--success);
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

.empty-state {
    padding: 2rem;
    text-align: center;
}

.empty-state i {
    color: var(--text-secondary);
    margin-bottom: 1rem;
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
    
    .product-image {
        width: 50px;
        height: 50px;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Auto-focus on first input in modals
    const modals = document.querySelectorAll('.modal');
    modals.forEach(modal => {
        modal.addEventListener('shown.bs.modal', function() {
            const input = this.querySelector('input[type="text"]');
            if (input) input.focus();
        });
    });
    
    // Auto-close alerts after 5 seconds
    setTimeout(function() {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);
    
    // Highlight low stock products
    const lowStockProducts = document.querySelectorAll('.stock-low, .stock-out');
    lowStockProducts.forEach(product => {
        product.closest('tr').style.backgroundColor = 'rgba(245, 158, 11, 0.05)';
    });
});
</script>

<?php include '../includes/footer.php'; ?>