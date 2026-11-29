<?php
// my-profile.php — Unified profile page for both customers and workers

require 'config.php';

// ── Guard: must be logged in ─────────────────────────────
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$current_user_id = (int)$_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'customer';
$user_photo = $_SESSION['user_photo'] ?? '';

// ── Fetch user data ──────────────────────────────────────
$stmt = $conn->prepare("SELECT id, name, email, phone, profile_photo, created_at FROM users WHERE id = ?");
$stmt->bind_param('i', $current_user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if (!$user) {
    header('Location: login.php');
    exit();
}

// ── If worker, fetch worker-specific data ────────────────
$worker_data = null;
if ($user_role === 'worker') {
    $wstmt = $conn->prepare("SELECT id AS worker_id, bio, hourly_rate, is_available, avg_rating, location FROM workers WHERE user_id = ?");
    $wstmt->bind_param('i', $current_user_id);
    $wstmt->execute();
    $wresult = $wstmt->get_result();
    $worker_data = $wresult->fetch_assoc();
    $wstmt->close();

    // Fetch worker tags
    $tags = [];
    if ($worker_data) {
        $tstmt = $conn->prepare("SELECT tag_name FROM worker_tags WHERE worker_id = ? ORDER BY tag_name");
        $tstmt->bind_param('i', $worker_data['worker_id']);
        $tstmt->execute();
        $tresult = $tstmt->get_result();
        while ($t = $tresult->fetch_assoc()) {
            $tags[] = $t['tag_name'];
        }
        $tstmt->close();
    }
}

$profile_photo = $user['profile_photo'] ?? '';
$display_photo = $profile_photo ? 'uploads/profiles/' . $profile_photo : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile — Sewa Garau</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --bg:           #f0f2f0;
            --surface:      #ffffff;
            --primary:      #075e54;
            --primary-dark: #054c44;
            --primary-soft: #e8f8ef;
            --accent:       #e8a838;
            --accent-soft:  #fff8eb;
            --green:        #25d366;
            --green-soft:   #e8f8ef;
            --text:         #1a1a1a;
            --text-muted:   #6b6b6b;
            --border:       #e0dbd4;
            --border-light: #f0eeea;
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

        /* ─── Navbar ─────────────────────────────────── */
        .navbar {
            background: #075e54;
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

        .nav-logo-text span { color: var(--green); }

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
            height: 2px; background: var(--green); border-radius: 2px;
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

        .btn-nav-filled { color: var(--primary); background: #fff; border: none; }
        .btn-nav-filled:hover { background: var(--primary-soft); transform: translateY(-1px); }

        /* ═══ CLICKABLE USER PROFILE DROPDOWN ═══════════════════ */
        .user-dropdown {
            position: relative;
            display: inline-block;
        }

        .user-pill-link {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 5px 14px 5px 5px;
            background: rgba(255,255,255,0.12);
            border: 1.5px solid rgba(255,255,255,0.25);
            border-radius: var(--radius-pill);
            font-size: 0.85rem;
            font-weight: 600;
            color: #fff;
            text-decoration: none;
            cursor: pointer;
            transition: all var(--transition);
        }

        .user-pill-link:hover {
            background: rgba(255,255,255,0.2);
            border-color: rgba(255,255,255,0.4);
        }

        .user-pill-link .avatar-img {
            width: 28px; height: 28px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid rgba(255,255,255,0.3);
            background: #25d366;
        }

        .user-pill-link .avatar-letter {
            width: 28px; height: 28px;
            border-radius: 50%;
            background: #25d366;
            color: #fff;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.72rem; font-weight: 700;
            border: 2px solid rgba(255,255,255,0.3);
        }

        .user-pill-link .chevron {
            font-size: 0.65rem;
            opacity: 0.7;
            transition: transform var(--transition);
        }

        .user-dropdown:hover .chevron {
            transform: rotate(180deg);
        }

        .dropdown-menu {
            display: none;
            position: absolute;
            right: 0;
            top: calc(100% + 6px);
            background: var(--surface);
            border-radius: 12px;
            box-shadow: var(--shadow-lg);
            min-width: 200px;
            overflow: hidden;
            z-index: 1001;
            border: 1px solid var(--border-light);
            animation: fadeDown 0.2s ease;
        }

        @keyframes fadeDown {
            from { opacity: 0; transform: translateY(-8px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .user-dropdown:hover .dropdown-menu {
            display: block;
        }

        .dropdown-header {
            padding: 14px 18px;
            background: var(--primary-soft);
            border-bottom: 1px solid var(--border-light);
        }

        .dropdown-header .name {
            font-weight: 700;
            color: var(--text);
            font-size: 0.9rem;
        }

        .dropdown-header .role {
            font-size: 0.78rem;
            color: var(--text-muted);
            margin-top: 2px;
            text-transform: capitalize;
        }

        .dropdown-menu a {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 18px;
            color: var(--text);
            text-decoration: none;
            font-size: 0.88rem;
            font-weight: 500;
            transition: all var(--transition);
        }

        .dropdown-menu a:hover {
            background: var(--primary-soft);
            color: var(--primary);
            padding-left: 22px;
        }

        .dropdown-menu .divider {
            height: 1px;
            background: var(--border-light);
            margin: 3px 0;
        }

        .dropdown-menu a.logout {
            color: #dc2626;
        }
        .dropdown-menu a.logout:hover {
            background: #fef2f2;
        }

        /* ─── Profile Layout ─────────────────────────── */
        .profile-wrap {
            max-width: 800px;
            margin: 40px auto;
            padding: 0 24px;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--primary);
            text-decoration: none;
            margin-bottom: 24px;
            font-weight: 600;
            font-size: 0.9rem;
            transition: gap var(--transition);
        }
        .back-link:hover { gap: 12px; }

        /* ─── Profile Header Card ────────────────────── */
        .profile-header-card {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            border-radius: var(--radius);
            padding: 48px 32px;
            text-align: center;
            color: #fff;
            margin-bottom: 24px;
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow-lg);
        }

        .profile-header-card::before {
            content: '';
            position: absolute;
            top: -50%; right: -20%;
            width: 300px; height: 300px;
            background: rgba(255,255,255,0.08);
            border-radius: 50%;
        }

        .avatar-container {
            position: relative;
            display: inline-block;
            margin-bottom: 16px;
        }

        .profile-avatar {
            width: 120px; height: 120px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid rgba(255,255,255,0.3);
            box-shadow: 0 8px 30px rgba(0,0,0,0.2);
            background: var(--green);
        }

        .avatar-letter-big {
            width: 120px; height: 120px;
            border-radius: 50%;
            background: var(--green);
            color: #fff;
            display: flex; align-items: center; justify-content: center;
            font-size: 2.5rem; font-weight: 700;
            border: 4px solid rgba(255,255,255,0.3);
            box-shadow: 0 8px 30px rgba(0,0,0,0.2);
        }

        .change-photo-btn {
            position: absolute;
            bottom: 8px;
            right: 8px;
            width: 38px; height: 38px;
            background: #fff;
            color: var(--primary);
            border: none;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
            font-size: 1rem;
            transition: transform var(--transition), box-shadow var(--transition);
        }
        .change-photo-btn:hover {
            transform: scale(1.1);
            box-shadow: 0 6px 16px rgba(0,0,0,0.3);
        }

        .profile-name {
            font-family: 'Fraunces', serif;
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 6px;
            position: relative;
        }

        .profile-role-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 16px;
            background: rgba(255,255,255,0.15);
            border: 1px solid rgba(255,255,255,0.25);
            border-radius: var(--radius-pill);
            font-size: 0.85rem;
            font-weight: 600;
            position: relative;
        }

        /* ─── Profile Cards ──────────────────────────── */
        .profile-card {
            background: var(--surface);
            border-radius: var(--radius);
            padding: 28px;
            box-shadow: var(--shadow);
            margin-bottom: 20px;
            border: 1px solid var(--border-light);
        }

        .card-title {
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--text);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-title .icon {
            width: 32px; height: 32px;
            border-radius: 8px;
            background: var(--primary-soft);
            color: var(--primary);
            display: flex; align-items: center; justify-content: center;
            font-size: 1rem;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: var(--text-muted);
            font-weight: 600;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid var(--border-light);
            border-radius: var(--radius-sm);
            font-size: 0.95rem;
            font-family: inherit;
            color: var(--text);
            background: var(--bg);
            transition: all var(--transition);
            outline: none;
        }

        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            border-color: var(--primary);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(7,94,84,0.08);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 100px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        @media (max-width: 600px) {
            .form-row { grid-template-columns: 1fr; }
        }

        .btn-save {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: #fff;
            border: none;
            padding: 14px 32px;
            border-radius: var(--radius-sm);
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            width: 100%;
            transition: all var(--transition);
            font-family: inherit;
            box-shadow: 0 4px 16px rgba(7,94,84,0.25);
        }
        .btn-save:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 28px rgba(7,94,84,0.35);
        }
        .btn-save:active { transform: translateY(0); }

        .btn-save:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }

        /* ─── Alert ──────────────────────────────────── */
        .alert {
            padding: 14px 20px;
            border-radius: var(--radius-sm);
            margin-bottom: 20px;
            display: none;
            align-items: center;
            gap: 10px;
            font-weight: 500;
            font-size: 0.9rem;
        }
        .alert.show { display: flex; }
        .alert-success {
            background: var(--green-soft);
            color: #166534;
            border: 1px solid #bbf7d0;
        }
        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        /* ─── Info Rows ──────────────────────────────── */
        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 14px 0;
            border-bottom: 1px solid var(--border-light);
        }
        .info-row:last-child { border-bottom: none; }
        .info-label {
            color: var(--text-muted);
            font-size: 0.9rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .info-value {
            color: var(--text);
            font-weight: 600;
            font-size: 0.9rem;
        }

        /* ─── Worker Stats ───────────────────────────── */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-bottom: 20px;
        }

        .stat-box {
            background: var(--bg);
            border-radius: var(--radius-sm);
            padding: 20px;
            text-align: center;
            border: 1px solid var(--border-light);
        }

        .stat-box .number {
            font-family: 'Fraunces', serif;
            font-size: 1.6rem;
            font-weight: 700;
            color: var(--primary);
        }

        .stat-box .label {
            font-size: 0.8rem;
            color: var(--text-muted);
            margin-top: 4px;
            font-weight: 500;
        }

        /* ─── Tags Display ───────────────────────────── */
        .tags-display {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .tag-item {
            padding: 6px 14px;
            background: var(--primary-soft);
            color: var(--primary);
            border-radius: var(--radius-pill);
            font-size: 0.85rem;
            font-weight: 600;
        }

        /* ─── Responsive ─────────────────────────────── */
        @media (max-width: 768px) {
            .navbar { padding: 0 20px; }
            .nav-center { display: none; }
            .user-dropdown { display: none; }
            .profile-wrap { padding: 0 16px; margin: 24px auto; }
            .profile-header-card { padding: 36px 24px; }
            .profile-avatar, .avatar-letter-big { width: 100px; height: 100px; }
            .profile-name { font-size: 1.5rem; }
            .stats-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<!-- ═══════════════════════════════════════════
     NAVIGATION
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
        <div class="user-dropdown">
            <a href="my-profile.php" class="user-pill-link">
                <?php if ($user_photo): ?>
                    <img src="<?= htmlspecialchars($user_photo) ?>" alt="" class="avatar-img">
                <?php else: ?>
                    <div class="avatar-letter"><?= strtoupper(substr($user['name'], 0, 1)) ?></div>
                <?php endif; ?>
                <span><?= htmlspecialchars($user['name']) ?></span>
                <span class="chevron">▼</span>
            </a>
            <div class="dropdown-menu">
                <div class="dropdown-header">
                    <div class="name"><?= htmlspecialchars($user['name']) ?></div>
                    <div class="role"><?= ucfirst($user_role) ?> Account</div>
                </div>
                <a href="my-profile.php"><span>👤</span> My Profile</a>
                <a href="my-bookings.php"><span>📋</span> My Bookings</a>
                <?php if ($user_role === 'worker'): ?>
                    <a href="edit-worker.php"><span>🛠️</span> Worker Dashboard</a>
                <?php endif; ?>
                <a href="messages.php"><span>💬</span> Messages</a>
                <div class="divider"></div>
                <a href="logout.php" class="logout"><span>🚪</span> Log Out</a>
            </div>
        </div>
        <a href="logout.php" class="btn-nav btn-nav-filled">Log Out</a>
    </div>
</nav>

<!-- ═══════════════════════════════════════════
     PROFILE CONTENT
     ═══════════════════════════════════════════ -->
<div class="profile-wrap">
    <a href="index.php" class="back-link">← Back to Home</a>

    <div id="alertBox" class="alert"></div>

    <!-- Profile Header -->
    <div class="profile-header-card">
        <div class="avatar-container">
            <?php if ($display_photo): ?>
                <img src="<?= htmlspecialchars($display_photo) ?>" alt="Profile" class="profile-avatar" id="avatarPreview">
            <?php else: ?>
                <div class="avatar-letter-big" id="avatarPreview"><?= strtoupper(substr($user['name'], 0, 1)) ?></div>
            <?php endif; ?>
            <button type="button" class="change-photo-btn" id="changePhotoBtn" title="Change Photo">📷</button>
        </div>
        <div class="profile-name"><?= htmlspecialchars($user['name']) ?></div>
        <span class="profile-role-badge">
            <?= $user_role === 'worker' ? '🛠️' : '👤' ?>
            <?= ucfirst($user_role) ?>
        </span>
    </div>

    <!-- Worker Stats (only for workers) -->
    <?php if ($user_role === 'worker' && $worker_data): ?>
    <div class="stats-grid">
        <div class="stat-box">
            <div class="number"><?= number_format($worker_data['avg_rating'] ?? 0, 1) ?></div>
            <div class="label">Avg Rating</div>
        </div>
        <div class="stat-box">
            <div class="number">NPR <?= number_format($worker_data['hourly_rate'] ?? 0) ?></div>
            <div class="label">Hourly Rate</div>
        </div>
        <div class="stat-box">
            <div class="number"><?= $worker_data['is_available'] ? '✅' : '❌' ?></div>
            <div class="label">Available</div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Edit Profile Form -->
    <div class="profile-card">
        <div class="card-title">
            <span class="icon">✏️</span>
            Edit Profile
        </div>
        <form id="profileForm" enctype="multipart/form-data">
            <input type="file" id="photoInput" name="profile_photo" accept="image/*" style="display:none;">

            <div class="form-row">
                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" name="name" value="<?= htmlspecialchars($user['name']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" value="<?= htmlspecialchars($user['email'] ?? '') ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Phone</label>
                    <input type="tel" name="phone" value="<?= htmlspecialchars($user['phone'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Location</label>
                    <input type="text" name="location" value="<?= htmlspecialchars($worker_data['location'] ?? '') ?>" placeholder="e.g., Kathmandu">
                </div>
            </div>

            <?php if ($user_role === 'worker' && $worker_data): ?>
            <div class="form-group">
                <label>Bio</label>
                <textarea name="bio" placeholder="Tell customers about yourself..."><?= htmlspecialchars($worker_data['bio'] ?? '') ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Hourly Rate (NPR)</label>
                    <input type="number" name="hourly_rate" value="<?= htmlspecialchars($worker_data['hourly_rate'] ?? '') ?>" placeholder="500">
                </div>
                <div class="form-group">
                    <label>Availability</label>
                    <select name="is_available">
                        <option value="1" <?= ($worker_data['is_available'] ?? 0) == 1 ? 'selected' : '' ?>>✅ Available</option>
                        <option value="0" <?= ($worker_data['is_available'] ?? 0) == 0 ? 'selected' : '' ?>>❌ Not Available</option>
                    </select>
                </div>
            </div>

            <?php if (!empty($tags)): ?>
            <div class="form-group">
                <label>Your Skills</label>
                <div class="tags-display">
                    <?php foreach ($tags as $tag): ?>
                        <span class="tag-item"><?= htmlspecialchars($tag) ?></span>
                    <?php endforeach; ?>
                </div>
                <p style="font-size: 0.8rem; color: var(--text-muted); margin-top: 8px;">
                    Manage skills from <a href="edit-worker.php" style="color: var(--primary); font-weight: 600;">Worker Dashboard</a>
                </p>
            </div>
            <?php endif; ?>
            <?php endif; ?>

            <button type="submit" class="btn-save" id="saveBtn">💾 Save Changes</button>
        </form>
    </div>

    <!-- Account Info -->
    <div class="profile-card">
        <div class="card-title">
            <span class="icon">🔒</span>
            Account Info
        </div>
        <div class="info-row">
            <span class="info-label">📅 Member Since</span>
            <span class="info-value"><?= date('F d, Y', strtotime($user['created_at'] ?? 'now')) ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">🆔 User ID</span>
            <span class="info-value">#<?= $user['id'] ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">👤 Account Type</span>
            <span class="info-value"><?= ucfirst($user_role) ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">📧 Email</span>
            <span class="info-value"><?= htmlspecialchars($user['email'] ?? 'Not set') ?></span>
        </div>
    </div>
</div>

<script>
// ── Photo preview & upload trigger ───────────────────
document.getElementById('changePhotoBtn').addEventListener('click', function() {
    document.getElementById('photoInput').click();
});

document.getElementById('photoInput').addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
        // Validate
        const allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!allowed.includes(file.type)) {
            showAlert('Only JPG, PNG, GIF, WEBP images allowed', 'error');
            this.value = '';
            return;
        }
        if (file.size > 2 * 1024 * 1024) {
            showAlert('Image must be less than 2MB', 'error');
            this.value = '';
            return;
        }

        // Preview
        const reader = new FileReader();
        reader.onload = function(e) {
            const preview = document.getElementById('avatarPreview');
            if (preview.tagName === 'IMG') {
                preview.src = e.target.result;
            } else {
                // Replace div with img
                const img = document.createElement('img');
                img.src = e.target.result;
                img.className = 'profile-avatar';
                img.id = 'avatarPreview';
                preview.parentNode.replaceChild(img, preview);
            }
        };
        reader.readAsDataURL(file);
    }
});

// ── Form submission ──────────────────────────────────
document.getElementById('profileForm').addEventListener('submit', async function(e) {
    e.preventDefault();

    const formData = new FormData(this);
    const btn = document.getElementById('saveBtn');
    const originalText = btn.innerHTML;

    btn.innerHTML = '⏳ Saving...';
    btn.disabled = true;

    try {
        const response = await fetch('update-profile.php', {
            method: 'POST',
            body: formData
        });

        const data = await response.json();

        if (data.success) {
            showAlert('✅ ' + data.message, 'success');
            // Update navbar photo if changed
            if (data.photo_url) {
                const navImg = document.querySelector('.user-pill-link .avatar-img');
                if (navImg) {
                    navImg.src = data.photo_url;
                }
            }
        } else {
            showAlert('❌ ' + data.message, 'error');
        }
    } catch (err) {
        showAlert('❌ Something went wrong. Try again.', 'error');
    } finally {
        btn.innerHTML = originalText;
        btn.disabled = false;
    }
});

function showAlert(message, type) {
    const alert = document.getElementById('alertBox');
    alert.className = 'alert alert-' + type + ' show';
    alert.textContent = message;
    setTimeout(() => {
        alert.classList.remove('show');
    }, 4000);
}
</script>

</body>
</html>