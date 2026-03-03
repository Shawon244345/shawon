<?php
// admin/includes/header.php
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Admin Panel - bKash Payments</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            background: #f0f2f5;
            overflow-x: hidden;
        }

        .container {
            display: flex;
            min-height: 100vh;
            position: relative;
        }

        /* Sidebar Styles */
        .sidebar {
            width: 280px;
            background: linear-gradient(180deg, #1a1a2e 0%, #16213e 100%);
            color: white;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            transition: all 0.3s ease;
            z-index: 1000;
            left: 0;
            top: 0;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
        }

        .sidebar.closed {
            left: -280px;
        }

        .sidebar-header {
            padding: 25px 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            background: rgba(0,0,0,0.2);
        }

        .sidebar-header img {
            width: 120px;
            margin-bottom: 10px;
            filter: brightness(0) invert(1);
        }

        .sidebar-header h3 {
            font-size: 18px;
            color: #fff;
            font-weight: 500;
            letter-spacing: 0.5px;
        }

        .sidebar-header p {
            font-size: 12px;
            color: #a8b2d1;
            margin-top: 5px;
        }

        .nav {
            list-style: none;
            padding: 20px 10px;
        }

        .nav li {
            margin-bottom: 5px;
        }

        .nav a {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: #a8b2d1;
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.3s ease;
            font-size: 14px;
            font-weight: 500;
        }

        .nav a i {
            width: 24px;
            font-size: 18px;
            margin-right: 12px;
            text-align: center;
        }

        .nav a:hover {
            background: rgba(226, 19, 110, 0.2);
            color: white;
        }

        .nav a.active {
            background: #e2136e;
            color: white;
            box-shadow: 0 4px 10px rgba(226, 19, 110, 0.3);
        }

        .nav a.active i {
            color: white;
        }

        .nav .nav-label {
            flex: 1;
        }

        .nav .badge {
            background: #e2136e;
            color: white;
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            margin-left: 8px;
        }

        /* Main Content */
        .main {
            flex: 1;
            margin-left: 280px;
            transition: margin-left 0.3s ease;
            width: 100%;
        }

        .main.expanded {
            margin-left: 0;
        }

        /* Top Bar */
        .top-bar {
            background: white;
            padding: 15px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            position: sticky;
            top: 0;
            z-index: 99;
        }

        .menu-toggle {
            display: none;
            background: none;
            border: none;
            font-size: 24px;
            color: #333;
            cursor: pointer;
            padding: 5px;
            margin-right: 15px;
        }

        .menu-toggle:hover {
            color: #e2136e;
        }

        .page-title {
            font-size: 20px;
            color: #333;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .page-title i {
            color: #e2136e;
            font-size: 24px;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .user-dropdown {
            position: relative;
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            padding: 8px 12px;
            border-radius: 8px;
            transition: background 0.3s;
        }

        .user-dropdown:hover {
            background: #f8f9fa;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            background: #e2136e;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 18px;
        }

        .user-info-text {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
            color: #333;
            font-size: 14px;
        }

        .user-role {
            font-size: 12px;
            color: #999;
        }

        .logout-btn {
            background: #fee;
            color: #e2136e;
            padding: 8px 16px;
            text-decoration: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .logout-btn:hover {
            background: #fdd;
            transform: translateY(-2px);
        }

        .content {
            padding: 25px;
        }

        /* Cards */
        .card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            transition: transform 0.3s, box-shadow 0.3s;
        }

        .card:hover {
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }

        .card-title {
            font-size: 18px;
            margin-bottom: 20px;
            color: #333;
            border-bottom: 1px solid #eee;
            padding-bottom: 15px;
            font-weight: 600;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        /* Tables */
        .table-responsive {
            overflow-x: auto;
            margin: 0 -5px;
            padding: 0 5px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            min-width: 600px;
        }

        th {
            background: #f8f9fa;
            padding: 15px 12px;
            text-align: left;
            border-bottom: 2px solid #e2136e;
            font-weight: 600;
            color: #555;
            font-size: 13px;
            white-space: nowrap;
        }

        td {
            padding: 15px 12px;
            border-bottom: 1px solid #eee;
            color: #666;
            font-size: 14px;
        }

        tr:hover td {
            background: #f8f9fa;
        }

        /* Badges */
        .badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
            white-space: nowrap;
        }

        .badge-success {
            background: #d4edda;
            color: #155724;
        }

        .badge-warning {
            background: #fff3cd;
            color: #856404;
        }

        .badge-danger {
            background: #f8d7da;
            color: #721c24;
        }

        .badge-info {
            background: #d1ecf1;
            color: #0c5460;
        }

        /* Buttons */
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s;
        }

        .btn-primary {
            background: #e2136e;
            color: white;
        }

        .btn-primary:hover {
            background: #c40c5e;
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(226, 19, 110, 0.3);
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #5a6268;
        }

        .btn-success {
            background: #28a745;
            color: white;
        }

        .btn-success:hover {
            background: #218838;
        }

        .btn-danger {
            background: #dc3545;
            color: white;
        }

        .btn-sm {
            padding: 5px 12px;
            font-size: 12px;
        }

        /* Forms */
        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #555;
            font-weight: 500;
            font-size: 14px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #eef2f7;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: #e2136e;
            outline: none;
            box-shadow: 0 0 0 3px rgba(226, 19, 110, 0.1);
        }

        /* Grid */
        .row {
            display: flex;
            flex-wrap: wrap;
            gap: 25px;
            margin-bottom: 25px;
        }

        .col-3 {
            flex: 1;
            min-width: 250px;
        }

        .col-4 {
            flex: 1;
            min-width: 300px;
        }

        /* Stats */
        .stat-box {
            background: white;
            padding: 25px;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            transition: transform 0.3s;
            height: 100%;
        }

        .stat-box:hover {
            transform: translateY(-5px);
        }

        .stat-box h3 {
            color: #666;
            font-size: 14px;
            margin-bottom: 15px;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-value {
            font-size: 32px;
            font-weight: bold;
            color: #e2136e;
            margin-bottom: 5px;
        }

        .stat-label {
            color: #999;
            font-size: 13px;
        }

        /* Alerts */
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .alert-info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }

        .alert i {
            font-size: 20px;
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            justify-content: center;
            align-items: center;
            z-index: 2000;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .modal-content {
            background: white;
            border-radius: 12px;
            padding: 30px;
            max-width: 500px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
            animation: slideUp 0.3s ease;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .modal-header h3 {
            font-size: 20px;
            color: #333;
        }

        .close {
            font-size: 28px;
            cursor: pointer;
            color: #999;
            transition: color 0.3s;
        }

        .close:hover {
            color: #333;
        }

        /* Action buttons */
        .action-btn {
            background: none;
            border: none;
            color: #e2136e;
            cursor: pointer;
            margin: 0 5px;
            font-size: 14px;
            padding: 5px;
            transition: all 0.3s;
        }

        .action-btn:hover {
            color: #c40c5e;
            transform: scale(1.1);
        }

        /* Loading Spinner */
        .spinner {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid #f3f3f3;
            border-top: 3px solid #e2136e;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Responsive Design */
        @media (min-width: 1400px) {
            .container {
                max-width: 1400px;
                margin: 0 auto;
            }
        }

        @media (max-width: 1024px) {
            .col-3, .col-4 {
                min-width: 200px;
            }
            
            .stat-value {
                font-size: 28px;
            }
        }

        @media (max-width: 768px) {
            .menu-toggle {
                display: block;
            }

            .sidebar {
                left: -280px;
                box-shadow: none;
            }

            .sidebar.open {
                left: 0;
                box-shadow: 2px 0 20px rgba(0,0,0,0.2);
            }

            .main {
                margin-left: 0;
            }

            .top-bar {
                padding: 12px 15px;
            }

            .user-info {
                gap: 10px;
            }

            .user-info-text {
                display: none;
            }

            .user-avatar {
                width: 35px;
                height: 35px;
                font-size: 16px;
            }

            .logout-btn span {
                display: none;
            }

            .logout-btn i {
                margin: 0;
            }

            .content {
                padding: 15px;
            }

            .row {
                gap: 15px;
            }

            .col-3, .col-4 {
                min-width: 100%;
            }

            .card {
                padding: 20px;
            }

            .card-title {
                font-size: 16px;
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }

            .btn {
                padding: 8px 16px;
                font-size: 13px;
            }

            .stat-box {
                padding: 20px;
            }

            .stat-value {
                font-size: 24px;
            }
        }

        @media (max-width: 480px) {
            .top-bar {
                flex-direction: column;
                gap: 10px;
                align-items: flex-start;
            }

            .user-info {
                width: 100%;
                justify-content: space-between;
            }

            .modal-content {
                padding: 20px;
                width: 95%;
            }

            .alert {
                flex-direction: column;
                text-align: center;
            }

            .table-responsive {
                margin: 0 -10px;
            }

            table {
                font-size: 13px;
            }

            th, td {
                padding: 10px 8px;
            }
        }

        /* Print Styles */
        @media print {
            .sidebar,
            .top-bar,
            .btn,
            .action-btn,
            .modal,
            .alert {
                display: none !important;
            }

            .main {
                margin: 0;
            }

            .card {
                box-shadow: none;
                border: 1px solid #ddd;
            }
        }

        /* Utility Classes */
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .mt-20 { margin-top: 20px; }
        .mb-20 { margin-bottom: 20px; }
        .p-20 { padding: 20px; }
        .w-100 { width: 100%; }
        .d-none { display: none; }
        .d-flex { display: flex; }
        .align-center { align-items: center; }
        .justify-between { justify-content: space-between; }
        .gap-10 { gap: 10px; }
        .gap-20 { gap: 20px; }
    </style>
</head>
<body>
    <div class="container">
        <!-- Sidebar -->
        <div class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <img src="https://cdn.worldvectorlogo.com/logos/bkash.svg" alt="bKash">
                <h3>Payment Admin</h3>
                <p>v2.0.0</p>
            </div>
            
            <ul class="nav">
                <li>
                    <a href="index.php" class="<?= $current_page == 'index.php' ? 'active' : '' ?>">
                        <i class="fas fa-dashboard"></i>
                        <span class="nav-label">Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="payments.php" class="<?= $current_page == 'payments.php' ? 'active' : '' ?>">
                        <i class="fas fa-credit-card"></i>
                        <span class="nav-label">Payments</span>
                    </a>
                </li>
                <li>
                    <a href="b2c.php" class="<?= $current_page == 'b2c.php' ? 'active' : '' ?>">
                        <i class="fas fa-exchange-alt"></i>
                        <span class="nav-label">B2C Payments</span>
                    </a>
                </li>
                <li>
                    <a href="intra_transfer.php" class="<?= $current_page == 'intra_transfer.php' ? 'active' : '' ?>">
                        <i class="fas fa-arrows-alt-h"></i>
                        <span class="nav-label">Intra-Account</span>
                    </a>
                </li>
                <li>
                    <a href="capture.php" class="<?= $current_page == 'capture.php' ? 'active' : '' ?>">
                        <i class="fas fa-camera"></i>
                        <span class="nav-label">Capture</span>
                    </a>
                </li>
                <li>
                    <a href="refund.php" class="<?= $current_page == 'refund.php' ? 'active' : '' ?>">
                        <i class="fas fa-undo-alt"></i>
                        <span class="nav-label">Refunds</span>
                    </a>
                </li>
                <li>
                    <a href="balance.php" class="<?= $current_page == 'balance.php' ? 'active' : '' ?>">
                        <i class="fas fa-wallet"></i>
                        <span class="nav-label">Balance</span>
                    </a>
                </li>
                <li>
                    <a href="search_transaction.php" class="<?= $current_page == 'search_transaction.php' ? 'active' : '' ?>">
                        <i class="fas fa-search"></i>
                        <span class="nav-label">Search</span>
                    </a>
                </li>
                <li>
                    <a href="logs.php" class="<?= $current_page == 'logs.php' ? 'active' : '' ?>">
                        <i class="fas fa-history"></i>
                        <span class="nav-label">Activity Logs</span>
                    </a>
                </li>
                <li>
                    <a href="reports.php" class="<?= $current_page == 'reports.php' ? 'active' : '' ?>">
                        <i class="fas fa-chart-bar"></i>
                        <span class="nav-label">Reports</span>
                    </a>
                </li>
                <li>
                    <a href="settings.php" class="<?= $current_page == 'settings.php' ? 'active' : '' ?>">
                        <i class="fas fa-cog"></i>
                        <span class="nav-label">Settings</span>
                    </a>
                </li>
            </ul>
            
            <div style="padding: 20px; border-top: 1px solid rgba(255,255,255,0.1); margin-top: 20px;">
                <div style="color: #a8b2d1; font-size: 12px; text-align: center;">
                    <i class="fas fa-shield-alt"></i> Secure Admin Panel
                </div>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main" id="main">
            <div class="top-bar">
                <div style="display: flex; align-items: center;">
                    <button class="menu-toggle" id="menuToggle" onclick="toggleSidebar()">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div class="page-title">
                        <i class="fas fa-<?= $page_icon ?? 'circle' ?>"></i>
                        <?= $page_title ?? 'Dashboard' ?>
                    </div>
                </div>
                
                <div class="user-info">
                    <div class="user-dropdown" onclick="toggleUserMenu()">
                        <div class="user-avatar">
                            <?= strtoupper(substr($_SESSION['admin_username'] ?? 'A', 0, 1)) ?>
                        </div>
                        <div class="user-info-text">
                            <span class="user-name"><?= $_SESSION['admin_username'] ?? 'Admin' ?></span>
                            <span class="user-role">Administrator</span>
                        </div>
                    </div>
                    
                    <a href="logout.php" class="logout-btn" onclick="return confirm('Are you sure you want to logout?')">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Logout</span>
                    </a>
                </div>
            </div>
            
            <div class="content" id="content">

<script>
// Sidebar toggle function
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const main = document.getElementById('main');
    
    sidebar.classList.toggle('open');
    
    // Close sidebar when clicking outside on mobile
    if (window.innerWidth <= 768) {
        if (sidebar.classList.contains('open')) {
            document.addEventListener('click', closeSidebarOnClickOutside);
        } else {
            document.removeEventListener('click', closeSidebarOnClickOutside);
        }
    }
}

function closeSidebarOnClickOutside(event) {
    const sidebar = document.getElementById('sidebar');
    const menuToggle = document.getElementById('menuToggle');
    
    if (!sidebar.contains(event.target) && !menuToggle.contains(event.target)) {
        sidebar.classList.remove('open');
        document.removeEventListener('click', closeSidebarOnClickOutside);
    }
}

// User menu toggle (can be expanded for dropdown)
function toggleUserMenu() {
    // You can implement a dropdown menu here
    console.log('User menu clicked');
}

// Auto close sidebar on window resize
window.addEventListener('resize', function() {
    const sidebar = document.getElementById('sidebar');
    if (window.innerWidth > 768) {
        sidebar.classList.remove('open');
    }
});

// Notification function
function showNotification(message, type = 'success') {
    const notification = document.createElement('div');
    notification.className = `alert alert-${type}`;
    notification.innerHTML = `
        <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i>
        ${message}
    `;
    notification.style.position = 'fixed';
    notification.style.top = '20px';
    notification.style.right = '20px';
    notification.style.zIndex = '9999';
    notification.style.minWidth = '300px';
    notification.style.animation = 'slideDown 0.3s ease';
    
    document.body.appendChild(notification);
    
    setTimeout(() => {
        notification.style.animation = 'slideUp 0.3s ease';
        setTimeout(() => {
            notification.remove();
        }, 300);
    }, 3000);
}

// Copy to clipboard function
function copyToClipboard(text) {
    navigator.clipboard.writeText(text).then(() => {
        showNotification('Copied to clipboard!', 'success');
    }).catch(() => {
        showNotification('Failed to copy', 'danger');
    });
}

// Format number with commas
function formatNumber(num) {
    return num.toString().replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1,');
}

// Format currency
function formatCurrency(amount) {
    return '৳ ' + parseFloat(amount).toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
}

// Confirm action
function confirmAction(message) {
    return confirm(message || 'Are you sure?');
}

// Export table to CSV
function exportTableToCSV(tableId, filename) {
    const table = document.getElementById(tableId);
    if (!table) return;
    
    let csv = [];
    const rows = table.querySelectorAll('tr');
    
    for (const row of rows) {
        const rowData = [];
        const cols = row.querySelectorAll('td, th');
        
        for (const col of cols) {
            rowData.push('"' + col.innerText.replace(/"/g, '""') + '"');
        }
        
        csv.push(rowData.join(','));
    }
    
    const csvContent = csv.join('\n');
    const blob = new Blob([csvContent], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename || 'export.csv';
    a.click();
    window.URL.revokeObjectURL(url);
}

// Loading overlay
function showLoading() {
    const overlay = document.createElement('div');
    overlay.id = 'loadingOverlay';
    overlay.style.cssText = `
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(255,255,255,0.8);
        display: flex;
        justify-content: center;
        align-items: center;
        z-index: 9999;
    `;
    overlay.innerHTML = '<div class="spinner"></div>';
    document.body.appendChild(overlay);
}

function hideLoading() {
    const overlay = document.getElementById('loadingOverlay');
    if (overlay) {
        overlay.remove();
    }
}

// Handle escape key for modals
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const modals = document.querySelectorAll('.modal');
        modals.forEach(modal => {
            if (modal.style.display === 'flex') {
                modal.style.display = 'none';
            }
        });
    }
});
</script>