<?php
require 'config.php';



// ── Fetch stats ──────────────────────────────────────────
$stats = [];
$res = $conn->query("SELECT COUNT(*) AS c FROM workers");
$stats['workers'] = $res ? $res->fetch_assoc()['c'] : 0;

$res = $conn->query("SELECT COUNT(DISTINCT tag_name) AS c FROM worker_tags");
$stats['services'] = $res ? $res->fetch_assoc()['c'] : 0;

$res = $conn->query("SELECT COUNT(DISTINCT location) AS c FROM workers");
$stats['locations'] = $res ? $res->fetch_assoc()['c'] : 0;

// ── Fetch popular service categories ───────────────────
$cat_sql = "SELECT tag_name, COUNT(*) AS worker_count
            FROM worker_tags
            GROUP BY tag_name
            ORDER BY worker_count DESC
            LIMIT 6";
$cat_result = $conn->query($cat_sql);
$categories = [];
if ($cat_result) {
    while ($row = $cat_result->fetch_assoc()) {
        $categories[] = $row;
    }
}

// ── Fetch featured workers ─────────────────────────────
$worker_sql = "SELECT 
                    w.id AS worker_id,
                    u.name,
                    w.location,
                    u.profile_photo,
                    w.avg_rating,
                    w.bio,
                    GROUP_CONCAT(DISTINCT wt.tag_name ORDER BY wt.tag_name SEPARATOR ', ') AS tags
                FROM workers w
                JOIN users u ON w.user_id = u.id
                LEFT JOIN worker_tags wt ON w.id = wt.worker_id
                WHERE w.is_available = 1
                GROUP BY w.id, u.name, w.location, u.profile_photo, w.avg_rating, w.bio
                ORDER BY w.avg_rating DESC, RAND()
                LIMIT 8";
$worker_result = $conn->query($worker_sql);
$workers = [];
if ($worker_result) {
    while ($row = $worker_result->fetch_assoc()) {
        $workers[] = $row;
    }
}

// ── Auth state ─────────────────────────────────────────
$is_logged_in = isset($_SESSION['user_id']);
$user_name = $is_logged_in ? ($_SESSION['user_name'] ?? 'User') : '';
$user_role = $is_logged_in ? ($_SESSION['user_role'] ?? 'customer') : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sewa Garau — Find Trusted Local Workers</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;600;700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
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

        html { scroll-behavior: smooth; }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.6;
            overflow-x: hidden;
        }

        /* ─── Navbar ─────────────────────────────────── */
        .navbar {
            background: #075e54;
            border-bottom: none;
            position: sticky;
            top: 0;
            z-index: 1000;
            padding: 0 40px;
            height: 72px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .nav-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
        }

        .nav-logo-icon {
            width: 40px; height: 40px;
            background: #075e54;
            border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            box-shadow: 0 4px 12px rgba(192,57,43,0.3);
        }

        .nav-logo-icon svg {
            width: 22px; height: 22px;
            fill: none; stroke: #fff; stroke-width: 2;
            stroke-linecap: round; stroke-linejoin: round;
        }

        .nav-logo-text {
            font-family: 'Fraunces', serif;
            font-size: 1.45rem;
            font-weight: 700;
            color: #fff;
            letter-spacing: -0.02em;
        }

        .nav-logo-text span { color: #25d366; }

        .nav-center {
            display: flex;
            align-items: center;
            gap: 32px;
        }

        .nav-center a {
            color: rgba(255,255,255,0.85);
            text-decoration: none;
            font-size: 0.92rem;
            font-weight: 500;
            padding: 6px 0;
            position: relative;
            transition: color var(--transition);
        }

        .nav-center a:hover { color: #fff; }
        .nav-center a::after {
            content: '';
            position: absolute;
            bottom: 0; left: 0; right: 0;
            height: 2px;
            background: #075e54;
            border-radius: 2px;
            transform: scaleX(0);
            transform-origin: left;
            transition: transform var(--transition);
        }
        .nav-center a:hover::after { transform: scaleX(1); }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .btn-nav {
            padding: 10px 22px;
            border-radius: var(--radius-pill);
            font-family: inherit;
            font-size: 0.88rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: all var(--transition);
            border: none;
        }

        .btn-nav-outline {
            color: #fff;
            border: 1.5px solid rgba(255,255,255,0.5);
            background: transparent;
        }
        .btn-nav-outline:hover { background: rgba(255,255,255,0.12); }

        .btn-nav-filled {
            color: #fff;
            background: #075e54;
            border: 1.5px solid var(--primary);
        }
        .btn-nav-filled:hover {
            background: var(--primary-dark);
            border-color: var(--primary-dark);
            transform: translateY(-1px);
            box-shadow: 0 4px 14px rgba(192,57,43,0.3);
        }

        .user-pill {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 18px;
            background: rgba(255,255,255,0.12);
            border: 1.5px solid rgba(255,255,255,0.25);
            border-radius: var(--radius-pill);
            font-size: 0.88rem;
            font-weight: 600;
            color: #fff;
        }

        .user-pill .avatar {
            width: 28px; height: 28px;
            border-radius: 50%;
            background: #25d366;
            color: #fff;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.75rem; font-weight: 700;
        }

        /* ─── Hero ───────────────────────────────────── */
        .hero {
            position: relative;
            background: linear-gradient(135deg, #2d3436 0%, #1a1a1a 100%);
            color: #fff;
            padding: 100px 40px 120px;
            overflow: hidden;
        }

        .hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background:
                radial-gradient(circle at 20% 30%, rgba(192,57,43,0.15) 0%, transparent 50%),
                radial-gradient(circle at 80% 70%, rgba(232,168,56,0.1) 0%, transparent 50%);
        }

        .hero-inner {
            position: relative;
            max-width: 1100px;
            margin: 0 auto;
            text-align: center;
        }

        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 18px;
            background: rgba(255,255,255,0.1);
            border: 1px solid rgba(255,255,255,0.15);
            border-radius: var(--radius-pill);
            font-size: 0.85rem;
            font-weight: 500;
            margin-bottom: 24px;
            backdrop-filter: blur(4px);
        }

        .hero-badge svg {
            width: 16px; height: 16px;
            stroke: var(--accent); stroke-width: 2;
            fill: none; stroke-linecap: round; stroke-linejoin: round;
        }

        .hero h1 {
            font-family: 'Fraunces', serif;
            font-size: 3.2rem;
            font-weight: 700;
            line-height: 1.15;
            margin-bottom: 18px;
            letter-spacing: -0.02em;
        }

        .hero h1 span { color: var(--accent); }

        .hero p {
            font-size: 1.15rem;
            opacity: 0.75;
            max-width: 560px;
            margin: 0 auto 36px;
            font-weight: 400;
        }

        .search-box {
            max-width: 640px;
            margin: 0 auto;
            display: flex;
            background: #fff;
            border-radius: var(--radius-pill);
            padding: 6px;
            box-shadow: 0 20px 50px rgba(0,0,0,0.25);
            gap: 6px;
        }

        .search-box input {
            flex: 1;
            padding: 14px 22px;
            border: none;
            font-family: inherit;
            font-size: 1rem;
            color: var(--text);
            outline: none;
            background: transparent;
        }

        .search-box input::placeholder { color: #a0a0a0; }

        .btn-hero-search {
            padding: 14px 28px;
            background: #075e54;
            color: #fff;
            border: none;
            border-radius: var(--radius-pill);
            font-family: inherit;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: all var(--transition);
            display: flex; align-items: center; gap: 8px;
        }

        .btn-hero-search:hover {
            background: var(--primary-dark);
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(192,57,43,0.35);
        }

        .btn-hero-search svg {
            width: 18px; height: 18px;
            stroke: #fff; stroke-width: 2;
            fill: none; stroke-linecap: round; stroke-linejoin: round;
        }

        /* ─── Stats Bar ──────────────────────────────── */
        .stats-bar {
            max-width: 900px;
            margin: -40px auto 0;
            position: relative;
            z-index: 10;
            background: var(--surface);
            border-radius: var(--radius);
            box-shadow: var(--shadow-lg);
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            padding: 32px 0;
        }

        .stat-item {
            text-align: center;
            padding: 0 20px;
            border-right: 1px solid var(--border-light);
        }
        .stat-item:last-child { border-right: none; }

        .stat-number {
            font-family: 'Fraunces', serif;
            font-size: 2.2rem;
            font-weight: 700;
            color: var(--primary);
            line-height: 1;
        }

        .stat-label {
            font-size: 0.88rem;
            color: var(--text-muted);
            margin-top: 6px;
            font-weight: 500;
        }

        /* ─── Section Utilities ──────────────────────── */
        .section {
            max-width: 1140px;
            margin: 0 auto;
            padding: 80px 40px;
        }

        .section-header {
            text-align: center;
            max-width: 600px;
            margin: 0 auto 50px;
        }

        .section-label {
            display: inline-block;
            padding: 6px 14px;
            background: var(--primary-soft);
            color: var(--primary);
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            border-radius: 6px;
            margin-bottom: 14px;
        }

        .section-title {
            font-family: 'Fraunces', serif;
            font-size: 2.4rem;
            font-weight: 600;
            line-height: 1.2;
            margin-bottom: 12px;
            letter-spacing: -0.02em;
        }

        .section-subtitle {
            font-size: 1.05rem;
            color: var(--text-muted);
        }

        /* ─── Popular Services ───────────────────────── */
        .services-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
            gap: 16px;
        }

        .service-card {
            background: var(--surface);
            border: 1.5px solid var(--border-light);
            border-radius: var(--radius-sm);
            padding: 28px 20px;
            text-align: center;
            text-decoration: none;
            color: var(--text);
            transition: all var(--transition);
            cursor: pointer;
        }

        .service-card:hover {
            border-color: var(--primary);
            background: var(--primary-soft);
            transform: translateY(-4px);
            box-shadow: var(--shadow);
        }

        .service-icon {
            width: 56px; height: 56px;
            background: var(--bg);
            border-radius: 14px;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 14px;
            font-size: 1.5rem;
            transition: background var(--transition);
        }

        .service-card:hover .service-icon {
            background: rgba(192,57,43,0.1);
        }

        .service-name {
            font-weight: 600;
            font-size: 0.95rem;
            margin-bottom: 4px;
        }

        .service-count {
            font-size: 0.8rem;
            color: var(--text-muted);
        }

        /* ─── Featured Workers ───────────────────────── */
        .workers-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
            gap: 20px;
        }

        .worker-card {
            background: var(--surface);
            border-radius: var(--radius);
            padding: 24px;
            box-shadow: var(--shadow);
            transition: all var(--transition);
            display: flex;
            flex-direction: column;
            gap: 14px;
            border: 1px solid var(--border-light);
        }

        .worker-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
            border-color: var(--border);
        }

        .worker-card-top {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .worker-photo {
            width: 60px; height: 60px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--border-light);
            background: #f0f0f0;
            flex-shrink: 0;
        }

        .worker-info h3 {
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 3px;
        }

        .worker-location {
            font-size: 0.82rem;
            color: var(--text-muted);
            display: flex; align-items: center; gap: 4px;
        }

        .worker-location svg {
            width: 13px; height: 13px;
            stroke: var(--primary); stroke-width: 2;
            fill: none; stroke-linecap: round; stroke-linejoin: round;
        }

        .worker-tags {
            display: flex; flex-wrap: wrap; gap: 6px;
        }

        .tag-badge {
            padding: 4px 10px;
            background: var(--green-soft);
            color: var(--green);
            font-size: 0.75rem;
            font-weight: 600;
            border-radius: 20px;
        }

        .worker-rating {
            display: flex; align-items: center; gap: 8px;
        }

        .star-wrap {
            position: relative;
            display: inline-block;
            font-size: 0.9rem;
            letter-spacing: 1px;
        }
        .stars-bg { color: #e0e0e0; }
        .stars-fill {
            position: absolute; top: 0; left: 0;
            color: var(--accent);
            overflow: hidden; white-space: nowrap;
        }
        .rating-text {
            font-size: 0.82rem;
            color: var(--text-muted);
            font-weight: 500;
        }

        .btn-view-profile {
            display: block;
            text-align: center;
            padding: 11px;
            background: #075e54;
            color: #fff;
            text-decoration: none;
            border-radius: var(--radius-sm);
            font-weight: 600;
            font-size: 0.88rem;
            transition: all var(--transition);
            margin-top: auto;
        }
        .btn-view-profile:hover {
            background: var(--primary-dark);
            transform: translateY(-1px);
        }

        /* ─── Why Sewa Garau ─────────────────────────── */
        .why-section { background: var(--surface); }

        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 24px;
        }

        .feature-box {
            padding: 36px 28px;
            border-radius: var(--radius);
            background: var(--bg);
            border: 1px solid var(--border-light);
            transition: all var(--transition);
        }
        .feature-box:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow);
            border-color: var(--border);
        }

        .feature-icon-wrap {
            width: 56px; height: 56px;
            border-radius: 14px;
            display: flex; align-items: center; justify-content: center;
            margin-bottom: 18px;
            font-size: 1.4rem;
        }
        .feature-icon-wrap.red { background: var(--primary-soft); color: var(--primary); }
        .feature-icon-wrap.green { background: var(--green-soft); color: var(--green); }
        .feature-icon-wrap.gold { background: var(--accent-soft); color: #b8860b; }
        .feature-icon-wrap.gray { background: #f0f0f0; color: var(--text-muted); }

        .feature-box h3 {
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 8px;
        }
        .feature-box p {
            font-size: 0.9rem;
            color: var(--text-muted);
            line-height: 1.6;
        }

        /* ─── How It Works ───────────────────────────── */
        .steps-wrap {
            display: flex;
            gap: 24px;
            flex-wrap: wrap;
        }
        .step {
            flex: 1;
            min-width: 220px;
            text-align: center;
            position: relative;
            padding: 20px;
        }
        .step:not(:last-child)::after {
            content: '';
            position: absolute;
            top: 44px;
            right: -18px;
            width: 36px;
            height: 2px;
            background: var(--border);
        }
        @media (max-width: 768px) {
            .step:not(:last-child)::after { display: none; }
        }

        .step-number {
            width: 56px; height: 56px;
            background: #075e54;
            color: #fff;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-family: 'Fraunces', serif;
            font-size: 1.4rem;
            font-weight: 700;
            margin: 0 auto 18px;
            box-shadow: 0 6px 20px rgba(192,57,43,0.25);
        }
        .step h3 { font-size: 1.1rem; font-weight: 700; margin-bottom: 8px; }
        .step p { font-size: 0.9rem; color: var(--text-muted); }

        /* ─── Testimonials ───────────────────────────── */
        .testimonials-section { background: var(--surface); }

        .testimonials-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 24px;
        }

        .testimonial-card {
            background: var(--bg);
            border-radius: var(--radius);
            padding: 32px;
            border: 1px solid var(--border-light);
            transition: all var(--transition);
        }
        .testimonial-card:hover {
            box-shadow: var(--shadow);
            transform: translateY(-3px);
        }

        .quote-icon {
            width: 32px; height: 32px;
            color: var(--primary);
            opacity: 0.2;
            margin-bottom: 14px;
        }

        .testimonial-text {
            font-size: 0.95rem;
            color: var(--text);
            line-height: 1.7;
            margin-bottom: 24px;
            font-style: italic;
        }

        .testimonial-author {
            display: flex; align-items: center; gap: 12px;
        }
        .author-avatar {
            width: 44px; height: 44px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            color: #fff;
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 0.85rem;
        }
        .author-name { font-weight: 700; font-size: 0.92rem; }
        .author-role { font-size: 0.82rem; color: var(--text-muted); }

        /* ─── CTA ────────────────────────────────────── */
        .cta {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: #fff;
            text-align: center;
            padding: 80px 40px;
            position: relative;
            overflow: hidden;
        }
        .cta::before {
            content: '';
            position: absolute;
            inset: 0;
            background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.05'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
        }
        .cta-inner { position: relative; max-width: 600px; margin: 0 auto; }
        .cta h2 {
            font-family: 'Fraunces', serif;
            font-size: 2.4rem;
            font-weight: 700;
            margin-bottom: 14px;
        }
        .cta p { font-size: 1.1rem; opacity: 0.85; margin-bottom: 32px; }

        .btn-cta {
            display: inline-block;
            padding: 14px 36px;
            background: var(--accent);
            color: #1a1a1a;
            text-decoration: none;
            border-radius: var(--radius-pill);
            font-weight: 700;
            font-size: 1rem;
            transition: all var(--transition);
            box-shadow: 0 6px 20px rgba(232,168,56,0.3);
        }
        .btn-cta:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(232,168,56,0.4);
            background: #f0b040;
        }

        /* ─── Footer ─────────────────────────────────── */
        footer {
            background: #1a1a1a;
            color: #fff;
            padding: 64px 40px 24px;
        }
        .footer-grid {
            max-width: 1140px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr;
            gap: 48px;
            margin-bottom: 48px;
        }
        @media (max-width: 768px) {
            .footer-grid { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 480px) {
            .footer-grid { grid-template-columns: 1fr; }
        }

        .footer-brand .logo {
            font-family: 'Fraunces', serif;
            font-size: 1.5rem;
            font-weight: 700;
            color: #fff;
            text-decoration: none;
            display: inline-block;
            margin-bottom: 16px;
        }
        .footer-brand .logo span { color: var(--accent); }
        .footer-brand p {
            font-size: 0.9rem;
            color: #a0a0a0;
            line-height: 1.7;
            margin-bottom: 20px;
        }

        .social-links {
            display: flex; gap: 10px;
        }
        .social-links a {
            width: 38px; height: 38px;
            border-radius: 50%;
            background: rgba(255,255,255,0.08);
            display: flex; align-items: center; justify-content: center;
            color: #fff;
            text-decoration: none;
            font-size: 0.9rem;
            transition: all var(--transition);
        }
        .social-links a:hover {
            background: #075e54;
            transform: translateY(-2px);
        }

        .footer-col h4 {
            font-size: 0.92rem;
            font-weight: 700;
            margin-bottom: 20px;
            color: #fff;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .footer-col ul { list-style: none; }
        .footer-col li { margin-bottom: 10px; }
        .footer-col a {
            color: #a0a0a0;
            text-decoration: none;
            font-size: 0.88rem;
            transition: color var(--transition);
        }
        .footer-col a:hover { color: var(--accent); }

        .footer-bottom {
            max-width: 1140px;
            margin: 0 auto;
            border-top: 1px solid rgba(255,255,255,0.08);
            padding-top: 24px;
            text-align: center;
            color: #666;
            font-size: 0.82rem;
        }

        /* ─── Animations ─────────────────────────────── */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(24px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .anim-fade-up {
            animation: fadeUp 0.6s ease both;
        }
        .delay-1 { animation-delay: 0.1s; }
        .delay-2 { animation-delay: 0.2s; }
        .delay-3 { animation-delay: 0.3s; }

        /* ─── Responsive ─────────────────────────────── */
        @media (max-width: 768px) {
            .navbar { padding: 0 20px; }
            .nav-center { display: none; }
            .hero { padding: 70px 20px 90px; }
            .hero h1 { font-size: 2.2rem; }
            .search-box { flex-direction: column; border-radius: var(--radius); }
            .btn-hero-search { justify-content: center; }
            .stats-bar { grid-template-columns: 1fr; margin-top: -30px; }
            .stat-item { border-right: none; border-bottom: 1px solid var(--border-light); padding: 20px; }
            .stat-item:last-child { border-bottom: none; }
            .section { padding: 60px 20px; }
            .section-title { font-size: 1.8rem; }
            .footer-grid { gap: 32px; }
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
        <span class="nav-logo-text"><span>Sewa Garau</span></span>
    </a>

    <div class="nav-center">
        <a href="index.php">Home</a>
        <a href="search.php">Find Workers</a>
        <a href="messages.php">Messages</a>
        <a href="#why">Why Us</a>
        <a href="#how">How It Works</a>
        
    </div>

<div class="nav-right">
    <?php if ($is_logged_in): ?>
        <div class="user-pill">
            <div class="avatar"><?= strtoupper(substr($user_name, 0, 1)) ?></div>
            <span><?= htmlspecialchars($user_name) ?></span>
        </div>
        <a href="my-bookings.php" class="btn-nav btn-nav-outline">My Bookings</a>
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
     HERO
     ═══════════════════════════════════════════ -->
<section class="hero">
    <div class="hero-inner">
        <div class="hero-badge">
            <svg viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
            Trusted by <?= number_format($stats['workers']) ?>+ local workers
        </div>
        <h1>Hire Local Experts.<br><span>Get Things Done.</span></h1>
        <p>From plumbing to tutoring — find verified, rated workers in your neighbourhood in minutes.</p>
        <form class="search-box" action="search.php" method="GET">
            <input type="text" name="q" placeholder="What service do you need? (e.g. Plumbing, Cleaning...)" autocomplete="off">
            <button type="submit" class="btn-hero-search">
                <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                Search
            </button>
        </form>
    </div>
</section>

<!-- ═══════════════════════════════════════════
     STATS BAR
     ═══════════════════════════════════════════ -->
<div class="stats-bar anim-fade-up">
    <div class="stat-item">
        <div class="stat-number"><?= number_format($stats['workers']) ?>+</div>
        <div class="stat-label">Verified Workers</div>
    </div>
    <div class="stat-item">
        <div class="stat-number"><?= number_format($stats['services']) ?>+</div>
        <div class="stat-label">Service Categories</div>
    </div>
    <div class="stat-item">
        <div class="stat-number"><?= number_format($stats['locations']) ?>+</div>
        <div class="stat-label">Cities Covered</div>
    </div>
</div>

<!-- ═══════════════════════════════════════════
     POPULAR SERVICES
     ═══════════════════════════════════════════ -->
<section class="section">
    <div class="section-header">
        <div class="section-label">Browse by Category</div>
        <h2 class="section-title">Popular Services</h2>
        <p class="section-subtitle">Explore the most requested services in your area</p>
    </div>
    <div class="services-grid">
        <?php if (!empty($categories)): ?>
            <?php foreach ($categories as $cat):
                $icon = match(strtolower($cat['tag_name'])) {
                    'plumbing' => '🚿',
                    'electrical' => '⚡',
                    'cleaning' => '🧹',
                    'gardening' => '🌿',
                    'painting' => '🎨',
                    'carpentry' => '🔨',
                    'cooking' => '🍳',
                    'moving/shifting' => '📦',
                    'computer repair' => '💻',
                    'security guard' => '🛡️',
                    'tutoring' => '📚',
                    'driving' => '🚗',
                    default => '🔧'
                };
            ?>
            <a href="search.php?tag=<?= urlencode(strtolower($cat['tag_name'])) ?>" class="service-card anim-fade-up delay-1">
                <div class="service-icon"><?= $icon ?></div>
                <div class="service-name"><?= htmlspecialchars($cat['tag_name']) ?></div>
                <div class="service-count"><?= $cat['worker_count'] ?> worker<?= $cat['worker_count'] > 1 ? 's' : '' ?></div>
            </a>
            <?php endforeach; ?>
        <?php else: ?>
            <?php
            $fallback = [
                ['name'=>'Plumbing','icon'=>'🚿','count'=>12],
                ['name'=>'Electrical','icon'=>'⚡','count'=>8],
                ['name'=>'Cleaning','icon'=>'🧹','count'=>15],
                ['name'=>'Gardening','icon'=>'🌿','count'=>6],
                ['name'=>'Painting','icon'=>'🎨','count'=>9],
                ['name'=>'Carpentry','icon'=>'🔨','count'=>7],
            ];
            foreach ($fallback as $f):
            ?>
            <a href="search.php?tag=<?= urlencode(strtolower($f['name'])) ?>" class="service-card anim-fade-up delay-1">
                <div class="service-icon"><?= $f['icon'] ?></div>
                <div class="service-name"><?= $f['name'] ?></div>
                <div class="service-count"><?= $f['count'] ?> workers</div>
            </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>

<!-- ═══════════════════════════════════════════
     FEATURED WORKERS
     ═══════════════════════════════════════════ -->
<section class="section" style="padding-top: 0;">
    <div class="section-header">
        <div class="section-label">Top Rated</div>
        <h2 class="section-title">Featured Workers</h2>
        <p class="section-subtitle">Hand-picked professionals with the highest ratings</p>
    </div>
    <div class="workers-grid">
        <?php if (!empty($workers)): ?>
            <?php foreach ($workers as $w):
                $tag_list = $w['tags'] ? explode(', ', $w['tags']) : [];
            ?>
            <div class="worker-card anim-fade-up delay-2">
                <div class="worker-card-top">
                    <?php if ($w['profile_photo']): ?>
                        <img src="uploads/profiles/<?= htmlspecialchars($w['profile_photo']) ?>" alt="" class="worker-photo">
                    <?php else: ?>
                        <img src="https://ui-avatars.com/api/?name=<?= urlencode($w['name']) ?>&background=c0392b&color=fff&size=128" alt="" class="worker-photo">
                    <?php endif; ?>
                    <div class="worker-info">
                        <h3><?= htmlspecialchars($w['name']) ?></h3>
                        <div class="worker-location">
                            <svg viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                            <?= htmlspecialchars($w['location']) ?>
                        </div>
                    </div>
                </div>
                <div class="worker-tags">
                    <?php foreach (array_slice($tag_list, 0, 3) as $t): ?>
                        <span class="tag-badge"><?= htmlspecialchars($t) ?></span>
                    <?php endforeach; ?>
                </div>
                <div class="worker-rating">
                    <div class="star-wrap">
                        <span class="stars-bg">★★★★★</span>
                        <span class="stars-fill" style="width: <?= ($w['avg_rating'] / 5) * 100 ?>%">★★★★★</span>
                    </div>
                    <span class="rating-text"><?= number_format($w['avg_rating'], 1) ?> / 5</span>
                </div>
                <a href="worker-profile.php?id=<?= (int)$w['worker_id'] ?>" class="btn-view-profile">View Profile</a>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div style="grid-column: 1 / -1; text-align: center; padding: 40px; color: var(--text-muted);">
                <p>No workers registered yet. <a href="register.php?role=worker" style="color: var(--primary); font-weight: 600;">Be the first to join!</a></p>
            </div>
        <?php endif; ?>
    </div>
    <div style="text-align: center; margin-top: 40px;">
        <a href="search.php" class="btn-nav btn-nav-filled" style="display: inline-block;">Browse All Workers</a>
    </div>
</section>

<!-- ═══════════════════════════════════════════
     WHY SEWA GARAU
     ═══════════════════════════════════════════ -->
<section class="section why-section" id="why">
    <div class="section-header">
        <div class="section-label">Our Promise</div>
        <h2 class="section-title">Why Sewa Garau?</h2>
        <p class="section-subtitle">We make hiring local help simple, safe, and reliable</p>
    </div>
    <div class="features-grid">
        <div class="feature-box anim-fade-up delay-1">
            <div class="feature-icon-wrap red">✓</div>
            <h3>Verified Workers</h3>
            <p>Every worker on our platform is identity-verified and background-checked so you can hire with confidence.</p>
        </div>
        <div class="feature-box anim-fade-up delay-2">
            <div class="feature-icon-wrap green">⚡</div>
            <h3>Instant Booking</h3>
            <p>No phone tag or endless waiting. Search, compare, and book a service provider in under two minutes.</p>
        </div>
        <div class="feature-box anim-fade-up delay-3">
            <div class="feature-icon-wrap gold">★</div>
            <h3>Honest Ratings</h3>
            <p>Read genuine reviews from real customers. Our rating system keeps quality high and accountability transparent.</p>
        </div>
        <div class="feature-box anim-fade-up delay-1">
            <div class="feature-icon-wrap gray">🛡</div>
            <h3>Secure & Private</h3>
            <p>Your personal information and messages are encrypted. We never share your contact details without permission.</p>
        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════════
     HOW IT WORKS
     ═══════════════════════════════════════════ -->
<section class="section" id="how">
    <div class="section-header">
        <div class="section-label">Simple Process</div>
        <h2 class="section-title">How It Works</h2>
        <p class="section-subtitle">Get your task done in four easy steps</p>
    </div>
    <div class="steps-wrap">
        <div class="step anim-fade-up delay-1">
            <div class="step-number">1</div>
            <h3>Search</h3>
            <p>Type the service you need and browse verified workers near you.</p>
        </div>
        <div class="step anim-fade-up delay-2">
            <div class="step-number">2</div>
            <h3>Compare</h3>
            <p>Check ratings, reviews, and service tags to pick the right fit.</p>
        </div>
        <div class="step anim-fade-up delay-3">
            <div class="step-number">3</div>
            <h3>Connect</h3>
            <p>Message the worker directly and agree on timing and pricing.</p>
        </div>
        <div class="step anim-fade-up delay-1">
            <div class="step-number">4</div>
            <h3>Done</h3>
            <p>Get the job completed and leave a review to help the community.</p>
        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════════
     TESTIMONIALS
     ═══════════════════════════════════════════ -->
<section class="section testimonials-section">
    <div class="section-header">
        <div class="section-label">Community</div>
        <h2 class="section-title">What People Say</h2>
        <p class="section-subtitle">Real stories from real users across Nepal</p>
    </div>
    <div class="testimonials-grid">
        <div class="testimonial-card anim-fade-up delay-1">
            <svg class="quote-icon" viewBox="0 0 24 24" fill="currentColor"><path d="M14.017 21v-7.391c0-5.704 3.731-9.57 8.983-10.609l.995 2.151c-2.432.917-3.995 3.638-3.995 5.849h4v10h-9.983zm-14.017 0v-7.391c0-5.704 3.748-9.57 9-10.609l.996 2.151c-2.433.917-3.996 3.638-3.996 5.849h3.983v10h-9.983z"/></svg>
            <p class="testimonial-text">"I found an amazing plumber through Sewa Garau within 10 minutes. He arrived the same day and fixed our leaking pipe perfectly. Highly recommended!"</p>
            <div class="testimonial-author">
                <div class="author-avatar">RB</div>
                <div>
                    <div class="author-name">Ram Bahadur Thapa</div>
                    <div class="author-role">Customer from Kathmandu</div>
                </div>
            </div>
        </div>
        <div class="testimonial-card anim-fade-up delay-2">
            <svg class="quote-icon" viewBox="0 0 24 24" fill="currentColor"><path d="M14.017 21v-7.391c0-5.704 3.731-9.57 8.983-10.609l.995 2.151c-2.432.917-3.995 3.638-3.995 5.849h4v10h-9.983zm-14.017 0v-7.391c0-5.704 3.748-9.57 9-10.609l.996 2.151c-2.433.917-3.996 3.638-3.996 5.849h3.983v10h-9.983z"/></svg>
            <p class="testimonial-text">"As a freelance electrician, Sewa Garau helped me find steady local clients. The profile setup was easy and I started getting enquiries within a week."</p>
            <div class="testimonial-author">
                <div class="author-avatar">SK</div>
                <div>
                    <div class="author-name">Sita Kumari</div>
                    <div class="author-role">Electrician in Lalitpur</div>
                </div>
            </div>
        </div>
        <div class="testimonial-card anim-fade-up delay-3">
            <svg class="quote-icon" viewBox="0 0 24 24" fill="currentColor"><path d="M14.017 21v-7.391c0-5.704 3.731-9.57 8.983-10.609l.995 2.151c-2.432.917-3.995 3.638-3.995 5.849h4v10h-9.983zm-14.017 0v-7.391c0-5.704 3.748-9.57 9-10.609l.996 2.151c-2.433.917-3.996 3.638-3.996 5.849h3.983v10h-9.983z"/></svg>
            <p class="testimonial-text">"We hired a gardener and a cleaner for our office through this platform. Both were professional, punctual, and fairly priced. Great experience overall!"</p>
            <div class="testimonial-author">
                <div class="author-avatar">PG</div>
                <div>
                    <div class="author-name">Prakash Gurung</div>
                    <div class="author-role">Business Owner, Bhaktapur</div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════════
     CTA
     ═══════════════════════════════════════════ -->
<section class="cta">
    <div class="cta-inner">
        <h2>Ready to get started?</h2>
        <p>Join thousands of Nepalis who hire smarter with Sewa Garau. Whether you need help or offer help — we have a place for you.</p>
        <a href="register.php" class="btn-cta">Create Free Account</a>
    </div>
</section>

<!-- ═══════════════════════════════════════════
     FOOTER
     ═══════════════════════════════════════════ -->
<footer>
    <div class="footer-grid">
        <div class="footer-brand">
            <a href="index.php" class="logo">Sewa<span>Garau</span></a>
            <p>Nepal's trusted local service marketplace. We connect skilled workers with customers who need quality help — safely, quickly, and fairly.</p>
            <div class="social-links">
                <a href="#" aria-label="Facebook">f</a>
                <a href="#" aria-label="Instagram">i</a>
                <a href="#" aria-label="Twitter">t</a>
                <a href="#" aria-label="WhatsApp">w</a>
            </div>
        </div>
        <div class="footer-col">
            <h4>For Customers</h4>
            <ul>
                <li><a href="search.php">Find Workers</a></li>
                <li><a href="register.php">Create Account</a></li>
                <li><a href="#how">How It Works</a></li>
                <li><a href="#">Safety Tips</a></li>
                <li><a href="#">Help Center</a></li>
            </ul>
        </div>
        <div class="footer-col">
            <h4>For Workers</h4>
            <ul>
                <li><a href="register.php?role=worker">Join as Worker</a></li>
                <li><a href="#">Success Stories</a></li>
                <li><a href="#">Pricing & Fees</a></li>
                <li><a href="#">Worker Guidelines</a></li>
                <li><a href="#">Trust & Safety</a></li>
            </ul>
        </div>
        <div class="footer-col">
            <h4>Company</h4>
            <ul>
                <li><a href="#">About Us</a></li>
                <li><a href="#">Careers</a></li>
                <li><a href="#">Blog</a></li>
                <li><a href="#">Terms of Service</a></li>
                <li><a href="#">Privacy Policy</a></li>
            </ul>
        </div>
    </div>
    <div class="footer-bottom">
        <p>&copy; <?= date('Y') ?> Sewa Garau. All rights reserved. Built with care in Nepal.</p>
    </div>
</footer>

</body>
</html>