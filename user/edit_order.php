<?php
require_once '../config/init.php';
requireLogin();

$order_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if (!$order_id) {
    die("Invalid Order ID");
}

// ================= FETCH ORDER =================
$order_stmt = $db->conn->prepare("SELECT * FROM orders WHERE id = ?");
$order_stmt->bind_param("i", $order_id);
$order_stmt->execute();
$order = $order_stmt->get_result()->fetch_assoc();

if (!$order) {
    die("Order not found.");
}

// ================= FETCH ORDER ITEMS =================
$items_result = $db->conn->query("
    SELECT oi.*, p.name AS product_name, p.price AS product_price, p.image_path 
    FROM order_items oi 
    LEFT JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = $order_id
");

// ================= FETCH PRODUCTS & SHIPPING AREAS =================
$products_result = $db->conn->query("SELECT * FROM products WHERE is_active = 1 AND status = 'active'");
$shipping_result = $db->conn->query("SELECT * FROM shipping_areas WHERE is_active = 1");
$users_result = $db->conn->query("SELECT id, name FROM users WHERE is_active = 1");

// ================= UPDATE ORDER =================
if (isset($_POST['update_order'])) {
    $customer_name = $_POST['customer_name'];
    $customer_phone = $_POST['customer_phone'];
    $customer_address = $_POST['customer_address'];
    $shipping_area_id = intval($_POST['shipping_area_id']);
    $assigned_to = intval($_POST['assigned_to']);
    $total_amount = floatval($_POST['total_amount']);
    $notes = $_POST['notes'];
    $status = $_POST['status'];

    // update order
    $stmt = $db->conn->prepare("
        UPDATE orders SET 
            customer_name=?, customer_phone=?, customer_address=?, shipping_area_id=?, 
            assigned_to=?, total_amount=?, status=?, notes=?, updated_at=NOW()
        WHERE id=?
    ");
    $stmt->bind_param("sssiiissi", $customer_name, $customer_phone, $customer_address, $shipping_area_id,
        $assigned_to, $total_amount, $status, $notes, $order_id);
    $stmt->execute();

    // delete old items
    $db->conn->query("DELETE FROM order_items WHERE order_id = $order_id");

    // insert updated items
    if (isset($_POST['product_id'])) {
        foreach ($_POST['product_id'] as $index => $product_id) {
            $variant_id = $_POST['variant_id'][$index];
            $qty = intval($_POST['quantity'][$index]);
            $price = floatval($_POST['price'][$index]);

            $stmt_item = $db->conn->prepare("
                INSERT INTO order_items (order_id, product_id, variant_id, quantity, price)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt_item->bind_param("iiidd", $order_id, $product_id, $variant_id, $qty, $price);
            $stmt_item->execute();
        }
    }

    header("Location: orders.php");
    exit();
}

$page_title = "Edit Order";
include '../includes/header.php';
?>

<div class="content-card">
    <div class="card-header">
        <h2 class="card-title">Edit Order #<?php echo $order['order_number']; ?></h2>
    </div>

    <div class="card-body">
        <form method="POST" id="editOrderForm">

            <!-- Customer Info -->
            <div class="row mb-3">
                <div class="col-md-6">
                    <label class="form-label">Customer Name</label>
                    <input type="text" name="customer_name" class="form-control"
                           value="<?php echo $order['customer_name']; ?>" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Customer Phone</label>
                    <input type="text" name="customer_phone" class="form-control"
                           value="<?php echo $order['customer_phone']; ?>" required>
                </div>
            </div>

            <!-- Address -->
            <div class="mb-3">
                <label class="form-label">Customer Address</label>
                <textarea name="customer_address" class="form-control" rows="3" required><?php echo $order['customer_address']; ?></textarea>
            </div>

            <div class="row mb-3">

                <!-- Shipping Area -->
                <div class="col-md-6">
                    <label class="form-label">Shipping Area</label>
                    <select name="shipping_area_id" class="form-select" id="shipping_area" required>
                        <option value="">Select Shipping Area</option>
                        <?php
                        $shipping_result->data_seek(0);
                        while ($area = $shipping_result->fetch_assoc()):
                        ?>
                            <option value="<?php echo $area['id']; ?>"
                                data-charge="<?php echo $area['charge']; ?>"
                                <?php echo $order['shipping_area_id'] == $area['id'] ? 'selected' : ''; ?>>
                                <?php echo $area['area_name']; ?> (Charge ৳<?php echo $area['charge']; ?>)
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <!-- Assigned User -->
                <div class="col-md-6">
                    <label class="form-label">Assign To</label>
                    <select name="assigned_to" class="form-select" required>
                        <option value="">Select User</option>
                        <?php 
                        $users_result->data_seek(0);
                        while ($u = $users_result->fetch_assoc()): 
                        ?>
                            <option value="<?php echo $u['id']; ?>" 
                                <?php echo $order['assigned_to'] == $u['id'] ? 'selected' : ''; ?>>
                                <?php echo $u['name']; ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

            </div>

            <!-- Order Items -->
            <label class="form-label">Order Items</label>
            <div id="orderItemsContainer"></div>

            <button type="button" class="btn btn-outline-primary mt-2" id="addItemBtn">
                <i class="fas fa-plus"></i> Add Product
            </button>

            <!-- Total -->
            <div class="row mt-4 mb-3">
                <div class="col-md-4">
                    <label class="form-label">Total Amount</label>
                    <input type="number" name="total_amount"
                           id="totalAmount" class="form-control"
                           value="<?php echo $order['total_amount']; ?>" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Status</label>
                    <select class="form-select" name="status">
                        <option value="pending" <?php if($order['status']=="pending") echo "selected"; ?>>Pending</option>
                        <option value="processing" <?php if($order['status']=="processing") echo "selected"; ?>>Processing</option>
                        <option value="delivered" <?php if($order['status']=="delivered") echo "selected"; ?>>Delivered</option>
                        <option value="return" <?php if($order['status']=="return") echo "selected"; ?>>Returned</option>
                        <option value="cancelled" <?php if($order['status']=="cancelled") echo "selected"; ?>>Cancelled</option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Notes</label>
                    <input type="text" name="notes" class="form-control" value="<?php echo $order['notes']; ?>">
                </div>
            </div>

            <button type="submit" name="update_order" class="btn btn-success mt-3">Update Order</button>
        </form>
    </div>
</div>

<script>
const products = <?php
$all = [];
$products_result->data_seek(0);
while ($p = $products_result->fetch_assoc()) {
    $vars = $db->conn->query("SELECT * FROM product_variants WHERE product_id = {$p['id']}")->fetch_all(MYSQLI_ASSOC);
    $p['variants'] = $vars;
    $all[] = $p;
}
echo json_encode($all);
?>;

let itemIndex = 0;

// ===== LOAD EXISTING ORDER ITEMS =====
const existingItems = <?php
$all_items = [];
$items_result->data_seek(0);
while($i = $items_result->fetch_assoc()) $all_items[] = $i;
echo json_encode($all_items);
?>;

window.onload = () => {
    existingItems.forEach(i => addProductItem(i));
    calculateTotal();
};

// ===== ADD ITEM =====
function addProductItem(existing = null) {
    const container = document.getElementById('orderItemsContainer');
    const idx = itemIndex++;

    const div = document.createElement('div');
    div.classList.add('border', 'p-3', 'mb-3', 'rounded', 'bg-light');

    const prodOptions = products.map(p => {
        return `<option value="${p.id}" 
                    data-variants='${JSON.stringify(p.variants)}'
                    data-image='../${p.image_path}'
                    data-price='${p.price}'
                    ${existing && existing.product_id == p.id ? "selected" : ""}>
                    ${p.name}
                </option>`;
    }).join('');

    div.innerHTML = `
        <div class="row mb-2">
            <div class="col-md-4">
                <label class="form-label">Product</label>
                <select class="form-select product-select" name="product_id[]" data-index="${idx}" required>
                    <option value="">Select Product</option>
                    ${prodOptions}
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label">Variant</label>
                <select class="form-select variant-select" name="variant_id[]" required></select>
            </div>

            <div class="col-md-2">
                <label class="form-label">Qty</label>
                <input type="number" name="quantity[]" class="form-control quantity-input" value="${existing ? existing.quantity : 1}" min="1" required>
            </div>

            <div class="col-md-2">
                <label class="form-label">Price</label>
                <input type="number" name="price[]" class="form-control price-input" value="${existing ? existing.price : 0}" step="0.01" required>
            </div>

            <div class="col-md-2 text-center">
                <label class="form-label">Image</label>
                <div class="product-image mt-2"><img src="" width="50" height="50"></div>
                <button type="button" class="btn btn-sm btn-danger mt-1 remove-item">X</button>
            </div>
        </div>
    `;

    container.appendChild(div);

    const productSelect = div.querySelector('.product-select');
    const variantSelect = div.querySelector('.variant-select');
    const qtyInput = div.querySelector('.quantity-input');
    const priceInput = div.querySelector('.price-input');
    const imgEl = div.querySelector('.product-image img');

    function loadVariants() {
        const productId = productSelect.value;
        const pdata = products.find(p => p.id == productId);
        const vars = pdata?.variants || [];

        variantSelect.innerHTML = '<option value="">Select Variant</option>';
        vars.forEach(v => {
            variantSelect.innerHTML += `
                <option value="${v.id}" data-price="${pdata.price}"
                    ${existing && existing.variant_id == v.id ? "selected" : ""}>
                     ${v.size}/ ${v.color}
                </option>`;
        });

        imgEl.src = productSelect.selectedOptions[0]?.dataset.image || '';
        priceInput.value = productSelect.selectedOptions[0]?.dataset.price || pdata.price;
    }

    productSelect.addEventListener('change', () => {
        loadVariants();
        calculateTotal();
    });

    variantSelect.addEventListener('change', () => {
        priceInput.value = variantSelect.selectedOptions[0]?.dataset.price || 0;
        calculateTotal();
    });

    qtyInput.addEventListener('input', calculateTotal);
    priceInput.addEventListener('input', calculateTotal);

    div.querySelector('.remove-item').addEventListener('click', () => {
        div.remove();
        calculateTotal();
    });

    loadVariants();
}

function calculateTotal() {
    let total = 0;

    document.querySelectorAll('#orderItemsContainer .border').forEach(item => {
        const qty = parseFloat(item.querySelector('.quantity-input').value) || 0;
        const price = parseFloat(item.querySelector('.price-input').value) || 0;
        total += qty * price;
    });

    const shippingCharge = parseFloat(
        document.getElementById('shipping_area').selectedOptions[0]?.dataset.charge
    ) || 0;

    total += shippingCharge;

    document.getElementById('totalAmount').value = total.toFixed(2);
}

document.getElementById('addItemBtn').addEventListener('click', () => addProductItem());
document.getElementById('shipping_area').addEventListener('change', calculateTotal);
</script>
