<?php
require_once '../config/init.php';

// Fetch app name & logo from DB
$settings = $db->conn->query("SELECT name, logo FROM settings LIMIT 1")->fetch_assoc();
$app_name = $settings['name'] ?? "Egoluck App";
$app_logo = $settings['logo'] ?? "icons/logo.png";
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo htmlspecialchars($app_name); ?> PWA</title>

<!-- Tailwind CSS -->
<script src="https://cdn.tailwindcss.com"></script>
<script>
    tailwind.config = {
        theme: {
            extend: {
                colors: {
                    primary: '#2563EB',
                    secondary: '#1E40AF',
                    accent: '#3B82F6'
                }
            }
        }
    }
</script>

<!-- Bootstrap Icons -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<!-- PWA Manifest -->
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#2563EB">

<!-- iOS Specific Meta Tags -->
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="<?php echo htmlspecialchars($app_name); ?>">

<!-- iOS Splash Screens (Optional) -->
<link rel="apple-touch-startup-image" href="../<?php echo $app_logo; ?>">

<style>
    @keyframes pulse {
        0%, 100% { transform: scale(1); }
        50% { transform: scale(1.05); }
    }
    
    @keyframes float {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-10px); }
    }
    
    .install-btn {
        display: none;
        position: fixed;
        bottom: 20px;
        right: 20px;
        z-index: 1000;
        background: linear-gradient(135deg, #2563EB 0%, #1E40AF 100%);
        color: white;
        padding: 15px 25px;
        border-radius: 50px;
        font-weight: bold;
        box-shadow: 0 8px 20px rgba(37, 99, 235, 0.4);
        cursor: pointer;
        transition: all 0.3s ease;
        border: none;
        animation: pulse 2s infinite;
    }
    
    .install-btn:hover {
        transform: translateY(-3px);
        box-shadow: 0 12px 25px rgba(37, 99, 235, 0.6);
        animation: none;
    }
    
    .iphone-guide {
        position: fixed;
        bottom: 100px;
        right: 20px;
        background: white;
        padding: 20px;
        border-radius: 15px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        z-index: 999;
        max-width: 300px;
        display: none;
    }
    
    .feature-card {
        transition: transform 0.3s ease;
    }
    
    .feature-card:hover {
        transform: translateY(-5px);
    }
    
    .ios-install-step {
        background: linear-gradient(135deg, #f6f8ff 0%, #e8eeff 100%);
        border-radius: 10px;
        padding: 15px;
        margin-bottom: 10px;
    }
</style>
</head>
<body class="bg-gradient-to-br from-blue-50 to-indigo-50 min-h-screen">

<!-- Header -->
<header class="bg-white shadow-lg sticky top-0 z-50">
    <div class="container mx-auto px-4 py-4 flex items-center justify-between">
        <div class="flex items-center gap-4">
            <img src="../<?php echo $app_logo; ?>" alt="Logo" 
                 class="w-14 h-14 rounded-full border-4 border-blue-100 shadow-md">
            <div>
                <h1 class="text-2xl font-bold text-gray-800"><?php echo htmlspecialchars($app_name); ?></h1>
                <p class="text-sm text-gray-600">Progressive Web App</p>
            </div>
        </div>
        
        <div class="flex items-center gap-3">
            <span id="onlineStatus" class="px-3 py-1 rounded-full text-sm font-medium bg-green-100 text-green-800 flex items-center gap-2">
                <i class="bi bi-wifi"></i> <span>Online</span>
            </span>
            <button onclick="toggleTheme()" class="p-2 rounded-full bg-gray-100 hover:bg-gray-200">
                <i class="bi bi-moon-fill"></i>
            </button>
        </div>
    </div>
</header>

<!-- Main Content -->
<main class="container mx-auto px-4 py-8">
    <!-- Hero Section -->
    <section class="text-center mb-12">
        <div class="max-w-3xl mx-auto">
            <div class="inline-block p-3 bg-blue-100 rounded-full mb-6">
                <i class="bi bi-phone text-4xl text-blue-600"></i>
            </div>
            <h1 class="text-4xl md:text-5xl font-bold text-gray-900 mb-4">
                Install <span class="text-primary"><?php echo htmlspecialchars($app_name); ?></span> on Your Phone
            </h1>
            <p class="text-xl text-gray-600 mb-8 max-w-2xl mx-auto">
                Get the native app experience with offline access, faster loading, and home screen convenience.
            </p>
            
            <!-- Stats -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-12">
                <div class="bg-white p-6 rounded-2xl shadow-md feature-card">
                    <div class="text-blue-600 text-3xl mb-3">
                        <i class="bi bi-lightning-charge"></i>
                    </div>
                    <h3 class="font-bold text-lg mb-2">Fast & Lightweight</h3>
                    <p class="text-gray-600">Loads instantly, uses less data</p>
                </div>
                
                <div class="bg-white p-6 rounded-2xl shadow-md feature-card">
                    <div class="text-blue-600 text-3xl mb-3">
                        <i class="bi bi-wifi-off"></i>
                    </div>
                    <h3 class="font-bold text-lg mb-2">Works Offline</h3>
                    <p class="text-gray-600">Access content without internet</p>
                </div>
                
                <div class="bg-white p-6 rounded-2xl shadow-md feature-card">
                    <div class="text-blue-600 text-3xl mb-3">
                        <i class="bi bi-bell"></i>
                    </div>
                    <h3 class="font-bold text-lg mb-2">Push Notifications</h3>
                    <p class="text-gray-600">Get instant updates</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Installation Guide -->
    <section class="bg-white rounded-2xl shadow-xl p-8 mb-12">
        <h2 class="text-3xl font-bold text-center mb-10">How to Install</h2>
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
            <!-- Android Guide -->
            <div class="border-r-2 border-gray-100 pr-8">
                <div class="flex items-center gap-3 mb-6">
                    <div class="bg-green-100 p-3 rounded-full">
                        <i class="bi bi-android2 text-2xl text-green-700"></i>
                    </div>
                    <h3 class="text-2xl font-bold">For Android</h3>
                </div>
                
                <div class="space-y-6">
                    <div class="flex items-start gap-4">
                        <span class="bg-blue-100 text-blue-800 font-bold rounded-full w-8 h-8 flex items-center justify-center flex-shrink-0">1</span>
                        <div>
                            <h4 class="font-bold mb-1">Open in Chrome</h4>
                            <p class="text-gray-600">Visit this page in Chrome browser</p>
                        </div>
                    </div>
                    
                    <div class="flex items-start gap-4">
                        <span class="bg-blue-100 text-blue-800 font-bold rounded-full w-8 h-8 flex items-center justify-center flex-shrink-0">2</span>
                        <div>
                            <h4 class="font-bold mb-1">Tap Install Button</h4>
                            <p class="text-gray-600">Tap the floating install button or menu option</p>
                        </div>
                    </div>
                    
                    <div class="flex items-start gap-4">
                        <span class="bg-blue-100 text-blue-800 font-bold rounded-full w-8 h-8 flex items-center justify-center flex-shrink-0">3</span>
                        <div>
                            <h4 class="font-bold mb-1">Confirm Installation</h4>
                            <p class="text-gray-600">Follow the prompts to add to home screen</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- iOS Guide -->
            <div>
                <div class="flex items-center gap-3 mb-6">
                    <div class="bg-gray-100 p-3 rounded-full">
                        <i class="bi bi-apple text-2xl text-gray-800"></i>
                    </div>
                    <h3 class="text-2xl font-bold">For iPhone/iPad</h3>
                </div>
                
                <div class="space-y-6">
                    <div class="flex items-start gap-4">
                        <span class="bg-blue-100 text-blue-800 font-bold rounded-full w-8 h-8 flex items-center justify-center flex-shrink-0">1</span>
                        <div>
                            <h4 class="font-bold mb-1">Open in Safari</h4>
                            <p class="text-gray-600">Use Safari browser (not Chrome)</p>
                        </div>
                    </div>
                    
                    <div class="flex items-start gap-4">
                        <span class="bg-blue-100 text-blue-800 font-bold rounded-full w-8 h-8 flex items-center justify-center flex-shrink-0">2</span>
                        <div>
                            <h4 class="font-bold mb-1">Tap Share Button <i class="bi bi-share"></i></h4>
                            <p class="text-gray-600">Tap the share icon at bottom</p>
                        </div>
                    </div>
                    
                    <div class="flex items-start gap-4">
                        <span class="bg-blue-100 text-blue-800 font-bold rounded-full w-8 h-8 flex items-center justify-center flex-shrink-0">3</span>
                        <div>
                            <h4 class="font-bold mb-1">"Add to Home Screen"</h4>
                            <p class="text-gray-600">Scroll down and select this option</p>
                        </div>
                    </div>
                    
                    <button onclick="showiOSGuide()" class="mt-4 text-primary hover:underline flex items-center gap-2">
                        <i class="bi bi-question-circle"></i> Need visual guide?
                    </button>
                </div>
            </div>
        </div>
    </section>

    <!-- Benefits Section -->
    <section class="mb-12">
        <h2 class="text-3xl font-bold text-center mb-8">Why Install Our PWA?</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
            <div class="bg-white p-6 rounded-xl shadow-md">
                <div class="text-blue-600 text-2xl mb-4">
                    <i class="bi bi-house-door"></i>
                </div>
                <h3 class="font-bold text-lg mb-2">Home Screen Access</h3>
                <p class="text-gray-600">Launch like a native app from your home screen</p>
            </div>
            
            <div class="bg-white p-6 rounded-xl shadow-md">
                <div class="text-blue-600 text-2xl mb-4">
                    <i class="bi bi-speedometer2"></i>
                </div>
                <h3 class="font-bold text-lg mb-2">Faster Loading</h3>
                <p class="text-gray-600">Cached content loads instantly</p>
            </div>
            
            <div class="bg-white p-6 rounded-xl shadow-md">
                <div class="text-blue-600 text-2xl mb-4">
                    <i class="bi bi-cloud-download"></i>
                </div>
                <h3 class="font-bold text-lg mb-2">Offline Mode</h3>
                <p class="text-gray-600">Works without internet connection</p>
            </div>
            
            <div class="bg-white p-6 rounded-xl shadow-md">
                <div class="text-blue-600 text-2xl mb-4">
                    <i class="bi bi-save"></i>
                </div>
                <h3 class="font-bold text-lg mb-2">Save Storage</h3>
                <p class="text-gray-600">Takes less space than native apps</p>
            </div>
        </div>
    </section>
</main>

<!-- Installation Button (Floating) -->
<button id="installBtn" class="install-btn">
    <i class="bi bi-download me-2"></i> Install App
</button>

<!-- iOS Visual Guide -->
<div id="iosGuide" class="iphone-guide">
    <div class="flex justify-between items-center mb-3">
        <h3 class="font-bold">iPhone Installation Steps</h3>
        <button onclick="hideiOSGuide()" class="text-gray-500 hover:text-gray-700">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>
    <div class="space-y-4">
        <div class="ios-install-step">
            <div class="font-bold text-sm mb-1">Step 1: Tap Share <i class="bi bi-share"></i></div>
            <img src="https://img.icons8.com/ios/50/000000/ios-share.png" class="w-8 h-8 mx-auto my-2">
        </div>
        <div class="ios-install-step">
            <div class="font-bold text-sm mb-1">Step 2: Scroll Down</div>
            <i class="bi bi-chevron-double-down text-2xl block text-center text-gray-500"></i>
        </div>
        <div class="ios-install-step">
            <div class="font-bold text-sm mb-1">Step 3: Tap "Add to Home Screen"</div>
            <div class="bg-blue-100 text-blue-800 px-3 py-1 rounded text-center text-sm mt-2">
                <i class="bi bi-plus-square"></i> Add to Home Screen
            </div>
        </div>
    </div>
</div>

<!-- Footer -->
<footer class="bg-gray-900 text-white py-8">
    <div class="container mx-auto px-4">
        <div class="flex flex-col md:flex-row justify-between items-center">
            <div class="mb-4 md:mb-0">
                <div class="flex items-center gap-3 mb-3">
                    <img src="../<?php echo $app_logo; ?>" alt="Logo" class="w-10 h-10 rounded-full">
                    <span class="text-xl font-bold"><?php echo htmlspecialchars($app_name); ?></span>
                </div>
                <p class="text-gray-400">Progressive Web App Version</p>
            </div>
            
            <div class="text-center md:text-right">
                <p class="text-gray-400 mb-2">Once installed, app will open at:</p>
                <code class="bg-gray-800 px-3 py-1 rounded text-sm">https://app.egoluck.com/</code>
                <p class="text-gray-400 mt-4">&copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($app_name); ?>. All rights reserved.</p>
            </div>
        </div>
    </div>
</footer>

<script>
// PWA Installation Logic
let deferredPrompt;
let installButton = document.getElementById('installBtn');

// Detect beforeinstallprompt event
window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
    
    // Show install button with animation
    installButton.style.display = 'inline-block';
    setTimeout(() => {
        installButton.style.animation = 'float 3s ease-in-out infinite';
    }, 100);
    
    // Show instructions based on device
    if (isIOS()) {
        showiOSInstructions();
    }
});

// Install App Function
function installApp() {
    if (deferredPrompt) {
        deferredPrompt.prompt();
        
        deferredPrompt.userChoice.then((choiceResult) => {
            if (choiceResult.outcome === 'accepted') {
                console.log('User accepted the install prompt');
                showSuccessMessage();
            } else {
                console.log('User dismissed the install prompt');
            }
            deferredPrompt = null;
            installButton.style.display = 'none';
        });
    } else {
        // For iOS or if prompt not available
        showiOSGuide();
    }
}

// iOS Guide Functions
function showiOSGuide() {
    document.getElementById('iosGuide').style.display = 'block';
}

function hideiOSGuide() {
    document.getElementById('iosGuide').style.display = 'none';
}

function showiOSInstructions() {
    console.log('iOS device detected - showing special instructions');
    // You could add a banner for iOS users
}

// Device Detection
function isIOS() {
    return /iPad|iPhone|iPod/.test(navigator.userAgent) && !window.MSStream;
}

function isAndroid() {
    return /Android/.test(navigator.userAgent);
}

// Service Worker Registration
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('sw.js')
            .then(registration => {
                console.log('✅ Service Worker registered with scope:', registration.scope);
                
                // Check for updates
                registration.addEventListener('updatefound', () => {
                    console.log('🔄 New Service Worker found, updating...');
                });
            })
            .catch(error => {
                console.error('❌ Service Worker registration failed:', error);
            });
    });
}

// Online/Offline Detection
window.addEventListener('online', updateOnlineStatus);
window.addEventListener('offline', updateOnlineStatus);

function updateOnlineStatus() {
    const statusElement = document.getElementById('onlineStatus');
    if (navigator.onLine) {
        statusElement.innerHTML = '<i class="bi bi-wifi"></i> <span>Online</span>';
        statusElement.className = 'px-3 py-1 rounded-full text-sm font-medium bg-green-100 text-green-800 flex items-center gap-2';
    } else {
        statusElement.innerHTML = '<i class="bi bi-wifi-off"></i> <span>Offline</span>';
        statusElement.className = 'px-3 py-1 rounded-full text-sm font-medium bg-red-100 text-red-800 flex items-center gap-2';
    }
}

// Theme Toggle
function toggleTheme() {
    document.body.classList.toggle('dark');
    const icon = document.querySelector('[onclick="toggleTheme()"] i');
    if (document.body.classList.contains('dark')) {
        document.body.classList.remove('bg-gradient-to-br', 'from-blue-50', 'to-indigo-50');
        document.body.classList.add('bg-gray-900', 'text-white');
        icon.className = 'bi bi-sun-fill';
    } else {
        document.body.classList.add('bg-gradient-to-br', 'from-blue-50', 'to-indigo-50');
        document.body.classList.remove('bg-gray-900', 'text-white');
        icon.className = 'bi bi-moon-fill';
    }
}

// Success Message
function showSuccessMessage() {
    const message = document.createElement('div');
    message.innerHTML = `
        <div class="fixed top-4 right-4 bg-green-500 text-white px-6 py-3 rounded-lg shadow-lg z-50 animate-pulse">
            <div class="flex items-center gap-3">
                <i class="bi bi-check-circle-fill text-xl"></i>
                <div>
                    <strong>App Installed Successfully!</strong>
                    <div class="text-sm">Check your home screen</div>
                </div>
            </div>
        </div>
    `;
    document.body.appendChild(message);
    setTimeout(() => message.remove(), 5000);
}

// Check if already installed
if (window.matchMedia('(display-mode: standalone)').matches) {
    console.log('Running in standalone mode');
    installButton.style.display = 'none';
    document.title = "Welcome to " + "<?php echo htmlspecialchars($app_name); ?>";
}

// Initialize
updateOnlineStatus();
</script>
</body>
</html>