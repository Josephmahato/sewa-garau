<?php
require 'config.php';
require 'auth_check.php';

// Guard: workers only
if ($_SESSION['user_role'] !== 'worker') {
    header('Location: index.php');
    exit();
}

$user_id = $_SESSION['user_id'];

// Fetch worker row
$stmt = $conn->prepare("SELECT id, location, bio, experience, is_available FROM workers WHERE user_id = ? LIMIT 1");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    header('Location: worker-setup.php');
    exit();
}

$worker    = $result->fetch_assoc();
$worker_id = $worker['id'];
$stmt->close();

// Fetch current tags
$tags_stmt = $conn->prepare("SELECT tag_name FROM worker_tags WHERE worker_id = ?");
$tags_stmt->bind_param('i', $worker_id);
$tags_stmt->execute();
$tags_result = $tags_stmt->get_result();
$current_tags = [];
while ($row = $tags_result->fetch_assoc()) {
    $current_tags[] = $row['tag_name'];
}
$tags_stmt->close();

// Fetch current profile photo
$photo_stmt = $conn->prepare("SELECT profile_photo FROM users WHERE id = ?");
$photo_stmt->bind_param('i', $user_id);
$photo_stmt->execute();
$photo_stmt->bind_result($current_photo);
$photo_stmt->fetch();
$photo_stmt->close();

// Form state
$location_val  = $worker['location'];
$bio_val       = $worker['bio'];
$experience_val = $worker['experience'] ?? '';
$selected_tags = $current_tags;
$is_available  = (bool)$worker['is_available'];
$error         = '';
$success       = (isset($_GET['saved']) && $_GET['saved'] === '1');

// POST processing
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ─── CSRF VALIDATION ─────────────────────────────
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = 'Invalid request. Please refresh the page and try again.';
    }
    // ─────────────────────────────────────────────────

    $location_val = trim($_POST['location'] ?? '');
    $bio_val      = trim($_POST['bio']      ?? '');
    $experience_val = trim($_POST['experience'] ?? '');
    $tags         = $_POST['tags']           ?? [];
    $photo        = $_FILES['profile_photo'] ?? null;

    $selected_tags = is_array($tags) ? $tags : [];

    if ($error === '' && $location_val === '') {
        $error = 'Please enter your location.';
    } elseif ($error === '' && (empty($tags) || !is_array($tags))) {
        $error = 'Please select at least one service tag.';
    }

    $photo_filename = null;
    if ($error === '' && $photo && $photo['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($photo['error'] !== UPLOAD_ERR_OK) {
            $error = 'There was an error uploading your photo. Please try again.';
        } else {
            $allowed_types = ['image/jpeg', 'image/png', 'image/webp'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $real_type = finfo_file($finfo, $photo['tmp_name']);
            finfo_close($finfo);

            if (!in_array($real_type, $allowed_types, true)) {
                $error = 'Please upload a JPG, PNG, or WEBP image.';
            } elseif ($photo['size'] > 2 * 1024 * 1024) {
                $error = 'Photo must be less than 2 MB.';
            } else {
                $upload_dir = __DIR__ . '/uploads/profiles/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                $ext = pathinfo($photo['name'], PATHINFO_EXTENSION);
                $safe_name = uniqid('profile_', true) . '.' . $ext;
                $target_path = $upload_dir . $safe_name;

                if (move_uploaded_file($photo['tmp_name'], $target_path)) {
                    $photo_filename = $safe_name;
                    if ($current_photo && file_exists($upload_dir . $current_photo)) {
                        unlink($upload_dir . $current_photo);
                    }
                } else {
                    $error = 'Failed to save profile photo. Please try again.';
                }
            }
        }
    }

    if ($error === '') {
        $conn->begin_transaction();
        try {
            $upd = $conn->prepare("UPDATE workers SET location = ?, bio = ?, experience = ? WHERE id = ?");
            $upd->bind_param('sssi', $location_val, $bio_val, $experience_val, $worker_id);
            $upd->execute();
            $upd->close();

            $del = $conn->prepare("DELETE FROM worker_tags WHERE worker_id = ?");
            $del->bind_param('i', $worker_id);
            $del->execute();
            $del->close();

            $tag_stmt = $conn->prepare("INSERT INTO worker_tags (worker_id, tag_name) VALUES (?, ?)");
            foreach ($tags as $tag) {
                $tag = trim($tag);
                if ($tag !== '') {
                    $tag_stmt->bind_param('is', $worker_id, $tag);
                    $tag_stmt->execute();
                }
            }
            $tag_stmt->close();

            if ($photo_filename !== null) {
                $uphoto = $conn->prepare("UPDATE users SET profile_photo = ? WHERE id = ?");
                $uphoto->bind_param('si', $photo_filename, $user_id);
                $uphoto->execute();
                $uphoto->close();
            }

            $conn->commit();
            header('Location: edit-worker.php?saved=1');
            exit();

        } catch (Exception $e) {
            $conn->rollback();
            if ($photo_filename && file_exists(__DIR__ . '/uploads/profiles/' . $photo_filename)) {
                unlink(__DIR__ . '/uploads/profiles/' . $photo_filename);
            }
            error_log('Edit worker failed: ' . $e->getMessage());
            $error = 'Something went wrong on our end. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile — Sewa Garau</title>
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

        .btn-nav-filled { color: var(--wa-teal); background: #fff; border: none; }
        .btn-nav-filled:hover { background: #e8f8ef; transform: translateY(-1px); }

        /* ═══ LAYOUT ═══════════════════════════════════════ */
        .page-wrap {
            max-width: 1100px;
            margin: 0 auto;
            padding: 40px 20px;
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: 32px;
        }

        @media (max-width: 900px) {
            .page-wrap { grid-template-columns: 1fr; }
        }

        /* ═══ SIDEBAR ════════════════════════════════════════ */
        .sidebar {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .sidebar-card {
            background: var(--surface);
            border-radius: var(--radius);
            padding: 24px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border-light);
        }

        .sidebar-title {
            font-family: 'Fraunces', serif;
            font-size: 1rem; font-weight: 600;
            margin-bottom: 16px;
            color: var(--text);
        }

        .nav-menu {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .nav-menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 14px;
            border-radius: var(--radius-sm);
            color: var(--text-muted);
            text-decoration: none;
            font-size: 0.9rem; font-weight: 500;
            transition: all var(--transition);
        }

        .nav-menu a:hover {
            background: var(--bg);
            color: var(--text);
        }

        .nav-menu a.active {
            background: var(--wa-teal);
            color: #fff;
            box-shadow: 0 4px 12px rgba(7,94,84,0.25);
        }

        .nav-menu a svg {
            width: 18px; height: 18px;
            stroke: currentColor; stroke-width: 2;
            fill: none; stroke-linecap: round; stroke-linejoin: round;
            flex-shrink: 0;
        }

        /* ═══ AVAILABILITY CARD ════════════════════════════ */
        .avail-card {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .avail-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .avail-label {
            font-size: 0.85rem; font-weight: 600;
            color: var(--text);
        }

        .avail-status {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 0.82rem; font-weight: 700;
        }

        .avail-status.on { color: var(--wa-green); }
        .avail-status.off { color: #e53935; }

        .avail-dot {
            width: 8px; height: 8px; border-radius: 50%;
        }
        .avail-dot.on { background: var(--wa-green); animation: pulse 2s infinite; }
        .avail-dot.off { background: #e53935; }

        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.4; }
        }

        .avail-desc {
            font-size: 0.82rem; color: var(--text-muted);
            line-height: 1.5;
        }

        /* Toggle Switch */
        .toggle-switch {
            position: relative; width: 52px; height: 28px;
            flex-shrink: 0; cursor: pointer;
        }

        .toggle-switch input {
            opacity: 0; width: 0; height: 0; position: absolute;
        }

        .toggle-track {
            position: absolute; inset: 0;
            background: #ccc; border-radius: 28px;
            transition: background 0.3s ease; cursor: pointer;
        }

        .toggle-thumb {
            position: absolute; top: 3px; left: 3px;
            width: 22px; height: 22px;
            background: #fff; border-radius: 50%;
            transition: transform 0.3s ease;
            box-shadow: 0 2px 6px rgba(0,0,0,0.2);
            pointer-events: none;
        }

        .toggle-switch input:checked + .toggle-track { background: var(--wa-green); }
        .toggle-switch input:checked ~ .toggle-thumb { transform: translateX(24px); }

        /* ═══ MAIN CONTENT ═══════════════════════════════════ */
        .main-content {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .content-card {
            background: var(--surface);
            border-radius: var(--radius);
            padding: 32px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border-light);
        }

        .card-header {
            margin-bottom: 28px;
        }

        .card-title {
            font-family: 'Fraunces', serif;
            font-size: 1.4rem; font-weight: 600;
            color: var(--text); letter-spacing: -0.02em;
        }

        .card-subtitle {
            margin-top: 6px;
            font-size: 0.9rem; color: var(--text-muted);
        }

        /* Alerts */
        .alert-success, .alert-error {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            border-radius: var(--radius-sm);
            padding: 14px 18px;
            margin-bottom: 24px;
        }

        .alert-success {
            background: #e8f8ef;
            border: 1.5px solid #b2dfdb;
            border-left: 4px solid var(--wa-green);
            color: #1b5e20;
        }

        .alert-error {
            background: #fff5f5;
            border: 1.5px solid #ffcdd2;
            border-left: 4px solid #e53935;
            color: #7b1f1f;
        }

        .alert-icon { flex-shrink: 0; width: 20px; height: 20px; margin-top: 1px; }
        .alert-text { font-size: 0.9rem; font-weight: 500; line-height: 1.5; }

        /* Form */
        .form-group { margin-bottom: 24px; }

        .form-group label {
            display: block;
            font-size: 0.85rem; font-weight: 600;
            color: var(--text);
            margin-bottom: 10px;
            letter-spacing: 0.02em;
            text-transform: uppercase;
        }

        .form-group label .hint {
            text-transform: none;
            font-weight: 400;
            color: var(--text-muted);
            font-size: 0.82rem;
            margin-left: 4px;
        }

        input[type="text"], textarea {
            width: 100%;
            padding: 14px 18px;
            border: 1.5px solid var(--border);
            border-radius: var(--radius-sm);
            font-family: 'DM Sans', sans-serif;
            font-size: 0.96rem;
            color: var(--text);
            background: #fafafa;
            transition: border-color var(--transition), box-shadow var(--transition), background var(--transition);
            outline: none;
            resize: vertical;
        }

        input[type="text"]::placeholder,
        textarea::placeholder { color: #b0aba3; }

        input[type="text"]:focus, textarea:focus {
            border-color: var(--wa-green);
            background: #fff;
            box-shadow: 0 0 0 4px rgba(37,211,102,0.1);
        }

        textarea { min-height: 120px; line-height: 1.6; }

        .char-counter {
            text-align: right;
            font-size: 0.78rem; color: var(--text-muted);
            margin-top: 6px;
        }
        .char-counter.warning { color: #e53935; font-weight: 600; }

        /* Tag Grid */
        .tag-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 10px;
        }

        .tag-chip { position: relative; }

        .tag-chip input[type="checkbox"] {
            position: absolute; opacity: 0; width: 0; height: 0;
        }

        .tag-chip label {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 14px;
            border: 1.5px solid var(--border);
            border-radius: var(--radius-sm);
            background: #fafafa;
            font-size: 0.88rem; font-weight: 500;
            color: var(--text-muted);
            cursor: pointer;
            transition: all var(--transition);
            text-align: center;
            user-select: none;
            text-transform: none;
        }

        .tag-chip label:hover {
            border-color: var(--wa-green);
            color: var(--text);
            background: var(--wa-light);
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(37,211,102,0.12);
        }

        .tag-chip input:checked + label {
            background: var(--wa-light);
            border-color: var(--wa-green);
            color: var(--wa-teal);
            font-weight: 600;
            box-shadow: 0 2px 8px rgba(37,211,102,0.15);
        }

        .tag-chip .check { display: none; width: 14px; height: 14px; }
        .tag-chip input:checked + label .check { display: inline-block; }

        .tag-chip .check svg {
            stroke: currentColor; stroke-width: 2.5;
            fill: none; stroke-linecap: round; stroke-linejoin: round;
        }

        /* Photo Upload */
        .photo-preview {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 16px;
        }

        .photo-preview img {
            width: 72px; height: 72px;
            object-fit: cover;
            border-radius: 50%;
            border: 3px solid var(--wa-green);
        }

        .photo-preview-info { font-size: 0.88rem; color: var(--text-muted); }
        .photo-preview-info strong { color: var(--text); }

        .file-drop {
            position: relative;
            border: 2px dashed var(--border);
            border-radius: var(--radius-sm);
            padding: 32px 24px;
            text-align: center;
            background: #fafafa;
            transition: all var(--transition);
            cursor: pointer;
        }

        .file-drop:hover {
            border-color: var(--wa-green);
            background: var(--wa-light);
        }

        .file-drop input[type="file"] {
            position: absolute; inset: 0;
            width: 100%; height: 100%;
            opacity: 0; cursor: pointer;
        }

        .file-drop-icon { width: 40px; height: 40px; margin: 0 auto 10px; color: var(--text-muted); }
        .file-drop-text { font-size: 0.92rem; color: var(--text); font-weight: 500; }
        .file-drop-hint { font-size: 0.8rem; color: var(--text-muted); margin-top: 4px; }

        .file-drop.has-file {
            border-color: var(--wa-green);
            background: var(--wa-light);
        }
        .file-drop.has-file .file-drop-text { color: var(--wa-teal); font-weight: 600; }

        /* Submit */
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
            letter-spacing: 0.01em;
            transition: all var(--transition);
            box-shadow: 0 4px 14px rgba(7,94,84,0.3);
            margin-top: 8px;
        }

        .btn-submit:hover {
            background: var(--wa-teal-dark);
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(7,94,84,0.35);
        }

        /* Toast */
        .toast {
            position: fixed; bottom: 24px; left: 50%;
            transform: translateX(-50%) translateY(80px);
            background: #333; color: #fff;
            padding: 12px 22px; border-radius: 24px;
            font-size: 0.88rem; font-weight: 500;
            z-index: 9999; opacity: 0;
            transition: transform 0.35s cubic-bezier(0.34,1.56,0.64,1), opacity 0.35s ease;
            white-space: nowrap; box-shadow: 0 4px 20px rgba(0,0,0,0.25);
        }

        .toast.show { transform: translateX(-50%) translateY(0); opacity: 1; }
        .toast.green { background: var(--wa-green); }
        .toast.red   { background: #e53935; }

        /* Responsive */
        @media (max-width: 640px) {
            .navbar { padding: 0 20px; }
            .page-wrap { padding: 20px 16px; }
            .content-card { padding: 24px; }
            .tag-grid { grid-template-columns: repeat(2, 1fr); }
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
        <a href="worker-profile.php?id=<?= (int)$worker_id ?>" class="btn-nav btn-nav-outline">View Profile</a>
        <a href="logout.php" class="btn-nav btn-nav-filled">Log Out</a>
    </div>
</nav>

<!-- ═══════════════════════════════════════════
     PAGE LAYOUT
     ═══════════════════════════════════════════ -->
<div class="page-wrap">

    <!-- ═══ SIDEBAR ═══════════════════════════════ -->
    <aside class="sidebar">

        <!-- Navigation -->
        <div class="sidebar-card">
            <h3 class="sidebar-title">Menu</h3>
<ul class="nav-menu">
    <?php $current_page = basename($_SERVER['PHP_SELF']); ?>
    <li><a href="index.php" class="<?= $current_page === 'index.php' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
        Dashboard
    </a></li>
    <li><a href="my-bookings.php" class="<?= $current_page === 'my-bookings.php' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
        </svg>
        My Bookings
    </a></li>
    <li><a href="worker-profile.php?id=<?= (int)$worker_id ?>" class="<?= $current_page === 'worker-profile.php' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        Public Profile
    </a></li>
    <li><a href="messages.php" class="<?= $current_page === 'messages.php' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        Messages
    </a></li>
    <li><a href="search.php" class="<?= $current_page === 'search.php' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        Find Workers
    </a></li>
</ul>

        <!-- Availability Toggle -->
        <div class="sidebar-card avail-card" id="availCard">
            <div class="avail-header">
                <span class="avail-label">Availability</span>
                <label class="toggle-switch" title="Toggle availability">
                    <input type="checkbox" id="availToggle" <?= $is_available ? 'checked' : '' ?>>
                    <div class="toggle-track"></div>
                    <div class="toggle-thumb"></div>
                </label>
            </div>
            <div class="avail-status <?= $is_available ? 'on' : 'off' ?>" id="availStatus">
                <div class="avail-dot <?= $is_available ? 'on' : 'off' ?>"></div>
                <?= $is_available ? 'Available Now' : 'Currently Unavailable' ?>
            </div>
            <p class="avail-desc">When unavailable, customers won't see you in search results.</p>
        </div>

    </aside>

    <!-- ═══ MAIN CONTENT ════════════════════════════ -->
    <main class="main-content">

        <div class="content-card">
            <div class="card-header">
                <h1 class="card-title">Edit Your Profile</h1>
                <p class="card-subtitle">Update your services, location, and how customers see you.</p>
            </div>

            <!-- Alerts -->
            <?php if ($success): ?>
            <div class="alert-success" role="alert">
                <svg class="alert-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                </svg>
                <span class="alert-text">Your profile has been saved successfully.</span>
            </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
            <div class="alert-error" role="alert">
                <svg class="alert-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                <span class="alert-text"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <?php endif; ?>

            <form action="edit-worker.php" method="POST" enctype="multipart/form-data" id="editForm">

                <!-- CSRF TOKEN ─────────────────────────────── -->
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                <!-- Location -->
                <div class="form-group">
                    <label for="location">Your Location</label>
                    <input type="text" id="location" name="location"
                        placeholder="e.g. Kathmandu, Lalitpur, Bhaktapur"
                        value="<?= htmlspecialchars($location_val, ENT_QUOTES, 'UTF-8') ?>"
                        required autocomplete="address-level2">
                </div>

                <!-- Service Tags -->
                <div class="form-group">
                    <label>Select Your Services <span class="hint">— pick all that apply</span></label>
                    <div class="tag-grid">
                        <?php
                        $all_tags = [
                            'Plumbing','Electrical','Cleaning','Gardening','Painting',
                            'Carpentry','Cooking','Moving/Shifting','Computer Repair',
                            'Security Guard','Tutoring','Driving'
                        ];
                        $tag_ids = [
                            'Plumbing'=>'tag_plumbing','Electrical'=>'tag_electrical',
                            'Cleaning'=>'tag_cleaning','Gardening'=>'tag_gardening',
                            'Painting'=>'tag_painting','Carpentry'=>'tag_carpentry',
                            'Cooking'=>'tag_cooking','Moving/Shifting'=>'tag_moving',
                            'Computer Repair'=>'tag_computer','Security Guard'=>'tag_security',
                            'Tutoring'=>'tag_tutoring','Driving'=>'tag_driving'
                        ];
                        foreach ($all_tags as $t):
                            $tid = $tag_ids[$t];
                            $checked = in_array($t, $selected_tags, true) ? 'checked' : '';
                        ?>
                        <div class="tag-chip">
                            <input type="checkbox" id="<?= $tid ?>" name="tags[]"
                                value="<?= htmlspecialchars($t, ENT_QUOTES, 'UTF-8') ?>" <?= $checked ?>>
                            <label for="<?= $tid ?>">
                                <span class="check"><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg></span>
                                <?= htmlspecialchars($t, ENT_QUOTES, 'UTF-8') ?>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Experience -->
                <div class="form-group">
                    <label for="experience">Experience <span class="hint">— e.g. "5 years in plumbing, 2 years electrical"</span></label>
                    <input type="text" id="experience" name="experience"
                        placeholder="Describe your work experience..."
                        value="<?= htmlspecialchars($experience_val, ENT_QUOTES, 'UTF-8') ?>"
                        maxlength="100">
                    <div class="char-counter" id="expCounter">0 / 100</div>
                </div>

                <!-- Bio -->
                <div class="form-group">
                    <label for="bio">About You <span class="hint">— max 300 characters</span></label>
                    <textarea id="bio" name="bio"
                        placeholder="Describe your experience, skills, and what customers can expect..."
                        maxlength="300" required><?= htmlspecialchars($bio_val, ENT_QUOTES, 'UTF-8') ?></textarea>
                    <div class="char-counter" id="bioCounter">0 / 300</div>
                </div>

                <!-- Profile Photo -->
                <div class="form-group">
                    <label>Profile Photo <span class="hint">— leave empty to keep current</span></label>
                    <?php if ($current_photo): ?>
                    <div class="photo-preview">
                        <img src="uploads/profiles/<?= htmlspecialchars($current_photo, ENT_QUOTES, 'UTF-8') ?>" alt="Current profile photo">
                        <div class="photo-preview-info">
                            <strong>Current photo</strong><br>Upload a new one below to replace it.
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="file-drop" id="fileDrop">
                        <input type="file" id="profile_photo" name="profile_photo" accept="image/jpeg,image/png,image/webp">
                        <div class="file-drop-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                <polyline points="17 8 12 3 7 8"/>
                                <line x1="12" y1="3" x2="12" y2="15"/>
                            </svg>
                        </div>
                        <div class="file-drop-text" id="fileText">Click or drag new photo here</div>
                        <div class="file-drop-hint">JPG, PNG, WEBP up to 2 MB</div>
                    </div>
                </div>

                <button type="submit" class="btn-submit">Save Changes</button>
            </form>
        </div>

    </main>

</div>

<!-- Toast -->
<div class="toast" id="toast"></div>

<script>
(function() {
    'use strict';

    // Bio counter
    const bio = document.getElementById('bio');
    const counter = document.getElementById('bioCounter');
    function updateCounter() {
        const len = bio.value.length;
        counter.textContent = len + ' / 300';
        counter.classList.toggle('warning', len >= 280);
    }
    bio.addEventListener('input', updateCounter);
    updateCounter();

    // Experience counter
    const exp = document.getElementById('experience');
    const expCounter = document.getElementById('expCounter');
    function updateExpCounter() {
        const len = exp.value.length;
        expCounter.textContent = len + ' / 100';
        expCounter.classList.toggle('warning', len >= 90);
    }
    exp.addEventListener('input', updateExpCounter);
    updateExpCounter();

    // File input
    const fileInput = document.getElementById('profile_photo');
    const fileDrop = document.getElementById('fileDrop');
    const fileText = document.getElementById('fileText');
    fileInput.addEventListener('change', () => {
        if (fileInput.files && fileInput.files.length > 0) {
            fileDrop.classList.add('has-file');
            fileText.textContent = fileInput.files[0].name;
        } else {
            fileDrop.classList.remove('has-file');
            fileText.textContent = 'Click or drag new photo here';
        }
    });

    // Toast
    function showToast(msg, type) {
        const t = document.getElementById('toast');
        t.textContent = msg;
        t.className = 'toast ' + (type || '');
        t.classList.add('show');
        setTimeout(() => t.classList.remove('show'), 3000);
    }

    // Availability toggle AJAX
    const toggle = document.getElementById('availToggle');
    const statusEl = document.getElementById('availStatus');

    toggle.addEventListener('change', function() {
        const wasChecked = this.checked;
        fetch('toggle_availability.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'csrf_token=' + encodeURIComponent('<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>')
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const available = data.is_available === 1;
                statusEl.innerHTML = '<div class="avail-dot ' + (available ? 'on' : 'off') + '"></div>' + (available ? 'Available Now' : 'Currently Unavailable');
                statusEl.className = 'avail-status ' + (available ? 'on' : 'off');
                showToast(available ? 'You are now visible to customers' : 'You are now hidden from search', available ? 'green' : 'red');
            } else {
                toggle.checked = !wasChecked;
                showToast(data.message || 'Failed to update. Please try again.', 'red');
            }
        })
        .catch(() => {
            toggle.checked = !wasChecked;
            showToast('Network error. Please try again.', 'red');
        });
    });

})();
</script>

</body>
</html>