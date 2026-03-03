<?php
require_once '../config/init.php';
requireLogin();

$page_title = "Pre Order Analytics";
$active_menu = "pre_orders";

// Get filter parameters
$product_filter = isset($_GET['product']) ? intval($_GET['product']) : 0;
$size_filter = isset($_GET['size']) ? $_GET['size'] : '';
$color_filter = isset($_GET['color']) ? $_GET['color'] : '';
$sku_filter = isset($_GET['sku']) ? $_GET['sku'] : '';

// Get all products for dropdown
$products_query = "SELECT id, name, sku FROM products WHERE status = 'active' ORDER BY name";
$products_result = $db->conn->query($products_query);

// Get unique sizes and colors
$variants_query = "SELECT DISTINCT size, color FROM product_variants WHERE size IS NOT NULL OR color IS NOT NULL ORDER BY size, color";
$variants_result = $db->conn->query($variants_query);
$sizes = [];
$colors = [];
while ($variant = $variants_result->fetch_assoc()) {
    if ($variant['size']) $sizes[] = $variant['size'];
    if ($variant['color']) $colors[] = $variant['color'];
}
$sizes = array_unique($sizes);
$colors = array_unique($colors);

// Build main query for pre-order summary
$query = "SELECT 
            p.id as product_id,
            p.name as product_name,
            p.sku as product_sku,
            p.image_path,
            pv.id as variant_id,
            pv.size,
            pv.color,
            p.sku as variant_sku,
            p.price,
            pv.stock,
            COUNT(o.id) as pre_order_count,
            SUM(oi.quantity) as total_pre_order_pairs,
            GROUP_CONCAT(DISTINCT o.order_number SEPARATOR ', ') as order_numbers
          FROM products p
          LEFT JOIN product_variants pv ON p.id = pv.product_id
          LEFT JOIN order_items oi ON pv.id = oi.variant_id
          LEFT JOIN orders o ON oi.order_id = o.id AND o.status = 'pre_order'
          WHERE p.status = 'active'";

$conditions = [];
if ($product_filter > 0) {
    $conditions[] = "p.id = $product_filter";
}
if (!empty($size_filter)) {
    $conditions[] = "pv.size = '" . $db->conn->real_escape_string($size_filter) . "'";
}
if (!empty($color_filter)) {
    $conditions[] = "pv.color = '" . $db->conn->real_escape_string($color_filter) . "'";
}
if (!empty($sku_filter)) {
    $conditions[] = "(p.sku LIKE '%" . $db->conn->real_escape_string($sku_filter) . "%' OR 
                     p.sku LIKE '%" . $db->conn->real_escape_string($sku_filter) . "%')";
}

if (!empty($conditions)) {
    $query .= " AND " . implode(" AND ", $conditions);
}

$query .= " GROUP BY p.id, pv.id
            ORDER BY total_pre_order_pairs DESC, p.name, pv.size, pv.color";

$result = $db->conn->query($query);

// Get overall statistics
$stats_query = "SELECT 
                  COUNT(DISTINCT o.id) as total_pre_orders,
                  COUNT(DISTINCT o.customer_phone) as unique_customers,
                  SUM(oi.quantity) as total_pairs,
                  SUM(oi.price * oi.quantity) as total_value,
                  MIN(o.created_at) as first_pre_order_date,
                  MAX(o.created_at) as last_pre_order_date
                FROM orders o
                JOIN order_items oi ON o.id = oi.order_id
                WHERE o.status = 'pre_order'";
$stats_result = $db->conn->query($stats_query);
$stats = $stats_result->fetch_assoc();

// Get popular products
$popular_query = "SELECT 
                    p.name,
                    pv.size,
                    pv.color,
                    SUM(oi.quantity) as total_pairs,
                    COUNT(DISTINCT o.id) as order_count
                  FROM orders o
                  JOIN order_items oi ON o.id = oi.order_id
                  JOIN product_variants pv ON oi.variant_id = pv.id
                  JOIN products p ON pv.product_id = p.id
                  WHERE o.status = 'pre_order'
                  GROUP BY p.id, pv.id
                  ORDER BY total_pairs DESC
                  LIMIT 10";
$popular_result = $db->conn->query($popular_query);

// Get customer distribution
$customer_query = "SELECT 
                     o.customer_name,
                     o.customer_phone,
                     COUNT(o.id) as order_count,
                     SUM(oi.quantity) as total_pairs,
                     SUM(o.total_amount) as total_spent,
                     MAX(o.created_at) as last_order
                   FROM orders o
                   JOIN order_items oi ON o.id = oi.order_id
                   WHERE o.status = 'pre_order'
                   GROUP BY o.customer_phone
                   ORDER BY total_spent DESC
                   LIMIT 15";
$customer_result = $db->conn->query($customer_query);
?>

<?php include '../includes/header.php'; ?>

<div class="content-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h2 class="card-title">📊 Pre Order Analytics</h2>
        <div class="btn-group">
            <button class="btn btn-success" onclick="exportToExcel()">
                <i class="fas fa-file-excel"></i> Export Report
            </button>
            <a href="pre_list.php" class="btn btn-primary">
                <i class="fas fa-list"></i> Manage Pre Orders
            </a>
        </div>
    </div>
    
    <div class="card-body">
        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-6 col-md-3 mb-3">
                <div class="card bg-primary text-white">
                    <div class="card-body p-3">
                        <h6 class="card-title">Total Pre Orders</h6>
                        <h4 class="mb-0"><?php echo $stats['total_pre_orders'] ?? 0; ?></h4>
                        <small><?php echo $stats['unique_customers'] ?? 0; ?> unique customers</small>
                    </div>
                </div>
            </div>
            
            <div class="col-6 col-md-3 mb-3">
                <div class="card bg-success text-white">
                    <div class="card-body p-3">
                        <h6 class="card-title">Total Pairs</h6>
                        <h4 class="mb-0"><?php echo $stats['total_pairs'] ?? 0; ?></h4>
                        <small>On pre-order</small>
                    </div>
                </div>
            </div>
            
            <div class="col-6 col-md-3 mb-3">
                <div class="card bg-info text-white">
                    <div class="card-body p-3">
                        <h6 class="card-title">Total Value</h6>
                        <h4 class="mb-0">৳<?php echo number_format($stats['total_value'] ?? 0, 2); ?></h4>
                        <small>Pending revenue</small>
                    </div>
                </div>
            </div>
            
            <div class="col-6 col-md-3 mb-3">
                <div class="card bg-warning text-white">
                    <div class="card-body p-3">
                        <h6 class="card-title">Date Range</h6>
                        <div class="small">
                            <?php 
                            if ($stats['first_pre_order_date']) {
                                echo date('d M Y', strtotime($stats['first_pre_order_date'])) . ' - ' .
                                     date('d M Y', strtotime($stats['last_pre_order_date']));
                            } else {
                                echo 'No pre orders yet';
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Product</label>
                        <select name="product" class="form-select">
                            <option value="0">All Products</option>
                            <?php while ($product = $products_result->fetch_assoc()): ?>
                                <option value="<?php echo $product['id']; ?>" 
                                    <?php echo $product_filter == $product['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($product['name']); ?> (<?php echo $product['sku']; ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">Size</label>
                        <select name="size" class="form-select">
                            <option value="">All Sizes</option>
                            <?php foreach ($sizes as $size): ?>
                                <option value="<?php echo htmlspecialchars($size); ?>"
                                    <?php echo $size_filter == $size ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($size); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">Color</label>
                        <select name="color" class="form-select">
                            <option value="">All Colors</option>
                            <?php foreach ($colors as $color): ?>
                                <option value="<?php echo htmlspecialchars($color); ?>"
                                    <?php echo $color_filter == $color ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($color); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">SKU Search</label>
                        <input type="text" name="sku" class="form-control" 
                               placeholder="Product/Variant SKU" 
                               value="<?php echo htmlspecialchars($sku_filter); ?>">
                    </div>
                    
                    <div class="col-md-3 d-flex align-items-end">
                        <div class="btn-group w-100">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-filter"></i> Filter
                            </button>
                            <button type="button" onclick="resetFilters()" class="btn btn-secondary">
                                <i class="fas fa-redo"></i> Reset
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Main Data Table -->
        <div class="table-responsive mb-4">
            <table class="table table-bordered table-hover" id="preOrderTable">
                <thead class="table-light">
                    <tr>
                        <th>Product</th>
                        <th>Variant</th>
                        <th>Current Stock</th>
                        <th>Pre Orders</th>
                        <th>Order Numbers</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $result->fetch_assoc()): 
                        $pre_order_pairs = $row['total_pre_order_pairs'] ?? 0;
                        $stock = $row['stock_quantity'] ?? 0;
                        $status_class = 'success';
                        $status_text = 'Good';
                        
                        if ($pre_order_pairs > $stock) {
                            $status_class = 'danger';
                            $status_text = 'Shortage';
                        } elseif ($pre_order_pairs > ($stock * 0.8)) {
                            $status_class = 'warning';
                            $status_text = 'Limited';
                        } elseif ($pre_order_pairs == 0) {
                            $status_class = 'secondary';
                            $status_text = 'None';
                        }
                    ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center">
                                <?php if ($row['image_path']): ?>
                                    <img src="../<?php echo $row['image_path']; ?>" 
                                         class="rounded me-2" 
                                         style="width: 40px; height: 40px; object-fit: cover;">
                                <?php endif; ?>
                                <div>
                                    <strong><?php echo htmlspecialchars($row['product_name']); ?></strong><br>
                                    <small class="text-muted">SKU: <?php echo $row['product_sku']; ?></small>
                                </div>
                            </div>
                        </td>
                        <td>
                            <?php if ($row['size'] || $row['color']): ?>
                                <span class="badge bg-light text-dark">
                                    <?php if ($row['size']) echo "Size: " . $row['size']; ?>
                                    <?php if ($row['size'] && $row['color']) echo " | "; ?>
                                    <?php if ($row['color']) echo "Color: " . $row['color']; ?>
                                </span><br>
                                <small class="text-muted">Variant SKU: <?php echo $row['variant_sku']; ?></small>
                            <?php else: ?>
                                <span class="text-muted">No variant</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <h5><?php echo $stock; ?></h5>
                            <small class="text-muted">pairs in stock</small>
                        </td>
                        <td class="text-center">
                            <h5 class="<?php echo $pre_order_pairs > $stock ? 'text-danger' : ''; ?>">
                                <?php echo $pre_order_pairs; ?>
                            </h5>
                            <small class="text-muted">pre-ordered pairs</small>
                        </td>
                        <td>
                            <?php if ($row['order_numbers']): ?>
                                <div class="small">
                                    <?php 
                                    $orders = explode(', ', $row['order_numbers']);
                                    foreach (array_slice($orders, 0, 3) as $order_num) {
                                        echo '<span class="badge bg-info me-1">' . $order_num . '</span>';
                                    }
                                    if (count($orders) > 3) {
                                        echo '<span class="badge bg-secondary">+' . (count($orders) - 3) . ' more</span>';
                                    }
                                    ?>
                                </div>
                            <?php else: ?>
                                <span class="text-muted">No pre orders</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-<?php echo $status_class; ?>">
                                <?php echo $status_text; ?>
                            </span>
                            <?php if ($pre_order_pairs > $stock): ?>
                                <div class="small text-danger">
                                    Short by <?php echo $pre_order_pairs - $stock; ?> pairs
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>

        <!-- Charts Section -->
        <div class="row">
            <!-- Popular Products -->
            <div class="col-md-6 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h6 class="card-title mb-0">🔥 Most Popular Pre Order Products</h6>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th>Variant</th>
                                        <th>Orders</th>
                                        <th>Pairs</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($popular = $popular_result->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($popular['name']); ?></td>
                                        <td>
                                            <?php 
                                            $variant_info = [];
                                            if ($popular['size']) $variant_info[] = $popular['size'];
                                            if ($popular['color']) $variant_info[] = $popular['color'];
                                            echo implode(' / ', $variant_info) ?: 'Standard';
                                            ?>
                                        </td>
                                        <td><?php echo $popular['order_count']; ?></td>
                                        <td>
                                            <span class="badge bg-success"><?php echo $popular['total_pairs']; ?></span>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Top Customers -->
            <div class="col-md-6 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h6 class="card-title mb-0">👥 Top Pre Order Customers</h6>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Customer</th>
                                        <th>Phone</th>
                                        <th>Orders</th>
                                        <th>Spent</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($customer = $customer_result->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($customer['customer_name']); ?></td>
                                        <td><?php echo $customer['customer_phone']; ?></td>
                                        <td><?php echo $customer['order_count']; ?></td>
                                        <td>৳<?php echo number_format($customer['total_spent'], 2); ?></td>
                                        <td>
                                            <button class="btn btn-sm btn-outline-primary" 
                                                    onclick="viewCustomerOrders('<?php echo $customer['customer_phone']; ?>')">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Customer Orders Modal -->
<div class="modal fade" id="customerOrdersModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Customer Pre Orders</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="customerOrdersContent">
                Loading...
            </div>
        </div>
    </div>
</div>

<script>
// Export to Excel
function exportToExcel() {
    const table = document.getElementById('preOrderTable');
    const html = table.outerHTML;
    
    const blob = new Blob([`<html><head><meta charset="UTF-8"></head><body><table>${html}</table></body></html>`], {
        type: 'application/vnd.ms-excel'
    });
    
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `pre_order_analytics_${new Date().toISOString().slice(0,10)}.xls`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

// Reset filters
function resetFilters() {
    window.location.href = 'pre.php';
}

// View customer orders
function viewCustomerOrders(phone) {
    fetch(`get_customer_preorders.php?phone=${encodeURIComponent(phone)}`)
        .then(response => response.text())
        .then(html => {
            document.getElementById('customerOrdersContent').innerHTML = html;
            new bootstrap.Modal(document.getElementById('customerOrdersModal')).show();
        })
        .catch(error => {
            console.error('Error:', error);
            document.getElementById('customerOrdersContent').innerHTML = 
                '<div class="text-center text-danger p-4">Error loading customer orders</div>';
        });
}
</script>

<style>
.badge.bg-success { background-color: #28a745 !important; }
.badge.bg-warning { background-color: #ffc107 !important; color: #000; }
.badge.bg-danger { background-color: #dc3545 !important; }
.badge.bg-secondary { background-color: #6c757d !important; }
.badge.bg-info { background-color: #17a2b8 !important; }

.table th {
    background-color: #f8f9fa;
    font-weight: 600;
}

.table td {
    vertical-align: middle;
}

.card {
    border: none;
    box-shadow: 0 2px 4px rgba(0,0,0,.1);
}

.card-header {
    background-color: #fff;
    border-bottom: 1px solid rgba(0,0,0,.125);
}
</style>

<?php include '../includes/footer.php'; ?>