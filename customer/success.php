<?php
// success.php
require_once 'config.php';

// Redirect if no order data
if (!isset($_SESSION['last_order'])) {
    header("Location: index.php");
    exit;
}

$order = $_SESSION['last_order'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Success - ShoeStore</title>
    <script src="https://kit.fontawesome.com/a076d05399.js" crossorigin="anonymous"></script>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 font-sans">

    <!-- Header -->
    <header class="bg-white shadow">
        <div class="container mx-auto px-6 py-4 flex justify-between items-center">
            <a href="index.php" class="text-2xl font-bold text-indigo-600 flex items-center gap-2">
                <i class="fas fa-shoe-prints"></i> ShoeStore
            </a>
            <nav class="space-x-4">
                <a href="index.php" class="text-gray-700 hover:text-indigo-600 transition"><i class="fas fa-home"></i> Home</a>
                <a href="cart.php" class="text-gray-700 hover:text-indigo-600 transition"><i class="fas fa-shopping-cart"></i> Cart</a>
            </nav>
        </div>
    </header>

    <!-- Main Content -->
    <main class="container mx-auto px-6 py-12 flex justify-center">
        <div class="bg-white shadow-lg rounded-xl p-8 max-w-lg w-full text-center animate-fadeIn">
            <div class="text-green-500 text-6xl mb-4">
                <i class="fas fa-check-circle"></i>
            </div>
            <h1 class="text-3xl font-bold mb-2 text-gray-800">Order Confirmed!</h1>
            <p class="text-gray-600 mb-6">Your order has been placed successfully.</p>

            <!-- Order Details -->
            <div class="text-left bg-gray-50 p-6 rounded-lg mb-6 space-y-2">
                <div class="flex justify-between">
                    <span class="font-medium text-gray-700">Order Number:</span>
                    <span class="text-indigo-600 font-semibold"><?php echo htmlspecialchars($order['order_number']); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="font-medium text-gray-700">Order ID:</span>
                    <span>#<?php echo htmlspecialchars($order['order_id']); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="font-medium text-gray-700">Customer Name:</span>
                    <span><?php echo htmlspecialchars($order['customer_name']); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="font-medium text-gray-700">Phone:</span>
                    <span><?php echo htmlspecialchars($order['customer_phone']); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="font-medium text-gray-700">Delivery Address:</span>
                    <span><?php echo htmlspecialchars($order['customer_address']); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="font-medium text-gray-700">Subtotal:</span>
                    <span>৳<?php echo number_format($order['subtotal'], 2); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="font-medium text-gray-700">Shipping:</span>
                    <span>৳<?php echo number_format($order['shipping_charge'], 2); ?></span>
                </div>
                <div class="flex justify-between font-bold text-indigo-600">
                    <span>Total Amount:</span>
                    <span>৳<?php echo number_format($order['total_amount'], 2); ?></span>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="flex flex-wrap justify-center gap-4">
                <a href="index.php" class="px-6 py-3 bg-indigo-600 text-white rounded-lg shadow hover:bg-indigo-700 transition flex items-center gap-2">
                    <i class="fas fa-shopping-bag"></i> Continue Shopping
                </a>
                <a href="checkout.php" class="px-6 py-3 bg-gray-800 text-white rounded-lg shadow hover:bg-gray-900 transition flex items-center gap-2">
                    <i class="fas fa-cart-plus"></i> Place New Order
                </a>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="bg-white shadow mt-12">
        <div class="container mx-auto px-6 py-6 flex flex-col md:flex-row justify-between items-center">
            <div class="mb-4 md:mb-0 text-center md:text-left">
                <h3 class="text-lg font-semibold text-gray-800">Need Help?</h3>
                <p class="text-gray-600">Contact us for any order-related questions:</p>
                <p class="text-gray-600"><i class="fas fa-phone"></i> +880 1234 567890</p>
            </div>
            <div class="text-gray-500 text-sm text-center md:text-right">
                &copy; <?php echo date('Y'); ?> ShoeStore. All rights reserved.
            </div>
        </div>
    </footer>

    <!-- Optional Tailwind Animation -->
    <style>
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px);}
            to { opacity: 1; transform: translateY(0);}
        }
        .animate-fadeIn {
            animation: fadeIn 0.6s ease-out;
        }
    </style>

</body>
</html>
