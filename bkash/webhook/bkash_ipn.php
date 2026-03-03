<?php
// admin/webhooks.php - Webhook/IPN Management
$page_title = 'Webhook Management';
$page_icon = 'webhook';
require_once 'includes/auth.php';
require_once 'includes/header.php';

$conn = getDBConnection();

// Get recent notifications
$notifications = [];
$result = $conn->query("SELECT * FROM ipn_notifications ORDER BY created_at DESC LIMIT 50");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $notifications[] = $row;
    }
}

// Get processed payments
$payments = [];
$result = $conn->query("SELECT ip.*, n.message_type, n.created_at as notification_time 
                        FROM ipn_payments ip 
                        JOIN ipn_notifications n ON ip.ipn_notification_id = n.id 
                        ORDER BY ip.processed_at DESC LIMIT 20");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $payments[] = $row;
    }
}

// Transaction type mapping
$transaction_types = [
    '10002294' => 'Payment via API',
    '10003126' => 'Payment via QR',
    '10002175' => 'Payment via USSD',
    '10002809' => 'Redeem Voucher',
    '10002264' => 'M2M Transfer via API',
    '10003209' => 'M2M Transfer via QR',
    '10002177' => 'M2M Transfer via USSD',
    '10003476' => 'Payment via Bank',
    '10003237' => 'B2B Collection Wallet to Merchant Plus (BC2M)',
    '10003236' => 'Distributor to B2B Collection Wallet Transfer via USSD (D2BC)',
    '10004036' => 'DSO to Merchant Plus-B2BC via API'
];

$conn->close();
?>

<div class="row">
    <div class="col-4">
        <div class="card">
            <div class="card-title">
                <i class="fas fa-webhook"></i> Webhook Information
            </div>
            
            <div class="info-box" style="background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                <p style="color: #666; font-size: 13px;">
                    <i class="fas fa-info-circle" style="color: #e2136e;"></i> 
                    Your webhook listener URL for bKash IPN (Instant Payment Notifications).
                </p>
            </div>
            
            <div class="form-group">
                <label>Listener URL:</label>
                <div style="display: flex; gap: 10px;">
                    <input type="text" 
                           id="webhook_url" 
                           value="<?= 'https://' . $_SERVER['HTTP_HOST'] . '/bkash/webhook/bkash_ipn.php' ?>" 
                           readonly 
                           class="form-control">
                    <button class="btn btn-primary" onclick="copyWebhookUrl()">
                        <i class="fas fa-copy"></i>
                    </button>
                </div>
                <small style="color: #999;">Share this URL with bKash technical support team</small>
            </div>
            
            <div class="alert alert-info" style="margin-top: 20px;">
                <strong>Instructions:</strong>
                <ol style="margin-top: 10px; margin-left: 20px;">
                    <li>Share the listener URL with bKash support</li>
                    <li>They will send a subscription confirmation</li>
                    <li>System auto-confirms subscription</li>
                    <li>You'll receive real-time payment notifications</li>
                </ol>
            </div>
        </div>
    </div>
    
    <div class="col-4">
        <div class="card">
            <div class="card-title">
                <i class="fas fa-bell"></i> Recent Notifications
            </div>
            
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Type</th>
                            <th>trxID</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($notifications)): ?>
                        <tr>
                            <td colspan="5" style="text-align: center; padding: 30px;">
                                <i class="fas fa-bell-slash" style="font-size: 32px; color: #ccc; margin-bottom: 10px; display: block;"></i>
                                No notifications yet
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($notifications as $notif): ?>
                            <tr>
                                <td><?= date('d-m-Y H:i', strtotime($notif['created_at'])) ?></td>
                                <td>
                                    <span class="badge badge-<?= $notif['message_type'] == 'SubscriptionConfirmation' ? 'info' : 'success' ?>">
                                        <?= $notif['message_type'] ?>
                                    </span>
                                </td>
                                <td><code><?= $notif['trx_id'] ?? 'N/A' ?></code></td>
                                <td>
                                    <?php if ($notif['processed']): ?>
                                        <span class="badge badge-success">Processed</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <button class="action-btn" onclick="viewNotification(<?= htmlspecialchars(json_encode($notif)) ?>)">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-title">
        <i class="fas fa-credit-card"></i> Processed Payments
    </div>
    
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Time</th>
                    <th>trxID</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Notification Type</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($payments)): ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 30px;">
                        No processed payments yet
                    </td>
                </tr>
                <?php else: ?>
                    <?php foreach ($payments as $payment): ?>
                    <tr>
                        <td><?= date('d-m-Y H:i', strtotime($payment['processed_at'])) ?></td>
                        <td><strong><?= $payment['trx_id'] ?></strong></td>
                        <td><span style="color: #e2136e;">৳ <?= number_format($payment['amount'], 2) ?></span></td>
                        <td><span class="badge badge-success"><?= $payment['transaction_status'] ?></span></td>
                        <td><?= $payment['message_type'] ?></td>
                        <td>
                            <button class="action-btn" onclick="viewPayment('<?= $payment['trx_id'] ?>')">
                                <i class="fas fa-search"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Transaction Types Reference -->
<div class="card">
    <div class="card-title">
        <i class="fas fa-list"></i> Transaction Types Reference
    </div>
    
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Description</th>
                    <th>Channel</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($transaction_types as $code => $desc): ?>
                <tr>
                    <td><code><?= $code ?></code></td>
                    <td><?= $desc ?></td>
                    <td>
                        <?php if (strpos($desc, 'API') !== false): ?>
                            <span class="badge badge-info">API</span>
                        <?php elseif (strpos($desc, 'QR') !== false): ?>
                            <span class="badge badge-success">QR</span>
                        <?php elseif (strpos($desc, 'USSD') !== false): ?>
                            <span class="badge badge-warning">USSD</span>
                        <?php else: ?>
                            <span class="badge badge-secondary">Other</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Notification Details Modal -->
<div id="notificationModal" class="modal">
    <div class="modal-content" style="max-width: 700px;">
        <div class="modal-header">
            <h3>Notification Details</h3>
            <span class="close" onclick="closeModal()">&times;</span>
        </div>
        <div id="notificationDetails"></div>
    </div>
</div>

<script>
function copyWebhookUrl() {
    const url = document.getElementById('webhook_url');
    url.select();
    document.execCommand('copy');
    alert('Webhook URL copied to clipboard!');
}

function viewNotification(notification) {
    let html = `
        <table style="width: 100%;">
            <tr><td colspan="2"><hr></td></tr>
            <tr><td><strong>Message Type:</strong></td><td>${notification.message_type}</td></tr>
            <tr><td><strong>Message ID:</strong></td><td>${notification.message_id || 'N/A'}</td></tr>
            <tr><td><strong>Topic ARN:</strong></td><td>${notification.topic_arn || 'N/A'}</td></tr>
            <tr><td><strong>trxID:</strong></td><td>${notification.trx_id || 'N/A'}</td></tr>
            <tr><td><strong>Status:</strong></td><td>${notification.transaction_status || 'N/A'}</td></tr>
            <tr><td><strong>Amount:</strong></td><td>৳ ${parseFloat(notification.amount || 0).toFixed(2)}</td></tr>
            <tr><td><strong>Received:</strong></td><td>${new Date(notification.created_at).toLocaleString()}</td></tr>
    `;
    
    if (notification.raw_message) {
        try {
            const message = JSON.parse(notification.raw_message);
            html += `
                <tr><td colspan="2"><hr></td></tr>
                <tr><td colspan="2"><strong>Message Details:</strong></td></tr>
                <tr><td colspan="2"><pre style="background: #f8f9fa; padding: 10px; border-radius: 5px;">${JSON.stringify(message, null, 2)}</pre></td></tr>
            `;
        } catch(e) {
            html += `<tr><td colspan="2"><pre>${notification.raw_message}</pre></td></tr>`;
        }
    }
    
    if (notification.subscribe_url) {
        html += `
            <tr><td colspan="2"><hr></td></tr>
            <tr><td><strong>Subscribe URL:</strong></td><td><a href="${notification.subscribe_url}" target="_blank">${notification.subscribe_url}</a></td></tr>
        `;
    }
    
    html += `</table>`;
    
    document.getElementById('notificationDetails').innerHTML = html;
    document.getElementById('notificationModal').style.display = 'flex';
}

function viewPayment(trxId) {
    window.location.href = 'search_transaction.php?trxID=' + trxId;
}

function closeModal() {
    document.getElementById('notificationModal').style.display = 'none';
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById('notificationModal');
    if (event.target == modal) {
        modal.style.display = 'none';
    }
}
</script>

<style>
.info-box {
    border-left: 4px solid #e2136e;
}

@media print {
    .sidebar,
    .top-bar,
    .btn,
    .action-btn {
        display: none !important;
    }
}
</style>

<?php require_once 'includes/footer.php'; ?>