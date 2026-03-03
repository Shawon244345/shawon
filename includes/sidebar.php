<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modern Admin Dashboard</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#1e40af',
                        secondary: '#64748b',
                        accent: '#3b82f6',
                        dark: '#1e293b',
                        light: '#f8fafc'
                    }
                }
            }
        }
    </script>
</head>

<body class="bg-gray-50">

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
                    <a href="index.php" class="flex items-center px-4 py-3 text-gray-700 bg-blue-50 rounded-lg border-l-4 border-blue-500">
                        <i class="bi bi-speedometer2 mr-3 text-blue-500"></i>
                        <span class="font-medium">Dashboard</span>
                    </a>
                </li>

                <li>
                    <a href="orders.php" class="flex items-center px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg">
                        <i class="bi bi-cart-check mr-3"></i>
                        <span class="font-medium">Orders</span>
                        <span class="ml-auto bg-red-100 text-red-800 text-xs px-2 py-1 rounded-full">5</span>
                    </a>
                </li>

                <li>
                    <a href="products.php" class="flex items-center px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg">
                        <i class="bi bi-box-seam mr-3"></i>
                        <span class="font-medium">Products</span>
                    </a>
                </li>

                <li>
                    <a href="expenses.php" class="flex items-center px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg">
                        <i class="bi bi-graph-down mr-3"></i>
                        <span class="font-medium">Expenses</span>
                    </a>
                </li>

                <li>
                    <a href="reports.php" class="flex items-center px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg">
                        <i class="bi bi-bar-chart-line mr-3"></i>
                        <span class="font-medium">Reports</span>
                    </a>
                </li>

                <li>
                    <a href="users.php" class="flex items-center px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg">
                        <i class="bi bi-people mr-3"></i>
                        <span class="font-medium">Users</span>
                    </a>
                </li>

                <li>
                    <a href="settings.php" class="flex items-center px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg">
                        <i class="bi bi-gear mr-3"></i>
                        <span class="font-medium">Settings</span>
                    </a>
                </li>

                <li>
                    <a href="apis.php" class="flex items-center px-4 py-3 text-gray-600 hover:bg-gray-50 rounded-lg">
                        <i class="bi bi-plug mr-3"></i>
                        <span class="font-medium">APIs</span>
                    </a>
                </li>

                <li>
                    <a href="/order-management/logout.php" class="flex items-center px-4 py-3 text-gray-600 hover:bg-red-100 rounded-lg">
                        <i class="bi bi-box-arrow-right mr-3 text-red-500"></i>
                        <span class="font-medium text-red-600">Logout</span>
                    </a>
                </li>
            </ul>
        </nav>

        <div class="absolute bottom-0 left-0 right-0 p-4 border-t border-gray-200 bg-white">
            <div class="flex items-center space-x-3">
                <div class="w-10 h-10 rounded-full bg-gradient-to-r from-purple-500 to-pink-500 flex items-center justify-center">
                    <span class="text-white font-medium">JD</span>
                </div>
                <div>
                    <p class="text-sm font-medium text-gray-900">John Doe</p>
                    <p class="text-xs text-gray-500">Administrator</p>
                </div>
            </div>
        </div>

    </div>

    <!-- Main Content -->
    <div id="main-content" class="lg:ml-64 min-h-screen transition-all duration-300 p-6">
        <!-- YOUR PAGE CONTENT HERE -->
    </div>

    <script>
        const sidebar = document.getElementById("sidebar");
        const overlay = document.getElementById("overlay");

        document.getElementById("mobile-menu-button").addEventListener("click", () => {
            sidebar.classList.toggle("-translate-x-full");
            overlay.classList.toggle("hidden");
        });

        overlay.addEventListener("click", () => {
            sidebar.classList.add("-translate-x-full");
            overlay.classList.add("hidden");
        });
    </script>

</body>
</html>
