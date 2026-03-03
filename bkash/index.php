<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>bKash Payment</title>
<meta name="viewport" content="width=device-width, initial-scale=1">

<style>
body{
    font-family: system-ui, -apple-system, BlinkMacSystemFont;
    background:#f5f6fa;
    display:flex;
    justify-content:center;
    align-items:center;
    height:100vh;
}
.card{
    background:#fff;
    width:100%;
    max-width:380px;
    padding:30px;
    border-radius:16px;
    box-shadow:0 20px 40px rgba(0,0,0,.1);
    text-align:center;
}
.logo img{ width:120px; margin-bottom:20px; }
input{
    width:100%;
    padding:14px;
    font-size:16px;
    border-radius:10px;
    border:1px solid #ddd;
    margin-bottom:16px;
}
button{
    width:100%;
    padding:14px;
    font-size:16px;
    border:none;
    border-radius:10px;
    background:#e2136e;
    color:#fff;
    cursor:pointer;
}
button:hover{ opacity:.9; }
</style>
</head>

<body>
<div class="card">
    <div class="logo">
        <img src="https://cdn.worldvectorlogo.com/logos/bkash.svg">
    </div>

    <h3>Pay with bKash</h3>

    <form action="pay.php" method="get">
        <input type="number" name="amount" min="1" required placeholder="Enter Amount (BDT)">
        <button type="submit">Pay Now</button>
    </form>
</div>
</body>
</html>
