<?php
require_once '../config/init.php';
requireLogin();

// Fetch all active products
$products_result = $db->conn->query("SELECT * FROM products WHERE is_active = 1 AND status='active'");
$products = [];
while($row = $products_result->fetch_assoc()) {
    $products[] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>All Products</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<div class="container mx-auto py-8">
<h1 class="text-3xl font-bold mb-6 text-center">All Products</h1>
<div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6">

<?php if (!empty($products)): ?>
    <?php foreach($products as $product): ?>
        <div class="bg-white rounded-lg shadow p-4 flex flex-col">
            <div class="h-48 flex items-center justify-center mb-4">
                <?php 
                    // Fix the image path for browser
                    $imgPath = $product['image_path'];
                    $imgPath = str_replace('../', '/', $imgPath); // remove ../ and make web path
                    
                    if (!empty($imgPath) && file_exists($_SERVER['DOCUMENT_ROOT'] . $imgPath)) {
                        echo "<img src='$imgPath' alt='".htmlspecialchars($product['name'])."' class='max-h-full object-contain'>";
                    } else {
                        echo "<div class='text-gray-400'>No Image</div>";
                    }
                ?>
            </div>
            <h2 class="font-semibold text-lg mb-2"><?php echo htmlspecialchars($product['name']); ?></h2>
            <p class="text-gray-600 mb-2">Price: ৳<?php echo number_format($product['price'], 2); ?></p>
            <p class="text-gray-500 text-sm"><?php echo htmlspecialchars($product['description']); ?></p>
        </div>
    <?php endforeach; ?>
<?php else: ?>
    <p class="col-span-full text-center text-gray-500">No products found.</p>
<?php endif; ?>

</div>
</div>

</body>
</html>
