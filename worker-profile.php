<?php
// worker-profile.php — Redesigned public worker profile page (Dashboard-style)

require 'config.php';

// FIX #1: Generate CSRF token if missing (needed for review form)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$worker_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($worker_id <= 0) {
    http_response_code(404);
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Not Found</title></head>'
       . '<body style="font-family:sans-serif;text-align:center;padding-top:80px;">'
       . '<h2 style="color:#075e54;">Worker not found</h2>'
       . '<p>Please check the URL and try again.</p>'
       . '<a href="search.php" style="color:#075e54;font-weight:600;">← Browse workers</a>'
       . '</body></html>';
    exit();
}

$stmt = $conn->prepare("
    SELECT w.id AS worker_id, w.user_id, w.location, w.bio, w.experience, w.avg_rating, w.is_available,
           w.created_at AS worker_created, u.name, u.email, u.profile_photo, u.created_at AS user_created
    FROM workers w JOIN users u ON w.user_id = u.id
    WHERE w.id = ? LIMIT 1
");
$stmt->bind_param('i', $worker_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    http_response_code(404);
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Not Found</title></head>'
       . '<body style="font-family:sans-serif;text-align:center;padding-top:80px;">'
       . '<h2 style="color:#075e54;">Worker not found</h2>'
       . '<p>This worker profile does not exist or has been removed.</p>'
       . '<a href="search.php" style="color:#075e54;font-weight:600;">← Browse workers</a>'
       . '</body></html>';
    exit();
}

$worker = $result->fetch_assoc();
$stmt->close();

$is_logged_in   = isset($_SESSION['user_id']);
$is_own_profile = $is_logged_in && ($_SESSION['user_id'] == $worker['user_id']);
$user_role      = $is_logged_in ? ($_SESSION['user_role'] ?? '') : '';
$customer_id    = $is_logged_in ? $_SESSION['user_id'] : 0;

$tags = [];
$tag_stmt = $conn->prepare("SELECT tag_name FROM worker_tags WHERE worker_id = ? ORDER BY tag_name ASC");
$tag_stmt->bind_param('i', $worker_id);
$tag_stmt->execute();
$tag_result = $tag_stmt->get_result();
while ($row = $tag_result->fetch_assoc()) { $tags[] = $row['tag_name']; }
$tag_stmt->close();

$reviews = [];
$review_stmt = $conn->prepare("
    SELECT r.id, r.stars, r.review_text, r.created_at, u.name AS reviewer_name
    FROM ratings r JOIN users u ON r.customer_id = u.id
    WHERE r.worker_id = ? ORDER BY r.created_at DESC
");
$review_stmt->bind_param('i', $worker_id);
$review_stmt->execute();
$review_result = $review_stmt->get_result();
while ($row = $review_result->fetch_assoc()) { $reviews[] = $row; }
$review_stmt->close();

$review_count = count($reviews);

// Calculate real stats
$member_since = date('F Y', strtotime($worker['user_created']));
$years_exp = max(1, floor((time() - strtotime($worker['worker_created'])) / (365 * 24 * 60 * 60)));
$jobs_done = $review_count;

$display_experience = !empty($worker['experience']) ? $worker['experience'] : $years_exp . '+ yr' . ($years_exp > 1 ? 's' : '');

$review_success = false;
$review_error   = '';
$already_reviewed = false;

if ($is_logged_in && $user_role === 'customer') {
    $check_stmt = $conn->prepare("SELECT id FROM ratings WHERE worker_id = ? AND customer_id = ? LIMIT 1");
    $check_stmt->bind_param('ii', $worker_id, $customer_id);
    $check_stmt->execute();
    $check_stmt->store_result();
    $already_reviewed = ($check_stmt->num_rows > 0);
    $check_stmt->close();
}

// FIX #2: Validate CSRF token on review POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['stars'], $_POST['review_text'])) {
    $token = $_POST['csrf_token'] ?? '';
    if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $review_error = 'Invalid request. Please refresh the page and try again.';
    } elseif (!$is_logged_in) {
        $review_error = 'You must be logged in to leave a review.';
    } elseif ($user_role !== 'customer') {
        $review_error = 'Only customers can leave reviews.';
    } elseif ($is_own_profile) {
        $review_error = 'You cannot review your own profile.';
    } elseif ($already_reviewed) {
        $review_error = 'You have already reviewed this worker.';
    } else {
        $stars = intval($_POST['stars']);
        $text  = trim($_POST['review_text'] ?? '');
        if ($stars < 1 || $stars > 5) {
            $review_error = 'Please select a rating between 1 and 5 stars.';
        } elseif ($text === '') {
            $review_error = 'Please write a review before submitting.';
        } else {
            $ins = $conn->prepare("INSERT INTO ratings (worker_id, customer_id, stars, review_text) VALUES (?, ?, ?, ?)");
            $ins->bind_param('iiis', $worker_id, $customer_id, $stars, $text);
            if ($ins->execute()) {
                $ins->close();
                $avg_stmt = $conn->prepare("UPDATE workers SET avg_rating = (SELECT AVG(stars) FROM ratings WHERE worker_id = ?) WHERE id = ?");
                $avg_stmt->bind_param('ii', $worker_id, $worker_id);
                $avg_stmt->execute();
                $avg_stmt->close();
                header("Location: worker-profile.php?id=$worker_id&success=1");
                exit();
            } else {
                $ins->close();
                $review_error = 'Something went wrong. Please try again.';
            }
        }
    }
}

if (isset($_GET['success']) && $_GET['success'] === '1') { $review_success = true; }

$show_review_form = ($is_logged_in && $user_role === 'customer' && !$is_own_profile && !$already_reviewed);

// FIX #1 (cont): Use getPendingBookingCount() in navbar if logged in
$pending_count = 0;
if ($is_logged_in) {
    $pending_count = getPendingBookingCount($conn, $_SESSION['user_id'], $user_role);
}

function renderStars($rating, $size = 'md') {
    $pct = max(0, min(100, ($rating / 5) * 100));
    $s = $size === 'lg' ? '1.3rem' : '0.95rem';
    return '<span class="star-wrap" style="font-size:' . $s . '">'
         . '<span class="stars-bg">★★★★★</span>'
         . '<span class="stars-fill" style="width:' . $pct . '%">★★★★★</span>'
         . '</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($worker['name'], ENT_QUOTES, 'UTF-8') ?> — Sewa Garau</title>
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
            max-width: 1200px;
            margin: 32px auto;
            padding: 0 24px;
            display: grid;
            grid-template-columns: 320px 1fr;
            gap: 24px;
            align-items: start;
        }

        @media (max-width: 900px) {
            .dashboard-wrap {
                grid-template-columns: 1fr;
            }
        }

        /* ═══ LEFT SIDEBAR CARD ════════════════════════════ */
        .sidebar-card {
            background: var(--surface);
            border-radius: var(--radius);
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border);
            padding: 32px 24px;
            position: sticky;
            top: 88px;
            text-align: center;
        }

        .sidebar-photo-wrap {
            position: relative;
            margin-bottom: 20px;
        }

        .sidebar-photo {
            width: 140px; height: 140px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid var(--surface);
            box-shadow: 0 8px 30px rgba(0,0,0,0.12);
            background: linear-gradient(135deg, var(--primary-soft), var(--primary));
            display: flex; align-items: center; justify-content: center;
            font-family: 'Inter', sans-serif;
            font-size: 3rem; font-weight: 700; color: #fff;
            margin: 0 auto;
        }

        .status-ring {
            position: absolute;
            bottom: 8px; right: calc(50% - 70px + 8px);
            width: 22px; height: 22px;
            border-radius: 50%;
            border: 3px solid var(--surface);
            background: var(--green);
            box-shadow: 0 2px 8px rgba(37,211,102,0.4);
        }

        .status-ring.unavailable {
            background: #e53935;
            box-shadow: 0 2px 8px rgba(229,57,53,0.4);
        }

        .sidebar-name {
            font-size: 1.35rem; font-weight: 700;
            color: var(--text); margin-bottom: 4px;
            letter-spacing: -0.02em;
        }

        .sidebar-role {
            font-size: 0.85rem; color: var(--text-muted);
            font-weight: 500; margin-bottom: 16px;
        }

        .sidebar-rating {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: var(--accent-soft);
            padding: 8px 16px;
            border-radius: var(--radius-pill);
            margin-bottom: 20px;
        }

        .sidebar-rating .star-wrap { font-size: 0.9rem; }
        .sidebar-rating .rating-num {
            font-weight: 700; color: var(--text); font-size: 0.95rem;
        }
        .sidebar-rating .rating-count {
            font-size: 0.8rem; color: var(--text-muted);
        }

        .sidebar-actions {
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

        .btn-sidebar-green {
            background: var(--wa-green); color: #fff;
            box-shadow: 0 4px 14px rgba(37,211,102,0.25);
        }
        .btn-sidebar-green:hover {
            background: #1fba58;
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(37,211,102,0.35);
        }

        .sidebar-info {
            margin-top: 24px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
            text-align: left;
        }

        .info-row {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 0;
            font-size: 0.88rem;
            color: var(--text-muted);
        }

        .info-row svg {
            width: 18px; height: 18px;
            stroke: var(--wa-teal); stroke-width: 2;
            fill: none; stroke-linecap: round; stroke-linejoin: round;
            flex-shrink: 0;
        }

        .info-row strong {
            color: var(--text); font-weight: 600;
            display: block;
            font-size: 0.82rem;
            margin-bottom: 2px;
        }

        /* ═══ MAIN CONTENT AREA ════════════════════════════ */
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
            padding: 28px;
            transition: box-shadow var(--transition);
        }

        .content-card:hover {
            box-shadow: var(--shadow-lg);
        }

        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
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
        .icon-box.blue { background: #e3f2fd; color: #1565c0; }
        .icon-box.gold { background: var(--accent-soft); color: #b8860b; }
        .icon-box.green { background: var(--green-soft); color: var(--green-dark); }
        .icon-box.purple { background: #f3e8fd; color: #7b1fa2; }

        .card-badge {
            padding: 4px 12px;
            border-radius: var(--radius-pill);
            font-size: 0.78rem; font-weight: 600;
        }

        .badge-green {
            background: var(--green-soft); color: var(--green-dark);
        }
        .badge-red {
            background: #ffebee; color: #c62828;
        }

        /* ═══ STATS ROW ════════════════════════════════════ */
        .stats-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-bottom: 0;
        }

        @media (max-width: 600px) {
            .stats-row { grid-template-columns: 1fr; }
        }

        .stat-card {
            background: var(--bg);
            border: 1px solid var(--border);
            border-radius: var(--radius-sm);
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 14px;
            transition: all var(--transition);
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow);
            border-color: var(--wa-green);
        }

        .stat-icon-box {
            width: 44px; height: 44px;
            border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.2rem;
            flex-shrink: 0;
        }

        .stat-icon-box.teal { background: var(--primary-soft); }
        .stat-icon-box.blue { background: #e3f2fd; }
        .stat-icon-box.gold { background: var(--accent-soft); }
        .stat-icon-box.purple { background: #f3e8fd; }

        .stat-info h4 {
            font-size: 1.15rem; font-weight: 700;
            color: var(--text); line-height: 1.2;
        }

        .stat-info p {
            font-size: 0.8rem; color: var(--text-muted);
            font-weight: 500; margin-top: 2px;
        }

        /* ═══ TAGS ═══════════════════════════════════════════ */
        .tags-wrap {
            display: flex; flex-wrap: wrap; gap: 8px;
        }

        .tag-pill {
            padding: 8px 16px;
            background: var(--green-soft);
            border: 1px solid rgba(37,211,102,0.15);
            border-radius: var(--radius-pill);
            font-size: 0.82rem; font-weight: 600;
            color: var(--wa-teal);
            transition: all var(--transition);
        }

        .tag-pill:hover {
            background: var(--wa-green);
            color: #fff;
            transform: translateY(-1px);
        }

        /* ═══ BIO & EXPERIENCE ═══════════════════════════════ */
        .bio-text {
            font-size: 0.95rem; color: var(--text-muted);
            line-height: 1.8;
        }

        .empty-state {
            font-style: italic; color: var(--text-muted);
            opacity: 0.7; padding: 12px 0;
        }

        /* ═══ REVIEWS ════════════════════════════════════════ */
        .reviews-list { display: flex; flex-direction: column; gap: 0; }

        .review-item {
            padding: 20px 0;
            border-bottom: 1px solid var(--border-light);
        }

        .review-item:last-child { border-bottom: none; padding-bottom: 0; }
        .review-item:first-child { padding-top: 0; }

        .review-header {
            display: flex; align-items: center;
            justify-content: space-between; margin-bottom: 10px;
            flex-wrap: wrap; gap: 8px;
        }

        .reviewer-info { display: flex; align-items: center; gap: 12px; }

        .reviewer-avatar {
            width: 42px; height: 42px; border-radius: 50%;
            background: linear-gradient(135deg, var(--wa-teal), var(--wa-green));
            color: #fff;
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 0.85rem;
            flex-shrink: 0;
        }

        .reviewer-name { font-weight: 600; font-size: 0.95rem; color: var(--text); }
        .review-date   { font-size: 0.8rem; color: var(--text-muted); }

        .star-wrap-review {
            position: relative; display: inline-block;
            letter-spacing: 2px; line-height: 1; font-size: 0.9rem;
        }

        .stars-bg-r { color: #e0e0e0; }
        .stars-fill-r {
            position: absolute; top: 0; left: 0;
            color: var(--accent); overflow: hidden; white-space: nowrap;
        }

        .review-text { font-size: 0.9rem; color: var(--text-muted); line-height: 1.7; }

        .empty-reviews {
            text-align: center; padding: 40px 20px; color: var(--text-muted);
        }

        .empty-reviews-icon {
            width: 60px; height: 60px; color: var(--border);
            margin: 0 auto 14px;
        }

        /* ═══ REVIEW FORM ════════════════════════════════════ */
        .review-form { display: flex; flex-direction: column; gap: 18px; }

        .star-input-label {
            font-size: 0.85rem; font-weight: 600; color: var(--text);
            margin-bottom: 4px; display: block;
        }

        .star-input {
            display: flex; gap: 6px;
            flex-direction: row-reverse; justify-content: flex-end;
        }

        .star-input input { display: none; }

        .star-input label {
            font-size: 2rem; color: #e0e0e0;
            cursor: pointer; transition: color 0.15s ease; line-height: 1;
        }

        .star-input label:hover,
        .star-input label:hover ~ label,
        .star-input input:checked ~ label { color: var(--accent); }

        .form-group { display: flex; flex-direction: column; gap: 8px; }
        .form-group label { font-size: 0.85rem; font-weight: 600; color: var(--text); }

        .form-group textarea {
            width: 100%; padding: 14px 16px;
            border: 1.5px solid var(--border);
            border-radius: var(--radius-sm);
            font-family: 'Inter', sans-serif; font-size: 0.95rem; color: var(--text);
            background: #fafafa; resize: vertical; min-height: 100px;
            outline: none; transition: border-color var(--transition), box-shadow var(--transition);
        }

        .form-group textarea:focus {
            border-color: var(--wa-green);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(37,211,102,0.12);
        }

        .form-group textarea::placeholder { color: #b0aba3; }

        .btn-submit {
            padding: 13px 28px;
            background: var(--wa-teal); color: #fff;
            border: none; border-radius: var(--radius-sm);
            font-family: inherit; font-size: 0.95rem; font-weight: 600;
            cursor: pointer; transition: all var(--transition);
            box-shadow: 0 4px 14px rgba(7,94,84,0.3);
            align-self: flex-start;
        }

        .btn-submit:hover {
            background: var(--wa-teal-dark);
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(7,94,84,0.35);
        }

        .login-notice {
            background: var(--green-soft);
            border: 1.5px solid #b2dfdb;
            border-radius: var(--radius-sm);
            padding: 16px 20px; font-size: 0.9rem; color: var(--wa-teal);
        }

        .login-notice a { color: var(--wa-teal); font-weight: 600; text-decoration: none; }
        .login-notice a:hover { text-decoration: underline; }

        /* ═══ ALERTS ═════════════════════════════════════════ */
        .alert {
            display: flex; align-items: center; gap: 12px;
            border-radius: var(--radius-sm); padding: 14px 18px;
            font-weight: 500; font-size: 0.95rem; margin-bottom: 16px;
        }

        .alert-success {
            background: #e8f8ef; border: 1.5px solid #b2dfdb;
            border-left: 4px solid #25d366; color: #1b5e20;
        }

        .alert-error {
            background: #fff5f5; border: 1.5px solid #ffcdd2;
            border-left: 4px solid #e53935; color: #7b1f1f;
        }

        /* ═══ FOOTER ═════════════════════════════════════════ */
        footer {
            background: var(--wa-teal-dark);
            color: #fff; padding: 32px; text-align: center;
            margin-top: 40px;
        }

        .footer-text { font-size: 0.85rem; color: rgba(255,255,255,0.5); }

        /* ═══ RESPONSIVE ═════════════════════════════════════ */
        @media (max-width: 768px) {
            .navbar { padding: 0 20px; }
            .nav-center { display: none; }
            .dashboard-wrap { padding: 0 16px; margin: 20px auto; }
            .sidebar-card { position: static; padding: 24px 20px; }
            .sidebar-photo { width: 110px; height: 110px; font-size: 2.5rem; }
            .content-card { padding: 20px; }
            .stats-row { grid-template-columns: 1fr; }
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
        <?php if ($is_logged_in): ?>
            <div class="user-pill">
                <div class="avatar"><?= strtoupper(substr($_SESSION['user_name'] ?? 'U', 0, 1)) ?></div>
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
        <div class="sidebar-photo-wrap">
            <?php if (!empty($worker['profile_photo'])): ?>
                <img src="uploads/profiles/<?= htmlspecialchars($worker['profile_photo'], ENT_QUOTES, 'UTF-8') ?>"
                     alt="<?= htmlspecialchars($worker['name'], ENT_QUOTES, 'UTF-8') ?>"
                     class="sidebar-photo">
            <?php else: ?>
                <div class="sidebar-photo">
                    <?= strtoupper(substr($worker['name'], 0, 1)) ?>
                </div>
            <?php endif; ?>
            <div class="status-ring <?= $worker['is_available'] ? '' : 'unavailable' ?>"></div>
        </div>

        <h1 class="sidebar-name"><?= htmlspecialchars($worker['name'], ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="sidebar-role">Service Provider</p>

        <div class="sidebar-rating">
            <?= renderStars((float)$worker['avg_rating'], 'md') ?>
            <span class="rating-num"><?= number_format((float)$worker['avg_rating'], 1) ?></span>
            <span class="rating-count">(<?= $review_count ?>)</span>
        </div>

        <div class="sidebar-actions">
            <?php if ($is_own_profile): ?>
                <a href="edit-worker.php" class="btn-sidebar btn-sidebar-secondary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                    Edit Profile
                </a>
                <a href="messages.php" class="btn-sidebar btn-sidebar-green">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    Messages
                </a>
            <?php elseif ($is_logged_in): ?>
                <a href="conversation.php?with=<?= (int)$worker['user_id'] ?>" class="btn-sidebar btn-sidebar-green">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    Message
                </a>
                <a href="book-service.php?worker_id=<?= (int)$worker_id ?>" class="btn-sidebar btn-sidebar-primary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    Book Now
                </a>
            <?php else: ?>
                <a href="login.php?redirect=<?= urlencode('conversation.php?with=' . (int)$worker['user_id']) ?>" class="btn-sidebar btn-sidebar-green">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    Message
                </a>
            <?php endif; ?>
        </div>

        <div class="sidebar-info">
            <div class="info-row">
                <svg viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                <div>
                    <strong>Location</strong>
                    <?= htmlspecialchars($worker['location'], ENT_QUOTES, 'UTF-8') ?>
                </div>
            </div>
            <div class="info-row">
                <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                <div>
                    <strong>Member Since</strong>
                    <?= $member_since ?>
                </div>
            </div>
            <div class="info-row">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                <div>
                    <strong>Experience</strong>
                    <?= htmlspecialchars($display_experience, ENT_QUOTES, 'UTF-8') ?>
                </div>
            </div>
            <div class="info-row">
                <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                <div>
                    <strong>Jobs Completed</strong>
                    <?= (int)$jobs_done ?> jobs
                </div>
            </div>
        </div>
    </aside>

    <!-- ═══ MAIN CONTENT ═══════════════════════════ -->
    <main class="main-content">

        <!-- Stats Cards -->
        <div class="stats-row">
            <div class="stat-card">
                <div class="stat-icon-box teal">📍</div>
                <div class="stat-info">
                    <h4><?= htmlspecialchars($worker['location'], ENT_QUOTES, 'UTF-8') ?></h4>
                    <p>Service Area</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon-box blue">⏱</div>
                <div class="stat-info">
                    <h4><?= htmlspecialchars($display_experience, ENT_QUOTES, 'UTF-8') ?></h4>
                    <p>Experience</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon-box gold">💰</div>
                <div class="stat-info">
                    <h4>Negotiable</h4>
                    <p>Hourly Rate</p>
                </div>
            </div>
        </div>

        <!-- About Card -->
        <div class="content-card">
            <div class="card-header">
                <h2 class="card-title">
                    <span class="icon-box teal">👤</span>
                    About
                </h2>
                <span class="card-badge <?= $worker['is_available'] ? 'badge-green' : 'badge-red' ?>">
                    <?= $worker['is_available'] ? '● Available' : '● Unavailable' ?>
                </span>
            </div>
            <?php if (!empty($worker['bio'])): ?>
                <p class="bio-text"><?= nl2br(htmlspecialchars($worker['bio'], ENT_QUOTES, 'UTF-8')) ?></p>
            <?php else: ?>
                <p class="empty-state">This worker hasn't added a bio yet.</p>
            <?php endif; ?>
        </div>

        <!-- Skills/Tags Card -->
        <div class="content-card">
            <div class="card-header">
                <h2 class="card-title">
                    <span class="icon-box purple">🏷</span>
                    Skills & Services
                </h2>
            </div>
            <div class="tags-wrap">
                <?php if (!empty($tags)): ?>
                    <?php foreach ($tags as $tag): ?>
                        <span class="tag-pill"><?= htmlspecialchars($tag, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="empty-state">No skills listed yet.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Experience Card -->
        <div class="content-card">
            <div class="card-header">
                <h2 class="card-title">
                    <span class="icon-box blue">⏱</span>
                    Experience
                </h2>
            </div>
            <?php if (!empty($worker['experience'])): ?>
                <p class="bio-text"><?= nl2br(htmlspecialchars($worker['experience'], ENT_QUOTES, 'UTF-8')) ?></p>
            <?php else: ?>
                <p class="empty-state">This worker hasn't added experience details yet.</p>
            <?php endif; ?>
        </div>

        <!-- Reviews Card -->
        <div class="content-card">
            <div class="card-header">
                <h2 class="card-title">
                    <span class="icon-box gold">★</span>
                    Reviews
                </h2>
                <span class="card-badge badge-green"><?= $review_count ?> total</span>
            </div>

            <?php if (!empty($reviews)): ?>
                <div class="reviews-list">
                    <?php foreach ($reviews as $review): ?>
                        <div class="review-item">
                            <div class="review-header">
                                <div class="reviewer-info">
                                    <div class="reviewer-avatar">
                                        <?= strtoupper(substr($review['reviewer_name'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <div class="reviewer-name"><?= htmlspecialchars($review['reviewer_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <div style="margin-top:2px;">
                                            <?php
                                            $pct = max(0, min(100, ($review['stars'] / 5) * 100));
                                            echo '<span class="star-wrap-review"><span class="stars-bg-r">★★★★★</span><span class="stars-fill-r" style="width:' . $pct . '%">★★★★★</span></span>';
                                            ?>
                                        </div>
                                    </div>
                                </div>
                                <span class="review-date"><?= date('M j, Y', strtotime($review['created_at'])) ?></span>
                            </div>
                            <p class="review-text"><?= htmlspecialchars($review['review_text'], ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-reviews">
                    <svg class="empty-reviews-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10"/>
                        <path d="M8 14s1.5 2 4 2 4-2 4-2"/>
                        <line x1="9" y1="9" x2="9.01" y2="9"/>
                        <line x1="15" y1="9" x2="15.01" y2="9"/>
                    </svg>
                    <p>No reviews yet. Be the first to leave a review!</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Leave Review Card -->
        <div class="content-card" id="leave-review">
            <div class="card-header">
                <h2 class="card-title">
                    <span class="icon-box green">✎</span>
                    Leave a Review
                </h2>
            </div>

            <?php if ($review_success): ?>
                <div class="alert alert-success">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                    </svg>
                    Review submitted successfully!
                </div>
            <?php elseif ($show_review_form): ?>
                <?php if ($review_error !== ''): ?>
                    <div class="alert alert-error">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;">
                            <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                        </svg>
                        <?= htmlspecialchars($review_error, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <form class="review-form" action="worker-profile.php?id=<?= (int)$worker_id ?>" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                    <div>
                        <span class="star-input-label">Your Rating</span>
                        <div class="star-input">
                            <input type="radio" id="star5" name="stars" value="5" required><label for="star5">★</label>
                            <input type="radio" id="star4" name="stars" value="4"><label for="star4">★</label>
                            <input type="radio" id="star3" name="stars" value="3"><label for="star3">★</label>
                            <input type="radio" id="star2" name="stars" value="2"><label for="star2">★</label>
                            <input type="radio" id="star1" name="stars" value="1"><label for="star1">★</label>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="review-text">Your Review</label>
                        <textarea id="review-text" name="review_text" placeholder="Share your experience with this worker..." required></textarea>
                    </div>
                    <button type="submit" class="btn-submit">Submit Review</button>
                </form>
            <?php elseif ($is_own_profile): ?>
                <div class="login-notice">You cannot review your own profile.</div>
            <?php elseif ($already_reviewed): ?>
                <div class="login-notice">You have already reviewed this worker. Thank you!</div>
            <?php elseif ($is_logged_in && $user_role === 'worker'): ?>
                <div class="login-notice">Workers cannot leave reviews. Switch to a customer account to review.</div>
            <?php else: ?>
                <div class="login-notice">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;margin-right:6px;">
                        <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                    </svg>
                    Please <a href="login.php">log in</a> as a customer to leave a review.
                </div>
            <?php endif; ?>
        </div>

    </main>
</div>

<!-- ═══════════════════════════════════════════
     FOOTER
     ═══════════════════════════════════════════ -->
<footer>
    <p class="footer-text">&copy; <?= date('Y') ?> Sewa Garau. All rights reserved.</p>
</footer>

</body>
</html>