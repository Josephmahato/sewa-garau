<?php
// esewa_failure.php — Handle eSewa payment failure/cancellation

require 'config.php';


// FIX: Session check before any DB query
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$user_id = (int)$_SESSION['user_id'];

// eSewa may send some error data
$error_code = $_GET['code'] ?? '';
$error_msg  = $_GET['message'] ?? '';

// FIX: Find exact booking by transaction_uuid, not "most recent"
$transaction_uuid = $_GET['transaction_uuid'] ?? '';

if (!empty($transaction_uuid)) {
    // Find the exact payment/ booking that failed
    $find_stmt = $conn->prepare("
        SELECT b.id as booking_id, p.id as payment_id, b.worker_id, w.user_id as worker_user_id, u.name as worker_name
        FROM bookings b
        JOIN payments p ON b.id = p.booking_id
        JOIN workers w ON b.worker_id = w.id
        JOIN users u ON w.user_id = u.id
        WHERE p.transaction_uuid = ? AND b.customer_id = ?
        LIMIT 1
    ");
    $find_stmt->bind_param('si', $transaction_uuid, $user_id);
    $find_stmt->execute();
    $result = $find_stmt->get_result();
    
    if ($result->num_rows > 0) {
        $booking = $result->fetch_assoc();
        $find_stmt->close();
        
        // Update booking and payment to cancelled/failed
        $conn->begin_transaction();
        try {
            $upd_book = $conn->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ?");
            $upd_book->bind_param('i', $booking['booking_id']);
            $upd_book->execute();
            $upd_book->close();
            
            $upd_pay = $conn->prepare("UPDATE payments SET status = 'failed' WHERE id = ?");
            $upd_pay->bind_param('i', $booking['payment_id']);
            $upd_pay->execute();
            $upd_pay->close();
            
            $conn->commit();
            
            $worker_name = $booking['worker_name'];
            $worker_id = $booking['worker_id'];
            $has_booking = true;
            
        } catch (Exception $e) {
            $conn->rollback();
            $has_booking = false;
        }
    } else {
        $find_stmt->close();
        $has_booking = false;
    }
} else {
    // No transaction_uuid — can't safely identify which booking failed
    $has_booking = false;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Cancelled — Sewa Garau</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --bg:           #f0f2f0;
            --surface:      #ffffff;
            --wa-teal:      #075e54;
            --wa-teal-dark: #054c44;
            --text:         #1a1a1a;
            --text-muted:   #667781;
            --border:       #d9dbd8;
            --border-light: #eaeceb;
            --shadow:       0 4px 20px rgba(0,0,0,0.08);
            --shadow-lg:    0 20px 60px rgba(0,0,0,0.12);
            --radius:       18px;
            --radius-sm:    12px;
            --radius-pill:  50px;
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
            max-width: 480px;
            width: 100%;
            text-align: center;
        }

        .status-icon {
            width: 80px; height: 80px;
            border-radius: 50%;
            background: #fff5f5;
            color: #e53935;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 24px;
            font-size: 2.5rem;
        }

        .status-title {
            font-family: 'Fraunces', serif;
            font-size: 1.6rem; font-weight: 700;
            color: #e53935;
            margin-bottom: 8px;
        }

        .status-desc {
            font-size: 0.95rem;
            color: var(--text-muted);
            margin-bottom: 32px;
            line-height: 1.6;
        }

        .info-box {
            background: #fff8e1;
            border: 1.5px solid #ffe082;
            border-radius: var(--radius-sm);
            padding: 16px;
            margin-bottom: 28px;
            text-align: left;
            font-size: 0.9rem;
            color: #5d4037;
        }

        .info-box strong { display: block; margin-bottom: 4px; }

        .btn-group {
            display: flex;
            gap: 12px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn {
            padding: 12px 28px;
            border-radius: var(--radius-pill);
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
            background: rgba(7,94,84,0.05);
        }

        @media (max-width: 480px) {
            .result-card { padding: 32px 24px; }
            .status-title { font-size: 1.3rem; }
        }
    </style>
</head>
<body>

<div class="result-card">

    <div class="status-icon">✕</div>
    <h1 class="status-title">Payment Cancelled</h1>
    <p class="status-desc">
        Your payment was not completed. No money has been charged. You can try again whenever you're ready.
    </p>

    <?php if (!empty($error_code)): ?>
        <div class="info-box">
            <strong>Error Code: <?= htmlspecialchars($error_code, ENT_QUOTES, 'UTF-8') ?></strong>
            <?php if (!empty($error_msg)): ?>
                <?= htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8') ?>
            <?php else: ?>
                The transaction was cancelled or failed on eSewa.
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="btn-group">
        <?php if (isset($worker_id) && isset($worker_name)): ?>
            <a href="book-service.php?worker_id=<?= (int)$worker_id ?>" class="btn btn-primary">🔄 Try Again</a>
        <?php endif; ?>
        <a href="search.php" class="btn btn-outline">← Find Other Workers</a>
    </div>

</div>

</body>
</html>