<?php
// index.php
require_once 'config.php';

// Handle Add to Cart
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_cart'])) {
    $variantId = intval($_POST['variant_id']);
    $quantity = intval($_POST['quantity']);
    
    if (addToCart($variantId, $quantity)) {
        header("Location: cart.php");
        exit;
    } else {
        $error = "Failed to add item to cart. Please check stock availability.";
    }
}

$products = getProducts(1100);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <title>Home - Ego Luck</title>
    <!-- Tailwind CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        /* Custom CSS for better mobile experience */
        @media (max-width: 640px) {
            .product-card {
                min-height: auto;
            }
            .product-image {
                height: 180px;
            }
        }
        
        @media (min-width: 641px) and (max-width: 768px) {
            .product-image {
                height: 220px;
            }
        }
        
        @media (min-width: 769px) {
            .product-image {
                height: 260px;
            }
        }
        
        /* Smooth transitions */
        .transition-all {
            transition: all 0.3s ease;
        }
        
        /* Better touch targets for mobile */
        button, select, input {
            min-height: 44px;
        }
        
        .quantity-btn {
            min-width: 44px;
            min-height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
    </style>
</head>
<body class="bg-gray-50 font-sans antialiased">

    <!-- Header -->
    <header class="bg-white shadow-sm sticky top-0 z-50 w-full">
        <div class="container mx-auto px-4 py-3 flex justify-between items-center">
            <a href="index.php" class="text-xl font-bold text-gray-900 flex items-center gap-2 hover:text-green-600 transition-colors">
                <i class="bi bi-shoe text-green-600 text-2xl"></i>
                <span class="hidden sm:inline">Ego Luck</span>
            </a>
            
            <!-- Mobile menu button -->
            <button id="mobileMenuBtn" class="md:hidden text-gray-700">
                <i class="bi bi-list text-2xl"></i>
            </button>
            
            <!-- Desktop Navigation -->
            <nav class="hidden md:block">
                <ul class="flex gap-6 items-center">
                    <li>
                        <a href="index.php" class="text-gray-700 hover:text-green-600 transition-colors flex items-center gap-2 font-medium">
                            <i class="bi bi-house"></i>
                            <span>Home</span>
                        </a>
                    </li>
                    <li>
                        <a href="cart.php" class="relative text-gray-700 hover:text-green-600 transition-colors flex items-center gap-2 font-medium">
                            <i class="bi bi-cart3"></i>
                            <span>Cart</span>
                            <?php if (getCartCount() > 0): ?>
                                <span class="absolute -top-2 -right-3 bg-red-500 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center animate-bounce">
                                    <?php echo getCartCount(); ?>
                                </span>
                            <?php endif; ?>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
        
        <!-- Mobile Navigation -->
        <div id="mobileMenu" class="md:hidden bg-white border-t hidden px-4 py-3 shadow-inner">
            <div class="flex flex-col gap-3">
                <a href="index.php" class="text-gray-700 hover:text-green-600 transition-colors flex items-center gap-3 py-2 border-b border-gray-100">
                    <i class="bi bi-house text-lg"></i>
                    <span class="font-medium">Home</span>
                </a>
                <a href="cart.php" class="text-gray-700 hover:text-green-600 transition-colors flex items-center gap-3 py-2">
                    <i class="bi bi-cart3 text-lg"></i>
                    <span class="font-medium">Cart</span>
                    <?php if (getCartCount() > 0): ?>
                        <span class="ml-auto bg-red-500 text-white text-xs rounded-full px-2 py-1">
                            <?php echo getCartCount(); ?> items
                        </span>
                    <?php endif; ?>
                </a>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="container mx-auto px-4 py-6">
        <!-- Hero Section -->
        <div class="text-center mb-8 md:mb-12">
            <h1 class="text-2xl md:text-4xl font-bold text-gray-900 mb-3">Premium Footwear Collection</h1>
            <p class="text-gray-600 text-sm md:text-base max-w-2xl mx-auto">Discover the perfect pair for every occasion. Comfort meets style in our curated collection.</p>
        </div>

        <?php if (isset($error)): ?>
            <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg mb-6 animate-fadeIn">
                <div class="flex items-center gap-2">
                    <i class="bi bi-exclamation-circle"></i>
                    <span><?php echo $error; ?></span>
                </div>
            </div>
        <?php endif; ?>

        <!-- Products Grid - 2 per row on mobile, 3 on tablet, 4 on desktop -->
        <div class="grid grid-cols-2 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4 md:gap-6">
            <?php foreach ($products as $product): ?>
                <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-all duration-300 overflow-hidden flex flex-col h-full product-card border border-gray-100">
                    <!-- Stock Badge -->
                    <div class="px-4 pt-4">
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold <?php echo $product['variants'] ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                            <i class="bi bi-circle-fill text-[8px] mr-1"></i>
                            <?php echo $product['variants'] ? 'In Stock' : 'Out of Stock'; ?>
                        </span>
                    </div>
                    
                    <!-- Product Image -->
                    <div class="p-4">
                        <div class="relative overflow-hidden rounded-lg bg-gray-100 product-image">
                            <img src="../<?php echo htmlspecialchars($product['image_path']); ?>" 
                                 alt="<?php echo htmlspecialchars($product['name']); ?>"
                                 class="w-full h-full object-cover hover:scale-105 transition-transform duration-300">
                        </div>
                    </div>
                    
                    <!-- Product Info -->
                    <div class="px-4 pb-4 flex flex-col flex-grow">
                        <h3 class="font-semibold text-gray-900 text-sm md:text-base mb-2 line-clamp-2 h-10">
                            <?php echo htmlspecialchars($product['name']); ?>
                        </h3>
                        
                        <div class="flex items-center justify-between mb-4">
                            <div class="text-green-600 font-bold text-lg">৳<?php echo number_format($product['price'], 2); ?></div>
                            <?php if ($product['rating']): ?>
                                <div class="flex items-center gap-1 text-amber-500">
                                    <i class="bi bi-star-fill text-sm"></i>
                                    <span class="text-sm font-medium"><?php echo $product['rating']; ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Product Form -->
                        <?php if ($product['variants']): ?>
                            <form method="POST" class="mt-auto space-y-3">
                                <!-- Size & Color Selector -->
                                <div class="relative">
                                    <select name="variant_id" required 
                                            class="w-full px-3 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-green-500 outline-none transition-all appearance-none bg-white text-sm">
                                        <option value="" disabled selected>Select Size & Color</option>
                                        <?php foreach ($product['variants'] as $variant): ?>
                                            <option value="<?php echo $variant['id']; ?>">
                                                <?php echo htmlspecialchars($variant['size']); ?> | 
                                                <?php echo htmlspecialchars($variant['color']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <i class="bi bi-chevron-down absolute right-3 top-1/2 transform -translate-y-1/2 text-gray-400 pointer-events-none"></i>
                                </div>

                                <!-- Quantity Selector -->
                                <div class="flex items-center justify-between">
                                    <span class="text-sm text-gray-600 font-medium">Quantity:</span>
                                    <div class="flex items-center gap-2">
                                        <button type="button" 
                                                class="quantity-btn bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors"
                                                onclick="decreaseQty(this)">
                                            <i class="bi bi-dash-lg text-gray-700"></i>
                                        </button>
                                        <input type="number" 
                                               name="quantity" 
                                               value="1" 
                                               min="1" 
                                               max="10"
                                               class="w-12 text-center border border-gray-300 rounded-lg py-2 text-sm focus:outline-none focus:border-green-500">
                                        <button type="button" 
                                                class="quantity-btn bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors"
                                                onclick="increaseQty(this)">
                                            <i class="bi bi-plus-lg text-gray-700"></i>
                                        </button>
                                    </div>
                                </div>

                                <!-- Add to Cart Button -->
                                <button type="submit" 
                                        name="add_to_cart" 
                                        class="w-full bg-green-600 hover:bg-green-700 text-white font-medium py-3 rounded-lg transition-all duration-300 flex items-center justify-center gap-2 text-sm md:text-base">
                                    <i class="bi bi-cart-plus"></i>
                                    <span>Add to Cart</span>
                                </button>
                            </form>
                        <?php else: ?>
                            <!-- Out of Stock State -->
                            <button class="w-full bg-gray-100 text-gray-500 font-medium py-3 rounded-lg cursor-not-allowed flex items-center justify-center gap-2 text-sm md:text-base mt-auto">
                                <i class="bi bi-x-circle"></i>
                                <span>Out of Stock</span>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <!-- Load More Button (Optional) -->
        <div class="text-center mt-10">
            <button class="bg-white text-green-600 border border-green-600 hover:bg-green-50 font-medium px-6 py-3 rounded-lg transition-all duration-300 flex items-center gap-2 mx-auto">
                <i class="bi bi-arrow-clockwise"></i>
                <span>Load More Products</span>
            </button>
        </div>
    </main>

    <!-- Footer -->
    <footer class="bg-gray-900 text-white mt-12 md:mt-16">
        <div class="container mx-auto px-4 py-8 md:py-10">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-8 md:gap-12">
                <!-- Brand Info -->
                <div class="space-y-4">
                    <div class="flex items-center gap-3">
                        <i class="bi bi-shoe text-green-400 text-3xl"></i>
                        <span class="text-xl font-bold">Ego Luck</span>
                    </div>
                    <p class="text-gray-300 text-sm md:text-base leading-relaxed">
                        Premium footwear for every occasion. Quality shoes that combine comfort, style, and durability.
                    </p>
                    <div class="flex gap-4 pt-2">
                        <a href="#" class="text-gray-300 hover:text-green-400 transition-colors">
                            <i class="bi bi-facebook text-xl"></i>
                        </a>
                        <a href="#" class="text-gray-300 hover:text-green-400 transition-colors">
                            <i class="bi bi-instagram text-xl"></i>
                        </a>
                        <a href="#" class="text-gray-300 hover:text-green-400 transition-colors">
                            <i class="bi bi-twitter text-xl"></i>
                        </a>
                    </div>
                </div>
                
                <!-- Contact Info -->
                <div class="space-y-4">
                    <h3 class="text-lg font-bold mb-4">Contact Information</h3>
                    <div class="space-y-3">
                        <div class="flex items-center gap-3">
                            <i class="bi bi-telephone text-green-400"></i>
                            <span class="text-gray-300">+880 1234 567890</span>
                        </div>
                        <div class="flex items-center gap-3">
                            <i class="bi bi-envelope text-green-400"></i>
                            <span class="text-gray-300">info@shoestore.com</span>
                        </div>
                        <div class="flex items-center gap-3">
                            <i class="bi bi-geo-alt text-green-400"></i>
                            <span class="text-gray-300">123 Street, Dhaka, Bangladesh</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Copyright -->
            <div class="border-t border-gray-800 mt-8 pt-6 text-center">
                <p class="text-gray-400 text-sm">
                    &copy; <?php echo date('Y'); ?> ShoeStore. All rights reserved. | 
                    <a href="#" class="hover:text-green-400 transition-colors">Privacy Policy</a> • 
                    <a href="#" class="hover:text-green-400 transition-colors">Terms of Service</a>
                </p>
            </div>
        </div>
    </footer>

    <script>
        // Mobile Menu Toggle
        document.getElementById('mobileMenuBtn').addEventListener('click', function() {
            const mobileMenu = document.getElementById('mobileMenu');
            mobileMenu.classList.toggle('hidden');
        });
        
        // Quantity Controls
        function increaseQty(btn) {
            const input = btn.parentElement.querySelector('input[name="quantity"]');
            let value = parseInt(input.value) || 1;
            if (value < 10) {
                input.value = value + 1;
                input.dispatchEvent(new Event('change'));
            }
        }

        function decreaseQty(btn) {
            const input = btn.parentElement.querySelector('input[name="quantity"]');
            let value = parseInt(input.value) || 1;
            if (value > 1) {
                input.value = value - 1;
                input.dispatchEvent(new Event('change'));
            }
        }
        
        // Close mobile menu when clicking outside
        document.addEventListener('click', function(event) {
            const mobileMenu = document.getElementById('mobileMenu');
            const menuBtn = document.getElementById('mobileMenuBtn');
            
            if (!mobileMenu.contains(event.target) && !menuBtn.contains(event.target)) {
                mobileMenu.classList.add('hidden');
            }
        });
        
        // Prevent form submission on quantity input change
        document.querySelectorAll('input[name="quantity"]').forEach(input => {
            input.addEventListener('change', function(e) {
                e.preventDefault();
            });
        });
    </script>
</body>
</html>