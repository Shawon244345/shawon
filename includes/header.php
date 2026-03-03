<?php
// Fetch company name from settings table
$company_name = 'My Company';
if(isset($db)){
    $result = $db->conn->query("SELECT name FROM settings LIMIT 1");
    if($result && $row = $result->fetch_assoc()){
        $company_name = $row['name'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo isset($page_title) ? $page_title : 'Admin Dashboard'; ?></title>

<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

<script>
tailwind.config = {
    theme: {
        extend: {
            colors: {
                primary: '#1e40af',
                secondary: '#64748b',
                accent: '#3b82f6',
                danger: '#ef4444',
                warning: '#f59e0b',
                dark: '#1e293b',
                light: '#f8fafc'
            }
        }
    }
}
</script>
</head>

<body class="bg-gray-50">
    <!-- Modern Preloader -->
<!-- Modern Preloader with Company Name -->
<div id="preloader" class="fixed inset-0 bg-white flex flex-col items-center justify-center z-[9999]">
  <div class="relative w-16 h-16 mb-4">
    <div class="absolute w-16 h-16 rounded-full border-4 border-t-blue-500 border-b-blue-300 animate-spin-slow"></div>
    <div class="absolute w-12 h-12 top-2 left-2 rounded-full border-4 border-t-purple-500 border-b-purple-300 animate-spin-fast"></div>
    <div class="absolute w-8 h-8 top-4 left-4 rounded-full border-4 border-t-pink-500 border-b-pink-300 animate-spin-slower"></div>
  </div>
  <span class="text-lg font-bold text-gray-700"><?php echo htmlspecialchars($company_name); ?></span>
</div>

<style>
/* Custom spin speeds */
@keyframes spin-slow { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
@keyframes spin-fast { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
@keyframes spin-slower { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
.animate-spin-slow { animation: spin-slow 1.5s linear infinite; }
.animate-spin-fast { animation: spin-fast 0.8s linear infinite; }
.animate-spin-slower { animation: spin-slower 2s linear infinite; }
</style>

<script>
// Preloader fade out after full page load
window.addEventListener('load', function() {
  const preloader = document.getElementById('preloader');
  if(preloader){
    preloader.style.opacity = '0';
    preloader.style.transition = 'opacity 0.5s ease';
    setTimeout(()=>{ preloader.style.display = 'none'; }, 500);
  }
});
</script>



<!-- Mobile Menu Button -->
<div class="lg:hidden fixed top-4 left-4 z-50">
    <button id="mobile-menu-button" class="p-2 rounded-md bg-white shadow-md text-gray-700 hover:bg-gray-100 transition-colors">
        <i class="bi bi-list text-xl"></i>
    </button>
</div>

<!-- Overlay for mobile -->
<div id="overlay" class="fixed inset-0 bg-black bg-opacity-40 hidden z-30 lg:hidden"></div>

<!-- Sidebar -->
<div id="sidebar" class="fixed top-0 left-0 z-40 w-64 h-screen bg-white shadow-lg transform -translate-x-full lg:translate-x-0 transition-transform duration-300">

    <div class="flex items-center justify-between p-4 border-b border-gray-200">
        <div class="flex items-center space-x-3">
            <div class="w-10 h-10 rounded-lg bg-gradient-to-r from-blue-500 to-indigo-600 flex items-center justify-center">
                <i class="bi bi-layers text-white text-lg"></i>
            </div>
            <h1 class="text-xl font-bold text-gray-800">Admin Panel</h1>
        </div>
    </div>

    <nav class="mt-6 px-4">
        <ul class="space-y-2">
            <li>
                <a href="index.php" class="flex items-center px-4 py-3 text-gray-700 <?php echo basename($_SERVER['PHP_SELF'])=='index.php'?'bg-blue-50 border-l-4 border-blue-500 rounded-lg':''; ?>">
                    <i class="bi bi-speedometer2 mr-3 text-blue-500"></i>
                    <span class="font-medium">Dashboard</span>
                </a>
            </li>
           <li>
    <div class="px-4 py-3 text-gray-600">
        <div class="flex items-center">
            <i class="bi bi-cart-check mr-3"></i>
            <span class="font-medium">Orders</span>
            <?php
                $pending_count = 0;
                if(isset($db)){
                    $result = $db->conn->query("SELECT COUNT(*) as total FROM orders WHERE status='pending'");
                    if($result) { $row = $result->fetch_assoc(); $pending_count=$row['total']; }
                }
                if($pending_count>0): ?>
                <span class="ml-auto bg-red-100 text-red-800 text-xs px-2 py-1 rounded-full"><?php echo $pending_count; ?></span>
            <?php endif; ?>
            <i class="bi bi-chevron-down ml-1 text-sm transition-transform duration-200"></i>
        </div>
        
        <!-- Submenu -->
        <div class="submenu mt-2 pl-7 space-y-1 hidden">
            <a href="orders.php" class="block py-2 text-sm text-gray-600 hover:text-gray-900 hover:bg-gray-50 rounded-lg px-3">
                View Orders
                <?php if($pending_count>0): ?>
                    <span class="ml-2 bg-red-100 text-red-800 text-xs px-2 py-0.5 rounded-full"><?php echo $pending_count; ?></span>
                <?php endif; ?>
            </a>
            <a href="create_order.php" class="block py-2 text-sm text-gray-600 hover:text-gray-900 hover:bg-gray-50 rounded-lg px-3">
                Create New Order
            </a>
        </div>
    </div>
</li>
  <li>
                    <a href="../fraud.php" class="flex items-center px-4 py-3 rounded-xl text-gray-700 hover:bg-gray-50 hover:text-gray-900 transition-all duration-200 mobile-tap-target">
                        <i class="bi bi-shield-exclamation mr-3 text-lg text-gray-500"></i>
                        <span class="font-medium">Fraud Check</span>
                    </a>
                </li>

          <li class="relative">
    <button class="flex items-center justify-between w-full px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg focus:outline-none" onclick="toggleSubMenu('productsSubMenu')">
        <div class="flex items-center">
            <i class="bi bi-box-seam mr-3"></i>
            <span class="font-medium">Products</span>
        </div>
        <i class="bi bi-chevron-down"></i>
    </button>
    <ul id="productsSubMenu" class="ml-8 mt-2 space-y-1 hidden">
        <li>
            <a href="products.php" class="flex items-center px-4 py-2 text-gray-600 hover:bg-gray-50 rounded-lg">
                <span>All Products</span>
            </a>
        </li>
        <li>
            <a href="stock.php" class="flex items-center px-4 py-2 text-gray-600 hover:bg-gray-50 rounded-lg">
                <span>Stock</span>
            </a>
        </li>
    </ul>
</li>
<!-- Pre Orders Menu with Font Awesome -->
<li class="relative">
    <button class="flex items-center justify-between w-full px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg focus:outline-none" onclick="toggleSubMenu('preOrdersSubMenu')">
        <div class="flex items-center">
            <i class="fas fa-clock mr-3"></i>
            <span class="font-medium">Pre Orders</span>
        </div>
        <i class="fas fa-chevron-down"></i>
    </button>
    <ul id="preOrdersSubMenu" class="ml-8 mt-2 space-y-1 hidden">
        <li>
            <a href="pre.php" class="flex items-center px-4 py-2 text-gray-600 hover:bg-gray-50 rounded-lg <?php echo $active_menu == 'pre_analytics' ? 'bg-blue-50 text-blue-600' : ''; ?>">
                <i class="fas fa-chart-bar mr-2"></i>
                <span>Analytics</span>
            </a>
        </li>
        <li>
            <a href="pre_list.php" class="flex items-center px-4 py-2 text-gray-600 hover:bg-gray-50 rounded-lg <?php echo $active_menu == 'pre_orders' ? 'bg-blue-50 text-blue-600' : ''; ?>">
                <i class="fas fa-tasks mr-2"></i>
                <span>Manage P.O.</span>
            </a>
        </li>
    </ul>
</li>

<script>
function toggleSubMenu(id) {
    const menu = document.getElementById(id);
    menu.classList.toggle('hidden');
}
</script>
<li>
    <a href="analytics.php" class="flex items-center px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg">
        <i class="bi bi-graph-up mr-3"></i>
        <span class="font-medium">Analytics</span>
    </a>
</li>
<li>
    <a href="profile.php" class="flex items-center px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg">
        <i class="bi bi-person-circle mr-3"></i>
        <span class="font-medium">Profile</span>
    </a>
</li>
<li>
    <a href="../pwa/" class="flex items-center px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg">
        <i class="bi bi-download mr-3"></i>
        <span class="font-medium">Download App</span>
    </a>
</li>

<li class="relative">
    <button class="flex items-center justify-between w-full px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg focus:outline-none" onclick="toggleSubMenu('settingsSubMenu')">
        <div class="flex items-center">
            <i class="bi bi-gear mr-3"></i>
            <span class="font-medium">Settings</span>
        </div>
        <i class="bi bi-chevron-down"></i>
    </button>
    <ul id="settingsSubMenu" class="ml-8 mt-2 space-y-1 hidden">
        <li>
            <a href="settings.php" class="flex items-center px-4 py-2 text-gray-600 hover:bg-gray-50 rounded-lg">
                <span>General Settings</span>
            </a>
        </li>
        <li>
            <a href="shipping.php" class="flex items-center px-4 py-2 text-gray-600 hover:bg-gray-50 rounded-lg">
                <span>Shipping</span>
            </a>
        </li>
    </ul>
</li>

<li>
    <a href="users.php" class="flex items-center px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg">
        <i class="bi bi-people mr-3"></i>
        <span class="font-medium">Users</span>
    </a>
</li>

<script>
function toggleSubMenu(id) {
    const menu = document.getElementById(id);
    menu.classList.toggle('hidden');
}
</script>

            <li>
    <a href="/auth/logout.php" class="flex items-center px-4 py-3 text-gray-600 hover:bg-red-100 rounded-lg">
        <i class="bi bi-box-arrow-right mr-3 text-red-500"></i>
        <span class="font-medium text-red-600">Logout</span>
    </a>
</li>


    <!-- User Info -->
    <div class="absolute bottom-0 left-0 right-0 p-4 border-t border-gray-200 bg-white">
        <div class="flex items-center space-x-3">
            <div class="w-10 h-10 rounded-full bg-gradient-to-r from-purple-500 to-pink-500 flex items-center justify-center">
                <span class="text-white font-medium">
                    <?php
                        $user_initials="A";
                        if(isset($_SESSION['user_name'])){
                            $parts = explode(' ', $_SESSION['user_name']);
                            $user_initials='';
                            foreach($parts as $p){ $user_initials .= strtoupper(substr($p,0,1)); if(strlen($user_initials)>=2) break; }
                        }
                        echo $user_initials;
                    ?>
                </span>
            </div>
            <div>
                <p class="text-sm font-medium text-gray-900"><?php echo isset($_SESSION['user_name'])?$_SESSION['user_name']:'Admin'; ?></p>
                <p class="text-xs text-gray-500">Administrator</p>
            </div>
        </div>
    </div>
</div>

<!-- Main Content -->
<div id="main-content" class="lg:ml-64 min-h-screen transition-all duration-300 p-6">
    <!-- Top bar -->

<script>
// Mobile sidebar toggle (keep existing)
const sidebar = document.getElementById("sidebar");
const overlay = document.getElementById("overlay");

document.getElementById("mobile-menu-button").addEventListener("click", ()=>{
    sidebar.classList.toggle("-translate-x-full");
    overlay.classList.toggle("hidden");
});

overlay.addEventListener("click", ()=>{
    sidebar.classList.add("-translate-x-full");
    overlay.classList.add("hidden");
});

// NEW: Submenu toggle for Orders
document.addEventListener('DOMContentLoaded', function() {
    const orderMenuItem = document.querySelector('li:has(.bi-cart-check)');
    
    if (orderMenuItem) {
        const chevronIcon = orderMenuItem.querySelector('.bi-chevron-down');
        const submenu = orderMenuItem.querySelector('.submenu');
        
        // Find the clickable area (the parent div with px-4 py-3)
        const clickableArea = orderMenuItem.querySelector('.px-4.py-3');
        
        if (clickableArea && submenu && chevronIcon) {
            clickableArea.addEventListener('click', function(e) {
                // Prevent triggering when clicking on submenu links
                if (!e.target.closest('a')) {
                    submenu.classList.toggle('hidden');
                    chevronIcon.classList.toggle('rotate-180');
                }
            });
        }
    }
});
</script>
</body>
</html>
