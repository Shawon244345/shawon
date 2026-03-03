<?php
http_response_code(404); // Proper 404 header
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 - Page Not Found</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f3f4f6, #e5e7eb);
        }
    </style>
</head>
<body class="flex items-center justify-center min-h-screen">
    <div class="bg-white shadow-xl rounded-2xl p-10 text-center max-w-md mx-4">
        <div class="text-red-500 text-6xl font-extrabold mb-4 animate-bounce">404</div>
        <h1 class="text-2xl font-bold mb-3 text-gray-800">Oops! Page Not Found</h1>
        <p class="text-gray-600 mb-6">
            The page you are looking for doesn't exist or you don't have permission to access it.
        </p>
        <a href="/" class="inline-block px-6 py-3 bg-blue-600 text-white font-semibold rounded-lg shadow hover:bg-blue-700 transition">
            Go Back Home
        </a>
    </div>
</body>
</html>
