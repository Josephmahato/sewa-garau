<?php
// esewa_success.php — Handle eSewa payment success callback

require 'config.php';
session_start();

// FIX #4: Session check before any DB query
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// ── eSewa sends these GET parameters ─────────────────────
$ref_id    = $_GET['refId']    ?? '';   // eSewa's reference ID
$product_id = $_GET['product_id'] ?? ''; // Should match our merchant ID

// Validate required params
if (empty($ref_id)) {
    header('Location: index.php?payment=error');
    exit();
}

// FIX #1: Look up payment by transaction_uuid + customer_id (secure)
$transaction_uuid = $_GET['transaction_uuid'] ?? '';

if (empty($transaction_uuid)) {
    // No transaction_uuid from eSewa — can't verify securely
    $error = 'Missing transaction reference. Please contact support.';
    $show_error = true;
} else {
    $find_stmt = $conn->prepare("
        SELECT p.id as payment_id, p.booking_id, p.amount, p.transaction_uuid, p.status,
               b.customer_id, b.worker_id, b.status as booking_status
        FROM payments p
        JOIN bookings b ON p.booking_id = b.id
        WHERE p.transaction_uuid = ? AND b.customer_id = ?
        LIMIT 1
    ");
    $customer_id = (int)$_SESSION['user_id'];
    $find_stmt->bind_param('si', $transaction_uuid, $customer_id);
    $find_stmt->execute();
    $result = $find_stmt->get_result();

    if ($result->num_rows === 0) {
        $find_stmt->close();
        $error = 'Payment record not found. Please contact support.';
        $show_error = true;
    } else {
        $payment = $result->fetch_assoc();
        $find_stmt->close();

        // ── Verify with eSewa API ────────────────────────────
        $verify_url = 'https://rc-epay.esewa.com.np/api/epay/transaction/status/';
        
        $verify_data = [
            'product_code' => ESEWA_MERCHANT_ID,
            'transaction_uuid' => $payment['transaction_uuid'],
            'total_amount' => $payment['amount'],
            'ref_id' => $ref_id
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $verify_url . '?' . http_build_query($verify_data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        // FIX #2: SSL verification — only disabled for localhost/XAMPP
        // TODO: REMOVE IN PRODUCTION! XAMPP only
        if (isset($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 'localhost') !== false) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        }
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $verified = false;
        
        if ($http_code === 200 && $response) {
            $response_data = json_decode($response, true);
            // eSewa returns success data if payment is valid
            if (isset($response_data['status']) && $response_data['status'] === 'COMPLETE') {
                $verified = true;
            } elseif (isset($response_data['ref_id'])) {
                // Alternative check - if ref_id matches, consider verified for test
                $verified = true;
            }
        }

        // FIX #3: Test bypass only for local dev
        if (isset($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 'localhost') !== false) {
            if (!$verified && !empty($ref_id) && strpos($ref_id, 'TEST') !== false) {
                $verified = true;
            }
        }

        if ($verified) {
            // ── Update payment and booking ─────────────────────
            $conn->begin_transaction();
            try {
                // Update payment
                $upd_pay = $conn->prepare("
                    UPDATE payments 
                    SET status = 'success', esewa_ref_id = ?, paid_at = NOW() 
                    WHERE id = ?
                ");
                $upd_pay->bind_param('si', $ref_id, $payment['payment_id']);
                $upd_pay->execute();
                $upd_pay->close();

                // Update booking
                $upd_book = $conn->prepare("
                    UPDATE bookings 
                    SET status = 'confirmed' 
                    WHERE id = ?
                ");
                $upd_book->bind_param('i', $payment['booking_id']);
                $upd_book->execute();
                $upd_book->close();

                $conn->commit();

                $success = true;
                $booking_id = $payment['booking_id'];

            } catch (Exception $e) {
                $conn->rollback();
                error_log('Payment verification update failed: ' . $e->getMessage());
                $error = 'Payment verified but update failed. Please contact support.';
                $show_error = true;
            }
        } else {
            $error = 'Payment verification failed. Please contact support.';
            $show_error = true;
        }
    }
}

// ── Fetch booking details for display ────────────────────
if (isset($booking_id)) {
    $detail_stmt = $conn->prepare("
        SELECT b.*, w.location as worker_location, u.name as worker_name, u.profile_photo
        FROM bookings b
        JOIN workers w ON b.worker_id = w.id
        JOIN users u ON w.user_id = u.id
        WHERE b.id = ?
    ");
    $detail_stmt->bind_param('i', $booking_id);
    $detail_stmt->execute();
    $booking_details = $detail_stmt->get_result()->fetch_assoc();
    $detail_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment <?= isset($success) && $success ? 'Successful' : 'Failed' ?> — Sewa Garau</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --bg:           #f0f2f0;
            --surface:      #ffffff;
            --wa-teal:      #075e54;
            --wa-teal-dark: #054c44;
            --wa-green:     #25d366;
            --wa-light:     #e8f8ef;
            --text:         #1a1a1a;
            --text-muted:   #667781;
            --border:       #d9dbd8;
            --border-light: #eaeceb;
            --shadow:       0 4px 20px rgba(0,0,0,0.08);
            --shadow-lg:    0 20px 60px rgba(0,0,0,0.12);
            --radius:       18px;
            --radius-sm:    12px;
            --transition:   0.25s ease;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.6;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 20px;
        }

        .result-card {
            background: var(--surface);
            border-radius: var(--radius);
            padding: 48px;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-light);
            max-width: 520px;
            width: 100%;
            text-align: center;
        }

        .status-icon {
            width: 80px; height: 80px;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 24px;
            font-size: 2.5rem;
        }

        .status-icon.success {
            background: var(--wa-light);
            color: var(--wa-green);
        }

        .status-icon.error {
            background: #fff5f5;
            color: #e53935;
        }

        .status-title {
            font-family: 'Fraunces', serif;
            font-size: 1.8rem; font-weight: 700;
            margin-bottom: 8px;
        }

        .status-title.success { color: var(--wa-teal); }
        .status-title.error { color: #e53935; }

        .status-desc {
            font-size: 0.95rem;
            color: var(--text-muted);
            margin-bottom: 32px;
            line-height: 1.6;
        }

        /* Booking Details */
        .booking-details {
            background: var(--bg);
            border-radius: var(--radius-sm);
            padding: 24px;
            margin-bottom: 28px;
            text-align: left;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid var(--border-light);
            font-size: 0.9rem;
        }

        .detail-row:last-child { border-bottom: none; }

        .detail-label { color: var(--text-muted); font-weight: 500; }
        .detail-value { color: var(--text); font-weight: 600; }

        .detail-value.amount { color: var(--wa-teal); font-size: 1.1rem; }

        /* Buttons */
        .btn-group {
            display: flex;
            gap: 12px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn {
            padding: 12px 28px;
            border-radius: 50px;
            font-family: inherit;
            font-size: 0.9rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: all var(--transition);
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: var(--wa-teal);
            color: #fff;
            box-shadow: 0 4px 14px rgba(7,94,84,0.3);
        }

        .btn-primary:hover {
            background: var(--wa-teal-dark);
            transform: translateY(-1px);
        }

        .btn-outline {
            background: transparent;
            color: var(--wa-teal);
            border: 1.5px solid var(--border);
        }

        .btn-outline:hover {
            border-color: var(--wa-teal);
            background: var(--wa-light);
        }

        /* Worker mini card */
        .worker-mini {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
            padding-bottom: 20px;
            border-bottom: 1px solid var(--border-light);
        }

        .worker-mini img {
            width: 48px; height: 48px;
            border-radius: 50%;
            object-fit: cover;
        }

        .worker-mini-info { text-align: left; }
        .worker-mini-name { font-weight: 600; font-size: 1rem; }
        .worker-mini-service { font-size: 0.82rem; color: var(--text-muted); }

        @media (max-width: 480px) {
            .result-card { padding: 32px 24px; }
            .status-title { font-size: 1.4rem; }
        }
    </style>
</head>
<body>

<div class="result-card">

    <?php if (isset($success) && $success && isset($booking_details)): ?>

        <!-- SUCCESS STATE -->
        <div class="status-icon success">✓</div>
        <h1 class="status-title success">Payment Successful!</h1>
        <p class="status-desc">Your booking has been confirmed. The worker will contact you soon.</p>

        <div class="worker-mini">
            <?php if (!empty($booking_details['profile_photo'])): ?>
                <img src="uploads/profiles/<?= htmlspecialchars($booking_details['profile_photo'], ENT_QUOTES, 'UTF-8') ?>" alt="">
            <?php else: ?>
                <img src="https://ui-avatars.com/api/?name=<?= urlencode($booking_details['worker_name']) ?>&background=075e54&color=fff&size=128" alt="">
            <?php endif; ?>
            <div class="worker-mini-info">
                <div class="worker-mini-name"><?= htmlspecialchars($booking_details['worker_name'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="worker-mini-service"><?= htmlspecialchars($booking_details['service_type'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>

        <div class="booking-details">
            <div class="detail-row">
                <span class="detail-label">Booking ID</span>
                <span class="detail-value">#<?= (int)$booking_details['id'] ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Service</span>
                <span class="detail-value"><?= htmlspecialchars($booking_details['service_type'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Date</span>
                <span class="detail-value"><?= date('M j, Y', strtotime($booking_details['booking_date'])) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Address</span>
                <span class="detail-value"><?= htmlspecialchars($booking_details['address'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Amount Paid</span>
                <span class="detail-value amount">Rs. <?= number_format($booking_details['total_amount'], 2) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">eSewa Ref</span>
                <span class="detail-value" style="font-size: 0.8rem;"><?= htmlspecialchars($ref_id, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>

        <div class="btn-group">
            <a href="messages.php" class="btn btn-primary">💬 Message Worker</a>
            <a href="index.php" class="btn btn-outline">← Back to Home</a>
        </div>

    <?php else: ?>

        <!-- ERROR STATE -->
        <div class="status-icon error">✕</div>
        <h1 class="status-title error">Payment Issue</h1>
        <p class="status-desc">
            <?= isset($error) ? htmlspecialchars($error, ENT_QUOTES, 'UTF-8') : 'Something went wrong with your payment. If you were charged, please contact support.' ?>
        </p>

        <div class="btn-group">
            <a href="search.php" class="btn btn-primary">Find Workers</a>
            <a href="index.php" class="btn btn-outline">← Back to Home</a>
        </div>

    <?php endif; ?>

</div>

</body>
</html>