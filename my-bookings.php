<?php
// my-bookings.php — View all bookings (customer or worker)

require 'config.php';
require 'auth_check.php';

$user_id = (int)$_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'customer';

// ── Fetch bookings based on role ─────────────────────────
if ($user_role === 'customer') {
    // Customer sees their own bookings
    $stmt = $conn->prepare("
        SELECT 
            b.id, b.service_type, b.notes, b.address, b.booking_date,
            b.total_amount, b.status, b.created_at,
            w.id as worker_id, u.name as worker_name, u.profile_photo,
            p.status as payment_status, p.esewa_ref_id
        FROM bookings b
        JOIN workers w ON b.worker_id = w.id
        JOIN users u ON w.user_id = u.id
        LEFT JOIN payments p ON b.id = p.booking_id
        WHERE b.customer_id = ?
        ORDER BY b.booking_date DESC, b.created_at DESC
    ");
    $stmt->bind_param('i', $user_id);
    $page_title = 'Bookings';
    $empty_msg = 'You have no bookings yet.';
    $empty_sub = 'Find a worker and book a service to get started.';
} else {
    // Worker sees bookings they received
    $stmt = $conn->prepare("
        SELECT 
            b.id, b.service_type, b.notes, b.address, b.booking_date,
            b.total_amount, b.status, b.created_at,
            b.customer_id, u.name as customer_name,
            p.status as payment_status, p.esewa_ref_id
        FROM bookings b
        JOIN workers w ON b.worker_id = w.id
        JOIN users u ON b.customer_id = u.id
        LEFT JOIN payments p ON b.id = p.booking_id
        WHERE w.user_id = ?
        ORDER BY b.booking_date DESC, b.created_at DESC
    ");
    $stmt->bind_param('i', $user_id);
    $page_title = 'Received Bookings';
    $empty_msg = 'No bookings received yet.';
    $empty_sub = 'Make sure your profile is complete and marked available.';
}

$stmt->execute();
$result = $stmt->get_result();

$bookings = [];
while ($row = $result->fetch_assoc()) {
    $bookings[] = $row;
}
$stmt->close();

// ── Split into Upcoming vs Past (drives the tab filter) ──
$upcoming_statuses = ['pending', 'confirmed', 'in_progress'];
$past_statuses     = ['completed', 'cancelled'];

$upcoming_count = 0;
$past_count = 0;
foreach ($bookings as $b) {
    if (in_array($b['status'], $upcoming_statuses, true)) $upcoming_count++;
    else $past_count++;
}

// ── Group bookings by date for the grouped-table view ────
$grouped = [];
foreach ($bookings as $b) {
    $key = $b['booking_date'] ?: 'unscheduled';
    $grouped[$key][] = $b;
}

// ── Status pill styling ──────────────────────────────────
function statusPillStyle($status) {
    $map = [
        'pending'     => ['#b45309', '#fef3c7'],
        'confirmed'   => ['#1d4ed8', '#dbeafe'],
        'in_progress' => ['#0f766e', '#ccfbf1'],
        'completed'   => ['#15803d', '#dcfce7'],
        'cancelled'   => ['#b91c1c', '#fee2e2'],
    ];
    return $map[$status] ?? ['#4b5563', '#f3f4f6'];
}

// ── Deterministic tag color per service type ─────────────
function serviceTagStyle($serviceType) {
    $palette = [
        ['#7c3aed', '#ede9fe'],
        ['#0891b2', '#cffafe'],
        ['#ea580c', '#ffedd5'],
        ['#0f766e', '#ccfbf1'],
        ['#be185d', '#fce7f3'],
        ['#4338ca', '#e0e7ff'],
    ];
    $idx = crc32($serviceType) % count($palette);
    return $palette[$idx];
}

// ── Handle status updates (workers only) ─────────────────
$update_error = '';
if ($user_role === 'worker' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['booking_id'], $_POST['new_status'])) {
    $booking_id = (int)$_POST['booking_id'];
    $new_status = $_POST['new_status'];

    $allowed = ['confirmed', 'in_progress', 'completed', 'cancelled'];
    if (in_array($new_status, $allowed, true)) {
        // Verify this worker owns this booking
        $check = $conn->prepare("
            SELECT b.id FROM bookings b
            JOIN workers w ON b.worker_id = w.id
            WHERE b.id = ? AND w.user_id = ?
        ");
        $check->bind_param('ii', $booking_id, $user_id);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $check->close();
            $upd = $conn->prepare("UPDATE bookings SET status = ? WHERE id = ?");
            $upd->bind_param('si', $new_status, $booking_id);
            $upd->execute();
            $upd->close();
            header('Location: my-bookings.php?updated=1');
            exit();
        } else {
            $check->close();
            $update_error = 'Unauthorized action.';
        }
    }
}

// Allowed next-statuses per current status (workers only)
function nextStatusOptions($status) {
    $map = [
        'pending'     => ['confirmed' => 'Confirmed', 'cancelled' => 'Cancelled'],
        'confirmed'   => ['in_progress' => 'In Progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'],
        'in_progress' => ['completed' => 'Completed'],
    ];
    return $map[$status] ?? [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?> — Sewa Garau</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --bg:           #f7f7f6;
            --surface:      #ffffff;
            --wa-teal:      #075e54;
            --wa-teal-dark: #054c44;
            --wa-green:     #25d366;
            --text:         #1a1a1a;
            --text-muted:   #8a8f94;
            --border:       #ececea;
            --radius:       10px;
            --transition:   0.15s ease;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.5;
            min-height: 100vh;
        }

        /* ═══ NAVBAR (unchanged) ═══════════════════════════ */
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
            border-radius: 50px;
            font-family: inherit; font-size: 0.85rem; font-weight: 600;
            text-decoration: none; cursor: pointer;
            transition: all 0.25s ease; border: none;
        }

        .btn-nav-outline {
            color: #fff; border: 1.5px solid rgba(255,255,255,0.5);
            background: transparent;
        }
        .btn-nav-outline:hover { background: rgba(255,255,255,0.12); }

        .btn-nav-filled { color: var(--wa-teal); background: #fff; border: none; }
        .btn-nav-filled:hover { background: #e8f8ef; transform: translateY(-1px); }

        /* ═══ PAGE SHELL ═══════════════════════════════════ */
        .page-shell {
            max-width: 1080px;
            margin: 0 auto;
            padding: 32px 32px 60px;
        }

        .page-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .page-title {
            font-family: 'Fraunces', serif;
            font-size: 1.5rem;
            font-weight: 700;
        }

        .btn-new {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 18px;
            background: var(--wa-teal);
            color: #fff;
            border-radius: 8px;
            font-size: 0.86rem;
            font-weight: 600;
            text-decoration: none;
            transition: background var(--transition);
        }
        .btn-new:hover { background: var(--wa-teal-dark); }

        /* ═══ CARD (table container) ═══════════════════════ */
        .table-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 14px;
            overflow: hidden;
        }

        /* Tabs */
        .tabs-row {
            display: flex;
            gap: 4px;
            padding: 6px 20px 0;
            border-bottom: 1px solid var(--border);
        }

        .tab-btn {
            appearance: none;
            border: none;
            background: transparent;
            font-family: inherit;
            font-size: 0.86rem;
            color: var(--text-muted);
            padding: 12px 6px;
            margin-right: 20px;
            cursor: pointer;
            position: relative;
        }

        .tab-btn:hover { color: var(--text); }

        .tab-btn.active {
            color: var(--wa-teal);
            font-weight: 600;
        }

        .tab-btn.active::after {
            content: '';
            position: absolute;
            left: 0; right: 0; bottom: -1px;
            height: 2px;
            background: var(--wa-teal);
        }

        /* Column header row */
        .col-header {
            display: grid;
            grid-template-columns: 130px 1fr 170px 150px 120px;
            gap: 12px;
            padding: 12px 20px;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: var(--text-muted);
            border-bottom: 1px solid var(--border);
        }

        @media (max-width: 860px) {
            .col-header { display: none; }
        }

        /* Date group heading */
        .date-group-heading {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 12px 20px;
            font-size: 0.82rem;
            font-weight: 600;
            color: var(--text);
            background: var(--bg);
            border-bottom: 1px solid var(--border);
        }

        .date-group-heading svg {
            width: 14px; height: 14px;
            stroke: var(--text-muted); stroke-width: 2;
            fill: none;
        }

        /* Row */
        .booking-row {
            display: grid;
            grid-template-columns: 130px 1fr 170px 150px 120px;
            gap: 12px;
            align-items: center;
            padding: 16px 20px;
            border-bottom: 1px solid var(--border);
            transition: background var(--transition);
        }

        .booking-row:last-child { border-bottom: none; }
        .booking-row:hover { background: #fafafa; }

        @media (max-width: 860px) {
            .booking-row {
                grid-template-columns: 1fr;
                gap: 6px;
                padding: 16px 20px;
            }
        }

        .cell-time {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 0.82rem;
            color: var(--text-muted);
        }
        .cell-time svg { width: 14px; height: 14px; stroke: var(--text-muted); stroke-width: 2; fill: none; flex-shrink: 0; }

        .cell-service { min-width: 0; }

        .service-tag {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.82rem;
            font-weight: 600;
            padding: 0;
        }

        .service-dot {
            width: 8px; height: 8px;
            border-radius: 50%;
            flex-shrink: 0;
        }

        .service-sub {
            font-size: 0.78rem;
            color: var(--text-muted);
            margin-top: 3px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .cell-person {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.85rem;
            min-width: 0;
        }

        .person-avatar {
            width: 26px; height: 26px;
            border-radius: 50%;
            background: var(--wa-light, #e8f8ef);
            color: var(--wa-teal);
            display: flex; align-items: center; justify-content: center;
            font-size: 0.72rem;
            font-weight: 700;
            flex-shrink: 0;
            object-fit: cover;
        }

        .person-name {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .cell-status select {
            appearance: none;
            font-family: inherit;
            font-size: 0.78rem;
            font-weight: 600;
            padding: 5px 26px 5px 12px;
            border-radius: 20px;
            border: none;
            cursor: pointer;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='10' viewBox='0 0 10 10'%3E%3Cpath fill='%23666' d='M2 3l3 3 3-3z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 10px center;
        }

        .status-pill-static {
            display: inline-block;
            font-size: 0.78rem;
            font-weight: 600;
            padding: 5px 14px;
            border-radius: 20px;
        }

        .cell-amount {
            text-align: right;
            font-weight: 700;
            font-size: 0.9rem;
            white-space: nowrap;
        }

        @media (max-width: 860px) {
            .cell-amount { text-align: left; }
        }

        /* Mobile labels */
        .mobile-label {
            display: none;
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: var(--text-muted);
            margin-top: 8px;
        }
        @media (max-width: 860px) {
            .mobile-label { display: block; }
        }

        /* Alerts */
        .alert-banner {
            font-size: 0.85rem;
            padding: 12px 16px;
            margin-bottom: 16px;
            border-radius: 8px;
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }
        .alert-banner.error {
            background: #fef2f2;
            color: #991b1b;
            border-color: #fecaca;
        }

        /* Empty state */
        .empty-state {
            text-align: center;
            padding: 90px 20px;
        }
        .empty-title {
            font-family: 'Fraunces', serif;
            font-size: 1.3rem;
            font-weight: 600;
            margin-bottom: 8px;
        }
        .empty-text {
            font-size: 0.9rem;
            color: var(--text-muted);
            margin-bottom: 22px;
        }
        .btn-empty {
            display: inline-block;
            padding: 10px 22px;
            background: var(--wa-teal);
            color: #fff;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.86rem;
        }
        .btn-empty:hover { background: var(--wa-teal-dark); }

        @media (max-width: 640px) {
            .navbar { padding: 0 20px; }
            .page-shell { padding: 24px 16px 40px; }
        }
    </style>
</head>
<body>

<!-- ═══════════════════════════════════════════
     NAVBAR (unchanged)
     ═══════════════════════════════════════════ -->
<nav class="navbar">
    <a href="index.php" class="nav-brand">
        <div class="nav-logo-icon">
            <svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
        </div>
        <span class="nav-logo-text">Sewa <span>Garau</span></span>
    </a>
    <div class="nav-right">
        <a href="index.php" class="btn-nav btn-nav-outline">Home</a>
        <?php if ($user_role === 'customer'): ?>
            <a href="search.php" class="btn-nav btn-nav-filled">Find Workers</a>
        <?php else: ?>
            <a href="edit-worker.php" class="btn-nav btn-nav-filled">My Profile</a>
        <?php endif; ?>
    </div>
</nav>

<div class="page-shell">

    <div class="page-top">
        <h1 class="page-title"><?= htmlspecialchars($page_title) ?></h1>
        <?php if ($user_role === 'customer'): ?>
            <a href="search.php" class="btn-new">+ Book a Service</a>
        <?php endif; ?>
    </div>

    <?php if (isset($_GET['updated']) && $_GET['updated'] === '1'): ?>
        <div class="alert-banner">Booking status updated.</div>
    <?php endif; ?>

    <?php if (!empty($update_error)): ?>
        <div class="alert-banner error"><?= htmlspecialchars($update_error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if (empty($bookings)): ?>

        <div class="table-card">
            <div class="empty-state">
                <h2 class="empty-title"><?= htmlspecialchars($empty_msg) ?></h2>
                <p class="empty-text"><?= htmlspecialchars($empty_sub) ?></p>
                <?php if ($user_role === 'customer'): ?>
                    <a href="search.php" class="btn-empty">Find Workers</a>
                <?php else: ?>
                    <a href="edit-worker.php" class="btn-empty">Update Profile</a>
                <?php endif; ?>
            </div>
        </div>

    <?php else: ?>

        <div class="table-card">
            <!-- Tabs -->
            <div class="tabs-row" id="tabsRow">
                <button type="button" class="tab-btn active" data-tab="upcoming">Upcoming (<?= $upcoming_count ?>)</button>
                <button type="button" class="tab-btn" data-tab="past">Past (<?= $past_count ?>)</button>
                <button type="button" class="tab-btn" data-tab="all">All (<?= count($bookings) ?>)</button>
            </div>

            <!-- Column header (desktop only) -->
            <div class="col-header">
                <span>Date</span>
                <span>Service</span>
                <span><?= $user_role === 'worker' ? 'Customer' : 'Worker' ?></span>
                <span>Status</span>
                <span style="text-align:right;">Amount</span>
            </div>

            <?php foreach ($grouped as $dateKey => $rows):
                $isDated = $dateKey !== 'unscheduled';
            ?>
                <div class="date-group-heading">
                    <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    <?= $isDated ? date('d M, Y', strtotime($dateKey)) : 'Date not scheduled' ?>
                </div>

                <?php foreach ($rows as $b):
                    $isUpcoming = in_array($b['status'], $upcoming_statuses, true);
                    [$statusText, $statusBg] = statusPillStyle($b['status']);
                    [$tagText, $tagBg] = serviceTagStyle($b['service_type']);
                    $tabGroup = $isUpcoming ? 'upcoming' : 'past';
                ?>
                    <div class="booking-row" data-tab-group="<?= $tabGroup ?>">

                        <div class="cell-time">
                            <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                            <?= date('g:i A', strtotime($b['created_at'])) ?>
                        </div>

                        <div class="cell-service">
                            <div class="service-tag" style="color:<?= $tagText ?>;">
                                <span class="service-dot" style="background:<?= $tagText ?>;"></span>
                                <?= htmlspecialchars($b['service_type'], ENT_QUOTES, 'UTF-8') ?>
                            </div>
                            <div class="service-sub">
                                <a href="booking-detail.php?id=<?= (int)$b['id'] ?>" style="color:inherit;text-decoration:none;">#<?= (int)$b['id'] ?></a> · <?= htmlspecialchars($b['address'], ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        </div>

                        <div class="cell-person">
                            <div class="mobile-label" style="display:none;"></div>
                            <?php if ($user_role === 'worker'): ?>
                                <div class="person-avatar"><?= strtoupper(substr($b['customer_name'], 0, 1)) ?></div>
                                <span class="person-name"><?= htmlspecialchars($b['customer_name'], ENT_QUOTES, 'UTF-8') ?></span>
                            <?php else: ?>
                                <?php if (!empty($b['profile_photo'])): ?>
                                    <img src="uploads/profiles/<?= htmlspecialchars($b['profile_photo'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="person-avatar">
                                <?php else: ?>
                                    <div class="person-avatar"><?= strtoupper(substr($b['worker_name'], 0, 1)) ?></div>
                                <?php endif; ?>
                                <span class="person-name"><?= htmlspecialchars($b['worker_name'], ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="cell-status">
                            <?php
                                $nextOptions = ($user_role === 'worker') ? nextStatusOptions($b['status']) : [];
                            ?>
                            <?php if ($user_role === 'worker' && !empty($nextOptions)): ?>
                                <form method="POST" action="my-bookings.php">
                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                    <select name="new_status" style="background-color:<?= $statusBg ?>;color:<?= $statusText ?>;" onchange="this.form.submit()">
                                        <option value="<?= $b['status'] ?>" selected><?= ucwords(str_replace('_', ' ', $b['status'])) ?></option>
                                        <?php foreach ($nextOptions as $val => $label): ?>
                                            <option value="<?= $val ?>"><?= $label ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                            <?php else: ?>
                                <span class="status-pill-static" style="background:<?= $statusBg ?>;color:<?= $statusText ?>;">
                                    <?= ucwords(str_replace('_', ' ', $b['status'])) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="cell-amount">
                            Rs. <?= number_format($b['total_amount'], 0) ?>
                            <?php if (!empty($b['payment_status'])): ?>
                                <div class="service-sub" style="text-align:right;">
                                    <?= $b['payment_status'] === 'success' ? 'Paid' : ucfirst($b['payment_status']) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>

<script>
// Tab filter — Upcoming / Past / All — no reload
(function () {
    const tabs = document.querySelectorAll('.tab-btn');
    const rows = document.querySelectorAll('.booking-row');
    const groupHeadings = document.querySelectorAll('.date-group-heading');

    function applyTab(tab) {
        rows.forEach(row => {
            row.style.display = (tab === 'all' || row.dataset.tabGroup === tab) ? '' : 'none';
        });
        // Hide a date heading if every row underneath it is hidden
        groupHeadings.forEach(heading => {
            let sibling = heading.nextElementSibling;
            let anyVisible = false;
            while (sibling && sibling.classList.contains('booking-row')) {
                if (sibling.style.display !== 'none') anyVisible = true;
                sibling = sibling.nextElementSibling;
            }
            heading.style.display = anyVisible ? '' : 'none';
        });
    }

    tabs.forEach(tab => {
        tab.addEventListener('click', function () {
            tabs.forEach(t => t.classList.remove('active'));
            this.classList.add('active');
            applyTab(this.dataset.tab);
        });
    });

    applyTab('upcoming');
})();
</script>

</body>
</html>