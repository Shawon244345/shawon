<?php
// config.php

session_start();
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Database configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'damalbdc_shoes_management');
define('DB_USER', 'damalbdc_shoes_management');
define('DB_PASS', 'shoes_management');

// Database connection
function getConnection() {
    static $conn = null;
    if ($conn === null) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($conn->connect_error) {
            die("Connection failed: " . $conn->connect_error);
        }
    }
    return $conn;
}

// Get all active products
function getProducts($limit = 12) {
    $conn = getConnection();
    $sql = "SELECT * FROM products WHERE is_active = 1 AND status='active' LIMIT ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    $products = [];
    
    while ($row = $result->fetch_assoc()) {
        $row['variants'] = getProductVariants($row['id']);
        $products[] = $row;
    }
    
    return $products;
}

// Get product variants
function getProductVariants($product_id) {
    $conn = getConnection();
    $sql = "SELECT id, size, color, stock FROM product_variants WHERE product_id = ? AND stock > 0 ORDER BY size, color";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->fetch_all(MYSQLI_ASSOC);
}

// Get single variant
function getVariantById($variant_id) {
    $conn = getConnection();
    $sql = "SELECT pv.*, p.name, p.price, p.image_path, p.sku 
            FROM product_variants pv 
            JOIN products p ON p.id = pv.product_id 
            WHERE pv.id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $variant_id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->fetch_assoc();
}

// Get shipping areas
function getShippingAreas() {
    $conn = getConnection();
    $result = $conn->query("SELECT * FROM shipping_areas WHERE is_active = 1");
    return $result->fetch_all(MYSQLI_ASSOC);
}

// Cart functions
function getCartTotal() {
    $total = 0;
    if (!empty($_SESSION['cart'])) {
        foreach ($_SESSION['cart'] as $item) {
            $total += $item['price'] * $item['quantity'];
        }
    }
    return $total;
}

function getCartCount() {
    $count = 0;
    if (!empty($_SESSION['cart'])) {
        foreach ($_SESSION['cart'] as $item) {
            $count += $item['quantity'];
        }
    }
    return $count;
}

// Add to cart
function addToCart($variantId, $quantity) {
    $variant = getVariantById($variantId);
    
    if ($variant && $variant['stock'] >= $quantity) {
        $key = 'item_' . $variantId;
        
        if (isset($_SESSION['cart'][$key])) {
            $newQuantity = $_SESSION['cart'][$key]['quantity'] + $quantity;
            if ($newQuantity <= $variant['stock']) {
                $_SESSION['cart'][$key]['quantity'] = $newQuantity;
                return true;
            }
        } else {
            $_SESSION['cart'][$key] = [
                'variant_id' => $variant['id'],
                'product_id' => $variant['product_id'],
                'name'       => $variant['name'],
                'sku'        => $variant['sku'],
                'price'      => $variant['price'],
                'image'      => $variant['image_path'],
                'size'       => $variant['size'],
                'color'      => $variant['color'],
                'stock'      => $variant['stock'],
                'quantity'   => $quantity
            ];
            return true;
        }
    }
    return false;
}

// Place order
function placeOrder($customerData) {
    $conn = getConnection();
    
    // Calculate totals
    $subtotal = getCartTotal();
    $shippingCharge = 0;
    
    // Get shipping charge
    $shippingAreas = getShippingAreas();
    foreach ($shippingAreas as $area) {
        if ($area['id'] == $customerData['shipping_area_id']) {
            $shippingCharge = $area['charge'];
            break;
        }
    }
    
    $totalAmount = $subtotal + $shippingCharge;
    $orderNumber = 'ORD' . date('YmdHis') . rand(100, 999);
    
    $conn->begin_transaction();
    
    try {
        // Insert order
        $stmt = $conn->prepare("
            INSERT INTO orders (
                order_number, 
                customer_name, 
                customer_phone, 
                customer_address, 
                shipping_area_id, 
                total_amount,
                subtotal,
                status, 
                notes
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', ?)
        ");
        
        $stmt->bind_param("ssssidds", 
            $orderNumber, 
            $customerData['customer_name'], 
            $customerData['customer_phone'],
            $customerData['customer_address'], 
            $customerData['shipping_area_id'], 
            $totalAmount,
            $subtotal,
            $customerData['notes']
        );
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to create order: " . $stmt->error);
        }
        
        $orderId = $conn->insert_id;
        
        // Insert order items
        foreach ($_SESSION['cart'] as $item) {
            // Check stock
            $checkStmt = $conn->prepare("SELECT stock FROM product_variants WHERE id = ?");
            $checkStmt->bind_param("i", $item['variant_id']);
            $checkStmt->execute();
            $variantStock = $checkStmt->get_result()->fetch_assoc()['stock'];
            
            if ($variantStock < $item['quantity']) {
                throw new Exception("Insufficient stock for {$item['name']}");
            }
            
            // Insert item
            $itemStmt = $conn->prepare("
                INSERT INTO order_items (order_id, product_id, variant_id, quantity, price)
                VALUES (?, ?, ?, ?, ?)
            ");
            $itemStmt->bind_param("iiidd", 
                $orderId, 
                $item['product_id'], 
                $item['variant_id'], 
                $item['quantity'], 
                $item['price']
            );
            
            if (!$itemStmt->execute()) {
                throw new Exception("Failed to add order items");
            }
            
            // Update stock
            $updateStmt = $conn->prepare("UPDATE product_variants SET stock = stock - ? WHERE id = ?");
            $updateStmt->bind_param("ii", $item['quantity'], $item['variant_id']);
            $updateStmt->execute();
        }
        
        $conn->commit();
        
        // Return order info
        return [
            'success' => true,
            'order_id' => $orderId,
            'order_number' => $orderNumber,
            'customer_name' => $customerData['customer_name'],
            'customer_phone' => $customerData['customer_phone'],
            'customer_address' => $customerData['customer_address'],
            'subtotal' => $subtotal,
            'shipping_charge' => $shippingCharge,
            'total_amount' => $totalAmount
        ];
        
    } catch (Exception $e) {
        $conn->rollback();
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}
?>