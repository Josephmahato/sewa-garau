<?php
// book-service.php — Customer booking form with eSewa payment integration

require 'config.php';
require 'auth_check.php';

// Guard: customers only
if ($_SESSION['user_role'] !== 'customer') {
    header('Location: index.php');
    exit();
}

$customer_id = (int)$_SESSION['user_id'];

// ── Get worker ID from URL ───────────────────────────────
$worker_id = isset($_GET['worker_id']) ? (int)$_GET['worker_id'] : 0;

if ($worker_id <= 0) {
    header('Location: search.php');
    exit();
}

// ── Fetch worker details ─────────────────────────────────
$stmt = $conn->prepare("
    SELECT w.id AS worker_id, w.location, w.bio, w.is_available,
           u.name, u.profile_photo
    FROM workers w
    JOIN users u ON w.user_id = u.id
    WHERE w.id = ? LIMIT 1
");
$stmt->bind_param('i', $worker_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    header('Location: search.php');
    exit();
}

$worker = $result->fetch_assoc();
$stmt->close();

// ── Fetch worker tags ────────────────────────────────────
$tags = [];
$tag_stmt = $conn->prepare("SELECT tag_name FROM worker_tags WHERE worker_id = ? ORDER BY tag_name ASC");
$tag_stmt->bind_param('i', $worker_id);
$tag_stmt->execute();
$tag_result = $tag_stmt->get_result();
while ($row = $tag_result->fetch_assoc()) {
    $tags[] = $row['tag_name'];
}
$tag_stmt->close();

// ── Process form submission ──────────────────────────────
$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // FIX #1: Availability check INSIDE POST handling
    if (!$worker['is_available']) {
        $error = 'This worker is currently not available for bookings.';
    } else {
        // CSRF token validation
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            $error = 'Invalid request. Please refresh the page and try again.';
        } else {
            $service_type = trim($_POST['service_type'] ?? '');
            $address      = trim($_POST['address'] ?? '');
            $booking_date = trim($_POST['booking_date'] ?? '');
            $amount       = trim($_POST['amount'] ?? '');
            $notes        = trim($_POST['notes'] ?? '');

            // Validation
            if ($service_type === '') {
                $error = 'Please select a service type.';
            } elseif ($address === '') {
                $error = 'Please enter your address.';
            } elseif ($booking_date === '') {
                $error = 'Please select a booking date.';
            } elseif ($amount === '' || !is_numeric($amount) || (float)$amount <= 0) {
                $error = 'Please enter a valid amount.';
            } elseif (strtotime($booking_date) < strtotime('today')) {
                $error = 'Booking date cannot be in the past.';
            }

            if ($error === '') {
                // Generate unique transaction UUID
                $transaction_uuid = generateTransactionUUID();
                $total_amount = number_format((float)$amount, 2, '.', '');

                // Create booking record
                $conn->begin_transaction();
                try {
                    $book_stmt = $conn->prepare("
                        INSERT INTO bookings (customer_id, worker_id, service_type, notes, address, booking_date, total_amount, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
                    ");
                    $book_stmt->bind_param('iissssd', $customer_id, $worker_id, $service_type, $notes, $address, $booking_date, $total_amount);
                    $book_stmt->execute();
                    $booking_id = $book_stmt->insert_id;
                    $book_stmt->close();

                    // Create payment record
                    $pay_stmt = $conn->prepare("
                        INSERT INTO payments (booking_id, amount, transaction_uuid, status)
                        VALUES (?, ?, ?, 'pending')
                    ");
                    $pay_stmt->bind_param('ids', $booking_id, $total_amount, $transaction_uuid);
                    $pay_stmt->execute();
                    $pay_stmt->close();

                    $conn->commit();

                    // Regenerate CSRF token after successful action
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    // Generate eSewa signature
                    $signature = generateEsewaSignature($total_amount, $transaction_uuid);

                    // Redirect to eSewa payment gateway
                    // Build the form and auto-submit via JavaScript
                    ?>
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <meta charset="UTF-8">
                        <title>Redirecting to eSewa...</title>
                        <style>
                            body { font-family: 'DM Sans', sans-serif; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0; background: #f0f2f0; }
                            .loading { text-align: center; }
                            .spinner { width: 50px; height: 50px; border: 4px solid #e0dbd4; border-top-color: #075e54; border-radius: 50%; animation: spin 1s linear infinite; margin: 0 auto 20px; }
                            @keyframes spin { to { transform: rotate(360deg); } }
                            p { color: #6b6b6b; font-size: 1rem; }
                        </style>
                    </head>
                    <body>
                        <div class="loading">
                            <div class="spinner"></div>
                            <p>Redirecting to eSewa payment gateway...</p>
                            <p style="font-size: 0.85rem; margin-top: 8px;">Please do not close this window.</p>
                        </div>
                      <form id="esewaForm" action="<?= htmlspecialchars(ESEWA_GATEWAY_URL, ENT_QUOTES, 'UTF-8') ?>" method="POST">
    <input type="hidden" name="amount" value="<?= $total_amount ?>">
    <input type="hidden" name="tax_amount" value="0">
    <input type="hidden" name="total_amount" value="<?= $total_amount ?>">
    <input type="hidden" name="transaction_uuid" value="<?= htmlspecialchars($transaction_uuid, ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="product_code" value="<?= htmlspecialchars(ESEWA_MERCHANT_ID, ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="product_service_charge" value="0">
    <input type="hidden" name="product_delivery_charge" value="0">
    
    <!-- UPDATED: Pass transaction_uuid in callback URLs so success/failure pages know which booking -->
    <input type="hidden" name="success_url" value="<?= htmlspecialchars(ESEWA_SUCCESS_URL . '?transaction_uuid=' . urlencode($transaction_uuid), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="failure_url" value="<?= htmlspecialchars(ESEWA_FAILURE_URL . '?transaction_uuid=' . urlencode($transaction_uuid), ENT_QUOTES, 'UTF-8') ?>">
    
    <input type="hidden" name="signed_field_names" value="total_amount,transaction_uuid,product_code">
    <input type="hidden" name="signature" value="<?= htmlspecialchars($signature, ENT_QUOTES, 'UTF-8') ?>">
</form>
                        <script>document.getElementById('esewaForm').submit();</script>
                    </body>
                    </html>
                    <?php
                    exit();

                } catch (Exception $e) {
                    $conn->rollback();
                    error_log('Booking creation failed: ' . $e->getMessage());
                    $error = 'Something went wrong. Please try again.';
                }
            }
        }
    }
}

// Generate CSRF token if not exists (for GET requests)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Service — Sewa Garau</title>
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
            --wa-light:     #dcf8c6;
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
        }

        /* ═══ NAVBAR ═══════════════════════════════════════ */
        .navbar {
            background: var(--wa-teal);
            position: sticky; top: 0; z-index: 1000;
            padding: 0 40px; height: 64px;
            display: flex; align-items: center; justify-content: space-between;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
        }

        .nav-brand { display: flex; align-items: center; gap: 12px; text-decoration: none; }

        .nav-logo-icon {
            width: 36px; height: 36px;
            background: rgba(255,255,255,0.15);
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
        }

        .nav-logo-icon svg {
            width: 20px; height: 20px;
            fill: none; stroke: #fff; stroke-width: 2;
            stroke-linecap: round; stroke-linejoin: round;
        }

        .nav-logo-text {
            font-family: 'Fraunces', serif;
            font-size: 1.35rem; font-weight: 700;
            color: #fff; letter-spacing: -0.02em;
        }

        .nav-logo-text span { color: var(--wa-green); }

        .nav-right { display: flex; align-items: center; gap: 10px; }

        .btn-nav {
            padding: 8px 18px;
            border-radius: var(--radius-pill);
            font-family: inherit; font-size: 0.85rem; font-weight: 600;
            text-decoration: none; cursor: pointer;
            transition: all var(--transition); border: none;
        }

        .btn-nav-outline {
            color: #fff; border: 1.5px solid rgba(255,255,255,0.5);
            background: transparent;
        }
        .btn-nav-outline:hover { background: rgba(255,255,255,0.12); }

        /* ═══ MAIN LAYOUT ══════════════════════════════════ */
        .page-wrap {
            max-width: 900px;
            margin: 0 auto;
            padding: 40px 20px;
            display: grid;
            grid-template-columns: 320px 1fr;
            gap: 32px;
        }

        @media (max-width: 768px) {
            .page-wrap { grid-template-columns: 1fr; }
        }

        /* ═══ WORKER CARD (Sidebar) ════════════════════════ */
        .worker-card {
            background: var(--surface);
            border-radius: var(--radius);
            padding: 24px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border-light);
            height: fit-content;
            position: sticky;
            top: 88px;
        }

        .worker-photo {
            width: 80px; height: 80px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid var(--wa-green);
            margin: 0 auto 16px;
            display: block;
            background: linear-gradient(135deg, var(--wa-light), var(--wa-teal));
        }

        .worker-name {
            font-family: 'Fraunces', serif;
            font-size: 1.2rem; font-weight: 700;
            text-align: center;
            margin-bottom: 4px;
        }

        .worker-location {
            text-align: center;
            font-size: 0.85rem;
            color: var(--text-muted);
            margin-bottom: 16px;
        }

        .worker-tags {
            display: flex; flex-wrap: wrap; gap: 6px;
            justify-content: center;
            margin-bottom: 16px;
        }

        .tag-badge {
            padding: 4px 10px;
            background: var(--wa-light);
            color: var(--wa-teal);
            font-size: 0.75rem; font-weight: 600;
            border-radius: 20px;
        }

        .worker-meta {
            border-top: 1px solid var(--border-light);
            padding-top: 16px;
            font-size: 0.85rem;
            color: var(--text-muted);
        }

        .worker-meta-item {
            display: flex; align-items: center; gap: 8px;
            margin-bottom: 8px;
        }

        .worker-meta-item svg {
            width: 16px; height: 16px;
            stroke: var(--wa-teal); stroke-width: 2;
            fill: none; stroke-linecap: round; stroke-linejoin: round;
        }

        /* ═══ BOOKING FORM ═════════════════════════════════ */
        .form-card {
            background: var(--surface);
            border-radius: var(--radius);
            padding: 32px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border-light);
        }

        .form-header {
            margin-bottom: 28px;
        }

        .form-title {
            font-family: 'Fraunces', serif;
            font-size: 1.5rem; font-weight: 600;
            margin-bottom: 6px;
        }

        .form-subtitle {
            font-size: 0.9rem; color: var(--text-muted);
        }

        /* Alerts */
        .alert-error {
            display: flex; align-items: flex-start; gap: 12px;
            background: #fff5f5; border: 1.5px solid #ffcdd2;
            border-left: 4px solid #e53935; border-radius: var(--radius-sm);
            padding: 14px 18px; margin-bottom: 24px;
        }

        .alert-error svg { flex-shrink: 0; width: 20px; height: 20px; margin-top: 1px; }
        .alert-error span { font-size: 0.9rem; color: #7b1f1f; font-weight: 500; }

        /* Form Groups */
        .form-group { margin-bottom: 20px; }

        .form-group label {
            display: block;
            font-size: 0.85rem; font-weight: 600;
            color: var(--text);
            margin-bottom: 8px;
            text-transform: uppercase;
            letter-spacing: 0.02em;
        }

        .form-group label .required { color: #e53935; margin-left: 2px; }

        input[type="text"], input[type="date"], input[type="number"], select, textarea {
            width: 100%;
            padding: 13px 16px;
            border: 1.5px solid var(--border);
            border-radius: var(--radius-sm);
            font-family: 'DM Sans', sans-serif;
            font-size: 0.95rem;
            color: var(--text);
            background: #fafafa;
            transition: all var(--transition);
            outline: none;
        }

        input:focus, select:focus, textarea:focus {
            border-color: var(--wa-green);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(37,211,102,0.12);
        }

        input::placeholder, textarea::placeholder { color: #b0aba3; }

        select {
            cursor: pointer;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23667781' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 14px center;
            padding-right: 40px;
        }

        textarea { min-height: 100px; resize: vertical; line-height: 1.6; }

        .amount-input-wrap {
            position: relative;
        }

        .amount-input-wrap::before {
            content: 'Rs.';
            position: absolute;
            left: 14px; top: 50%;
            transform: translateY(-50%);
            font-size: 0.9rem; font-weight: 600;
            color: var(--text-muted);
        }

        .amount-input-wrap input { padding-left: 50px; }

        /* eSewa badge */
        .esewa-badge {
            display: flex; align-items: center; gap: 10px;
            background: #60bb46;
            color: #fff;
            padding: 12px 16px;
            border-radius: var(--radius-sm);
            margin-bottom: 20px;
            font-size: 0.9rem; font-weight: 600;
        }

        .esewa-badge img { height: 24px; }

        /* Submit Button */
        .btn-submit {
            width: 100%;
            padding: 15px;
            background: var(--wa-teal);
            color: #fff;
            border: none;
            border-radius: var(--radius-sm);
            font-family: 'DM Sans', sans-serif;
            font-size: 1rem; font-weight: 600;
            cursor: pointer;
            transition: all var(--transition);
            box-shadow: 0 4px 14px rgba(7,94,84,0.3);
        }

        .btn-submit:hover {
            background: var(--wa-teal-dark);
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(7,94,84,0.35);
        }

        .btn-submit:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        /* Unavailable notice */
        .unavailable-notice {
            background: #fff5f5;
            border: 1.5px solid #ffcdd2;
            border-radius: var(--radius-sm);
            padding: 20px;
            text-align: center;
            color: #7b1f1f;
        }

        .unavailable-notice h3 {
            font-family: 'Fraunces', serif;
            font-size: 1.2rem;
            margin-bottom: 8px;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .navbar { padding: 0 20px; }
            .form-card { padding: 24px; }
            .worker-card { position: static; }
        }
    </style>
</head>
<body>

<!-- ═══════════════════════════════════════════
     NAVBAR
     ═══════════════════════════════════════════ -->
<nav class="navbar">
    <a href="index.php" class="nav-brand">
        <div class="nav-logo-icon">
            <svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
        </div>
        <span class="nav-logo-text">Sewa <span>Garau</span></span>
    </a>
    <div class="nav-right">
        <a href="search.php" class="btn-nav btn-nav-outline">← Back to Search</a>
    </div>
</nav>

<!-- ═══════════════════════════════════════════
     MAIN CONTENT
     ═══════════════════════════════════════════ -->
<div class="page-wrap">

    <!-- Worker Info Sidebar -->
    <aside class="worker-card">
        <?php if (!empty($worker['profile_photo'])): ?>
            <img src="uploads/profiles/<?= htmlspecialchars($worker['profile_photo'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="worker-photo">
        <?php else: ?>
            <img src="https://ui-avatars.com/api/?name=<?= urlencode($worker['name']) ?>&background=075e54&color=fff&size=128" alt="" class="worker-photo">
        <?php endif; ?>

        <h2 class="worker-name"><?= htmlspecialchars($worker['name'], ENT_QUOTES, 'UTF-8') ?></h2>
        <p class="worker-location">📍 <?= htmlspecialchars($worker['location'], ENT_QUOTES, 'UTF-8') ?></p>

        <div class="worker-tags">
            <?php foreach ($tags as $tag): ?>
                <span class="tag-badge"><?= htmlspecialchars($tag, ENT_QUOTES, 'UTF-8') ?></span>
            <?php endforeach; ?>
        </div>

        <div class="worker-meta">
            <div class="worker-meta-item">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                <?= $worker['is_available'] ? 'Available for booking' : 'Currently unavailable' ?>
            </div>
            <div class="worker-meta-item">
                <svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                Verified Worker
            </div>
        </div>
    </aside>

    <!-- Booking Form -->
    <main class="form-card">
        <div class="form-header">
            <h1 class="form-title">Book This Service</h1>
            <p class="form-subtitle">Fill in the details below. You'll pay via eSewa to confirm your booking.</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert-error">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        <?php endif; ?>

        <?php if (!$worker['is_available']): ?>
            <div class="unavailable-notice">
                <h3>Worker Unavailable</h3>
                <p>This worker is currently not accepting bookings. Please find another worker.</p>
            </div>
        <?php else: ?>

            <div class="esewa-badge">
                <span>💳</span>
                <span>Secure payment powered by eSewa</span>
            </div>

            <form action="book-service.php?worker_id=<?= (int)$worker_id ?>" method="POST" id="bookingForm">
                <!-- FIX #3: CSRF Token -->
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                <!-- Service Type -->
                <div class="form-group">
                    <label for="service_type">Service Type <span class="required">*</span></label>
                    <select id="service_type" name="service_type" required>
                        <option value="">Select a service...</option>
                        <?php foreach ($tags as $tag): ?>
                            <option value="<?= htmlspecialchars($tag, ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars($tag, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Address -->
                <div class="form-group">
                    <label for="address">Your Address <span class="required">*</span></label>
                    <input type="text" id="address" name="address" placeholder="e.g. Kathmandu, Baneshwor, Near City Center" required>
                </div>

                <!-- Booking Date -->
                <div class="form-group">
                    <label for="booking_date">Preferred Date <span class="required">*</span></label>
                    <input type="date" id="booking_date" name="booking_date" min="<?= date('Y-m-d') ?>" required>
                </div>

                <!-- Amount -->
                <div class="form-group">
                    <label for="amount">Amount to Pay (NPR) <span class="required">*</span></label>
                    <div class="amount-input-wrap">
                        <input type="number" id="amount" name="amount" placeholder="500" min="10" step="0.01" required>
                    </div>
                    <p style="font-size: 0.8rem; color: var(--text-muted); margin-top: 6px;">Enter the agreed amount with the worker. Minimum Rs. 10.</p>
                </div>

                <!-- Notes -->
                <div class="form-group">
                    <label for="notes">Additional Notes</label>
                    <textarea id="notes" name="notes" placeholder="Any specific requirements, time preference, or details..."></textarea>
                </div>

                <button type="submit" class="btn-submit">Proceed to eSewa Payment</button>

            </form>

        <?php endif; ?>
    </main>

</div>

</body>
</html>