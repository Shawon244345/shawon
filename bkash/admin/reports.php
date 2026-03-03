<?php
// admin/reports.php
$page_title = 'Reports';
require_once 'includes/auth.php';
require_once 'includes/header.php';

$conn = getDBConnection();

// Get report parameters
$report_type = isset($_GET['report_type']) ? $_GET['report_type'] : 'daily';
$month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
$year = isset($_GET['year']) ? $_GET['year'] : date('Y');

if ($report_type == 'daily') {
    $date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
    $query = "SELECT DATE(created_at) as date, COUNT(*) as count, SUM(amount) as total 
              FROM payments WHERE DATE(created_at) = '$date' GROUP BY DATE(created_at)";
    $report_data = $conn->query($query)->fetch_all(MYSQLI_ASSOC);
    $period = $date;
    
    // Get hourly breakdown for daily report
    $hourly = $conn->query("SELECT HOUR(created_at) as hour, COUNT(*) as count, SUM(amount) as total 
                           FROM payments WHERE DATE(created_at) = '$date' GROUP BY HOUR(created_at) ORDER BY hour")->fetch_all(MYSQLI_ASSOC);
    
} elseif ($report_type == 'monthly') {
    $query = "SELECT DATE(created_at) as date, COUNT(*) as count, SUM(amount) as total 
              FROM payments WHERE DATE_FORMAT(created_at, '%Y-%m') = '$month' 
              GROUP BY DATE(created_at) ORDER BY date DESC";
    $report_data = $conn->query($query)->fetch_all(MYSQLI_ASSOC);
    $period = $month;
    
} else {
    $query = "SELECT DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as count, SUM(amount) as total 
              FROM payments WHERE YEAR(created_at) = '$year' 
              GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY month DESC";
    $report_data = $conn->query($query)->fetch_all(MYSQLI_ASSOC);
    $period = $year;
}

// Calculate totals
$total_count = 0;
$total_amount = 0;
foreach ($report_data as $row) {
    $total_count += $row['count'];
    $total_amount += $row['total'];
}

// Get refund stats
$refund_stats = $conn->query("SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total FROM refunds WHERE status = 'COMPLETED'")->fetch_assoc();

$conn->close();
?>

<div class="card">
    <div class="card-title">Generate Report</div>
    <form method="get">
        <div style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap;">
            <div class="form-group" style="flex: 1;">
                <label>Report Type</label>
                <select name="report_type" onchange="this.form.submit()">
                    <option value="daily" <?= $report_type == 'daily' ? 'selected' : '' ?>>Daily Report</option>
                    <option value="monthly" <?= $report_type == 'monthly' ? 'selected' : '' ?>>Monthly Report</option>
                    <option value="yearly" <?= $report_type == 'yearly' ? 'selected' : '' ?>>Yearly Report</option>
                </select>
            </div>
            
            <?php if ($report_type == 'daily'): ?>
            <div class="form-group" style="flex: 1;">
                <label>Select Date</label>
                <input type="date" name="date" value="<?= $date ?? date('Y-m-d') ?>" onchange="this.form.submit()">
            </div>
            <?php elseif ($report_type == 'monthly'): ?>
            <div class="form-group" style="flex: 1;">
                <label>Select Month</label>
                <input type="month" name="month" value="<?= $month ?>" onchange="this.form.submit()">
            </div>
            <?php else: ?>
            <div class="form-group" style="flex: 1;">
                <label>Select Year</label>
                <select name="year" onchange="this.form.submit()">
                    <?php for ($y = date('Y'); $y >= date('Y')-5; $y--): ?>
                    <option value="<?= $y ?>" <?= ($year) == $y ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <?php endif; ?>
            
            <div style="display: flex; gap: 5px;">
                <button type="button" class="btn btn-success" onclick="printReport()">Print</button>
                <button type="button" class="btn btn-primary" onclick="exportReport()">Export CSV</button>
            </div>
        </div>
    </form>
</div>

<!-- Summary Cards -->
<div class="row">
    <div class="col-3">
        <div class="stat-box">
            <h3>Total Transactions</h3>
            <div class="stat-value"><?= $total_count ?></div>
        </div>
    </div>
    <div class="col-3">
        <div class="stat-box">
            <h3>Total Revenue</h3>
            <div class="stat-value">৳ <?= number_format($total_amount, 2) ?></div>
        </div>
    </div>
    <div class="col-3">
        <div class="stat-box">
            <h3>Average</h3>
            <div class="stat-value">৳ <?= $total_count > 0 ? number_format($total_amount / $total_count, 2) : 0 ?></div>
        </div>
    </div>
    <div class="col-3">
        <div class="stat-box">
            <h3>Refunds</h3>
            <div class="stat-value" style="color: #dc3545;">৳ <?= number_format($refund_stats['total'], 2) ?></div>
            <div><?= $refund_stats['count'] ?> refunds</div>
        </div>
    </div>
</div>

<div class="card" id="report-content">
    <div class="card-title">
        <?= ucfirst($report_type) ?> Report - <?= $period ?>
    </div>
    
    <?php if ($report_type == 'daily' && !empty($hourly)): ?>
    <h4>Hourly Breakdown</h4>
    <table style="margin-bottom: 20px;">
        <thead>
            <tr>
                <th>Hour</th>
                <th>Transactions</th>
                <th>Amount</th>
                <th>Average</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($hourly as $h): ?>
            <tr>
                <td><?= $h['hour'] ?>:00 - <?= $h['hour'] ?>:59</td>
                <td><?= $h['count'] ?></td>
                <td>৳ <?= number_format($h['total'], 2) ?></td>
                <td>৳ <?= $h['count'] > 0 ? number_format($h['total'] / $h['count'], 2) : 0 ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
    
    <h4>Transaction Details</h4>
    <table>
        <thead>
            <tr>
                <th>Period</th>
                <th>Transactions</th>
                <th>Total Amount</th>
                <th>Average</th>
                <th>% of Total</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($report_data)): ?>
            <tr><td colspan="5" style="text-align: center;">No data found for selected period</td></tr>
            <?php else: ?>
                <?php foreach ($report_data as $row): ?>
                <tr>
                    <td><strong><?= $row['date'] ?? $row['month'] ?></strong></td>
                    <td><?= $row['count'] ?></td>
                    <td>৳ <?= number_format($row['total'], 2) ?></td>
                    <td>৳ <?= number_format($row['total'] / $row['count'], 2) ?></td>
                    <td><?= $total_amount > 0 ? round(($row['total'] / $total_amount) * 100, 2) : 0 ?>%</td>
                </tr>
                <?php endforeach; ?>
                <tr style="background: #f8f9fa; font-weight: bold;">
                    <td>TOTAL</td>
                    <td><?= $total_count ?></td>
                    <td>৳ <?= number_format($total_amount, 2) ?></td>
                    <td>৳ <?= $total_count > 0 ? number_format($total_amount / $total_count, 2) : 0 ?></td>
                    <td>100%</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<script>
function printReport() {
    var printContent = document.getElementById('report-content').innerHTML;
    var originalContent = document.body.innerHTML;
    document.body.innerHTML = printContent;
    window.print();
    document.body.innerHTML = originalContent;
    location.reload();
}

function exportReport() {
    let csv = "Period,Transactions,Total Amount,Average\n";
    let data = <?= json_encode($report_data) ?>;
    let total_count = <?= $total_count ?>;
    let total_amount = <?= $total_amount ?>;
    
    data.forEach(row => {
        csv += `${row.date || row.month},${row.count},${row.total},${(row.total / row.count).toFixed(2)}\n`;
    });
    
    csv += `TOTAL,${total_count},${total_amount},${total_count > 0 ? (total_amount / total_count).toFixed(2) : 0}`;
    
    let blob = new Blob([csv], {type: 'text/csv'});
    let a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'report.csv';
    a.click();
}
</script>

<?php require_once 'includes/footer.php'; ?>