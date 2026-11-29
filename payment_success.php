<?php
require 'config.php';

// Get the transaction UUID from URL
$transaction_uuid = $_GET['id'] ?? null;

if (!$transaction_uuid) {
    die("Invalid transaction.");
}

// In a real app, verify the signature from eSewa's callback here
// For demo, we just show success

// Update your payments table (if you have one)
// $stmt = $conn->prepare("UPDATE payments SET status = 'success' WHERE transaction_uuid = ?");
// $stmt->bind_param('s', $transaction_uuid);
// $stmt->execute();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Payment Successful — Sewa Garau</title>
    <style>
        body {
            font-family: 'DM Sans', sans-serif;
            background: #f0f2f0;
            display: flex; align-items: center; justify-content: center;
            min-height: 100vh; text-align: center;
        }
        .success-card {
            background: #fff; border-radius: 18px;
            padding: 48px; max-width: 420px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.12);
        }
        .check {
            width: 64px; height: 64px;
            background: #e8f8ef; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 20px;
            font-size: 2rem;
        }
        h1 { font-family: 'Fraunces', serif; color: #075e54; margin-bottom: 8px; }
        p { color: #6b6b6b; margin-bottom: 24px; }
        .txn { background: #fafafa; padding: 12px; border-radius: 8px; font-family: monospace; font-size: 0.85rem; color: #1a1a1a; margin-bottom: 24px; }
        a {
            display: inline-block; padding: 12px 28px;
            background: #075e54; color: #fff;
            text-decoration: none; border-radius: 12px;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="success-card">
        <div class="check">✓</div>
        <h1>Payment Successful!</h1>
        <p>Your booking has been confirmed. The worker has been notified.</p>
        <div class="txn">Transaction: <?= htmlspecialchars($transaction_uuid) ?></div>
        <a href="index.php">Back to Home</a>
        <a href="my-bookings.php" style="background: #e8f8ef; color: #075e54; margin-left: 8px;">My Bookings</a>
    </div>
</body>
</html>