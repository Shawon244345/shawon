<?php
// admin/backup.php
require_once 'includes/auth.php';

// Database configuration
$host = 'localhost';
$user = 'root';
$pass = '';
$db = 'bkash_payments';

// Create backup filename
$filename = 'backup-' . $db . '-' . date('Y-m-d-H-i') . '.sql';

// Command to backup (for Linux/Mac)
// $command = "mysqldump --user=$user --password=$pass --host=$host $db > $filename";

// For Windows with MySQL in PATH
$command = "mysqldump --user=$user --password=$pass --host=$host $db > $filename";

// Execute command
system($command, $output);

// Check if backup was created
if (file_exists($filename)) {
    // Set headers for download
    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($filename) . '"');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . filesize($filename));
    readfile($filename);
    
    // Delete file after download
    unlink($filename);
    exit;
} else {
    echo "Backup failed. Make sure mysqldump is available.";
}
?>