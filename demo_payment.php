<?php
require 'config.php';

// Ensure user is logged in as a customer
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'customer') {
    header('Location: login.php');
    exit();
}

$customer_id = $_SESSION['user_id'];

// Fetch a sample worker to book
$worker_sql = "SELECT w.id AS worker_id, u.name AS worker_name, w.location 
               FROM workers w 
               JOIN users u ON w.user_id = u.id 
               WHERE w.is_available = 1 
               LIMIT 1";
$worker_result = $conn->query($worker_sql);
$worker = $worker_result->fetch_assoc();

if (!$worker) {
    die("No available workers found. <a href='register.php?role=worker'>Register a worker first</a>.");
}

// Demo booking amount — MUST be string with exactly 2 decimal places for eSewa
$amount = "500.00";

// Generate cleaner transaction UUID (no underscores, eSewa prefers alphanumeric)
$booking_id = 'DEMO' . time() . rand(100, 999);

// Use ESEWA_MERCHANT_ID (EPAYTEST) as product_code for test mode
$product_code = ESEWA_MERCHANT_ID;

// Generate eSewa HMAC-SHA256 signature
// Format: total_amount=500.00,transaction_uuid=DEMO123456789012,product_code=EPAYTEST
$message = "total_amount={$amount},transaction_uuid={$booking_id},product_code={$product_code}";
$signature = base64_encode(hash_hmac('sha256', $message, ESEWA_SECRET_KEY, true));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demo Payment — Sewa Garau</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'DM Sans', sans-serif;
            background: #f0f2f0;
            display: flex; align-items: center; justify-content: center;
            min-height: 100vh; padding: 20px;
        }
        .demo-card {
            background: #fff;
            border-radius: 18px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.12);
            max-width: 480px; width: 100%;
            padding: 40px;
        }
        .demo-badge {
            display: inline-block;
            background: #e8f8ef;
            color: #075e54;
            padding: 6px 14px;
            border-radius: 6px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            margin-bottom: 20px;
        }
        h1 {
            font-family: 'Fraunces', serif;
            font-size: 1.6rem;
            margin-bottom: 8px;
            color: #1a1a1a;
        }
        .subtitle { color: #6b6b6b; font-size: 0.95rem; margin-bottom: 28px; }

        .detail-row {
            display: flex; justify-content: space-between;
            padding: 14px 0;
            border-bottom: 1px solid #f0eeea;
            font-size: 0.95rem;
        }
        .detail-row:last-child { border-bottom: none; }
        .detail-label { color: #6b6b6b; }
        .detail-value { font-weight: 600; color: #1a1a1a; }
        .detail-value.price { color: #075e54; font-size: 1.3rem; }

        .steps {
            background: #fafafa;
            border-radius: 12px;
            padding: 20px;
            margin: 24px 0;
            font-size: 0.88rem;
            color: #6b6b6b;
            line-height: 1.8;
        }
        .steps strong { color: #1a1a1a; }
        .steps code {
            background: #e8f8ef;
            padding: 2px 6px;
            border-radius: 4px;
            color: #075e54;
            font-family: monospace;
        }

        .btn-pay {
            width: 100%;
            padding: 16px;
            background: #075e54;
            color: #fff;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.25s ease;
            margin-top: 8px;
        }
        .btn-pay:hover {
            background: #054c44;
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(7,94,84,0.3);
        }

        .test-info {
            margin-top: 24px;
            padding: 16px;
            background: #fff8eb;
            border: 1.5px solid #e8a838;
            border-radius: 12px;
            font-size: 0.85rem;
        }
        .test-info h4 {
            color: #b8860b;
            margin-bottom: 8px;
            font-size: 0.9rem;
        }
        .test-info p { color: #6b6b6b; line-height: 1.7; }

        /* Debug section - remove in production */
        .debug-box {
            margin-top: 20px;
            padding: 12px;
            background: #f5f5f5;
            border-radius: 8px;
            font-family: monospace;
            font-size: 0.75rem;
            color: #666;
            word-break: break-all;
        }
        .debug-box strong { color: #333; }
    </style>
</head>
<body>

<div class="demo-card">
    <div class="demo-badge">🎬 Live Demo Mode</div>
    <h1>Book & Pay Demo</h1>
    <p class="subtitle">This simulates a real customer booking a worker.</p>

    <div class="detail-row">
        <span class="detail-label">Service</span>
        <span class="detail-value">Plumbing Service</span>
    </div>
    <div class="detail-row">
        <span class="detail-label">Worker</span>
        <span class="detail-value"><?= htmlspecialchars($worker['worker_name']) ?></span>
    </div>
    <div class="detail-row">
        <span class="detail-label">Location</span>
        <span class="detail-value"><?= htmlspecialchars($worker['location']) ?></span>
    </div>
    <div class="detail-row">
        <span class="detail-label">Amount</span>
        <span class="detail-value price">Rs. <?= number_format((float)$amount, 2) ?></span>
    </div>

    <div class="steps">
        <strong>What happens next:</strong><br>
        1. Click <strong>"Pay with eSewa"</strong> below<br>
        2. You'll be redirected to <strong>eSewa Sandbox</strong><br>
        3. Login with test phone: <code>9745316489</code><br>
        4. Enter MPIN: <code>1234</code> and confirm<br>
        5. eSewa redirects back to your success page<br>
        6. Payment status updates to <strong>"success"</strong>
    </div>

    <!-- eSewa Payment Form -->
    <form action="<?= ESEWA_GATEWAY_URL ?>" method="POST">
        <input type="hidden" name="amount" value="<?= $amount ?>">
        <input type="hidden" name="tax_amount" value="0">
        <input type="hidden" name="total_amount" value="<?= $amount ?>">
        <input type="hidden" name="transaction_uuid" value="<?= htmlspecialchars($booking_id, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="product_code" value="<?= htmlspecialchars($product_code, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="product_service_charge" value="0">
        <input type="hidden" name="product_delivery_charge" value="0">
        <input type="hidden" name="success_url" value="http://localhost/sewagarau1/esewa_success.php?transaction_uuid=<?= urlencode($booking_id) ?>">
        <input type="hidden" name="failure_url" value="http://localhost/sewagarau1/esewa_failure.php?transaction_uuid=<?= urlencode($booking_id) ?>">
        <input type="hidden" name="signed_field_names" value="total_amount,transaction_uuid,product_code">
        <input type="hidden" name="signature" value="<?= htmlspecialchars($signature, ENT_QUOTES, 'UTF-8') ?>">

        <button type="submit" class="btn-pay">💳 Pay with eSewa</button>
    </form>

    <div class="test-info">
        <h4>🧪 Test Credentials</h4>
        <p>
            <strong>Phone:</strong> 9745316489<br>
            <strong>Password:</strong> Nepal@123<br>
            <strong>MPIN:</strong> 1234<br><br>
            <em>This is eSewa's official sandbox. No real money is charged.</em>
        </p>
    </div>

    <!-- Debug info - remove this section in production -->
    <div class="debug-box">
        <strong>Debug:</strong><br>
        Gateway: <?= ESEWA_GATEWAY_URL ?><br>
        Product Code: <?= htmlspecialchars($product_code) ?><br>
        Transaction UUID: <?= htmlspecialchars($booking_id) ?><br>
        Signature String: <?= htmlspecialchars($message) ?><br>
        Signature: <?= htmlspecialchars($signature) ?>
    </div>
</div>

</body>
</html>