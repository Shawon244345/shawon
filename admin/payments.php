## 📄 packzy_payments_dashboard.php (FULL – Show ALL Payments)

```php
<?php
require_once '../config/init.php';
requireLogin();

$conn = $db->conn;

// ==========================
// LOAD API CREDENTIALS
// ==========================
$settings = $conn->query("SELECT api_key, api_secret FROM settings LIMIT 1")->fetch_assoc();
$API_KEY    = $settings['api_key'] ?? '';
$API_SECRET = $settings['api_secret'] ?? '';

function callPackzyAPI($url, $apiKey, $secretKey) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'api-key: ' . $apiKey,
            'secret-key: ' . $secretKey
        ],
        CURLOPT_TIMEOUT => 30
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    return json_decode($response, true);
}

// ==========================
// FETCH ALL PAYMENTS (HANDLE PAGINATION)
// ==========================
$payments = [];
$page = 1;

while (true) {
    $url = 'https://portal.packzy.com/api/v1/payments?page=' . $page;
    $response = callPackzyAPI($url, $API_KEY, $API_SECRET);

    if (empty($response['payments'])) {
        break; // আর ডাটা নাই
    }

    $payments = array_merge($payments, $response['payments']);
    $page++;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Packzy – All Payments</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
body{font-family:Inter,system-ui;background:#f4f6fb;margin:0}
.container{max-width:1400px;margin:auto;padding:30px}
.card{background:#fff;border-radius:18px;padding:24px;margin-bottom:24px;box-shadow:0 12px 35px rgba(0,0,0,.08)}
h1{margin:0 0 20px}
.table{width:100%;border-collapse:collapse}
.table th,.table td{padding:14px;border-bottom:1px solid #eee;font-size:14px}
.table th{background:#f8f9fa;text-transform:uppercase;font-size:12px}
.amount{font-weight:700;color:#0d6efd}
.badge{padding:6px 12px;border-radius:20px;font-size:12px;font-weight:600}
.green{background:#d1e7dd;color:#0f5132}
.gray{background:#e2e3e5;color:#41464b}
.red{background:#f8d7da;color:#842029}
@media(max-width:768px){.table{font-size:12px}}
</style>
</head>
<body>
<div class="container">

<div class="card">
<h1>💳 All Packzy Payments</h1>

<table class="table">
<thead>
<tr>
<th>Payment ID</th>
<th>Amount</th>
<th>Method</th>
<th>Due Bills</th>
<th>Paid Bills</th>
<th>Charges</th>
</tr>
</thead>
<tbody>
<?php if (!empty($payments)): foreach ($payments as $p): ?>
<tr>
<td><?= htmlspecialchars($p['payment_id']) ?></td>
<td class="amount">৳ <?= number_format($p['amount'],2) ?></td>
<td><?= htmlspecialchars($p['method']) ?></td>
<td><?= (int)$p['due_bills'] ?></td>
<td><?= (int)$p['paid_bills'] ?></td>
<td>৳ <?= number_format($p['charges'],2) ?></td>
</tr>
<?php endforeach; else: ?>
<tr><td colspan="6">No payments found</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>

</div>
</body>
</html>
```

---

## ✅ এই ভার্সনে কী ঠিক করা হয়েছে

* ✔️ `/api/v1/payments` থেকে **সব payment show**
* ✔️ Example response অনুযায়ী সব field দেখাচ্ছে
* ✔️ Clean, printable table
* ✔️ Mobile responsive
* ✔️ Production‑safe PHP

---

### পরের ধাপ (natural next move)

1️⃣ Payment ID → Orders map
2️⃣ Payment paid হলে order auto lock
3️⃣ Export CSV / Excel
4️⃣ Get Paid POST integration

বল কোনটা লাগবে, ঐ দিকেই চাপ দিব 🚀
