<?php
// admin/index.php
$page_title = 'Dashboard';
require_once 'includes/auth.php';
require_once 'includes/header.php';

$conn = getDBConnection();

// Today's stats
$today = date('Y-m-d');
$today_result = $conn->query("SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total FROM payments WHERE DATE(created_at) = '$today'")->fetch_assoc();

// This month stats
$month = date('Y-m');
$month_result = $conn->query("SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total FROM payments WHERE DATE_FORMAT(created_at, '%Y-%m') = '$month'")->fetch_assoc();

// Total stats
$total_result = $conn->query("SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total FROM payments")->fetch_assoc();

// Recent payments
$recent_payments = $conn->query("SELECT * FROM payments ORDER BY created_at DESC LIMIT 10")->fetch_all(MYSQLI_ASSOC);

// Recent refunds
$recent_refunds = $conn->query("SELECT * FROM refunds ORDER BY created_at DESC LIMIT 5")->fetch_all(MYSQLI_ASSOC);

// Chart data (last 7 days)
$chart_labels = [];
$chart_values = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $result = $conn->query("SELECT COALESCE(SUM(amount), 0) as total FROM payments WHERE DATE(created_at) = '$date'")->fetch_assoc();
    $chart_labels[] = date('d M', strtotime($date));
    $chart_values[] = $result['total'];
}

$conn->close();
?>

<!-- Stats Cards -->
<div class="row">
    <div class="col-3">
        <div class="stat-box">
            <h3>Today's Payments</h3>
            <div class="stat-value">৳ <?= number_format($today_result['total'], 2) ?></div>
            <div><?= $today_result['count'] ?> transactions</div>
        </div>
    </div>
    <div class="col-3">
        <div class="stat-box">
            <h3>This Month</h3>
            <div class="stat-value">৳ <?= number_format($month_result['total'], 2) ?></div>
            <div><?= $month_result['count'] ?> transactions</div>
        </div>
    </div>
    <div class="col-3">
        <div class="stat-box">
            <h3>Total Revenue</h3>
            <div class="stat-value">৳ <?= number_format($total_result['total'], 2) ?></div>
            <div><?= $total_result['count'] ?> total transactions</div>
        </div>
    </div>
    <div class="col-3">
        <div class="stat-box">
            <h3>Average</h3>
            <div class="stat-value">৳ <?= $total_result['count'] > 0 ? number_format($total_result['total'] / $total_result['count'], 2) : 0 ?></div>
            <div>per transaction</div>
        </div>
    </div>
</div>

<!-- Chart -->
<div class="card">
    <div class="card-title">Last 7 Days Revenue</div>
    <div style="display: flex; align-items: flex-end; height: 200px; gap: 10px; margin-top: 20px;">
        <?php foreach ($chart_values as $index => $value): ?>
        <div style="flex: 1; text-align: center;">
            <div style="background: #e2136e; height: <?= ($value / max($chart_values)) * 150 ?>px; min-height: 5px; border-radius: 5px 5px 0 0;"></div>
            <div style="margin-top: 10px; font-size: 12px;"><?= $chart_labels[$index] ?></div>
            <div style="font-size: 11px; color: #666;">৳ <?= number_format($value, 2) ?></div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="row">
    <!-- Recent Payments -->
    <div class="col-4">
        <div class="card">
            <div class="card-title">Recent Payments</div>
            <table>
                <thead>
                    <tr>
                        <th>Transaction</th>
                        <th>Amount</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent_payments)): ?>
                    <tr><td colspan="3" style="text-align: center;">No payments found</td></tr>
                    <?php else: ?>
                        <?php foreach ($recent_payments as $p): ?>
                        <tr>
                            <td><?= substr($p['transaction_id'], 0, 8) ?>...</td>
                            <td>৳ <?= number_format($p['amount'], 2) ?></td>
                            <td><?= date('d M', strtotime($p['created_at'])) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            <div style="margin-top: 15px; text-align: right;">
                <a href="payments.php" class="btn btn-primary">View All</a>
            </div>
        </div>
    </div>
    
    <!-- Recent Refunds -->
    <div class="col-4">
        <div class="card">
            <div class="card-title">Recent Refunds</div>
            <table>
                <thead>
                    <tr>
                        <th>Refund ID</th>
                        <th>Amount</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent_refunds)): ?>
                    <tr><td colspan="3" style="text-align: center;">No refunds found</td></tr>
                    <?php else: ?>
                        <?php foreach ($recent_refunds as $r): ?>
                        <tr>
                            <td><?= substr($r['refund_id'], 0, 8) ?>...</td>
                            <td>৳ <?= number_format($r['amount'], 2) ?></td>
                            <td><span class="badge badge-<?= $r['status'] == 'COMPLETED' ? 'success' : 'warning' ?>"><?= $r['status'] ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            <div style="margin-top: 15px; text-align: right;">
                <a href="refund.php" class="btn btn-primary">View All</a>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>