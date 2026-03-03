<?php
require_once '../config/init.php';
requireLogin();

// Fetch products
$products_result = $db->conn->query("SELECT * FROM products WHERE is_active = 1 AND status='active'");
$all_products = [];
while($p = $products_result->fetch_assoc()) {
    $variants = $db->conn->query("SELECT * FROM product_variants WHERE product_id={$p['id']}")->fetch_all(MYSQLI_ASSOC);
    $p['variants'] = $variants;
    $all_products[] = $p;
}

// Shipping Areas
$shipping_result = $db->conn->query("SELECT * FROM shipping_areas WHERE is_active=1");

// Users
$users_result = $db->conn->query("SELECT * FROM users WHERE is_active=1");
$users_array = [];
while($u = $users_result->fetch_assoc()) $users_array[] = $u;

// Handle order submission
if(isset($_POST['create_order'])){
    $customer_name = $_POST['customer_name'];
    $customer_phone = $_POST['customer_phone'];
    $customer_address = $_POST['customer_address'];
    $shipping_area_id = intval($_POST['shipping_area_id']);
    $assigned_to = intval($_POST['assigned_to']);
    $total_amount = floatval($_POST['total_amount']);
    $notes = $_POST['notes'];
    $order_number = 'ORD' . time();

    $stmt = $db->conn->prepare("INSERT INTO orders (order_number, user_id, assigned_to, customer_name, customer_phone, customer_address, shipping_area_id, total_amount, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)");
    $stmt->bind_param("siisssids", $order_number, $_SESSION['user_id'], $assigned_to, $customer_name, $customer_phone, $customer_address, $shipping_area_id, $total_amount, $notes);

    if($stmt->execute()){
        $order_id = $stmt->insert_id;

        if(isset($_POST['product_id'])){
            foreach($_POST['product_id'] as $i => $product_id){
                $variant_id = $_POST['variant_id'][$i];
                $qty = intval($_POST['quantity'][$i]);
                $price = floatval($_POST['price'][$i]);

                $stmt_item = $db->conn->prepare("INSERT INTO order_items (order_id, product_id, variant_id, quantity, price) VALUES (?, ?, ?, ?, ?)");
                $stmt_item->bind_param("iiidd", $order_id, $product_id, $variant_id, $qty, $price);
                $stmt_item->execute();
            }
        }

        header("Location: orders.php?success=1");
        exit();
    } else {
        $error = "Failed to create order: ".$db->conn->error;
    }
}

$page_title = "Create Order";
include '../includes/header.php';
?>

<style>
html, body { scroll-padding-bottom: 120px; }
#checkoutBtn {
    display:none;
    position: fixed;
    bottom: 0;
    left: 0;
    width: 100%;
    z-index: 9999;
    border-radius: 0;
}
</style>

<div class="container my-3" style="padding-bottom: 100px;">

    <!-- Search -->
    <div class="mb-3">
        <input type="text" id="productSearch" class="form-control" placeholder="Search name, SKU, price...">
    </div>

    <!-- Product List -->
    <div id="productList">
        <h5 class="fw-bold mb-3">Select Products</h5>

        <div class="row g-3" id="productsContainer">
            <?php foreach($all_products as $p): ?>
            <div class="col-6 col-md-3 product-card" 
                data-name="<?= strtolower($p['name']); ?>"
                data-sku="<?= strtolower($p['sku']); ?>"
                data-price="<?= $p['price']; ?>">

                <div class="card shadow-sm h-100">
                    <img src="../<?= $p['image_path']; ?>" class="card-img-top" style="height:160px; object-fit:cover;">
                    <div class="card-body p-2">
                        <h6 class="fw-bold"><?= $p['name']; ?></h6>
                        <p class="small text-muted mb-1">SKU: <?= $p['sku']; ?></p>
                        <p class="fw-semibold mb-2">৳<?= $p['price']; ?></p>

                        <button class="btn btn-primary btn-sm w-100 add-to-cart"
                            data-product='<?= json_encode($p); ?>'>
                            Add to Cart
                        </button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Sticky Checkout Button -->
        <button id="checkoutBtn" class="btn btn-success p-3 shadow-lg w-100">
            Proceed to Checkout
        </button>

    </div>

    <!-- Checkout Form -->
    <div id="checkoutFormContainer" style="display:none;">
        <h5 class="fw-bold mb-3">Checkout</h5>

        <?php if(isset($error)): ?>
            <div class="alert alert-danger"><?= $error; ?></div>
        <?php endif; ?>

        <form method="POST" id="createOrderForm">

            <!-- Auto Fill -->
            <div class="mb-3">
                <label class="form-label">Paste Customer Info</label>
                <textarea id="customerPaste" class="form-control" rows="6"></textarea>
                <button type="button" id="autoFillBtn" class="btn btn-info btn-sm mt-2">Auto Fill</button>
            </div>

            <!-- Customer Info -->
            <div class="row g-2 mb-3">
                <div class="col-md-6">
                    <label>Customer Name</label>
                    <input type="text" name="customer_name" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label>Customer Phone</label>
                    <input type="text" name="customer_phone" class="form-control" required>
                </div>
            </div>

            <div class="mb-3">
                <label>Customer Address</label>
                <textarea name="customer_address" class="form-control" required></textarea>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-md-6">
                    <label>Shipping Area</label>
                    <select name="shipping_area_id" id="shipping_area" class="form-select" required>
                        <option value="">Select</option>
                        <?php $shipping_result->data_seek(0); while($area = $shipping_result->fetch_assoc()): ?>
                        <option value="<?= $area['id']; ?>" data-charge="<?= $area['charge']; ?>">
                            <?= $area['area_name']; ?> — ৳<?= $area['charge']; ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label>Assign To</label>
                    <select name="assigned_to" class="form-select" required>
                        <option value="">Select User</option>
                        <?php foreach($users_array as $u): ?>
                        <option value="<?= $u['id']; ?>"><?= $u['name']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Order Items -->
            <div class="mb-3">
                <label class="fw-bold">Selected Products</label>
                <div id="orderItemsContainer"></div>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-md-6">
                    <label>Total Amount</label>
                    <input type="number" name="total_amount" id="totalAmount" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label>Notes</label>
                    <input type="text" name="notes" class="form-control">
                </div>
            </div>

            <button class="btn btn-success w-100" name="create_order">Place Order</button>
        </form>
    </div>
</div>

<script>
const allProducts = <?= json_encode($all_products); ?>;
let cart = [];

// Search
document.getElementById('productSearch').addEventListener('input', e=>{
    const t = e.target.value.toLowerCase();
    document.querySelectorAll('.product-card').forEach(c=>{
        const s = c.dataset.name.includes(t) || c.dataset.sku.includes(t) || c.dataset.price.includes(t);
        c.style.display = s ? '' : 'none';
    });
});

// Add to Cart
document.querySelectorAll('.add-to-cart').forEach(btn=>{
    btn.addEventListener('click', ()=>{
        const p = JSON.parse(btn.dataset.product);
        if(!cart.find(x=>x.id==p.id)) cart.push(p);

        btn.innerHTML = "Added ✓";
        document.getElementById('checkoutBtn').style.display='block';
    });
});

// Checkout
document.getElementById('checkoutBtn').addEventListener('click', ()=>{
    document.getElementById('productList').style.display='none';
    document.getElementById('checkoutFormContainer').style.display='block';
    cart.forEach(p => addProductItem(p.id, null, 1, parseFloat(p.price)));
});

// Add Product Item
function addProductItem(productId=null, variantId=null, quantity=1, price=0){
    const container = document.getElementById('orderItemsContainer');
    const div = document.createElement('div');
    div.className="border rounded p-2 mb-2 bg-light";

    div.innerHTML = `
        <div class="row g-2">
            <div class="col-md-4">
                <label>Product</label>
                <select class="form-select product-select" name="product_id[]" required>
                    <option value="">Select</option>
                    ${allProducts.map(p=>`<option value="${p.id}" data-price="${p.price}">${p.name}</option>`).join("")}
                </select>
            </div>

            <div class="col-md-2">
                <label>Variant</label>
                <select class="form-select variant-select" name="variant_id[]" required></select>
            </div>

            <div class="col-md-2">
                <label>Qty</label>
                <input type="number" class="form-control quantity-input" name="quantity[]" value="${quantity}">
            </div>

            <div class="col-md-2">
                <label>Price</label>
                <input type="number" class="form-control price-input" name="price[]" value="${price}">
            </div>

            <div class="col-md-2">
                <label>&nbsp;</label>
                <button type="button" class="btn btn-danger btn-sm w-100 remove-item">X</button>
            </div>
        </div>
    `;

    container.appendChild(div);

    const pSel = div.querySelector('.product-select');
    const vSel = div.querySelector('.variant-select');
    const q = div.querySelector('.quantity-input');
    const pr = div.querySelector('.price-input');

    pSel.addEventListener('change', ()=>{
        const selected = allProducts.find(p=>p.id==pSel.value);
        vSel.innerHTML='<option value="">Select Variant</option>';
        selected.variants.forEach(v=>{
            vSel.innerHTML += `<option value="${v.id}" data-price="${selected.price}">${v.size||''} ${v.color||''}</option>`;
        });
        pr.value = selected.price;
        calculateTotal();
    });

    vSel.addEventListener('change', ()=>{ pr.value = vSel.selectedOptions[0]?.dataset.price||0; calculateTotal(); });
    q.addEventListener('input', calculateTotal);
    pr.addEventListener('input', calculateTotal);

    div.querySelector('.remove-item').addEventListener('click', ()=>{ div.remove(); calculateTotal(); });

    if(productId){ pSel.value = productId; pSel.dispatchEvent(new Event('change')); }
}

// Total
function calculateTotal(){
    let total = 0;
    document.querySelectorAll('#orderItemsContainer .border').forEach(item=>{
        const qty = parseFloat(item.querySelector('.quantity-input').value) || 0;
        const price = parseFloat(item.querySelector('.price-input').value) || 0;
        total += qty * price;
    });
    const ship = parseFloat(document.getElementById('shipping_area').selectedOptions[0]?.dataset.charge) || 0;
    total += ship;
    document.getElementById('totalAmount').value = total.toFixed(2);
}

// Auto Fill
document.getElementById('autoFillBtn').addEventListener('click', ()=>{
    const text = document.getElementById('customerPaste').value;

    const name = text.match(/নাম:\s*(.*)/);
    const phone = text.match(/মোবাইল:\s*(.*)/);
    const address = text.match(/ঠিকানা:\s*(.*)/);

    if(name) document.querySelector('[name="customer_name"]').value = name[1].trim();
    if(phone) document.querySelector('[name="customer_phone"]').value = phone[1].trim();
    if(address) document.querySelector('[name="customer_address"]').value = address[1].trim();

    calculateTotal();
});
</script>

<?php include '../includes/footer.php'; ?>
