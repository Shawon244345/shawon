<?php
// admin/payments.php
$page_title = 'Payments';
require_once 'includes/auth.php';
require_once 'includes/header.php';

$conn = getDBConnection();

// Filters
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d', strtotime('-30 days'));
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Build query
$query = "SELECT * FROM payments WHERE DATE(created_at) BETWEEN '$start_date' AND '$end_date'";
if (!empty($search)) {
    $query .= " AND (transaction_id LIKE '%$search%' OR merchant_invoice_number LIKE '%$search%' OR customer_msisdn LIKE '%$search%')";
}
$query .= " ORDER BY created_at DESC";

$payments = $conn->query($query)->fetch_all(MYSQLI_ASSOC);

// Summary
$total_amount = 0;
foreach ($payments as $p) $total_amount += $p['amount'];
?>

<div class="card">
    <div class="card-title">Filter Payments</div>
    <form method="get">
        <div style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap;">
            <div class="form-group" style="flex: 1;">
                <label>Start Date</label>
                <input type="date" name="start_date" value="<?= $start_date ?>">
            </div>
            <div class="form-group" style="flex: 1;">
                <label>End Date</label>
                <input type="date" name="end_date" value="<?= $end_date ?>">
            </div>
            <div class="form-group" style="flex: 2;">
                <label>Search</label>
                <input type="text" name="search" placeholder="Transaction ID, Invoice or Customer" value="<?= htmlspecialchars($search) ?>">
            </div>
            <div style="display: flex; gap: 5px;">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="payments.php" class="btn btn-secondary">Reset</a>
                <button type="button" class="btn btn-success" onclick="exportToCSV()">Export</button>
            </div>
        </div>
    </form>
</div>

<div class="card">
    <div class="card-title">
        Payment List 
        <span style="float: right; color: #e2136e;">Total: ৳ <?= number_format($total_amount, 2) ?> (<?= count($payments) ?> payments)</span>
    </div>
    
    <table>
        <thead>
            <tr>
                <th>Date/Time</th>
                <th>Transaction ID</th>
                <th>Amount</th>
                <th>Customer</th>
                <th>Invoice</th>
                <th>Payment ID</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($payments)): ?>
            <tr><td colspan="7" style="text-align: center; padding: 30px;">No payments found</td></tr>
            <?php else: ?>
                <?php foreach ($payments as $p): ?>
                <tr>
                    <td><?= date('d-m-Y H:i', strtotime($p['created_at'])) ?></td>
                    <td><strong><?= $p['transaction_id'] ?></strong></td>
                    <td><strong style="color: #e2136e;">৳ <?= number_format($p['amount'], 2) ?></strong></td>
                    <td><?= $p['customer_msisdn'] ? substr($p['customer_msisdn'], 0, 4) . '****' . substr($p['customer_msisdn'], -4) : 'N/A' ?></td>
                    <td><?= $p['merchant_invoice_number'] ?? 'N/A' ?></td>
                    <td><?= substr($p['payment_id'] ?? 'N/A', -8) ?></td>
                    <td>
                        <a href="refund.php?trx_id=<?= $p['transaction_id'] ?>" class="action-btn" title="Refund">
                            <i class="fas fa-undo-alt"></i>
                        </a>
                        <button class="action-btn" onclick="viewPayment(<?= htmlspecialchars(json_encode($p)) ?>)" title="View">
                            <i class="fas fa-eye"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Payment Details Modal -->
<div id="paymentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Payment Details</h3>
            <span class="close" onclick="closeModal()">&times;</span>
        </div>
        <div id="paymentDetails"></div>
    </div>
</div>

<script>
function viewPayment(payment) {
    let html = `
        <table style="width: 100%;">
            <tr><td colspan="2"><hr></td></tr>
            <tr><td><strong>Transaction ID:</strong></td><td>${payment.transaction_id}</td></tr>
            <tr><td><strong>Payment ID:</strong></td><td>${payment.payment_id || 'N/A'}</td></tr>
            <tr><td><strong>Amount:</strong></td><td><span style="color: #e2136e;">৳ ${parseFloat(payment.amount).toFixed(2)}</span></td></tr>
            <tr><td><strong>Customer:</strong></td><td>${payment.customer_msisdn || 'N/A'}</td></tr>
            <tr><td><strong>Invoice:</strong></td><td>${payment.merchant_invoice_number || 'N/A'}</td></tr>
            <tr><td><strong>Reference:</strong></td><td>${payment.reference_no || 'N/A'}</td></tr>
            <tr><td><strong>Date:</strong></td><td>${new Date(payment.created_at).toLocaleString()}</td></tr>
            <tr><td><strong>Execute Time:</strong></td><td>${payment.payment_execute_time ? new Date(payment.payment_execute_time).toLocaleString() : 'N/A'}</td></tr>
            <tr><td><strong>Status:</strong></td><td><span class="badge badge-success">Completed</span></td></tr>
        </table>
    `;
    document.getElementById('paymentDetails').innerHTML = html;
    document.getElementById('paymentModal').style.display = 'flex';
}

function closeModal() {
    document.getElementById('paymentModal').style.display = 'none';
}

function exportToCSV() {
    let csv = "Date,Transaction ID,Amount,Customer,Invoice,Payment ID\n";
    let payments = <?= json_encode($payments) ?>;
    
    payments.forEach(p => {
        csv += `${p.created_at},${p.transaction_id},${p.amount},${p.customer_msisdn || ''},${p.merchant_invoice_number || ''},${p.payment_id || ''}\n`;
    });
    
    let blob = new Blob([csv], {type: 'text/csv'});
    let a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'payments.csv';
    a.click();
}

// Close modal when clicking outside
window.onclick = function(event) {
    let modal = document.getElementById('paymentModal');
    if (event.target == modal) {
        modal.style.display = 'none';
    }
}
</script>

<?php require_once 'includes/footer.php'; ?>