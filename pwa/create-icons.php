<?php
// create-icons.php - Icon generator script
// Usage: Upload to server and run in browser

$source_image = 'icon.png'; // Your 1024x1024 logo
$output_dir = 'icons/';

// Icon sizes needed
$sizes = [
    // iOS
    57, 60, 72, 76, 114, 120, 144, 152, 167, 180, 1024,
    // Android/Web
    72, 96, 128, 144, 152, 192, 384, 512,
    // Favicon
    16, 32
];

// Check if source exists
if (!file_exists($source_image)) {
    die("❌ Source image not found: $source_image\nUpload a 1024x1024 PNG file named 'icon.png'");
}

// Create directory
if (!file_exists($output_dir)) {
    mkdir($output_dir, 0755, true);
}

// Create icons
$source = imagecreatefrompng($source_image);

foreach ($sizes as $size) {
    $filename = "icon-{$size}x{$size}.png";
    create_icon($source, $size, $size, $filename);
    
    // Create iOS specific filenames
    if (in_array($size, [180, 167, 152, 120, 76, 60, 57])) {
        if ($size === 180) {
            copy("$output_dir$filename", "{$output_dir}apple-touch-icon.png");
        }
    }
}

// Create favicon.ico
create_favicon($source);

// Create manifest.json
create_manifest();

// Create browserconfig.xml
create_browserconfig();

echo "✅ All icons generated successfully in $output_dir\n";

// Clean up
imagedestroy($source);

// Helper functions
function create_icon($source, $width, $height, $filename) {
    global $output_dir;
    
    $dest = imagecreatetruecolor($width, $height);
    
    // Enable transparency
    imagealphablending($dest, false);
    imagesavealpha($dest, true);
    $transparent = imagecolorallocatealpha($dest, 255, 255, 255, 127);
    imagefilledrectangle($dest, 0, 0, $width, $height, $transparent);
    
    // Resize with aspect ratio
    $src_width = imagesx($source);
    $src_height = imagesy($source);
    
    $ratio = min($width/$src_width, $height/$src_height);
    $new_width = $src_width * $ratio;
    $new_height = $src_height * $ratio;
    $x = ($width - $new_width) / 2;
    $y = ($height - $new_height) / 2;
    
    imagecopyresampled($dest, $source, $x, $y, 0, 0, $new_width, $new_height, $src_width, $src_height);
    
    // Save
    imagepng($dest, $output_dir . $filename);
    echo "Created: $filename\n";
    
    imagedestroy($dest);
}

function create_favicon($source) {
    global $output_dir;
    
    $sizes = [16, 32];
    $images = [];
    
    foreach ($sizes as $size) {
        $dest = imagecreatetruecolor($size, $size);
        
        // Enable transparency
        imagealphablending($dest, false);
        imagesavealpha($dest, true);
        $transparent = imagecolorallocatealpha($dest, 255, 255, 255, 127);
        imagefilledrectangle($dest, 0, 0, $size, $size, $transparent);
        
        // Resize
        $src_width = imagesx($source);
        $src_height = imagesy($source);
        
        $ratio = min($size/$src_width, $size/$src_height);
        $new_width = $src_width * $ratio;
        $new_height = $src_height * $ratio;
        $x = ($size - $new_width) / 2;
        $y = ($size - $new_height) / 2;
        
        imagecopyresampled($dest, $source, $x, $y, 0, 0, $new_width, $new_height, $src_width, $src_height);
        
        $images[] = $dest;
    }
    
    // Create ICO file
    $ico = fopen($output_dir . 'favicon.ico', 'wb');
    
    // ICO header
    fwrite($ico, pack('v', 0)); // Reserved
    fwrite($ico, pack('v', 1)); // Type (1 = ICO)
    fwrite($ico, pack('v', count($sizes))); // Number of images
    
    $offset = 6 + (16 * count($sizes));
    
    foreach ($images as $index => $image) {
        $size = $sizes[$index];
        
        // Icon directory entry
        fwrite($ico, pack('C', $size)); // Width
        fwrite($ico, pack('C', $size)); // Height
        fwrite($ico, pack('C', 0)); // Color count
        fwrite($ico, pack('C', 0)); // Reserved
        fwrite($ico, pack('v', 1)); // Color planes
        fwrite($ico, pack('v', 32)); // Bits per pixel
        fwrite($ico, pack('V', imagesx($image) * imagesy($image) * 4 + 40)); // Size of bitmap data
        fwrite($ico, pack('V', $offset)); // Offset
        
        $offset += imagesx($image) * imagesy($image) * 4 + 40;
        
        imagedestroy($image);
    }
    
    // Write image data
    foreach ($images as $image) {
        // Write BMP header for each image
        $size = imagesx($image);
        write_bmp($ico, $image);
    }
    
    fclose($ico);
    echo "Created: favicon.ico\n";
}

function write_bmp($file, $image) {
    $width = imagesx($image);
    $height = imagesy($image);
    
    // BMP header
    $header = pack('V', 40); // Header size
    $header .= pack('V', $width); // Width
    $header .= pack('V', $height * 2); // Height (negative for top-down)
    $header .= pack('v', 1); // Planes
    $header .= pack('v', 32); // Bits per pixel
    $header .= pack('V', 0); // Compression
    $header .= pack('V', $width * $height * 4); // Image size
    $header .= pack('V', 0); // X pixels per meter
    $header .= pack('V', 0); // Y pixels per meter
    $header .= pack('V', 0); // Colors used
    $header .= pack('V', 0); // Important colors
    
    fwrite($file, $header);
    
    // Pixel data
    for ($y = $height - 1; $y >= 0; $y--) {
        for ($x = 0; $x < $width; $x++) {
            $color = imagecolorat($image, $x, $y);
            $a = ($color >> 24) & 0xFF;
            $r = ($color >> 16) & 0xFF;
            $g = ($color >> 8) & 0xFF;
            $b = $color & 0xFF;
            
            fwrite($file, pack('C', $b));
            fwrite($file, pack('C', $g));
            fwrite($file, pack('C', $r));
            fwrite($file, pack('C', $a));
        }
    }
}

function create_manifest() {
    global $output_dir;
    
    $manifest = [
        "name" => "Egoluck App",
        "short_name" => "Egoluck",
        "start_url" => "/pwa/index.php",
        "scope" => "/pwa/",
        "display" => "standalone",
        "background_color" => "#2563EB",
        "theme_color" => "#2563EB",
        "icons" => []
    ];
    
    $web_sizes = [72, 96, 128, 144, 152, 192, 384, 512];
    
    foreach ($web_sizes as $size) {
        $manifest["icons"][] = [
            "src" => "icons/icon-{$size}x{$size}.png",
            "sizes" => "{$size}x{$size}",
            "type" => "image/png",
            "purpose" => $size === 192 || $size === 512 ? "any maskable" : "any"
        ];
    }
    
    file_put_contents('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    echo "Created: manifest.json\n";
}

function create_browserconfig() {
    global $output_dir;
    
    $xml = '<?xml version="1.0" encoding="utf-8"?>
<browserconfig>
    <msapplication>
        <tile>
            <square70x70logo src="/pwa/icons/ms-icon-70x70.png"/>
            <square150x150logo src="/pwa/icons/icon-150x150.png"/>
            <square310x310logo src="/pwa/icons/ms-icon-310x310.png"/>
            <TileColor>#2563EB</TileColor>
        </tile>
    </msapplication>
</browserconfig>';
    
    file_put_contents($output_dir . 'browserconfig.xml', $xml);
    echo "Created: browserconfig.xml\n";
}
?>