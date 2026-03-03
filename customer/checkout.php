<?php
// checkout.php
require_once 'config.php';

// Redirect if cart is empty
if (empty($_SESSION['cart'])) {
    header("Location: cart.php");
    exit;
}

$shippingAreas = getShippingAreas();

// Handle order placement
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['place_order'])) {
    $customerData = [
        'customer_name' => trim($_POST['customer_name']),
        'customer_phone' => trim($_POST['customer_phone']),
        'customer_address' => trim($_POST['customer_address']),
        'shipping_area_id' => intval($_POST['shipping_area_id']),
        'notes' => isset($_POST['notes']) ? trim($_POST['notes']) : ''
    ];
    
    // Validate required fields
    if (empty($customerData['customer_name']) || 
        empty($customerData['customer_phone']) || 
        empty($customerData['customer_address']) || 
        $customerData['shipping_area_id'] <= 0) {
        $error = "Please fill in all required fields.";
    } else {
        $result = placeOrder($customerData);
        
        if ($result['success']) {
            $_SESSION['last_order'] = $result;
            $_SESSION['cart'] = [];
            header("Location: success.php");
            exit;
        } else {
            $error = "Order failed: " . $result['error'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - Shoe Store</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <header>
        <div class="container">
            <div class="header-content">
                <a href="index.php" class="logo">
                    <i class="fas fa-shoe-prints"></i>
                    ShoeStore
                </a>
                <nav>
                    <ul>
                        <li><a href="index.php"><i class="fas fa-home"></i> Home</a></li>
                        <li><a href="cart.php" class="cart-icon">
                            <i class="fas fa-shopping-cart"></i> Cart
                            <?php if (getCartCount() > 0): ?>
                                <span class="cart-count"><?php echo getCartCount(); ?></span>
                            <?php endif; ?>
                        </a></li>
                    </ul>
                </nav>
            </div>
        </div>
    </header>

    <main class="container">
        <?php if (isset($error)): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <div class="cart-container">
            <div class="order-summary" style="grid-row: 1;">
     

            <div class="cart-items">
                <h2>Customer Information</h2>
                
                <form method="POST" action="">
                    <div class="form-group">
                        <label for="customer_name">Full Name *</label>
                        <input type="text" id="customer_name" name="customer_name" 
                               class="form-control" required 
                               value="<?php echo isset($_POST['customer_name']) ? htmlspecialchars($_POST['customer_name']) : ''; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="customer_phone">Phone Number *</label>
                        <input type="tel" id="customer_phone" name="customer_phone" 
                               class="form-control" required 
                               value="<?php echo isset($_POST['customer_phone']) ? htmlspecialchars($_POST['customer_phone']) : ''; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="customer_address">Delivery Address *</label>
                        <textarea id="customer_address" name="customer_address" 
                                  class="form-control" rows="3" required><?php echo isset($_POST['customer_address']) ? htmlspecialchars($_POST['customer_address']) : ''; ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="shipping_area_id">Shipping Area *</label>
                        <select id="shipping_area_id" name="shipping_area_id" 
                                class="form-control" required onchange="updateShipping()">
                            <option value="">Select your area</option>
                            <?php foreach ($shippingAreas as $area): ?>
                                <option value="<?php echo $area['id']; ?>" 
                                        data-charge="<?php echo $area['charge']; ?>">
                                    <?php echo htmlspecialchars($area['area_name']); ?> - ৳<?php echo number_format($area['charge'], 2); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="notes">Order Notes (Optional)</label>
                        <textarea id="notes" name="notes" class="form-control" rows="2"><?php echo isset($_POST['notes']) ? htmlspecialchars($_POST['notes']) : ''; ?></textarea>
                    </div>
                    
                    <button type="submit" name="place_order" class="place-order-btn">
                        <i class="fas fa-check-circle"></i> Place Order
                    </button>
                    
                    <a href="cart.php" style="display: block; text-align: center; margin-top: 15px; color: #667eea; text-decoration: none;">
                        <i class="fas fa-arrow-left"></i> Back to Cart
                    </a>
                </form>
            </div>
        </div>
    </main>

    <footer>
        <div class="container">
            <div class="footer-bottom">
                <p>&copy; <?php echo date('Y'); ?> ShoeStore. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <script>
        // Shipping calculation
        function updateShipping() {
            const select = document.getElementById('shipping_area_id');
            const shippingChargeEl = document.getElementById('shipping-charge');
            const totalAmountEl = document.getElementById('total-amount');
            
            const subtotal = <?php echo getCartTotal(); ?>;
            
            if (select.value) {
                const charge = parseFloat(select.selectedOptions[0].dataset.charge) || 0;
                const total = subtotal + charge;
                
                shippingChargeEl.textContent = `৳${charge.toFixed(2)}`;
                totalAmountEl.textContent = `৳${total.toFixed(2)}`;
            } else {
                shippingChargeEl.textContent = 'Select area';
                totalAmountEl.textContent = `৳${subtotal.toFixed(2)}`;
            }
        }
    </script>
</body>
</html>