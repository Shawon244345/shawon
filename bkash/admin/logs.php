<?php
// admin/logs.php
$page_title = 'Activity Logs';
require_once 'includes/auth.php';
require_once 'includes/header.php';

$conn = getDBConnection();

// Filters
$type_filter = isset($_GET['type']) ? $_GET['type'] : '';
$date_filter = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Build query
$query = "SELECT * FROM payment_logs WHERE 1=1";
if (!empty($type_filter)) {
    $query .= " AND log_type = '$type_filter'";
}
if (!empty($date_filter)) {
    $query .= " AND DATE(created_at) = '$date_filter'";
}
if (!empty($search)) {
    $query .= " AND (transaction_id LIKE '%$search%' OR log_message LIKE '%$search%')";
}
$query .= " ORDER BY created_at DESC LIMIT 500";

$logs = $conn->query($query)->fetch_all(MYSQLI_ASSOC);

// Get log types for filter
$types = $conn->query("SELECT DISTINCT log_type FROM payment_logs ORDER BY log_type")->fetch_all(MYSQLI_ASSOC);

// Summary
$success_count = 0;
$error_count = 0;
$warning_count = 0;
foreach ($logs as $log) {
    if ($log['log_type'] == 'SUCCESS') $success_count++;
    elseif ($log['log_type'] == 'ERROR' || $log['log_type'] == 'DB_ERROR') $error_count++;
    else $warning_count++;
}

$conn->close();
?>

<!-- Summary Stats -->
<div class="row">
    <div class="col-3">
        <div class="stat-box">
            <h3>Total Logs</h3>
            <div class="stat-value"><?= count($logs) ?></div>
        </div>
    </div>
    <div class="col-3">
        <div class="stat-box">
            <h3>Success</h3>
            <div class="stat-value" style="color: #28a745;"><?= $success_count ?></div>
        </div>
    </div>
    <div class="col-3">
        <div class="stat-box">
            <h3>Errors</h3>
            <div class="stat-value" style="color: #dc3545;"><?= $error_count ?></div>
        </div>
    </div>
    <div class="col-3">
        <div class="stat-box">
            <h3>Warnings</h3>
            <div class="stat-value" style="color: #ffc107;"><?= $warning_count ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-title">Filter Logs</div>
    <form method="get">
        <div style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap;">
            <div class="form-group" style="flex: 1;">
                <label>Date</label>
                <input type="date" name="date" value="<?= $date_filter ?>">
            </div>
            <div class="form-group" style="flex: 1;">
                <label>Log Type</label>
                <select name="type">
                    <option value="">All Types</option>
                    <?php foreach ($types as $t): ?>
                    <option value="<?= $t['log_type'] ?>" <?= $type_filter == $t['log_type'] ? 'selected' : '' ?>>
                        <?= $t['log_type'] ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="flex: 2;">
                <label>Search</label>
                <input type="text" name="search" placeholder="Transaction ID or Message" value="<?= htmlspecialchars($search) ?>">
            </div>
            <div style="display: flex; gap: 5px;">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="logs.php" class="btn btn-secondary">Reset</a>
                <button type="button" class="btn btn-success" onclick="exportLogs()">Export</button>
            </div>
        </div>
    </form>
</div>

<div class="card">
    <div class="card-title">Activity Logs (Last 500)</div>
    <div style="overflow-x: auto;">
        <table>
            <thead>
                <tr>
                    <th>Time</th>
                    <th>Transaction ID</th>
                    <th>Type</th>
                    <th>Message</th>
                    <th>IP Address</th>
                    <th>User Agent</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                <tr><td colspan="6" style="text-align: center; padding: 30px;">No logs found</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?= date('d-m-Y H:i:s', strtotime($log['created_at'])) ?></td>
                        <td><?= $log['transaction_id'] ?? 'N/A' ?></td>
                        <td>
                            <span class="badge badge-<?= 
                                $log['log_type'] == 'SUCCESS' ? 'success' : 
                                (strpos($log['log_type'], 'ERROR') !== false ? 'danger' : 'warning') 
                            ?>">
                                <?= $log['log_type'] ?>
                            </span>
                        </td>
                        <td><?= htmlspecialchars($log['log_message']) ?></td>
                        <td><?= $log['ip_address'] ?></td>
                        <td style="max-width: 200px; overflow: hidden; text-overflow: ellipsis;">
                            <?= htmlspecialchars(substr($log['user_agent'] ?? '', 0, 50)) ?>...
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function exportLogs() {
    let csv = "Time,Transaction ID,Type,Message,IP Address,User Agent\n";
    let logs = <?= json_encode($logs) ?>;
    
    logs.forEach(log => {
        csv += `${log.created_at},${log.transaction_id || ''},${log.log_type},"${log.log_message.replace(/"/g, '""')}",${log.ip_address || ''},"${(log.user_agent || '').replace(/"/g, '""')}"\n`;
    });
    
    let blob = new Blob([csv], {type: 'text/csv'});
    let a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'logs.csv';
    a.click();
}
</script>

<?php require_once 'includes/footer.php'; ?>