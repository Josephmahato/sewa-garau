<?php
require 'search-query.php';


// ── Auth state ─────────────────────────────────────────
$is_logged_in = isset($_SESSION['user_id']);
$user_name = $is_logged_in ? ($_SESSION['user_name'] ?? 'User') : '';
$user_role = $is_logged_in ? ($_SESSION['user_role'] ?? 'customer') : '';

// ── Fetch distinct locations for dropdown ──────────────
$loc_stmt = $conn->prepare("SELECT DISTINCT location FROM workers ORDER BY location ASC");
$loc_stmt->execute();
$loc_result = $loc_stmt->get_result();
$locations = [];
while ($row = $loc_result->fetch_assoc()) {
    $locations[] = $row['location'];
}
$loc_stmt->close();

// ── Read current URL params for JS initial state ─────────
$current_tag = isset($_GET['tag']) ? trim($_GET['tag']) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Find Workers — Sewa Garau</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet">

    <style>
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        :root {
            --bg:           #f0f2f0;
            --surface:      #ffffff;
            --primary:      #075e54;
            --primary-dark: #acd2ce;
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

        

        /* ─── Search Header ──────────────────────────────── */
        .search-header {
            background: #075e54;
            padding: 24px 16px 32px;
        }

        .search-bar {
            max-width: 1100px;
            margin: 0 auto;
            display: flex;
            gap: 10px;
        }

        .search-input-wrap {
            flex: 1;
            position: relative;
        }

        .search-input-wrap svg {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            width: 18px;
            height: 18px;
            color: var(--text-muted);
            pointer-events: none;
        }

        .search-input-wrap input {
            width: 100%;
            padding: 13px 14px 13px 42px;
            border: none;
            border-radius: var(--radius-sm);
            font-family: inherit;
            font-size: 0.95rem;
            background: #fff;
            color: var(--text);
            outline: none;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }

        .search-input-wrap input::placeholder {
            color: #a0a0a0;
        }

        .btn-search {
            padding: 0 24px;
            background: var(--primary-dark);
            color: #fff;
            border: none;
            border-radius: var(--radius-sm);
            font-family: inherit;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: background var(--transition), transform var(--transition);
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }

        .btn-search:hover {
            background: #1b4332;
            transform: translateY(-1px);
        }

        /* ─── Filters ────────────────────────────────────── */
        .filters {
            max-width: 1100px;
            margin: 0 auto;
            padding: 20px 16px 10px;
        }

        .filter-label {
            font-size: 0.78rem;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.04em;
            margin-bottom: 10px;
        }

        .location-row {
            margin-bottom: 16px;
        }

        .location-select {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border: 1.5px solid var(--border);
            border-radius: var(--radius-sm);
            background: var(--surface);
            font-family: inherit;
            font-size: 0.9rem;
            color: var(--text);
            cursor: pointer;
            outline: none;
        }

        .location-select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(45, 106, 79, 0.15);
        }

        /* Tag Pills — plain buttons */
        .tag-row {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .tag-pill {
            display: inline-block;
            padding: 8px 16px;
            border-radius: var(--radius-pill);
            border: 1.5px solid var(--border);
            background: var(--surface);
            font-size: 0.86rem;
            font-weight: 500;
            color: var(--text-muted);
            cursor: pointer;
            transition: all var(--transition);
            user-select: none;
            font-family: inherit;
        }

        .tag-pill:hover {
            border-color: var(--primary);
            color: var(--primary);
            background: var(--primary-soft);
        }

        .tag-pill.active {
            background: #075e54;
            border-color: var(--primary);
            color: #fff;
            font-weight: 600;
            box-shadow: 0 2px 8px rgba(45, 106, 79, 0.25);
        }

        /* ─── Results ────────────────────────────────────── */
        .results {
            max-width: 1100px;
            margin: 0 auto;
            padding: 10px 16px 40px;
        }

        .results-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 16px;
        }

        .results-title {
            font-family: 'Fraunces', serif;
            font-size: 1.15rem;
            font-weight: 600;
        }

        .results-count {
            font-size: 0.85rem;
            color: var(--text-muted);
        }

        /* Grid */
        .results-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 18px;
        }

        @media (min-width: 640px) {
            .results-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (min-width: 960px) {
            .results-grid {
                grid-template-columns: repeat(3, 1fr);
            }
        }

        /* ─── Worker Card ────────────────────────────────── */
        .worker-card {
            background: var(--surface);
            border-radius: var(--radius);
            padding: 20px;
            box-shadow: var(--shadow);
            transition: transform var(--transition), box-shadow var(--transition);
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .worker-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .card-top {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .profile-photo {
            width: 64px;
            height: 64px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--border-light);
            background: #f0f0f0;
            flex-shrink: 0;
        }

        .card-info h3 {
            font-size: 1.05rem;
            font-weight: 600;
            color: var(--text);
            margin-bottom: 4px;
        }

        .card-location {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 0.85rem;
            color: var(--text-muted);
        }

        .card-location svg {
            width: 14px;
            height: 14px;
            color: var(--primary);
            fill: none;
            stroke: currentColor;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .card-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.78rem;
            font-weight: 600;
            background: var(--primary-soft);
            color: var(--primary);
        }

        .card-rating {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .star-rating {
            position: relative;
            display: inline-block;
            font-size: 0.95rem;
            line-height: 1;
            letter-spacing: 1px;
        }

        .stars-bg {
            color: #e0e0e0;
        }

        .stars-fill {
            position: absolute;
            top: 0;
            left: 0;
            color: #ffc107;
            overflow: hidden;
            white-space: nowrap;
        }

        .rating-text {
            font-size: 0.85rem;
            color: var(--text-muted);
            font-weight: 500;
        }

        .btn-view {
            display: block;
            text-align: center;
            padding: 11px;
            background: #075e54;
            color: #fff;
            text-decoration: none;
            border-radius: var(--radius-sm);
            font-weight: 600;
            font-size: 0.92rem;
            transition: background var(--transition), transform var(--transition);
            margin-top: auto;
        }

        .btn-view:hover {
            background: var(--primary-dark);
            transform: translateY(-1px);
        }

        /* ─── Empty State ────────────────────────────────── */
        .empty-state {
            display: none;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 60px 20px;
            gap: 14px;
            grid-column: 1 / -1;
        }

        .empty-state-icon {
            width: 80px;
            height: 80px;
            color: var(--border);
        }

        .empty-state h3 {
            font-family: 'Fraunces', serif;
            font-size: 1.3rem;
            color: var(--text);
        }

        .empty-state p {
            font-size: 0.9rem;
            color: var(--text-muted);
            max-width: 320px;
        }

        /* ─── Animations ─────────────────────────────────── */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(12px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .worker-card {
            animation: fadeUp 0.4s ease both;
        }

        .worker-card:nth-child(1) { animation-delay: 0.05s; }
        .worker-card:nth-child(2) { animation-delay: 0.10s; }
        .worker-card:nth-child(3) { animation-delay: 0.15s; }
        .worker-card:nth-child(4) { animation-delay: 0.20s; }
        .worker-card:nth-child(5) { animation-delay: 0.25s; }
        .worker-card:nth-child(6) { animation-delay: 0.30s; }
        @media (max-width: 768px) {
            .navbar { padding: 0 20px; }
            .nav-center { display: none; }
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

<!-- Search Header -->
    <header class="search-header">
        <form class="search-bar" action="search.php" method="GET">
            <div class="search-input-wrap">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"/>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                <input
                    type="text"
                    id="search-input"
                    name="q"
                    placeholder="Search by service e.g. plumber"
                    value="<?= htmlspecialchars($_GET['q'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    autocomplete="off"
                >
            </div>
            <button type="submit" class="btn-search">Search</button>
        </form>
    </header>

    <!-- Filters -->
    <section class="filters">
        <div class="location-row">
            <label class="filter-label">Location</label>
            <select id="location-select" name="location" class="location-select">
                <option value="">All locations</option>
                <?php foreach ($locations as $loc): ?>
                    <option value="<?= htmlspecialchars($loc, ENT_QUOTES, 'UTF-8') ?>" <?= ($_GET['location'] ?? '') === $loc ? 'selected' : '' ?>>
                        <?= htmlspecialchars($loc, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <label class="filter-label">Filter by service</label>
        <div class="tag-row" id="tag-container">
            <?php
            $all_tags = ['Plumbing','Electrical','Cleaning','Gardening','Painting','Carpentry','Cooking','Moving/Shifting','Computer Repair','Security Guard','Tutoring','Driving'];
            foreach ($all_tags as $t):
                $tag_slug = strtolower($t);
            ?>
            <button type="button" class="tag-pill<?= $current_tag === $tag_slug ? ' active' : '' ?>" data-tag="<?= htmlspecialchars($tag_slug, ENT_QUOTES, 'UTF-8') ?>">
                <?= $t ?>
            </button>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Results -->
    <main class="results">
        <div class="results-header">
            <h2 class="results-title">Nearby Workers</h2>
            <span class="results-count">Showing <?= count($workers) ?> workers</span>
        </div>

        <div class="results-grid">
            <?php if (empty($workers)): ?>
                <div class="empty-state" style="display: flex;">
                    <svg class="empty-state-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="11" cy="11" r="8"/>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        <path d="M8 11h6"/>
                    </svg>
                    <h3>No workers found</h3>
                    <p>Try adjusting your search terms, location, or service filters.</p>
                </div>
            <?php else: ?>
                <?php foreach ($workers as $w): ?>
                    <?php
                    $tag_list = $w['tags'] ? explode(', ', $w['tags']) : [];
                    $data_tags = implode(',', $tag_list);
                    ?>
                    <article class="worker-card" data-tags="<?= htmlspecialchars(strtolower($data_tags), ENT_QUOTES, 'UTF-8') ?>" data-location="<?= htmlspecialchars(strtolower($w['location']), ENT_QUOTES, 'UTF-8') ?>">
                        <div class="card-top">
                            <?php if ($w['profile_photo']): ?>
                                <img src="uploads/profiles/<?= htmlspecialchars($w['profile_photo'], ENT_QUOTES, 'UTF-8') ?>" 
                                     alt="<?= htmlspecialchars($w['name'], ENT_QUOTES, 'UTF-8') ?>" 
                                     class="profile-photo">
                            <?php else: ?>
                                <img src="https://ui-avatars.com/api/?name=<?= urlencode($w['name']) ?>&background=2d6a4f&color=fff&size=128" 
                                     alt="<?= htmlspecialchars($w['name'], ENT_QUOTES, 'UTF-8') ?>" 
                                     class="profile-photo">
                            <?php endif; ?>
                            <div class="card-info">
                                <h3><?= htmlspecialchars($w['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                                <div class="card-location">
                                    <svg viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                    <?= htmlspecialchars($w['location'], ENT_QUOTES, 'UTF-8') ?>
                                </div>
                            </div>
                        </div>
                        <div class="card-tags">
                            <?php foreach ($tag_list as $t): ?>
                                <span class="badge"><?= htmlspecialchars($t, ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endforeach; ?>
                        </div>
                        <div class="card-rating">
                            <div class="star-rating">
                                <div class="stars-bg">★★★★★</div>
                                <div class="stars-fill" style="width: <?= ($w['avg_rating'] / 5) * 100 ?>%">★★★★★</div>
                            </div>
                            <span class="rating-text"><?= number_format($w['avg_rating'], 1) ?></span>
                        </div>
                        <a href="worker-profile.php?id=<?= (int)$w['worker_id'] ?>" class="btn-view">View Profile</a>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>

    <script>
        // ── Inline search-filter.js (or keep separate file) ─
        (function() {
            'use strict';

            const searchInput     = document.getElementById('search-input');
            const locationSelect  = document.getElementById('location-select');
            const tagPills        = document.querySelectorAll('.tag-pill');
            const cards           = document.querySelectorAll('.worker-card');
            const emptyState      = document.querySelector('.empty-state');
            const countText       = document.querySelector('.results-count');

            let activeTag = null;

            // ── Check URL on load for pre-selected tag ─────────
            const urlParams = new URLSearchParams(window.location.search);
            const urlTag = urlParams.get('tag');
            if (urlTag) {
                activeTag = urlTag.toLowerCase();
                tagPills.forEach(pill => {
                    if (pill.dataset.tag === activeTag) {
                        pill.classList.add('active');
                    }
                });
            }

            function applyFilters() {
                const textQuery     = searchInput ? searchInput.value.trim().toLowerCase() : '';
                const locationQuery = locationSelect ? locationSelect.value.toLowerCase() : '';
                const tagQuery      = activeTag ? activeTag.toLowerCase() : '';

                let visibleCount = 0;

                cards.forEach(card => {
                    const cardTags     = (card.dataset.tags || '').toLowerCase();
                    const cardLocation = (card.dataset.location || '').toLowerCase();

                    const matchesText = textQuery === '' || cardTags.includes(textQuery);
                    const matchesLoc  = locationQuery === '' || cardLocation === locationQuery;
                    const matchesTag  = tagQuery === '' || cardTags.includes(tagQuery);

                    if (matchesText && matchesLoc && matchesTag) {
                        card.style.display = '';
                        visibleCount++;
                    } else {
                        card.style.display = 'none';
                    }
                });

                if (emptyState) {
                    emptyState.style.display = visibleCount === 0 ? 'flex' : 'none';
                }

                if (countText) {
                    countText.textContent = 'Showing ' + visibleCount + ' workers';
                }
            }

            // ── Update URL with pushState ────────────────────
            function updateURL() {
                const params = new URLSearchParams();

                if (searchInput && searchInput.value.trim()) {
                    params.set('q', searchInput.value.trim());
                }

                if (locationSelect && locationSelect.value) {
                    params.set('location', locationSelect.value);
                }

                if (activeTag) {
                    params.set('tag', activeTag);
                }

                const newURL = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
                window.history.pushState({ tag: activeTag, q: searchInput ? searchInput.value : '', location: locationSelect ? locationSelect.value : '' }, '', newURL);
            }

            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    applyFilters();
                    updateURL();
                });
            }

            if (locationSelect) {
                locationSelect.addEventListener('change', function() {
                    applyFilters();
                    updateURL();
                });
            }

            tagPills.forEach(pill => {
                const tagValue = pill.dataset.tag;
                if (!tagValue) return;

                pill.addEventListener('click', function() {
                    if (activeTag === tagValue) {
                        activeTag = null;
                        pill.classList.remove('active');
                    } else {
                        tagPills.forEach(p => p.classList.remove('active'));
                        activeTag = tagValue;
                        pill.classList.add('active');
                    }

                    applyFilters();
                    updateURL();
                });
            });

            // Initial filter run
            applyFilters();

        })();
    </script>
</body>
</html>