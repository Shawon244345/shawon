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
$users_result->data_seek(0);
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

    // Insert order
    $stmt = $db->conn->prepare("INSERT INTO orders (order_number, user_id, assigned_to, customer_name, customer_phone, customer_address, shipping_area_id, total_amount, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)");
    $stmt->bind_param("siisssids", $order_number, $_SESSION['user_id'], $assigned_to, $customer_name, $customer_phone, $customer_address, $shipping_area_id, $total_amount, $notes);
    if($stmt->execute()){
        $order_id = $stmt->insert_id;

        // Insert order items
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

        // Redirect after success
        header("Location: orders.php?success=1");
        exit();
    } else {
        $error = "Failed to create order: ".$db->conn->error;
    }
}

$page_title = "Create Order";
include '../includes/header.php';
?>

<div class="container my-3">

    <!-- Product Search -->
    <div class="mb-3">
        <input type="text" id="productSearch" class="form-control" placeholder="Search by Name, SKU, Price...">
    </div>

    <!-- Product List -->
    <div id="productList">
        <h5 class="fw-bold mb-3">Select Products</h5>
        <div class="row g-3" id="productsContainer">
            <?php foreach($all_products as $p): ?>
            <div class="col-6 col-md-3 product-card" data-name="<?php echo strtolower($p['name']); ?>" data-sku="<?php echo strtolower($p['sku']); ?>" data-price="<?php echo $p['price']; ?>">
                <div class="card shadow-sm h-100">
                    <img src="../<?php echo $p['image_path']; ?>" class="card-img-top" style="height:160px; object-fit:cover;">
                    <div class="card-body p-2">
                        <h6 class="fw-bold"><?php echo $p['name']; ?></h6>
                        <p class="small text-muted mb-1">SKU: <?php echo $p['sku']; ?></p>
                        <p class="fw-semibold mb-2">৳<?php echo $p['price']; ?></p>
                        <button class="btn btn-primary btn-sm w-100 add-to-cart" data-product='<?php echo json_encode($p); ?>'>Add to Cart</button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <button id="checkoutBtn" class="btn btn-success mt-3 w-100" style="display:none;">Proceed to Checkout</button>
    </div>

    <!-- Checkout Form -->
    <div id="checkoutFormContainer" style="display:none;">
        <h5 class="fw-bold mb-3">Checkout</h5>

        <?php if(isset($error)): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <form method="POST" id="createOrderForm">

            <!-- Auto Fill Field -->
            <div class="mb-3">
                <label class="form-label">Paste Customer Info</label>
                <textarea id="customerPaste" class="form-control" rows="6" placeholder="Paste info here..."></textarea>
                <button type="button" id="autoFillBtn" class="btn btn-info btn-sm mt-2">Auto Fill</button>
            </div>

            <!-- Customer Info -->
            <div class="row g-2 mb-3">
                <div class="col-12 col-md-6">
                    <label class="form-label">Customer Name</label>
                    <input type="text" name="customer_name" class="form-control" required>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label">Customer Phone</label>
                    <input type="text" name="customer_phone" class="form-control" required>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label">Customer Address</label>
                <textarea name="customer_address" class="form-control" rows="2" required></textarea>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-12 col-md-6">
                    <label class="form-label">Shipping Area</label>
                    <select name="shipping_area_id" id="shipping_area" class="form-select" required>
                        <option value="">Select</option>
                        <?php $shipping_result->data_seek(0); while($area = $shipping_result->fetch_assoc()): ?>
                        <option value="<?php echo $area['id']; ?>" data-charge="<?php echo $area['charge']; ?>">
                            <?php echo $area['area_name']; ?> — ৳<?php echo $area['charge']; ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label">Assign To</label>
                    <select name="assigned_to" class="form-select" required>
                        <option value="">Select User</option>
                        <?php foreach($users_array as $u): ?>
                        <option value="<?php echo $u['id']; ?>"><?php echo $u['name']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Selected Products -->
            <div class="mb-3">
                <label class="form-label fw-bold">Selected Products</label>
                <div id="orderItemsContainer"></div>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-12 col-md-6">
                    <label class="form-label">Total Amount</label>
                    <input type="number" name="total_amount" id="totalAmount" class="form-control" required>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label">Notes</label>
                    <input type="text" name="notes" class="form-control">
                </div>
            </div>

            <button class="btn btn-success w-100" name="create_order">Place Order</button>
        </form>
    </div>
</div>

<script>
const allProducts = <?php echo json_encode($all_products); ?>;
let cart = [];

// Product search
document.getElementById('productSearch').addEventListener('input', e=>{
    const term = e.target.value.toLowerCase();
    document.querySelectorAll('.product-card').forEach(card=>{
        const show = card.dataset.name.includes(term) || card.dataset.sku.includes(term) || card.dataset.price.includes(term);
        card.style.display = show ? '' : 'none';
    });
});

// Add to cart
document.querySelectorAll('.add-to-cart').forEach(btn=>{
    btn.addEventListener('click', ()=>{
        const p = JSON.parse(btn.dataset.product);
        if(!cart.find(x=>x.id==p.id)) cart.push(p);
        btn.innerText="Added ✓";
        document.getElementById('checkoutBtn').style.display='block';
    });
});

// Checkout
document.getElementById('checkoutBtn').addEventListener('click', ()=>{
    document.getElementById('productList').style.display='none';
    document.getElementById('checkoutFormContainer').style.display='block';
    cart.forEach(p => addProductItem(p.id, null, 1, parseFloat(p.price)));
});

// Add product row
function addProductItem(productId=null, variantId=null, quantity=1, price=0){
    const container = document.getElementById('orderItemsContainer');
    const div = document.createElement('div');
    div.className="border rounded p-2 mb-2 bg-light";
    div.innerHTML=`
        <div class="row g-2">
            <div class="col-6 col-md-4">
                <label>Product</label>
                <select class="form-select product-select" name="product_id[]" required>
                    <option value="">Select</option>
                    ${allProducts.map(p=>`<option value="${p.id}" data-price="${p.price}">${p.name}</option>`).join("")}
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label>Variant</label>
                <select class="form-select variant-select" name="variant_id[]" required></select>
            </div>
            <div class="col-4 col-md-2">
                <label>Qty</label>
                <input type="number" class="form-control quantity-input" name="quantity[]" value="${quantity}">
            </div>
            <div class="col-4 col-md-2">
                <label>Price</label>
                <input type="number" class="form-control price-input" name="price[]" value="${price}">
            </div>
            <div class="col-4 col-md-2 d-grid">
                <label>&nbsp;</label>
                <button type="button" class="btn btn-danger btn-sm remove-item">X</button>
            </div>
        </div>
    `;
    container.appendChild(div);

    const productSelect = div.querySelector('.product-select');
    const variantSelect = div.querySelector('.variant-select');
    const qtyInput = div.querySelector('.quantity-input');
    const priceInput = div.querySelector('.price-input');

    productSelect.addEventListener('change', ()=>{
        const selected = allProducts.find(p=>p.id==productSelect.value);
        variantSelect.innerHTML='<option value="">Select Variant</option>';
        selected.variants.forEach(v=>{
            variantSelect.innerHTML+=`<option value="${v.id}" data-price="${selected.price}">${v.size||''} ${v.color||''}</option>`;
        });
        priceInput.value=selected.price;
        calculateTotal();
    });

    variantSelect.addEventListener('change', ()=>{priceInput.value=variantSelect.selectedOptions[0]?.dataset.price||0; calculateTotal();});
    qtyInput.addEventListener('input', calculateTotal);
    priceInput.addEventListener('input', calculateTotal);

    div.querySelector('.remove-item').addEventListener('click', ()=>{div.remove(); calculateTotal();});

    if(productId){productSelect.value=productId; productSelect.dispatchEvent(new Event('change'));}
}

// Calculate total
function calculateTotal(){
    let total=0;
    document.querySelectorAll('#orderItemsContainer .border').forEach(item=>{
        const qty=parseFloat(item.querySelector('.quantity-input').value)||0;
        const price=parseFloat(item.querySelector('.price-input').value)||0;
        total+=qty*price;
    });
    const ship=parseFloat(document.getElementById('shipping_area').selectedOptions[0]?.dataset.charge)||0;
    total+=ship;
    document.getElementById('totalAmount').value=total.toFixed(2);
}

// Auto Fill
document.getElementById('autoFillBtn').addEventListener('click', ()=>{
    const text = document.getElementById('customerPaste').value;

    const name = text.match(/নাম:\s*(.*)/);
    const phone = text.match(/মোবাইল:\s*(.*)/);
    const address = text.match(/ঠিকানা:\s*(.*)/);
    const total = text.match(/সর্বমোট:\s*(.*)/);
    const delivery = text.match(/ডেলিভারি চার্জ:\s*(.*)/);
    const moderator = text.match(/মডারেটর[:ঃ]?\s*(.*)/);

    if(name) document.querySelector('[name="customer_name"]').value = name[1].trim();
    if(phone) document.querySelector('[name="customer_phone"]').value = phone[1].trim();
    if(address) document.querySelector('[name="customer_address"]').value = address[1].trim();
    if(delivery){
        const charge=parseFloat(delivery[1])||0;
        Array.from(document.querySelectorAll('#shipping_area option')).forEach(opt=>{
            if(parseFloat(opt.dataset.charge) === charge) opt.selected=true;
        });
    }
    if(moderator){
        const modName=moderator[1].trim();
        Array.from(document.querySelectorAll('select[name="assigned_to"] option')).forEach(opt=>{
            if(opt.text===modName) opt.selected=true;
        });
    }
    if(total){
        document.getElementById('totalAmount').value = parseFloat(total[1].replace(/[^\d]/g,'')) || 0;
    }

    calculateTotal();
});
</script>

<?php include '../includes/footer.php'; ?>
