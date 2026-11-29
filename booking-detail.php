<?php
// booking-detail.php — Detailed view of a single booking

require 'config.php';
require 'auth_check.php';

$user_id = (int)$_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'customer';

$booking_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($booking_id <= 0) {
    header('Location: my-bookings.php');
    exit();
}

// ── Fetch booking with full details ──────────────────────
if ($user_role === 'customer') {
    $stmt = $conn->prepare("
        SELECT 
            b.id, b.service_type, b.notes, b.address, b.booking_date,
            b.total_amount, b.status, b.created_at, b.updated_at,
            w.id as worker_id, w.location as worker_location, w.bio as worker_bio,
            u.name as worker_name, u.profile_photo, u.id as worker_user_id,
            p.status as payment_status, p.esewa_ref_id, p.paid_at
        FROM bookings b
        JOIN workers w ON b.worker_id = w.id
        JOIN users u ON w.user_id = u.id
        LEFT JOIN payments p ON b.id = p.booking_id
        WHERE b.id = ? AND b.customer_id = ?
        LIMIT 1
    ");
    $stmt->bind_param('ii', $booking_id, $user_id);
} else {
    // FIX #2: Added w.id as worker_id to worker query
    $stmt = $conn->prepare("
        SELECT 
            b.id, b.service_type, b.notes, b.address, b.booking_date,
            b.total_amount, b.status, b.created_at, b.updated_at,
            w.id as worker_id, b.customer_id,
            cu.name as customer_name, cu.profile_photo as customer_photo,
            p.status as payment_status, p.esewa_ref_id, p.paid_at
        FROM bookings b
        JOIN workers w ON b.worker_id = w.id
        JOIN users cu ON b.customer_id = cu.id
        LEFT JOIN payments p ON b.id = p.booking_id
        WHERE b.id = ? AND w.user_id = ?
        LIMIT 1
    ");
    $stmt->bind_param('ii', $booking_id, $user_id);
}

$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    header('Location: my-bookings.php');
    exit();
}

$booking = $result->fetch_assoc();
$stmt->close();

// ── Handle status update (workers only) ──────────────────
$update_error = '';
$update_success = false;

if ($user_role === 'worker' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_status'])) {
    $new_status = $_POST['new_status'];
    $status_note = trim($_POST['status_note'] ?? '');
    $allowed = ['confirmed', 'in_progress', 'completed', 'cancelled'];
    
    if (in_array($new_status, $allowed, true)) {
        $upd = $conn->prepare("UPDATE bookings SET status = ? WHERE id = ?");
        $upd->bind_param('si', $new_status, $booking_id);
        if ($upd->execute()) {
            $upd->close();
            // Append note to booking notes if provided
            // FIX #1: Handle NULL notes safely
            if (!empty($status_note)) {
                $existing_notes = $booking['notes'] ?? '';
                $new_notes = $existing_notes . "\n\n[Status Update - " . date('M j, g:i A') . "]: " . $status_note;
                $note_upd = $conn->prepare("UPDATE bookings SET notes = ? WHERE id = ?");
                $note_upd->bind_param('si', $new_notes, $booking_id);
                $note_upd->execute();
                $note_upd->close();
            }
            $update_success = true;
            $booking['status'] = $new_status;
            // Refresh booking data
            header("Location: booking-detail.php?id=$booking_id&updated=1");
            exit();
        } else {
            $upd->close();
            $update_error = 'Failed to update status.';
        }
    } else {
        $update_error = 'Invalid status.';
    }
}

if (isset($_GET['updated']) && $_GET['updated'] === '1') {
    $update_success = true;
}

// ── Status config ────────────────────────────────────────
$statuses = [
    'pending'     => ['label' => 'Pending Payment', 'color' => '#f59e0b', 'bg' => '#fffbeb', 'icon' => '⏳'],
    'confirmed'   => ['label' => 'Confirmed', 'color' => '#10b981', 'bg' => '#ecfdf5', 'icon' => '✓'],
    'in_progress' => ['label' => 'In Progress', 'color' => '#3b82f6', 'bg' => '#eff6ff', 'icon' => '🔧'],
    'completed'   => ['label' => 'Completed', 'color' => '#8b5cf6', 'bg' => '#f5f3ff', 'icon' => '★'],
    'cancelled'   => ['label' => 'Cancelled', 'color' => '#ef4444', 'bg' => '#fef2f2', 'icon' => '✕'],
];

$current_status = $statuses[$booking['status']] ?? $statuses['pending'];

// ── Timeline logic ───────────────────────────────────────
$timeline = [
    ['status' => 'pending', 'label' => 'Booking Created', 'time' => $booking['created_at']],
    ['status' => 'confirmed', 'label' => 'Payment Confirmed', 'time' => $booking['status'] !== 'pending' ? ($booking['paid_at'] ?? $booking['updated_at']) : null],
    ['status' => 'in_progress', 'label' => 'Work Started', 'time' => in_array($booking['status'], ['in_progress', 'completed']) ? $booking['updated_at'] : null],
    ['status' => 'completed', 'label' => 'Job Completed', 'time' => $booking['status'] === 'completed' ? $booking['updated_at'] : null],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking #<?= (int)$booking['id'] ?> — Sewa Garau</title>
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
        }

        /* Back link */
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--text-muted);
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 20px;
            transition: color var(--transition);
        }

        .back-link:hover { color: var(--wa-teal); }

        .back-link svg {
            width: 18px; height: 18px;
            stroke: currentColor; stroke-width: 2;
            fill: none; stroke-linecap: round; stroke-linejoin: round;
        }

        /* ═══ HEADER CARD ══════════════════════════════════ */
        .header-card {
            background: var(--surface);
            border-radius: var(--radius);
            padding: 32px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border-light);
            margin-bottom: 20px;
        }

        .booking-id {
            font-size: 0.85rem;
            color: var(--text-muted);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 8px;
        }

        .booking-title {
            font-family: 'Fraunces', serif;
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 16px;
        }

        .status-badge-large {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            border-radius: var(--radius-pill);
            font-size: 0.95rem;
            font-weight: 700;
            margin-bottom: 24px;
        }

        /* ═══ GRID LAYOUT ══════════════════════════════════ */
        .detail-grid {
            display: grid;
            grid-template-columns: 1fr 320px;
            gap: 20px;
        }

        @media (max-width: 768px) {
            .detail-grid { grid-template-columns: 1fr; }
        }

        /* ═══ INFO CARDS ═══════════════════════════════════ */
        .info-card {
            background: var(--surface);
            border-radius: var(--radius);
            padding: 24px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border-light);
            margin-bottom: 20px;
        }

        .card-title {
            font-family: 'Fraunces', serif;
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-title .icon {
            width: 32px; height: 32px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px solid var(--border-light);
            font-size: 0.9rem;
        }

        .detail-row:last-child { border-bottom: none; }

        .detail-label { color: var(--text-muted); font-weight: 500; }
        .detail-value { color: var(--text); font-weight: 600; text-align: right; }
        .detail-value.amount { color: var(--wa-teal); font-size: 1.2rem; font-family: 'Fraunces', serif; }

        /* Person card */
        .person-card {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 16px;
            background: var(--bg);
            border-radius: var(--radius-sm);
            margin-top: 12px;
        }

        .person-avatar {
            width: 60px; height: 60px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--wa-green);
            background: linear-gradient(135deg, var(--wa-light), var(--wa-teal));
            display: flex; align-items: center; justify-content: center;
            font-family: 'Fraunces', serif;
            font-size: 1.5rem; font-weight: 700; color: #fff;
        }

        .person-info h3 {
            font-size: 1rem;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .person-info p {
            font-size: 0.85rem;
            color: var(--text-muted);
        }

        .btn-person {
            margin-top: 12px;
            padding: 8px 18px;
            background: var(--wa-teal);
            color: #fff;
            border: none;
            border-radius: var(--radius-pill);
            font-family: inherit;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all var(--transition);
        }

        .btn-person:hover {
            background: var(--wa-teal-dark);
            transform: translateY(-1px);
        }

        /* ═══ TIMELINE ═════════════════════════════════════ */
        .timeline {
            position: relative;
            padding-left: 28px;
        }

        .timeline::before {
            content: '';
            position: absolute;
            left: 8px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: var(--border);
        }

        .timeline-item {
            position: relative;
            padding-bottom: 24px;
        }

        .timeline-item:last-child { padding-bottom: 0; }

        .timeline-dot {
            position: absolute;
            left: -28px;
            top: 2px;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: var(--border);
            border: 3px solid var(--surface);
            box-shadow: 0 0 0 2px var(--border);
        }

        .timeline-dot.active {
            background: var(--wa-green);
            box-shadow: 0 0 0 2px var(--wa-green);
        }

        .timeline-dot.completed {
            background: var(--wa-teal);
            box-shadow: 0 0 0 2px var(--wa-teal);
        }

        .timeline-label {
            font-weight: 600;
            font-size: 0.95rem;
            margin-bottom: 4px;
        }

        .timeline-time {
            font-size: 0.82rem;
            color: var(--text-muted);
        }

        /* ═══ WORKER ACTIONS ═══════════════════════════════ */
        .action-form {
            margin-top: 16px;
        }

        .action-form select {
            width: 100%;
            padding: 12px;
            border: 1.5px solid var(--border);
            border-radius: var(--radius-sm);
            font-family: inherit;
            font-size: 0.9rem;
            margin-bottom: 12px;
            outline: none;
        }

        .action-form select:focus {
            border-color: var(--wa-green);
            box-shadow: 0 0 0 3px rgba(37,211,102,0.12);
        }

        .action-form textarea {
            width: 100%;
            padding: 12px;
            border: 1.5px solid var(--border);
            border-radius: var(--radius-sm);
            font-family: inherit;
            font-size: 0.9rem;
            min-height: 80px;
            resize: vertical;
            margin-bottom: 12px;
            outline: none;
        }

        .action-form textarea:focus {
            border-color: var(--wa-green);
            box-shadow: 0 0 0 3px rgba(37,211,102,0.12);
        }

        .btn-update {
            width: 100%;
            padding: 12px;
            background: var(--wa-green);
            color: #fff;
            border: none;
            border-radius: var(--radius-sm);
            font-family: inherit;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: all var(--transition);
        }

        .btn-update:hover {
            background: #1fba58;
            transform: translateY(-1px);
        }

        /* Alert */
        .alert-success {
            display: flex;
            align-items: center;
            gap: 12px;
            background: var(--wa-light);
            border: 1.5px solid #b2dfdb;
            border-left: 4px solid var(--wa-green);
            border-radius: var(--radius-sm);
            padding: 14px 18px;
            margin-bottom: 20px;
            color: #1b5e20;
            font-weight: 500;
        }

        .alert-error {
            display: flex;
            align-items: center;
            gap: 12px;
            background: #fff5f5;
            border: 1.5px solid #ffcdd2;
            border-left: 4px solid #e53935;
            border-radius: var(--radius-sm);
            padding: 14px 18px;
            margin-bottom: 20px;
            color: #7b1f1f;
            font-weight: 500;
        }

        /* Notes section */
        .notes-box {
            background: #fafafa;
            border-left: 3px solid var(--wa-teal);
            padding: 16px;
            border-radius: 0 var(--radius-sm) var(--radius-sm) 0;
            font-size: 0.9rem;
            line-height: 1.7;
            color: var(--text-muted);
            white-space: pre-wrap;
        }

        @media (max-width: 768px) {
            .navbar { padding: 0 20px; }
            .page-wrap { padding: 20px; }
            .header-card { padding: 24px; }
            .booking-title { font-size: 1.4rem; }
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
        <a href="my-bookings.php" class="btn-nav btn-nav-outline">← My Bookings</a>
    </div>
</nav>

<!-- ═══════════════════════════════════════════
     MAIN CONTENT
     ═══════════════════════════════════════════ -->
<div class="page-wrap">

    <a href="my-bookings.php" class="back-link">
        <svg viewBox="0 0 24 24"><path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/></svg>
        Back to all bookings
    </a>

    <!-- Header -->
    <div class="header-card">
        <div class="booking-id">Booking #<?= (int)$booking['id'] ?></div>
        <h1 class="booking-title"><?= htmlspecialchars($booking['service_type'], ENT_QUOTES, 'UTF-8') ?></h1>
        <div class="status-badge-large" style="background: <?= $current_status['bg'] ?>; color: <?= $current_status['color'] ?>">
            <?= $current_status['icon'] ?> <?= $current_status['label'] ?>
        </div>
    </div>

    <!-- Alerts -->
    <?php if ($update_success): ?>
        <div class="alert-success">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
            </svg>
            Booking status updated successfully!
        </div>
    <?php endif; ?>

    <?php if (!empty($update_error)): ?>
        <div class="alert-error">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
            </svg>
            <?= htmlspecialchars($update_error, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <div class="detail-grid">

        <!-- LEFT COLUMN -->
        <div class="left-col">

            <!-- Timeline -->
            <div class="info-card">
                <h2 class="card-title">
                    <span class="icon" style="background: #e8f8ef; color: var(--wa-teal)">📋</span>
                    Progress Timeline
                </h2>
                <div class="timeline">
                    <?php foreach ($timeline as $t): 
                        $is_active = $booking['status'] === $t['status'] || 
                                    (in_array($booking['status'], ['confirmed', 'in_progress', 'completed']) && $t['status'] === 'pending') ||
                                    (in_array($booking['status'], ['in_progress', 'completed']) && $t['status'] === 'confirmed') ||
                                    ($booking['status'] === 'completed' && $t['status'] === 'in_progress');
                        $is_completed = $t['time'] !== null;
                    ?>
                        <div class="timeline-item">
                            <div class="timeline-dot <?= $is_active ? 'active' : ($is_completed ? 'completed' : '') ?>"></div>
                            <div class="timeline-label"><?= $t['label'] ?></div>
                            <?php if ($t['time']): ?>
                                <div class="timeline-time"><?= date('M j, Y \a\t g:i A', strtotime($t['time'])) ?></div>
                            <?php else: ?>
                                <div class="timeline-time" style="color: #ccc;">Pending</div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Booking Details -->
            <div class="info-card">
                <h2 class="card-title">
                    <span class="icon" style="background: #fff8eb; color: #b8860b">📄</span>
                    Booking Details
                </h2>
                <div class="detail-row">
                    <span class="detail-label">Service</span>
                    <span class="detail-value"><?= htmlspecialchars($booking['service_type'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Date</span>
                    <span class="detail-value"><?= date('l, F j, Y', strtotime($booking['booking_date'])) ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Address</span>
                    <span class="detail-value" style="max-width: 200px;"><?= htmlspecialchars($booking['address'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Amount</span>
                    <span class="detail-value amount">Rs. <?= number_format($booking['total_amount'], 2) ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Payment</span>
                    <span class="detail-value">
                        <?php if ($booking['payment_status'] === 'success'): ?>
                            <span style="color: #10b981; font-weight: 700;">✓ Paid</span>
                        <?php elseif ($booking['payment_status'] === 'pending'): ?>
                            <span style="color: #f59e0b;">⏳ Pending</span>
                        <?php else: ?>
                            <span style="color: #ef4444;">✕ Failed</span>
                        <?php endif; ?>
                    </span>
                </div>
                <?php if (!empty($booking['esewa_ref_id'])): ?>
                    <div class="detail-row">
                        <span class="detail-label">eSewa Ref</span>
                        <span class="detail-value" style="font-size: 0.8rem;"><?= htmlspecialchars($booking['esewa_ref_id'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Notes -->
            <?php if (!empty($booking['notes'])): ?>
                <div class="info-card">
                    <h2 class="card-title">
                        <span class="icon" style="background: #e3f2fd; color: #1976d2">📝</span>
                        Notes & Updates
                    </h2>
                    <div class="notes-box"><?= nl2br(htmlspecialchars($booking['notes'], ENT_QUOTES, 'UTF-8')) ?></div>
                </div>
            <?php endif; ?>

        </div>

        <!-- RIGHT COLUMN -->
        <div class="right-col">

            <!-- Person Card -->
            <div class="info-card">
                <h2 class="card-title">
                    <span class="icon" style="background: var(--wa-light); color: var(--wa-teal)">
                        <?= $user_role === 'customer' ? '👤' : '👥' ?>
                    </span>
                    <?= $user_role === 'customer' ? 'Your Worker' : 'Customer' ?>
                </h2>
                <div class="person-card">
                    <?php if ($user_role === 'customer'): ?>
                        <?php if (!empty($booking['profile_photo'])): ?>
                            <img src="uploads/profiles/<?= htmlspecialchars($booking['profile_photo'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="person-avatar">
                        <?php else: ?>
                            <div class="person-avatar"><?= strtoupper(substr($booking['worker_name'], 0, 1)) ?></div>
                        <?php endif; ?>
                        <div class="person-info">
                            <h3><?= htmlspecialchars($booking['worker_name'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <p><?= htmlspecialchars($booking['worker_location'], ENT_QUOTES, 'UTF-8') ?></p>
                            <a href="conversation.php?with=<?= (int)$booking['worker_user_id'] ?>" class="btn-person">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                                </svg>
                                Message
                            </a>
                        </div>
                    <?php else: ?>
                        <?php if (!empty($booking['customer_photo'])): ?>
                            <img src="uploads/profiles/<?= htmlspecialchars($booking['customer_photo'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="person-avatar">
                        <?php else: ?>
                            <div class="person-avatar"><?= strtoupper(substr($booking['customer_name'], 0, 1)) ?></div>
                        <?php endif; ?>
                        <div class="person-info">
                            <h3><?= htmlspecialchars($booking['customer_name'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <p>Customer</p>
                            <a href="conversation.php?with=<?= (int)$booking['customer_id'] ?>" class="btn-person">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                                </svg>
                                Message
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Worker Actions -->
            <?php if ($user_role === 'worker' && $booking['status'] !== 'completed' && $booking['status'] !== 'cancelled'): ?>
                <div class="info-card">
                    <h2 class="card-title">
                        <span class="icon" style="background: #e8f8ef; color: var(--wa-green)">⚡</span>
                        Update Status
                    </h2>
                    <form class="action-form" method="POST" action="booking-detail.php?id=<?= (int)$booking_id ?>">
                        <select name="new_status" required>
                            <option value="">Select new status...</option>
                            <?php if ($booking['status'] === 'confirmed'): ?>
                                <option value="in_progress">Start Work</option>
                                <option value="cancelled">Cancel Booking</option>
                            <?php elseif ($booking['status'] === 'in_progress'): ?>
                                <option value="completed">Mark Complete</option>
                            <?php elseif ($booking['status'] === 'pending'): ?>
                                <option value="confirmed">Confirm Booking</option>
                                <option value="cancelled">Cancel Booking</option>
                            <?php endif; ?>
                        </select>
                        <textarea name="status_note" placeholder="Add a note about this update (optional)..."></textarea>
                        <button type="submit" class="btn-update">Update Status</button>
                    </form>
                </div>
            <?php endif; ?>

            <!-- Customer Actions -->
            <?php if ($user_role === 'customer' && $booking['status'] === 'completed'): ?>
                <div class="info-card">
                    <h2 class="card-title">
                        <span class="icon" style="background: var(--wa-light); color: var(--wa-teal)">★</span>
                        Leave a Review
                    </h2>
                    <p style="font-size: 0.9rem; color: var(--text-muted); margin-bottom: 16px;">
                        How was your experience? Rate the worker to help others.
                    </p>
                    <a href="worker-profile.php?id=<?= (int)$booking['worker_id'] ?>#leave-review" class="btn-person" style="width: 100%; justify-content: center;">
                        Write Review
                    </a>
                </div>
            <?php endif; ?>

        </div>

    </div>

</div>

</body>
</html>