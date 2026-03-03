<?php
// test_token.php
require_once 'admin/refund.php';
$token = getRefundToken();
if ($token) {
    echo "Token obtained: " . substr($token, 0, 50) . "...\n";
} else {
    echo "Failed to get token\n";
}
?>