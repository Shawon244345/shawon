<?php
// admin/intra_quick.php - Quick Transfer Widget
$page_title = 'Quick Transfer';
require_once 'includes/auth.php';
require_once 'includes/header.php';
?>

<div class="card">
    <div class="card-title">Quick Intra-Account Transfer</div>
    
    <div style="display: flex; gap: 20px; flex-wrap: wrap;">
        <div style="flex: 1; min-width: 300px;">
            <form method="post" action="intra_transfer.php" id="quickForm">
                <div class="form-group">
                    <label>Amount (BDT)</label>
                    <div style="display: flex; gap: 10px;">
                        <input type="number" name="amount" step="0.01" min="10" required placeholder="Enter amount" style="flex: 1;">
                    </div>
                </div>
                
                <div style="display: flex; gap: 10px; margin-bottom: 20px;">
                    <button type="submit" name="process_transfer" value="Collection2Disbursement" class="btn btn-primary" style="flex: 1;" onclick="return setTransferType('Collection2Disbursement')">
                        <i class="fas fa-arrow-right"></i> Collection → Disbursement
                    </button>
                    <button type="submit" name="process_transfer" value="Disbursement2Collection" class="btn btn-warning" style="flex: 1;" onclick="return setTransferType('Disbursement2Collection')">
                        <i class="fas fa-arrow-left"></i> Disbursement → Collection
                    </button>
                </div>
                
                <input type="hidden" name="transfer_type" id="transfer_type" value="">
            </form>
            
            <div style="background: #f8f9fa; padding: 15px; border-radius: 5px;">
                <h4>Preset Amounts:</h4>
                <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px;">
                    <button type="button" class="btn btn-secondary" onclick="setAmount(100)">100</button>
                    <button type="button" class="btn btn-secondary" onclick="setAmount(500)">500</button>
                    <button type="button" class="btn btn-secondary" onclick="setAmount(1000)">1,000</button>
                    <button type="button" class="btn btn-secondary" onclick="setAmount(5000)">5,000</button>
                    <button type="button" class="btn btn-secondary" onclick="setAmount(10000)">10,000</button>
                </div>
            </div>
        </div>
        
        <div style="flex: 1; min-width: 300px;">
            <div class="card" style="background: #f8f9fa;">
                <h4>Today's Summary</h4>
                <?php
                $conn = getDBConnection();
                $today = date('Y-m-d');
                $today_stats = $conn->query("SELECT 
                    COUNT(*) as count,
                    SUM(amount) as total,
                    SUM(CASE WHEN transfer_type = 'Collection2Disbursement' THEN amount ELSE 0 END) as c2d,
                    SUM(CASE WHEN transfer_type = 'Disbursement2Collection' THEN amount ELSE 0 END) as d2c
                    FROM intra_transfers WHERE DATE(created_at) = '$today'")->fetch_assoc();
                $conn->close();
                ?>
                
                <table style="width: 100%; margin-top: 10px;">
                    <tr>
                        <td>Total Transfers:</td>
                        <td><strong><?= $today_stats['count'] ?? 0 ?></strong></td>
                    </tr>
                    <tr>
                        <td>Total Amount:</td>
                        <td><strong style="color: #e2136e;">৳ <?= number_format($today_stats['total'] ?? 0, 2) ?></strong></td>
                    </tr>
                    <tr>
                        <td>Collection → Disbursement:</td>
                        <td>৳ <?= number_format($today_stats['c2d'] ?? 0, 2) ?></td>
                    </tr>
                    <tr>
                        <td>Disbursement → Collection:</td>
                        <td>৳ <?= number_format($today_stats['d2c'] ?? 0, 2) ?></td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
function setTransferType(type) {
    document.getElementById('transfer_type').value = type;
    return confirm(`Transfer ৳${document.querySelector('input[name="amount"]').value} from ${type == 'Collection2Disbursement' ? 'Collection to Disbursement' : 'Disbursement to Collection'}?`);
}

function setAmount(amount) {
    document.querySelector('input[name="amount"]').value = amount;
}
</script>

<?php require_once 'includes/footer.php'; ?>