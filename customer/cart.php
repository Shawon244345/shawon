<?php
// cart.php
require_once 'config.php';

// Handle cart updates
if (isset($_GET['action']) && isset($_GET['item_key'])) {
    $action = $_GET['action'];
    $itemKey = $_GET['item_key'];
    
    if (isset($_SESSION['cart'][$itemKey])) {
        if ($action === 'increase') {
            $_SESSION['cart'][$itemKey]['quantity']++;
        } elseif ($action === 'decrease') {
            $_SESSION['cart'][$itemKey]['quantity']--;
            if ($_SESSION['cart'][$itemKey]['quantity'] <= 0) {
                unset($_SESSION['cart'][$itemKey]);
            }
        } elseif ($action === 'remove') {
            unset($_SESSION['cart'][$itemKey]);
        }
    }
    
    header("Location: cart.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cart - Shoe Store</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-100">

<!-- Header -->
<header class="bg-white shadow-sm sticky top-0 z-50">
    <div class="container mx-auto flex justify-between items-center p-4">
        <a href="index.php" class="text-xl font-bold text-gray-800 flex items-center gap-2">
            <i class="fas fa-shoe-prints text-green-600"></i> ShoeStore
        </a>
        <nav>
            <ul class="flex gap-4 items-center">
                <li><a href="index.php" class="text-gray-700 hover:text-green-600"><i class="fas fa-home"></i> Home</a></li>
                <li>
                    <a href="cart.php" class="relative text-gray-700 hover:text-green-600">
                        <i class="fas fa-shopping-cart"></i> Cart
                        <?php if (getCartCount() > 0): ?>
                            <span class="absolute -top-2 -right-3 bg-red-500 text-white text-xs rounded-full px-2"><?php echo getCartCount(); ?></span>
                        <?php endif; ?>
                    </a>
                </li>
            </ul>
        </nav>
    </div>
</header>

<!-- Main Content -->
<main class="container mx-auto p-4">
    <div class="text-center mb-6">
        <h1 class="text-3xl font-bold text-gray-800">Your Shopping Cart</h1>
        <p class="text-gray-600 mt-1">Review your items</p>
    </div>

    <?php if (empty($_SESSION['cart'])): ?>
        <div class="text-center py-16">
            <i class="fas fa-shopping-cart text-6xl text-gray-300 mb-4"></i>
            <h3 class="text-xl font-semibold mb-2">Your cart is empty</h3>
            <p class="text-gray-500 mb-4">Add some products to your cart first.</p>
            <a href="index.php" class="bg-green-600 text-white px-6 py-2 rounded hover:bg-green-700 transition inline-block">
                <i class="fas fa-arrow-left"></i> Continue Shopping
            </a>
        </div>
    <?php else: ?>
        <div class="flex flex-col lg:flex-row gap-6">
            <!-- Cart Items -->
            <div class="flex-1 bg-white shadow-md rounded-lg p-4">
                <h2 class="text-xl font-bold mb-4">Cart Items (<?php echo getCartCount(); ?>)</h2>
                <?php foreach ($_SESSION['cart'] as $key => $item): ?>
                    <div class="flex flex-col sm:flex-row items-center gap-4 mb-4 border-b pb-4">
                        <?php if (!empty($item['image'])): ?>
                            <img src="../<?php echo htmlspecialchars($item['image']); ?>" 
                                 alt="<?php echo htmlspecialchars($item['name']); ?>" 
                                 class="w-24 h-24 object-cover rounded">
                        <?php else: ?>
                            <div class="w-24 h-24 bg-gray-200 flex items-center justify-center rounded">
                                <i class="fas fa-shoe-prints text-gray-400 text-2xl"></i>
                            </div>
                        <?php endif; ?>

                        <div class="flex-1">
                            <h4 class="font-semibold text-gray-800"><?php echo htmlspecialchars($item['name']); ?></h4>
                            <p class="text-gray-500 text-sm">Size: <?php echo htmlspecialchars($item['size']); ?> | Color: <?php echo htmlspecialchars($item['color']); ?></p>
                            <p class="text-green-600 font-bold">৳<?php echo number_format($item['price'], 2); ?> each</p>
                        </div>

                        <div class="flex flex-col items-center gap-2">
                            <div class="flex items-center border rounded">
                                <a href="cart.php?action=decrease&item_key=<?php echo urlencode($key); ?>" class="px-2 py-1 hover:bg-gray-200">-</a>
                                <span class="px-3 py-1"><?php echo $item['quantity']; ?></span>
                                <a href="cart.php?action=increase&item_key=<?php echo urlencode($key); ?>" class="px-2 py-1 hover:bg-gray-200">+</a>
                            </div>
                            <a href="cart.php?action=remove&item_key=<?php echo urlencode($key); ?>" class="text-red-500 text-sm hover:underline mt-1">
                                <i class="fas fa-trash"></i> Remove
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Order Summary -->
            <div class="w-full lg:w-1/3 bg-white shadow-md rounded-lg p-4">
                <h2 class="text-xl font-bold mb-4">Order Summary</h2>
                <div class="flex justify-between mb-2">
                    <span>Subtotal (<?php echo getCartCount(); ?> items)</span>
                    <span>৳<?php echo number_format(getCartTotal(), 2); ?></span>
                </div>
                <div class="flex justify-between mb-2">
                    <span>Shipping</span>
                    <span>Calculated at checkout</span>
                </div>
                <div class="flex justify-between font-bold text-lg border-t pt-2 mt-2">
                    <span>Total</span>
                    <span>৳<?php echo number_format(getCartTotal(), 2); ?></span>
                </div>
                <a href="checkout.php" class="block bg-green-600 text-white text-center py-2 rounded mt-4 hover:bg-green-700 transition">
                    <i class="fas fa-check-circle"></i> Proceed to Checkout
                </a>
                <a href="index.php" class="block text-center mt-2 text-blue-600 hover:underline">
                    <i class="fas fa-arrow-left"></i> Continue Shopping
                </a>
            </div>
        </div>
    <?php endif; ?>
</main>

<!-- Footer -->
<footer class="bg-white shadow-inner mt-10 py-4">
    <div class="container mx-auto text-center text-gray-500 text-sm">
        &copy; <?php echo date('Y'); ?> ShoeStore. All rights reserved.
    </div>
</footer>

</body>
</html>
