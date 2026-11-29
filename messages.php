<?php
// messages.php — Messaging inbox (enhanced dashboard-style)

require 'config.php';

// ── Guard: must be logged in ─────────────────────────────
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$current_user_id = (int)$_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? '';

// ═══════════════════════════════════════════════════════════
// LOAD CONVERSATIONS — single efficient query
// ═══════════════════════════════════════════════════════════

$sql = "
    SELECT
        partner.id          AS partner_id,
        partner.name        AS partner_name,
        partner.profile_photo,
        latest.message      AS last_message,
        latest.created_at   AS last_time,
        COALESCE(unread.cnt, 0) AS unread_count
    FROM (
        SELECT DISTINCT
            CASE
                WHEN sender_id = ? THEN receiver_id
                ELSE sender_id
            END AS partner_id
        FROM messages
        WHERE sender_id = ? OR receiver_id = ?
    ) AS partners
    JOIN users partner ON partner.id = partners.partner_id
    LEFT JOIN (
        SELECT m1.*
        FROM messages m1
        INNER JOIN (
            SELECT
                LEAST(sender_id, receiver_id) AS user_a,
                GREATEST(sender_id, receiver_id) AS user_b,
                MAX(created_at) AS max_time
            FROM messages
            GROUP BY user_a, user_b
        ) m2 ON (
            LEAST(m1.sender_id, m1.receiver_id) = m2.user_a
            AND GREATEST(m1.sender_id, m1.receiver_id) = m2.user_b
            AND m1.created_at = m2.max_time
        )
    ) latest ON (
        (latest.sender_id = ? AND latest.receiver_id = partner.id)
        OR (latest.sender_id = partner.id AND latest.receiver_id = ?)
    )
    LEFT JOIN (
        SELECT sender_id AS partner_id, COUNT(*) AS cnt
        FROM messages
        WHERE receiver_id = ? AND is_read = 0
        GROUP BY sender_id
    ) unread ON unread.partner_id = partner.id
    ORDER BY latest.created_at DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param('iiiiii', $current_user_id, $current_user_id, $current_user_id,
                   $current_user_id, $current_user_id, $current_user_id);
$stmt->execute();
$result = $stmt->get_result();

$conversations = [];
while ($row = $result->fetch_assoc()) {
    $conversations[] = $row;
}
$stmt->close();

// ── Helper: format relative time ───────────────────────
function timeAgo($datetime) {
    if (empty($datetime)) return '';
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;

    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 172800) return 'Yesterday';
    if ($diff < 604800) return date('l', $time);
    return date('M j', $time);
}

// ── Helper: get pending booking count for navbar ─────────
$pending_count = 0;
if (function_exists('getPendingBookingCount')) {
    $pending_count = getPendingBookingCount($conn, $current_user_id, $user_role);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages — Sewa Garau</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --bg:           #f5f7fa;
            --surface:      #ffffff;
            --wa-teal:      #075e54;
            --wa-teal-dark: #054c44;
            --wa-green:     #25d366;
            --wa-light:     #dcf8c6;
            --wa-blue:      #34b7f1;
            --primary:      #075e54;
            --primary-soft: #e8f8ef;
            --accent:       #f6b41a;
            --accent-soft:  #fff8eb;
            --green:        #25d366;
            --green-soft:   #e8f8ef;
            --green-dark:   #128c7e;
            --text:         #1a1a2e;
            --text-muted:   #8892a0;
            --border:       #e8ecf1;
            --border-light: #f0f2f5;
            --shadow:       0 2px 12px rgba(0,0,0,0.06);
            --shadow-lg:    0 8px 32px rgba(0,0,0,0.08);
            --shadow-xl:    0 20px 60px rgba(0,0,0,0.10);
            --radius:       20px;
            --radius-sm:    14px;
            --radius-pill:  50px;
            --transition:   0.25s ease;
        }

        body {
            font-family: 'Inter', 'DM Sans', sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.6;
            min-height: 100vh;
        }

        /* ═══ NAVBAR (UNCHANGED) ═══════════════════════════ */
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

        .nav-center { display: flex; align-items: center; gap: 28px; }

        .nav-center a {
            color: rgba(255,255,255,0.85);
            text-decoration: none; font-size: 0.9rem; font-weight: 500;
            transition: color var(--transition);
            position: relative;
        }

        .nav-center a:hover { color: #fff; }
        .nav-center a::after {
            content: ''; position: absolute; bottom: -4px; left: 0; right: 0;
            height: 2px; background: var(--wa-green); border-radius: 2px;
            transform: scaleX(0); transform-origin: left;
            transition: transform var(--transition);
        }
        .nav-center a:hover::after { transform: scaleX(1); }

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

        .btn-nav-filled { color: var(--wa-teal); background: #fff; border: none; }
        .btn-nav-filled:hover { background: #e8f8ef; transform: translateY(-1px); }

        .user-pill {
            display: flex; align-items: center; gap: 8px;
            padding: 6px 14px;
            background: rgba(255,255,255,0.12);
            border: 1.5px solid rgba(255,255,255,0.25);
            border-radius: var(--radius-pill);
            font-size: 0.85rem; font-weight: 600; color: #fff;
        }

        .user-pill .avatar {
            width: 26px; height: 26px; border-radius: 50%;
            background: var(--wa-green); color: #fff;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.72rem; font-weight: 700;
        }

        .nav-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 18px;
            height: 18px;
            padding: 0 5px;
            background: #e53935;
            color: #fff;
            border-radius: 9px;
            font-size: 0.7rem;
            font-weight: 700;
            margin-left: 4px;
        }

        /* ═══ DASHBOARD LAYOUT ═════════════════════════════ */
        .dashboard-wrap {
            max-width: 1100px;
            margin: 32px auto;
            padding: 0 24px;
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: 24px;
            align-items: start;
        }

        @media (max-width: 900px) {
            .dashboard-wrap {
                grid-template-columns: 1fr;
            }
        }

        /* ═══ LEFT SIDEBAR ═════════════════════════════════ */
        .sidebar-card {
            background: var(--surface);
            border-radius: var(--radius);
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border);
            padding: 28px 24px;
            position: sticky;
            top: 88px;
        }

        .sidebar-header {
            margin-bottom: 24px;
        }

        .sidebar-title {
            font-size: 1.1rem; font-weight: 700;
            color: var(--text); letter-spacing: -0.01em;
            display: flex; align-items: center; gap: 10px;
        }

        .sidebar-title .icon-box {
            width: 36px; height: 36px;
            border-radius: 10px;
            background: var(--primary-soft);
            color: var(--wa-teal);
            display: flex; align-items: center; justify-content: center;
            font-size: 1rem;
        }

        .search-box {
            position: relative;
            margin-bottom: 20px;
        }

        .search-box input {
            width: 100%;
            padding: 12px 16px 12px 44px;
            border: 1.5px solid var(--border);
            border-radius: var(--radius-sm);
            font-family: inherit;
            font-size: 0.9rem;
            color: var(--text);
            background: var(--bg);
            outline: none;
            transition: border-color var(--transition), box-shadow var(--transition);
        }

        .search-box input:focus {
            border-color: var(--wa-green);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(37,211,102,0.12);
        }

        .search-box input::placeholder { color: #b0aba3; }

        .search-box svg {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            width: 18px; height: 18px;
            stroke: var(--text-muted); stroke-width: 2;
            fill: none; stroke-linecap: round; stroke-linejoin: round;
            pointer-events: none;
        }

        .sidebar-stats {
            display: flex;
            flex-direction: column;
            gap: 12px;
            margin-top: 8px;
        }

        .stat-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 16px;
            background: var(--bg);
            border-radius: var(--radius-sm);
            border: 1px solid var(--border-light);
        }

        .stat-row-label {
            font-size: 0.85rem; color: var(--text-muted); font-weight: 500;
        }

        .stat-row-value {
            font-size: 0.9rem; font-weight: 700; color: var(--text);
        }

        .stat-row-value.unread {
            color: var(--wa-teal);
        }

        .sidebar-actions {
            margin-top: 20px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .btn-sidebar {
            width: 100%;
            padding: 12px 20px;
            border-radius: var(--radius-sm);
            font-family: inherit; font-size: 0.9rem; font-weight: 600;
            cursor: pointer; transition: all var(--transition);
            border: none; text-decoration: none;
            display: flex; align-items: center; justify-content: center;
            gap: 8px;
        }

        .btn-sidebar-primary {
            background: var(--wa-teal); color: #fff;
            box-shadow: 0 4px 14px rgba(7,94,84,0.25);
        }
        .btn-sidebar-primary:hover {
            background: var(--wa-teal-dark);
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(7,94,84,0.35);
        }

        .btn-sidebar-secondary {
            background: var(--surface); color: var(--wa-teal);
            border: 1.5px solid var(--border);
        }
        .btn-sidebar-secondary:hover {
            background: var(--primary-soft);
            border-color: var(--wa-green);
        }

        /* ═══ MAIN CONTENT — CONVERSATIONS ═════════════════ */
        .main-content {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .content-card {
            background: var(--surface);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            overflow: hidden;
            transition: box-shadow var(--transition);
        }

        .content-card:hover {
            box-shadow: var(--shadow-lg);
        }

        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 20px 24px;
            border-bottom: 1px solid var(--border-light);
        }

        .card-title {
            font-size: 1.1rem; font-weight: 700;
            color: var(--text); letter-spacing: -0.01em;
            display: flex; align-items: center; gap: 10px;
        }

        .card-title .icon-box {
            width: 36px; height: 36px;
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1rem;
        }

        .icon-box.teal { background: var(--primary-soft); color: var(--wa-teal); }
        .icon-box.green { background: var(--green-soft); color: var(--green-dark); }

        .card-badge {
            padding: 5px 14px;
            border-radius: var(--radius-pill);
            font-size: 0.8rem; font-weight: 600;
        }

        .badge-green {
            background: var(--green-soft); color: var(--green-dark);
        }
        .badge-teal {
            background: var(--primary-soft); color: var(--wa-teal);
        }

        /* ─── Conversation Items ─────────────────────────── */
        .conversation-item {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 18px 24px;
            text-decoration: none;
            color: inherit;
            border-bottom: 1px solid var(--border-light);
            transition: all var(--transition);
            position: relative;
        }

        .conversation-item:last-child { border-bottom: none; }
        .conversation-item:hover {
            background: #fafbfc;
            padding-left: 28px;
        }
        .conversation-item:active { background: #f5f7fa; }

        .conversation-item.unread {
            background: rgba(7,94,84,0.02);
            border-left: 3px solid var(--wa-teal);
        }
        .conversation-item.unread:hover {
            background: rgba(7,94,84,0.04);
        }

        /* Avatar */
        .avatar-wrap {
            position: relative;
            flex-shrink: 0;
        }

        .avatar {
            width: 52px; height: 52px;
            border-radius: 50%;
            object-fit: cover;
            background: linear-gradient(135deg, var(--primary-soft), var(--primary));
            display: flex; align-items: center; justify-content: center;
            font-family: 'Inter', sans-serif;
            font-size: 1.1rem;
            font-weight: 700;
            color: #fff;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }

        .online-dot {
            width: 14px; height: 14px;
            background: var(--green);
            border: 2.5px solid var(--surface);
            border-radius: 50%;
            position: absolute;
            bottom: 2px;
            right: 2px;
            box-shadow: 0 1px 4px rgba(37,211,102,0.4);
        }

        /* Content */
        .conv-content {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .conv-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .conv-name {
            font-weight: 600;
            font-size: 0.95rem;
            color: var(--text);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .conversation-item.unread .conv-name {
            font-weight: 700;
            color: var(--text);
        }

        .conv-time {
            font-size: 0.78rem;
            color: var(--text-muted);
            flex-shrink: 0;
            font-weight: 500;
        }

        .conversation-item.unread .conv-time {
            color: var(--wa-teal);
            font-weight: 600;
        }

        .conv-preview {
            font-size: 0.88rem;
            color: var(--text-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 95%;
        }

        .conversation-item.unread .conv-preview {
            color: var(--text);
            font-weight: 500;
        }

        /* Unread badge */
        .unread-badge {
            width: 24px; height: 24px;
            background: var(--wa-teal);
            color: #fff;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.72rem;
            font-weight: 700;
            flex-shrink: 0;
            box-shadow: 0 2px 6px rgba(7,94,84,0.3);
        }

        .conv-right {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }

        /* ─── Empty State ──────────────────────────────── */
        .empty-state {
            display: none;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 60px 20px;
            gap: 16px;
        }

        .empty-state.show {
            display: flex;
        }

        .empty-icon {
            width: 80px; height: 80px;
            background: var(--primary-soft);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 2rem;
            box-shadow: 0 4px 16px rgba(7,94,84,0.1);
        }

        .empty-title {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--text);
            letter-spacing: -0.01em;
        }

        .empty-text {
            font-size: 0.9rem;
            color: var(--text-muted);
            max-width: 280px;
            line-height: 1.6;
        }

        .empty-btn {
            padding: 12px 28px;
            background: var(--wa-teal);
            color: #fff;
            text-decoration: none;
            border-radius: var(--radius-pill);
            font-weight: 600;
            font-size: 0.9rem;
            transition: all var(--transition);
            box-shadow: 0 4px 14px rgba(7,94,84,0.25);
            margin-top: 4px;
        }
        .empty-btn:hover {
            background: var(--wa-teal-dark);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(7,94,84,0.35);
        }

        /* ─── Footer ───────────────────────────────────── */
        footer {
            background: var(--wa-teal-dark);
            color: #fff;
            padding: 32px;
            text-align: center;
            margin-top: 40px;
        }
        .footer-text {
            font-size: 0.85rem;
            color: rgba(255,255,255,0.5);
        }

        /* ─── Responsive ───────────────────────────────── */
        @media (max-width: 768px) {
            .navbar { padding: 0 20px; }
            .nav-center { display: none; }

            .dashboard-wrap { padding: 0 16px; margin: 20px auto; }
            .sidebar-card { position: static; padding: 20px; }
            .card-header { padding: 16px 20px; }
            .conversation-item { padding: 14px 20px; }
            .conversation-item:hover { padding-left: 24px; }
            .avatar { width: 48px; height: 48px; font-size: 1rem; }
        }
    </style>
</head>
<body>

<!-- ═══════════════════════════════════════════
     NAVIGATION (UNCHANGED)
     ═══════════════════════════════════════════ -->
<nav class="navbar">
    <a href="index.php" class="nav-brand">
        <div class="nav-logo-icon">
            <svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
        </div>
        <span class="nav-logo-text">Sewa <span>Garau</span></span>
    </a>

    <div class="nav-center">
        <a href="index.php">Home</a>
        <a href="search.php">Find Workers</a>
        <a href="messages.php">Messages</a>
        <a href="index.php#why">Why Us</a>
        <a href="index.php#how">How It Works</a>
    </div>

    <div class="nav-right">
        <?php if (isset($_SESSION['user_id'])): ?>
            <div class="user-pill">
                <div class="avatar" style="width:26px;height:26px;font-size:0.72rem;"><?= strtoupper(substr($_SESSION['user_name'] ?? 'U', 0, 1)) ?></div>
                <span><?= htmlspecialchars($_SESSION['user_name'] ?? 'User', ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <a href="my-bookings.php" class="btn-nav btn-nav-outline">
                My Bookings
                <?php if ($pending_count > 0): ?>
                    <span class="nav-badge"><?= (int)$pending_count ?></span>
                <?php endif; ?>
            </a>
            <?php if ($user_role === 'worker'): ?>
                <a href="edit-worker.php" class="btn-nav btn-nav-outline">My Profile</a>
            <?php endif; ?>
            <a href="logout.php" class="btn-nav btn-nav-filled">Log Out</a>
        <?php else: ?>
            <a href="login.php" class="btn-nav btn-nav-outline">Log in</a>
            <a href="register.php" class="btn-nav btn-nav-filled">Sign up</a>
        <?php endif; ?>
    </div>
</nav>

<!-- ═══════════════════════════════════════════
     DASHBOARD LAYOUT
     ═══════════════════════════════════════════ -->
<div class="dashboard-wrap">

    <!-- ═══ LEFT SIDEBAR ═══════════════════════════ -->
    <aside class="sidebar-card">
        <div class="sidebar-header">
            <h2 class="sidebar-title">
                <span class="icon-box">💬</span>
                Messages
            </h2>
        </div>

        <div class="search-box">
            <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="text" id="searchInput" placeholder="Search conversations..." autocomplete="off">
        </div>

        <div class="sidebar-stats">
            <div class="stat-row">
                <span class="stat-row-label">Total Conversations</span>
                <span class="stat-row-value"><?= count($conversations) ?></span>
            </div>
            <div class="stat-row">
                <span class="stat-row-label">Unread Messages</span>
                <?php
                $total_unread = array_sum(array_column($conversations, 'unread_count'));
                ?>
                <span class="stat-row-value <?= $total_unread > 0 ? 'unread' : '' ?>"><?= (int)$total_unread ?></span>
            </div>
        </div>

        <div class="sidebar-actions">
            <a href="search.php" class="btn-sidebar btn-sidebar-primary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                Find Workers
            </a>
            <a href="index.php" class="btn-sidebar btn-sidebar-secondary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                Back to Home
            </a>
        </div>
    </aside>

    <!-- ═══ MAIN CONTENT ═══════════════════════════ -->
    <main class="main-content">

        <div class="content-card" id="conversationsCard">
            <div class="card-header">
                <h2 class="card-title">
                    <span class="icon-box teal">💬</span>
                    Recent Conversations
                </h2>
                <?php if ($total_unread > 0): ?>
                    <span class="card-badge badge-teal"><?= (int)$total_unread ?> unread</span>
                <?php else: ?>
                    <span class="card-badge badge-green">All caught up</span>
                <?php endif; ?>
            </div>

            <?php if (!empty($conversations)): ?>
                <?php foreach ($conversations as $conv): ?>
                    <a href="conversation.php?with=<?= (int)$conv['partner_id'] ?>"
                       class="conversation-item <?= $conv['unread_count'] > 0 ? 'unread' : '' ?>"
                       data-name="<?= htmlspecialchars(strtolower($conv['partner_name']), ENT_QUOTES, 'UTF-8') ?>">
                        <div class="avatar-wrap">
                            <?php if (!empty($conv['profile_photo'])): ?>
                                <img src="uploads/profiles/<?= htmlspecialchars($conv['profile_photo'], ENT_QUOTES, 'UTF-8') ?>"
                                     alt="" class="avatar">
                            <?php else: ?>
                                <div class="avatar">
                                    <?= strtoupper(substr($conv['partner_name'], 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                            <div class="online-dot"></div>
                        </div>

                        <div class="conv-content">
                            <div class="conv-top">
                                <span class="conv-name"><?= htmlspecialchars($conv['partner_name'], ENT_QUOTES, 'UTF-8') ?></span>
                                <div class="conv-right">
                                    <span class="conv-time"><?= timeAgo($conv['last_time']) ?></span>
                                    <?php if ($conv['unread_count'] > 0): ?>
                                        <span class="unread-badge"><?= (int)$conv['unread_count'] ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <p class="conv-preview"><?= htmlspecialchars($conv['last_message'], ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <!-- Empty State -->
            <div class="empty-state <?= empty($conversations) ? 'show' : '' ?>" id="emptyState">
                <div class="empty-icon">💬</div>
                <h2 class="empty-title">No conversations yet</h2>
                <p class="empty-text">Find a worker and send them a message to get started on your next project!</p>
                <a href="search.php" class="empty-btn">Find Workers</a>
            </div>
        </div>

    </main>
</div>



<script>
(function() {
    'use strict';

    const searchInput = document.getElementById('searchInput');
    const items       = document.querySelectorAll('.conversation-item');
    const emptyState  = document.getElementById('emptyState');
    const card        = document.getElementById('conversationsCard');

    if (!searchInput) return;

    searchInput.addEventListener('input', function() {
        const query = this.value.trim().toLowerCase();
        let visible = 0;

        items.forEach(function(item) {
            const name = item.dataset.name || '';
            const preview = item.querySelector('.conv-preview')?.textContent.toLowerCase() || '';

            if (name.includes(query) || preview.includes(query)) {
                item.style.display = '';
                visible++;
            } else {
                item.style.display = 'none';
            }
        });

        if (visible === 0 && !emptyState.classList.contains('show')) {
            // Show no-results state
            if (!document.getElementById('noResults')) {
                const noResults = document.createElement('div');
                noResults.id = 'noResults';
                noResults.className = 'empty-state show';
                noResults.innerHTML = `
                    <div class="empty-icon">🔍</div>
                    <h2 class="empty-title">No results found</h2>
                    <p class="empty-text">Try a different search term.</p>
                `;
                card.appendChild(noResults);
            }
        } else {
            const noResults = document.getElementById('noResults');
            if (noResults) noResults.remove();
        }

        if (visible === 0 && <?= empty($conversations) ? 'true' : 'false' ?>) {
            emptyState.classList.add('show');
        }
    });
})();
</script>

</body>
</html>